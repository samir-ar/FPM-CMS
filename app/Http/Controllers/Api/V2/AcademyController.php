<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Repositories\V2\FpmApisRepository;
use App\Http\Traits\ResponseTrait;
use App\Support\AcademyNotifier;
use App\V2\AcademyCourse;
use App\V2\AcademyFormItem;
use App\V2\AcademyRegistration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

// FPM Academy (2026-12-04): the courses the app lists (Connect > FPM Academy), one course with its brochure, information
// lines and registration form, and the registration itself (a member: his details are taken from his account; a guest:
// confirms his phone with a code first, like FPM Talent). Every registration is e-mailed to the course's addresses.
class AcademyController extends Controller
{
    use ResponseTrait;

    const GUEST_CODE_TTL = 600;
    const GUEST_TOKEN_TTL = 1800;
    const GUEST_CODES_PER_DAY = 2;     // per phone number per day (owner 2026-12-04: only twice)
    const GUEST_CODES_PER_DEVICE_DAY = 2;   // per phone (device) per day, so other numbers on the same phone do not get round it
    const GUEST_WRONG_TRIES = 5;
    const TEXT_MAX = 4000;

    private function member(Request $request)
    {
        return $request->user ?? null;
    }

    private function memberKey($member): ?string
    {
        return $member && !empty($member->member_id) ? ltrim((string) $member->member_id, '0') : null;
    }

    // has this member (any of his accounts) / this phone already registered to the course
    private function alreadyRegistered(AcademyCourse $course, $member, ?string $phone = null): bool
    {
        $q = AcademyRegistration::where('course_id', $course->id);
        if ($member) {
            $key = $this->memberKey($member);
            $q->where(function ($w) use ($member, $key) {
                $w->where('user_id', $member->id);
                if ($key !== null) $w->orWhere('member_id', $key);
            });
        } else {
            $q->where('is_guest', true)->where('phone', $phone);
        }

        return $q->exists();
    }

    private function fileUrl(AcademyCourse $course, string $kind): ?string
    {
        $path = $kind === 'pdf' ? $course->pdf_path : $course->image_path;

        return $path ? url('/api/v2/academy-file/' . $course->id . '/' . $kind . '?v=' . substr(md5($path), 0, 8)) : null;
    }

    private function listItem(AcademyCourse $course, $member): array
    {
        $count = $course->registrations()->count();
        $state = $course->state($count);

        return [
            'id' => $course->id,
            'title' => $course->title,
            'summary' => $course->summary,
            'place' => $course->place,
            'image' => $this->fileUrl($course, 'image'),
            'state' => $state,
            'message' => $course->stateMessage($state),
            'registered' => $member ? $this->alreadyRegistered($course, $member) : false,
        ];
    }

    // ---------------------------------------------------------------- what the app shows

    public function courses(Request $request)
    {
        $member = $this->member($request);
        $courses = AcademyCourse::where('is_published', true)->orderBy('sort_order')->orderByDesc('id')->get()
            ->filter(fn (AcademyCourse $c) => $c->visibleTo((bool) $member))
            ->map(fn (AcademyCourse $c) => $this->listItem($c, $member))->values();

        return response()->json(['is_member' => (bool) $member, 'courses' => $courses]);
    }

    public function course(Request $request)
    {
        $member = $this->member($request);
        $course = AcademyCourse::where('is_published', true)->find((int) $request->input('course_id'));
        if (!$course || !$course->visibleTo((bool) $member)) {
            return $this->api_error_response('not_found', 101, 'الدورة غير متوفرة');
        }

        return response()->json($this->listItem($course, $member) + [
            'is_member' => (bool) $member,
            'description' => $course->description,
            'info' => $course->infoLines(),
            'pdf' => $this->fileUrl($course, 'pdf'),
            'pdf_name' => $course->pdf_name,
            'form' => $course->activeFormItems()->get()->map(fn (AcademyFormItem $i) => $i->toApi())->values(),
        ]);
    }

    // The brochure picture or PDF of a published course (public: a brochure is meant to be seen).
    public function file($id, $kind)
    {
        $course = AcademyCourse::where('is_published', true)->findOrFail($id);
        $path = $kind === 'pdf' ? $course->pdf_path : $course->image_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        $mime = $kind === 'pdf' ? 'application/pdf' : (Storage::disk('local')->mimeType($path) ?: 'image/jpeg');

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400',
            'Content-Disposition' => 'inline; filename="' . ($kind === 'pdf' ? 'brochure.pdf' : 'brochure') . '"',
        ]);
    }

    // ---------------------------------------------------------------- guest: phone + code

    public function guestSendCode(Request $request)
    {
        if (Validator::make($request->all(), ['phone' => ['required', 'regex:/^\+?[0-9]{7,15}$/'], 'course_id' => 'required|integer'])->fails()) {
            return $this->api_error_response('invalid_phone', 101, 'رقم الهاتف غير صحيح');
        }
        if ($this->member($request)) {
            return $this->api_error_response('not_for_members', 109, 'هذه الخطوة للزوار فقط');
        }
        $course = AcademyCourse::where('is_published', true)->find((int) $request->input('course_id'));
        if (!$course || !$course->visibleTo(false) || $course->state() !== 'open') {
            return $this->api_error_response('course_closed', 102, 'التسجيل غير متاح حالياً');
        }

        $phone = preg_replace('/\D+/', '', $request->input('phone'));
        $device = trim((string) $request->input('hardware_id', $request->input('device_id', '')));
        $dayKey = 'academy-code-phone:' . $phone;
        $deviceKey = 'academy-code-device:' . ($device !== '' ? $device : $request->ip());
        if (RateLimiter::tooManyAttempts($dayKey, self::GUEST_CODES_PER_DAY) || RateLimiter::tooManyAttempts($deviceKey, self::GUEST_CODES_PER_DEVICE_DAY)) {
            return $this->api_error_response('too_many_codes', 103, 'وصلت إلى الحد الأقصى لطلب الرمز اليوم، حاول غداً', 429);
        }
        RateLimiter::hit($dayKey, 86400);
        RateLimiter::hit($deviceKey, 86400);

        $code = (string) random_int(100000, 999999);
        Cache::put('academy-guest-code:' . $phone, ['hash' => hash('sha256', $code), 'tries' => 0], self::GUEST_CODE_TTL);

        try {
            (new FpmApisRepository())->sendSMS(['phone_number' => $phone, 'message' => 'رمز التحقق للتسجيل في أكاديمية التيار: ' . $code]);
        } catch (\Throwable $e) {
            Log::info('academy_guest_sms_not_confirmed', ['error' => preg_replace('/(password|username)=[^&\s"]+/i', '$1=***', $e->getMessage())]);
        }

        return response()->json(['success' => true, 'expires_in' => self::GUEST_CODE_TTL]);
    }

    public function guestVerify(Request $request)
    {
        if (Validator::make($request->all(), ['phone' => ['required', 'regex:/^\+?[0-9]{7,15}$/'], 'code' => 'required|digits:6'])->fails()) {
            return $this->api_error_response('invalid_code', 104, 'الرمز غير صحيح');
        }

        $phone = preg_replace('/\D+/', '', $request->input('phone'));
        $key = 'academy-guest-code:' . $phone;
        $entry = Cache::get($key);
        if (!$entry) {
            return $this->api_error_response('code_expired', 105, 'انتهت صلاحية الرمز، اطلب رمزاً جديداً');
        }
        if (!hash_equals($entry['hash'], hash('sha256', (string) $request->input('code')))) {
            $entry['tries']++;
            $entry['tries'] >= self::GUEST_WRONG_TRIES ? Cache::forget($key) : Cache::put($key, $entry, self::GUEST_CODE_TTL);

            return $this->api_error_response('invalid_code', 104, 'الرمز غير صحيح');
        }

        Cache::forget($key);
        $token = bin2hex(random_bytes(20));
        Cache::put('academy-guest-token:' . $token, $phone, self::GUEST_TOKEN_TTL);

        return response()->json(['success' => true, 'token' => $token, 'expires_in' => self::GUEST_TOKEN_TTL]);
    }

    // ---------------------------------------------------------------- register

    public function register(Request $request)
    {
        $member = $this->member($request);
        $course = AcademyCourse::where('is_published', true)->find((int) $request->input('course_id'));
        if (!$course || !$course->visibleTo((bool) $member)) {
            return $this->api_error_response('not_found', 101, 'الدورة غير متوفرة');
        }

        $guestPhone = null;
        if (!$member) {
            $guestPhone = Cache::get('academy-guest-token:' . $request->input('guest_token'));
            if (!$guestPhone) {
                return $this->api_error_response('guest_not_verified', 106, 'يرجى تأكيد رقم الهاتف أولاً');
            }
        }

        // only the questions shown in the app are asked (a hidden one is not checked or saved)
        $items = $course->activeFormItems()->get();
        $rules = [];
        $names = ['full_name' => 'الاسم', 'email' => 'البريد الإلكتروني', 'district' => 'القضاء', 'town' => 'البلدة'];
        foreach ($items as $i) {
            $names[$i->key] = $i->label;
            $need = $i->required ? 'required' : 'nullable';
            switch ($i->input) {
                case 'dropdown':
                    $rules[$i->key] = [$need, 'string', Rule::in($i->optionList())];
                    break;
                case 'file':
                    $rules[$i->key] = $need . '|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120';
                    break;
                case 'textarea':
                    $rules[$i->key] = $need . '|string|max:' . self::TEXT_MAX;
                    break;
                default:
                    $rules[$i->key] = $need . '|string|max:191';
            }
        }
        if (!$member) {
            $rules += ['full_name' => 'required|string|max:191', 'email' => 'nullable|email|max:191', 'district' => 'nullable|string|max:191', 'town' => 'nullable|string|max:191'];
        }
        $v = Validator::make($request->all(), $rules, [], $names);
        if ($v->fails()) {
            return $this->api_error_response('missing_parameters', 101, implode(', ', $v->messages()->all()));
        }

        // a second tap must not register twice
        $lock = 'academy-register:' . $course->id . ':' . ($member ? 'u' . $member->id : 'g' . $guestPhone);
        if (!Cache::add($lock, 1, 30)) {
            return response()->json(['success' => true, 'duplicate' => true]);
        }

        try {
            $result = DB::transaction(function () use ($request, $course, $member, $guestPhone, $items) {
                // counted inside the transaction, with the course row locked, so the last seat is given once
                AcademyCourse::whereKey($course->id)->lockForUpdate()->first();
                if ($this->alreadyRegistered($course, $member, $guestPhone)) {
                    return 'already';
                }
                $state = $course->state();
                if ($state !== 'open') {
                    return $state;
                }

                $fpm = $member && $this->memberKey($member) !== null
                    ? DB::table('fpm_users')->where('MemberId', $this->memberKey($member))->first() : null;
                $text = fn ($k) => ($val = trim(strip_tags((string) $request->input($k)))) !== '' ? mb_substr($val, 0, self::TEXT_MAX) : null;

                $answers = [];
                foreach ($items->where('input', '!=', 'file') as $i) {
                    if (($a = $text($i->key)) !== null) $answers[] = ['key' => $i->key, 'label' => $i->label, 'value' => $a];
                }

                $registration = AcademyRegistration::create([
                    'course_id' => $course->id,
                    'user_id' => $member ? $member->id : null,
                    'member_id' => $this->memberKey($member),
                    'is_guest' => !$member,
                    'name' => $member ? ($fpm->UserFullName ?? $member->name) : $text('full_name'),
                    'phone' => $member ? ($member->phone_number ?? $fpm->MobileNumber ?? null) : $guestPhone,
                    'email' => $member ? ($fpm->Email ?? null) : $text('email'),
                    'district' => $member ? ($fpm->district ?? null) : $text('district'),
                    'town' => $member ? ($fpm->town ?? null) : $text('town'),
                    'answers_json' => $answers ? json_encode($answers, JSON_UNESCAPED_UNICODE) : null,
                    'device_id' => mb_substr((string) $request->input('device_id'), 0, 191) ?: null,
                    'hardware_id' => mb_substr((string) $request->input('hardware_id'), 0, 191) ?: null,
                    'ip' => $request->ip(),
                ]);

                $files = [];
                foreach ($items->where('input', 'file') as $i) {
                    if ($request->hasFile($i->key)) {
                        $f = $request->file($i->key);
                        $ext = strtolower($f->getClientOriginalExtension() ?: $f->extension() ?: 'bin');
                        $files[] = [
                            'key' => $i->key, 'label' => $i->label,
                            'path' => $f->storeAs('academy/registrations/' . $registration->id, $i->key . '_' . bin2hex(random_bytes(6)) . '.' . $ext, 'local'),
                            'name' => mb_substr($f->getClientOriginalName(), 0, 191), 'size' => $f->getSize(),
                        ];
                    }
                }
                if ($files) {
                    $registration->update(['files_json' => json_encode($files, JSON_UNESCAPED_UNICODE)]);
                }

                return $registration;
            });
        } finally {
            Cache::forget($lock);
        }

        if ($result === 'already') {
            return $this->api_error_response('already_registered', 103, 'أنت مسجّل في هذه الدورة مسبقاً');
        }
        if (is_string($result)) {
            return $this->api_error_response('course_' . $result, 102, $course->stateMessage($result) ?? 'التسجيل غير متاح حالياً');
        }

        if ($guestPhone) {
            Cache::forget('academy-guest-token:' . $request->input('guest_token'));
        }
        AcademyNotifier::afterRegistration($result);

        return response()->json(['success' => true, 'id' => $result->id, 'message' => 'تم تسجيلك في الدورة بنجاح']);
    }
}
