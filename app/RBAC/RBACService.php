<?php
// app/RBAC/RBACService.php

declare(strict_types=1);

namespace App\RBAC;

use App\Core\Database;
use App\Core\Exceptions\HttpException;
use PDO;

final class RBACService
{
	private PDO $db;
    private static ?array $permCache = null;

    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();

        // FIX 1: Database::tenant() not getInstance()
        $this->db = Database::tenant();
    }

    /**
     * Assert current user has permission. Throws 403 if not.
     */
    public function can(string $permKey): void
    {
        if (!$this->check($permKey)) {
            throw new HttpException('Access denied.', 403);
        }
    }

    /**
     * Check without throwing.
     */
    public function check(string $permKey): bool
    {
        return in_array($permKey, $this->loadPermissions(), true);
    }

    public function hasRole(string $roleKey): bool
    {
        return ($_SESSION['role'] ?? '') === $roleKey;
    }

    public function getCurrentUser(): ?array
    {
        if (empty($_SESSION['user_id'])) return null;

        $stmt = $this->db->prepare(
            "SELECT nId, nClinicId, vName, vEmail, nStatus
             FROM tbl_users WHERE nId = ? AND nStatus = 1 LIMIT 1"
        );
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getPermissionsForRole(int $roleId): array
    {
        $stmt = $this->db->prepare(
            "SELECT vPermKey FROM tbl_role_permissions WHERE nRoleId = ?"
        );
        $stmt->execute([$roleId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function saveRolePermissions(int $roleId, array $permKeys, int $clinicId): void
    {
        // FIX 2: $this->db IS the PDO object — no ->getPdo() wrapper needed
        $this->db->beginTransaction();
        try {
            $this->db->prepare(
                "DELETE FROM tbl_role_permissions WHERE nRoleId = ?"
            )->execute([$roleId]);

            $ins = $this->db->prepare(
                "INSERT IGNORE INTO tbl_role_permissions (nRoleId, vPermKey) VALUES (?, ?)"
            );
            foreach ($permKeys as $key) {
                $ins->execute([$roleId, $key]);
            }

            $this->db->commit();
            self::$permCache = null;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function loadPermissions(): array
    {
        if (self::$permCache !== null) return self::$permCache;

        $roleKey  = $_SESSION['role']      ?? '';
        // FIX 3: tenant_id not clinic_id
        $clinicId = $_SESSION['tenant_id'] ?? 0;

        if ($roleKey === '' || $clinicId === 0) {
            return self::$permCache = [];
        }

        $stmt = $this->db->prepare(
            "SELECT rp.vPermKey
             FROM tbl_role_permissions rp
             INNER JOIN tbl_roles r ON r.nId = rp.nRoleId
             WHERE r.vRoleKey = ? AND r.nClinicId = ?"
        );
        $stmt->execute([$roleKey, $clinicId]);
        return self::$permCache = $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
