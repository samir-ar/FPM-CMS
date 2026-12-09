> STATUS 2026-12-09: this plan was built. The CMS side is ON PRODUCTION (see OPERATIONAL_NOTES 2026-12-06 to 2026-12-09); the app side ships in 4.4.30+230040149 (in store review). Parts of the text below are the original plan and are partly outdated.

# Plan: FPM Connect Referrals and Meeting Minutes inside the mobile app

Written 2026-12-07. NOTHING of the app/CMS part is built yet. The owner decides every step; no app build until he says "build".

## Goal (owner)
Access in the app follows the users created in FPM Connect. Create or disable a user in FPM Connect and the app follows; no second staff list in the app.

## How it works
1. The member signs in to the app as usual (phone + SMS). Our CMS knows the member ID.
2. The CMS asks FPM Connect: "is there an active user whose member ID (users.party_number) is this?"
3. Found, active, exactly one account: the app shows Referrals / Meeting Minutes; what the person can do and see follows the FPM Connect role, permissions and department. No match, disabled (status 0) or more than one account: no access.
4. The app never talks to FPM Connect and never sees its password. The CMS calls FPM Connect server to server with a server key kept in `.env` (key name only here, never the value) and acts for that account.

## Decision 2026-12-07 (owner): stored table, refreshed 3 times a day
Instead of asking FPM Connect for every member, our CMS keeps a table `connect_staff_access` (member ID, FPM Connect user id, active, roles, the permission flags for Minutes and Referrals, department, local committee, last synced). NOBODY types it: a scheduled job refreshes it from FPM Connect **3 times a day** (not every minute) and removes people no longer in FPM Connect's list. App sign-in checks this local table (fast, works if FPM Connect is down). The table only decides what the app SHOWS; when the person opens or saves something our server asks FPM Connect for a short-lived pass and FPM Connect checks the real permissions again. Guards: never wipe the table if the sync fails or returns far fewer rows; a "sync now" button for emergencies. Two accounts with one member ID = ambiguous = no access in version 1.

## SECURITY REQUIREMENTS (owner 2026-12-07: "in a secure and safe way, no hackers can interfere")
Fail closed (doubt = no access, no token). Keys only in `.env` (never git, logs, chat or the app), constant-time compare, rotation plan. Server-to-server calls signed (HMAC over method + path + body hash + timestamp + one-time nonce, 60 s window, replay protection, HTTPS only, IP allowlist, rate limits, every call logged without secrets or personal data). The member ID comes ONLY from our verified SMS login, never from the app's request body. FPM Connect pass = 15 minutes, read-only, one account, re-checked live (active, still has that member ID, not Admin). Least data in every answer (no attendee phones/IDs/e-mails). Files and PDF only through the per-meeting access check, no public URLs. Inputs validated and capped, bound queries only. Attack tests (forged/expired signature, replay, wrong member ID, another person's meeting, disabled/ambiguous/Admin account, oversized page, path traversal). Security review of the diff and a staging test with fake data BEFORE any production step.

## Decision 2026-12-07 (owner): no copy of the data
Minutes and Referrals stay in FPM Connect. Our CMS is only a go-between: it stores the access table and nothing else; each request is checked against it, then FPM Connect gives a short pass and answers with a slim shape that the CMS passes to the app. No minutes, referrals or attendees are copied into our CMS.

## State (2026-12-07)
- LIVE FPM Connect: users.party_number exists and is filled on 131 of 139 accounts (3 shared pairs = the same person with two accounts: 1/35, 78/80, 134/135). Accounts 76, 123, 186, 187 still need their member ID typed by hand in the Edit User box (owner: later). 167 (not a member) and the 3 test accounts (114, 117, 128) stay empty on purpose.
- FPM Connect has the Member ID box on Add/Edit User and a Member ID column on /tools/users (commit 81831d7, main 4fe0490).
- FPM Connect already has a token API `/api/v1` (Sanctum, Swagger at `/api/docs`) that runs the web controllers; payloads are "view data".
- Only staff with a users row can use these features (111 of 137 locally); members have no FPM Connect login.

## Build order (each step: local, then staging, then production; app only when the owner says "build")
1. FPM Connect (small): lookup "who has this member ID" for our server + a safe way to act for that account. DESIGN requested from the fpm-connect session 2026-12-07; no code yet.
2. CMS: matcher (member ID first; phone never decides alone), proxy endpoints, no access on any doubt.
3. App: Meeting Minutes, VIEW ONLY first (list with filters, detail, signed file), then create/edit/delete/print by permission.
4. App: Referrals: my referrals, list, detail (transfers, comments, attachments), create (activity fields), transfer, approve, status. Has e-mails and an Outlook calendar hook: tests must fake mail.
5. Arabic right-to-left checked on every screen.

## Open decisions
- A person with two accounts: merge permissions or pick one.
- How our server acts for the account (short-lived scoped token vs dedicated endpoints): design pending.
- A test FPM Connect reachable from staging (staging cannot reach the owner's other computer).

## Rules
Owner runs every production command. FPM Connect work is done by the `fpm-connect` Claude session (order from the app session, approve in its window). Never send personal data hashed with plain sha256; never put the TWH token or any key in files, notes or chat.
