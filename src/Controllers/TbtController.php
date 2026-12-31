<?php

namespace App\Controllers;

use App\Services\TbtLedgerService;
use App\Services\TbtService;
use App\Support\Database;
use App\Support\Request;
use App\Support\Response;
use App\Support\View;
use Exception;

class TbtController
{
    private TbtService $tbtService;
    private TbtLedgerService $tbtLedgerService;

    public function __construct()
    {
        $this->tbtLedgerService = new TbtLedgerService();
        $this->tbtService = new TbtService();
    }

    public function index(Request $request): Response
    {
        $viewMode = $request->input('view', 'customers');
        if (!in_array($viewMode, ['customers', 'history'], true)) {
            $viewMode = 'customers';
        }

        $search = trim((string) ($request->input('search', '') ?? ''));
        $page = max(1, (int) $request->input('page', 1));
        $perPage = 10;

        // Global TBT custody KPI metrics
        $allGlobal = $this->tbtLedgerService->listCustomers(['status' => 'all']);
        $kpiPendingCustomers = 0;
        $kpiPendingItems = 0;
        $kpiPendingSacks = 0.0;
        foreach ($allGlobal as $cg) {
            if ($cg['pending_sacks'] > 0.009) {
                $kpiPendingCustomers++;
                $kpiPendingItems += (int) $cg['pending_items_count'];
                $kpiPendingSacks += (float) $cg['pending_sacks'];
            }
        }

        if ($viewMode === 'customers') {
            $custStatus = $request->input('status', 'pending');
            if (!in_array($custStatus, ['pending', 'released', 'all'], true)) {
                $custStatus = 'pending';
            }

            if ($search !== '') {
                $filteredCustomers = $this->tbtLedgerService->listCustomers([
                    'status' => $custStatus,
                    'search' => $search,
                ]);
            } else {
                // Same rows as the totals above, so no second query is needed.
                $filteredCustomers = array_values(array_filter($allGlobal, static fn(array $c): bool => match ($custStatus) {
                    'pending'  => $c['pending_sacks'] > 0,
                    'released' => $c['pending_sacks'] <= 0,
                    default    => true,
                }));
            }

            $total = count($filteredCustomers);
            $pages = max(1, (int) ceil($total / $perPage));
            $page = min($page, $pages);
            $customers = array_slice($filteredCustomers, ($page - 1) * $perPage, $perPage);

            return View::render('tbt/index', [
                'viewMode'            => 'customers',
                'custStatus'          => $custStatus,
                'customers'           => $customers,
                'records'             => [],
                'filters'             => ['status' => $custStatus, 'search' => $search],
                'page'                => $page,
                'pages'               => $pages,
                'total'               => $total,
                'search'              => $search,
                'kpiPendingCustomers' => $kpiPendingCustomers,
                'kpiPendingItems'     => $kpiPendingItems,
                'kpiPendingSacks'     => $kpiPendingSacks,
            ]);
        }

        // 'history' mode: Existing per-item TBT history table
        $historyStatus = $request->input('status', 'pending_pickup');
        $filters = [
            'status' => $historyStatus,
            'search' => $search !== '' ? $search : null,
        ];

        $total = $this->tbtService->countRecords($filters);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $records = $this->tbtService->listRecords($filters, $perPage, ($page - 1) * $perPage);

        return View::render('tbt/index', [
            'viewMode'            => 'history',
            'custStatus'          => 'pending',
            'customers'           => [],
            'records'             => $records,
            'filters'             => $filters,
            'page'                => $page,
            'pages'               => $pages,
            'total'               => $total,
            'search'              => $search,
            'kpiPendingCustomers' => $kpiPendingCustomers,
            'kpiPendingItems'     => $kpiPendingItems,
            'kpiPendingSacks'     => $kpiPendingSacks,
        ]);
    }

    public function storeCustomer(Request $request): Response
    {
        $name = trim((string) $request->input('name', ''));
        $phone = trim((string) $request->input('phone', ''));
        $notes = trim((string) $request->input('notes', ''));

        $norm = TbtLedgerService::normalizeName($name);
        if ($norm === '') {
            Response::setFlash('error', 'Please enter a valid customer name.');
            return Response::redirect(\url('/tbt'));
        }

        $pdo = Database::getInstance();
        $chk = $pdo->prepare("SELECT id, name FROM tbt_customers WHERE normalized_name = ? LIMIT 1");
        $chk->execute([$norm]);
        $existing = $chk->fetch();

        if ($existing) {
            Response::setFlash('success', "Opened existing TBT account for \"{$existing['name']}\" (duplicate avoided).");
            return Response::redirect(\url('/tbt/customers/' . $existing['id']));
        }

        $row = $this->tbtLedgerService->resolveOrCreateRow($name, $phone ?: null, $notes ?: null);
        if (!$row) {
            Response::setFlash('error', 'Unable to create TBT customer profile.');
            return Response::redirect(\url('/tbt'));
        }

        Response::setFlash('success', "TBT customer account \"{$row['name']}\" created.");
        return Response::redirect(\url('/tbt/customers/' . $row['id']));
    }

    public function showLedger(Request $request, string $id): Response
    {
        $ledger = $this->tbtLedgerService->getCustomerLedger((int) $id);
        if (!$ledger) {
            Response::setFlash('error', 'TBT customer profile not found.');
            return Response::redirect(\url('/tbt'));
        }

        $variants = \App\Models\RiceVariant::all();

        return View::render('tbt/ledger', [
            'ledger'   => $ledger,
            'customer' => $ledger['customer'],
            'variants' => $variants,
        ]);
    }

    public function printLedger(Request $request, string $id): Response
    {
        $ledger = $this->tbtLedgerService->getCustomerLedger((int) $id);
        if (!$ledger) {
            Response::setFlash('error', 'TBT customer profile not found.');
            return Response::redirect(\url('/tbt'));
        }

        return View::render('tbt/ledger_print', [
            'ledger'   => $ledger,
            'customer' => $ledger['customer'],
        ]);
    }

    public function exportLedgerCsv(Request $request, string $id): Response
    {
        $ledger = $this->tbtLedgerService->getCustomerLedger((int) $id);
        if (!$ledger) {
            Response::setFlash('error', 'TBT customer profile not found.');
            return Response::redirect(\url('/tbt'));
        }

        $customer = $ledger['customer'];
        $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $customer['name']);
        $filename = 'TBT_Ledger_' . trim((string) $safeSlug, '_') . '_' . date('Ymd') . '.csv';

        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['TO BE TAKEN (TBT) CUSTODY LEDGER']);
        fputcsv($fh, ['Customer', $customer['name'], 'Phone', $customer['phone'] ?: 'No phone']);
        fputcsv($fh, ['Generated Date', date('m/d/Y'), 'Pending Sacks', number_format($ledger['pending_sacks'], 2, '.', '')]);
        fputcsv($fh, []);
        fputcsv($fh, ['Date', 'Invoice Number', 'Rice Variant', 'Sacks Reserved', 'Sacks Released', 'Status', 'Remaining on Item', 'Released By / Remarks']);

        foreach ($ledger['entries'] as $e) {
            fputcsv($fh, [
                date('m/d/y', strtotime($e['date'])),
                $e['invoice_no'],
                $e['variant'],
                $e['reserved_qty'] !== null ? number_format((float) $e['reserved_qty'], 2, '.', '') : '',
                $e['released_qty'] !== null ? number_format((float) $e['released_qty'], 2, '.', '') : '',
                $e['status'] ?? '',
                ($e['remaining_left'] !== null && $e['remaining_left'] > 0) ? number_format((float) $e['remaining_left'], 2, '.', '') : '',
                $e['reference'],
            ]);
        }

        fputcsv($fh, []);
        fputcsv($fh, [
            'Total',
            '',
            '',
            number_format($ledger['total_reserved'], 2, '.', ''),
            number_format($ledger['total_released'], 2, '.', ''),
            'Remaining',
            number_format($ledger['pending_sacks'], 2, '.', ''),
            '',
        ]);

        rewind($fh);
        $csvContent = (string) stream_get_contents($fh);
        fclose($fh);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        return new Response($csvContent, 200);
    }

    public function updateCustomer(Request $request, string $id): Response
    {
        $custId = (int) $id;
        $name = trim((string) $request->input('name', ''));
        $phone = trim((string) $request->input('phone', ''));
        $notes = trim((string) $request->input('notes', ''));

        $res = $this->tbtLedgerService->updateCustomer($custId, $name, $phone ?: null, $notes ?: null);
        if ($res['success']) {
            Response::setFlash('success', 'Customer details updated.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to update customer.');
        }

        return Response::redirect(\url('/tbt/customers/' . $custId));
    }

    public function releaseFromLedger(Request $request, string $id): Response
    {
        $custId = (int) $id;
        $quantity = (float) $request->input('quantity', 0);
        $releaseDate = trim((string) $request->input('release_date', date('Y-m-d')));
        $receiverNote = trim((string) $request->input('receiver_note', ''));
        $targetKey = trim((string) $request->input('target_item', 'auto'));
        $userId = (int) ($_SESSION['user_id'] ?? 1);

        $res = $this->tbtLedgerService->releaseFromLedger($custId, $quantity, $releaseDate, $receiverNote, $targetKey, $userId);
        if ($res['success']) {
            Response::setFlash('success', 'Released ' . number_format($quantity, 2) . ' sack(s) on customer ledger.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to release sacks.');
        }

        return Response::redirect(\url('/tbt/customers/' . $custId));
    }

    public function storeManualEntry(Request $request, string $id): Response
    {
        $custId = (int) $id;
        $entryType = trim((string) $request->input('entry_type', 'carryover'));
        $invoiceNo = trim((string) $request->input('invoice_no', ''));
        $variantLabel = trim((string) $request->input('variant_label', 'Carry-over Rice'));
        $entryDate = trim((string) $request->input('entry_date', date('Y-m-d')));
        $quantity = (float) $request->input('quantity', 0);
        $notes = trim((string) $request->input('notes', ''));
        $userId = (int) ($_SESSION['user_id'] ?? 1);

        $res = $this->tbtLedgerService->addManualEntry($custId, $entryType, $invoiceNo, $variantLabel, $entryDate, $quantity, $notes, $userId);
        if ($res['success']) {
            Response::setFlash('success', 'TBT ledger entry recorded.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to record entry.');
        }

        return Response::redirect(\url('/tbt/customers/' . $custId));
    }

    public function deleteRelease(Request $request, string $id, string $releaseId): Response
    {
        $custId = (int) $id;
        $userId = (int) ($_SESSION['user_id'] ?? 1);
        $res = $this->tbtLedgerService->deleteRelease((int) $releaseId, $userId);

        if ($res['success']) {
            Response::setFlash('success', 'Release entry deleted and pending sack count restored.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to delete release.');
        }

        return Response::redirect(\url('/tbt/customers/' . $custId));
    }

    public function deleteManualEntry(Request $request, string $id, string $entryId): Response
    {
        $custId = (int) $id;
        $userId = (int) ($_SESSION['user_id'] ?? 1);
        $res = $this->tbtLedgerService->deleteManualEntry((int) $entryId, $userId);

        if ($res['success']) {
            Response::setFlash('success', 'Manual TBT entry removed.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to remove entry.');
        }

        return Response::redirect(\url('/tbt/customers/' . $custId));
    }

    public function deleteCustomer(Request $request, string $id): Response
    {
        $custId = (int) $id;
        $userId = (int) ($_SESSION['user_id'] ?? 1);
        $res = $this->tbtLedgerService->deleteCustomer($custId, $userId);

        if ($res['success']) {
            Response::setFlash('success', 'TBT customer profile deleted.');
            return Response::redirect(\url('/tbt'));
        }

        Response::setFlash('error', $res['error'] ?? 'Cannot delete customer.');
        return Response::redirect(\url('/tbt/customers/' . $custId));
    }

    public function release(Request $request, string $id): Response
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return Response::json(['success' => false, 'error' => 'Invalid request method.']);
        }

        try {
            $quantityToRelease = (float) ($request->input('quantity', 0));
            $result = $this->tbtService->release((int) $id, (int) ($_SESSION['user_id'] ?? 1), $quantityToRelease);
            return Response::json([
                'success'            => true,
                'released_at'        => $result['released_at'],
                'quantity_released'  => $result['quantity_released'],
                'quantity_remaining' => $result['quantity_remaining'],
                'status'             => $result['status'],
            ]);
        } catch (Exception $e) {
            return Response::json(['success' => false, 'error' => $e->getMessage()], 400);
        }
    }
}
