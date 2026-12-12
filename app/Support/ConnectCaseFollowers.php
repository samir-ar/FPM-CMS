<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// Tawasoul town followers (متابعو البلدات) from FPM Connect for the app (Round 3 part 2b, 2026-12-12). Nothing is stored here.
// FPM Connect decides the scope (all cazas or only the member's own) and re-checks every call; we forward only known keys.
class ConnectCaseFollowers extends ConnectReader
{
    const ABILITY = 'case_reports:read';
    const CACHE_PREFIX = 'connect_pass_cf_';
    const BASE = '/api/v1/mobile/case-reports/followers';

    private function named($list): array
    {
        return collect((array) $list)->map(fn($o) => ['id' => (int) ($o['id'] ?? 0), 'name' => (string) ($o['name'] ?? $o['name_ar'] ?? '')])->values()->all();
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

    private function row(array $r): array
    {
        return [
            'id' => (int) ($r['id'] ?? 0),
            'departments' => array_values(array_map('strval', array_filter((array) ($r['departments'] ?? []), 'is_scalar'))),
            'towns' => $this->named($r['towns'] ?? []),
            'follower' => (string) ($r['follower'] ?? ''),
            'phone' => (string) ($r['phone'] ?? ''),
            'local_follower' => (string) ($r['local_follower'] ?? ''),
            'created_by' => (string) ($r['created_by'] ?? ''),
            'created_at' => (string) ($r['created_at'] ?? ''),
            'actions' => array_values(array_intersect(array_map('strval', (array) ($r['actions'] ?? [])), ['edit'])),
        ];
    }

    public function list(string $memberId, array $query): array
    {
        $query = array_intersect_key($query, array_flip(['department_id', 'page', 'per_page']));
        $res = $this->call($memberId, self::BASE, $query);
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'filters' => ['departments' => $this->named($j['filters']['departments'] ?? [])],
            'can_create' => (bool) ($j['can_create'] ?? false),
            'data' => collect($j['rows'] ?? [])->map(fn($r) => $this->row((array) $r))->values()->all(),
            'page' => (int) ($j['page'] ?? 1),
            'last_page' => (int) ($j['last_page'] ?? 1),
            'total' => (int) ($j['total'] ?? 0),
        ];
    }

    public function export(string $memberId, array $query): ResponseInterface
    {
        $query = array_intersect_key($query, array_flip(['department_id']));
        $res = $this->call($memberId, self::BASE . '/export.xlsx', $query, true);
        if ($res->getStatusCode() === 413) {
            throw new ConnectRefused(413, 'too_many_rows', [], null);
        }
        $this->refusals($res);
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }

        return $res;
    }

    public function formOptions(string $memberId): array
    {
        $res = $this->call($memberId, self::BASE . '/form-options');
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'departments' => $this->named($j['departments'] ?? []),
            'department_locked' => (bool) ($j['department_locked'] ?? false),
            'can_create' => (bool) ($j['can_create'] ?? false),
            'limits' => (object) (is_array($j['limits'] ?? null) ? array_map('intval', array_filter($j['limits'], 'is_numeric')) : []),
        ];
    }

    /** Null when the caza or follower is out of scope. */
    public function towns(string $memberId, int $departmentId, ?int $followerId): ?array
    {
        $q = ['department_id' => $departmentId] + ($followerId ? ['follower_id' => $followerId] : []);
        $res = $this->call($memberId, self::BASE . '/towns', $q);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);

        return ['department_id' => (int) ($j['department_id'] ?? $departmentId), 'follower_id' => isset($j['follower_id']) ? (int) $j['follower_id'] : null, 'towns' => $this->named($j['towns'] ?? [])];
    }

    public function editForm(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, self::BASE . '/' . $id . '/edit-form');
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'id' => (int) ($j['id'] ?? $id),
            'department_id' => (int) ($j['department_id'] ?? 0),
            'town_ids' => array_values(array_map('intval', (array) ($j['town_ids'] ?? []))),
            'towns' => collect((array) ($j['towns'] ?? []))->map(fn($t) => ['id' => (int) ($t['id'] ?? 0), 'name' => (string) ($t['name'] ?? ''), 'department_id' => (int) ($t['department_id'] ?? 0)])->values()->all(),
            'follower' => (string) ($j['follower'] ?? ''),
            'phone' => (string) ($j['phone'] ?? ''),
            'local_follower' => (string) ($j['local_follower'] ?? ''),
            'updated_at' => isset($j['updated_at']) ? (string) $j['updated_at'] : null,
        ];
    }

    public function create(string $memberId, string $key, array $data): array
    {
        return $this->saved($this->write($memberId, self::BASE, $key, $data, 'POST'));
    }

    public function update(string $memberId, int $id, string $key, array $data): array
    {
        return $this->saved($this->write($memberId, self::BASE . '/' . $id, $key, $data, 'PUT'));
    }

    private function saved(array $j): array
    {
        return ['id' => (int) ($j['id'] ?? 0), 'action' => (string) ($j['action'] ?? ''), 'replayed' => (bool) ($j['replayed'] ?? false)];
    }

    private function write(string $memberId, string $path, string $key, array $data, string $method): array
    {
        $token = $this->gateway->mintToken($memberId, 'case_reports:write')['token'];
        $res = $this->gateway->write($path, $token, $key, json_encode($data, JSON_UNESCAPED_UNICODE), null, null, $method);
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);
        $j = is_array($j) ? $j : [];

        if ($status === 200 || $status === 201) {
            return $j;
        }
        if (in_array($status, [403, 404, 409, 413, 422, 429, 502, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : ($status === 403 ? 'no_access' : 'refused');
            $fields = array_values(array_filter((array) ($j['fields'] ?? []), fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.*-]{1,60}$/', $f)));
            // a town already given to another follower: the app re-fetches the free towns and lets the member pick again
            $extra = $error === 'town_taken' ? ['town_ids' => array_values(array_map('intval', (array) ($j['town_ids'] ?? [])))] : [];
            $note = $error === 'town_taken' && isset($j['message']) ? mb_substr((string) $j['message'], 0, 200) : null;
            throw new ConnectRefused($status, $error, array_slice($fields, 0, 20), $note, $extra);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
    }
}
