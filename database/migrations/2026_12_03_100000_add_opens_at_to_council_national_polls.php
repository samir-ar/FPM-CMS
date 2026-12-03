<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // When voting in a National Council poll starts (optional, added 2026-12-03). A published poll is shown in the
    // app straight away; before this time it says when voting starts and nobody can vote (the server refuses).
    // Empty = voting is open as soon as the poll is published, as before.
    public function up(): void
    {
        if (Schema::hasTable('council_national_polls') && !Schema::hasColumn('council_national_polls', 'opens_at')) {
            Schema::table('council_national_polls', function (Blueprint $table) {
                $table->dateTime('opens_at')->nullable()->after('is_published');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('council_national_polls', 'opens_at')) {
            Schema::table('council_national_polls', function (Blueprint $table) {
                $table->dropColumn('opens_at');
            });
        }
    }
};
