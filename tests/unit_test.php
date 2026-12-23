<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$validRegistration = app_validate_registration([
    'display_name' => 'Ada Lovelace',
    'email' => 'Ada@example.test',
    'password' => 'Valid-Unit-Pass-42',
    'password_confirm' => 'Valid-Unit-Pass-42',
]);
$assert($validRegistration['errors'] === [], 'Valid registration data should pass pure validation.');
$assert($validRegistration['email'] === 'ada@example.test', 'Registration validation should normalize email case.');

$invalidRegistration = app_validate_registration([
    'display_name' => 'A',
    'email' => 'not-an-email',
    'password' => 'short',
    'password_confirm' => 'different',
]);
$assert(count($invalidRegistration['errors']) >= 4, 'Invalid registration fields should produce validation errors.');

$account = [
    'user_id' => 17,
    'display_name' => 'Unit Member',
    'role_code' => 'member',
    'status' => 'active',
    'password_hash' => password_hash('Valid-Unit-Pass-42', PASSWORD_DEFAULT),
];
$verified = app_verify_auth_account($account, 'Valid-Unit-Pass-42');
$assert($verified !== null && $verified['user_id'] === 17, 'A valid active account should verify.');
$assert(app_verify_auth_account($account, 'wrong-password') === null, 'An incorrect password should fail verification.');
$disabledAccount = $account;
$disabledAccount['status'] = 'disabled';
$assert(app_verify_auth_account($disabledAccount, 'Valid-Unit-Pass-42') === null, 'A disabled account should fail verification.');

$databaseConfigPath = sys_get_temp_dir() . '/sozluk-unit-config-' . bin2hex(random_bytes(6)) . '.php';
try {
    file_put_contents($databaseConfigPath, "<?php return ['host' => 'localhost', 'password' => 'sample'];\n");
    $databaseConfig = app_read_database_local_config($databaseConfigPath);
    $assert($databaseConfig['host'] === 'localhost' && $databaseConfig['password'] === 'sample', 'A private PHP database config should be readable.');

    file_put_contents($databaseConfigPath, "<?php return 'invalid';\n");
    try {
        app_read_database_local_config($databaseConfigPath);
        $assert(false, 'A malformed database config should be rejected.');
    } catch (RuntimeException) {
        // Expected: invalid local config must fail closed.
    }
} finally {
    if (is_file($databaseConfigPath)) {
        unlink($databaseConfigPath);
    }
}

$logPath = sys_get_temp_dir() . '/sozluk-unit-log-' . bin2hex(random_bytes(6)) . '.log';
$previousErrorLog = ini_get('error_log');
try {
    ini_set('error_log', $logPath);
    app_log_internal_failure('GET', '/concepts/private-id', new RuntimeException('database password should not be logged'));
    $log = file_get_contents($logPath);
    $assert(is_string($log) && str_contains($log, 'method=GET route=/concepts error=RuntimeException'), 'Internal failures should be logged with a safe route category and exception type.');
    $assert(!str_contains($log, 'private-id') && !str_contains($log, 'database password'), 'Logs must exclude resource identifiers and exception messages.');
} finally {
    ini_set('error_log', is_string($previousErrorLog) ? $previousErrorLog : '');
    if (is_file($logPath)) {
        unlink($logPath);
    }
}

echo "Pure logic and safe logging unit checks passed.\n";
