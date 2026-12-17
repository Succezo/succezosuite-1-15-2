<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/schema.php';

$email = getenv('BOOKME_ADMIN_EMAIL') ?: '';
$password = getenv('BOOKME_ADMIN_PASSWORD') ?: '';
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    fwrite(STDERR, "Set BOOKME_ADMIN_EMAIL and BOOKME_ADMIN_PASSWORD (at least 12 characters).\n");
    exit(1);
}
$pdo = Database::getConnection();
$hasAdmins = $pdo->query("SHOW TABLES LIKE 'admins'")->fetchColumn();
if ($hasAdmins && (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0) {
    fwrite(STDERR, "An admin already exists; use the application to manage accounts.\n");
    exit(1);
}
install_schema($pdo);
$id = generate_token();
$pdo->prepare("INSERT INTO admins (id, name, email, password, role) VALUES (?, ?, ?, ?, 'super_admin')")
    ->execute([$id, getenv('BOOKME_ADMIN_NAME') ?: 'Administrator', strtolower($email), password_hash($password, PASSWORD_DEFAULT)]);
set_setting($pdo, 'site_name', APP_NAME);
set_setting($pdo, 'currency', 'INR');
set_setting($pdo, 'timezone', APP_TIMEZONE);
if (file_put_contents(ROOT_PATH . '/.installed', date(DATE_ATOM), LOCK_EX) === false) throw new RuntimeException('Cannot write installation lock');
echo "Installed SuccezoSuite. Sign in at /login.php\n";
