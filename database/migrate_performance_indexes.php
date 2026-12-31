<?php
/**
 * Adds indexes for the list pages, dashboard, reports and stock monitor.
 * Only adds indexes, never changes data. Safe to run more than once.
 * Usage: php database/migrate_performance_indexes.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: this script can only be run from the command line.');
}

require __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

$c = require __DIR__ . '/../config/database.php';
$pdo = new PDO("mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$indexes = [
    ['sales',               'idx_sales_status_date',  'status, sale_date'],
    ['sales',               'idx_sales_created',      'created_at'],
    ['sale_items',          'idx_si_sale_remark',     'sale_id, remark'],
    ['stock_movements',     'idx_sm_variant_created', 'rice_variant_id, created_at'],
    ['stock_movements',     'idx_sm_reference_date',  'reference_date'],
    ['customer_deliveries', 'idx_cd_created',         'created_at'],
    ['expenses',            'idx_expenses_date',      'expense_date'],
];

$exists = $pdo->prepare("
    SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?
");

echo "Database: {$c['name']}\n";
foreach ($indexes as [$table, $name, $columns]) {
    $exists->execute([$table, $name]);
    if ((int) $exists->fetchColumn() > 0) {
        echo "Already there: {$table}.{$name}\n";
        continue;
    }
    $pdo->exec("ALTER TABLE {$table} ADD INDEX {$name} ({$columns})");
    echo "Added: {$table}.{$name} ({$columns})\n";
}
