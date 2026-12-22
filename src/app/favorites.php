<?php

declare(strict_types=1);

/** @return list<int> */
function app_get_user_favorite_ids(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        'SELECT DISTINCT concept_id FROM vw_favorite_concepts WHERE user_id = :user_id'
    );
    $statement->execute(['user_id' => $userId]);

    return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
}

/** @return list<array{concept_id: int, slug: string, term: string, language_name: string, created_at: string}> */
function app_get_user_favorites(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        'SELECT favorite.concept_id, favorite.slug, favorite.term, favorite.created_at,
                language.code, language.native_name
         FROM vw_favorite_concepts favorite
         JOIN languages language ON language.language_id = favorite.language_id
         WHERE favorite.user_id = :user_id AND language.is_enabled = TRUE
         ORDER BY favorite.created_at DESC,
                  CASE WHEN language.code = \'tr\' THEN 0 ELSE 1 END,
                  language.native_name'
    );
    $statement->execute(['user_id' => $userId]);

    $favorites = [];
    $seenConcepts = [];
    foreach ($statement->fetchAll() as $row) {
        $conceptId = (int) $row['concept_id'];
        if (isset($seenConcepts[$conceptId])) {
            continue;
        }
        $seenConcepts[$conceptId] = true;
        $favorites[] = [
            'concept_id' => $conceptId,
            'slug' => (string) $row['slug'],
            'term' => (string) $row['term'],
            'language_name' => (string) $row['native_name'],
            'created_at' => (string) $row['created_at'],
        ];
    }

    return $favorites;
}

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_handle_favorite_action(PDO $pdo, int $conceptId, array $post): array
{
    $user = app_current_user();
    if ($user === null) {
        return app_redirect('/auth/login');
    }

    if (!app_has_valid_csrf_token($post)) {
        return app_render_page(
            'İstek doğrulanamadı',
            '<main class="page-shell"><section class="empty-state"><h1>İstek doğrulanamadı.</h1>'
                . '<p>Sayfayı yenileyip yeniden dene.</p><a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
            400,
        );
    }

    $action = app_scalar_post_value($post['_action'] ?? '');
    if (!in_array($action, ['add', 'remove'], true)) {
        return app_render_page(
            'İşlem geçersiz',
            '<main class="page-shell"><section class="empty-state"><h1>Favori işlemi geçersiz.</h1>'
                . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
            400,
        );
    }

    $conceptStatement = $pdo->prepare(
        "SELECT slug FROM concepts WHERE concept_id = :concept_id AND status = 'published' LIMIT 1"
    );
    $conceptStatement->execute(['concept_id' => $conceptId]);
    $slug = $conceptStatement->fetchColumn();
    if ($slug === false) {
        return app_render_page(
            'Kavram bulunamadı',
            '<main class="page-shell"><section class="empty-state not-found"><h1>Bu kavram bulunamadı.</h1>'
                . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
            404,
        );
    }

    $procedure = $action === 'add' ? 'sp_add_favorite' : 'sp_remove_favorite';
    $statement = $pdo->prepare('CALL ' . $procedure . '(?, ?)');
    $statement->execute([$user['user_id'], $conceptId]);
    $statement->closeCursor();

    return app_redirect('/me/favorites?status=' . ($action === 'add' ? 'added' : 'removed'));
}

/** @return array{status: int, content_type: string, body: string} */
function app_render_favorites(PDO $pdo, int $userId, array $query = []): array
{
    $favorites = app_get_user_favorites($pdo, $userId);
    $status = app_scalar_query_value($query['status'] ?? '');
    $notice = match ($status) {
        'added' => 'Kavram favorilerine eklendi.',
        'removed' => 'Kavram favorilerinden çıkarıldı.',
        default => '',
    };

    $content = '<main class="page-shell favorites-shell"><a class="back-link" href="/concepts">'
        . '<span aria-hidden="true">←</span> Kataloğa dön</a><section class="favorites-heading">'
        . '<p class="eyebrow">KİŞİSEL LİSTEN</p><h1>Favori kavramların</h1>'
        . '<p>Tekrar çalışmak istediğin yazılım terimleri burada.</p></section>';
    if ($notice !== '') {
        $content .= '<div class="auth-success" role="status">' . app_html_escape($notice) . '</div>';
    }

    if ($favorites === []) {
        $content .= '<section class="empty-state"><span class="empty-icon" aria-hidden="true">♡</span>'
            . '<h2>Henüz favorin yok</h2><p>Katalogda bir kavramın yanındaki yıldız düğmesiyle listene ekleyebilirsin.</p>'
            . '<a class="button-link" href="/concepts">Kavramları keşfet</a></section>';
    } else {
        $content .= '<section class="favorite-list" aria-label="Favori kavramlar">';
        foreach ($favorites as $favorite) {
            $content .= '<article class="favorite-item"><div><span class="favorite-language">'
                . app_html_escape($favorite['language_name']) . '</span><h2><a href="/concepts/'
                . rawurlencode($favorite['slug']) . '">' . app_html_escape($favorite['term']) . '</a></h2></div>'
                . app_render_favorite_form($favorite['concept_id'], 'remove', 'Favorilerden çıkar') . '</article>';
        }
        $content .= '</section>';
    }

    $content .= '</main>';
    return app_render_page('Favori kavramların', $content);
}

function app_render_favorite_form(int $conceptId, string $action, string $label): string
{
    return '<form class="favorite-form" action="/favorites/' . $conceptId . '" method="post">'
        . '<input type="hidden" name="_csrf_token" value="' . app_html_escape(app_csrf_token()) . '">'
        . '<input type="hidden" name="_action" value="' . app_html_escape($action) . '">'
        . '<button class="favorite-button" type="submit" aria-label="' . app_html_escape($label) . '">'
        . '<span aria-hidden="true">' . ($action === 'remove' ? '★' : '☆') . '</span> '
        . app_html_escape($label) . '</button></form>';
}
