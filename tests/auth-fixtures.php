<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV === 'production') throw new RuntimeException('Disposable database required');
$pdo = Database::getConnection();
$data = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
$id = $data['id'] ?? '';
if (!preg_match('/^auth-test-[a-f0-9]{16}$/D', $id)) throw new RuntimeException('Invalid fixture ID');
switch ($argv[1] ?? '') {
    case 'setup':
        $role = $data['role'] ?? 'viewer';
        if (!in_array($role, ['admin','viewer'], true)) throw new RuntimeException('Invalid fixture role');
        $pdo->prepare("INSERT INTO admins (id,email,name,password,role) VALUES (?,?,'Authentication regression',?,?)")
            ->execute([$id, $id . '@example.test', password_hash($data['password'], PASSWORD_DEFAULT),$role]);
        break;
    case 'lock':
        $pdo->prepare('UPDATE admins SET locked_until=DATE_ADD(NOW(), INTERVAL 15 MINUTE), login_attempts=5 WHERE id=?')->execute([$id]);
        break;
    case 'unlock':
        $pdo->prepare('UPDATE admins SET locked_until=NULL, login_attempts=0 WHERE id=?')->execute([$id]);
        break;
    case 'password':
        $pdo->prepare('UPDATE admins SET password=? WHERE id=?')->execute([password_hash($data['password'], PASSWORD_DEFAULT), $id]);
        break;
    case 'reset_token':
        $pdo->prepare('UPDATE admins SET reset_token=?, reset_expires_at=DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id=?')->execute([$data['token'], $id]);
        break;
    case 'delete':
        $pdo->prepare('UPDATE admins SET deleted_at=NOW() WHERE id=?')->execute([$id]);
        break;
    case 'cleanup':
        $pdo->prepare('DELETE FROM services WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM pages WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM role_assignments WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM roles WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM settings WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM api_tokens WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM audit_log WHERE admin_id=?')->execute([$id]);
        $pdo->prepare('DELETE FROM admins WHERE id=?')->execute([$id]);
        break;
    default: throw new RuntimeException('Unknown fixture command');
}
echo "OK\n";
