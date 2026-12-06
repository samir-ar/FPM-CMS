<?php

namespace App\Support;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

// Server-to-server calls to FPM Connect (Referrals + Meeting Minutes in the app, 2026-12-07). The app NEVER calls it and
// never sees the key. Every call is signed so a copied request cannot be replayed or changed:
//   signature = HMAC-SHA256(key, METHOD \n PATH \n sha256(body) \n TIMESTAMP \n NONCE)
// sent in X-FPMC-Timestamp / X-FPMC-Nonce / X-FPMC-Signature. FPM Connect accepts a timestamp within 60 seconds and
// each nonce once. HTTPS only (a plain http address is refused outside local/testing). The key is read from
// config('services.fpm_connect.gateway_key') = .env FPM_CONNECT_GATEWAY_KEY, never logged, never put in an error text.
// HEADER NAMES AND THE CHECKSUM RULE ARE PROVISIONAL until the FPM Connect side is built and agreed.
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
    public function sign(string $method, string $path, string $body = '', ?int $timestamp = null, ?string $nonce = null): array
    {
        $ts = (string) ($timestamp ?? time());
        $nonce = $nonce ?? bin2hex(random_bytes(16));
        $payload = strtoupper($method) . "\n" . $path . "\n" . hash('sha256', $body) . "\n" . $ts . "\n" . $nonce;

        return [
            'X-FPMC-Timestamp' => $ts,
            'X-FPMC-Nonce' => $nonce,
            'X-FPMC-Signature' => hash_hmac('sha256', $payload, (string) $this->key),
        ];
    }

    /**
     * The full list of ACTIVE staff accounts that carry a member id, or an exception (nothing partial, ever).
     * @return array{users: array, ambiguous: array, total: int, checksum: string}
     */
    public function staffSnapshot(): array
    {
        $path = '/api/v1/gateway/staff-snapshot';
        $json = $this->request('GET', $path);

        foreach (['users', 'ambiguous', 'total', 'checksum'] as $field) {
            if (!array_key_exists($field, $json)) {
                throw new RuntimeException('FPM Connect answer is missing a field');
            }
        }
        if (!is_array($json['users']) || !is_array($json['ambiguous'])) {
            throw new RuntimeException('FPM Connect answer has a wrong shape');
        }

        return $json;
    }

    private function request(string $method, string $path, string $body = ''): array
    {
        if (!$this->configured()) {
            throw new RuntimeException('FPM Connect gateway is not configured');
        }
        if (stripos($this->baseUrl, 'https://') !== 0 && !app()->environment('local', 'testing')) {
            throw new RuntimeException('FPM Connect gateway address must be https');
        }

        try {
            $res = $this->http->request($method, $this->baseUrl . $path, [
                'headers' => $this->sign($method, $path, $body) + ['Accept' => 'application/json'],
                'body' => $body === '' ? null : $body,
            ]);
        } catch (GuzzleException $e) {
            // the text of a connection error can hold the address: keep it short and without the key
            throw new RuntimeException('FPM Connect is not reachable');
        }

        if ($res->getStatusCode() !== 200) {
            throw new RuntimeException('FPM Connect answered ' . $res->getStatusCode());
        }
        $json = json_decode((string) $res->getBody(), true);
        if (!is_array($json)) {
            throw new RuntimeException('FPM Connect answer is not JSON');
        }

        return $json;
    }
}
