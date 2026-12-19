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

    // a real picture is asked for, and its answer is read from the cache the way the server stored it
    private function captcha(): array
    {
        $c = app(MembershipApplyController::class)->captcha()->getData(true);

        return ['captcha_token' => $c['token'], 'captcha_code' => Cache::get('membership-captcha:' . $c['token'])];
    }

    private function send(array $data, bool $withCaptcha = true)
    {
        $r = Request::create('/api/v2/membership-apply', 'POST', $withCaptcha ? $data + $this->captcha() : $data);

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

    public function test_the_picture_check_stops_scripts_and_each_picture_works_only_once(): void
    {
        // no answer at all
        $this->assertSame(400, $this->send($this->data(), false)->getStatusCode());

        // a wrong answer, then the right answer to the SAME picture is refused too (the picture is burned)
        $c = $this->captcha();
        $wrong = $this->data() + ['captcha_token' => $c['captcha_token'], 'captcha_code' => '00000'];
        $this->assertSame(400, $this->send($wrong, false)->getStatusCode());
        $this->assertSame(400, $this->send($this->data() + $c, false)->getStatusCode(), 'a burned picture cannot be reused');
        $this->assertSame(0, MembershipApplication::where('email', 'a@zq-test.org')->count());

        // the right answer works once; Arabic digits are accepted
        $c = $this->captcha();
        $arabic = strtr($c['captcha_code'], ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩']);
        $ok = $this->send($this->data(), false);
        $this->assertSame(400, $ok->getStatusCode());
        $this->assertTrue($this->send($this->data(['captcha_token' => $c['captcha_token'], 'captcha_code' => $arabic]), false)->getData(true)['success']);
        $this->assertSame(1, MembershipApplication::where('email', 'a@zq-test.org')->count());
    }

    public function test_the_picture_is_a_valid_png_of_the_expected_size(): void
    {
        $c = app(MembershipApplyController::class)->captcha()->getData(true);
        $png = base64_decode($c['image'], true);
        $this->assertSame("\x89PNG\r\n\x1a\n", substr($png, 0, 8));
        $info = getimagesizefromstring($png);
        $this->assertSame([190, 64], [$info[0], $info[1]]);
        $this->assertSame(1, preg_match('/^[a-f0-9]{32}$/', $c['token']));
    }
}
