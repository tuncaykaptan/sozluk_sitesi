<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/concepts.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/favorites.php';

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_response_for_request(
    string $method,
    string $path,
    array $query = [],
    ?PDO $pdo = null,
    array $post = [],
): array {
    if ($method === 'GET' && $path === '/health') {
        return [
            'status' => 200,
            'content_type' => 'application/json; charset=utf-8',
            'body' => json_encode(['status' => 'ok'], JSON_THROW_ON_ERROR),
        ];
    }

    try {
        if ($method === 'GET' && $path === '/auth/register') {
            if (app_current_user() !== null) {
                return app_redirect('/concepts');
            }
            return app_render_registration_form();
        }

        if ($method === 'GET' && $path === '/auth/login') {
            if (app_current_user() !== null) {
                return app_redirect('/concepts');
            }
            return app_render_login_form(loggedOut: ($query['status'] ?? '') === 'logged-out');
        }

        if ($method === 'POST' && $path === '/auth/register') {
            if (app_current_user() !== null) {
                return app_redirect('/concepts');
            }
            $pdo ??= app_database_connection();
            return app_handle_registration($pdo, $post);
        }

        if ($method === 'POST' && $path === '/auth/login') {
            if (app_current_user() !== null) {
                return app_redirect('/concepts');
            }
            $pdo ??= app_database_connection();
            return app_handle_login($pdo, $post);
        }

        if ($method === 'POST' && $path === '/auth/logout') {
            return app_handle_logout($post);
        }

        if ($method === 'POST' && preg_match('#^/favorites/([1-9][0-9]{0,18})$#', $path, $matches) === 1) {
            if (app_current_user() === null) {
                return app_redirect('/auth/login');
            }
            $conceptId = filter_var($matches[1], FILTER_VALIDATE_INT);
            if ($conceptId === false || $conceptId < 1) {
                return app_render_page(
                    'Kavram bulunamadı',
                    '<main class="page-shell"><section class="empty-state not-found"><h1>Bu kavram bulunamadı.</h1>'
                        . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
                    404,
                );
            }
            $pdo ??= app_database_connection();
            return app_handle_favorite_action($pdo, $conceptId, $post);
        }

        if ($method === 'GET' && $path === '/me/favorites') {
            $user = app_current_user();
            if ($user === null) {
                return app_redirect('/auth/login');
            }
            $pdo ??= app_database_connection();
            return app_render_favorites($pdo, $user['user_id'], $query);
        }

        if ($method === 'GET' && $path === '/admin') {
            $user = app_current_user();
            if ($user === null) {
                return app_redirect('/auth/login');
            }
            if ($user['role_code'] !== 'admin') {
                return app_render_page(
                    'Erişim reddedildi',
                    '<main class="page-shell"><section class="empty-state not-found"><span class="empty-icon" aria-hidden="true">403</span>'
                        . '<h1>Bu bölüme erişim iznin yok.</h1><p>Yönetim bölümü yalnızca yöneticilere açıktır.</p>'
                        . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
                    403,
                );
            }

            return app_render_page(
                'Yönetim alanı',
                '<main class="page-shell"><section class="auth-card admin-placeholder"><p class="eyebrow">YÖNETİM</p>'
                    . '<h1>Yönetici erişimi doğrulandı.</h1><p class="auth-intro">İçerik yönetim ekranları sonraki aşamada eklenecek.</p>'
                    . '<a class="button-link" href="/concepts">Sözlüğe dön</a></section></main>',
            );
        }

        if ($method !== 'GET') {
            return app_render_page(
                'İstek desteklenmiyor',
                '<main class="page-shell"><section class="empty-state"><h1>Bu istek desteklenmiyor.</h1>'
                    . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
                405,
            );
        }

        $isCatalogPath = $path === '/' || $path === '/concepts';
        $isConceptDetailPath = preg_match('#^/concepts/([^/]+)$#', $path) === 1;
        if (!$isCatalogPath && !$isConceptDetailPath) {
            return app_render_page(
                'Sayfa bulunamadı',
                '<main class="page-shell"><section class="empty-state not-found"><span class="empty-icon" aria-hidden="true">404</span>'
                    . '<h1>Bu sayfayı bulamadık.</h1><a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
                404,
            );
        }

        $pdo ??= app_database_connection();
        if ($isCatalogPath) {
            return app_render_catalog($pdo, $query);
        }

        if (preg_match('#^/concepts/([^/]+)$#', $path, $matches) === 1) {
            return app_render_concept_detail($pdo, rawurldecode($matches[1]));
        }
    } catch (Throwable) {
        return app_render_page(
            'İşlem tamamlanamadı',
            '<main class="page-shell"><section class="empty-state"><span class="empty-icon" aria-hidden="true">!</span>'
                . '<h1>İstek şu anda tamamlanamıyor.</h1><p>Biraz sonra yeniden deneyebilirsin.</p>'
                . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
            503,
        );
    }

    return app_render_page(
        'Sayfa bulunamadı',
        '<main class="page-shell"><section class="empty-state not-found"><h1>Bu sayfayı bulamadık.</h1>'
            . '<a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
        404,
    );
}

/** Kept as a small compatibility helper for the original health test. */
function app_response_for_path(string $path): array
{
    return app_response_for_request('GET', $path);
}
