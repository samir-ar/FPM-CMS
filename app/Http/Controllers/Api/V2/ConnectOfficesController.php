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

    // ---- body form (create / edit with an optional photo), 2026-12-12 ----

    public function posts(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['gender' => 'nullable|in:m,f']);

        return $this->guarded($request, $v, fn($memberId) => response()->json(['data' => $offices->posts($memberId, $request->input('gender'))]), 'edit_bodies', 'offices');
    }

    public function member(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['office_id' => 'required|integer|min:1', 'party_number' => ['required', 'regex:/^[A-Za-z0-9+-]{1,32}$/']]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices) {
            $d = $offices->member($memberId, (int) $request->input('office_id'), (string) $request->input('party_number'));

            return $d === null ? response()->json(['error' => 'member_not_found'], 404) : response()->json($d);
        }, 'edit_bodies', 'offices');
    }

    // the body's photo, streamed through the same checks (never a public link)
    public function photo(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['office_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices) {
            $res = $offices->photo($memberId, (int) $request->input('office_id'), (int) $request->input('id'));

            return $res === null ? response()->json(['error' => 'not_found'], 404) : $this->streamFile($res);
        }, 'view', 'offices');
    }

    private static function bodyRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'notes' => 'nullable|string|max:5000',
            'rows' => 'required|array|min:1|max:300',
            'rows.*.seat_id' => 'nullable|integer|min:1',
            'rows.*.member_id' => 'required|string|max:32',
            'rows.*.post_id' => 'required|integer|min:1',
            'rows.*.gender' => 'nullable|in:m,f',
            'rows.*.name' => 'required|string|max:255',
            'rows.*.phone' => 'nullable|string|max:255', 'rows.*.registration_place' => 'nullable|string|max:255', 'rows.*.birth_date_age' => 'nullable|string|max:255',
            'rows.*.specialization' => 'nullable|string|max:255', 'rows.*.current_work' => 'nullable|string|max:255',
            'rows.*.current_address' => 'nullable|string|max:5000', 'rows.*.activity' => 'nullable|string|max:5000',
            'rows.*.first_membership_date' => 'nullable|string|max:40', 'rows.*.renewal_date' => 'nullable|string|max:40',
            'rows.*.member_units' => 'nullable|array|max:100',
        ];
    }

    private static function bodyData(array $in, bool $edit): array
    {
        $keys = ['seat_id', 'member_id', 'post_id', 'gender', 'name', 'phone', 'registration_place', 'birth_date_age', 'specialization', 'current_work',
            'current_address', 'activity', 'member_units', 'first_membership_date', 'renewal_date'];
        $d = ['name' => trim((string) $in['name']), 'rows' => collect($in['rows'])->map(fn($r) => array_intersect_key((array) $r, array_flip($keys)))->values()->all()];
        if (array_key_exists('notes', $in)) {
            $d['notes'] = $in['notes'];
        }
        if ($edit) {
            $d['base_pending_version_id'] = isset($in['base_pending_version_id']) ? (int) $in['base_pending_version_id'] : null;
        }

        return $d;
    }

    // the app sends one sealed block: "data" (the JSON of the form) + the key + an optional photo
    private function bodyWrite(Request $request, ConnectOffices $offices, bool $edit)
    {
        $data = json_decode((string) $request->input('data'), true);
        $data = is_array($data) ? $data : [];
        $rules = ['idempotency_key' => self::UUID_V4, 'office_id' => 'required|integer|min:1', 'photo' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,webp'] + self::bodyRules();
        $all = $data + ['idempotency_key' => $request->input('idempotency_key'), 'office_id' => $request->input('office_id'), 'photo' => $request->file('file')];
        if ($edit) {
            $rules += ['id' => 'required|integer|min:1', 'base_pending_version_id' => 'present|nullable|integer|min:1'];
            $all['id'] = $request->input('id');
        }
        $v = Validator::make($all, $rules);

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices, $data, $edit) {
            $file = $request->file('file');
            $name = $file ? 'file.' . strtolower(pathinfo($this->sentName($request, $file), PATHINFO_EXTENSION)) : null;
            $key = strtolower($request->input('idempotency_key'));
            $clean = self::bodyData($data, $edit);
            $office = (int) $request->input('office_id');
            $r = $edit ? $offices->editBody($memberId, $office, (int) $request->input('id'), $key, $clean, $file?->getRealPath(), $name)
                : $offices->createBody($memberId, $office, $key, $clean, $file?->getRealPath(), $name);

            return response()->json($r, 201);
        }, 'edit_bodies', 'offices');
    }

    public function bodyCreate(Request $request, ConnectOffices $offices)
    {
        return $this->bodyWrite($request, $offices, false);
    }

    public function bodyEdit(Request $request, ConnectOffices $offices)
    {
        return $this->bodyWrite($request, $offices, true);
    }

    // ---- staff decision + publish of an office body ----

    public function bodyDecision(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['idempotency_key' => self::UUID_V4, 'office_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1',
            'decision' => 'required|in:approve,reject', 'pending_version_id' => 'present|nullable|integer|min:1', 'reason' => 'nullable|string|max:1000']);
        $v->after(function ($v) use ($request) {
            if ($request->input('decision') === 'reject' && trim((string) $request->input('reason')) === '') {
                $v->errors()->add('reason', 'required');
            }
        });

        return $this->guarded($request, $v, function ($memberId) use ($request, $offices) {
            $d = ['decision' => $request->input('decision'), 'pending_version_id' => $request->input('pending_version_id') === null ? null : (int) $request->input('pending_version_id')];
            if ($request->input('decision') === 'reject') {
                $d['reason'] = trim((string) $request->input('reason'));
            }

            return response()->json($offices->decideBody($memberId, (int) $request->input('office_id'), (int) $request->input('id'), strtolower($request->input('idempotency_key')), $d), 201);
        }, 'decide_bodies', 'offices');
    }

    public function bodyPublish(Request $request, ConnectOffices $offices)
    {
        $v = Validator::make($request->all(), ['idempotency_key' => self::UUID_V4, 'office_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, fn($memberId) => response()->json($offices->publishBody($memberId, (int) $request->input('office_id'), (int) $request->input('id'), strtolower($request->input('idempotency_key'))), 201), 'decide_bodies', 'offices');
    }
}
