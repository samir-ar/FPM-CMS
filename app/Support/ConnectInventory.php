<?php

namespace App\Support;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// Inventory (الجردة) from FPM Connect for the app (2026-12-18). Nothing is stored here: each request gets (and for a few
// minutes keeps, encrypted) the member's 15-minute read pass, asks FPM Connect, and hands the answer on UNCHANGED, because
// the app needs the whole shape (perms, actions, rows). FPM Connect applies the real permission rules; this class only
// forwards and turns its refusals into ConnectRefused (status + error key + Arabic message + wrong fields).
class ConnectInventory extends ConnectReader
{
    const ABILITY = 'inventory:read';
    const CACHE_PREFIX = 'connect_pass_inv_';
    const BASE = '/api/v1/mobile/inventory';

    /** One read: the answer as a list, or a ConnectRefused for 403 / 404 / 409 / 422. */
    public function read(string $memberId, string $path, array $query = []): array
    {
        $res = $this->call($memberId, self::BASE . $path, $query);
        $this->refusals($res);
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }

        return $this->decode($res);
    }

    /** An xlsx / pdf file as a stream. Errors come back as JSON, so the type is checked before the bytes are believed. */
    public function download(string $memberId, string $path, array $query = []): ResponseInterface
    {
        $res = $this->call($memberId, self::BASE . $path, $query, true);
        $this->refusals($res);
        $type = strtolower($res->getHeaderLine('Content-Type'));
        if ($res->getStatusCode() !== 200 || (strpos($type, 'spreadsheetml') === false && strpos($type, 'application/pdf') === false)) {
            throw new RuntimeException('FPM Connect did not send a file');
        }

        return $res;
    }

    // ---- writes (ability inventory:write, one attempt, signed, Idempotency-Key); the answer is handed on as FPM Connect gave it ----

    /** @param array|null $data null = no body at all (DELETE) */
    public function write(string $memberId, string $path, string $key, ?array $data, string $method = 'POST'): array
    {
        $token = $this->gateway->mintToken($memberId, 'inventory:write')['token'];
        $body = $data === null ? '' : json_encode($data === [] ? new \stdClass : $data, JSON_UNESCAPED_UNICODE);
        $res = $this->gateway->write(self::BASE . $path, $token, $key, $body, null, null, $method);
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
            $note = isset($j['message']) && is_string($j['message']) ? mb_substr($j['message'], 0, 300) : null;
            throw new ConnectRefused($status, $error, array_slice($fields, 0, 20), $note);
        }
        throw new RuntimeException('FPM Connect answered ' . $status);
    }

    private function refusals(ResponseInterface $res): void
    {
        $status = $res->getStatusCode();
        if (!in_array($status, [403, 404, 409, 422, 429], true)) {
            return;
        }
        $j = json_decode((string) $res->getBody(), true);
        $j = is_array($j) ? $j : [];
        $default = [403 => 'no_access', 404 => 'not_found', 409 => 'refused', 422 => 'invalid_input', 429 => 'too_many'][$status];
        $error = preg_match('/^[a-z_]{1,40}$/', (string) ($j['error'] ?? '')) ? $j['error'] : $default;
        $raw = isset($j['fields']) ? (array) $j['fields'] : array_keys((array) ($j['errors'] ?? []));
        $fields = array_values(array_filter($raw, fn($f) => is_string($f) && preg_match('/^[A-Za-z0-9_.*-]{1,60}$/', $f)));
        $note = isset($j['message']) && is_string($j['message']) ? mb_substr($j['message'], 0, 300) : null;
        throw new ConnectRefused($status, $error, array_slice($fields, 0, 20), $note);
    }
}
