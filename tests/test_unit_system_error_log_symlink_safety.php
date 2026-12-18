<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/SystemManager.php';
require_once __DIR__ . '/_sqlite_compat.php';

use DTBrand\Database;
use DTBrand\SystemManager;

$projectErrorLog = dirname(__DIR__) . '/error_log';
if (file_exists($projectErrorLog) || is_link($projectErrorLog)) {
    echo "[SKIP] Project error_log path already exists; refusing to replace it for the symlink fixture.\n";
    exit(0);
}

$temporaryRoot = getenv('TMPDIR');
if (!is_string($temporaryRoot) || !is_dir($temporaryRoot)) {
    fwrite(STDERR, "[FAIL] TMPDIR is not available for the isolated error-log fixture.\n");
    exit(1);
}

$fixtureDir = rtrim($temporaryRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dt-error-log-purge-' . bin2hex(random_bytes(8));
if (!@mkdir($fixtureDir, 0700, true)) {
    fwrite(STDERR, "[FAIL] Could not create isolated error-log fixture.\n");
    exit(1);
}
$sentinelPath = $fixtureDir . DIRECTORY_SEPARATOR . 'sentinel.log';
if (file_put_contents($sentinelPath, 'preserve') === false) {
    @rmdir($fixtureDir);
    fwrite(STDERR, "[FAIL] Could not create error-log sentinel.\n");
    exit(1);
}

$pdo = null;
$linked = false;
$passed = false;
try {
    $pdo = dt_test_sqlite_pdo();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE system_logs (id INTEGER PRIMARY KEY, message TEXT NOT NULL)');
    $pdo->exec("INSERT INTO system_logs (message) VALUES ('keep')");
    Database::setPdo($pdo, false);
    SystemManager::resetInstance();
    $manager = SystemManager::getInstance($pdo);

    $linked = @symlink($sentinelPath, $projectErrorLog);
    if ($linked) {
        $result = $manager->clearLogs();
        $logCount = (int)$pdo->query('SELECT COUNT(*) FROM system_logs')->fetchColumn();
        $passed = empty($result['success'])
            && ($result['deleted_count'] ?? null) === 0
            && $logCount === 1
            && is_link($projectErrorLog)
            && file_get_contents($sentinelPath) === 'preserve';
    }
} catch (\Throwable $e) {
    $passed = false;
} finally {
    if (is_link($projectErrorLog)) @unlink($projectErrorLog);
    if (is_file($sentinelPath)) @unlink($sentinelPath);
    if (is_dir($fixtureDir)) @rmdir($fixtureDir);
    SystemManager::resetInstance();
    Database::setPdo(null, false);
}

if (!$linked) {
    echo "[SKIP] This filesystem does not permit the isolated symlink fixture.\n";
    exit(0);
}

if (!$passed) {
    fwrite(STDERR, "[FAIL] Log purge did not safely reject the symlinked error_log before deleting database rows.\n");
    exit(1);
}

echo "[PASS] Log purge preserves the symlink target and database log rows.\n";
