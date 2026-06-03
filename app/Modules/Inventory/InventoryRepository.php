<?php
// File: app/Modules/Inventory/InventoryRepository.php
declare(strict_types=1);

namespace App\Modules\Inventory;

use PDO;

class InventoryRepository
{
    private PDO $pdo;

    // Only columns confirmed to exist in tbl_batches (from phpMyAdmin screenshots)
    private const SORTABLE_COLUMNS = [
        'drug'   => 'd.vGenericName',
        'batch'  => 'b.vBatchNo',
        'expiry' => 'b.dExpiryDate',
        'qty'    => 'b.nQtyAvailable',
        'rate'   => 'b.nPurchaseRate',
        'mrp'    => 'b.nMrp',
        'loc'    => 'b.vLocation',
    ];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // ── Search / List ─────────────────────────────────────────────────────

    public function search(
        string $query,
        string $filter,
        int    $clinicId,
        int    $page     = 1,
        int    $perPage  = 25,
        string $sort     = '',
        string $dir      = 'asc',
        int    $nearDays = 30
    ): array {
        $params = [':clinicId' => $clinicId];
        $where  = ['b.nClinicId = :clinicId'];

        if ($query !== '') {
            $where[]       = '(d.vGenericName LIKE :q1 OR d.vBrandName LIKE :q2 OR b.vBatchNo LIKE :q3)';
            $qVal          = '%' . $query . '%';
            $params[':q1'] = $qVal;
            $params[':q2'] = $qVal;
            $params[':q3'] = $qVal;
        }

        switch ($filter) {
            case 'low':
                $where[] = 'b.nQtyAvailable <= d.nReOrderLevel AND b.dExpiryDate >= CURDATE()';
                break;
            case 'near_expiry':
                $where[]             = 'b.dExpiryDate >= CURDATE() AND b.dExpiryDate <= DATE_ADD(CURDATE(), INTERVAL :nearDays DAY) AND b.nQtyAvailable > 0';
                $params[':nearDays'] = $nearDays;
                break;
            case 'expired':
                $where[] = 'b.dExpiryDate < CURDATE() AND b.nQtyAvailable > 0';
                break;
        }

        $whereClause = 'WHERE ' . implode(' AND ', $where);

        $sortCol = self::SORTABLE_COLUMNS[$sort] ?? null;
        $sortDir = (strtolower($dir) === 'desc') ? 'DESC' : 'ASC';
        $orderBy = $sortCol !== null
            ? "{$sortCol} {$sortDir}, b.dExpiryDate ASC"
            : 'b.dExpiryDate ASC';

        // Confirmed JOIN path (from phpMyAdmin screenshots):
        // tbl_batches.nGrnItemId → tbl_grn_items.nGrnId → tbl_grn.nSupplierId → tbl_suppliers.nId
        $baseFrom = 'FROM tbl_batches b
            JOIN   tbl_drugs d       ON d.nId  = b.nDrugId AND d.nClinicId = b.nClinicId
            LEFT   JOIN tbl_grn_items gi ON gi.nId = b.nGrnItemId
            LEFT   JOIN tbl_grn g    ON g.nId  = gi.nGrnId
            LEFT   JOIN tbl_suppliers s ON s.nId = g.nSupplierId';

        // Count
        $countStmt = $this->pdo->prepare("SELECT COUNT(*) AS total {$baseFrom} {$whereClause}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        // Data
        $offset  = ($page - 1) * $perPage;
        $dataSql = "SELECT
              b.nId,
              b.vBatchNo,
              b.dExpiryDate,
              b.dMfgDate,
              b.nQtyReceived,
              b.nQtySold,
              b.nQtyReturned,
              b.nQtyAdjusted,
              b.nQtyAvailable,
              b.nPurchaseRate,
              b.nMrp,
              b.nSellingPrice,
              b.nGstPct,
              b.vHsnCode,
              b.nStatus,
              b.nGrnItemId,
              d.nId         AS nDrugId,
              d.vGenericName,
              d.vBrandName,
              d.vDosageForm,
              d.vStrength,
              d.nReOrderLevel,
              d.nIsNarcotic,
              d.nColdChain,
              COALESCE(s.vSupplierName, '') AS vSupplierName,
              b.vLocation
            {$baseFrom}
            {$whereClause}
            ORDER BY {$orderBy}
            LIMIT {$perPage} OFFSET {$offset}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $dataStmt->execute($params);

        return [
            'data'     => $dataStmt->fetchAll(PDO::FETCH_ASSOC),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    // ── KPI summary totals ────────────────────────────────────────────────

    public function getSummaryTotals(int $clinicId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
               COUNT(*)                                                    AS total_skus,
               SUM(b.nQtyAvailable * b.nPurchaseRate)                     AS purchase_value,
               SUM(b.nQtyAvailable * b.nMrp)                              AS mrp_value,
               SUM(CASE WHEN b.dExpiryDate < CURDATE() AND b.nQtyAvailable > 0
                        THEN b.nQtyAvailable * b.nPurchaseRate ELSE 0 END) AS expired_value,
               SUM(CASE WHEN b.dExpiryDate >= CURDATE()
                             AND b.dExpiryDate <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                             AND b.nQtyAvailable > 0
                        THEN b.nQtyAvailable * b.nPurchaseRate ELSE 0 END) AS near_expiry_value,
               SUM(CASE WHEN b.nQtyAvailable <= d.nReOrderLevel
                             AND b.dExpiryDate >= CURDATE()
                        THEN 1 ELSE 0 END)                                 AS low_stock_count,
               SUM(CASE WHEN b.dExpiryDate < CURDATE() AND b.nQtyAvailable > 0
                        THEN 1 ELSE 0 END)                                 AS expired_count,
               SUM(CASE WHEN b.dExpiryDate >= CURDATE()
                             AND b.dExpiryDate <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                             AND b.nQtyAvailable > 0
                        THEN 1 ELSE 0 END)                                 AS near_expiry_count
             FROM tbl_batches b
             JOIN tbl_drugs d ON d.nId = b.nDrugId AND d.nClinicId = b.nClinicId
             WHERE b.nClinicId = ?'
        );
        $stmt->execute([$clinicId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    // ── Single batch detail ───────────────────────────────────────────────

    public function findBatchById(int $id, int $clinicId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.*,
                    d.vGenericName, d.vBrandName, d.vDosageForm, d.vStrength,
                    d.nReOrderLevel, d.nIsNarcotic, d.nColdChain,
                    COALESCE(s.vSupplierName, \'\') AS vSupplierName
             FROM   tbl_batches b
             JOIN   tbl_drugs d        ON d.nId  = b.nDrugId AND d.nClinicId = b.nClinicId
             LEFT   JOIN tbl_grn_items gi ON gi.nId = b.nGrnItemId
             LEFT   JOIN tbl_grn g     ON g.nId  = gi.nGrnId
             LEFT   JOIN tbl_suppliers s ON s.nId = g.nSupplierId
             WHERE  b.nId = ? AND b.nClinicId = ?
             LIMIT  1'
        );
        $stmt->execute([$id, $clinicId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ── Qty available (pre-flight check) ─────────────────────────────────

    public function getQtyAvailable(int $batchId, int $clinicId): float
    {
        $stmt = $this->pdo->prepare(
            'SELECT nQtyAvailable FROM tbl_batches WHERE nId = ? AND nClinicId = ? LIMIT 1'
        );
        $stmt->execute([$batchId, $clinicId]);
        return (float) ($stmt->fetchColumn() ?? 0);
    }

    // ── Update batch qty ──────────────────────────────────────────────────

    public function updateBatchQty(int $batchId, int $clinicId, array $deltas): bool
    {
        if (empty($deltas)) {
            return false;
        }
        $allowed = ['nQtySold', 'nQtyReturned', 'nQtyAdjusted', 'nQtyReceived'];
        $sets    = [];
        $params  = [];
        foreach ($deltas as $col => $val) {
            if (!in_array($col, $allowed, true)) continue;
            $sets[]             = "{$col} = {$col} + :d_{$col}";
            $params[":d_{$col}"] = $val;
        }
        // Always recalculate nQtyAvailable
        $sets[] = 'nQtyAvailable = GREATEST(0, nQtyReceived - nQtySold - nQtyAdjusted + nQtyReturned)';
        $params[':batchId']  = $batchId;
        $params[':clinicId'] = $clinicId;
        $sql  = 'UPDATE tbl_batches SET ' . implode(', ', $sets)
              . ' WHERE nId = :batchId AND nClinicId = :clinicId';
        return $this->pdo->prepare($sql)->execute($params);
    }

    // ── Stock adjustments ─────────────────────────────────────────────────

    public function saveAdjustment(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tbl_stock_adjustments
                (nClinicId, nBatchId, nDrugId, vAdjustmentType,
                 nQtyBefore, nQtyAdjusted, nQtyAfter,
                 vReason, vStatus, nThresholdFlag, nCreatedBy)
             VALUES
                (:nClinicId, :nBatchId, :nDrugId, :vAdjustmentType,
                 :nQtyBefore, :nQtyAdjusted, :nQtyAfter,
                 :vReason, :vStatus, :nThresholdFlag, :nCreatedBy)'
        );
        $stmt->execute([
            ':nClinicId'       => $data['nClinicId'],
            ':nBatchId'        => $data['nBatchId'],
            ':nDrugId'         => $data['nDrugId'],
            ':vAdjustmentType' => $data['vAdjustmentType'],
            ':nQtyBefore'      => $data['nQtyBefore'],
            ':nQtyAdjusted'    => $data['nQtyAdjusted'],
            ':nQtyAfter'       => $data['nQtyAfter'],
            ':vReason'         => $data['vReason'],
            ':vStatus'         => $data['vStatus'],
            ':nThresholdFlag'  => $data['nThresholdFlag'],
            ':nCreatedBy'      => $data['nCreatedBy'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function findAdjustmentById(int $id, int $clinicId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM tbl_stock_adjustments WHERE nId = ? AND nClinicId = ? LIMIT 1'
        );
        $stmt->execute([$id, $clinicId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function approveAdjustment(int $id, int $clinicId, string $status, int $approvedBy): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE tbl_stock_adjustments
             SET vStatus = ?, nApprovedBy = ?, dApprovedAt = NOW()
             WHERE nId = ? AND nClinicId = ?'
        );
        return $stmt->execute([$status, $approvedBy, $id, $clinicId]);
    }

    public function getPendingAdjustments(int $clinicId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT a.*, b.vBatchNo, d.vGenericName
             FROM   tbl_stock_adjustments a
             JOIN   tbl_batches b ON b.nId = a.nBatchId
             JOIN   tbl_drugs   d ON d.nId = a.nDrugId
             WHERE  a.nClinicId = ? AND a.vStatus = "pending"
             ORDER  BY a.dCreatedAt DESC'
        );
        $stmt->execute([$clinicId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Stock transfers ───────────────────────────────────────────────────

    public function saveTransfer(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO tbl_stock_transfers
                (nClinicId, nBatchId, nDrugId, vFromLocation, vToLocation,
                 nQtyTransferred, vStatus, vNotes, nCreatedBy)
             VALUES
                (:nClinicId, :nBatchId, :nDrugId, :vFromLocation, :vToLocation,
                 :nQtyTransferred, :vStatus, :vNotes, :nCreatedBy)'
        );
        $stmt->execute([
            ':nClinicId'       => $data['nClinicId'],
            ':nBatchId'        => $data['nBatchId'],
            ':nDrugId'         => $data['nDrugId'],
            ':vFromLocation'   => $data['vFromLocation'],
            ':vToLocation'     => $data['vToLocation'],
            ':nQtyTransferred' => $data['nQtyTransferred'],
            ':vStatus'         => $data['vStatus'] ?? 'completed',
            ':vNotes'          => $data['vNotes']  ?? null,
            ':nCreatedBy'      => $data['nCreatedBy'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    // ── FEFO batch selection ──────────────────────────────────────────────

    public function getBatchesForSale(int $drugId, int $clinicId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT nId, nQtyAvailable, dExpiryDate, nSellingPrice, nGstPct, vHsnCode
             FROM   tbl_batches
             WHERE  nDrugId = ? AND nClinicId = ?
               AND  nStatus = 1
               AND  nQtyAvailable > 0
               AND  dExpiryDate >= CURDATE()
             ORDER  BY dExpiryDate ASC'
        );
        $stmt->execute([$drugId, $clinicId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Low stock list ────────────────────────────────────────────────────

    public function getLowStockDrugs(int $clinicId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.nId AS nDrugId, d.vGenericName, d.vBrandName, d.nReOrderLevel,
                    COALESCE(SUM(b.nQtyAvailable), 0) AS total_available
             FROM   tbl_drugs d
             LEFT   JOIN tbl_batches b ON b.nDrugId = d.nId
                                      AND b.nClinicId = d.nClinicId
                                      AND b.dExpiryDate >= CURDATE()
             WHERE  d.nClinicId = ? AND d.nStatus = 1
             GROUP  BY d.nId, d.vGenericName, d.vBrandName, d.nReOrderLevel
             HAVING total_available <= d.nReOrderLevel
             ORDER  BY total_available ASC'
        );
        $stmt->execute([$clinicId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Alert batches for right panel ────────────────────────────────────
    // Returns expired + low stock batches, priority ordered
    public function getAlertBatches(int $clinicId, int $limit = 8): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.nId, b.vBatchNo, b.dExpiryDate, b.nQtyAvailable,
                    d.vGenericName, d.vBrandName, d.nReOrderLevel,
                    CASE
                      WHEN b.dExpiryDate < CURDATE() AND b.nQtyAvailable > 0 THEN "expired"
                      WHEN b.nQtyAvailable <= d.nReOrderLevel               THEN "low"
                      WHEN b.dExpiryDate <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                           AND b.nQtyAvailable > 0                          THEN "near_expiry"
                      ELSE "ok"
                    END AS vState
             FROM tbl_batches b
             JOIN tbl_drugs d ON d.nId = b.nDrugId AND d.nClinicId = b.nClinicId
             WHERE b.nClinicId = ?
               AND (
                 (b.dExpiryDate < CURDATE() AND b.nQtyAvailable > 0)
                 OR b.nQtyAvailable <= d.nReOrderLevel
                 OR (b.dExpiryDate <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) AND b.nQtyAvailable > 0)
               )
             ORDER BY
               CASE WHEN b.dExpiryDate < CURDATE() AND b.nQtyAvailable > 0 THEN 0
                    WHEN b.nQtyAvailable <= d.nReOrderLevel                 THEN 1
                    ELSE 2 END ASC,
               b.dExpiryDate ASC
             LIMIT ?'
        );
        $stmt->execute([$clinicId, $limit]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

}