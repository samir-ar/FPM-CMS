<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// "Apply For Membership" inside the app (2026-12-19): the short form is stored here and e-mailed to the addresses set on
// the CMS page "Membership Applications" (settings.membership_apply_emails). The CMS page is keyed by url like the others
// (page ids differ between local / staging / production): Super Admin gets Full, and every profile that already has the
// Community Posts page gets the same level.
return new class extends Migration
{
    private const URL = 'admin.membership-applications.index';

    public function up(): void
    {
        if (!Schema::hasTable('membership_applications')) {
            Schema::create('membership_applications', function (Blueprint $table) {
                $table->id();
                $table->string('first_name', 100);
                $table->string('father_name', 100);
                $table->string('last_name', 100);
                $table->string('mother_name', 150);
                $table->date('birth_date');
                $table->string('gender', 10);
                $table->string('phone', 30);
                $table->string('email', 150);
                $table->string('member_type', 15);          // committed | supporter
                $table->string('reg_district', 100)->nullable();
                $table->string('reg_town', 100)->nullable();
                $table->string('res_country', 100);
                $table->string('res_district', 100)->nullable();
                $table->string('res_town', 100)->nullable();
                $table->string('referrer_name', 150)->nullable();
                $table->string('referrer_phone', 30)->nullable();
                $table->string('status', 15)->default('new'); // new | handled
                $table->text('note')->nullable();
                $table->string('ip', 45)->nullable();
                $table->boolean('mail_sent')->default(false);
                $table->timestamps();
                $table->index('status');
                $table->index('phone');
            });
        }

        if (!Schema::hasColumn('settings', 'membership_apply_emails')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->text('membership_apply_emails')->nullable();
            });
        }

        DB::transaction(function () {
            $refId = DB::table('pages')->where('url', 'admin.community-posts.index')->value('id');
            // menu group "Members" (owner 2026-12-20); ids differ per environment, so by name; fall back to the group of Community Posts
            $parentId = DB::table('pages')->where('name', 'Members')->where('is_parent', 1)->value('id')
                ?: ($refId ? DB::table('pages')->where('id', $refId)->value('parent_id') : null);
            $superId = DB::table('profiles')->where('name', 'Super Admin')->value('id');

            $pageId = DB::table('pages')->where('url', self::URL)->value('id');
            if ($pageId === null) {
                $pageId = DB::table('pages')->insertGetId([
                    'name' => 'Membership Applications', 'url' => self::URL, 'logo' => 'fa fa-user-plus', 'is_parent' => 0,
                    'parent_id' => $parentId, 'show_in_profile_form' => true, 'hide' => false, 'underline' => '', 'parameters' => '',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            $grants = [];
            if ($refId !== null) {
                foreach (DB::table('profile_permissions')->where('page_id', $refId)->get() as $row) {
                    $grants[$row->profile_id] = $row->level;
                }
            }
            if ($superId !== null) {
                $grants[$superId] = 'full';
            }
            foreach ($grants as $profileId => $level) {
                if (!DB::table('profile_permissions')->where('profile_id', $profileId)->where('page_id', $pageId)->exists()) {
                    DB::table('profile_permissions')->insert(['profile_id' => $profileId, 'page_id' => $pageId, 'level' => $level, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });
    }

    public function down(): void
    {
        $pageId = DB::table('pages')->where('url', self::URL)->value('id');
        if ($pageId !== null) {
            DB::table('profile_permissions')->where('page_id', $pageId)->delete();
            DB::table('pages')->where('id', $pageId)->delete();
        }
        if (Schema::hasColumn('settings', 'membership_apply_emails')) {
            Schema::table('settings', function (Blueprint $table) {
                $table->dropColumn('membership_apply_emails');
            });
        }
        Schema::dropIfExists('membership_applications');
    }
};
