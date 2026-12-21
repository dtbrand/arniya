<?php
/**
 * api/audit.php — DT Brand's & Jai Hanuman Tex Central Enterprise Audit REST API
 * Section 35: Central Enterprise Audit Log Admin
 */

require_once __DIR__ . '/cors.php';
cors_json();
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../src/AuditManager.php';

use DTBrand\AuditManager;

$auditManager = AuditManager::getInstance();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET or POST for this endpoint.']);
    exit;
}

if ($method === 'POST' && str_contains(strtolower((string)($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    $rawBody = (string)file_get_contents('php://input');
    $jsonBody = json_decode($rawBody);
    if (!is_object($jsonBody)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_json', 'message' => 'Request body must be a JSON object.']);
        exit;
    }
    $normalizeJsonValue = static function ($value) use (&$normalizeJsonValue) {
        if (is_object($value)) $value = get_object_vars($value);
        if (is_array($value)) {
            foreach ($value as $key => $nestedValue) $value[$key] = $normalizeJsonValue($nestedValue);
        }
        return $value;
    };
    $_POST = array_merge($_POST, $normalizeJsonValue($jsonBody));
}

$rawAction = $method === 'GET' ? ($_GET['action'] ?? 'logs') : ($_POST['action'] ?? '');
if (!is_string($rawAction)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
    exit;
}
$action = strtolower(trim($rawAction));

$auditActionMethods = [
    'logs' => 'GET',
    'detail' => 'GET',
    'stats' => 'GET',
    'trace' => 'GET',
    'entity_history' => 'GET',
    'export' => 'GET',
    'log' => 'POST',
    'purge' => 'POST',
];
if (!isset($auditActionMethods[$action])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'unsupported_action', 'message' => 'The requested audit action is not supported.']);
    exit;
}
if ($auditActionMethods[$action] !== $method) {
    http_response_code(405);
    header('Allow: ' . $auditActionMethods[$action]);
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'This audit action does not support the request method.']);
    exit;
}

if ($method === 'GET') {
    $numericQuery = ['page' => 10, 'limit' => 10, 'id' => 10];
    $textQuery = [
        'search' => 200, 'entity_type' => 80, 'action_filter' => 100, 'status' => 40,
        'actor' => 120, 'correlation_id' => 100, 'date_from' => 10, 'date_to' => 10, 'entity_id' => 100,
    ];
    $invalidField = null;
    foreach ($numericQuery as $key => $maxDigits) {
        if (!array_key_exists($key, $_GET)) continue;
        $value = $_GET[$key];
        if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,' . $maxDigits . '}$/D', $value))) {
            $invalidField = $key;
            break;
        }
    }
    if ($invalidField === null) {
        foreach ($textQuery as $key => $maxLength) {
            if (!array_key_exists($key, $_GET)) continue;
            $value = $_GET[$key];
            if (!is_string($value) || strlen($value) > $maxLength) {
                $invalidField = $key;
                break;
            }
        }
    }
    if ($invalidField !== null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $invalidField, 'message' => 'Audit filter has an invalid format.']);
        exit;
    }

    $numericRanges = [
        'page' => [1, 1000000],
        'limit' => [1, 500],
        'id' => [1, 2147483647],
    ];
    foreach ($numericRanges as $field => [$minimum, $maximum]) {
        if (!array_key_exists($field, $_GET)) continue;
        $numericValue = (int)$_GET[$field];
        if ($numericValue < $minimum || $numericValue > $maximum) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $field, 'message' => 'Audit pagination or record ID is outside the supported range.']);
            exit;
        }
        $_GET[$field] = $numericValue;
    }
}

if ($method === 'GET') {
    dt_api_require_admin($action === 'export' ? 'export audit logs' : 'view audit logs');
    if ($action === 'export' && strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? '')) !== 'super_admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'forbidden', 'message' => 'Super Admin access is required to export audit records.']);
        exit;
    }
} else {
    $permissionIntent = $action === 'purge' ? 'purge audit logs' : 'record audit event';
    dt_api_require_admin($permissionIntent);
    dt_api_require_csrf(null, $_POST);
    if ($action === 'log' && strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? '')) !== 'super_admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'forbidden', 'message' => 'Only Super Admin may append custom audit events.']);
        exit;
    }
}

// 1. CSV Stream Export Handler
if ($action === 'export') {
    $filters = [
        'search'         => $_GET['search'] ?? '',
        'entity_type'    => $_GET['entity_type'] ?? '',
        'action'         => $_GET['action_filter'] ?? '',
        'status'         => $_GET['status'] ?? '',
        'actor'          => $_GET['actor'] ?? '',
        'correlation_id' => $_GET['correlation_id'] ?? '',
        'date_from'      => $_GET['date_from'] ?? '',
        'date_to'        => $_GET['date_to'] ?? '',
    ];

    $csv = $auditManager->exportCsv($filters);
    if ($csv === '') {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'audit_export_unavailable', 'message' => 'Audit records could not be read from persistent storage.']);
        exit;
    }
    $filename = "audit_log_export_" . date('Ymd_His') . ".csv";

    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        header('Cache-Control: max-age=0, no-cache, must-revalidate, proxy-revalidate');
    }
    echo $csv;
    exit;
}

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

$sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? 'admin'));
$adminName = (string)($_SESSION['admin_user']['name'] ?? 'Super Admin');
$currentAdminId = (int)($_SESSION['admin_user']['id'] ?? 1);

try {
    switch ($action) {
        case 'logs':
            $filters = [
                'search'         => $_GET['search'] ?? '',
                'entity_type'    => $_GET['entity_type'] ?? '',
                'action'         => $_GET['action_filter'] ?? '',
                'status'         => $_GET['status'] ?? '',
                'actor'          => $_GET['actor'] ?? '',
                'correlation_id' => $_GET['correlation_id'] ?? '',
                'date_from'      => $_GET['date_from'] ?? '',
                'date_to'        => $_GET['date_to'] ?? '',
                'page'           => isset($_GET['page']) ? (int)$_GET['page'] : 1,
                'limit'          => isset($_GET['limit']) ? (int)$_GET['limit'] : 50,
            ];
            $result = $auditManager->getLogs($filters);
            echo json_encode([
                'success' => true,
                'data'    => $result['items'],
                'total'   => $result['total'],
                'page'    => $result['page'],
                'limit'   => $result['limit'],
                'pages'   => $result['pages'],
            ]);
            break;

        case 'detail':
            $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
            if ($id <= 0) {
                echo json_encode(['success' => false, 'message' => 'Invalid audit log ID']);
                break;
            }
            $item = $auditManager->getLogById($id);
            if (!$item) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Audit log event not found']);
                break;
            }
            echo json_encode(['success' => true, 'data' => $item]);
            break;

        case 'stats':
            $stats = $auditManager->getAuditStats();
            echo json_encode(['success' => true, 'data' => $stats]);
            break;

        case 'trace':
            $corrId = trim((string)($_GET['correlation_id'] ?? ''));
            if ($corrId === '') {
                echo json_encode(['success' => false, 'message' => 'Correlation ID required']);
                break;
            }
            $trace = $auditManager->getCorrelationTrace($corrId);
            echo json_encode(['success' => true, 'correlation_id' => $corrId, 'data' => $trace, 'count' => count($trace)]);
            break;

        case 'entity_history':
            $entityType = trim((string)($_GET['entity_type'] ?? ''));
            $entityId = trim((string)($_GET['entity_id'] ?? ''));
            if ($entityType === '' || $entityId === '') {
                echo json_encode(['success' => false, 'message' => 'Entity type and entity ID required']);
                break;
            }
            $history = $auditManager->getEntityHistory($entityType, $entityId);
            echo json_encode(['success' => true, 'entity_type' => $entityType, 'entity_id' => $entityId, 'data' => $history, 'count' => count($history)]);
            break;

        case 'log':
            // Custom audit entries can otherwise be used to forge administrative history.
            $requiredText = ['action' => 100, 'entity_type' => 50, 'entity_id' => 50];
            $optionalText = [
                'status' => 20,
                'details' => 2000,
                'correlation_id' => 64,
                'ip_address' => 45,
                'user_agent' => 255,
            ];
            $invalidLogField = null;
            foreach ($requiredText as $field => $maxLength) {
                $value = $_POST[$field] ?? null;
                if (!is_string($value) || trim($value) === '' || strlen($value) > $maxLength) {
                    $invalidLogField = $field;
                    break;
                }
            }
            if ($invalidLogField === null) {
                foreach ($optionalText as $field => $maxLength) {
                    if (!array_key_exists($field, $_POST) || $_POST[$field] === null) continue;
                    if (!is_string($_POST[$field]) || strlen($_POST[$field]) > $maxLength) {
                        $invalidLogField = $field;
                        break;
                    }
                }
            }
            if ($invalidLogField === null) {
                foreach ($requiredText as $field => $_maxLength) $_POST[$field] = trim($_POST[$field]);
                if (isset($_POST['status'])) {
                    $_POST['status'] = strtolower(trim($_POST['status']));
                    if (!in_array($_POST['status'], ['success', 'warning', 'failure'], true)) $invalidLogField = 'status';
                }
            }
            foreach (['old_values', 'new_values'] as $field) {
                if ($invalidLogField !== null || !array_key_exists($field, $_POST) || $_POST[$field] === null) continue;
                if (!is_array($_POST[$field])) $invalidLogField = $field;
            }
            if ($invalidLogField !== null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_audit_event', 'field' => $invalidLogField, 'message' => 'Custom audit fields must use bounded plain text and supported values.']);
                break;
            }

            $input = array_intersect_key($_POST, array_flip(array_merge(array_keys($requiredText), array_keys($optionalText), ['old_values', 'new_values'])));
            if (empty($input['action']) || empty($input['entity_type']) || empty($input['entity_id'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Action, entity_type, and entity_id are required fields.']);
                break;
            }

            $input['user_id'] = $currentAdminId;
            $input['user_name'] = $adminName;
            $input['actor_role'] = $sessionRole;

            $newId = $auditManager->log($input);
            echo json_encode(['success' => true, 'message' => 'Event recorded in audit ledger.', 'log_id' => $newId]);
            break;

        case 'purge':
            // Super admin check
            if ($sessionRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Access Denied: Only Super Administrators may execute audit retention purges.']);
                break;
            }

            $input = $_POST;
            $rawRetentionDays = $input['retention_days'] ?? 90;
            if (is_int($rawRetentionDays)) {
                $retentionDays = $rawRetentionDays;
            } elseif (is_string($rawRetentionDays) && preg_match('/^[0-9]{1,5}$/D', $rawRetentionDays)) {
                $retentionDays = (int)$rawRetentionDays;
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_retention_days', 'field' => 'retention_days', 'message' => 'Retention days must be a whole number from 7 to 3,650.']);
                break;
            }
            if ($retentionDays < 7 || $retentionDays > 3650) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_retention_days', 'field' => 'retention_days', 'message' => 'Retention days must be a whole number from 7 to 3,650.']);
                break;
            }

            try {
                $purged = $auditManager->purgeOldLogs($retentionDays, $adminName);
                echo json_encode([
                    'success' => true,
                    'message' => "Purged {$purged} audit records older than {$retentionDays} days.",
                    'deleted_count' => $purged,
                ]);
            } catch (\InvalidArgumentException $e) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $e->getMessage()]);
            }
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => "Unsupported audit API action '{$action}'."]);
            break;
    }
} catch (\Throwable $e) {
    error_log('Audit API request failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'server_error',
        'message' => 'The audit request could not be completed.',
    ]);
}
