-- RUN ON PRODUCTION 1 December 2026 with the 3 pm checklist. Read only. The owner runs it.

-- 1) Member 100100235 (had signed in as 0100100235): must show number 100100235, WITHOUT the leading 0.
--    If it still starts with 0, the member signs out and signs in again typing 100100235.
SELECT member_id, app_build, updated_at FROM fpm_db.app_users
WHERE deleted_at IS NULL AND TRIM(LEADING '0' FROM member_id) = '100100235';

-- 2) Every voter who shows as not logged in, with the reason. Best result: no rows.
--    "NUMBER WRITTEN DIFFERENTLY" = cannot vote or be scanned: sign out, sign in without the leading 0.
--    "ACCOUNT NOT ACTIVE" / "NO ACCOUNT" = ask the member to open the app and sign in.
SELECT p.member_id AS council_number, f.UserFullName AS name,
       u.member_id AS number_in_app, u.app_build,
       (SELECT MAX(l.activity_date) FROM fpm_db.user_activity_logs l WHERE l.app_user_id = u.id) AS last_active,
       CASE WHEN u.id IS NULL THEN 'NO ACCOUNT'
            WHEN u.member_id <> p.member_id THEN 'NUMBER WRITTEN DIFFERENTLY'
            ELSE 'ACCOUNT NOT ACTIVE' END AS reason
FROM fpm_db.council_national_poll_permissions p
LEFT JOIN fpm_db.fpm_users f ON f.MemberId = p.member_id
LEFT JOIN fpm_db.app_users u ON u.deleted_at IS NULL AND CAST(u.member_id AS UNSIGNED) = CAST(p.member_id AS UNSIGNED)
WHERE p.poll_id = 2
  AND NOT EXISTS (SELECT 1 FROM fpm_db.app_users x JOIN fpm_db.user_activity_logs y ON y.app_user_id = x.id
                  WHERE x.deleted_at IS NULL AND x.member_id = p.member_id)
ORDER BY reason, name;
