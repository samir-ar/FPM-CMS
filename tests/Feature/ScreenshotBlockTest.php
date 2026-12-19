<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\ApiController;
use App\V2\AppUser;
use App\V2\Setting;
use Illuminate\Http\Request;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// CMS control of the app's screenshot block (App Versions -> Screenshots): everyone, or single members (2026-12-19).
class ScreenshotBlockTest extends CouncilTestCase
{
    private $blockBefore;
    private $listBefore;

    protected function setUp(): void
    {
        parent::setUp();
        $this->blockBefore = Setting::query()->value('block_screenshots');
        $this->listBefore = Setting::query()->value('screenshot_allowed_members');
    }

    protected function tearDown(): void
    {
        Setting::query()->update(['block_screenshots' => $this->blockBefore ?? true, 'screenshot_allowed_members' => $this->listBefore]);
        parent::tearDown();
    }

    private function set(bool $block, ?string $list): void
    {
        Setting::query()->update(['block_screenshots' => $block, 'screenshot_allowed_members' => $list]);
    }

    private function asks(string $memberId): bool
    {
        $id = $this->makeAppUser('T Shot', $memberId);
        $r = Request::create('/api/v2/screen-protection', 'POST');
        $r->merge(['user' => AppUser::find($id)]);
        app()->instance('request', $r);

        return app(ApiController::class)->screenProtection($r)->getData(true)['block'];
    }

    public function test_blocked_for_everyone_by_default_and_when_the_list_is_empty(): void
    {
        $this->set(true, null);
        $this->assertTrue(Setting::blockScreenshots());
        $this->assertTrue($this->asks('777000931'));
        $this->assertSame([], Setting::screenshotAllowedIds());
    }

    public function test_only_listed_members_may_take_screenshots_while_the_block_is_on(): void
    {
        $this->set(true, "777000932\n 0777000933 ,\n\n777000932");
        $this->assertSame(['777000932', '777000933'], Setting::screenshotAllowedIds());
        $this->assertFalse($this->asks('777000932'), 'listed member');
        $this->assertFalse($this->asks('0777000933'), 'leading zero must not matter');
        $this->assertTrue($this->asks('777000934'), 'not listed');
    }

    public function test_switching_off_allows_everyone_and_the_list_does_not_matter(): void
    {
        $this->set(false, '777000935');
        $this->assertFalse(Setting::blockScreenshots());
        $this->assertFalse($this->asks('777000936'));
    }

    public function test_the_update_check_carries_the_global_switch_and_keeps_its_old_fields(): void
    {
        $this->set(true, null);
        $d = app(ApiController::class)->appVersions()->getData(true);
        $this->assertTrue($d['block_screenshots']);
        foreach (['android_version', 'ios_version', 'force_update_ios', 'force_update_android', 'update_title', 'update_message'] as $k) {
            $this->assertArrayHasKey($k, $d);
        }

        $this->set(false, null);
        $this->assertFalse(app(ApiController::class)->appVersions()->getData(true)['block_screenshots']);
    }

    public function test_an_admin_can_save_the_switch_and_the_member_list(): void
    {
        $s = Setting::first();
        $this->actingAs($this->adminUser(), 'admin');
        $base = [
            'android_version' => $s->android_version ?: '1', 'ios_version' => $s->ios_version ?: '1',
            'update_title' => $s->update_title ?: 't', 'update_message' => $s->update_message ?: 'm',
        ];

        $this->put('/admin/app-versions/update', $base + ['block_screenshots' => '1', 'screenshot_allowed_members' => "777000937\n777000938"])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Setting::blockScreenshots());
        $this->assertSame(['777000937', '777000938'], Setting::screenshotAllowedIds());

        $this->put('/admin/app-versions/update', $base + ['screenshot_allowed_members' => ''])->assertSessionHasNoErrors();
        $this->assertFalse(Setting::blockScreenshots(), 'an unticked box = allowed for everyone');
        $this->assertSame([], Setting::screenshotAllowedIds());

        $this->put('/admin/app-versions/update', $base + ['block_screenshots' => '1', 'screenshot_allowed_members' => 'abc'])
            ->assertSessionHasErrors('screenshot_allowed_members');

        $this->get('/admin/app-versions')->assertOk()->assertSee('Block screenshots and screen recording', false);
    }
}
