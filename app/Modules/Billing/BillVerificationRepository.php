<?php
// File: app/Modules/Billing/BillVerificationRepository.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Repository;

class BillVerificationRepository extends Repository
{
    public const STATUSES = [
        'PENDING' => 'PENDING',
        'APPROVED' => 'APPROVED',
        'REJECTED' => 'REJECTED',
        'RESUBMITTED' => 'RESUBMITTED',
    ];

    public const SEVERITY = [
        'LOW' => 'LOW',
        'MEDIUM' => 'MEDIUM',
        'HIGH' => 'HIGH',
        'CRITICAL' => 'CRITICAL',
    ];

    /**
     * Add a bill to verification queue.
     *
     * @param int $nBillId Bill ID
     * @param int $nSentByUser User ID who sent for verification
     * @return int Queue record ID
     */
    public function addToQueue(int $nBillId, int $nSentByUser): int
    {
        return $this->insert(
            "INSERT INTO tbl_bill_verification_queue
                (nTenantId, nBillId, nSentByUser, nVerificationStatus)
             VALUES (?, ?, ?, 'PENDING')",
            [$this->tenantId, $nBillId, $nSentByUser]
        );
    }

    /**
     * Get verification queue with optional status filter.
     *
     * @param string|null $nVerificationStatus Filter by status (PENDING, APPROVED, etc)
     * @param int $page Page number
     * @param int $perPage Records per page
     * @return array ['data' => [...], 'total' => int]
     */
    public function getQueue(?string $nVerificationStatus = 'PENDING', int $page = 1, int $perPage = 25): array
    {
		$bindings = [$this->tenantId];

        // COUNT query — no table alias, so no q. prefix
        $countConditions = ['q2.nTenantId = ?', 'q2.nStatus != 3'];

        if ($nVerificationStatus && isset(self::STATUSES[$nVerificationStatus])) {
            $countConditions[] = 'q2.nVerificationStatus = ?';
            $bindings[]        = $nVerificationStatus;
        }

        $countWhere = implode(' AND ', $countConditions);
        $total = $this->countRows(
            "FROM tbl_bill_verification_queue q2 WHERE {$countWhere}",
            $bindings
        );

        // SELECT query — uses alias q, prefix all columns
        $selectConditions = ['q.nTenantId = ?', 'q.nStatus != 3'];
        if ($nVerificationStatus && isset(self::STATUSES[$nVerificationStatus])) {
            $selectConditions[] = 'q.nVerificationStatus = ?';
        }
        $selectWhere  = implode(' AND ', $selectConditions);
        $offset       = $this->offset($page, $perPage);
        $pageBindings = array_merge($bindings, [$perPage, $offset]);

        $rows = $this->fetchAll(
            "SELECT q.nId, q.nBillId, q.nSentByUser, q.dSentAt, q.nVerifiedByUser,
                    q.dVerifiedAt, q.nVerificationStatus, q.vRejectionReason,
                    q.nRejectionSeverity,
                    b.vBillNumber, b.vCustomerName, b.nGrandTotal,
                    b.nBillState, b.dCreatedAt AS dBillCreatedAt
             FROM   tbl_bill_verification_queue q
             JOIN   tbl_bills b ON b.nId = q.nBillId AND b.nStatus != 3
             WHERE  {$selectWhere}
             ORDER  BY q.dSentAt ASC
             LIMIT  ? OFFSET ?",
            $pageBindings
        );

        return [
            'data' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Get verification status for a bill.
     *
     * @param int $nBillId Bill ID
     * @return array|null Verification record or null
     */
    public function getVerificationStatus(int $nBillId): ?array
    {
        return $this->fetchOne(
            "SELECT nId, nBillId, nSentByUser, dSentAt, nVerifiedByUser,
                    dVerifiedAt, nVerificationStatus, vRejectionReason,
                    nRejectionSeverity
             FROM   tbl_bill_verification_queue
             WHERE  nBillId = ? AND nTenantId = ?",
            [$nBillId, $this->tenantId]
        );
    }

    /**
     * Approve a verification.
     *
     * @param int $nBillId Bill ID
     * @param int $nVerifiedByUser User ID who approved
     * @return int Number of affected rows
     */
    public function approve(int $nBillId, int $nVerifiedByUser): int
    {
        return $this->update(
            "UPDATE tbl_bill_verification_queue
             SET    nVerificationStatus = 'APPROVED', nVerifiedByUser = ?, dVerifiedAt = NOW()
                          WHERE  nBillId = ? AND nTenantId = ?",
            [$nVerifiedByUser, $nBillId, $this->tenantId]
        );
    }

    /**
     * Reject a verification.
     *
     * @param int $nBillId Bill ID
     * @param int $nVerifiedByUser User ID who rejected
     * @param string $vRejectionReason Reason for rejection
     * @param string $nRejectionSeverity Severity level
     * @return int Number of affected rows
     */
    public function reject(int $nBillId, int $nVerifiedByUser, string $vRejectionReason, string $nRejectionSeverity = 'MEDIUM'): int
    {
        if (!isset(self::SEVERITY[$nRejectionSeverity])) {
            $nRejectionSeverity = 'MEDIUM';
        }

        return $this->update(
            "UPDATE tbl_bill_verification_queue
             SET    nVerificationStatus = 'REJECTED', nVerifiedByUser = ?, dVerifiedAt = NOW(),
                    vRejectionReason = ?, nRejectionSeverity = ?
             WHERE  nBillId = ? AND nTenantId = ?",
            [$nVerifiedByUser, $vRejectionReason, $nRejectionSeverity, $nBillId, $this->tenantId]
        );
    }

    /**
     * Resubmit a rejected bill (set status back to PENDING).
     *
     * @param int $nBillId Bill ID
     * @param int $nSentByUser User ID resubmitting
     * @return int Number of affected rows
     */
    public function resubmit(int $nBillId, int $nSentByUser): int
    {
        return $this->update(
            "UPDATE tbl_bill_verification_queue
             SET    nVerificationStatus = 'RESUBMITTED', nSentByUser = ?, dSentAt = NOW(),
                    nVerifiedByUser = NULL, dVerifiedAt = NULL, vRejectionReason = NULL
             WHERE  nBillId = ? AND nTenantId = ?",
            [$nSentByUser, $nBillId, $this->tenantId]
        );
    }

    /**
     * Get verification queue assigned to a specific verifier.
     *
     * @param int $nUserId Verifier user ID
     * @param string|null $status Filter by status
     * @return array Array of queue items
     */
    public function getQueueByVerifier(int $nUserId, ?string $status = 'PENDING'): array
    {
        $extra = '';
        $params = [$this->tenantId, $nUserId];

        if ($status && isset(self::STATUSES[$status])) {
            $extra = 'AND nVerificationStatus = ?';
            $params[] = $status;
        }

        return $this->fetchAll(
            "SELECT nId, nBillId, nSentByUser, dSentAt, nVerificationStatus
             FROM   tbl_bill_verification_queue
             WHERE  nTenantId = ? AND nVerifiedByUser = ? {$extra}
             ORDER  BY dSentAt ASC",
            $params
        );
    }

    /**
     * Get count of items in verification queue.
     *
     * @param string|null $status Filter by status
     * @return int Count
     */
    public function getQueueCount(?string $status = 'PENDING'): int
    {
        $extra = '';
        $params = [$this->tenantId];

        if ($status && isset(self::STATUSES[$status])) {
            $extra = 'AND nVerificationStatus = ?';
            $params[] = $status;
        }

        $row = $this->fetchOne(
			"SELECT COUNT(*) AS cnt FROM tbl_bill_verification_queue
             WHERE  nTenantId = ? {$extra}",
            $params
        );

        return (int) ($row['cnt'] ?? 0);
    }

    /**
     * Get age of a queue item (seconds in queue).
     *
     * @param int $nBillId Bill ID
     * @return int Age in seconds
     */
    public function getAgeInQueue(int $nBillId): int
    {
        $row = $this->fetchOne(
            "SELECT TIMESTAMPDIFF(SECOND, dSentAt, NOW()) AS age
             FROM   tbl_bill_verification_queue
             WHERE  nBillId = ? AND nTenantId = ?",
            [$nBillId, $this->tenantId]
        );

        return (int) ($row['age'] ?? 0);
    }

    /**
     * Soft delete a verification record (nStatus = 3).
     * Used when bill is cancelled.
     *
     * @param int $nBillId Bill ID
     * @return int Number of affected rows
     */
    public function deleteVerification(int $nBillId): int
    {
        return $this->update(
            "UPDATE tbl_bill_verification_queue
             SET    nStatus = 3
             WHERE  nBillId = ? AND nTenantId = ?",
            [$nBillId, $this->tenantId]
        );
    }
}
