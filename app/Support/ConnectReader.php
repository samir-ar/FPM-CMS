<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

// The member's 15-minute read-only pass for one area of FPM Connect (minutes or referrals), kept encrypted for a few
// minutes, and the calls made with it. One pass carries one ability, so each area keeps its own.
abstract class ConnectReader
{
    // FPM Connect keeps ONE active pass per account and ability (a new one kills the old one), so requests share it.
    const PASS_CACHE_SECONDS = 12 * 60;     // a pass lives 15 minutes
    const ABILITY = '';
    const CACHE_PREFIX = '';

    public function __construct(protected FpmConnectGateway $gateway) {}

    protected function json(string $memberId, string $path, array $query = []): array
    {
        $res = $this->call($memberId, $path, $query);
        if ($res->getStatusCode() === 422) {
            throw new RuntimeException('invalid input');
        }

        return $this->decode($res);
    }

    protected function decode(ResponseInterface $res): array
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
    protected function call(string $memberId, string $path, array $query = [], bool $stream = false): ResponseInterface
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

    // the same, as a signed POST that changes nothing (preview)
    protected function callPost(string $memberId, string $path, string $body, bool $stream = false): ResponseInterface
    {
        $res = null;
        foreach ([false, true] as $fresh) {
            $res = $this->gateway->mobilePost($path, $this->pass($memberId, $fresh), $body, $stream);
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
        $pass = $this->gateway->mintToken($memberId, static::ABILITY);   // throws ConnectNoAccess when refused
        Cache::put($key, Crypt::encryptString($pass['token']), min(self::PASS_CACHE_SECONDS, max(60, $pass['expires_in'] - 120)));

        return $pass['token'];
    }

    private function cacheKey(string $memberId): string
    {
        return static::CACHE_PREFIX . hash('sha256', $memberId);
    }
}
