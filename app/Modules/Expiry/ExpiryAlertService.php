<?php
// app/Modules/Expiry/ExpiryAlertService.php
declare(strict_types=1);

namespace App\Modules\Expiry;

use PDO;

class ExpiryAlertService
{
    private PDO               $pdo;
    private ExpiryRepository  $repo;

    public function __construct(PDO $pdo, int $clinicId)
    {
        $this->pdo  = $pdo;
        $this->repo = new ExpiryRepository($pdo, $clinicId);
    }

    // ── Called by BillingService before every invoice line ────────────────────
    // NON-NEGOTIABLE: never bypass, never cache, no role can override

    public function isExpired(int $batchId, int $clinicId): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT dExpiryDate FROM tbl_batches
             WHERE nId = ? AND nClinicId = ? LIMIT 1'
        );
        $stmt->execute([$batchId, $clinicId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return true; // batch not found → treat as expired (safe default)
        }
        return $row['dExpiryDate'] < date('Y-m-d');
    }

    // ── Near-expiry list (used by views + PM-10 Reports) ─────────────────────

    public function getNearExpiry(int $clinicId, int $days = 90, string $search = ''): array
    {
        return $this->repo->getNearExpiry($days, $search);
    }

    public function getNearExpiryRange(int $clinicId, int $fromDays, int $toDays, string $search = ''): array
    {
        return $this->repo->getNearExpiryRange($fromDays, $toDays, $search);
    }

    // ── Expired with remaining stock — disposal queue ─────────────────────────

    public function getExpiredWithStock(int $clinicId, string $search = ''): array
    {
        return $this->repo->getExpiredWithStock($search);
    }

    // ── Dashboard summary counts (used by KPI cards) ──────────────────────────

    public function getDashboardSummary(int $clinicId): array
    {
        return $this->repo->getDashboardSummary();
    }

    // ── Count-only for dashboard widgets (legacy — kept for compatibility) ─────

    public function getCounts(int $clinicId, int $nearDays = 30): array
    {
        $summary = $this->repo->getDashboardSummary();
        return [
            'near_expiry' => $summary['expiring_30d'],
            'expired'     => $summary['expired_with_stock'],
        ];
    }

    // ── Quarantine a batch (sets nStatus = 2, no stock change) ───────────────

    public function quarantineBatch(int $batchId, int $clinicId): array
    {
        $batch = $this->repo->findBatchById($batchId);
        if (!$batch) {
            return ['success' => false, 'message' => 'Batch not found.'];
        }
        if ((int) $batch['nStatus'] === 2) {
            return ['success' => false, 'message' => 'Batch is already quarantined.'];
        }

        $this->repo->quarantineBatch($batchId);

        return ['success' => true, 'message' => 'Batch quarantined. Stock held pending inspection.'];
    }

    // ── Disposal action (write-off / supplier return) — atomic transaction ────

    public function postDisposalAction(array $input, int $clinicId, int $userId): array
    {
        $batchId    = (int)    ($input['nBatchId']       ?? 0);
        $drugId     = (int)    ($input['nDrugId']        ?? 0);
        $actionType = (string) ($input['vActionType']    ?? '');
        $qty        = (float)  ($input['nQtyActioned']   ?? 0);
        $method     = (string) ($input['vDisposalMethod']?? '');
        $notes      = (string) ($input['vNotes']         ?? '');

        // ── Validate inputs ───────────────────────────────────────────────────
        $errors = [];

        if ($batchId <= 0)  $errors[] = 'Batch ID is required.';
        if ($drugId  <= 0)  $errors[] = 'Drug ID is required.';
        if ($qty     <= 0)  $errors[] = 'Quantity must be greater than zero.';

        $validTypes = ['write_off', 'supplier_return', 'quarantine'];
        if (!in_array($actionType, $validTypes, true)) {
            $errors[] = 'Invalid action type.';
        }

        if (!empty($errors)) {
            return ['success' => false, 'errors' => $errors];
        }

        $batch = $this->repo->findBatchById($batchId);
        if (!$batch) {
            return ['success' => false, 'errors' => ['Batch not found.']];
        }

        if ($qty > (float) $batch['nQtyAvailable']) {
            return ['success' => false, 'errors' => [
                'Quantity to action (' . $qty . ') exceeds available stock (' . $batch['nQtyAvailable'] . ').'
            ]];
        }

        // Cold-chain: notes mandatory
        if ((int) $batch['nColdChain'] === 1 && $notes === '') {
            return ['success' => false, 'errors' => [
                'Temperature log note is mandatory for cold-chain disposal. Please fill in Notes.'
            ]];
        }

        // Quarantine — no stock change, handled separately
        if ($actionType === 'quarantine') {
            return $this->quarantineBatch($batchId, $clinicId);
        }

        // Narcotics: disposal always needs approval
        $isNarcotic  = (int) ($batch['nIsNarcotic'] ?? 0) === 1;
        $adjStatus   = ($isNarcotic && $actionType === 'write_off') ? 'pending' : 'approved';

        // ── Atomic transaction ────────────────────────────────────────────────
        $this->pdo->beginTransaction();

        try {
            // 1. Insert tbl_stock_adjustments
            $adjId = $this->repo->insertAdjustment([
                'nBatchId'    => $batchId,
                'nDrugId'     => $drugId,
                'nQtyActioned'=> $qty,
                'vReason'     => $this->buildReason($actionType, $method, $notes),
                'vStatus'     => $adjStatus,
                'nCreatedBy'  => $userId,
            ]);

            // 2. Decrement tbl_batches
            $this->repo->decrementBatchQty($batchId, $qty);
            $qtyAfter = round((float) $batch['nQtyAvailable'] - $qty, 2);

            // 3. Insert tbl_stock_ledger
            $this->repo->insertLedger([
                'nBatchId'     => $batchId,
                'nDrugId'      => $drugId,
                'nQtyActioned' => $qty,
                'nQtyAfter'    => $qtyAfter,
                'nAdjustmentId'=> $adjId,
                'vNotes'       => $notes ?: null,
                'nCreatedBy'   => $userId,
            ]);

            // 4. Archive batch if fully disposed
            if ($qtyAfter <= 0) {
                $this->repo->archiveBatch($batchId);
            }

            // 5. Insert expiry action log (Phase 2 — skip if table not created yet)
            $actionId = 0;
            try {
                $actionId = $this->repo->insertActionLog([
                    'nBatchId'       => $batchId,
                    'nDrugId'        => $drugId,
                    'vActionType'    => $actionType,
                    'nQtyActioned'   => $qty,
                    'vDisposalMethod'=> $method ?: null,
                    'vNotes'         => $notes  ?: null,
                    'nAdjustmentId'  => $adjId,
                    'nCreatedBy'     => $userId,
                ]);
            } catch (\Throwable $e) {
                // tbl_expiry_action_log not yet created — disposal still succeeds
            }

            $this->pdo->commit();

        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            return ['success' => false, 'errors' => ['Disposal failed: ' . $e->getMessage()]];
        }

        $message = $adjStatus === 'pending'
            ? 'Narcotic disposal submitted — pending pharmacyAdmin approval.'
            : 'Disposal recorded. Stock decremented.';

        return [
            'success'   => true,
            'message'   => $message,
            'nActionId' => $actionId,
            'nAdjId'    => $adjId,
            'pending'   => ($adjStatus === 'pending'),
        ];
    }

    // ── Nightly cron scan ─────────────────────────────────────────────────────

    public function runNightlyScan(int $clinicId): array
    {
        $batches = $this->repo->getBatchesForCronScan();

        $counts = [
            'expired'  => 0,
            'red'      => 0,   // ≤ 30 days
            'orange'   => 0,   // 31–60 days
            'yellow'   => 0,   // 61–90 days
            'narcotic_expired' => 0,
        ];

        $needsDisposal   = [];
        $redAlerts       = [];
        $narcoticExpired = [];

        foreach ($batches as $b) {
            $days        = (int) $b['nDaysLeft'];
            $isNarcotic  = (int) ($b['nIsNarcotic'] ?? 0) === 1;
            $qty         = (float) $b['nQtyAvailable'];

            if ($days < 0) {
                // EXPIRED
                $counts['expired']++;
                if ($qty > 0) {
                    $needsDisposal[] = $b;
                }
                if ($isNarcotic && $qty > 0) {
                    $counts['narcotic_expired']++;
                    $narcoticExpired[] = $b;
                }
            } elseif ($days <= 30) {
                $counts['red']++;
                $redAlerts[] = $b;
            } elseif ($days <= 60) {
                $counts['orange']++;
            } elseif ($days <= 90) {
                $counts['yellow']++;
            }
        }

        // Push dashboard alerts for RED tier (≤ 30 days)
        foreach ($redAlerts as $b) {
            $this->pushDashboardAlert($clinicId, 'near_expiry_30d', $b);
        }

        // Push critical alerts for EXPIRED with stock
        foreach ($needsDisposal as $b) {
            $this->pushDashboardAlert($clinicId, 'expired_with_stock', $b);
        }

        // Push compliance notifications for narcotic expired batches
        foreach ($narcoticExpired as $b) {
            $this->pushNarcoticAlert($clinicId, $b);
        }

        // Write summary to application log
        error_log(sprintf(
            '[ExpiryAlertService] clinic=%d run=%s expired=%d red=%d orange=%d yellow=%d narcotic_expired=%d',
            $clinicId,
            date('Y-m-d H:i:s'),
            $counts['expired'],
            $counts['red'],
            $counts['orange'],
            $counts['yellow'],
            $counts['narcotic_expired']
        ));

        return [
            'processed'    => count($batches),
            'alerts_sent'  => count($redAlerts) + count($needsDisposal),
            'counts'       => $counts,
            'needs_disposal' => $needsDisposal,
        ];
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function buildReason(string $actionType, string $method, string $notes): string
    {
        $parts = [];
        $typeLabel = match ($actionType) {
            'write_off'       => 'Write-off',
            'supplier_return' => 'Return to Supplier',
            'quarantine'      => 'Quarantine',
            default           => ucfirst($actionType),
        };
        $parts[] = $typeLabel;
        if ($method !== '') $parts[] = $method;
        if ($notes  !== '') $parts[] = $notes;
        return implode(' — ', $parts);
    }

    private function pushDashboardAlert(int $clinicId, string $type, array $batch): void
    {
        // Dashboard alert insert — extend with your notification table if available
        // For now writes to error_log so cron failures are traceable
        error_log(sprintf(
            '[ExpiryAlert] clinic=%d type=%s batch=%s drug=%s dExpiry=%s qty=%.2f',
            $clinicId, $type,
            $batch['vBatchNo'],
            $batch['vBrandName'] ?? $batch['vGenericName'],
            $batch['dExpiryDate'],
            $batch['nQtyAvailable']
        ));
    }

    private function pushNarcoticAlert(int $clinicId, array $batch): void
    {
        error_log(sprintf(
            '[ExpiryAlert][NARCOTIC] clinic=%d batch=%s drug=%s expired=%s qty=%.2f — compliance notification required',
            $clinicId,
            $batch['vBatchNo'],
            $batch['vBrandName'] ?? $batch['vGenericName'],
            $batch['dExpiryDate'],
            $batch['nQtyAvailable']
        ));
    }
}