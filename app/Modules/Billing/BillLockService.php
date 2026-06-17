<?php
// File: app/Modules/Billing/BillLockService.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Exceptions\{ValidationException, NotFoundException, ForbiddenException};

class BillLockService
{
    private BillLockRepository $lockRepo;
    private BillingRepository $billRepo;
    private int $tenantId;
    private const LOCK_TIMEOUT_MINUTES = 240; // 4 hours default

    public function __construct(
        int $tenantId,
        BillLockRepository $lockRepo,
        BillingRepository $billRepo
    ) {
        $this->tenantId = $tenantId;
        $this->lockRepo = $lockRepo;
        $this->billRepo = $billRepo;
    }

    /**
     * Lock a bill (operator isolation - HELD state)
     * @return array ['success' => bool, 'errors' => [], 'warnings' => []]
     */
    public function lockBill(int $billId, int $userId, string $reason, int $counterId = 1): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            // Check if already locked
            if ($this->lockRepo->isLocked($billId)) {
                throw new ValidationException(
                    "Bill is already locked by another operator.",
                    ["Bill is already locked."]
                );
            }

            // Change bill state to HELD
            $this->billRepo->updateBillState($billId, 'HELD');

            // Create lock record
            $this->lockRepo->lock($billId, $userId, $counterId, $reason);

            return [
                'success' => true,
                'errors' => [],
                'warnings' => [],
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
     * Determine the state to revert a HELD bill to.
     * Bills with a non-zero total have items → BILLING.
     * Empty bills (grand total = 0) go to DRAFT.
     */
    private function revertState(array $bill): string
    {
        $grandTotal = (float) ($bill['nGrandTotal'] ?? 0);
        return $grandTotal > 0 ? 'BILLING' : 'DRAFT';
    }

    /**
     * Unlock a bill (release from HELD state)
     * Original operator or manager can unlock.
     * Gracefully handles bills that are HELD but have no lock record
     * (e.g. from partial failures in older code).
     * @return array ['success' => bool, 'bill' => array|null, 'errors' => [], 'warnings' => []]
     */
    public function unlockBill(int $billId, int $userId): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            $hasLock = $this->lockRepo->isLocked($billId);

            if ($hasLock) {
                // Check ownership
                if (!$this->canRetrieveLocked($billId, $userId)) {
                    throw new ForbiddenException(
                        "Only original operator or manager can unlock this bill."
                    );
                }
                // Release lock record
                $this->lockRepo->unlock($billId, $userId);
            }
            // If no lock record exists (orphaned HELD bill), allow retrieval silently.

            // Revert bill state: BILLING if has items, else DRAFT
            $revertTo = $this->revertState($bill);
            $this->billRepo->updateBillState($billId, $revertTo);

            // Reload bill after state change
            $updatedBill = $this->billRepo->getById($billId);

            return [
                'success'  => true,
                'bill'     => $updatedBill,
                'errors'   => [],
                'warnings' => $hasLock ? [] : ['Bill had no lock record — retrieved as orphaned HELD bill.'],
            ];
        } catch (NotFoundException | ForbiddenException $e) {
            return [
                'success'  => false,
                'bill'     => null,
                'errors'   => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Check if a user can retrieve a locked bill.
     * Returns true when: (a) no lock record exists, or (b) user is the original locker.
     * Manager override is checked separately in the controller.
     * @return bool
     */
    public function canRetrieveLocked(int $billId, int $userId): bool
    {
        $lockedBy = $this->lockRepo->getLockedBy($billId);

        // No lock record → bill is orphaned-HELD; anyone can retrieve
        if ($lockedBy === null) {
            return true;
        }

        // Original operator can retrieve
        return $lockedBy === $userId;
    }

    /**
     * Manager override - unlock bill with audit logging.
     * Gracefully handles bills with no lock record.
     * Should only be called after permission check in controller.
     * @return array ['success' => bool, 'bill' => array|null, 'errors' => [], 'warnings' => []]
     */
    public function overrideLock(int $billId, int $managerId): array
    {
        try {
            // Verify bill exists
            $bill = $this->billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found.");
            }

            $hasLock = $this->lockRepo->isLocked($billId);
            if ($hasLock) {
                // Release lock by manager
                $this->lockRepo->releaseLockByManager($billId, $managerId);
            }

            // Revert bill state
            $revertTo = $this->revertState($bill);
            $this->billRepo->updateBillState($billId, $revertTo);

            $updatedBill = $this->billRepo->getById($billId);

            return [
                'success'  => true,
                'bill'     => $updatedBill,
                'errors'   => [],
                'warnings' => ["Manager override: Bill unlocked by manager $managerId"],
            ];
        } catch (NotFoundException $e) {
            return [
                'success'  => false,
                'bill'     => null,
                'errors'   => [$e->getMessage()],
                'warnings' => [],
            ];
        }
    }

    /**
     * Get expired locks (for cleanup/auto-release)
     * Locks older than timeout minutes are considered expired
     * @param int $timeoutMinutes Default 240 (4 hours)
     * @return array ['locks' => [...], 'count' => int]
     */
    public function getExpiredLocks(int $timeoutMinutes = self::LOCK_TIMEOUT_MINUTES): array
    {
        try {
            $allLocks = $this->lockRepo->getActiveLocks();
            $now = new \DateTime();
            $expired = [];

            foreach ($allLocks as $lock) {
                $lockedAt = new \DateTime($lock['dLockedAt']);
                $interval = $lockedAt->diff($now);
                $minutesLocked = ($interval->days * 24 * 60) + ($interval->h * 60) + $interval->i;

                if ($minutesLocked >= $timeoutMinutes) {
                    $expired[] = [
                        'nBillId' => $lock['nBillId'],
                        'nLockedByUser' => $lock['nLockedByUser'],
                        'dLockedAt' => $lock['dLockedAt'],
                        'minutesLocked' => $minutesLocked,
                    ];
                }
            }

            return [
                'locks' => $expired,
                'count' => count($expired),
            ];
        } catch (\Exception $e) {
            return [
                'locks' => [],
                'count' => 0,
            ];
        }
    }

    /**
     * Auto-release expired locks (called by cron or cleanup job)
     * @return array ['released' => int, 'errors' => []]
     */
    public function releaseExpiredLocks(int $timeoutMinutes = self::LOCK_TIMEOUT_MINUTES): array
    {
        try {
            $expired = $this->getExpiredLocks($timeoutMinutes);
            $released = 0;
            $errors = [];

            foreach ($expired['locks'] as $lock) {
                try {
                    // Revert bill state
                    $this->billRepo->updateBillState($lock['nBillId'], 'DRAFT');
                    
                    // Release lock
                    $this->lockRepo->unlock($lock['nBillId'], 0); // 0 = system auto-release

                    $released++;
                } catch (\Exception $e) {
                    $errors[] = "Failed to release lock for bill {$lock['nBillId']}: " . $e->getMessage();
                }
            }

            return [
                'released' => $released,
                'errors' => $errors,
            ];
        } catch (\Exception $e) {
            return [
                'released' => 0,
                'errors' => [$e->getMessage()],
            ];
        }
    }
}
