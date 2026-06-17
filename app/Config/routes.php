<?php
// app/Config/routes.php

declare(strict_types=1);

/**
 * PharmaCare — Central Route Registry
 *
 * Usage:
 *   $router->register(string $method, string $uri, string $controller, string $action, array $middleware = []);
 *
 * URI convention  : /pharmacy/{tenant_slug}/{module}/{action}
 * Middleware keys : 'auth', 'api_auth', 'csrf', 'tenant', 'rbac', 'rate_limit', 'audit'
 *
 * RULES (from AI_CONTEXT):
 *   - Never hardcode URLs — always use BASE_URL or $baseUrl in views.
 *   - Every protected route must carry at least ['tenant', 'auth', 'rbac'].
 *   - API routes must carry ['tenant', 'api_auth'].
 *   - Add a route snippet here after every new module is generated.
 */

// -----------------------------------------------------------------------
// Ensure $router is available (bootstrapped in public/index.php)
// -----------------------------------------------------------------------
if (!isset($router)) {
    throw new \RuntimeException('Router instance not found. Load routes.php after bootstrapping.');
}

// =======================================================================
// ROOT — redirect / to /login
// =======================================================================
$router->register('GET', '/', 'AuthController', 'redirectToLogin', []);

// =======================================================================
// CORE — Auth
// =======================================================================
$router->register('GET',  '/',          'AuthController', 'redirectToLogin', ['tenant']);
$router->register('GET',  '/login',  'AuthController', 'showLogin', ['tenant']);
$router->register('POST', '/login',     'AuthController', 'login',           ['tenant']);
$router->register('POST', '/logout',       'AuthController', 'logout',             ['tenant','auth']);
$router->register('GET',  '/select-counter', 'AuthController', 'selectCounter',      ['tenant','auth']);
$router->register('POST', '/select-counter', 'AuthController', 'postSelectCounter',  ['tenant','auth']);
$router->register('GET',  '/dashboard', 'DashboardController', 'index',       ['tenant','auth']);



// =======================================================================
// PM-01 · Drug Master
// =======================================================================
$router->register('GET',  '/drug',                      'DrugController', 'index',      ['tenant', 'auth']);
$router->register('GET',  '/drug/list-json',            'DrugController', 'listJson',   ['tenant', 'auth']);
$router->register('GET',  '/drug/create',               'DrugController', 'create',     ['tenant', 'auth']);
$router->register('POST', '/drug/store',                'DrugController', 'store',      ['tenant', 'auth']);
$router->register('GET',  '/drug/search',               'DrugController', 'search',     ['tenant', 'auth']);
$router->register('GET',  '/drug/check-duplicate',      'DrugController', 'checkDuplicate', ['tenant', 'auth']);
$router->register('GET',  '/drug/search-brands',        'DrugController', 'searchBrands',        ['tenant', 'auth']);
$router->register('GET',  '/drug/search-manufacturers', 'DrugController', 'searchManufacturers', ['tenant', 'auth']);
$router->register('GET',  '/drug/{id}/view',            'DrugController', 'view',       ['tenant', 'auth']);
$router->register('GET',  '/drug/{id}/edit',            'DrugController', 'edit',       ['tenant', 'auth']);
$router->register('POST', '/drug/{id}/update',          'DrugController', 'update',     ['tenant', 'auth']);
$router->register('POST', '/drug/{id}/deactivate',      'DrugController', 'deactivate', ['tenant', 'auth']);
$router->register('POST', '/drug/{id}/reactivate',      'DrugController', 'reactivate', ['tenant', 'auth']);

// =======================================================================
// MODULE ROUTES — add one section per module below
// =======================================================================
// ═══════════════════════════════════════════════════════════════════
// ROUTES — add to app/Config/routes.php - 00 Dashboard
// ═══════════════════════════════════════════════════════════════════

$router->register('GET', '/dashboard',              'DashboardController', 'index',        ['tenant', 'auth']);
$router->register('GET', '/dashboard/kpiData',      'DashboardController', 'kpiData',      ['tenant', 'auth']);
$router->register('GET', '/dashboard/alertCounts',  'DashboardController', 'alertCounts',  ['tenant', 'auth']);
$router->register('GET', '/dashboard/activityFeed', 'DashboardController', 'activityFeed', ['tenant', 'auth']);

// -----------------------------------------------------------------------
// PM-02 · Supplier Master          — uncomment when module is generated
// -----------------------------------------------------------------------
/*
$router->register('GET',  '/supplier',                   'SupplierController', 'index',       ['tenant', 'auth']);
$router->register('GET',  '/supplier/list-json',         'SupplierController', 'listJson',    ['tenant', 'auth']);
$router->register('GET',  '/supplier/create',            'SupplierController', 'create',      ['tenant', 'auth']);
$router->register('GET',  '/supplier/list',              'SupplierController', 'getList',     ['tenant', 'auth']);
$router->register('GET',  '/supplier/check-gstin',       'SupplierController', 'checkGstin',  ['tenant', 'auth']);
$router->register('POST', '/supplier/store',             'SupplierController', 'store',       ['tenant', 'auth', 'csrf']);
$router->register('GET',  '/supplier/{id}/view',         'SupplierController', 'view',        ['tenant', 'auth']);
$router->register('GET',  '/supplier/{id}/edit',         'SupplierController', 'edit',        ['tenant', 'auth']);
$router->register('POST', '/supplier/{id}/update',       'SupplierController', 'update',      ['tenant', 'auth', 'csrf']);
$router->register('POST', '/supplier/{id}/deactivate',   'SupplierController', 'deactivate',  ['tenant', 'auth', 'csrf']);
$router->register('POST', '/supplier/{id}/reactivate',   'SupplierController', 'reactivate',  ['tenant', 'auth', 'csrf']);
$router->register('POST', '/supplier/{id}/delete',       'SupplierController', 'delete',      ['tenant', 'auth', 'csrf']);*/

// =======================================================================
// PM-02 · Supplier Management — API
// =======================================================================
$router->register('GET',    '/api/v1/supplier',                   'ApiSupplierController', 'list',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/supplier/lookup',            'ApiSupplierController', 'lookup',      ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/supplier/{id}',              'ApiSupplierController', 'detail',      ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/supplier',                   'ApiSupplierController', 'store',       ['tenant', 'api_auth']);
$router->register('PUT',    '/api/v1/supplier/{id}',              'ApiSupplierController', 'update',      ['tenant', 'api_auth']);
$router->register('PATCH',  '/api/v1/supplier/{id}/status',       'ApiSupplierController', 'status',      ['tenant', 'api_auth']);
$router->register('DELETE', '/api/v1/supplier/{id}',              'ApiSupplierController', 'destroy',     ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/supplier/{id}/rate-history', 'ApiSupplierController', 'rateHistory', ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/supplier/{id}/outstanding',  'ApiSupplierController', 'outstanding', ['tenant', 'api_auth']);
// -----------------------------------------------------------------------
// PM-02 · Supplier Master
// -----------------------------------------------------------------------
$router->register('GET',  '/supplier',                    'SupplierController', 'index',       ['tenant', 'auth']);
$router->register('GET',  '/supplier/list-json',          'SupplierController', 'listJson',    ['tenant', 'auth']);
$router->register('GET',  '/supplier/list',               'SupplierController', 'getList',     ['tenant', 'auth']);
$router->register('GET',  '/supplier/check-gstin',        'SupplierController', 'checkGstin',  ['tenant', 'auth']);
$router->register('GET',  '/supplier/create',             'SupplierController', 'create',      ['tenant', 'auth']);
$router->register('POST', '/supplier/store',              'SupplierController', 'store',       ['tenant', 'auth', 'csrf']);
$router->register('GET',  '/supplier/{id}/view',          'SupplierController', 'view',        ['tenant', 'auth']);
$router->register('GET',  '/supplier/{id}/edit',          'SupplierController', 'edit',        ['tenant', 'auth']);
$router->register('POST', '/supplier/{id}/update',        'SupplierController', 'update',      ['tenant', 'auth', 'csrf']);
$router->register('POST', '/supplier/{id}/deactivate',    'SupplierController', 'deactivate',  ['tenant', 'auth', 'csrf']);
$router->register('POST', '/supplier/{id}/reactivate',    'SupplierController', 'reactivate',  ['tenant', 'auth', 'csrf']);
$router->register('POST', '/supplier/{id}/delete',        'SupplierController', 'delete',      ['tenant', 'auth', 'csrf']);
$router->register('GET',  '/supplier/{id}/rate-history',  'SupplierController', 'rateHistory', ['tenant', 'auth']);
// ═══════════════════════════════════════════════════════════════════
// ROUTES — add to app/Config/routes.php — PM-04 Inventory / Stock
// ═══════════════════════════════════════════════════════════════════
// Replace the commented-out PM-08 block with these lines.
 
// ── Web (full-page + AJAX table reload) ──────────────────────────────────
$router->register('GET',  '/inventory',                       'InventoryController', 'index',               ['tenant', 'auth']);
$router->register('GET',  '/inventory/list-json',             'InventoryController', 'listJson',            ['tenant', 'auth']);
$router->register('GET',  '/inventory/{id}/view',             'InventoryController', 'view',                ['tenant', 'auth']);
$router->register('GET',  '/inventory/summary-totals',        'InventoryController', 'summaryTotals',       ['tenant', 'auth']);
$router->register('GET',  '/inventory/low-stock',             'InventoryController', 'lowStock',            ['tenant', 'auth']);
$router->register('GET',  '/inventory/pending-adjustments',   'InventoryController', 'pendingAdjustments',  ['tenant', 'auth']);
 
// ── Writes (CSRF-protected POST) ──────────────────────────────────────────
$router->register('POST', '/inventory/adjust',                'InventoryController', 'adjust',              ['tenant', 'auth', 'csrf']);
$router->register('POST', '/inventory/transfer',              'InventoryController', 'transfer',            ['tenant', 'auth', 'csrf']);
$router->register('POST', '/inventory/adjustment/{id}/approve','InventoryController','approveAdjustment',   ['tenant', 'auth', 'csrf']);
 
// ═══════════════════════════════════════════════════════════════════════════
// PM-03  Purchase Management   — method names match PurchaseController.php
// ═══════════════════════════════════════════════════════════════════════════
//
// Controller resolved as: App\Modules\Purchase\PurchaseController
// All routes protected by ['tenant', 'auth']; POST write routes add 'csrf'.
// Role guards are enforced inside the controller (canCreatePo, canInvoice, etc.).
//
// ─────────────────────────────────────────────────────────────────────────

// ── Dashboard / GRN landing (all roles with purchase access) ─────────────
$router->register('GET',  '/purchase',                        'PurchaseController', 'index',        ['tenant', 'auth']);

// ── GRN ──────────────────────────────────────────────────────────────────
$router->register('GET',  '/purchase/grn/create',             'PurchaseController', 'grnCreate',    ['tenant', 'auth']);
$router->register('POST', '/purchase/grn/store',              'PurchaseController', 'grnStore',     ['tenant', 'auth', 'csrf']);
$router->register('GET',  '/purchase/grn/{id}/edit',          'PurchaseController', 'grnEdit',      ['tenant', 'auth']);
$router->register('POST', '/purchase/grn/{id}/update',        'PurchaseController', 'grnUpdate',    ['tenant', 'auth', 'csrf']);
$router->register('GET',  '/purchase/grn/{id}/view',          'PurchaseController', 'grnView',      ['tenant', 'auth']);
$router->register('POST', '/purchase/grn/{id}/confirm',       'PurchaseController', 'grnConfirm',   ['tenant', 'auth', 'csrf']);
$router->register('POST', '/purchase/grn/{id}/cancel',        'PurchaseController', 'grnCancel',    ['tenant', 'auth', 'csrf']);

// ── AJAX lookups (dropdowns / duplicate checks) ──────────────────────────
$router->register('GET',  '/purchase/ajax/suppliers',         'PurchaseController', 'ajaxSuppliers',     ['tenant', 'auth']);
$router->register('GET',  '/purchase/drug-search',            'PurchaseController', 'ajaxDrugs',         ['tenant', 'auth']);
$router->register('GET',  '/purchase/check-invoice-no',       'PurchaseController', 'ajaxCheckInvoiceNo',['tenant', 'auth']);
$router->register('GET',  '/purchase/po-lookup',              'PurchaseController', 'ajaxPoLookup',      ['tenant', 'auth']);

// ── Purchase Orders (financial roles — controller enforces canCreatePo) ──
$router->register('GET',  '/purchase/orders',                 'PurchaseController', 'poList',       ['tenant', 'auth']);
$router->register('GET',  '/purchase/orders/create',          'PurchaseController', 'poCreate',     ['tenant', 'auth']);
$router->register('POST', '/purchase/orders/store',           'PurchaseController', 'poStore',      ['tenant', 'auth', 'csrf']);
$router->register('GET',  '/purchase/orders/{id}/view',       'PurchaseController', 'poView',       ['tenant', 'auth']);
$router->register('GET',  '/purchase/orders/{id}/edit',       'PurchaseController', 'poEdit',       ['tenant', 'auth']);
$router->register('POST', '/purchase/orders/{id}/update',     'PurchaseController', 'poUpdate',     ['tenant', 'auth', 'csrf']);
$router->register('POST', '/purchase/orders/{id}/send',       'PurchaseController', 'poSend',       ['tenant', 'auth', 'csrf']);
$router->register('POST', '/purchase/orders/{id}/cancel',     'PurchaseController', 'poCancel',     ['tenant', 'auth', 'csrf']);

// ── Invoices (financial roles — controller enforces canInvoice) ──────────
$router->register('GET',  '/purchase/invoices',               'PurchaseController', 'invoiceList',  ['tenant', 'auth']);
$router->register('POST', '/purchase/invoice/{id}/pay',       'PurchaseController', 'invoicePay',   ['tenant', 'auth', 'csrf']);

// ── Returns (operator roles — controller enforces canReturn) ─────────────
$router->register('GET',  '/purchase/returns',                'PurchaseController', 'returnList',     ['tenant', 'auth']);
$router->register('GET',  '/purchase/return/create',          'PurchaseController', 'returnCreate',   ['tenant', 'auth']);
$router->register('POST', '/purchase/return/store',           'PurchaseController', 'returnStore',    ['tenant', 'auth', 'csrf']);
$router->register('POST', '/purchase/return/{id}/confirm',    'PurchaseController', 'returnConfirm',  ['tenant', 'auth', 'csrf']);
$router->register('POST', '/purchase/return/{id}/cancel',     'PurchaseController', 'returnCancel',   ['tenant', 'auth', 'csrf']);
$router->register('GET',  '/purchase/return/{id}/detail',     'PurchaseController', 'returnDetail',   ['tenant', 'auth']);

// ═══════════════════════════════════════════════════════════════════
// PM-08 · Expiry Control
// ═══════════════════════════════════════════════════════════════════

// Main dashboard
$router->register('GET',  '/expiry',                   'ExpiryController', 'index',           ['tenant', 'auth']);

// Reports
$router->register('GET',  '/expiry/near-expiry',       'ExpiryController', 'nearExpiry',      ['tenant', 'auth']);
$router->register('GET',  '/expiry/expired-stock',     'ExpiryController', 'expiredStock',    ['tenant', 'auth']);
$router->register('GET',  '/expiry/action-log',        'ExpiryController', 'actionLog',       ['tenant', 'auth']);

// Disposal form + action
$router->register('GET',  '/expiry/disposal',          'ExpiryController', 'disposalForm',    ['tenant', 'auth']);
$router->register('POST', '/expiry/action',            'ExpiryController', 'storeAction',     ['tenant', 'auth', 'csrf']);

// AJAX endpoints
$router->register('GET',  '/expiry/batch-detail',      'ExpiryController', 'batchDetail',     ['tenant', 'auth']);
$router->register('GET',  '/expiry/dashboard-summary', 'ExpiryController', 'dashboardSummary',['tenant', 'auth']);
$router->register('POST', '/expiry/run-cron',          'ExpiryController', 'runCron',         ['tenant', 'auth', 'csrf']);
// ═══════════════════════════════════════════════════════════════════
// PM-05 · Billing / POS — Web page + AJAX sub-routes
// ═══════════════════════════════════════════════════════════════════

// Page load (renders the view)
$router->register('GET',  '/billing',                   'BillingController', 'index',             ['tenant', 'auth']);

// AJAX endpoints called by index.php JS
$router->register('GET',  '/billing/index',             'BillingController', 'index',             ['tenant', 'auth']);
$router->register('GET',  '/billing/dashboard',         'BillingController', 'dashboard',         ['tenant', 'auth']);
$router->register('GET',  '/billing/verificationQueue', 'BillingController', 'verificationQueue', ['tenant', 'auth']);
$router->register('GET',  '/billing/deliveryQueue',     'BillingController', 'deliveryQueue',     ['tenant', 'auth']);
$router->register('GET',  '/billing/heldBills',         'BillingController', 'heldBills',         ['tenant', 'auth']);
$router->register('GET',  '/billing/view',              'BillingController', 'view',              ['tenant', 'auth']);

// Write operations
$router->register('POST', '/billing/store',             'BillingController', 'store',             ['tenant', 'auth']);
$router->register('POST', '/billing/addItem',           'BillingController', 'addItem',           ['tenant', 'auth']);
$router->register('POST', '/billing/holdBill',          'BillingController', 'hold',              ['tenant', 'auth']);
$router->register('POST', '/billing/retrieveBill',      'BillingController', 'retrieve',          ['tenant', 'auth']);
$router->register('POST', '/billing/sendToVerification','BillingController', 'sendToVerification',['tenant', 'auth']);
$router->register('POST', '/billing/sendToPayment',     'BillingController', 'sendToPayment',     ['tenant', 'auth']);
$router->register('POST', '/billing/deleteBill',        'BillingController', 'deleteBill',        ['tenant', 'auth']);
$router->register('POST', '/billing/resyncItems',       'BillingController', 'resyncItems',       ['tenant', 'auth']);
$router->register('POST', '/billing/updateCustomer',    'BillingController', 'updateCustomer',    ['tenant', 'auth']);
$router->register('POST', '/billing/markReadyForDelivery',  'BillingController', 'markReadyForDelivery',  ['tenant', 'auth']);
$router->register('POST', '/billing/collectPayment',    'BillingController', 'collectPayment',    ['tenant', 'auth']);
$router->register('GET',  '/billing/paymentQueue',      'BillingController', 'paymentQueue',      ['tenant', 'auth']);
$router->register('GET',  '/billing/paymentHistory',    'BillingController', 'paymentHistory',    ['tenant', 'auth']);
$router->register('GET',  '/billing/printReceipt',      'BillingController', 'printReceipt',      ['tenant', 'auth']);
$router->register('POST', '/billing/approveBill',       'BillingController', 'approveBill',       ['tenant', 'auth']);
$router->register('POST', '/billing/rejectBill',        'BillingController', 'rejectBill',        ['tenant', 'auth']);
$router->register('POST', '/billing/verifyDelivery',    'BillingController', 'verifyDelivery',    ['tenant', 'auth']);
$router->register('POST', '/billing/markDelivered',     'BillingController', 'markDelivered',     ['tenant', 'auth']);
$router->register('POST', '/billing/cancel',            'BillingController', 'cancel',            ['tenant', 'auth']);
$router->register('POST', '/billing/rejectDelivery',    'BillingController', 'rejectDelivery',    ['tenant', 'auth']);
$router->register('GET',  '/billing/drugs/search',      'BillingController', 'searchDrugs',       ['tenant', 'auth']);
// =======================================================================
// PM-05 · Billing API Routes
// =======================================================================
 
// BILLING OPERATIONS
$router->register('GET',    '/api/v1/billing/bills',                      'ApiBillingController', 'listBills',           ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills',                      'ApiBillingController',   'createBill',          ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/billing/bills/{id}',                 'ApiBillingController',   'getBill',             ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/hold',            'ApiBillingController',   'holdBill',            ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/retrieve',        'ApiBillingController',   'retrieveBill',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/billing/held-bills',                 'ApiBillingController',   'getHeldBills',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/billing/locks',                      'ApiBillingController',   'getAllLocks',         ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/locks/{id}/override',        'ApiBillingController',   'overrideLock',        ['tenant', 'api_auth']);
 
// VERIFICATION WORKFLOW
$router->register('GET',    '/api/v1/billing/verification-queue',         'ApiBillingController',   'getVerificationQueue', ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/verify/send',     'ApiBillingController',   'sendToVerification',  ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/verify/approve',  'ApiBillingController',   'approveBill',         ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/verify/reject',   'ApiBillingController',   'rejectBill',          ['tenant', 'api_auth']);
 
// DELIVERY WORKFLOW
$router->register('GET',    '/api/v1/billing/delivery-queue',             'ApiBillingController',   'getDeliveryQueue',    ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/delivery/verify', 'ApiBillingController',   'verifyDelivery',      ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/delivery/mark',   'ApiBillingController',   'markDelivered',       ['tenant', 'api_auth']);
 
// DRUG SEARCH
$router->register('GET',    '/api/v1/drugs/search',                       'ApiDrugController',      'search',              ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/drugs/{id}',                         'ApiDrugController',      'getById',             ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/drugs/barcode/{barcode}',            'ApiDrugController',      'getByBarcode',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/drugs/autocomplete',                 'ApiDrugController',      'autocomplete',        ['tenant', 'api_auth']);
 
// CUSTOMER SEARCH & MANAGEMENT
$router->register('GET',    '/api/v1/customers',                          'ApiCustomerController',  'search',              ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/customers',                          'ApiCustomerController',  'create',              ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/customers/{id}',                     'ApiCustomerController',  'getById',             ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/customers/phone/{phone}',            'ApiCustomerController',  'getByPhone',          ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/customers/autocomplete',             'ApiCustomerController',  'autocomplete',        ['tenant', 'api_auth']);
 
// INVENTORY/BATCHES
$router->register('GET',    '/api/v1/inventory/batches',                  'ApiInventoryController', 'getBatches',          ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/inventory/batches/{id}',             'ApiInventoryController', 'getBatchById',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/inventory/check-stock',              'ApiInventoryController', 'checkStock',          ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/inventory/expiry-summary',           'ApiInventoryController', 'getExpirySummary',    ['tenant', 'api_auth']);
 
 
/**
 * ═════════════════════════════════════════════════════════════════════════════
 * COMPLETE CORRECTED SECTION FOR YOUR routes.php
 * 
 * REPLACE Lines 192-241 with this block:
 * ═════════════════════════════════════════════════════════════════════════════
 */
 
// =======================================================================
// PM-05 · Billing API Routes
// =======================================================================
 
// BILLING OPERATIONS
$router->register('GET',    '/api/v1/billing/bills',                      'ApiBillingController', 'listBills',           ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills',                      'ApiBillingController', 'createBill',          ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/billing/bills/{id}',                 'ApiBillingController', 'getBill',             ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/hold',            'ApiBillingController', 'holdBill',            ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/retrieve',        'ApiBillingController', 'retrieveBill',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/billing/held-bills',                 'ApiBillingController', 'getHeldBills',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/billing/locks',                      'ApiBillingController', 'getAllLocks',         ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/locks/{id}/override',        'ApiBillingController', 'overrideLock',        ['tenant', 'api_auth']);
 
// VERIFICATION WORKFLOW
$router->register('GET',    '/api/v1/billing/verification-queue',         'ApiBillingController', 'getVerificationQueue', ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/verify/send',     'ApiBillingController', 'sendToVerification',  ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/verify/approve',  'ApiBillingController', 'approveBill',         ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/verify/reject',   'ApiBillingController', 'rejectBill',          ['tenant', 'api_auth']);
 
// DELIVERY WORKFLOW
$router->register('GET',    '/api/v1/billing/delivery-queue',             'ApiBillingController', 'getDeliveryQueue',    ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/delivery/verify', 'ApiBillingController', 'verifyDelivery',      ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/billing/bills/{id}/delivery/mark',   'ApiBillingController', 'markDelivered',       ['tenant', 'api_auth']);
 
// DRUG SEARCH
$router->register('GET',    '/api/v1/drugs/search',                       'ApiDrugController', 'search',              ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/drugs/{id}',                         'ApiDrugController', 'getById',             ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/drugs/barcode/{barcode}',            'ApiDrugController', 'getByBarcode',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/drugs/autocomplete',                 'ApiDrugController', 'autocomplete',        ['tenant', 'api_auth']);
 
// CUSTOMER SEARCH & MANAGEMENT
$router->register('GET',    '/api/v1/customers',                          'ApiCustomerController', 'search',              ['tenant', 'api_auth']);
$router->register('POST',   '/api/v1/customers',                          'ApiCustomerController', 'create',              ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/customers/{id}',                     'ApiCustomerController', 'getById',             ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/customers/phone/{phone}',            'ApiCustomerController', 'getByPhone',          ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/customers/autocomplete',             'ApiCustomerController', 'autocomplete',        ['tenant', 'api_auth']);
 
// INVENTORY/BATCHES
$router->register('GET',    '/api/v1/inventory/batches',                  'ApiInventoryController', 'getBatches',          ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/inventory/batches/{id}',             'ApiInventoryController', 'getBatchById',        ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/inventory/check-stock',              'ApiInventoryController', 'checkStock',          ['tenant', 'api_auth']);
$router->register('GET',    '/api/v1/inventory/expiry-summary',           'ApiInventoryController', 'getExpirySummary',    ['tenant', 'api_auth']);
// ════════════════════════════════════════════════════════════════════════════
// END OF PM-05 BILLING API ROUTES
// ════════════════════════════════════════════════════════════════════════════
// -----------------------------------------------------------------------
// PM-05 · Offline Billing (PWA)    — uncomment when module is generated
// -----------------------------------------------------------------------
// $router->register('POST', '/api/v1/billing/sync',      'ApiBillingController', 'syncFlush',      ['tenant', 'api_auth', 'audit']);

// -----------------------------------------------------------------------
// PM-06 · Returns                  — uncomment when module is generated
// -----------------------------------------------------------------------
// $router->register('GET',  '/returns',                  'ReturnController',     'index',          ['tenant', 'auth', 'rbac']);

// -----------------------------------------------------------------------
// PM-07 · Prescription Management  — uncomment when module is generated
// -----------------------------------------------------------------------
// $router->register('GET',  '/prescriptions',            'PrescriptionController', 'index',        ['tenant', 'auth', 'rbac']);

// -----------------------------------------------------------------------
// PM-08 · Expiry Control
// -----------------------------------------------------------------------
$router->register('GET',  '/expiry',                   'ExpiryController', 'index',            ['tenant', 'auth']);
$router->register('GET',  '/expiry/near-expiry',       'ExpiryController', 'nearExpiry',       ['tenant', 'auth']);
$router->register('GET',  '/expiry/expired-stock',     'ExpiryController', 'expiredStock',     ['tenant', 'auth']);
$router->register('GET',  '/expiry/disposal',          'ExpiryController', 'disposalForm',     ['tenant', 'auth']);
$router->register('POST', '/expiry/action',            'ExpiryController', 'storeAction',      ['tenant', 'auth']);
$router->register('GET',  '/expiry/action-log',        'ExpiryController', 'actionLog',        ['tenant', 'auth']);
$router->register('GET',  '/expiry/batch-detail',      'ExpiryController', 'batchDetail',      ['tenant', 'auth']);
$router->register('GET',  '/expiry/dashboard-summary', 'ExpiryController', 'dashboardSummary', ['tenant', 'auth']);
$router->register('POST', '/expiry/run-cron',          'ExpiryController', 'runCron',          ['tenant', 'auth']);

// ═══════════════════════════════════════════════════════════════════
// PM-07 · Sales Returns
// ═══════════════════════════════════════════════════════════════════

// Web views
$router->register('GET',  '/sales-return',                       'SalesReturnController', 'index',          ['tenant', 'auth']);
$router->register('GET',  '/sales-return/create',                'SalesReturnController', 'create',         ['tenant', 'auth']);
$router->register('POST', '/sales-return/store',                 'SalesReturnController', 'store',          ['tenant', 'auth', 'csrf']);

// AJAX endpoints — must be before {id} wildcard routes
$router->register('GET',  '/sales-return/bill-search',           'SalesReturnController', 'billSearch',     ['tenant', 'auth']);
$router->register('GET',  '/sales-return/bill/{id}/items',       'SalesReturnController', 'billItems',      ['tenant', 'auth']);
$router->register('GET',  '/sales-return/bill/{id}/eligibility', 'SalesReturnController', 'billEligibility',['tenant', 'auth']);

// {id} wildcard routes — must be after all static routes
$router->register('GET',  '/sales-return/{id}/detail',           'SalesReturnController', 'detail',         ['tenant', 'auth']);
$router->register('GET',  '/sales-return/{id}/receipt',          'SalesReturnController', 'receipt',        ['tenant', 'auth']);
$router->register('GET',  '/sales-return/{id}/json',             'SalesReturnController', 'returnDetail',   ['tenant', 'auth']);
$router->register('POST', '/sales-return/{id}/cancel',           'SalesReturnController', 'cancel',         ['tenant', 'auth', 'csrf']);

// -----------------------------------------------------------------------
// PM-09 · Reports                  — uncomment when module is generated
// -----------------------------------------------------------------------
// $router->register('GET',  '/reports',                  'ReportController',     'index',          ['tenant', 'auth', 'rbac']);

// -----------------------------------------------------------------------
// PM-10 · Settings / Admin         — uncomment when module is generated
// -----------------------------------------------------------------------
// $router->register('GET',  '/settings',                 'SettingsController',   'index',          ['tenant', 'auth', 'rbac']);
// =======================================================================
// PM-11 · User Management & RBAC
// =======================================================================
$router->register('GET',  '/admin/users',                     'UserController', 'index',          ['tenant', 'auth']);
$router->register('GET',  '/admin/users/create',              'UserController', 'create',         ['tenant', 'auth']);
$router->register('POST', '/admin/users/store',               'UserController', 'store',          ['tenant', 'auth']);
$router->register('GET',  '/admin/users/{id}/edit',           'UserController', 'edit',           ['tenant', 'auth']);
$router->register('POST', '/admin/users/{id}/update',         'UserController', 'update',         ['tenant', 'auth']);
$router->register('POST', '/admin/users/{id}/deactivate',     'UserController', 'deactivate',     ['tenant', 'auth']);
$router->register('POST', '/admin/users/{id}/reactivate',     'UserController', 'reactivate',     ['tenant', 'auth']);
$router->register('POST', '/admin/users/{id}/reset-password', 'UserController', 'resetPassword',  ['tenant', 'auth']);

$router->register('GET',  '/admin/roles',                     'RoleController', 'index',          ['tenant', 'auth']);
$router->register('GET',  '/admin/roles/{id}/permissions',    'RoleController', 'permissions',    ['tenant', 'auth']);
$router->register('POST', '/admin/roles/{id}/permissions',    'RoleController', 'updatePermissions', ['tenant', 'auth']);
// =======================================================================
// ERROR FALLBACK — must remain last
// =======================================================================
$router->register('GET',  '/403', 'ErrorController', 'forbidden',   []);
$router->register('GET',  '/404', 'ErrorController', 'notFound',    []);
$router->register('GET',  '/500', 'ErrorController', 'serverError', []);