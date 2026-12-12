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

    // ======== Round 2a (2026-12-12): the approval chain, edits, drafts, create, publish + circular, rating ========
    const UUID_V4 = ['required', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i'];

    private static function key(Request $request): string
    {
        return strtolower((string) $request->input('idempotency_key'));
    }

    public function pending(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['stage' => 'required|in:follower,secretariat']);

        return $this->guarded($request, $v, fn($m) => response()->json($c->pending($m, $request->input('stage'))), 'decide', 'committees');
    }

    public function myHistory(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['page' => 'nullable|integer|min:1|max:1000']);

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $h = $c->myHistory($m, (int) ($request->input('page') ?: 1));

            return $h === null ? response()->json(['error' => 'not_found'], 404) : response()->json($h);
        }, 'my', 'committees');
    }

    public function drafts(Request $request, ConnectCommittees $c)
    {
        return $this->guarded($request, Validator::make([], []), fn($m) => response()->json($c->drafts($m)), 'review_drafts', 'committees');
    }

    public function ratingRequests(Request $request, ConnectCommittees $c)
    {
        return $this->guarded($request, Validator::make([], []), fn($m) => response()->json($c->ratingRequests($m)), 'rate', 'committees');
    }

    public function posts(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $d = $c->posts($m, (int) $request->input('committee_id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json(['data' => $d]);
        }, 'form', 'committees');
    }

    public function createPosts(Request $request, ConnectCommittees $c)
    {
        return $this->guarded($request, Validator::make([], []), fn($m) => response()->json(['data' => $c->createPosts($m)]), 'create', 'committees');
    }

    public function member(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['committee_id' => 'required|integer|min:1', 'party_number' => ['required', 'regex:/^[A-Za-z0-9+-]{1,32}$/']]);

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $d = $c->member($m, (int) $request->input('committee_id'), (string) $request->input('party_number'));

            return $d === null ? response()->json(['error' => 'member_not_found'], 404) : response()->json($d);
        }, 'form', 'committees');
    }

    // ---- circular (same options as the local bodies) ----

    private static function circularRules(string $p): array
    {
        return [
            rtrim($p, '.') => 'nullable|array',
            $p . 'basis' => 'nullable|string|max:5000', $p . 'to_text' => 'nullable|string|max:5000', $p . 'cc_text' => 'nullable|string|max:5000',
            $p . 'to_ids' => 'nullable|array|max:500', $p . 'to_ids.*' => 'string|max:40',
            $p . 'cc_ids' => 'nullable|array|max:500', $p . 'cc_ids.*' => 'string|max:40',
            $p . 'wish' => 'nullable|in:body,committee,him,her,them',
            $p . 'complete_body' => 'nullable|boolean', $p . 'delegate' => 'nullable|boolean',
            $p . 'pending_members' => 'nullable|array|max:50',
            $p . 'pending_members.*.name' => 'required|string|max:255',
            $p . 'pending_members.*.gender' => 'required|in:male,female',
            $p . 'pending_members.*.date' => 'nullable|date_format:Y-m-d',
        ];
    }

    private static function circularData(array $x): array
    {
        return array_intersect_key($x, array_flip(ConnectCommittees::CIRCULAR_KEYS));
    }

    public function circularPreset(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $d = $c->circularPreset($m, (int) $request->input('id'));

            return $d === null ? response()->json(['error' => 'not_found'], 404) : response()->json($d);
        }, 'publish', 'committees');
    }

    public function circularRecipients(Request $request, ConnectCommittees $c)
    {
        return $this->guarded($request, Validator::make([], []), fn($m) => response()->json(['data' => $c->circularRecipients($m)]), 'publish', 'committees');
    }

    public function circularFile(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1', 'kind' => 'required|in:pdf,docx'] + self::circularRules('circular.'));

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $x = is_array($request->input('circular')) ? self::circularData($request->input('circular')) : null;
            $res = $c->circularFile($m, (int) $request->input('id'), $request->input('kind'), $x);

            return $res === null ? response()->json(['error' => 'not_found'], 404) : $this->streamFile($res);
        }, 'view', 'committees');
    }

    // ---- writes ----

    public function decision(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), [
            'id' => 'required|integer|min:1', 'idempotency_key' => self::UUID_V4,
            'stage' => 'required|in:follower,secretariat', 'decision' => 'required|in:approve,reject',
            'pending_version_id' => 'required|integer|min:1', 'reason' => 'nullable|string|max:1000',
        ]);
        $v->after(function ($v) use ($request) {
            if ($request->input('decision') === 'reject' && trim((string) $request->input('reason')) === '') {
                $v->errors()->add('reason', 'required');
            }
        });

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $d = ['stage' => $request->input('stage'), 'decision' => $request->input('decision'), 'pending_version_id' => (int) $request->input('pending_version_id')];
            if ($request->input('decision') === 'reject') {
                $d['reason'] = trim((string) $request->input('reason'));
            }

            return response()->json($c->decision($m, (int) $request->input('id'), self::key($request), $d), 201);
        }, 'decide', 'committees');
    }

    private static function editRules(): array
    {
        return [
            'idempotency_key' => self::UUID_V4,
            'base_pending_version_id' => 'present|nullable|integer|min:1',
            'active' => 'nullable|boolean',
            'members' => 'required|array|min:1|max:300',
            'members.*.seat_id' => 'nullable|integer|min:1',
            'members.*.post_id' => 'required|integer|min:1',
            'members.*.member_id' => 'nullable|string|max:32',
            'members.*.name' => 'required|string|max:255',
            'members.*.phone' => 'nullable|string|max:255', 'members.*.email' => 'nullable|string|max:255', 'members.*.gender' => 'nullable|string|max:20',
            'members.*.registration_place' => 'nullable|string|max:255', 'members.*.birth_date_age' => 'nullable|string|max:255',
            'members.*.specialization' => 'nullable|string|max:255', 'members.*.current_work' => 'nullable|string|max:255',
            'members.*.current_address' => 'nullable|string|max:5000', 'members.*.activity' => 'nullable|string|max:5000',
            'members.*.first_membership_date' => 'nullable|string|max:40', 'members.*.renewal_date' => 'nullable|string|max:40',
            'members.*.member_units' => 'nullable|array|max:100',
        ];
    }

    private static function editData(Request $request): array
    {
        $keys = ['seat_id', 'post_id', 'member_id', 'name', 'phone', 'email', 'gender', 'registration_place', 'birth_date_age', 'specialization', 'current_work',
            'current_address', 'activity', 'first_membership_date', 'renewal_date', 'member_units'];
        $d = ['base_pending_version_id' => $request->input('base_pending_version_id') === null ? null : (int) $request->input('base_pending_version_id'),
            'members' => collect($request->input('members'))->map(fn($x) => array_intersect_key((array) $x, array_flip($keys)))->values()->all()];
        if ($request->has('active')) {
            $d['active'] = (bool) $request->input('active');
        }

        return $d;
    }

    // staff edit of a body (PUT /{id}) ...
    public function edit(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), self::editRules() + ['id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, fn($m) => response()->json($c->edit($m, (int) $request->input('id'), self::key($request), self::editData($request)), 201), 'edit', 'committees');
    }

    // ... and the member's own body (PUT /my; a Secretariat Department user's edit becomes a draft)
    public function editMy(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), self::editRules());

        return $this->guarded($request, $v, fn($m) => response()->json($c->edit($m, null, self::key($request), self::editData($request)), 201), 'edit_my', 'committees');
    }

    public function draftDecision(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['draft_id' => 'required|integer|min:1', 'idempotency_key' => self::UUID_V4,
            'decision' => 'required|in:approve,reject', 'reason' => 'nullable|string|max:1000']);

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $d = ['decision' => $request->input('decision')];
            if (trim((string) $request->input('reason')) !== '') {
                $d['reason'] = trim((string) $request->input('reason'));
            }

            return response()->json($c->draftDecision($m, (int) $request->input('draft_id'), self::key($request), $d), 201);
        }, 'review_drafts', 'committees');
    }

    public function create(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['idempotency_key' => self::UUID_V4, 'name' => 'required|string|max:255',
            'posts' => 'required|array|min:1|max:50', 'posts.*.post_id' => 'nullable|integer|min:1', 'posts.*.name' => 'nullable|string|max:255']);
        $v->after(function ($v) use ($request) {
            foreach ((array) $request->input('posts') as $i => $p) {
                $has = (isset($p['post_id']) ? 1 : 0) + (isset($p['name']) && trim((string) $p['name']) !== '' ? 1 : 0);
                if ($has !== 1) {
                    $v->errors()->add('posts.' . $i, 'one of post_id / name');
                }
            }
        });

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $posts = collect($request->input('posts'))->map(fn($p) => isset($p['post_id']) ? ['post_id' => (int) $p['post_id']] : ['name' => trim((string) $p['name'])])->values()->all();

            return response()->json($c->create($m, self::key($request), ['kind' => 'central', 'name' => trim((string) $request->input('name')), 'posts' => $posts]), 201);
        }, 'create', 'committees');
    }

    public function publish(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['id' => 'required|integer|min:1', 'idempotency_key' => self::UUID_V4,
            'date_published' => 'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:+1 year'] + self::circularRules('circular.'));

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $d = ['date_published' => $request->input('date_published')];
            if (is_array($request->input('circular'))) {
                $d['circular'] = self::circularData($request->input('circular'));
            }

            return response()->json($c->publish($m, (int) $request->input('id'), self::key($request), $d), 201);
        }, 'publish', 'committees');
    }

    public function ratingSend(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['idempotency_key' => self::UUID_V4, 'items' => 'required|array|min:1|max:50', 'items.*.pending_row_id' => 'required|integer|min:1']);

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $items = collect($request->input('items'))->map(fn($i) => ['pending_row_id' => (int) $i['pending_row_id']])->values()->all();

            return response()->json($c->ratingSend($m, self::key($request), ['items' => $items]), 201);
        }, 'send_to_rating', 'committees');
    }

    public function rate(Request $request, ConnectCommittees $c)
    {
        $v = Validator::make($request->all(), ['request_id' => 'required|integer|min:1', 'idempotency_key' => self::UUID_V4,
            'rating' => 'required|in:very_good,good,normal,bad,very_bad', 'notes' => 'nullable|string|max:2000']);

        return $this->guarded($request, $v, function ($m) use ($request, $c) {
            $d = ['rating' => $request->input('rating')];
            if (trim((string) $request->input('notes')) !== '') {
                $d['notes'] = trim((string) $request->input('notes'));
            }

            return response()->json($c->rate($m, (int) $request->input('request_id'), self::key($request), $d), 201);
        }, 'rate', 'committees');
    }
}
