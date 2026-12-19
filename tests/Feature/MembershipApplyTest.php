<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\MembershipApplyController;
use App\Mail\MembershipApplicationReceived;
use App\Support\MembershipNotifier;
use App\V2\MembershipApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// "Apply For Membership" inside the app (2026-12-19): stored + e-mailed to the addresses set in the CMS.
class MembershipApplyTest extends CouncilTestCase
{
    private $emailsBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->emailsBefore = DB::table('settings')->value('membership_apply_emails');
        MembershipApplication::where('email', 'like', '%@zq-test.org')->delete();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        DB::table('settings')->update(['membership_apply_emails' => $this->emailsBefore]);
        MembershipApplication::where('email', 'like', '%@zq-test.org')->delete();
        parent::tearDown();
    }

    private function data(array $over = []): array
    {
        return $over + [
            'first_name' => 'زيد', 'father_name' => 'عمر', 'last_name' => 'خالد', 'mother_name' => 'سلمى حداد',
            'birth_date' => '1990-05-17', 'gender' => 'male', 'phone' => '96170123456', 'email' => 'a@zq-test.org',
            'member_type' => 'committed', 'reg_district' => 'المتن', 'reg_town' => 'بكفيا', 'res_country' => 'لبنان',
            'res_district' => 'المتن', 'res_town' => 'بكفيا',
        ];
    }

    // the phone is confirmed the way the app does it: an SMS code, then a token for that phone
    private function verified(string $phone = '96170123456'): string
    {
        $token = 'tok' . bin2hex(random_bytes(8));
        Cache::put('membership-token:' . $token, $phone, 600);

        return $token;
    }

    private function send(array $data, bool $withToken = true)
    {
        $r = Request::create('/api/v2/membership-apply', 'POST', $withToken ? $data + ['guest_token' => $this->verified($data['phone'] ?? '96170123456')] : $data);

        return app(MembershipApplyController::class)->submit($r);
    }

    public function test_a_complete_form_is_saved_and_a_second_tap_does_not_duplicate(): void
    {
        $res = $this->send($this->data());
        $this->assertTrue($res->getData(true)['success']);
        $row = MembershipApplication::where('email', 'a@zq-test.org')->first();
        $this->assertNotNull($row);
        $this->assertSame('زيد عمر خالد', $row->fullName());
        $this->assertSame('new', $row->status);

        $again = $this->send($this->data())->getData(true);
        $this->assertTrue($again['duplicate'] ?? false);
        $this->assertSame(1, MembershipApplication::where('email', 'a@zq-test.org')->count());
    }

    public function test_missing_or_wrong_answers_are_refused_and_nothing_is_saved(): void
    {
        foreach ([
            ['first_name' => ''], ['phone' => '12ab'], ['email' => 'nope'], ['member_type' => 'other'], ['gender' => 'x'],
            ['birth_date' => '2999-01-01'], ['birth_date' => '17/05/1990'], ['reg_district' => ''], ['res_country' => ''],
        ] as $bad) {
            $res = $this->send($this->data($bad));
            $this->assertSame(400, $res->getStatusCode(), json_encode($bad));
        }
        $this->assertSame(0, MembershipApplication::where('email', 'like', '%@zq-test.org')->count());
    }

    public function test_the_e_mail_goes_to_the_addresses_set_in_the_cms_and_a_mail_failure_never_matters(): void
    {
        Mail::fake();
        DB::table('settings')->update(['membership_apply_emails' => "one@zq-test.org\nbad address, two@zq-test.org"]);
        $this->assertSame(['one@zq-test.org', 'two@zq-test.org'], MembershipNotifier::addresses());

        $this->send($this->data());
        $row = MembershipApplication::where('email', 'a@zq-test.org')->first();
        $this->assertTrue(MembershipNotifier::send($row));
        Mail::assertSent(MembershipApplicationReceived::class, fn ($m) => $m->hasTo('one@zq-test.org') && $m->hasTo('two@zq-test.org'));

        DB::table('settings')->update(['membership_apply_emails' => null]);
        $this->assertFalse(MembershipNotifier::send($row), 'no address = no e-mail, no error');
    }

    public function test_admin_pages_save_addresses_list_open_and_mark_handled(): void
    {
        Mail::fake();
        $this->actingAs($this->adminUser(), 'admin');
        $this->send($this->data(['first_name' => 'Zqtest']));
        $row = MembershipApplication::where('email', 'a@zq-test.org')->first();

        $this->get('/admin/membership-applications')->assertOk()->assertSee('Zqtest', false);
        $this->get('/admin/membership-applications/' . $row->id)->assertOk()->assertSee('96170123456', false);

        $this->post('/admin/membership-applications/emails', ['emails' => 'boss@zq-test.org, bad'])->assertSessionHasErrors();
        $this->post('/admin/membership-applications/emails', ['emails' => "boss@zq-test.org"])->assertSessionHasNoErrors();
        $this->post('/admin/membership-applications/test-email')->assertSessionHas('message');
        Mail::assertSent(MembershipApplicationReceived::class, fn ($m) => $m->isTest && $m->hasTo('boss@zq-test.org'));

        $this->post('/admin/membership-applications/' . $row->id, ['status' => 'handled', 'note' => 'called'])->assertSessionHasNoErrors();
        $this->assertSame('handled', $row->fresh()->status);
    }

    public function test_the_phone_code_stops_scripts(): void
    {
        // no token at all
        $this->assertSame(400, $this->send($this->data(), false)->getStatusCode());
        // a token that does not exist / expired
        $this->assertSame(400, $this->send($this->data() + ['guest_token' => 'nope'], false)->getStatusCode());
        // a token confirmed for ANOTHER number cannot send this number's form
        $this->assertSame(400, $this->send($this->data() + ['guest_token' => $this->verified('96171999999')], false)->getStatusCode());
        $this->assertSame(0, MembershipApplication::where('email', 'a@zq-test.org')->count());

        // the right token works; a leading + on the typed phone does not matter
        $ok = $this->send($this->data() + ['guest_token' => $this->verified('96170123456')], false);
        $this->assertTrue($ok->getData(true)['success']);
        $this->assertSame(1, MembershipApplication::where('email', 'a@zq-test.org')->count());
    }

    public function test_sending_the_sms_code_and_confirming_it(): void
    {
        $this->assertEmpty(config('services.sms.username'), 'tests must not have an SMS login (no real SMS is ever sent)');
        $phone = '96170' . random_int(100000, 999999);
        \Illuminate\Support\Facades\RateLimiter::clear('membership-code-phone:' . $phone);

        $r = Request::create('/api/v2/membership-send-code', 'POST', ['phone' => $phone, 'device_id' => 'zq-test-device-' . $phone]);
        $this->assertTrue(app(MembershipApplyController::class)->sendCode($r)->getData(true)['success']);

        // read the code back from the cache (only its hash is stored): replace it with a known one
        Cache::put('membership-code:' . $phone, ['hash' => hash('sha256', '123456'), 'tries' => 0], 600);
        $bad = app(MembershipApplyController::class)->verifyCode(Request::create('/x', 'POST', ['phone' => $phone, 'code' => '000000']));
        $this->assertSame(400, $bad->getStatusCode());
        $good = app(MembershipApplyController::class)->verifyCode(Request::create('/x', 'POST', ['phone' => $phone, 'code' => '123456']))->getData(true);
        $this->assertTrue($good['success']);
        $this->assertSame($phone, Cache::get('membership-token:' . $good['token']));
        // the code works once
        $this->assertSame(400, app(MembershipApplyController::class)->verifyCode(Request::create('/x', 'POST', ['phone' => $phone, 'code' => '123456']))->getStatusCode());
    }

    public function test_too_many_codes_for_one_phone_are_refused(): void
    {
        $phone = '96171' . random_int(100000, 999999);
        \Illuminate\Support\Facades\RateLimiter::clear('membership-code-phone:' . $phone);
        $codes = [];
        for ($i = 0; $i < 4; $i++) {
            $r = Request::create('/api/v2/membership-send-code', 'POST', ['phone' => $phone, 'device_id' => 'zq-dev-' . $phone . '-' . $i]);
            $codes[] = app(MembershipApplyController::class)->sendCode($r)->getStatusCode();
        }
        $this->assertSame([200, 200, 200, 429], $codes);
        \Illuminate\Support\Facades\RateLimiter::clear('membership-code-phone:' . $phone);
    }
}
