<?php
// File: app/Modules/Inventory/ExpiryAlertService.php

declare(strict_types=1);

namespace App\Modules\Inventory;

use PDO;

/**
 * ExpiryAlertService
 * Reads tbl_batches.dExpiryDate to generate near-expiry / expired lists.
 * Called by:
 *   - InventoryController (stock summary screen filters)
 *   - scripts/cron/expiry_check.php (nightly cron)
 *   - BillingService (blocks expired batches from being billed)
 */
class ExpiryAlertService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // ── Used by BillingService before every invoice line ─────────────────

    /**
     * Returns true if the batch is expired (dExpiryDate < today).
     * Billing must call this before accepting a batch for sale.
     */
    public function isExpired(int $batchId, int $clinicId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT dExpiryDate FROM tbl_batches
             WHERE nId = ? AND nClinicId = ? LIMIT 1'
        );
        $stmt->execute([$batchId, $clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return true; // batch not found → treat as expired (safe default)
        }
        return $row['dExpiryDate'] < date('Y-m-d');
    }

    // ── Called by cron + stock summary ────────────────────────────────────

    /**
     * Batches expiring within $days days and still have stock.
     */
    public function getNearExpiry(int $clinicId, int $days = 30): array
    {
        $stmt = $this->pdo->prepare('
            SELECT b.nId, b.vBatchNo, b.dExpiryDate, b.nQtyAvailable,
                   d.vGenericName, d.vBrandName
            FROM   tbl_batches b
            JOIN   tbl_drugs d ON d.nId = b.nDrugId
            WHERE  b.nClinicId = ?
              AND  b.nStatus   = 1
              AND  b.nQtyAvailable > 0
              AND  b.dExpiryDate >= CURDATE()
              AND  b.dExpiryDate <= DATE_ADD(CURDATE(), INTERVAL ? DAY)
            ORDER  BY b.dExpiryDate ASC
        ');
        $stmt->execute([$clinicId, $days]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Batches already expired but still have stock (require write-off).
     */
    public function getExpiredWithStock(int $clinicId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT b.nId, b.vBatchNo, b.dExpiryDate, b.nQtyAvailable,
                   d.vGenericName, d.vBrandName, b.nPurchaseRate
            FROM   tbl_batches b
            JOIN   tbl_drugs d ON d.nId = b.nDrugId
            WHERE  b.nClinicId = ?
              AND  b.nQtyAvailable > 0
              AND  b.dExpiryDate < CURDATE()
            ORDER  BY b.dExpiryDate ASC
        ');
        $stmt->execute([$clinicId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Count-only version — used for KPI cards and dashboard widgets.
     * Returns ['near_expiry' => int, 'expired' => int]
     */
    public function getCounts(int $clinicId, int $nearDays = 30): array
    {
        $stmt = $this->pdo->prepare('
            SELECT
              SUM(CASE WHEN b.dExpiryDate < CURDATE()
                            AND b.nQtyAvailable > 0
                       THEN 1 ELSE 0 END) AS expired,
              SUM(CASE WHEN b.dExpiryDate >= CURDATE()
                            AND b.dExpiryDate <= DATE_ADD(CURDATE(), INTERVAL :days DAY)
                            AND b.nQtyAvailable > 0
                       THEN 1 ELSE 0 END) AS near_expiry
            FROM tbl_batches b
            WHERE b.nClinicId = :clinicId AND b.nStatus = 1
        ');
        $stmt->execute([':clinicId' => $clinicId, ':days' => $nearDays]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return [
            'near_expiry' => (int) ($row['near_expiry'] ?? 0),
            'expired'     => (int) ($row['expired'] ?? 0),
        ];
    }
}
