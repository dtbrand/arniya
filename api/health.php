<?php
/**
 * api/health.php — REST API Health & Subsystem Readiness Check
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();
header('Cache-Control: no-cache, no-store, must-revalidate');

$startTime = microtime(true);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ProductCatalog.php';

use DTBrand\Database;
use DTBrand\ProductCatalog;

$dbStatus = Database::getConnectionStatus();
$dbConnected = ($dbStatus === 'connected' && Database::getConnection() !== null);
$totalProducts = count(ProductCatalog::getAll());
$buildSha = (string)(getenv('APP_BUILD_SHA') ?: '');
$buildSha = preg_match('/^[a-f0-9]{40}$/i', $buildSha) ? strtolower($buildSha) : null;

$response = [
    'status' => $dbConnected ? 'healthy' : 'degraded',
    'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
    'api_version' => '1.0.0',
    'environment' => getenv('APP_ENV') ?: 'production',
    'build_sha' => $buildSha,
    'subsystems' => [
        'api_router' => 'ONLINE',
        'database_pdo' => $dbConnected ? 'CONNECTED' : 'UNAVAILABLE',
        'database_state' => $dbStatus,
        'catalog_engine' => $dbConnected ? 'ACTIVE' : 'DEGRADED',
        'total_skus' => $totalProducts,
        'cart_session' => $dbConnected ? 'READY' : 'DEGRADED',
        'order_processor' => $dbConnected ? 'READY' : 'DEGRADED'
    ],
    'latency_ms' => round((microtime(true) - $startTime) * 1000, 2)
];

if (!$dbConnected) {
    http_response_code(503);
}

echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
exit;
