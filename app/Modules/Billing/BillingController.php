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
    private BillPaymentService $billPaymentService;
    
    // ── Session/context properties ──────────────────────────────────────────
    private int    $tenantId;
    private int    $userId;
    private string $userRole;
    private int    $counterId;
    private string $counterName;
 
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
        $billPaymentRepository = new BillPaymentRepository($tenantId);
        $this->billPaymentService = new BillPaymentService(
            $tenantId,
            $billPaymentRepository,
            $billingRepository,
            $billItemRepository,
            $billDeliveryRepository   // ← was missing; creates delivery log on full payment
        );

        // ── Step 4: Get context from session (AFTER services init) ──────────
        $this->tenantId  = (int)    ($_SESSION['tenant_id']   ?? 1);
        $this->userId    = (int)    ($_SESSION['user_id']      ?? 0);
        $this->userRole  = (string) ($_SESSION['role']         ?? $_SESSION['user_role'] ?? 'operator');
        $this->counterId   = (int)    ($_SESSION['counter_id']   ?? 1);
        $this->counterName = (string) ($_SESSION['counter_name'] ?? 'Counter 1');


        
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
            //'biller'   => ['billing.view', 'billing.create', 'billing.hold', 'billing.retrieve'],
			'biller' => ['billing.view', 'billing.create', 'billing.hold', 'billing.retrieve', 'billing.collect'],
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
                        'search'        => $filter['search']        ?? ($_GET['q']              ?? ''),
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

        // ── Barcode-aware lookup ──────────────────────────────────────────────
        // A scanner emits either a plain 1D code (just digits/chars) or a
        // concatenated GS1 "2D" payload (AI 01 = GTIN, optionally followed
        // by AI 10 batch, AI 17 expiry, AI 21 serial — the format used on
        // Indian pharma track-and-trace / Schedule H1 packs). Either way,
        // the GTIN is what identifies the *drug*, so we extract it and try
        // an EXACT match against tbl_drugs.vBarcode first — this lets a
        // single scan jump straight to the right item instead of relying
        // on fuzzy name matching (which barcodes don't match at all).
        $scannedGtin   = null;
        $scannedGtinLoose = false; // true = "looks like a code but might just be a search term"
        $scannedBatch  = null;
        $scannedExpiry = null; // Y-m-d, parsed from GS1 AI 17 (YYMMDD)
        $scannedSerial = null;
        $stripped      = preg_replace('/[\x1D\x1C\x1E\x1F]/', '', $query); // strip FNC1/group separators
        if (preg_match('/^01(\d{14})/', $stripped, $m) || preg_match('/\(01\)(\d{14})/', $stripped, $m)) {
            $scannedGtin = $m[1];
            // Best-effort parse of the remaining AIs (10 = batch/lot, 17 = expiry YYMMDD, 21 = serial)
            $rest = substr($stripped, strpos($stripped, $scannedGtin) + 14);
            if (preg_match('/17(\d{6})/', $rest, $em)) {
                $yy = substr($em[1], 0, 2); $mm = substr($em[1], 2, 2); $dd = substr($em[1], 4, 2);
                $scannedExpiry = '20' . $yy . '-' . $mm . '-' . ($dd === '00' ? '01' : $dd);
            }
            if (preg_match('/10([^\x1D]{1,20}?)(?=1[07]\d|21\d|$)/', $rest, $bm)) {
                $scannedBatch = trim($bm[1]);
            }
            if (preg_match('/21([^\x1D]{1,20})$/', $rest, $sm)) {
                $scannedSerial = trim($sm[1]);
            }
        } elseif (preg_match('/^\d{8,14}$/', $stripped)) {
            // Plain 1D barcode (EAN-13/UPC/etc.) — digits only, typical lengths
            $scannedGtin = $stripped;
        } elseif (preg_match('/^[A-Za-z0-9\-\.]{6,40}$/', $stripped) && preg_match('/\d/', $stripped)) {
            // Plain 1D barcode in CODE128/CODE39 etc. — these can be alphanumeric
            // (e.g. "YAYB2T019960"), unlike EAN/UPC which are digits-only. We can't
            // be 100% sure this isn't a search term, so we don't force a "not found"
            // message here — just try an exact vBarcode match; if that comes up
            // empty we silently fall through to the normal fuzzy name search below.
            $scannedGtin       = $stripped;
            $scannedGtinLoose  = true;
        }

        if ($scannedGtin !== null) {
            $byBarcode = $pdo->prepare("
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
                  AND d.vBarcode = :gtin
                  AND b.dExpiryDate >= CURDATE()
                ORDER BY
                    -- Prefer the exact batch the scan told us about (if any), then FEFO
                    (CASE WHEN :batchNo IS NOT NULL AND b.vBatchNo = :batchNo2 THEN 0 ELSE 1 END) ASC,
                    b.dExpiryDate ASC
                LIMIT 20
            ");
            $byBarcode->execute([
                ':clinicId' => $clinicId,
                ':gtin'     => $scannedGtin,
                ':batchNo'  => $scannedBatch,
                ':batchNo2' => $scannedBatch,
            ]);
            $barcodeRows = $byBarcode->fetchAll(\PDO::FETCH_ASSOC);

            if ($barcodeRows) {
                $drugs = [];
                foreach ($barcodeRows as $row) {
                    $drugId = (int) $row['drug_id'];
                    if (!isset($drugs[$drugId])) {
                        $drugs[$drugId] = [
                            'drug_id'      => $drugId,
                            'generic_name' => $row['generic_name'],
                            'brand_name'   => $row['brand_name'],
                            'dosage_form'  => $row['dosage_form'],
                            'strength'     => $row['strength'],
                            'total_stock'  => 0.0,
                            'batches'      => [],
                        ];
                    }
                    $drugs[$drugId]['total_stock'] += (float) $row['stock_qty'];
                    $drugs[$drugId]['batches'][] = [
                        'batch_id'     => (int)    $row['batch_id'],
                        'batch_number' => (string) $row['batch_number'],
                        'expiry_date'  => (string) $row['expiry_date'],
                        'mrp'          => (float)  $row['mrp'],
                        'sale_price'   => (float)  $row['sale_price'],
                        'stock_qty'    => (float)  $row['stock_qty'],
                        'gst_pct'      => (float)  $row['gst_pct'],
                        'hsn_code'     => (string) $row['hsn_code'],
                        'in_stock'     => (bool)   $row['in_stock'],
                    ];
                }

                $this->jsonSuccess([
                    'drugs'        => array_values($drugs),
                    'scan'         => [
                        'matched'  => true,
                        'gtin'     => $scannedGtin,
                        'batch'    => $scannedBatch,
                        'expiry'   => $scannedExpiry,
                        'serial'   => $scannedSerial,
                    ],
                ]);
                return;
            }

            if (!$scannedGtinLoose) {
                // Looked unambiguously like a barcode (GS1 payload or digits-only
                // EAN/UPC) but nothing in the catalogue matches it yet — tell the
                // frontend so it can prompt "not found, add manually?" rather than
                // silently falling through to a useless fuzzy search on digits.
                $this->jsonSuccess([
                    'drugs' => [],
                    'scan'  => [
                        'matched' => false,
                        'gtin'    => $scannedGtin,
                        'batch'   => $scannedBatch,
                        'expiry'  => $scannedExpiry,
                        'serial'  => $scannedSerial,
                    ],
                ]);
                return;
            }
            // Else: this was an alphanumeric code-like string (could be a CODE128
            // barcode with no matching drug yet, OR just a search term that happens
            // to contain digits) — fall through to the normal fuzzy name search
            // below instead of blocking it with a "barcode not found" message.
        }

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

            $items = $itemRepo->getItemsWithStock($billId);

            $this->logAction('VIEW', 'bill', $billId);

            // [FIX-2026-06-11-K] Include verification status + rejection reason
            $verifyRepo   = new BillVerificationRepository($this->tenantId);
            $verifStatus  = $verifyRepo->getVerificationStatus($billId);

            $this->jsonSuccess([
                'bill'         => $bill,
                'items'        => $items,
                'itemCount'    => count($items),
                'verification' => $verifStatus ? [
                    'status'   => $verifStatus['nVerificationStatus'] ?? null,
                    'reason'   => $verifStatus['vRejectionReason']   ?? $verifStatus['vReason'] ?? null,
                    'severity' => $verifStatus['nSeverity']          ?? null,
                    'by'       => $verifStatus['nVerifiedByUser']    ?? null,
                    'at'       => $verifStatus['dVerifiedAt']        ?? null,
                ] : null,
                'canHold'    => $this->hasPermission('billing.hold') && $bill['nBillState'] === 'DRAFT',
                'canVerify'  => $this->hasPermission('billing.verify'),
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
    /**
     * Resolve a drug/batch reference pair sent from the cart into values safe
     * to store in tbl_bill_items. Manual line items use placeholder ids like
     * "manual_1718987654321" / null, which are NOT real catalog rows. But
     * tbl_bill_items.nDrugId / nBatchId are NOT NULL *and* carry FK constraints
     * to tbl_drugs / tbl_batches (fk_bill_items_drug etc.) — neither 0 nor NULL
     * satisfies that, so we point manual lines at a lazily-created
     * "Manual / Misc Entry" placeholder drug+batch instead.
     *
     * @return array{0:int,1:int} [resolvedDrugId, resolvedBatchId]
     */
    private function resolveItemCatalogRefs($drugIdRaw, $batchIdRaw, BillItemRepository $itemRepo): array
    {
        $drugId  = (is_numeric($drugIdRaw)  && (int) $drugIdRaw  > 0) ? (int) $drugIdRaw  : null;
        $batchId = (is_numeric($batchIdRaw) && (int) $batchIdRaw > 0) ? (int) $batchIdRaw : null;

        if ($drugId === null || $batchId === null) {
            [$placeholderDrugId, $placeholderBatchId] = $itemRepo->getOrCreateManualPlaceholder();
            $drugId  = $drugId  ?? $placeholderDrugId;
            $batchId = $batchId ?? $placeholderBatchId;
        }

        return [$drugId, $batchId];
    }

    /**
     * Manual line items send a placeholder expiry like "—" (no batch to read
     * an expiry from). MySQL rejects that as an invalid DATE value, which was
     * the other half of the 500 on /billing/store. Fall back to today's date
     * whenever the value isn't a real Y-m-d date.
     */
    private function resolveItemDate($value): string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }
        return date('Y-m-d');
    }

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
                [$resolvedDrugId, $resolvedBatchId] = $this->resolveItemCatalogRefs(
                    $item['nDrugId']  ?? null,
                    $item['nBatchId'] ?? null,
                    $itemRepo
                );
                $itemRepo->addItem($billId, [
                    'nDrugId'       => $resolvedDrugId,
                    'nBatchId'      => $resolvedBatchId,
                    'vDrugName'     => (string)($item['vDrugName']    ?? ''),
                    'vBatchNumber'  => (string)($item['vBatchNumber'] ?? ''),
                    'dExpiryDate'   => $this->resolveItemDate($item['dExpiryDate'] ?? null),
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
        $baseTotal  = round($qty * $price, 2);
        $discAmt    = round($baseTotal * $discPct / 100, 2);
        $taxable    = $baseTotal - $discAmt;
        $gstAmt     = round($taxable * $gstPct / 100, 2);
        $lineTotal  = round($taxable + $gstAmt, 2);
        // If client sent a non-zero lineTotal, trust it; else use server calc
        $sentLine   = (float)($item['nLineTotal'] ?? 0);
        if ($sentLine > 0) $lineTotal = round($sentLine, 2);
        $subtotal  += $baseTotal;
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

    // ── CANCEL BILL ──────────────────────────────────────────────────────────

    /**
     * POST /billing/cancel
     * Cancel a bill in DRAFT, BILLING, or HELD state.
     * Sets state to CANCELLED and soft-deletes items (nStatus = 3).
     * Bill record stays in DB for audit trail.
     */
    public function cancel(): void
    {
        try {
            $this->requirePermission('billing.cancel');

            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? $_POST['billId'] ?? 0);
            $reason = (string) ($input['reason'] ?? 'Operator cancelled');

            if ($billId === 0) {
                throw new NotFoundException('Bill ID required');
            }

            $billRepo = new BillingRepository($this->tenantId);
            $bill     = $billRepo->getById($billId);

            if (!$bill) {
                throw new NotFoundException('Bill not found');
            }

            // Only allow cancellation of pre-payment states
            $cancellableStates = ['DRAFT', 'BILLING', 'HELD', 'IN_VERIFICATION', 'VERIFIED', 'PAYMENT_READY', 'VERIFICATION_REJECTED'];  // [FIX-2026-06-11]
            if (!in_array($bill['nBillState'], $cancellableStates, true)) {
                throw new ValidationException(
                    'Cannot cancel a bill in ' . $bill['nBillState'] . ' state.',
                    ['Bill has already been paid or is in delivery.']
                );
            }

            // Soft-delete all line items
            $itemRepo = new BillItemRepository($this->tenantId);
            $itemRepo->softDeleteByBill($billId);

            // Mark bill as CANCELLED
            $billRepo->updateBillState($billId, 'CANCELLED');

            // Release lock if held
            if ($bill['nBillState'] === 'HELD') {
                $lockRepo = new BillLockRepository($this->tenantId);
                if ($lockRepo->isLocked($billId)) {
                    $lockRepo->unlock($billId, $this->userId);
                }
            }

            $this->logAction('CANCEL', 'bill', $billId, ['reason' => $reason]);

            $this->jsonSuccess([
                'billId'  => $billId,
                'message' => 'Bill cancelled successfully.',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (ValidationException $e) {
            $this->jsonValidation($e->getErrors());
        } catch (\Exception $e) {
            $this->jsonError('Failed to cancel bill: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/deleteBill
     * Hard-delete a bill (DRAFT/BILLING/HELD only, no payment made).
     * Sets nStatus=3 on bill + soft-deletes all items. Used when cancelling a retrieved bill.
     */
    public function deleteBill(): void
    {
        try {
            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? 0);
            if ($billId === 0) throw new NotFoundException('Bill ID required');

            $billRepo = new BillingRepository($this->tenantId);
            $bill     = $billRepo->getById($billId);
            if (!$bill) throw new NotFoundException('Bill not found');

            $deletable = ['DRAFT', 'BILLING', 'HELD'];
            if (!in_array($bill['nBillState'], $deletable, true)) {
                throw new ValidationException(
                    'Cannot delete a bill in ' . $bill['nBillState'] . ' state.',
                    ['Only pre-payment bills can be deleted.']
                );
            }

            // Release any lock if held
            if ($bill['nBillState'] === 'HELD') {
                $lockRepo = new BillLockRepository($this->tenantId);
                if ($lockRepo->isLocked($billId)) {
                    $lockRepo->unlock($billId, $this->userId);
                }
            }

            // Soft-delete all items
            $itemRepo = new BillItemRepository($this->tenantId);
            $itemRepo->softDeleteByBill($billId);

            // Hard-delete the bill (nStatus = 3)
            $billRepo->deleteBill($billId);

            $this->logAction('DELETE', 'bill', $billId);

            $this->jsonSuccess(['billId' => $billId, 'message' => 'Bill deleted.']);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ValidationException $e) {
            $this->jsonValidation($e->getErrors());
        } catch (\Exception $e) {
            $this->jsonError('Failed to delete bill: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/resyncItems
     * Replace all items for an existing bill (retrieved bill flow).
     * Deletes current items, re-inserts from payload, recalculates totals.
     */
    public function resyncItems(): void
    {
        try {
            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? 0);
            $items  = $input['items'] ?? [];

            if ($billId === 0) throw new NotFoundException('Bill ID required');
            if (empty($items)) throw new ValidationException('No items provided', ['Cart is empty.']);

            $billRepo = new BillingRepository($this->tenantId);
            $bill     = $billRepo->getById($billId);
            if (!$bill) throw new NotFoundException('Bill not found');

            // Patch customer fields if provided (name/phone may have changed since retrieve)
            $custName  = isset($input['vCustomerName'])  ? trim((string)$input['vCustomerName'])  : null;
            $custPhone = isset($input['vCustomerPhone']) ? trim((string)$input['vCustomerPhone']) : null;
            $notes     = isset($input['vNotes'])         ? trim((string)$input['vNotes'])         : null;
            if ($custName !== null || $custPhone !== null) {
                $billRepo->updateCustomerInfo($billId, $custName, $custPhone, $notes);
            }

            $itemRepo = new BillItemRepository($this->tenantId);

            // Replace all items
            $itemRepo->softDeleteByBill($billId);

            $subTotal = 0; $discTotal = 0; $gstTotal = 0;
            foreach ($items as $it) {
                $qty       = (float)($it['nQty']        ?? $it['qty']     ?? 1);
                $mrp       = (float)($it['nMrp']        ?? $it['mrp']     ?? 0);
                $discPct   = (float)($it['nDiscountPct']?? $it['discPct'] ?? 0);
                $gstPct    = (float)($it['nGstPct']     ?? $it['gstPct']  ?? 0);
                // Recalculate lineTotal server-side — don't trust 0 from client
                $sentTotal = (float)($it['nLineTotal'] ?? 0);
                $calcTotal = round($qty * $mrp * (1 - $discPct/100) * (1 + $gstPct/100), 2);
                $lineTotal = ($sentTotal > 0) ? round($sentTotal, 2) : $calcTotal;
                [$resolvedDrugId, $resolvedBatchId] = $this->resolveItemCatalogRefs(
                    $it['nDrugId']  ?? $it['id']      ?? null,
                    $it['nBatchId'] ?? $it['batchId'] ?? null,
                    $itemRepo
                );
                $itemRepo->addItem($billId, [
                    'nDrugId'       => $resolvedDrugId,
                    'nBatchId'      => $resolvedBatchId,
                    'vDrugName'     => (string)($it['vDrugName']  ?? $it['name']    ?? ''),
                    'vBatchNumber'  => (string)($it['vBatchNumber']?? $it['batch']   ?? ''),
                    'dExpiryDate'   => $this->resolveItemDate($it['dExpiryDate'] ?? $it['exp'] ?? null),
                    'nQty'           => $qty,
                    'nMrp'           => $mrp,
                    'nSellingPrice'  => $mrp,
                    'nDiscountPct'   => $discPct,
                    'nDiscountAmount'=> round($qty * $mrp * $discPct / 100, 2),
                    'nGstPct'        => $gstPct,
                    'nGstAmount'     => round($lineTotal * $gstPct / (100 + $gstPct), 2),
                    'nLineTotal'     => $lineTotal,
                ]);
                $baseTotal  = round($qty * $mrp, 2);
                $discAmt    = round($baseTotal * $discPct / 100, 2);
                $subTotal  += $baseTotal;
                $discTotal += $discAmt;
                $gstTotal  += round(($baseTotal - $discAmt) * $gstPct / 100, 2);
            }

            $taxable    = $subTotal - $discTotal;
            $grandTotal = round($taxable + $gstTotal, 2);
            $amountPaid = (float)($bill['nAmountPaid']   ?? 0);
            $pending    = max(0, $grandTotal - $amountPaid);

            $billRepo->updateAmounts($billId, $subTotal, $discTotal, $taxable, $gstTotal, $grandTotal, $amountPaid, $pending);

            $this->jsonSuccess(['billId' => $billId, 'grandTotal' => $grandTotal, 'message' => 'Items synced.']);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ValidationException $e) {
            $this->jsonValidation($e->getErrors());
        } catch (\Exception $e) {
            $this->jsonError('Failed to sync items: ' . $e->getMessage(), 500);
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

            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? $_POST['billId'] ?? 0);
            $reason = (string) ($input['reason'] ?? $input['vReason'] ?? 'On hold');

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $lockService = $this->billLockService;

            $result = $lockService->lockBill(
                billId:    $billId,
                userId:    $this->userId,
                reason:    $reason,
                counterId: (int) ($input['counterId'] ?? $_SESSION['counter_id'] ?? 1)
            );

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('HOLD', 'bill', $billId, ['reason' => $reason]);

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
            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? $_POST['billId'] ?? 0);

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

            // Include bill items WITH current stock qty for POS validation
            $itemRepo = new BillItemRepository($this->tenantId);
            $items    = $itemRepo->getItemsWithStock($billId);

            $this->jsonSuccess([
                'billId'  => $billId,
                'bill'    => $result['bill'],
                'items'   => $items,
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
     * POST /billing/sendToPayment
     * Flow 2: Skip verification — move bill directly to PAYMENT_READY.
     * Used when verification is disabled or biller has collect permission.
     *
     * POST body: { "billId": 123 }
     */
    public function sendToPayment(): void
    {
        try {
            $this->requirePermission('billing.create');

            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? 0);

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $billRepo = new BillingRepository($this->tenantId);
            $bill     = $billRepo->getById($billId);

            if (!$bill) {
                throw new NotFoundException("Bill #{$billId} not found.");
            }

            // Allow transition from DRAFT, BILLING, VERIFIED
            $allowed = ['DRAFT', 'BILLING', 'VERIFIED', 'PAYMENT_READY'];
            if (!in_array($bill['nBillState'], $allowed, true)) {
                $this->jsonError(
                    "Bill is in state '{$bill['nBillState']}' — cannot move to payment.", 422
                );
                return;
            }

            $billRepo->updateBillState($billId, 'PAYMENT_READY');

            $this->logAction('SEND_TO_PAYMENT', 'bill', $billId);

            $this->jsonSuccess([
                'billId'    => $billId,
                'billState' => 'PAYMENT_READY',
                'message'   => 'Bill ready for payment collection',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to send bill to payment: ' . $e->getMessage(), 500);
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
                'billId'      => $billId,
                'nBillState'  => 'VERIFICATION_REJECTED',
                'vReason'     => $input['vReason'] ?? '',       // [FIX-2026-06-11-K] return reason so frontend can show tooltip
                'nSeverity'   => $input['nSeverity'] ?? 'MEDIUM',
                'message'     => 'Bill rejected. Returned to biller for correction.',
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

    // ─────────────────────────────────────────────────────────────────────────
    // GET /billing/deliveryQueue
    // Bills in IN_DELIVERY state — for dispatch counter.
    // ─────────────────────────────────────────────────────────────────────────
    public function deliveryQueue(): void
    {
        try {
            $this->requirePermission('billing.view');

            $status  = $_GET['status']  ?? 'PENDING';
            $page    = (int)($_GET['page']    ?? 1);
            $perPage = (int)($_GET['perPage'] ?? 25);

            $result = $this->billDeliveryService->getDeliveryQueue($status, $page, $perPage);

            $this->jsonSuccess([
                'queue'    => $result['queue']    ?? [],
                'total'    => $result['total']    ?? 0,
                'page'     => $result['page']     ?? $page,
                'per_page' => $result['per_page'] ?? $perPage,
            ]);

        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to load delivery queue: ' . $e->getMessage(), 500);
        }
    }

    public function verifyDelivery(): void
    {
        try {
            $this->requirePermission('billing.deliver');

            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? 0);

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $deliveryService = $this->billDeliveryService;

            $result = $deliveryService->verifyDelivery(
                billId: $billId,
                nItemsVerified: (int) ($input['nItemsVerified'] ?? 0),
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

            // Front-end sends this as a JSON body (Content-Type: application/json),
            // which PHP never populates into $_POST — read it the same way
            // verifyDelivery() does, otherwise billId is always 0 → "Bill not found".
            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? $_POST['billId'] ?? 0);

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

    // ── PAYMENT COLLECTION ────────────────────────────────────────────────────

    /**
     * POST /billing/collectPayment
     * Collect payment for a PAYMENT_READY or PARTIALLY_PAID bill.
     *
     * POST body:
     * {
     *     "billId":        123,
     *     "paymentMode":   "cash",        // cash|card|upi|credit|cheque
     *     "amount":        250.00,
     *     "transactionId": ""             // required for non-cash
     * }
     */
    public function collectPayment(): void
    {
        try {
            $this->requirePermission('billing.collect');

            $input         = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId        = (int)    ($input['billId']        ?? 0);
            $paymentMode   = (string) ($input['paymentMode']   ?? 'CASH');
            $amount        = (float)  ($input['amount']        ?? 0);
            $transactionId = (string) ($input['transactionId'] ?? '');

            if ($billId === 0) {
                throw new NotFoundException('Bill ID is required');
            }

            $result = $this->billPaymentService->collectPayment(
                $billId,
                $paymentMode,
                $amount,
                $transactionId,
                $this->userId
            );

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('COLLECT_PAYMENT', 'bill', $billId, [
                'mode'   => $paymentMode,
                'amount' => $amount,
                'state'  => $result['billState'],
            ]);

            $this->jsonSuccess([
                'billId'        => $billId,
                'amountPaid'    => $result['amountPaid'],
                'pendingAmount' => $result['pendingAmount'],
                'billState'     => $result['billState'],
                'paymentStatus' => $result['paymentStatus'],
                'message'       => $result['billState'] === 'IN_DELIVERY'
                                    ? '✓ Payment complete — sent to delivery queue'
                                    : '✓ Partial payment recorded',
                'changeAmount'  => $result['changeAmount'] ?? 0,
                'warnings'      => $result['warnings'],
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Payment failed: ' . $e->getMessage(), 500);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GET /billing/dashboard
    // Returns bill state counts + pending queue depths for the dashboard KPIs.
    // ─────────────────────────────────────────────────────────────────────────
    public function dashboard(): void
    {
        try {
            $this->requirePermission('billing.view');

            $billingRepo  = new BillingRepository($this->tenantId);
            $stateCounts  = $billingRepo->getStateCountsForDashboard();

            // Recent bills for dashboard table (last 10)
            $recent = $billingRepo->getAll([], 1, 10);

            $this->jsonSuccess([
                'billCounts'          => $stateCounts,
                'pendingVerification' => (int)($stateCounts['IN_VERIFICATION'] ?? 0),
                'pendingDelivery'     => (int)($stateCounts['IN_DELIVERY']     ?? 0),
                'activeLocks'         => (int)($stateCounts['HELD']            ?? 0),
                'counterId'           => $this->counterId,
                'counterName'         => $this->counterName,
                'recentBills'         => $recent['data'] ?? [],
                'userName'            => $_SESSION['user_name'] ?? $_SESSION['name'] ?? '',
            ]);

        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Dashboard load failed: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /billing/paymentQueue
     * Bills awaiting payment (PAYMENT_READY + PARTIALLY_PAID) — cashier panel.
     */
    public function paymentQueue(): void
    {
        try {
            $this->requirePermission('billing.view');

            $page    = (int) ($_GET['page']    ?? 1);
            $perPage = (int) ($_GET['perPage'] ?? 50);

            $result = $this->billPaymentService->getPaymentQueue($page, $perPage);

            $this->jsonSuccess([
                'queue'    => $result['data'],
                'total'    => $result['total'],
                'page'     => $result['page'],
                'per_page' => $result['per_page'],
            ]);

        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to load payment queue: ' . $e->getMessage(), 500);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GET /billing/paymentHistory?billId=123
    // ─────────────────────────────────────────────────────────────────────────
    public function paymentHistory(): void
    {
        try {
            $this->requirePermission('billing.view');

            $billId = (int)($_GET['billId'] ?? 0);
            if ($billId <= 0) {
                $this->jsonError('billId is required', 400);
                return;
            }

            $history = $this->billPaymentService->getPaymentHistory($billId);
            $this->jsonSuccess(['payments' => $history]);

        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to load payment history: ' . $e->getMessage(), 500);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // GET /billing/printReceipt?billId=123
    // Renders a printable HTML receipt (not JSON).
    // ─────────────────────────────────────────────────────────────────────────
    public function printReceipt(): void
    {
        $billId = (int)($_GET['billId'] ?? 0);
        if ($billId <= 0) {
            http_response_code(400);
            echo 'Invalid bill ID.';
            return;
        }

        $billingRepository     = new BillingRepository($this->tenantId);
        $billItemRepository    = new BillItemRepository($this->tenantId);
        $billPaymentRepository = new BillPaymentRepository($this->tenantId);

        $bill = $billingRepository->getById($billId);
        if (!$bill) {
            http_response_code(404);
            echo 'Bill not found.';
            return;
        }

        $items    = $billItemRepository->getItems($billId);
        $payments = $billPaymentRepository->getByBillId($billId);

        $clinicName    = $_SESSION['clinic_name']    ?? 'PharmaCare';
        $clinicAddress = $_SESSION['clinic_address'] ?? '';
        $clinicPhone   = $_SESSION['clinic_phone']   ?? '';

        require ROOT_PATH . '/views/billing/receipt.php';
    }

    // ── DELIVERY EXTENSIONS ────────────────────────────────────────────────────

    /**
     * POST /billing/rejectDelivery
     * Reject a delivery — sends bill back to PAID state.
     */
    public function rejectDelivery(): void
    {
        try {
            $this->requirePermission('billing.deliver');

            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? 0);
            $reason = (string) ($input['reason'] ?? 'Delivery rejected');

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $result = $this->billDeliveryService->rejectDelivery($billId, $this->userId, $reason);

            if (!$result['success']) {
                $this->jsonValidation($result['errors'], $result['warnings']);
                return;
            }

            $this->logAction('REJECT_DELIVERY', 'bill', $billId, ['reason' => $reason]);

            $this->jsonSuccess([
                'billId'  => $billId,
                'message' => 'Delivery rejected — bill returned to payment queue.',
            ]);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to reject delivery: ' . $e->getMessage(), 500);
        }
    }

    /**
     * POST /billing/markReadyForDelivery
     * Move a PAID bill back into the delivery queue.
     */
    public function markReadyForDelivery(): void
    {
        try {
            $this->requirePermission('billing.deliver');

            $input  = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId = (int) ($input['billId'] ?? 0);

            if ($billId === 0) {
                throw new NotFoundException('Bill not found');
            }

            $billRepo = new BillingRepository($this->tenantId);
            $bill     = $billRepo->getById($billId);
            if (!$bill) throw new NotFoundException('Bill not found');

            if ($bill['nBillState'] !== 'PAID') {
                throw new ValidationException('Bill must be in PAID state to dispatch.', []);
            }

            $billRepo->updateBillState($billId, 'IN_DELIVERY');
            $this->logAction('REDISPATCH_DELIVERY', 'bill', $billId);

            $this->jsonSuccess(['billId' => $billId, 'message' => 'Bill sent to delivery queue.']);

        } catch (NotFoundException $e) {
            $this->jsonError($e->getMessage(), 404);
        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (ValidationException $e) {
            $this->jsonValidation($e->getErrors());
        } catch (\Exception $e) {
            $this->jsonError('Failed to dispatch: ' . $e->getMessage(), 500);
        }
    }
    /**
     * POST /billing/updateCustomer
     * Patches vCustomerName / vCustomerPhone / vDoctorName on an existing bill.
     * Called by the 1.5s debounced autosave when customer fields change.
     */
    public function updateCustomer(): void
    {
        try {
            $this->requirePermission('billing.create');
            $input     = json_decode(file_get_contents('php://input'), true) ?? [];
            $billId    = (int)   ($input['billId']         ?? 0);
            $custName  = trim((string)($input['vCustomerName']  ?? '')) ?: null;
            $custPhone = trim((string)($input['vCustomerPhone'] ?? '')) ?: null;
            $notes     = trim((string)($input['vNotes']         ?? $input['vNotes'] ?? $input['vDoctorName'] ?? '')) ?: null;
            $custId    = isset($input['nCustomerId']) && $input['nCustomerId']
                         ? (int)$input['nCustomerId'] : null;

            if ($billId === 0) {
                $this->jsonError('Bill ID required', 422);
                return;
            }

            $billRepo = new BillingRepository($this->tenantId);
            $bill     = $billRepo->getById($billId);
            if (!$bill) {
                $this->jsonError('Bill not found', 404);
                return;
            }

            $billRepo->updateCustomerInfo($billId, $custName, $custPhone, $notes, $custId);

            $this->jsonSuccess([
                'billId'        => $billId,
                'vCustomerName' => $custName ?? $bill['vCustomerName'],
                'message'       => 'Customer info updated',
            ]);

        } catch (ForbiddenException $e) {
            $this->jsonError($e->getMessage(), 403);
        } catch (\Exception $e) {
            $this->jsonError('Failed to update customer: ' . $e->getMessage(), 500);
        }
    }


}