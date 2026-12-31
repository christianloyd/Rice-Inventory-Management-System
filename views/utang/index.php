<?php
$title = "Utang & Accounts Receivable";
$viewMode = $viewMode ?? 'debtors';
$search = $search ?? '';
$canWrite = in_array($_SESSION['role'] ?? '', ['admin', 'staff'], true);
ob_start();
?>

<!-- Header & View Mode Switcher -->
<div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
        <p class="text-sm text-text-muted">
            Manage unique debtor accounts, personal Account Receivable Ledgers, and credit invoice history.
        </p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($canWrite): ?>
            <button
                type="button"
                onclick="openNewDebtorModal()"
                class="inline-flex items-center rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-hover transition-colors"
            >
                <i data-lucide="user-plus" class="h-4 w-4 mr-1.5"></i> New Customer
            </button>
        <?php endif; ?>
        <a href="<?= url('/utang/print') ?>?status=<?= e($viewMode === 'history' ? ($filters['status'] ?? 'outstanding') : '') ?><?= $search ? '&search=' . urlencode($search) : '' ?>"
           target="_blank"
           class="inline-flex items-center rounded-lg border border-border bg-surface px-4 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors">
            <i data-lucide="printer" class="h-4 w-4 mr-1.5 text-text-muted"></i> Print All Invoices
        </a>
    </div>
</div>

<!-- Receivable KPI Summary Cards -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-6">
    <div class="rounded-xl bg-surface border border-border p-4 shadow-sm flex items-center gap-4">
        <div class="h-11 w-11 rounded-xl bg-primary/10 text-primary flex items-center justify-center flex-shrink-0">
            <i data-lucide="users" class="h-5 w-5"></i>
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">Active Debtors</p>
            <p class="text-xl font-bold text-text-primary tabular-nums"><?= number_format((int) ($kpiActiveDebtors ?? 0)) ?></p>
        </div>
    </div>

    <div class="rounded-xl bg-surface border border-border p-4 shadow-sm flex items-center gap-4">
        <div class="h-11 w-11 rounded-xl bg-status-warningBg text-warning flex items-center justify-center flex-shrink-0">
            <i data-lucide="file-spreadsheet" class="h-5 w-5"></i>
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">Unpaid Invoices</p>
            <p class="text-xl font-bold text-warning tabular-nums"><?= number_format((int) ($kpiUnpaidInvoices ?? 0)) ?></p>
        </div>
    </div>

    <div class="rounded-xl bg-surface border border-border p-4 shadow-sm flex items-center gap-4">
        <div class="h-11 w-11 rounded-xl bg-status-errorBg text-error flex items-center justify-center flex-shrink-0">
            <i data-lucide="wallet" class="h-5 w-5"></i>
        </div>
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">Total Accounts Receivable</p>
            <p class="text-xl font-extrabold text-error tabular-nums">₱<?= number_format((float) ($kpiTotalReceivable ?? 0), 2) ?></p>
        </div>
    </div>
</div>

<!-- Main View Mode Tabs: Unique Debtors vs All Invoice History -->
<div class="mt-6 border-b border-border flex items-center gap-6">
    <a href="<?= url('/utang?view=debtors' . ($search ? '&search=' . urlencode($search) : '')) ?>"
       class="pb-3 text-sm font-semibold border-b-2 transition-colors flex items-center gap-2 <?= $viewMode === 'debtors' ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:text-text-primary' ?>">
        <i data-lucide="book-user" class="h-4 w-4"></i>
        Unique Debtors (AR Ledgers)
    </a>
    <a href="<?= url('/utang?view=history' . ($search ? '&search=' . urlencode($search) : '')) ?>"
       class="pb-3 text-sm font-semibold border-b-2 transition-colors flex items-center gap-2 <?= $viewMode === 'history' ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:text-text-primary' ?>">
        <i data-lucide="list" class="h-4 w-4"></i>
        All Invoice History
    </a>
</div>

<?php if ($viewMode === 'debtors'): ?>
    <?php $dStatus = $debtorStatus ?? 'with_balance'; ?>
    <!-- Filter & Search Bar for Debtors -->
    <div class="mt-5 flex flex-col md:flex-row gap-4 justify-between items-center bg-surface p-4 rounded-xl border border-border shadow-sm">
        <div class="flex space-x-1 bg-background p-1 rounded-lg border border-border">
            <a href="<?= url('/utang?view=debtors&status=with_balance' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $dStatus === 'with_balance' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                With Balance
            </a>
            <a href="<?= url('/utang?view=debtors&status=settled' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $dStatus === 'settled' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                Settled (₱0.00)
            </a>
            <a href="<?= url('/utang?view=debtors&status=all' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $dStatus === 'all' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                All Customers
            </a>
        </div>

        <form action="<?= url('/utang') ?>" method="GET" class="flex w-full md:w-auto">
            <input type="hidden" name="view" value="debtors">
            <input type="hidden" name="status" value="<?= e($dStatus) ?>">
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

    <!-- Unique Debtors Table -->
    <div class="mt-5 overflow-hidden shadow-sm border border-border rounded-xl bg-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-background">
                    <tr>
                        <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-xs font-bold uppercase tracking-wider text-text-muted sm:pl-6">Customer</th>
                        <th scope="col" class="px-3 py-3.5 text-center text-xs font-bold uppercase tracking-wider text-text-muted">Unpaid Invoices</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-xs font-bold uppercase tracking-wider text-text-muted">Total Billed</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-xs font-bold uppercase tracking-wider text-text-muted">Total Paid</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-xs font-bold uppercase tracking-wider text-text-muted">Receivable Balance</th>
                        <th scope="col" class="py-3.5 pl-3 pr-4 text-right text-xs font-bold uppercase tracking-wider text-text-muted sm:pr-6">Ledger</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-surface">
                    <?php if (empty($debtors)): ?>
                        <tr>
                            <td colspan="6" class="py-10 text-center text-sm text-text-muted">
                                No customer debt accounts found for this filter.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($debtors as $d): ?>
                            <tr class="hover:bg-background/50 transition-colors">
                                <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm sm:pl-6">
                                    <a href="<?= url('/utang/debtors/' . (int) $d['id']) ?>" class="font-bold text-text-primary hover:text-primary hover:underline text-base">
                                        <?= e($d['name']) ?>
                                    </a>
                                    <div class="text-xs text-text-muted mt-0.5">
                                        <?= !empty($d['phone']) ? e($d['phone']) : 'No phone' ?>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-center">
                                    <?php if ($d['unpaid_count'] > 0): ?>
                                        <span class="inline-flex items-center rounded-full bg-status-warningBg px-2.5 py-0.5 text-xs font-semibold text-warning">
                                            <?= (int) $d['unpaid_count'] ?> unpaid
                                        </span>
                                    <?php else: ?>
                                        <span class="inline-flex items-center rounded-full bg-status-successBg px-2.5 py-0.5 text-xs font-semibold text-success">
                                            Settled
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-right font-semibold tabular-nums text-text-primary">
                                    ₱<?= number_format((float) $d['total_billed'], 2) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-right font-semibold tabular-nums text-success">
                                    ₱<?= number_format((float) $d['total_paid'], 2) ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-4 text-sm text-right font-extrabold tabular-nums <?= $d['balance'] > 0 ? 'text-error' : 'text-text-muted' ?>">
                                    ₱<?= number_format((float) $d['balance'], 2) ?>
                                </td>
                                <td class="whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm sm:pr-6">
                                    <a href="<?= url('/utang/debtors/' . (int) $d['id']) ?>"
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
                <?php $qs = '&view=debtors&status=' . urlencode($dStatus) . ($search ? '&search=' . urlencode($search) : ''); ?>
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?><?= $qs ?>" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background">
                        Prev
                    </a>
                <?php endif; ?>
                <?php if ($page < $pages): ?>
                    <a href="?page=<?= $page + 1 ?><?= $qs ?>" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background">
                        Next
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

<?php else: ?>
    <?php $currentStatus = $filters['status'] ?? 'outstanding'; ?>
    <!-- Existing All Invoice History Filter Bar -->
    <div class="mt-5 flex flex-col md:flex-row gap-4 justify-between items-center bg-surface p-4 rounded-xl border border-border shadow-sm">
        <div class="flex space-x-1 bg-background p-1 rounded-lg border border-border">
            <a href="<?= url('/utang?view=history&status=outstanding' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $currentStatus === 'outstanding' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                <i data-lucide="clock" class="inline-block h-4 w-4 mr-1 mb-0.5"></i> Outstanding
            </a>
            <a href="<?= url('/utang?view=history&status=paid' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= $currentStatus === 'paid' ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                <i data-lucide="check-circle" class="inline-block h-4 w-4 mr-1 mb-0.5"></i> Fully Paid
            </a>
            <a href="<?= url('/utang?view=history&status=all' . ($search ? '&search=' . urlencode($search) : '')) ?>"
               class="<?= ($currentStatus === 'all' || empty($currentStatus)) ? 'bg-surface shadow-sm text-primary font-semibold' : 'text-text-muted hover:text-text-primary' ?> rounded-md px-3 py-1.5 text-sm transition-all">
                <i data-lucide="layers" class="inline-block h-4 w-4 mr-1 mb-0.5"></i> All
            </a>
        </div>

        <form action="<?= url('/utang') ?>" method="GET" class="flex w-full md:w-auto">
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

    <!-- Existing All Invoice History Table (with clickable customer links to Debtor Ledger) -->
    <div class="mt-5 overflow-hidden shadow-sm border border-border rounded-xl bg-surface">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border">
                <thead class="bg-background">
                    <tr>
                        <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-text-primary sm:pl-6">Customer / Invoice</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Variant(s)</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-text-primary">Initial Total</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-text-primary">Paid Amount</th>
                        <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-text-primary">Balance</th>
                        <th scope="col" class="px-3 py-3.5 text-left text-sm font-semibold text-text-primary">Status</th>
                        <th scope="col" class="relative py-3.5 pl-3 pr-4 sm:pr-6"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border bg-surface" id="utangTableBody">
                    <?php foreach ($records as $rec): ?>
                        <tr id="row-<?= $rec['id'] ?>" class="hover:bg-background/40 transition-colors">
                            <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm sm:pl-6">
                                <?php if (!empty($rec['debtor_id'])): ?>
                                    <a href="<?= url('/utang/debtors/' . (int) $rec['debtor_id']) ?>" class="font-bold text-primary hover:underline">
                                        <?= e($rec['debtor_name'] ?: $rec['customer_name']) ?>
                                    </a>
                                <?php else: ?>
                                    <div class="font-medium text-text-primary"><?= e($rec['customer_name']) ?></div>
                                <?php endif; ?>
                                <div class="text-text-muted text-xs font-mono">
                                    <?= e(\App\Services\DebtorService::formatSaleInvoiceNo($rec)) ?>
                                </div>
                                <div class="text-text-muted text-xs"><?= date('M j, Y h:i A', strtotime($rec['created_at'])) ?></div>
                            </td>
                            <td class="px-3 py-4 text-sm text-text-primary min-w-[200px]">
                                <?= e($rec['variants_summary']) ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-right text-text-primary font-semibold tabular-nums">
                                ₱<?= number_format((float) $rec['total_amount'], 2) ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-right text-success font-semibold tabular-nums" id="paid-<?= $rec['id'] ?>">
                                ₱<?= number_format((float) $rec['paid_amount'], 2) ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm text-right text-error font-bold tabular-nums" id="balance-<?= $rec['id'] ?>">
                                ₱<?= number_format(max(0, (float) $rec['balance_remaining']), 2) ?>
                            </td>
                            <td class="whitespace-nowrap px-3 py-4 text-sm" id="status-<?= $rec['id'] ?>">
                                <?php if ($rec['payment_status'] === 'paid'): ?>
                                    <span class="inline-flex rounded-full bg-status-successBg px-2.5 py-0.5 text-xs font-semibold text-success">Fully Paid</span>
                                <?php else: ?>
                                    <span class="inline-flex rounded-full bg-status-warningBg px-2.5 py-0.5 text-xs font-semibold text-warning">Outstanding</span>
                                <?php endif; ?>
                            </td>
                            <td class="relative whitespace-nowrap py-4 pl-3 pr-4 text-right text-sm font-medium sm:pr-6" id="action-<?= $rec['id'] ?>">
                                <div class="inline-flex items-center gap-2">
                                    <?php if (!empty($rec['debtor_id'])): ?>
                                        <a href="<?= url('/utang/debtors/' . (int) $rec['debtor_id']) ?>" class="text-xs font-semibold text-primary hover:underline">
                                            Ledger
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($rec['payment_status'] === 'outstanding' && $canWrite): ?>
                                        <button onclick="openPaymentModal(<?= (int) $rec['id'] ?>, <?= max(0, (float) $rec['balance_remaining']) ?>)" class="inline-flex items-center justify-center rounded-md border border-transparent bg-primary px-3 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-primary-hover">
                                            <i data-lucide="plus" class="h-3.5 w-3.5 mr-1"></i> Pay
                                        </button>
                                    <?php endif; ?>
                                    <a href="<?= url('/sales/' . $rec['id'] . '/receipt') ?>" target="_blank" class="text-text-muted hover:text-primary" title="View Receipt">
                                        <i data-lucide="printer" class="h-4 w-4"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($records)): ?>
                        <tr><td colspan="7" class="py-8 text-center text-sm text-text-muted">No Utang invoice records found for this view.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pages > 1): ?>
        <div class="mt-4 flex items-center justify-between bg-surface border border-border px-4 py-3 rounded-xl shadow-sm">
            <p class="text-sm text-text-muted">
                Page <span class="font-semibold text-text-primary"><?= $page ?></span> of <span class="font-semibold text-text-primary"><?= $pages ?></span>
                (Total: <?= $total ?> invoices)
            </p>
            <div class="flex items-center gap-2">
                <?php $qs = '&view=history&status=' . urlencode($currentStatus) . ($search ? '&search=' . urlencode($search) : ''); ?>
                <?php if ($page > 1): ?>
                    <a href="?page=<?= $page - 1 ?><?= $qs ?>" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background">
                        Prev
                    </a>
                <?php endif; ?>
                <?php if ($page < $pages): ?>
                    <a href="?page=<?= $page + 1 ?><?= $qs ?>" class="inline-flex items-center rounded-lg border border-border bg-surface px-3 py-1.5 text-sm font-medium text-text-primary hover:bg-background">
                        Next
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Existing Quick Payment Modal for History Tab -->
    <div id="paymentModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
            <form id="paymentForm">
                <h3 class="text-lg font-bold text-text-primary">Record Partial Payment</h3>
                <p class="text-xs text-text-muted mt-1 mb-4">Enter the amount received from the customer for this credit sale.</p>
                <div class="mb-4 rounded-xl bg-background p-3 border border-border">
                    <p class="text-xs text-text-muted uppercase tracking-wider">Remaining Balance</p>
                    <p class="text-lg font-bold text-error tabular-nums" id="modalRemainingBalance">₱0.00</p>
                </div>
                <div>
                    <label for="paymentAmount" class="block text-sm font-medium text-text-primary mb-1">Payment Amount (₱)</label>
                    <input type="number" step="0.01" min="0.01" id="paymentAmount" required
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm font-semibold text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
                <div class="mt-6 flex items-center justify-end gap-3 pt-4 border-t border-border">
                    <button type="button" onclick="closePaymentModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">Cancel</button>
                    <button type="submit" id="btnSubmitPayment" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">Confirm Payment</button>
                </div>
            </form>
        </div>
    </div>

    <form id="csrfForm" class="hidden">
        <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
    </form>
    <script>const AppUrl = "<?= rtrim(url(''), '/') ?>";</script>
    <script src="<?= url('/assets/js/utang-monitor.js') ?>?v=<?= filemtime(base_path('public/assets/js/utang-monitor.js')) ?>"></script>
<?php endif; ?>

<?php if ($canWrite): ?>
<!-- New Customer Profile Modal -->
<div id="newDebtorModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">New Customer Debt Account</h3>
                <p class="text-xs text-text-muted">Duplicate names are automatically matched to existing accounts</p>
            </div>
            <button type="button" onclick="closeNewDebtorModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/utang/debtors') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <div>
                <label for="new_debtor_name" class="block text-sm font-medium text-text-primary mb-1">Customer Full Name / Store Name <span class="text-error">*</span></label>
                <input type="text" name="name" id="new_debtor_name" required placeholder="e.g. Aling Nena Store"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div>
                <label for="new_debtor_phone" class="block text-sm font-medium text-text-primary mb-1">Phone Number (optional)</label>
                <input type="text" name="phone" id="new_debtor_phone" placeholder="e.g. 0917-123-4567"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div>
                <label for="new_debtor_notes" class="block text-sm font-medium text-text-primary mb-1">Notes / Address (optional)</label>
                <input type="text" name="notes" id="new_debtor_notes" placeholder="Optional customer note or address"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-border">
                <button type="button" onclick="closeNewDebtorModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">Open Ledger</button>
            </div>
        </form>
    </div>
</div>
<script>
function openNewDebtorModal() {
    document.getElementById('newDebtorModal').classList.remove('hidden');
    setTimeout(() => document.getElementById('new_debtor_name').focus(), 50);
}
function closeNewDebtorModal() {
    document.getElementById('newDebtorModal').classList.add('hidden');
}
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/app.php';
?>
