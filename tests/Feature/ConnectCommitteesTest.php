<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectCommitteesController;
use App\Support\ConnectCommittees;
use App\Support\ConnectStaffSync;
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

/** District bodies + central committees passed through from FPM Connect, read only (2026-12-11). */
class ConnectCommitteesTest extends CouncilTestCase
{
    private array $sent = [];
    private int $secretariat;   // judicial + central
    private int $follower;      // judicial only
    private int $deptAdmin;     // "my department" only
    private int $none;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        $mk = fn($member, $uid, $c) => ConnectStaffAccess::create(['member_id' => $member, 'fpm_user_id' => $uid, 'roles' => [], 'perms' => ['committees' => $c]]);
        $mk('777000411', 41, ['judicial' => true, 'central' => true, 'my' => false]);
        $mk('777000412', 42, ['judicial' => true, 'central' => false, 'my' => false]);
        $mk('777000413', 43, ['judicial' => false, 'central' => false, 'my' => true]);
        $this->secretariat = $this->makeAppUser('T Com Secretariat', '777000411');
        $this->follower = $this->makeAppUser('T Com Follower', '777000412');
        $this->deptAdmin = $this->makeAppUser('T Com Dept', '777000413');
        $this->none = $this->makeAppUser('T Com None', '777000999');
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
        return $this->signed(['token' => 'com-tok', 'expires_in' => 900]);
    }

    private function ask(string $method, array $data, ?int $userId): array
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);
        $res = app(ConnectCommitteesController::class)->$method($r, app(ConnectCommittees::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_the_access_flags_say_which_doors_are_open()
    {
        $a = ConnectStaffAccess::visibleFor('777000411')['committees'];
        $b = ConnectStaffAccess::visibleFor('777000412')['committees'];
        $c = ConnectStaffAccess::visibleFor('777000413')['committees'];
        $d = ConnectStaffAccess::visibleFor('777000999')['committees'];

        $this->assertSame([true, true, true, false], [$a['view'], $a['judicial'], $a['central'], $a['my']]);
        $this->assertSame([true, true, false, false], [$b['view'], $b['judicial'], $b['central'], $b['my']]);
        $this->assertSame([true, false, false, true], [$c['view'], $c['judicial'], $c['central'], $c['my']]);
        $this->assertFalse($d['view']);
    }

    public function test_the_list_uses_a_committees_pass_and_hands_on_only_known_keys()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['kind' => 'judicial', 'data' => [
            ['id' => 12, 'name' => 'هيئة قضاء عكار', 'order' => 1, 'seat_count' => 23, 'pending_count' => 2, 'status' => 'published', 'circular_published' => true, 'circular_date' => '2026-11-20', 'secret' => 'x'],
        ]]))]);
        [$code, $json] = $this->ask('index', ['kind' => 'judicial', 'member_id' => '1'], $this->follower);

        $this->assertSame(200, $code);
        $this->assertSame(12, $json['data'][0]['id']);
        $this->assertSame(2, $json['data'][0]['pending_count']);
        $this->assertSame('published', $json['data'][0]['status']);
        $this->assertArrayNotHasKey('secret', $json['data'][0]);
        $this->assertSame(['member_id' => '777000412', 'ability' => 'committees:read'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $uri = (string) $this->sent[1]['request']->getUri();
        $this->assertStringContainsString('/api/v1/mobile/committees?kind=judicial', $uri);
        $this->assertStringNotContainsString('member_id', $uri);
    }

    public function test_each_door_needs_its_own_flag_and_nothing_is_sent_without_it()
    {
        $this->useGateway([]);
        [$a] = $this->ask('index', ['kind' => 'central'], $this->follower);   // follower: no central
        [$b] = $this->ask('mine', [], $this->follower);                        // follower: no "my department"
        [$c] = $this->ask('index', ['kind' => 'judicial'], $this->deptAdmin);  // dept admin: no list of all bodies
        [$d] = $this->ask('detail', ['id' => 5], $this->none);
        [$e] = $this->ask('history', ['id' => 5], $this->none);
        [$f] = $this->ask('index', ['kind' => 'judicial'], null);

        $this->assertSame([403, 403, 403, 403, 403, 403], [$a, $b, $c, $d, $e, $f]);
        $this->assertCount(0, $this->sent);
    }

    public function test_a_seat_keeps_only_the_keys_its_profile_carries()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['id' => 12, 'kind' => 'judicial', 'name' => 'هيئة', 'fields' => ['post', 'name', 'member_id', 'units', 'rating', 'rating_notes'],
            'seats' => [['seat_id' => 845, 'order' => 1, 'post' => 'منسق', 'name' => 'فلان', 'member_id' => '201900001', 'units' => [['text' => 'عضو, وحدة', 'current' => true]],
                'rating' => 'جيد', 'rating_notes' => null, 'email' => 'x@y.z', 'gender' => 'm']], 'seat_count' => 1]))]);
        [$code, $json] = $this->ask('detail', ['id' => 12], $this->follower);

        $seat = $json['seats'][0];
        $this->assertSame(200, $code);
        $this->assertSame(['post', 'name', 'member_id', 'units', 'rating', 'rating_notes'], $json['fields']);
        $this->assertSame('منسق', $seat['post']);
        $this->assertSame('201900001', $seat['member_id']);
        $this->assertNull($seat['rating_notes']);
        $this->assertTrue($seat['units'][0]['current']);
        // never handed on, even when FPM Connect sends them; and a key the profile left out is absent, not null
        $this->assertArrayNotHasKey('email', $seat);
        $this->assertArrayNotHasKey('gender', $seat);
        $this->assertArrayNotHasKey('phone', $seat);
        $this->assertArrayNotHasKey('birth_date_age', $seat);
    }

    public function test_a_full_profile_hands_on_the_extra_fields()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['id' => 12, 'kind' => 'judicial', 'name' => 'هيئة', 'fields' => ['post', 'name', 'phone'],
            'seats' => [['seat_id' => 1, 'post' => 'عضو', 'name' => 'س', 'phone' => '70123456', 'current_work' => 'مهندس']], 'seat_count' => 1]))]);
        [, $json] = $this->ask('detail', ['id' => 12], $this->secretariat);

        $this->assertSame('70123456', $json['seats'][0]['phone']);
        $this->assertSame('مهندس', $json['seats'][0]['current_work']);
    }

    public function test_a_body_out_of_scope_or_missing_is_not_found_and_my_department_has_no_history()
    {
        // the dept admin's pass is kept for the second call, so only two passes are minted
        $this->useGateway([$this->pass(), new Response(404, [], '{"error":"not_found"}'), $this->pass(), new Response(404, [], '{"error":"not_found"}'),
            new Response(404, [], '{"error":"not_found"}')]);
        [$a] = $this->ask('detail', ['id' => 99], $this->follower);
        [$b] = $this->ask('history', ['id' => 99], $this->deptAdmin);
        [$c] = $this->ask('mine', [], $this->deptAdmin);

        $this->assertSame([404, 404, 404], [$a, $b, $c]);
    }

    public function test_history_is_handed_on_with_every_status()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['data' => [
            ['version' => 4, 'created_at' => '2026-11-20 14:05', 'changed_by' => 'س', 'follower_status' => 'approved', 'secretariat_status' => 'rejected',
                'approved_at' => null, 'rejection_reason' => 'سبب', 'extra' => 1,
                'changes' => [['post' => 'منسق', 'name' => 'فلان', 'member_id' => '1', 'change' => 'added', 'x' => 'y']]],
        ], 'page' => 1, 'has_more' => true]))]);
        [$code, $json] = $this->ask('history', ['id' => 12, 'page' => 1], $this->secretariat);

        $v = $json['data'][0];
        $this->assertSame(200, $code);
        $this->assertSame('rejected', $v['secretariat_status']);
        $this->assertSame('سبب', $v['rejection_reason']);
        $this->assertSame('added', $v['changes'][0]['change']);
        $this->assertArrayNotHasKey('extra', $v);
        $this->assertArrayNotHasKey('x', $v['changes'][0]);
        $this->assertTrue($json['has_more']);
        $this->assertStringContainsString('/api/v1/mobile/committees/12/history?page=1', (string) $this->sent[1]['request']->getUri());
    }

    public function test_bad_input_is_refused_before_anything_is_sent()
    {
        $this->useGateway([]);
        [$a] = $this->ask('index', ['kind' => 'local'], $this->secretariat);
        [$b] = $this->ask('index', [], $this->secretariat);
        [$c] = $this->ask('detail', ['id' => 'x'], $this->secretariat);
        [$d] = $this->ask('history', ['id' => 1, 'page' => 0], $this->secretariat);

        $this->assertSame([422, 422, 422, 422], [$a, $b, $c, $d]);
        $this->assertCount(0, $this->sent);
    }

    public function test_the_sync_keeps_a_committees_only_account_and_closes_the_other_areas()
    {
        DB::table('connect_staff_access')->delete();
        $u = fn($id, $member, $eligible, $abilities, $com) => ['user_id' => $id, 'member_id' => $member, 'eligible' => $eligible, 'status' => 1,
            'abilities' => $abilities, 'perms' => ['minutes' => ['show' => true], 'referrals' => ['show' => true], 'committees' => $com]];
        $users = [
            $u(1, '777000501', false, ['committees:read'], ['judicial' => true]),   // committees only
            $u(2, '777000502', false, ['committees:read'], []),                      // can sign in, nothing to show
            $u(3, '777000503', false, [], ['judicial' => true]),                     // blocked by FPM Connect
        ];
        $this->useGateway([$this->signed(['users' => $users, 'ambiguous' => [], 'total' => 3, 'ambiguous_total' => 0, 'generated_at' => 'now',
            'checksum' => ConnectStaffSync::checksum($users, [])])]);

        $out = app(ConnectStaffSync::class)->run('test');

        $this->assertTrue($out['ok']);
        $this->assertSame(['777000501'], ConnectStaffAccess::orderBy('member_id')->pluck('member_id')->all());
        $v = ConnectStaffAccess::visibleFor('777000501');
        $this->assertTrue($v['committees']['judicial']);
        $this->assertFalse($v['minutes']['view']);
        $this->assertFalse($v['referrals']['view']);
    }
}
