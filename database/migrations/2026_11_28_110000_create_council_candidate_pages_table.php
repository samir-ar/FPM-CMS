<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// What the candidates screen shows for a poll candidate: the text of their page and their place on that screen.
// Keyed by poll + member number (not by the answer row) so it survives editing the poll's candidates.
// The order here is ONLY for the candidates screen; the app and the results are not affected.
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('council_candidate_pages')) {
            Schema::create('council_candidate_pages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('poll_id');
                $table->string('member_id', 30);
                $table->unsignedSmallInteger('screen_order')->nullable();
                $table->longText('content')->nullable();
                $table->timestamps();
                $table->unique(['poll_id', 'member_id'], 'ccp_poll_member_unique');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('council_candidate_pages');
    }
};
