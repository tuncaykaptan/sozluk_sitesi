<?php

declare(strict_types=1);

const APP_CATALOG_PAGE_SIZE = 12;

/** @return list<array{language_id: int, code: string, native_name: string}> */
function app_enabled_languages(PDO $pdo): array
{
    $statement = $pdo->query(
        'SELECT language_id, code, native_name FROM languages WHERE is_enabled = TRUE ORDER BY language_id'
    );

    return array_map(
        static fn (array $row): array => [
            'language_id' => (int) $row['language_id'],
            'code' => (string) $row['code'],
            'native_name' => (string) $row['native_name'],
        ],
        $statement->fetchAll(),
    );
}

/** @return array{catalog: list<array<string, mixed>>, topics: list<array<string, string>>, languages: list<array{language_id: int, code: string, native_name: string}>, filters: array<string, mixed>, total: int, page_count: int, notices: list<string>} */
function app_get_catalog(PDO $pdo, array $query): array
{
    $languages = app_enabled_languages($pdo);
    $languageCode = app_scalar_query_value($query['language'] ?? 'tr');
    $language = null;
    foreach ($languages as $availableLanguage) {
        if ($availableLanguage['code'] === $languageCode) {
            $language = $availableLanguage;
            break;
        }
    }

    $notices = [];
    if ($language === null) {
        foreach ($languages as $availableLanguage) {
            if ($availableLanguage['code'] === 'tr') {
                $language = $availableLanguage;
                break;
            }
        }
        $language ??= $languages[0] ?? null;
        $notices[] = 'Seçilen içerik dili kullanılamıyor; varsayılan dil gösteriliyor.';
    }

    if ($language === null) {
        return [
            'catalog' => [],
            'topics' => [],
            'languages' => [],
            'filters' => ['q' => '', 'topic' => '', 'difficulty' => null, 'language' => '', 'page' => 1],
            'total' => 0,
            'page_count' => 0,
            'notices' => ['Henüz kullanılabilir bir içerik dili yok.'],
        ];
    }

    $rawSearch = trim(app_scalar_query_value($query['q'] ?? ''));
    if (preg_match('/^.{0,120}/us', $rawSearch, $searchMatch) === 1) {
        $search = $searchMatch[0];
    } else {
        $search = substr($rawSearch, 0, 240);
    }

    $topic = app_scalar_query_value($query['topic'] ?? '');
    if ($topic !== '' && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $topic) !== 1) {
        $topic = '';
        $notices[] = 'Konu filtresi geçersiz olduğu için kaldırıldı.';
    }

    $difficultyValue = app_scalar_query_value($query['difficulty'] ?? '');
    $difficulty = in_array($difficultyValue, ['1', '2', '3'], true) ? (int) $difficultyValue : null;
    if ($difficultyValue !== '' && $difficulty === null) {
        $notices[] = 'Zorluk filtresi geçersiz olduğu için kaldırıldı.';
    }

    $pageValue = app_scalar_query_value($query['page'] ?? '1');
    $page = ctype_digit($pageValue) ? max(1, min(100000, (int) $pageValue)) : 1;
    if ($pageValue !== '' && !ctype_digit($pageValue)) {
        $notices[] = 'Sayfa numarası geçersiz olduğu için ilk sayfa gösteriliyor.';
    }

    $where = ['catalog.language_id = :display_language_id'];
    $parameters = ['display_language_id' => $language['language_id']];

    if ($difficulty !== null) {
        $where[] = 'catalog.difficulty = :difficulty';
        $parameters['difficulty'] = $difficulty;
    }

    if ($topic !== '') {
        $where[] = 'EXISTS (
            SELECT 1
            FROM vw_concept_topics filtered_topic
            WHERE filtered_topic.concept_id = catalog.concept_id
              AND filtered_topic.topic_slug = :topic_slug
              AND filtered_topic.language_id = :topic_language_id
        )';
        $parameters['topic_slug'] = $topic;
        $parameters['topic_language_id'] = $language['language_id'];
    }

    $searchJoin = '';
    if ($search !== '') {
        $searchJoin = '
            JOIN concept_translations search_translation
              ON search_translation.concept_id = catalog.concept_id
            JOIN languages search_language
              ON search_language.language_id = search_translation.language_id
             AND search_language.is_enabled = TRUE';
        $where[] = "(
            MATCH(search_translation.term, search_translation.definition)
                AGAINST (:search_text IN NATURAL LANGUAGE MODE)
            OR search_translation.term LIKE :search_pattern
        )";
        $parameters['search_text'] = $search;
        $parameters['search_pattern'] = '%' . $search . '%';
    }

    $whereSql = implode(' AND ', $where);
    $countSql = "SELECT COUNT(DISTINCT catalog.concept_id)
                 FROM vw_active_concept_catalog catalog{$searchJoin}
                 WHERE {$whereSql}";
    $countStatement = $pdo->prepare($countSql);
    foreach ($parameters as $name => $value) {
        $countStatement->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $countStatement->execute();
    $total = (int) $countStatement->fetchColumn();
    $pageCount = (int) ceil($total / APP_CATALOG_PAGE_SIZE);
    if ($pageCount > 0 && $page > $pageCount) {
        $page = $pageCount;
    }

    $rankSelect = '';
    $groupBy = '';
    $orderBy = 'LOWER(catalog.term), catalog.slug';
    if ($search !== '') {
        $rankSelect = ', MIN(CASE
            WHEN LOWER(search_translation.term) = LOWER(:rank_exact) THEN 0
            WHEN LOWER(search_translation.term) LIKE LOWER(:rank_prefix) THEN 1
            ELSE 2
        END) AS search_rank';
        $groupBy = ' GROUP BY catalog.concept_id, catalog.slug, catalog.difficulty, catalog.term, catalog.definition';
        $orderBy = 'search_rank, LOWER(catalog.term), catalog.slug';
        $parameters['rank_exact'] = $search;
        $parameters['rank_prefix'] = $search . '%';
    }

    $listSql = "SELECT catalog.concept_id, catalog.slug, catalog.difficulty, catalog.term, catalog.definition{$rankSelect}
                FROM vw_active_concept_catalog catalog{$searchJoin}
                WHERE {$whereSql}{$groupBy}
                ORDER BY {$orderBy}
                LIMIT :page_size OFFSET :page_offset";
    $listStatement = $pdo->prepare($listSql);
    foreach ($parameters as $name => $value) {
        $listStatement->bindValue(':' . $name, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $listStatement->bindValue(':page_size', APP_CATALOG_PAGE_SIZE, PDO::PARAM_INT);
    $listStatement->bindValue(':page_offset', ($page - 1) * APP_CATALOG_PAGE_SIZE, PDO::PARAM_INT);
    $listStatement->execute();
    $catalog = $listStatement->fetchAll();

    foreach ($catalog as &$item) {
        $item['concept_id'] = (int) $item['concept_id'];
        $item['difficulty'] = (int) $item['difficulty'];
        $item['topics'] = [];
    }
    unset($item);

    if ($catalog !== []) {
        $conceptIdPlaceholders = [];
        foreach ($catalog as $index => $_item) {
            $conceptIdPlaceholders[] = ':concept_id_' . $index;
        }
        $topicStatement = $pdo->prepare(
            'SELECT concept_id, topic_slug, topic_name
             FROM vw_concept_topics
             WHERE language_id = :language_id AND concept_id IN (' . implode(', ', $conceptIdPlaceholders) . ')
             ORDER BY topic_name'
        );
        $topicStatement->bindValue(':language_id', $language['language_id'], PDO::PARAM_INT);
        foreach ($catalog as $index => $item) {
            $topicStatement->bindValue(':concept_id_' . $index, $item['concept_id'], PDO::PARAM_INT);
        }
        $topicStatement->execute();
        $topicsByConcept = [];
        foreach ($topicStatement->fetchAll() as $topicRow) {
            $topicsByConcept[(int) $topicRow['concept_id']][] = [
                'slug' => (string) $topicRow['topic_slug'],
                'name' => (string) $topicRow['topic_name'],
            ];
        }
        foreach ($catalog as &$item) {
            $item['topics'] = $topicsByConcept[$item['concept_id']] ?? [];
        }
        unset($item);
    }

    $topicsStatement = $pdo->prepare(
        'SELECT DISTINCT topic_slug AS slug, topic_name AS name
         FROM vw_concept_topics
         WHERE language_id = :language_id
         ORDER BY topic_name'
    );
    $topicsStatement->execute(['language_id' => $language['language_id']]);

    return [
        'catalog' => $catalog,
        'topics' => $topicsStatement->fetchAll(),
        'languages' => $languages,
        'filters' => [
            'q' => $search,
            'topic' => $topic,
            'difficulty' => $difficulty,
            'language' => $language['code'],
            'page' => $page,
        ],
        'total' => $total,
        'page_count' => $pageCount,
        'notices' => $notices,
    ];
}

/** @return array<string, mixed>|null */
function app_get_concept_detail(PDO $pdo, string $slug): ?array
{
    if (preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) !== 1 || strlen($slug) > 180) {
        return null;
    }

    $conceptStatement = $pdo->prepare(
        "SELECT concept_id, slug, difficulty
         FROM concepts
         WHERE slug = :slug AND status = 'published'
         LIMIT 1"
    );
    $conceptStatement->execute(['slug' => $slug]);
    $concept = $conceptStatement->fetch();
    if ($concept === false) {
        return null;
    }
    $conceptId = (int) $concept['concept_id'];

    $translationsStatement = $pdo->prepare(
        'SELECT translation.term, translation.definition, language.code, language.native_name
         FROM concept_translations translation
         JOIN languages language ON language.language_id = translation.language_id
         WHERE translation.concept_id = :concept_id AND language.is_enabled = TRUE
         ORDER BY CASE WHEN language.code = \'tr\' THEN 0 ELSE 1 END, language.native_name'
    );
    $translationsStatement->execute(['concept_id' => $conceptId]);
    $translations = $translationsStatement->fetchAll();
    if ($translations === []) {
        return null;
    }

    $topicsStatement = $pdo->prepare(
        'SELECT DISTINCT topic_slug AS slug, topic_name AS name, language.code, language.native_name
         FROM vw_concept_topics concept_topic
         JOIN languages language ON language.language_id = concept_topic.language_id
         WHERE concept_topic.concept_id = :concept_id AND language.is_enabled = TRUE
         ORDER BY slug, native_name'
    );
    $topicsStatement->execute(['concept_id' => $conceptId]);

    $examplesStatement = $pdo->prepare(
        'SELECT example.display_order, translation.example_text, translation.usage_note,
                language.code, language.native_name
         FROM examples example
         JOIN example_translations translation ON translation.example_id = example.example_id
         JOIN languages language ON language.language_id = translation.language_id
         WHERE example.concept_id = :concept_id AND example.is_active = TRUE AND language.is_enabled = TRUE
         ORDER BY example.display_order, language.language_id'
    );
    $examplesStatement->execute(['concept_id' => $conceptId]);

    return [
        'id' => $conceptId,
        'slug' => (string) $concept['slug'],
        'difficulty' => (int) $concept['difficulty'],
        'translations' => $translations,
        'topics' => $topicsStatement->fetchAll(),
        'examples' => $examplesStatement->fetchAll(),
    ];
}

function app_scalar_query_value(mixed $value): string
{
    return is_string($value) || is_numeric($value) ? (string) $value : '';
}

function app_html_escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_difficulty_label(int $difficulty): string
{
    return match ($difficulty) {
        1 => 'Başlangıç',
        2 => 'Orta',
        3 => 'İleri',
        default => 'Belirtilmemiş',
    };
}

function app_render_page(string $title, string $content, int $status = 200): array
{
    return [
        'status' => $status,
        'content_type' => 'text/html; charset=utf-8',
        'body' => '<!doctype html>' . "\n" . '<html lang="tr">' . "\n"
            . '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="theme-color" content="#f5f7fb"><title>' . app_html_escape($title)
            . ' · Yazılım Terimleri Sözlüğü</title><link rel="stylesheet" href="/assets/site.css"></head>' . "\n"
            . '<body><header class="site-header"><a class="brand" href="/concepts" aria-label="Sözlük ana sayfa">'
            . '<span class="brand-mark" aria-hidden="true">{ }</span><span>kod<span class="brand-accent">sözlük</span></span>'
            . '</a><span class="header-note">Yazılım dilini, kendi dilinde öğren.</span>'
            . app_auth_navigation() . '</header>' . "\n"
            . $content . "\n" . '<footer class="site-footer">Yazılım kavramlarını bağlamıyla öğren.</footer></body></html>',
    ];
}

/** @param array<string, mixed> $query */
function app_render_catalog(PDO $pdo, array $query): array
{
    $result = app_get_catalog($pdo, $query);
    $filters = $result['filters'];
    $user = app_current_user();
    $favoriteIds = $user === null ? [] : app_get_user_favorite_ids($pdo, $user['user_id']);
    $content = '<main class="page-shell">'
        . '<section class="hero"><p class="eyebrow">SÖZLÜK · ÖĞREN · PEKİŞTİR</p>'
        . '<h1>Yazılım terimlerini <span>anlayarak öğren.</span></h1>'
        . '<p class="hero-copy">Aradığın kavramı bul, farklı dillerdeki karşılığını ve gerçek kullanımını keşfet.</p>'
        . '<form class="search-form" action="/concepts" method="get" role="search">'
        . '<input type="hidden" name="language" value="' . app_html_escape($filters['language']) . '">'
        . '<input type="hidden" name="topic" value="' . app_html_escape($filters['topic']) . '">'
        . '<input type="hidden" name="difficulty" value="' . app_html_escape($filters['difficulty'] ?? '') . '">'
        . '<label class="sr-only" for="q">Kavram veya açıklama ara</label>'
        . '<input id="q" name="q" type="search" maxlength="120" placeholder="Örn. abstraction veya soyutlama" value="'
        . app_html_escape($filters['q']) . '"><button type="submit"><span aria-hidden="true">⌕</span> Ara</button></form>'
        . '</section>';

    if ($result['notices'] !== []) {
        $content .= '<div class="notice" role="status">' . app_html_escape(implode(' ', $result['notices'])) . '</div>';
    }

    $content .= '<section class="catalog-layout" aria-label="Kavram kataloğu">'
        . '<aside class="filter-panel"><div class="panel-heading"><span class="panel-icon" aria-hidden="true">☷</span>'
        . '<h2>Filtreler</h2></div><form action="/concepts" method="get">'
        . '<input type="hidden" name="q" value="' . app_html_escape($filters['q']) . '">'
        . '<label for="language">İçerik dili</label><select id="language" name="language">';
    foreach ($result['languages'] as $language) {
        $selected = $language['code'] === $filters['language'] ? ' selected' : '';
        $content .= '<option value="' . app_html_escape($language['code']) . '"' . $selected . '>'
            . app_html_escape($language['native_name']) . '</option>';
    }
    $content .= '</select><label for="topic">Konu</label><select id="topic" name="topic"><option value="">Tüm konular</option>';
    foreach ($result['topics'] as $topic) {
        $selected = $topic['slug'] === $filters['topic'] ? ' selected' : '';
        $content .= '<option value="' . app_html_escape($topic['slug']) . '"' . $selected . '>'
            . app_html_escape($topic['name']) . '</option>';
    }
    $content .= '</select><label for="difficulty">Zorluk seviyesi</label><select id="difficulty" name="difficulty">'
        . '<option value="">Tüm seviyeler</option>';
    foreach ([1, 2, 3] as $difficulty) {
        $selected = $filters['difficulty'] === $difficulty ? ' selected' : '';
        $content .= '<option value="' . $difficulty . '"' . $selected . '>'
            . app_difficulty_label($difficulty) . '</option>';
    }
    $content .= '</select><button class="filter-submit" type="submit">Filtreleri uygula</button>'
        . '<a class="clear-link" href="/concepts">Filtreleri temizle</a></form></aside>'
        . '<div class="catalog-results"><div class="results-heading"><div><p class="eyebrow">KAVRAM KATALOĞU</p>'
        . '<h2>Keşfetmeye başla</h2></div><p class="result-count">' . $result['total'] . ' kavram</p></div>';

    if ($result['catalog'] === []) {
        $content .= '<div class="empty-state"><span class="empty-icon" aria-hidden="true">⌕</span>'
            . '<h3>Sonuç bulunamadı</h3><p>Arama sözcüğünü veya filtreleri değiştirip yeniden deneyebilirsin.</p>'
            . '<a class="text-link" href="/concepts">Tüm kavramları gör <span aria-hidden="true">→</span></a></div>';
    } else {
        $content .= '<div class="concept-grid">';
        foreach ($result['catalog'] as $concept) {
            $content .= '<article class="concept-card"><div class="card-topline"><span class="level level-'
                . $concept['difficulty'] . '">' . app_html_escape(app_difficulty_label($concept['difficulty'])) . '</span>'
                . '<span class="card-arrow" aria-hidden="true">↗</span></div><h3><a href="/concepts/'
                . rawurlencode($concept['slug']) . '">' . app_html_escape($concept['term']) . '</a></h3>'
                . '<p class="card-definition">' . app_html_escape($concept['definition']) . '</p>';
            if ($concept['topics'] !== []) {
                $content .= '<div class="topic-list">';
                foreach ($concept['topics'] as $topic) {
                    $content .= '<span class="topic-chip">' . app_html_escape($topic['name']) . '</span>';
                }
                $content .= '</div>';
            }
            if ($user !== null) {
                $isFavorite = in_array($concept['concept_id'], $favoriteIds, true);
                $content .= app_render_favorite_form(
                    $concept['concept_id'],
                    $isFavorite ? 'remove' : 'add',
                    $isFavorite ? 'Favorilerden çıkar' : 'Favorilere ekle',
                );
            }
            $content .= '<a class="card-link" href="/concepts/' . rawurlencode($concept['slug']) . '">Kavramı incele <span aria-hidden="true">→</span></a></article>';
        }
        $content .= '</div>';
        if ($result['page_count'] > 1) {
            $content .= '<nav class="pagination" aria-label="Katalog sayfaları">';
            for ($pageNumber = 1; $pageNumber <= $result['page_count']; $pageNumber++) {
                $pageQuery = [
                    'q' => $filters['q'],
                    'topic' => $filters['topic'],
                    'difficulty' => $filters['difficulty'] ?? '',
                    'language' => $filters['language'],
                    'page' => $pageNumber,
                ];
                $active = $pageNumber === $filters['page'] ? ' aria-current="page"' : '';
                $content .= '<a' . $active . ' href="/concepts?' . app_html_escape(http_build_query($pageQuery)) . '">'
                    . $pageNumber . '</a>';
            }
            $content .= '</nav>';
        }
    }

    $content .= '</div></section></main>';

    return app_render_page('Yazılım Terimleri Sözlüğü', $content);
}

function app_render_concept_detail(PDO $pdo, string $slug): array
{
    $concept = app_get_concept_detail($pdo, $slug);
    if ($concept === null) {
        return app_render_page(
            'Kavram bulunamadı',
            '<main class="page-shell"><section class="empty-state not-found"><span class="empty-icon" aria-hidden="true">404</span>'
                . '<h1>Bu kavramı bulamadık.</h1><p>Bağlantı hatalı olabilir veya kavram artık yayımlanmıyor olabilir.</p>'
                . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
            404,
        );
    }

    $user = app_current_user();
    $isFavorite = $user !== null
        && in_array($concept['id'], app_get_user_favorite_ids($pdo, $user['user_id']), true);

    $content = '<main class="page-shell detail-shell"><a class="back-link" href="/concepts"><span aria-hidden="true">←</span> Kataloğa dön</a>'
        . '<section class="detail-hero"><div><p class="eyebrow">KAVRAM AYRINTISI</p><h1>'
        . app_html_escape($concept['translations'][0]['term']) . '</h1><span class="level level-'
        . $concept['difficulty'] . '">' . app_html_escape(app_difficulty_label($concept['difficulty'])) . '</span></div>'
        . '<div class="detail-symbol" aria-hidden="true">&lt;/&gt;</div></section>';

    if ($user !== null) {
        $content .= '<div class="detail-favorite">' . app_render_favorite_form(
            $concept['id'],
            $isFavorite ? 'remove' : 'add',
            $isFavorite ? 'Favorilerden çıkar' : 'Favorilere ekle',
        ) . '</div>';
    }

    if ($concept['topics'] !== []) {
        $content .= '<section class="detail-section topic-section"><div class="section-heading"><span class="section-kicker">01</span>'
            . '<h2>İlgili konular</h2></div><div class="topic-list">';
        foreach ($concept['topics'] as $topic) {
            $content .= '<span class="topic-chip">' . app_html_escape($topic['name'])
                . '<span class="topic-language">' . app_html_escape($topic['native_name']) . '</span></span>';
        }
        $content .= '</div></section>';
    }

    $content .= '<section class="detail-section"><div class="section-heading"><span class="section-kicker">02</span>'
        . '<h2>Karşılıklar ve açıklamalar</h2></div><div class="translation-grid">';
    foreach ($concept['translations'] as $translation) {
        $content .= '<article class="translation-card"><div class="translation-language"><span class="language-dot" aria-hidden="true"></span>'
            . app_html_escape($translation['native_name']) . '</div><h3>' . app_html_escape($translation['term'])
            . '</h3><p>' . nl2br(app_html_escape($translation['definition'])) . '</p></article>';
    }
    $content .= '</div></section>';

    if ($concept['examples'] !== []) {
        $content .= '<section class="detail-section"><div class="section-heading"><span class="section-kicker">03</span>'
            . '<h2>Kullanım örnekleri</h2></div><div class="examples-list">';
        foreach ($concept['examples'] as $example) {
            $content .= '<article class="example-card"><div class="example-meta"><span>Örnek '
                . (int) $example['display_order'] . '</span><span class="language-label">'
                . app_html_escape($example['native_name']) . '</span></div><p class="example-text">“'
                . nl2br(app_html_escape($example['example_text'])) . '”</p>';
            if ($example['usage_note'] !== null && $example['usage_note'] !== '') {
                $content .= '<p class="usage-note">' . nl2br(app_html_escape($example['usage_note'])) . '</p>';
            }
            $content .= '</article>';
        }
        $content .= '</div></section>';
    }

    $content .= '</main>';

    return app_render_page($concept['translations'][0]['term'], $content);
}
