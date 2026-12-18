<?php
/**
 * Read-only database diagnostics for authorized administrators.
 * Schema changes and demo-data seeding must use reviewed CLI migrations.
 */
require_once __DIR__ . '/cors.php';
cors_json();
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/_guard.php';

dt_api_require_admin('inspect database health');
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'message' => 'Only GET is supported.']);
    exit;
}

$pdo = \DTBrand\Database::getConnection();
if ($pdo === null || \DTBrand\Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Database is unavailable.']);
    exit;
}

try {
    $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $action = (string)($_GET['action'] ?? 'status');

    if ($action === 'inspect_table') {
        $table = (string)($_GET['table'] ?? '');
        if ($table === '' || !in_array($table, $tables, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown table.']);
            exit;
        }
        $columns = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '', $table) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode(['success' => true, 'table' => $table, 'columns' => $columns]);
        exit;
    }

    if ($action !== 'status') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported diagnostics action.']);
        exit;
    }

    $counts = [];
    foreach ($tables as $table) {
        $safeTable = str_replace('`', '', (string)$table);
        try {
            $counts[$safeTable] = (int)$pdo->query('SELECT COUNT(*) FROM `' . $safeTable . '`')->fetchColumn();
        } catch (Throwable $e) {
            $counts[$safeTable] = null;
        }
    }

    echo json_encode([
        'success' => true,
        'database' => (string)$pdo->query('SELECT DATABASE()')->fetchColumn(),
        'tables' => $tables,
        'row_counts' => $counts,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('Database health diagnostics failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database diagnostics failed.']);
}
