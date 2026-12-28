<?php
/**
 * Migration for Per-Debtor Account Receivable Ledger
 * Creates `debtors` and `debtor_manual_entries`, enhances `sales`, `customer_deliveries`,
 * and `utang_payments`, and deduplicates/backfills existing Utang records.
 */
require __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

$service = new \App\Services\DebtorService();
echo "Debtor Ledger schema ensured and historical Utang records synchronized.\n";
