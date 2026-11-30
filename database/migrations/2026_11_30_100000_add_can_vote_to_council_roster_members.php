<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Can vote" on the council roster: when it is off, the app is given no National Council poll for that member and a
// vote is refused. The member stays on every poll's voter list, so the weight still counts as "did not vote".
// Everybody starts with it off; marking a member present at a meeting turns it on (see CouncilMeetingAttendance).
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('council_roster_members', 'can_vote')) {
            Schema::table('council_roster_members', function (Blueprint $table) {
                $table->boolean('can_vote')->default(false)->after('is_active');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('council_roster_members', 'can_vote')) {
            Schema::table('council_roster_members', function (Blueprint $table) {
                $table->dropColumn('can_vote');
            });
        }
    }
};
