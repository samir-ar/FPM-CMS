<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectOfficesController;
use App\Support\ConnectOffices;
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

/** Offices (sectors + mini-committees) passed through from FPM Connect, read only (2026-12-11). */
class ConnectOfficesTest extends CouncilTestCase
{
    private array $sent = [];
    private int $staff;
    private int $dept;
    private int $none;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        ConnectStaffAccess::create(['member_id' => '777000611', 'fpm_user_id' => 61, 'roles' => [], 'perms' => ['offices' => ['all' => true, 'my' => false]]]);
        ConnectStaffAccess::create(['member_id' => '777000612', 'fpm_user_id' => 62, 'roles' => [], 'perms' => ['offices' => ['all' => false, 'my' => true]]]);
        $this->staff = $this->makeAppUser('T Off Staff', '777000611');
        $this->dept = $this->makeAppUser('T Off Dept', '777000612');
        $this->none = $this->makeAppUser('T Off None', '777000999');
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
        return $this->signed(['token' => 'off-tok', 'expires_in' => 900]);
    }

    private function ask(string $method, array $data, ?int $userId): array
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);
        $res = app(ConnectOfficesController::class)->$method($r, app(ConnectOffices::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_the_access_flags_follow_the_two_doors()
    {
        $a = ConnectStaffAccess::visibleFor('777000611')['offices'];
        $b = ConnectStaffAccess::visibleFor('777000612')['offices'];
        $c = ConnectStaffAccess::visibleFor('777000999')['offices'];

        $this->assertSame([true, true, false], [$a['view'], $a['all'], $a['my']]);
        $this->assertSame([true, false, true], [$b['view'], $b['all'], $b['my']]);
        $this->assertFalse($c['view']);
    }

    public function test_the_list_uses_an_offices_pass_and_hands_on_only_known_keys()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['committees' => [
            ['id' => 7, 'name' => 'لجنة', 'has_pending' => true, 'secret' => 'x', 'offices' => [['id' => 3, 'name' => 'مكتب', 'president' => null, 'body_count' => 11, 'x' => 1]]],
        ]]))]);
        [$code, $json] = $this->ask('index', ['member_id' => '1'], $this->staff);

        $this->assertSame(200, $code);
        $this->assertTrue($json['committees'][0]['has_pending']);
        $this->assertSame(11, $json['committees'][0]['offices'][0]['body_count']);
        $this->assertNull($json['committees'][0]['offices'][0]['president']);
        $this->assertArrayNotHasKey('secret', $json['committees'][0]);
        $this->assertArrayNotHasKey('x', $json['committees'][0]['offices'][0]);
        $this->assertSame(['member_id' => '777000611', 'ability' => 'offices:read'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $this->assertStringEndsWith('/api/v1/mobile/offices', (string) $this->sent[1]['request']->getUri());
    }

    public function test_without_a_door_nothing_is_sent()
    {
        $this->useGateway([]);
        [$a] = $this->ask('index', [], $this->none);
        [$b] = $this->ask('bodies', ['office_id' => 3], $this->none);
        [$c] = $this->ask('body', ['office_id' => 3, 'id' => 1], null);
        [$d] = $this->ask('history', ['office_id' => 3, 'id' => 1], $this->none);

        $this->assertSame([403, 403, 403, 403], [$a, $b, $c, $d]);
        $this->assertCount(0, $this->sent);
    }

    public function test_bodies_of_an_office_with_status_counts()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['office' => ['id' => 3, 'name' => 'مكتب', 'president' => 'رئيس', 'committee' => 'لجنة'],
            'status_counts' => ['pending_secretariat' => 1, 'rejected' => 0, 'approved_secretariat' => 0, 'published' => 30],
            'data' => [['id' => 12, 'name' => 'هيئة', 'status' => 'rejected', 'rejection_reason' => 'سبب', 'seat_count' => 1, 'updated_at' => '2026-11-02 10:30', 'z' => 1]]]))]);
        [$code, $json] = $this->ask('bodies', ['office_id' => 3], $this->dept);

        $this->assertSame(200, $code);
        $this->assertSame('رئيس', $json['office']['president']);
        $this->assertSame(30, $json['status_counts']['published']);
        $this->assertSame('rejected', $json['data'][0]['status']);
        $this->assertSame('سبب', $json['data'][0]['rejection_reason']);
        $this->assertArrayNotHasKey('z', $json['data'][0]);
        $this->assertStringEndsWith('/api/v1/mobile/offices/3/bodies', (string) $this->sent[1]['request']->getUri());
    }

    public function test_a_body_keeps_the_full_profile_keys_and_drops_the_unknown()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['id' => 12, 'name' => 'هيئة', 'status' => 'pending_secretariat', 'rejection_reason' => null, 'notes' => 'ملاحظة',
            'office' => ['id' => 3, 'name' => 'مكتب'], 'fields' => ['post', 'name', 'member_id', 'phone', 'units'], 'seat_count' => 1,
            'seats' => [['seat_id' => 40, 'order' => 1, 'post' => 'عضو', 'name' => 'س', 'member_id' => '201900001', 'phone' => '70123456', 'specialization' => 'محامي',
                'units' => [['text' => 'عضو, وحدة', 'current' => true], 'منسق, عكار'], 'email' => 'x@y.z', 'gender' => 'm', 'uploaded_photo' => 'p.jpg']]]))]);
        [$code, $json] = $this->ask('body', ['office_id' => 3, 'id' => 12], $this->staff);

        $seat = $json['seats'][0];
        $this->assertSame(200, $code);
        $this->assertSame('pending_secretariat', $json['status']);
        $this->assertSame('ملاحظة', $json['notes']);
        $this->assertSame('70123456', $seat['phone']);
        $this->assertSame('محامي', $seat['specialization']);
        $this->assertCount(2, $seat['units']);
        $this->assertSame('منسق, عكار', $seat['units'][1]['text']);
        $this->assertArrayNotHasKey('email', $seat);
        $this->assertArrayNotHasKey('gender', $seat);
        $this->assertArrayNotHasKey('uploaded_photo', $seat);
        $this->assertArrayNotHasKey('birth_date_age', $seat);   // the profile did not carry it: absent, not null
    }

    public function test_history_keeps_every_row_with_its_change_label()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['id' => 12, 'name' => 'هيئة', 'page' => 1, 'has_more' => true, 'data' => [
            ['version' => 1, 'created_at' => '2026-11-02 10:30', 'changed_by' => 'س', 'member_count' => 1, 'secretariat_status' => 'approved', 'rejection_reason' => null, 'published' => true, 'notes' => null, 'extra' => 1,
                'rows' => [['post' => 'عضو', 'name' => 'ف', 'member_id' => '1', 'phone' => null, 'change' => 'unchanged', 'q' => 2], ['post' => 'عضو', 'name' => 'ك', 'member_id' => '2', 'phone' => '7', 'change' => 'added']]],
        ]]))]);
        [$code, $json] = $this->ask('history', ['office_id' => 3, 'id' => 12, 'page' => 1], $this->staff);

        $this->assertSame(200, $code);
        $this->assertTrue($json['data'][0]['published']);
        $this->assertCount(2, $json['data'][0]['rows']);
        $this->assertSame('unchanged', $json['data'][0]['rows'][0]['change']);
        $this->assertArrayNotHasKey('extra', $json['data'][0]);
        $this->assertArrayNotHasKey('q', $json['data'][0]['rows'][0]);
        $this->assertTrue($json['has_more']);
        $this->assertStringContainsString('/api/v1/mobile/offices/3/bodies/12/history?page=1', (string) $this->sent[1]['request']->getUri());
    }

    public function test_out_of_scope_is_not_found_and_bad_input_is_refused_early()
    {
        $this->useGateway([$this->pass(), new Response(404, [], '{"error":"not_found"}'), new Response(404, [], '{"error":"not_found"}')]);
        [$a] = $this->ask('bodies', ['office_id' => 99], $this->dept);
        [$b] = $this->ask('body', ['office_id' => 3, 'id' => 99], $this->dept);
        $this->assertSame([404, 404], [$a, $b]);

        $this->useGateway([]);
        [$c] = $this->ask('bodies', ['office_id' => 'x'], $this->staff);
        [$d] = $this->ask('body', ['office_id' => 3], $this->staff);
        [$e] = $this->ask('history', ['office_id' => 3, 'id' => 1, 'page' => 0], $this->staff);
        $this->assertSame([422, 422, 422], [$c, $d, $e]);
        $this->assertCount(0, $this->sent);
    }

    public function test_the_sync_keeps_an_offices_only_account_and_closes_the_other_areas()
    {
        DB::table('connect_staff_access')->delete();
        $u = fn($id, $member, $abilities, $off) => ['user_id' => $id, 'member_id' => $member, 'eligible' => false, 'status' => 1, 'abilities' => $abilities,
            'perms' => ['minutes' => ['show' => true], 'referrals' => ['show' => true], 'committees' => ['judicial' => true], 'offices' => $off]];
        $users = [
            $u(1, '777000701', ['offices:read'], ['my' => true]),   // offices only
            $u(2, '777000702', ['offices:read'], []),                // nothing to show
            $u(3, '777000703', [], ['all' => true]),                 // blocked by FPM Connect
        ];
        $this->useGateway([$this->signed(['users' => $users, 'ambiguous' => [], 'total' => 3, 'ambiguous_total' => 0, 'generated_at' => 'now',
            'checksum' => ConnectStaffSync::checksum($users, [])])]);

        $out = app(ConnectStaffSync::class)->run('test');

        $this->assertTrue($out['ok']);
        $this->assertSame(['777000701'], ConnectStaffAccess::orderBy('member_id')->pluck('member_id')->all());
        $v = ConnectStaffAccess::visibleFor('777000701');
        $this->assertTrue($v['offices']['my']);
        $this->assertFalse($v['minutes']['view']);
        $this->assertFalse($v['referrals']['view']);
        $this->assertFalse($v['committees']['view']);
    }
}
