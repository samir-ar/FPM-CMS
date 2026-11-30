# National Council session: checklist for Tuesday 1 December 2026, 3:00 pm

Owner's request (29 November): do this together on 1 December at 3 pm. Production only; the owner runs everything.

## At 3 pm, before attendance and voting open

1. **Run the check** `docs/COUNCIL_SESSION_CHECK_2026-12-01.sql` (read only) and read the result together. Votes and attendance must be 0. Accepted `CHECK` rows are listed at the top of that file.
1b. **Sign-in check** `docs/COUNCIL_SESSION_LOGIN_CHECK_2026-12-01.sql` (read only): did member 100100235 sign in again **without the leading 0**, and who else shows as not logged in.
2. **Scanners:** https://fpmmobile.com/admin/users, "Grant Scan Access" for everyone who will scan. Each of them closes and reopens the app and sees the scan icon on Home.
3. **Candidate texts:** if the files of Walid el Ashkar and Ramzi Dassoum have arrived, add them (full text, staging first).
4. **Screens:** open each one and press Ctrl+F5: attendance board (meeting 1, "Live display"), voting screen, candidates screen, results.
5. **Meeting:** open (no "Closed" label), 105 members, weight 755, half + 1 = 378.

## Voting load (all 105 voters within 1 to 5 minutes)

- Ask every member to **sign in to the app before the session** (not at voting time).
- Have mobile data ready in case the hall Wi-Fi is slow.
- If a vote shows an error, the member can try again: the server allows only one vote per member.

5b. **Can vote** (only if it has been put on production): before attendance opens, **every box on the council roster is unticked**. A scan or a manual record ticks the member. After a rehearsal, deleting attendance in the database does not untick; run `UPDATE fpm_db.council_roster_members SET can_vote = 0;`.

## During the session

6. **Attendance:** scan the QR codes, or "Record attendance manually".
7. **Voting:** click **Publish** on the poll when voting opens (it closes at 22:30). **If "Can vote" is on production: only members marked arrived (ticked) can vote**; someone not scanned must be recorded manually or ticked on the roster, then reloads the app home page. If it is not on production, attendance does not restrict voting: everyone on the voter list (105) can vote.
   - Option the owner liked (30/11), to show the poll before voting opens: set "Closes at" to a time already past, Save, then Publish (members see it, cannot vote; the home page banner says "انتهى وقت التصويت", which cannot be changed without an app build; the list says "التصويت غير متاح حالياً" if the new wording is on production). To avoid that banner before voting starts, do not publish early. **When voting starts, set "Closes at" back to 22:30 and Save**; members reload the home page.
8. **Results:** tick **Display** under "Show on results page" only when the results are to be shown (6 winners).
9. **If someone cannot sign in:** 3 login codes per member per day; 40 wrong codes from one internet address in 15 minutes blocks that whole Wi-Fi. CMS "Login Limits", "reset everybody", clears it.

## Do not

- Do not delete any votes or attendance once the session has started.
- Do not send a push notification to all members during the session.
- No server changes, restarts or cache clearing.

## After the session

10. Delete `council_qr_codes_20261129.pdf` from the Desktop.
11. Go through `docs/AFTER_SESSION_TODO.md`.
