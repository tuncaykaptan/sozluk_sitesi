<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_cookies', '0');
    session_id('sozluk-quiz-test-' . bin2hex(random_bytes(12)));
    session_start();
}

$_SESSION = [];
$pdo = app_database_connection();
$suffix = bin2hex(random_bytes(6));
$memberIds = [];
$quizId = null;
$attemptId = null;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$createMember = static function (PDO $pdo, string $email): array {
    $statement = $pdo->prepare('CALL sp_register_member(?, ?, ?)');
    $statement->execute(['Quiz Test Member', $email, password_hash('Quiz-Test-Pass-42', PASSWORD_DEFAULT)]);
    $member = $statement->fetch();
    $statement->closeCursor();
    return [
        'user_id' => (int) $member['user_id'],
        'display_name' => (string) $member['display_name'],
        'role_code' => (string) $member['role_code'],
    ];
};

try {
    $member = $createMember($pdo, 'quiz-' . $suffix . '@example.test');
    $otherMember = $createMember($pdo, 'quiz-other-' . $suffix . '@example.test');
    $memberIds = [$member['user_id'], $otherMember['user_id']];

    $languageIds = [];
    $languageStatement = $pdo->query("SELECT code, language_id FROM languages WHERE code IN ('en', 'tr') AND is_enabled = TRUE");
    foreach ($languageStatement->fetchAll() as $language) {
        $languageIds[$language['code']] = (int) $language['language_id'];
    }
    $assert(isset($languageIds['en'], $languageIds['tr']), 'English and Turkish must be enabled for quiz tests.');

    $createQuiz = $pdo->prepare(
        'INSERT INTO quizzes (slug, difficulty, is_active, created_by) VALUES (?, 2, TRUE, ?)'
    );
    $createQuiz->execute(['quiz-flow-' . $suffix, $member['user_id']]);
    $quizId = (int) $pdo->lastInsertId();
    $quizTranslation = $pdo->prepare(
        'INSERT INTO quiz_translations (quiz_id, language_id, title, description) VALUES (?, ?, ?, ?)'
    );
    $quizTranslation->execute([$quizId, $languageIds['en'], 'Quiz Flow Test', 'Check an end-to-end test attempt.']);

    $conceptId = (int) $pdo->query("SELECT concept_id FROM concepts WHERE slug = 'abstraction'")->fetchColumn();
    $questionInsert = $pdo->prepare(
        'INSERT INTO quiz_questions (quiz_id, concept_id, position, points, is_active) VALUES (?, ?, ?, 1, TRUE)'
    );
    $questionTranslation = $pdo->prepare(
        'INSERT INTO question_translations (question_id, language_id, prompt, explanation) VALUES (?, ?, ?, ?)'
    );
    $choiceInsert = $pdo->prepare(
        'INSERT INTO question_choices (question_id, position, is_correct) VALUES (?, ?, ?)'
    );
    $choiceTranslation = $pdo->prepare(
        'INSERT INTO choice_translations (choice_id, language_id, choice_text) VALUES (?, ?, ?)'
    );
    $questions = [];
    foreach (
        [
        ['What does abstraction do?', 'SECRET-ANSWER-EXPLANATION', 'Hides details', 'Shows every detail', 1],
        ['Which option is correct here?', 'SECRET-SECOND-EXPLANATION', 'Incorrect option', 'Correct option', 2],
        ] as $index => [$prompt, $explanation, $firstText, $secondText, $correctPosition]
    ) {
        $position = $index + 1;
        $questionInsert->execute([$quizId, $conceptId, $position]);
        $questionId = (int) $pdo->lastInsertId();
        $questionTranslation->execute([$questionId, $languageIds['en'], $prompt, $explanation]);
        $choiceIds = [];
        foreach ([[$firstText, 1], [$secondText, 2]] as [$text, $choicePosition]) {
            $choiceInsert->execute([$questionId, $choicePosition, $choicePosition === $correctPosition ? 1 : 0]);
            $choiceId = (int) $pdo->lastInsertId();
            $choiceTranslation->execute([$choiceId, $languageIds['en'], $text]);
            $choiceIds[$choicePosition] = $choiceId;
        }
        $questions[] = ['id' => $questionId, 'correct' => $choiceIds[$correctPosition], 'wrong' => $choiceIds[$correctPosition === 1 ? 2 : 1]];
    }

    $catalog = app_response_for_request('GET', '/quizzes', ['language' => 'en', 'difficulty' => '2'], $pdo);
    $assert($catalog['status'] === 200, 'The active quiz catalog should be available.');
    $assert(str_contains($catalog['body'], 'Quiz Flow Test'), 'The quiz catalog should apply language and difficulty filters.');
    $assert(!str_contains($catalog['body'], 'SECRET-ANSWER-EXPLANATION'), 'The quiz catalog must not expose answer explanations.');
    $wrongDifficulty = app_response_for_request('GET', '/quizzes', ['language' => 'en', 'difficulty' => '1'], $pdo);
    $assert(!str_contains($wrongDifficulty['body'], 'Quiz Flow Test'), 'The quiz catalog should filter by difficulty.');
    $otherLanguage = app_response_for_request('GET', '/quizzes', ['language' => 'tr'], $pdo);
    $assert(!str_contains($otherLanguage['body'], 'Quiz Flow Test'), 'The quiz catalog should only show quizzes translated into its selected language.');
    $pdo->prepare('UPDATE quizzes SET is_active = FALSE WHERE quiz_id = ?')->execute([$quizId]);
    $inactiveCatalog = app_response_for_request('GET', '/quizzes', ['language' => 'en'], $pdo);
    $assert(!str_contains($inactiveCatalog['body'], 'Quiz Flow Test'), 'Inactive quizzes must not appear in the catalog.');
    $pdo->prepare('UPDATE quizzes SET is_active = TRUE WHERE quiz_id = ?')->execute([$quizId]);

    app_end_authenticated_session();
    $guestHistory = app_response_for_request('GET', '/me/quiz-attempts', [], $pdo);
    $guestStart = app_response_for_request('POST', '/quizzes/' . $quizId . '/attempts', [], $pdo, []);
    $assert($guestHistory['status'] === 303, 'A guest must sign in before viewing quiz history.');
    $assert($guestStart['status'] === 303, 'A guest must sign in before starting a quiz.');

    app_start_authenticated_session($member);
    $invalidStartToken = app_response_for_request('POST', '/quizzes/' . $quizId . '/attempts', [], $pdo, [
        'language' => 'en',
    ]);
    $assert($invalidStartToken['status'] === 400, 'Starting a quiz must require CSRF validation.');
    $missingLanguage = app_response_for_request('POST', '/quizzes/' . $quizId . '/attempts', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        'language' => 'tr',
    ]);
    $assert($missingLanguage['status'] === 404, 'A quiz cannot start in a language without a quiz translation.');
    $start = app_response_for_request('POST', '/quizzes/' . $quizId . '/attempts', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        'language' => 'en',
    ]);
    $assert($start['status'] === 303, 'A signed-in user should start an active quiz.');
    $assert(preg_match('#^/attempts/([1-9][0-9]*)$#', $start['headers']['Location'] ?? '', $attemptMatch) === 1, 'Starting a quiz should redirect to its attempt page.');
    $attemptId = (int) $attemptMatch[1];

    $attemptPage = app_response_for_request('GET', '/attempts/' . $attemptId, [], $pdo);
    $assert($attemptPage['status'] === 200, 'The owner should see the in-progress quiz.');
    $assert(str_contains($attemptPage['body'], 'What does abstraction do?'), 'The attempt should show localized questions.');
    $assert(str_contains($attemptPage['body'], 'Hides details'), 'The attempt should show translated choices.');
    $assert(!str_contains($attemptPage['body'], 'SECRET-ANSWER-EXPLANATION'), 'Correct-answer explanations must stay hidden until completion.');
    $assert(!str_contains($attemptPage['body'], 'is_correct'), 'The correct-answer flag must not be rendered to the browser.');

    $invalidAnswerToken = app_response_for_request('POST', '/attempts/' . $attemptId . '/answers', [], $pdo, [
        'question_id' => $questions[0]['id'],
        'choice_id' => $questions[0]['wrong'],
    ]);
    $assert($invalidAnswerToken['status'] === 400, 'Answer writes must require CSRF validation.');

    $wrongAnswer = app_response_for_request('POST', '/attempts/' . $attemptId . '/answers', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        'question_id' => $questions[0]['id'],
        'choice_id' => $questions[0]['wrong'],
    ]);
    $assert($wrongAnswer['status'] === 303, 'A valid answer should be saved.');
    $updatedAnswer = app_response_for_request('POST', '/attempts/' . $attemptId . '/answers', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        'question_id' => $questions[0]['id'],
        'choice_id' => $questions[0]['correct'],
    ]);
    $assert($updatedAnswer['status'] === 303, 'A repeated answer should replace the previous answer while the attempt is open.');
    $invalidChoice = app_response_for_request('POST', '/attempts/' . $attemptId . '/answers', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        'question_id' => $questions[0]['id'],
        'choice_id' => $questions[1]['correct'],
    ]);
    $assert($invalidChoice['status'] === 422, 'A choice from a different question must be rejected.');
    $secondAnswer = app_response_for_request('POST', '/attempts/' . $attemptId . '/answers', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        'question_id' => $questions[1]['id'],
        'choice_id' => $questions[1]['wrong'],
    ]);
    $assert($secondAnswer['status'] === 303, 'The user should be able to answer another question.');

    app_start_authenticated_session($otherMember);
    $otherAttemptPage = app_response_for_request('GET', '/attempts/' . $attemptId, [], $pdo);
    $otherAnswer = app_response_for_request('POST', '/attempts/' . $attemptId . '/answers', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        'question_id' => $questions[0]['id'],
        'choice_id' => $questions[0]['correct'],
    ]);
    $otherSubmit = app_response_for_request('POST', '/attempts/' . $attemptId . '/submit', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
    ]);
    $otherHistory = app_response_for_request('GET', '/me/quiz-attempts', [], $pdo);
    $assert($otherAttemptPage['status'] === 404, 'A user must not view another user attempt.');
    $assert($otherAnswer['status'] === 404, 'A user must not submit answers to another user attempt.');
    $assert($otherSubmit['status'] === 404, 'A user must not complete another user attempt.');
    $assert(str_contains($otherHistory['body'], 'Henüz test çözmedin'), 'Quiz history must be scoped to the current user.');

    app_start_authenticated_session($member);
    $submit = app_response_for_request('POST', '/attempts/' . $attemptId . '/submit', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
    ]);
    $assert($submit['status'] === 303, 'The owner should complete an in-progress quiz.');
    $assert(($submit['headers']['Location'] ?? '') === '/attempts/' . $attemptId . '/result', 'Completion should redirect to the result.');
    $result = app_response_for_request('GET', '/attempts/' . $attemptId . '/result', [], $pdo);
    $assert($result['status'] === 200, 'The owner should see the completed result.');
    $assert(str_contains($result['body'], '50,00%'), 'The database-computed score should reflect the final updated answer.');
    $history = app_response_for_request('GET', '/me/quiz-attempts', [], $pdo);
    $assert(str_contains($history['body'], 'Quiz Flow Test'), 'The owner history should include the completed quiz.');
    $assert(str_contains($history['body'], '1 / 2 doğru'), 'The owner history should show the final score.');

    $completedAnswer = app_response_for_request('POST', '/attempts/' . $attemptId . '/answers', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        'question_id' => $questions[0]['id'],
        'choice_id' => $questions[0]['wrong'],
    ]);
    $completedSubmit = app_response_for_request('POST', '/attempts/' . $attemptId . '/submit', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
    ]);
    $assert($completedAnswer['status'] === 409, 'A completed attempt must not accept changed answers.');
    $assert($completedSubmit['status'] === 409, 'A completed attempt must not be submitted a second time.');

    app_start_authenticated_session($otherMember);
    $otherResult = app_response_for_request('GET', '/attempts/' . $attemptId . '/result', [], $pdo);
    $assert($otherResult['status'] === 404, 'A user must not see another user result.');
} finally {
    app_end_authenticated_session();
    if ($attemptId !== null) {
        $deleteAttempt = $pdo->prepare('DELETE FROM quiz_attempts WHERE attempt_id = ?');
        $deleteAttempt->execute([$attemptId]);
    }
    if ($quizId !== null) {
        $deleteQuiz = $pdo->prepare('DELETE FROM quizzes WHERE quiz_id = ?');
        $deleteQuiz->execute([$quizId]);
    }
    foreach ($memberIds as $memberId) {
        $deleteMember = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
        $deleteMember->execute([$memberId]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

echo "Quiz catalog, attempt, scoring, and history checks passed.\n";
