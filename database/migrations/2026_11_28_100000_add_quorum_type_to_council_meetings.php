<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Which quorum a National Council meeting needs, chosen when it is created: half + 1 ("majority") or
// two-thirds ("two_thirds"). Meetings created before this keep half + 1.
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('council_meetings', 'quorum_type')) {
            Schema::table('council_meetings', function (Blueprint $table) {
                $table->string('quorum_type', 20)->default('majority')->after('total_weight');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('council_meetings', 'quorum_type')) {
            Schema::table('council_meetings', function (Blueprint $table) {
                $table->dropColumn('quorum_type');
            });
        }
    }
};
