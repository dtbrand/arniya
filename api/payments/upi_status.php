<?php
/**
 * api/payments/upi_status.php — UPI Payment Status Polling Endpoint
 * DT Brand's & Jai Hanuman Tex
 * 
 * GET ?order_number=xxx
 * Returns current payment status for UPI orders
 * Used by frontend to poll for payment completion
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: https://jaihanumantex.in');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/PhoneNumber.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\Database;
use DTBrand\Auth;

Auth::initSession();

$rawOrderNumber = $_GET['order_number'] ?? null;
if (!is_string($rawOrderNumber)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_order_number', 'message' => 'Order number must be plain text.']);
    exit;
}
$orderNumber = trim($rawOrderNumber);
$isAdmin = dt_api_is_admin();
if ($isAdmin) {
    dt_api_require_module_permission('payments', 'view', 'view customer payment status');
}

if ($orderNumber === '' || strlen($orderNumber) > 100) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Order number required']);
    exit;
}

$db = Database::getConnection();
if (!$db || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Payment status is unavailable while order storage is offline.']);
    exit;
}

try {
    // Read the saved order only; status polling must never promote a ledger row
    // into a paid order or change inventory.
    $stmt = $db->prepare("SELECT id, order_number, customer_id, customer_phone, total_amount, payment_status, payment_gateway, gateway_payment_id, utr_reference, fulfillment_status, updated_at FROM orders WHERE order_number = ?");
    $stmt->execute([$orderNumber]);
    $order = $stmt->fetch(\PDO::FETCH_ASSOC);
    
    if (!$order) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }

    $user = Auth::getCurrentUser();
    $userId = (int)($user['id'] ?? 0);
    if (!$isAdmin && $userId > 0) {
        $activeCustomer = dt_api_get_active_customer($user);
        if ($activeCustomer === null) {
            Auth::logout();
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'account_inactive', 'message' => 'An active account is required to view customer payment status.']);
            exit;
        }
        $user = $activeCustomer;
    }
    $orderCustomerId = (int)($order['customer_id'] ?? 0);
    $phoneDigits = static fn($value): string => \DTBrand\PhoneNumber::ownershipKey((string)$value);
    $sessionAccessAt = (int)($_SESSION['_checkout_order_access'][$orderNumber] ?? 0);
    $hasGuestSessionAccess = $sessionAccessAt > 0 && $sessionAccessAt >= time() - 7200;
    $isOwner = ($userId > 0 && $orderCustomerId > 0 && $userId === $orderCustomerId)
        || ($userId > 0 && $phoneDigits($user['phone'] ?? '') !== ''
            && $phoneDigits($user['phone'] ?? '') === $phoneDigits($order['customer_phone'] ?? ''));
    if (!$isAdmin && !$isOwner && !$hasGuestSessionAccess) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'You cannot view payment status for this order.']);
        exit;
    }
    
    $paymentStatus = $order['payment_status'] ?? 'pending';
    $fulfillmentStatus = $order['fulfillment_status'] ?? 'unfulfilled';
    
    // If already paid, return success
    if ($paymentStatus === 'paid') {
        echo json_encode([
            'success' => true,
            'order_number' => $orderNumber,
            'payment_status' => 'paid',
            'fulfillment_status' => $fulfillmentStatus,
            'amount' => (float)$order['total_amount'],
            'gateway' => $order['payment_gateway'] ?? 'direct_upi',
            'reference' => $order['gateway_payment_id'] ?? $order['utr_reference'] ?? '',
            'updated_at' => $order['updated_at'] ?? '',
            'message' => strtolower((string)$fulfillmentStatus) === 'cancelled'
                ? 'Payment was received after cancellation. Please contact support to arrange a refund.'
                : 'Payment confirmed'
        ]);
        exit;
    }
    
    // The order row is authoritative. A captured ledger row that was not
    // committed with its order is reported as pending reconciliation; polling
    // must not mark it paid or adjust stock.
    $stmt = $db->prepare("SELECT status, utr_reference, gateway_payment_id, created_at FROM payment_transactions WHERE order_number = ? AND gateway = 'direct_upi' ORDER BY created_at DESC LIMIT 1");
    $stmt->execute([$orderNumber]);
    $txn = $stmt->fetch(\PDO::FETCH_ASSOC);
    
    if ($txn) {
        if ($txn['status'] === 'failed') {
            echo json_encode([
                'success' => true,
                'order_number' => $orderNumber,
                'payment_status' => 'failed',
                'message' => 'Payment failed. Please try again.'
            ]);
            exit;
        }

        if ($txn['status'] === 'captured' || $txn['status'] === 'paid') {
            echo json_encode([
                'success' => true,
                'order_number' => $orderNumber,
                'payment_status' => 'pending',
                'fulfillment_status' => $fulfillmentStatus,
                'amount' => (float)$order['total_amount'],
                'gateway' => 'direct_upi',
                'message' => 'Payment capture is awaiting order reconciliation.'
            ]);
            exit;
        }
    }
    
    // Still pending
    echo json_encode([
        'success' => true,
        'order_number' => $orderNumber,
        'payment_status' => 'pending',
        'fulfillment_status' => $fulfillmentStatus,
        'amount' => (float)$order['total_amount'],
        'gateway' => 'direct_upi',
        'message' => 'Waiting for payment...'
    ]);
    
} catch (Throwable $e) {
    error_log('UPI status check error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Status check failed']);
}
