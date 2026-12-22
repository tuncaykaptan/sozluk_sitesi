USE sozluk;

CREATE ROLE IF NOT EXISTS 'sozluk_application';
CREATE ROLE IF NOT EXISTS 'sozluk_report_reader';

GRANT SELECT, INSERT, UPDATE, DELETE ON sozluk.* TO 'sozluk_application';
GRANT EXECUTE ON sozluk.* TO 'sozluk_application';

GRANT SELECT ON sozluk.vw_active_concept_catalog TO 'sozluk_report_reader';
GRANT SELECT ON sozluk.vw_concept_topics TO 'sozluk_report_reader';
GRANT SELECT ON sozluk.vw_favorite_concepts TO 'sozluk_report_reader';
GRANT SELECT ON sozluk.vw_quiz_catalog TO 'sozluk_report_reader';
GRANT SELECT ON sozluk.vw_quiz_choices TO 'sozluk_report_reader';
GRANT SELECT ON sozluk.vw_quiz_attempt_history TO 'sozluk_report_reader';
GRANT SELECT ON sozluk.vw_users_masked TO 'sozluk_report_reader';
GRANT SELECT ON sozluk.vw_admin_dashboard_stats TO 'sozluk_report_reader';

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'sozluk_app'@'%';
GRANT 'sozluk_application' TO 'sozluk_app'@'%';
SET DEFAULT ROLE 'sozluk_application' TO 'sozluk_app'@'%';
