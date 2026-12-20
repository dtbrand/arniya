<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: '');
$username = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: '');
$password = getenv('DB_PASS') ?: (getenv('DB_PASSWORD') ?: '');
if ($database === '' || $username === '') {
    fwrite(STDERR, "Operating expense migration regression requires DB_NAME and DB_USER.\n");
    exit(2);
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$migrationName = '2026_12_20_000004_create_operating_expense_ledger.sql';
$migrationPath = __DIR__ . '/../../database/migrations/' . $migrationName;
$migrationSql = file_get_contents($migrationPath);
if (!is_string($migrationSql)) throw new RuntimeException('Could not read the operating expense migration.');

$applied = $pdo->prepare('SELECT 1 FROM `_migrations` WHERE `migration` = ? LIMIT 1');
$applied->execute([$migrationName]);
if ($applied->fetchColumn() === false) {
    throw new RuntimeException('The candidate migration runner did not record the operating expense migration.');
}

$tableCount = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'operating_expense_ledger'")->fetchColumn();
$requiredColumns = ['id', 'entry_type', 'amount_signed', 'category', 'description', 'incurred_on', 'vendor', 'reference_text', 'reverses_entry_id', 'idempotency_hash', 'request_fingerprint', 'recorded_by', 'created_at'];
$columnQuery = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
$columnQuery->execute(['operating_expense_ledger']);
$columns = $columnQuery->fetchAll(PDO::FETCH_COLUMN);
$missingColumns = array_values(array_diff($requiredColumns, $columns));
if ($tableCount !== 1 || $missingColumns !== []) {
    throw new RuntimeException('The expense ledger table is missing or has required columns absent: ' . implode(', ', $missingColumns));
}
$reversalConstraint = $pdo->prepare("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'operating_expense_ledger' AND CONSTRAINT_NAME = 'fk_operating_expense_reversal'");
$reversalConstraint->execute();
if ((int)$reversalConstraint->fetchColumn() !== 1) {
    throw new RuntimeException('Expense reversals are not protected by the expected self-reference constraint.');
}

$permission = $pdo->prepare("SELECT COUNT(*) FROM admin_permissions WHERE module = 'reports' AND action = 'manage_expenses'");
$permission->execute();
$adminGrant = $pdo->prepare("SELECT COUNT(*) FROM admin_role_permissions WHERE role_slug = 'admin' AND module = 'reports' AND action = 'manage_expenses'");
$adminGrant->execute();
if ((int)$permission->fetchColumn() !== 1 || (int)$adminGrant->fetchColumn() !== 1) {
    throw new RuntimeException('Operating expense permission catalog or standard admin grant was not installed.');
}

$beforeRows = (int)$pdo->query('SELECT COUNT(*) FROM `operating_expense_ledger`')->fetchColumn();
$beforePermissions = (int)$pdo->query("SELECT COUNT(*) FROM admin_permissions WHERE module = 'reports' AND action = 'manage_expenses'")->fetchColumn();
$beforeGrants = (int)$pdo->query("SELECT COUNT(*) FROM admin_role_permissions WHERE module = 'reports' AND action = 'manage_expenses'")->fetchColumn();
$pdo->exec($migrationSql);
$pdo->exec($migrationSql);
$afterRows = (int)$pdo->query('SELECT COUNT(*) FROM `operating_expense_ledger`')->fetchColumn();
$afterPermissions = (int)$pdo->query("SELECT COUNT(*) FROM admin_permissions WHERE module = 'reports' AND action = 'manage_expenses'")->fetchColumn();
$afterGrants = (int)$pdo->query("SELECT COUNT(*) FROM admin_role_permissions WHERE module = 'reports' AND action = 'manage_expenses'")->fetchColumn();
if ($afterRows !== $beforeRows || $afterPermissions !== $beforePermissions || $afterGrants !== $beforeGrants) {
    throw new RuntimeException('Rerunning the operating expense migration changed existing ledger or permission records.');
}

echo "PASS: expense ledger schema, admin permission, and repeated migration runs verified.\n";
