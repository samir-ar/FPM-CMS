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

/** Meeting Minutes: edit, delete, signed copy, edit form, monthly counts (2026-12-12). */
class ConnectMinutesChangeTest extends CouncilTestCase
{
    private const KEY = '3f2b8c1a-5d4e-4f6a-9b7c-1a2b3c4d5e6f';
    private array $sent = [];
    private int $editor;
    private int $reader;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        ConnectStaffAccess::create(['member_id' => '888000311', 'fpm_user_id' => 31, 'roles' => ['DepartmentAdmin'],
            'perms' => ['minutes' => ['show' => true, 'view' => true, 'edit' => true, 'delete' => true, 'stats' => true]]]);
        ConnectStaffAccess::create(['member_id' => '888000312', 'fpm_user_id' => 32, 'roles' => [], 'perms' => ['minutes' => ['show' => true, 'view' => true]]]);
        $this->editor = $this->makeAppUser('T Me Editor', '888000311');
        $this->reader = $this->makeAppUser('T Me Reader', '888000312');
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
        return $this->signed(['token' => 'tok', 'expires_in' => 300]);
    }

    private function ask(string $method, array $data, int $userId, array $files = []): array
    {
        $r = Request::create('/x', 'POST', $data, [], $files);
        $r->merge(['user' => AppUser::find($userId)]);
        $res = app(ConnectController::class)->$method($r, app(ConnectMinutes::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    private function form(array $over = []): array
    {
        return $over + ['title' => 'عنوان', 'location' => 'مكان', 'meeting_date' => date('Y-m-d'), 'present' => [11, 12], 'excused' => [['id' => 13, 'excuse' => 'سفر']]];
    }

    public function test_flags_and_a_reader_cannot_change_anything()
    {
        $a = ConnectStaffAccess::visibleFor('888000311')['minutes'];
        $b = ConnectStaffAccess::visibleFor('888000312')['minutes'];
        $this->assertSame([true, true, true], [$a['edit'], $a['delete'], $a['stats']]);
        $this->assertSame([false, false, false], [$b['edit'], $b['delete'], $b['stats']]);

        $this->useGateway([]);
        [$c] = $this->ask('minutesUpdate', ['id' => 5, 'idempotency_key' => self::KEY, 'data' => json_encode($this->form())], $this->reader);
        [$d] = $this->ask('minutesDelete', ['id' => 5, 'idempotency_key' => self::KEY], $this->reader);
        [$e] = $this->ask('minutesStats', ['month' => 12, 'year' => 2026], $this->reader);
        $this->assertSame([403, 403, 403], [$c, $d, $e]);
        $this->assertCount(0, $this->sent);
    }

    public function test_update_is_a_put_and_keeps_agenda_and_content_when_not_sent()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 5, 'replayed' => false, 'has_file' => false], 201)]);
        [$code, $j] = $this->ask('minutesUpdate', ['id' => 5, 'idempotency_key' => self::KEY, 'data' => json_encode($this->form(['local_department_id' => 4, 'junk' => 1]))], $this->editor);

        $this->assertSame([201, 5], [$code, $j['id']]);
        $this->assertSame(['member_id' => '888000311', 'ability' => 'minutes:write'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $w = $this->sent[1]['request'];
        $this->assertSame('PUT', $w->getMethod());
        $this->assertStringEndsWith('/api/v1/mobile/minutes/5', (string) $w->getUri());
        $body = json_decode((string) $w->getBody(), true);
        $this->assertArrayNotHasKey('agenda', $body);
        $this->assertArrayNotHasKey('content', $body);
        $this->assertArrayNotHasKey('local_department_id', $body);
        $this->assertArrayNotHasKey('junk', $body);
        $this->assertSame([11, 12], $body['present']);
    }

    public function test_update_sends_agenda_when_the_user_edited_it()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 5, 'replayed' => false, 'has_file' => false], 201)]);
        $this->ask('minutesUpdate', ['id' => 5, 'idempotency_key' => self::KEY, 'data' => json_encode($this->form(['agenda' => 'جدول جديد']))], $this->editor);
        $this->assertSame('جدول جديد', json_decode((string) $this->sent[1]['request']->getBody(), true)['agenda']);
    }

    public function test_delete_and_a_locked_meeting()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 5, 'deleted' => true, 'replayed' => false]), $this->pass(), $this->signed(['error' => 'locked'], 409)]);
        [$a, $j] = $this->ask('minutesDelete', ['id' => 5, 'idempotency_key' => self::KEY], $this->editor);
        [$b, $k] = $this->ask('minutesDelete', ['id' => 6, 'idempotency_key' => '8a2f4c1e-3b5d-4e6f-8a9b-0c1d2e3f4a5b'], $this->editor);

        $this->assertSame([200, true], [$a, $j['deleted']]);
        $this->assertSame('DELETE', $this->sent[1]['request']->getMethod());
        $this->assertSame([409, 'locked'], [$b, $k['error']]);
    }

    public function test_signed_copy_is_multipart_and_limited_to_2_mb_and_the_types()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 5, 'replayed' => false, 'has_file' => true], 201)]);
        $big = UploadedFile::fake()->create('s.pdf', 3000, 'application/pdf');
        $bad = UploadedFile::fake()->create('s.docx', 10, 'application/msword');
        $none = $this->ask('minutesSigned', ['id' => 5, 'idempotency_key' => self::KEY], $this->editor)[0];
        $tooBig = $this->ask('minutesSigned', ['id' => 5, 'idempotency_key' => self::KEY], $this->editor, ['file' => $big])[0];
        $wrongType = $this->ask('minutesSigned', ['id' => 5, 'idempotency_key' => self::KEY], $this->editor, ['file' => $bad])[0];
        [$ok, $j] = $this->ask('minutesSigned', ['id' => 5, 'idempotency_key' => self::KEY], $this->editor, ['file' => UploadedFile::fake()->create('s.pdf', 100, 'application/pdf')]);

        $this->assertSame([422, 422, 422, 201, true], [$none, $tooBig, $wrongType, $ok, $j['has_file']]);
        $w = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/minutes/5/file', (string) $w->getUri());
        $this->assertStringContainsString('multipart/form-data', $w->getHeaderLine('Content-Type'));
    }

    public function test_edit_form_and_stats_come_through_in_the_app_shape()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 5, 'title' => 'ع', 'department' => ['name' => 'قسم'], 'agenda_text' => 'أ', 'content_text' => 'م',
            'rich_text' => ['agenda' => true, 'content' => false], 'present' => [11], 'excused' => [['id' => 13, 'excuse' => 'س']],
            'attendees' => [['id' => 11, 'name' => 'س', 'post' => 'ر', 'x' => 1]], 'limits' => ['signed_file_kb' => 2048]]),
            $this->signed(['month' => 12, 'year' => 2026, 'items' => [['department_name' => 'قسم', 'count' => 3, 'x' => 1]], 'total' => 3])]);
        [, $f] = $this->ask('minutesEditForm', ['id' => 5], $this->editor);
        [, $s] = $this->ask('minutesStats', ['month' => 12, 'year' => 2026], $this->editor);

        $this->assertSame([true, false, [11], 'قسم'], [$f['rich_text']['agenda'], $f['rich_text']['content'], $f['present'], $f['department']]);
        $this->assertArrayNotHasKey('x', $f['attendees'][0]);
        $this->assertSame([3, 3], [$s['total'], $s['items'][0]['count']]);
    }
}
