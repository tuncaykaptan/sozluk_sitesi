<?php

declare(strict_types=1);

/** @return array{languages: list<array{code: string, native_name: string}>, language: string, difficulty: int|null, quizzes: list<array<string, mixed>>} */
function app_get_quiz_catalog(PDO $pdo, array $query): array
{
    $languages = $pdo->query(
        'SELECT language_id, code, native_name FROM languages WHERE is_enabled = TRUE ORDER BY language_id'
    )->fetchAll();
    $languageCode = app_scalar_query_value($query['language'] ?? 'tr');
    $language = null;
    foreach ($languages as $availableLanguage) {
        if ($availableLanguage['code'] === $languageCode) {
            $language = $availableLanguage;
            break;
        }
    }
    if ($language === null) {
        foreach ($languages as $availableLanguage) {
            if ($availableLanguage['code'] === 'tr') {
                $language = $availableLanguage;
                break;
            }
        }
        $language ??= $languages[0] ?? null;
    }
    if ($language === null) {
        return ['languages' => [], 'language' => '', 'difficulty' => null, 'quizzes' => []];
    }

    $difficultyValue = app_scalar_query_value($query['difficulty'] ?? '');
    $difficulty = in_array($difficultyValue, ['1', '2', '3'], true) ? (int) $difficultyValue : null;
    $sql = 'SELECT quiz_id, slug, difficulty, language_id, title, description, question_count
            FROM vw_quiz_catalog WHERE language_id = :language_id';
    if ($difficulty !== null) {
        $sql .= ' AND difficulty = :difficulty';
    }
    $sql .= ' ORDER BY title, quiz_id';
    $statement = $pdo->prepare($sql);
    $statement->bindValue(':language_id', (int) $language['language_id'], PDO::PARAM_INT);
    if ($difficulty !== null) {
        $statement->bindValue(':difficulty', $difficulty, PDO::PARAM_INT);
    }
    $statement->execute();
    $quizzes = $statement->fetchAll();
    foreach ($quizzes as &$quiz) {
        $quiz['quiz_id'] = (int) $quiz['quiz_id'];
        $quiz['difficulty'] = (int) $quiz['difficulty'];
        $quiz['question_count'] = (int) $quiz['question_count'];
    }
    unset($quiz);

    return [
        'languages' => array_map(
            static fn (array $item): array => [
                'code' => (string) $item['code'],
                'native_name' => (string) $item['native_name'],
            ],
            $languages,
        ),
        'language' => (string) $language['code'],
        'difficulty' => $difficulty,
        'quizzes' => $quizzes,
    ];
}

/** @return array<string, mixed>|null */
function app_get_user_quiz_attempt(PDO $pdo, int $userId, int $attemptId): ?array
{
    $statement = $pdo->prepare(
        'SELECT attempt_id, user_id, quiz_id, language_id, quiz_title, status,
                correct_count, total_count, score_percent, started_at, completed_at
         FROM vw_quiz_attempt_history
         WHERE user_id = :user_id AND attempt_id = :attempt_id
         LIMIT 1'
    );
    $statement->execute(['user_id' => $userId, 'attempt_id' => $attemptId]);
    $attempt = $statement->fetch();
    if ($attempt === false) {
        return null;
    }
    $attempt['attempt_id'] = (int) $attempt['attempt_id'];
    $attempt['quiz_id'] = (int) $attempt['quiz_id'];
    $attempt['language_id'] = (int) $attempt['language_id'];

    return $attempt;
}

/** @return list<array{question_id: int, position: int, prompt: string, choices: list<array{choice_id: int, text: string}>}> */
function app_get_quiz_questions(PDO $pdo, int $quizId, int $languageId): array
{
    $statement = $pdo->prepare(
        'SELECT choice.question_id, question.position AS question_position, choice.prompt,
                choice.choice_id, choice.position AS choice_position, choice.choice_text
         FROM vw_quiz_choices choice
         JOIN quiz_questions question
           ON question.quiz_id = choice.quiz_id AND question.question_id = choice.question_id
         WHERE choice.quiz_id = :quiz_id AND choice.language_id = :language_id
         ORDER BY question.position, choice.position'
    );
    $statement->execute(['quiz_id' => $quizId, 'language_id' => $languageId]);
    $questions = [];
    foreach ($statement->fetchAll() as $row) {
        $questionId = (int) $row['question_id'];
        if (!isset($questions[$questionId])) {
            $questions[$questionId] = [
                'question_id' => $questionId,
                'position' => (int) $row['question_position'],
                'prompt' => (string) $row['prompt'],
                'choices' => [],
            ];
        }
        $questions[$questionId]['choices'][] = [
            'choice_id' => (int) $row['choice_id'],
            'text' => (string) $row['choice_text'],
        ];
    }

    return array_values($questions);
}

function app_quiz_language_is_complete(PDO $pdo, int $quizId, int $languageId, int $activeQuestionCount): bool
{
    if ($activeQuestionCount < 1) {
        return false;
    }

    $choiceCount = $pdo->prepare(
        'SELECT COUNT(*)
         FROM question_choices choice
         JOIN quiz_questions question ON question.question_id = choice.question_id
         WHERE question.quiz_id = :quiz_id AND question.is_active = TRUE'
    );
    $choiceCount->execute(['quiz_id' => $quizId]);
    $totalChoices = (int) $choiceCount->fetchColumn();

    $localizedCount = $pdo->prepare(
        'SELECT COUNT(*) FROM vw_quiz_choices
         WHERE quiz_id = :quiz_id AND language_id = :language_id'
    );
    $localizedCount->execute(['quiz_id' => $quizId, 'language_id' => $languageId]);
    $translatedChoices = (int) $localizedCount->fetchColumn();

    $localizedQuestions = $pdo->prepare(
        'SELECT COUNT(DISTINCT question_id) FROM vw_quiz_choices
         WHERE quiz_id = :quiz_id AND language_id = :language_id'
    );
    $localizedQuestions->execute(['quiz_id' => $quizId, 'language_id' => $languageId]);

    return $totalChoices > 0
        && $translatedChoices === $totalChoices
        && (int) $localizedQuestions->fetchColumn() === $activeQuestionCount;
}

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_handle_quiz_start(PDO $pdo, int $quizId, array $post): array
{
    $user = app_current_user();
    if ($user === null) {
        return app_redirect('/auth/login');
    }
    if (!app_has_valid_csrf_token($post)) {
        return app_quiz_error_page('İstek doğrulanamadı.', 400);
    }

    $languageCode = app_scalar_post_value($post['language'] ?? '');
    $quizStatement = $pdo->prepare(
        'SELECT quiz.quiz_id, quiz.language_id, quiz.question_count
         FROM vw_quiz_catalog quiz
         JOIN languages language ON language.language_id = quiz.language_id
         WHERE quiz.quiz_id = :quiz_id AND language.code = :language_code AND language.is_enabled = TRUE
         LIMIT 1'
    );
    $quizStatement->execute(['quiz_id' => $quizId, 'language_code' => $languageCode]);
    $quiz = $quizStatement->fetch();
    if ($quiz === false) {
        return app_quiz_error_page('Bu test seçilen dilde kullanılamıyor.', 404);
    }

    $languageId = (int) $quiz['language_id'];
    $questionCount = (int) $quiz['question_count'];
    if (!app_quiz_language_is_complete($pdo, $quizId, $languageId, $questionCount)) {
        return app_quiz_error_page('Bu test henüz bu dilde çözülebilecek durumda değil.', 422);
    }

    $insert = $pdo->prepare(
        "INSERT INTO quiz_attempts (user_id, quiz_id, language_id, status)
         VALUES (:user_id, :quiz_id, :language_id, 'in_progress')"
    );
    $insert->execute([
        'user_id' => $user['user_id'],
        'quiz_id' => $quizId,
        'language_id' => $languageId,
    ]);
    $attemptId = (int) $pdo->lastInsertId();

    return app_redirect('/attempts/' . $attemptId);
}

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_handle_quiz_answer(PDO $pdo, int $attemptId, array $post): array
{
    $user = app_current_user();
    if ($user === null) {
        return app_redirect('/auth/login');
    }
    if (!app_has_valid_csrf_token($post)) {
        return app_quiz_error_page('İstek doğrulanamadı.', 400);
    }

    $attempt = app_get_user_quiz_attempt($pdo, $user['user_id'], $attemptId);
    if ($attempt === null) {
        return app_quiz_error_page('Test denemesi bulunamadı.', 404);
    }
    if ($attempt['status'] !== 'in_progress') {
        return app_quiz_error_page('Tamamlanan testin yanıtları değiştirilemez.', 409);
    }

    $questionId = filter_var($post['question_id'] ?? null, FILTER_VALIDATE_INT);
    $choiceId = filter_var($post['choice_id'] ?? null, FILTER_VALIDATE_INT);
    if ($questionId === false || $questionId < 1 || $choiceId === false || $choiceId < 1) {
        return app_render_quiz_attempt($pdo, $attempt, 'Bir yanıt seçip yeniden dene.', 422);
    }

    $choiceCheck = $pdo->prepare(
        'SELECT 1 FROM vw_quiz_choices
         WHERE quiz_id = :quiz_id AND language_id = :language_id
           AND question_id = :question_id AND choice_id = :choice_id
         LIMIT 1'
    );
    $choiceCheck->execute([
        'quiz_id' => $attempt['quiz_id'],
        'language_id' => $attempt['language_id'],
        'question_id' => $questionId,
        'choice_id' => $choiceId,
    ]);
    if ($choiceCheck->fetchColumn() === false) {
        return app_render_quiz_attempt($pdo, $attempt, 'Bu yanıt seçilen soruya ait değil.', 422);
    }

    try {
        $save = $pdo->prepare('CALL sp_save_attempt_answer(?, ?, ?, ?)');
        $save->execute([$attemptId, $user['user_id'], $questionId, $choiceId]);
        $save->closeCursor();
    } catch (PDOException $error) {
        if (($error->errorInfo[0] ?? '') === '45000') {
            return app_quiz_error_page('Bu test denemesi artık yanıt kabul etmiyor.', 409);
        }
        throw $error;
    }

    return app_redirect('/attempts/' . $attemptId . '?status=answered');
}

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_handle_quiz_submit(PDO $pdo, int $attemptId, array $post): array
{
    $user = app_current_user();
    if ($user === null) {
        return app_redirect('/auth/login');
    }
    if (!app_has_valid_csrf_token($post)) {
        return app_quiz_error_page('İstek doğrulanamadı.', 400);
    }
    $attempt = app_get_user_quiz_attempt($pdo, $user['user_id'], $attemptId);
    if ($attempt === null) {
        return app_quiz_error_page('Test denemesi bulunamadı.', 404);
    }
    if ($attempt['status'] !== 'in_progress') {
        return app_quiz_error_page('Bu test zaten tamamlandı.', 409);
    }

    try {
        $finish = $pdo->prepare('CALL sp_finalize_quiz_attempt(?, ?)');
        $finish->execute([$attemptId, $user['user_id']]);
        $finish->closeCursor();
    } catch (PDOException $error) {
        if (($error->errorInfo[0] ?? '') === '45000') {
            return app_quiz_error_page('Bu test denemesi artık tamamlanamaz.', 409);
        }
        throw $error;
    }

    return app_redirect('/attempts/' . $attemptId . '/result');
}

/** @param array<string, mixed> $attempt
 * @return array{status: int, content_type: string, body: string, headers?: array<string, string>}
 */
function app_render_quiz_attempt(PDO $pdo, array $attempt, string $error = '', int $status = 200, string $notice = ''): array
{
    $questions = app_get_quiz_questions($pdo, $attempt['quiz_id'], $attempt['language_id']);
    if ($questions === []) {
        return app_quiz_error_page('Bu test için gösterilebilir soru bulunamadı.', 409);
    }

    $content = '<main class="page-shell quiz-shell"><a class="back-link" href="/quizzes">'
        . '<span aria-hidden="true">←</span> Testlere dön</a><section class="quiz-heading">'
        . '<p class="eyebrow">TEST ÇÖZÜLÜYOR</p><h1>' . app_html_escape($attempt['quiz_title']) . '</h1>'
        . '<p>' . count($questions) . ' soru</p></section>';
    if ($notice !== '') {
        $content .= '<div class="auth-success" role="status">' . app_html_escape($notice) . '</div>';
    }
    if ($error !== '') {
        $content .= '<div class="auth-errors" role="alert">' . app_html_escape($error) . '</div>';
    }

    foreach ($questions as $question) {
        $content .= '<section class="quiz-question"><p class="eyebrow">SORU ' . $question['position'] . '</p>'
            . '<h2>' . app_html_escape($question['prompt']) . '</h2>'
            . '<form class="quiz-answer-form" action="/attempts/' . $attempt['attempt_id'] . '/answers" method="post">'
            . '<input type="hidden" name="_csrf_token" value="' . app_html_escape(app_csrf_token()) . '">'
            . '<input type="hidden" name="question_id" value="' . $question['question_id'] . '">';
        foreach ($question['choices'] as $choice) {
            $content .= '<label class="quiz-choice"><input type="radio" name="choice_id" value="'
                . $choice['choice_id'] . '" required><span>' . app_html_escape($choice['text']) . '</span></label>';
        }
        $content .= '<button class="auth-submit" type="submit">Yanıtı kaydet</button></form></section>';
    }

    $content .= '<form class="quiz-submit-form" action="/attempts/' . $attempt['attempt_id'] . '/submit" method="post">'
        . '<input type="hidden" name="_csrf_token" value="' . app_html_escape(app_csrf_token()) . '">'
        . '<button class="auth-submit" type="submit">Testi tamamla</button></form></main>';

    return app_render_page((string) $attempt['quiz_title'], $content, $status);
}

/** @return array{status: int, content_type: string, body: string} */
function app_render_quiz_catalog(PDO $pdo, array $query): array
{
    $catalog = app_get_quiz_catalog($pdo, $query);
    $content = '<main class="page-shell quiz-shell"><section class="quiz-heading"><p class="eyebrow">ÖĞRENMENİ PEKİŞTİR</p>'
        . '<h1>Testler</h1><p>Bir testi çöz, sonucunu ve geçmiş denemelerini takip et.</p></section>'
        . '<form class="quiz-filter-form" action="/quizzes" method="get"><label for="quiz-language">Test dili</label>'
        . '<select id="quiz-language" name="language">';
    foreach ($catalog['languages'] as $language) {
        $selected = $language['code'] === $catalog['language'] ? ' selected' : '';
        $content .= '<option value="' . app_html_escape($language['code']) . '"' . $selected . '>'
            . app_html_escape($language['native_name']) . '</option>';
    }
    $content .= '</select><label for="quiz-difficulty">Zorluk</label><select id="quiz-difficulty" name="difficulty">'
        . '<option value="">Tüm seviyeler</option>';
    foreach ([1, 2, 3] as $difficulty) {
        $selected = $catalog['difficulty'] === $difficulty ? ' selected' : '';
        $content .= '<option value="' . $difficulty . '"' . $selected . '>'
            . app_html_escape(app_difficulty_label($difficulty)) . '</option>';
    }
    $content .= '</select><button class="filter-submit" type="submit">Filtrele</button></form>';

    if ($catalog['quizzes'] === []) {
        $content .= '<section class="empty-state"><span class="empty-icon" aria-hidden="true">?</span>'
            . '<h2>Bu dilde test yok</h2><p>Başka bir içerik dili seçip yeniden deneyebilirsin.</p></section>';
    } else {
        $content .= '<section class="quiz-list" aria-label="Test kataloğu">';
        foreach ($catalog['quizzes'] as $quiz) {
            $content .= '<article class="quiz-card"><div class="quiz-card-meta"><span class="level level-'
                . $quiz['difficulty'] . '">' . app_html_escape(app_difficulty_label($quiz['difficulty'])) . '</span>'
                . '<span>' . $quiz['question_count'] . ' soru</span></div><h2>' . app_html_escape($quiz['title']) . '</h2>';
            if ($quiz['description'] !== null && $quiz['description'] !== '') {
                $content .= '<p>' . nl2br(app_html_escape($quiz['description'])) . '</p>';
            }
            if ($quiz['question_count'] < 1) {
                $content .= '<p class="quiz-unavailable">Bu test henüz hazır değil.</p>';
            } else {
                $content .= '<form action="/quizzes/' . $quiz['quiz_id'] . '/attempts" method="post">'
                    . '<input type="hidden" name="_csrf_token" value="' . app_html_escape(app_csrf_token()) . '">'
                    . '<input type="hidden" name="language" value="' . app_html_escape($catalog['language']) . '">'
                    . '<button class="auth-submit" type="submit">Teste başla</button></form>';
            }
            $content .= '</article>';
        }
        $content .= '</section>';
    }
    $content .= '</main>';

    return app_render_page('Testler', $content);
}

/** @return array{status: int, content_type: string, body: string} */
function app_render_quiz_history(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        'SELECT attempt_id, quiz_title, status, correct_count, total_count, score_percent, started_at
         FROM vw_quiz_attempt_history WHERE user_id = :user_id ORDER BY started_at DESC, attempt_id DESC'
    );
    $statement->execute(['user_id' => $userId]);
    $attempts = $statement->fetchAll();
    $content = '<main class="page-shell quiz-shell"><a class="back-link" href="/quizzes">'
        . '<span aria-hidden="true">←</span> Testlere dön</a><section class="quiz-heading">'
        . '<p class="eyebrow">KİŞİSEL İLERLEME</p><h1>Test geçmişim</h1>'
        . '<p>Önceki sonuçların ve devam eden testlerin.</p></section>';
    if ($attempts === []) {
        $content .= '<section class="empty-state"><h2>Henüz test çözmedin</h2>'
            . '<p>Bir testi tamamladığında sonuçların burada görünür.</p>'
            . '<a class="button-link" href="/quizzes">Testleri keşfet</a></section>';
    } else {
        $content .= '<section class="quiz-history-list" aria-label="Test geçmişi">';
        foreach ($attempts as $attempt) {
            $attemptId = (int) $attempt['attempt_id'];
            $completed = $attempt['status'] === 'completed';
            $href = $completed ? '/attempts/' . $attemptId . '/result' : '/attempts/' . $attemptId;
            $summary = $completed
                ? (int) $attempt['correct_count'] . ' / ' . (int) $attempt['total_count'] . ' doğru · '
                    . number_format((float) $attempt['score_percent'], 2, ',', '.') . '%'
                : 'Devam ediyor';
            $content .= '<article class="quiz-history-item"><div><span class="favorite-language">'
                . app_html_escape((string) $attempt['started_at']) . '</span><h2>'
                . app_html_escape((string) $attempt['quiz_title']) . '</h2><p>' . app_html_escape($summary)
                . '</p></div><a class="button-link" href="' . app_html_escape($href) . '">'
                . ($completed ? 'Sonucu gör' : 'Devam et') . '</a></article>';
        }
        $content .= '</section>';
    }
    $content .= '</main>';

    return app_render_page('Test geçmişim', $content);
}

/** @param array<string, mixed> $attempt
 * @return array{status: int, content_type: string, body: string, headers?: array<string, string>}
 */
function app_render_quiz_result(array $attempt): array
{
    if ($attempt['status'] !== 'completed') {
        return app_redirect('/attempts/' . $attempt['attempt_id']);
    }
    $score = number_format((float) $attempt['score_percent'], 2, ',', '.');
    $content = '<main class="page-shell quiz-shell"><section class="quiz-result-card"><p class="eyebrow">TEST SONUCU</p>'
        . '<h1>' . app_html_escape($attempt['quiz_title']) . '</h1><p class="quiz-score">' . $score . '%</p>'
        . '<p>' . (int) $attempt['correct_count'] . ' / ' . (int) $attempt['total_count'] . ' doğru yanıt</p>'
        . '<div class="quiz-result-actions"><a class="button-link" href="/me/quiz-attempts">Geçmişimi gör</a>'
        . '<a class="text-link" href="/quizzes">Başka test çöz</a></div></section></main>';

    return app_render_page('Test sonucu', $content);
}

/** @return array{status: int, content_type: string, body: string} */
function app_quiz_error_page(string $message, int $status): array
{
    $content = '<main class="page-shell"><section class="empty-state"><h1>' . app_html_escape($message) . '</h1>'
        . '<a class="button-link" href="/quizzes">Testlere dön</a></section></main>';

    return app_render_page('Test işlemi tamamlanamadı', $content, $status);
}
