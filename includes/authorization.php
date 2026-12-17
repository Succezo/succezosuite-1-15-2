<?php
declare(strict_types=1);
require_once __DIR__ . '/functions.php';

/** Account authority is taken only from admins.role, never client data or business profiles. */
function account_can_access(array $actor, string $module, bool $write = false): bool {
    $aliases = [
        'services'=>'bookings','availability'=>'bookings','staff-schedules'=>'bookings',
        'contacts'=>'customers','leads'=>'customers','pages'=>'landing_builder','landing_pages'=>'landing_builder',
        'forms'=>'form_builder','chat'=>'chat_wizard','campaigns'=>'whatsapp',
        'finance'=>'billing','marketing'=>'landing_builder','industry_templates'=>'landing_builder',
        'inventory_manager'=>'inventory','admin'=>'profile',
    ];
    $module = $aliases[$module] ?? $module;
    $role = $actor['role'] ?? '';
    // V1.2 fix: a business admin owns their own team (view is scoped to $user['id']);
    // previously only the platform super_admin could open Team at all.
    if ($module === 'team') return in_array($role, ['admin', 'super_admin'], true);
    if (in_array($role,['admin','super_admin'],true)) return true;
    if (in_array($module,['profile','auth','notifications'],true)) return true;
    $modules = [
        'manager'=>['dashboard','bookings','pos','inventory','customers','billing','labels','reports','meetings','media','experience','growth'],
        'receptionist'=>['dashboard','bookings','customers','pos'],
        'accountant'=>['dashboard','billing','payments','shipments','reports','customers'],
        'inventory_manager'=>['dashboard','inventory','labels','reports','media'],
        'support'=>['dashboard','chat_wizard','customers'],
        'marketer'=>['dashboard','landing_builder','form_builder','whatsapp','reports','media','experience','growth'],
        'viewer'=>['dashboard','bookings','customers','reports','experience','growth'],
    ];
    if ($role === 'viewer' && $write) return false;
    return in_array($module,$modules[$role] ?? [],true);
}

function require_account_access(string $module, bool $write = false): void {
    if (!account_can_access(require_auth(),$module,$write)) json_response(['error'=>'Forbidden'],403);
}

function guard_api_authority(): void {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '',PHP_URL_PATH) ?: '';
    $parts = explode('/',trim($path,'/'));
    $module = preg_replace('/\.php$/','',$parts[1] ?? '');
    if ($module === 'all-api') $module = (string)($GLOBALS['resource'] ?? '');
    if ($module === 'v2') $module = (string)($GLOBALS['endpoint'] ?? '');
    $write = in_array($_SERVER['REQUEST_METHOD'] ?? 'GET',['POST','PUT','PATCH','DELETE'],true);
    // The v2 API transports read operations as POST JSON.
    if ($module !== '' && ($parts[1] ?? '') === 'v2' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $write = !in_array($GLOBALS['action'] ?? '',['list','get','stats','unread_count','check_permission'],true);
    }
    require_account_access((string)$module,$write);
}
