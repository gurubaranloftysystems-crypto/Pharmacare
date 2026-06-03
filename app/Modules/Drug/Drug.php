<?php
// File: app/Modules/DrugMaster/Drug.php

namespace App\Modules\Drug;

/**
 * Drug — lightweight value-object / model.
 * Holds constants and simple helpers used across the module.
 * Heavy business logic lives in DrugService; DB work in DrugRepository.
 */
class Drug
{
    // ── Status codes ──────────────────────────────
    public const STATUS_ACTIVE   = 1;
    public const STATUS_INACTIVE = 2;
    public const STATUS_ARCHIVED = 3;

    public static function statusLabel(int $status): string
    {
        return match ($status) {
            self::STATUS_ACTIVE   => 'Active',
            self::STATUS_INACTIVE => 'Inactive',
            self::STATUS_ARCHIVED => 'Archived',
            default               => 'Unknown',
        };
    }

    public static function statusBadgeClass(int $status): string
    {
        return match ($status) {
            self::STATUS_ACTIVE   => 'badge-success',
            self::STATUS_INACTIVE => 'badge-warning',
            self::STATUS_ARCHIVED => 'badge-secondary',
            default               => 'badge-light',
        };
    }

    // ── Schedule helpers ──────────────────────────

    /** Schedules that require a Drug Licence Number */
    public static function requiresLicence(string $schedule): bool
    {
        return in_array($schedule, ['H1', 'X'], true);
    }

    public static function scheduleBadgeClass(string $schedule): string
    {
        return match ($schedule) {
            'OTC' => 'badge-info',
            'H'   => 'badge-primary',
            'H1'  => 'badge-warning',
            'X'   => 'badge-danger',
            default => 'badge-secondary',
        };
    }

    // ── GST ───────────────────────────────────────
    public static function validGstRates(): array
    {
        return [0, 5, 12, 18];
    }
}
