-- RUN ON PRODUCTION BEFORE THE NATIONAL COUNCIL SESSION STARTS (1 December 2026). Read only. The owner runs it.
-- Saved 2026-11-29 exactly as the owner pasted it. Every row should say OK, except:
--   poll title      CHECK is fine: the owner keeps "National Council Dec 1,2026"
--   question text   CHECK is fine: the owner keeps "انتخابات المجلس السياسي 2026"
--   poll shown on results   0 is fine before voting ends (tick "Display" when the results are to be shown)
--   candidates with a text  12 until the files of Walid el Ashkar and Ramzi Dassoum are added (then 14)
-- "poll published" is 0 only until voting is opened. Votes and attendance must be 0 BEFORE the session starts only:
-- never delete anything once the session is running.
-- Added 30/11: "can vote ticks" must be 0 before attendance opens (each member marked present gets ticked).

SELECT item, found, expected, IF(found = expected, 'OK', 'CHECK') AS result FROM (
 SELECT 1 n, 'votes' item, CONVERT((SELECT COUNT(*) FROM fpm_db.council_national_poll_votes WHERE poll_id = 2) USING utf8mb4) found, CONVERT('0' USING utf8mb4) expected
 UNION ALL SELECT 2, 'attendance (all meetings)', CONVERT((SELECT COUNT(*) FROM fpm_db.council_meeting_attendance) USING utf8mb4), '0'
 UNION ALL SELECT 3, 'voters', CONVERT((SELECT COUNT(DISTINCT member_id) FROM fpm_db.council_national_poll_permissions WHERE poll_id = 2) USING utf8mb4), '105'
 UNION ALL SELECT 4, 'voter rows', CONVERT((SELECT COUNT(*) FROM fpm_db.council_national_poll_permissions WHERE poll_id = 2) USING utf8mb4), '105'
 UNION ALL SELECT 5, 'voters weight', CONVERT((SELECT SUM(vote_weight) FROM fpm_db.council_national_poll_permissions WHERE poll_id = 2) USING utf8mb4), '755'
 UNION ALL SELECT 6, 'roster members', CONVERT((SELECT COUNT(*) FROM fpm_db.council_roster_members WHERE is_active = 1) USING utf8mb4), '105'
 UNION ALL SELECT 7, 'roster weight', CONVERT((SELECT SUM(weight) FROM fpm_db.council_roster_members WHERE is_active = 1) USING utf8mb4), '755'
 UNION ALL SELECT 8, 'roster vs voters differences', CONVERT((SELECT COUNT(*) FROM fpm_db.council_roster_members r LEFT JOIN fpm_db.council_national_poll_permissions p ON p.poll_id = 2 AND p.member_id = r.member_id WHERE r.is_active = 1 AND (p.id IS NULL OR p.vote_weight <> r.weight)) USING utf8mb4), '0'
 UNION ALL SELECT 9, 'meeting: members / weight / half+1', CONVERT((SELECT CONCAT(member_count, ' / ', total_weight, ' / ', quorum_majority) FROM fpm_db.council_meetings WHERE id = 1) USING utf8mb4), '105 / 755 / 378'
 UNION ALL SELECT 10, 'meeting open', CONVERT((SELECT is_active FROM fpm_db.council_meetings WHERE id = 1) USING utf8mb4), '1'
 UNION ALL SELECT 11, 'other open meetings', CONVERT((SELECT COUNT(*) FROM fpm_db.council_meetings WHERE id <> 1 AND is_active = 1) USING utf8mb4), '0'
 UNION ALL SELECT 12, 'poll published', CONVERT((SELECT is_published FROM fpm_db.council_national_polls WHERE id = 2) USING utf8mb4), '0'
 UNION ALL SELECT 13, 'poll winners', CONVERT((SELECT IFNULL(winners, 'empty') FROM fpm_db.council_national_polls WHERE id = 2) USING utf8mb4), '6'
 UNION ALL SELECT 14, 'poll shown on results', CONVERT((SELECT show_in_results FROM fpm_db.council_national_polls WHERE id = 2) USING utf8mb4), '1'
 UNION ALL SELECT 15, 'poll closes at', CONVERT((SELECT IFNULL(closes_at, 'empty') FROM fpm_db.council_national_polls WHERE id = 2) USING utf8mb4), '2026-12-01 22:30:00'
 UNION ALL SELECT 16, 'poll linked to meeting', CONVERT((SELECT IFNULL(meeting_id, 'empty') FROM fpm_db.council_national_polls WHERE id = 2) USING utf8mb4), '1'
 UNION ALL SELECT 17, 'poll title', CONVERT((SELECT title FROM fpm_db.council_national_polls WHERE id = 2) USING utf8mb4), 'المجلس السياسي 2026'
 UNION ALL SELECT 18, 'question text', CONVERT((SELECT GROUP_CONCAT(IF(JSON_VALID(question), JSON_UNQUOTE(JSON_EXTRACT(question, '$.ar')), question)) FROM fpm_db.council_national_poll_questions WHERE poll_id = 2) USING utf8mb4), 'المجلس السياسي'
 UNION ALL SELECT 19, 'candidates', CONVERT((SELECT COUNT(*) FROM fpm_db.answer_council_national_polls a JOIN fpm_db.council_national_poll_questions q ON q.id = a.question_id WHERE q.poll_id = 2) USING utf8mb4), '14'
 UNION ALL SELECT 20, 'candidates with a text', CONVERT((SELECT COUNT(*) FROM fpm_db.council_candidate_pages WHERE poll_id = 2 AND content IS NOT NULL AND content <> '') USING utf8mb4), '14'
 UNION ALL SELECT 21, 'other polls published or shown', CONVERT((SELECT COUNT(*) FROM fpm_db.council_national_polls WHERE id <> 2 AND deleted_at IS NULL AND (is_published = 1 OR show_in_results = 1)) USING utf8mb4), '0'
 UNION ALL SELECT 22, 'can vote ticks', CONVERT((SELECT COUNT(*) FROM fpm_db.council_roster_members WHERE can_vote = 1) USING utf8mb4), '0'
) t ORDER BY n;
