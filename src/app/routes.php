<?php

declare(strict_types=1);

/** @return array{status: int, content_type: string, body: string} */
function app_response_for_path(string $path): array
{
    if ($path === '/health') {
        return [
            'status' => 200,
            'content_type' => 'application/json; charset=utf-8',
            'body' => json_encode(['status' => 'ok'], JSON_THROW_ON_ERROR),
        ];
    }

    return [
        'status' => 200,
        'content_type' => 'text/html; charset=utf-8',
        'body' => <<<'HTML'
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Yazılım Terimleri Sözlüğü</title>
</head>
<body>
    <main>
        <h1>Yazılım Terimleri Sözlüğü</h1>
        <p>Yazılım kavramlarını öğrenme uygulaması için ilk yerel iskelet hazır.</p>
    </main>
</body>
</html>
HTML,
    ];
}
