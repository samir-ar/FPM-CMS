<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A copy, refreshed automatically from FPM Connect (never typed by hand), of who has an ACTIVE FPM Connect account and
// what the account may do, keyed by member id. It decides only what the app SHOWS: FPM Connect checks the real
// permission again whenever the member opens or saves something.
return new class extends Migration {
    public function up()
    {
        Schema::create('connect_staff_access', function (Blueprint $table) {
            $table->id();
            $table->string('member_id', 32)->unique();        // clean form: digits, no leading zeros (App\Support\MemberId)
            $table->unsignedBigInteger('fpm_user_id');
            $table->json('roles');
            $table->json('perms');                             // {"minutes": {...}, "referrals": {...}}
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('local_department_id')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('connect_staff_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->boolean('ok');
            $table->unsignedInteger('rows')->default(0);
            $table->unsignedInteger('ambiguous')->default(0);
            $table->string('trigger', 20)->default('command');   // command | schedule | admin
            $table->string('message', 255)->nullable();           // why it was refused, never personal data
            $table->timestamp('ran_at')->useCurrent();
        });
    }

    public function down()
    {
        Schema::dropIfExists('connect_staff_sync_runs');
        Schema::dropIfExists('connect_staff_access');
    }
};
