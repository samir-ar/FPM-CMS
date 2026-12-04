<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// FPM Academy (owner, 2026-12-03): courses shown in the app (Connect > FPM Academy) like posts with a brochure; a member or
// a guest registers; every registration is e-mailed, with the person's details, to the addresses set on the course.
// Everything is managed in the CMS: the course, extra information lines shown in the app, and extra questions on the
// registration form.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('academy_courses')) {
            Schema::create('academy_courses', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->string('title', 255);
                $t->string('summary', 255)->nullable();                  // the short line under the title in the list (e.g. the dates)
                $t->text('description')->nullable();                     // the full text on the course screen
                $t->string('place', 255)->nullable();
                $t->text('info_json')->nullable();                       // [{label, value}] extra information lines shown in the app
                $t->string('image_path', 255)->nullable();               // the brochure picture (private disk, served by the API)
                $t->string('pdf_path', 255)->nullable();                 // the brochure PDF (optional)
                $t->string('pdf_name', 191)->nullable();
                $t->string('audience', 8)->default('all');               // all (members + guests) | members
                $t->dateTime('registration_opens_at')->nullable();       // empty = open as soon as published
                $t->dateTime('registration_closes_at')->nullable();      // empty = no closing time
                $t->unsignedInteger('seats')->nullable();                // empty = no limit
                $t->text('notify_emails')->nullable();                   // who receives every registration
                $t->boolean('is_published')->default(false);
                $t->unsignedInteger('sort_order')->default(0);
                $t->timestamps();
                $t->softDeletes();
                $t->index(['is_published', 'sort_order']);
            });
        }

        if (!Schema::hasTable('academy_form_items')) {
            Schema::create('academy_form_items', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->unsignedBigInteger('course_id')->index();
                $t->string('key', 40);                                   // q_xxxxxxxx
                $t->string('label', 255);
                $t->text('hint')->nullable();
                $t->string('input', 10)->default('text');                // text | textarea | dropdown | file
                $t->text('options')->nullable();                         // dropdown: one choice per line
                $t->boolean('required')->default(false);
                $t->unsignedInteger('sort_order')->default(0);
                $t->timestamps();
                $t->unique(['course_id', 'key']);
            });
        }

        if (!Schema::hasTable('academy_registrations')) {
            Schema::create('academy_registrations', function (Blueprint $t) {
                $t->engine = 'InnoDB';
                $t->id();
                $t->unsignedBigInteger('course_id')->index();
                $t->unsignedBigInteger('user_id')->nullable();           // app_users.id (members)
                $t->string('member_id', 32)->nullable();
                $t->boolean('is_guest')->default(false);
                $t->string('name', 191)->nullable();
                $t->string('phone', 32)->nullable();
                $t->string('email', 191)->nullable();
                $t->string('district', 191)->nullable();
                $t->string('town', 191)->nullable();
                $t->longText('answers_json')->nullable();                // [{key, label, value}] answers to the CMS questions
                $t->text('files_json')->nullable();                      // [{key, label, path, name, size}] uploaded files (private disk)
                $t->string('device_id', 191)->nullable();
                $t->string('hardware_id', 191)->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamps();
                $t->index(['course_id', 'member_id']);
                $t->index(['course_id', 'phone']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('academy_registrations');
        Schema::dropIfExists('academy_form_items');
        Schema::dropIfExists('academy_courses');
    }
};
