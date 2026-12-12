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
        ConnectStaffAccess::create(['member_id' => '777000911', 'fpm_user_id' => 91, 'roles' => [], 'perms' => ['offices' => ['all' => true, 'manage_offices' => true, 'edit_bodies' => true, 'decide_bodies' => true]]]);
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

    private function rows(): array
    {
        return [['seat_id' => 4, 'member_id' => '201', 'post_id' => 7, 'name' => 'س', 'gender' => 'm', 'junk' => 'x'], ['member_id' => '202', 'post_id' => 8, 'name' => 'ص']];
    }

    public function test_body_create_sends_json_without_a_photo_and_cleans_the_rows()
    {
        $this->useGateway([$this->pass(), $this->signed(['office_id' => 5, 'body_id' => 11, 'action' => 'body_create', 'status' => 'pending_secretariat', 'pending_version_id' => 3,
            'message' => 'تم', 'warnings' => [['row' => 1, 'message' => 'مستشار']]], 201)]);
        [$bad] = $this->ask('bodyCreate', ['idempotency_key' => self::KEY, 'office_id' => 5, 'data' => json_encode(['name' => '', 'rows' => $this->rows()])], $this->staff);
        [$code, $j] = $this->ask('bodyCreate', ['idempotency_key' => self::KEY, 'office_id' => 5, 'data' => json_encode(['name' => ' هيئة ', 'notes' => 'ن', 'rows' => $this->rows()])], $this->staff);

        $this->assertSame([422, 201], [$bad, $code]);
        $this->assertSame(['مستشار'], $j['warnings']);
        $w = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/offices/5/bodies', (string) $w->getUri());
        $sent = json_decode((string) $w->getBody(), true);
        $this->assertSame('هيئة', $sent['name']);
        $this->assertArrayNotHasKey('junk', $sent['rows'][0]);
        $this->assertArrayNotHasKey('base_pending_version_id', $sent);
    }

    public function test_body_edit_is_a_post_with_the_base_version_and_stale_gives_the_new_one()
    {
        $this->useGateway([$this->pass(), $this->signed(['body_id' => 11, 'action' => 'body_edit'], 201), $this->pass(), $this->signed(['error' => 'stale_pending_version', 'pending_version_id' => 9, 'message' => 'reload'], 409)]);
        $d = ['name' => 'هيئة', 'base_pending_version_id' => null, 'rows' => $this->rows()];
        [$noBase] = $this->ask('bodyEdit', ['idempotency_key' => self::KEY, 'office_id' => 5, 'id' => 11, 'data' => json_encode(['name' => 'h', 'rows' => $this->rows()])], $this->staff);
        [$ok] = $this->ask('bodyEdit', ['idempotency_key' => self::KEY, 'office_id' => 5, 'id' => 11, 'data' => json_encode($d)], $this->staff);
        [$code, $j] = $this->ask('bodyEdit', ['idempotency_key' => '8a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b', 'office_id' => 5, 'id' => 11, 'data' => json_encode($d)], $this->staff);

        $this->assertSame([422, 201], [$noBase, $ok]);
        $this->assertSame('POST', $this->sent[1]['request']->getMethod());
        $this->assertStringEndsWith('/offices/5/bodies/11', (string) $this->sent[1]['request']->getUri());
        $this->assertArrayHasKey('base_pending_version_id', json_decode((string) $this->sent[1]['request']->getBody(), true));
        $this->assertSame([409, 'stale_pending_version', 9], [$code, $j['error'], $j['pending_version_id']]);
    }

    public function test_a_photo_goes_as_multipart_and_a_wrong_type_is_refused()
    {
        $this->useGateway([$this->pass(), $this->signed(['body_id' => 11, 'action' => 'body_create', 'has_photo' => true], 201)]);
        $good = \Illuminate\Http\UploadedFile::fake()->image('p.jpg', 20, 20);
        $bad = \Illuminate\Http\UploadedFile::fake()->create('x.pdf', 10, 'application/pdf');
        $r = Request::create('/x', 'POST', ['idempotency_key' => self::KEY, 'office_id' => 5, 'data' => json_encode(['name' => 'h', 'rows' => $this->rows()])], [], ['file' => $bad]);
        $r->merge(['user' => AppUser::find($this->staff)]);
        $this->assertSame(422, app(ConnectOfficesController::class)->bodyCreate($r, app(ConnectOffices::class))->getStatusCode());

        $r = Request::create('/x', 'POST', ['idempotency_key' => self::KEY, 'office_id' => 5, 'data' => json_encode(['name' => 'h', 'rows' => $this->rows()])], [], ['file' => $good]);
        $r->merge(['user' => AppUser::find($this->staff)]);
        $res = app(ConnectOfficesController::class)->bodyCreate($r, app(ConnectOffices::class));
        $this->assertSame(201, $res->getStatusCode());
        $w = $this->sent[1]['request'];
        $this->assertStringContainsString('multipart/form-data', $w->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('name="file"', (string) $w->getBody());
    }

    public function test_posts_member_lookup_and_the_detail_extras()
    {
        $this->useGateway([$this->pass(), $this->signed(['data' => [['post_id' => 7, 'name' => 'رئيس', 'advisor' => false, 'x' => 1]]]),
            $this->signed(['data' => ['name' => 'س', 'member_id' => '201', 'gender' => 'm', 'units' => [['text' => 'وحدة', 'current' => true]], 'member_units' => [1]]]),
            $this->signed(['error' => 'member_not_found'], 404),
            $this->signed(['id' => 11, 'name' => 'ه', 'has_photo' => true, 'actions' => ['edit', 'x'], 'seats' => [['seat_id' => 4, 'post_id' => 7, 'name' => 'س']],
                'pending_edit' => ['pending_version_id' => 9, 'name' => 'ه2', 'rows' => [['seat_id' => 4, 'post_id' => 7, 'name' => 'ص', 'change' => 'edited', 'evil' => 1]]]])]);
        [, $p] = $this->ask('posts', ['gender' => 'f'], $this->staff);
        [, $m] = $this->ask('member', ['office_id' => 5, 'party_number' => '201'], $this->staff);
        [$nf] = $this->ask('member', ['office_id' => 5, 'party_number' => '999'], $this->staff);
        [, $b] = $this->ask('body', ['office_id' => 5, 'id' => 11], $this->staff);

        $this->assertSame([7, 'رئيس'], [$p['data'][0]['post_id'], $p['data'][0]['name']]);
        $this->assertSame('m', $m['gender']);
        $this->assertSame('وحدة', $m['units'][0]['text']);
        $this->assertSame(404, $nf);
        $this->assertTrue($b['has_photo']);
        $this->assertSame(['edit'], $b['actions']);
        $this->assertSame(7, $b['seats'][0]['post_id']);
        $this->assertSame(9, $b['pending_edit']['pending_version_id']);
        $this->assertArrayNotHasKey('evil', $b['pending_edit']['rows'][0]);
        $this->assertStringContainsString('gender=f', (string) $this->sent[1]['request']->getUri());
    }

    public function test_a_read_only_member_cannot_use_the_form_helpers()
    {
        $this->useGateway([]);
        [$a] = $this->ask('posts', [], $this->viewer);
        [$b] = $this->ask('member', ['office_id' => 5, 'party_number' => '1'], $this->viewer);
        $this->assertSame([403, 403], [$a, $b]);
        $this->assertCount(0, $this->sent);
    }

    public function test_staff_decide_and_publish_a_body()
    {
        $this->useGateway([$this->pass(), $this->signed(['body_id' => 11, 'action' => 'body_decision', 'decision' => 'reject', 'status' => 'rejected', 'message' => 'تم رفض الهيئة.'], 201),
            $this->pass(), $this->signed(['error' => 'stale_pending_version', 'pending_version_id' => 12, 'message' => 'x'], 409),
            $this->pass(), $this->signed(['body_id' => 11, 'action' => 'body_publish', 'status' => 'published'], 201)]);
        $base = ['idempotency_key' => self::KEY, 'office_id' => 5, 'id' => 11, 'pending_version_id' => 9];
        [$noReason] = $this->ask('bodyDecision', $base + ['decision' => 'reject'], $this->staff);
        [$ok, $j] = $this->ask('bodyDecision', $base + ['decision' => 'reject', 'reason' => ' ناقص '], $this->staff);
        [$stale, $s] = $this->ask('bodyDecision', ['idempotency_key' => '8a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b'] + $base + ['decision' => 'approve'], $this->staff);
        [$pub] = $this->ask('bodyPublish', ['idempotency_key' => '9a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b', 'office_id' => 5, 'id' => 11], $this->staff);

        $this->assertSame([422, 201, 'reject'], [$noReason, $ok, $j['decision']]);
        $this->assertSame(['decision' => 'reject', 'pending_version_id' => 9, 'reason' => 'ناقص'], json_decode((string) $this->sent[1]['request']->getBody(), true));
        $this->assertStringEndsWith('/offices/5/bodies/11/decision', (string) $this->sent[1]['request']->getUri());
        $this->assertSame([409, 12], [$stale, $s['pending_version_id']]);
        $this->assertSame(201, $pub);
        $this->assertStringEndsWith('/offices/5/bodies/11/publish', (string) $this->sent[5]['request']->getUri());
    }

    public function test_a_member_without_the_staff_flag_cannot_decide_or_publish()
    {
        $this->useGateway([]);
        [$a] = $this->ask('bodyDecision', ['idempotency_key' => self::KEY, 'office_id' => 5, 'id' => 11, 'pending_version_id' => null, 'decision' => 'approve'], $this->viewer);
        [$b] = $this->ask('bodyPublish', ['idempotency_key' => self::KEY, 'office_id' => 5, 'id' => 11], $this->viewer);
        $this->assertSame([403, 403], [$a, $b]);
        $this->assertCount(0, $this->sent);
    }
}
