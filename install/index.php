<?php
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/schema.php';
if (is_file(ROOT_PATH . '/.installed')) { header('Location: /login.php'); exit; }
$error = '';
$requirements = [];
if (PHP_VERSION_ID < 80500) $requirements[] = 'PHP 8.5 or newer is required.';
foreach (['pdo_mysql','mbstring','curl','fileinfo','openssl'] as $extension) {
    if (!extension_loaded($extension)) $requirements[] = "Missing extension: $extension";
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    verify_csrf_token();
    try {
        if ($requirements) throw new RuntimeException(implode(' ', $requirements));
        $host = trim($_POST['db_host'] ?? DB_HOST);
        $port = filter_var($_POST['db_port'] ?? DB_PORT, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $name = trim($_POST['db_name'] ?? DB_NAME);
        $user = trim($_POST['db_user'] ?? DB_USER);
        $pass = $_POST['db_pass'] ?? DB_PASS;
        if ($pass === '') $pass = DB_PASS;
        $email = strtolower(trim($_POST['admin_email'] ?? ''));
        $password = $_POST['admin_password'] ?? '';
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $name) || !$port || str_contains($host, ';')) throw new RuntimeException('Invalid database host, port or name.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) throw new RuntimeException('Use a valid email and a password of at least 12 characters.');
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $exists = $pdo->query("SHOW TABLES LIKE 'admins'")->fetchColumn();
        if ($exists && (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn() > 0) throw new RuntimeException('An administrator already exists. Sign in to manage this installation.');
        install_schema($pdo);
        $config = ['DB_HOST'=>$host, 'DB_PORT'=>$port, 'DB_NAME'=>$name, 'DB_USER'=>$user, 'DB_PASS'=>$pass, 'APP_TIMEZONE'=>APP_TIMEZONE];
        // Keep an existing .env in sync with the values supplied to this wizard.
        $envPath = ROOT_PATH . '/.env';
        if (is_file($envPath)) {
            $lines = file($envPath, FILE_IGNORE_NEW_LINES);
            $lines = array_filter($lines, static fn($line) => !preg_match('/^(DB_HOST|DB_PORT|DB_NAME|DB_USER|DB_PASS)\s*=/', trim($line)));
            foreach ($config as $key=>$value) {
                if (!str_starts_with($key, 'DB_')) continue;
                if (preg_match('/[\r\n]/', (string)$value)) throw new RuntimeException('Database values cannot contain newlines.');
                $lines[] = $key . '=' . "'" . $value . "'";
            }
            if (file_put_contents($envPath, implode("\n", $lines) . "\n", LOCK_EX) === false) throw new RuntimeException('Cannot save .env');
        }
        if (file_put_contents(ROOT_PATH . '/config/env.php', "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX) === false) throw new RuntimeException('Cannot save config/env.php');
        $pdo->beginTransaction();
        $id = generate_token();
        $pdo->prepare("INSERT INTO admins (id, name, email, password, role) VALUES (?, ?, ?, ?, 'super_admin')")
            ->execute([$id, trim($_POST['admin_name'] ?? 'Administrator'), $email, password_hash($password, PASSWORD_DEFAULT)]);
        set_setting($pdo, 'site_name', trim($_POST['site_name'] ?? 'SuccezoSuite'));
        set_setting($pdo, 'currency', 'INR');
        set_setting($pdo, 'timezone', APP_TIMEZONE);
        $pdo->commit();
        if (file_put_contents(ROOT_PATH . '/.installed', date(DATE_ATOM), LOCK_EX) === false) throw new RuntimeException('Cannot save installation lock.');
        header('Location: /login.php?installed=1'); exit;
    } catch (Throwable $exception) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Installation failed: ' . $exception->getMessage());
        $error = $exception instanceof PDOException ? 'Database setup failed. Check the database credentials and server error log.' : $exception->getMessage();
    }
}
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Install SuccezoSuite</title>
<style>body{font:16px system-ui;background:#f1f5f9;color:#172033;margin:0;padding:32px}main{max-width:560px;margin:auto;background:white;padding:32px;border-radius:16px}label{display:block;margin:16px 0 6px}input{box-sizing:border-box;width:100%;padding:10px;border:1px solid #94a3b8;border-radius:6px}button{margin-top:24px;padding:12px;background:#2563eb;color:white;border:0;border-radius:6px}.error{color:#b91c1c}</style>
<main><h1>Install SuccezoSuite</h1><p>PHP 8.5 · MySQL 9.7 LTS. Create an empty database before continuing.</p>
<?php foreach ($requirements as $issue): ?><p class="error"><?= e($issue) ?></p><?php endforeach ?>
<?php if ($error): ?><p role="alert" class="error"><?= e($error) ?></p><?php endif ?>
<form method="post"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<?php foreach (['db_host'=>DB_HOST,'db_port'=>DB_PORT,'db_name'=>DB_NAME,'db_user'=>DB_USER,'site_name'=>APP_NAME,'admin_name'=>'Administrator','admin_email'=>''] as $field=>$default): ?>
<label for="<?= $field ?>"><?= e(ucwords(str_replace('_', ' ', $field))) ?></label><input id="<?= $field ?>" name="<?= $field ?>" value="<?= e($_POST[$field] ?? $default) ?>" required <?= $field === 'admin_email' ? 'type="email"' : '' ?>>
<?php endforeach ?>
<label for="db_pass">Database password</label><input id="db_pass" name="db_pass" type="password" autocomplete="off">
<label for="admin_password">Admin password (12+ characters)</label><input id="admin_password" name="admin_password" type="password" autocomplete="new-password" minlength="12" required>
<button type="submit" <?= $requirements ? 'disabled' : '' ?>>Install application</button></form></main></html>
