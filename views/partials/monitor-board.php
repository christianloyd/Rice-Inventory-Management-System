<?php
/**
 * Shared Stock, Notes & Cash Monitoring Board (Light RISMS Theme)
 * Expected variables:
 *   $period        array (filter_type, date, start_date, end_date, period_subtitle, date_display)
 *   $rows          array
 *   $totals        array
 *   $notes         array
 *   $financial     array (sales, coins, expenses, konsumo_sacks, total)
 *   $denominations array (bills_1000..bills_20, coins_amount, days_recorded, total)
 *   $dayDenom      array|null (single-date denomination values for modal editing)
 *   $interactive   bool (true on screen views, false on standalone print view)
 *   $context       string ('inventory' or 'reports')
 */
$interactive = $interactive ?? false;
$context = $context ?? 'inventory';
$canEdit = $interactive && in_array($_SESSION['role'] ?? '', ['admin', 'staff'], true);
$isSingleDay = ($period['start_date'] === $period['end_date']);
$storeName = \App\Models\Setting::get('app_name', 'MAE CONSUMER GOODS TRADING');

$fmtQty = static function (float $val, bool $blankZero = false): string {
    if (abs($val) < 0.0001) {
        return $blankZero ? '' : '0';
    }
    if (floor($val) == $val) {
        return number_format($val, 0);
    }
    return rtrim(rtrim(number_format($val, 2), '0'), '.');
};
?>

<div class="bg-surface border-2 border-border rounded-2xl shadow-sm p-5 sm:p-7">
    <!-- Top Store Header -->
    <div class="text-center border-b-2 border-border pb-4 mb-6">
        <h2 class="text-xl sm:text-2xl font-bold text-text-primary tracking-tight">
            <?= e($storeName) ?>
        </h2>
        <p class="text-xs font-semibold text-text-muted uppercase tracking-widest mt-1">
            <?= e($period['period_subtitle']) ?>
        </p>
    </div>

    <!-- Main 2-Column Grid matching Client Reference -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- LEFT: Stock Monitoring Table (8 cols) -->
        <div class="lg:col-span-8 overflow-x-auto">
            <div class="border border-border rounded-xl overflow-hidden bg-surface">
                <table class="min-w-full border-collapse text-sm">
                    <thead class="bg-background text-text-muted">
                        <tr class="border-b border-border">
                            <th rowspan="2" class="py-3 px-4 text-left text-xs font-bold uppercase tracking-wider text-text-primary align-middle">
                                Stocks
                            </th>
                            <th rowspan="2" class="py-3 px-3 text-right text-xs font-bold uppercase tracking-wider text-text-primary border-l border-border align-middle w-20">
                                Start
                            </th>
                            <th rowspan="2" class="py-3 px-3 text-right text-xs font-bold uppercase tracking-wider text-success border-l border-border align-middle w-20">
                                In
                            </th>
                            <th colspan="2" class="py-2 px-3 text-center text-xs font-bold uppercase tracking-wider text-text-primary border-l border-b border-border">
                                Out
                            </th>
                            <th rowspan="2" class="py-3 px-4 text-right text-xs font-bold uppercase tracking-wider text-text-primary border-l border-border align-middle w-24">
                                Ending
                            </th>
                        </tr>
                        <tr class="border-b-2 border-border bg-background/80">
                            <th class="py-2 px-3 text-right text-[11px] font-bold uppercase tracking-wider text-text-muted border-l border-border w-24">
                                Sold
                            </th>
                            <th class="py-2 px-3 text-right text-[11px] font-bold uppercase tracking-wider text-text-muted border-l border-border w-24">
                                Delivery
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        <?php if (empty($rows)): ?>
                            <tr>
                                <td colspan="6" class="py-10 text-center text-sm text-text-muted">
                                    No active rice variants found in the catalog.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($rows as $r): ?>
                                <tr class="hover:bg-background/40 transition-colors">
                                    <td class="py-2.5 px-4 text-sm font-medium text-text-primary">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span><?= e($r['name']) ?></span>
                                            <?php if (!empty($r['unit'])): ?>
                                                <span class="text-xs font-normal text-text-muted"><?= e($r['unit']) ?></span>
                                            <?php endif; ?>
                                            <?php if ($r['konsumo'] > 0): ?>
                                                <span class="inline-flex items-center rounded-full bg-status-warningBg px-2 py-0.5 text-[11px] font-semibold text-warning" title="Internal Konsumo rice deduction">
                                                    Konsumo: <?= $fmtQty($r['konsumo']) ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($r['supplier_return'] > 0): ?>
                                                <span class="inline-flex items-center rounded-full bg-status-errorBg px-2 py-0.5 text-[11px] font-semibold text-error" title="Returned to supplier">
                                                    Return: <?= $fmtQty($r['supplier_return']) ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($r['adj_in'] > 0 || $r['adj_out'] > 0): ?>
                                                <span class="inline-flex items-center rounded-full bg-status-infoBg px-2 py-0.5 text-[11px] font-semibold text-info" title="Manual stock override adjustment">
                                                    Adj: <?= $r['adj_in'] > 0 ? '+' . $fmtQty($r['adj_in']) : '−' . $fmtQty($r['adj_out']) ?>
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($r['prior_return'] > 0): ?>
                                                <span class="inline-flex items-center rounded-full bg-status-successBg px-2 py-0.5 text-[11px] font-semibold text-success" title="Restocked from exchange/void of prior sale">
                                                    Restock: +<?= $fmtQty($r['prior_return']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-2.5 px-3 text-right tabular-nums text-text-primary border-l border-border">
                                        <?= $fmtQty($r['start'], false) ?>
                                    </td>
                                    <td class="py-2.5 px-3 text-right tabular-nums font-medium text-success border-l border-border">
                                        <?= $fmtQty($r['in'], true) ?>
                                    </td>
                                    <td class="py-2.5 px-3 text-right tabular-nums text-text-primary border-l border-border">
                                        <div><?= $fmtQty($r['sold'], true) ?></div>
                                        <?php if ($r['konsumo'] > 0): ?>
                                            <div class="text-[10px] font-semibold text-warning leading-tight">
                                                incl. <?= $fmtQty($r['konsumo']) ?> konsumo
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2.5 px-3 text-right tabular-nums text-text-primary border-l border-border">
                                        <?= $fmtQty($r['delivery'], true) ?>
                                    </td>
                                    <td class="py-2.5 px-4 text-right tabular-nums font-semibold text-text-primary border-l border-border bg-background/30">
                                        <?= $fmtQty($r['ending'], false) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                    <tfoot class="bg-background border-t-4 border-double border-border font-bold text-text-primary">
                        <tr>
                            <td class="py-3 px-4 text-sm">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span>Total <span class="font-normal text-text-muted">(<?= (int) $totals['count'] ?>)</span></span>
                                    <?php if (($totals['konsumo'] ?? 0) > 0): ?>
                                        <span class="inline-flex items-center rounded-full bg-status-warningBg px-2 py-0.5 text-[11px] font-semibold text-warning">
                                            Total Konsumo: <?= $fmtQty((float) $totals['konsumo']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="py-3 px-3 text-right tabular-nums border-l border-border">
                                <?= $fmtQty((float) $totals['start'], false) ?>
                            </td>
                            <td class="py-3 px-3 text-right tabular-nums text-success border-l border-border">
                                <?= $fmtQty((float) $totals['in'], true) ?>
                            </td>
                            <td class="py-3 px-3 text-right tabular-nums border-l border-border">
                                <?= $fmtQty((float) $totals['sold'], true) ?>
                            </td>
                            <td class="py-3 px-3 text-right tabular-nums border-l border-border">
                                <?= $fmtQty((float) $totals['delivery'], true) ?>
                            </td>
                            <td class="py-3 px-4 text-right tabular-nums border-l border-border bg-background">
                                <?= $fmtQty((float) $totals['ending'], false) ?>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        <!-- RIGHT: Date & Numbered Notes + Financial & Cash Denomination Cards (4 cols) -->
        <div class="lg:col-span-4 space-y-5">

            <!-- Top-Right Card: Date & Numbered Notes -->
            <div class="rounded-2xl border-2 border-border bg-surface p-5 shadow-sm">
                <div class="flex items-center justify-between gap-2 pb-3 border-b border-border">
                    <div class="flex items-center gap-1.5">
                        <span class="text-xs font-bold uppercase tracking-wider text-primary">Notes</span>
                        <?php if ($canEdit): ?>
                            <button
                                type="button"
                                onclick="openAddNoteModal()"
                                class="no-print print:hidden inline-flex items-center gap-1 rounded-md bg-primary/10 px-2 py-1 text-xs font-semibold text-primary hover:bg-primary/20 transition-colors"
                            >
                                <i data-lucide="plus" class="h-3.5 w-3.5"></i> Add Note
                            </button>
                        <?php endif; ?>
                    </div>
                    <div class="text-right">
                        <span class="text-[10px] font-semibold uppercase tracking-widest text-text-muted mr-1.5">Date</span>
                        <span class="text-xs sm:text-sm font-bold text-text-primary border-b border-text-primary/40 pb-0.5">
                            <?= e($period['date_display']) ?>
                        </span>
                    </div>
                </div>

                <!-- Numbered Notes List -->
                <div class="mt-2 divide-y divide-border/70">
                    <?php if (empty($notes)): ?>
                        <?php if ($interactive): ?>
                            <div class="py-5 text-center text-xs text-text-muted">
                                No notes recorded for this period.
                                <?php if ($canEdit): ?>
                                    <button type="button" onclick="openAddNoteModal()" class="block mx-auto mt-1.5 font-semibold text-primary hover:underline">
                                        + Add numbered note
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <?php for ($line = 1; $line <= 3; $line++): ?>
                                <div class="py-2.5 text-xs text-text-muted flex items-center gap-2">
                                    <span class="font-bold text-text-muted"><?= $line ?>.</span>
                                    <span class="flex-1">&nbsp;</span>
                                </div>
                            <?php endfor; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <?php foreach ($notes as $idx => $note): ?>
                            <div class="py-2.5 flex items-start justify-between gap-2 text-sm text-text-primary group">
                                <div class="flex items-start gap-2 min-w-0 flex-1">
                                    <span class="font-bold text-primary tabular-nums select-none"><?= $idx + 1 ?>.</span>
                                    <div class="min-w-0 flex-1 break-words leading-snug">
                                        <?php if (!$isSingleDay): ?>
                                            <span class="inline-block rounded bg-background px-1.5 py-0.5 text-[10px] font-semibold text-text-muted mr-1">
                                                <?= date('M j', strtotime($note['note_date'])) ?>
                                            </span>
                                        <?php endif; ?>
                                        <span><?= nl2br(e($note['content'])) ?></span>
                                    </div>
                                </div>
                                <?php if ($canEdit): ?>
                                    <div class="no-print print:hidden flex items-center gap-1 flex-shrink-0">
                                        <button
                                            type="button"
                                            onclick='openEditNoteModal(<?= (int) $note["id"] ?>, <?= json_encode($note["content"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                                            class="p-1 rounded text-text-muted hover:text-primary hover:bg-background transition-colors"
                                            title="Edit note"
                                        >
                                            <i data-lucide="pencil" class="h-3.5 w-3.5"></i>
                                        </button>
                                        <form
                                            action="<?= url('/inventory/monitor/notes/' . (int) $note['id'] . '/delete') ?>"
                                            method="POST"
                                            onsubmit="return confirm('Remove note #<?= $idx + 1 ?>?');"
                                            class="inline"
                                        >
                                            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
                                            <input type="hidden" name="return_to" value="<?= e($context) ?>">
                                            <input type="hidden" name="redirect_filter_type" value="<?= e($period['filter_type']) ?>">
                                            <input type="hidden" name="redirect_date" value="<?= e($period['date']) ?>">
                                            <input type="hidden" name="redirect_start_date" value="<?= e($period['start_date']) ?>">
                                            <input type="hidden" name="redirect_end_date" value="<?= e($period['end_date']) ?>">
                                            <button
                                                type="submit"
                                                class="p-1 rounded text-text-muted hover:text-error hover:bg-status-errorBg transition-colors"
                                                title="Delete note"
                                            >
                                                <i data-lucide="trash-2" class="h-3.5 w-3.5"></i>
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Bottom-Right Card: Sales / Coins / Exp & Cash Denominations -->
            <div class="rounded-2xl border-2 border-border bg-surface p-5 shadow-sm">
                <!-- Financial Summary (Real DB values) -->
                <div class="space-y-2 text-sm">
                    <div class="flex items-center justify-between">
                        <span class="font-semibold text-text-primary">Sales</span>
                        <span class="font-semibold tabular-nums text-text-primary">
                            <?= number_format((float) $financial['sales'], 2) ?>
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <span class="font-semibold text-text-primary">Coins</span>
                            <?php if ($canEdit): ?>
                                <button
                                    type="button"
                                    onclick="openMonitorCoinsModal()"
                                    class="no-print print:hidden inline-flex items-center gap-0.5 rounded bg-amber-500/10 px-1.5 py-0.5 text-[11px] font-semibold text-amber-700 hover:bg-amber-500/20 transition-colors"
                                    title="Add or manage store coins"
                                >
                                    <i data-lucide="plus" class="h-3 w-3"></i> Add
                                </button>
                            <?php endif; ?>
                        </div>
                        <span class="font-semibold tabular-nums text-text-primary">
                            <?= number_format((float) $financial['coins'], 2) ?>
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-semibold text-text-primary">Exp</span>
                            <?php if ($canEdit): ?>
                                <button
                                    type="button"
                                    onclick="openMonitorExpenseModal()"
                                    class="no-print print:hidden inline-flex items-center gap-0.5 rounded bg-rose-500/10 px-1.5 py-0.5 text-[11px] font-semibold text-rose-700 hover:bg-rose-500/20 transition-colors"
                                    title="Add or manage store expenses & Konsumo"
                                >
                                    <i data-lucide="plus" class="h-3 w-3"></i> Add
                                </button>
                            <?php endif; ?>
                            <?php if (($financial['konsumo_sacks'] ?? 0) > 0): ?>
                                <span class="inline-flex items-center rounded-full bg-status-warningBg px-2 py-0.5 text-[11px] font-semibold text-warning" title="Konsumo sacks deducted via Expenses">
                                    Konsumo: <?= $fmtQty((float) $financial['konsumo_sacks']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        <span class="font-semibold tabular-nums text-error">
                            <?= number_format((float) $financial['expenses'], 2) ?>
                        </span>
                    </div>
                </div>

                <div class="border-t border-border my-3 pt-2.5 flex items-center justify-between">
                    <span class="text-base font-bold text-text-primary">Total</span>
                    <span class="text-base font-extrabold tabular-nums text-primary">
                        ₱<?= number_format((float) $financial['total'], 2) ?>
                    </span>
                </div>

                <!-- Cash Denominations Breakdown -->
                <div class="border-t border-dashed border-border mt-3 pt-3">
                    <?php if ($canEdit): ?>
                        <div class="no-print print:hidden flex items-center justify-between mb-2.5">
                            <span class="text-[11px] font-semibold uppercase tracking-wider text-text-muted">
                                Cash Denominations
                            </span>
                            <button
                                type="button"
                                onclick="openDenomModal()"
                                class="inline-flex items-center gap-1 rounded-md border border-border bg-background px-2.5 py-1 text-xs font-semibold text-text-primary hover:border-primary hover:text-primary transition-colors"
                            >
                                <i data-lucide="calculator" class="h-3.5 w-3.5"></i> Count Cash
                            </button>
                        </div>
                    <?php endif; ?>

                    <?php
                    $billTiers = [
                        1000 => (int) ($denominations['bills_1000'] ?? 0),
                        500  => (int) ($denominations['bills_500'] ?? 0),
                        200  => (int) ($denominations['bills_200'] ?? 0),
                        100  => (int) ($denominations['bills_100'] ?? 0),
                        50   => (int) ($denominations['bills_50'] ?? 0),
                        20   => (int) ($denominations['bills_20'] ?? 0),
                    ];
                    $denomCoins = (float) ($denominations['coins_amount'] ?? 0.0);
                    ?>
                    <div class="space-y-1.5 text-sm">
                        <?php foreach ($billTiers as $billVal => $pcs): ?>
                            <?php $lineTotal = $billVal * $pcs; ?>
                            <div class="flex items-center justify-between py-0.5">
                                <div class="flex items-center gap-2">
                                    <span class="font-semibold tabular-nums text-text-primary w-11"><?= $billVal ?></span>
                                    <?php if ($pcs > 0): ?>
                                        <span class="text-xs text-text-muted tabular-nums">× <?= number_format($pcs) ?></span>
                                    <?php endif; ?>
                                </div>
                                <span class="tabular-nums text-text-primary font-medium">
                                    <?= $pcs > 0 ? number_format($lineTotal, 2) : '' ?>
                                </span>
                            </div>
                        <?php endforeach; ?>

                        <div class="flex items-center justify-between py-0.5">
                            <span class="font-semibold text-text-primary">Coins</span>
                            <span class="tabular-nums text-text-primary font-medium">
                                <?= $denomCoins > 0 ? number_format($denomCoins, 2) : '' ?>
                            </span>
                        </div>
                    </div>

                    <div class="border-t-4 border-double border-border mt-3 pt-2.5 flex items-center justify-between">
                        <span class="text-base font-bold text-text-primary">Total</span>
                        <span class="text-lg font-extrabold tabular-nums text-text-primary">
                            ₱<?= number_format((float) ($denominations['total'] ?? 0), 2) ?>
                        </span>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php if ($canEdit): ?>
<!-- Add / Edit Note Modal -->
<div id="noteModal" class="no-print print:hidden fixed inset-0 z-50 hidden overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md bg-surface rounded-2xl shadow-2xl border border-border p-6">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <h3 id="noteModalTitle" class="text-lg font-bold text-text-primary">Add Numbered Note</h3>
            <button type="button" onclick="closeNoteModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form id="noteModalForm" action="<?= url('/inventory/monitor/notes') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <input type="hidden" name="return_to" value="<?= e($context) ?>">
            <input type="hidden" name="redirect_filter_type" value="<?= e($period['filter_type']) ?>">
            <input type="hidden" name="redirect_date" value="<?= e($period['date']) ?>">
            <input type="hidden" name="redirect_start_date" value="<?= e($period['start_date']) ?>">
            <input type="hidden" name="redirect_end_date" value="<?= e($period['end_date']) ?>">

            <div id="noteDateWrapper">
                <label for="note_date" class="block text-sm font-medium text-text-primary mb-1">Note Date</label>
                <input
                    type="date"
                    name="note_date"
                    id="note_date"
                    value="<?= e($period['end_date']) ?>"
                    required
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
                >
            </div>

            <div>
                <label for="note_content" class="block text-sm font-medium text-text-primary mb-1">Note Details</label>
                <textarea
                    name="content"
                    id="note_content"
                    rows="3"
                    required
                    placeholder="Enter monitoring note (automatically numbered in order)…"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
                ></textarea>
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-border">
                <button type="button" onclick="closeNoteModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">
                    Save Note
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Cash Denomination Count Modal -->
<?php $editDenom = $dayDenom ?? $denominations; ?>
<div id="denomModal" class="no-print print:hidden fixed inset-0 z-50 hidden overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md bg-surface rounded-2xl shadow-2xl border border-border p-6">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">Cash Denomination Count</h3>
                <p class="text-xs text-text-muted">Record actual physical bills & coins in drawer</p>
            </div>
            <button type="button" onclick="closeDenomModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/inventory/monitor/denominations') ?>" method="POST" class="mt-4 space-y-3">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <input type="hidden" name="return_to" value="<?= e($context) ?>">
            <input type="hidden" name="redirect_filter_type" value="<?= e($period['filter_type']) ?>">
            <input type="hidden" name="redirect_date" value="<?= e($period['date']) ?>">
            <input type="hidden" name="redirect_start_date" value="<?= e($period['start_date']) ?>">
            <input type="hidden" name="redirect_end_date" value="<?= e($period['end_date']) ?>">

            <div>
                <label for="count_date" class="block text-xs font-semibold uppercase tracking-wider text-text-muted mb-1">Count Date</label>
                <input
                    type="date"
                    name="count_date"
                    id="count_date"
                    value="<?= e($editDenom['count_date'] ?? $period['end_date']) ?>"
                    required
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
                >
            </div>

            <div class="border border-border rounded-xl divide-y divide-border overflow-hidden">
                <?php foreach ([1000, 500, 200, 100, 50, 20] as $b): ?>
                    <?php $fieldName = 'bills_' . $b; ?>
                    <div class="flex items-center justify-between px-3 py-2 bg-surface">
                        <span class="text-sm font-bold text-text-primary w-16">₱<?= number_format($b) ?></span>
                        <div class="flex items-center gap-2">
                            <span class="text-xs text-text-muted">×</span>
                            <input
                                type="number"
                                min="0"
                                step="1"
                                name="<?= $fieldName ?>"
                                data-bill="<?= $b ?>"
                                value="<?= (int) ($editDenom[$fieldName] ?? 0) ?>"
                                oninput="recalcDenomModal()"
                                class="denom-bill-input w-24 rounded-md border border-border bg-background px-2.5 py-1 text-right text-sm font-semibold tabular-nums text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
                            >
                        </div>
                        <span id="subtotal_<?= $b ?>" class="text-xs font-semibold tabular-nums text-text-muted w-24 text-right">
                            ₱0.00
                        </span>
                    </div>
                <?php endforeach; ?>

                <div class="flex items-center justify-between px-3 py-2 bg-surface">
                    <span class="text-sm font-bold text-text-primary w-16">Coins</span>
                    <div class="flex items-center gap-1">
                        <span class="text-xs text-text-muted">₱</span>
                        <input
                            type="number"
                            min="0"
                            step="0.01"
                            name="coins_amount"
                            id="denom_coins_input"
                            value="<?= number_format((float) ($editDenom['coins_amount'] ?? 0), 2, '.', '') ?>"
                            oninput="recalcDenomModal()"
                            class="w-28 rounded-md border border-border bg-background px-2.5 py-1 text-right text-sm font-semibold tabular-nums text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
                        >
                    </div>
                    <span id="subtotal_coins" class="text-xs font-semibold tabular-nums text-text-muted w-24 text-right">
                        ₱0.00
                    </span>
                </div>
            </div>

            <div class="flex items-center justify-between rounded-xl bg-background px-4 py-3 border border-border">
                <span class="text-sm font-bold text-text-primary">Computed Cash Total</span>
                <span id="denom_modal_total" class="text-lg font-extrabold tabular-nums text-primary">₱0.00</span>
            </div>

            <div class="flex items-center justify-end gap-3 pt-2">
                <button type="button" onclick="closeDenomModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">
                    Save Cash Count
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Add Store Coins Modal (Aligned with Reports `daily_coins` Table) -->
<div id="monitorCoinsModal" class="no-print print:hidden fixed inset-0 z-50 hidden overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md bg-surface rounded-2xl shadow-2xl border border-border p-6">
        <div class="flex items-center justify-between pb-4 border-b border-border">
            <div class="flex items-center gap-2.5">
                <div class="h-10 w-10 rounded-xl bg-amber-500/10 text-amber-600 flex items-center justify-center font-bold">
                    <i data-lucide="coins" class="h-5 w-5"></i>
                </div>
                <div>
                    <h3 class="text-lg font-bold text-text-primary">Add Store Coins</h3>
                    <p class="text-xs text-text-muted">Record change fund or coins inside store</p>
                </div>
            </div>
            <button type="button" onclick="closeMonitorCoinsModal()" class="text-text-muted hover:text-text-primary p-1.5 rounded-lg hover:bg-background transition-colors">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/inventory/monitor/coins') ?>" method="POST" class="mt-5 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <input type="hidden" name="return_to" value="<?= e($context) ?>">
            <input type="hidden" name="redirect_filter_type" value="<?= e($period['filter_type']) ?>">
            <input type="hidden" name="redirect_date" value="<?= e($period['date']) ?>">
            <input type="hidden" name="redirect_start_date" value="<?= e($period['start_date']) ?>">
            <input type="hidden" name="redirect_end_date" value="<?= e($period['end_date']) ?>">

            <div>
                <label for="monitor_coin_date" class="block text-sm font-medium text-text-primary mb-1">Date</label>
                <input
                    type="date"
                    name="coin_date"
                    id="monitor_coin_date"
                    value="<?= e($period['end_date'] ?: date('Y-m-d')) ?>"
                    required
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-amber-500 focus:ring-1 focus:ring-amber-500"
                >
            </div>

            <div>
                <label for="monitor_coin_amount" class="block text-sm font-medium text-text-primary mb-1">Coin Amount (₱)</label>
                <div class="relative rounded-lg shadow-sm">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                        <span class="text-text-muted sm:text-sm font-semibold">₱</span>
                    </div>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        name="amount"
                        id="monitor_coin_amount"
                        required
                        placeholder="0.00"
                        class="block w-full rounded-lg border border-border bg-background pl-8 pr-3 py-2 text-base font-semibold text-text-primary focus:border-amber-500 focus:ring-1 focus:ring-amber-500"
                    >
                </div>
            </div>

            <div>
                <label for="monitor_coin_notes" class="block text-sm font-medium text-text-primary mb-1">Description / Notes</label>
                <input
                    type="text"
                    name="notes"
                    id="monitor_coin_notes"
                    value="Coins for change"
                    placeholder="e.g., End of day coins, Sukli coins"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-amber-500 focus:ring-1 focus:ring-amber-500"
                >
            </div>

            <div class="mt-6 flex items-center justify-end gap-3 pt-4 border-t border-border">
                <button type="button" onclick="closeMonitorCoinsModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-amber-600 text-sm font-semibold text-white shadow hover:bg-amber-700 transition-colors flex items-center gap-2">
                    <i data-lucide="check" class="h-4 w-4"></i> Save Coins
                </button>
            </div>
        </form>

        <?php if (!empty($dailyCoins)): ?>
            <div class="mt-5 pt-4 border-t border-border">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-text-muted">Recorded Coins (This Period)</span>
                    <span class="text-xs font-bold text-amber-600 tabular-nums">+₱<?= number_format((float) $financial['coins'], 2) ?></span>
                </div>
                <div class="max-h-40 overflow-y-auto divide-y divide-border border border-border rounded-xl bg-background/50">
                    <?php foreach ($dailyCoins as $c): ?>
                        <div class="px-3 py-2 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium text-text-primary truncate">
                                    <?= e($c['notes'] ?: 'Coins for change') ?>
                                </div>
                                <div class="text-[11px] text-text-muted">
                                    <?= date('M j, Y', strtotime($c['coin_date'])) ?>
                                    <?php if (!empty($c['recorded_by_name'])): ?>
                                        · <?= e($c['recorded_by_name']) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 flex-shrink-0">
                                <span class="font-bold text-amber-600 tabular-nums">+₱<?= number_format((float) $c['amount'], 2) ?></span>
                                <form
                                    action="<?= url('/inventory/monitor/coins/' . (int) $c['id'] . '/delete') ?>"
                                    method="POST"
                                    onsubmit="return confirm('Delete this coin entry of ₱<?= number_format((float) $c['amount'], 2) ?>?');"
                                    class="inline"
                                >
                                    <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
                                    <input type="hidden" name="return_to" value="<?= e($context) ?>">
                                    <input type="hidden" name="redirect_filter_type" value="<?= e($period['filter_type']) ?>">
                                    <input type="hidden" name="redirect_date" value="<?= e($period['date']) ?>">
                                    <input type="hidden" name="redirect_start_date" value="<?= e($period['start_date']) ?>">
                                    <input type="hidden" name="redirect_end_date" value="<?= e($period['end_date']) ?>">
                                    <button
                                        type="submit"
                                        class="text-error hover:text-red-700 font-semibold px-1.5 py-0.5 rounded hover:bg-status-errorBg transition-colors"
                                        title="Delete coin entry"
                                    >
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Add Store Expense & Konsumo Modal (Aligned with `expenses` Table & ExpenseService) -->
<div id="monitorExpenseModal" class="no-print print:hidden fixed inset-0 z-50 hidden overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md bg-surface rounded-2xl shadow-2xl border border-border p-6">
        <div class="flex items-center justify-between pb-4 border-b border-border">
            <div class="flex items-center gap-2.5">
                <div class="h-10 w-10 rounded-xl bg-rose-500/10 text-rose-600 flex items-center justify-center font-bold">
                    <i data-lucide="receipt" class="h-5 w-5"></i>
                </div>
                <div>
                    <h3 class="text-lg font-bold text-text-primary">Record an Expense</h3>
                    <p class="text-xs text-text-muted">Log operating cash expense or internal Konsumo</p>
                </div>
            </div>
            <button type="button" onclick="closeMonitorExpenseModal()" class="text-text-muted hover:text-text-primary p-1.5 rounded-lg hover:bg-background transition-colors">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/inventory/monitor/expenses') ?>" method="POST" class="mt-5 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <input type="hidden" name="return_to" value="<?= e($context) ?>">
            <input type="hidden" name="redirect_filter_type" value="<?= e($period['filter_type']) ?>">
            <input type="hidden" name="redirect_date" value="<?= e($period['date']) ?>">
            <input type="hidden" name="redirect_start_date" value="<?= e($period['start_date']) ?>">
            <input type="hidden" name="redirect_end_date" value="<?= e($period['end_date']) ?>">

            <div>
                <label for="monitor_exp_description" class="block text-sm font-medium text-text-primary mb-1">Description</label>
                <input
                    type="text"
                    name="description"
                    id="monitor_exp_description"
                    required
                    placeholder="e.g., Labor, electricity, staff meal…"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                >
            </div>

            <div>
                <label for="monitor_exp_category" class="block text-sm font-medium text-text-primary mb-1">Category</label>
                <select
                    name="category"
                    id="monitor_exp_category"
                    onchange="onMonitorExpenseCategoryChange()"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                >
                    <option value="Utilities">Utilities</option>
                    <option value="Load">Load</option>
                    <option value="Food/Meal">Food/Meal</option>
                    <option value="Repackaging">Repackaging</option>
                    <option value="Transportation">Transportation</option>
                    <option value="Konsumo">Konsumo</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div id="monitor_konsumo_fields" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="monitor_rice_variant_id" class="block text-sm font-medium text-text-primary mb-1">Rice Variant</label>
                    <select
                        name="rice_variant_id"
                        id="monitor_rice_variant_id"
                        class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                    >
                        <option value="">Select Variant...</option>
                        <?php foreach ($activeVariants ?? [] as $av): ?>
                            <option value="<?= (int) $av['id'] ?>">
                                <?= e($av['name']) ?><?= !empty($av['unit']) ? ' (' . e($av['unit']) . ')' : '' ?> (<?= number_format((float) ($av['current_stock_cache'] ?? 0)) ?> left)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="monitor_rice_qty" class="block text-sm font-medium text-text-primary mb-1">Quantity Taken</label>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        name="rice_qty"
                        id="monitor_rice_qty"
                        placeholder="0"
                        class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                    >
                </div>
            </div>

            <div id="monitor_exp_amount_wrap">
                <label for="monitor_exp_amount" class="block text-sm font-medium text-text-primary mb-1">Amount (₱)</label>
                <div class="relative rounded-lg shadow-sm">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                        <span class="text-text-muted sm:text-sm font-semibold">₱</span>
                    </div>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        name="amount"
                        id="monitor_exp_amount"
                        required
                        placeholder="0.00"
                        class="block w-full rounded-lg border border-border bg-background pl-8 pr-3 py-2 text-base font-semibold text-text-primary focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                    >
                </div>
            </div>

            <div>
                <label for="monitor_exp_date" class="block text-sm font-medium text-text-primary mb-1">Date</label>
                <input
                    type="date"
                    name="expense_date"
                    id="monitor_exp_date"
                    value="<?= e($period['end_date'] ?: date('Y-m-d')) ?>"
                    required
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-rose-500 focus:ring-1 focus:ring-rose-500"
                >
            </div>

            <div class="mt-6 flex items-center justify-end gap-3 pt-4 border-t border-border">
                <button type="button" onclick="closeMonitorExpenseModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-rose-600 text-sm font-semibold text-white shadow hover:bg-rose-700 transition-colors flex items-center gap-2">
                    <i data-lucide="check" class="h-4 w-4"></i> Save Expense
                </button>
            </div>
        </form>

        <?php if (!empty($periodExpenses)): ?>
            <div class="mt-5 pt-4 border-t border-border">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-text-muted">Recorded Expenses (This Period)</span>
                    <span class="text-xs font-bold text-rose-600 tabular-nums">−₱<?= number_format((float) $financial['expenses'], 2) ?></span>
                </div>
                <div class="max-h-44 overflow-y-auto divide-y divide-border border border-border rounded-xl bg-background/50">
                    <?php foreach ($periodExpenses as $ex): ?>
                        <div class="px-3 py-2 flex items-center justify-between gap-2 text-xs">
                            <div class="min-w-0 flex-1">
                                <div class="font-medium text-text-primary truncate">
                                    <?= e($ex['description']) ?>
                                </div>
                                <div class="text-[11px] text-text-muted">
                                    <?= date('M j, Y', strtotime($ex['expense_date'])) ?> · <?= e($ex['category']) ?>
                                    <?php if (!empty($ex['rice_variant_id']) && !empty($ex['rice_qty'])): ?>
                                        · <span class="font-semibold text-warning">Konsumo: <?= $fmtQty((float) $ex['rice_qty']) ?> × <?= e($ex['rice_name'] ?? 'Rice') ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 flex-shrink-0">
                                <span class="font-bold text-rose-600 tabular-nums">
                                    <?= (float) $ex['amount'] > 0 ? '−₱' . number_format((float) $ex['amount'], 2) : '₱0.00' ?>
                                </span>
                                <form
                                    action="<?= url('/inventory/monitor/expenses/' . (int) $ex['id'] . '/delete') ?>"
                                    method="POST"
                                    onsubmit="return confirm('Delete this expense record?<?= !empty($ex['rice_variant_id']) ? ' (Konsumo stock will be restored automatically)' : '' ?>');"
                                    class="inline"
                                >
                                    <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
                                    <input type="hidden" name="return_to" value="<?= e($context) ?>">
                                    <input type="hidden" name="redirect_filter_type" value="<?= e($period['filter_type']) ?>">
                                    <input type="hidden" name="redirect_date" value="<?= e($period['date']) ?>">
                                    <input type="hidden" name="redirect_start_date" value="<?= e($period['start_date']) ?>">
                                    <input type="hidden" name="redirect_end_date" value="<?= e($period['end_date']) ?>">
                                    <button
                                        type="submit"
                                        class="text-error hover:text-red-700 font-semibold px-1.5 py-0.5 rounded hover:bg-status-errorBg transition-colors"
                                        title="Delete expense"
                                    >
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
function openMonitorExpenseModal() {
    const modal = document.getElementById('monitorExpenseModal');
    if (!modal) return;
    onMonitorExpenseCategoryChange();
    modal.classList.remove('hidden');
    setTimeout(function () {
        const input = document.getElementById('monitor_exp_description');
        if (input) input.focus();
        if (window.lucide) {
            lucide.createIcons();
        }
    }, 50);
}

function closeMonitorExpenseModal() {
    const modal = document.getElementById('monitorExpenseModal');
    if (modal) modal.classList.add('hidden');
}

function onMonitorExpenseCategoryChange() {
    const catSelect = document.getElementById('monitor_exp_category');
    const kFields = document.getElementById('monitor_konsumo_fields');
    const amtWrap = document.getElementById('monitor_exp_amount_wrap');
    const amtInput = document.getElementById('monitor_exp_amount');
    const varSelect = document.getElementById('monitor_rice_variant_id');
    const qtyInput = document.getElementById('monitor_rice_qty');
    const descInput = document.getElementById('monitor_exp_description');

    if (!catSelect) return;

    if (catSelect.value === 'Konsumo') {
        kFields.classList.remove('hidden');
        amtWrap.classList.add('hidden');
        amtInput.removeAttribute('required');
        amtInput.value = '0';
        if (varSelect) varSelect.setAttribute('required', 'required');
        if (qtyInput) qtyInput.setAttribute('required', 'required');
        if (descInput && descInput.value.trim() === '') {
            descInput.value = 'Store Konsumo';
        }
    } else {
        kFields.classList.add('hidden');
        amtWrap.classList.remove('hidden');
        if (amtInput.value === '0') amtInput.value = '';
        amtInput.setAttribute('required', 'required');
        if (varSelect) varSelect.removeAttribute('required');
        if (qtyInput) qtyInput.removeAttribute('required');
        if (descInput && descInput.value === 'Store Konsumo') {
            descInput.value = '';
        }
    }
}

function openMonitorCoinsModal() {
    const modal = document.getElementById('monitorCoinsModal');
    if (!modal) return;
    modal.classList.remove('hidden');
    setTimeout(function () {
        const input = document.getElementById('monitor_coin_amount');
        if (input) input.focus();
        if (window.lucide) {
            lucide.createIcons();
        }
    }, 50);
}

function closeMonitorCoinsModal() {
    const modal = document.getElementById('monitorCoinsModal');
    if (modal) modal.classList.add('hidden');
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeNoteModal();
        closeDenomModal();
        closeMonitorCoinsModal();
        closeMonitorExpenseModal();
    }
});

function openAddNoteModal() {
    document.getElementById('noteModalTitle').textContent = 'Add Numbered Note';
    document.getElementById('noteModalForm').action = '<?= url('/inventory/monitor/notes') ?>';
    document.getElementById('noteDateWrapper').classList.remove('hidden');
    document.getElementById('note_content').value = '';
    document.getElementById('noteModal').classList.remove('hidden');
    setTimeout(() => document.getElementById('note_content').focus(), 50);
}

function openEditNoteModal(noteId, currentContent) {
    document.getElementById('noteModalTitle').textContent = 'Edit Note';
    document.getElementById('noteModalForm').action = '<?= url('/inventory/monitor/notes/') ?>' + noteId + '/update';
    document.getElementById('noteDateWrapper').classList.add('hidden');
    document.getElementById('note_content').value = currentContent;
    document.getElementById('noteModal').classList.remove('hidden');
    setTimeout(() => document.getElementById('note_content').focus(), 50);
}

function closeNoteModal() {
    document.getElementById('noteModal').classList.add('hidden');
}

function openDenomModal() {
    recalcDenomModal();
    document.getElementById('denomModal').classList.remove('hidden');
}

function closeDenomModal() {
    document.getElementById('denomModal').classList.add('hidden');
}

function recalcDenomModal() {
    let total = 0;
    document.querySelectorAll('.denom-bill-input').forEach(function (input) {
        const bill = parseInt(input.getAttribute('data-bill'), 10) || 0;
        const pcs = Math.max(0, parseInt(input.value, 10) || 0);
        const sub = bill * pcs;
        total += sub;
        const el = document.getElementById('subtotal_' + bill);
        if (el) {
            el.textContent = '₱' + sub.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    });
    const coinsInput = document.getElementById('denom_coins_input');
    const coinsVal = Math.max(0, parseFloat(coinsInput ? coinsInput.value : '0') || 0);
    total += coinsVal;
    const coinsEl = document.getElementById('subtotal_coins');
    if (coinsEl) {
        coinsEl.textContent = '₱' + coinsVal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    const totEl = document.getElementById('denom_modal_total');
    if (totEl) {
        totEl.textContent = '₱' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
}
</script>
<?php endif; ?>
