<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';

$response = app_response_for_path('/health');
$payload = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);

if ($response['status'] !== 200 || $payload !== ['status' => 'ok']) {
    throw new RuntimeException('Health endpoint response is incorrect.');
}

$unknownRoute = app_response_for_request('GET', '/does-not-exist');
if ($unknownRoute['status'] !== 404 || !str_contains($unknownRoute['body'], 'Bu sayfayı bulamadık.')) {
    throw new RuntimeException('An unknown route should return a Turkish 404 page without database access.');
}

$unsupportedMethod = app_response_for_request('POST', '/concepts');
if ($unsupportedMethod['status'] !== 405) {
    throw new RuntimeException('Catalog routes should reject unsupported HTTP methods.');
}

echo "Health and basic route tests passed.\n";
