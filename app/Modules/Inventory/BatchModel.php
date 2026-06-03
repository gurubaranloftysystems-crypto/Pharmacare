<?php
// File: app/Modules/Inventory/BatchModel.php

declare(strict_types=1);

namespace App\Modules\Inventory;

/**
 * BatchModel — lightweight value-object / constants holder.
 * Heavy logic lives in InventoryService; DB work in InventoryRepository.
 * Mirrors the Drug.php pattern exactly.
 */
class BatchModel
{
    // ── Batch status codes ────────────────────────────────────────────────
    public const STATUS_ACTIVE   = 1;
    public const STATUS_INACTIVE = 0;   // written-off / archived

    // ── Movement types (mirrors tbl_stock_ledger.vMovementType ENUM) ─────
    public const MOVE_PURCHASE      = 'purchase';
    public const MOVE_SALE          = 'sale';
    public const MOVE_RETURN        = 'return';
    public const MOVE_ADJUSTMENT    = 'adjustment';
    public const MOVE_TRANSFER_IN   = 'transfer_in';
    public const MOVE_TRANSFER_OUT  = 'transfer_out';

    // ── Adjustment types (mirrors tbl_stock_adjustments.vAdjustmentType) ─
    public const ADJ_DAMAGE           = 'damage';
    public const ADJ_EXPIRED_DISPOSAL = 'expired_disposal';
    public const ADJ_OPENING_STOCK    = 'opening_stock';
    public const ADJ_COUNTING_ERROR   = 'counting_error';
    public const ADJ_THEFT            = 'theft';

    // ── Adjustment status ─────────────────────────────────────────────────
    public const ADJ_PENDING  = 'pending';
    public const ADJ_APPROVED = 'approved';
    public const ADJ_REJECTED = 'rejected';

    // ── Stock state helpers (for UI badges) ───────────────────────────────

    /**
     * Returns one of: 'ok' | 'low' | 'near_expiry' | 'expired'
     * Used by the view to pick the right CSS class.
     */
    public static function stockState(float $qtyAvailable, float $reorderLevel, string $expiryDate): string
    {
        $today = date('Y-m-d');
        if ($expiryDate < $today) {
            return 'expired';
        }
        $daysLeft = (int) ceil((strtotime($expiryDate) - strtotime($today)) / 86400);
        if ($daysLeft <= 30) {
            return 'near_expiry';
        }
        if ($qtyAvailable <= $reorderLevel) {
            return 'low';
        }
        return 'ok';
    }

    /** CSS badge class for the stock state */
    public static function stateBadgeClass(string $state): string
    {
        return match ($state) {
            'ok'          => 'ci',
            'low'         => 'ip',
            'near_expiry' => 'ip',
            'expired'     => 'cx',
            default       => 'ci',
        };
    }

    /** Human-readable stock state label */
    public static function stateLabel(string $state): string
    {
        return match ($state) {
            'ok'          => 'Active',
            'low'         => 'Low Stock',
            'near_expiry' => 'Near Expiry',
            'expired'     => 'Expired',
            default       => 'Active',
        };
    }

    /** Human-readable adjustment type label */
    public static function adjTypeLabel(string $type): string
    {
        return match ($type) {
            self::ADJ_DAMAGE           => 'Damage / Breakage',
            self::ADJ_EXPIRED_DISPOSAL => 'Expired Disposal',
            self::ADJ_OPENING_STOCK    => 'Opening Stock Entry',
            self::ADJ_COUNTING_ERROR   => 'Counting Error',
            self::ADJ_THEFT            => 'Theft',
            default                    => ucfirst(str_replace('_', ' ', $type)),
        };
    }

    /** All valid adjustment types for <select> dropdowns */
    public static function adjTypes(): array
    {
        return [
            self::ADJ_DAMAGE           => 'Damage / Breakage',
            self::ADJ_EXPIRED_DISPOSAL => 'Expired Disposal',
            self::ADJ_OPENING_STOCK    => 'Opening Stock Entry',
            self::ADJ_COUNTING_ERROR   => 'Counting Error',
            self::ADJ_THEFT            => 'Theft',
        ];
    }

    /**
     * Recalculate nQtyAvailable from component columns.
     * Formula: received - sold - adjusted + returned
     * Use this after any movement to keep nQtyAvailable consistent.
     */
    public static function calcAvailable(
        float $received,
        float $sold,
        float $adjusted,
        float $returned
    ): float {
        return max(0.0, $received - $sold - $adjusted + $returned);
    }
}
