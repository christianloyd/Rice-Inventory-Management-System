<!-- views/partials/sidebar.php -->
<?php
$role = $_SESSION['role'] ?? '';
$canStockIn = $role === 'admin' || ($role === 'staff' && !empty($_SESSION['can_record_stock_in']));
$everyone = ['admin', 'staff', 'viewer'];

// Most frequent tasks, reachable in one click from any page.
$quickActions = [];
if (in_array($role, ['admin', 'staff'], true)) {
    $quickActions[] = ['name' => 'Delivery', 'title' => 'New delivery', 'href' => '/deliveries/create', 'icon' => 'truck'];
    if ($canStockIn) {
        $quickActions[] = ['name' => 'Stock-In', 'title' => 'New stock-in', 'href' => '/stock-ins/create', 'icon' => 'package-plus'];
    }
}

// Grouped by task. Groups stay open so no page needs an extra click.
$navGroups = [
    '' => [
        ['name' => 'Dashboard',     'href' => '/dashboard',     'icon' => 'layout-dashboard', 'roles' => $everyone],
    ],
    'Daily Work' => [
        ['name' => 'Sales',         'href' => '/sales',         'icon' => 'shopping-cart',    'roles' => $everyone],
        ['name' => 'Deliveries',    'href' => '/deliveries',    'icon' => 'truck',            'roles' => $everyone],
        ['name' => 'Expenses',      'href' => '/expenses',      'icon' => 'receipt',          'roles' => ['admin', 'staff']],
    ],
    'To Follow Up' => [
        ['name' => 'Utang Monitor', 'href' => '/utang',         'icon' => 'calendar-days',    'roles' => $everyone],
        ['name' => 'TBT Monitor',   'href' => '/tbt',           'icon' => 'clock',            'roles' => $everyone],
    ],
    'Rice Stock' => [
        ['name' => 'Inventory',     'href' => '/inventory',     'icon' => 'boxes',            'roles' => $everyone],
        ['name' => 'Stock-In',      'href' => '/stock-ins',     'icon' => 'package-plus',     'roles' => $everyone],
        ['name' => 'Stock Returns', 'href' => '/stock-returns', 'icon' => 'corner-up-left',   'roles' => $everyone],
        ['name' => 'Rice & Prices', 'href' => '/catalog',       'icon' => 'wheat',            'roles' => $everyone],
    ],
    'Management' => [
        ['name' => 'Reports',       'href' => '/reports',       'icon' => 'file-bar-chart-2', 'roles' => $everyone],
        ['name' => 'Audit Logs',    'href' => '/audit-logs',    'icon' => 'history',          'roles' => ['admin']],
        ['name' => 'Users',         'href' => '/users',         'icon' => 'users',            'roles' => ['admin']],
        ['name' => 'Settings',      'href' => '/settings',      'icon' => 'settings',         'roles' => ['admin']],
    ],
];

$currentPath = rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
$isActive = static function (string $path) use ($currentPath): bool {
    $target = (string) parse_url(\url($path), PHP_URL_PATH);
    return $currentPath === $target || str_starts_with($currentPath, $target . '/');
};
?>
<div id="sidebarBackdrop" class="hidden md:hidden fixed inset-0 z-40 bg-text-primary/50" aria-hidden="true"></div>

<div id="sidebar" class="invisible -translate-x-full md:visible md:translate-x-0 fixed md:static inset-y-0 left-0 z-40 md:z-auto flex flex-col w-64 h-full border-r border-border bg-surface transition-all duration-200 md:transition-none">
    <div class="flex items-center flex-shrink-0 h-16 px-4 border-b border-border">
        <img src="<?= url('/assets/img/logo.png') ?>" alt="" class="h-10 w-10 object-contain flex-shrink-0">
        <span class="ml-3 flex-1 min-w-0 text-sm font-bold text-primary leading-tight"><?= e(\App\Models\Setting::get('app_name', 'MAE CONSUMER')) ?></span>
        <button type="button" id="sidebarClose" class="md:hidden p-2 rounded-md text-text-muted hover:text-text-primary focus:outline-none focus:ring-2 focus:ring-primary" aria-label="Close menu">
            <i data-lucide="x" class="h-5 w-5"></i>
        </button>
    </div>

    <?php if (in_array($role, ['admin', 'staff'], true)): ?>
    <div class="flex-shrink-0 p-3 space-y-2 border-b border-border">
        <a href="<?= url('/sales/create') ?>" class="flex items-center justify-center w-full px-3 py-2.5 rounded-md bg-primary text-white text-sm font-semibold hover:bg-primary-hover focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-primary">
            <i data-lucide="plus" class="mr-2 h-5 w-5"></i>
            New Sale
        </a>
        <div class="flex space-x-2">
            <?php foreach ($quickActions as $action): ?>
            <a href="<?= url($action['href']) ?>" title="<?= $action['title'] ?>" aria-label="<?= $action['title'] ?>" class="flex-1 flex items-center justify-center px-2 py-2 rounded-md border border-border text-xs font-medium text-text-primary hover:bg-background hover:text-primary focus:outline-none focus:ring-2 focus:ring-primary">
                <i data-lucide="plus" class="mr-1 h-4 w-4"></i>
                <?= $action['name'] ?>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <nav id="sidebarNav" class="flex-1 min-h-0 overflow-y-auto px-3 py-3" aria-label="Main menu">
        <?php foreach ($navGroups as $group => $items):
            $items = array_filter($items, static fn(array $item): bool => in_array($role, $item['roles'], true));
            if (!$items) continue;
        ?>
        <div class="mb-3">
            <?php if ($group !== ''): ?>
            <p class="px-3 mb-1 text-xs font-semibold text-text-muted"><?= $group ?></p>
            <?php endif; ?>
            <?php foreach ($items as $item): $active = $isActive($item['href']); ?>
            <a href="<?= url($item['href']) ?>" <?= $active ? 'aria-current="page"' : '' ?> class="<?= $active ? 'bg-primary/10 text-primary font-semibold' : 'text-text-primary font-medium hover:bg-background hover:text-primary' ?> group flex items-center px-3 py-2 md:py-1.5 text-sm rounded-md focus:outline-none focus:ring-2 focus:ring-inset focus:ring-primary">
                <i data-lucide="<?= $item['icon'] ?>" class="<?= $active ? 'text-primary' : 'text-text-muted group-hover:text-primary' ?> mr-3 flex-shrink-0 h-5 w-5"></i>
                <?= e($item['name']) ?>
            </a>
            <?php endforeach; ?>
        </div>
        <?php endforeach; ?>
    </nav>

    <div class="flex-shrink-0 flex items-center border-t border-border px-4 py-3 bg-background/50">
        <div class="flex-1 min-w-0">
            <p class="text-sm font-medium text-text-primary truncate"><?= e($_SESSION['full_name'] ?? 'User') ?></p>
            <p class="text-xs text-text-muted"><?= e(ucfirst($role)) ?></p>
        </div>
        <button type="button" onclick="showConfirmModal('<?= url('/logout') ?>', 'Sign Out', 'Are you sure you want to sign out of the application?', 'warning')" class="p-2 rounded-md text-text-muted hover:text-error focus:outline-none focus:ring-2 focus:ring-primary transition-colors" title="Sign out" aria-label="Sign out">
            <i data-lucide="log-out" class="h-5 w-5"></i>
        </button>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var sidebar = document.getElementById('sidebar');
    var backdrop = document.getElementById('sidebarBackdrop');
    var openBtn = document.getElementById('sidebarOpen');
    var closeBtn = document.getElementById('sidebarClose');

    function setOpen(open) {
        sidebar.classList.toggle('invisible', !open);
        sidebar.classList.toggle('-translate-x-full', !open);
        backdrop.classList.toggle('hidden', !open);
        openBtn.setAttribute('aria-expanded', String(open));
        (open ? closeBtn : openBtn).focus();
    }

    openBtn.addEventListener('click', function () { setOpen(true); });
    closeBtn.addEventListener('click', function () { setOpen(false); });
    backdrop.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && openBtn.getAttribute('aria-expanded') === 'true') setOpen(false);
    });

    // On short screens, keep the current page visible in the menu.
    var nav = document.getElementById('sidebarNav');
    var current = nav.querySelector('[aria-current="page"]');
    if (current) {
        var overflow = current.getBoundingClientRect().bottom - nav.getBoundingClientRect().bottom;
        if (overflow > 0) nav.scrollTop += overflow + 12;
    }
});
</script>
