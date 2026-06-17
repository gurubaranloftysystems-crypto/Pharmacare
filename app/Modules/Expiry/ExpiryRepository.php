<?php
// app/Modules/Expiry/ExpiryRepository.php
declare(strict_types=1);

namespace App\Modules\Expiry;

use PDO;

class ExpiryRepository
{
    private PDO $pdo;
    private int $clinicId;

    public function __construct(PDO $pdo, int $clinicId)
    {
        $this->pdo      = $pdo;
        $this->clinicId = $clinicId;
    }

    // ── Near-expiry batches ───────────────────────────────────────────────────

    public function getNearExpiry(int $days = 90, string $search = ''): array
    {
        $sql = '
            SELECT b.nId, b.nDrugId, b.vBatchNo, b.dExpiryDate, b.dMfgDate,
                   b.nQtyAvailable, b.nPurchaseRate, b.vLocation,
                   b.nGstPct, b.nStatus,
                   d.vBrandName, d.vGenericName, d.vDosageForm,
                   d.nIsNarcotic, d.nColdChain, d.nReOrderLevel,
                   DATEDIFF(b.dExpiryDate, CURDATE()) AS nDaysLeft,
                   ROUND(b.nQtyAvailable * b.nPurchaseRate, 2) AS nStockValue
            FROM   tbl_batches b
            JOIN   tbl_drugs   d ON d.nId = b.nDrugId
            WHERE  b.nClinicId      = ?
              AND  b.nStatus        = 1
              AND  b.nQtyAvailable  > 0
              AND  b.dExpiryDate   >= CURDATE()
              AND  b.dExpiryDate   <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
        ';
        $params = [$this->clinicId, $days];

        if ($search !== '') {
            $sql .= ' AND (d.vBrandName LIKE ? OR d.vGenericName LIKE ? OR b.vBatchNo LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY b.dExpiryDate ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Near-expiry batches in a specific day range (used by dashboard tabs) ──
    // Uses DATEDIFF BETWEEN to exactly match getDashboardSummary counts

    public function getNearExpiryRange(int $fromDays, int $toDays, string $search = ''): array
    {
        $sql = '
            SELECT b.nId, b.nDrugId, b.vBatchNo, b.dExpiryDate, b.dMfgDate,
                   b.nQtyAvailable, b.nPurchaseRate, b.vLocation,
                   b.nGstPct, b.nStatus,
                   d.vBrandName, d.vGenericName, d.vDosageForm,
                   d.nIsNarcotic, d.nColdChain, d.nReOrderLevel,
                   DATEDIFF(b.dExpiryDate, CURDATE()) AS nDaysLeft,
                   ROUND(b.nQtyAvailable * b.nPurchaseRate, 2) AS nStockValue
            FROM   tbl_batches b
            JOIN   tbl_drugs   d ON d.nId = b.nDrugId
            WHERE  b.nClinicId     = ?
              AND  b.nStatus       = 1
              AND  b.nQtyAvailable > 0
              AND  DATEDIFF(b.dExpiryDate, CURDATE()) BETWEEN ? AND ?
        ';
        $params = [$this->clinicId, $fromDays, $toDays];

        if ($search !== '') {
            $sql .= ' AND (d.vBrandName LIKE ? OR d.vGenericName LIKE ? OR b.vBatchNo LIKE ?)';
            $like     = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY b.dExpiryDate ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Expired batches with remaining stock (actionable) ─────────────────────

    public function getExpiredWithStock(string $search = ''): array
    {
        $sql = '
            SELECT b.nId, b.nDrugId, b.vBatchNo, b.dExpiryDate, b.dMfgDate,
                   b.nQtyAvailable, b.nPurchaseRate, b.vLocation,
                   b.nGstPct, b.nStatus,
                   d.vBrandName, d.vGenericName, d.vDosageForm,
                   d.nIsNarcotic, d.nColdChain, d.nReOrderLevel,
                   DATEDIFF(b.dExpiryDate, CURDATE()) AS nDaysLeft,
                   ROUND(b.nQtyAvailable * b.nPurchaseRate, 2) AS nStockValue
            FROM   tbl_batches b
            JOIN   tbl_drugs   d ON d.nId = b.nDrugId
            WHERE  b.nClinicId     = ?
              AND  b.nStatus       = 1
              AND  b.nQtyAvailable > 0
              AND  b.dExpiryDate   < CURDATE()
        ';
        $params = [$this->clinicId];

        if ($search !== '') {
            $sql .= ' AND (d.vBrandName LIKE ? OR d.vGenericName LIKE ? OR b.vBatchNo LIKE ?)';
            $like = '%' . $search . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        $sql .= ' ORDER BY b.dExpiryDate ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Expired zero-stock (historical) ───────────────────────────────────────

    public function getExpiredZeroStock(?string $dateFrom, ?string $dateTo): array
    {
        $sql = '
            SELECT b.nId, b.vBatchNo, b.dExpiryDate,
                   b.nQtyAvailable, b.nPurchaseRate, b.vLocation,
                   d.vBrandName, d.vGenericName,
                   d.nIsNarcotic, d.nColdChain,
                   DATEDIFF(b.dExpiryDate, CURDATE()) AS nDaysLeft
            FROM   tbl_batches b
            JOIN   tbl_drugs   d ON d.nId = b.nDrugId
            WHERE  b.nClinicId     = ?
              AND  b.nQtyAvailable = 0
              AND  b.dExpiryDate   < CURDATE()
        ';
        $params = [$this->clinicId];

        if ($dateFrom) { $sql .= ' AND b.dExpiryDate >= ?'; $params[] = $dateFrom; }
        if ($dateTo)   { $sql .= ' AND b.dExpiryDate <= ?'; $params[] = $dateTo; }

        $sql .= ' ORDER BY b.dExpiryDate DESC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Dashboard summary counts ───────────────────────────────────────────────

    public function getDashboardSummary(): array
    {
        // FIX: Added INNER JOIN tbl_drugs to match the list queries exactly.
        // Previously this query had no JOIN, so it counted orphan batches
        // (e.g. nDrugId = 0) that the list queries could never return,
        // causing KPI card numbers to be higher than the displayed rows.
        $stmt = $this->pdo->prepare('
            SELECT
              SUM(CASE WHEN b.dExpiryDate < CURDATE() AND b.nQtyAvailable > 0
                       THEN 1 ELSE 0 END)                                        AS expired_with_stock,
              SUM(CASE WHEN DATEDIFF(b.dExpiryDate, CURDATE()) BETWEEN 0 AND 30
                            AND b.nQtyAvailable > 0
                       THEN 1 ELSE 0 END)                                        AS expiring_30d,
              SUM(CASE WHEN DATEDIFF(b.dExpiryDate, CURDATE()) BETWEEN 31 AND 60
                            AND b.nQtyAvailable > 0
                       THEN 1 ELSE 0 END)                                        AS expiring_60d,
              SUM(CASE WHEN DATEDIFF(b.dExpiryDate, CURDATE()) BETWEEN 61 AND 90
                            AND b.nQtyAvailable > 0
                       THEN 1 ELSE 0 END)                                        AS expiring_90d,
              ROUND(SUM(CASE WHEN b.dExpiryDate < CURDATE() AND b.nQtyAvailable > 0
                             THEN b.nQtyAvailable * b.nPurchaseRate ELSE 0 END), 2) AS total_expiry_value
            FROM tbl_batches b
            INNER JOIN tbl_drugs d ON d.nId = b.nDrugId
            WHERE b.nClinicId = ? AND b.nStatus = 1
        ');
        $stmt->execute([$this->clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return [
            'expired_with_stock' => (int)   ($row['expired_with_stock'] ?? 0),
            'expiring_30d'       => (int)   ($row['expiring_30d']       ?? 0),
            'expiring_60d'       => (int)   ($row['expiring_60d']       ?? 0),
            'expiring_90d'       => (int)   ($row['expiring_90d']       ?? 0),
            'total_expiry_value' => (float) ($row['total_expiry_value'] ?? 0.0),
        ];
    }

    // ── Find single batch (for disposal/quarantine) ───────────────────────────

    public function findBatchById(int $batchId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT b.*, d.vBrandName, d.vGenericName, d.vDosageForm,
                   d.nIsNarcotic, d.nColdChain,
                   DATEDIFF(b.dExpiryDate, CURDATE()) AS nDaysLeft,
                   ROUND(b.nQtyAvailable * b.nPurchaseRate, 2) AS nStockValue
            FROM   tbl_batches b
            JOIN   tbl_drugs   d ON d.nId = b.nDrugId
            WHERE  b.nId = ? AND b.nClinicId = ?
            LIMIT  1
        ');
        $stmt->execute([$batchId, $this->clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // ── Update batch after disposal ───────────────────────────────────────────

    public function decrementBatchQty(int $batchId, float $qty): void
    {
        $this->pdo->prepare('
            UPDATE tbl_batches
            SET    nQtyAdjusted  = nQtyAdjusted  + ?,
                   nQtyAvailable = nQtyAvailable - ?
            WHERE  nId = ? AND nClinicId = ?
        ')->execute([$qty, $qty, $batchId, $this->clinicId]);
    }

    public function archiveBatch(int $batchId): void
    {
        $this->pdo->prepare('
            UPDATE tbl_batches SET nStatus = 0
            WHERE  nId = ? AND nClinicId = ?
        ')->execute([$batchId, $this->clinicId]);
    }

    public function quarantineBatch(int $batchId): void
    {
        $this->pdo->prepare('
            UPDATE tbl_batches SET nStatus = 2
            WHERE  nId = ? AND nClinicId = ?
        ')->execute([$batchId, $this->clinicId]);
    }

    // ── Stock adjustment (expired_disposal) ───────────────────────────────────

    public function insertAdjustment(array $data): int
    {
        $this->pdo->prepare('
            INSERT INTO tbl_stock_adjustments
                (nClinicId, nBatchId, nDrugId, vAdjustmentType,
                 nQtyAdjusted, vReason, vStatus, nCreatedBy, dCreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ')->execute([
            $this->clinicId,
            $data['nBatchId'],
            $data['nDrugId'],
            'expired_disposal',
            -abs($data['nQtyActioned']),   // always negative for write-off
            $data['vReason'],
            $data['vStatus'],              // 'approved' or 'pending' (narcotics)
            $data['nCreatedBy'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    // ── Stock ledger entry for disposal ───────────────────────────────────────

    public function insertLedger(array $data): void
    {
        $this->pdo->prepare('
            INSERT INTO tbl_stock_ledger
                (nClinicId, nBatchId, nDrugId, vMovementType,
                 nQtyChange, nQtyAfter, nReferenceId, vReferenceType,
                 vNotes, nCreatedBy, dCreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ')->execute([
            $this->clinicId,
            $data['nBatchId'],
            $data['nDrugId'],
            'adjustment',
            -abs($data['nQtyActioned']),
            $data['nQtyAfter'],
            $data['nAdjustmentId'],
            'expired_disposal',
            $data['vNotes'] ?? null,
            $data['nCreatedBy'],
        ]);
    }

    // ── Action log ────────────────────────────────────────────────────────────

    public function insertActionLog(array $data): int
    {
        $this->pdo->prepare('
            INSERT INTO tbl_expiry_action_log
                (nClinicId, nBatchId, nDrugId, vActionType,
                 nQtyActioned, vDisposalMethod, vNotes,
                 nAdjustmentId, nCreatedBy, dCreatedAt)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ')->execute([
            $this->clinicId,
            $data['nBatchId'],
            $data['nDrugId'],
            $data['vActionType'],
            $data['nQtyActioned'],
            $data['vDisposalMethod'] ?? null,
            $data['vNotes']         ?? null,
            $data['nAdjustmentId']  ?? null,
            $data['nCreatedBy'],
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function getActionLog(array $filters = []): array
    {
        $sql = '
            SELECT l.*, d.vBrandName, d.vGenericName,
                   b.vBatchNo, b.dExpiryDate,
                   u.vName AS vUserName
            FROM   tbl_expiry_action_log l
            JOIN   tbl_batches b ON b.nId = l.nBatchId
            JOIN   tbl_drugs   d ON d.nId = l.nDrugId
            LEFT   JOIN tbl_users u ON u.nId = l.nCreatedBy
            WHERE  l.nClinicId = ?
        ';
        $params = [$this->clinicId];

        if (!empty($filters['nBatchId'])) {
            $sql .= ' AND l.nBatchId = ?'; $params[] = $filters['nBatchId'];
        }
        if (!empty($filters['nDrugId'])) {
            $sql .= ' AND l.nDrugId = ?'; $params[] = $filters['nDrugId'];
        }
        if (!empty($filters['dDateFrom'])) {
            $sql .= ' AND DATE(l.dCreatedAt) >= ?'; $params[] = $filters['dDateFrom'];
        }
        if (!empty($filters['dDateTo'])) {
            $sql .= ' AND DATE(l.dCreatedAt) <= ?'; $params[] = $filters['dDateTo'];
        }
        if (!empty($filters['vActionType'])) {
            $sql .= ' AND l.vActionType = ?'; $params[] = $filters['vActionType'];
        }

        $sql .= ' ORDER BY l.dCreatedAt DESC';

        if (!empty($filters['limit'])) {
            $sql .= ' LIMIT ' . (int) $filters['limit'];
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findActionById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT l.*, d.vBrandName, d.vGenericName,
                   b.vBatchNo, b.dExpiryDate,
                   u.vName AS vUserName
            FROM   tbl_expiry_action_log l
            JOIN   tbl_batches b ON b.nId = l.nBatchId
            JOIN   tbl_drugs   d ON d.nId = l.nDrugId
            LEFT   JOIN tbl_users u ON u.nId = l.nCreatedBy
            WHERE  l.nId = ? AND l.nClinicId = ?
            LIMIT  1
        ');
        $stmt->execute([$id, $this->clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    // ── Cron: all active batches expiring within 90 days + already expired ────

    public function getBatchesForCronScan(): array
    {
        $stmt = $this->pdo->prepare('
            SELECT b.nId, b.nDrugId, b.vBatchNo, b.dExpiryDate,
                   b.nQtyAvailable, b.nPurchaseRate, b.vLocation,
                   d.vGenericName, d.vBrandName,
                   d.nIsNarcotic, d.nColdChain, d.nReOrderLevel,
                   DATEDIFF(b.dExpiryDate, CURDATE()) AS nDaysLeft
            FROM   tbl_batches b
            JOIN   tbl_drugs   d ON d.nId = b.nDrugId
            WHERE  b.nClinicId     = ?
              AND  b.nStatus       = 1
              AND  b.nQtyAvailable > 0
              AND  b.dExpiryDate  <= DATE_ADD(CURDATE(), INTERVAL 90 DAY)
            ORDER  BY b.dExpiryDate ASC
        ');
        $stmt->execute([$this->clinicId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}