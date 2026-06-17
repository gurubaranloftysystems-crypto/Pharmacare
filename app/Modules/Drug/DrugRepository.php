<?php
// File: app/Modules/Drug/DrugRepository.php

declare(strict_types=1);

namespace App\Modules\Drug;

use PDO;

class DrugRepository
{
    private PDO $pdo;

    /**
     * Whitelist of columns allowed in ORDER BY. Maps the public sort key
     * (sent by the browser) to the actual SQL column. Anything not in
     * this map falls back to the default sort.
     */
    private const SORTABLE_COLUMNS = [
        'generic'  => 'd.vGenericName',
        'brand'    => 'd.vBrandName',
        'schedule' => 'd.vSchedule',
        'form'     => 'd.vDosageForm',
        'mrp'      => 'd.nMRP',
        'gst'      => 'd.nGstPct',
        'status'   => 'd.nStatus',
    ];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    // ── Search / List ─────────────────────────────────────────────────────────

    public function search(
        string $query,
        array  $filters,
        int    $clinicId,
        int    $page    = 1,
        int    $perPage = 25,
        string $sort    = '',
        string $dir     = 'asc'
    ): array {
        $params = [$clinicId];
        $where  = ['d.nClinicId = ?', 'd.nStatus != 3'];

        if (!empty($query)) {
            $where[]  = 'MATCH(d.vGenericName, d.vBrandName, d.vComposition) AGAINST(? IN BOOLEAN MODE)';
            $params[] = $query . '*';
        }

        if (!empty($filters['schedule'])) {
            $where[]  = 'd.vSchedule = ?';
            $params[] = $filters['schedule'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['1', '2'])) {
            $where[]  = 'd.nStatus = ?';
            $params[] = (int) $filters['status'];
        }

        $whereClause = 'WHERE ' . implode(' AND ', $where);

        // ── Sort: whitelist column + direction. Anything not whitelisted
        //         falls back to default (vGenericName ASC).
        $sortCol = self::SORTABLE_COLUMNS[$sort] ?? null;
        $sortDir = (strtolower($dir) === 'desc') ? 'DESC' : 'ASC';
        if ($sortCol === null) {
            $orderBy = 'd.vGenericName ASC';
        } else {
            // Tie-breaker on generic name so order is stable across pages
            $orderBy = "{$sortCol} {$sortDir}, d.vGenericName ASC";
        }

        // Total count
        $countStmt = $this->pdo->prepare("SELECT COUNT(*) AS total FROM tbl_drugs d {$whereClause}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        // Data
        $offset  = ($page - 1) * $perPage;
        $dataSql = "
            SELECT d.nId, d.vGenericName, d.vBrandName, d.vManufacturer,
                   d.vSchedule, d.vDosageForm, d.vStrength,
                   d.nMRP, d.nGstPct, d.nStatus, d.dCreatedAt
            FROM   tbl_drugs d
            {$whereClause}
            ORDER  BY {$orderBy}
            LIMIT  {$perPage} OFFSET {$offset}
        ";

        $dataStmt = $this->pdo->prepare($dataSql);
        $dataStmt->execute($params);

        return [
            'data'     => $dataStmt->fetchAll(PDO::FETCH_ASSOC),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    // ── Single record ─────────────────────────────────────────────────────────

    /**
     * Look up a drug by its scanned barcode/GTIN — exact match, used by the
     * billing/purchase scan handlers (a 1D scan, or the GTIN/AI-01 portion
     * of a parsed 2D GS1 DataMatrix code).
     */
    public function findByBarcode(string $barcode, int $clinicId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM tbl_drugs WHERE vBarcode = ? AND nClinicId = ? AND nStatus != 3 LIMIT 1"
        );
        $stmt->execute([$barcode, $clinicId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findById(int $id, int $clinicId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT * FROM tbl_drugs WHERE nId = ? AND nClinicId = ? AND nStatus != 3 LIMIT 1"
        );
        $stmt->execute([$id, $clinicId]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ── Write operations ──────────────────────────────────────────────────────

    public function save(array $data): int
    {
        $sql = "
            INSERT INTO tbl_drugs
                (nClinicId, nStatus, vGenericName, vBrandName, vManufacturer, vComposition,
                 vSchedule, vDosageForm, vStrength, vPackSize,
                 nMRP, nPurchaseRate, nSellingPrice, nGstPct,
                 vHsnCode, vDrugLicenceNo, dMfgDate,
                 vBarcode, vBarcodeType,
                 nReorderLevel, nIsNarcotic, nColdChain, nDpcoControlled,
                 nCreatedBy)
            VALUES
                (:nClinicId, :nStatus, :vGenericName, :vBrandName, :vManufacturer, :vComposition,
                 :vSchedule, :vDosageForm, :vStrength, :vPackSize,
                 :nMRP, :nPurchaseRate, :nSellingPrice, :nGstPct,
                 :vHsnCode, :vDrugLicenceNo, :dMfgDate,
                 :vBarcode, :vBarcodeType,
                 :nReorderLevel, :nIsNarcotic, :nColdChain, :nDpcoControlled,
                 :nCreatedBy)
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            ':nClinicId'       => $data['nClinicId'],
            ':nStatus'         => $data['nStatus']         ?? 1,
            ':vGenericName'    => $data['vGenericName']    ?? '',
            ':vBrandName'      => $data['vBrandName']      ?? null,
            ':vManufacturer'   => $data['vManufacturer']   ?? null,
            ':vComposition'    => $data['vComposition']    ?? null,
            ':vSchedule'       => $data['vSchedule']       ?? '',
            ':vDosageForm'     => $data['vDosageForm']     ?? '',
            ':vStrength'       => $data['vStrength']       ?? '',
            ':vPackSize'       => $data['vPackSize']       ?? null,
            ':nMRP'            => $data['nMRP']            ?? 0,
            ':nPurchaseRate'   => $data['nPurchaseRate']   ?? 0,
            ':nSellingPrice'   => $data['nSellingPrice']   ?? 0,
            ':nGstPct'         => $data['nGstPct']         ?? 5,
            ':vHsnCode'        => $data['vHsnCode']        ?? null,
            ':vDrugLicenceNo'  => $data['vDrugLicenceNo']  ?? null,
            ':dMfgDate'        => $data['dMfgDate']        ?? null,
            ':vBarcode'        => $data['vBarcode']        ?? null,
            ':vBarcodeType'    => $data['vBarcodeType']    ?? null,
            ':nReorderLevel'   => $data['nReorderLevel']   ?? 10,
            ':nIsNarcotic'     => $data['nIsNarcotic']     ?? 0,
            ':nColdChain'      => $data['nColdChain']      ?? 0,
            ':nDpcoControlled' => $data['nDpcoControlled'] ?? 0,
            ':nCreatedBy'      => $data['nCreatedBy']      ?? null,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, array $data, int $clinicId): bool
    {
        $sql = "
            UPDATE tbl_drugs SET
                vGenericName    = :vGenericName,
                vBrandName      = :vBrandName,
                vManufacturer   = :vManufacturer,
                vComposition    = :vComposition,
                vSchedule       = :vSchedule,
                vDosageForm     = :vDosageForm,
                vStrength       = :vStrength,
                vPackSize       = :vPackSize,
                nMRP            = :nMRP,
                nPurchaseRate   = :nPurchaseRate,
                nSellingPrice   = :nSellingPrice,
                nGstPct         = :nGstPct,
                vHsnCode        = :vHsnCode,
                vDrugLicenceNo  = :vDrugLicenceNo,
                dMfgDate        = :dMfgDate,
                vBarcode        = :vBarcode,
                vBarcodeType    = :vBarcodeType,
                nReorderLevel   = :nReorderLevel,
                nIsNarcotic     = :nIsNarcotic,
                nColdChain      = :nColdChain,
                nDpcoControlled = :nDpcoControlled,
                dUpdatedAt      = :dUpdatedAt,
                nUpdatedBy      = :nUpdatedBy
            WHERE nId = :nId AND nClinicId = :nClinicId
        ";
        $stmt = $this->pdo->prepare($sql);
        return $stmt->execute([
            ':vGenericName'    => $data['vGenericName']    ?? '',
            ':vBrandName'      => $data['vBrandName']      ?? null,
            ':vManufacturer'   => $data['vManufacturer']   ?? null,
            ':vComposition'    => $data['vComposition']    ?? null,
            ':vSchedule'       => $data['vSchedule']       ?? '',
            ':vDosageForm'     => $data['vDosageForm']     ?? '',
            ':vStrength'       => $data['vStrength']       ?? '',
            ':vPackSize'       => $data['vPackSize']       ?? null,
            ':nMRP'            => $data['nMRP']            ?? 0,
            ':nPurchaseRate'   => $data['nPurchaseRate']   ?? 0,
            ':nSellingPrice'   => $data['nSellingPrice']   ?? 0,
            ':nGstPct'         => $data['nGstPct']         ?? 5,
            ':vHsnCode'        => $data['vHsnCode']        ?? null,
            ':vDrugLicenceNo'  => $data['vDrugLicenceNo']  ?? null,
            ':dMfgDate'        => $data['dMfgDate']        ?? null,
            ':vBarcode'        => $data['vBarcode']        ?? null,
            ':vBarcodeType'    => $data['vBarcodeType']    ?? null,
            ':nReorderLevel'   => $data['nReorderLevel']   ?? 10,
            ':nIsNarcotic'     => $data['nIsNarcotic']     ?? 0,
            ':nColdChain'      => $data['nColdChain']      ?? 0,
            ':nDpcoControlled' => $data['nDpcoControlled'] ?? 0,
            ':dUpdatedAt'      => $data['dUpdatedAt']      ?? date('Y-m-d H:i:s'),
            ':nUpdatedBy'      => $data['nUpdatedBy']      ?? null,
            ':nId'             => $id,
            ':nClinicId'       => $clinicId,
        ]);
    }

    public function setStatus(int $id, int $status, int $clinicId): bool
    {
        $stmt = $this->pdo->prepare(
            "UPDATE tbl_drugs SET nStatus = ? WHERE nId = ? AND nClinicId = ?"
        );
        return $stmt->execute([$status, $id, $clinicId]);
    }

    // ── Duplicate check ───────────────────────────────────────────────────────

    public function findDuplicate(string $generic, string $strength, string $form, int $clinicId, ?int $excludeId = null): ?array
    {
        $sql    = "SELECT nId FROM tbl_drugs
                   WHERE vGenericName = ? AND vStrength = ? AND vDosageForm = ?
                     AND nClinicId = ? AND nStatus != 3";
        $params = [$generic, $strength, $form, $clinicId];

        if ($excludeId !== null) {
            $sql    .= ' AND nId != ?';
            $params[] = $excludeId;
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ── Active batch check ────────────────────────────────────────────────────

    public function hasActiveBatches(int $drugId, int $clinicId): bool
    {
        $stmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM tbl_batches
             WHERE nDrugId = ? AND nClinicId = ? AND nStatus = 1 AND nQtyAvailable > 0"
        );
        $stmt->execute([$drugId, $clinicId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // ── Lookups ───────────────────────────────────────────────────────────────

    public function getSchedules(): array
    {
        return $this->pdo->query(
            "SELECT vScheduleCode, vScheduleLabel FROM tbl_drug_schedules ORDER BY nId"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDosageForms(): array
    {
        return $this->pdo->query(
            "SELECT vFormCode, vFormLabel FROM tbl_dosage_forms ORDER BY vFormLabel"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Autocomplete ──────────────────────────────────────────────────────────

    public function searchForAutocomplete(string $q, int $clinicId, int $limit = 10): array
    {
        $like = '%' . $q . '%';
        $stmt = $this->pdo->prepare("
            SELECT nId         AS drug_id,
                   vGenericName AS generic_name,
                   vBrandName   AS brand_name,
                   vStrength    AS strength,
                   vDosageForm  AS form,
                   vSchedule    AS schedule,
                   nGstPct      AS gst_pct,
                   vHsnCode     AS hsn_code
            FROM   tbl_drugs
            WHERE  nClinicId = ? AND nStatus = 1
              AND  (vGenericName LIKE ? OR vBrandName LIKE ? OR vComposition LIKE ?)
            ORDER  BY vGenericName ASC
            LIMIT  ?
        ");
        $stmt->execute([$clinicId, $like, $like, $like, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ── Brand / Manufacturer autocomplete ────────────────────────────────────

    public function searchBrands(string $q, int $clinicId, int $limit = 10): array
    {
        $limit = max(1, min($limit, 25));
        $sql = "SELECT DISTINCT vBrandName
                FROM   tbl_drugs
                WHERE  nClinicId = ?
                  AND  nStatus != 3
                  AND  vBrandName IS NOT NULL
                  AND  vBrandName != ''
                  AND  vBrandName LIKE ?
                ORDER  BY vBrandName ASC
                LIMIT  {$limit}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$clinicId, $q . '%']);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function searchManufacturers(string $q, int $clinicId, int $limit = 10): array
    {
        $limit = max(1, min($limit, 25));
        $sql = "SELECT DISTINCT vManufacturer
                FROM   tbl_drugs
                WHERE  nClinicId = ?
                  AND  nStatus != 3
                  AND  vManufacturer IS NOT NULL
                  AND  vManufacturer != ''
                  AND  vManufacturer LIKE ?
                ORDER  BY vManufacturer ASC
                LIMIT  {$limit}";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$clinicId, $q . '%']);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // ── Billing POS autocomplete — includes FEFO batch data ─────────────────

    /**
     * Search drugs for billing POS with FEFO batch data.
     * Returns one row per drug with the earliest-expiry in-stock batch.
     * Used by billing module drug search dropdown.
     */
    public function searchForBilling(string $q, int $clinicId, int $limit = 10): array
    {
        $limit = max(1, min($limit, 25));
        $like  = '%' . $q . '%';

        // Fixes applied (verified against tbl_batches SHOW COLUMNS 13-Jun-2026):
        //   vBatchNo       — actual column name (NOT vBatchNumber)
        //   nMrp           — actual column name (NOT nMRP)
        //   b.nClinicId=?  — join on session clinic, NOT d.nClinicId,
        //                    because some drugs have nClinicId=0 but their
        //                    batches are correctly under nClinicId=1
        //   d.nId != 11    — exclude __MANUAL_ENTRY__ from search results
        $sql = "
            SELECT
                d.nId            AS drug_id,
                d.vGenericName   AS generic_name,
                d.vBrandName     AS brand_name,
                d.vStrength      AS strength,
                d.vDosageForm    AS form,
                d.vSchedule      AS schedule,
                d.nGstPct        AS gst_pct,
                d.vHsnCode       AS hsn_code,
                b.nId            AS batch_id,
                b.vBatchNo       AS batch_number,
                b.dExpiryDate    AS expiry_date,
                b.nMrp           AS mrp,
                b.nSellingPrice  AS selling_price,
                b.nQtyAvailable  AS qty_available
            FROM tbl_drugs d
            LEFT JOIN tbl_batches b
                ON  b.nClinicId     = ?
                AND b.nDrugId       = d.nId
                AND b.nStatus       = 1
                AND b.nQtyAvailable > 0
                AND b.dExpiryDate   > CURDATE()
                AND b.nId = (
                    SELECT b2.nId FROM tbl_batches b2
                    WHERE  b2.nDrugId       = d.nId
                      AND  b2.nClinicId     = ?
                      AND  b2.nStatus       = 1
                      AND  b2.nQtyAvailable > 0
                      AND  b2.dExpiryDate   > CURDATE()
                    ORDER  BY b2.dExpiryDate ASC
                    LIMIT  1
                )
            WHERE d.nStatus != 3
              AND d.nId     != 11
              AND (
                    d.vGenericName  LIKE ?
                 OR d.vBrandName    LIKE ?
                 OR d.vComposition  LIKE ?
                 OR d.vStrength     LIKE ?
              )
            ORDER BY
                CASE WHEN b.nId IS NOT NULL THEN 0 ELSE 1 END,
                d.vGenericName ASC
            LIMIT {$limit}
        ";
        // params: clinicId (outer join), clinicId (subquery), like × 4
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$clinicId, $clinicId, $like, $like, $like, $like]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

}
