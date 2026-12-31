<?php

namespace App\Controllers;

use App\Support\Request;
use App\Support\Response;
use App\Support\View;
use App\Support\Database;

class DashboardController
{
    public function index(Request $request): Response
    {
        $pdo = Database::getInstance();
        
        $activeVariants = $pdo->query("SELECT COUNT(*) FROM rice_variants WHERE status='active'")->fetchColumn();
        
        $lowStock = $pdo->query("SELECT COUNT(*) FROM rice_variants WHERE status='active' AND current_stock_cache <= minimum_stock")->fetchColumn();
        
        $todayStats = $pdo->query("
            SELECT 
                COALESCE(SUM(
                    CASE 
                        WHEN si.remark IN ('out', 'tbt') THEN 
                            si.subtotal - (COALESCE(s.discount, 0) * (si.subtotal / NULLIF(tot.gross_subtotal, 0)))
                        ELSE 0 
                    END
                ), 0) as revenue,
                COUNT(DISTINCT CASE WHEN si.remark IN ('out', 'tbt') THEN s.id END) as counts
            FROM sales s
            JOIN sale_items si ON s.id = si.sale_id
            JOIN (
                -- Only total the sales in range, not the whole sale_items table
                SELECT i.sale_id, SUM(i.subtotal) as gross_subtotal
                FROM sale_items i
                JOIN sales sr ON sr.id = i.sale_id
                WHERE sr.sale_date >= CURDATE() AND sr.sale_date < CURDATE() + INTERVAL 1 DAY
                GROUP BY i.sale_id
            ) tot ON tot.sale_id = s.id
            WHERE s.status='completed' AND s.sale_date >= CURDATE() AND s.sale_date < CURDATE() + INTERVAL 1 DAY
        ")->fetch();
        $todaySales = $todayStats['revenue'];
        $todayTransactions = $todayStats['counts'];
        $todayQuantity = $pdo->query("
            SELECT COALESCE(SUM(si.quantity), 0) 
            FROM sale_items si 
            JOIN sales s ON si.sale_id = s.id 
            WHERE s.status='completed' AND si.remark IN ('out', 'tbt') AND s.sale_date >= CURDATE() AND s.sale_date < CURDATE() + INTERVAL 1 DAY
        ")->fetchColumn();

        $monthStats = $pdo->query("
            SELECT 
                COALESCE(SUM(
                    CASE 
                        WHEN si.remark IN ('out', 'tbt') THEN 
                            si.subtotal - (COALESCE(s.discount, 0) * (si.subtotal / NULLIF(tot.gross_subtotal, 0)))
                        ELSE 0 
                    END
                ), 0) as revenue
            FROM sales s
            JOIN sale_items si ON s.id = si.sale_id
            JOIN (
                -- Only total the sales in range, not the whole sale_items table
                SELECT i.sale_id, SUM(i.subtotal) as gross_subtotal
                FROM sale_items i
                JOIN sales sr ON sr.id = i.sale_id
                WHERE sr.sale_date >= CURDATE() - INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY AND sr.sale_date < LAST_DAY(CURDATE()) + INTERVAL 1 DAY
                GROUP BY i.sale_id
            ) tot ON tot.sale_id = s.id
            WHERE s.status='completed' AND s.sale_date >= CURDATE() - INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY AND s.sale_date < LAST_DAY(CURDATE()) + INTERVAL 1 DAY
        ")->fetch();
        $monthSales = $monthStats['revenue'];
        $monthQuantity = $pdo->query("
            SELECT COALESCE(SUM(si.quantity), 0) 
            FROM sale_items si 
            JOIN sales s ON si.sale_id = s.id 
            WHERE s.status='completed' AND si.remark IN ('out', 'tbt') AND s.sale_date >= CURDATE() - INTERVAL (DAYOFMONTH(CURDATE()) - 1) DAY AND s.sale_date < LAST_DAY(CURDATE()) + INTERVAL 1 DAY
        ")->fetchColumn();

        // Recent Sales mapped with quantity
        $recentSales = $pdo->query("
            SELECT s.*, COALESCE((SELECT SUM(si.quantity) FROM sale_items si WHERE si.sale_id = s.id), 0) as total_quantity 
            FROM sales s 
            WHERE s.status='completed' 
            ORDER BY s.sale_date DESC, s.id DESC 
            LIMIT 5
        ")->fetchAll();

        // Low stock full listing for bottom right pane
        $lowStockItems = $pdo->query("
            SELECT v.name, v.current_stock_cache, v.minimum_stock 
            FROM rice_variants v 
            WHERE v.status='active' AND v.current_stock_cache <= v.minimum_stock
            ORDER BY v.current_stock_cache ASC
            LIMIT 5
        ")->fetchAll();

        return View::render('dashboard/index', [
            'activeVariants' => $activeVariants,
            'lowStock' => $lowStock,
            'todaySales' => $todaySales,
            'todayQuantity' => $todayQuantity,
            'todayTransactions' => $todayTransactions,
            'monthSales' => $monthSales,
            'monthQuantity' => $monthQuantity,
            'recentSales' => $recentSales,
            'lowStockItems' => $lowStockItems
        ]);
    }
}
