<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/SystemManager.php';

use DTBrand\Database;
use DTBrand\SystemManager;

$storagePath = dirname(__DIR__) . '/storage';
$lockDir = $storagePath . '/cron-locks';
if (file_exists($lockDir) || is_link($lockDir)) {
    echo "[SKIP] Cron lock directory already exists; refusing to replace it for the symlink fixture.\n";
    exit(0);
}

$temporaryRoot = getenv('TMPDIR');
if (!is_string($temporaryRoot) || !is_dir($temporaryRoot)) {
    fwrite(STDERR, "[FAIL] TMPDIR is not available for the isolated cron-lock fixture.\n");
    exit(1);
}

$fixtureDir = rtrim($temporaryRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dt-cron-lock-' . bin2hex(random_bytes(8));
if (!@mkdir($fixtureDir, 0700, true)) {
    fwrite(STDERR, "[FAIL] Could not create isolated cron-lock fixture.\n");
    exit(1);
}
$sentinelPath = $fixtureDir . DIRECTORY_SEPARATOR . 'sentinel.txt';
if (file_put_contents($sentinelPath, 'preserve') === false) {
    @rmdir($fixtureDir);
    fwrite(STDERR, "[FAIL] Could not create cron-lock sentinel.\n");
    exit(1);
}

$linked = false;
$passed = false;
try {
    Database::setPdo(null, true);
    SystemManager::resetInstance();
    $manager = SystemManager::getInstance();
    $lockMethod = new ReflectionMethod(SystemManager::class, 'acquireCronExecutionLock');

    $linked = @symlink($fixtureDir, $lockDir);
    if ($linked) {
        $handle = $lockMethod->invoke($manager, 'order_timeout_cleanup');
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            @fclose($handle);
        }
        $passed = $handle === false
            && is_link($lockDir)
            && is_file($sentinelPath)
            && file_get_contents($sentinelPath) === 'preserve'
            && !file_exists($fixtureDir . DIRECTORY_SEPARATOR . 'order_timeout_cleanup.lock');
    }
} catch (\Throwable $e) {
    $passed = false;
} finally {
    if (is_link($lockDir)) @unlink($lockDir);
    $lockFile = $fixtureDir . DIRECTORY_SEPARATOR . 'order_timeout_cleanup.lock';
    if (is_file($lockFile) && !is_link($lockFile)) @unlink($lockFile);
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
    fwrite(STDERR, "[FAIL] Cron lock acquisition did not reject the symlinked lock directory.\n");
    exit(1);
}

echo "[PASS] Cron lock acquisition rejects a symlinked directory without creating files in its target.\n";
