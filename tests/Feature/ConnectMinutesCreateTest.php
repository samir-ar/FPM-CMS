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
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** Creating Meeting Minutes from the app (2026-12-07): who may, what is sent, how it is signed, refusals. */
class ConnectMinutesCreateTest extends CouncilTestCase
{
    private const KEY = '3f2b8c1a-5d4e-4f6a-9b7c-1a2b3c4d5e6f';

    private array $sent = [];
    private int $writer;
    private int $reader;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        foreach (['888000111' => true, '888000222' => false] as $member => $create) {
            ConnectStaffAccess::create(['member_id' => (string) $member, 'fpm_user_id' => $create ? 5 : 6, 'roles' => ['DepartmentAdmin'],
                'perms' => ['minutes' => ['show' => true, 'view' => true, 'create' => $create], 'referrals' => []]]);
        }
        $this->writer = $this->makeAppUser('T Writer', '888000111');
        $this->reader = $this->makeAppUser('T Reader', '888000222');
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

    private function pass(string $token = 'write-1'): Response
    {
        $body = json_encode(['token' => $token, 'expires_in' => 300]);
        $ts = (string) time();

        return new Response(200, ['X-Gateway-Response-Timestamp' => $ts, 'X-Gateway-Response-Signature' => FpmConnectGateway::responseSignature('unit-test-key', $ts, $body)], $body);
    }

    private function form(array $over = []): array
    {
        return $over + ['title' => 'عنوان', 'location' => 'مكان', 'meeting_date' => date('Y-m-d'), 'agenda' => 'A', 'content' => 'C', 'guests' => '',
            'present' => [11, 12], 'excused' => [['id' => 13, 'excuse' => 'سفر']]];
    }

    private function create(array $data, int $userId, ?UploadedFile $file = null, string $key = self::KEY): array
    {
        $r = Request::create('/x', 'POST', ['data' => json_encode($data), 'idempotency_key' => $key], [], $file ? ['file' => $file] : []);
        $r->merge(['user' => AppUser::find($userId)]);
        $res = app(ConnectController::class)->minutesCreate($r, app(ConnectMinutes::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_a_writer_creates_with_a_fresh_write_pass_a_signature_and_the_submission_key()
    {
        $this->useGateway([$this->pass(), new Response(201, [], '{"id":123,"replayed":false,"has_file":false}')]);
        [$code, $json] = $this->create($this->form(['department_id' => 99, 'user' => 'x']), $this->writer);

        $this->assertSame(201, $code);
        $this->assertSame(123, $json['id']);
        $this->assertSame(['member_id' => '888000111', 'ability' => 'minutes:write'], json_decode((string) $this->sent[0]['request']->getBody(), true));

        $req = $this->sent[1]['request'];
        $body = (string) $req->getBody();
        $this->assertSame('Bearer write-1', $req->getHeaderLine('Authorization'));
        $this->assertSame(self::KEY, $req->getHeaderLine('Idempotency-Key'));
        $ts = $req->getHeaderLine('X-Gateway-Timestamp');
        $nonce = $req->getHeaderLine('X-Gateway-Nonce');
        $this->assertSame(hash_hmac('sha256', "POST\n/api/v1/mobile/minutes\n\n$ts\n$nonce\n" . hash('sha256', $body), 'unit-test-key'), $req->getHeaderLine('X-Gateway-Signature'));
        $this->assertSame(['local_department_id', 'title', 'location', 'meeting_date', 'agenda', 'content', 'guests', 'present', 'excused'], array_keys(json_decode($body, true)));
    }

    public function test_a_file_goes_as_multipart_with_the_documented_body_hash()
    {
        $this->useGateway([$this->pass(), new Response(201, [], '{"id":5,"replayed":false,"has_file":true}')]);
        $file = UploadedFile::fake()->createWithContent('signed.pdf', "%PDF-1.4\n%%EOF");
        [$code] = $this->create($this->form(), $this->writer, $file);

        $this->assertSame(201, $code);
        $req = $this->sent[1]['request'];
        $this->assertStringStartsWith('multipart/form-data', $req->getHeaderLine('Content-Type'));
        $multipart = (string) $req->getBody();
        $this->assertSame(1, substr_count($multipart, 'name="data"'));
        $this->assertSame(1, substr_count($multipart, 'name="file"'));
        preg_match('/name="data"\r\n(?:[^\r\n]+\r\n)*\r\n(.*?)\r\n--/s', $multipart, $m);
        $ts = $req->getHeaderLine('X-Gateway-Timestamp');
        $nonce = $req->getHeaderLine('X-Gateway-Nonce');
        $hash = hash('sha256', "multipart\n" . hash('sha256', $m[1]) . "\n" . hash('sha256', "%PDF-1.4\n%%EOF"));
        $this->assertSame(hash_hmac('sha256', "POST\n/api/v1/mobile/minutes\n\n$ts\n$nonce\n$hash", 'unit-test-key'), $req->getHeaderLine('X-Gateway-Signature'));
    }

    public function test_every_attempt_gets_a_new_write_pass()
    {
        $this->useGateway([$this->pass('a'), new Response(422, [], '{"error":"invalid_input","fields":["present"]}'),
            $this->pass('b'), new Response(201, [], '{"id":1,"replayed":false,"has_file":false}')]);

        [$code, $json] = $this->create($this->form(), $this->writer);
        $this->assertSame(422, $code);
        $this->assertSame(['present'], $json['fields']);
        $this->create($this->form(), $this->writer);
        $this->assertSame('Bearer b', $this->sent[3]['request']->getHeaderLine('Authorization'));
    }

    public function test_who_may_not_write_never_reaches_FPM_Connect()
    {
        $this->useGateway([]);
        [$code, $json] = $this->create($this->form(), $this->reader);      // can read, cannot create
        $this->assertSame(403, $code);
        $this->assertSame('no_access', $json['error']);
        $this->assertCount(0, $this->sent);
    }

    public function test_bad_forms_are_refused_before_anything_is_sent()
    {
        $this->useGateway([]);
        $bad = [['title' => ''], ['title' => str_repeat('a', 256)], ['meeting_date' => '1999-01-01'], ['meeting_date' => date('Y-m-d', strtotime('+2 years'))],
            ['present' => []], ['present' => [1, 1]], ['present' => ['x']], ['content' => str_repeat('a', 10001)]];
        foreach ($bad as $over) {
            [$code] = $this->create($this->form($over), $this->writer);
            $this->assertSame(422, $code, json_encode($over));
        }
        [$code] = $this->create($this->form(), $this->writer, null, 'not-a-uuid');
        $this->assertSame(422, $code);
        // a real uploaded file (a fake one takes its type from the name): a program renamed .pdf
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, base64_decode('TVqQAAMAAABiaW5hcnkgcHJvZ3JhbQAA'));
        [$code] = $this->create($this->form(), $this->writer, new UploadedFile($path, 'x.pdf', 'application/pdf', null, true));
        $this->assertSame(422, $code);
        $this->assertCount(0, $this->sent);
    }

    public function test_refusals_of_FPM_Connect_reach_the_app_as_short_codes()
    {
        $this->useGateway([new Response(503, [], '{"error":"writes_disabled"}')]);
        [$code, $json] = $this->create($this->form(), $this->writer);
        $this->assertSame([503, 'writes_disabled'], [$code, $json['error']]);

        foreach ([[409, 'idempotency_conflict'], [409, 'in_progress'], [429, 'too_many_attempts'], [413, 'file_too_large'], [403, 'scope_not_allowed']] as [$status, $error]) {
            $this->useGateway([$this->pass(), new Response($status, [], json_encode(['error' => $error, 'secret' => 'https://connect.test unit-test-key']))]);
            [$code, $json] = $this->create($this->form(), $this->writer);
            $this->assertSame([$status, $error], [$code, $json['error']]);
            $this->assertArrayNotHasKey('secret', $json);
        }

        $this->useGateway([$this->pass(), new Response(500, [], 'trace unit-test-key')]);
        [$code, $json] = $this->create($this->form(), $this->writer);
        $this->assertSame([503, 'unavailable'], [$code, $json['error']]);
    }

    public function test_the_form_options_are_slim_and_only_for_writers()
    {
        $options = new Response(200, [], json_encode(['mode' => 'department', 'department' => ['id' => 3, 'name' => 'D'], 'local_department' => null,
            'local_departments' => [], 'attendees' => [['id' => 11, 'name' => 'N', 'post' => 'P', 'phone' => '000']], 'limits' => ['file_kb' => 20480]]));
        $this->useGateway([$this->pass('read'), $options]);

        $ask = function (int $uid) {
            $r = Request::create('/x', 'POST');
            $r->merge(['user' => AppUser::find($uid)]);
            $res = app(ConnectController::class)->minutesFormOptions($r, app(ConnectMinutes::class));

            return [$res->getStatusCode(), json_decode($res->getContent(), true)];
        };

        [$code, $json] = $ask($this->writer);
        $this->assertSame(200, $code);
        $this->assertSame('N', $json['attendees'][0]['name']);
        $this->assertArrayNotHasKey('phone', $json['attendees'][0]);
        $this->assertSame('minutes:read', json_decode((string) $this->sent[0]['request']->getBody(), true)['ability']);

        [$code] = $ask($this->reader);
        $this->assertSame(403, $code);
    }
}
