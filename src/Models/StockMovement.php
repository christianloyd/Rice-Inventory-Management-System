<?php

namespace App\Models;

use App\Support\Database;
use PDO;

class StockMovement
{
    public static function getMovements(?int $variantId = null, int $limit = 50, int $offset = 0): array
    {
        $pdo = Database::getInstance();
        $where = $variantId !== null ? 'WHERE rice_variant_id = ?' : '';
        $params = $variantId !== null ? [$variantId] : [];
        $query = "
            SELECT 
                m.*,
                m.movement_type                                  AS type,
                CASE 
                    WHEN m.movement_type IN ('STOCK_IN','ADJUSTMENT_IN','SALE_REVERSAL') 
                    THEN m.quantity
                    ELSE -m.quantity
                END                                              AS quantity_change,
                (m.balance_after - CASE 
                    WHEN m.movement_type IN ('STOCK_IN','ADJUSTMENT_IN','SALE_REVERSAL')
                    THEN m.quantity
                    ELSE -m.quantity
                END)                                             AS previous_stock,
                m.balance_after                                  AS new_stock,
                v.name                                           AS variant_name,
                u.full_name                                      AS user_name
            FROM (
                -- Pick this page's ids first so details load for only these rows
                SELECT id FROM stock_movements
                {$where}
                ORDER BY created_at DESC, id DESC
                LIMIT {$limit} OFFSET {$offset}
            ) picked
            JOIN stock_movements m ON m.id = picked.id
            JOIN rice_variants v ON m.rice_variant_id = v.id
            LEFT JOIN users u ON m.performed_by = u.id
            ORDER BY m.created_at DESC, m.id DESC
        ";
        
        $stmt = $pdo->prepare($query);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function countMovements(?int $variantId = null): int
    {
        $stmt = Database::getInstance()->prepare(
            'SELECT COUNT(*) FROM stock_movements' . ($variantId !== null ? ' WHERE rice_variant_id = ?' : '')
        );
        $stmt->execute($variantId !== null ? [$variantId] : []);
        return (int) $stmt->fetchColumn();
    }
}
