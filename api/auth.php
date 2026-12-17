<?php
/**
 * SuccezoSuite Auth API
 * Login, logout, password reset, password change, register.
 * Requires: guard_api() from security_guard.php for non-login actions.
 */

require_once __DIR__ . '/../includes/security_guard.php';
require_once __DIR__ . '/../includes/authentication.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

switch ($action) {
    case 'login':
        if ($method !== 'POST') json_response(['error' => 'POST required'], 405);
        verify_csrf_token();
        try {
            authenticate_password((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
        } catch (AuthenticationFailure $error) {
            json_response(['error' => $error->getMessage()], $error->getCode());
        }
        json_response(['success' => true, 'redirect' => '/admin.php']);
        break;

    case 'logout':
        if ($method !== 'POST') json_response(['error' => 'POST required'], 405);
        guard_api();
        logout_session();
        json_response(['success' => true, 'redirect' => '/login.php']);
        break;

    case 'forgot':
        if ($method !== 'POST') json_response(['error' => 'POST required'], 405);
        if (function_exists('check_rate_limit')) check_rate_limit('forgot_' . get_client_ip(), 3, 3600);
        $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
        if (!$email) json_response(['error' => 'Valid email required'], 400);

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, email FROM admins WHERE email = ? AND deleted_at IS NULL LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user) {
            $token = bin2hex(random_bytes(32));
            $pdo->prepare("UPDATE admins SET reset_token = ?, reset_expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?")
                ->execute([$token, $user['id']]);
            $resetLink = app_url('reset.php?token=' . $token);
            send_email($email, "Reset Your Password",
                "<p>Hi " . htmlspecialchars($user['name']) . ",</p>" .
                "<p>Click below to reset your password (valid for 1 hour):</p>" .
                "<p><a href='" . htmlspecialchars($resetLink) . "' style='background:#2563eb;color:#fff;padding:12px 24px;border-radius:8px;text-decoration:none;'>Reset Password</a></p>" .
                "<p>If you didn't request this, ignore this email.</p>");
            if (function_exists('audit_log')) audit_log($user['id'], 'password_reset_requested', 'admin', $user['id']);
        }
        // Generic message — don't reveal if email exists
        json_response(['success' => true, 'message' => 'If that email is registered, a reset link has been sent.']);
        break;

    case 'reset':
        if ($method !== 'POST') json_response(['error' => 'POST required'], 405);
        $token = preg_replace('/[^a-f0-9]/i', '', $_POST['token'] ?? '');
        $newPw = $_POST['password'] ?? '';
        if (strlen($token) !== 64 || !$newPw) json_response(['error' => 'Invalid token or password'], 400);

        if (function_exists('validate_password_strength')) {
            $check = validate_password_strength($newPw);
            if (!$check['valid']) json_response(['error' => 'Password too weak. ' . implode('. ', $check['issues'])], 400);
        } else {
            if (strlen($newPw) < 8) json_response(['error' => 'Password too short (min 8 chars)'], 400);
        }

        verify_csrf_token();
        if (!reset_account_password($token, $newPw)) json_response(['error' => 'Invalid or expired reset link'], 400);
        json_response(['success' => true, 'message' => 'Password reset successfully']);
        break;

    case 'change_password':
        if ($method !== 'POST') json_response(['error' => 'POST required'], 405);
        guard_api();
        $actor = require_auth();
        $curPw = $_POST['current_password'] ?? '';
        $newPw = $_POST['new_password'] ?? '';
        if (!$curPw || !$newPw) json_response(['error' => 'Current and new password required'], 400);
        if (function_exists('validate_password_strength')) {
            $check = validate_password_strength($newPw);
            if (!$check['valid']) json_response(['error' => 'New password too weak. ' . implode('. ', $check['issues'])], 400);
        } else {
            if (strlen($newPw) < 8) json_response(['error' => 'New password too short'], 400);
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
        $stmt->execute([$actor['id']]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($curPw, $row['password'])) {
            json_response(['error' => 'Current password is incorrect'], 401);
        }
        $hash = password_hash($newPw, PASSWORD_DEFAULT);
        $pdo->beginTransaction();
        try {
            $update = $pdo->prepare('UPDATE admins SET password=?, reset_token=NULL, reset_expires_at=NULL WHERE id=? AND password=?');
            $update->execute([$hash, $actor['id'], $row['password']]);
            if ($update->rowCount() !== 1) throw new RuntimeException('Password changed concurrently; sign in again');
            $pdo->prepare('DELETE FROM api_tokens WHERE admin_id=?')->execute([$actor['id']]);
            audit_log($actor['id'], 'password_changed', 'admin', $actor['id']);
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
        if (!empty($_SESSION['user_id'])) {
            session_regenerate_id(true);
            $_SESSION['auth_fingerprint'] = hash('sha256', $hash);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        json_response(['success' => true, 'message' => 'Password changed']);
        break;

    default:
        json_response(['error' => 'Unknown action'], 400);
}
