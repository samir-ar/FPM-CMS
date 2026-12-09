<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Support\FpmConnectGateway;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** FPM Connect changes through the app: the whole content is inside the app signature (2026-12-08). */
class ConnectSealedWritesTest extends CouncilTestCase
{
    private const TOKEN = 'T-SEALED-TOKEN-0001';
    private const KEY = '11111111-2222-4333-8444-555555555555';
    private const WRITES = ['connect-minutes-create', 'connect-referrals-comment', 'connect-referrals-transfer', 'connect-referrals-status',
        'connect-referrals-create', 'connect-referrals-edit', 'connect-referrals-attach', 'connect-referrals-email'];

    private array $sent = [];
    private string $member;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.api_hmac_secret' => 'test-secret']);
        Cache::flush();
        $this->member = (string) $this->sampleMemberIds(1)[0];
        DB::table('app_users')->whereRaw("TRIM(LEADING '0' FROM member_id) = ?", [ltrim($this->member, '0')])->update(['deleted_at' => now()]);
        $this->makeAppUser('T sealed writer', $this->member, ['token' => self::TOKEN, 'verified' => 1, 'member_status' => 1, 'deleted_at' => null]);
        DB::table('connect_staff_access')->delete();
        ConnectStaffAccess::create(['member_id' => ltrim($this->member, '0'), 'fpm_user_id' => 5, 'roles' => [],
            'perms' => ['minutes' => ['view' => true, 'create' => true], 'referrals' => ['show' => true, 'view' => true, 'my' => true, 'create' => true, 'print' => true]]]);
        $this->useGateway();
    }

    protected function tearDown(): void
    {
        DB::table('connect_staff_access')->delete();
        parent::tearDown();
    }

    private function useGateway(): void
    {
        $body = json_encode(['token' => 'tok', 'expires_in' => 900]);
        $ts = (string) time();
        $pass = new Response(200, ['X-Gateway-Response-Timestamp' => $ts, 'X-Gateway-Response-Signature' => FpmConnectGateway::responseSignature('unit-test-key', $ts, $body)], $body);
        $stack = HandlerStack::create(new MockHandler([$pass, new Response(201, [], json_encode(['message' => 'ok']))]));
        $stack->push(Middleware::history($this->sent));
        app()->instance(FpmConnectGateway::class, new FpmConnectGateway(new Client(['handler' => $stack, 'http_errors' => false]), 'https://connect.test', 'unit-test-key'));
    }

    // what the app's interceptor computes for a request whose only signed text field is "payload"
    private function headers(string $endpoint, string $payload): array
    {
        $ts = (string) time();
        $nonce = bin2hex(random_bytes(8));
        $canonical = "POST\napi/v2/$endpoint\n$ts\n$nonce\npayload=$payload";

        return ['token' => self::TOKEN, 'X-Timestamp' => $ts, 'X-Nonce' => $nonce, 'X-Signature' => hash_hmac('sha256', $canonical, 'test-secret'), 'Accept' => 'application/json'];
    }

    private function email(array $extra = []): string
    {
        return json_encode($extra + ['id' => 4, 'idempotency_key' => self::KEY, 'subject' => ' موضوع ', 'body' => "سطر\nثانٍ & = ?",
            'to' => ['a@example.org'], 'cc' => ['b@example.org']], JSON_UNESCAPED_UNICODE);
    }

    // what reached FPM Connect besides the pass request
    private function forwarded(): string
    {
        return count($this->sent) < 2 ? '' : (string) $this->sent[1]['request']->getBody();
    }

    public function test_every_change_refuses_a_login_without_the_signature()
    {
        foreach (self::WRITES as $endpoint) {
            $this->post("/api/v2/$endpoint", ['id' => 4], ['token' => self::TOKEN, 'Accept' => 'application/json'])->assertStatus(403);
        }
        $this->assertSame([], $this->sent);
    }

    public function test_a_signed_request_is_not_enough_without_the_sealed_block()
    {
        $ts = (string) time();
        $headers = ['token' => self::TOKEN, 'X-Timestamp' => $ts, 'X-Nonce' => 'n1', 'Accept' => 'application/json',
            'X-Signature' => hash_hmac('sha256', "POST\napi/v2/connect-referrals-comment\n$ts\nn1\nbody=hi&id=4", 'test-secret')];
        $this->post('/api/v2/connect-referrals-comment', ['id' => 4, 'body' => 'hi'], $headers)->assertStatus(403);
        $this->assertSame([], $this->sent);
    }

    public function test_the_sealed_content_reaches_fpm_connect_and_a_repeat_is_refused()
    {
        $payload = $this->email();
        $headers = $this->headers('connect-referrals-email', $payload);
        $this->post('/api/v2/connect-referrals-email', ['payload' => $payload], $headers)->assertStatus(201);

        $got = json_decode($this->forwarded(), true);
        $this->assertSame(['a@example.org'], $got['to']);
        $this->assertSame(['b@example.org'], $got['cc']);
        $this->assertSame('موضوع', $got['subject']);
        $this->assertSame("سطر\nثانٍ & = ?", $got['body']);

        $this->post('/api/v2/connect-referrals-email', ['payload' => $payload], $headers)->assertStatus(403);
        $this->assertCount(2, $this->sent);
    }

    public function test_a_changed_recipient_breaks_the_signature()
    {
        $headers = $this->headers('connect-referrals-email', $this->email());
        $this->post('/api/v2/connect-referrals-email', ['payload' => $this->email(['to' => ['thief@example.org']])], $headers)->assertStatus(403);
        $this->assertSame([], $this->sent);
    }

    public function test_fields_added_outside_the_sealed_block_are_ignored()
    {
        $payload = $this->email();
        $this->post('/api/v2/connect-referrals-email?cc[]=query@example.org', ['payload' => $payload, 'to' => ['thief@example.org']],
            $this->headers('connect-referrals-email', $payload))->assertStatus(201);

        $this->assertStringNotContainsString('thief@', $this->forwarded());
        $this->assertStringNotContainsString('query@', $this->forwarded());
        $this->assertStringContainsString('a@example.org', $this->forwarded());
    }

    public function test_a_file_must_match_its_fingerprint_and_keeps_the_signed_name()
    {
        $file = UploadedFile::fake()->createWithContent('other.pdf', "%PDF-1.4\n%real\n");
        $seal = fn(string $hash) => json_encode(['id' => 4, 'idempotency_key' => self::KEY, 'file_name' => 'محضر.pdf', 'file_sha256' => $hash], JSON_UNESCAPED_UNICODE);

        $wrong = $seal(hash('sha256', 'something else'));
        $this->post('/api/v2/connect-referrals-attach', ['payload' => $wrong, 'file' => $file], $this->headers('connect-referrals-attach', $wrong))->assertStatus(403);
        $this->assertSame([], $this->sent);

        $right = $seal(hash_file('sha256', $file->getRealPath()));
        // the file the seal speaks of is missing
        $this->post('/api/v2/connect-referrals-attach', ['payload' => $right], $this->headers('connect-referrals-attach', $right))->assertStatus(403);

        $this->post('/api/v2/connect-referrals-attach', ['payload' => $right, 'file' => $file], $this->headers('connect-referrals-attach', $right))->assertStatus(201);
        $this->assertStringContainsString('محضر.pdf', $this->forwarded());
        $this->assertStringNotContainsString('other.pdf', $this->forwarded());
    }

    public function test_each_member_has_their_own_limit_for_each_action()
    {
        $send = function (string $endpoint) {
            $payload = $this->email();

            return $this->post("/api/v2/$endpoint", ['payload' => $payload], $this->headers($endpoint, $payload));
        };
        for ($i = 0; $i < 5; $i++) {
            $this->assertNotSame(429, $send('connect-referrals-email')->getStatusCode());
        }
        $send('connect-referrals-email')->assertStatus(429)->assertJson(['error' => 'too_many_attempts']);
        // another action of the same member is not affected
        $this->assertNotSame(429, $send('connect-referrals-comment')->getStatusCode());

        // another member on the same internet address is not affected
        $other = (string) $this->sampleMemberIds(2)[1];
        DB::table('app_users')->whereRaw("TRIM(LEADING '0' FROM member_id) = ?", [ltrim($other, '0')])->update(['deleted_at' => now()]);
        $this->makeAppUser('T sealed other', $other, ['token' => 'T-SEALED-TOKEN-0002', 'verified' => 1, 'member_status' => 1, 'deleted_at' => null]);
        $payload = $this->email();
        $this->assertNotSame(429, $this->post('/api/v2/connect-referrals-email', ['payload' => $payload],
            ['token' => 'T-SEALED-TOKEN-0002'] + $this->headers('connect-referrals-email', $payload))->getStatusCode());
    }
}
