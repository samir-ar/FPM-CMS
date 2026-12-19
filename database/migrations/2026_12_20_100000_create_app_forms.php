<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Forms (2026-12-20): Google-Forms-like questionnaires the owner builds in the CMS and members answer in the app.
// Separate from the polls (which are untouched). Sections, questions (one answer / several / short text / paragraph /
// number), a jump per answer, an audience (all members or chosen groups), anonymous option, results + export.
// The CMS page "Forms" is keyed by url (page ids differ between local / staging / production): Super Admin gets Full and
// every profile that already has the Polls page gets the same level.
return new class extends Migration
{
    private const URL = 'admin.forms.index';

    public function up(): void
    {
        if (!Schema::hasTable('app_forms')) {
            Schema::create('app_forms', function (Blueprint $table) {
                $table->id();
                $table->string('title', 191);
                $table->text('description')->nullable();
                $table->text('thank_you')->nullable();
                $table->boolean('is_published')->default(false);
                $table->string('audience', 10)->default('all');   // all | groups
                $table->boolean('is_anonymous')->default(false);
                $table->dateTime('closes_at')->nullable();
                $table->timestamps();
            });
            Schema::create('app_form_groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('form_id');
                $table->unsignedBigInteger('group_id');
                $table->unique(['form_id', 'group_id']);
            });
            Schema::create('app_form_sections', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('form_id')->index();
                $table->unsignedInteger('position');
                $table->string('title', 191)->nullable();
                $table->text('description')->nullable();
                $table->string('next_type', 10)->default('next');  // next | section | submit
                $table->unsignedBigInteger('next_section_id')->nullable();
            });
            Schema::create('app_form_questions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('form_id')->index();
                $table->unsignedBigInteger('section_id')->index();
                $table->unsignedInteger('position');
                $table->string('type', 12);                        // single | multiple | text | paragraph | number
                $table->text('label');
                $table->text('help')->nullable();
                $table->boolean('required')->default(false);
                $table->unsignedSmallInteger('max_choices')->nullable();
                $table->decimal('min_value', 14, 2)->nullable();
                $table->decimal('max_value', 14, 2)->nullable();
            });
            Schema::create('app_form_options', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('question_id')->index();
                $table->unsignedInteger('position');
                $table->string('label', 500);
                $table->boolean('allows_text')->default(false);    // "other: write it"
                $table->string('goto_type', 10)->default('default'); // default | section | submit
                $table->unsignedBigInteger('goto_section_id')->nullable();
            });
            Schema::create('app_form_responses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('form_id');
                $table->char('member_hash', 64);                   // who answered (HMAC): one answer per member, even when anonymous
                $table->unsignedBigInteger('app_user_id')->nullable(); // empty when the form is anonymous
                $table->string('member_id', 30)->nullable();           // empty when the form is anonymous
                $table->timestamp('created_at')->nullable();
                $table->unique(['form_id', 'member_hash']);
            });
            Schema::create('app_form_answers', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('response_id')->index();
                $table->unsignedBigInteger('question_id')->index();
                $table->unsignedBigInteger('option_id')->nullable()->index();
                $table->text('text')->nullable();
                $table->decimal('number', 14, 2)->nullable();
            });
        }

        DB::transaction(function () {
            $refId = DB::table('pages')->where('url', 'admin.polls.index')->value('id');
            $parentId = $refId ? DB::table('pages')->where('id', $refId)->value('parent_id') : null;
            $superId = DB::table('profiles')->where('name', 'Super Admin')->value('id');

            $pageId = DB::table('pages')->where('url', self::URL)->value('id');
            if ($pageId === null) {
                $pageId = DB::table('pages')->insertGetId([
                    'name' => 'Forms', 'url' => self::URL, 'logo' => 'fa fa-list-alt', 'is_parent' => 0,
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
        foreach (['app_form_answers', 'app_form_responses', 'app_form_options', 'app_form_questions', 'app_form_sections', 'app_form_groups', 'app_forms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
