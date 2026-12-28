<?php
/**
 * Migration for Per-Customer TBT Custody & Pickup Ledger
 * Creates `tbt_customers` and `tbt_manual_entries`, enhances `tbt_records` and `tbt_releases`,
 * and deduplicates/backfills existing TBT records.
 */
require __DIR__ . '/../vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/..');
$dotenv->safeLoad();

$service = new \App\Services\TbtLedgerService();
echo "TBT Custody Ledger schema ensured and historical TBT records synchronized.\n";
