<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;

// Offices (مكاتب: sectors and their mini-committees) from FPM Connect for the app, READ ONLY (2026-12-11). Nothing is stored here.
// FPM Connect decides what each member may see (staff: every committee that has an active office; a department admin of a
// central committee: only that committee) and answers 404 for anything out of scope. This class forwards the question and hands the
// app only the keys the screens know; a key FPM Connect left out stays absent.
class ConnectOffices extends ConnectReader
{
    const ABILITY = 'offices:read';
    const CACHE_PREFIX = 'connect_pass_off_';

    const SEAT_TEXT_KEYS = ['post', 'name', 'member_id', 'phone', 'registration_place', 'birth_date_age', 'current_address', 'activity',
        'specialization', 'current_work', 'first_membership_date', 'renewal_date'];

    /** Committees that have offices, each with its offices. */
    public function list(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/offices');
        $this->refusals($res);
        $j = $this->decode($res);

        return [
            'committees' => collect($j['committees'] ?? [])->map(fn($c) => [
                'id' => (int) ($c['id'] ?? 0),
                'name' => (string) ($c['name'] ?? ''),
                'has_pending' => (bool) ($c['has_pending'] ?? false),
                'offices' => collect($c['offices'] ?? [])->map(fn($o) => $this->office((array) $o))->values()->all(),
            ])->values()->all(),
        ];
    }

    /** Null when the office is missing or out of scope. */
    public function bodies(string $memberId, int $officeId): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/offices/' . $officeId . '/bodies');
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $counts = (array) ($j['status_counts'] ?? []);

        return [
            'office' => $this->office((array) ($j['office'] ?? [])),
            'status_counts' => [
                'pending_secretariat' => (int) ($counts['pending_secretariat'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
                'approved_secretariat' => (int) ($counts['approved_secretariat'] ?? 0),
                'published' => (int) ($counts['published'] ?? 0),
            ],
            'data' => collect($j['data'] ?? [])->map(fn($b) => [
                'id' => (int) ($b['id'] ?? 0),
                'name' => (string) ($b['name'] ?? ''),
                'status' => isset($b['status']) ? (string) $b['status'] : null,
                'rejection_reason' => isset($b['rejection_reason']) ? (string) $b['rejection_reason'] : null,
                'seat_count' => (int) ($b['seat_count'] ?? 0),
                'updated_at' => isset($b['updated_at']) ? (string) $b['updated_at'] : null,
            ])->values()->all(),
        ];
    }

    /** Null when the body is missing, inactive, or outside this member's scope. */
    public function body(string $memberId, int $officeId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/offices/' . $officeId . '/bodies/' . $id);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);

        $seats = collect($j['seats'] ?? [])->take(300)->map(function ($seat) {
            $seat = (array) $seat;
            $out = [
                'seat_id' => (int) ($seat['seat_id'] ?? 0),
                'order' => isset($seat['order']) ? (int) $seat['order'] : null,
                'post_id' => isset($seat['post_id']) ? (int) $seat['post_id'] : null,
                'units' => $this->units($seat['units'] ?? []),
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
            'name' => (string) ($j['name'] ?? ''),
            'status' => isset($j['status']) ? (string) $j['status'] : null,
            'rejection_reason' => isset($j['rejection_reason']) ? (string) $j['rejection_reason'] : null,
            'notes' => isset($j['notes']) ? (string) $j['notes'] : null,
            'office' => $this->office((array) ($j['office'] ?? [])),
            'fields' => array_values(array_filter(array_map('strval', (array) ($j['fields'] ?? [])))),
            'seats' => $seats,
            'seat_count' => (int) ($j['seat_count'] ?? count($seats)),
            'has_photo' => (bool) ($j['has_photo'] ?? false),
            'actions' => array_values(array_intersect(array_map('strval', (array) ($j['actions'] ?? [])), ['edit', 'decide', 'publish'])),
            'pending_edit' => $this->pendingEdit($j['pending_edit'] ?? null),
        ];
    }

    private function pendingEdit($p): ?array
    {
        if (!is_array($p)) {
            return null;
        }

        return [
            'pending_version_id' => (int) ($p['pending_version_id'] ?? 0),
            'name' => (string) ($p['name'] ?? ''),
            'notes' => isset($p['notes']) ? (string) $p['notes'] : null,
            'rows' => collect($p['rows'] ?? [])->take(300)->map(function ($r) {
                $r = (array) $r;
                $out = ['seat_id' => isset($r['seat_id']) ? (int) $r['seat_id'] : null, 'post_id' => isset($r['post_id']) ? (int) $r['post_id'] : null,
                    'units' => $this->units($r['units'] ?? [])];
                foreach (self::SEAT_TEXT_KEYS as $k) {
                    if (array_key_exists($k, $r)) {
                        $out[$k] = $r[$k] === null ? null : (string) $r[$k];
                    }
                }
                foreach (['gender', 'change'] as $k) {
                    if (isset($r[$k])) {
                        $out[$k] = (string) $r[$k];
                    }
                }

                return $out;
            })->values()->all(),
        ];
    }

    /** Null when the body is missing or out of scope. */
    public function history(string $memberId, int $officeId, int $id, int $page): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/offices/' . $officeId . '/bodies/' . $id . '/history', ['page' => $page]);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $this->refusals($res);
        $j = $this->decode($res);
        $s = fn($v) => $v === null ? null : (string) $v;

        return [
            'name' => (string) ($j['name'] ?? ''),
            'data' => collect($j['data'] ?? [])->map(fn($v) => [
                'version' => (int) ($v['version'] ?? 0),
                'created_at' => $s($v['created_at'] ?? null),
                'changed_by' => $s($v['changed_by'] ?? null),
                'member_count' => (int) ($v['member_count'] ?? 0),
                'secretariat_status' => $s($v['secretariat_status'] ?? null),
                'rejection_reason' => $s($v['rejection_reason'] ?? null),
                'published' => (bool) ($v['published'] ?? false),
                'notes' => $s($v['notes'] ?? null),
                'rows' => collect($v['rows'] ?? [])->map(fn($r) => [
                    'post' => $s($r['post'] ?? null),
                    'name' => $s($r['name'] ?? null),
                    'member_id' => $s($r['member_id'] ?? null),
                    'phone' => $s($r['phone'] ?? null),
                    'change' => (string) ($r['change'] ?? ''),
                ])->values()->all(),
            ])->values()->all(),
            'page' => (int) ($j['page'] ?? $page),
            'has_more' => (bool) ($j['has_more'] ?? false),
        ];
    }

    private function office(array $o): array
    {
        return [
            'id' => (int) ($o['id'] ?? 0),
            'name' => (string) ($o['name'] ?? ''),
            'president' => isset($o['president']) ? (string) $o['president'] : null,
            'body_count' => (int) ($o['body_count'] ?? 0),
            'committee' => isset($o['committee']) ? (string) $o['committee'] : null,
            'actions' => array_values(array_intersect(array_map('strval', (array) ($o['actions'] ?? [])), ['edit', 'deactivate'])),
        ];
    }

    // ---- office add / edit / deactivate (Round 2b part 1, 2026-12-12): ability offices:write, signed, Idempotency-Key ----

    /** The committees the member may add an office to. */
    public function departments(string $memberId): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/offices/departments');
        $this->refusals($res);
        $j = $this->decode($res);

        return collect($j['data'] ?? [])->map(fn($d) => ['id' => (int) ($d['id'] ?? 0), 'name' => (string) ($d['name'] ?? '')])->values()->all();
    }

    public function createOffice(string $memberId, string $key, array $data): array
    {
        return $this->officeResult($this->write($memberId, '/api/v1/mobile/offices', $key, $data));
    }

    public function editOffice(string $memberId, int $officeId, string $key, array $data): array
    {
        return $this->officeResult($this->write($memberId, '/api/v1/mobile/offices/' . $officeId, $key, $data, 'PUT'));
    }

    public function deactivateOffice(string $memberId, int $officeId, string $key): array
    {
        return $this->officeResult($this->write($memberId, '/api/v1/mobile/offices/' . $officeId . '/deactivate', $key, []));
    }

    private function officeResult(array $j): array
    {
        return ['office_id' => (int) ($j['office_id'] ?? 0), 'action' => (string) ($j['action'] ?? ''), 'decision' => isset($j['decision']) ? (string) $j['decision'] : null, 'replayed' => (bool) ($j['replayed'] ?? false),
            'office' => isset($j['office']) && is_array($j['office']) ? $this->office($j['office']) + ['is_active' => (bool) ($j['office']['is_active'] ?? true)] : null,
            'message' => isset($j['message']) ? (string) $j['message'] : null];
    }

    private function write(string $memberId, string $path, string $key, array $data, string $method = 'POST', ?string $filePath = null, ?string $fileName = null): array
    {
        $token = $this->gateway->mintToken($memberId, 'offices:write')['token'];
        $res = $this->gateway->write($path, $token, $key, json_encode($data === [] ? new \stdClass : $data, JSON_UNESCAPED_UNICODE), $filePath, $fileName, $method);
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
            $extra = isset($j['pending_version_id']) ? ['pending_version_id' => (int) $j['pending_version_id']] : [];
            throw new ConnectRefused($status, $error, array_slice($fields, 0, 20), isset($j['message']) && is_string($j['message']) ? mb_substr($j['message'], 0, 300) : null, $extra);
        }
        throw new \RuntimeException('FPM Connect answered ' . $status);
    }

    // units arrive as [{text, current}] (like committees) or as plain strings: both become [{text, current}]
    private function units($units): array
    {
        return collect((array) $units)->map(function ($u) {
            if (is_array($u)) {
                return ['text' => (string) ($u['text'] ?? ''), 'current' => (bool) ($u['current'] ?? true)];
            }

            return ['text' => (string) $u, 'current' => true];
        })->filter(fn($u) => $u['text'] !== '')->values()->all();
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

    // ---- body form (Round 2b part 2, 2026-12-12) ----

    public function posts(string $memberId, ?string $gender): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/offices/posts', $gender === null ? [] : ['gender' => $gender]);
        $this->refusals($res);
        $j = $this->decode($res);

        return collect($j['data'] ?? [])->take(500)->map(fn($p) => ['post_id' => (int) ($p['post_id'] ?? 0), 'name' => (string) ($p['name'] ?? ''), 'advisor' => (bool) ($p['advisor'] ?? false)])->values()->all();
    }

    const LOOKUP_KEYS = ['name', 'member_id', 'gender', 'phone', 'registration_place', 'birth_date_age', 'specialization', 'current_work', 'current_address',
        'activity', 'first_membership_date', 'renewal_date'];

    /** Null = not found (also when TWH is down: FPM Connect cannot tell them apart). */
    public function member(string $memberId, int $officeId, string $party): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/offices/members/' . rawurlencode($party), ['office_id' => $officeId]);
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
        $out['member_units'] = is_array($j['member_units'] ?? null) ? $j['member_units'] : [];
        $out['units'] = $this->units($j['units'] ?? []);

        return $out;
    }

    /** The body's photo as a stream, or null when there is none / it is out of scope. */
    public function photo(string $memberId, int $officeId, int $id): ?ResponseInterface
    {
        $res = $this->call($memberId, '/api/v1/mobile/offices/' . $officeId . '/bodies/' . $id . '/photo', [], true);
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

    /** $filePath = the photo (multipart "data" + "file"), or null for plain JSON. */
    public function createBody(string $memberId, int $officeId, string $key, array $data, ?string $filePath, ?string $fileName): array
    {
        return $this->bodyResult($this->write($memberId, '/api/v1/mobile/offices/' . $officeId . '/bodies', $key, $data, 'POST', $filePath, $fileName));
    }

    public function editBody(string $memberId, int $officeId, int $id, string $key, array $data, ?string $filePath, ?string $fileName): array
    {
        return $this->bodyResult($this->write($memberId, '/api/v1/mobile/offices/' . $officeId . '/bodies/' . $id, $key, $data, 'POST', $filePath, $fileName));
    }

    /** Staff approve / reject the pending version of an office body (decision) or set it published (no circular for offices). */
    public function decideBody(string $memberId, int $officeId, int $id, string $key, array $data): array
    {
        return $this->bodyResult($this->write($memberId, '/api/v1/mobile/offices/' . $officeId . '/bodies/' . $id . '/decision', $key, $data));
    }

    public function publishBody(string $memberId, int $officeId, int $id, string $key): array
    {
        return $this->bodyResult($this->write($memberId, '/api/v1/mobile/offices/' . $officeId . '/bodies/' . $id . '/publish', $key, []));
    }

    private function bodyResult(array $j): array
    {
        return ['office_id' => (int) ($j['office_id'] ?? 0), 'committee_id' => (int) ($j['committee_id'] ?? 0), 'body_id' => (int) ($j['body_id'] ?? 0),
            'action' => (string) ($j['action'] ?? ''), 'decision' => isset($j['decision']) ? (string) $j['decision'] : null, 'replayed' => (bool) ($j['replayed'] ?? false), 'status' => isset($j['status']) ? (string) $j['status'] : null,
            'pending_version_id' => isset($j['pending_version_id']) ? (int) $j['pending_version_id'] : null, 'has_photo' => (bool) ($j['has_photo'] ?? false),
            'message' => isset($j['message']) ? (string) $j['message'] : null,
            'warnings' => collect((array) ($j['warnings'] ?? []))->map(fn($w) => is_array($w) ? (string) ($w['message'] ?? '') : (string) $w)->filter()->values()->all()];
    }
}
