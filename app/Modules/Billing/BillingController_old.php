<?php
// File: app/Modules/Billing/BillingController.php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Core\Database;
use App\Core\Exceptions\{ValidationException, NotFoundException, ForbiddenException};

/**
 * BillingController
 *
 * HTTP endpoint handler for all billing operations.
 * Coordinates between HTTP request → Service layer → Database
 *
 * Features:
 *   - Permission-based access control
 *   - AJAX endpoints for search/autocomplete
 *   - JSON API responses
 *   - Session cache for draft bills
 *   - Error handling & validation
 *   - Audit logging for compliance
 */
class BillingController
{
    // ── CORRECTED: Private service properties (like DrugController) ──────────
    private BillingService $billingService;
    private BillLockService $billLockService;
    private BillVerificationService $billVerificationService;
    private BillDeliveryService $billDeliveryService;
    
    // ── Session/context properties ──────────────────────────────────────────
    private int $tenantId;
    private int $userId;
    private string $userRole;
 
    // Session keys for draft bill caching
    private const SESSION_DRAFT_BILLS = 'billing_draft_bills';
    private const SESSION_CURRENT_BILL = 'billing_current_bill';
 
    /**
     * CORRECTED __construct() - FOLLOWS DrugController PATTERN EXACTLY
     * 
     * Pattern:
     * 1. Resolve tenantId from session
     * 2. Create repositories with tenantId (they extend Core\Repository)
     * 3. Create services with repositories
     * 4. Define BASE_URL if not already defined
     * 
     * NOT:
     * - Don't pass tenantId/userId to services directly
     * - Don't use BillingServiceContainer
     * - Don't pass PDO to repositories — they extend Core\Repository which handles DB
     */
    public function __construct()
    {
        // ── Step 1: Resolve tenant ID from session ──────────────────────────
        // All repositories extend App\Core\Repository which calls Database::tenant()
        // internally — they only need the tenantId, not a PDO directly.
        $tenantId = (int) ($_SESSION['tenant_id'] ?? 1);

        // ── Step 2: Create repositories with tenantId ────────────────────────
        $billingRepository             = new BillingRepository($tenantId);
        $billItemRepository            = new BillItemRepository($tenantId);
        $billLockRepository            = new BillLockRepository($tenantId);
        $billVerificationRepository    = new BillVerificationRepository($tenantId);
        $billDeliveryRepository        = new BillDeliveryRepository($tenantId);
        
        // ── Step 3: Create services — each needs tenantId + its required repos ──
        $this->billingService = new BillingService(
            $tenantId,
            $billingRepository,
            $billItemRepository,
            $billLockRepository,
            $billVerificationRepository,
            $billDeliveryRepository
        );
        $this->billLockService = new BillLockService(
            $tenantId,
            $billLockRepository,
            $billingRepository
        );
        $this->billVerificationService = new BillVerificationService(
            $tenantId,
            $billVerificationRepository,
            $billingRepository
        );
        $this->billDeliveryService = new BillDeliveryService(
            $tenantId,
            $billDeliveryRepository,
            $billItemRepository,
            $billingRepository
        );

        // ── Step 4: Get context from session (AFTER services init) ──────────
        $this->tenantId = (int) ($_SESSION['tenant_id'] ?? 1);
        $this->userId = (int) ($_SESSION['user_id'] ?? 0);
        $this->userRole = (string) ($_SESSION['user_role'] ?? 'operator');
        
        // ── Step 5: Validate user is authenticated ──────────────────────────
        if ($this->userId === 0) {
            http_response_code(401);
            die('Unauthorized');
        }
        
        // ── Step 6: Define BASE_URL (from DrugController pattern) ──────────
        if (!defined('BASE_URL')) {
            $tenantSlug = $_SESSION['tenant_slug'] ?? '';
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
 
            $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
            $appBase = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
            if ($appBase === '.' || $appBase === '/') {
                $appBase = '';
            }
 
            define('BASE_URL', rtrim($scheme . '://' . $host . $appBase . '/pharmacy/' . $tenantSlug, '/'));
        }
    }
	
	

    // ── PERMISSION CHECKS ─────────────────────────────────────────────────────

    /**
     * Check if user has required permission
     * Common permissions:
     *   - billing.view (read bills)
     *   - billing.create (create bills)
     *   - billing.verify (verify bills)
     *   - billing.deliver (handle delivery)
     *   - billing.override_lock (manager only)
     *
     * @param string $permission Required permission
     * @return bool
     */
    private function hasPermission(string $permission): bool
    {
        // In real system, check from tbl_permissions or role matrix
        // This is simplified example
        $rolePermissions = [
            'operator' => ['billing.view', 'billing.create', 'billing.hold'],
            'verifier' => ['billing.view', 'billing.verify', 'billing.reject'],
            'delivery' => ['billing.view', 'billing.deliver'],
            'manager' => ['billing.view', 'billing.create', 'billing.verify', 'billing.deliver', 'billing.override_lock'],
        ];

        $permissions = $rolePermissions[$this->userRole] ?? [];
        return in_array($permission, $permissions);
    }

    /**
     * Check permission and throw ForbiddenException if denied
     * @throws ForbiddenException
     */
    private function requirePermission(string $permission): void
    {
        if (!$this->hasPermission($permission)) {
            throw new ForbiddenException("You don't have permission to {$permission}");
        }
    }

    // ── LOGGING ───────────────────────────────────────────────────────────────

    /**
     * Log action for audit trail
     * @param string $action Action description
     * @param string $entity Entity type (bill, item, lock, etc)
     * @param int|null $entityId Entity ID
     * @param array $details Additional context
     */
    private function logAction(
        string $action,
        string $entity,
        ?int $entityId = null,
        array $details = []
    ): void {
        // In real system, insert into tbl_audit_logs
        // For now, write to error_log or file

        $log = [
            'timestamp' => date('Y-m-d H:i:s'),
            'userId' => $this->userId,
            'tenantId' => $this->tenantId,
            'action' => $action,
            'entity' => $entity,
            'entityId' => $entityId,
            'details' => $details,
            'ipAddress' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'userAgent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
        ];

        error_log(json_encode($log));
    }

    // ── RESPONSE HELPERS ──────────────────────────────────────────────────────

    /**
     * Return JSON success response
     * @param mixed $data Response data
     * @param int $statusCode HTTP status code
     */
    private function jsonSuccess(mixed $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'data' => $data,
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Return JSON error response
     * @param string|array $message Error message(s)
     * @param int $statusCode HTTP status code
     */
    private function jsonError($message, int $statusCode = 400): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'errors' => is_array($message) ? $message : [$message],
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Return JSON with validation errors and warnings
     */
    private function jsonValidation(array $errors, array $warnings = []): void
    {
        http_response_code(422);
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'errors' => $errors,
            'warnings' => $warnings,
            'timestamp' => date('Y-m-d H:i:s'),
        ]);
    }

    // ── DRAFT BILL CACHING ────────────────────────────────────────────────────

    /**
     * Save draft bill to session cache
     * @param int $billId
     * @param array $billData
     */
    private function cacheDraftBill(int $billId, array $billData): void
    {
        if (!isset($_SESSION[self::SESSION_DRAFT_BILLS])) {
            $_SESSION[self::SESSION_DRAFT_BILLS] = [];
        }

        $_SESSION[self::SESSION_DRAFT_BILLS][$billId] = [
            'data' => $billData,
            'cachedAt' => time(),
            'expiresAt' => time() + 3600, // 1 hour
        ];

        $_SESSION[self::SESSION_CURRENT_BILL] = $billId;
    }

    /**
     * Get draft bill from session cache
     * @param int $billId
     * @return array|null
     */
    private function getCachedDraftBill(int $billId): ?array
    {
        $cached = $_SESSION[self::SESSION_DRAFT_BILLS][$billId] ?? null;

        if (!$cached) {
            return null;
        }

        // Check if expired
        if (time() > $cached['expiresAt']) {
            unset($_SESSION[self::SESSION_DRAFT_BILLS][$billId]);
            return null;
        }

        return $cached['data'];
    }

    /**
     * Clear draft bill from cache
     * @param int $billId
     */
    private function clearCachedDraftBill(int $billId): void
    {
        unset($_SESSION[self::SESSION_DRAFT_BILLS][$billId]);

        if (($_SESSION[self::SESSION_CURRENT_BILL] ?? null) === $billId) {
            unset($_SESSION[self::SESSION_CURRENT_BILL]);
        }
    }

    // ── GET: LIST & VIEW OPERATIONS ───────────────────────────────────────────

    /**
     * GET /billing/bills
     * Show bill list with pagination and filters
     */
    public function index(): void
    {
        try {
            $this->requirePermission('billing.view');

            $page = (int) ($_GET['page'] ?? 1);
            $perPage = (int) ($_GET['per_page'] ?? 25);
            $state = $_GET['state'] ?? '';
            $paymentStatus = $_GET['payment_status'] ?? '';
            $dateFrom = $_GET['date_from'] ?? '';
            $dateTo = $_GET['date_to'] ?? '';

            $billingService = $this->billingService;

            $result = $billingService->getAll(
                filter: [
                    'state' => $state,
                    'paymentStatus' => $paymentStatus,
                    'dateFrom' => $dateFrom,
                    'dateTo' => $dateTo,
                ],
                page: $page,
                perPage: $perPage
            );

            $this->logAction('LIST', 'bill', null, [
                'page' => $page,
                'perPage' => $perPage,
                'filters' => compact('state', 'paymentStatus', 'dateFrom', 'dateTo'),
            ]);

            $this->jsonSuccess([
                'bills' => $result['data'],
                'pagination' => [
                    'total' => $result['total'],
                    'page' => $page,
                    'per_page' => $perPage,
                    'total_pages' => ceil($result['total'] / $perPage),
                ],
            ]);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to load bills: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /billing/bills/search
     * AJAX search endpoint for bills (by number, customer, etc)
     */
    public function search(): void
    {
        try {
            $this->requirePermission('billing.view');

            $query = $_GET['q'] ?? '';

            if (strlen($query) < 2) {
                $this->jsonSuccess(['results' => []]);
                return;
            }

            // In real system, use BillingRepository::search()
            // For now, search by bill number or customer name
            // This would call: $repo->search($query);

            $this->jsonSuccess([
                'results' => [
                    // Placeholder - actual results from repository
                ],
            ]);
        } catch (\Exception $e) {
            $this->jsonError('Search failed', 500);
        }
    }

    /**
     * GET /billing/bills/{billId}
     * Show bill detail view with items, payments, state info
     */
    public function view(int $billId): void
    {
        try {
            $this->requirePermission('billing.view');

            $billingService = $this->billingService;
            $itemRepo = new BillItemRepository($this->tenantId);
            $billRepo = new BillingRepository($this->tenantId);

            $bill = $billRepo->getById($billId);
            if (!$bill) {
                throw new NotFoundException("Bill not found");
            }

            $items = $itemRepo->getItems($billId);

            $this->logAction('VIEW', 'bill', $billId);

            $this->jsonSuccess([
                'bill' => $bill,
                'items' => $items,
                'itemCount' => count($items),
                'canHold' => $this->hasPermission('billing.hold') && $bill['nBillState'] === 'DRAFT',
                'canVerify' => $this->hasPermission('billing.verify'),
                'canDeliver' => $this->hasPermission('billing.deliver'),
            ]);
        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to load bill: ' . $e->getMessage(), 500);
        }
    }

    // ── POST: CREATE & MODIFY OPERATIONS ──────────────────────────────────────

    /**
     * GET /billing/bills/create
     * Show POS screen for creating new bill (or return form for web UI)
     */
    public function create(): void
    {
        try {
            $this->requirePermission('billing.create');

            // Check if resuming draft bill from session
            $currentBillId = $_SESSION[self::SESSION_CURRENT_BILL] ?? null;
            $draftBill = $currentBillId ? $this->getCachedDraftBill($currentBillId) : null;

            $this->jsonSuccess([
                'message' => 'POS screen ready',
                'draftBill' => $draftBill,
                'currentBillId' => $currentBillId,
            ]);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        }
    }

    /**
     * POST /billing/bills
     * Create new bill
     *
     * POST body:
     * {
     *     "vBillNumber": "BILL-2025-00001",
     *     "nCounterId": 1,
     *     "nCustomerId": 123,
     *     "vCustomerName": "John Doe",
     *     "vCustomerPhone": "9876543210"
     * }
     */
    public function store(): void
    {
        try {
            $this->requirePermission('billing.create');

            // Get JSON input
            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            $billingService = $this->billingService;

            $result = $billingService->createBill($input, $this->userId);

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $billId = $result['billId'];

            // Cache in session
            $this->cacheDraftBill($billId, [
                'billId' => $billId,
                'vBillNumber' => $input['vBillNumber'],
                'items' => [],
                'createdAt' => date('Y-m-d H:i:s'),
            ]);

            $this->logAction('CREATE', 'bill', $billId, [
                'vBillNumber' => $input['vBillNumber'],
            ]);

            $this->jsonSuccess([
                'billId' => $billId,
                'vBillNumber' => $input['vBillNumber'],
                'message' => 'Bill created successfully',
            ], 201);

        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to create bill: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/bills/{billId}/items
     * Add item to bill
     *
     * POST body:
     * {
     *     "nDrugId": 456,
     *     "nBatchId": 789,
     *     "nQty": 10.5
     * }
     */
    public function addItem(): void
    {
        try {
            $this->requirePermission('billing.create');

            $billId = (int) ($_POST['billId'] ?? 0);
            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            if ($billId === 0) {
                throw new ValidationException('Bill ID is required', ['billId' => 'required']);
            }

            $billingService = $this->billingService;

            $result = $billingService->addItem(
                billId: $billId,
                drugId: (int) $input['nDrugId'],
                batchId: (int) $input['nBatchId'],
                quantity: (float) $input['nQty']
            );

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('ADD_ITEM', 'bill_item', $result['billItemId'] ?? null, [
                'billId' => $billId,
                'drugId' => $input['nDrugId'],
            ]);

            $this->jsonSuccess([
                'billItemId' => $result['billItemId'],
                'message' => 'Item added to bill',
            ], 201);

        } catch (ValidationException $e) {
            $this->jsonValidation($e->getErrors(), $e->getWarnings());
        } catch (\Exception $e) {
            $this->jsonError('Failed to add item: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/bills/{billId}/save
     * Finalize and save bill
     *
     * POST body:
     * {
     *     "nPaymentMode": "CASH",
     *     "nAmountPaid": 5000.00
     * }
     */
    public function saveBill(): void
    {
        try {
            $this->requirePermission('billing.create');

            $billId = (int) ($_POST['billId'] ?? 0);
            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $billingService = $this->billingService;

            $result = $billingService->saveBill(
                billId: $billId,
                paymentMode: $input['nPaymentMode'] ?? 'CASH',
                amountPaid: (float) ($input['nAmountPaid'] ?? 0),
                userId: $this->userId
            );

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            // Clear draft from cache
            $this->clearCachedDraftBill($billId);

            $this->logAction('SAVE', 'bill', $billId, [
                'paymentMode' => $input['nPaymentMode'],
                'amountPaid' => $input['nAmountPaid'],
            ]);

            $this->jsonSuccess([
                'billId' => $billId,
                'message' => 'Bill saved successfully. Payment processed.',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to save bill: ' . $e->getMessage(), 500);
        }
    }

    // ── HOLD & RETRIEVE ───────────────────────────────────────────────────────

    /**
     * POST /billing/bills/{billId}/hold
     * Hold bill (operator isolation - HELD state)
     *
     * POST body:
     * {
     *     "vReason": "Customer requested to wait"
     * }
     */
    public function hold(): void
    {
        try {
            $this->requirePermission('billing.hold');

            $billId = (int) ($_POST['billId'] ?? 0);
            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $lockService = $this->billLockService;

            $result = $lockService->lockBill(
                billId: $billId,
                userId: $this->userId,
                reason: $input['vReason'] ?? 'No reason provided',
                counterId: (int) ($_SESSION['counter_id'] ?? 1)
            );

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('HOLD', 'bill', $billId, [
                'reason' => $input['vReason'],
            ]);

            $this->jsonSuccess([
                'billId' => $billId,
                'message' => 'Bill held successfully. Only you or manager can retrieve it.',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to hold bill: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/bills/{billId}/retrieve
     * Retrieve held bill
     * Only original operator or manager can retrieve
     */
    public function retrieve(): void
    {
        try {
            $billId = (int) ($_POST['billId'] ?? 0);

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $lockService = $this->billLockService;

            // First check if we can retrieve
            if (!$lockService->canRetrieveLocked($billId, $this->userId)) {
                // Check if manager with override permission
                if (!$this->hasPermission('billing.override_lock')) {
                    throw new ForbiddenException('Only original operator or manager can retrieve this bill');
                }

                // Manager override
                $result = $lockService->overrideLock($billId, $this->userId);

                $this->logAction('RETRIEVE_OVERRIDE', 'bill', $billId, [
                    'managerOverride' => true,
                ]);
            } else {
                // Original operator retrieving
                $result = $lockService->unlockBill($billId, $this->userId);

                $this->logAction('RETRIEVE', 'bill', $billId);
            }

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->jsonSuccess([
                'billId' => $billId,
                'bill' => $result['bill'],
                'message' => 'Bill retrieved successfully',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to retrieve bill: ' . $e->getMessage(), 500);
        }
    }

    // ── VERIFICATION WORKFLOW ─────────────────────────────────────────────────

    /**
     * POST /billing/bills/{billId}/verify/send
     * Send bill to verification queue
     */
    public function sendToVerification(): void
    {
        try {
            $this->requirePermission('billing.create');

            $billId = (int) ($_POST['billId'] ?? 0);

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $verifyService = $this->billVerificationService;

            $result = $verifyService->sendToVerification($billId, $this->userId);

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('SEND_VERIFICATION', 'bill', $billId);

            $this->jsonSuccess([
                'billId' => $billId,
                'queueId' => $result['queueId'],
                'message' => 'Bill sent to verification queue',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to send bill for verification: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/bills/{billId}/verify/approve
     * Approve bill from verification queue
     * Verifier must be different from original biller
     */
    public function approveBill(): void
    {
        try {
            $this->requirePermission('billing.verify');

            $billId = (int) ($_POST['billId'] ?? 0);

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $verifyService = $this->billVerificationService;

            $result = $verifyService->approveBill($billId, $this->userId);

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('APPROVE_VERIFICATION', 'bill', $billId);

            $this->jsonSuccess([
                'billId' => $billId,
                'message' => 'Bill approved by pharmacist',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to approve bill: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/bills/{billId}/verify/reject
     * Reject bill from verification queue
     *
     * POST body:
     * {
     *     "vReason": "Batch expiry mismatch",
     *     "nSeverity": "HIGH"
     * }
     */
    public function rejectBill(): void
    {
        try {
            $this->requirePermission('billing.verify');

            $billId = (int) ($_POST['billId'] ?? 0);
            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $verifyService = $this->billVerificationService;

            $result = $verifyService->rejectBill(
                billId: $billId,
                verifiedByUser: $this->userId,
                reason: $input['vReason'] ?? 'No reason provided',
                severity: $input['nSeverity'] ?? 'MEDIUM'
            );

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('REJECT_VERIFICATION', 'bill', $billId, [
                'reason' => $input['vReason'],
                'severity' => $input['nSeverity'],
            ]);

            $this->jsonSuccess([
                'billId' => $billId,
                'message' => 'Bill rejected. Returned to biller for correction.',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to reject bill: ' . $e->getMessage(), 500);
        }
    }

    // ── DELIVERY WORKFLOW ─────────────────────────────────────────────────────

    /**
     * POST /billing/bills/{billId}/delivery/verify
     * Verify delivery - physical count check
     *
     * POST body:
     * {
     *     "nItemsVerified": 10,
     *     "vNotes": "All items checked, no damage"
     * }
     */
    public function verifyDelivery(): void
    {
        try {
            $this->requirePermission('billing.deliver');

            $billId = (int) ($_POST['billId'] ?? 0);
            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $deliveryService = $this->billDeliveryService;

            $result = $deliveryService->verifyDelivery(
                billId: $billId,
                nItemsVerified: (int) $input['nItemsVerified'],
                vNotes: $input['vNotes'] ?? ''
            );

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('VERIFY_DELIVERY', 'bill', $billId, [
                'itemsVerified' => $input['nItemsVerified'],
            ]);

            $this->jsonSuccess([
                'billId' => $billId,
                'message' => 'Delivery verified successfully',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to verify delivery: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/bills/{billId}/delivery/mark-delivered
     * Mark bill as delivered to customer
     */
    public function markDelivered(): void
    {
        try {
            $this->requirePermission('billing.deliver');

            $billId = (int) ($_POST['billId'] ?? 0);

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $deliveryService = $this->billDeliveryService;

            $result = $deliveryService->markDelivered($billId, $this->userId);

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('MARK_DELIVERED', 'bill', $billId);

            $this->jsonSuccess([
                'billId' => $billId,
                'message' => 'Bill marked as delivered to customer',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to mark delivered: ' . $e->getMessage(), 500);
        }
    }

    // ── DASHBOARD & STATS ─────────────────────────────────────────────────────

    /**
     * GET /billing/dashboard
     * Get dashboard statistics
     */
    public function dashboard(): void
    {
        try {
            $this->requirePermission('billing.view');

            $billRepo = new BillingRepository($this->tenantId);
            $lockService = $this->billLockService;
            $verifyService = $this->billVerificationService;
            $deliveryService = $this->billDeliveryService;

            $this->jsonSuccess([
                'billCounts' => $billRepo->getStateCountsForDashboard(),
                'activeLocks' => count($lockService->getActiveLocks()),
                'pendingVerification' => $verifyService->getPendingCount(),
                'pendingDelivery' => $deliveryService->getPendingDeliveryCount(),
            ]);
        } catch (\Exception $e) {
            $this->jsonError('Failed to load dashboard: ' . $e->getMessage(), 500);
        }
    }
}
