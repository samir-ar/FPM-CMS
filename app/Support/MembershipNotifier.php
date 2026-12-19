<?php

namespace App\Support;

use App\Mail\MembershipApplicationReceived;
use App\V2\MembershipApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

// E-mail "a new membership application" to the addresses set on the CMS page. Runs AFTER the app got its answer and a mail
// failure is only logged: it never undoes or fails an application (it stays in the CMS list either way).
class MembershipNotifier
{
    public static function addresses(): array
    {
        try {
            return TalentNotifier::parse(DB::table('settings')->value('membership_apply_emails'));
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function send(MembershipApplication $application, bool $isTest = false): bool
    {
        $to = self::addresses();
        if (!$to) {
            return false;
        }

        try {
            Mail::to($to)->send(new MembershipApplicationReceived($application, $isTest));

            return true;
        } catch (\Throwable $e) {
            Log::warning('membership_notification_failed', ['application_id' => $application->id, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return false;
        }
    }

    public static function afterSubmission(MembershipApplication $application): void
    {
        $id = $application->id;
        app()->terminating(function () use ($id) {
            $row = MembershipApplication::find($id);
            if ($row) {
                $row->update(['mail_sent' => self::send($row)]);
            }
        });
    }
}
