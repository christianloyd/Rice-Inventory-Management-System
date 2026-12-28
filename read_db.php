<?php
require __DIR__ . '/vendor/autoload.php';
$pdo = \App\Support\Database::getInstance();
foreach ($pdo->query('SELECT id, name, unit FROM rice_variants')->fetchAll(\PDO::FETCH_ASSOC) as $r) {
    echo $r['id'] . ' | ' . $r['name'] . ' | ' . $r['unit'] . "\n";
}
