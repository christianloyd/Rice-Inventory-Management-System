<?php

namespace App\Services;

use App\Models\RiceVariant;
use App\Support\Database;
use App\Support\Request;
use PDO;

class InventoryMonitorService
{
    private PDO $pdo;
    private ReportService $reportService;
    private static bool $tablesEnsured = false;

    public function __construct()
    {
        $this->pdo = Database::getInstance();
        $this->reportService = new ReportService();
        $this->ensureTables();
    }

    /**
     * Automatically ensures the monitor notes and cash denominations tables exist
     * so no manual SQL import is required before first use.
     */
    public function ensureTables(): void
    {
        if (self::$tablesEnsured) {
            return;
        }

        // Skip the CREATE statements (slow, and they commit transactions) once set up.
        $existing = (int) $this->pdo->query("
            SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME IN ('inventory_monitor_notes', 'cash_denominations')
        ")->fetchColumn();
        if ($existing === 2) {
            self::$tablesEnsured = true;
            return;
        }

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS inventory_monitor_notes (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                note_date DATE NOT NULL,
                content TEXT NOT NULL,
                created_by BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_monitor_note_date (note_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        $this->pdo->exec("
            CREATE TABLE IF NOT EXISTS cash_denominations (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                count_date DATE NOT NULL UNIQUE,
                bills_1000 INT UNSIGNED NOT NULL DEFAULT 0,
                bills_500 INT UNSIGNED NOT NULL DEFAULT 0,
                bills_200 INT UNSIGNED NOT NULL DEFAULT 0,
                bills_100 INT UNSIGNED NOT NULL DEFAULT 0,
                bills_50 INT UNSIGNED NOT NULL DEFAULT 0,
                bills_20 INT UNSIGNED NOT NULL DEFAULT 0,
                coins_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                recorded_by BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_cash_denom_date (count_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        self::$tablesEnsured = true;
    }

    /**
     * Parse filter period (daily, weekly, monthly, custom) from Request.
     */
    public function parsePeriod(Request $request): array
    {
        $filterType = $request->input('filter_type', 'daily');
        if (!in_array($filterType, ['daily', 'weekly', 'monthly', 'custom'], true)) {
            $filterType = 'daily';
        }

        $today = date('Y-m-d');

        if ($filterType === 'daily') {
            $date = $this->sanitizeDate($request->input('date', $request->input('start_date', $today)), $today);
            $startDate = $date;
            $endDate = $date;
            $periodSubtitle = 'END OF DAY';
            $dateDisplay = date('D, M j, Y', strtotime($date));
        } elseif ($filterType === 'weekly') {
            $anchor = $this->sanitizeDate($request->input('date', $request->input('start_date', $today)), $today);
            $ts = strtotime($anchor);
            // Compute Monday..Sunday of the week containing $anchor
            $dayOfWeek = (int) date('N', $ts); // 1 (Mon) to 7 (Sun)
            $mondayTs = strtotime('-' . ($dayOfWeek - 1) . ' days', $ts);
            $sundayTs = strtotime('+' . (7 - $dayOfWeek) . ' days', $ts);
            $startDate = date('Y-m-d', $mondayTs);
            $endDate = date('Y-m-d', $sundayTs);
            $date = $anchor;
            $periodSubtitle = 'WEEKLY STOCK & CASH MONITOR';
            $dateDisplay = date('M j', $mondayTs) . ' – ' . date('M j, Y', $sundayTs);
        } elseif ($filterType === 'monthly') {
            $anchor = $this->sanitizeDate($request->input('date', $request->input('start_date', $today)), $today);
            $ts = strtotime($anchor);
            $startDate = date('Y-m-01', $ts);
            $endDate = date('Y-m-t', $ts);
            $date = $anchor;
            $periodSubtitle = 'MONTHLY STOCK & CASH MONITOR';
            $dateDisplay = date('F Y', $ts);
        } else {
            $startDate = $this->sanitizeDate($request->input('start_date', $today), $today);
            $endDate = $this->sanitizeDate($request->input('end_date', $startDate), $startDate);
            if ($startDate > $endDate) {
                [$startDate, $endDate] = [$endDate, $startDate];
            }
            $date = $endDate;
            $periodSubtitle = ($startDate === $endDate) ? 'END OF DAY' : 'PERIOD STOCK & CASH MONITOR';
            $dateDisplay = ($startDate === $endDate)
                ? date('D, M j, Y', strtotime($startDate))
                : date('M j', strtotime($startDate)) . ' – ' . date('M j, Y', strtotime($endDate));
        }

        return [
            'filter_type'     => $filterType,
            'date'            => $date,
            'start_date'      => $startDate,
            'end_date'        => $endDate,
            'period_subtitle' => $periodSubtitle,
            'date_display'    => $dateDisplay,
        ];
    }

    private function sanitizeDate(?string $val, string $fallback): string
    {
        if ($val && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val) && strtotime($val) !== false) {
            return $val;
        }
        return $fallback;
    }

    /**
     * Build complete monitoring payload from live database tables.
     */
    public function getMonitorPayload(string $startDate, string $endDate): array
    {
        $stockData = $this->getStockTable($startDate, $endDate);
        $notes = $this->getNotes($startDate, $endDate);
        $financial = $this->getFinancialSummary($startDate, $endDate, $stockData['totals']['konsumo']);
        $denominations = $this->getDenominations($startDate, $endDate);
        $dailyCoins = $this->reportService->getCoins($startDate, $endDate);
        $expenseService = new ExpenseService();
        $periodExpenses = $expenseService->getExpenses($startDate, $endDate);
        $activeVariants = RiceVariant::all();

        return [
            'rows'            => $stockData['rows'],
            'totals'          => $stockData['totals'],
            'notes'           => $notes,
            'financial'       => $financial,
            'denominations'   => $denominations,
            'daily_coins'     => $dailyCoins,
            'period_expenses' => $periodExpenses,
            'active_variants' => $activeVariants,
        ];
    }

    /**
     * Compute START, IN, OUT (SOLD / DELIVERY + Konsumo & Adjustments), and ENDING
     * for all active rice variants directly from real database records.
     */
    public function getStockTable(string $startDate, string $endDate): array
    {
        // 1. All active rice variants (with stock or 0 stock)
        $variants = $this->pdo->query("
            SELECT id, name, unit, current_stock_cache
            FROM rice_variants
            WHERE status = 'active'
            ORDER BY name ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        if (empty($variants)) {
            return [
                'rows' => [],
                'totals' => [
                    'count' => 0,
                    'start' => 0.0,
                    'in' => 0.0,
                    'sold' => 0.0,
                    'delivery' => 0.0,
                    'konsumo' => 0.0,
                    'ending' => 0.0,
                ],
            ];
        }

        // 2. Fetch stock_movements from startDate onwards (both period [startDate..endDate] and post-period > endDate)
        //    Determine exact business date for each movement by linking source records when reference_date is NULL.
        $mvSql = "
            SELECT
                m.rice_variant_id,
                m.movement_type,
                m.reference_type,
                m.quantity,
                COALESCE(
                    m.reference_date,
                    CASE
                        WHEN m.reference_type = 'STOCK_IN' THEN DATE(si.stock_in_date)
                        WHEN m.reference_type = 'DELIVERY' THEN DATE(cd.delivery_date)
                        WHEN m.reference_type = 'SALE' AND m.movement_type = 'SALE' THEN DATE(s.sale_date)
                        WHEN m.reference_type = 'STOCK_IN_RETURN' THEN DATE(sir.return_date)
                        ELSE NULL
                    END,
                    DATE(m.created_at)
                ) AS eff_date
            FROM stock_movements m
            LEFT JOIN stock_ins si
                ON m.reference_type = 'STOCK_IN' AND si.id = m.reference_id
            LEFT JOIN customer_deliveries cd
                ON m.reference_type = 'DELIVERY' AND cd.id = m.reference_id
            LEFT JOIN sales s
                ON m.reference_type = 'SALE' AND s.id = m.reference_id
            LEFT JOIN stock_in_returns sir
                ON m.reference_type = 'STOCK_IN_RETURN' AND sir.id = m.reference_id
            WHERE m.reference_date >= ?
               OR (m.reference_date IS NULL AND COALESCE(
                CASE
                    WHEN m.reference_type = 'STOCK_IN' THEN DATE(si.stock_in_date)
                    WHEN m.reference_type = 'DELIVERY' THEN DATE(cd.delivery_date)
                    WHEN m.reference_type = 'SALE' AND m.movement_type = 'SALE' THEN DATE(s.sale_date)
                    WHEN m.reference_type = 'STOCK_IN_RETURN' THEN DATE(sir.return_date)
                    ELSE NULL
                END,
                DATE(m.created_at)
            ) >= ?)
        ";
        $mvStmt = $this->pdo->prepare($mvSql);
        $mvStmt->execute([$startDate, $startDate]);
        $movements = $mvStmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Fetch Konsumo rice deductions from expenses (ExpenseService updates current_stock_cache directly)
        $konStmt = $this->pdo->prepare("
            SELECT rice_variant_id, expense_date, COALESCE(SUM(rice_qty), 0) AS total_qty
            FROM expenses
            WHERE rice_variant_id IS NOT NULL
              AND rice_qty > 0
              AND expense_date >= ?
            GROUP BY rice_variant_id, expense_date
        ");
        $konStmt->execute([$startDate]);
        $konsumoRows = $konStmt->fetchAll(PDO::FETCH_ASSOC);

        // Initialize per-variant accumulators
        $stats = [];
        foreach ($variants as $v) {
            $vid = (int) $v['id'];
            $stats[$vid] = [
                'after_delta'      => 0.0, // net stock change after $endDate
                'stock_in_raw'     => 0.0,
                'stock_in_cancel'  => 0.0,
                'adj_in'           => 0.0,
                'adj_out'          => 0.0,
                'walkin_sale'      => 0.0,
                'walkin_reversal'  => 0.0,
                'delivery_out'     => 0.0,
                'delivery_rev'     => 0.0,
                'supplier_return'  => 0.0,
                'konsumo'          => 0.0,
            ];
        }

        foreach ($movements as $m) {
            $vid = (int) $m['rice_variant_id'];
            if (!isset($stats[$vid])) {
                continue;
            }

            $qty = (float) $m['quantity'];
            $type = strtoupper((string) $m['movement_type']);
            $refType = strtoupper((string) $m['reference_type']);
            $effDate = $m['eff_date'];

            $isPositive = in_array($type, ['STOCK_IN', 'ADJUSTMENT_IN', 'SALE_REVERSAL'], true);
            $signedDelta = $isPositive ? $qty : -$qty;

            if ($effDate > $endDate) {
                $stats[$vid]['after_delta'] += $signedDelta;
                continue;
            }

            // Inside [startDate, endDate]
            switch ($type) {
                case 'STOCK_IN':
                    $stats[$vid]['stock_in_raw'] += $qty;
                    break;

                case 'STOCK_IN_REVERSAL':
                    if ($refType === 'STOCK_IN_RETURN') {
                        $stats[$vid]['supplier_return'] += $qty;
                    } else {
                        $stats[$vid]['stock_in_cancel'] += $qty;
                    }
                    break;

                case 'ADJUSTMENT_IN':
                    $stats[$vid]['adj_in'] += $qty;
                    break;

                case 'ADJUSTMENT_OUT':
                    $stats[$vid]['adj_out'] += $qty;
                    break;

                case 'SALE':
                    if ($refType === 'DELIVERY') {
                        $stats[$vid]['delivery_out'] += $qty;
                    } else {
                        $stats[$vid]['walkin_sale'] += $qty;
                    }
                    break;

                case 'OWNER_TRANSFER':
                    $stats[$vid]['delivery_out'] += $qty;
                    break;

                case 'SALE_REVERSAL':
                    if ($refType === 'DELIVERY') {
                        $stats[$vid]['delivery_rev'] += $qty;
                    } else {
                        $stats[$vid]['walkin_reversal'] += $qty;
                    }
                    break;
            }
        }

        foreach ($konsumoRows as $kr) {
            $vid = (int) $kr['rice_variant_id'];
            if (!isset($stats[$vid])) {
                continue;
            }
            $qty = (float) $kr['total_qty'];
            if ($kr['expense_date'] > $endDate) {
                // Konsumo deducted stock after endDate
                $stats[$vid]['after_delta'] -= $qty;
            } else {
                $stats[$vid]['konsumo'] += $qty;
            }
        }

        // Build final reconciled rows where START + IN - (SOLD + DELIVERY) = ENDING holds identically
        $rows = [];
        $totals = [
            'count'    => count($variants),
            'start'    => 0.0,
            'in'       => 0.0,
            'sold'     => 0.0,
            'delivery' => 0.0,
            'konsumo'  => 0.0,
            'ending'   => 0.0,
        ];

        foreach ($variants as $v) {
            $vid = (int) $v['id'];
            $st = $stats[$vid];
            $liveStock = (float) $v['current_stock_cache'];

            // Ending stock at 23:59:59 of $endDate
            $ending = round($liveStock - $st['after_delta'], 2);

            // Net Stock-In during period (offsetting same-period cancelled stock-ins)
            $netStockIn = $st['stock_in_raw'] - $st['stock_in_cancel'];
            $excessStockInCancel = 0.0;
            if ($netStockIn < 0) {
                $excessStockInCancel = abs($netStockIn);
                $netStockIn = 0.0;
            }

            // Net Walk-in Sold during period (offsetting same-period voided/exchanged sales)
            $netWalkinSold = $st['walkin_sale'] - $st['walkin_reversal'];
            $excessSaleReturn = 0.0;
            if ($netWalkinSold < 0) {
                $excessSaleReturn = abs($netWalkinSold);
                $netWalkinSold = 0.0;
            }

            // Net Delivery Out during period
            $netDelivery = $st['delivery_out'] - $st['delivery_rev'];
            if ($netDelivery < 0) {
                $excessSaleReturn += abs($netDelivery);
                $netDelivery = 0.0;
            }

            // Final column figures:
            // IN = net supplier stock-in + positive overrides + net prior-day sale returns
            $inCol = round($netStockIn + $st['adj_in'] + $excessSaleReturn, 2);

            // SOLD (Out) = net walk-in POS sold + Konsumo + supplier returns + negative overrides + prior-day stock-in voids
            $soldCol = round(
                $netWalkinSold
                + $st['konsumo']
                + $st['supplier_return']
                + $st['adj_out']
                + $excessStockInCancel,
                2
            );

            $deliveryCol = round($netDelivery, 2);

            // START = ENDING - IN + SOLD + DELIVERY (exact balance)
            $startCol = round($ending - $inCol + $soldCol + $deliveryCol, 2);

            $rows[] = [
                'id'              => $vid,
                'name'            => $v['name'],
                'unit'            => $v['unit'],
                'start'           => $startCol,
                'in'              => $inCol,
                'sold'            => $soldCol,
                'walkin_only'     => round($netWalkinSold, 2),
                'delivery'        => $deliveryCol,
                'ending'          => $ending,
                'konsumo'         => round($st['konsumo'], 2),
                'supplier_return' => round($st['supplier_return'], 2),
                'adj_in'          => round($st['adj_in'], 2),
                'adj_out'         => round($st['adj_out'], 2),
                'prior_return'    => round($excessSaleReturn, 2),
            ];

            $totals['start']    += $startCol;
            $totals['in']       += $inCol;
            $totals['sold']     += $soldCol;
            $totals['delivery'] += $deliveryCol;
            $totals['konsumo']  += $st['konsumo'];
            $totals['ending']   += $ending;
        }

        return [
            'rows'   => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Financial summary matching ReportController exact formulas:
     * Sales + Coins - Exp = Total
     */
    public function getFinancialSummary(string $startDate, string $endDate, float $konsumoSacks = 0.0): array
    {
        $salesSummary = $this->reportService->getSalesSummary($startDate, $endDate);
        $totalSales = (float) array_sum(array_column($salesSummary, 'total_revenue'));
        $totalCoins = $this->reportService->getTotalCoins($startDate, $endDate);
        $totalExpenses = $this->reportService->getTotalExpenses($startDate, $endDate);
        $netTotal = $totalSales + $totalCoins - $totalExpenses;

        return [
            'sales'         => $totalSales,
            'coins'         => $totalCoins,
            'expenses'      => $totalExpenses,
            'konsumo_sacks' => round($konsumoSacks, 2),
            'total'         => $netTotal,
        ];
    }

    // ─── Numbered Notes CRUD ──────────────────────────────────────────────────

    public function getNotes(string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT n.*, u.full_name AS author_name
            FROM inventory_monitor_notes n
            LEFT JOIN users u ON n.created_by = u.id
            WHERE n.note_date BETWEEN ? AND ?
            ORDER BY n.note_date ASC, n.id ASC
        ");
        $stmt->execute([$startDate, $endDate]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function addNote(string $noteDate, string $content, ?int $userId): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO inventory_monitor_notes (note_date, content, created_by)
            VALUES (?, ?, ?)
        ");
        $stmt->execute([$noteDate, $content, $userId]);
        return (int) $this->pdo->lastInsertId();
    }

    public function updateNote(int $id, string $content): bool
    {
        $stmt = $this->pdo->prepare("
            UPDATE inventory_monitor_notes SET content = ? WHERE id = ?
        ");
        return $stmt->execute([$content, $id]);
    }

    public function deleteNote(int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM inventory_monitor_notes WHERE id = ?");
        return $stmt->execute([$id]);
    }

    // ─── Cash Denomination Tally CRUD ─────────────────────────────────────────

    public function getDenominations(string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare("
            SELECT
                COALESCE(SUM(bills_1000), 0) AS bills_1000,
                COALESCE(SUM(bills_500), 0)  AS bills_500,
                COALESCE(SUM(bills_200), 0)  AS bills_200,
                COALESCE(SUM(bills_100), 0)  AS bills_100,
                COALESCE(SUM(bills_50), 0)   AS bills_50,
                COALESCE(SUM(bills_20), 0)   AS bills_20,
                COALESCE(SUM(coins_amount), 0) AS coins_amount,
                COUNT(*) AS days_recorded
            FROM cash_denominations
            WHERE count_date BETWEEN ? AND ?
        ");
        $stmt->execute([$startDate, $endDate]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $b1000 = (int) ($row['bills_1000'] ?? 0);
        $b500  = (int) ($row['bills_500'] ?? 0);
        $b200  = (int) ($row['bills_200'] ?? 0);
        $b100  = (int) ($row['bills_100'] ?? 0);
        $b50   = (int) ($row['bills_50'] ?? 0);
        $b20   = (int) ($row['bills_20'] ?? 0);
        $coins = (float) ($row['coins_amount'] ?? 0.0);

        $total = ($b1000 * 1000)
               + ($b500 * 500)
               + ($b200 * 200)
               + ($b100 * 100)
               + ($b50 * 50)
               + ($b20 * 20)
               + $coins;

        return [
            'bills_1000'    => $b1000,
            'bills_500'     => $b500,
            'bills_200'     => $b200,
            'bills_100'     => $b100,
            'bills_50'      => $b50,
            'bills_20'      => $b20,
            'coins_amount'  => $coins,
            'days_recorded' => (int) ($row['days_recorded'] ?? 0),
            'total'         => (float) $total,
        ];
    }

    public function getDenominationForDate(string $date): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM cash_denominations WHERE count_date = ? LIMIT 1");
        $stmt->execute([$date]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return [
                'count_date'   => $date,
                'bills_1000'   => 0,
                'bills_500'    => 0,
                'bills_200'    => 0,
                'bills_100'    => 0,
                'bills_50'     => 0,
                'bills_20'     => 0,
                'coins_amount' => 0.0,
            ];
        }

        return [
            'count_date'   => $row['count_date'],
            'bills_1000'   => (int) $row['bills_1000'],
            'bills_500'    => (int) $row['bills_500'],
            'bills_200'    => (int) $row['bills_200'],
            'bills_100'    => (int) $row['bills_100'],
            'bills_50'     => (int) $row['bills_50'],
            'bills_20'     => (int) $row['bills_20'],
            'coins_amount' => (float) $row['coins_amount'],
        ];
    }

    public function saveDenominations(string $countDate, array $data, ?int $userId): void
    {
        $b1000 = max(0, (int) ($data['bills_1000'] ?? 0));
        $b500  = max(0, (int) ($data['bills_500'] ?? 0));
        $b200  = max(0, (int) ($data['bills_200'] ?? 0));
        $b100  = max(0, (int) ($data['bills_100'] ?? 0));
        $b50   = max(0, (int) ($data['bills_50'] ?? 0));
        $b20   = max(0, (int) ($data['bills_20'] ?? 0));
        $coins = max(0.0, round((float) ($data['coins_amount'] ?? 0), 2));

        $stmt = $this->pdo->prepare("
            INSERT INTO cash_denominations
                (count_date, bills_1000, bills_500, bills_200, bills_100, bills_50, bills_20, coins_amount, recorded_by)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                bills_1000   = VALUES(bills_1000),
                bills_500    = VALUES(bills_500),
                bills_200    = VALUES(bills_200),
                bills_100    = VALUES(bills_100),
                bills_50     = VALUES(bills_50),
                bills_20     = VALUES(bills_20),
                coins_amount = VALUES(coins_amount),
                recorded_by  = VALUES(recorded_by)
        ");
        $stmt->execute([$countDate, $b1000, $b500, $b200, $b100, $b50, $b20, $coins, $userId]);
    }
}
