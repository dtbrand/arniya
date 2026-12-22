<?php
declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../scripts/backup-database.php');
$systemManager = (string)file_get_contents(__DIR__ . '/../src/SystemManager.php');
$backupApi = (string)file_get_contents(__DIR__ . '/../api/system/backup.php');
$downloadApi = (string)file_get_contents(__DIR__ . '/../api/backup_download.php');
$checks = [
    'Backup file creation is exclusive to avoid overwriting a same-second snapshot' => str_contains($source, 'fopen($targetFile, \'x\')'),
    'Backup output file permissions are restricted to the owner' => str_contains($source, 'chmod($targetFile, 0600)') && str_contains($source, '!== 0600'),
    'Backup directory permissions are restricted' => str_contains($source, 'chmod($backupDir, 0700)'),
    'Any dump failure removes the incomplete snapshot and exits unsuccessfully' => str_contains($source, '$dumpError !== null') && str_contains($source, '@unlink($targetFile)') && str_contains($source, 'exit(1);'),
    'SQL is flushed and write errors cannot be reported as a completed backup' => str_contains($source, 'if (!fflush($fh))') && str_contains($source, 'if (!fclose($fh))'),
    'Backup downloads require an explicitly authenticated super-admin' => str_contains($downloadApi, "\$sessionRole = strtolower((string)(\$_SESSION['admin_user']['role'] ?? ''))") && str_contains($downloadApi, "if (\$sessionRole !== 'super_admin')"),
    'Downloaded backups are marked private and non-cacheable' => str_contains($downloadApi, 'Cache-Control: private, no-cache, no-store, must-revalidate') && str_contains($downloadApi, 'X-Content-Type-Options: nosniff'),
    'Snapshot creation uses a verifier-compatible partial filename' => str_contains($systemManager, "\$tempName = 'dt_snapshot_' . \$stamp . '_partial.sql'") && preg_match('/^dt_snapshot_[A-Za-z0-9_]+\.sql$/', 'dt_snapshot_20261217_101010_a1b2c3_partial.sql') === 1,
    'Snapshot publication is exclusive, supports filesystems without hard links, and never unlinks an unowned final path' => str_contains($systemManager, 'private function publishSnapshotFile(') && str_contains($systemManager, '@link($realTempPath, $realDestinationPath)') && str_contains($systemManager, "fopen(\$destinationPath, 'xb')") && !str_contains($systemManager, '@rename($tempPath, $path)') && !str_contains($systemManager, '@unlink($path);'),
    'Snapshot manager does not normalize selectors or return raw restore exception text' => !str_contains($systemManager, 'basename(trim($name))') && str_contains($systemManager, 'some changes may have been applied') && !str_contains($systemManager, "'message' => 'Database restore failed: ' . \$e->getMessage()"),
    'Managed snapshot files and directory receive private permissions' => str_contains($systemManager, 'chmod($backupDir, 0700)') && str_contains($systemManager, 'chmod($tempPath, 0600)'),
    'Database snapshot reads verify object metadata privileges and reject unsupported objects' => str_contains($systemManager, 'private function hasSnapshotMetadataVisibility()') && str_contains($systemManager, 'SHOW GRANTS FOR CURRENT_USER()') && str_contains($systemManager, 'Snapshot metadata visibility cannot be verified') && str_contains($systemManager, 'information_schema.TABLES') && str_contains($systemManager, "TABLE_TYPE'] ?? '')) !== 'BASE TABLE'") && str_contains($systemManager, 'information_schema.TRIGGERS') && str_contains($systemManager, 'information_schema.ROUTINES') && str_contains($systemManager, 'information_schema.EVENTS') && str_contains($systemManager, 'InnoDB for a consistent read') && str_contains($systemManager, 'REPEATABLE READ, READ ONLY') && str_contains($systemManager, '$this->pdo->beginTransaction()') && str_contains($systemManager, '$this->pdo->commit()'),
    'Incomplete consistent snapshot reads roll back their transaction and remove temp output' => str_contains($systemManager, 'if ($this->pdo->inTransaction()) $this->pdo->rollBack();') && str_contains($systemManager, '@unlink($tempPath);'),
    'Backup management refuses a symlinked archive path' => str_contains($backupApi, "if (is_link(\$dir) || is_link(\$dir . '/' . \$name)) return null;"),
    'Direct backup list reports archive storage read state' => str_contains($backupApi, 'getBackupHistoryReadResult()') && str_contains($backupApi, "'read_status' => \$backupStoreStatus") && str_contains($backupApi, "'available' => \$backupStoreStatus === 'ok'"),
];

$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if (!$passed) $failed++;
}

// Exercise the production verifier with a temporary SQL fixture to ensure a
// generated in-progress filename is accepted by its own validation rules.
require_once __DIR__ . '/../src/SystemManager.php';
$backupDir = dirname(__DIR__) . '/backups';
$createdBackupDir = false;
if (!is_dir($backupDir) && !is_link($backupDir)) {
    $createdBackupDir = @mkdir($backupDir, 0700);
}
$fixtureName = 'dt_snapshot_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_partial.sql';
$fixturePath = $backupDir . DIRECTORY_SEPARATOR . $fixtureName;
$linkName = 'dt_snapshot_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_linked.sql';
$linkPath = $backupDir . DIRECTORY_SEPARATOR . $linkName;
$restoreFailureName = 'dt_snapshot_restore_failure_' . bin2hex(random_bytes(8)) . '.sql';
$restoreFailurePath = $backupDir . DIRECTORY_SEPARATOR . $restoreFailureName;
$fixtureSql = "-- DT Brand's database snapshot\nCREATE TABLE `fixture` (`id` int);\nSET FOREIGN_KEY_CHECKS=1;\n";
$fixtureWritten = !is_link($backupDir) && is_dir($backupDir) && file_put_contents($fixturePath, $fixtureSql, LOCK_EX) !== false;
$verifyPassed = false;
$pathSelectorsRejected = false;
$restoreFailureSanitized = false;
if ($fixtureWritten) {
    chmod($fixturePath, 0600);
    try {
        $pdo = new PDO('sqlite::memory:');
        \DTBrand\Database::setPdo($pdo, false);
        $manager = \DTBrand\SystemManager::getInstance($pdo);
        $verifyPassed = !empty($manager->verifySnapshot($fixtureName)['success']);
        $pathSelectorsRejected = empty($manager->verifySnapshot('../' . $fixtureName)['success'])
            && empty($manager->deleteSnapshot('../' . $fixtureName)['success'])
            && empty($manager->restoreSnapshot('../' . $fixtureName)['success'])
            && is_file($fixturePath);
        $linkCheckPassed = @symlink($fixturePath, $linkPath)
            && empty($manager->verifySnapshot($linkName)['success'])
            && empty($manager->deleteSnapshot($linkName)['success'])
            && is_file($fixturePath) && is_link($linkPath);

        $restoreFailureSql = "-- DT Brand's database snapshot\nCREATE TABLE `restore_fixture` (`id` int);\nINVALID RESTORE STATEMENT;\nSET FOREIGN_KEY_CHECKS=1;\n";
        $restoreFixtureWritten = file_put_contents($restoreFailurePath, $restoreFailureSql, LOCK_EX) !== false;
        if ($restoreFixtureWritten) {
            chmod($restoreFailurePath, 0600);
            $restoreResult = $manager->restoreSnapshot($restoreFailureName);
            $tableCreated = (bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'restore_fixture'")->fetchColumn();
            $restoreFailureSanitized = empty($restoreResult['success'])
                && str_contains((string)($restoreResult['message'] ?? ''), 'some changes may have been applied')
                && !str_contains((string)($restoreResult['message'] ?? ''), 'INVALID RESTORE STATEMENT')
                && $tableCreated;
        }
    } catch (Throwable $e) {
        $verifyPassed = false;
    } finally {
        \DTBrand\SystemManager::resetInstance();
        \DTBrand\Database::setPdo(null, false);
        @unlink($linkPath);
        @unlink($fixturePath);
        @unlink($restoreFailurePath);
    }
}
if ($createdBackupDir) @rmdir($backupDir);
$checks['Production snapshot verifier accepts a private in-progress filename fixture'] = $verifyPassed;
echo ($verifyPassed ? '[PASS] ' : '[FAIL] ') . 'Production snapshot verifier accepts a private in-progress filename fixture' . "\n";
if (!$verifyPassed) $failed++;
$checks['Snapshot verify/delete reject symlinks without removing the real snapshot'] = $linkCheckPassed ?? false;
echo (!empty($linkCheckPassed) ? '[PASS] ' : '[FAIL] ') . 'Snapshot verify/delete reject symlinks without removing the real snapshot' . "\n";
if (empty($linkCheckPassed)) $failed++;
$checks['Snapshot selectors reject path-shaped names without touching a real archive'] = $pathSelectorsRejected;
echo ($pathSelectorsRejected ? '[PASS] ' : '[FAIL] ') . 'Snapshot selectors reject path-shaped names without touching a real archive' . "\n";
if (!$pathSelectorsRejected) $failed++;
$checks['Restore failures hide SQL driver details and disclose possible partial application'] = $restoreFailureSanitized;
echo ($restoreFailureSanitized ? '[PASS] ' : '[FAIL] ') . 'Restore failures hide SQL driver details and disclose possible partial application' . "\n";
if (!$restoreFailureSanitized) $failed++;
echo 'Backup safety checks: ' . (count($checks) - $failed) . ' passed, ' . $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
