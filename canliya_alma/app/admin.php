<?php

declare(strict_types=1);

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_admin_forbidden(): array
{
    return app_render_page(
        'Erişim reddedildi',
        '<main class="page-shell"><section class="empty-state not-found"><span class="empty-icon" aria-hidden="true">403</span>'
            . '<h1>Bu bölüme erişim iznin yok.</h1><p>Yönetim bölümü yalnızca yöneticilere açıktır.</p>'
            . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
        403,
    );
}

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_admin_response(PDO $pdo, string $method, string $resource, array $query, array $post): array
{
    $resources = ['', 'concepts', 'languages', 'topics', 'examples', 'quizzes', 'users'];
    if (!in_array($resource, $resources, true)) {
        return app_render_page('Sayfa bulunamadı', '<main class="page-shell"><section class="empty-state"><h1>Yönetim sayfası bulunamadı.</h1></section></main>', 404);
    }
    if ($method === 'POST') {
        if (!app_has_valid_csrf_token($post)) {
            return app_admin_page($pdo, $resource, $query, ['Form doğrulanamadı. Sayfayı yenileyip tekrar dene.'], 400);
        }
        try {
            app_admin_mutate($pdo, $resource, $post);
        } catch (InvalidArgumentException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return app_admin_page($pdo, $resource, $query, [$error->getMessage()], 422);
        } catch (PDOException $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (($error->errorInfo[1] ?? null) === 1062 || ($error->errorInfo[0] ?? '') === '23000') {
                return app_admin_page($pdo, $resource, $query, ['Bu kayıt başka bir kayıtla çakışıyor. Alanları kontrol et.'], 422);
            }
            throw $error;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
        return app_redirect('/admin' . ($resource === '' ? '' : '/' . $resource) . '?status=saved');
    }
    if ($method !== 'GET') {
        return app_render_page('İstek desteklenmiyor', '<main class="page-shell"><section class="empty-state"><h1>Bu istek desteklenmiyor.</h1></section></main>', 405);
    }
    return app_admin_page($pdo, $resource, $query, []);
}

/** @param list<string> $errors
 * @return array{status: int, content_type: string, body: string, headers?: array<string, string>}
 */
function app_admin_page(PDO $pdo, string $resource, array $query, array $errors, int $status = 200): array
{
    $labels = [
        '' => 'Genel bakış', 'concepts' => 'Kavramlar', 'languages' => 'Diller',
        'topics' => 'Konular', 'examples' => 'Kullanım örnekleri', 'quizzes' => 'Testler', 'users' => 'Üyeler',
    ];
    $content = '<main class="page-shell admin-shell"><div class="admin-heading"><div><p class="eyebrow">YÖNETİM</p>'
        . '<h1>' . app_html_escape($labels[$resource]) . '</h1></div><a class="text-link" href="/concepts">Sözlüğe dön</a></div>'
        . '<nav class="admin-nav" aria-label="Yönetim sayfaları">';
    foreach ($labels as $path => $label) {
        $content .= '<a' . ($path === $resource ? ' aria-current="page"' : '') . ' href="/admin' . ($path === '' ? '' : '/' . $path) . '">' . app_html_escape($label) . '</a>';
    }
    $content .= '</nav>';
    if (($query['status'] ?? '') === 'saved') {
        $content .= '<p class="auth-success" role="status">Değişiklik kaydedildi.</p>';
    }
    if ($errors !== []) {
        $content .= app_render_auth_errors($errors);
    }
    $content .= $resource === '' ? app_admin_dashboard($pdo) : match ($resource) {
        'concepts' => app_admin_concepts($pdo, $query),
        'languages' => app_admin_languages($pdo, $query),
        'topics' => app_admin_topics($pdo, $query),
        'examples' => app_admin_examples($pdo, $query),
        'quizzes' => app_admin_quizzes($pdo, $query),
        'users' => app_admin_users($pdo),
    };
    $content .= '</main>';
    return app_render_page('Yönetim · ' . $labels[$resource], $content, $status);
}

function app_admin_dashboard(PDO $pdo): string
{
    $stats = $pdo->query('SELECT active_users, published_concepts, active_quizzes, completed_attempts FROM vw_admin_dashboard_stats')->fetch();
    if (!is_array($stats)) {
        throw new RuntimeException('Dashboard statistics are unavailable.');
    }
    $cards = [
        'Etkin üye' => $stats['active_users'], 'Yayımlanmış kavram' => $stats['published_concepts'],
        'Etkin test' => $stats['active_quizzes'], 'Tamamlanan test' => $stats['completed_attempts'],
    ];
    $html = '<section class="admin-stats" aria-label="Genel istatistikler">';
    foreach ($cards as $label => $value) {
        $html .= '<article><span>' . app_html_escape($label) . '</span><strong>' . app_html_escape($value) . '</strong></article>';
    }
    return $html . '</section><p class="auth-intro">İçerik, çeviri ve hesap işlemlerini yukarıdaki bölümlerden yönetebilirsin.</p>';
}

/** @return list<array{language_id: int, code: string, native_name: string, is_enabled: int}> */
function app_admin_language_rows(PDO $pdo): array
{
    return $pdo->query('SELECT language_id, code, native_name, is_enabled FROM languages ORDER BY native_name')->fetchAll();
}

function app_admin_form_start(string $resource, string $action): string
{
    return '<form class="admin-form" method="post" action="/admin/' . app_html_escape($resource) . '">'
        . '<input type="hidden" name="_csrf_token" value="' . app_html_escape(app_csrf_token()) . '">'
        . '<input type="hidden" name="_action" value="' . app_html_escape($action) . '">';
}

function app_admin_input(string $label, string $name, string $value = '', string $type = 'text', bool $required = true, int $max = 500): string
{
    $requiredAttribute = $required ? ' required' : '';
    return '<label>' . app_html_escape($label) . '<input name="' . app_html_escape($name) . '" type="' . app_html_escape($type)
        . '" maxlength="' . $max . '" value="' . app_html_escape($value) . '"' . $requiredAttribute . '></label>';
}

function app_admin_textarea(string $label, string $name, string $value = '', bool $required = true): string
{
    return '<label>' . app_html_escape($label) . '<textarea name="' . app_html_escape($name) . '" rows="4"'
        . ($required ? ' required' : '') . '>' . app_html_escape($value) . '</textarea></label>';
}

function app_admin_language_select(PDO $pdo, int $selected = 0): string
{
    $html = '<label>Dil<select name="language_id" required>';
    foreach (app_admin_language_rows($pdo) as $language) {
        $id = (int) $language['language_id'];
        $html .= '<option value="' . $id . '"' . ($id === $selected ? ' selected' : '') . '>'
            . app_html_escape($language['native_name'] . ' (' . $language['code'] . ')') . '</option>';
    }
    return $html . '</select></label>';
}

function app_admin_button(string $label = 'Kaydet'): string
{
    return '<button class="auth-submit" type="submit">' . app_html_escape($label) . '</button></form>';
}

function app_admin_archive_form(string $resource, string $id, string $label, string $action = 'archive'): string
{
    return app_admin_form_start($resource, $action) . '<input type="hidden" name="id" value="' . app_html_escape($id) . '">'
        . '<button class="admin-small-button" type="submit">' . app_html_escape($label) . '</button></form>';
}

function app_admin_concepts(PDO $pdo, array $query): string
{
    $editId = filter_var($query['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $languageId = filter_var($query['language_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $item = null;
    $selectedTopics = [];
    if ($editId > 0) {
        $statement = $pdo->prepare('SELECT concept_id, slug, difficulty, status FROM concepts WHERE concept_id = ?');
        $statement->execute([$editId]);
        $item = $statement->fetch() ?: null;
        if ($item !== null) {
            $topicStatement = $pdo->prepare('SELECT topic_id FROM concept_topics WHERE concept_id = ?');
            $topicStatement->execute([$editId]);
            $selectedTopics = array_map('intval', $topicStatement->fetchAll(PDO::FETCH_COLUMN));
        }
    }
    $translation = ['term' => '', 'definition' => ''];
    if ($editId > 0 && $languageId > 0) {
        $statement = $pdo->prepare('SELECT term, definition FROM concept_translations WHERE concept_id = ? AND language_id = ?');
        $statement->execute([$editId, $languageId]);
        $translation = $statement->fetch() ?: $translation;
    }
    $html = '<section class="admin-card"><h2>' . ($item === null ? 'Kavram ekle' : 'Kavramı düzenle') . '</h2>'
        . app_admin_form_start('concepts', 'save')
        . '<input type="hidden" name="concept_id" value="' . (int) ($item['concept_id'] ?? 0) . '">'
        . app_admin_input('Kısa adres (slug)', 'slug', (string) ($item['slug'] ?? ''))
        . '<label>Zorluk<select name="difficulty">';
    for ($level = 1; $level <= 3; $level++) {
        $html .= '<option value="' . $level . '"' . ((int) ($item['difficulty'] ?? 1) === $level ? ' selected' : '') . '>' . app_difficulty_label($level) . '</option>';
    }
    $html .= '</select></label><label>Durum<select name="concept_status">';
    foreach (['draft' => 'Taslak', 'published' => 'Yayımlanmış'] as $value => $label) {
        $html .= '<option value="' . $value . '"' . (($item['status'] ?? 'draft') === $value ? ' selected' : '') . '>' . $label . '</option>';
    }
    $html .= '</select></label>' . app_admin_language_select($pdo, $languageId)
        . app_admin_input('Terim', 'term', (string) $translation['term'])
        . app_admin_textarea('Açıklama', 'definition', (string) $translation['definition'])
        . '<fieldset><legend>Konular (birden fazla seçilebilir)</legend>';
    foreach ($pdo->query('SELECT topic_id, slug FROM topics WHERE is_active = TRUE ORDER BY slug')->fetchAll() as $topic) {
        $id = (int) $topic['topic_id'];
        $html .= '<label class="admin-check"><input type="checkbox" name="topic_ids[]" value="' . $id . '"'
            . (in_array($id, $selectedTopics, true) ? ' checked' : '') . '> ' . app_html_escape($topic['slug']) . '</label>';
    }
    $html .= '</fieldset>' . app_admin_button($item === null ? 'Kavram oluştur' : 'Değişiklikleri kaydet') . '</section>';
    $rows = $pdo->query("SELECT c.concept_id, c.slug, c.difficulty, c.status, GROUP_CONCAT(DISTINCT CONCAT(l.code, ':', ct.term) ORDER BY l.code SEPARATOR ', ') AS translations FROM concepts c LEFT JOIN concept_translations ct ON ct.concept_id = c.concept_id LEFT JOIN languages l ON l.language_id = ct.language_id GROUP BY c.concept_id ORDER BY c.updated_at DESC")->fetchAll();
    $html .= '<section class="admin-card"><h2>Kavramlar</h2><div class="admin-table-wrap"><table><thead><tr><th>Slug</th><th>Çeviriler</th><th>Zorluk</th><th>Durum</th><th>İşlem</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $id = (int) $row['concept_id'];
        $html .= '<tr><td>' . app_html_escape($row['slug']) . '</td><td>' . app_html_escape($row['translations'] ?? '—') . '</td><td>' . app_html_escape($row['difficulty']) . '</td><td>' . app_html_escape($row['status']) . '</td><td><a href="/admin/concepts?edit=' . $id . '">Düzenle</a> ';
        if ($row['status'] !== 'archived') {
            $html .= app_admin_archive_form('concepts', (string) $id, 'Arşivle');
        }
        $html .= '</td></tr>';
    }
    return $html . '</tbody></table></div></section>';
}

function app_admin_languages(PDO $pdo, array $query): string
{
    $editId = filter_var($query['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $item = null;
    if ($editId > 0) {
        $statement = $pdo->prepare('SELECT language_id, code, native_name, is_enabled FROM languages WHERE language_id = ?');
        $statement->execute([$editId]);
        $item = $statement->fetch() ?: null;
    }
    $html = '<section class="admin-card"><h2>' . ($item === null ? 'Dil ekle' : 'Dili düzenle') . '</h2>'
        . app_admin_form_start('languages', 'save') . '<input type="hidden" name="language_id" value="' . (int) ($item['language_id'] ?? 0) . '">'
        . app_admin_input('Dil kodu', 'code', (string) ($item['code'] ?? ''), max: 16)
        . app_admin_input('Dil adı', 'native_name', (string) ($item['native_name'] ?? ''), max: 80)
        . '<label><input type="checkbox" name="is_enabled" value="1"' . ((int) ($item['is_enabled'] ?? 1) === 1 ? ' checked' : '') . '> Etkin</label>'
        . app_admin_button($item === null ? 'Dil oluştur' : 'Değişiklikleri kaydet') . '</section><section class="admin-card"><h2>Diller</h2><ul class="admin-list">';
    foreach (app_admin_language_rows($pdo) as $language) {
        $html .= '<li><span>' . app_html_escape($language['native_name'] . ' (' . $language['code'] . ') · ' . ((int) $language['is_enabled'] === 1 ? 'Etkin' : 'Kapalı'))
            . '</span><a href="/admin/languages?edit=' . (int) $language['language_id'] . '">Düzenle</a></li>';
    }
    return $html . '</ul></section>';
}

function app_admin_topics(PDO $pdo, array $query): string
{
    $editId = filter_var($query['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $languageId = filter_var($query['language_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $item = null;
    if ($editId > 0) {
        $statement = $pdo->prepare('SELECT topic_id, slug, is_active FROM topics WHERE topic_id = ?');
        $statement->execute([$editId]);
        $item = $statement->fetch() ?: null;
    }
    $translation = ['name' => '', 'description' => ''];
    if ($editId > 0 && $languageId > 0) {
        $statement = $pdo->prepare('SELECT name, description FROM topic_translations WHERE topic_id = ? AND language_id = ?');
        $statement->execute([$editId, $languageId]);
        $translation = $statement->fetch() ?: $translation;
    }
    $html = '<section class="admin-card"><h2>' . ($item === null ? 'Konu ekle' : 'Konuyu düzenle') . '</h2>'
        . app_admin_form_start('topics', 'save') . '<input type="hidden" name="topic_id" value="' . (int) ($item['topic_id'] ?? 0) . '">'
        . app_admin_input('Kısa adres (slug)', 'slug', (string) ($item['slug'] ?? ''), max: 120)
        . '<label><input type="checkbox" name="is_active" value="1"' . ((int) ($item['is_active'] ?? 1) === 1 ? ' checked' : '') . '> Etkin</label>'
        . app_admin_language_select($pdo, $languageId) . app_admin_input('Konu adı', 'name', (string) $translation['name'], max: 120)
        . app_admin_textarea('Açıklama', 'description', (string) ($translation['description'] ?? ''), false)
        . app_admin_button($item === null ? 'Konu oluştur' : 'Değişiklikleri kaydet') . '</section><section class="admin-card"><h2>Konular</h2><ul class="admin-list">';
    $rows = $pdo->query("SELECT t.topic_id, t.slug, t.is_active, GROUP_CONCAT(DISTINCT CONCAT(l.code, ':', tt.name) ORDER BY l.code SEPARATOR ', ') AS translations FROM topics t LEFT JOIN topic_translations tt ON tt.topic_id = t.topic_id LEFT JOIN languages l ON l.language_id = tt.language_id GROUP BY t.topic_id ORDER BY t.slug")->fetchAll();
    foreach ($rows as $row) {
        $id = (int) $row['topic_id'];
        $html .= '<li><span>' . app_html_escape($row['slug'] . ' · ' . ($row['translations'] ?? 'çeviri yok') . ' · ' . ((int) $row['is_active'] === 1 ? 'etkin' : 'arşivli')) . '</span>'
            . '<a href="/admin/topics?edit=' . $id . '">Düzenle</a> ';
        if ((int) $row['is_active'] === 1) {
            $html .= app_admin_archive_form('topics', (string) $id, 'Arşivle');
        }
        $html .= '</li>';
    }
    return $html . '</ul></section>';
}

function app_admin_examples(PDO $pdo, array $query): string
{
    $editId = filter_var($query['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $languageId = filter_var($query['language_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $item = null;
    if ($editId > 0) {
        $statement = $pdo->prepare('SELECT example_id, concept_id, display_order, is_active FROM examples WHERE example_id = ?');
        $statement->execute([$editId]);
        $item = $statement->fetch() ?: null;
    }
    $translation = ['example_text' => '', 'usage_note' => ''];
    if ($editId > 0 && $languageId > 0) {
        $statement = $pdo->prepare('SELECT example_text, usage_note FROM example_translations WHERE example_id = ? AND language_id = ?');
        $statement->execute([$editId, $languageId]);
        $translation = $statement->fetch() ?: $translation;
    }
    $html = '<section class="admin-card"><h2>' . ($item === null ? 'Örnek ekle' : 'Örneği düzenle') . '</h2>'
        . app_admin_form_start('examples', 'save') . '<input type="hidden" name="example_id" value="' . (int) ($item['example_id'] ?? 0) . '">'
        . '<label>Kavram<select name="concept_id" required>';
    foreach ($pdo->query('SELECT concept_id, slug FROM concepts ORDER BY slug')->fetchAll() as $concept) {
        $id = (int) $concept['concept_id'];
        $html .= '<option value="' . $id . '"' . ($id === (int) ($item['concept_id'] ?? 0) ? ' selected' : '') . '>' . app_html_escape($concept['slug']) . '</option>';
    }
    $html .= '</select></label>' . app_admin_input('Gösterim sırası', 'display_order', (string) ($item['display_order'] ?? 1), 'number')
        . app_admin_language_select($pdo, $languageId) . app_admin_textarea('Kullanım cümlesi', 'example_text', (string) $translation['example_text'])
        . app_admin_textarea('Kullanım notu', 'usage_note', (string) ($translation['usage_note'] ?? ''), false)
        . app_admin_button($item === null ? 'Örnek oluştur' : 'Değişiklikleri kaydet') . '</section>';
    $rows = $pdo->query('SELECT e.example_id, e.concept_id, e.display_order, e.is_active, c.slug, COUNT(et.language_id) AS translation_count FROM examples e JOIN concepts c ON c.concept_id = e.concept_id LEFT JOIN example_translations et ON et.example_id = e.example_id GROUP BY e.example_id ORDER BY c.slug, e.display_order')->fetchAll();
    $html .= '<section class="admin-card"><h2>Kullanım örnekleri</h2><ul class="admin-list">';
    foreach ($rows as $row) {
        $id = (int) $row['example_id'];
        $html .= '<li><span>' . app_html_escape($row['slug'] . ' · sıra ' . $row['display_order'] . ' · ' . $row['translation_count'] . ' çeviri' . ((int) $row['is_active'] ? '' : ' · arşivli')) . '</span><a href="/admin/examples?edit=' . $id . '">Düzenle</a> ';
        if ((int) $row['is_active'] === 1) {
            $html .= app_admin_archive_form('examples', (string) $id, 'Arşivle');
        }
        $html .= '</li>';
    }
    return $html . '</ul></section>';
}

function app_admin_quizzes(PDO $pdo, array $query): string
{
    $quizId = filter_var($query['edit'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $languageId = filter_var($query['language_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $quiz = null;
    if ($quizId > 0) {
        $statement = $pdo->prepare('SELECT quiz_id, slug, difficulty, is_active FROM quizzes WHERE quiz_id = ?');
        $statement->execute([$quizId]);
        $quiz = $statement->fetch() ?: null;
    }
    $quizTranslation = ['title' => '', 'description' => ''];
    if ($quizId > 0 && $languageId > 0) {
        $statement = $pdo->prepare('SELECT title, description FROM quiz_translations WHERE quiz_id = ? AND language_id = ?');
        $statement->execute([$quizId, $languageId]);
        $quizTranslation = $statement->fetch() ?: $quizTranslation;
    }
    $html = '<section class="admin-card"><h2>' . ($quiz === null ? 'Test oluştur' : 'Testi düzenle') . '</h2>'
        . app_admin_form_start('quizzes', 'save_quiz') . '<input type="hidden" name="quiz_id" value="' . (int) ($quiz['quiz_id'] ?? 0) . '">'
        . app_admin_input('Kısa adres (slug)', 'slug', (string) ($quiz['slug'] ?? ''), max: 180)
        . '<label>Zorluk<select name="difficulty">';
    for ($level = 1; $level <= 3; $level++) {
        $html .= '<option value="' . $level . '"' . ((int) ($quiz['difficulty'] ?? 1) === $level ? ' selected' : '') . '>' . app_difficulty_label($level) . '</option>';
    }
    $html .= '</select></label>' . app_admin_language_select($pdo, $languageId)
        . app_admin_input('Test başlığı', 'title', (string) $quizTranslation['title'])
        . app_admin_textarea('Açıklama', 'description', (string) ($quizTranslation['description'] ?? ''), false)
        . app_admin_button($quiz === null ? 'Test oluştur' : 'Değişiklikleri kaydet') . '</section>';
    $selectedQuizId = $quizId;
    if ($selectedQuizId === 0) {
        $selectedQuizId = (int) ($pdo->query('SELECT quiz_id FROM quizzes ORDER BY quiz_id DESC LIMIT 1')->fetchColumn() ?: 0);
    }
    if ($selectedQuizId > 0) {
        $html .= app_admin_question_editor($pdo, $selectedQuizId, $query);
    }
    $rows = $pdo->query('SELECT q.quiz_id, q.slug, q.is_active, COUNT(DISTINCT qq.question_id) AS question_count, COUNT(DISTINCT qt.language_id) AS translation_count FROM quizzes q LEFT JOIN quiz_questions qq ON qq.quiz_id = q.quiz_id LEFT JOIN quiz_translations qt ON qt.quiz_id = q.quiz_id GROUP BY q.quiz_id ORDER BY q.updated_at DESC')->fetchAll();
    $html .= '<section class="admin-card"><h2>Testler</h2><ul class="admin-list">';
    foreach ($rows as $row) {
        $id = (int) $row['quiz_id'];
        $html .= '<li><span>' . app_html_escape($row['slug'] . ' · ' . $row['question_count'] . ' soru · ' . ((int) $row['is_active'] ? 'etkin' : 'taslak')) . '</span><a href="/admin/quizzes?edit=' . $id . '">Düzenle</a> ';
        $html .= app_admin_archive_form('quizzes', (string) $id, (int) $row['is_active'] === 1 ? 'Durdur' : 'Yayımla', (int) $row['is_active'] === 1 ? 'archive' : 'activate_quiz');
        $html .= '</li>';
    }
    return $html . '</ul></section>';
}

function app_admin_question_editor(PDO $pdo, int $quizId, array $query): string
{
    $questionId = filter_var($query['question_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $languageId = filter_var($query['language_id'] ?? null, FILTER_VALIDATE_INT) ?: 0;
    $question = null;
    if ($questionId > 0) {
        $statement = $pdo->prepare('SELECT question_id, concept_id, position, points, is_active FROM quiz_questions WHERE question_id = ? AND quiz_id = ?');
        $statement->execute([$questionId, $quizId]);
        $question = $statement->fetch() ?: null;
    }
    $prompt = '';
    $explanation = '';
    $choiceLines = [];
    $correctPosition = 1;
    if ($question !== null && $languageId > 0) {
        $statement = $pdo->prepare('SELECT prompt, explanation FROM question_translations WHERE question_id = ? AND language_id = ?');
        $statement->execute([$questionId, $languageId]);
        $translation = $statement->fetch() ?: [];
        $prompt = (string) ($translation['prompt'] ?? '');
        $explanation = (string) ($translation['explanation'] ?? '');
        $statement = $pdo->prepare('SELECT qc.position, qc.is_correct, ct.choice_text FROM question_choices qc LEFT JOIN choice_translations ct ON ct.choice_id = qc.choice_id AND ct.language_id = ? WHERE qc.question_id = ? ORDER BY qc.position');
        $statement->execute([$languageId, $questionId]);
        foreach ($statement->fetchAll() as $choice) {
            $choiceLines[] = (string) ($choice['choice_text'] ?? '');
            if ((int) $choice['is_correct'] === 1) {
                $correctPosition = (int) $choice['position'];
            }
        }
    }
    $html = '<section class="admin-card"><h2>' . ($question === null ? 'Soru ekle' : 'Soru ve şıkları düzenle') . '</h2>'
        . app_admin_form_start('quizzes', 'save_question') . '<input type="hidden" name="quiz_id" value="' . $quizId . '">'
        . '<input type="hidden" name="question_id" value="' . $questionId . '">'
        . app_admin_input('Sıra', 'position', (string) ($question['position'] ?? 1), 'number')
        . app_admin_input('Puan', 'points', (string) ($question['points'] ?? 1), 'number')
        . '<label>Kavram<select name="concept_id" required>';
    foreach ($pdo->query('SELECT concept_id, slug FROM concepts ORDER BY slug')->fetchAll() as $concept) {
        $id = (int) $concept['concept_id'];
        $html .= '<option value="' . $id . '"' . ($id === (int) ($question['concept_id'] ?? 0) ? ' selected' : '') . '>' . app_html_escape($concept['slug']) . '</option>';
    }
    $html .= '</select></label>' . app_admin_language_select($pdo, $languageId)
        . app_admin_textarea('Soru metni', 'prompt', $prompt)
        . app_admin_textarea('Açıklama', 'explanation', $explanation, false)
        . app_admin_textarea('Şıklar (her satıra bir şık, 2–6 satır)', 'choices', implode("\n", $choiceLines))
        . app_admin_input('Doğru şıkkın sıra numarası', 'correct_position', (string) $correctPosition, 'number')
        . app_admin_button($question === null ? 'Soru oluştur' : 'Soruyu ve şıkları kaydet') . '</section>';
    $statement = $pdo->prepare('SELECT question_id, position, is_active FROM quiz_questions WHERE quiz_id = ? ORDER BY position');
    $statement->execute([$quizId]);
    $html .= '<section class="admin-card"><h2>Test soruları</h2><ul class="admin-list">';
    foreach ($statement->fetchAll() as $row) {
        $id = (int) $row['question_id'];
        $html .= '<li><span>Soru ' . app_html_escape($row['position']) . ((int) $row['is_active'] ? '' : ' · arşivli') . '</span><a href="/admin/quizzes?edit=' . $quizId . '&question_id=' . $id . '">Düzenle</a> ';
        if ((int) $row['is_active'] === 1) {
            $html .= app_admin_archive_form('quizzes', (string) $id, 'Arşivle soruyu', 'archive_question');
        }
        $html .= '</li>';
    }
    return $html . '</ul></section>';
}

function app_admin_users(PDO $pdo): string
{
    $rows = $pdo->query('SELECT user_id, display_name, masked_email, role_code, status, created_at FROM vw_users_masked ORDER BY created_at DESC')->fetchAll();
    $html = '<section class="admin-card"><h2>Üye durumları</h2><p class="auth-intro">E-posta adresleri maskeli görünür. Bu ekrandan rol veya parola değiştirilemez.</p><div class="admin-table-wrap"><table><thead><tr><th>Üye</th><th>E-posta</th><th>Rol</th><th>Durum</th><th>İşlem</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $html .= '<tr><td>' . app_html_escape($row['display_name']) . '</td><td>' . app_html_escape($row['masked_email']) . '</td><td>' . app_html_escape($row['role_code']) . '</td><td>' . app_html_escape($row['status']) . '</td><td>';
        if ((int) $row['user_id'] !== (int) app_current_user()['user_id']) {
            $html .= app_admin_form_start('users', 'set_status') . '<input type="hidden" name="user_id" value="' . (int) $row['user_id'] . '">'
                . '<input type="hidden" name="status" value="' . ($row['status'] === 'active' ? 'disabled' : 'active') . '">'
                . app_admin_button($row['status'] === 'active' ? 'Devre dışı bırak' : 'Etkinleştir');
        } else {
            $html .= 'Kendi hesabın';
        }
        $html .= '</td></tr>';
    }
    return $html . '</tbody></table></div></section>';
}

function app_admin_positive_id(mixed $value, string $label): int
{
    $id = filter_var($value, FILTER_VALIDATE_INT);
    if ($id === false || $id < 1) {
        throw new InvalidArgumentException($label . ' seçimi geçersiz.');
    }
    return $id;
}

function app_admin_required_text(mixed $value, string $label, int $max): string
{
    $text = trim(app_scalar_post_value($value));
    if ($text === '' || app_admin_text_length($text) > $max || preg_match('/[\p{Cc}]/u', $text) === 1) {
        throw new InvalidArgumentException($label . ' alanını kontrol et.');
    }
    return $text;
}

function app_admin_text_length(string $text): int
{
    $length = preg_match_all('/./us', $text);
    return $length === false ? strlen($text) : $length;
}

function app_admin_mutate(PDO $pdo, string $resource, array $post): void
{
    $action = app_scalar_post_value($post['_action'] ?? '');
    if ($resource === 'concepts' && $action === 'save') {
        $slug = strtolower(trim(app_scalar_post_value($post['slug'] ?? '')));
        $difficulty = app_admin_positive_id($post['difficulty'] ?? null, 'Zorluk');
        $status = app_scalar_post_value($post['concept_status'] ?? 'draft');
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) > 180 || $difficulty > 3 || !in_array($status, ['draft', 'published'], true)) {
            throw new InvalidArgumentException('Kavram bilgilerini kontrol et.');
        }
        $id = (int) (filter_var($post['concept_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0);
        $languageId = app_admin_positive_id($post['language_id'] ?? null, 'Dil');
        $term = app_admin_required_text($post['term'] ?? '', 'Terim', 180);
        $definition = app_admin_required_text($post['definition'] ?? '', 'Açıklama', 10000);
        $topicIds = $post['topic_ids'] ?? [];
        if (!is_array($topicIds)) {
            throw new InvalidArgumentException('Konu seçimi geçersiz.');
        }
        $topicIds = array_values(array_unique(array_map(static fn ($value): int => app_admin_positive_id($value, 'Konu'), $topicIds)));
        $pdo->beginTransaction();
        if ($id > 0) {
            $statement = $pdo->prepare('UPDATE concepts SET slug = ?, difficulty = ?, status = ? WHERE concept_id = ?');
            $statement->execute([$slug, $difficulty, $status, $id]);
        } else {
            $statement = $pdo->prepare('INSERT INTO concepts (slug, difficulty, status, created_by) VALUES (?, ?, ?, ?)');
            $statement->execute([$slug, $difficulty, $status, app_current_user()['user_id']]);
            $id = (int) $pdo->lastInsertId();
        }
        $statement = $pdo->prepare('INSERT INTO concept_translations (concept_id, language_id, term, definition) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE term = VALUES(term), definition = VALUES(definition)');
        $statement->execute([$id, $languageId, $term, $definition]);
        $pdo->prepare('DELETE FROM concept_topics WHERE concept_id = ?')->execute([$id]);
        $statement = $pdo->prepare('INSERT INTO concept_topics (concept_id, topic_id) VALUES (?, ?)');
        foreach ($topicIds as $topicId) {
            $statement->execute([$id, $topicId]);
        }
        $pdo->commit();
        return;
    }
    if ($resource === 'concepts' && $action === 'archive') {
        $pdo->prepare("UPDATE concepts SET status = 'archived' WHERE concept_id = ?")->execute([app_admin_positive_id($post['id'] ?? null, 'Kavram')]);
        return;
    }
    if ($resource === 'languages' && $action === 'save') {
        $id = (int) (filter_var($post['language_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0);
        $code = strtolower(trim(app_scalar_post_value($post['code'] ?? '')));
        $name = app_admin_required_text($post['native_name'] ?? '', 'Dil adı', 80);
        $enabled = isset($post['is_enabled']) ? 1 : 0;
        if (preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $code) !== 1 || strlen($code) > 16 || ($code === 'tr' && $enabled === 0)) {
            throw new InvalidArgumentException('Dil kodu veya etkinlik durumu geçersiz. Türkçe kapatılamaz.');
        }
        if ($id > 0) {
            $statement = $pdo->prepare('UPDATE languages SET code = ?, native_name = ?, is_enabled = ? WHERE language_id = ?');
            $statement->execute([$code, $name, $enabled, $id]);
        } else {
            $statement = $pdo->prepare('INSERT INTO languages (code, native_name, is_enabled) VALUES (?, ?, ?)');
            $statement->execute([$code, $name, $enabled]);
        }
        return;
    }
    if ($resource === 'topics' && $action === 'save') {
        $id = (int) (filter_var($post['topic_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0);
        $slug = strtolower(trim(app_scalar_post_value($post['slug'] ?? '')));
        $languageId = app_admin_positive_id($post['language_id'] ?? null, 'Dil');
        $name = app_admin_required_text($post['name'] ?? '', 'Konu adı', 120);
        $description = trim(app_scalar_post_value($post['description'] ?? ''));
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) > 120 || app_admin_text_length($description) > 500) {
            throw new InvalidArgumentException('Konu bilgilerini kontrol et.');
        }
        $pdo->beginTransaction();
        if ($id > 0) {
            $pdo->prepare('UPDATE topics SET slug = ?, is_active = ? WHERE topic_id = ?')->execute([$slug, isset($post['is_active']) ? 1 : 0, $id]);
        } else {
            $pdo->prepare('INSERT INTO topics (slug, is_active) VALUES (?, ?)')->execute([$slug, isset($post['is_active']) ? 1 : 0]);
            $id = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO topic_translations (topic_id, language_id, name, description) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description)')->execute([$id, $languageId, $name, $description === '' ? null : $description]);
        $pdo->commit();
        return;
    }
    if ($resource === 'topics' && $action === 'archive') {
        $pdo->prepare('UPDATE topics SET is_active = FALSE WHERE topic_id = ?')->execute([app_admin_positive_id($post['id'] ?? null, 'Konu')]);
        return;
    }
    if ($resource === 'examples' && $action === 'save') {
        $id = (int) (filter_var($post['example_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0);
        $conceptId = app_admin_positive_id($post['concept_id'] ?? null, 'Kavram');
        $order = app_admin_positive_id($post['display_order'] ?? null, 'Gösterim sırası');
        $languageId = app_admin_positive_id($post['language_id'] ?? null, 'Dil');
        $text = app_admin_required_text($post['example_text'] ?? '', 'Kullanım cümlesi', 10000);
        $note = trim(app_scalar_post_value($post['usage_note'] ?? ''));
        if ($order > 65535 || app_admin_text_length($note) > 500) {
            throw new InvalidArgumentException('Örnek alanlarını kontrol et.');
        }
        $pdo->beginTransaction();
        if ($id > 0) {
            $pdo->prepare('UPDATE examples SET concept_id = ?, display_order = ? WHERE example_id = ?')->execute([$conceptId, $order, $id]);
        } else {
            $pdo->prepare('INSERT INTO examples (concept_id, display_order) VALUES (?, ?)')->execute([$conceptId, $order]);
            $id = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO example_translations (example_id, language_id, example_text, usage_note) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE example_text = VALUES(example_text), usage_note = VALUES(usage_note)')->execute([$id, $languageId, $text, $note === '' ? null : $note]);
        $pdo->commit();
        return;
    }
    if ($resource === 'examples' && $action === 'archive') {
        $pdo->prepare('UPDATE examples SET is_active = FALSE WHERE example_id = ?')->execute([app_admin_positive_id($post['id'] ?? null, 'Örnek')]);
        return;
    }
    if ($resource === 'quizzes' && $action === 'save_quiz') {
        $id = (int) (filter_var($post['quiz_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0);
        $slug = strtolower(trim(app_scalar_post_value($post['slug'] ?? '')));
        $difficulty = app_admin_positive_id($post['difficulty'] ?? null, 'Zorluk');
        $languageId = app_admin_positive_id($post['language_id'] ?? null, 'Dil');
        $title = app_admin_required_text($post['title'] ?? '', 'Test başlığı', 180);
        $description = trim(app_scalar_post_value($post['description'] ?? ''));
        if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) > 180 || $difficulty > 3 || app_admin_text_length($description) > 10000) {
            throw new InvalidArgumentException('Test bilgilerini kontrol et.');
        }
        $pdo->beginTransaction();
        if ($id > 0) {
            $pdo->prepare('UPDATE quizzes SET slug = ?, difficulty = ? WHERE quiz_id = ?')->execute([$slug, $difficulty, $id]);
        } else {
            $pdo->prepare('INSERT INTO quizzes (slug, difficulty, created_by) VALUES (?, ?, ?)')->execute([$slug, $difficulty, app_current_user()['user_id']]);
            $id = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO quiz_translations (quiz_id, language_id, title, description) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = VALUES(title), description = VALUES(description)')->execute([$id, $languageId, $title, $description === '' ? null : $description]);
        $pdo->commit();
        return;
    }
    if ($resource === 'quizzes' && $action === 'archive') {
        $pdo->prepare('UPDATE quizzes SET is_active = FALSE WHERE quiz_id = ?')->execute([app_admin_positive_id($post['id'] ?? null, 'Test')]);
        return;
    }
    if ($resource === 'quizzes' && $action === 'activate_quiz') {
        $id = app_admin_positive_id($post['id'] ?? null, 'Test');
        $statement = $pdo->prepare('SELECT COUNT(*) FROM quiz_questions WHERE quiz_id = ? AND is_active = TRUE');
        $statement->execute([$id]);
        if ((int) $statement->fetchColumn() < 1) {
            throw new InvalidArgumentException('Yayımlamak için en az bir etkin soru gerekli.');
        }
        $statement = $pdo->prepare('SELECT COUNT(*) FROM quiz_questions q WHERE q.quiz_id = ? AND q.is_active = TRUE AND ((SELECT COUNT(*) FROM question_choices c WHERE c.question_id = q.question_id) < 2 OR (SELECT COUNT(*) FROM question_choices c WHERE c.question_id = q.question_id AND c.is_correct = TRUE) <> 1)');
        $statement->execute([$id]);
        if ((int) $statement->fetchColumn() !== 0) {
            throw new InvalidArgumentException('Her etkin soruda en az iki şık ve tam bir doğru yanıt bulunmalı.');
        }
        $statement = $pdo->prepare('SELECT COUNT(*) FROM quiz_translations qt JOIN languages l ON l.language_id = qt.language_id AND l.is_enabled = TRUE WHERE qt.quiz_id = ?');
        $statement->execute([$id]);
        if ((int) $statement->fetchColumn() < 1) {
            throw new InvalidArgumentException('Yayımlamak için etkin bir dilde test çevirisi gerekli.');
        }
        $statement = $pdo->prepare('SELECT COUNT(*) FROM quiz_translations qt JOIN languages l ON l.language_id = qt.language_id AND l.is_enabled = TRUE WHERE qt.quiz_id = ? AND (EXISTS (SELECT 1 FROM quiz_questions q WHERE q.quiz_id = qt.quiz_id AND q.is_active = TRUE AND NOT EXISTS (SELECT 1 FROM question_translations t WHERE t.question_id = q.question_id AND t.language_id = qt.language_id)) OR EXISTS (SELECT 1 FROM quiz_questions q JOIN question_choices c ON c.question_id = q.question_id WHERE q.quiz_id = qt.quiz_id AND q.is_active = TRUE AND NOT EXISTS (SELECT 1 FROM choice_translations t WHERE t.choice_id = c.choice_id AND t.language_id = qt.language_id)))');
        $statement->execute([$id]);
        if ((int) $statement->fetchColumn() !== 0) {
            throw new InvalidArgumentException('Yayımlanan her test dilinde tüm etkin soru ve şık çevirileri tamamlanmalı.');
        }
        $pdo->prepare('UPDATE quizzes SET is_active = TRUE WHERE quiz_id = ?')->execute([$id]);
        return;
    }
    if ($resource === 'quizzes' && $action === 'archive_question') {
        $pdo->prepare('UPDATE quiz_questions SET is_active = FALSE WHERE question_id = ?')->execute([app_admin_positive_id($post['id'] ?? null, 'Soru')]);
        return;
    }
    if ($resource === 'quizzes' && $action === 'save_question') {
        $questionId = (int) (filter_var($post['question_id'] ?? 0, FILTER_VALIDATE_INT) ?: 0);
        $quizId = app_admin_positive_id($post['quiz_id'] ?? null, 'Test');
        $conceptId = app_admin_positive_id($post['concept_id'] ?? null, 'Kavram');
        $position = app_admin_positive_id($post['position'] ?? null, 'Sıra');
        $points = app_admin_positive_id($post['points'] ?? null, 'Puan');
        $languageId = app_admin_positive_id($post['language_id'] ?? null, 'Dil');
        $prompt = app_admin_required_text($post['prompt'] ?? '', 'Soru metni', 10000);
        $explanation = trim(app_scalar_post_value($post['explanation'] ?? ''));
        $choiceText = trim(app_scalar_post_value($post['choices'] ?? ''));
        $choices = array_values(array_filter(array_map('trim', preg_split('/\R/u', $choiceText) ?: []), static fn (string $text): bool => $text !== ''));
        $correctPosition = app_admin_positive_id($post['correct_position'] ?? null, 'Doğru şık');
        if ($position > 65535 || $points > 10 || app_admin_text_length($explanation) > 10000 || count($choices) < 2 || count($choices) > 6 || $correctPosition > count($choices)) {
            throw new InvalidArgumentException('Soru için 2–6 farklı şık ve geçerli bir doğru şık seç.');
        }
        foreach ($choices as $choice) {
            if (app_admin_text_length($choice) > 500 || preg_match('/[\p{Cc}]/u', $choice) === 1) {
                throw new InvalidArgumentException('Şık metinlerini kontrol et.');
            }
        }
        if (count(array_unique(array_map('strtolower', $choices))) !== count($choices)) {
            throw new InvalidArgumentException('Şık metinleri birbirinden farklı olmalı.');
        }
        $pdo->beginTransaction();
        if ($questionId > 0) {
            $statement = $pdo->prepare('UPDATE quiz_questions SET concept_id = ?, position = ?, points = ? WHERE question_id = ? AND quiz_id = ?');
            $statement->execute([$conceptId, $position, $points, $questionId, $quizId]);
            if ($statement->rowCount() === 0) {
                $check = $pdo->prepare('SELECT 1 FROM quiz_questions WHERE question_id = ? AND quiz_id = ?');
                $check->execute([$questionId, $quizId]);
                if ($check->fetchColumn() === false) {
                    throw new InvalidArgumentException('Soru bu teste ait değil.');
                }
            }
        } else {
            $pdo->prepare('INSERT INTO quiz_questions (quiz_id, concept_id, position) VALUES (?, ?, ?)')->execute([$quizId, $conceptId, $position]);
            $questionId = (int) $pdo->lastInsertId();
        }
        $pdo->prepare('INSERT INTO question_translations (question_id, language_id, prompt, explanation) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE prompt = VALUES(prompt), explanation = VALUES(explanation)')->execute([$questionId, $languageId, $prompt, $explanation === '' ? null : $explanation]);
        $pdo->prepare('UPDATE question_choices SET is_correct = FALSE WHERE question_id = ?')->execute([$questionId]);
        foreach ($choices as $index => $text) {
            $positionValue = $index + 1;
            $statement = $pdo->prepare('SELECT choice_id FROM question_choices WHERE question_id = ? AND position = ?');
            $statement->execute([$questionId, $positionValue]);
            $choiceId = $statement->fetchColumn();
            if ($choiceId === false) {
                $pdo->prepare('INSERT INTO question_choices (question_id, position, is_correct) VALUES (?, ?, FALSE)')->execute([$questionId, $positionValue]);
                $choiceId = (int) $pdo->lastInsertId();
            }
            $pdo->prepare('INSERT INTO choice_translations (choice_id, language_id, choice_text) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE choice_text = VALUES(choice_text)')->execute([$choiceId, $languageId, $text]);
            if ($positionValue === $correctPosition) {
                $pdo->prepare('UPDATE question_choices SET is_correct = TRUE WHERE choice_id = ?')->execute([$choiceId]);
            }
        }
        $existingStatement = $pdo->prepare('SELECT choice_id FROM question_choices WHERE question_id = ? AND position > ?');
        $existingStatement->execute([$questionId, count($choices)]);
        foreach ($existingStatement->fetchAll(PDO::FETCH_COLUMN) as $oldChoiceId) {
            $used = $pdo->prepare('SELECT 1 FROM attempt_answers WHERE choice_id = ? LIMIT 1');
            $used->execute([$oldChoiceId]);
            if ($used->fetchColumn() !== false) {
                throw new InvalidArgumentException('Bu soru daha önce yanıtlandığı için şık sayısı azaltılamaz.');
            }
            $pdo->prepare('DELETE FROM question_choices WHERE choice_id = ?')->execute([$oldChoiceId]);
        }
        $pdo->commit();
        return;
    }
    if ($resource === 'users' && $action === 'set_status') {
        $userId = app_admin_positive_id($post['user_id'] ?? null, 'Üye');
        $newStatus = app_scalar_post_value($post['status'] ?? '');
        if (!in_array($newStatus, ['active', 'disabled'], true) || $userId === (int) app_current_user()['user_id']) {
            throw new InvalidArgumentException('Üye durumu geçersiz. Kendi hesabını buradan kapatamazsın.');
        }
        $statement = $pdo->prepare('SELECT role_code, status FROM vw_users_masked WHERE user_id = ?');
        $statement->execute([$userId]);
        $target = $statement->fetch();
        if ($target === false) {
            throw new InvalidArgumentException('Üye bulunamadı.');
        }
        if ($target['role_code'] === 'admin' && $target['status'] === 'active' && $newStatus === 'disabled') {
            $activeAdmins = (int) $pdo->query("SELECT COUNT(*) FROM vw_users_masked WHERE role_code = 'admin' AND status = 'active'")->fetchColumn();
            if ($activeAdmins <= 1) {
                throw new InvalidArgumentException('Son etkin yönetici hesabı devre dışı bırakılamaz.');
            }
        }
        $pdo->prepare('UPDATE users SET status = ? WHERE user_id = ?')->execute([$newStatus, $userId]);
        return;
    }
    throw new InvalidArgumentException('Bu işlem desteklenmiyor.');
}
