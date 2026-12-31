<?php

namespace App\Models;

use App\Support\Database;
use PDO;

class AuditLog
{
    public static function getRecent(int $limit = 200, string $module = null): array
    {
        $pdo = Database::getInstance();
        $where = $module ? 'WHERE module = ?' : '';
        $query = "
            SELECT a.*, u.full_name as user_name
            FROM (
                -- Pick this page's ids first so details load for only these rows
                SELECT id FROM audit_logs
                {$where}
                ORDER BY created_at DESC, id DESC
                LIMIT ?
            ) picked
            JOIN audit_logs a ON a.id = picked.id
            LEFT JOIN users u ON a.user_id = u.id
            ORDER BY a.created_at DESC, a.id DESC
        ";
        
        $stmt = $pdo->prepare($query);
        
        if ($module) {
            $stmt->bindValue(1, $module, PDO::PARAM_STR);
            $stmt->bindValue(2, $limit, PDO::PARAM_INT);
        } else {
            $stmt->bindValue(1, $limit, PDO::PARAM_INT);
        }

        $stmt->execute();
        return $stmt->fetchAll();
    }
}
