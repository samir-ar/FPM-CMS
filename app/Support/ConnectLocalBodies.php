<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// Local bodies (هيئات محلية) from FPM Connect for the app: caza tiles, bodies, one body, history, and the approval decisions + publish
// (2026-12-11). Nothing is stored here. FPM Connect decides what each member may see and which buttons (the per-record "actions" list)
// they get; it answers 404 for anything out of scope. This class forwards and hands the app only the keys the screens know.
class ConnectLocalBodies extends ConnectReader
{
    const ABILITY = 'local_bodies:read';
    const CACHE_PREFIX = 'connect_pass_lb_';

    const MEMBER_KEYS = ['post', 'name', 'member_id', 'phone', 'registration_place', 'birth_date_age', 'current_address', 'activity',
        'specialization', 'current_work', 'first_membership_date', 'renewal_date'];

    const ACTIONS = ['approve_coordinator', 'approve_parent', 'approve_follower', 'approve_secretariat', 'publish', 'edit_publish_date', 'edit', 'pdf', 'word'];

    public function list(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/local-bodies');
        $this->refusals($res);
        $j = $this->decode($res);

        return ['committees' => collect($j['committees'] ?? [])->map(fn($c) => [
            'id' => (int) ($c['id'] ?? 0),
            'name' => (string) ($c['name'] ?? ''),
            'body_count' => (int) ($c['body_count'] ?? 0),
            'pending_follower' => (bool) ($c['pending_follower'] ?? false),
            'pending_secretariat' => (bool) ($c['pending_secretariat'] ?? false),
        ])->values()->all()];
    }

    /** Null when the caza is missing or out of scope. */
    public function bodies(string $memberId, int $committeeId, array $query): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/local-bodies/committees/' . $committeeId . '/bodies', array_intersect_key($query, array_flip(['status', 'search'])));
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $s = fn($v) => $v === null ? null : (string) $v;

        return [
            'committee' => ['id' => (int) ($j['committee']['id'] ?? $committeeId), 'name' => (string) ($j['committee']['name'] ?? '')],
            'status_counts' => collect((array) ($j['status_counts'] ?? []))->map(fn($n) => (int) $n)->all(),
            'data' => collect($j['data'] ?? [])->map(fn($b) => [
                'id' => (int) ($b['id'] ?? 0),
                'name' => (string) ($b['name'] ?? ''),
                'status' => $s($b['status'] ?? null),
                'rejection_reason' => $s($b['rejection_reason'] ?? null),
                'member_count' => (int) ($b['member_count'] ?? 0),
                'has_pending_edit' => (bool) ($b['has_pending_edit'] ?? false),
                'updated_at' => $s($b['updated_at'] ?? null),
                'actions' => $this->actions($b['actions'] ?? []),
            ])->values()->all(),
        ];
    }

    /** Null when the body is missing or out of scope. */
    public function body(string $memberId, int $committeeId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/local-bodies/committees/' . $committeeId . '/bodies/' . $id);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $s = fn($v) => $v === null ? null : (string) $v;
        $pe = $j['pending_edit'] ?? null;

        return [
            'id' => (int) ($j['id'] ?? 0),
            'name' => (string) ($j['name'] ?? ''),
            'status' => $s($j['status'] ?? null),
            'rejection_reason' => $s($j['rejection_reason'] ?? null),
            'notes' => $s($j['notes'] ?? null),
            'published' => (bool) ($j['published'] ?? false),
            'date_published' => $s($j['date_published'] ?? null),
            'committee' => ['id' => (int) ($j['committee']['id'] ?? $committeeId), 'name' => (string) ($j['committee']['name'] ?? '')],
            'activity_staff_count' => isset($j['activity_staff_count']) ? (int) $j['activity_staff_count'] : null,
            'noufous_staff_count' => isset($j['noufous_staff_count']) ? (int) $j['noufous_staff_count'] : null,
            'actions' => $this->actions($j['actions'] ?? []),
            'members' => collect($j['members'] ?? [])->take(600)->map(fn($m) => $this->memberRow((array) $m))->values()->all(),
            'pending_edit' => is_array($pe) ? [
                'version' => (int) ($pe['version'] ?? 0),
                'version_id' => isset($pe['version_id']) ? (int) $pe['version_id'] : null,   // sent back as base_pending_version_id on an edit
                'created_at' => $s($pe['created_at'] ?? null),
                'changed_by' => $s($pe['changed_by'] ?? null),
                'rows' => collect($pe['rows'] ?? [])->take(600)->map(fn($r) => $this->memberRow((array) $r) + [
                    'change' => (string) ($r['change'] ?? ''),
                    'replaces_name' => $s($r['replaces_name'] ?? null),
                    'replaces_post' => $s($r['replaces_post'] ?? null),
                ])->values()->all(),
            ] : null,
        ];
    }

    /** Null when the body is missing or out of scope. */
    public function history(string $memberId, int $committeeId, int $id, int $page): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/local-bodies/committees/' . $committeeId . '/bodies/' . $id . '/history', ['page' => $page]);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $s = fn($v) => $v === null ? null : (string) $v;

        return [
            'name' => (string) ($j['name'] ?? ''),
            'page' => (int) ($j['page'] ?? $page),
            'has_more' => (bool) ($j['has_more'] ?? false),
            'data' => collect($j['data'] ?? [])->map(fn($v) => [
                'version' => (int) ($v['version'] ?? 0),
                'created_at' => $s($v['created_at'] ?? null),
                'changed_by' => $s($v['changed_by'] ?? null),
                'member_count' => (int) ($v['member_count'] ?? 0),
                'stages' => collect((array) ($v['stages'] ?? []))->map(fn($x) => (string) $x)->all(),
                'rejection_reason' => $s($v['rejection_reason'] ?? null),
                'published' => (bool) ($v['published'] ?? false),
                'notes' => $s($v['notes'] ?? null),
                'rows' => collect($v['rows'] ?? [])->take(600)->map(fn($r) => [
                    'post' => $s($r['post'] ?? null), 'name' => $s($r['name'] ?? null), 'member_id' => $s($r['member_id'] ?? null),
                    'phone' => $s($r['phone'] ?? null), 'change' => (string) ($r['change'] ?? ''),
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /** Approve or reject at one stage. A NEW single-use write pass each attempt; the app retries with the same key. */
    public function decision(string $memberId, int $id, string $key, array $data): array
    {
        $j = $this->write($memberId, '/api/v1/mobile/local-bodies/' . $id . '/decision', $key, $data);

        return [
            'local_body_id' => $id, 'action' => 'decision', 'stage' => (string) ($j['stage'] ?? $data['stage']), 'decision' => (string) ($j['decision'] ?? $data['decision']),
            'replayed' => (bool) ($j['replayed'] ?? false), 'status' => isset($j['status']) ? (string) $j['status'] : null,
            'message' => isset($j['message']) ? (string) $j['message'] : null,
        ];
    }

    /** Publish, or change the publish date of a published body. */
    public function publish(string $memberId, int $id, string $key, array $data): array
    {
        $j = $this->write($memberId, '/api/v1/mobile/local-bodies/' . $id . '/publish', $key, $data);

        return [
            'local_body_id' => $id, 'action' => 'publish', 'replayed' => (bool) ($j['replayed'] ?? false),
            'published' => (bool) ($j['published'] ?? false), 'date_published' => isset($j['date_published']) ? (string) $j['date_published'] : null,
            'message' => isset($j['message']) ? (string) $j['message'] : null,
        ];
    }

    /** The form's lists: the 15 posts, the free bodies of a caza, one member by party number, the circular prefill and recipients. */
    public function posts(string $memberId): array
    {
        $j = $this->listOf($this->call($memberId, '/api/v1/mobile/local-bodies/posts'));

        return collect($j)->map(fn($p) => ['id' => (int) ($p['id'] ?? 0), 'name' => (string) ($p['name'] ?? ''), 'order' => (int) ($p['order'] ?? 0), 'repeatable' => (bool) ($p['repeatable'] ?? false)])->values()->all();
    }

    /** Null when the caza is out of scope. */
    public function available(string $memberId, int $committeeId): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/local-bodies/committees/' . $committeeId . '/available');
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);

        return collect($this->listOf($res))->map(fn($b) => ['id' => (int) ($b['id'] ?? 0), 'name' => (string) ($b['name'] ?? '')])->values()->all();
    }

    const LOOKUP_KEYS = ['name', 'gender', 'phone', 'registration_place', 'birth_date_age', 'specialization', 'current_work', 'current_address', 'activity',
        'first_membership_date', 'renewal_date'];

    /** Null when the member is not found. A lookup that fails upstream is a 502 refusal. */
    public function lookup(string $memberId, string $party): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/local-bodies/members/' . rawurlencode($party));
        if ($res->getStatusCode() === 404) {
            return null;
        }
        if ($res->getStatusCode() === 502) {
            throw new ConnectRefused(502, 'lookup_unavailable', [], null);
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $out = ['party_number' => $party];
        foreach (self::LOOKUP_KEYS as $k) {
            if (array_key_exists($k, $j)) {
                $out[$k] = $j[$k] === null ? null : (string) $j[$k];
            }
        }
        $out['member_units'] = $j['member_units'] ?? [];   // sent back untouched on a new / replacement person
        foreach (['activity_staff_count', 'noufous_staff_count'] as $k) {
            $out[$k] = isset($j[$k]) ? (int) $j[$k] : null;
        }

        return $out;
    }

    const CIRCULAR_KEYS = ['basis', 'to_text', 'to_ids', 'cc_text', 'cc_ids', 'wish', 'complete_body', 'delegate', 'pending_members'];

    /** Null when the body is out of scope. */
    public function circularPreset(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/local-bodies/' . $id . '/circular-preset');
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $j = is_array($j['circular'] ?? null) ? $j['circular'] : $j;

        return array_intersect_key($j, array_flip(self::CIRCULAR_KEYS));
    }

    public function circularRecipients(string $memberId): array
    {
        return collect($this->listOf($this->call($memberId, '/api/v1/mobile/local-bodies/circular-recipients')))
            ->map(fn($r) => ['id' => (string) ($r['id'] ?? ''), 'name' => (string) ($r['name'] ?? ''), 'group' => isset($r['group']) ? (string) $r['group'] : null])->values()->all();
    }

    /** The circular as a PDF or Word stream (a preview with unsaved options when $circular is given), or null when missing / out of scope. */
    public function circularFile(string $memberId, int $id, string $kind, ?array $circular): ?ResponseInterface
    {
        $path = '/api/v1/mobile/local-bodies/' . $id . '/circular.' . ($kind === 'docx' ? 'docx' : 'pdf');
        $res = $circular === null ? $this->call($memberId, $path, [], true) : $this->callPost($memberId, $path, json_encode(['circular' => $circular], JSON_UNESCAPED_UNICODE), true);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        if ($res->getStatusCode() === 409) {
            throw new ConnectRefused(409, 'not_approved', [], null);
        }
        if ($res->getStatusCode() === 403) {
            throw new ConnectNoAccess('permission refused');
        }
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }

        return $res;
    }

    /** Create (activate) a body in a caza. */
    public function create(string $memberId, int $committeeId, string $key, array $data): array
    {
        return $this->formResult($this->write($memberId, '/api/v1/mobile/local-bodies/committees/' . $committeeId . '/bodies', $key, $data), 'create');
    }

    /** Edit a body: goes to a pending version for approval. */
    public function edit(string $memberId, int $committeeId, int $id, string $key, array $data): array
    {
        return $this->formResult($this->write($memberId, '/api/v1/mobile/local-bodies/committees/' . $committeeId . '/bodies/' . $id, $key, $data, 'PUT'), 'edit');
    }

    private function formResult(array $j, string $action): array
    {
        return [
            'local_body_id' => (int) ($j['local_body_id'] ?? 0), 'action' => $action, 'replayed' => (bool) ($j['replayed'] ?? false),
            'status' => isset($j['status']) ? (string) $j['status'] : null, 'message' => isset($j['message']) ? (string) $j['message'] : null,
            'warnings' => collect((array) ($j['warnings'] ?? []))->map(fn($w) => is_array($w) ? (string) ($w['message'] ?? json_encode($w, JSON_UNESCAPED_UNICODE)) : (string) $w)->values()->all(),
        ];
    }

    // a list that may come bare or wrapped in data / posts / ...
    private function listOf(ResponseInterface $res): array
    {
        if ($res->getStatusCode() === 403) {
            throw new ConnectNoAccess('permission refused');
        }
        $j = $this->decode($res);
        foreach (['data', 'posts', 'bodies', 'recipients'] as $k) {
            if (isset($j[$k]) && is_array($j[$k])) {
                return $j[$k];
            }
        }

        return array_values(array_filter($j, 'is_array'));
    }

    private function write(string $memberId, string $path, string $key, array $data, string $method = 'POST'): array
    {
        $token = $this->gateway->mintToken($memberId, 'local_bodies:write')['token'];
        $res = $this->gateway->write($path, $token, $key, json_encode($data, JSON_UNESCAPED_UNICODE), null, null, $method);
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);
        $j = is_array($j) ? $j : [];

        if ($status === 200 || $status === 201) {
            return $j;
        }
        if (in_array($status, [403, 404, 409, 422, 429, 502, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : ($status === 403 ? 'no_access' : 'refused');
            $raw = isset($j['fields']) ? (array) $j['fields'] : array_keys((array) ($j['errors'] ?? []));
            $fields = array_values(array_filter($raw, fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.*-]{1,60}$/', $f)));
            throw new ConnectRefused($status, $error, array_slice($fields, 0, 20), null);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
    }

    private function memberRow(array $m): array
    {
        $out = ['member_row_id' => (int) ($m['member_row_id'] ?? 0),
            'post_id' => isset($m['post_id']) ? (int) $m['post_id'] : null, 'form_post_id' => isset($m['form_post_id']) ? (int) $m['form_post_id'] : null];
        foreach (self::MEMBER_KEYS as $k) {
            if (array_key_exists($k, $m)) {
                $out[$k] = $m[$k] === null ? null : (string) $m[$k];
            }
        }
        $out['units'] = collect((array) ($m['units'] ?? []))->map(fn($u) => is_array($u)
            ? ['text' => (string) ($u['text'] ?? ''), 'current' => (bool) ($u['current'] ?? true)]
            : ['text' => (string) $u, 'current' => true])->filter(fn($u) => $u['text'] !== '')->values()->all();

        return $out;
    }

    private function actions($a): array
    {
        return array_values(array_intersect(array_map('strval', (array) $a), self::ACTIONS));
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
