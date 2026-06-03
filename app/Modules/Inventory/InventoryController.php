<?php
// File: app/Modules/Inventory/InventoryController.php
declare(strict_types=1);

namespace App\Modules\Inventory;

use App\Core\Database;

class InventoryController
{
    private InventoryService    $service;
    private InventoryRepository $repo;
    private ExpiryAlertService  $expiryService;
    private StockLedgerModel    $ledger;
    private \PDO                $pdo;

    public function __construct()
    {
        $this->pdo           = Database::tenant();
        $this->repo          = new InventoryRepository($this->pdo);
        $this->ledger        = new StockLedgerModel($this->pdo);
        $this->service       = new InventoryService($this->repo, $this->ledger, $this->pdo);
        $this->expiryService = new ExpiryAlertService($this->pdo);

        // BASE_URL — exact same logic as DrugController
        if (!defined('BASE_URL')) {
            $tenantSlug = \App\Core\Config::get('TENANT_SLUG', '');
            $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
            $appBase    = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
            if ($appBase === '.' || $appBase === '/') $appBase = '';
            define('BASE_URL', rtrim($scheme . '://' . $host . $appBase . '/pharmacy/' . $tenantSlug, '/'));
        }
    }

    // ── Resolve clinicId — mirrors DrugController exactly ────────────────
    private function clinicId(): int
    {
        return (int) ($_SESSION['clinic_id'] ?? 1);
    }

    // ── index — full-page stock summary ──────────────────────────────────
    public function index(): void
    {
        $clinicId = $this->clinicId();
        $query    = trim($_GET['q']      ?? '');
        $filter   = $_GET['filter']      ?? 'all';
        $nearDays = (int) ($_GET['days'] ?? 30);
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $sort     = (string) ($_GET['sort'] ?? '');
        $dir      = (string) ($_GET['dir']  ?? 'asc');

        if (!in_array($filter, ['all','low','near_expiry','expired'], true)) {
            $filter = 'all';
        }

        $result = $this->repo->search($query, $filter, $clinicId, $page, 25, $sort, $dir, $nearDays);
        $totals = $this->repo->getSummaryTotals($clinicId);

        // Derive individual counts used by pills + right panel
        $lowCount        = (int)   ($totals['low_stock_count']   ?? 0);
        $expiredCount    = (int)   ($totals['expired_count']     ?? 0);
        $nearExpiryCount = (int)   ($totals['near_expiry_count'] ?? 0);
        $totalSkus       = (int)   ($totals['total_skus']        ?? 0);
        $purchaseValue   = (float) ($totals['purchase_value']    ?? 0);
        $mrpValue        = (float) ($totals['mrp_value']         ?? 0);
        $expiredValue    = (float) ($totals['expired_value']     ?? 0);
        $nearExpiryVal   = (float) ($totals['near_expiry_value'] ?? 0);
        $healthyCount    = max(0, $totalSkus - $lowCount - $expiredCount - $nearExpiryCount);

        // Alerts for right panel — expired + low stock batches
        $alertBatches = $this->repo->getAlertBatches($clinicId, 8);

        extract([
            'batches'         => $result['data'],
            'total'           => $result['total'],
            'page'            => $result['page'],
            'perPage'         => $result['per_page'],
            'query'           => $query,
            'filter'          => $filter,
            'nearDays'        => $nearDays,
            'sort'            => $sort,
            'dir'             => $dir,
            'totals'          => $totals,
            'lowCount'        => $lowCount,
            'expiredCount'    => $expiredCount,
            'nearExpiryCount' => $nearExpiryCount,
            'totalSkus'       => $totalSkus,
            'purchaseValue'   => $purchaseValue,
            'mrpValue'        => $mrpValue,
            'expiredValue'    => $expiredValue,
            'nearExpiryVal'   => $nearExpiryVal,
            'healthyCount'    => $healthyCount,
            'alertBatches'    => $alertBatches,
        ]);

        require ROOT_PATH . '/Views/inventory/index.php';
    }

    // ── listJson — AJAX per-keystroke search + sort ───────────────────────
    public function listJson(): void
    {
        $clinicId = $this->clinicId();
        $query    = trim($_GET['q']      ?? '');
        $filter   = $_GET['filter']      ?? 'all';
        $nearDays = (int) ($_GET['days'] ?? 30);
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $sort     = (string) ($_GET['sort'] ?? '');
        $dir      = (string) ($_GET['dir']  ?? 'asc');

        $result = $this->repo->search($query, $filter, $clinicId, $page, 25, $sort, $dir, $nearDays);

        $rows = [];
        foreach ($result['data'] as $b) {
            $state = BatchModel::stockState(
                (float) $b['nQtyAvailable'],
                (float) $b['nReOrderLevel'],
                (string) $b['dExpiryDate']
            );
            $rows[] = [
                'id'           => (int)    $b['nId'],
                'drugId'       => (int)    $b['nDrugId'],
                'genericName'  => (string) $b['vGenericName'],
                'brandName'    => (string) ($b['vBrandName'] ?? ''),
                'dosageForm'   => (string) $b['vDosageForm'],
                'strength'     => (string) $b['vStrength'],
                'batchNo'      => (string) $b['vBatchNo'],
                'expiryDate'   => (string) $b['dExpiryDate'],
                'qtyAvailable' => (float)  $b['nQtyAvailable'],
                'reorderLevel' => (float)  $b['nReOrderLevel'],
                'purchaseRate' => (float)  $b['nPurchaseRate'],
                'mrp'          => (float)  $b['nMrp'],
                'supplierName' => (string) ($b['vSupplierName'] ?? ''),
                'state'        => $state,
                'location'     => (string) ($b['vLocation'] ?? ''),
                'isNarcotic'   => (int)    ($b['nIsNarcotic'] ?? 0),
            ];
        }

        $this->jsonResponse([
            'success' => true,
            'rows'    => $rows,
            'total'   => $result['total'],
            'page'    => $result['page'],
            'perPage' => $result['per_page'],
        ]);
    }

    // ── view — batch detail ───────────────────────────────────────────────
    public function view(int $id): void
    {
        $clinicId  = $this->clinicId();
        $batch     = $this->repo->findBatchById($id, $clinicId);

        if (!$batch) {
            http_response_code(404);
            echo '404 — Batch not found.';
            return;
        }

        $movements = $this->ledger->forBatch($id, $clinicId, 50);
        require ROOT_PATH . '/views/inventory/view.php';
    }

    // ── adjust — POST ─────────────────────────────────────────────────────
    public function adjust(): void
    {
        $result = $this->service->createAdjustment($_POST, $this->clinicId());
        $this->jsonResponse($result);
    }

    // ── approveAdjustment — POST ──────────────────────────────────────────
    public function approveAdjustment(int $id): void
    {
        $approve = ((string) ($_POST['approved'] ?? '')) === '1';
        $result  = $this->service->approveAdjustment($id, $this->clinicId(), $approve,
                   (int) ($_SESSION['user_id'] ?? 0));
        $this->jsonResponse($result);
    }

    // ── pendingAdjustments — GET ──────────────────────────────────────────
    public function pendingAdjustments(): void
    {
        $rows = $this->repo->getPendingAdjustments($this->clinicId());
        $this->jsonResponse(['success' => true, 'rows' => $rows]);
    }

    // ── transfer — POST ───────────────────────────────────────────────────
    public function transfer(): void
    {
        $result = $this->service->transferStock($_POST, $this->clinicId());
        $this->jsonResponse($result);
    }

    // ── lowStock — GET ────────────────────────────────────────────────────
    public function lowStock(): void
    {
        $rows = $this->repo->getLowStockDrugs($this->clinicId());
        $this->jsonResponse(['success' => true, 'rows' => $rows]);
    }

    // ── summaryTotals — GET (AJAX refresh) ────────────────────────────────
    public function summaryTotals(): void
    {
        $totals = $this->repo->getSummaryTotals($this->clinicId());
        $this->jsonResponse(['success' => true, 'totals' => $totals]);
    }

    // ── locations — GET: distinct vLocation values for transfer dropdowns ─
    public function locations(): void
    {
        $locations = $this->repo->getDistinctLocations($this->clinicId());
        $this->jsonResponse(['success' => true, 'locations' => $locations]);
    }

    // ── batchQtyAtLocation — GET: qty for a batch at a specific location ──
    public function batchQtyAtLocation(): void
    {
        $batchId  = (int) ($_GET['batch_id'] ?? 0);
        $location = trim($_GET['location']   ?? '');
        $qty = $this->repo->getQtyAtLocation($this->clinicId(), $batchId, $location);
        $this->jsonResponse(['qty' => $qty]);
    }

    private function jsonResponse(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
