<?php

namespace App\Listeners;

use DB;
use Log;
use Exception;
use Illuminate\Support\Str;
use App\AppUser;
use App\Notification;
use App\Events\NewItem;
use App\Http\Traits\FileTrait;
use Illuminate\Queue\InteractsWithQueue;
use App\Http\Traits\PushNotificationTrait;
use Illuminate\Contracts\Queue\ShouldQueue;
use App\Http\Repositories\FpmApisRepository;

class SendPushNotification
{
    use PushNotificationTrait;
    use FileTrait;



    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param  NewItem  $event
     * @return void
     */
    public function handle(NewItem $event)
    {

        DB::beginTransaction();

        try {
            $fpmRepo = new FpmApisRepository();

            $data = $event->request->all();

            $add_data = [];

            if (!empty($data['member_ids'])) {
                //Explicit member IDs bypass the external groups-members API entirely.
                $member_ids = $data['member_ids'];
            } else {
                $groups_data = [
                    'group_ids' => implode(',', $data['groups']),
                ];

                $groupMembers = $fpmRepo->getCMSGroupsMembers($groups_data);

                $member_ids = [];

                foreach ($groupMembers as $member) {
                    $member_ids[] = $member->MemberId;
                }

                // The external TWH groups-members API has a documented
                // history of intermittently returning empty for large
                // group counts (e.g. "All Members") - if that happens,
                // everything downstream silently ends up empty too, with
                // nothing else in this function logging why. This is the
                // one place that can actually tell the two apart.
                if (empty($member_ids)) {
                    Log::info('SendPushNotification: groups-members API returned 0 members', [
                        'group_ids' => $data['groups'] ?? null,
                    ]);
                }
            }

            $users = AppUser::whereIn('member_id', $member_ids)->get();

            // A member is reached through Firebase (new app versions: fcm_token) or OneSignal (older versions:
            // player_id); see pushToUsers(). Nothing to send to when neither exists.
            $hasDevice = $users->contains(fn($u) => !empty($u->fcm_token) || !empty($u->player_id));
            if (!$hasDevice) {
                Log::info('SendPushNotification: no push ids (player_id / fcm_token), nothing sent', [
                    'member_ids_count' => count($member_ids),
                    'users_found' => $users->count(),
                ]);
                return;
            }


            $content_en = Str::limit(strip_tags($data['text']), 240);
            $content_ar = isset($data['text_ar']) ? Str::limit(strip_tags($data['text_ar']), 240) : '';

            if (!empty($data['event_date'])) {
                $eventDate = \Carbon\Carbon::parse($data['event_date']);
                $content_en .= ' (' . $eventDate->format('M d, Y g:i A') . ')';
                if ($content_ar !== '') {
                    $content_ar .= ' (' . $eventDate->format('Y-m-d H:i') . ')';
                }
            }

            //WORK AROUND replace the &quot; (double quote) and &#39; (single quote) with '
            $content_en = str_replace("&quot;", "'", $content_en);
            $content_ar = str_replace("&quot;", "'", $content_ar);

            $content_en = str_replace("&amp;", "&", $content_en);
            $content_ar = str_replace("&amp;", "&", $content_ar);

            $content_en = str_replace("&#39;", "'", $content_en);
            $content_ar = str_replace("&#39;", "'", $content_ar);

            $content_en = str_replace("&lrm;", "", $content_en);
            $content_ar = str_replace("&lrm;", "", $content_ar);

            $content_en = html_entity_decode($content_en);
            $content_ar = html_entity_decode($content_ar);

            $title_en = $data['title'];
            $title_ar = isset($data['title_ar']) ? Str::limit($data['title_ar'], 65) : '';

            // Force every recipient to receive a single language, regardless of
            // their device locale, by mirroring that language into both keys.
            $notificationLanguage = $data['notification_language'] ?? 'both';
            if ($notificationLanguage === 'en') {
                $title_ar = $title_en;
                $content_ar = $content_en;
            } elseif ($notificationLanguage === 'ar') {
                $title_en = $title_ar;
                $content_en = $content_ar;
            }

            $info = [
                'headings' => [
                    'en' => $title_en,
                    'ar' => $title_ar,
                ],
                'contents' => [
                    'en' => remove_special_characters($content_en),
                    'ar' => remove_special_characters($content_ar),
                ],


            ];

            if (isset($data['image_path'])) {
                $info['image'] = $data['image_path'];
            }


            $add_data['news'] = isset($data['news']) ? $data['news'] : null;
            $add_data['events'] = isset($data['event']) ? $data['event'] : null;
            $add_data['polls'] = isset($data['poll']) ? $data['poll'] : null;

            if (env('TEST_SERVER')) {
                // test server: only the one fixed test device gets it, never a real member
                $signal_response = $this->oneSignal($info + ['player_ids' => ['07c9cf0e-8051-11ec-9940-4ef164ba95fd']], $add_data);
                $pushError = $signal_response['error'] ?? null;
            } else {
                $push = $this->pushToUsers($users, $info, $add_data);
                if ($push['targets'] === 0) {
                    Log::info('SendPushNotification: no device to send to after the test-server filter, nothing sent');
                    return;
                }
                $pushError = $push['error'];
            }

            if ($pushError) {
                throw new Exception('Push notification error: ' . $pushError);
            }

            //create new notification and sync to users
            $notification = new Notification();
            $notification->title = $data['title'];
            $notification->text = strip_tags($data['text']);
            // the picture of a CMS "Send Notification" (file name in images/notification_images), so the
            // Push Notification list can show it (2026-12-05: it was never saved, the column was always empty)
            if (!empty($data['notification_image']) && is_string($data['notification_image'])) {
                $notification->image = $data['notification_image'];
            }
            $notification->save();

            $users->each(function ($u) use ($notification) {
                $u->notifications()->attach($notification->id);
            });

            DB::commit();
        } catch (Exception $exception) {

            DB::rollback();

            \Log::info($exception->getMessage());
        }
    }
}
