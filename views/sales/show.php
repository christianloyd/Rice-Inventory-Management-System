<?php 
$title = "Invoice Details";
$storeSettings = \App\Models\Setting::all();
ob_start(); 
?>

<?php
// The list panel (receipt-panel.php) loads this page and shows the data-invoice-* parts.
$btn = 'inline-flex flex-1 items-center justify-center whitespace-nowrap rounded-md border px-4 py-2 text-sm font-medium shadow-sm focus:outline-none focus:ring-2 focus:ring-offset-2 sm:flex-none';
$canVoid = $sale['status'] === 'completed' && ($_SESSION['role'] ?? '') === 'admin';
?>
<div class="no-print flex flex-wrap items-center justify-between gap-4">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <h2 class="font-mono text-lg font-semibold text-text-primary break-words"><?= e($sale['transaction_no']) ?></h2>
        <div data-invoice-status>
            <?php if($sale['status'] === 'completed'): ?>
                <span class="inline-flex rounded-full bg-status-successBg px-2 py-0.5 text-xs font-semibold leading-5 text-success">Completed</span>
            <?php elseif($sale['status'] === 'exchanged'): ?>
                <span class="inline-flex rounded-full bg-blue-100 px-2 py-0.5 text-xs font-semibold leading-5 text-blue-800">Exchanged</span>
            <?php else: ?>
                <span class="inline-flex rounded-full bg-status-cancelBg px-2 py-0.5 text-xs font-semibold leading-5 text-error">Cancelled</span>
            <?php endif; ?>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-3">
        <div data-invoice-actions class="flex flex-wrap items-center gap-3 empty:hidden"><?php if ($sale['status'] !== 'cancelled'): ?>
            <button type="button" onclick="window.print()" class="<?= $btn ?> border-transparent bg-primary text-white hover:bg-primary-hover focus:ring-primary">
                <i data-lucide="printer" class="-ml-1 mr-2 h-5 w-5"></i>
                Print Invoice
            </button>
            <a href="<?= url('/sales/'.$sale['id'].'/receipt') ?>" target="_blank" class="<?= $btn ?> border-border bg-surface text-text-primary hover:bg-background focus:ring-primary">
                <i data-lucide="file-text" class="-ml-1 mr-2 h-5 w-5 text-text-muted"></i>
                Print Control Sheet
            </a>
            <?php if (!empty($replacementSale)): ?>
            <a href="<?= url('/sales/'.$replacementSale['id']) ?>" data-receipt-id="<?= (int) $replacementSale['id'] ?>" data-invoice="<?= e($replacementSale['transaction_no']) ?>" class="<?= $btn ?> border-border bg-surface text-blue-600 hover:bg-background focus:ring-primary">
                <i data-lucide="refresh-cw" class="-ml-1 mr-2 h-5 w-5"></i>
                View Replacement Sale
            </a>
            <?php endif; ?>
            <?php if ($canVoid): ?>
            <button type="button" onclick="openVoidAuthModal(this)" data-void-url="<?= url('/sales/'.$sale['id'].'/cancel') ?>" data-invoice="<?= e($sale['transaction_no']) ?>" class="<?= $btn ?> border-border bg-surface text-error hover:bg-background focus:ring-error sm:ml-auto">
                Void Sale
            </button>
            <?php endif; ?>
        <?php endif; ?></div>
        <a href="<?= url('/sales') ?>" class="<?= $btn ?> border-border bg-surface text-text-primary hover:bg-background focus:ring-primary">
            <i data-lucide="arrow-left" class="-ml-1 mr-2 h-4 w-4 text-text-muted"></i>
            Back to Sales
        </a>
    </div>
</div>

<div data-invoice-body>
<div class="invoice mt-8 bg-surface shadow overflow-hidden sm:rounded-lg border border-border print:shadow-none print:border-none print:mt-0">
    <!-- Invoice Header -->
    <div class="px-4 py-8 border-b border-border sm:px-6">
        <div class="invoice-head flex justify-between items-start">
            <div class="invoice-from">
                <div class="invoice-store">
                <h1 class="text-2xl font-bold text-primary"><?= e($storeSettings['store_name'] ?? 'RISMS INVOICE') ?></h1>
                <p class="mt-1 text-sm text-text-muted"><?= e($storeSettings['store_address'] ?? 'MAE CONSUMER GOODS TRADING') ?></p>
                <?php if (!empty($storeSettings['store_contact'])): ?>
                <p class="text-xs text-text-muted"><?= e($storeSettings['store_contact']) ?></p>
                <?php endif; ?>
                </div>
                <div class="mt-4">
                    <p class="text-sm font-medium text-text-primary">Billed To:</p>
                    <p class="text-sm text-text-muted"><?= e($sale['customer_name'] ?: 'Walk-in Customer') ?></p>
                </div>
            </div>
            <div class="invoice-meta text-right">
                <p class="text-sm text-text-muted mb-1">Invoice Number: <span class="font-mono font-medium text-text-primary"><?= e($sale['transaction_no']) ?></span></p>
                <p class="text-sm text-text-muted mb-1">Date: <span class="font-medium text-text-primary"><?= date('F j, Y g:i A', strtotime($sale['created_at'])) ?></span></p>
                <p class="text-sm text-text-muted mb-1">Cashier: <span class="font-medium text-text-primary"><?= e($sale['cashier_name']) ?></span></p>
                <p class="text-sm text-text-muted mb-1">Payment: 
                    <?php if ($sale['payment_method'] === 'cheque'): ?>
                        <span class="inline-flex items-center rounded bg-purple-50 px-2 py-0.5 text-xs font-semibold text-purple-700 ring-1 ring-inset ring-purple-600/20">
                            Cheque
                        </span>
                    <?php else: ?>
                        <span class="font-medium uppercase text-text-primary"><?= e($sale['payment_method']) ?></span>
                    <?php endif; ?>
                </p>
                <?php if ($sale['payment_method'] === 'cheque' && !empty($sale['cheque_number'])): ?>
                <p class="text-sm text-text-muted mb-1">Cheque Number: <span class="font-mono font-bold text-purple-700"><?= e($sale['cheque_number']) ?></span></p>
                <?php if (!empty($sale['cheque_date'])): ?>
                <p class="text-sm text-text-muted mb-1">Clearance Date: <span class="font-medium text-text-primary"><?= date('F j, Y', strtotime($sale['cheque_date'])) ?></span></p>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($sale['payment_method'] === 'cheque'): ?>
    <div class="mx-4 sm:mx-6 my-4 p-4 rounded-lg bg-purple-50 border border-purple-200">
        <div class="flex items-center justify-between flex-wrap gap-2">
            <div class="flex items-center space-x-2">
                <i data-lucide="check-square" class="h-5 w-5 text-purple-600"></i>
                <span class="font-semibold text-sm text-purple-900">Paid by Cheque</span>
            </div>
            <div class="text-sm text-purple-800">
                Cheque Number: <span class="font-mono font-bold bg-white px-2.5 py-1 rounded border border-purple-300 text-purple-900"><?= e($sale['cheque_number'] ?? 'N/A') ?></span>
                <?php if (!empty($sale['cheque_date'])): ?>
                <span class="ml-3 text-xs text-purple-700">Clearance Date: <strong><?= date('F j, Y', strtotime($sale['cheque_date'])) ?></strong></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Items Table -->
    <div class="px-4 py-5 sm:px-6">
        <table class="invoice-items min-w-full divide-y divide-border">
            <thead class="bg-background">
                <tr>
                    <th scope="col" class="py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-text-primary sm:pl-0">Description</th>
                    <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-text-primary">Qty</th>
                    <th scope="col" class="px-3 py-3.5 text-right text-sm font-semibold text-text-primary">Unit Price</th>
                    <th scope="col" class="py-3.5 pl-3 pr-4 text-right text-sm font-semibold text-text-primary sm:pr-0">Amount</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border bg-surface">
                <?php foreach($items as $item): ?>
                    <tr>
                        <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm font-medium text-text-primary sm:pl-0">
                            <?= e($item['variant_name']) ?><?= !empty($item['variant_unit']) ? ' <span class="text-text-muted">(' . e($item['variant_unit']) . ')</span>' : '' ?>
                            <?php if (in_array($item['remark'], ['tbt', 'utang']) && (float)$item['quantity_taken'] < (float)$item['quantity']): ?>
                                <div class="text-xs text-text-muted mt-0.5 font-normal">
                                    <span class="text-green-600">Released: <?= number_format($item['quantity_taken']) ?></span> | <span class="text-orange-600">TBT: <?= number_format($item['quantity'] - $item['quantity_taken']) ?></span>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-text-primary text-right">
                            <?= number_format($item['quantity']) ?>
                        </td>
                        <td class="whitespace-nowrap px-3 py-4 text-sm text-text-muted text-right">
                            ₱<?= number_format($item['unit_price'], 2) ?>
                        </td>
                        <td class="whitespace-nowrap py-4 pl-3 pr-4 text-sm font-medium text-text-primary text-right sm:pr-0">
                            ₱<?= number_format($item['subtotal'], 2) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- Invoice Totals -->
    <div class="px-4 py-5 sm:px-6 border-t border-border bg-background flex flex-col items-end">
        <dl class="invoice-totals space-y-3 text-sm text-text-muted min-w-[300px]">
            <?php $recordedSubtotal = $sale['total_amount'] + ($sale['discount'] ?? 0); ?>
            <div class="flex justify-between">
                <dt>Subtotal</dt>
                <dd class="text-text-primary text-right font-medium">₱<?= number_format($recordedSubtotal, 2) ?></dd>
            </div>
            
            <?php if (!empty($sale['discount']) && $sale['discount'] > 0): ?>
            <div class="flex justify-between text-error">
                <dt>Discount</dt>
                <dd class="text-right font-medium">-₱<?= number_format($sale['discount'], 2) ?></dd>
            </div>
            <?php endif; ?>

            <div class="flex justify-between pt-3 border-t border-border mt-3 text-base font-semibold text-text-primary">
                <dt>Total Amount</dt>
                <dd class="text-right">₱<?= number_format($sale['total_amount'], 2) ?></dd>
            </div>
            <?php if ($sale['payment_method'] === 'cheque'): ?>
            <div class="flex justify-between text-purple-700 font-medium">
                <dt>Cheque Tendered <?= !empty($sale['cheque_number']) ? '(' . e($sale['cheque_number']) . ')' : '' ?></dt>
                <dd class="text-right font-semibold">₱<?= number_format($sale['amount_tendered'], 2) ?></dd>
            </div>
            <?php if (!empty($sale['cheque_date'])): ?>
            <div class="flex justify-between text-xs text-text-muted">
                <dt>Cheque Clearance Date</dt>
                <dd class="text-right"><?= date('F j, Y', strtotime($sale['cheque_date'])) ?></dd>
            </div>
            <?php endif; ?>
            <?php else: ?>
            <div class="flex justify-between">
                <dt>Cash Tendered</dt>
                <dd class="text-text-primary text-right">₱<?= number_format($sale['amount_tendered'], 2) ?></dd>
            </div>
            <div class="flex justify-between pt-3 border-t border-border mt-3">
                <dt class="font-medium text-text-primary">Change</dt>
                <?php $change = $sale['amount_tendered'] - $sale['total_amount']; ?>
                <dd class="text-text-primary text-right font-medium <?= $change > 0 ? 'text-success' : '' ?>">₱<?= number_format(max(0, $change), 2) ?></dd>
            </div>
            <?php endif; ?>
        </dl>
    </div>
    
    <?php if ($sale['notes']): ?>
    <div class="px-4 py-5 sm:px-6 border-t border-border bg-surface text-sm text-text-muted">
        <strong>Notes:</strong><br>
        <?= nl2br(e($sale['notes'])) ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($storeSettings['receipt_footer'])): ?>
    <div class="px-4 py-4 sm:px-6 border-t border-border bg-background text-center text-xs text-text-muted print:block">
        <?= nl2br(e($storeSettings['receipt_footer'])) ?>
    </div>
    <?php endif; ?>
</div>

<style>
    @media print {
        @page { margin: 20mm; }
        body { background: white !important; }
        .no-print { display: none !important; }
    }
    /* Screen only, so the printed invoice keeps its layout */
    @media screen {
        #receiptPanelBody .invoice { margin-top: 0; border-radius: 0.5rem; }
        .invoice-head { display: grid; grid-template-columns: 1fr auto; column-gap: 1.5rem; }
        .invoice-from { display: contents; }
        .invoice-store { grid-column: 1 / -1; }
        .invoice-meta { margin-top: 1rem; }
    }
    @media screen and (max-width: 639px) {
        .invoice-head { grid-template-columns: 1fr; }
        .invoice-meta { text-align: left; }
        .invoice-items th, .invoice-items td { padding: 0.75rem 0.25rem; font-size: 0.75rem; }
        .invoice-items td:first-child { white-space: normal; }
        .invoice-totals { width: 100%; min-width: 0; }
    }
</style>
</div>

<?php if ($canVoid) { require __DIR__ . '/void-dialog.php'; } ?>

<?php 
$content = ob_get_clean();
require __DIR__ . '/../layouts/app.php'; 
?>
