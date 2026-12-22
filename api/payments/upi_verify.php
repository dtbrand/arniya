<?php
/**
 * api/payments/upi_verify.php — UPI UTR Manual Verification Endpoint
 * DT Brand's & Jai Hanuman Tex
 * 
 * POST { order_number, utr_reference }
 * Records an admin-verified UTR, marks the order paid, and reconciles inventory.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: https://jaihanumantex.in');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';
require_once __DIR__ . '/../../src/AuditManager.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\PaymentManager;
use DTBrand\Database;
use DTBrand\AuditManager;

// Admin-only for manual verification from admin panel
dt_api_require_admin('verify UPI payment');

$rawInput = file_get_contents('php://input');
$jsonData = is_string($rawInput) ? json_decode($rawInput, true) : null;
$jsonData = is_array($jsonData) ? $jsonData : [];
$data = array_merge($_POST, $jsonData);
dt_api_require_csrf($data['csrf_token'] ?? null, $data);

$orderNumberValue = $data['order_number'] ?? '';
$utrReferenceValue = $data['utr_reference'] ?? '';
$transactionIdValue = $data['transaction_id'] ?? null;
$operationValue = $data['operation'] ?? 'approve';
if ((!is_string($orderNumberValue) && !is_int($orderNumberValue))
    || !is_string($utrReferenceValue)
    || !is_string($operationValue)
    || !in_array($operationValue, ['approve', 'retry_reconciliation'], true)
    || ($transactionIdValue !== null
        && !(is_int($transactionIdValue) && $transactionIdValue > 0)
        && !(is_string($transactionIdValue) && preg_match('/^[1-9][0-9]{0,9}$/D', $transactionIdValue)))) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Order number and UTR reference must be plain text, and transaction ID must be a positive integer.']);
    exit;
}
$orderNumber = trim((string)$orderNumberValue);
$utrReference = trim($utrReferenceValue);
$transactionId = (int)($transactionIdValue ?? 0);
$operation = $operationValue;
$manualUtrNote = 'Manually verified via admin UPI verification';

if ($orderNumber === '' || strlen($orderNumber) > 50 || $utrReference === '' || $transactionId > 2147483647) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A valid order number of at most 50 characters and a UTR reference are required']);
    exit;
}
if ($operation === 'retry_reconciliation' && $transactionId <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'A saved transaction ID is required to retry captured UPI reconciliation.']);
    exit;
}

// Validate UTR format (12 digits for UPI)
if (!preg_match('/^\d{12}$/', $utrReference)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid UTR format. Must be 12 digits.']);
    exit;
}

$db = Database::getConnection();
if (!$db || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Database unavailable']);
    exit;
}

try {
    // Initialize audit storage before payment/finalization transactions. Its
    // self-healing schema setup can run DDL that implicitly commits in MySQL.
    $auditLogger = AuditManager::getInstance();
    if (!$auditLogger->isAvailable()) {
        throw new RuntimeException('Persistent audit storage is unavailable.');
    }
} catch (Throwable $auditSetupError) {
    error_log('Manual UPI audit initialization failed: ' . $auditSetupError->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Payment audit storage is unavailable; no verification was applied.']);
    exit;
}

$adminSession = is_array($_SESSION['admin_user'] ?? null)
    ? $_SESSION['admin_user']
    : (is_array($_SESSION['admin'] ?? null) ? $_SESSION['admin'] : []);
$adminId = (int)($adminSession['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
$adminName = trim((string)($adminSession['name'] ?? $adminSession['email'] ?? $adminSession['username'] ?? $_SESSION['admin_user_name'] ?? 'admin'));
if ($adminName === '') $adminName = 'admin';
$adminRole = (string)($adminSession['role'] ?? $_SESSION['admin_role'] ?? 'admin');
$writeUpiAudit = static function (string $action, string $status, string $details, int $transactionId, array $oldValues, array $newValues) use ($auditLogger, $adminId, $adminName, $adminRole): void {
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
    if ($auditId <= 0) {
        throw new RuntimeException('Required manual UPI audit event was not persisted.');
    }
};

try {
    // Check order exists and is pending
    $stmt = $db->prepare("SELECT id, order_number, total_amount, payment_status, payment_method, fulfillment_status FROM orders WHERE order_number = ?");
    $stmt->execute([$orderNumber]);
    $order = $stmt->fetch(\PDO::FETCH_ASSOC);
    
    if (!$order) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }
    
    if (!in_array(strtolower((string)($order['payment_method'] ?? '')), ['direct_upi', 'upi'], true)) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Manual verification is only available for Direct UPI orders.']);
        exit;
    }

    $orderPaymentStatus = strtolower((string)$order['payment_status']);
    if ($orderPaymentStatus === 'paid') {
        // A stale queue submission must not report success just because some
        // other gateway (or a different attempt) already paid this order.
        // Keep retries idempotent only when this exact UPI reference is the
        // captured transaction for this order and amount.
        if ($transactionId > 0) {
            $paidCheck = $db->prepare('SELECT id, order_number, gateway, amount, utr_reference, status FROM payment_transactions WHERE id = ? AND order_number = ? LIMIT 1');
            $paidCheck->execute([$transactionId, $orderNumber]);
        } else {
            $paidCheck = $db->prepare('SELECT id, order_number, gateway, amount, utr_reference, status FROM payment_transactions WHERE utr_reference = ? AND order_number = ? ORDER BY id DESC LIMIT 1');
            $paidCheck->execute([$utrReference, $orderNumber]);
        }
        $paidTransaction = $paidCheck->fetch(\PDO::FETCH_ASSOC);
        if ($paidTransaction
            && strtolower((string)$paidTransaction['gateway']) === 'direct_upi'
            && strtolower((string)$paidTransaction['status']) === 'captured'
            && (string)$paidTransaction['utr_reference'] === $utrReference
            && (int)round((float)$paidTransaction['amount'] * 100) === (int)round((float)$order['total_amount'] * 100)) {
            echo json_encode([
                'success' => true,
                'message' => 'This UPI transaction is already captured and the order is paid.',
                'already_paid' => true,
                'order_number' => $orderNumber,
                'utr_reference' => $utrReference,
                'transaction_id' => (int)$paidTransaction['id'],
            ]);
            exit;
        }
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'The order is already paid, but this UPI transaction is not its matching captured payment. Refresh the queue and review the payment ledger.']);
        exit;
    }
    if (!in_array($orderPaymentStatus, ['pending', 'unpaid'], true)) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Only an unpaid Direct UPI order can be verified here.']);
        exit;
    }

    if ($transactionId > 0) {
        $selectedStmt = $db->prepare('SELECT id, order_number, gateway, amount, currency, utr_reference, status, notes FROM payment_transactions WHERE id = ? AND order_number = ? LIMIT 1');
        $selectedStmt->execute([$transactionId, $orderNumber]);
        $selectedTransaction = $selectedStmt->fetch(\PDO::FETCH_ASSOC);
        $selectedStatus = strtolower((string)($selectedTransaction['status'] ?? ''));
        $allowedSelectedStatuses = $operation === 'retry_reconciliation' ? ['captured'] : ['pending', 'authorized'];
        if (!$selectedTransaction
            || strtolower((string)$selectedTransaction['gateway']) !== 'direct_upi'
            || !in_array($selectedStatus, $allowedSelectedStatuses, true)
            || (string)$selectedTransaction['utr_reference'] !== $utrReference
            || strtoupper((string)($selectedTransaction['currency'] ?? '')) !== 'INR'
            || (int)round((float)$selectedTransaction['amount'] * 100) !== (int)round((float)$order['total_amount'] * 100)
            || ($operation === 'retry_reconciliation'
                && !str_contains((string)($selectedTransaction['notes'] ?? ''), $manualUtrNote))) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'The selected UPI transaction no longer matches this unpaid order and its submitted UTR. Refresh the queue and try again.']);
            exit;
        }
    }
    
    // Reuse a previously verified row for this order so an inventory retry
    // does not create a second captured transaction with the same UTR.
    $stmt = $db->prepare('SELECT id, order_number, gateway, amount, currency, status, notes FROM payment_transactions WHERE utr_reference = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$utrReference]);
    $existingUtr = $stmt->fetch(\PDO::FETCH_ASSOC);
    if ($existingUtr && ((string)$existingUtr['order_number'] !== $orderNumber
        || strtolower((string)$existingUtr['gateway']) !== 'direct_upi'
        || strtoupper((string)($existingUtr['currency'] ?? '')) !== 'INR'
        || (int)round((float)$existingUtr['amount'] * 100) !== (int)round((float)$order['total_amount'] * 100))) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'This UTR is linked to another transaction or its amount does not match this order.']);
        exit;
    }
    $existingUtrStatus = strtolower((string)($existingUtr['status'] ?? ''));
    if ($existingUtr && !in_array($existingUtrStatus, ['pending', 'authorized', 'captured'], true)) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'This UTR belongs to a closed transaction and cannot be reused for order reconciliation.']);
        exit;
    }
    if ($existingUtr && (($operation === 'retry_reconciliation'
            && ($existingUtrStatus !== 'captured'
                || strtoupper((string)($existingUtr['currency'] ?? '')) !== 'INR'
                || !str_contains((string)($existingUtr['notes'] ?? ''), $manualUtrNote)))
        || ($operation !== 'retry_reconciliation' && $existingUtrStatus === 'captured'))) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Captured UPI evidence can be retried only through the matching reconciliation action.']);
        exit;
    }
    if ($transactionId > 0 && (!$existingUtr || (int)$existingUtr['id'] !== $transactionId)) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'The selected transaction is no longer the saved record for this UTR. Refresh the queue and try again.']);
        exit;
    }

    $txnId = (int)($existingUtr['id'] ?? 0);
    if ($txnId > 0) {
        if ($existingUtrStatus !== 'captured') {
            $reuseStmt = $db->prepare("UPDATE payment_transactions SET status = 'captured', notes = ?, updated_at = NOW() WHERE id = ? AND order_number = ? AND gateway = 'direct_upi' AND status IN ('pending', 'authorized')");
            $reuseStmt->execute([$manualUtrNote, $txnId, $orderNumber]);
            if ($reuseStmt->rowCount() !== 1) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'The selected UPI transaction changed before approval. Refresh the queue and try again.']);
                exit;
            }
        }
    } else {
        $txnId = PaymentManager::recordTransaction([
            'order_number' => $orderNumber,
            'gateway' => 'direct_upi',
            'payment_method' => 'upi',
            'amount' => (float)$order['total_amount'],
            'currency' => 'INR',
            'status' => 'captured',
            'utr_reference' => $utrReference,
            'notes' => 'Manually verified via admin UPI verification',
        ]);
        if ($txnId <= 0) {
            // A concurrent admin verification may have inserted this UTR
            // after the initial lookup. Reuse the row only if ownership and
            // amount still match this order.
            $raceCheck = $db->prepare('SELECT id, order_number, gateway, amount, currency FROM payment_transactions WHERE utr_reference = ? ORDER BY id DESC LIMIT 1');
            $raceCheck->execute([$utrReference]);
            $racedUtr = $raceCheck->fetch(\PDO::FETCH_ASSOC);
            if ($racedUtr && ((string)$racedUtr['order_number'] !== $orderNumber
                || strtolower((string)$racedUtr['gateway']) !== 'direct_upi'
                || strtoupper((string)($racedUtr['currency'] ?? '')) !== 'INR'
                || (int)round((float)$racedUtr['amount'] * 100) !== (int)round((float)$order['total_amount'] * 100))) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'This UTR is linked to another transaction or its amount does not match this order.']);
                exit;
            }
            $txnId = (int)($racedUtr['id'] ?? 0);
        }
    }
    if ($txnId <= 0) {
        throw new RuntimeException('Verified UPI transaction could not be recorded.');
    }

    $db->beginTransaction();
    $stockOk = PaymentManager::markOrderPaidAndAdjustStock($orderNumber, 'direct_upi', $utrReference);
    if (!$stockOk) {
        if ($db->inTransaction()) $db->rollBack();
        try {
            $writeUpiAudit(
                'manual_upi_payment_reconciliation_required',
                'warning',
                'Admin verified the UPI reference, but order and inventory reconciliation did not complete.',
                $txnId,
                ['payment_status' => $orderPaymentStatus],
                [
                    'payment_status' => $orderPaymentStatus,
                    'transaction_id' => $txnId,
                    'utr_reference' => $utrReference,
                    'amount' => (float)$order['total_amount'],
                    'reconciliation_required' => true,
                ]
            );
        } catch (Throwable $auditError) {
            error_log('Manual UPI reconciliation audit failed: ' . $auditError->getMessage());
        }
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'message' => 'UPI payment is verified and saved, but order and inventory reconciliation failed. Review the captured transaction before retrying.',
            'transaction_id' => $txnId,
            'reconciliation_required' => true,
        ]);
        exit;
    }

    $finalOrderStmt = $db->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
    $finalOrderStmt->execute([$orderNumber]);
    $finalOrder = $finalOrderStmt->fetch(\PDO::FETCH_ASSOC);
    $cancelledOrder = is_array($finalOrder) && PaymentManager::isCancelledOrderRow($finalOrder);
    $finalGateway = strtolower(trim((string)($finalOrder['payment_gateway'] ?? '')));
    $finalPaymentReference = trim((string)($finalOrder['gateway_payment_id'] ?? ''));
    if (!$finalOrder || strtolower((string)($finalOrder['payment_status'] ?? '')) !== 'paid'
        || $finalGateway !== 'direct_upi'
        || $finalPaymentReference === ''
        || !hash_equals($finalPaymentReference, $utrReference)) {
        throw new RuntimeException('Saved order payment identity could not be confirmed against the submitted UPI transaction.');
    }
    $writeUpiAudit(
        'manual_upi_payment_verified',
        'success',
        $cancelledOrder
            ? 'Admin verified the UPI reference, preserved cancelled fulfillment, and flagged the captured payment for refund reconciliation.'
            : 'Admin verified the UPI reference and saved order payment and inventory reconciliation atomically.',
        $txnId,
        [
            'payment_status' => (string)$order['payment_status'],
            'fulfillment_status' => (string)($order['fulfillment_status'] ?? ''),
        ],
        [
            'payment_status' => (string)$finalOrder['payment_status'],
            'fulfillment_status' => (string)($finalOrder['fulfillment_status'] ?? ''),
            'transaction_id' => $txnId,
            'utr_reference' => $utrReference,
            'amount' => (float)$order['total_amount'],
            'stock_adjusted' => !$cancelledOrder,
            'reconciliation_required' => $cancelledOrder,
        ]
    );
    $db->commit();
    
    echo json_encode([
        'success' => true,
        'message' => $cancelledOrder
            ? 'UPI payment verified and saved. The order remains cancelled and requires refund reconciliation.'
            : 'UPI payment verified and saved. Order payment status was updated; fulfillment status was not changed.',
        'order_number' => $orderNumber,
        'utr_reference' => $utrReference,
        'transaction_id' => $txnId,
        'stock_adjusted' => $stockOk && !$cancelledOrder,
        'reconciliation_required' => $cancelledOrder,
        'whatsapp_notification' => 'not_sent_provider_unavailable'
    ]);
    
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        try { $db->rollBack(); } catch (Throwable $rollbackError) {
            error_log('Manual UPI rollback failed: ' . $rollbackError->getMessage());
        }
    }
    error_log('UPI verify error: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Payment evidence may be saved, but order finalization and its required audit could not be confirmed. Check the transaction ledger before retrying.']);
}
