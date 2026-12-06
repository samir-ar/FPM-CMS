# Plan: FPM Connect Referrals and Meeting Minutes inside the mobile app

Written 2026-12-07. NOTHING of the app/CMS part is built yet. The owner decides every step; no app build until he says "build".

## Goal (owner)
Access in the app follows the users created in FPM Connect. Create or disable a user in FPM Connect and the app follows; no second staff list in the app.

## How it works
1. The member signs in to the app as usual (phone + SMS). Our CMS knows the member ID.
2. The CMS asks FPM Connect: "is there an active user whose member ID (users.party_number) is this?"
3. Found, active, exactly one account: the app shows Referrals / Meeting Minutes; what the person can do and see follows the FPM Connect role, permissions and department. No match, disabled (status 0) or more than one account: no access.
4. The app never talks to FPM Connect and never sees its password. The CMS calls FPM Connect server to server with a server key kept in `.env` (key name only here, never the value) and acts for that account.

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
