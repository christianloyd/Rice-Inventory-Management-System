<?php
$title = 'Control Sheet – No. ' . e($controlNumber);
$printStyles = <<<CSS
    /* ── Base ── */
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        font-family: 'Courier New', Courier, monospace;
        font-size: 9.5pt;
        background: #f5f5f5;
        color: #111;
        padding: 20px;
    }

    /* ── Screen toolbar ── */
    .toolbar {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        margin-bottom: 20px;
        padding: 10px 16px;
        background: #1e293b;
        border-radius: 8px;
        color: #fff;
    }
    .toolbar a { color: #94a3b8; text-decoration: none; font-size: 0.85rem; }
    .toolbar a:hover { color: #fff; }
    .toolbar .sep { color: #475569; }
    .toolbar-title { font-size: 0.95rem; font-weight: 600; flex: 1; }
    .btn-print {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 18px; background: transparent; color: #cbd5e1;
        border: 1px solid #475569; border-radius: 6px; font-size: 0.9rem; font-weight: 600;
        cursor: pointer; transition: background 0.15s;
    }
    .btn-print:hover { color: #fff; border-color: #94a3b8; }
    .btn-print:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
    /* The copy to print next */
    .btn-print.is-next { background: #0ea5e9; border-color: #0ea5e9; color: #fff; }
    .btn-print.is-next:hover { background: #0284c7; }

    /* ── Sheet: 105mm of content, the same on screen and on paper ── */
    .receipt-copy {
        box-sizing: content-box;
        width: 105mm; margin: 0 auto;
        background: #fff; border: 1px solid #ccc;
        padding: 8mm;
    }

    /* Copy badge, on its own line so it never covers the business name */
    .copy-row { text-align: right; margin-bottom: 6px; }
    .copy-label {
        display: inline-block;
        font-size: 8pt; font-weight: 700;
        letter-spacing: 0.06em; text-transform: uppercase;
        color: #333; border: 1px solid #777; padding: 2px 7px; border-radius: 3px;
    }

    /* ── Header ── */
    .biz-name { font-size: 14pt; font-weight: 700; text-align: center; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 3px; }
    .biz-addr { font-size: 9pt; text-align: center; color: #333; }

    /* ── Title row ── */
    .title-row { display: flex; justify-content: space-between; align-items: baseline; border-bottom: 2px solid #111; padding-bottom: 3px; margin: 12px 0 10px; }
    .sheet-title { font-size: 12pt; font-weight: 700; text-decoration: underline; text-underline-offset: 3px; letter-spacing: 0.05em; }
    .date-field { font-size: 9.5pt; }

    /* ── Field rows ── */
    .field-row { display: flex; align-items: baseline; gap: 6px; margin-bottom: 6px; }
    .field-label { font-size: 9.5pt; font-weight: 700; white-space: nowrap; min-width: 62px; }
    .field-value { flex: 1; border-bottom: 1px solid #555; font-size: 9.5pt; padding-bottom: 1px; min-height: 16px; }

    /* ── Items table ── */
    .items-table { width: 100%; border-collapse: collapse; margin: 10px 0 8px; font-size: 9.5pt; line-height: 1.25; }
    .items-table th, .items-table td { padding: 2px 0 2px 8px; vertical-align: top; text-align: right; white-space: nowrap; }
    .items-table thead th { font-weight: 700; border-bottom: 1px solid #555; }
    .items-table th:first-child, .items-table td:first-child { padding-left: 0; text-align: left; color: #555; }
    /* The description takes the leftover width and wraps, so the numbers are never cut */
    .items-table th:nth-child(2), .items-table td:nth-child(2) { width: 100%; text-align: left; white-space: normal; overflow-wrap: anywhere; }
    .items-table th:nth-child(2) { overflow-wrap: normal; }
    .items-table tbody td:last-child { font-weight: 600; }
    .items-table tbody tr { break-inside: avoid; }
    .items-table .blank-row td { border-top: 1px solid #ccc; padding-top: 5px; }
    .items-table tbody tr:last-child td { border-bottom: 1px solid #333; }

    /* ── Total ── */
    .total-row { display: flex; justify-content: flex-end; gap: 24px; font-size: 10pt; font-weight: 700; margin-bottom: 14px; }

    /* ── Bottom row ── */
    .bottom-row { display: flex; align-items: flex-end; justify-content: space-between; gap: 12px; margin-top: 24px; break-inside: avoid; }
    .ctrl-no-label { font-size: 7.5pt; text-transform: uppercase; color: #888; letter-spacing: 0.06em; margin-bottom: 2px; }
    .ctrl-no { font-size: 14pt; font-weight: 900; color: #b91c1c; letter-spacing: 0.08em; font-family: 'Courier New', Courier, monospace; }
    .sig-block { text-align: center; width: 42mm; }
    .sig-line { border-top: 1.5px solid #333; margin-bottom: 3px; }
    .sig-label { font-size: 7.5pt; color: #555; text-transform: uppercase; letter-spacing: 0.05em; }
    .sig-name  { font-size: 9pt; font-weight: 700; color: #111; margin-top: 1px; }

    @media screen and (max-width: 520px) {
        body { padding: 12px; }
        .receipt-copy { box-sizing: border-box; width: 100%; padding: 16px; }
    }

    /* ── Print: one A4 portrait sheet per copy ── */
    @media print {
        /* No page margin leaves the browser no room for its own header, footer or URL */
        @page { size: A4 portrait; margin: 0; }
        body { background: white !important; padding: 0; }
        .toolbar { display: none !important; }
        .receipt-copy {
            border: none; padding: 12mm 0;
            -webkit-box-decoration-break: clone; box-decoration-break: clone;
        }
    }
CSS;

ob_start();
?>

<!-- Screen-only toolbar -->
<div class="toolbar">
    <a href="<?= url('/sales/' . $sale['id']) ?>">← Back to Invoice</a>
    <span class="sep">|</span>
    <span class="toolbar-title">Control Sheet — No. <?= e($controlNumber) ?> | Txn: <?= e($sale['transaction_no']) ?></span>
    <button type="button" class="btn-print is-next" data-copy="CASHIER COPY">🖨 1. Print Cashier Copy</button>
    <button type="button" class="btn-print" data-copy="CUSTOMER COPY">🖨 2. Print Customer Copy</button>
</div>

    <!-- One sheet per print. The script below sets which copy it is. -->
    <div class="receipt-copy">
        <div class="copy-row"><span class="copy-label" id="copyLabel">CASHIER COPY</span></div>

        <!-- Business Header -->
        <div class="biz-name">MAE CONSUMER GOODS TRADING</div>
        <div class="biz-addr">Bagong Buhay, Balangasan Dist., Pagadian City</div>
        <div class="biz-addr"><?= e(\App\Models\Setting::get('store_contact', '')) ?></div>

        <!-- Title Row -->
        <div class="title-row">
            <div>
                <span class="sheet-title">CONTROL SHEET</span>
            </div>
            <div style="text-align:right;">
                <span class="date-field">Date:&nbsp;<strong><?= date('m/d/Y', strtotime($sale['sale_date'] ?? $sale['created_at'])) ?></strong></span>
                <?php if (!empty($sale['sale_date']) && date('Y-m-d', strtotime($sale['sale_date'])) !== date('Y-m-d', strtotime($sale['created_at']))): ?>
                    <br><span class="date-field" style="font-size:8pt; color:#555;">(Recorded on <?= date('m/d/Y h:i A', strtotime($sale['created_at'])) ?>)</span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Customer Fields -->
        <div class="field-row">
            <span class="field-label">Name:</span>
            <span class="field-value"><?= e($sale['customer_name'] ?: 'Walk-in Customer') ?></span>
        </div>
        <?php if (($sale['payment_method'] ?? '') === 'cheque'): ?>
        <div class="field-row">
            <span class="field-label">Payment:</span>
            <span class="field-value">CHEQUE &mdash; <strong>No. <?= e($sale['cheque_number'] ?? 'N/A') ?></strong><?= !empty($sale['cheque_date']) ? ' (Clearance: ' . date('m/d/Y', strtotime($sale['cheque_date'])) . ')' : '' ?></span>
        </div>
        <?php endif; ?>
        <div class="field-row">
            <span class="field-label">Address:</span>
            <span class="field-value">&nbsp;</span>
        </div>

        <!-- Item List -->
        <table class="items-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Item / Description</th>
                    <th>Price</th>
                    <th>Qty</th>
                    <th>Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $idx => $item): ?>
                <tr>
                    <td><?= $idx + 1 ?></td>
                    <td>
                        <?= e($item['variant_name']) ?><?= !empty($item['variant_unit']) ? ' (' . e($item['variant_unit']) . ')' : '' ?>
                        <?php if (in_array($item['remark'], ['tbt', 'utang']) && (float)$item['quantity_taken'] < (float)$item['quantity']): ?>
                            <br><span style="font-size: 8pt; color: #555;">[Released: <?= number_format($item['quantity_taken']) ?> | TBT: <?= number_format($item['quantity'] - $item['quantity_taken']) ?>]</span>
                        <?php endif; ?>
                    </td>
                    <td>&#8369;<?= number_format($item['unit_price'], 2) ?></td>
                    <td><?= number_format($item['quantity']) ?></td>
                    <td>&#8369;<?= number_format($item['subtotal'], 2) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php
                // Room for extra items: at least 2 blank rows, and never fewer than 5 rows in all
                $blankRows = max(2, 5 - count($items));
                for ($p = 0; $p < $blankRows; $p++): ?>
                <tr class="blank-row">
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                    <td>&nbsp;</td>
                </tr>
                <?php endfor; ?>
            </tbody>
        </table>

        <!-- Total -->
        <?php $receiptSubtotal = $sale['total_amount'] + ($sale['discount'] ?? 0); ?>
        <?php if (!empty($sale['discount']) && $sale['discount'] > 0): ?>
        <div class="total-row" style="margin-bottom:2px; font-weight: normal;">
            <span>SUBTOTAL:</span>
            <span>&#8369;<?= number_format($receiptSubtotal, 2) ?></span>
        </div>
        <div class="total-row" style="margin-bottom:2px; font-weight: normal;">
            <span>DISCOUNT:</span>
            <span>-&#8369;<?= number_format($sale['discount'], 2) ?></span>
        </div>
        <?php endif; ?>
        <div class="total-row">
            <span>TOTAL:</span>
            <span>&#8369;<?= number_format($sale['total_amount'], 2) ?></span>
        </div>

        <?php if (($sale['status'] ?? '') === 'exchanged'): ?>
        <?php
            // Fetch the original sale that was exchanged into this one
            $origStmt = \App\Support\Database::getInstance()->prepare(
                "SELECT transaction_no, control_number, total_amount FROM sales WHERE exchanged_to_sale_id = ? LIMIT 1"
            );
            $origStmt->execute([$sale['id']]);
            $origForReceipt = $origStmt->fetch();
        ?>
        <?php if ($origForReceipt): ?>
        <div style="border:2px dashed #b91c1c;padding:8px 10px;margin:8px 0;font-size:9pt;">
            <div style="font-weight:900;text-transform:uppercase;letter-spacing:.07em;margin-bottom:4px;color:#b91c1c;">★ EXCHANGE TRANSACTION ★</div>
            <div>Old Receipt No.: <strong><?= e($origForReceipt['transaction_no']) ?></strong><?= $origForReceipt['control_number'] ? ' (Control No. ' . e($origForReceipt['control_number']) . ')' : '' ?></div>
            <div>Old Amount:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&#8369;<?= number_format($origForReceipt['total_amount'], 2) ?></div>
            <div>New Amount:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&#8369;<?= number_format($sale['total_amount'], 2) ?></div>
            <div style="margin-top:4px;border-top:1px solid #b91c1c;padding-top:4px;font-weight:700;">
                Amount Paid (Difference):&nbsp;
                &#8369;<?= number_format($sale['amount_paid_difference'] ?? 0, 2) ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <?php 
        $isCheque = (($sale['payment_method'] ?? '') === 'cheque');
        $hasUtang = false;
        foreach ($items as $itm) {
            if (($itm['remark'] ?? '') === 'utang') {
                $hasUtang = true;
                break;
            }
        }
        $isFullyPaid = ($sale['payment_status'] ?? '') === 'paid';
        ?>

        <?php
        // Cheque and unpaid utang amounts have their own box below
        $change = round((float)$sale['amount_tendered'] - (float)$sale['total_amount'], 2);
        $isExchangeSale = str_starts_with($sale['transaction_no'], 'EXC-');
        ?>
        <?php if (!$isCheque && (!$hasUtang || $change > 0)): ?>
        <div class="total-row" style="margin:-10px 0 2px; font-weight: normal;">
            <!-- An exchange also counts the old receipt's value as paid -->
            <span><?= $isExchangeSale ? 'OLD RECEIPT + CASH:' : 'CASH TENDERED:' ?></span>
            <span>&#8369;<?= number_format($sale['amount_tendered'], 2) ?></span>
        </div>
        <div class="total-row">
            <span>CHANGE:</span>
            <span>&#8369;<?= number_format(max(0, $change), 2) ?></span>
        </div>
        <?php endif; ?>

        <?php if ($isCheque): ?>
        <div style="border:2px dashed #0284c7;padding:8px 10px;margin:8px 0;font-size:9pt;background-color:#f0f9ff;">
            <div style="font-weight:900;text-transform:uppercase;letter-spacing:.07em;margin-bottom:4px;color:#0369a1;text-align:center;">
                ★ CHEQUE PAYMENT <?= $isFullyPaid ? '(FULLY PAID)' : '' ?> ★
            </div>
            <div>Cheque No.:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;<strong><?= e($sale['cheque_number'] ?? 'N/A') ?></strong></div>
            <?php if (!empty($sale['cheque_date'])): ?>
            <div>Clearance Date:&nbsp;&nbsp;<?= date('m/d/Y', strtotime($sale['cheque_date'])) ?></div>
            <?php endif; ?>
            <div style="margin-top:4px;border-top:1px solid #bae6fd;padding-top:4px;">
                <div>Total Amount:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&#8369;<?= number_format($sale['total_amount'], 2) ?></div>
                <div>Cheque Tendered:&nbsp;&#8369;<?= number_format($sale['amount_tendered'], 2) ?></div>
                <?php if (!$isFullyPaid): ?>
                <div style="margin-top:2px;font-weight:700;color:#b91c1c;">
                    Remaining Balance:&nbsp;&#8369;<?= number_format(max(0, $sale['total_amount'] - $sale['amount_tendered']), 2) ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php elseif ($hasUtang): ?>
        <div style="border:2px dashed <?= $isFullyPaid ? '#16a34a' : '#b91c1c' ?>;padding:8px 10px;margin:8px 0;font-size:9pt;<?= $isFullyPaid ? 'background-color:#ebfdf0;' : '' ?>">
            <?php if ($isFullyPaid): ?>
                <div style="font-weight:900;text-transform:uppercase;letter-spacing:.07em;margin-bottom:4px;color:#16a34a;text-align:center;">★ FULLY PAID ★</div>
            <?php else: ?>
                <div style="font-weight:900;text-transform:uppercase;letter-spacing:.07em;margin-bottom:4px;color:#b91c1c;text-align:center;">★ UTANG (CREDIT) ★</div>
            <?php endif; ?>
            <div>Total Amount:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&#8369;<?= number_format($sale['total_amount'], 2) ?></div>
            <div>Amount Paid:&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&#8369;<?= number_format($sale['amount_tendered'], 2) ?></div>
            <?php if (!$isFullyPaid): ?>
            <div style="margin-top:4px;border-top:1px solid #b91c1c;padding-top:4px;font-weight:700;">
                Remaining Balance:&nbsp;
                &#8369;<?= number_format(max(0, $sale['total_amount'] - $sale['amount_tendered']), 2) ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Control Number (left) + Signature (right) -->
        <div class="bottom-row">
            <div>
                <div class="ctrl-no-label">Control No.</div>
                <div class="ctrl-no">No. <?= e($controlNumber) ?></div>
                <div style="font-size: 8pt; color: #555; margin-top: 4px;">
                    <strong><?= e($sale['transaction_no']) ?></strong>
                    <?php if (!empty($sale['cheque_number'])): ?>
                        <div style="color: #0369a1; font-weight: bold; margin-top: 2px;">Cheque: <?= e($sale['cheque_number']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="sig-block">
                <div class="sig-line"></div>
                <div class="sig-label">Signature / Received by</div>
                <div class="sig-name"><?= e($printedBy) ?></div>
            </div>
        </div>
    </div><!-- /.receipt-copy -->

<script>
(function () {
    const label = document.getElementById('copyLabel');
    const buttons = [...document.querySelectorAll('[data-copy]')];
    const [cashier, customer] = buttons;

    function markNext(button) {
        buttons.forEach((other) => other.classList.toggle('is-next', other === button));
    }

    function printCopy(button) {
        label.textContent = button.dataset.copy;
        window.print();
    }

    buttons.forEach((button) => button.addEventListener('click', () => printCopy(button)));

    // After the cashier copy, the next print is the customer copy, including with Ctrl+P.
    window.addEventListener('afterprint', () => {
        const next = label.textContent === cashier.dataset.copy ? customer : cashier;
        markNext(next);
        next.focus();
        // Phones can report "done" before they draw the page, so there only the buttons change the label.
        if (window.matchMedia('(hover: hover)').matches) label.textContent = next.dataset.copy;
    });

    <?php if (isset($_GET['autoprint'])): ?>
    // Delay slightly to ensure fonts/styles are fully rendered
    window.addEventListener('load', () => setTimeout(() => printCopy(cashier), 300));
    <?php endif; ?>
})();
</script>

<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/print.php';
?>
