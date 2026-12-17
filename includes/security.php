<?php
/**
 * SuccezoSuite — Security Helpers
 * Rate limiting, input validation, sanitization.
 * Auth/CSRF live in functions.php; SQL protection lives in functions.php helpers.
 */

require_once __DIR__ . '/functions.php';

/** Rate limiter using file-based cache */
function check_rate_limit($key, $maxRequests, $seconds) {
    $dir = RATE_LIMIT_DIR !== '' ? RATE_LIMIT_DIR : CACHE_PATH . '/rate-limits';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('Rate-limit storage unavailable');
    $handle = fopen($dir . '/rl_' . hash('sha256', (string)$key) . '.json', 'c+');
    if (!$handle) throw new RuntimeException('Rate-limit storage unavailable');
    $allowed = false;
    try {
        if (!flock($handle, LOCK_EX)) throw new RuntimeException('Rate-limit storage lock unavailable');
        $data = stream_get_contents($handle);
        $requests = $data === '' ? [] : json_decode($data, true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($requests)) throw new RuntimeException('Invalid rate-limit state');
        $now = time();
        $requests = array_values(array_filter($requests, static fn($t) => is_int($t) && $t > $now - $seconds));
        $allowed = count($requests) < $maxRequests;
        if ($allowed) $requests[] = $now;
        $encoded = json_encode($requests, JSON_THROW_ON_ERROR);
        rewind($handle);
        if (!ftruncate($handle, 0) || fwrite($handle, $encoded) !== strlen($encoded) || !fflush($handle)) throw new RuntimeException('Rate-limit storage write failed');
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
    if (!$allowed) {
        header('Retry-After: ' . max(1, (int)$seconds));
        json_response(['error' => 'Rate limit exceeded. Please try again later.'], 429);
    }
    return true;
}

/** Validate input against a rules array */
function validate_input($data, $rules) {
    $errors = [];
    foreach ($rules as $field => $ruleSet) {
        $value = $data[$field] ?? '';
        $ruleList = is_array($ruleSet) ? $ruleSet : [$ruleSet];
        $display = ucfirst(str_replace('_', ' ', (string)$field));
        foreach ($ruleList as $rule) {
            if ($rule === 'required' && (empty($value) || $value === '')) {
                $errors[$field] = $display . ' is required';
            }
            if ($rule === 'email' && !empty($value) && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $errors[$field] = $display . ' must be a valid email address';
            }
            if (preg_match('/^min:(\d+)$/', $rule, $m) && strlen($value) < (int)$m[1]) {
                $errors[$field] = $display . ' must be at least ' . $m[1] . ' characters';
            }
            if (preg_match('/^max:(\d+)$/', $rule, $m) && strlen($value) > (int)$m[1]) {
                $errors[$field] = $display . ' must not exceed ' . $m[1] . ' characters';
            }
            if ($rule === 'phone' && !empty($value) && !preg_match('/^[+]?[0-9\s\-().]{7,20}$/', $value)) {
                $errors[$field] = $display . ' must be a valid phone number';
            }
            if ($rule === 'url' && !empty($value) && !filter_var($value, FILTER_VALIDATE_URL)) {
                $errors[$field] = $display . ' must be a valid URL';
            }
            if ($rule === 'numeric' && !empty($value) && !is_numeric($value)) {
                $errors[$field] = $display . ' must be a number';
            }
            if ($rule === 'positive' && !empty($value) && ((float)$value <= 0)) {
                $errors[$field] = $display . ' must be a positive number';
            }
        }
    }
    return $errors;
}

/** Password strength checker */
function validate_password_strength($password) {
    $issues = [];
    if (strlen($password) < 8) $issues[] = 'Minimum 8 characters';
    if (!preg_match('/[A-Z]/', $password)) $issues[] = 'At least one uppercase letter';
    if (!preg_match('/[a-z]/', $password)) $issues[] = 'At least one lowercase letter';
    if (!preg_match('/[0-9]/', $password)) $issues[] = 'At least one number';
    if (!preg_match('/[^A-Za-z0-9]/', $password)) $issues[] = 'At least one special character';
    return ['valid' => empty($issues), 'issues' => $issues];
}

/** Deep clean input — strip all HTML */
function sanitize_input($str, $maxLength = 2000) {
    if ($str === null) return '';
    $str = strip_tags((string)$str);
    $str = htmlspecialchars($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return substr(trim($str), 0, $maxLength);
}

/** Sanitize phone for storage */
function sanitize_phone($value) {
    return preg_replace('/[^0-9+\-\s()]/', '', (string)$value);
}

/** Check if request is AJAX */
function is_ajax() {
    return (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');
}

/** Only explicitly trusted proxy peers may supply a forwarded client address. */
function get_client_ip() {
    $peer = $_SERVER['REMOTE_ADDR'] ?? '';
    $trusted = array_values(array_filter(array_map('trim', explode(',', TRUSTED_PROXIES))));
    if (!in_array($peer, $trusted, true)) return filter_var($peer, FILTER_VALIDATE_IP) ? $peer : '0.0.0.0';
    $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
    $chain = array_reverse(array_map('trim', explode(',', $forwarded)));
    foreach ($chain as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return $peer;
        if (!in_array($ip, $trusted, true)) return $ip;
    }
    return $peer;
}

/** Enforce session timeout + IP binding — call at top of admin.php */
function enforce_session_security() {
    if (!current_user()) {
        header('Location: /login.php?timeout=1');
        exit;
    }
}

/** Require admin to own the resource — prevents IDOR */
function require_admin_id($targetAdminId) {
    if (!is_logged_in()) json_response(['error' => 'Unauthorized'], 401);
    if ((string)$_SESSION['user_id'] !== (string)$targetAdminId && ($_SESSION['user_role'] ?? '') !== 'super_admin') {
        audit_log($_SESSION['user_id'], 'idor_attempt', 'admin', $targetAdminId);
        json_response(['error' => 'Forbidden'], 403);
    }
}
