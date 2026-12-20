<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: '');
$username = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: '');
$password = getenv('DB_PASS') ?: (getenv('DB_PASSWORD') ?: '');
if ($database === '' || $username === '') {
    fwrite(STDERR, "Receipt-cost migration regression requires DB_NAME and DB_USER.\n");
    exit(2);
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$migrationName = '2026_12_20_000003_add_receipt_unit_cost_to_inventory_ledger.sql';
$migrationPath = __DIR__ . '/../../database/migrations/' . $migrationName;
$migrationSql = file_get_contents($migrationPath);
if (!is_string($migrationSql)) {
    throw new RuntimeException('Could not read the receipt-cost migration.');
}

$applied = $pdo->prepare('SELECT 1 FROM `_migrations` WHERE `migration` = ? LIMIT 1');
$applied->execute([$migrationName]);
if ($applied->fetchColumn() === false) {
    throw new RuntimeException('The candidate migration runner did not record the receipt-cost migration.');
}

$columnCount = static function () use ($pdo): int {
    $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_ledger' AND COLUMN_NAME = 'receipt_unit_cost'");
    return (int)$stmt->fetchColumn();
};
$beforeRows = (int)$pdo->query('SELECT COUNT(*) FROM `inventory_ledger`')->fetchColumn();
if ($columnCount() !== 1) {
    throw new RuntimeException('The inventory ledger is missing its receipt unit-cost column.');
}

// A second application must be a no-op and preserve existing movement rows.
$pdo->exec($migrationSql);
$pdo->exec($migrationSql);
$afterRows = (int)$pdo->query('SELECT COUNT(*) FROM `inventory_ledger`')->fetchColumn();
if ($columnCount() !== 1 || $afterRows !== $beforeRows) {
    throw new RuntimeException('Rerunning the receipt-cost migration changed the inventory ledger unexpectedly.');
}

echo "PASS: receipt-cost column is installed, migration is recorded, and repeated runs preserve inventory rows.\n";
