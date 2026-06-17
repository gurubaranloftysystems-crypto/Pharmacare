<?php
// app/Modules/Expiry/ExpiryController.php
declare(strict_types=1);


namespace App\Modules\Expiry;

use App\Core\Database;
use App\Core\Controller;
use App\Core\Request;

class ExpiryController extends Controller
{
    private ExpiryAlertService $service;
    private int                $clinicId;
    private int                $userId;
    private string             $userRole;

    public function __construct()
    {
        $request    = new Request();
        $tenantSlug = $_SESSION['tenant_slug'] ?? '';
        parent::__construct($request, $tenantSlug);

        $pdo            = Database::tenant();
        $this->clinicId = $this->tenantId;
        $this->userId   = (int) ($_SESSION['user_id']  ?? 0);
        $this->userRole = (string) ($_SESSION['role'] ?? ($_SESSION['vRole'] ?? ($_SESSION['role_key'] ?? 'staff')));
        $this->service  = new ExpiryAlertService($pdo, $this->tenantId);
    }

    // ── Dashboard — Expiry Control index ─────────────────────────────────────

    public function index(): void
{
    try {
        $search   = trim($_GET['q']      ?? '');
        $tab      = $_GET['tab']         ?? 'expired';
        $days     = (int) ($_GET['days'] ?? 90);

        if (!in_array($tab, ['expired', '30day', '60day', '90day', 'history'], true)) {
            $tab = 'expired';
        }
        if (!in_array($days, [30, 60, 90], true)) {
            $days = 90;
        }

        $summary        = $this->service->getDashboardSummary($this->clinicId);
        $expiredBatches = $this->service->getExpiredWithStock($this->clinicId, $search);
        $near30         = $this->service->getNearExpiryRange($this->clinicId,  0, 30, $search);
        $near60         = $this->service->getNearExpiryRange($this->clinicId, 31, 60, $search);
        $near90         = $this->service->getNearExpiryRange($this->clinicId, 61, 90, $search);

        $recentActions = [];
        try {
            $logRepo       = new ExpiryRepository(Database::tenant(), $this->clinicId);
            $recentActions = $logRepo->getActionLog(['limit' => 20]);
        } catch (\Throwable $e) {
            $recentActions = [];
        }

        $canDispose = in_array($this->userRole, ['pharmacy_admin', 'owner', 'admin', 'manager', 'pharmacist'], true);

        $flashSuccess = $_SESSION['flash_success'] ?? '';
        $flashError   = $_SESSION['flash_error']   ?? '';
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);

        require ROOT_PATH . '/Views/expiry/index.php';

    } catch (\Throwable $e) {
        echo '<pre>EXPIRY ERROR: ' . $e->getMessage() . "\nFile: " . $e->getFile() . "\nLine: " . $e->getLine() . '</pre>';
        exit;
    }
}
    // ── Near-expiry report ────────────────────────────────────────────────────

    public function nearExpiry(): void
    {
        $days   = (int) ($_GET['days']   ?? 90);
        $search = trim($_GET['q']        ?? '');
        $export = trim($_GET['export']   ?? '');

        if (!in_array($days, [30, 60, 90], true)) $days = 90;

        $batches = $this->service->getNearExpiry($this->clinicId, $days, $search);
        $summary = $this->service->getDashboardSummary($this->clinicId);

        // ── CSV Export ────────────────────────────────────────────────────────
        if ($export === 'csv') {
            $filename = 'near_expiry_' . $days . 'd_' . date('Y-m-d') . '.csv';

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('Pragma: no-cache');
            header('Expires: 0');

            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

            fputcsv($out, [
                'Drug Name', 'Generic Name', 'Dosage Form',
                'Batch No', 'Mfg Date', 'Expiry Date',
                'Days Left', 'Qty Available', 'Stock Value (Rs)',
                'Location', 'Narcotic', 'Cold Chain'
            ]);

            foreach ($batches as $b) {
                $daysLeft = (int)   ($b['nDaysLeft']     ?? 0);
                $qty      = (float) ($b['nQtyAvailable'] ?? 0);
                $rate     = (float) ($b['nPurchaseRate']  ?? 0);
                $value    = (float) ($b['nStockValue']    ?? $qty * $rate);

                fputcsv($out, [
                    $b['vBrandName']   ?? $b['vGenericName'] ?? '',
                    $b['vGenericName'] ?? '',
                    $b['vDosageForm']  ?? '',
                    $b['vBatchNo']     ?? '',
                    !empty($b['dMfgDate'])    ? date('d M Y', strtotime($b['dMfgDate']))    : '',
                    !empty($b['dExpiryDate']) ? date('d M Y', strtotime($b['dExpiryDate'])) : '',
                    $daysLeft . ' days',
                    number_format($qty, 2),
                    number_format($value, 2),
                    $b['vLocation']   ?? '',
                    (int)($b['nIsNarcotic'] ?? 0) ? 'Yes' : 'No',
                    (int)($b['nColdChain']  ?? 0) ? 'Yes' : 'No',
                ]);
            }

            fclose($out);
            exit;
        }

        require ROOT_PATH . '/Views/expiry/near_expiry.php';
    }

    // ── Expired stock — disposal queue ────────────────────────────────────────

    public function expiredStock(): void
    {
        $search = trim($_GET['q'] ?? '');

        $batches    = $this->service->getExpiredWithStock($this->clinicId, $search);
        $summary    = $this->service->getDashboardSummary($this->clinicId);
        $canDispose = in_array($this->userRole, ['pharmacy_admin', 'owner', 'admin', 'manager', 'pharmacist'], true);

        require ROOT_PATH . '/Views/expiry/expired_stock.php';
    }

    // ── Disposal form (GET — show form for one batch) ─────────────────────────

    public function disposalForm(): void
    {
        $batchId = (int) ($_GET['nBatchId'] ?? 0);
        if ($batchId <= 0) {
            $this->redirect('/expiry');
            return;
        }

        $repo  = new ExpiryRepository(Database::tenant(), $this->clinicId);
        $batch = $repo->findBatchById($batchId);

        if (!$batch) {
            $_SESSION['flash_error'] = 'Batch not found.';
            $this->redirect('/expiry');
            return;
        }

        $errors = $_SESSION['disposal_errors'] ?? [];
        $old    = $_SESSION['disposal_old']    ?? [];
        unset($_SESSION['disposal_errors'], $_SESSION['disposal_old']);

        require ROOT_PATH . '/Views/expiry/disposal_form.php';
    }

    // ── Disposal action (POST) ────────────────────────────────────────────────

    public function storeAction(): void
    {
        if (!$this->verifyCsrf()) {
            $this->jsonResponse(['success' => false, 'message' => 'CSRF check failed.']);
            return;
        }

        $input = [
            'nBatchId'        => (int)    ($_POST['nBatchId']        ?? 0),
            'nDrugId'         => (int)    ($_POST['nDrugId']         ?? 0),
            'vActionType'     => (string) ($_POST['vActionType']     ?? ''),
            'nQtyActioned'    => (float)  ($_POST['nQtyActioned']    ?? 0),
            'vDisposalMethod' => (string) ($_POST['vDisposalMethod'] ?? ''),
            'vNotes'          => (string) ($_POST['vNotes']          ?? ''),
        ];

        $result = $this->service->postDisposalAction($input, $this->clinicId, $this->userId);

        if ($this->isAjax()) {
            $this->jsonResponse($result);
            return;
        }

        // Non-AJAX fallback
        if ($result['success']) {
            $_SESSION['flash_success'] = $result['message'];
            $this->redirect('/expiry');
        } else {
            $_SESSION['disposal_errors'] = $result['errors'] ?? [];
            $_SESSION['disposal_old']    = $_POST;
            $this->redirect('/expiry/disposal?nBatchId=' . $input['nBatchId']);
        }
    }

    // ── Action log ────────────────────────────────────────────────────────────

    public function actionLog(): void
    {
        $filters = [
            'dDateFrom'   => $_GET['dDateFrom']   ?? '',
            'dDateTo'     => $_GET['dDateTo']     ?? '',
            'vActionType' => $_GET['vActionType'] ?? '',
        ];

        $actions = [];
        try {
            $repo    = new ExpiryRepository(Database::tenant(), $this->clinicId);
            $actions = $repo->getActionLog(array_filter($filters));
        } catch (\Throwable $e) {
            // tbl_expiry_action_log not yet created (Phase 2)
            // Silently return empty list — no 500
            $actions = [];
        }

        require ROOT_PATH . '/Views/expiry/action_log.php';
    }

    // ── AJAX: batch detail (for disposal modal) ───────────────────────────────

    public function batchDetail(): void
    {
        $batchId = (int) ($_GET['nBatchId'] ?? 0);
        $repo    = new ExpiryRepository(Database::tenant(), $this->clinicId);
        $batch   = $repo->findBatchById($batchId);

        if (!$batch) {
            $this->jsonResponse(['success' => false, 'message' => 'Batch not found.']);
            return;
        }

        $this->jsonResponse(['success' => true, 'batch' => $batch]);
    }

    // ── AJAX: dashboard summary refresh ──────────────────────────────────────

    public function dashboardSummary(): void
    {
        $summary = $this->service->getDashboardSummary($this->clinicId);
        $this->jsonResponse(['success' => true, 'summary' => $summary]);
    }

    // ── Manual cron trigger (pharmacyAdmin only) ──────────────────────────────

    public function runCron(): void
    {
        if (!in_array($this->userRole, ['pharmacyAdmin', 'admin'], true)) {
            $this->jsonResponse(['success' => false, 'message' => 'Forbidden.']);
            return;
        }

        $result = $this->service->runNightlyScan($this->clinicId);
        $this->jsonResponse([
            'success'      => true,
            'processed'    => $result['processed'],
            'alerts_sent'  => $result['alerts_sent'],
            'counts'       => $result['counts'],
        ]);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function isAjax(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    private function verifyCsrf(): bool
    {
        $token = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    private function jsonResponse(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    protected function redirect(string $url, int $status = 302): void
   {
        header('Location: ' . BASE_URL . $url, true, $status);
        exit;
   }
}