<?php

use Illuminate\Http\Request;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/




Route::group(['namespace' => 'Api\V2', 'prefix' => 'v2/', 'middleware' => ['lang']], function(){
    // Route::post('google-forms', 'ApiController@getInternalProcess');
    // Route::post('single-google-form', 'ApiController@getSingleInternalProcess');

    Route::post('send-verification', 'RegistrationController@sendVerfication');
    Route::post('verify-pin', 'RegistrationController@verify_pin');
    Route::post('country-codes', 'ApiController@getCountryCodes');
    Route::post('app-versions', 'ApiController@appVersions');
    Route::post('social-links', 'CommunityController@getSocialLinks');
    Route::get('image-proxy', 'CommunityController@imageProxy');
    Route::get('member-photo/{memberId}', 'ApiController@getMemberPhoto');
    // FPM Academy brochure picture / PDF of a published course (public, like any brochure)
    Route::get('academy-file/{id}/{kind}', 'AcademyController@file')->where(['id' => '[0-9]+', 'kind' => 'image|pdf']);

    Route::group(['middleware' => ['my-auth-v2', 'fpm-auth']], function () {
        Route::post('my-profile', 'ApiController@myProfile');
        Route::post('refresh-permissions', 'ApiController@refreshPermissions');
        Route::post('update-profile-info', 'ApiController@updateProfileInfo');
        Route::post('my-directory-listing-status', 'CommunityController@getMyDirectoryListingStatus');
        Route::post('toggle-directory-listing', 'CommunityController@toggleMyDirectoryListing');
        // content the app never offers to guests: members only (political statements, legislative documents, laws stay public on purpose)
        Route::post('achievements', 'ApiController@getAchievements');
        Route::post('national-plans', 'ApiController@getNationalPlans');
        Route::post('faq-categories', 'ApiController@faqCategories');
        Route::post('faqs', 'ApiController@faqsByCategory');
        Route::post('get-payment-amounts', 'ApiController@getPaymentAmounts');
        // FPM Community (directory with phone numbers + posts): members only AND signed by the real app (app-signature, like the
        // elections and municipalities); directory-members and get-community are also capped per member (MemberPullGuard).
        // social-links (Talk to us) and image-proxy stay public. The app signs every request, so no app update is needed.
        Route::group(['middleware' => ['app-signature']], function () {
            Route::post('business-type', 'CommunityController@getBusinessTypes');
            Route::post('get-community', 'CommunityController@getCommunityPosts');
            Route::post('directory-members', 'CommunityController@getDirectoryMembers');
            Route::post('community-districts', 'CommunityController@getDistricts');
        });
        // Route::post('get-qr-code', 'ApiController@getQRCode');
        Route::post('google-forms', 'ApiController@getInternalProcess');
        Route::post('single-google-form', 'ApiController@getSingleInternalProcess');
        Route::post('memos', 'ApiController@getMemos');
        Route::post('members', 'ApiController@getMembers');
        Route::post('favorite-members', 'ApiController@getFavorites');

        // Signed (app-signature) on top of the normal login, same as the
        // Internal Election: proves the request came from the real app, not
        // a script reusing a captured token. The app attaches the signature
        // headers to every request, so no client change is needed to be
        // accepted here (the vote body's nested answers list is excluded
        // from signing on both sides - see app_signature_interceptor.dart).
        Route::group(['middleware' => ['app-signature']], function () {
            Route::post('national-council-poll-can-i-vote', 'ApiController@canIVoteToNationalCouncilPollMessage');
            Route::post('national-council-polls', 'ApiController@listNationalCouncilPolls');
            Route::post('national-council-poll-get', 'ApiController@getLatestNationalCouncilPoll');
            Route::post('national-council-poll-vote', 'ApiController@voteToNationalPoll');
        });


        /////////////////𝕀𝕟𝕥𝕖𝕣𝕟𝕒𝕝 𝔼𝕝𝕖𝕔𝕥𝕚𝕠𝕟/////////////////////
        // Signed (app-signature) on top of the normal auth — these hand
        // back real member PII (candidate photos tied to member_id, full
        // district voter lists with phone numbers), so beyond "is this a
        // valid login" we also require proof the request came from the
        // real app, not a script reusing a captured token.
        Route::group(['middleware' => ['app-signature']], function () {
            Route::get('get-internal-election-candidates','ApiController@getInternalElectionCandidates');
            Route::post('internal-election-selfie-upload-url','ApiController@internalElectionSelfieUploadUrl');
            Route::post('internal-election-vote','ApiController@internalElectionVote');
            Route::get('can-i-vote','ApiController@canIVoteEndpoint');
            Route::get('my-district-voters','ApiController@getMyDistrictVoters');
        });
        //////////////𝔼𝕟𝕕 𝕀𝕟𝕥𝕖𝕣𝕟𝕒𝕝 𝔼𝕝𝕖𝕔𝕥𝕚𝕠𝕟///////////////////

        // بلديات و مخاتير (names + phone numbers of every municipality member / mukhtar) and التنظيم الداخلي
        // (the party's internal rules). Both screens exist only for LOGGED-IN members in the app, yet these
        // endpoints used to answer anyone (بلديات/مخاتير needed only the request signature, التنظيم الداخلي
        // nothing at all). Now, like the voters list: a valid member login AND the signed-request check, plus a
        // per-member limit and an audit log of every pull (see guardDirectoryPull in ApiController). The app
        // already signs every request and sends the member's token, so no app change is needed.
        Route::group(['middleware' => ['app-signature']], function () {
            Route::post('internal-org', 'ApiController@getInternalOrg');
            Route::post('municipalities', 'ApiController@getMunicipalities');
            Route::post('municipality-members', 'ApiController@getMunicipalityMembers');
            Route::post('mukhtar-villages', 'ApiController@getMukhtarVillages');
            Route::post('mukhtars', 'ApiController@getMukhtars');
        });


        //New Endpoints

        #tracker
        Route::post('get-my-candidates-status','ApiController@getCandidates');
        Route::post('get-my-candidacy-status','ApiController@getCandidacy');

        //Albums
        //Route::post('delete-album','ApiController@deleteAlbum');
        //Route::post('delete-media','ApiController@deleteMedia');
        //Route::post('create-album','ApiController@createAlbum');
        //Route::post('add-media','ApiController@addMedia');



        //End of New Endpoints

        Route::post('become-a-volunteer', 'ApiController@becomeVolunteer');
        Route::post('volunteers', 'ApiController@volunteers');
        Route::post('news-like', 'ApiController@likeNews');
        Route::post('news-share', 'ApiController@shareNews');
        Route::post('event-like', 'ApiController@likeEvent');
        Route::post('event-share', 'ApiController@shareEvent');
        Route::post('upload-profile-photo', 'ApiController@uploadProfilePhoto')->middleware('throttle:12,1');
        Route::post('remove-profile-photo', 'ApiController@removeProfilePhoto')->middleware('throttle:12,1');
        Route::post('make-favorite', 'ApiController@favoriteMember');
        Route::post('talk-to-us', 'ApiController@userTalk');
        Route::post('logout', 'ApiController@logout');
        // Forms (2026-12-20): members answer the forms the CMS made for all members or for their groups
        Route::post('forms-list', 'FormsController@index');
        Route::post('form-get', 'FormsController@show');
        Route::post('form-submit', 'FormsController@submit')->middleware('throttle:20,1');
        Route::post('screen-protection', 'ApiController@screenProtection');
        Route::post('messages', 'ApiController@getMessages');
        Route::post('getGroups', 'ApiController@getGroups');
        Route::post('single-news', 'ApiController@getNewsById');
        Route::post('live-stream', 'ApiController@getLiveStream');
        // FPM Connect (Referrals + Meeting Minutes): what this signed-in member may see (2026-12-07)
        // viewing is also signed by the real app (like the elections), so a copied login token alone reads nothing.
        // connect-pull:read = hourly + daily cap per member (anti-scraping, see ConnectPullGuard); lookups and files get tighter caps below.
        Route::group(['middleware' => ['app-signature', 'connect-pull:read']], function () {
            Route::post('connect-access', 'ConnectController@access');
            Route::post('connect-minutes-filters', 'ConnectController@minutesFilters')->middleware('member-throttle:60');
            Route::post('connect-minutes', 'ConnectController@minutes')->middleware('member-throttle:60');
            Route::post('connect-minutes-detail', 'ConnectController@minutesDetail')->middleware('member-throttle:60');
            Route::post('connect-minutes-file', 'ConnectController@minutesFile')->middleware('member-throttle:20')->middleware('connect-pull:file');
            Route::post('connect-minutes-form', 'ConnectController@minutesFormOptions')->middleware('member-throttle:30');
            Route::post('connect-minutes-edit-form', 'ConnectController@minutesEditForm')->middleware('member-throttle:30');
            Route::post('connect-minutes-stats', 'ConnectController@minutesStats')->middleware('member-throttle:30');
            Route::post('connect-referrals', 'ConnectReferralsController@index')->middleware('member-throttle:60');
            Route::post('connect-referrals-detail', 'ConnectReferralsController@detail')->middleware('member-throttle:60');
            Route::post('connect-referrals-file', 'ConnectReferralsController@file')->middleware('member-throttle:20')->middleware('connect-pull:file');
            Route::post('connect-referrals-form', 'ConnectReferralsController@formOptions')->middleware('member-throttle:30');
            // District bodies + central committees, read only (2026-12-11)
            Route::post('connect-committees', 'ConnectCommitteesController@index')->middleware('member-throttle:60');
            Route::post('connect-committees-detail', 'ConnectCommitteesController@detail')->middleware('member-throttle:60');
            Route::post('connect-committees-my', 'ConnectCommitteesController@mine')->middleware('member-throttle:60');
            Route::post('connect-committees-history', 'ConnectCommitteesController@history')->middleware('member-throttle:60');
            Route::post('connect-committees-pending', 'ConnectCommitteesController@pending')->middleware('member-throttle:60');
            Route::post('connect-committees-my-history', 'ConnectCommitteesController@myHistory')->middleware('member-throttle:60');
            Route::post('connect-committees-drafts', 'ConnectCommitteesController@drafts')->middleware('member-throttle:60');
            Route::post('connect-committees-rating-requests', 'ConnectCommitteesController@ratingRequests')->middleware('member-throttle:60');
            Route::post('connect-committees-posts', 'ConnectCommitteesController@posts')->middleware('member-throttle:60');
            Route::post('connect-committees-create-posts', 'ConnectCommitteesController@createPosts')->middleware('member-throttle:60');
            Route::post('connect-committees-member', 'ConnectCommitteesController@member')->middleware('member-throttle:120')->middleware('connect-pull:lookup');
            Route::post('connect-committees-circular-preset', 'ConnectCommitteesController@circularPreset')->middleware('member-throttle:60');
            Route::post('connect-committees-circular-recipients', 'ConnectCommitteesController@circularRecipients')->middleware('member-throttle:60');
            Route::post('connect-committees-circular-file', 'ConnectCommitteesController@circularFile')->middleware('member-throttle:20')->middleware('connect-pull:file');
            // Offices (sectors + mini-committees), read only (2026-12-11)
            Route::post('connect-offices', 'ConnectOfficesController@index')->middleware('member-throttle:60');
            Route::post('connect-offices-bodies', 'ConnectOfficesController@bodies')->middleware('member-throttle:60');
            Route::post('connect-offices-body', 'ConnectOfficesController@body')->middleware('member-throttle:60');
            Route::post('connect-offices-history', 'ConnectOfficesController@history')->middleware('member-throttle:60');
            Route::post('connect-offices-departments', 'ConnectOfficesController@departments')->middleware('member-throttle:60');
            Route::post('connect-offices-posts', 'ConnectOfficesController@posts')->middleware('member-throttle:60');
            Route::post('connect-offices-member', 'ConnectOfficesController@member')->middleware('member-throttle:120')->middleware('connect-pull:lookup');
            Route::post('connect-offices-photo', 'ConnectOfficesController@photo')->middleware('member-throttle:60')->middleware('connect-pull:file');
            // Local bodies (هيئات محلية): reads (2026-12-11); the decisions and publish are writes below
            Route::post('connect-local-bodies', 'ConnectLocalBodiesController@index')->middleware('member-throttle:60');
            Route::post('connect-local-bodies-list', 'ConnectLocalBodiesController@bodies')->middleware('member-throttle:60');
            Route::post('connect-local-bodies-body', 'ConnectLocalBodiesController@body')->middleware('member-throttle:60');
            Route::post('connect-local-bodies-history', 'ConnectLocalBodiesController@history')->middleware('member-throttle:60');
            Route::post('connect-local-bodies-posts', 'ConnectLocalBodiesController@posts')->middleware('member-throttle:60');
            Route::post('connect-local-bodies-available', 'ConnectLocalBodiesController@available')->middleware('member-throttle:60');
            Route::post('connect-local-bodies-member', 'ConnectLocalBodiesController@lookup')->middleware('member-throttle:120')->middleware('connect-pull:lookup');
            Route::post('connect-local-bodies-circular-preset', 'ConnectLocalBodiesController@circularPreset')->middleware('member-throttle:60');
            Route::post('connect-local-bodies-circular-recipients', 'ConnectLocalBodiesController@circularRecipients')->middleware('member-throttle:60');
            Route::post('connect-local-bodies-circular-file', 'ConnectLocalBodiesController@circularFile')->middleware('member-throttle:20')->middleware('connect-pull:file');
            // Tawasoul case reports (list, detail; the quick outcome is a write and sits with the other writes below)
            Route::post('connect-case-reports', 'ConnectCaseReportsController@index')->middleware('member-throttle:60');
            Route::post('connect-case-reports-detail', 'ConnectCaseReportsController@detail')->middleware('member-throttle:60');
            Route::post('connect-case-reports-form', 'ConnectCaseReportsController@formOptions')->middleware('member-throttle:60');
            Route::post('connect-case-reports-towns', 'ConnectCaseReportsController@towns')->middleware('member-throttle:60');
            Route::post('connect-case-reports-edit-form', 'ConnectCaseReportsController@editForm')->middleware('member-throttle:60');
            Route::post('connect-case-reports-export', 'ConnectCaseReportsController@exportFile')->middleware('member-throttle:10')->middleware('connect-pull:file');
            Route::post('connect-case-followers', 'ConnectCaseReportsController@followers')->middleware('member-throttle:60');
            Route::post('connect-case-followers-export', 'ConnectCaseReportsController@followersExport')->middleware('member-throttle:10')->middleware('connect-pull:file');
            Route::post('connect-case-followers-form', 'ConnectCaseReportsController@followersForm')->middleware('member-throttle:60');
            Route::post('connect-case-followers-towns', 'ConnectCaseReportsController@followersTowns')->middleware('member-throttle:60');
            Route::post('connect-case-followers-edit-form', 'ConnectCaseReportsController@followersEditForm')->middleware('member-throttle:60');
            Route::post('connect-applications', 'ConnectApplicationsController@index')->middleware('member-throttle:60');
            Route::post('connect-applications-form', 'ConnectApplicationsController@formOptions')->middleware('member-throttle:30');
            Route::post('connect-applications-lookup', 'ConnectApplicationsController@lookup')->middleware('member-throttle:20')->middleware('connect-pull:lookup');
            Route::post('connect-applications-detail', 'ConnectApplicationsController@detail')->middleware('member-throttle:60');
            Route::post('connect-applications-file', 'ConnectApplicationsController@file')->middleware('member-throttle:30')->middleware('connect-pull:file');
            // Inventory (الجردة), reads (2026-12-18)
            Route::post('connect-inventory', 'ConnectInventoryController@home')->middleware('member-throttle:60');
            Route::post('connect-inventory-count', 'ConnectInventoryController@count')->middleware('member-throttle:60');
            Route::post('connect-inventory-items', 'ConnectInventoryController@items')->middleware('member-throttle:60');
            Route::post('connect-inventory-locals', 'ConnectInventoryController@locals')->middleware('member-throttle:60');
            Route::post('connect-inventory-report', 'ConnectInventoryController@report')->middleware('member-throttle:30');
            Route::post('connect-inventory-compare', 'ConnectInventoryController@compare')->middleware('member-throttle:30');
            Route::post('connect-inventory-stock', 'ConnectInventoryController@stock')->middleware('member-throttle:30');
            Route::post('connect-inventory-movements', 'ConnectInventoryController@movements')->middleware('member-throttle:60');
            Route::post('connect-inventory-units', 'ConnectInventoryController@units')->middleware('member-throttle:30');
            Route::post('connect-inventory-depots', 'ConnectInventoryController@depots')->middleware('member-throttle:30');
            Route::post('connect-inventory-export', 'ConnectInventoryController@export')->middleware('member-throttle:10')->middleware('connect-pull:file');
            // Room booking (حجز القاعات), reads (2026-12-18)
            Route::post('connect-rooms', 'ConnectRoomsController@index')->middleware('member-throttle:60');
            Route::post('connect-rooms-detail', 'ConnectRoomsController@detail')->middleware('member-throttle:60');
            Route::post('connect-rooms-booking-rooms', 'ConnectRoomsController@bookingRooms')->middleware('member-throttle:60');
            Route::post('connect-rooms-halls', 'ConnectRoomsController@halls')->middleware('member-throttle:30');
            Route::post('connect-rooms-schedule', 'ConnectRoomsController@schedule')->middleware('member-throttle:60');
            Route::post('connect-rooms-availability', 'ConnectRoomsController@availability')->middleware('member-throttle:60');
            Route::post('connect-rooms-departments', 'ConnectRoomsController@departments')->middleware('member-throttle:30');
        });
        // Changes (2026-12-08): signed too, with the whole content (recipients, file fingerprint) inside the signature ('sealed').
        Route::group(['middleware' => ['app-signature', 'sealed']], function () {
            Route::post('connect-minutes-create', 'ConnectController@minutesCreate')->middleware('member-throttle:10');
            // Room booking (حجز القاعات) writes (2026-12-18)
            Route::post('connect-rooms-request', 'ConnectRoomsController@request')->middleware('member-throttle:10');
            Route::post('connect-rooms-book-direct', 'ConnectRoomsController@bookDirect')->middleware('member-throttle:10');
            Route::post('connect-rooms-head-approve', 'ConnectRoomsController@headApprove')->middleware('member-throttle:10');
            Route::post('connect-rooms-head-decline', 'ConnectRoomsController@headDecline')->middleware('member-throttle:10');
            Route::post('connect-rooms-approve', 'ConnectRoomsController@approve')->middleware('member-throttle:10');
            Route::post('connect-rooms-decline', 'ConnectRoomsController@decline')->middleware('member-throttle:10');
            Route::post('connect-rooms-reassign', 'ConnectRoomsController@reassign')->middleware('member-throttle:10');
            Route::post('connect-rooms-cancel', 'ConnectRoomsController@cancel')->middleware('member-throttle:10');
            Route::post('connect-rooms-hall-create', 'ConnectRoomsController@hallCreate')->middleware('member-throttle:10');
            Route::post('connect-rooms-hall-update', 'ConnectRoomsController@hallUpdate')->middleware('member-throttle:10');
            // Inventory (الجردة) writes (2026-12-18)
            Route::post('connect-inventory-save', 'ConnectInventoryController@save')->middleware('member-throttle:10');
            Route::post('connect-inventory-submit', 'ConnectInventoryController@submit')->middleware('member-throttle:10');
            Route::post('connect-inventory-approve', 'ConnectInventoryController@approve')->middleware('member-throttle:10');
            Route::post('connect-inventory-return', 'ConnectInventoryController@returnCount')->middleware('member-throttle:10');
            Route::post('connect-inventory-prices', 'ConnectInventoryController@prices')->middleware('member-throttle:10');
            Route::post('connect-inventory-item-suggest', 'ConnectInventoryController@itemSuggest')->middleware('member-throttle:10');
            Route::post('connect-inventory-item-create', 'ConnectInventoryController@itemCreate')->middleware('member-throttle:10');
            Route::post('connect-inventory-item-update', 'ConnectInventoryController@itemUpdate')->middleware('member-throttle:10');
            Route::post('connect-inventory-item-merge', 'ConnectInventoryController@itemMerge')->middleware('member-throttle:10');
            Route::post('connect-inventory-item-delete', 'ConnectInventoryController@itemDelete')->middleware('member-throttle:10');
            Route::post('connect-inventory-round-create', 'ConnectInventoryController@roundCreate')->middleware('member-throttle:10');
            Route::post('connect-inventory-round-status', 'ConnectInventoryController@roundStatus')->middleware('member-throttle:10');
            Route::post('connect-inventory-local-settings', 'ConnectInventoryController@localSettings')->middleware('member-throttle:10');
            Route::post('connect-inventory-movement', 'ConnectInventoryController@movement')->middleware('member-throttle:10');
            Route::post('connect-inventory-movement-cancel', 'ConnectInventoryController@movementCancel')->middleware('member-throttle:10');
            Route::post('connect-inventory-depot-create', 'ConnectInventoryController@depotCreate')->middleware('member-throttle:10');
            Route::post('connect-inventory-depot-update', 'ConnectInventoryController@depotUpdate')->middleware('member-throttle:10');
            Route::post('connect-minutes-update', 'ConnectController@minutesUpdate')->middleware('member-throttle:10');
            Route::post('connect-minutes-delete', 'ConnectController@minutesDelete')->middleware('member-throttle:10');
            Route::post('connect-minutes-signed', 'ConnectController@minutesSigned')->middleware('member-throttle:10');
            Route::post('connect-committees-decision', 'ConnectCommitteesController@decision')->middleware('member-throttle:10');
            Route::post('connect-committees-edit', 'ConnectCommitteesController@edit')->middleware('member-throttle:10');
            Route::post('connect-committees-edit-my', 'ConnectCommitteesController@editMy')->middleware('member-throttle:10');
            Route::post('connect-committees-draft-decision', 'ConnectCommitteesController@draftDecision')->middleware('member-throttle:10');
            Route::post('connect-committees-create', 'ConnectCommitteesController@create')->middleware('member-throttle:10');
            Route::post('connect-committees-publish', 'ConnectCommitteesController@publish')->middleware('member-throttle:10');
            Route::post('connect-committees-rating-send', 'ConnectCommitteesController@ratingSend')->middleware('member-throttle:10');
            Route::post('connect-committees-rate', 'ConnectCommitteesController@rate')->middleware('member-throttle:10');
            Route::post('connect-offices-body-create', 'ConnectOfficesController@bodyCreate')->middleware('member-throttle:10');
            Route::post('connect-offices-body-edit', 'ConnectOfficesController@bodyEdit')->middleware('member-throttle:10');
            Route::post('connect-offices-body-decision', 'ConnectOfficesController@bodyDecision')->middleware('member-throttle:10');
            Route::post('connect-offices-body-publish', 'ConnectOfficesController@bodyPublish')->middleware('member-throttle:10');
            Route::post('connect-offices-create', 'ConnectOfficesController@create')->middleware('member-throttle:10');
            Route::post('connect-offices-edit', 'ConnectOfficesController@edit')->middleware('member-throttle:10');
            Route::post('connect-offices-deactivate', 'ConnectOfficesController@deactivate')->middleware('member-throttle:10');
            Route::post('connect-local-bodies-decision', 'ConnectLocalBodiesController@decision')->middleware('member-throttle:10');
            Route::post('connect-local-bodies-create', 'ConnectLocalBodiesController@create')->middleware('member-throttle:10');
            Route::post('connect-local-bodies-edit', 'ConnectLocalBodiesController@edit')->middleware('member-throttle:10');
            Route::post('connect-local-bodies-publish', 'ConnectLocalBodiesController@publish')->middleware('member-throttle:10');
            Route::post('connect-case-reports-outcome', 'ConnectCaseReportsController@outcome')->middleware('member-throttle:10');
            Route::post('connect-case-reports-create', 'ConnectCaseReportsController@create')->middleware('member-throttle:10');
            Route::post('connect-case-reports-edit', 'ConnectCaseReportsController@edit')->middleware('member-throttle:10');
            Route::post('connect-case-followers-create', 'ConnectCaseReportsController@followersCreate')->middleware('member-throttle:10');
            Route::post('connect-case-followers-edit', 'ConnectCaseReportsController@followersEdit')->middleware('member-throttle:10');
            Route::post('connect-applications-create', 'ConnectApplicationsController@create')->middleware('member-throttle:10');
            Route::post('connect-applications-edit', 'ConnectApplicationsController@edit')->middleware('member-throttle:10');
            Route::post('connect-applications-upload', 'ConnectApplicationsController@uploadFile')->middleware('member-throttle:20');
            Route::post('connect-applications-clear-signature', 'ConnectApplicationsController@clearSignature')->middleware('member-throttle:10');
            Route::post('connect-applications-review', 'ConnectApplicationsController@review')->middleware('member-throttle:10');
            Route::post('connect-referrals-comment', 'ConnectReferralsController@comment')->middleware('member-throttle:10');
            Route::post('connect-referrals-transfer', 'ConnectReferralsController@transfer')->middleware('member-throttle:10');
            Route::post('connect-referrals-status', 'ConnectReferralsController@status')->middleware('member-throttle:10');
            Route::post('connect-referrals-create', 'ConnectReferralsController@create')->middleware('member-throttle:10');
            Route::post('connect-referrals-edit', 'ConnectReferralsController@edit')->middleware('member-throttle:10');
            Route::post('connect-referrals-attach', 'ConnectReferralsController@attach')->middleware('member-throttle:10');
            Route::post('connect-referrals-email', 'ConnectReferralsController@email')->middleware('member-throttle:5');
        });

        Route::post('event-checkin', 'ApiController@checkInMember');
        Route::post('checkin-events', 'ApiController@getCheckinEvents');
        Route::post('council-meeting-checkin', 'ApiController@councilMeetingCheckIn');

        Route::post('get-my-community', 'CommunityController@getMyCommunityPosts');
        Route::post('create-community', 'CommunityController@createCommunityPost');
        Route::post('update-community/{id}', 'CommunityController@updateCommunityPost');


        /////// Delete Account /////////////////////
        Route::post('delete-account-verification', 'ApiController@deleteAccountVerification');
        Route::post('delete-account', 'ApiController@deleteAccount');
        ////////////////////////////////////////////

        Route::post('competency-vacancies', 'ApiController@getCompetencyVacancies');
        Route::post('competency-profile', 'ApiController@getCompetencyProfile');
        Route::post('competency-nominations', 'ApiController@submitCompetencyNomination');
    });


    Route::group(['middleware' => ['not-required-token', 'fpm-auth']], function(){
        // "Apply For Membership" form inside the app (guests, no login): stored in the CMS + e-mailed (2026-12-19)
        Route::post('membership-send-code', 'MembershipApplyController@sendCode')->middleware('throttle:10,10');
        Route::post('membership-verify', 'MembershipApplyController@verifyCode')->middleware('throttle:20,10');
        Route::post('membership-apply', 'MembershipApplyController@submit')->middleware('throttle:6,10');
        // FPM Talent: members AND guests (a guest only ever sees / sends what the CMS made public)
        Route::post('talent-config', 'TalentController@config');
        Route::post('talent-faqs', 'TalentController@faqs');
        Route::post('talent-guest-send-code', 'TalentController@guestSendCode');
        Route::post('talent-guest-verify', 'TalentController@guestVerify');
        Route::post('talent-submit', 'TalentController@submit');
        // FPM Academy (2026-12-04): members AND guests
        Route::post('academy-courses', 'AcademyController@courses');
        Route::post('academy-course', 'AcademyController@course');
        Route::post('academy-guest-send-code', 'AcademyController@guestSendCode');
        Route::post('academy-guest-verify', 'AcademyController@guestVerify');
        Route::post('academy-register', 'AcademyController@register');
        // (i-pay / e-bill removed 2026-11-23: old donation / bill payment endpoints, never called by the app, open to anyone, gateway pages fail)
        Route::post('news', 'ApiController@getNews');
        Route::post('paginated-news', 'ApiController@getNewsWithPagination')->name('api.news.paginated');
        Route::post('important-links', 'ApiController@getLinks');
        Route::post('webviews', 'ApiController@getWebviews');
        Route::post('get-wall-feed', 'ApiController@getWallFeed');

        // Guest-visible per admin's "Show For Guest" flag (see feature/guest-access-rules)
        Route::post('previous-events', 'ApiController@getPreviousEvents');
        Route::post('upcoming-events', 'ApiController@getUpcomingEvents');
        Route::post('upcoming-events-paginated', 'ApiController@getUpcomingEventsWithPagination');
        Route::post('previous-events-paginated', 'ApiController@getPreviousEventsWithPagination');
        Route::post('single-event', 'ApiController@getEventById');

        // Archive is fully open to guests — no per-item filtering
        Route::post('get-all-albums', 'ApiController@getAllAlbums');
        Route::post('get-album', 'ApiController@getAlbum');

        // Polls are visible to every guest — each poll's own "Show For Guest"
        // flag decides whether they can actually vote (can_participate),
        // not whether the poll shows up at all.
        Route::post('get-poll', 'ApiController@getPollById');
        Route::post('current-polls', 'ApiController@getPolls');
        Route::post('previous-polls', 'ApiController@getPreviousPolls');
        Route::post('answer-poll', 'ApiController@answerPoll');
    });


    Route::group(['middleware' => ['my-auth']], function(){
        Route::post('memo-files', 'ApiController@downloadMemoFiles');
        Route::post('login', 'RegistrationController@login');
    });


    // guest or member: a valid token = the whole list, no token = only the Founder and President boxes (see the controller)
    Route::post('representatives', 'ApiController@getRepresentatives')->middleware('not-required-token');
    Route::post('biography/{id}', 'ApiController@getBiographyDetails');
    // laws / political statements / legislative documents: a guest only gets what is ticked "Visible to guests"
    Route::post('laws', 'ApiController@getLaws')->middleware('not-required-token');
    Route::post('law-files', 'ApiController@downloadLawFiles')->middleware('not-required-token');
    Route::post('about-us', 'ApiController@aboutUs');
    Route::post('political-work', 'ApiController@getPoliticalWork')->middleware('not-required-token');
    Route::post('legislative-docs', 'ApiController@getLegislativeDocs')->middleware('not-required-token');
    Route::post('legislative-categories', 'ApiController@getLegislativeCategories');
    Route::post('legislative-subcategories', 'ApiController@getLegislativeSubcategories');
    Route::post('electoral-districts', 'ApiController@getElectoralDistricts');
    Route::post('towns', 'ApiController@getTowns');
    Route::post('competency-static-page', 'ApiController@getCompetencyStaticPage');

});


Route::group(['namespace' => 'Api', 'prefix' => '', 'middleware' => ['lang']], function(){

    // (the open legacy aliases send-verification / verify-pin / country-codes of this old group were removed 2026-11-23; the app uses /api/v2/)


    Route::group(['middleware' => ['my-auth', 'fpm-auth']], function () {
        Route::post('my-profile', 'ApiController@myProfile');
        Route::post('memos', 'ApiController@getMemos');
        Route::post('members', 'ApiController@getMembers');
        Route::post('favorite-members', 'ApiController@getFavorites');
        Route::post('current-polls', 'ApiController@getPolls');
        Route::post('previous-polls', 'ApiController@getPreviousPolls');
        Route::post('answer-poll', 'V2\ApiController@answerPoll');
        Route::post('previous-events', 'ApiController@getPreviousEvents');
        Route::post('upcoming-events', 'ApiController@getUpcomingEvents');
        Route::post('become-a-volunteer', 'ApiController@becomeVolunteer');
        Route::post('volunteers', 'ApiController@volunteers');
        Route::post('news-like', 'ApiController@likeNews');
        Route::post('news-share', 'ApiController@shareNews');
        Route::post('make-favorite', 'ApiController@favoriteMember');
        Route::post('talk-to-us', 'ApiController@userTalk');
        Route::post('logout', 'ApiController@logout');
        Route::post('messages', 'ApiController@getMessages');
        Route::post('getGroups', 'ApiController@getGroups');
        Route::post('single-event', 'ApiController@getEventById');
        Route::post('single-news', 'ApiController@getNewsById');
        Route::post('live-stream', 'ApiController@getLiveStream');
});


    // the old optional-token block of this group (api/news, paginated-news, important-links, webviews, i-pay, e-bill) was removed 2026-11-23:
    // no supported app calls it (the app uses /api/v2/); the news pagination link now resolves to the v2 route name.



    Route::group(['middleware' => ['my-auth']], function(){
        Route::post('memo-files', 'ApiController@downloadMemoFiles');
        Route::post('login', 'RegistrationController@login');
    });


    // the open legacy routes of the old API group (about-us, faq-categories, faqs, get-payment-amounts) were removed 2026-11-23: no supported app version calls them

});


Route::middleware('auth:api')->get('/user', function (Request $request) {

    return $request->user();
});
