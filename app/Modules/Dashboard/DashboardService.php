<?php
// app/Modules/Dashboard/DashboardService.php

declare(strict_types=1);

namespace App\Modules\Dashboard;

class DashboardService {

    private DashboardRepository $repo;

    public function __construct(int $clinicId) {
        $this->repo = new DashboardRepository($clinicId);
    }

    public function getPageData(int $userId, string $roleKey): array {
        return [
            'kpis'         => $this->getKpis($roleKey),
            'alertCounts'  => $this->getAlertCounts(),
            'recentBills'  => $this->repo->getRecentBills(10),
            'stockAlerts'  => $this->repo->getStockAlertBatches(10),
            'activityFeed' => $this->getActivityFeed(),
            'erpSync'      => $this->getErpSyncStatus(),
        ];
    }

    public function getKpis(string $roleKey): array {
        $kpis = [
            'today_sales'  => $this->repo->getTodaySalesTotal(),
            'today_bills'  => $this->repo->getTodayBillCount(),
            'active_skus'  => $this->repo->getActiveSkuCount(),
            'expiry_value' => $this->repo->getNearExpiryValue(30),
            'gross_profit' => null,
        ];

        $financialRoles = ['pharmacy_admin', 'pharmacy_owner', 'reports_viewer'];
        if (in_array($roleKey, $financialRoles, true)) {
            $kpis['gross_profit'] = $this->repo->getTodayGrossProfit();
        }

        if ($roleKey === 'purchase_manager') {
            $kpis['today_sales']  = null;
            $kpis['gross_profit'] = null;
        }

        return $kpis;
    }

    public function getAlertCounts(): array {
        return [
            'expiring_30'      => $this->repo->getExpiringCount(30),
            'low_stock'        => $this->repo->getLowStockCount(),
            'rx_pending'       => $this->repo->getRxPendingCount(),
            'schedule_h_today' => $this->repo->getScheduleHDispensedToday(),
            'wa_sent_today'    => $this->repo->getWaSentToday(),
        ];
    }

    public function getActivityFeed(int $limit = 20): array {
        $rows = $this->repo->getActivityLog($limit);
        foreach ($rows as &$row) {
            $row['time_ago']  = $this->timeAgo($row['dCreatedAt']);
            $row['dot_class'] = $this->severityDot($row['vSeverity']);
        }
        return $rows;
    }

    public function getErpSyncStatus(): array {
        $row = $this->repo->getErpSyncStatus();
        if (!$row) {
            return ['status' => 'unknown', 'label' => 'Never synced', 'class' => 'warn'];
        }
        $diffMin = (time() - strtotime($row['dSyncedAt'])) / 60;
        return [
            'status'    => $row['nStatus'] == 1 ? 'ok' : 'error',
            'label'     => $diffMin > 10 ? 'Sync delayed' : 'Synced ' . $this->timeAgo($row['dSyncedAt']),
            'class'     => $diffMin > 10 ? 'warn' : 'ok',
            'dSyncedAt' => $row['dSyncedAt'],
        ];
    }

    private function timeAgo(string $datetime): string {
        $diff = time() - strtotime($datetime);
        if ($diff < 60)    return 'just now';
        if ($diff < 3600)  return floor($diff / 60) . ' min ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
        return date('d M', strtotime($datetime));
    }

    private function severityDot(string $severity): string {
        return match($severity) {
            'success' => 'dg',
            'info'    => 'db2',
            'warning' => 'da',
            'error'   => 'dr',
            default   => 'dp',
        };
    }
}
