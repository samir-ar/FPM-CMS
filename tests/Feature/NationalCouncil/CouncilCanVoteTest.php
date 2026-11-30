<?php

namespace Tests\Feature\NationalCouncil;

use App\Http\Controllers\Api\V2\ApiController;
use App\Http\Repositories\V2\ApiRepository;
use App\Imports\CouncilRosterImport;
use App\V2\AppUser;
use App\V2\CouncilMeeting;
use App\V2\CouncilRosterMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// "Can vote" on the council roster.
class CouncilCanVoteTest extends CouncilTestCase
{
    private $poll;
    private $q;
    private $a;
    private $blocked;
    private $free;
    private $offRoster;
    private $rosterId;

    protected function setUp(): void
    {
        parent::setUp();

        $now = now();
        $this->blocked = $this->makeAppUser('T Blocked', '99900000011');
        $this->free = $this->makeAppUser('T Free', '99900000012');
        $this->offRoster = $this->makeAppUser('T Off roster', '99900000013');

        $this->poll = DB::table('council_national_polls')->insertGetId(['title' => 'T poll', 'is_published' => 1, 'created_at' => $now, 'updated_at' => $now]);
        $this->q = DB::table('council_national_poll_questions')->insertGetId(['poll_id' => $this->poll, 'question' => 'Q', 'created_at' => $now, 'updated_at' => $now]);
        $this->a = DB::table('answer_council_national_polls')->insertGetId(['question_id' => $this->q, 'answer' => 'A', 'created_at' => $now, 'updated_at' => $now]);
        foreach (['99900000011' => 7, '99900000012' => 3, '99900000013' => 1] as $member => $weight) {
            DB::table('council_national_poll_permissions')->insert(['poll_id' => $this->poll, 'member_id' => (string) $member, 'vote_weight' => $weight, 'created_at' => $now, 'updated_at' => $now]);
        }

        // ticked here as if both had been marked present; the tests about the default and attendance start from unticked
        $this->rosterId = CouncilRosterMember::create(['member_id' => '99900000011', 'weight' => 7, 'can_vote' => true])->id;
        CouncilRosterMember::create(['member_id' => '99900000012', 'weight' => 3, 'can_vote' => true]);
    }

    private function call_(string $method, int $userId, array $payload = [])
    {
        $req = Request::create('/api/v2/x', 'POST', $payload);
        $req->merge(['user' => AppUser::find($userId)]);
        $this->app->instance('request', $req);

        return app(ApiController::class)->$method($req, app(ApiRepository::class));
    }

    private function listed(int $userId): array
    {
        $body = json_decode($this->call_('listNationalCouncilPolls', $userId)->getContent(), true);

        return array_column($body['polls'], 'id');
    }

    private function vote(int $userId): void
    {
        $this->call_('voteToNationalPoll', $userId, ['poll_id' => $this->poll, 'answers' => [['question_id' => $this->q, 'answer_id' => $this->a]]]);
    }

    private function votes(): int
    {
        return DB::table('council_national_poll_votes')->where('poll_id', $this->poll)->count();
    }

    private function tick(bool $on): void
    {
        $this->actingAs($this->adminUser(), 'admin')
            ->putJson('/admin/council-roster/' . $this->rosterId, ['weight' => 7, 'is_active' => 1, 'can_vote' => $on ? 1 : 0])
            ->assertStatus(200);
    }

    private function canVote(): bool
    {
        return CouncilRosterMember::find($this->rosterId)->can_vote;
    }

    private function openMeeting(): CouncilMeeting
    {
        $meeting = new CouncilMeeting(['title' => 'T can vote', 'is_active' => true]);
        $meeting->freezeFromRoster();
        $meeting->save();

        return $meeting;
    }

    private function markPresent(CouncilMeeting $meeting)
    {
        return $this->actingAs($this->adminUser(), 'admin')
            ->postJson('/admin/council-meetings/' . $meeting->id . '/attendance', ['member_id' => '99900000011']);
    }

    private function scan(CouncilMeeting $meeting): void
    {
        $scanner = $this->makeAppUser('Scanner', '99900000099', ['can_scan_checkin' => 1]);
        $req = Request::create('/api/v2/x', 'POST', ['meeting_id' => $meeting->id, 'member_id' => '99900000011']);
        $req->merge(['user' => AppUser::find($scanner)]);
        $this->app->instance('request', $req);
        $this->assertSame(200, app(ApiController::class)->councilMeetingCheckIn($req)->getStatusCode());
    }

    public function test_a_new_roster_member_starts_unticked_and_gets_no_poll()
    {
        CouncilRosterMember::find($this->rosterId)->delete();
        $this->rosterId = CouncilRosterMember::create(['member_id' => '99900000011', 'weight' => 7])->id;

        $this->assertFalse($this->canVote());
        $this->assertSame([], $this->listed($this->blocked));
    }

    public function test_marking_present_by_hand_ticks_and_cancelling_unticks()
    {
        $this->tick(false);
        $meeting = $this->openMeeting();

        $this->markPresent($meeting)->assertStatus(200);
        $this->assertTrue($this->canVote());
        $this->assertContains($this->poll, $this->listed($this->blocked));

        $row = $meeting->attendance()->where('member_id', '99900000011')->first();
        $this->actingAs($this->adminUser(), 'admin')
            ->deleteJson('/admin/council-meetings/' . $meeting->id . '/attendance/' . $row->id)->assertStatus(200);
        $this->assertSame(0, $meeting->attendance()->count());
        $this->assertFalse($this->canVote());
    }

    public function test_scanning_ticks_and_only_the_arrived_member()
    {
        $this->tick(false);
        CouncilRosterMember::where('member_id', '99900000012')->update(['can_vote' => false]);

        $this->scan($this->openMeeting());

        $this->assertTrue($this->canVote());
        $this->assertSame([], $this->listed($this->free));
        $this->vote($this->blocked);
        $this->assertSame(1, $this->votes());
    }

    public function test_a_tick_taken_off_by_hand_stays_off_when_he_is_scanned_again()
    {
        $meeting = $this->openMeeting();
        $this->scan($meeting);
        $this->tick(false);

        $this->markPresent($meeting)->assertStatus(422); // already present

        $this->assertFalse($this->canVote());
    }

    public function test_unticked_member_gets_no_poll_and_cannot_vote()
    {
        $this->tick(false);

        $this->assertSame([], $this->listed($this->blocked));
        $this->assertSame(404, app(ApiController::class)->canIVoteToNationalCouncilPoll(
            tap(new Request(), fn($r) => $r->merge(['user' => AppUser::find($this->blocked)])), app(ApiRepository::class)
        ));

        $this->vote($this->blocked);
        $this->assertSame(0, $this->votes());
    }

    public function test_the_weight_stays_in_the_poll_and_others_still_vote()
    {
        $this->tick(false);

        $this->assertSame(11, (int) DB::table('council_national_poll_permissions')->where('poll_id', $this->poll)->sum('vote_weight'));
        $this->vote($this->free);
        $this->vote($this->offRoster); // on the poll's list but not on the roster: not affected
        $this->assertSame(2, $this->votes());
    }

    public function test_ticking_again_gives_the_vote_back()
    {
        $this->tick(false);
        $this->tick(true);

        $this->assertContains($this->poll, $this->listed($this->blocked));
        $this->vote($this->blocked);
        $this->assertSame(1, $this->votes());
    }

    public function test_a_vote_already_cast_is_kept()
    {
        $this->vote($this->blocked);
        $this->tick(false);

        $this->assertSame(1, $this->votes());
    }

    public function test_saving_without_the_field_and_importing_leave_the_tick_as_it_is()
    {
        $this->tick(false);

        $this->actingAs($this->adminUser(), 'admin')
            ->putJson('/admin/council-roster/' . $this->rosterId, ['weight' => 8])->assertStatus(200);
        (new CouncilRosterImport())->collection(collect([collect(['99900000011', '9'])]));

        $member = CouncilRosterMember::find($this->rosterId);
        $this->assertSame(9, (int) $member->weight);
        $this->assertFalse($member->can_vote);
    }

    public function test_the_roster_page_shows_the_tick()
    {
        $this->tick(false);

        $this->actingAs($this->adminUser(), 'admin')->get('/admin/council-roster')
            ->assertStatus(200)->assertSee('Can vote')->assertSee('class="f-vote"', false)
            // the filter, and each row carrying its saved tick for it
            ->assertSee('id="filterVote"', false)->assertSee('data-vote="yes"', false)->assertSee('data-vote="no"', false);
    }
}
