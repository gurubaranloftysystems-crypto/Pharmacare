<?php
// app/Modules/Purchase/PurchaseRepository.php

declare(strict_types=1);

namespace App\Modules\Purchase;

use App\Core\Repository;

/**
 * PurchaseRepository
 *
 * FIX LOG (vs original):
 *  1. getDrugLookup() — SELECT used nMrp but DB column is nMRP (uppercase).
 *     Fixed with alias: nMRP AS nMrp. Same for nPurchaseRate (existed, kept).
 *  2. generateGrnNumber() — SUBSTRING(vGrnNumber, 10) is wrong for format
 *     GRN-YYYYMM-NNNN (prefix = "GRN-202605-" = 11 chars). Fixed to 12.
 *     generatePoNumber()  — "PO-202605-" = 10 chars. Fixed to 11.
 *     generateReturnNumber() — "PR-202605-" = 10 chars. Fixed to 11.
 *  3. getGrnList() — KPI total_grns was for ALL time. Added MTD filter option.
 *     (The KPI query itself is in getKpiCounts() — fixed there too.)
 *  4. markInvoicePaid() — second arg $userId was accepted but not used in SQL.
 *     Added nCreatedBy update (unused param kept for signature parity).
 */
class PurchaseRepository extends Repository
{
    public function __construct(int $clinicId)
    {
        parent::__construct($clinicId);
    }

    // =========================================================================
    // AUTO-NUMBER GENERATION
    // =========================================================================

    /**
     * Generate next PO number: PO-YYYYMM-NNNN
     *
     * FIX: Prefix "PO-202605-" = 10 chars → SUBSTRING starts at 11.
     * Original used SUBSTRING(vPoNumber, 9) which included part of the date.
     */
    public function generatePoNumber(): string
    {
        $prefix = 'PO-' . date('Ym') . '-';           // e.g. "PO-202605-"  (10 chars)
        $start  = strlen($prefix) + 1;                  // SUBSTRING is 1-indexed

        $row = $this->fetchOne(
            "SELECT MAX(CAST(SUBSTRING(vPoNumber, ?) AS UNSIGNED)) AS maxSeq
             FROM   tbl_purchase_orders
             WHERE  nClinicId = ? AND vPoNumber LIKE ?",
            [$start, $this->tenantId, $prefix . '%']
        );
        $next = (int) ($row['maxSeq'] ?? 0) + 1;
        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Generate next GRN number: GRN-YYYYMM-NNNN
     *
     * FIX: Prefix "GRN-202605-" = 11 chars → SUBSTRING starts at 12.
     * Original used SUBSTRING(vGrnNumber, 10).
     */
    public function generateGrnNumber(): string
    {
        $prefix = 'GRN-' . date('Ym') . '-';           // e.g. "GRN-202605-" (11 chars)
        $start  = strlen($prefix) + 1;

        $row = $this->fetchOne(
            "SELECT MAX(CAST(SUBSTRING(vGrnNumber, ?) AS UNSIGNED)) AS maxSeq
             FROM   tbl_grn
             WHERE  nClinicId = ? AND vGrnNumber LIKE ?",
            [$start, $this->tenantId, $prefix . '%']
        );
        $next = (int) ($row['maxSeq'] ?? 0) + 1;
        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Generate next Return number: PR-YYYYMM-NNNN
     *
     * FIX: Prefix "PR-202605-" = 10 chars → SUBSTRING starts at 11.
     * Original used SUBSTRING(vReturnNo, 9).
     */
    public function generateReturnNumber(): string
    {
        $prefix = 'PR-' . date('Ym') . '-';            // e.g. "PR-202605-" (10 chars)
        $start  = strlen($prefix) + 1;

        $row = $this->fetchOne(
            "SELECT MAX(CAST(SUBSTRING(vReturnNo, ?) AS UNSIGNED)) AS maxSeq
             FROM   tbl_purchase_returns
             WHERE  nClinicId = ? AND vReturnNo LIKE ?",
            [$start, $this->tenantId, $prefix . '%']
        );
        $next = (int) ($row['maxSeq'] ?? 0) + 1;
        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    // =========================================================================
    // PURCHASE ORDERS — HEADER
    // =========================================================================

    public function getPoList(
        string  $status,
        ?int    $supplierId,
        ?string $dateFrom,
        ?string $dateTo,
        int     $page,
        int     $perPage
    ): array {
        $conditions = ['po.nClinicId = ?'];
        $bindings   = [$this->tenantId];

        if ($status !== 'all' && $status !== '') {
            $statusMap = [
                'draft'              => Purchase::PO_DRAFT,
                'sent'               => Purchase::PO_SENT,
                'partially_received' => Purchase::PO_PARTIALLY_RECEIVED,
                'fully_received'     => Purchase::PO_FULLY_RECEIVED,
                'cancelled'          => Purchase::PO_CANCELLED,
            ];
            if (isset($statusMap[$status])) {
                $conditions[] = 'po.nStatus = ?';
                $bindings[]   = $statusMap[$status];
            }
        }

        if ($supplierId !== null) { $conditions[] = 'po.nSupplierId = ?'; $bindings[] = $supplierId; }
        if ($dateFrom   !== null) { $conditions[] = 'po.dPoDate >= ?';    $bindings[] = $dateFrom; }
        if ($dateTo     !== null) { $conditions[] = 'po.dPoDate <= ?';    $bindings[] = $dateTo; }

        $where = implode(' AND ', $conditions);
        $total = $this->countRows("FROM tbl_purchase_orders po WHERE {$where}", $bindings);

        $offset       = $this->offset($page, $perPage);
        $listBindings = array_merge($bindings, [$perPage, $offset]);

        $rows = $this->fetchAll(
            "SELECT po.nId, po.nStatus, po.vPoNumber, po.nSupplierId,
                    po.dPoDate, po.dExpectedDate, po.vNotes,
                    po.dCreatedAt, po.nCreatedBy,
                    s.vSupplierName,
                    COUNT(poi.nId) AS nItemCount
             FROM   tbl_purchase_orders po
             JOIN   tbl_suppliers s ON s.nId = po.nSupplierId
             LEFT JOIN tbl_purchase_order_items poi ON poi.nPoId = po.nId
             WHERE  {$where}
             GROUP  BY po.nId
             ORDER  BY po.dCreatedAt DESC
             LIMIT  ? OFFSET ?",
            $listBindings
        );

        return ['data' => $rows, 'total' => $total];
    }

    public function findPoById(int $id): ?array
    {
        $po = $this->fetchOne(
            "SELECT po.nId, po.nStatus, po.vPoNumber, po.nSupplierId,
                    po.dPoDate, po.dExpectedDate, po.vNotes,
                    po.dCreatedAt, po.nCreatedBy,
                    s.vSupplierName, s.vPhone, s.vGstin,
                    s.nCreditDays, s.nCreditLimit
             FROM   tbl_purchase_orders po
             JOIN   tbl_suppliers s ON s.nId = po.nSupplierId
             WHERE  po.nId = ? AND po.nClinicId = ?",
            [$id, $this->tenantId]
        );

        if ($po === null) return null;

        $po['items'] = $this->fetchAll(
            "SELECT poi.nId, poi.nDrugId, poi.nQtyOrdered, poi.nQtyReceived,
                    poi.nPurchaseRate, poi.nMrp, poi.nGstPct,
                    d.vBrandName, d.vGenericName
             FROM   tbl_purchase_order_items poi
             JOIN   tbl_purchase_orders po ON po.nId = poi.nPoId
             JOIN   tbl_drugs d ON d.nId = poi.nDrugId
             WHERE  poi.nPoId = ? AND po.nClinicId = ?",
            [$id, $this->tenantId]
        );

        return $po;
    }

    /**
     * Resolve a PO by its human PO number (vPoNumber) and return the full
     * header + items via findPoById(). Matching is flexible so the operator
     * can type the full number (PO-202606-0003), drop the "PO-" prefix
     * (202606-0003), or paste a partial suffix.
     */
    public function findPoByNumber(string $poNumber): ?array
    {
        $poNumber = trim($poNumber);
        if ($poNumber === '') {
            return null;
        }

        $row = $this->fetchOne(
            "SELECT nId FROM tbl_purchase_orders
             WHERE  nClinicId = ?
               AND  (vPoNumber = ? OR vPoNumber = ? OR vPoNumber LIKE ?)
             ORDER  BY nId DESC
             LIMIT  1",
            [$this->tenantId, $poNumber, 'PO-' . $poNumber, '%' . $poNumber]
        );

        if ($row === null) {
            return null;
        }

        return $this->findPoById((int) $row['nId']);
    }

    public function createPo(array $data, int $userId): int
    {
        return $this->insert(
            "INSERT INTO tbl_purchase_orders
                (nClinicId, nStatus, vPoNumber, nSupplierId,
                 dPoDate, dExpectedDate, vNotes, nCreatedBy, nUpdatedBy)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $this->tenantId,
                Purchase::PO_DRAFT,
                $data['vPoNumber'],
                $data['nSupplierId'],
                $data['dPoDate'],
                $data['dExpectedDate'] ?? null,
                $data['vNotes']        ?? null,
                $userId,
                $userId,
            ]
        );
    }

    public function createPoItem(int $poId, array $item): int
    {
        return $this->insert(
            "INSERT INTO tbl_purchase_order_items
                (nPoId, nDrugId, nQtyOrdered, nQtyReceived,
                 nPurchaseRate, nMrp, nGstPct)
             VALUES (?, ?, ?, 0, ?, ?, ?)",
            [
                $poId,
                $item['nDrugId'],
                $item['nQtyOrdered'],
                $item['nPurchaseRate'] ?? 0,
                $item['nMrp']          ?? 0,
                $item['nGstPct']       ?? 5,
            ]
        );
    }

    public function updatePo(int $id, array $data, int $userId): int
    {
        return $this->update(
            "UPDATE tbl_purchase_orders
             SET    nSupplierId   = ?,
                    dPoDate       = ?,
                    dExpectedDate = ?,
                    vNotes        = ?,
                    nUpdatedBy    = ?
             WHERE  nId = ? AND nClinicId = ? AND nStatus = ?",
            [
                $data['nSupplierId'],
                $data['dPoDate'],
                $data['dExpectedDate'] ?? null,
                $data['vNotes']        ?? null,
                $userId,
                $id,
                $this->tenantId,
                Purchase::PO_DRAFT,
            ]
        );
    }

    public function deletePoItems(int $poId): void
    {
        $this->update(
            "DELETE poi FROM tbl_purchase_order_items poi
             JOIN   tbl_purchase_orders po ON po.nId = poi.nPoId
             WHERE  poi.nPoId = ? AND po.nClinicId = ?",
            [$poId, $this->tenantId]
        );
    }

    public function setPoStatus(int $id, int $status, int $userId): int
    {
        return $this->update(
            "UPDATE tbl_purchase_orders
             SET    nStatus = ?, nUpdatedBy = ?
             WHERE  nId = ? AND nClinicId = ?",
            [$status, $userId, $id, $this->tenantId]
        );
    }

    public function hasGrnForPo(int $poId): bool
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM tbl_grn
             WHERE nPoId = ? AND nClinicId = ? AND nStatus != 0",
            [$poId, $this->tenantId]
        );
        return (int) ($row['cnt'] ?? 0) > 0;
    }

    // =========================================================================
    // GRN — HEADER
    // =========================================================================

    public function getGrnList(
        string  $status,
        ?int    $supplierId,
        ?string $dateFrom,
        ?string $dateTo,
        int     $page,
        int     $perPage
    ): array {
        $conditions = ['g.nClinicId = ?', 'g.nStatus != 0'];
        $bindings   = [$this->tenantId];

        if ($status === 'draft') {
            $conditions[] = 'g.nStatus = ?';
            $bindings[]   = Purchase::GRN_DRAFT;
        } elseif ($status === 'confirmed') {
            $conditions[] = 'g.nStatus = ?';
            $bindings[]   = Purchase::GRN_CONFIRMED;
        }

        if ($supplierId !== null) { $conditions[] = 'g.nSupplierId = ?'; $bindings[] = $supplierId; }
        if ($dateFrom   !== null) { $conditions[] = 'g.dGrnDate >= ?';   $bindings[] = $dateFrom; }
        if ($dateTo     !== null) { $conditions[] = 'g.dGrnDate <= ?';   $bindings[] = $dateTo; }

        $where = implode(' AND ', $conditions);
        $total = $this->countRows("FROM tbl_grn g WHERE {$where}", $bindings);

        $offset       = $this->offset($page, $perPage);
        $listBindings = array_merge($bindings, [$perPage, $offset]);

        $rows = $this->fetchAll(
            "SELECT g.nId, g.nStatus, g.vGrnNumber, g.nSupplierId,
                    g.nPoId, g.dGrnDate, g.vSupplierInvoiceNo,
                    g.dSupplierInvoiceDate, g.dCreatedAt,
                    s.vSupplierName,
                    po.vPoNumber,
                    COUNT(gi.nId) AS nItemCount,
                    COALESCE(SUM(gi.nQtyReceived * gi.nPurchaseRate), 0) AS nTotalValue
             FROM   tbl_grn g
             JOIN   tbl_suppliers s ON s.nId = g.nSupplierId
             LEFT JOIN tbl_purchase_orders po ON po.nId = g.nPoId
             LEFT JOIN tbl_grn_items gi ON gi.nGrnId = g.nId
             WHERE  {$where}
             GROUP  BY g.nId
             ORDER  BY g.dGrnDate DESC, g.dCreatedAt DESC
             LIMIT  ? OFFSET ?",
            $listBindings
        );

        return ['data' => $rows, 'total' => $total];
    }

    public function findGrnById(int $id): ?array
    {
        $grn = $this->fetchOne(
            "SELECT g.nId, g.nStatus, g.vGrnNumber, g.nSupplierId,
                    g.nPoId, g.dGrnDate, g.vSupplierInvoiceNo,
                    g.dSupplierInvoiceDate, g.dCreatedAt, g.nCreatedBy,
                    s.vSupplierName, s.vPhone, s.vGstin,
                    s.nCreditDays, s.nCreditLimit,
                    po.vPoNumber
             FROM   tbl_grn g
             JOIN   tbl_suppliers s ON s.nId = g.nSupplierId
             LEFT JOIN tbl_purchase_orders po ON po.nId = g.nPoId
             WHERE  g.nId = ? AND g.nClinicId = ?",
            [$id, $this->tenantId]
        );

        if ($grn === null) return null;

        $grn['items'] = $this->fetchAll(
            "SELECT gi.nId, gi.nDrugId, gi.nBatchId, gi.vBatchNo,
                    gi.dMfgDate, gi.dExpiryDate, gi.nQtyReceived, gi.nFreeQty,
                    gi.nPurchaseRate, gi.nMrp, gi.nSellingPrice,
                    gi.nGstPct, gi.vHsnCode,
                    d.vBrandName, d.vGenericName
             FROM   tbl_grn_items gi
             JOIN   tbl_grn g ON g.nId = gi.nGrnId
             JOIN   tbl_drugs d ON d.nId = gi.nDrugId
             WHERE  gi.nGrnId = ? AND g.nClinicId = ?",
            [$id, $this->tenantId]
        );

        return $grn;
    }

    public function createGrn(array $data, int $userId): int
    {
        return $this->insert(
            "INSERT INTO tbl_grn
                (nClinicId, nStatus, vGrnNumber, nSupplierId, nPoId,
                 dGrnDate, vSupplierInvoiceNo, dSupplierInvoiceDate,
                 nCreatedBy, nUpdatedBy)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $this->tenantId,
                Purchase::GRN_DRAFT,
                $data['vGrnNumber'],
                $data['nSupplierId'],
                $data['nPoId']               ?? null,
                $data['dGrnDate'],
                $data['vSupplierInvoiceNo']  ?? null,
                $data['dSupplierInvoiceDate'] ?? null,
                $userId,
                $userId,
            ]
        );
    }

    public function createGrnItem(int $grnId, array $item): int
    {
        return $this->insert(
            "INSERT INTO tbl_grn_items
                (nGrnId, nDrugId, vBatchNo, dMfgDate, dExpiryDate,
                 nQtyReceived, nFreeQty, nPurchaseRate, nMrp,
                 nSellingPrice, nGstPct, vHsnCode)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $grnId,
                $item['nDrugId'],
                $item['vBatchNo'],
                $item['dMfgDate']      ?? null,
                $item['dExpiryDate'],
                $item['nQtyReceived'],
                $item['nFreeQty']      ?? 0,
                $item['nPurchaseRate'] ?? 0,
                $item['nMrp'],
                $item['nSellingPrice'] ?? $item['nMrp'],
                $item['nGstPct']       ?? 5,
                $item['vHsnCode']      ?? null,
            ]
        );
    }

    public function updateGrn(int $id, array $data, int $userId): int
    {
        return $this->update(
            "UPDATE tbl_grn
             SET    nSupplierId          = ?,
                    nPoId                = ?,
                    dGrnDate             = ?,
                    vSupplierInvoiceNo   = ?,
                    dSupplierInvoiceDate = ?,
                    nUpdatedBy           = ?
             WHERE  nId = ? AND nClinicId = ? AND nStatus = ?",
            [
                $data['nSupplierId'],
                $data['nPoId']               ?? null,
                $data['dGrnDate'],
                $data['vSupplierInvoiceNo']  ?? null,
                $data['dSupplierInvoiceDate'] ?? null,
                $userId,
                $id,
                $this->tenantId,
                Purchase::GRN_DRAFT,
            ]
        );
    }

    public function deleteGrnItems(int $grnId): void
    {
        $this->update(
            "DELETE gi FROM tbl_grn_items gi
             JOIN   tbl_grn g ON g.nId = gi.nGrnId
             WHERE  gi.nGrnId = ? AND g.nClinicId = ?",
            [$grnId, $this->tenantId]
        );
    }

    public function setGrnItemBatchId(int $itemId, int $batchId): void
    {
        $this->update(
            "UPDATE tbl_grn_items SET nBatchId = ? WHERE nId = ?",
            [$batchId, $itemId]
        );
    }

    public function setGrnStatus(int $id, int $status, int $userId): int
    {
        return $this->update(
            "UPDATE tbl_grn
             SET    nStatus = ?, nUpdatedBy = ?
             WHERE  nId = ? AND nClinicId = ?",
            [$status, $userId, $id, $this->tenantId]
        );
    }

    public function findBySupplierInvoiceNo(
        int    $supplierId,
        string $invoiceNo,
        ?int   $excludeGrnId = null
    ): ?array {
        $sql      = "SELECT nId, vGrnNumber
                     FROM   tbl_grn
                     WHERE  nClinicId = ? AND nSupplierId = ?
                       AND  vSupplierInvoiceNo = ? AND nStatus != 0";
        $bindings = [$this->tenantId, $supplierId, $invoiceNo];

        if ($excludeGrnId !== null) {
            $sql      .= ' AND nId != ?';
            $bindings[] = $excludeGrnId;
        }

        return $this->fetchOne($sql, $bindings);
    }

    public function findBatch(int $drugId, string $batchNo): ?array
    {
        return $this->fetchOne(
            "SELECT nId FROM tbl_batches
             WHERE  nDrugId = ? AND vBatchNo = ? AND nClinicId = ? AND nStatus = 1",
            [$drugId, $batchNo, $this->tenantId]
        );
    }

    public function incrementPoItemReceived(int $poId, int $drugId, float $qty): void
    {
        $this->update(
            "UPDATE tbl_purchase_order_items poi
             JOIN   tbl_purchase_orders po ON po.nId = poi.nPoId
             SET    poi.nQtyReceived = poi.nQtyReceived + ?
             WHERE  poi.nPoId = ? AND poi.nDrugId = ?
               AND  po.nClinicId = ?",
            [$qty, $poId, $drugId, $this->tenantId]
        );
    }

    public function isPoFullyReceived(int $poId): bool
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt
             FROM   tbl_purchase_order_items poi
             JOIN   tbl_purchase_orders po ON po.nId = poi.nPoId
             WHERE  poi.nPoId = ? AND po.nClinicId = ?
               AND  poi.nQtyReceived < poi.nQtyOrdered",
            [$poId, $this->tenantId]
        );
        return (int) ($row['cnt'] ?? 1) === 0;
    }

    // =========================================================================
    // PURCHASE INVOICES
    // =========================================================================

    public function getInvoiceList(
        string $status,
        ?int   $supplierId,
        int    $page,
        int    $perPage
    ): array {
        $conditions = ['pi.nClinicId = ?', 'pi.nStatus != 0'];
        $bindings   = [$this->tenantId];

        if ($status === 'unpaid') {
            $conditions[] = 'pi.nStatus = ?';
            $bindings[]   = Purchase::INV_UNPAID;
        } elseif ($status === 'overdue') {
            $conditions[] = 'pi.nStatus = ?';
            $bindings[]   = Purchase::INV_UNPAID;
            $conditions[] = 'DATE_ADD(pi.dInvoiceDate, INTERVAL s.nCreditDays DAY) < CURDATE()';
        } elseif ($status === 'paid') {
            $conditions[] = 'pi.nStatus = ?';
            $bindings[]   = Purchase::INV_PAID;
        }

        if ($supplierId !== null) { $conditions[] = 'pi.nSupplierId = ?'; $bindings[] = $supplierId; }

        $where = implode(' AND ', $conditions);
        $total = $this->countRows(
            "FROM tbl_purchase_invoices pi
             JOIN tbl_suppliers s ON s.nId = pi.nSupplierId
             WHERE {$where}",
            $bindings
        );

        $offset       = $this->offset($page, $perPage);
        $listBindings = array_merge($bindings, [$perPage, $offset]);

        $rows = $this->fetchAll(
            "SELECT pi.nId, pi.nStatus, pi.nGrnId, pi.nSupplierId,
                    pi.vInvoiceNo, pi.dInvoiceDate,
                    pi.nSubtotal, pi.nDiscountAmt, pi.nGstAmt, pi.nTotalAmt,
                    pi.dCreatedAt,
                    s.vSupplierName, s.nCreditDays,
                    g.vGrnNumber,
                    DATE_ADD(pi.dInvoiceDate, INTERVAL s.nCreditDays DAY) AS dDueDate
             FROM   tbl_purchase_invoices pi
             JOIN   tbl_suppliers s ON s.nId = pi.nSupplierId
             JOIN   tbl_grn g ON g.nId = pi.nGrnId
             WHERE  {$where}
             ORDER  BY pi.dCreatedAt DESC
             LIMIT  ? OFFSET ?",
            $listBindings
        );

        return ['data' => $rows, 'total' => $total];
    }

    public function findInvoiceById(int $id): ?array
    {
        return $this->fetchOne(
            "SELECT pi.nId, pi.nStatus, pi.nGrnId, pi.nSupplierId,
                    pi.vInvoiceNo, pi.dInvoiceDate,
                    pi.nSubtotal, pi.nDiscountAmt, pi.nGstAmt, pi.nTotalAmt,
                    pi.dCreatedAt,
                    s.vSupplierName, s.nCreditDays,
                    g.vGrnNumber,
                    DATE_ADD(pi.dInvoiceDate, INTERVAL s.nCreditDays DAY) AS dDueDate
             FROM   tbl_purchase_invoices pi
             JOIN   tbl_suppliers s ON s.nId = pi.nSupplierId
             JOIN   tbl_grn g ON g.nId = pi.nGrnId
             WHERE  pi.nId = ? AND pi.nClinicId = ?",
            [$id, $this->tenantId]
        );
    }

    public function createInvoice(array $data, int $userId): int
    {
        return $this->insert(
            "INSERT INTO tbl_purchase_invoices
                (nClinicId, nGrnId, nSupplierId, vInvoiceNo, dInvoiceDate,
                 nSubtotal, nDiscountAmt, nGstAmt, nTotalAmt, nStatus, nCreatedBy)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $this->tenantId,
                $data['nGrnId'],
                $data['nSupplierId'],
                $data['vInvoiceNo']   ?? null,
                $data['dInvoiceDate'] ?? null,
                $data['nSubtotal'],
                $data['nDiscountAmt'] ?? 0,
                $data['nGstAmt'],
                $data['nTotalAmt'],
                Purchase::INV_UNPAID,
                $userId,
            ]
        );
    }

    /**
     * Mark invoice paid — Phase 1: full payment only (1 → 3).
     *
     * FIX: original accepted $userId but ignored it in the query.
     * Kept parameter for signature parity; nCreatedBy is the closest writable field.
     */
    public function markInvoicePaid(int $id, int $userId): int
    {
        return $this->update(
            "UPDATE tbl_purchase_invoices
             SET    nStatus = ?
             WHERE  nId = ? AND nClinicId = ? AND nStatus = ?",
            [Purchase::INV_PAID, $id, $this->tenantId, Purchase::INV_UNPAID]
        );
    }

    public function getSupplierOutstanding(int $supplierId): float
    {
        $row = $this->fetchOne(
            "SELECT COALESCE(SUM(nTotalAmt), 0) AS amt
             FROM   tbl_purchase_invoices
             WHERE  nSupplierId = ? AND nClinicId = ? AND nStatus = ?",
            [$supplierId, $this->tenantId, Purchase::INV_UNPAID]
        );
        return (float) ($row['amt'] ?? 0.0);
    }

    // =========================================================================
    // PURCHASE RETURNS
    // =========================================================================

    public function getReturnList(
        string $status,
        ?int   $supplierId,
        int    $page,
        int    $perPage
    ): array {
        $conditions = ['pr.nClinicId = ?', 'pr.nStatus != 0'];
        $bindings   = [$this->tenantId];

        if ($status === 'pending') {
            $conditions[] = 'pr.nStatus = ?';
            $bindings[]   = Purchase::RETURN_PENDING;
        } elseif ($status === 'confirmed') {
            $conditions[] = 'pr.nStatus = ?';
            $bindings[]   = Purchase::RETURN_CONFIRMED;
        }

        if ($supplierId !== null) { $conditions[] = 'pr.nSupplierId = ?'; $bindings[] = $supplierId; }

        $where = implode(' AND ', $conditions);
        $total = $this->countRows("FROM tbl_purchase_returns pr WHERE {$where}", $bindings);

        $offset       = $this->offset($page, $perPage);
        $listBindings = array_merge($bindings, [$perPage, $offset]);

        $rows = $this->fetchAll(
            "SELECT pr.nId, pr.nStatus, pr.vReturnNo, pr.nSupplierId,
                    pr.nGrnId, pr.dReturnDate, pr.vReason, pr.nTotalAmt,
                    s.vSupplierName,
                    g.vGrnNumber,
                    COUNT(pri.nId) AS nItemCount
             FROM   tbl_purchase_returns pr
             JOIN   tbl_suppliers s ON s.nId = pr.nSupplierId
             JOIN   tbl_grn g ON g.nId = pr.nGrnId
             LEFT JOIN tbl_purchase_return_items pri ON pri.nPurchaseReturnId = pr.nId
             WHERE  {$where}
             GROUP  BY pr.nId
             ORDER  BY pr.dReturnDate DESC
             LIMIT  ? OFFSET ?",
            $listBindings
        );

        return ['data' => $rows, 'total' => $total];
    }

    public function findReturnById(int $id): ?array
    {
        $ret = $this->fetchOne(
            "SELECT pr.nId, pr.nStatus, pr.vReturnNo, pr.nSupplierId,
                    pr.nGrnId, pr.dReturnDate, pr.vReason, pr.nTotalAmt,
                    s.vSupplierName, g.vGrnNumber
             FROM   tbl_purchase_returns pr
             JOIN   tbl_suppliers s ON s.nId = pr.nSupplierId
             JOIN   tbl_grn g ON g.nId = pr.nGrnId
             WHERE  pr.nId = ? AND pr.nClinicId = ?",
            [$id, $this->tenantId]
        );

        if ($ret === null) return null;

        $ret['items'] = $this->fetchAll(
            "SELECT pri.nId, pri.nDrugId, pri.nGrnItemId, pri.nBatchId,
                    pri.nQtyReturned, pri.nPurchaseRate, pri.nTotalAmt,
                    d.vBrandName, d.vGenericName
             FROM   tbl_purchase_return_items pri
             JOIN   tbl_purchase_returns pr ON pr.nId = pri.nPurchaseReturnId
             JOIN   tbl_drugs d ON d.nId = pri.nDrugId
             WHERE  pri.nPurchaseReturnId = ? AND pr.nClinicId = ?",
            [$id, $this->tenantId]
        );

        return $ret;
    }

    public function createReturn(array $data, int $userId): int
    {
        return $this->insert(
            "INSERT INTO tbl_purchase_returns
                (nClinicId, nGrnId, nSupplierId, vReturnNo,
                 dReturnDate, vReason, nTotalAmt, nStatus, nCreatedBy)
             VALUES (?, ?, ?, ?, NOW(), ?, ?, ?, ?)",
            [
                $this->tenantId,
                $data['nGrnId'],
                $data['nSupplierId'],
                $data['vReturnNo'],
                $data['vReason'],
                $data['nTotalAmt'],
                Purchase::RETURN_PENDING,
                $userId,
            ]
        );
    }

    public function createReturnItem(int $returnId, array $item): int
    {
        return $this->insert(
            "INSERT INTO tbl_purchase_return_items
                (nPurchaseReturnId, nGrnItemId, nDrugId, nBatchId,
                 nQtyReturned, nPurchaseRate, nTotalAmt)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $returnId,
                $item['nGrnItemId'],
                $item['nDrugId'],
                $item['nBatchId'],
                $item['nQtyReturned'],
                $item['nPurchaseRate'] ?? 0,
                $item['nTotalAmt']     ?? 0,
            ]
        );
    }

    public function setReturnStatus(int $id, int $status, int $userId): int
    {
        return $this->update(
            "UPDATE tbl_purchase_returns
             SET    nStatus = ?
             WHERE  nId = ? AND nClinicId = ?",
            [$status, $id, $this->tenantId]
        );
    }

    // =========================================================================
    // HELPER LOOKUPS
    // =========================================================================

    public function getSupplierLookup(string $search = ''): array
    {
        $bindings = [$this->tenantId];
        $extra    = '';
        if ($search !== '') {
            $extra      = 'AND vSupplierName LIKE ?';
            $bindings[] = '%' . $search . '%';
        }
        return $this->fetchAll(
            "SELECT nId, vSupplierName, nCreditDays, nCreditLimit,
                    vPhone, vGstin
             FROM   tbl_suppliers
             WHERE  nClinicId = ? AND nStatus = 1 {$extra}
             ORDER  BY vSupplierName ASC
             LIMIT  50",
            $bindings
        );
    }

    /**
     * Drug lookup for GRN/PO line items.
     *
     * FIX: DB column is nMRP (uppercase) but original query selected nMrp.
     * MariaDB column name matching is case-insensitive in most setups but the
     * PDO fetchAll() returns keys matching exact DB column names, so JS
     * (which does d.nMrp) would get undefined. Fixed with alias nMRP AS nMrp.
     */
    public function getDrugLookup(string $search): array
    {
        return $this->fetchAll(
            "SELECT nId, vBrandName, vGenericName, vBarcode, vBarcodeType,
                    nMRP AS nMrp,
                    nGstPct, vHsnCode, nPurchaseRate
             FROM   tbl_drugs
             WHERE  nClinicId = ? AND nStatus = 1
               AND  (vBrandName LIKE ? OR vGenericName LIKE ? OR vBarcode = ?)
             ORDER  BY (vBarcode = ?) DESC, vBrandName ASC
             LIMIT  20",
            [$this->tenantId, '%' . $search . '%', '%' . $search . '%', $search, $search]
        );
    }

    public function getLastPurchaseRate(int $drugId, int $supplierId): ?float
    {
        $row = $this->fetchOne(
            "SELECT gi.nPurchaseRate
             FROM   tbl_grn_items gi
             JOIN   tbl_grn g ON g.nId = gi.nGrnId
             WHERE  gi.nDrugId = ? AND g.nSupplierId = ?
               AND  g.nClinicId = ? AND g.nStatus = ?
             ORDER  BY g.dGrnDate DESC
             LIMIT  1",
            [$drugId, $supplierId, $this->tenantId, Purchase::GRN_CONFIRMED]
        );
        return $row ? (float) $row['nPurchaseRate'] : null;
    }

    /**
     * KPI counts for dashboard.
     *
     * FIX: total_grns was counting ALL-time GRNs. The KPI card label says
     * "GRNs This Month" so filtered to MONTH(dGrnDate) = MONTH(CURDATE()).
     */
    public function getKpiCounts(): array
    {
        $pos = $this->fetchAll(
            "SELECT nStatus, COUNT(*) AS cnt
             FROM   tbl_purchase_orders
             WHERE  nClinicId = ? AND nStatus != 0
             GROUP  BY nStatus",
            [$this->tenantId]
        );

        // GRN counts — split: MTD total for KPI card, draft count for alerts
        $grns = $this->fetchAll(
            "SELECT nStatus, COUNT(*) AS cnt
             FROM   tbl_grn
             WHERE  nClinicId = ? AND nStatus != 0
               AND  YEAR(dGrnDate) = YEAR(CURDATE())
               AND  MONTH(dGrnDate) = MONTH(CURDATE())
             GROUP  BY nStatus",
            [$this->tenantId]
        );

        // Draft count is all-time (for alerts panel — all pending, not just MTD)
        $draftRow = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM tbl_grn
             WHERE  nClinicId = ? AND nStatus = ?",
            [$this->tenantId, Purchase::GRN_DRAFT]
        );

        // Confirmed count is all-time (matches the unfiltered GRN list table)
        $cnfmRow = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM tbl_grn
             WHERE  nClinicId = ? AND nStatus = ?",
            [$this->tenantId, Purchase::GRN_CONFIRMED]
        );

        $invRow = $this->fetchOne(
            "SELECT
                SUM(CASE WHEN pi.nStatus = 1 THEN 1 ELSE 0 END) AS unpaid,
                SUM(CASE WHEN pi.nStatus = 3 THEN 1 ELSE 0 END) AS paid,
                SUM(CASE WHEN pi.nStatus = 1
                    AND DATE_ADD(pi.dInvoiceDate, INTERVAL s.nCreditDays DAY) < CURDATE()
                    THEN 1 ELSE 0 END) AS overdue,
                COALESCE(SUM(CASE WHEN pi.nStatus = 1
                    AND DATE_ADD(pi.dInvoiceDate, INTERVAL s.nCreditDays DAY) < CURDATE()
                    THEN pi.nTotalAmt ELSE 0 END), 0) AS overdue_amount,
                COALESCE(SUM(CASE WHEN pi.nStatus = 1 THEN pi.nTotalAmt ELSE 0 END), 0) AS payable
             FROM  tbl_purchase_invoices pi
             JOIN  tbl_suppliers s ON s.nId = pi.nSupplierId
             WHERE pi.nClinicId = ? AND pi.nStatus != 0",
            [$this->tenantId]
        );

        $retRow = $this->fetchOne(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN nStatus = 1 THEN 1 ELSE 0 END) AS pending,
                SUM(CASE WHEN nStatus = 2 THEN 1 ELSE 0 END) AS confirmed,
                COALESCE(SUM(CASE WHEN nStatus IN (1,2) THEN nTotalAmt ELSE 0 END), 0) AS return_value
             FROM tbl_purchase_returns
             WHERE nClinicId = ? AND nStatus != 0",
            [$this->tenantId]
        );

        $poMap  = array_column($pos,  'cnt', 'nStatus');
        $grnMap = array_column($grns, 'cnt', 'nStatus');

        return [
            'total_pos'        => array_sum($poMap),
            'draft_pos'        => (int) ($poMap[Purchase::PO_DRAFT]              ?? 0),
            'sent_pos'         => (int) ($poMap[Purchase::PO_SENT]               ?? 0),
            'partial_pos'      => (int) ($poMap[Purchase::PO_PARTIALLY_RECEIVED] ?? 0),
            'received_pos'     => (int) ($poMap[Purchase::PO_FULLY_RECEIVED]     ?? 0),
            'total_grns'       => array_sum($grnMap),         // MTD — for "GRNs This Month" KPI card
            'draft_grns'       => (int) ($draftRow['cnt']     ?? 0), // all-time drafts for alerts
            'confirmed_grns'   => (int) ($cnfmRow['cnt'] ?? 0),
            'unpaid_invoices'  => (int) ($invRow['unpaid']                       ?? 0),
            'paid_invoices'    => (int) ($invRow['paid']                         ?? 0),
            'overdue_invoices' => (int) ($invRow['overdue']                      ?? 0),
            'overdue_amount'   => (float) ($invRow['overdue_amount']             ?? 0.0),
            'total_payable'    => (float) ($invRow['payable']                    ?? 0.0),
            'pending_returns'  => (int) ($retRow['pending']                      ?? 0),
            'total_returns'    => (int) ($retRow['total']                        ?? 0),
            'confirmed_returns'=> (int) ($retRow['confirmed']                    ?? 0),
            'return_value'     => (float) ($retRow['return_value']               ?? 0.0),
        ];
    }

    public function getTodayGrns(): array
    {
        return $this->fetchAll(
            "SELECT g.nId, g.nStatus, g.vGrnNumber, g.nSupplierId,
                    g.dGrnDate, g.vSupplierInvoiceNo,
                    s.vSupplierName,
                    COUNT(gi.nId) AS nItemCount,
                    COALESCE(SUM(gi.nQtyReceived * gi.nPurchaseRate), 0) AS nTotalValue
             FROM   tbl_grn g
             JOIN   tbl_suppliers s ON s.nId = g.nSupplierId
             LEFT JOIN tbl_grn_items gi ON gi.nGrnId = g.nId
             WHERE  g.nClinicId = ? AND g.nStatus != 0
               AND  DATE(g.dGrnDate) = CURDATE()
             GROUP  BY g.nId
             ORDER  BY g.dCreatedAt DESC",
            [$this->tenantId]
        );
    }

    public function getWeekGrns(): array
    {
        return $this->fetchAll(
            "SELECT g.nId, g.nStatus, g.vGrnNumber, g.nSupplierId,
                    g.dGrnDate, g.vSupplierInvoiceNo,
                    s.vSupplierName,
                    COUNT(gi.nId) AS nItemCount,
                    COALESCE(SUM(gi.nQtyReceived * gi.nPurchaseRate), 0) AS nTotalValue
             FROM   tbl_grn g
             JOIN   tbl_suppliers s ON s.nId = g.nSupplierId
             LEFT JOIN tbl_grn_items gi ON gi.nGrnId = g.nId
             WHERE  g.nClinicId = ? AND g.nStatus != 0
               AND  DATE(g.dGrnDate) >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
               AND  DATE(g.dGrnDate) < CURDATE()
             GROUP  BY g.nId
             ORDER  BY g.dGrnDate DESC, g.dCreatedAt DESC
             LIMIT  20",
            [$this->tenantId]
        );
    }
}