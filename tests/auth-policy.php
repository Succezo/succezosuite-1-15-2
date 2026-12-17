<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/authentication.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV === 'production') throw new RuntimeException('Disposable database required');
$pdo = Database::getConnection();
$id = 'auth-test-' . bin2hex(random_bytes(8));
$password = 'Policy-test-password-578219!';
$hash = password_hash($password, PASSWORD_DEFAULT);
$count = 0;
function expect_auth(bool $condition, string $name): void {
    global $count;
    if (!$condition) throw new RuntimeException($name);
    $count++;
}
try {
    $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Policy test',?,'viewer')")->execute([$id, $id . '@example.test', $hash]);
    $_SERVER['REMOTE_ADDR'] = '192.0.2.10';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.21';
    expect_auth(get_client_ip() === '192.0.2.10', 'Untrusted forwarded IP must be ignored');
    $_SESSION = ['user_id'=>$id, 'logged_in_at'=>time(), 'auth_fingerprint'=>hash('sha256', $hash)];
    expect_auth(current_user()['id'] === $id, 'Valid session principal');
    expect_auth(!array_key_exists('password', current_user()), 'Principal must not expose password hash');
    $_SESSION['last_activity'] = time() - SESSION_LIFETIME - 1;
    expect_auth(current_user() === null && empty($_SESSION['user_id']), 'Inactivity expires session');
    $apiToken = bin2hex(random_bytes(32));
    $remember = bin2hex(random_bytes(32));
    $insert = $pdo->prepare('INSERT INTO api_tokens (id,admin_id,token,name,expires_at) VALUES (?,?,?,?,DATE_ADD(NOW(), INTERVAL 1 DAY))');
    $insert->execute([generate_token(), $id, $apiToken, 'regression']);
    $insert->execute([generate_token(), $id, $remember, 'remember-me']);
    $_SERVER['HTTP_X_API_KEY'] = $apiToken;
    expect_auth(current_user()['id'] === $id, 'API key binds a principal');
    expect_auth(empty($_SESSION['user_id']), 'API key must not persist browser login');
    $_SERVER['HTTP_X_API_KEY'] = $remember;
    expect_auth(current_user() === null, 'Remember credential is not an API key');
    $_SERVER['HTTP_X_API_KEY'] = $apiToken;
    $pdo->prepare('UPDATE api_tokens SET expires_at=DATE_SUB(NOW(), INTERVAL 1 SECOND) WHERE token=?')->execute([$apiToken]);
    expect_auth(current_user() === null, 'Expired API key rejected');
    unset($_SERVER['HTTP_X_API_KEY']);
    $reset = bin2hex(random_bytes(32));
    $pdo->prepare('UPDATE admins SET reset_token=?,reset_expires_at=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id=?')->execute([$reset, $id]);
    expect_auth(reset_account_password($reset, 'Reset-test-password-982315!'), 'Password reset succeeds');
    expect_auth(!reset_account_password($reset, 'Another-test-password-982315!'), 'Reset capability consumed once');
    $q = $pdo->prepare('SELECT COUNT(*) FROM api_tokens WHERE admin_id=?'); $q->execute([$id]);
    expect_auth((int)$q->fetchColumn() === 0, 'Reset revokes API and remember credentials');
    $q = $pdo->prepare('SELECT password FROM admins WHERE id=?'); $q->execute([$id]);
    expect_auth(password_verify('Reset-test-password-982315!', $q->fetchColumn()), 'Reset stores actual new password');
    echo "PASS $count authentication policy checks\n";
} finally {
    $pdo->prepare('DELETE FROM api_tokens WHERE admin_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM audit_log WHERE admin_id=?')->execute([$id]);
    $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$id]);
}
