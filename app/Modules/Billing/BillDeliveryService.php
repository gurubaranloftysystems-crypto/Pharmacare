<?php
// File: app/Modules/Billing/BillDeliveryService.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Exceptions\{ValidationException, NotFoundException};

class BillDeliveryService
{
    private BillDeliveryRepository $deliveryRepo;
    private BillItemRepository $itemRepo;
    private BillingRepository $billRepo;
    private int $tenantId;

    public function __construct(
        int $tenantId,
        BillDeliveryRepository $deliveryRepo,
        BillItemRepository $itemRepo,
        BillingRepository $billRepo
    ) {
        $this->tenantId = $tenantId;
        $this->deliveryRepo = $deliveryRepo;
        $this->itemRepo = $itemRepo;
        $this->billRepo = $billRepo;
    }

    /**
     * Mark bill as ready for delivery
     * Should only be called after payment is complete (PAID state)
     * Changes state to IN_DELIVERY, creates delivery log
     * @return array ['success' => bool, 'deliveryLogId' => ?int, 'errors' => [], 'warnings' => []]
     */
    public function markReadyForDelivery(int $billId, int $verifiedByUser): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Check if bill is PAID
            if ($bill['nBillState'] !== 'PAID') {
                throw new ValidationException(
                    "Bill must be PAID before marking for delivery.",
                    ["Bill state is " . $bill['nBillState'] . ", not PAID."]
                );
            }

            // Change bill state to IN_DELIVERY
            $this->billRepo->updateBillState($billId, 'IN_DELIVERY');

            // Create delivery log
            $deliveryLogId = $this->deliveryRepo->createDeliveryLog($billId, $verifiedByUser);

            return [
                'success' => true,
                'deliveryLogId' => $deliveryLogId,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException | NotFoundException $e) {
            return [
                'success' => false,
                'deliveryLogId' => null,
                'errors' => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Verify delivery - physical count verification
     * Items verified count must match bill items count (exactly)
     * Blocks delivery if count mismatch
     * @param int $billId
     * @param int $nItemsVerified Count of items physically verified
     * @param string $vNotes Optional verification notes
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function verifyDelivery(int $billId, int $nItemsVerified, string $vNotes = ''): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Get delivery log
            $deliveryLog = $this->deliveryRepo->getDeliveryLog($billId);
            if (!$deliveryLog) {
                throw new ValidationException(
                    "Delivery log not found. Create delivery log first.",
                    ["No delivery log for this bill."]
                );
            }

            // Get bill items count
            $billItemsCount = $this->itemRepo->getItemsCount($billId);

            // Check count match
            if ($nItemsVerified !== $billItemsCount) {
                throw new ValidationException(
                    "Item count mismatch: {$nItemsVerified} verified vs {$billItemsCount} in bill. Delivery blocked.",
                    ["Item count does not match. Please recount."],
                    ["Verified: $nItemsVerified items, Bill has: $billItemsCount items"]
                );
            }

            // Update delivery log with verification
            $this->deliveryRepo->verifyDelivery($billId, $nItemsVerified, $vNotes);

            return [
                'success' => true,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException | NotFoundException $e) {
            return [
                'success' => false,
                'errors' => $e->getErrors() ?? [$e->getMessage()],
                'warnings' => $e->getWarnings() ?? [],
            ];
        }
    }

    /**
     * Reject delivery - send back to billing with reason
     * Changes bill state back to PAID for re-packing/recounting
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function rejectDelivery(int $billId, string $vReason, int $verifiedByUser): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Validate reason
            if (empty($vReason)) {
                throw new ValidationException(
                    "Rejection reason is required.",
                    ["Please provide rejection reason."]
                );
            }

            // Get delivery log
            $deliveryLog = $this->deliveryRepo->getDeliveryLog($billId);
            if (!$deliveryLog) {
                throw new ValidationException(
                    "Delivery log not found.",
                    ["No delivery log for this bill."]
                );
            }

            // Change bill state back to PAID
            $this->billRepo->updateBillState($billId, 'PAID');
            $this->billRepo->setDeliveryStatus($billId, 'DELIVERY_REJECTED');

            // Reject in delivery log
            $this->deliveryRepo->rejectDelivery($billId, $vReason);

            return [
                'success' => true,
                'errors' => [],
                'warnings' => ["Delivery rejected. Bill returned to PAID state for re-packing."],
            ];
        } catch (ValidationException | NotFoundException $e) {
            return [
                'success' => false,
                'errors' => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Mark bill as delivered to customer
     * Final handover - changes state to DELIVERED and records timestamp
     * Should only be called after count verification passes
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function markDelivered(int $billId, int $verifiedByUser): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Get delivery log
            $deliveryLog = $this->deliveryRepo->getDeliveryLog($billId);
            if (!$deliveryLog) {
                throw new ValidationException(
                    "Delivery log not found.",
                    ["No delivery log for this bill."]
                );
            }

            // Check if count verified
            if ($deliveryLog['nDeliveryStatus'] !== 'VERIFIED') {
                throw new ValidationException(
                    "Items must be verified before marking as delivered.",
                    ["Delivery status is " . strtolower($deliveryLog['nDeliveryStatus']) . ", not VERIFIED."]
                );
            }

            // Check if item counts match
            if ($this->deliveryRepo->countsMismatch($billId)) {
                throw new ValidationException(
                    "Item count mismatch. Cannot deliver.",
                    ["Item count does not match. Please verify again."]
                );
            }

            // Change bill state to DELIVERED and record timestamp
            $this->billRepo->updateBillState($billId, 'DELIVERED');
            $this->billRepo->setDeliveryStatus($billId, 'DELIVERED');

            // Mark as delivered in log
            $this->deliveryRepo->markDelivered($billId, date('Y-m-d H:i:s'));

            // Optionally change to COMPLETED (end state)
            // For now, stay at DELIVERED until manual completion

            return [
                'success' => true,
                'errors' => [],
                'warnings' => ["Bill marked as delivered to customer."],
            ];
        } catch (ValidationException | NotFoundException $e) {
            return [
                'success' => false,
                'errors' => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Get delivery queue (bills pending delivery verification)
     * @return array ['queue' => [...], 'total' => int, 'page' => int, 'per_page' => int]
     */
    public function getDeliveryQueue(string $status = 'PENDING', int $page = 1, int $perPage = 25): array
    {
        try {
            $result = $this->deliveryRepo->getDeliveryQueue($status, $page, $perPage);

            return [
                'queue' => $result['data'] ?? [],
                'total' => $result['total'] ?? 0,
                'page' => $page,
                'per_page' => $perPage,
            ];
        } catch (\Exception $e) {
            return [
                'queue' => [],
                'total' => 0,
                'page' => $page,
                'per_page' => $perPage,
            ];
        }
    }

    /**
     * Get count of pending deliveries
     * @return int
     */
    public function getPendingDeliveryCount(): int
    {
        try {
            return $this->deliveryRepo->getPendingDeliveryCount('PENDING');
        } catch (\Exception $e) {
            return 0;
        }
    }

    /**
     * Get delivery status for a bill
     * @return string|null Current delivery status (PENDING, VERIFIED, REJECTED, DELIVERED)
     */
    public function getDeliveryStatus(int $billId): ?string
    {
        try {
            return $this->deliveryRepo->getDeliveryStatus($billId);
        } catch (\Exception $e) {
            return null;
        }
    }
}
