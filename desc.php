<?php
require "vendor/autoload.php";
Dotenv\Dotenv::createImmutable(__DIR__)->safeLoad();
$pdo = \App\Support\Database::getInstance();
// Diagnostics restored



