# National Council session: checklist for Tuesday 1 December 2026, 3:00 pm

Owner's request (29 November): do this together on 1 December at 3 pm. Production only; the owner runs everything.

## Last recheck, before 7 pm (no testing)

Run `docs/COUNCIL_SESSION_RECHECK_2026-12-01.sql` (read only, one table, every row OK; rows 22 and 23 count people still to fix) and the server health command (see `OPERATIONAL_NOTES.md`, 1 December 10:59: both services active, 0 PHP warnings, 0 application errors).

## At 3 pm, before attendance and voting open

1. **Run the check** `docs/COUNCIL_SESSION_CHECK_2026-12-01.sql` (read only) and read the result together. Votes and attendance must be 0. Accepted `CHECK` rows are listed at the top of that file.
1b. **Sign-in check** `docs/COUNCIL_SESSION_LOGIN_CHECK_2026-12-01.sql` (read only): did member 100100235 sign in again **without the leading 0**, and who else shows as not logged in.
2. **Scanners:** https://fpmmobile.com/admin/users, "Grant Scan Access" for everyone who will scan. Each of them closes and reopens the app and sees the scan icon on Home.
3. **Candidates:** done on production 1 December 00:31: 14 of 14, slides for وديع عقل, وليد المدور, ألكسندر نعمه and (1 December morning) وليد الاشقر, owner's order. On the hall computer open https://fpmmobile.com/admin/national-council-poll/2/candidates-screen?from=screens, press Ctrl+F5, open each of those four once and look through the slides (see `CANDIDATE_SCREEN.md`).
4. **Screens:** open each one and press Ctrl+F5: attendance board (meeting 1, "Live display"), voting screen, candidates screen, results.
5. **Meeting:** the owner opens it at **7 pm** ("Open meeting" on meeting 1; closed until then, so no scanning or manual attendance before). 105 members, weight 755, half + 1 = 378.

5b. **Can vote** (on production since 30/11 22:23): before attendance opens, **every box on the council roster is unticked**. A scan or a manual record ticks the member. After a rehearsal, deleting attendance in the database does not untick; run `UPDATE fpm_db.council_roster_members SET can_vote = 0;`.

## Voting load (all 105 voters within 1 to 5 minutes)

- Ask every member to **sign in to the app before the session** (not at voting time).
- Have mobile data ready in case the hall Wi-Fi is slow.
- If a vote shows an error, the member can try again: the server allows only one vote per member.

## During the session

6. **Attendance:** scan the QR codes, or "Record attendance manually".
7. **Voting:** click **Publish** on the poll when voting opens (it closes at 22:30). **Only members marked arrived ("Can vote" ticked) can vote**; someone not scanned must be recorded manually or ticked on the roster, then reloads the app home page.
   - Option the owner liked (30/11), to show the poll before voting opens: set "Closes at" to a time already past, Save, then Publish (members see it, cannot vote; the home page banner says "انتهى وقت التصويت", which cannot be changed without an app build; the list says "التصويت غير متاح حالياً"). To avoid that banner before voting starts, do not publish early. **When voting starts, set "Closes at" back to 22:30 and Save**; members reload the home page.
8. **Results:** tick **Display** under "Show on results page" only when the results are to be shown (6 winners).
9. **If someone cannot sign in:** 3 login codes per member per day; 40 wrong codes from one internet address in 15 minutes blocks that whole Wi-Fi. CMS "Login Limits", "reset everybody", clears it.

## Do not

- Do not delete any votes or attendance once the session has started.
- Do not send a push notification to all members during the session.
- No server changes, restarts or cache clearing.

## After the session

10. Delete `council_qr_codes_20261129.pdf` and `council_call_list_20261201.xlsx` (names and phone numbers) from the Desktop.
11. Go through `docs/AFTER_SESSION_TODO.md`.
