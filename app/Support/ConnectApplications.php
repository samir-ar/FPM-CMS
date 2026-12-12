<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// Personal-info forms (استمارة المعلومات الشخصية, "applications") from FPM Connect for the app: READ side (Round 4 part 1, 2026-12-13).
// Nothing is stored here. FPM Connect decides who sees which form (own forms, judicial committee, everything) and answers 404 for anything
// out of scope. The forms hold personal data: nothing is cached beyond the read pass, nothing is logged, files only stream through.
class ConnectApplications extends ConnectReader
{
    const ABILITY = 'applications:read';
    const CACHE_PREFIX = 'connect_pass_ap_';
    const FILE_KINDS = ['photo', 'id-card', 'membership-card', 'signature', 'hr-signature', 'jc-signature'];

    private function refusals(ResponseInterface $res): void
    {
        if ($res->getStatusCode() === 403) {
            throw new ConnectNoAccess('permission refused');
        }
        if ($res->getStatusCode() === 422) {
            throw new ConnectRefused(422, 'invalid_input');
        }
    }

    // plain scalars, lists and maps only, bounded in depth and text length (the form layout is nested)
    private function tidy($v, int $depth = 0)
    {
        if (is_array($v)) {
            if ($depth > 7) {
                return null;
            }

            return array_map(fn($x) => $this->tidy($x, $depth + 1), $v);
        }
        if (is_string($v)) {
            return mb_substr($v, 0, 5000);
        }

        return is_scalar($v) || $v === null ? $v : null;
    }

    private function row(array $r): array
    {
        $a = (array) ($r['actions'] ?? []);

        return [
            'id' => (int) ($r['id'] ?? 0),
            'file_number' => (string) ($r['file_number'] ?? ''),
            'member_id' => (string) ($r['member_id'] ?? ''),
            'full_name' => (string) ($r['full_name'] ?? ''),
            'position_applied' => (string) ($r['position_applied'] ?? ''),
            'concerned_label' => (string) ($r['concerned_label'] ?? ''),
            'application_date' => isset($r['application_date']) ? (string) $r['application_date'] : null,
            'created_by' => (string) (is_array($r['created_by'] ?? null) ? ($r['created_by']['name'] ?? '') : ($r['created_by'] ?? '')),
            'hr_decision' => isset($r['hr_decision']) ? (string) $r['hr_decision'] : null,
            'jc_decision' => isset($r['jc_decision']) ? (string) $r['jc_decision'] : null,
            'actions' => ['edit_main' => !empty($a['edit_main']), 'review_hr' => !empty($a['review_hr']), 'review_jc' => !empty($a['review_jc']), 'pdf' => !empty($a['pdf'])],
        ];
    }

    public function list(string $memberId, array $query): array
    {
        $query = array_intersect_key($query, array_flip(['q', 'page', 'per_page']));
        $res = $this->call($memberId, '/api/v1/mobile/applications', $query);
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'can_create' => (bool) ($j['can_create'] ?? false),
            'data' => collect($j['rows'] ?? [])->map(fn($r) => $this->row((array) $r))->values()->all(),
            'page' => (int) ($j['page'] ?? 1),
            'last_page' => (int) ($j['last_page'] ?? 1),
            'total' => (int) ($j['total'] ?? 0),
        ];
    }

    public function formOptions(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/applications/form-options');
        $this->refusals($res);
        $j = $this->decode($res);
        $out = [];
        foreach (['concerned', 'languages', 'interests', 'decisions', 'scalar_fields', 'sections', 'layout', 'limits'] as $k) {
            $out[$k] = $this->tidy($j[$k] ?? []);
        }

        return $out;
    }

    /** Looks the member up (creators only). Nothing is saved by FPM Connect here. Null = member_not_found. */
    public function lookup(string $memberId, string $target): ?array
    {
        $res = $this->callPost($memberId, '/api/v1/mobile/applications/lookup', json_encode(['member_id' => $target]));
        if ($res->getStatusCode() === 404) {
            return null;
        }
        if ($res->getStatusCode() === 413) {
            throw new ConnectRefused(413, 'invalid_input');
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $status = in_array($j['status'] ?? '', ['new', 'existing', 'existing_hidden'], true) ? $j['status'] : 'existing_hidden';

        return [
            'status' => $status,
            'existing_id' => isset($j['existing_id']) ? (int) $j['existing_id'] : null,
            'draft' => $status === 'new' && is_array($j['draft'] ?? null) ? $this->tidy($j['draft']) : null,
        ];
    }

    /** Null when the form is missing or hidden (FPM Connect answers the same for both). */
    public function detail(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/applications/' . $id);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $out = ['id' => (int) ($j['id'] ?? $id)];
        foreach (['file_number', 'member_id', 'application_date', 'position_applied', 'created_at', 'updated_at'] as $k) {
            $out[$k] = isset($j[$k]) ? (string) $j[$k] : null;
        }
        foreach (['concerned', 'created_by', 'fields', 'rows', 'languages', 'interests', 'hr_review', 'jc_review', 'files', 'locked'] as $k) {
            $out[$k] = $this->tidy($j[$k] ?? ($k === 'concerned' || $k === 'created_by' || $k === 'hr_review' || $k === 'jc_review' ? null : []));
        }
        $a = (array) ($j['actions'] ?? []);
        $out['actions'] = ['edit_main' => !empty($a['edit_main']), 'review_hr' => !empty($a['review_hr']), 'review_jc' => !empty($a['review_jc']), 'pdf' => !empty($a['pdf'])];

        return $out;
    }

    /** A picture/PDF of the form ($kind) or its PDF ($kind null) as a stream. Null = not found. */
    public function download(string $memberId, int $id, ?string $kind): ?ResponseInterface
    {
        $path = '/api/v1/mobile/applications/' . $id . ($kind === null ? '/pdf' : '/files/' . $kind);
        $res = $this->call($memberId, $path, [], true);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }

        return $res;
    }
}
