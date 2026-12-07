<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// Meeting Minutes from FPM Connect for the app (2026-12-07). Nothing is copied or stored here: for each request our server
// gets (and for a few minutes keeps, encrypted) the member's 15-minute read-only pass, asks FPM Connect, and hands the
// app a SLIM answer. FPM Connect applies the real permission and department rules; this class only forwards.
class ConnectMinutes
{
    // FPM Connect keeps ONE active pass per account (a new one kills the old one), so concurrent requests must share it.
    const PASS_CACHE_SECONDS = 12 * 60;     // a pass lives 15 minutes

    public function __construct(private FpmConnectGateway $gateway) {}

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
        ];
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

    private function json(string $memberId, string $path, array $query = []): array
    {
        $res = $this->call($memberId, $path, $query);
        if ($res->getStatusCode() === 422) {
            throw new RuntimeException('invalid input');
        }

        return $this->decode($res);
    }

    private function decode(ResponseInterface $res): array
    {
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }
        $j = json_decode((string) $res->getBody(), true);
        if (!is_array($j)) {
            throw new RuntimeException('FPM Connect answer is not JSON');
        }

        return $j;
    }

    // one retry with a fresh pass when FPM Connect says the pass is dead (401)
    private function call(string $memberId, string $path, array $query = [], bool $stream = false): ResponseInterface
    {
        $res = null;
        foreach ([false, true] as $fresh) {
            $res = $this->gateway->mobile($path, $query, $this->pass($memberId, $fresh), $stream);
            if ($res->getStatusCode() !== 401) {
                return $res;
            }
        }
        Cache::forget($this->cacheKey($memberId));
        throw new ConnectNoAccess('pass refused');
    }

    private function pass(string $memberId, bool $fresh): string
    {
        $key = $this->cacheKey($memberId);
        if (!$fresh && ($cached = Cache::get($key))) {
            try {
                return Crypt::decryptString($cached);
            } catch (\Throwable $e) {
                // unreadable: mint a new one
            }
        }
        $pass = $this->gateway->mintToken($memberId, 'minutes:read');   // throws ConnectNoAccess when refused
        Cache::put($key, Crypt::encryptString($pass['token']), min(self::PASS_CACHE_SECONDS, max(60, $pass['expires_in'] - 120)));

        return $pass['token'];
    }

    private function cacheKey(string $memberId): string
    {
        return 'connect_pass_' . hash('sha256', $memberId);
    }
}
