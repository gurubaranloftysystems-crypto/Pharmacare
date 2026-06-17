<?php
// File: app/Modules/Billing/BillVerificationService.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Exceptions\{ValidationException, NotFoundException, ForbiddenException};

class BillVerificationService
{
    private BillVerificationRepository $verifyRepo;
    private BillingRepository $billRepo;
    private int $tenantId;

    public function __construct(
        int $tenantId,
        BillVerificationRepository $verifyRepo,
        BillingRepository $billRepo
    ) {
        $this->tenantId = $tenantId;
        $this->verifyRepo = $verifyRepo;
        $this->billRepo = $billRepo;
    }

    /**
     * Send bill to verification queue
     * Changes bill state to IN_VERIFICATION
     * @return array ['success' => bool, 'queueId' => ?int, 'errors' => [], 'warnings' => []]
     */
    public function sendToVerification(int $billId, int $sentByUser): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Check if already in queue
            $existing = $this->verifyRepo->getVerificationStatus($billId);
            if ($existing && $existing['nVerificationStatus'] === 'PENDING') {
                throw new ValidationException(
                    "Bill is already pending verification.",
                    ["Bill is already in verification queue."]
                );
            }

            // Change bill state to IN_VERIFICATION
            $this->billRepo->updateBillState($billId, 'IN_VERIFICATION');

            // Add to verification queue
            $queueId = $this->verifyRepo->addToQueue($billId, $sentByUser);

            return [
                'success' => true,
                'queueId' => $queueId,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException | NotFoundException $e) {
            return [
                'success' => false,
                'queueId' => null,
                'errors' => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Approve a bill from verification queue
     * Changes state from IN_VERIFICATION to VERIFIED
     * Verifier must be different from the biller (separation of duty)
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function approveBill(int $billId, int $verifiedByUser): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Get verification status
            $verifStatus = $this->verifyRepo->getVerificationStatus($billId);
            if (!$verifStatus) {
                throw new ValidationException(
                    "Bill is not in verification queue.",
                    ["Bill is not in verification queue."]
                );
            }

            // Check separation of duty: verifier ≠ sender
            if ((int) $verifStatus['nSentByUser'] === $verifiedByUser) {
                throw new ForbiddenException(
                    "Verifier cannot be the same operator who created the bill."
                );
            }

            // Check if not already approved/rejected
            if ($verifStatus['nVerificationStatus'] !== 'PENDING') {
                throw new ValidationException(
                    "Bill verification is already " . strtolower($verifStatus['nVerificationStatus']),
                    ["Bill is already " . strtolower($verifStatus['nVerificationStatus']) . "."]
                );
            }

            // Update bill state to PAYMENT_READY (verified → ready for cashier)
            $this->billRepo->updateBillState($billId, 'PAYMENT_READY');
            $this->billRepo->setVerificationStatus($billId, 'VERIFIED');

            // Approve in queue
            $this->verifyRepo->approve($billId, $verifiedByUser);

            return [
                'success' => true,
                'errors' => [],
                'warnings' => [],
            ];
        } catch (ValidationException | NotFoundException | ForbiddenException $e) {
            return [
                'success' => false,
                'errors' => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Reject a bill from verification queue
     * Bill returns to BILLING state for correction
     * Severity levels: MINOR (warning), MAJOR (must correct)
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function rejectBill(
        int $billId,
        int $verifiedByUser,
        string $reason,
        string $severity = 'MEDIUM'
    ): array {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Get verification status
            $verifStatus = $this->verifyRepo->getVerificationStatus($billId);
            if (!$verifStatus) {
                throw new ValidationException(
                    "Bill is not in verification queue.",
                    ["Bill is not in verification queue."]
                );
            }

            // Check separation of duty: verifier ≠ sender
            if ((int) $verifStatus['nSentByUser'] === $verifiedByUser) {
                throw new ForbiddenException(
                    "Verifier cannot be the same operator who created the bill."
                );
            }

            // Validate rejection reason
            if (empty($reason)) {
                throw new ValidationException(
                    "Rejection reason is required.",
                    ["Please provide rejection reason."]
                );
            }

            // Validate severity
            $validSeverities = ['LOW', 'MEDIUM', 'HIGH', 'CRITICAL'];
            if (!in_array($severity, $validSeverities)) {
                $severity = 'MEDIUM';
            }

            // Update bill state: REJECTED → VERIFICATION_REJECTED so biller knows why  [FIX-2026-06-11]
            $this->billRepo->updateBillState($billId, 'VERIFICATION_REJECTED');
            $this->billRepo->setVerificationStatus($billId, 'REJECTED');

            // Reject in queue
            $this->verifyRepo->reject($billId, $verifiedByUser, $reason, $severity);

            $warnings = [];
            if ($severity === 'CRITICAL') {
                $warnings[] = "CRITICAL rejection - bill requires manager review before resubmission.";
            }

            return [
                'success' => true,
                'errors' => [],
                'warnings' => $warnings,
            ];
        } catch (ValidationException | NotFoundException | ForbiddenException $e) {
            return [
                'success' => false,
                'errors' => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Resubmit a rejected bill for verification
     * Biller can correct and resubmit rejected bills
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function resubmitBill(int $billId, int $sentByUser): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Get verification status
            $verifStatus = $this->verifyRepo->getVerificationStatus($billId);
            if (!$verifStatus) {
                throw new ValidationException(
                    "Bill has no verification record.",
                    ["Bill is not in verification system."]
                );
            }

            // Check if rejected
            if ($verifStatus['nVerificationStatus'] !== 'REJECTED') {
                throw new ValidationException(
                    "Only rejected bills can be resubmitted.",
                    ["Bill status is " . strtolower($verifStatus['nVerificationStatus']) . ", not REJECTED."]
                );
            }

            // Change bill state back to IN_VERIFICATION
            $this->billRepo->updateBillState($billId, 'IN_VERIFICATION');

            // Resubmit
            $this->verifyRepo->resubmit($billId, $sentByUser);

            return [
                'success' => true,
                'errors' => [],
                'warnings' => ["Bill resubmitted for verification."],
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
     * Get all pending verification queue items
     * @return array ['queue' => [...], 'count' => int]
     */
    public function getVerificationQueue(int $page = 1, int $perPage = 25): array
    {
        try {
            $result = $this->verifyRepo->getQueue('PENDING', $page, $perPage);

            return [
                'queue' => $result['data'] ?? [],
                'total' => $result['total'] ?? 0,
                'page' => $page,
                'per_page' => $perPage,
            ];
        } catch (\Exception $e) {
            error_log('getVerificationQueue ERROR: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
            return [
                'queue' => [],
                'total' => 0,
                'page' => $page,
                'per_page' => $perPage,
            ];
        }
    }

    /**
     * Get queue item count
     * @return int
     */
    public function getPendingCount(): int
    {
        try {
            return $this->verifyRepo->getQueueCount('PENDING');
        } catch (\Exception $e) {
            return 0;
        }
    }
}
