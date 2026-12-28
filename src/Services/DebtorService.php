<?php

namespace App\Services;

use App\Support\Database;
use Exception;
use PDO;

class DebtorService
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

    /**
     * Normalize customer name to prevent redundant debtor records
     * (e.g. "  Juan   Dela Cruz " -> "juan dela cruz").
     */
    public static function normalizeName(?string $name): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim((string) $name));
        return mb_strtolower((string) $clean, 'UTF-8');
    }

    public static function cleanDisplayName(?string $name): string
    {
        return (string) preg_replace('/\s+/u', ' ', trim((string) $name));
    }

    /**
     * Non-destructively ensures required tables/columns exist and runs one-time backfill.
     */
    public function ensureSchema(): void
    {
        if (self::$schemaEnsured) {
            return;
        }

        // Fast pure-SELECT check (safe inside transactions, zero DDL overhead after initial setup)
        try {
            $chk = $this->pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'debtor_ledger_schema_v1' LIMIT 1");
            $chk->execute();
            if ($chk->fetchColumn() === '1') {
                self::$schemaEnsured = true;
                return;
            }
        } catch (\Throwable $e) {
            // Proceed to schema check
        }

        if ($this->pdo->inTransaction()) {
            return;
        }

        // 1. Master unique debtors table
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS debtors (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                normalized_name VARCHAR(150) NOT NULL UNIQUE,
                phone VARCHAR(40) NULL DEFAULT NULL,
                notes VARCHAR(255) NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_debtor_name (name)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 2. Manual carry-over invoices & balance adjustments (no rice stock impact)
        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS debtor_manual_entries (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                debtor_id BIGINT UNSIGNED NOT NULL,
                entry_type ENUM('invoice','debit_adj','credit_adj') NOT NULL DEFAULT 'invoice',
                invoice_no VARCHAR(40) NULL DEFAULT NULL,
                entry_date DATE NOT NULL,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                notes VARCHAR(255) NULL DEFAULT NULL,
                recorded_by BIGINT UNSIGNED NULL DEFAULT NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_dme_debtor (debtor_id),
                KEY idx_dme_date (entry_date),
                CONSTRAINT fk_dme_debtor FOREIGN KEY (debtor_id) REFERENCES debtors(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        // 3. Add columns safely if missing
        if (!$this->columnExists('sales', 'debtor_id')) {
            $this->pdo->exec("ALTER TABLE sales ADD COLUMN debtor_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD KEY idx_sales_debtor (debtor_id)");
        }

        if (!$this->columnExists('customer_deliveries', 'debtor_id')) {
            $this->pdo->exec("ALTER TABLE customer_deliveries ADD COLUMN debtor_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD KEY idx_cd_debtor (debtor_id)");
        }

        // Make utang_payments.sale_id nullable so manual carry-over invoices can also receive payments
        if (!$this->isColumnNullable('utang_payments', 'sale_id')) {
            try {
                $this->pdo->exec("ALTER TABLE utang_payments MODIFY COLUMN sale_id BIGINT UNSIGNED NULL DEFAULT NULL");
            } catch (\Throwable $e) {
                // If strict FK constraint blocks direct modify, drop & recreate FK cleanly
                try {
                    $this->pdo->exec("ALTER TABLE utang_payments DROP FOREIGN KEY utang_payments_ibfk_1");
                    $this->pdo->exec("ALTER TABLE utang_payments MODIFY COLUMN sale_id BIGINT UNSIGNED NULL DEFAULT NULL");
                    $this->pdo->exec("ALTER TABLE utang_payments ADD CONSTRAINT utang_payments_ibfk_1 FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE");
                } catch (\Throwable $inner) {
                    // Ignore if constraint name differs
                }
            }
        }

        if (!$this->columnExists('utang_payments', 'debtor_id')) {
            $this->pdo->exec("ALTER TABLE utang_payments ADD COLUMN debtor_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD KEY idx_up_debtor (debtor_id)");
        }
        if (!$this->columnExists('utang_payments', 'manual_entry_id')) {
            $this->pdo->exec("ALTER TABLE utang_payments ADD COLUMN manual_entry_id BIGINT UNSIGNED NULL DEFAULT NULL, ADD KEY idx_up_manual (manual_entry_id)");
        }
        if (!$this->columnExists('utang_payments', 'payment_date')) {
            $this->pdo->exec("ALTER TABLE utang_payments ADD COLUMN payment_date DATE NULL DEFAULT NULL");
        }
        if (!$this->columnExists('utang_payments', 'payment_method')) {
            $this->pdo->exec("ALTER TABLE utang_payments ADD COLUMN payment_method VARCHAR(40) NOT NULL DEFAULT 'Cash'");
        }
        if (!$this->columnExists('utang_payments', 'reference_note')) {
            $this->pdo->exec("ALTER TABLE utang_payments ADD COLUMN reference_note VARCHAR(255) NULL DEFAULT NULL");
        }
        if (!$this->columnExists('utang_payments', 'batch_uid')) {
            $this->pdo->exec("ALTER TABLE utang_payments ADD COLUMN batch_uid VARCHAR(40) NULL DEFAULT NULL");
        }

        self::$schemaEnsured = true;

        $this->backfillIfNeeded();

        $this->pdo->exec("
            INSERT INTO settings (setting_key, setting_value)
            VALUES ('debtor_ledger_schema_v1', '1')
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

    /**
     * One-time deduplicating backfill of historical Utang sales, deliveries, and payments.
     */
    private function backfillIfNeeded(): void
    {
        $chk = $this->pdo->prepare("SELECT setting_value FROM settings WHERE setting_key = 'debtor_ledger_backfill_v1' LIMIT 1");
        $chk->execute();
        if ($chk->fetchColumn() === '1') {
            return;
        }

        // 1. Find all Utang sales (including historical paid ones) that lack debtor_id
        $sales = $this->pdo->query("
            SELECT s.id, s.transaction_no, s.customer_name, s.total_amount, s.payment_status, s.created_at
            FROM sales s
            WHERE s.debtor_id IS NULL
              AND (
                  s.payment_status = 'outstanding'
                  OR EXISTS (SELECT 1 FROM sale_items si WHERE si.sale_id = s.id AND si.remark = 'utang')
                  OR EXISTS (SELECT 1 FROM utang_payments up WHERE up.sale_id = s.id)
              )
        ")->fetchAll(PDO::FETCH_ASSOC);

        $updSale = $this->pdo->prepare("UPDATE sales SET debtor_id = ?, customer_name = ? WHERE id = ?");
        $updDelByReceipt = $this->pdo->prepare("UPDATE customer_deliveries SET debtor_id = ? WHERE receipt_no = ?");

        foreach ($sales as $s) {
            $rawName = trim((string) ($s['customer_name'] ?? ''));
            if ($rawName === '' || self::normalizeName($rawName) === 'walk-in customer') {
                continue;
            }
            $debtor = $this->resolveOrCreateRow($rawName);
            if ($debtor) {
                $updSale->execute([$debtor['id'], $debtor['name'], $s['id']]);
                $updDelByReceipt->execute([$debtor['id'], $s['transaction_no']]);
            }
        }

        // 2. Also link any Utang customer_deliveries not yet linked
        $deliveries = $this->pdo->query("
            SELECT id, receipt_no, customer_name, amount_paid, recorded_by, delivery_date
            FROM customer_deliveries
            WHERE payment_type = 'utang' AND debtor_id IS NULL
        ")->fetchAll(PDO::FETCH_ASSOC);

        $updDel = $this->pdo->prepare("UPDATE customer_deliveries SET debtor_id = ?, customer_name = ? WHERE id = ?");
        foreach ($deliveries as $d) {
            $rawName = trim((string) ($d['customer_name'] ?? ''));
            if ($rawName === '') {
                continue;
            }
            $debtor = $this->resolveOrCreateRow($rawName);
            if ($debtor) {
                $updDel->execute([$debtor['id'], $debtor['name'], $d['id']]);
            }
        }

        // 3. Backfill debtor_id & payment_date on existing utang_payments
        $this->pdo->exec("
            UPDATE utang_payments up
            JOIN sales s ON up.sale_id = s.id
            SET up.debtor_id = COALESCE(up.debtor_id, s.debtor_id),
                up.payment_date = COALESCE(up.payment_date, DATE(up.paid_at)),
                up.reference_note = CASE
                    WHEN up.reference_note IS NULL AND ABS(TIMESTAMPDIFF(SECOND, up.paid_at, s.created_at)) <= 5
                    THEN 'Paid at the register'
                    ELSE up.reference_note
                END
            WHERE up.debtor_id IS NULL OR up.payment_date IS NULL
        ");

        // 4. Sync any historical customer_delivery_payments on Utang deliveries that were missing in utang_payments
        $delPayments = $this->pdo->query("
            SELECT cd.id AS delivery_id, cd.receipt_no, cd.debtor_id, s.id AS sale_id, s.total_amount,
                   cdp.amount_paid, cdp.recorded_by, cdp.paid_at
            FROM customer_delivery_payments cdp
            JOIN customer_deliveries cd ON cdp.delivery_id = cd.id
            JOIN sales s ON s.transaction_no = cd.receipt_no
            WHERE cd.payment_type = 'utang'
            ORDER BY cdp.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($delPayments as $dp) {
            $sumStmt = $this->pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM utang_payments WHERE sale_id = ?");
            $sumStmt->execute([$dp['sale_id']]);
            $existingPaid = (float) $sumStmt->fetchColumn();
            $remaining = round((float) $dp['total_amount'] - $existingPaid, 2);

            if ($remaining > 0.009) {
                $toSync = min((float) $dp['amount_paid'], $remaining);
                $ins = $this->pdo->prepare("
                    INSERT INTO utang_payments (sale_id, debtor_id, amount_paid, recorded_by, paid_at, payment_date, payment_method, reference_note)
                    VALUES (?, ?, ?, ?, ?, DATE(?), 'Cash', 'Delivery payment')
                ");
                $ins->execute([
                    $dp['sale_id'],
                    $dp['debtor_id'],
                    $toSync,
                    $dp['recorded_by'],
                    $dp['paid_at'],
                    $dp['paid_at'],
                ]);
                if (($existingPaid + $toSync) >= ((float) $dp['total_amount'] - 0.01)) {
                    $this->pdo->prepare("UPDATE sales SET payment_status = 'paid' WHERE id = ?")->execute([$dp['sale_id']]);
                }
            }
        }

        // Mark migration complete
        $this->pdo->exec("
            INSERT INTO settings (setting_key, setting_value)
            VALUES ('debtor_ledger_backfill_v1', '1')
            ON DUPLICATE KEY UPDATE setting_value = '1'
        ");
    }

    /**
     * Resolve an existing debtor by normalized name or create one atomically.
     * Prevents redundant duplicate names regardless of casing or extra spaces.
     */
    public function resolveOrCreateRow(string $name, ?string $phone = null, ?string $notes = null): ?array
    {
        $displayName = self::cleanDisplayName($name);
        $normalized = self::normalizeName($displayName);

        if ($normalized === '' || $normalized === 'walk-in customer') {
            return null;
        }

        $cleanPhone = $phone !== null && trim($phone) !== '' ? trim($phone) : null;
        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        $stmt = $this->pdo->prepare("SELECT * FROM debtors WHERE normalized_name = ? LIMIT 1");
        $stmt->execute([$normalized]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            // Enrich phone if previously blank
            if ($cleanPhone !== null && empty($existing['phone'])) {
                $this->pdo->prepare("UPDATE debtors SET phone = ? WHERE id = ?")->execute([$cleanPhone, $existing['id']]);
                $existing['phone'] = $cleanPhone;
            }
            return $existing;
        }

        $ins = $this->pdo->prepare("
            INSERT INTO debtors (name, normalized_name, phone, notes)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)
        ");
        $ins->execute([$displayName, $normalized, $cleanPhone, $cleanNotes]);
        $id = (int) $this->pdo->lastInsertId();

        $fetch = $this->pdo->prepare("SELECT * FROM debtors WHERE id = ? LIMIT 1");
        $fetch->execute([$id]);
        return $fetch->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function resolveOrCreate(string $name, ?string $phone = null, ?string $notes = null): ?int
    {
        $row = $this->resolveOrCreateRow($name, $phone, $notes);
        return $row ? (int) $row['id'] : null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM debtors WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Lightweight list of all debtors with live balance for POS & Delivery autocomplete.
     */
    public function getAllForAutocomplete(): array
    {
        return $this->listDebtors(['status' => 'all']);
    }

    /**
     * List unique debtors with real aggregated receivable metrics.
     * Filters: status ('with_balance' | 'settled' | 'all'), search (string)
     */
    public function listDebtors(array $filters = []): array
    {
        $statusFilter = $filters['status'] ?? 'with_balance';
        $search = trim((string) ($filters['search'] ?? ''));

        $params = [];
        $whereSql = 'WHERE 1=1';
        if ($search !== '') {
            $whereSql .= ' AND (d.name LIKE ? OR d.phone LIKE ?)';
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }

        $sql = "
            SELECT
                d.id,
                d.name,
                d.phone,
                d.notes,
                d.created_at,
                COALESCE(s_agg.sales_billed, 0) + COALESCE(m_agg.manual_billed, 0) AS total_billed,
                COALESCE(s_agg.sales_paid, 0) + COALESCE(m_agg.manual_paid, 0) + COALESCE(m_agg.credit_adj, 0) AS total_paid,
                COALESCE(s_agg.unpaid_sales_count, 0) + COALESCE(m_agg.unpaid_manual_count, 0) AS unpaid_count,
                COALESCE(s_agg.total_sales_count, 0) + COALESCE(m_agg.total_manual_count, 0) AS total_invoices_count,
                GREATEST(
                    COALESCE(s_agg.last_sale_at, '1970-01-01'),
                    COALESCE(m_agg.last_manual_at, '1970-01-01'),
                    COALESCE(p_agg.last_paid_at, '1970-01-01'),
                    d.created_at
                ) AS last_activity
            FROM debtors d
            LEFT JOIN (
                SELECT
                    st.debtor_id,
                    SUM(st.total_amount) AS sales_billed,
                    SUM(st.paid_amt) AS sales_paid,
                    SUM(CASE WHEN (st.total_amount - st.paid_amt) > 0.009 THEN 1 ELSE 0 END) AS unpaid_sales_count,
                    COUNT(*) AS total_sales_count,
                    MAX(st.created_at) AS last_sale_at
                FROM (
                    SELECT
                        s.id,
                        s.debtor_id,
                        s.total_amount,
                        s.created_at,
                        COALESCE((SELECT SUM(up.amount_paid) FROM utang_payments up WHERE up.sale_id = s.id), 0) AS paid_amt
                    FROM sales s
                    WHERE s.debtor_id IS NOT NULL
                      AND s.status != 'cancelled'
                      AND (
                          EXISTS (SELECT 1 FROM sale_items si WHERE si.sale_id = s.id AND si.remark = 'utang')
                          OR s.payment_status = 'outstanding'
                          OR EXISTS (SELECT 1 FROM utang_payments up2 WHERE up2.sale_id = s.id)
                      )
                ) st
                GROUP BY st.debtor_id
            ) s_agg ON s_agg.debtor_id = d.id
            LEFT JOIN (
                SELECT
                    mt.debtor_id,
                    SUM(CASE WHEN mt.entry_type IN ('invoice','debit_adj') THEN mt.amount ELSE 0 END) AS manual_billed,
                    SUM(CASE WHEN mt.entry_type IN ('invoice','debit_adj') THEN mt.paid_amt ELSE 0 END) AS manual_paid,
                    SUM(CASE WHEN mt.entry_type = 'credit_adj' THEN mt.amount ELSE 0 END) AS credit_adj,
                    SUM(CASE WHEN mt.entry_type IN ('invoice','debit_adj') AND (mt.amount - mt.paid_amt) > 0.009 THEN 1 ELSE 0 END) AS unpaid_manual_count,
                    SUM(CASE WHEN mt.entry_type IN ('invoice','debit_adj') THEN 1 ELSE 0 END) AS total_manual_count,
                    MAX(mt.created_at) AS last_manual_at
                FROM (
                    SELECT
                        m.id,
                        m.debtor_id,
                        m.entry_type,
                        m.amount,
                        m.created_at,
                        COALESCE((SELECT SUM(up.amount_paid) FROM utang_payments up WHERE up.manual_entry_id = m.id), 0) AS paid_amt
                    FROM debtor_manual_entries m
                ) mt
                GROUP BY mt.debtor_id
            ) m_agg ON m_agg.debtor_id = d.id
            LEFT JOIN (
                SELECT debtor_id, MAX(paid_at) AS last_paid_at
                FROM utang_payments
                WHERE debtor_id IS NOT NULL
                GROUP BY debtor_id
            ) p_agg ON p_agg.debtor_id = d.id
            {$whereSql}
            ORDER BY (COALESCE(s_agg.sales_billed, 0) + COALESCE(m_agg.manual_billed, 0) - (COALESCE(s_agg.sales_paid, 0) + COALESCE(m_agg.manual_paid, 0) + COALESCE(m_agg.credit_adj, 0))) DESC, d.name ASC
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $result = [];
        foreach ($rows as $r) {
            $billed = round((float) $r['total_billed'], 2);
            $paid = round((float) $r['total_paid'], 2);
            $balance = max(0.0, round($billed - $paid, 2));
            $unpaidCount = (int) $r['unpaid_count'];
            if ($balance <= 0.009) {
                $balance = 0.0;
                $unpaidCount = 0;
            }

            if ($statusFilter === 'with_balance' && $balance <= 0) {
                continue;
            }
            if ($statusFilter === 'settled' && $balance > 0) {
                continue;
            }

            $r['total_billed'] = $billed;
            $r['total_paid'] = $paid;
            $r['balance'] = $balance;
            $r['unpaid_count'] = $unpaidCount;
            $result[] = $r;
        }

        return $result;
    }

    /**
     * Format invoice number according to RISMS rule:
     * Delivery -> DR-YYYYMMDD-XXXX
     * POS Sale -> control_number if assigned, else transaction_no
     */
    public static function formatSaleInvoiceNo(array $sale): string
    {
        $tx = (string) ($sale['transaction_no'] ?? '');
        if (str_starts_with($tx, 'DR-')) {
            return $tx;
        }
        if (!empty($sale['control_number'])) {
            return (string) $sale['control_number'];
        }
        return $tx;
    }

    /**
     * Build full Account Receivable Ledger for a single debtor:
     * Chronological interleaved Invoice rows + Payment rows + Adjustment rows.
     */
    public function getDebtorLedger(int $debtorId): ?array
    {
        $debtor = $this->findById($debtorId);
        if (!$debtor) {
            return null;
        }

        // 1. Fetch Utang sales for this debtor
        $salesStmt = $this->pdo->prepare("
            SELECT
                s.id,
                s.transaction_no,
                s.control_number,
                s.sale_date,
                s.total_amount,
                s.payment_status,
                s.notes,
                s.created_at,
                cd.id AS delivery_id,
                COALESCE((SELECT SUM(up.amount_paid) FROM utang_payments up WHERE up.sale_id = s.id), 0) AS paid_amount,
                (SELECT GROUP_CONCAT(CONCAT(rv.name, ' (', TRIM(TRAILING '.00' FROM CAST(si.quantity AS CHAR)), ')') SEPARATOR ', ')
                 FROM sale_items si
                 JOIN rice_variants rv ON si.rice_variant_id = rv.id
                 WHERE si.sale_id = s.id) AS items_summary
            FROM sales s
            LEFT JOIN customer_deliveries cd ON cd.receipt_no = s.transaction_no
            WHERE s.debtor_id = ?
              AND s.status != 'cancelled'
              AND (
                  EXISTS (SELECT 1 FROM sale_items si2 WHERE si2.sale_id = s.id AND si2.remark = 'utang')
                  OR s.payment_status = 'outstanding'
                  OR EXISTS (SELECT 1 FROM utang_payments up2 WHERE up2.sale_id = s.id)
              )
            ORDER BY DATE(s.sale_date) ASC, s.id ASC
        ");
        $salesStmt->execute([$debtorId]);
        $salesRows = $salesStmt->fetchAll(PDO::FETCH_ASSOC);

        // 2. Fetch manual carry-over invoices & adjustments
        $manStmt = $this->pdo->prepare("
            SELECT
                m.*,
                COALESCE((SELECT SUM(up.amount_paid) FROM utang_payments up WHERE up.manual_entry_id = m.id), 0) AS paid_amount
            FROM debtor_manual_entries m
            WHERE m.debtor_id = ?
            ORDER BY m.entry_date ASC, m.id ASC
        ");
        $manStmt->execute([$debtorId]);
        $manualRows = $manStmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Fetch all payments linked to this debtor (or linked to their sales/manual entries)
        $payStmt = $this->pdo->prepare("
            SELECT
                up.*,
                s.transaction_no,
                s.control_number,
                s.status AS sale_status,
                m.invoice_no AS manual_invoice_no,
                u.full_name AS recorder_name
            FROM utang_payments up
            LEFT JOIN sales s ON up.sale_id = s.id
            LEFT JOIN debtor_manual_entries m ON up.manual_entry_id = m.id
            LEFT JOIN users u ON up.recorded_by = u.id
            WHERE (up.debtor_id = ? OR s.debtor_id = ? OR m.debtor_id = ?)
              AND (up.sale_id IS NULL OR s.status != 'cancelled')
            ORDER BY COALESCE(up.payment_date, DATE(up.paid_at)) ASC, up.id ASC
        ");
        $payStmt->execute([$debtorId, $debtorId, $debtorId]);
        $paymentRows = $payStmt->fetchAll(PDO::FETCH_ASSOC);

        $entries = [];
        $unpaidInvoices = [];
        $totalBilled = 0.0;
        $totalPaid = 0.0;

        foreach ($salesRows as $s) {
            $amt = round((float) $s['total_amount'], 2);
            $paid = round((float) $s['paid_amount'], 2);
            $left = max(0.0, round($amt - $paid, 2));
            $invNo = self::formatSaleInvoiceNo($s);
            $dateStr = date('Y-m-d', strtotime($s['sale_date']));

            $statusLabel = $left <= 0.009 ? 'PAID' : ($paid > 0.009 ? 'PARTIAL' : 'UNPAID');
            $totalBilled += $amt;

            if ($left > 0.009) {
                $unpaidInvoices[] = [
                    'key'        => 'sale:' . $s['id'],
                    'type'       => 'sale',
                    'id'         => (int) $s['id'],
                    'invoice_no' => $invNo,
                    'date'       => $dateStr,
                    'amount'     => $amt,
                    'balance'    => $left,
                ];
            }

            $entries[] = [
                'row_kind'       => 'invoice',
                'source_type'    => !empty($s['delivery_id']) ? 'delivery' : 'sale',
                'source_id'      => (int) ($s['delivery_id'] ?: $s['id']),
                'sale_id'        => (int) $s['id'],
                'date'           => $dateStr,
                'sort_order'     => 1,
                'sort_ts'        => strtotime($s['created_at']) ?: 0,
                'sort_id'        => (int) $s['id'],
                'invoice_no'     => $invNo,
                'invoice_amount' => $amt,
                'payable_amount' => null,
                'status'         => $statusLabel,
                'balance_left'   => $left,
                'reference'      => $s['items_summary'] ?: ($s['notes'] ?: ''),
                'can_delete'     => false,
                'delete_type'    => null,
                'delete_id'      => null,
            ];
        }

        foreach ($manualRows as $m) {
            $amt = round((float) $m['amount'], 2);
            $dateStr = $m['entry_date'];

            if ($m['entry_type'] === 'credit_adj') {
                // Credit adjustment reduces receivable balance (shown in Payable column)
                $totalPaid += $amt;
                $entries[] = [
                    'row_kind'       => 'payment',
                    'source_type'    => 'manual_credit',
                    'source_id'      => (int) $m['id'],
                    'sale_id'        => null,
                    'date'           => $dateStr,
                    'sort_order'     => 2,
                    'sort_ts'        => strtotime($m['created_at']) ?: 0,
                    'sort_id'        => (int) $m['id'],
                    'invoice_no'     => $m['invoice_no'] ?: '',
                    'invoice_amount' => null,
                    'payable_amount' => $amt,
                    'status'         => null,
                    'balance_left'   => null,
                    'reference'      => 'Adjustment' . (!empty($m['notes']) ? ' · ' . $m['notes'] : ''),
                    'can_delete'     => true,
                    'delete_type'    => 'manual',
                    'delete_id'      => (int) $m['id'],
                ];
            } else {
                // 'invoice' or 'debit_adj'
                $paid = round((float) $m['paid_amount'], 2);
                $left = max(0.0, round($amt - $paid, 2));
                $invNo = !empty($m['invoice_no']) ? $m['invoice_no'] : ('ADJ-' . str_pad((string) $m['id'], 4, '0', STR_PAD_LEFT));
                $statusLabel = $left <= 0.009 ? 'PAID' : ($paid > 0.009 ? 'PARTIAL' : 'UNPAID');
                $totalBilled += $amt;

                if ($left > 0.009) {
                    $unpaidInvoices[] = [
                        'key'        => 'manual:' . $m['id'],
                        'type'       => 'manual',
                        'id'         => (int) $m['id'],
                        'invoice_no' => $invNo,
                        'date'       => $dateStr,
                        'amount'     => $amt,
                        'balance'    => $left,
                    ];
                }

                $refText = $m['entry_type'] === 'debit_adj'
                    ? ('Balance Adjustment' . (!empty($m['notes']) ? ' · ' . $m['notes'] : ''))
                    : ($m['notes'] ?: 'Carry-over Invoice');

                $entries[] = [
                    'row_kind'       => 'invoice',
                    'source_type'    => 'manual',
                    'source_id'      => (int) $m['id'],
                    'sale_id'        => null,
                    'date'           => $dateStr,
                    'sort_order'     => 1,
                    'sort_ts'        => strtotime($m['created_at']) ?: 0,
                    'sort_id'        => (int) $m['id'],
                    'invoice_no'     => $invNo,
                    'invoice_amount' => $amt,
                    'payable_amount' => null,
                    'status'         => $statusLabel,
                    'balance_left'   => $left,
                    'reference'      => $refText,
                    'can_delete'     => true,
                    'delete_type'    => 'manual',
                    'delete_id'      => (int) $m['id'],
                ];
            }
        }

        foreach ($paymentRows as $p) {
            $amt = round((float) $p['amount_paid'], 2);
            $totalPaid += $amt;
            $dateStr = !empty($p['payment_date']) ? $p['payment_date'] : date('Y-m-d', strtotime($p['paid_at']));

            $invNo = '';
            if (!empty($p['sale_id'])) {
                $invNo = self::formatSaleInvoiceNo($p);
            } elseif (!empty($p['manual_entry_id'])) {
                $invNo = !empty($p['manual_invoice_no'])
                    ? $p['manual_invoice_no']
                    : ('ADJ-' . str_pad((string) $p['manual_entry_id'], 4, '0', STR_PAD_LEFT));
            }

            // If part of a multi-invoice FIFO lump-sum batch, keep reference crisp
            $method = trim((string) ($p['payment_method'] ?: 'Cash'));
            $note = trim((string) ($p['reference_note'] ?? ''));
            $refDisplay = $note !== '' ? ($method . ' · ' . $note) : $method;

            $entries[] = [
                'row_kind'       => 'payment',
                'source_type'    => 'payment',
                'source_id'      => (int) $p['id'],
                'sale_id'        => !empty($p['sale_id']) ? (int) $p['sale_id'] : null,
                'date'           => $dateStr,
                'sort_order'     => 2,
                'sort_ts'        => strtotime($p['paid_at']) ?: 0,
                'sort_id'        => (int) $p['id'],
                'invoice_no'     => $invNo,
                'invoice_amount' => null,
                'payable_amount' => $amt,
                'status'         => null,
                'balance_left'   => null,
                'reference'      => $refDisplay,
                'can_delete'     => true,
                'delete_type'    => 'payment',
                'delete_id'      => (int) $p['id'],
            ];
        }

        // Sort chronologically: date ASC -> invoice before payment on same date -> timestamp ASC -> id ASC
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

        // Sort unpaid invoices oldest-first for FIFO allocation
        usort($unpaidInvoices, static function (array $a, array $b): int {
            if ($a['date'] !== $b['date']) {
                return strcmp($a['date'], $b['date']);
            }
            return $a['id'] <=> $b['id'];
        });

        $totalBilled = round($totalBilled, 2);
        $totalPaid = round($totalPaid, 2);
        $totalBalance = max(0.0, round($totalBilled - $totalPaid, 2));
        $unpaidCount = $totalBalance <= 0.009 ? 0 : count($unpaidInvoices);

        return [
            'debtor'          => $debtor,
            'entries'         => $entries,
            'unpaid_invoices' => $unpaidInvoices,
            'total_billed'    => $totalBilled,
            'total_paid'      => $totalPaid,
            'balance'         => $totalBalance,
            'unpaid_count'    => $unpaidCount,
            'has_real_sales'  => count($salesRows) > 0,
        ];
    }

    /**
     * Record a payment against a specific invoice ('sale:ID' or 'manual:ID')
     * OR allocate automatically across oldest unpaid invoices ('auto' FIFO).
     */
    public function receivePayment(
        int $debtorId,
        float $amount,
        string $paymentDate,
        string $paymentMethod,
        string $referenceNote,
        string $targetKey,
        int $userId
    ): array {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return ['success' => false, 'error' => 'Payment amount must be greater than zero.'];
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $paymentDate)) {
            $paymentDate = date('Y-m-d');
        }
        $paymentMethod = trim($paymentMethod) !== '' ? trim($paymentMethod) : 'Cash';
        $referenceNote = trim($referenceNote);

        try {
            $this->pdo->beginTransaction();

            $ledger = $this->getDebtorLedger($debtorId);
            if (!$ledger) {
                throw new Exception('Debtor account not found.');
            }

            if ($amount > ($ledger['balance'] + 0.01)) {
                throw new Exception(
                    'Payment amount (₱' . number_format($amount, 2) . ') exceeds total remaining balance (₱' . number_format($ledger['balance'], 2) . ').'
                );
            }

            $targets = [];
            if ($targetKey !== '' && $targetKey !== 'auto') {
                foreach ($ledger['unpaid_invoices'] as $inv) {
                    if ($inv['key'] === $targetKey) {
                        if ($amount > ($inv['balance'] + 0.01)) {
                            throw new Exception(
                                "Payment exceeds invoice {$inv['invoice_no']} remaining balance (₱" . number_format($inv['balance'], 2) . '). Choose "Auto-apply (Oldest First)" to pay across multiple invoices.'
                            );
                        }
                        $targets[] = $inv;
                        break;
                    }
                }
                if (empty($targets)) {
                    throw new Exception('Selected invoice is already paid or not found.');
                }
            } else {
                $targets = $ledger['unpaid_invoices'];
            }

            $remainingToAllocate = $amount;
            $batchUid = count($targets) > 1 ? uniqid('paybatch_') : null;

            foreach ($targets as $inv) {
                if ($remainingToAllocate <= 0.004) {
                    break;
                }
                $alloc = round(min($remainingToAllocate, $inv['balance']), 2);
                if ($alloc <= 0) {
                    continue;
                }

                if ($inv['type'] === 'sale') {
                    $this->applyPaymentToSale((int) $inv['id'], $debtorId, $alloc, $paymentDate, $paymentMethod, $referenceNote, $batchUid, $userId);
                } else {
                    $ins = $this->pdo->prepare("
                        INSERT INTO utang_payments
                            (sale_id, manual_entry_id, debtor_id, amount_paid, recorded_by, payment_date, payment_method, reference_note, batch_uid)
                        VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $ins->execute([
                        (int) $inv['id'],
                        $debtorId,
                        $alloc,
                        $userId,
                        $paymentDate,
                        $paymentMethod,
                        $referenceNote !== '' ? $referenceNote : null,
                        $batchUid,
                    ]);
                }

                $remainingToAllocate = round($remainingToAllocate - $alloc, 2);
            }

            $this->auditService->log($userId, 'debtor.payment', 'utang', 'debtor', $debtorId, null, [
                'amount'         => $amount,
                'payment_method' => $paymentMethod,
                'target'         => $targetKey,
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

    /**
     * Shared atomic helper that applies a payment to a `sales` row AND keeps any
     * mirrored `customer_deliveries` row 100% synchronized.
     */
    public function applyPaymentToSale(
        int $saleId,
        ?int $debtorId,
        float $amount,
        string $paymentDate,
        string $paymentMethod,
        string $referenceNote,
        ?string $batchUid,
        int $userId
    ): float {
        $stmt = $this->pdo->prepare("
            SELECT id, transaction_no, debtor_id, total_amount, payment_status,
                   COALESCE((SELECT SUM(amount_paid) FROM utang_payments WHERE sale_id = sales.id), 0) AS paid_amount
            FROM sales
            WHERE id = ?
            FOR UPDATE
        ");
        $stmt->execute([$saleId]);
        $sale = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$sale) {
            throw new Exception('Invoice sale record not found.');
        }

        $effectiveDebtorId = $debtorId ?: (!empty($sale['debtor_id']) ? (int) $sale['debtor_id'] : null);
        $currentBalance = round((float) $sale['total_amount'] - (float) $sale['paid_amount'], 2);

        if ($amount <= 0 || $amount > ($currentBalance + 0.01)) {
            throw new Exception('Invalid payment amount for invoice ' . $sale['transaction_no'] . '.');
        }

        $ins = $this->pdo->prepare("
            INSERT INTO utang_payments
                (sale_id, manual_entry_id, debtor_id, amount_paid, recorded_by, payment_date, payment_method, reference_note, batch_uid)
            VALUES (?, NULL, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([
            $saleId,
            $effectiveDebtorId,
            $amount,
            $userId,
            $paymentDate,
            $paymentMethod,
            $referenceNote !== '' ? $referenceNote : null,
            $batchUid,
        ]);

        $newPaid = round((float) $sale['paid_amount'] + $amount, 2);
        $newBalance = max(0.0, round((float) $sale['total_amount'] - $newPaid, 2));
        $newStatus = $newBalance <= 0.009 ? 'paid' : 'outstanding';

        $this->pdo->prepare("
            UPDATE sales
            SET payment_status = ?, amount_tendered = amount_tendered + ?
            WHERE id = ?
        ")->execute([$newStatus, $amount, $saleId]);

        // Synchronize linked customer_deliveries row if this invoice came from Deliveries
        $delStmt = $this->pdo->prepare("SELECT id FROM customer_deliveries WHERE receipt_no = ? LIMIT 1");
        $delStmt->execute([$sale['transaction_no']]);
        $deliveryId = $delStmt->fetchColumn();
        if ($deliveryId) {
            $this->pdo->prepare("
                UPDATE customer_deliveries
                SET amount_paid = ?, balance = ?, pay_status = ?
                WHERE id = ?
            ")->execute([min((float) $sale['total_amount'], $newPaid), $newBalance, $newStatus, $deliveryId]);
        }

        return $newBalance;
    }

    /**
     * Add a manual carry-over invoice or debit/credit adjustment (no rice stock impact).
     */
    public function addManualEntry(
        int $debtorId,
        string $entryType,
        string $invoiceNo,
        string $entryDate,
        float $amount,
        string $notes,
        int $userId
    ): array {
        if (!in_array($entryType, ['invoice', 'debit_adj', 'credit_adj'], true)) {
            $entryType = 'invoice';
        }
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return ['success' => false, 'error' => 'Amount must be greater than zero.'];
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $entryDate)) {
            $entryDate = date('Y-m-d');
        }

        $cleanInv = trim($invoiceNo);
        $cleanNotes = trim($notes);

        $stmt = $this->pdo->prepare("
            INSERT INTO debtor_manual_entries
                (debtor_id, entry_type, invoice_no, entry_date, amount, notes, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $debtorId,
            $entryType,
            $cleanInv !== '' ? $cleanInv : null,
            $entryDate,
            $amount,
            $cleanNotes !== '' ? $cleanNotes : null,
            $userId,
        ]);

        $newId = (int) $this->pdo->lastInsertId();
        $this->auditService->log($userId, 'debtor.manual_entry', 'utang', 'debtor_manual_entries', $newId, null, [
            'debtor_id'  => $debtorId,
            'entry_type' => $entryType,
            'invoice_no' => $cleanInv,
            'amount'     => $amount,
        ]);

        return ['success' => true, 'id' => $newId];
    }

    /**
     * Update debtor name/phone/notes, preventing duplicate normalized names
     * (or merging cleanly if $allowMerge is requested).
     */
    public function updateDebtor(int $debtorId, string $name, ?string $phone, ?string $notes): array
    {
        $displayName = self::cleanDisplayName($name);
        $normalized = self::normalizeName($displayName);

        if ($normalized === '' || $normalized === 'walk-in customer') {
            return ['success' => false, 'error' => 'Please enter a valid customer name.'];
        }

        $dup = $this->pdo->prepare("SELECT id, name FROM debtors WHERE normalized_name = ? AND id != ? LIMIT 1");
        $dup->execute([$normalized, $debtorId]);
        $existing = $dup->fetch(PDO::FETCH_ASSOC);
        if ($existing) {
            return [
                'success' => false,
                'error'   => "Another debtor account named \"{$existing['name']}\" already exists. Use unique names to avoid duplicates.",
            ];
        }

        $cleanPhone = $phone !== null && trim($phone) !== '' ? trim($phone) : null;
        $cleanNotes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare("
                UPDATE debtors SET name = ?, normalized_name = ?, phone = ?, notes = ? WHERE id = ?
            ")->execute([$displayName, $normalized, $cleanPhone, $cleanNotes, $debtorId]);

            // Keep linked transaction display names consistent
            $this->pdo->prepare("UPDATE sales SET customer_name = ? WHERE debtor_id = ?")->execute([$displayName, $debtorId]);
            $this->pdo->prepare("UPDATE customer_deliveries SET customer_name = ? WHERE debtor_id = ?")->execute([$displayName, $debtorId]);

            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Admin-only: Delete a payment record and recalculate the linked invoice balance/status.
     */
    public function deletePayment(int $paymentId, int $userId): array
    {
        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("SELECT * FROM utang_payments WHERE id = ? FOR UPDATE");
            $stmt->execute([$paymentId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$payment) {
                throw new Exception('Payment record not found.');
            }

            $saleId = !empty($payment['sale_id']) ? (int) $payment['sale_id'] : null;
            $amount = (float) $payment['amount_paid'];

            $this->pdo->prepare("DELETE FROM utang_payments WHERE id = ?")->execute([$paymentId]);

            if ($saleId) {
                $sStmt = $this->pdo->prepare("
                    SELECT id, transaction_no, total_amount, amount_tendered,
                           COALESCE((SELECT SUM(amount_paid) FROM utang_payments WHERE sale_id = sales.id), 0) AS remaining_paid
                    FROM sales WHERE id = ? FOR UPDATE
                ");
                $sStmt->execute([$saleId]);
                $sale = $sStmt->fetch(PDO::FETCH_ASSOC);

                if ($sale) {
                    $paid = round((float) $sale['remaining_paid'], 2);
                    $bal = max(0.0, round((float) $sale['total_amount'] - $paid, 2));
                    $status = $bal <= 0.009 ? 'paid' : 'outstanding';
                    $newTendered = max(0.0, round((float) $sale['amount_tendered'] - $amount, 2));

                    $this->pdo->prepare("UPDATE sales SET payment_status = ?, amount_tendered = ? WHERE id = ?")
                        ->execute([$status, $newTendered, $saleId]);

                    $this->pdo->prepare("
                        UPDATE customer_deliveries SET amount_paid = ?, balance = ?, pay_status = ? WHERE receipt_no = ?
                    ")->execute([$paid, $bal, $status, $sale['transaction_no']]);
                }
            }

            $this->auditService->log($userId, 'debtor.payment_deleted', 'utang', 'utang_payments', $paymentId, $payment, null);
            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Admin-only: Delete a manual carry-over invoice or adjustment.
     */
    public function deleteManualEntry(int $entryId, int $userId): array
    {
        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("SELECT * FROM debtor_manual_entries WHERE id = ? FOR UPDATE");
            $stmt->execute([$entryId]);
            $entry = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$entry) {
                throw new Exception('Manual ledger entry not found.');
            }

            $this->pdo->prepare("DELETE FROM utang_payments WHERE manual_entry_id = ?")->execute([$entryId]);
            $this->pdo->prepare("DELETE FROM debtor_manual_entries WHERE id = ?")->execute([$entryId]);

            $this->auditService->log($userId, 'debtor.manual_deleted', 'utang', 'debtor_manual_entries', $entryId, $entry, null);
            $this->pdo->commit();
            return ['success' => true];
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Admin-only: Delete a debtor profile if they have no non-cancelled POS/Delivery sales.
     */
    public function deleteDebtor(int $debtorId, int $userId): array
    {
        try {
            $this->pdo->beginTransaction();

            $debtor = $this->findById($debtorId);
            if (!$debtor) {
                throw new Exception('Debtor not found.');
            }

            $chk = $this->pdo->prepare("SELECT COUNT(*) FROM sales WHERE debtor_id = ? AND status != 'cancelled'");
            $chk->execute([$debtorId]);
            if ((int) $chk->fetchColumn() > 0) {
                throw new Exception('Cannot delete this customer because they have recorded POS/Delivery invoices. Void those sales first if created in error.');
            }

            $this->pdo->prepare("DELETE FROM utang_payments WHERE debtor_id = ?")->execute([$debtorId]);
            $this->pdo->prepare("DELETE FROM debtor_manual_entries WHERE debtor_id = ?")->execute([$debtorId]);
            $this->pdo->prepare("UPDATE sales SET debtor_id = NULL WHERE debtor_id = ?")->execute([$debtorId]);
            $this->pdo->prepare("UPDATE customer_deliveries SET debtor_id = NULL WHERE debtor_id = ?")->execute([$debtorId]);
            $this->pdo->prepare("DELETE FROM debtors WHERE id = ?")->execute([$debtorId]);

            $this->auditService->log($userId, 'debtor.deleted', 'utang', 'debtors', $debtorId, $debtor, null);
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
