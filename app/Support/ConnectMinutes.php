<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// Meeting Minutes from FPM Connect for the app (2026-12-07). Nothing is copied or stored here: for each request our server
// gets (and for a few minutes keeps, encrypted) the member's 15-minute read-only pass, asks FPM Connect, and hands the
// app a SLIM answer. FPM Connect applies the real permission and department rules; this class only forwards.
class ConnectMinutes extends ConnectReader
{
    const ABILITY = 'minutes:read';
    const CACHE_PREFIX = 'connect_pass_';

    public function filters(string $memberId, ?string $orgView): array
    {
        return $this->json($memberId, '/api/v1/mobile/minutes/filters', $orgView ? ['org_view' => $orgView] : []);
    }

    public function list(string $memberId, array $query): array
    {
        $j = $this->json($memberId, '/api/v1/mobile/minutes', $query);

        return [
            'requires_org_view' => (bool) ($j['requires_org_view'] ?? false),
            'items' => collect($j['data'] ?? [])->map(fn($r) => [
                'id' => (int) ($r['id'] ?? 0),
                'title' => (string) ($r['title'] ?? ''),
                'location' => $r['location'] ?? null,
                'meeting_date' => $r['meeting_date'] ?? null,
                'department' => $r['department']['name'] ?? ($r['local_department']['name'] ?? null),
                'has_file' => (bool) ($r['has_file'] ?? false),
            ])->values()->all(),
            'page' => (int) ($j['current_page'] ?? 1),
            'last_page' => (int) ($j['last_page'] ?? 1),
            'total' => (int) ($j['total'] ?? 0),
        ];
    }

    public function detail(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/minutes/' . $id);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        $j = $this->decode($res);
        $people = fn($key) => collect($j[$key] ?? [])->map(fn($p) => ['name' => (string) ($p['name'] ?? ''), 'post' => $p['post'] ?? null])->values()->all();

        return [
            'id' => (int) ($j['id'] ?? $id),
            'title' => (string) ($j['title'] ?? ''),
            'location' => $j['location'] ?? null,
            'meeting_date' => $j['meeting_date'] ?? null,
            'department' => $j['department']['name'] ?? ($j['local_department']['name'] ?? null),
            'agenda' => (string) ($j['agenda_text'] ?? ''),
            'content' => (string) ($j['content_text'] ?? ''),
            'guests' => $j['guests'] ?? null,
            'present' => $people('present'),
            'excused' => $people('excused'),
            'absent' => $people('absent'),
            'has_signed_file' => (bool) ($j['has_file'] ?? false),
            'can_print' => (bool) ($j['can_print'] ?? false),
            'actions' => array_values(array_intersect(array_map('strval', (array) ($j['actions'] ?? [])), ['edit', 'upload_signed', 'delete'])),
        ];
    }

    /** What the edit form needs: the stored texts, who is ticked, the people to tick, the limits. Null = not visible. */
    public function editForm(string $memberId, int $id): ?array
    {
        $res = $this->call($memberId, '/api/v1/mobile/minutes/' . $id . '/edit-form');
        if ($res->getStatusCode() === 404) {
            return null;
        }
        if ($res->getStatusCode() === 403) {
            throw new ConnectRefused(403, 'not_allowed');
        }
        if ($res->getStatusCode() === 409) {
            throw new ConnectRefused(409, 'locked');
        }
        $j = $this->decode($res);
        $people = fn($list) => collect($list ?? [])->map(fn($p) => ['id' => (int) ($p['id'] ?? 0), 'name' => (string) ($p['name'] ?? ''), 'post' => $p['post'] ?? null])->values()->all();
        $name = fn($u) => is_array($u) ? (string) ($u['name'] ?? '') : (is_string($u) ? $u : null);

        return [
            'id' => (int) ($j['id'] ?? $id), 'title' => (string) ($j['title'] ?? ''), 'location' => $j['location'] ?? null, 'meeting_date' => $j['meeting_date'] ?? null,
            'department' => $name($j['department'] ?? null), 'local_department' => $name($j['local_department'] ?? null),
            'agenda_text' => (string) ($j['agenda_text'] ?? ''), 'content_text' => (string) ($j['content_text'] ?? ''),
            'rich_text' => ['agenda' => (bool) ($j['rich_text']['agenda'] ?? false), 'content' => (bool) ($j['rich_text']['content'] ?? false)],
            'guests' => $j['guests'] ?? null,
            'present' => array_map('intval', array_values((array) ($j['present'] ?? []))),
            'excused' => collect($j['excused'] ?? [])->map(fn($e) => ['id' => (int) ($e['id'] ?? 0), 'excuse' => (string) ($e['excuse'] ?? '')])->values()->all(),
            'attendees' => $people($j['attendees'] ?? []),
            'limits' => (object) ($j['limits'] ?? []),
        ];
    }

    /** Meetings per department for a month (staff who see all minutes). */
    public function stats(string $memberId, int $month, int $year): array
    {
        $res = $this->call($memberId, '/api/v1/mobile/minutes/stats', ['month' => $month, 'year' => $year]);
        if ($res->getStatusCode() === 403) {
            throw new ConnectNoAccess('permission refused');
        }
        $j = $this->decode($res);

        return ['month' => (int) ($j['month'] ?? $month), 'year' => (int) ($j['year'] ?? $year),
            'items' => collect($j['items'] ?? [])->map(fn($i) => ['department_name' => (string) ($i['department_name'] ?? ''), 'count' => (int) ($i['count'] ?? 0)])->values()->all(),
            'total' => (int) ($j['total'] ?? 0)];
    }

    // ---- change an existing meeting (Round 3 part 1, 2026-12-12): edit, delete, signed copy. Never allowed once a signed file exists. ----

    public function update(string $memberId, int $id, string $key, array $data): array
    {
        return $this->changed($this->write($memberId, '/api/v1/mobile/minutes/' . $id, $key, $data, 'PUT'));
    }

    public function delete(string $memberId, int $id, string $key): array
    {
        return $this->changed($this->write($memberId, '/api/v1/mobile/minutes/' . $id, $key, [], 'DELETE'));
    }

    public function uploadSigned(string $memberId, int $id, string $key, string $filePath, string $fileName): array
    {
        return $this->changed($this->write($memberId, '/api/v1/mobile/minutes/' . $id . '/file', $key, [], 'POST', $filePath, $fileName));
    }

    private function changed(array $j): array
    {
        return ['id' => (int) ($j['id'] ?? 0), 'replayed' => (bool) ($j['replayed'] ?? false), 'has_file' => (bool) ($j['has_file'] ?? false), 'deleted' => (bool) ($j['deleted'] ?? false)];
    }

    private function write(string $memberId, string $path, string $key, array $data, string $method, ?string $filePath = null, ?string $fileName = null): array
    {
        $token = $this->gateway->mintToken($memberId, 'minutes:write')['token'];
        $res = $this->gateway->write($path, $token, $key, json_encode($data === [] ? new \stdClass : $data, JSON_UNESCAPED_UNICODE), $filePath, $fileName, $method);
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);
        $j = is_array($j) ? $j : [];

        if ($status === 200 || $status === 201) {
            return $j;
        }
        if (in_array($status, [403, 404, 409, 413, 415, 422, 429, 502, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : ($status === 403 ? 'no_access' : 'refused');
            $raw = isset($j['fields']) ? (array) $j['fields'] : array_keys((array) ($j['errors'] ?? []));
            $fields = array_values(array_filter($raw, fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.*-]{1,60}$/', $f)));
            throw new ConnectRefused($status, $error, array_slice($fields, 0, 20), null);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
    }

    /** The signed file or the PDF as a stream, or null when FPM Connect says it does not exist / is hidden. */
    public function download(string $memberId, int $id, string $kind): ?ResponseInterface
    {
        $res = $this->call($memberId, '/api/v1/mobile/minutes/' . $id . '/' . ($kind === 'pdf' ? 'pdf' : 'file'), [], true);
        if ($res->getStatusCode() === 404) {
            return null;
        }
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }

        return $res;
    }

    /** What the "new meeting" form needs: the committee, the people to tick, the limits. Read pass. */
    public function formOptions(string $memberId): array
    {
        $j = $this->json($memberId, '/api/v1/mobile/minutes/form-options');
        $people = fn($list) => collect($list ?? [])->map(fn($p) => ['id' => (int) ($p['id'] ?? 0), 'name' => (string) ($p['name'] ?? ''), 'post' => $p['post'] ?? null])->values()->all();
        $unit = fn($u) => is_array($u) ? ['id' => (int) ($u['id'] ?? 0), 'name' => (string) ($u['name'] ?? '')] : null;

        return [
            'mode' => (string) ($j['mode'] ?? 'department'),
            'department' => $unit($j['department'] ?? null),
            'local_department' => $unit($j['local_department'] ?? null),
            'local_departments' => collect($j['local_departments'] ?? [])->map($unit)->filter()->values()->all(),
            'attendees' => $people($j['attendees'] ?? []),
            'attendees_by_local_department' => (object) collect($j['attendees_by_local_department'] ?? [])->map($people)->all(),
            'limits' => (object) ($j['limits'] ?? []),
        ];
    }

    /**
     * Create one meeting. A NEW single-use write pass for every attempt (never cached, never retried by us: the app retries
     * with the same idempotency key, so nothing can be created twice).
     */
    public function create(string $memberId, string $idempotencyKey, array $data, ?string $filePath = null, ?string $fileName = null): array
    {
        $token = $this->gateway->mintToken($memberId, 'minutes:write')['token'];
        $res = $this->gateway->createMinutes($token, $idempotencyKey, json_encode($data, JSON_UNESCAPED_UNICODE), $filePath, $fileName);
        $status = $res->getStatusCode();
        $j = json_decode((string) $res->getBody(), true);

        if ($status === 201 && !empty($j['id'])) {
            return ['id' => (int) $j['id'], 'replayed' => (bool) ($j['replayed'] ?? false), 'has_file' => (bool) ($j['has_file'] ?? false)];
        }
        if (in_array($status, [403, 409, 413, 415, 422, 429, 503], true)) {
            $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : 'refused';
            $fields = array_values(array_filter((array) ($j['fields'] ?? []), fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.]{1,40}$/', $f)));
            throw new ConnectRefused($status, $error, $fields);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
    }
}
