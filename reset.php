<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/authentication.php';

$token = preg_replace('/[^a-f0-9]/i', '', $_GET['token'] ?? '');
$error = '';
$success = '';
$validToken = false;
$resetEmail = '';

if ($token) {
    $pdo = Database::getConnection();
    $stmt = $pdo->prepare("SELECT id, email, reset_expires_at FROM admins WHERE reset_token = ? AND reset_expires_at > NOW() AND deleted_at IS NULL LIMIT 1");
    $stmt->execute([$token]);
    $row = $stmt->fetch();
    if ($row) {
        $validToken = true;
        $resetEmail = $row['email'];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    if (($_POST['password'] ?? '') !== ($_POST['password_confirm'] ?? '')) {
        $error = 'Passwords do not match.';
    } else {
        try {
            if (reset_account_password($token, (string)($_POST['password'] ?? ''))) {
                $success = 'Password reset successfully. You can now log in.';
                $validToken = false;
            } else {
                $error = 'Invalid or expired reset link.';
            }
        } catch (InvalidArgumentException $failure) {
            $error = $failure->getMessage();
        }
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="/css/app.css">
</head>
<body class="bg-gradient-to-br from-blue-500 to-indigo-600 min-h-screen flex items-center justify-center p-4">
    <div class="bg-white rounded-xl shadow-2xl w-full max-w-md p-8">
        <h1 class="text-2xl font-bold text-center mb-2">Reset Password</h1>
        <p class="text-gray-500 text-sm text-center mb-6"><?= APP_NAME ?></p>
        <?php if ($error): ?><div class="bg-red-50 text-red-700 p-3 rounded-lg mb-4 text-sm"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <?php if ($success): ?><div class="bg-green-50 text-green-700 p-3 rounded-lg mb-4 text-sm"><?= htmlspecialchars($success) ?></div><?php endif; ?>
        <?php if ($token && $validToken && !$success): ?>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
                <input type="password" name="password" required minlength="8" autocomplete="new-password" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
                <p class="text-xs text-gray-500 mt-1">8+ chars, with uppercase, lowercase, number, and special character</p>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">Confirm Password</label>
                <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500">
            </div>
            <button type="submit" class="w-full bg-blue-600 text-white py-2.5 rounded-lg font-semibold hover:bg-blue-700">Reset Password</button>
        </form>
        <?php else: ?>
        <p class="text-center"><a href="/login.php" class="text-blue-600 hover:underline">Back to login</a></p>
        <?php endif; ?>
    </div>
</body>
</html>
