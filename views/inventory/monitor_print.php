<?php
$title = ($period['period_subtitle'] ?? 'END OF DAY') . ' — ' . $period['date_display'];
$printStyles = '
    @media print {
        @page { margin: 10mm; size: landscape; }
        body { background: white !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .no-print { display: none !important; }
    }
';
ob_start();
?>
<div class="max-w-7xl mx-auto p-4 sm:p-6 bg-white text-text-primary">
    <div class="no-print flex items-center justify-end gap-2 mb-4">
        <a href="javascript:window.close();" class="inline-flex items-center gap-2 rounded-lg border border-border px-4 py-2 text-sm font-medium text-text-primary hover:bg-background">
            Close
        </a>
        <button type="button" onclick="window.print();" class="inline-flex items-center gap-2 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white hover:bg-primary-hover">
            Print Monitor
        </button>
    </div>

    <?php
    $interactive = false;
    require __DIR__ . '/../partials/monitor-board.php';
    ?>

    <div class="mt-4 text-right text-[11px] text-text-muted">
        Generated <?= date('M j, Y g:i A') ?>
    </div>
</div>

<script>
window.onload = function () {
    if (window.lucide) {
        lucide.createIcons();
    }
    setTimeout(function () {
        window.print();
    }, 450);
};
</script>
<?php
$content = ob_get_clean();
require __DIR__ . '/../layouts/print.php';
?>
