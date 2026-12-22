<?php

declare(strict_types=1);

/** Create a connection using the database settings supplied by the environment. */
function app_database_connection(): PDO
{
    $host = getenv('DB_HOST') ?: 'db';
    $port = getenv('DB_PORT') ?: '3306';
    $database = getenv('DB_NAME') ?: 'sozluk';
    $username = getenv('DB_USER') ?: 'sozluk_app';
    $password = getenv('DB_PASSWORD');

    if ($password === false || $password === '') {
        throw new RuntimeException('Database configuration is incomplete.');
    }

    return new PDO(
        sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $database),
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ],
    );
}
