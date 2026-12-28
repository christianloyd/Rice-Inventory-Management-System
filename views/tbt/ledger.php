<?php
$customer = $ledger['customer'];
$title = 'TBT Ledger — ' . $customer['name'];
$role = $_SESSION['role'] ?? '';
$canWrite = in_array($role, ['admin', 'staff'], true);
$isAdmin = ($role === 'admin');
$storeName = \App\Models\Setting::get('app_name', 'MAE CONSUMER GOODS TRADING');
$custId = (int) $customer['id'];

$fmtQty = static function (float $val): string {
    if (floor($val) == $val) {
        return number_format($val, 0);
    }
    return rtrim(rtrim(number_format($val, 2), '0'), '.');
};
ob_start();
?>

<!-- Top Toolbar (Same Flow as Utang AR Ledger) -->
<div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 mb-5">
    <div>
        <a href="<?= url('/tbt') ?>" class="inline-flex items-center gap-1.5 text-sm font-semibold text-text-muted hover:text-primary transition-colors">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            TBT Customers
        </a>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <!-- Save as (CSV / Print PDF) -->
        <div class="relative inline-block" id="tbtSaveAsWrap">
            <button
                type="button"
                onclick="document.getElementById('tbtSaveAsMenu').classList.toggle('hidden')"
                class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors"
            >
                <i data-lucide="download" class="h-4 w-4 text-text-muted"></i>
                Save as
                <i data-lucide="chevron-down" class="h-3.5 w-3.5 text-text-muted"></i>
            </button>
            <div id="tbtSaveAsMenu" class="hidden absolute right-0 mt-1 w-44 rounded-xl border border-border bg-surface shadow-lg z-30 py-1">
                <a href="<?= url('/tbt/customers/' . $custId . '/export') ?>"
                   class="flex items-center gap-2 px-3.5 py-2 text-sm text-text-primary hover:bg-background">
                    <i data-lucide="file-spreadsheet" class="h-4 w-4 text-primary"></i> Export CSV (Excel)
                </a>
                <a href="<?= url('/tbt/customers/' . $custId . '/print') ?>" target="_blank"
                   onclick="document.getElementById('tbtSaveAsMenu').classList.add('hidden')"
                   class="flex items-center gap-2 px-3.5 py-2 text-sm text-text-primary hover:bg-background">
                    <i data-lucide="file-text" class="h-4 w-4 text-primary"></i> Print / Save PDF
                </a>
            </div>
        </div>

        <!-- Print -->
        <a href="<?= url('/tbt/customers/' . $custId . '/print') ?>"
           target="_blank"
           class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors">
            <i data-lucide="printer" class="h-4 w-4 text-text-muted"></i>
            Print
        </a>

        <?php if ($canWrite): ?>
            <!-- Adjust Sacks -->
            <button
                type="button"
                onclick="openTbtAdjustModal()"
                class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background transition-colors"
            >
                <i data-lucide="sliders-horizontal" class="h-4 w-4 text-text-muted"></i>
                Adjust
            </button>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
            <!-- Admin-only Delete Customer -->
            <form
                action="<?= url('/tbt/customers/' . $custId . '/delete') ?>"
                method="POST"
                onsubmit="return confirm('Delete TBT customer profile &quot;<?= e($customer['name']) ?>&quot;? (Blocked if active POS TBT records exist)');"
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
            <!-- + Add TBT -->
            <button
                type="button"
                onclick="openAddTbtModal()"
                class="inline-flex items-center gap-1.5 rounded-lg border border-border bg-surface px-3.5 py-2 text-sm font-semibold text-text-primary shadow-sm hover:bg-background transition-colors"
            >
                <i data-lucide="plus" class="h-4 w-4"></i>
                Add TBT
            </button>

            <!-- Release Sacks -->
            <button
                type="button"
                onclick="openLedgerReleaseModal()"
                <?= $ledger['pending_sacks'] <= 0 ? 'disabled title="No pending sacks remaining"' : '' ?>
                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            >
                <i data-lucide="package-check" class="h-4 w-4"></i>
                Release sacks
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- Main TBT Custody & Pickup Ledger Card -->
<div class="rounded-2xl border-2 border-border bg-surface shadow-sm overflow-hidden">

    <!-- Green Banner Header -->
    <div class="bg-emerald-600 px-6 py-3.5 text-center">
        <h2 class="text-base sm:text-lg font-extrabold uppercase tracking-widest text-white">
            To Be Taken (TBT) Custody Ledger
        </h2>
    </div>

    <!-- Customer Details & Total Pending Sacks Summary -->
    <div class="px-6 py-6 border-b border-border bg-surface flex flex-col md:flex-row md:items-center md:justify-between gap-6">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-widest text-text-muted">Customer</p>
            <div class="flex items-center gap-2 mt-0.5">
                <h1 class="text-2xl font-extrabold text-text-primary tracking-tight">
                    <?= e($customer['name']) ?>
                </h1>
                <?php if ($canWrite): ?>
                    <button
                        type="button"
                        onclick="openEditTbtCustomerModal()"
                        class="p-1.5 rounded-lg text-text-muted hover:text-primary hover:bg-background transition-colors"
                        title="Edit customer name or phone"
                    >
                        <i data-lucide="pencil" class="h-4 w-4"></i>
                    </button>
                <?php endif; ?>
            </div>
            <p class="text-sm text-text-muted mt-0.5">
                <?= !empty($customer['phone']) ? e($customer['phone']) : 'No phone' ?>
                <?php if (!empty($customer['notes'])): ?>
                    <span class="mx-1.5">·</span><span><?= e($customer['notes']) ?></span>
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
                    Total Pending Pickup
                </p>
                <p class="text-2xl sm:text-3xl font-extrabold tabular-nums mt-0.5 <?= $ledger['pending_sacks'] > 0 ? 'text-warning' : 'text-success' ?>">
                    <?= $fmtQty((float) $ledger['pending_sacks']) ?> <span class="text-base font-bold">sack<?= (float) $ledger['pending_sacks'] == 1.0 ? '' : 's' ?></span>
                </p>
                <p class="text-xs text-text-muted mt-0.5">
                    <?= (int) $ledger['pending_count'] ?> pending item<?= (int) $ledger['pending_count'] === 1 ? '' : 's' ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Chronological Custody & Pickup Table -->
    <div class="overflow-x-auto">
        <table class="min-w-full border-collapse text-sm">
            <thead>
                <tr class="bg-emerald-50/70 border-b border-border text-text-primary">
                    <th class="py-3 px-4 text-left text-xs font-bold uppercase tracking-wider border-r border-border/60 w-28">
                        Date
                    </th>
                    <th class="py-3 px-4 text-center text-xs font-bold uppercase tracking-wider border-r border-border/60 w-36">
                        Invoice Number
                    </th>
                    <th class="py-3 px-4 text-left text-xs font-bold uppercase tracking-wider border-r border-border/60 w-44">
                        Rice Variant
                    </th>
                    <th class="py-3 px-4 text-right text-xs font-bold uppercase tracking-wider border-r border-border/60 w-32">
                        Sacks Reserved
                    </th>
                    <th class="py-3 px-4 text-right text-xs font-bold uppercase tracking-wider border-r border-border/60 w-32">
                        Sacks Released
                    </th>
                    <th class="py-3 px-4 text-center text-xs font-bold uppercase tracking-wider border-r border-border/60 w-36">
                        Status
                    </th>
                    <th class="py-3 px-4 text-left text-xs font-bold uppercase tracking-wider">
                        Released By / Remarks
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
                        <td colspan="<?= $isAdmin ? 8 : 7 ?>" class="py-12 text-center text-sm text-text-muted">
                            No TBT reservations or pickups recorded for this customer yet.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($ledger['entries'] as $row): ?>
                        <tr class="hover:bg-background/40 transition-colors">
                            <!-- Date -->
                            <td class="py-3.5 px-4 whitespace-nowrap tabular-nums text-text-primary font-medium border-r border-border/60">
                                <?= date('m/d/y', strtotime($row['date'])) ?>
                            </td>

                            <!-- Invoice Number -->
                            <td class="py-3.5 px-4 whitespace-nowrap text-center font-bold text-text-primary border-r border-border/60">
                                <?php if (!empty($row['sale_id']) && $row['row_kind'] === 'reservation'): ?>
                                    <a href="<?= url('/sales/' . (int) $row['sale_id']) ?>" class="hover:text-primary hover:underline" title="View POS Sale Details">
                                        <?= e($row['invoice_no']) ?>
                                    </a>
                                <?php else: ?>
                                    <?= e($row['invoice_no']) ?>
                                <?php endif; ?>
                            </td>

                            <!-- Rice Variant -->
                            <td class="py-3.5 px-4 whitespace-nowrap font-medium text-text-primary border-r border-border/60">
                                <?= e($row['variant']) ?>
                            </td>

                            <!-- Sacks Reserved -->
                            <td class="py-3.5 px-4 whitespace-nowrap text-right tabular-nums font-semibold text-text-primary border-r border-border/60">
                                <?= $row['reserved_qty'] !== null ? $fmtQty((float) $row['reserved_qty']) : '' ?>
                            </td>

                            <!-- Sacks Released (Green) -->
                            <td class="py-3.5 px-4 whitespace-nowrap text-right tabular-nums font-bold text-emerald-600 border-r border-border/60">
                                <?= $row['released_qty'] !== null ? $fmtQty((float) $row['released_qty']) : '' ?>
                            </td>

                            <!-- Status -->
                            <td class="py-3 px-4 whitespace-nowrap text-center border-r border-border/60">
                                <?php if ($row['status'] === 'RELEASED'): ?>
                                    <span class="inline-flex items-center rounded-md bg-status-successBg px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-success">
                                        RELEASED
                                    </span>
                                <?php elseif ($row['status'] === 'PARTIAL'): ?>
                                    <div class="flex flex-col items-center">
                                        <span class="inline-flex items-center rounded-md bg-status-warningBg px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-warning">
                                            PARTIAL
                                        </span>
                                        <span class="text-xs text-text-muted tabular-nums mt-0.5">
                                            <?= $fmtQty((float) $row['remaining_left']) ?> left
                                        </span>
                                    </div>
                                <?php elseif ($row['status'] === 'PENDING'): ?>
                                    <div class="flex flex-col items-center">
                                        <span class="inline-flex items-center rounded-md bg-status-infoBg px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-info">
                                            PENDING
                                        </span>
                                        <span class="text-xs text-text-muted tabular-nums mt-0.5">
                                            <?= $fmtQty((float) $row['remaining_left']) ?> left
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <!-- Released By / Remarks -->
                            <td class="py-3.5 px-4 text-sm text-text-muted">
                                <?= e($row['reference']) ?>
                            </td>

                            <!-- Admin-only Delete Row Action -->
                            <?php if ($isAdmin): ?>
                                <td class="py-3.5 px-3 text-center border-l border-border/60">
                                    <?php if ($row['can_delete'] && $row['delete_type'] === 'release'): ?>
                                        <form
                                            action="<?= url('/tbt/customers/' . $custId . '/releases/' . (int) $row['delete_id'] . '/delete') ?>"
                                            method="POST"
                                            onsubmit="return confirm('Delete this pickup release of <?= $fmtQty((float) $row['released_qty']) ?> sack(s)? Pending count will be restored.');"
                                            class="inline"
                                        >
                                            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
                                            <button type="submit" class="p-1 rounded text-text-muted hover:text-error hover:bg-status-errorBg transition-colors" title="Delete release entry">
                                                <i data-lucide="trash-2" class="h-4 w-4"></i>
                                            </button>
                                        </form>
                                    <?php elseif ($row['can_delete'] && $row['delete_type'] === 'manual'): ?>
                                        <form
                                            action="<?= url('/tbt/customers/' . $custId . '/manual/' . (int) $row['delete_id'] . '/delete') ?>"
                                            method="POST"
                                            onsubmit="return confirm('Delete this manual TBT entry (<?= e($row['invoice_no']) ?>)?');"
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
                    <td class="py-3.5 px-4 border-r border-border/60"></td>
                    <td class="py-3.5 px-4 text-right tabular-nums text-text-primary border-r border-border/60">
                        <?= $fmtQty((float) $ledger['total_reserved']) ?>
                    </td>
                    <td class="py-3.5 px-4 text-right tabular-nums text-emerald-600 border-r border-border/60">
                        <?= $fmtQty((float) $ledger['total_released']) ?>
                    </td>
                    <td class="py-3.5 px-4 text-center tabular-nums border-r border-border/60">
                        <span class="text-xs font-normal text-text-muted mr-1">Remaining</span>
                        <span class="text-text-primary font-extrabold"><?= $fmtQty((float) $ledger['pending_sacks']) ?></span>
                    </td>
                    <td class="py-3.5 px-4" colspan="<?= $isAdmin ? 2 : 1 ?>"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<p class="text-center text-xs text-text-muted mt-4">
    <?= e($storeName) ?>
</p>

<?php if ($canWrite): ?>
<!-- 1. Release Sacks Modal -->
<div id="ledgerReleaseModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">Release Sacks to Customer</h3>
                <p class="text-xs text-text-muted"><?= e($customer['name']) ?> · Pending: <?= $fmtQty((float) $ledger['pending_sacks']) ?> sack(s)</p>
            </div>
            <button type="button" onclick="closeLedgerReleaseModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/tbt/customers/' . $custId . '/release') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>

            <div>
                <label for="tbt_target_item" class="block text-sm font-medium text-text-primary mb-1">Release From</label>
                <select
                    name="target_item"
                    id="tbt_target_item"
                    onchange="onTbtTargetChange()"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                >
                    <option value="auto" data-max="<?= number_format((float) $ledger['pending_sacks'], 2, '.', '') ?>">
                        Auto-apply to oldest pending items (Total: <?= $fmtQty((float) $ledger['pending_sacks']) ?> left)
                    </option>
                    <?php foreach ($ledger['pending_items'] as $pItem): ?>
                        <option value="<?= e($pItem['key']) ?>" data-max="<?= number_format((float) $pItem['remaining'], 2, '.', '') ?>">
                            <?= e($pItem['invoice_no']) ?> · <?= e($pItem['variant']) ?> — <?= $fmtQty((float) $pItem['remaining']) ?> left
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="ledger_release_qty" class="block text-sm font-medium text-text-primary">Quantity Taken Now</label>
                    <button type="button" onclick="fillAllPendingSacks()" class="text-xs font-semibold text-emerald-600 hover:underline">
                        Release all selected
                    </button>
                </div>
                <input
                    type="number"
                    step="0.01"
                    min="0.01"
                    max="<?= number_format((float) $ledger['pending_sacks'], 2, '.', '') ?>"
                    name="quantity"
                    id="ledger_release_qty"
                    required
                    placeholder="0"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-base font-bold tabular-nums text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                >
            </div>

            <div>
                <label for="release_date" class="block text-sm font-medium text-text-primary mb-1">Pickup Date</label>
                <input
                    type="date"
                    name="release_date"
                    id="release_date"
                    value="<?= date('Y-m-d') ?>"
                    required
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                >
            </div>

            <div>
                <label for="receiver_note" class="block text-sm font-medium text-text-primary mb-1">Picked Up By / Remarks (optional)</label>
                <input
                    type="text"
                    name="receiver_note"
                    id="receiver_note"
                    placeholder="e.g., Claimed by driver / helper…"
                    class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-emerald-600 focus:ring-1 focus:ring-emerald-600"
                >
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-border">
                <button type="button" onclick="closeLedgerReleaseModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">
                    Cancel
                </button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-emerald-600 text-sm font-semibold text-white shadow hover:bg-emerald-700">
                    Confirm Release
                </button>
            </div>
        </form>
    </div>
</div>

<!-- 2. + Add TBT Modal (Jump to POS OR Manual Carry-over Reservation) -->
<div id="addTbtModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">Add TBT Reservation for <?= e($customer['name']) ?></h3>
                <p class="text-xs text-text-muted">Create a new POS TBT sale or record a carry-over logbook reservation</p>
            </div>
            <button type="button" onclick="closeAddTbtModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <div class="mt-4 pb-4 border-b border-border">
            <a href="<?= url('/sales/create?tbt_customer_id=' . $custId) ?>"
               class="flex items-center justify-center gap-2 rounded-xl border border-border bg-background p-3 hover:border-primary hover:bg-primary/5 transition-colors">
                <i data-lucide="shopping-cart" class="h-5 w-5 text-primary"></i>
                <div class="text-left">
                    <div class="text-xs font-bold text-text-primary">New POS TBT Sale (Pre-filled)</div>
                    <div class="text-[10px] text-text-muted">Deducts &amp; reserves live warehouse stock</div>
                </div>
            </a>
        </div>

        <form action="<?= url('/tbt/customers/' . $custId . '/manual-entry') ?>" method="POST" class="mt-4 space-y-3.5">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <input type="hidden" name="entry_type" value="carryover">

            <p class="text-xs font-bold uppercase tracking-wider text-text-muted">
                Or Record Carry-Over TBT (No Stock Deduction)
            </p>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="man_tbt_inv" class="block text-xs font-medium text-text-primary mb-1">Invoice / Ref # <span class="text-error">*</span></label>
                    <input type="text" name="invoice_no" id="man_tbt_inv" required placeholder="e.g. CS-0142"
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
                <div>
                    <label for="man_tbt_date" class="block text-xs font-medium text-text-primary mb-1">Date <span class="text-error">*</span></label>
                    <input type="date" name="entry_date" id="man_tbt_date" value="<?= date('Y-m-d') ?>" required
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="man_tbt_variant" class="block text-xs font-medium text-text-primary mb-1">Rice Variant <span class="text-error">*</span></label>
                    <select name="variant_label" id="man_tbt_variant" required
                            class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                        <?php foreach ($variants ?? [] as $v): ?>
                            <?php $lbl = $v['name'] . (!empty($v['unit']) ? ' (' . $v['unit'] . ')' : ''); ?>
                            <option value="<?= e($lbl) ?>"><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                        <option value="Carry-over Rice">Other / Carry-over Rice</option>
                    </select>
                </div>
                <div>
                    <label for="man_tbt_qty" class="block text-xs font-medium text-text-primary mb-1">Sacks Reserved <span class="text-error">*</span></label>
                    <input type="number" step="0.01" min="0.01" name="quantity" id="man_tbt_qty" required placeholder="0"
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm font-semibold tabular-nums text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
            </div>

            <div>
                <label for="man_tbt_notes" class="block text-xs font-medium text-text-primary mb-1">Remarks</label>
                <input type="text" name="notes" id="man_tbt_notes" placeholder="e.g. Unclaimed sacks from prior logbook"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-border">
                <button type="button" onclick="closeAddTbtModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">Save Carry-Over</button>
            </div>
        </form>
    </div>
</div>

<!-- 3. Adjust Custody Sacks Modal -->
<div id="tbtAdjustModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <div>
                <h3 class="text-lg font-bold text-text-primary">Adjust TBT Custody Count</h3>
                <p class="text-xs text-text-muted">Record a positive (+) or negative (−) custody sack adjustment</p>
            </div>
            <button type="button" onclick="closeTbtAdjustModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/tbt/customers/' . $custId . '/manual-entry') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>

            <div>
                <label for="tbt_adj_type" class="block text-sm font-medium text-text-primary mb-1">Adjustment Type</label>
                <select name="entry_type" id="tbt_adj_type"
                        class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                    <option value="add_adj">Add Pending Sacks (+ Custody Adjustment)</option>
                    <option value="deduct_adj">Deduct Pending Sacks (− Custody Adjustment)</option>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="tbt_adj_variant" class="block text-sm font-medium text-text-primary mb-1">Rice Variant</label>
                    <select name="variant_label" id="tbt_adj_variant"
                            class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                        <?php foreach ($variants ?? [] as $v): ?>
                            <?php $lbl = $v['name'] . (!empty($v['unit']) ? ' (' . $v['unit'] . ')' : ''); ?>
                            <option value="<?= e($lbl) ?>"><?= e($lbl) ?></option>
                        <?php endforeach; ?>
                        <option value="Custody Adjustment">General Adjustment</option>
                    </select>
                </div>
                <div>
                    <label for="tbt_adj_qty" class="block text-sm font-medium text-text-primary mb-1">Sacks</label>
                    <input type="number" step="0.01" min="0.01" name="quantity" id="tbt_adj_qty" required placeholder="0"
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm font-semibold tabular-nums text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="tbt_adj_date" class="block text-sm font-medium text-text-primary mb-1">Date</label>
                    <input type="date" name="entry_date" id="tbt_adj_date" value="<?= date('Y-m-d') ?>" required
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
                <div>
                    <label for="tbt_adj_ref" class="block text-sm font-medium text-text-primary mb-1">Ref # (optional)</label>
                    <input type="text" name="invoice_no" id="tbt_adj_ref" placeholder="Optional ref"
                           class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
                </div>
            </div>

            <div>
                <label for="tbt_adj_notes" class="block text-sm font-medium text-text-primary mb-1">Reason / Notes <span class="text-error">*</span></label>
                <input type="text" name="notes" id="tbt_adj_notes" required placeholder="Explain reason for custody adjustment"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>

            <div class="flex items-center justify-end gap-3 pt-3 border-t border-border">
                <button type="button" onclick="closeTbtAdjustModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">Save Adjustment</button>
            </div>
        </form>
    </div>
</div>

<!-- 4. Edit TBT Customer Modal -->
<div id="editTbtCustomerModal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
    <div class="relative w-full max-w-md rounded-2xl bg-surface border border-border p-6 shadow-2xl">
        <div class="flex items-center justify-between pb-3 border-b border-border">
            <h3 class="text-lg font-bold text-text-primary">Edit Customer Details</h3>
            <button type="button" onclick="closeEditTbtCustomerModal()" class="text-text-muted hover:text-text-primary p-1 rounded-lg hover:bg-background">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>

        <form action="<?= url('/tbt/customers/' . $custId . '/update') ?>" method="POST" class="mt-4 space-y-4">
            <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
            <div>
                <label for="edit_tbtc_name" class="block text-sm font-medium text-text-primary mb-1">Customer Name <span class="text-error">*</span></label>
                <input type="text" name="name" id="edit_tbtc_name" value="<?= e($customer['name']) ?>" required
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div>
                <label for="edit_tbtc_phone" class="block text-sm font-medium text-text-primary mb-1">Phone Number</label>
                <input type="text" name="phone" id="edit_tbtc_phone" value="<?= e($customer['phone'] ?? '') ?>" placeholder="e.g. 0917-123-4567"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div>
                <label for="edit_tbtc_notes" class="block text-sm font-medium text-text-primary mb-1">Notes</label>
                <input type="text" name="notes" id="edit_tbtc_notes" value="<?= e($customer['notes'] ?? '') ?>" placeholder="Optional remark"
                       class="block w-full rounded-lg border border-border bg-background px-3 py-2 text-sm text-text-primary focus:border-primary focus:ring-1 focus:ring-primary">
            </div>
            <div class="flex items-center justify-end gap-3 pt-3 border-t border-border">
                <button type="button" onclick="closeEditTbtCustomerModal()" class="px-4 py-2 rounded-lg border border-border text-sm font-medium text-text-muted hover:bg-background">Cancel</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-primary text-sm font-semibold text-white shadow hover:bg-primary-hover">Update Customer</button>
            </div>
        </form>
    </div>
</div>

<script>
function openLedgerReleaseModal() {
    onTbtTargetChange();
    document.getElementById('ledgerReleaseModal').classList.remove('hidden');
    setTimeout(() => document.getElementById('ledger_release_qty').focus(), 50);
}
function closeLedgerReleaseModal() {
    document.getElementById('ledgerReleaseModal').classList.add('hidden');
}
function onTbtTargetChange() {
    const sel = document.getElementById('tbt_target_item');
    const qty = document.getElementById('ledger_release_qty');
    if (!sel || !qty) return;
    const opt = sel.options[sel.selectedIndex];
    const maxVal = opt ? opt.getAttribute('data-max') : '';
    if (maxVal) {
        qty.max = maxVal;
    }
}
function fillAllPendingSacks() {
    const sel = document.getElementById('tbt_target_item');
    const qty = document.getElementById('ledger_release_qty');
    if (!sel || !qty) return;
    const opt = sel.options[sel.selectedIndex];
    const maxVal = opt ? opt.getAttribute('data-max') : '';
    if (maxVal) {
        qty.value = parseFloat(maxVal);
    }
}

function openAddTbtModal() {
    document.getElementById('addTbtModal').classList.remove('hidden');
}
function closeAddTbtModal() {
    document.getElementById('addTbtModal').classList.add('hidden');
}

function openTbtAdjustModal() {
    document.getElementById('tbtAdjustModal').classList.remove('hidden');
}
function closeTbtAdjustModal() {
    document.getElementById('tbtAdjustModal').classList.add('hidden');
}

function openEditTbtCustomerModal() {
    document.getElementById('editTbtCustomerModal').classList.remove('hidden');
}
function closeEditTbtCustomerModal() {
    document.getElementById('editTbtCustomerModal').classList.add('hidden');
}

document.addEventListener('click', function (e) {
    const wrap = document.getElementById('tbtSaveAsWrap');
    const menu = document.getElementById('tbtSaveAsMenu');
    if (wrap && menu && !wrap.contains(e.target)) {
        menu.classList.add('hidden');
    }
});

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeLedgerReleaseModal();
        closeAddTbtModal();
        closeTbtAdjustModal();
        closeEditTbtCustomerModal();
    }
});
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/app.php';
?>
