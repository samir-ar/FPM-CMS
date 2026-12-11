<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectOffices;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Offices (مكاتب) in the app, READ ONLY (2026-12-11). Same rules as Minutes, Referrals and Committees (ConnectController): the member id
// comes from the signed-in account, our table says whether the door is open, FPM Connect checks the real role and the record again.
class ConnectOfficesController extends ConnectController
{
    public function index(Request $request, ConnectOffices $offices)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json($offices->list($memberId)), 'view', 'offices');
    }

    public function bodies(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['office_id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices) {
            $d = $offices->bodies($memberId, (int) $request->input('office_id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'offices');
    }

    public function body(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['office_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices) {
            $d = $offices->body($memberId, (int) $request->input('office_id'), (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'offices');
    }

    public function history(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['office_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1', 'page' => 'nullable|integer|min:1|max:1000']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices) {
            $h = $offices->history($memberId, (int) $request->input('office_id'), (int) $request->input('id'), (int) ($request->input('page') ?: 1));

            return $h === null ? response()->json(['error' => 'not_found'], 404) : response()->json($h);
        }, 'view', 'offices');
    }
}
