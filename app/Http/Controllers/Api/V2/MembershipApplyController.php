<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Repositories\V2\FpmApisRepository;
use App\Http\Traits\ResponseTrait;
use App\Support\MembershipNotifier;
use App\V2\MembershipApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

// "Apply For Membership" inside the app (2026-12-19): a short form for people who are NOT members yet (no login). It is
// stored for the CMS page "Membership Applications" and e-mailed to the addresses set there. Nothing goes to the TWH system.
class MembershipApplyController extends Controller
{
    use ResponseTrait;

    const CODE_TTL = 600;           // the SMS code works for 10 minutes
    const TOKEN_TTL = 1800;         // after the code is right, the form can be sent within 30 minutes
    const CODES_PER_PHONE_DAY = 3;  // SMS codes per phone number per day
    const CODES_PER_DEVICE_DAY = 5; // per phone (device) per day, so other numbers on the same phone do not get round it
    const WRONG_TRIES = 5;

    // ---------------------------------------------------------------- phone check: SMS code (the human check)

    public function sendCode(Request $request)
    {
        if (Validator::make($request->all(), ['phone' => ['required', 'regex:/^\+?[0-9]{7,15}$/']])->fails()) {
            return $this->api_error_response('invalid_phone', 101, 'رقم الهاتف غير صحيح');
        }

        $phone = preg_replace('/\D+/', '', $request->input('phone'));
        $device = trim((string) $request->input('hardware_id', $request->input('device_id', '')));
        $phoneKey = 'membership-code-phone:' . $phone;
        $deviceKey = 'membership-code-device:' . ($device !== '' ? $device : $request->ip());
        if (RateLimiter::tooManyAttempts($phoneKey, self::CODES_PER_PHONE_DAY) || RateLimiter::tooManyAttempts($deviceKey, self::CODES_PER_DEVICE_DAY)) {
            return $this->api_error_response('too_many_codes', 103, 'وصلت إلى الحد الأقصى لطلب الرمز اليوم، حاول غداً', 429);
        }
        RateLimiter::hit($phoneKey, 86400);
        RateLimiter::hit($deviceKey, 86400);

        $code = (string) random_int(100000, 999999);
        Cache::put('membership-code:' . $phone, ['hash' => hash('sha256', $code), 'tries' => 0], self::CODE_TTL);

        try {
            (new FpmApisRepository())->sendSMS(['phone_number' => $phone, 'message' => 'رمز التحقق لطلب الانتساب إلى التيار: ' . $code]);
        } catch (\Throwable $e) {
            Log::info('membership_sms_not_confirmed', ['error' => preg_replace('/(password|username)=[^&\s"]+/i', '$1=***', $e->getMessage())]);
        }

        return response()->json(['success' => true, 'expires_in' => self::CODE_TTL]);
    }

    public function verifyCode(Request $request)
    {
        if (Validator::make($request->all(), ['phone' => ['required', 'regex:/^\+?[0-9]{7,15}$/'], 'code' => 'required|digits:6'])->fails()) {
            return $this->api_error_response('invalid_code', 104, 'الرمز غير صحيح');
        }

        $phone = preg_replace('/\D+/', '', $request->input('phone'));
        $key = 'membership-code:' . $phone;
        $entry = Cache::get($key);
        if (!$entry) {
            return $this->api_error_response('code_expired', 105, 'انتهت صلاحية الرمز، اطلب رمزاً جديداً');
        }
        if (!hash_equals($entry['hash'], hash('sha256', (string) $request->input('code')))) {
            $entry['tries']++;
            $entry['tries'] >= self::WRONG_TRIES ? Cache::forget($key) : Cache::put($key, $entry, self::CODE_TTL);

            return $this->api_error_response('invalid_code', 104, 'الرمز غير صحيح');
        }

        Cache::forget($key);
        $token = bin2hex(random_bytes(20));
        Cache::put('membership-token:' . $token, $phone, self::TOKEN_TTL);

        return response()->json(['success' => true, 'token' => $token, 'expires_in' => self::TOKEN_TTL]);
    }

    public function submit(Request $request)
    {
        $v = Validator::make($request->all(), [
            'guest_token' => 'required|string|max:64',
            'first_name' => 'required|string|max:100',
            'father_name' => 'required|string|max:100',
            'last_name' => 'required|string|max:100',
            'mother_name' => 'required|string|max:150',
            'birth_date' => 'required|date_format:Y-m-d|after:1900-01-01|before:today',
            'gender' => 'required|in:male,female',
            'phone' => ['required', 'regex:/^\+?[0-9]{7,15}$/'],
            'email' => 'required|email|max:150',
            'member_type' => 'required|in:committed,supporter',
            'reg_district' => 'required|string|max:100',
            'reg_town' => 'required|string|max:100',
            'res_country' => 'required|string|max:100',
            'res_district' => 'nullable|string|max:100',
            'res_town' => 'nullable|string|max:100',
            'referrer_name' => 'nullable|string|max:150',
            'referrer_phone' => ['nullable', 'regex:/^\+?[0-9]{7,15}$/'],
        ]);
        if ($v->fails()) {
            return $this->api_error_response('missing_parameters', 101, implode(', ', $v->messages()->all()));
        }

        // the phone check comes first: the form must be sent for the SAME phone number whose SMS code was confirmed
        $verified = Cache::get('membership-token:' . $request->input('guest_token'));
        if (!$verified || $verified !== preg_replace('/\D+/', '', (string) $request->input('phone'))) {
            return $this->api_error_response('guest_not_verified', 106, 'يرجى تأكيد رقم الخليوي برمز الرسالة أولاً');
        }

        $text = fn ($k) => ($val = trim(strip_tags((string) $request->input($k)))) !== '' ? $val : null;

        // a second tap (or a retry on a bad connection) must not send the same application twice
        $lock = 'membership-apply:' . sha1($text('phone') . '|' . $text('first_name') . '|' . $text('last_name'));
        if (!Cache::add($lock, 1, 600)) {
            return response()->json(['success' => true, 'duplicate' => true, 'message' => 'تم استلام طلبك مسبقاً، سنتواصل معك قريباً']);
        }

        try {
            $application = MembershipApplication::create([
                'first_name' => $text('first_name'),
                'father_name' => $text('father_name'),
                'last_name' => $text('last_name'),
                'mother_name' => $text('mother_name'),
                'birth_date' => $request->input('birth_date'),
                'gender' => $request->input('gender'),
                'phone' => $text('phone'),
                'email' => $text('email'),
                'member_type' => $request->input('member_type'),
                'reg_district' => $text('reg_district'),
                'reg_town' => $text('reg_town'),
                'res_country' => $text('res_country'),
                'res_district' => $text('res_district'),
                'res_town' => $text('res_town'),
                'referrer_name' => $text('referrer_name'),
                'referrer_phone' => $text('referrer_phone'),
                'ip' => $request->ip(),
            ]);
        } catch (\Throwable $e) {
            Cache::forget($lock);
            Log::error('membership_apply_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]);

            return $this->api_error_response('server_error', 500, 'تعذر إرسال الطلب، حاول مرة أخرى');
        }

        MembershipNotifier::afterSubmission($application);

        return response()->json(['success' => true, 'message' => 'تم استلام طلب انتسابك، سنتواصل معك قريباً']);
    }
}
