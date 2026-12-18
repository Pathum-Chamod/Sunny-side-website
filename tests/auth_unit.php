<?php
declare(strict_types=1);

// Run with: php tests/auth_unit.php (requires PDO SQLite).
require __DIR__ . '/../api/auth.php';

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

$CONFIG = ['security' => [
    'auth_secret' => str_repeat('x', 32),
    'password_reset_url' => 'https://example.test/admin/reset',
]];
check(authResetUrl() === 'https://example.test/admin/reset', 'Fixed reset URL');
foreach (['http://example.test/reset', 'https://user@example.test/', 'https://example.test/?x=1',
    'https://example.test/#x'] as $url) {
    $CONFIG['security']['password_reset_url'] = $url;
    try {
        authResetUrl();
        throw new LogicException('Unsafe reset URL accepted');
    } catch (RuntimeException $expected) {
        // Expected.
    }
}
check(authHash('a', 'value') !== authHash('b', 'value'), 'HMAC purpose separation');
check(validResetPassword('StrongPassword123'), 'Password with capital and number should be accepted');
check(!validResetPassword('shortPass1'), 'Password shorter than 12 characters should fail');
check(!validResetPassword('lowercasepassword123'), 'Password without a capital should fail');
check(!validResetPassword('PasswordWithoutNumber'), 'Password without a number should fail');
check(!validResetPassword(str_repeat('A', 72) . '1'), 'Password exceeding 72 bytes should fail');

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, role TEXT, is_active INTEGER, auth_version INTEGER)');
$pdo->exec("INSERT INTO users VALUES (1, 'Example', 'admin@example.test', 'owner', 1, 1)");
$_SESSION = ['user_id' => 1, 'auth_version' => '1', 'auth_verified_at' => time(), 'user_role' => 'staff'];
check(authCurrentUser($pdo)['role'] === 'owner', 'Role must be refreshed');
$_SESSION = ['user_id' => 1, 'user_role' => 'owner'];
check(authCurrentUser($pdo) === null && !isset($_SESSION['user_id']), 'Legacy session must be rejected');
$_SESSION = ['user_id' => 1, 'auth_version' => '1', 'auth_verified_at' => time()];
$pdo->exec('UPDATE users SET is_active = 0 WHERE id = 1');
check(authCurrentUser($pdo) === null, 'Disabled account must be rejected');
$_SESSION = ['user_id' => 1, 'auth_version' => '1', 'auth_verified_at' => time()];
$pdo->exec('UPDATE users SET is_active = 1, auth_version = 2 WHERE id = 1');
check(authCurrentUser($pdo) === null, 'Old session version must be rejected');
$_SESSION = ['user_id' => 1, 'auth_version' => '2', 'auth_verified_at' => time() - 28801];
check(authCurrentUser($pdo) === null, 'Expired session must be rejected');
echo "Auth unit tests passed.\n";
