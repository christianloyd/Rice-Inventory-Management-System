<?php
/**
 * Slide-in details panel and return number tooltip for the Stock Returns list.
 * Expects $returns. Each return's details sit in a <template>, so opening the
 * panel needs no request.
 */
$labelClass = 'text-xs font-medium text-text-muted uppercase tracking-wider';
$valueClass = 'mt-1 text-sm font-medium text-text-primary break-words';
?>
<?php foreach ($returns as $r): ?>
<template id="return-details-<?= (int) $r['id'] ?>" data-return-no="<?= e($r['return_no']) ?>" data-print-url="<?= url('/stock-returns/' . $r['id'] . '/print') ?>">
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-background p-4">
        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
            -<?= number_format($r['quantity']) ?> sacks
        </span>
        <span class="text-base font-bold text-text-primary">₱<?= number_format((float) $r['quantity'] * (float) ($r['cost_per_unit'] ?? 0), 2) ?></span>
    </div>

    <dl class="mt-6 grid grid-cols-1 gap-x-4 gap-y-5 sm:grid-cols-2">
        <div>
            <dt class="<?= $labelClass ?>">Date</dt>
            <dd class="<?= $valueClass ?>"><?= date('M j, Y', strtotime($r['return_date'] ?? $r['created_at'])) ?></dd>
        </div>
        <div>
            <dt class="<?= $labelClass ?>">Supplier</dt>
            <dd class="<?= $valueClass ?>"><?= e($r['supplier_name']) ?></dd>
        </div>
        <div>
            <dt class="<?= $labelClass ?>">Rice Variant</dt>
            <dd class="<?= $valueClass ?>">
                <?= e($r['variant_name']) ?>
                <?php if (!empty($r['variant_unit'])): ?>
                    <span class="text-xs font-normal text-text-muted">(<?= e($r['variant_unit']) ?>)</span>
                <?php endif; ?>
            </dd>
        </div>
        <div>
            <dt class="<?= $labelClass ?>">Unit Cost Credited</dt>
            <dd class="<?= $valueClass ?>">₱<?= number_format((float) ($r['cost_per_unit'] ?? 0), 2) ?></dd>
        </div>
        <div class="sm:col-span-2">
            <dt class="<?= $labelClass ?>">Origin Shipment</dt>
            <dd class="<?= $valueClass ?>">
                <a href="<?= url('/stock-ins/' . $r['stock_in_id']) ?>" class="text-primary hover:underline">STI-<?= str_pad($r['stock_in_id'], 5, '0', STR_PAD_LEFT) ?></a>
                <?php if (!empty($r['stock_in_reference'])): ?>
                    <div class="text-xs font-normal text-text-muted">Ref: <?= e($r['stock_in_reference']) ?></div>
                <?php endif; ?>
            </dd>
        </div>
        <div class="sm:col-span-2">
            <dt class="<?= $labelClass ?>">Reason</dt>
            <dd class="<?= $valueClass ?> bg-background p-3 rounded border border-border"><?= e($r['reason']) ?></dd>
        </div>
        <?php if (!empty($r['notes'])): ?>
        <div class="sm:col-span-2">
            <dt class="<?= $labelClass ?>">Additional Remarks</dt>
            <dd class="<?= $valueClass ?> bg-background p-3 rounded border border-border"><?= nl2br(e($r['notes'])) ?></dd>
        </div>
        <?php endif; ?>
        <div>
            <dt class="<?= $labelClass ?>">Processed By</dt>
            <dd class="<?= $valueClass ?>"><?= e($r['returned_by_name'] ?? 'System') ?></dd>
        </div>
        <div>
            <dt class="<?= $labelClass ?>">Recorded On</dt>
            <dd class="<?= $valueClass ?>"><?= date('M j, Y h:i A', strtotime($r['created_at'])) ?></dd>
        </div>
    </dl>
</template>
<?php endforeach; ?>

<div id="returnPanel" class="hidden fixed inset-0 z-50 overflow-hidden print:hidden">
    <div id="returnPanelBackdrop" class="absolute inset-0 bg-text-primary/50 opacity-0 transition-opacity duration-300 motion-reduce:transition-none" aria-hidden="true"></div>
    <div id="returnPanelDialog" role="dialog" aria-modal="true" aria-labelledby="returnPanelTitle" tabindex="-1"
         class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-surface shadow-xl translate-x-full transition-transform duration-300 ease-out motion-reduce:transition-none focus:outline-none">
        <div class="flex flex-shrink-0 items-start justify-between gap-3 border-b border-border px-4 py-4 sm:px-6">
            <div class="min-w-0">
                <p class="text-xs text-text-muted">Return details</p>
                <h2 id="returnPanelTitle" class="text-lg font-semibold text-text-primary break-words"></h2>
            </div>
            <button type="button" id="returnPanelClose" class="flex-shrink-0 rounded-md p-2 text-text-muted hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-primary" aria-label="Close details">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>
        <div id="returnPanelBody" class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-6"></div>
        <div class="flex-shrink-0 border-t border-border bg-background px-4 py-3 sm:px-6">
            <a id="returnPanelPrint" href="#" target="_blank" rel="noopener" class="inline-flex w-full items-center justify-center rounded-md border border-border bg-white px-4 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-surface focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2">
                <i data-lucide="printer" class="-ml-1 mr-2 h-4 w-4 text-text-muted"></i>
                Print Return Slip
            </a>
        </div>
    </div>
</div>

<!-- Visual only: the link's aria-label already gives screen readers the full number -->
<div id="returnNoTooltip" class="hidden fixed z-40 rounded-md bg-text-primary px-2.5 py-1.5 text-xs font-medium text-white shadow-lg pointer-events-none whitespace-nowrap" aria-hidden="true"></div>

<script>
(function () {
    const panel = document.getElementById('returnPanel');
    const backdrop = document.getElementById('returnPanelBackdrop');
    const dialog = document.getElementById('returnPanelDialog');
    const body = document.getElementById('returnPanelBody');
    const closeBtn = document.getElementById('returnPanelClose');
    const scroller = document.querySelector('main');
    const tooltip = document.getElementById('returnNoTooltip');
    let trigger = null;
    let hideTimer = null;

    // Outside <main>, so locking its scroll does not affect them.
    document.body.append(panel, tooltip);

    function lockScroll(lock) {
        // Keep the scrollbar's width so the page does not shift.
        const gap = scroller.offsetWidth - scroller.clientWidth;
        scroller.style.paddingRight = lock && gap > 0 ? gap + 'px' : '';
        scroller.style.overflow = lock ? 'hidden' : '';
    }

    function openPanel(button) {
        const details = document.getElementById('return-details-' + button.dataset.returnId);
        if (!details || trigger) return;

        clearTimeout(hideTimer);
        hideTooltip();
        trigger = button;
        document.getElementById('returnPanelTitle').textContent = details.dataset.returnNo;
        document.getElementById('returnPanelPrint').href = details.dataset.printUrl;
        body.replaceChildren(details.content.cloneNode(true));
        body.scrollTop = 0;

        lockScroll(true);
        panel.classList.remove('hidden');
        void dialog.offsetWidth; // Apply the off-screen position first, so it slides in.
        backdrop.classList.remove('opacity-0');
        dialog.classList.remove('translate-x-full');
        closeBtn.focus({ preventScroll: true });
    }

    function closePanel() {
        if (!trigger) return;
        const button = trigger;
        trigger = null;

        backdrop.classList.add('opacity-0');
        dialog.classList.add('translate-x-full');
        lockScroll(false);
        button.focus({ preventScroll: true });

        const instant = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        hideTimer = setTimeout(() => panel.classList.add('hidden'), instant ? 0 : 300);
    }

    document.querySelectorAll('[data-return-id]').forEach((button) => {
        button.addEventListener('click', () => openPanel(button));
    });
    closeBtn.addEventListener('click', closePanel);
    backdrop.addEventListener('click', closePanel);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            hideTooltip();
            closePanel();
            return;
        }
        if (event.key !== 'Tab' || !trigger) return;

        // Keep Tab inside the panel.
        const items = [...dialog.querySelectorAll('a[href], button')];
        const first = items[0];
        const last = items[items.length - 1];
        const current = document.activeElement;
        if (!items.includes(current)) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus();
        } else if (event.shiftKey && current === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && current === last) {
            event.preventDefault();
            first.focus();
        }
    });

    // Fixed position, because the table wrapper would cut the tooltip off.
    function showTooltip(link) {
        tooltip.textContent = link.dataset.fullNo;
        tooltip.classList.remove('hidden');
        const rect = link.getBoundingClientRect();
        const above = rect.top - tooltip.offsetHeight - 6;
        const maxLeft = window.innerWidth - tooltip.offsetWidth - 8;
        tooltip.style.left = Math.max(8, Math.min(rect.left, maxLeft)) + 'px';
        tooltip.style.top = (above > 8 ? above : rect.bottom + 6) + 'px';
    }

    function hideTooltip() {
        tooltip.classList.add('hidden');
    }

    document.querySelectorAll('[data-full-no]').forEach((link) => {
        link.addEventListener('mouseenter', () => showTooltip(link));
        link.addEventListener('mouseleave', hideTooltip);
        link.addEventListener('focus', () => showTooltip(link));
        link.addEventListener('blur', hideTooltip);
    });
    scroller.addEventListener('scroll', hideTooltip, { passive: true });
})();
</script>
