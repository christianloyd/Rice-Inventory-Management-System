<?php
$isReportsContext = (($context ?? 'inventory') === 'reports');
$title = $isReportsContext ? 'Stock & Cash Monitor Report' : 'Inventory';
$baseRoute = $isReportsContext ? '/reports/monitor' : '/inventory';
$printRoute = $isReportsContext ? '/reports/monitor/print' : '/inventory/monitor/print';
ob_start();
?>

<!-- Top Navigation & Period Controls -->
<div class="no-print print:hidden flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
    <div>
        <p class="text-sm text-text-muted">
            Live database reconciliation of beginning stock, inbound deliveries, POS & delivery outflows, Konsumo, numbered notes, and cash count.
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($isReportsContext): ?>
            <a href="<?= url('/reports') ?>?filter_type=<?= e($period['filter_type']) ?>&start_date=<?= e($period['start_date']) ?>&end_date=<?= e($period['end_date']) ?>"
               class="inline-flex items-center rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors">
                <i data-lucide="arrow-left" class="mr-2 h-4 w-4 text-text-muted"></i>
                Back to Reports
            </a>
        <?php else: ?>
            <a href="<?= url('/inventory/movements') ?>"
               class="inline-flex items-center rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors">
                <i data-lucide="activity" class="mr-2 h-4 w-4 text-text-muted"></i>
                Global Ledger
            </a>
        <?php endif; ?>

        <a href="<?= url($printRoute) ?>?filter_type=<?= e($period['filter_type']) ?>&date=<?= e($period['date']) ?>&start_date=<?= e($period['start_date']) ?>&end_date=<?= e($period['end_date']) ?>"
           target="_blank"
           class="inline-flex items-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-hover transition-colors">
            <i data-lucide="printer" class="mr-2 h-4 w-4"></i>
            Print Monitor
        </a>
    </div>
</div>

<!-- Filter Bar (Daily / Weekly / Monthly / Custom) -->
<div class="no-print print:hidden bg-surface shadow-sm rounded-xl border border-border p-4 mb-6">
    <form action="<?= url($baseRoute) ?>" method="GET" id="monitorFilterForm" class="flex flex-col sm:flex-row sm:items-end gap-4 flex-wrap">
        <div>
            <label for="monitor_filter_type" class="block text-xs font-semibold uppercase tracking-wider text-text-muted mb-1">
                Monitoring Period
            </label>
            <select
                name="filter_type"
                id="monitor_filter_type"
                onchange="onMonitorPeriodChange()"
                class="block w-full sm:w-44 rounded-lg border border-border bg-background px-3 py-2 text-sm font-medium text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
            >
                <option value="daily" <?= $period['filter_type'] === 'daily' ? 'selected' : '' ?>>Daily (End of Day)</option>
                <option value="weekly" <?= $period['filter_type'] === 'weekly' ? 'selected' : '' ?>>Weekly (Mon–Sun)</option>
                <option value="monthly" <?= $period['filter_type'] === 'monthly' ? 'selected' : '' ?>>Monthly</option>
                <option value="custom" <?= $period['filter_type'] === 'custom' ? 'selected' : '' ?>>Custom Range</option>
            </select>
        </div>

        <div id="monitor_single_date_wrap" class="<?= $period['filter_type'] === 'custom' ? 'hidden' : '' ?>">
            <label for="monitor_date" class="block text-xs font-semibold uppercase tracking-wider text-text-muted mb-1">
                <?= $period['filter_type'] === 'daily' ? 'Select Date' : 'Reference Date' ?>
            </label>
            <input
                type="date"
                name="date"
                id="monitor_date"
                value="<?= e($period['date']) ?>"
                class="block w-full sm:w-44 rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
            >
        </div>

        <div id="monitor_custom_start_wrap" class="<?= $period['filter_type'] === 'custom' ? '' : 'hidden' ?>">
            <label for="monitor_start_date" class="block text-xs font-semibold uppercase tracking-wider text-text-muted mb-1">
                Start Date
            </label>
            <input
                type="date"
                name="start_date"
                id="monitor_start_date"
                value="<?= e($period['start_date']) ?>"
                class="block w-full sm:w-44 rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
            >
        </div>

        <div id="monitor_custom_end_wrap" class="<?= $period['filter_type'] === 'custom' ? '' : 'hidden' ?>">
            <label for="monitor_end_date" class="block text-xs font-semibold uppercase tracking-wider text-text-muted mb-1">
                End Date
            </label>
            <input
                type="date"
                name="end_date"
                id="monitor_end_date"
                value="<?= e($period['end_date']) ?>"
                class="block w-full sm:w-44 rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
            >
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="submit"
                class="inline-flex items-center justify-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-hover transition-colors"
            >
                <i data-lucide="filter" class="mr-1.5 h-4 w-4"></i> Apply
            </button>
            <a href="<?= url($baseRoute) ?>"
               class="inline-flex items-center justify-center rounded-lg border border-border bg-surface px-3 py-2 text-sm font-medium text-text-muted hover:bg-background hover:text-text-primary transition-colors">
                Today
            </a>
            <?php if (in_array($_SESSION['role'] ?? '', ['admin', 'staff'], true)): ?>
                <button
                    type="button"
                    onclick="openMonitorCoinsModal()"
                    class="inline-flex items-center justify-center rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-amber-700 transition-colors"
                >
                    <i data-lucide="coins" class="mr-1.5 h-4 w-4"></i> Add Coins
                </button>
                <button
                    type="button"
                    onclick="openMonitorExpenseModal()"
                    class="inline-flex items-center justify-center rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-rose-700 transition-colors"
                >
                    <i data-lucide="receipt" class="mr-1.5 h-4 w-4"></i> Add Expense
                </button>
            <?php endif; ?>
        </div>
    </form>
</div>

<script>
function onMonitorPeriodChange() {
    const type = document.getElementById('monitor_filter_type').value;
    const singleWrap = document.getElementById('monitor_single_date_wrap');
    const startWrap = document.getElementById('monitor_custom_start_wrap');
    const endWrap = document.getElementById('monitor_custom_end_wrap');

    if (type === 'custom') {
        singleWrap.classList.add('hidden');
        startWrap.classList.remove('hidden');
        endWrap.classList.remove('hidden');
    } else {
        singleWrap.classList.remove('hidden');
        startWrap.classList.add('hidden');
        endWrap.classList.add('hidden');
        document.getElementById('monitorFilterForm').submit();
    }
}
</script>

<?php
$interactive = true;
require __DIR__ . '/../partials/monitor-board.php';
?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/app.php';
?>
