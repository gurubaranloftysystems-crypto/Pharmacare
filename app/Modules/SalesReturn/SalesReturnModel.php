<?php
// app/Modules/SalesReturn/SalesReturnModel.php
declare(strict_types=1);

namespace App\Modules\SalesReturn;

/**
 * SalesReturnModel — value object for tbl_sale_returns.
 * Insert-only. No updates except nStatus = 2 (cancel).
 */
class SalesReturnModel
{
    // ── nStatus values ────────────────────────────────────────────────────────
    public const STATUS_PROCESSED = 1;
    public const STATUS_CANCELLED = 2;

    // ── vRefundMode enum values ───────────────────────────────────────────────
    public const MODE_CASH   = 'cash';
    public const MODE_CARD   = 'card';
    public const MODE_UPI    = 'upi';
    public const MODE_CREDIT = 'credit';

    // ── vReason enum values ───────────────────────────────────────────────────
    public const REASON_WRONG_DRUG         = 'Wrong Drug';
    public const REASON_WRONG_QTY          = 'Wrong Quantity';
    public const REASON_DOCTOR_CHANGED     = 'Doctor Changed Prescription';
    public const REASON_EXPIRED            = 'Expired';
    public const REASON_DAMAGED            = 'Damaged';
    public const REASON_NOT_NEEDED         = 'Patient No Longer Needs';
    public const REASON_OTHER              = 'Other';

    // ── Returnable bill states ────────────────────────────────────────────────
    public const RETURNABLE_STATES = ['COMPLETED', 'DELIVERED', 'PAID'];

    // ── All valid reasons ─────────────────────────────────────────────────────
    public static function validReasons(): array
    {
        return [
            self::REASON_WRONG_DRUG,
            self::REASON_WRONG_QTY,
            self::REASON_DOCTOR_CHANGED,
            self::REASON_EXPIRED,
            self::REASON_DAMAGED,
            self::REASON_NOT_NEEDED,
            self::REASON_OTHER,
        ];
    }

    // ── All valid refund modes ────────────────────────────────────────────────
    public static function validModes(): array
    {
        return [
            self::MODE_CASH,
            self::MODE_CARD,
            self::MODE_UPI,
            self::MODE_CREDIT,
        ];
    }

    // ── Human-readable labels ─────────────────────────────────────────────────
    public static function statusLabel(int $status): string
    {
        return match ($status) {
            self::STATUS_PROCESSED => 'Processed',
            self::STATUS_CANCELLED => 'Cancelled',
            default                => 'Unknown',
        };
    }

    public static function statusBadgeClass(int $status): string
    {
        return match ($status) {
            self::STATUS_PROCESSED => 'ci',
            self::STATUS_CANCELLED => 'cx',
            default                => 'cd',
        };
    }

    public static function modeLabel(string $mode): string
    {
        return match ($mode) {
            self::MODE_CASH   => '💵 Cash',
            self::MODE_CARD   => '💳 Card',
            self::MODE_UPI    => '📲 UPI',
            self::MODE_CREDIT => '📝 Credit Note',
            default           => ucfirst($mode),
        };
    }

    public static function modeBadgeClass(string $mode): string
    {
        return match ($mode) {
            self::MODE_CASH   => 'ci',
            self::MODE_CARD   => 'ph2',
            self::MODE_UPI    => 'ip',
            self::MODE_CREDIT => 'cd',
            default           => 'ci',
        };
    }

    // ── Refund mode compatibility with original payment ───────────────────────
    // credit is always allowed; same mode always allowed.
    // Different mode requires manager role (enforced in service).
    public static function isModeCompatible(
        string $refundMode,
        string $originalPaymentStatus
    ): bool {
        if ($refundMode === self::MODE_CREDIT) {
            return true;  // credit note always allowed
        }
        // cash → cash or upi allowed (common in pharmacy)
        // card → must match card
        return true; // permissive — service enforces stricter check
    }

    // ── Compute total refund from items array ─────────────────────────────────
    public static function computeTotalRefund(array $items): float
    {
        return round(array_sum(array_map(
            fn($item) => (float) ($item['nRefundAmt'] ?? 0),
            $items
        )), 2);
    }

    // ── Validate a full return request ────────────────────────────────────────
    public static function validate(array $input): array
    {
        $errors = [];

        $billId     = (int)    ($input['nBillId']    ?? 0);
        $reason     = (string) ($input['vReason']    ?? '');
        $mode       = (string) ($input['vRefundMode']?? '');
        $items      = (array)  ($input['items']      ?? []);

        if ($billId <= 0) {
            $errors['nBillId'] = 'Original bill is required.';
        }
        if (!in_array($reason, self::validReasons(), true)) {
            $errors['vReason'] = 'Please select a valid return reason.';
        }
        if (!in_array($mode, self::validModes(), true)) {
            $errors['vRefundMode'] = 'Please select a valid refund mode.';
        }
        if (empty($items)) {
            $errors['items'] = 'At least one item must be selected for return.';
        }

        return $errors;
    }

    // Prevent instantiation
    private function __construct() {}
}