<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectReferralsController;
use App\Support\ConnectReferrals;
use App\Support\ConnectStaffSync;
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

/** Referrals passed through from FPM Connect, view only (2026-12-07). */
class ConnectReferralsTest extends CouncilTestCase
{
    private array $sent = [];
    private int $staff;
    private int $myOnly;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('connect_staff_access')->delete();
        Cache::flush();
        ConnectStaffAccess::create(['member_id' => '777000111', 'fpm_user_id' => 5, 'roles' => [],
            'perms' => ['minutes' => [], 'referrals' => ['show' => true, 'view' => true, 'my' => true, 'create' => true, 'print' => false]]]);
        ConnectStaffAccess::create(['member_id' => '777000222', 'fpm_user_id' => 6, 'roles' => [],
            'perms' => ['minutes' => [], 'referrals' => ['my' => true]]]);
        $this->staff = $this->makeAppUser('T Referral Staff', '777000111');
        $this->myOnly = $this->makeAppUser('T Referral Mine', '777000222');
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
        return $this->signed(['token' => 'ref-tok', 'expires_in' => 900]);
    }

    private function ask(string $method, array $data, ?int $userId): array
    {
        $r = Request::create('/x', 'POST', $data);
        $r->merge(['user' => $userId === null ? null : AppUser::find($userId)]);
        $res = app(ConnectReferralsController::class)->$method($r, app(ConnectReferrals::class));
        if ($res instanceof \Symfony\Component\HttpFoundation\StreamedResponse) {
            ob_start();
            $res->sendContent();

            return [$res->getStatusCode(), ob_get_clean(), $res];
        }

        return [$res->getStatusCode(), json_decode($res->getContent(), true), $res];
    }

    private function row(array $extra = []): array
    {
        return $extra + ['id' => 4, 'referral_number' => 'R-1', 'subject' => 'موضوع', 'type' => ['id' => 1, 'name' => 'نشاط'], 'display_status' => 'completed',
            'display_status_label' => 'مكتمل', 'status_lines' => ['مكتمل'], 'created_by_name' => 'X', 'attachments_count' => 1, 'secret_field' => 'x'];
    }

    public function test_the_website_badges_are_passed_on_with_nothing_else()
    {
        $badges = [['state' => 'pending', 'stage' => 'x', 'stage_key' => 'secretariat', 'name' => 'N', 'label' => 'L (N)']];
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['data' => [$this->row(['status_badges' => $badges]), $this->row(['id' => 5])],
            'current_page' => 1, 'last_page' => 1, 'total' => 2]))]);
        [$code, $json] = $this->ask('index', ['scope' => 'my'], $this->myOnly);

        $this->assertSame(200, $code);
        $this->assertSame([['state' => 'pending', 'label' => 'L (N)']], $json['items'][0]['status_badges']);
        $this->assertNull($json['items'][1]['status_badges']);
    }

    public function test_my_list_uses_a_referrals_pass_and_drops_parameters_of_the_full_list()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode(['data' => [$this->row()], 'current_page' => 1, 'last_page' => 1, 'total' => 1,
            'filters' => ['display_statuses' => [['value' => 'all', 'label' => 'الكل', 'count' => 1]]]]))]);
        [$code, $json] = $this->ask('index', ['scope' => 'my', 'year' => 2026, 'subject' => 'x', 'member_id' => '1'], $this->myOnly);

        $this->assertSame(200, $code);
        $this->assertSame('R-1', $json['items'][0]['number']);
        $this->assertSame('الكل', $json['statuses'][0]['label']);
        $this->assertArrayNotHasKey('secret_field', $json['items'][0]);
        $this->assertSame(['member_id' => '777000222', 'ability' => 'referrals:read'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $uri = (string) $this->sent[1]['request']->getUri();
        $this->assertStringContainsString('/api/v1/mobile/referrals/my?subject=x', $uri);
        $this->assertStringNotContainsString('year', $uri);
        $this->assertStringNotContainsString('member_id', $uri);
    }

    public function test_the_full_list_the_detail_and_the_pdf_need_their_own_permission()
    {
        $this->useGateway([]);
        [$a] = $this->ask('index', ['scope' => 'all'], $this->myOnly);
        [$b] = $this->ask('detail', ['id' => 4], $this->myOnly);
        [$c] = $this->ask('file', ['id' => 4, 'kind' => 'pdf'], $this->staff);   // no print permission
        [$d] = $this->ask('index', [], null);
        [$e] = $this->ask('index', [], $this->makeAppUser('T Stranger', '777000999'));

        $this->assertSame([403, 403, 403, 403, 403], [$a, $b, $c, $d, $e]);
        $this->assertCount(0, $this->sent);
    }

    public function test_bad_input_is_refused_before_anything_is_sent()
    {
        $this->useGateway([]);
        foreach ([['per_page' => 99], ['month' => 13], ['display_status' => 'x'], ['org_scope' => 'a:1'], ['subject' => str_repeat('a', 101)]] as $bad) {
            [$code] = $this->ask('index', $bad + ['scope' => 'all'], $this->staff);
            $this->assertSame(422, $code);
        }
        [$code] = $this->ask('detail', ['id' => '4/../5'], $this->staff);
        $this->assertSame(422, $code);
        [$code] = $this->ask('file', ['id' => 4, 'kind' => 'attachment'], $this->staff);
        $this->assertSame(422, $code);
        $this->assertCount(0, $this->sent);
    }

    public function test_the_detail_shows_beirut_time_and_a_hidden_referral_is_a_404()
    {
        $this->useGateway([$this->pass(), new Response(200, [], json_encode($this->row([
            'transfers' => [['comment' => 'c', 'from_name' => 'A', 'to_name' => 'B', 'at' => '2026-12-01T10:00:00Z', 'from_user_id' => 3]],
            'approvals' => ['department' => ['status' => 'approved', 'by_name' => 'Y', 'at' => '2026-06-01T10:00:00Z'], 'parent_ep' => null, 'parent_da' => null],
            'attachments' => [['id' => 8, 'name' => 'a.pdf', 'path' => 'x']], 'can_print' => false,
        ]))), new Response(404, [], '{"error":"not_found"}')]);

        [$code, $json] = $this->ask('detail', ['id' => 4], $this->staff);
        $this->assertSame(200, $code);
        $this->assertSame('2026-12-01 12:00', $json['transfers'][0]['at']);   // winter, UTC+2
        $this->assertSame('2026-06-01 13:00', $json['approvals']['department']['at']);   // summer, UTC+3
        $this->assertArrayNotHasKey('from_user_id', $json['transfers'][0]);
        $this->assertArrayNotHasKey('path', $json['attachments'][0]);

        [$code] = $this->ask('detail', ['id' => 5], $this->staff);
        $this->assertSame(404, $code);
    }

    public function test_an_attachment_is_streamed_and_a_refusal_from_FPM_Connect_stays_a_refusal()
    {
        $this->useGateway([$this->pass(), new Response(200, ['Content-Type' => 'image/png', 'Content-Disposition' => 'inline'], 'PNG'), new Response(403, [], '{}')]);
        [$code, $body, $res] = $this->ask('file', ['id' => 4, 'kind' => 'attachment', 'attachment_id' => 8], $this->staff);
        $this->assertSame(200, $code);
        $this->assertSame('PNG', $body);
        $this->assertSame('attachment', $res->headers->get('Content-Disposition'));
        $this->assertStringContainsString('/api/v1/mobile/referrals/4/attachments/8', (string) $this->sent[1]['request']->getUri());

        [$code] = $this->ask('detail', ['id' => 4], $this->staff);
        $this->assertSame(403, $code);
    }

    public function test_the_sync_keeps_a_referrals_only_account_with_minutes_closed_and_skips_the_rest()
    {
        DB::table('connect_staff_access')->delete();
        $u = fn($id, $member, $eligible, $abilities, $refs) => ['user_id' => $id, 'member_id' => $member, 'eligible' => $eligible, 'status' => 1,
            'abilities' => $abilities, 'perms' => ['minutes' => ['show' => true], 'referrals' => $refs]];
        $users = [
            $u(1, '777000301', false, ['referrals:read'], ['my' => true]),   // referrals only
            $u(2, '777000302', false, ['referrals:read'], []),                // can sign in, nothing to show
            $u(3, '777000303', false, [], ['show' => true]),                  // blocked by FPM Connect
            $u(4, '777000304', true, ['minutes:read'], ['show' => true]),     // minutes only
        ];
        $this->useGateway([$this->signed(['users' => $users, 'ambiguous' => [], 'total' => 4, 'ambiguous_total' => 0, 'generated_at' => 'now',
            'checksum' => ConnectStaffSync::checksum($users, [])])]);

        $out = app(ConnectStaffSync::class)->run('test');

        $this->assertTrue($out['ok']);
        $this->assertSame(['777000301', '777000304'], ConnectStaffAccess::orderBy('member_id')->pluck('member_id')->all());
        $this->assertFalse(ConnectStaffAccess::visibleFor('777000301')['minutes']['view']);
        $this->assertTrue(ConnectStaffAccess::visibleFor('777000301')['referrals']['view']);
        $this->assertFalse(ConnectStaffAccess::visibleFor('777000304')['referrals']['view']);
    }

    const KEY = '3f2b8c1e-9a47-4d2b-8c11-2a9d4e5f6a7b';

    public function test_a_comment_uses_a_single_use_write_pass_a_signature_and_the_key()
    {
        $this->useGateway([$this->pass(), new Response(201, [], '{"referral_id":4,"action":"comment","replayed":false}'),
            $this->pass(), new Response(201, [], '{"replayed":true}')]);
        [$code, $json] = $this->ask('comment', ['id' => 4, 'idempotency_key' => self::KEY, 'body' => 'تعليق', 'tagged_user_ids' => [7], 'member_id' => '1'], $this->staff);

        $this->assertSame(201, $code);
        $this->assertFalse($json['replayed']);
        $this->assertSame(['member_id' => '777000111', 'ability' => 'referrals:write'], json_decode((string) $this->sent[0]['request']->getBody(), true));
        $write = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/referrals/4/comment', (string) $write->getUri());
        $this->assertSame(self::KEY, $write->getHeaderLine('Idempotency-Key'));
        $this->assertNotSame('', $write->getHeaderLine('X-Gateway-Signature'));
        $this->assertSame(['body' => 'تعليق', 'tagged_user_ids' => [7]], json_decode((string) $write->getBody(), true));

        [, $again] = $this->ask('comment', ['id' => 4, 'idempotency_key' => self::KEY, 'body' => 'تعليق', 'tagged_user_ids' => [7]], $this->staff);
        $this->assertTrue($again['replayed']);
        $this->assertCount(4, $this->sent);   // a new pass for every attempt
    }

    public function test_FPM_Connects_own_refusal_reaches_the_app_and_a_failure_does_not_leak()
    {
        $data = ['id' => 4, 'idempotency_key' => self::KEY, 'comment' => 'x', 'transfer_to' => 7];
        $this->useGateway([$this->pass(), new Response(403, [], json_encode(['error' => 'not_allowed', 'message' => '<b>الإحالة مكتملة</b>'])),
            $this->pass(), new Response(500, [], 'internal https://connect.test trace')]);
        [$code, $json] = $this->ask('transfer', $data, $this->staff);
        $this->assertSame(403, $code);
        $this->assertSame('الإحالة مكتملة', $json['message']);
        $this->assertStringEndsWith('/api/v1/mobile/referrals/4/transfer', (string) $this->sent[1]['request']->getUri());

        [$code, , $res] = $this->ask('transfer', $data, $this->staff);
        $this->assertSame(503, $code);
        $this->assertStringNotContainsString('connect.test', $res->getContent());
    }

    public function test_writes_need_view_permission_and_good_input()
    {
        $this->useGateway([]);
        [$code] = $this->ask('comment', ['id' => 4, 'idempotency_key' => self::KEY, 'body' => 'x'], $this->myOnly);
        $this->assertSame(403, $code);
        foreach ([['body' => ''], ['body' => str_repeat('a', 5001)], ['body' => 'x', 'idempotency_key' => 'abc'], ['body' => 'x', 'tagged_user_ids' => [1, 1]]] as $bad) {
            [$code] = $this->ask('comment', $bad + ['id' => 4, 'idempotency_key' => self::KEY], $this->staff);
            $this->assertSame(422, $code);
        }
        [$code] = $this->ask('transfer', ['id' => 4, 'idempotency_key' => self::KEY, 'comment' => 'x'], $this->staff);
        $this->assertSame(422, $code);
        $this->assertCount(0, $this->sent);
    }

    public function test_a_status_change_sends_only_the_fields_of_that_action()
    {
        $this->useGateway([$this->pass(), new Response(201, [], json_encode(['status' => 'x', 'message' => 'تم'])),
            $this->pass(), new Response(201, [], '{}'), $this->pass(), new Response(403, [], '{"error":"not_offered"}')]);

        [$code, $json] = $this->ask('status', ['id' => 4, 'idempotency_key' => self::KEY, 'action' => 'workflow_decline', 'reason' => 'سبب', 'member_id' => '1'], $this->staff);
        $this->assertSame(201, $code);
        $this->assertSame('تم', $json['message']);
        $write = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/referrals/4/status', (string) $write->getUri());
        $this->assertSame(['action' => 'workflow_decline', 'reason' => 'سبب'], json_decode((string) $write->getBody(), true));

        $this->ask('status', ['id' => 4, 'idempotency_key' => self::KEY, 'action' => 'secretariat_approve', 'reason' => 'ignored', 'push_to_calendar' => false], $this->staff);
        $this->assertSame(['action' => 'secretariat_approve', 'push_to_calendar' => false], json_decode((string) $this->sent[3]['request']->getBody(), true));

        [$code, $json] = $this->ask('status', ['id' => 4, 'idempotency_key' => self::KEY, 'action' => 'hold'], $this->staff);
        $this->assertSame(403, $code);
        $this->assertSame('not_offered', $json['error']);
    }

    public function test_a_wrong_status_action_or_a_decline_without_a_reason_is_refused_here()
    {
        $this->useGateway([]);
        foreach ([['action' => 'delete'], ['action' => 'workflow_decline'], ['action' => 'workflow_decline', 'reason' => str_repeat('a', 1001)], ['action' => 'hold', 'push_to_calendar' => 'maybe']] as $bad) {
            [$code] = $this->ask('status', $bad + ['id' => 4, 'idempotency_key' => self::KEY], $this->staff);
            $this->assertSame(422, $code);
        }
        [$code] = $this->ask('status', ['id' => 4, 'idempotency_key' => self::KEY, 'action' => 'hold'], $this->myOnly);
        $this->assertSame(403, $code);
        $this->assertCount(0, $this->sent);
    }

    private function askWithFile(string $method, array $data, \Illuminate\Http\UploadedFile $file = null): array
    {
        $r = Request::create('/x', 'POST', $data, [], $file ? ['file' => $file] : []);
        $r->merge(['user' => AppUser::find($this->staff)]);
        $res = app(ConnectReferralsController::class)->$method($r, app(ConnectReferrals::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_create_sends_only_known_filled_fields()
    {
        $this->useGateway([$this->pass(), new Response(201, [], json_encode(['referral_id' => 77, 'referral_number' => 'R-77', 'message' => 'تم']))]);
        [$code, $json] = $this->askWithFile('create', ['idempotency_key' => self::KEY, 'data' => json_encode([
            'referral_type_id' => '3', 'subject' => 'موضوع', 'reference' => '', 'needs_funding' => false, 'event_datetime' => '2026-12-20 18:00',
            'status' => 'completed', 'member_id' => '1',
        ])]);

        $this->assertSame(201, $code);
        $this->assertSame(77, $json['referral_id']);
        $write = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/referrals', (string) $write->getUri());
        $this->assertSame(['referral_type_id' => 3, 'subject' => 'موضوع', 'needs_funding' => false, 'event_datetime' => '2026-12-20 18:00'],
            json_decode((string) $write->getBody(), true));
    }

    public function test_a_file_goes_as_multipart_with_the_matching_signature_and_an_empty_object()
    {
        $this->useGateway([$this->pass(), new Response(201, [], '{"referral_id":4,"message":null}')]);
        $path = tempnam(sys_get_temp_dir(), 'ref');
        file_put_contents($path, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        [$code] = $this->askWithFile('attach', ['id' => 4, 'idempotency_key' => self::KEY], new \Illuminate\Http\UploadedFile($path, '..\\تقرير.pdf', 'application/pdf', null, true));

        $this->assertSame(201, $code);
        $write = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/referrals/4/attachments', (string) $write->getUri());
        $this->assertStringContainsString('multipart/form-data', $write->getHeaderLine('Content-Type'));
        $body = (string) $write->getBody();
        $this->assertStringContainsString("\r\n\r\n{}\r\n", $body);
        $this->assertStringContainsString('filename="تقرير.pdf"', $body);
        $expected = app(FpmConnectGateway::class)->sign('POST', '/api/v1/mobile/referrals/4/attachments', '', '', (int) $write->getHeaderLine('X-Gateway-Timestamp'),
            $write->getHeaderLine('X-Gateway-Nonce'), FpmConnectGateway::multipartHash('{}', file_get_contents($path)));
        $this->assertSame($expected['X-Gateway-Signature'], $write->getHeaderLine('X-Gateway-Signature'));
        unlink($path);
    }

    public function test_bad_forms_and_a_renamed_program_are_refused_here()
    {
        $this->useGateway([]);
        foreach ([[], ['referral_type_id' => 3], ['referral_type_id' => 3, 'subject' => 'x', 'contact_phone' => 'abc'], ['referral_type_id' => 3, 'subject' => 'x', 'event_datetime' => 'tomorrow']] as $bad) {
            [$code] = $this->askWithFile('create', ['idempotency_key' => self::KEY, 'data' => json_encode($bad)]);
            $this->assertSame(422, $code);
        }
        $path = tempnam(sys_get_temp_dir(), 'ref');
        file_put_contents($path, "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xff\xff\x00\x00" . str_repeat("\x00", 64));
        [$code] = $this->askWithFile('attach', ['id' => 4, 'idempotency_key' => self::KEY], new \Illuminate\Http\UploadedFile($path, 'a.pdf', null, null, true));
        $this->assertSame(422, $code);
        [$code] = $this->ask('formOptions', [], $this->myOnly);   // no create permission
        $this->assertSame(403, $code);
        $this->assertCount(0, $this->sent);
        unlink($path);
    }

    private function printer(): int
    {
        ConnectStaffAccess::create(['member_id' => '777000333', 'fpm_user_id' => 7, 'roles' => [],
            'perms' => ['minutes' => [], 'referrals' => ['show' => true, 'view' => true, 'print' => true]]]);

        return $this->makeAppUser('T Referral Printer', '777000333');
    }

    public function test_an_email_goes_with_a_one_line_subject_and_a_mail_failure_keeps_its_message()
    {
        $user = $this->printer();
        $data = ['id' => 4, 'idempotency_key' => self::KEY, 'subject' => "a\nb", 'body' => 'x', 'to' => ['one@example.com'], 'cc' => []];
        $this->useGateway([$this->pass(), new Response(201, [], json_encode(['message' => 'تم'])),
            $this->pass(), new Response(502, [], json_encode(['error' => 'mail_failed', 'message' => 'فشل']))]);

        [$code, $json] = $this->ask('email', $data, $user);
        $this->assertSame(201, $code);
        $this->assertSame('تم', $json['message']);
        $write = $this->sent[1]['request'];
        $this->assertStringEndsWith('/api/v1/mobile/referrals/4/email', (string) $write->getUri());
        $this->assertSame(['subject' => 'a b', 'to' => ['one@example.com'], 'body' => 'x'], json_decode((string) $write->getBody(), true));

        [$code, $json] = $this->ask('email', $data, $user);
        $this->assertSame(502, $code);
        $this->assertSame('فشل', $json['message']);
    }

    public function test_email_needs_print_permission_and_clean_addresses()
    {
        $user = $this->printer();
        $this->useGateway([]);
        $ok = ['id' => 4, 'idempotency_key' => self::KEY, 'subject' => 's', 'body' => 'b', 'to' => ['one@example.com']];
        [$code] = $this->ask('email', $ok, $this->staff);   // no print permission
        $this->assertSame(403, $code);
        $many = array_map(fn($i) => "a$i@example.com", range(1, 6));
        foreach ([['to' => []], ['to' => ['not-an-address']], ['to' => ['one@example.com'], 'cc' => ['ONE@example.com']], ['to' => $many, 'cc' => $many], ['subject' => '']] as $bad) {
            [$code] = $this->ask('email', array_merge($ok, $bad), $user);
            $this->assertSame(422, $code);
        }
        $this->assertCount(0, $this->sent);
    }
}
