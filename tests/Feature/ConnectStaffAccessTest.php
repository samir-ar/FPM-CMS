<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectController;
use App\Support\ConnectStaffSync;
use App\Support\FpmConnectGateway;
use App\V2\AppUser;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** FPM Connect staff access (2026-12-07): the signed server call, the guarded refresh, and what the app may show. */
class ConnectStaffAccessTest extends CouncilTestCase
{
    private array $sent = [];

    // the local tables can be MyISAM (not rolled back by DatabaseTransactions): start and end clean
    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        DB::table('connect_staff_sync_runs')->delete();
    }

    protected function tearDown(): void
    {
        DB::table('connect_staff_access')->delete();
        DB::table('connect_staff_sync_runs')->delete();
        parent::tearDown();
    }

    private function gateway(array $responses): FpmConnectGateway
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));

        return new FpmConnectGateway(new Client(['handler' => $stack, 'http_errors' => false]), 'https://connect.test', 'unit-test-key');
    }

    private function row(string $member, int $user, array $over = []): array
    {
        return $over + [
            'user_id' => $user, 'member_id' => $member, 'status' => 1, 'roles' => ['DepartmentAdmin'],
            'department_id' => 5, 'local_department_id' => null, 'eligible' => true, 'reason' => null,
            'perms' => ['minutes' => ['show' => true, 'view' => true, 'create' => true, 'edit' => false, 'delete' => false, 'print' => true],
                        'referrals' => ['show' => false, 'view' => false, 'create' => false, 'transfer' => false, 'print' => false, 'my' => false]],
        ];
    }

    /** A snapshot answer signed the way FPM Connect signs it (key 'unit-test-key'), unless told otherwise. */
    private function snapshot(array $users, array $ambiguous = [], ?string $checksum = null, ?int $total = null, array $headers = [], ?int $ambTotal = null): Response
    {
        $body = json_encode([
            'generated_at' => '2026-12-07T10:00:00Z', 'users' => $users, 'ambiguous' => $ambiguous,
            'total' => $total ?? count($users), 'ambiguous_total' => $ambTotal ?? count($ambiguous),
            'checksum' => $checksum ?? ConnectStaffSync::checksum($users, $ambiguous),
        ]);
        $ts = (string) time();
        $default = ['X-Gateway-Response-Timestamp' => $ts, 'X-Gateway-Response-Signature' => FpmConnectGateway::responseSignature('unit-test-key', $ts, $body)];

        return new Response(200, array_filter($headers + $default, fn($v) => $v !== null), $body);
    }

    private function sync(array $responses, bool $bigDrop = false): array
    {
        return (new ConnectStaffSync($this->gateway($responses)))->run('command', $bigDrop);
    }

    private function seedRows(int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            ConnectStaffAccess::create(['member_id' => (string) (990000 + $i), 'fpm_user_id' => $i, 'roles' => [], 'perms' => []]);
        }
    }

    public function test_the_call_is_signed_the_way_fpm_connect_expects_and_the_key_is_not_in_it()
    {
        $this->sync([$this->snapshot([$this->row('2200200123', 1)])]);
        $req = $this->sent[0]['request'];

        $this->assertSame('GET', $req->getMethod());
        $this->assertStringStartsWith('https://connect.test/api/v1/gateway/staff-snapshot', (string) $req->getUri());
        $ts = $req->getHeaderLine('X-Gateway-Timestamp');
        $nonce = $req->getHeaderLine('X-Gateway-Nonce');
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{16,64}$/', $nonce);
        // METHOD, PATH, QUERY (empty line), TIMESTAMP, NONCE, sha256 of the (empty) body: joined by "\n", no trailing newline
        $expected = hash_hmac('sha256', "GET\n/api/v1/gateway/staff-snapshot\n\n$ts\n$nonce\n" . hash('sha256', ''), 'unit-test-key');
        $this->assertSame($expected, $req->getHeaderLine('X-Gateway-Signature'));
        $this->assertStringNotContainsString('unit-test-key', json_encode($req->getHeaders()));
    }

    public function test_an_unsigned_forged_or_stale_answer_is_refused_and_nothing_changes()
    {
        $this->seedRows(2);
        $good = [$this->row('7001', 1), $this->row('7002', 2)];

        $r = $this->sync([$this->snapshot($good, [], null, null, ['X-Gateway-Response-Signature' => null, 'X-Gateway-Response-Timestamp' => null])]);
        $this->assertFalse($r['ok']);                                                                       // not signed
        $r = $this->sync([$this->snapshot($good, [], null, null, ['X-Gateway-Response-Signature' => str_repeat('a', 64)])]);
        $this->assertFalse($r['ok']);                                                                       // wrong signature
        $old = (string) (time() - 600);
        $body = '{}';
        $r = $this->sync([new Response(200, ['X-Gateway-Response-Timestamp' => $old, 'X-Gateway-Response-Signature' => FpmConnectGateway::responseSignature('unit-test-key', $old, $body)], $body)]);
        $this->assertFalse($r['ok']);                                                                       // old timestamp

        $this->assertSame(2, ConnectStaffAccess::count());
        $this->assertNull(ConnectStaffAccess::forMember('7001'));
    }

    public function test_the_checksum_rule_matches_the_documented_one()
    {
        $users = [['user_id' => 12, 'member_id' => '555', 'eligible' => true], ['user_id' => 3, 'member_id' => '777', 'eligible' => false]];
        $amb = [['member_id' => '900', 'candidate_user_ids' => [40, 8]], ['member_id' => '1000', 'candidate_user_ids' => [1, 2]]];
        $lines = ['U|3|777|0', 'U|12|555|1', 'A|1000|1,2', 'A|900|8,40'];   // users by user_id; ambiguous by member_id as STRINGS
        $this->assertSame(hash('sha256', implode("\n", $lines)), ConnectStaffSync::checksum($users, $amb));
    }

    public function test_blocked_accounts_get_no_access()
    {
        $blocked = $this->row('4001', 1, ['eligible' => false, 'reason' => 'privileged_blocked', 'roles' => [], 'perms' => null]);
        $r = $this->sync([$this->snapshot([$blocked, $this->row('4002', 2)])]);

        $this->assertTrue($r['ok']);
        $this->assertNull(ConnectStaffAccess::forMember('4001'));
        $this->assertNotNull(ConnectStaffAccess::forMember('4002'));
    }

    public function test_every_call_uses_a_new_nonce()
    {
        $g = $this->gateway([]);
        $this->assertNotSame($g->sign('GET', '/x')['X-Gateway-Nonce'], $g->sign('GET', '/x')['X-Gateway-Nonce']);
    }

    public function test_a_good_snapshot_fills_the_table_with_clean_member_ids_and_drops_those_gone()
    {
        ConnectStaffAccess::create(['member_id' => '111', 'fpm_user_id' => 9, 'roles' => [], 'perms' => []]);
        $r = $this->sync([$this->snapshot([$this->row('0802200123', 1), $this->row('333', 2)])], true);

        $this->assertTrue($r['ok']);
        $this->assertSame(2, $r['rows']);
        $this->assertNotNull(ConnectStaffAccess::where('member_id', '802200123')->first());   // leading zero removed
        $this->assertNull(ConnectStaffAccess::where('member_id', '111')->first());            // gone in FPM Connect = gone here
        $this->assertSame(1, DB::table('connect_staff_sync_runs')->where('ok', 1)->count());
    }

    public function test_an_ambiguous_member_id_never_gets_access()
    {
        $users = [$this->row('555', 1), $this->row('777', 2)];
        $r = $this->sync([$this->snapshot($users, [['member_id' => '777', 'candidate_user_ids' => [2, 3]]])]);

        $this->assertTrue($r['ok']);
        $this->assertNotNull(ConnectStaffAccess::forMember('555'));
        $this->assertNull(ConnectStaffAccess::forMember('777'));
    }

    public function test_inactive_duplicate_and_bad_rows_are_skipped()
    {
        $users = [$this->row('101', 1, ['status' => 0]), $this->row('102', 2), $this->row('102', 3), $this->row('abc', 4), $this->row('', 5)];
        $r = $this->sync([$this->snapshot($users)]);

        $this->assertNull(ConnectStaffAccess::forMember('101'));
        $this->assertNull(ConnectStaffAccess::forMember('abc'));
        $this->assertSame(1, ConnectStaffAccess::where('member_id', '102')->count());
    }

    public function test_a_wrong_checksum_or_total_keeps_the_last_good_copy()
    {
        $this->seedRows(3);
        $users = [$this->row('2001', 1)];

        $r = $this->sync([$this->snapshot($users, [], 'bad')]);
        $this->assertFalse($r['ok']);
        $r2 = $this->sync([$this->snapshot($users, [], null, 9)]);
        $this->assertFalse($r2['ok']);

        $this->assertSame(3, ConnectStaffAccess::count());
        $this->assertSame(2, DB::table('connect_staff_sync_runs')->where('ok', 0)->count());
    }

    public function test_an_error_answer_or_an_empty_or_much_shorter_list_keeps_the_last_good_copy()
    {
        $this->seedRows(6);

        $this->assertFalse($this->sync([new Response(500, [], 'boom')])['ok']);
        $this->assertFalse($this->sync([$this->snapshot([])])['ok']);                                  // empty
        $this->assertFalse($this->sync([$this->snapshot([$this->row('9001', 1), $this->row('9002', 2)])])['ok']);   // 2 < half of 6
        $this->assertFalse($this->sync([new Response(200, [], 'not json')])['ok']);
        $this->assertSame(6, ConnectStaffAccess::count());

        // an admin may accept the big drop on purpose
        $this->assertTrue($this->sync([$this->snapshot([$this->row('9001', 1), $this->row('9002', 2)])], true)['ok']);
        $this->assertSame(2, ConnectStaffAccess::count());
    }

    public function test_it_refuses_a_plain_http_address_and_a_missing_key()
    {
        app()->detectEnvironment(fn() => 'production');
        $g = new FpmConnectGateway(new Client(['handler' => HandlerStack::create(new MockHandler([]))]), 'http://connect.test', 'k');
        $this->expectException(\RuntimeException::class);
        try {
            $g->staffSnapshot();
        } finally {
            app()->detectEnvironment(fn() => 'testing');
        }
    }

    public function test_the_app_sees_only_what_the_row_allows_and_nothing_without_a_row()
    {
        ConnectStaffAccess::create(['member_id' => '2200200123', 'fpm_user_id' => 1, 'roles' => ['DepartmentAdmin'], 'perms' => $this->row('x', 1)['perms']]);
        $a = ConnectStaffAccess::visibleFor('02200200123');   // typed with a leading zero: same member

        $this->assertTrue($a['minutes']['view']);
        $this->assertTrue($a['minutes']['create']);
        $this->assertFalse($a['minutes']['delete']);
        $this->assertFalse($a['referrals']['view']);

        $none = ConnectStaffAccess::visibleFor('424242');
        $this->assertSame([false], array_unique(array_merge(array_values($none['minutes']), array_values($none['referrals']))));
        $this->assertSame([false], array_unique(array_values(ConnectStaffAccess::visibleFor(null)['minutes'])));
    }

    public function test_the_endpoint_uses_the_signed_in_member_only()
    {
        ConnectStaffAccess::create(['member_id' => '888000111', 'fpm_user_id' => 1, 'roles' => [], 'perms' => $this->row('x', 1)['perms']]);
        $uid = $this->makeAppUser('T Staff', '888000111');

        $r = Request::create('/x', 'POST', ['member_id' => '999']);   // the app cannot choose the member id
        $r->merge(['user' => AppUser::find($uid)]);
        $json = json_decode(app(ConnectController::class)->access($r)->getContent(), true);
        $this->assertTrue($json['minutes']['view']);

        $g = Request::create('/x', 'POST', ['member_id' => '888000111']);   // a guest sending that id gets nothing
        $g->merge(['user' => null]);
        $gj = json_decode(app(ConnectController::class)->access($g)->getContent(), true);
        $this->assertFalse($gj['minutes']['view']);
    }
}
