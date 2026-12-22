CREATE DATABASE IF NOT EXISTS sozluk
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE sozluk;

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
