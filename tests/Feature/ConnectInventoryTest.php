<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectInventoryController;
use App\Support\ConnectInventory;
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

/** Inventory (الجردة), read side (2026-12-18). */
class ConnectInventoryTest extends CouncilTestCase
{
    private array $sent = [];
    private int $viewer;
    private int $none;
    private int $filler;
    private int $manager;
    const KEY = '7a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b';

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        ConnectStaffAccess::create(['member_id' => '777000911', 'fpm_user_id' => 91, 'roles' => [], 'perms' => ['inventory' => ['view' => true, 'sees_all' => true, 'see_depots' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000912', 'fpm_user_id' => 92, 'roles' => [], 'perms' => ['inventory' => ['fill' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000913', 'fpm_user_id' => 93, 'roles' => [], 'perms' => ['inventory' => ['view' => true, 'fill' => true, 'submit' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000914', 'fpm_user_id' => 94, 'roles' => [], 'perms' => ['inventory' => ['view' => true, 'manage' => true, 'manage_locals' => true, 'manage_depots' => true, 'see_depots' => true]]]);
        $this->filler = $this->makeAppUser('T Inv Filler', '777000913');
        $this->manager = $this->makeAppUser('T Inv Manager', '777000914');
        $this->viewer = $this->makeAppUser('T Inv Viewer', '777000911');
        $this->none = $this->makeAppUser('T Inv None', '777000912');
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
        return $this->signed(['token' => 'inv-tok', 'expires_in' => 900]);
    }

    private function ask(string $method, array $data, ?int $userId)
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);

        return app(ConnectInventoryController::class)->$method($r, app(ConnectInventory::class));
    }

    private function decoded($res): array
    {
        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_flags_need_view_and_write_needs_fill_or_manage()
    {
        $v = ConnectStaffAccess::visibleFor('777000911')['inventory'];
        $this->assertTrue($v['view']);
        $this->assertTrue($v['sees_all']);
        $this->assertTrue($v['see_depots']);
        $this->assertFalse($v['write'], 'a view-only account never asks for a write pass');
        // fill without view = the door stays closed
        $n = ConnectStaffAccess::visibleFor('777000912')['inventory'];
        $this->assertFalse($n['view']);
        $this->assertFalse($n['fill']);
        $this->assertFalse($n['write']);
        $this->assertFalse(ConnectStaffAccess::visibleFor('999')['inventory']['view']);
    }

    public function test_home_passes_the_answer_on_unchanged_and_forwards_only_known_keys()
    {
        $answer = ['perms' => ['view' => true], 'rounds' => [['id' => 3, 'status' => 'open']], 'round_id' => 3, 'departments' => [], 'own_local' => null, 'depots' => []];
        $this->useGateway([$this->pass(), $this->signed($answer)]);
        [$code, $json] = $this->decoded($this->ask('home', ['round_id' => 3, 'evil' => 'x'], $this->viewer));
        $this->assertSame(200, $code);
        $this->assertSame($answer, $json);
    }

    public function test_forwarded_query_is_whitelisted_and_the_pass_is_the_read_pass()
    {
        $this->useGateway([$this->pass(), $this->signed(['items' => []])]);
        [$code] = $this->decoded($this->ask('movements', ['type' => 'transfer', 'page' => 2, 'evil' => 'x'], $this->viewer));
        $this->assertSame(200, $code);
        $this->assertSame('/api/v1/gateway/token', $this->sent[0]['request']->getUri()->getPath());
        $this->assertStringContainsString('inventory:read', (string) $this->sent[0]['request']->getBody());
        $req = $this->sent[1]['request'];
        $this->assertSame('/api/v1/mobile/inventory/movements', $req->getUri()->getPath());
        parse_str($req->getUri()->getQuery(), $q);
        $this->assertSame(['type' => 'transfer', 'page' => '2'], $q);
        $this->assertSame('Bearer inv-tok', $req->getHeaderLine('Authorization'));
    }

    public function test_a_member_without_view_gets_no_access_and_nothing_is_asked()
    {
        $this->useGateway([]);
        [$code, $json] = $this->decoded($this->ask('home', [], $this->none));
        $this->assertSame(403, $code);
        $this->assertSame('no_access', $json['error']);
        $this->assertSame(403, $this->decoded($this->ask('home', [], null))[0]);
        $this->assertCount(0, $this->sent);
    }

    public function test_count_path_is_built_from_checked_numbers_and_kinds()
    {
        $this->useGateway([$this->pass(), $this->signed(['count_id' => 1, 'actions' => ['edit' => false]])]);
        [$code, $json] = $this->decoded($this->ask('count', ['round_id' => 4, 'kind' => 'depots', 'id' => 5], $this->viewer));
        $this->assertSame(200, $code);
        $this->assertSame(1, $json['count_id']);
        $this->assertSame('/api/v1/mobile/inventory/rounds/4/depots/5', $this->sent[1]['request']->getUri()->getPath());

        [$code, $json] = $this->decoded($this->ask('count', ['round_id' => 4, 'kind' => '../etc', 'id' => 5], $this->viewer));
        $this->assertSame(422, $code);
        $this->assertContains('kind', $json['fields']);
        $this->assertSame(422, $this->decoded($this->ask('stock', ['unit' => 'x5'], $this->viewer))[0]);
        $this->assertCount(2, $this->sent, 'invalid input never reaches FPM Connect');
    }

    public function test_a_refusal_keeps_its_status_error_and_arabic_message()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'not_found', 'message' => 'غير موجود'], 404)]);
        [$code, $json] = $this->decoded($this->ask('count', ['round_id' => 4, 'kind' => 'locals', 'id' => 9], $this->viewer));
        $this->assertSame(404, $code);
        $this->assertSame('not_found', $json['error']);
        $this->assertSame('غير موجود', $json['message']);
    }

    public function test_export_streams_a_real_file_and_refuses_anything_else()
    {
        $pdf = new Response(200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="stock.pdf"'], '%PDF-1.4 test');
        $this->useGateway([$this->pass(), $pdf]);
        $res = $this->ask('export', ['what' => 'stock', 'format' => 'pdf'], $this->viewer);
        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame('application/pdf', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));
        $this->assertSame('/api/v1/mobile/inventory/stock/export/pdf', $this->sent[1]['request']->getUri()->getPath());
        ob_start();
        $res->sendContent();
        $this->assertSame('%PDF-1.4 test', ob_get_clean());

        // an HTML/JSON body with status 200 is never handed on as a file
        $this->useGateway([$this->pass(), new Response(200, ['Content-Type' => 'text/html'], '<html>')]);
        $this->assertSame(503, $this->ask('export', ['what' => 'stock', 'format' => 'xlsx'], $this->viewer)->getStatusCode());
        // the report needs its round
        $this->assertSame(422, $this->ask('export', ['what' => 'report', 'format' => 'pdf'], $this->viewer)->getStatusCode());
    }

    // ---- writes ----

    private function okWrite(array $extra = []): Response
    {
        return $this->signed($extra + ['replayed' => false], 201);
    }

    public function test_save_sends_the_whole_form_with_null_and_zero_kept_apart_and_the_write_pass()
    {
        $this->useGateway([$this->pass(), $this->okWrite(['version' => 4])]);
        $lines = [
            ['item_id' => 7, 'qty_good' => 0, 'qty_broken' => null, 'notes' => null],
            ['item_id' => 8, 'qty_good' => 12, 'qty_broken' => 3, 'notes' => 'ملاحظة'],
        ];
        [$code, $json] = $this->decoded($this->ask('save', ['idempotency_key' => self::KEY, 'round_id' => 2, 'kind' => 'locals', 'id' => 9, 'version' => 3, 'lines' => $lines], $this->filler));
        $this->assertSame(201, $code);
        $this->assertSame(4, $json['version']);
        $this->assertStringContainsString('inventory:write', (string) $this->sent[0]['request']->getBody());
        $req = $this->sent[1]['request'];
        $this->assertSame('PUT', $req->getMethod());
        $this->assertSame('/api/v1/mobile/inventory/rounds/2/locals/9', $req->getUri()->getPath());
        $this->assertSame('', $req->getUri()->getQuery());
        $this->assertSame(self::KEY, $req->getHeaderLine('Idempotency-Key'));
        $this->assertNotSame('', $req->getHeaderLine('X-Gateway-Signature'));
        $body = json_decode((string) $req->getBody(), true);
        $this->assertSame(3, $body['version']);
        $this->assertSame(['item_id' => 7, 'qty_good' => 0, 'qty_broken' => null, 'notes' => null], $body['lines'][0]);
        $this->assertSame('ملاحظة', $body['lines'][1]['notes']);
        $this->assertSame(['version', 'lines'], array_keys($body));
    }

    public function test_save_refuses_bad_numbers_and_missing_keys_before_asking_anyone()
    {
        $this->useGateway([]);
        $base = ['idempotency_key' => self::KEY, 'round_id' => 2, 'kind' => 'departments', 'id' => 9, 'version' => 0];
        $bad = [
            ['item_id' => 1, 'qty_good' => -1, 'qty_broken' => 0, 'notes' => null],
            ['item_id' => 1, 'qty_good' => 100001, 'qty_broken' => 0, 'notes' => null],
            ['item_id' => 1, 'qty_good' => 1.5, 'qty_broken' => 0, 'notes' => null],
            ['item_id' => 1, 'qty_good' => 1, 'notes' => null],   // qty_broken left out: not allowed, null must be explicit
        ];
        foreach ($bad as $line) {
            $this->assertSame(422, $this->decoded($this->ask('save', $base + ['lines' => [$line]], $this->filler))[0]);
        }
        $this->assertSame(422, $this->decoded($this->ask('save', ['idempotency_key' => 'nope'] + $base + ['lines' => []], $this->filler))[0]);
        $this->assertSame(422, $this->decoded($this->ask('save', array_merge($base, ['kind' => 'x', 'lines' => []]), $this->filler))[0]);
        $this->assertCount(0, $this->sent);
    }

    public function test_a_view_only_account_never_gets_a_write_pass()
    {
        $this->useGateway([]);
        $res = $this->ask('submit', ['idempotency_key' => self::KEY, 'round_id' => 2, 'kind' => 'depots', 'id' => 1, 'version' => 1], $this->viewer);
        $this->assertSame(403, $res->getStatusCode());
        $this->assertCount(0, $this->sent);
    }

    public function test_manage_only_actions_are_closed_to_a_filler_and_open_to_a_manager()
    {
        $this->useGateway([]);
        $this->assertSame(403, $this->ask('roundStatus', ['idempotency_key' => self::KEY, 'round_id' => 2, 'status' => 'open'], $this->filler)->getStatusCode());
        $this->assertSame(403, $this->ask('depotCreate', ['idempotency_key' => self::KEY, 'name' => 'x', 'address' => null], $this->filler)->getStatusCode());
        $this->assertCount(0, $this->sent);

        $this->useGateway([$this->pass(), $this->okWrite(['round' => ['id' => 2, 'status' => 'closed']])]);
        $res = $this->ask('roundStatus', ['idempotency_key' => self::KEY, 'round_id' => 2, 'status' => 'closed'], $this->manager);
        $this->assertSame(201, $res->getStatusCode());
        $this->assertSame('/api/v1/mobile/inventory/rounds/2/status', $this->sent[1]['request']->getUri()->getPath());
        $this->assertSame(['status' => 'closed'], json_decode((string) $this->sent[1]['request']->getBody(), true));
    }

    public function test_a_409_changed_keeps_its_arabic_message_and_is_not_retried()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'changed', 'message' => 'تغيّر الجرد'], 409)]);
        [$code, $json] = $this->decoded($this->ask('submit', ['idempotency_key' => self::KEY, 'round_id' => 2, 'kind' => 'departments', 'id' => 3, 'version' => 1], $this->filler));
        $this->assertSame(409, $code);
        $this->assertSame('changed', $json['error']);
        $this->assertSame('تغيّر الجرد', $json['message']);
        $this->assertCount(2, $this->sent, 'one pass + one attempt, never a silent second try');
    }

    public function test_return_needs_a_reason_and_trims_it()
    {
        $this->useGateway([$this->pass(), $this->okWrite()]);
        $this->assertSame(422, $this->decoded($this->ask('returnCount', ['idempotency_key' => self::KEY, 'round_id' => 2, 'kind' => 'departments', 'id' => 3, 'version' => 1, 'reason' => ''], $this->manager))[0]);
        $this->ask('returnCount', ['idempotency_key' => self::KEY, 'round_id' => 2, 'kind' => 'departments', 'id' => 3, 'version' => 1, 'reason' => '  ناقص  '], $this->manager);
        $this->assertSame(['version' => 1, 'reason' => 'ناقص'], json_decode((string) $this->sent[1]['request']->getBody(), true));
        $this->assertSame('/api/v1/mobile/inventory/rounds/2/departments/3/return', $this->sent[1]['request']->getUri()->getPath());
    }

    public function test_movement_types_must_fit_their_from_and_to()
    {
        $this->useGateway([$this->pass(), $this->okWrite(['movement' => ['id' => 1]])]);
        $ok = ['idempotency_key' => self::KEY, 'type' => 'purchase', 'item_id' => 3, 'quantity' => 5, 'state' => 'good', 'moved_on' => date('Y-m-d'), 'from' => null, 'to' => 'w5', 'unit_price' => '12.50', 'notes' => null];
        $this->assertSame(201, $this->ask('movement', $ok, $this->manager)->getStatusCode());
        $sent = json_decode((string) $this->sent[1]['request']->getBody(), true);
        $this->assertSame(12.5, $sent['unit_price']);
        $this->assertNull($sent['from']);

        foreach ([['from' => 'd1'], ['type' => 'transfer'], ['type' => 'write_off', 'to' => 'd1'], ['type' => 'transfer', 'from' => 'd1', 'to' => 'd1', 'unit_price' => null], ['quantity' => 0], ['unit_price' => '1.234'], ['moved_on' => '2999-01-01']] as $change) {
            $this->assertSame(422, $this->ask('movement', $change + $ok, $this->manager)->getStatusCode(), json_encode($change));
        }
    }

    public function test_delete_sends_no_body_and_cancel_sends_an_empty_object()
    {
        $this->useGateway([$this->pass(), $this->okWrite(['deleted' => true]), $this->pass(), $this->okWrite()]);
        $this->ask('itemDelete', ['idempotency_key' => self::KEY, 'item_id' => 12], $this->manager);
        $this->assertSame('DELETE', $this->sent[1]['request']->getMethod());
        $this->assertSame('/api/v1/mobile/inventory/items/12', $this->sent[1]['request']->getUri()->getPath());
        $this->assertSame('', (string) $this->sent[1]['request']->getBody());
        $this->ask('movementCancel', ['idempotency_key' => self::KEY, 'movement_id' => 4], $this->manager);
        $this->assertSame('{}', (string) $this->sent[3]['request']->getBody());
    }

    public function test_local_settings_share_target_only_with_shared_and_prices_can_clear()
    {
        $this->useGateway([$this->pass(), $this->okWrite(), $this->pass(), $this->okWrite()]);
        $k = ['idempotency_key' => self::KEY, 'local_id' => 6];
        $this->assertSame(422, $this->ask('localSettings', $k + ['state' => 'on', 'shares_with_id' => 7], $this->manager)->getStatusCode());
        $this->assertSame(422, $this->ask('localSettings', $k + ['state' => 'shared', 'shares_with_id' => null], $this->manager)->getStatusCode());
        $this->assertSame(201, $this->ask('localSettings', $k + ['state' => 'shared', 'shares_with_id' => 7], $this->manager)->getStatusCode());
        $this->assertSame(['state' => 'shared', 'shares_with_id' => 7], json_decode((string) $this->sent[1]['request']->getBody(), true));
        // a filler (no manage_locals) cannot change it
        $this->assertSame(403, $this->ask('localSettings', $k + ['state' => 'off', 'shares_with_id' => null], $this->filler)->getStatusCode());

        $this->ask('prices', ['idempotency_key' => self::KEY, 'round_id' => 2, 'kind' => 'departments', 'id' => 3, 'prices' => [['item_id' => 1, 'unit_price' => null], ['item_id' => 2, 'unit_price' => '3.5']]], $this->manager);
        $this->assertSame(['prices' => [['item_id' => 1, 'unit_price' => null], ['item_id' => 2, 'unit_price' => 3.5]]], json_decode((string) $this->sent[3]['request']->getBody(), true));
    }

    public function test_depot_update_needs_a_real_boolean_and_manage_depots()
    {
        $this->useGateway([$this->pass(), $this->okWrite()]);
        $d = ['idempotency_key' => self::KEY, 'depot_id' => 5, 'name' => 'مستودع', 'address' => null];
        $this->assertSame(422, $this->ask('depotUpdate', $d + ['is_active' => 'maybe'], $this->manager)->getStatusCode());
        $this->assertSame(403, $this->ask('depotUpdate', $d + ['is_active' => true], $this->filler)->getStatusCode());
        $this->assertSame(201, $this->ask('depotUpdate', $d + ['is_active' => false], $this->manager)->getStatusCode());
        $this->assertSame(['name' => 'مستودع', 'address' => null, 'is_active' => false], json_decode((string) $this->sent[1]['request']->getBody(), true));
    }
}
