<?php
/**
 * Migration for Inventory & End-of-Day Monitoring Board
 * Creates `inventory_monitor_notes` and `cash_denominations` tables.
 */
require __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

$c = require __DIR__ . '/../config/database.php';
$pdo = new PDO("mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
]);

$pdo->exec("
CREATE TABLE IF NOT EXISTS inventory_monitor_notes (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    note_date DATE NOT NULL,
    content TEXT NOT NULL,
    created_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_monitor_note_date (note_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

$pdo->exec("
CREATE TABLE IF NOT EXISTS cash_denominations (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    count_date DATE NOT NULL UNIQUE,
    bills_1000 INT UNSIGNED NOT NULL DEFAULT 0,
    bills_500 INT UNSIGNED NOT NULL DEFAULT 0,
    bills_200 INT UNSIGNED NOT NULL DEFAULT 0,
    bills_100 INT UNSIGNED NOT NULL DEFAULT 0,
    bills_50 INT UNSIGNED NOT NULL DEFAULT 0,
    bills_20 INT UNSIGNED NOT NULL DEFAULT 0,
    coins_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    recorded_by BIGINT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_cash_denom_date (count_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
");

echo "Tables inventory_monitor_notes and cash_denominations created successfully.\n";
