<?php
namespace App\Services;

use App\Support\Database;
use Exception;
use PDO;

class UtangService
{
    private AuditService $auditService;
    private DebtorService $debtorService;

    public function __construct()
    {
        $this->auditService = new AuditService();
        $this->debtorService = new DebtorService();
    }

    /** Pass a limit to load a single page; without one, every match is returned. */
    public function listRecords(array $filters, ?int $limit = null, int $offset = 0): array
    {
        [$where, $params] = $this->buildRecordFilters($filters);

        // Pick the ids first so the per-invoice sums run only for the rows shown.
        $limitSql = $limit !== null ? "LIMIT {$limit} OFFSET {$offset}" : '';

        $sql = "SELECT s.*,
                       d.name AS debtor_name,
                       d.phone AS debtor_phone,
                       u.full_name as cashier_name,
                       COALESCE((SELECT SUM(amount_paid) FROM utang_payments WHERE sale_id = s.id), 0) as paid_amount,
                       (s.total_amount - COALESCE((SELECT SUM(amount_paid) FROM utang_payments WHERE sale_id = s.id), 0)) as balance_remaining,
                       (SELECT GROUP_CONCAT(CONCAT(rv.name, ' (', CAST(v.quantity AS UNSIGNED), ')') SEPARATOR ', ')
                        FROM sale_items v JOIN rice_variants rv ON v.rice_variant_id = rv.id
                        WHERE v.sale_id = s.id) as variants_summary
                FROM (
                    SELECT s.id FROM sales s
                    {$where}
                    ORDER BY s.created_at DESC, s.id DESC
                    {$limitSql}
                ) picked
                JOIN sales s ON s.id = picked.id
                LEFT JOIN debtors d ON s.debtor_id = d.id
                LEFT JOIN users u ON s.recorded_by = u.id
                ORDER BY s.created_at DESC, s.id DESC";

        $stmt = Database::getInstance()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countRecords(array $filters): int
    {
        [$where, $params] = $this->buildRecordFilters($filters);

        $stmt = Database::getInstance()->prepare("SELECT COUNT(*) FROM sales s {$where}");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    private function buildRecordFilters(array $filters): array
    {
        $params = [];
        $sql = "WHERE s.status != 'cancelled'
                  AND EXISTS (SELECT 1 FROM sale_items i WHERE i.sale_id = s.id AND i.remark = 'utang')";

        if (!empty($filters['status']) && in_array($filters['status'], ['outstanding', 'paid'], true)) {
            $sql .= " AND s.payment_status = ?";
            $params[] = $filters['status'];
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (s.customer_name LIKE ? OR s.transaction_no LIKE ? OR s.control_number LIKE ?)";
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
        }

        return [$sql, $params];
    }

    public function addPayment(int $saleId, float $amount, int $userId, string $paymentMethod = 'Cash', string $referenceNote = ''): array
    {
        $pdo = Database::getInstance();
        $pdo->beginTransaction();

        try {
            $newBalance = $this->debtorService->applyPaymentToSale(
                $saleId,
                null,
                $amount,
                date('Y-m-d'),
                $paymentMethod,
                $referenceNote,
                null,
                $userId
            );

            $this->auditService->log($userId, 'utang.payment', 'sales', 'sale', $saleId, null, [
                'amount'         => $amount,
                'payment_method' => $paymentMethod,
            ]);
            $pdo->commit();

            return ['success' => true, 'new_balance' => $newBalance];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
