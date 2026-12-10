<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// "FPM Connect Access" (2026-12-10): a line under Administration with a "Refresh now" button for the list of members who
// may see Minutes and Referrals in the app. Keyed by `url` (page ids differ per server) and safe to run twice.
// Only Super Admin gets it; an admin can give it to other profiles on the Profile form.
return new class extends Migration
{
    private const URL = 'admin.connect-access.index';

    public function up(): void
    {
        DB::transaction(function () {
            $parentId = DB::table('pages')->where('name', 'Administration')->where('is_parent', 1)->value('id');
            $pageId = DB::table('pages')->where('url', self::URL)->value('id');
            if ($pageId === null) {
                $pageId = DB::table('pages')->insertGetId([
                    'name' => 'FPM Connect Access', 'url' => self::URL, 'logo' => 'fa fa-refresh', 'is_parent' => 0, 'parent_id' => $parentId,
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
