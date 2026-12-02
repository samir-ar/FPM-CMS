<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Push through Firebase (FCM): the new app version sends its Firebase device token here instead of a OneSignal id.
// `player_id` (OneSignal) stays for members still on an older app version; a member has one or the other.
// `push_language` ('ar' / 'en') is the language the member uses in the app: Firebase, unlike OneSignal, does not
// choose the Arabic or English text by itself, so the server picks it per device.
return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasColumn('app_users', 'fcm_token')) {
            Schema::table('app_users', function (Blueprint $table) {
                $table->string('fcm_token', 255)->nullable()->after('player_id');
                $table->index('fcm_token', 'app_users_fcm_token_index');
            });
        }

        if (!Schema::hasColumn('app_users', 'push_language')) {
            Schema::table('app_users', function (Blueprint $table) {
                $table->string('push_language', 8)->nullable()->after('fcm_token');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('app_users', 'push_language')) {
            Schema::table('app_users', function (Blueprint $table) {
                $table->dropColumn('push_language');
            });
        }

        if (Schema::hasColumn('app_users', 'fcm_token')) {
            Schema::table('app_users', function (Blueprint $table) {
                $table->dropIndex('app_users_fcm_token_index');
                $table->dropColumn('fcm_token');
            });
        }
    }
};
