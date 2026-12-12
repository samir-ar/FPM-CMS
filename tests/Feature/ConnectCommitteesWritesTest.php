<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectCommitteesController;
use App\Support\ConnectCommittees;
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

/** District bodies + central committees: the approval chain, edits, drafts, create, publish, rating (2026-12-12). */
class ConnectCommitteesWritesTest extends CouncilTestCase
{
    private array $sent = [];
    private int $staff;
    private int $viewer;
    const KEY = '7a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        ConnectStaffAccess::create(['member_id' => '777000811', 'fpm_user_id' => 81, 'roles' => [], 'perms' => ['committees' => ['judicial' => true, 'central' => true,
            'approve_follower' => true, 'edit' => true, 'create' => true, 'publish' => true, 'send_to_rating' => true, 'rate' => true, 'review_drafts' => true, 'edit_my' => true, 'my' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000812', 'fpm_user_id' => 82, 'roles' => [], 'perms' => ['committees' => ['judicial' => true]]]);
        $this->staff = $this->makeAppUser('T Cw Staff', '777000811');
        $this->viewer = $this->makeAppUser('T Cw Viewer', '777000812');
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

    private function signed(array $json, int $code = 200): Response
    {
        $body = json_encode($json);
        $ts = (string) time();

        return new Response($code, ['X-Gateway-Response-Timestamp' => $ts, 'X-Gateway-Response-Signature' => FpmConnectGateway::responseSignature('unit-test-key', $ts, $body)], $body);
    }

    private function pass(): Response
    {
        return $this->signed(['token' => 'cw-tok', 'expires_in' => 900]);
    }

    private function ask(string $method, array $data, ?int $userId): array
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);
        $res = app(ConnectCommitteesController::class)->$method($r, app(ConnectCommittees::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_flags_and_a_viewer_cannot_write()
    {
        $a = ConnectStaffAccess::visibleFor('777000811')['committees'];
        $b = ConnectStaffAccess::visibleFor('777000812')['committees'];
        $this->assertSame([true, true, true, true], [$a['decide'], $a['form'], $a['rate'], $a['write']]);
        $this->assertSame([false, false, false], [$b['decide'], $b['form'], $b['write']]);

        $this->useGateway([]);
        [$c] = $this->ask('decision', ['id' => 1, 'idempotency_key' => self::KEY, 'stage' => 'follower', 'decision' => 'approve', 'pending_version_id' => 3], $this->viewer);
        [$d] = $this->ask('create', ['idempotency_key' => self::KEY, 'name' => 'x', 'posts' => [['post_id' => 1]]], $this->viewer);
        $this->assertSame([403, 403], [$c, $d]);
        $this->assertCount(0, $this->sent);
    }

    public function test_detail_keeps_post_id_actions_and_the_pending_edit_and_drops_unknown_keys()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 5, 'kind' => 'judicial', 'name' => 'قضاء', 'fields' => [], 'published' => true, 'published_at' => '2026-12-01',
            'actions' => ['follower_approve', 'hack'], 'seats' => [['seat_id' => 9, 'post_id' => 31, 'post' => 'رئيس', 'name' => 'س', 'secret' => 'x']],
            'pending_edit' => ['pending_version_id' => 12, 'stage' => 'follower', 'rows' => [['seat_id' => 9, 'post_id' => 31, 'name' => 'ص', 'change' => 'replacement',
                'replaces_name' => 'س', 'pending_row_id' => 77, 'rating_sendable' => true, 'evil' => 1]]]])]);
        [, $d] = $this->ask('detail', ['id' => 5], $this->staff);

        $this->assertSame(31, $d['seats'][0]['post_id']);
        $this->assertSame(['follower_approve'], $d['actions']);
        $this->assertTrue($d['published']);
        $this->assertSame(12, $d['pending_edit']['pending_version_id']);
        $row = $d['pending_edit']['rows'][0];
        $this->assertSame([77, true, 'replacement'], [$row['pending_row_id'], $row['rating_sendable'], $row['change']]);
        $this->assertArrayNotHasKey('evil', $row);
        $this->assertArrayNotHasKey('secret', $d['seats'][0]);
    }

    public function test_decision_needs_a_reason_on_reject_and_sends_the_version()
    {
        $this->useGateway([$this->pass(), $this->signed(['stage' => 'follower', 'decision' => 'reject', 'status' => 'rejected', 'message' => 'تم'], 201)]);
        [$bad] = $this->ask('decision', ['id' => 5, 'idempotency_key' => self::KEY, 'stage' => 'follower', 'decision' => 'reject', 'pending_version_id' => 12], $this->staff);
        [$code, $j] = $this->ask('decision', ['id' => 5, 'idempotency_key' => self::KEY, 'stage' => 'follower', 'decision' => 'reject', 'pending_version_id' => 12, 'reason' => ' لا '], $this->staff);

        $this->assertSame(422, $bad);
        $this->assertSame(201, $code);
        $this->assertSame(['member_id' => '777000811', 'ability' => 'committees:write'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $w = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/committees/5/decision', (string) $w->getUri());
        $this->assertSame(['stage' => 'follower', 'decision' => 'reject', 'pending_version_id' => 12, 'reason' => 'لا'], json_decode((string) $w->getBody(), true));
    }

    public function test_a_stale_version_comes_back_with_the_new_version_id()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'stale_pending_version', 'pending_version_id' => 15, 'message' => 'reload'], 409)]);
        [$code, $j] = $this->ask('decision', ['id' => 5, 'idempotency_key' => self::KEY, 'stage' => 'follower', 'decision' => 'approve', 'pending_version_id' => 12], $this->staff);

        $this->assertSame(409, $code);
        $this->assertSame('stale_pending_version', $j['error']);
        $this->assertSame(15, $j['pending_version_id']);
    }

    public function test_edit_sends_the_full_list_with_put_and_edit_my_uses_my()
    {
        $this->useGateway([$this->pass(), $this->signed(['action' => 'edit', 'stage' => 'follower', 'pending_version_id' => 20, 'warnings' => []], 201),
            $this->pass(), $this->signed(['action' => 'edit_my', 'stage' => 'draft', 'draft_id' => 4], 201)]);
        $members = [['seat_id' => 9, 'post_id' => 31, 'name' => 'س', 'junk' => 'x'], ['post_id' => 32, 'member_id' => '123', 'name' => 'ص']];
        [$c1] = $this->ask('edit', ['id' => 5, 'idempotency_key' => self::KEY, 'base_pending_version_id' => null, 'members' => $members], $this->staff);
        [$c2, $j2] = $this->ask('editMy', ['idempotency_key' => self::KEY, 'base_pending_version_id' => 3, 'members' => $members], $this->staff);

        $this->assertSame([201, 201], [$c1, $c2]);
        $w = $this->sent[1]['request'];
        $this->assertSame('PUT', $w->getMethod());
        $this->assertStringEndsWith('/api/v1/mobile/committees/5', (string) $w->getUri());
        $body = json_decode((string) $w->getBody(), true);
        $this->assertNull($body['base_pending_version_id']);
        $this->assertArrayNotHasKey('junk', $body['members'][0]);
        $this->assertStringEndsWith('/api/v1/mobile/committees/my', (string) $this->sent[3]['request']->getUri());
        $this->assertSame(4, $j2['draft_id']);
    }

    public function test_edit_requires_the_base_version_key_and_a_member_list()
    {
        $this->useGateway([]);
        [$a] = $this->ask('edit', ['id' => 5, 'idempotency_key' => self::KEY, 'members' => [['post_id' => 1, 'name' => 'x']]], $this->staff);
        [$b] = $this->ask('edit', ['id' => 5, 'idempotency_key' => self::KEY, 'base_pending_version_id' => null, 'members' => []], $this->staff);
        $this->assertSame([422, 422], [$a, $b]);
        $this->assertCount(0, $this->sent);
    }

    public function test_create_takes_a_name_and_posts_by_id_or_name_only()
    {
        $this->useGateway([$this->pass(), $this->signed(['action' => 'create', 'name' => 'لجنة'], 201)]);
        [$bad] = $this->ask('create', ['idempotency_key' => self::KEY, 'name' => 'x', 'posts' => [['post_id' => 1, 'name' => 'both']]], $this->staff);
        [$ok] = $this->ask('create', ['idempotency_key' => self::KEY, 'name' => ' لجنة ', 'posts' => [['post_id' => 31], ['name' => ' جديد ']]], $this->staff);

        $this->assertSame([422, 201], [$bad, $ok]);
        $this->assertSame(['kind' => 'central', 'name' => 'لجنة', 'posts' => [['post_id' => 31], ['name' => 'جديد']]], json_decode((string) $this->sent[1]['request']->getBody(), true));
    }

    public function test_publish_with_circular_options_and_the_date_check()
    {
        $this->useGateway([$this->pass(), $this->signed(['action' => 'publish', 'published' => true, 'first_publish' => true], 201)]);
        [$bad] = $this->ask('publish', ['id' => 5, 'idempotency_key' => self::KEY, 'date_published' => 'soon'], $this->staff);
        [$ok] = $this->ask('publish', ['id' => 5, 'idempotency_key' => self::KEY, 'date_published' => '2026-12-12', 'circular' => ['wish' => 'body', 'hack' => 1]], $this->staff);

        $this->assertSame([422, 201], [$bad, $ok]);
        $this->assertSame(['date_published' => '2026-12-12', 'circular' => ['wish' => 'body']], json_decode((string) $this->sent[1]['request']->getBody(), true));
    }

    public function test_rating_send_and_rate()
    {
        $this->useGateway([$this->pass(), $this->signed(['sent' => 1, 'skipped' => 0, 'results' => [['pending_row_id' => 77, 'status' => 'sent']]], 201),
            $this->pass(), $this->signed(['error' => 'already_rated', 'message' => 'x'], 409)]);
        [$c1, $j1] = $this->ask('ratingSend', ['idempotency_key' => self::KEY, 'items' => [['pending_row_id' => 77]]], $this->staff);
        [$c2, $j2] = $this->ask('rate', ['request_id' => 3, 'idempotency_key' => self::KEY, 'rating' => 'good', 'notes' => ' ok '], $this->staff);
        [$c3] = $this->ask('rate', ['request_id' => 3, 'idempotency_key' => self::KEY, 'rating' => 'awesome'], $this->staff);

        $this->assertSame([201, 'sent'], [$c1, $j1['results'][0]['status']]);
        $this->assertSame([409, 'already_rated', 422], [$c2, $j2['error'], $c3]);
        $this->assertStringEndsWith('/committees/rating/send', (string) $this->sent[1]['request']->getUri());
        $this->assertStringEndsWith('/committees/my/rating-requests/3/rate', (string) $this->sent[3]['request']->getUri());
        $this->assertSame(['rating' => 'good', 'notes' => 'ok'], json_decode((string) $this->sent[3]['request']->getBody(), true));
    }

    public function test_the_new_reads_are_shaped_for_the_app()
    {
        $this->useGateway([$this->pass(),
            $this->signed(['data' => [['id' => 5, 'name' => 'ه', 'kind' => 'judicial', 'pending_version_id' => 12, 'version_number' => 2, 'submitted_at' => 't', 'changed_rows' => 3, 'x' => 1]]]),
            $this->signed(['data' => [['draft_id' => 4, 'status' => 'open', 'rows' => [['seat_id' => 9, 'post_id' => 31, 'name' => 'س', 'change' => 'edited']]]]]),
            $this->signed(['committee' => ['id' => 2, 'name' => 'ل'], 'rating_options' => [['key' => 'good', 'label' => 'جيد']],
                'data' => [['request_id' => 3, 'status' => 'open', 'member' => ['name' => 'س', 'secret' => 'z'], 'actions' => ['rate', 'hack']]], 'related_members' => []]),
            $this->signed(['data' => [['post_id' => null, 'name' => 'منصب']]])]);
        [, $p] = $this->ask('pending', ['stage' => 'follower'], $this->staff);
        [, $d] = $this->ask('drafts', [], $this->staff);
        [, $r] = $this->ask('ratingRequests', [], $this->staff);
        [, $cp] = $this->ask('createPosts', [], $this->staff);

        $this->assertSame([12, 3], [$p['data'][0]['pending_version_id'], $p['data'][0]['changed_rows']]);
        $this->assertSame('edited', $d['data'][0]['rows'][0]['change']);
        $this->assertSame(['rate'], $r['data'][0]['actions']);
        $this->assertArrayNotHasKey('secret', $r['data'][0]['member']);
        $this->assertNull($cp['data'][0]['post_id']);
        $this->assertStringContainsString('stage=follower', (string) $this->sent[1]['request']->getUri());
    }
}
