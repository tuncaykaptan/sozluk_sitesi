<?php

declare(strict_types=1);

$sourceDirectory = getenv('APP_SOURCE_DIR') ?: dirname(__DIR__);
require $sourceDirectory . '/app/routes.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.use_trans_sid', '0');
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && strtolower((string) $_SERVER['HTTPS']) !== 'off';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps || getenv('APP_ENV') === 'production',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$response = app_response_for_request(
    strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    is_string($requestPath) ? $requestPath : '/',
    $_GET,
    null,
    $_POST,
);

http_response_code($response['status']);
header('Content-Type: ' . $response['content_type']);
foreach ($response['headers'] ?? [] as $name => $value) {
    header($name . ': ' . $value);
}
echo $response['body'];
