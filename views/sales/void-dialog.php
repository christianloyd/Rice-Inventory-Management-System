<?php /* Void confirmation, shared by the sales list panel and the invoice page. */ ?>
<div id="voidAuthModal" class="no-print fixed inset-0 z-[60] hidden overflow-y-auto" aria-labelledby="voidAuthTitle" aria-describedby="voidAuthText" role="dialog" aria-modal="true">
    <div class="fixed inset-0 bg-text-primary/50" aria-hidden="true"></div>
    <div class="flex min-h-full items-end justify-center p-4 text-center sm:items-center sm:p-0">
        <div class="relative w-full overflow-hidden rounded-lg border border-border bg-surface text-left shadow-xl sm:my-8 sm:max-w-lg">
            <form id="voidAuthForm" method="POST">
                <?= \App\Middleware\CsrfMiddleware::csrfField() ?>
                <div class="bg-surface px-4 pb-4 pt-5 sm:p-6 sm:pb-4">
                    <div class="sm:flex sm:items-start">
                        <div class="mx-auto flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-full bg-status-cancelBg sm:mx-0 sm:h-10 sm:w-10">
                            <i data-lucide="alert-triangle" class="h-6 w-6 text-error"></i>
                        </div>
                        <div class="mt-3 text-center sm:ml-4 sm:mt-0 sm:text-left w-full">
                            <h3 class="text-lg font-medium leading-6 text-text-primary" id="voidAuthTitle">Void this sale?</h3>
                            <div id="voidAuthText" class="mt-2 space-y-2 text-sm text-text-muted">
                                <p>You are about to void invoice <span id="voidAuthInvoice" class="font-mono font-semibold text-text-primary break-words"></span>. <strong class="font-semibold text-error">This action cannot be undone.</strong></p>
                                <p>The sacks on this invoice will be returned to stock. Enter an Admin password to continue.</p>
                            </div>
                            <div class="mt-4 text-left">
                                <label for="admin_password" class="block text-sm font-medium text-text-primary">Admin Password</label>
                                <input type="password" name="admin_password" id="admin_password" required autocomplete="off" class="mt-1 block w-full rounded-md border border-border bg-background px-3 py-2 shadow-sm focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary sm:text-sm">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="bg-background px-4 py-3 sm:flex sm:flex-row-reverse sm:px-6">
                    <button type="submit" class="inline-flex w-full justify-center rounded-md border border-transparent bg-error px-4 py-2 text-base font-medium text-white shadow-sm hover:opacity-90 focus:outline-none focus:ring-2 focus:ring-error focus:ring-offset-2 sm:ml-3 sm:w-auto sm:text-sm">
                        Void Sale
                    </button>
                    <button type="button" onclick="closeVoidAuthModal()" class="mt-3 inline-flex w-full justify-center rounded-md border border-border bg-surface px-4 py-2 text-base font-medium text-text-primary shadow-sm hover:bg-background focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2 sm:mt-0 sm:w-auto sm:text-sm">
                        Cancel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('voidAuthModal');
    const form = document.getElementById('voidAuthForm');
    const password = document.getElementById('admin_password');
    let opener = null;

    // Outside <main>, so it always sits above the receipt panel.
    document.body.append(modal);

    window.openVoidAuthModal = function (button) {
        opener = button;
        form.action = button.dataset.voidUrl;
        document.getElementById('voidAuthInvoice').textContent = button.dataset.invoice;
        password.value = '';
        modal.classList.remove('hidden');
        password.focus();
    };

    window.closeVoidAuthModal = function () {
        modal.classList.add('hidden');
        password.value = '';
        if (opener) opener.focus();
        opener = null;
    };

    // Capture phase, so Esc and Tab are handled here before the panel underneath sees them.
    document.addEventListener('keydown', (event) => {
        if (modal.classList.contains('hidden')) return;
        if (event.key === 'Escape') {
            event.stopPropagation();
            closeVoidAuthModal();
        } else if (event.key === 'Tab') {
            event.stopPropagation();
            const items = [...form.querySelectorAll('input:not([type="hidden"]), button')];
            const index = items.indexOf(document.activeElement);
            event.preventDefault();
            items[(index + (event.shiftKey ? -1 : 1) + items.length) % items.length].focus();
        }
    }, true);
})();
</script>
