<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\CouncilMeetingsController;
use App\Http\Controllers\Admin\CouncilRosterController;
use App\Http\Controllers\Admin\NationalCouncilPollController;
use App\Imports\InternalElectionAllowedVotersImport;
use App\Imports\PermittedUsersNationalCouncilPollImport;
use App\V2\CouncilMeeting;
use App\V2\CouncilNationalPoll;
use App\V2\CouncilRosterMember;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Feature\NationalCouncil\CouncilTestCase;

// Wherever a member id is typed or imported it is stored in ONE form: no leading zeros.
class MemberIdEverywhereTest extends CouncilTestCase
{
    private function ajax(array $data = []): Request
    {
        return Request::create('/x', 'POST', $data, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    }

    public function test_adding_a_roster_member_typed_with_a_zero_stores_the_clean_id_and_finds_the_twin(): void
    {
        [$id] = $this->sampleMemberIds(1);
        $ctrl = app(CouncilRosterController::class);

        $this->assertSame(200, $ctrl->store($this->ajax(['member_id' => '0' . $id, 'weight' => 3]))->getStatusCode());
        $this->assertSame([$id], CouncilRosterMember::pluck('member_id')->map(fn($v) => (string) $v)->intersect([$id, '0' . $id])->values()->all());
        $this->assertSame(0, CouncilRosterMember::where('member_id', '0' . $id)->count(), 'nothing stored with the zero');

        $this->assertSame(422, $ctrl->store($this->ajax(['member_id' => $id, 'weight' => 3]))->getStatusCode(), 'the same member again, without the zero, is refused');
    }

    public function test_manual_attendance_typed_with_a_zero_matches_the_roster(): void
    {
        [$id] = $this->sampleMemberIds(1);
        CouncilRosterMember::create(['member_id' => $id, 'weight' => 4]);
        $m = new CouncilMeeting(['title' => 'T zero', 'is_active' => true]);
        $m->freezeFromRoster();
        $m->save();
        $ctrl = app(CouncilMeetingsController::class);

        $this->assertSame(200, $ctrl->storeAttendance($this->ajax(['member_id' => '0' . $id]), $m->id)->getStatusCode());
        $this->assertSame([$id], $m->attendance()->pluck('member_id')->map(fn($v) => (string) $v)->all());
        $this->assertSame(422, $ctrl->storeAttendance($this->ajax(['member_id' => $id]), $m->id)->getStatusCode(), 'already present');
    }

    public function test_adding_a_poll_voter_typed_with_a_zero_stores_the_clean_id(): void
    {
        [$id] = $this->sampleMemberIds(1);
        $poll = CouncilNationalPoll::find(DB::table('council_national_polls')->insertGetId(['title' => 'T poll zero', 'created_at' => now(), 'updated_at' => now()]));
        $ctrl = app(NationalCouncilPollController::class);

        $this->assertSame(200, $ctrl->addVoter($this->ajax(['member_id' => '0' . $id, 'weight' => 2]), $poll->id)->getStatusCode());
        $this->assertSame([$id], DB::table('council_national_poll_permissions')->where('poll_id', $poll->id)->pluck('member_id')->all());
        $this->assertSame(422, $ctrl->addVoter($this->ajax(['member_id' => $id, 'weight' => 2]), $poll->id)->getStatusCode(), 'twice is refused');
    }

    public function test_excel_imports_store_the_clean_id(): void
    {
        [$id] = $this->sampleMemberIds(1);

        // council poll voters
        $poll = CouncilNationalPoll::find(DB::table('council_national_polls')->insertGetId(['title' => 'T poll import', 'created_at' => now(), 'updated_at' => now()]));
        (new PermittedUsersNationalCouncilPollImport($poll->id))->collection(collect([collect(['0' . $id, '3'])]));
        $this->assertSame([$id], DB::table('council_national_poll_permissions')->where('poll_id', $poll->id)->pluck('member_id')->all());

        // internal election voters (cells are never stored with a zero)
        $electionId = DB::table('internal_elections')->insertGetId(['title' => 'T zero', 'created_at' => now(), 'updated_at' => now()]);
        (new InternalElectionAllowedVotersImport($electionId))->collection(collect([collect(['00' . $id])]));
        $this->assertSame([$id], DB::table('internal_election_permissions')->where('election_id', $electionId)->pluck('member_id')->all());
    }

    public function test_the_app_users_upload_saves_the_member_name_and_phone_with_a_clean_id_and_skips_twins(): void
    {
        $newId = '5609' . random_int(100000, 999999);
        $phone = '96170' . random_int(100000, 999999);
        $import = new \App\Imports\UsersImport();

        $import->collection(collect([collect(['0' . $newId, 'T import name', '+' . $phone])]));

        $rows = DB::table('app_users')->whereRaw("TRIM(LEADING '0' FROM member_id) = ?", [$newId])->get();
        $this->assertCount(1, $rows);
        $this->assertSame($newId, $rows[0]->member_id, 'clean id');
        $this->assertSame('T import name', $rows[0]->name);
        $this->assertSame($phone, $rows[0]->phone_number, 'phone without the plus');

        // the same member again, typed either way, is not added twice
        $import->collection(collect([collect([$newId, 'T import name', $phone]), collect(['00' . $newId, 'T import name', $phone])]));
        $this->assertSame(1, DB::table('app_users')->whereRaw("TRIM(LEADING '0' FROM member_id) = ?", [$newId])->count());
    }
}
