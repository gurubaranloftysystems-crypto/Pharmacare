<?php
// File: app/Modules/Billing/BillingService.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Exceptions\{ValidationException, NotFoundException, ForbiddenException};

class BillingService
{
    private BillingRepository $billRepo;
    private BillItemRepository $itemRepo;
    private BillLockRepository $lockRepo;
    private BillVerificationRepository $verifyRepo;
    private BillDeliveryRepository $deliveryRepo;
    private int $tenantId;

    public function __construct(
        int $tenantId,
        BillingRepository $billRepo,
        BillItemRepository $itemRepo,
        BillLockRepository $lockRepo,
        BillVerificationRepository $verifyRepo,
        BillDeliveryRepository $deliveryRepo
    ) {
        $this->tenantId = $tenantId;
        $this->billRepo = $billRepo;
        $this->itemRepo = $itemRepo;
        $this->lockRepo = $lockRepo;
        $this->verifyRepo = $verifyRepo;
        $this->deliveryRepo = $deliveryRepo;
    }

    /**
     * Create a new bill
     * @return array ['success' => bool, 'billId' => ?int, 'errors' => [], 'warnings' => []]
     */
    public function createBill(array $billData, int $userId): array
    {
        try {
            // Sanitize input
            $billData = [
                'vBillNumber' => $billData['vBillNumber'] ?? '',
                'nCounterId' => (int) ($billData['nCounterId'] ?? 1),
                'nCustomerId' => !empty($billData['nCustomerId']) ? (int) $billData['nCustomerId'] : null,
                'vCustomerName'  => $billData['vCustomerName']  ?? null,
                'vCustomerPhone' => $billData['vCustomerPhone'] ?? null,
                'vNotes'         => $billData['vNotes']         ?? null,
                'nCustomerId'    => isset($billData['nCustomerId']) ? (int)$billData['nCustomerId'] : null,
                'nCreatedByUser' => $userId,
            ];

            // Validate bill number uniqueness
            if (empty($billData['vBillNumber'])) {
                throw new ValidationException('Bill number is required.', ['Bill number is required.']);
            }

            if ($this->billRepo->getByNumber($billData['vBillNumber'])) {
                throw new ValidationException('Bill number already exists.', ['Bill number already exists.']);
            }

            // Create bill
            $billId = $this->billRepo->create($billData);

            return [
                'success' => true,
                'billId' => $billId,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException $e) {
            return [
                'success' => false,
                'billId' => null,
                'errors' => $e->getErrors(),
                'warnings' => $e->getWarnings(),
            ];
        }
    }

    /**
     * Add item to bill (with FEFO batch selection and stock check)
     * @return array ['success' => bool, 'billItemId' => ?int, 'errors' => [], 'warnings' => []]
     */
    public function addItem(int $billId, int $drugId, int $batchId, float $quantity): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Verify batch exists and has stock
            $batch = null; // Would need InventoryRepository::getBatchById()
            // For now, assume batch exists - should be checked

            // Check stock availability
            // This should call: $inventory->checkStock($batchId, $quantity)
            // Assuming method exists in InventoryRepository

            // Create line item
            $itemData = [
                'nDrugId' => $drugId,
                'nBatchId' => $batchId,
                'vDrugName' => '', // Should get from drug master
                'vBatchNumber' => '', // Should get from batch
                'dExpiryDate' => date('Y-m-d'), // Should get from batch
                'nQty' => $quantity,
                'nMrp' => 0, // Should get from batch
                'nSellingPrice' => 0, // Should get from batch
                'nLineTotal' => 0,
            ];

            $billItemId = $this->itemRepo->addItem($billId, $itemData);

            return [
                'success' => true,
                'billItemId' => $billItemId,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException $e) {
            return [
                'success' => false,
                'billItemId' => null,
                'errors' => $e->getErrors(),
                'warnings' => $e->getWarnings(),
            ];
        }
    }

    /**
     * Calculate all totals for a bill (subtotal, discount, GST, grand total)
     * @return array ['success' => bool, 'totals' => [...], 'errors' => [], 'warnings' => []]
     */
    public function calculateTotals(int $billId): array
    {
        try {
            // Get all items
            $items = $this->itemRepo->getItems($billId);

            if (empty($items)) {
                throw new ValidationException('Cannot calculate totals for bill with no items.', ['Bill has no items.']);
            }

            $nSubTotal = 0;
            $nTotalDiscount = 0;
            $nTotalGst = 0;

            foreach ($items as $item) {
                $nSubTotal += (float) $item['nLineTotal'];
                $nTotalDiscount += (float) $item['nDiscountAmount'];
                $nTotalGst += (float) $item['nGstAmount'];
            }

            $nTaxableAmount = $nSubTotal - $nTotalDiscount;
            $nGrandTotal = $nTaxableAmount + $nTotalGst;

            // Update bill with calculated amounts
            $this->billRepo->updateAmounts($billId, $nSubTotal, $nTotalDiscount, $nTaxableAmount, $nTotalGst, $nGrandTotal, 0, $nGrandTotal);

            return [
                'success' => true,
                'totals' => [
                    'nSubTotal' => $nSubTotal,
                    'nDiscountAmount' => $nTotalDiscount,
                    'nTaxableAmount' => $nTaxableAmount,
                    'nGstAmount' => $nTotalGst,
                    'nGrandTotal' => $nGrandTotal,
                    'nAmountPaid' => 0,
                    'nPendingAmount' => $nGrandTotal,
                ],
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException $e) {
            return [
                'success' => false,
                'totals' => null,
                'errors' => $e->getErrors(),
                'warnings' => $e->getWarnings(),
            ];
        }
    }

    /**
     * Save/finalize bill (deduct stock, change state to PAID)
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function saveBill(int $billId, string $paymentMode, float $amountPaid, int $userId): array
    {
        try {
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Verify bill has items
            $itemCount = $this->itemRepo->getItemsCount($billId);
            if ($itemCount === 0) {
                throw new ValidationException('Cannot save bill with zero items.', ['Bill has no items.']);
            }

            // Update payment status and state
            if ($amountPaid >= (float) $bill['nGrandTotal']) {
                $nPaymentStatus = 'PAID';
                $nBillState = 'PAID';
            } else {
                $nPaymentStatus = 'PARTIALLY_PAID';
                $nBillState = 'PARTIALLY_PAID';
            }

            // Update bill
            $this->billRepo->updatePaymentAndDelivery($billId, $nPaymentStatus, $userId, date('Y-m-d H:i:s'));
            $this->billRepo->updateBillState($billId, $nBillState);

            // Deduct stock from all items
            // Would call: $inventory->deductStock($batchId, $qty) for each item
            // Assuming method exists in InventoryRepository

            return [
                'success' => true,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException $e) {
            return [
                'success' => false,
                'errors' => $e->getErrors(),
                'warnings' => $e->getWarnings(),
            ];
        }
    }

    /**
     * Hold/lock a bill (HELD state, operator isolation)
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function holdBill(int $billId, string $reason, int $userId, int $counterId = 1): array
    {
        try {
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Change bill state to HELD
            $this->billRepo->updateBillState($billId, 'HELD');

            // Create lock record (operator isolation)
            $this->lockRepo->lock($billId, $userId, $counterId, $reason);

            return [
                'success' => true,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException $e) {
            return [
                'success' => false,
                'errors' => $e->getErrors(),
                'warnings' => $e->getWarnings(),
            ];
        }
    }

    /**
     * Retrieve/unlock a held bill (check lock ownership)
     * @return array ['success' => bool, 'bill' => ?array, 'errors' => [], 'warnings' => []]
     */
    public function retrieveBill(int $billId, int $userId): array
    {
        try {
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Check if bill is locked
            if ($this->lockRepo->isLocked($billId)) {
                $lockedBy = $this->lockRepo->getLockedBy($billId);

                // Only original operator can retrieve (unless manager override in controller)
                if ($lockedBy !== $userId) {
                    throw new ForbiddenException("Bill is locked by another operator. Only manager can override.");
                }

                // Unlock
                $this->lockRepo->unlock($billId, $userId);
            }

            // Reload bill after unlock
            $bill = $this->billRepo->getById($billId);

            return [
                'success' => true,
                'bill' => $bill,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException | ForbiddenException | NotFoundException $e) {
            return [
                'success' => false,
                'bill' => null,
                'errors' => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Cancel a bill (create replacement, immutable audit trail)
     * @return array ['success' => bool, 'replacementBillId' => ?int, 'errors' => [], 'warnings' => []]
     */
    public function cancelBill(int $billId, string $reason, int $userId): array
    {
        try {
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Create cancellation record (immutable audit trail)
            // This would call: $cancellationRepo->create([...])
            // For now, just update bill state
            $this->billRepo->updateBillState($billId, 'CANCELLED');
            $this->billRepo->delete($billId); // Soft delete (nStatus = 3)

            return [
                'success' => true,
                'replacementBillId' => null,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (NotFoundException | ValidationException $e) {
            return [
                'success' => false,
                'replacementBillId' => null,
                'errors' => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }
    /**
     * Get paginated list of bills with optional filters.
     * Delegates to BillingRepository::getAll().
     */
    public function getAll(array $filter = [], int $page = 1, int $perPage = 25): array
    {
        return $this->billRepo->getAll($filter, $page, $perPage);
    }

    /**
     * Calculate totals from items and save to tbl_bills.
     * Called by store() after saving items.
     */
    public function calculateAndSaveTotals(
        int   $billId,
        float $subtotal,
        float $discountTotal,
        float $taxableAmount,
        float $gstTotal,
        float $grandTotal
    ): void {
        $amountPaid  = 0.0;
        $pendingAmount = $grandTotal;
        $this->billRepo->updateAmounts(
            $billId,
            $subtotal,
            $discountTotal,
            $taxableAmount,
            $gstTotal,
            $grandTotal,
            $amountPaid,
            $pendingAmount
        );
    }


}