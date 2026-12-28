<?php
$customer = $ledger['customer'];
$title = 'TBT Custody Ledger — ' . $customer['name'];
$storeName = \App\Models\Setting::get('app_name', 'MAE CONSUMER GOODS TRADING');
$fmtQty = static function (float $val): string {
    if (floor($val) == $val) {
        return number_format($val, 0);
    }
    return rtrim(rtrim(number_format($val, 2), '0'), '.');
};
$printStyles = '
    @media print {
        @page { margin: 12mm; size: landscape; }
        body { background: white !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .no-print { display: none !important; }
    }
';
ob_start();
?>
<div class="max-w-6xl mx-auto p-6 bg-white text-text-primary">
    <div class="no-print flex justify-end gap-2 mb-4">
        <a href="javascript:window.close();" class="inline-flex items-center rounded-lg border border-border px-4 py-2 text-sm font-medium text-text-primary hover:bg-background">
            Close
        </a>
        <button type="button" onclick="window.print();" class="inline-flex items-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
            Print Ledger
        </button>
    </div>

    <div class="rounded-2xl border-2 border-border bg-white overflow-hidden">
        <div class="bg-emerald-600 px-6 py-3 text-center">
            <h2 class="text-base font-extrabold uppercase tracking-widest text-white">
                To Be Taken (TBT) Custody Ledger
            </h2>
        </div>

        <div class="px-6 py-5 border-b border-border flex items-center justify-between gap-6">
            <div>
                <p class="text-[11px] font-bold uppercase tracking-widest text-text-muted">Customer</p>
                <h1 class="text-2xl font-extrabold text-text-primary mt-0.5"><?= e($customer['name']) ?></h1>
                <p class="text-sm text-text-muted mt-0.5"><?= !empty($customer['phone']) ? e($customer['phone']) : 'No phone' ?></p>
            </div>
            <div class="flex items-center gap-6">
                <div class="text-right">
                    <p class="text-[11px] font-bold uppercase tracking-widest text-text-muted">Current Date</p>
                    <p class="text-base font-bold text-text-primary tabular-nums mt-0.5"><?= date('m/d/y') ?></p>
                </div>
                <div class="rounded-xl border border-border bg-background px-5 py-3 text-right">
                    <p class="text-[11px] font-bold uppercase tracking-widest text-text-muted">Total Pending Pickup</p>
                    <p class="text-2xl font-extrabold tabular-nums text-warning mt-0.5"><?= $fmtQty((float) $ledger['pending_sacks']) ?> sacks</p>
                    <p class="text-xs text-text-muted"><?= (int) $ledger['pending_count'] ?> pending item<?= (int) $ledger['pending_count'] === 1 ? '' : 's' ?></p>
                </div>
            </div>
        </div>

        <table class="min-w-full border-collapse text-sm">
            <thead>
                <tr class="bg-emerald-50 border-b border-border text-text-primary">
                    <th class="py-2.5 px-4 text-left text-xs font-bold uppercase tracking-wider border-r border-border">Date</th>
                    <th class="py-2.5 px-4 text-center text-xs font-bold uppercase tracking-wider border-r border-border">Invoice Number</th>
                    <th class="py-2.5 px-4 text-left text-xs font-bold uppercase tracking-wider border-r border-border">Rice Variant</th>
                    <th class="py-2.5 px-4 text-right text-xs font-bold uppercase tracking-wider border-r border-border">Sacks Reserved</th>
                    <th class="py-2.5 px-4 text-right text-xs font-bold uppercase tracking-wider border-r border-border">Sacks Released</th>
                    <th class="py-2.5 px-4 text-center text-xs font-bold uppercase tracking-wider border-r border-border">Status</th>
                    <th class="py-2.5 px-4 text-left text-xs font-bold uppercase tracking-wider">Released By / Remarks</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                <?php if (empty($ledger['entries'])): ?>
                    <tr><td colspan="7" class="py-8 text-center text-sm text-text-muted">No TBT entries recorded.</td></tr>
                <?php else: ?>
                    <?php foreach ($ledger['entries'] as $row): ?>
                        <tr>
                            <td class="py-2.5 px-4 tabular-nums border-r border-border"><?= date('m/d/y', strtotime($row['date'])) ?></td>
                            <td class="py-2.5 px-4 text-center font-bold border-r border-border"><?= e($row['invoice_no']) ?></td>
                            <td class="py-2.5 px-4 font-medium border-r border-border"><?= e($row['variant']) ?></td>
                            <td class="py-2.5 px-4 text-right tabular-nums font-semibold border-r border-border">
                                <?= $row['reserved_qty'] !== null ? $fmtQty((float) $row['reserved_qty']) : '' ?>
                            </td>
                            <td class="py-2.5 px-4 text-right tabular-nums font-bold text-emerald-700 border-r border-border">
                                <?= $row['released_qty'] !== null ? $fmtQty((float) $row['released_qty']) : '' ?>
                            </td>
                            <td class="py-2.5 px-4 text-center border-r border-border">
                                <?php if (!empty($row['status'])): ?>
                                    <span class="font-bold text-xs"><?= e($row['status']) ?></span>
                                    <?php if (!empty($row['remaining_left']) && $row['remaining_left'] > 0): ?>
                                        <div class="text-[11px] text-text-muted tabular-nums"><?= $fmtQty((float) $row['remaining_left']) ?> left</div>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td class="py-2.5 px-4 text-xs text-text-muted"><?= e($row['reference']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot class="bg-background border-t-2 border-border font-bold">
                <tr>
                    <td class="py-3 px-4 border-r border-border">Total</td>
                    <td class="py-3 px-4 border-r border-border"></td>
                    <td class="py-3 px-4 border-r border-border"></td>
                    <td class="py-3 px-4 text-right tabular-nums border-r border-border"><?= $fmtQty((float) $ledger['total_reserved']) ?></td>
                    <td class="py-3 px-4 text-right tabular-nums text-emerald-700 border-r border-border"><?= $fmtQty((float) $ledger['total_released']) ?></td>
                    <td class="py-3 px-4 text-center tabular-nums border-r border-border">Remaining <?= $fmtQty((float) $ledger['pending_sacks']) ?></td>
                    <td class="py-3 px-4"></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <p class="text-center text-xs text-text-muted mt-4">
        <?= e($storeName) ?> · Generated <?= date('M j, Y g:i A') ?>
    </p>
</div>

<script>
window.onload = function () {
    setTimeout(function () {
        window.print();
    }, 450);
};
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/print.php';
?>
