<?php
// app/Modules/Billing/BillPayment.php

namespace App\Modules\Billing;

class BillPayment
{
    // ─── Properties (aligned to tbl_bill_payments columns) ────────
    public ?int    $nId               = null;
    public ?int    $nBillId           = null;
    public string  $nPaymentMode      = 'CASH';  // CASH|CARD|UPI|NEFT|CHEQUE|WALLET
    public float   $nAmountPaid       = 0.00;
    public ?string $vReferenceNumber  = null;
    public ?int    $nCollectedByUser  = null;
    public ?string $vNotes            = null;
    public ?string $dCreatedAt        = null;

    // ─── Enum definition (matches DB enum — uppercase) ────────────
    public const PAYMENT_MODES = ['CASH', 'CARD', 'UPI', 'NEFT', 'CHEQUE', 'WALLET'];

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
            'nId'              => $this->nId,
            'nBillId'          => $this->nBillId,
            'nPaymentMode'     => $this->nPaymentMode,
            'nAmountPaid'      => $this->nAmountPaid,
            'vReferenceNumber' => $this->vReferenceNumber,
            'nCollectedByUser' => $this->nCollectedByUser,
            'vNotes'           => $this->vNotes,
            'dCreatedAt'       => $this->dCreatedAt,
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

        // nPaymentMode: must be defined enum value (uppercase)
        if (!in_array($this->nPaymentMode, self::PAYMENT_MODES, true)) {
            $errors['nPaymentMode'] = 'Invalid payment mode. Allowed: '
                . implode(', ', self::PAYMENT_MODES) . '.';
        }

        // nAmountPaid: required, strictly greater than zero
        if (!is_numeric($this->nAmountPaid) || (float)$this->nAmountPaid <= 0) {
            $errors['nAmountPaid'] = 'Payment amount must be greater than zero.';
        }

        // vReferenceNumber: required for non-CASH modes, max 100 chars
        if (empty($errors['nPaymentMode']) && $this->nPaymentMode !== 'CASH') {
            if (empty(trim((string)$this->vReferenceNumber))) {
                $errors['vReferenceNumber'] = 'Reference number is required for '
                    . $this->nPaymentMode . ' payments.';
            } elseif (strlen($this->vReferenceNumber) > 100) {
                $errors['vReferenceNumber'] = 'Reference number must not exceed 100 characters.';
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