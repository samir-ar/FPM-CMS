<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectCommittees;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// District bodies + central committees in the app, READ ONLY (2026-12-11). Same rules as Minutes and Referrals (ConnectController):
// the member id comes from the signed-in account, our table says which of the three doors (judicial / central / my) are open,
// and FPM Connect checks the real role and the record again on every call.
class ConnectCommitteesController extends ConnectController
{
    // kind = judicial (all caza bodies) or central (all central committees)
    public function index(Request $request, ConnectCommittees $committees)
    {
        $v = Validator::make($request->all(), ['kind' => 'required|in:judicial,central']);
        $kind = $request->input('kind') === 'central' ? 'central' : 'judicial';

        return $this->guarded($request, $v, fn($memberId) => response()->json($committees->list($memberId, $kind)), $kind, 'committees');
    }

    public function detail(Request $request, ConnectCommittees $committees)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $committees) {
            $d = $committees->detail($memberId, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'committees');
    }

    // "my department": the body of the signed-in account (it comes from the account on FPM Connect, never from the app)
    public function mine(Request $request, ConnectCommittees $committees)
    {
        return $this->guarded($request, Validator::make([], []), function ($memberId) use ($committees) {
            $d = $committees->mine($memberId);

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'my', 'committees');
    }

    public function history(Request $request, ConnectCommittees $committees)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1', 'page' => 'nullable|integer|min:1|max:1000']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $committees) {
            $h = $committees->history($memberId, (int) $request->input('id'), (int) ($request->input('page') ?: 1));

            return $h === null ? response()->json(['error' => 'not_found'], 404) : response()->json($h);
        }, 'view', 'committees');
    }
}
