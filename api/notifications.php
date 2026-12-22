<?php
/**
 * api/notifications.php — Multi-Channel Notification Engine REST API
 * Section 31 (Notification Admin)
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    if (!headers_sent()) {
        http_response_code(200);
    }
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/NotificationManager.php';
require_once __DIR__ . '/_guard.php';

$rawInput = file_get_contents('php://input');
$jsonData = json_decode($rawInput, true);
if (is_array($jsonData)) {
    $_POST = array_merge($_POST, $jsonData);
}
$data = is_array($jsonData) ? $jsonData : $_POST;
$rawAction = $data['action'] ?? ($_GET['action'] ?? '');
if (!is_string($rawAction) || strlen($rawAction) > 60) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
    exit;
}
$action = trim($rawAction);
$validationData = array_merge($_GET, $data);
foreach (['id', 'log_id', 'order_id', 'user_id', 'customer_id'] as $field) {
    if (!array_key_exists($field, $validationData)) continue;
    $value = $validationData[$field];
    if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => $field, 'message' => 'Notification record and customer IDs must be non-negative integers.']);
        exit;
    }
}
foreach ([
    'csrf_token' => 500, '_csrf' => 500, 'channel' => 30, 'category' => 50, 'search' => 200,
    'status' => 30, 'recipient' => 200, 'template_key' => 80, 'content' => 65535,
    'subject' => 255, 'recipient_name' => 150, 'provider' => 40, 'provider_key' => 80,
    'title' => 150, 'meta_template_id' => 100, 'dlt_template_id' => 100,
    'message' => 10000, 'type' => 40, 'link' => 1000,
] as $field => $maxLength) {
    if (array_key_exists($field, $validationData) && (!is_string($validationData[$field]) || strlen($validationData[$field]) > $maxLength)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Notification field must be bounded plain text.']);
        exit;
    }
}
foreach (['limit', 'offset'] as $field) {
    if ($field === 'limit' && !in_array($action, ['logs', 'failed'], true)) continue;
    if ($field === 'offset' && !in_array($action, ['logs', 'failed'], true)) continue;
    if (!array_key_exists($field, $validationData)) continue;
    $value = $validationData[$field];
    if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_pagination', 'field' => $field, 'message' => 'Notification pagination fields must be non-negative integers.']);
        exit;
    }
}
if (array_key_exists('log_ids', $validationData)) {
    $rawLogIds = $validationData['log_ids'];
    if (is_string($rawLogIds) && strlen($rawLogIds) <= 5000) {
        $decodedLogIds = json_decode($rawLogIds, true);
        if (is_array($decodedLogIds)) $rawLogIds = $decodedLogIds;
    }
    if (!is_array($rawLogIds) || count($rawLogIds) > 100) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_log_ids', 'message' => 'Batch retry requires at most 100 notification log IDs.']);
        exit;
    }
    foreach ($rawLogIds as $logId) {
        if (!(is_int($logId) && $logId > 0) && !(is_string($logId) && preg_match('/^[1-9][0-9]{0,9}$/D', $logId))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_log_ids', 'message' => 'Batch retry log IDs must be positive integers.']);
            exit;
        }
    }
    $data['log_ids'] = $rawLogIds;
}
$normalizedMethod = strtoupper((string)$method);
$notificationLimit = 20;
$notificationUnreadOnly = false;
if ($normalizedMethod === 'GET' && $action === '') {
    if (array_key_exists('limit', $_GET)) {
        $rawLimit = $_GET['limit'];
        if (!(is_int($rawLimit) && $rawLimit >= 0) && !(is_string($rawLimit) && preg_match('/^[0-9]{1,10}$/D', $rawLimit))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_limit', 'message' => 'Notification limit must be a non-negative integer.']);
            exit;
        }
        $notificationLimit = max(0, min(100, (int)$rawLimit));
    }
    if (array_key_exists('unread_only', $_GET)) {
        $rawUnreadOnly = $_GET['unread_only'];
        if (!in_array($rawUnreadOnly, ['0', '1', 'true', 'false'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_unread_filter', 'message' => 'Unread filter must be true or false.']);
            exit;
        }
        $notificationUnreadOnly = in_array($rawUnreadOnly, ['1', 'true'], true);
    }
}
$mutatingActions = ['save_template', 'delete_template', 'send_test', 'dispatch', 'retry', 'batch_retry', 'test_provider', 'mark_read', 'create', 'delete'];
if ($normalizedMethod !== 'POST' && in_array($action, $mutatingActions, true)) {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'This notification action requires POST.']);
    exit;
}

if (in_array($action, ['stats', 'templates', 'logs', 'failed', 'providers'], true)) {
    dt_api_require_admin('view notifications');
} elseif (in_array($action, ['delete_template', 'delete'], true)) {
    dt_api_require_admin('delete notification records');
} elseif ($action === 'create') {
    dt_api_require_admin('create notifications');
} elseif ($action === 'save_template') {
    // saveTemplate is an upsert by template key; existing templates may not
    // include a numeric ID in the editor payload, so retain the module edit grant.
    dt_api_require_admin('edit notification templates');
} else {
    dt_api_require_admin('manage notifications');
}

if (!in_array($normalizedMethod, ['GET', 'HEAD'], true)) {
    dt_api_require_csrf();
}

use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\NotificationManager;

try {
    $pdo = Database::getConnection();
    $notificationOwnerId = (int)(
        $_SESSION['admin_user']['id']
        ?? ($_SESSION['admin_user_id'] ?? ($_SESSION['admin_id'] ?? ($_SESSION['admin']['id'] ?? 0)))
    );

    $data = !empty($jsonData) ? $jsonData : $_POST;
    $action = $data['action'] ?? ($_GET['action'] ?? '');

    // ─────────────────────────────────────────────────────────────
    // 1. SECTION 31 NOTIFICATION MANAGER ADMIN ACTIONS
    // ─────────────────────────────────────────────────────────────

    // AGGREGATE STATS
    if ($action === 'stats') {
        $stats = NotificationManager::getNotificationStats();
        echo json_encode(['success' => true, 'demo' => Database::isDemoMode(), 'data_status' => $stats['data_status'] ?? 'unavailable', 'stats' => $stats]);
        exit;
    }

    // LIST TEMPLATES
    if ($action === 'templates') {
        $filters = [
            'channel' => $data['channel'] ?? ($_GET['channel'] ?? 'all'),
            'category' => $data['category'] ?? ($_GET['category'] ?? 'all'),
            'search' => $data['search'] ?? ($_GET['search'] ?? ''),
        ];
        $templates = NotificationManager::getTemplates($filters);
        echo json_encode(['success' => true, 'demo' => Database::isDemoMode(), 'data_status' => NotificationManager::getLastTemplatesDataStatus(), 'templates' => $templates]);
        exit;
    }

    // SAVE / UPDATE TEMPLATE
    if ($action === 'save_template') {
        if (Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Persistent database storage is required to change templates.']);
            exit;
        }
        $saved = NotificationManager::saveTemplate($data);
        if ($saved) {
            echo json_encode(['success' => true, 'message' => 'Template saved successfully']);
        } else {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Template data is invalid or exceeds supported limits']);
        }
        exit;
    }

    // DELETE TEMPLATE
    if ($action === 'delete_template') {
        if (Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Persistent database storage is required to change templates.']);
            exit;
        }
        $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
        $deleted = NotificationManager::deleteTemplate($id);
        echo json_encode(['success' => $deleted, 'message' => $deleted ? 'Template deleted' : 'Failed to delete template']);
        exit;
    }

    // SEND NOTIFICATION / TEST DISPATCH
    if ($action === 'send_test' || $action === 'dispatch') {
        $channel = trim((string)($data['channel'] ?? 'whatsapp'));
        $recipient = trim((string)($data['recipient'] ?? ''));
        $templateKey = trim((string)($data['template_key'] ?? ($data['content'] ?? '')));
        $variables = is_array($data['variables'] ?? null) ? $data['variables'] : (json_decode($data['variables'] ?? '[]', true) ?: []);
        $options = [
            'subject' => $data['subject'] ?? null,
            'recipient_name' => $data['recipient_name'] ?? null,
            'order_id' => !empty($data['order_id']) ? (int)$data['order_id'] : null,
            'provider' => $data['provider'] ?? null,
            'simulate_fail' => !empty($data['simulate_fail'])
        ];

        if (empty($recipient) || empty($templateKey)) {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Recipient and template/content are required']);
            exit;
        }

        $result = NotificationManager::sendNotification($channel, $recipient, $templateKey, $variables, $options);
        if (($result['status'] ?? '') === 'unavailable') http_response_code(503);
        echo json_encode($result);
        exit;
    }

    // SINGLE MESSAGE RETRY
    if ($action === 'retry') {
        $logId = (int)($data['log_id'] ?? ($_GET['log_id'] ?? 0));
        $result = NotificationManager::retryMessage($logId);
        if (($result['status'] ?? '') === 'unavailable') http_response_code(503);
        echo json_encode($result);
        exit;
    }

    // BATCH MESSAGE RETRY
    if ($action === 'batch_retry') {
        $logIds = is_array($data['log_ids'] ?? null) ? $data['log_ids'] : (json_decode($data['log_ids'] ?? '[]', true) ?: []);
        $result = NotificationManager::batchRetry($logIds);
        if (($result['success'] ?? false) === false && str_contains((string)($result['message'] ?? ''), 'not implemented')) http_response_code(503);
        echo json_encode($result);
        exit;
    }

    // DELIVERY LOGS
    if ($action === 'logs') {
        $filters = [
            'channel' => $data['channel'] ?? ($_GET['channel'] ?? 'all'),
            'status' => $data['status'] ?? ($_GET['status'] ?? 'all'),
            'recipient' => $data['recipient'] ?? ($_GET['recipient'] ?? ''),
            'search' => $data['search'] ?? ($_GET['search'] ?? ''),
            'limit' => (int)($data['limit'] ?? ($_GET['limit'] ?? 50)),
            'offset' => (int)($data['offset'] ?? ($_GET['offset'] ?? 0)),
        ];
        $logs = NotificationManager::getLogs($filters);
        echo json_encode(['success' => true, 'demo' => Database::isDemoMode(), 'data_status' => NotificationManager::getLastLogsDataStatus(), 'logs' => $logs]);
        exit;
    }

    // FAILED MESSAGES (DEAD-LETTER QUEUE)
    if ($action === 'failed') {
        $failedLimit = max(1, min(200, (int)($data['limit'] ?? ($_GET['limit'] ?? 50))));
        $failedOffset = max(0, (int)($data['offset'] ?? ($_GET['offset'] ?? 0)));
        $filters = [
            'channel' => $data['channel'] ?? ($_GET['channel'] ?? 'all'),
            'search' => $data['search'] ?? ($_GET['search'] ?? ''),
            'limit' => $failedLimit,
            'offset' => $failedOffset,
        ];
        $failed = NotificationManager::getFailedMessages($filters);
        $listStatus = NotificationManager::getLastLogsDataStatus();
        $totalCount = NotificationManager::getFailedMessageCount($filters);
        $countStatus = NotificationManager::getLastLogsDataStatus();
        $dataStatus = in_array($listStatus, ['unavailable', 'query_error'], true)
            ? $listStatus
            : (in_array($countStatus, ['unavailable', 'query_error'], true) ? $countStatus : $listStatus);
        echo json_encode([
            'success' => true,
            'demo' => Database::isDemoMode(),
            'data_status' => $dataStatus,
            'failed_messages' => $failed,
            'total_count' => $totalCount,
            'offset' => $filters['offset'],
            'limit' => $filters['limit'],
            'has_more' => $totalCount === null ? null : $filters['offset'] + count($failed) < $totalCount,
        ]);
        exit;
    }

    // PROVIDERS (MANDATORY SECRET MASKING)
    if ($action === 'providers') {
        $providers = NotificationManager::getProviders();
        echo json_encode(['success' => true, 'demo' => Database::isDemoMode(), 'data_status' => NotificationManager::getLastProvidersDataStatus(), 'providers' => $providers]);
        exit;
    }

    // TEST PROVIDER CONNECTIVITY
    if ($action === 'test_provider') {
        $providerKey = trim((string)($data['provider_key'] ?? ($_GET['provider_key'] ?? '')));
        if (empty($providerKey)) {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Provider key required']);
            exit;
        }
        $result = NotificationManager::testProvider($providerKey);
        if (($result['status'] ?? '') === 'unavailable') http_response_code(503);
        if (!empty($result['demo'])) $result['message'] = 'Demo response only. No provider connectivity was checked.';
        echo json_encode($result);
        exit;
    }

    // ─────────────────────────────────────────────────────────────
    // 2. EXISTING USER NOTIFICATION ACTIONS (BELL & IN-APP)
    // ─────────────────────────────────────────────────────────────

    // MARK IN-APP NOTIFICATION AS READ
    if ($action === 'mark_read') {
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Persistent database storage is required to change notifications.']);
            exit;
        }
        $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => 'id', 'message' => 'A positive notification ID is required.']);
            exit;
        }
        if ($notificationOwnerId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'unauthorized', 'message' => 'A persisted admin identity is required to change notifications.']);
            exit;
        }
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ? AND customer_id IS NULL');
        $updated = $stmt->execute([$id, $notificationOwnerId]) && $stmt->rowCount() === 1;
        if (!$updated) {
            $check = $pdo->prepare('SELECT id FROM notifications WHERE id = ? AND user_id = ? AND customer_id IS NULL LIMIT 1');
            $check->execute([$id, $notificationOwnerId]);
            if ($check->fetchColumn() === false) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'not_found', 'message' => 'Notification record not found.']);
                exit;
            }
        }
        echo json_encode(['success' => true, 'message' => 'Notification marked as read']);
        exit;
    }

    // CREATE IN-APP NOTIFICATION
    if ($action === 'create') {
        $title = trim((string)($data['title'] ?? ''));
        $message = trim((string)($data['message'] ?? ''));
        $type = trim((string)($data['type'] ?? 'info'));
        $link = trim((string)($data['link'] ?? ''));
        $userId = !empty($data['user_id']) ? (int)$data['user_id'] : null;
        $customerId = !empty($data['customer_id']) ? (int)$data['customer_id'] : null;

        if (empty($title) || empty($message)) {
            if (!headers_sent()) http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Title and message are required']);
            exit;
        }

        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Persistent database storage is required to create notifications.']);
            exit;
        }

        $notifId = 0;
        if ($pdo !== null && !Database::isMockMode()) {
            $stmt = $pdo->prepare("
                INSERT INTO notifications (user_id, customer_id, type, title, message, link, is_read, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 0, NOW())
            ");
            $stmt->execute([$userId, $customerId, $type, $title, $message, $link]);
            $notifId = (int)$pdo->lastInsertId();
        }

        echo json_encode([
            'success' => true,
            'notification_id' => $notifId,
            'message' => 'Notification created successfully'
        ]);
        exit;
    }

    // DELETE IN-APP NOTIFICATION
    if ($action === 'delete') {
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Persistent database storage is required to delete notifications.']);
            exit;
        }
        $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_id', 'message' => 'A positive notification ID is required.']);
            exit;
        }
        $stmt = $pdo->prepare("DELETE FROM notifications WHERE id = ?");
        $deleted = $stmt->execute([$id]) && $stmt->rowCount() > 0;
        if (!$deleted) http_response_code(404);
        echo json_encode(['success' => $deleted, 'message' => $deleted ? 'Notification deleted' : 'Notification record not found']);
        exit;
    }

    // ─────────────────────────────────────────────────────────────
    // 3. DEFAULT GET FEED (BELL / HEADER POLLING)
    // ─────────────────────────────────────────────────────────────
    $limit = $notificationLimit;
    $unreadOnly = $notificationUnreadOnly;

    $notifications = [];
    $unreadCount = 0;

    if ($pdo !== null && !Database::isMockMode()) {
        if ($notificationOwnerId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'unauthorized', 'message' => 'A persisted admin identity is required to view notifications.']);
            exit;
        }
        $whereSql = $unreadOnly ? ' AND is_read = 0' : '';
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? AND customer_id IS NULL{$whereSql} ORDER BY id DESC LIMIT ?");
        $stmt->bindValue(1, $notificationOwnerId, \PDO::PARAM_INT);
        $stmt->bindValue(2, $limit, \PDO::PARAM_INT);
        $stmt->execute();
        $notifications = $stmt->fetchAll() ?: [];

        $countStmt = $pdo->prepare('SELECT COUNT(*) as unread FROM notifications WHERE user_id = ? AND customer_id IS NULL AND is_read = 0');
        $countStmt->execute([$notificationOwnerId]);
        $cntRow = $countStmt->fetch();
        $unreadCount = (int)($cntRow['unread'] ?? 0);
    } else {
        $notifications = [];
        $unreadCount = 0;
    }

    echo json_encode([
        'success' => true,
        'demo' => Database::isDemoMode(),
        'data_status' => Database::getConnectionStatus(),
        'unread_count' => $unreadCount,
        'notifications' => $notifications
    ], JSON_PRETTY_PRINT);
    exit;

} catch (\Throwable $e) {
    dt_api_error_response($e, 500, 'notifications_api');
}
