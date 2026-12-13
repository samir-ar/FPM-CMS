<?php

namespace Tests\Feature;

use App\Support\FpmConnectGateway;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// "FPM Connect Access" (Administration): the Refresh now button. FPM Connect itself is never called for real.
class ConnectAccessPageTest extends CouncilTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_sync_runs')->delete();
    }

    protected function tearDown(): void
    {
        DB::table('connect_staff_sync_runs')->delete();
        parent::tearDown();
    }

    public function test_the_page_opens_for_an_admin_and_lists_the_runs(): void
    {
        DB::table('connect_staff_sync_runs')->insert(['ok' => 1, 'rows' => 100, 'ambiguous' => 2, 'trigger' => 'schedule', 'message' => null, 'ran_at' => now()->subHours(3)]);
        $html = $this->actingAs($this->adminUser(), 'admin')->get(route('admin.connect-access.index', [], false))->assertOk()->getContent();

        $this->assertStringContainsString('Refresh now', $html);
        $this->assertStringContainsString('Automatic', $html);
    }

    public function test_a_refused_refresh_is_shown_and_keeps_the_list(): void
    {
        // FPM Connect not reachable / not configured: the refusal is recorded and shown, nothing breaks
        $this->mock(FpmConnectGateway::class, function ($m) {
            $m->shouldReceive('staffSnapshot')->andThrow(new \RuntimeException('FPM Connect did not answer'));
        });
        $this->actingAs($this->adminUser(), 'admin')->post(route('admin.connect-access.refresh', [], false))
            ->assertRedirect(route('admin.connect-access.index', [], false));

        $run = DB::table('connect_staff_sync_runs')->orderByDesc('id')->first();
        $this->assertSame(0, (int) $run->ok);
        $this->assertSame('admin', $run->trigger);
        $html = $this->actingAs($this->adminUser(), 'admin')->get(route('admin.connect-access.index', [], false))->getContent();
        $this->assertStringContainsString('refused', $html);
    }

    public function test_two_quick_clicks_only_run_once(): void
    {
        $this->mock(FpmConnectGateway::class, function ($m) {
            $m->shouldReceive('staffSnapshot')->once()->andThrow(new \RuntimeException('FPM Connect did not answer'));
        });
        $admin = $this->adminUser();
        $this->actingAs($admin, 'admin')->post(route('admin.connect-access.refresh', [], false));
        $this->actingAs($admin, 'admin')->post(route('admin.connect-access.refresh', [], false))
            ->assertSessionHas('message');

        $this->assertSame(1, DB::table('connect_staff_sync_runs')->count());
    }

    public function test_the_page_lists_the_members_with_access_and_their_roles(): void
    {
        DB::table('connect_staff_access')->where('member_id', '987650001')->delete();
        DB::table('connect_staff_access')->insert([
            'member_id' => '987650001', 'fpm_user_id' => 9876, 'roles' => json_encode(['Event Planner']),
            'perms' => json_encode(['minutes' => [], 'referrals' => ['show' => true, 'view' => true]]),
            'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        try {
            $html = $this->actingAs($this->adminUser(), 'admin')->get(route('admin.connect-access.index', [], false))->assertOk()->getContent();
            $this->assertStringContainsString('987650001', $html);
            $this->assertStringContainsString('Event Planner', $html);
        } finally {
            DB::table('connect_staff_access')->where('member_id', '987650001')->delete();
        }
    }

    public function test_the_page_shows_a_column_for_every_workspace_screen(): void
    {
        DB::table('connect_staff_access')->where('member_id', '987650002')->delete();
        \App\ConnectStaffAccess::create(['member_id' => '987650002', 'fpm_user_id' => 9877, 'roles' => ['TawasoulAdmin'],
            'perms' => ['committees' => ['central' => true], 'case_reports' => ['view' => true, 'followers' => ['view' => true]]]]);
        try {
            $r = $this->actingAs($this->adminUser(), 'admin')->get(route('admin.connect-access.index', [], false))->assertOk();
            $html = $r->getContent();
            foreach (['Committees', 'Offices', 'Local bodies', 'Tawasoul', 'Town followers', 'Personal-info forms'] as $h) {
                $this->assertStringContainsString('<th>' . $h . '</th>', $html);
            }
            $row = collect($r->viewData('rows'))->firstWhere('member_id', '987650002');
            $this->assertTrue($row['committees']);
            $this->assertTrue($row['case_reports']);
            $this->assertTrue($row['case_followers']);
            $this->assertFalse($row['offices']);
            $this->assertFalse($row['local_bodies']);
            $this->assertFalse($row['applications']);
        } finally {
            DB::table('connect_staff_access')->where('member_id', '987650002')->delete();
        }
    }

    public function test_the_workspace_switch_hides_everything_and_survives_a_refresh(): void
    {
        DB::table('connect_staff_access')->where('member_id', '777000555')->delete();
        DB::table('connect_workspace_blocks')->delete();
        \App\ConnectStaffAccess::create(['member_id' => '777000555', 'fpm_user_id' => 5, 'roles' => [], 'perms' => ['minutes' => ['show' => true], 'offices' => ['all' => true]]]);
        $admin = $this->adminUser();

        $this->assertTrue(\App\ConnectStaffAccess::visibleFor('777000555')['minutes']['view']);

        $this->actingAs($admin, 'admin')->post(route('admin.connect-access.workspace', [], false), ['member_id' => '777000555', 'enabled' => 0])
            ->assertRedirect(route('admin.connect-access.index', [], false));
        $v = \App\ConnectStaffAccess::visibleFor('777000555');
        $this->assertFalse($v['minutes']['view']);
        $this->assertFalse($v['offices']['view']);
        $html = $this->actingAs($admin, 'admin')->get(route('admin.connect-access.index', [], false))->getContent();
        $this->assertStringContainsString('Turn on', $html);

        // the access row itself is untouched, so a refresh from FPM Connect cannot undo the switch
        $this->assertSame(1, DB::table('connect_staff_access')->where('member_id', '777000555')->count());

        $this->actingAs($admin, 'admin')->post(route('admin.connect-access.workspace', [], false), ['member_id' => '777000555', 'enabled' => 1]);
        $this->assertTrue(\App\ConnectStaffAccess::visibleFor('777000555')['minutes']['view']);

        $this->actingAs($admin, 'admin')->post(route('admin.connect-access.workspace', [], false), ['member_id' => '999999999', 'enabled' => 0])
            ->assertSessionHas('error');
        $this->assertSame(0, DB::table('connect_workspace_blocks')->count());

        DB::table('connect_staff_access')->where('member_id', '777000555')->delete();
    }

    public function test_turn_all_off_and_on(): void
    {
        DB::table('connect_staff_access')->delete();
        DB::table('connect_workspace_blocks')->delete();
        foreach (['777000601', '777000602', '777000603'] as $i => $m) {
            \App\ConnectStaffAccess::create(['member_id' => $m, 'fpm_user_id' => 60 + $i, 'roles' => [], 'perms' => ['minutes' => ['show' => true]]]);
        }
        DB::table('connect_workspace_blocks')->insert(['member_id' => '777000602', 'created_at' => now(), 'updated_at' => now()]);   // one already off
        $admin = $this->adminUser();

        $this->actingAs($admin, 'admin')->post(route('admin.connect-access.workspace-all', [], false), ['enabled' => 0])->assertSessionHas('message');
        $this->assertSame(3, DB::table('connect_workspace_blocks')->count());
        foreach (['777000601', '777000602', '777000603'] as $m) {
            $this->assertFalse(\App\ConnectStaffAccess::visibleFor($m)['minutes']['view']);
        }
        $this->assertStringContainsString('3</strong> of 3', $this->actingAs($admin, 'admin')->get(route('admin.connect-access.index', [], false))->getContent());

        $this->actingAs($admin, 'admin')->post(route('admin.connect-access.workspace-all', [], false), ['enabled' => 1]);
        $this->assertSame(0, DB::table('connect_workspace_blocks')->count());
        $this->assertTrue(\App\ConnectStaffAccess::visibleFor('777000601')['minutes']['view']);

        DB::table('connect_staff_access')->delete();
    }
}
