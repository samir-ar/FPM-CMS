<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectLocalBodiesController;
use App\Support\ConnectLocalBodies;
use App\Support\FpmConnectGateway;
use App\V2\AppUser;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** Local bodies passed through from FPM Connect: reads, decisions, publish (2026-12-11). */
class ConnectLocalBodiesTest extends CouncilTestCase
{
    private array $sent = [];
    private int $admin;
    private int $reader;
    private int $none;
    const KEY = '7a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        ConnectStaffAccess::create(['member_id' => '777000711', 'fpm_user_id' => 71, 'roles' => [], 'perms' => ['local_bodies' => ['all' => true, 'approve_secretariat' => true, 'publish' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000712', 'fpm_user_id' => 72, 'roles' => [], 'perms' => ['local_bodies' => ['my' => true]]]);
        $this->admin = $this->makeAppUser('T Cr Admin', '777000711');
        $this->reader = $this->makeAppUser('T Cr Reader', '777000712');
        $this->none = $this->makeAppUser('T Cr None', '777000999');
    }

    protected function tearDown(): void
    {
        DB::table('connect_staff_access')->delete();
        parent::tearDown();
    }

    private function useGateway(array $responses): void
    {
        $this->sent = [];
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));
        app()->instance(FpmConnectGateway::class, new FpmConnectGateway(new Client(['handler' => $stack, 'http_errors' => false]), 'https://connect.test', 'unit-test-key'));
    }

    private function signed(array $json): Response
    {
        $body = json_encode($json);
        $ts = (string) time();

        return new Response(200, ['X-Gateway-Response-Timestamp' => $ts, 'X-Gateway-Response-Signature' => FpmConnectGateway::responseSignature('unit-test-key', $ts, $body)], $body);
    }

    private function pass(): Response
    {
        return $this->signed(['token' => 'cr-tok', 'expires_in' => 900]);
    }

    private function ask(string $method, array $data, ?int $userId): array
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);
        $res = app(ConnectLocalBodiesController::class)->$method($r, app(ConnectLocalBodies::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_the_access_flags()
    {
        $a = ConnectStaffAccess::visibleFor('777000711')['local_bodies'];
        $b = ConnectStaffAccess::visibleFor('777000712')['local_bodies'];
        $c = ConnectStaffAccess::visibleFor('777000999')['local_bodies'];

        $this->assertSame([true, true, true], [$a['view'], $a['all'], $a['write']]);
        $this->assertSame([true, false, false], [$b['view'], $b['all'], $b['write']]);
        $this->assertSame([false, false, false], [$c['view'], $c['all'], $c['write']]);
    }

    public function test_reads_use_their_own_pass_and_keep_only_known_keys()
    {
        $this->useGateway([$this->pass(),
            new Response(200, [], json_encode(['committees' => [['id' => 5, 'name' => 'قضاء', 'body_count' => 3, 'pending_follower' => false, 'pending_secretariat' => true, 'x' => 1]]])),
            new Response(200, [], json_encode(['committee' => ['id' => 5, 'name' => 'قضاء'], 'status_counts' => ['published' => 2],
                'data' => [['id' => 7, 'name' => 'هيئة', 'status' => 'published', 'member_count' => 4, 'has_pending_edit' => true, 'updated_at' => '2026-11-02 10:30',
                    'actions' => ['publish', 'hack'], 'email' => 'a@b.c']]])),
            new Response(200, [], json_encode(['id' => 7, 'name' => 'هيئة', 'status' => 'published', 'committee' => ['id' => 5, 'name' => 'قضاء'],
                'actions' => ['edit_publish_date'], 'members' => [['member_row_id' => 1, 'post' => 'رئيس', 'name' => 'س', 'email' => 'x@y.z', 'units' => ['وحدة']]],
                'pending_edit' => ['version' => 4, 'created_at' => 't', 'changed_by' => 'ع', 'rows' => [['member_row_id' => 2, 'name' => 'ص', 'change' => 'added']]]])),
            new Response(404, [], '{"error":"not_found"}')]);
        [, $tiles] = $this->ask('index', [], $this->admin);
        [, $list] = $this->ask('bodies', ['committee_id' => 5, 'status' => 'published', 'bogus' => 'x'], $this->admin);
        [, $one] = $this->ask('body', ['committee_id' => 5, 'id' => 7], $this->admin);
        [$code] = $this->ask('body', ['committee_id' => 5, 'id' => 99], $this->admin);

        $this->assertTrue($tiles['committees'][0]['pending_secretariat']);
        $this->assertSame(['publish'], $list['data'][0]['actions']);
        $this->assertArrayNotHasKey('email', $list['data'][0]);
        $this->assertSame(['edit_publish_date'], $one['actions']);
        $this->assertArrayNotHasKey('email', $one['members'][0]);
        $this->assertSame('وحدة', $one['members'][0]['units'][0]['text']);
        $this->assertSame('added', $one['pending_edit']['rows'][0]['change']);
        $this->assertSame(404, $code);
        $this->assertSame(['member_id' => '777000711', 'ability' => 'local_bodies:read'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $this->assertStringContainsString('/local-bodies/committees/5/bodies', (string) $this->sent[2]['request']->getUri());
        $this->assertStringNotContainsString('bogus', (string) $this->sent[2]['request']->getUri());
    }

    public function test_without_a_door_nothing_is_sent_and_a_view_only_member_cannot_write()
    {
        $this->useGateway([]);
        [$a] = $this->ask('index', [], $this->none);
        [$b] = $this->ask('decision', ['id' => 1, 'idempotency_key' => self::KEY, 'stage' => 'follower', 'decision' => 'approve'], $this->reader);
        [$c] = $this->ask('publish', ['id' => 1, 'idempotency_key' => self::KEY, 'date_published' => '2026-12-11'], $this->reader);

        $this->assertSame([403, 403, 403], [$a, $b, $c]);
        $this->assertCount(0, $this->sent);
    }

    public function test_decision_sends_a_write_pass_the_key_and_validates_the_reason()
    {
        $this->useGateway([$this->pass(), new Response(201, [], json_encode(['stage' => 'secretariat', 'decision' => 'reject', 'replayed' => false, 'status' => 'rejected', 'message' => 'تم']))]);
        [$code, $json] = $this->ask('decision', ['id' => 7, 'idempotency_key' => strtoupper(self::KEY), 'stage' => 'secretariat', 'decision' => 'reject', 'reason' => ' سبب '], $this->admin);

        $this->assertSame(201, $code);
        $this->assertSame('rejected', $json['status']);
        $this->assertSame(['member_id' => '777000711', 'ability' => 'local_bodies:write'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $w = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/local-bodies/7/decision', (string) $w->getUri());
        $this->assertSame(self::KEY, $w->getHeaderLine('Idempotency-Key'));
        $this->assertSame(['stage' => 'secretariat', 'decision' => 'reject', 'reason' => 'سبب'], json_decode((string) $w->getBody(), true));

        $this->useGateway([]);
        [$noReason] = $this->ask('decision', ['id' => 7, 'idempotency_key' => self::KEY, 'stage' => 'follower', 'decision' => 'reject'], $this->admin);
        [$reasonOnApprove] = $this->ask('decision', ['id' => 7, 'idempotency_key' => self::KEY, 'stage' => 'follower', 'decision' => 'approve', 'reason' => 'x'], $this->admin);
        [$badStage] = $this->ask('decision', ['id' => 7, 'idempotency_key' => self::KEY, 'stage' => 'god', 'decision' => 'approve'], $this->admin);
        $this->assertSame([422, 422, 422], [$noReason, $reasonOnApprove, $badStage]);
        $this->assertCount(0, $this->sent);
    }

    public function test_stage_mismatch_and_publish()
    {
        $this->useGateway([$this->pass(), new Response(409, [], '{"error":"stage_mismatch","current_status":"pending_follower"}')]);
        [$code, $json] = $this->ask('decision', ['id' => 7, 'idempotency_key' => self::KEY, 'stage' => 'secretariat', 'decision' => 'approve'], $this->admin);
        $this->assertSame(409, $code);
        $this->assertSame('stage_mismatch', $json['error']);

        $this->useGateway([$this->pass(), new Response(201, [], json_encode(['published' => true, 'date_published' => '2026-12-11', 'replayed' => false, 'message' => 'م']))]);
        [$code, $json] = $this->ask('publish', ['id' => 7, 'idempotency_key' => self::KEY, 'date_published' => '2026-12-11'], $this->admin);
        $this->assertSame(201, $code);
        $this->assertTrue($json['published']);
        $this->assertSame(['date_published' => '2026-12-11'], json_decode((string) $this->sent[1]['request']->getBody(), true));
        $this->assertStringEndsWith('/local-bodies/7/publish', (string) $this->sent[1]['request']->getUri());
    }
}
