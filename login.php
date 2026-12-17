<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/authentication.php';

if (is_logged_in()) { header('Location: /admin.php'); exit; }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    try {
        $loggedIn = authenticate_password((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
        header('Location: ' . (!empty($loggedIn['pending_2fa']) ? '/verify-2fa.php' : '/admin.php'));
        exit;
    } catch (AuthenticationFailure $failure) {
        $error = $failure->getMessage();
    }
}

$siteName = get_setting('site_name', 'SuccezoSuite');
$themeColor = Seo::textColor((string)get_setting('theme_color', '#1E4FD8'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Login - <?= htmlspecialchars($siteName) ?></title>
    <link rel="icon" href="/assets/succezo-logo.png">
    <link rel="stylesheet" href="/css/app.css">
    <link rel="stylesheet" href="/assets/fontawesome/css/all.min.css">
    <style>:root{--primary:<?= e($themeColor) ?>}</style>
</head>
<body class="workspace-login min-h-screen flex items-center justify-center bg-gradient-to-br from-primary to-indigo-600 p-4">
    <div class="login-card bg-white rounded-2xl shadow-2xl w-full max-w-md p-8">
        <div class="text-center mb-8">
            <div class="w-16 h-16 bg-brand-50 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-bolt text-primary text-2xl" aria-hidden="true"></i>
            </div>
            <h1 class="text-2xl font-bold text-gray-800"><?= htmlspecialchars($siteName) ?></h1>
            <p class="text-gray-500">Sign in to your business workspace.</p>
        </div>
        <?php if ($error): ?>
        <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-6">
            <i class="fas fa-exclamation-circle mr-2"></i><?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <div>
                <label for="login-email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <div class="relative">
                    <i class="fas fa-envelope absolute left-3 top-3 text-gray-400" aria-hidden="true"></i>
                    <input id="login-email" type="email" name="email" required autofocus autocomplete="email" class="w-full border border-gray-300 rounded-lg pl-10 pr-4 py-3 focus:ring-2 focus:ring-primary focus:border-transparent" placeholder="admin@example.com">
                </div>
            </div>
            <div>
                <label for="login-password" class="block text-sm font-medium text-gray-700 mb-1">Password</label>
                <div class="relative">
                    <i class="fas fa-lock absolute left-3 top-3 text-gray-400" aria-hidden="true"></i>
                    <input id="login-password" type="password" name="password" required autocomplete="current-password" class="w-full border border-gray-300 rounded-lg pl-10 pr-4 py-3 focus:ring-2 focus:ring-primary focus:border-transparent" placeholder="Enter your password">
                </div>
            </div>
            <button type="submit" class="w-full bg-primary text-white py-3 rounded-lg font-semibold hover:opacity-90 transition">
                <i class="fas fa-sign-in-alt mr-2" aria-hidden="true"></i>Sign In
            </button>
        </form>
        <p class="text-center mt-4 text-xs text-gray-400">Powered by <?= APP_NAME ?> v<?= APP_VERSION ?></p>
    </div>
</body>
</html>
