<?php
// app/RBAC/Permissions.php

declare(strict_types=1);

namespace App\RBAC;

final class Permissions
{
	// Dashboard
    const DASHBOARD_VIEW       = 'dashboard.view';
	
    // Admin
    const USER_VIEW    = 'user.view';
    const USER_MANAGE  = 'user.manage';
    const ROLE_MANAGE  = 'role.manage';

    // Drug
    const DRUG_VIEW       = 'drug.view';
    const DRUG_CREATE     = 'drug.create';
    const DRUG_EDIT       = 'drug.edit';
    const DRUG_DEACTIVATE = 'drug.deactivate';

    // Inventory
    const INVENTORY_VIEW   = 'inventory.view';
    const INVENTORY_ADJUST = 'inventory.adjust';

    // Billing
    const BILLING_CREATE = 'billing.create';
    const BILLING_REPORT = 'billing.report';

    // Billing - PM-05 Module (NEW)
    const BILLING_CREATE_BILL           = 'billing.create_bill';
    const BILLING_ADD_ITEMS             = 'billing.add_items';
    const BILLING_HOLD_BILL             = 'billing.hold_bill';
    const BILLING_RETRIEVE_OWN_BILL     = 'billing.retrieve_own_bill';
    const BILLING_OVERRIDE_LOCKS        = 'billing.override_locks';
    const BILLING_SEND_TO_VERIFICATION  = 'billing.send_to_verification';
    const BILLING_VERIFY_MEDICINE       = 'billing.verify_medicine';
    const BILLING_COLLECT_PAYMENT       = 'billing.collect_payment';
    const BILLING_VERIFY_DELIVERY       = 'billing.verify_delivery';
    const BILLING_CONFIGURE_TOGGLES     = 'billing.configure_toggles';
 
// ────────────────────────────────────────────────────────────────────────
// THEN CONTINUE WITH EXISTING: const PURCHASE_CREATE = ...
// ────────────────────────────────────────────────────────────────────────
 

    // Purchase
    const PURCHASE_CREATE = 'purchase.create';
    const PURCHASE_EDIT   = 'purchase.edit';
    const PURCHASE_VIEW   = 'purchase.view';

    // Supplier
    const SUPPLIER_VIEW   = 'supplier.view';
    const SUPPLIER_MANAGE = 'supplier.manage';

    // Returns
    const SALE_RETURN_CREATE     = 'sale_return.create';
    const SALE_RETURN_VIEW       = 'sale_return.view';
    const PURCHASE_RETURN_CREATE = 'purchase_return.create';
    const PURCHASE_RETURN_VIEW   = 'purchase_return.view';

    // Schedule
    const SCHEDULE_VIEW   = 'schedule.view';
    const SCHEDULE_MANAGE = 'schedule.manage';

    // Reports
    const REPORT_VIEW      = 'report.view';
    const REPORT_FINANCIAL = 'report.financial';

    private function __construct() {}
}
