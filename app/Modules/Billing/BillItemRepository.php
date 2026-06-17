<?php
// File: app/Modules/Billing/BillItemRepository.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Repository;

class BillItemRepository extends Repository
{
    /**
     * Add a line item to a bill.
     * Returns the new item ID.
     */
    public function addItem(int $nBillId, array $data): int
    {
        return $this->insert(
            "INSERT INTO tbl_bill_items
                (nTenantId, nBillId, nDrugId, nBatchId,
                 vDrugName, vBatchNumber, dExpiryDate,
                 nQty, nMrp, nSellingPrice, nDiscountPct, nDiscountAmount,
                 nGstPct, nGstAmount, nLineTotal, nStatus)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $this->tenantId,
                $nBillId,
                $data['nDrugId'],
                $data['nBatchId'],
                $data['vDrugName'],
                $data['vBatchNumber'],
                $data['dExpiryDate'],
                $data['nQty'],
                $data['nMrp'],
                $data['nSellingPrice'],
                $data['nDiscountPct'] ?? 0,
                $data['nDiscountAmount'] ?? 0,
                $data['nGstPct'] ?? 0,
                $data['nGstAmount'] ?? 0,
                $data['nLineTotal'] ?? 0,
                1,
            ]
        );
    }

    /**
     * Get all items for a bill.
     *
     * @param int $nBillId Bill ID
     * @return array Array of items
     */
    public function getItems(int $nBillId): array
    {
        return $this->fetchAll(
            "SELECT nId, nBillId, nDrugId, nBatchId,
                    vDrugName, vBatchNumber, dExpiryDate,
                    nQty, nMrp, nSellingPrice, nDiscountPct, nDiscountAmount,
                    nGstPct, nGstAmount, nLineTotal, nStatus
             FROM   tbl_bill_items
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3
             ORDER  BY nId ASC",
            [$nBillId, $this->tenantId]
        );
    }

    /**
     * Get a single item by ID.
     *
     * @param int $nId Item ID
     * @return array|null
     */
    public function getItemById(int $nId): ?array
    {
        return $this->fetchOne(
            "SELECT nId, nBillId, nDrugId, nBatchId,
                    vDrugName, vBatchNumber, dExpiryDate,
                    nQty, nMrp, nSellingPrice, nDiscountPct, nDiscountAmount,
                    nGstPct, nGstAmount, nLineTotal, nStatus
             FROM   tbl_bill_items
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [$nId, $this->tenantId]
        );
    }

    /**
     * Update a bill item (qty, price, discounts, GST, totals).
     *
     * @param int $nId Item ID
     * @param array $data Fields to update
     * @return int Number of affected rows
     */
    public function updateItem(int $nId, array $data): int
    {
        $updates = [];
        $bindings = [];

        if (isset($data['nQty'])) {
            $updates[] = 'nQty = ?';
            $bindings[] = $data['nQty'];
        }
        if (isset($data['nSellingPrice'])) {
            $updates[] = 'nSellingPrice = ?';
            $bindings[] = $data['nSellingPrice'];
        }
        if (isset($data['nDiscountPct'])) {
            $updates[] = 'nDiscountPct = ?';
            $bindings[] = $data['nDiscountPct'];
        }
        if (isset($data['nDiscountAmount'])) {
            $updates[] = 'nDiscountAmount = ?';
            $bindings[] = $data['nDiscountAmount'];
        }
        if (isset($data['nGstPct'])) {
            $updates[] = 'nGstPct = ?';
            $bindings[] = $data['nGstPct'];
        }
        if (isset($data['nGstAmount'])) {
            $updates[] = 'nGstAmount = ?';
            $bindings[] = $data['nGstAmount'];
        }
        if (isset($data['nLineTotal'])) {
            $updates[] = 'nLineTotal = ?';
            $bindings[] = $data['nLineTotal'];
        }

        if (empty($updates)) {
            return 0;
        }

        $updateSql = implode(', ', $updates);
        $bindings[] = $nId;
        $bindings[] = $this->tenantId;

        return $this->update(
            "UPDATE tbl_bill_items
             SET    {$updateSql}
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            $bindings
        );
    }

    /**
     * Soft delete a bill item (set nStatus = 3).
     *
     * @param int $nId Item ID
     * @return int Number of affected rows
     */
    public function deleteItem(int $nId): int
    {
        return $this->update(
            "UPDATE tbl_bill_items
             SET    nStatus = 3
             WHERE  nId = ? AND nTenantId = ? AND nStatus != 3",
            [$nId, $this->tenantId]
        );
    }

    /**
     * Get all items for a specific batch (for inventory deduction checks).
     *
     * @param int $nBatchId Batch ID
     * @return array Array of items
     */
    public function getItemsByBatch(int $nBatchId): array
    {
        return $this->fetchAll(
            "SELECT nId, nBillId, nDrugId, nQty
             FROM   tbl_bill_items
             WHERE  nBatchId = ? AND nTenantId = ? AND nStatus != 3",
            [$nBatchId, $this->tenantId]
        );
    }

    /**
     * Get items with expired batches across all bills (for delivery rejection).
     *
     * @return array Array of items with expired batches
     */
    public function getItemsWithExpiredBatches(): array
    {
        return $this->fetchAll(
            "SELECT bi.nId, bi.nBillId, bi.nDrugId, bi.dExpiryDate
             FROM   tbl_bill_items bi
             WHERE  bi.nTenantId = ? AND bi.nStatus != 3
               AND  bi.dExpiryDate < CURDATE()",
            [$this->tenantId]
        );
    }

    /**
     * Calculate total quantity for a bill.
     *
     * @param int $nBillId Bill ID
     * @return int Total items count
     */
    public function getItemsCount(int $nBillId): int
    {
        $row = $this->fetchOne(
            "SELECT COUNT(*) AS cnt FROM tbl_bill_items
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nBillId, $this->tenantId]
        );
        return (int) ($row['cnt'] ?? 0);
    }

    /**
     * Get total line amount for a bill (sum of all line totals).
     *
     * @param int $nBillId Bill ID
     * @return float Total line amount
     */
    public function getTotalLineAmount(int $nBillId): float
    {
        $row = $this->fetchOne(
            "SELECT COALESCE(SUM(nLineTotal), 0) AS total
             FROM   tbl_bill_items
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus != 3",
            [$nBillId, $this->tenantId]
        );
        return (float) ($row['total'] ?? 0);
    }
    /**
     * Soft-delete all items for a bill (nStatus = 3).
     * Called by resyncItems before re-inserting fresh cart items.
     */
    public function softDeleteByBill(int $nBillId): void
    {
        $this->update(
            "UPDATE tbl_bill_items SET nStatus = 3
             WHERE  nBillId = ? AND nTenantId = ?",
            [$nBillId, $this->tenantId]
        );
    }

    /**
     * Get items with current stock qty (LEFT JOIN tbl_batches).
     * Returns nStockQty so POS can enforce stock limits on retrieved bills.
     */
    public function getItemsWithStock(int $nBillId): array
    {
        $clinicId = (int)($_SESSION['clinic_id'] ?? $_SESSION['tenant_id'] ?? 1);
        return $this->fetchAll(
            "SELECT bi.nId, bi.nBillId, bi.nDrugId, bi.nBatchId,
                    bi.vDrugName, bi.vBatchNumber, bi.dExpiryDate,
                    bi.nQty, bi.nMrp, bi.nSellingPrice, bi.nDiscountPct,
                    bi.nDiscountAmount, bi.nGstPct, bi.nGstAmount,
                    bi.nLineTotal, bi.nStatus,
                    COALESCE(b.nQtyAvailable, 0) AS nStockQty
             FROM   tbl_bill_items bi
             LEFT   JOIN tbl_batches b
                    ON  b.nId       = bi.nBatchId
                    AND b.nClinicId = ?
                    AND b.nStatus   = 1
             WHERE  bi.nBillId = ? AND bi.nTenantId = ? AND bi.nStatus != 3
             ORDER  BY bi.nId ASC",
            [$clinicId, $nBillId, $this->tenantId]
        );
    }


}