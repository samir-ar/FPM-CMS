-- RUN ON PRODUCTION before the 4 December 2026 update. READ ONLY: it changes nothing. The owner runs it.
--
-- Why: the update includes the leading-zero sign-in fix (a member id typed with or without a leading 0 is the
-- same member, stored WITHOUT the 0). That is only safe if no council / election / directory list on production
-- stores an id WITH a leading 0: such a row would stop matching the member once he signs in again.
--
-- Wanted result: every line shows 0. (app_users is NOT in this list on purpose: its zero-prefixed ids are what
-- the fix cleans up.) Any line above 0 = stop, send it to Claude before going on.

SELECT 'council_roster_members' AS list_name, COUNT(*) AS ids_starting_with_0 FROM fpm_db.council_roster_members WHERE member_id LIKE '0%'
UNION ALL SELECT 'council_national_poll_permissions', COUNT(*) FROM fpm_db.council_national_poll_permissions WHERE member_id LIKE '0%'
UNION ALL SELECT 'council_national_poll_votes', COUNT(*) FROM fpm_db.council_national_poll_votes WHERE member_id LIKE '0%'
UNION ALL SELECT 'answer_council_national_polls', COUNT(*) FROM fpm_db.answer_council_national_polls WHERE member_id LIKE '0%'
UNION ALL SELECT 'council_poll_vote_resets', COUNT(*) FROM fpm_db.council_poll_vote_resets WHERE member_id LIKE '0%'
UNION ALL SELECT 'council_meeting_attendance', COUNT(*) FROM fpm_db.council_meeting_attendance WHERE member_id LIKE '0%'
UNION ALL SELECT 'council_candidate_pages', COUNT(*) FROM fpm_db.council_candidate_pages WHERE member_id LIKE '0%'
UNION ALL SELECT 'internal_election_permissions', COUNT(*) FROM fpm_db.internal_election_permissions WHERE member_id LIKE '0%'
UNION ALL SELECT 'internal_election_candidates', COUNT(*) FROM fpm_db.internal_election_candidates WHERE member_id LIKE '0%'
UNION ALL SELECT 'internal_election_voter_viewers', COUNT(*) FROM fpm_db.internal_election_voter_viewers WHERE member_id LIKE '0%'
UNION ALL SELECT 'directory_members', COUNT(*) FROM fpm_db.directory_members WHERE member_id LIKE '0%'
UNION ALL SELECT 'talent_submissions', COUNT(*) FROM fpm_db.talent_submissions WHERE member_id LIKE '0%'
UNION ALL SELECT 'login_attempts (information only)', COUNT(*) FROM fpm_db.login_attempts WHERE member_id LIKE '0%';
