<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_cookies', '0');
    session_id('sozluk-admin-test-' . bin2hex(random_bytes(12)));
    session_start();
}

$_SESSION = [];
$pdo = app_database_connection();
$suffix = bin2hex(random_bytes(5));
$userIds = [];
$conceptIds = [];
$topicIds = [];
$quizIds = [];
$languageIds = [];

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$createMember = static function (PDO $pdo, string $email): array {
    $statement = $pdo->prepare('CALL sp_register_member(?, ?, ?)');
    $statement->execute(['Admin Test', $email, password_hash('Admin-Test-Password-42', PASSWORD_DEFAULT)]);
    $member = $statement->fetch();
    $statement->closeCursor();
    return ['user_id' => (int) $member['user_id'], 'display_name' => (string) $member['display_name'], 'role_code' => (string) $member['role_code']];
};

$postAdmin = static function (string $path, array $values = []) use ($pdo): array {
    return app_response_for_request('POST', $path, [], $pdo, ['_csrf_token' => app_csrf_token(), ...$values]);
};

try {
    $guestHome = app_response_for_request('GET', '/admin', [], $pdo);
    $assert($guestHome['status'] === 303, 'A guest must be redirected away from the admin area.');
    $member = $createMember($pdo, 'admin-test-' . $suffix . '@example.test');
    $other = $createMember($pdo, 'admin-other-' . $suffix . '@example.test');
    $userIds = [$member['user_id'], $other['user_id']];

    app_start_authenticated_session($member);
    $forbidden = app_response_for_request('GET', '/admin/concepts', [], $pdo);
    $assert($forbidden['status'] === 403, 'A signed-in member must not open admin resources.');

    $_SESSION['role_code'] = 'admin';
    $dashboard = app_response_for_request('GET', '/admin', [], $pdo);
    $assert($dashboard['status'] === 200 && str_contains($dashboard['body'], 'Etkin üye'), 'The admin dashboard must use its statistics view.');
    $badCsrf = app_response_for_request('POST', '/admin/languages', [], $pdo, ['_action' => 'save']);
    $assert($badCsrf['status'] === 400, 'Admin writes must validate CSRF tokens.');

    $languages = $pdo->query("SELECT language_id FROM languages WHERE code = 'tr'")->fetchColumn();
    $trId = (int) $languages;
    $topicSlugs = ['admin-integration-topic-a', 'admin-integration-topic-b'];
    foreach ($topicSlugs as $index => $slug) {
        $statement = $pdo->prepare('SELECT topic_id FROM topics WHERE slug = ?');
        $statement->execute([$slug]);
        $existingTopicId = (int) ($statement->fetchColumn() ?: 0);
        $response = $postAdmin('/admin/topics', [
            '_action' => 'save', 'topic_id' => (string) $existingTopicId, 'slug' => $slug, 'is_active' => '1', 'language_id' => (string) $trId,
            'name' => 'Yönetim konusu ' . ($index + 1), 'description' => '',
        ]);
        $assert($response['status'] === 303, 'Admin must create topics and translations.');
        $topicIds[] = $existingTopicId > 0 ? $existingTopicId : (int) $pdo->lastInsertId();
        if ($topicIds[$index] < 1) {
            $statement = $pdo->prepare('SELECT topic_id FROM topics WHERE slug = ?');
            $statement->execute([$slug]);
            $topicIds[$index] = (int) $statement->fetchColumn();
        }
    }

    $languageCode = 'zz';
    $existingLanguage = $pdo->query("SELECT language_id FROM languages WHERE code = 'zz'")->fetchColumn();
    $languageResponse = $postAdmin('/admin/languages', [
        '_action' => 'save', 'language_id' => (string) ($existingLanguage ?: 0), 'code' => $languageCode,
        'native_name' => 'Test Dili', 'is_enabled' => '1',
    ]);
    $assert($languageResponse['status'] === 303, 'Admin must create a language.');
    $statement = $pdo->prepare('SELECT language_id FROM languages WHERE code = ?');
    $statement->execute([$languageCode]);
    $testLanguageId = (int) $statement->fetchColumn();
    $languageIds[] = $testLanguageId;
    $disabledLanguage = $postAdmin('/admin/languages', [
        '_action' => 'save', 'language_id' => (string) $testLanguageId, 'code' => $languageCode,
        'native_name' => 'Test Dili',
    ]);
    $assert($disabledLanguage['status'] === 303, 'Admin must be able to disable an unused language.');

    $conceptSlug = 'admin-integration-concept';
    $statement = $pdo->prepare('SELECT concept_id FROM concepts WHERE slug = ?');
    $statement->execute([$conceptSlug]);
    $existingConceptId = (int) ($statement->fetchColumn() ?: 0);
    $createConcept = $postAdmin('/admin/concepts', [
        '_action' => 'save', 'concept_id' => (string) $existingConceptId, 'slug' => $conceptSlug, 'difficulty' => '2', 'concept_status' => 'published',
        'language_id' => (string) $trId, 'term' => 'Yönetim kavramı', 'definition' => 'Yönetim testi için açıklama.',
        'topic_ids' => array_map('strval', $topicIds),
    ]);
    $assert($createConcept['status'] === 303, 'Admin must create a translated concept with multiple topics.');
    $conceptId = $existingConceptId;
    if ($conceptId < 1) {
        $statement = $pdo->prepare('SELECT concept_id FROM concepts WHERE slug = ?');
        $statement->execute([$conceptSlug]);
        $conceptId = (int) $statement->fetchColumn();
    }
    $conceptIds[] = $conceptId;
    $topicCount = $pdo->prepare('SELECT COUNT(*) FROM concept_topics WHERE concept_id = ?');
    $topicCount->execute([$conceptId]);
    $assert((int) $topicCount->fetchColumn() === 2, 'A concept must support multiple topics.');

    $duplicate = $postAdmin('/admin/concepts', [
        '_action' => 'save', 'slug' => $conceptSlug, 'difficulty' => '2', 'concept_status' => 'published',
        'language_id' => (string) $trId, 'term' => 'Başka terim', 'definition' => 'Çakışma.',
    ]);
    $assert($duplicate['status'] === 422, 'Duplicate concept slugs must be rejected.');

    $translationEdit = $postAdmin('/admin/concepts', [
        '_action' => 'save', 'concept_id' => (string) $conceptId, 'slug' => $conceptSlug, 'difficulty' => '2',
        'concept_status' => 'published', 'language_id' => (string) $testLanguageId,
        'term' => 'Admin concept', 'definition' => 'Test translation.', 'topic_ids' => array_map('strval', $topicIds),
    ]);
    $assert($translationEdit['status'] === 303, 'Concept translations must be independently editable by language.');
    $conceptDetail = app_response_for_request('GET', '/concepts/' . $conceptSlug, [], $pdo);
    $assert($conceptDetail['status'] === 200 && str_contains($conceptDetail['body'], 'Yönetim kavramı'), 'Published admin content must appear in the public detail page.');

    $exampleLookup = $pdo->prepare('SELECT example_id FROM examples WHERE concept_id = ? AND display_order = 1');
    $exampleLookup->execute([$conceptId]);
    $exampleId = (int) ($exampleLookup->fetchColumn() ?: 0);
    $example = $postAdmin('/admin/examples', [
        '_action' => 'save', 'example_id' => (string) $exampleId, 'concept_id' => (string) $conceptId, 'display_order' => '1', 'language_id' => (string) $trId,
        'example_text' => 'Bir örnek cümle.', 'usage_note' => 'İlk kullanım.',
    ]);
    $assert($example['status'] === 303, 'Admin must create a translated usage example.');
    if ($exampleId < 1) {
        $exampleLookup->execute([$conceptId]);
        $exampleId = (int) $exampleLookup->fetchColumn();
    }
    $updatedExample = $postAdmin('/admin/examples', [
        '_action' => 'save', 'example_id' => (string) $exampleId, 'concept_id' => (string) $conceptId,
        'display_order' => '1', 'language_id' => (string) $testLanguageId, 'example_text' => 'A translated example.',
    ]);
    $assert($updatedExample['status'] === 303, 'Admin must edit example translations.');
    $archiveExample = $postAdmin('/admin/examples', ['_action' => 'archive', 'id' => (string) $exampleId]);
    $assert($archiveExample['status'] === 303, 'Admin must archive examples.');
    $detailAfterArchive = app_get_concept_detail($pdo, $conceptSlug);
    $assert($detailAfterArchive !== null && $detailAfterArchive['examples'] === [], 'Archived examples must disappear from public detail.');

    $quizSlug = 'admin-integration-quiz';
    $statement = $pdo->prepare('SELECT quiz_id FROM quizzes WHERE slug = ?');
    $statement->execute([$quizSlug]);
    $existingQuizId = (int) ($statement->fetchColumn() ?: 0);
    $quizCreate = $postAdmin('/admin/quizzes', [
        '_action' => 'save_quiz', 'quiz_id' => (string) $existingQuizId, 'slug' => $quizSlug, 'difficulty' => '1', 'language_id' => (string) $trId,
        'title' => 'Yönetim testi', 'description' => 'Yönetim testi açıklaması.',
    ]);
    $assert($quizCreate['status'] === 303, 'Admin must create a quiz.');
    $quizId = $existingQuizId;
    if ($quizId < 1) {
        $statement = $pdo->prepare('SELECT quiz_id FROM quizzes WHERE slug = ?');
        $statement->execute([$quizSlug]);
        $quizId = (int) $statement->fetchColumn();
    }
    $quizIds[] = $quizId;
    $existingQuestionId = $pdo->prepare('SELECT question_id FROM quiz_questions WHERE quiz_id = ? AND position = 1');
    $existingQuestionId->execute([$quizId]);
    $questionPost = [
        '_action' => 'save_question', 'quiz_id' => (string) $quizId, 'question_id' => (string) ($existingQuestionId->fetchColumn() ?: 0), 'concept_id' => (string) $conceptId,
        'position' => '1', 'points' => '1', 'language_id' => (string) $trId, 'prompt' => 'Hangisi doğru?',
        'explanation' => 'Açıklama.', 'choices' => "Birinci\nİkinci", 'correct_position' => '2',
    ];
    $questionResponse = $postAdmin('/admin/quizzes', $questionPost);
    $assert($questionResponse['status'] === 303, 'Admin must create quiz questions and choices transactionally.');
    $existingQuestionId->execute([$quizId]);
    $questionId = (int) $existingQuestionId->fetchColumn();
    $correctCount = $pdo->prepare('SELECT COUNT(*) FROM question_choices WHERE question_id = ? AND is_correct = TRUE');
    $correctCount->execute([$questionId]);
    $assert((int) $correctCount->fetchColumn() === 1, 'A newly created question must have exactly one correct choice.');
    $questionPost['question_id'] = (string) $questionId;
    $questionPost['choices'] = "Birinci düzenlendi\nİkinci düzenlendi";
    $questionPost['correct_position'] = '1';
    $questionEdit = $postAdmin('/admin/quizzes', $questionPost);
    $assert($questionEdit['status'] === 303, 'Admin must edit question and choice translations.');
    $correctCount->execute([$questionId]);
    $assert((int) $correctCount->fetchColumn() === 1, 'Question edits must preserve exactly one correct choice.');
    $invalidQuestion = $postAdmin('/admin/quizzes', [...$questionPost, 'correct_position' => '4']);
    $assert($invalidQuestion['status'] === 422, 'Invalid correct-choice positions must be rejected.');
    $pdo->prepare('UPDATE question_choices SET is_correct = FALSE WHERE question_id = ?')->execute([$questionId]);
    $invalidActivation = $postAdmin('/admin/quizzes', ['_action' => 'activate_quiz', 'id' => (string) $quizId]);
    $assert($invalidActivation['status'] === 422, 'A quiz with no correct answer must not be activated.');
    $pdo->prepare('UPDATE question_choices SET is_correct = TRUE WHERE question_id = ? AND position = 1')->execute([$questionId]);
    $activate = $postAdmin('/admin/quizzes', ['_action' => 'activate_quiz', 'id' => (string) $quizId]);
    $assert($activate['status'] === 303, 'A valid quiz can be activated.');
    $catalog = app_render_quiz_catalog($pdo, []);
    $assert(str_contains($catalog['body'], 'Yönetim testi'), 'An activated quiz must appear in the quiz catalog.');

    $usersPage = app_response_for_request('GET', '/admin/users', [], $pdo);
    $assert($usersPage['status'] === 200 && str_contains($usersPage['body'], 'Admin Test'), 'Admin must see the member list.');
    $assert(str_contains($usersPage['body'], 'a***@example.test'), 'Member emails must use the masked database view.');
    $assert(!str_contains($usersPage['body'], 'admin-other-' . $suffix . '@example.test'), 'The admin page must not reveal raw email addresses.');
    $changeStatus = $postAdmin('/admin/users', ['_action' => 'set_status', 'user_id' => (string) $other['user_id'], 'status' => 'disabled']);
    $assert($changeStatus['status'] === 303, 'Admin must be able to disable member accounts.');
    $statusStatement = $pdo->prepare('SELECT status FROM vw_users_masked WHERE user_id = ?');
    $statusStatement->execute([$other['user_id']]);
    $assert($statusStatement->fetchColumn() === 'disabled', 'Member status change must persist through the status-only privilege.');

    $archiveConcept = $postAdmin('/admin/concepts', ['_action' => 'archive', 'id' => (string) $conceptId]);
    $assert($archiveConcept['status'] === 303, 'Admin must archive concepts.');
    $archivedDetail = app_response_for_request('GET', '/concepts/' . $conceptSlug, [], $pdo);
    $assert($archivedDetail['status'] === 404, 'Archived concepts must not be available publicly.');
} finally {
    if (isset($quizId) && $quizId > 0) {
        $pdo->prepare('UPDATE quizzes SET is_active = FALSE WHERE quiz_id = ?')->execute([$quizId]);
    }
    foreach ($conceptIds as $conceptId) {
        $pdo->prepare("UPDATE concepts SET status = 'archived' WHERE concept_id = ?")->execute([$conceptId]);
    }
    foreach ($topicIds as $topicId) {
        $pdo->prepare('UPDATE topics SET is_active = FALSE WHERE topic_id = ?')->execute([$topicId]);
    }
    if (isset($exampleId) && $exampleId > 0) {
        $pdo->prepare('UPDATE examples SET is_active = FALSE WHERE example_id = ?')->execute([$exampleId]);
    }
    foreach ($languageIds as $languageId) {
        $pdo->prepare('UPDATE languages SET is_enabled = FALSE WHERE language_id = ?')->execute([$languageId]);
    }
    app_end_authenticated_session();
    foreach ($userIds as $userId) {
        $pdo->prepare('DELETE FROM users WHERE user_id = ?')->execute([$userId]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

echo "Admin integration checks passed.\n";
