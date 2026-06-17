<?php
// app/Modules/Expiry/ExpiryActionModel.php
declare(strict_types=1);

namespace App\Modules\Expiry;

/**
 * ExpiryActionModel — value object representing one tbl_expiry_action_log row.
 * Insert-only. No updates or deletes ever.
 * Mirrors the BatchModel pattern from Inventory.
 */
class ExpiryActionModel
{
    // ── vActionType enum values ───────────────────────────────────────────────
    public const ACTION_WRITE_OFF       = 'write_off';
    public const ACTION_SUPPLIER_RETURN = 'supplier_return';
    public const ACTION_QUARANTINE      = 'quarantine';

    // ── All valid action types ────────────────────────────────────────────────
    public static function validActionTypes(): array
    {
        return [
            self::ACTION_WRITE_OFF,
            self::ACTION_SUPPLIER_RETURN,
            self::ACTION_QUARANTINE,
        ];
    }

    // ── Human-readable label ──────────────────────────────────────────────────
    public static function actionLabel(string $type): string
    {
        return match ($type) {
            self::ACTION_WRITE_OFF       => 'Write Off',
            self::ACTION_SUPPLIER_RETURN => 'Return to Supplier',
            self::ACTION_QUARANTINE      => 'Quarantine',
            default                      => ucfirst(str_replace('_', ' ', $type)),
        };
    }

    // ── CSS badge class for action type ──────────────────────────────────────
    public static function actionBadgeClass(string $type): string
    {
        return match ($type) {
            self::ACTION_WRITE_OFF       => 'cx',
            self::ACTION_SUPPLIER_RETURN => 'ip',
            self::ACTION_QUARANTINE      => 'cd',
            default                      => 'ci',
        };
    }

    // ── Tier helpers (mirrors BatchModel::stockState but for expiry display) ──

    public static function expiryTier(int $daysLeft): string
    {
        if ($daysLeft < 0)  return 'expired';
        if ($daysLeft <= 30) return '30day';
        if ($daysLeft <= 60) return '60day';
        if ($daysLeft <= 90) return '90day';
        return 'ok';
    }

    public static function tierLabel(string $tier): string
    {
        return match ($tier) {
            'expired' => 'Expired',
            '30day'   => '≤ 30 Days',
            '60day'   => '≤ 60 Days',
            '90day'   => '≤ 90 Days',
            default   => 'OK',
        };
    }

    public static function tierBadgeClass(string $tier): string
    {
        return match ($tier) {
            'expired' => 'tier-exp',
            '30day'   => 'tier-30',
            '60day'   => 'tier-60',
            '90day'   => 'tier-90',
            default   => '',
        };
    }

    public static function tierRowClass(string $tier): string
    {
        return match ($tier) {
            'expired' => 'row-exp',
            '30day'   => 'row-red',
            '60day'   => 'row-amber',
            '90day'   => 'row-amber',
            default   => 'row-ok',
        };
    }

    public static function daysClass(string $tier): string
    {
        return match ($tier) {
            'expired' => 'exp',
            '30day'   => 'd30',
            '60day'   => 'd60',
            '90day'   => 'd90',
            default   => '',
        };
    }

    // ── Disposal method options for the form dropdown ─────────────────────────
    public static function disposalMethods(): array
    {
        return [
            'Incinerated',
            'Written Off — Damage',
            'Written Off — Expired',
            'Donated',
            'Other',
        ];
    }

    // ── Validate a disposal action input array ────────────────────────────────
    public static function validate(array $input): array
    {
        $errors = [];

        $batchId    = (int)    ($input['nBatchId']        ?? 0);
        $drugId     = (int)    ($input['nDrugId']         ?? 0);
        $actionType = (string) ($input['vActionType']     ?? '');
        $qty        = (float)  ($input['nQtyActioned']    ?? 0);
        $method     = (string) ($input['vDisposalMethod'] ?? '');
        $notes      = (string) ($input['vNotes']          ?? '');
        $isColdChain= (int)    ($input['nColdChain']      ?? 0);

        if ($batchId <= 0) {
            $errors['nBatchId'] = 'Batch is required.';
        }
        if ($drugId <= 0) {
            $errors['nDrugId'] = 'Drug is required.';
        }
        if (!in_array($actionType, self::validActionTypes(), true)) {
            $errors['vActionType'] = 'Please select a valid action type.';
        }
        if ($qty <= 0) {
            $errors['nQtyActioned'] = 'Quantity must be greater than zero.';
        }
        if ($actionType === self::ACTION_WRITE_OFF && $method === '') {
            $errors['vDisposalMethod'] = 'Disposal method is required for write-off.';
        }
        if ($isColdChain === 1 && $notes === '') {
            $errors['vNotes'] = 'Temperature log note is mandatory for cold-chain items.';
        }

        return $errors;
    }

    // ── Format stock value for display ────────────────────────────────────────
    public static function formatValue(float $qty, float $rate): string
    {
        $val = $qty * $rate;
        if ($val >= 100000) {
            return '₹' . number_format($val / 100000, 1) . 'L';
        }
        return '₹' . number_format($val, 0);
    }

    // ── Days remaining label ──────────────────────────────────────────────────
    public static function daysLabel(int $daysLeft): string
    {
        if ($daysLeft < 0)  return abs($daysLeft) . 'd ago';
        if ($daysLeft === 0) return 'Today';
        if ($daysLeft === 1) return '1 day';
        return $daysLeft . ' days';
    }

    // Prevent instantiation — constants and statics only
    private function __construct() {}
}