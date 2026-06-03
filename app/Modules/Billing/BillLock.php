<?php
// app/Modules/Billing/BillLock.php

namespace App\Modules\Billing;

class BillLock
{
    // ─── Properties ───────────────────────────────────────────────
    public ?int    $nLockId       = null;
    public ?int    $nBillId       = null;
    public ?int    $nLockedByUser = null;
    public ?string $dLockedAt     = null;
    public ?int    $nCounterId    = null;
    public ?string $sLockReason   = null;
    public bool    $bIsActive     = true;

    // ─── Constructor ──────────────────────────────────────────────
    public function __construct(array $data = [])
    {
        foreach ($data as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    // ─── isExpired() ──────────────────────────────────────────────
    /**
     * Returns true if the lock was acquired more than $timeoutMinutes ago.
     * A lock with no dLockedAt is treated as expired (defensive default).
     */
    public function isExpired(int $timeoutMinutes): bool
    {
        if (empty($this->dLockedAt)) {
            return true;
        }

        $lockedAt  = strtotime($this->dLockedAt);
        $expiresAt = $lockedAt + ($timeoutMinutes * 60);

        return time() > $expiresAt;
    }

    // ─── canRetrieve() ────────────────────────────────────────────
    /**
     * Returns true if $userId may take control of this bill.
     * Allowed when:
     *   - Lock belongs to $userId  (owner always can retrieve), OR
     *   - Lock is expired          (stale lock, anyone may claim)
     *
     * bIsActive is intentionally NOT checked here —
     * an inactive lock is already released; Service should not
     * call canRetrieve() on an inactive lock, but if it does,
     * isExpired() with timeout=0 would return true defensively.
     *
     * @param  int $userId       ID of the user attempting retrieval
     * @param  int $timeoutMinutes  Lock expiry window (passed from Service/config)
     */
    public function canRetrieve(int $userId, int $timeoutMinutes): bool
    {
        return $this->nLockedByUser === $userId
            || $this->isExpired($timeoutMinutes);
    }

    // ─── toArray() ────────────────────────────────────────────────
    public function toArray(): array
    {
        return [
            'nLockId'       => $this->nLockId,
            'nBillId'       => $this->nBillId,
            'nLockedByUser' => $this->nLockedByUser,
            'dLockedAt'     => $this->dLockedAt,
            'nCounterId'    => $this->nCounterId,
            'sLockReason'   => $this->sLockReason,
            'bIsActive'     => $this->bIsActive,
        ];
    }

    // ─── validate() ───────────────────────────────────────────────
    /**
     * @param  bool          $isUpdate
     * @param  BillLock|null $existingLock  Active lock already on this bill (from Repository).
     *                                      If provided and held by a different user, reports conflict.
     * @return array<string, string>
     */
    public function validate(bool $isUpdate = false, ?BillLock $existingLock = null): array
    {
        $errors = [];

        // nBillId: required, positive integer
        if (!$isUpdate || $this->nBillId !== null) {
            if (empty($this->nBillId) || !is_numeric($this->nBillId) || (int)$this->nBillId <= 0) {
                $errors['nBillId'] = 'A valid bill reference is required.';
            }
        }

        // nBillId uniqueness: conflict only if existing active lock belongs to another user
        if (empty($errors['nBillId']) && $existingLock !== null) {
            if (
                $existingLock->bIsActive
                && $existingLock->nLockedByUser !== $this->nLockedByUser
            ) {
                $errors['nBillId'] = 'This bill is already locked by another user (User #'
                    . $existingLock->nLockedByUser . ').';
            }
        }

        // nLockedByUser: required, positive integer
        if (!$isUpdate || $this->nLockedByUser !== null) {
            if (empty($this->nLockedByUser) || !is_numeric($this->nLockedByUser) || (int)$this->nLockedByUser <= 0) {
                $errors['nLockedByUser'] = 'A valid user reference is required.';
            }
        }

        // nCounterId: optional, but must be positive if provided
        if ($this->nCounterId !== null && (int)$this->nCounterId <= 0) {
            $errors['nCounterId'] = 'Invalid counter reference.';
        }

        // sLockReason: optional, max 255 chars if provided
        if ($this->sLockReason !== null && strlen($this->sLockReason) > 255) {
            $errors['sLockReason'] = 'Lock reason must not exceed 255 characters.';
        }

        // dLockedAt: required on create, must be valid datetime if provided
        if (!$isUpdate) {
            if (empty($this->dLockedAt)) {
                $errors['dLockedAt'] = 'Lock timestamp is required.';
            } elseif (strtotime($this->dLockedAt) === false) {
                $errors['dLockedAt'] = 'Lock timestamp is not a valid datetime.';
            }
        }

        return $errors;
    }
}