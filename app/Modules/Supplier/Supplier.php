<?php
// app/Modules/Supplier/Supplier.php

declare(strict_types=1);

namespace App\Modules\Supplier;

/**
 * Supplier Model
 *
 * Represents one row from tbl_suppliers.
 * Getters / setters / helpers only — zero DB calls, zero business logic.
 *
 * nStatus tri-state (per PM-02 spec):
 *   1 = active   (default)
 *   2 = inactive (manually disabled — can be reactivated)
 *   3 = deleted  (soft-deleted — never returned in any query)
 */
class Supplier
{
    // ── Status constants ──────────────────────────────────────────────────────
    public const STATUS_ACTIVE   = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_DELETED  = 3;   // soft-delete only — never hard DELETE

    // ── Properties (mirror tbl_suppliers columns exactly) ─────────────────────
    public int     $nId             = 0;
    public int     $nClinicId       = 0;
    public int     $nStatus         = self::STATUS_ACTIVE;
    public string  $vSupplierName   = '';
    public ?string $vContactPerson  = null;
    public string  $vPhone          = '';
    public ?string $vAlternatePhone = null;
    public ?string $vEmail          = null;
    public ?string $vAddress        = null;
    public ?string $vCity           = null;
    public ?string $vState          = null;
    public ?string $vPincode        = null;
    public ?string $vGstin          = null;
    public string  $vDrugLicenceNo  = '';
    public ?string $vPanNo          = null;
    public int     $nCreditDays     = 30;
    public float   $nCreditLimit    = 0.00;
    public ?string $dCreatedAt      = null;
    public ?string $dUpdatedAt      = null;
    public ?int    $nCreatedBy      = null;
    public ?int    $nUpdatedBy      = null;

    // ── Hydration ─────────────────────────────────────────────────────────────

    /**
     * Build a Supplier object from a DB row (associative array).
     * Unknown keys are silently ignored — safe against SELECT * if it ever slips in.
     */
    public static function fromArray(array $row): self
    {
        $obj = new self();
        foreach ($row as $key => $value) {
            if (property_exists($obj, $key)) {
                $obj->{$key} = $value;
            }
        }
        return $obj;
    }

    /**
     * Export to plain array — used by AuditLogService::log() aOldValue/aNewValue.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'nId'             => $this->nId,
            'nClinicId'       => $this->nClinicId,
            'nStatus'         => $this->nStatus,
            'vSupplierName'   => $this->vSupplierName,
            'vContactPerson'  => $this->vContactPerson,
            'vPhone'          => $this->vPhone,
            'vAlternatePhone' => $this->vAlternatePhone,
            'vEmail'          => $this->vEmail,
            'vCity'           => $this->vCity,
            'vState'          => $this->vState,
            'vGstin'          => $this->vGstin,
            'vDrugLicenceNo'  => $this->vDrugLicenceNo,
            'nCreditDays'     => $this->nCreditDays,
            'nCreditLimit'    => $this->nCreditLimit,
        ];
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    public function isActive(): bool
    {
        return $this->nStatus === self::STATUS_ACTIVE;
    }

    public function isInactive(): bool
    {
        return $this->nStatus === self::STATUS_INACTIVE;
    }

    public function statusLabel(): string
    {
        return match ($this->nStatus) {
            self::STATUS_ACTIVE   => 'Active',
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_DELETED  => 'Deleted',
            default               => 'Unknown',
        };
    }

    /**
     * CSS badge class for views — matches the project design tokens.
     * green = active, orange = inactive, red = deleted
     */
    public function statusBadgeClass(): string
    {
        return match ($this->nStatus) {
            self::STATUS_ACTIVE   => 'badge-active',
            self::STATUS_INACTIVE => 'badge-inactive',
            default               => 'badge-deleted',
        };
    }
}