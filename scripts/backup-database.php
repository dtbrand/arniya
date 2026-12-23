<?php
/**
 * backup-database.php — Enterprise MySQL Database Snapshot & Backup Utility
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/../src/Database.php';

use DTBrand\Database;

$backupDir = __DIR__ . '/../backups';
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "ERROR: Backup directory could not be created.\n");
    exit(1);
}
@chmod($backupDir, 0700);

$filename = 'dt_snapshot_' . date('Ymd_His') . '.sql';
$targetFile = $backupDir . '/' . $filename;

echo "=== DT Brand's Enterprise Database Backup Engine ===\n";
echo "Timestamp: " . date('Y-m-d H:i:s') . "\n";
echo "Target: {$targetFile}\n";

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    fwrite(STDERR, "ERROR: Database is unavailable. No backup was created.\n");
    exit(1);
}
$tableCount = 0;
$rowCount = 0;

$fh = fopen($targetFile, 'x');
if ($fh === false) {
    fwrite(STDERR, "ERROR: A new backup file could not be opened exclusively.\n");
    exit(1);
}
if (!chmod($targetFile, 0600)) {
    fclose($fh);
    @unlink($targetFile);
    fwrite(STDERR, "ERROR: Backup file permissions could not be restricted.\n");
    exit(1);
}

$write = static function (string $chunk) use ($fh): void {
    $length = strlen($chunk);
    $offset = 0;
    while ($offset < $length) {
        $written = fwrite($fh, substr($chunk, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Backup file write failed.');
        }
        $offset += $written;
    }
};

$dumpError = null;
try {
    $dbName = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
    $write("-- DT Brand's database snapshot\n");
    $write("-- Generated: " . date('c') . "\n");
    $write("-- Database: {$dbName}\n\n");
    $write("SET FOREIGN_KEY_CHECKS=0;\n\n");

    $tables = $pdo->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN);
    $tableCount = count($tables);

    foreach ($tables as $table) {
        $safeTable = str_replace('`', '', (string)$table);
        $create = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(\PDO::FETCH_NUM);
        if (!$create) throw new RuntimeException('A database table definition could not be read.');
        $write("DROP TABLE IF EXISTS `{$safeTable}`;\n");
        $write($create[1] . ";\n\n");

        $stmt = $pdo->query("SELECT * FROM `{$safeTable}`");
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $rowCount++;
            $cols = '`' . implode('`, `', array_map(static fn($column) => str_replace('`', '``', (string)$column), array_keys($row))) . '`';
            $vals = array_map(static fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), array_values($row));
            $write("INSERT INTO `{$safeTable}` ({$cols}) VALUES (" . implode(', ', $vals) . ");\n");
        }
        $write("\n");
    }
    $write("SET FOREIGN_KEY_CHECKS=1;\n");
    if (!fflush($fh)) throw new RuntimeException('Backup file flush failed.');
} catch (\Throwable $e) {
    $dumpError = $e;
}

if (!fclose($fh)) {
    $dumpError ??= new RuntimeException('Backup file could not be closed cleanly.');
}

if ($dumpError !== null) {
    error_log('Database backup failed: ' . $dumpError->getMessage());
    @unlink($targetFile);
    fwrite(STDERR, "ERROR: Database dump was incomplete; partial backup removed.\n");
    exit(1);
}

if (file_exists($targetFile) && filesize($targetFile) > 30) {
    if ((fileperms($targetFile) & 0777) !== 0600) {
        @unlink($targetFile);
        fwrite(STDERR, "ERROR: Backup file permissions are not private; file removed.\n");
        exit(1);
    }
    $sha256 = hash_file('sha256', $targetFile);
    echo "SUCCESS: Database snapshot written successfully.\n";
    echo "Tables: {$tableCount} | Rows: {$rowCount} | Size: " . number_format(filesize($targetFile)) . " bytes\n";
    echo "SHA256: {$sha256}\n";
    // Allow restore-test.php to inspect the snapshot when it includes us.
    return;
} else {
    echo "ERROR: Failed to write valid database snapshot.\n";
    exit(1);
}
