<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_DATABASE') ?: (getenv('DB_NAME') ?: '');
$username = getenv('DB_USERNAME') ?: (getenv('DB_USER') ?: '');
$password = getenv('DB_PASSWORD') ?: (getenv('DB_PASS') ?: '');

if ($database === '' || $username === '') {
    fwrite(STDERR, "MySQL idempotency migration regression requires DB_DATABASE and DB_USERNAME.\n");
    exit(2);
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$suffix = bin2hex(random_bytes(5));
$ordersTable = "migration_idempotency_orders_{$suffix}";
$conflictsTable = "migration_idempotency_conflicts_{$suffix}";
$migrationPath = __DIR__ . '/../../database/migrations/2026_12_19_000003_guard_order_idempotency_uniqueness.sql';
$migrationSql = file_get_contents($migrationPath);
if (!is_string($migrationSql)) {
    throw new RuntimeException('Could not read the order idempotency migration.');
}

$migrationSql = str_replace(
    ['`orders`', "TABLE_NAME = 'orders'", '`order_idempotency_conflicts`'],
    ["`{$ordersTable}`", "TABLE_NAME = '{$ordersTable}'", "`{$conflictsTable}`"],
    $migrationSql
);

try {
    $pdo->exec("CREATE TABLE `{$ordersTable}` (
        `id` BIGINT UNSIGNED NOT NULL PRIMARY KEY,
        `order_number` VARCHAR(50) NOT NULL,
        `idempotency_key` VARCHAR(64) NULL DEFAULT NULL,
        KEY `idx_orders_idempotency` (`idempotency_key`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("INSERT INTO `{$ordersTable}` (`id`, `order_number`, `idempotency_key`) VALUES
        (1, 'DT-MIG-IDEM-1', 'retry-legacy'),
        (2, 'DT-MIG-IDEM-2', 'retry-legacy'),
        (3, 'DT-MIG-IDEM-3', 'retry-distinct'),
        (4, 'DT-MIG-IDEM-4', ''),
        (5, 'DT-MIG-IDEM-5', NULL)");

    $pdo->exec($migrationSql);
    $pdo->exec($migrationSql);

    $orders = $pdo->query("SELECT `id`, `idempotency_key` FROM `{$ordersTable}` ORDER BY `id`")->fetchAll(PDO::FETCH_KEY_PAIR);
    $conflictCount = (int)$pdo->query("SELECT COUNT(*) FROM `{$conflictsTable}`")->fetchColumn();
    $orderCount = (int)$pdo->query("SELECT COUNT(*) FROM `{$ordersTable}`")->fetchColumn();
    if ($orderCount !== 5 || ($orders[1] ?? null) !== 'retry-legacy' || $orders[2] !== null
        || ($orders[3] ?? null) !== 'retry-distinct' || $orders[4] !== null || $orders[5] !== null
        || $conflictCount !== 1) {
        throw new RuntimeException('Migration must preserve all orders, keep the oldest duplicate key, clear empty/duplicate keys, and record one conflict.');
    }

    $uniqueIndex = $pdo->query("SHOW INDEX FROM `{$ordersTable}` WHERE `Key_name` = 'uq_orders_idempotency_key'")->fetch(PDO::FETCH_ASSOC);
    if (!$uniqueIndex || (int)$uniqueIndex['Non_unique'] !== 0) {
        throw new RuntimeException('Migration must install the unique idempotency-key index.');
    }
    $legacyIndex = $pdo->query("SHOW INDEX FROM `{$ordersTable}` WHERE `Key_name` = 'idx_orders_idempotency'")->fetch(PDO::FETCH_ASSOC);
    if ($legacyIndex) {
        throw new RuntimeException('Migration must remove the redundant non-unique idempotency index.');
    }

    $duplicateRejected = false;
    try {
        $pdo->prepare("INSERT INTO `{$ordersTable}` (`id`, `order_number`, `idempotency_key`) VALUES (6, 'DT-MIG-IDEM-6', 'retry-legacy')")->execute();
    } catch (PDOException $error) {
        $duplicateRejected = (string)($error->errorInfo[0] ?? '') === '23000'
            && (int)($error->errorInfo[1] ?? 0) === 1062;
        if (!$duplicateRejected) throw $error;
    }
    if (!$duplicateRejected) {
        throw new RuntimeException('Unique idempotency index must reject a duplicate checkout key.');
    }

    $conflictsAfterRerun = (int)$pdo->query("SELECT COUNT(*) FROM `{$conflictsTable}`")->fetchColumn();
    if ($conflictsAfterRerun !== 1) {
        throw new RuntimeException('Rerunning the migration must not duplicate conflict audit records.');
    }

    echo "PASS: migration preserves orders, audits and clears duplicate keys, installs a unique index, and safely reruns\n";
} finally {
    $pdo->exec("DROP TABLE IF EXISTS `{$conflictsTable}`");
    $pdo->exec("DROP TABLE IF EXISTS `{$ordersTable}`");
}
