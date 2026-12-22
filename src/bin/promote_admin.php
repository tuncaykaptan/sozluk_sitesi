<?php

declare(strict_types=1);

require __DIR__ . '/../app/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (getenv('APP_ENV') !== 'local') {
    fwrite(STDERR, "Yönetici kurulumu yalnızca yerel APP_ENV=local ortamında çalıştırılabilir.\n");
    exit(1);
}

$email = strtolower(trim($argv[1] ?? ''));
if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
    fwrite(STDERR, "Kullanım: docker compose run --rm --build admin-bootstrap uye@example.test\n");
    exit(2);
}

$pdo = app_database_connection();
$pdo->beginTransaction();

try {
    $roleQuery = $pdo->prepare('SELECT role_id FROM roles WHERE code = ? FOR UPDATE');
    $roleQuery->execute(['admin']);
    $adminRoleId = $roleQuery->fetchColumn();
    if ($adminRoleId === false) {
        throw new RuntimeException('Yönetici rolü veritabanında tanımlı değil.');
    }

    $userQuery = $pdo->prepare(
        'SELECT user_id, role_id, status FROM users WHERE email = ? FOR UPDATE'
    );
    $userQuery->execute([$email]);
    $user = $userQuery->fetch();
    if ($user === false) {
        throw new RuntimeException('Bu e-posta ile kayıtlı bir hesap bulunamadı. Önce normal üye olarak kayıt ol.');
    }
    if ($user['status'] !== 'active') {
        throw new RuntimeException('Devre dışı hesap yönetici yapılamaz.');
    }
    if ((int) $user['role_id'] === (int) $adminRoleId) {
        $pdo->commit();
        fwrite(STDOUT, "Bu hesap zaten yönetici.\n");
        exit(0);
    }

    $activeAdminCount = $pdo->prepare(
        "SELECT COUNT(*) FROM users WHERE role_id = ? AND status = 'active'"
    );
    $activeAdminCount->execute([(int) $adminRoleId]);
    if ((int) $activeAdminCount->fetchColumn() > 0) {
        throw new RuntimeException('Etkin bir yönetici zaten var; ilk kurulum komutu ikinci hesabı yükseltmez.');
    }

    $promote = $pdo->prepare('UPDATE users SET role_id = ? WHERE user_id = ? AND status = \'active\'');
    $promote->execute([(int) $adminRoleId, (int) $user['user_id']]);
    $pdo->commit();

    fwrite(STDOUT, "İlk yönetici hesabı hazır. Değişikliğin oturuma yansıması için çıkış yapıp yeniden giriş yap.\n");
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, $error instanceof RuntimeException
        ? $error->getMessage() . "\n"
        : "Yönetici kurulumu tamamlanamadı. Veritabanı bağlantısını ve yerel ayarları kontrol et.\n");
    exit(1);
}
