<?php

namespace App\Http\Middleware;

use App\Support\MemberId;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

// Anti-scraping for the FPM Workspace (2026-12-13), the same idea as the directory pulls (guardDirectoryPull):
// besides the per-minute limit (MemberThrottle) every signed-in member gets an HOURLY and a DAILY cap per kind of pull,
// and the sensitive pulls are written to the log, so a stolen login that reads patiently all day is stopped and seen.
//   read   = lists, details, forms (many small pages)            -> loose cap
//   lookup = one member's personal details by party number       -> tight cap (this is the register-copying route)
//   file   = exports, PDF/Word, photos, attachments              -> tight cap
// Log lines (storage/logs/laravel-*.log), search "connect_pull":
//   connect_pull              info     every lookup / file pull (who, what, from where)
//   connect_pull_heavy_use    warning  once, when a member passes 80% of the daily cap
//   connect_pull_rate_limited warning  the hourly cap was hit (request refused, 429)
//   connect_pull_daily_cap    warning  the daily cap was hit (request refused, 429)
// Runs after the sign-in check and the app signature (it needs the member).
class ConnectPullGuard
{
    // kind => [per hour, per day]
    public const CAPS = [
        'read' => [600, 3000],
        'lookup' => [40, 150],
        'file' => [30, 150],
    ];

    public function handle(Request $request, Closure $next, $kind = 'read')
    {
        [$perHour, $perDay] = self::CAPS[$kind] ?? self::CAPS['read'];
        $member = $request->user ?? null;
        $who = $member ? MemberId::normalize($member->member_id) : 'ip:' . $request->ip();
        $hourKey = "connect-pull:$kind:hour:$who";
        $dayKey = "connect-pull:$kind:day:$who";
        $context = ['member_id' => $who, 'kind' => $kind, 'endpoint' => $request->route() ? $request->route()->uri() : $request->path(), 'ip' => $request->ip()];

        if (RateLimiter::tooManyAttempts($dayKey, $perDay)) {
            Log::warning('connect_pull_daily_cap', $context);

            return $this->refuse($dayKey, 'لقد بلغت الحد اليومي لهذه العملية، يرجى المحاولة غداً.');
        }
        if (RateLimiter::tooManyAttempts($hourKey, $perHour)) {
            Log::warning('connect_pull_rate_limited', $context);

            return $this->refuse($hourKey, 'لقد أجريت عدداً كبيراً من العمليات خلال الساعة الأخيرة، يرجى المحاولة بعد قليل.');
        }

        RateLimiter::hit($hourKey, 3600);
        $today = RateLimiter::hit($dayKey, 86400);

        // the alert: ONE warning the moment a member passes 80% of the daily cap, well before the cap itself
        if ($today === (int) floor($perDay * 0.8)) {
            Log::warning('connect_pull_heavy_use', $context + ['pulls_today' => $today, 'daily_cap' => $perDay]);
        }
        // the audit trail of the sensitive pulls (who looked up which member number / pulled which file)
        if ($kind !== 'read') {
            Log::info('connect_pull', $context + ['pulls_today' => $today, 'target' => $request->input('party_number', $request->input('member_id', $request->input('id')))]);
        }

        return $next($request);
    }

    private function refuse(string $key, string $message)
    {
        return response()->json(['error' => 'too_many_attempts', 'message' => $message], 429, ['Retry-After' => RateLimiter::availableIn($key)]);
    }
}
