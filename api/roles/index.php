<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/security_guard.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/roles/index.php';

header('Content-Type: application/json');
guard_api();
require_role(['admin', 'super_admin']);
$pdo = Database::getConnection();
$adminId = getCurrentUserId($pdo);
$rm = new RoleManager($pdo);

$action = $_GET['action'] ?? $_POST['action'] ?? '';
if (in_array($action, ['save','delete','assign','seed'], true) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    json_response(['success'=>false,'error'=>'POST required'],405);
}

try {
switch ($action) {
    case 'save':
        $roleId = $_POST['role_id'] ?? '';
        $name = $_POST['name'] ?? '';
        $description = $_POST['description'] ?? '';
        $permissions = $_POST['permissions'] ?? [];
        if (is_string($permissions)) $permissions = json_decode($permissions,true,32,JSON_THROW_ON_ERROR);

        if ($roleId) {
            $rm->updateRole($roleId, $name, $description, $permissions, $adminId);
        } else {
            $roleId = $rm->createRole($adminId, $name, $description, $permissions);
        }
        echo json_encode(['success' => true, 'id'=>$roleId]);
        break;

    case 'delete':
        $roleId = $_POST['role_id'] ?? '';
        $result = $rm->deleteRole($roleId, $adminId);
        echo json_encode(['success' => $result]);
        break;

    case 'assign':
        $userId = $_POST['user_id'] ?? '';
        $roles = $_POST['roles'] ?? [];
        if (is_string($roles)) $roles = json_decode($roles, true,32,JSON_THROW_ON_ERROR);
        $rm->assignMultipleRoles($userId, $roles, $adminId);
        echo json_encode(['success' => true]);
        break;

    case 'list':
        $roles = $rm->getRoles($adminId);
        echo json_encode(['success' => true, 'roles' => $roles]);
        break;

    case 'check_permission':
        $userId = $_GET['user_id'] ?? $adminId;
        if ($userId !== $adminId) {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE id=? AND admin_id=? AND is_active=1');
            $stmt->execute([$userId,$adminId]);
            if (!$stmt->fetchColumn()) throw new ResourceNotFound('Member not found');
        }
        $permission = $_GET['permission'] ?? '';
        echo json_encode(['success' => true, 'has_permission' => $rm->hasPermission($userId, $permission, $adminId)]);
        break;

    case 'seed':
        $rm->seedDefaultRoles($adminId);
        echo json_encode(['success' => true]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid action']);
}
} catch (ResourceNotFound $e) {
    json_response(['success'=>false,'error'=>$e->getMessage()],404);
} catch (InvalidArgumentException|JsonException $e) {
    json_response(['success'=>false,'error'=>'Invalid role data'],422);
} catch (DomainException $e) {
    json_response(['success'=>false,'error'=>$e->getMessage()],409);
} catch (Throwable $e) {
    error_log('Role operation failed: '.$e->getMessage());
    json_response(['success'=>false,'error'=>'Role operation failed'],500);
}
