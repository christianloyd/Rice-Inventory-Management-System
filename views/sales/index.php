<?php 
$title = "Sales Records";
ob_start(); 
?>

<div class="sm:flex sm:items-center">
    <div class="sm:flex-auto">
        <p class="text-sm text-text-muted">Browse historical sales transactions and issue refunds.</p>
    </div>
    <div class="mt-4 sm:mt-0 sm:ml-16 sm:flex-none flex items-center space-x-3">
        <a href="<?= url('/sales/exchange') ?>" class="inline-flex items-center justify-center rounded-md border border-border bg-surface px-4 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 sm:w-auto">
            <i data-lucide="refresh-cw" class="-ml-1 mr-2 h-5 w-5 text-blue-500"></i>
            Exchange Item
        </a>
        <a href="<?= url('/sales/create') ?>" class="inline-flex items-center justify-center rounded-md border border-transparent bg-primary px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 sm:w-auto">
            <i data-lucide="shopping-cart" class="-ml-1 mr-2 h-5 w-5"></i>
            New Sale (POS)
        </a>
    </div>
</div>

<!-- Search & Filter Bar -->
<form method="GET" action="<?= url('/sales') ?>" class="mt-6 flex flex-wrap items-center gap-3">
    <!-- Search Input -->
    <div class="relative min-w-[240px] flex-1">
        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
            <i data-lucide="search" class="h-4 w-4 text-text-muted"></i>
        </div>
        <input
            type="text"
            name="search"
            id="sales-search"
            value="<?= e($search) ?>"
            placeholder="Search invoice, customer, or cheque #…"
            autocomplete="off"
            class="block w-full rounded-lg border border-border bg-surface py-2 pl-10 pr-10 text-sm text-text-primary placeholder-text-muted shadow-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
        >
        <?php if ($search !== ''): ?>
        <a href="<?= url('/sales') ?>?status=<?= e($status) ?>&type=<?= e($type ?? 'all') ?>&date=<?= e($date ?? '') ?>"
           class="absolute inset-y-0 right-0 flex items-center pr-3 text-text-muted hover:text-text-primary"
           title="Clear search">
            <i data-lucide="x" class="h-4 w-4"></i>
        </a>
        <?php endif; ?>
    </div>

    <!-- Specific Date Filter -->
    <div class="relative">
        <input
            type="date"
            name="date"
            id="sales-date"
            value="<?= e($date ?? '') ?>"
            onchange="this.form.submit()"
            class="block rounded-lg border border-border bg-surface py-2 px-3 text-sm text-text-primary shadow-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
            title="Filter by specific date"
        >
    </div>

    <!-- Quick Daily / Today Filter Button -->
    <div>
        <?php 
        $todayDate = date('Y-m-d');
        $isTodayActive = (($date ?? '') === $todayDate);
        $todayUrl = $isTodayActive 
            ? url('/sales') . '?search=' . urlencode($search) . '&status=' . urlencode($status) . '&type=' . urlencode($type ?? 'all')
            : url('/sales') . '?date=' . $todayDate . '&search=' . urlencode($search) . '&status=' . urlencode($status) . '&type=' . urlencode($type ?? 'all');
        ?>
        <a href="<?= $todayUrl ?>"
           class="inline-flex items-center gap-1.5 rounded-lg border <?= $isTodayActive ? 'border-primary bg-primary text-white shadow' : 'border-border bg-surface text-text-primary hover:bg-background' ?> px-3 py-2 text-sm font-medium shadow-sm transition-colors whitespace-nowrap"
           title="<?= $isTodayActive ? 'Click to show all dates' : 'Filter to show only today’s sales' ?>">
            <i data-lucide="calendar" class="h-4 w-4"></i>
            <?= $isTodayActive ? 'Today’s Sales (Active)' : 'Today’s Sales' ?>
        </a>
    </div>

    <!-- Type Filter -->
    <div>
        <select name="type" id="sales-type" onchange="this.form.submit()" class="block rounded-lg border border-border bg-surface py-2 pl-3 pr-10 text-sm text-text-primary shadow-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary">
            <option value="all" <?= ($type ?? 'all') === 'all' ? 'selected' : '' ?>>All Types</option>
            <option value="cash" <?= ($type ?? 'all') === 'cash' ? 'selected' : '' ?>>Cash</option>
            <option value="cheque" <?= ($type ?? 'all') === 'cheque' ? 'selected' : '' ?>>Cheque</option>
            <option value="utang" <?= ($type ?? 'all') === 'utang' ? 'selected' : '' ?>>Utang (Credit)</option>
            <option value="tbt" <?= ($type ?? 'all') === 'tbt' ? 'selected' : '' ?>>To Be Taken (TBT)</option>
        </select>
    </div>

    <!-- Status Filter -->
    <div>
        <select name="status" id="sales-status" onchange="this.form.submit()" class="block rounded-lg border border-border bg-surface py-2 pl-3 pr-10 text-sm text-text-primary shadow-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary">
            <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All Statuses</option>
            <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
            <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
            <option value="exchanged" <?= $status === 'exchanged' ? 'selected' : '' ?>>Exchanged</option>
        </select>
    </div>
</form>

<?php if (!empty($date)): ?>
<!-- Daily Sales Summary Banner -->
<div class="mt-4 rounded-lg bg-surface border border-primary/30 p-4 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div class="flex items-center space-x-3">
        <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary/10 text-primary">
            <i data-lucide="calendar-check" class="h-5 w-5"></i>
        </div>
        <div>
            <div class="flex items-center gap-2">
                <h3 class="text-sm font-bold text-text-primary">
                    Daily Sales: <?= date('F j, Y', strtotime($date)) ?>
                </h3>
                <?php if ($date === date('Y-m-d')): ?>
                    <span class="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-800">TODAY</span>
                <?php endif; ?>
            </div>
            <p class="text-xs text-text-muted mt-0.5">
                Showing sales transactions specifically for this date.
            </p>
        </div>
    </div>
    <div class="flex items-center gap-6 divide-x divide-border">
        <div>
            <span class="block text-xs font-medium text-text-muted">Day's Net Revenue</span>
            <span class="text-lg font-bold text-primary">₱<?= number_format($totalAmountSum ?? 0, 2) ?></span>
        </div>
        <div class="pl-6">
            <span class="block text-xs font-medium text-text-muted">Transactions</span>
            <span class="text-lg font-bold text-text-primary"><?= $total ?></span>
        </div>
        <div class="pl-6">
            <a href="<?= url('/sales') ?>?search=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&type=<?= urlencode($type ?? 'all') ?>" 
               class="inline-flex items-center rounded-md border border-border bg-background px-2.5 py-1.5 text-xs font-medium text-text-muted hover:text-text-primary hover:bg-surface transition-colors shadow-sm"
               title="Clear date filter to see all historical records">
                <i data-lucide="x" class="h-3.5 w-3.5 mr-1 text-text-muted"></i>
                All Dates
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($search !== '' || $status !== 'all' || ($type ?? 'all') !== 'all' || !empty($date)): ?>
<p class="mt-2 text-xs text-text-muted">
    <?= $total ?> result<?= $total !== 1 ? 's' : '' ?> found.
</p>
<?php endif; ?>

<div class="mt-4 flex flex-col">
    <div class="-my-2 -mx-4 overflow-x-auto sm:-mx-6 lg:-mx-8">
        <div class="inline-block min-w-full py-2 align-middle md:px-6 lg:px-8">
            <div class="overflow-hidden shadow ring-1 ring-black ring-opacity-5 md:rounded-lg">
                <?php if (empty($sales) && $search === '' && $status === 'all' && ($type ?? 'all') === 'all' && empty($date)): ?>
                    <?php 
                        $title = "No sales records";
                        $message = "You haven't processed any sales yet.";
                        $icon = 'banknote';
                        require __DIR__ . '/../partials/empty-state.php'; 
                    ?>
                <?php elseif (empty($sales)): ?>
                    <div class="flex flex-col items-center justify-center py-16 text-text-muted">
                        <i data-lucide="search-x" class="h-10 w-10 mb-3 opacity-40"></i>
                        <p class="text-sm font-medium">No sales match your filters.</p>
                        <a href="<?= url('/sales') ?>" class="mt-2 text-xs text-primary hover:underline">Clear all filters</a>
                    </div>
                <?php else: ?>
                <table class="min-w-full divide-y divide-border">
                    <thead class="bg-background">
                        <tr>
                            <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-text-primary sm:pl-6">Invoice</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Date / Cashier</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Customer</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Payment / Type</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Total Amount</th>
                            <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Status</th>
                            <th scope="col" class="relative py-3.5 pl-3 pr-4 sm:pr-6">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        <?php foreach($sales as $row): ?>
                            <tr class="hover:bg-background/50 transition-colors">
                                <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm font-mono font-medium text-text-primary sm:pl-6">
                                    <?= e($row['transaction_no']) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-text-muted">
                                    <?= e($row['created_at']) ?>
                                    <div class="text-xs text-text-muted mt-1">by <?= e($row['cashier_name'] ?? 'System') ?></div>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-text-primary">
                                    <?= e($row['customer_name'] ?: 'Walk-in') ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm">
                                    <div class="flex flex-wrap gap-1 items-center">
                                        <?php if (($row['payment_method'] ?? '') === 'cheque'): ?>
                                            <div class="flex flex-col">
                                                <span class="inline-flex items-center gap-1 rounded bg-purple-50 px-2 py-0.5 text-xs font-semibold text-purple-700 ring-1 ring-inset ring-purple-600/20">
                                                    <i data-lucide="file-check-2" class="h-3 w-3 text-purple-600"></i>
                                                    Cheque
                                                </span>
                                                <?php if (!empty($row['cheque_number'])): ?>
                                                    <span class="text-[11px] font-mono font-semibold text-purple-700 mt-0.5" title="Cheque Number"><?= e($row['cheque_number']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="inline-flex items-center rounded bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                Cash
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($row['has_utang'])): ?>
                                            <span class="inline-flex items-center rounded bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700 ring-1 ring-inset ring-amber-600/20">
                                                Utang
                                            </span>
                                        <?php endif; ?>

                                        <?php if (!empty($row['has_tbt'])): ?>
                                            <span class="inline-flex items-center rounded bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-700 ring-1 ring-inset ring-blue-700/20">
                                                TBT
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm font-semibold text-text-primary">
                                    ₱<?= number_format($row['total_amount'], 2) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm">
                                    <?php if($row['status'] === 'completed'): ?>
                                        <span class="inline-flex rounded-full bg-status-successBg px-2 py-0.5 text-xs font-semibold leading-5 text-success">Completed</span>
                                    <?php elseif($row['status'] === 'exchanged'): ?>
                                        <span class="inline-flex rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold leading-5 text-blue-800">Exchanged</span>
                                    <?php else: ?>
                                        <span class="inline-flex rounded-full bg-status-cancelBg px-2 py-0.5 text-xs font-semibold leading-5 text-error">Cancelled</span>
                                    <?php endif; ?>
                                </td>
                                <td class="relative whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm font-medium sm:pr-6">
                                    <a href="<?= url('/sales/' . $row['id']) ?>" class="group inline-flex items-center text-primary hover:text-primary-hover">
                                        <i data-lucide="eye" class="mr-1.5 h-4 w-4 text-primary group-hover:text-primary-hover"></i>
                                        View Receipt
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($pages > 1): ?>
<!-- Pagination Bar -->
<div class="mt-4 flex items-center justify-between">
    <p class="text-sm text-text-muted">
        Showing
        <span class="font-medium text-text-primary"><?= (($page - 1) * 10) + 1 ?></span>–<span class="font-medium text-text-primary"><?= min($page * 10, $total) ?></span>
        of <span class="font-medium text-text-primary"><?= $total ?></span> records
    </p>

    <nav class="flex items-center gap-1" aria-label="Pagination">
        <?php
        // Build base query string preserving search & status & type & date
        $qs = '';
        if ($search !== '') $qs .= '&search=' . urlencode($search);
        if ($status !== 'all') $qs .= '&status=' . urlencode($status);
        if (($type ?? 'all') !== 'all') $qs .= '&type=' . urlencode($type);
        if (!empty($date)) $qs .= '&date=' . urlencode($date);
        $pageUrl = fn(int $p) => url('/sales') . '?page=' . $p . $qs;
        ?>

        <!-- Prev -->
        <?php if ($page > 1): ?>
        <a href="<?= $pageUrl($page - 1) ?>"
           class="inline-flex items-center gap-1 rounded-md border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background transition-colors">
            <i data-lucide="chevron-left" class="h-4 w-4"></i> Prev
        </a>
        <?php else: ?>
        <span class="inline-flex items-center gap-1 rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-text-muted opacity-50 cursor-not-allowed">
            <i data-lucide="chevron-left" class="h-4 w-4"></i> Prev
        </span>
        <?php endif; ?>

        <!-- Page numbers -->
        <?php
        $start = max(1, $page - 3);
        $end   = min($pages, $page + 3);
        if ($start > 1): ?>
            <a href="<?= $pageUrl(1) ?>" class="inline-flex items-center rounded-md border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background transition-colors">1</a>
            <?php if ($start > 2): ?><span class="px-1 text-text-muted text-sm">…</span><?php endif; ?>
        <?php endif; ?>

        <?php for ($p = $start; $p <= $end; $p++): ?>
            <?php if ($p === $page): ?>
            <span class="inline-flex items-center rounded-md border border-primary bg-primary px-3 py-1.5 text-sm font-semibold text-white"><?= $p ?></span>
            <?php else: ?>
            <a href="<?= $pageUrl($p) ?>" class="inline-flex items-center rounded-md border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background transition-colors"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>

        <?php if ($end < $pages): ?>
            <?php if ($end < $pages - 1): ?><span class="px-1 text-text-muted text-sm">…</span><?php endif; ?>
            <a href="<?= $pageUrl($pages) ?>" class="inline-flex items-center rounded-md border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background transition-colors"><?= $pages ?></a>
        <?php endif; ?>

        <!-- Next -->
        <?php if ($page < $pages): ?>
        <a href="<?= $pageUrl($page + 1) ?>"
           class="inline-flex items-center gap-1 rounded-md border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background transition-colors">
            Next <i data-lucide="chevron-right" class="h-4 w-4"></i>
        </a>
        <?php else: ?>
        <span class="inline-flex items-center gap-1 rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-text-muted opacity-50 cursor-not-allowed">
            Next <i data-lucide="chevron-right" class="h-4 w-4"></i>
        </span>
        <?php endif; ?>
    </nav>
</div>
<?php elseif (empty($sales)): ?>
<!-- Empty space since there's already an empty state shown -->
<?php else: ?>
<!-- Single page — just show count -->
<p class="mt-3 text-xs text-text-muted"><?= $total ?> record<?= $total !== 1 ? 's' : '' ?> total</p>
<?php endif; ?>

<script>
// Auto-submit search form on typed input (with debounce)
(function () {
    const input = document.getElementById('sales-search');
    if (!input) return;
    let timer;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(() => input.closest('form').submit(), 400);
    });
})();
</script>

<?php 
$content = ob_get_clean();
require __DIR__ . '/../layouts/app.php'; 
?>
