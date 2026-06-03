<?php
// app/Modules/Purchase/Purchase.php

declare(strict_types=1);

namespace App\Modules\Purchase;

/**
 * Purchase — domain constants.
 *
 * Shared by PurchaseRepository, PurchaseService, PurchaseController.
 * No logic here — constants only.
 */
final class Purchase
{
    // ── tbl_purchase_orders.nStatus ───────────────────────────────────────────
    public const PO_DRAFT             = 1;
    public const PO_SENT              = 2;
    public const PO_PARTIALLY_RECEIVED = 3;
    public const PO_FULLY_RECEIVED    = 4;
    public const PO_CANCELLED         = 0;

    // ── tbl_grn.nStatus ───────────────────────────────────────────────────────
    public const GRN_DRAFT     = 1;
    public const GRN_VERIFIED  = 2;
    public const GRN_CONFIRMED = 3;
    public const GRN_CANCELLED = 0;

    // ── tbl_purchase_invoices.nStatus ─────────────────────────────────────────
    public const INV_UNPAID   = 1;
    public const INV_PARTIAL  = 2;   // Phase 2 — schema migration required
    public const INV_PAID     = 3;
    public const INV_CANCELLED = 0;

    // ── tbl_purchase_returns.nStatus ──────────────────────────────────────────
    public const RETURN_PENDING   = 1;
    public const RETURN_CONFIRMED = 2;
    public const RETURN_CANCELLED = 0;

    // Prevent instantiation
    private function __construct() {}
}
