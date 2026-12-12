<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;

// District bodies (caza) and central committees from FPM Connect for the app, READ ONLY (2026-12-11). Nothing is stored here.
// FPM Connect decides, per record and per role, what the member may see and which seat fields come with it (profiles
// basic / basic_rating / full / full_rating, chosen on ITS side, never by the app). This class forwards the question and hands
// the app only the keys the screens know: a key FPM Connect left out stays absent here too (it is never invented as null).
class ConnectCommittees extends ConnectReader
{
    const ABILITY = 'committees:read';
    const CACHE_PREFIX = 'connect_pass_com_';

    // every seat key the app screens may show; anything else FPM Connect sends is dropped
    const SEAT_TEXT_KEYS = ['post', 'name', 'member_id', 'rating', 'rating_notes', 'phone', 'registration_place', 'birth_date_age',
        'specialization', 'current_work', 'current_address', 'activity', 'first_membership_date', 'renewal_date'];

    /** @param string $kind 'judicial' or 'central' */
    public function list(string $memberId, string $kind): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees', ['kind' => $kind]);
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'kind' => $kind,
            'data' => collect($j['data'] ?? [])->map(fn($b) => [
                'id' => (int) ($b['id'] ?? 0),
                'name' => (string) ($b['name'] ?? ''),
                'order' => isset($b['order']) ? (int) $b['order'] : null,
                'seat_count' => (int) ($b['seat_count'] ?? 0),
                'pending_count' => (int) ($b['pending_count'] ?? 0),
                'status' => isset($b['status']) ? (string) $b['status'] : null,   // pending_follower | pending | approved_secretariat | published
                'circular_published' => (bool) ($b['circular_published'] ?? false),
                'circular_date' => $b['circular_date'] ?? null,
            ])->values()->all(),
        ];
    }

    /** Null when the body does not exist OR this member may not see it (FPM Connect answers the same for both). */
    public function detail(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/' . $id);

        return $this->body($res);
    }

    /** The member's own body ("my department"); null when there is none. */
    public function mine(string $memberId): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/my');

        return $this->body($res);
    }

    /** Null when the body is missing or out of scope (also for "my department" users: they have no history). */
    public function history(string $memberId, int $id, int $page): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/' . $id . '/history', ['page' => $page]);

        return $this->historyOf($res, $page);
    }

    private function historyOf(ResponseInterface $res, int $page): ?array
    {
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $s = fn($v) => $v === null ? null : (string) $v;

        return [
            'data' => collect($j['data'] ?? [])->map(fn($v) => [
                'version' => (int) ($v['version'] ?? 0),
                'created_at' => $s($v['created_at'] ?? null),
                'changed_by' => $s($v['changed_by'] ?? null),
                'follower_status' => $s($v['follower_status'] ?? null),
                'secretariat_status' => $s($v['secretariat_status'] ?? null),
                'approved_at' => $s($v['approved_at'] ?? null),
                'rejection_reason' => $s($v['rejection_reason'] ?? null),
                'changes' => collect($v['changes'] ?? [])->map(fn($c) => [
                    'post' => $s($c['post'] ?? null),
                    'name' => $s($c['name'] ?? null),
                    'member_id' => $s($c['member_id'] ?? null),
                    'change' => (string) ($c['change'] ?? ''),
                ])->values()->all(),
            ])->values()->all(),
            'page' => (int) ($j['page'] ?? $page),
            'has_more' => (bool) ($j['has_more'] ?? false),
        ];
    }

    private function body(ResponseInterface $res): ?array
    {
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);

        $seats = collect($j['seats'] ?? [])->take(300)->map(function ($seat) {
            $seat = (array) $seat;
            $out = [
                'seat_id' => (int) ($seat['seat_id'] ?? 0),
                'post_id' => isset($seat['post_id']) ? (int) $seat['post_id'] : null,
                'order' => isset($seat['order']) ? (int) $seat['order'] : null,
                'units' => collect($seat['units'] ?? [])->map(fn($u) => [
                    'text' => (string) ($u['text'] ?? ''),
                    'current' => (bool) ($u['current'] ?? false),
                ])->values()->all(),
            ];
            foreach (self::SEAT_TEXT_KEYS as $k) {
                if (array_key_exists($k, $seat)) {   // a key the profile left out stays absent
                    $out[$k] = $seat[$k] === null ? null : (string) $seat[$k];
                }
            }

            return $out;
        })->values()->all();

        return [
            'id' => (int) ($j['id'] ?? 0),
            'kind' => (string) ($j['kind'] ?? ''),
            'name' => (string) ($j['name'] ?? ''),
            'fields' => array_values(array_filter(array_map('strval', (array) ($j['fields'] ?? [])))),
            'seats' => $seats,
            'seat_count' => (int) ($j['seat_count'] ?? count($seats)),
            'published' => (bool) ($j['published'] ?? false),
            'published_at' => isset($j['published_at']) ? (string) $j['published_at'] : null,
            'actions' => array_values(array_intersect(array_map('strval', (array) ($j['actions'] ?? [])), self::ACTIONS)),
            'pending_edit' => $this->pendingEdit($j['pending_edit'] ?? null),
            'my_draft' => isset($j['my_draft']) && is_array($j['my_draft']) ? $this->draftRow($j['my_draft']) : null,
        ];
    }

    const ACTIONS = ['follower_approve', 'follower_reject', 'secretariat_approve', 'secretariat_reject', 'edit', 'edit_my', 'review_drafts',
        'publish', 'republish', 'circular', 'send_to_rating'];

    // the person fields of a row (same keys as a seat) plus what changed
    private function rowOf(array $r): array
    {
        $s = fn($v) => $v === null ? null : (string) $v;
        $out = ['seat_id' => isset($r['seat_id']) ? (int) $r['seat_id'] : null, 'post_id' => isset($r['post_id']) ? (int) $r['post_id'] : null];
        foreach (self::SEAT_TEXT_KEYS as $k) {
            if (array_key_exists($k, $r)) {
                $out[$k] = $s($r[$k]);
            }
        }
        foreach (['gender', 'member_units', 'change', 'replaces_name', 'replaces_post', 'rating_status'] as $k) {
            if (array_key_exists($k, $r)) {
                $out[$k] = is_array($r[$k]) ? $r[$k] : $s($r[$k]);
            }
        }
        if (isset($r['pending_row_id'])) {
            $out['pending_row_id'] = (int) $r['pending_row_id'];
        }
        if (array_key_exists('rating_sendable', $r)) {
            $out['rating_sendable'] = (bool) $r['rating_sendable'];
        }

        return $out;
    }

    private function pendingEdit($p): ?array
    {
        if (!is_array($p)) {
            return null;
        }
        $s = fn($v) => $v === null ? null : (string) $v;

        return [
            'pending_version_id' => (int) ($p['pending_version_id'] ?? 0),
            'version_number' => isset($p['version_number']) ? (int) $p['version_number'] : null,
            'stage' => $s($p['stage'] ?? null), 'follower_status' => $s($p['follower_status'] ?? null),
            'secretariat_status' => $s($p['secretariat_status'] ?? null), 'follower_reason' => $s($p['follower_reason'] ?? null),
            'submitted_at' => $s($p['submitted_at'] ?? null), 'submitted_by_name' => $s($p['submitted_by_name'] ?? null),
            'rows' => collect($p['rows'] ?? [])->take(300)->map(fn($r) => $this->rowOf((array) $r))->values()->all(),
        ];
    }

    private function draftRow(array $d): array
    {
        $s = fn($v) => $v === null ? null : (string) $v;

        return ['draft_id' => (int) ($d['draft_id'] ?? 0), 'status' => $s($d['status'] ?? null), 'submitted_at' => $s($d['submitted_at'] ?? null),
            'submitted_by_name' => $s($d['submitted_by_name'] ?? null),
            'rows' => collect($d['rows'] ?? [])->take(300)->map(fn($r) => $this->rowOf((array) $r))->values()->all()];
    }

    // ---- more reads (Round 2a, 2026-12-12) ----

    /** Bodies waiting for this member's decision at a stage (follower | secretariat). */
    public function pending(string $memberId, string $stage): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/pending', ['stage' => $stage]);
        $this->refusals($res);
        $j = $this->decode($res);

        return ['stage' => $stage, 'data' => collect($j['data'] ?? [])->map(fn($b) => [
            'id' => (int) ($b['id'] ?? 0), 'name' => (string) ($b['name'] ?? ''), 'kind' => isset($b['kind']) ? (string) $b['kind'] : null,
            'pending_version_id' => (int) ($b['pending_version_id'] ?? 0), 'version_number' => isset($b['version_number']) ? (int) $b['version_number'] : null,
            'submitted_at' => isset($b['submitted_at']) ? (string) $b['submitted_at'] : null, 'changed_rows' => (int) ($b['changed_rows'] ?? 0),
        ])->values()->all()];
    }

    /** My department's drafts waiting for the DepartmentAdmin. */
    public function drafts(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/my/drafts');
        $this->refusals($res);
        $j = $this->decode($res);

        return ['data' => collect($j['data'] ?? [])->take(50)->map(fn($d) => $this->draftRow((array) $d))->values()->all()];
    }

    public function myHistory(string $memberId, int $page): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/my/history', ['page' => $page]);

        return $this->historyOf($res, $page);
    }

    /** The posts a body may use in its edit form. Null when the body is not editable by this member. */
    public function posts(string $memberId, int $committeeId): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/posts', ['committee_id' => $committeeId]);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);

        return collect($j['data'] ?? [])->take(1200)->map(fn($p) => ['post_id' => isset($p['post_id']) ? (int) $p['post_id'] : null,
            'name' => (string) ($p['name'] ?? ''), 'seat_group' => isset($p['seat_group']) ? (string) $p['seat_group'] : null])->values()->all();
    }

    /** The posts a NEW central committee may start with (post_id null = does not exist yet, send its name). */
    public function createPosts(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/create-posts');
        $this->refusals($res);
        $j = $this->decode($res);

        return collect($j['data'] ?? [])->take(1200)->map(fn($p) => ['post_id' => isset($p['post_id']) ? (int) $p['post_id'] : null, 'name' => (string) ($p['name'] ?? '')])->values()->all();
    }

    const LOOKUP_KEYS = ['name', 'gender', 'phone', 'registration_place', 'birth_date_age', 'specialization', 'current_work', 'current_address',
        'activity', 'first_membership_date', 'renewal_date', 'member_id'];

    /** Null when the member is not found; an upstream failure is a 502 refusal. */
    public function member(string $memberId, int $committeeId, string $party): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/members/' . rawurlencode($party), ['committee_id' => $committeeId]);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        if ($res->getStatusCode() === 502) {
            throw new ConnectRefused(502, 'lookup_unavailable', [], null);
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $j = is_array($j['data'] ?? null) ? $j['data'] : $j;
        $out = [];
        foreach (self::LOOKUP_KEYS as $k) {
            if (array_key_exists($k, $j)) {
                $out[$k] = $j[$k] === null ? null : (string) $j[$k];
            }
        }
        $out['member_units'] = $j['member_units'] ?? [];
        $out['units'] = $j['units'] ?? [];
        $out['has_post_in_other_department'] = (bool) ($j['has_post_in_other_department'] ?? false);

        return $out;
    }

    public function ratingRequests(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/my/rating-requests');
        $this->refusals($res);
        $j = $this->decode($res);
        $s = fn($v) => $v === null ? null : (string) $v;

        return [
            'committee' => ['id' => (int) ($j['committee']['id'] ?? 0), 'name' => (string) ($j['committee']['name'] ?? '')],
            'rating_options' => collect($j['rating_options'] ?? [])->map(fn($o) => ['key' => (string) ($o['key'] ?? ''), 'label' => (string) ($o['label'] ?? '')])->values()->all(),
            'data' => collect($j['data'] ?? [])->take(300)->map(fn($r) => [
                'request_id' => (int) ($r['request_id'] ?? 0), 'status' => $s($r['status'] ?? null), 'sent_at' => $s($r['sent_at'] ?? null),
                'rated_at' => $s($r['rated_at'] ?? null), 'rating' => $s($r['rating'] ?? null), 'rating_label' => $s($r['rating_label'] ?? null), 'notes' => $s($r['notes'] ?? null),
                'member' => collect((array) ($r['member'] ?? []))->only(['name', 'phone', 'post', 'district_body_name', 'change'])->map(fn($v) => $s($v))->all(),
                'actions' => array_values(array_intersect(array_map('strval', (array) ($r['actions'] ?? [])), ['rate'])),
            ])->values()->all(),
            'related_members' => collect($j['related_members'] ?? [])->take(300)->map(fn($r) => collect((array) $r)
                ->only(['district_body_name', 'post', 'name', 'phone', 'rating', 'rating_label', 'rating_notes'])->map(fn($v) => $s($v))->all())->values()->all(),
        ];
    }

    const CIRCULAR_KEYS = ['basis', 'to_text', 'to_ids', 'cc_text', 'cc_ids', 'wish', 'complete_body', 'delegate', 'pending_members'];

    public function circularPreset(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/' . $id . '/circular-preset');
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'published' => (bool) ($j['published'] ?? false), 'published_at' => isset($j['published_at']) ? (string) $j['published_at'] : null,
            'circular' => array_intersect_key(is_array($j['circular'] ?? null) ? $j['circular'] : [], array_flip(self::CIRCULAR_KEYS)),
            'wishes' => is_array($j['wishes'] ?? null) ? $j['wishes'] : [],
        ];
    }

    public function circularRecipients(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/committees/circular-recipients');
        $this->refusals($res);
        $j = $this->decode($res);

        return collect($j['data'] ?? [])->map(fn($r) => ['id' => (string) ($r['id'] ?? ''), 'name' => (string) ($r['name'] ?? ''),
            'group' => isset($r['group']) ? (string) $r['group'] : null])->values()->all();
    }

    /** The circular as a PDF or Word stream (a preview when $circular is given); null when missing / out of scope. */
    public function circularFile(string $memberId, int $id, string $kind, ?array $circular): ?ResponseInterface
    {
        $path = '/api/v1/mobile/committees/' . $id . '/circular.' . ($kind === 'docx' ? 'docx' : 'pdf');
        $res = $circular === null ? $this->call($memberId, $path, [], true) : $this->callPost($memberId, $path, json_encode(['circular' => $circular], JSON_UNESCAPED_UNICODE), true);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        if ($res->getStatusCode() === 403) {
            throw new ConnectNoAccess('permission refused');
        }
        if ($res->getStatusCode() !== 200) {
            throw new \RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }

        return $res;
    }

    // ---- writes (ability committees:write, signed, Idempotency-Key) ----

    public function decision(string $memberId, int $id, string $key, array $data): array
    {
        return $this->write($memberId, '/api/v1/mobile/committees/' . $id . '/decision', $key, $data);
    }

    /** $id null = my own body (PUT /my). */
    public function edit(string $memberId, ?int $id, string $key, array $data): array
    {
        return $this->write($memberId, '/api/v1/mobile/committees/' . ($id === null ? 'my' : $id), $key, $data, 'PUT');
    }

    public function draftDecision(string $memberId, int $draftId, string $key, array $data): array
    {
        return $this->write($memberId, '/api/v1/mobile/committees/my/drafts/' . $draftId . '/decision', $key, $data);
    }

    public function create(string $memberId, string $key, array $data): array
    {
        return $this->write($memberId, '/api/v1/mobile/committees', $key, $data);
    }

    public function publish(string $memberId, int $id, string $key, array $data): array
    {
        return $this->write($memberId, '/api/v1/mobile/committees/' . $id . '/publish', $key, $data);
    }

    public function ratingSend(string $memberId, string $key, array $data): array
    {
        return $this->write($memberId, '/api/v1/mobile/committees/rating/send', $key, $data);
    }

    public function rate(string $memberId, int $requestId, string $key, array $data): array
    {
        return $this->write($memberId, '/api/v1/mobile/committees/my/rating-requests/' . $requestId . '/rate', $key, $data);
    }

    private function write(string $memberId, string $path, string $key, array $data, string $method = 'POST'): array
    {
        $token = $this->gateway->mintToken($memberId, 'committees:write')['token'];
        $res = $this->gateway->write($path, $token, $key, json_encode($data, JSON_UNESCAPED_UNICODE), null, null, $method);
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);
        $j = is_array($j) ? $j : [];

        if ($status === 200 || $status === 201) {
            return $j;
        }
        if (in_array($status, [403, 404, 409, 413, 422, 429, 502, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : ($status === 403 ? 'no_access' : 'refused');
            $raw = isset($j['fields']) ? (array) $j['fields'] : array_keys((array) ($j['errors'] ?? []));
            $fields = array_values(array_filter($raw, fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.*-]{1,60}$/', $f)));
            $extra = [];
            foreach (['pending_version_id', 'stage'] as $k) {
                if (isset($j[$k])) {
                    $extra[$k] = $j[$k];
                }
            }
            throw new ConnectRefused($status, $error, array_slice($fields, 0, 20), null, $extra);
        }
        throw new \RuntimeException('FPM Connect answered ' . $status);
    }

    private function refusals(ResponseInterface $res): void
    {
        if ($res->getStatusCode() === 403) {
            throw new ConnectNoAccess('permission refused');
        }
        if ($res->getStatusCode() === 422) {
            throw new ConnectRefused(422, 'invalid_input');
        }
    }
}
