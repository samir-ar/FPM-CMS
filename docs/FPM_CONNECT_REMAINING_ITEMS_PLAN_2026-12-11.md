# FPM Workspace: the remaining FPM Connect menu items (plan, 2026-12-11)

Owner asked (2026-12-11): "can we do all of the remaining". Done already: Minutes, Referrals (incl. "referrals transferred to me" = My referrals switch).
Source: read-only inventory from the fpm-connect session (counts from ITS local DB, older than production = rough sizes). NOTHING BUILT YET; the owner gives the go and the order.

## Rules that apply to every item
- No /api/v1 endpoint exists for any of these 8 items: each one is new work on FPM Connect first (new `perms` entry + token scope, e.g. committees:read), then our CMS pass-through + access check, then the app screen. Read first, then write (single-use write token, Idempotency-Key, the web's own rules per record).
- Data stays in FPM Connect; our CMS stores none of it.
- Privacy (items 1-6 hold personal data): reduced read view (name, post, unit); phone and member id only where the role needs them; no bulk export; no offline caching of personal fields on the device.
- Member editing (items 1-4 writes) is BLOCKED until the external TWH member-API token is moved to config and renewed (an expired token silently saves nothing).

## Items
| # | Item | What | Who sees it | Size |
|---|---|---|---|---|
| 1 | هيئات الاقضية (district bodies) | 25 caza committees, ~1,459 seats, detail, history; web has edit + approval workflow | Secretariat, Admin, VP all; JudicialCommitteeFollower read-only; caza DepartmentAdmin/Secretariat Department own caza ("my department") | read-only MEDIUM; editing BIG |
| 2 | اللجان المركزية (central committees) | ~90 departments, same controller/pattern as 1 (one API serves both) | Secretariat, Admin, VP; dept roles own committee | together with 1 |
| 3 | هيئات محلية (local bodies) | ~1,298 bodies, ~3,408 seats, filters, print, photo per body, multi-step approval | staff + follower all; caza admin own caza; local admin own body | read-only MEDIUM (needs paging); approve/reject MEDIUM-BIG; create/edit BIG. Photo is a public /storage link: must be streamed through a checked route. "Local users" screen stays web-only |
| 4 | مكاتب (offices/sectors) | ~3 sectors, ~31 mini-committees, ~29 seats | staff; central-committee dept roles only if the committee has an active sector | read-only QUICK |
| 5 | استمارة معلومات شخصية | ~70-field personal form + PDF, ID/membership/signature files (served through a checked route); new, production count unknown | staff, HR reviewer, JC reviewer | MOST sensitive, BIG: LAST or web-only (status + PDF read-only at most) |
| 6 | تواصل (Tawasoul case reports) | ~1,337 cases (citizen name, phone, description = third-party data), + followers (~206, keep web-only) | Admin, TawasoulAdmin, Secretariat, VP, Secretariat Viewer, Tawasoul (~25, own caza), DepartmentAdmin of a caza | read + quick outcome MEDIUM; create/edit MEDIUM. Agree the citizen-phone rule first. Export web-only |
| 7 | دليل المستخدم (user guide) | static role-based text + "completed" flag | everyone | QUICK, static in the app |
| 8 | Tools | users/roles/departments/TWH sync | Admin only (2 users) | KEEP WEB-ONLY (security-sensitive; gateway refuses service tokens for Admin/manage_all by design) |

## Suggested order (fpm-connect's, Claude agrees)
1. User guide (static, no server work).
2. Offices, read-only.
3. Tawasoul case reports: read + quick outcome, then create/edit (after the citizen-phone rule is agreed).
4. District bodies + central committees, read-only (one API).
5. Local bodies read-only, then approve/reject.
6. Later, only after the TWH token is renewed: member editing for 1-4.
7. Personal information form: read/PDF only, or web-only.
8. Tools: web-only.

## Open decisions for the owner
- Go + order (default = the list above).
- Tawasoul: which fields of a citizen (phone) the app shows, and to whom.
- Items 5 and 8: confirm web-only / last.
- TWH token renewal (owner is handling it; blocks member editing only).
- Nothing is built, no store build, no production change until the owner says.

## Decisions
- 2026-12-11 owner: NO user guide in the app (item 7 dropped, nothing built). Next in order: item 4 Offices (read-only), only after the owner's OK.
- 2026-12-11 owner: START with item 1 (district bodies, read-only). fpm-connect sent the contract (ability committees:read; GET /api/v1/mobile/committees?kind=judicial|central, /{id}, /{id}/history, /my, /{id}/seats/{seat_id}/contact; per-record scope 404; published data only; 25 caza bodies north-to-south, ~90 central). OWNER RULE: the app matches the web exactly per role (member ID included where the web shows it on the page). fpm-connect asked to revise the per-role field table. Open: central committees 'my department' in the same release? Not built, no go for code yet.
- 2026-12-11 owner RULE for this whole batch: build and test each item on STAGING first (CMS patch + emulator with the live FPM Connect); NOTHING goes to production (CMS files, app build) until ALL the items are finished, then one production push. Item 1 (district bodies + central committees + my department) is on staging and works with real data; follower / DepartmentAdmin / tablet checks still open.
- 2026-12-11 item 4 OFFICES DONE on staging: fpm-connect 70d5013 (sam_dev, on its staging) + our CMS 5a57e2b + app d0468fe, tested end to end (staff 'all' on the emulator with real data; 'my' accounts + no-access by API; foreign-office 404 by fpm-connect unit test). Also fixed the gateway-client trap (CMS c7c77c8). Owner: 'same as web' confirmed. 'My' accounts not tried on the emulator. NEXT: item 6 Tawasoul (contract from fpm-connect, then the citizen-phone rule decision).
- 2026-12-11 item 6 TAWASOUL: contract v1 from fpm-connect (ability case_reports:read, write ability case_reports:write = quick outcome only; endpoints /api/v1/mobile/case-reports, /{id}, /{id}/quick-outcome). OWNER DECISIONS: phone shown as the web (A); failed outcome = status تمت + result سلبية as the web (quirk e kept); quick outcome TawasoulAdmin only; build GO given (staging only). Our half BUILT: CMS e759615, app (case reports commit). fpm-connect API not built yet (waits for Sam's OK in its session). Web gaps a-d, f not copied; flagged to the owner: web show/edit/update only check the list permission (any id opens), web quick-outcome route does not check TA, diaspora DepartmentAdmin sees all cazas by URL.
- 2026-12-11 (night) item 6 TAWASOUL: on STAGING CMS and tested on the emulator READ-ONLY with live data (staff account: tile, list 1499 with status counts, committee filter, 'تمت' filter, detail with full description). Quick outcome NOT tested end to end (writes hit the live FPM Connect; owner must choose a record). Staging CMS points at the LIVE FPM Connect.

- 2026-12-11 item 3 LOCAL BODIES: contract v1 (read + decisions + publish) from fpm-connect, design only. OWNER: 'do it as web' = everything incl. create/edit, circular options, PDF/Word; notes have no web screen so no action. Built so far: CMS 0e90b23 (reads, decision, publish) + app screens (reads, buttons, history). Contract for create/edit/circular/PDF received (limits 600 members, 512 KB body): NOT built; waits for the owner's go on the photo question and fpm-connect build. Nothing on staging yet (fpm-connect API not live).

## STATUS 2026-12-12 (end of day)
| # | Item | State |
|---|------|-------|
| 1 | District bodies + central committees (read) | built, on STAGING |
| 2 | (see earlier rows) | as before |
| 3 | LOCAL BODIES, complete as the web (read, approve/reject per stage, publish + circular options, create, edit, circular PDF/Word + preview) | built (CMS + app), on STAGING; fpm-connect API LIVE on production; emulator READ-ONLY tested; NO write tested (live host); photo upload NOT built |
| 4 | Offices (read) | done on staging |
| 5 | Personal-info form | not started (last / web-only) |
| 6 | Tawasoul (list, detail, quick outcome TawasoulAdmin) | on staging, read tested; quick outcome fake-tested only |
| - | Extra: FPM Connect Access page on STAGING + per-member Workspace ON/OFF + Turn all OFF/ON; app re-checks access every 30 s; menu entry when ANY area is open | done on staging |
| - | Member editing | blocked on TWH token renewal |

OPEN ASKS FOR THE OWNER (one at a time): (1) name ONE body + action to test the live writes (decision/publish/create/edit) and the Tawasoul quick outcome; (2) CMS App Versions 230040149 + smoke test; (3) delete production /tmp files; (4) optional committees route check on production; (5) mobile gateway IP allow-list; (6) browser checks security items #12-14; (7) tablet sound check of the news video.

ONE PRODUCTION PUSH (only when the owner says, after all items): CMS files (committees, offices, Tawasoul, local bodies, gateway fix in AppServiceProvider, Access page + switch) + migration 2026_12_12_100000_create_connect_workspace_blocks_table (the 2026_12_10 page migration is already on production) + routes/web.php + then the app build (no store build until "build"). Also run connect:sync-staff afterwards.

## Round 3 designs received from fpm-connect (2026-12-12), nothing built yet
- (c) Minutes: edit / delete / upload signed file (pdf/jpg/png, max 2 MB), only while the meeting has no file (else 409 locked); stats per department for users with scope "all". About 0.5 session.
- (d) Tawasoul: create / edit / delete cases (form-options, towns), followers list + add/edit, Excel exports (max 5000 rows), edit of outcome only with edit_outcome. Web hole d1: web lets a user open/change/delete another district's case by id; mobile will check scope. About 1 session.
- (e) Referrals: up to 5 files per call (20 MB each, 40 MB total), signing line extended; production PHP upload limits must be checked first. About 0.5 session.
- Waiting for: Sam's build go in the fpm-connect session; Round 4 (personal-info form) design.
- (f) Round 4, personal-info form (position applications), design received 2026-12-12: new abilities applications:read/write; list, form-options, member lookup with TWH prefill + locked fields, full record, files, PDF; create/edit (multipart, 3 uploads + signatures), HR and JC review stages. About 2 build sessions. Not built; waits for Sam's go in the fpm-connect session.
- fpm-connect total estimate: about 7 build sessions (2a ~2, 2b ~1, 3c ~0.5, 3d ~1, 3e ~0.5, 4f ~2), plus small extras (local bodies notes, member-list print, caza dashboard counts) folded into 2a.
- Owner decision 2026-12-12: referral attachments = 5 files per call (20 MB each, 40 MB total). Production PHP upload limits still to be checked before enabling.
- 2026-12-12 fpm-connect built committees Round 2(a) part 1 (ability committees:write, decision endpoint, pending list, my/history, actions and pending_edit on detail) on sam_dev ef0d5db, not live. Owner: 'as u like' -> CMS+app side will be built in one pass after parts 1 and 2 are live; waiting for the owner's go for part 2 in the fpm-connect session.
- 2026-12-12 fpm-connect built committees Round 2(a) part 2 (PUT /{id}, PUT /my, my/drafts + draft decision, posts, members lookup) on sam_dev d0ca7cb6, not on production. Parts 3-4 (create, publish+circular, rating, send_to_rating, change_active) still to come. CMS+app side waits until all parts are live.
- 2026-12-12 fpm-connect built committees Round 2(a) part 3 (create central committee, create-posts, publish + republish with circular, circular-preset/recipients/pdf/docx) on sam_dev 3854be18, not on production. Only part 4 (rating, send_to_rating, change_active) remains; then CMS+app build in one pass.
- 2026-12-12 fpm-connect built committees Round 2(a) part 4 (rating: my/rating-requests, rating/send, rate, rating_sendable, send_to_rating) on sam_dev 2840dd35 = Round 2(a) COMPLETE in code, not deployed to production fpm-connect. Open question to owner: build CMS+app half now against the written contract (fake-gateway tests only, no live test) or wait until it is deployed.
- 2026-12-12 Round 2(a) BUILT on our side (committed, tests only with fake FPM Connect; NO live test, the real API is not deployed): CMS ConnectCommittees + controller + 18 routes + access flags (commit ae4db73, 104 Connect tests pass); app: detail page shows the pending edit with approve/reject (reason on reject), edit members page (whole list, member lookup, base version), my department drafts approve/reject, my history, rating requests (rate, no re-rating), send to rating, create central committee, publish + circular (reuses the local bodies publish page), waiting-for-my-decision page. Not built: the "active" switch on central committees (change_active), district body create (web has none). Round 2(b) offices part 1 received (f645dd8c), not yet built on our side.
- 2026-12-12 Round 2(b) part 1 (office add/edit/deactivate, offices:write) BUILT on our side: CMS commit 5f34110 (109 Connect tests), app committed (6 offices tests). Fake-FPM-Connect tests only, no live test. Parts 2 (body create/edit with photo, posts, member lookup) and 3 still to come from fpm-connect.
- 2026-12-12 Round 2(b) part 2 (office body create/edit with photo, posts, member lookup, photo stream) BUILT on our side: CMS commit 865c88c (114 Connect tests), app committed (8 offices tests). Fake-FPM-Connect tests only. Body edit is POST (not PUT); photo = multipart data+file, jpg/png/webp max 10 MB. Part 3 (staff approve/reject + publish for offices) still to come from fpm-connect.
- 2026-12-12 Round 2(b) part 3 (staff approve/reject/publish an office body, flag decide_bodies, no circular for offices) BUILT on our side: CMS 116 Connect tests pass, app 10 offices tests pass. ROUND 2 (a + b) COMPLETE on our side, fake-answer tests only, nothing live. Round 3 and 4 wait for Sam's go in the fpm-connect session.
- 2026-12-12 Round 3 part 1 (minutes edit / delete / signed copy / edit form / monthly counts) BUILT on our side: CMS 122 Connect tests, app 16 minutes tests. Fake-answer tests only. Next from fpm-connect: Round 3 part 2 (Tawasoul), then referrals 5 attachments, then Round 4.

- 2026-12-12: Round 3 part 2a (Tawasoul add/edit/form-options/towns/edit-form/export) BUILT on our side (CMS + app), fake-answer tests only, nothing deployed. Next from fpm-connect: part 2b (followers module + followers export).

- 2026-12-12: Round 3 part 2b (Tawasoul town followers: list, export, form-options, towns, edit-form, add, edit; flags under perms.case_reports.followers -> area `case_followers`) CMS half BUILT (fpm-connect commit 1d71101b), fake-answer tests only (136 Connect tests pass). App half next.
- 2026-12-12: Round 3 part 2b app half BUILT (followers list + district filter + export + add/edit form; town_taken re-reads free towns). Fake-answer tests only, nothing deployed. Next from fpm-connect: referrals 5 attachments, Round 4.
- 2026-12-12: Round 3 part 3 (referrals, several files) CMS half BUILT (fpm-connect ce62147c, ships SWITCHED OFF there): app sends `files[]` + signed `file_list` [{sha256,name}] in the payload; CMS checks count/fingerprints/order, <=5 files, 20 MB each, 40 MB total, forwards as files[] with the multi-hash line; form-options limits now carry multi_file/files_per_request/files_total_kb/max_attachments/add_window_minutes. Fake-answer tests only. Owner must check production PHP limits before FPM Connect's switch is turned on. fpm-connect also fixed its upload 401 bug (server side, no change here).
- 2026-12-12: Round 3 part 3 app half BUILT: referral form + "add file" pick several files only when form-options/attachment limits say multi_file=true (else one file as before); checks count/size/total/20-attachment cap before sending; bad files named by number. Fake-answer tests only. Remaining from fpm-connect: Round 4 (personal-info form).
- 2026-12-13: Round 4 part 1 (personal-info forms, READ side; fpm-connect 357cd59c) CMS half BUILT: area `applications` (flags view/create/sees_all/review_hr/review_jc; staff sync opens it on ability applications:read + perms.applications.view), routes connect-applications{,-form,-lookup,-detail,-file}; 6 tests. Lookup creators-only, sends only {member_id}; files/PDF stream-only. Fake-answer tests only. App half next; Part 2 (write: create/edit/review) not yet announced.
- 2026-12-13: Round 4 part 1 app half BUILT: Workspace tile "استمارة المعلومات الشخصية" -> searchable list -> detail drawn from FPM Connect's layout (field groups, row tables, HR/JC reviews, photo/ID/signature/PDF viewers). Lookup + form-options exist on the CMS but no app screen yet (they belong to the create/edit form, Part 2). Fake-answer tests only; nothing deployed. Waiting for fpm-connect Part 2 (write).
- 2026-12-13: Round 4 part 2 (personal-info form WRITES: create, edit, files, clear signature; fpm-connect bfe8b08e) CMS half BUILT: routes connect-applications-create / -edit / -upload / -clear-signature (sealed); whole-form body (every key required, empty map stays {}), 256 KB cap, already_exists -> existing_id passed on; edit checked by FPM Connect (edit_main). Fake-answer tests only. App half next (lookup -> draft -> form, row tables incl. register rows with from_api, picture/card uploads, signature drawing as PNG). Part 3 (HR/JC reviews) waits for Sam's go in fpm-connect.
- 2026-12-13: Round 4 part 2 app half BUILT: "+" on the forms list -> member id -> lookup (new / existing opens it / hidden explained / not in register) -> form drawn from the layout (locked register cells disabled, register rows sent back with from_api and not removable, blank rows dropped, whole form sent every time); edit button on the detail page when edit_main; photo / ID / membership card pickers and a finger signature pad (PNG) upload after the save, retry keeps the form open in edit mode; delete-signature. Fake-answer tests only. Part 3 (HR/JC reviews) waits for Sam's go in fpm-connect.
- 2026-12-13: Round 4 part 3 (HR / JC reviews; fpm-connect 401c0eb4) CMS half BUILT: route connect-applications-review (PUT reviews/{hr|jc}, all five values, flags review_hr / review_jc), reviewer signatures upload/delete (hr-signature / jc-signature) checked against the review right. Fake-answer tests only. App half next.
- 2026-12-13: Round 4 part 3 app half BUILT: review cards on the form's detail page get "add / edit opinion" only with review_hr / review_jc; review screen (two dates, decision list, notes, officer, reviewer signature draw / delete), all five values sent every time. Fake-answer tests only. ALL announced fpm-connect parts (Round 2, 3, 4) are now built on our side; nothing deployed, no store build.
- 2026-12-13: Point 5 done in the app: every member-lookup 'not found' message (personal-info forms, committees, local bodies, offices) now reads "not found, or the register is unavailable, try again" (FPM Connect answers 404 for both cases). Point 3 done (PHP limits on both servers, multi-file ON on live FPM Connect). Point 4 (Tawasoul web by-id hole: show/edit/update/quick-outcome/delete only) with fpm-connect, waits for Sam's OK in its session. Points 6a/6b/6c open.
- 2026-12-13: Owner decision on point 6a (committee replacement person keeps the old person's blank fields, same as the web): LEAVE AS IS (take my recommendation). 6c (3 unprotected /api maintenance routes) = George removes them, nothing on our side.
- 2026-12-13: Point 6b (HR/JC reviews at create, web parity): owner said "as you find best" -> LEFT AS IS (two steps on the phone: create, then add the opinion). Can be added later on fpm-connect's server if wanted.
- 2026-12-13: Point 4 (Tawasoul WEB by-id hole) FIXED by fpm-connect on sam_dev 0902cace (view/edit/save/quick result/delete now use the same scope as the list; out of scope = 404; 5 web tests). NOT in main/production until Sam opens the PR and deploys (fpm-connect walks him through). Nothing on our side.
