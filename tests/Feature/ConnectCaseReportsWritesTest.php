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

/** Tawasoul: add, edit, form options, towns, edit form, export (2026-12-12). */
class ConnectCaseReportsWritesTest extends CouncilTestCase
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
        ConnectStaffAccess::create(['member_id' => '777000811', 'fpm_user_id' => 81, 'roles' => [], 'perms' => ['case_reports' => ['view' => true, 'quick_outcome' => true, 'create' => true, 'edit' => true, 'edit_outcome' => true, 'export' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000812', 'fpm_user_id' => 82, 'roles' => [], 'perms' => ['case_reports' => ['view' => true]]]);
        $this->admin = $this->makeAppUser('T Cw Admin', '777000811');
        $this->reader = $this->makeAppUser('T Cw Reader', '777000812');
        $this->none = $this->makeAppUser('T Cw None', '777000899');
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
        $res = app(ConnectCaseReportsController::class)->$method($r, app(ConnectCaseReports::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    private function body(array $over = []): array
    {
        return $over + ['idempotency_key' => self::KEY, 'department_id' => 3, 'town_id' => 40, 'full_name' => ' فلان ', 'phone' => '03', 'case_description' => 'وصف',
            'result' => 'نجاح', 'handling_status' => 'قيد المتابعة', 'local_follower_role' => 'رئيس الهيئة'];
    }

    public function test_flags_and_a_reader_cannot_add_edit_or_export()
    {
        $a = ConnectStaffAccess::visibleFor('777000811')['case_reports'];
        $b = ConnectStaffAccess::visibleFor('777000812')['case_reports'];
        $this->assertSame([true, true, true, true, true], [$a['create'], $a['edit'], $a['edit_outcome'], $a['export'], $a['form']]);
        $this->assertSame([false, false, false, false], [$b['create'], $b['edit'], $b['export'], $b['form']]);

        $this->useGateway([]);
        $codes = [$this->ask('create', $this->body(), $this->reader)[0], $this->ask('edit', $this->body(['id' => 5]), $this->reader)[0],
            $this->ask('formOptions', [], $this->reader)[0], $this->ask('exportFile', [], $this->reader)[0], $this->ask('editForm', ['id' => 5], $this->reader)[0]];
        $this->assertSame([403, 403, 403, 403, 403], $codes);
        $this->assertCount(0, $this->sent);
    }

    public function test_create_sends_a_post_with_trimmed_values_and_integer_ids()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'action' => 'create', 'replayed' => false], 201)]);
        [$bad] = $this->ask('create', $this->body(['full_name' => '']), $this->admin);
        [$noResult] = $this->ask('create', array_diff_key($this->body(), ['result' => 1]), $this->admin);
        [$code, $j] = $this->ask('create', $this->body(['junk' => 'x']), $this->admin);

        $this->assertSame([422, 422, 201, 9], [$bad, $noResult, $code, $j['id']]);
        $this->assertSame(['member_id' => '777000811', 'ability' => 'case_reports:write'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $w = $this->sent[1]['request'];
        $this->assertSame('POST', $w->getMethod());
        $this->assertStringEndsWith('/api/v1/mobile/case-reports', (string) $w->getUri());
        $sent = json_decode((string) $w->getBody(), true);
        $this->assertSame('فلان', $sent['full_name']);
        $this->assertSame([3, 40], [$sent['department_id'], $sent['town_id']]);
        $this->assertArrayNotHasKey('junk', $sent);
    }

    public function test_edit_is_a_put_and_a_refused_outcome_change_names_the_fields()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 5, 'action' => 'edit'], 201), $this->pass(), $this->signed(['error' => 'not_allowed', 'fields' => ['result']], 403)]);
        [$ok] = $this->ask('edit', $this->body(['id' => 5]), $this->admin);
        [$no, $j] = $this->ask('edit', $this->body(['id' => 5, 'idempotency_key' => '8a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b']), $this->admin);

        $this->assertSame(201, $ok);
        $this->assertSame('PUT', $this->sent[1]['request']->getMethod());
        $this->assertStringEndsWith('/case-reports/5', (string) $this->sent[1]['request']->getUri());
        $this->assertSame([403, 'not_allowed', ['result']], [$no, $j['error'], $j['fields']]);
    }

    public function test_form_options_towns_and_the_edit_form_are_shaped_for_the_app()
    {
        $this->useGateway([$this->pass(),
            $this->signed(['departments' => [['id' => 3, 'name' => 'عكار', 'is_diaspora' => false, 'x' => 1]], 'department_locked' => true, 'continents' => [['id' => 1, 'name' => 'أوروبا']],
                'countries' => [['id' => 7, 'name' => 'فرنسا', 'continent_id' => 1]], 'results' => ['نجاح', 'غير'], 'other_result' => 'غير', 'handling_statuses' => ['قيد المتابعة', 'تمت'],
                'resolved_ways' => ['هاتف'], 'local_follower_roles' => ['رئيس'], 'any_other_follower' => 'اي شخص آخر', 'can_create' => true, 'can_edit_outcome' => false, 'limits' => ['description' => 5000]]),
            $this->signed(['data' => [['id' => 40, 'name' => 'بلدة', 'x' => 1]]]),
            $this->signed(['error' => 'not_found'], 404),
            $this->signed(['id' => 5, 'department_id' => 3, 'town_id' => 40, 'full_name' => 'ف', 'result' => 'نجاح', 'can_edit_outcome' => true, 'updated_at' => '2026-12-12 10:00', 'evil' => 1])]);
        [, $f] = $this->ask('formOptions', [], $this->admin);
        [, $t] = $this->ask('towns', ['department_id' => 3], $this->admin);
        [$nf] = $this->ask('towns', ['department_id' => 99], $this->admin);
        [, $e] = $this->ask('editForm', ['id' => 5], $this->admin);

        $this->assertSame([true, false, 'عكار', 'نجاح', 7], [$f['department_locked'], $f['departments'][0]['is_diaspora'], $f['departments'][0]['name'], $f['results'][0], $f['countries'][0]['id']]);
        $this->assertSame([40, 'بلدة'], [$t['data'][0]['id'], $t['data'][0]['name']]);
        $this->assertSame(404, $nf);
        $this->assertSame([3, 40, true, '2026-12-12 10:00'], [$e['department_id'], $e['town_id'], $e['can_edit_outcome'], $e['updated_at']]);
        $this->assertArrayNotHasKey('evil', $e);
    }

    public function test_export_streams_the_file_with_the_filters_and_too_many_rows_is_a_413()
    {
        $xlsx = new Response(200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'], 'XLSXBYTES');
        $this->useGateway([$this->pass(), $xlsx, $this->signed(['error' => 'too_many_rows', 'max' => 5000], 413)]);
        $res = app(ConnectCaseReportsController::class)->exportFile(tap(Request::create('/x', 'POST', ['handling' => 'تمت', 'bogus' => 'x']), fn($r) => $r->merge(['user' => AppUser::find($this->admin)])), app(ConnectCaseReports::class));
        ob_start();
        $res->sendContent();
        $out = ob_get_clean();
        [$code, $j] = $this->ask('exportFile', [], $this->admin);

        $this->assertSame('XLSXBYTES', $out);
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('handling=', (string) $this->sent[1]['request']->getUri());
        $this->assertStringNotContainsString('bogus', (string) $this->sent[1]['request']->getUri());
        $this->assertSame([413, 'too_many_rows'], [$code, $j['error']]);
    }

    public function test_list_rows_carry_only_the_known_actions()
    {
        $this->useGateway([$this->pass(), $this->signed(['rows' => [['id' => 1, 'full_name' => 'ف', 'actions' => ['edit', 'quick_outcome', 'delete']]], 'page' => 1, 'last_page' => 1, 'total' => 1])]);
        [, $l] = $this->ask('index', [], $this->admin);
        $this->assertSame(['edit', 'quick_outcome'], $l['data'][0]['actions']);
    }
}
