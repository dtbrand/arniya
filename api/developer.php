<?php
declare(strict_types=1);

/**
 * api/developer.php — Developer & API Administration Suite REST API
 * DT Brand's & Jai Hanuman Tex
 *
 * Section 37: Developer / API Admin Endpoint
 * Actions: telemetry, api_list, api_ping, curl_snippet, webhooks, webhook_retry,
 * hmac_test, queue, queue_run, queue_retry, routes, migrations, diagnostics,
 * api_keys, api_key_create, api_key_revoke.
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/_guard.php';
dt_api_require_admin('access developer console');

require_once __DIR__ . '/../src/DeveloperManager.php';
require_once __DIR__ . '/../src/AuditManager.php';

use DTBrand\DeveloperManager;
use DTBrand\AuditManager;
use DTBrand\Database;

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$rawAction = $_GET['action'] ?? $_POST['action'] ?? 'telemetry';
if (!is_string($rawAction)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Action must be plain text.']);
    exit;
}
$action = trim($rawAction);

if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, OPTIONS');
    echo json_encode(['status' => 'error', 'error' => 'method_not_allowed', 'message' => 'Use GET or POST for this endpoint.']);
    exit;
}

$developerPostActions = ['api_ping', 'webhook_retry', 'hmac_test', 'queue_run', 'queue_retry', 'api_key_create', 'api_key_revoke'];
$developerGetActions = ['telemetry', 'api_list', 'curl_snippet', 'health', 'webhooks', 'queue', 'routes', 'migrations', 'diagnostics', 'api_keys'];
$allowedActionMethods = in_array($action, $developerPostActions, true)
    ? ['POST']
    : (in_array($action, $developerGetActions, true) ? ['GET'] : null);
if ($allowedActionMethods !== null && !in_array($method, $allowedActionMethods, true)) {
    http_response_code(405);
    header('Allow: ' . implode(', ', $allowedActionMethods));
    echo json_encode(['status' => 'error', 'error' => 'method_not_allowed', 'message' => 'This developer action does not support the request method.']);
    exit;
}

// Require CSRF on every POST action, including diagnostic operations.
if ($method === 'POST') {
    dt_api_require_csrf();
}

$readDeveloperText = static function (array $source, string $field, string $default, int $maxLength): ?string {
    if (!array_key_exists($field, $source)) return $default;
    if (!is_string($source[$field]) || strlen($source[$field]) > $maxLength) return null;
    return $source[$field];
};
$readDeveloperInteger = static function (array $source, string $field, int $default, int $minimum, int $maximum): ?int {
    if (!array_key_exists($field, $source)) return $default;
    $value = $source[$field];
    if (is_int($value)) {
        $number = $value;
    } elseif (is_string($value) && preg_match('/^\d{1,10}$/D', $value)) {
        $number = (int)$value;
    } else {
        return null;
    }
    return $number >= $minimum && $number <= $maximum ? $number : null;
};
$rejectDeveloperField = static function (string $field): void {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'error' => 'invalid_field', 'field' => $field, 'message' => 'Developer request field has an invalid format.']);
    exit;
};

$devManager = DeveloperManager::getInstance();

try {
    switch ($action) {
        case 'telemetry':
            $registry = $devManager->getApiRegistry();
            $health = $devManager->getApiHealth();
            $queueStats = $devManager->getQueueStats();
            $webhooks = $devManager->getWebhookEvents();
            $webhookReadStatus = $devManager->getWebhookReadStatus();
            $routes = $devManager->getRouteMap();

            echo json_encode([
                'status' => 'success',
                'demo' => Database::isDemoMode(),
                'action' => 'telemetry',
                'data' => [
                    'total_apis' => count($registry),
                    'health_score' => $health['health_score'],
                    'avg_latency_ms' => $health['avg_latency_ms'],
                    'uptime_percent' => $health['uptime_percent'],
                    'total_webhooks' => null,
                    'recent_webhooks_returned' => in_array($webhookReadStatus, ['unavailable', 'query_error'], true) ? null : count($webhooks),
                    'webhooks_read_status' => $webhookReadStatus,
                    'queue_pending' => $queueStats['pending'],
                    'queue_completed' => $queueStats['completed'],
                    'queue_failed' => $queueStats['failed'],
                    'queue_read_status' => $queueStats['read_status'],
                    'total_routes' => count($routes),
                    'php_version' => PHP_VERSION,
                    'timestamp' => date('Y-m-d H:i:s')
                ]
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'api_list':
            $registry = $devManager->getApiRegistry();
            echo json_encode([
                'status' => 'success',
                'demo' => Database::isDemoMode(),
                'action' => 'api_list',
                'count' => count($registry),
                'apis' => array_values($registry)
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'api_ping':
            $endpoint = $readDeveloperText($_POST, 'endpoint', '/api/health.php', 255);
            $pingMethod = $readDeveloperText($_POST, 'method', 'GET', 10);
            if ($endpoint === null) $rejectDeveloperField('endpoint');
            if ($pingMethod === null) $rejectDeveloperField('method');
            $pingMethod = strtoupper(trim($pingMethod));
            $registeredEndpoint = null;
            foreach ($devManager->getApiRegistry() as $api) {
                if (($api['endpoint'] ?? null) === $endpoint) {
                    $registeredEndpoint = $api;
                    break;
                }
            }
            if ($registeredEndpoint === null || !in_array($pingMethod, $registeredEndpoint['methods'] ?? [], true)) {
                $rejectDeveloperField('endpoint');
            }
            $result = $devManager->pingEndpoint($endpoint, $pingMethod);
            $available = ($result['status'] ?? '') === 'success';
            if (!$available) http_response_code(503);

            echo json_encode([
                'status' => $available ? 'success' : 'error',
                'action' => 'api_ping',
                'ping' => $result,
                'message' => $result['message'] ?? null
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'curl_snippet':
            $endpointKey = $readDeveloperText($_GET, 'endpoint', 'api/health.php', 255);
            if ($endpointKey === null) $rejectDeveloperField('endpoint');
            $endpointKey = ltrim($endpointKey, '/');
            if (!array_key_exists($endpointKey, $devManager->getApiRegistry())) $rejectDeveloperField('endpoint');
            if (!$devManager->canGenerateCurlSnippet($endpointKey)) {
                http_response_code(409);
                echo json_encode([
                    'status' => 'unavailable',
                    'action' => 'curl_snippet',
                    'endpoint' => $endpointKey,
                    'message' => 'A cURL example is only available for public GET endpoints with safe required-parameter defaults. Session, CSRF, and API-key authentication are not included.',
                ], JSON_UNESCAPED_SLASHES);
                break;
            }
            $snippet = $devManager->generateCurlSnippet($endpointKey);

            echo json_encode([
                'status' => 'success',
                'demo' => Database::isDemoMode(),
                'endpoint' => $endpointKey,
                'curl' => $snippet
            ], JSON_UNESCAPED_SLASHES);
            break;

        case 'health':
            $health = $devManager->getApiHealth();
            echo json_encode([
                'status' => 'success',
                'demo' => Database::isDemoMode(),
                'action' => 'health',
                'data' => $health
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'webhooks':
            $status = $readDeveloperText($_GET, 'status', 'all', 30);
            $gateway = $readDeveloperText($_GET, 'gateway', 'all', 50);
            $direction = $readDeveloperText($_GET, 'direction', 'all', 20);
            if ($status === null || !in_array($status, ['all', 'received', 'processing', 'processed', 'pending', 'delivered', 'failed'], true)) $rejectDeveloperField('status');
            if ($gateway === null || !preg_match('/^(?:all|[a-zA-Z0-9_-]{1,50})$/D', $gateway)) $rejectDeveloperField('gateway');
            if ($direction === null || !in_array($direction, ['all', 'inbound', 'outbound'], true)) $rejectDeveloperField('direction');
            $filter = [
                'status' => $status,
                'gateway' => $gateway,
                'direction' => $direction
            ];
            $events = $devManager->getWebhookEvents($filter);
            $readStatus = $devManager->getWebhookReadStatus();
            if (in_array($readStatus, ['unavailable', 'query_error'], true)) {
                http_response_code(503);
                echo json_encode([
                    'status' => 'error',
                    'action' => 'webhooks',
                    'read_status' => $readStatus,
                    'message' => $readStatus === 'query_error' ? 'Webhook ledger could not be read.' : 'Webhook ledger is unavailable.',
                    'events' => [],
                ], JSON_UNESCAPED_SLASHES);
                exit;
            }

            echo json_encode([
                'status' => 'success',
                'demo' => $readStatus === 'demo',
                'action' => 'webhooks',
                'read_status' => $readStatus,
                'count' => count($events),
                'events' => $events
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'webhook_retry':
            $eventId = $readDeveloperText($_POST, 'event_id', '', 64);
            if ($eventId === null || ($eventId !== '' && !preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $eventId))) $rejectDeveloperField('event_id');
            if ($eventId === '') {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Missing event_id parameter.'], JSON_UNESCAPED_SLASHES);
                exit;
            }

            $res = $devManager->retryWebhook($eventId);
            if (empty($res['success'])) {
                http_response_code(503);
                echo json_encode(['status' => 'error', 'message' => $res['message'] ?? 'Webhook retry unavailable.', 'data' => $res], JSON_UNESCAPED_SLASHES);
                exit;
            }
            AuditManager::logQuick('developer', 'webhook_retry', ['event_id' => $eventId, 'status' => 'success']);

            echo json_encode([
                'status' => 'success',
                'demo' => Database::isDemoMode(),
                'message' => "Webhook {$eventId} redelivery initiated.",
                'data' => $res
            ], JSON_UNESCAPED_SLASHES);
            break;

        case 'hmac_test':
            $gateway = $readDeveloperText($_POST, 'gateway', 'razorpay', 20);
            $payload = $readDeveloperText($_POST, 'payload', '{}', 65536);
            $secret = $readDeveloperText($_POST, 'secret', '', 1024);
            $timestamp = $readDeveloperText($_POST, 'timestamp', '', 20);
            if ($gateway === null || !in_array($gateway, ['razorpay', 'cashfree', 'whatsapp', 'custom'], true)) $rejectDeveloperField('gateway');
            if ($payload === null) $rejectDeveloperField('payload');
            if ($secret === null) $rejectDeveloperField('secret');
            if ($timestamp === null) $rejectDeveloperField('timestamp');
            if ($secret === '') {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Enter a test signing secret.'], JSON_UNESCAPED_SLASHES);
                exit;
            }
            if ($gateway === 'cashfree' && !preg_match('/^[0-9]{1,20}$/D', $timestamp)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Enter a numeric Cashfree webhook timestamp.'], JSON_UNESCAPED_SLASHES);
                exit;
            }

            $hmac = $devManager->testHmacSignature($gateway, $payload, $secret, $timestamp);
            echo json_encode([
                'status' => 'success',
                'data' => $hmac
            ], JSON_UNESCAPED_SLASHES);
            break;

        case 'queue':
            $queueStatus = $readDeveloperText($_GET, 'status', 'all', 20);
            $limit = $readDeveloperInteger($_GET, 'limit', 50, 1, 500);
            if ($queueStatus === null || !in_array($queueStatus, ['all', 'pending', 'running', 'completed', 'failed'], true)) $rejectDeveloperField('status');
            if ($limit === null) $rejectDeveloperField('limit');
            $stats = $devManager->getQueueStats();
            $jobs = $devManager->getQueueJobs($queueStatus, $limit);
            $readStatus = $devManager->getQueueReadStatus();
            if (in_array($readStatus, ['unavailable', 'query_error'], true)) {
                http_response_code(503);
                echo json_encode([
                    'status' => 'error',
                    'action' => 'queue',
                    'read_status' => $readStatus,
                    'message' => $readStatus === 'query_error' ? 'Queue records could not be read.' : 'Queue records are unavailable.',
                    'stats' => $stats,
                    'jobs' => [],
                ], JSON_UNESCAPED_SLASHES);
                exit;
            }

            echo json_encode([
                'status' => 'success',
                'demo' => $readStatus === 'demo',
                'action' => 'queue',
                'read_status' => $readStatus,
                'stats' => $stats,
                'jobs' => $jobs
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'queue_run':
            $jobId = $readDeveloperText($_POST, 'job_id', '', 64);
            if ($jobId === null || ($jobId !== '' && !preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $jobId))) $rejectDeveloperField('job_id');
            if (!empty($jobId)) {
                $res = $devManager->runQueueJob($jobId);
            } else {
                $res = $devManager->runAllPendingJobs();
            }
            if (empty($res['success'])) {
                http_response_code(503);
                echo json_encode(['status' => 'error', 'message' => $res['message'] ?? 'Queue execution unavailable.', 'result' => $res], JSON_UNESCAPED_SLASHES);
                exit;
            }
            if (!empty($jobId)) AuditManager::logQuick('developer', 'queue_job_run', ['job_id' => $jobId]);
            else AuditManager::logQuick('developer', 'queue_run_all', ['processed' => $res['processed_count']]);
            $msg = !empty($jobId) ? "Queue job {$jobId} processed successfully." : "Processed {$res['processed_count']} pending queue job(s).";

            echo json_encode([
                'status' => 'success',
                'message' => $msg,
                'result' => $res
            ], JSON_UNESCAPED_SLASHES);
            break;

        case 'queue_retry':
            $jobId = $readDeveloperText($_POST, 'job_id', '', 64);
            if ($jobId === null || ($jobId !== '' && !preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $jobId))) $rejectDeveloperField('job_id');
            if (empty($jobId)) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Missing job_id parameter.'], JSON_UNESCAPED_SLASHES);
                exit;
            }

            $res = $devManager->retryQueueJob($jobId);
            if (empty($res['success'])) {
                http_response_code(503);
                echo json_encode(['status' => 'error', 'message' => $res['message'] ?? 'Queue retry unavailable.', 'result' => $res], JSON_UNESCAPED_SLASHES);
                exit;
            }
            AuditManager::logQuick('developer', 'queue_job_retry', ['job_id' => $jobId]);

            echo json_encode([
                'status' => 'success',
                'demo' => Database::isDemoMode(),
                'message' => "Job {$jobId} marked for immediate retry.",
                'result' => $res
            ], JSON_UNESCAPED_SLASHES);
            break;

        case 'routes':
            $routes = $devManager->getRouteMap();
            echo json_encode([
                'status' => 'success',
                'action' => 'routes',
                'total_routes' => count($routes),
                'routes' => $routes
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'migrations':
            $status = $devManager->getMigrationStatus();
            $migrationsList = $devManager->getMigrations();
            echo json_encode([
                'status' => 'success',
                'action' => 'migrations',
                'available' => $status['available'],
                'read_status' => $status['read_status'],
                'data' => [
                    'summary' => $status,
                    'migrations' => $migrationsList
                ]
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'diagnostics':
            $diag = $devManager->getDiagnostics();
            echo json_encode([
                'status' => 'success',
                'action' => 'diagnostics',
                'diagnostics' => $diag
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'api_keys':
            $keyRegistry = $devManager->getApiKeyRegistryRead();
            if (in_array($keyRegistry['status'], ['unavailable', 'query_error'], true)) {
                http_response_code(503);
                echo json_encode([
                    'status' => 'error',
                    'action' => 'api_keys',
                    'read_status' => $keyRegistry['status'],
                    'message' => $keyRegistry['status'] === 'query_error' ? 'API key registry could not be read.' : 'API key registry is unavailable.',
                    'keys' => [],
                ], JSON_UNESCAPED_SLASHES);
                exit;
            }
            echo json_encode([
                'status' => 'success',
                'demo' => $keyRegistry['status'] === 'demo',
                'action' => 'api_keys',
                'read_status' => $keyRegistry['status'],
                'keys' => $keyRegistry['keys']
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'api_key_create':
            $name = $readDeveloperText($_POST, 'name', 'Production API Key', 100);
            $role = $readDeveloperText($_POST, 'role', 'read_only', 32);
            $rateLimit = $readDeveloperInteger($_POST, 'rate_limit', 120, 30, 1200);
            if ($name === null || trim($name) === '') $rejectDeveloperField('name');
            if ($role === null || !in_array($role, ['read_only', 'orders_manager', 'full_access'], true)) $rejectDeveloperField('role');
            if ($rateLimit === null) $rejectDeveloperField('rate_limit');
            $name = trim($name);
            $scopes = ['catalog:read'];
            if (array_key_exists('scopes', $_POST)) {
                if (!is_array($_POST['scopes']) || count($_POST['scopes']) > 50) $rejectDeveloperField('scopes');
                $scopes = [];
                foreach ($_POST['scopes'] as $scope) {
                    if (!is_string($scope) || strlen($scope) > 64 || !preg_match('/^[a-z][a-z0-9:_-]*$/D', $scope)) $rejectDeveloperField('scopes');
                    $scopes[] = $scope;
                }
                $scopes = array_values(array_unique($scopes));
            }

            $newKey = $devManager->createApiKey($name, $role, $scopes, $rateLimit, (int)($_SESSION['user_id'] ?? 1));
            if (empty($newKey['success'])) {
                http_response_code(503);
                echo json_encode(['status' => 'error', 'message' => $newKey['message'] ?? 'API key creation unavailable.']);
                exit;
            }
            AuditManager::logQuick('developer', 'api_key_created', ['key_prefix' => $newKey['key_record']['key_prefix']]);

            echo json_encode([
                'status' => 'success',
                'message' => 'API Key created successfully.',
                'data' => $newKey
            ], JSON_UNESCAPED_SLASHES);
            break;

        case 'api_key_revoke':
            $keyId = $readDeveloperInteger($_POST, 'id', 0, 1, 2147483647);
            if ($keyId === null) $rejectDeveloperField('id');
            if ($keyId <= 0) {
                http_response_code(400);
                echo json_encode(['status' => 'error', 'message' => 'Missing or invalid key ID.'], JSON_UNESCAPED_SLASHES);
                exit;
            }

            if (!$devManager->revokeApiKey($keyId)) {
                http_response_code(503);
                echo json_encode(['status' => 'error', 'message' => 'API key revocation is unavailable. No key was changed.']);
                exit;
            }
            AuditManager::logQuick('developer', 'api_key_revoked', ['key_id' => $keyId]);

            echo json_encode([
                'status' => 'success',
                'message' => "API Key ID {$keyId} revoked successfully."
            ], JSON_UNESCAPED_SLASHES);
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'status' => 'error',
                'message' => "Unknown action: '{$action}'."
            ], JSON_UNESCAPED_SLASHES);
            break;
    }
} catch (\Throwable $e) {
    dt_api_error_response($e, 500, 'developer_api');
}
