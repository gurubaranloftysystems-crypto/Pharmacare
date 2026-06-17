<?php
// app/Modules/SalesReturn/SalesReturnService.php
declare(strict_types=1);


namespace App\Modules\SalesReturn;

use PDO;
use App\Modules\Expiry\ExpiryAlertService;

class SalesReturnService
{
    private PDO                   $pdo;
    private SalesReturnRepository $repo;
    private int                   $clinicId;

    public function __construct(PDO $pdo, int $clinicId)
    {
        $this->pdo      = $pdo;
        $this->clinicId = $clinicId;
        $this->repo     = new SalesReturnRepository($pdo, $clinicId);
    }

    // ── Bill search & eligibility ─────────────────────────────────────────────

    public function searchBills(string $q): array
    {
        if (strlen(trim($q)) < 2) {
            return [];
        }
        $bills         = $this->repo->searchBills(trim($q));
        $windowDays    = $this->repo->getReturnWindowDays();

        return array_map(function (array $bill) use ($windowDays): array {
            $daysSince      = (int) ($bill['nDaysSinceBill'] ?? 0);
            $bill['bWithinWindow']     = $daysSince <= $windowDays;
            $bill['nReturnWindowDays'] = $windowDays;
            $bill['nDaysRemaining']    = max(0, $windowDays - $daysSince);
            return $bill;
        }, $bills);
    }

    public function getBillEligibility(int $billId): array
    {
        $bill       = $this->repo->findBillById($billId);
        $windowDays = $this->repo->getReturnWindowDays();

        if (!$bill) {
            return [
                'bEligible'         => false,
                'message'           => 'Bill not found.',
                'vCode'             => 'BILL_NOT_FOUND',
            ];
        }

        $daysSince = (int) ($bill['nDaysSinceBill'] ?? 0);

        if (!in_array($bill['nBillState'], SalesReturnModel::RETURNABLE_STATES, true)) {
            return [
                'bEligible'    => false,
                'message'      => "Bill is not returnable (state: {$bill['nBillState']}).",
                'vCode'        => 'BILL_NOT_RETURNABLE',
                'vBillState'   => $bill['nBillState'],
            ];
        }

        if ($daysSince > $windowDays) {
            return [
                'bEligible'         => false,
                'message'           => "Return window exceeded ({$daysSince} days since bill, window is {$windowDays} days).",
                'vCode'             => 'RETURN_WINDOW_EXCEEDED',
                'nDaysSinceBill'    => $daysSince,
                'nReturnWindowDays' => $windowDays,
            ];
        }

        return [
            'bEligible'         => true,
            'nDaysSinceBill'    => $daysSince,
            'nReturnWindowDays' => $windowDays,
            'nDaysRemaining'    => $windowDays - $daysSince,
            'bill'              => $bill,
        ];
    }

    public function getBillItems(int $billId): array
    {
        $bill = $this->repo->findBillById($billId);
        if (!$bill) {
            return [];
        }

        $items = $this->repo->getBillItems($billId);

        // Mark each item as expired at batch level
        $expiryService = new ExpiryAlertService($this->pdo, $this->clinicId);

        return array_map(function (array $item) use ($expiryService): array {
            $batchId = (int) ($item['nBatchId'] ?? 0);
            $item['bIsExpiredBatch']      = $batchId > 0
                ? $expiryService->isExpired($batchId, $this->clinicId)
                : false;
            $item['bIsDamagedReturnOnly'] = $item['bIsExpiredBatch'];
            $item['nQtyReturnable']       = max(0, (float) ($item['nQtyReturnable'] ?? 0));
            return $item;
        }, $items);
    }

    // ── Return list ───────────────────────────────────────────────────────────

    public function getReturnList(
        string  $status   = 'all',
        ?string $dateFrom = null,
        ?string $dateTo   = null,
        ?string $search   = null,
        int     $page     = 1,
        int     $perPage  = 25
    ): array {
        return $this->repo->getReturnList($status, $dateFrom, $dateTo, $search, $page, $perPage);
    }

    public function getReturnCounts(): array
    {
        return $this->repo->getReturnCounts();
    }

    public function getReturnById(int $id): ?array
    {
        $ret = $this->repo->findReturnById($id);
        if (!$ret) {
            return null;
        }
        $ret['items'] = $this->repo->getReturnItems($id);
        return $ret;
    }

    // ── Pre-transaction validation ────────────────────────────────────────────

    public function validateBill(int $billId): array
    {
        $bill = $this->repo->findBillById($billId);
        if (!$bill) {
            return ['success' => false, 'errors' => ['Bill not found.']];
        }
        return ['success' => true, 'bill' => $bill];
    }

    public function validateBillState(array $bill): array
    {
        if (!in_array($bill['nBillState'], SalesReturnModel::RETURNABLE_STATES, true)) {
            return [
                'success' => false,
                'errors'  => ["Bill cannot be returned — state is {$bill['nBillState']}."],
                'vCode'   => 'BILL_NOT_RETURNABLE',
            ];
        }
        return ['success' => true];
    }

    public function checkReturnWindow(array $bill): array
    {
        $windowDays = $this->repo->getReturnWindowDays();
        $daysSince  = (int) ($bill['nDaysSinceBill'] ?? 0);

        if ($daysSince > $windowDays) {
            return [
                'success'           => false,
                'errors'            => [
                    "Return window exceeded. Bill is {$daysSince} days old; window is {$windowDays} days."
                ],
                'vCode'             => 'RETURN_WINDOW_EXCEEDED',
                'nDaysSinceBill'    => $daysSince,
                'nReturnWindowDays' => $windowDays,
            ];
        }
        return ['success' => true];
    }

    public function validateQtyLimits(int $billId, array $items): array
    {
        $errors = [];
        foreach ($items as $i => $item) {
            $saleItemId  = (int)   ($item['nSaleItemId']  ?? 0);
            $qtyReturned = (float) ($item['nQtyReturned'] ?? 0);

            // Fetch original qty from bill items
            $billItems = $this->repo->getBillItems($billId);
            $original  = null;
            foreach ($billItems as $bi) {
                if ((int) $bi['nSaleItemId'] === $saleItemId) {
                    $original = $bi;
                    break;
                }
            }

            if (!$original) {
                $errors[] = "Item #{$saleItemId} does not belong to this bill.";
                continue;
            }

            $maxReturnable = (float) ($original['nQtyReturnable'] ?? 0);
            if ($qtyReturned <= 0) {
                $errors[] = "Item #{$saleItemId}: quantity must be greater than zero.";
            } elseif ($qtyReturned > $maxReturnable) {
                $errors[] = sprintf(
                    'Item %s: cannot return %.2f — only %.2f returnable.',
                    $original['vDrugName'] ?? "#$saleItemId",
                    $qtyReturned,
                    $maxReturnable
                );
            }
        }
        return empty($errors)
            ? ['success' => true]
            : ['success' => false, 'errors' => $errors];
    }

    public function validateCondition(array &$items): void
    {
        $expiryService = new ExpiryAlertService($this->pdo, $this->clinicId);

        foreach ($items as &$item) {
            $batchId   = (int)    ($item['nBatchId']   ?? 0);
            $condition = (string) ($item['vCondition'] ?? ReturnItemModel::COND_USABLE);

            $isExpired = $batchId > 0
                ? $expiryService->isExpired($batchId, $this->clinicId)
                : false;

            // Expired batch forces condition to Expired regardless of user input
            $item['vCondition'] = ReturnItemModel::resolveCondition($condition, $isExpired);
        }
        unset($item);
    }

    public function computeRefund(array &$items, array $billItemsMap): void
    {
        foreach ($items as &$item) {
            $saleItemId  = (int)   ($item['nSaleItemId']  ?? 0);
            $qtyReturned = (float) ($item['nQtyReturned'] ?? 0);
            $bi          = $billItemsMap[$saleItemId] ?? null;
            $rate        = $bi ? (float) $bi['nSellingPrice'] : 0.0;

            $item['nRate']      = $rate;
            $item['nRefundAmt'] = ReturnItemModel::computeRefundAmt($qtyReturned, $rate);
        }
        unset($item);
    }

    public function validateRefundMode(string $mode, array $bill): array
    {
        if (!in_array($mode, SalesReturnModel::validModes(), true)) {
            return [
                'success' => false,
                'errors'  => ['Invalid refund mode: ' . $mode],
            ];
        }
        // Credit note is always allowed
        if ($mode === SalesReturnModel::MODE_CREDIT) {
            return ['success' => true];
        }
        // All other modes are allowed (manager-level enforcement via UI)
        return ['success' => true];
    }

    // ── Stock paths ───────────────────────────────────────────────────────────

    private function processStockReversal(
        array $item,
        int   $returnId,
        int   $userId
    ): void {
        $batchId = (int)   ($item['nBatchId']    ?? 0);
        $drugId  = (int)   ($item['nDrugId']     ?? 0);
        $qty     = (float) ($item['nQtyReturned']?? 0);

        // Increment batch qty
        $this->repo->incrementBatchQty($batchId, $qty);

        // Snapshot qty after
        $qtyAfter = $this->repo->getBatchQtyAvailable($batchId);

        // Stock ledger entry
        $this->repo->insertStockLedger([
            'nBatchId'    => $batchId,
            'nDrugId'     => $drugId,
            'nQtyChange'  => $qty,
            'nQtyAfter'   => $qtyAfter,
            'nReferenceId'=> $returnId,
            'nCreatedBy'  => $userId,
        ]);
    }

    private function processWastage(
        array $item,
        int   $returnId,
        int   $userId
    ): void {
        $batchId   = (int)    ($item['nBatchId']    ?? 0);
        $drugId    = (int)    ($item['nDrugId']     ?? 0);
        $condition = (string) ($item['vCondition']  ?? ReturnItemModel::COND_DAMAGED);

        // Snapshot batch qty (unchanged — we do NOT add stock for wastage)
        $qtyBefore = $this->repo->getBatchQtyAvailable($batchId);

        $adjType = ReturnItemModel::adjustmentType($condition);
        $reason  = sprintf(
            'Sales return %s — condition: %s',
            $item['vReturnNo'] ?? 'unknown',
            $condition
        );

        // Wastage record — nQtyAdjusted = 0, no stock change
        $this->repo->insertStockAdjustment([
            'nBatchId'       => $batchId,
            'nDrugId'        => $drugId,
            'vAdjustmentType'=> $adjType,
            'nQtyBefore'     => $qtyBefore,
            'nQtyAfter'      => $qtyBefore,  // unchanged
            'vReason'        => $reason,
            'nCreatedBy'     => $userId,
        ]);
    }

    // ── Atomic transaction — processReturn() ─────────────────────────────────

    public function processReturn(
        int    $billId,
        string $vReason,
        string $vRefundMode,
        array  $items,
        int    $userId
    ): array {
        // ── Step 1: Pre-transaction validation ───────────────────────────────

        $billResult = $this->validateBill($billId);
        if (!$billResult['success']) {
            return ['success' => false, 'errors' => $billResult['errors']];
        }
        $bill = $billResult['bill'];

        $stateResult = $this->validateBillState($bill);
        if (!$stateResult['success']) {
            return $stateResult;
        }

        $windowResult = $this->checkReturnWindow($bill);
        if (!$windowResult['success']) {
            return $windowResult;
        }

        // Basic input validation
        $inputErrors = SalesReturnModel::validate([
            'nBillId'    => $billId,
            'vReason'    => $vReason,
            'vRefundMode'=> $vRefundMode,
            'items'      => $items,
        ]);
        if (!empty($inputErrors)) {
            return ['success' => false, 'errors' => array_values($inputErrors)];
        }

        $modeResult = $this->validateRefundMode($vRefundMode, $bill);
        if (!$modeResult['success']) {
            return $modeResult;
        }

        $qtyResult = $this->validateQtyLimits($billId, $items);
        if (!$qtyResult['success']) {
            return $qtyResult;
        }

        // Enrich items with batchId and drugId from bill_items
        $billItemsList = $this->repo->getBillItems($billId);
        $billItemsMap  = [];
        foreach ($billItemsList as $bi) {
            $billItemsMap[(int) $bi['nSaleItemId']] = $bi;
        }

        foreach ($items as &$item) {
            $saleItemId = (int) ($item['nSaleItemId'] ?? 0);
            $bi         = $billItemsMap[$saleItemId]  ?? null;
            if ($bi) {
                $item['nBatchId'] = (int)   $bi['nBatchId'];
                $item['nDrugId']  = (int)   $bi['nDrugId'];
            }
        }
        unset($item);

        // Resolve conditions (expired batch forces Expired)
        $this->validateCondition($items);

        // Compute refund amounts
        $this->computeRefund($items, $billItemsMap);

        $totalRefund = SalesReturnModel::computeTotalRefund($items);

        // ── Step 2: Atomic transaction ────────────────────────────────────────
        $this->pdo->beginTransaction();

        try {
            // 2a. Generate return number (inside transaction — FOR UPDATE locks)
            $vReturnNo = $this->repo->generateReturnNo();

            // 2b. Insert tbl_sale_returns
            $returnId = $this->repo->insertReturn([
                'nSaleId'     => $billId,
                'vReturnNo'   => $vReturnNo,
                'vReason'     => $vReason,
                'nRefundAmt'  => $totalRefund,
                'vRefundMode' => $vRefundMode,
                'nCreatedBy'  => $userId,
            ]);

            // 2c. Per-item processing
            foreach ($items as $item) {
                $saleItemId  = (int)   ($item['nSaleItemId']  ?? 0);
                $batchId     = (int)   ($item['nBatchId']     ?? 0);
                $drugId      = (int)   ($item['nDrugId']      ?? 0);
                $qtyReturned = (float) ($item['nQtyReturned'] ?? 0);
                $condition   = (string)($item['vCondition']   ?? ReturnItemModel::COND_USABLE);
                $rate        = (float) ($item['nRate']        ?? 0);
                $refundAmt   = (float) ($item['nRefundAmt']   ?? 0);

                // Insert return line item
                $this->repo->insertReturnItem([
                    'nReturnId'    => $returnId,
                    'nSaleItemId'  => $saleItemId,
                    'nDrugId'      => $drugId,
                    'nBatchId'     => $batchId,
                    'nQtyReturned' => $qtyReturned,
                    'nRate'        => $rate,
                    'nRefundAmt'   => $refundAmt,
                ]);

                // Stock path based on condition
                $itemWithReturnNo = array_merge($item, ['vReturnNo' => $vReturnNo]);
                if (ReturnItemModel::isUsable($condition)) {
                    $this->processStockReversal($item, $returnId, $userId);
                } else {
                    $this->processWastage($itemWithReturnNo, $returnId, $userId);
                }
            }

            $this->pdo->commit();

        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            error_log('[SalesReturnService] processReturn failed: ' . $e->getMessage());
            return [
                'success' => false,
                'errors'  => ['Return processing failed. Please try again.'],
            ];
        }

        // ── Audit log (Phase 2 stub — non-fatal) ─────────────────────────────
        // AuditLogService stub — wire up when App\Services\AuditLogService exists

        return [
            'success'     => true,
            'nReturnId'   => $returnId,
            'vReturnNo'   => $vReturnNo,
            'nRefundAmt'  => $totalRefund,
            'message'     => "Return {$vReturnNo} processed. Refund ₹" . number_format($totalRefund, 2) . ' via ' . $vRefundMode . '.',
        ];
    }

    // ── Cancel return ─────────────────────────────────────────────────────────

    public function cancelReturn(int $id, int $userId): array
    {
        $ret = $this->repo->findReturnById($id);
        if (!$ret) {
            return ['success' => false, 'errors' => ['Return not found.']];
        }
        if ((int) $ret['nStatus'] === SalesReturnModel::STATUS_CANCELLED) {
            return ['success' => false, 'errors' => ['Return is already cancelled.']];
        }

        $this->repo->cancelReturn($id);

        // AuditLogService stub — wire up when App\Services\AuditLogService exists

        return ['success' => true, 'message' => 'Return cancelled.'];
    }
}