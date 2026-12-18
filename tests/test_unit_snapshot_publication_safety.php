<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/SystemManager.php';

use DTBrand\Database;
use DTBrand\SystemManager;

$temporaryRoot = getenv('TMPDIR');
if (!is_string($temporaryRoot) || !is_dir($temporaryRoot)) {
    fwrite(STDERR, "[FAIL] TMPDIR is not available for isolated snapshot publication tests.\n");
    exit(1);
}

$fixtureDir = rtrim($temporaryRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dt-snapshot-publish-' . bin2hex(random_bytes(8));
if (!@mkdir($fixtureDir, 0700, true)) {
    fwrite(STDERR, "[FAIL] Could not create isolated snapshot publication fixture.\n");
    exit(1);
}

$manager = null;
$published = false;
$collisionRejected = false;
try {
    Database::setPdo(null, true);
    SystemManager::resetInstance();
    $manager = SystemManager::getInstance();
    $publishMethod = new ReflectionMethod(SystemManager::class, 'publishSnapshotFile');

    $temp = $fixtureDir . '/dt_snapshot_new_partial.sql';
    $destination = $fixtureDir . '/dt_snapshot_new.sql';
    file_put_contents($temp, 'new snapshot');
    chmod($temp, 0600);
    $published = $publishMethod->invoke($manager, $temp, $destination) === true
        && !file_exists($temp)
        && file_get_contents($destination) === 'new snapshot';

    $collisionTemp = $fixtureDir . '/dt_snapshot_collision_partial.sql';
    $collisionDestination = $fixtureDir . '/dt_snapshot_collision.sql';
    file_put_contents($collisionTemp, 'replacement attempt');
    file_put_contents($collisionDestination, 'original archive');
    chmod($collisionTemp, 0600);
    chmod($collisionDestination, 0600);
    $collisionRejected = $publishMethod->invoke($manager, $collisionTemp, $collisionDestination) === false
        && file_get_contents($collisionTemp) === 'replacement attempt'
        && file_get_contents($collisionDestination) === 'original archive';
} catch (\Throwable $e) {
    $published = false;
    $collisionRejected = false;
} finally {
    foreach (glob($fixtureDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (is_file($file) && !is_link($file)) @unlink($file);
    }
    if (is_dir($fixtureDir)) @rmdir($fixtureDir);
    SystemManager::resetInstance();
    Database::setPdo(null, false);
}

echo ($published ? '[PASS] ' : '[FAIL] ') . "A verified temporary snapshot publishes to an unused final name.\n";
echo ($collisionRejected ? '[PASS] ' : '[FAIL] ') . "An existing archive is preserved when final-name publication collides.\n";
exit($published && $collisionRejected ? 0 : 1);
