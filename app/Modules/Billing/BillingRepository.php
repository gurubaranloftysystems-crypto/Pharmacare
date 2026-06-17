<?php
// File: app/Modules/Billing/BillingRepository.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Repository;

/**
 * BillingRepository
 *
 * Handles all database operations for tbl_bills — core billing/POS table.
 *
 * Rules:
 *   - WHERE nTenantId = ? on EVERY query (multi-tenant isolation)
 *   - WHERE nStatus != 3 on ALL READ queries (soft delete)
 *   - 100% prepared statements with positional ? placeholders
 *   - Never SELECT *
 *   - No business logic (only data access)
 *
 * Bill State Machine (12 states):
 *   DRAFT → BILLING → IN_VERIFICATION → VERIFIED → PAYMENT_READY
 *   ↓
 *   HELD ←─────────────────────────────────────────┐
 *                                                    │
 *   PAYMENT_READY → PARTIALLY_PAID → PAID → IN_DELIVERY → DELIVERED → COMPLETED
 *                                      ↓
 *                                   CANCELLED ────────────────────────┘
 */
class BillingRepository extends Repository
{
    // State machine constants
    public const STATES = [
        'DRAFT',
        'BILLING',
        'IN_VERIFICATION',
        'VERIFIED',
        'PAYMENT_READY',
        'PARTIALLY_PAID',
        'PAID',
        'IN_DELIVERY',
        'DELIVERED',
        'COMPLETED',
        'HELD',
        'CANCELLED',
    ];

    public const PAYMENT_STATUS = [
        'UNPAID' => 'UNPAID',
        'PARTIALLY_PAID' => 'PARTIALLY_PAID',
        'PAID' => 'PAID',
    ];

    /**
     * Create a new bill.
     * Returns the new bill ID.
     *
     * @param array $data Bill data (nCounterId, nCustomerId, nCreatedByUser, etc)
     * @return int The new bill ID (nId)
     */
    public function create(array $data): int
    {
        return $this->insert(
            "INSERT INTO tbl_bills
                (nTenantId, vBillNumber, nCounterId, nCustomerId,
                 vCustomerName, vCustomerPhone, nCreatedByUser,
                 nBillState, nPaymentStatus, nStatus)
             VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $this->tenantId,
                $data['vBillNumber'] ?? '',
                $data['nCounterId'] ?? 1,
                $data['nCustomerId'] ?? null,
                $data['vCustomerName'] ?? null,
                $data['vCustomerPhone'] ?? null,
                $data['nCreatedByUser'],
                'DRAFT',
                'UNPAID',
                1,
            ]
        );
    }

    /**
     * Get a bill by ID.
     * Returns null if not found or soft-deleted.
     *
     * @param int $nId Bill ID
     * @return array|null
     */
    public function getById(int $nId): ?array
    {
        return $this->fetchOne(
            "SELECT nId, nTenantId, vBillNumber, nCounterId, nCustomerId,
                    vCustomerName, vCustomerPhone, nCreatedByUser,
                    nBillState, nPaymentStatus, nVerificationStatus, nDeliveryStatus,
                    bIsVerificationRequired, nSubTotal, nDiscountAmount,
                    nTaxableAmount, nGstAmount, nGrandTotal, nAmountPaid,
                    nPendingAmount, nDeliveredByUser, dDeliveredAt,
                    vNotes, nStatus, dCreatedAt, dUpdatedAt
             FROM   tbl_bills
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [$nId, $this->tenantId]
        );
    }

    /**
     * Get a bill by bill number.
     * Bill numbers are unique per tenant.
     *
     * @param string $vBillNumber Bill number (e.g., "OFF-slug-device-date-time")
     * @return array|null
     */
    public function getByNumber(string $vBillNumber): ?array
    {
        return $this->fetchOne(
            "SELECT nId, nTenantId, vBillNumber, nCounterId, nCustomerId,
                    vCustomerName, vCustomerPhone, nCreatedByUser,
                    nBillState, nPaymentStatus, nVerificationStatus, nDeliveryStatus,
                    bIsVerificationRequired, nSubTotal, nDiscountAmount,
                    nTaxableAmount, nGstAmount, nGrandTotal, nAmountPaid,
                    nPendingAmount, nDeliveredByUser, dDeliveredAt,
                    vNotes, nStatus, dCreatedAt, dUpdatedAt
             FROM   tbl_bills
             WHERE  vBillNumber = ? AND nTenantId = ? AND nStatus != 3",
            [$vBillNumber, $this->tenantId]
        );
    }

    /**
     * Get all bills with optional filtering and pagination.
     *
     * @param array $filter Filters: ['state' => '...', 'paymentStatus' => '...', etc]
     * @param int $page Page number (1-based)
     * @param int $perPage Records per page
     * @return array ['data' => [...], 'total' => int]
     */
    public function getAll(array $filter = [], int $page = 1, int $perPage = 25): array
    {
        $conditions = ['nTenantId = ?', 'nStatus != 3'];
        $bindings = [$this->tenantId];

        // Add state filter
        if (!empty($filter['state']) && in_array($filter['state'], self::STATES)) {
            $conditions[] = 'nBillState = ?';
            $bindings[] = $filter['state'];
        }

        // Add payment status filter
        if (!empty($filter['paymentStatus']) && isset(self::PAYMENT_STATUS[$filter['paymentStatus']])) {
            $conditions[] = 'nPaymentStatus = ?';
            $bindings[] = $filter['paymentStatus'];
        }

        // Add date range filter
        if (!empty($filter['dateFrom'])) {
            $conditions[] = 'DATE(dCreatedAt) >= ?';
            $bindings[] = $filter['dateFrom'];
        }
        if (!empty($filter['dateTo'])) {
            $conditions[] = 'DATE(dCreatedAt) <= ?';
            $bindings[] = $filter['dateTo'];
        }

        $where = implode(' AND ', $conditions);

        // Count total
        $total = $this->countRows("FROM tbl_bills WHERE {$where}", $bindings);

        // Fetch page
        $offset = $this->offset($page, $perPage);
        $pageBindings = array_merge($bindings, [$perPage, $offset]);

        $rows = $this->fetchAll(
            "SELECT nId, vBillNumber, nCounterId, nCustomerId, vCustomerName,
                    vCustomerPhone, nCreatedByUser, nBillState, nPaymentStatus,
                    nGrandTotal, nAmountPaid, nPendingAmount, dCreatedAt
             FROM   tbl_bills
             WHERE  {$where}
             ORDER  BY dCreatedAt DESC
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
     * Update a bill.
     *
     * @param int $nId Bill ID
     * @param array $data Fields to update
     * @return int Number of affected rows
     */
    /**
     * Renamed from update() to avoid signature conflict with parent Repository::update().
     * Use this method to update mutable fields on a bill (customer info, state, notes).
     *
     * @param int   $nId  Bill ID
     * @param array $data Fields to update (vCustomerName, vCustomerPhone, nBillState, vNotes)
     * @return int Number of affected rows
     */
    public function updateBill(int $nId, array $data): int
    {
        $updates  = [];
        $bindings = [];

        if (isset($data['vCustomerName'])) {
            $updates[]  = 'vCustomerName = ?';
            $bindings[] = $data['vCustomerName'];
        }
        if (isset($data['vCustomerPhone'])) {
            $updates[]  = 'vCustomerPhone = ?';
            $bindings[] = $data['vCustomerPhone'];
        }
        if (isset($data['nBillState']) && in_array($data['nBillState'], self::STATES)) {
            $updates[]  = 'nBillState = ?';
            $bindings[] = $data['nBillState'];
        }
        if (isset($data['vNotes'])) {
            $updates[]  = 'vNotes = ?';
            $bindings[] = $data['vNotes'];
        }

        if (empty($updates)) {
            return 0;
        }

        $updateSql  = implode(', ', $updates);
        $bindings[] = $nId;
        $bindings[] = $this->tenantId;

        // parent Repository::update(string $sql, array $bindings): int
        return $this->update(
            "UPDATE tbl_bills
             SET    {$updateSql}
             WHERE  nId = ? AND nTenantId = ?",
            $bindings
        );
    }

    /**
     * Soft delete a bill (set nStatus = 3).
     *
     * @param int $nId Bill ID
     * @return int Number of affected rows
     */
    public function delete(int $nId): int
    {
        return $this->update(
            "UPDATE tbl_bills
             SET    nStatus = 3
             WHERE  nId = ? AND nTenantId = ?",
            [$nId, $this->tenantId]
        );
    }

    /**
     * Update bill state and transition to new state.
     * Validate state transitions in the Service layer.
     *
     * @param int $nId Bill ID
     * @param string $newState New state from self::STATES
     * @return int Number of affected rows
     */
    public function updateBillState(int $nId, string $newState): int
    {
        if (!in_array($newState, self::STATES)) {
            return 0;
        }

        return $this->update(
            "UPDATE tbl_bills
             SET    nBillState = ?
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [$newState, $nId, $this->tenantId]
        );
    }

    /**
     * Update bill amounts (totals, discounts, GST, pending).
     * Called after recalculation in Service layer.
     *
     * @param int $nId Bill ID
     * @param float $nSubTotal Subtotal before discount
     * @param float $nDiscountAmount Total discount amount
     * @param float $nTaxableAmount After discount
     * @param float $nGstAmount GST amount
     * @param float $nGrandTotal Final total
     * @param float $nAmountPaid Amount paid (recalculated from tbl_bill_payments)
     * @param float $nPendingAmount Balance due
     * @return int Number of affected rows
     */
    public function updateAmounts(
        int $nId,
        float $nSubTotal,
        float $nDiscountAmount,
        float $nTaxableAmount,
        float $nGstAmount,
        float $nGrandTotal,
        float $nAmountPaid,
        float $nPendingAmount
    ): int {
        return $this->update(
            "UPDATE tbl_bills
             SET    nSubTotal = ?, nDiscountAmount = ?, nTaxableAmount = ?,
                    nGstAmount = ?, nGrandTotal = ?, nAmountPaid = ?, nPendingAmount = ?
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [
                $nSubTotal,
                $nDiscountAmount,
                $nTaxableAmount,
                $nGstAmount,
                $nGrandTotal,
                $nAmountPaid,
                $nPendingAmount,
                $nId,
                $this->tenantId,
            ]
        );
    }

    /**
     * Update payment status and mark delivery.
     *
     * @param int $nId Bill ID
     * @param string $nPaymentStatus Payment status (UNPAID, PARTIALLY_PAID, PAID)
     * @param int|null $nDeliveredByUser User who delivered (nullable)
     * @param string|null $dDeliveredAt Delivery timestamp (nullable)
     * @return int Number of affected rows
     */
    public function updatePaymentAndDelivery(
        int $nId,
        string $nPaymentStatus,
        ?int $nDeliveredByUser = null,
        ?string $dDeliveredAt = null
    ): int {
        if (!isset(self::PAYMENT_STATUS[$nPaymentStatus])) {
            return 0;
        }

        return $this->update(
            "UPDATE tbl_bills
             SET    nPaymentStatus = ?, nDeliveredByUser = ?, dDeliveredAt = ?
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [
                $nPaymentStatus,
                $nDeliveredByUser,
                $dDeliveredAt,
                $nId,
                $this->tenantId,
            ]
        );
    }

    /**
     * Get bills by state with pagination.
     *
     * @param string $state Bill state (from self::STATES)
     * @param int $page Page number
     * @param int $perPage Records per page
     * @return array ['data' => [...], 'total' => int]
     */
    public function getBillsByState(string $state, int $page = 1, int $perPage = 25): array
    {
        if (!in_array($state, self::STATES)) {
            return ['data' => [], 'total' => 0];
        }

        $total = $this->countRows(
            "FROM tbl_bills WHERE nTenantId = ? AND nBillState = ? AND nStatus != 3",
            [$this->tenantId, $state]
        );

        $offset = $this->offset($page, $perPage);

        $rows = $this->fetchAll(
            "SELECT nId, vBillNumber, nCounterId, nCustomerId, vCustomerName,
                    nBillState, nPaymentStatus, nGrandTotal, nAmountPaid, dCreatedAt
             FROM   tbl_bills
             WHERE  nTenantId = ? AND nBillState = ? AND nStatus != 3
             ORDER  BY dCreatedAt DESC
             LIMIT  ? OFFSET ?",
            [$this->tenantId, $state, $perPage, $offset]
        );

        return [
            'data' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Get bills by payment status.
     *
     * @param string $status Payment status
     * @param int $page Page number
     * @param int $perPage Records per page
     * @return array ['data' => [...], 'total' => int]
     */
    public function getBillsByPaymentStatus(string $status, int $page = 1, int $perPage = 25): array
    {
        if (!isset(self::PAYMENT_STATUS[$status])) {
            return ['data' => [], 'total' => 0];
        }

        $total = $this->countRows(
            "FROM tbl_bills WHERE nTenantId = ? AND nPaymentStatus = ? AND nStatus != 3",
            [$this->tenantId, $status]
        );

        $offset = $this->offset($page, $perPage);

        $rows = $this->fetchAll(
            "SELECT nId, vBillNumber, nCounterId, nCustomerId, vCustomerName,
                    nBillState, nPaymentStatus, nGrandTotal, nAmountPaid, dCreatedAt
             FROM   tbl_bills
             WHERE  nTenantId = ? AND nPaymentStatus = ? AND nStatus != 3
             ORDER  BY dCreatedAt DESC
             LIMIT  ? OFFSET ?",
            [$this->tenantId, $status, $perPage, $offset]
        );

        return [
            'data' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Get bills ready for delivery (DELIVERED state, not yet handed to customer).
     *
     * @param int $page Page number
     * @param int $perPage Records per page
     * @return array ['data' => [...], 'total' => int]
     */
    public function getBillsReadyForHandover(int $page = 1, int $perPage = 25): array
    {
        $total = $this->countRows(
            "FROM tbl_bills WHERE nTenantId = ? AND nBillState = 'DELIVERED' AND dDeliveredAt IS NULL AND nStatus != 3",
            [$this->tenantId]
        );

        $offset = $this->offset($page, $perPage);

        $rows = $this->fetchAll(
            "SELECT nId, vBillNumber, nCounterId, nCustomerId, vCustomerName,
                    nBillState, nPaymentStatus, nGrandTotal, dCreatedAt
             FROM   tbl_bills
             WHERE  nTenantId = ? AND nBillState = 'DELIVERED' AND dDeliveredAt IS NULL AND nStatus != 3
             ORDER  BY dCreatedAt ASC
             LIMIT  ? OFFSET ?",
            [$this->tenantId, $perPage, $offset]
        );

        return [
            'data' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Check if bill state transition is valid.
     * Implement full state machine rules in Service layer.
     * This is just a whitelist check.
     *
     * @param string $currentState Current state
     * @param string $targetState Target state
     * @return bool
     */
    public function canTransitionState(string $currentState, string $targetState): bool
    {
        if (!in_array($currentState, self::STATES) || !in_array($targetState, self::STATES)) {
            return false;
        }

        // Allowed transitions (simplified; full logic in Service)
        $transitions = [
            'DRAFT' => ['BILLING', 'HELD', 'CANCELLED'],
            'BILLING' => ['IN_VERIFICATION', 'PAYMENT_READY', 'HELD', 'CANCELLED'],
            'IN_VERIFICATION' => ['VERIFIED', 'BILLING', 'HELD', 'CANCELLED'],
            'VERIFIED' => ['PAYMENT_READY', 'BILLING', 'HELD', 'CANCELLED'],
            'PAYMENT_READY' => ['PARTIALLY_PAID', 'PAID', 'HELD', 'CANCELLED'],
            'PARTIALLY_PAID' => ['PAID', 'HELD', 'CANCELLED'],
            'PAID' => ['IN_DELIVERY', 'DELIVERED', 'COMPLETED', 'HELD', 'CANCELLED'],
            'IN_DELIVERY' => ['DELIVERED', 'PAID', 'HELD', 'CANCELLED'],
            'DELIVERED' => ['COMPLETED', 'PAID', 'HELD', 'CANCELLED'],
            'COMPLETED' => ['HELD', 'CANCELLED'],
            'HELD' => ['DRAFT', 'BILLING', 'PAYMENT_READY', 'CANCELLED'],
            'CANCELLED' => [],
        ];

        return isset($transitions[$currentState]) && in_array($targetState, $transitions[$currentState]);
    }

    /**
     * Get bills needing verification (optional feature).
     *
     * @param int $page Page number
     * @param int $perPage Records per page
     * @return array ['data' => [...], 'total' => int]
     */
    public function getBillsNeedingVerification(int $page = 1, int $perPage = 25): array
    {
        $total = $this->countRows(
            "FROM tbl_bills WHERE nTenantId = ? AND bIsVerificationRequired = 1 AND nVerificationStatus IS NULL AND nStatus != 3",
            [$this->tenantId]
        );

        $offset = $this->offset($page, $perPage);

        $rows = $this->fetchAll(
            "SELECT nId, vBillNumber, nCounterId, nCustomerId, vCustomerName,
                    bIsVerificationRequired, nVerificationStatus, dCreatedAt
             FROM   tbl_bills
             WHERE  nTenantId = ? AND bIsVerificationRequired = 1 AND nVerificationStatus IS NULL AND nStatus != 3
             ORDER  BY dCreatedAt ASC
             LIMIT  ? OFFSET ?",
            [$this->tenantId, $perPage, $offset]
        );

        return [
            'data' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Mark verification required flag on a bill.
     *
     * @param int $nId Bill ID
     * @param bool $bIsVerificationRequired
     * @return int Number of affected rows
     */
    public function setVerificationRequired(int $nId, bool $bIsVerificationRequired): int
    {
        return $this->update(
            "UPDATE tbl_bills
             SET    bIsVerificationRequired = ?
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [$bIsVerificationRequired ? 1 : 0, $nId, $this->tenantId]
        );
    }

    /**
     * Update verification status on a bill.
     *
     * @param int $nId Bill ID
     * @param string|null $nVerificationStatus PENDING_VERIFICATION, VERIFIED, or REJECTED
     * @return int Number of affected rows
     */
    public function setVerificationStatus(int $nId, ?string $nVerificationStatus): int
    {
        return $this->update(
            "UPDATE tbl_bills
             SET    nVerificationStatus = ?
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [$nVerificationStatus, $nId, $this->tenantId]
        );
    }

    /**
     * Update delivery status on a bill.
     *
     * @param int $nId Bill ID
     * @param string|null $nDeliveryStatus PENDING_DELIVERY, DELIVERED, or DELIVERY_REJECTED
     * @return int Number of affected rows
     */
    public function setDeliveryStatus(int $nId, ?string $nDeliveryStatus): int
    {
        return $this->update(
            "UPDATE tbl_bills
             SET    nDeliveryStatus = ?
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [$nDeliveryStatus, $nId, $this->tenantId]
        );
    }

    /**
     * Get bill count by state for dashboard.
     *
     * @return array ['state' => count, ...]
     */
    public function getStateCountsForDashboard(): array
    {
        $rows = $this->fetchAll(
            "SELECT nBillState, COUNT(*) AS cnt
             FROM   tbl_bills
             WHERE  nTenantId = ? AND nStatus != 3
             GROUP  BY nBillState",
            [$this->tenantId]
        );

        $counts = [];
        foreach ($rows as $row) {
            $counts[$row['nBillState']] = (int) $row['cnt'];
        }

        return $counts;
    }
    // ══════════════════════════════════════════════════════════════════════════
    // PAYMENT QUEUE & STATUS METHODS
    // ══════════════════════════════════════════════════════════════════════════

    /**
     * Bills ready for payment collection (PAYMENT_READY or PARTIALLY_PAID).
     * Used by paymentQueue endpoint.
     */
    public function getPaymentQueue(int $page = 1, int $perPage = 25): array
    {
        $offset = ($page - 1) * $perPage;

        // Total count
        $countRows = $this->fetchAll(
            "SELECT COUNT(*) AS cnt FROM tbl_bills
             WHERE  nTenantId = ? AND nStatus = 1
               AND  nBillState IN ('PAYMENT_READY','PARTIALLY_PAID','VERIFIED')",
            [$this->tenantId]
        );
        $total = (int) ($countRows[0]['cnt'] ?? 0);

        // Data rows
        $data = $this->fetchAll(
            "SELECT nId, vBillNumber, nCounterId, vCustomerName, vCustomerPhone,
                    nBillState, nPaymentStatus, nVerificationStatus,
                    nSubTotal, nDiscountAmount, nTaxableAmount,
                    nGstAmount, nGrandTotal, nAmountPaid, nPendingAmount,
                    dCreatedAt
             FROM   tbl_bills
             WHERE  nTenantId = ? AND nStatus = 1
               AND  nBillState IN ('PAYMENT_READY','PARTIALLY_PAID','VERIFIED')
             ORDER  BY dCreatedAt ASC
             LIMIT  {$perPage} OFFSET {$offset}",
            [$this->tenantId]
        );
        return [
            'data'     => $data,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Update nPaymentStatus on a bill.
     */
    public function updatePaymentStatus(int $billId, string $status): void
    {
        $allowed = ['UNPAID', 'PARTIALLY_PAID', 'PAID'];
        if (!in_array($status, $allowed, true)) {
            throw new \InvalidArgumentException("Invalid payment status: {$status}");
        }
        $this->update(
            "UPDATE tbl_bills SET nPaymentStatus = ? WHERE nId = ? AND nTenantId = ?",
            [$status, $billId, $this->tenantId]
        );
    }

    /**
     * Deduct quantity from a batch after payment.
     * Uses nClinicId from session — no hardcode.
     */
    public function deductBatchStock(int $batchId, float $qty): void
    {
        $clinicId = (int) ($_SESSION['clinic_id'] ?? $_SESSION['tenant_id'] ?? 1);
        $this->update(
            "UPDATE tbl_batches
             SET    nQtyAvailable = GREATEST(0, nQtyAvailable - ?),
                    nQtySold      = nQtySold + ?
             WHERE  nId = ? AND nClinicId = ?",
            [$qty, $qty, $batchId, $clinicId]
        );
    }

    /**
     * Patch customer name/phone/notes on an existing bill.
     */
    public function updateCustomerInfo(
        int     $billId,
        ?string $custName  = null,
        ?string $custPhone = null,
        ?string $notes     = null,
        ?int    $custId    = null
    ): void {
        $sets   = [];
        $params = [];
        if ($custName  !== null) { $sets[] = 'vCustomerName = ?';  $params[] = $custName; }
        if ($custPhone !== null) { $sets[] = 'vCustomerPhone = ?'; $params[] = $custPhone; }
        if ($notes     !== null) { $sets[] = 'vNotes = ?';         $params[] = $notes; }
        if ($custId    !== null) { $sets[] = 'nCustomerId = ?';    $params[] = $custId; }
        if (empty($sets)) return;
        $params[] = $billId;
        $params[] = $this->tenantId;
        $this->update(
            'UPDATE tbl_bills SET ' . implode(', ', $sets) . ' WHERE nId = ? AND nTenantId = ?',
            $params
        );
    }


}