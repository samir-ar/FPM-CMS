<?php

namespace Tests\Feature;

use App\Http\Repositories\V2\RegistrationRepository;
use App\Support\MemberId;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// A member id typed with or without a leading 0 is the same member: one stored form, no leading zeros.
class LoginLeadingZeroTest extends CouncilTestCase
{
    public function test_the_member_id_is_cleaned_to_one_form(): void
    {
        $this->assertSame('100100235', MemberId::normalize('0100100235'));
        $this->assertSame('100100235', MemberId::normalize('100100235'));
        $this->assertSame('801100103', MemberId::normalize('00801100103'));
        $this->assertSame('100100235', MemberId::normalize(' 0100100235 '), 'spaces are dropped');
        $this->assertSame('100100235', MemberId::normalize("0100 100 235"), 'spaces inside are dropped');
        $this->assertSame('100100235', MemberId::normalize('٠١٠٠١٠٠٢٣٥'), 'Arabic digits');
        $this->assertSame('100100235', MemberId::normalize('۰۱۰۰۱۰۰۲۳۵'), 'Persian digits');
        $this->assertSame('100100235', MemberId::normalize("\u{200F}0100100235\u{200E}"), 'invisible direction marks');
        $this->assertSame('100100235', MemberId::normalize(100100235), 'a number');
        $this->assertSame('000', MemberId::normalize('000'), 'all zeros stay as typed');
        $this->assertSame('', MemberId::normalize(''));
        $this->assertSame('12ab', MemberId::normalize('12ab'), 'not a number: left as typed');
        $this->assertSame('0', MemberId::normalize('0'));
    }

    private function loginMember(): array
    {
        $fpm = DB::table('fpm_users')->whereNotNull('MobileNumber')->where('MobileNumber', '!=', '')->where('member_status', 1)->orderBy('id')->first();
        if (!$fpm) {
            $this->markTestSkipped('Needs an active fpm_users row with a mobile number.');
        }
        $member = ltrim((string) $fpm->MemberId, '0');
        RateLimiter::clear('otp-send:' . $member);
        // clear every account of this member, whichever way the id is written
        DB::table('app_users')->whereRaw("TRIM(LEADING '0' FROM member_id) = ?", [$member])->update(['deleted_at' => now()]);

        $this->partialMock(RegistrationRepository::class, function ($m) {
            $m->shouldAllowMockingProtectedMethods();
            $m->shouldReceive('deliverSms')->andReturnNull();
        });

        return [$member, (string) $fpm->MobileNumber];
    }

    private function activeAccounts(string $member)
    {
        return DB::table('app_users')->whereRaw("TRIM(LEADING '0' FROM member_id) = ?", [$member])->whereNull('deleted_at')->get();
    }

    public function test_signing_in_with_a_leading_zero_stores_the_id_without_it(): void
    {
        [$member, $phone] = $this->loginMember();

        $this->postJson('/api/v2/send-verification', ['member_id' => '0' . $member, 'phone_number' => $phone, 'platform' => 'android', 'build_number' => 999999999])->assertOk();

        $accounts = $this->activeAccounts($member);
        $this->assertCount(1, $accounts);
        $this->assertSame($member, $accounts[0]->member_id, 'stored without the zero');

        RateLimiter::clear('otp-send:' . $member);
    }

    public function test_signing_in_without_the_zero_corrects_an_account_stored_with_it(): void
    {
        [$member, $phone] = $this->loginMember();
        $id = $this->makeAppUser('T zero-padded', '0' . $member, ['phone_number' => ltrim($phone, '+')]);

        $this->postJson('/api/v2/send-verification', ['member_id' => $member, 'phone_number' => $phone, 'platform' => 'android', 'build_number' => 999999999])->assertOk();

        $accounts = $this->activeAccounts($member);
        $this->assertCount(1, $accounts, 'the same account, no second one');
        $this->assertSame($id, (int) $accounts[0]->id);
        $this->assertSame($member, $accounts[0]->member_id, 'now stored without the zero');
        $this->assertNotEmpty($accounts[0]->qr_code, 'the QR code was made again from the clean id');

        RateLimiter::clear('otp-send:' . $member);
    }

    public function test_both_ways_of_typing_the_id_share_one_code_request_limit(): void
    {
        [$member, $phone] = $this->loginMember();

        foreach (['0' . $member, $member, '00' . $member] as $typed) {
            $this->postJson('/api/v2/send-verification', ['member_id' => $typed, 'phone_number' => $phone, 'platform' => 'android', 'build_number' => 999999999])->assertOk();
        }
        $this->postJson('/api/v2/send-verification', ['member_id' => '0' . $member, 'phone_number' => $phone, 'platform' => 'android', 'build_number' => 999999999])->assertStatus(429);

        $this->assertCount(1, $this->activeAccounts($member), 'still one account');

        RateLimiter::clear('otp-send:' . $member);
    }
}
