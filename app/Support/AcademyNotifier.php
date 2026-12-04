<?php

namespace App\Support;

use App\Mail\AcademyRegistrationReceived;
use App\V2\AcademyCourse;
use App\V2\AcademyRegistration;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// E-mail every FPM Academy registration, WITH the person's details and answers (owner, 2026-12-03: "each registered
// should be sent his info to an email"), to the addresses set on the course. Sent after the app got its answer; a mail
// problem is only logged and never touches the registration. Uploaded files are not attached (link to the CMS instead).
class AcademyNotifier
{
    public static function send(AcademyRegistration $registration, bool $isTest = false, ?array $onlyTo = null): bool
    {
        $course = AcademyCourse::withTrashed()->find($registration->course_id);
        $to = $onlyTo ?? TalentNotifier::parse($course ? $course->notify_emails : null);
        if (!$to) {
            return false;
        }

        try {
            Mail::to($to)->send(new AcademyRegistrationReceived($registration, $course, $isTest));

            return true;
        } catch (\Throwable $e) {
            Log::warning('academy_notification_failed', ['registration_id' => $registration->id, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return false;
        }
    }

    public static function afterRegistration(AcademyRegistration $registration): void
    {
        $id = $registration->id;
        app()->terminating(function () use ($id) {
            if ($row = AcademyRegistration::find($id)) {
                self::send($row);
            }
        });
    }
}
