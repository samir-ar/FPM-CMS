<?php

namespace App\Http\Controllers\Api\V2;

use App\ConnectStaffAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

// FPM Connect in the app (Referrals + Meeting Minutes, 2026-12-07). What this member may SEE. The member id is the one of
// the signed-in account (set by the sign-in check), never a value the app sends. The real permission is checked again by
// FPM Connect whenever the member opens or saves something.
class ConnectController extends Controller
{
    public function access(Request $request)
    {
        $member = $request->user ?? null;   // set by the 'fpm-auth' sign-in check; null for a guest

        return response()->json(ConnectStaffAccess::visibleFor($member?->member_id));
    }
}
