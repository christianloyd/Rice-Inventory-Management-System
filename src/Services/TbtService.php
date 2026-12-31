<?php
namespace App\Services;

use App\Support\Database;
use Exception;

class TbtService
{
    private AuditService $auditService;
    private TbtLedgerService $tbtLedgerService;

    public function __construct()
    {
        $this->auditService = new AuditService();
        $this->tbtLedgerService = new TbtLedgerService();
    }

    /** Pass a limit to load a single page; without one, every match is returned. */
    public function listRecords(array $filters, ?int $limit = null, int $offset = 0): array
    {
        [$where, $params] = $this->buildRecordFilters($filters);

        $sql = "SELECT t.*,
                       tc.name AS canonical_customer_name,
                       tc.phone AS canonical_phone,
                       ti.quantity, ti.subtotal, ti.remark as sale_remark,
                       t.quantity_reserved, t.quantity_released,
                       (t.quantity_reserved - t.quantity_released) as quantity_still_pending,
                       rv.name as variant_name, rv.unit as variant_unit,
                       tr.transaction_no, tr.control_number, tr.sale_date, tr.created_at as sale_created_at,
                       DATEDIFF(NOW(), t.recorded_at) as days_pending
                FROM tbt_records t
                LEFT JOIN tbt_customers tc ON t.tbt_customer_id = tc.id
                JOIN sale_items ti ON t.sale_item_id = ti.id
                JOIN sales tr ON ti.sale_id = tr.id
                JOIN rice_variants rv ON ti.rice_variant_id = rv.id
                {$where}
                ORDER BY t.recorded_at DESC, t.id DESC";

        if ($limit !== null) {
            $sql .= " LIMIT {$limit} OFFSET {$offset}";
        }

        $stmt = Database::getInstance()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countRecords(array $filters): int
    {
        [$where, $params] = $this->buildRecordFilters($filters);

        $stmt = Database::getInstance()->prepare("SELECT COUNT(*) 
                FROM tbt_records t
                LEFT JOIN tbt_customers tc ON t.tbt_customer_id = tc.id
                JOIN sale_items ti ON t.sale_item_id = ti.id
                JOIN sales tr ON ti.sale_id = tr.id {$where}");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    private function buildRecordFilters(array $filters): array
    {
        $params = [];
        $sql = "WHERE tr.status != 'cancelled' AND t.status != 'cancelled'";

        if (!empty($filters['status'])) {
            if ($filters['status'] === 'pending_pickup') {
                $sql .= " AND t.status = 'pending_pickup'";
            } elseif ($filters['status'] === 'released') {
                $sql .= " AND t.status = 'released'";
            }
        }

        if (!empty($filters['search'])) {
            $sql .= " AND (t.customer_name LIKE ? OR tc.name LIKE ? OR tr.transaction_no LIKE ? OR tr.control_number LIKE ?)";
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
            $params[] = "%{$filters['search']}%";
        }

        return [$sql, $params];
    }

    /**
     * Release items for a TBT record and log to tbt_releases synced with TbtLedgerService.
     */
    public function release(int $tbtRecordId, int $userId, float $quantityToRelease = 0): array
    {
        $pdo = Database::getInstance();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM tbt_records WHERE id = ? AND status = 'pending_pickup' FOR UPDATE"
            );
            $stmt->execute([$tbtRecordId]);
            $record = $stmt->fetch();

            if (!$record) {
                throw new Exception('Record already released or not found.');
            }

            $remaining = round((float) $record['quantity_reserved'] - (float) $record['quantity_released'], 4);
            if ($remaining <= 0) {
                throw new Exception('No remaining quantity to release.');
            }

            if ($quantityToRelease <= 0 || $quantityToRelease >= $remaining) {
                $toRelease = $remaining;
                $newReleased = (float) $record['quantity_reserved'];
                $newStatus = 'released';
            } else {
                $toRelease = $quantityToRelease;
                $newReleased = round((float) $record['quantity_released'] + $toRelease, 4);
                $newStatus = 'pending_pickup';
            }

            $now = date('Y-m-d H:i:s');
            $today = date('Y-m-d');
            $pdo->prepare(
                "UPDATE tbt_records
                 SET quantity_released = ?, status = ?, released_by = ?, released_at = ?
                 WHERE id = ?"
            )->execute([$newReleased, $newStatus, $userId, $now, $tbtRecordId]);

            $this->auditService->log(
                $userId,
                'tbt.released',
                'tbt_records',
                'tbt_record',
                $tbtRecordId,
                null,
                ['quantity_released' => $toRelease, 'status' => $newStatus]
            );

            $pdo->prepare(
                "INSERT INTO tbt_releases (tbt_record_id, tbt_customer_id, quantity, released_at, release_date, released_by)
                 VALUES (?, ?, ?, ?, ?, ?)"
            )->execute([
                $tbtRecordId,
                !empty($record['tbt_customer_id']) ? (int) $record['tbt_customer_id'] : null,
                $toRelease,
                $now,
                $today,
                $userId,
            ]);

            $pdo->commit();

            return [
                'released_at'        => $now,
                'quantity_released'  => $toRelease,
                'quantity_remaining' => round($remaining - $toRelease, 4),
                'status'             => $newStatus,
            ];
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
