USE sozluk;

DROP VIEW IF EXISTS vw_admin_dashboard_stats;
DROP VIEW IF EXISTS vw_users_masked;
DROP VIEW IF EXISTS vw_quiz_attempt_history;
DROP VIEW IF EXISTS vw_quiz_choices;
DROP VIEW IF EXISTS vw_quiz_catalog;
DROP VIEW IF EXISTS vw_favorite_concepts;
DROP VIEW IF EXISTS vw_concept_topics;
DROP VIEW IF EXISTS vw_active_concept_catalog;
DROP PROCEDURE IF EXISTS sp_finalize_quiz_attempt;
DROP PROCEDURE IF EXISTS sp_save_attempt_answer;
DROP PROCEDURE IF EXISTS sp_remove_favorite;
DROP PROCEDURE IF EXISTS sp_add_favorite;
DROP PROCEDURE IF EXISTS sp_auth_user_by_email;
DROP PROCEDURE IF EXISTS sp_register_member;
DROP FUNCTION IF EXISTS fn_quiz_score_percent;
DROP FUNCTION IF EXISTS fn_mask_email;

DELIMITER $$

CREATE FUNCTION fn_mask_email(p_email VARCHAR(254))
RETURNS VARCHAR(254)
DETERMINISTIC
NO SQL
BEGIN
    DECLARE v_at_position INT;

    IF p_email IS NULL OR p_email = '' THEN
        RETURN NULL;
    END IF;

    SET v_at_position = LOCATE('@', p_email);
    IF v_at_position < 2 THEN
        RETURN '***';
    END IF;

    RETURN CONCAT(LEFT(p_email, 1), '***', SUBSTRING(p_email, v_at_position));
END$$

CREATE FUNCTION fn_quiz_score_percent(p_correct INT, p_total INT)
RETURNS DECIMAL(5,2)
DETERMINISTIC
NO SQL
BEGIN
    IF p_total IS NULL OR p_total <= 0 OR p_correct IS NULL OR p_correct < 0 THEN
        RETURN 0.00;
    END IF;

    RETURN ROUND((p_correct / p_total) * 100, 2);
END$$

CREATE PROCEDURE sp_register_member(
    IN p_display_name VARCHAR(100),
    IN p_email VARCHAR(254),
    IN p_password_hash VARCHAR(255)
)
SQL SECURITY DEFINER
BEGIN
    DECLARE v_member_role_id TINYINT UNSIGNED DEFAULT NULL;

    IF p_display_name IS NULL OR CHAR_LENGTH(TRIM(p_display_name)) NOT BETWEEN 2 AND 100
       OR p_email IS NULL OR CHAR_LENGTH(TRIM(p_email)) NOT BETWEEN 3 AND 254
       OR p_password_hash IS NULL OR CHAR_LENGTH(p_password_hash) < 20 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Registration data is invalid';
    END IF;

    SELECT role_id INTO v_member_role_id FROM roles WHERE code = 'member' LIMIT 1;
    IF v_member_role_id IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'The member role is not configured';
    END IF;

    INSERT INTO users (role_id, display_name, email, password_hash, status)
    VALUES (v_member_role_id, TRIM(p_display_name), LOWER(TRIM(p_email)), p_password_hash, 'active');

    SELECT u.user_id, u.display_name, r.code AS role_code
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE u.user_id = LAST_INSERT_ID();
END$$

CREATE PROCEDURE sp_auth_user_by_email(IN p_email VARCHAR(254))
SQL SECURITY DEFINER
BEGIN
    SELECT u.user_id, u.display_name, u.password_hash, u.status, r.code AS role_code
    FROM users u
    JOIN roles r ON r.role_id = u.role_id
    WHERE u.email = (LOWER(TRIM(p_email)) COLLATE utf8mb4_unicode_ci)
    LIMIT 1;
END$$

CREATE PROCEDURE sp_add_favorite(
    IN p_user_id BIGINT UNSIGNED,
    IN p_concept_id BIGINT UNSIGNED
)
BEGIN
    INSERT INTO favorites (user_id, concept_id)
    VALUES (p_user_id, p_concept_id)
    ON DUPLICATE KEY UPDATE created_at = favorites.created_at;
END$$

CREATE PROCEDURE sp_remove_favorite(
    IN p_user_id BIGINT UNSIGNED,
    IN p_concept_id BIGINT UNSIGNED
)
BEGIN
    DELETE FROM favorites
    WHERE user_id = p_user_id AND concept_id = p_concept_id;
END$$

CREATE PROCEDURE sp_save_attempt_answer(
    IN p_attempt_id BIGINT UNSIGNED,
    IN p_user_id BIGINT UNSIGNED,
    IN p_question_id BIGINT UNSIGNED,
    IN p_choice_id BIGINT UNSIGNED
)
BEGIN
    DECLARE v_exists INT DEFAULT 0;
    DECLARE v_quiz_id BIGINT UNSIGNED;
    DECLARE v_is_correct BOOLEAN;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT COUNT(*) INTO v_exists
    FROM quiz_attempts
    WHERE attempt_id = p_attempt_id
      AND user_id = p_user_id
      AND status = 'in_progress';

    IF v_exists = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Attempt is missing, not owned by the user, or already completed';
    END IF;

    SELECT quiz_id INTO v_quiz_id
    FROM quiz_attempts
    WHERE attempt_id = p_attempt_id AND user_id = p_user_id
    FOR UPDATE;

    SELECT COUNT(*) INTO v_exists
    FROM quiz_questions qq
    JOIN question_choices qc ON qc.question_id = qq.question_id
    WHERE qq.quiz_id = v_quiz_id
      AND qq.question_id = p_question_id
      AND qq.is_active = TRUE
      AND qc.choice_id = p_choice_id;

    IF v_exists = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Question or choice does not belong to this active quiz';
    END IF;

    SELECT qc.is_correct INTO v_is_correct
    FROM question_choices qc
    WHERE qc.question_id = p_question_id AND qc.choice_id = p_choice_id;

    INSERT INTO attempt_answers (
        attempt_id, quiz_id, question_id, choice_id, is_correct_snapshot, answered_at
    )
    VALUES (
        p_attempt_id, v_quiz_id, p_question_id, p_choice_id, v_is_correct, CURRENT_TIMESTAMP
    ) AS new_answer
    ON DUPLICATE KEY UPDATE
        choice_id = new_answer.choice_id,
        is_correct_snapshot = new_answer.is_correct_snapshot,
        answered_at = new_answer.answered_at;

    COMMIT;
END$$

CREATE PROCEDURE sp_finalize_quiz_attempt(
    IN p_attempt_id BIGINT UNSIGNED,
    IN p_user_id BIGINT UNSIGNED
)
BEGIN
    DECLARE v_exists INT DEFAULT 0;
    DECLARE v_quiz_id BIGINT UNSIGNED;
    DECLARE v_total INT UNSIGNED DEFAULT 0;
    DECLARE v_correct INT UNSIGNED DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;

    SELECT COUNT(*) INTO v_exists
    FROM quiz_attempts
    WHERE attempt_id = p_attempt_id
      AND user_id = p_user_id
      AND status = 'in_progress';

    IF v_exists = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Attempt is missing, not owned by the user, or already completed';
    END IF;

    SELECT quiz_id INTO v_quiz_id
    FROM quiz_attempts
    WHERE attempt_id = p_attempt_id AND user_id = p_user_id
    FOR UPDATE;

    SELECT COUNT(*) INTO v_total
    FROM quiz_questions
    WHERE quiz_id = v_quiz_id AND is_active = TRUE;

    SELECT COUNT(*) INTO v_correct
    FROM attempt_answers
    WHERE attempt_id = p_attempt_id AND is_correct_snapshot = TRUE;

    UPDATE quiz_attempts
    SET status = 'completed',
        correct_count = v_correct,
        total_count = v_total,
        score_percent = fn_quiz_score_percent(v_correct, v_total),
        completed_at = CURRENT_TIMESTAMP
    WHERE attempt_id = p_attempt_id AND user_id = p_user_id;

    COMMIT;
END$$

DELIMITER ;

CREATE OR REPLACE VIEW vw_active_concept_catalog AS
SELECT c.concept_id, c.slug, c.difficulty, ct.language_id, ct.term, ct.definition, c.updated_at
FROM concepts c
JOIN concept_translations ct ON ct.concept_id = c.concept_id
WHERE c.status = 'published';

CREATE OR REPLACE VIEW vw_concept_topics AS
SELECT c.concept_id, c.slug, t.topic_id, t.slug AS topic_slug,
       tt.language_id, tt.name AS topic_name
FROM concepts c
JOIN concept_topics ctop ON ctop.concept_id = c.concept_id
JOIN topics t ON t.topic_id = ctop.topic_id
JOIN topic_translations tt ON tt.topic_id = t.topic_id
WHERE c.status = 'published' AND t.is_active = TRUE;

CREATE OR REPLACE VIEW vw_favorite_concepts AS
SELECT f.user_id, f.concept_id, c.slug, ct.language_id, ct.term, f.created_at
FROM favorites f
JOIN concepts c ON c.concept_id = f.concept_id
JOIN concept_translations ct ON ct.concept_id = c.concept_id
WHERE c.status = 'published';

CREATE OR REPLACE VIEW vw_quiz_catalog AS
SELECT q.quiz_id, q.slug, q.difficulty, qt.language_id, qt.title, qt.description,
       (SELECT COUNT(*) FROM quiz_questions qq
        WHERE qq.quiz_id = q.quiz_id AND qq.is_active = TRUE) AS question_count
FROM quizzes q
JOIN quiz_translations qt ON qt.quiz_id = q.quiz_id
WHERE q.is_active = TRUE;

CREATE OR REPLACE VIEW vw_quiz_choices AS
SELECT qq.quiz_id, qq.question_id, qtr.language_id, qtr.prompt, qtr.explanation,
       qc.choice_id, qc.position, ch.choice_text
FROM quiz_questions qq
JOIN question_translations qtr ON qtr.question_id = qq.question_id
JOIN question_choices qc ON qc.question_id = qq.question_id
JOIN choice_translations ch
  ON ch.choice_id = qc.choice_id AND ch.language_id = qtr.language_id
WHERE qq.is_active = TRUE;

CREATE OR REPLACE VIEW vw_quiz_attempt_history AS
SELECT qa.attempt_id, qa.user_id, qa.quiz_id, qa.language_id,
       qt.title AS quiz_title, qa.status, qa.correct_count, qa.total_count,
       qa.score_percent, qa.started_at, qa.completed_at
FROM quiz_attempts qa
LEFT JOIN quiz_translations qt
  ON qt.quiz_id = qa.quiz_id AND qt.language_id = qa.language_id;

CREATE OR REPLACE VIEW vw_users_masked AS
SELECT u.user_id, u.display_name, fn_mask_email(u.email) AS masked_email,
       r.code AS role_code, u.status, u.created_at
FROM users u
JOIN roles r ON r.role_id = u.role_id;

CREATE OR REPLACE VIEW vw_admin_dashboard_stats AS
SELECT
    (SELECT COUNT(*) FROM users WHERE status = 'active') AS active_users,
    (SELECT COUNT(*) FROM concepts WHERE status = 'published') AS published_concepts,
    (SELECT COUNT(*) FROM quizzes WHERE is_active = TRUE) AS active_quizzes,
    (SELECT COUNT(*) FROM quiz_attempts WHERE status = 'completed') AS completed_attempts;
