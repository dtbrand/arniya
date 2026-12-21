<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: '');
$username = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: '');
$password = getenv('DB_PASS') ?: (getenv('DB_PASSWORD') ?: '');
if ($database === '' || $username === '' || getenv('CANDIDATE_MYSQL') !== '1') {
    fwrite(STDERR, "Inventory idempotency migration regression requires the explicitly marked candidate MySQL database.\n");
    exit(2);
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$migrationName = '2026_12_22_000001_add_inventory_ledger_idempotency.sql';
$migrationPath = __DIR__ . '/../../database/migrations/' . $migrationName;
$migrationSql = file_get_contents($migrationPath);
if (!is_string($migrationSql)) {
    throw new RuntimeException('Could not read the inventory idempotency migration.');
}

$applied = $pdo->prepare('SELECT 1 FROM `_migrations` WHERE `migration` = ? LIMIT 1');
$applied->execute([$migrationName]);
if ($applied->fetchColumn() === false) {
    throw new RuntimeException('The candidate migration runner did not record inventory idempotency migration.');
}

$columnCount = static function (string $name) use ($pdo): int {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_ledger' AND COLUMN_NAME = ?");
    $stmt->execute([$name]);
    return (int)$stmt->fetchColumn();
};
$indexCount = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_ledger'
      AND INDEX_NAME = 'uq_inv_ledger_idempotency' AND NON_UNIQUE = 0")->fetchColumn();
$beforeRows = (int)$pdo->query('SELECT COUNT(*) FROM `inventory_ledger`')->fetchColumn();
if ($columnCount('idempotency_hash') !== 1 || $columnCount('request_fingerprint') !== 1 || $indexCount !== 1) {
    throw new RuntimeException('The inventory ledger is missing retry-protection columns or unique key.');
}

$pdo->exec($migrationSql);
$pdo->exec($migrationSql);
$afterRows = (int)$pdo->query('SELECT COUNT(*) FROM `inventory_ledger`')->fetchColumn();
$afterIndexCount = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_ledger'
      AND INDEX_NAME = 'uq_inv_ledger_idempotency' AND NON_UNIQUE = 0")->fetchColumn();
if ($columnCount('idempotency_hash') !== 1 || $columnCount('request_fingerprint') !== 1 || $afterIndexCount !== 1 || $afterRows !== $beforeRows) {
    throw new RuntimeException('Rerunning the inventory idempotency migration changed existing movement rows or schema.');
}

echo "PASS: inventory idempotency schema is installed and repeated migration runs preserve movement rows.\n";
