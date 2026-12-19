<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// CMS switches for the screenshot block of the production app (App Versions page):
//  - block_screenshots: ON by default = blocked for everyone, exactly as before; OFF = allowed for everyone.
//  - screenshot_allowed_members: member numbers (one per line) who may take screenshots even while the block is ON.
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('settings', 'block_screenshots')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->boolean('block_screenshots')->default(true);
            });
        }
        if (!Schema::hasColumn('settings', 'screenshot_allowed_members')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->text('screenshot_allowed_members')->nullable();
            });
        }
    }

    public function down()
    {
        foreach (['block_screenshots', 'screenshot_allowed_members'] as $column) {
            if (Schema::hasColumn('settings', $column)) {
                Schema::table('settings', function (Blueprint $table) use ($column) {
                    $table->dropColumn($column);
                });
            }
        }
    }
};
