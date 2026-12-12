<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectCaseReportsController;
use App\Support\ConnectCaseFollowers;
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

/** Tawasoul town followers (2026-12-12). */
class ConnectCaseFollowersTest extends CouncilTestCase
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
        ConnectStaffAccess::create(['member_id' => '777000811', 'fpm_user_id' => 81, 'roles' => [], 'perms' => ['case_reports' => ['view' => true, 'followers' => ['view' => true, 'create' => true, 'edit' => true, 'filter_department' => true, 'export' => true]]]]);
        ConnectStaffAccess::create(['member_id' => '777000812', 'fpm_user_id' => 82, 'roles' => [], 'perms' => ['case_reports' => ['view' => true, 'followers' => ['view' => true, 'edit' => true]]]]);
        ConnectStaffAccess::create(['member_id' => '777000813', 'fpm_user_id' => 83, 'roles' => [], 'perms' => ['case_reports' => ['view' => true]]]);
        $this->admin = $this->makeAppUser('T Cw Admin', '777000811');
        $this->reader = $this->makeAppUser('T Cw Reader', '777000812');
        $this->none = $this->makeAppUser('T Cw None', '777000813');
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
        return $this->signed(['token' => 'cr-tok', 'expires_in' => 900]);
    }

    private function ask(string $method, array $data, ?int $userId): array
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);
        $res = app(ConnectCaseReportsController::class)->$method($r, app(ConnectCaseFollowers::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    private function body(array $over = []): array
    {
        return $over + ['idempotency_key' => self::KEY, 'department_id' => 12, 'town_ids' => [301, 305], 'follower' => ' فلان ', 'phone' => '03', 'local_follower' => 'مساعد'];
    }

    public function test_flags_follow_the_followers_block_and_need_case_reports_view()
    {
        $a = ConnectStaffAccess::visibleFor('777000811')['case_followers'];
        $b = ConnectStaffAccess::visibleFor('777000812')['case_followers'];
        $c = ConnectStaffAccess::visibleFor('777000813')['case_followers'];
        $this->assertSame([true, true, true, true, true, true], [$a['view'], $a['create'], $a['edit'], $a['filter_department'], $a['export'], $a['form']]);
        $this->assertSame([true, false, true, false, false, true], [$b['view'], $b['create'], $b['edit'], $b['filter_department'], $b['export'], $b['form']]);
        $this->assertSame([false, false, false], [$c['view'], $c['edit'], $c['form']]);
    }

    public function test_no_flag_means_no_call_to_fpm_connect()
    {
        $this->useGateway([]);
        $codes = [$this->ask('followers', [], $this->none)[0], $this->ask('followersCreate', $this->body(), $this->reader)[0],
            $this->ask('followersExport', [], $this->reader)[0], $this->ask('followersEdit', $this->body(['id' => 4]), $this->none)[0]];
        $this->assertSame([403, 403, 403, 403], $codes);
        $this->assertCount(0, $this->sent);
    }

    public function test_list_passes_only_known_filters_and_keeps_known_keys()
    {
        $this->useGateway([$this->pass(), $this->signed(['filters' => ['departments' => [['id' => 12, 'name' => 'عكار']]], 'can_create' => true, 'page' => 1, 'per_page' => 50, 'last_page' => 1, 'total' => 1,
            'rows' => [['id' => 4, 'departments' => ['عكار'], 'towns' => [['id' => 301, 'name' => 'بلدة']], 'follower' => 'ف', 'phone' => '03', 'local_follower' => 'م', 'created_by' => 'x', 'created_at' => '2026-12-01 10:00', 'actions' => ['edit', 'delete'], 'secret' => 'no']]])]);
        [$code, $j] = $this->ask('followers', ['department_id' => 'all', 'page' => 1, 'junk' => 'x'], $this->admin);
        $this->assertSame(200, $code);
        $this->assertStringContainsString('department_id=all', (string) $this->sent[1]['request']->getUri());
        $this->assertStringNotContainsString('junk', (string) $this->sent[1]['request']->getUri());
        $this->assertSame(['edit'], $j['data'][0]['actions']);
        $this->assertArrayNotHasKey('secret', $j['data'][0]);
        $this->assertTrue($j['can_create']);
        $this->assertSame('عكار', $j['filters']['departments'][0]['name']);
        [$bad] = $this->ask('followers', ['department_id' => 'x;drop'], $this->admin);
        $this->assertSame(422, $bad);
    }

    public function test_towns_form_and_edit_form_are_forwarded_and_404_stays_404()
    {
        $this->useGateway([$this->pass(), $this->signed(['department_id' => 12, 'follower_id' => 4, 'towns' => [['id' => 301, 'name' => 'أ']]]),
            $this->signed(['error' => 'not_found'], 404), $this->signed(['departments' => [['id' => 12, 'name' => 'عكار']], 'department_locked' => true, 'can_create' => false, 'limits' => ['follower' => 255, 'town_ids' => 200]]),
            $this->signed(['id' => 4, 'department_id' => 12, 'town_ids' => [301], 'towns' => [['id' => 301, 'name' => 'أ', 'department_id' => 12]], 'follower' => 'ف', 'phone' => '03', 'local_follower' => 'م', 'updated_at' => 'x'])]);
        [$c1, $j1] = $this->ask('followersTowns', ['department_id' => 12, 'follower_id' => 4], $this->admin);
        [$c2] = $this->ask('followersTowns', ['department_id' => 99], $this->admin);
        [$c3, $j3] = $this->ask('followersForm', [], $this->admin);
        [$c4, $j4] = $this->ask('followersEditForm', ['id' => 4], $this->admin);
        $this->assertSame([200, 404, 200, 200], [$c1, $c2, $c3, $c4]);
        $this->assertSame(301, $j1['towns'][0]['id']);
        $this->assertTrue($j3['department_locked']);
        $this->assertSame([301], $j4['town_ids']);
        $this->assertStringContainsString('follower_id=4', (string) $this->sent[1]['request']->getUri());
    }

    public function test_create_sends_trimmed_json_and_validates_town_ids()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'action' => 'create', 'replayed' => false, 'follower' => []], 201)]);
        [$none] = $this->ask('followersCreate', $this->body(['town_ids' => []]), $this->admin);
        [$dup] = $this->ask('followersCreate', $this->body(['town_ids' => [1, 1]]), $this->admin);
        [$code, $j] = $this->ask('followersCreate', $this->body(['junk' => 'x']), $this->admin);
        $this->assertSame([422, 422, 201, 9], [$none, $dup, $code, $j['id']]);
        $w = $this->sent[1]['request'];
        $this->assertSame('POST', $w->getMethod());
        $this->assertStringEndsWith('/api/v1/mobile/case-reports/followers', (string) $w->getUri());
        $sent = json_decode((string) $w->getBody(), true);
        $this->assertSame(['town_ids' => [301, 305], 'department_id' => 12, 'follower' => 'فلان', 'phone' => '03', 'local_follower' => 'مساعد'], $sent);
    }

    public function test_edit_is_a_put_and_a_missing_text_is_sent_empty_so_it_clears()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 4, 'action' => 'edit', 'replayed' => false], 201)]);
        $b = $this->body(['id' => 4]);
        unset($b['phone']);
        [$code] = $this->ask('followersEdit', $b, $this->reader);
        $this->assertSame(201, $code);
        $w = $this->sent[1]['request'];
        $this->assertSame('PUT', $w->getMethod());
        $this->assertStringEndsWith('/followers/4', (string) $w->getUri());
        $this->assertSame('', json_decode((string) $w->getBody(), true)['phone']);
    }

    public function test_town_taken_hands_back_the_ids_and_message()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'town_taken', 'town_ids' => [305], 'message' => 'إحدى البلدات'], 409)]);
        [$code, $j] = $this->ask('followersCreate', $this->body(), $this->admin);
        $this->assertSame(409, $code);
        $this->assertSame('town_taken', $j['error']);
        $this->assertSame([305], $j['town_ids']);
        $this->assertSame('إحدى البلدات', $j['message']);
    }

    public function test_export_streams_and_413_is_too_many_rows()
    {
        $this->useGateway([$this->pass(), new Response(200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], 'XLSXBYTES'), new Response(413, [], '{}')]);
        $r = Request::create('/x', 'POST', ['department_id' => 'all']);
        $r->merge(['user' => AppUser::find($this->admin)]);
        $res = app(ConnectCaseReportsController::class)->followersExport($r, app(ConnectCaseFollowers::class));
        $this->assertSame(200, $res->getStatusCode());
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        [$c, $j] = $this->ask('followersExport', [], $this->admin);
        $this->assertSame([413, 'too_many_rows'], [$c, $j['error']]);
    }
}
