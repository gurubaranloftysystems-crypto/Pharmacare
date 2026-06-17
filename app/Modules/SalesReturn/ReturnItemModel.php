<?php
// app/Modules/SalesReturn/ReturnItemModel.php
declare(strict_types=1);

namespace App\Modules\SalesReturn;

/**
 * ReturnItemModel — value object for tbl_sale_return_items.
 * Handles condition logic and stock path determination.
 */
class ReturnItemModel
{
    // ── vCondition enum values ────────────────────────────────────────────────
    public const COND_SEALED  = 'Sealed';
    public const COND_USABLE  = 'Usable';
    public const COND_DAMAGED = 'Damaged';
    public const COND_EXPIRED = 'Expired';

    // ── All valid conditions ──────────────────────────────────────────────────
    public static function validConditions(): array
    {
        return [
            self::COND_SEALED,
            self::COND_USABLE,
            self::COND_DAMAGED,
            self::COND_EXPIRED,
        ];
    }

    // ── Stock path determination ──────────────────────────────────────────────

    /**
     * Usable conditions go back to stock.
     * Damaged/Expired go to wastage.
     */
    public static function isUsable(string $condition): bool
    {
        return in_array($condition, [self::COND_SEALED, self::COND_USABLE], true);
    }

    public static function isWastage(string $condition): bool
    {
        return in_array($condition, [self::COND_DAMAGED, self::COND_EXPIRED], true);
    }

    /**
     * Stock adjustment type for wastage path.
     * Expired → 'expired_disposal'; Damaged → 'damage'
     */
    public static function adjustmentType(string $condition): string
    {
        return $condition === self::COND_EXPIRED ? 'expired_disposal' : 'damage';
    }

    // ── Expired batch forces condition to Expired ─────────────────────────────
    // Called after ExpiryAlertService::isExpired() check

    public static function resolveCondition(
        string $userCondition,
        bool   $isBatchExpired
    ): string {
        if ($isBatchExpired) {
            return self::COND_EXPIRED;
        }
        if (!in_array($userCondition, self::validConditions(), true)) {
            return self::COND_USABLE; // safe default
        }
        return $userCondition;
    }

    // ── Refund amount for one item ────────────────────────────────────────────

    public static function computeRefundAmt(
        float  $qtyReturned,
        float  $sellingPrice
    ): float {
        return round($qtyReturned * $sellingPrice, 2);
    }

    // ── Label + badge for condition ───────────────────────────────────────────

    public static function conditionLabel(string $condition): string
    {
        return match ($condition) {
            self::COND_SEALED  => 'Sealed',
            self::COND_USABLE  => 'Usable',
            self::COND_DAMAGED => 'Damaged',
            self::COND_EXPIRED => 'Expired',
            default            => ucfirst($condition),
        };
    }

    public static function conditionBadgeClass(string $condition): string
    {
        return match ($condition) {
            self::COND_SEALED  => 'ci',
            self::COND_USABLE  => 'ip',
            self::COND_DAMAGED => 'ip',
            self::COND_EXPIRED => 'cx',
            default            => 'cd',
        };
    }

    // ── Stock path label for detail view ─────────────────────────────────────

    public static function stockPathLabel(string $condition): string
    {
        return self::isUsable($condition) ? '↑ Restocked' : '✕ Wastage';
    }

    public static function stockPathClass(string $condition): string
    {
        return self::isUsable($condition) ? 'stock-path-restock' : 'stock-path-wastage';
    }

    // ── Validate a single item in a return request ────────────────────────────

    public static function validateItem(array $item, float $maxReturnable): array
    {
        $errors = [];

        $saleItemId = (int)   ($item['nSaleItemId']  ?? 0);
        $qty        = (float) ($item['nQtyReturned'] ?? 0);
        $condition  = (string)($item['vCondition']   ?? '');

        if ($saleItemId <= 0) {
            $errors['nSaleItemId'] = 'Sale item ID is required.';
        }
        if ($qty <= 0) {
            $errors['nQtyReturned'] = 'Return quantity must be greater than zero.';
        }
        if ($qty > $maxReturnable) {
            $errors['nQtyReturned'] = sprintf(
                'Return quantity (%.2f) exceeds returnable qty (%.2f).',
                $qty,
                $maxReturnable
            );
        }
        if (!in_array($condition, self::validConditions(), true)) {
            $errors['vCondition'] = 'Please select a valid condition.';
        }

        return $errors;
    }

    // Prevent instantiation
    private function __construct() {}
}