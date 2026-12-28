<?php
$debtor = $ledger['debtor'];
$title = 'AR Ledger — ' . $debtor['name'];
$role = $_SESSION['role'] ?? '';
$canWrite = in_array($role, ['admin', 'staff'], true);
$isAdmin = ($role === 'admin');
$storeName = \App\Models\Setting::get('app_name', 'MAE CONSUMER GOODS TRADING');
$debtorId = (int) $debtor['id'];
ob_start();
?>

<!-- Top Toolbar Matching Client Reference Layout -->
<div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 mb-5">
    <div>
        <a href="<?= url('/utang') ?>" class="inline-flex items-center gap-1.5 text-sm font-semibold text-text-muted hover:text-primary transition-colors">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            Customers &amp; debt
        </a>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <!-- Save as (CSV / Print PDF) -->
        <div class="relative inline-block" id="saveAsDropdownWrap">
            <button
                type="button"
                onclick="document.getElementById('saveAsMenu').classList.toggle('hidden')"
                class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors"
            >
                <i data-lucide="download" class="h-4 w-4 text-text-muted"></i>
                Save as
                <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-text-muted"></i>
            </button>
            <div id="saveAsMenu" class="hidden absolute right-0 mt-1 w-44 rounded-xl border border-border bg-surface shadow-lg z-30 py-1">
                <a href="<?= url('/utang/debtors/' . $debtorId . '/export') ?>"
                   class="flex items-center gap-2 px-3.5 py-2 text-sm text-text-primary hover:bg-background">
                    <i data-lucide="file-spreadsheet" class="h-4 w-4 text-primary"></i> Export CSV (Excel)
                </a>
                <a href="<?= url('/utang/debtors/' . $debtorId . '/print') ?>" target="_blank"
                   onclick="document.getElementById('saveAsMenu').classList.add('hidden')"
                   class="flex items-center gap-2 px-3.5 py-2 text-sm text-text-primary hover:bg-background">
                    <i data-lucide="file-text" class="h-4 w-4 text-primary"></i> Print / Save PDF
                </a>
            </div>
        </div>

        <!-- Print -->
        <a href="<?= url('/utang/debtors/' . $debtorId . '/print') ?>"
           target="_blank"
           class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors">
            <i data-lucide="printer" class="h-4 w-4 text-text-muted"></i>
            Print
        </a>

        <?php if ($canWrite): ?>
            <!-- Adjust Balance -->
            <button
                type="button"
                onclick="openAdjustModal()"
                class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors"
            >
                <i data-lucide="sliders-horizontal" class="h-4 w-4 text-text-muted"></i>
                Adjust
            </button>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
            <!-- Admin-only Delete Customer -->
            <form
                action="<?= url('/utang/debtors/' . $debtorId . '/delete') ?>"
                method="POST"
                onsubmit="return confirm('Delete customer profile &quot;<?= e($debtor['name']) ?>&quot;? (Blocked if active POS/Delivery sales exist)');"
                class="inline"
            >
                <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
                <button
                    type="submit"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-error/30 bg-status-errorBg/50 px-3.5 py-2 text-sm font-semibold text-error hover:bg-status-errorBg transition-colors"
                >
                    <i data-lucide="trash-2" class="h-4 w-4"></i>
                    Delete customer
                </button>
            </form>
        <?php endif; ?>

        <?php if ($canWrite): ?>
            <!-- + Add Invoice -->
            <button
                type="button"
                onclick="openAddInvoiceModal()"
                class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-semibold text-text-primary shadow-sm hover:bg-background transition-colors"
            >
                <i data-lucide="plus" class="h-4 w-4"></i>
                Add invoice
            </button>

            <!-- Receive Payment -->
            <button
                type="button"
                onclick="openReceivePaymentModal()"
                <?= $ledger['balance'] <= 0 ? 'disabled title="No unpaid balance remaining"' : '' ?>
                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            >
                <i data-lucide="banknote" class="h-4 w-4"></i>
                Receive payment
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Main Account Receivable Ledger Card (RISMS Light Theme + Green Header Banner) -->
<div class="rounded-2xl border-2 border-border bg-surface shadow-sm overflow-hidden">

    <!-- Green Header Banner -->
    <div class="bg-emerald-600 px-6 py-3.5 text-center">
        <h2 class="text-base sm:text-lg font-extrabold uppercase tracking-widest text-white">
            Account Receivable Ledger
        </h2>
    </div>

    <!-- Customer Details & Total Accounts Receivable Summary -->
    <div class="px-6 py-6 border-b border-border bg-surface flex flex-col md:flex-row md:items-center md:justify-between gap-6">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-widest text-text-muted">Customer</p>
            <div class="flex items-center gap-2 mt-0.5">
                <h1 class="text-2xl font-extrabold text-text-primary tracking-tight">
                    <?= e($debtor['name']) ?>
                </h1>
                <?php if ($canWrite): ?>
                    <button
                        type="button"
                        onclick="openEditCustomerModal()"
                        class="p-1.5 rounded-lg text-text-muted hover:text-primary hover:bg-background transition-colors"
                        title="Edit customer name or phone"
                    >
                        <i data-lucide="pencil" class="h-4 w-4"></i>
                    </button>
                <?php endif; ?>
            </div>
            <p class="text-sm text-text-muted mt-0.5">
                <?= !empty($debtor['phone']) ? e($debtor['phone']) : 'No phone' ?>
                <?php if (!empty($debtor['notes'])): ?>
                    <span class="mx-1.5">·</span><span><?= e($debtor['notes']) ?></span>
                <?php endif; ?>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-6">
            <div class="text-left md:text-right">
                <p class="text-[11px] font-bold uppercase tracking-widest text-text-muted">Current Date</p>
                <p class="text-base font-bold text-text-primary tabular-nums mt-0.5">
                    <?= date('m/d/y') ?>
                </p>
            </div>

            <div class="rounded-xl border border-border bg-background px-5 py-3.5 text-right min-w-[220px]">
                <p class="text-[11px] font-bold uppercase tracking-widest text-text-muted">
                    Total Accounts Receivable
                </p>
                <p class="text-2xl sm:text-3xl font-extrabold tabular-nums mt-0.5 <?= $ledger['balance'] > 0 ? 'text-warning' : 'text-success' ?>">
                    ₱<?= number_format((float) $ledger['balance'], 2) ?>
                </p>
                <p class="text-xs text-text-muted mt-0.5">
                    <?= (int) $ledger['unpaid_count'] ?> unpaid invoice<?= (int) $ledger['unpaid_count'] === 1 ? '' : 's' ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Chronological Ledger Table -->
    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse text-sm">
            <thead>
                <tr class="bg-emerald-50/70 border-b border-border text-text-primary">
                    <th class="py-3 px-4 text-left text-xs font-bold uppercase tracking-wider border-r border-border/60 w-32">
                        Invoice Date
                    </th>
                    <th class="py-3 px-4 text-center text-xs font-bold uppercase tracking-wider border-r border-border/60 w-44">
                        Invoice Number
                    </th>
                    <th class="py-3 px-4 text-right text-xs font-bold uppercase tracking-wider border-r border-border/60 w-36">
                        Invoice Amount
                    </th>
                    <th class="py-3 px-4 text-right text-xs font-bold uppercase tracking-wider border-r border-border/60 w-36">
                        Invoice Payable
                    </th>
                    <th class="py-3 px-4 text-center text-xs font-bold uppercase tracking-wider border-r border-border/60 w-40">
                        Status
                    </th>
                    <th class="py-3 px-4 text-left text-xs font-bold uppercase tracking-wider">
                        Check / Reference
                    </th>
                    <?php if ($isAdmin): ?>
                        <th class="py-3 px-3 text-center text-xs font-bold uppercase tracking-wider border-l border-border/60 w-12">
                            <span class="sr-only">Delete</span>
                        </th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-border bg-surface">
                <?php if (empty($ledger['entries'])): ?>
                    <tr>
                        <td colspan="<?= $isAdmin ? 7 : 6 ?>" class="py-12 text-center text-sm text-text-muted">
                            No credit invoices or payments recorded for this customer yet.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($ledger['entries'] as $row): ?>
                        <tr class="hover:bg-background/40 transition-colors">
                            <!-- Invoice Date -->
                            <td class="py-3.5 px-4 whitespace-nowrap tabular-nums text-text-primary font-medium border-r border-border/60">
                                <?= date('m/d/y', strtotime($row['date'])) ?>
                            </td>

                            <!-- Invoice Number -->
                            <td class="py-3.5 px-4 whitespace-nowrap text-center font-bold text-text-primary border-r border-border/60">
                                <?php if ($row['row_kind'] === 'invoice' && $row['source_type'] === 'sale'): ?>
                                    <a href="<?= url('/sales/' . (int) $row['source_id']) ?>" class="hover:text-primary hover:underline" title="View POS Sale Details">
                                        <?= e($row['invoice_no']) ?>
                                    </a>
                                <?php elseif ($row['row_kind'] === 'invoice' && $row['source_type'] === 'delivery'): ?>
                                    <a href="<?= url('/deliveries/' . (int) $row['source_id']) ?>" class="hover:text-primary hover:underline" title="View Delivery Details">
                                        <?= e($row['invoice_no']) ?>
                                    </a>
                                <?php else: ?>
                                    <?= e($row['invoice_no']) ?>
                                <?php endif; ?>
                            </td>

                            <!-- Invoice Amount -->
                            <td class="py-3.5 px-4 whitespace-nowrap text-right tabular-nums font-semibold text-text-primary border-r border-border/60">
                                <?= $row['invoice_amount'] !== null ? number_format((float) $row['invoice_amount'], 2) : '' ?>
                            </td>

                            <!-- Invoice Payable (Payments in green) -->
                            <td class="py-3.5 px-4 whitespace-nowrap text-right tabular-nums font-bold text-emerald-600 border-r border-border/60">
                                <?= $row['payable_amount'] !== null ? number_format((float) $row['payable_amount'], 2) : '' ?>
                            </td>

                            <!-- Status -->
                            <td class="py-3 px-4 whitespace-nowrap text-center border-r border-border/60">
                                <?php if ($row['status'] === 'PAID'): ?>
                                    <span class="inline-flex items-center rounded-md bg-status-successBg px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-success">
                                        PAID
                                    </span>
                                <?php elseif ($row['status'] === 'PARTIAL'): ?>
                                    <div class="flex flex-col items-center">
                                        <span class="inline-flex items-center rounded-md bg-status-warningBg px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-warning">
                                            PARTIAL
                                        </span>
                                        <span class="text-xs text-text-muted tabular-nums mt-0.5">
                                            <?= number_format((float) $row['balance_left'], 2) ?> left
                                        </span>
                                    </div>
                                <?php elseif ($row['status'] === 'UNPAID'): ?>
                                    <div class="flex flex-col items-center">
                                        <span class="inline-flex items-center rounded-md bg-status-errorBg px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-error">
                                            UNPAID
                                        </span>
                                        <span class="text-xs text-text-muted tabular-nums mt-0.5">
                                            <?= number_format((float) $row['balance_left'], 2) ?> left
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Check / Reference -->
                            <td class="py-3.5 px-4 text-sm text-text-muted">
                                <?= e($row['reference']) ?>
                            </td>

                            <!-- Admin-only Delete Row Action -->
                            <?php if ($isAdmin): ?>
                                <td class="py-3.5 px-3 text-center border-l border-border/60">
                                    <?php if ($row['can_delete'] && $row['delete_type'] === 'payment'): ?>
                                        <form
                                            action="<?= url('/utang/debtors/' . $debtorId . '/payments/' . (int) $row['delete_id'] . '/delete') ?>"
                                            method="POST"
                                            onsubmit="return confirm('Delete this payment of ₱<?= number_format((float) $row['payable_amount'], 2) ?>? The linked invoice balance will be restored.');"
                                            class="inline"
                                        >
                                            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
                                            <button type="submit" class="p-1 rounded text-text-muted hover:text-error hover:bg-status-errorBg transition-colors" title="Delete payment">
                                                <i data-lucide="trash-2" class="h-4 w-4"></i>
                                            </button>
                                        </form>
                                    <?php elseif ($row['can_delete'] && $row['delete_type'] === 'manual'): ?>
                                        <form
                                            action="<?= url('/utang/debtors/' . $debtorId . '/manual/' . (int) $row['delete_id'] . '/delete') ?>"
                                            method="POST"
                                            onsubmit="return confirm('Delete this manual entry (<?= e($row['invoice_no']) ?>)?');"
                                            class="inline"
                                        >
                                            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
                                            <button type="submit" class="p-1 rounded text-text-muted hover:text-error hover:bg-status-errorBg transition-colors" title="Delete manual entry">
                                                <i data-lucide="trash-2" class="h-4 w-4"></i>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot class="bg-background border-t-2 border-border font-bold">
                <tr>
                    <td class="py-3.5 px-4 text-sm text-text-primary border-r border-border/60">Total</td>
                    <td class="py-3.5 px-4 border-r border-border/60"></td>
                    <td class="py-3.5 px-4 text-right tabular-nums text-text-primary border-r border-border/60">
                        <?= number_format((float) $ledger['total_billed'], 2) ?>
                    </td>
                    <td class="py-3.5 px-4 text-right tabular-nums text-emerald-600 border-r border-border/60">
                        <?= number_format((float) $ledger['total_paid'], 2) ?>
                    </td>
                    <td class="py-3.5 px-4 text-center tabular-nums border-r border-border/60">
                        <span class="text-xs font-normal text-text-muted mr-1">Balance</span>
                        <span class="text-text-primary font-extrabold"><?= number_format((float) $ledger['balance'], 2) ?></span>
                    </td>
                    <td class="py-3.5 px-4" colspan="<?= $isAdmin ? 2 : 1 ?>"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- Store Caption Below Ledger -->
<p class="text-center text-xs text-text-muted mt-4">
    <?= e($storeName) ?>
</p>

<?php if ($canWrite): ?>
<!-- 1. Receive Payment Modal -->
<div id="receivePaymentModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">Receive Payment</h3>
                <p class="text-xs text-text-muted"><?= e($debtor['name']) ?> · Total Due: ₱<?= number_format((float) $ledger['balance'], 2) ?></p>
            </div>
            <button type="button" onclick="closeReceivePaymentModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/utang/debtors/' . $debtorId . '/pay') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>

            <div>
                <label for="pay_target_invoice" class="block text-sm font-medium text-text-primary mb-1">Apply Payment To</label>
                <select
                    name="target_invoice"
                    id="pay_target_invoice"
                    onchange="onPaymentTargetChange()"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                >
                    <option value="auto" data-max="<?= number_format((float) $ledger['balance'], 2, '.', '') ?>">
                        Auto-apply to oldest unpaid invoices (Total: ₱<?= number_format((float) $ledger['balance'], 2) ?>)
                    </option>
                    <?php foreach ($ledger['unpaid_invoices'] as $uInv): ?>
                        <option value="<?= e($uInv['key']) ?>" data-max="<?= number_format((float) $uInv['balance'], 2, '.', '') ?>">
                            Invoice <?= e($uInv['invoice_no']) ?> (<?= date('m/d/y', strtotime($uInv['date'])) ?>) — ₱<?= number_format((float) $uInv['balance'], 2) ?> left
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="receive_amount" class="block text-sm font-medium text-text-primary">Payment Amount (₱)</label>
                    <button type="button" onclick="fillFullBalance()" class="text-xs font-semibold text-emerald-600 hover:underline">
                        Pay full selected balance
                    </button>
                </div>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-text-muted font-semibold">₱</span>
                    <input
                        type="number"
                        step="0.01"
                        min="0.01"
                        max="<?= number_format((float) $ledger['balance'], 2, '.', '') ?>"
                        name="amount"
                        id="receive_amount"
                        required
                        placeholder="0.00"
                        class="block w-full rounded-lg border border-border bg-background pl-8 pr-3 py-2 text-base font-bold tabular-nums text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                    >
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="payment_date" class="block text-sm font-medium text-text-primary mb-1">Payment Date</label>
                    <input
                        type="date"
                        name="payment_date"
                        id="payment_date"
                        value="<?= date('Y-m-d') ?>"
                        required
                        class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                    >
                </div>
                <div>
                    <label for="payment_method" class="block text-sm font-medium text-text-primary mb-1">Method</label>
                    <select
                        name="payment_method"
                        id="payment_method"
                        class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                    >
                        <option value="Cash">Cash</option>
                        <option value="Cheque">Cheque</option>
                        <option value="GCash">GCash</option>
                        <option value="Bank Transfer">Bank Transfer</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="reference_note" class="block text-sm font-medium text-text-primary mb-1">Check # / Reference Note (optional)</label>
                <input
                    type="text"
                    name="reference_note"
                    id="reference_note"
                    placeholder="e.g., Check #00421, Paid at the register…"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                >
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-border">
                <button type="button" onclick="closeReceivePaymentModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-emerald-600 text-sm font-semibold text-white shadow hover:bg-emerald-700">
                    Confirm Payment
                </button>
            </div>
        </form>
    </div>
</div>

<!-- 2. + Add Invoice Modal (Carry-over Invoice OR Jump to POS / Delivery) -->
<div id="addInvoiceModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">Add Invoice to <?= e($debtor['name']) ?></h3>
                <p class="text-xs text-text-muted">Create a new rice sale/delivery or record a carry-over balance</p>
            </div>
            <button type="button" onclick="closeAddInvoiceModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <!-- Quick Shortcuts to POS & Delivery (deducts live rice stock) -->
        <div class="mt-4 grid grid-cols-2 gap-2.5 pb-4 border-b border-border">
            <a href="<?= url('/sales/create?debtor_id=' . $debtorId) ?>"
               class="flex flex-col items-center justify-center rounded-xl border border-border bg-background p-3 text-center hover:border-primary hover:bg-primary/5 transition-colors">
                <i data-lucide="shopping-cart" class="h-5 w-5 text-primary mb-1"></i>
                <span class="text-xs font-bold text-text-primary">New POS Credit Sale</span>
                <span class="text-[10px] text-text-muted">Deducts rice stock</span>
            </a>
            <a href="<?= url('/deliveries/create?debtor_id=' . $debtorId) ?>"
               class="flex flex-col items-center justify-center rounded-xl border border-border bg-background p-3 text-center hover:border-primary hover:bg-primary/5 transition-colors">
                <i data-lucide="truck" class="h-5 w-5 text-primary mb-1"></i>
                <span class="text-xs font-bold text-text-primary">New Utang Delivery</span>
                <span class="text-[10px] text-text-muted">Deducts rice stock</span>
            </a>
        </div>

        <!-- Manual / Carry-over Invoice (no stock deduction) -->
        <form action="<?= url('/utang/debtors/' . $debtorId . '/manual-entry') ?>" method="POST" class="mt-4 space-y-3.5">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <input type="hidden" name="entry_type" value="invoice">

            <p class="text-xs font-bold uppercase tracking-wider text-text-muted">
                Or Record Manual / Carry-Over Invoice (No Stock Deduction)
            </p>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="manual_inv_no" class="block text-xs font-medium text-text-primary mb-1">Invoice / Ref # <span class="text-error">*</span></label>
                    <input type="text" name="invoice_no" id="manual_inv_no" required placeholder="e.g. A20"
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
                <div>
                    <label for="manual_inv_date" class="block text-xs font-medium text-text-primary mb-1">Invoice Date <span class="text-error">*</span></label>
                    <input type="date" name="entry_date" id="manual_inv_date" value="<?= date('Y-m-d') ?>" required
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
            </div>

            <div>
                <label for="manual_inv_amount" class="block text-xs font-medium text-text-primary mb-1">Invoice Amount (₱) <span class="text-error">*</span></label>
                <input type="number" step="0.01" min="0.01" name="amount" id="manual_inv_amount" required placeholder="0.00"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm font-semibold tabular-nums text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div>
                <label for="manual_inv_notes" class="block text-xs font-medium text-text-primary mb-1">Description / Remarks</label>
                <input type="text" name="notes" id="manual_inv_notes" placeholder="e.g. Previous logbook balance"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-border">
                <button type="button" onclick="closeAddInvoiceModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">
                    Save Manual Invoice
                </button>
            </div>
        </form>
    </div>
</div>

<!-- 3. Adjust Balance Modal -->
<div id="adjustModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">Adjust Receivable Balance</h3>
                <p class="text-xs text-text-muted">Record a debit (+) or credit (−) balance adjustment</p>
            </div>
            <button type="button" onclick="closeAdjustModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/utang/debtors/' . $debtorId . '/manual-entry') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>

            <div>
                <label for="adj_entry_type" class="block text-sm font-medium text-text-primary mb-1">Adjustment Type</label>
                <select name="entry_type" id="adj_entry_type"
                        class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                    <option value="debit_adj">Increase Balance (+ Debit Adjustment)</option>
                    <option value="credit_adj">Reduce Balance (− Credit / Discount Adjustment)</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="adj_amount" class="block text-sm font-medium text-text-primary mb-1">Amount (₱)</label>
                    <input type="number" step="0.01" min="0.01" name="amount" id="adj_amount" required placeholder="0.00"
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm font-semibold tabular-nums text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
                <div>
                    <label for="adj_date" class="block text-sm font-medium text-text-primary mb-1">Date</label>
                    <input type="date" name="entry_date" id="adj_date" value="<?= date('Y-m-d') ?>" required
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
            </div>

            <div>
                <label for="adj_ref" class="block text-sm font-medium text-text-primary mb-1">Reference # (optional)</label>
                <input type="text" name="invoice_no" id="adj_ref" placeholder="Optional reference code"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div>
                <label for="adj_notes" class="block text-sm font-medium text-text-primary mb-1">Reason / Notes <span class="text-error">*</span></label>
                <input type="text" name="notes" id="adj_notes" required placeholder="Explain reason for balance adjustment"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-border">
                <button type="button" onclick="closeAdjustModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">
                    Save Adjustment
                </button>
            </div>
        </form>
    </div>
</div>

<!-- 4. Edit Customer Details Modal -->
<div id="editCustomerModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <h3 class="text-lg font-bold text-text-primary">Edit Customer Details</h3>
            <button type="button" onclick="closeEditCustomerModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/utang/debtors/' . $debtorId . '/update') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>

            <div>
                <label for="edit_cust_name" class="block text-sm font-medium text-text-primary mb-1">Customer Name <span class="text-error">*</span></label>
                <input type="text" name="name" id="edit_cust_name" value="<?= e($debtor['name']) ?>" required
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div>
                <label for="edit_cust_phone" class="block text-sm font-medium text-text-primary mb-1">Phone Number</label>
                <input type="text" name="phone" id="edit_cust_phone" value="<?= e($debtor['phone'] ?? '') ?>" placeholder="e.g. 0917-123-4567"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div>
                <label for="edit_cust_notes" class="block text-sm font-medium text-text-primary mb-1">Address / Notes</label>
                <input type="text" name="notes" id="edit_cust_notes" value="<?= e($debtor['notes'] ?? '') ?>" placeholder="Optional address or remark"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-border">
                <button type="button" onclick="closeEditCustomerModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">
                    Update Customer
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openReceivePaymentModal() {
    onPaymentTargetChange();
    document.getElementById('receivePaymentModal').classList.remove('hidden');
    setTimeout(() => document.getElementById('receive_amount').focus(), 50);
}
function closeReceivePaymentModal() {
    document.getElementById('receivePaymentModal').classList.add('hidden');
}
function onPaymentTargetChange() {
    const sel = document.getElementById('pay_target_invoice');
    const amt = document.getElementById('receive_amount');
    if (!sel || !amt) return;
    const opt = sel.options[sel.selectedIndex];
    const maxVal = opt ? opt.getAttribute('data-max') : '';
    if (maxVal) {
        amt.max = maxVal;
    }
}
function fillFullBalance() {
    const sel = document.getElementById('pay_target_invoice');
    const amt = document.getElementById('receive_amount');
    if (!sel || !amt) return;
    const opt = sel.options[sel.selectedIndex];
    const maxVal = opt ? opt.getAttribute('data-max') : '';
    if (maxVal) {
        amt.value = maxVal;
    }
}

function openAddInvoiceModal() {
    document.getElementById('addInvoiceModal').classList.remove('hidden');
}
function closeAddInvoiceModal() {
    document.getElementById('addInvoiceModal').classList.add('hidden');
}

function openAdjustModal() {
    document.getElementById('adjustModal').classList.remove('hidden');
}
function closeAdjustModal() {
    document.getElementById('adjustModal').classList.add('hidden');
}

function openEditCustomerModal() {
    document.getElementById('editCustomerModal').classList.remove('hidden');
}
function closeEditCustomerModal() {
    document.getElementById('editCustomerModal').classList.add('hidden');
}

document.addEventListener('click', function (e) {
    const wrap = document.getElementById('saveAsDropdownWrap');
    const menu = document.getElementById('saveAsMenu');
    if (wrap && menu && !wrap.contains(e.target)) {
        menu.classList.add('hidden');
    }
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeReceivePaymentModal();
        closeAddInvoiceModal();
        closeAdjustModal();
        closeEditCustomerModal();
    }
});
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/app.php';
?>
