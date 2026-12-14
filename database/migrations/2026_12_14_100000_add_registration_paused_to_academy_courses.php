<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // FPM Academy (owner, 2026-12-14): the 5 real courses are shown in the app but their dates are not decided yet, so
    // nobody may register. Empty dates mean "open", so a tick is needed: while ticked the course says "date to be announced".
    public function up(): void
    {
        if (Schema::hasTable('academy_courses') && !Schema::hasColumn('academy_courses', 'registration_paused')) {
            Schema::table('academy_courses', function (Blueprint $t) {
                $t->boolean('registration_paused')->default(false)->after('seats');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('academy_courses', 'registration_paused')) {
            Schema::table('academy_courses', function (Blueprint $t) {
                $t->dropColumn('registration_paused');
            });
        }
    }
};
