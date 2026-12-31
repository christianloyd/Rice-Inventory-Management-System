<?php
$title = "TBT Monitoring";
$viewMode = $viewMode ?? 'customers';
$search = $search ?? '';
$canWrite = in_array($_SESSION['role'] ?? '', ['admin', 'staff'], true);
$fmtQty = static function (float $val): string {
    if (floor($val) == $val) {
        return number_format($val, 0);
    }
    return rtrim(rtrim(number_format($val, 2), '0'), '.');
};
ob_start();
?>

<!-- Header -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
        <p class="text-sm text-text-muted">
            Manage unique TBT customer accounts, personal custody &amp; pickup ledgers, and item release history.
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($canWrite): ?>
            <button
                type="button"
                onclick="openNewTbtCustomerModal()"
                class="inline-flex items-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-hover transition-colors"
            >
                <i data-lucide="user-plus" class="h-4 w-4 mr-1.5"></i> New TBT Customer
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- TBT KPI Summary Strip -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-6">
    <div class="rounded-xl bg-surface border border-border p-4 shadow-sm flex items-center gap-4">
        <div class="h-11 w-11 rounded-xl bg-primary/10 text-primary flex items-center justify-center flex-shrink-0">
            <i data-lucide="users" class="h-5 w-5"></i>
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">Customers Pending Pickup</p>
            <p class="text-xl font-bold text-text-primary tabular-nums"><?= number_format((int) ($kpiPendingCustomers ?? 0)) ?></p>
        </div>
    </div>

    <div class="rounded-xl bg-surface border border-border p-4 shadow-sm flex items-center gap-4">
        <div class="h-11 w-11 rounded-xl bg-status-infoBg text-info flex items-center justify-center flex-shrink-0">
            <i data-lucide="clock" class="h-5 w-5"></i>
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">Pending TBT Line Items</p>
            <p class="text-xl font-bold text-info tabular-nums"><?= number_format((int) ($kpiPendingItems ?? 0)) ?></p>
        </div>
    </div>

    <div class="rounded-xl bg-surface border border-border p-4 shadow-sm flex items-center gap-4">
        <div class="h-11 w-11 rounded-xl bg-status-warningBg text-warning flex items-center justify-center flex-shrink-0">
            <i data-lucide="package" class="h-5 w-5"></i>
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">Total Sacks in Store Custody</p>
            <p class="text-xl font-extrabold text-warning tabular-nums"><?= $fmtQty((float) ($kpiPendingSacks ?? 0)) ?> sacks</p>
        </div>
    </div>
</div>

<!-- View Switcher Tabs: Unique Customers vs All TBT Item History -->
<div class="mt-6 border-b border-border flex items-center gap-6">
    <a href="<?= url('/tbt?view=customers' . ($search ? '&search=' . urlencode($search) : '')) ?>"
       class="pb-3 text-sm font-semibold border-b-2 transition-colors flex items-center gap-2 <?= $viewMode === 'customers' ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:text-text-primary' ?>">
        <i data-lucide="book-user" class="h-4 w-4"></i>
        Unique Customers (TBT Ledgers)
    </a>
    <a href="<?= url('/tbt?view=history' . ($search ? '&search=' . urlencode($search) : '')) ?>"
       class="pb-3 text-sm font-semibold border-b-2 transition-colors flex items-center gap-2 <?= $viewMode === 'history' ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:text-text-primary' ?>">
        <i data-lucide="list" class="h-4 w-4"></i>
        All TBT Item History
    </a>
</div>

<?php if ($viewMode === 'customers'): ?>
    <?php $cStatus = $custStatus ?? 'pending'; ?>
    <!-- Filter & Search Bar for Unique TBT Customers -->
    <div class="mt-5 flex flex-col md:flex-row gap-4 justify-between items-center bg-surface p-4 rounded-xl border border-border shadow-sm">
        <div class="flex space-x-1 bg-background p-1 rounded-lg border border-border">
            <a href="<?= url('/tbt?view=customers&status=pending' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $cStatus === 'pending' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                Pending Pickup
            </a>
            <a href="<?= url('/tbt?view=customers&status=released' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $cStatus === 'released' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                Fully Released (0 left)
            </a>
            <a href="<?= url('/tbt?view=customers&status=all' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $cStatus === 'all' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                All Customers
            </a>
        </div>

        <form action="<?= url('/tbt') ?>" method="GET" class="flex w-full md:w-auto">
            <input type="hidden" name="view" value="customers">
            <input type="hidden" name="status" value="<?= e($cStatus) ?>">
            <div class="relative flex-grow">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <i data-lucide="search" class="h-4 w-4 text-text-muted"></i>
                </div>
                <input
                    type="text"
                    name="search"
                    value="<?= e($search) ?>"
                    placeholder="Search customer or phone…"
                    class="block w-full rounded-l-lg border border-border bg-background pl-9 pr-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary"
                >
            </div>
            <button type="submit" class="inline-flex items-center rounded-r-lg border border-l-0 border-border bg-background px-4 py-2 text-sm font-medium text-text-primary hover:bg-surface">
                Search
            </button>
        </form>
    </div>

    <!-- Unique TBT Customers Table -->
    <div class="mt-5 overflow-hidden shadow-sm border border-border rounded-xl bg-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-background">
                    <tr>
                        <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-xs font-bold uppercase tracking-wider text-text-muted sm:pl-6">Customer</th>
                        <th scope="col" class="px-3 py-3.5 text-center text-xs font-bold uppercase tracking-wider text-text-muted">Pending Items</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-xs font-bold uppercase tracking-wider text-text-muted">Total Reserved</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-xs font-bold uppercase tracking-wider text-text-muted">Total Released</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-xs font-bold uppercase tracking-wider text-text-muted">Still Pending</th>
                        <th scope="col" class="py-3.5 pl-3 pr-4 text-right text-xs font-bold uppercase tracking-wider text-text-muted sm:pr-6">Ledger</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-surface">
                    <?php if (empty($customers)): ?>
                        <tr>
                            <td colspan="6" class="py-10 text-center text-sm text-text-muted">
                                No TBT customer accounts found for this filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($customers as $c): ?>
                            <tr class="hover:bg-background/50 transition-colors">
                                <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm sm:pl-6">
                                    <a href="<?= url('/tbt/customers/' . (int) $c['id']) ?>" class="font-bold text-text-primary hover:text-primary hover:underline text-base">
                                        <?= e($c['name']) ?>
                                    </a>
                                    <div class="text-xs text-text-muted mt-0.5">
                                        <?= !empty($c['phone']) ? e($c['phone']) : 'No phone' ?>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-center">
                                    <?php if ($c['pending_items_count'] > 0): ?>
                                        <span class="inline-flex items-center rounded-full bg-status-warningBg px-2.5 py-0.5 text-xs font-semibold text-warning">
                                            <?= (int) $c['pending_items_count'] ?> pending
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center rounded-full bg-status-successBg px-2.5 py-0.5 text-xs font-semibold text-success">
                                            All Released
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-right font-semibold tabular-nums text-text-primary">
                                    <?= $fmtQty((float) $c['total_reserved']) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-right font-semibold tabular-nums text-success">
                                    <?= $fmtQty((float) $c['total_released']) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-right font-extrabold tabular-nums <?= $c['pending_sacks'] > 0 ? 'text-warning' : 'text-text-muted' ?>">
                                    <?= $fmtQty((float) $c['pending_sacks']) ?>
                                </td>
                                <td class="whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm sm:pr-6">
                                    <a href="<?= url('/tbt/customers/' . (int) $c['id']) ?>"
                                       class="inline-flex items-center gap-1.5 rounded-lg bg-primary px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-primary-hover transition-colors">
                                        <i data-lucide="book-open" class="h-3.5 w-3.5"></i>
                                        View Ledger
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pages > 1): ?>
        <div class="mt-4 flex items-center justify-between bg-surface border border-border px-4 py-3 rounded-xl shadow-sm">
            <p class="text-sm text-text-muted">
                Page <span class="font-semibold text-text-primary"><?= $page ?></span> of <span class="font-semibold text-text-primary"><?= $pages ?></span>
                (<?= $total ?> unique customers)
            </p>
            <div class="flex items-center gap-2">
                <?php $qs = '&view=customers&status=' . urlencode($cStatus) . ($search ? '&search=' . urlencode($search) : ''); ?>
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?><?= $qs ?>" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background">Prev</a>
                <?php endif; ?>
                <?php if ($page < $pages): ?>
                    <a href="?page=<?= $page + 1 ?><?= $qs ?>" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background">Next</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

<?php else: ?>
    <?php $currentStatus = $filters['status'] ?? 'pending_pickup'; ?>
    <!-- Existing Per-Item TBT History Filter Bar -->
    <div class="mt-5 flex flex-col md:flex-row gap-4 justify-between items-center bg-surface p-4 rounded-xl border border-border shadow-sm">
        <div class="flex space-x-1 bg-background p-1 rounded-lg border border-border">
            <a href="<?= url('/tbt?view=history&status=pending_pickup' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $currentStatus === 'pending_pickup' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                <i data-lucide="clock" class="inline-block h-4 w-4 mr-1 mb-0.5"></i> Pending
            </a>
            <a href="<?= url('/tbt?view=history&status=released' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $currentStatus === 'released' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                <i data-lucide="check-circle" class="inline-block h-4 w-4 mr-1 mb-0.5"></i> Released
            </a>
            <a href="<?= url('/tbt?view=history&status=all' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $currentStatus === 'all' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                <i data-lucide="layers" class="inline-block h-4 w-4 mr-1 mb-0.5"></i> All
            </a>
        </div>

        <form action="<?= url('/tbt') ?>" method="GET" class="flex w-full md:w-auto">
            <input type="hidden" name="view" value="history">
            <input type="hidden" name="status" value="<?= e($currentStatus) ?>">
            <div class="relative flex-grow">
                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                    <i data-lucide="search" class="h-4 w-4 text-text-muted"></i>
                </div>
                <input type="text" name="search" value="<?= e($search) ?>" placeholder="Search customer or invoice…" class="block w-full rounded-l-lg border border-border bg-background pl-9 pr-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <button type="submit" class="inline-flex items-center rounded-r-lg border border-l-0 border-border bg-background px-4 py-2 text-sm font-medium text-text-primary hover:bg-surface">
                Search
            </button>
        </form>
    </div>

    <div id="alertContainer" class="mt-4 hidden"></div>

    <!-- Existing All TBT Item History Table (with clickable customer links to TBT Ledger) -->
    <div class="mt-5 overflow-hidden shadow-sm border border-border rounded-xl bg-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-background">
                    <tr>
                        <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-text-primary sm:pl-6">Customer</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Variant</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Reserved</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Released</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Still Pending</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Date Purchased</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Date Released</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Status</th>
                        <th scope="col" class="relative py-3.5 pl-3 pr-4 sm:pr-6"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-surface" id="tbtTableBody">
                    <?php foreach ($records as $rec): ?>
                        <tr id="row-<?= $rec['id'] ?>" class="hover:bg-background/40 transition-colors">
                            <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm sm:pl-6">
                                <?php if (!empty($rec['tbt_customer_id'])): ?>
                                    <a href="<?= url('/tbt/customers/' . (int) $rec['tbt_customer_id']) ?>" class="font-bold text-primary hover:underline">
                                        <?= e($rec['canonical_customer_name'] ?: $rec['customer_name']) ?>
                                    </a>
                                <?php else: ?>
                                    <div class="font-medium text-text-primary"><?= e($rec['customer_name']) ?></div>
                                <?php endif; ?>
                                <div class="text-text-muted text-xs"><?= e($rec['canonical_phone'] ?: ($rec['contact_number'] ?: 'No contact')) ?></div>
                                <div class="text-text-muted text-xs font-mono">
                                    <?= e(\App\Services\DebtorService::formatSaleInvoiceNo($rec)) ?>
                                </div>
                                <?php if (!empty($rec['sale_remark']) && $rec['sale_remark'] === 'utang'): ?>
                                    <span class="inline-flex mt-1 rounded-full bg-status-errorBg px-2 py-0.5 text-[11px] font-semibold text-error">Utang-linked</span>
                                <?php else: ?>
                                    <span class="inline-flex mt-1 rounded-full bg-status-infoBg px-2 py-0.5 text-[11px] font-semibold text-info">TBT</span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-text-primary">
                                <?= e($rec['variant_name']) ?><?= !empty($rec['variant_unit']) ? ' (' . e($rec['variant_unit']) . ')' : '' ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm font-bold text-text-primary tabular-nums">
                                <?= $fmtQty((float) ($rec['quantity_reserved'] ?: $rec['quantity'])) ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm font-semibold text-success tabular-nums">
                                <?= $fmtQty((float) ($rec['quantity_released'] ?? 0)) ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm font-semibold tabular-nums <?= (float) ($rec['quantity_still_pending'] ?? 0) > 0 ? 'text-warning' : 'text-text-muted' ?>">
                                <?= $fmtQty((float) ($rec['quantity_still_pending'] ?? 0)) ?>
                                <?php if ($rec['status'] === 'pending_pickup' && $rec['days_pending'] > 7): ?>
                                    <div class="text-xs text-error font-bold"><?= (int) $rec['days_pending'] ?> days pending!</div>
                                <?php elseif ($rec['status'] === 'pending_pickup'): ?>
                                    <div class="text-xs text-text-muted"><?= (int) $rec['days_pending'] ?> day(s)</div>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-text-primary">
                                <?php
                                $baseDate = !empty($rec['sale_date']) ? date('Y-m-d', strtotime($rec['sale_date'])) : date('Y-m-d', strtotime($rec['recorded_at']));
                                $baseTime = !empty($rec['sale_created_at']) ? date('h:i A', strtotime($rec['sale_created_at'])) : date('h:i A', strtotime($rec['recorded_at']));
                                ?>
                                <div><?= e($baseDate . ' ' . $baseTime) ?></div>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-text-primary">
                                <?php if (!empty($rec['released_at'])): ?>
                                    <div><?= e(date('Y-m-d', strtotime($rec['released_at']))) ?></div>
                                    <div class="text-text-muted text-xs"><?= e(date('h:i A', strtotime($rec['released_at']))) ?></div>
                                <?php else: ?>
                                    <span class="text-text-muted text-xs italic">Not released</span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm">
                                <?php if ($rec['status'] === 'released'): ?>
                                    <span class="inline-flex rounded-full bg-status-successBg px-2.5 py-0.5 text-xs font-semibold text-success">Fully Released</span>
                                <?php else: ?>
                                    <span class="inline-flex rounded-full bg-status-warningBg px-2.5 py-0.5 text-xs font-semibold text-warning">Pending</span>
                                <?php endif; ?>
                            </td>
                            <td class="relative whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm font-medium sm:pr-6">
                                <div class="inline-flex items-center gap-2">
                                    <?php if (!empty($rec['tbt_customer_id'])): ?>
                                        <a href="<?= url('/tbt/customers/' . (int) $rec['tbt_customer_id']) ?>" class="text-xs font-semibold text-primary hover:underline">
                                            Ledger
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($rec['status'] === 'pending_pickup' && $canWrite): ?>
                                        <button onclick="openReleaseModal(<?= (int) $rec['id'] ?>, <?= (float) ($rec['quantity_still_pending'] ?? $rec['quantity']) ?>)"
                                                class="inline-flex items-center justify-center rounded-md border border-transparent bg-primary px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-primary-hover">
                                            <i data-lucide="check" class="h-3.5 w-3.5 mr-1"></i> Release
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($records)): ?>
                        <tr><td colspan="9" class="py-8 text-center text-sm text-text-muted">No TBT records found for this view.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pages > 1): ?>
        <div class="mt-4 flex items-center justify-between bg-surface border border-border px-4 py-3 rounded-xl shadow-sm">
            <p class="text-sm text-text-muted">
                Page <span class="font-semibold text-text-primary"><?= $page ?></span> of <span class="font-semibold text-text-primary"><?= $pages ?></span>
                (Total: <?= $total ?> items)
            </p>
            <div class="flex items-center gap-2">
                <?php $qs = '&view=history&status=' . urlencode($currentStatus) . ($search ? '&search=' . urlencode($search) : ''); ?>
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?><?= $qs ?>" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background">Prev</a>
                <?php endif; ?>
                <?php if ($page < $pages): ?>
                    <a href="?page=<?= $page + 1 ?><?= $qs ?>" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background">Next</a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <form id="csrfForm" class="hidden">
        <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
    </form>

    <!-- Partial Release Modal for History Tab -->
    <div id="releaseModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="relative w-full max-w-sm rounded-2xl bg-surface border border-border p-6 shadow-2xl">
            <h3 class="text-lg font-bold text-text-primary">Release TBT Item</h3>
            <p class="text-xs text-text-muted mt-1 mb-4">
                Enter the quantity to release now. Max remaining: <span id="modalMaxQty" class="font-bold text-text-primary"></span>.
            </p>
            <label for="releaseQty" class="block text-sm font-medium text-text-primary mb-1">Quantity Taken Now</label>
            <input type="number" step="0.01" min="0.01" id="releaseQty" class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm font-semibold text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            <input type="hidden" id="releaseTbtId">
            <div class="mt-5 flex items-center justify-end gap-3 pt-4 border-t border-border">
                <button type="button" onclick="closeReleaseModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">Cancel</button>
                <button type="button" onclick="submitRelease()" id="btnSubmitRelease" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">Release</button>
            </div>
        </div>
    </div>

    <script>const AppUrl = "<?= rtrim(url(''), '/') ?>";</script>
    <script src="<?= url('/assets/js/tbt-monitor.js') ?>?v=<?= filemtime(base_path('public/assets/js/tbt-monitor.js')) ?>"></script>
<?php endif; ?>

<?php if ($canWrite): ?>
<!-- New TBT Customer Profile Modal -->
<div id="newTbtCustomerModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">New TBT Customer Account</h3>
                <p class="text-xs text-text-muted">Duplicate names are automatically matched to existing accounts</p>
            </div>
            <button type="button" onclick="closeNewTbtCustomerModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/tbt/customers') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <div>
                <label for="new_tbtc_name" class="block text-sm font-medium text-text-primary mb-1">Customer Name <span class="text-error">*</span></label>
                <input type="text" name="name" id="new_tbtc_name" required placeholder="e.g. Mang Tonyo"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div>
                <label for="new_tbtc_phone" class="block text-sm font-medium text-text-primary mb-1">Phone Number (optional)</label>
                <input type="text" name="phone" id="new_tbtc_phone" placeholder="e.g. 0917-123-4567"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div>
                <label for="new_tbtc_notes" class="block text-sm font-medium text-text-primary mb-1">Notes (optional)</label>
                <input type="text" name="notes" id="new_tbtc_notes" placeholder="Optional customer note"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-border">
                <button type="button" onclick="closeNewTbtCustomerModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">Open Ledger</button>
            </div>
        </form>
    </div>
</div>
<script>
function openNewTbtCustomerModal() {
    document.getElementById('newTbtCustomerModal').classList.remove('hidden');
    setTimeout(() => document.getElementById('new_tbtc_name').focus(), 50);
}
function closeNewTbtCustomerModal() {
    document.getElementById('newTbtCustomerModal').classList.add('hidden');
}
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/app.php';
?>
