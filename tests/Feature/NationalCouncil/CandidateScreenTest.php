<?php

namespace Tests\Feature\NationalCouncil;

use App\Http\Controllers\Admin\CouncilCandidateScreenController;
use App\Support\CandidatePageText;
use App\V2\CouncilNationalPoll;
use Illuminate\Support\Facades\DB;

// The candidates screen of a poll: candidates in their screen order, each with the text typed in the CMS.
class CandidateScreenTest extends CouncilTestCase
{
    private function pollWithCandidates(): int
    {
        $now = now();
        $poll = DB::table('council_national_polls')->insertGetId(['title' => 'ZC council 2026', 'is_published' => 0, 'show_in_results' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $question = CouncilNationalPoll::find($poll)->questions()->create(['question' => 'ZC question']);
        foreach (['900000001' => 'ZC first', '900000002' => 'ZC second', '900000003' => 'ZC third'] as $id => $name) {
            $question->answers()->create(['answer' => $name, 'member_id' => (string) $id]);
        }
        $question->answers()->create(['answer' => 'ZC typed by hand']);

        return $poll;
    }

    public function test_the_text_becomes_tabs_points_timeline_boxes_and_paragraphs()
    {
        $pages = CandidatePageText::parse("## About | Biography\n- engineer\n2009 - 2018 | coordinator\n\n## Project\n### 1. Unions\nfirst line\nsecond line\n\nclosing words");

        $this->assertSame(['About', 'Project'], array_column($pages, 'tab'));
        $this->assertSame('Biography', $pages[0]['title']);
        $this->assertSame(['engineer'], $pages[0]['lead']);
        $this->assertSame([['2009 - 2018', 'coordinator']], $pages[0]['timeline']);
        $this->assertTrue($pages[1]['numbered']);
        $this->assertSame([['Unions', 'first line second line']], $pages[1]['cards']);
        $this->assertSame(['closing words'], $pages[1]['para']);
        $this->assertSame([], CandidatePageText::parse('  '));
    }

    public function test_an_image_line_makes_a_picture_page_and_only_plain_file_names_count()
    {
        $pages = CandidatePageText::parse("## 1\nimage: slide1.png\n## 2\nimage: ../../.env\n## 3\nimage: http://x.test/a.png\n## 4\nsome words");

        $this->assertSame(['slide1.png', '', '', ''], array_column($pages, 'image'));
        $this->assertSame(['image: ../../.env'], $pages[1]['para']);
    }

    public function test_the_screen_serves_a_candidates_picture_to_signed_in_users_only()
    {
        $poll = $this->pollWithCandidates();
        DB::table('council_candidate_pages')->insert(['poll_id' => $poll, 'member_id' => '900000001', 'content' => "## 1\nimage: slide1.png", 'created_at' => now(), 'updated_at' => now()]);
        $path = CouncilCandidateScreenController::slidePath($poll, '900000001', 'slide1.png');
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
        $url = route('admin.national-council-poll.candidate-slide', [$poll, '900000001', 'slide1.png'], false);

        try {
            $this->get($url)->assertRedirect(); // not signed in

            $this->actingAs($this->adminUser(), 'admin');
            $this->get(route('admin.national-council-poll.candidates-screen', $poll, false))->assertOk()
                ->assertSee(str_replace('/', '\/', $url), false);
            $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
            $this->get(str_replace('slide1.png', 'slide2.png', $url))->assertNotFound();
            $this->get(str_replace('slide1.png', '..%2F..%2Fsecret.png', $url))->assertNotFound();
        } finally {
            unlink($path);
            rmdir(dirname($path));
            rmdir(dirname($path, 2));
        }
    }

    public function test_saving_sets_the_screen_order_and_text_without_touching_the_poll()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $poll = $this->pollWithCandidates();
        $before = DB::table('answer_council_national_polls')->orderByDesc('id')->limit(4)->pluck('answer', 'id')->all();

        $this->post(route('admin.national-council-poll.candidate-pages.update', $poll, false), [
            'order' => ['900000001' => 3, '900000002' => 2, '900000003' => 1],
            'content' => ['900000003' => "## ZC tab\nZC paragraph"],
        ])->assertRedirect();

        $list = CouncilCandidateScreenController::candidates(CouncilNationalPoll::find($poll));
        $this->assertSame(['ZC third', 'ZC second', 'ZC first'], array_column($list, 'name'), 'screen order, hand-typed options are not candidates');
        $this->assertSame("## ZC tab\nZC paragraph", $list[0]['content']);
        $this->assertSame($before, DB::table('answer_council_national_polls')->orderByDesc('id')->limit(4)->pluck('answer', 'id')->all());

        $this->get(route('admin.national-council-poll.candidate-pages', $poll, false))->assertOk()->assertSee('ZC third');
        $this->get(route('admin.national-council-poll.candidates-screen', $poll, false))->assertOk()->assertSee('ZC paragraph');
    }

    public function test_editing_a_question_saves_its_new_text_and_keeps_the_candidates()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $poll = $this->pollWithCandidates();
        $question = CouncilNationalPoll::find($poll)->questions()->first();
        $answers = $question->answers()->orderBy('id')->get();
        $options = $answers->map(fn($a) => ['id' => $a->id, 'name_ar' => $a->answer])->all();

        $this->put(route('admin.national-council-poll.questions.update', [$poll, $question->id], false),
            ['question' => 'ZC new question text', 'options' => $options])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('ZC new question text', $question->fresh()->question);
        $this->assertSame($answers->map->only('id', 'answer', 'member_id')->all(),
            $question->answers()->orderBy('id')->get()->map->only('id', 'answer', 'member_id')->all());
    }

    public function test_the_attendance_board_has_the_candidates_button()
    {
        $this->actingAs($this->adminUser(), 'admin');
        $poll = $this->pollWithCandidates();
        $meeting = DB::table('council_meetings')->insertGetId(['title' => 'ZC meeting', 'member_count' => 0, 'total_weight' => 0,
            'quorum_majority' => 1, 'quorum_two_thirds' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // another poll belongs to the meeting: the poll whose candidate pages were saved still wins
        $other = DB::table('council_national_polls')->insertGetId(['title' => 'ZC meeting poll', 'is_published' => 0, 'show_in_results' => 0, 'meeting_id' => $meeting, 'created_at' => now(), 'updated_at' => now()]);
        CouncilNationalPoll::find($other)->questions()->create(['question' => 'ZC q'])->answers()->create(['answer' => 'ZC other', 'member_id' => '900000009']);
        $this->post(route('admin.national-council-poll.candidate-pages.update', $poll, false), ['content' => ['900000001' => 'ZC text']])->assertRedirect();

        $this->get(route('admin.council-meetings.board', $meeting, false))->assertOk()->assertSee('المرشحون')
            ->assertSee('national-council-poll/' . $poll . '/candidates-screen', false);
    }
}
