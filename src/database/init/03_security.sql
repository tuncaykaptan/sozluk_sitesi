USE sozluk;

-- Recreate project roles so re-running this file removes stale grants too.
DROP ROLE IF EXISTS 'sozluk_application';
DROP ROLE IF EXISTS 'sozluk_report_reader';
CREATE ROLE 'sozluk_application';
CREATE ROLE 'sozluk_report_reader';

-- Public catalog and detail screens read explicit content tables. Account
-- identity data is available only through the masked view; raw users SELECT
-- is intentionally not granted to the application role.
GRANT SELECT ON sozluk.roles TO 'sozluk_application';
-- Member registration is exposed only through a definer procedure; the app
-- may read only IDs and cannot directly insert accounts or change their roles.
GRANT SELECT (user_id), DELETE ON sozluk.users TO 'sozluk_application';
GRANT UPDATE (status) ON sozluk.users TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE ON sozluk.languages TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE ON sozluk.concepts TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.concept_translations TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE ON sozluk.topics TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.topic_translations TO 'sozluk_application';
GRANT SELECT, INSERT, DELETE ON sozluk.concept_topics TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.examples TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.example_translations TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.quizzes TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.quiz_translations TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.quiz_questions TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.question_translations TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.question_choices TO 'sozluk_application';
GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.choice_translations TO 'sozluk_application';
GRANT SELECT (attempt_id), INSERT, DELETE ON sozluk.quiz_attempts TO 'sozluk_application';

-- Read models are explicitly granted; favorite and answer writes go through procedures.
GRANT SELECT ON sozluk.vw_active_concept_catalog TO 'sozluk_application';
GRANT SELECT ON sozluk.vw_concept_topics TO 'sozluk_application';
GRANT SELECT ON sozluk.vw_favorite_concepts TO 'sozluk_application';
GRANT SELECT ON sozluk.vw_quiz_catalog TO 'sozluk_application';
GRANT SELECT ON sozluk.vw_quiz_choices TO 'sozluk_application';
GRANT SELECT ON sozluk.vw_quiz_attempt_history TO 'sozluk_application';
GRANT SELECT ON sozluk.vw_users_masked TO 'sozluk_application';
GRANT SELECT ON sozluk.vw_admin_dashboard_stats TO 'sozluk_application';

GRANT EXECUTE ON PROCEDURE sozluk.sp_add_favorite TO 'sozluk_application';
GRANT EXECUTE ON PROCEDURE sozluk.sp_remove_favorite TO 'sozluk_application';
GRANT EXECUTE ON PROCEDURE sozluk.sp_save_attempt_answer TO 'sozluk_application';
GRANT EXECUTE ON PROCEDURE sozluk.sp_finalize_quiz_attempt TO 'sozluk_application';
GRANT EXECUTE ON PROCEDURE sozluk.sp_register_member TO 'sozluk_application';
GRANT EXECUTE ON PROCEDURE sozluk.sp_auth_user_by_email TO 'sozluk_application';
GRANT EXECUTE ON FUNCTION sozluk.fn_mask_email TO 'sozluk_application';
GRANT EXECUTE ON FUNCTION sozluk.fn_quiz_score_percent TO 'sozluk_application';

GRANT SELECT ON sozluk.vw_users_masked TO 'sozluk_report_reader';
GRANT SELECT ON sozluk.vw_admin_dashboard_stats TO 'sozluk_report_reader';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'sozluk_app'@'%';
GRANT 'sozluk_application' TO 'sozluk_app'@'%';
SET DEFAULT ROLE 'sozluk_application' TO 'sozluk_app'@'%';
