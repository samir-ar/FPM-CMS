<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectController;
use App\Support\ConnectMinutes;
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

/** Meeting Minutes passed through from FPM Connect (2026-12-07): access check, pass handling, slim answers, fail closed. */
class ConnectMinutesTest extends CouncilTestCase
{
    private array $sent = [];
    private int $memberUser;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        ConnectStaffAccess::create(['member_id' => '777000111', 'fpm_user_id' => 5, 'roles' => ['DepartmentAdmin'],
            'perms' => ['minutes' => ['show' => true, 'view' => true, 'create' => false, 'edit' => false, 'delete' => false, 'print' => true], 'referrals' => []]]);
        ConnectStaffAccess::create(['member_id' => '777000222', 'fpm_user_id' => 6, 'roles' => ['EventPlanner'],
            'perms' => ['minutes' => ['show' => false, 'view' => false], 'referrals' => ['show' => true]]]);
        $this->memberUser = $this->makeAppUser('T Minutes Staff', '777000111');
    }

    protected function tearDown(): void
    {
        DB::table('connect_staff_access')->delete();
        parent::tearDown();
    }

    private function useGateway(array $responses): void
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));
        app()->instance(FpmConnectGateway::class, new FpmConnectGateway(new Client(['handler' => $stack, 'http_errors' => false]), 'https://connect.test', 'unit-test-key'));
    }

    private function signed(array $json, int $status = 200): Response
    {
        $body = json_encode($json);
        $ts = (string) time();

        return new Response($status, ['X-Gateway-Response-Timestamp' => $ts, 'X-Gateway-Response-Signature' => FpmConnectGateway::responseSignature('unit-test-key', $ts, $body)], $body);
    }

    private function pass(string $token = 'tok-1'): Response
    {
        return $this->signed(['token' => $token, 'token_type' => 'Bearer', 'expires_in' => 900, 'user_id' => 5]);
    }

    private function ask(string $method, array $data = [], ?int $userId = null): array
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);
        $res = app(ConnectController::class)->$method($r, app(ConnectMinutes::class));
        $content = $res instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $this->streamed($res) : $res->getContent();

        return [$res->getStatusCode(), json_decode($content, true) ?? $content, $res];
    }

    private function streamed($res): string
    {
        ob_start();
        $res->sendContent();

        return ob_get_clean();
    }

    private function list(): Response
    {
        return new Response(200, [], json_encode([
            'requires_org_view' => false, 'current_page' => 1, 'per_page' => 20, 'total' => 1, 'last_page' => 1,
            'data' => [['id' => 9, 'title' => 'اجتماع', 'location' => 'المركز', 'meeting_date' => '2026-12-01', 'department' => ['id' => 3, 'name' => 'لجنة'], 'local_department' => null, 'has_file' => true, 'created_by_name' => 'X']],
        ]));
    }

    public function test_a_member_with_access_gets_a_slim_list_through_a_pass()
    {
        $this->useGateway([$this->pass(), $this->list()]);
        [$code, $json] = $this->ask('minutes', ['page' => 1, 'search' => 'اجتماع'], $this->memberUser);

        $this->assertSame(200, $code);
        $this->assertSame('اجتماع', $json['items'][0]['title']);
        $this->assertSame('لجنة', $json['items'][0]['department']);
        $this->assertArrayNotHasKey('created_by_name', $json['items'][0]);   // slim: only what the screen needs

        $mint = $this->sent[0]['request'];
        $this->assertSame('POST', $mint->getMethod());
        $this->assertStringEndsWith('/api/v1/gateway/token', (string) $mint->getUri());
        $this->assertSame(['member_id' => '777000111', 'ability' => 'minutes:read'], json_decode((string) $mint->getBody(), true));
        $this->assertNotSame('', $mint->getHeaderLine('X-Gateway-Signature'));

        $call = $this->sent[1]['request'];
        $this->assertSame('Bearer tok-1', $call->getHeaderLine('Authorization'));
        $this->assertStringContainsString('/api/v1/mobile/minutes', (string) $call->getUri());
        $this->assertStringContainsString('title=', (string) $call->getUri());
    }

    public function test_the_pass_is_kept_for_the_next_request_and_not_stored_in_clear()
    {
        $this->useGateway([$this->pass(), $this->list(), $this->list()]);
        $this->ask('minutes', [], $this->memberUser);
        $this->ask('minutes', [], $this->memberUser);

        $this->assertCount(3, $this->sent);   // one mint, two calls
        $this->assertStringNotContainsString('tok-1', json_encode(Cache::get('connect_pass_' . hash('sha256', '777000111'))));
    }

    public function test_a_dead_pass_is_replaced_once()
    {
        $this->useGateway([$this->pass('old'), new Response(401, [], '{"error":"unauthorized"}'), $this->pass('new'), $this->list()]);
        [$code] = $this->ask('minutes', [], $this->memberUser);

        $this->assertSame(200, $code);
        $this->assertSame('Bearer new', $this->sent[3]['request']->getHeaderLine('Authorization'));
    }

    public function test_a_second_401_gives_no_access_not_a_loop()
    {
        $this->useGateway([$this->pass('a'), new Response(401, [], '{}'), $this->pass('b'), new Response(401, [], '{}')]);
        [$code] = $this->ask('minutes', [], $this->memberUser);
        $this->assertSame(403, $code);
        $this->assertCount(4, $this->sent);
    }

    public function test_no_row_a_row_without_minutes_a_guest_and_an_unknown_member_get_403_and_FPM_Connect_is_not_called()
    {
        $this->useGateway([]);
        $other = $this->makeAppUser('T Planner', '777000222');
        $stranger = $this->makeAppUser('T Stranger', '777000999');

        foreach ([$other, $stranger, null] as $uid) {
            [$code, $json] = $this->ask('minutes', [], $uid);
            $this->assertSame(403, $code);
            $this->assertSame('no_access', $json['error']);
        }
        $this->assertCount(0, $this->sent);
    }

    public function test_the_app_cannot_choose_another_member_id()
    {
        $this->useGateway([$this->pass(), $this->list()]);
        $this->ask('minutes', ['member_id' => '777000222'], $this->memberUser);

        $this->assertSame('777000111', json_decode((string) $this->sent[0]['request']->getBody(), true)['member_id']);
    }

    public function test_bad_input_is_refused_before_anything_is_sent()
    {
        $this->useGateway([]);
        foreach ([['per_page' => 999], ['page' => 0], ['org_view' => '../x'], ['org_scope' => 'department:1;drop'], ['start_date' => 'tomorrow'], ['search' => str_repeat('a', 101)]] as $bad) {
            [$code] = $this->ask('minutes', $bad, $this->memberUser);
            $this->assertSame(422, $code);
        }
        [$code] = $this->ask('minutesDetail', ['id' => '1 OR 1=1'], $this->memberUser);
        $this->assertSame(422, $code);
        [$code] = $this->ask('minutesFile', ['id' => 1, 'kind' => '../../etc/passwd'], $this->memberUser);
        $this->assertSame(422, $code);
        $this->assertCount(0, $this->sent);
    }

    public function test_when_FPM_Connect_refuses_the_pass_or_is_down_the_app_gets_a_plain_answer()
    {
        $this->useGateway([$this->signed(['error' => 'no_access', 'reason' => 'inactive'], 403)]);
        [$code, $json] = $this->ask('minutes', [], $this->memberUser);
        $this->assertSame(403, $code);
        $this->assertSame('no_access', $json['error']);

        Cache::flush();
        $this->useGateway([new Response(500, [], 'secret internal trace https://connect.test/x unit-test-key')]);
        [$code, $json, $res] = $this->ask('minutes', [], $this->memberUser);
        $this->assertSame(503, $code);
        $this->assertStringNotContainsString('connect.test', $res->getContent());
        $this->assertStringNotContainsString('unit-test-key', $res->getContent());
    }

    public function test_the_detail_has_names_only_and_a_hidden_meeting_is_a_404()
    {
        $detail = new Response(200, [], json_encode([
            'id' => 9, 'title' => 'T', 'location' => 'L', 'meeting_date' => '2026-12-01', 'department' => ['id' => 3, 'name' => 'D'], 'local_department' => null,
            'created_by_name' => 'X', 'agenda_text' => 'A', 'content_text' => 'C', 'guests' => 'G',
            'present' => [['name' => 'P1', 'post' => 'post', 'phone' => '0000', 'member_id' => '1']], 'excused' => [['name' => 'E1', 'post' => null, 'excuse' => 'x']], 'absent' => [],
            'has_file' => true, 'can_print' => true,
        ]));
        $this->useGateway([$this->pass(), $detail, new Response(404, [], '{"error":"not_found"}')]);

        [$code, $json] = $this->ask('minutesDetail', ['id' => 9], $this->memberUser);
        $this->assertSame(200, $code);
        $this->assertSame('P1', $json['present'][0]['name']);
        $this->assertArrayNotHasKey('phone', $json['present'][0]);
        $this->assertArrayNotHasKey('member_id', $json['present'][0]);
        $this->assertTrue($json['has_signed_file']);

        [$code2, $j2] = $this->ask('minutesDetail', ['id' => 10], $this->memberUser);
        $this->assertSame(404, $code2);
        $this->assertSame('not_found', $j2['error']);
    }

    public function test_the_file_is_streamed_with_safe_headers()
    {
        $file = new Response(200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="m.pdf"'], '%PDF-1.4 sample');
        $this->useGateway([$this->pass(), $file]);
        [$code, $body, $res] = $this->ask('minutesFile', ['id' => 9, 'kind' => 'file'], $this->memberUser);

        $this->assertSame(200, $code);
        $this->assertSame('%PDF-1.4 sample', $body);
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertStringContainsString('/api/v1/mobile/minutes/9/file', (string) $this->sent[1]['request']->getUri());
    }
}
