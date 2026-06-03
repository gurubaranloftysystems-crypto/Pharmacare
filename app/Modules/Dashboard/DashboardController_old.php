<?php
// app/Modules/Dashboard/DashboardController.php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Controller;
use App\Core\Request;

class DashboardController extends Controller {

    private DashboardService $service;

    public function __construct() {
        $request    = new Request();
        $tenantSlug = $_SESSION['tenant_slug'] ?? '';
        parent::__construct($request, $tenantSlug);
        // tenantId resolved by parent = nClinicId for this single-clinic setup
        $this->service = new DashboardService($this->tenantId);
    }

    /* GET /pharmacy/{slug}/dashboard */
    public function index(): void {
        $userId  = (int)($_SESSION['user_id']  ?? 0);
        $roleKey = (string)($_SESSION['role_key'] ?? '');

            $data = $this->service->getPageData($userId, $roleKey);

        // Resolve permissions in controller — view must never call PC::can() directly.
        // Falls back to true if the permission helper isn't available (dev/install mode).
        $pc = function(string $perm) use ($roleKey): bool {
            if (class_exists('PC') && method_exists('PC', 'can')) {
                return PC::can($perm);
            }
            // Fallback: grant all to pharmacy_admin / pharmacy_owner
            $openRoles = ['pharmacy_admin','pharmacy_owner','superadmin'];
            return in_array($roleKey, $openRoles, true);
        };

        $this->view('dashboard/index', array_merge($data, [
            'title'              => 'Dashboard',
            'module'             => 'dashboard',
            'canBillingCreate'   => $pc('billing.create'),
            'canPurchaseCreate'  => $pc('purchase.create'),
            'canDrugView'        => $pc('drug.view'),
            'canDrugCreate'      => $pc('drug.create'),
            'canReportView'      => $pc('report.view'),
            'canReportFinancial' => $pc('report.financial'),
            'canTenantManage'    => $pc('tenant.manage'),
            'userName'           => $_SESSION['user_name']   ?? 'User',
            'clinicName'         => $_SESSION['clinic_name'] ?? 'Clinic Pharma',
        ]));
    }

    /* GET /pharmacy/{slug}/dashboard/kpiData — AJAX */
    public function kpiData(): void {
        $roleKey = (string)($_SESSION['role_key'] ?? '');
        $kpis    = $this->service->getKpis($roleKey);
        $this->json('OK', $kpis);
    }

    /* GET /pharmacy/{slug}/dashboard/alertCounts — AJAX */
    public function alertCounts(): void {
        $counts = $this->service->getAlertCounts();
        $this->json('OK', $counts);
    }

    /* GET /pharmacy/{slug}/dashboard/activityFeed — AJAX */
    public function activityFeed(): void {
        $feed = $this->service->getActivityFeed(20);
        $this->json('OK', $feed);
    }
}
