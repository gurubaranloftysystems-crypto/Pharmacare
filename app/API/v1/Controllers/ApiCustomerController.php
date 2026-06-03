<?php
// File: app/API/v1/ApiCustomerController.php
// Customer search and management API endpoints
declare(strict_types=1);

namespace App\API\v1;

use App\Core\Controller;

class ApiCustomerController extends Controller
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
            $activeOnly = filter_var($_GET['activeOnly'] ?? 'true', FILTER_VALIDATE_BOOLEAN);

            if (strlen($query) < 2) {
                $this->jsonError('Search query must be at least 2 characters', 400);
                return;
            }

            $customers = $this->searchCustomers($query, $limit, $activeOnly);

            $formatted = array_map(fn($c) => [
                'nId' => (int)$c['nId'],
                'vName' => $c['vName'] ?? '',
                'sPhone' => $c['sPhone'] ?? '',
                'vEmail' => $c['vEmail'] ?? '',
                'vCity' => $c['vCity'] ?? '',
                'totalBills' => (int)($c['totalBills'] ?? 0),
                'totalSpent' => (float)($c['totalSpent'] ?? 0),
                'lastBillDate' => $c['lastBillDate'] ?? null,
            ], $customers);

            $this->jsonSuccess($formatted);
        } catch (\Exception $e) {
            $this->jsonError('Search failed', 500);
        }
    }

    // ── GET BY ID ──────────────────────────────────────────────────────────

    public function getById(int $customerId): void
    {
        try {
            if ($customerId <= 0) {
                $this->jsonError('Invalid customer ID', 400);
                return;
            }

            $customer = $this->getCustomerById($customerId);
            if (!$customer) {
                $this->jsonError('Customer not found', 404);
                return;
            }

            $response = [
                'nId' => (int)$customer['nId'],
                'vName' => $customer['vName'] ?? '',
                'sPhone' => $customer['sPhone'] ?? '',
                'vEmail' => $customer['vEmail'] ?? '',
                'vCity' => $customer['vCity'] ?? '',
                'vAddress' => $customer['vAddress'] ?? '',
                'totalBills' => (int)($customer['totalBills'] ?? 0),
                'totalSpent' => (float)($customer['totalSpent'] ?? 0),
                'averageBillValue' => (float)($customer['averageBillValue'] ?? 0),
                'lastBillDate' => $customer['lastBillDate'] ?? null,
            ];

            $this->jsonSuccess($response);
        } catch (\Exception $e) {
            $this->jsonError('Failed to get customer details', 500);
        }
    }

    // ── GET BY PHONE ───────────────────────────────────────────────────────

    public function getByPhone(string $phone): void
    {
        try {
            $phone = trim($phone);
            $phone = preg_replace('/[^0-9]/', '', $phone);

            if (empty($phone) || strlen($phone) < 10) {
                $this->jsonError('Invalid phone number', 400);
                return;
            }

            $customer = $this->getCustomerByPhone($phone);
            if (!$customer) {
                $this->jsonError('Customer not found', 404);
                return;
            }

            $response = [
                'nId' => (int)$customer['nId'],
                'vName' => $customer['vName'] ?? '',
                'sPhone' => $customer['sPhone'] ?? '',
                'vEmail' => $customer['vEmail'] ?? '',
                'vCity' => $customer['vCity'] ?? '',
                'totalBills' => (int)($customer['totalBills'] ?? 0),
                'lastBillDate' => $customer['lastBillDate'] ?? null,
            ];

            $this->jsonSuccess($response);
        } catch (\Exception $e) {
            $this->jsonError('Phone lookup failed', 500);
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

            $customers = $this->searchCustomersAutocomplete($query, $limit);

            $formatted = array_map(fn($c) => [
                'nId' => (int)$c['nId'],
                'label' => $this->formatCustomerLabel($c),
                'vName' => $c['vName'] ?? '',
                'sPhone' => $c['sPhone'] ?? '',
            ], $customers);

            $this->jsonSuccess($formatted);
        } catch (\Exception $e) {
            $this->jsonError('Autocomplete failed', 500);
        }
    }

    // ── CREATE ─────────────────────────────────────────────────────────────

    public function create(): void
    {
        try {
            $input = json_decode(file_get_contents('php://input'), true) ?? [];

            $name = trim($input['vName'] ?? '');
            $phone = preg_replace('/[^0-9]/', '', $input['sPhone'] ?? '');
            $email = trim($input['vEmail'] ?? '');
            $city = trim($input['vCity'] ?? '');

            $errors = [];
            if (empty($name) || strlen($name) < 3) {
                $errors[] = 'Customer name must be at least 3 characters';
            }
            if (empty($phone) || strlen($phone) < 10) {
                $errors[] = 'Phone number must be at least 10 digits';
            }
            if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Invalid email format';
            }

            if (!empty($errors)) {
                http_response_code(422);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'errors' => $errors]);
                return;
            }

            // Check if exists
            $existing = $this->getCustomerByPhone($phone);
            if ($existing) {
                $this->jsonSuccess([
                    'nId' => (int)$existing['nId'],
                    'vName' => $existing['vName'],
                    'sPhone' => $existing['sPhone'],
                    'isNew' => false,
                ]);
                return;
            }

            // Create
            $customerId = $this->createCustomer(['vName' => $name, 'sPhone' => $phone, 'vEmail' => $email, 'vCity' => $city]);

            if (!$customerId) {
                $this->jsonError('Failed to create customer', 500);
                return;
            }

            $this->jsonSuccess(['nId' => $customerId, 'vName' => $name, 'sPhone' => $phone, 'isNew' => true], 201);
        } catch (\Exception $e) {
            $this->jsonError('Customer creation failed', 500);
        }
    }

    // ── PRIVATE METHODS ────────────────────────────────────────────────────

    private function searchCustomers(string $query, int $limit, bool $activeOnly = true): array
    {
        try {
            $query = '%' . str_replace('%', '\\%', $query) . '%';
            $phoneLike = '%' . preg_replace('/[^0-9]/', '', $query) . '%';

            $sql = "
                SELECT c.*, 
                    COUNT(DISTINCT b.nId) as totalBills,
                    COALESCE(SUM(b.nGrandTotal), 0) as totalSpent,
                    MAX(b.dCreatedAt) as lastBillDate
                FROM tbl_customers c
                LEFT JOIN tbl_bills b ON c.nId = b.nCustomerId AND b.nTenantId = {$this->tenantId}
                WHERE c.nTenantId = {$this->tenantId}
                    AND (c.vName LIKE ? OR c.sPhone LIKE ?)
            ";

            if ($activeOnly) {
                $sql .= " AND c.bIsActive = 1";
            }

            $sql .= " GROUP BY c.nId ORDER BY c.vName ASC LIMIT {$limit}";

            $result = $this->db->query($sql, [$query, $phoneLike]);
            return $result->fetchAll(\PDO::FETCH_ASSOC) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function searchCustomersAutocomplete(string $query, int $limit): array
    {
        try {
            $query = '%' . str_replace('%', '\\%', $query) . '%';
            $phoneLike = '%' . preg_replace('/[^0-9]/', '', $query) . '%';

            $sql = "
                SELECT c.nId, c.vName, c.sPhone
                FROM tbl_customers c
                WHERE c.nTenantId = {$this->tenantId}
                    AND c.bIsActive = 1
                    AND (c.vName LIKE ? OR c.sPhone LIKE ?)
                ORDER BY c.vName ASC
                LIMIT {$limit}
            ";

            $result = $this->db->query($sql, [$query, $phoneLike]);
            return $result->fetchAll(\PDO::FETCH_ASSOC) ?? [];
        } catch (\Exception $e) {
            return [];
        }
    }

    private function getCustomerById(int $customerId): ?array
    {
        try {
            $sql = "
                SELECT c.*,
                    COUNT(DISTINCT b.nId) as totalBills,
                    COALESCE(SUM(b.nGrandTotal), 0) as totalSpent,
                    CASE WHEN COUNT(DISTINCT b.nId) > 0
                        THEN COALESCE(SUM(b.nGrandTotal), 0) / COUNT(DISTINCT b.nId)
                        ELSE 0 END as averageBillValue,
                    MAX(b.dCreatedAt) as lastBillDate
                FROM tbl_customers c
                LEFT JOIN tbl_bills b ON c.nId = b.nCustomerId AND b.nTenantId = {$this->tenantId}
                WHERE c.nId = ? AND c.nTenantId = {$this->tenantId}
                GROUP BY c.nId
            ";

            $result = $this->db->query($sql, [$customerId]);
            return $result->fetch(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return null;
        }
    }

    private function getCustomerByPhone(string $phone): ?array
    {
        try {
            $phone = trim(preg_replace('/[^0-9]/', '', $phone));
            $phoneLike = '%' . $phone;

            $sql = "
                SELECT c.*,
                    COUNT(DISTINCT b.nId) as totalBills,
                    COALESCE(SUM(b.nGrandTotal), 0) as totalSpent,
                    MAX(b.dCreatedAt) as lastBillDate
                FROM tbl_customers c
                LEFT JOIN tbl_bills b ON c.nId = b.nCustomerId AND b.nTenantId = {$this->tenantId}
                WHERE c.nTenantId = {$this->tenantId}
                    AND (c.sPhone = ? OR c.sPhone LIKE ?)
                GROUP BY c.nId
                LIMIT 1
            ";

            $result = $this->db->query($sql, [$phone, $phoneLike]);
            return $result->fetch(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return null;
        }
    }

    private function createCustomer(array $data): ?int
    {
        try {
            $sql = "
                INSERT INTO tbl_customers (
                    nTenantId, vName, sPhone, vEmail, vCity, bIsActive, dCreatedAt, dUpdatedAt
                ) VALUES (?, ?, ?, ?, ?, 1, NOW(), NOW())
            ";

            $this->db->query($sql, [
                $this->tenantId,
                $data['vName'] ?? '',
                $data['sPhone'] ?? '',
                $data['vEmail'] ?? '',
                $data['vCity'] ?? '',
            ]);

            return (int)$this->db->lastInsertId();
        } catch (\Exception $e) {
            return null;
        }
    }

    private function formatCustomerLabel(array $customer): string
    {
        $name = $customer['vName'] ?? 'Unknown';
        $phone = $customer['sPhone'] ? ' (' . $customer['sPhone'] . ')' : '';
        return $name . $phone;
    }
}
