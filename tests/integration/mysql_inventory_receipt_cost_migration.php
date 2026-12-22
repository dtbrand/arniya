<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: '');
$username = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: '');
$password = getenv('DB_PASS') ?: (getenv('DB_PASSWORD') ?: '');
if ($database === '' || $username === '') {
    fwrite(STDERR, "Inventory receipt evidence migration regression requires DB_NAME and DB_USER.\n");
    exit(2);
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$migrations = [
    '2026_12_20_000003_add_receipt_unit_cost_to_inventory_ledger.sql' => 'receipt_unit_cost',
    '2026_12_22_000002_add_inventory_receipt_supplier.sql' => 'receipt_supplier',
];
$migrationSql = [];
$applied = $pdo->prepare('SELECT 1 FROM `_migrations` WHERE `migration` = ? LIMIT 1');
foreach ($migrations as $migrationName => $columnName) {
    $migrationPath = __DIR__ . '/../../database/migrations/' . $migrationName;
    $sql = file_get_contents($migrationPath);
    if (!is_string($sql)) throw new RuntimeException('Could not read inventory receipt migration: ' . $migrationName);
    $migrationSql[] = $sql;
    $applied->execute([$migrationName]);
    if ($applied->fetchColumn() === false) {
        throw new RuntimeException('The candidate migration runner did not record inventory receipt migration: ' . $migrationName);
    }
}

$columnCount = static function (string $columnName) use ($pdo): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_ledger' AND COLUMN_NAME = ?");
    $stmt->execute([$columnName]);
    return (int)$stmt->fetchColumn();
};
$beforeRows = (int)$pdo->query('SELECT COUNT(*) FROM `inventory_ledger`')->fetchColumn();
foreach (array_values($migrations) as $columnName) {
    if ($columnCount($columnName) !== 1) throw new RuntimeException('The inventory ledger is missing receipt evidence column: ' . $columnName);
}

// Repeated application must be a no-op and preserve existing movement rows.
foreach ($migrationSql as $sql) {
    $pdo->exec($sql);
    $pdo->exec($sql);
}
$afterRows = (int)$pdo->query('SELECT COUNT(*) FROM `inventory_ledger`')->fetchColumn();
foreach (array_values($migrations) as $columnName) {
    if ($columnCount($columnName) !== 1) throw new RuntimeException('Rerunning an inventory receipt migration lost column: ' . $columnName);
}
if ($afterRows !== $beforeRows) {
    throw new RuntimeException('Rerunning an inventory receipt migration changed existing ledger rows.');
}

echo "PASS: receipt-cost and supplier columns are installed, migrations are recorded, and repeated runs preserve inventory rows.\n";
