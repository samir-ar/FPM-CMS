<?php

namespace App\Http\Middleware;

use App\Support\MemberId;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

// A per-minute limit for EACH signed-in member and EACH action (2026-12-08, FPM Connect routes). Laravel's own
// 'throttle:N,1' does not know our app sign-in, so it counted every route together for everyone on one internet address.
// Runs after the sign-in check and the app signature.
class MemberThrottle
{
    public function handle(Request $request, Closure $next, $max)
    {
        $member = $request->user ?? null;
        $who = $member ? MemberId::normalize($member->member_id) : 'ip:' . $request->ip();
        $key = 'member-throttle:' . $who . ':' . $request->route()->uri();

        if (RateLimiter::tooManyAttempts($key, (int) $max)) {
            return response()->json(['error' => 'too_many_attempts'], 429, ['Retry-After' => RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);

        return $next($request);
    }
}
