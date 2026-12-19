<?php


//use App\Http\Controllers\Admin\TransactionController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;

// Several `pages` rows were inserted independently on local/staging/production
// (different history, different pre-existing row counts at insert time), so
// their auto-increment ids genuinely differ per environment - confirmed for
// Business Types/Community Posts/Directory Members/Legislative Doc Categories/
// Profiles (2026-10-20). A hardcoded literal page-perm id is only safe for
// pages whose id is known to match everywhere; for anything newer or ever
// found to drift, resolve it by its stable `url` column instead.
if (!function_exists('pagePermByUrl')) {
    // Guarded: this file gets `require`d more than once within a single
    // PHP process on at least one environment (confirmed on staging 2026-10-20,
    // root cause not identified - likely a package or custom provider that
    // reloads route files outside Laravel's normal RouteServiceProvider
    // flow) - a bare function declaration here fatals with "Cannot redeclare"
    // the second time through.
    function pagePermByUrl(string $url, string $level): string
    {
        static $cache = [];
        if (!array_key_exists($url, $cache)) {
            $cache[$url] = DB::table('pages')->where('url', $url)->value('id');
        }
        return 'page-perm:' . ($cache[$url] ?? 0) . ',' . $level;
    }
}

// ANY of several pages (a helper route shared by sibling pages): 'page-perm:51|52|53,view' passes when one of them does.
if (!function_exists('pagePermByUrls')) {
    function pagePermByUrls(array $urls, string $level): string
    {
        $ids = array_map(fn ($u) => (int) explode(',', explode(':', pagePermByUrl($u, $level))[1])[0], $urls);

        return 'page-perm:' . implode('|', $ids) . ',' . $level;
    }
}

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::get("/support", function () {
    return view('support');
});

Route::get('/privacy', function () {
    return view('privacy');
});

Route::get('/', function () {
    return view('welcome');
});

Route::get('/news/{id}', 'HomeController@showNews')->name('news.show');
Route::get('/events/{id}', 'HomeController@showEvent')->name('events.show');

// Served as explicit routes (not static files) so this works regardless of
// whether the webserver's config blocks dotfile paths like .well-known —
// a known common nginx default. Required for Android App Links / iOS
// Universal Links to open shared news links directly in the app.
Route::get('/.well-known/assetlinks.json', function () {
    return response()->json([
        [
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => 'com.microbits.fpm',
                'sha256_cert_fingerprints' => [
                    'FD:F7:7C:C8:85:18:CA:FA:37:BB:43:03:18:7B:94:D6:D9:01:BA:02:7A:3D:58:57:69:A8:13:C4:4C:C8:11:04',
                ],
            ],
        ],
    ]);
});

Route::get('/.well-known/apple-app-site-association', function () {
    return response()->json([
        'applinks' => [
            'apps' => [],
            'details' => [
                [
                    'appID' => 'Q9F8568DCD.com.microbits.fpm',
                    'paths' => ['/news/*', '/events/*'],
                ],
            ],
        ],
    ]);
});

Route::group(['middleware' => [], 'prefix' => 'webview', 'as' => 'webview.'], function () {
    Route::get('faqs', 'HomeController@faqs');
});

// Standalone turnout-only page, deliberately outside auth:admin and the
// Profile/page-perm system entirely - see ElectionProgressPublicController
// for why. Gated by its own username+password login, not a bare link.
Route::get('election-progress', 'ElectionProgressPublicController@loginForm')->name('election-progress.index');
Route::post('election-progress/login', 'ElectionProgressPublicController@login')->name('election-progress.login');
Route::post('election-progress/logout', 'ElectionProgressPublicController@logout')->name('election-progress.logout');
Route::get('election-progress/{electionId}', 'ElectionProgressPublicController@show')->name('election-progress.show');
Route::get('election-progress/{electionId}/towns', 'ElectionProgressPublicController@progressTowns')->name('election-progress.towns');

Route::group(['middleware' => ['my-auth', 'fpm-auth']], function () {
    Route::get('tracker', 'TrackingModuleController@getCondidates');
});

Route::group(['middleware' => 'auth:admin', 'namespace' => 'Admin', 'prefix' => 'admin', 'as' => 'admin.'], function () {
    // Page id 0 ("Dashboards" in the Profile form) was never actually
    // enforced here - found 2026-11-10 alongside the login-redirect fix,
    // same class of gap as the unprotected add-user route above.
    Route::get('/', 'UserActivityController@index')->name('dashboard')->middleware('page-perm:0,view');

    //Route::get('/', 'ProfileController@editForm')->name('dashboard');
    Route::resource('profile', 'ProfileController', ['only' => ['edit', 'update']]);
    Route::get('change-password', 'ProfileController@changePasswordForm')->name('change_password_form');
    Route::post('change-password', 'ProfileController@changePassword')->name('change_password');
    Route::post('reset-password', 'ProfileController@resetPassword')->name('reset_password');
    // Creates a new admin account - a second, legacy entry point alongside
    // Administrators -> Add Admin. Found completely unprotected 2026-10-20
    // (no page-perm at all) while auditing the rest of the permission
    // system - any logged-in admin could reach this regardless of their
    // Profile. Gated under the same permission as managing administrators.
    Route::get('add-user', 'ProfileController@addUserForm')->name('add_user_form')->middleware(pagePermByUrl('admin.add_user_form', 'full'));
    Route::post('add-user', 'ProfileController@addUser')->name('add_user')->middleware(pagePermByUrl('admin.add_user_form', 'full'));

    //App users
    // page 8 (APP USERS). Pilot for the new Profile permission system.
    Route::get('users/import', 'UsersController@importCreate')->name('users.import.create')->middleware('page-perm:8,full');
    Route::get('users/qr-code', 'UsersController@qr_code')->name('users.qr-code.create')->middleware('page-perm:8,full');
    Route::post('users/qr-code/store', 'UsersController@qr_code_store')->name('users.qr-code.store')->middleware('page-perm:8,full');
    Route::post('users/import/store', 'UsersController@importStore')->name('users.import.store')->middleware('page-perm:8,full');
    Route::get('users/export', 'UsersController@export')->name('users.export')->middleware('page-perm:8,view');
    Route::get('users/installation-report', 'UsersController@installationReport')->name('users.installation-report')->middleware('page-perm:8,view');
    // Login limits: see / reset the app-login counters (code requests, wrong codes) for one member or for everybody
    Route::get('connect-access', 'ConnectAccessController@index')->name('connect-access.index')->middleware(pagePermByUrl('admin.connect-access.index', 'view'));
    Route::post('connect-access/workspace-all', 'ConnectAccessController@workspaceAll')->name('connect-access.workspace-all')->middleware(pagePermByUrl('admin.connect-access.index', 'full'));
    Route::post('connect-access/workspace', 'ConnectAccessController@workspace')->name('connect-access.workspace')->middleware(pagePermByUrl('admin.connect-access.index', 'full'));
    Route::post('connect-access/refresh', 'ConnectAccessController@refresh')->name('connect-access.refresh')->middleware(pagePermByUrl('admin.connect-access.index', 'full'));
    Route::get('users/login-limits', 'LoginLimitsController@index')->name('users.login-limits')->middleware(pagePermByUrl('admin.users.login-limits', 'full'));
    Route::post('users/login-limits/reset-member', 'LoginLimitsController@resetMember')->name('users.login-limits.reset-member')->middleware(pagePermByUrl('admin.users.login-limits', 'full'));
    Route::post('users/login-limits/reset-all', 'LoginLimitsController@resetAll')->name('users.login-limits.reset-all')->middleware(pagePermByUrl('admin.users.login-limits', 'full'));
    Route::get('users/{id}/toggle-scan-checkin', 'UsersController@toggleScanCheckin')->name('users.toggle-scan-checkin')->middleware('page-perm:8,full');

    Route::resource('users', 'UsersController')->only(['index'])->middleware('page-perm:8,view');
    Route::resource('users', 'UsersController')->except(['index'])->middleware('page-perm:8,full');
    //Administrators — page 4
    Route::resource('admins', 'AdminsController')->middleware(pagePermByUrl('admin.admins.index', 'full'));
    Route::resource('profiles', 'ProfilesController')->middleware(pagePermByUrl('admin.profiles.index', 'full'));

    //Representatives Positions — child of Representatives, page 31
    Route::resource('representative-positions', 'RepresentativePositionController')->middleware(pagePermByUrl('admin.representative-positions.index', 'full'));

    //Store Analytics (iOS + Android) — page 92
    Route::get('store-analytics', 'StoreAnalyticsController@index')->name('store-analytics.index')->middleware('page-perm:92,view');

    //App Versions - Force Updates — page 64
    Route::get('app-versions', 'AppVersionsController@edit')->name('app-versions.edit')->middleware('page-perm:64,full');
    Route::put('app-versions/update', 'AppVersionsController@update')->name('app-versions.update')->middleware('page-perm:64,full');
    /*     Route::resource('app-versions', 'AppVersionsController')->only([
        'update', 'edit'
    ]); */

    //Faqs — pages 10 (FAQ Categories), 13 (FAQ)
    Route::resource('faqsCategories', 'FaqsCategoriesController')->middleware('page-perm:10,full');
    Route::resource('faqs', 'FaqsController')->middleware('page-perm:13,full');

    //Legislative Docs (العمل التشريعي) — page 69
    Route::get('legislative-docs', 'LegislativeDocsController@index')->name('legislative-docs.index')->middleware('page-perm:69,view');
    Route::get('legislative-docs/create', 'LegislativeDocsController@create')->name('legislative-docs.create')->middleware('page-perm:69,full');
    Route::post('legislative-docs', 'LegislativeDocsController@store')->name('legislative-docs.store')->middleware('page-perm:69,full');
    Route::get('legislative-docs/{id}/edit', 'LegislativeDocsController@edit')->name('legislative-docs.edit')->middleware('page-perm:69,full');
    Route::put('legislative-docs/{id}', 'LegislativeDocsController@update')->name('legislative-docs.update')->middleware('page-perm:69,full');
    Route::delete('legislative-docs/{id}', 'LegislativeDocsController@destroy')->name('legislative-docs.destroy')->middleware('page-perm:69,full');
    Route::resource('legislative-doc-categories', 'LegislativeDocCategoriesController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.legislative-doc-categories.index', 'full'));
    Route::resource('legislative-doc-categories', 'LegislativeDocCategoriesController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.legislative-doc-categories.index', 'view'));
    Route::resource('legislative-doc-subcategories', 'LegislativeDocSubcategoriesController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.legislative-doc-subcategories.index', 'full'));
    Route::resource('legislative-doc-subcategories', 'LegislativeDocSubcategoriesController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.legislative-doc-subcategories.index', 'view'));

    //National Plans (الخطط الوطنية المقدمة) — page 70
    Route::get('national-plans', 'NationalPlansController@index')->name('national-plans.index')->middleware('page-perm:70,view');
    Route::get('national-plans/create', 'NationalPlansController@create')->name('national-plans.create')->middleware('page-perm:70,full');
    Route::post('national-plans', 'NationalPlansController@store')->name('national-plans.store')->middleware('page-perm:70,full');
    Route::get('national-plans/{id}/edit', 'NationalPlansController@edit')->name('national-plans.edit')->middleware('page-perm:70,full');
    Route::put('national-plans/{id}', 'NationalPlansController@update')->name('national-plans.update')->middleware('page-perm:70,full');
    Route::delete('national-plans/{id}', 'NationalPlansController@destroy')->name('national-plans.destroy')->middleware('page-perm:70,full');

    //Internal Organization (التنظيم الداخلي) — page 68
    Route::get('internal-org', 'InternalOrgController@index')->name('internal-org.index')->middleware('page-perm:68,view');
    Route::post('internal-org', 'InternalOrgController@update')->name('internal-org.update')->middleware('page-perm:68,full');

    //Political Work — page 65
    Route::get('political-work', 'PoliticalWorkController@index')->name('political-work.index')->middleware('page-perm:65,view');
    Route::get('political-work-create', 'PoliticalWorkController@create')->name('political-work.create')->middleware('page-perm:65,full');
    Route::post('political-work-store', 'PoliticalWorkController@store')->name('political-work.store')->middleware('page-perm:65,full');
    Route::get('political-work-edit/{id}', 'PoliticalWorkController@edit')->name('political-work.edit')->middleware('page-perm:65,full');
    Route::put('political-work-update/{id}', 'PoliticalWorkController@update')->name('political-work.update')->middleware('page-perm:65,full');
    Route::delete('political-work-destroy/{id}', 'PoliticalWorkController@destroy')->name('political-work.destroy')->middleware('page-perm:65,full');

    //Mukhtars (مخاتير) — page 67
    Route::get('mukhtars', 'MukhtarsController@index')->name('mukhtars.index')->middleware('page-perm:67,view');
    Route::get('mukhtars/create', 'MukhtarsController@create')->name('mukhtars.create')->middleware('page-perm:67,full');
    Route::post('mukhtars', 'MukhtarsController@store')->name('mukhtars.store')->middleware('page-perm:67,full');
    Route::get('mukhtars/{id}/edit', 'MukhtarsController@edit')->name('mukhtars.edit')->middleware('page-perm:67,full');
    Route::put('mukhtars/{id}', 'MukhtarsController@update')->name('mukhtars.update')->middleware('page-perm:67,full');
    Route::delete('mukhtars/{id}', 'MukhtarsController@destroy')->name('mukhtars.destroy')->middleware('page-perm:67,full');
    Route::get('mukhtars-import', 'MukhtarsController@importForm')->name('mukhtars.import-form')->middleware('page-perm:67,full');
    Route::post('mukhtars-import', 'MukhtarsController@importStore')->name('mukhtars.import-store')->middleware('page-perm:67,full');
    Route::get('mukhtars-template', 'MukhtarsController@downloadTemplate')->name('mukhtars.template')->middleware('page-perm:67,view');

    //Municipality Members (بلديات / مخاتير) — page 66
    Route::get('municipality-members', 'MunicipalityMembersController@index')->name('municipality-members.index')->middleware('page-perm:66,view');
    Route::get('municipality-members/create', 'MunicipalityMembersController@create')->name('municipality-members.create')->middleware('page-perm:66,full');
    Route::post('municipality-members', 'MunicipalityMembersController@store')->name('municipality-members.store')->middleware('page-perm:66,full');
    Route::get('municipality-members/{id}/edit', 'MunicipalityMembersController@edit')->name('municipality-members.edit')->middleware('page-perm:66,full');
    Route::put('municipality-members/{id}', 'MunicipalityMembersController@update')->name('municipality-members.update')->middleware('page-perm:66,full');
    Route::delete('municipality-members/{id}', 'MunicipalityMembersController@destroy')->name('municipality-members.destroy')->middleware('page-perm:66,full');
    Route::get('municipality-members-import', 'MunicipalityMembersController@importForm')->name('municipality-members.import-form')->middleware('page-perm:66,full');
    Route::post('municipality-members-import', 'MunicipalityMembersController@importStore')->name('municipality-members.import-store')->middleware('page-perm:66,full');
    Route::get('municipality-members-template', 'MunicipalityMembersController@downloadTemplate')->name('municipality-members.template')->middleware('page-perm:66,view');

    // FPM Talent (the redesigned Competency Platform): each page has its own permission line on the Profile form
    Route::get('talent-tracks', 'TalentTracksController@index')->name('talent-tracks.index')->middleware(pagePermByUrl('admin.talent-tracks.index', 'view'));
    Route::post('talent-tracks', 'TalentTracksController@update')->name('talent-tracks.update')->middleware(pagePermByUrl('admin.talent-tracks.index', 'full'));
    Route::post('talent-tracks/{code}/test-email', 'TalentTracksController@testEmail')->name('talent-tracks.test-email')->middleware(pagePermByUrl('admin.talent-tracks.index', 'full'));
    Route::post('talent-tracks/{code}/new-cycle', 'TalentTracksController@newCycle')->name('talent-tracks.new-cycle')->middleware(pagePermByUrl('admin.talent-tracks.index', 'full'));
    // the form of each track: sections, questions and special blocks (add, remove, reorder)
    Route::get('talent-form/{code}', 'TalentFormController@edit')->name('talent-form.edit')->middleware(pagePermByUrl('admin.talent-tracks.index', 'view'));
    Route::post('talent-form/{code}', 'TalentFormController@update')->name('talent-form.update')->middleware(pagePermByUrl('admin.talent-tracks.index', 'full'));
    Route::get('talent-roles', 'TalentRolesController@index')->name('talent-roles.index')->middleware(pagePermByUrl('admin.talent-roles.index', 'view'));
    Route::post('talent-roles', 'TalentRolesController@update')->name('talent-roles.update')->middleware(pagePermByUrl('admin.talent-roles.index', 'full'));
    Route::post('talent-roles/add', 'TalentRolesController@store')->name('talent-roles.store')->middleware(pagePermByUrl('admin.talent-roles.index', 'full'));
    Route::get('talent-choices', 'TalentChoicesController@index')->name('talent-choices.index')->middleware(pagePermByUrl('admin.talent-choices.index', 'view'));
    Route::post('talent-choices', 'TalentChoicesController@update')->name('talent-choices.update')->middleware(pagePermByUrl('admin.talent-choices.index', 'full'));
    Route::post('talent-choices/add', 'TalentChoicesController@store')->name('talent-choices.store')->middleware(pagePermByUrl('admin.talent-choices.index', 'full'));
    Route::get('talent-faqs', 'TalentFaqController@index')->name('talent-faqs.index')->middleware(pagePermByUrl('admin.talent-faqs.index', 'view'));
    Route::post('talent-faqs', 'TalentFaqController@update')->name('talent-faqs.update')->middleware(pagePermByUrl('admin.talent-faqs.index', 'full'));
    Route::post('talent-faqs/add', 'TalentFaqController@store')->name('talent-faqs.store')->middleware(pagePermByUrl('admin.talent-faqs.index', 'full'));
    Route::get('forms', 'AppFormsController@index')->name('forms.index')->middleware(pagePermByUrl('admin.forms.index', 'view'));
    Route::get('forms/create', 'AppFormsController@create')->name('forms.create')->middleware(pagePermByUrl('admin.forms.index', 'full'));
    Route::post('forms', 'AppFormsController@store')->name('forms.store')->middleware(pagePermByUrl('admin.forms.index', 'full'));
    Route::get('forms/{id}/edit', 'AppFormsController@edit')->name('forms.edit')->middleware(pagePermByUrl('admin.forms.index', 'view'));
    Route::post('forms/{id}', 'AppFormsController@update')->name('forms.update')->middleware(pagePermByUrl('admin.forms.index', 'full'));
    Route::post('forms/{id}/toggle', 'AppFormsController@toggle')->name('forms.toggle')->middleware(pagePermByUrl('admin.forms.index', 'full'));
    Route::post('forms/{id}/duplicate', 'AppFormsController@duplicate')->name('forms.duplicate')->middleware(pagePermByUrl('admin.forms.index', 'full'));
    Route::post('forms/{id}/delete', 'AppFormsController@destroy')->name('forms.destroy')->middleware(pagePermByUrl('admin.forms.index', 'full'));
    Route::get('forms/{id}/results', 'AppFormsController@results')->name('forms.results')->middleware(pagePermByUrl('admin.forms.index', 'view'));
    Route::get('forms/{id}/export', 'AppFormsController@export')->name('forms.export')->middleware(pagePermByUrl('admin.forms.index', 'view'));
    Route::get('membership-applications', 'MembershipApplicationsController@index')->name('membership-applications.index')->middleware(pagePermByUrl('admin.membership-applications.index', 'view'));
    Route::post('membership-applications/emails', 'MembershipApplicationsController@saveEmails')->name('membership-applications.emails')->middleware(pagePermByUrl('admin.membership-applications.index', 'full'));
    Route::post('membership-applications/test-email', 'MembershipApplicationsController@testEmail')->name('membership-applications.test-email')->middleware(pagePermByUrl('admin.membership-applications.index', 'full'));
    Route::get('membership-applications/{id}', 'MembershipApplicationsController@show')->name('membership-applications.show')->middleware(pagePermByUrl('admin.membership-applications.index', 'view'));
    Route::post('membership-applications/{id}', 'MembershipApplicationsController@update')->name('membership-applications.update')->middleware(pagePermByUrl('admin.membership-applications.index', 'full'));
    Route::get('talent-submissions', 'TalentSubmissionsController@index')->name('talent-submissions.index')->middleware(pagePermByUrl('admin.talent-submissions.index', 'view'));
    Route::get('talent-submissions/export', 'TalentSubmissionsController@export')->name('talent-submissions.export')->middleware(pagePermByUrl('admin.talent-submissions.index', 'view'));
    Route::get('talent-submissions/{id}', 'TalentSubmissionsController@show')->name('talent-submissions.show')->middleware(pagePermByUrl('admin.talent-submissions.index', 'view'));
    Route::post('talent-submissions/{id}', 'TalentSubmissionsController@update')->name('talent-submissions.update')->middleware(pagePermByUrl('admin.talent-submissions.index', 'full'));
    Route::get('talent-files/{id}/preview', 'TalentSubmissionsController@preview')->name('talent-files.preview')->middleware(pagePermByUrl('admin.talent-files.download', 'view'));
    Route::get('talent-files/{id}', 'TalentSubmissionsController@download')->name('talent-files.download')->middleware(pagePermByUrl('admin.talent-files.download', 'view'));

    //Competency Platform (منصة الكفاءات) — page 71
    Route::get('competency-vacancies', 'CompetencyVacanciesController@index')->name('competency-vacancies.index')->middleware('page-perm:71,view');
    Route::get('competency-vacancies/create', 'CompetencyVacanciesController@create')->name('competency-vacancies.create')->middleware('page-perm:71,full');
    Route::post('competency-vacancies', 'CompetencyVacanciesController@store')->name('competency-vacancies.store')->middleware('page-perm:71,full');
    Route::get('competency-vacancies/{id}/edit', 'CompetencyVacanciesController@edit')->name('competency-vacancies.edit')->middleware('page-perm:71,full');
    Route::put('competency-vacancies/{id}', 'CompetencyVacanciesController@update')->name('competency-vacancies.update')->middleware('page-perm:71,full');
    Route::delete('competency-vacancies/{id}', 'CompetencyVacanciesController@destroy')->name('competency-vacancies.destroy')->middleware('page-perm:71,full');
    Route::get('competency-vacancies/{id}/toggle-active', 'CompetencyVacanciesController@toggleActive')->name('competency-vacancies.toggle-active')->middleware('page-perm:71,full');
    Route::get('competency-vacancies/{id}/nominations', 'CompetencyVacanciesController@nominations')->name('competency-vacancies.nominations')->middleware('page-perm:71,view');
    Route::delete('competency-vacancies/{vacancyId}/nominations/{nominationId}', 'CompetencyVacanciesController@destroyNomination')->name('competency-vacancies.nominations.destroy')->middleware('page-perm:71,full');

    // page 77 (Check-In Events). Pilot for the new Profile permission system.
    Route::get('checkin-events', 'CheckinEventsController@index')->name('checkin-events.index')->middleware('page-perm:77,view');
    Route::get('checkin-events/create', 'CheckinEventsController@create')->name('checkin-events.create')->middleware('page-perm:77,full');
    Route::post('checkin-events', 'CheckinEventsController@store')->name('checkin-events.store')->middleware('page-perm:77,full');
    Route::get('checkin-events/{id}/edit', 'CheckinEventsController@edit')->name('checkin-events.edit')->middleware('page-perm:77,full');
    Route::put('checkin-events/{id}', 'CheckinEventsController@update')->name('checkin-events.update')->middleware('page-perm:77,full');
    Route::delete('checkin-events/{id}', 'CheckinEventsController@destroy')->name('checkin-events.destroy')->middleware('page-perm:77,full');
    Route::get('checkin-events/{id}/toggle-active', 'CheckinEventsController@toggleActive')->name('checkin-events.toggle-active')->middleware('page-perm:77,full');
    Route::get('checkin-events/{id}/attendance', 'CheckinEventsController@attendance')->name('checkin-events.attendance')->middleware('page-perm:77,view');
    Route::get('checkin-events/{id}/attendance/search', 'CheckinEventsController@searchMembers')->name('checkin-events.attendance.search')->middleware('page-perm:77,view');
    // These 2 are independently grantable on top of View (see Profile edit form) —
    // a View-only admin doesn't get them by default, but doesn't need Full either.
    Route::get('checkin-events/{id}/attendance/export', 'CheckinEventsController@exportAttendance')->name('checkin-events.attendance.export')->middleware('page-perm:77,action:attendance.export');
    Route::post('checkin-events/{id}/attendance', 'CheckinEventsController@storeAttendance')->name('checkin-events.attendance.store')->middleware('page-perm:77,action:attendance.store');
    // National Council session: roster, meetings + attendance, special members.
    // Page ids are resolved by url (pagePermByUrl) because ids drift per env.
    Route::get('council-roster', 'CouncilRosterController@index')->name('council-roster.index')->middleware(pagePermByUrl('admin.council-meetings.index', 'view'));
    Route::get('council-roster/photo/{memberId}', 'CouncilRosterController@photo')->name('council-roster.photo')->middleware(pagePermByUrl('admin.council-meetings.index', 'view'));
    Route::get('council-roster/search','CouncilRosterController@search')->name('council-roster.search')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::get('council-roster/export', 'CouncilRosterController@export')->name('council-roster.export')->middleware(pagePermByUrl('admin.council-meetings.index', 'view'));
    Route::get('council-roster/template', 'CouncilRosterController@template')->name('council-roster.template')->middleware(pagePermByUrl('admin.council-meetings.index', 'view'));
    Route::post('council-roster/import', 'CouncilRosterController@import')->name('council-roster.import')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::post('council-roster', 'CouncilRosterController@store')->name('council-roster.store')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::put('council-roster/{id}', 'CouncilRosterController@update')->name('council-roster.update')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::delete('council-roster/{id}', 'CouncilRosterController@destroy')->name('council-roster.destroy')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));

    // the only page of a display account: links to the live attendance, live voting and results screens
    // FPM Academy (2026-12-04): courses, their registration questions, registrations
    Route::get('academy-courses', 'AcademyCoursesController@index')->name('academy-courses.index')->middleware(pagePermByUrl('admin.academy-courses.index', 'view'));
    Route::get('academy-courses/create', 'AcademyCoursesController@create')->name('academy-courses.create')->middleware(pagePermByUrl('admin.academy-courses.index', 'full'));
    Route::post('academy-courses', 'AcademyCoursesController@store')->name('academy-courses.store')->middleware(pagePermByUrl('admin.academy-courses.index', 'full'));
    Route::get('academy-courses/{id}/edit', 'AcademyCoursesController@edit')->name('academy-courses.edit')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.academy-courses.index', 'view'));
    Route::post('academy-courses/{id}', 'AcademyCoursesController@update')->name('academy-courses.update')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.academy-courses.index', 'full'));
    Route::post('academy-courses/{id}/delete', 'AcademyCoursesController@destroy')->name('academy-courses.destroy')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.academy-courses.index', 'full'));
    Route::post('academy-courses/{id}/test-email', 'AcademyCoursesController@testEmail')->name('academy-courses.test-email')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.academy-courses.index', 'full'));
    Route::get('academy-courses/{id}/file/{kind}', 'AcademyCoursesController@file')->name('academy-courses.file')->where(['id' => '[0-9]+', 'kind' => 'image|pdf'])->middleware(pagePermByUrl('admin.academy-courses.index', 'view'));
    Route::get('academy-courses/{id}/registrations', 'AcademyCoursesController@registrations')->name('academy-registrations.index')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.academy-courses.index', 'view'));
    Route::get('academy-courses/{id}/registrations/export', 'AcademyCoursesController@export')->name('academy-registrations.export')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.academy-courses.index', 'view'));
    Route::get('academy-registrations/{id}/file/{key}', 'AcademyCoursesController@registrationFile')->name('academy-registrations.file')->where(['id' => '[0-9]+', 'key' => 'q_[a-z0-9]+'])->middleware(pagePermByUrl('admin.academy-courses.index', 'view'));
    // "Uploaded photos": member photos uploaded in the app, to approve for TWH (2026-12-03)
    Route::get('member-photos', 'MemberPhotosController@index')->name('member-photos.index')->middleware(pagePermByUrl('admin.member-photos.index', 'view'));
    Route::get('member-photos/{id}/uploaded', 'MemberPhotosController@uploaded')->name('member-photos.uploaded')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.member-photos.index', 'view'));
    Route::get('member-photos/party/{memberId}', 'MemberPhotosController@party')->name('member-photos.party')->where('memberId', '[0-9]+')->middleware(pagePermByUrl('admin.member-photos.index', 'view'));
    Route::post('member-photos/{id}/decline', 'MemberPhotosController@decline')->name('member-photos.decline')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.member-photos.index', 'full'));
    Route::post('member-photos/{id}/approve', 'MemberPhotosController@approve')->name('member-photos.approve')->where('id', '[0-9]+')->middleware(pagePermByUrl('admin.member-photos.index', 'full'));
    Route::get('council-screens', 'CouncilScreensController@index')->name('council-screens.index')->middleware(pagePermByUrl('admin.council-screens.index', 'view'));
    Route::get('council-meetings', 'CouncilMeetingsController@index')->name('council-meetings.index')->middleware(pagePermByUrl('admin.council-meetings.index', 'view'));
    Route::get('council-meetings/create', 'CouncilMeetingsController@create')->name('council-meetings.create')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::post('council-meetings', 'CouncilMeetingsController@store')->name('council-meetings.store')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::get('council-meetings/{id}', 'CouncilMeetingsController@show')->name('council-meetings.show')->middleware(pagePermByUrl('admin.council-meetings.index', 'view'));
    Route::get('council-meetings/{id}/edit', 'CouncilMeetingsController@edit')->name('council-meetings.edit')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::put('council-meetings/{id}', 'CouncilMeetingsController@update')->name('council-meetings.update')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::get('council-meetings/{id}/board', 'CouncilMeetingsController@board')->name('council-meetings.board')->middleware(pagePermByUrls(['admin.council-meetings.index', 'admin.council-screens.index'], 'view'));
    Route::get('council-meetings/{id}/photo/{memberId}', 'CouncilMeetingsController@photo')->name('council-meetings.photo')->middleware(pagePermByUrls(['admin.council-meetings.index', 'admin.council-screens.index'], 'view'));
    Route::get('council-meetings/{id}/board-data','CouncilMeetingsController@boardData')->name('council-meetings.board-data')->middleware(pagePermByUrls(['admin.council-meetings.index', 'admin.council-screens.index'], 'view'));
    Route::get('council-meetings/{id}/stats', 'CouncilMeetingsController@stats')->name('council-meetings.stats')->middleware(pagePermByUrl('admin.council-meetings.index', 'view'));
    Route::get('council-meetings/{id}/search', 'CouncilMeetingsController@searchMembers')->name('council-meetings.search')->middleware(pagePermByUrl('admin.council-meetings.index', 'action:attendance.store'));
    Route::post('council-meetings/{id}/attendance', 'CouncilMeetingsController@storeAttendance')->name('council-meetings.attendance.store')->middleware(pagePermByUrl('admin.council-meetings.index', 'action:attendance.store'));
    Route::delete('council-meetings/{id}/attendance/{attendanceId}', 'CouncilMeetingsController@destroyAttendance')->name('council-meetings.attendance.destroy')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::get('council-meetings/{id}/attendance/export', 'CouncilMeetingsController@exportAttendance')->name('council-meetings.attendance.export')->middleware(pagePermByUrl('admin.council-meetings.index', 'action:attendance.export'));
    Route::get('council-meetings/{id}/readiness/export', 'CouncilMeetingsController@exportReadiness')->name('council-meetings.readiness.export')->middleware(pagePermByUrl('admin.council-meetings.index', 'view'));
    Route::get('council-meetings/{id}/refresh-quorum', 'CouncilMeetingsController@refreshQuorum')->name('council-meetings.refresh-quorum')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::get('council-meetings/{id}/toggle-active', 'CouncilMeetingsController@toggleActive')->name('council-meetings.toggle-active')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));
    Route::delete('council-meetings/{id}', 'CouncilMeetingsController@destroy')->name('council-meetings.destroy')->middleware(pagePermByUrl('admin.council-meetings.index', 'full'));

    Route::get('special-members', 'SpecialMembersController@index')->name('special-members.index')->middleware(pagePermByUrl('admin.special-members.index', 'full'));
    Route::post('special-members', 'SpecialMembersController@store')->name('special-members.store')->middleware(pagePermByUrl('admin.special-members.index', 'full'));
    Route::get('special-members/{id}/restore', 'SpecialMembersController@restore')->name('special-members.restore')->middleware(pagePermByUrl('admin.special-members.index', 'full'));
    Route::get('special-members/{id}/toggle-status', 'SpecialMembersController@toggleStatus')->name('special-members.toggle-status')->middleware(pagePermByUrl('admin.special-members.index', 'full'));

    // page 72
    Route::get('competency-static', 'CompetencyStaticController@index')->name('competency-static.index')->middleware('page-perm:72,view');
    Route::post('competency-static', 'CompetencyStaticController@update')->name('competency-static.update')->middleware('page-perm:72,full');

    //Community — page 76 for all 3 sub-features (Business Types/Directory Members/Community Posts are its children)
    Route::get('business-types', 'BusinessTypesController@index')->name('business-types.index')->middleware(pagePermByUrl('admin.business-types.index', 'view'));
    Route::get('business-types/create', 'BusinessTypesController@create')->name('business-types.create')->middleware(pagePermByUrl('admin.business-types.index', 'full'));
    Route::post('business-types', 'BusinessTypesController@store')->name('business-types.store')->middleware(pagePermByUrl('admin.business-types.index', 'full'));
    Route::get('business-types/{id}/edit', 'BusinessTypesController@edit')->name('business-types.edit')->middleware(pagePermByUrl('admin.business-types.index', 'full'));
    Route::put('business-types/{id}', 'BusinessTypesController@update')->name('business-types.update')->middleware(pagePermByUrl('admin.business-types.index', 'full'));
    Route::delete('business-types/{id}', 'BusinessTypesController@destroy')->name('business-types.destroy')->middleware(pagePermByUrl('admin.business-types.index', 'full'));

    Route::get('directory-members', 'DirectoryMembersController@index')->name('directory-members.index')->middleware(pagePermByUrl('admin.directory-members.index', 'view'));
    Route::get('directory-members/create', 'DirectoryMembersController@create')->name('directory-members.create')->middleware(pagePermByUrl('admin.directory-members.index', 'full'));
    Route::post('directory-members', 'DirectoryMembersController@store')->name('directory-members.store')->middleware(pagePermByUrl('admin.directory-members.index', 'full'));
    Route::get('directory-members/{id}/edit', 'DirectoryMembersController@edit')->name('directory-members.edit')->middleware(pagePermByUrl('admin.directory-members.index', 'full'));
    Route::put('directory-members/{id}', 'DirectoryMembersController@update')->name('directory-members.update')->middleware(pagePermByUrl('admin.directory-members.index', 'full'));
    Route::delete('directory-members/{id}', 'DirectoryMembersController@destroy')->name('directory-members.destroy')->middleware(pagePermByUrl('admin.directory-members.index', 'full'));
    Route::get('directory-members/{id}/toggle-active', 'DirectoryMembersController@toggleActive')->name('directory-members.toggle-active')->middleware(pagePermByUrl('admin.directory-members.index', 'full'));
    Route::get('directory-members-import', 'DirectoryMembersController@importForm')->name('directory-members.import-form')->middleware(pagePermByUrl('admin.directory-members.index', 'full'));
    Route::post('directory-members-import', 'DirectoryMembersController@importStore')->name('directory-members.import-store')->middleware(pagePermByUrl('admin.directory-members.index', 'full'));
    Route::get('directory-members-template', 'DirectoryMembersController@downloadTemplate')->name('directory-members.template')->middleware(pagePermByUrl('admin.directory-members.index', 'view'));

    Route::get('community-posts', 'CommunityPostsController@index')->name('community-posts.index')->middleware(pagePermByUrl('admin.community-posts.index', 'view'));
    Route::get('community-posts/create', 'CommunityPostsController@create')->name('community-posts.create')->middleware(pagePermByUrl('admin.community-posts.index', 'full'));
    Route::post('community-posts', 'CommunityPostsController@store')->name('community-posts.store')->middleware(pagePermByUrl('admin.community-posts.index', 'full'));
    Route::get('community-posts/{id}/edit', 'CommunityPostsController@edit')->name('community-posts.edit')->middleware(pagePermByUrl('admin.community-posts.index', 'full'));
    Route::put('community-posts/{id}', 'CommunityPostsController@update')->name('community-posts.update')->middleware(pagePermByUrl('admin.community-posts.index', 'full'));
    Route::get('community-posts/{id}/approve', 'CommunityPostsController@approve')->name('community-posts.approve')->middleware(pagePermByUrl('admin.community-posts.index', 'full'));
    Route::get('community-posts/{id}/reject', 'CommunityPostsController@reject')->name('community-posts.reject')->middleware(pagePermByUrl('admin.community-posts.index', 'full'));
    Route::delete('community-posts/{id}', 'CommunityPostsController@destroy')->name('community-posts.destroy')->middleware(pagePermByUrl('admin.community-posts.index', 'full'));

    //Memos — page 19
    Route::resource('memos', 'MemosController')->except(['index', 'show'])->middleware('page-perm:19,full');
    Route::resource('memos', 'MemosController')->only(['index', 'show'])->middleware('page-perm:19,view');

    //Laws — page 60
    Route::resource('laws', 'LawsController')->except(['index', 'show'])->middleware('page-perm:60,full');
    Route::resource('laws', 'LawsController')->only(['index', 'show'])->middleware('page-perm:60,view');

    //User Activity report — page 90
    Route::get('user-activity', 'UserActivityController@index')->name('user-activity.index')->middleware('page-perm:90,view');
    Route::get('user-activity/members/{period}', 'UserActivityController@members')->name('user-activity.members')->middleware('page-perm:90,view');
    Route::get('user-activity/members-by-date/{date}', 'UserActivityController@membersByDate')->name('user-activity.members-by-date')->middleware('page-perm:90,view');
    Route::get('user-activity/members/{period}/export', 'UserActivityController@exportMembers')->name('user-activity.members.export')->middleware('page-perm:90,view');
    Route::get('user-activity/members-by-date/{date}/export', 'UserActivityController@exportMembersByDate')->name('user-activity.members-by-date.export')->middleware('page-perm:90,view');

    //Content Engagement — page 89
    Route::get('content-engagement', 'ContentEngagementController@index')->name('content-engagement.index')->middleware('page-perm:89,view');
    Route::get('content-engagement/{id}', 'ContentEngagementController@show')->name('content-engagement.show')->middleware('page-perm:89,view');

    //Social Links — page 80
    Route::resource('social-links', 'SocialLinksController')->except(['index', 'show'])->middleware('page-perm:80,full');
    Route::resource('social-links', 'SocialLinksController')->only(['index', 'show'])->middleware('page-perm:80,view');
    Route::get('social-links/{id}/toggle-active', 'SocialLinksController@toggleActive')->name('social-links.toggle-active')->middleware('page-perm:80,full');

    //Internal Process — page 63
    Route::resource('internal-processes','InternalProcessController')->except(['index', 'show'])->middleware('page-perm:63,full');
    Route::resource('internal-processes','InternalProcessController')->only(['index', 'show'])->middleware('page-perm:63,view');

    //Achievements — page 61
    Route::resource('achievements', 'AchievementsController')->except(['index', 'show'])->middleware('page-perm:61,full');
    Route::resource('achievements', 'AchievementsController')->only(['index', 'show'])->middleware('page-perm:61,view');

    //Biographies — page 62
    Route::resource('biography', 'BiographiesController')->except(['index', 'show'])->middleware('page-perm:62,full');
    Route::resource('biography', 'BiographiesController')->only(['index', 'show'])->middleware('page-perm:62,view');

    // Home card icons: one icon per Home card type (News / Events / Polls); has its own line on the Profile form (Home Card Icons)
    Route::get('home-card-icons', 'HomeCardIconsController@index')->name('home-card-icons.index')->middleware(pagePermByUrl('admin.home-card-icons.index', 'full'));
    Route::post('home-card-icons', 'HomeCardIconsController@update')->name('home-card-icons.update')->middleware(pagePermByUrl('admin.home-card-icons.index', 'full'));

    //news — page 28
    Route::resource('news', 'NewsController')->except(['index', 'show'])->middleware('page-perm:28,full');
    Route::resource('news', 'NewsController')->only(['index', 'show'])->middleware('page-perm:28,view');

    //polls — page 16
    Route::resource('polls', 'PollsController')->except(['index', 'show'])->middleware('page-perm:16,full');
    Route::resource('polls', 'PollsController')->only(['index', 'show'])->middleware('page-perm:16,view');
    Route::get('polls/{id}/results', 'PollResultsController@show')->name('polls.results')->middleware(pagePermByUrl('admin.polls.results', 'view'));
    Route::get('polls/{id}/toggle-active', 'PollsController@toggleActive')->name('polls.toggle-active')->middleware('page-perm:16,full');
    Route::get('polls/{id}/toggle-guest-access', 'PollsController@toggleGuestAccess')->name('polls.toggle-guest-access')->middleware('page-perm:16,full');

    //events — page 22
    Route::resource('events', 'EventsController')->except(['index', 'show'])->middleware('page-perm:22,full');
    Route::resource('events', 'EventsController')->only(['index', 'show'])->middleware('page-perm:22,view');

    //Live Stream — page 26
    Route::resource('liveStream', 'LiveStreamController')->except(['index', 'show'])->middleware('page-perm:26,full');
    Route::resource('liveStream', 'LiveStreamController')->only(['index', 'show'])->middleware('page-perm:26,view');

    //volunteers — page 27
    Route::resource('volunteers', 'VolunteersController')->except(['index', 'show'])->middleware('page-perm:27,full');
    Route::resource('volunteers', 'VolunteersController')->only(['index', 'show'])->middleware('page-perm:27,view');
    Route::get('volunteers/{id}/send-notification', 'VolunteersController@sendNotificationForm')->name('volunteers.send-notification.form')->middleware('page-perm:27,full');
    Route::post('volunteers/{id}/send-notification', 'VolunteersController@sendNotification')->name('volunteers.send-notification')->middleware('page-perm:27,full');
    Route::get('volunteers/{id}/toggle-active', 'VolunteersController@toggleActive')->name('volunteers.toggle-active')->middleware('page-perm:27,full');

    //EventFiles — child of Events, page 22
    Route::resource('eventImages', 'EventImagesController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.eventImages.index', 'full'));
    Route::resource('eventImages', 'EventImagesController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.eventImages.index', 'view'));
    Route::post('eventFilesDestroy', 'EventImagesController@multipleDelete')->name('eventImages.multipleDelete')->middleware(pagePermByUrl('admin.eventImages.index', 'full'));
    Route::post('eventUploadFile', 'EventImagesController@uploadFile')->name('event.upload_file')->middleware(pagePermByUrl('admin.eventImages.index', 'full'));
    Route::post('eventRemoveFile', 'EventImagesController@remove_File')->name('event.remove_file')->middleware(pagePermByUrl('admin.eventImages.index', 'full'));

    //Representatives — page 31, covers all its children (category/positions/text) too
    Route::get('representatives-normalize-order', 'RepresentativesController@normalizeOrder')->name('representatives.normalize-order')->middleware('page-perm:31,full');
    Route::get('representatives-fpm-user-lookup/{memberId}', 'RepresentativesController@fpmUserLookup')->name('representatives.fpm-user-lookup')->middleware('page-perm:31,full');
    Route::resource('representatives', 'RepresentativesController')->except(['index', 'show'])->middleware('page-perm:31,full');
    Route::resource('representatives', 'RepresentativesController')->only(['index', 'show'])->middleware('page-perm:31,view');
    Route::get('representatives-category', 'RepresentativeCategoryController@index')->name('representatives.category.index')->middleware(pagePermByUrl('admin.representatives.category.index', 'view'));
    Route::get('representatives-category-create', 'RepresentativeCategoryController@create')->name('representatives.category.create')->middleware(pagePermByUrl('admin.representatives.category.index', 'full'));
    Route::post('representatives-category-store', 'RepresentativeCategoryController@store')->name('representatives.category.store')->middleware(pagePermByUrl('admin.representatives.category.index', 'full'));
    Route::delete('representatives-category-destroy/{id}', 'RepresentativeCategoryController@destroy')->name('representatives.category.destroy')->middleware(pagePermByUrl('admin.representatives.category.index', 'full'));
    Route::get('representatives-category-edit/{id}', 'RepresentativeCategoryController@edit')->name('representatives.category.edit')->middleware(pagePermByUrl('admin.representatives.category.index', 'full'));
    Route::put('representatives-category-update/{id}', 'RepresentativeCategoryController@update')->name('representatives.category.update')->middleware(pagePermByUrl('admin.representatives.category.index', 'full'));

    //content — Representative Text, child of Representatives, page 31
    Route::get('representatives-content', 'ContentController@representativesForm')->name('representatives.form')->middleware('page-perm:31,full');
    Route::post('representatives-content', 'ContentController@representativesUpdate')->name('representatives.update_form')->middleware('page-perm:31,full');

    //About us — gated by page_id 39, which doesn't exist in the pages
    //table on this environment (confirmed via git blame: wrong/stale
    //literal since the original 2026-09-18 permissions rollout, so this
    //page has been unreachable by ANY profile the whole time). Resolved
    //dynamically instead, same safe pattern as every other page added
    //since the cross-environment page.id drift was found.
    Route::get('about-us', 'ContentController@aboutUsForm')->name('aboutUs.form')->middleware(pagePermByUrl('admin.aboutUs.form', 'full'));
    Route::post('about-us', 'ContentController@aboutUsUpdate')->name('aboutUs.update')->middleware(pagePermByUrl('admin.aboutUs.form', 'full'));


    //links — page 36
    Route::resource('links', 'LinksController')->except(['index', 'show'])->middleware('page-perm:36,full');
    Route::resource('links', 'LinksController')->only(['index', 'show'])->middleware('page-perm:36,view');

    //webviews — page 40
    Route::resource('webviews', 'WebviewsController')->except(['index', 'show'])->middleware('page-perm:40,full');
    Route::resource('webviews', 'WebviewsController')->only(['index', 'show'])->middleware('page-perm:40,view');

    //placeholder — page 42
    Route::resource('placeholders', 'PlaceholdersController')->except(['index', 'show'])->middleware('page-perm:42,full');
    Route::resource('placeholders', 'PlaceholdersController')->only(['index', 'show'])->middleware('page-perm:42,view');

    //Talk to Us — page 9
    Route::resource('talkToUs', 'TalkToUsController')->except(['index', 'show'])->middleware('page-perm:9,full');
    Route::resource('talkToUs', 'TalkToUsController')->only(['index', 'show'])->middleware('page-perm:9,view');

    //groups — page 7
    Route::resource('groups', 'GroupsController')->except(['index', 'show'])->middleware('page-perm:7,full');
    Route::resource('groups', 'GroupsController')->only(['index', 'show'])->middleware('page-perm:7,view');

    // UserPolls (who answered which in-app poll) is the "Answers" drill-down of
    // the Polls page, so it follows that page's permission. Resolved by url
    // because page ids drift between environments.
    Route::resource('userPolls', 'UserPollsController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.polls.index', 'full'));
    Route::resource('userPolls', 'UserPollsController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.polls.index', 'view'));

    // volunteerUsers (who signed up for a volunteer listing) is the "Users"
    // drill-down of the Volunteers page.
    Route::resource('volunteerUsers', 'VolunteerUsersController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.volunteers.index', 'full'));
    Route::resource('volunteerUsers', 'VolunteerUsersController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.volunteers.index', 'view'));


    //Transactions — page 1
    Route::resource('transactions', 'TransactionController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.transactions.index', 'full'));
    Route::resource('transactions', 'TransactionController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.transactions.index', 'view'));

    //Bills Transaction — page 1 (child "Monthly Bills")
    Route::resource('bills', 'BillsTransactionsController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.bills.index', 'full'));
    Route::resource('bills', 'BillsTransactionsController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.bills.index', 'view'));

    /////Jihad Noureddine////////

    //Push Notification
    // Route::resource('pushNotification', 'NotificationController');

    // page 48 (Bulk Push Notification)
    Route::get("get-push-notification-page", "NotificationController@index")->name('bulkpushnotification.index')->middleware('page-perm:48,view');
    Route::get("get-push-notification-page-form", "NotificationController@create")->name('bulkpushnotification.create')->middleware('page-perm:48,full');
    Route::post("get-push-notification-page-publish", "NotificationController@store")->name('bulkpushnotification.store')->middleware('page-perm:48,full');
    Route::post("upload-notification-image", "NotificationController@upload")->name('admin.notificationimage.upload')->middleware('page-perm:48,full');
    Route::post("delete-notification-image", "NotificationController@deleteImage")->name('admin.notificationimage.delete')->middleware('page-perm:48,full');
    Route::get("send-birthday-wishes", "NotificationController@sendBirthdayWishes")->name('birthdaywishes.send')->middleware('page-perm:48,full');
    Route::get("get-push-notification-page/member-photo/{id}", "NotificationController@memberPhoto")->name('bulkpushnotification.memberphoto')->where('id', '[0-9]+')->middleware('page-perm:48,view');


    // News image/attachment helpers — child of News, page 28
    #Upload image
    Route::post('upload-news-image', 'NewsController@imageUpload')->name('newsimage.upload')->middleware('page-perm:28,full');

    #delete image
    Route::post('delete-news-image', 'NewsController@deleteUpload')->name('newsimage.delete')->middleware('page-perm:28,full');

    //Delte image used by the image-deleter.js
    Route::post('delete-news-image/{id}', 'NewsController@deleteNewsImage')->middleware('page-perm:28,full');

    //Attachements
    #attach file
    Route::post('upload-news-attachement', 'NewsController@uploadAttachement')->name('newsattachement.upload')->middleware('page-perm:28,full');
    #delete attachment
    Route::post('delete-news-attachement', 'NewsController@deleteAttachement')->name('newsattachement.delete')->middleware('page-perm:28,full');
    #delete News pdf used by the pdf_ajax_deleter
    Route::post("delete-news-pdf/{id}", 'NewsController@deletePdf')->middleware('page-perm:28,full');

    //Album — page 43 (Archive). Pilot for the new Profile permission system.
    Route::get('albums', 'AlbumController@index')->name('albums.index')->middleware('page-perm:43,view');

    Route::get('albums?type=videos', 'AlbumController@index')->name('albums.videos')->middleware('page-perm:43,view');
    Route::get('albums?type=pdfs', 'AlbumController@index')->name('albums.pdfs')->middleware('page-perm:43,view');
    Route::get('albums?type=images', 'AlbumController@index')->name('albums.images')->middleware('page-perm:43,view');

    Route::get('albums-create', 'AlbumController@create')->name('albums.create')->middleware('page-perm:43,full');
    Route::post('albums-store', 'AlbumController@store')->name('albums.store')->middleware('page-perm:43,full');
    Route::get('albums-edit/{id}', 'AlbumController@edit')->name('albums.edit')->middleware('page-perm:43,full');
    Route::post('albums-update/{id}', 'AlbumController@update')->name('albums.update')->middleware('page-perm:43,full');
    Route::post('albums-store', 'AlbumController@store')->name('albums.store')->middleware('page-perm:43,full');
    Route::delete('albums-destroy/{id}', 'AlbumController@destroy')->name('albums.destroy')->middleware('page-perm:43,full');

    //Media
    //Route::post('media-update','MediaController@update');
    // NOT tagged to page 43 — these 2 are a generic rich-text-editor image
    // upload/delete helper used across many admin forms, not Archive-specific.
    // Gated by "Full control of at least one page" (see RequireAnyFullPermission):
    // before this any logged-in admin, even View-only, could upload and delete files.
    Route::post('delete-image', 'MediaController@deleteImage')->name('image.delete')->middleware('any-full');
    Route::post('upload-image', 'MediaController@uploadImage')->name('image.upload')->middleware('any-full');

    // NOT tagged — MediaController has no upload() method, this route 404s
    // regardless (pre-existing dead route, left as-is).
    Route::post('media-upload', 'MediaController@upload')->name('media.upload');

    Route::get('media-create/{type}/{id}', 'MediaController@create')->name('media.create')->middleware('page-perm:43,full');
    Route::delete('media-delete/{id}', 'MediaController@destroy')->name('media.destroy')->middleware('page-perm:43,full');
    Route::get('media-get/{album}', 'MediaController@index')->name('media.index')->middleware('page-perm:43,view');
    Route::get('media-edit/{type}/{album}/{media}', 'MediaController@edit')->name('media.edit')->middleware('page-perm:43,full');
    Route::post('media-update/{type}/{album}/{media}', 'MediaController@update')->name('media.update')->middleware('page-perm:43,full');
    Route::post('media-store/{id}', 'MediaController@store')->name('media.store')->middleware('page-perm:43,full');

    //Traking Module — page 50 covers ALL 6 sub-controllers below (its
    // children 51-56 don't get their own Profile row, same as every other
    // parent/children page in this app — one grant covers the whole group).
    Route::get('district-coordinator', 'DistrictCoordinatorController@index')->name('district-coordinator.index')->middleware(pagePermByUrl('admin.district-coordinator.index', 'view'));
    Route::get('district-coordinator-create', 'DistrictCoordinatorController@create')->name('district-coordinator.create')->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));
    Route::post('district-coordinator-store', 'DistrictCoordinatorController@store')->name('district-coordinator.store')->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));
    Route::get('district-coordinator-edit', 'DistrictCoordinatorController@edit')->name('district-coordinator.edit')->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));
    Route::delete('district-coordinator-destroy/{id}', 'DistrictCoordinatorController@destroy')->name('district-coordinator.destroy')->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));
    Route::delete('district-coordinator-update/{id}', 'DistrictCoordinatorController@destroy')->name('district-coordinator.destroy')->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));
    Route::post('district-coordinator-edit-date/{id}/{phaseNumber}', 'DistrictCoordinatorController@editDate')->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));
    Route::delete('district-coordinator-delete-date/{id}/{phaseNumber}', 'DistrictCoordinatorController@deleteDate')->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));


    //Candidate updateName CandidateController
    Route::post("candidate-update-name/{id}", "CandidateController@updateName")->middleware(pagePermByUrls(['admin.district-coordinator.index', 'admin.district-body.index', 'admin.local-body.index', 'admin.central-committee-coordinator.index', 'admin.central-committee.index', 'admin.consulting-committee.index'], 'full'));
    Route::get("get-candidate/{candidate}", "CandidateController@getCandidate")->name('candidate-get')->middleware(pagePermByUrls(['admin.district-coordinator.index', 'admin.district-body.index', 'admin.local-body.index', 'admin.central-committee-coordinator.index', 'admin.central-committee.index', 'admin.consulting-committee.index'], 'view'));

    //Update candidate popularization number
    Route::post("district-coordinator-update-popularization-number/{id}", "DistrictCoordinatorController@updatePopularizationNumber")->name('district-coordinator-update-popularization-number')->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));
    Route::post("local-body-update-popularization-number/{id}", "LocalBodyController@updatePopularizationNumber")->name('local-body-coordinator-update-popularization-number')->middleware(pagePermByUrl('admin.local-body.index', 'full'));
    Route::post("district-body-update-popularization-number/{id}", "DistrictBodyController@updatePopularizationNumber")->name('distric-body-update-popularization-number')->middleware(pagePermByUrl('admin.district-body.index', 'full'));
    Route::post("central-committee-coordinator-update-popularization-number/{id}", "CentralCommitteeCoordinatorController@updatePopularizationNumber")->name('central-committee-coordinator-update-popularization-number')->middleware(pagePermByUrl('admin.central-committee-coordinator.index', 'full'));

    Route::post("central-committee-update-popularization1-number/{id}", "CentralCommitteeController@updatePopularizationNumber1")->name('central-committee-update-popularization1-number')->middleware(pagePermByUrl('admin.central-committee.index', 'full'));
    Route::post("central-committee-update-popularization2-number/{id}", "CentralCommitteeController@updatePopularizationNumber2")->name('central-committee-update-popularization2-number')->middleware(pagePermByUrl('admin.central-committee.index', 'full'));
    Route::post("consulting-committee-update-popularization-number/{id}", "ConsultingCommitteeController@updatePopularizationNumber")->name('consulting-committee-update-popularization-number')->middleware(pagePermByUrl('admin.consulting-committee.index', 'full'));


    //Update Applications States
    Route::post("district-coordinator-update-application-state/{id}", "DistrictCoordinatorController@updateState")->name("district-coordinator-update-application-state")->middleware(pagePermByUrl('admin.district-coordinator.index', 'full'));
    Route::post("district-body-update-application-state/{id}", "DistrictBodyController@updateState")->name("district-body-update-application-state")->middleware(pagePermByUrl('admin.district-body.index', 'full'));
    Route::post("local-body-update-application-state/{id}", "LocalBodyController@updateState")->name("local-body-update-application-state")->middleware(pagePermByUrl('admin.local-body.index', 'full'));
    Route::post("central-committee-coordinator-update-application-state/{id}", "CentralCommitteeCoordinatorController@updateState")->name("central-committee-coordinator-update-application-state")->middleware(pagePermByUrl('admin.central-committee-coordinator.index', 'full'));
    Route::post("central-committee-update-application-state/{id}", "CentralCommitteeController@updateState")->name("central-committee-update-application-state")->middleware(pagePermByUrl('admin.central-committee.index', 'full'));
    Route::post("consulting-committee-update-application-state/{id}", "ConsultingCommitteeController@updateState")->name("consulting-committee-update-application-state")->middleware(pagePermByUrl('admin.consulting-committee.index', 'full'));

    //District Body هيئة قضاء
    Route::resource('district-body', 'DistrictBodyController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.district-body.index', 'full'));
    Route::resource('district-body', 'DistrictBodyController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.district-body.index', 'view'));
    Route::delete('district-body-delete-date/{id}/{phaseNumber}', 'DistrictBodyController@deleteDate')->middleware(pagePermByUrl('admin.district-body.index', 'full'));
    Route::post('district-body-edit-date/{id}/{phaseNumber}', 'DistrictBodyController@editDate')->middleware(pagePermByUrl('admin.district-body.index', 'full'));

    //Local Body Controller هيئة محلية
    Route::resource('local-body', 'LocalBodyController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.local-body.index', 'full'));
    Route::resource('local-body', 'LocalBodyController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.local-body.index', 'view'));
    Route::delete('local-body-delete-date/{id}/{phaseNumber}', 'LocalBodyController@deleteDate')->middleware(pagePermByUrl('admin.local-body.index', 'full'));
    Route::post('local-body-edit-date/{id}/{phaseNumber}', 'LocalBodyController@editDate')->middleware(pagePermByUrl('admin.local-body.index', 'full'));

    //District Controller
    Route::post('get-regions-by-district-id/{id}', 'DistrictController@getRegionsByDistrictId')->middleware(pagePermByUrls(['admin.district-coordinator.index', 'admin.district-body.index', 'admin.local-body.index', 'admin.central-committee-coordinator.index', 'admin.central-committee.index', 'admin.consulting-committee.index'], 'view'));


    //Central Committee Coordinator
    Route::resource('central-committee-coordinator', 'CentralCommitteeCoordinatorController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.central-committee-coordinator.index', 'full'));
    Route::resource('central-committee-coordinator', 'CentralCommitteeCoordinatorController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.central-committee-coordinator.index', 'view'));
    Route::delete('central-committee-coordinator-delete-date/{id}/{phaseNumber}', 'CentralCommitteeCoordinatorController@deleteDate')->middleware(pagePermByUrl('admin.central-committee-coordinator.index', 'full'));
    Route::post('central-committee-coordinator-edit-date/{id}/{phaseNumber}', 'CentralCommitteeCoordinatorController@editDate')->middleware(pagePermByUrl('admin.central-committee-coordinator.index', 'full'));


    //Central Committee Memeber
    Route::resource('central-committee', 'CentralCommitteeController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.central-committee.index', 'full'));
    Route::resource('central-committee', 'CentralCommitteeController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.central-committee.index', 'view'));
    Route::delete('central-committee-delete-date/{id}/{phaseNumber}', 'CentralCommitteeController@deleteDate')->middleware(pagePermByUrl('admin.central-committee.index', 'full'));
    Route::post('central-committee-edit-date/{id}/{phaseNumber}', 'CentralCommitteeController@editDate')->middleware(pagePermByUrl('admin.central-committee.index', 'full'));


    //Consulting Committee لجنة إستشارية
    Route::resource('consulting-committee', 'ConsultingCommitteeController')->except(['index', 'show'])->middleware(pagePermByUrl('admin.consulting-committee.index', 'full'));
    Route::resource('consulting-committee', 'ConsultingCommitteeController')->only(['index', 'show'])->middleware(pagePermByUrl('admin.consulting-committee.index', 'view'));
    Route::delete('consulting-committee-delete-date/{id}/{phaseNumber}', 'ConsultingCommitteeController@deleteDate')->middleware(pagePermByUrl('admin.consulting-committee.index', 'full'));
    Route::post('consulting-committee-edit-date/{id}/{phaseNumber}', 'ConsultingCommitteeController@editDate')->middleware(pagePermByUrl('admin.consulting-committee.index', 'full'));


    //Donations — page 49
    Route::get('donation-update-form', 'DonationBannerController@changeImageForm')->name('donation.update.form')->middleware('page-perm:49,full');
    Route::post('donation-update-image', 'DonationBannerController@changeImage')->name('donation.image.update')->middleware('page-perm:49,full');


    //Internal Election — page 57, covers its Candidates sub-feature too
    Route::resource('internal-election', 'InternalElectionController')->except(['index', 'show'])->middleware('page-perm:57,full');
    Route::resource('internal-election', 'InternalElectionController')->only(['index', 'show'])->middleware('page-perm:57,view');
    Route::post('internal-election/publish/{id}', 'InternalElectionController@publish')->middleware('page-perm:57,full');
    Route::post('internal-election/update-closes-at/{id}', 'InternalElectionController@updateClosesAt')->name('internal-election.update-closes-at')->middleware('page-perm:57,full');
    Route::post('internal-election/{id}/permitted-voters/lookup', 'InternalElectionController@lookupSinglePermittedVoter')->name('internal-election.permitted-voters.lookup')->middleware('page-perm:57,full');
    Route::post('internal-election/{id}/permitted-voters/add-one', 'InternalElectionController@addSinglePermittedVoter')->name('internal-election.permitted-voters.add-one')->middleware('page-perm:57,full');
    Route::delete('internal-election/{id}/permitted-voters/{permissionId}', 'InternalElectionController@removePermittedVoter')->name('internal-election.permitted-voters.remove')->middleware('page-perm:57,full');
    Route::get('internal-election/export/{id}', 'InternalElectionController@export')->name('internal-election.export')->middleware(['page-perm:57,view', 'ie-results-otp']);
    Route::get('internal-election/{id}/votes', 'InternalElectionController@votes')->name('internal-election.votes')->middleware(['page-perm:57,view', 'ie-results-otp']);
    Route::get('internal-election/{id}/votes-report', 'InternalElectionController@votesReport')->name('internal-election.votes-report')->middleware([pagePermByUrl('admin.internal-election.votes-report', 'view'), 'ie-results-otp']);
    Route::get('internal-election/{id}/votes-report/export', 'InternalElectionController@exportVotesReport')->name('internal-election.votes-report.export')->middleware([pagePermByUrl('admin.internal-election.votes-report', 'view'), 'ie-results-otp']);
    Route::get('internal-election-results-otp', 'InternalElectionController@resultsOtpForm')->name('internal-election.results-otp')->middleware('page-perm:57,view');
    Route::post('internal-election-results-otp/send', 'InternalElectionController@sendResultsOtp')->name('internal-election.results-otp.send')->middleware('page-perm:57,view');
    Route::post('internal-election-results-otp/verify', 'InternalElectionController@verifyResultsOtp')->name('internal-election.results-otp.verify')->middleware('page-perm:57,view');
    Route::get('internal-election/{id}/progress', 'InternalElectionController@progress')->name('internal-election.progress')->middleware(pagePermByUrl('admin.internal-election.progress', 'view'));
    Route::get('internal-election/{id}/progress/towns', 'InternalElectionController@progressTowns')->name('internal-election.progress.towns')->middleware(pagePermByUrl('admin.internal-election.progress', 'view'));
    Route::get('internal-election/{id}/progress/export-by-district', 'InternalElectionController@exportProgressByDistrict')->name('internal-election.progress.export-by-district')->middleware([pagePermByUrl('admin.internal-election.progress', 'view'), 'ie-results-otp']);
    Route::get('internal-election/{id}/progress/export-by-town', 'InternalElectionController@exportProgressByTown')->name('internal-election.progress.export-by-town')->middleware([pagePermByUrl('admin.internal-election.progress', 'view'), 'ie-results-otp']);
    Route::get('internal-election/{id}/candidate-activity', 'InternalElectionController@candidateActivity')->name('internal-election.candidate-activity')->middleware('page-perm:57,view');
    Route::get('internal-election/{id}/district-voting-settings', 'InternalElectionController@districtVotingSettings')->name('internal-election.district-voting-settings')->middleware('page-perm:57,full');
    Route::post('internal-election/{id}/district-voting-settings', 'InternalElectionController@updateDistrictVotingSettings')->name('internal-election.district-voting-settings.update')->middleware('page-perm:57,full');
    Route::get('internal-election-import-allowed-voters-template', 'InternalElectionController@downloadAllowedVotersTemplate')->name('internal-election.import-allowed-voters-template')->middleware('page-perm:57,view');
    Route::get('internal-election/{id}/voter-viewers', 'InternalElectionController@voterViewers')->name('internal-election.voter-viewers')->middleware('page-perm:57,view');
    Route::post('internal-election/{id}/voter-viewers', 'InternalElectionController@addVoterViewer')->name('internal-election.voter-viewers.store')->middleware('page-perm:57,full');
    Route::delete('internal-election/{id}/voter-viewers/{viewerId}', 'InternalElectionController@removeVoterViewer')->name('internal-election.voter-viewers.destroy')->middleware('page-perm:57,full');
    Route::get('internal-election-states-order', 'InternalElectionController@statesOrder')->name('internal-election.states-order')->middleware('page-perm:57,full');
    Route::post('internal-election-states-order', 'InternalElectionController@updateStatesOrder')->name('internal-election.states-order.update')->middleware('page-perm:57,full');


    //Internal Election Candidates
    Route::get('internal-election-cadidates/{id}', 'InternalElectionCandidatesController@index')->name('internal-election-candidates.index')->middleware('page-perm:57,view');
    Route::post('internal-election-cadidates-store', 'InternalElectionCandidatesController@store')->name('internal-election-candidates.store')->middleware('page-perm:57,full');
    Route::get('internal-election-cadidates-create', 'InternalElectionCandidatesController@create')->name('internal-election-candidates.create')->middleware('page-perm:57,full');
    Route::delete('internal-election-cadidates-delete/{id}', 'InternalElectionCandidatesController@destroy')->name('internal-election-candidates.destroy')->middleware('page-perm:57,full');
    Route::get('internal-election-cadidates-search-fpm', 'InternalElectionCandidatesController@searchFpmUsers')->name('internal-election-candidates.search-fpm')->middleware('page-perm:57,full');
    Route::post('internal-election-cadidates-update-order/{id}', 'InternalElectionCandidatesController@updateOrder')->name('internal-election-candidates.update-order')->middleware('page-perm:57,full');

    //National Council Poll Questions Answer
    /*Route::resource('national-council-poll.questions.answers','NationalCouncilPollQuestionAnswersController');*/

    //National Council Poll — page 58, covers its Questions sub-feature too
    // Reset votes (clears every vote of one poll; locked with an SMS code sent to the fixed system phone)
    Route::get('national-council-poll/{id}/reset-votes', 'NationalCouncilPollResetController@form')->name('national-council-poll.reset-votes')->middleware(pagePermByUrl('admin.national-council-poll.reset-votes', 'full'));
    Route::post('national-council-poll/{id}/reset-votes/send-code', 'NationalCouncilPollResetController@sendCode')->name('national-council-poll.reset-votes.send')->middleware(pagePermByUrl('admin.national-council-poll.reset-votes', 'full'));
    Route::post('national-council-poll/{id}/reset-votes', 'NationalCouncilPollResetController@confirm')->name('national-council-poll.reset-votes.confirm')->middleware(pagePermByUrl('admin.national-council-poll.reset-votes', 'full'));
    Route::post('national-council-poll/{id}/closes-at', 'NationalCouncilPollController@updateClosesAt')->name('national-council-poll.closes-at')->middleware('page-perm:58,full');
    Route::post('national-council-poll/{id}/show-in-results', 'NationalCouncilPollController@updateShowInResults')->name('national-council-poll.show-in-results')->middleware('page-perm:58,full');
    // who voted + from which device (never WHAT they voted)
    Route::get('national-council-poll/{id}/voters', 'NationalCouncilPollVotersController@progress')->name('national-council-poll.progress')->middleware(pagePermByUrl('admin.national-council-poll.progress', 'view'));
    Route::get('national-council-poll/{id}/voters/screen', 'NationalCouncilPollVotersController@board')->name('national-council-poll.board')->middleware(pagePermByUrls(['admin.national-council-poll.progress', 'admin.council-screens.index'], 'view'));
    Route::get('national-council-poll/{id}/voters/screen-data', 'NationalCouncilPollVotersController@boardData')->name('national-council-poll.board-data')->middleware(pagePermByUrls(['admin.national-council-poll.progress', 'admin.council-screens.index'], 'view'));
    Route::get('national-council-poll/{id}/voters/screen-photo/{memberId}', 'NationalCouncilPollVotersController@boardPhoto')->name('national-council-poll.board-photo')->middleware(pagePermByUrls(['admin.national-council-poll.progress', 'admin.council-screens.index'], 'view'));
    // the candidates screen (list + one page per candidate with a countdown) and the form for each candidate's text and screen order
    Route::get('national-council-poll/{id}/candidates-screen', 'CouncilCandidateScreenController@screen')->name('national-council-poll.candidates-screen')->middleware(pagePermByUrls(['admin.national-council-poll.progress', 'admin.council-meetings.index', 'admin.council-screens.index'], 'view'));
    Route::get('national-council-poll/{id}/candidate-slide/{memberId}/{file}', 'CouncilCandidateScreenController@slide')->name('national-council-poll.candidate-slide')->where(['id' => '[0-9]+', 'memberId' => '[0-9]+', 'file' => '[A-Za-z0-9_-]+\.(png|jpg|jpeg)'])->middleware(pagePermByUrls(['admin.national-council-poll.progress', 'admin.council-meetings.index', 'admin.council-screens.index'], 'view'));
    Route::get('national-council-poll/{id}/candidate-pages', 'CouncilCandidateScreenController@edit')->name('national-council-poll.candidate-pages')->middleware('page-perm:58,full');
    Route::post('national-council-poll/{id}/candidate-pages', 'CouncilCandidateScreenController@update')->name('national-council-poll.candidate-pages.update')->middleware('page-perm:58,full');
    Route::get('national-council-poll/{id}/voters/export', 'NationalCouncilPollVotersController@progressExport')->name('national-council-poll.progress.export')->middleware(pagePermByUrl('admin.national-council-poll.progress', 'view'));
    // HIDDEN (no link anywhere): who voted for whom. Same one-time-code lock as the Internal Election's report.
    Route::get('national-council-poll/{id}/votes-report', 'NationalCouncilPollVotersController@votesReport')->name('national-council-poll.votes-report')->middleware([pagePermByUrl('admin.national-council-poll.votes-report', 'view'), 'ie-results-otp']);
    Route::get('national-council-poll/{id}/votes-report/export', 'NationalCouncilPollVotersController@votesReportExport')->name('national-council-poll.votes-report.export')->middleware([pagePermByUrl('admin.national-council-poll.votes-report', 'view'), 'ie-results-otp']);
    Route::get('national-council-poll/{id}/toggle-publish','NationalCouncilPollController@togglePublish')->name('national-council-poll.toggle-publish')->middleware('page-perm:58,full');
    Route::get('national-council-poll-results/data','NationalCouncilPollController@resultsOverviewData')->name('national-council-poll.results-overview.data')->middleware(pagePermByUrls(['admin.national-council-poll.results-overview', 'admin.council-screens.index'], 'view'));
    Route::get('national-council-poll-results','NationalCouncilPollController@resultsOverview')->name('national-council-poll.results-overview')->middleware(pagePermByUrls(['admin.national-council-poll.results-overview', 'admin.council-screens.index'], 'view'));
    Route::get('national-council-poll/{id}/results','NationalCouncilPollController@results')->name('national-council-poll.results')->middleware(pagePermByUrl('admin.national-council-poll.results-overview', 'view'));
    Route::get('national-council-poll-voters-template', 'NationalCouncilPollController@downloadVotersTemplate')->name('national-council-poll.voters-template')->middleware('page-perm:58,view');
    Route::get('national-council-poll/{id}/candidates/search', 'NationalCouncilPollQuestionsController@searchCandidates')->name('national-council-poll.candidates.search')->middleware('page-perm:58,full');
    Route::get('national-council-poll/{id}/candidates/photo/{memberId}', 'NationalCouncilPollQuestionsController@candidatePhoto')->name('national-council-poll.candidates.photo')->middleware('page-perm:58,full');
    Route::get('national-council-poll/{id}/voters/search','NationalCouncilPollController@searchVoters')->name('national-council-poll.voters.search')->middleware('page-perm:58,full');
    Route::post('national-council-poll/{id}/voters/add-one', 'NationalCouncilPollController@addVoter')->name('national-council-poll.voters.add-one')->middleware('page-perm:58,full');
    Route::post('national-council-poll/{id}/voters/sync-roster', 'NationalCouncilPollController@syncVotersFromRoster')->name('national-council-poll.voters.sync-roster')->middleware('page-perm:58,full');
    Route::delete('national-council-poll/{id}/voters/{permissionId}', 'NationalCouncilPollController@removeVoter')->name('national-council-poll.voters.remove')->middleware('page-perm:58,full');
    Route::resource('national-council-poll', 'NationalCouncilPollController')->except(['index', 'show'])->middleware('page-perm:58,full');
    Route::resource('national-council-poll', 'NationalCouncilPollController')->only(['index', 'show'])->middleware('page-perm:58,view');

    //National Council Poll Questions
    Route::resource('national-council-poll.questions', 'NationalCouncilPollQuestionsController')->except(['index', 'show'])->middleware('page-perm:58,full');
    Route::resource('national-council-poll.questions', 'NationalCouncilPollQuestionsController')->only(['index', 'show'])->middleware('page-perm:58,view');
});


//Route::get('/login/owner', 'Auth\OwnerLoginController@showLoginForm')->name('owner.login');
//Route::post('/login/owner', 'Auth\OwnerLoginController@login');
//Route::get('/owner/logout', 'Auth\OwnerLoginController@logout')->name('owner.logout');
Route::get('/admin/logout', 'Auth\LoginController@logout')->name('admin.logout');

// the public donation form (donations, donations/store, payment-mobile-response) was removed 2026-11-23: it let anyone create transaction rows,
// the payment gateway pages fail with 500 on production and no app screen uses it. The CMS Transactions pages (admin.*) are untouched.

// register is switched OFF: it would create a row in `users`, the table the CMS admin login uses
Auth::routes(['register' => false]);
