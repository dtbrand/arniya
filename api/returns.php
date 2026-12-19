<?php
require_once __DIR__ . '/cors.php';
cors_json();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Auth;
use DTBrand\Database;

Auth::initSession();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: POST, OPTIONS');
    echo json_encode(['success' => false, 'message' => 'Only POST return actions are supported.']);
    exit;
}

$rawBody = file_get_contents('php://input') ?: '';
$payload = json_decode($rawBody, true);
if (!is_array($payload)) $payload = $_POST;
$rawAction = $payload['action'] ?? '';
$action = is_string($rawAction) ? strtolower(trim($rawAction)) : '';
$db = Database::getConnection();

if ($action === 'create') {
    $customer = Auth::getCurrentUser();
    $customerId = (int)($customer['id'] ?? 0);
    if ($customerId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'unauthorized', 'message' => 'Sign in to request a return.']);
        exit;
    }
    $activeCustomer = dt_api_get_active_customer($customer);
    if ($activeCustomer === null) {
        Auth::logout();
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'account_inactive', 'message' => 'An active account is required to request a return.']);
        exit;
    }
    $customer = $activeCustomer;
    dt_api_require_csrf($payload['csrf_token'] ?? null, $payload);
    if (!$db || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Return service is unavailable.']);
        exit;
    }

    $rawOrderNumber = $payload['order_number'] ?? '';
    $rawReturnType = $payload['return_type'] ?? 'refund';
    $rawReason = $payload['reason'] ?? '';
    $rawDetails = $payload['reason_details'] ?? '';
    if (!is_string($rawOrderNumber) || !is_string($rawReturnType) || !is_string($rawReason) || !is_string($rawDetails)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Return request fields must be plain text.']);
        exit;
    }
    $orderNumber = trim($rawOrderNumber);
    $returnType = strtolower(trim($rawReturnType));
    $reason = strtolower(trim($rawReason));
    $details = trim($rawDetails);
    $detailsLength = function_exists('mb_strlen') ? mb_strlen($details, 'UTF-8') : strlen($details);
    $orderNumberLength = function_exists('mb_strlen') ? mb_strlen($orderNumber, 'UTF-8') : strlen($orderNumber);
    $allowedTypes = ['refund', 'replacement', 'store_credit'];
    $allowedReasons = ['fabric_defect', 'size_misfit', 'color_variation', 'wrong_item', 'damaged_in_transit'];
    if ($orderNumber === '' || $orderNumberLength > 60
        || !in_array($returnType, $allowedTypes, true)
        || !in_array($reason, $allowedReasons, true)
        || $detailsLength < 5 || $detailsLength > 1500) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Choose a valid return type and reason, and add details under 1,500 characters.']);
        exit;
    }

    $ownsTransaction = false;
    try {
        // Initialize the audit writer before opening the order transaction. Its
        // self-healing table setup may run DDL on MySQL, which implicitly commits.
        $auditLogger = \DTBrand\AuditManager::getInstance();
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $ownsTransaction = true;
        }
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $orderStmt = $db->prepare("SELECT * FROM orders WHERE order_number = ? AND customer_id = ? LIMIT 1{$lock}");
        $orderStmt->execute([$orderNumber, $customerId]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'A return request is available only for your delivered order.']);
            exit;
        }
        $fulfillment = strtolower(trim((string)($order['fulfillment_status'] ?? '')));
        $orderStatus = strtolower(trim((string)($order['order_status'] ?? '')));
        $isCancelled = in_array('cancelled', [$fulfillment, $orderStatus], true);
        if ($fulfillment === '') $fulfillment = $orderStatus;
        if ($fulfillment === 'new') $fulfillment = 'pending';
        if ($isCancelled || $fulfillment !== 'delivered') {
            if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'A return request is available only for your delivered order.']);
            exit;
        }

        // A return row represents the whole order (individual lines are not
        // selectable yet), so resolved refunds/replacements must also block a
        // second claim. Rejected requests may be resubmitted after review.
        $activeStmt = $db->prepare("SELECT id FROM order_returns WHERE order_number = ? AND COALESCE(status, 'requested') <> 'rejected' LIMIT 1");
        $activeStmt->execute([$orderNumber]);
        if ($activeStmt->fetchColumn()) {
            if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'A return request is already open for this order.']);
            exit;
        }

        // Persist the actual order quantity. If line items cannot be read, do
        // not create a return case with a fabricated one-item count.
        $countStmt = $db->prepare('SELECT COALESCE(SUM(quantity), 0) FROM order_items WHERE order_id = ?');
        $countStmt->execute([(int)$order['id']]);
        $itemsCount = (int)$countStmt->fetchColumn();
        if ($itemsCount <= 0) {
            if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'This order has no returnable line items recorded. Please contact support.']);
            exit;
        }
        $returnNumber = 'RET-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
        $insert = $db->prepare("INSERT INTO order_returns (return_number, order_id, order_number, customer_id, customer_name, customer_phone, return_type, reason, reason_details, status, items_count, refund_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'requested', ?, 0)");
        $insert->execute([
            $returnNumber, (int)$order['id'], (string)$order['order_number'], $customerId,
            (string)($customer['name'] ?? $order['customer_name'] ?? 'Customer'),
            (string)($customer['phone'] ?? $order['customer_phone'] ?? ''),
            $returnType, $reason, $details, $itemsCount
        ]);
        $auditLogger->log([
            'action' => 'return_requested',
            'entity_type' => 'order_return',
            'entity_id' => $returnNumber,
            'old_values' => null,
            'new_values' => ['status' => 'requested', 'return_type' => $returnType, 'reason' => $reason],
            'status' => 'success',
            'details' => 'Customer submitted a return request for a delivered order.',
            'require_persistent' => true
        ]);
        if ($ownsTransaction && $db->inTransaction()) $db->commit();
        http_response_code(201);
        echo json_encode(['success' => true, 'return_number' => $returnNumber, 'status' => 'requested', 'message' => 'Return request submitted for review. No refund or replacement has been approved yet.']);
        exit;
    } catch (Throwable $e) {
        if ($ownsTransaction && $db->inTransaction()) {
            try { $db->rollBack(); } catch (Throwable $rollbackError) {}
        }
        error_log('Customer return request failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Return request could not be submitted.']);
        exit;
    }
}

$actionMap = [
    'approve' => ['to' => 'approved', 'from' => ['requested']],
    'reject' => ['to' => 'rejected', 'from' => ['requested', 'inspected']],
    'schedule_pickup' => ['to' => 'pickup_scheduled', 'from' => ['approved']],
    'mark_received' => ['to' => 'received', 'from' => ['pickup_scheduled']],
    'mark_inspected' => ['to' => 'inspected', 'from' => ['received']]
];
if (!isset($actionMap[$action])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unsupported return action.']);
    exit;
}

$adminIntent = [
    'approve' => 'approve return request',
    'reject' => 'reject return request',
    'schedule_pickup' => 'record external return pickup reference',
    'mark_received' => 'record return receipt',
    'mark_inspected' => 'complete return inspection'
][$action];
dt_api_require_admin($adminIntent);
dt_api_require_csrf($payload['csrf_token'] ?? null, $payload);

$rawAdminFields = [
    $payload['return_id'] ?? '', $payload['reason'] ?? '', $payload['remarks'] ?? '',
    $payload['courier_partner'] ?? '', $payload['awb_number'] ?? ''
];
foreach ($rawAdminFields as $rawField) {
    if (!is_string($rawField)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Return action fields must be plain text.']);
        exit;
    }
}
[$returnId, $reason, $remarks, $carrier, $rawAwb] = $rawAdminFields;
$returnId = trim($returnId);
$reason = trim($reason);
$remarks = trim($remarks);
$carrier = trim($carrier);
$awb = strtoupper(trim($rawAwb));
if ($returnId === '' || strlen($returnId) > 50 || strlen($reason) > 500 || strlen($remarks) > 2000
    || ($action === 'reject' && $reason === '')
    || ($action === 'reject' && strlen($remarks) < 5)
    || ($action === 'schedule_pickup' && ($carrier === '' || strlen($carrier) > 50 || $awb === '' || strlen($awb) > 50))
    || ($action === 'mark_inspected' && strlen($remarks) < 5)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Check the return ID, action reason, pickup details, and inspection notes.']);
    exit;
}

if (!$db || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Return database is unavailable.']);
    exit;
}

$ownsTransaction = false;
try {
    // Run schema self-healing before the return mutation transaction because
    // MySQL DDL can commit an open transaction implicitly.
    $auditLogger = \DTBrand\AuditManager::getInstance();
    if (!$db->inTransaction()) {
        $db->beginTransaction();
        $ownsTransaction = true;
    }
    $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $lookup = $db->prepare('SELECT id, return_number, status, admin_notes FROM order_returns WHERE return_number = ? LIMIT 1' . $lock);
    $lookup->execute([$returnId]);
    $record = $lookup->fetch(PDO::FETCH_ASSOC);
    if (!$record) {
        if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Return request was not found.']);
        exit;
    }
    $allowedFrom = $actionMap[$action]['from'];
    if (!in_array(strtolower((string)$record['status']), $allowedFrom, true)) {
        if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'This return case cannot move to that status from its current state.']);
        exit;
    }

    $noteParts = [];
    if ($action === 'reject') $noteParts[] = 'Rejected: ' . $reason;
    if ($action === 'schedule_pickup') $noteParts[] = 'Reverse pickup reference recorded; carrier booking is external: ' . $carrier . ' / ' . $awb;
    if ($action === 'mark_received') $noteParts[] = 'Return parcel received at depot.';
    if ($action === 'mark_inspected') $noteParts[] = 'Inspection: ' . $remarks;
    if ($remarks !== '') $noteParts[] = $remarks;
    $noteParts[] = 'Updated by admin #' . (int)($_SESSION['admin_user']['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
    $noteText = implode(' | ', $noteParts);
    $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
    $appendNotes = $driver === 'sqlite'
        ? "CASE WHEN COALESCE(admin_notes, '') = '' THEN ? ELSE admin_notes || ' | ' || ? END"
        : "CASE WHEN COALESCE(admin_notes, '') = '' THEN ? ELSE CONCAT(admin_notes, ' | ', ?) END";
    $setSql = "status = ?, admin_notes = {$appendNotes}, updated_at = CURRENT_TIMESTAMP";
    $updateParams = [$actionMap[$action]['to'], $noteText, $noteText];
    if ($action === 'schedule_pickup') {
        $setSql .= ', courier_partner = ?, awb_number = ?';
        $updateParams[] = $carrier;
        $updateParams[] = $awb;
    }
    if ($action === 'reject') {
        $setSql .= ', customer_message = ?';
        $updateParams[] = $reason . ': ' . $remarks;
    }
    $fromPlaceholders = implode(',', array_fill(0, count($allowedFrom), '?'));
    $updateParams[] = (int)$record['id'];
    array_push($updateParams, ...$allowedFrom);
    $update = $db->prepare("UPDATE order_returns SET {$setSql} WHERE id = ? AND status IN ({$fromPlaceholders})");
    $update->execute($updateParams);
    if ($update->rowCount() !== 1) throw new RuntimeException('Return request changed before the action was saved.');
    $auditLogger->log([
        'action' => 'return_' . $action,
        'entity_type' => 'order_return',
        'entity_id' => (string)$record['return_number'],
        'old_values' => ['status' => (string)$record['status']],
        'new_values' => ['status' => $actionMap[$action]['to']],
        'status' => 'success',
        'details' => 'Admin advanced an RMA lifecycle step.',
        'require_persistent' => true
    ]);
    if ($ownsTransaction && $db->inTransaction()) $db->commit();

    echo json_encode([
        'success' => true,
        'return_id' => (string)$record['return_number'],
        'status' => $actionMap[$action]['to'],
        'message' => [
            'approve' => 'Return request approved.', 'reject' => 'Return request rejected.',
            'schedule_pickup' => 'Reverse pickup details recorded. Carrier booking is not performed by this API.', 'mark_received' => 'Return receipt saved.',
            'mark_inspected' => 'Inspection result saved. Refund or replacement has not been issued.'
        ][$action]
    ]);
} catch (Throwable $e) {
    if ($ownsTransaction && $db->inTransaction()) {
        try { $db->rollBack(); } catch (Throwable $rollbackError) {}
    }
    error_log('Return request mutation failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Return request action could not be saved.']);
}
