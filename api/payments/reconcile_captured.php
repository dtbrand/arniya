<?php
/**
 * Retry settlement for a provider-verified captured payment that is still
 * attached to a pending order. The provider capture itself is never changed.
 */

header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';
require_once __DIR__ . '/../../src/AuditManager.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\AuditManager;
use DTBrand\Database;
use DTBrand\PaymentManager;

dt_api_require_admin('approve captured payment reconciliation', 'payments');

$rawInput = file_get_contents('php://input');
$jsonData = is_string($rawInput) ? json_decode($rawInput, true) : null;
$jsonData = is_array($jsonData) ? $jsonData : [];
$data = array_merge($_POST, $jsonData);
dt_api_require_csrf($data['csrf_token'] ?? null, $data);

$rawTransactionId = $data['transaction_id'] ?? null;
$rawOrderNumber = $data['order_number'] ?? null;
if ((!is_int($rawTransactionId) && !(is_string($rawTransactionId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawTransactionId)))
    || (!is_string($rawOrderNumber) && !is_int($rawOrderNumber))) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid transaction ID and order number are required.']);
    exit;
}
$transactionId = (int)$rawTransactionId;
$orderNumber = trim((string)$rawOrderNumber);
if ($transactionId <= 0 || $transactionId > 2147483647 || $orderNumber === '' || strlen($orderNumber) > 128
    || !preg_match('/^[A-Za-z0-9_-]+$/D', $orderNumber)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid transaction ID and order number are required.']);
    exit;
}

$db = Database::getConnection();
if ($db === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Payment storage is unavailable; reconciliation was not attempted.']);
    exit;
}

try {
    // AuditManager may create or migrate audit storage; run it before the
    // settlement transaction because MySQL DDL can implicitly commit.
    $auditLogger = AuditManager::getInstance();
    if (!$auditLogger->isAvailable()) throw new RuntimeException('Persistent payment audit storage is unavailable.');
} catch (Throwable $auditSetupError) {
    error_log('Captured gateway reconciliation audit initialization failed: ' . $auditSetupError->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Payment audit storage is unavailable; no reconciliation was applied.']);
    exit;
}

$adminSession = is_array($_SESSION['admin_user'] ?? null)
    ? $_SESSION['admin_user']
    : (is_array($_SESSION['admin'] ?? null) ? $_SESSION['admin'] : []);
$adminId = (int)($adminSession['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
$adminName = trim((string)($adminSession['name'] ?? $adminSession['email'] ?? $adminSession['username'] ?? $_SESSION['admin_user_name'] ?? 'admin'));
if ($adminName === '') $adminName = 'admin';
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
    if ($auditId <= 0) throw new RuntimeException('Required payment reconciliation audit was not persisted.');
};

$respond = static function (int $status, array $payload) use ($db): never {
    if ($db->inTransaction()) {
        try { $db->rollBack(); } catch (Throwable $rollbackError) {
            error_log('Captured gateway reconciliation rollback failed: ' . $rollbackError->getMessage());
        }
    }
    http_response_code($status);
    echo json_encode($payload);
    exit;
};

try {
    $db->beginTransaction();
    $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $orderStmt = $db->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1' . $lock);
    $orderStmt->execute([$orderNumber]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
    if (!$order) $respond(404, ['success' => false, 'message' => 'The saved order was not found.']);

    $transactionStmt = $db->prepare('SELECT * FROM payment_transactions WHERE id = ? AND order_number = ? LIMIT 1' . $lock);
    $transactionStmt->execute([$transactionId, $orderNumber]);
    $transaction = $transactionStmt->fetch(PDO::FETCH_ASSOC);
    if (!$transaction
        || strtolower(trim((string)($transaction['status'] ?? ''))) !== 'captured'
        || !in_array(strtolower(trim((string)($transaction['gateway'] ?? ''))), ['razorpay', 'cashfree'], true)
        || strtoupper(trim((string)($transaction['currency'] ?? ''))) !== 'INR'
        || !is_finite((float)($transaction['amount'] ?? 0))
        || (float)($transaction['amount'] ?? 0) <= 0
        || trim((string)($transaction['gateway_order_id'] ?? '')) === ''
        || trim((string)($transaction['gateway_payment_id'] ?? '')) === '') {
        $respond(409, ['success' => false, 'message' => 'This transaction is not a valid saved Razorpay or Cashfree capture for reconciliation.']);
    }

    $gateway = strtolower(trim((string)$transaction['gateway']));
    $allowedOrderMethods = $gateway === 'razorpay' ? ['razorpay', 'online'] : ['cashfree', 'online'];
    if (!in_array(strtolower(trim((string)($order['payment_method'] ?? ''))), $allowedOrderMethods, true)) {
        $respond(409, ['success' => false, 'message' => 'The captured gateway does not match the saved order payment method.']);
    }
    $capturedPaise = (int)round((float)$transaction['amount'] * 100);
    $orderPaise = (int)round((float)($order['total_amount'] ?? 0) * 100);
    if ($capturedPaise <= 0 || $capturedPaise !== $orderPaise) {
        $respond(409, ['success' => false, 'message' => 'The captured amount does not match the saved order total. Review this payment manually.']);
    }

    $captureCountStmt = $db->prepare("SELECT COUNT(*) FROM payment_transactions WHERE order_number = ? AND LOWER(status) = 'captured'");
    $captureCountStmt->execute([$orderNumber]);
    if ((int)$captureCountStmt->fetchColumn() !== 1) {
        $respond(409, ['success' => false, 'message' => 'This order has multiple captured payments. Duplicate-capture review is required before settlement.']);
    }

    $currentStatus = strtolower(trim((string)($order['payment_status'] ?? '')));
    $savedGateway = strtolower(trim((string)($order['payment_gateway'] ?? '')));
    $savedPaymentId = trim((string)($order['gateway_payment_id'] ?? ''));
    if ($currentStatus === 'paid') {
        if ($savedGateway === $gateway && $savedPaymentId !== '' && hash_equals($savedPaymentId, trim((string)$transaction['gateway_payment_id']))) {
            if ($db->inTransaction()) $db->commit();
            echo json_encode(['success' => true, 'already_settled' => true, 'message' => 'This captured payment is already reconciled to its order.']);
            exit;
        }
        $respond(409, ['success' => false, 'message' => 'The order is already paid by a different transaction. Review the payment ledger.']);
    }
    if ($currentStatus !== 'pending') {
        $respond(409, ['success' => false, 'message' => 'Only pending orders can use captured-payment reconciliation.']);
    }
    if (PaymentManager::isCancelledOrderRow($order)) {
        $respond(409, ['success' => false, 'message' => 'The order is cancelled. Reconcile the captured payment as a refund review; stock will not be re-reserved.']);
    }

    if (!PaymentManager::markOrderPaidAndAdjustStock($orderNumber, $gateway, (string)$transaction['gateway_payment_id'])) {
        throw new RuntimeException('Order payment and inventory settlement failed.');
    }
    $finalStmt = $db->prepare('SELECT payment_status, payment_gateway, gateway_payment_id, stock_decremented FROM orders WHERE order_number = ? LIMIT 1');
    $finalStmt->execute([$orderNumber]);
    $finalOrder = $finalStmt->fetch(PDO::FETCH_ASSOC);
    if (!$finalOrder || strtolower(trim((string)($finalOrder['payment_status'] ?? ''))) !== 'paid'
        || strtolower(trim((string)($finalOrder['payment_gateway'] ?? ''))) !== $gateway
        || trim((string)($finalOrder['gateway_payment_id'] ?? '')) !== trim((string)$transaction['gateway_payment_id'])) {
        throw new RuntimeException('Saved order payment identity could not be confirmed after settlement.');
    }

    $writeAudit(
        'captured_gateway_reconciliation_retried',
        'success',
        'Admin retried settlement for a saved provider capture; order, stock, and the required audit record committed together.',
        ['payment_status' => $currentStatus, 'gateway' => $gateway, 'transaction_id' => $transactionId],
        ['payment_status' => 'paid', 'gateway' => $gateway, 'gateway_payment_id' => (string)$transaction['gateway_payment_id'], 'stock_decremented' => (int)($finalOrder['stock_decremented'] ?? 0)]
    );
    if ($db->inTransaction()) $db->commit();
    echo json_encode(['success' => true, 'already_settled' => false, 'message' => 'Captured payment reconciled and the order settlement was saved.']);
} catch (Throwable $error) {
    if ($db->inTransaction()) {
        try { $db->rollBack(); } catch (Throwable $rollbackError) {
            error_log('Captured gateway reconciliation rollback failed: ' . $rollbackError->getMessage());
        }
    }
    error_log('Captured gateway reconciliation failed: ' . $error->getMessage());
    try {
        $writeAudit(
            'captured_gateway_reconciliation_failed',
            'warning',
            'Admin attempted to reconcile a saved provider capture, but order or inventory settlement did not complete.',
            ['payment_status' => 'pending', 'transaction_id' => $transactionId],
            ['payment_status' => 'pending', 'reconciliation_required' => true]
        );
    } catch (Throwable $auditError) {
        error_log('Captured gateway reconciliation warning audit failed: ' . $auditError->getMessage());
    }
    http_response_code(503);
    echo json_encode(['success' => false, 'reconciliation_required' => true, 'message' => 'The captured payment remains saved, but order and inventory settlement did not complete. Correct the inventory issue and retry.']);
}
