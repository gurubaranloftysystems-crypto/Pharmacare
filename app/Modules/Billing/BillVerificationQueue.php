<?php
// app/Modules/Billing/BillVerificationQueue.php

namespace App\Modules\Billing;

class BillVerificationQueue
{
    // ─── Properties ───────────────────────────────────────────────
    public ?int    $nVerificationId   = null;
    public ?int    $nBillId           = null;
    public ?int    $nSentByUser       = null;
    public ?string $dSentAt           = null;
    public ?int    $nVerifiedByUser   = null;
    public string  $eVerificationStatus = 'pending';  // pending|approved|rejected
    public ?string $sRejectionReason  = null;

    // ─── Enum definition ──────────────────────────────────────────
    public const VERIFICATION_STATUSES = ['pending', 'approved', 'rejected'];

    // ─── Constructor ──────────────────────────────────────────────
    public function __construct(array $data = [])
    {
        foreach ($data as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    // ─── isApproved() ─────────────────────────────────────────────
    public function isApproved(): bool
    {
        return $this->eVerificationStatus === 'approved';
    }

    // ─── isRejected() ─────────────────────────────────────────────
    public function isRejected(): bool
    {
        return $this->eVerificationStatus === 'rejected';
    }

    // ─── toArray() ────────────────────────────────────────────────
    public function toArray(): array
    {
        return [
            'nVerificationId'    => $this->nVerificationId,
            'nBillId'            => $this->nBillId,
            'nSentByUser'        => $this->nSentByUser,
            'dSentAt'            => $this->dSentAt,
            'nVerifiedByUser'    => $this->nVerifiedByUser,
            'eVerificationStatus'=> $this->eVerificationStatus,
            'sRejectionReason'   => $this->sRejectionReason,
        ];
    }

    // ─── validate() ───────────────────────────────────────────────
    /**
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

        // nSentByUser: required on create, positive integer
        if (!$isUpdate || $this->nSentByUser !== null) {
            if (empty($this->nSentByUser) || !is_numeric($this->nSentByUser) || (int)$this->nSentByUser <= 0) {
                $errors['nSentByUser'] = 'A valid sending user reference is required.';
            }
        }

        // dSentAt: required on create, must be valid datetime
        if (!$isUpdate) {
            if (empty($this->dSentAt)) {
                $errors['dSentAt'] = 'Sent timestamp is required.';
            } elseif (strtotime($this->dSentAt) === false) {
                $errors['dSentAt'] = 'Sent timestamp is not a valid datetime.';
            }
        }

        // eVerificationStatus: must be defined enum value
        if (!in_array($this->eVerificationStatus, self::VERIFICATION_STATUSES, true)) {
            $errors['eVerificationStatus'] = 'Invalid verification status. Allowed: '
                . implode(', ', self::VERIFICATION_STATUSES) . '.';
        }

        // nVerifiedByUser: required only when status is approved or rejected
        if (
            in_array($this->eVerificationStatus, ['approved', 'rejected'], true)
            && (empty($this->nVerifiedByUser) || (int)$this->nVerifiedByUser <= 0)
        ) {
            $errors['nVerifiedByUser'] = 'A verifying user is required when status is approved or rejected.';
        }

        // sRejectionReason: required when rejected, max 500 chars
        if ($this->eVerificationStatus === 'rejected') {
            if (empty(trim((string)$this->sRejectionReason))) {
                $errors['sRejectionReason'] = 'Rejection reason is required when status is rejected.';
            } elseif (strlen($this->sRejectionReason) > 500) {
                $errors['sRejectionReason'] = 'Rejection reason must not exceed 500 characters.';
            }
        }

        // sRejectionReason must be null/empty when not rejected
        if (
            $this->eVerificationStatus !== 'rejected'
            && !empty($this->sRejectionReason)
        ) {
            $errors['sRejectionReason'] = 'Rejection reason must only be set when status is rejected.';
        }

        return $errors;
    }
}