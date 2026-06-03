<?php
// app/Modules/Billing/BillCancellation.php

namespace App\Modules\Billing;

class BillCancellation
{
    // ─── Properties ───────────────────────────────────────────────
    public ?int    $nCancellationId    = null;
    public ?int    $nOriginalBillId    = null;
    public ?int    $nReplacementBillId = null;
    public ?string $sCancellationReason = null;
    public ?int    $nCancelledByUser   = null;
    public ?string $dCancelledAt       = null;

    // ─── Constructor ──────────────────────────────────────────────
    public function __construct(array $data = [])
    {
        foreach ($data as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    // ─── toArray() ────────────────────────────────────────────────
    public function toArray(): array
    {
        return [
            'nCancellationId'     => $this->nCancellationId,
            'nOriginalBillId'     => $this->nOriginalBillId,
            'nReplacementBillId'  => $this->nReplacementBillId,
            'sCancellationReason' => $this->sCancellationReason,
            'nCancelledByUser'    => $this->nCancelledByUser,
            'dCancelledAt'        => $this->dCancelledAt,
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

        // nOriginalBillId: required, positive integer
        if (!$isUpdate || $this->nOriginalBillId !== null) {
            if (empty($this->nOriginalBillId) || !is_numeric($this->nOriginalBillId) || (int)$this->nOriginalBillId <= 0) {
                $errors['nOriginalBillId'] = 'A valid original bill reference is required.';
            }
        }

        // nReplacementBillId: required, positive integer
        if (!$isUpdate || $this->nReplacementBillId !== null) {
            if (empty($this->nReplacementBillId) || !is_numeric($this->nReplacementBillId) || (int)$this->nReplacementBillId <= 0) {
                $errors['nReplacementBillId'] = 'A valid replacement bill reference is required.';
            }
        }

        // Cross-field: original and replacement must not be the same bill
        if (
            empty($errors['nOriginalBillId']) &&
            empty($errors['nReplacementBillId']) &&
            (int)$this->nOriginalBillId === (int)$this->nReplacementBillId
        ) {
            $errors['nReplacementBillId'] = 'Replacement bill must be different from the original bill.';
        }

        // nCancelledByUser: required, positive integer
        if (!$isUpdate || $this->nCancelledByUser !== null) {
            if (empty($this->nCancelledByUser) || !is_numeric($this->nCancelledByUser) || (int)$this->nCancelledByUser <= 0) {
                $errors['nCancelledByUser'] = 'A valid cancelling user reference is required.';
            }
        }

        // sCancellationReason: required, max 500 chars
        if (!$isUpdate || $this->sCancellationReason !== null) {
            if (empty(trim((string)$this->sCancellationReason))) {
                $errors['sCancellationReason'] = 'Cancellation reason is required.';
            } elseif (strlen($this->sCancellationReason) > 500) {
                $errors['sCancellationReason'] = 'Cancellation reason must not exceed 500 characters.';
            }
        }

        // dCancelledAt: required on create, must be valid datetime
        if (!$isUpdate) {
            if (empty($this->dCancelledAt)) {
                $errors['dCancelledAt'] = 'Cancellation timestamp is required.';
            } elseif (strtotime($this->dCancelledAt) === false) {
                $errors['dCancelledAt'] = 'Cancellation timestamp is not a valid datetime.';
            }
        }

        return $errors;
    }
}