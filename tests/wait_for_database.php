<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/database.php';

$attemptLimit = 30;
$lastConnectionError = null;

for ($attempt = 1; $attempt <= $attemptLimit; $attempt++) {
    try {
        $pdo = app_database_connection();
        $pdo->query('SELECT 1');
        echo "Application database connection is ready.\n";
        exit(0);
    } catch (PDOException $error) {
        $lastConnectionError = $error;
        usleep(500_000);
    }
}

throw new RuntimeException(
    'The application database connection did not become ready in time.',
    0,
    $lastConnectionError,
);
