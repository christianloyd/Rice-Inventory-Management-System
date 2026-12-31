<?php

namespace App\Controllers;

use App\Support\Request;
use App\Support\Response;
use App\Support\View;
use App\Models\RiceVariant;
use App\Models\StockMovement;
use App\Services\ExpenseService;
use App\Services\InventoryMonitorService;
use App\Services\ReportService;

class InventoryController
{
    public function monitor(Request $request): Response
    {
        $service = new InventoryMonitorService();
        $period = $service->parsePeriod($request);
        $payload = $service->getMonitorPayload($period['start_date'], $period['end_date']);
        $dayDenom = $service->getDenominationForDate($period['end_date']);

        return View::render('inventory/monitor', [
            'period'         => $period,
            'rows'           => $payload['rows'],
            'totals'         => $payload['totals'],
            'notes'          => $payload['notes'],
            'financial'      => $payload['financial'],
            'denominations'  => $payload['denominations'],
            'dailyCoins'     => $payload['daily_coins'],
            'periodExpenses' => $payload['period_expenses'],
            'activeVariants' => $payload['active_variants'],
            'dayDenom'       => $dayDenom,
            'context'        => 'inventory',
        ]);
    }

    public function printMonitor(Request $request): Response
    {
        $service = new InventoryMonitorService();
        $period = $service->parsePeriod($request);
        $payload = $service->getMonitorPayload($period['start_date'], $period['end_date']);

        return View::render('inventory/monitor_print', [
            'period'        => $period,
            'rows'          => $payload['rows'],
            'totals'        => $payload['totals'],
            'notes'         => $payload['notes'],
            'financial'     => $payload['financial'],
            'denominations' => $payload['denominations'],
        ]);
    }

    public function storeNote(Request $request): Response
    {
        $service = new InventoryMonitorService();
        $content = trim((string) $request->input('content', ''));
        $noteDate = trim((string) $request->input('note_date', date('Y-m-d')));

        if ($content === '') {
            Response::setFlash('error', 'Note content cannot be empty.');
            return $this->redirectToMonitor($request);
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $noteDate)) {
            $noteDate = date('Y-m-d');
        }

        $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        $service->addNote($noteDate, $content, $userId);

        Response::setFlash('success', 'Monitoring note added.');
        return $this->redirectToMonitor($request);
    }

    public function updateNote(Request $request, string $id): Response
    {
        $service = new InventoryMonitorService();
        $content = trim((string) $request->input('content', ''));

        if ($content === '') {
            Response::setFlash('error', 'Note content cannot be empty.');
            return $this->redirectToMonitor($request);
        }

        $service->updateNote((int) $id, $content);
        Response::setFlash('success', 'Monitoring note updated.');
        return $this->redirectToMonitor($request);
    }

    public function deleteNote(Request $request, string $id): Response
    {
        $service = new InventoryMonitorService();
        $service->deleteNote((int) $id);
        Response::setFlash('success', 'Monitoring note removed.');
        return $this->redirectToMonitor($request);
    }

    public function saveDenominations(Request $request): Response
    {
        $service = new InventoryMonitorService();
        $countDate = trim((string) $request->input('count_date', date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $countDate)) {
            $countDate = date('Y-m-d');
        }

        $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        $service->saveDenominations($countDate, $request->all(), $userId);

        Response::setFlash('success', 'Cash denomination count saved for ' . date('M j, Y', strtotime($countDate)) . '.');
        return $this->redirectToMonitor($request);
    }

    public function storeCoins(Request $request): Response
    {
        $amount = (float) $request->input('amount', 0);
        $coinDate = trim((string) $request->input('coin_date', date('Y-m-d')));
        $notes = trim((string) $request->input('notes', 'Coins for change'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $coinDate)) {
            $coinDate = date('Y-m-d');
        }

        if ($amount <= 0) {
            Response::setFlash('error', 'Please enter a valid coin amount greater than 0.');
            return $this->redirectToMonitor($request);
        }

        $userId = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
        $reportService = new ReportService();
        $reportService->addCoin($coinDate, $amount, $notes !== '' ? $notes : 'Coins for change', $userId);

        Response::setFlash('success', 'Coins of ₱' . number_format($amount, 2) . ' recorded successfully.');
        return $this->redirectToMonitor($request);
    }

    public function deleteCoins(Request $request, string $id): Response
    {
        $reportService = new ReportService();
        $reportService->deleteCoin((int) $id);

        Response::setFlash('success', 'Coin record deleted successfully.');
        return $this->redirectToMonitor($request);
    }

    public function storeExpense(Request $request): Response
    {
        $description = trim((string) $request->input('description', ''));
        $category = trim((string) $request->input('category', 'Utilities'));
        $amount = (float) $request->input('amount', 0);
        $expenseDate = trim((string) $request->input('expense_date', date('Y-m-d')));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expenseDate)) {
            $expenseDate = date('Y-m-d');
        }

        $riceVariantId = null;
        $riceQty = null;

        if ($category === 'Konsumo') {
            $amount = 0.0;
            $riceVariantId = $request->input('rice_variant_id') ? (int) $request->input('rice_variant_id') : null;
            $riceQty = $request->input('rice_qty') ? (float) $request->input('rice_qty') : null;

            if (!$riceVariantId || !$riceQty || $riceQty <= 0) {
                Response::setFlash('error', 'Konsumo requires a valid Rice Variant and Quantity.');
                return $this->redirectToMonitor($request);
            }
            if ($description === '') {
                $description = 'Store Konsumo';
            }
        } elseif ($description === '' || $amount <= 0) {
            Response::setFlash('error', 'Description and valid amount are required.');
            return $this->redirectToMonitor($request);
        }

        $userId = (int) ($_SESSION['user_id'] ?? 1);
        $expenseService = new ExpenseService();
        $expenseService->createExpense([
            'description'     => $description,
            'category'        => $category,
            'amount'          => $amount,
            'expense_date'    => $expenseDate,
            'rice_variant_id' => $riceVariantId,
            'rice_qty'        => $riceQty,
        ], $userId);

        Response::setFlash('success', 'Expense recorded successfully.');
        return $this->redirectToMonitor($request);
    }

    public function deleteExpense(Request $request, string $id): Response
    {
        $expenseService = new ExpenseService();
        $expenseService->deleteExpense((int) $id);

        Response::setFlash('success', 'Expense deleted successfully.');
        return $this->redirectToMonitor($request);
    }

    private function redirectToMonitor(Request $request): Response
    {
        $returnTo = $request->input('return_to', 'inventory');
        $basePath = ($returnTo === 'reports') ? '/reports/monitor' : '/inventory';

        $params = [];
        foreach (['filter_type', 'date', 'start_date', 'end_date'] as $key) {
            $val = $request->input('redirect_' . $key);
            if ($val !== null && $val !== '') {
                $params[$key] = $val;
            }
        }

        $qs = !empty($params) ? '?' . http_build_query($params) : '';
        return Response::redirect(\url($basePath . $qs));
    }

    public function index(Request $request): Response
    {
        $search  = trim($_GET['search'] ?? '');
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 10;

        $pdo = \App\Support\Database::getInstance();

        if ($search !== '') {
            $like  = '%' . $search . '%';
            $stmt  = $pdo->prepare(
                "SELECT * FROM rice_variants
                 WHERE (name LIKE ? OR description LIKE ? OR unit LIKE ?)
                 ORDER BY name ASC"
            );
            $stmt->execute([$like, $like, $like]);
        } else {
            $stmt = $pdo->query(
                "SELECT * FROM rice_variants ORDER BY name ASC"
            );
        }

        $all      = $stmt->fetchAll();
        $total    = count($all);
        $pages    = max(1, (int) ceil($total / $perPage));
        $page     = min($page, $pages);
        $variants = array_slice($all, ($page - 1) * $perPage, $perPage);

        return View::render('inventory/index', [
            'variants' => $variants,
            'search'   => $search,
            'page'     => $page,
            'pages'    => $pages,
            'total'    => $total,
        ]);
    }

    public function movements(Request $request, string $variantId = null): Response
    {
        $vId = $variantId ? (int)$variantId : null;
        $perPage = 50;
        $total = StockMovement::countMovements($vId);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
        $movements = StockMovement::getMovements($vId, $perPage, ($page - 1) * $perPage);
        
        $variant = null;
        if ($vId) {
            $pdo = \App\Support\Database::getInstance();
            $stmt = $pdo->prepare("SELECT name FROM rice_variants WHERE id = ?");
            $stmt->execute([$vId]);
            $variant = $stmt->fetchColumn();
        }

        return View::render('inventory/movements', [
            'movements' => $movements, 
            'variant' => $variant,
            'page' => $page,
            'pages' => $pages,
            'total' => $total
        ]);
    }
}
