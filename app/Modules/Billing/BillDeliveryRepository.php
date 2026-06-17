<?php
// File: app/Modules/Billing/BillDeliveryRepository.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Repository;

class BillDeliveryRepository extends Repository
{
    public const STATUSES = [
        'PENDING' => 'PENDING',
        'VERIFIED' => 'VERIFIED',
        'REJECTED' => 'REJECTED',
        'DELIVERED' => 'DELIVERED',
    ];

    /**
     * Create a delivery log entry for a bill.
     *
     * @param int $nBillId Bill ID
     * @param int $nVerifiedByUser User ID doing the verification
     * @return int Delivery log ID
     */
    public function createDeliveryLog(int $nBillId, int $nVerifiedByUser): int
    {
        // Get bill item count
        $billItems = $this->db->prepare(
            "SELECT COUNT(*) AS cnt FROM tbl_bill_items WHERE nBillId = ? AND nTenantId = ? AND nStatus != 3"
        );
        $billItems->execute([$nBillId, $this->tenantId]);
        $nItemsBillCount = (int) ($billItems->fetchColumn() ?? 0);

        return $this->insert(
            "INSERT INTO tbl_bill_delivery_log
                (nTenantId, nBillId, nVerifiedByUser, nDeliveryStatus, nItemsBillCount)
             VALUES (?, ?, ?, 'PENDING', ?)",
            [$this->tenantId, $nBillId, $nVerifiedByUser, $nItemsBillCount]
        );
    }

    /**
     * Get delivery log for a bill.
     *
     * @param int $nBillId Bill ID
     * @return array|null Delivery log or null
     */
    public function getDeliveryLog(int $nBillId): ?array
    {
        return $this->fetchOne(
            "SELECT nId, nBillId, nVerifiedByUser, dVerifiedAt, nDeliveryStatus,
                    nItemsVerifiedCount, nItemsBillCount, vVerificationNotes,
                    vRejectionReason, dDeliveredToCustomerAt
             FROM   tbl_bill_delivery_log
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nBillId, $this->tenantId]
        );
    }

    /**
     * Mark a bill as ready for delivery.
     *
     * @param int $nBillId Bill ID
     * @return int Number of affected rows
     */
    public function markReadyForDelivery(int $nBillId): int
    {
        return $this->update(
            "UPDATE tbl_bill_delivery_log
             SET    nDeliveryStatus = 'VERIFIED'
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nBillId, $this->tenantId]
        );
    }

    /**
     * Verify delivery - count items and check against bill.
     *
     * @param int $nBillId Bill ID
     * @param int $nItemsVerified Count of items verified
     * @param string|null $vNotes Verification notes
     * @return int Number of affected rows
     */
    public function verifyDelivery(int $nBillId, int $nItemsVerified, ?string $vNotes = null): int
    {
        return $this->update(
            "UPDATE tbl_bill_delivery_log
             SET    nDeliveryStatus = 'VERIFIED', nItemsVerifiedCount = ?, 
                    dVerifiedAt = NOW(), vVerificationNotes = ?
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nItemsVerified, $vNotes, $nBillId, $this->tenantId]
        );
    }

    /**
     * Reject delivery - reason for rejection (mismatch, damaged, etc).
     *
     * @param int $nBillId Bill ID
     * @param string $vReason Rejection reason
     * @return int Number of affected rows
     */
    public function rejectDelivery(int $nBillId, string $vReason): int
    {
        return $this->update(
            "UPDATE tbl_bill_delivery_log
             SET    nDeliveryStatus = 'REJECTED', dVerifiedAt = NOW(), vRejectionReason = ?
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$vReason, $nBillId, $this->tenantId]
        );
    }

    /**
     * Mark as delivered to customer.
     *
     * @param int $nBillId Bill ID
     * @param string|null $dDeliveredAt Delivery timestamp
     * @return int Number of affected rows
     */
    public function markDelivered(int $nBillId, ?string $dDeliveredAt = null): int
    {
        if ($dDeliveredAt === null) {
            $dDeliveredAt = date('Y-m-d H:i:s');
        }

        return $this->update(
            "UPDATE tbl_bill_delivery_log
             SET    nDeliveryStatus = 'DELIVERED', dDeliveredToCustomerAt = ?
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$dDeliveredAt, $nBillId, $this->tenantId]
        );
    }

    /**
     * Get delivery queue (pending deliveries).
     *
     * @param string|null $status Filter by status (PENDING, VERIFIED, etc)
     * @param int $page Page number
     * @param int $perPage Records per page
     * @return array ['data' => [...], 'total' => int]
     */
    public function getDeliveryQueue(?string $status = 'PENDING', int $page = 1, int $perPage = 25): array
    {
        $conditions = ['bdl.nTenantId = ?', 'bdl.nStatus != 3'];
        $bindings = [$this->tenantId];

        if ($status && isset(self::STATUSES[$status])) {
            $conditions[] = 'bdl.nDeliveryStatus = ?';
            $bindings[] = $status;
        }

        $where = implode(' AND ', $conditions);

        $total = $this->countRows(
            "FROM tbl_bill_delivery_log bdl
             JOIN tbl_bills b ON b.nId = bdl.nBillId
             WHERE {$where}",
            $bindings
        );

        $offset = $this->offset($page, $perPage);
        $pageBindings = array_merge($bindings, [$perPage, $offset]);

        $rows = $this->fetchAll(
            "SELECT bdl.nId, bdl.nBillId, bdl.nVerifiedByUser, bdl.dVerifiedAt,
                    bdl.nDeliveryStatus, bdl.nItemsVerifiedCount, bdl.nItemsBillCount,
                    b.vBillNumber, b.nCustomerId, b.vCustomerName, b.vCustomerPhone,
                    b.nGrandTotal, b.nAmountPaid, b.nPendingAmount
             FROM   tbl_bill_delivery_log bdl
             JOIN   tbl_bills b ON b.nId = bdl.nBillId
             WHERE  {$where}
             ORDER  BY bdl.dCreatedAt ASC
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
     * Get delivery status for a bill.
     *
     * @param int $nBillId Bill ID
     * @return string|null Delivery status or null
     */
    public function getDeliveryStatus(int $nBillId): ?string
    {
        $row = $this->fetchOne(
            "SELECT nDeliveryStatus FROM tbl_bill_delivery_log
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nBillId, $this->tenantId]
        );

        return $row ? $row['nDeliveryStatus'] : null;
    }

    /**
     * Get count of pending deliveries.
     *
     * @param string|null $status Filter by status
     * @return int Count
     */
    public function getPendingDeliveryCount(?string $status = 'PENDING'): int
    {
        $extra = '';
        $params = [$this->tenantId];

        if ($status && isset(self::STATUSES[$status])) {
            $extra = 'AND nDeliveryStatus = ?';
            $params[] = $status;
        }

        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM tbl_bill_delivery_log
             WHERE  nTenantId = ? {$extra} AND nStatus != 3",
            $params
        );

        return (int) ($row['cnt'] ?? 0);
    }

    /**
     * Check if delivery items count matches bill items count.
     * If counts mismatch, delivery is rejected.
     *
     * @param int $nBillId Bill ID
     * @return bool True if counts match or delivery not yet verified
     */
    public function countsMismatch(int $nBillId): bool
    {
        $log = $this->getDeliveryLog($nBillId);
        if (!$log || $log['nDeliveryStatus'] !== 'VERIFIED') {
            return false; // Not yet verified, no mismatch
        }

        return ((int) $log['nItemsVerifiedCount']) !== ((int) $log['nItemsBillCount']);
    }

    /**
     * Soft delete a delivery log record (nStatus = 3).
     * Used when bill is cancelled.
     *
     * @param int $nBillId Bill ID
     * @return int Number of affected rows
     */
    public function deleteDeliveryLog(int $nBillId): int
    {
        return $this->update(
            "UPDATE tbl_bill_delivery_log
             SET    nStatus = 3
             WHERE  nBillId = ? AND nTenantId = ?",
            [$nBillId, $this->tenantId]
        );
    }
}
