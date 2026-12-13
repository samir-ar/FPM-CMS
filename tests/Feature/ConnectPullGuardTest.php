<?php

namespace Tests\Feature;

use App\Http\Middleware\ConnectPullGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

// Anti-scraping for the FPM Workspace: hourly + daily caps per member, the heavy-use warning, the audit log of lookups.
class ConnectPullGuardTest extends TestCase
{
    private function pull(string $kind, string $memberId, array $input = []): \Symfony\Component\HttpFoundation\Response
    {
        $request = Request::create('/api/v2/connect-committees-member', 'POST', $input);
        $request->user = (object) ['member_id' => $memberId];

        return (new ConnectPullGuard())->handle($request, fn() => response()->json(['ok' => true]), $kind);
    }

    private function clear(string $memberId): void
    {
        foreach (array_keys(ConnectPullGuard::CAPS) as $k) {
            RateLimiter::clear("connect-pull:$k:hour:$memberId");
            RateLimiter::clear("connect-pull:$k:day:$memberId");
        }
    }

    public function test_lookups_stop_at_the_hourly_cap_and_the_refusal_is_logged(): void
    {
        $this->clear('990001');
        Log::spy();
        $perHour = ConnectPullGuard::CAPS['lookup'][0];
        for ($i = 0; $i < $perHour; $i++) {
            $this->assertSame(200, $this->pull('lookup', '990001', ['party_number' => '12345'])->getStatusCode());
        }
        $r = $this->pull('lookup', '990001', ['party_number' => '12345']);
        $this->assertSame(429, $r->getStatusCode());
        $this->assertSame('too_many_attempts', json_decode($r->getContent(), true)['error']);
        $this->assertNotEmpty($r->headers->get('Retry-After'));
        Log::shouldHaveReceived('warning')->with('connect_pull_rate_limited', \Mockery::type('array'))->once();
        $this->clear('990001');
    }

    public function test_another_member_is_not_affected(): void
    {
        $this->clear('990002');
        $this->clear('990003');
        for ($i = 0; $i < ConnectPullGuard::CAPS['lookup'][0]; $i++) {
            $this->pull('lookup', '990002');
        }
        $this->assertSame(429, $this->pull('lookup', '990002')->getStatusCode());
        $this->assertSame(200, $this->pull('lookup', '990003')->getStatusCode());
        $this->clear('990002');
        $this->clear('990003');
    }

    public function test_the_daily_cap_holds_a_patient_scraper_even_under_the_hourly_cap(): void
    {
        $this->clear('990004');
        $day = ConnectPullGuard::CAPS['lookup'][1];
        // pretend an earlier part of the day already used the whole daily allowance
        for ($i = 0; $i < $day; $i++) {
            RateLimiter::hit('connect-pull:lookup:day:990004', 86400);
        }
        Log::spy();
        $this->assertSame(429, $this->pull('lookup', '990004')->getStatusCode());
        Log::shouldHaveReceived('warning')->with('connect_pull_daily_cap', \Mockery::type('array'))->once();
        $this->clear('990004');
    }

    public function test_the_heavy_use_warning_is_written_once_at_80_percent_of_the_day(): void
    {
        $this->clear('990005');
        $day = ConnectPullGuard::CAPS['lookup'][1];
        $at = (int) floor($day * 0.8);
        for ($i = 0; $i < $at - 1; $i++) {
            RateLimiter::hit('connect-pull:lookup:day:990005', 86400);
        }
        Log::spy();
        $this->pull('lookup', '990005');   // this one is pull number $at
        $this->pull('lookup', '990005');   // and one more: the warning must not repeat
        Log::shouldHaveReceived('warning')->with('connect_pull_heavy_use', \Mockery::on(fn($c) => $c['pulls_today'] === $at && $c['member_id'] === '990005'))->once();
        $this->clear('990005');
    }

    public function test_a_lookup_leaves_an_audit_line_with_who_and_what_but_a_plain_read_does_not(): void
    {
        $this->clear('990006');
        Log::spy();
        $this->pull('lookup', '990006', ['party_number' => '777']);
        Log::shouldHaveReceived('info')->with('connect_pull', \Mockery::on(fn($c) => $c['member_id'] === '990006' && $c['kind'] === 'lookup' && $c['target'] === '777'))->once();
        $this->pull('read', '990006');
        Log::shouldHaveReceived('info')->once();   // still only the lookup line
        $this->clear('990006');
    }

    public function test_every_workspace_read_route_carries_the_guard_and_the_sensitive_ones_a_tighter_one(): void
    {
        $lookups = ['connect-committees-member', 'connect-offices-member', 'connect-local-bodies-member', 'connect-applications-lookup'];
        $files = ['connect-minutes-file', 'connect-referrals-file', 'connect-committees-circular-file', 'connect-local-bodies-circular-file',
            'connect-offices-photo', 'connect-case-reports-export', 'connect-case-followers-export', 'connect-applications-file'];
        $seen = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (strpos($uri, 'api/v2/connect-') !== 0) {
                continue;
            }
            $mw = $route->gatherMiddleware();
            $isWrite = in_array('sealed', $mw, true);
            $name = substr($uri, strlen('api/v2/'));
            if (!$isWrite) {
                $seen++;
                $this->assertContains('connect-pull:read', $mw, "$uri has no daily cap");
            }
            if (in_array($name, $lookups, true)) {
                $this->assertContains('connect-pull:lookup', $mw, "$uri lookup cap missing");
            }
            if (in_array($name, $files, true)) {
                $this->assertContains('connect-pull:file', $mw, "$uri file cap missing");
            }
        }
        $this->assertGreaterThan(40, $seen);
    }
}
