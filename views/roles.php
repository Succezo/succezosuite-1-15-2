<?php
require_once __DIR__ . "/_init.php";
require_role(['admin','super_admin']);
require_once __DIR__ . '/../includes/roles/index.php';
$pdo = Database::getConnection();
$rm = new RoleManager($pdo);
$roleMessage = ''; $roleError = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireCsrfToken();
    try {
        switch ($_POST['role_action'] ?? '') {
            case 'save':
                $id = $_POST['role_id'] ?? '';
                if ($id) $rm->updateRole($id,$_POST['name'] ?? '',$_POST['description'] ?? '',$_POST['permissions'] ?? [],$user['id']);
                else $rm->createRole($user['id'],$_POST['name'] ?? '',$_POST['description'] ?? '',$_POST['permissions'] ?? []);
                $roleMessage = 'Role saved.'; break;
            case 'delete':
                $rm->deleteRole($_POST['role_id'] ?? '',$user['id']);
                $roleMessage = 'Role deleted.'; break;
            case 'seed':
                $rm->seedDefaultRoles($user['id']);
                $roleMessage = 'Default business roles added.'; break;
            default: throw new InvalidArgumentException('Invalid action');
        }
    } catch (ResourceNotFound $e) { http_response_code(404); $roleError = $e->getMessage();
    } catch (DomainException|InvalidArgumentException $e) { http_response_code(422); $roleError = $e->getMessage();
    } catch (Throwable $e) { http_response_code(500); error_log('Role form failed: '.$e->getMessage()); $roleError = 'Unable to save the role.'; }
}
$roles = $rm->getRoles($user['id']);
$editing = !empty($_GET['edit']) ? $rm->getRole($_GET['edit'],$user['id']) : null;
if (!empty($_GET['edit']) && !$editing) { http_response_code(404); exit('Role not found'); }
$currentView = 'roles'; $pageTitle = 'Roles & Permissions';
$csrfToken = csrf_token();
include __DIR__ . '/../templates/layout.php';
?>
<div class="bg-white rounded-xl border p-5">
  <h3 class="font-semibold mb-3"><i class="fas fa-user-shield mr-2 text-brand-600"></i>Roles & Permissions</h3>
  <p class="text-gray-500 text-sm mb-4">Business permission profiles belong to your business. Administrator account authority is managed separately.</p>
  <?php if ($roleMessage): ?><p role="status"><?= htmlspecialchars($roleMessage) ?></p><?php endif ?>
  <?php if ($roleError): ?><p role="alert"><?= htmlspecialchars($roleError) ?></p><?php endif ?>
  <form method="post" class="mb-4">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <button name="role_action" value="seed" class="border rounded p-2">Add default business roles</button>
  </form>
  <div class="space-y-3" id="rolesList">
  <?php foreach ($roles as $role): ?>
    <div class="border rounded-lg p-4">
      <h4 class="font-medium"><?= htmlspecialchars($role['name']) ?></h4>
      <p class="text-sm"><?= htmlspecialchars($role['description'] ?? '') ?></p>
      <p class="text-xs text-gray-500"><?= htmlspecialchars(implode(', ', $role['permissions'])) ?></p>
      <a href="/admin.php?view=roles&amp;edit=<?= urlencode($role['id']) ?>">Edit</a>
      <?php if (!$role['is_system']): ?>
      <form method="post" class="inline">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
        <input type="hidden" name="role_id" value="<?= htmlspecialchars($role['id']) ?>">
        <button name="role_action" value="delete">Delete</button>
      </form>
      <?php endif ?>
    </div>
  <?php endforeach ?>
  <?php if (!$roles): ?><p>No roles have been created for this business.</p><?php endif ?>
  </div>
  <form method="post" class="mt-6 space-y-3">
    <h4 class="font-semibold"><?= $editing ? 'Edit role' : 'Create role' ?></h4>
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <input type="hidden" name="role_action" value="save">
    <input type="hidden" name="role_id" value="<?= htmlspecialchars($editing['id'] ?? '') ?>">
    <label class="block">Name <input class="border rounded p-2" name="name" required maxlength="100" value="<?= htmlspecialchars($editing['name'] ?? '') ?>"></label>
    <label class="block">Description <input class="border rounded p-2" name="description" value="<?= htmlspecialchars($editing['description'] ?? '') ?>"></label>
    <fieldset><legend>Permissions</legend><div class="grid grid-cols-2 gap-2">
    <?php foreach (RoleManager::getAllPermissions() as $key=>$label): ?>
      <label><input type="checkbox" name="permissions[]" value="<?= htmlspecialchars($key) ?>" <?= in_array($key,$editing['permissions'] ?? [],true) ? 'checked' : '' ?>> <?= htmlspecialchars($label) ?></label>
    <?php endforeach ?>
    </div></fieldset>
    <button class="bg-brand-600 text-white rounded p-2">Save role</button>
  </form>
</div>
