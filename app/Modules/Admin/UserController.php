<?php
// app/Modules/Admin/UserController.php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Auth\AuthService;
use App\Core\Database;
use App\Core\Config;
use App\RBAC\RBACService;
use App\RBAC\Permissions;

class UserController
{
    //private Database    $db;
	private \PDO $db;
    private RBACService $rbac;
    private int         $clinicId;

    public function __construct()
    {
        //$this->db       = Database::getInstance();
		$this->db = Database::tenant();
        $this->rbac     = new RBACService();
        $this->clinicId = (int) ($_SESSION['clinic_id'] ?? Config::get('CLINIC_ID', '0'));
    }

    // ── index ─────────────────────────────────────────────────────────────────

    public function index(): void
    {
        //$this->rbac->can(Permissions::USER_VIEW);
		  $this->rbac->can(Permissions::USER_MANAGE);

        $search = trim($_GET['q'] ?? '');
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 25;
        $offset = ($page - 1) * $limit;
        $like   = "%{$search}%";

        $total = $this->db->prepare(
            'SELECT COUNT(*) FROM tbl_users
             WHERE nClinicId = ? AND nStatus != 3
             AND (vName LIKE ? OR vEmail LIKE ?)'
        );
        $total->execute([$this->clinicId, $like, $like]);
        $totalCount = (int) $total->fetchColumn();

        $stmt = $this->db->prepare(
            'SELECT u.nId, u.vName, u.vEmail, u.vPhone, u.nStatus, u.dLastLogin,
                    r.vRoleKey, r.vRoleName
             FROM tbl_users u
             LEFT JOIN tbl_user_roles ur ON ur.nUserId = u.nId
             LEFT JOIN tbl_roles r       ON r.nId = ur.nRoleId AND r.nClinicId = u.nClinicId
             WHERE u.nClinicId = ? AND u.nStatus != 3
             AND (u.vName LIKE ? OR u.vEmail LIKE ?)
             ORDER BY u.vName ASC
             LIMIT ? OFFSET ?'
        );
        $stmt->execute([$this->clinicId, $like, $like, $limit, $offset]);
        $users = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        require ROOT_PATH . '/Views/admin/users/index.php';
    }

    // ── create ────────────────────────────────────────────────────────────────

    public function create(): void
    {
        $this->rbac->can(Permissions::USER_MANAGE);
        $roles = $this->getRoles();
        require ROOT_PATH . '/Views/admin/users/create.php';
    }

    // ── store ─────────────────────────────────────────────────────────────────

    public function store(): void
    {
        $this->rbac->can(Permissions::USER_MANAGE);

        $errors = $this->validateUserInput($_POST);
        if ($errors) {
            $this->jsonError('Validation failed.', $errors);
        }

        // Duplicate email check
        $dup = $this->db->prepare(
            'SELECT nId FROM tbl_users WHERE vEmail = ? AND nClinicId = ? AND nStatus != 3'
        );
        $dup->execute([trim($_POST['vEmail']), $this->clinicId]);
        if ($dup->fetch()) {
            $this->jsonError('Validation failed.', ['vEmail' => 'Email already exists.']);
        }

        $hash = AuthService::hashPassword($_POST['password']);

       $this->db->prepare(
    'INSERT INTO tbl_users (nClinicId, vName, vEmail, vPhone, vPasswordHash, nStatus, nCreatedBy)
     VALUES (?, ?, ?, ?, ?, 1, ?)'
)->execute([
    $this->clinicId,
    trim($_POST['vName']),
    trim($_POST['vEmail']),
    trim($_POST['vPhone'] ?? ''),
    $hash,
    $_SESSION['user_id'] ?? null,
]);

        $userId = (int) $this->db->lastInsertId();
        // Role goes into tbl_user_roles separately
if (!empty($_POST['nRoleId'])) {
    $this->db->prepare(
        'INSERT IGNORE INTO tbl_user_roles (nUserId, nRoleId) VALUES (?, ?)'
    )->execute([$userId, (int) $_POST['nRoleId']]);
}

        $this->db->prepare(
            'INSERT IGNORE INTO tbl_user_roles (nUserId, nRoleId) VALUES (?, ?)'
        )->execute([$userId, $roleId]);

        $this->jsonSuccess('User created successfully.', ['id' => $userId]);
    }

    // ── edit ──────────────────────────────────────────────────────────────────

    public function edit(int $id): void
    {
        $this->rbac->can(Permissions::USER_MANAGE);
        $user  = $this->findUser($id);
        $roles = $this->getRoles();
        $isSelf = ($id === (int) ($_SESSION['user_id'] ?? 0));
        require ROOT_PATH . '/Views/admin/users/edit.php';
    }

    // ── update ────────────────────────────────────────────────────────────────

    public function update(int $id): void
    {
        $this->rbac->can(Permissions::USER_MANAGE);
        $user   = $this->findUser($id);
        $isSelf = ($id === (int) ($_SESSION['user_id'] ?? 0));

        $errors = $this->validateUserInput($_POST, $id);
        if ($errors) {
            $this->jsonError('Validation failed.', $errors);
        }

        $this->db->prepare(
            'UPDATE tbl_users SET vName = ?, vEmail = ?, vPhone = ?, dUpdatedAt = NOW()
             WHERE nId = ? AND nClinicId = ?'
        )->execute([
            trim($_POST['vName']),
            trim($_POST['vEmail']),
            trim($_POST['vPhone'] ?? ''),
            $id,
            $this->clinicId,
        ]);

        // Cannot change own role
        if (!$isSelf && !empty($_POST['role_id'])) {
            $this->db->prepare('DELETE FROM tbl_user_roles WHERE nUserId = ?')->execute([$id]);
            $this->db->prepare(
                'INSERT IGNORE INTO tbl_user_roles (nUserId, nRoleId) VALUES (?, ?)'
            )->execute([$id, (int) $_POST['role_id']]);
        }

        $this->jsonSuccess('User updated successfully.');
    }

    // ── deactivate ────────────────────────────────────────────────────────────

    public function deactivate(int $id): void
    {
        $this->rbac->can(Permissions::USER_MANAGE);

        if ($id === (int) ($_SESSION['user_id'] ?? 0)) {
            $this->jsonError('You cannot deactivate your own account.');
        }

        $this->db->prepare(
            'UPDATE tbl_users SET nStatus = 2 WHERE nId = ? AND nClinicId = ?'
        )->execute([$id, $this->clinicId]);

        $this->jsonSuccess('User deactivated.');
    }

    // ── reactivate ────────────────────────────────────────────────────────────

    public function reactivate(int $id): void
    {
        $this->rbac->can(Permissions::USER_MANAGE);

        $this->db->prepare(
            'UPDATE tbl_users SET nStatus = 1 WHERE nId = ? AND nClinicId = ?'
        )->execute([$id, $this->clinicId]);

        $this->jsonSuccess('User reactivated.');
    }

    // ── resetPassword ─────────────────────────────────────────────────────────

    public function resetPassword(int $id): void
    {
        $this->rbac->can(Permissions::USER_MANAGE);

        $newPass = trim($_POST['password'] ?? '');
        if (strlen($newPass) < 8) {
            $this->jsonError('Password must be at least 8 characters.');
        }

        $hash = AuthService::hashPassword($newPass);

        $this->db->prepare(
            'UPDATE tbl_users
             SET vPasswordHash = ?, nFailedAttempts = 0, dLockedUntil = NULL
             WHERE nId = ? AND nClinicId = ?'
        )->execute([$hash, $id, $this->clinicId]);

        $this->jsonSuccess('Password reset successfully.');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function findUser(int $id): array
    {
        $stmt = $this->db->prepare(
            'SELECT u.*, r.nId as nRoleId, r.vRoleKey
             FROM tbl_users u
             LEFT JOIN tbl_user_roles ur ON ur.nUserId = u.nId
             LEFT JOIN tbl_roles r       ON r.nId = ur.nRoleId
             WHERE u.nId = ? AND u.nClinicId = ? AND u.nStatus != 3'
        );
        $stmt->execute([$id, $this->clinicId]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$user) {
            http_response_code(404);
            exit('User not found.');
        }
        return $user;
    }

    private function getRoles(): array
    {
        $stmt = $this->db->prepare(
            'SELECT nId, vRoleKey, vRoleName FROM tbl_roles
             WHERE nClinicId IN (0, ?) ORDER BY vRoleName ASC'
        );
        $stmt->execute([$this->clinicId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    private function validateUserInput(array $data, ?int $excludeId = null): array
    {
        $errors = [];
        if (empty(trim($data['vName'] ?? '')))  $errors['vName']  = 'Name is required.';
        if (empty(trim($data['vEmail'] ?? ''))) $errors['vEmail'] = 'Email is required.';
        elseif (!filter_var(trim($data['vEmail']), FILTER_VALIDATE_EMAIL))
                                               $errors['vEmail'] = 'Invalid email format.';
        if ($excludeId === null && empty(trim($data['password'] ?? '')))
                                               $errors['password'] = 'Password is required.';
        if ($excludeId === null && strlen(trim($data['password'] ?? '')) < 8)
                                               $errors['password'] = 'Password must be at least 8 characters.';
        if (empty($data['nRoleId']))           $errors['nRoleId'] = 'Role is required.';
        return $errors;
    }

    private function jsonSuccess(string $message, array $data = []): never
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true, 'message' => $message, 'data' => $data]);
        exit;
    }

    private function jsonError(string $message, array $errors = []): never
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => $message, 'errors' => $errors]);
        exit;
    }
}
