# FPM Connect: user 35 (member 202400199) lost their department (2026-12-10)

Symptom: in the new app (4.4.30) the owner saw no Referrals/Minutes list after their FPM Connect role was changed to DepartmentAdmin.

## Cause (found with the `fpm-connect` session, read-only, nothing changed)
- FPM Connect users list shows Department "-" and Local Department "-" for user 35 (role DepartmentAdmin, Active).
- A DepartmentAdmin's referrals and minutes are filtered by their department; with a null department nothing matches, so the app lists are empty. The mobile gateway uses the same rules as the web. "My referrals" only shows referrals sent/transferred to the user (separate from this).
- FPM Connect "Update user" form BUG: the Attendee dropdown is built with `whereDoesntHave('user')`, so it hides every attendee that already has an account, including the one linked to the user being edited. The field opens empty and ANY save of that form sends attendee_id = null, which writes attendee_id = null and department_id = null. Any save (even only a password or role change) of an attendee-linked user wipes both. 108 users are attendee-linked on the fpm-connect local copy, so all are exposed.
- The department of a normal DepartmentAdmin comes ONLY from the linked Attendee (UserController@update copies attendee.department_id). The "القضاء" dropdown is for Tawasoul/caza departments; "الهيئة المحلية" sets local_department_id (leave at "مستوى القسم").

## What the owner did / state
- Owner tried to re-pick their own name in the Attendee dropdown: it does NOT appear (still not coming).
- Likely reasons (the dropdown needs all three): attendee active = 1; post name contains منسق / منسقة / مين سر / مينة سر / مين السر / مينة السر / امانة السر / نشاط / نائب الرئيس للشؤون الادارية; no user linked to that attendee.
- WAITING for the owner to run BLOCK 1 on the FPM Connect production DB and paste the result. Then BLOCK 2 (backup + guarded update of user 35 only). Owner runs both; nothing is run by us.
- Until the code fix: do NOT save the Update user form of attendee-linked users (or re-pick their attendee each time).

## BLOCK 1 (read-only, FPM Connect production DB)
```
SELECT 'attendee' AS row_kind, a.id, a.department_id, p.name AS post, a.active, a.party_number,
       (SELECT GROUP_CONCAT(u.id) FROM users u WHERE u.attendee_id = a.id) AS linked_user_ids,
       NULL AS local_department_id, NULL AS roles
FROM attendees a
LEFT JOIN posts p ON p.id = a.post_id
WHERE a.party_number = '202400199' OR a.name LIKE '%رجيلي%'
UNION ALL
SELECT 'user_35', u.id, u.department_id, NULL, u.status, u.party_number, u.attendee_id, u.local_department_id,
       (SELECT GROUP_CONCAT(r.name) FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
         WHERE mr.model_id = u.id AND mr.model_type = 'App\\Models\\User')
FROM users u
WHERE u.id = 35;
```

## BLOCK 2 (only after Block 1; replace <ATTENDEE_ID>)
```
CREATE TABLE users_backup_35_20261210 AS SELECT * FROM users WHERE id = 35;
SELECT id, attendee_id, department_id, local_department_id FROM users_backup_35_20261210;
UPDATE users
SET attendee_id   = <ATTENDEE_ID>,
    department_id = (SELECT department_id FROM attendees WHERE id = <ATTENDEE_ID>),
    updated_at    = UTC_TIMESTAMP()
WHERE id = 35
  AND attendee_id IS NULL
  AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM users WHERE attendee_id = <ATTENDEE_ID>) AS taken);
SELECT id, attendee_id, department_id, local_department_id FROM users WHERE id = 35;
```
Undo: `UPDATE users u JOIN users_backup_35_20261210 b ON b.id = u.id SET u.attendee_id = b.attendee_id, u.department_id = b.department_id WHERE u.id = 35;` (drop the backup table only when the owner is happy).
If Block 1 shows another user linked to the attendee: two accounts for one person; the owner decides which keeps it (the UPDATE refuses while taken). If the attendee is inactive / post no longer matches: use Block 2 (it does not depend on the dropdown) or fix the attendee. If no attendee row: `UPDATE users SET department_id = <DEPT_ID> WHERE id = 35` after a backup.

## After the fix
1. CMS > Administration > FPM Connect Access > Refresh now (the list is also copied at 07:00, 13:00, 19:00).
2. Reopen the app: check All referrals and Minutes.

## Proper code fix (FPM Connect session, WAITING for the owner's OK)
A: keep the user's own attendee in the dropdown when editing (pre-selected). B: server guard in UserController@update: if attendee_id is missing and the user is already linked, keep the existing attendee_id/department_id. Option C (plain Department field) is not needed with A+B. Unlinking would then need an explicit action. Nothing is changed in FPM Connect without the owner's OK.
