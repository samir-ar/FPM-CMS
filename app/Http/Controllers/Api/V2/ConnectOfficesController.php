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

    // ---- office add / edit / deactivate (2026-12-12) ----
    const UUID_V4 = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    public function departments(Request $request, ConnectOffices $offices)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json(['data' => $offices->departments($memberId)]), 'manage', 'offices');
    }

    public function create(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['idempotency_key' => self::UUID_V4, 'department_id' => 'required|integer|min:1',
            'name' => 'required|string|max:255', 'president_name' => 'nullable|string|max:255']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices) {
            $d = ['department_id' => (int) $request->input('department_id'), 'name' => trim((string) $request->input('name'))];
            if ($request->filled('president_name')) {
                $d['president_name'] = trim((string) $request->input('president_name'));
            }

            return response()->json($offices->createOffice($memberId, strtolower($request->input('idempotency_key')), $d), 201);
        }, 'manage', 'offices');
    }

    public function edit(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['idempotency_key' => self::UUID_V4, 'office_id' => 'required|integer|min:1',
            'name' => 'required|string|max:255', 'president_name' => 'nullable|string|max:255']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices) {
            $d = ['name' => trim((string) $request->input('name'))];
            if ($request->has('president_name')) {   // omitted = keep; empty = clear
                $d['president_name'] = trim((string) $request->input('president_name'));
            }

            return response()->json($offices->editOffice($memberId, (int) $request->input('office_id'), strtolower($request->input('idempotency_key')), $d), 201);
        }, 'manage', 'offices');
    }

    public function deactivate(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['idempotency_key' => self::UUID_V4, 'office_id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, fn($memberId) => response()->json($offices->deactivateOffice($memberId, (int) $request->input('office_id'), strtolower($request->input('idempotency_key'))), 201), 'manage', 'offices');
    }
}
