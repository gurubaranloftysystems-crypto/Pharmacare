<?php
// File: app/API/v1/ApiBillingController.php
// Billing API endpoints (PM-05 Module)
declare(strict_types=1);

namespace App\API\v1;

use App\Core\Controller;
use App\Modules\Billing\{BillingRepository, BillingService, BillItemRepository, BillLockService, BillVerificationService, BillDeliveryService};
use App\Modules\Billing\{BillLockRepository, BillVerificationRepository, BillDeliveryRepository};

class ApiBillingController extends Controller
{
    private int $tenantId;
    private int $userId;
    private string $userRole;

    public function __construct()
    {
        parent::__construct();
        $this->tenantId = (int)($_SESSION['tenant_id'] ?? 1);
        $this->userId = (int)($_SESSION['user_id'] ?? 0);
        $this->userRole = $_SESSION['user_role'] ?? 'operator';

        if ($this->userId === 0) {
            $this->jsonError('Unauthorized', 401);
            exit;
        }
    }

    // ── PERMISSION CHECKS ──────────────────────────────────────────────────

    private function requirePermission(string $permission): void
    {
        $rolePermissions = [
            'operator' => ['billing.view', 'billing.create', 'billing.hold'],
            'verifier' => ['billing.view', 'billing.verify', 'billing.reject'],
            'delivery' => ['billing.view', 'billing.deliver'],
            'manager' => ['billing.view', 'billing.create', 'billing.verify', 'billing.deliver', 'billing.override_lock'],
        ];

        $allowed = $rolePermissions[$this->userRole] ?? [];
        if (!in_array($permission, $allowed)) {
            $this->jsonError('Permission denied: ' . $permission, 403);
            exit;
        }
    }

    // ── JSON HELPERS ───────────────────────────────────────────────────────

    protected function jsonSuccess(mixed $data, int $statusCode = 200, array $meta = []): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        $response = ['success' => true, 'data' => $data];
        if (!empty($meta)) $response = array_merge($response, $meta);
        echo json_encode($response);
    }

    protected function jsonError(string $message, int $statusCode = 400): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'errors' => [$message]]);
    }

    // ── LIST BILLS ─────────────────────────────────────────────────────────

    public function listBills(): void
    {
        try {
            $this->requirePermission('billing.view');

            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 25)));
            $search = $_GET['q'] ?? '';
            $state = $_GET['state'] ?? '';
            $dateFrom = $_GET['date_from'] ?? '';
            $dateTo = $_GET['date_to'] ?? '';

            $billingRepo = new BillingRepository($this->tenantId);
            
            $filters = [];
            if (!empty($search)) $filters['search'] = $search;
            if (!empty($state)) $filters['state'] = $state;
            if (!empty($dateFrom)) $filters['date_from'] = $dateFrom;
            if (!empty($dateTo)) $filters['date_to'] = $dateTo;

            $result = $billingRepo->paginate(page: $page, perPage: $perPage, filters: $filters);

            $this->jsonSuccess($result['data'], meta: [
                'total' => $result['total'],
                'page' => $page,
                'per_page' => $perPage,
            ]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to list bills', 500);
        }
    }

    // ── GET BILL ───────────────────────────────────────────────────────────

    public function getBill(int $billId): void
    {
        try {
            $this->requirePermission('billing.view');

            $billRepo = new BillingRepository($this->tenantId);
            $itemRepo = new BillItemRepository($this->tenantId);

            $bill = $billRepo->getById($billId);
            if (!$bill) {
                $this->jsonError('Bill not found', 404);
                return;
            }

            $items = $itemRepo->getItems($billId);
            $this->jsonSuccess(['bill' => $bill, 'items' => $items]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get bill', 500);
        }
    }

    // ── CREATE BILL ────────────────────────────────────────────────────────

    public function createBill(): void
    {
        try {
            $this->requirePermission('billing.create');

            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            $billingService = new BillingService($this->tenantId);
            $result = $billingService->createBill($input, $this->userId);

            if (!$result['success']) {
                http_response_code(422);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'errors' => $result['errors'] ?? []]);
                return;
            }

            $this->jsonSuccess([
                'billId' => $result['billId'],
                'vBillNumber' => $result['vBillNumber'] ?? null,
            ], 201);
        } catch (\Exception $e) {
            $this->jsonError('Failed to create bill', 500);
        }
    }

    // ── HOLD BILL ──────────────────────────────────────────────────────────

    public function holdBill(int $billId): void
    {
        try {
            $this->requirePermission('billing.hold');

            $input = json_decode(file_get_contents('php://input'), true) ?? [];
            $reason = $input['vReason'] ?? 'No reason provided';
            $counterId = (int)($input['nCounterId'] ?? ($_SESSION['counter_id'] ?? 1));

            $lockService = new BillLockService($this->tenantId);
            $result = $lockService->lockBill($billId, $this->userId, $reason, $counterId);

            if (!$result['success']) {
                $this->jsonError($result['errors'][0] ?? 'Failed to hold bill', 422);
                return;
            }

            $this->jsonSuccess(['billId' => $billId]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to hold bill', 500);
        }
    }

    // ── RETRIEVE BILL ──────────────────────────────────────────────────────

    public function retrieveBill(int $billId): void
    {
        try {
            $lockService = new BillLockService($this->tenantId);

            if (!$lockService->canRetrieveLocked($billId, $this->userId)) {
                $rolePerms = ['operator' => [], 'verifier' => [], 'delivery' => [], 'manager' => ['billing.override_lock']];
                $perms = $rolePerms[$this->userRole] ?? [];
                
                if (!in_array('billing.override_lock', $perms)) {
                    $this->jsonError('Only original operator or manager can retrieve', 403);
                    return;
                }
                $result = $lockService->overrideLock($billId, $this->userId);
            } else {
                $result = $lockService->unlockBill($billId, $this->userId);
            }

            if (!$result['success']) {
                $this->jsonError($result['errors'][0] ?? 'Failed to retrieve bill', 422);
                return;
            }

            $this->jsonSuccess(['billId' => $billId]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to retrieve bill', 500);
        }
    }

    // ── VERIFICATION QUEUE ─────────────────────────────────────────────────

    public function getVerificationQueue(): void
    {
        try {
            $this->requirePermission('billing.verify');

            $status = $_GET['status'] ?? '';
            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 25)));

            $verifyRepo = new BillVerificationRepository($this->tenantId);
            $result = $verifyRepo->getQueue($status, $page, $perPage);

            $this->jsonSuccess($result['data'] ?? [], meta: [
                'total' => $result['total'] ?? 0,
                'page' => $page,
                'per_page' => $perPage,
            ]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get verification queue', 500);
        }
    }

    // ── SEND TO VERIFICATION ───────────────────────────────────────────────

    public function sendToVerification(int $billId): void
    {
        try {
            $this->requirePermission('billing.create');

            $verifyService = new BillVerificationService($this->tenantId);
            $result = $verifyService->sendToVerification($billId, $this->userId);

            if (!$result['success']) {
                $this->jsonError($result['errors'][0] ?? 'Failed to send to verification', 422);
                return;
            }

            $this->jsonSuccess(['billId' => $billId]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to send to verification', 500);
        }
    }

    // ── APPROVE BILL ───────────────────────────────────────────────────────

    public function approveBill(int $billId): void
    {
        try {
            $this->requirePermission('billing.verify');

            $verifyService = new BillVerificationService($this->tenantId);
            $result = $verifyService->approveBill($billId, $this->userId);

            if (!$result['success']) {
                $this->jsonError($result['errors'][0] ?? 'Failed to approve bill', 422);
                return;
            }

            $this->jsonSuccess(['billId' => $billId]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to approve bill', 500);
        }
    }

    // ── REJECT BILL ────────────────────────────────────────────────────────

    public function rejectBill(int $billId): void
    {
        try {
            $this->requirePermission('billing.verify');

            $input = json_decode(file_get_contents('php://input'), true) ?? [];
            $reason = $input['vReason'] ?? 'No reason provided';
            $severity = $input['nSeverity'] ?? 'MEDIUM';

            $verifyService = new BillVerificationService($this->tenantId);
            $result = $verifyService->rejectBill($billId, $this->userId, $reason, $severity);

            if (!$result['success']) {
                $this->jsonError($result['errors'][0] ?? 'Failed to reject bill', 422);
                return;
            }

            $this->jsonSuccess(['billId' => $billId]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to reject bill', 500);
        }
    }

    // ── DELIVERY QUEUE ─────────────────────────────────────────────────────

    public function getDeliveryQueue(): void
    {
        try {
            $this->requirePermission('billing.deliver');

            $status = $_GET['status'] ?? 'PENDING';
            $page = max(1, (int)($_GET['page'] ?? 1));
            $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 25)));

            $deliveryRepo = new BillDeliveryRepository($this->tenantId);
            $result = $deliveryRepo->getQueue($status, $page, $perPage);

            $this->jsonSuccess($result['data'] ?? [], meta: [
                'total' => $result['total'] ?? 0,
                'page' => $page,
                'per_page' => $perPage,
            ]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get delivery queue', 500);
        }
    }

    // ── VERIFY DELIVERY ────────────────────────────────────────────────────

    public function verifyDelivery(int $billId): void
    {
        try {
            $this->requirePermission('billing.deliver');

            $input = json_decode(file_get_contents('php://input'), true) ?? [];
            $itemsVerified = (int)($input['nItemsVerified'] ?? 0);
            $notes = $input['vNotes'] ?? '';

            $deliveryService = new BillDeliveryService($this->tenantId);
            $result = $deliveryService->verifyDelivery($billId, $itemsVerified, $notes);

            if (!$result['success']) {
                $this->jsonError($result['errors'][0] ?? 'Failed to verify delivery', 422);
                return;
            }

            $this->jsonSuccess(['billId' => $billId]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to verify delivery', 500);
        }
    }

    // ── MARK DELIVERED ─────────────────────────────────────────────────────

    public function markDelivered(int $billId): void
    {
        try {
            $this->requirePermission('billing.deliver');

            $deliveryService = new BillDeliveryService($this->tenantId);
            $result = $deliveryService->markDelivered($billId, $this->userId);

            if (!$result['success']) {
                $this->jsonError($result['errors'][0] ?? 'Failed to mark delivered', 422);
                return;
            }

            $this->jsonSuccess(['billId' => $billId]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to mark delivered', 500);
        }
    }

    // ── HELD BILLS ─────────────────────────────────────────────────────────

    public function getHeldBills(): void
    {
        try {
            $lockRepo = new BillLockRepository($this->tenantId);
            $bills = $lockRepo->getHeldBillsByUser($this->userId);
            $this->jsonSuccess($bills);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get held bills', 500);
        }
    }

    // ── ALL LOCKS ──────────────────────────────────────────────────────────

    public function getAllLocks(): void
    {
        try {
            $this->requirePermission('billing.override_lock');

            $lockRepo = new BillLockRepository($this->tenantId);
            $locks = $lockRepo->getActiveLocks();
            $this->jsonSuccess($locks);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get locks', 500);
        }
    }

    // ── OVERRIDE LOCK ──────────────────────────────────────────────────────

    public function overrideLock(int $billId): void
    {
        try {
            $this->requirePermission('billing.override_lock');

            $lockService = new BillLockService($this->tenantId);
            $result = $lockService->overrideLock($billId, $this->userId);

            if (!$result['success']) {
                $this->jsonError($result['errors'][0] ?? 'Failed to override lock', 422);
                return;
            }

            $this->jsonSuccess(['billId' => $billId]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to override lock', 500);
        }
    }
}
