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

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        ConnectStaffAccess::create(['member_id' => '777000911', 'fpm_user_id' => 91, 'roles' => [], 'perms' => ['inventory' => ['view' => true, 'sees_all' => true, 'see_depots' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000912', 'fpm_user_id' => 92, 'roles' => [], 'perms' => ['inventory' => ['fill' => true]]]);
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
}
