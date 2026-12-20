<?php
/**
 * api/system/backup.php — Real database snapshot endpoint
 * DT Brand's & Jai Hanuman Tex
 *
 * Backs admin/system/backups.php. That page shipped three invented snapshot
 * rows ("mysql_demodt121_auto_hourly.sql.gz — Verified SHA-256") and
 * Create/Download/Verify buttons that only raised toasts — no snapshot
 * machinery existed at all. The previous scripts/backup-database.php wrote a
 * 6-line stub file, which was worse than nothing: a fake backup is a disaster
 * recovery plan that fails on the day it is needed.
 *
 * This endpoint produces a genuine .sql dump of every table in the current
 * database (schema + rows) via PDO SHOW CREATE TABLE / SELECT, stores it in
 * the git-ignored backups/ directory, and lists what is actually on disk.
 * Actions: GET list/download | POST create/verify
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET or POST for this endpoint.']);
    exit;
}

$rawAction = $method === 'GET' ? ($_GET['action'] ?? 'list') : ($_POST['action'] ?? '');
if (!is_string($rawAction)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
    exit;
}
$action = strtolower(trim($rawAction));
$backupActionMethods = [
    'list' => 'GET',
    'download' => 'GET',
    'create' => 'POST',
    'verify' => 'POST',
];
if (!isset($backupActionMethods[$action])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'unsupported_action', 'message' => 'The requested backup action is not supported.']);
    exit;
}
if ($backupActionMethods[$action] !== $method) {
    http_response_code(405);
    header('Allow: ' . $backupActionMethods[$action]);
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'This backup action does not support the request method.']);
    exit;
}

require_once __DIR__ . '/../_guard.php';
if ($method === 'POST') {
    dt_api_require_admin('manage database backups');
    dt_api_require_csrf();
} else {
    dt_api_require_admin($action === 'download' ? 'download database backups' : 'view database backups');
}

// Super-admin only: a dump contains every customer row, password hash and
// order record in the business.
$sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? ''));
if ($sessionRole !== 'super_admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only a Super Admin may manage or download database backups.']);
    exit;
}

$snapshotName = '';
if ($action === 'download' || $action === 'verify') {
    $namePayload = $method === 'GET' ? $_GET : $_POST;
    $rawName = $namePayload['name'] ?? null;
    if (!is_string($rawName)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_snapshot_name', 'message' => 'Snapshot name must be a canonical filename.']);
        exit;
    }
    $snapshotName = trim($rawName);
    if ($snapshotName === ''
        || basename($snapshotName) !== $snapshotName
        || !preg_match('/^dt_snapshot_[A-Za-z0-9_]+\.sql$/', $snapshotName)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_snapshot_name', 'message' => 'Snapshot name must be a canonical filename.']);
        exit;
    }
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/SystemManager.php';

use DTBrand\Database;
use DTBrand\SystemManager;

$backupDir = dirname(__DIR__, 2) . '/backups';

/** Resolve only a direct child snapshot with the supported filename format. */
function dt_backup_snapshot_path(string $dir, string $name): ?string
{
    if (!preg_match('/^dt_snapshot_[A-Za-z0-9_]+\.sql$/', $name)) return null;
    if (is_link($dir) || is_link($dir . '/' . $name)) return null;
    $realDir = realpath($dir);
    $realFile = realpath($dir . '/' . $name);
    if ($realDir === false || $realFile === false || dirname($realFile) !== $realDir || !is_file($realFile)) {
        return null;
    }
    return $realFile;
}

/** @return array<int,array<string,mixed>> real files on disk, newest first */
function dt_backup_list(string $dir): array
{
    $out = [];
    foreach (glob($dir . '/dt_snapshot_*.sql') ?: [] as $f) {
        $verified = \DTBrand\SystemManager::getInstance()->verifySnapshot(basename($f));
        if (empty($verified['success'])) continue;
        $out[] = [
            'name'      => basename($f),
            'size'      => (int)filesize($f),
            'size_h'    => filesize($f) >= 1048576
                ? number_format(filesize($f) / 1048576, 2) . ' MB'
                : number_format(filesize($f) / 1024, 1) . ' KB',
            'sha256'    => hash_file('sha256', $f),
            'created'   => date('d M Y, h:i A', (int)filemtime($f)),
            'mtime'     => (int)filemtime($f),
        ];
    }
    usort($out, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
    return $out;
}

if ($action === 'download') {
    $name = $snapshotName;
    $path = dt_backup_snapshot_path($backupDir, $name);
    $verified = $path !== null ? SystemManager::getInstance()->verifySnapshot($name) : ['success' => false];
    if ($path === null || empty($verified['success'])) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Verified snapshot not found.']);
        exit;
    }

    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    readfile($path);
    exit;
}

if ($action === 'verify') {
    $name = $snapshotName;
    $path = dt_backup_snapshot_path($backupDir, $name);
    if ($path === null) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Snapshot not found.']);
        exit;
    }
    echo json_encode(SystemManager::getInstance()->verifySnapshot($name));
    exit;
}

if ($action === 'create') {
    $pdo = Database::getConnection();
    if ($pdo === null || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Database unreachable — no snapshot possible.']);
        exit;
    }

    $adminId = (int)($_SESSION['admin_user']['id'] ?? 0);
    $result = \DTBrand\SystemManager::getInstance()->createSnapshot($adminId > 0 ? $adminId : null);
    if (empty($result['success'])) {
        http_response_code(503);
    }
    echo json_encode($result, JSON_UNESCAPED_SLASHES);
    exit;
}

// GET list — only structurally verified snapshots.
$backupReadResult = SystemManager::getInstance()->getBackupHistoryReadResult();
$backupStoreStatus = $backupReadResult['status'];
$backups = $backupStoreStatus === 'ok' ? dt_backup_list($backupDir) : [];
echo json_encode([
    'success' => true,
    'available' => $backupStoreStatus === 'ok',
    'read_status' => $backupStoreStatus,
    'count' => count($backups),
    'backups' => $backups,
]);
