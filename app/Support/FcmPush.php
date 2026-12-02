<?php

namespace App\Support;

use Firebase\JWT\JWT;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

// Push notifications through Firebase Cloud Messaging (HTTP v1). The login is a Google "service account" file kept
// OUTSIDE the project folder and named only in .env (FCM_CREDENTIALS_PATH): never in git, notes or chat.
//
// One message per device (FCM has no "send this text to a list of ids"), sent several at a time. Each device gets the
// Arabic or English text that matches the language the member uses in the app (OneSignal did that choice for us).
// Devices Firebase says are gone (app uninstalled, token expired) are handed back so the caller can clear them.
class FcmPush
{
    private const SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
    private const CONCURRENCY = 25;
    private const DEFAULT_LANGUAGE = 'ar';

    private ?array $credentials;
    private Client $http;

    public function __construct(?array $credentials = null, ?Client $http = null)
    {
        $this->credentials = $credentials ?? self::loadCredentials();
        $this->http = $http ?? new Client(['timeout' => 30]);
    }

    public static function loadCredentials(): ?array
    {
        $path = config('services.fcm.credentials_path');
        if (!$path || !is_readable($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        return (is_array($json) && !empty($json['private_key']) && !empty($json['client_email']) && !empty($json['project_id'])) ? $json : null;
    }

    public function enabled(): bool
    {
        return $this->credentials !== null;
    }

    // The member ids allowed to get a Firebase push on THIS server, or null = everybody (production).
    public static function onlyMemberIds(): ?array
    {
        $list = trim((string) config('services.fcm.only_member_ids'));
        if ($list === '') {
            return null;
        }

        return array_values(array_filter(array_map(fn($v) => MemberId::normalize($v), explode(',', $list)), fn($v) => $v !== ''));
    }

    private function accessToken(): string
    {
        $cacheKey = 'fcm-access-token:' . md5($this->credentials['client_email']);
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        $tokenUri = $this->credentials['token_uri'] ?? 'https://oauth2.googleapis.com/token';
        $now = time();
        $jwt = JWT::encode([
            'iss' => $this->credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ], $this->credentials['private_key'], 'RS256');

        $response = $this->http->post($tokenUri, ['form_params' => [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]]);
        $body = json_decode((string) $response->getBody(), true);

        if (empty($body['access_token'])) {
            throw new \RuntimeException('Google gave no access token');
        }

        Cache::put($cacheKey, $body['access_token'], max(60, (int) ($body['expires_in'] ?? 3600) - 300));

        return $body['access_token'];
    }

    // Plain strings only (FCM refuses anything else in "data"); empty values are dropped.
    private static function dataStrings(array $data): array
    {
        $out = [];
        foreach ($data as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $out[(string) $key] = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return $out;
    }

    // The text for one language; when that language is empty, the other one.
    private static function pick(array $texts, string $lang): string
    {
        $other = $lang === 'ar' ? 'en' : 'ar';

        return (string) (($texts[$lang] ?? '') !== '' ? $texts[$lang] : ($texts[$other] ?? ''));
    }

    public static function buildMessage(string $token, string $title, string $body, ?string $image, array $data, $badge = null): array
    {
        $notification = ['title' => $title, 'body' => $body];
        if ($image) {
            $notification['image'] = $image;
        }

        $androidNotification = ['channel_id' => 'fpm_default', 'color' => '#F78E1E'];
        if ($image) {
            $androidNotification['image'] = $image;
        }

        $aps = ['sound' => 'default'];
        if ($badge !== null && $badge !== '') {
            $aps['badge'] = (int) $badge;
        }

        $apns = ['headers' => ['apns-priority' => '10'], 'payload' => ['aps' => $aps]];
        if ($image) {
            // lets an iPhone notification extension download the picture (none is installed in the app yet)
            $apns['payload']['aps']['mutable-content'] = 1;
            $apns['fcm_options'] = ['image' => $image];
        }

        $message = [
            'token' => $token,
            'notification' => $notification,
            'android' => ['priority' => 'HIGH', 'notification' => $androidNotification],
            'apns' => $apns,
        ];
        if ($dataStrings = self::dataStrings($data)) {
            $message['data'] = $dataStrings;
        }

        return ['message' => $message];
    }

    /**
     * @param array<int, array{token: string, lang: ?string}> $targets
     * @param array $info  the same array the OneSignal sender gets: headings[en|ar], contents[en|ar], image, ios_badgeCount
     * @return array{sent: int, failed: int, invalid_tokens: string[], error: ?string}
     */
    public function send(array $targets, array $info, array $data = []): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'invalid_tokens' => [], 'error' => null];

        if (!$targets) {
            return $result;
        }
        if (!$this->enabled()) {
            $result['error'] = 'Firebase is not configured (FCM_CREDENTIALS_PATH)';

            return $result;
        }

        try {
            $access = $this->accessToken();
        } catch (\Throwable $e) {
            $result['error'] = 'Firebase login failed: ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 160);

            return $result;
        }

        $url = 'https://fcm.googleapis.com/v1/projects/' . $this->credentials['project_id'] . '/messages:send';
        $headings = $info['headings'] ?? [];
        $contents = $info['contents'] ?? [];
        $image = $info['image'] ?? null;
        $badge = $info['ios_badgeCount'] ?? null;
        $targets = array_values($targets);
        $firstError = null;

        $requests = function () use ($targets, $url, $access, $headings, $contents, $image, $badge, $data) {
            foreach ($targets as $i => $target) {
                $lang = in_array($target['lang'] ?? null, ['ar', 'en'], true) ? $target['lang'] : self::DEFAULT_LANGUAGE;
                $payload = self::buildMessage($target['token'], self::pick($headings, $lang), self::pick($contents, $lang), $image, $data, $badge);

                yield $i => new PsrRequest('POST', $url, [
                    'Authorization' => 'Bearer ' . $access,
                    'Content-Type' => 'application/json; charset=utf-8',
                ], json_encode($payload, JSON_UNESCAPED_UNICODE));
            }
        };

        $pool = new Pool($this->http, $requests(), [
            'concurrency' => self::CONCURRENCY,
            'fulfilled' => function ($response, $i) use (&$result) {
                $result['sent']++;
            },
            'rejected' => function ($reason, $i) use (&$result, &$firstError, $targets) {
                $status = 0;
                $message = '';
                $errorStatus = '';
                if ($reason instanceof RequestException && $reason->hasResponse()) {
                    $status = $reason->getResponse()->getStatusCode();
                    $body = json_decode((string) $reason->getResponse()->getBody(), true);
                    $message = (string) ($body['error']['message'] ?? '');
                    $errorStatus = (string) ($body['error']['status'] ?? '');
                } elseif ($reason instanceof \Throwable) {
                    $message = $reason->getMessage();
                }

                // the device is gone (uninstalled / token expired) or the token is not a Firebase token at all
                $gone = $status === 404 || $errorStatus === 'NOT_FOUND' || $errorStatus === 'UNREGISTERED'
                    || ($status === 400 && stripos($message, 'registration token') !== false);

                if ($gone) {
                    $result['invalid_tokens'][] = $targets[$i]['token'];

                    return;
                }

                $result['failed']++;
                $firstError = $firstError ?? ('HTTP ' . $status . ' ' . ($errorStatus ?: '') . ' ' . substr(preg_replace('/\s+/', ' ', $message), 0, 120));
                if ($status === 401) {
                    Cache::forget('fcm-access-token:' . md5($this->credentials['client_email']));
                }
            },
        ]);
        $pool->promise()->wait();

        if ($result['sent'] === 0 && $result['failed'] > 0) {
            $result['error'] = 'Every Firebase send failed (first: ' . trim($firstError) . ')';
        }

        Log::info('FCM push', ['sent' => $result['sent'], 'failed' => $result['failed'], 'gone' => count($result['invalid_tokens']), 'title' => $headings['en'] ?? null, 'image' => $image ? 'yes' : 'no']);

        return $result;
    }
}
