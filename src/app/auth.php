<?php

declare(strict_types=1);

/** @return array{user_id: int, display_name: string, role_code: string, status: string, password_hash: string}|null */
function app_find_auth_account(PDO $pdo, string $email): ?array
{
    $statement = $pdo->prepare('CALL sp_auth_user_by_email(?)');
    $statement->execute([$email]);
    $account = $statement->fetch();
    $statement->closeCursor();

    if ($account === false) {
        return null;
    }

    return [
        'user_id' => (int) $account['user_id'],
        'display_name' => (string) $account['display_name'],
        'role_code' => (string) $account['role_code'],
        'status' => (string) $account['status'],
        'password_hash' => (string) $account['password_hash'],
    ];
}

/** @param array{user_id: int, display_name: string, role_code: string, status: string, password_hash: string}|null $account
 * @return array{user_id: int, display_name: string, role_code: string}|null
 */
function app_verify_auth_account(?array $account, string $password): ?array
{
    static $dummyHash = null;
    $dummyHash ??= password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);

    $storedHash = $account['password_hash'] ?? $dummyHash;
    $passwordMatches = password_verify($password, $storedHash);
    if (
        $account === null
        || !$passwordMatches
        || $account['status'] !== 'active'
        || !in_array($account['role_code'], ['member', 'admin'], true)
    ) {
        return null;
    }

    return [
        'user_id' => $account['user_id'],
        'display_name' => $account['display_name'],
        'role_code' => $account['role_code'],
    ];
}

/** @return array{user_id: int, display_name: string, role_code: string}|null */
function app_authenticate(PDO $pdo, string $email, string $password): ?array
{
    $account = app_find_auth_account($pdo, $email);
    return app_verify_auth_account($account, $password);
}

/** @return array{display_name: string, email: string, password: string, password_confirm: string, errors: list<string>} */
function app_validate_registration(array $post): array
{
    $displayName = trim(app_scalar_post_value($post['display_name'] ?? ''));
    $email = strtolower(trim(app_scalar_post_value($post['email'] ?? '')));
    $password = app_scalar_post_value($post['password'] ?? '');
    $passwordConfirm = app_scalar_post_value($post['password_confirm'] ?? '');
    $errors = [];

    if (preg_match('/\A.{2,100}\z/us', $displayName) !== 1 || preg_match('/[\p{Cc}]/u', $displayName) === 1) {
        $errors[] = 'Ad soyad 2 ile 100 karakter arasında olmalı.';
    }
    if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'Geçerli bir e-posta adresi yaz.';
    }
    if (strlen($password) < 12 || strlen($password) > 72) {
        $errors[] = 'Parolan 12 ile 72 bayt arasında olmalı.';
    }
    if (!hash_equals($password, $passwordConfirm)) {
        $errors[] = 'Parola tekrarı eşleşmiyor.';
    }

    return [
        'display_name' => $displayName,
        'email' => $email,
        'password' => $password,
        'password_confirm' => $passwordConfirm,
        'errors' => $errors,
    ];
}

function app_csrf_token(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('An active session is required to create a CSRF token.');
    }

    $token = $_SESSION['_csrf_token'] ?? null;
    if (!is_string($token) || strlen($token) !== 64) {
        $token = bin2hex(random_bytes(32));
        $_SESSION['_csrf_token'] = $token;
    }

    return $token;
}

function app_has_valid_csrf_token(array $post): bool
{
    $expected = $_SESSION['_csrf_token'] ?? null;
    $provided = $post['_csrf_token'] ?? null;

    return is_string($expected)
        && is_string($provided)
        && hash_equals($expected, $provided);
}

/** @param array{user_id: int, display_name: string, role_code: string} $account */
function app_start_authenticated_session(array $account): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('An active session is required to sign in.');
    }
    if (!session_regenerate_id(true)) {
        throw new RuntimeException('The session identifier could not be renewed.');
    }

    $_SESSION = [
        'user_id' => $account['user_id'],
        'display_name' => $account['display_name'],
        'role_code' => $account['role_code'],
        '_csrf_token' => bin2hex(random_bytes(32)),
    ];
}

function app_end_authenticated_session(): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }

    $_SESSION = [];
    if (!session_regenerate_id(true)) {
        session_destroy();
    }
}

/** @return array{user_id: int, display_name: string, role_code: string}|null */
function app_current_user(): ?array
{
    if (session_status() !== PHP_SESSION_ACTIVE || !isset($_SESSION['user_id'])) {
        return null;
    }

    $userId = filter_var($_SESSION['user_id'], FILTER_VALIDATE_INT);
    $displayName = $_SESSION['display_name'] ?? null;
    $roleCode = $_SESSION['role_code'] ?? null;
    if ($userId === false || !is_string($displayName) || !is_string($roleCode)) {
        return null;
    }

    return [
        'user_id' => $userId,
        'display_name' => $displayName,
        'role_code' => $roleCode,
    ];
}

function app_user_has_role(string $roleCode): bool
{
    $user = app_current_user();
    return $user !== null && $user['role_code'] === $roleCode;
}

function app_scalar_post_value(mixed $value): string
{
    return is_string($value) ? $value : '';
}

function app_auth_navigation(): string
{
    $user = app_current_user();
    if ($user === null) {
        return '<nav class="account-nav" aria-label="Hesap"><a href="/auth/login">Giriş yap</a>'
            . '<a class="account-register-link" href="/auth/register">Üye ol</a></nav>';
    }

    $navigation = '<nav class="account-nav" aria-label="Hesap"><span class="header-user">Merhaba, '
        . app_html_escape($user['display_name']) . '</span>';
    $navigation .= '<a href="/me/favorites">Favorilerim</a>';
    $navigation .= '<a href="/quizzes">Testler</a><a href="/me/quiz-attempts">Test geçmişim</a>';
    if ($user['role_code'] === 'admin') {
        $navigation .= '<a href="/admin">Yönetim</a>';
    }
    $navigation .= '<form class="logout-form" action="/auth/logout" method="post">'
        . '<input type="hidden" name="_csrf_token" value="' . app_html_escape(app_csrf_token()) . '">'
        . '<button type="submit">Çıkış</button></form></nav>';

    return $navigation;
}

/** @param list<string> $errors */
function app_render_registration_form(array $errors = [], string $displayName = '', string $email = '', int $status = 200): array
{
    $content = '<main class="page-shell auth-shell"><section class="auth-card"><p class="eyebrow">YENİ HESAP</p>'
        . '<h1>Üye ol</h1><p class="auth-intro">Kavramlarını ve öğrenme ilerlemeni tek yerde takip etmeye başla.</p>';
    $content .= app_render_auth_errors($errors);
    $content .= '<form class="auth-form" action="/auth/register" method="post">'
        . '<input type="hidden" name="_csrf_token" value="' . app_html_escape(app_csrf_token()) . '">'
        . '<label for="display_name">Ad soyad</label><input id="display_name" name="display_name" type="text"'
        . ' autocomplete="name" minlength="2" maxlength="100" required value="' . app_html_escape($displayName) . '">'
        . '<label for="register_email">E-posta</label><input id="register_email" name="email" type="email"'
        . ' autocomplete="email" maxlength="254" required value="' . app_html_escape($email) . '">'
        . '<label for="register_password">Parola</label><input id="register_password" name="password" type="password"'
        . ' autocomplete="new-password" minlength="12" maxlength="72" required>'
        . '<label for="password_confirm">Parolayı tekrar yaz</label><input id="password_confirm" name="password_confirm"'
        . ' type="password" autocomplete="new-password" minlength="12" maxlength="72" required>'
        . '<button class="auth-submit" type="submit">Hesap oluştur</button></form>'
        . '<p class="auth-switch">Zaten hesabın var mı? <a href="/auth/login">Giriş yap</a></p></section></main>';

    return app_render_page('Üye ol', $content, $status);
}

/** @param list<string> $errors */
function app_render_login_form(array $errors = [], string $email = '', int $status = 200, bool $loggedOut = false): array
{
    $content = '<main class="page-shell auth-shell"><section class="auth-card"><p class="eyebrow">TEKRAR HOŞ GELDİN</p>'
        . '<h1>Giriş yap</h1><p class="auth-intro">Öğrenmeye kaldığın yerden devam et.</p>';
    if ($loggedOut) {
        $content .= '<div class="auth-success" role="status">Güvenli şekilde çıkış yaptın.</div>';
    }
    $content .= app_render_auth_errors($errors);
    $content .= '<form class="auth-form" action="/auth/login" method="post">'
        . '<input type="hidden" name="_csrf_token" value="' . app_html_escape(app_csrf_token()) . '">'
        . '<label for="login_email">E-posta</label><input id="login_email" name="email" type="email"'
        . ' autocomplete="username" maxlength="254" required value="' . app_html_escape($email) . '">'
        . '<label for="login_password">Parola</label><input id="login_password" name="password" type="password"'
        . ' autocomplete="current-password" maxlength="72" required>'
        . '<button class="auth-submit" type="submit">Giriş yap</button></form>'
        . '<p class="auth-switch">Henüz hesabın yok mu? <a href="/auth/register">Üye ol</a></p></section></main>';

    return app_render_page('Giriş yap', $content, $status);
}

/** @param list<string> $errors */
function app_render_auth_errors(array $errors): string
{
    if ($errors === []) {
        return '';
    }

    $items = '';
    foreach ($errors as $error) {
        $items .= '<li>' . app_html_escape($error) . '</li>';
    }

    return '<div class="auth-errors" role="alert"><ul>' . $items . '</ul></div>';
}

function app_redirect(string $location): array
{
    return [
        'status' => 303,
        'content_type' => 'text/plain; charset=utf-8',
        'body' => '',
        'headers' => ['Location' => $location],
    ];
}

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_handle_registration(PDO $pdo, array $post): array
{
    if (!app_has_valid_csrf_token($post)) {
        return app_render_registration_form(['Form süresi doldu veya istek doğrulanamadı. Yeniden dene.'], status: 400);
    }

    $registration = app_validate_registration($post);
    if ($registration['errors'] !== []) {
        return app_render_registration_form(
            $registration['errors'],
            $registration['display_name'],
            $registration['email'],
            422,
        );
    }

    try {
        $statement = $pdo->prepare('CALL sp_register_member(?, ?, ?)');
        $statement->execute([
            $registration['display_name'],
            $registration['email'],
            password_hash($registration['password'], PASSWORD_DEFAULT),
        ]);
        $account = $statement->fetch();
        $statement->closeCursor();
    } catch (PDOException $error) {
        if (($error->errorInfo[1] ?? null) === 1062) {
            return app_render_registration_form(
                ['Bu e-posta adresiyle kayıtlı bir hesap var. Giriş yapmayı deneyebilirsin.'],
                $registration['display_name'],
                $registration['email'],
                422,
            );
        }
        throw $error;
    }

    if ($account === false) {
        throw new RuntimeException('The registration routine did not return the new account.');
    }

    app_start_authenticated_session([
        'user_id' => (int) $account['user_id'],
        'display_name' => (string) $account['display_name'],
        'role_code' => (string) $account['role_code'],
    ]);

    return app_redirect('/concepts');
}

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_handle_login(PDO $pdo, array $post): array
{
    $email = strtolower(trim(app_scalar_post_value($post['email'] ?? '')));
    $password = app_scalar_post_value($post['password'] ?? '');
    if (!app_has_valid_csrf_token($post)) {
        return app_render_login_form(['Form süresi doldu veya istek doğrulanamadı. Yeniden dene.'], $email, 400);
    }

    $account = null;
    if (strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false && strlen($password) <= 72) {
        $account = app_authenticate($pdo, $email, $password);
    } else {
        app_verify_auth_account(null, $password);
    }

    if ($account === null) {
        return app_render_login_form(['E-posta veya parola hatalı. Hesap devre dışı da olabilir.'], $email, 401);
    }

    app_start_authenticated_session($account);
    return app_redirect('/concepts');
}

/** @return array{status: int, content_type: string, body: string, headers?: array<string, string>} */
function app_handle_logout(array $post): array
{
    if (!app_has_valid_csrf_token($post)) {
        return app_render_page(
            'İstek doğrulanamadı',
            '<main class="page-shell"><section class="empty-state"><h1>İstek doğrulanamadı.</h1>'
                . '<p>Sayfayı yenileyip yeniden dene.</p><a class="button-link" href="/concepts">Kataloğa dön</a></section></main>',
            400,
        );
    }

    app_end_authenticated_session();
    return app_redirect('/auth/login?status=logged-out');
}
