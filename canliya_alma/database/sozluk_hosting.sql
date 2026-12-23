-- Yazilim Sozlugu hosting DB setup; import into a newly created empty database.
-- Uses PHP 8.1+ and MySQL 8.0.19+; privilege/role grants are intentionally omitted for shared hosting.
CREATE TABLE roles (
    role_id TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(32) NOT NULL,
    display_name VARCHAR(80) NOT NULL,
    PRIMARY KEY (role_id),
    CONSTRAINT uq_roles_code UNIQUE (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE users (
    user_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    role_id TINYINT UNSIGNED NOT NULL,
    display_name VARCHAR(100) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT uq_users_email UNIQUE (email),
    CONSTRAINT chk_users_status CHECK (status IN ('active', 'disabled')),
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles (role_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    KEY idx_users_role_status (role_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE languages (
    language_id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(16) NOT NULL,
    native_name VARCHAR(80) NOT NULL,
    is_enabled BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (language_id),
    CONSTRAINT uq_languages_code UNIQUE (code),
    CONSTRAINT chk_languages_enabled CHECK (is_enabled IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE concepts (
    concept_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(180) NOT NULL,
    difficulty TINYINT UNSIGNED NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'draft',
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (concept_id),
    CONSTRAINT uq_concepts_slug UNIQUE (slug),
    CONSTRAINT chk_concepts_difficulty CHECK (difficulty BETWEEN 1 AND 3),
    CONSTRAINT chk_concepts_status CHECK (status IN ('draft', 'published', 'archived')),
    CONSTRAINT fk_concepts_creator FOREIGN KEY (created_by) REFERENCES users (user_id)
        ON UPDATE RESTRICT ON DELETE SET NULL,
    KEY idx_concepts_status_difficulty (status, difficulty, concept_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE concept_translations (
    concept_id BIGINT UNSIGNED NOT NULL,
    language_id SMALLINT UNSIGNED NOT NULL,
    term VARCHAR(180) NOT NULL,
    definition TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (concept_id, language_id),
    CONSTRAINT fk_concept_translations_concept FOREIGN KEY (concept_id) REFERENCES concepts (concept_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_concept_translations_language FOREIGN KEY (language_id) REFERENCES languages (language_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    KEY idx_concept_translations_language_term (language_id, term),
    FULLTEXT KEY ft_concept_translations_term_definition (term, definition)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE topics (
    topic_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(120) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (topic_id),
    CONSTRAINT uq_topics_slug UNIQUE (slug),
    CONSTRAINT chk_topics_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE topic_translations (
    topic_id BIGINT UNSIGNED NOT NULL,
    language_id SMALLINT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(500) NULL,
    PRIMARY KEY (topic_id, language_id),
    CONSTRAINT fk_topic_translations_topic FOREIGN KEY (topic_id) REFERENCES topics (topic_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_topic_translations_language FOREIGN KEY (language_id) REFERENCES languages (language_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    KEY idx_topic_translations_language_name (language_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE concept_topics (
    concept_id BIGINT UNSIGNED NOT NULL,
    topic_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (concept_id, topic_id),
    CONSTRAINT fk_concept_topics_concept FOREIGN KEY (concept_id) REFERENCES concepts (concept_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_concept_topics_topic FOREIGN KEY (topic_id) REFERENCES topics (topic_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    KEY idx_concept_topics_topic_concept (topic_id, concept_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE examples (
    example_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    concept_id BIGINT UNSIGNED NOT NULL,
    display_order SMALLINT UNSIGNED NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (example_id),
    CONSTRAINT uq_examples_concept_order UNIQUE (concept_id, display_order),
    CONSTRAINT chk_examples_positive_order CHECK (display_order > 0),
    CONSTRAINT chk_examples_active CHECK (is_active IN (0, 1)),
    CONSTRAINT fk_examples_concept FOREIGN KEY (concept_id) REFERENCES concepts (concept_id)
        ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE example_translations (
    example_id BIGINT UNSIGNED NOT NULL,
    language_id SMALLINT UNSIGNED NOT NULL,
    example_text TEXT NOT NULL,
    usage_note VARCHAR(500) NULL,
    PRIMARY KEY (example_id, language_id),
    CONSTRAINT fk_example_translations_example FOREIGN KEY (example_id) REFERENCES examples (example_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_example_translations_language FOREIGN KEY (language_id) REFERENCES languages (language_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quizzes (
    quiz_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug VARCHAR(180) NOT NULL,
    difficulty TINYINT UNSIGNED NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT FALSE,
    created_by BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (quiz_id),
    CONSTRAINT uq_quizzes_slug UNIQUE (slug),
    CONSTRAINT chk_quizzes_difficulty CHECK (difficulty BETWEEN 1 AND 3),
    CONSTRAINT chk_quizzes_active CHECK (is_active IN (0, 1)),
    CONSTRAINT fk_quizzes_creator FOREIGN KEY (created_by) REFERENCES users (user_id)
        ON UPDATE RESTRICT ON DELETE SET NULL,
    KEY idx_quizzes_active_difficulty (is_active, difficulty, quiz_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_translations (
    quiz_id BIGINT UNSIGNED NOT NULL,
    language_id SMALLINT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    PRIMARY KEY (quiz_id, language_id),
    CONSTRAINT fk_quiz_translations_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes (quiz_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_quiz_translations_language FOREIGN KEY (language_id) REFERENCES languages (language_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_questions (
    question_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    quiz_id BIGINT UNSIGNED NOT NULL,
    concept_id BIGINT UNSIGNED NOT NULL,
    position SMALLINT UNSIGNED NOT NULL,
    points TINYINT UNSIGNED NOT NULL DEFAULT 1,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (question_id),
    CONSTRAINT uq_quiz_questions_position UNIQUE (quiz_id, position),
    CONSTRAINT uq_quiz_questions_quiz_id UNIQUE (quiz_id, question_id),
    CONSTRAINT chk_quiz_questions_positive_position CHECK (position > 0),
    CONSTRAINT chk_quiz_questions_points CHECK (points BETWEEN 1 AND 10),
    CONSTRAINT chk_quiz_questions_active CHECK (is_active IN (0, 1)),
    CONSTRAINT fk_quiz_questions_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes (quiz_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_quiz_questions_concept FOREIGN KEY (concept_id) REFERENCES concepts (concept_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE question_translations (
    question_id BIGINT UNSIGNED NOT NULL,
    language_id SMALLINT UNSIGNED NOT NULL,
    prompt TEXT NOT NULL,
    explanation TEXT NULL,
    PRIMARY KEY (question_id, language_id),
    CONSTRAINT fk_question_translations_question FOREIGN KEY (question_id) REFERENCES quiz_questions (question_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_question_translations_language FOREIGN KEY (language_id) REFERENCES languages (language_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE question_choices (
    choice_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    question_id BIGINT UNSIGNED NOT NULL,
    position TINYINT UNSIGNED NOT NULL,
    is_correct BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (choice_id),
    CONSTRAINT uq_question_choices_position UNIQUE (question_id, position),
    CONSTRAINT uq_question_choices_question_choice UNIQUE (question_id, choice_id),
    CONSTRAINT chk_question_choices_positive_position CHECK (position > 0),
    CONSTRAINT chk_question_choices_correct CHECK (is_correct IN (0, 1)),
    CONSTRAINT fk_question_choices_question FOREIGN KEY (question_id) REFERENCES quiz_questions (question_id)
        ON UPDATE RESTRICT ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE choice_translations (
    choice_id BIGINT UNSIGNED NOT NULL,
    language_id SMALLINT UNSIGNED NOT NULL,
    choice_text VARCHAR(500) NOT NULL,
    PRIMARY KEY (choice_id, language_id),
    CONSTRAINT fk_choice_translations_choice FOREIGN KEY (choice_id) REFERENCES question_choices (choice_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_choice_translations_language FOREIGN KEY (language_id) REFERENCES languages (language_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE favorites (
    user_id BIGINT UNSIGNED NOT NULL,
    concept_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, concept_id),
    CONSTRAINT fk_favorites_user FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_favorites_concept FOREIGN KEY (concept_id) REFERENCES concepts (concept_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    KEY idx_favorites_user_created (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE quiz_attempts (
    attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    quiz_id BIGINT UNSIGNED NOT NULL,
    language_id SMALLINT UNSIGNED NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'in_progress',
    correct_count SMALLINT UNSIGNED NULL,
    total_count SMALLINT UNSIGNED NULL,
    score_percent DECIMAL(5,2) NULL,
    started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    PRIMARY KEY (attempt_id),
    CONSTRAINT uq_quiz_attempt_id_quiz UNIQUE (attempt_id, quiz_id),
    CONSTRAINT chk_quiz_attempt_status CHECK (status IN ('in_progress', 'completed')),
    CONSTRAINT chk_quiz_attempt_counts CHECK (
        (correct_count IS NULL AND total_count IS NULL) OR
        (correct_count IS NOT NULL AND total_count IS NOT NULL AND correct_count <= total_count)
    ),
    CONSTRAINT chk_quiz_attempt_score CHECK (score_percent IS NULL OR score_percent BETWEEN 0 AND 100),
    CONSTRAINT chk_quiz_attempt_completion CHECK (
        (status = 'in_progress' AND completed_at IS NULL) OR
        (status = 'completed' AND completed_at IS NOT NULL)
    ),
    CONSTRAINT fk_quiz_attempts_user FOREIGN KEY (user_id) REFERENCES users (user_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_quiz_attempts_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes (quiz_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_quiz_attempts_language FOREIGN KEY (language_id) REFERENCES languages (language_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    KEY idx_quiz_attempts_user_completed (user_id, completed_at),
    KEY idx_quiz_attempts_quiz_status (quiz_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE attempt_answers (
    attempt_id BIGINT UNSIGNED NOT NULL,
    quiz_id BIGINT UNSIGNED NOT NULL,
    question_id BIGINT UNSIGNED NOT NULL,
    choice_id BIGINT UNSIGNED NOT NULL,
    is_correct_snapshot BOOLEAN NOT NULL,
    answered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (attempt_id, question_id),
    CONSTRAINT chk_attempt_answers_correct CHECK (is_correct_snapshot IN (0, 1)),
    CONSTRAINT fk_attempt_answers_attempt_quiz FOREIGN KEY (attempt_id, quiz_id)
        REFERENCES quiz_attempts (attempt_id, quiz_id)
        ON UPDATE RESTRICT ON DELETE CASCADE,
    CONSTRAINT fk_attempt_answers_quiz_question FOREIGN KEY (quiz_id, question_id)
        REFERENCES quiz_questions (quiz_id, question_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    CONSTRAINT fk_attempt_answers_question_choice FOREIGN KEY (question_id, choice_id)
        REFERENCES question_choices (question_id, choice_id)
        ON UPDATE RESTRICT ON DELETE RESTRICT,
    KEY idx_attempt_answers_question_choice (question_id, choice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
SET NAMES utf8mb4;

INSERT IGNORE INTO roles (code, display_name) VALUES
    ('member', 'Üye'),
    ('admin', 'Yönetici');

INSERT IGNORE INTO languages (code, native_name, is_enabled) VALUES
    ('tr', 'Türkçe', TRUE),
    ('en', 'English', TRUE);

INSERT IGNORE INTO topics (slug, is_active) VALUES
    ('software-fundamentals', TRUE);

INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Yazılım Temelleri', 'Yazılım geliştirmede temel kavramlar.'
FROM topics t
JOIN languages l ON l.code = 'tr'
WHERE t.slug = 'software-fundamentals';

INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Software Fundamentals', 'Foundational concepts used in software development.'
FROM topics t
JOIN languages l ON l.code = 'en'
WHERE t.slug = 'software-fundamentals';

INSERT IGNORE INTO concepts (slug, difficulty, status)
VALUES ('abstraction', 2, 'published');

INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'soyutlama',
       'Gereksiz ayrıntıları gizleyip önemli özellikleri öne çıkararak karmaşıklığı yönetme yaklaşımı.'
FROM concepts c
JOIN languages l ON l.code = 'tr'
WHERE c.slug = 'abstraction';

INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'abstraction',
       'A way to manage complexity by hiding unnecessary details and exposing the essential characteristics.'
FROM concepts c
JOIN languages l ON l.code = 'en'
WHERE c.slug = 'abstraction';

INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id
FROM concepts c
JOIN topics t ON t.slug = 'software-fundamentals'
WHERE c.slug = 'abstraction';

INSERT IGNORE INTO examples (concept_id, display_order)
SELECT c.concept_id, 1
FROM concepts c
WHERE c.slug = 'abstraction';

INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id,
       'A database interface provides abstraction over the underlying storage details.',
       'The interface lets callers use the database without managing file operations directly.'
FROM examples e
JOIN concepts c ON c.concept_id = e.concept_id
JOIN languages l ON l.code = 'en'
WHERE c.slug = 'abstraction' AND e.display_order = 1;

INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id,
       'Bir veritabanı arayüzü, temel depolama ayrıntılarını soyutlar.',
       'Arayüz, çağıran kodun dosya işlemlerini doğrudan yönetmeden veritabanını kullanmasını sağlar.'
FROM examples e
JOIN concepts c ON c.concept_id = e.concept_id
JOIN languages l ON l.code = 'tr'
WHERE c.slug = 'abstraction' AND e.display_order = 1;
SET NAMES utf8mb4;

UPDATE roles
SET display_name = 'Üye'
WHERE code = 'member';

UPDATE roles
SET display_name = 'Yönetici'
WHERE code = 'admin';

UPDATE languages
SET native_name = 'Türkçe'
WHERE code = 'tr';

UPDATE topic_translations topic_translation
JOIN topics topic ON topic.topic_id = topic_translation.topic_id
JOIN languages language ON language.language_id = topic_translation.language_id
SET topic_translation.name = 'Yazılım Temelleri',
    topic_translation.description = 'Yazılım geliştirmede temel kavramlar.'
WHERE topic.slug = 'software-fundamentals'
  AND language.code = 'tr';

UPDATE concept_translations concept_translation
JOIN concepts concept ON concept.concept_id = concept_translation.concept_id
JOIN languages language ON language.language_id = concept_translation.language_id
SET concept_translation.definition = 'Gereksiz ayrıntıları gizleyip önemli özellikleri öne çıkararak karmaşıklığı yönetme yaklaşımı.'
WHERE concept.slug = 'abstraction'
  AND language.code = 'tr';

UPDATE example_translations example_translation
JOIN examples example ON example.example_id = example_translation.example_id
JOIN concepts concept ON concept.concept_id = example.concept_id
JOIN languages language ON language.language_id = example_translation.language_id
SET example_translation.example_text = 'Bir veritabanı arayüzü, temel depolama ayrıntılarını soyutlar.',
    example_translation.usage_note = 'Arayüz, çağıran kodun dosya işlemlerini doğrudan yönetmeden veritabanını kullanmasını sağlar.'
WHERE concept.slug = 'abstraction'
  AND example.display_order = 1
  AND language.code = 'tr';

-- MVP content from src/database/seeds/mvp_content.json.
SET NAMES utf8mb4;
START TRANSACTION;
INSERT IGNORE INTO topics (slug, is_active) VALUES ('programming-basics', TRUE);
INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Programlamanın Temelleri', 'Programlama dillerinin temel yapılarını, değişkenleri, fonksiyonları ve algoritmik düşünmeyi kapsar.' FROM topics t JOIN languages l ON l.code = 'tr' WHERE t.slug = 'programming-basics';
INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Programming Basics', 'Covers fundamental programming structures, variables, functions, and algorithmic thinking.' FROM topics t JOIN languages l ON l.code = 'en' WHERE t.slug = 'programming-basics';
INSERT IGNORE INTO topics (slug, is_active) VALUES ('software-development-process', TRUE);
INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Yazılım Geliştirme Süreci', 'Yazılım geliştirme sırasında kullanılan hata ayıklama, test etme ve iyileştirme yöntemlerini ele alır.' FROM topics t JOIN languages l ON l.code = 'tr' WHERE t.slug = 'software-development-process';
INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Software Development Process', 'Explores debugging, testing, and improvement techniques used during software development.' FROM topics t JOIN languages l ON l.code = 'en' WHERE t.slug = 'software-development-process';
INSERT IGNORE INTO topics (slug, is_active) VALUES ('software-architecture', TRUE);
INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Yazılım Mimarisi', 'Yazılım bileşenlerinin nasıl düzenlendiğini, iletişim kurduğunu ve birlikte çalıştığını inceler.' FROM topics t JOIN languages l ON l.code = 'tr' WHERE t.slug = 'software-architecture';
INSERT IGNORE INTO topic_translations (topic_id, language_id, name, description)
SELECT t.topic_id, l.language_id, 'Software Architecture', 'Examines how software components are organized, communicate, and work together.' FROM topics t JOIN languages l ON l.code = 'en' WHERE t.slug = 'software-architecture';
INSERT IGNORE INTO concepts (slug, difficulty, status) VALUES ('algorithm', 1, 'published');
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Algoritma', 'Bir problemi çözmek veya belirli bir görevi gerçekleştirmek için izlenen sonlu ve sıralı adımlar bütünüdür.' FROM concepts c JOIN languages l ON l.code = 'tr' WHERE c.slug = 'algorithm';
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Algorithm', 'A finite and ordered sequence of steps used to solve a problem or perform a specific task.' FROM concepts c JOIN languages l ON l.code = 'en' WHERE c.slug = 'algorithm';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-fundamentals' WHERE c.slug = 'algorithm';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'programming-basics' WHERE c.slug = 'algorithm';
INSERT IGNORE INTO examples (concept_id, display_order, is_active)
SELECT concept_id, 1, TRUE FROM concepts WHERE slug = 'algorithm';
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'Bir sayının çift olup olmadığını belirlemek için önce sayıyı ikiye böler, ardından kalanın sıfır olup olmadığını kontrol ederiz.', 'Belirli bir problemi çözmek için sıralı adımlar kullanılır.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'tr' WHERE c.slug = 'algorithm' AND e.display_order = 1;
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'To determine whether a number is even, we divide it by two and then check whether the remainder is zero.', 'Ordered steps are used to solve a specific problem.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'en' WHERE c.slug = 'algorithm' AND e.display_order = 1;
INSERT IGNORE INTO concepts (slug, difficulty, status) VALUES ('variable', 1, 'published');
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Değişken', 'Program çalışırken değer saklamak ve bu değere bir isim üzerinden erişmek için kullanılan yapıdır.' FROM concepts c JOIN languages l ON l.code = 'tr' WHERE c.slug = 'variable';
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Variable', 'A named storage location used to hold and access a value while a program runs.' FROM concepts c JOIN languages l ON l.code = 'en' WHERE c.slug = 'variable';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-fundamentals' WHERE c.slug = 'variable';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'programming-basics' WHERE c.slug = 'variable';
INSERT IGNORE INTO examples (concept_id, display_order, is_active)
SELECT concept_id, 1, TRUE FROM concepts WHERE slug = 'variable';
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'Kullanıcının yaşını saklamak için Python''da yas = 20 şeklinde bir değişken tanımlayabiliriz.', 'Değişken, saklanan değere isim üzerinden erişmemizi sağlar.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'tr' WHERE c.slug = 'variable' AND e.display_order = 1;
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'We can define a variable as age = 20 in Python to store the user''s age.', 'A variable allows us to access a stored value by its name.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'en' WHERE c.slug = 'variable' AND e.display_order = 1;
INSERT IGNORE INTO concepts (slug, difficulty, status) VALUES ('function', 2, 'published');
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Fonksiyon', 'Belirli bir görevi gerçekleştiren ve gerektiğinde parametre alıp sonuç döndürebilen, yeniden kullanılabilir kod bloğudur.' FROM concepts c JOIN languages l ON l.code = 'tr' WHERE c.slug = 'function';
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Function', 'A reusable block of code that performs a specific task and can accept parameters and return a result.' FROM concepts c JOIN languages l ON l.code = 'en' WHERE c.slug = 'function';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-fundamentals' WHERE c.slug = 'function';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'programming-basics' WHERE c.slug = 'function';
INSERT IGNORE INTO examples (concept_id, display_order, is_active)
SELECT concept_id, 1, TRUE FROM concepts WHERE slug = 'function';
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'Bir e-ticaret uygulamasında calculateTotal() fonksiyonu, sepetteki ürünlerin toplam fiyatını hesaplamak için kullanılabilir.', 'Aynı işlem farklı yerlerde tekrar kullanılabilir.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'tr' WHERE c.slug = 'function' AND e.display_order = 1;
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'In an e-commerce application, the calculateTotal() function can calculate the total price of the products in a shopping cart.', 'The same operation can be reused in different parts of the application.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'en' WHERE c.slug = 'function' AND e.display_order = 1;
INSERT IGNORE INTO concepts (slug, difficulty, status) VALUES ('debugging', 2, 'published');
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Hata Ayıklama', 'Bir yazılımdaki hataların nedenlerini bulmak, incelemek ve düzeltmek için gerçekleştirilen süreçtir.' FROM concepts c JOIN languages l ON l.code = 'tr' WHERE c.slug = 'debugging';
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Debugging', 'The process of identifying, investigating, and fixing errors in software.' FROM concepts c JOIN languages l ON l.code = 'en' WHERE c.slug = 'debugging';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-fundamentals' WHERE c.slug = 'debugging';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-development-process' WHERE c.slug = 'debugging';
INSERT IGNORE INTO examples (concept_id, display_order, is_active)
SELECT concept_id, 1, TRUE FROM concepts WHERE slug = 'debugging';
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'Bir uygulama beklenmeyen bir sonuç ürettiğinde geliştirici, hata ayıklama araçlarıyla kodun hangi bölümünde sorun oluştuğunu araştırır.', 'Hata ayıklama, hatanın kaynağını belirlemeye yardımcı olur.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'tr' WHERE c.slug = 'debugging' AND e.display_order = 1;
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'When an application produces an unexpected result, a developer uses debugging tools to investigate which part of the code is causing the problem.', 'Debugging helps identify the source of an error.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'en' WHERE c.slug = 'debugging' AND e.display_order = 1;
INSERT IGNORE INTO concepts (slug, difficulty, status) VALUES ('api', 3, 'published');
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Uygulama Programlama Arayüzü', 'Farklı yazılım bileşenlerinin belirli kurallar ve tanımlı işlemler üzerinden birbirleriyle iletişim kurmasını sağlayan arayüzdür.' FROM concepts c JOIN languages l ON l.code = 'tr' WHERE c.slug = 'api';
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Application Programming Interface', 'An interface that allows different software components to communicate through defined rules and operations.' FROM concepts c JOIN languages l ON l.code = 'en' WHERE c.slug = 'api';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-fundamentals' WHERE c.slug = 'api';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-architecture' WHERE c.slug = 'api';
INSERT IGNORE INTO examples (concept_id, display_order, is_active)
SELECT concept_id, 1, TRUE FROM concepts WHERE slug = 'api';
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'Bir hava durumu uygulaması, güncel sıcaklık bilgilerini almak için bir hava durumu servisinin API''sine HTTP isteği gönderebilir.', 'API, farklı yazılım sistemlerinin veri alışverişi yapmasını sağlar.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'tr' WHERE c.slug = 'api' AND e.display_order = 1;
INSERT IGNORE INTO example_translations (example_id, language_id, example_text, usage_note)
SELECT e.example_id, l.language_id, 'A weather application can send an HTTP request to a weather service''s API to retrieve current temperature data.', 'An API enables different software systems to exchange data.' FROM examples e JOIN concepts c ON c.concept_id = e.concept_id JOIN languages l ON l.code = 'en' WHERE c.slug = 'api' AND e.display_order = 1;
INSERT IGNORE INTO concepts (slug, difficulty, status) VALUES ('recursion', 3, 'draft');
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Özyineleme', 'Bir fonksiyonun bir problemi çözmek için doğrudan veya dolaylı olarak kendisini çağırmasıdır.' FROM concepts c JOIN languages l ON l.code = 'tr' WHERE c.slug = 'recursion';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-fundamentals' WHERE c.slug = 'recursion';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'programming-basics' WHERE c.slug = 'recursion';
INSERT IGNORE INTO concepts (slug, difficulty, status) VALUES ('dependency-injection', 3, 'draft');
INSERT IGNORE INTO concept_translations (concept_id, language_id, term, definition)
SELECT c.concept_id, l.language_id, 'Dependency Injection', 'A design technique in which an object receives the dependencies it needs from an external source instead of creating them itself.' FROM concepts c JOIN languages l ON l.code = 'en' WHERE c.slug = 'dependency-injection';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-fundamentals' WHERE c.slug = 'dependency-injection';
INSERT IGNORE INTO concept_topics (concept_id, topic_id)
SELECT c.concept_id, t.topic_id FROM concepts c JOIN topics t ON t.slug = 'software-architecture' WHERE c.slug = 'dependency-injection';
INSERT IGNORE INTO quizzes (slug, difficulty, is_active) VALUES ('programming-fundamentals-quiz', 1, TRUE);
INSERT IGNORE INTO quiz_translations (quiz_id, language_id, title, description)
SELECT q.quiz_id, l.language_id, 'Programlama Temelleri Testi', 'Algoritma, değişken ve fonksiyon kavramlarına ilişkin temel bilgilerinizi ölçün.' FROM quizzes q JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz';
INSERT IGNORE INTO quiz_translations (quiz_id, language_id, title, description)
SELECT q.quiz_id, l.language_id, 'Programming Fundamentals Quiz', 'Test your basic knowledge of algorithms, variables, and functions.' FROM quizzes q JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz';
INSERT IGNORE INTO quiz_questions (quiz_id, concept_id, position, points, is_active)
SELECT q.quiz_id, c.concept_id, 1, 1, TRUE FROM quizzes q JOIN concepts c ON c.slug = 'algorithm' WHERE q.slug = 'programming-fundamentals-quiz';
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Bir algoritmanın temel amacı nedir?', 'Algoritma, bir problemi çözmek veya görevi gerçekleştirmek için izlenecek sıralı adımları tanımlar.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1;
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'What is the primary purpose of an algorithm?', 'An algorithm defines the ordered steps needed to solve a problem or perform a task.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 1, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Programın görsel tasarımını oluşturmak' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1 AND qc.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'To create the visual design of a program' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1 AND qc.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 2, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Bilgisayarın donanımını yönetmek' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1 AND qc.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'To manage computer hardware' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1 AND qc.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 3, TRUE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Bir problemi çözmek için sıralı adımlar belirlemek' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1 AND qc.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'To define ordered steps for solving a problem' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1 AND qc.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 4, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Programın kaynak kodunu otomatik olarak şifrelemek' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1 AND qc.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'To automatically encrypt a program''s source code' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 1 AND qc.position = 4;
INSERT IGNORE INTO quiz_questions (quiz_id, concept_id, position, points, is_active)
SELECT q.quiz_id, c.concept_id, 2, 1, TRUE FROM quizzes q JOIN concepts c ON c.slug = 'variable' WHERE q.slug = 'programming-fundamentals-quiz';
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Bir programda kullanıcının yaşını saklamak için hangi yapı kullanılır?', 'Değişkenler, program içerisinde değerlere isim vererek saklanmasını ve kullanılmasını sağlar.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2;
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Which programming structure is used to store a user''s age?', 'Variables allow values to be stored and accessed by name within a program.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 1, TRUE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Değişken' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2 AND qc.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Variable' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2 AND qc.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 2, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Algoritma' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2 AND qc.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Algorithm' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2 AND qc.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 3, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Döngü' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2 AND qc.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Loop' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2 AND qc.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 4, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Derleyici' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2 AND qc.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Compiler' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 2 AND qc.position = 4;
INSERT IGNORE INTO quiz_questions (quiz_id, concept_id, position, points, is_active)
SELECT q.quiz_id, c.concept_id, 3, 1, TRUE FROM quizzes q JOIN concepts c ON c.slug = 'function' WHERE q.slug = 'programming-fundamentals-quiz';
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Bir kod bloğunu farklı yerlerde tekrar kullanmak için hangi yapı tercih edilir?', 'Fonksiyonlar, belirli işlemleri yeniden kullanılabilir kod blokları hâlinde düzenlemeyi sağlar.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3;
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Which structure is preferred for reusing a block of code in different places?', 'Functions organize specific operations into reusable blocks of code.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 1, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Sabit' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3 AND qc.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Constant' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3 AND qc.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 2, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Yorum satırı' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3 AND qc.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Comment' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3 AND qc.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 3, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Değişken' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3 AND qc.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Variable' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3 AND qc.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 4, TRUE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Fonksiyon' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3 AND qc.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Function' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 3 AND qc.position = 4;
INSERT IGNORE INTO quiz_questions (quiz_id, concept_id, position, points, is_active)
SELECT q.quiz_id, c.concept_id, 4, 1, TRUE FROM quizzes q JOIN concepts c ON c.slug = 'algorithm' WHERE q.slug = 'programming-fundamentals-quiz';
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Bir algoritmanın sonlu olması ne anlama gelir?', 'Sonlu bir algoritma, belirli sayıda adımın ardından tamamlanır ve sonsuza kadar devam etmez.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4;
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'What does it mean for an algorithm to be finite?', 'A finite algorithm completes after a limited number of steps rather than continuing indefinitely.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 1, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Yalnızca bir programlama dilinde yazılması' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4 AND qc.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Being written in only one programming language' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4 AND qc.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 2, TRUE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Belirli sayıda adım sonunda tamamlanması' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4 AND qc.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Finishing after a limited number of steps' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4 AND qc.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 3, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Her adımda kullanıcıdan veri istemesi' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4 AND qc.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Requesting input from the user at every step' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4 AND qc.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 4, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Yalnızca matematiksel işlemler içermesi' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4 AND qc.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Containing only mathematical operations' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'programming-fundamentals-quiz' AND qq.position = 4 AND qc.position = 4;
INSERT IGNORE INTO quizzes (slug, difficulty, is_active) VALUES ('software-development-quiz', 2, TRUE);
INSERT IGNORE INTO quiz_translations (quiz_id, language_id, title, description)
SELECT q.quiz_id, l.language_id, 'Yazılım Geliştirme ve Sistemler Testi', 'Hata ayıklama, API ve programlama yapıları hakkındaki bilgilerinizi değerlendirin.' FROM quizzes q JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz';
INSERT IGNORE INTO quiz_translations (quiz_id, language_id, title, description)
SELECT q.quiz_id, l.language_id, 'Software Development and Systems Quiz', 'Evaluate your knowledge of debugging, APIs, and programming structures.' FROM quizzes q JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz';
INSERT IGNORE INTO quiz_questions (quiz_id, concept_id, position, points, is_active)
SELECT q.quiz_id, c.concept_id, 1, 1, TRUE FROM quizzes q JOIN concepts c ON c.slug = 'debugging' WHERE q.slug = 'software-development-quiz';
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Bir program beklenmeyen sonuçlar ürettiğinde hatanın kaynağını bulmak için hangi süreç uygulanır?', 'Hata ayıklama, yazılımdaki hataların kaynağını araştırmak ve bunları düzeltmek için kullanılır.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 1;
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Which process is used to find the source of an error when a program produces unexpected results?', 'Debugging is used to investigate the source of software errors and fix them.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 1, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Derleme' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 1 AND qc.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Compilation' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 1 AND qc.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 2, TRUE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Hata ayıklama' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 1 AND qc.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Debugging' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 1 AND qc.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 3, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Sürüm kontrolü' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 1 AND qc.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Version control' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 1 AND qc.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 4, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Veri sıkıştırma' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 1 AND qc.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Data compression' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 1 AND qc.position = 4;
INSERT IGNORE INTO quiz_questions (quiz_id, concept_id, position, points, is_active)
SELECT q.quiz_id, c.concept_id, 2, 1, TRUE FROM quizzes q JOIN concepts c ON c.slug = 'api' WHERE q.slug = 'software-development-quiz';
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Bir mobil uygulamanın başka bir sunucudan hava durumu verisi almasını sağlayan arayüz genellikle hangisidir?', 'API, farklı yazılım sistemlerinin tanımlı kurallar üzerinden iletişim kurmasına ve veri alışverişi yapmasına imkân verir.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 2;
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Which interface typically allows a mobile application to retrieve weather data from another server?', 'An API enables different software systems to communicate and exchange data through defined rules.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 1, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Değişken' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 2 AND qc.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Variable' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 2 AND qc.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 2, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Fonksiyon parametresi' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 2 AND qc.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Function parameter' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 2 AND qc.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 3, TRUE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'API' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 2 AND qc.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'API' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 2 AND qc.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 4, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Yorum satırı' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 2 AND qc.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Comment' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 2 AND qc.position = 4;
INSERT IGNORE INTO quiz_questions (quiz_id, concept_id, position, points, is_active)
SELECT q.quiz_id, c.concept_id, 3, 1, TRUE FROM quizzes q JOIN concepts c ON c.slug = 'function' WHERE q.slug = 'software-development-quiz';
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Bir fonksiyonun parametre alması ne anlama gelir?', 'Parametreler, fonksiyonun çağrılması sırasında kendisine aktarılabilecek değerleri temsil eder.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 3;
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'What does it mean for a function to accept parameters?', 'Parameters represent values that can be passed to a function when it is called.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 1, TRUE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Fonksiyonun dışarıdan değer alabilmesi' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 3 AND qc.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'The function can receive values from outside' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 3 AND qc.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 2, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Fonksiyonun yalnızca bir kez çalışabilmesi' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 3 AND qc.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'The function can execute only once' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 3 AND qc.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 3, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Fonksiyonun otomatik olarak silinmesi' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 3 AND qc.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'The function is automatically deleted' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 3 AND qc.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 4, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Fonksiyonun değişken tanımlayamaması' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 3 AND qc.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'The function cannot declare variables' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 3 AND qc.position = 4;
INSERT IGNORE INTO quiz_questions (quiz_id, concept_id, position, points, is_active)
SELECT q.quiz_id, c.concept_id, 4, 1, TRUE FROM quizzes q JOIN concepts c ON c.slug = 'debugging' WHERE q.slug = 'software-development-quiz';
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'Bir geliştiricinin kodu adım adım çalıştırarak değişkenlerin değerlerini incelemesi hangi amaca hizmet eder?', 'Adım adım çalıştırma ve değişken değerlerini inceleme, hatanın hangi noktada ortaya çıktığını belirlemeye yardımcı olan hata ayıklama teknikleridir.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 4;
INSERT IGNORE INTO question_translations (question_id, language_id, prompt, explanation)
SELECT qq.question_id, l.language_id, 'What is the purpose of a developer executing code step by step and inspecting variable values?', 'Step-by-step execution and variable inspection are debugging techniques that help identify where an error occurs.' FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 4;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 1, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Uygulamanın tasarımını değiştirmek' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 4 AND qc.position = 1;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'To change the application''s design' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 4 AND qc.position = 1;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 2, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Programın internet bağlantısını hızlandırmak' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 4 AND qc.position = 2;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'To speed up the program''s internet connection' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 4 AND qc.position = 2;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 3, FALSE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Veritabanındaki tüm kayıtları silmek' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 4 AND qc.position = 3;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'To delete all records in the database' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 4 AND qc.position = 3;
INSERT IGNORE INTO question_choices (question_id, position, is_correct)
SELECT qq.question_id, 4, TRUE FROM quiz_questions qq JOIN quizzes q ON q.quiz_id = qq.quiz_id WHERE q.slug = 'software-development-quiz' AND qq.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'Kodun çalışma sürecini inceleyerek hataları tespit etmek' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'tr' WHERE q.slug = 'software-development-quiz' AND qq.position = 4 AND qc.position = 4;
INSERT IGNORE INTO choice_translations (choice_id, language_id, choice_text)
SELECT qc.choice_id, l.language_id, 'To inspect code execution and identify errors' FROM question_choices qc JOIN quiz_questions qq ON qq.question_id = qc.question_id JOIN quizzes q ON q.quiz_id = qq.quiz_id JOIN languages l ON l.code = 'en' WHERE q.slug = 'software-development-quiz' AND qq.position = 4 AND qc.position = 4;
COMMIT;
