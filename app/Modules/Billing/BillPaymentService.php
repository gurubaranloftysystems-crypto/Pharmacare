<?php
// File: app/Modules/Billing/BillPaymentService.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Exceptions\{ValidationException, NotFoundException};

/**
 * BillPaymentService
 *
 * Handles payment collection for verified / payment-ready bills.
 *
 * Flow:
 *   PAYMENT_READY / PARTIALLY_PAID
 *     → collectPayment()
 *     → tbl_bill_payments INSERT
 *     → tbl_bills nAmountPaid / nPendingAmount updated
 *     → nBillState → PARTIALLY_PAID or PAID
 *     → nPaymentStatus → PARTIALLY_PAID or PAID
 */
class BillPaymentService
{
    private BillPaymentRepository  $paymentRepo;
    private BillingRepository      $billRepo;
    private BillItemRepository     $billItemRepo;
    private BillDeliveryRepository $deliveryRepo;  // ← added
    private int                    $tenantId;

    public function __construct(
        int                    $tenantId,
        BillPaymentRepository  $paymentRepo,
        BillingRepository      $billRepo,
        BillItemRepository     $billItemRepo,
        BillDeliveryRepository $deliveryRepo       // ← added
    ) {
        $this->tenantId     = $tenantId;
        $this->paymentRepo  = $paymentRepo;
        $this->billRepo     = $billRepo;
        $this->billItemRepo = $billItemRepo;
        $this->deliveryRepo = $deliveryRepo;        // ← added
    }

    /**
     * Collect payment for a bill (full or partial).
     *
     * @param int    $billId
     * @param string $paymentMode       CASH|CARD|UPI|NEFT|CHEQUE|WALLET (case-insensitive input)
     * @param float  $amount            Amount being collected now
     * @param string $referenceNumber   Required for non-CASH modes
     * @param int    $collectedByUser
     * @param string $notes             Optional notes
     * @return array ['success', 'amountPaid', 'pendingAmount', 'billState', 'paymentStatus', 'errors', 'warnings']
     */
    public function collectPayment(
        int    $billId,
        string $paymentMode,
        float  $amount,
        string $referenceNumber,
        int    $collectedByUser,
        string $notes = ''
    ): array {
        try {
            // ── Load bill ────────────────────────────────────────────────────
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill #{$billId} not found.");
            }

            // ── State guard ──────────────────────────────────────────────────
            $allowedStates = ['VERIFIED', 'PAYMENT_READY', 'PARTIALLY_PAID', 'IN_DELIVERY'];
            if (!in_array($bill['nBillState'], $allowedStates, true)) {
                throw new ValidationException(
                    "Cannot collect payment: bill is in state '{$bill['nBillState']}'.",
                    ["Bill must be PAYMENT_READY or PARTIALLY_PAID."]
                );
            }

            // ── Normalize & validate mode ────────────────────────────────────
            $paymentMode = strtoupper(trim($paymentMode));
            if (!in_array($paymentMode, BillPaymentRepository::PAYMENT_MODES, true)) {
                throw new ValidationException(
                    "Invalid payment mode '{$paymentMode}'.",
                    ["Allowed: " . implode(', ', BillPaymentRepository::PAYMENT_MODES)]
                );
            }

            // ── Validate amount ──────────────────────────────────────────────
            if ($amount <= 0) {
                throw new ValidationException(
                    "Payment amount must be greater than zero.",
                    ["Enter a valid payment amount."]
                );
            }

            $grandTotal  = (float) $bill['nGrandTotal'];
            $alreadyPaid = $this->paymentRepo->getTotalPaid($billId);
            $pendingNow  = max(0.0, $grandTotal - $alreadyPaid);

            // Bill already fully paid?
            if ($pendingNow <= 0.01) {
                throw new ValidationException(
                    'Bill is already fully paid.',
                    ['This bill has no outstanding balance.']
                );
            }

            // For CASH: allow overpayment (change given back) — cap recorded amount at pending
            // For non-CASH: must not exceed pending amount
            $changeAmount = 0.0;
            if ($paymentMode === 'CASH' && $amount > $pendingNow + 0.01) {
                $changeAmount = round($amount - $pendingNow, 2);
                $amount       = $pendingNow; // only record what's due
            } elseif ($paymentMode !== 'CASH' && $amount > $pendingNow + 0.01) {
                throw new ValidationException(
                    "Amount ₹{$amount} exceeds pending amount ₹{$pendingNow}.",
                    ["Amount cannot exceed pending balance for non-cash payments."]
                );
            }

            // ── Reference number required for non-CASH ───────────────────────
            if ($paymentMode !== 'CASH' && empty(trim($referenceNumber))) {
                throw new ValidationException(
                    "Reference number required for {$paymentMode} payments.",
                    ["Enter the transaction / reference number."]
                );
            }

            // ── Insert payment row ───────────────────────────────────────────
            $this->paymentRepo->create([
                'nBillId'          => $billId,
                'nPaymentMode'     => $paymentMode,
                'nAmountPaid'      => $amount,
                'vReferenceNumber' => $referenceNumber ?: null,
                'nCollectedByUser' => $collectedByUser,
                'vNotes'           => $notes ?: null,
            ]);

            // ── Recalculate from all payments ────────────────────────────────
            $totalPaid  = $this->paymentRepo->getTotalPaid($billId);
            $pendingAmt = max(0.0, $grandTotal - $totalPaid);

            // ── Determine new states ─────────────────────────────────────────
            $isFullyPaid  = ($pendingAmt <= 0.01);
            $newPayStatus = $isFullyPaid ? 'PAID'        : 'PARTIALLY_PAID';
			$newBillState = $isFullyPaid ? 'IN_DELIVERY' : 'PARTIALLY_PAID';		

            // ── Persist ──────────────────────────────────────────────────────
            $this->billRepo->updateAmounts(
                $billId,
                (float) $bill['nSubTotal'],
                (float) $bill['nDiscountAmount'],
                (float) $bill['nTaxableAmount'],
                (float) $bill['nGstAmount'],
                $grandTotal,
                $totalPaid,
                $pendingAmt
            );
			
			
            $this->billRepo->updatePaymentStatus($billId, $newPayStatus);
            $this->billRepo->updateBillState($billId, $newBillState);

            // ── Create delivery log when bill moves to IN_DELIVERY ────────────
            // This is what populates tbl_bill_delivery_log so the delivery
            // counter queue has rows to show. Must happen after state update.
            if ($isFullyPaid) {
                $this->deliveryRepo->createDeliveryLog($billId, $collectedByUser);
            }
            // ── Deduct stock from batches when fully paid ────────────────────
          // ── Stock check + deduct when fully paid ─────────────────────────added on 2026/06/09
            if ($isFullyPaid) {
                $items    = $this->billItemRepo->getItems($billId);
                $clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
                $pdo      = \App\Core\Database::tenant();

                // Validate stock availability for all items first (multi-counter safety)
                $stockErrors = [];
                foreach ($items as $item) {
                    $batchId = (int) ($item['nBatchId'] ?? 0);
                    $reqQty  = (float) ($item['nQty'] ?? 0);
                    if ($batchId === 0 || $reqQty <= 0) continue;

                    $row = $pdo->prepare(
                        "SELECT nQtyAvailable, vGenericName
                         FROM tbl_batches b
                         JOIN tbl_drugs d ON d.nId = b.nDrugId
                         WHERE b.nId = ? AND b.nClinicId = ? LIMIT 1"
                    );
                    $row->execute([$batchId, $clinicId]);
                    $batch = $row->fetch(\PDO::FETCH_ASSOC);

                    if (!$batch || (float)$batch['nQtyAvailable'] < $reqQty) {
                        $avail = $batch ? (float)$batch['nQtyAvailable'] : 0;
                        $name  = $batch['vGenericName'] ?? "Batch #{$batchId}";
                        $stockErrors[] = "{$name}: need {$reqQty}, available {$avail}";
                    }
                }

                if (!empty($stockErrors)) {
                    // Rollback payment state — stock insufficient
                    $this->billRepo->updateBillState($billId, 'PAYMENT_READY');
                    $this->billRepo->updatePaymentStatus($billId, 'UNPAID');
                    throw new ValidationException(
                        'Stock insufficient for payment:',
                        $stockErrors
                    );
                }

                // All stock confirmed — deduct atomically
                foreach ($items as $item) {
                    $batchId = (int) ($item['nBatchId'] ?? 0);
                    $qty     = (float) ($item['nQty']     ?? 0);
                    if ($batchId === 0 || $qty <= 0) continue;
                    $this->billRepo->deductBatchStock($batchId, $qty);
                }
            }

            $warnings = [];
            if (!$isFullyPaid) {
                $warnings[] = "Partial payment. ₹" . number_format($pendingAmt, 2) . " still pending.";
            }

            if ($changeAmount > 0) {
                $warnings[] = "Change to return: ₹" . number_format($changeAmount, 2);
            }

            return [
                'success'       => true,
                'amountPaid'    => $totalPaid,
                'pendingAmount' => $pendingAmt,
                'changeAmount'  => $changeAmount,
                'billState'     => $newBillState,
                'paymentStatus' => $newPayStatus,
                'errors'        => [],
                'warnings'      => $warnings,
            ];

        } catch (ValidationException | NotFoundException $e) {
            return [
                'success'       => false,
                'amountPaid'    => 0,
                'pendingAmount' => 0,
                'billState'     => '',
                'paymentStatus' => '',
                'errors'        => $e instanceof ValidationException
                                    ? $e->getErrors()
                                    : [$e->getMessage()],
                'warnings'      => [],
            ];
        }
    }
	//end of addition on 2026/06/09

    /**
     * Payment history for a bill.
     */
    public function getPaymentHistory(int $billId): array
    {
        return $this->paymentRepo->getByBillId($billId);
    }

    /**
     * Cashier queue — bills in PAYMENT_READY or PARTIALLY_PAID state.
     */
    public function getPaymentQueue(int $page = 1, int $perPage = 25): array
    {
        return $this->billRepo->getPaymentQueue($page, $perPage);
    }
}
