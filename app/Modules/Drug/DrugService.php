<?php
// File: app/Modules/Drug/DrugService.php

declare(strict_types=1);

namespace App\Modules\Drug;

class DrugService
{
    private DrugRepository $repo;

    private const LICENCE_REQUIRED = ['H1', 'X'];
    private const VALID_GST        = [0, 5, 12, 18];

    public function __construct(DrugRepository $repo)
    {
        $this->repo = $repo;
    }

    // ── save (create) ─────────────────────────────────────────────────────────

    public function save(array $data): array
    {
        $data     = $this->sanitize($data);
        $errors   = $this->validate($data);
        $warnings = [];

        if (!empty($errors)) {
            return ['success' => false, 'drugId' => null, 'errors' => $errors, 'warnings' => []];
        }

        if ($this->checkDuplicate($data['vGenericName'], $data['vStrength'], $data['vDosageForm'], (int) $data['nClinicId'])) {
            $warnings[] = 'A drug with the same Generic Name, Strength, and Form already exists. Please verify before saving.';
        }

        $data['nStatus']    = 1;
        $data['nCreatedBy'] = $_SESSION['user_id'] ?? null;
        $drugId             = $this->repo->save($data);

        return ['success' => true, 'drugId' => $drugId, 'errors' => [], 'warnings' => $warnings];
    }

    // ── update ────────────────────────────────────────────────────────────────

    public function update(int $id, array $data, int $clinicId): array
    {
        $data     = $this->sanitize($data);
        $errors   = $this->validate($data);
        $warnings = [];

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors, 'warnings' => []];
        }

        if ($this->checkDuplicate($data['vGenericName'], $data['vStrength'], $data['vDosageForm'], $clinicId, $id)) {
            $warnings[] = 'Another drug with the same Generic Name, Strength, and Form already exists.';
        }

        $data['dUpdatedAt'] = date('Y-m-d H:i:s');
        $data['nUpdatedBy'] = $_SESSION['user_id'] ?? null;

        $this->repo->update($id, $data, $clinicId);

        return ['success' => true, 'errors' => [], 'warnings' => $warnings];
    }

    // ── deactivate ────────────────────────────────────────────────────────────

    public function deactivate(int $id, int $clinicId): array
    {
        $drug = $this->repo->findById($id, $clinicId);
        if (!$drug) {
            return ['success' => false, 'errors' => ['Drug not found.'], 'warnings' => []];
        }

        $warnings = [];
        if ($this->repo->hasActiveBatches($id, $clinicId)) {
            $warnings[] = 'Drug has active stock. Deactivating will block new sales.';
        }

        $this->repo->setStatus($id, 2, $clinicId);

        return ['success' => true, 'errors' => [], 'warnings' => $warnings];
    }

    // ── reactivate ────────────────────────────────────────────────────────────

    public function reactivate(int $id, int $clinicId): array
    {
        $drug = $this->repo->findById($id, $clinicId);
        if (!$drug) {
            return ['success' => false, 'errors' => ['Drug not found.'], 'warnings' => []];
        }

        $this->repo->setStatus($id, 1, $clinicId);

        return ['success' => true, 'errors' => [], 'warnings' => []];
    }

    // ── checkDuplicate (public for AJAX) ──────────────────────────────────────

    public function checkDuplicate(string $generic, string $strength, string $form, int $clinicId, ?int $excludeId = null): bool
    {
        return $this->repo->findDuplicate($generic, $strength, $form, $clinicId, $excludeId) !== null;
    }

    // ── sanitize ──────────────────────────────────────────────────────────────

    private function sanitize(array $data): array
    {
        $strings = ['vGenericName','vBrandName','vManufacturer','vComposition',
                    'vSchedule','vDosageForm','vStrength','vPackSize','vHsnCode','vDrugLicenceNo'];
        foreach ($strings as $f) {
            $data[$f] = isset($data[$f]) ? trim((string) $data[$f]) : '';
        }

        // Barcode / GTIN — optional; store null when blank so the unique
        // index (nClinicId, vBarcode) doesn't collide across drugs that
        // haven't been barcoded yet.
        $barcode = isset($data['vBarcode']) ? trim((string) $data['vBarcode']) : '';
        $data['vBarcode']     = $barcode !== '' ? $barcode : null;
        $btype                = isset($data['vBarcodeType']) ? trim((string) $data['vBarcodeType']) : '';
        $allowedTypes         = ['EAN13','UPC','CODE128','GS1_DATAMATRIX','QR','OTHER'];
        $data['vBarcodeType'] = in_array($btype, $allowedTypes, true) ? $btype : null;

        // Money / decimal fields
        foreach (['nMRP','nPurchaseRate','nSellingPrice','nGstPct'] as $f) {
            $data[$f] = isset($data[$f]) ? (float) $data[$f] : 0.00;
        }

        // Reorder Level — whole-number unit count, clamp to >= 1
        $data['nReorderLevel'] = isset($data['nReorderLevel'])
            ? max(1, (int) $data['nReorderLevel'])
            : 10;

        // Flags — cast to int, clamp to 0 or 1
        foreach (['nIsNarcotic','nColdChain','nDpcoControlled'] as $f) {
            $data[$f] = isset($data[$f]) ? min(1, max(0, (int) $data[$f])) : 0;
        }

        $data['dMfgDate'] = !empty($data['dMfgDate']) ? $data['dMfgDate'] : null;

        return $data;
    }

    // ── validate ──────────────────────────────────────────────────────────────

    private function validate(array $data): array
    {
        $errors = [];

        if (empty($data['vGenericName'])) $errors[] = 'Generic Name is required.';
        if (empty($data['vDosageForm']))  $errors[] = 'Dosage Form is required.';
        if (empty($data['vStrength']))    $errors[] = 'Strength is required.';
        if (empty($data['vSchedule']))    $errors[] = 'Schedule is required.';

        if (in_array($data['vSchedule'], self::LICENCE_REQUIRED, true) && empty($data['vDrugLicenceNo'])) {
            $errors[] = 'Drug Licence Number is mandatory for Schedule ' . $data['vSchedule'] . '.';
        }

        if ((float) $data['nMRP'] <= 0) {
            $errors[] = 'MRP must be greater than zero.';
        }

        if ((int) $data['nReorderLevel'] < 1) {
            $errors[] = 'Reorder Level must be a positive whole number.';
        }

        if (!in_array((int) $data['nGstPct'], self::VALID_GST, true)) {
            $errors[] = 'GST % must be one of: 0, 5, 12, 18.';
        }

        if (empty($data['vHsnCode'])) {
            $errors[] = 'HSN Code is required.';
        } elseif (!preg_match('/^\d{8}$/', $data['vHsnCode'])) {
            $errors[] = 'HSN Code must be exactly 8 numeric digits.';
        }

        return $errors;
    }
}
