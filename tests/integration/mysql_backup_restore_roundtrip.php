<?php
declare(strict_types=1);

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$database = getenv('DB_NAME') ?: (getenv('DB_DATABASE') ?: '');
$username = getenv('DB_USER') ?: (getenv('DB_USERNAME') ?: '');
$password = getenv('DB_PASS') ?: (getenv('DB_PASSWORD') ?: '');
$rootPassword = getenv('DB_ROOT_PASS') ?: '';
$appEnvironment = strtolower((string)(getenv('APP_ENV') ?: ''));

if (getenv('CANDIDATE_MYSQL') !== '1'
    || $appEnvironment !== 'testing'
    || !preg_match('/_(?:candidate|test|testing)$/i', $database)) {
    fwrite(STDERR, "Database backup restore integration check only runs against an explicitly marked disposable candidate/test MySQL database.\n");
    exit(2);
}
if ($database === '' || $username === '' || $rootPassword === '') {
    fwrite(STDERR, "Database backup restore integration check requires candidate DB_NAME, DB_USER, and DB_ROOT_PASS.\n");
    exit(2);
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/SystemManager.php';

use DTBrand\Database;
use DTBrand\SystemManager;

$pdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
// Keep MySQL binary-log safety settings intact; use root only to create the
// unsupported-object fixtures, then exercise detection through the app user.
$objectAdminPdo = new PDO(
    "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
    'root',
    $rootPassword,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);
Database::setPdo($pdo, false);
SystemManager::resetInstance();
$manager = SystemManager::getInstance($pdo);
$fixtureTable = 'backup_roundtrip_' . bin2hex(random_bytes(8));
$snapshotName = null;
$restrictedUsername = null;
$assertions = 0;
$assert = static function (bool $condition, string $message) use (&$assertions): void {
    $assertions++;
    if (!$condition) throw new RuntimeException($message);
};

try {
    $pdo->exec("CREATE TABLE `{$fixtureTable}` (`id` INT NOT NULL PRIMARY KEY, `marker` VARCHAR(40) NOT NULL) ENGINE=InnoDB");
    $insert = $pdo->prepare("INSERT INTO `{$fixtureTable}` (`id`, `marker`) VALUES (1, ?)");
    $insert->execute(['snapshot-point']);

    $objectSuffix = bin2hex(random_bytes(6));
    $restrictedUsername = 'backup_visibility_' . $objectSuffix;
    $restrictedPassword = bin2hex(random_bytes(16));
    $quotedDatabase = '`' . str_replace('`', '``', $database) . '`';
    $objectAdminPdo->exec("CREATE USER `{$restrictedUsername}`@'%' IDENTIFIED BY '{$restrictedPassword}'");
    $objectAdminPdo->exec("GRANT SELECT ON {$quotedDatabase}.* TO `{$restrictedUsername}`@'%' ");
    $restrictedPdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $restrictedUsername,
        $restrictedPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    SystemManager::resetInstance();
    $restrictedManager = SystemManager::getInstance($restrictedPdo);
    $restrictedSnapshot = $restrictedManager->createSnapshot();
    $assert(empty($restrictedSnapshot['success']) && str_contains((string)($restrictedSnapshot['message'] ?? ''), 'metadata visibility cannot be verified'),
        'Candidate snapshot did not reject a database account that cannot inspect object metadata.');
    SystemManager::resetInstance();
    $manager = SystemManager::getInstance($pdo);
    $objectAdminPdo->exec("DROP USER IF EXISTS `{$restrictedUsername}`@'%' ");
    $restrictedUsername = null;

    $unsupportedObjectFixtures = [
        'triggers' => [
            'create' => "CREATE TRIGGER `backup_roundtrip_trigger_{$objectSuffix}` BEFORE INSERT ON `{$fixtureTable}` FOR EACH ROW SET NEW.marker = NEW.marker",
            'drop' => "DROP TRIGGER IF EXISTS `backup_roundtrip_trigger_{$objectSuffix}`",
        ],
        'stored routines' => [
            'create' => "CREATE PROCEDURE `backup_roundtrip_procedure_{$objectSuffix}`() SELECT 1",
            'drop' => "DROP PROCEDURE IF EXISTS `backup_roundtrip_procedure_{$objectSuffix}`",
        ],
        'scheduled events' => [
            'create' => "CREATE EVENT `backup_roundtrip_event_{$objectSuffix}` ON SCHEDULE AT CURRENT_TIMESTAMP + INTERVAL 1 DAY DO SET @backup_roundtrip_probe = 1",
            'drop' => "DROP EVENT IF EXISTS `backup_roundtrip_event_{$objectSuffix}`",
        ],
    ];
    foreach ($unsupportedObjectFixtures as $objectLabel => $fixture) {
        $objectAdminPdo->exec($fixture['create']);
        try {
            $blocked = $manager->createSnapshot();
            $appGrantRows = $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN);
            $assert(empty($blocked['success']) && str_contains((string)($blocked['message'] ?? ''), "cannot omit database {$objectLabel}"),
                "Candidate snapshot did not fail closed when the schema contained {$objectLabel}. Response: "
                . (string)($blocked['message'] ?? 'No message returned.') . ' Grants: ' . implode(' | ', $appGrantRows));
        } finally {
            try {
                $objectAdminPdo->exec($fixture['drop']);
            } catch (Throwable $e) {
                // Preserve the original candidate assertion failure.
            }
        }
    }

    $created = $manager->createSnapshot();
    $assert(!empty($created['success']) && is_string($created['name'] ?? null), 'Candidate snapshot creation did not return a saved archive.');
    $snapshotName = (string)$created['name'];
    $verified = $manager->verifySnapshot($snapshotName);
    $assert(!empty($verified['success'])
        && hash_equals((string)($created['sha256'] ?? ''), (string)($verified['sha256'] ?? '')),
        'Created candidate snapshot did not pass its stored-file integrity check.');

    $update = $pdo->prepare("UPDATE `{$fixtureTable}` SET `marker` = ? WHERE `id` = 1");
    $update->execute(['after-snapshot']);
    $restored = $manager->restoreSnapshot($snapshotName);
    $assert(!empty($restored['success']), 'Candidate snapshot restore did not report success.');
    $marker = $pdo->query("SELECT `marker` FROM `{$fixtureTable}` WHERE `id` = 1")->fetchColumn();
    $assert($marker === 'snapshot-point' && !$pdo->inTransaction(), 'Restored candidate data did not match the saved point-in-time value.');
} finally {
    SystemManager::resetInstance();
    if ($restrictedUsername !== null) {
        try {
            $objectAdminPdo->exec("DROP USER IF EXISTS `{$restrictedUsername}`@'%' ");
        } catch (Throwable $e) {
            // Preserve the original candidate assertion failure.
        }
    }
    if ($snapshotName !== null && preg_match('/^dt_snapshot_[A-Za-z0-9_]+\.sql$/', $snapshotName)) {
        $backupPath = dirname(__DIR__, 2) . '/backups/' . $snapshotName;
        if (!is_link($backupPath)) @unlink($backupPath);
    }
    try {
        $pdo->exec("DROP TABLE IF EXISTS `{$fixtureTable}`");
    } catch (Throwable $e) {
        // The candidate DB is disposable; preserve the original test failure.
    }
}

echo "PASS: candidate backup creation, hash verification, and full database restore round trip verified ({$assertions} assertions).\n";
