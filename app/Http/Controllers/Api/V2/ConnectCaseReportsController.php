<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectCaseReports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Tawasoul case reports in the app (2026-12-11): list, detail and the quick outcome. Same rules as the other FPM Connect areas
// (ConnectController): the member id comes from the signed-in account, our table says whether the door is open, FPM Connect checks the
// real role and the record again. The citizen's details are never stored or logged here.
class ConnectCaseReportsController extends ConnectController
{
    const UUID_V4 = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    public function index(Request $request, ConnectCaseReports $reports)
    {
        $v = Validator::make($request->all(), [
            'handling' => 'nullable|string|max:40',
            'committee' => 'nullable|string|max:20',
            'continent' => 'nullable|string|max:20',
            'country' => 'nullable|string|max:20',
            'page' => 'nullable|integer|min:1|max:5000',
            'per_page' => 'nullable|integer|min:1|max:50',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $reports) {
            $query = array_filter($request->only(ConnectCaseReports::LIST_PARAMS), fn($x) => $x !== null && $x !== '');

            return response()->json($reports->list($memberId, $query));
        }, 'view', 'case_reports');
    }

    public function detail(Request $request, ConnectCaseReports $reports)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $reports) {
            $d = $reports->detail($memberId, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'case_reports');
    }

    public function outcome(Request $request, ConnectCaseReports $reports)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'outcome' => 'required|in:success,failure',
            'completion_date' => 'nullable|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:today',
        ]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $reports) {
            $data = ['outcome' => $request->input('outcome')];
            if ($request->filled('completion_date')) {
                $data['completion_date'] = $request->input('completion_date');
            }

            return response()->json($reports->quickOutcome($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')), $data), 201);
        }, 'quick_outcome', 'case_reports');
    }
}
