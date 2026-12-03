<?php

namespace App\Support;

use App\V2\AppUser;
use Illuminate\Http\Request;

// What the app tells the server about its push notifications (new app versions, Firebase):
//   fcm_token     the phone's Firebase token. Saved only for a logged-in member (Home refresh), never at sign-in, so
//                 nobody can attach a phone to a member they have not proven to be.
//   push_optout   the member switched notifications off in Settings: both push ids are cleared.
//   push_language the PHONE's language ('ar' / 'en'), so a member with an Arabic phone gets the Arabic text, as with
//                 OneSignal. Without it, the `Language` header the app sends with every request is used. Firebase does
//                 not choose the Arabic or English text by itself, so the server stores it next to the token.
// Old app versions send neither field: this class then does nothing and never touches the new columns.
// Returns true when the account changed (the caller saves it).
class PushRegistration
{
    public static function apply($user, Request $request): bool
    {
        $optout = $request->boolean('push_optout');
        $token = trim((string) $request->input('fcm_token', ''));

        if (!$optout && ($token === '' || strlen($token) > 255)) {
            return false;
        }

        // the logged-in account is loaded with only a few columns: read the push ones now
        if (!array_key_exists('fcm_token', $user->getAttributes())) {
            $row = AppUser::whereKey($user->id)->first(['fcm_token', 'push_language', 'player_id']);
            if ($row) {
                $user->setRawAttributes(array_merge($user->getAttributes(), $row->getAttributes()), true);
            }
        }

        $changed = false;

        if ($optout) {
            foreach (['fcm_token', 'player_id'] as $column) {
                if (!empty($user->{$column})) {
                    $user->{$column} = null;
                    $changed = true;
                }
            }

            return $changed;
        }

        if ($token !== $user->fcm_token) {
            // one phone, one member: a phone used by two logins keeps only the latest
            AppUser::where('fcm_token', $token)->where('id', '!=', $user->id)->update(['fcm_token' => null]);
            $user->fcm_token = $token;
            $changed = true;
        }

        // the new app has no OneSignal id: an old one on the account would send every push twice
        if (!empty($user->player_id)) {
            $user->player_id = null;
            $changed = true;
        }

        // the phone's own language first (what OneSignal used; the app sends it as push_language from 2026-12-03),
        // then the app's Language header (always 'en' today: the app has no language choice)
        $language = strtolower(substr(trim((string) ($request->input('push_language') ?: $request->header('Language', ''))), 0, 2));
        if (in_array($language, ['ar', 'en'], true) && $language !== $user->push_language) {
            $user->push_language = $language;
            $changed = true;
        }

        return $changed;
    }
}
