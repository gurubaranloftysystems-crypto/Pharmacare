<?php
// app/Modules/Admin/RoleController.php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Core\Database;
use App\Core\Config;
use App\RBAC\RBACService;
use App\RBAC\Permissions;

class RoleController
{
    private Database    $db;
    private RBACService $rbac;
    private int         $clinicId;

    public function __construct()
    {
        $this->db       = Database::getInstance();
        $this->rbac     = new RBACService();
        $this->clinicId = (int) ($_SESSION['clinic_id'] ?? Config::get('CLINIC_ID', '0'));
    }

    // ── index ─────────────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->rbac->can(Permissions::ROLE_MANAGE);

        $stmt = $this->db->prepare(
            'SELECT r.nId, r.vRoleKey, r.vRoleName, r.nIsSystem,
                    COUNT(DISTINCT ur.nUserId) as nUserCount
             FROM tbl_roles r
             LEFT JOIN tbl_user_roles ur ON ur.nRoleId = r.nId
             WHERE r.nClinicId IN (0, ?)
             GROUP BY r.nId
             ORDER BY r.vRoleName ASC'
        );
        $stmt->execute([$this->clinicId]);
        $roles = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        require ROOT_PATH . '/Views/admin/roles/index.php';
    }

    // ── permissions ───────────────────────────────────────────────────────────

    public function permissions(int $roleId): void
    {
        $this->rbac->can(Permissions::ROLE_MANAGE);

        $role = $this->findRole($roleId);

        // All permissions grouped by module
        $stmt = $this->db->prepare(
            'SELECT vPermKey, vModule, vDescription FROM tbl_permissions ORDER BY vModule, vPermKey'
        );
        $stmt->execute();
        $allPerms = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Group by module
        $grouped = [];
        foreach ($allPerms as $p) {
            $grouped[$p['vModule']][] = $p;
        }

        // Current assignments
        $assigned = $this->rbac->getPermissionsForRole($roleId);

        require ROOT_PATH . '/Views/admin/roles/permissions.php';
    }

    // ── updatePermissions ─────────────────────────────────────────────────────

    public function updatePermissions(int $roleId): void
    {
        $this->rbac->can(Permissions::ROLE_MANAGE);

        $role = $this->findRole($roleId);

        if ($role['nIsSystem'] && $this->clinicId === 0) {
            $this->jsonError('System roles cannot be modified at global level.');
        }

        $permKeys = (array) ($_POST['perms'] ?? []);
        $this->rbac->saveRolePermissions($roleId, $permKeys, $this->clinicId);

        $this->jsonSuccess('Permissions updated successfully.');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function findRole(int $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM tbl_roles WHERE nId = ? AND nClinicId IN (0, ?)'
        );
        $stmt->execute([$id, $this->clinicId]);
        $role = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$role) {
            http_response_code(404);
            exit('Role not found.');
        }
        return $role;
    }

    private function jsonSuccess(string $message, array $data = []): never
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true, 'message' => $message, 'data' => $data]);
        exit;
    }

    private function jsonError(string $message): never
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $message]);
        exit;
    }
}
