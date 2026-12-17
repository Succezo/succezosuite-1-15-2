<?php
/**
 * BookMe V1.3 — second login step. Only reachable with a server-side
 * pending_2fa state created by a just-verified password (10 minutes).
 * Accepts a 6-digit TOTP code, or a single-use backup code (hashed).
 * On success, creates the full session exactly as authenticate_password
 * does, and clears the pending state.
 */
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/bookme-13.php';

$pendingId = $_SESSION['pending_2fa_user'] ?? '';
$pendingUntil = (int)($_SESSION['pending_2fa_until'] ?? 0);
if ($pendingId === '' || $pendingUntil < time()) { $_SESSION = []; header('Location: /login.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $code = trim((string)($_POST['code'] ?? ''));
    $pdo = Database::getConnection();
    $ok = false;
    try {
        $s = $pdo->prepare("SELECT secret FROM bm13_totp WHERE admin_id=? AND enabled=1"); $s->execute([$pendingId]); $secret = $s->fetchColumn();
        if ($secret && BookMe13::verifyTotp((string)$secret, $code)) $ok = true;
        if (!$ok && $code !== '') {
            // Backup code: hashed, single use.
            $s = $pdo->prepare("SELECT id, code_hash FROM bm13_backup_codes WHERE admin_id=? AND used_at IS NULL"); $s->execute([$pendingId]);
            foreach ($s->fetchAll() as $row) {
                if (password_verify(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? ''), (string)$row['code_hash'])) {
                    $pdo->prepare("UPDATE bm13_backup_codes SET used_at=NOW() WHERE id=?")->execute([$row['id']]); $ok = true; break;
                }
            }
        }
    } catch (Throwable $e) { error_log('2FA verify: ' . $e->getMessage()); }
    if ($ok) {
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE id=? AND deleted_at IS NULL"); $stmt->execute([$pendingId]); $user = $stmt->fetch();
        if ($user) {
            session_regenerate_id(true);
            $_SESSION = ['initiated' => true, 'user_id' => $user['id'], 'user_role' => $user['role'],
                'csrf' => bin2hex(random_bytes(32)), 'logged_in_at' => time(), 'last_activity' => time(),
                'auth_fingerprint' => hash('sha256', $user['password']), 'ip' => get_client_ip()];
            audit_log($user['id'], 'login_2fa_success', 'admin', $user['id']);
            header('Location: /admin.php'); exit;
        }
    }
    $error = 'That code is not correct. Try again, or use a backup code.';
}
$siteName = get_setting('site_name', 'SuccezoSuite');
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><title>Two-Factor Check — <?= htmlspecialchars($siteName) ?></title><link rel="stylesheet" href="/css/app.css"></head>
<body class="min-h-screen flex items-center justify-center bg-gradient-to-br from-blue-500 to-indigo-600 p-4">
<div class="bg-white rounded-2xl shadow-2xl w-full max-w-md p-8">
<h1 class="text-2xl font-bold text-center mb-2">Two-factor check</h1><p class="text-gray-500 text-sm text-center mb-6">Enter the 6-digit code from your authenticator app, or a backup code.</p>
<?php if ($error): ?><div class="bg-red-50 text-red-700 px-4 py-3 rounded-lg mb-4 text-sm"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<form method="POST" class="space-y-4"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
<input name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus placeholder="6-digit code or backup code" class="w-full border border-gray-300 rounded-lg px-4 py-3">
<button class="w-full bg-blue-600 text-white py-3 rounded-lg font-semibold">Verify &amp; sign in</button></form>
<p class="text-center mt-4 text-sm"><a href="/login.php" class="text-blue-600">Back to login</a></p>
</div></body></html>
