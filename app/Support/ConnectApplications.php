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

    // ---- writes (Round 4 part 2, 2026-12-13): create, edit, a file, clear the signature ----

    const BODY_KEYS = ['application_date', 'position_applied', 'concerned', 'fields', 'rows', 'languages', 'interests'];
    const UPLOAD_KINDS = ['photo', 'id-card', 'membership-card', 'signature', 'hr-signature', 'jc-signature'];
    const REVIEW_KEYS = ['received_at', 'opinion_date', 'decision', 'notes', 'officer_name'];

    /** The whole form, as the web saves it: a part left out is CLEARED, so the app always sends every key. */
    public function create(string $memberId, string $key, array $data): array
    {
        return $this->saved($this->write($memberId, '/api/v1/mobile/applications', $key, $this->body($data, true), 'POST'));
    }

    public function update(string $memberId, int $id, string $key, array $data): array
    {
        return $this->saved($this->write($memberId, '/api/v1/mobile/applications/' . $id, $key, $this->body($data, false), 'PUT'));
    }

    public function uploadFile(string $memberId, int $id, string $kind, string $key, string $filePath, string $fileName): array
    {
        return $this->fileSaved($this->write($memberId, '/api/v1/mobile/applications/' . $id . '/files/' . $kind, $key, [], 'POST', $filePath, $fileName));
    }

    /** Clears the applicant's signature (default) or a reviewer's signature; each is checked by FPM Connect against its own right. */
    public function clearSignature(string $memberId, int $id, string $key, string $kind = 'signature'): array
    {
        return $this->fileSaved($this->write($memberId, '/api/v1/mobile/applications/' . $id . '/files/' . $kind, $key, null, 'DELETE'));
    }

    /** HR ($which 'hr') or judicial committee ('jc') review: all five values every time, an empty one clears it (as on the web). */
    public function review(string $memberId, int $id, string $which, string $key, array $data): array
    {
        $body = [];
        foreach (self::REVIEW_KEYS as $k) {
            $v = $data[$k] ?? null;
            $body[$k] = $v === null ? null : (string) $v;
        }
        $j = $this->write($memberId, '/api/v1/mobile/applications/' . $id . '/reviews/' . $which, $key, $body, 'PUT');
        $r = (array) ($j[$which . '_review'] ?? []);

        return ['id' => (int) ($j['id'] ?? $id), 'review' => $which, 'replayed' => (bool) ($j['replayed'] ?? false),
            $which . '_review' => array_map(fn($x) => $x === null ? null : (string) $x, array_intersect_key($r, array_flip(self::REVIEW_KEYS)))];
    }

    // only the known keys, an empty map stays an object ({} not [])
    private function body(array $d, bool $withMember): array
    {
        $out = [];
        if ($withMember) {
            $out['member_id'] = (string) ($d['member_id'] ?? '');
        }
        foreach (self::BODY_KEYS as $k) {
            $v = $d[$k] ?? null;
            $out[$k] = in_array($k, ['fields', 'rows'], true) ? ((array) $v === [] ? new \stdClass : $v) : (in_array($k, ['languages', 'interests'], true) ? array_values((array) $v) : $v);
        }

        return $out;
    }

    private function saved(array $j): array
    {
        return ['id' => (int) ($j['id'] ?? 0), 'file_number' => isset($j['file_number']) ? (string) $j['file_number'] : null, 'replayed' => (bool) ($j['replayed'] ?? false)];
    }

    private function fileSaved(array $j): array
    {
        return ['id' => (int) ($j['id'] ?? 0), 'kind' => (string) ($j['kind'] ?? ''), 'replayed' => (bool) ($j['replayed'] ?? false), 'has_file' => (bool) ($j['has_file'] ?? false)];
    }

    private function write(string $memberId, string $path, string $key, $data, string $method, ?string $filePath = null, ?string $fileName = null): array
    {
        $token = $this->gateway->mintToken($memberId, 'applications:write')['token'];
        $json = $data === null ? '' : json_encode($data === [] ? new \stdClass : $data, JSON_UNESCAPED_UNICODE);
        $res = $this->gateway->write($path, $token, $key, $json, $filePath, $fileName, $method);
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);
        $j = is_array($j) ? $j : [];

        if ($status === 200 || $status === 201) {
            return $j;
        }
        if (in_array($status, [403, 404, 409, 413, 415, 422, 429, 502, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : ($status === 403 ? 'no_access' : 'refused');
            $fields = array_values(array_filter((array) ($j['fields'] ?? []), fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.*-]{1,80}$/', $f)));
            // a form already exists for this member: the id (or null when this account cannot open it) lets the app offer to open it
            $extra = $error === 'already_exists' ? ['existing_id' => isset($j['existing_id']) ? (int) $j['existing_id'] : null] : [];
            $note = $error === 'not_allowed' && isset($j['message']) && is_string($j['message']) ? mb_substr(strip_tags($j['message']), 0, 300) : null;
            throw new ConnectRefused($status, $error, array_slice($fields, 0, 30), $note, $extra);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
    }
}
