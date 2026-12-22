<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';

$pdo = app_database_connection();
$pdo->beginTransaction();

/** @throws RuntimeException */
$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$suffix = bin2hex(random_bytes(5));
$testTopicSlug = 'catalog-test-' . $suffix;
$secondTopicSlug = 'catalog-second-' . $suffix;
$conceptSlugs = [];

try {
    $languageIds = [];
    $languageStatement = $pdo->query("SELECT code, language_id FROM languages WHERE code IN ('tr', 'en') AND is_enabled = TRUE");
    foreach ($languageStatement->fetchAll() as $language) {
        $languageIds[$language['code']] = (int) $language['language_id'];
    }
    $assert(isset($languageIds['tr'], $languageIds['en']), 'Turkish and English must be enabled for catalog tests.');

    $topicInsert = $pdo->prepare('INSERT INTO topics (slug, is_active) VALUES (?, TRUE)');
    $topicInsert->execute([$testTopicSlug]);
    $topicId = (int) $pdo->lastInsertId();
    $topicInsert->execute([$secondTopicSlug]);
    $secondTopicId = (int) $pdo->lastInsertId();

    $topicTranslationInsert = $pdo->prepare(
        'INSERT INTO topic_translations (topic_id, language_id, name, description) VALUES (?, ?, ?, ?)'
    );
    foreach ([[$topicId, 'Yalıtılmış Test Konusu'], [$secondTopicId, 'İkinci Test Konusu']] as [$id, $name]) {
        $topicTranslationInsert->execute([$id, $languageIds['tr'], $name, 'Test için oluşturuldu.']);
        $topicTranslationInsert->execute([$id, $languageIds['en'], $name . ' (English)', 'Created for integration tests.']);
    }

    $createConcept = $pdo->prepare(
        "INSERT INTO concepts (slug, difficulty, status) VALUES (?, ?, 'published')"
    );
    $createTranslation = $pdo->prepare(
        'INSERT INTO concept_translations (concept_id, language_id, term, definition) VALUES (?, ?, ?, ?)'
    );
    $createRelation = $pdo->prepare('INSERT INTO concept_topics (concept_id, topic_id) VALUES (?, ?)');

    $createConcept->execute(['catalog-detail-' . $suffix, 2]);
    $primaryConceptId = (int) $pdo->lastInsertId();
    $conceptSlugs['primary'] = 'catalog-detail-' . $suffix;
    $createTranslation->execute([
        $primaryConceptId,
        $languageIds['tr'],
        'test-soyutlama-' . $suffix,
        'Türkçe test açıklaması: önemli özellikleri öne çıkarma yaklaşımı.',
    ]);
    $createTranslation->execute([
        $primaryConceptId,
        $languageIds['en'],
        'test-abstraction-' . $suffix,
        'English test definition describing abstraction and hidden details. <script>alert(1)</script>',
    ]);
    $createRelation->execute([$primaryConceptId, $topicId]);
    $createRelation->execute([$primaryConceptId, $secondTopicId]);

    $createConcept->execute(['catalog-english-only-' . $suffix, 3]);
    $englishOnlyId = (int) $pdo->lastInsertId();
    $conceptSlugs['english_only'] = 'catalog-english-only-' . $suffix;
    $createTranslation->execute([
        $englishOnlyId,
        $languageIds['en'],
        'test-interface-' . $suffix,
        'An English-only interface definition for catalog language tests.',
    ]);

    $createConcept->execute(['catalog-hidden-draft-' . $suffix, 2]);
    $draftId = (int) $pdo->lastInsertId();
    $conceptSlugs['draft'] = 'catalog-hidden-draft-' . $suffix;
    $pdo->prepare("UPDATE concepts SET status = 'draft' WHERE concept_id = ?")->execute([$draftId]);
    $createTranslation->execute([
        $draftId,
        $languageIds['tr'],
        'test-abstraction-draft-' . $suffix,
        'Taslak içerik katalogta gösterilmemelidir.',
    ]);

    $exampleInsert = $pdo->prepare('INSERT INTO examples (concept_id, display_order) VALUES (?, 1)');
    $exampleInsert->execute([$primaryConceptId]);
    $exampleId = (int) $pdo->lastInsertId();
    $exampleTranslationInsert = $pdo->prepare(
        'INSERT INTO example_translations (example_id, language_id, example_text, usage_note) VALUES (?, ?, ?, ?)'
    );
    $exampleTranslationInsert->execute([
        $exampleId,
        $languageIds['tr'],
        'Bu Türkçe test örneği kavramı bağlamında kullanır.',
        'Türkçe kullanım notu.',
    ]);
    $exampleTranslationInsert->execute([
        $exampleId,
        $languageIds['en'],
        'This English test example uses the concept in context.',
        'English usage note.',
    ]);

    $listResponse = app_response_for_request('GET', '/concepts', ['topic' => $testTopicSlug], $pdo);
    $assert($listResponse['status'] === 200, 'The catalog endpoint should return HTTP 200.');
    $assert(str_contains($listResponse['body'], 'test-soyutlama-' . $suffix), 'The Turkish catalog term should be visible.');
    $assert(str_contains($listResponse['body'], 'Yalıtılmış Test Konusu'), 'The catalog should show topic labels.');
    $rootResponse = app_response_for_request('GET', '/', ['topic' => $testTopicSlug], $pdo);
    $assert($rootResponse['status'] === 200 && str_contains($rootResponse['body'], 'test-soyutlama-' . $suffix), 'The root route should render the catalog.');

    $englishSearch = app_get_catalog($pdo, ['q' => 'test-abstraction-' . $suffix]);
    $englishSearchTerms = array_column($englishSearch['catalog'], 'term');
    $assert(in_array('test-soyutlama-' . $suffix, $englishSearchTerms, true), 'Searching the English translation should return the Turkish catalog card.');
    $assert(!in_array('test-interface-' . $suffix, $englishSearchTerms, true), 'A concept without a Turkish translation should not appear in the default catalog.');

    $explain = $pdo->prepare(
        'EXPLAIN SELECT concept_id
         FROM concept_translations
         WHERE MATCH(term, definition) AGAINST (? IN NATURAL LANGUAGE MODE)'
    );
    $explain->execute(['test-abstraction']);
    $searchPlan = $explain->fetch();
    $assert(
        ($searchPlan['key'] ?? null) === 'ft_concept_translations_term_definition',
        'The MySQL FULLTEXT index should serve term and definition searches.'
    );

    $turkishSearch = app_get_catalog($pdo, ['q' => 'test-soyutlama-' . $suffix]);
    $assert(in_array('test-soyutlama-' . $suffix, array_column($turkishSearch['catalog'], 'term'), true), 'Searching the Turkish term should return the concept.');

    $englishCatalog = app_get_catalog($pdo, ['language' => 'en', 'q' => 'test-interface-' . $suffix]);
    $assert(in_array('test-interface-' . $suffix, array_column($englishCatalog['catalog'], 'term'), true), 'English-only content should appear when English is selected.');

    $filtered = app_get_catalog($pdo, [
        'q' => 'test-abstraction-' . $suffix,
        'topic' => $testTopicSlug,
        'difficulty' => '2',
    ]);
    $assert(count($filtered['catalog']) === 1, 'Topic and difficulty filters should return one distinct concept.');
    $assert($filtered['catalog'][0]['slug'] === $conceptSlugs['primary'], 'Combined filters should return the expected concept.');
    $assert(count($filtered['catalog'][0]['topics']) === 2, 'A concept with multiple topics should show both topic labels.');

    $injectionSearch = app_get_catalog($pdo, ['q' => "' OR 1=1 --"]);
    $assert(!in_array($conceptSlugs['draft'], array_column($injectionSearch['catalog'], 'slug'), true), 'Search input must not bypass published-content filtering.');

    $englishDetail = app_get_concept_detail($pdo, $conceptSlugs['primary']);
    $assert($englishDetail !== null, 'A published concept should have a detail record.');
    $assert(count($englishDetail['translations']) === 2, 'The detail should contain all enabled language translations.');
    $assert(count($englishDetail['topics']) === 4, 'The detail should contain both topics in both enabled languages.');
    $assert(count($englishDetail['examples']) === 2, 'The detail should contain both example translations.');
    $assert($englishDetail['examples'][0]['usage_note'] !== null, 'The detail should include example usage notes.');

    $detailResponse = app_response_for_request('GET', '/concepts/' . $conceptSlugs['primary'], [], $pdo);
    $assert($detailResponse['status'] === 200, 'A published concept detail should return HTTP 200.');
    $assert(str_contains($detailResponse['body'], 'Karşılıklar ve açıklamalar'), 'The detail page should show the translation section.');
    $assert(str_contains($detailResponse['body'], 'This English test example uses the concept in context.'), 'The detail should render translated examples.');
    $assert(str_contains($detailResponse['body'], '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Database content must be escaped before rendering.');

    $notFoundResponse = app_response_for_request('GET', '/concepts/' . $conceptSlugs['draft'], [], $pdo);
    $assert($notFoundResponse['status'] === 404, 'Draft concepts must return HTTP 404.');
    $malformedResponse = app_response_for_request('GET', "/concepts/unknown%27%20OR%201=1--", [], $pdo);
    $assert($malformedResponse['status'] === 404, 'Malformed slugs must return HTTP 404 without reaching SQL.');

    $paginationSlugs = [];
    for ($index = 1; $index <= 13; $index++) {
        $slug = sprintf('catalog-page-%s-%02d', $suffix, $index);
        $createConcept->execute([$slug, 1]);
        $conceptId = (int) $pdo->lastInsertId();
        $createTranslation->execute([
            $conceptId,
            $languageIds['tr'],
            sprintf('sayfalama-deneme-%s-%02d', $suffix, $index),
            'Sayfalama entegrasyon testi kavramı.',
        ]);
        $paginationSlugs[] = $slug;
    }
    $firstPage = app_get_catalog($pdo, ['q' => 'sayfalama-deneme-' . $suffix]);
    $secondPage = app_get_catalog($pdo, ['q' => 'sayfalama-deneme-' . $suffix, 'page' => '2']);
    $assert(count($firstPage['catalog']) === 12, 'The catalog should show 12 concepts on its first page.');
    $assert($firstPage['total'] === 13 && $firstPage['page_count'] === 2, 'Pagination should report the full result count.');
    $assert(count($secondPage['catalog']) === 1 && $secondPage['filters']['page'] === 2, 'The second page should contain the remaining concept.');

    fwrite(STDOUT, "Catalog and concept detail integration checks passed.\n");
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
