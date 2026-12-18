<?php
/**
 * DT Brand's & Jai Hanuman Tex — Section 32: Integrations REST API
 * Secure management endpoint for third-party integrations, health checks,
 * safe diagnostics, and connection testing.
 *
 * Mandate: NEVER expose API secrets, passwords, tokens, or private keys.
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/_guard.php';

// Request Parsing
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET or POST for this endpoint.']);
    exit;
}

if ($method === 'POST') {
    $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($contentType, 'application/json')) {
        $jsonData = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($jsonData)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_json', 'message' => 'Request body must be a JSON object.']);
            exit;
        }
        $_POST = array_merge($_POST, $jsonData);
    }
}

$rawAction = $method === 'GET' ? ($_GET['action'] ?? 'stats') : ($_POST['action'] ?? '');
if (!is_string($rawAction)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
    exit;
}
$action = strtolower(trim($rawAction));
$integrationActionMethods = [
    'stats' => 'GET',
    'list' => 'GET',
    'detail' => 'GET',
    'logs' => 'GET',
    'diagnostics' => 'GET',
    'run_diagnostics' => 'GET',
    'test_connection' => 'POST',
    'toggle' => 'POST',
    'save_config' => 'POST',
];
if (!isset($integrationActionMethods[$action])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'unsupported_action', 'message' => 'The requested integration action is not supported.']);
    exit;
}
if ($integrationActionMethods[$action] !== $method) {
    http_response_code(405);
    header('Allow: ' . $integrationActionMethods[$action]);
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'This integration action does not support the request method.']);
    exit;
}

dt_api_require_admin($method === 'POST' ? 'manage integrations' : 'view integrations');

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/IntegrationManager.php';

use DTBrand\Database;
use DT\Services\IntegrationManager;

$pdo = Database::getConnection();
$manager = IntegrationManager::getInstance($pdo);

$requestSlug = $method === 'GET' ? ($_GET['slug'] ?? null) : ($_POST['slug'] ?? null);
if ($requestSlug !== null && (!is_string($requestSlug) || strlen($requestSlug) > 100)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_slug', 'message' => 'Integration slug must be plain text.']);
    exit;
}
if (is_string($requestSlug)) $requestSlug = trim($requestSlug);
$integrationLogLimit = 50;
if ($action === 'list') {
    $category = $_GET['category'] ?? ($_POST['category'] ?? 'all');
    if (!is_string($category) || strlen($category) > 60) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_category', 'message' => 'Integration category must be plain text.']);
        exit;
    }
}
if ($action === 'logs') {
    $statusFilter = $_GET['status'] ?? null;
    if ($statusFilter !== null && (!is_string($statusFilter) || strlen($statusFilter) > 30)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_status', 'message' => 'Integration status must be plain text.']);
        exit;
    }
    if (array_key_exists('limit', $_GET)) {
        $rawIntegrationLimit = $_GET['limit'];
        if (!(is_int($rawIntegrationLimit) && $rawIntegrationLimit >= 0) && !(is_string($rawIntegrationLimit) && preg_match('/^[0-9]{1,10}$/D', $rawIntegrationLimit))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_limit', 'message' => 'Integration log limit must be a non-negative integer.']);
            exit;
        }
        $integrationLogLimit = max(1, min(500, (int)$rawIntegrationLimit));
    }
}

if ($method === 'POST') {
    dt_api_require_csrf();
}

if ($method === 'POST' && in_array($action, ['toggle', 'save_config'], true) && Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'status' => 'unavailable', 'error' => 'storage_unavailable', 'message' => 'Persistent database storage is required to change integrations.']);
    exit;
}

try {
    switch ($action) {
        case 'stats':
            $stats = $manager->getStats();
            $source = $manager->getIntegrationsReadStatus();
            if (in_array($source, ['query_error', 'unavailable'], true)) {
                http_response_code(503);
                echo json_encode(['success' => false, 'status' => 'storage_unavailable', 'error' => 'integrations_read_failed', 'message' => 'Integration records could not be read from storage.']);
                break;
            }
            echo json_encode(['success' => true, 'demo' => $source === 'demo', 'source' => $source, 'stats' => $stats]);
            break;

        case 'list':
            $category = $_GET['category'] ?? ($_POST['category'] ?? 'all');
            $items = $manager->getAll($category);
            $source = $manager->getIntegrationsReadStatus();
            if (in_array($source, ['query_error', 'unavailable'], true)) {
                http_response_code(503);
                echo json_encode(['success' => false, 'status' => 'storage_unavailable', 'error' => 'integrations_read_failed', 'message' => 'Integration records could not be read from storage.']);
                break;
            }
            echo json_encode(['success' => true, 'demo' => $source === 'demo', 'source' => $source, 'count' => count($items), 'integrations' => $items]);
            break;

        case 'detail':
            $slug = $requestSlug ?? '';
            if (empty($slug)) {
                echo json_encode(['success' => false, 'message' => 'Missing integration slug']);
                break;
            }
            $item = $manager->getBySlug($slug);
            $source = $manager->getIntegrationsReadStatus();
            if (in_array($source, ['query_error', 'unavailable'], true)) {
                http_response_code(503);
                echo json_encode(['success' => false, 'status' => 'storage_unavailable', 'error' => 'integration_read_failed', 'message' => 'Integration records could not be read from storage.']);
                break;
            }
            if (!$item) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Integration not found']);
                break;
            }
            echo json_encode(['success' => true, 'demo' => $source === 'demo', 'source' => $source, 'integration' => $item]);
            break;

        case 'test_connection':
            $slug = $requestSlug ?? '';
            if (empty($slug)) {
                echo json_encode(['success' => false, 'message' => 'Missing integration slug']);
                break;
            }
            $res = $manager->testConnection($slug);
            if (($res['status'] ?? '') === 'unavailable') http_response_code(503);
            echo json_encode($res);
            break;

        case 'diagnostics':
        case 'run_diagnostics':
            $slug = $requestSlug ?? '';
            if (empty($slug)) {
                echo json_encode(['success' => false, 'message' => 'Missing integration slug']);
                break;
            }
            $diag = $manager->runDiagnostics($slug);
            if (($diag['status'] ?? '') === 'unavailable') http_response_code(503);
            echo json_encode($diag);
            break;

        case 'toggle':
            $slug = $requestSlug ?? '';
            if (empty($slug)) {
                echo json_encode(['success' => false, 'message' => 'Missing integration slug']);
                break;
            }
            if (!array_key_exists('is_enabled', $_POST)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'missing_enabled', 'message' => 'The requested enabled state is required.']);
                break;
            }
            $rawEnabled = $_POST['is_enabled'];
            if (!in_array($rawEnabled, [true, false, 0, 1, '0', '1'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_enabled', 'message' => 'Enabled state must be true, false, 1, or 0.']);
                break;
            }
            $enabled = in_array($rawEnabled, [true, 1, '1'], true);
            $ok = $manager->toggleStatus($slug, $enabled);
            echo json_encode([
                'success' => $ok,
                'slug' => $slug,
                'is_enabled' => $enabled ? 1 : 0,
                'message' => $ok ? "Integration status successfully updated to " . ($enabled ? 'active' : 'inactive') : "Failed to update status"
            ]);
            break;

        case 'save_config':
            $slug = $requestSlug ?? '';
            $config = $_POST['config'] ?? [];
            if (empty($slug)) {
                echo json_encode(['success' => false, 'message' => 'Missing integration slug']);
                break;
            }
            if (!is_array($config)) {
                if (!is_string($config)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Integration configuration must be an object.']);
                    break;
                }
                $decodedConfig = json_decode($config, true);
                $decodedConfigObject = json_decode($config);
                if (!is_array($decodedConfig) || !is_object($decodedConfigObject)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Integration configuration must be valid JSON object data.']);
                    break;
                }
                $config = $decodedConfig;
            }
            $saved = $manager->saveConfig($slug, $config);
            echo json_encode([
                'success' => $saved,
                'slug' => $slug,
                'message' => $saved ? "Configuration for {$slug} saved securely." : "Failed to save configuration."
            ]);
            break;

        case 'logs':
            $slug = $requestSlug;
            $status = $_GET['status'] ?? null;
            $logs = $manager->getLogs($slug, $status, $integrationLogLimit);
            $readStatus = $manager->getLogsReadStatus();
            if (in_array($readStatus, ['query_error', 'unavailable'], true)) {
                http_response_code(503);
                echo json_encode(['success' => false, 'status' => 'storage_unavailable', 'message' => 'Integration logs could not be read from storage.']);
                break;
            }
            echo json_encode(['success' => true, 'demo' => $readStatus === 'demo', 'source' => $readStatus, 'count' => count($logs), 'logs' => $logs]);
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Unknown action: ' . htmlspecialchars($action)]);
            break;
    }
} catch (\Throwable $e) {
    dt_api_error_response($e, 500, 'integrations_api');
}
