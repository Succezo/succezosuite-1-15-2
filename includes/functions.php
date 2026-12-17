<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/config.php';

function app_url(string $path = ''): string { return rtrim(BASE_URL, '/') . ($path === '' ? '' : '/' . ltrim($path, '/')); }

function asset(string $path): string { if (preg_match('#^(https?://|data:)#i', $path)) return $path; return app_url($path); }

function json_response(array|string $data, int $code = 200): never { http_response_code($code); header("Content-Type: application/json; charset=utf-8"); echo is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }

function sanitize(?string $value): string { return htmlspecialchars(trim((string) $value), ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8"); }

function generate_token(int $length = 32): string { return bin2hex(random_bytes((int) ceil($length / 2))); }

function now(): string { return date("Y-m-d H:i:s"); }
function today(): string { return date("Y-m-d"); }
function is_logged_in(): bool { return current_user() !== null; }

function e(mixed $value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf_token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrfToken(): string { return csrf_token(); }
function csrf_field(): string { return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">'; }
function upsert_setting(PDO $pdo, string $adminId, string $key, mixed $value): void { set_setting($pdo, $key, $value, $adminId); }
function complete_booking_lifecycle(string $id, string $adminId, string $status): bool {
    $allowed = ['pending', 'confirmed', 'completed', 'cancelled', 'no_show'];
    if (!in_array($status, $allowed, true)) return false;
    $pdo = Database::getConnection();
    $stmt = $pdo->prepare('SELECT id, status FROM bookings WHERE id = ? AND admin_id = ? AND deleted_at IS NULL');
    $stmt->execute([$id, $adminId]);
    $row = $stmt->fetch();
    if (!$row) return false;
    require_once __DIR__ . '/booking.php';
    try { BookingService::assertTransition((string)$row['status'], $status); }
    catch (Throwable) { return false; }
    $sets = ['status = ?']; $params = [$status];
    if ($status === 'confirmed') { $sets[] = 'confirmed_at = NOW()'; }
    if ($status === 'completed') { $sets[] = 'completed_at = NOW()'; }
    if ($status === 'cancelled') { $sets[] = 'cancelled_at = NOW()'; }
    $params[] = $id; $params[] = $adminId;
    $pdo->prepare('UPDATE bookings SET ' . implode(', ', $sets) . ' WHERE id = ? AND admin_id = ?')->execute($params);
    audit_log($adminId, 'booking.status_update', 'booking', $id, ['status' => $status]);
    return true;
}
function render_block_editor(mixed $block, int $i): void {
    $b = is_array($block) ? $block : ['content' => (string)$block];
    $type = (string)($b['type'] ?? 'text');
    echo '<div class="block-editor-item border rounded-lg p-4 space-y-2 bg-white" id="block-' . $i . '">';
    echo '<div class="flex items-center justify-between mb-1"><span class="text-xs font-semibold text-blue-700">' . e(ucfirst($type)) . '</span><div class="flex gap-2"><button type="button" onclick="moveBlock(' . $i . ',-1)" class="text-xs px-2 py-1 bg-white border rounded">\u2191</button><button type="button" onclick="moveBlock(' . $i . ',1)" class="text-xs px-2 py-1 bg-white border rounded">\u2193</button><button type="button" onclick="removeBlock(' . $i . ')" class="text-xs px-2 py-1 bg-red-100 text-red-700 rounded">Remove</button></div></div>';
    echo '<input type="hidden" name="blocks[' . $i . '][type]" value="' . e($type) . '">';
    foreach ($b as $k => $v) {
        if ($k === 'type' || $v === null) continue;
        $val = is_array($v) ? json_encode($v) : (string)$v;
        $label = ucfirst(str_replace('_', ' ', (string)$k));
        echo '<div><label class="text-xs text-gray-500">' . e($label) . '</label>';
        if (strlen($val) > 120) echo '<textarea name="blocks[' . $i . '][' . e((string)$k) . ']" rows="3" class="w-full px-2 py-1 border rounded text-sm">' . e($val) . '</textarea>';
        else echo '<input type="text" name="blocks[' . $i . '][' . e((string)$k) . ']" value="' . e($val) . '" class="w-full px-2 py-1 border rounded text-sm">';
        echo '</div>';
    }
    echo '</div>';
}
function verify_csrf_token(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_SERVER['HTTP_X_CSRFTOKEN'] ?? $_POST['csrf_token'] ?? $_POST['_csrf'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        json_response(['error' => 'Invalid CSRF token'], 403);
    }
}
function verify_csrf(?string $token = null): bool {
    if ($token !== null) return !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    verify_csrf_token(); return true;
}
function requireCsrfToken(): void {
    if (empty($_SESSION['user_id']) && !empty($_SERVER['HTTP_X_API_KEY']) && current_user()) return;
    verify_csrf_token();
}
function logout_session(): void {
    $userId = $_SESSION['user_id'] ?? null;
    $logoutSid = session_id();
    try { if (!class_exists('BookMe16') && file_exists(__DIR__ . '/bookme-16.php')) require_once __DIR__ . '/bookme-16.php'; if (class_exists('BookMe16')) BookMe16::deleteSession(Database::getConnection(), $logoutSid); } catch (Throwable) {}
    $remember = $_COOKIE['remember_token'] ?? '';
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? '';
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', ['expires'=>time()-3600,'path'=>$params['path'],'domain'=>$params['domain'],'secure'=>$params['secure'],'httponly'=>true,'samesite'=>'Lax']);
    setcookie('remember_token', '', ['expires'=>time()-3600,'path'=>'/','secure'=>$params['secure'],'httponly'=>true,'samesite'=>'Lax']);
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    // Clear browser authority even if the subsequent database revocation fails.
    $pdo = Database::getConnection();
    if (is_string($remember) && $remember !== '') {
        $pdo->prepare("DELETE FROM api_tokens WHERE name='remember-me' AND (token=? OR token=?)")->execute([$remember,hash('sha256',$remember)]);
    }
    if (is_string($apiKey) && $apiKey !== '') $pdo->prepare('DELETE FROM api_tokens WHERE token=?')->execute([$apiKey]);
    if ($userId) audit_log($userId,'logout','admin',$userId);
}
function current_user(): ?array {
    if (!empty($_SESSION['user_id'])) {
        $last = (int)($_SESSION['last_activity'] ?? $_SESSION['logged_in_at'] ?? 0);
        if ($last <= 0 || time() - $last > SESSION_LIFETIME || empty($_SESSION['auth_fingerprint'])) {
            $_SESSION = []; return null;
        }
        $stmt = Database::getConnection()->prepare('SELECT * FROM admins WHERE id=? AND deleted_at IS NULL');
        $stmt->execute([$_SESSION['user_id']]);
        $user = $stmt->fetch();
        // 1.15.1 session version: 'Sign out everywhere' bumps this setting;
        // any session carrying an older version is signed out here. Missing
        // version on old sessions counts as 0, so existing logins survive
        // until the first revoke. A settings failure never breaks auth.
        $sessionVersionOk = true;
        if ($user) { try { $storedVersion = get_setting('session_version', '0', (string)$user['id']); $sessionVersionOk = (string)($_SESSION['session_version'] ?? '0') === (string)$storedVersion; } catch (Throwable) {} }
        if (!$sessionVersionOk) { $_SESSION = []; return null; }
        if (!$user || !hash_equals($_SESSION['auth_fingerprint'], hash('sha256', $user['password']))
            || (!empty($user['locked_until']) && strtotime($user['locked_until']) > time())) {
            $_SESSION = []; return null;
        }
        // 1.15.2 session list: register this browser session (adopting
        // pre-1.15.2 sessions on first sight); a revoked session is refused
        // here, before any page content is produced. Never breaks auth.
        try {
            if (!class_exists('BookMe16') && file_exists(__DIR__ . '/bookme-16.php')) require_once __DIR__ . '/bookme-16.php';
            if (class_exists('BookMe16') && session_id() !== '' && !BookMe16::register(Database::getConnection(), (string)$user['id'], session_id())) { $_SESSION = []; return null; }
        } catch (Throwable) {}
        $_SESSION['last_activity'] = time();
        $_SESSION['user_role'] = $user['role'];
    } else {
        // An API key establishes a request principal, never a browser session.
        $key = $_SERVER['HTTP_X_API_KEY'] ?? '';
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32,128}$/iD', $key)) return null;
        $stmt = Database::getConnection()->prepare("SELECT a.* FROM admins a JOIN api_tokens t ON t.admin_id=a.id WHERE t.token=? AND t.expires_at>NOW() AND t.name<>'remember-me' AND a.deleted_at IS NULL LIMIT 1");
        $stmt->execute([$key]);
        $user = $stmt->fetch();
        if (!$user || (!empty($user['locked_until']) && strtotime($user['locked_until']) > time())) return null;
    }
    unset($user['password'], $user['reset_token'], $user['reset_expires_at']);
    return $user;
}
function require_auth(): array {
    $user = current_user();
    if (!$user) json_response(['error' => 'Unauthorized'], 401);
    return $user;
}
function requireAuth(): array { return require_auth(); }
function require_role(array $roles): array {
    $actor = require_auth();
    if (!in_array($actor['role'], $roles, true)) json_response(['error' => 'Forbidden'], 403);
    return $actor;
}
function getCurrentUserId(?PDO $pdo = null): string { return (string)require_auth()['id']; }
function get_json_input(): array {
    if (!str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) return $_POST;
    try { $data = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException) { json_response(['error' => 'Invalid JSON body'], 400); }
    if (!is_array($data)) json_response(['error' => 'Expected a JSON object'], 400);
    return $data;
}
function cors(): void { header('Vary: Origin'); }
function get_admin_settings(string $adminId = 'global'): array {
    if (isset($GLOBALS['bookme_settings'][$adminId])) return $GLOBALS['bookme_settings'][$adminId];
    // Only public presentation defaults may flow from platform settings into a business.
    $publicDefaults = ['site_name','site_phone','site_email','site_url','theme_color','currency','timezone','business_hours','advanceNotice','maxBookingDays','whatsapp_phone'];
    if ($adminId === 'global') {
        $stmt = Database::getConnection()->prepare("SELECT key_name,value FROM settings WHERE admin_id='global' OR admin_id IS NULL ORDER BY CASE WHEN admin_id='global' THEN 1 ELSE 0 END");
        $stmt->execute();
    } else {
        $slots = implode(',',array_fill(0,count($publicDefaults),'?'));
        $stmt = Database::getConnection()->prepare("SELECT key_name,value FROM settings WHERE admin_id=? OR ((admin_id='global' OR admin_id IS NULL) AND key_name IN ($slots)) ORDER BY CASE WHEN admin_id=? THEN 1 WHEN admin_id='global' THEN 0 ELSE -1 END");
        $stmt->execute([$adminId,...$publicDefaults,$adminId]);
    }
    return $GLOBALS['bookme_settings'][$adminId] = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}
function get_setting(string $key, mixed $default = '', ?string $adminId = null): mixed {
    if ($adminId===null) $adminId=(string)($_SESSION['user_id'] ?? (current_user()['id'] ?? 'global'));
    $settings = get_admin_settings($adminId);
    return $settings[$key] ?? $default;
}
function set_setting(PDO $pdo, string $key, mixed $value, string $adminId = 'global'): void {
    $stmt = $pdo->prepare('INSERT INTO settings (key_name, value, admin_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = ?');
    $stmt->execute([$key, is_array($value) ? json_encode($value) : (string)$value, $adminId, is_array($value) ? json_encode($value) : (string)$value]);
    unset($GLOBALS['bookme_settings']);
}
function format_currency(mixed $amount, ?string $currency = null): string {
    $currency ??= get_setting('currency', 'USD');
    $symbol = ['USD' => '$', 'INR' => '₹', 'EUR' => '€', 'GBP' => '£', 'AED' => 'د.إ', 'AUD' => 'A$', 'CAD' => 'C$', 'SGD' => 'S$', 'JPY' => '¥', 'CNY' => '¥', 'CHF' => 'CHF ', 'NZD' => 'NZ$'][$currency] ?? $currency . ' ';
    return $symbol . number_format((float)$amount, 2);
}
function slugify(string $value): string { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($value)), '-'); }
function audit_log(mixed $adminId, string $action, ?string $entityType = null, mixed $entityId = null, array $details = [], ?PDO $connection = null): void {
    $stmt = ($connection ?? Database::getConnection())->prepare('INSERT INTO audit_log (id, admin_id, action, entity_type, entity_id, ip_address, user_agent, details) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $stmt->execute([generate_token(), $adminId ?: null, $action, $entityType, $entityId, $_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255), json_encode($details)]);
}
function send_email(string $to, string $subject, string $body): array {
    require_once __DIR__ . '/mailer.php';
    return (new Mailer(get_admin_settings($_SESSION['user_id'] ?? 'global')))->send($to, $subject, $body);
}
function send_whatsapp(string $to, string $message): mixed {
    require_once __DIR__ . '/whatsapp.php';
    return (new WhatsApp(get_admin_settings($_SESSION['user_id'] ?? 'global')))->send($to, $message);
}

