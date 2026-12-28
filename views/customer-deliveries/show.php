<?php
$title = "Delivery Details – " . e($delivery['receipt_no']);
ob_start();

$isCancelled = ($delivery['sale_status'] ?? '') === 'cancelled';
$isUtang = $delivery['payment_type'] === 'utang';
$isOwner = $delivery['payment_type'] === 'owner';
$isPaid  = $delivery['pay_status'] === 'paid';

if ($isCancelled) {
    $badgeClass = 'bg-gray-100 text-gray-700 border-gray-300';
    $badgeText  = 'Voided';
} elseif ($isUtang) {
    $badgeClass = $isPaid ? 'bg-green-100 text-green-700 border-green-200' : 'bg-red-100 text-red-700 border-red-200';
    $badgeText  = $isPaid ? 'Utang · Fully Paid' : 'Utang · Outstanding';
} elseif ($isOwner) {
    $badgeClass = 'bg-amber-100 text-amber-700 border-amber-200';
    $badgeText  = 'Owner Transfer';
} else {
    $badgeClass = 'bg-blue-100 text-blue-700 border-blue-200';
    $badgeText  = 'Cash Delivery';
}

$totalQty = 0;
$totalGross = 0;
$totalDiscounts = 0;
foreach ($delivery['items'] ?? [] as $item) {
    $totalQty += (float)$item['quantity'];
    $totalGross += (float)$item['unit_price'] * (float)$item['quantity'];
    $totalDiscounts += (float)($item['discount_per_sack'] ?? 0) * (float)$item['quantity'];
}
?>

<div class="sm:flex sm:items-center justify-between no-print mb-6">
    <div class="flex items-center gap-3">
        <a href="<?= url('/deliveries') ?>" 
           class="inline-flex items-center justify-center p-2 rounded-lg border border-border bg-surface text-text-muted hover:text-text-primary hover:bg-background transition-colors shadow-sm">
            <i data-lucide="arrow-left" class="h-5 w-5"></i>
        </a>
        <div>
            <div class="flex items-center gap-2">
                <h1 class="text-xl sm:text-2xl font-bold font-mono text-text-primary"><?= e($delivery['receipt_no']) ?></h1>
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold border <?= $badgeClass ?>">
                    <?= $badgeText ?>
                </span>
            </div>
            <p class="text-sm text-text-muted mt-0.5">
                Delivery details recorded by <span class="font-medium text-text-primary"><?= e($delivery['recorder_name'] ?? 'Staff') ?></span> on <?= date('F j, Y', strtotime($delivery['delivery_date'])) ?>
            </p>
        </div>
    </div>

    <div class="mt-4 sm:mt-0 flex items-center gap-2">
        <?php if (!$isCancelled && $isUtang && !$isPaid && (float)$delivery['balance'] > 0 && in_array($_SESSION['role'] ?? '', ['admin', 'staff'])): ?>
        <button type="button" onclick="openDeliveryPaymentModal()"
                class="inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 transition-colors">
            <i data-lucide="banknote" class="h-4 w-4"></i>
            Record Payment
        </button>
        <?php endif; ?>

        <?php if (!$isCancelled): ?>
        <a href="<?= url('/deliveries/' . $delivery['id'] . '/receipt') ?>" target="_blank"
           class="inline-flex items-center justify-center gap-2 rounded-lg border border-border bg-surface px-4 py-2 text-sm font-semibold text-text-primary shadow-sm hover:bg-background hover:text-primary transition-colors">
            <i data-lucide="printer" class="h-4 w-4"></i>
            Print Receipt
        </a>
        <?php endif; ?>
    </div>
</div>

<div id="ajaxAlertContainer" class="hidden mb-6"></div>

<!-- Top Stats Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <div class="bg-surface rounded-xl border border-border p-4 shadow-sm">
        <div class="flex items-center justify-between text-text-muted">
            <span class="text-xs font-semibold uppercase tracking-wider">Customer</span>
            <i data-lucide="user" class="h-4 w-4 text-primary"></i>
        </div>
        <p class="mt-2 text-lg font-bold text-text-primary truncate" title="<?= e($delivery['customer_name']) ?>">
            <?= e($delivery['customer_name']) ?>
        </p>
        <span class="text-xs text-text-muted">Recipient</span>
    </div>

    <div class="bg-surface rounded-xl border border-border p-4 shadow-sm">
        <div class="flex items-center justify-between text-text-muted">
            <span class="text-xs font-semibold uppercase tracking-wider">Total Quantity</span>
            <i data-lucide="package" class="h-4 w-4 text-primary"></i>
        </div>
        <p class="mt-2 text-lg font-bold text-text-primary">
            <?= number_format($totalQty) ?>
        </p>
        <span class="text-xs text-text-muted"><?= count($delivery['items'] ?? []) ?> line item<?= count($delivery['items'] ?? []) !== 1 ? 's' : '' ?></span>
    </div>

    <div class="bg-surface rounded-xl border border-border p-4 shadow-sm">
        <div class="flex items-center justify-between text-text-muted">
            <span class="text-xs font-semibold uppercase tracking-wider">Total Value</span>
            <i data-lucide="circle-dollar-sign" class="h-4 w-4 text-primary"></i>
        </div>
        <p class="mt-2 text-lg font-bold text-text-primary">
            <?= $isOwner ? '– (Owner)' : '₱' . number_format($delivery['total_amount'], 2) ?>
        </p>
        <span class="text-xs text-text-muted">
            <?php if ($totalDiscounts > 0): ?>
                ₱<?= number_format($totalDiscounts, 2) ?> total discount
            <?php else: ?>
                Standard pricing
            <?php endif; ?>
        </span>
    </div>

    <div class="bg-surface rounded-xl border border-border p-4 shadow-sm">
        <div class="flex items-center justify-between text-text-muted">
            <span class="text-xs font-semibold uppercase tracking-wider">Payment Balance</span>
            <i data-lucide="wallet" class="h-4 w-4 text-primary"></i>
        </div>
        <p class="mt-2 text-lg font-bold <?= (float)$delivery['balance'] > 0 ? 'text-error' : 'text-emerald-600' ?>">
            <?= $isOwner ? '–' : '₱' . number_format(max(0, (float)$delivery['balance']), 2) ?>
        </p>
        <span class="text-xs text-text-muted">
            <?php if ($isOwner): ?>
                Internal transfer
            <?php elseif ((float)$delivery['balance'] <= 0): ?>
                Fully settled (₱<?= number_format($delivery['amount_paid'], 2) ?> paid)
            <?php else: ?>
                ₱<?= number_format($delivery['amount_paid'], 2) ?> paid so far
            <?php endif; ?>
        </span>
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Items Table (Left 2 cols) -->
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-surface rounded-xl border border-border shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-border flex items-center justify-between">
                <h2 class="text-base font-bold text-text-primary flex items-center gap-2">
                    <i data-lucide="shopping-bag" class="h-4 w-4 text-primary"></i>
                    Delivered Items
                </h2>
                <span class="text-xs text-text-muted">
                    <?= count($delivery['items'] ?? []) ?> item<?= count($delivery['items'] ?? []) !== 1 ? 's' : '' ?>
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-background text-text-muted font-medium">
                        <tr>
                            <th scope="col" class="py-3 pl-5 pr-3 text-left">#</th>
                            <th scope="col" class="py-3 px-3 text-left">Rice Variant</th>
                            <th scope="col" class="py-3 px-3 text-right">Quantity</th>
                            <th scope="col" class="py-3 px-3 text-right">Unit Price</th>
                            <th scope="col" class="py-3 px-3 text-right">Discount</th>
                            <th scope="col" class="py-3 pl-3 pr-5 text-right">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        <?php if (empty($delivery['items'])): ?>
                            <tr>
                                <td colspan="6" class="py-8 text-center text-text-muted">
                                    No item records found for this delivery.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($delivery['items'] as $index => $item): ?>
                            <?php
                                $itemQty = (float)$item['quantity'];
                                $itemPrice = (float)$item['unit_price'];
                                $itemDiscount = (float)($item['discount_per_sack'] ?? 0);
                                $itemSubtotal = (float)$item['subtotal'];
                            ?>
                            <tr class="hover:bg-background/50 transition-colors">
                                <td class="py-3.5 pl-5 pr-3 text-text-muted text-xs"><?= $index + 1 ?></td>
                                <td class="py-3.5 px-3">
                                    <div class="font-medium text-text-primary"><?= e($item['variant_name']) ?></div>
                                    <?php if (!empty($item['unit'])): ?>
                                    <div class="text-xs text-text-muted">Unit: <?= e(ucfirst($item['unit'])) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="py-3.5 px-3 text-right font-medium text-text-primary whitespace-nowrap">
                                    <?= number_format($itemQty) ?>
                                </td>
                                <td class="py-3.5 px-3 text-right text-text-muted whitespace-nowrap">
                                    <?= $isOwner ? '–' : '₱' . number_format($itemPrice, 2) ?>
                                </td>
                                <td class="py-3.5 px-3 text-right text-text-muted whitespace-nowrap">
                                    <?php if (!$isOwner && $itemDiscount > 0): ?>
                                        <span class="text-emerald-600 font-medium">-₱<?= number_format($itemDiscount, 2) ?></span>
                                    <?php else: ?>
                                        –
                                    <?php endif; ?>
                                </td>
                                <td class="py-3.5 pl-3 pr-5 text-right font-bold text-text-primary whitespace-nowrap">
                                    <?= $isOwner ? '–' : '₱' . number_format($itemSubtotal, 2) ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Notes Section if any -->
            <?php if (!empty($delivery['notes'])): ?>
            <div class="p-4 bg-background/50 border-t border-border">
                <span class="text-xs font-semibold uppercase tracking-wider text-text-muted block mb-1">Delivery Notes / Remarks:</span>
                <p class="text-sm text-text-primary italic whitespace-pre-wrap"><?= e($delivery['notes']) ?></p>
            </div>
            <?php endif; ?>
        </div>

        <!-- Payment History (for Utang or when payments exist) -->
        <?php if ($isUtang || !empty($delivery['payments'])): ?>
        <div class="bg-surface rounded-xl border border-border shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-border flex items-center justify-between">
                <h2 class="text-base font-bold text-text-primary flex items-center gap-2">
                    <i data-lucide="receipt" class="h-4 w-4 text-emerald-600"></i>
                    Payment History
                </h2>
                <span class="text-xs text-text-muted">
                    <?= count($delivery['payments'] ?? []) ?> payment record<?= count($delivery['payments'] ?? []) !== 1 ? 's' : '' ?>
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="bg-background text-text-muted font-medium">
                        <tr>
                            <th scope="col" class="py-3 pl-5 pr-3 text-left">Date & Time</th>
                            <th scope="col" class="py-3 px-3 text-left">Received By</th>
                            <th scope="col" class="py-3 pl-3 pr-5 text-right">Amount Paid</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border bg-surface">
                        <?php if (empty($delivery['payments'])): ?>
                            <tr>
                                <td colspan="3" class="py-6 text-center text-text-muted">
                                    No payment transactions recorded yet.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($delivery['payments'] as $payment): ?>
                            <tr class="hover:bg-background/50 transition-colors">
                                <td class="py-3 pl-5 pr-3 text-text-primary whitespace-nowrap">
                                    <div class="font-medium"><?= date('M j, Y', strtotime($payment['paid_at'])) ?></div>
                                    <div class="text-xs text-text-muted"><?= date('g:i A', strtotime($payment['paid_at'])) ?></div>
                                </td>
                                <td class="py-3 px-3 text-text-muted whitespace-nowrap">
                                    <?= e($payment['recorder_name'] ?? 'Staff') ?>
                                </td>
                                <td class="py-3 pl-3 pr-5 text-right font-bold text-emerald-600 whitespace-nowrap">
                                    ₱<?= number_format($payment['amount_paid'], 2) ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Summary & Metadata Cards (Right 1 col) -->
    <div class="space-y-6">
        <!-- Financial Summary -->
        <div class="bg-surface rounded-xl border border-border shadow-sm p-5">
            <h2 class="text-base font-bold text-text-primary mb-4 flex items-center gap-2">
                <i data-lucide="calculator" class="h-4 w-4 text-primary"></i>
                Financial Breakdown
            </h2>

            <dl class="space-y-3 text-sm">
                <div class="flex justify-between items-center text-text-muted">
                    <dt>Gross Subtotal</dt>
                    <dd class="font-medium text-text-primary">
                        <?= $isOwner ? '–' : '₱' . number_format($totalGross, 2) ?>
                    </dd>
                </div>

                <div class="flex justify-between items-center text-text-muted">
                    <dt>Total Discounts</dt>
                    <dd class="font-medium <?= $totalDiscounts > 0 ? 'text-emerald-600' : 'text-text-primary' ?>">
                        <?= $isOwner ? '–' : '-₱' . number_format($totalDiscounts, 2) ?>
                    </dd>
                </div>

                <div class="border-t border-border pt-3 flex justify-between items-center text-base">
                    <dt class="font-bold text-text-primary">Net Total</dt>
                    <dd class="font-bold text-primary">
                        <?= $isOwner ? '– (Owner)' : '₱' . number_format($delivery['total_amount'], 2) ?>
                    </dd>
                </div>

                <?php if (!$isOwner): ?>
                <div class="flex justify-between items-center text-text-muted">
                    <dt>Total Amount Paid</dt>
                    <dd class="font-semibold text-emerald-600">
                        ₱<?= number_format($delivery['amount_paid'], 2) ?>
                    </dd>
                </div>

                <div class="border-t border-dashed border-border pt-3 flex justify-between items-center">
                    <dt class="font-bold text-text-primary">Remaining Balance</dt>
                    <dd class="font-bold text-lg <?= (float)$delivery['balance'] > 0 ? 'text-error' : 'text-emerald-600' ?>">
                        ₱<?= number_format(max(0, (float)$delivery['balance']), 2) ?>
                    </dd>
                </div>
                <?php endif; ?>
            </dl>

            <?php if (!$isCancelled && $isUtang && !$isPaid && (float)$delivery['balance'] > 0 && in_array($_SESSION['role'] ?? '', ['admin', 'staff'])): ?>
            <div class="mt-5 pt-4 border-t border-border">
                <button type="button" onclick="openDeliveryPaymentModal()"
                        class="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-emerald-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 transition-colors">
                    <i data-lucide="plus-circle" class="h-4 w-4"></i>
                    Collect Utang Payment
                </button>
            </div>
            <?php endif; ?>
        </div>

        <!-- Delivery Metadata -->
        <div class="bg-surface rounded-xl border border-border shadow-sm p-5">
            <h2 class="text-base font-bold text-text-primary mb-4 flex items-center gap-2">
                <i data-lucide="info" class="h-4 w-4 text-primary"></i>
                Delivery Information
            </h2>

            <dl class="space-y-3 text-xs">
                <div>
                    <dt class="text-text-muted uppercase font-semibold">Receipt Number</dt>
                    <dd class="mt-0.5 font-mono font-bold text-sm text-text-primary"><?= e($delivery['receipt_no']) ?></dd>
                </div>
                <div>
                    <dt class="text-text-muted uppercase font-semibold">Customer Name</dt>
                    <dd class="mt-0.5 font-medium text-text-primary text-sm"><?= e($delivery['customer_name']) ?></dd>
                </div>
                <div>
                    <dt class="text-text-muted uppercase font-semibold">Delivery Date</dt>
                    <dd class="mt-0.5 text-text-primary"><?= date('F j, Y', strtotime($delivery['delivery_date'])) ?></dd>
                </div>
                <div>
                    <dt class="text-text-muted uppercase font-semibold">Payment Method</dt>
                    <dd class="mt-0.5">
                        <span class="inline-flex rounded-full px-2 py-0.5 font-semibold text-[11px] <?= $badgeClass ?>">
                            <?= strtoupper($delivery['payment_type']) ?>
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-text-muted uppercase font-semibold">Payment Status</dt>
                    <dd class="mt-0.5 font-semibold text-text-primary capitalize"><?= e($delivery['pay_status']) ?></dd>
                </div>
                <div>
                    <dt class="text-text-muted uppercase font-semibold">Recorded By</dt>
                    <dd class="mt-0.5 text-text-primary"><?= e($delivery['recorder_name'] ?? '–') ?></dd>
                </div>
                <div>
                    <dt class="text-text-muted uppercase font-semibold">System Timestamp</dt>
                    <dd class="mt-0.5 text-text-muted"><?= date('M j, Y g:i A', strtotime($delivery['created_at'])) ?></dd>
                </div>
            </dl>
        </div>
    </div>
</div>

<!-- Record Payment Modal (for Utang deliveries) -->
<?php if (!$isCancelled && $isUtang && !$isPaid): ?>
<div id="deliveryPaymentModal" class="hidden relative z-50" aria-labelledby="modal-title" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-gray-900 bg-opacity-75 transition-opacity" onclick="closeDeliveryPaymentModal()"></div>
    <div class="fixed inset-0 z-10 overflow-y-auto">
        <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
            <div class="relative transform overflow-hidden rounded-xl bg-surface text-left shadow-2xl transition-all sm:my-8 sm:w-full sm:max-w-md border border-border">
                <form id="deliveryPaymentForm" onsubmit="submitDeliveryPayment(event)">
                    <div class="bg-surface px-4 pb-4 pt-5 sm:p-6">
                        <div class="sm:flex sm:items-start">
                            <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-emerald-100 sm:mx-0 sm:h-10 sm:w-10">
                                <i data-lucide="banknote" class="h-6 w-6 text-emerald-600"></i>
                            </div>
                            <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left w-full">
                                <h3 class="text-base font-bold text-text-primary" id="modal-title">Record Delivery Payment</h3>
                                <p class="text-xs text-text-muted mt-1">Receive payment for receipt <span class="font-mono font-medium"><?= e($delivery['receipt_no']) ?></span></p>

                                <div class="mt-4 p-3 bg-background rounded-lg border border-border flex items-center justify-between">
                                    <div>
                                        <span class="block text-xs text-text-muted">Remaining Balance</span>
                                        <span class="text-base font-bold text-error">₱<?= number_format(max(0, (float)$delivery['balance']), 2) ?></span>
                                    </div>
                                    <button type="button" onclick="setFullPayment()"
                                            class="px-2.5 py-1 text-xs font-semibold rounded bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 transition-colors">
                                        Pay Full
                                    </button>
                                </div>

                                <div class="mt-4">
                                    <label for="paymentAmountInput" class="block text-xs font-semibold uppercase text-text-primary">Payment Amount (₱)</label>
                                    <div class="relative mt-1">
                                        <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                            <span class="text-text-muted text-sm font-semibold">₱</span>
                                        </div>
                                        <input type="number" step="0.01" min="0.01" max="<?= (float)$delivery['balance'] ?>" 
                                               id="paymentAmountInput" name="amount" required
                                               placeholder="0.00"
                                               class="block w-full rounded-lg border border-border pl-8 pr-3 py-2 text-sm bg-surface focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="bg-background px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6 gap-2 border-t border-border">
                        <button type="submit" id="btnSubmitPayment"
                                class="inline-flex w-full justify-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 sm:w-auto transition-colors">
                            Confirm Payment
                        </button>
                        <button type="button" onclick="closeDeliveryPaymentModal()"
                                class="mt-3 sm:mt-0 inline-flex w-full justify-center rounded-lg border border-border bg-surface px-4 py-2 text-sm font-semibold text-text-primary shadow-sm hover:bg-background sm:w-auto transition-colors">
                            Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
const remainingBalanceVal = <?= (float)$delivery['balance'] ?>;
const deliveryId = <?= (int)$delivery['id'] ?>;
const payActionUrl = "<?= url('/deliveries/' . $delivery['id'] . '/pay') ?>";

function openDeliveryPaymentModal() {
    const modal = document.getElementById('deliveryPaymentModal');
    if (modal) {
        modal.classList.remove('hidden');
        const input = document.getElementById('paymentAmountInput');
        if (input) {
            input.value = '';
            setTimeout(() => input.focus(), 100);
        }
    }
}

function closeDeliveryPaymentModal() {
    const modal = document.getElementById('deliveryPaymentModal');
    if (modal) {
        modal.classList.add('hidden');
    }
}

function setFullPayment() {
    const input = document.getElementById('paymentAmountInput');
    if (input) {
        input.value = remainingBalanceVal.toFixed(2);
    }
}

async function submitDeliveryPayment(e) {
    e.preventDefault();
    const btn = document.getElementById('btnSubmitPayment');
    const input = document.getElementById('paymentAmountInput');
    const val = parseFloat(input.value);

    if (isNaN(val) || val <= 0) {
        alert('Please enter a valid positive payment amount.');
        return;
    }

    if (val > remainingBalanceVal) {
        alert('Payment amount cannot exceed the remaining balance of ₱' + remainingBalanceVal.toFixed(2));
        return;
    }

    btn.disabled = true;
    btn.textContent = 'Processing...';

    try {
        const formData = new FormData();
        formData.append('amount', val);

        const res = await fetch(payActionUrl, {
            method: 'POST',
            body: formData,
            headers: {
                'X-Requested-With': 'XMLHttpRequest'
            }
        });

        const data = await res.json();
        if (data.success) {
            window.location.reload();
        } else {
            alert('Payment failed: ' + (data.error || 'Unknown error occurred.'));
            btn.disabled = false;
            btn.textContent = 'Confirm Payment';
        }
    } catch (err) {
        alert('Network error while recording payment.');
        btn.disabled = false;
        btn.textContent = 'Confirm Payment';
    }
}
</script>
<?php endif; ?>

<?php
$content = ob_get_clean();
require base_path('views/layouts/app.php');
