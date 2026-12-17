<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/roles/index.php';
require __DIR__ . '/../includes/authorization.php';
if (getenv('BOOKME_TEST_DATABASE') !== DB_NAME || APP_ENV === 'production') throw new RuntimeException('Disposable database required');
$pdo = Database::getConnection();
$pdo->beginTransaction();
$checks = 0;
function role_check(bool $ok, string $name): void {
    global $checks;
    if (!$ok) throw new RuntimeException($name);
    $checks++;
}
try {
    $a = generate_token(); $b = generate_token();
    role_check(!account_can_access(['role'=>'viewer'],'customers',true), 'Viewer cannot write');
    role_check(account_can_access(['role'=>'viewer'],'customers'), 'Viewer can read customer module');
    role_check(!account_can_access(['role'=>'admin'],'team'), 'Business admin cannot provision other admins');
    role_check(account_can_access(['role'=>'accountant'],'billing',true) && !account_can_access(['role'=>'accountant'],'settings'), 'Accountant authority is limited');
    set_setting($pdo,'razorpay_key_secret','Platform-secret','global');
    set_setting($pdo,'site_name','Platform public name','global');
    set_setting($pdo,'razorpay_key_secret','Business-secret',$a);
    role_check(!isset(get_admin_settings($b)['razorpay_key_secret']), 'Business does not inherit platform credentials');
    role_check(get_admin_settings($a)['razorpay_key_secret']==='Business-secret', 'Business reads its own credential');
    role_check(get_admin_settings($b)['site_name']==='Platform public name', 'Public defaults remain available');
    $rm = new RoleManager($pdo);
    $role = $rm->createRole($a, 'Private role', 'Owner A', ['bookings']);
    role_check($rm->getRole($role, $b) === false, 'Foreign role must be hidden');
    try { $rm->updateRole($role, 'Changed', '', ['settings'], $b); throw new LogicException('Foreign role updated'); } catch (DomainException) { $checks++; }
    try { $rm->deleteRole($role, $b); throw new LogicException('Foreign role deleted'); } catch (DomainException) { $checks++; }
    role_check($rm->getRole($role, $a)['name'] === 'Private role', 'Rejected writes leave role unchanged');
    $rm->updateRole($role, 'Owned role', '', ['customers'], $a);
    role_check($rm->getRole($role, $a)['permissions'] === ['customers'], 'Owner can update role');
    $rm->assignRole($a, $role, $a);
    role_check($rm->hasPermission($a, 'customers', $a), 'Owned assignment works');
    role_check(!$rm->hasPermission($a, 'customers', $b), 'Foreign assignment is hidden');
    try { $rm->assignMultipleRoles($b, [$role], $b); throw new LogicException('Foreign role assigned'); } catch (DomainException) { $checks++; }
    try { $rm->assignMultipleRoles($b, [$role], $a); throw new LogicException('Foreign administrator assigned'); } catch (DomainException) { $checks++; }
    role_check($rm->hasPermission($a, 'customers', $a), 'Rejected replacement preserves assignments');
    $rm->seedDefaultRoles($a); $rm->seedDefaultRoles($b); $rm->seedDefaultRoles($a);
    $rolesA = $rm->getRoles($a); $rolesB = $rm->getRoles($b);
    role_check(count($rolesA) === 9 && count($rolesB) === 8, 'Defaults are isolated and idempotent');
    role_check(array_intersect(array_column($rolesA,'id'),array_column($rolesB,'id')) === [], 'Default role identities differ across owners');
    role_check(!$rm->hasPermission($a, '*', $a), 'Seeding never assigns wildcard authority');
    try { $rm->createRole($a, 'Escalation', '', ['*']); throw new LogicException('Wildcard accepted'); } catch (InvalidArgumentException) { $checks++; }
    $rm->deleteRole($role, $a);
    role_check($rm->getRole($role, $a) === false && $rm->getUserRoles($a, $a) === [], 'Owned deletion removes assignments');
    echo "PASS $checks role ownership checks\n";
} finally {
    unset($GLOBALS['bookme_settings']);
    if ($pdo->inTransaction()) $pdo->rollBack();
}
