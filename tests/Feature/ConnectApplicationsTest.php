<?php

namespace Tests\Feature;

use App\ConnectStaffAccess;
use App\Http\Controllers\Api\V2\ConnectApplicationsController;
use App\Support\ConnectApplications;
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

/** Personal-info forms, read side (Round 4 part 1, 2026-12-13). */
class ConnectApplicationsTest extends CouncilTestCase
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
        ConnectStaffAccess::create(['member_id' => '777000811', 'fpm_user_id' => 81, 'roles' => [], 'perms' => ['applications' => ['view' => true, 'create' => true, 'sees_all' => true, 'review_hr' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000812', 'fpm_user_id' => 82, 'roles' => [], 'perms' => ['applications' => ['view' => true]]]);
        ConnectStaffAccess::create(['member_id' => '777000813', 'fpm_user_id' => 83, 'roles' => [], 'perms' => ['applications' => ['create' => true]]]);
        $this->admin = $this->makeAppUser('T Cw Admin', '777000811');
        $this->reader = $this->makeAppUser('T Cw Reader', '777000812');
        $this->none = $this->makeAppUser('T Cw None', '777000813');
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
        $res = app(ConnectApplicationsController::class)->$method($r, app(ConnectApplications::class));

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    public function test_flags_follow_the_applications_block_and_need_view()
    {
        $a = ConnectStaffAccess::visibleFor('777000811')['applications'];
        $b = ConnectStaffAccess::visibleFor('777000812')['applications'];
        $c = ConnectStaffAccess::visibleFor('777000813')['applications'];
        $this->assertSame([true, true, true, true, false], [$a['view'], $a['create'], $a['sees_all'], $a['review_hr'], $a['review_jc']]);
        $this->assertSame([true, false, false], [$b['view'], $b['create'], $b['sees_all']]);
        $this->assertSame([false, false], [$c['view'], $c['create']]);   // create without view = closed
    }

    public function test_no_flag_means_no_call_to_fpm_connect_and_lookup_needs_create()
    {
        $this->useGateway([]);
        $codes = [$this->ask('index', [], $this->none)[0], $this->ask('detail', ['id' => 3], $this->none)[0],
            $this->ask('lookup', ['member_id' => '123'], $this->reader)[0], $this->ask('file', ['id' => 3, 'kind' => 'photo'], $this->none)[0]];
        $this->assertSame([403, 403, 403, 403], $codes);
        $this->assertCount(0, $this->sent);
    }

    public function test_list_keeps_known_keys_only_and_flattens_created_by()
    {
        $this->useGateway([$this->pass(), $this->signed(['can_create' => true, 'page' => 1, 'per_page' => 20, 'last_page' => 1, 'total' => 1, 'rows' => [[
            'id' => 5, 'file_number' => 'A-5', 'member_id' => '1', 'full_name' => 'فلان', 'position_applied' => 'منسق', 'concerned_label' => 'عكار', 'application_date' => '2026-12-01',
            'created_by' => ['id' => 2, 'name' => 'منشئ'], 'hr_decision' => 'موافقة', 'jc_decision' => null, 'secret' => 'x', 'actions' => ['edit_main' => true, 'pdf' => true, 'delete' => true]]]])]);
        [$code, $j] = $this->ask('index', ['q' => 'فلان', 'page' => 1, 'junk' => 'x'], $this->admin);
        $this->assertSame(200, $code);
        $this->assertStringContainsString('page=1', (string) $this->sent[1]['request']->getUri());
        $this->assertStringNotContainsString('junk', (string) $this->sent[1]['request']->getUri());
        $r = $j['data'][0];
        $this->assertSame('منشئ', $r['created_by']);
        $this->assertArrayNotHasKey('secret', $r);
        $this->assertSame(['edit_main' => true, 'review_hr' => false, 'review_jc' => false, 'pdf' => true], $r['actions']);
        $this->assertTrue($j['can_create']);
        [$bad] = $this->ask('index', ['q' => str_repeat('x', 101)], $this->admin);
        $this->assertSame(422, $bad);
    }

    public function test_lookup_sends_only_the_member_id_and_handles_every_answer()
    {
        $this->useGateway([$this->pass(), $this->signed(['status' => 'new', 'existing_id' => null, 'draft' => ['member_id' => '55', 'fields' => ['full_name' => 'س'], 'locked' => ['full_name'], 'rows' => []]]),
            $this->signed(['status' => 'existing', 'existing_id' => 9, 'draft' => null]), $this->signed(['status' => 'existing_hidden', 'existing_id' => null, 'draft' => null]),
            $this->signed(['error' => 'member_not_found'], 404)]);
        [$c1, $j1] = $this->ask('lookup', ['member_id' => '55'], $this->admin);
        [, $j2] = $this->ask('lookup', ['member_id' => '56'], $this->admin);
        [, $j3] = $this->ask('lookup', ['member_id' => '57'], $this->admin);
        [$c4, $j4] = $this->ask('lookup', ['member_id' => '58'], $this->admin);
        $this->assertSame(['member_id' => '55'], json_decode((string) $this->sent[1]['request']->getBody(), true));
        $this->assertSame([200, 'new', ['full_name']], [$c1, $j1['status'], $j1['draft']['locked']]);
        $this->assertSame([9, null], [$j2['existing_id'], $j2['draft']]);
        $this->assertSame('existing_hidden', $j3['status']);
        $this->assertSame([404, 'member_not_found'], [$c4, $j4['error']]);
        [$bad] = $this->ask('lookup', ['member_id' => 'a b;c'], $this->admin);
        $this->assertSame(422, $bad);
    }

    public function test_form_options_detail_and_not_found()
    {
        $this->useGateway([$this->pass(), $this->signed(['concerned' => [['value' => 'd-3', 'label' => 'عكار', 'group' => 'g', 'hint' => '']], 'languages' => [['value' => 'ar', 'label' => 'عربي']], 'interests' => [], 'decisions' => ['موافقة'],
            'scalar_fields' => [], 'sections' => [['key' => 'edu', 'title' => 'ت', 'hint' => '', 'columns' => [['name' => 'a', 'label' => 'A', 'type' => 'text']]]], 'layout' => [['type' => 'fields', 'part' => 1, 'title' => 'ت', 'fields' => [['name' => 'full_name', 'label' => 'الاسم', 'type' => 'text']]]], 'limits' => ['photo_kb' => 5000], 'junk' => 'x']),
            $this->signed(['id' => 9, 'file_number' => 'F9', 'member_id' => '1', 'application_date' => '2026-12-01', 'position_applied' => 'م', 'concerned' => ['value' => 'd-3', 'label' => 'عكار'], 'created_by' => ['id' => 2, 'name' => 'س'],
                'fields' => ['full_name' => 'فلان'], 'locked' => ['full_name'], 'rows' => ['edu' => [['payload' => ['a' => 'x'], 'locked' => []]]], 'languages' => ['ar'], 'interests' => [], 'hr_review' => ['decision' => 'موافقة'], 'jc_review' => null,
                'files' => ['photo' => true, 'id_card' => false], 'actions' => ['edit_main' => false, 'pdf' => true], 'password' => 'no']),
            $this->signed(['error' => 'not_found'], 404)]);
        [$c1, $j1] = $this->ask('formOptions', [], $this->reader);
        $this->assertSame(200, $c1);
        $this->assertArrayNotHasKey('junk', $j1);
        $this->assertSame('d-3', $j1['concerned'][0]['value']);
        $this->assertSame('full_name', $j1['layout'][0]['fields'][0]['name']);
        [$c2, $j2] = $this->ask('detail', ['id' => 9], $this->reader);
        $this->assertSame([200, 'فلان', true], [$c2, $j2['fields']['full_name'], $j2['files']['photo']]);
        $this->assertArrayNotHasKey('password', $j2);
        $this->assertSame(['edit_main' => false, 'review_hr' => false, 'review_jc' => false, 'pdf' => true], $j2['actions']);
        $this->assertSame('x', $j2['rows']['edu'][0]['payload']['a']);
        [$c3] = $this->ask('detail', ['id' => 10], $this->reader);
        $this->assertSame(404, $c3);
    }

    public function test_files_stream_with_a_download_header_and_unknown_kinds_are_refused()
    {
        $this->useGateway([$this->pass(), new Response(200, ['Content-Type' => 'image/png'], 'PNGBYTES'), new Response(404, [], '{}')]);
        $r = Request::create('/x', 'POST', ['id' => 9, 'kind' => 'photo']);
        $r->merge(['user' => AppUser::find($this->reader)]);
        $res = app(ConnectApplicationsController::class)->file($r, app(ConnectApplications::class));
        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame('image/png', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
        $this->assertStringEndsWith('/applications/9/files/photo', (string) $this->sent[1]['request']->getUri());
        [$c] = $this->ask('file', ['id' => 9, 'kind' => 'pdf'], $this->reader);
        $this->assertSame(404, $c);
        $this->assertStringEndsWith('/applications/9/pdf', (string) $this->sent[2]['request']->getUri());
        [$bad] = $this->ask('file', ['id' => 9, 'kind' => '../etc'], $this->reader);
        $this->assertSame(422, $bad);
    }

    // ---- writes (Round 4 part 2) ----

    private function form(array $over = []): array
    {
        return $over + ['idempotency_key' => self::KEY, 'member_id' => '55', 'application_date' => '2026-12-01', 'position_applied' => 'منسق', 'concerned' => 'd-3',
            'fields' => ['full_name' => 'فلان', 'email' => null], 'rows' => ['edu' => [['school' => 'ث', 'from_api' => true]]], 'languages' => ['ar'], 'interests' => []];
    }

    public function test_create_sends_the_whole_form_json_and_keeps_the_register_flag()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'file_number' => 'F9', 'replayed' => false], 201)]);
        [$code, $j] = $this->ask('create', $this->form(['junk' => 'x']), $this->admin);
        $this->assertSame([201, 9, 'F9'], [$code, $j['id'], $j['file_number']]);
        $this->assertSame('applications:write', json_decode((string) $this->sent[0]['request']->getBody(), true)['ability']);
    }

    public function test_the_write_is_a_post_with_every_key_and_no_unknown_keys()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'file_number' => 'F9', 'replayed' => false], 201)]);
        $this->ask('create', $this->form(['junk' => 'x']), $this->admin);
        $w = $this->sent[1]['request'];
        $this->assertSame('POST', $w->getMethod());
        $this->assertStringEndsWith('/api/v1/mobile/applications', (string) $w->getUri());
        $b = json_decode((string) $w->getBody(), true);
        $this->assertSame(['member_id', 'application_date', 'position_applied', 'concerned', 'fields', 'rows', 'languages', 'interests'], array_keys($b));
        $this->assertTrue($b['rows']['edu'][0]['from_api']);
    }

    public function test_edit_is_a_put_without_member_id_and_empty_parts_stay_objects()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'file_number' => 'F9', 'replayed' => true], 201)]);
        [$code, $j] = $this->ask('edit', $this->form(['id' => 9, 'fields' => [], 'rows' => []]), $this->reader);
        $this->assertSame([201, true], [$code, $j['replayed']]);
        $w = $this->sent[1]['request'];
        $this->assertSame('PUT', $w->getMethod());
        $this->assertStringEndsWith('/api/v1/mobile/applications/9', (string) $w->getUri());
        $this->assertStringContainsString('"fields":{}', (string) $w->getBody());
        $this->assertStringNotContainsString('member_id', (string) $w->getBody());
    }

    public function test_a_missing_part_is_refused_here_and_create_needs_the_create_flag()
    {
        $this->useGateway([]);
        $bad = $this->form();
        unset($bad['rows']);
        [$c1, $j1] = $this->ask('create', $bad, $this->admin);
        [$c2] = $this->ask('create', $this->form(), $this->reader);
        [$c3] = $this->ask('create', $this->form(['concerned' => 'x;1']), $this->admin);
        $this->assertSame([422, 403, 422], [$c1, $c2, $c3]);
        $this->assertContains('rows', $j1['fields']);
        $this->assertCount(0, $this->sent);
    }

    public function test_already_exists_hands_back_the_existing_id()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'already_exists', 'existing_id' => 4], 409), $this->pass(), $this->signed(['error' => 'already_exists', 'existing_id' => null], 409)]);
        [$c, $j] = $this->ask('create', $this->form(), $this->admin);
        $this->assertSame([409, 'already_exists', 4], [$c, $j['error'], $j['existing_id']]);
        [, $j2] = $this->ask('create', $this->form(), $this->admin);
        $this->assertNull($j2['existing_id']);
    }

    public function test_field_errors_pass_through_with_their_names()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'invalid_input', 'fields' => ['fields.email', 'rows.work']], 422)]);
        [$c, $j] = $this->ask('edit', $this->form(['id' => 9]), $this->admin);
        $this->assertSame([422, ['fields.email', 'rows.work']], [$c, $j['fields']]);
    }

    public function test_a_file_goes_as_multipart_to_its_kind_and_a_bad_kind_is_refused()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'kind' => 'photo', 'replayed' => false, 'has_file' => true], 201)]);
        $path = tempnam(sys_get_temp_dir(), 'ap');
        file_put_contents($path, "\x89PNG\r\n\x1a\n" . str_repeat('a', 200));
        $r = Request::create('/x', 'POST', ['id' => 9, 'kind' => 'photo', 'idempotency_key' => self::KEY, 'file_name' => 'me.png'], [], ['file' => new \Illuminate\Http\UploadedFile($path, 'me.png', 'image/png', null, true)]);
        $r->merge(['user' => AppUser::find($this->admin)]);
        $res = app(ConnectApplicationsController::class)->uploadFile($r, app(ConnectApplications::class));
        $this->assertSame(201, $res->getStatusCode());
        $w = $this->sent[1]['request'];
        $this->assertStringEndsWith('/applications/9/files/photo', (string) $w->getUri());
        $this->assertStringContainsString('multipart/form-data', $w->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('filename="file.png"', (string) $w->getBody());
        [$bad] = $this->ask('uploadFile', ['id' => 9, 'kind' => 'hr-signature', 'idempotency_key' => self::KEY], $this->admin);
        $this->assertSame(422, $bad);
        unlink($path);
    }

    public function test_the_signature_can_be_cleared_with_a_delete()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'kind' => 'signature', 'replayed' => false, 'has_file' => false], 201)]);
        [$c, $j] = $this->ask('clearSignature', ['id' => 9, 'idempotency_key' => self::KEY], $this->admin);
        $this->assertSame([201, false], [$c, $j['has_file']]);
        $this->assertSame('DELETE', $this->sent[1]['request']->getMethod());
        $this->assertStringEndsWith('/applications/9/files/signature', (string) $this->sent[1]['request']->getUri());
    }

    // ---- reviews (Round 4 part 3) ----

    public function test_a_review_is_a_put_with_all_five_values_and_needs_that_review_right()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'review' => 'hr', 'replayed' => false, 'hr_review' => ['received_at' => '2026-12-02', 'opinion_date' => null, 'decision' => 'موافقة', 'notes' => 'ن', 'officer_name' => 'م', 'x' => 1]], 201)]);
        $body = ['id' => 9, 'which' => 'hr', 'idempotency_key' => self::KEY, 'received_at' => '2026-12-02', 'opinion_date' => null, 'decision' => 'موافقة', 'notes' => 'ن', 'officer_name' => 'م'];
        [$code, $j] = $this->ask('review', $body, $this->admin);
        $this->assertSame([201, 'hr', 'موافقة'], [$code, $j['review'], $j['hr_review']['decision']]);
        $this->assertArrayNotHasKey('x', $j['hr_review']);
        $w = $this->sent[1]['request'];
        $this->assertSame('PUT', $w->getMethod());
        $this->assertStringEndsWith('/api/v1/mobile/applications/9/reviews/hr', (string) $w->getUri());
        $sent = json_decode((string) $w->getBody(), true);
        $this->assertSame(['received_at', 'opinion_date', 'decision', 'notes', 'officer_name'], array_keys($sent));
        $this->assertNull($sent['opinion_date']);

        // the admin has review_hr but not review_jc; the reader has neither; a missing key is refused here
        $this->useGateway([]);
        [$jc] = $this->ask('review', ['which' => 'jc'] + $body, $this->admin);
        [$none] = $this->ask('review', $body, $this->reader);
        $missing = $body;
        unset($missing['notes']);
        [$m] = $this->ask('review', $missing, $this->admin);
        [$bad] = $this->ask('review', ['which' => 'xx'] + $body, $this->admin);
        $this->assertSame([403, 403, 422, 422], [$jc, $none, $m, $bad]);
        $this->assertCount(0, $this->sent);
    }

    public function test_reviewer_signatures_follow_the_review_right_for_upload_and_delete()
    {
        $this->useGateway([$this->pass(), $this->signed(['id' => 9, 'kind' => 'hr-signature', 'replayed' => false, 'has_file' => false], 201)]);
        [$c, $j] = $this->ask('clearSignature', ['id' => 9, 'kind' => 'hr-signature', 'idempotency_key' => self::KEY], $this->admin);
        $this->assertSame([201, false], [$c, $j['has_file']]);
        $this->assertSame('DELETE', $this->sent[1]['request']->getMethod());
        $this->assertStringEndsWith('/applications/9/files/hr-signature', (string) $this->sent[1]['request']->getUri());

        $this->useGateway([]);
        [$jc] = $this->ask('clearSignature', ['id' => 9, 'kind' => 'jc-signature', 'idempotency_key' => self::KEY], $this->admin);   // no review_jc
        [$up] = $this->ask('uploadFile', ['id' => 9, 'kind' => 'hr-signature', 'idempotency_key' => self::KEY], $this->reader);   // no review_hr
        $this->assertSame([403, 403], [$jc, $up]);
        $this->assertCount(0, $this->sent);
    }

    public function test_a_review_refused_by_fpm_connect_keeps_its_message()
    {
        $this->useGateway([$this->pass(), $this->signed(['error' => 'not_allowed', 'message' => 'لا يحق لك'], 403)]);
        [$c, $j] = $this->ask('review', ['id' => 9, 'which' => 'hr', 'idempotency_key' => self::KEY, 'received_at' => null, 'opinion_date' => null, 'decision' => null, 'notes' => null, 'officer_name' => null], $this->admin);
        $this->assertSame([403, 'not_allowed', 'لا يحق لك'], [$c, $j['error'], $j['message']]);
    }
}
