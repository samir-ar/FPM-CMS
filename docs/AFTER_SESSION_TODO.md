# To do after the National Council session (1 December 2026)

Owner decided to leave these until after the session.

1. **FIRST (started 2026-12-02: sign-in fix built and tested locally, see OPERATIONAL_NOTES; still to do: staging, production, correct the stored accounts, decide about the attendance scan): find a fix for "signed in, but not recognised"** (owner, 30 November, asked again 1 December: "find a fix for this type of issue"). Seen twice before the session: 100100235 (typed 0100100235) and 801100103 (typed 0801100103, found the morning of the session). To cover: remove leading zeros at sign-in (below), correct the accounts already stored that way, and check for other ways the number can differ (spaces, Arabic digits) so the CMS lists, the poll voter list, attendance scanning and the app QR code always use the same number.
   **Sign-in: remove leading zeros automatically.** A member who types 0100100235 signs in, but then does not see the council poll, is refused at attendance and shows as "not logged in", because those compare the number as text. Small server fix, no app build. On 30 November production had 318 app accounts starting with 0 (105 had used the app, 15 in the last 7 days, 1 a council voter): decide then whether to correct existing ones (each is rewritten when the person signs in again).
2. **Server size** (4 cores): decide after the session.
3. **Store screenshots**: change them with the next app release (iOS needs a new version and build; see `fpm-flutter/BUILD_INFO.md`, "WAITING FOR THE NEXT BUILD").
4. **Push notifications: look at moving from OneSignal to Firebase Cloud Messaging** (owner, 30 November). Look first, decide after; nothing agreed to be changed or built. OneSignal bills (Growth plan, organization "Swift IT Solutions"): $59.08 on 29 October, $139.24 on 29 November (10,020 devices; about $1,670 a year at that level). The jump follows real use: 1,670 active app accounts 29 September to 28 October, 8,150 from 29 October to 28 November (production `user_activity_logs`). Sending through Firebase is free, but it means changing the app and the CMS sending code, a new release on both stores, and keeping both services for members on old versions. Check which OneSignal dashboard features are used. **2 December: owner DECIDED to do it (test on staging, then production); server and app code built locally, see OPERATIONAL_NOTES 2026-12-02 "DECIDED and BUILT locally"; still to do: staging test with the owner's Firebase key, production, store release, later cancel OneSignal. **3 December: WORKS ON STAGING** (key on staging, test member 202400199 received a bulk push through Firebase; Google Cloud shows Firebase Cloud Messaging API 1 request, 0% errors). Firebase push is free (Spark plan, no message limit).**
5. **"Can vote" ticks** (added 30 November): they stay after a meeting and after attendance is deleted in the database. Before the next session run `UPDATE fpm_db.council_roster_members SET can_vote = 0;` (or decide on an automatic reset).
6. **Production server restart** (noticed 1 December): the login banner says "System restart required" (running 460 days). Plan a quiet time, back up first; the owner runs it.
7. **Backup, then delete the council results** (owner, 1 December, evening). First download a backup to the owner's computer, then check it: (a) who voted for whom as Excel (the votes query with district, role and sector); (b) raw votes as CSV: `SELECT * FROM fpm_db.council_national_poll_votes WHERE poll_id = 2;`; (c) attendance as CSV: `SELECT * FROM fpm_db.council_meeting_attendance WHERE meeting_id = 1;`; (d) the results page as PDF: `/admin/national-council-poll/2/results` (Ctrl+P, Save as PDF); the row counts must match the number of voters. Then delete, but the owner has NOT yet said which: **A** hide only (untick Display, unpublish: reversible) or **B** erase the vote and attendance records (cannot be undone except from the backup). Ask, then prepare the command for the owner to run on production. Never delete before the backup is checked, and never while the session is still running.
8. **Push results page in the CMS** (owner, 3 December: "ok"). Google gives no clear worked/rejected list (Google Cloud metrics = accepted or not; Firebase Messaging reports = received/opened, a day late). Our server log already has, per push, `FCM push {"sent","failed","gone","title","image"}`. Idea: a small CMS page listing each push with date, title, sent, failed, gone (and the OneSignal side while both run). Not built; build only when the owner says.
9. **Council poll settings after the session** (owner's full list, 3 December): besides the "Can vote" reset (item 5), decide the poll's **Display** and **Publish** settings and its **Closes at** time.
10. **Delete private files** (owner's full list, 3 December): on the owner's Desktop `council_qr_codes_20261129.pdf` and `council_call_list_20261201.xlsx` (names and phone numbers) and the old deploy packages; on production, any files left in `/tmp` (owner runs it).
11. **"Apple is published" checklist** for iOS 4.4.23, if it still applies (see memory `project_apple_published_checklist`).

**Order the owner works in (pasted list, 3 December):** Right now: 1 backup results and check (item 7 first half), 2 delete results A or B (item 7 second half), 3 council settings (items 5 + 9), 4 private files (item 10). This week: 5 leading-zero fix (item 1: on staging since 2 Dec), 6 production restart (item 6), 7 server size (item 2). Later: 8 Firebase (item 4: WORKS ON STAGING 3 Dec), 9 store screenshots (item 3), 10 Apple checklist (item 11). Plus item 8 (Push results page) added 3 Dec.

**3 December, owner decision: points 1 and 2 (backup, then delete the council results = item 7) are POSTPONED about 2 weeks (around 17 December).** The owner keeps the results as the record until the election is closed. Do not raise them again before then; nothing is backed up or deleted now.

**3 December, point 3 (council settings) decided:** keep the "Can vote" ticks and the poll as they are. Instead the owner asked for a poll START TIME: the poll shows in the app once published, nobody can vote before "Opens at", with clear wording. Built and on staging (CMS OPERATIONAL_NOTES 2026-12-03); app Home tile fix waits for the next build; production later.

**6 December 2026, owner: items 1, 2, 3, 4, 5 and 9 are DONE** (1 leading-zero sign-in fix, 2 server size, 3 store screenshots, 4 Firebase push instead of OneSignal, 5 "Can vote" ticks, 9 council poll settings). Still open: 6 production restart, 7 backup then delete council results (postponed to about 17 December), 8 push results page (not built), 10 delete private files, 11 "Apple is published" checklist (check if it still applies).

**6 December 2026, owner: item 8 (push results page) is NOT NEEDED, dropped.** Owner also said push now goes through Firebase and OneSignal is being retired: waiting for all members to move to the latest app version (old versions still use OneSignal until they update).

**6 December 2026, owner: item 10 (delete private files) DROPPED.**

**6 December 2026, owner: item 11 ("Apple is published" checklist) DROPPED.** Open from the 11-item list: 6 (production restart) and 7 (back up, then delete council results, about 17 December).

## Open list as of 9 December 2026 (evening)

Release 4.4.30+230040149 (Google Play sent for review, iOS uploading) and the whole server side are done and verified (production == GitHub, 871 files).

**Owner:**
1. When both stores approve: publish both by hand, then CMS > App Versions: Android and iOS Version = `230040149` (Force Update stays ticked). Then a smoke test (Home, Referrals and Minutes live, a community post with links, municipality button on a multi-town town, scanner camera button on a REAL phone: it was shipped untested).
2. Live test of FPM Workspace on a TEST referral: create, comment, transfer, status, e-mail (real e-mails can go out); open a PDF/attachment; new meeting with a file.
3. Renew the TWH token (expires 10 December). It only affects the website's TWH seat sync, not the app gateway.
4. FPM Connect: set the role of user 202400199 back to DepartmentAdmin if not done.
5. Keep private: `/root/*_before_*` backups on production and `/root/env_before_connect_20261209` (contains secrets).
6. Item 6 (production restart, back up first) and item 7 (back up, then delete council results, about 17 December) from the list above are still open.

**Me, only when asked:** remaining FPM Workspace gaps 2 (app signing secret can be extracted), 3 (a permitted user can copy data slowly within limits), 4 (no record of who viewed what) and a full security review; profile-photo routes still share one per-IP rate limit; `docs/FPM_CONNECT_IN_APP_PLAN.md` is partly outdated (the build is described in OPERATIONAL_NOTES 2026-12-06 to 2026-12-09).

**Older, unchanged:** OneSignal is retiring as members update (cancel the plan when nobody needs it); live accounts 76, 123, 186, 187; shared-ID pairs 78/80 and 134/135; test meeting 423 to check/delete.

## Update 10 December 2026

- **4.4.30+230040149 is PUBLISHED on Google Play and the App Store (owner, 2026-12-10).**
- **Owner, still to do:** CMS > App Versions: Android and iOS Version = `230040149` (Force Update stays ticked) - not yet confirmed done. Then the smoke test (Home, Referrals and Minutes live, a community post with links, municipality button for a multi-town town, scanner camera button on a REAL Android phone).
- **DONE 2026-12-10:** one-time Excel report "news / events / push vs daily active members" (script `content_vs_activity_report.php`, owner ran it on production and downloaded the file). Owner has NOT yet shared the Excel for me to read; offered, waiting.
- **DONE 2026-12-10 10:41, ON PRODUCTION:** User Activity page has a new chart "Daily Active Members vs News & Events Published - Last 30 Days" (active members left scale, news + events created that day right scale, Flot). Staging does NOT have it. Owner to confirm it looks right.
- **Owner, cleanup on production:** delete `/tmp/cms_prod_activity_chart_20261210.tar.gz`, `/tmp/content_vs_activity_report.php`, `/tmp/content_vs_activity.xlsx`. Backup `/root/activity_chart_before_20261210.tar.gz` stays until the owner says.
- Everything else from the 9 December list is unchanged (live referral test, TWH token, role of 202400199, private backups, items 6 and 7, the older opens).
- **2026-12-10 10:48 ON PRODUCTION:** chart now has 3 lines (active members, news, events) with a hover popup. Extra /tmp file to delete: `/tmp/cms_prod_activity_chart2_20261210.tar.gz`.
- **2026-12-10 10:54 ON PRODUCTION:** chart hover popup fixed. Extra /tmp file to delete: `/tmp/cms_prod_activity_chart3_20261210.tar.gz`. Owner to confirm the hover now works.
- **2026-12-10 11:20 ON PRODUCTION:** chart = news + events only (active-members line removed). Extra /tmp file to delete: `/tmp/cms_prod_activity_chart4_20261210.tar.gz`.
- **2026-12-10:** owner saw Referrals but no Minutes in the new app. Cause (checked on staging, read-only): member 202400199 has role "Event Planner" in FPM Connect (referrals only); DepartmentAdmin/Secretariat roles get both. Owner will set the role back to DepartmentAdmin in FPM Connect; the access list refreshes at 07:00, 13:00, 19:00 or by `php8.2 artisan connect:sync-staff` (owner-run on production). Not an app or server bug.
- **2026-12-10:** "FPM Connect Access" page (Administration, Refresh now button) built + committed (6e28a7b); production Step 2 sent, waiting for the owner's output (`CONNECTACCESS-APPLIED`). Then: owner sets role of 202400199 back to DepartmentAdmin in FPM Connect and presses Refresh now; check Minutes shows in the app. Extra /tmp file to delete: `/tmp/cms_prod_connect_access_20261210.tar.gz`. Staging does not have the page.
- **2026-12-10 11:49 ON PRODUCTION (confirmed):** "FPM Connect Access" page works (button pressed, ok) and now lists members with access + roles. Still to do by the owner: set role of 202400199 back to DepartmentAdmin in FPM Connect, press Refresh now, check Minutes shows in the app. Extra /tmp files to delete: `cms_prod_connect_access_20261210.tar.gz`, `cms_prod_connect_access2_20261210.tar.gz`.
- **2026-12-10 (open, owner):** referrals/minutes missing for 202400199 = department wiped in FPM Connect by saving the Update user form (attendee dropdown hides the user's own attendee). Owner to run Block 1 (read-only) from `docs/FPM_CONNECT_USER35_DEPARTMENT_FIX_2026-12-10.md` on the FPM Connect prod DB and paste the result; then Block 2; then CMS FPM Connect Access > Refresh now; then check the app. Until fixed: do NOT save the Update user form of attendee-linked users. Decision pending: let the fpm-connect session make the form fix (A+B).

## Update 13 December 2026 (end of day): what is done and what is open
**DONE today (owner + assistant):**
- The whole FPM Connect batch (committees, offices, local bodies, Tawasoul + town followers, personal-info forms, several referral files, access page columns + workspace switch, migration 2026_12_12_100000) is ON PRODUCTION (19:23, `CONNECTALL-APPLIED`; `connect:sync-staff` = 121 members, 2 ambiguous). Owner saw the new columns on the production Access page. /tmp package deleted. GitHub pushed.
- fpm-connect fix a41bdf9f (committee PDF/Word only with at least one active member) deployed by the owner.
- Old app 4.4.30 checked against the new server: works.
- App 4.4.31+230040150 BUILT: Android .aab (on the owner's Desktop) and iOS ipa (built on the Mac, checks passed). NOT uploaded yet at the time of writing.
**OPEN (in this order):**
1. Owner: upload the .aab to Google Play (Production > new release, ONLY the .aab, release notes EN/AR, Managed publishing: press Publish after approval) and the ipa with Transporter > App Store Connect (version 4.4.31, manual release, What's New). Then publish both by hand.
2. Owner: CMS > App Versions: Android + iOS Version = **230040150** (Force Update ticked) after each store really shows 4.4.31 (the older 230040149 entry is superseded). Then a smoke test.
3. **Anti-scraping guard for the Workspace (CMS commit 1ca345f, LOCAL ONLY):** `connect-pull` middleware (read 600/h 3000/d, lookup 40/h 150/d, file 30/h 150/d; log lines connect_pull / connect_pull_heavy_use / connect_pull_rate_limited / connect_pull_daily_cap). Owner said: store upload first, then this. Then staging test, then production (3 files: ConnectPullGuard.php, Kernel.php, routes/api.php; no migration, no app change). Reading the warnings: `grep connect_pull storage/logs/laravel-*.log`. Optional later: an e-mail/push alert (offered, not decided).
4. Owner: ONE named record + action to test a live write (local-body decision/publish, Tawasoul quick outcome); referral attachment picker was only tested with fake answers.
5. Old opens unchanged: items 6 (production restart) and 7 (delete council results ~17 Dec), role of member 202400199, TWH token renew.
6. Not built (by decision): central-committee active switch, district body create, local bodies photo upload, Tawasoul followers delete. fpm-connect side: George removes the 3 unprotected /api maintenance routes (point 6c).
7. Production backups kept until the owner says: /root/connect_all_before_20261213.tar.gz.

## Update 14 December 2026
- **DONE:** 4.4.31+230040150 approved and RELEASED on Google Play and App Store (owner, 2026-12-14). Open list item 1 is finished.
- **NEXT:** (2) CMS > App Versions: Android + iOS = 230040150 (Force Update ticked), then the smoke test; (3) anti-scraping guard `connect-pull` (commit 1ca345f): staging test, then production 3 files. Rest of the list unchanged.

## Update 14 December 2026 (evening)
- **DONE on production:** Academy "registration not open yet" tick + the 5 real courses (published, registration blocked); Community "Add Community Post" button; 8 business types; 4 Community posts (ids 1-4: بترونيّات, blu, Bechtoudar, Swift IT Solutions). /tmp cleaned by the owner.
- **OPEN (new):** (a) upload the 5 Academy pictures (2027 version, made in `%TEMP%\tayyar_x\img\course_2..6.png`) to the 5 production courses in the CMS - staging still shows the 2026 pictures, replace them with the 2027 ones; (b) Academy dates: when decided, untick "Registration not open yet" and set the opening/closing dates; (c) contact details (phone/email/address) for the 3 new Community posts; (d) Media course (وحدة الاعلام...) has an empty description - the slide had only a title.
- **Still open from before:** App Versions 230040150 + smoke test; anti-scraping guard `connect-pull` (1ca345f) staging then production; items 6, 7 and the rest of the 13 Dec list.

## Update 19 December 2026
- **DONE on production (owner ran every command):** CMS package `cms_prod_workspace_20261219` = Workspace anti-scraping guard (`connect-pull`) + Inventory (الجردة) + Room booking (حجز القاعات) server code, 9 files, no migration; `.env` FPM_CONNECT_TIMEOUT=30; staff refresh (122 members); 45 routes; all fingerprints matched. Backups kept: `/root/workspace_before_20261219.tar.gz`, `/root/env_before_fpmconnect_timeout_20261219`. FPM Connect production also has Inventory, Rooms and the room-manager / direct-booking change.
- **DONE in the app:** Inventory and Rooms screens, Events-style rooms calendar, direct booking, Android + iOS 4.4.32+230040151 built and checked. **UPLOADED to Google Play and App Store 2026-12-19 (in review, manual release).** Live on both stores is still 4.4.31+230040150.
- **OPEN (in this order):**
  1. Owner: delete `/tmp/cms_prod_workspace_20261219.tar.gz` on production.
  2. When Google Play and the App Store are approved, owner publishes both by hand; then CMS > App Versions Android + iOS = **230040151** (Force Update ticked, iOS only after the App Store shows 4.4.32), then the smoke test.
  3. FPM Connect web page /rooms/manage: add the rooms (none exist yet) and add Pamela, Nicole and (later) Johny Daccache under "مسؤولو القاعات"; then a staff refresh and a check that they see "حجز قاعة".
  4. Live WRITE test (owner OK + the account to use): a room booking (needs a room), an Inventory count (needs an open round).
  5. Old opens: items 6 (production restart) and 7 (delete council results), Academy 2027 pictures and dates, contact details of 3 Community posts, role of member 202400199, TWH token.

