<?php
// app/Modules/Billing/BillItem.php

namespace App\Modules\Billing;

class BillItem
{
    // ─── Properties ───────────────────────────────────────────────
    public ?int   $nBillItemId = null;
    public ?int   $nBillId     = null;
    public ?int   $nDrugId     = null;
    public ?int   $nBatchId    = null;
    public int    $nQuantity   = 0;
    public float  $dRate       = 0.00;
    public float  $dLineTotal  = 0.00;

    // ─── Constructor ──────────────────────────────────────────────
    public function __construct(array $data = [])
    {
        foreach ($data as $key => $value) {
            if (property_exists($this, $key)) {
                $this->$key = $value;
            }
        }
    }

    // ─── calculateLineTotal() ─────────────────────────────────────
    public function calculateLineTotal(): float
    {
        $this->dLineTotal = round((float)$this->nQuantity * (float)$this->dRate, 2);
        return $this->dLineTotal;
    }

    // ─── toArray() ────────────────────────────────────────────────
    public function toArray(): array
    {
        return [
            'nBillItemId' => $this->nBillItemId,
            'nBillId'     => $this->nBillId,
            'nDrugId'     => $this->nDrugId,
            'nBatchId'    => $this->nBatchId,
            'nQuantity'   => $this->nQuantity,
            'dRate'       => $this->dRate,
            'dLineTotal'  => $this->dLineTotal,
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

        // nDrugId: required, positive integer
        if (!$isUpdate || $this->nDrugId !== null) {
            if (empty($this->nDrugId) || !is_numeric($this->nDrugId) || (int)$this->nDrugId <= 0) {
                $errors['nDrugId'] = 'A valid drug is required.';
            }
        }

        // nBatchId: optional but must be positive if provided
        if ($this->nBatchId !== null && ((int)$this->nBatchId <= 0)) {
            $errors['nBatchId'] = 'Invalid batch reference.';
        }

        // nQuantity: required, integer > 0
        if (!is_numeric($this->nQuantity) || (int)$this->nQuantity <= 0) {
            $errors['nQuantity'] = 'Quantity must be greater than zero.';
        }

        // dRate: non-negative numeric
        if (!is_numeric($this->dRate) || (float)$this->dRate < 0) {
            $errors['dRate'] = 'Rate must be a non-negative number.';
        }

        return $errors;
    }
}