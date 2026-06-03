<?php
// File: app/Modules/Drug/DrugController.php

declare(strict_types=1);

namespace App\Modules\Drug;

use App\Core\Database;

class DrugController
{
    private DrugService    $service;
    private DrugRepository $repo;

    public function __construct()
    {
        $pdo           = Database::tenant();
        $this->repo    = new DrugRepository($pdo);
        $this->service = new DrugService($this->repo);

        // Define BASE_URL — uses session slug set by Router::callAction() before __construct() runs
        // Config::get('TENANT_SLUG') is not used — slug comes from the URL, stored in $_SESSION
        if (!defined('BASE_URL')) {
            $tenantSlug = $_SESSION['tenant_slug'] ?? '';
            $scheme     = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host       = $_SERVER['HTTP_HOST'] ?? 'localhost';

            $scriptName = $_SERVER['SCRIPT_NAME'] ?? '';
            $appBase    = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
            if ($appBase === '.' || $appBase === '/') {
                $appBase = '';
            }

            define('BASE_URL', rtrim($scheme . '://' . $host . $appBase . '/pharmacy/' . $tenantSlug, '/'));
        }
    }

    // ── index — list with search + filters + sort (full page render) ─────────

    public function index(): void
    {
        $clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
        $query    = $_GET['q'] ?? '';
        $filters  = [
            'schedule' => $_GET['schedule'] ?? '',
            'status'   => $_GET['status']   ?? '',
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $sort = (string) ($_GET['sort'] ?? '');
        $dir  = (string) ($_GET['dir']  ?? 'asc');

        $result    = $this->repo->search($query, $filters, $clinicId, $page, 25, $sort, $dir);
        $schedules = $this->repo->getSchedules();

        extract([
            'drugs'     => $result['data'],
            'total'     => $result['total'],
            'page'      => $result['page'],
            'perPage'   => $result['per_page'],
            'query'     => $query,
            'filters'   => $filters,
            'sort'      => $sort,
            'dir'       => $dir,
            'schedules' => $schedules,
            'canCreate' => true,
            'canEdit'   => true,
            'canDeact'  => true,
        ]);

        require ROOT_PATH . '/Views/drug/index.php';
    }

    // ── listJson — AJAX endpoint for live search + sort ──────────────────────
    // Returns the same data set as index() but as JSON, for the table body
    // to be re-rendered client-side without a page reload.

    public function listJson(): void
    {
        $clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
        $query    = $_GET['q'] ?? '';
        $filters  = [
            'schedule' => $_GET['schedule'] ?? '',
            'status'   => $_GET['status']   ?? '',
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $sort = (string) ($_GET['sort'] ?? '');
        $dir  = (string) ($_GET['dir']  ?? 'asc');

        $result = $this->repo->search($query, $filters, $clinicId, $page, 25, $sort, $dir);

        // Shape each row for the client. We send only what the table needs,
        // pre-escaped on the client side via textContent (no HTML injection).
        $rows = [];
        foreach ($result['data'] as $d) {
            $rows[] = [
                'id'             => (int) $d['nId'],
                'genericName'    => (string) $d['vGenericName'],
                'brandName'      => (string) ($d['vBrandName'] ?? ''),
                'schedule'       => (string) $d['vSchedule'],
                'dosageForm'     => (string) $d['vDosageForm'],
                'strength'       => (string) $d['vStrength'],
                'mrp'            => (float)  $d['nMRP'],
                'gstPct'         => (float)  $d['nGstPct'],
                'status'         => (int)    $d['nStatus'],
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

    // ── create — blank form ───────────────────────────────────────────────────

    public function create(): void
    {
        $schedules   = $this->repo->getSchedules();
        $dosageForms = $this->repo->getDosageForms();
        $drug        = [];

        require ROOT_PATH . '/Views/drug/create.php';
    }

    // ── store — handle POST ───────────────────────────────────────────────────

    public function store(): void
    {
        $data              = $_POST;
        $data['nClinicId'] = $_SESSION['clinic_id'] ?? 1;

        $result = $this->service->save($data);

        $this->jsonResponse($result);
    }

    // ── edit — pre-filled form ────────────────────────────────────────────────

    public function edit(int $id): void
    {
        $clinicId    = (int) ($_SESSION['clinic_id'] ?? 1);
        $drug        = $this->repo->findById($id, $clinicId);

        if (!$drug) {
            http_response_code(404);
            echo '404 — Drug not found.';
            return;
        }

        $schedules   = $this->repo->getSchedules();
        $dosageForms = $this->repo->getDosageForms();

        require ROOT_PATH . '/Views/drug/edit.php';
    }

    // ── update — handle POST ──────────────────────────────────────────────────

    public function update(int $id): void
    {
        $data     = $_POST;
        $clinicId = $_SESSION['clinic_id'] ?? 1;

        $result = $this->service->update($id, $data, $clinicId);

        $this->jsonResponse($result);
    }

    // ── view — read-only detail ───────────────────────────────────────────────

    public function view(int $id): void
    {
        $clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
        $drug     = $this->repo->findById($id, $clinicId);

        if (!$drug) {
            http_response_code(404);
            echo '404 — Drug not found.';
            return;
        }

        $canEdit  = true;
        $canDeact = true;

        require ROOT_PATH . '/Views/drug/view.php';
    }

    // ── deactivate ────────────────────────────────────────────────────────────

    public function deactivate(int $id): void
    {
        $result = $this->service->deactivate($id, (int) ($_SESSION['clinic_id'] ?? 1));
        $this->jsonResponse($result);
    }

    // ── reactivate ────────────────────────────────────────────────────────────

    public function reactivate(int $id): void
    {
        $result = $this->service->reactivate($id, (int) ($_SESSION['clinic_id'] ?? 1));
        $this->jsonResponse($result);
    }

    // ── search — AJAX autocomplete ────────────────────────────────────────────

    public function search(): void
    {
        $q        = $_GET['q'] ?? '';
        $clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
        $limit    = min((int) ($_GET['limit'] ?? 10), 25);
        $billing  = (bool) ($_GET['billing'] ?? false);

        // When called from Billing POS, use searchForBilling which includes
        // FEFO batch data (batch number, expiry, MRP, qty available).
        // When called from other modules, use the lighter autocomplete.
        if ($billing) {
            $data = $this->repo->searchForBilling($q, $clinicId, $limit);
        } else {
            $data = $this->repo->searchForAutocomplete($q, $clinicId, $limit);
        }

        $this->jsonResponse(['success' => true, 'data' => $data]);
    }

    // ── checkDuplicate — AJAX ─────────────────────────────────────────────────

    public function checkDuplicate(): void
    {
        $clinicId  = (int) ($_SESSION['clinic_id'] ?? 1);
        $excludeId = isset($_GET['exclude_id']) ? (int) $_GET['exclude_id'] : null;

        $duplicate = $this->service->checkDuplicate(
            $_GET['generic']  ?? '',
            $_GET['strength'] ?? '',
            $_GET['form']     ?? '',
            $clinicId,
            $excludeId
        );

        $this->jsonResponse(['duplicate' => $duplicate]);
    }

    // ── searchBrands — AJAX autocomplete for brand names ──────────────────────

    public function searchBrands(): void
    {
        $q        = trim((string) ($_GET['q'] ?? ''));
        $clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
        $limit    = min((int) ($_GET['limit'] ?? 10), 25);

        $data = ($q === '') ? [] : $this->repo->searchBrands($q, $clinicId, $limit);

        $this->jsonResponse(['success' => true, 'data' => $data]);
    }

    // ── searchManufacturers — AJAX autocomplete for manufacturer names ────────

    public function searchManufacturers(): void
    {
        $q        = trim((string) ($_GET['q'] ?? ''));
        $clinicId = (int) ($_SESSION['clinic_id'] ?? 1);
        $limit    = min((int) ($_GET['limit'] ?? 10), 25);

        $data = ($q === '') ? [] : $this->repo->searchManufacturers($q, $clinicId, $limit);

        $this->jsonResponse(['success' => true, 'data' => $data]);
    }

    // ── Helper ────────────────────────────────────────────────────────────────

    private function jsonResponse(array $data): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
