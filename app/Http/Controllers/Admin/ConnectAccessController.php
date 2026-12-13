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

    // extra Yes/No columns of the table: key in the row => heading
    public const AREA_COLUMNS = [
        'committees' => 'Committees',
        'offices' => 'Offices',
        'local_bodies' => 'Local bodies',
        'case_reports' => 'Tawasoul',
        'case_followers' => 'Town followers',
        'applications' => 'Personal-info forms',
    ];

    public function index()
    {
        $access = ConnectStaffAccess::orderBy('member_id')->get();
        // names come from the party member list (fpm_users keeps the id as a number, so the clean id matches)
        $names = DB::table('fpm_users')->whereIn('MemberId', $access->pluck('member_id')->all())->pluck('UserFullName', 'MemberId');
        $blocked = DB::table('connect_workspace_blocks')->pluck('member_id')->flip();
        $rows = $access->map(function ($a) use ($names, $blocked) {
            $p = (array) $a->perms;
            $on = fn($area, array $keys) => (bool) collect($keys)->first(fn($k) => !empty($p[$area][$k]));

            return [
                'member_id' => $a->member_id,
                'name' => $names[$a->member_id] ?? $names[(int) $a->member_id] ?? '',
                'roles' => implode(', ', (array) $a->roles),
                'blocked' => isset($blocked[$a->member_id]),
                'minutes' => $on('minutes', ['show', 'view']),
                'referrals' => $on('referrals', ['show', 'view', 'my']),
                // the other Workspace screens (same rule as the app's tile: ConnectStaffAccess::visibleFor 'view')
                'committees' => $on('committees', ['judicial', 'central', 'my']),
                'offices' => $on('offices', ['all', 'my']),
                'local_bodies' => $on('local_bodies', ['all', 'my']),
                'case_reports' => $on('case_reports', ['view']),
                'case_followers' => $on('case_reports', ['view']) && !empty($p['case_reports']['followers']['view']),
                'applications' => $on('applications', ['view']),
            ];
        });

        return view('cms.connect_access.index')->with([
            'layout' => 'layouts.cms',
            'members' => $access->count(),
            'blockedCount' => $blocked->count(),
            'rows' => $rows,
            'areaColumns' => self::AREA_COLUMNS,
            'runs' => DB::table('connect_staff_sync_runs')->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    // Switch the whole Workspace off / on for one member. Only for members who are in our access list.
    public function workspace(Request $request)
    {
        $data = $request->validate(['member_id' => ['required', 'regex:/^[0-9]{1,32}$/'], 'enabled' => 'required|in:0,1']);
        $id = $data['member_id'];
        if (!ConnectStaffAccess::where('member_id', $id)->exists() && !DB::table('connect_workspace_blocks')->where('member_id', $id)->exists()) {
            return redirect()->route('admin.connect-access.index')->with('error', 'That member is not in the list.');
        }
        if ((string) $data['enabled'] === '1') {
            DB::table('connect_workspace_blocks')->where('member_id', $id)->delete();
        } else {
            DB::table('connect_workspace_blocks')->updateOrInsert(['member_id' => $id], ['blocked_by' => optional($request->user())->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        Log::info('connect_workspace_switch', ['member_id' => $id, 'enabled' => (string) $data['enabled'] === '1', 'admin_id' => optional($request->user())->id, 'ip' => $request->ip()]);

        return redirect()->route('admin.connect-access.index')->with('message', (string) $data['enabled'] === '1'
            ? "Workspace is ON again for member $id. They see it when they reopen the app (if FPM Connect allows)."
            : "Workspace is OFF for member $id. They stop seeing it when they reopen the app.");
    }

    // Switch the Workspace off / on for EVERY member currently in the access list (ON removes every switch, including old ones).
    public function workspaceAll(Request $request)
    {
        $data = $request->validate(['enabled' => 'required|in:0,1']);
        $adminId = optional($request->user())->id;
        if ((string) $data['enabled'] === '1') {
            $n = DB::table('connect_workspace_blocks')->count();
            DB::table('connect_workspace_blocks')->delete();
            $msg = "Workspace is ON again for everyone ($n switches removed). Members see it when they reopen the app (if FPM Connect allows).";
        } else {
            $ids = ConnectStaffAccess::pluck('member_id');
            $have = DB::table('connect_workspace_blocks')->pluck('member_id')->flip();
            $new = $ids->reject(fn($id) => isset($have[$id]))->map(fn($id) => ['member_id' => $id, 'blocked_by' => $adminId, 'created_at' => now(), 'updated_at' => now()])->values()->all();
            foreach (array_chunk($new, 200) as $chunk) {
                DB::table('connect_workspace_blocks')->insert($chunk);
            }
            $n = $ids->count();
            $msg = "Workspace is OFF for all $n members in the list. New members who appear later are ON until you switch them.";
        }
        Log::info('connect_workspace_switch_all', ['enabled' => (string) $data['enabled'] === '1', 'members' => $n, 'admin_id' => $adminId, 'ip' => $request->ip()]);

        return redirect()->route('admin.connect-access.index')->with('message', $msg);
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
