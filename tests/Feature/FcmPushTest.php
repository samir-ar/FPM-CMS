<?php

namespace Tests\Feature;

use App\Http\Traits\PushNotificationTrait;
use App\Support\FcmPush;
use App\Support\PushRegistration;
use App\V2\AppUser;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// Push notifications through Firebase (FCM): the message, who gets which language, dead tokens, and how a member's
// phone registers (or switches off) its Firebase token. No call leaves the computer: Guzzle answers are faked.
class FcmPushTest extends CouncilTestCase
{
    private array $sent = [];

    private function credentials(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $pem);

        return ['project_id' => 'test-project', 'client_email' => 'push-' . uniqid() . '@test-project.iam.gserviceaccount.com', 'private_key' => $pem, 'token_uri' => 'https://oauth2.example.test/token'];
    }

    private function fcm(array $answers): FcmPush
    {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler($answers));
        $stack->push(Middleware::history($this->sent));

        return new FcmPush($this->credentials(), new Client(['handler' => $stack]));
    }

    private function oauthOk(): Response
    {
        return new Response(200, [], json_encode(['access_token' => 'test-access', 'expires_in' => 3600]));
    }

    private function fcmError(int $status, string $errorStatus, string $message): Response
    {
        return new Response($status, [], json_encode(['error' => ['code' => $status, 'status' => $errorStatus, 'message' => $message]]));
    }

    private function body(int $requestIndex): array
    {
        return json_decode((string) $this->sent[$requestIndex]['request']->getBody(), true)['message'];
    }

    private function info(): array
    {
        return ['headings' => ['en' => 'Hello', 'ar' => 'مرحبا'], 'contents' => ['en' => 'Body EN', 'ar' => 'نص عربي'], 'image' => 'https://img.example.test/a.jpg'];
    }

    public function test_the_message_has_the_text_the_picture_and_only_string_data(): void
    {
        $m = FcmPush::buildMessage('tok-1', 'Title', 'Body', 'https://img.example.test/a.jpg', ['news' => 12, 'events' => null, 'polls' => '', 'title' => 'T', 'obj' => ['a' => 1]], 3)['message'];

        $this->assertSame('tok-1', $m['token']);
        $this->assertSame(['title' => 'Title', 'body' => 'Body', 'image' => 'https://img.example.test/a.jpg'], $m['notification']);
        $this->assertSame(['news' => '12', 'title' => 'T', 'obj' => '{"a":1}'], $m['data'], 'strings only, empty values dropped');
        $this->assertSame('HIGH', $m['android']['priority']);
        $this->assertSame('fpm_default', $m['android']['notification']['channel_id']);
        $this->assertSame(3, $m['apns']['payload']['aps']['badge']);
        $this->assertSame('https://img.example.test/a.jpg', $m['apns']['fcm_options']['image']);

        $plain = FcmPush::buildMessage('tok-2', 'T', 'B', null, [], null)['message'];
        $this->assertArrayNotHasKey('image', $plain['notification']);
        $this->assertArrayNotHasKey('data', $plain);
        $this->assertArrayNotHasKey('fcm_options', $plain['apns']);
    }

    public function test_each_device_gets_the_language_it_uses_and_the_other_one_when_that_text_is_empty(): void
    {
        $fcm = $this->fcm([$this->oauthOk(), new Response(200, [], '{}'), new Response(200, [], '{}'), new Response(200, [], '{}')]);

        $r = $fcm->send([
            ['token' => 'a', 'lang' => 'en'],
            ['token' => 'b', 'lang' => 'ar'],
            ['token' => 'c', 'lang' => null],       // unknown: Arabic
        ], $this->info(), ['news' => 5]);

        $this->assertSame(3, $r['sent']);
        $this->assertNull($r['error']);
        $this->assertSame('Hello', $this->body(1)['notification']['title']);
        $this->assertSame('مرحبا', $this->body(2)['notification']['title']);
        $this->assertSame('مرحبا', $this->body(3)['notification']['title']);
        $this->assertSame('Bearer test-access', $this->sent[1]['request']->getHeaderLine('Authorization'));
        $this->assertStringContainsString('/v1/projects/test-project/messages:send', (string) $this->sent[1]['request']->getUri());

        // an Arabic-only text reaches an English device too
        $fcm = $this->fcm([$this->oauthOk(), new Response(200, [], '{}')]);
        $fcm->send([['token' => 'a', 'lang' => 'en']], ['headings' => ['en' => '', 'ar' => 'عنوان'], 'contents' => ['en' => '', 'ar' => 'نص']]);
        $this->assertSame('عنوان', $this->body(1)['notification']['title']);
    }

    public function test_devices_that_firebase_says_are_gone_are_returned_and_other_failures_are_counted(): void
    {
        $fcm = $this->fcm([
            $this->oauthOk(),
            new Response(200, [], '{}'),
            $this->fcmError(404, 'NOT_FOUND', 'Requested entity was not found.'),
            $this->fcmError(400, 'INVALID_ARGUMENT', 'The registration token is not a valid FCM registration token'),
            $this->fcmError(500, 'INTERNAL', 'Internal error'),
        ]);

        $r = $fcm->send([['token' => 'ok'], ['token' => 'gone-1'], ['token' => 'gone-2'], ['token' => 'broken']], $this->info());

        $this->assertSame(1, $r['sent']);
        $this->assertSame(1, $r['failed']);
        $this->assertSame(['gone-1', 'gone-2'], $r['invalid_tokens']);
        $this->assertNull($r['error'], 'one device got it, so the push went out');
    }

    public function test_when_every_send_fails_there_is_an_error_and_without_credentials_nothing_is_sent(): void
    {
        $fcm = $this->fcm([$this->oauthOk(), $this->fcmError(500, 'INTERNAL', 'Internal error')]);
        $r = $fcm->send([['token' => 'a']], $this->info());
        $this->assertSame(0, $r['sent']);
        $this->assertStringContainsString('Every Firebase send failed', $r['error']);

        $none = new FcmPush(null, new Client());
        config(['services.fcm.credentials_path' => null]);
        $none = new FcmPush(null, new Client());
        $this->assertFalse($none->enabled());
        $this->assertStringContainsString('not configured', $none->send([['token' => 'a']], $this->info())['error']);
        $this->assertNull($none->send([], $this->info())['error'], 'no device: nothing to do, no error');
    }

    public function test_the_test_server_list_of_member_ids_is_read_without_leading_zeros(): void
    {
        config(['services.fcm.only_member_ids' => '']);
        $this->assertNull(FcmPush::onlyMemberIds());
        config(['services.fcm.only_member_ids' => '0801100103, 100100235 ,']);
        $this->assertSame(['801100103', '100100235'], FcmPush::onlyMemberIds());
    }

    // ---- how the phone registers ----

    private function partialUser(int $id): AppUser
    {
        // the logged-in account is loaded with only a few columns, as in the real request
        return AppUser::select('id', 'member_id', 'token', 'player_id', 'name')->find($id);
    }

    private function registration(array $data, ?string $language = null): Request
    {
        $r = Request::create('/x', 'POST', $data);
        if ($language) {
            $r->headers->set('Language', $language);
        }

        return $r;
    }

    public function test_a_new_app_saves_its_firebase_token_and_language_and_drops_the_old_onesignal_id(): void
    {
        $id = $this->makeAppUser('T push a', '5602000001', ['player_id' => '11111111-2222-3333-4444-555555555555']);
        $other = $this->makeAppUser('T push b', '5602000002', ['fcm_token' => 'shared-phone-token']);

        $user = $this->partialUser($id);
        $this->assertTrue(PushRegistration::apply($user, $this->registration(['fcm_token' => 'shared-phone-token'], 'en')));
        $user->save();

        $row = DB::table('app_users')->find($id);
        $this->assertSame('shared-phone-token', $row->fcm_token);
        $this->assertSame('en', $row->push_language);
        $this->assertNull($row->player_id, 'no double pushes');
        $this->assertNull(DB::table('app_users')->where('id', $other)->value('fcm_token'), 'one phone, one member');

        // the same data again changes nothing
        $user = $this->partialUser($id);
        $this->assertFalse(PushRegistration::apply($user, $this->registration(['fcm_token' => 'shared-phone-token'], 'en')));

        // the member switches the app to Arabic: the language follows with the next refresh
        $user = $this->partialUser($id);
        $this->assertTrue(PushRegistration::apply($user, $this->registration(['fcm_token' => 'shared-phone-token'], 'ar')));
        $user->save();
        $this->assertSame('ar', DB::table('app_users')->where('id', $id)->value('push_language'));
    }

    public function test_the_phone_language_wins_over_the_app_language_header(): void
    {
        // the app is always English (Language: en); a phone set to Arabic sends push_language=ar -> Arabic pushes
        $id = $this->makeAppUser('T push phone lang', '5602000009', ['push_language' => null]);
        $user = $this->partialUser($id);
        $this->assertTrue(PushRegistration::apply($user, $this->registration(['fcm_token' => 'phone-lang-token', 'push_language' => 'ar'], 'en')));
        $user->save();
        $this->assertSame('ar', DB::table('app_users')->where('id', $id)->value('push_language'));

        // an unknown phone language is ignored, nothing changes
        $user = $this->partialUser($id);
        $this->assertFalse(PushRegistration::apply($user, $this->registration(['fcm_token' => 'phone-lang-token', 'push_language' => 'fr'], 'en')));
    }

    public function test_an_old_app_sends_nothing_new_and_is_left_alone(): void
    {
        $id = $this->makeAppUser('T push old', '5602000003', ['player_id' => '11111111-2222-3333-4444-555555555556']);
        $user = $this->partialUser($id);

        $this->assertFalse(PushRegistration::apply($user, $this->registration(['player_id' => 'x'], 'ar')));
        $this->assertFalse(PushRegistration::apply($user, $this->registration(['fcm_token' => str_repeat('x', 300)], 'ar')), 'too long to be a token');
    }

    public function test_switching_notifications_off_clears_both_push_ids(): void
    {
        $id = $this->makeAppUser('T push off', '5602000004', ['player_id' => '11111111-2222-3333-4444-555555555557', 'fcm_token' => 'tok-off']);
        $user = $this->partialUser($id);

        $this->assertTrue(PushRegistration::apply($user, $this->registration(['push_optout' => 1])));
        $user->save();

        $row = DB::table('app_users')->find($id);
        $this->assertNull($row->fcm_token);
        $this->assertNull($row->player_id);
    }

    // ---- who gets the push through which channel ----

    private function sender(): object
    {
        return new class {
            use PushNotificationTrait;

            public array $oneSignalCalls = [];
            public ?array $oneSignalAnswer = ['status' => 'OK'];

            public function oneSignal($info, $data = [])
            {
                $this->oneSignalCalls[] = $info;

                return $this->oneSignalAnswer;
            }
        };
    }

    private function fakeFcm(array $answer): object
    {
        $fake = new class([]) extends FcmPush {
            public array $calls = [];
            public array $answer = [];

            public function send(array $targets, array $info, array $data = []): array
            {
                $this->calls[] = $targets;

                return $this->answer;
            }
        };
        $fake->answer = $answer + ['sent' => 0, 'failed' => 0, 'invalid_tokens' => [], 'error' => null];
        $this->app->instance(FcmPush::class, $fake);

        return $fake;
    }

    private function user(?string $member, ?string $player, ?string $fcm, ?string $lang = null): object
    {
        return (object) ['member_id' => $member, 'player_id' => $player, 'fcm_token' => $fcm, 'push_language' => $lang];
    }

    public function test_a_member_with_a_firebase_token_is_reached_through_firebase_and_the_others_through_onesignal(): void
    {
        $fcm = $this->fakeFcm(['sent' => 2]);
        $s = $this->sender();

        $r = $s->pushToUsers([
            $this->user('1', 'p-1', null),
            $this->user('2', null, 'f-2', 'en'),
            $this->user('3', 'p-3-old', 'f-3', 'ar'),     // has both: Firebase wins
            $this->user('4', null, null),                  // no device at all
        ], $this->info(), []);

        $this->assertSame(3, $r['targets']);
        $this->assertSame(['p-1'], $s->oneSignalCalls[0]['player_ids']);
        $this->assertSame([['token' => 'f-2', 'lang' => 'en'], ['token' => 'f-3', 'lang' => 'ar']], $fcm->calls[0]);
        $this->assertNull($r['error']);
    }

    public function test_no_device_means_nothing_is_called(): void
    {
        $fcm = $this->fakeFcm([]);
        $s = $this->sender();

        $r = $s->pushToUsers([$this->user('1', null, null)], $this->info(), []);

        $this->assertSame(0, $r['targets']);
        $this->assertSame([], $s->oneSignalCalls);
        $this->assertSame([], $fcm->calls);
    }

    public function test_dead_firebase_tokens_are_cleared_from_the_accounts(): void
    {
        $id = $this->makeAppUser('T push dead', '5602000005', ['fcm_token' => 'dead-token-1']);
        $this->fakeFcm(['sent' => 0, 'invalid_tokens' => ['dead-token-1'], 'error' => null]);

        $this->sender()->pushToUsers([$this->user('5602000005', null, 'dead-token-1')], $this->info(), []);

        $this->assertNull(DB::table('app_users')->where('id', $id)->value('fcm_token'));
    }

    public function test_it_is_an_error_only_when_every_channel_that_was_tried_failed(): void
    {
        $this->fakeFcm(['error' => 'Every Firebase send failed']);
        $s = $this->sender();
        $s->oneSignalAnswer = ['status' => 'OK'];
        $r = $s->pushToUsers([$this->user('1', 'p-1', null), $this->user('2', null, 'f-2')], $this->info(), []);
        $this->assertNull($r['error'], 'OneSignal worked, so the push went out');

        $s = $this->sender();
        $s->oneSignalAnswer = ['error' => 'OneSignal down'];
        $r = $s->pushToUsers([$this->user('1', 'p-1', null), $this->user('2', null, 'f-2')], $this->info(), []);
        $this->assertStringContainsString('OneSignal down', $r['error']);
        $this->assertStringContainsString('Firebase', $r['error']);

        $s = $this->sender();
        $s->oneSignalAnswer = ['error' => 'OneSignal down'];
        $r = $s->pushToUsers([$this->user('1', 'p-1', null)], $this->info(), []);
        $this->assertStringContainsString('OneSignal down', $r['error'], 'only OneSignal tried, and it failed');
    }

    public function test_the_news_notification_reaches_a_firebase_member_and_is_recorded_for_them(): void
    {
        $id = $this->makeAppUser('T push news', '5602000006', ['fcm_token' => 'news-token', 'push_language' => 'en']);
        $fcm = $this->fakeFcm(['sent' => 1]);

        $request = Request::create('/x', 'POST', ['member_ids' => ['5602000006'], 'title' => 'T news title', 'text' => 'Some text', 'title_ar' => 'عنوان', 'text_ar' => 'نص']);
        (new \App\Listeners\SendPushNotification())->handle(new \App\Events\NewItem($request));

        $this->assertSame([[['token' => 'news-token', 'lang' => 'en']]], $fcm->calls, 'sent through Firebase');
        $notification = \App\Notification::where('title', 'T news title')->first();
        $this->assertNotNull($notification, 'recorded in the CMS notification list');
        $this->assertSame(1, DB::table('users_notifications')->where('notification_id', $notification->id)->where('user_id', $id)->count(), 'and shown in the member\'s in-app list');
    }

    public function test_a_failed_firebase_send_records_nothing(): void
    {
        $this->makeAppUser('T push fail', '5602000007', ['fcm_token' => 'fail-token']);
        $this->fakeFcm(['error' => 'Every Firebase send failed (first: HTTP 500)']);

        $request = Request::create('/x', 'POST', ['member_ids' => ['5602000007'], 'title' => 'T failing title', 'text' => 'Some text']);
        (new \App\Listeners\SendPushNotification())->handle(new \App\Events\NewItem($request));

        $this->assertNull(\App\Notification::where('title', 'T failing title')->first(), 'same as before: a push that went nowhere is not recorded as sent');
    }

    public function test_on_a_test_server_only_the_listed_members_get_a_firebase_push(): void
    {
        config(['services.fcm.only_member_ids' => '0801100103']);
        $fcm = $this->fakeFcm(['sent' => 1]);
        $s = $this->sender();

        $r = $s->pushToUsers([$this->user('801100103', null, 'f-allowed'), $this->user('999', null, 'f-real-member')], $this->info(), []);

        $this->assertSame(1, $r['targets']);
        $this->assertSame([[['token' => 'f-allowed', 'lang' => null]]], $fcm->calls);
    }
}
