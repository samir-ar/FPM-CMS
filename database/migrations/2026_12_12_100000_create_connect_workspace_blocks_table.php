<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "FPM Workspace off" switch per member (2026-12-12), set on the FPM Connect Access page. A row here hides the whole Workspace in the app
// for that member even when FPM Connect allows them. Kept apart from connect_staff_access on purpose: that table is rebuilt from FPM
// Connect at every refresh (rows come and go), this one is only ever changed by an admin.
return new class extends Migration {
    public function up()
    {
        Schema::create('connect_workspace_blocks', function (Blueprint $table) {
            $table->id();
            $table->string('member_id', 32)->unique();   // clean form, as in connect_staff_access
            $table->unsignedBigInteger('blocked_by')->nullable();   // the admin who switched it off
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('connect_workspace_blocks');
    }
};
