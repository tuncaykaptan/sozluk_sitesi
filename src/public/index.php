<?php

declare(strict_types=1);

$sourceDirectory = getenv('APP_SOURCE_DIR') ?: dirname(__DIR__);
require $sourceDirectory . '/app/routes.php';

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$response = app_response_for_request(
    strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
    is_string($requestPath) ? $requestPath : '/',
    $_GET,
);

http_response_code($response['status']);
header('Content-Type: ' . $response['content_type']);
echo $response['body'];
