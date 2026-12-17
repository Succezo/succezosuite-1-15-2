<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';

final class AuthenticationFailure extends RuntimeException {}

/** All password entry points use the same lockout and session contract. */
function authenticate_password(string $email, string $password): array {
    check_rate_limit('login_' . get_client_ip(), 10, 300);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '' || strlen($password) > 4096) throw new AuthenticationFailure('Email and password required', 400);
    $pdo = Database::getConnection();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM admins WHERE email=? AND deleted_at IS NULL LIMIT 1 FOR UPDATE');
        $stmt->execute([strtolower(trim($email))]);
        $user = $stmt->fetch();
        if (!$user) { $pdo->commit(); throw new AuthenticationFailure('Invalid email or password', 401); }
        if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()) {
            $pdo->commit(); throw new AuthenticationFailure('Account locked. Try again later.', 423);
        }
        if (!password_verify($password, $user['password'])) {
            $attempts = !empty($user['locked_until']) ? 1 : (int)$user['login_attempts'] + 1;
            $pdo->prepare('UPDATE admins SET login_attempts=?, locked_until=? WHERE id=?')
                ->execute([$attempts, $attempts >= 5 ? date('Y-m-d H:i:s', time() + 900) : null, $user['id']]);
            audit_log($user['id'], 'login_failed', 'admin', $user['id'], ['attempts' => $attempts]);
            $pdo->commit();
            throw new AuthenticationFailure($attempts >= 5 ? 'Account locked. Try again later.' : 'Invalid email or password', $attempts >= 5 ? 423 : 401);
        }
        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) $user['password'] = password_hash($password, PASSWORD_DEFAULT);
        $pdo->prepare('UPDATE admins SET password=?, login_attempts=0, locked_until=NULL, last_login_at=NOW(), last_login_ip=? WHERE id=?')
            ->execute([$user['password'], get_client_ip(), $user['id']]);
        audit_log($user['id'], 'login_success', 'admin', $user['id']);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
    // V1.3 2FA: if a TOTP row is enabled, do NOT create a full session yet.
    // The password has just been verified, so the server-side pending state
    // (10 minutes, not client-controlled) is the proof for the 2FA step.
    $twoFactor = false;
    try {
        $chk = $pdo->prepare("SELECT COUNT(*) FROM bm13_totp WHERE admin_id=? AND enabled=1");
        $chk->execute([$user['id']]); $twoFactor = (int)$chk->fetchColumn() > 0;
    } catch (Throwable) { $twoFactor = !empty($user['two_factor']); }
    session_regenerate_id(true);
    if ($twoFactor) {
        $_SESSION = ['initiated' => true, 'pending_2fa_user' => $user['id'], 'pending_2fa_until' => time() + 600,
            'csrf' => bin2hex(random_bytes(32))];
        unset($user['password'], $user['reset_token']);
        $user['pending_2fa'] = true;
        return $user;
    }
    $_SESSION = ['initiated' => true, 'user_id' => $user['id'], 'user_role' => $user['role'],
        'csrf' => bin2hex(random_bytes(32)), 'logged_in_at' => time(), 'last_activity' => time(),
        'auth_fingerprint' => hash('sha256', $user['password']), 'ip' => get_client_ip(),
        'session_version' => (function () use ($user) { try { return (string)get_setting('session_version', '0', (string)$user['id']); } catch (Throwable) { return '0'; } })()];
    unset($user['password'], $user['reset_token']);
    return $user;
}

/** Consume a reset capability once and invalidate outstanding API credentials. */
function reset_account_password(string $token, string $password): bool {
    if (!preg_match('/^[a-f0-9]{64}$/D', $token)) return false;
    $strength = validate_password_strength($password);
    if (!$strength['valid'] || strlen($password) > 4096) throw new InvalidArgumentException('Password too weak. ' . implode('. ', $strength['issues']));
    $pdo = Database::getConnection();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT id FROM admins WHERE reset_token=? AND reset_expires_at>NOW() AND deleted_at IS NULL FOR UPDATE');
        $stmt->execute([$token]);
        $id = $stmt->fetchColumn();
        if (!$id) { $pdo->rollBack(); return false; }
        $pdo->prepare('UPDATE admins SET password=?, reset_token=NULL, reset_expires_at=NULL, login_attempts=0, locked_until=NULL WHERE id=? AND reset_token=?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $id, $token]);
        $pdo->prepare('DELETE FROM api_tokens WHERE admin_id=?')->execute([$id]);
        // V1.3: a password reset is the recovery path for a lost authenticator.
        try { $pdo->prepare('DELETE FROM bm13_totp WHERE admin_id=?')->execute([$id]); $pdo->prepare('DELETE FROM bm13_backup_codes WHERE admin_id=?')->execute([$id]); $pdo->prepare('UPDATE admins SET two_factor=0 WHERE id=?')->execute([$id]); } catch (Throwable) {}
        audit_log($id, 'password_reset_completed', 'admin', $id);
        audit_log($id, '2fa_disabled_by_password_reset', 'admin', $id);
        $pdo->commit();
        return true;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}
