<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectOfficesController;
use App\Support\ConnectOffices;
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

/** Offices: add / edit / deactivate (2026-12-12). */
class ConnectOfficesWritesTest extends CouncilTestCase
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
        ConnectStaffAccess::create(['member_id' => '777000911', 'fpm_user_id' => 91, 'roles' => [], 'perms' => ['offices' => ['all' => true, 'manage_offices' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000912', 'fpm_user_id' => 92, 'roles' => [], 'perms' => ['offices' => ['all' => true]]]);
        $this->staff = $this->makeAppUser('T Ow Staff', '777000911');
        $this->viewer = $this->makeAppUser('T Ow Viewer', '777000912');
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
        $res = app(ConnectOfficesController::class)->$method($r, app(ConnectOffices::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_the_flag_and_a_read_only_member_cannot_write()
    {
        $a = ConnectStaffAccess::visibleFor('777000911')['offices'];
        $b = ConnectStaffAccess::visibleFor('777000912')['offices'];
        $this->assertSame([true, true], [$a['view'], $a['manage']]);
        $this->assertSame([true, false], [$b['view'], $b['manage']]);

        $this->useGateway([]);
        [$c] = $this->ask('create', ['idempotency_key' => self::KEY, 'department_id' => 3, 'name' => 'مكتب'], $this->viewer);
        [$d] = $this->ask('deactivate', ['idempotency_key' => self::KEY, 'office_id' => 3], $this->viewer);
        $this->assertSame([403, 403], [$c, $d]);
        $this->assertCount(0, $this->sent);
    }

    public function test_create_sends_the_write_pass_the_key_and_trimmed_values()
    {
        $this->useGateway([$this->pass(), $this->signed(['office_id' => 9, 'action' => 'office_create', 'replayed' => false,
            'office' => ['id' => 9, 'name' => 'مكتب', 'president' => 'س', 'committee' => 'ل', 'is_active' => true, 'x' => 1], 'message' => 'تم'], 201)]);
        [$bad] = $this->ask('create', ['idempotency_key' => 'nope', 'department_id' => 3, 'name' => 'x'], $this->staff);
        [$code, $j] = $this->ask('create', ['idempotency_key' => self::KEY, 'department_id' => 3, 'name' => ' مكتب ', 'president_name' => ' س '], $this->staff);

        $this->assertSame([422, 201], [$bad, $code]);
        $this->assertSame(9, $j['office_id']);
        $this->assertArrayNotHasKey('x', $j['office']);
        $this->assertSame(['member_id' => '777000911', 'ability' => 'offices:write'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $w = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/offices', (string) $w->getUri());
        $this->assertSame(['department_id' => 3, 'name' => 'مكتب', 'president_name' => 'س'], json_decode((string) $w->getBody(), true));
    }

    public function test_edit_uses_put_and_keeps_or_clears_the_president()
    {
        $this->useGateway([$this->pass(), $this->signed(['office_id' => 9, 'action' => 'office_edit'], 201), $this->pass(), $this->signed(['office_id' => 9, 'action' => 'office_edit'], 201)]);
        $this->ask('edit', ['idempotency_key' => self::KEY, 'office_id' => 9, 'name' => 'جديد'], $this->staff);
        $this->ask('edit', ['idempotency_key' => self::KEY, 'office_id' => 9, 'name' => 'جديد', 'president_name' => ''], $this->staff);

        $this->assertSame('PUT', $this->sent[1]['request']->getMethod());
        $this->assertStringEndsWith('/offices/9', (string) $this->sent[1]['request']->getUri());
        $this->assertSame(['name' => 'جديد'], json_decode((string) $this->sent[1]['request']->getBody(), true));
        $this->assertSame(['name' => 'جديد', 'president_name' => ''], json_decode((string) $this->sent[3]['request']->getBody(), true));
    }

    public function test_deactivate_and_a_second_one_is_refused()
    {
        $this->useGateway([$this->pass(), $this->signed(['office_id' => 9, 'action' => 'office_deactivate'], 201), $this->pass(), $this->signed(['error' => 'already_inactive'], 409)]);
        [$a] = $this->ask('deactivate', ['idempotency_key' => self::KEY, 'office_id' => 9], $this->staff);
        [$b, $j] = $this->ask('deactivate', ['idempotency_key' => '8a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b', 'office_id' => 9], $this->staff);

        $this->assertSame([201, 409, 'already_inactive'], [$a, $b, $j['error']]);
        $this->assertStringEndsWith('/offices/9/deactivate', (string) $this->sent[1]['request']->getUri());
        $this->assertSame('{}', (string) $this->sent[1]['request']->getBody());
    }

    public function test_departments_and_the_office_actions_come_through()
    {
        $this->useGateway([$this->pass(), $this->signed(['data' => [['id' => 3, 'name' => 'لجنة', 'x' => 1]]]),
            $this->signed(['committees' => [['id' => 3, 'name' => 'لجنة', 'offices' => [['id' => 9, 'name' => 'مكتب', 'actions' => ['edit', 'deactivate', 'hack']]]]]])]);
        [, $d] = $this->ask('departments', [], $this->staff);
        [, $l] = $this->ask('index', [], $this->staff);

        $this->assertSame([['id' => 3, 'name' => 'لجنة']], $d['data']);
        $this->assertSame(['edit', 'deactivate'], $l['committees'][0]['offices'][0]['actions']);
    }
}
