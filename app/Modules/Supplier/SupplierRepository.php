<?php
// app/Modules/Supplier/SupplierRepository.php

declare(strict_types=1);

namespace App\Modules\Supplier;

use App\Core\Repository;

/**
 * SupplierRepository
 *
 * All SQL for tbl_suppliers plus read-only queries on:
 *   tbl_grn, tbl_purchase_orders, tbl_purchase_invoices, tbl_supplier_rate_history
 *
 * Rules (enforced here, not in Service):
 *   - Every query on tbl_suppliers includes: WHERE nClinicId = ? AND nStatus != 3
 *   - Never SELECT *  — always name columns explicitly
 *   - Always use positional ? placeholders — never concatenate values
 *   - Never UPDATE or DELETE tbl_supplier_rate_history (insert-only table)
 *   - No business logic — pure data access only
 */
class SupplierRepository extends Repository
{
    public function __construct(int $clinicId)
    {
        parent::__construct($clinicId);
    }

    // ── Sort whitelist ────────────────────────────────────────────────────────

    /**
     * Whitelist of sort keys → actual SQL columns.
     * Interpolated into ORDER BY — never from user input directly.
     */
    private const SORTABLE_COLUMNS = [
        'name'    => 'vSupplierName',
        'contact' => 'vContactPerson',
        'phone'   => 'vPhone',
        'gstin'   => 'vGstin',
        'licence' => 'vDrugLicenceNo',
        'credit'  => 'nCreditDays',
        'status'  => 'nStatus',
    ];

    // ── List & Search ─────────────────────────────────────────────────────────

    /**
     * Paginated supplier list with optional search, status filter, and sort.
     * Never returns nStatus = 3 (deleted) records.
     *
     * @return array{ data: array[], total: int }
     */
    public function getList(
        string $search,
        string $status,
        int    $page,
        int    $perPage,
        string $sort = '',
        string $dir  = 'asc'
    ): array {
        $conditions = ['nClinicId = ?', 'nStatus != 3'];
        $bindings   = [$this->tenantId];

        if ($status === 'active') {
            $conditions[] = 'nStatus = ?';
            $bindings[]   = Supplier::STATUS_ACTIVE;
        } elseif ($status === 'inactive') {
            $conditions[] = 'nStatus = ?';
            $bindings[]   = Supplier::STATUS_INACTIVE;
        } elseif ($status === 'overdue') {
            $conditions[] = 'nStatus = ?';
            $bindings[]   = Supplier::STATUS_ACTIVE;
            $conditions[] = 'EXISTS (
                SELECT 1
                FROM   tbl_purchase_invoices pi
                WHERE  pi.nSupplierId = tbl_suppliers.nId
                  AND  pi.nClinicId   = tbl_suppliers.nClinicId
                  AND  pi.nStatus     = 1
                  AND  DATE_ADD(pi.dInvoiceDate, INTERVAL tbl_suppliers.nCreditDays DAY) < CURDATE()
            )';
        }

        if ($search !== '') {
            $conditions[] = '(vSupplierName LIKE ? OR vPhone LIKE ? OR vGstin LIKE ? OR vCity LIKE ?)';
            $like         = '%' . $search . '%';
            $bindings[]   = $like;
            $bindings[]   = $like;
            $bindings[]   = $like;
            $bindings[]   = $like;
        }

        $where = implode(' AND ', $conditions);

        // Sort column from whitelist only — never interpolate raw user input
        $sortCol = self::SORTABLE_COLUMNS[$sort] ?? null;
        $sortDir = (strtolower($dir) === 'desc') ? 'DESC' : 'ASC';
        $orderBy = $sortCol !== null
            ? "{$sortCol} {$sortDir}, vSupplierName ASC"
            : 'vSupplierName ASC';

        // Count total for pagination
        $total = $this->countRows("FROM tbl_suppliers WHERE {$where}", $bindings);

        // Fetch page
        $offset       = $this->offset($page, $perPage);
        $listBindings = array_merge($bindings, [$perPage, $offset]);

        $rows = $this->fetchAll(
            "SELECT nId, nStatus, vSupplierName, vContactPerson, vPhone,
                    vCity, vGstin, vDrugLicenceNo, nCreditDays, nCreditLimit,
                    dCreatedAt,
                    EXISTS (
                        SELECT 1
                        FROM   tbl_purchase_invoices pi
                        WHERE  pi.nSupplierId = tbl_suppliers.nId
                          AND  pi.nClinicId   = tbl_suppliers.nClinicId
                          AND  pi.nStatus     = 1
                          AND  DATE_ADD(pi.dInvoiceDate, INTERVAL tbl_suppliers.nCreditDays DAY) < CURDATE()
                    ) AS bOverdue
             FROM   tbl_suppliers
             WHERE  {$where}
             ORDER  BY {$orderBy}
             LIMIT  ? OFFSET ?",
            $listBindings
        );

        return ['data' => $rows, 'total' => $total];
    }

    // ── Typeahead ─────────────────────────────────────────────────────────────

    /**
     * Lightweight typeahead list — active suppliers only.
     * Used by PM-03 Purchase supplier dropdown.
     *
     * @return array[]
     */
    public function getLookup(string $search): array
    {
        $bindings = [$this->tenantId];
        $extra    = '';

        if ($search !== '') {
            $extra      = 'AND (vSupplierName LIKE ? OR vDrugLicenceNo LIKE ?)';
            $like       = '%' . $search . '%';
            $bindings[] = $like;
            $bindings[] = $like;
        }

        return $this->fetchAll(
            "SELECT nId, vSupplierName, vDrugLicenceNo, nCreditDays
             FROM   tbl_suppliers
             WHERE  nClinicId = ? AND nStatus = 1 {$extra}
             ORDER  BY vSupplierName ASC
             LIMIT  20",
            $bindings
        );
    }

    // ── Single Record ─────────────────────────────────────────────────────────

    /**
     * Find a supplier by ID scoped to clinic.
     * Returns null if not found or soft-deleted.
     */
    public function findById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT nId, nClinicId, nStatus, vSupplierName, vContactPerson, vPhone,
                    vAlternatePhone, vEmail, vAddress, vCity, vState, vPincode,
                    vGstin, vDrugLicenceNo, vPanNo, nCreditDays, nCreditLimit,
                    dCreatedAt, dUpdatedAt, nCreatedBy, nUpdatedBy
             FROM   tbl_suppliers
             WHERE  nId = ? AND nClinicId = ? AND nStatus != 3",
            [$id, $this->tenantId]
        );
    }

    /**
     * Check for duplicate supplier name within this clinic.
     * Pass $excludeId on edit to skip the current record.
     */
    public function findByName(string $name, ?int $excludeId = null): ?array
    {
        $sql      = "SELECT nId, vSupplierName
                     FROM   tbl_suppliers
                     WHERE  nClinicId = ? AND vSupplierName = ? AND nStatus != 3";
        $bindings = [$this->tenantId, $name];

        if ($excludeId !== null) {
            $sql      .= ' AND nId != ?';
            $bindings[] = $excludeId;
        }

        return $this->fetchOne($sql, $bindings);
    }

    /**
     * Check for duplicate GSTIN within this clinic.
     * Pass $excludeId on edit to skip the current record.
     */
    public function findByGstin(string $gstin, ?int $excludeId = null): ?array
    {
        $sql      = "SELECT nId, vSupplierName
                     FROM   tbl_suppliers
                     WHERE  nClinicId = ? AND vGstin = ? AND nStatus != 3";
        $bindings = [$this->tenantId, $gstin];

        if ($excludeId !== null) {
            $sql      .= ' AND nId != ?';
            $bindings[] = $excludeId;
        }

        return $this->fetchOne($sql, $bindings);
    }

    // ── Writes ────────────────────────────────────────────────────────────────

    /**
     * Insert a new supplier. Returns the new nId.
     */
    public function create(array $data, int $userId): int
    {
        return $this->insert(
            "INSERT INTO tbl_suppliers
                (nClinicId, nStatus, vSupplierName, vContactPerson, vPhone,
                 vAlternatePhone, vEmail, vAddress, vCity, vState, vPincode,
                 vGstin, vDrugLicenceNo, vPanNo, nCreditDays, nCreditLimit,
                 nCreatedBy, nUpdatedBy)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $this->tenantId,
                Supplier::STATUS_ACTIVE,
                $data['vSupplierName'],
                $data['vContactPerson']  ?? null,
                $data['vPhone'],
                $data['vAlternatePhone'] ?? null,
                $data['vEmail']          ?? null,
                $data['vAddress']        ?? null,
                $data['vCity']           ?? null,
                $data['vState']          ?? null,
                $data['vPincode']        ?? null,
                $data['vGstin']          ?? null,
                $data['vDrugLicenceNo'],
                $data['vPanNo']          ?? null,
                $data['nCreditDays']     ?? 30,
                $data['nCreditLimit']    ?? 0.00,
                $userId,
                $userId,
            ]
        );
    }

    /**
     * Update an existing supplier. Returns number of affected rows.
     */
    public function updateById(int $id, array $data, int $userId): int
    {
        return $this->update(
            "UPDATE tbl_suppliers
             SET    vSupplierName   = ?,
                    vContactPerson  = ?,
                    vPhone          = ?,
                    vAlternatePhone = ?,
                    vEmail          = ?,
                    vAddress        = ?,
                    vCity           = ?,
                    vState          = ?,
                    vPincode        = ?,
                    vGstin          = ?,
                    vDrugLicenceNo  = ?,
                    vPanNo          = ?,
                    nCreditDays     = ?,
                    nCreditLimit    = ?,
                    nUpdatedBy      = ?
             WHERE  nId = ? AND nClinicId = ? AND nStatus != 3",
            [
                $data['vSupplierName'],
                $data['vContactPerson']  ?? null,
                $data['vPhone'],
                $data['vAlternatePhone'] ?? null,
                $data['vEmail']          ?? null,
                $data['vAddress']        ?? null,
                $data['vCity']           ?? null,
                $data['vState']          ?? null,
                $data['vPincode']        ?? null,
                $data['vGstin']          ?? null,
                $data['vDrugLicenceNo'],
                $data['vPanNo']          ?? null,
                $data['nCreditDays']     ?? 30,
                $data['nCreditLimit']    ?? 0.00,
                $userId,
                $id,
                $this->tenantId,
            ]
        );
    }

    /**
     * Set nStatus for a supplier (activate / deactivate / soft-delete).
     * dUpdatedAt is auto-updated by the DB ON UPDATE clause.
     */
    public function setStatus(int $id, int $status, int $userId): int
    {
        return $this->update(
            "UPDATE tbl_suppliers
             SET    nStatus    = ?,
                    nUpdatedBy = ?
             WHERE  nId = ? AND nClinicId = ?",
            [$status, $userId, $id, $this->tenantId]
        );
    }

    // ── Read-only cross-module queries ────────────────────────────────────────

    /**
     * Count open purchase orders for a supplier.
     * Stub returns 0 until PM-03 creates tbl_purchase_orders.
     */
    public function countOpenPurchaseOrders(int $supplierId): int
{
    $row = $this->fetchOne(
        "SELECT COUNT(*) AS cnt
         FROM   tbl_purchase_orders
         WHERE  nSupplierId = ? AND nClinicId = ? AND nStatus IN (1, 2)",
        [$supplierId, $this->tenantId]
    );
    return (int) ($row['cnt'] ?? 0);
}

    public function getOpenPosBySupplier(int $supplierId): array
{
    return $this->fetchAll(
        "SELECT po.nId, po.nStatus, po.vPoNumber, po.dPoDate, po.dExpectedDate,
                po.vNotes, po.dCreatedAt, s.vSupplierName,
                COUNT(poi.nId)                                          AS nItemCount,
                COALESCE(SUM(poi.nQtyOrdered  * poi.nPurchaseRate), 0) AS nTotalOrdered,
                COALESCE(SUM(poi.nQtyOrdered),  0)                     AS nTotalQtyOrdered,
                COALESCE(SUM(poi.nQtyReceived), 0)                     AS nTotalQtyReceived
         FROM   tbl_purchase_orders po
         JOIN   tbl_suppliers s              ON s.nId   = po.nSupplierId
         LEFT JOIN tbl_purchase_order_items poi ON poi.nPoId = po.nId
         WHERE  po.nClinicId = ? AND po.nSupplierId = ? AND po.nStatus NOT IN (0, 4)
         GROUP  BY po.nId
         ORDER  BY po.dPoDate DESC, po.dCreatedAt DESC",
        [$this->tenantId, $supplierId]
    );
} 

    /**
     * Count GRN rows linked to this supplier.
     */
    public function countGrnHistory(int $supplierId): int
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt
             FROM   tbl_grn
             WHERE  nSupplierId = ? AND nClinicId = ?",
            [$supplierId, $this->tenantId]
        );

        return (int) ($row['cnt'] ?? 0);
    }

    /**
     * Outstanding unpaid amount for a supplier.
     * Reads tbl_purchase_invoices where nStatus = 1 (unpaid).
     */
    public function getOutstandingAmount(int $supplierId): float
    {
        $row = $this->fetchOne(
            "SELECT COALESCE(SUM(nTotalAmt), 0) AS nOutstanding
             FROM   tbl_purchase_invoices
             WHERE  nSupplierId = ? AND nClinicId = ? AND nStatus = 1",
            [$supplierId, $this->tenantId]
        );

        return (float) ($row['nOutstanding'] ?? 0.00);
    }

    /**
     * Last 10 GRNs for a supplier — shown on Supplier Detail screen.
     */
    public function getRecentGrns(int $supplierId): array
    {
        return $this->fetchAll(
            "SELECT nId, vGrnNumber, dGrnDate, vSupplierInvoiceNo, nStatus
             FROM   tbl_grn
             WHERE  nSupplierId = ? AND nClinicId = ?
             ORDER  BY dGrnDate DESC
             LIMIT  10",
            [$supplierId, $this->tenantId]
        );
    }

    /**
     * Rate history for a supplier, optionally filtered by drug and date range.
     */
    public function getRateHistory(
        int     $supplierId,
        ?int    $drugId   = null,
        ?string $dateFrom = null,
        ?string $dateTo   = null
    ): array {
        $conditions = ['srh.nClinicId = ?', 'srh.nSupplierId = ?'];
        $bindings   = [$this->tenantId, $supplierId];

        if ($drugId !== null) {
            $conditions[] = 'srh.nDrugId = ?';
            $bindings[]   = $drugId;
        }
        if ($dateFrom !== null) {
            $conditions[] = 'srh.dEffectiveDate >= ?';
            $bindings[]   = $dateFrom;
        }
        if ($dateTo !== null) {
            $conditions[] = 'srh.dEffectiveDate <= ?';
            $bindings[]   = $dateTo;
        }

        $where = implode(' AND ', $conditions);

        return $this->fetchAll(
            "SELECT srh.nId, srh.nDrugId, d.vGenericName, d.vBrandName,
                    srh.nPurchaseRate, srh.nMrp, srh.nQtyReceived,
                    srh.dEffectiveDate, srh.nGrnId
             FROM   tbl_supplier_rate_history srh
             JOIN   tbl_drugs d ON d.nId = srh.nDrugId
             WHERE  {$where}
             ORDER  BY srh.dEffectiveDate DESC",
            $bindings
        );
    }

    /**
     * Insert a rate history row.
     * tbl_supplier_rate_history is INSERT-ONLY. Never UPDATE or DELETE.
     */
    public function insertRateHistory(array $data, int $userId): int
    {
        return $this->insert(
            "INSERT INTO tbl_supplier_rate_history
                (nClinicId, nSupplierId, nDrugId, nGrnId,
                 nPurchaseRate, nMrp, nQtyReceived, dEffectiveDate, nCreatedBy)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $this->tenantId,
                $data['nSupplierId'],
                $data['nDrugId'],
                $data['nGrnId']        ?? null,
                $data['nPurchaseRate'],
                $data['nMrp'],
                $data['nQtyReceived'],
                $data['dEffectiveDate'],
                $userId,
            ]
        );
    }
}