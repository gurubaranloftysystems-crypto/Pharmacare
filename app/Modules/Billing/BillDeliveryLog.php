<?php
// app/Modules/Billing/BillDeliveryLog.php

namespace App\Modules\Billing;

class BillDeliveryLog
{
    // ─── Properties ───────────────────────────────────────────────
    public ?int    $nDeliveryId          = null;
    public ?int    $nBillId              = null;
    public ?int    $nVerifiedByUser      = null;
    public string  $eDeliveryStatus      = 'pending';  // pending|delivered|discrepancy
    public int     $nItemsVerifiedCount  = 0;
    public int     $nItemsBillCount      = 0;
    public ?string $sVerificationNotes   = null;

    // ─── Enum definition ──────────────────────────────────────────
    public const DELIVERY_STATUSES = ['pending', 'delivered', 'discrepancy'];

    // ─── Constructor ──────────────────────────────────────────────
    public function __construct(array $data = [])
    {
        foreach ($data as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    // ─── isDelivered() ────────────────────────────────────────────
    public function isDelivered(): bool
    {
        return $this->eDeliveryStatus === 'delivered';
    }

    // ─── hasDiscrepancy() ─────────────────────────────────────────
    /**
     * Returns true if verified count does not match billed count.
     * Operates on current property values — status enum is not consulted,
     * allowing the Service to detect discrepancy before committing status.
     */
    public function hasDiscrepancy(): bool
    {
        return $this->nItemsVerifiedCount !== $this->nItemsBillCount;
    }

    // ─── toArray() ────────────────────────────────────────────────
    public function toArray(): array
    {
        return [
            'nDeliveryId'         => $this->nDeliveryId,
            'nBillId'             => $this->nBillId,
            'nVerifiedByUser'     => $this->nVerifiedByUser,
            'eDeliveryStatus'     => $this->eDeliveryStatus,
            'nItemsVerifiedCount' => $this->nItemsVerifiedCount,
            'nItemsBillCount'     => $this->nItemsBillCount,
            'sVerificationNotes'  => $this->sVerificationNotes,
        ];
    }

    // ─── validate() ───────────────────────────────────────────────
    /**
     * Uniqueness of nBillId enforced at Service layer via Repository.
     *
     * @param  bool $isUpdate
     * @return array<string, string>
     */
    public function validate(bool $isUpdate = false): array
    {
        $errors = [];

        // nBillId: required, positive integer
        if (!$isUpdate || $this->nBillId !== null) {
            if (empty($this->nBillId) || !is_numeric($this->nBillId) || (int)$this->nBillId <= 0) {
                $errors['nBillId'] = 'A valid bill reference is required.';
            }
        }

        // nVerifiedByUser: required, positive integer
        if (!$isUpdate || $this->nVerifiedByUser !== null) {
            if (empty($this->nVerifiedByUser) || !is_numeric($this->nVerifiedByUser) || (int)$this->nVerifiedByUser <= 0) {
                $errors['nVerifiedByUser'] = 'A valid verifying user reference is required.';
            }
        }

        // eDeliveryStatus: must be defined enum value
        if (!in_array($this->eDeliveryStatus, self::DELIVERY_STATUSES, true)) {
            $errors['eDeliveryStatus'] = 'Invalid delivery status. Allowed: '
                . implode(', ', self::DELIVERY_STATUSES) . '.';
        }

        // nItemsBillCount: non-negative integer
        if (!is_numeric($this->nItemsBillCount) || (int)$this->nItemsBillCount < 0) {
            $errors['nItemsBillCount'] = 'Billed item count must be a non-negative integer.';
        }

        // nItemsVerifiedCount: non-negative integer
        if (!is_numeric($this->nItemsVerifiedCount) || (int)$this->nItemsVerifiedCount < 0) {
            $errors['nItemsVerifiedCount'] = 'Verified item count must be a non-negative integer.';
        }

        // Cross-field: verified count must not exceed billed count
        if (
            empty($errors['nItemsVerifiedCount']) &&
            empty($errors['nItemsBillCount']) &&
            (int)$this->nItemsVerifiedCount > (int)$this->nItemsBillCount
        ) {
            $errors['nItemsVerifiedCount'] = 'Verified item count ('
                . $this->nItemsVerifiedCount
                . ') cannot exceed billed item count ('
                . $this->nItemsBillCount . ').';
        }

        // eDeliveryStatus consistency with item counts
        if (empty($errors['eDeliveryStatus']) && empty($errors['nItemsVerifiedCount']) && empty($errors['nItemsBillCount'])) {
            if ($this->eDeliveryStatus === 'delivered' && $this->hasDiscrepancy()) {
                $errors['eDeliveryStatus'] = 'Status cannot be delivered when verified count differs from billed count.';
            }
            if ($this->eDeliveryStatus === 'discrepancy' && !$this->hasDiscrepancy()) {
                $errors['eDeliveryStatus'] = 'Status cannot be discrepancy when verified count matches billed count.';
            }
        }

        // sVerificationNotes: optional, max 1000 chars if provided
        if ($this->sVerificationNotes !== null && strlen($this->sVerificationNotes) > 1000) {
            $errors['sVerificationNotes'] = 'Verification notes must not exceed 1000 characters.';
        }

        return $errors;
    }
}