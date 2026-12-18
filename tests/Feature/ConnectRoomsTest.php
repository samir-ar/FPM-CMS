<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectRoomsController;
use App\Support\ConnectRooms;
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

/** Room booking (حجز القاعات) (2026-12-18). */
class ConnectRoomsTest extends CouncilTestCase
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
        ConnectStaffAccess::create(['member_id' => '777000911', 'fpm_user_id' => 91, 'roles' => [], 'perms' => ['rooms' => ['view' => true, 'sees_all' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000912', 'fpm_user_id' => 92, 'roles' => [], 'perms' => ['rooms' => ['request' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000913', 'fpm_user_id' => 93, 'roles' => [], 'perms' => ['rooms' => ['view' => true, 'request' => true, 'approve_department' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000914', 'fpm_user_id' => 94, 'roles' => [], 'perms' => ['rooms' => ['view' => true, 'manage' => true, 'sees_all' => true, 'request' => true, 'book_direct' => true]]]);
        $this->filler = $this->makeAppUser('T Room Filler', '777000913');
        $this->manager = $this->makeAppUser('T Room Manager', '777000914');
        $this->viewer = $this->makeAppUser('T Room Viewer', '777000911');
        $this->none = $this->makeAppUser('T Room None', '777000912');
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
        return $this->signed(['token' => 'rooms-tok', 'expires_in' => 900]);
    }

    private function ask(string $method, array $data, ?int $userId)
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);

        return app(ConnectRoomsController::class)->$method($r, app(ConnectRooms::class));
    }

    private function decoded($res): array
    {
        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    private function okWrite(array $extra = []): Response
    {
        return $this->signed($extra + ['replayed' => false], 201);
    }

    private function bodyOf(int $i): array
    {
        return json_decode((string) $this->sent[$i]['request']->getBody(), true);
    }

    public function test_flags_need_view_and_write_needs_request_or_manage()
    {
        $v = ConnectStaffAccess::visibleFor('777000911')['rooms'];
        $this->assertTrue($v['view']);
        $this->assertTrue($v['sees_all']);
        $this->assertFalse($v['write'], 'a view-only account never asks for a write pass');
        $n = ConnectStaffAccess::visibleFor('777000912')['rooms'];
        $this->assertFalse($n['view']);
        $this->assertFalse($n['request']);
        $this->assertFalse($n['write']);
        $this->assertTrue(ConnectStaffAccess::visibleFor('777000913')['rooms']['write']);
        $this->assertFalse(ConnectStaffAccess::visibleFor('999')['rooms']['view']);
    }

    public function test_list_passes_the_answer_on_and_forwards_only_known_keys_with_the_read_pass()
    {
        $answer = ['perms' => ['view' => true], 'statuses' => ['pending' => 'بانتظار'], 'waiting' => ['head_review' => 0, 'pending' => 2], 'bookings' => [], 'page' => 1, 'pages' => 1, 'total' => 0];
        $this->useGateway([$this->pass(), $this->signed($answer)]);
        [$code, $json] = $this->decoded($this->ask('index', ['status' => 'pending', 'page' => 2, 'evil' => 'x'], $this->viewer));
        $this->assertSame(200, $code);
        $this->assertSame($answer, $json);
        $this->assertStringContainsString('rooms:read', (string) $this->sent[0]['request']->getBody());
        $req = $this->sent[1]['request'];
        $this->assertSame('/api/v1/mobile/rooms', $req->getUri()->getPath());
        parse_str($req->getUri()->getQuery(), $q);
        $this->assertSame(['status' => 'pending', 'page' => '2'], $q);
    }

    public function test_no_view_means_no_access_and_nothing_is_asked()
    {
        $this->useGateway([]);
        $this->assertSame(403, $this->decoded($this->ask('index', [], $this->none))[0]);
        $this->assertSame(403, $this->decoded($this->ask('halls', [], null))[0]);
        $this->assertCount(0, $this->sent);
    }

    public function test_read_paths_and_input_checks()
    {
        $this->useGateway([$this->pass(), $this->signed(['booking' => ['id' => 5]]), $this->signed(['rooms' => []]), $this->signed(['rooms' => []]), $this->signed(['date' => '2026-12-20'])]);
        $this->ask('detail', ['id' => 5], $this->viewer);
        $this->ask('bookingRooms', ['id' => 5], $this->viewer);
        $this->ask('schedule', ['date' => '2026-12-20'], $this->viewer);
        $this->ask('availability', ['date' => '2026-12-20', 'start' => '09:00', 'end' => '10:30', 'attendees' => 12], $this->viewer);
        $paths = array_map(fn($h) => $h['request']->getUri()->getPath(), array_slice($this->sent, 1));
        $this->assertSame(['/api/v1/mobile/rooms/bookings/5', '/api/v1/mobile/rooms/bookings/5/rooms', '/api/v1/mobile/rooms/schedule', '/api/v1/mobile/rooms/availability'], $paths);
        parse_str($this->sent[4]['request']->getUri()->getQuery(), $q);
        $this->assertSame(['date' => '2026-12-20', 'start' => '09:00', 'end' => '10:30', 'attendees' => '12'], $q);

        $before = count($this->sent);
        $this->assertSame(422, $this->ask('availability', ['date' => '2026-12-20', 'start' => '9am', 'end' => '10:30', 'attendees' => 12], $this->viewer)->getStatusCode());
        $this->assertSame(422, $this->ask('availability', ['date' => '2026-12-20', 'start' => '09:00', 'end' => '10:30', 'attendees' => 0], $this->viewer)->getStatusCode());
        $this->assertSame(422, $this->ask('detail', ['id' => '../x'], $this->viewer)->getStatusCode());
        $this->assertSame(422, $this->ask('index', ['from' => 'tomorrow'], $this->viewer)->getStatusCode());
        $this->assertCount($before, $this->sent, 'invalid input never reaches FPM Connect');
    }

    public function test_a_refusal_keeps_its_status_error_and_arabic_message()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'forbidden', 'message' => 'غير مسموح'], 403)]);
        [$code, $json] = $this->decoded($this->ask('bookingRooms', ['id' => 9], $this->viewer));
        $this->assertSame(403, $code);
        $this->assertSame('forbidden', $json['error']);
        $this->assertSame('غير مسموح', $json['message']);
    }

    public function test_request_sends_the_whole_body_with_the_write_pass_and_null_notes()
    {
        $this->useGateway([$this->pass(), $this->okWrite(['booking' => ['id' => 1, 'version' => 1]])]);
        $d = ['idempotency_key' => self::KEY, 'date' => '2026-12-22', 'start' => '10:00', 'end' => '11:30', 'attendees' => 15, 'purpose' => '  اجتماع اللجنة ', 'notes' => null];
        [$code, $json] = $this->decoded($this->ask('request', $d, $this->filler));
        $this->assertSame(201, $code);
        $this->assertSame(1, $json['booking']['id']);
        $this->assertStringContainsString('rooms:write', (string) $this->sent[0]['request']->getBody());
        $req = $this->sent[1]['request'];
        $this->assertSame('POST', $req->getMethod());
        $this->assertSame('/api/v1/mobile/rooms/bookings', $req->getUri()->getPath());
        $this->assertSame('', $req->getUri()->getQuery());
        $this->assertSame(self::KEY, $req->getHeaderLine('Idempotency-Key'));
        $this->assertSame(['date' => '2026-12-22', 'start' => '10:00', 'end' => '11:30', 'attendees' => 15, 'purpose' => 'اجتماع اللجنة', 'notes' => null], $this->bodyOf(1));
    }

    public function test_request_refuses_bad_values_before_asking_anyone()
    {
        $this->useGateway([]);
        $ok = ['idempotency_key' => self::KEY, 'date' => '2026-12-22', 'start' => '10:00', 'end' => '11:30', 'attendees' => 15, 'purpose' => 'x', 'notes' => null];
        foreach ([['attendees' => 0], ['attendees' => 1001], ['attendees' => 2.5], ['start' => '25:00'], ['date' => '22/12/2026'], ['purpose' => ''], ['purpose' => str_repeat('a', 256)], ['idempotency_key' => 'nope']] as $c) {
            $this->assertSame(422, $this->ask('request', $c + $ok, $this->filler)->getStatusCode(), json_encode($c));
        }
        $bad = $ok;
        unset($bad['notes']);
        $this->assertSame(422, $this->ask('request', $bad, $this->filler)->getStatusCode(), 'null notes must be explicit');
        $this->assertCount(0, $this->sent);
    }

    public function test_a_view_only_account_never_gets_a_write_pass()
    {
        $this->useGateway([]);
        $this->assertSame(403, $this->ask('cancel', ['idempotency_key' => self::KEY, 'id' => 1, 'version' => 1, 'reason' => null], $this->viewer)->getStatusCode());
        $this->assertCount(0, $this->sent);
    }

    public function test_secretariat_actions_are_closed_to_a_department_and_open_to_a_manager()
    {
        $this->useGateway([]);
        $a = ['idempotency_key' => self::KEY, 'id' => 4, 'version' => 2];
        $this->assertSame(403, $this->ask('approve', $a + ['room_id' => 3], $this->filler)->getStatusCode());
        $this->assertSame(403, $this->ask('decline', $a + ['reason' => 'x'], $this->filler)->getStatusCode());
        $this->assertSame(403, $this->ask('reassign', $a + ['room_id' => 3], $this->filler)->getStatusCode());
        $this->assertSame(403, $this->ask('hallCreate', ['idempotency_key' => self::KEY, 'name' => 'x', 'location' => null, 'capacity' => 10, 'notes' => null], $this->filler)->getStatusCode());
        $this->assertCount(0, $this->sent);

        $this->useGateway([$this->pass(), $this->okWrite(['booking' => ['id' => 4]])]);
        $this->assertSame(201, $this->ask('approve', $a + ['room_id' => 3], $this->manager)->getStatusCode());
        $this->assertSame('/api/v1/mobile/rooms/bookings/4/approve', $this->sent[1]['request']->getUri()->getPath());
        $this->assertSame(['version' => 2, 'room_id' => 3], $this->bodyOf(1));
    }

    public function test_head_actions_need_approve_department()
    {
        $this->useGateway([]);
        $a = ['idempotency_key' => self::KEY, 'id' => 4, 'version' => 1];
        $this->assertSame(403, $this->ask('headApprove', $a, $this->manager)->getStatusCode());
        $this->assertCount(0, $this->sent);
        $this->useGateway([$this->pass(), $this->okWrite(), $this->pass(), $this->okWrite()]);
        $this->assertSame(201, $this->ask('headApprove', $a, $this->filler)->getStatusCode());
        $this->assertSame(['version' => 1], $this->bodyOf(1));
        $this->assertSame(422, $this->ask('headDecline', $a + ['reason' => ''], $this->filler)->getStatusCode());
        $this->assertSame(201, $this->ask('headDecline', $a + ['reason' => ' لا مجال '], $this->filler)->getStatusCode());
        $this->assertSame(['version' => 1, 'reason' => 'لا مجال'], $this->bodyOf(3));
        $this->assertSame('/api/v1/mobile/rooms/bookings/4/head-decline', $this->sent[3]['request']->getUri()->getPath());
    }

    public function test_cancel_reason_may_be_null_but_must_be_present()
    {
        $this->useGateway([$this->pass(), $this->okWrite()]);
        $a = ['idempotency_key' => self::KEY, 'id' => 4, 'version' => 3];
        $this->assertSame(422, $this->ask('cancel', $a, $this->filler)->getStatusCode());
        $this->assertSame(201, $this->ask('cancel', $a + ['reason' => null], $this->filler)->getStatusCode());
        $this->assertSame(['version' => 3, 'reason' => null], $this->bodyOf(1));
    }

    public function test_a_409_changed_keeps_its_message_and_is_not_retried()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'changed', 'message' => 'تغيّر الطلب'], 409)]);
        [$code, $json] = $this->decoded($this->ask('cancel', ['idempotency_key' => self::KEY, 'id' => 4, 'version' => 1, 'reason' => null], $this->filler));
        $this->assertSame(409, $code);
        $this->assertSame('changed', $json['error']);
        $this->assertSame('تغيّر الطلب', $json['message']);
        $this->assertCount(2, $this->sent, 'one pass + one attempt, never a silent second try');
    }

    public function test_halls_create_and_update_bodies()
    {
        $this->useGateway([$this->pass(), $this->okWrite(['room' => ['id' => 8]]), $this->pass(), $this->okWrite(['room' => ['id' => 8]])]);
        $this->assertSame(201, $this->ask('hallCreate', ['idempotency_key' => self::KEY, 'name' => ' قاعة ١ ', 'location' => null, 'capacity' => 20, 'notes' => 'مكيّفة'], $this->manager)->getStatusCode());
        $this->assertSame(['name' => 'قاعة ١', 'location' => null, 'capacity' => 20, 'notes' => 'مكيّفة'], $this->bodyOf(1));
        $this->assertSame(422, $this->ask('hallUpdate', ['idempotency_key' => self::KEY, 'id' => 8, 'name' => 'x', 'location' => null, 'capacity' => 20, 'notes' => null, 'is_active' => 'maybe'], $this->manager)->getStatusCode());
        $this->assertSame(201, $this->ask('hallUpdate', ['idempotency_key' => self::KEY, 'id' => 8, 'name' => 'x', 'location' => 'الطابق 2', 'capacity' => 25, 'notes' => null, 'is_active' => false], $this->manager)->getStatusCode());
        $req = $this->sent[3]['request'];
        $this->assertSame('PUT', $req->getMethod());
        $this->assertSame('/api/v1/mobile/rooms/halls/8', $req->getUri()->getPath());
        $this->assertSame(['name' => 'x', 'location' => 'الطابق 2', 'capacity' => 25, 'notes' => null, 'is_active' => false], $this->bodyOf(3));
    }

    public function test_direct_booking_and_departments_are_for_book_direct_accounts_only()
    {
        $d = ['idempotency_key' => self::KEY, 'date' => '2026-12-22', 'start' => '10:00', 'end' => '11:30', 'attendees' => 15, 'purpose' => ' اجتماع ', 'notes' => null, 'department_id' => 7, 'room_id' => 3];
        $this->useGateway([]);
        $this->assertSame(403, $this->ask('bookDirect', $d, $this->filler)->getStatusCode()); // a department account
        $this->assertSame(403, $this->ask('departments', [], $this->filler)->getStatusCode());
        $this->assertCount(0, $this->sent);

        $this->useGateway([$this->pass(), $this->okWrite(['booking' => ['id' => 9, 'status' => 'approved']])]);
        [$code, $json] = $this->decoded($this->ask('bookDirect', $d, $this->manager));
        $this->assertSame(201, $code);
        $this->assertSame('approved', $json['booking']['status']);
        $req = $this->sent[1]['request'];
        $this->assertSame('/api/v1/mobile/rooms/bookings/direct', $req->getUri()->getPath());
        $this->assertSame(self::KEY, $req->getHeaderLine('Idempotency-Key'));
        $this->assertSame(['date' => '2026-12-22', 'start' => '10:00', 'end' => '11:30', 'attendees' => 15, 'purpose' => 'اجتماع', 'notes' => null, 'department_id' => 7, 'room_id' => 3], $this->bodyOf(1));

        $this->useGateway([]);
        $bad = $this->ask('bookDirect', ['room_id' => 'x'] + $d, $this->manager);
        $this->assertSame(422, $bad->getStatusCode());
        $this->assertCount(0, $this->sent);

        $this->useGateway([$this->pass(), $this->signed(['own_department_id' => 7, 'departments' => [['id' => 7, 'name' => 'x']]])]);
        [$code, $json] = $this->decoded($this->ask('departments', [], $this->manager));
        $this->assertSame(200, $code);
        $this->assertSame(7, $json['own_department_id']);
        $this->assertSame('/api/v1/mobile/rooms/departments', $this->sent[1]['request']->getUri()->getPath());
        $this->assertStringContainsString('rooms:read', (string) $this->sent[0]['request']->getBody());
    }
}
