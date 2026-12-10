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
}
