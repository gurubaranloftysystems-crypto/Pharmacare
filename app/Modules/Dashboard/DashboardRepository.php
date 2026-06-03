<?php
// app/Modules/Dashboard/DashboardRepository.php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Database;
use PDO;

class DashboardRepository {

    private PDO $db;
    private int $clinicId;

    public function __construct(int $clinicId) {
        $this->db       = Database::tenant();
        $this->clinicId = $clinicId;
    }

    // ── KPI: Today's sales total ──────────────────────────────────────────────
    public function getTodaySalesTotal(): float {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(nGrandTotal), 0)
               FROM tbl_sales
              WHERE nClinicId = ?
                AND nStatus != 3
                AND DATE(dBillDate) = CURDATE()"
        );
        $stmt->execute([$this->clinicId]);
        return (float)$stmt->fetchColumn();
    }

    // ── KPI: Today's bill count ───────────────────────────────────────────────
    public function getTodayBillCount(): int {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
               FROM tbl_sales
              WHERE nClinicId = ?
                AND nStatus != 3
                AND DATE(dBillDate) = CURDATE()"
        );
        $stmt->execute([$this->clinicId]);
        return (int)$stmt->fetchColumn();
    }

    // ── KPI: Active SKU count ─────────────────────────────────────────────────
    public function getActiveSkuCount(): int {
        $stmt = $this->db->prepare(
            "SELECT COUNT(DISTINCT nDrugId)
               FROM tbl_batches
              WHERE nClinicId = ?
                AND nStatus != 3"
        );
        $stmt->execute([$this->clinicId]);
        return (int)$stmt->fetchColumn();
    }

    // ── KPI: Near-expiry stock value ──────────────────────────────────────────
    public function getNearExpiryValue(int $days = 30): float {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM(nQtyAvailable * nMrp), 0)
               FROM tbl_batches
              WHERE nClinicId = ?
                AND nStatus != 3
                AND nQtyAvailable > 0
                AND dExpiryDate >= CURDATE()
                AND dExpiryDate <= CURDATE() + INTERVAL ? DAY"
        );
        $stmt->execute([$this->clinicId, $days]);
        return (float)$stmt->fetchColumn();
    }

    // ── KPI: Today's gross profit ─────────────────────────────────────────────
    public function getTodayGrossProfit(): float {
        $stmt = $this->db->prepare(
            "SELECT COALESCE(SUM((si.nRate - b.nPurchaseRate) * si.nQty), 0)
               FROM tbl_sale_items si
               JOIN tbl_sales s   ON s.nId  = si.nSaleId
               JOIN tbl_batches b ON b.nId  = si.nBatchId
              WHERE s.nClinicId = ?
                AND s.nStatus != 3
                AND DATE(s.dBillDate) = CURDATE()"
        );
        $stmt->execute([$this->clinicId]);
        return (float)$stmt->fetchColumn();
    }

    // ── Alert: Low stock count ────────────────────────────────────────────────
    public function getLowStockCount(): int {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*) FROM (
                SELECT b.nDrugId, SUM(b.nQtyAvailable) AS total, d.nReorderLevel
                  FROM tbl_batches b
                  JOIN tbl_drugs d ON d.nId = b.nDrugId
                 WHERE b.nClinicId = ?
                   AND b.nStatus != 3
                   AND d.nStatus  != 3
                 GROUP BY b.nDrugId, d.nReorderLevel
                HAVING total < d.nReorderLevel
             ) t"
        );
        $stmt->execute([$this->clinicId]);
        return (int)$stmt->fetchColumn();
    }

    // ── Alert: Expiring batch count ───────────────────────────────────────────
    public function getExpiringCount(int $days = 30): int {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
               FROM tbl_batches
              WHERE nClinicId = ?
                AND nStatus != 3
                AND nQtyAvailable > 0
                AND dExpiryDate >= CURDATE()
                AND dExpiryDate <= CURDATE() + INTERVAL ? DAY"
        );
        $stmt->execute([$this->clinicId, $days]);
        return (int)$stmt->fetchColumn();
    }

    // ── Alert: Rx pending count ───────────────────────────────────────────────
    public function getRxPendingCount(): int {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
               FROM tbl_prescription_register
              WHERE nClinicId = ?
                AND (nSaleId IS NULL OR nSaleId = 0)"
        );
        $stmt->execute([$this->clinicId]);
        return (int)$stmt->fetchColumn();
    }

    // ── Alert: Schedule H dispensed today ────────────────────────────────────
    public function getScheduleHDispensedToday(): int {
        $stmt = $this->db->prepare(
            "SELECT COUNT(*)
               FROM tbl_prescription_register
              WHERE nClinicId = ?
                AND vSchedule IN ('H','H1','X')
                AND DATE(dDispensedOn) = CURDATE()"
        );
        $stmt->execute([$this->clinicId]);
        return (int)$stmt->fetchColumn();
    }

    // ── Alert: WA reminders sent today ───────────────────────────────────────
    public function getWaSentToday(): int {
        try {
            $stmt = $this->db->prepare(
                "SELECT COUNT(*)
                   FROM tbl_wa_reminders
                  WHERE nClinicId = ?
                    AND DATE(dSentAt) = CURDATE()"
            );
            $stmt->execute([$this->clinicId]);
            return (int)$stmt->fetchColumn();
        } catch (\Exception $e) {
            return 0;
        }
    }

    // ── Recent bills ──────────────────────────────────────────────────────────
    public function getRecentBills(int $limit = 10): array {
        $stmt = $this->db->prepare(
            "SELECT s.nId,
                    s.vBillNo,
                    s.nGrandTotal,
                    s.vPaymentMode,
                    s.nStatus,
                    s.dBillDate,
                    COALESCE(s.vPatientName, 'Walk-In Customer') AS vPatientName,
                    s.nPrescriptionId,
                    CASE WHEN s.nPrescriptionId > 0 THEN 'Rx' ELSE 'Walk-in' END AS vBillType,
                    COUNT(si.nId) AS nItemCount
               FROM tbl_sales s
               LEFT JOIN tbl_sale_items si ON si.nSaleId = s.nId
              WHERE s.nClinicId = ?
                AND s.nStatus != 3
              GROUP BY s.nId,
                       s.vBillNo,
                       s.nGrandTotal,
                       s.vPaymentMode,
                       s.nStatus,
                       s.dBillDate,
                       s.vPatientName,
                       s.nPrescriptionId
              ORDER BY s.dBillDate DESC
              LIMIT ?"
        );
        $stmt->execute([$this->clinicId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Stock alert batches (used by existing dashboard stock card) ───────────
    public function getStockAlertBatches(int $limit = 10): array {
        $stmt = $this->db->prepare(
            "SELECT b.nId,
                    b.vBatchNo,
                    b.dExpiryDate,
                    b.nQtyAvailable,
                    b.nMrp,
                    d.vBrandName,
                    d.vGenericName,
                    d.vDosageForm,
                    d.vStrength,
                    CASE
                      WHEN b.dExpiryDate < CURDATE()                          THEN 'expired'
                      WHEN b.dExpiryDate <= CURDATE() + INTERVAL 30 DAY       THEN 'expiring'
                      WHEN b.nQtyAvailable < d.nReorderLevel                  THEN 'low'
                      ELSE 'ok'
                    END AS vStockStatus
               FROM tbl_batches b
               JOIN tbl_drugs d ON d.nId = b.nDrugId
              WHERE b.nClinicId = ?
                AND b.nStatus != 3
                AND d.nStatus  != 3
              ORDER BY
                CASE WHEN b.dExpiryDate < CURDATE()                    THEN 0
                     WHEN b.dExpiryDate <= CURDATE() + INTERVAL 30 DAY THEN 1
                     WHEN b.nQtyAvailable < d.nReorderLevel            THEN 2
                     ELSE 3 END ASC,
                b.dExpiryDate ASC
              LIMIT ?"
        );
        $stmt->execute([$this->clinicId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── NEW: Inventory totals for widget KPI strip ────────────────────────────
    // Called by DashboardService::getPageData() and exposed via getAlertCounts()
    // Returns counts + values needed by the stock widget and alert strip cards.
    public function getInventoryTotals(): array {
        $stmt = $this->db->prepare(
            "SELECT
               COUNT(*)                                               AS total_skus,

               SUM(CASE WHEN b.nQtyAvailable <= d.nReorderLevel
                             AND b.dExpiryDate >= CURDATE()
                        THEN 1 ELSE 0 END)                            AS low_stock_count,

               SUM(CASE WHEN b.dExpiryDate < CURDATE()
                             AND b.nQtyAvailable > 0
                        THEN 1 ELSE 0 END)                            AS expired_count,

               SUM(CASE WHEN b.dExpiryDate >= CURDATE()
                             AND b.dExpiryDate <= CURDATE() + INTERVAL 30 DAY
                             AND b.nQtyAvailable > 0
                        THEN 1 ELSE 0 END)                            AS near_expiry_count,

               COALESCE(SUM(CASE WHEN b.dExpiryDate < CURDATE()
                                      AND b.nQtyAvailable > 0
                                 THEN b.nQtyAvailable * b.nPurchaseRate
                                 ELSE 0 END), 0)                      AS expired_value,

               COALESCE(SUM(CASE WHEN b.dExpiryDate >= CURDATE()
                                      AND b.dExpiryDate <= CURDATE() + INTERVAL 30 DAY
                                      AND b.nQtyAvailable > 0
                                 THEN b.nQtyAvailable * b.nPurchaseRate
                                 ELSE 0 END), 0)                      AS near_expiry_value,

               COALESCE(SUM(b.nQtyAvailable * b.nPurchaseRate), 0)   AS purchase_value,
               COALESCE(SUM(b.nQtyAvailable * b.nMrp), 0)            AS mrp_value

             FROM tbl_batches b
             JOIN tbl_drugs d
               ON d.nId = b.nDrugId
              AND d.nClinicId = b.nClinicId
             WHERE b.nClinicId = ?
               AND b.nStatus  != 3
               AND d.nStatus  != 3"
        );
        $stmt->execute([$this->clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        // Cast all values to correct types so the view never sees NULL
        return [
            'total_skus'        => (int)   ($row['total_skus']        ?? 0),
            'low_stock_count'   => (int)   ($row['low_stock_count']   ?? 0),
            'expired_count'     => (int)   ($row['expired_count']     ?? 0),
            'near_expiry_count' => (int)   ($row['near_expiry_count'] ?? 0),
            'expired_value'     => (float) ($row['expired_value']     ?? 0),
            'near_expiry_value' => (float) ($row['near_expiry_value'] ?? 0),
            'purchase_value'    => (float) ($row['purchase_value']    ?? 0),
            'mrp_value'         => (float) ($row['mrp_value']         ?? 0),
        ];
    }

    // ── Activity log ──────────────────────────────────────────────────────────
    public function getActivityLog(int $limit = 20): array {
        try {
            $stmt = $this->db->prepare(
                "SELECT nId, vModule, vAction, vDescription,
                        vSeverity, vEntityType, nEntityId, dCreatedAt
                   FROM tbl_activity_log
                  WHERE nClinicId = ?
                    AND nStatus != 3
                  ORDER BY dCreatedAt DESC
                  LIMIT ?"
            );
            $stmt->execute([$this->clinicId, $limit]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }

    // ── ERP sync status ───────────────────────────────────────────────────────
    public function getErpSyncStatus(): ?array {
        try {
            $stmt = $this->db->prepare(
                "SELECT nId, vSyncType, nStatus, nRecordsSynced,
                        vErrorMessage, dSyncedAt
                   FROM tbl_erp_sync_log
                  WHERE nClinicId = ?
                  ORDER BY dSyncedAt DESC
                  LIMIT 1"
            );
            $stmt->execute([$this->clinicId]);
            return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (\Exception $e) {
            return null;
        }
    }
}
