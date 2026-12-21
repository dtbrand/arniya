<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: '');
$username = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: '');
$password = getenv('DB_PASS') ?: (getenv('DB_PASSWORD') ?: '');
$appEnvironment = strtolower((string)(getenv('APP_ENV') ?: ''));

if (getenv('CANDIDATE_MYSQL') !== '1'
    || $appEnvironment !== 'testing'
    || !preg_match('/_(?:candidate|test|testing)$/i', $database)) {
    fwrite(STDERR, "Customer notes integration check only runs against an explicitly marked disposable candidate/test MySQL database.\n");
    exit(2);
}
if ($database === '' || $username === '') {
    fwrite(STDERR, "Customer notes integration check requires DB_NAME and DB_USER.\n");
    exit(2);
}

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) throw new RuntimeException($message);
};

$migrationName = '2026_12_21_000001_create_customer_notes.sql';
$migrationSql = file_get_contents(__DIR__ . '/../../database/migrations/' . $migrationName);
if (!is_string($migrationSql)) throw new RuntimeException('Could not read the customer notes migration.');

$ledger = $pdo->prepare('SELECT COUNT(*) FROM `_migrations` WHERE `migration` = ?');
$ledger->execute([$migrationName]);
$assert((int)$ledger->fetchColumn() === 1, 'Candidate migration runner did not record the customer notes migration exactly once.');

$columnQuery = $pdo->prepare('SELECT COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
$columnQuery->execute(['customer_notes']);
$columns = [];
foreach ($columnQuery->fetchAll(PDO::FETCH_ASSOC) as $column) {
    $columns[(string)$column['COLUMN_NAME']] = strtolower((string)$column['DATA_TYPE']);
}
$expectedColumns = [
    'id' => 'int',
    'customer_id' => 'int',
    'author_id' => 'int',
    'author_name' => 'varchar',
    'note_text' => 'text',
    'is_important' => 'tinyint',
    'created_at' => 'timestamp',
];
$assert(array_intersect_key($expectedColumns, $columns) === $expectedColumns, 'Customer notes is missing one or more required columns or has an incompatible SQL type.');

$indexQuery = $pdo->prepare("SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX SEPARATOR ',') AS indexed_columns
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 1
    GROUP BY INDEX_NAME");
$indexQuery->execute(['customer_notes']);
$indexes = [];
foreach ($indexQuery->fetchAll(PDO::FETCH_ASSOC) as $index) {
    $indexes[(string)$index['INDEX_NAME']] = (string)$index['indexed_columns'];
}
$assert(($indexes['idx_customer_notes_customer_order'] ?? '') === 'customer_id,is_important,created_at,id', 'Customer importance and newest-first ordering index is missing or has the wrong column order.');

$foreignKeyQuery = $pdo->prepare("SELECT k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE
    FROM information_schema.KEY_COLUMN_USAGE k
    JOIN information_schema.REFERENTIAL_CONSTRAINTS r
      ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
     AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
     AND r.TABLE_NAME = k.TABLE_NAME
    WHERE k.CONSTRAINT_SCHEMA = DATABASE()
      AND k.TABLE_NAME = 'customer_notes'
      AND k.COLUMN_NAME = 'customer_id'
      AND k.REFERENCED_TABLE_NAME IS NOT NULL");
$foreignKeyQuery->execute();
$foreignKey = $foreignKeyQuery->fetch(PDO::FETCH_ASSOC) ?: [];
$assert(($foreignKey['REFERENCED_TABLE_NAME'] ?? '') === 'customers'
    && ($foreignKey['REFERENCED_COLUMN_NAME'] ?? '') === 'id'
    && strtoupper((string)($foreignKey['DELETE_RULE'] ?? '')) === 'CASCADE', 'Customer notes must reference customers.id with ON DELETE CASCADE.');

// Replaying CREATE TABLE IF NOT EXISTS must preserve the installed schema and ledger.
$pdo->exec($migrationSql);
$pdo->exec($migrationSql);
$ledger->execute([$migrationName]);
$assert((int)$ledger->fetchColumn() === 1, 'Repeated migration SQL changed the migration ledger.');
$columnQuery->execute(['customer_notes']);
$rerunColumns = [];
foreach ($columnQuery->fetchAll(PDO::FETCH_ASSOC) as $column) $rerunColumns[(string)$column['COLUMN_NAME']] = strtolower((string)$column['DATA_TYPE']);
$assert($rerunColumns === $columns, 'Repeated migration SQL changed customer notes columns.');

$pdo->beginTransaction();
try {
    $phone = '98' . (string)random_int(10000000, 99999999);
    $customerInsert = $pdo->prepare('INSERT INTO `customers` (`name`, `phone`) VALUES (?, ?)');
    $customerInsert->execute(['Candidate Customer Note Integration', $phone]);
    $customerId = (int)$pdo->lastInsertId();
    $assert($customerId > 0, 'Candidate customer fixture was not created.');

    $noteInsert = $pdo->prepare('INSERT INTO `customer_notes` (`customer_id`, `author_id`, `author_name`, `note_text`, `is_important`) VALUES (?, ?, ?, ?, ?)');
    $noteInsert->execute([$customerId, null, 'Candidate Admin', 'Important integration note', 1]);
    $importantNoteId = (int)$pdo->lastInsertId();
    $noteInsert->execute([$customerId, null, 'Candidate Admin', 'Regular integration note', 0]);
    $regularNoteId = (int)$pdo->lastInsertId();
    $assert($importantNoteId > 0 && $regularNoteId > 0, 'Customer notes insert shape did not return note IDs.');

    $read = $pdo->prepare('SELECT `id`, `author_name`, `note_text`, `is_important`, `created_at` FROM `customer_notes` WHERE `customer_id` = ? ORDER BY `is_important` DESC, `created_at` DESC, `id` DESC');
    $read->execute([$customerId]);
    $notes = $read->fetchAll(PDO::FETCH_ASSOC);
    $assert(count($notes) === 2
        && (int)$notes[0]['id'] === $importantNoteId
        && (string)$notes[0]['author_name'] === 'Candidate Admin'
        && (string)$notes[0]['note_text'] === 'Important integration note'
        && (int)$notes[0]['is_important'] === 1
        && isset($notes[0]['created_at']), 'Customer notes read/order shape did not return the expected values.');

    $noteDelete = $pdo->prepare('DELETE FROM `customer_notes` WHERE `id` = ? AND `customer_id` = ?');
    $noteDelete->execute([$importantNoteId, $customerId]);
    $assert($noteDelete->rowCount() === 1, 'Customer notes delete shape did not delete exactly one matching row.');

    $customerDelete = $pdo->prepare('DELETE FROM `customers` WHERE `id` = ?');
    $customerDelete->execute([$customerId]);
    $assert($customerDelete->rowCount() === 1, 'Candidate customer fixture could not be deleted.');
    $remaining = $pdo->prepare('SELECT COUNT(*) FROM `customer_notes` WHERE `customer_id` = ?');
    $remaining->execute([$customerId]);
    $assert((int)$remaining->fetchColumn() === 0, 'Deleting a customer did not cascade-delete its remaining notes.');
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}

echo "PASS: customer notes migration, ledger, columns, indexes, cascade, CRUD shape, and idempotent reruns verified ({$assertions} assertions).\n";
