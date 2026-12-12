<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectCaseFollowers;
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

    // ---- add / edit / export (2026-12-12) ----

    public function formOptions(Request $request, ConnectCaseReports $reports)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json($reports->formOptions($memberId)), 'form', 'case_reports');
    }

    public function towns(Request $request, ConnectCaseReports $reports)
    {
        $v = Validator::make($request->all(), ['department_id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $reports) {
            $d = $reports->towns($memberId, (int) $request->input('department_id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json(['data' => $d]);
        }, 'form', 'case_reports');
    }

    public function editForm(Request $request, ConnectCaseReports $reports)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $reports) {
            $d = $reports->editForm($memberId, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'edit', 'case_reports');
    }

    // the Excel file of the same filtered list: it holds names and phones, so it only comes through the same checks, never cached
    public function exportFile(Request $request, ConnectCaseReports $reports)
    {
        $v = Validator::make($request->all(), ['handling' => 'nullable|string|max:40', 'committee' => 'nullable|string|max:20',
            'continent' => 'nullable|string|max:20', 'country' => 'nullable|string|max:20']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $reports) {
            $query = array_filter($request->only(['handling', 'committee', 'continent', 'country']), fn($x) => $x !== null && $x !== '');

            return $this->streamFile($reports->export($memberId, $query));
        }, 'export', 'case_reports');
    }

    private static function bodyRules(): array
    {
        return [
            'idempotency_key' => self::UUID_V4,
            'department_id' => 'nullable|integer|min:1', 'town_id' => 'nullable|integer|min:1', 'continent_id' => 'nullable|integer|min:1', 'country_id' => 'nullable|integer|min:1',
            'full_name' => 'required|string|max:255', 'phone' => 'nullable|string|max:50', 'case_description' => 'nullable|string|max:5000',
            'result' => 'nullable|string|max:100', 'other_result_text' => 'nullable|string|max:255',
            'handling_status' => 'nullable|string|max:100', 'resolved_way' => 'nullable|string|max:255',
            'completion_date' => 'nullable|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:today',
            'local_follower_role' => 'required|string|max:100', 'local_follower_name' => 'nullable|string|max:255',
        ];
    }

    private static function bodyData(Request $request): array
    {
        $d = [];
        foreach (ConnectCaseReports::BODY_KEYS as $k) {
            if (!$request->has($k)) {
                continue;
            }
            $v = $request->input($k);
            $d[$k] = in_array($k, ConnectCaseReports::INT_KEYS, true) ? ($v === null || $v === '' ? null : (int) $v) : ($v === null ? null : trim((string) $v));
        }

        return $d;
    }

    public function create(Request $request, ConnectCaseReports $reports)
    {
        $v = Validator::make($request->all(), array_merge(self::bodyRules(), ['result' => 'required|string|max:100', 'handling_status' => 'required|string|max:100']));

        return $this->guarded($request, $v, fn($memberId) => response()->json($reports->create($memberId, strtolower($request->input('idempotency_key')), self::bodyData($request)), 201), 'create', 'case_reports');
    }

    public function edit(Request $request, ConnectCaseReports $reports)
    {
        $v = Validator::make($request->all(), self::bodyRules() + ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, fn($memberId) => response()->json($reports->update($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')), self::bodyData($request)), 201), 'edit', 'case_reports');
    }

    // ---- town followers (Round 3 part 2b, 2026-12-12) ----

    public function followers(Request $request, ConnectCaseFollowers $f)
    {
        $v = Validator::make($request->all(), ['department_id' => ['nullable', 'string', 'regex:/^(all|\d{1,9})$/'], 'page' => 'nullable|integer|min:1|max:5000', 'per_page' => 'nullable|integer|min:1|max:50']);

        return $this->guarded($request, $v, fn($m) => response()->json($f->list($m, array_filter($request->only(['department_id', 'page', 'per_page']), fn($x) => $x !== null && $x !== ''))), 'view', 'case_followers');
    }

    public function followersExport(Request $request, ConnectCaseFollowers $f)
    {
        $v = Validator::make($request->all(), ['department_id' => ['nullable', 'string', 'regex:/^(all|\d{1,9})$/']]);

        return $this->guarded($request, $v, fn($m) => $this->streamFile($f->export($m, array_filter($request->only(['department_id']), fn($x) => $x !== null && $x !== ''))), 'export', 'case_followers');
    }

    public function followersForm(Request $request, ConnectCaseFollowers $f)
    {
        return $this->guarded($request, Validator::make([], []), fn($m) => response()->json($f->formOptions($m)), 'form', 'case_followers');
    }

    public function followersTowns(Request $request, ConnectCaseFollowers $f)
    {
        $v = Validator::make($request->all(), ['department_id' => 'required|integer|min:1', 'follower_id' => 'nullable|integer|min:1']);

        return $this->guarded($request, $v, function ($m) use ($request, $f) {
            $d = $f->towns($m, (int) $request->input('department_id'), $request->filled('follower_id') ? (int) $request->input('follower_id') : null);

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'form', 'case_followers');
    }

    public function followersEditForm(Request $request, ConnectCaseFollowers $f)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($m) use ($request, $f) {
            $d = $f->editForm($m, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'edit', 'case_followers');
    }

    private static function followerRules(): array
    {
        return ['idempotency_key' => self::UUID_V4, 'department_id' => 'nullable|integer|min:1', 'town_ids' => 'required|array|min:1|max:200', 'town_ids.*' => 'integer|min:1|distinct',
            'follower' => 'nullable|string|max:255', 'phone' => 'nullable|string|max:50', 'local_follower' => 'nullable|string|max:2000'];
    }

    // an edit replaces all three texts, so a missing one is sent as '' (cleared, as on the web)
    private static function followerData(Request $request): array
    {
        $d = ['town_ids' => array_values(array_map('intval', (array) $request->input('town_ids', [])))];
        if ($request->filled('department_id')) {
            $d['department_id'] = (int) $request->input('department_id');
        }
        foreach (['follower', 'phone', 'local_follower'] as $k) {
            $d[$k] = trim((string) $request->input($k, ''));
        }

        return $d;
    }

    public function followersCreate(Request $request, ConnectCaseFollowers $f)
    {
        $v = Validator::make($request->all(), self::followerRules());

        return $this->guarded($request, $v, fn($m) => response()->json($f->create($m, strtolower($request->input('idempotency_key')), self::followerData($request)), 201), 'create', 'case_followers');
    }

    public function followersEdit(Request $request, ConnectCaseFollowers $f)
    {
        $v = Validator::make($request->all(), array_merge(self::followerRules(), ['id' => 'required|integer|min:1']));

        return $this->guarded($request, $v, fn($m) => response()->json($f->update($m, (int) $request->input('id'), strtolower($request->input('idempotency_key')), self::followerData($request)), 201), 'edit', 'case_followers');
    }
}
