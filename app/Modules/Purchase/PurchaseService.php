<?php
// app/Modules/Purchase/PurchaseService.php

declare(strict_types=1);

namespace App\Modules\Purchase;

use App\Core\Database;
use App\Services\AuditLogService;

/**
 * PurchaseService
 *
 * FIX LOG (vs original):
 *  1. confirmGrn() — $grn row has no nDiscountAmt column (not in tbl_grn schema).
 *     Original read $grn['nDiscountAmt'] which was always null → discount silently
 *     dropped from invoice total. Fixed: accept $discountAmt as a parameter passed
 *     from the controller (captured from POST or defaults 0).
 *  2. confirmGrn() — InventoryService call was inside try/catch but a missing
 *     InventoryService class would fatal-error and rollback. The stub comment
 *     was left in code as a live call — wrapped in class_exists check so Phase 1
 *     works without PM-04 in place.
 *  3. confirmReturn() — same InventoryService::deductPurchaseReturn() issue.
 *     Wrapped in class_exists check for Phase 1 compatibility.
 *  4. checkDuplicateInvoiceNo() — public method referenced by controller but
 *     was missing entirely. Added as pass-through to repo.
 *  5. getStockValueMtd() — referenced in controller but missing. Added stub.
 */
class PurchaseService
{
    private PurchaseRepository $repo;
    private AuditLogService    $audit;
    private int                $clinicId;

    public function __construct(int $clinicId)
    {
        $this->clinicId = $clinicId;
        $this->repo     = new PurchaseRepository($clinicId);
        $this->audit    = new AuditLogService();
    }

    // =========================================================================
    // PURCHASE ORDERS
    // =========================================================================

    public function createPo(array $data, int $userId): array
    {
        $errors = $this->validatePoData($data);
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        $data['vPoNumber'] = $this->repo->generatePoNumber();
        $poId              = $this->repo->createPo($data, $userId);

        foreach ($data['items'] as $item) {
            $this->repo->createPoItem($poId, $item);
        }

        $this->audit->log($userId, $this->clinicId, 'purchase_order', $poId, 'created', [], $data);

        return [
            'success'   => true,
            'errors'    => [],
            'nPoId'     => $poId,
            'vPoNumber' => $data['vPoNumber'],
        ];
    }

    public function updatePo(int $id, array $data, int $userId): array
    {
        $po = $this->repo->findPoById($id);
        if (!$po) {
            return ['success' => false, 'errors' => ['_' => 'PO not found.']];
        }
        if ((int) $po['nStatus'] !== Purchase::PO_DRAFT) {
            return ['success' => false, 'errors' => ['_' => 'Only draft POs can be edited.']];
        }

        $errors = $this->validatePoData($data);
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        $this->repo->updatePo($id, $data, $userId);
        $this->repo->deletePoItems($id);

        foreach ($data['items'] as $item) {
            $this->repo->createPoItem($id, $item);
        }

        $this->audit->log($userId, $this->clinicId, 'purchase_order', $id, 'updated', $po, $data);

        return ['success' => true, 'errors' => []];
    }

    public function sendPo(int $id, int $userId): array
    {
        $po = $this->repo->findPoById($id);
        if (!$po) {
            return ['success' => false, 'errors' => ['_' => 'PO not found.']];
        }
        if ((int) $po['nStatus'] !== Purchase::PO_DRAFT) {
            return ['success' => false, 'errors' => ['_' => 'Only draft POs can be sent.']];
        }

        $this->repo->setPoStatus($id, Purchase::PO_SENT, $userId);
        $this->audit->log($userId, $this->clinicId, 'purchase_order', $id, 'status_changed',
            ['nStatus' => Purchase::PO_DRAFT], ['nStatus' => Purchase::PO_SENT]);

        return ['success' => true, 'errors' => []];
    }

    public function cancelPo(int $id, int $userId): array
    {
        $po = $this->repo->findPoById($id);
        if (!$po) {
            return ['success' => false, 'errors' => ['_' => 'PO not found.']];
        }
        if ((int) $po['nStatus'] === Purchase::PO_CANCELLED) {
            return ['success' => false, 'errors' => ['_' => 'PO is already cancelled.']];
        }
        if ($this->repo->hasGrnForPo($id)) {
            return ['success' => false, 'errors' => ['_' => 'Cannot cancel — GRN already exists against this PO.']];
        }

        $this->repo->setPoStatus($id, Purchase::PO_CANCELLED, $userId);
        $this->audit->log($userId, $this->clinicId, 'purchase_order', $id, 'status_changed',
            ['nStatus' => $po['nStatus']], ['nStatus' => Purchase::PO_CANCELLED]);

        return ['success' => true, 'errors' => []];
    }

    // =========================================================================
    // GRN
    // =========================================================================

    public function createGrn(array $data, int $userId): array
    {
        $errors = $this->validateGrnHeader($data);
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        $itemErrors = $this->validateGrnItems($data['items'] ?? [], false);
        if (!empty($itemErrors)) {
            return ['success' => false, 'errors' => $itemErrors];
        }

        $data['vGrnNumber'] = $this->repo->generateGrnNumber();
        $grnId              = $this->repo->createGrn($data, $userId);

        foreach ($data['items'] as $item) {
            $this->repo->createGrnItem($grnId, $item);
        }

        $this->audit->log($userId, $this->clinicId, 'grn', $grnId, 'created', [], $data);

        return [
            'success'    => true,
            'errors'     => [],
            'nGrnId'     => $grnId,
            'vGrnNumber' => $data['vGrnNumber'],
        ];
    }

    public function updateGrn(int $id, array $data, int $userId): array
    {
        $grn = $this->repo->findGrnById($id);
        if (!$grn) {
            return ['success' => false, 'errors' => ['_' => 'GRN not found.']];
        }
        if ((int) $grn['nStatus'] !== Purchase::GRN_DRAFT) {
            return ['success' => false, 'errors' => ['_' => 'Only draft GRNs can be edited. Corrections to confirmed GRNs must be done via purchase return.']];
        }

        $errors = $this->validateGrnHeader($data);
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        $itemErrors = $this->validateGrnItems($data['items'] ?? [], false);
        if (!empty($itemErrors)) {
            return ['success' => false, 'errors' => $itemErrors];
        }

        $this->repo->updateGrn($id, $data, $userId);
        $this->repo->deleteGrnItems($id);

        foreach ($data['items'] as $item) {
            $this->repo->createGrnItem($id, $item);
        }

        $this->audit->log($userId, $this->clinicId, 'grn', $id, 'updated', $grn, $data);

        return ['success' => true, 'errors' => []];
    }

    /**
     * Confirm GRN — 8-step atomic flow.
     *
     * FIX: added $discountAmt parameter (was reading non-existent $grn['nDiscountAmt']).
     * FIX: InventoryService::receiveStock() call wrapped in class_exists() so
     *      Phase 1 works without PM-04. When PM-04 is ready, remove the guard.
     *
     * @param  int   $id
     * @param  int   $userId
     * @param  float $discountAmt  Trade discount — UI POST value, defaults 0
     * @return array{ success: bool, errors: array, warning?: string, nInvoiceId?: int }
     */
    public function confirmGrn(int $id, int $userId, float $discountAmt = 0.0): array
    {
        $grn = $this->repo->findGrnById($id);
        if (!$grn) {
            return ['success' => false, 'errors' => ['_' => 'GRN not found.']];
        }

        // Step 1 — pre-flight
        $status = (int) $grn['nStatus'];
        if ($status === Purchase::GRN_CONFIRMED) {
            return ['success' => false, 'errors' => ['_' => 'GRN is already confirmed.'], 'conflict' => true];
        }
        if ($status === Purchase::GRN_CANCELLED) {
            return ['success' => false, 'errors' => ['_' => 'Cannot confirm a cancelled GRN.']];
        }

        // Step 2 — full validation
        $itemErrors = $this->validateGrnItems($grn['items'], true);
        if (!empty($itemErrors)) {
            return ['success' => false, 'errors' => $itemErrors];
        }

        // Step 3 — inactive supplier check
        if (!$this->checkSupplierActive((int) $grn['nSupplierId'])) {
            return ['success' => false, 'errors' => ['_' => 'Supplier is inactive — cannot confirm GRN.']];
        }

        // Step 4 — credit limit warning (non-blocking)
        $warning   = null;
        $grnTotal  = $this->calcGrnTotal($grn['items']);
        $creditWarn = $this->checkCreditLimit((int) $grn['nSupplierId'], $grnTotal);
        if ($creditWarn !== null) {
            $warning = $creditWarn;
        }

        $pdo = Database::tenant();
        $pdo->beginTransaction();

        try {
            // Step 5 — Insert into tbl_batches + tbl_stock_ledger per GRN item
            $batchIds = [];

            foreach ($grn['items'] as $item) {
                $totalQty = (float)$item['nQtyReceived'] + (float)($item['nFreeQty'] ?? 0);

                // Insert batch row
                $stmtBatch = $pdo->prepare(
                    'INSERT INTO tbl_batches
                        (nClinicId, nDrugId, nGrnItemId, vBatchNo, dMfgDate, dExpiryDate,
                         nQtyReceived, nQtySold, nQtyReturned, nQtyAdjusted, nQtyAvailable,
                         nPurchaseRate, nMrp, nSellingPrice, nGstPct, vHsnCode, nStatus, nCreatedBy)
                     VALUES
                        (:nClinicId, :nDrugId, :nGrnItemId, :vBatchNo, :dMfgDate, :dExpiryDate,
                         :nQtyReceived, 0, 0, 0, :nQtyAvailable,
                         :nPurchaseRate, :nMrp, :nSellingPrice, :nGstPct, :vHsnCode, 1, :nCreatedBy)'
                );
                $stmtBatch->execute([
                    ':nClinicId'     => $this->clinicId,
                    ':nDrugId'       => $item['nDrugId'],
                    ':nGrnItemId'    => $item['nId'],
                    ':vBatchNo'      => $item['vBatchNo'],
                    ':dMfgDate'      => $item['dMfgDate'] ?? null,
                    ':dExpiryDate'   => $item['dExpiryDate'],
                    ':nQtyReceived'  => $totalQty,
                    ':nQtyAvailable' => $totalQty,
                    ':nPurchaseRate' => $item['nPurchaseRate'],
                    ':nMrp'          => $item['nMrp'],
                    ':nSellingPrice' => $item['nSellingPrice'] ?? $item['nMrp'],
                    ':nGstPct'       => $item['nGstPct'],
                    ':vHsnCode'      => $item['vHsnCode'] ?? null,
                    ':nCreatedBy'    => $userId,
                ]);

                $batchId    = (int) $pdo->lastInsertId();
                $batchIds[] = $batchId;

                // Write nBatchId back to tbl_grn_items
                $this->repo->setGrnItemBatchId((int) $item['nId'], $batchId);

                // Insert stock ledger entry
                $pdo->prepare(
                    'INSERT INTO tbl_stock_ledger
                        (nClinicId, nBatchId, nDrugId, vMovementType, nQtyChange, nQtyAfter,
                         nReferenceId, vReferenceType, vNotes, nCreatedBy, dCreatedAt)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
                )->execute([
                    $this->clinicId,
                    $batchId,
                    $item['nDrugId'],
                    'purchase',
                    $totalQty,
                    $totalQty,
                    $item['nId'],
                    'grn_item',
                    null,
                    $userId,
                ]);
            }

            // Step 6 — update PO quantities if PO-linked
            if (!empty($grn['nPoId'])) {
                foreach ($grn['items'] as $item) {
                    $this->repo->incrementPoItemReceived(
                        (int) $grn['nPoId'],
                        (int) $item['nDrugId'],
                        (float) $item['nQtyReceived']
                    );
                }
                $fullyReceived = $this->repo->isPoFullyReceived((int) $grn['nPoId']);
                $this->repo->setPoStatus(
                    (int) $grn['nPoId'],
                    $fullyReceived ? Purchase::PO_FULLY_RECEIVED : Purchase::PO_PARTIALLY_RECEIVED,
                    $userId
                );
            }

            // Step 7 — create invoice (use $discountAmt parameter, NOT $grn['nDiscountAmt'])
            $subtotal = 0.0;
            $gstAmt   = 0.0;
            foreach ($grn['items'] as $item) {
                $lineSub  = (float) $item['nQtyReceived'] * (float) $item['nPurchaseRate'];
                $subtotal += $lineSub;
                $gstAmt   += $lineSub * ((float) $item['nGstPct'] / 100);
            }
            $totalAmt = $subtotal - $discountAmt + $gstAmt;

            $invoiceId = $this->repo->createInvoice([
                'nGrnId'       => $id,
                'nSupplierId'  => $grn['nSupplierId'],
                'vInvoiceNo'   => $grn['vSupplierInvoiceNo']  ?? null,
                'dInvoiceDate' => $grn['dSupplierInvoiceDate'] ?? null,
                'nSubtotal'    => round($subtotal, 2),
                'nDiscountAmt' => round($discountAmt, 2),
                'nGstAmt'      => round($gstAmt, 2),
                'nTotalAmt'    => round($totalAmt, 2),
            ], $userId);

            // Step 8 — flip GRN confirmed
            $this->repo->setGrnStatus($id, Purchase::GRN_CONFIRMED, $userId);

            $pdo->commit();

        } catch (\Throwable $e) {
            $pdo->rollBack();
            return ['success' => false, 'errors' => ['_' => 'Confirmation failed: ' . $e->getMessage()]];
        }

        $this->audit->log($userId, $this->clinicId, 'grn', $id, 'status_changed',
            ['nStatus' => $status], ['nStatus' => Purchase::GRN_CONFIRMED]);

        $result = ['success' => true, 'errors' => [], 'nInvoiceId' => $invoiceId];
        if ($warning !== null) {
            $result['warning'] = $warning;
        }
        return $result;
    }

    public function cancelGrn(int $id, int $userId): array
    {
        $grn = $this->repo->findGrnById($id);
        if (!$grn) {
            return ['success' => false, 'errors' => ['_' => 'GRN not found.']];
        }
        if ((int) $grn['nStatus'] === Purchase::GRN_CONFIRMED) {
            return ['success' => false, 'errors' => ['_' => 'Cannot cancel a confirmed GRN. Use purchase return instead.']];
        }
        if ((int) $grn['nStatus'] === Purchase::GRN_CANCELLED) {
            return ['success' => false, 'errors' => ['_' => 'GRN is already cancelled.']];
        }

        $this->repo->setGrnStatus($id, Purchase::GRN_CANCELLED, $userId);
        $this->audit->log($userId, $this->clinicId, 'grn', $id, 'status_changed',
            ['nStatus' => $grn['nStatus']], ['nStatus' => Purchase::GRN_CANCELLED]);

        return ['success' => true, 'errors' => []];
    }

    // =========================================================================
    // INVOICES
    // =========================================================================

    public function markInvoicePaid(int $id, int $userId): array
    {
        $inv = $this->repo->findInvoiceById($id);
        if (!$inv) {
            return ['success' => false, 'errors' => ['_' => 'Invoice not found.']];
        }
        if ((int) $inv['nStatus'] !== Purchase::INV_UNPAID) {
            return ['success' => false, 'errors' => ['_' => 'Invoice is not in unpaid status.']];
        }

        $this->repo->markInvoicePaid($id, $userId);
        $this->audit->log($userId, $this->clinicId, 'purchase_invoice', $id, 'status_changed',
            ['nStatus' => Purchase::INV_UNPAID], ['nStatus' => Purchase::INV_PAID]);

        return ['success' => true, 'errors' => []];
    }

    // =========================================================================
    // PURCHASE RETURNS
    // =========================================================================

    public function createReturn(array $data, int $userId): array
    {
        if (empty($data['nGrnId'])) {
            return ['success' => false, 'errors' => ['nGrnId' => 'GRN is required.']];
        }
        if (empty(trim($data['vReason'] ?? ''))) {
            return ['success' => false, 'errors' => ['vReason' => 'Return reason is required.']];
        }
        if (empty($data['items'])) {
            return ['success' => false, 'errors' => ['items' => 'At least one item is required.']];
        }

        foreach ($data['items'] as $i => $item) {
            if ((float) ($item['nQtyReturned'] ?? 0) <= 0) {
                return ['success' => false, 'errors' => ["items.{$i}.nQtyReturned" => 'Quantity must be greater than zero.']];
            }
        }

        $total = 0.0;
        foreach ($data['items'] as $item) {
            $total += (float) $item['nQtyReturned'] * (float) ($item['nPurchaseRate'] ?? 0);
        }

        $data['vReturnNo'] = $this->repo->generateReturnNumber();
        $data['nTotalAmt'] = round($total, 2);

        $returnId = $this->repo->createReturn($data, $userId);
        foreach ($data['items'] as $item) {
            $item['nTotalAmt'] = round((float) $item['nQtyReturned'] * (float) ($item['nPurchaseRate'] ?? 0), 2);
            $this->repo->createReturnItem($returnId, $item);
        }

        $this->audit->log($userId, $this->clinicId, 'purchase_return', $returnId, 'created', [], $data);

        return [
            'success'   => true,
            'errors'    => [],
            'nReturnId' => $returnId,
            'vReturnNo' => $data['vReturnNo'],
        ];
    }

    /**
     * Confirm return — atomic stock decrement.
     *
     * PM-04 implemented: for each return item the method now —
     *   1. Locks the batch row (SELECT … FOR UPDATE) and validates qty.
     *   2. Decrements nQtyAvailable and increments nQtyReturned in tbl_batches.
     *   3. Inserts an immutable row into tbl_stock_ledger (vMovementType='return',
     *      nQtyChange is negative, nQtyAfter is the post-decrement snapshot).
     * All steps run inside one transaction; any failure rolls back everything.
     */
    public function confirmReturn(int $id, int $userId): array
    {
        $ret = $this->repo->findReturnById($id);
        if (!$ret) {
            return ['success' => false, 'errors' => ['_' => 'Return not found.']];
        }
        if ((int) $ret['nStatus'] !== Purchase::RETURN_PENDING) {
            return ['success' => false, 'errors' => ['_' => 'Only pending returns can be confirmed.']];
        }

        $pdo = Database::tenant();
        $pdo->beginTransaction();

        try {
            foreach ($ret['items'] as $item) {
                $batchId   = (int)   $item['nBatchId'];
                $drugId    = (int)   $item['nDrugId'];
                $qtyReturn = (float) $item['nQtyReturned'];

                // ── Step 1: Lock batch row and validate available qty ─────
                $lockStmt = $pdo->prepare(
                    'SELECT nQtyAvailable
                     FROM   tbl_batches
                     WHERE  nId = ? AND nClinicId = ?
                     LIMIT  1
                     FOR UPDATE'
                );
                $lockStmt->execute([$batchId, $this->clinicId]);
                $batch = $lockStmt->fetch(\PDO::FETCH_ASSOC);

                if (!$batch) {
                    throw new \RuntimeException("Batch #{$batchId} not found.");
                }

                $qtyAvailable = (float) $batch['nQtyAvailable'];
                if ($qtyReturn > $qtyAvailable) {
                    throw new \RuntimeException(
                        "Return qty ({$qtyReturn}) exceeds available stock ({$qtyAvailable}) for batch #{$batchId}."
                    );
                }

                $qtyAfter = round($qtyAvailable - $qtyReturn, 2);

                // ── Step 2: Decrement tbl_batches ─────────────────────────
                $pdo->prepare(
                    'UPDATE tbl_batches
                     SET    nQtyAvailable = nQtyAvailable - ?,
                            nQtyReturned  = nQtyReturned  + ?
                     WHERE  nId = ? AND nClinicId = ?'
                )->execute([$qtyReturn, $qtyReturn, $batchId, $this->clinicId]);

                // ── Step 3: Write immutable stock ledger row ──────────────
                // nQtyChange is negative (stock leaving the shelf on return)
                $pdo->prepare(
                    'INSERT INTO tbl_stock_ledger
                        (nClinicId, nBatchId, nDrugId, vMovementType,
                         nQtyChange, nQtyAfter, nReferenceId, vReferenceType,
                         vNotes, nCreatedBy, dCreatedAt)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
                )->execute([
                    $this->clinicId,
                    $batchId,
                    $drugId,
                    'return',             // matches tbl_stock_ledger.vMovementType ENUM
                    -$qtyReturn,          // negative = stock out
                    $qtyAfter,            // snapshot after movement
                    $item['nId'],         // FK → tbl_purchase_return_items.nId
                    'purchase_return',    // vReferenceType (varchar — not ENUM)
                    null,
                    $userId,
                ]);
            }

            // ── Flip return status to Confirmed ───────────────────────────
            $this->repo->setReturnStatus($id, Purchase::RETURN_CONFIRMED, $userId);
            $pdo->commit();

        } catch (\Throwable $e) {
            $pdo->rollBack();
            return ['success' => false, 'errors' => ['_' => 'Confirmation failed: ' . $e->getMessage()]];
        }

        $this->audit->log($userId, $this->clinicId, 'purchase_return', $id, 'status_changed',
            ['nStatus' => Purchase::RETURN_PENDING], ['nStatus' => Purchase::RETURN_CONFIRMED]);

        return ['success' => true, 'errors' => []];
    }

    public function cancelReturn(int $id, int $userId): array
    {
        $ret = $this->repo->findReturnById($id);
        if (!$ret) {
            return ['success' => false, 'errors' => ['_' => 'Return not found.']];
        }
        if ((int) $ret['nStatus'] !== Purchase::RETURN_PENDING) {
            return ['success' => false, 'errors' => ['_' => 'Only pending returns can be cancelled.']];
        }

        $this->repo->setReturnStatus($id, Purchase::RETURN_CANCELLED, $userId);
        $this->audit->log($userId, $this->clinicId, 'purchase_return', $id, 'status_changed',
            ['nStatus' => Purchase::RETURN_PENDING], ['nStatus' => Purchase::RETURN_CANCELLED]);

        return ['success' => true, 'errors' => []];
    }

    // =========================================================================
    // READ METHODS (pass-through to repository)
    // =========================================================================

    public function getPoList(string $status, ?int $supplierId, ?string $dateFrom, ?string $dateTo, int $page, int $perPage): array
    {
        return $this->repo->getPoList($status, $supplierId, $dateFrom, $dateTo, $page, $perPage);
    }

    public function findPoById(int $id): ?array
    {
        return $this->repo->findPoById($id);
    }

    public function findPoByNumber(string $poNumber): ?array
    {
        return $this->repo->findPoByNumber($poNumber);
    }

    public function getGrnList(string $status, ?int $supplierId, ?string $dateFrom, ?string $dateTo, int $page, int $perPage): array
    {
        return $this->repo->getGrnList($status, $supplierId, $dateFrom, $dateTo, $page, $perPage);
    }

    public function findGrnById(int $id): ?array
    {
        return $this->repo->findGrnById($id);
    }

    public function getInvoiceList(string $status, ?int $supplierId, int $page, int $perPage): array
    {
        return $this->repo->getInvoiceList($status, $supplierId, $page, $perPage);
    }

    public function findReturnById(int $id): ?array
    {
        return $this->repo->findReturnById($id);
    }

    public function getReturnList(string $status, ?int $supplierId, int $page, int $perPage): array
    {
        return $this->repo->getReturnList($status, $supplierId, $page, $perPage);
    }

    public function getKpiCounts(): array
    {
        return $this->repo->getKpiCounts();
    }

    public function getTodayGrns(): array
    {
        return $this->repo->getTodayGrns();
    }

    public function getWeekGrns(): array
    {
        return $this->repo->getWeekGrns();
    }

    public function getSupplierLookup(string $search = ''): array
    {
        return $this->repo->getSupplierLookup($search);
    }

    public function getDrugLookup(string $search): array
    {
        return $this->repo->getDrugLookup($search);
    }

    /**
     * FIX: was referenced in PurchaseController::ajaxCheckInvoiceNo() but missing.
     */
    public function checkDuplicateInvoiceNo(int $supplierId, string $invoiceNo, ?int $excludeGrnId = null): ?array
    {
        return $this->repo->findBySupplierInvoiceNo($supplierId, $invoiceNo, $excludeGrnId);
    }

    /**
     * FIX: was referenced in PurchaseController::index() but missing.
     * Returns total value of confirmed GRNs for the current month.
     */
    public function getStockValueMtd(): float
    {
        // Direct DB query — kept here to avoid adding a one-off repo method
        try {
            $pdo = Database::tenant();
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(gi.nQtyReceived * gi.nPurchaseRate), 0) AS val
                 FROM   tbl_grn g
                 JOIN   tbl_grn_items gi ON gi.nGrnId = g.nId
                 WHERE  g.nClinicId = ?
                   AND  g.nStatus   = ?
                   AND  YEAR(g.dGrnDate)  = YEAR(CURDATE())
                   AND  MONTH(g.dGrnDate) = MONTH(CURDATE())"
            );
            $stmt->execute([$this->clinicId, Purchase::GRN_CONFIRMED]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            return (float) ($row['val'] ?? 0.0);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    // =========================================================================
    // PRIVATE VALIDATION HELPERS
    // =========================================================================

    private function validateGrnItems(array $items, bool $confirmMode): array
    {
        $errors = [];
        $today  = strtotime('today');
        $warn90 = strtotime('+90 days');

        if (empty($items)) {
            $errors['items'] = 'At least one item is required.';
            return $errors;
        }

        foreach ($items as $i => $item) {
            $prefix = "items.{$i}";

            if (empty(trim($item['vBatchNo'] ?? ''))) {
                $errors["{$prefix}.vBatchNo"] = "Batch number is required for {$this->drugLabel($item)}.";
            }

            if (empty($item['dExpiryDate'])) {
                $errors["{$prefix}.dExpiryDate"] = "Expiry date is required for {$this->drugLabel($item)}.";
            } else {
                $expTs = strtotime($item['dExpiryDate']);
                if ($expTs < $today) {
                    $errors["{$prefix}.dExpiryDate"] = "Expiry date is in the past for batch {$item['vBatchNo']} — cannot accept.";
                }
                // Near-expiry: warn logged but not blocking
            }

            if ((float) ($item['nMrp'] ?? 0) <= 0) {
                $errors["{$prefix}.nMrp"] = "MRP must be greater than zero for {$this->drugLabel($item)}.";
            }

            if (!empty($item['vBatchNo']) && !empty($item['nDrugId'])) {
                $existing     = $this->repo->findBatch((int) $item['nDrugId'], $item['vBatchNo']);
                $linkedToThis = isset($item['nBatchId']) && $existing
                    && (int) $existing['nId'] === (int) $item['nBatchId'];
                if ($existing && !$linkedToThis) {
                    $errors["{$prefix}.vBatchNo"] = "Batch {$item['vBatchNo']} already exists in stock for {$this->drugLabel($item)}.";
                }
            }
        }

        return $errors;
    }

    private function validatePoData(array $data): array
    {
        $errors = [];

        if (empty($data['nSupplierId'])) {
            $errors['nSupplierId'] = 'Supplier is required.';
        }
        if (empty($data['dPoDate'])) {
            $errors['dPoDate'] = 'PO date is required.';
        }
        if (!empty($data['dExpectedDate']) && !empty($data['dPoDate'])) {
            if ($data['dExpectedDate'] < $data['dPoDate']) {
                $errors['dExpectedDate'] = 'Expected delivery date cannot be before the PO date.';
            }
        }
        if (empty($data['items'])) {
            $errors['items'] = 'At least one item is required.';
        } else {
            foreach ($data['items'] as $i => $item) {
                if (empty($item['nDrugId'])) {
                    $errors["items.{$i}.nDrugId"] = 'Drug is required.';
                }
                if ((float) ($item['nQtyOrdered'] ?? 0) <= 0) {
                    $errors["items.{$i}.nQtyOrdered"] = 'Quantity must be greater than zero.';
                }
            }
        }

        return $errors;
    }

    private function validateGrnHeader(array $data): array
    {
        $errors = [];

        if (empty($data['nSupplierId'])) {
            $errors['nSupplierId'] = 'Supplier is required.';
        }
        if (empty($data['dGrnDate'])) {
            $errors['dGrnDate'] = 'GRN date is required.';
        }

        return $errors;
    }

    private function checkSupplierActive(int $supplierId): bool
    {
        $suppliers = $this->repo->getSupplierLookup('');
        foreach ($suppliers as $s) {
            if ((int) $s['nId'] === $supplierId) return true;
        }
        return false;
    }

    public function checkCreditLimit(int $supplierId, float $newAmount): ?string
    {
        $suppliers = $this->repo->getSupplierLookup('');
        foreach ($suppliers as $s) {
            if ((int) $s['nId'] !== $supplierId) continue;
            $limit       = (float) $s['nCreditLimit'];
            $outstanding = $this->repo->getSupplierOutstanding($supplierId);
            if ($limit > 0 && ($outstanding + $newAmount) > $limit) {
                $available = max(0, $limit - $outstanding);
                return sprintf(
                    'Credit limit warning: GRN ₹%s + outstanding ₹%s exceeds %s\'s limit of ₹%s. Available credit: ₹%s.',
                    number_format($newAmount, 0),
                    number_format($outstanding, 0),
                    $s['vSupplierName'],
                    number_format($limit, 0),
                    number_format($available, 0)
                );
            }
        }
        return null;
    }

    private function calcGrnTotal(array $items): float
    {
        $total = 0.0;
        foreach ($items as $item) {
            $total += (float) ($item['nQtyReceived'] ?? 0) * (float) ($item['nPurchaseRate'] ?? 0);
        }
        return $total;
    }

    private function drugLabel(array $item): string
    {
        return $item['vBrandName'] ?? "drug ID {$item['nDrugId']}";
    }
}