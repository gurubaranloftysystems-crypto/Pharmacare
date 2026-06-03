<?php
// app/Modules/Supplier/SupplierService.php

declare(strict_types=1);

namespace App\Modules\Supplier;

use App\Services\AuditLogService;

/**
 * SupplierService
 *
 * All business logic for the Supplier module.
 * Never touches HTTP (no Request/Response). Never runs SQL directly.
 * All data access goes through SupplierRepository.
 *
 * Audit trail: every write path calls $this->audit->log().
 * Phase 1: AuditLogService is a no-op stub — calls cost nothing.
 * Phase 2: PM-11 replaces the stub body — no changes needed here.
 */
class SupplierService
{
    private SupplierRepository $repo;
    private AuditLogService    $audit;
    private int                $clinicId;

    // GSTIN: 2 digits + 5 uppercase letters + 4 digits + 1 uppercase
    //        + 1 alphanumeric (1-9 or A-Z) + Z + 1 alphanumeric
    private const GSTIN_REGEX = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    // PAN: 5 uppercase letters + 4 digits + 1 uppercase letter
    private const PAN_REGEX = '/^[A-Z]{5}[0-9]{4}[A-Z]$/';

    public function __construct(int $clinicId)
    {
        $this->clinicId = $clinicId;
        $this->repo     = new SupplierRepository($clinicId);
        $this->audit    = new AuditLogService();
    }

    // ── Read methods (called by Controller — keeps Controller repo-free) ───────

    /**
     * Paginated supplier list with optional search and status filter.
     *
     * @return array{ data: array[], total: int }
     */
    
    public function getList(
        string $search,
        string $status,
        int    $page,
        int    $perPage,
        string $sort = '',
        string $dir  = 'asc'
    ): array {
        return $this->repo->getList($search, $status, $page, $perPage, $sort, $dir);
    }
    /**
     * Find a single supplier by ID scoped to this clinic.
     * Returns null if not found or soft-deleted.
     */
    public function findById(int $id): ?array
    {
        return $this->repo->findById($id);
    }

    /**
     * Lightweight typeahead list — active suppliers only.
     * Used by the supplier dropdown in PM-03.
     *
     * @return array[]
     */
    public function getLookup(string $search): array
    {
        return $this->repo->getLookup($search);
    }

    /**
     * Full supplier detail for the detail page.
     * Assembles: supplier row + recent GRNs + credit status.
     * Returns null if supplier not found or soft-deleted.
     *
     * @return array{
     *   supplier: array,
     *   recentGrns: array[],
     *   outstanding: float,
     *   creditLimit: float,
     *   overLimit: bool
     * }|null
     */
    public function getDetail(int $id): ?array
    {
        $supplier = $this->repo->findById($id);

        if ($supplier === null) {
            return null;
        }

        $outstanding = $this->repo->getOutstandingAmount($id);
        $creditLimit = (float) $supplier['nCreditLimit'];

        return [
            'supplier'    => $supplier,
            'recentGrns'  => $this->repo->getRecentGrns($id),
            'openPos'     => $this->repo->getOpenPosBySupplier($id),
            'outstanding' => $outstanding,
            'creditLimit' => $creditLimit,
            'overLimit'   => ($creditLimit > 0.00) && ($outstanding >= $creditLimit),
        ];
    }

    /**
     * Rate history for a supplier — used by the Rate History AJAX tab.
     *
     * @return array[]
     */
    public function getRateHistory(
        int     $id,
        ?int    $drugId   = null,
        ?string $dateFrom = null,
        ?string $dateTo   = null
    ): array {
        return $this->repo->getRateHistory($id, $drugId, $dateFrom, $dateTo);
    }

    // ── Create ────────────────────────────────────────────────────────────────

    /**
     * Validate and create a new supplier.
     *
     * @return array{ success: bool, errors: array, id: int|null }
     */
    public function create(array $input, int $userId): array
    {
        $errors = $this->validate($input);

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors, 'id' => null];
        }

        $data = $this->sanitize($input);
        $id   = $this->repo->create($data, $userId);

        $this->audit->log(
            $userId, $this->clinicId, 'supplier', $id, 'created',
            [],
            array_merge(['nId' => $id], $data)
        );

        return ['success' => true, 'errors' => [], 'id' => $id];
    }

    // ── Update ────────────────────────────────────────────────────────────────

    /**
     * Validate and update an existing supplier.
     *
     * @return array{ success: bool, errors: array }
     */
    public function update(int $id, array $input, int $userId): array
    {
        $oldRow = $this->repo->findById($id);

        if ($oldRow === null) {
            return ['success' => false, 'errors' => ['_' => 'Supplier not found.']];
        }

        $errors = $this->validate($input, $id);
		
        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        $data = $this->sanitize($input);
        $this->repo->updateById($id, $data, $userId);

        $this->audit->log(
            $userId, $this->clinicId, 'supplier', $id, 'updated',
            $oldRow,
            $data
        );

        return ['success' => true, 'errors' => []];
    }

    // ── Status changes ────────────────────────────────────────────────────────

    /**
     * Deactivate a supplier (nStatus → 2).
     * Blocked if open purchase orders exist.
     *
     * @return array{ success: bool, errors: array }
     */
    public function deactivate(int $id, int $userId): array
    {
        $openPos = $this->repo->countOpenPurchaseOrders($id);

        if ($openPos > 0) {
            return [
                'success'       => false,
                'errors'        => ['_' => "Cannot deactivate: {$openPos} open purchase order(s) exist."],
                'open_po_count' => $openPos,
            ];
        }

        $this->repo->setStatus($id, Supplier::STATUS_INACTIVE, $userId);

        $this->audit->log(
            $userId, $this->clinicId, 'supplier', $id, 'status_changed',
            ['nStatus' => Supplier::STATUS_ACTIVE],
            ['nStatus' => Supplier::STATUS_INACTIVE]
        );

        return ['success' => true, 'errors' => []];
    }

    /**
     * Reactivate a supplier (nStatus → 1).
     *
     * @return array{ success: bool, errors: array }
     */
    public function reactivate(int $id, int $userId): array
    {
        $this->repo->setStatus($id, Supplier::STATUS_ACTIVE, $userId);

        $this->audit->log(
            $userId, $this->clinicId, 'supplier', $id, 'status_changed',
            ['nStatus' => Supplier::STATUS_INACTIVE],
            ['nStatus' => Supplier::STATUS_ACTIVE]
        );

        return ['success' => true, 'errors' => []];
    }

    /**
     * Soft-delete a supplier (nStatus → 3).
     * Never hard deletes — spec rule: AUDIT_NEVER_DELETE = true.
     *
     * @return array{ success: bool, errors: array }
     */
    public function delete(int $id, int $userId): array
    {
        $oldRow = $this->repo->findById($id);

        if ($oldRow === null) {
            return ['success' => false, 'errors' => ['_' => 'Supplier not found.']];
        }

        $this->repo->setStatus($id, Supplier::STATUS_DELETED, $userId);

        $this->audit->log(
            $userId, $this->clinicId, 'supplier', $id, 'deleted',
            $oldRow,
            []
        );

        return ['success' => true, 'errors' => []];
    }

    // ── PM-03 integration methods ─────────────────────────────────────────────

    /**
     * Credit status check — called by PM-03 before confirming a Purchase Order.
     * nCreditLimit = 0.00 means no limit — PM-03 decides block vs warn.
     *
     * @return array{ nOutstanding: float, nCreditLimit: float, bOverLimit: bool }
     */
    public function getCreditStatus(int $supplierId): array
    {
        $row = $this->repo->findById($supplierId);

        if ($row === null) {
            return ['nOutstanding' => 0.0, 'nCreditLimit' => 0.0, 'bOverLimit' => false];
        }

        $outstanding = $this->repo->getOutstandingAmount($supplierId);
        $creditLimit = (float) $row['nCreditLimit'];

        return [
            'nOutstanding' => $outstanding,
            'nCreditLimit' => $creditLimit,
            'bOverLimit'   => ($creditLimit > 0.00) && ($outstanding >= $creditLimit),
        ];
    }

    /**
     * Record a drug purchase rate observation.
     * Called by PM-03 on every GRN confirmation.
     * tbl_supplier_rate_history is INSERT-ONLY — never updates.
     */
    public function recordRateHistory(
        int    $supplierId,
        int    $drugId,
        ?int   $grnId,
        float  $purchaseRate,
        float  $mrp,
        float  $qtyReceived,
        string $grnDate,
        int    $userId
    ): void {
        $this->repo->insertRateHistory([
            'nSupplierId'    => $supplierId,
            'nDrugId'        => $drugId,
            'nGrnId'         => $grnId,
            'nPurchaseRate'  => $purchaseRate,
            'nMrp'           => $mrp,
            'nQtyReceived'   => $qtyReceived,
            'dEffectiveDate' => $grnDate,
        ], $userId);
    }

    // ── Validation ────────────────────────────────────────────────────────────

    /**
     * Validate supplier input.
     * Pass $excludeId on edit so uniqueness checks skip the current record.
     *
     * @return array<string, string> field → error message
     */
    private function validate(array $data, ?int $excludeId = null): array
    {
        $errors = [];

        // Required: Supplier name — unique per clinic
        $name = trim($data['vSupplierName'] ?? '');
        if ($name === '') {
            $errors['vSupplierName'] = 'Supplier name is required.';
        } elseif ($this->repo->findByName($name, $excludeId) !== null) {
            $errors['vSupplierName'] = 'A supplier with this name already exists.';
        }

        // Required: Phone — 10-digit Indian
        $phone = preg_replace('/\D/', '', $data['vPhone'] ?? '');
        if (strlen($phone) !== 10) {
            $errors['vPhone'] = 'Phone must be a valid 10-digit number.';
        }

        // Optional: Alternate phone — 10-digit if provided
        if (!empty($data['vAlternatePhone'])) {
            $alt = preg_replace('/\D/', '', $data['vAlternatePhone']);
            if (strlen($alt) !== 10) {
                $errors['vAlternatePhone'] = 'Alternate phone must be a valid 10-digit number.';
            }
        }

        // Required: Drug Licence Number
        if (empty(trim($data['vDrugLicenceNo'] ?? ''))) {
            $errors['vDrugLicenceNo'] = 'Drug licence number is required.';
        }

        // Optional: GSTIN format — only validated if provided
        if (!empty($data['vGstin'])) {
            if (!preg_match(self::GSTIN_REGEX, strtoupper(trim($data['vGstin'])))) {
                $errors['vGstin'] = 'GSTIN format is invalid. Expected: 22AAAAA0000A1Z5';
            }
        }

        // Optional: PAN format — only validated if provided
        if (!empty($data['vPanNo'])) {
            if (!preg_match(self::PAN_REGEX, strtoupper(trim($data['vPanNo'])))) {
                $errors['vPanNo'] = 'PAN format is invalid. Expected: AAAAA0000A';
            }
        }

        // Credit limit must not be negative
        if ((float) ($data['nCreditLimit'] ?? 0) < 0) {
            $errors['nCreditLimit'] = 'Credit limit cannot be negative.';
        }

        return $errors;
    }

    // ── Sanitization ──────────────────────────────────────────────────────────

    /**
     * Clean and normalise input before passing to the repository.
     * Phone digits only, GSTIN/PAN uppercased, empty optionals become null.
     *
     * @return array<string, mixed>
     */
    private function sanitize(array $data): array
    {
        return [
            'vSupplierName'   => trim($data['vSupplierName']),
            'vContactPerson'  => trim($data['vContactPerson'] ?? '') ?: null,
            'vPhone'          => preg_replace('/\D/', '', $data['vPhone']),
            'vAlternatePhone' => !empty($data['vAlternatePhone'])
                                     ? preg_replace('/\D/', '', $data['vAlternatePhone'])
                                     : null,
            'vEmail'          => trim($data['vEmail'] ?? '') ?: null,
            'vAddress'        => trim($data['vAddress'] ?? '') ?: null,
            'vCity'           => trim($data['vCity'] ?? '') ?: null,
            'vState'          => trim($data['vState'] ?? '') ?: null,
            'vPincode'        => trim($data['vPincode'] ?? '') ?: null,
            'vGstin'          => !empty($data['vGstin'])
                                     ? strtoupper(trim($data['vGstin']))
                                     : null,
            'vDrugLicenceNo'  => trim($data['vDrugLicenceNo']),
            'vPanNo'          => !empty($data['vPanNo'])
                                     ? strtoupper(trim($data['vPanNo']))
                                     : null,
            'nCreditDays'     => max(0, (int) ($data['nCreditDays'] ?? 30)),
            'nCreditLimit'    => max(0.0, (float) ($data['nCreditLimit'] ?? 0.0)),
        ];
    }
}