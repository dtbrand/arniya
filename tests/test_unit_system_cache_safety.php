<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/SystemManager.php';

$projectCache = dirname(__DIR__) . '/cache';
if (file_exists($projectCache) || is_link($projectCache)) {
    echo "[SKIP] Project cache path already exists; refusing to replace it for the symlink fixture.\n";
    exit(0);
}

$temporaryRoot = getenv('TMPDIR');
if (!is_string($temporaryRoot) || !is_dir($temporaryRoot)) {
    fwrite(STDERR, "[FAIL] TMPDIR is not available for the isolated symlink fixture.\n");
    exit(1);
}

$targetDir = rtrim($temporaryRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dt-cache-purge-' . bin2hex(random_bytes(8));
if (!@mkdir($targetDir, 0700, true)) {
    fwrite(STDERR, "[FAIL] Could not create isolated cache purge fixture.\n");
    exit(1);
}
$markerPath = $targetDir . DIRECTORY_SEPARATOR . 'keep.txt';
if (file_put_contents($markerPath, 'preserve') === false) {
    @rmdir($targetDir);
    fwrite(STDERR, "[FAIL] Could not create cache purge sentinel.\n");
    exit(1);
}

$linked = @symlink($targetDir, $projectCache);
if (!$linked) {
    @unlink($markerPath);
    @rmdir($targetDir);
    echo "[SKIP] This filesystem does not permit the isolated symlink fixture.\n";
    exit(0);
}

$passed = false;
try {
    $result = \DTBrand\SystemManager::getInstance()->flushApplicationCache();
    $passed = empty($result['success'])
        && is_link($projectCache)
        && is_file($markerPath)
        && file_get_contents($markerPath) === 'preserve';
} catch (\Throwable $e) {
    $passed = false;
} finally {
    if (is_link($projectCache)) @unlink($projectCache);
    if (is_file($markerPath)) @unlink($markerPath);
    if (is_dir($targetDir)) @rmdir($targetDir);
}

if (!$passed) {
    fwrite(STDERR, "[FAIL] Cache purge did not safely reject the symlinked cache directory.\n");
    exit(1);
}

echo "[PASS] Cache purge rejects a symlinked cache directory without deleting the target sentinel.\n";
