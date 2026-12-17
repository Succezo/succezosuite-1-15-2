<?php
require_once __DIR__ . '/../ownership.php';
/**
 * Role-Based Access Control (RBAC) System
 * Full permission management with role inheritance
 */
class RoleManager
{
    private $pdo;

    public function __construct($pdo)
    {
        $this->pdo = $pdo;
    }

    // ─── Default Roles ───
    public function seedDefaultRoles($adminId)
    {
        $roles = [
            [
                'id' => 'admin',
                'name' => 'Administrator',
                'description' => 'Manage all business operations',
                'permissions' => [
                    'dashboard', 'bookings', 'pos', 'inventory', 'customers',
                    'billing', 'labels', 'reports', 'landing_builder', 'form_builder',
                    'chat_wizard', 'whatsapp', 'meetings', 'payments', 'shipments',
                    'settings', 'staff', 'google', 'microsoft'
                ],
                'is_system' => 1
            ],
            [
                'id' => 'manager',
                'name' => 'Manager',
                'description' => 'Manage daily operations, view reports',
                'permissions' => [
                    'dashboard', 'bookings', 'pos', 'inventory', 'customers',
                    'billing', 'labels', 'reports', 'meetings'
                ],
                'is_system' => 1
            ],
            [
                'id' => 'receptionist',
                'name' => 'Receptionist',
                'description' => 'Handle bookings and customer check-in',
                'permissions' => [
                    'dashboard', 'bookings', 'customers', 'pos'
                ],
                'is_system' => 1
            ],
            [
                'id' => 'accountant',
                'name' => 'Accountant',
                'description' => 'Manage billing, invoices, payments',
                'permissions' => [
                    'dashboard', 'billing', 'payments', 'shipments', 'reports', 'customers'
                ],
                'is_system' => 1
            ],
            [
                'id' => 'inventory_manager',
                'name' => 'Inventory Manager',
                'description' => 'Manage stock and inventory',
                'permissions' => [
                    'dashboard', 'inventory', 'labels', 'reports'
                ],
                'is_system' => 1
            ],
            [
                'id' => 'support',
                'name' => 'Support Agent',
                'description' => 'Handle chat wizard and customer queries',
                'permissions' => [
                    'dashboard', 'chat_wizard', 'customers'
                ],
                'is_system' => 1
            ],
            [
                'id' => 'marketer',
                'name' => 'Marketer',
                'description' => 'Manage landing pages, forms, campaigns',
                'permissions' => [
                    'dashboard', 'landing_builder', 'form_builder', 'whatsapp', 'reports'
                ],
                'is_system' => 1
            ],
            [
                'id' => 'viewer',
                'name' => 'Viewer',
                'description' => 'Read-only access',
                'permissions' => [
                    'dashboard', 'bookings', 'customers', 'reports'
                ],
                'is_system' => 1
            ]
        ];

        $adminId = resource_owner_id($adminId);
        foreach ($roles as $role) {
            $stmt = $this->pdo->prepare("
                INSERT IGNORE INTO roles (id, admin_id, name, description, permissions, is_system, created_at)
                VALUES (?,?,?,?,?,?,NOW())
            ");
            $stmt->execute([
                hash('sha256', $adminId . ':role:' . $role['id']),
                $adminId,
                $role['name'],
                $role['description'],
                json_encode($role['permissions']),
                $role['is_system']
            ]);
        }

        // Business role metadata never changes the authenticated administrator's base role.
    }

    private function validateRole($name, $permissions): array
    {
        if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 100) throw new InvalidArgumentException('Role name is required (maximum 100 characters)');
        if (!is_array($permissions) || !array_is_list($permissions)) throw new InvalidArgumentException('Permissions must be a list');
        foreach ($permissions as $permission) {
            if (!is_string($permission) || !isset(self::getAllPermissions()[$permission])) throw new InvalidArgumentException('Unknown permission');
        }
        return array_values(array_unique($permissions));
    }

    private function requireRole($roleId, $adminId): array
    {
        $role = $this->getRole($roleId, $adminId);
        if (!$role) throw new ResourceNotFound('Role not found');
        return $role;
    }

    private function requireMember($userId, $adminId): void
    {
        if ($userId === $adminId) return;
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE id=? AND admin_id=? AND is_active=1');
        $stmt->execute([$userId, $adminId]);
        if (!$stmt->fetchColumn()) throw new ResourceNotFound('Member not found');
    }

    private function atomic(callable $operation): mixed
    {
        $started = !$this->pdo->inTransaction();
        if ($started) $this->pdo->beginTransaction();
        try {
            $result = $operation();
            if ($started) $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($started && $this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function createRole($adminId, $name, $description, $permissions)
    {
        $adminId = resource_owner_id($adminId);
        $permissions = $this->validateRole($name, $permissions);
        $id = bin2hex(random_bytes(16));
        $this->pdo->prepare('INSERT INTO roles (id,admin_id,name,description,permissions,is_system,created_at) VALUES (?,?,?,?,?,0,NOW())')
            ->execute([$id,$adminId,trim($name),$description,json_encode($permissions)]);
        return $id;
    }

    public function updateRole($roleId, $name, $description, $permissions, $adminId = null)
    {
        $adminId = resource_owner_id($adminId);
        $this->requireRole($roleId, $adminId);
        $permissions = $this->validateRole($name, $permissions);
        $this->pdo->prepare('UPDATE roles SET name=?,description=?,permissions=?,updated_at=NOW() WHERE id=? AND admin_id=?')
            ->execute([trim($name),$description,json_encode($permissions),$roleId,$adminId]);
        return true;
    }

    public function deleteRole($roleId, $adminId = null)
    {
        $adminId = resource_owner_id($adminId);
        return $this->atomic(function () use ($roleId,$adminId) {
            $role = $this->requireRole($roleId, $adminId);
            if ($role['is_system']) throw new DomainException('System roles cannot be deleted');
            $this->pdo->prepare('DELETE FROM role_assignments WHERE role_id=? AND admin_id=?')->execute([$roleId,$adminId]);
            return $this->pdo->prepare('DELETE FROM roles WHERE id=? AND admin_id=?')->execute([$roleId,$adminId]);
        });
    }

    public function getRoles($adminId)
    {
        $adminId = resource_owner_id($adminId);
        $stmt = $this->pdo->prepare('SELECT * FROM roles WHERE admin_id=? ORDER BY is_system DESC,name ASC');
        $stmt->execute([$adminId]);
        return $this->decodeRoles($stmt->fetchAll());
    }

    private function decodeRoles(array $roles): array
    {
        foreach ($roles as &$role) $role['permissions'] = json_decode($role['permissions'] ?? '[]',true) ?: [];
        return $roles;
    }

    public function getRole($roleId, $adminId = null)
    {
        $adminId = resource_owner_id($adminId);
        $stmt = $this->pdo->prepare('SELECT * FROM roles WHERE id=? AND admin_id=?');
        $stmt->execute([$roleId,$adminId]);
        $roles = $this->decodeRoles($stmt->fetchAll());
        return $roles[0] ?? false;
    }

    public function assignRole($userId, $roleId, $adminId)
    {
        $adminId = resource_owner_id($adminId);
        $this->requireMember($userId,$adminId);
        $this->requireRole($roleId,$adminId);
        return $this->pdo->prepare('INSERT INTO role_assignments (id,user_id,role_id,admin_id,assigned_at) VALUES (?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE updated_at=NOW()')
            ->execute([bin2hex(random_bytes(16)),$userId,$roleId,$adminId]);
    }

    public function assignMultipleRoles($userId, $roleIds, $adminId)
    {
        $adminId = resource_owner_id($adminId);
        if (!is_array($roleIds) || !array_is_list($roleIds)) throw new InvalidArgumentException('Roles must be a list');
        return $this->atomic(function () use ($userId,$roleIds,$adminId) {
            $this->requireMember($userId,$adminId);
            foreach ($roleIds as $roleId) $this->requireRole($roleId,$adminId);
            $this->pdo->prepare('DELETE FROM role_assignments WHERE user_id=? AND admin_id=?')->execute([$userId,$adminId]);
            foreach (array_unique($roleIds) as $roleId) $this->assignRole($userId,$roleId,$adminId);
            return true;
        });
    }

    public function removeRole($userId, $roleId, $adminId = null)
    {
        $adminId = resource_owner_id($adminId);
        $this->requireMember($userId,$adminId);
        $this->requireRole($roleId,$adminId);
        return $this->pdo->prepare('DELETE FROM role_assignments WHERE user_id=? AND role_id=? AND admin_id=?')->execute([$userId,$roleId,$adminId]);
    }

    public function getUserRoles($userId, $adminId = null)
    {
        $adminId = resource_owner_id($adminId);
        $stmt = $this->pdo->prepare('SELECT r.* FROM roles r JOIN role_assignments ra ON r.id=ra.role_id AND r.admin_id=ra.admin_id WHERE ra.user_id=? AND ra.admin_id=? AND (ra.expires_at IS NULL OR ra.expires_at>NOW())');
        $stmt->execute([$userId,$adminId]);
        return $this->decodeRoles($stmt->fetchAll());
    }

    public function getRoleMembers($roleId, $adminId = null)
    {
        $adminId = resource_owner_id($adminId);
        $this->requireRole($roleId,$adminId);
        $stmt = $this->pdo->prepare('SELECT u.id,u.name,u.email,u.phone,u.role,ra.assigned_at FROM users u JOIN role_assignments ra ON u.id=ra.user_id AND u.admin_id=ra.admin_id WHERE ra.role_id=? AND ra.admin_id=? AND (ra.expires_at IS NULL OR ra.expires_at>NOW())');
        $stmt->execute([$roleId,$adminId]);
        return $stmt->fetchAll();
    }

    public function hasPermission($userId, $permission, $adminId = null)
    {
        // Legacy wildcard rows cannot confer platform authority.
        return isset(self::getAllPermissions()[$permission]) && in_array($permission,$this->getUserPermissions($userId,$adminId),true);
    }

    public function hasAnyPermission($userId, $permissions, $adminId = null)
    {
        foreach ($permissions as $permission) if ($this->hasPermission($userId,$permission,$adminId)) return true;
        return false;
    }

    public function hasAllPermissions($userId, $permissions, $adminId = null)
    {
        foreach ($permissions as $permission) if (!$this->hasPermission($userId,$permission,$adminId)) return false;
        return true;
    }

    public function getUserPermissions($userId, $adminId = null)
    {
        $all = [];
        foreach ($this->getUserRoles($userId,$adminId) as $role) {
            foreach ($role['permissions'] as $permission) if (isset(self::getAllPermissions()[$permission])) $all[$permission]=true;
        }
        return array_keys($all);
    }

    // ─── All Available Permissions ───
    public static function getAllPermissions()
    {
        return [
            'dashboard' => 'Dashboard',
            'bookings' => 'Bookings & Appointments',
            'pos' => 'Point of Sale',
            'inventory' => 'Inventory Management',
            'customers' => 'Customer Management',
            'billing' => 'Billing & Invoices',
            'labels' => 'Label Printing',
            'reports' => 'Reports & Analytics',
            'landing_builder' => 'Landing Page Builder',
            'form_builder' => 'Form Builder',
            'chat_wizard' => 'Chat Wizard',
            'whatsapp' => 'WhatsApp',
            'meetings' => 'Meeting Scheduling',
            'payments' => 'Payment Gateways',
            'shipments' => 'Shipments & Couriers',
            'google' => 'Google Workspace',
            'google_calendar' => 'Google Calendar',
            'google_gmail' => 'Gmail',
            'google_drive' => 'Google Drive',
            'google_contacts' => 'Google Contacts',
            'google_meet' => 'Google Meet',
            'gmb' => 'Google My Business',
            'microsoft' => 'Microsoft 365',
            'm365_outlook' => 'Outlook Email',
            'm365_calendar' => 'Outlook Calendar',
            'm365_teams' => 'Microsoft Teams',
            'm365_onedrive' => 'OneDrive',
            'm365_sharepoint' => 'SharePoint',
            'm365_contacts' => 'Outlook Contacts',
            'm365_users' => 'User Management (M365)',
            'staff' => 'Staff Management',
            'settings' => 'System Settings',
            'roles' => 'Role & Permission Management',
            'integrations' => 'Integration Settings',
            'notifications' => 'Notification Settings',
            'sms' => 'SMS Management',
            'automations' => 'Automation Rules',
            'api_access' => 'API Access'
        ];
    }
}
