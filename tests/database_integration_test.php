<?php

declare(strict_types=1);

$host = getenv('DB_HOST') ?: 'db';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_NAME') ?: 'sozluk';
$username = getenv('DB_USER') ?: 'sozluk_app';
$password = getenv('DB_PASSWORD');

if ($password === false) {
    throw new RuntimeException('DB_PASSWORD is required for the database integration test.');
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ],
);

$counts = $pdo->query(
    "SELECT
        (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE') AS table_count,
        (SELECT COUNT(*) FROM information_schema.views WHERE table_schema = DATABASE()) AS view_count,
        (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_type = 'PROCEDURE') AS procedure_count,
        (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE() AND routine_type = 'FUNCTION') AS function_count"
)->fetch();

if (
    // The restricted application role is intentionally unable to discover
    // favorites and answer tables directly, so MySQL metadata omits them.
    (int) $counts['table_count'] < 17
    || (int) $counts['view_count'] < 8
) {
    throw new RuntimeException(
        'The database is missing required tables or views visible to the application role: '
        . json_encode($counts, JSON_THROW_ON_ERROR)
    );
}

$activeRoles = (string) $pdo->query('SELECT CURRENT_ROLE()')->fetchColumn();
if (!str_contains($activeRoles, 'sozluk_application')) {
    throw new RuntimeException('The least-privilege application database role is not active.');
}

$databaseIdentity = (string) $pdo->query('SELECT CURRENT_USER()')->fetchColumn();
if (str_starts_with(strtolower($databaseIdentity), 'root@')) {
    throw new RuntimeException('The application integration test must not connect as the MySQL root user.');
}

foreach ([
    'SELECT email FROM users LIMIT 0' => 'Raw account email must not be readable by the application role.',
    'SELECT password_hash FROM users LIMIT 0' => 'Password hashes must not be readable by the application role.',
    'SELECT email FROM vw_users_masked LIMIT 0' => 'The masked-user view must not expose the raw email column.',
    'SELECT password_hash FROM vw_users_masked LIMIT 0' => 'The masked-user view must not expose password hashes.',
    'SELECT 1 FROM favorites LIMIT 0' => 'Favorite records must be read through the scoped view.',
    'SELECT 1 FROM attempt_answers LIMIT 0' => 'Quiz answers must be accessed through routines and approved views.',
] as $restrictedSql => $failureMessage) {
    try {
        $pdo->query($restrictedSql);
    } catch (PDOException) {
        continue;
    }

    throw new RuntimeException($failureMessage);
}

$fullTextIndexes = (int) $pdo->query(
    "SELECT COUNT(DISTINCT index_name)
     FROM information_schema.statistics
     WHERE table_schema = DATABASE()
       AND table_name = 'concept_translations'
       AND index_type = 'FULLTEXT'"
)->fetchColumn();

if ($fullTextIndexes < 1) {
    throw new RuntimeException('The concept search FULLTEXT index is missing.');
}

$abstraction = $pdo->query(
    "SELECT term FROM vw_active_concept_catalog WHERE slug = 'abstraction' AND language_id = (SELECT language_id FROM languages WHERE code = 'tr')"
)->fetchColumn();

if ($abstraction !== 'soyutlama') {
    throw new RuntimeException('The seeded Turkish abstraction translation was not found.');
}

$turkishSeedValues = $pdo->query(
    "SELECT
        (SELECT native_name FROM languages WHERE code = 'tr') AS language_name,
        (SELECT display_name FROM roles WHERE code = 'member') AS member_role,
        (SELECT tt.name FROM topic_translations tt
         JOIN topics t ON t.topic_id = tt.topic_id
         JOIN languages l ON l.language_id = tt.language_id
         WHERE t.slug = 'software-fundamentals' AND l.code = 'tr') AS topic_name,
        (SELECT ct.definition FROM concept_translations ct
         JOIN concepts c ON c.concept_id = ct.concept_id
         JOIN languages l ON l.language_id = ct.language_id
         WHERE c.slug = 'abstraction' AND l.code = 'tr') AS definition,
        (SELECT et.example_text FROM example_translations et
         JOIN examples e ON e.example_id = et.example_id
         JOIN concepts c ON c.concept_id = e.concept_id
         JOIN languages l ON l.language_id = et.language_id
         WHERE c.slug = 'abstraction' AND e.display_order = 1 AND l.code = 'tr') AS example_text"
)->fetch();

if (
    $turkishSeedValues['language_name'] !== 'Türkçe'
    || $turkishSeedValues['member_role'] !== 'Üye'
    || $turkishSeedValues['topic_name'] !== 'Yazılım Temelleri'
    || $turkishSeedValues['definition'] !== 'Gereksiz ayrıntıları gizleyip önemli özellikleri öne çıkararak karmaşıklığı yönetme yaklaşımı.'
    || $turkishSeedValues['example_text'] !== 'Bir veritabanı arayüzü, temel depolama ayrıntılarını soyutlar.'
) {
    throw new RuntimeException('Seeded Turkish text must be stored and returned as valid UTF-8.');
}

$computed = $pdo->query(
    "SELECT fn_mask_email('learner@example.test') AS masked_email,
            fn_quiz_score_percent(3, 4) AS score_percent"
)->fetch();

if ($computed['masked_email'] !== 'l***@example.test' || (float) $computed['score_percent'] !== 75.00) {
    throw new RuntimeException('Database masking or score function returned an incorrect value.');
}

$correctAnswerColumn = $pdo->query('SHOW COLUMNS FROM vw_quiz_choices LIKE \'is_correct\'')->fetch();
if ($correctAnswerColumn !== false) {
    throw new RuntimeException('The public quiz choices view must hide the correct-answer flag.');
}

$pdo->beginTransaction();

try {
    $roleId = (int) $pdo->query("SELECT role_id FROM roles WHERE code = 'member'")->fetchColumn();
    $conceptId = (int) $pdo->query("SELECT concept_id FROM concepts WHERE slug = 'abstraction'")->fetchColumn();

    $createUser = $pdo->prepare(
        'INSERT INTO users (role_id, display_name, email, password_hash) VALUES (?, ?, ?, ?)'
    );
    $createUser->execute([
        $roleId,
        'Integration Test Member',
        'integration-test@example.test',
        password_hash('test-only-password', PASSWORD_DEFAULT),
    ]);
    $userId = (int) $pdo->lastInsertId();

    $addFavorite = $pdo->prepare('CALL sp_add_favorite(?, ?)');
    $addFavorite->execute([$userId, $conceptId]);
    $addFavorite->closeCursor();
    $addFavorite->execute([$userId, $conceptId]);
    $addFavorite->closeCursor();

    $maskedUser = $pdo->prepare(
        'SELECT display_name, masked_email, role_code FROM vw_users_masked WHERE user_id = ?'
    );
    $maskedUser->execute([$userId]);
    $maskedUserRow = $maskedUser->fetch();
    if (
        $maskedUserRow === false
        || $maskedUserRow['display_name'] !== 'Integration Test Member'
        || $maskedUserRow['masked_email'] !== 'i***@example.test'
        || $maskedUserRow['role_code'] !== 'member'
    ) {
        throw new RuntimeException('The masked-user view did not return the expected masked account information.');
    }

    $turkishLanguageId = (int) $pdo->query("SELECT language_id FROM languages WHERE code = 'tr'")->fetchColumn();
    $favoriteCount = $pdo->prepare(
        'SELECT COUNT(*) FROM vw_favorite_concepts WHERE user_id = ? AND concept_id = ? AND language_id = ?'
    );
    $favoriteCount->execute([$userId, $conceptId, $turkishLanguageId]);
    if ((int) $favoriteCount->fetchColumn() !== 1) {
        throw new RuntimeException('The favorite procedure allowed a duplicate favorite.');
    }

    $removeFavorite = $pdo->prepare('CALL sp_remove_favorite(?, ?)');
    $removeFavorite->execute([$userId, $conceptId]);
    $removeFavorite->closeCursor();

    $favoriteCount->execute([$userId, $conceptId, $turkishLanguageId]);
    if ((int) $favoriteCount->fetchColumn() !== 0) {
        throw new RuntimeException('The favorite removal procedure did not remove the favorite.');
    }

    $pdo->rollBack();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $error;
}

$invalidDifficultyRejected = false;
try {
    $invalidConcept = $pdo->prepare(
        "INSERT INTO concepts (slug, difficulty, status) VALUES (?, 9, 'draft')"
    );
    $invalidConcept->execute(['invalid-difficulty-' . bin2hex(random_bytes(4))]);
} catch (PDOException) {
    $invalidDifficultyRejected = true;
}

if (!$invalidDifficultyRejected) {
    throw new RuntimeException('The difficulty CHECK constraint did not reject an invalid value.');
}

$integrationUserId = null;
$quizId = null;
$attemptId = null;

try {
    $roleId = (int) $pdo->query("SELECT role_id FROM roles WHERE code = 'member'")->fetchColumn();
    $conceptId = (int) $pdo->query("SELECT concept_id FROM concepts WHERE slug = 'abstraction'")->fetchColumn();
    $englishId = (int) $pdo->query("SELECT language_id FROM languages WHERE code = 'en'")->fetchColumn();
    $suffix = bin2hex(random_bytes(6));

    $createUser = $pdo->prepare(
        'INSERT INTO users (role_id, display_name, email, password_hash) VALUES (?, ?, ?, ?)'
    );
    $createUser->execute([
        $roleId,
        'Quiz Integration Member',
        'quiz-' . $suffix . '@example.test',
        password_hash('test-only-password', PASSWORD_DEFAULT),
    ]);
    $integrationUserId = (int) $pdo->lastInsertId();

    $createQuiz = $pdo->prepare(
        'INSERT INTO quizzes (slug, difficulty, is_active, created_by) VALUES (?, 1, TRUE, ?)'
    );
    $createQuiz->execute(['integration-quiz-' . $suffix, $integrationUserId]);
    $quizId = (int) $pdo->lastInsertId();

    $createQuizTranslation = $pdo->prepare(
        'INSERT INTO quiz_translations (quiz_id, language_id, title) VALUES (?, ?, ?)'
    );
    $createQuizTranslation->execute([$quizId, $englishId, 'Integration Quiz']);

    $createQuestion = $pdo->prepare(
        'INSERT INTO quiz_questions (quiz_id, concept_id, position, points) VALUES (?, ?, 1, 1)'
    );
    $createQuestion->execute([$quizId, $conceptId]);
    $questionId = (int) $pdo->lastInsertId();

    $createQuestionTranslation = $pdo->prepare(
        'INSERT INTO question_translations (question_id, language_id, prompt) VALUES (?, ?, ?)'
    );
    $createQuestionTranslation->execute([$questionId, $englishId, 'What does abstraction help manage?']);

    $createChoice = $pdo->prepare(
        'INSERT INTO question_choices (question_id, position, is_correct) VALUES (?, ?, ?)'
    );
    $createChoice->execute([$questionId, 1, 1]);
    $correctChoiceId = (int) $pdo->lastInsertId();
    $createChoice->execute([$questionId, 2, 0]);
    $incorrectChoiceId = (int) $pdo->lastInsertId();

    $createChoiceTranslation = $pdo->prepare(
        'INSERT INTO choice_translations (choice_id, language_id, choice_text) VALUES (?, ?, ?)'
    );
    $createChoiceTranslation->execute([$correctChoiceId, $englishId, 'Complexity']);
    $createChoiceTranslation->execute([$incorrectChoiceId, $englishId, 'Database size']);

    $createAttempt = $pdo->prepare(
        'INSERT INTO quiz_attempts (user_id, quiz_id, language_id) VALUES (?, ?, ?)'
    );
    $createAttempt->execute([$integrationUserId, $quizId, $englishId]);
    $attemptId = (int) $pdo->lastInsertId();

    $saveAnswer = $pdo->prepare('CALL sp_save_attempt_answer(?, ?, ?, ?)');
    $saveAnswer->execute([$attemptId, $integrationUserId, $questionId, $correctChoiceId]);
    $saveAnswer->closeCursor();

    $finishAttempt = $pdo->prepare('CALL sp_finalize_quiz_attempt(?, ?)');
    $finishAttempt->execute([$attemptId, $integrationUserId]);
    $finishAttempt->closeCursor();

    $result = $pdo->prepare(
        'SELECT status, correct_count, total_count, score_percent FROM vw_quiz_attempt_history WHERE attempt_id = ?'
    );
    $result->execute([$attemptId]);
    $attemptResult = $result->fetch();

    if (
        $attemptResult['status'] !== 'completed'
        || (int) $attemptResult['correct_count'] !== 1
        || (int) $attemptResult['total_count'] !== 1
        || (float) $attemptResult['score_percent'] !== 100.00
    ) {
        throw new RuntimeException('Quiz answer saving or final scoring returned an incorrect result.');
    }
} finally {
    if ($attemptId !== null) {
        $deleteAttempt = $pdo->prepare('DELETE FROM quiz_attempts WHERE attempt_id = ?');
        $deleteAttempt->execute([$attemptId]);
    }
    if ($quizId !== null) {
        $deleteQuiz = $pdo->prepare('DELETE FROM quizzes WHERE quiz_id = ?');
        $deleteQuiz->execute([$quizId]);
    }
    if ($integrationUserId !== null) {
        $deleteUser = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
        $deleteUser->execute([$integrationUserId]);
    }
}

echo "Database integration test passed.\n";
