<?php
// File: app/API/v1/ApiInventoryController.php
// Inventory/Batch API endpoints with FEFO logic
declare(strict_types=1);

namespace App\API\v1;

use App\Core\Controller;

class ApiInventoryController extends Controller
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

    // ── GET BATCHES ────────────────────────────────────────────────────────

    public function getBatches(): void
    {
        try {
            $drugId = (int)($_GET['drugId'] ?? 0);
            $limit = min(100, max(1, (int)($_GET['limit'] ?? 20)));
            $includeExpired = filter_var($_GET['includeExpired'] ?? 'false', FILTER_VALIDATE_BOOLEAN);

            if ($drugId <= 0) {
                $this->jsonError('Invalid drug ID', 400);
                return;
            }

            $batches = $this->getBatchesForDrug($drugId, $limit, $includeExpired);

            if (empty($batches)) {
                $this->jsonSuccess([]);
                return;
            }

            $formatted = array_map(function($batch) {
                $expiryDate = new \DateTime($batch['dExpiryDate'] ?? 'now');
                $today = new \DateTime('today');
                $daysUntil = $today->diff($expiryDate)->days;

                return [
                    'nBatchId' => (int)$batch['nId'],
                    'nDrugId' => (int)$batch['nDrugId'],
                    'vBatchNo' => $batch['vBatchNo'] ?? '',
                    'dExpiryDate' => $batch['dExpiryDate'] ?? null,
                    'nQtyAvailable' => (float)($batch['nQtyAvailable'] ?? 0),
                    'nSellingPrice' => (float)($batch['nSellingPrice'] ?? 0),
                    'nMRP' => (float)($batch['nMRP'] ?? 0),
                    'vLocation' => $batch['vLocation'] ?? '',
                    'daysUntilExpiry' => max(0, $daysUntil),
                    'isExpiringSoon' => $daysUntil <= 30 && $daysUntil > 0,
                ];
            }, $batches);

            $this->jsonSuccess($formatted);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get batches', 500);
        }
    }

    // ── GET BATCH BY ID ────────────────────────────────────────────────────

    public function getBatchById(int $batchId): void
    {
        try {
            if ($batchId <= 0) {
                $this->jsonError('Invalid batch ID', 400);
                return;
            }

            $batch = $this->getBatchDetails($batchId);
            if (!$batch) {
                $this->jsonError('Batch not found', 404);
                return;
            }

            $expiryDate = new \DateTime($batch['dExpiryDate'] ?? 'now');
            $today = new \DateTime('today');
            $daysUntil = $today->diff($expiryDate)->days;

            $response = [
                'nBatchId' => (int)$batch['nId'],
                'nDrugId' => (int)$batch['nDrugId'],
                'vBatchNo' => $batch['vBatchNo'] ?? '',
                'dExpiryDate' => $batch['dExpiryDate'] ?? null,
                'nQtyAvailable' => (float)($batch['nQtyAvailable'] ?? 0),
                'nQtySold' => (float)($batch['nQtySold'] ?? 0),
                'nMRP' => (float)($batch['nMRP'] ?? 0),
                'nSellingPrice' => (float)($batch['nSellingPrice'] ?? 0),
                'nGstPct' => (int)($batch['nGstPct'] ?? 5),
                'daysUntilExpiry' => max(0, $daysUntil),
                'isExpired' => $daysUntil < 0,
                'isExpiringSoon' => $daysUntil <= 30 && $daysUntil >= 0,
            ];

            $this->jsonSuccess($response);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get batch details', 500);
        }
    }

    // ── CHECK STOCK ────────────────────────────────────────────────────────

    public function checkStock(): void
    {
        try {
            $drugId = (int)($_GET['drugId'] ?? 0);
            $requiredQty = (float)($_GET['quantity'] ?? 0);

            if ($drugId <= 0 || $requiredQty <= 0) {
                $this->jsonError('Invalid drug ID or quantity', 400);
                return;
            }

            $batches = $this->getBatchesForDrug($drugId, 100, false);
            $totalAvailable = array_sum(array_column($batches, 'nQtyAvailable'));

            $allocatedBatches = [];
            $remainingQty = $requiredQty;

            foreach ($batches as $batch) {
                if ($remainingQty <= 0) break;

                $allocQty = min($remainingQty, (float)$batch['nQtyAvailable']);
                $allocatedBatches[] = [
                    'nBatchId' => (int)$batch['nId'],
                    'vBatchNo' => $batch['vBatchNo'],
                    'dExpiryDate' => $batch['dExpiryDate'],
                    'allocated' => $allocQty,
                ];

                $remainingQty -= $allocQty;
            }

            $response = [
                'available' => $totalAvailable >= $requiredQty,
                'totalQty' => $totalAvailable,
                'requiredQty' => $requiredQty,
                'shortfall' => max(0, $requiredQty - $totalAvailable),
                'batchesNeeded' => count($allocatedBatches),
                'batches' => $allocatedBatches,
            ];

            $this->jsonSuccess($response);
        } catch (\Exception $e) {
            $this->jsonError('Stock check failed', 500);
        }
    }

    // ── EXPIRY SUMMARY ─────────────────────────────────────────────────────

    public function getExpirySummary(): void
    {
        try {
            $days = max(1, (int)($_GET['days'] ?? 30));

            $expiringBatches = $this->getBatchesExpiringWithin($days);
            $expiredBatches = $this->getExpiredBatches();

            $totalExpiringValue = array_sum(array_map(fn($b) => ((float)$b['nQtyAvailable'] ?? 0) * ((float)$b['nSellingPrice'] ?? 0), $expiringBatches));

            $response = [
                'expiringInDays' => array_map(function($batch) {
                    $expiryDate = new \DateTime($batch['dExpiryDate'] ?? 'now');
                    $today = new \DateTime('today');
                    $daysUntil = $today->diff($expiryDate)->days;

                    return [
                        'vBatchNo' => $batch['vBatchNo'],
                        'vDrugName' => $batch['vDrugName'],
                        'nQtyAvailable' => (float)$batch['nQtyAvailable'],
                        'dExpiryDate' => $batch['dExpiryDate'],
                        'daysUntil' => $daysUntil,
                        'estimatedValue' => ((float)$batch['nQtyAvailable']) * ((float)$batch['nSellingPrice']),
                    ];
                }, $expiringBatches),
                'expiredBatches' => array_map(fn($batch) => [
                    'vBatchNo' => $batch['vBatchNo'],
                    'vDrugName' => $batch['vDrugName'],
                    'nQtyAvailable' => (float)$batch['nQtyAvailable'],
                    'dExpiryDate' => $batch['dExpiryDate'],
                ], $expiredBatches),
                'summary' => [
                    'totalExpiringBatches' => count($expiringBatches),
                    'totalExpiredBatches' => count($expiredBatches),
                    'totalExpiringValue' => $totalExpiringValue,
                ],
            ];

            $this->jsonSuccess($response);
        } catch (\Exception $e) {
            $this->jsonError('Expiry summary failed', 500);
        }
    }

    // ── PRIVATE METHODS ────────────────────────────────────────────────────

    private function getBatchesForDrug(int $drugId, int $limit, bool $includeExpired = false): array
    {
        try {
            $sql = "
                SELECT b.*
                FROM tbl_batches b
                JOIN tbl_drugs d ON b.nDrugId = d.nId
                WHERE b.nTenantId = {$this->tenantId}
                    AND b.nDrugId = ?
                    AND b.nStatus = 1
            ";

            if (!$includeExpired) {
                $sql .= " AND b.dExpiryDate > NOW()";
            }

            $sql .= " ORDER BY b.dExpiryDate ASC LIMIT {$limit}";

            $result = $this->db->query($sql, [$drugId]);
            return $result->fetchAll(\PDO::FETCH_ASSOC) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function getBatchDetails(int $batchId): ?array
    {
        try {
            $sql = "
                SELECT b.*
                FROM tbl_batches b
                WHERE b.nId = ? AND b.nTenantId = {$this->tenantId}
            ";

            $result = $this->db->query($sql, [$batchId]);
            return $result->fetch(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return null;
        }
    }

    private function getBatchesExpiringWithin(int $days): array
    {
        try {
            $sql = "
                SELECT b.*, d.vGenericName as vDrugName
                FROM tbl_batches b
                JOIN tbl_drugs d ON b.nDrugId = d.nId
                WHERE b.nTenantId = {$this->tenantId}
                    AND b.nStatus = 1
                    AND b.nQtyAvailable > 0
                    AND DATE(b.dExpiryDate) BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL {$days} DAY)
                ORDER BY b.dExpiryDate ASC
            ";

            $result = $this->db->query($sql);
            return $result->fetchAll(\PDO::FETCH_ASSOC) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function getExpiredBatches(): array
    {
        try {
            $sql = "
                SELECT b.*, d.vGenericName as vDrugName
                FROM tbl_batches b
                JOIN tbl_drugs d ON b.nDrugId = d.nId
                WHERE b.nTenantId = {$this->tenantId}
                    AND b.nStatus = 1
                    AND b.nQtyAvailable > 0
                    AND b.dExpiryDate < CURDATE()
                ORDER BY b.dExpiryDate DESC
                LIMIT 100
            ";

            $result = $this->db->query($sql);
            return $result->fetchAll(\PDO::FETCH_ASSOC) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }
}
