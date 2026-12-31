<?php
// DANGER: sets ALL rice stock to 0.
// Command-line only, with confirmation. Usage: php reset.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: this script can only be run from the command line.');
}

echo "This will set ALL rice stock to 0. Type RESET to continue: ";
if (trim((string) fgets(STDIN)) !== 'RESET') {
    exit("Cancelled. Nothing was changed.\n");
}

try {
  $pdo = new PDO('mysql:host=localhost;dbname=risms', 'root', '');
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $pdo->exec('UPDATE rice_variants SET current_stock_cache = 0;');
  echo "Success: Set all stock caches to 0.\n";
} catch (PDOException $e) {
  echo 'Error: ' . $e->getMessage() . "\n";
}
