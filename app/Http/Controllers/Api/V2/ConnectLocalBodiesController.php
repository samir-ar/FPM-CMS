<?php

namespace App\Http\Controllers\Api\V2;

use App\Support\ConnectLocalBodies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Local bodies (هيئات محلية) in the app (2026-12-11): read + approval decisions + publish. Same rules as the other FPM Connect areas
// (ConnectController): the member id comes from the signed-in account, our table says whether the door is open, FPM Connect checks the
// real role, the stage and the record again.
class ConnectLocalBodiesController extends ConnectController
{
    const UUID_V4 = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    public function index(Request $request, ConnectLocalBodies $lb)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json($lb->list($memberId)), 'view', 'local_bodies');
    }

    public function bodies(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1', 'status' => 'nullable|string|max:60', 'search' => 'nullable|string|max:100']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $q = array_filter($request->only(['status', 'search']), fn($x) => $x !== null && $x !== '');
            $d = $lb->bodies($memberId, (int) $request->input('committee_id'), $q);

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'local_bodies');
    }

    public function body(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $d = $lb->body($memberId, (int) $request->input('committee_id'), (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'local_bodies');
    }

    public function history(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1', 'id' => 'required|integer|min:1', 'page' => 'nullable|integer|min:1|max:1000']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $h = $lb->history($memberId, (int) $request->input('committee_id'), (int) $request->input('id'), (int) ($request->input('page') ?: 1));

            return $h === null ? response()->json(['error' => 'not_found'], 404) : response()->json($h);
        }, 'view', 'local_bodies');
    }

    public function decision(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'stage' => 'required|in:coordinator,parent,follower,secretariat',
            'decision' => 'required|in:approve,reject',
            'reason' => 'nullable|string|max:1000',
        ]);
        $v->after(function ($v) use ($request) {
            if ($request->input('decision') === 'reject' && trim((string) $request->input('reason')) === '') {
                $v->errors()->add('reason', 'required');
            }
            if ($request->input('decision') === 'approve' && trim((string) $request->input('reason')) !== '') {
                $v->errors()->add('reason', 'not allowed');
            }
        });

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $data = ['stage' => $request->input('stage'), 'decision' => $request->input('decision')];
            if ($request->input('decision') === 'reject') {
                $data['reason'] = trim((string) $request->input('reason'));
            }

            return response()->json($lb->decision($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')), $data), 201);
        }, 'write', 'local_bodies');
    }

    public function publish(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'date_published' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 year',
        ] + self::circularRules('circular.'));

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $data = ['date_published' => $request->input('date_published')];
            if (is_array($request->input('circular'))) {
                $data['circular'] = self::circularData($request->input('circular'));
            }

            return response()->json($lb->publish($memberId, (int) $request->input('id'), strtolower($request->input('idempotency_key')), $data), 201);
        }, 'write', 'local_bodies');
    }

    // ---- the circular options (publish dialog + preview) ----

    private static function circularRules(string $p): array
    {
        return [
            rtrim($p, '.') => 'nullable|array',
            $p . 'basis' => 'nullable|string|max:5000',
            $p . 'to_text' => 'nullable|string|max:5000',
            $p . 'cc_text' => 'nullable|string|max:5000',
            $p . 'to_ids' => 'nullable|array|max:200',
            $p . 'to_ids.*' => 'string|max:40',
            $p . 'cc_ids' => 'nullable|array|max:200',
            $p . 'cc_ids.*' => 'string|max:40',
            $p . 'wish' => 'nullable|in:body,committee,him,her,them',
            $p . 'complete_body' => 'nullable|boolean',
            $p . 'delegate' => 'nullable|boolean',
            $p . 'pending_members' => 'nullable|array|max:100',
            $p . 'pending_members.*.name' => 'required|string|max:255',
            $p . 'pending_members.*.gender' => 'required|in:male,female',
            $p . 'pending_members.*.date' => 'nullable|date_format:Y-m-d',
        ];
    }

    private static function circularData(array $c): array
    {
        return array_intersect_key($c, array_flip(ConnectLocalBodies::CIRCULAR_KEYS));
    }

    public function circularPreset(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $d = $lb->circularPreset($memberId, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'view', 'local_bodies');
    }

    public function circularRecipients(Request $request, ConnectLocalBodies $lb)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json(['data' => $lb->circularRecipients($memberId)]), 'view', 'local_bodies');
    }

    // the PDF / Word file streamed through the same checks (never a public link); with unsaved options it is only a preview
    public function circularFile(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1', 'kind' => 'required|in:pdf,docx'] + self::circularRules('circular.'));

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $c = is_array($request->input('circular')) ? self::circularData($request->input('circular')) : null;
            $res = $lb->circularFile($memberId, (int) $request->input('id'), $request->input('kind'), $c);

            return $res === null ? response()->json(['error' => 'not_found'], 404) : $this->streamFile($res);
        }, 'view', 'local_bodies');
    }

    // ---- the create / edit form ----

    public function posts(Request $request, ConnectLocalBodies $lb)
    {
        return $this->guarded($request, Validator::make([], []), fn($memberId) => response()->json(['data' => $lb->posts($memberId)]), 'form', 'local_bodies');
    }

    public function available(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $d = $lb->available($memberId, (int) $request->input('committee_id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json(['data' => $d]);
        }, 'form', 'local_bodies');
    }

    public function lookup(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), ['party_number' => ['required', 'regex:/^[0-9A-Za-z-]{1,30}$/']]);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $d = $lb->lookup($memberId, (string) $request->input('party_number'));

            return $d === null ? response()->json(['error' => 'member_not_found'], 404) : response()->json($d);
        }, 'form', 'local_bodies');
    }

    private static function formRules(): array
    {
        return [
            'committee_id' => 'required|integer|min:1',
            'idempotency_key' => self::UUID_V4,
            'notes' => 'nullable|string|max:5000',
            'activity_staff_count' => 'nullable|integer|min:0|max:100000',
            'noufous_staff_count' => 'nullable|integer|min:0|max:100000',
            'members' => 'required|array|min:1|max:600',
            'members.*.id' => 'nullable|integer|min:1',
            'members.*.post_id' => 'required|integer|min:1',
            'members.*.party_number' => 'required|string|max:255',
            'members.*.name' => 'required|string|max:255',
            'members.*.gender' => 'nullable|string|max:20',
            'members.*.phone' => 'nullable|string|max:255',
            'members.*.registration_place' => 'nullable|string|max:255',
            'members.*.birth_date_age' => 'nullable|string|max:255',
            'members.*.specialization' => 'nullable|string|max:255',
            'members.*.current_work' => 'nullable|string|max:255',
            'members.*.current_address' => 'nullable|string|max:1000',
            'members.*.activity' => 'nullable|string|max:2000',
            'members.*.first_membership_date' => 'nullable|string|max:40',
            'members.*.renewal_date' => 'nullable|string|max:40',
            'members.*.member_units' => 'nullable|array|max:200',
        ];
    }

    private static function formData(Request $request, array $extra): array
    {
        $keys = ['id', 'post_id', 'party_number', 'name', 'gender', 'phone', 'registration_place', 'birth_date_age', 'specialization', 'current_work',
            'current_address', 'activity', 'first_membership_date', 'renewal_date', 'member_units'];
        $members = collect($request->input('members'))->map(fn($m) => array_intersect_key((array) $m, array_flip($keys)))->values()->all();
        $data = $extra + ['members' => $members];
        foreach (['notes', 'activity_staff_count', 'noufous_staff_count'] as $k) {
            if ($request->has($k)) {
                $data[$k] = $request->input($k);
            }
        }

        return $data;
    }

    public function create(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), self::formRules() + ['local_body_id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $data = self::formData($request, ['local_body_id' => (int) $request->input('local_body_id')]);

            return response()->json($lb->create($memberId, (int) $request->input('committee_id'), strtolower($request->input('idempotency_key')), $data), 201);
        }, 'create', 'local_bodies');
    }

    public function edit(Request $request, ConnectLocalBodies $lb)
    {
        $v = Validator::make($request->all(), self::formRules() + ['id' => 'required|integer|min:1', 'base_pending_version_id' => 'nullable|integer|min:1']);

        return $this->guarded($request, $v, function ($memberId) use ($request, $lb) {
            $data = self::formData($request, ['base_pending_version_id' => $request->input('base_pending_version_id') === null ? null : (int) $request->input('base_pending_version_id')]);

            return response()->json($lb->edit($memberId, (int) $request->input('committee_id'), (int) $request->input('id'), strtolower($request->input('idempotency_key')), $data), 201);
        }, 'edit', 'local_bodies');
    }
}
