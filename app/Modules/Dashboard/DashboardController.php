<?php
// app/Modules/Dashboard/DashboardController.php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Controller;
use App\Core\Request;

class DashboardController extends Controller {

    private DashboardService    $service;
    private DashboardRepository $repo;       // ← NEW: direct repo access for inventory totals

    public function __construct() {
        $request    = new Request();
        $tenantSlug = $_SESSION['tenant_slug'] ?? '';
        parent::__construct($request, $tenantSlug);
        $this->service = new DashboardService($this->tenantId);
        $this->repo    = new DashboardRepository($this->tenantId); // ← NEW
    }

    /* GET /pharmacy/{slug}/dashboard */
    public function index(): void {
        $userId  = (int)($_SESSION['user_id']  ?? 0);
        $roleKey = (string)($_SESSION['role_key'] ?? '');

        $data = $this->service->getPageData($userId, $roleKey);

        // ── NEW: inventory totals for widget + alert strip ────────────────────
        // getInventoryTotals() is one single aggregated query — no extra overhead.
        $invTotals = $this->repo->getInventoryTotals();

        $pc = function(string $perm) use ($roleKey): bool {
            if (class_exists('PC') && method_exists('PC', 'can')) {
                return PC::can($perm);
            }
            $openRoles = ['pharmacy_admin','pharmacy_owner','superadmin'];
            return in_array($roleKey, $openRoles, true);
        };

        $this->view('dashboard/index', array_merge($data, [
            'title'              => 'Dashboard',
            'module'             => 'dashboard',
            'invTotals'          => $invTotals,     // ← NEW: passed to view
            'canBillingCreate'   => $pc('billing.create'),
            'canPurchaseCreate'  => $pc('purchase.create'),
            'canDrugView'        => $pc('drug.view'),
            'canDrugCreate'      => $pc('drug.create'),
            'canReportView'      => $pc('report.view'),
            'canReportFinancial' => $pc('report.financial'),
            'canTenantManage'    => $pc('tenant.manage'),
            'userName'           => $_SESSION['user_name']   ?? 'User',
            'clinicName'         => $_SESSION['clinic_name'] ?? 'Clinic Pharma',
			'canSupplierView' 	 => $pc('supplier.view'),
			
			
        ]));
    }

    /* GET /pharmacy/{slug}/dashboard/kpiData — AJAX (90s auto-refresh) */
    public function kpiData(): void {
        $roleKey = (string)($_SESSION['role_key'] ?? '');
        $kpis    = $this->service->getKpis($roleKey);
        $this->json('OK', $kpis);
    }

    /* GET /pharmacy/{slug}/dashboard/alertCounts — AJAX */
    public function alertCounts(): void {
        $counts = $this->service->getAlertCounts();

        // ── NEW: merge inventory counts so the JS alert-strip auto-refresh
        //         can update the low-stock and near-expiry badges too.
        $inv = $this->repo->getInventoryTotals();
        $counts['inv_low_stock']    = $inv['low_stock_count'];
        $counts['inv_expired']      = $inv['expired_count'];
        $counts['inv_near_expiry']  = $inv['near_expiry_count'];

        $this->json('OK', $counts);
    }

    /* GET /pharmacy/{slug}/dashboard/activityFeed — AJAX */
    public function activityFeed(): void {
        $feed = $this->service->getActivityFeed(20);
        $this->json('OK', $feed);
    }
}
