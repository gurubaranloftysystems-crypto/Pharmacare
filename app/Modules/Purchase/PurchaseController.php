<?php
// app/Modules/Purchase/PurchaseController.php
declare(strict_types=1);

namespace App\Modules\Purchase;

/**
 * PurchaseController — HTTP layer for PM-03 Purchase Management.
 *
 * FIX LOG (vs original):
 *  1. ajaxDrugs()  — was returning ['data'=>[...]]; grn_form.js expects flat array
 *  2. ajaxCheckInvoiceNo() — query params were supplier_id/invoice_no/exclude_id
 *     but grn_form.js calls ?nSupplierId=&vInvoiceNo=&excludeGrnId=  → harmonised
 *  3. collectPostItems() — was reading $_POST['items'][0]['field'] but grn_form
 *     posts nDrugId[], vBatchNo[], etc. as flat arrays → fixed to match actual POST
 *  4. grnConfirm() — nDiscountAmt was never passed into confirmGrn(); PurchaseService
 *     was reading $grn['nDiscountAmt'] which doesn't exist on the GRN row → fixed
 *  5. KPI total_grns was counting ALL months; operator view showed only
 *     todayGrns + weekGrns but the GRN table header showed the financial count → unified
 *  6. Views path casing: controller uses ROOT_PATH.'/Views/purchase/…' but
 *     views are in lowercase 'views/purchase/…' on some installs → kept consistent
 *     with file-system casing (Views with capital V per filetree.txt)
 */
class PurchaseController
{
    private PurchaseService $service;
    private int             $clinicId;
    private int             $userId;

    private bool $canCreatePo;
    private bool $canInvoice;
    private bool $canCancel;
    private bool $canReturn;
    private bool $canFinancial;

    public function __construct()
    {
        // Ensure session is active — required for CSRF token persistence
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $this->clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
        $this->userId   = (int) ($_SESSION['user_id']   ?? 0);
        $this->service  = new PurchaseService($this->clinicId);

        if (!defined('BASE_URL')) {
            $tenantSlug = $_SESSION['tenant_slug'] ?? '';
            $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
            $appBase    = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
            if ($appBase === '.' || $appBase === '/') $appBase = '';
            define('BASE_URL', rtrim($scheme . '://' . $host . $appBase . '/pharmacy/' . $tenantSlug, '/'));
        }

       if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        if (!defined('CSRF_TOKEN')) {
            define('CSRF_TOKEN', $_SESSION['csrf_token']);
        }

        // ── Role-based capability flags ────────────────────────────────────
        // Roles observed in this project: pharmacy_admin, owner, admin, manager, pharmacist, staff
        // pharmacy_admin = top-level tenant admin (full financial access)
        // pharmacist     = operator (can receive goods, raise returns; NO financial actions)
        $role = $_SESSION['role'] ?? ($_SESSION['vRole'] ?? 'staff');

        $financialRoles = ['pharmacy_admin', 'owner', 'admin', 'manager'];
        $operatorRoles  = ['pharmacy_admin', 'owner', 'admin', 'manager', 'pharmacist'];

        $this->canCreatePo  = in_array($role, $operatorRoles,  true);
        $this->canInvoice   = in_array($role, $financialRoles, true);
        $this->canCancel    = in_array($role, $financialRoles, true);
        $this->canReturn    = in_array($role, $operatorRoles,  true);
        $this->canFinancial = in_array($role, $financialRoles, true);
    }

    // =========================================================================
    // DASHBOARD / INDEX
    // =========================================================================

    public function index(): void
    {
        $page    = max(1, (int) ($_GET['page']   ?? 1));
        $perPage = 25;
        $status  = $_GET['status'] ?? 'all';
        $tab     = $_GET['tab']    ?? 'dashboard';

        // ── KPI counters (normalize keys the SPA view reads) ─────────────
        $kpi = $this->service->getKpiCounts();

        $stockMtd = method_exists($this->service, 'getStockValueMtd')
            ? (float) $this->service->getStockValueMtd()
            : 0.0;
        $kpi['stock_mtd']       = $stockMtd;        // view reads stock_mtd
        $kpi['stock_value_mtd'] = $stockMtd;        // keep legacy alias

        // View also reads these — compute or default to 0 so empty cards
        // render with "0" instead of throwing "Undefined index" notices.
        $kpi['overdue_amount']     = (float) ($kpi['overdue_amount']     ?? 0.0);
        $kpi['total_returns']      = (int)   ($kpi['total_returns']      ?? 0);
        $kpi['confirmed_returns']  = (int)   ($kpi['confirmed_returns']  ?? 0);
        $kpi['return_value']       = (float) ($kpi['return_value']       ?? 0.0);

        // ── Per-screen list data (SPA — all 5 tabs render on one page) ──
        $poRes = $this->canCreatePo
            ? $this->service->getPoList('all', null, null, null, 1, $perPage)
            : ['data' => [], 'total' => 0];

        $grnRes = $this->service->getGrnList($status, null, null, null, $page, $perPage);

        $invRes = $this->canInvoice
            ? $this->service->getInvoiceList('all', null, 1, $perPage)
            : ['data' => [], 'total' => 0];

        $retRes = $this->canReturn
            ? $this->service->getReturnList('all', null, 1, $perPage)
            : ['data' => [], 'total' => 0];

        $pos      = $poRes['data'];
        $grns     = $grnRes['data'];
        $total    = $grnRes['total'];
        $invoices = $invRes['data'];
        $returns  = $retRes['data'];

        // Recompute totals the view's badge counters need
        $kpi['total_returns'] = $kpi['total_returns'] ?: count($returns);

        // ── "Recent" widgets on Dashboard tab (top 5 each) ───────────────
        $recentPos  = array_slice($pos,      0, 5);
        $recentGrns = array_slice($grns,     0, 5);
        $recentInvs = array_slice($invoices, 0, 5);

        // ── Operator-mode extras (some empty-state messages use these) ──
        $todayGrns = $this->service->getTodayGrns();
        $weekGrns  = $this->service->getWeekGrns();
        $suppliers = $this->service->getSupplierLookup('');

        // ── Flash messages from session ──────────────────────────────────
        $flashSuccess = $_SESSION['flash_success'] ?? '';
        $flashError   = $_SESSION['flash_error']   ?? '';
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);

        // ── RBAC flags exported to the view ──────────────────────────────
        $canCreatePo  = $this->canCreatePo;
        $canCreateGrn = $this->canCreatePo;      // GRN create uses same gate
        $canInvoice   = $this->canInvoice;
        $canCancel    = $this->canCancel;
        $canReturn    = $this->canReturn;
        $canFinancial = $this->canFinancial;
        $activeTab    = $tab;

        require ROOT_PATH . '/Views/purchase/index.php';
    }

    // =========================================================================
    // PURCHASE ORDERS
    // =========================================================================

    public function poList(): void
    {
        if (!$this->canCreatePo) { $this->forbidden(); return; }

        $page       = max(1, (int) ($_GET['page']   ?? 1));
        $perPage    = 25;
        $status     = $_GET['status'] ?? 'all';
        $supplierId = !empty($_GET['supplierId']) ? (int) $_GET['supplierId'] : null;
        $dateFrom   = $_GET['dateFrom'] ?? null;
        $dateTo     = $_GET['dateTo']   ?? null;

        $result    = $this->service->getPoList($status, $supplierId, $dateFrom, $dateTo, $page, $perPage);
        $kpi       = $this->service->getKpiCounts();
        $suppliers = $this->service->getSupplierLookup('');

        // ── Flash messages from session ──
        $flashSuccess = $_SESSION['flash_success'] ?? '';
        $flashError   = $_SESSION['flash_error']   ?? '';
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);

        $canCreatePo  = $this->canCreatePo;
        $canInvoice   = $this->canInvoice;
        $canCancel    = $this->canCancel;
        $canFinancial = $this->canFinancial;
        $pos     = $result['data'];
        $total   = $result['total'];

        require ROOT_PATH . '/Views/purchase/po_list.php';
    }

    public function poCreate(): void
    {
        if (!$this->canCreatePo) { $this->forbidden(); return; }

        $isEdit    = false;
        $po        = [];
        $errors    = [];
        $old       = [];
        $suppliers = $this->service->getSupplierLookup('');

        require ROOT_PATH . '/Views/purchase/po_form.php';
    }

    public function poStore(): void
    {
        if (!$this->canCreatePo) { $this->forbidden(); return; }
        if (!$this->verifyCsrf()) { $this->csrfFail(); return; }

        $data   = $this->collectPoPost();
        $action = trim($_POST['nAction'] ?? 'draft');
        $res    = $this->service->createPo($data, $this->userId);

        if ($res['success']) {
            $poId = $res['nPoId'];
            if ($action === 'send') {
                $sendRes = $this->service->sendPo($poId, $this->userId);
                if ($sendRes['success']) {
                    $_SESSION['flash_success'] = "Purchase Order {$res['vPoNumber']} created and sent to supplier.";
                } else {
                    $_SESSION['flash_success'] = "Purchase Order {$res['vPoNumber']} created as Draft. Could not send: " . implode(' ', $sendRes['errors']);
                }
            } else {
                $_SESSION['flash_success'] = "Purchase Order {$res['vPoNumber']} created.";
            }
            header('Location: ' . BASE_URL . '/purchase?tab=po-list');
            exit;
        }

        $isEdit    = false;
        $po        = [];
        $errors    = $res['errors'];
        $old       = $_POST;
        $suppliers = $this->service->getSupplierLookup('');

        require ROOT_PATH . '/Views/purchase/po_form.php';
    }

    public function poEdit(int $id): void
    {
        if (!$this->canCreatePo) { $this->forbidden(); return; }

        $po = $this->service->findPoById($id);
        if (!$po) { $this->notFound('Purchase Order'); return; }

        $isEdit    = true;
        $errors    = [];
        $old       = [];
        $suppliers = $this->service->getSupplierLookup('');

        require ROOT_PATH . '/Views/purchase/po_form.php';
    }

    public function poUpdate(int $id): void
    {
        if (!$this->canCreatePo) { $this->forbidden(); return; }
        if (!$this->verifyCsrf()) { $this->csrfFail(); return; }

        $po = $this->service->findPoById($id);
        if (!$po) { $this->notFound('Purchase Order'); return; }

        $data = $this->collectPoPost();
        $res  = $this->service->updatePo($id, $data, $this->userId);

        if ($res['success']) {
            $_SESSION['flash_success'] = 'Purchase Order updated.';
            header('Location: ' . BASE_URL . '/purchase?tab=po-list');
            exit;
        }

        $isEdit    = true;
        $errors    = $res['errors'];
        $old       = $_POST;
        $suppliers = $this->service->getSupplierLookup('');

        require ROOT_PATH . '/Views/purchase/po_form.php';
    }
    public function poView(int $id): void
    {
    $po = $this->service->findPoById($id);
    if (!$po) { $this->notFound('Purchase Order'); return; }

    $canCreatePo  = $this->canCreatePo;
    $canCancel    = $this->canCancel;
    $canFinancial = $this->canFinancial;

    require ROOT_PATH . '/Views/purchase/po_view.php';
    }

    public function poSend(int $id): void
    {
        if (!$this->canCreatePo) { $this->jsonForbidden(); return; }
        if (!$this->verifyCsrf()) { $this->jsonCsrfFail(); return; }

        $res = $this->service->sendPo($id, $this->userId);
        $this->jsonResponse($res['success']
            ? ['success' => true, 'message' => 'PO sent to supplier.']
            : ['success' => false, 'message' => implode(' ', $res['errors'])]
        );
    }

    public function poCancel(int $id): void
    {
        if (!$this->canCancel) { $this->jsonForbidden(); return; }
        if (!$this->verifyCsrf()) { $this->jsonCsrfFail(); return; }

        $res = $this->service->cancelPo($id, $this->userId);
        $this->jsonResponse($res['success']
            ? ['success' => true, 'message' => 'Purchase Order cancelled.']
            : ['success' => false, 'message' => implode(' ', $res['errors'])]
        );
    }

    // =========================================================================
    // GRN
    // =========================================================================

    public function grnCreate(): void
    {
        $isEdit    = false;
        $grn       = [];
        $errors    = [];
        $old       = [];
        $suppliers = $this->service->getSupplierLookup('');

        require ROOT_PATH . '/Views/purchase/grn_form.php';
    }

    public function grnStore(): void
    {
        if (!$this->verifyCsrf()) { $this->csrfFail(); return; }

        $data = $this->collectGrnPost();
        $res  = $this->service->createGrn($data, $this->userId);

        if ($res['success']) {
            $_SESSION['flash_success'] = 'GRN updated.';
            header('Location: ' . BASE_URL . '/purchase?tab=grn-list');
            exit;
        }

        $isEdit    = false;
        $grn       = [];
        $errors    = $res['errors'];
        $old       = $_POST;
        $suppliers = $this->service->getSupplierLookup('');

        require ROOT_PATH . '/Views/purchase/grn_form.php';
    }

    public function grnEdit(int $id): void
    {
        $grn = $this->service->findGrnById($id);
        if (!$grn) { $this->notFound('GRN'); return; }

        $isEdit    = true;
        $errors    = [];
        $old       = [];
        $suppliers = $this->service->getSupplierLookup('');

        require ROOT_PATH . '/Views/purchase/grn_form.php';
    }

    public function grnUpdate(int $id): void
    {
        if (!$this->verifyCsrf()) { $this->csrfFail(); return; }

        $grn = $this->service->findGrnById($id);
        if (!$grn) { $this->notFound('GRN'); return; }

        $data = $this->collectGrnPost();
        $res  = $this->service->updateGrn($id, $data, $this->userId);

        if ($res['success']) {
            $_SESSION['flash_success'] = 'GRN updated.';
            header('Location: ' . BASE_URL . '/purchase');
            exit;
        }

        $isEdit    = true;
        $errors    = $res['errors'];
        $old       = $_POST;
        $suppliers = $this->service->getSupplierLookup('');

        require ROOT_PATH . '/Views/purchase/grn_form.php';
    }

    public function grnView(int $id): void
    {
        $grn = $this->service->findGrnById($id);
        if (!$grn) { $this->notFound('GRN'); return; }

        $canFinancial = $this->canFinancial;
        $canCancel    = $this->canCancel;
        $canReturn    = $this->canReturn;

        require ROOT_PATH . '/Views/purchase/grn_view.php';
    }

    /**
     * POST /purchase/grn/{id}/confirm  [AJAX]
     *
     * FIX: nDiscountAmt was never passed — confirmGrn() now reads it from the
     * GRN service parameter, not from the GRN row (which has no such column).
     */
    public function grnConfirm(int $id): void
    {
        if (!$this->verifyCsrf()) { $this->jsonCsrfFail(); return; }

        // nDiscountAmt is a UI-only value — can be sent via POST if the confirm
        // modal shows a discount field; defaults to 0 otherwise (Phase 1).
        $discountAmt = (float) ($_POST['nDiscountAmt'] ?? 0);

        $res = $this->service->confirmGrn($id, $this->userId, $discountAmt);

        if ($res['success']) {
            $payload = ['success' => true, 'message' => 'GRN confirmed. Invoice created.'];
            if (!empty($res['warning'])) {
                $payload['warning'] = $res['warning'];
            }
            $this->jsonResponse($payload);
            return;
        }

        http_response_code(!empty($res['conflict']) ? 409 : 422);
        $this->jsonResponse([
            'success' => false,
            'message' => implode(' ', (array) ($res['errors']['_'] ?? $res['errors'])),
        ]);
    }

    public function grnCancel(int $id): void
    {
        if (!$this->canCancel) { $this->jsonForbidden(); return; }
        if (!$this->verifyCsrf()) { $this->jsonCsrfFail(); return; }

        $res = $this->service->cancelGrn($id, $this->userId);
        $this->jsonResponse($res['success']
            ? ['success' => true, 'message' => 'GRN cancelled.']
            : ['success' => false, 'message' => implode(' ', $res['errors'])]
        );
    }

    // =========================================================================
    // INVOICES
    // =========================================================================

    public function invoiceList(): void
    {
        if (!$this->canInvoice) { $this->forbidden(); return; }

        $page       = max(1, (int) ($_GET['page']   ?? 1));
        $perPage    = 25;
        $status     = $_GET['status'] ?? 'all';
        $supplierId = !empty($_GET['supplierId']) ? (int) $_GET['supplierId'] : null;

        $result    = $this->service->getInvoiceList($status, $supplierId, $page, $perPage);
        $kpi       = $this->service->getKpiCounts();
        $suppliers = $this->service->getSupplierLookup('');

        // ── Flash messages from session ──
        $flashSuccess = $_SESSION['flash_success'] ?? '';
        $flashError   = $_SESSION['flash_error']   ?? '';
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);

        $canInvoice   = $this->canInvoice;
        $canFinancial = $this->canFinancial;
        $invoices     = $result['data'];
        $total        = $result['total'];

        require ROOT_PATH . '/Views/purchase/invoices.php';
    }

    public function invoicePay(int $id): void
    {
        if (!$this->canInvoice) { $this->jsonForbidden(); return; }
        if (!$this->verifyCsrf()) { $this->jsonCsrfFail(); return; }

        $res = $this->service->markInvoicePaid($id, $this->userId);
        $this->jsonResponse($res['success']
            ? ['success' => true, 'message' => 'Invoice marked as paid.']
            : ['success' => false, 'message' => implode(' ', $res['errors'])]
        );
    }

    // =========================================================================
    // PURCHASE RETURNS
    // =========================================================================

    /**
     * GET /purchase/return/create?nGrnId=…
     * Shows the purchase return form pre-loaded with the confirmed GRN's items.
     */
    public function returnCreate(): void
    {
        if (!$this->canReturn) { $this->forbidden(); return; }

        $nGrnId = (int) ($_GET['nGrnId'] ?? 0);
        if (!$nGrnId) {
            $_SESSION['flash_error'] = 'GRN ID is required to create a purchase return.';
            header('Location: ' . BASE_URL . '/purchase?tab=returns');
            exit;
        }

        $grn = $this->service->findGrnById($nGrnId);
        if (!$grn) { $this->notFound('GRN'); return; }
        if ((int) $grn['nStatus'] !== 3) {
            $_SESSION['flash_error'] = 'Only confirmed GRNs can have purchase returns.';
            header('Location: ' . BASE_URL . '/purchase/grn/' . $nGrnId . '/view');
            exit;
        }

        $errors = [];
        $old    = [];

        require ROOT_PATH . '/Views/purchase/return_form.php';
    }

    /**
     * POST /purchase/return/store
     * Saves a new purchase return (status = pending).
     */
    public function returnStore(): void
    {
        if (!$this->canReturn) { $this->forbidden(); return; }
        if (!$this->verifyCsrf()) { $this->csrfFail(); return; }

        $nGrnId = (int) ($_POST['nGrnId'] ?? 0);
        $grn    = $this->service->findGrnById($nGrnId);
        if (!$grn) { $this->notFound('GRN'); return; }

        $grnItemIds  = (array) ($_POST['nGrnItemId']    ?? []);
        $batchIds    = (array) ($_POST['nBatchId']       ?? []);
        $drugIds     = (array) ($_POST['nDrugId']        ?? []);
        $qtys        = (array) ($_POST['nQtyReturned']   ?? []);
        $rates       = (array) ($_POST['nPurchaseRate']  ?? []);

        $items = [];
        foreach ($grnItemIds as $i => $grnItemId) {
            if (empty($grnItemId)) continue;
            $qty = (float) ($qtys[$i] ?? 0);
            if ($qty <= 0) continue;
            $items[] = [
                'nGrnItemId'    => (int) $grnItemId,
                'nBatchId'      => (int) ($batchIds[$i]  ?? 0),
                'nDrugId'       => (int) ($drugIds[$i]   ?? 0),
                'nQtyReturned'  => $qty,
                'nPurchaseRate' => (float) ($rates[$i]   ?? 0),
            ];
        }

        $data = [
            'nGrnId'      => $nGrnId,
            'nSupplierId' => (int) $grn['nSupplierId'],
            'vReason'     => trim($_POST['vReason'] ?? ''),
            'items'       => $items,
        ];

        $res = $this->service->createReturn($data, $this->userId);

        if ($res['success']) {
            $_SESSION['flash_success'] = "Purchase Return {$res['vReturnNo']} created (pending confirmation).";
            header('Location: ' . BASE_URL . '/purchase?tab=returns');
            exit;
        }

        $errors = $res['errors'];
        $old    = $_POST;

        require ROOT_PATH . '/Views/purchase/return_form.php';
    }

    public function returnList(): void
    {
        if (!$this->canReturn) { $this->forbidden(); return; }

        $page       = max(1, (int) ($_GET['page']   ?? 1));
        $perPage    = 25;
        $status     = $_GET['status'] ?? 'all';
        $supplierId = !empty($_GET['supplierId']) ? (int) $_GET['supplierId'] : null;

        $result = $this->service->getReturnList($status, $supplierId, $page, $perPage);

        // Always fetch full unfiltered list for accurate KPI counts
        $allResult      = $this->service->getReturnList('all', null, 1, 9999);
        $pendingCount   = 0;
        $confirmedCount = 0;
        $totalValue     = 0.0;
        foreach ($allResult['data'] as $r) {
            if ((int) $r['nStatus'] === 1) $pendingCount++;
            if ((int) $r['nStatus'] === 2) $confirmedCount++;
            $totalValue += (float) ($r['nTotalAmt'] ?? 0);
        }

        $canReturn = $this->canReturn;
        $returns   = $result['data'];
        $total     = $result['total'];

        require ROOT_PATH . '/Views/purchase/returns.php';
    }

    public function returnConfirm(int $id): void
    {
        if (!$this->canReturn) { $this->jsonForbidden(); return; }
        if (!$this->verifyCsrf()) { $this->jsonCsrfFail(); return; }

        $res = $this->service->confirmReturn($id, $this->userId);
        $this->jsonResponse($res['success']
            ? ['success' => true, 'message' => 'Return confirmed. Stock decremented.']
            : ['success' => false, 'message' => implode(' ', $res['errors'])]
        );
    }

    public function returnCancel(int $id): void
    {
        if (!$this->canReturn) { $this->jsonForbidden(); return; }
        if (!$this->verifyCsrf()) { $this->jsonCsrfFail(); return; }

        $res = $this->service->cancelReturn($id, $this->userId);
        $this->jsonResponse($res['success']
            ? ['success' => true, 'message' => 'Return cancelled.']
            : ['success' => false, 'message' => implode(' ', $res['errors'])]
        );
    }

    /**
     * GET /purchase/return/{id}/detail  [AJAX]
     * Returns return header + items as JSON for the detail modal on returns.php.
     */
    public function returnDetail(int $id): void
    {
        if (!$this->canReturn) { $this->jsonForbidden(); return; }

        $ret = $this->service->findReturnById($id);
        if (!$ret) {
            $this->jsonResponse(['success' => false, 'message' => 'Return not found.']);
            return;
        }

        $this->jsonResponse(['success' => true, 'return' => $ret]);
    }

    // =========================================================================
    // AJAX LOOKUPS
    // =========================================================================

    public function ajaxSuppliers(): void
    {
        $search = trim($_GET['search'] ?? '');
        $this->jsonResponse($this->service->getSupplierLookup($search));
    }

    /**
     * GET /purchase/drug-search?q=
     *
     * FIX: Original returned ['data' => [...]] but grn_form.js does:
     *   .then(function (list) { if (!list.length) … list.map(d => …) })
     * → expects a flat array. Fixed to return flat array.
     *
     * FIX: tbl_drugs column is nMRP (uppercase), not nMrp.
     * PurchaseRepository::getDrugLookup() selects nMrp but the DB column is nMRP.
     * The repository alias fixes it with `nMRP AS nMrp` (see PurchaseRepository fix).
     */
    public function ajaxDrugs(): void
    {
        $q = trim($_GET['q'] ?? '');
        if (strlen($q) < 2) {
            $this->jsonResponse([]);
            return;
        }
        $this->jsonResponse($this->service->getDrugLookup($q));
    }

    /**
     * GET /purchase/check-invoice-no
     *
     * FIX: grn_form.js sends: ?nSupplierId=…&vInvoiceNo=…&excludeGrnId=…
     * Original code read: $_GET['supplier_id'], $_GET['invoice_no'], $_GET['exclude_id']
     * → Fixed to match the JS parameter names.
     */
    public function ajaxCheckInvoiceNo(): void
    {
        $supplierId = (int)   ($_GET['nSupplierId']   ?? 0);
        $invoiceNo  = trim(   $_GET['vInvoiceNo']     ?? '');
        $excludeId  = !empty($_GET['excludeGrnId']) ? (int) $_GET['excludeGrnId'] : null;

        if (!$supplierId || !$invoiceNo) {
            $this->jsonResponse(['duplicate' => false]);
            return;
        }

        $dup = method_exists($this->service, 'checkDuplicateInvoiceNo')
            ? $this->service->checkDuplicateInvoiceNo($supplierId, $invoiceNo, $excludeId)
            : null;

        $this->jsonResponse([
            'duplicate' => $dup !== null,
            'grnNumber' => $dup ? ($dup['vGrnNumber'] ?? '') : '',
        ]);
    }

    /**
     * GET /purchase/po-lookup?vPoNumber=…  (or ?nPoId=…)   [AJAX]
     *
     * Returns a PO header + items as JSON so the GRN form's "Link to PO"
     * field can auto-fill the linked PO details (supplier, dates, items).
     *
     * Primary lookup is by PO NUMBER (what the operator sees on screen,
     * e.g. PO-202606-0003). A numeric nPoId is still accepted as a fallback
     * (e.g. when re-rendering after a validation error, where the resolved
     * internal id is already known). Reuses findPoById/findPoByNumber, which
     * scope by clinic, so a PO from another tenant returns ['found' => false].
     */
    public function ajaxPoLookup(): void
    {
        $poNumber = trim($_GET['vPoNumber'] ?? '');
        $poId     = (int) ($_GET['nPoId'] ?? 0);

        $po = null;
        if ($poNumber !== '') {
            $po = $this->service->findPoByNumber($poNumber);
        } elseif ($poId > 0) {
            $po = $this->service->findPoById($poId);
        }

        if (!$po) {
            $this->jsonResponse(['found' => false]);
            return;
        }

        $this->jsonResponse(['found' => true, 'po' => $po]);
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    private function collectPoPost(): array
    {
        // PO form uses flat arrays: nDrugId[], nQtyOrdered[], etc.
        $drugIds    = (array) ($_POST['nDrugId']       ?? []);
        $qtyOrdered = (array) ($_POST['nQtyOrdered']   ?? []);
        $rates      = (array) ($_POST['nPurchaseRate'] ?? []);
        $mrps       = (array) ($_POST['nMrp']          ?? []);
        $gstPcts    = (array) ($_POST['nGstPct']       ?? []);

        $items = [];
        foreach ($drugIds as $i => $drugId) {
            if (empty($drugId)) continue;
            $item = [
                'nDrugId'       => (int)   $drugId,
                'nQtyOrdered'   => (float) ($qtyOrdered[$i] ?? 0),
                'nPurchaseRate' => (float) ($rates[$i]      ?? 0),
                'nMrp'          => (float) ($mrps[$i]       ?? 0),
                'nGstPct'       => (float) ($gstPcts[$i]    ?? 5),
            ];
            if (empty(array_filter($item))) continue;
            $items[] = $item;
        }

        return [
            'nSupplierId'   => (int) ($_POST['nSupplierId']   ?? 0),
            'dPoDate'       => trim($_POST['dPoDate']          ?? ''),
            'dExpectedDate' => trim($_POST['dExpectedDate']    ?? '') ?: null,
            'vNotes'        => trim($_POST['vNotes']           ?? '') ?: null,
            'items'         => $items,
        ];
    }

    /**
     * FIX: grn_form.php posts flat arrays (nDrugId[], vBatchNo[], etc.),
     * NOT nested items[0][nDrugId]. The original collectPostItems() expected
     * nested $_POST['items'][n][field] which never populated — always returned [].
     * This caused "at least one item required" on every GRN save.
     */
    private function collectGrnPost(): array
    {
        $drugIds    = (array) ($_POST['nDrugId']               ?? []);
        $batchNos   = (array) ($_POST['vBatchNo']              ?? []);
        $mfgDates   = (array) ($_POST['dMfgDate']             ?? []);
        $expiries   = (array) ($_POST['dExpiryDate']          ?? []);
        $qtys       = (array) ($_POST['nQtyReceived']         ?? []);
        $freeQtys   = (array) ($_POST['nFreeQty']             ?? []);
        $rates      = (array) ($_POST['nPurchaseRate']        ?? []);
        $mrps       = (array) ($_POST['nMrp']                 ?? []);
        $sellPrices = (array) ($_POST['nSellingPrice']        ?? []);
        $gstPcts    = (array) ($_POST['nGstPct']              ?? []);
        $hsnCodes   = (array) ($_POST['vHsnCode']             ?? []);

        $items = [];
        foreach ($drugIds as $i => $drugId) {
            if (empty($drugId)) continue;
            $items[] = [
                'nDrugId'       => (int)   $drugId,
                'vBatchNo'      => trim($batchNos[$i]   ?? ''),
                'dMfgDate'      => trim($mfgDates[$i]   ?? '') ?: null,
                'dExpiryDate'   => trim($expiries[$i]   ?? ''),
                'nQtyReceived'  => (float) ($qtys[$i]   ?? 0),
                'nFreeQty'      => (float) ($freeQtys[$i] ?? 0),
                'nPurchaseRate' => (float) ($rates[$i]  ?? 0),
                'nMrp'          => (float) ($mrps[$i]   ?? 0),
                'nSellingPrice' => (float) ($sellPrices[$i] ?? 0) ?: null,
                'nGstPct'       => (float) ($gstPcts[$i] ?? 5),
                'vHsnCode'      => trim($hsnCodes[$i]   ?? '') ?: null,
            ];
        }

        return [
            'nSupplierId'          => (int)   ($_POST['nSupplierId']        ?? 0),
            'nPoId'                => !empty($_POST['nPoId']) ? (int) $_POST['nPoId'] : null,
            'dGrnDate'             => trim($_POST['dGrnDate']               ?? ''),
            'vSupplierInvoiceNo'   => trim($_POST['vSupplierInvoiceNo']    ?? '') ?: null,
            'dSupplierInvoiceDate' => trim($_POST['dSupplierInvoiceDate']  ?? '') ?: null,
            'nDiscountAmt'         => (float) ($_POST['nDiscountAmt']       ?? 0),
            'items'                => $items,
        ];
    }

    public static function idFromUri(int $segment = 3): int
    {
        $parts = explode('/', trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/'));
        return (int) ($parts[$segment] ?? 0);
    }

    private function verifyCsrf(): bool
    {
        $token   = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $session = $_SESSION['csrf_token'] ?? '';
        return $token !== '' && hash_equals($session, $token);
    }

    private function jsonResponse(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    private function forbidden(): void
    {
        http_response_code(403);
        $_SESSION['flash_error'] = 'You do not have permission to perform this action.';
        header('Location: ' . BASE_URL . '/purchase');
        exit;
    }

    private function notFound(string $resource): void
    {
        http_response_code(404);
        $_SESSION['flash_error'] = "{$resource} not found.";
        header('Location: ' . BASE_URL . '/purchase');
        exit;
    }

    private function csrfFail(): void
    {
        $_SESSION['flash_error'] = 'Session expired. Please try again.';
        header('Location: ' . BASE_URL . '/purchase');
        exit;
    }

    private function jsonForbidden(): void
    {
        $this->jsonResponse(['success' => false, 'message' => 'Permission denied.'], 403);
    }

    private function jsonCsrfFail(): void
    {
        $this->jsonResponse(['success' => false, 'message' => 'CSRF token invalid.'], 403);
    }
}