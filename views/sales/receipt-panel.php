<?php
/**
 * Slide-in receipt panel and invoice number tooltip for the Sales list.
 * The receipt comes from the invoice page (/sales/{id}), so both always match.
 * Expects $openInvoice (id and number from ?invoice=, or null) and $invoiceNo.
 */
?>
<div id="receiptPanel" class="hidden fixed inset-0 z-50 overflow-hidden">
    <div id="receiptPanelBackdrop" class="print:hidden absolute inset-0 bg-text-primary/50 opacity-0 transition-opacity duration-300 motion-reduce:transition-none" aria-hidden="true"></div>
    <div id="receiptPanelDialog" role="dialog" aria-modal="true" aria-labelledby="receiptPanelTitle" tabindex="-1"
         class="absolute inset-y-0 right-0 flex w-full flex-col bg-background shadow-xl translate-x-full transition-transform duration-300 ease-out motion-reduce:transition-none focus:outline-none sm:max-w-2xl">
        <div class="print:hidden flex flex-shrink-0 items-start justify-between gap-3 border-b border-border bg-surface px-4 py-3 sm:px-6">
            <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                <h2 id="receiptPanelTitle" class="font-mono text-base font-semibold text-text-primary break-words sm:text-lg"></h2>
                <div id="receiptPanelStatus"></div>
            </div>
            <button type="button" id="receiptPanelClose" class="flex-shrink-0 rounded-md p-2 text-text-muted hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-primary" aria-label="Close receipt">
                <i data-lucide="x" class="h-5 w-5"></i>
            </button>
        </div>
        <div id="receiptPanelBody" class="min-h-0 flex-1 overflow-y-auto p-4 sm:p-6"></div>
        <div id="receiptPanelActions" class="print:hidden flex flex-shrink-0 flex-wrap gap-2 border-t border-border bg-surface px-4 py-3 empty:hidden sm:gap-3 sm:px-6"></div>
    </div>
</div>

<template id="receiptPanelLoading">
    <div class="flex flex-col items-center justify-center py-20 text-text-muted">
        <i data-lucide="loader-2" class="h-8 w-8 animate-spin motion-reduce:animate-none"></i>
        <p class="mt-3 text-sm" role="status">Loading receipt…</p>
    </div>
</template>

<template id="receiptPanelError">
    <div class="flex flex-col items-center justify-center py-20 text-center text-text-muted">
        <i data-lucide="alert-triangle" class="h-8 w-8 text-error"></i>
        <p class="mt-3 text-sm font-medium text-text-primary" role="alert">The receipt could not be loaded.</p>
        <button type="button" data-receipt-retry class="mt-4 inline-flex items-center rounded-md border border-border bg-surface px-4 py-2 text-sm font-medium text-text-primary shadow-sm hover:bg-background focus:outline-none focus:ring-2 focus:ring-primary">Try again</button>
    </div>
</template>

<!-- Visual only: the link's own label already gives screen readers the full number -->
<div id="invoiceNoTooltip" class="hidden print:hidden fixed z-40 rounded-md bg-text-primary px-2.5 py-1.5 text-xs font-medium text-white shadow-lg pointer-events-none whitespace-nowrap" aria-hidden="true"></div>

<style>
    @media print {
        /* Print only the receipt, laid out exactly like the invoice page */
        body.receipt-open > *:not(#receiptPanel) { display: none !important; }
        body.receipt-open #receiptPanel,
        body.receipt-open #receiptPanelDialog,
        body.receipt-open #receiptPanelBody {
            display: block !important;
            position: static !important;
            max-width: none !important;
            overflow: visible !important;
            transform: none !important;
            box-shadow: none !important;
            background: transparent !important;
            padding: 0 !important;
        }
        body.receipt-open #receiptPanel { padding: 1.5rem 1rem 0 !important; }
    }
    @media print and (min-width: 640px) {
        body.receipt-open #receiptPanel { padding: 1.5rem 1.5rem 0 !important; }
    }
    @media print and (min-width: 768px) {
        body.receipt-open #receiptPanel { padding: 1.5rem 2rem 0 !important; }
    }
</style>

<script>
(function () {
    const salesUrl = <?= json_encode(url('/sales'), JSON_HEX_TAG) ?>;
    const requested = <?= json_encode($openInvoice, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    const notFound = <?= json_encode($invoiceNo !== '' && !$openInvoice) ?>;

    const panel = document.getElementById('receiptPanel');
    const backdrop = document.getElementById('receiptPanelBackdrop');
    const dialog = document.getElementById('receiptPanelDialog');
    const title = document.getElementById('receiptPanelTitle');
    const status = document.getElementById('receiptPanelStatus');
    const body = document.getElementById('receiptPanelBody');
    const actions = document.getElementById('receiptPanelActions');
    const closeBtn = document.getElementById('receiptPanelClose');
    const tooltip = document.getElementById('invoiceNoTooltip');
    const scroller = document.querySelector('main');
    const listTitle = document.title;
    let current = null;   // { id, number } while the panel is open
    let opener = null;
    let request = null;
    let hideTimer = null;
    let goingBack = false;

    // Outside <main>, so locking its scroll does not affect them.
    document.body.append(panel, tooltip);

    function lockScroll(lock) {
        // Keep the scrollbar's width so the page does not shift.
        const gap = scroller.offsetWidth - scroller.clientWidth;
        scroller.style.paddingRight = lock && gap > 0 ? gap + 'px' : '';
        scroller.style.overflow = lock ? 'hidden' : '';
    }

    function showTemplate(id) {
        body.replaceChildren(document.getElementById(id).content.cloneNode(true));
        lucide.createIcons();
    }

    async function load(sale) {
        if (request) request.abort();
        const controller = request = new AbortController();
        status.replaceChildren();
        actions.replaceChildren();
        showTemplate('receiptPanelLoading');

        try {
            const response = await fetch(salesUrl + '/' + sale.id, { signal: controller.signal });
            if (response.redirected && response.url.includes('/login')) {
                window.location.href = response.url; // Session expired
                return;
            }
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const part = (name) => page.querySelector('[data-invoice-' + name + ']').innerHTML;
            const receipt = part('body');
            if (controller !== request) return;

            status.innerHTML = part('status');
            body.innerHTML = receipt;
            actions.innerHTML = part('actions').trim();
            body.scrollTop = 0;
            lucide.createIcons();
        } catch (error) {
            if (controller === request) showTemplate('receiptPanelError');
        }
    }

    function show(sale) {
        clearTimeout(hideTimer);
        hideTooltip();
        const wasOpen = current !== null;
        current = sale;
        title.textContent = sale.number;
        document.title = 'Invoice Details' + listTitle.slice(listTitle.indexOf(' — '));

        if (!wasOpen) {
            lockScroll(true);
            document.body.classList.add('receipt-open');
            panel.classList.remove('hidden');
            void dialog.offsetWidth; // Apply the off-screen position first, so it slides in.
            backdrop.classList.remove('opacity-0');
            dialog.classList.remove('translate-x-full');
        }
        closeBtn.focus({ preventScroll: true });
        load(sale);
    }

    function hide() {
        if (!current) return;
        const target = opener || document.querySelector('[data-receipt-view="' + current.id + '"]') || scroller;
        current = opener = null;
        if (request) request.abort();
        request = null;

        document.title = listTitle;
        document.body.classList.remove('receipt-open');
        backdrop.classList.add('opacity-0');
        dialog.classList.add('translate-x-full');
        lockScroll(false);
        if (target === scroller) scroller.tabIndex = -1;
        target.focus({ preventScroll: true });

        const instant = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        hideTimer = setTimeout(() => {
            panel.classList.add('hidden');
            // Also removes the receipt's own print rules from the page.
            body.replaceChildren();
        }, instant ? 0 : 300);
    }

    function listUrl(number) {
        const target = new URL(window.location.href);
        target.searchParams.delete('invoice');
        if (number) target.searchParams.set('invoice', number);
        return target;
    }

    function close() {
        if (!current) return;
        hide();
        // Undo our own history entry, so Back does not reopen the receipt.
        if (history.state && history.state.receipt) {
            goingBack = true;
            history.back();
        } else {
            history.replaceState(null, '', listUrl());
        }
    }

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-receipt-retry]')) {
            load(current);
            closeBtn.focus();
            return;
        }
        const link = event.target.closest('a[data-receipt-id]');
        // Ctrl, Shift or middle click still opens the full invoice page.
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        if (goingBack) return;

        const sale = { id: link.dataset.receiptId, number: link.dataset.invoice };
        if (current) {
            // From one receipt to another, such as a replacement sale
            history.replaceState(history.state && { receipt: sale }, '', listUrl(sale.number));
        } else {
            opener = link;
            history.pushState({ receipt: sale }, '', listUrl(sale.number));
        }
        show(sale);
    });

    window.addEventListener('popstate', (event) => {
        goingBack = false;
        const sale = event.state && event.state.receipt;
        if (sale) show(sale);
        else if (requested && listUrl(requested.number).href === window.location.href) show(requested);
        else hide();
    });

    closeBtn.addEventListener('click', close);
    backdrop.addEventListener('click', close);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            hideTooltip();
            close();
            return;
        }
        if (event.key !== 'Tab' || !current) return;

        // Keep Tab inside the panel.
        const items = [...dialog.querySelectorAll('a[href], button')];
        const first = items[0];
        const last = items[items.length - 1];
        const active = document.activeElement;
        if (!dialog.contains(active)) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus();
        } else if (event.shiftKey && active === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && active === last) {
            event.preventDefault();
            first.focus();
        }
    });

    // Fixed position, because the table wrapper would cut the tooltip off.
    function showTooltip(link) {
        tooltip.textContent = link.dataset.invoice;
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

    document.querySelectorAll('[data-invoice-no]').forEach((link) => {
        link.addEventListener('mouseenter', () => showTooltip(link));
        link.addEventListener('mouseleave', hideTooltip);
        link.addEventListener('focus', () => { if (link.matches(':focus-visible')) showTooltip(link); });
        link.addEventListener('blur', hideTooltip);
    });
    scroller.addEventListener('scroll', hideTooltip, { passive: true });

    // Opened or reloaded with ?invoice=
    document.addEventListener('DOMContentLoaded', () => {
        if (requested) {
            show(requested);
        } else if (notFound) {
            history.replaceState(null, '', listUrl());
            showToast('Invoice not found', 'That invoice does not exist. Showing the sales list instead.', 'error');
        }
    });
})();
</script>
