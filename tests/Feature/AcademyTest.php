<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\AcademyController;
use App\Mail\AcademyRegistrationReceived;
use App\V2\AcademyCourse;
use App\V2\AcademyRegistration;
use App\V2\AppUser;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\NationalCouncil\CouncilTestCase;

/** FPM Academy (2026-12-04): CMS courses + questions + info lines, the app API, registration, e-mail, export. */
class AcademyTest extends CouncilTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Mail::fake();
    }

    private function api(string $method, array $data = [], ?int $userId = null, array $files = []): array
    {
        $r = Request::create('/x', 'POST', $data, [], $files);
        $r->merge(['user' => $userId ? AppUser::find($userId) : null]);
        $res = app(AcademyController::class)->$method($r);

        return [$res->getStatusCode(), json_decode($res->getContent(), true)];
    }

    private function cmsCourse(array $extra = []): AcademyCourse
    {
        $this->actingAs($this->adminUser(), 'admin');
        $this->post(route('admin.academy-courses.store', [], false), $extra + [
            'title' => 'T دورة القيادة', 'summary' => '5 sessions', 'description' => 'Long text', 'place' => 'Sin el Fil',
            'audience' => 'all', 'is_published' => 1, 'notify_emails' => 'academy@example.com, Bad , x@example.org',
            'image' => UploadedFile::fake()->image('brochure.jpg', 800, 600),
            'info' => [['label' => 'Trainer', 'value' => 'Dr. X'], ['label' => '', 'value' => '']],
            'items' => [
                ['label' => 'Profession', 'input' => 'text', 'required' => 1, 'active' => 1],
                ['label' => 'Level', 'input' => 'dropdown', 'options' => "Beginner\nAdvanced", 'active' => 1],
                ['label' => 'CV', 'input' => 'file', 'active' => 1],
            ],
        ]);

        return AcademyCourse::where('title', 'T دورة القيادة')->latest('id')->firstOrFail();
    }

    public function test_an_invalid_notify_address_is_refused_with_its_name()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $this->post(route('admin.academy-courses.store', [], false), ['title' => 'T bad mail', 'audience' => 'all', 'notify_emails' => 'a@b.com, nope'])
            ->assertSessionHasErrors('notify_emails');
        $this->assertFalse(AcademyCourse::where('title', 'T bad mail')->exists());
    }

    public function test_the_cms_saves_the_course_its_info_lines_questions_and_picture_and_the_app_shows_them()
    {
        $c = $this->cmsCourse(['notify_emails' => 'academy@example.com']);
        $this->assertSame([['label' => 'Trainer', 'value' => 'Dr. X']], $c->infoLines());
        $this->assertSame(['Profession', 'Level', 'CV'], $c->formItems->pluck('label')->all());
        Storage::disk('local')->assertExists($c->image_path);

        $this->get(route('admin.academy-courses.index', [], false))->assertOk()->assertSee('T دورة القيادة');
        $this->get(route('admin.academy-courses.edit', $c->id, false))->assertOk()->assertSee('Dr. X');

        [$code, $list] = $this->api('courses');
        $row = collect($list['courses'])->firstWhere('id', $c->id);
        $this->assertSame('open', $row['state']);
        $this->assertStringContainsString('/api/v2/academy-file/' . $c->id . '/image', $row['image']);

        [, $one] = $this->api('course', ['course_id' => $c->id]);
        $this->assertSame('Dr. X', $one['info'][0]['value']);
        $this->assertSame(['Beginner', 'Advanced'], $one['form'][1]['options']);
        $this->assertSame('file', $one['form'][2]['input']);

        $this->get('/api/v2/academy-file/' . $c->id . '/image')->assertOk();
    }

    public function test_an_unpublished_or_members_only_course_is_hidden_from_who_may_not_see_it()
    {
        $c = $this->cmsCourse(['notify_emails' => '']);
        $c->update(['is_published' => false]);
        [, $list] = $this->api('courses');
        $this->assertNotContains($c->id, array_column($list['courses'], 'id'));
        $this->get('/api/v2/academy-file/' . $c->id . '/image')->assertNotFound();

        $c->update(['is_published' => true, 'audience' => 'members']);
        [, $list] = $this->api('courses');
        $this->assertNotContains($c->id, array_column($list['courses'], 'id'), 'guests do not see a members-only course');
        $me = $this->makeAppUser('T Academy M', '99900000071');
        [, $list] = $this->api('courses', [], $me);
        $this->assertContains($c->id, array_column($list['courses'], 'id'));
    }

    public function test_a_member_registers_once_with_his_details_answers_and_file_and_the_course_addresses_get_the_email()
    {
        $c = $this->cmsCourse(['notify_emails' => 'academy@example.com']);
        $me = $this->makeAppUser('T Academy Member', '99900000072');
        $keys = $c->formItems->pluck('key')->all();

        // a required question missing
        [, $bad] = $this->api('register', ['course_id' => $c->id], $me);
        $this->assertSame('missing_parameters', $bad['error']['debugger']);
        $this->assertStringContainsString('Profession', $bad['error']['message']);
        $this->assertSame(0, AcademyRegistration::where('course_id', $c->id)->count());

        [$code, $ok] = $this->api('register', ['course_id' => $c->id, $keys[0] => 'Engineer', $keys[1] => 'Advanced'], $me,
            [$keys[2] => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')]);
        $this->assertTrue($ok['success'] ?? false, json_encode($ok));

        $r = AcademyRegistration::where('course_id', $c->id)->firstOrFail();
        $this->assertSame('99900000072', $r->member_id);
        $this->assertSame('T Academy Member', $r->name);
        $this->assertSame('Engineer', collect($r->answers())->firstWhere('key', $keys[0])['value']);
        Storage::disk('local')->assertExists($r->files()[0]['path']);

        // shown as registered; a second registration is refused
        [, $list] = $this->api('courses', [], $me);
        $this->assertTrue(collect($list['courses'])->firstWhere('id', $c->id)['registered']);
        $this->api('register', ['course_id' => $c->id, $keys[0] => 'Engineer'], $me);
        $this->assertSame(1, AcademyRegistration::where('course_id', $c->id)->count());

        // the e-mail (sent after the response) carries the details
        app()->terminate();
        Mail::assertSent(AcademyRegistrationReceived::class, fn ($m) => $m->hasTo('academy@example.com') && $m->registration->id === $r->id);
        $html = (new AcademyRegistrationReceived($r, $c))->render();
        $this->assertStringContainsString('Engineer', $html);
        $this->assertStringNotContainsString('99900000072', $html, 'the e-mail does not send the member number (owner 2026-12-04)');

        // the CMS list, the file and the spreadsheet
        $this->get(route('admin.academy-registrations.index', $c->id, false))->assertOk()->assertSee('T Academy Member');
        $this->get(route('admin.academy-registrations.file', [$r->id, $keys[2]], false))->assertOk();
        $csv = $this->get(route('admin.academy-registrations.export', $c->id, false))->assertOk()->streamedContent();
        $this->assertStringContainsString('Engineer', $csv);
        $this->assertStringContainsString('Profession', $csv);
    }

    public function test_a_guest_must_confirm_the_phone_then_registers_with_name()
    {
        $c = $this->cmsCourse(['notify_emails' => '', 'items' => []]);
        [, $no] = $this->api('register', ['course_id' => $c->id, 'full_name' => 'Guest']);
        $this->assertSame(0, AcademyRegistration::where('course_id', $c->id)->count());

        Cache::put('academy-guest-token:tok123', '96170000001', 600);
        [, $ok] = $this->api('register', ['course_id' => $c->id, 'guest_token' => 'tok123', 'full_name' => 'T Guest Person']);
        $this->assertTrue($ok['success'] ?? false, json_encode($ok));
        $r = AcademyRegistration::where('course_id', $c->id)->firstOrFail();
        $this->assertTrue($r->is_guest);
        $this->assertSame('96170000001', $r->phone);
    }

    public function test_a_guest_gets_only_two_codes_a_day_per_number_and_per_phone()
    {
        $c = $this->cmsCourse(['notify_emails' => '', 'items' => []]);
        $this->assertEmpty(config('services.sms.username'), 'tests must not have an SMS login');
        $send = fn ($phone, $hw) => $this->api('guestSendCode', ['course_id' => $c->id, 'phone' => $phone, 'hardware_id' => $hw]);

        $this->assertSame(200, $send('96100000031', 'T-ac-1')[0]);
        $this->assertSame(200, $send('96100000031', 'T-ac-2')[0]);
        [$status, $body] = $send('96100000031', 'T-ac-3');
        $this->assertSame(429, $status, 'a third code for the same number is refused');
        $this->assertSame('too_many_codes', $body['error']['debugger'] ?? $body['error']['code'] ?? null);

        $this->assertSame(200, $send('96100000032', 'T-ac-same')[0]);
        $this->assertSame(200, $send('96100000033', 'T-ac-same')[0]);
        $this->assertSame(429, $send('96100000034', 'T-ac-same')[0], 'a third code from the same phone is refused, whatever the number');
    }

    public function test_registration_follows_the_dates_and_the_seats()
    {
        $c = $this->cmsCourse(['notify_emails' => '', 'items' => []]);
        $a = $this->makeAppUser('T Seat A', '99900000073');
        $b = $this->makeAppUser('T Seat B', '99900000074');

        $c->update(['registration_opens_at' => now()->addDay()]);
        [, $list] = $this->api('courses', [], $a);
        $this->assertSame('upcoming', collect($list['courses'])->firstWhere('id', $c->id)['state']);
        $this->api('register', ['course_id' => $c->id], $a);
        $this->assertSame(0, AcademyRegistration::where('course_id', $c->id)->count(), 'not before registration opens');

        $c->update(['registration_opens_at' => null, 'seats' => 1]);
        $this->api('register', ['course_id' => $c->id], $a);
        [, $full] = $this->api('register', ['course_id' => $c->id], $b);
        $this->assertSame(1, AcademyRegistration::where('course_id', $c->id)->count(), 'the last seat is given once');
        [, $list] = $this->api('courses', [], $b);
        $this->assertSame('full', collect($list['courses'])->firstWhere('id', $c->id)['state']);

        $c->update(['seats' => null, 'registration_closes_at' => now()->subMinute()]);
        $this->api('register', ['course_id' => $c->id], $b);
        $this->assertSame(1, AcademyRegistration::where('course_id', $c->id)->count(), 'not after registration closes');
    }

    public function test_deleting_a_course_hides_it_but_keeps_its_registrations()
    {
        $c = $this->cmsCourse(['notify_emails' => '', 'items' => []]);
        $me = $this->makeAppUser('T Keep', '99900000075');
        $this->api('register', ['course_id' => $c->id], $me);

        $this->post(route('admin.academy-courses.destroy', $c->id, false))->assertRedirect();
        [, $list] = $this->api('courses', [], $me);
        $this->assertNotContains($c->id, array_column($list['courses'], 'id'));
        $this->assertSame(1, AcademyRegistration::where('course_id', $c->id)->count());
        $this->get(route('admin.academy-registrations.index', $c->id, false))->assertOk()->assertSee('T Keep');
    }

    public function test_a_hidden_question_is_not_asked_but_its_old_answers_stay_in_the_cms()
    {
        $c = $this->cmsCourse(['notify_emails' => '']);
        $me = $this->makeAppUser('T Hidden Q', '99900000076');
        [$prof, $level, $cv] = $c->formItems->pluck('key')->all();
        $this->api('register', ['course_id' => $c->id, $prof => 'Teacher'], $me, [$cv => UploadedFile::fake()->create('cv.pdf', 50, 'application/pdf')]);
        $r = AcademyRegistration::where('course_id', $c->id)->firstOrFail();

        // hide the CV and make Profession optional, from the CMS form
        $items = $c->formItems->map(fn ($i) => ['id' => $i->id, 'label' => $i->label, 'input' => $i->input, 'options' => $i->options,
            'required' => $i->key === $prof ? 0 : (int) $i->required, 'active' => $i->key === $cv ? 0 : 1])->all();
        $this->post(route('admin.academy-courses.update', $c->id, false), ['title' => $c->title, 'audience' => 'all', 'is_published' => 1, 'items' => $items])->assertRedirect();
        $this->assertFalse((bool) $c->formItems()->where('key', $cv)->value('is_active'));

        [, $one] = $this->api('course', ['course_id' => $c->id]);
        $this->assertNotContains($cv, array_column($one['form'], 'key'), 'the app no longer asks for the CV');
        $this->assertFalse(collect($one['form'])->firstWhere('key', $prof)['required']);

        // the CV already sent is still listed and downloadable
        $this->get(route('admin.academy-registrations.index', $c->id, false))->assertOk()->assertSee('cv.pdf');
        $this->get(route('admin.academy-registrations.file', [$r->id, $cv], false))->assertOk();

        // a new registration without profession or CV now goes through
        $other = $this->makeAppUser('T Hidden Q2', '99900000077');
        [, $ok] = $this->api('register', ['course_id' => $c->id], $other);
        $this->assertTrue($ok['success'] ?? false, json_encode($ok));
    }

    public function test_a_course_with_registration_not_open_yet_is_shown_but_nobody_can_register()
    {
        $c = $this->cmsCourse(['notify_emails' => '', 'registration_paused' => 1]);
        $this->assertTrue($c->registration_paused);

        $me = $this->makeAppUser('T Paused M', '99900000081');
        [, $list] = $this->api('courses', [], $me);
        $row = collect($list['courses'])->firstWhere('id', $c->id);
        $this->assertSame('upcoming', $row['state']);
        $this->assertSame('سيتم تحديد موعد التسجيل لاحقاً', $row['message']);

        [, $no] = $this->api('register', ['course_id' => $c->id], $me);
        $this->assertFalse($no['success'] ?? false);
        $this->assertSame(0, AcademyRegistration::where('course_id', $c->id)->count());

        $c->update(['registration_paused' => false]);
        $this->assertSame('open', $c->fresh()->state());
    }
}
