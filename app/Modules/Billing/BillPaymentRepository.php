<?php
// app/Modules/Billing/BillPaymentRepository.php
declare(strict_types=1);
namespace App\Modules\Billing;
use App\Core\Repository;

/**
 * Exact columns from SHOW COLUMNS FROM tbl_bill_payments:
 *   nId               bigint PK auto_increment
 *   nTenantId         int    NOT NULL
 *   nBillId           bigint NOT NULL
 *   nPaymentMode      enum('CASH','CARD','UPI','NEFT','CHEQUE','WALLET'...) default CASH
 *   nAmountPaid       decimal(12,2)
 *   vReferenceNumber  varchar(100) nullable
 *   nCollectedByUser  int NOT NULL
 *   vNotes            varchar(255) nullable
 *   nStatus           tinyint default 1
 *   dCreatedAt        timestamp  default current_timestamp
 *   dUpdatedAt        timestamp  on update current_timestamp
 */
class BillPaymentRepository extends Repository
{
    public const PAYMENT_MODES = ['CASH','CARD','UPI','NEFT','CHEQUE','WALLET'];

    public function create(array $data): int
    {
        return $this->insert(
            "INSERT INTO tbl_bill_payments
                (nTenantId, nBillId, nPaymentMode, nAmountPaid,
                 vReferenceNumber, nCollectedByUser, vNotes, nStatus)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)",
            [
                $this->tenantId,
                (int)    ($data['nBillId']          ?? 0),
                strtoupper((string)($data['nPaymentMode'] ?? 'CASH')),
                (float)  ($data['nAmountPaid']       ?? 0),
                          ($data['vReferenceNumber'] ?? null),
                (int)    ($data['nCollectedByUser']  ?? 0),
                          ($data['vNotes']           ?? null),
            ]
        );
    }

    public function getTotalPaid(int $billId): float
    {
        $rows = $this->fetchAll(
            "SELECT COALESCE(SUM(nAmountPaid), 0) AS total
             FROM   tbl_bill_payments
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus = 1",
            [$billId, $this->tenantId]
        );
        return (float)($rows[0]['total'] ?? 0.0);
    }

    public function getByBillId(int $billId): array
    {
        return $this->fetchAll(
            "SELECT nId, nBillId, nPaymentMode, nAmountPaid,
                    vReferenceNumber, nCollectedByUser, vNotes, dCreatedAt
             FROM   tbl_bill_payments
             WHERE  nBillId = ? AND nTenantId = ? AND nStatus = 1
             ORDER  BY dCreatedAt ASC",
            [$billId, $this->tenantId]
        );
    }
}
