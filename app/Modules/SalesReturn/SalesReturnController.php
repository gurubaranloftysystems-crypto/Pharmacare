<?php
// app/Modules/SalesReturn/SalesReturnController.php
declare(strict_types=1);

namespace App\Modules\SalesReturn;

use App\Core\Database;

class SalesReturnController
{
    private SalesReturnService $service;
    private int                $clinicId;
    private int                $userId;
    private string             $userRole;

    public function __construct()
{
    $pdo            = Database::tenant();
    $this->clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
    $this->userId   = (int) ($_SESSION['user_id']   ?? 0);
    $this->userRole = (string) ($_SESSION['role'] ?? ($_SESSION['vRole'] ?? 'staff'));
    $this->service  = new SalesReturnService($pdo, $this->clinicId);

    if (!defined('BASE_URL')) {
        $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $tenantSlug = $_SESSION['tenant_slug'] ?? '';
        $appBase    = rtrim(dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/\\');
        define('BASE_URL', rtrim($scheme . '://' . $host . $appBase . '/pharmacy/' . $tenantSlug, '/'));
    }
}

    // ── Returns list + inline detail (index.php) ──────────────────────────────

    public function index(): void
    {
        $status   = $_GET['status']    ?? 'all';
        $dateFrom = $_GET['dateFrom']  ?? '';
        $dateTo   = $_GET['dateTo']    ?? '';
        $search   = trim($_GET['q']    ?? '');
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $perPage  = 25;

        if (!in_array($status, ['all', 'processed', 'cancelled'], true)) {
            $status = 'all';
        }

        $result  = $this->service->getReturnList(
            $status,
            $dateFrom ?: null,
            $dateTo   ?: null,
            $search   ?: null,
            $page,
            $perPage
        );

        $counts  = $this->service->getReturnCounts();
        $returns = $result['data'];
        $total   = $result['total'];

        // Detail — if ?view=detail&id=N is in URL, pre-load it
        $detailReturn = null;
        $detailId     = (int) ($_GET['id'] ?? 0);
        if ($detailId > 0) {
            $detailReturn = $this->service->getReturnById($detailId);
        }

        $canCreate = $this->canCreate();
        $canCancel = $this->canCancel();

        $flashSuccess = $_SESSION['flash_success'] ?? '';
        $flashError   = $_SESSION['flash_error']   ?? '';
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);

        require ROOT_PATH . '/Views/sales_return/index.php';
    }

    // ── Create return — standalone two-step form (create.php) ─────────────────

    public function create(): void
    {
        if (!$this->canCreate()) {
            $this->forbidden();
            return;
        }

        $billId  = (int) ($_GET['bill_id'] ?? 0);
        $bill    = null;
        $items   = [];
        $step    = 1;

        if ($billId > 0) {
            $eligibility = $this->service->getBillEligibility($billId);
            if ($eligibility['bEligible']) {
                $bill  = $eligibility['bill'];
                $items = $this->service->getBillItems($billId);
                $step  = 2;
            } else {
                $_SESSION['flash_error'] = $eligibility['message'];
                $this->redirect('/sales-return/create');
                return;
            }
        }

        $flashError = $_SESSION['flash_error'] ?? '';
        $old        = $_SESSION['return_old']  ?? [];
        unset($_SESSION['flash_error'], $_SESSION['return_old']);

        require ROOT_PATH . '/Views/sales_return/create.php';
    }

    // ── Store return (POST) ───────────────────────────────────────────────────

    public function store(): void
    {
        if (!$this->canCreate()) {
            $this->jsonResponse(['success' => false, 'message' => 'Forbidden.']);
            return;
        }

        if (!$this->verifyCsrf()) {
            $this->jsonResponse(['success' => false, 'message' => 'CSRF check failed.']);
            return;
        }

        $billId      = (int)    ($_POST['nBillId']     ?? 0);
        $vReason     = (string) ($_POST['vReason']     ?? '');
        $vRefundMode = (string) ($_POST['vRefundMode'] ?? '');
        $rawItems    = $_POST['items'] ?? [];

        // Normalise items array from POST
        $items = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $raw) {
                $qty = (float) ($raw['nQtyReturned'] ?? 0);
                if ($qty <= 0) {
                    continue; // skip unchecked / zero qty rows
                }
                $items[] = [
                    'nSaleItemId'  => (int)    ($raw['nSaleItemId']  ?? 0),
                    'nQtyReturned' => $qty,
                    'vCondition'   => (string) ($raw['vCondition']   ?? 'Usable'),
                ];
            }
        }

        if (empty($items)) {
            if ($this->isAjax()) {
                $this->jsonResponse(['success' => false, 'message' => 'Select at least one item to return.']);
            } else {
                $_SESSION['flash_error'] = 'Select at least one item to return.';
                $_SESSION['return_old']  = $_POST;
                $this->redirect('/sales-return/create?bill_id=' . $billId);
            }
            return;
        }

        $result = $this->service->processReturn(
            $billId,
            $vReason,
            $vRefundMode,
            $items,
            $this->userId
        );

        if ($this->isAjax()) {
            $this->jsonResponse($result);
            return;
        }

        if ($result['success']) {
            $_SESSION['flash_success'] = $result['message'];
            $this->redirect('/sales-return/' . $result['nReturnId'] . '/detail');
        } else {
            $_SESSION['flash_error'] = implode(' ', $result['errors'] ?? ['Return failed.']);
            $_SESSION['return_old']  = $_POST;
            $this->redirect('/sales-return/create?bill_id=' . $billId);
        }
    }

    // ── Return detail page ────────────────────────────────────────────────────

    public function detail(int $id): void
    {
        $ret = $this->service->getReturnById($id);
        if (!$ret) {
            $_SESSION['flash_error'] = 'Return not found.';
            $this->redirect('/sales-return');
            return;
        }

        $canCancel = $this->canCancel();

        $flashSuccess = $_SESSION['flash_success'] ?? '';
        $flashError   = $_SESSION['flash_error']   ?? '';
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);

        require ROOT_PATH . '/Views/sales_return/detail.php';
    }

    // ── Receipt ───────────────────────────────────────────────────────────────

    public function receipt(int $id): void
    {
        $ret = $this->service->getReturnById($id);
        if (!$ret) {
            $_SESSION['flash_error'] = 'Return not found.';
            $this->redirect('/sales-return');
            return;
        }

        require ROOT_PATH . '/Views/sales_return/receipt.php';
    }

    // ── Cancel return (AJAX POST) ─────────────────────────────────────────────

    public function cancel(int $id): void
    {
        if (!$this->canCancel()) {
            $this->jsonResponse(['success' => false, 'message' => 'Forbidden.']);
            return;
        }

        if (!$this->verifyCsrf()) {
            $this->jsonResponse(['success' => false, 'message' => 'CSRF check failed.']);
            return;
        }

        $result = $this->service->cancelReturn($id, $this->userId);
        $this->jsonResponse($result);
    }

    // ── AJAX: bill search ─────────────────────────────────────────────────────

    public function billSearch(): void
    {
        $q = trim($_GET['q'] ?? '');

        if (strlen($q) < 2) {
            $this->jsonResponse(['success' => true, 'bills' => []]);
            return;
        }

        $bills = $this->service->searchBills($q);
        $this->jsonResponse(['success' => true, 'bills' => $bills]);
    }

    // ── AJAX: bill items with return eligibility ──────────────────────────────

    public function billItems(int $billId): void
    {
        $eligibility = $this->service->getBillEligibility($billId);

        if (!$eligibility['bEligible']) {
            $this->jsonResponse([
                'success' => false,
                'message' => $eligibility['message'],
                'vCode'   => $eligibility['vCode'] ?? '',
            ]);
            return;
        }

        $items = $this->service->getBillItems($billId);
        $this->jsonResponse([
            'success'     => true,
            'bill'        => $eligibility['bill'],
            'items'       => $items,
            'eligibility' => $eligibility,
        ]);
    }

    // ── AJAX: bill eligibility check ──────────────────────────────────────────

    public function billEligibility(int $billId): void
    {
        $result = $this->service->getBillEligibility($billId);
        $this->jsonResponse(array_merge(['success' => true], $result));
    }

    // ── AJAX: return detail JSON (for inline detail panel on index) ───────────

    public function returnDetail(int $id): void
    {
        $ret = $this->service->getReturnById($id);
        if (!$ret) {
            $this->jsonResponse(['success' => false, 'message' => 'Return not found.']);
            return;
        }
        $this->jsonResponse(['success' => true, 'return' => $ret]);
    }

    // ── RBAC helpers ──────────────────────────────────────────────────────────

    private function canCreate(): bool
    {
        return in_array($this->userRole, [
            'pharmacy_admin', 'owner', 'admin', 'manager', 'pharmacist', 'cashier',
        ], true);
    }

    private function canCancel(): bool
    {
        return in_array($this->userRole, [
            'pharmacy_admin', 'owner', 'admin', 'manager',
        ], true);
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function isAjax(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
    }

    private function verifyCsrf(): bool
    {
        $token = $_POST['csrf_token']
            ?? $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? '';
        return isset($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    private function jsonResponse(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function redirect(string $path): void
    {
        header('Location: ' . BASE_URL . $path);
        exit;
    }

    private function forbidden(): void
    {
        http_response_code(403);
        $this->redirect('/403');
    }
}