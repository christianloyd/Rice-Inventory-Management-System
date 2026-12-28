<?php

namespace App\Services;

use App\Support\Database;
use Exception;
use PDO;

class TbtLedgerService
{
    private PDO $pdo;
    private AuditService $auditService;
    private static bool $schemaEnsured = false;

    public function __construct()
    {
        $this->pdo = Database::getInstance();
        $this->auditService = new AuditService();
        $this->ensureSchema();
    }

    public static function normalizeName(?string $name): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim((string) $name));
        return mb_strtolower((string) $clean, 'UTF-8');
    }

    public static function cleanDisplayName(?string $name): string
    {
        $clean = (string) preg_replace('/\s+/u', ' ', trim((string) $name));
        return $clean !== '' ? $clean : 'Walk-in Customer';
    }

    /**
     * Non-destructively ensures TBT ledger tables/columns exist and runs one-time backfill.
     */
    public function ensureSchema(): void
    {
        if (self::$schemaEnsured) {
            return;
        }

        try {
            $chk = $this->pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'tbt_ledger_schema_v1' LIMIT 1");
            $chk->execute();
            if ($chk->fetchColumn() === '1') {
                self::$schemaEnsured = true;
                return;
            }
        } catch (\Throwable $e) {
            // Proceed
        }

        if ($this->pdo->inTransaction()) {
            return;
        }

        // 1. Unique TBT customers master table
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tbt_customers (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                normalized_name VARCHAR(150) NOT NULL UNIQUE,
                phone VARCHAR(40) NULL DEFAULT NULL,
                notes VARCHAR(255) NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_tbtc_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 2. Manual carry-over TBT reservations & adjustments (no duplicate warehouse stock deduction)
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tbt_manual_entries (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                tbt_customer_id BIGINT UNSIGNED NOT NULL,
                entry_type ENUM('carryover','add_adj','deduct_adj') NOT NULL DEFAULT 'carryover',
                invoice_no VARCHAR(40) NULL DEFAULT NULL,
                variant_label VARCHAR(150) NOT NULL DEFAULT 'Carry-over Rice',
                entry_date DATE NOT NULL,
                quantity DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                notes VARCHAR(255) NULL DEFAULT NULL,
                recorded_by BIGINT UNSIGNED NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_tme_customer (tbt_customer_id),
                CONSTRAINT fk_tme_customer FOREIGN KEY (tbt_customer_id) REFERENCES tbt_customers(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 3. Ensure tbt_releases table exists and enhance columns
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS tbt_releases (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                tbt_record_id BIGINT UNSIGNED NULL DEFAULT NULL,
                quantity DECIMAL(10,2) NOT NULL,
                released_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                released_by BIGINT UNSIGNED NULL DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        if (!$this->columnExists('tbt_records', 'tbt_customer_id')) {
            $this->pdo->exec("ALTER TABLE tbt_records ADD COLUMN tbt_customer_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD KEY idx_tbt_cust (tbt_customer_id)");
        }

        if (!$this->isColumnNullable('tbt_releases', 'tbt_record_id')) {
            try {
                $this->pdo->exec("ALTER TABLE tbt_releases MODIFY COLUMN tbt_record_id BIGINT UNSIGNED NULL DEFAULT NULL");
            } catch (\Throwable $e) {
                try {
                    $this->pdo->exec("ALTER TABLE tbt_releases DROP FOREIGN KEY tbt_releases_ibfk_1");
                    $this->pdo->exec("ALTER TABLE tbt_releases MODIFY COLUMN tbt_record_id BIGINT UNSIGNED NULL DEFAULT NULL");
                    $this->pdo->exec("ALTER TABLE tbt_releases ADD CONSTRAINT tbt_releases_ibfk_1 FOREIGN KEY (tbt_record_id) REFERENCES tbt_records(id) ON DELETE CASCADE");
                } catch (\Throwable $inner) {
                }
            }
        }

        if (!$this->columnExists('tbt_releases', 'tbt_customer_id')) {
            $this->pdo->exec("ALTER TABLE tbt_releases ADD COLUMN tbt_customer_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD KEY idx_tbtr_cust (tbt_customer_id)");
        }
        if (!$this->columnExists('tbt_releases', 'manual_entry_id')) {
            $this->pdo->exec("ALTER TABLE tbt_releases ADD COLUMN manual_entry_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD KEY idx_tbtr_manual (manual_entry_id)");
        }
        if (!$this->columnExists('tbt_releases', 'release_date')) {
            $this->pdo->exec("ALTER TABLE tbt_releases ADD COLUMN release_date DATE NULL DEFAULT NULL");
        }
        if (!$this->columnExists('tbt_releases', 'receiver_note')) {
            $this->pdo->exec("ALTER TABLE tbt_releases ADD COLUMN receiver_note VARCHAR(255) NULL DEFAULT NULL");
        }

        self::$schemaEnsured = true;

        $this->backfillIfNeeded();

        $this->pdo->exec("
            INSERT INTO settings (setting_key, setting_value)
            VALUES ('tbt_ledger_schema_v1', '1')
            ON DUPLICATE KEY UPDATE setting_value = '1'
        ");
    }

    private function columnExists(string $table, string $column): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
        ");
        $stmt->execute([$table, $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function isColumnNullable(string $table, string $column): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
        ");
        $stmt->execute([$table, $column]);
        return strtoupper((string) $stmt->fetchColumn()) === 'YES';
    }

    private function backfillIfNeeded(): void
    {
        $chk = $this->pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'tbt_ledger_backfill_v1' LIMIT 1");
        $chk->execute();
        if ($chk->fetchColumn() === '1') {
            return;
        }

        // 1. Deduplicate and link all existing tbt_records
        $records = $this->pdo->query("
            SELECT id, customer_name, contact_number, quantity_reserved, quantity_released, status, recorded_at, released_at, released_by
            FROM tbt_records
            WHERE tbt_customer_id IS NULL
            ORDER BY id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $updRec = $this->pdo->prepare("UPDATE tbt_records SET tbt_customer_id = ?, customer_name = ? WHERE id = ?");

        foreach ($records as $rec) {
            $rawName = self::cleanDisplayName($rec['customer_name'] ?? 'Walk-in Customer');
            $phone = !empty($rec['contact_number']) ? trim((string) $rec['contact_number']) : null;

            // If debtor table already has a phone for this normalized name, enrich it
            if (!$phone && $this->tableExists('debtors')) {
                $dStmt = $this->pdo->prepare("SELECT phone FROM debtors WHERE normalized_name = ? AND phone IS NOT NULL AND phone != '' LIMIT 1");
                $dStmt->execute([self::normalizeName($rawName)]);
                $dPhone = $dStmt->fetchColumn();
                if ($dPhone) {
                    $phone = (string) $dPhone;
                }
            }

            $cust = $this->resolveOrCreateRow($rawName, $phone);
            if ($cust) {
                $updRec->execute([$cust['id'], $cust['name'], $rec['id']]);
            }
        }

        // 2. Backfill tbt_customer_id & release_date on existing tbt_releases
        $this->pdo->exec("
            UPDATE tbt_releases tr
            JOIN tbt_records t ON tr.tbt_record_id = t.id
            SET tr.tbt_customer_id = COALESCE(tr.tbt_customer_id, t.tbt_customer_id),
                tr.release_date = COALESCE(tr.release_date, DATE(tr.released_at))
            WHERE tr.tbt_customer_id IS NULL OR tr.release_date IS NULL
        ");

        // 3. Reconcile any historical tbt_records where quantity_released > SUM(tbt_releases.quantity)
        $mismatchRows = $this->pdo->query("
            SELECT
                t.id,
                t.tbt_customer_id,
                t.quantity_released,
                t.released_at,
                t.recorded_at,
                t.released_by,
                COALESCE((SELECT SUM(tr.quantity) FROM tbt_releases tr WHERE tr.tbt_record_id = t.id), 0) AS logged_released
            FROM tbt_records t
            WHERE t.status != 'cancelled'
              AND t.quantity_released > 0
        ")->fetchAll(PDO::FETCH_ASSOC);

        $insRel = $this->pdo->prepare("
            INSERT INTO tbt_releases (tbt_record_id, tbt_customer_id, quantity, released_at, release_date, released_by, receiver_note)
            VALUES (?, ?, ?, ?, DATE(?), ?, 'Recorded release')
        ");

        foreach ($mismatchRows as $mr) {
            $diff = round((float) $mr['quantity_released'] - (float) $mr['logged_released'], 2);
            if ($diff > 0.009) {
                $relAt = !empty($mr['released_at']) ? $mr['released_at'] : $mr['recorded_at'];
                $relBy = !empty($mr['released_by']) ? (int) $mr['released_by'] : 1;
                $insRel->execute([
                    $mr['id'],
                    $mr['tbt_customer_id'],
                    $diff,
                    $relAt,
                    $relAt,
                    $relBy,
                ]);
            }
        }

        $this->pdo->exec("
            INSERT INTO settings (setting_key, setting_value)
            VALUES ('tbt_ledger_backfill_v1', '1')
            ON DUPLICATE KEY UPDATE setting_value = '1'
        ");
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
        ");
        $stmt->execute([$table]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Resolve an existing TBT customer by normalized_name or create one atomically.
     */
    public function resolveOrCreateRow(string $name, ?string $phone = null, ?string $notes = null): ?array
    {
        $displayName = self::cleanDisplayName($name);
        $normalized = self::normalizeName($displayName);
        if ($normalized === '') {
            return null;
        }

        $cleanPhone = $phone !== null && trim($phone) !== '' ? trim($phone) : null;
        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        $stmt = $this->pdo->prepare("SELECT * FROM tbt_customers WHERE normalized_name = ? LIMIT 1");
        $stmt->execute([$normalized]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            if ($cleanPhone !== null && empty($existing['phone'])) {
                $this->pdo->prepare("UPDATE tbt_customers SET phone = ? WHERE id = ?")->execute([$cleanPhone, $existing['id']]);
                $existing['phone'] = $cleanPhone;
            }
            return $existing;
        }

        $ins = $this->pdo->prepare("
            INSERT INTO tbt_customers (name, normalized_name, phone, notes)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)
        ");
        $ins->execute([$displayName, $normalized, $cleanPhone, $cleanNotes]);
        $id = (int) $this->pdo->lastInsertId();

        $fetch = $this->pdo->prepare("SELECT * FROM tbt_customers WHERE id = ? LIMIT 1");
        $fetch->execute([$id]);
        return $fetch->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM tbt_customers WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * List unique TBT customers with aggregated Reserved, Released, and Pending sack counts.
     * Filters: status ('pending' | 'released' | 'all'), search (string)
     */
    public function listCustomers(array $filters = []): array
    {
        $statusFilter = $filters['status'] ?? 'pending';
        $search = trim((string) ($filters['search'] ?? ''));

        $params = [];
        $whereSql = 'WHERE 1=1';
        if ($search !== '') {
            $whereSql .= ' AND (c.name LIKE ? OR c.phone LIKE ?)';
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }

        $sql = "
            SELECT
                c.id,
                c.name,
                c.phone,
                c.notes,
                c.created_at,
                COALESCE(r_agg.pos_reserved, 0) + COALESCE(m_agg.man_reserved, 0) AS total_reserved,
                COALESCE(r_agg.pos_released, 0) + COALESCE(m_agg.man_released, 0) + COALESCE(m_agg.deduct_adj, 0) AS total_released,
                COALESCE(r_agg.pending_items_count, 0) + COALESCE(m_agg.pending_manual_count, 0) AS pending_items_count,
                GREATEST(
                    COALESCE(r_agg.last_rec_at, '1970-01-01'),
                    COALESCE(m_agg.last_man_at, '1970-01-01'),
                    COALESCE(rel_agg.last_rel_at, '1970-01-01'),
                    c.created_at
                ) AS last_activity
            FROM tbt_customers c
            LEFT JOIN (
                SELECT
                    t.tbt_customer_id,
                    SUM(CASE WHEN t.quantity_reserved > 0 THEN t.quantity_reserved ELSE si.quantity END) AS pos_reserved,
                    SUM(t.quantity_released) AS pos_released,
                    SUM(CASE WHEN t.status = 'pending_pickup' AND ((CASE WHEN t.quantity_reserved > 0 THEN t.quantity_reserved ELSE si.quantity END) - t.quantity_released) > 0.009 THEN 1 ELSE 0 END) AS pending_items_count,
                    MAX(t.recorded_at) AS last_rec_at
                FROM tbt_records t
                JOIN sale_items si ON t.sale_item_id = si.id
                JOIN sales s ON si.sale_id = s.id
                WHERE t.tbt_customer_id IS NOT NULL
                  AND t.status != 'cancelled'
                  AND s.status != 'cancelled'
                GROUP BY t.tbt_customer_id
            ) r_agg ON r_agg.tbt_customer_id = c.id
            LEFT JOIN (
                SELECT
                    mt.tbt_customer_id,
                    SUM(CASE WHEN mt.entry_type IN ('carryover','add_adj') THEN mt.quantity ELSE 0 END) AS man_reserved,
                    SUM(CASE WHEN mt.entry_type IN ('carryover','add_adj') THEN mt.rel_qty ELSE 0 END) AS man_released,
                    SUM(CASE WHEN mt.entry_type = 'deduct_adj' THEN mt.quantity ELSE 0 END) AS deduct_adj,
                    SUM(CASE WHEN mt.entry_type IN ('carryover','add_adj') AND (mt.quantity - mt.rel_qty) > 0.009 THEN 1 ELSE 0 END) AS pending_manual_count,
                    MAX(mt.created_at) AS last_man_at
                FROM (
                    SELECT
                        m.id,
                        m.tbt_customer_id,
                        m.entry_type,
                        m.quantity,
                        m.created_at,
                        COALESCE((SELECT SUM(tr.quantity) FROM tbt_releases tr WHERE tr.manual_entry_id = m.id), 0) AS rel_qty
                    FROM tbt_manual_entries m
                ) mt
                GROUP BY mt.tbt_customer_id
            ) m_agg ON m_agg.tbt_customer_id = c.id
            LEFT JOIN (
                SELECT tbt_customer_id, MAX(released_at) AS last_rel_at
                FROM tbt_releases
                WHERE tbt_customer_id IS NOT NULL
                GROUP BY tbt_customer_id
            ) rel_agg ON rel_agg.tbt_customer_id = c.id
            {$whereSql}
            ORDER BY (COALESCE(r_agg.pos_reserved, 0) + COALESCE(m_agg.man_reserved, 0) - (COALESCE(r_agg.pos_released, 0) + COALESCE(m_agg.man_released, 0) + COALESCE(m_agg.deduct_adj, 0))) DESC, c.name ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($rows as $r) {
            $reserved = round((float) $r['total_reserved'], 2);
            $released = round((float) $r['total_released'], 2);
            $pending = max(0.0, round($reserved - $released, 2));
            $pendingCount = (int) $r['pending_items_count'];
            if ($pending <= 0.009) {
                $pending = 0.0;
                $pendingCount = 0;
            }

            if ($statusFilter === 'pending' && $pending <= 0) {
                continue;
            }
            if ($statusFilter === 'released' && $pending > 0) {
                continue;
            }

            $r['total_reserved'] = $reserved;
            $r['total_released'] = $released;
            $r['pending_sacks'] = $pending;
            $r['pending_items_count'] = $pendingCount;
            $result[] = $r;
        }

        return $result;
    }

    /**
     * Build full chronological TBT Custody & Pickup Ledger for a single customer.
     */
    public function getCustomerLedger(int $customerId): ?array
    {
        $customer = $this->findById($customerId);
        if (!$customer) {
            return null;
        }

        // 1. Fetch POS/Sale TBT reservations
        $recStmt = $this->pdo->prepare("
            SELECT
                t.id,
                t.status,
                t.recorded_at,
                t.quantity_reserved,
                t.quantity_released,
                si.quantity AS sale_item_qty,
                si.remark AS sale_remark,
                s.id AS sale_id,
                s.transaction_no,
                s.control_number,
                s.sale_date,
                rv.name AS variant_name,
                rv.unit AS variant_unit
            FROM tbt_records t
            JOIN sale_items si ON t.sale_item_id = si.id
            JOIN sales s ON si.sale_id = s.id
            JOIN rice_variants rv ON si.rice_variant_id = rv.id
            WHERE t.tbt_customer_id = ?
              AND t.status != 'cancelled'
              AND s.status != 'cancelled'
            ORDER BY DATE(COALESCE(s.sale_date, t.recorded_at)) ASC, t.id ASC
        ");
        $recStmt->execute([$customerId]);
        $tbtRows = $recStmt->fetchAll(PDO::FETCH_ASSOC);

        // 2. Fetch manual carry-over TBT reservations & adjustments
        $manStmt = $this->pdo->prepare("
            SELECT
                m.*,
                COALESCE((SELECT SUM(tr.quantity) FROM tbt_releases tr WHERE tr.manual_entry_id = m.id), 0) AS released_qty
            FROM tbt_manual_entries m
            WHERE m.tbt_customer_id = ?
            ORDER BY m.entry_date ASC, m.id ASC
        ");
        $manStmt->execute([$customerId]);
        $manualRows = $manStmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Fetch all pickup / release events
        $relStmt = $this->pdo->prepare("
            SELECT
                tr.*,
                s.id AS sale_id,
                s.transaction_no,
                s.control_number,
                s.status AS sale_status,
                t.status AS tbt_status,
                rv.name AS variant_name,
                rv.unit AS variant_unit,
                m.invoice_no AS manual_invoice_no,
                m.variant_label AS manual_variant_label,
                u.full_name AS releaser_name
            FROM tbt_releases tr
            LEFT JOIN tbt_records t ON tr.tbt_record_id = t.id
            LEFT JOIN sale_items si ON t.sale_item_id = si.id
            LEFT JOIN sales s ON si.sale_id = s.id
            LEFT JOIN rice_variants rv ON si.rice_variant_id = rv.id
            LEFT JOIN tbt_manual_entries m ON tr.manual_entry_id = m.id
            LEFT JOIN users u ON tr.released_by = u.id
            WHERE (tr.tbt_customer_id = ? OR t.tbt_customer_id = ? OR m.tbt_customer_id = ?)
              AND (tr.tbt_record_id IS NULL OR (t.status != 'cancelled' AND s.status != 'cancelled'))
            ORDER BY COALESCE(tr.release_date, DATE(tr.released_at)) ASC, tr.id ASC
        ");
        $relStmt->execute([$customerId, $customerId, $customerId]);
        $releaseRows = $relStmt->fetchAll(PDO::FETCH_ASSOC);

        $entries = [];
        $pendingItems = [];
        $totalReserved = 0.0;
        $totalReleased = 0.0;

        foreach ($tbtRows as $r) {
            $reserved = round((float) ($r['quantity_reserved'] > 0 ? $r['quantity_reserved'] : $r['sale_item_qty']), 2);
            $released = round((float) $r['quantity_released'], 2);
            $left = max(0.0, round($reserved - $released, 2));

            $invNo = DebtorService::formatSaleInvoiceNo($r);
            $variantDisplay = $r['variant_name'] . (!empty($r['variant_unit']) ? ' (' . $r['variant_unit'] . ')' : '');
            $dateStr = !empty($r['sale_date']) ? date('Y-m-d', strtotime($r['sale_date'])) : date('Y-m-d', strtotime($r['recorded_at']));
            $statusLabel = $left <= 0.009 ? 'RELEASED' : ($released > 0.009 ? 'PARTIAL' : 'PENDING');

            $totalReserved += $reserved;

            if ($left > 0.009) {
                $pendingItems[] = [
                    'key'        => 'tbt:' . $r['id'],
                    'type'       => 'tbt',
                    'id'         => (int) $r['id'],
                    'invoice_no' => $invNo,
                    'variant'    => $variantDisplay,
                    'date'       => $dateStr,
                    'remaining'  => $left,
                ];
            }

            $refTag = ($r['sale_remark'] === 'utang') ? 'Utang-linked TBT reservation' : 'POS TBT reservation';

            $entries[] = [
                'row_kind'        => 'reservation',
                'source_type'     => 'sale',
                'sale_id'         => (int) $r['sale_id'],
                'date'            => $dateStr,
                'sort_order'      => 1,
                'sort_ts'         => strtotime($r['recorded_at']) ?: 0,
                'sort_id'         => (int) $r['id'],
                'invoice_no'      => $invNo,
                'variant'         => $variantDisplay,
                'reserved_qty'    => $reserved,
                'released_qty'    => null,
                'status'          => $statusLabel,
                'remaining_left'  => $left,
                'reference'       => $refTag,
                'can_delete'      => false,
                'delete_type'     => null,
                'delete_id'       => null,
            ];
        }

        foreach ($manualRows as $m) {
            $qty = round((float) $m['quantity'], 2);
            $dateStr = $m['entry_date'];

            if ($m['entry_type'] === 'deduct_adj') {
                $totalReleased += $qty;
                $entries[] = [
                    'row_kind'        => 'release',
                    'source_type'     => 'manual_deduct',
                    'sale_id'         => null,
                    'date'            => $dateStr,
                    'sort_order'      => 2,
                    'sort_ts'         => strtotime($m['created_at']) ?: 0,
                    'sort_id'         => (int) $m['id'],
                    'invoice_no'      => $m['invoice_no'] ?: '',
                    'variant'         => $m['variant_label'],
                    'reserved_qty'    => null,
                    'released_qty'    => $qty,
                    'status'          => null,
                    'remaining_left'  => null,
                    'reference'       => 'Adjustment' . (!empty($m['notes']) ? ' · ' . $m['notes'] : ''),
                    'can_delete'      => true,
                    'delete_type'     => 'manual',
                    'delete_id'       => (int) $m['id'],
                ];
            } else {
                $rel = round((float) $m['released_qty'], 2);
                $left = max(0.0, round($qty - $rel, 2));
                $invNo = !empty($m['invoice_no']) ? $m['invoice_no'] : ('TBT-' . str_pad((string) $m['id'], 4, '0', STR_PAD_LEFT));
                $statusLabel = $left <= 0.009 ? 'RELEASED' : ($rel > 0.009 ? 'PARTIAL' : 'PENDING');

                $totalReserved += $qty;

                if ($left > 0.009) {
                    $pendingItems[] = [
                        'key'        => 'manual:' . $m['id'],
                        'type'       => 'manual',
                        'id'         => (int) $m['id'],
                        'invoice_no' => $invNo,
                        'variant'    => $m['variant_label'],
                        'date'       => $dateStr,
                        'remaining'  => $left,
                    ];
                }

                $refText = $m['entry_type'] === 'add_adj'
                    ? ('Custody Adjustment' . (!empty($m['notes']) ? ' · ' . $m['notes'] : ''))
                    : ($m['notes'] ?: 'Carry-over TBT');

                $entries[] = [
                    'row_kind'        => 'reservation',
                    'source_type'     => 'manual',
                    'sale_id'         => null,
                    'date'            => $dateStr,
                    'sort_order'      => 1,
                    'sort_ts'         => strtotime($m['created_at']) ?: 0,
                    'sort_id'         => (int) $m['id'],
                    'invoice_no'      => $invNo,
                    'variant'         => $m['variant_label'],
                    'reserved_qty'    => $qty,
                    'released_qty'    => null,
                    'status'          => $statusLabel,
                    'remaining_left'  => $left,
                    'reference'       => $refText,
                    'can_delete'      => true,
                    'delete_type'     => 'manual',
                    'delete_id'       => (int) $m['id'],
                ];
            }
        }

        foreach ($releaseRows as $rel) {
            $qty = round((float) $rel['quantity'], 2);
            $totalReleased += $qty;
            $dateStr = !empty($rel['release_date']) ? $rel['release_date'] : date('Y-m-d', strtotime($rel['released_at']));

            $invNo = '';
            $variantDisplay = '';
            if (!empty($rel['tbt_record_id'])) {
                $invNo = DebtorService::formatSaleInvoiceNo($rel);
                $variantDisplay = ($rel['variant_name'] ?? '') . (!empty($rel['variant_unit']) ? ' (' . $rel['variant_unit'] . ')' : '');
            } elseif (!empty($rel['manual_entry_id'])) {
                $invNo = !empty($rel['manual_invoice_no'])
                    ? $rel['manual_invoice_no']
                    : ('TBT-' . str_pad((string) $rel['manual_entry_id'], 4, '0', STR_PAD_LEFT));
                $variantDisplay = $rel['manual_variant_label'] ?? 'Carry-over Rice';
            }

            $parts = [];
            if (!empty($rel['releaser_name'])) {
                $parts[] = 'Released by ' . $rel['releaser_name'];
            } else {
                $parts[] = 'Picked up';
            }
            if (!empty($rel['receiver_note'])) {
                $parts[] = $rel['receiver_note'];
            }

            $entries[] = [
                'row_kind'        => 'release',
                'source_type'     => 'release',
                'sale_id'         => !empty($rel['sale_id']) ? (int) $rel['sale_id'] : null,
                'date'            => $dateStr,
                'sort_order'      => 2,
                'sort_ts'         => strtotime($rel['released_at']) ?: 0,
                'sort_id'         => (int) $rel['id'],
                'invoice_no'      => $invNo,
                'variant'         => $variantDisplay,
                'reserved_qty'    => null,
                'released_qty'    => $qty,
                'status'          => null,
                'remaining_left'  => null,
                'reference'       => implode(' · ', $parts),
                'can_delete'      => true,
                'delete_type'     => 'release',
                'delete_id'       => (int) $rel['id'],
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            if ($a['date'] !== $b['date']) {
                return strcmp($a['date'], $b['date']);
            }
            if ($a['sort_order'] !== $b['sort_order']) {
                return $a['sort_order'] <=> $b['sort_order'];
            }
            if ($a['sort_ts'] !== $b['sort_ts']) {
                return $a['sort_ts'] <=> $b['sort_ts'];
            }
            return $a['sort_id'] <=> $b['sort_id'];
        });

        usort($pendingItems, static function (array $a, array $b): int {
            if ($a['date'] !== $b['date']) {
                return strcmp($a['date'], $b['date']);
            }
            return $a['id'] <=> $b['id'];
        });

        $totalReserved = round($totalReserved, 2);
        $totalReleased = round($totalReleased, 2);
        $remainingPending = max(0.0, round($totalReserved - $totalReleased, 2));
        $pendingCount = $remainingPending <= 0.009 ? 0 : count($pendingItems);

        return [
            'customer'        => $customer,
            'entries'         => $entries,
            'pending_items'   => $pendingItems,
            'total_reserved'  => $totalReserved,
            'total_released'  => $totalReleased,
            'pending_sacks'   => $remainingPending,
            'pending_count'   => $pendingCount,
        ];
    }

    /**
     * Release sacks from a specific pending TBT item ('tbt:ID' or 'manual:ID')
     * OR allocate automatically across oldest pending items ('auto' FIFO).
     */
    public function releaseFromLedger(
        int $customerId,
        float $quantity,
        string $releaseDate,
        string $receiverNote,
        string $targetKey,
        int $userId
    ): array {
        $quantity = round($quantity, 2);
        if ($quantity <= 0) {
            return ['success' => false, 'error' => 'Release quantity must be greater than zero.'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $releaseDate)) {
            $releaseDate = date('Y-m-d');
        }
        $receiverNote = trim($receiverNote);

        try {
            $this->pdo->beginTransaction();

            $ledger = $this->getCustomerLedger($customerId);
            if (!$ledger) {
                throw new Exception('TBT customer profile not found.');
            }
            if ($quantity > ($ledger['pending_sacks'] + 0.01)) {
                throw new Exception(
                    'Release quantity (' . $quantity . ') exceeds total remaining pending sacks (' . $ledger['pending_sacks'] . ').'
                );
            }

            $targets = [];
            if ($targetKey !== '' && $targetKey !== 'auto') {
                foreach ($ledger['pending_items'] as $item) {
                    if ($item['key'] === $targetKey) {
                        if ($quantity > ($item['remaining'] + 0.01)) {
                            throw new Exception(
                                "Quantity exceeds remaining sacks ({$item['remaining']}) on {$item['invoice_no']} ({$item['variant']})."
                            );
                        }
                        $targets[] = $item;
                        break;
                    }
                }
                if (empty($targets)) {
                    throw new Exception('Selected TBT item is already fully released or not found.');
                }
            } else {
                $targets = $ledger['pending_items'];
            }

            $remainingToRelease = $quantity;
            $nowTime = date('H:i:s');
            $releaseTimestamp = $releaseDate . ' ' . $nowTime;

            foreach ($targets as $item) {
                if ($remainingToRelease <= 0.004) {
                    break;
                }
                $alloc = round(min($remainingToRelease, $item['remaining']), 2);
                if ($alloc <= 0) {
                    continue;
                }

                if ($item['type'] === 'tbt') {
                    $recStmt = $this->pdo->prepare("SELECT * FROM tbt_records WHERE id = ? FOR UPDATE");
                    $recStmt->execute([$item['id']]);
                    $rec = $recStmt->fetch(PDO::FETCH_ASSOC);
                    if (!$rec) {
                        throw new Exception('TBT record not found.');
                    }

                    $newReleased = round((float) $rec['quantity_released'] + $alloc, 2);
                    $newStatus = ($newReleased >= ((float) $rec['quantity_reserved'] - 0.009)) ? 'released' : 'pending_pickup';

                    $this->pdo->prepare("
                        UPDATE tbt_records
                        SET quantity_released = ?, status = ?, released_by = ?, released_at = ?
                        WHERE id = ?
                    ")->execute([$newReleased, $newStatus, $userId, $releaseTimestamp, $item['id']]);

                    $this->pdo->prepare("
                        INSERT INTO tbt_releases
                            (tbt_record_id, manual_entry_id, tbt_customer_id, quantity, released_at, release_date, released_by, receiver_note)
                        VALUES (?, NULL, ?, ?, ?, ?, ?, ?)
                    ")->execute([
                        $item['id'],
                        $customerId,
                        $alloc,
                        $releaseTimestamp,
                        $releaseDate,
                        $userId,
                        $receiverNote !== '' ? $receiverNote : null,
                    ]);
                } else {
                    $this->pdo->prepare("
                        INSERT INTO tbt_releases
                            (tbt_record_id, manual_entry_id, tbt_customer_id, quantity, released_at, release_date, released_by, receiver_note)
                        VALUES (NULL, ?, ?, ?, ?, ?, ?, ?)
                    ")->execute([
                        $item['id'],
                        $customerId,
                        $alloc,
                        $releaseTimestamp,
                        $releaseDate,
                        $userId,
                        $receiverNote !== '' ? $receiverNote : null,
                    ]);
                }

                $remainingToRelease = round($remainingToRelease - $alloc, 2);
            }

            $this->auditService->log($userId, 'tbt.ledger_release', 'tbt_records', 'tbt_customer', $customerId, null, [
                'quantity' => $quantity,
                'target'   => $targetKey,
            ]);

            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function addManualEntry(
        int $customerId,
        string $entryType,
        string $invoiceNo,
        string $variantLabel,
        string $entryDate,
        float $quantity,
        string $notes,
        int $userId
    ): array {
        if (!in_array($entryType, ['carryover', 'add_adj', 'deduct_adj'], true)) {
            $entryType = 'carryover';
        }
        $quantity = round($quantity, 2);
        if ($quantity <= 0) {
            return ['success' => false, 'error' => 'Quantity must be greater than zero.'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $entryDate)) {
            $entryDate = date('Y-m-d');
        }
        $cleanVariant = trim($variantLabel) !== '' ? trim($variantLabel) : 'Carry-over Rice';

        $stmt = $this->pdo->prepare("
            INSERT INTO tbt_manual_entries
                (tbt_customer_id, entry_type, invoice_no, variant_label, entry_date, quantity, notes, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $customerId,
            $entryType,
            trim($invoiceNo) !== '' ? trim($invoiceNo) : null,
            $cleanVariant,
            $entryDate,
            $quantity,
            trim($notes) !== '' ? trim($notes) : null,
            $userId,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        $this->auditService->log($userId, 'tbt.manual_entry', 'tbt_records', 'tbt_manual_entries', $newId, null, [
            'customer_id' => $customerId,
            'entry_type'  => $entryType,
            'quantity'    => $quantity,
        ]);

        return ['success' => true, 'id' => $newId];
    }

    public function updateCustomer(int $customerId, string $name, ?string $phone, ?string $notes): array
    {
        $displayName = trim((string) preg_replace('/\s+/u', ' ', $name));
        $normalized = self::normalizeName($displayName);
        if ($normalized === '') {
            return ['success' => false, 'error' => 'Customer name cannot be empty.'];
        }

        $dup = $this->pdo->prepare("SELECT id, name FROM tbt_customers WHERE normalized_name = ? AND id != ? LIMIT 1");
        $dup->execute([$normalized, $customerId]);
        $existing = $dup->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            return [
                'success' => false,
                'error'   => "Another TBT customer named \"{$existing['name']}\" already exists.",
            ];
        }

        $cleanPhone = $phone !== null && trim($phone) !== '' ? trim($phone) : null;
        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("
                UPDATE tbt_customers SET name = ?, normalized_name = ?, phone = ?, notes = ? WHERE id = ?
            ")->execute([$displayName, $normalized, $cleanPhone, $cleanNotes, $customerId]);

            $this->pdo->prepare("
                UPDATE tbt_records SET customer_name = ?, contact_number = COALESCE(?, contact_number) WHERE tbt_customer_id = ?
            ")->execute([$displayName, $cleanPhone, $customerId]);

            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function deleteRelease(int $releaseId, int $userId): array
    {
        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("SELECT * FROM tbt_releases WHERE id = ? FOR UPDATE");
            $stmt->execute([$releaseId]);
            $rel = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$rel) {
                throw new Exception('Release entry not found.');
            }

            $tbtRecordId = !empty($rel['tbt_record_id']) ? (int) $rel['tbt_record_id'] : null;
            $this->pdo->prepare("DELETE FROM tbt_releases WHERE id = ?")->execute([$releaseId]);

            if ($tbtRecordId) {
                $rStmt = $this->pdo->prepare("
                    SELECT id, quantity_reserved,
                           COALESCE((SELECT SUM(quantity) FROM tbt_releases WHERE tbt_record_id = tbt_records.id), 0) AS sum_rel
                    FROM tbt_records WHERE id = ? FOR UPDATE
                ");
                $rStmt->execute([$tbtRecordId]);
                $tbt = $rStmt->fetch(PDO::FETCH_ASSOC);
                if ($tbt) {
                    $newRel = round((float) $tbt['sum_rel'], 2);
                    $newStatus = ($newRel >= ((float) $tbt['quantity_reserved'] - 0.009)) ? 'released' : 'pending_pickup';
                    $this->pdo->prepare("
                        UPDATE tbt_records
                        SET quantity_released = ?, status = ?, released_at = CASE WHEN ? = 0 THEN NULL ELSE released_at END
                        WHERE id = ?
                    ")->execute([$newRel, $newStatus, $newRel, $tbtRecordId]);
                }
            }

            $this->auditService->log($userId, 'tbt.release_deleted', 'tbt_records', 'tbt_releases', $releaseId, $rel, null);
            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function deleteManualEntry(int $entryId, int $userId): array
    {
        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("SELECT * FROM tbt_manual_entries WHERE id = ? FOR UPDATE");
            $stmt->execute([$entryId]);
            $entry = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$entry) {
                throw new Exception('Manual TBT entry not found.');
            }

            $this->pdo->prepare("DELETE FROM tbt_releases WHERE manual_entry_id = ?")->execute([$entryId]);
            $this->pdo->prepare("DELETE FROM tbt_manual_entries WHERE id = ?")->execute([$entryId]);

            $this->auditService->log($userId, 'tbt.manual_deleted', 'tbt_records', 'tbt_manual_entries', $entryId, $entry, null);
            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function deleteCustomer(int $customerId, int $userId): array
    {
        try {
            $this->pdo->beginTransaction();

            $cust = $this->findById($customerId);
            if (!$cust) {
                throw new Exception('Customer not found.');
            }

            $chk = $this->pdo->prepare("
                SELECT COUNT(*)
                FROM tbt_records t
                JOIN sale_items si ON t.sale_item_id = si.id
                JOIN sales s ON si.sale_id = s.id
                WHERE t.tbt_customer_id = ? AND t.status != 'cancelled' AND s.status != 'cancelled'
            ");
            $chk->execute([$customerId]);
            if ((int) $chk->fetchColumn() > 0) {
                throw new Exception('Cannot delete this customer because they have recorded POS TBT transactions.');
            }

            $this->pdo->prepare("DELETE FROM tbt_releases WHERE tbt_customer_id = ?")->execute([$customerId]);
            $this->pdo->prepare("DELETE FROM tbt_manual_entries WHERE tbt_customer_id = ?")->execute([$customerId]);
            $this->pdo->prepare("UPDATE tbt_records SET tbt_customer_id = NULL WHERE tbt_customer_id = ?")->execute([$customerId]);
            $this->pdo->prepare("DELETE FROM tbt_customers WHERE id = ?")->execute([$customerId]);

            $this->auditService->log($userId, 'tbt.customer_deleted', 'tbt_records', 'tbt_customers', $customerId, $cust, null);
            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
