<?php

declare(strict_types=1);

/** Create a connection from environment settings or a private hosting config file. */
function app_database_connection(): PDO
{
    $localConfig = app_read_database_local_config(__DIR__ . '/database.local.php');
    $host = getenv('DB_HOST') ?: (string) ($localConfig['host'] ?? 'db');
    $port = getenv('DB_PORT') ?: (string) ($localConfig['port'] ?? '3306');
    $database = getenv('DB_NAME') ?: (string) ($localConfig['name'] ?? 'sozluk');
    $username = getenv('DB_USER') ?: (string) ($localConfig['user'] ?? 'sozluk_app');
    $password = getenv('DB_PASSWORD');

    if ($password === false || $password === '') {
        $password = $localConfig['password'] ?? '';
    }

    if (!is_string($password) || $password === '') {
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

/** @return array{host?: string, port?: string, name?: string, user?: string, password?: string} */
function app_read_database_local_config(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    $config = require $path;
    if (!is_array($config)) {
        throw new RuntimeException('Local database configuration must return an array.');
    }

    foreach (['host', 'port', 'name', 'user', 'password'] as $key) {
        if (isset($config[$key]) && !is_string($config[$key])) {
            throw new RuntimeException('Local database configuration values must be strings.');
        }
    }

    return $config;
}
