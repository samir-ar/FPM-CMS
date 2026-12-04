# Production update, 4 December 2026

Owner runs every command. Order agreed 2026-12-04: staging tests (done) -> THIS production update -> store builds 4.4.27 on manual release -> release both.

Package on the Desktop: `cms_prod_release_20261204.tar.gz`, 135334 bytes, sha256 `ee6b62bb8d007719217cf79c4eef105a9ab6296c91dcaedf904d3269d42fe348`, 46 files (24 new, 22 changed), all identical to staging (checked). Contents: Firebase push (next to OneSignal), council poll start time, Uploaded photos page + `app_users.photo_status`, FPM Academy, leading-zero sign-in fix, app users Excel upload fix, district list without doubles, guest SMS code 2/day, Academy e-mail without member number.

Production state before: code of commit db97a38 (1 December). Migrations run one by one with `--path`. (`2026_11_19_100000` is already Ran on production since 24 Nov, batch 67: the old 'held back' note in memory was out of date.)

## Step 1: leading-zero check (read only) - DONE 2026-12-04, all 0

`docs/PRODUCTION_UPDATE_CHECK_2026-12-04.sql`.

## Step 2: upload and check the files (read only)

Upload `cms_prod_release_20261204.tar.gz` from the Desktop to `/tmp` (MobaXterm), then paste:

```
cd /home/fpm/public_html && ls -l /tmp/cms_prod_release_20261204.tar.gz && sha256sum /tmp/cms_prod_release_20261204.tar.gz && bad=0 && while read f h; do if [ -f "$f" ]; then a=$(tr -d '\r' < "$f" | md5sum | cut -c1-8); else a=none; fi; if [ "$a" != "$h" ]; then echo "DIFFERENT: $f now=$a expected=$h"; bad=1; fi; done <<'LIST'
app/Http/Controllers/Admin/AcademyCoursesController.php none
app/Http/Controllers/Admin/CheckinEventsController.php efeede22
app/Http/Controllers/Admin/CouncilMeetingsController.php 2c2e6395
app/Http/Controllers/Admin/CouncilRosterController.php 16011bfc
app/Http/Controllers/Admin/DirectoryMembersController.php 9d6d48bd
app/Http/Controllers/Admin/InternalElectionCandidatesController.php 3a34c3d5
app/Http/Controllers/Admin/InternalElectionController.php 45289165
app/Http/Controllers/Admin/MemberPhotosController.php none
app/Http/Controllers/Admin/NationalCouncilPollController.php a980a4f0
app/Http/Controllers/Api/V2/AcademyController.php none
app/Http/Controllers/Api/V2/ApiController.php cf046b4f
app/Http/Controllers/Api/V2/RegistrationController.php 4610cfd0
app/Http/Controllers/Api/V2/TalentController.php ab97e6c7
app/Http/Traits/BirthdayWishesTrait.php c10a4edf
app/Http/Traits/PushNotificationTrait.php 6c309630
app/Imports/DirectoryMembersImport.php 824f7e6a
app/Imports/InternalElectionAllowedVotersImport.php 0e1ab23a
app/Imports/PermittedUsersNationalCouncilPollImport.php 7e751a29
app/Imports/UsersImport.php 8b6c51a4
app/Listeners/SendPushNotification.php 76650a5a
app/Mail/AcademyRegistrationReceived.php none
app/Support/AcademyNotifier.php none
app/Support/FcmPush.php none
app/Support/MemberId.php none
app/Support/PushRegistration.php none
app/V2/AcademyCourse.php none
app/V2/AcademyFormItem.php none
app/V2/AcademyRegistration.php none
app/V2/CouncilNationalPoll.php d29d18f2
config/services.php 6ae6edea
database/migrations/2026_12_02_100000_add_fcm_token_to_app_users.php none
database/migrations/2026_12_03_100000_add_opens_at_to_council_national_polls.php none
database/migrations/2026_12_03_110000_add_photo_status_to_app_users.php none
database/migrations/2026_12_03_110100_add_member_photos_page.php none
database/migrations/2026_12_04_100000_create_academy_tables.php none
database/migrations/2026_12_04_100100_add_academy_page.php none
database/migrations/2026_12_04_120000_add_is_active_to_academy_form_items.php none
public/js/council-poll-list.js 38fa0c4a
resources/views/cms/academy/edit.blade.php none
resources/views/cms/academy/index.blade.php none
resources/views/cms/academy/question_row.blade.php none
resources/views/cms/academy/registrations.blade.php none
resources/views/cms/member_photos/index.blade.php none
resources/views/emails/academy_registration.blade.php none
routes/api.php 23567bd6
routes/web.php c58065c1
LIST
[ $bad = 0 ] && echo "FILES-AS-EXPECTED (46)"; grep -E '^(upload_max_filesize|post_max_size)' /etc/php/8.2/fpm/php.ini; echo "FCM lines in .env: $(grep -c '^FCM_' .env)"; php8.2 artisan migrate:status | grep -E '2026_11_19_100000|2026_12_0' ; echo CHECK-DONE
```

Wanted: sha256 as above, `FILES-AS-EXPECTED (46)`, no `DIFFERENT` line. The upload limits and the FCM count are for information (Academy brochure PDF up to 20 MB needs `post_max_size` > 20M; FCM 0 is fine for now). Before the files are extracted `migrate:status` cannot list the 7 new migrations (their files are not there yet); `2026_11_19_100000` shows Ran.

## Step 2 result (owner, 2026-12-04 ~17:50)

sha256 ee6b62bb... OK, `FILES-AS-EXPECTED (46)`, `FCM lines in .env: 0`, `2026_11_19_100000` Ran [67]. PHP upload limits on production: `upload_max_filesize = 2M`, `post_max_size = 8M` (too small for Academy files: CV 5 MB, brochure picture 8 MB, PDF 20 MB) - to raise as a separate step after the update.

## Step 3: apply (one && chain)

```
cd /home/fpm/public_html && ls -l /tmp/cms_prod_release_20261204.tar.gz && tar -czf /root/release_before_20261204.tar.gz app/Http/Controllers/Admin/CheckinEventsController.php app/Http/Controllers/Admin/CouncilMeetingsController.php app/Http/Controllers/Admin/CouncilRosterController.php app/Http/Controllers/Admin/DirectoryMembersController.php app/Http/Controllers/Admin/InternalElectionCandidatesController.php app/Http/Controllers/Admin/InternalElectionController.php app/Http/Controllers/Admin/NationalCouncilPollController.php app/Http/Controllers/Api/V2/ApiController.php app/Http/Controllers/Api/V2/RegistrationController.php app/Http/Controllers/Api/V2/TalentController.php app/Http/Traits/BirthdayWishesTrait.php app/Http/Traits/PushNotificationTrait.php app/Imports/DirectoryMembersImport.php app/Imports/InternalElectionAllowedVotersImport.php app/Imports/PermittedUsersNationalCouncilPollImport.php app/Imports/UsersImport.php app/Listeners/SendPushNotification.php app/V2/CouncilNationalPoll.php config/services.php public/js/council-poll-list.js routes/api.php routes/web.php && tar -xzf /tmp/cms_prod_release_20261204.tar.gz --no-same-owner && chown www-data:www-data app/Http/Controllers/Admin/AcademyCoursesController.php app/Http/Controllers/Admin/CheckinEventsController.php app/Http/Controllers/Admin/CouncilMeetingsController.php app/Http/Controllers/Admin/CouncilRosterController.php app/Http/Controllers/Admin/DirectoryMembersController.php app/Http/Controllers/Admin/InternalElectionCandidatesController.php app/Http/Controllers/Admin/InternalElectionController.php app/Http/Controllers/Admin/MemberPhotosController.php app/Http/Controllers/Admin/NationalCouncilPollController.php app/Http/Controllers/Api/V2/AcademyController.php app/Http/Controllers/Api/V2/ApiController.php app/Http/Controllers/Api/V2/RegistrationController.php app/Http/Controllers/Api/V2/TalentController.php app/Http/Traits/BirthdayWishesTrait.php app/Http/Traits/PushNotificationTrait.php app/Imports/DirectoryMembersImport.php app/Imports/InternalElectionAllowedVotersImport.php app/Imports/PermittedUsersNationalCouncilPollImport.php app/Imports/UsersImport.php app/Listeners/SendPushNotification.php app/Mail/AcademyRegistrationReceived.php app/Support/AcademyNotifier.php app/Support/FcmPush.php app/Support/MemberId.php app/Support/PushRegistration.php app/V2/AcademyCourse.php app/V2/AcademyFormItem.php app/V2/AcademyRegistration.php app/V2/CouncilNationalPoll.php config/services.php database/migrations/2026_12_02_100000_add_fcm_token_to_app_users.php database/migrations/2026_12_03_100000_add_opens_at_to_council_national_polls.php database/migrations/2026_12_03_110000_add_photo_status_to_app_users.php database/migrations/2026_12_03_110100_add_member_photos_page.php database/migrations/2026_12_04_100000_create_academy_tables.php database/migrations/2026_12_04_100100_add_academy_page.php database/migrations/2026_12_04_120000_add_is_active_to_academy_form_items.php public/js/council-poll-list.js resources/views/cms/academy/edit.blade.php resources/views/cms/academy/index.blade.php resources/views/cms/academy/question_row.blade.php resources/views/cms/academy/registrations.blade.php resources/views/cms/member_photos/index.blade.php resources/views/emails/academy_registration.blade.php routes/api.php routes/web.php && php8.2 -l app/Http/Controllers/Admin/AcademyCoursesController.php >/dev/null && php8.2 -l app/Http/Controllers/Admin/CheckinEventsController.php >/dev/null && php8.2 -l app/Http/Controllers/Admin/CouncilMeetingsController.php >/dev/null && php8.2 -l app/Http/Controllers/Admin/CouncilRosterController.php >/dev/null && php8.2 -l app/Http/Controllers/Admin/DirectoryMembersController.php >/dev/null && php8.2 -l app/Http/Controllers/Admin/InternalElectionCandidatesController.php >/dev/null && php8.2 -l app/Http/Controllers/Admin/InternalElectionController.php >/dev/null && php8.2 -l app/Http/Controllers/Admin/MemberPhotosController.php >/dev/null && php8.2 -l app/Http/Controllers/Admin/NationalCouncilPollController.php >/dev/null && php8.2 -l app/Http/Controllers/Api/V2/AcademyController.php >/dev/null && php8.2 -l app/Http/Controllers/Api/V2/ApiController.php >/dev/null && php8.2 -l app/Http/Controllers/Api/V2/RegistrationController.php >/dev/null && php8.2 -l app/Http/Controllers/Api/V2/TalentController.php >/dev/null && php8.2 -l app/Http/Traits/BirthdayWishesTrait.php >/dev/null && php8.2 -l app/Http/Traits/PushNotificationTrait.php >/dev/null && php8.2 -l app/Imports/DirectoryMembersImport.php >/dev/null && php8.2 -l app/Imports/InternalElectionAllowedVotersImport.php >/dev/null && php8.2 -l app/Imports/PermittedUsersNationalCouncilPollImport.php >/dev/null && php8.2 -l app/Imports/UsersImport.php >/dev/null && php8.2 -l app/Listeners/SendPushNotification.php >/dev/null && php8.2 -l app/Mail/AcademyRegistrationReceived.php >/dev/null && php8.2 -l app/Support/AcademyNotifier.php >/dev/null && php8.2 -l app/Support/FcmPush.php >/dev/null && php8.2 -l app/Support/MemberId.php >/dev/null && php8.2 -l app/Support/PushRegistration.php >/dev/null && php8.2 -l app/V2/AcademyCourse.php >/dev/null && php8.2 -l app/V2/AcademyFormItem.php >/dev/null && php8.2 -l app/V2/AcademyRegistration.php >/dev/null && php8.2 -l app/V2/CouncilNationalPoll.php >/dev/null && php8.2 -l config/services.php >/dev/null && php8.2 -l database/migrations/2026_12_02_100000_add_fcm_token_to_app_users.php >/dev/null && php8.2 -l database/migrations/2026_12_03_100000_add_opens_at_to_council_national_polls.php >/dev/null && php8.2 -l database/migrations/2026_12_03_110000_add_photo_status_to_app_users.php >/dev/null && php8.2 -l database/migrations/2026_12_03_110100_add_member_photos_page.php >/dev/null && php8.2 -l database/migrations/2026_12_04_100000_create_academy_tables.php >/dev/null && php8.2 -l database/migrations/2026_12_04_100100_add_academy_page.php >/dev/null && php8.2 -l database/migrations/2026_12_04_120000_add_is_active_to_academy_form_items.php >/dev/null && php8.2 -l routes/api.php >/dev/null && php8.2 -l routes/web.php >/dev/null && php8.2 artisan migrate --path=database/migrations/2026_12_02_100000_add_fcm_token_to_app_users.php --force && php8.2 artisan migrate --path=database/migrations/2026_12_03_100000_add_opens_at_to_council_national_polls.php --force && php8.2 artisan migrate --path=database/migrations/2026_12_03_110000_add_photo_status_to_app_users.php --force && php8.2 artisan migrate --path=database/migrations/2026_12_03_110100_add_member_photos_page.php --force && php8.2 artisan migrate --path=database/migrations/2026_12_04_100000_create_academy_tables.php --force && php8.2 artisan migrate --path=database/migrations/2026_12_04_100100_add_academy_page.php --force && php8.2 artisan migrate --path=database/migrations/2026_12_04_120000_add_is_active_to_academy_form_items.php --force && php8.2 artisan route:clear && php8.2 artisan view:clear && php8.2 artisan config:clear && chown -R www-data:www-data storage bootstrap/cache && systemctl reload php8.2-fpm && ls -l /root/release_before_20261204.tar.gz && echo RELEASE-APPLIED
```

`config:clear` because `config/services.php` changed. Read the output for `Error`, `Cannot open`, `No such file` before saying it worked.

## Step 4: check after (read only)

```
cd /home/fpm/public_html && bad=0 && while read f h; do a=$(tr -d '\r' < "$f" | md5sum | cut -c1-8); if [ "$a" != "$h" ]; then echo "DIFFERENT: $f now=$a expected=$h"; bad=1; fi; done <<'LIST'
app/Http/Controllers/Admin/AcademyCoursesController.php baedf7c5
app/Http/Controllers/Admin/CheckinEventsController.php 85e708e0
app/Http/Controllers/Admin/CouncilMeetingsController.php 3f2c8cc5
app/Http/Controllers/Admin/CouncilRosterController.php 863802e3
app/Http/Controllers/Admin/DirectoryMembersController.php 1c4f7bff
app/Http/Controllers/Admin/InternalElectionCandidatesController.php f83ed8f6
app/Http/Controllers/Admin/InternalElectionController.php 47b9635c
app/Http/Controllers/Admin/MemberPhotosController.php 7e8ac390
app/Http/Controllers/Admin/NationalCouncilPollController.php 869f4fd8
app/Http/Controllers/Api/V2/AcademyController.php 452baba3
app/Http/Controllers/Api/V2/ApiController.php 4e614233
app/Http/Controllers/Api/V2/RegistrationController.php c9db4ac7
app/Http/Controllers/Api/V2/TalentController.php e8f3aeb4
app/Http/Traits/BirthdayWishesTrait.php 12fba8db
app/Http/Traits/PushNotificationTrait.php e686df26
app/Imports/DirectoryMembersImport.php 9a44a9c8
app/Imports/InternalElectionAllowedVotersImport.php 7a7333c3
app/Imports/PermittedUsersNationalCouncilPollImport.php 1a2ab6a5
app/Imports/UsersImport.php 73c437a3
app/Listeners/SendPushNotification.php 4fb2a49f
app/Mail/AcademyRegistrationReceived.php 5800323c
app/Support/AcademyNotifier.php 06b1aaf4
app/Support/FcmPush.php 46273146
app/Support/MemberId.php 014b9b4d
app/Support/PushRegistration.php d74b3571
app/V2/AcademyCourse.php e80406c6
app/V2/AcademyFormItem.php 210ae43c
app/V2/AcademyRegistration.php 8d615d01
app/V2/CouncilNationalPoll.php 1e4666df
config/services.php 6731f0bc
database/migrations/2026_12_02_100000_add_fcm_token_to_app_users.php b63394c8
database/migrations/2026_12_03_100000_add_opens_at_to_council_national_polls.php 5875d86f
database/migrations/2026_12_03_110000_add_photo_status_to_app_users.php 53ca0af3
database/migrations/2026_12_03_110100_add_member_photos_page.php 3ec7f187
database/migrations/2026_12_04_100000_create_academy_tables.php f2e8436f
database/migrations/2026_12_04_100100_add_academy_page.php d9feff02
database/migrations/2026_12_04_120000_add_is_active_to_academy_form_items.php 9f9a9d26
public/js/council-poll-list.js 1ce8c618
resources/views/cms/academy/edit.blade.php b7221a72
resources/views/cms/academy/index.blade.php 668d550e
resources/views/cms/academy/question_row.blade.php 2ca2ac44
resources/views/cms/academy/registrations.blade.php c74bcc8e
resources/views/cms/member_photos/index.blade.php 8c3fb60a
resources/views/emails/academy_registration.blade.php b0c80b06
routes/api.php fd28f860
routes/web.php 7c7e5dbc
LIST
[ $bad = 0 ] && echo "FILES-UPDATED (46)"; php8.2 artisan migrate:status | grep -E '2026_11_19_100000|2026_12_0'; curl -s -o /dev/null -w "districts %{http_code}
" -X POST https://fpmmobile.com/api/v2/electoral-districts; echo "app errors today: $(grep -h "^\[$(date +%Y-%m-%d)" storage/logs/laravel*.log | grep -c '\.ERROR')"; echo AFTER-DONE
```

Wanted: `FILES-UPDATED (46)`, the 7 `2026_12_0...` migrations Ran.

## Step 5: Firebase key (later, separate)

Without `FCM_CREDENTIALS_PATH` in `.env` production keeps sending only through OneSignal, which is right until the new app is in the stores. Put the Firebase service-account file OUTSIDE `/home/fpm/public_html`, add the `.env` line, `config:clear`. Never paste the key in chat.

## Step 6: clean up

Delete `/tmp/cms_prod_release_20261204.tar.gz`. Keep `/root/release_before_20261204.tar.gz` until the owner says.
