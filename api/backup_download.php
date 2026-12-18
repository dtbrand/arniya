<?php
declare(strict_types=1);

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to download a database backup.']);
    exit;
}

require_once __DIR__ . '/_guard.php';
dt_api_require_admin('download database backups');

// Database snapshots include customer records and password hashes; export
// permission alone is not sufficient to download the entire database.
$sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? ''));
if ($sessionRole !== 'super_admin') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Only a Super Admin may download database backups.']);
    exit;
}

require_once __DIR__ . '/../src/SystemManager.php';

use DTBrand\SystemManager;

$rawName = $_GET['file'] ?? null;
if (!is_string($rawName)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Invalid backup name.');
}
$name = trim($rawName);
if ($name === '' || basename($name) !== $name || !preg_match('/^dt_snapshot_[A-Za-z0-9_]+\.sql$/', $name)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Invalid backup name.');
}

$manager = SystemManager::getInstance();
$verified = $manager->verifySnapshot($name);
if (empty($verified['success'])) {
    http_response_code(404);
    exit('Backup not found or structural snapshot check failed.');
}

$backupDir = dirname(__DIR__) . '/backups';
$path = $backupDir . '/' . $name;
$realDir = realpath($backupDir);
$realPath = realpath($path);
if ($realDir === false || $realPath === false || dirname($realPath) !== $realDir || !is_file($realPath)) {
    http_response_code(404);
    exit('Backup not found or structural snapshot check failed.');
}
$path = $realPath;
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Content-Length: ' . (string)filesize($path));
header('Cache-Control: private, no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
readfile($path);
