<?php

namespace App;

use App\Support\MemberId;
use Illuminate\Database\Eloquent\Model;

// One row = one member who has an active FPM Connect account (see the migration). Refreshed only by ConnectStaffSync.
class ConnectStaffAccess extends Model
{
    protected $table = 'connect_staff_access';
    protected $guarded = ['id'];
    protected $casts = ['roles' => 'array', 'perms' => 'array', 'synced_at' => 'datetime'];

    public static function forMember($memberId): ?self
    {
        $id = MemberId::normalize($memberId);

        return $id === '' ? null : static::where('member_id', $id)->first();
    }

    /** True when an admin switched the whole Workspace off for this member (FPM Connect Access page). */
    public static function workspaceBlocked($memberId): bool
    {
        $id = MemberId::normalize($memberId);

        return $id !== '' && \Illuminate\Support\Facades\DB::table('connect_workspace_blocks')->where('member_id', $id)->exists();
    }

    // What the app may show. Everything false when there is no row (fail closed) or when the admin switched the Workspace off.
    public static function visibleFor($memberId): array
    {
        $row = static::workspaceBlocked($memberId) ? null : static::forMember($memberId);
        $p = $row ? (array) $row->perms : [];
        $flag = fn($area, $k) => (bool) ($p[$area][$k] ?? false);

        return [
            'minutes' => [
                'view' => $flag('minutes', 'show') || $flag('minutes', 'view'),
                'create' => $flag('minutes', 'create'),
                'edit' => $flag('minutes', 'edit'),
                'delete' => $flag('minutes', 'delete'),
                'print' => $flag('minutes', 'print'),
                'stats' => $flag('minutes', 'stats'),   // monthly counts per department (sees all minutes)
            ],
            'referrals' => [
                // 'view' = the tile; 'list' = all referrals; 'detail' = open one (in FPM Connect "my referrals" needs only a login)
                'view' => $flag('referrals', 'show') || $flag('referrals', 'view') || $flag('referrals', 'my'),
                'list' => $flag('referrals', 'show'),
                'detail' => $flag('referrals', 'view'),
                'create' => $flag('referrals', 'create'),
                'transfer' => $flag('referrals', 'transfer'),
                'print' => $flag('referrals', 'print'),
                'my' => $flag('referrals', 'my'),
            ],
            // District bodies + central committees (read only). 'view' = the tile; judicial / central / my = which door is open
            'committees' => [
                'view' => $flag('committees', 'judicial') || $flag('committees', 'central') || $flag('committees', 'my'),
                'judicial' => $flag('committees', 'judicial'),
                'central' => $flag('committees', 'central'),
                'my' => $flag('committees', 'my'),
                // writes (2026-12-12): the button may show; FPM Connect checks every call again
                'decide' => $flag('committees', 'approve_follower') || $flag('committees', 'approve_secretariat'),
                'edit' => $flag('committees', 'edit'),
                'edit_my' => $flag('committees', 'edit_my'),
                'review_drafts' => $flag('committees', 'review_drafts'),
                'create' => $flag('committees', 'create'),
                'publish' => $flag('committees', 'publish'),
                'send_to_rating' => $flag('committees', 'send_to_rating'),
                'rate' => $flag('committees', 'rate'),
                'change_active' => $flag('committees', 'change_active'),
                'form' => $flag('committees', 'edit') || $flag('committees', 'edit_my') || $flag('committees', 'create'),
                'write' => $flag('committees', 'approve_follower') || $flag('committees', 'approve_secretariat') || $flag('committees', 'edit')
                    || $flag('committees', 'edit_my') || $flag('committees', 'review_drafts') || $flag('committees', 'create') || $flag('committees', 'publish')
                    || $flag('committees', 'send_to_rating') || $flag('committees', 'rate'),
            ],
            // Offices (sectors + mini-committees), read only. 'view' = the tile; 'all' = staff (every committee with offices); 'my' = own committee
            'offices' => [
                'view' => $flag('offices', 'all') || $flag('offices', 'my'),
                'all' => $flag('offices', 'all'),
                'my' => $flag('offices', 'my'),
                'manage' => $flag('offices', 'manage_offices'),   // add / edit / deactivate an office (2026-12-12)
                'decide_bodies' => $flag('offices', 'decide_bodies'),   // staff: approve / reject / publish an office body
                'edit_bodies' => $flag('offices', 'edit_bodies'),   // create / edit a body, its posts and member lookup
            ],
            // Local bodies (هيئات محلية): 'view' = the tile; 'write' = may approve/reject at a stage or publish (the buttons per record come from FPM Connect)
            'local_bodies' => [
                'view' => $flag('local_bodies', 'all') || $flag('local_bodies', 'my'),
                'all' => $flag('local_bodies', 'all'),
                'my' => $flag('local_bodies', 'my'),
                'create' => $flag('local_bodies', 'create'),
                'edit' => $flag('local_bodies', 'edit'),
                'form' => $flag('local_bodies', 'create') || $flag('local_bodies', 'edit'),   // the form's helper lists (posts, free bodies, member lookup)
                'write' => $flag('local_bodies', 'approve_coordinator') || $flag('local_bodies', 'approve_parent') || $flag('local_bodies', 'approve_follower')
                    || $flag('local_bodies', 'approve_secretariat') || $flag('local_bodies', 'publish'),
            ],
            // Tawasoul case reports. 'view' = the tile; 'quick_outcome' = may close a case (TawasoulAdmin); 'filter_committee' = committee filter
            'case_reports' => [
                'view' => $flag('case_reports', 'view'),
                'quick_outcome' => $flag('case_reports', 'quick_outcome'),
                'filter_committee' => $flag('case_reports', 'filter_committee'),
                'create' => $flag('case_reports', 'create'),
                'edit' => $flag('case_reports', 'edit'),
                'edit_outcome' => $flag('case_reports', 'edit_outcome'),
                'form' => $flag('case_reports', 'create') || $flag('case_reports', 'edit'),
                'export' => $flag('case_reports', 'export'),
            ],
            // personal-info forms (استمارة المعلومات الشخصية), Round 4 part 1 (read side)
            'applications' => [
                'view' => $flag('applications', 'view'),
                'create' => $flag('applications', 'view') && $flag('applications', 'create'),
                'sees_all' => $flag('applications', 'view') && $flag('applications', 'sees_all'),
                'review_hr' => $flag('applications', 'view') && $flag('applications', 'review_hr'),
                'review_jc' => $flag('applications', 'view') && $flag('applications', 'review_jc'),
            ],
            // Inventory (الجردة), 2026-12-18. 'view' = the tile; 'write' = may ask for a write pass (fill or manage; view-only accounts get none)
            'inventory' => [
                'view' => $flag('inventory', 'view'),
                'sees_all' => $flag('inventory', 'view') && $flag('inventory', 'sees_all'),
                'fill' => $flag('inventory', 'view') && $flag('inventory', 'fill'),
                'submit' => $flag('inventory', 'view') && $flag('inventory', 'submit'),
                'manage_locals' => $flag('inventory', 'view') && $flag('inventory', 'manage_locals'),
                'manage' => $flag('inventory', 'view') && $flag('inventory', 'manage'),
                'see_depots' => $flag('inventory', 'view') && $flag('inventory', 'see_depots'),
                'manage_depots' => $flag('inventory', 'view') && $flag('inventory', 'manage_depots'),
                'see_prices' => $flag('inventory', 'view') && $flag('inventory', 'see_prices'),
                'write' => $flag('inventory', 'view') && ($flag('inventory', 'fill') || $flag('inventory', 'manage')),
            ],
            // Room booking (حجز القاعات), 2026-12-18. 'view' = the tile; 'write' = may ask for a write pass (request or manage; view-only accounts get none)
            'rooms' => [
                'view' => $flag('rooms', 'view'),
                'request' => $flag('rooms', 'view') && $flag('rooms', 'request'),
                'approve_department' => $flag('rooms', 'view') && $flag('rooms', 'approve_department'),
                'sees_all' => $flag('rooms', 'view') && $flag('rooms', 'sees_all'),
                'manage' => $flag('rooms', 'view') && $flag('rooms', 'manage'),
                // 2026-12-18: a room manager books straight into a room (no request chain); FPM Connect refuses the plain request for them
                'book_direct' => $flag('rooms', 'view') && $flag('rooms', 'book_direct'),
                'write' => $flag('rooms', 'view') && ($flag('rooms', 'request') || $flag('rooms', 'manage')),
            ],
            // Tawasoul town followers: flags live one level down (perms.case_reports.followers); no case_reports view = all closed
            'case_followers' => (function () use ($p, $flag) {
                $f = (array) ($p['case_reports']['followers'] ?? []);
                $on = $flag('case_reports', 'view') && !empty($f['view']);
                $k = fn($n) => $on && !empty($f[$n]);

                return [
                    'view' => $on, 'create' => $k('create'), 'edit' => $k('edit'), 'filter_department' => $k('filter_department'),
                    'export' => $k('export'), 'form' => $k('create') || $k('edit'),
                ];
            })(),
        ];
    }
}
