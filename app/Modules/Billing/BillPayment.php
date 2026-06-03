<?php
// app/Modules/Billing/BillPayment.php

namespace App\Modules\Billing;

class BillPayment
{
    // ─── Properties ───────────────────────────────────────────────
    public ?int    $nPaymentId     = null;
    public ?int    $nBillId        = null;
    public string  $ePaymentMode   = 'cash';  // cash|card|upi|credit|cheque
    public float   $dAmount        = 0.00;
    public ?string $sTransactionId = null;
    public ?string $dCreatedAt     = null;

    // ─── Enum definition ──────────────────────────────────────────
    public const PAYMENT_MODES = ['cash', 'card', 'upi', 'credit', 'cheque'];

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
            'nPaymentId'     => $this->nPaymentId,
            'nBillId'        => $this->nBillId,
            'ePaymentMode'   => $this->ePaymentMode,
            'dAmount'        => $this->dAmount,
            'sTransactionId' => $this->sTransactionId,
            'dCreatedAt'     => $this->dCreatedAt,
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

        // ePaymentMode: must be defined enum value
        if (!in_array($this->ePaymentMode, self::PAYMENT_MODES, true)) {
            $errors['ePaymentMode'] = 'Invalid payment mode. Allowed: '
                . implode(', ', self::PAYMENT_MODES) . '.';
        }

        // dAmount: required, strictly greater than zero
        if (!is_numeric($this->dAmount) || (float)$this->dAmount <= 0) {
            $errors['dAmount'] = 'Payment amount must be greater than zero.';
        }

        // sTransactionId: required for non-cash modes, max 100 chars
        if (empty($errors['ePaymentMode']) && $this->ePaymentMode !== 'cash') {
            if (empty(trim((string)$this->sTransactionId))) {
                $errors['sTransactionId'] = 'Transaction ID is required for '
                    . $this->ePaymentMode . ' payments.';
            } elseif (strlen($this->sTransactionId) > 100) {
                $errors['sTransactionId'] = 'Transaction ID must not exceed 100 characters.';
            }
        }

        // dCreatedAt: required on create, must be valid datetime
        if (!$isUpdate) {
            if (empty($this->dCreatedAt)) {
                $errors['dCreatedAt'] = 'Payment timestamp is required.';
            } elseif (strtotime($this->dCreatedAt) === false) {
                $errors['dCreatedAt'] = 'Payment timestamp is not a valid datetime.';
            }
        }

        return $errors;
    }
}