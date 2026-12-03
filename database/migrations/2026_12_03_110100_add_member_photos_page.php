<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// "Uploaded photos" (2026-12-03): the page that lists the photos members uploaded in the app next to their party
// photo (fpm_users.PersonImage), to approve them for TWH. A top-level menu line, so one
// permission is enough. Keyed by `url` (page ids differ per server) and safe to run twice.
return new class extends Migration
{
    private const URL = 'admin.member-photos.index';

    public function up(): void
    {
        DB::transaction(function () {
            $pageId = DB::table('pages')->where('url', self::URL)->value('id');
            if ($pageId === null) {
                $pageId = DB::table('pages')->insertGetId([
                    'name' => 'Uploaded photos', 'url' => self::URL, 'logo' => 'fa fa-picture-o', 'is_parent' => 0, 'parent_id' => null,
                    'show_in_profile_form' => true, 'hide' => false, 'underline' => '', 'parameters' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $superId = DB::table('profiles')->where('name', 'Super Admin')->value('id');
            if ($superId !== null && !DB::table('profile_permissions')->where('profile_id', $superId)->where('page_id', $pageId)->exists()) {
                DB::table('profile_permissions')->insert(['profile_id' => $superId, 'page_id' => $pageId, 'level' => 'full', 'created_at' => now(), 'updated_at' => now()]);
            }
        });
    }

    public function down(): void
    {
        DB::transaction(function () {
            $pageId = DB::table('pages')->where('url', self::URL)->value('id');
            if ($pageId !== null) {
                DB::table('profile_permissions')->where('page_id', $pageId)->delete();
                DB::table('pages')->where('id', $pageId)->delete();
            }
        });
    }
};
