<?php
// File: app/Modules/Supplier/SupplierController.php

namespace App\Modules\Supplier;

class SupplierController
{
    private SupplierService    $service;
    private SupplierRepository $repo;

   public function __construct()
{
    $clinicId      = (int) ($_SESSION['clinic_id'] ?? 1);
    $this->service = new SupplierService($clinicId);
    $this->repo    = new SupplierRepository($clinicId);

    // Define BASE_URL if not already set — same pattern as DrugController
    if (!defined('BASE_URL')) {
        $tenantSlug = $_SESSION['tenant_slug'] ?? '';
        $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
        $appBase    = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
        if ($appBase === '.' || $appBase === '/') $appBase = '';
        define('BASE_URL', rtrim($scheme . '://' . $host . $appBase . '/pharmacy/' . $tenantSlug, '/'));
    }
	// ✅ Add this:
    if (!defined('CSRF_TOKEN')) {
        define('CSRF_TOKEN', $_SESSION['csrf_token'] ?? '');
}
}

    // -------------------------------------------------------------------------
    // LISTING
    // -------------------------------------------------------------------------

  public function index(): void
{
		ini_set('display_errors', '1');
		error_reporting(E_ALL);
        $search  = $_GET['q']      ?? '';
        $status  = $_GET['status'] ?? 'all';
        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 10;

        $result        = $this->service->getList($search, $status, $page, $perPage);
        $suppliers     = $result['data'];
        $total         = $result['total'];
        $activeCount   = $this->service->getList('', 'active',   1, 1)['total'];
        $inactiveCount = $this->service->getList('', 'inactive', 1, 1)['total'];
        $overdueCount = $this->service->getList('', 'overdue', 1, 1)['total'];

//var_dump($suppliers, $total, $activeCount, $inactiveCount);
  //  exit;
    require ROOT_PATH . '/views/supplier/index.php';
    }

    // -------------------------------------------------------------------------
    // CREATE
    // -------------------------------------------------------------------------

    public function create(): void
    {
        $supplier = [];
        $errors   = [];
        $old      = [];

        require ROOT_PATH . '/views/supplier/form.php';
    }

    public function store(): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $data   = $_POST;

        $result = $this->service->create($data, $userId);

        if (!$result['success']) {
            $supplier = [];
            $errors   = $result['errors'];
            $old      = $data;
            require ROOT_PATH . '/views/supplier/form.php';
            return;
        }

        $_SESSION['flash_success'] = 'Supplier added successfully.';
        header('Location: ' . BASE_URL . '/supplier');
        exit;
    }

    // -------------------------------------------------------------------------
    // EDIT
    // -------------------------------------------------------------------------

    public function edit(int $id): void
    {
        $supplier = $this->service->findById($id);

        if (!$supplier) {
            http_response_code(404);
            echo '404 — Supplier not found.';
            return;
        }

        $errors = [];
        $old    = [];

        require ROOT_PATH . '/views/supplier/form.php';
    }

    public function update(int $id): void
    {
        $supplier = $this->service->findById($id);

        if (!$supplier) {
            http_response_code(404);
            echo '404 — Supplier not found.';
            return;
        }

        $userId = (int) ($_SESSION['user_id'] ?? 0);
        $result = $this->service->update($id, $_POST, $userId);

        if (!$result['success']) {
            $errors = $result['errors'];
            $old    = $_POST;
			$supplier = $this->service->findById($id);
            require ROOT_PATH . '/views/supplier/form.php';
            return;
        }

        $_SESSION['flash_success'] = 'Supplier updated successfully.';
        $slug = $_SESSION['tenant_slug'] ?? '';
        //header('Location: ' . BASE_URL . '/pharmacy/' . $slug . '/supplier');
        header('Location: ' . BASE_URL . '/supplier');
		exit;
    }

    // -------------------------------------------------------------------------
    // VIEW
    // -------------------------------------------------------------------------

    public function view(int $id): void
    {
        $detail = $this->service->getDetail($id);

        if (!$detail) {
            http_response_code(404);
            echo '404 — Supplier not found.';
            return;
        }

        require ROOT_PATH . '/views/supplier/detail.php';
    }

    // -------------------------------------------------------------------------
    // STATUS CHANGES
    // -------------------------------------------------------------------------

    public function deactivate(int $id): void
    {
         $userId = (int) ($_SESSION['user_id'] ?? 0);
    $result = $this->service->deactivate($id, $userId);

    $this->jsonResponse([
        'success' => $result['success'],
        'message' => $result['success'] ? 'Supplier deactivated.' : ($result['errors']['_'] ?? 'Failed.'),
    ]);
}

       /* $slug = $_SESSION['tenant_slug'] ?? '';
        //header('Location: ' . BASE_URL . '/pharmacy/' . $slug . '/supplier');
		header('Location: ' . BASE_URL . '/supplier');

        exit;
    }*/

    public function reactivate(int $id): void
    {
       $userId = (int) ($_SESSION['user_id'] ?? 0);
    $result = $this->service->reactivate($id, $userId);

    $this->jsonResponse([
        'success' => $result['success'],
        'message' => $result['success'] ? 'Supplier reactivated.' : 'Failed.',
    ]);
      /*  $slug = $_SESSION['tenant_slug'] ?? '';
        header('Location: ' . BASE_URL . '/pharmacy/' . $slug . '/supplier');
        exit;*/
    }

    // -------------------------------------------------------------------------
    // AJAX
    // -------------------------------------------------------------------------
public function delete(int $id): void
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $result = $this->service->delete($id, $userId);

    $this->jsonResponse([
        'success' => $result['success'],
        'message' => $result['success'] ? 'Supplier deleted.' : ($result['errors']['_'] ?? 'Failed.'),
    ]);
}

public function listJson(): void
{
    $search  = $_GET['search'] ?? '';
    $status  = $_GET['status'] ?? 'all';
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 10;
    $sort    = (string) ($_GET['sort'] ?? '');
    $dir     = (strtolower($_GET['dir'] ?? 'asc') === 'desc') ? 'desc' : 'asc';

    $result = $this->service->getList($search, $status, $page, $perPage, $sort, $dir);

    $this->jsonResponse([
        'success'  => true,
        'data'     => $result['data'],
        'total'    => $result['total'],
        'page'     => $page,
        'per_page' => $perPage,
    ]);
}
    public function getList(): void
    {
        $search = $_GET['q'] ?? '';
        $list   = $this->service->getLookup($search);
        $this->jsonResponse($list);
    }

    public function checkGstin(): void
    {
        $gstin     = strtoupper(trim($_GET['gstin'] ?? ''));
        $excludeId = isset($_GET['exclude_id']) ? (int) $_GET['exclude_id'] : null;

        $dup = $this->repo->findByGstin($gstin, $excludeId);

        $this->jsonResponse([
            'duplicate' => (bool) $dup,
            'message'   => $dup ? "GSTIN already used by supplier: {$dup['vSupplierName']}" : '',
        ]);
    }
    public function rateHistory(int $id): void
   {
    $supplier = $this->service->findById($id);
    if ($supplier === null) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Supplier not found.']);
        return;
    }

    $drugId   = isset($_GET['drug_id'])   ? (int) $_GET['drug_id'] : null;
    $dateFrom = $_GET['date_from'] ?? null ?: null;
    $dateTo   = $_GET['date_to']   ?? null ?: null;

    $rows = $this->service->getRateHistory($id, $drugId, $dateFrom, $dateTo);

    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'data' => $rows]);
   }

    // -------------------------------------------------------------------------
    // Helper
    // -------------------------------------------------------------------------

    private function jsonResponse(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
