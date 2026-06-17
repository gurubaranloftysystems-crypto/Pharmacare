<?php
// app/Modules/SalesReturn/SalesReturnRepository.php
declare(strict_types=1);

namespace App\Modules\SalesReturn;

use PDO;

class SalesReturnRepository
{
    private PDO $pdo;
    private int $clinicId;

    public function __construct(PDO $pdo, int $clinicId)
    {
        $this->pdo      = $pdo;
        $this->clinicId = $clinicId;
    }

    // ── Bill search (tbl_bills is read-only) ──────────────────────────────────
    // tbl_bills uses nTenantId (not nClinicId)

    public function searchBills(string $q): array
    {
        $like = '%' . $q . '%';
        $stmt = $this->pdo->prepare('
            SELECT b.nId, b.vBillNumber, b.vCustomerName, b.vCustomerPhone,
                   b.nBillState, b.nPaymentStatus, b.nGrandTotal,
                   b.dCreatedAt,
                   DATEDIFF(NOW(), b.dCreatedAt) AS nDaysSinceBill
            FROM   tbl_bills b
            WHERE  b.nTenantId  = ?
              AND  b.nBillState IN (\'COMPLETED\', \'DELIVERED\', \'PAID\')
              AND  (b.vBillNumber LIKE ? OR b.vCustomerName LIKE ?)
            ORDER  BY b.dCreatedAt DESC
            LIMIT  20
        ');
        $stmt->execute([$this->clinicId, $like, $like]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findBillById(int $billId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT b.nId, b.vBillNumber, b.vCustomerName, b.vCustomerPhone,
                   b.nBillState, b.nPaymentStatus, b.nGrandTotal, b.dCreatedAt,
                   DATEDIFF(NOW(), b.dCreatedAt) AS nDaysSinceBill
            FROM   tbl_bills b
            WHERE  b.nId = ? AND b.nTenantId = ?
            LIMIT  1
        ');
        $stmt->execute([$billId, $this->clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // ── Bill items with returnable qty ────────────────────────────────────────

    public function getBillItems(int $billId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT
                bi.nId            AS nSaleItemId,
                bi.nBillId,
                bi.nDrugId,
                bi.nBatchId,
                bi.vDrugName,
                bi.vBatchNumber,
                bi.dExpiryDate,
                bi.nQty,
                bi.nSellingPrice,
                bi.nDiscountPct,
                bi.nGstPct,
                bi.nLineTotal,
                d.vBrandName,
                d.vGenericName,
                d.nIsNarcotic,
                d.nColdChain,
                bat.dExpiryDate   AS batchExpiry,
                bat.nQtyAvailable AS batchQtyAvailable,
                COALESCE(
                    (SELECT SUM(sri.nQtyReturned)
                     FROM   tbl_sale_return_items sri
                     JOIN   tbl_sale_returns sr ON sr.nId = sri.nReturnId
                     WHERE  sri.nSaleItemId = bi.nId
                       AND  sr.nStatus = 1
                       AND  sr.nClinicId = ?),
                    0
                ) AS nQtyAlreadyReturned,
                (bi.nQty - COALESCE(
                    (SELECT SUM(sri2.nQtyReturned)
                     FROM   tbl_sale_return_items sri2
                     JOIN   tbl_sale_returns sr2 ON sr2.nId = sri2.nReturnId
                     WHERE  sri2.nSaleItemId = bi.nId
                       AND  sr2.nStatus = 1
                       AND  sr2.nClinicId = ?),
                    0
                )) AS nQtyReturnable
            FROM tbl_bill_items bi
            JOIN tbl_bills b   ON b.nId    = bi.nBillId
            LEFT JOIN tbl_drugs d ON d.nId = bi.nDrugId
            LEFT JOIN tbl_batches bat ON bat.nId = bi.nBatchId
                                     AND bat.nClinicId = ?
            WHERE bi.nBillId  = ?
              AND b.nTenantId = ?
            ORDER BY bi.nId ASC
        ');
        $stmt->execute([
            $this->clinicId,
            $this->clinicId,
            $this->clinicId,
            $billId,
            $this->clinicId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getQtyAlreadyReturned(int $saleItemId): float
    {
        $stmt = $this->pdo->prepare('
            SELECT COALESCE(SUM(sri.nQtyReturned), 0) AS total
            FROM   tbl_sale_return_items sri
            JOIN   tbl_sale_returns sr ON sr.nId = sri.nReturnId
            WHERE  sri.nSaleItemId = ?
              AND  sr.nStatus      = 1
              AND  sr.nClinicId    = ?
        ');
        $stmt->execute([$saleItemId, $this->clinicId]);
        return (float) $stmt->fetchColumn();
    }

    // ── Return window setting ─────────────────────────────────────────────────

    public function getReturnWindowDays(): int
    {
        // Read from tbl_settings; fallback to 7 if not configured
        try {
            $stmt = $this->pdo->prepare('
                SELECT vValue FROM tbl_settings
                WHERE  nClinicId = ? AND vKey = \'return_window_days\'
                LIMIT  1
            ');
            $stmt->execute([$this->clinicId]);
            $val = $stmt->fetchColumn();
            return $val !== false ? (int) $val : 7;
        } catch (\Throwable $e) {
            return 7;
        }
    }

    // ── Return list (paginated) ───────────────────────────────────────────────

    public function getReturnList(
        string  $status    = 'all',
        ?string $dateFrom  = null,
        ?string $dateTo    = null,
        ?string $search    = null,
        int     $page      = 1,
        int     $perPage   = 25
    ): array {
        $where  = ['sr.nClinicId = ?'];
        $params = [$this->clinicId];

        if ($status === 'processed') { $where[] = 'sr.nStatus = 1'; }
        if ($status === 'cancelled') { $where[] = 'sr.nStatus = 2'; }

        if ($dateFrom) { $where[] = 'DATE(sr.dReturnDate) >= ?'; $params[] = $dateFrom; }
        if ($dateTo)   { $where[] = 'DATE(sr.dReturnDate) <= ?'; $params[] = $dateTo; }

        if ($search) {
            $like = '%' . $search . '%';
            $where[] = '(sr.vReturnNo LIKE ? OR b.vBillNumber LIKE ? OR b.vCustomerName LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $whereClause = implode(' AND ', $where);
        $offset      = ($page - 1) * $perPage;

        // Total count
        $countSql = "
            SELECT COUNT(*) FROM tbl_sale_returns sr
            JOIN   tbl_bills b ON b.nId = sr.nSaleId
            WHERE  {$whereClause}
        ";
        $countStmt = $this->pdo->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        // Data
        $dataSql = "
            SELECT
                sr.nId, sr.vReturnNo, sr.dReturnDate, sr.vReason,
                sr.nRefundAmt, sr.vRefundMode, sr.nStatus, sr.nSaleId,
                b.vBillNumber, b.vCustomerName, b.vCustomerPhone,
                u.vName AS vCreatedBy,
                (SELECT COUNT(*) FROM tbl_sale_return_items WHERE nReturnId = sr.nId) AS nItemCount
            FROM tbl_sale_returns sr
            JOIN tbl_bills b   ON b.nId = sr.nSaleId
            LEFT JOIN tbl_users u ON u.nId = sr.nCreatedBy
            WHERE  {$whereClause}
            ORDER  BY sr.dReturnDate DESC
            LIMIT  {$perPage} OFFSET {$offset}
        ";
        $dataStmt = $this->pdo->prepare($dataSql);
        $dataStmt->execute($params);

        return [
            'data'  => $dataStmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
        ];
    }

    public function getReturnCounts(): array
    {
        $stmt = $this->pdo->prepare('
            SELECT
                COUNT(*)                                            AS total,
                SUM(CASE WHEN nStatus = 1 THEN 1 ELSE 0 END)       AS processed,
                SUM(CASE WHEN nStatus = 2 THEN 1 ELSE 0 END)       AS cancelled,
                SUM(CASE WHEN DATE(dReturnDate) = CURDATE() AND nStatus = 1
                         THEN 1 ELSE 0 END)                         AS today,
                SUM(CASE WHEN DATE(dReturnDate) = CURDATE() AND nStatus = 1
                         THEN nRefundAmt ELSE 0 END)                AS todayValue,
                SUM(CASE WHEN nStatus = 1 THEN nRefundAmt ELSE 0 END) AS totalValue
            FROM tbl_sale_returns
            WHERE nClinicId = ?
        ');
        $stmt->execute([$this->clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return [
            'total'      => (int)   ($row['total']      ?? 0),
            'processed'  => (int)   ($row['processed']  ?? 0),
            'cancelled'  => (int)   ($row['cancelled']  ?? 0),
            'today'      => (int)   ($row['today']       ?? 0),
            'todayValue' => (float) ($row['todayValue']  ?? 0.0),
            'totalValue' => (float) ($row['totalValue']  ?? 0.0),
        ];
    }

    // ── Return detail ─────────────────────────────────────────────────────────

    public function findReturnById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT
                sr.nId, sr.vReturnNo, sr.dReturnDate, sr.vReason,
                sr.nRefundAmt, sr.vRefundMode, sr.nStatus, sr.nSaleId,
                sr.nCreatedBy, sr.dCreatedAt,
                b.vBillNumber, b.vCustomerName, b.vCustomerPhone,
                b.nGrandTotal AS nBillTotal, b.nBillState, b.dCreatedAt AS dBillDate,
                u.vName AS vCreatedBy
            FROM tbl_sale_returns sr
            JOIN tbl_bills b ON b.nId = sr.nSaleId
            LEFT JOIN tbl_users u ON u.nId = sr.nCreatedBy
            WHERE sr.nId = ? AND sr.nClinicId = ?
            LIMIT 1
        ');
        $stmt->execute([$id, $this->clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getReturnItems(int $returnId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT
                ri.nId, ri.nSaleItemId, ri.nDrugId, ri.nBatchId,
                ri.nQtyReturned, ri.nRate, ri.nRefundAmt,
                bi.vDrugName, bi.vBatchNumber, bi.dExpiryDate,
                bi.nQty AS nOriginalQty,
                d.vBrandName, d.vGenericName, d.nIsNarcotic,
                bat.dExpiryDate AS batchExpiry
            FROM tbl_sale_return_items ri
            JOIN tbl_bill_items bi ON bi.nId = ri.nSaleItemId
            LEFT JOIN tbl_drugs   d ON d.nId = ri.nDrugId
            LEFT JOIN tbl_batches bat ON bat.nId = ri.nBatchId AND bat.nClinicId = ?
            WHERE ri.nReturnId = ?
            ORDER BY ri.nId ASC
        ');
        $stmt->execute([$this->clinicId, $returnId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Write operations (called only inside SalesReturnService transaction) ──

    public function generateReturnNo(): string
    {
        // Lock to prevent race condition on concurrent returns
        $year = date('Y');
        $stmt = $this->pdo->prepare('
            SELECT COALESCE(
                MAX(CAST(SUBSTRING_INDEX(vReturnNo, \'-\', -1) AS UNSIGNED)),
                0
            ) AS maxSeq
            FROM tbl_sale_returns
            WHERE nClinicId = ?
              AND vReturnNo LIKE ?
            FOR UPDATE
        ');
        $stmt->execute([$this->clinicId, "RT-{$year}-%"]);
        $maxSeq = (int) $stmt->fetchColumn();
        $next   = str_pad((string)($maxSeq + 1), 5, '0', STR_PAD_LEFT);
        return "RT-{$year}-{$next}";
    }

    public function insertReturn(array $data): int
    {
        $this->pdo->prepare('
            INSERT INTO tbl_sale_returns
                (nClinicId, nSaleId, vReturnNo, dReturnDate,
                 vReason, nRefundAmt, vRefundMode, nStatus, nCreatedBy)
            VALUES (?, ?, ?, NOW(), ?, ?, ?, 1, ?)
        ')->execute([
            $this->clinicId,
            $data['nSaleId'],
            $data['vReturnNo'],
            $data['vReason'],
            $data['nRefundAmt'],
            $data['vRefundMode'],
            $data['nCreatedBy'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function insertReturnItem(array $data): int
    {
        $this->pdo->prepare('
            INSERT INTO tbl_sale_return_items
                (nReturnId, nSaleItemId, nDrugId, nBatchId,
                 nQtyReturned, nRate, nRefundAmt)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ')->execute([
            $data['nReturnId'],
            $data['nSaleItemId'],
            $data['nDrugId'],
            $data['nBatchId'],
            $data['nQtyReturned'],
            $data['nRate'],
            $data['nRefundAmt'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function incrementBatchQty(int $batchId, float $qty): void
    {
        $this->pdo->prepare('
            UPDATE tbl_batches
            SET    nQtyAvailable = nQtyAvailable + ?
            WHERE  nId = ? AND nClinicId = ?
        ')->execute([$qty, $batchId, $this->clinicId]);
    }

    public function getBatchQtyAvailable(int $batchId): float
    {
        $stmt = $this->pdo->prepare('
            SELECT nQtyAvailable FROM tbl_batches
            WHERE nId = ? AND nClinicId = ?
            LIMIT 1
        ');
        $stmt->execute([$batchId, $this->clinicId]);
        return (float) ($stmt->fetchColumn() ?: 0);
    }

    public function insertStockLedger(array $data): void
    {
        $this->pdo->prepare('
            INSERT INTO tbl_stock_ledger
                (nClinicId, nBatchId, nDrugId, vMovementType,
                 nQtyChange, nQtyAfter, nReferenceId, vReferenceType,
                 nCreatedBy, dCreatedAt)
            VALUES (?, ?, ?, \'return\', ?, ?, ?, \'sale_return\', ?, NOW())
        ')->execute([
            $this->clinicId,
            $data['nBatchId'],
            $data['nDrugId'],
            $data['nQtyChange'],
            $data['nQtyAfter'],
            $data['nReferenceId'],
            $data['nCreatedBy'],
        ]);
    }

    public function insertStockAdjustment(array $data): int
    {
        $this->pdo->prepare('
            INSERT INTO tbl_stock_adjustments
                (nClinicId, nBatchId, nDrugId, vAdjustmentType,
                 nQtyBefore, nQtyAdjusted, nQtyAfter,
                 vReason, vStatus, nCreatedBy, dCreatedAt)
            VALUES (?, ?, ?, ?, ?, 0, ?, ?, \'approved\', ?, NOW())
        ')->execute([
            $this->clinicId,
            $data['nBatchId'],
            $data['nDrugId'],
            $data['vAdjustmentType'],   // 'damage' or 'expired_disposal'
            $data['nQtyBefore'],
            $data['nQtyAfter'],         // same as nQtyBefore — no stock change
            $data['vReason'],
            $data['nCreatedBy'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function cancelReturn(int $id): void
    {
        $this->pdo->prepare('
            UPDATE tbl_sale_returns
            SET    nStatus = 2
            WHERE  nId = ? AND nClinicId = ?
        ')->execute([$id, $this->clinicId]);
    }
}