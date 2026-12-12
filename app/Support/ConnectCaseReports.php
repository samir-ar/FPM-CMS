<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// Tawasoul case reports (تواصل) from FPM Connect for the app: list, detail and the quick outcome (2026-12-11). Nothing is stored here.
// FPM Connect decides what each member may see (every report, own caza, or own department + allowed countries) and answers 404 for anything
// out of scope; it also decides who may use the quick outcome (TawasoulAdmin only). This class forwards and hands the app only the keys the
// screens know; a key FPM Connect left out stays absent.
class ConnectCaseReports extends ConnectReader
{
    const ABILITY = 'case_reports:read';
    const CACHE_PREFIX = 'connect_pass_cr_';

    const LIST_PARAMS = ['handling', 'committee', 'continent', 'country', 'page', 'per_page'];

    const TEXT_KEYS = ['full_name', 'phone', 'result', 'other_result_text', 'handling_status', 'completion_date', 'created_at', 'updated_at',
        'added_by', 'town', 'continent', 'country', 'case_description', 'resolved_way'];

    public function list(string $memberId, array $query): array
    {
        $query = array_intersect_key($query, array_flip(self::LIST_PARAMS));
        $res = $this->call($memberId, '/api/v1/mobile/case-reports', $query);
        $this->refusals($res);
        $j = $this->decode($res);
        $f = (array) ($j['filters'] ?? []);
        $opts = fn($k) => array_key_exists($k, $f)
            ? collect((array) $f[$k])->map(fn($o) => ['id' => (int) ($o['id'] ?? 0), 'name' => (string) ($o['name'] ?? $o['name_ar'] ?? '')])->values()->all()
            : null;

        return [
            'status_counts' => collect((array) ($j['status_counts'] ?? []))->map(fn($n) => (int) $n)->all(),
            'filters' => ['committees' => $opts('committees'), 'continents' => $opts('continents'), 'countries' => $opts('countries')],
            'data' => collect($j['rows'] ?? $j['data'] ?? [])->map(fn($r) => $this->row((array) $r))->values()->all(),
            'page' => (int) ($j['page'] ?? $j['current_page'] ?? 1),
            'last_page' => (int) ($j['last_page'] ?? 1),
            'total' => (int) ($j['total'] ?? 0),
        ];
    }

    /** Null when the report is missing or out of scope (FPM Connect answers the same for both). */
    public function detail(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/case-reports/' . $id);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);

        return $this->row($this->decode($res));
    }

    /**
     * The quick outcome ('success' or 'failure'), TawasoulAdmin only. A NEW single-use write pass for every attempt (never cached, never
     * retried by us: the app retries with the same idempotency key, so nothing is applied twice).
     */
    public function quickOutcome(string $memberId, int $id, string $idempotencyKey, array $data): array
    {
        $token = $this->gateway->mintToken($memberId, 'case_reports:write')['token'];
        $res = $this->gateway->write('/api/v1/mobile/case-reports/' . $id . '/quick-outcome', $token, $idempotencyKey, json_encode($data, JSON_UNESCAPED_UNICODE));
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);

        if ($status === 200 || $status === 201) {
            return ['report_id' => $id, 'replayed' => (bool) ($j['replayed'] ?? false)];
        }
        if (in_array($status, [403, 404, 409, 422, 429, 502, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : ($status === 403 ? 'no_access' : 'refused');
            $fields = array_values(array_filter((array) ($j['fields'] ?? []), fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.]{1,40}$/', $f)));
            throw new ConnectRefused($status, $error, $fields, null);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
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

    // only the keys FPM Connect sent; a key it left out stays absent
    private function row(array $r): array
    {
        $out = ['id' => (int) ($r['id'] ?? 0)];
        foreach (self::TEXT_KEYS as $k) {
            if (array_key_exists($k, $r)) {
                $out[$k] = $r[$k] === null ? null : (string) (is_array($r[$k]) ? ($r[$k]['name_ar'] ?? $r[$k]['name'] ?? '') : $r[$k]);
            }
        }
        if (array_key_exists('department', $r)) {
            $out['department'] = is_array($r['department']) ? ['id' => (int) ($r['department']['id'] ?? 0), 'name' => (string) ($r['department']['name'] ?? '')] : null;
        }
        if (array_key_exists('local_follower', $r)) {
            $out['local_follower'] = is_array($r['local_follower'])
                ? ['role' => isset($r['local_follower']['role']) ? (string) $r['local_follower']['role'] : null, 'name' => isset($r['local_follower']['name']) ? (string) $r['local_follower']['name'] : null]
                : null;
        }
        $out['can_quick_outcome'] = (bool) ($r['can_quick_outcome'] ?? false);
        $out['actions'] = array_values(array_intersect(array_map('strval', (array) ($r['actions'] ?? [])), ['edit', 'quick_outcome']));

        return $out;
    }

    // ---- add / edit (Round 3 part 2a, 2026-12-12) ----

    const BODY_KEYS = ['department_id', 'town_id', 'continent_id', 'country_id', 'full_name', 'phone', 'case_description', 'result', 'other_result_text',
        'handling_status', 'resolved_way', 'completion_date', 'local_follower_role', 'local_follower_name'];
    const INT_KEYS = ['department_id', 'town_id', 'continent_id', 'country_id'];

    // a pick list: plain strings stay strings, objects keep id + name and the few helper keys
    private function options($list): array
    {
        return collect((array) $list)->map(function ($o) {
            if (!is_array($o)) {
                return (string) $o;
            }
            $out = ['id' => $o['id'] ?? null, 'name' => (string) ($o['name'] ?? $o['name_ar'] ?? $o['label'] ?? $o['value'] ?? '')];
            foreach (['is_diaspora', 'continent_id', 'value'] as $k) {
                if (array_key_exists($k, $o)) {
                    $out[$k] = is_bool($o[$k]) ? $o[$k] : (is_numeric($o[$k]) ? (int) $o[$k] : (string) $o[$k]);
                }
            }

            return $out;
        })->values()->all();
    }

    public function formOptions(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/case-reports/form-options');
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'departments' => $this->options($j['departments'] ?? []),
            'department_locked' => (bool) ($j['department_locked'] ?? false),
            'continents' => $this->options($j['continents'] ?? []),
            'countries' => $this->options($j['countries'] ?? []),
            'results' => $this->options($j['results'] ?? []),
            'other_result' => isset($j['other_result']) ? (string) $j['other_result'] : null,
            'handling_statuses' => $this->options($j['handling_statuses'] ?? []),
            'resolved_ways' => $this->options($j['resolved_ways'] ?? []),
            'local_follower_roles' => $this->options($j['local_follower_roles'] ?? []),
            'any_other_follower' => isset($j['any_other_follower']) ? (string) $j['any_other_follower'] : null,
            'can_create' => (bool) ($j['can_create'] ?? false),
            'can_edit_outcome' => (bool) ($j['can_edit_outcome'] ?? false),
            'limits' => (object) (is_array($j['limits'] ?? null) ? $j['limits'] : []),
        ];
    }

    /** Null when the caza is out of scope. */
    public function towns(string $memberId, int $departmentId): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/case-reports/towns', ['department_id' => $departmentId]);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $list = isset($j['data']) && is_array($j['data']) ? $j['data'] : array_values(array_filter($j, 'is_array'));

        return collect($list)->map(fn($t) => ['id' => (int) ($t['id'] ?? 0), 'name' => (string) ($t['name'] ?? $t['name_ar'] ?? '')])->values()->all();
    }

    /** The stored values with ids for the edit form. Null when missing / out of scope. */
    public function editForm(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/case-reports/' . $id . '/edit-form');
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $j = is_array($j['data'] ?? null) ? $j['data'] : $j;
        $out = ['id' => (int) ($j['id'] ?? $id)];
        foreach (self::BODY_KEYS as $k) {
            if (array_key_exists($k, $j)) {
                $out[$k] = $j[$k] === null ? null : (in_array($k, self::INT_KEYS, true) ? (int) $j[$k] : (string) $j[$k]);
            }
        }
        foreach (['department_name', 'town', 'continent', 'country'] as $k) {
            if (isset($j[$k])) {
                $out[$k] = is_array($j[$k]) ? (string) ($j[$k]['name'] ?? $j[$k]['name_ar'] ?? '') : (string) $j[$k];
            }
        }
        $out['can_edit_outcome'] = (bool) ($j['can_edit_outcome'] ?? false);
        $out['updated_at'] = isset($j['updated_at']) ? (string) $j['updated_at'] : null;

        return $out;
    }

    /** The Excel file of the same filtered list, streamed. 413 too_many_rows = narrow the filter. */
    public function export(string $memberId, array $query): ResponseInterface
    {
        $query = array_intersect_key($query, array_flip(['handling', 'committee', 'continent', 'country']));
        $res = $this->call($memberId, '/api/v1/mobile/case-reports/export.xlsx', $query, true);
        if ($res->getStatusCode() === 413) {
            throw new ConnectRefused(413, 'too_many_rows', [], null);
        }
        $this->refusals($res);
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }

        return $res;
    }

    public function create(string $memberId, string $key, array $data): array
    {
        return $this->saved($this->write($memberId, '/api/v1/mobile/case-reports', $key, $data, 'POST'));
    }

    public function update(string $memberId, int $id, string $key, array $data): array
    {
        return $this->saved($this->write($memberId, '/api/v1/mobile/case-reports/' . $id, $key, $data, 'PUT'));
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
            throw new ConnectRefused($status, $error, array_slice($fields, 0, 20), null);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
    }
}
