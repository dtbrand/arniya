<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: '');
$username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: '');
$password = getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: '');

if ($database === '' || $username === '') {
    fwrite(STDERR, "MySQL migration regression requires DB_DATABASE and DB_USERNAME.\n");
    exit(2);
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$suffix = bin2hex(random_bytes(5));
$legacyTable = "migration_order_items_legacy_{$suffix}";
$canonicalTable = "migration_order_items_canonical_{$suffix}";
$migrationPath = __DIR__ . '/../../database/migrations/2026_12_18_000003_backfill_legacy_order_item_totals.sql';
$migrationSql = file_get_contents($migrationPath);
if (!is_string($migrationSql)) {
    throw new RuntimeException('Could not read the legacy order-item totals migration.');
}

$executeMigrationForTable = static function (PDO $pdo, string $table, string $migrationSql): void {
    $tableName = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    if ($tableName !== $table) {
        throw new RuntimeException('Invalid migration fixture table name.');
    }

    $sql = str_replace(
        ["TABLE_NAME = 'order_items'", 'UPDATE `order_items`'],
        ["TABLE_NAME = '{$tableName}'", "UPDATE `{$tableName}`"],
        $migrationSql
    );
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }
};

try {
    $pdo->exec("CREATE TABLE `{$legacyTable}` (
        `id` INT NOT NULL PRIMARY KEY,
        `subtotal` DECIMAL(12,2) NOT NULL,
        `total_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00
    ) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO `{$legacyTable}` (`id`, `subtotal`, `total_price`) VALUES
        (1, 120.00, 0.00),
        (2, 88.00, 77.00),
        (3, 0.00, 0.00)");

    $executeMigrationForTable($pdo, $legacyTable, $migrationSql);
    $rowsStatement = $pdo->query("SELECT `id`, `total_price` FROM `{$legacyTable}` ORDER BY `id`");
    $rows = $rowsStatement->fetchAll(PDO::FETCH_KEY_PAIR);
    $rowsStatement->closeCursor();
    if ((float)($rows[1] ?? -1) !== 120.0 || (float)($rows[2] ?? -1) !== 77.0 || (float)($rows[3] ?? -1) !== 0.0) {
        throw new RuntimeException('Legacy backfill must copy missing totals and preserve existing values.');
    }

    $executeMigrationForTable($pdo, $legacyTable, $migrationSql);
    $rerunStatement = $pdo->query("SELECT `total_price` FROM `{$legacyTable}` WHERE `id` = 1");
    $rerunTotal = (float)$rerunStatement->fetchColumn();
    $rerunStatement->closeCursor();
    if ($rerunTotal !== 120.0) {
        throw new RuntimeException('Legacy backfill must be safe to rerun.');
    }

    $pdo->exec("CREATE TABLE `{$canonicalTable}` (
        `id` INT NOT NULL PRIMARY KEY,
        `total_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00
    ) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO `{$canonicalTable}` (`id`, `total_price`) VALUES (1, 42.00)");
    $executeMigrationForTable($pdo, $canonicalTable, $migrationSql);
    $canonicalStatement = $pdo->query("SELECT `total_price` FROM `{$canonicalTable}` WHERE `id` = 1");
    $canonicalTotal = (float)$canonicalStatement->fetchColumn();
    $canonicalStatement->closeCursor();
    if ($canonicalTotal !== 42.0) {
        throw new RuntimeException('Canonical schemas without subtotal must safely skip the backfill.');
    }

    echo "PASS: legacy item totals backfill, preservation, idempotency, and canonical-schema skip\n";
} finally {
    $pdo->exec("DROP TABLE IF EXISTS `{$legacyTable}`");
    $pdo->exec("DROP TABLE IF EXISTS `{$canonicalTable}`");
}
