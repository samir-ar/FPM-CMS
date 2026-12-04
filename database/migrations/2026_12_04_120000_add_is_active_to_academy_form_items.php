<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // FPM Academy questions can be HIDDEN in the app without deleting them (owner, 2026-12-04: "cv should be optional and
    // should be set in cms if optional or no or even if we display it or no"): hidden = not asked any more, but the answers
    // and files already sent stay in the registrations list and the spreadsheet.
    public function up(): void
    {
        if (Schema::hasTable('academy_form_items') && !Schema::hasColumn('academy_form_items', 'is_active')) {
            Schema::table('academy_form_items', function (Blueprint $t) {
                $t->boolean('is_active')->default(true)->after('required');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('academy_form_items', 'is_active')) {
            Schema::table('academy_form_items', function (Blueprint $t) {
                $t->dropColumn('is_active');
            });
        }
    }
};
