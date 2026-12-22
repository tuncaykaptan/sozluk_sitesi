<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/concepts.php';

/** @return array{status: int, content_type: string, body: string} */
function app_response_for_request(string $method, string $path, array $query = [], ?PDO $pdo = null): array
{
    if ($method === 'GET' && $path === '/health') {
        return [
            'status' => 200,
            'content_type' => 'application/json; charset=utf-8',
            'body' => json_encode(['status' => 'ok'], JSON_THROW_ON_ERROR),
        ];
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

    try {
        $pdo ??= app_database_connection();
        if ($isCatalogPath) {
            return app_render_catalog($pdo, $query);
        }

        if (preg_match('#^/concepts/([^/]+)$#', $path, $matches) === 1) {
            return app_render_concept_detail($pdo, rawurldecode($matches[1]));
        }

    } catch (Throwable) {
        return app_render_page(
            'Veritabanı bağlantısı kurulamadı',
            '<main class="page-shell"><section class="empty-state"><span class="empty-icon" aria-hidden="true">!</span>'
                . '<h1>Sözlüğe şu anda ulaşılamıyor.</h1><p>Biraz sonra yeniden deneyebilirsin.</p></section></main>',
            503,
        );
    }
}

/** Kept as a small compatibility helper for the original health test. */
function app_response_for_path(string $path): array
{
    return app_response_for_request('GET', $path);
}
