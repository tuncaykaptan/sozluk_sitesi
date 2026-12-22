<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/database.php';
require_once __DIR__ . '/../app/mvp_seed_importer.php';

$path = $argv[1] ?? __DIR__ . '/../database/seeds/mvp_content.json';

try {
    $data = app_load_mvp_seed($path);
    $result = app_import_mvp_seed(app_database_connection(), $data);
    fwrite(STDOUT, sprintf(
        "İçerik içe aktarıldı: %d konu, %d kavram, %d quiz, %d soru.\n",
        $result['topics'],
        $result['concepts'],
        $result['quizzes'],
        $result['questions'],
    ));
} catch (JsonException | InvalidArgumentException | RuntimeException $error) {
    fwrite(STDERR, 'İçe aktarma durduruldu: ' . $error->getMessage() . "\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "İçe aktarma başarısız oldu; veritabanı değişikliği geri alındı.\n");
    exit(1);
}
