<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_cookies', '0');
    session_id('sozluk-auth-test-' . bin2hex(random_bytes(12)));
    session_start();
}

$_SESSION = [];
$pdo = app_database_connection();
$suffix = bin2hex(random_bytes(6));
$email = 'auth-' . $suffix . '@example.test';
$password = 'Local-Test-Pass-42';
$userId = null;

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$csrf = static function (): string {
    return app_csrf_token();
};

try {
    $registerPage = app_response_for_request('GET', '/auth/register');
    $assert($registerPage['status'] === 200, 'The registration form should be available in Turkish.');
    $assert(str_contains($registerPage['body'], 'Üye ol'), 'The registration page should use Turkish interface text.');
    $assert(str_contains($registerPage['body'], 'name="_csrf_token"'), 'The registration form should include a CSRF token.');

    $invalidCsrf = app_response_for_request('POST', '/auth/register', [], $pdo, [
        '_csrf_token' => 'invalid',
        'display_name' => 'Test Member',
        'email' => $email,
        'password' => $password,
        'password_confirm' => $password,
    ]);
    $assert($invalidCsrf['status'] === 400, 'Registration should reject a missing or invalid CSRF token.');

    $mismatchedPasswords = app_response_for_request('POST', '/auth/register', [], $pdo, [
        '_csrf_token' => $csrf(),
        'display_name' => 'Test Member',
        'email' => $email,
        'password' => $password,
        'password_confirm' => 'a-different-password',
    ]);
    $assert($mismatchedPasswords['status'] === 422, 'Registration should reject mismatched password confirmation.');
    $assert(app_find_auth_account($pdo, $email) === null, 'Invalid registration must not create a database account.');

    $sessionBeforeRegistration = session_id();
    $registration = app_response_for_request('POST', '/auth/register', [], $pdo, [
        '_csrf_token' => $csrf(),
        'display_name' => 'Auth Integration Member',
        'email' => $email,
        'password' => $password,
        'password_confirm' => $password,
        'role_code' => 'admin',
        'role_id' => '2',
    ]);
    $assert($registration['status'] === 303, 'Valid registration should redirect to the catalog.');
    $assert(($registration['headers']['Location'] ?? '') === '/concepts', 'Registration should redirect to the catalog.');
    $assert(session_id() !== $sessionBeforeRegistration, 'Registration should renew the session identifier.');
    $assert(($_SESSION['role_code'] ?? null) === 'member', 'Public registration must always create a normal member.');
    $assert(app_current_user() !== null, 'Successful registration should sign the member in.');
    $userId = (int) $_SESSION['user_id'];
    $memberPage = app_response_for_request('GET', '/concepts', [], $pdo);
    $assert(str_contains($memberPage['body'], 'Merhaba, Auth Integration Member'), 'The header should show the signed-in member.');
    $assert(str_contains($memberPage['body'], 'action="/auth/logout"'), 'The signed-in header should offer a CSRF-protected logout form.');
    $assert(!str_contains($memberPage['body'], 'href="/admin"'), 'A member must not see the admin navigation link.');

    $memberAdminPage = app_response_for_request('GET', '/admin');
    $assert($memberAdminPage['status'] === 403, 'A signed-in member must not access the administrator area.');

    $account = app_find_auth_account($pdo, $email);
    $assert($account !== null, 'The authentication routine should find the registered account.');
    $assert(password_verify($password, $account['password_hash']), 'The stored password must be a password_hash result.');

    $logoutSessionBefore = session_id();
    $logout = app_response_for_request('POST', '/auth/logout', [], $pdo, ['_csrf_token' => $csrf()]);
    $assert($logout['status'] === 303, 'A valid logout request should redirect.');
    $assert(app_current_user() === null, 'Logout should clear the authenticated session.');
    $assert(session_id() !== $logoutSessionBefore, 'Logout should invalidate and renew the session identifier.');

    $adminGuest = app_response_for_request('GET', '/admin');
    $assert($adminGuest['status'] === 303, 'An unauthenticated visitor should be sent to login before the admin page.');
    $assert(($adminGuest['headers']['Location'] ?? '') === '/auth/login', 'Admin guest redirect should point to login.');

    $loginPage = app_response_for_request('GET', '/auth/login');
    $assert($loginPage['status'] === 200, 'The login form should be available.');
    $loginCsrf = $csrf();
    $unknownLogin = app_response_for_request('POST', '/auth/login', [], $pdo, [
        '_csrf_token' => $loginCsrf,
        'email' => 'missing-' . $suffix . '@example.test',
        'password' => 'wrong-password-42',
    ]);
    $assert($unknownLogin['status'] === 401, 'An unknown account should be rejected with the generic login status.');

    $failedLogin = app_response_for_request('POST', '/auth/login', [], $pdo, [
        '_csrf_token' => $loginCsrf,
        'email' => $email,
        'password' => 'wrong-password-42',
    ]);
    $assert($failedLogin['status'] === 401, 'An incorrect password should be rejected with a generic message.');
    $genericLoginMessage = 'E-posta veya parola hatalı. Hesap devre dışı da olabilir.';
    $assert(str_contains($unknownLogin['body'], $genericLoginMessage), 'Unknown accounts should receive the generic login message.');
    $assert(str_contains($failedLogin['body'], $genericLoginMessage), 'Incorrect passwords should receive the generic login message.');
    $assert(!str_contains($failedLogin['body'], 'wrong-password-42'), 'The login form must not echo a submitted password.');
    $assert(app_current_user() === null, 'A failed login must not create an authenticated session.');

    $disabledAccount = [
        'user_id' => $userId,
        'display_name' => 'Auth Integration Member',
        'role_code' => 'member',
        'status' => 'disabled',
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ];
    $assert(app_verify_auth_account($disabledAccount, $password) === null, 'A disabled account must not authenticate.');

    $sessionBeforeLogin = session_id();
    $login = app_response_for_request('POST', '/auth/login', [], $pdo, [
        '_csrf_token' => $csrf(),
        'email' => strtoupper($email),
        'password' => $password,
        'role_code' => 'admin',
    ]);
    $assert($login['status'] === 303, 'Valid credentials should sign the member in.');
    $assert(session_id() !== $sessionBeforeLogin, 'Login should renew the session identifier.');
    $assert(($_SESSION['role_code'] ?? null) === 'member', 'A role supplied in the login form must be ignored.');

    $invalidLogout = app_response_for_request('POST', '/auth/logout', [], $pdo, ['_csrf_token' => 'invalid']);
    $assert($invalidLogout['status'] === 400, 'Logout should reject an invalid CSRF token.');
    $assert(app_current_user() !== null, 'A rejected logout must preserve the authenticated session.');

    $_SESSION['role_code'] = 'admin';
    $adminPage = app_response_for_request('GET', '/admin');
    $assert($adminPage['status'] === 200, 'An authenticated administrator should pass the role gate.');
    $assert(str_contains($adminPage['body'], 'href="/admin"'), 'The administrator header should expose the admin link.');

    $duplicateRegistration = app_response_for_request('GET', '/auth/register');
    $assert($duplicateRegistration['status'] === 303, 'An authenticated user should not reopen registration.');
    app_end_authenticated_session();
    $registerPage = app_response_for_request('GET', '/auth/register');
    $duplicate = app_response_for_request('POST', '/auth/register', [], $pdo, [
        '_csrf_token' => $csrf(),
        'display_name' => 'Another Member',
        'email' => $email,
        'password' => 'Another-Test-Pass-43',
        'password_confirm' => 'Another-Test-Pass-43',
    ]);
    $assert($duplicate['status'] === 422, 'A duplicate email should be rejected with a Turkish validation message.');

} finally {
    app_end_authenticated_session();
    if ($userId !== null) {
        $deleteUser = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
        $deleteUser->execute([$userId]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

echo "Account, session, CSRF, and role integration checks passed.\n";
