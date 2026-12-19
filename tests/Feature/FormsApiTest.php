<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V2\FormsController;
use App\Support\FormEngine;
use App\V2\AppForm;
use App\V2\AppFormAnswer;
use App\V2\AppFormOption;
use App\V2\AppFormQuestion;
use App\V2\AppFormResponse;
use App\V2\AppFormSection;
use App\V2\AppUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// Forms (2026-12-20): the member side - who sees a form, the jumps, the checks, one answer per member.
class FormsApiTest extends CouncilTestCase
{
    private AppForm $form;
    private array $s = [];   // sections
    private array $q = [];   // questions by name
    private array $o = [];   // options by name

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->cleanup();
        $this->form = AppForm::create(['title' => 'ZQ test form', 'is_published' => true, 'audience' => 'all', 'is_anonymous' => false, 'thank_you' => 'Thanks ZQ']);
        // section 1: "do you attend?" yes -> section 2, no -> section 3 ;  section 2: why-yes ; section 3: why-no ; section 4: final
        foreach ([1, 2, 3, 4] as $i) {
            $this->s[$i] = AppFormSection::create(['form_id' => $this->form->id, 'position' => $i, 'title' => 'S' . $i]);
        }
        $this->q['attend'] = $this->question(1, 'single', 'Attend?', true);
        $this->o['yes'] = $this->option('attend', 'Yes');
        $this->o['no'] = $this->option('attend', 'No');
        $this->q['yesWhy'] = $this->question(2, 'text', 'Why yes?', true);
        $this->q['noWhy'] = $this->question(3, 'paragraph', 'Why no?', true);
        $this->q['topics'] = $this->question(4, 'multiple', 'Topics', true, ['max_choices' => 2]);
        $this->o['t1'] = $this->option('topics', 'One');
        $this->o['t2'] = $this->option('topics', 'Two');
        $this->o['t3'] = $this->option('topics', 'Other', true);
        $this->q['age'] = $this->question(4, 'number', 'Age', false, ['min_value' => 18, 'max_value' => 99]);

        $this->o['yes']->update(['goto_type' => 'section', 'goto_section_id' => $this->s[2]->id]);
        $this->o['no']->update(['goto_type' => 'section', 'goto_section_id' => $this->s[3]->id]);
        $this->s[2]->update(['next_type' => 'section', 'next_section_id' => $this->s[4]->id]);   // after "why yes" go to the final section (skip 3)
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $ids = AppForm::where('title', 'like', 'ZQ test form%')->pluck('id');
        $resp = AppFormResponse::whereIn('form_id', $ids)->pluck('id');
        AppFormAnswer::whereIn('response_id', $resp)->delete();
        AppFormResponse::whereIn('form_id', $ids)->delete();
        $qs = AppFormQuestion::whereIn('form_id', $ids)->pluck('id');
        AppFormOption::whereIn('question_id', $qs)->delete();
        AppFormQuestion::whereIn('form_id', $ids)->delete();
        AppFormSection::whereIn('form_id', $ids)->delete();
        DB::table('app_form_groups')->whereIn('form_id', $ids)->delete();
        AppForm::whereIn('id', $ids)->delete();
    }

    private function question(int $section, string $type, string $label, bool $required, array $extra = []): AppFormQuestion
    {
        return AppFormQuestion::create($extra + ['form_id' => $this->form->id, 'section_id' => $this->s[$section]->id, 'position' => AppFormQuestion::count() + 1, 'type' => $type, 'label' => $label, 'required' => $required]);
    }

    private function option(string $q, string $label, bool $other = false): AppFormOption
    {
        return AppFormOption::create(['question_id' => $this->q[$q]->id, 'position' => AppFormOption::count() + 1, 'label' => $label, 'allows_text' => $other]);
    }

    private function user(string $memberId, array $groups = [])
    {
        $id = $this->makeAppUser('ZQ Forms ' . $memberId, $memberId);

        return [AppUser::find($id), $groups];
    }

    private function ask(string $method, array $data, $user, array $groups = [])
    {
        $r = Request::create('/api/v2/' . $method, 'POST', $data);
        $r->merge(['user' => $user, 'groups' => $groups]);
        $r->user = $user;      // the sign-in check sets these as properties
        $r->groups = $groups;

        return app(FormsController::class)->{$method === 'forms-list' ? 'index' : ($method === 'form-get' ? 'show' : 'submit')}($r);
    }

    private function a(string $q, array $over = []): array
    {
        return $over + ['question_id' => $this->q[$q]->id];
    }

    public function test_yes_goes_to_section_2_then_skips_3_and_only_reached_questions_are_checked(): void
    {
        [$u] = $this->user('777000941');
        $answers = [
            $this->a('attend', ['option_ids' => [$this->o['yes']->id]]),
            $this->a('yesWhy', ['text' => 'because']),
            // section 3 (noWhy, required) is skipped, so it is NOT asked
            $this->a('topics', ['option_ids' => [$this->o['t1']->id]]),
        ];
        $res = $this->ask('form-submit', ['form_id' => $this->form->id, 'answers' => $answers], $u);
        $this->assertTrue($res->getData(true)['success'], json_encode($res->getData(true)));
        $this->assertSame('Thanks ZQ', $res->getData(true)['message']);
        $saved = AppFormAnswer::whereIn('response_id', AppFormResponse::where('form_id', $this->form->id)->pluck('id'))->pluck('question_id')->all();
        $this->assertContains($this->q['yesWhy']->id, $saved);
        $this->assertNotContains($this->q['noWhy']->id, $saved);
    }

    public function test_no_goes_to_section_3_and_its_required_question_is_enforced(): void
    {
        [$u] = $this->user('777000942');
        $base = [$this->a('attend', ['option_ids' => [$this->o['no']->id]]), $this->a('topics', ['option_ids' => [$this->o['t1']->id]])];
        $res = $this->ask('form-submit', ['form_id' => $this->form->id, 'answers' => $base], $u);
        $this->assertSame(400, $res->getStatusCode(), 'the "why no" question is required on this path');

        // an answer given for a question that is NOT on the path is ignored (the member could have changed his mind)
        $ok = $this->ask('form-submit', ['form_id' => $this->form->id, 'answers' => array_merge($base, [$this->a('noWhy', ['text' => 'x']), $this->a('yesWhy', ['text' => 'ignored'])])], $u);
        $this->assertTrue($ok->getData(true)['success']);
        $saved = AppFormAnswer::whereIn('response_id', AppFormResponse::where('form_id', $this->form->id)->pluck('id'))->pluck('question_id')->all();
        $this->assertNotContains($this->q['yesWhy']->id, $saved);
    }

    public function test_choice_limits_number_range_and_other_text(): void
    {
        [$u] = $this->user('777000943');
        $path = [$this->a('attend', ['option_ids' => [$this->o['yes']->id]]), $this->a('yesWhy', ['text' => 'ok'])];
        $send = fn (array $extra) => $this->ask('form-submit', ['form_id' => $this->form->id, 'answers' => array_merge($path, $extra)], $u);

        $this->assertSame(400, $send([$this->a('topics', ['option_ids' => [$this->o['t1']->id, $this->o['t2']->id, $this->o['t3']->id]])])->getStatusCode(), 'max 2 choices');
        $this->assertSame(400, $send([$this->a('topics', ['option_ids' => []])])->getStatusCode(), 'required');
        $this->assertSame(400, $send([$this->a('topics', ['option_ids' => [999999]])])->getStatusCode(), 'an option of another question');
        $this->assertSame(400, $send([$this->a('topics', ['option_ids' => [$this->o['t1']->id]]), $this->a('age', ['number' => 5])])->getStatusCode(), 'below the minimum');
        $this->assertSame(400, $send([$this->a('topics', ['option_ids' => [$this->o['t1']->id]]), $this->a('age', ['number' => 'abc'])])->getStatusCode());

        $ok = $send([$this->a('topics', ['option_ids' => [$this->o['t3']->id], 'other_text' => ' my own ']), $this->a('age', ['number' => 40])]);
        $this->assertTrue($ok->getData(true)['success']);
        $other = AppFormAnswer::where('option_id', $this->o['t3']->id)->first();
        $this->assertSame('my own', $other->text);
        $this->assertSame(40.0, (float) AppFormAnswer::where('question_id', $this->q['age']->id)->value('number'));
    }

    public function test_one_answer_per_member_even_when_anonymous_and_anonymous_stores_no_identity(): void
    {
        $this->form->update(['is_anonymous' => true]);
        [$u] = $this->user('777000944');
        $d = ['form_id' => $this->form->id, 'answers' => [$this->a('attend', ['option_ids' => [$this->o['yes']->id]]), $this->a('yesWhy', ['text' => 'a']), $this->a('topics', ['option_ids' => [$this->o['t1']->id]])]];
        $this->assertTrue($this->ask('form-submit', $d, $u)->getData(true)['success']);

        $r = AppFormResponse::where('form_id', $this->form->id)->first();
        $this->assertNull($r->app_user_id);
        $this->assertNull($r->member_id);

        Cache::flush();
        $again = $this->ask('form-submit', $d, $u);
        $this->assertSame(400, $again->getStatusCode());
        $this->assertSame(1, AppFormResponse::where('form_id', $this->form->id)->count());
        $this->assertTrue($this->ask('form-get', ['form_id' => $this->form->id], $u)->getData(true)['answered']);
    }

    public function test_a_named_form_keeps_who_answered(): void
    {
        [$u] = $this->user('777000945');
        $this->ask('form-submit', ['form_id' => $this->form->id, 'answers' => [$this->a('attend', ['option_ids' => [$this->o['yes']->id]]), $this->a('yesWhy', ['text' => 'a']), $this->a('topics', ['option_ids' => [$this->o['t1']->id]])]], $u);
        $r = AppFormResponse::where('form_id', $this->form->id)->first();
        $this->assertSame($u->id, (int) $r->app_user_id);
        $this->assertSame('777000945', $r->member_id);
    }

    public function test_who_sees_the_form_all_members_chosen_groups_unpublished_and_closed(): void
    {
        [$u] = $this->user('777000946');
        $ids = fn ($groups) => collect($this->ask('forms-list', [], $u, $groups)->getData(true)['forms'])->pluck('id')->all();

        $this->assertContains($this->form->id, $ids([]), 'all members');

        $this->form->update(['audience' => 'groups']);
        DB::table('app_form_groups')->insert(['form_id' => $this->form->id, 'group_id' => 555001]);
        $this->assertNotContains($this->form->id, $ids([1, 2]));
        $this->assertContains($this->form->id, $ids([555001]));
        $this->assertSame(400, $this->ask('form-get', ['form_id' => $this->form->id], $u, [1])->getStatusCode(), 'not in the group: cannot open it either');
        $this->assertSame(400, $this->ask('form-submit', ['form_id' => $this->form->id, 'answers' => []], $u, [1])->getStatusCode());

        $this->form->update(['is_published' => false]);
        $this->assertNotContains($this->form->id, $ids([555001]));
        $this->form->update(['is_published' => true, 'closes_at' => now()->subMinute()]);
        $this->assertNotContains($this->form->id, $ids([555001]));
    }

    public function test_the_structure_sent_to_the_app_carries_the_jumps(): void
    {
        [$u] = $this->user('777000947');
        $d = $this->ask('form-get', ['form_id' => $this->form->id], $u)->getData(true);
        $this->assertCount(4, $d['sections']);
        $opts = $d['sections'][0]['questions'][0]['options'];
        $this->assertSame(['section', $this->s[2]->id], [$opts[0]['goto']['type'], $opts[0]['goto']['section_id']]);
        $this->assertSame(['section', $this->s[4]->id], [$d['sections'][1]['next']['type'], $d['sections'][1]['next']['section_id']]);
        $this->assertSame(['id', 'title', 'description', 'thank_you', 'anonymous', 'sections', 'answered'], array_keys($d));
    }
}
