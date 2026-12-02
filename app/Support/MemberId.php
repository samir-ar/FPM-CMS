<?php

namespace App\Support;

// ONE written form of a member id. A member who types 0100100235 and one who types 100100235 are the same member:
// in fpm_users the id is a number (so both find the member), but the app account, the council lists, the attendance
// scan and the QR code compare the id as TEXT, where the two differ. So a typed id is cleaned once, at sign-in, and
// only the clean form is stored: digits only, no leading zeros. (No real member id starts with 0.)
class MemberId
{
    private const DIGITS = [
        // Arabic-Indic
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        // Persian / Urdu
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    public static function normalize($value): string
    {
        $id = strtr(trim((string) $value), self::DIGITS);

        // spaces, and the invisible left-to-right / right-to-left marks a keyboard can add next to Arabic text
        $id = (string) preg_replace('/[\s\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}]+/u', '', $id);

        // anything that is still not a plain number is left exactly as typed (the login then fails as it always did)
        if ($id === '' || !ctype_digit($id)) {
            return $id;
        }

        $stripped = ltrim($id, '0');

        return $stripped === '' ? $id : $stripped;
    }
}
