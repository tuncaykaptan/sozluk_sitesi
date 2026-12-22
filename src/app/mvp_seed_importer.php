<?php

declare(strict_types=1);

require_once __DIR__ . '/quizzes.php';

/** @return array<string, mixed> */
function app_load_mvp_seed(string $path): array
{
    $json = file_get_contents($path);
    if ($json === false) {
        throw new RuntimeException('Seed JSON dosyası okunamadı.');
    }
    $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data)) {
        throw new InvalidArgumentException('Seed dosyasının kök değeri JSON nesnesi olmalı.');
    }
    app_validate_mvp_seed($data);
    return $data;
}

/** @param array<string, mixed> $data */
function app_validate_mvp_seed(array $data): void
{
    foreach (['topics', 'concepts', 'quizzes'] as $key) {
        if (!isset($data[$key]) || !is_array($data[$key]) || !array_is_list($data[$key])) {
            throw new InvalidArgumentException("Seed içinde '{$key}' listesi gerekli.");
        }
    }
    if ($data['topics'] === [] || $data['concepts'] === [] || $data['quizzes'] === []) {
        throw new InvalidArgumentException('Seed en az bir konu, kavram ve quiz içermeli.');
    }

    $topicSlugs = [];
    foreach ($data['topics'] as $topic) {
        if (!is_array($topic)) {
            throw new InvalidArgumentException('Konu kaydı geçersiz.');
        }
        $slug = app_mvp_seed_slug($topic['slug'] ?? null, 'Konu slug');
        $topicSlugs[] = $slug;
        app_mvp_seed_translations($topic['translations'] ?? null, ['tr', 'en'], 'Konu çevirileri');
        foreach ($topic['translations'] as $translation) {
            app_mvp_seed_text($translation['name'] ?? null, 'Konu adı', 120);
            app_mvp_seed_text($translation['description'] ?? null, 'Konu açıklaması', 500);
        }
    }
    app_mvp_seed_unique($topicSlugs, 'Konu slug değerleri tekrarlanamaz.');

    $conceptSlugs = [];
    foreach ($data['concepts'] as $concept) {
        if (!is_array($concept)) {
            throw new InvalidArgumentException('Kavram kaydı geçersiz.');
        }
        $slug = app_mvp_seed_slug($concept['slug'] ?? null, 'Kavram slug');
        $conceptSlugs[] = $slug;
        app_mvp_seed_int($concept['difficulty'] ?? null, 1, 3, 'Kavram zorluğu');
        if (!in_array($concept['status'] ?? null, ['draft', 'published', 'archived'], true)) {
            throw new InvalidArgumentException('Kavram durumu draft, published veya archived olmalı.');
        }
        if (!isset($concept['topic_slugs']) || !is_array($concept['topic_slugs']) || !array_is_list($concept['topic_slugs']) || $concept['topic_slugs'] === []) {
            throw new InvalidArgumentException('Her kavram en az bir konu slug değerine bağlanmalı.');
        }
        foreach ($concept['topic_slugs'] as $topicSlug) {
            app_mvp_seed_slug($topicSlug, 'Kavram konu slug');
        }
        app_mvp_seed_unique($concept['topic_slugs'], 'Bir kavramda aynı konu iki kez seçilemez.');
        $requiredLanguages = $concept['status'] === 'published' ? ['tr', 'en'] : [];
        app_mvp_seed_translations($concept['translations'] ?? null, $requiredLanguages, 'Kavram çevirileri');
        foreach ($concept['translations'] as $translation) {
            app_mvp_seed_text($translation['term'] ?? null, 'Kavram terimi', 180);
            app_mvp_seed_text($translation['definition'] ?? null, 'Kavram açıklaması', 10000);
        }
        $examples = $concept['examples'] ?? [];
        if (!is_array($examples) || !array_is_list($examples)) {
            throw new InvalidArgumentException('Kullanım örnekleri liste olmalı.');
        }
        if ($concept['status'] === 'published' && $examples === []) {
            throw new InvalidArgumentException('Yayımlanmış kavramlarda en az bir kullanım örneği gerekli.');
        }
        foreach ($examples as $example) {
            if (!is_array($example)) {
                throw new InvalidArgumentException('Kullanım örneği kaydı geçersiz.');
            }
            app_mvp_seed_translations($example['translations'] ?? null, ['tr', 'en'], 'Örnek çevirileri');
            foreach ($example['translations'] as $translation) {
                app_mvp_seed_text($translation['text'] ?? null, 'Örnek metni', 10000);
                app_mvp_seed_text($translation['usage_note'] ?? null, 'Örnek kullanım notu', 500);
            }
        }
    }
    app_mvp_seed_unique($conceptSlugs, 'Kavram slug değerleri tekrarlanamaz.');

    $quizSlugs = [];
    foreach ($data['quizzes'] as $quiz) {
        if (!is_array($quiz)) {
            throw new InvalidArgumentException('Quiz kaydı geçersiz.');
        }
        $quizSlugs[] = app_mvp_seed_slug($quiz['slug'] ?? null, 'Quiz slug');
        app_mvp_seed_int($quiz['difficulty'] ?? null, 1, 3, 'Quiz zorluğu');
        if (!is_bool($quiz['active'] ?? null)) {
            throw new InvalidArgumentException('Quiz active alanı true veya false olmalı.');
        }
        app_mvp_seed_translations($quiz['translations'] ?? null, ['tr', 'en'], 'Quiz çevirileri');
        foreach ($quiz['translations'] as $translation) {
            app_mvp_seed_text($translation['title'] ?? null, 'Quiz başlığı', 180);
            app_mvp_seed_text($translation['description'] ?? null, 'Quiz açıklaması', 10000);
        }
        if (!isset($quiz['questions']) || !is_array($quiz['questions']) || !array_is_list($quiz['questions']) || $quiz['questions'] === []) {
            throw new InvalidArgumentException('Quiz en az bir soru içermeli.');
        }
        $questionPositions = [];
        foreach ($quiz['questions'] as $question) {
            if (!is_array($question)) {
                throw new InvalidArgumentException('Quiz soru kaydı geçersiz.');
            }
            $position = app_mvp_seed_int($question['position'] ?? null, 1, 65535, 'Soru sırası');
            $questionPositions[] = $position;
            app_mvp_seed_int($question['points'] ?? null, 1, 10, 'Soru puanı');
            app_mvp_seed_slug($question['concept_slug'] ?? null, 'Soru kavram slug');
            app_mvp_seed_translations($question['translations'] ?? null, ['tr', 'en'], 'Soru çevirileri');
            foreach ($question['translations'] as $translation) {
                app_mvp_seed_text($translation['prompt'] ?? null, 'Soru metni', 10000);
                app_mvp_seed_text($translation['explanation'] ?? null, 'Yanıt açıklaması', 10000);
            }
            if (!isset($question['choices']) || !is_array($question['choices']) || !array_is_list($question['choices']) || count($question['choices']) < 2 || count($question['choices']) > 6) {
                throw new InvalidArgumentException('Her soruda 2 ile 6 arasında şık olmalı.');
            }
            $choicePositions = [];
            foreach ($question['choices'] as $choice) {
                if (!is_array($choice)) {
                    throw new InvalidArgumentException('Şık kaydı geçersiz.');
                }
                $choicePositions[] = app_mvp_seed_int($choice['position'] ?? null, 1, 255, 'Şık sırası');
                $choiceTranslations = $choice['translations'] ?? null;
                if (!is_array($choiceTranslations) || !isset($choiceTranslations['tr'], $choiceTranslations['en'])) {
                    throw new InvalidArgumentException('Şıkların Türkçe ve İngilizce çevirileri gerekli.');
                }
                foreach ($choiceTranslations as $code => $text) {
                    if (!in_array($code, ['tr', 'en'], true)) {
                        throw new InvalidArgumentException('Şık çevirileri yalnızca tr/en içerebilir.');
                    }
                    app_mvp_seed_text($text, 'Şık metni', 500);
                }
            }
            sort($choicePositions);
            if ($choicePositions !== range(1, count($choicePositions))) {
                throw new InvalidArgumentException('Şık sıraları 1’den başlayıp kesintisiz ilerlemeli.');
            }
            $correctPosition = app_mvp_seed_int($question['correct_position'] ?? null, 1, count($choicePositions), 'Doğru şık sırası');
            if (!in_array($correctPosition, $choicePositions, true)) {
                throw new InvalidArgumentException('Doğru şık sırası mevcut şıklardan biri olmalı.');
            }
        }
        sort($questionPositions);
        if ($questionPositions !== range(1, count($questionPositions))) {
            throw new InvalidArgumentException('Soru sıraları 1’den başlayıp kesintisiz ilerlemeli.');
        }
    }
    app_mvp_seed_unique($quizSlugs, 'Quiz slug değerleri tekrarlanamaz.');
}

/** @param array<string, mixed> $data
 * @return array{topics: int, concepts: int, quizzes: int, questions: int}
 */
function app_import_mvp_seed(PDO $pdo, array $data): array
{
    app_validate_mvp_seed($data);
    $languageIds = $pdo->query('SELECT code, language_id FROM languages WHERE is_enabled = TRUE')
        ->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!isset($languageIds['tr'], $languageIds['en'])) {
        throw new RuntimeException('MVP seed için Türkçe ve İngilizce dilleri etkin olmalı.');
    }

    $topicIds = [];
    $conceptIds = [];
    $questionTotal = 0;
    $pdo->beginTransaction();
    try {
        $topicUpsert = $pdo->prepare('INSERT INTO topics (slug, is_active) VALUES (?, TRUE) ON DUPLICATE KEY UPDATE is_active = TRUE');
        $topicFind = $pdo->prepare('SELECT topic_id FROM topics WHERE slug = ?');
        $topicTranslation = $pdo->prepare('INSERT INTO topic_translations (topic_id, language_id, name, description) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description)');
        foreach ($data['topics'] as $topic) {
            $topicUpsert->execute([$topic['slug']]);
            $topicFind->execute([$topic['slug']]);
            $topicId = (int) $topicFind->fetchColumn();
            $topicIds[$topic['slug']] = $topicId;
            foreach ($topic['translations'] as $code => $translation) {
                $topicTranslation->execute([$topicId, (int) $languageIds[$code], $translation['name'], $translation['description']]);
            }
        }

        $conceptUpsert = $pdo->prepare('INSERT INTO concepts (slug, difficulty, status) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE difficulty = VALUES(difficulty), status = VALUES(status)');
        $conceptFind = $pdo->prepare('SELECT concept_id FROM concepts WHERE slug = ?');
        $conceptTranslation = $pdo->prepare('INSERT INTO concept_translations (concept_id, language_id, term, definition) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE term = VALUES(term), definition = VALUES(definition)');
        $topicRelation = $pdo->prepare('INSERT IGNORE INTO concept_topics (concept_id, topic_id) VALUES (?, ?)');
        $exampleUpsert = $pdo->prepare('INSERT INTO examples (concept_id, display_order, is_active) VALUES (?, ?, TRUE) ON DUPLICATE KEY UPDATE is_active = TRUE');
        $exampleFind = $pdo->prepare('SELECT example_id FROM examples WHERE concept_id = ? AND display_order = ?');
        $exampleTranslation = $pdo->prepare('INSERT INTO example_translations (example_id, language_id, example_text, usage_note) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE example_text = VALUES(example_text), usage_note = VALUES(usage_note)');
        foreach ($data['concepts'] as $concept) {
            foreach ($concept['topic_slugs'] as $topicSlug) {
                if (!isset($topicIds[$topicSlug])) {
                    $topicFind->execute([$topicSlug]);
                    $existingTopicId = $topicFind->fetchColumn();
                    if ($existingTopicId === false) {
                        throw new InvalidArgumentException('Bulunamayan konu slug: ' . $topicSlug);
                    }
                    $topicIds[$topicSlug] = (int) $existingTopicId;
                }
            }
            $conceptUpsert->execute([$concept['slug'], $concept['difficulty'], $concept['status']]);
            $conceptFind->execute([$concept['slug']]);
            $conceptId = (int) $conceptFind->fetchColumn();
            $conceptIds[$concept['slug']] = $conceptId;
            foreach ($concept['translations'] as $code => $translation) {
                $conceptTranslation->execute([$conceptId, (int) $languageIds[$code], $translation['term'], $translation['definition']]);
            }
            foreach ($concept['topic_slugs'] as $topicSlug) {
                $topicRelation->execute([$conceptId, $topicIds[$topicSlug]]);
            }
            foreach ($concept['examples'] ?? [] as $index => $example) {
                $displayOrder = $index + 1;
                $exampleUpsert->execute([$conceptId, $displayOrder]);
                $exampleFind->execute([$conceptId, $displayOrder]);
                $exampleId = (int) $exampleFind->fetchColumn();
                foreach ($example['translations'] as $code => $translation) {
                    $exampleTranslation->execute([$exampleId, (int) $languageIds[$code], $translation['text'], $translation['usage_note']]);
                }
            }
        }

        $conceptLookup = $pdo->prepare('SELECT concept_id, status FROM concepts WHERE slug = ?');
        foreach ($data['quizzes'] as $quiz) {
            $quizLookup = $pdo->prepare('SELECT quiz_id FROM quizzes WHERE slug = ?');
            $quizLookup->execute([$quiz['slug']]);
            $existingQuizId = $quizLookup->fetchColumn();
            if ($existingQuizId !== false) {
                $attemptLookup = $pdo->prepare('SELECT COUNT(*) FROM vw_quiz_attempt_history WHERE quiz_id = ?');
                $attemptLookup->execute([(int) $existingQuizId]);
                if ((int) $attemptLookup->fetchColumn() > 0) {
                    throw new RuntimeException('Deneme geçmişi olan quiz seed ile güncellenemez; yönetim panelini kullan.');
                }
            }
            $pdo->prepare('INSERT INTO quizzes (slug, difficulty, is_active) VALUES (?, ?, FALSE) ON DUPLICATE KEY UPDATE difficulty = VALUES(difficulty), is_active = FALSE')->execute([$quiz['slug'], $quiz['difficulty']]);
            $quizLookup->execute([$quiz['slug']]);
            $quizId = (int) $quizLookup->fetchColumn();
            $quizTranslation = $pdo->prepare('INSERT INTO quiz_translations (quiz_id, language_id, title, description) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description)');
            foreach ($quiz['translations'] as $code => $translation) {
                $quizTranslation->execute([$quizId, (int) $languageIds[$code], $translation['title'], $translation['description']]);
            }

            $maxPosition = count($quiz['questions']);
            foreach ($quiz['questions'] as $question) {
                $conceptLookup->execute([$question['concept_slug']]);
                $concept = $conceptLookup->fetch();
                if ($concept === false || $concept['status'] !== 'published') {
                    throw new InvalidArgumentException('Quiz sorusu yayımlanmış kavrama bağlanmalı: ' . $question['concept_slug']);
                }
                $questionUpsert = $pdo->prepare('INSERT INTO quiz_questions (quiz_id, concept_id, position, points, is_active) VALUES (?, ?, ?, ?, TRUE) ON DUPLICATE KEY UPDATE concept_id = VALUES(concept_id), points = VALUES(points), is_active = TRUE');
                $questionUpsert->execute([$quizId, (int) $concept['concept_id'], $question['position'], $question['points']]);
                $questionFind = $pdo->prepare('SELECT question_id FROM quiz_questions WHERE quiz_id = ? AND position = ?');
                $questionFind->execute([$quizId, $question['position']]);
                $questionId = (int) $questionFind->fetchColumn();
                $questionTranslation = $pdo->prepare('INSERT INTO question_translations (question_id, language_id, prompt, explanation) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE prompt = VALUES(prompt), explanation = VALUES(explanation)');
                foreach ($question['translations'] as $code => $translation) {
                    $questionTranslation->execute([$questionId, (int) $languageIds[$code], $translation['prompt'], $translation['explanation']]);
                }

                $existingChoiceCount = $pdo->prepare('SELECT COUNT(*) FROM question_choices WHERE question_id = ?');
                $existingChoiceCount->execute([$questionId]);
                if ((int) $existingChoiceCount->fetchColumn() > count($question['choices'])) {
                    throw new RuntimeException('Seed ile şık sayısı azaltılamaz; quiz içeriğini yönetim panelinden güncelle.');
                }
                $pdo->prepare('UPDATE question_choices SET is_correct = FALSE WHERE question_id = ?')->execute([$questionId]);
                $choiceUpsert = $pdo->prepare('INSERT INTO question_choices (question_id, position, is_correct) VALUES (?, ?, FALSE) ON DUPLICATE KEY UPDATE is_correct = FALSE');
                $choiceFind = $pdo->prepare('SELECT choice_id FROM question_choices WHERE question_id = ? AND position = ?');
                $choiceTranslation = $pdo->prepare('INSERT INTO choice_translations (choice_id, language_id, choice_text) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE choice_text = VALUES(choice_text)');
                foreach ($question['choices'] as $choice) {
                    $choiceUpsert->execute([$questionId, $choice['position']]);
                    $choiceFind->execute([$questionId, $choice['position']]);
                    $choiceId = (int) $choiceFind->fetchColumn();
                    foreach ($choice['translations'] as $code => $text) {
                        $choiceTranslation->execute([$choiceId, (int) $languageIds[$code], $text]);
                    }
                    if ($choice['position'] === $question['correct_position']) {
                        $pdo->prepare('UPDATE question_choices SET is_correct = TRUE WHERE choice_id = ?')->execute([$choiceId]);
                    }
                }
                $correctCount = $pdo->prepare('SELECT COUNT(*) FROM question_choices WHERE question_id = ? AND is_correct = TRUE');
                $correctCount->execute([$questionId]);
                if ((int) $correctCount->fetchColumn() !== 1) {
                    throw new RuntimeException('Her quiz sorusunda tam bir doğru şık bulunmalı.');
                }
                $questionTotal++;
            }
            $pdo->prepare('UPDATE quiz_questions SET is_active = FALSE WHERE quiz_id = ? AND position > ?')->execute([$quizId, $maxPosition]);

            $activeQuestionCount = $pdo->prepare('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ? AND is_active = TRUE');
            $activeQuestionCount->execute([$quizId]);
            $activeCount = (int) $activeQuestionCount->fetchColumn();
            foreach ($quiz['translations'] as $code => $_translation) {
                if (!app_quiz_language_is_complete($pdo, $quizId, (int) $languageIds[$code], $activeCount)) {
                    throw new InvalidArgumentException('Quiz çevirileri eksik: ' . $quiz['slug'] . ' (' . $code . ').');
                }
            }
            $pdo->prepare('UPDATE quizzes SET is_active = ? WHERE quiz_id = ?')->execute([$quiz['active'] ? 1 : 0, $quizId]);
        }

        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }

    return [
        'topics' => count($data['topics']),
        'concepts' => count($data['concepts']),
        'quizzes' => count($data['quizzes']),
        'questions' => $questionTotal,
    ];
}

/** @param mixed $value */
function app_mvp_seed_slug(mixed $value, string $label): string
{
    if (!is_string($value) || strlen($value) > 180 || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value) !== 1) {
        throw new InvalidArgumentException($label . ' küçük ASCII harf, sayı ve tire içermeli.');
    }
    return $value;
}

/** @param mixed $value */
function app_mvp_seed_int(mixed $value, int $minimum, int $maximum, string $label): int
{
    if (!is_int($value) || $value < $minimum || $value > $maximum) {
        throw new InvalidArgumentException($label . ' sayısal sınırları aşmamalı.');
    }
    return $value;
}

/** @param mixed $value */
function app_mvp_seed_text(mixed $value, string $label, int $maximum): string
{
    $length = is_string($value) ? preg_match_all('/./us', $value) : false;
    if (!is_string($value) || trim($value) === '' || $length === false || $length > $maximum || preg_match('/[\p{Cc}]/u', $value) === 1) {
        throw new InvalidArgumentException($label . ' alanı boş veya geçersiz.');
    }
    return $value;
}

/** @param mixed $translations @param list<string> $requiredCodes */
function app_mvp_seed_translations(mixed $translations, array $requiredCodes, string $label): void
{
    if (!is_array($translations) || $translations === []) {
        throw new InvalidArgumentException($label . ' en az bir dil içermeli.');
    }
    foreach ($translations as $code => $translation) {
        if (!in_array($code, ['tr', 'en'], true) || !is_array($translation)) {
            throw new InvalidArgumentException($label . ' yalnızca tr/en ve uygun alanlar içermeli.');
        }
    }
    foreach ($requiredCodes as $code) {
        if (!array_key_exists($code, $translations)) {
            throw new InvalidArgumentException($label . " içinde '{$code}' çevirisi gerekli.");
        }
    }
}

/** @param list<mixed> $values */
function app_mvp_seed_unique(array $values, string $message): void
{
    if (count(array_unique($values, SORT_REGULAR)) !== count($values)) {
        throw new InvalidArgumentException($message);
    }
}
