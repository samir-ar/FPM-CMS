<?php

namespace Tests\Feature;

use App\Support\FormBuilder;
use App\V2\AppForm;
use App\V2\AppFormAnswer;
use App\V2\AppFormResponse;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// Forms (2026-12-20): the CMS side - build, jumps that only go forward, audience, locking, publish, results, export.
class FormsAdminTest extends CouncilTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanup();
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        foreach (AppForm::where('title', 'like', 'ZQ admin form%')->get() as $f) {
            $resp = AppFormResponse::where('form_id', $f->id)->pluck('id');
            AppFormAnswer::whereIn('response_id', $resp)->delete();
            AppFormResponse::where('form_id', $f->id)->delete();
            $q = DB::table('app_form_questions')->where('form_id', $f->id)->pluck('id');
            DB::table('app_form_options')->whereIn('question_id', $q)->delete();
            DB::table('app_form_questions')->where('form_id', $f->id)->delete();
            DB::table('app_form_sections')->where('form_id', $f->id)->delete();
            DB::table('app_form_groups')->where('form_id', $f->id)->delete();
            $f->delete();
        }
    }

    private function structure(array $over = []): array
    {
        return array_replace_recursive([
            'sections' => [
                ['key' => 's0', 'title' => 'Page one', 'next_type' => 'next', 'questions' => [
                    ['type' => 'single', 'label' => 'Come?', 'required' => true, 'options' => [
                        ['label' => 'Yes', 'goto_type' => 'section', 'goto_key' => 's1'],
                        ['label' => 'No', 'goto_type' => 'submit'],
                    ]],
                ]],
                ['key' => 's1', 'title' => 'Page two', 'next_type' => 'next', 'questions' => [
                    ['type' => 'number', 'label' => 'How many?', 'min' => 1, 'max' => 5],
                    ['type' => 'paragraph', 'label' => 'Notes'],
                ]],
            ],
        ], $over);
    }

    private function save(array $extra = [], array $structure = null, string $url = '/admin/forms')
    {
        return $this->actingAs($this->adminUser(), 'admin')->post($url, array_merge([
            'title' => 'ZQ admin form', 'audience' => 'all', 'structure' => json_encode($structure ?? $this->structure()),
        ], $extra));
    }

    public function test_building_a_form_saves_sections_questions_options_and_the_jumps(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $f = AppForm::where('title', 'ZQ admin form')->first();
        $this->assertNotNull($f);
        $this->assertFalse($f->is_published, 'a new form is a draft');
        $s = $f->sections;
        $this->assertCount(2, $s);
        $yes = DB::table('app_form_options')->where('label', 'Yes')->whereIn('question_id', $f->questions()->pluck('id'))->first();
        $this->assertSame(['section', $s[1]->id], [$yes->goto_type, (int) $yes->goto_section_id]);
        $no = DB::table('app_form_options')->where('label', 'No')->whereIn('question_id', $f->questions()->pluck('id'))->first();
        $this->assertSame('submit', $no->goto_type);
        $this->assertSame(3, $f->questions()->count());
        $this->assertEquals(5, $f->questions()->where('type', 'number')->first()->max_value);
    }

    public function test_a_jump_can_never_go_backwards_or_to_nowhere_and_bad_structures_are_refused(): void
    {
        $back = $this->structure();
        $back['sections'][1]['next_type'] = 'section';
        $back['sections'][1]['next_key'] = 's0';
        $this->save([], $back)->assertSessionHasErrors();
        $this->assertSame(0, AppForm::where('title', 'ZQ admin form')->count());

        $this->assertNotEmpty(FormBuilder::problems(['sections' => []]));
        $noOptions = $this->structure();
        $noOptions['sections'][0]['questions'][0]['options'] = [];
        $this->assertNotEmpty(FormBuilder::problems($noOptions));
        $noLabel = $this->structure();
        $noLabel['sections'][0]['questions'][0]['label'] = ' ';
        $this->assertNotEmpty(FormBuilder::problems($noLabel));
        $multiJump = $this->structure();
        $multiJump['sections'][0]['questions'][0]['type'] = 'multiple';
        $this->assertNotEmpty(FormBuilder::problems($multiJump), 'jumps only work on choose-one');
        $this->assertSame([], FormBuilder::problems($this->structure()));
    }

    public function test_groups_audience_needs_a_group_and_all_members_needs_none(): void
    {
        $this->save(['audience' => 'groups'])->assertSessionHasErrors();
        $this->save(['audience' => 'groups', 'groups' => [555001, 555002]])->assertSessionHasNoErrors();
        $f = AppForm::where('title', 'ZQ admin form')->first();
        $this->assertSame([555001, 555002], $f->groupIds());
        $this->assertSame('groups', $f->audience);
    }

    public function test_publish_toggle_and_the_pages_open(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $f = AppForm::where('title', 'ZQ admin form')->first();
        $this->get('/admin/forms')->assertOk()->assertSee('ZQ admin form');
        $this->get('/admin/forms/create')->assertOk();
        $this->get('/admin/forms/' . $f->id . '/edit')->assertOk()->assertSee('Come?', false);
        $this->post('/admin/forms/' . $f->id . '/toggle');
        $this->assertTrue($f->fresh()->is_published);
        $this->post('/admin/forms/' . $f->id . '/toggle');
        $this->assertFalse($f->fresh()->is_published);
    }

    public function test_once_there_are_answers_the_questions_are_locked_but_texts_can_change(): void
    {
        $this->save()->assertSessionHasNoErrors();
        $f = AppForm::where('title', 'ZQ admin form')->first();
        AppFormResponse::create(['form_id' => $f->id, 'member_hash' => str_repeat('a', 64), 'created_at' => now()]);

        $changed = $this->structure();
        $changed['sections'][0]['questions'][0]['label'] = 'Changed question';
        $this->save(['title' => 'ZQ admin form renamed', 'is_anonymous' => '1'], $changed, '/admin/forms/' . $f->id)->assertSessionHasNoErrors();
        $f = $f->fresh();
        $this->assertSame('ZQ admin form renamed', $f->title);
        $this->assertFalse($f->is_anonymous, 'anonymity never changes once there are answers');
        $this->assertSame('Come?', DB::table('app_form_questions')->where('form_id', $f->id)->orderBy('id')->value('label'), 'the questions did not change');
        $this->get('/admin/forms/' . $f->id . '/edit')->assertOk()->assertSee('can no longer change', false);
    }

    public function test_copy_results_export_and_delete(): void
    {
        $this->save(['is_anonymous' => '1'])->assertSessionHasNoErrors();
        $f = AppForm::where('title', 'ZQ admin form')->first();
        $qs = $f->questions()->with('options')->get();
        $yes = $qs[0]->options[0];
        $r = AppFormResponse::create(['form_id' => $f->id, 'member_hash' => str_repeat('b', 64), 'created_at' => now()]);
        AppFormAnswer::create(['response_id' => $r->id, 'question_id' => $qs[0]->id, 'option_id' => $yes->id]);
        AppFormAnswer::create(['response_id' => $r->id, 'question_id' => $qs[1]->id, 'number' => 3]);
        AppFormAnswer::create(['response_id' => $r->id, 'question_id' => $qs[2]->id, 'text' => 'hello ZQ']);

        $this->get('/admin/forms/' . $f->id . '/results')->assertOk()->assertSee('hello ZQ')->assertSee('anonymous');
        $this->get('/admin/forms/' . $f->id . '/export')->assertOk();
        $rows = (new \App\Exports\FormResponsesExport($f))->array();
        $this->assertSame(['#', 'Date', 'Come?', 'How many?', 'Notes'], $rows[0], 'anonymous: no member columns');
        $this->assertSame(['Yes', 3, 'hello ZQ'], array_slice($rows[1], 2));

        $this->post('/admin/forms/' . $f->id . '/duplicate');
        $copy = AppForm::where('title', 'ZQ admin form (copy)')->first();
        $this->assertNotNull($copy);
        $this->assertSame(0, $copy->responses()->count());
        $this->assertSame(3, $copy->questions()->count());
        $this->assertFalse($copy->is_published);

        $this->post('/admin/forms/' . $f->id . '/delete')->assertSessionHasErrors();
        $this->assertNotNull(AppForm::find($f->id));
        $this->post('/admin/forms/' . $f->id . '/delete', ['confirm' => 'DELETE']);
        $this->assertNull(AppForm::find($f->id));
        $this->assertSame(0, AppFormAnswer::where('response_id', $r->id)->count());
    }
}
