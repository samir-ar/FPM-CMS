<?php

namespace App\Http\Controllers\Api\V2;

use App\Http\Controllers\Controller;
use App\Http\Traits\ResponseTrait;
use App\Support\MembershipNotifier;
use App\Support\SimpleCaptcha;
use App\V2\MembershipApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

// "Apply For Membership" inside the app (2026-12-19): a short form for people who are NOT members yet (no login). It is
// stored for the CMS page "Membership Applications" and e-mailed to the addresses set there. Nothing goes to the TWH system.
class MembershipApplyController extends Controller
{
    use ResponseTrait;

    // a new "type the digits you see" picture (one answer, one use, 10 minutes)
    public function captcha()
    {
        return response()->json(SimpleCaptcha::make());
    }

    public function submit(Request $request)
    {
        $v = Validator::make($request->all(), [
            'captcha_token' => 'required|string|max:64',
            'captcha_code' => 'required|string|max:12',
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

        // the "are you a person" check comes first: a wrong or old answer burns the picture, the app asks for a new one
        if (!SimpleCaptcha::check($request->input('captcha_token'), $request->input('captcha_code'))) {
            return $this->api_error_response('captcha_failed', 107, 'رمز التحقق غير صحيح، حاول مرة أخرى');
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
