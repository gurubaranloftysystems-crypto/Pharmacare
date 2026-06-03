<?php
// File: app/Modules/Inventory/StockLedgerModel.php

declare(strict_types=1);

namespace App\Modules\Inventory;

use PDO;

/**
 * StockLedgerModel — INSERT-only audit trail.
 * Never UPDATE or DELETE rows.
 * Called by InventoryService for every stock movement.
 */
class StockLedgerModel
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Record one stock movement. Always call inside the caller's DB transaction.
     *
     * @param int    $clinicId
     * @param int    $batchId
     * @param int    $drugId
     * @param string $movementType  BatchModel::MOVE_* constant
     * @param float  $qtyChange     Positive = in, Negative = out
     * @param float  $qtyAfter      Snapshot of nQtyAvailable after the movement
     * @param int|null $referenceId ID of source record (sale, adjustment, transfer…)
     * @param string|null $refType  'sale'|'purchase'|'adjustment'|'transfer'
     * @param string|null $notes    Override reason or free-text note
     * @param int|null $createdBy   tbl_users.nId
     */
    public function insert(
        int     $clinicId,
        int     $batchId,
        int     $drugId,
        string  $movementType,
        float   $qtyChange,
        float   $qtyAfter,
        ?int    $referenceId  = null,
        ?string $refType      = null,
        ?string $notes        = null,
        ?int    $createdBy    = null
    ): int {
        $sql = '
            INSERT INTO tbl_stock_ledger
                (nClinicId, nBatchId, nDrugId, vMovementType,
                 nQtyChange, nQtyAfter, nReferenceId, vReferenceType, vNotes, nCreatedBy)
            VALUES
                (:nClinicId, :nBatchId, :nDrugId, :vMovementType,
                 :nQtyChange, :nQtyAfter, :nReferenceId, :vReferenceType, :vNotes, :nCreatedBy)
        ';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':nClinicId'      => $clinicId,
            ':nBatchId'       => $batchId,
            ':nDrugId'        => $drugId,
            ':vMovementType'  => $movementType,
            ':nQtyChange'     => $qtyChange,
            ':nQtyAfter'      => $qtyAfter,
            ':nReferenceId'   => $referenceId,
            ':vReferenceType' => $refType,
            ':vNotes'         => $notes,
            ':nCreatedBy'     => $createdBy,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Fetch movement history for a batch (most recent first).
     */
    public function forBatch(int $batchId, int $clinicId, int $limit = 50): array
    {
        $stmt = $this->pdo->prepare('
            SELECT l.*, u.vName AS vUserName
            FROM   tbl_stock_ledger l
            LEFT   JOIN tbl_users u ON u.nId = l.nCreatedBy
            WHERE  l.nBatchId = ? AND l.nClinicId = ?
            ORDER  BY l.dCreatedAt DESC
            LIMIT  ?
        ');
        $stmt->execute([$batchId, $clinicId, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}