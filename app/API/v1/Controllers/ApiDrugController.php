<?php
// File: app/API/v1/ApiDrugController.php
// Drug search API endpoints
declare(strict_types=1);

namespace App\API\v1;

use App\Core\Controller;

class ApiDrugController extends Controller
{
    private int $tenantId;
    private int $userId;

    public function __construct()
    {
        parent::__construct();
        $this->tenantId = (int)($_SESSION['tenant_id'] ?? 1);
        $this->userId = (int)($_SESSION['user_id'] ?? 0);

        if ($this->userId === 0) {
            $this->jsonError('Unauthorized', 401);
            exit;
        }
    }

    protected function jsonSuccess(mixed $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'data' => $data]);
    }

    protected function jsonError(string $message, int $statusCode = 400): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'errors' => [$message]]);
    }

    // ── SEARCH ─────────────────────────────────────────────────────────────

    public function search(): void
    {
        try {
            $query = trim($_GET['q'] ?? '');
            $limit = min(100, max(1, (int)($_GET['limit'] ?? 10)));
            $includeInactive = filter_var($_GET['includeInactive'] ?? 'false', FILTER_VALIDATE_BOOLEAN);

            if (strlen($query) < 2) {
                $this->jsonError('Search query must be at least 2 characters', 400);
                return;
            }

            $drugs = $this->searchDrugs($query, $limit, $includeInactive);

            $formatted = array_map(fn($drug) => [
                'nId' => (int)$drug['nId'],
                'vGenericName' => $drug['vGenericName'] ?? '',
                'vBrandName' => $drug['vBrandName'] ?? '',
                'vHsnCode' => $drug['vHsnCode'] ?? '',
                'nMRP' => (float)($drug['nMRP'] ?? 0),
                'nSellingPrice' => (float)($drug['nSellingPrice'] ?? 0),
                'nGstPct' => (int)($drug['nGstPct'] ?? 5),
                'availableQty' => (float)($drug['availableQty'] ?? 0),
                'lastBatchExpiry' => $drug['lastBatchExpiry'] ?? null,
            ], $drugs);

            $this->jsonSuccess($formatted);
        } catch (\Exception $e) {
            $this->jsonError('Search failed', 500);
        }
    }

    // ── GET BY ID ──────────────────────────────────────────────────────────

    public function getById(int $drugId): void
    {
        try {
            if ($drugId <= 0) {
                $this->jsonError('Invalid drug ID', 400);
                return;
            }

            $drug = $this->getDrugById($drugId);
            if (!$drug) {
                $this->jsonError('Drug not found', 404);
                return;
            }

            $response = [
                'nId' => (int)$drug['nId'],
                'vGenericName' => $drug['vGenericName'] ?? '',
                'vBrandName' => $drug['vBrandName'] ?? '',
                'vHsnCode' => $drug['vHsnCode'] ?? '',
                'nMRP' => (float)($drug['nMRP'] ?? 0),
                'nSellingPrice' => (float)($drug['nSellingPrice'] ?? 0),
                'nGstPct' => (int)($drug['nGstPct'] ?? 5),
                'vManufacturer' => $drug['vManufacturer'] ?? '',
                'availableQty' => (float)($drug['availableQty'] ?? 0),
            ];

            $this->jsonSuccess($response);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get drug details', 500);
        }
    }

    // ── GET BY BARCODE ────────────────────────────────────────────────────

    public function getByBarcode(string $barcode): void
    {
        try {
            $barcode = trim($barcode);
            if (empty($barcode)) {
                $this->jsonError('Barcode cannot be empty', 400);
                return;
            }

            $drug = $this->getDrugByBarcode($barcode);
            if (!$drug) {
                $this->jsonError('Drug not found', 404);
                return;
            }

            $response = [
                'nId' => (int)$drug['nId'],
                'vGenericName' => $drug['vGenericName'] ?? '',
                'vBrandName' => $drug['vBrandName'] ?? '',
                'nMRP' => (float)($drug['nMRP'] ?? 0),
                'nSellingPrice' => (float)($drug['nSellingPrice'] ?? 0),
                'nGstPct' => (int)($drug['nGstPct'] ?? 5),
                'availableQty' => (float)($drug['availableQty'] ?? 0),
            ];

            $this->jsonSuccess($response);
        } catch (\Exception $e) {
            $this->jsonError('Barcode lookup failed', 500);
        }
    }

    // ── AUTOCOMPLETE ───────────────────────────────────────────────────────

    public function autocomplete(): void
    {
        try {
            $query = trim($_GET['q'] ?? '');
            $limit = min(20, max(1, (int)($_GET['limit'] ?? 5)));

            if (strlen($query) < 1) {
                $this->jsonSuccess([]);
                return;
            }

            $drugs = $this->searchDrugsAutocomplete($query, $limit);

            $formatted = array_map(fn($drug) => [
                'nId' => (int)$drug['nId'],
                'label' => $this->formatDrugLabel($drug),
                'vGenericName' => $drug['vGenericName'] ?? '',
                'vBrandName' => $drug['vBrandName'] ?? '',
                'nMRP' => (float)($drug['nMRP'] ?? 0),
            ], $drugs);

            $this->jsonSuccess($formatted);
        } catch (\Exception $e) {
            $this->jsonError('Autocomplete failed', 500);
        }
    }

    // ── PRIVATE METHODS ────────────────────────────────────────────────────

    private function searchDrugs(string $query, int $limit, bool $includeInactive = false): array
    {
        try {
            $query = '%' . str_replace('%', '\\%', $query) . '%';
            $status = $includeInactive ? 'ALL' : '1';

            $sql = "
                SELECT DISTINCT
                    d.nId,
                    d.vGenericName,
                    d.vBrandName,
                    d.vHsnCode,
                    d.nMRP,
                    d.nSellingPrice,
                    d.nGstPct,
                    COALESCE(SUM(b.nQtyAvailable), 0) as availableQty,
                    MAX(b.dExpiryDate) as lastBatchExpiry
                FROM tbl_drugs d
                LEFT JOIN tbl_batches b ON d.nId = b.nDrugId 
                    AND b.nTenantId = {$this->tenantId}
                    AND b.nStatus = 1
                    AND b.dExpiryDate > NOW()
                WHERE d.nTenantId = {$this->tenantId}
                    AND (d.vGenericName LIKE ? OR d.vBrandName LIKE ? OR d.vHsnCode LIKE ?)
            ";

            if ($status !== 'ALL') {
                $sql .= " AND d.nStatus = {$status}";
            }

            $sql .= " GROUP BY d.nId ORDER BY d.vGenericName ASC LIMIT {$limit}";

            $result = $this->db->query($sql, [$query, $query, $query]);
            return $result->fetchAll(\PDO::FETCH_ASSOC) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function searchDrugsAutocomplete(string $query, int $limit): array
    {
        try {
            $query = '%' . str_replace('%', '\\%', $query) . '%';

            $sql = "
                SELECT d.nId, d.vGenericName, d.vBrandName, d.nMRP
                FROM tbl_drugs d
                WHERE d.nTenantId = {$this->tenantId}
                    AND d.nStatus = 1
                    AND (d.vGenericName LIKE ? OR d.vBrandName LIKE ?)
                ORDER BY d.vGenericName ASC
                LIMIT {$limit}
            ";

            $result = $this->db->query($sql, [$query, $query]);
            return $result->fetchAll(\PDO::FETCH_ASSOC) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function getDrugById(int $drugId): ?array
    {
        try {
            $sql = "
                SELECT d.*,
                    COALESCE(SUM(b.nQtyAvailable), 0) as availableQty
                FROM tbl_drugs d
                LEFT JOIN tbl_batches b ON d.nId = b.nDrugId
                    AND b.nTenantId = {$this->tenantId}
                    AND b.nStatus = 1
                    AND b.dExpiryDate > NOW()
                WHERE d.nId = ? AND d.nTenantId = {$this->tenantId}
                GROUP BY d.nId
            ";

            $result = $this->db->query($sql, [$drugId]);
            return $result->fetch(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return null;
        }
    }

    private function getDrugByBarcode(string $barcode): ?array
    {
        try {
            $sql = "
                SELECT d.*,
                    COALESCE(SUM(b.nQtyAvailable), 0) as availableQty
                FROM tbl_drugs d
                LEFT JOIN tbl_batches b ON d.nId = b.nDrugId
                    AND b.nTenantId = {$this->tenantId}
                    AND b.nStatus = 1
                    AND b.dExpiryDate > NOW()
                WHERE d.vBarcode = ? AND d.nTenantId = {$this->tenantId} AND d.nStatus = 1
                GROUP BY d.nId
                LIMIT 1
            ";

            $result = $this->db->query($sql, [$barcode]);
            return $result->fetch(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return null;
        }
    }

    private function formatDrugLabel(array $drug): string
    {
        $generic = $drug['vGenericName'] ?? 'Unknown';
        $brand = $drug['vBrandName'] ? ' (' . $drug['vBrandName'] . ')' : '';
        $price = isset($drug['nMRP']) ? ' - ₹' . number_format($drug['nMRP'], 2) : '';
        return $generic . $brand . $price;
    }
}
