<?php
// File: app/Modules/Inventory/InventoryService.php

declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Services\AuditLogService;

/**
 * InventoryService — all inventory business logic.
 * No SQL here. Calls InventoryRepository + StockLedgerModel.
 */
class InventoryService
{
    private InventoryRepository $repo;
    private StockLedgerModel    $ledger;
    private \PDO                $pdo;

    // Adjustment value above this (qty * purchaseRate) requires supervisor approval.
    // Overridden by ClinicSettingsModel::get('adj_approval_threshold') at runtime.
    private const DEFAULT_THRESHOLD = 500.00;

    public function __construct(InventoryRepository $repo, StockLedgerModel $ledger, \PDO $pdo)
    {
        $this->repo   = $repo;
        $this->ledger = $ledger;
        $this->pdo    = $pdo;
    }

    // ── FEFO batch selection (called by BillingService PM-05) ────────────

    /**
     * Select batches for a sale using FEFO order.
     *
     * Returns an array of ['nId', 'nQtyToTake', 'nSellingPrice', 'nGstPct', 'vHsnCode']
     * — potentially multiple rows when qty spans batches.
     *
     * Throws \RuntimeException if total available < $qtyRequired.
     *
     * @param int      $drugId
     * @param int      $clinicId
     * @param float    $qtyRequired
     * @param int|null $overrideBatchId  Pharmacist manually picks a batch
     * @param string   $overrideReason   Required when $overrideBatchId is set
     */
    public function selectBatchForSale(
        int    $drugId,
        int    $clinicId,
        float  $qtyRequired,
        ?int   $overrideBatchId = null,
        string $overrideReason  = ''
    ): array {
        if ($overrideBatchId !== null) {
            $batch = $this->repo->findBatchById($overrideBatchId, $clinicId);
            if (!$batch || (int) $batch['nDrugId'] !== $drugId) {
                throw new \RuntimeException('Override batch not found or does not belong to this drug.');
            }
            if ($batch['dExpiryDate'] < date('Y-m-d')) {
                throw new \RuntimeException('Selected batch is expired and cannot be sold.');
            }
            if ((float) $batch['nQtyAvailable'] < $qtyRequired) {
                throw new \RuntimeException(
                    "Insufficient stock in selected batch. Available: {$batch['nQtyAvailable']}."
                );
            }
            // Log FEFO override via AuditLogService
            AuditLogService::log('FEFO_OVERRIDE', [
                'drug_id'    => $drugId,
                'batch_id'   => $overrideBatchId,
                'reason'     => $overrideReason,
                'clinic_id'  => $clinicId,
                'user_id'    => $_SESSION['user_id'] ?? null,
            ]);

            return [[
                'nId'           => (int) $batch['nId'],
                'nQtyToTake'    => $qtyRequired,
                'nSellingPrice' => (float) $batch['nSellingPrice'],
                'nGstPct'       => (float) $batch['nGstPct'],
                'vHsnCode'      => $batch['vHsnCode'],
            ]];
        }

        // FEFO walk
        $batches   = $this->repo->getBatchesForSale($drugId, $clinicId);
        $remaining = $qtyRequired;
        $result    = [];

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take      = min((float) $batch['nQtyAvailable'], $remaining);
            $result[]  = [
                'nId'           => (int) $batch['nId'],
                'nQtyToTake'    => $take,
                'nSellingPrice' => (float) $batch['nSellingPrice'],
                'nGstPct'       => (float) $batch['nGstPct'],
                'vHsnCode'      => $batch['vHsnCode'],
            ];
            $remaining -= $take;
        }

        if ($remaining > 0) {
            $available = $qtyRequired - $remaining;
            throw new \RuntimeException(
                "Insufficient stock. Required: {$qtyRequired}, available: {$available}."
            );
        }

        return $result;
    }

    // ── Deduct stock (called by BillingService on payment confirmed) ──────

    /**
     * Deduct stock for a sale. Wraps ledger insert + qty update in a transaction.
     * $lines: array of ['nId', 'nQtyToTake'] from selectBatchForSale()
     */
    public function deductStock(array $lines, int $clinicId, int $saleId): void
    {
        $this->pdo->beginTransaction();
        try {
            foreach ($lines as $line) {
                $batchId = (int) $line['nId'];
                $qty     = (float) $line['nQtyToTake'];

                $current = $this->repo->getQtyAvailable($batchId, $clinicId);
                if ($current < $qty) {
                    throw new \RuntimeException(
                        "Stock fell below required qty for batch #{$batchId} during deduction."
                    );
                }

                $this->repo->updateBatchQty($batchId, $clinicId, ['nQtySold' => $qty]);

                $this->ledger->insert(
                    $clinicId, $batchId, (int) $line['nDrugId'] ?? 0,
                    BatchModel::MOVE_SALE,
                    -$qty,
                    $current - $qty,
                    $saleId, 'sale',
                    null, $_SESSION['user_id'] ?? null
                );
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    // ── Receive stock (called by PurchaseService on GRN confirmation) ─────

    public function receiveStock(array $batchData, int $clinicId, int $grnItemId): int
    {
        // PurchaseService already created the tbl_batches row — we just write ledger.
        $batchId = (int) $batchData['nId'];
        $qty     = (float) $batchData['nQtyReceived'];

        $this->ledger->insert(
            $clinicId, $batchId, (int) $batchData['nDrugId'],
            BatchModel::MOVE_PURCHASE,
            $qty, $qty,
            $grnItemId, 'purchase',
            null, $_SESSION['user_id'] ?? null
        );

        return $batchId;
    }

    // ── Stock adjustment ──────────────────────────────────────────────────

    /**
     * Create a stock adjustment. Posts immediately if below threshold,
     * or sets vStatus = 'pending' if supervisor approval is required.
     */
    public function createAdjustment(array $data, int $clinicId): array
    {
        $errors = $this->validateAdjustment($data);
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors, 'adjustmentId' => null];
        }

        $batchId = (int) $data['nBatchId'];
        $batch   = $this->repo->findBatchById($batchId, $clinicId);
        if (!$batch) {
            return ['success' => false, 'errors' => ['Batch not found.'], 'adjustmentId' => null];
        }

        $qtyBefore  = (float) $batch['nQtyAvailable'];
        $qtyDelta   = (float) $data['nQtyAdjusted']; // positive or negative
        $qtyAfter   = max(0.0, $qtyBefore + $qtyDelta);

        // Threshold check: if abs value * purchase rate > threshold, require approval
        $adjValue      = abs($qtyDelta) * (float) $batch['nPurchaseRate'];
        $threshold     = (float) ($data['threshold'] ?? self::DEFAULT_THRESHOLD);
        $needsApproval = $adjValue > $threshold;

        $status = $needsApproval ? BatchModel::ADJ_PENDING : BatchModel::ADJ_APPROVED;

        $adjId = $this->repo->saveAdjustment([
            'nClinicId'       => $clinicId,
            'nBatchId'        => $batchId,
            'nDrugId'         => (int) $batch['nDrugId'],
            'vAdjustmentType' => $data['vAdjustmentType'],
            'nQtyBefore'      => $qtyBefore,
            'nQtyAdjusted'    => $qtyDelta,
            'nQtyAfter'       => $qtyAfter,
            'vReason'         => trim($data['vReason']),
            'vStatus'         => $status,
            'nThresholdFlag'  => $needsApproval ? 1 : 0,
            'nCreatedBy'      => $_SESSION['user_id'] ?? null,
        ]);

        // If auto-approved, post to batch immediately
        if ($status === BatchModel::ADJ_APPROVED) {
            $this->postApprovedAdjustment($adjId, $batchId, $clinicId,
                (int) $batch['nDrugId'], $qtyDelta, $qtyAfter);
        }

        // Narcotic negative adjustment → alert compliance
        if ($qtyDelta < 0 && (int) $batch['nIsNarcotic'] === 1) {
            // NotificationQueue::push handled by calling code / cron
            AuditLogService::log('NARCOTIC_STOCK_REDUCTION', [
                'batch_id'   => $batchId,
                'drug_id'    => $batch['nDrugId'],
                'qty_delta'  => $qtyDelta,
                'clinic_id'  => $clinicId,
                'user_id'    => $_SESSION['user_id'] ?? null,
            ]);
        }

        $warnings = [];
        if ($needsApproval) {
            $warnings[] = 'Adjustment value exceeds threshold — awaiting supervisor approval.';
        }

        return [
            'success'      => true,
            'adjustmentId' => $adjId,
            'status'       => $status,
            'errors'       => [],
            'warnings'     => $warnings,
        ];
    }

    /**
     * Supervisor approves or rejects a pending adjustment.
     */
    public function approveAdjustment(int $adjId, int $clinicId, bool $approve, int $approverId): array
    {
        $adj = $this->repo->findAdjustmentById($adjId, $clinicId);
        if (!$adj || $adj['vStatus'] !== BatchModel::ADJ_PENDING) {
            return ['success' => false, 'errors' => ['Adjustment not found or not pending.']];
        }

        $newStatus = $approve ? BatchModel::ADJ_APPROVED : BatchModel::ADJ_REJECTED;
        $this->repo->approveAdjustment($adjId, $clinicId, $newStatus, $approverId);

        if ($approve) {
            $this->postApprovedAdjustment(
                $adjId,
                (int) $adj['nBatchId'],
                $clinicId,
                (int) $adj['nDrugId'],
                (float) $adj['nQtyAdjusted'],
                (float) $adj['nQtyAfter']
            );
        }

        return ['success' => true, 'errors' => [], 'status' => $newStatus];
    }

    // ── Stock transfer (atomic) ───────────────────────────────────────────

    /**
     * Transfer stock between locations.
     * Wraps everything in a single DB transaction:
     *   1. Save tbl_stock_transfers row
     *   2. Deduct from source batch (TRANSFER_OUT ledger row)
     *   3. Add to destination batch (TRANSFER_IN ledger row)
     * Rolls back entirely on any failure.
     */
    public function transferStock(array $data, int $clinicId): array
    {
        $errors = $this->validateTransfer($data);
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors, 'transferId' => null];
        }

        $batchId = (int) $data['nBatchId'];
        $qty     = (float) $data['nQtyTransferred'];
        $current = $this->repo->getQtyAvailable($batchId, $clinicId);

        if ($current < $qty) {
            return [
                'success'          => false,
                'errors'           => ["Insufficient stock. Available: {$current}."],
                'current_available' => $current,
                'transferId'       => null,
            ];
        }

        $this->pdo->beginTransaction();
        try {
            $batch = $this->repo->findBatchById($batchId, $clinicId);

            $transferId = $this->repo->saveTransfer([
                'nClinicId'       => $clinicId,
                'nBatchId'        => $batchId,
                'nDrugId'         => (int) $batch['nDrugId'],
                'vFromLocation'   => trim($data['vFromLocation']),
                'vToLocation'     => trim($data['vToLocation']),
                'nQtyTransferred' => $qty,
                'vStatus'         => 'completed',
                'vNotes'          => $data['vNotes'] ?? null,
                'nCreatedBy'      => $_SESSION['user_id'] ?? null,
            ]);

            // Source: deduct
            $this->repo->updateBatchQty($batchId, $clinicId, ['nQtySold' => $qty]);
            $this->ledger->insert(
                $clinicId, $batchId, (int) $batch['nDrugId'],
                BatchModel::MOVE_TRANSFER_OUT, -$qty, $current - $qty,
                $transferId, 'transfer', $data['vNotes'] ?? null, $_SESSION['user_id'] ?? null
            );

            // Destination: add to same batch (location change only — same nClinicId)
            // For multi-branch (PM-14) this would target a different nClinicId row.
            $this->repo->updateBatchQty($batchId, $clinicId, ['nQtyReturned' => $qty]);
            $this->ledger->insert(
                $clinicId, $batchId, (int) $batch['nDrugId'],
                BatchModel::MOVE_TRANSFER_IN, $qty, $current,
                $transferId, 'transfer', $data['vNotes'] ?? null, $_SESSION['user_id'] ?? null
            );

            $this->pdo->commit();

            return ['success' => true, 'transferId' => $transferId, 'errors' => []];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            return ['success' => false, 'errors' => [$e->getMessage()], 'transferId' => null];
        }
    }

    // ── Private helpers ───────────────────────────────────────────────────

    private function postApprovedAdjustment(
        int   $adjId,
        int   $batchId,
        int   $clinicId,
        int   $drugId,
        float $qtyDelta,
        float $qtyAfter
    ): void {
        $this->repo->updateBatchQty($batchId, $clinicId, ['nQtyAdjusted' => -$qtyDelta]);
        $this->ledger->insert(
            $clinicId, $batchId, $drugId,
            BatchModel::MOVE_ADJUSTMENT,
            $qtyDelta, $qtyAfter,
            $adjId, 'adjustment',
            null, $_SESSION['user_id'] ?? null
        );
    }

    private function validateAdjustment(array $data): array
    {
        $errors = [];
        if (empty($data['nBatchId']))        $errors[] = 'Batch is required.';
        if (empty($data['vAdjustmentType'])) $errors[] = 'Adjustment type is required.';
        if (!isset($data['nQtyAdjusted']) || $data['nQtyAdjusted'] == 0) {
            $errors[] = 'Quantity adjusted cannot be zero.';
        }
        if (empty(trim($data['vReason'] ?? ''))) {
            $errors[] = 'Reason is required.';
        }
        return $errors;
    }

    private function validateTransfer(array $data): array
    {
        $errors = [];
        if (empty($data['nBatchId']))         $errors[] = 'Batch is required.';
        if (empty($data['vFromLocation']))    $errors[] = 'Source location is required.';
        if (empty($data['vToLocation']))      $errors[] = 'Destination location is required.';
        if ($data['vFromLocation'] === $data['vToLocation']) {
            $errors[] = 'Source and destination locations must be different.';
        }
        if (empty($data['nQtyTransferred']) || (float) $data['nQtyTransferred'] <= 0) {
            $errors[] = 'Transfer quantity must be greater than zero.';
        }
        return $errors;
    }
}
