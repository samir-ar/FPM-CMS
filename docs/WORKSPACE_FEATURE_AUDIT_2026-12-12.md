# FPM Workspace: web vs app feature audit (2026-12-12)

Source: fpm-connect's inventory of the WEB (4 messages, 2026-12-12) compared with the app code. "No API" = the mobile API does not expose it, so fpm-connect must design it first (they build only after the owner's go in their session).

Legend: DONE = in the app; MISSING = web has it, app does not; SKIP = admin-only / out of scope by design (admin accounts never get a mobile token).

## 1. Meeting Minutes
- DONE: list with central/local group picker + title search; detail (all fields, attendees, excuses, guests, agenda, content); signed file + PDF; create (attendees, excuses, guests, file, idempotency).
- DONE 2026-12-12 (Round 1): filter sheet with committee/body, location, start and end date (CMS passes `location` now).
- MISSING (no API): edit; delete; upload the signed file to an existing meeting (pdf/jpg/png, 2 MB); minutes dashboard/statistics.
- Note: web PDF button opens the signed file if present else the generated PDF; the app shows two buttons (fine).

## 2. Referrals
- DONE: all / my referrals, central/local picker, status chips with counts, filters (number, subject, type, year, month), detail with comments/transfers/approval badges/attachments, comment with tagged people, comment + transfer, status actions (approve, decline with reason, complete, hold, cancel, calendar question), PDF, e-mail PDF, create, edit.
- CORRECTION 2026-12-12: the committee/body filter (القسم / الهيئة) was ALREADY in the app; nothing missing.
- CHECK: several attachments at once (API takes one file per call).
- MISSING (no API): Export activities (Excel); deep link from the approval e-mail to the app.
- SKIP: referral types admin; dashboards.

## 3. District bodies + central committees + my department
- DONE: lists, live members (role profile), history, my department view.
- DONE 2026-12-12 (Round 1): status chips on the list now filter (on the phone).
- MISSING (no API): "under review" tab (pending edit); follower approve/reject; secretariat approve/reject; edit (staff) and my-department edit grid with member lookup and "send for review"; create body/committee; publish circular + circular PDF/Word; print view; send member to a central committee for rating + rating page; secretariat pending-edits page; my-department drafts + approve/reject; my-department history.
- SKIP: post order, bulk post rename, post add/remove, attendee approvals (admin).

## 4. Offices
- DONE: committee tiles with offices, bodies with status counts, body detail, history.
- DONE 2026-12-12 (Round 1): status chips filter and a name search (on the phone).
- MISSING (no API): add/edit/deactivate office; create/edit body (member grid, lookup, photo); approve/reject; publish circular.

## 5. Local bodies (built complete as the web)
- DONE: everything in the API (tiles, bodies, chips, search, detail, pending edit, history, 4 approval stages, publish + circular options, circular PDF/Word + preview, create, edit, lookup).
- MISSING: photo upload on create/edit (skipped); standalone Notes save (no API); member-list print (no API); caza dashboard (no API).

## 6. Tawasoul
- DONE: list (chips, committee/continent/country filters), detail, quick outcome (TawasoulAdmin).
- MISSING (no API): create; edit; delete; Excel export; local followers module (list/add/edit/export; towns per caza).

## 7. Personal-info form (استمارة معلومات شخصية)
- MISSING entirely, no API: member lookup, long multi-section form, files (photo, signature, ID, membership card), HR and JC review blocks, PDF, list + search.

## 8. Member editing
- Seats inside bodies: local bodies DONE; committees (area 3) and offices (area 4) MISSING (no API).
- Member record (TWH) cannot be edited anywhere in FPM Connect (lookup only).
- SKIP (admin-only): users, roles, attendees, departments CRUD, local-body users, resync.

## Suggested build order (owner to confirm)
1. Minutes (edit, delete, signed-file upload, list filters) 2. District bodies + my department edit/approve chain 3. Tawasoul create/edit/followers 4. Offices writes 5. Personal-info form.

## Progress log
- 2026-12-12 Round 1 done (no-API items): Minutes filters, offices chips + search, district bodies chips. Rounds 2-4 waiting for fpm-connect designs (message sent 2026-12-12: districts/committees/my department chain, offices writes, minutes edit/delete/upload, Tawasoul create/edit/delete/followers/exports, personal-info form contract + size estimate).
