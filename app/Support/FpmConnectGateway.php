<?php

namespace App\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

// Server-to-server calls to FPM Connect (Referrals + Meeting Minutes in the app, 2026-12-07). The app NEVER calls it and
// never sees the key. Every call is signed so a copied request cannot be replayed or changed:
//   signature = hex HMAC-SHA256(key, METHOD \n PATH \n QUERY \n TIMESTAMP \n NONCE \n sha256hex(body))   (no trailing newline)
// sent in X-Gateway-Timestamp / X-Gateway-Nonce / X-Gateway-Signature. FPM Connect accepts a timestamp within 60 seconds
// and each nonce once. ITS ANSWER IS SIGNED TOO and is verified here before it is believed:
//   X-Gateway-Response-Signature = hex HMAC(key, RESPONSE_TIMESTAMP \n sha256hex(raw body)), header X-Gateway-Response-Timestamp.
// The contract is FPM Connect's MOBILE_GATEWAY_API.md (branch mobile-gateway). HTTPS only (a plain http address is refused outside local/testing). The key is read from
// config('services.fpm_connect.gateway_key') = .env FPM_CONNECT_GATEWAY_KEY, never logged, never put in an error text.
class FpmConnectGateway
{
    private ?string $baseUrl;
    private ?string $key;
    private Client $http;

    public function __construct(?Client $http = null, ?string $baseUrl = null, ?string $key = null)
    {
        $this->baseUrl = rtrim((string) ($baseUrl ?? config('services.fpm_connect.base_url')), '/');
        $this->key = $key ?? config('services.fpm_connect.gateway_key');
        $this->http = $http ?? new Client(['timeout' => (int) config('services.fpm_connect.timeout', 10), 'http_errors' => false]);
    }

    public function configured(): bool
    {
        return $this->baseUrl !== '' && !empty($this->key);
    }

    /** The three signature headers for one request (public so a test can check them). */
    public function sign(string $method, string $path, string $query = '', string $body = '', ?int $timestamp = null, ?string $nonce = null, ?string $bodyHash = null): array
    {
        $ts = (string) ($timestamp ?? time());
        $nonce = $nonce ?? bin2hex(random_bytes(16));   // 32 chars of [0-9a-f]: inside FPM Connect's 16-64 [A-Za-z0-9_-]
        $payload = implode("\n", [strtoupper($method), $path, $query, $ts, $nonce, $bodyHash ?? hash('sha256', $body)]);

        return [
            'X-Gateway-Timestamp' => $ts,
            'X-Gateway-Nonce' => $nonce,
            'X-Gateway-Signature' => hash_hmac('sha256', $payload, (string) $this->key),
        ];
    }

    /** What FPM Connect signs on its answer (public so a test can build a valid one). */
    public static function responseSignature(string $key, string $timestamp, string $rawBody): string
    {
        return hash_hmac('sha256', $timestamp . "\n" . hash('sha256', $rawBody), $key);
    }

    /**
     * The full list of ACTIVE staff accounts that carry a member id, or an exception (nothing partial, ever).
     * @return array{users: array, ambiguous: array, total: int, checksum: string}
     */
    public function staffSnapshot(): array
    {
        $path = '/api/v1/gateway/staff-snapshot';
        $json = $this->request('GET', $path);

        foreach (['users', 'ambiguous', 'total', 'checksum', 'generated_at', 'ambiguous_total'] as $field) {
            if (!array_key_exists($field, $json)) {
                throw new RuntimeException('FPM Connect answer is missing a field');
            }
        }
        if (!is_array($json['users']) || !is_array($json['ambiguous'])) {
            throw new RuntimeException('FPM Connect answer has a wrong shape');
        }

        return $json;
    }

    /**
     * A 15-minute, read-only pass for ONE member (FPM Connect re-checks live that the account exists, is active, still has
     * this member id, is not an admin and holds the permission). Throws ConnectNoAccess when it refuses.
     * @return array{token: string, expires_in: int}
     */
    public function mintToken(string $memberId, string $ability = 'minutes:read'): array
    {
        $json = $this->request('POST', '/api/v1/gateway/token', json_encode(['member_id' => $memberId, 'ability' => $ability]));
        if (empty($json['token']) || !is_string($json['token'])) {
            throw new RuntimeException('FPM Connect gave no pass');
        }

        return ['token' => $json['token'], 'expires_in' => (int) ($json['expires_in'] ?? 900)];
    }

    /**
     * A read-only call to the mobile endpoints with the member's pass (NOT signed: the pass is the proof, and FPM Connect
     * only accepts it from our server's address). Returns the raw response; the caller decides what to do with the status.
     */
    public function mobile(string $path, array $query, string $token, bool $stream = false): \Psr\Http\Message\ResponseInterface
    {
        if (!$this->configured()) {
            throw new RuntimeException('FPM Connect gateway is not configured');
        }
        if (!$this->addressAllowed()) {
            throw new RuntimeException('FPM Connect gateway address must be https');
        }
        if (strpos($path, '/api/v1/mobile/') !== 0 || strpos($path, '..') !== false) {
            throw new RuntimeException('not a mobile path');
        }
        try {
            return $this->http->request('GET', $this->baseUrl . $path, [
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
                'query' => $query,
                'stream' => $stream,
            ]);
        } catch (GuzzleException $e) {
            throw new RuntimeException('FPM Connect is not reachable');
        }
    }

    /** The body hash FPM Connect expects for a multipart write (only the parts "data" and "file"). */
    public static function multipartHash(string $data, string $fileBytes): string
    {
        return hash('sha256', "multipart\n" . hash('sha256', $data) . "\n" . hash('sha256', $fileBytes));
    }

    /** Several files (files[]): the same line, one hash per file in the order the parts are sent (Round 3 part 3). */
    public static function multipartHashMany(string $data, array $fileBytes): string
    {
        return hash('sha256', "multipart\n" . hash('sha256', $data) . implode('', array_map(fn($b) => "\n" . hash('sha256', (string) $b), array_values($fileBytes))));
    }

    /**
     * Create one Meeting Minutes: the member's single-use WRITE pass AND our signature, with the submission's Idempotency-Key.
     * JSON body without a file, multipart ("data" + "file") with one. Returns the raw response.
     */
    public function createMinutes(string $token, string $idempotencyKey, string $data, ?string $filePath = null, ?string $fileName = null): \Psr\Http\Message\ResponseInterface
    {
        if (!$this->configured() || !$this->addressAllowed()) {
            throw new RuntimeException('FPM Connect gateway is not configured for this address');
        }
        $path = '/api/v1/mobile/minutes';
        $headers = ['Authorization' => 'Bearer ' . $token, 'Idempotency-Key' => $idempotencyKey, 'Accept' => 'application/json'];
        $options = [];
        if ($filePath === null) {
            $headers += $this->sign('POST', $path, '', $data) + ['Content-Type' => 'application/json'];
            $options['body'] = $data;
        } else {
            $bytes = (string) file_get_contents($filePath);
            $headers += $this->sign('POST', $path, '', '', null, null, self::multipartHash($data, $bytes));
            $options['multipart'] = [
                ['name' => 'data', 'contents' => $data],
                ['name' => 'file', 'contents' => $bytes, 'filename' => $fileName ?: 'file'],
            ];
            $options['timeout'] = 60;
        }
        try {
            return $this->http->request('POST', $this->baseUrl . $path, ['headers' => $headers] + $options);
        } catch (GuzzleException $e) {
            throw new RuntimeException('FPM Connect is not reachable');
        }
    }

    /**
     * A write to a mobile endpoint (referrals): the single-use WRITE pass AND our signature, with the action's
     * Idempotency-Key. JSON body, or multipart ("data" + "file") when there is a file. Returns the raw response.
     */
    /** @param string|array|null $filePath one file path, or a list of ['path' => ..., 'name' => ...] sent as files[] */
    public function write(string $path, string $token, string $idempotencyKey, string $body, $filePath = null, ?string $fileName = null, string $method = 'POST'): \Psr\Http\Message\ResponseInterface
    {
        if (!$this->configured() || !$this->addressAllowed()) {
            throw new RuntimeException('FPM Connect gateway is not configured for this address');
        }
        if (strpos($path, '/api/v1/mobile/') !== 0 || strpos($path, '..') !== false) {
            throw new RuntimeException('not a mobile path');
        }
        $headers = ['Authorization' => 'Bearer ' . $token, 'Idempotency-Key' => $idempotencyKey, 'Accept' => 'application/json'];
        if ($filePath === null) {
            $headers += ['Content-Type' => 'application/json'] + $this->sign($method, $path, '', $body);
            $options = ['body' => $body, 'timeout' => 60];   // an e-mail is sent inside the request
        } elseif (is_array($filePath)) {
            $bytes = array_map(fn($f) => (string) file_get_contents($f['path']), array_values($filePath));
            $headers += $this->sign($method, $path, '', '', null, null, self::multipartHashMany($body, $bytes));
            $parts = [['name' => 'data', 'contents' => $body]];
            foreach (array_values($filePath) as $i => $f) {
                $parts[] = ['name' => 'files[]', 'contents' => $bytes[$i], 'filename' => $f['name'] ?: 'file'];
            }
            $options = ['multipart' => $parts, 'timeout' => 120];
        } else {
            $bytes = (string) file_get_contents($filePath);
            $headers += $this->sign($method, $path, '', '', null, null, self::multipartHash($body, $bytes));
            $options = ['multipart' => [['name' => 'data', 'contents' => $body], ['name' => 'file', 'contents' => $bytes, 'filename' => $fileName ?: 'file']], 'timeout' => 60];
        }
        try {
            return $this->http->request($method, $this->baseUrl . $path, ['headers' => $headers] + $options);
        } catch (GuzzleException $e) {
            throw new RuntimeException('FPM Connect is not reachable');
        }
    }

    /**
     * A read-pass POST that changes nothing (the circular PDF/Word PREVIEW with unsaved options): the member's read pass AND our
     * signature, JSON body. Returns the raw response (streamed when asked).
     */
    public function mobilePost(string $path, string $token, string $body, bool $stream = false): \Psr\Http\Message\ResponseInterface
    {
        if (!$this->configured() || !$this->addressAllowed()) {
            throw new RuntimeException('FPM Connect gateway is not configured for this address');
        }
        if (strpos($path, '/api/v1/mobile/') !== 0 || strpos($path, '..') !== false) {
            throw new RuntimeException('not a mobile path');
        }
        $headers = ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json', 'Content-Type' => 'application/json'] + $this->sign('POST', $path, '', $body);
        try {
            return $this->http->request('POST', $this->baseUrl . $path, ['headers' => $headers, 'body' => $body, 'stream' => $stream, 'timeout' => 60]);
        } catch (GuzzleException $e) {
            throw new RuntimeException('FPM Connect is not reachable');
        }
    }

    private function request(string $method, string $path, string $body = '', string $query = ''): array
    {
        if (!$this->configured()) {
            throw new RuntimeException('FPM Connect gateway is not configured');
        }
        if (!$this->addressAllowed()) {
            throw new RuntimeException('FPM Connect gateway address must be https');
        }

        $headers = $this->sign($method, $path, $query, $body) + ['Accept' => 'application/json'];
        if ($body !== '') {
            $headers['Content-Type'] = 'application/json';
        }

        try {
            $res = $this->http->request($method, $this->baseUrl . $path . ($query === '' ? '' : '?' . $query), [
                'headers' => $headers,
                'body' => $body === '' ? null : $body,
            ]);
        } catch (GuzzleException $e) {
            // the text of a connection error can hold the address: keep it short and without the key
            throw new RuntimeException('FPM Connect is not reachable');
        }

        if ($res->getStatusCode() === 503 && str_contains((string) $res->getBody(), 'writes_disabled')) {
            throw new ConnectRefused(503, 'writes_disabled');
        }
        if ($res->getStatusCode() === 403 && str_contains((string) $res->getBody(), 'no_access')) {
            throw new ConnectNoAccess('no access');
        }
        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }
        $raw = (string) $res->getBody();
        $this->verifyResponse($res->getHeaderLine('X-Gateway-Response-Timestamp'), $res->getHeaderLine('X-Gateway-Response-Signature'), $raw);
        $json = json_decode($raw, true);
        if (!is_array($json)) {
            throw new RuntimeException('FPM Connect answer is not JSON');
        }

        return $json;
    }

    // https everywhere; plain http only in local/testing, or to this very box (127.0.0.1) for the staging stand-in (never leaves the machine)
    private function addressAllowed(): bool
    {
        if (stripos($this->baseUrl, 'https://') === 0 || app()->environment('local', 'testing')) {
            return true;
        }

        return (bool) preg_match('#^http://127\.0\.0\.1(:[0-9]{2,5})?$#i', $this->baseUrl);
    }

    // A forged, changed or old answer is refused: the answer must carry a fresh timestamp and a valid signature.
    private function verifyResponse(string $timestamp, string $signature, string $rawBody): void
    {
        if ($timestamp === '' || $signature === '' || !ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 60) {
            throw new RuntimeException('FPM Connect answer is not signed or is stale');
        }
        if (!hash_equals(self::responseSignature((string) $this->key, $timestamp, $rawBody), strtolower($signature))) {
            throw new RuntimeException('FPM Connect answer signature is wrong');
        }
    }
}
