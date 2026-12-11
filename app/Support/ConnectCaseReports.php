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

        return $out;
    }
}
