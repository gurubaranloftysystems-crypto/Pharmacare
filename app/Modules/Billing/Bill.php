<?php
// app/Modules/Billing/Bill.php

namespace App\Modules\Billing;

class Bill
{
    // ─── Properties ───────────────────────────────────────────────
    public ?int    $nBillId        = null;
    public ?string $nBillNumber    = null;
    public ?int    $nCustomerId    = null;
    public string  $eBillStatus    = 'draft';       // draft|confirmed|cancelled
    public float   $dPendingAmount = 0.00;
    public string  $ePaymentStatus = 'unpaid';      // unpaid|partial|paid
    public ?string $dCreatedAt     = null;
    public ?string $dSavedAt       = null;

    // ─── Enum definitions ─────────────────────────────────────────
    public const BILL_STATUSES = ['draft', 'confirmed', 'cancelled'];
    public const PAYMENT_STATUSES = ['unpaid', 'partial', 'paid'];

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
            'nBillId'        => $this->nBillId,
            'nBillNumber'    => $this->nBillNumber,
            'nCustomerId'    => $this->nCustomerId,
            'eBillStatus'    => $this->eBillStatus,
            'dPendingAmount' => $this->dPendingAmount,
            'ePaymentStatus' => $this->ePaymentStatus,
            'dCreatedAt'     => $this->dCreatedAt,
            'dSavedAt'       => $this->dSavedAt,
        ];
    }

    // ─── validate() ───────────────────────────────────────────────
    /**
     * Validates entity fields.
     * Uniqueness of nBillNumber is enforced at Service layer (DB check).
     * Returns array of errors; empty array = valid.
     *
     * @param  bool  $isUpdate  Skip required-field checks on partial update
     * @return array<string, string>
     */
    public function validate(bool $isUpdate = false): array
    {
        $errors = [];

        // bill_number: required, string, max 50
        if (!$isUpdate || $this->nBillNumber !== null) {
            if (empty(trim((string)$this->nBillNumber))) {
                $errors['nBillNumber'] = 'Bill number is required.';
            } elseif (strlen($this->nBillNumber) > 50) {
                $errors['nBillNumber'] = 'Bill number must not exceed 50 characters.';
            }
        }

        // nCustomerId: required positive integer
        if (!$isUpdate || $this->nCustomerId !== null) {
            if (empty($this->nCustomerId) || !is_numeric($this->nCustomerId) || (int)$this->nCustomerId <= 0) {
                $errors['nCustomerId'] = 'A valid customer is required.';
            }
        }

        // eBillStatus: must be defined enum value
        if (!in_array($this->eBillStatus, self::BILL_STATUSES, true)) {
            $errors['eBillStatus'] = 'Invalid bill status. Allowed: ' . implode(', ', self::BILL_STATUSES) . '.';
        }

        // ePaymentStatus: must be defined enum value
        if (!in_array($this->ePaymentStatus, self::PAYMENT_STATUSES, true)) {
            $errors['ePaymentStatus'] = 'Invalid payment status. Allowed: ' . implode(', ', self::PAYMENT_STATUSES) . '.';
        }

        // dPendingAmount: non-negative numeric
        if (!is_numeric($this->dPendingAmount) || (float)$this->dPendingAmount < 0) {
            $errors['dPendingAmount'] = 'Pending amount must be a non-negative number.';
        }

        return $errors;
    }
}