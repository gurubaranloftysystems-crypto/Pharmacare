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
		$this->userRole = (string) ($_SESSION['role'] ?? $_SESSION['user_role'] ?? 'operator');


        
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
        // Role → permissions map.
        // Role key must match $_SESSION['user_role'] set at login.
        // DB roles: pharmacy_admin, pharmacist, billing_staff,
        //           biller, verifier, cashier, delivery, manager, admin
        $rolePermissions = [
            // ── Billing-specific roles (inserted by billing_users_roles.sql) ──
            'biller'   => ['billing.view', 'billing.create', 'billing.hold', 'billing.retrieve'],
            'verifier' => ['billing.view', 'billing.verify', 'billing.reject'],
            'cashier'  => ['billing.view', 'billing.collect'],
            'delivery' => ['billing.view', 'billing.deliver'],
            'manager'  => [
                'billing.view', 'billing.create', 'billing.hold', 'billing.retrieve',
                'billing.verify', 'billing.reject', 'billing.collect',
                'billing.deliver', 'billing.cancel', 'billing.override_lock', 'billing.reports',
            ],
            'admin'    => [
                'billing.view', 'billing.create', 'billing.hold', 'billing.retrieve',
                'billing.verify', 'billing.reject', 'billing.collect',
                'billing.deliver', 'billing.cancel', 'billing.override_lock',
                'billing.settings', 'billing.reports',
            ],
            // ── Legacy / other system roles — treat as biller ────────────────
            'operator'       => ['billing.view', 'billing.create', 'billing.hold', 'billing.retrieve'],
            'billing_staff'  => ['billing.view', 'billing.create', 'billing.hold', 'billing.retrieve'],
            'pharmacist'     => ['billing.view', 'billing.create', 'billing.hold', 'billing.retrieve', 'billing.verify'],
            'pharmacy_admin' => [
                'billing.view', 'billing.create', 'billing.hold', 'billing.retrieve',
                'billing.verify', 'billing.reject', 'billing.collect',
                'billing.deliver', 'billing.cancel', 'billing.override_lock',
                'billing.settings', 'billing.reports',
            ],
        ];

        $permissions = $rolePermissions[$this->userRole] ?? [];
        return in_array($permission, $permissions, true);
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
        // ── AJAX call → return JSON ──────────────────────────────────────────
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
               && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        if ($isAjax) {
            try {
                $this->requirePermission('billing.view');

                $input   = json_decode(file_get_contents('php://input'), true) ?? [];
                $filter  = $input['filter'] ?? [];
                $page    = (int) ($input['page']    ?? $_GET['page']    ?? 1);
                $perPage = (int) ($input['perPage'] ?? $_GET['per_page'] ?? 25);

                $result = $this->billingService->getAll(
                    filter: [
                        'state'         => $filter['state']         ?? ($_GET['state']           ?? ''),
                        'paymentStatus' => $filter['paymentStatus'] ?? ($_GET['payment_status']  ?? ''),
                        'dateFrom'      => $filter['dateFrom']      ?? ($_GET['date_from']        ?? ''),
                        'dateTo'        => $filter['dateTo']        ?? ($_GET['date_to']          ?? ''),
                    ],
                    page:    $page,
                    perPage: $perPage
                );

                $this->jsonSuccess([
                    'bills'      => $result['data'],
                    'pagination' => [
                        'total'       => $result['total'],
                        'page'        => $page,
                        'per_page'    => $perPage,
                        'total_pages' => $result['total'] > 0
                            ? (int) ceil($result['total'] / $perPage)
                            : 0,
                    ],
                ]);

            } catch (ForbiddenException $e) {
                $this->jsonError($e->getMessage(), 403);
            } catch (\Exception $e) {
                $this->jsonError('Failed to load bills: ' . $e->getMessage(), 500);
            }
            return;
        }

        // ── Normal browser request → render the view ─────────────────────────
        require ROOT_PATH . '/Views/billing/index.php';
    }


   public function search(): void
{
    try {
        $this->requirePermission('billing.view');

        $query = $_GET['q'] ?? '';

        if (strlen($query) < 2) {
            $this->jsonSuccess(['results' => []]);
            return;
        }

        $this->jsonSuccess(['results' => []]);
    } catch (\Exception $e) {
        $this->jsonError('Search failed', 500);
    }
}

/**
 * GET /billing/drugs/search?q=amox
 * Search inventory batches for POS drug selection.
 * - In-stock batches shown first (FEFO ordered within same drug)
 * - Zero-stock batches included but flagged in_stock=false
 * - Scoped to clinic_id from session (matches InventoryController pattern)
 */
public function searchDrugs(): void
{
    try {
		
        $this->requirePermission('billing.create');

        $query = trim($_GET['q'] ?? '');

        if (strlen($query) < 2) {
            $this->jsonSuccess(['drugs' => []]);
            return;
        }
				
		$clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
		$pdo = Database::tenant();
		$like     = '%' . $query . '%';

        // Joins tbl_inventory_batches → tbl_drugs (same tables InventoryController uses)
        // Column names confirmed from InventoryController::listJson()
        $sql = "
            SELECT
                d.nId               AS drug_id,
                d.vGenericName      AS generic_name,
                d.vBrandName        AS brand_name,
                d.vDosageForm       AS dosage_form,
                d.vStrength         AS strength,
                b.nId               AS batch_id,
                b.vBatchNo          AS batch_number,
                b.dExpiryDate       AS expiry_date,
                b.nMrp              AS mrp,
                b.nSellingPrice     AS sale_price,
                b.nQtyAvailable     AS stock_qty,
                b.nGstPct           AS gst_pct,
                b.vHsnCode          AS hsn_code,
                CASE WHEN b.nQtyAvailable > 0 THEN 1 ELSE 0 END AS in_stock
            FROM tbl_drugs d
            INNER JOIN tbl_batches b ON b.nDrugId = d.nId
			WHERE b.nClinicId = :clinicId
              AND d.nStatus = 1
              AND b.dExpiryDate >= CURDATE()
              AND (
                  d.vGenericName LIKE :q1
                  OR d.vBrandName  LIKE :q2
                  OR b.vBatchNo    LIKE :q3
                  OR b.vHsnCode    LIKE :q4
              )
            ORDER BY
                in_stock    DESC,
                d.vGenericName ASC,
                b.dExpiryDate  ASC
            LIMIT 60
        ";

        $stmt = $pdo->prepare($sql);
		$stmt->execute([':clinicId' => $clinicId, ':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like]);        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Group batches under each drug (multiple batches per drug are common)
        $drugs = [];
        foreach ($rows as $row) {
            $drugId = (int) $row['drug_id'];
            if (!isset($drugs[$drugId])) {
                $drugs[$drugId] = [
                    'drug_id'     => $drugId,
                    'generic_name'=> $row['generic_name'],
                    'brand_name'  => $row['brand_name'],
                    'dosage_form' => $row['dosage_form'],
                    'strength'    => $row['strength'],
                    'total_stock' => 0.0,
                    'batches'     => [],
                ];
            }
            $drugs[$drugId]['total_stock'] += (float) $row['stock_qty'];
            $drugs[$drugId]['batches'][] = [
                'batch_id'    => (int)    $row['batch_id'],
                'batch_number'=> (string) $row['batch_number'],
                'expiry_date' => (string) $row['expiry_date'],
                'mrp'         => (float)  $row['mrp'],
                'sale_price'  => (float)  $row['sale_price'],
                'stock_qty'   => (float)  $row['stock_qty'],
                'gst_pct'     => (float)  $row['gst_pct'],
                'hsn_code'    => (string) $row['hsn_code'],
                'in_stock'    => (bool)   $row['in_stock'],
            ];
        }

        $this->jsonSuccess(['drugs' => array_values($drugs)]);
//} catch (\Exception $e) {
  //  $this->jsonError('Drug search failed: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(), 500);

      } catch (ForbiddenException $e) {
        $this->jsonError($e->getMessage(), 403);
    } catch (\Exception $e) {
        $this->jsonError('Drug search failed: ' . $e->getMessage(), 500);
    }
}

    /**
     * GET /billing/bills/{billId}
     * Show bill detail view with items, payments, state info
     */
	public function view(): void
	{
    try {
        $this->requirePermission('billing.view');
        $billId = (int) ($_GET['id'] ?? $_GET['billId'] ?? 0);
        if ($billId === 0) {
            $this->jsonError('Bill ID required', 400);
            return;
        }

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

        $input = json_decode(file_get_contents('php://input'), true) ?? [];

        $result = $this->billingService->createBill($input, $this->userId);

        if (!$result['success']) {
            $this->jsonValidation($result['errors'], $result['warnings']);
            return;
        }

        $billId = $result['billId'];

        // Save items if provided
        $items = $input['items'] ?? [];
        if (!empty($items)) {
            $itemRepo = new BillItemRepository($this->tenantId);
            foreach ($items as $item) {
                $itemRepo->addItem($billId, [
                    'nDrugId'       => (int)   ($item['nDrugId']      ?? 0),
                    'nBatchId'      => (int)   ($item['nBatchId']     ?? 0),
                    'vDrugName'     => (string)($item['vDrugName']    ?? ''),
                    'vBatchNumber'  => (string)($item['vBatchNumber'] ?? ''),
                    'dExpiryDate'   => (string)($item['dExpiryDate']  ?? date('Y-m-d')),
                    'nQty'          => (float) ($item['nQty']         ?? 1),
                    'nMrp'          => (float) ($item['nMrp']         ?? 0),
                    'nSellingPrice' => (float) ($item['nSellingPrice'] ?? 0),
                    'nDiscountPct'  => (float) ($item['nDiscountPct'] ?? 0),
                    'nGstPct'       => (float) ($item['nGstPct']      ?? 0),
                    'nLineTotal'    => (float) ($item['nLineTotal']   ?? 0),
                ]);
            }
        }
// Calculate and save totals from items
if (!empty($items)) {
    $subtotal = 0;
    $gstTotal = 0;
    foreach ($items as $item) {
        $qty        = (float)($item['nQty']         ?? 0);
        $price      = (float)($item['nSellingPrice'] ?? 0);
        $discPct    = (float)($item['nDiscountPct']  ?? 0);
        $gstPct     = (float)($item['nGstPct']       ?? 0);
        $lineTotal  = (float)($item['nLineTotal']    ?? ($qty * $price));
        $discAmt    = $lineTotal * ($discPct / 100);
        $taxable    = $lineTotal - $discAmt;
        $gstAmt     = $taxable * ($gstPct / 100);
        $subtotal  += $lineTotal;
        $gstTotal  += $gstAmt;
    }
    $discountTotal  = 0;
    $taxableAmount  = $subtotal - $discountTotal;
    $grandTotal     = $taxableAmount + $gstTotal;
    $this->billingService->calculateAndSaveTotals(
        $billId, $subtotal, $discountTotal, $taxableAmount, $gstTotal, $grandTotal
    );
}
        $this->cacheDraftBill($billId, [
            'billId'      => $billId,
            'vBillNumber' => $input['vBillNumber'],
            'items'       => $items,
            'createdAt'   => date('Y-m-d H:i:s'),
        ]);

        $this->logAction('CREATE', 'bill', $billId, ['vBillNumber' => $input['vBillNumber']]);

        $this->jsonSuccess([
            'billId'      => $billId,
            'vBillNumber' => $input['vBillNumber'],
            'message'     => 'Bill created successfully',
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
 * GET /billing/verificationQueue
 * Get pending verification queue for the POS screen
 */
public function verificationQueue(): void
{
    try {
        $this->requirePermission('billing.view');

        $page    = (int) ($_GET['page']    ?? 1);
        $perPage = (int) ($_GET['perPage'] ?? 25);

        $result = $this->billVerificationService->getVerificationQueue($page, $perPage);

        $this->jsonSuccess([
            'queue'    => $result['queue'],
            'total'    => $result['total'],
            'page'     => $result['page'],
            'per_page' => $result['per_page'],
        ]);

    } catch (ForbiddenException $e) {
        $this->jsonError($e->getMessage(), 403);
    } catch (\Exception $e) {
        $this->jsonError('Failed to load verification queue: ' . $e->getMessage(), 500);
    }
}
    /**
     * POST /billing/bills/{billId}/verify/send
     * Send bill to verification queue
     */
	 
	 
	 
    public function sendToVerification(): void
    {
        try {
            $this->requirePermission('billing.create');

			$input  = json_decode(file_get_contents('php://input'), true) ?? [];
			$billId = (int) ($input['billId'] ?? $_POST['billId'] ?? 0);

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

            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
			$billId = (int) ($input['billId'] ?? $_POST['billId'] ?? 0);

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

            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
				$billId = (int) ($input['billId'] ?? $_POST['billId'] ?? 0);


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
        // dashboard() is always an AJAX endpoint — no HTML rendering needed
        try {
            $this->requirePermission('billing.view');

            $billRepo        = new BillingRepository($this->tenantId);
            $lockRepo        = new BillLockRepository($this->tenantId);
            $verifyService   = $this->billVerificationService;
            $deliveryService = $this->billDeliveryService;

            // getActiveLocks() lives on BillLockRepository, not BillLockService
            $activeLocks = $lockRepo->getActiveLocks();

            $this->jsonSuccess([
                'billCounts'          => $billRepo->getStateCountsForDashboard(),
                'activeLocks'         => count($activeLocks),
                'pendingVerification' => $verifyService->getPendingCount(),
                'pendingDelivery'     => $deliveryService->getPendingDeliveryCount(),
            ]);

        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to load dashboard: ' . $e->getMessage(), 500);
        }
    }
}
