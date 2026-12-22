<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';

$response = app_response_for_path('/health');
$payload = json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);

if ($response['status'] !== 200 || $payload !== ['status' => 'ok']) {
    throw new RuntimeException('Health endpoint response is incorrect.');
}

echo "Health endpoint test passed.\n";
