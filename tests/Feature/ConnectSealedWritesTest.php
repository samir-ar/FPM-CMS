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
        'connect-referrals-create', 'connect-referrals-edit', 'connect-referrals-attach', 'connect-referrals-email', 'connect-applications-create', 'connect-applications-edit', 'connect-applications-upload', 'connect-applications-clear-signature', 'connect-applications-review'];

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

    // ---- several files (referrals, Round 3 part 3, 2026-12-12) ----

    private function pdf(string $name, string $text): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%$text\n");
    }

    private function listOf(array $files, array $names): array
    {
        $out = [];
        foreach ($files as $i => $f) {
            $out[] = ['sha256' => hash_file('sha256', $f->getRealPath()), 'name' => $names[$i]];
        }

        return $out;
    }

    public function test_several_files_go_on_as_files_in_order_with_the_matching_signature()
    {
        $a = $this->pdf('a.pdf', 'one');
        $b = $this->pdf('b.pdf', 'two');
        $payload = json_encode(['id' => 4, 'idempotency_key' => self::KEY, 'file_list' => $this->listOf([$a, $b], ['أول.pdf', 'ثاني.pdf'])], JSON_UNESCAPED_UNICODE);
        $this->post('/api/v2/connect-referrals-attach', ['payload' => $payload, 'files' => [$a, $b]], $this->headers('connect-referrals-attach', $payload))->assertStatus(201);

        $w = $this->sent[1]['request'];
        $body = (string) $w->getBody();
        $this->assertSame(2, substr_count($body, 'name="files[]"'));
        $this->assertStringNotContainsString('name="file"', $body);
        $this->assertLessThan(strpos($body, 'ثاني.pdf'), strpos($body, 'أول.pdf'));
        $expected = app(FpmConnectGateway::class)->sign('POST', '/api/v1/mobile/referrals/4/attachments', '', '', (int) $w->getHeaderLine('X-Gateway-Timestamp'),
            $w->getHeaderLine('X-Gateway-Nonce'), FpmConnectGateway::multipartHashMany('{}', [file_get_contents($a->getRealPath()), file_get_contents($b->getRealPath())]));
        $this->assertSame($expected['X-Gateway-Signature'], $w->getHeaderLine('X-Gateway-Signature'));
    }

    public function test_the_signature_line_for_several_files_is_the_documented_one()
    {
        $this->assertSame(hash('sha256', "multipart\n" . hash('sha256', 'D') . "\n" . hash('sha256', 'F1') . "\n" . hash('sha256', 'F2')), FpmConnectGateway::multipartHashMany('D', ['F1', 'F2']));
        $this->assertSame(FpmConnectGateway::multipartHash('D', 'F1'), FpmConnectGateway::multipartHashMany('D', ['F1']));
    }

    public function test_a_wrong_fingerprint_or_mixed_file_and_files_or_a_named_entry_is_refused()
    {
        $a = $this->pdf('a.pdf', 'one');
        $b = $this->pdf('b.pdf', 'two');
        $good = $this->listOf([$a, $b], ['a.pdf', 'b.pdf']);
        $bad = $good;
        $bad[1]['sha256'] = hash('sha256', 'other');
        foreach ([[['file_list' => $bad], ['files' => [$a, $b]]], [['file_list' => $good, 'file_sha256' => $good[0]['sha256'], 'file_name' => 'a.pdf'], ['file' => $a, 'files' => [$a, $b]]],
            [['file_list' => $good], ['files' => ['x' => $a, 'y' => $b]]], [['file_list' => [$good[0]]], ['files' => [$a, $b]]]] as [$extra, $files]) {
            $payload = json_encode(['id' => 4, 'idempotency_key' => self::KEY] + $extra);
            $this->post('/api/v2/connect-referrals-attach', ['payload' => $payload] + $files, $this->headers('connect-referrals-attach', $payload))->assertStatus(403);
        }
        $this->assertSame([], $this->sent);
    }

    public function test_a_bad_file_in_the_list_is_named_by_its_position()
    {
        $a = $this->pdf('a.pdf', 'one');
        $b = UploadedFile::fake()->createWithContent('b.exe', "MZ\x90\x00\x03");
        $payload = json_encode(['id' => 4, 'idempotency_key' => self::KEY, 'file_list' => $this->listOf([$a, $b], ['a.pdf', 'b.exe'])]);
        $res = $this->post('/api/v2/connect-referrals-attach', ['payload' => $payload, 'files' => [$a, $b]], $this->headers('connect-referrals-attach', $payload));
        $res->assertStatus(422);
        $this->assertSame(['files.1'], $res->json('fields'));
        $this->assertSame([], $this->sent);
    }

    public function test_more_than_five_files_are_refused_here_and_edit_takes_no_files()
    {
        $files = array_map(fn($i) => $this->pdf("f$i.pdf", "n$i"), range(1, 6));
        $payload = json_encode(['id' => 4, 'idempotency_key' => self::KEY, 'file_list' => $this->listOf($files, array_map(fn($i) => "f$i.pdf", range(1, 6)))]);
        $this->post('/api/v2/connect-referrals-attach', ['payload' => $payload, 'files' => $files], $this->headers('connect-referrals-attach', $payload))->assertStatus(422);

        $a = $this->pdf('a.pdf', 'one');
        $p2 = json_encode(['id' => 4, 'idempotency_key' => self::KEY, 'data' => 'x', 'subject' => 'موضوع', 'file_list' => $this->listOf([$a], ['a.pdf'])]);
        $this->post('/api/v2/connect-referrals-edit', ['payload' => $p2, 'files' => [$a]], $this->headers('connect-referrals-edit', $p2))->assertStatus(422);
        $this->assertSame([], $this->sent);
    }

    public function test_a_personal_info_form_keeps_its_nested_shape_through_the_seal()
    {
        $row = ConnectStaffAccess::where('member_id', ltrim($this->member, '0'))->first();
        $row->perms = $row->perms + ['applications' => ['view' => true, 'create' => true]];
        $row->save();
        $payload = json_encode(['idempotency_key' => self::KEY, 'member_id' => '55', 'application_date' => '2026-12-01', 'position_applied' => ' منسق ', 'concerned' => 'd-3',
            'fields' => ['full_name' => 'فلان', 'email' => ''], 'rows' => ['edu' => [['school' => 'ث', 'level' => '', 'from_api' => true]]], 'languages' => ['ar'], 'interests' => []], JSON_UNESCAPED_UNICODE);
        $this->post('/api/v2/connect-applications-create', ['payload' => $payload, 'fields' => ['full_name' => 'thief']], $this->headers('connect-applications-create', $payload))->assertStatus(201);

        $got = json_decode($this->forwarded(), true);
        $this->assertSame('منسق', $got['position_applied']);
        $this->assertSame('فلان', $got['fields']['full_name']);
        $this->assertNull($got['fields']['email']);
        $this->assertTrue($got['rows']['edu'][0]['from_api']);
        $this->assertNull($got['rows']['edu'][0]['level']);
        $this->assertSame([], $got['interests']);
    }
}
