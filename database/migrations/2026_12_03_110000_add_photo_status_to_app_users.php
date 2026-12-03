<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // The photo a member uploaded in the app (app_users.custom_image) and where it stands (owner, 2026-12-03):
    //   0 = nothing approved (no photo, or a photo waiting on the "Uploaded photos" page)
    //   1 = approved on the "Uploaded photos" page
    //   2 = synced to TWH: set by the TWH developer once the approved photo is in TWH (they take status 1, put it in TWH,
    //       then set 2). A new upload or removing the photo puts it back to 0.
    public function up(): void
    {
        if (Schema::hasTable('app_users') && !Schema::hasColumn('app_users', 'photo_status')) {
            Schema::table('app_users', function (Blueprint $table) {
                $table->unsignedTinyInteger('photo_status')->default(0)->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('app_users', 'photo_status')) {
            Schema::table('app_users', function (Blueprint $table) {
                $table->dropIndex(['photo_status']);
                $table->dropColumn('photo_status');
            });
        }
    }
};
