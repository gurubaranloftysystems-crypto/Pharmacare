<?php
// File: app/Modules/Billing/BillLockRepository.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Repository;

class BillLockRepository extends Repository
{
    /**
     * Lock a bill (operator isolation).
     * One lock per bill (UNIQUE constraint).
     *
     * @param int $nBillId Bill ID
     * @param int $nLockedByUser User ID who locked
     * @param int $nCounterId POS counter ID
     * @param string|null $vLockReason Optional reason
     * @return int Lock record ID
     */
    public function lock(int $nBillId, int $nLockedByUser, int $nCounterId, ?string $vLockReason = null): int
    {
        return $this->insert(
            "INSERT INTO tbl_bill_locks
                (nTenantId, nBillId, nLockedByUser, nCounterId, vLockReason, bIsActive)
             VALUES (?, ?, ?, ?, ?, 1)",
            [$this->tenantId, $nBillId, $nLockedByUser, $nCounterId, $vLockReason]
        );
    }

    /**
     * Unlock a bill (release from hold).
     * Sets bIsActive = 0 and records who released it.
     *
     * @param int $nBillId Bill ID
     * @param int $nReleasedByUser User ID who released (original operator or Manager)
     * @return int Number of affected rows
     */
    public function unlock(int $nBillId, int $nReleasedByUser): int
    {
        return $this->update(
            "UPDATE tbl_bill_locks
             SET    bIsActive = 0, nReleasedByUser = ?, dReleasedAt = NOW()
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nReleasedByUser, $nBillId, $this->tenantId]
        );
    }

    /**
     * Check if a bill is currently locked.
     *
     * @param int $nBillId Bill ID
     * @return bool
     */
    public function isLocked(int $nBillId): bool
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM tbl_bill_locks
             WHERE  nBillId = ? AND nTenantId = ? AND bIsActive = 1 AND nStatus != 3",
            [$nBillId, $this->tenantId]
        );
        return ((int) ($row['cnt'] ?? 0)) > 0;
    }

    /**
     * Get the user who locked a bill.
     * Returns null if bill is not locked.
     *
     * @param int $nBillId Bill ID
     * @return int|null User ID or null
     */
    public function getLockedBy(int $nBillId): ?int
    {
        $row = $this->fetchOne(
            "SELECT nLockedByUser FROM tbl_bill_locks
             WHERE  nBillId = ? AND nTenantId = ? AND bIsActive = 1 AND nStatus != 3",
            [$nBillId, $this->tenantId]
        );
        return $row ? (int) $row['nLockedByUser'] : null;
    }

    /**
     * Get full lock information for a bill.
     *
     * @param int $nBillId Bill ID
     * @return array|null Lock details or null if not locked
     */
    public function getLockedInfo(int $nBillId): ?array
    {
        return $this->fetchOne(
            "SELECT nId, nBillId, nLockedByUser, nCounterId, vLockReason,
                    bIsActive, dLockedAt, dReleasedAt, nReleasedByUser
             FROM   tbl_bill_locks
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nBillId, $this->tenantId]
        );
    }

    /**
     * Check if a user can retrieve (unlock) a locked bill.
     * Original operator OR Manager with override permission can retrieve.
     * Implemented by service/controller, but repository returns lock info.
     *
     * @param int $nBillId Bill ID
     * @param int $requestingUser User ID requesting
     * @return bool
     */
    public function canRetrieveLocked(int $nBillId, int $requestingUser): bool
    {
        $lock = $this->getLockedInfo($nBillId);
        if (!$lock || !$lock['bIsActive']) {
            return true; // Not locked, can retrieve
        }
        // Original operator can retrieve; Manager override checked in Service/Controller
        return (int) $lock['nLockedByUser'] === $requestingUser;
    }

    /**
     * Get all bills locked by a specific user.
     *
     * @param int $nUserId User ID
     * @return array Array of locked bills
     */
    public function getLocksByUser(int $nUserId): array
    {
        return $this->fetchAll(
            "SELECT nId, nBillId, nCounterId, vLockReason, dLockedAt
             FROM   tbl_bill_locks
             WHERE  nTenantId = ? AND nLockedByUser = ? AND bIsActive = 1 AND nStatus != 3
             ORDER  BY dLockedAt ASC",
            [$this->tenantId, $nUserId]
        );
    }

    /**
     * Get all currently active locks in this tenant.
     *
     * @return array Array of active locks
     */
    public function getActiveLocks(): array
    {
        return $this->fetchAll(
            "SELECT nId, nBillId, nLockedByUser, nCounterId, vLockReason, dLockedAt
             FROM   tbl_bill_locks
             WHERE  nTenantId = ? AND bIsActive = 1 AND nStatus != 3
             ORDER  BY dLockedAt ASC",
            [$this->tenantId]
        );
    }

    /**
     * Release a lock by Manager override.
     * Sets bIsActive = 0 and records the manager who released it.
     *
     * @param int $nBillId Bill ID
     * @param int $nManagerId Manager/admin user ID
     * @return int Number of affected rows
     */
    public function releaseLockByManager(int $nBillId, int $nManagerId): int
    {
        return $this->update(
            "UPDATE tbl_bill_locks
             SET    bIsActive = 0, nReleasedByUser = ?, dReleasedAt = NOW()
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nManagerId, $nBillId, $this->tenantId]
        );
    }

    /**
     * Soft delete a lock record (nStatus = 3).
     * Used when bill itself is cancelled/deleted.
     *
     * @param int $nBillId Bill ID
     * @return int Number of affected rows
     */
    public function deleteLock(int $nBillId): int
    {
        return $this->update(
            "UPDATE tbl_bill_locks
             SET    nStatus = 3
             WHERE  nBillId = ? AND nTenantId = ?",
            [$nBillId, $this->tenantId]
        );
    }
}
