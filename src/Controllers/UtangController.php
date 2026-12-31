<?php

namespace App\Controllers;

use App\Services\DebtorService;
use App\Services\UtangService;
use App\Support\Request;
use App\Support\Response;
use App\Support\View;

class UtangController
{
    private UtangService $utangService;
    private DebtorService $debtorService;

    public function __construct()
    {
        $this->debtorService = new DebtorService();
        $this->utangService = new UtangService();
    }

    public function index(Request $request): Response
    {
        $viewMode = $request->input('view', 'debtors');
        if (!in_array($viewMode, ['debtors', 'history'], true)) {
            $viewMode = 'debtors';
        }

        $search = trim((string) ($request->input('search', '') ?? ''));
        $page = max(1, (int) ($request->input('page', 1)));
        $perPage = 10;

        // Global receivable KPI metrics across all debtors
        $allDebtorsGlobal = $this->debtorService->listDebtors(['status' => 'all']);
        $kpiActiveDebtors = 0;
        $kpiTotalReceivable = 0.0;
        $kpiUnpaidInvoices = 0;
        foreach ($allDebtorsGlobal as $dg) {
            if ($dg['balance'] > 0.009) {
                $kpiActiveDebtors++;
                $kpiTotalReceivable += $dg['balance'];
                $kpiUnpaidInvoices += (int) $dg['unpaid_count'];
            }
        }

        if ($viewMode === 'debtors') {
            $debtorStatus = $request->input('status', 'with_balance');
            if (!in_array($debtorStatus, ['with_balance', 'settled', 'all'], true)) {
                $debtorStatus = 'with_balance';
            }

            if ($search !== '') {
                $filteredDebtors = $this->debtorService->listDebtors([
                    'status' => $debtorStatus,
                    'search' => $search,
                ]);
            } else {
                // Same rows as the totals above, so no second query is needed.
                $filteredDebtors = array_values(array_filter($allDebtorsGlobal, static fn(array $d): bool => match ($debtorStatus) {
                    'with_balance' => $d['balance'] > 0,
                    'settled'      => $d['balance'] <= 0,
                    default        => true,
                }));
            }

            $total = count($filteredDebtors);
            $pages = max(1, (int) ceil($total / $perPage));
            $page = min($page, $pages);
            $debtors = array_slice($filteredDebtors, ($page - 1) * $perPage, $perPage);

            return View::render('utang/index', [
                'viewMode'           => 'debtors',
                'debtorStatus'       => $debtorStatus,
                'debtors'            => $debtors,
                'records'            => [],
                'filters'            => ['status' => $debtorStatus, 'search' => $search],
                'page'               => $page,
                'pages'              => $pages,
                'total'              => $total,
                'search'             => $search,
                'kpiActiveDebtors'   => $kpiActiveDebtors,
                'kpiTotalReceivable' => $kpiTotalReceivable,
                'kpiUnpaidInvoices'  => $kpiUnpaidInvoices,
            ]);
        }

        // 'history' mode: Existing per-invoice Utang history table
        $historyStatus = $request->input('status', 'outstanding');
        $filters = [
            'status' => $historyStatus,
            'search' => $search !== '' ? $search : null,
        ];

        $total = $this->utangService->countRecords($filters);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $records = $this->utangService->listRecords($filters, $perPage, ($page - 1) * $perPage);

        return View::render('utang/index', [
            'viewMode'           => 'history',
            'debtorStatus'       => 'with_balance',
            'debtors'            => [],
            'records'            => $records,
            'filters'            => $filters,
            'page'               => $page,
            'pages'              => $pages,
            'total'              => $total,
            'search'             => $search,
            'kpiActiveDebtors'   => $kpiActiveDebtors,
            'kpiTotalReceivable' => $kpiTotalReceivable,
            'kpiUnpaidInvoices'  => $kpiUnpaidInvoices,
        ]);
    }

    public function print(Request $request): Response
    {
        $filters = [
            'status' => $_GET['status'] ?? 'outstanding',
            'search' => $_GET['search'] ?? null,
        ];

        $records = $this->utangService->listRecords($filters);

        return View::render('utang/print', [
            'filters' => $filters,
            'records' => $records,
            'search'  => $filters['search'],
        ]);
    }

    public function storeDebtor(Request $request): Response
    {
        $name = trim((string) $request->input('name', ''));
        $phone = trim((string) $request->input('phone', ''));
        $notes = trim((string) $request->input('notes', ''));

        $norm = DebtorService::normalizeName($name);
        if ($norm === '' || $norm === 'walk-in customer') {
            Response::setFlash('error', 'Please enter a valid customer name.');
            return Response::redirect(\url('/utang'));
        }

        // Check if already exists so we notify user instead of duplicating
        $pdo = \App\Support\Database::getInstance();
        $chk = $pdo->prepare("SELECT id, name FROM debtors WHERE normalized_name = ? LIMIT 1");
        $chk->execute([$norm]);
        $existing = $chk->fetch();

        if ($existing) {
            Response::setFlash('success', "Opened existing account for \"{$existing['name']}\" (duplicate avoided).");
            return Response::redirect(\url('/utang/debtors/' . $existing['id']));
        }

        $row = $this->debtorService->resolveOrCreateRow($name, $phone ?: null, $notes ?: null);
        if (!$row) {
            Response::setFlash('error', 'Unable to create debtor record.');
            return Response::redirect(\url('/utang'));
        }

        Response::setFlash('success', "Customer account \"{$row['name']}\" created.");
        return Response::redirect(\url('/utang/debtors/' . $row['id']));
    }

    public function showLedger(Request $request, string $id): Response
    {
        $ledger = $this->debtorService->getDebtorLedger((int) $id);
        if (!$ledger) {
            Response::setFlash('error', 'Debtor account not found.');
            return Response::redirect(\url('/utang'));
        }

        return View::render('utang/ledger', [
            'ledger' => $ledger,
            'debtor' => $ledger['debtor'],
        ]);
    }

    public function printLedger(Request $request, string $id): Response
    {
        $ledger = $this->debtorService->getDebtorLedger((int) $id);
        if (!$ledger) {
            Response::setFlash('error', 'Debtor account not found.');
            return Response::redirect(\url('/utang'));
        }

        return View::render('utang/ledger_print', [
            'ledger' => $ledger,
            'debtor' => $ledger['debtor'],
        ]);
    }

    public function exportLedgerCsv(Request $request, string $id): Response
    {
        $ledger = $this->debtorService->getDebtorLedger((int) $id);
        if (!$ledger) {
            Response::setFlash('error', 'Debtor account not found.');
            return Response::redirect(\url('/utang'));
        }

        $debtor = $ledger['debtor'];
        $safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $debtor['name']);
        $filename = 'AR_Ledger_' . trim((string) $safeSlug, '_') . '_' . date('Ymd') . '.csv';

        $fh = fopen('php://temp', 'r+');
        // UTF-8 BOM for Excel compatibility
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, ['ACCOUNT RECEIVABLE LEDGER']);
        fputcsv($fh, ['Customer', $debtor['name'], 'Phone', $debtor['phone'] ?: 'No phone']);
        fputcsv($fh, ['Generated Date', date('m/d/Y'), 'Total Receivable', number_format($ledger['balance'], 2, '.', '')]);
        fputcsv($fh, []);
        fputcsv($fh, ['Invoice Date', 'Invoice Number', 'Invoice Amount', 'Invoice Payable', 'Status', 'Remaining on Invoice', 'Check / Reference']);

        foreach ($ledger['entries'] as $e) {
            fputcsv($fh, [
                date('m/d/y', strtotime($e['date'])),
                $e['invoice_no'],
                $e['invoice_amount'] !== null ? number_format((float) $e['invoice_amount'], 2, '.', '') : '',
                $e['payable_amount'] !== null ? number_format((float) $e['payable_amount'], 2, '.', '') : '',
                $e['status'] ?? '',
                ($e['balance_left'] !== null && $e['balance_left'] > 0) ? number_format((float) $e['balance_left'], 2, '.', '') : '',
                $e['reference'],
            ]);
        }

        fputcsv($fh, []);
        fputcsv($fh, [
            'Total',
            '',
            number_format($ledger['total_billed'], 2, '.', ''),
            number_format($ledger['total_paid'], 2, '.', ''),
            'Balance',
            number_format($ledger['balance'], 2, '.', ''),
            '',
        ]);

        rewind($fh);
        $csvContent = (string) stream_get_contents($fh);
        fclose($fh);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        return new Response($csvContent, 200);
    }

    public function updateDebtor(Request $request, string $id): Response
    {
        $debtorId = (int) $id;
        $name = trim((string) $request->input('name', ''));
        $phone = trim((string) $request->input('phone', ''));
        $notes = trim((string) $request->input('notes', ''));

        $res = $this->debtorService->updateDebtor($debtorId, $name, $phone ?: null, $notes ?: null);
        if ($res['success']) {
            Response::setFlash('success', 'Customer profile updated.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to update customer.');
        }

        return Response::redirect(\url('/utang/debtors/' . $debtorId));
    }

    public function receiveDebtorPayment(Request $request, string $id): Response
    {
        $debtorId = (int) $id;
        $amount = (float) $request->input('amount', 0);
        $paymentDate = trim((string) $request->input('payment_date', date('Y-m-d')));
        $paymentMethod = trim((string) $request->input('payment_method', 'Cash'));
        $referenceNote = trim((string) $request->input('reference_note', ''));
        $targetKey = trim((string) $request->input('target_invoice', 'auto'));
        $userId = (int) ($_SESSION['user_id'] ?? 1);

        $res = $this->debtorService->receivePayment(
            $debtorId,
            $amount,
            $paymentDate,
            $paymentMethod,
            $referenceNote,
            $targetKey,
            $userId
        );

        if ($res['success']) {
            Response::setFlash('success', 'Payment of ₱' . number_format($amount, 2) . ' recorded on ledger.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to record payment.');
        }

        return Response::redirect(\url('/utang/debtors/' . $debtorId));
    }

    public function storeManualEntry(Request $request, string $id): Response
    {
        $debtorId = (int) $id;
        $entryType = trim((string) $request->input('entry_type', 'invoice'));
        $invoiceNo = trim((string) $request->input('invoice_no', ''));
        $entryDate = trim((string) $request->input('entry_date', date('Y-m-d')));
        $amount = (float) $request->input('amount', 0);
        $notes = trim((string) $request->input('notes', ''));
        $userId = (int) ($_SESSION['user_id'] ?? 1);

        $res = $this->debtorService->addManualEntry($debtorId, $entryType, $invoiceNo, $entryDate, $amount, $notes, $userId);
        if ($res['success']) {
            $label = $entryType === 'invoice' ? 'Carry-over invoice' : 'Balance adjustment';
            Response::setFlash('success', "{$label} recorded on ledger.");
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to add ledger entry.');
        }

        return Response::redirect(\url('/utang/debtors/' . $debtorId));
    }

    public function deletePayment(Request $request, string $id, string $paymentId): Response
    {
        $debtorId = (int) $id;
        $userId = (int) ($_SESSION['user_id'] ?? 1);
        $res = $this->debtorService->deletePayment((int) $paymentId, $userId);

        if ($res['success']) {
            Response::setFlash('success', 'Payment entry deleted and invoice balance recalculated.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to delete payment.');
        }

        return Response::redirect(\url('/utang/debtors/' . $debtorId));
    }

    public function deleteManualEntry(Request $request, string $id, string $entryId): Response
    {
        $debtorId = (int) $id;
        $userId = (int) ($_SESSION['user_id'] ?? 1);
        $res = $this->debtorService->deleteManualEntry((int) $entryId, $userId);

        if ($res['success']) {
            Response::setFlash('success', 'Manual ledger entry removed.');
        } else {
            Response::setFlash('error', $res['error'] ?? 'Failed to remove entry.');
        }

        return Response::redirect(\url('/utang/debtors/' . $debtorId));
    }

    public function deleteDebtor(Request $request, string $id): Response
    {
        $debtorId = (int) $id;
        $userId = (int) ($_SESSION['user_id'] ?? 1);
        $res = $this->debtorService->deleteDebtor($debtorId, $userId);

        if ($res['success']) {
            Response::setFlash('success', 'Customer debt profile deleted.');
            return Response::redirect(\url('/utang'));
        }

        Response::setFlash('error', $res['error'] ?? 'Cannot delete customer.');
        return Response::redirect(\url('/utang/debtors/' . $debtorId));
    }

    public function pay(Request $request, string $id): Response
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return Response::json(['success' => false, 'error' => 'Invalid request method.']);
        }

        $amount = (float) $request->input('amount', 0);
        $result = $this->utangService->addPayment((int) $id, $amount, (int) ($_SESSION['user_id'] ?? 1));

        if ($result['success']) {
            return Response::json(['success' => true, 'new_balance' => $result['new_balance']]);
        }

        return Response::json(['success' => false, 'error' => $result['error']], 400);
    }
}
