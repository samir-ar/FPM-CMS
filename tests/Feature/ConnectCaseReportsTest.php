<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectCaseReportsController;
use App\Support\ConnectCaseReports;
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

/** Tawasoul case reports passed through from FPM Connect: list, detail, quick outcome (2026-12-11). */
class ConnectCaseReportsTest extends CouncilTestCase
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
        ConnectStaffAccess::create(['member_id' => '777000711', 'fpm_user_id' => 71, 'roles' => [], 'perms' => ['case_reports' => ['view' => true, 'quick_outcome' => true, 'filter_committee' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000712', 'fpm_user_id' => 72, 'roles' => [], 'perms' => ['case_reports' => ['view' => true, 'quick_outcome' => false, 'filter_committee' => false]]]);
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
        $res = app(ConnectCaseReportsController::class)->$method($r, app(ConnectCaseReports::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_the_access_flags()
    {
        $a = ConnectStaffAccess::visibleFor('777000711')['case_reports'];
        $b = ConnectStaffAccess::visibleFor('777000712')['case_reports'];
        $c = ConnectStaffAccess::visibleFor('777000999')['case_reports'];

        $this->assertSame([true, true, true], [$a['view'], $a['quick_outcome'], $a['filter_committee']]);
        $this->assertSame([true, false, false], [$b['view'], $b['quick_outcome'], $b['filter_committee']]);
        $this->assertSame([false, false, false], [$c['view'], $c['quick_outcome'], $c['filter_committee']]);
    }

    public function test_the_list_uses_its_own_pass_forwards_only_known_filters_and_drops_unknown_keys()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode([
            'status_counts' => ['all' => 3, 'قيد المتابعة' => 2, 'تمت' => 1, 'لم تتم' => 0],
            'filters' => ['committees' => [['id' => 5, 'name' => 'لجنة']], 'continents' => [], 'countries' => []],
            'rows' => [['id' => 9, 'department' => ['id' => 2, 'name' => 'قضاء'], 'town' => 'بلدة', 'continent' => null, 'country' => null, 'added_by' => 'س',
                'full_name' => 'مواطن', 'phone' => '70123456', 'result' => 'قيد المتابعة', 'handling_status' => 'قيد المتابعة', 'local_follower' => ['role' => 'r', 'name' => 'متابع'],
                'created_at' => '2026-12-01 10:00', 'can_quick_outcome' => true, 'secret' => 'x']],
            'page' => 1, 'last_page' => 1, 'total' => 1,
        ]))]);
        [$code, $json] = $this->ask('index', ['handling' => 'تمت', 'bogus' => '1', 'per_page' => 20], $this->admin);

        $this->assertSame(200, $code);
        $this->assertSame(2, $json['status_counts']['قيد المتابعة']);
        $this->assertSame('لجنة', $json['filters']['committees'][0]['name']);
        $this->assertSame('مواطن', $json['data'][0]['full_name']);
        $this->assertSame('متابع', $json['data'][0]['local_follower']['name']);
        $this->assertTrue($json['data'][0]['can_quick_outcome']);
        $this->assertArrayNotHasKey('secret', $json['data'][0]);
        $this->assertArrayNotHasKey('case_description', $json['data'][0]);
        $this->assertSame(['member_id' => '777000711', 'ability' => 'case_reports:read'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $uri = (string) $this->sent[1]['request']->getUri();
        $this->assertStringContainsString('/api/v1/mobile/case-reports', $uri);
        $this->assertStringContainsString('per_page=20', $uri);
        $this->assertStringNotContainsString('bogus', $uri);
    }

    public function test_the_detail_has_the_description_and_a_missing_or_foreign_report_is_404()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['id' => 9, 'full_name' => 'م', 'case_description' => 'وصف طويل', 'resolved_way' => 'طريقة', 'updated_at' => '2026-12-02 09:00'])),
            new Response(404, [], '{"error":"not_found"}')]);
        [$code, $json] = $this->ask('detail', ['id' => 9], $this->reader);
        [$code2, $json2] = $this->ask('detail', ['id' => 99], $this->reader);

        $this->assertSame(200, $code);
        $this->assertSame('وصف طويل', $json['case_description']);
        $this->assertSame('طريقة', $json['resolved_way']);
        $this->assertFalse($json['can_quick_outcome']);
        $this->assertSame(404, $code2);
        $this->assertSame('not_found', $json2['error']);
    }

    public function test_without_a_door_nothing_is_sent()
    {
        $this->useGateway([]);
        [$a] = $this->ask('index', [], $this->none);
        [$b] = $this->ask('detail', ['id' => 1], null);
        [$c] = $this->ask('outcome', ['id' => 1, 'idempotency_key' => self::KEY, 'outcome' => 'success'], $this->none);

        $this->assertSame([403, 403, 403], [$a, $b, $c]);
        $this->assertCount(0, $this->sent);
    }

    public function test_the_quick_outcome_needs_our_flag_a_write_pass_and_the_key()
    {
        $this->useGateway([$this->pass(), new Response(201, [], '{"replayed":false}')]);
        [$code, $json] = $this->ask('outcome', ['id' => 9, 'idempotency_key' => strtoupper(self::KEY), 'outcome' => 'failure', 'completion_date' => '2026-12-01'], $this->admin);

        $this->assertSame(201, $code);
        $this->assertSame(9, $json['report_id']);
        $this->assertFalse($json['replayed']);
        $this->assertSame(['member_id' => '777000711', 'ability' => 'case_reports:write'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $w = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/case-reports/9/quick-outcome', (string) $w->getUri());
        $this->assertSame(self::KEY, $w->getHeaderLine('Idempotency-Key'));
        $this->assertSame(['outcome' => 'failure', 'completion_date' => '2026-12-01'], json_decode((string) $w->getBody(), true));

        // a read-only member is refused by our table before anything is sent
        $this->useGateway([]);
        [$deny] = $this->ask('outcome', ['id' => 9, 'idempotency_key' => self::KEY, 'outcome' => 'success'], $this->reader);
        $this->assertSame(403, $deny);
        $this->assertCount(0, $this->sent);
    }

    public function test_quick_outcome_input_and_refusals()
    {
        $this->useGateway([]);
        [$bad] = $this->ask('outcome', ['id' => 9, 'idempotency_key' => self::KEY, 'outcome' => 'maybe'], $this->admin);
        [$future] = $this->ask('outcome', ['id' => 9, 'idempotency_key' => self::KEY, 'outcome' => 'success', 'completion_date' => date('Y-m-d', strtotime('+3 days'))], $this->admin);
        [$nokey] = $this->ask('outcome', ['id' => 9, 'outcome' => 'success'], $this->admin);
        $this->assertSame([422, 422, 422], [$bad, $future, $nokey]);
        $this->assertCount(0, $this->sent);

        $this->useGateway([$this->pass(), new Response(409, [], '{"error":"not_pending"}')]);
        [$code, $json] = $this->ask('outcome', ['id' => 9, 'idempotency_key' => self::KEY, 'outcome' => 'success'], $this->admin);
        $this->assertSame(409, $code);
        $this->assertSame('not_pending', $json['error']);
    }
}
