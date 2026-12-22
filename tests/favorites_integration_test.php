<?php

declare(strict_types=1);

require __DIR__ . '/../src/app/routes.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_cookies', '0');
    session_id('sozluk-favorites-test-' . bin2hex(random_bytes(12)));
    session_start();
}

$_SESSION = [];
$pdo = app_database_connection();
$suffix = bin2hex(random_bytes(6));
$userIds = [];

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

$createMember = static function (PDO $pdo, string $email): array {
    $statement = $pdo->prepare('CALL sp_register_member(?, ?, ?)');
    $statement->execute(['Favorite Test Member', $email, password_hash('Favorite-Test-Pass-42', PASSWORD_DEFAULT)]);
    $member = $statement->fetch();
    $statement->closeCursor();
    return [
        'user_id' => (int) $member['user_id'],
        'display_name' => (string) $member['display_name'],
        'role_code' => (string) $member['role_code'],
    ];
};

try {
    $guestList = app_response_for_request('GET', '/me/favorites');
    $assert($guestList['status'] === 303, 'A guest must be redirected from the favorite list.');
    $guestAdd = app_response_for_request('POST', '/favorites/1', [], $pdo, ['_action' => 'add']);
    $assert($guestAdd['status'] === 303, 'A guest must not add a favorite.');
    $assert(($guestAdd['headers']['Location'] ?? '') === '/auth/login', 'Guest favorite action should redirect to login.');

    $member = $createMember($pdo, 'favorite-' . $suffix . '@example.test');
    $otherMember = $createMember($pdo, 'favorite-other-' . $suffix . '@example.test');
    $userIds = [$member['user_id'], $otherMember['user_id']];
    $conceptId = (int) $pdo->query("SELECT concept_id FROM concepts WHERE slug = 'abstraction'")->fetchColumn();

    app_start_authenticated_session($member);
    $catalog = app_response_for_request('GET', '/concepts', [], $pdo);
    $assert(str_contains($catalog['body'], 'Favorilere ekle'), 'Signed-in catalog cards should have a favorite action.');
    $detail = app_response_for_request('GET', '/concepts/abstraction', [], $pdo);
    $assert(str_contains($detail['body'], 'Favorilere ekle'), 'Signed-in concept details should have a favorite action.');

    $invalidCsrf = app_response_for_request('POST', '/favorites/' . $conceptId, [], $pdo, ['_action' => 'add']);
    $assert($invalidCsrf['status'] === 400, 'Favorite writes must reject a missing or invalid CSRF token.');

    $addPost = ['_csrf_token' => app_csrf_token(), '_action' => 'add'];
    $firstAdd = app_response_for_request('POST', '/favorites/' . $conceptId, [], $pdo, $addPost);
    $assert($firstAdd['status'] === 303, 'A valid favorite action should redirect.');
    $assert(($firstAdd['headers']['Location'] ?? '') === '/me/favorites?status=added', 'Adding should return to the favorite list.');
    $duplicateAdd = app_response_for_request('POST', '/favorites/' . $conceptId, [], $pdo, $addPost);
    $assert($duplicateAdd['status'] === 303, 'Adding an existing favorite should remain successful.');
    $assert(count(app_get_user_favorites($pdo, $member['user_id'])) === 1, 'A concept must appear only once in a user favorite list.');

    $favoritesPage = app_response_for_request('GET', '/me/favorites', ['status' => 'added'], $pdo);
    $assert(str_contains($favoritesPage['body'], 'Favori kavramların'), 'The favorite page should have a Turkish heading.');
    $assert(str_contains($favoritesPage['body'], 'soyutlama'), 'The favorite page should prefer the Turkish concept translation.');
    $assert(str_contains($favoritesPage['body'], 'Favorilerden çıkar'), 'A saved concept should have a remove action.');

    app_start_authenticated_session($otherMember);
    $otherList = app_response_for_request('GET', '/me/favorites', [], $pdo);
    $assert(str_contains($otherList['body'], 'Henüz favorin yok'), 'A second user must not see another user favorite.');
    $otherRemove = app_response_for_request('POST', '/favorites/' . $conceptId, [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        '_action' => 'remove',
    ]);
    $assert($otherRemove['status'] === 303, 'A user may issue a remove request for their own favorite list.');
    $assert(count(app_get_user_favorites($pdo, $member['user_id'])) === 1, 'A different user must not remove another user favorite.');

    app_start_authenticated_session($member);
    $remove = app_response_for_request('POST', '/favorites/' . $conceptId, [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        '_action' => 'remove',
    ]);
    $assert($remove['status'] === 303, 'A user should be able to remove their own favorite.');
    $assert(app_get_user_favorites($pdo, $member['user_id']) === [], 'The removed concept should no longer be in the user list.');

    $unknown = app_response_for_request('POST', '/favorites/999999999', [], $pdo, [
        '_csrf_token' => app_csrf_token(),
        '_action' => 'add',
    ]);
    $assert($unknown['status'] === 404, 'A missing concept cannot be favorited.');
} finally {
    app_end_authenticated_session();
    foreach ($userIds as $userId) {
        $deleteUser = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
        $deleteUser->execute([$userId]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

echo "Favorites integration checks passed.\n";
