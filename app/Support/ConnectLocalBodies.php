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

    const ACTIONS = ['approve_coordinator', 'approve_parent', 'approve_follower', 'approve_secretariat', 'publish', 'edit_publish_date'];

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
            'members' => collect($j['members'] ?? [])->take(600)->map(fn($m) => $this->member((array) $m))->values()->all(),
            'pending_edit' => is_array($pe) ? [
                'version' => (int) ($pe['version'] ?? 0),
                'created_at' => $s($pe['created_at'] ?? null),
                'changed_by' => $s($pe['changed_by'] ?? null),
                'rows' => collect($pe['rows'] ?? [])->take(600)->map(fn($r) => $this->member((array) $r) + [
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

    private function write(string $memberId, string $path, string $key, array $data): array
    {
        $token = $this->gateway->mintToken($memberId, 'local_bodies:write')['token'];
        $res = $this->gateway->write($path, $token, $key, json_encode($data, JSON_UNESCAPED_UNICODE));
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);
        $j = is_array($j) ? $j : [];

        if ($status === 200 || $status === 201) {
            return $j;
        }
        if (in_array($status, [403, 404, 409, 422, 429, 502, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : ($status === 403 ? 'no_access' : 'refused');
            $fields = array_values(array_filter((array) ($j['fields'] ?? []), fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.]{1,40}$/', $f)));
            throw new ConnectRefused($status, $error, $fields, null);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
    }

    private function member(array $m): array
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
