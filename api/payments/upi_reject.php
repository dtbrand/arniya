<?php
/** Reject customer-submitted UPI evidence and cancel its unpaid order. */

header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';
require_once __DIR__ . '/../../src/OrderManager.php';
require_once __DIR__ . '/../../src/AuditManager.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\AuditManager;
use DTBrand\Database;
use DTBrand\OrderManager;
use DTBrand\PaymentManager;

dt_api_require_admin('reject a pending UPI payment and cancel its order', 'payments');

$rawInput = file_get_contents('php://input');
$jsonData = is_string($rawInput) ? json_decode($rawInput, true) : null;
$jsonData = is_array($jsonData) ? $jsonData : [];
$data = array_merge($_POST, $jsonData);
dt_api_require_csrf($data['csrf_token'] ?? null, $data);

$transactionIdValue = $data['transaction_id'] ?? null;
$orderNumberValue = $data['order_number'] ?? null;
$utrValue = $data['utr_reference'] ?? null;
$reasonValue = $data['reason'] ?? null;
if ((!is_int($transactionIdValue) && !(is_string($transactionIdValue) && preg_match('/^[1-9][0-9]{0,9}$/D', $transactionIdValue)))
    || (!is_string($orderNumberValue) && !is_int($orderNumberValue))
    || !is_string($utrValue)
    || !is_string($reasonValue)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Transaction, order, UTR, and rejection reason must be valid text values.']);
    exit;
}
$transactionId = (int)$transactionIdValue;
$orderNumber = trim((string)$orderNumberValue);
$utrReference = trim($utrValue);
$reason = trim($reasonValue);
if ($transactionId <= 0 || $transactionId > 2147483647
    || $orderNumber === '' || strlen($orderNumber) > 50 || !preg_match('/^[A-Za-z0-9_-]+$/D', $orderNumber)
    || $utrReference === '' || strlen($utrReference) > 100 || preg_match('/[\x00-\x1F\x7F]/', $utrReference)
    || strlen($reason) < 4 || strlen($reason) > 300 || preg_match('/[\x00-\x1F\x7F]/', $reason)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Enter a valid order, saved UTR up to 100 characters, and a rejection reason between 4 and 300 characters.']);
    exit;
}

$db = Database::getConnection();
if ($db === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Payment storage is unavailable; the UTR was not rejected.']);
    exit;
}

$orderPaymentStatus = 'unknown';
try {
    // AuditManager can create schema objects, so initialize it before the
    // business transaction. A rejection must never proceed without durable audit.
    $auditLogger = AuditManager::getInstance();
    if (!$auditLogger->isAvailable()) throw new RuntimeException('Persistent UPI audit storage is unavailable.');
} catch (Throwable $auditSetupError) {
    error_log('UPI rejection audit initialization failed: ' . $auditSetupError->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Payment audit storage is unavailable; the UTR was not rejected.']);
    exit;
}

$adminSession = is_array($_SESSION['admin_user'] ?? null)
    ? $_SESSION['admin_user']
    : (is_array($_SESSION['admin'] ?? null) ? $_SESSION['admin'] : []);
$adminId = (int)($adminSession['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
$adminName = trim((string)($adminSession['name'] ?? $adminSession['email'] ?? $adminSession['username'] ?? $_SESSION['admin_user_name'] ?? 'admin'));
$adminName = $adminName !== '' ? $adminName : 'admin';
$adminRole = trim((string)($adminSession['role'] ?? $_SESSION['admin_role'] ?? 'admin')) ?: 'admin';
$writeAudit = static function (string $action, string $status, string $details, array $oldValues, array $newValues) use ($auditLogger, $adminId, $adminName, $adminRole, $transactionId): void {
    $auditId = $auditLogger->log([
        'action' => $action,
        'entity_type' => 'payment',
        'entity_id' => (string)$transactionId,
        'user_id' => $adminId > 0 ? $adminId : null,
        'user_name' => $adminName,
        'actor_role' => $adminRole,
        'old_values' => $oldValues,
        'new_values' => $newValues,
        'status' => $status,
        'details' => $details,
        'require_persistent' => true,
    ]);
    if ($auditId <= 0) throw new RuntimeException('Required UPI rejection audit was not persisted.');
};

try {
    $db->beginTransaction();
    $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $orderStmt = $db->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1' . $lock);
    $orderStmt->execute([$orderNumber]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) {
        $db->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'The saved order was not found.']);
        exit;
    }
    $orderPaymentStatus = strtolower(trim((string)($order['payment_status'] ?? '')));
    if (!in_array(strtolower(trim((string)($order['payment_method'] ?? ''))), ['direct_upi', 'upi'], true)
        || !in_array($orderPaymentStatus, ['pending', 'unpaid'], true)
        || PaymentManager::isCancelledOrderRow($order)) {
        $db->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Only an active unpaid Direct UPI order can have submitted UTR evidence rejected here.']);
        exit;
    }

    $transactionStmt = $db->prepare('SELECT * FROM payment_transactions WHERE id = ? AND order_number = ? LIMIT 1' . $lock);
    $transactionStmt->execute([$transactionId, $orderNumber]);
    $transaction = $transactionStmt->fetch(PDO::FETCH_ASSOC);
    $transactionStatus = strtolower(trim((string)($transaction['status'] ?? '')));
    if (!$transaction
        || strtolower(trim((string)($transaction['gateway'] ?? ''))) !== 'direct_upi'
        || !in_array($transactionStatus, ['pending', 'authorized'], true)
        || strtoupper(trim((string)($transaction['currency'] ?? ''))) !== 'INR'
        || !hash_equals(trim((string)($transaction['utr_reference'] ?? '')), $utrReference)) {
        $db->rollBack();
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'The selected pending UPI row no longer matches this order and UTR. Refresh the review queue.']);
        exit;
    }

    $rejectStmt = $db->prepare("UPDATE payment_transactions SET status = 'failed' WHERE id = ? AND order_number = ? AND LOWER(status) IN ('pending', 'authorized') AND utr_reference = ?");
    $rejectStmt->execute([$transactionId, $orderNumber, $utrReference]);
    if ($rejectStmt->rowCount() !== 1) throw new RuntimeException('The selected UPI evidence changed before rejection.');

    if (!OrderManager::updateStatus(
        $orderNumber,
        'cancelled',
        null,
        null,
        'Admin/' . $adminName,
        'Rejected submitted UTR: ' . $reason
    )) {
        throw new RuntimeException('The unpaid order could not be safely cancelled and its stock reservation released.');
    }

    $finalOrderStmt = $db->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
    $finalOrderStmt->execute([$orderNumber]);
    $finalOrder = $finalOrderStmt->fetch(PDO::FETCH_ASSOC);
    $finalTransactionStmt = $db->prepare('SELECT status, utr_reference FROM payment_transactions WHERE id = ? AND order_number = ? LIMIT 1');
    $finalTransactionStmt->execute([$transactionId, $orderNumber]);
    $finalTransaction = $finalTransactionStmt->fetch(PDO::FETCH_ASSOC);
    if (!$finalOrder || !PaymentManager::isCancelledOrderRow($finalOrder)
        || strtolower(trim((string)($finalOrder['payment_status'] ?? ''))) !== $orderPaymentStatus
        || strtolower(trim((string)($finalTransaction['status'] ?? ''))) !== 'failed'
        || !hash_equals(trim((string)($finalTransaction['utr_reference'] ?? '')), $utrReference)) {
        throw new RuntimeException('Rejected UTR, cancelled order, and released reservation could not be confirmed.');
    }

    $writeAudit(
        'upi_payment_evidence_rejected_order_cancelled',
        'success',
        'Admin rejected submitted UPI evidence and cancelled the unpaid order with inventory release in the same transaction.',
        ['transaction_status' => $transactionStatus, 'payment_status' => $orderPaymentStatus, 'utr_reference' => $utrReference],
        ['transaction_status' => 'failed', 'order_status' => 'cancelled', 'reason' => $reason, 'stock_decremented' => (int)($finalOrder['stock_decremented'] ?? 0)]
    );
    $db->commit();
    echo json_encode([
        'success' => true,
        'transaction_id' => $transactionId,
        'order_number' => $orderNumber,
        'order_cancelled' => true,
        'message' => 'The submitted UTR was rejected, the unpaid order was cancelled, and its inventory release was audited.',
    ]);
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        try { $db->rollBack(); } catch (Throwable $rollbackError) {
            error_log('UPI rejection rollback failed: ' . $rollbackError->getMessage());
        }
    }
    error_log('UPI evidence rejection failed: ' . $error->getMessage());
    try {
        $writeAudit(
            'upi_payment_evidence_rejection_failed',
            'warning',
            'Admin attempted to reject submitted UPI evidence, but the order cancellation did not commit.',
            ['transaction_status' => 'pending', 'payment_status' => $orderPaymentStatus],
            ['reason' => $reason, 'reconciliation_required' => true]
        );
    } catch (Throwable $auditError) {
        error_log('UPI rejection failure audit could not be saved: ' . $auditError->getMessage());
    }
    http_response_code(503);
    echo json_encode(['success' => false, 'reconciliation_required' => true, 'message' => 'The UTR rejection and order cancellation did not complete. The transaction and inventory were left unchanged; review the queue before retrying.']);
}
