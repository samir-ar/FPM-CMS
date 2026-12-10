<?php

namespace App\Http\Controllers\Admin;

use App\ConnectStaffAccess;
use App\Http\Controllers\Controller;
use App\Support\ConnectStaffSync;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

// "FPM Connect Access" (Administration): a "Refresh now" button for the list of members who may see Minutes and
// Referrals in the app. The list refreshes by itself at 07:00, 13:00 and 19:00; this is for when someone's role was
// just changed in FPM Connect and should show in the app now. Same safe refresh as the automatic one: an incomplete or
// suspicious answer is refused and the last good list stays.
class ConnectAccessController extends Controller
{
    // two clicks within this many seconds only run once (double-click / impatient second click)
    private const MIN_SECONDS_BETWEEN_RUNS = 20;

    public function index()
    {
        return view('cms.connect_access.index')->with([
            'layout' => 'layouts.cms',
            'members' => ConnectStaffAccess::count(),
            'runs' => DB::table('connect_staff_sync_runs')->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function refresh(Request $request)
    {
        $last = DB::table('connect_staff_sync_runs')->orderByDesc('id')->value('ran_at');
        if ($last && Carbon::parse($last)->gt(now()->subSeconds(self::MIN_SECONDS_BETWEEN_RUNS))) {
            return redirect()->route('admin.connect-access.index')
                ->with('message', 'The list was refreshed a few seconds ago. Wait a moment before refreshing again.');
        }

        $r = app(ConnectStaffSync::class)->run('admin');
        Log::info('connect_access_refresh', ['ok' => $r['ok'], 'rows' => $r['rows'], 'admin_id' => optional($request->user())->id, 'ip' => $request->ip()]);

        if ($r['ok']) {
            return redirect()->route('admin.connect-access.index')
                ->with('message', "Refreshed: {$r['rows']} members have FPM Connect access ({$r['ambiguous']} left out as ambiguous). Members see the change when they reopen the app.");
        }

        return redirect()->route('admin.connect-access.index')
            ->with('error', 'Not refreshed, the last good list was kept. Reason: ' . $r['message']);
    }
}
