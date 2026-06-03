<?php
// app/Auth/AuthService.php

declare(strict_types=1);

namespace App\Modules\Auth;

use App\Core\Database;

final class AuthService
{
   // private Database $db;

   private \PDO $db;

	public function __construct()
	{
		$this->db = Database::tenant();  // ✅ matches your Database class
	}

    /**
     * @return true|false|array{error:string,until:string}
     */
    //public function attempt(string $email, string $password, int $clinicId): true|false|array
    public function attempt(string $email, string $password, int $clinicId): bool|array
	{
        $stmt = $this->db->prepare(
            "SELECT nId, vName, vPasswordHash, nFailedAttempts, dLockedUntil
             FROM tbl_users
             WHERE vEmail=? AND nClinicId=? AND nStatus=1 LIMIT 1"
        );
        $stmt->execute([$email, $clinicId]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$user) return false;

        if ($user['dLockedUntil'] && strtotime($user['dLockedUntil']) > time()) {
            return ['error' => 'locked', 'until' => $user['dLockedUntil']];
        }

        if (!password_verify($password, $user['vPasswordHash'])) {
            $attempts = (int)$user['nFailedAttempts'] + 1;
            if ($attempts >= 5) {
                $until = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                $this->db->prepare(
                    "UPDATE tbl_users SET nFailedAttempts=?, dLockedUntil=? WHERE nId=?"
                )->execute([$attempts, $until, $user['nId']]);
            } else {
                $this->db->prepare(
                    "UPDATE tbl_users SET nFailedAttempts=? WHERE nId=?"
                )->execute([$attempts, $user['nId']]);
            }
            return false;
        }

        $roleStmt = $this->db->prepare(
            "SELECT r.vRoleKey FROM tbl_roles r
             INNER JOIN tbl_user_roles ur ON ur.nRoleId=r.nId
             WHERE ur.nUserId=? LIMIT 1"
        );
        $roleStmt->execute([$user['nId']]);
        $roleKey = $roleStmt->fetchColumn() ?: '';

        $this->db->prepare(
            "UPDATE tbl_users SET nFailedAttempts=0, dLockedUntil=NULL, dLastLogin=NOW() WHERE nId=?"
        )->execute([$user['nId']]);

		// Save slug BEFORE regenerating session
		$tenantSlug = $_SESSION['tenant_slug'] ?? '';
$tenantSlug = $_SESSION['tenant_slug'] ?? '';
$tenantId   = $_SESSION['tenant_id']   ?? 0;
$tenantDb   = $_SESSION['tenant_db']   ?? '';
$tenantName = $_SESSION['tenant_name'] ?? '';

		session_regenerate_id(true);
		$_SESSION['user_id']     = $user['nId'];
		$_SESSION['user_name']   = $user['vName'];
		$_SESSION['clinic_id']   = $clinicId;
		$_SESSION['tenant_id']   = $clinicId;
		$_SESSION['tenant_slug'] = $tenantSlug;   // ← restore after regenerate
		$_SESSION['role']        = $roleKey;
		// Preserve tenant_slug set by TenantMiddleware before login POST
		if (empty($_SESSION['tenant_slug'])) {
			$_SESSION['tenant_slug'] = $_SESSION['tenant_slug'] ?? '';
		}

        return true;
    }

    public function logout(): void
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public function getCurrentUser(): ?array
    {
        if (empty($_SESSION['user_id'])) return null;
        $stmt = $this->db->prepare(
            "SELECT nId, nClinicId, vName, vEmail, vPhone, dLastLogin
             FROM tbl_users WHERE nId=? AND nStatus=1 LIMIT 1"
        );
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    public static function hashPassword(string $plain): string
    {
        return password_hash($plain, PASSWORD_BCRYPT, ['cost' => 12]);
    }
}
