<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';
require __DIR__ . '/../src/app/mvp_seed_importer.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_cookies', '0');
    session_id('sozluk-mvp-seed-test-' . bin2hex(random_bytes(8)));
    session_start();
}

$pdo = app_database_connection();
$seedPath = __DIR__ . '/../src/database/seeds/mvp_content.json';
$seed = app_load_mvp_seed($seedPath);

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$counts = static function (PDO $pdo, array $seed): array {
    $result = ['topics' => 0, 'concepts' => 0, 'quizzes' => 0, 'questions' => 0];
    foreach ($seed['topics'] as $topic) {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM topics WHERE slug = ?');
        $statement->execute([$topic['slug']]);
        $result['topics'] += (int) $statement->fetchColumn();
    }
    foreach ($seed['concepts'] as $concept) {
        $statement = $pdo->prepare('SELECT COUNT(*) FROM concepts WHERE slug = ?');
        $statement->execute([$concept['slug']]);
        $result['concepts'] += (int) $statement->fetchColumn();
    }
    foreach ($seed['quizzes'] as $quiz) {
        $statement = $pdo->prepare('SELECT quiz_id FROM quizzes WHERE slug = ?');
        $statement->execute([$quiz['slug']]);
        $quizId = (int) $statement->fetchColumn();
        $result['quizzes']++;
        $questionCount = $pdo->prepare('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ? AND is_active = TRUE');
        $questionCount->execute([$quizId]);
        $result['questions'] += (int) $questionCount->fetchColumn();
    }
    return $result;
};

$firstImport = app_import_mvp_seed($pdo, $seed);
$firstCounts = $counts($pdo, $seed);
$secondImport = app_import_mvp_seed($pdo, $seed);
$secondCounts = $counts($pdo, $seed);

$assert($firstImport === $secondImport, 'Repeated import should report the same content counts.');
$assert($firstCounts === $secondCounts, 'Repeated import must not create duplicate seed records.');
$assert($secondImport['concepts'] === 7 && $secondImport['quizzes'] === 2 && $secondImport['questions'] === 8, 'The MVP seed should contain the expected concepts and quizzes.');
$assert($secondCounts['topics'] === count($seed['topics']) && $secondCounts['concepts'] === count($seed['concepts']), 'Every seed topic and concept slug must resolve to one row.');

$publishedSlugs = [];
foreach ($seed['concepts'] as $concept) {
    if ($concept['status'] === 'published') {
        $publishedSlugs[] = $concept['slug'];
        $detail = app_get_concept_detail($pdo, $concept['slug']);
        $assert($detail !== null && $detail['examples'] !== [], 'Published concepts should have localized examples.');
    } else {
        $assert(app_get_concept_detail($pdo, $concept['slug']) === null, 'Draft concepts must stay hidden from public detail.');
    }
}

$catalog = app_get_catalog($pdo, ['language' => 'tr']);
foreach ($publishedSlugs as $slug) {
    $assert(in_array($slug, array_column($catalog['catalog'], 'slug'), true), 'Published Turkish concepts should appear in the catalog.');
}
$functionTerm = $pdo->query("SELECT translation.term FROM concept_translations translation JOIN concepts concept ON concept.concept_id = translation.concept_id JOIN languages language ON language.language_id = translation.language_id WHERE concept.slug = 'function' AND language.code = 'tr'")->fetchColumn();
$assert($functionTerm === 'Fonksiyon', 'Turkish UTF-8 content should be stored and read correctly.');
$algorithm = null;
foreach ($catalog['catalog'] as $catalogItem) {
    if ($catalogItem['slug'] === 'algorithm') {
        $algorithm = $catalogItem;
        break;
    }
}
$assert(is_array($algorithm) && count($algorithm['topics']) === 2, 'The sample catalog should show a concept linked to multiple topics.');

foreach ([['recursion', 'tr'], ['dependency-injection', 'en']] as [$slug, $expectedLanguage]) {
    $statement = $pdo->prepare('SELECT language.code FROM concept_translations translation JOIN concepts concept ON concept.concept_id = translation.concept_id JOIN languages language ON language.language_id = translation.language_id WHERE concept.slug = ?');
    $statement->execute([$slug]);
    $assert($statement->fetchAll(PDO::FETCH_COLUMN) === [$expectedLanguage], 'The incomplete draft should retain its intended single translation.');
}

foreach ($seed['quizzes'] as $quiz) {
    $statement = $pdo->prepare('SELECT quiz_id FROM quizzes WHERE slug = ? AND is_active = TRUE');
    $statement->execute([$quiz['slug']]);
    $quizId = (int) $statement->fetchColumn();
    $assert($quizId > 0, 'Seed quizzes should be active.');
    $questions = $pdo->prepare('SELECT question_id FROM quiz_questions WHERE quiz_id = ? AND is_active = TRUE ORDER BY position');
    $questions->execute([$quizId]);
    $questionIds = array_map('intval', $questions->fetchAll(PDO::FETCH_COLUMN));
    $assert(count($questionIds) === 4, 'Each sample quiz should have four active questions.');
    foreach ($questionIds as $questionId) {
        $correct = $pdo->prepare('SELECT COUNT(*) FROM question_choices WHERE question_id = ? AND is_correct = TRUE');
        $correct->execute([$questionId]);
        $assert((int) $correct->fetchColumn() === 1, 'Each sample quiz question must have exactly one correct choice.');
    }
    $enabledLanguageRows = $pdo->query("SELECT language_id FROM languages WHERE code IN ('tr', 'en') AND is_enabled = TRUE")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($enabledLanguageRows as $languageId) {
        $assert(app_quiz_language_is_complete($pdo, $quizId, (int) $languageId, count($questionIds)), 'Sample quiz translations must be complete in Turkish and English.');
    }
}
$turkishQuizCatalog = app_response_for_request('GET', '/quizzes', ['language' => 'tr'], $pdo);
$englishQuizCatalog = app_response_for_request('GET', '/quizzes', ['language' => 'en'], $pdo);
foreach ($seed['quizzes'] as $quiz) {
    $assert(str_contains($turkishQuizCatalog['body'], $quiz['translations']['tr']['title']), 'Seed quizzes should appear in the Turkish catalog.');
    $assert(str_contains($englishQuizCatalog['body'], $quiz['translations']['en']['title']), 'Seed quizzes should appear in the English catalog.');
}

$invalidSeed = $seed;
$invalidSeed['quizzes'][0]['questions'][0]['correct_position'] = 99;
try {
    app_validate_mvp_seed($invalidSeed);
    throw new RuntimeException('An invalid correct-choice position should be rejected.');
} catch (InvalidArgumentException) {
    // Validation rejects invalid quiz data before a transaction starts.
}

echo "MVP seed import and idempotency checks passed.\n";
session_destroy();
