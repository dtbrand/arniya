<?php
require_once __DIR__ . '/../cors.php';
cors_json();
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use POST to initialize payment.']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/PhoneNumber.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\PaymentManager;
use DTBrand\Database;
use DTBrand\Auth;

Auth::initSession();

$rawInput = file_get_contents('php://input');
$decodedInput = json_decode($rawInput, true);
$input = is_array($decodedInput) ? $decodedInput : $_POST;
foreach (['gateway', 'order_number', 'customer_email', 'csrf_token', '_csrf'] as $field) {
    if (array_key_exists($field, $input) && !is_string($input[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'message' => 'Payment request fields must be plain text.']);
        exit;
    }
}
foreach (['gateway' => 30, 'order_number' => 128, 'customer_email' => 254, 'csrf_token' => 512, '_csrf' => 512] as $field => $maxLength) {
    if (array_key_exists($field, $input) && strlen($input[$field]) > $maxLength) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Payment request field exceeds its allowed length.']);
        exit;
    }
}
dt_api_require_csrf(null, $input);

$gateway = trim($input['gateway'] ?? 'direct_upi');
$orderNumber = trim($input['order_number'] ?? '');
$customerEmail = trim($input['customer_email'] ?? '');
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';

if ($orderNumber === '' || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $orderNumber)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'A valid order number is required.']);
    exit;
}
if ($customerEmail !== '' && filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'A valid customer email address is required.']);
    exit;
}

$gatewayMethods = [
    'direct_upi' => ['direct_upi', 'upi'],
    'razorpay' => ['razorpay', 'online'],
    'cashfree' => ['cashfree', 'online'],
    'cod' => ['cod', 'cash_on_delivery'],
    'whatsapp' => ['whatsapp', 'whatsapp_pay'],
    'whatsapp_pay' => ['whatsapp', 'whatsapp_pay'],
    'bank_wire' => ['bank_wire', 'neft'],
    'neft' => ['bank_wire', 'neft']
];
if (!isset($gatewayMethods[$gateway])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Unsupported payment gateway.']);
    exit;
}

$isAdmin = dt_api_is_admin();
if ($isAdmin) {
    dt_api_require_module_permission('payments', 'approve', 'create a customer payment intent');
}

$db = Database::getConnection();
if ($db === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Payment cannot be initialized while the order database is unavailable.']);
    exit;
}

try {
    $orderStmt = $db->prepare('SELECT order_number, customer_id, total_amount, payment_fee, payment_status, payment_method, customer_name, customer_phone FROM orders WHERE order_number = ? LIMIT 1');
    $orderStmt->execute([$orderNumber]);
    $order = $orderStmt->fetch(\PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    error_log('Payment order lookup failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'The order could not be verified. Please retry.']);
    exit;
}

if (!$order) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Order not found.']);
    exit;
}

// Only the order owner, its guest checkout session, or an admin with the
// payments.approve grant may create a payment intent. Amount and method remain
// sourced from the saved row.
$currentUser = Auth::getCurrentUser();
$userId = (int)($currentUser['id'] ?? 0);
if (!$isAdmin && $userId > 0) {
    $activeCustomer = dt_api_get_active_customer($currentUser);
    if ($activeCustomer === null) {
        Auth::logout();
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'account_inactive', 'message' => 'An active account is required to manage customer payments.']);
        exit;
    }
    $currentUser = $activeCustomer;
}
$orderCustomerId = (int)($order['customer_id'] ?? 0);
$phoneDigits = static fn($value): string => \DTBrand\PhoneNumber::ownershipKey((string)$value);
$sessionAccessAt = (int)($_SESSION['_checkout_order_access'][$orderNumber] ?? 0);
$hasGuestSessionAccess = $sessionAccessAt > 0 && $sessionAccessAt >= time() - 7200;
$isOwner = ($userId > 0 && $orderCustomerId > 0 && $userId === $orderCustomerId)
    || ($userId > 0 && $phoneDigits($currentUser['phone'] ?? '') !== ''
        && $phoneDigits($currentUser['phone'] ?? '') === $phoneDigits($order['customer_phone'] ?? ''));
if (!$isAdmin && !$isOwner && !$hasGuestSessionAccess) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'You cannot initialize payment for this order.']);
    exit;
}

if (strtolower((string)($order['payment_status'] ?? '')) !== 'pending') {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'This order is not awaiting payment.']);
    exit;
}

// A provider can confirm payment before order/inventory reconciliation finishes.
// In that state the order remains pending, but the captured payment is already
// real. Never open another payable provider order while that capture is saved.
try {
    $capturedPaymentStmt = $db->prepare(
        "SELECT `id` FROM `payment_transactions`
         WHERE `order_number` = ? AND `status` = 'captured'
         ORDER BY `id` DESC LIMIT 1"
    );
    $capturedPaymentStmt->execute([$orderNumber]);
    if ($capturedPaymentStmt->fetchColumn() !== false) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'error' => 'payment_reconciliation_required',
            'message' => 'A captured payment is already recorded for this order. Payment reconciliation is pending; do not retry payment. Contact support if the order does not update.'
        ]);
        exit;
    }
} catch (\Throwable $e) {
    error_log('Captured payment guard failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'error' => 'payment_history_unavailable',
        'message' => 'Payment history could not be checked. Do not retry payment; please contact support.'
    ]);
    exit;
}

$storedMethod = strtolower(trim((string)($order['payment_method'] ?? '')));
if ($storedMethod !== '' && !in_array($storedMethod, $gatewayMethods[$gateway], true)) {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'Selected gateway does not match the payment method saved on the order.']);
    exit;
}
$gatewayConfigKey = in_array($gateway, ['whatsapp', 'whatsapp_pay'], true) ? 'whatsapp_pay' : $gateway;
$gatewayConfig = PaymentManager::getGateway($gatewayConfigKey);
if (!$gatewayConfig || empty($gatewayConfig['is_active'])) {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'This payment method is currently unavailable. Please choose another method.']);
    exit;
}
$amount = round((float)($order['total_amount'] ?? 0), 2);
if ($amount <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'The saved order total is invalid.']);
    exit;
}
if ($gateway === 'cod') {
    $codConfig = is_array($gatewayConfig['config'] ?? null) ? $gatewayConfig['config'] : [];
    $minimum = max(0.0, (float)($codConfig['min_order'] ?? 0));
    $maximum = max(0.0, (float)($codConfig['max_order'] ?? 0));
    if (($minimum > 0 && $amount < $minimum) || ($maximum > 0 && $amount > $maximum)) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'This order total is outside the Cash on Delivery limits. Please choose another payment method.']);
        exit;
    }
}
$orderNumber = (string)$order['order_number'];
$customerName = trim((string)($order['customer_name'] ?? ''));
$customerPhone = trim((string)($order['customer_phone'] ?? ''));
$persistPaymentIntent = static function (array $intent): bool {
    return PaymentManager::recordTransaction($intent) > 0;
};

// Serialize every payment method on the order row. The DB stores provider
// reservations before network calls so retries can resume or reconcile them.
$expectedIntent = [
    'direct_upi' => ['direct_upi', 'upi'],
    'razorpay' => ['razorpay', 'online'],
    'cashfree' => ['cashfree', 'cashfree_pg'],
    'cod' => ['cod', 'cash_on_delivery'],
    'whatsapp' => ['whatsapp_pay', 'whatsapp'],
    'whatsapp_pay' => ['whatsapp_pay', 'whatsapp'],
    'bank_wire' => ['direct_upi', 'bank_wire'],
    'neft' => ['direct_upi', 'bank_wire'],
];
[$intentLedgerGateway, $intentLedgerMethod] = $expectedIntent[$gateway];
$providerReservationId = 0;
$providerOrderIdToCreate = '';
$newProviderReservation = false;
$rejectPaymentStart = static function (int $status, array $payload) use ($db): void {
    if ($db->inTransaction()) {
        try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
    }
    http_response_code($status);
    echo json_encode($payload);
    exit;
};

try {
    $db->beginTransaction();
    $lockClause = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $lockedOrderStmt = $db->prepare('SELECT order_number, customer_id, customer_name, customer_phone, total_amount, payment_fee, payment_status, payment_method FROM orders WHERE order_number = ? LIMIT 1' . $lockClause);
    $lockedOrderStmt->execute([$orderNumber]);
    $lockedOrder = $lockedOrderStmt->fetch(\PDO::FETCH_ASSOC);
    if (!$lockedOrder || strtolower((string)($lockedOrder['payment_status'] ?? '')) !== 'pending') {
        $rejectPaymentStart(409, ['success' => false, 'error' => 'This order is no longer awaiting payment.']);
    }
    $lockedStoredMethod = strtolower(trim((string)($lockedOrder['payment_method'] ?? '')));
    if ($lockedStoredMethod !== '' && !in_array($lockedStoredMethod, $gatewayMethods[$gateway], true)) {
        $rejectPaymentStart(409, ['success' => false, 'error' => 'Selected gateway does not match the payment method saved on the order.']);
    }
    $lockedCustomerId = (int)($lockedOrder['customer_id'] ?? 0);
    $lockedOwner = ($userId > 0 && $lockedCustomerId > 0 && $userId === $lockedCustomerId)
        || ($userId > 0 && $phoneDigits($currentUser['phone'] ?? '') !== ''
            && $phoneDigits($currentUser['phone'] ?? '') === $phoneDigits($lockedOrder['customer_phone'] ?? ''));
    if (!$isAdmin && !$lockedOwner && !$hasGuestSessionAccess) {
        $rejectPaymentStart(403, ['success' => false, 'error' => 'You cannot initialize payment for this order.']);
    }

    $order = $lockedOrder;
    $amount = round((float)($lockedOrder['total_amount'] ?? 0), 2);
    $customerName = trim((string)($lockedOrder['customer_name'] ?? ''));
    $customerPhone = trim((string)($lockedOrder['customer_phone'] ?? ''));
    if ($amount <= 0) $rejectPaymentStart(409, ['success' => false, 'error' => 'The saved order total is invalid.']);
    if ($gateway === 'cod') {
        $lockedCodConfig = is_array($gatewayConfig['config'] ?? null) ? $gatewayConfig['config'] : [];
        $lockedMinimum = max(0.0, (float)($lockedCodConfig['min_order'] ?? 0));
        $lockedMaximum = max(0.0, (float)($lockedCodConfig['max_order'] ?? 0));
        if (($lockedMinimum > 0 && $amount < $lockedMinimum) || ($lockedMaximum > 0 && $amount > $lockedMaximum)) {
            $rejectPaymentStart(409, ['success' => false, 'error' => 'This order total is outside the Cash on Delivery limits. Please choose another method.']);
        }
    }

    $capturedPaymentStmt = $db->prepare(
        "SELECT id FROM payment_transactions WHERE order_number = ? AND status = 'captured' ORDER BY id DESC LIMIT 1"
    );
    $capturedPaymentStmt->execute([$orderNumber]);
    if ($capturedPaymentStmt->fetchColumn() !== false) {
        $rejectPaymentStart(409, [
            'success' => false,
            'error' => 'payment_reconciliation_required',
            'message' => 'A captured payment is already recorded for this order. Payment reconciliation is pending; do not retry payment. Contact support if the order does not update.'
        ]);
    }

    $pendingStmt = $db->prepare(
        "SELECT id, gateway, payment_method, gateway_order_id, amount, currency, status FROM payment_transactions
         WHERE order_number = ? AND status IN ('pending', 'authorized') ORDER BY id DESC"
    );
    $pendingStmt->execute([$orderNumber]);
    $pendingAttempts = $pendingStmt->fetchAll(\PDO::FETCH_ASSOC);
    if (count($pendingAttempts) > 1) {
        $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'Multiple payment attempts already exist for this order. Contact support before retrying payment.']);
    }

    if ($pendingAttempts !== []) {
        $existingAttempt = $pendingAttempts[0];
        if (strtolower((string)$existingAttempt['status']) === 'authorized') {
            $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'A payment is already authorized for this order. Do not retry payment; contact support if the order has not updated.']);
        }
        if (strtolower((string)$existingAttempt['gateway']) !== $intentLedgerGateway
            || strtolower((string)$existingAttempt['payment_method']) !== $intentLedgerMethod) {
            $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_in_progress', 'message' => 'A different payment method is already active for this order. Resume that attempt or contact support before changing methods.']);
        }
        if (abs((float)$existingAttempt['amount'] - $amount) > 0.009
            || strtoupper(trim((string)$existingAttempt['currency'])) !== 'INR') {
            $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'The saved payment attempt does not match the current order total. Contact support before retrying.']);
        }

        if ($gateway === 'razorpay') {
            // Release the order-row lock before the provider lookup. Any
            // concurrent retry sees the same durable reservation and only
            // performs a read/recovery lookup; it cannot create a new one.
            $db->commit();
            $existingGatewayOrderId = trim((string)($existingAttempt['gateway_order_id'] ?? ''));
            if ($existingGatewayOrderId !== '') {
                $existingProviderOrder = PaymentManager::fetchRazorpayOrder($existingGatewayOrderId);
                if (empty($existingProviderOrder['success'])) {
                    $rejectPaymentStart(503, ['success' => false, 'error' => 'payment_status_unavailable', 'message' => 'The saved Razorpay attempt could not be verified. Do not start another payment yet.']);
                }
            } else {
                $receiptLookup = PaymentManager::fetchRazorpayOrdersByReceipt(PaymentManager::razorpayReceiptForOrder($orderNumber));
                if (empty($receiptLookup['success'])) {
                    $rejectPaymentStart(503, ['success' => false, 'error' => 'payment_status_unavailable', 'message' => 'The saved Razorpay reservation could not be verified. Do not start another payment yet.']);
                }
                $receiptOrders = $receiptLookup['orders'] ?? [];
                if (count($receiptOrders) !== 1) {
                    $rejectPaymentStart(count($receiptOrders) > 1 ? 409 : 503, ['success' => false, 'error' => count($receiptOrders) > 1 ? 'payment_reconciliation_required' : 'payment_status_unavailable', 'message' => 'The saved Razorpay reservation needs provider reconciliation before another request can continue.']);
                }
                $existingProviderOrder = $receiptOrders[0];
                $existingProviderOrder['gateway_order_id'] = (string)($existingProviderOrder['id'] ?? '');
                $existingProviderOrder['key_id'] = $receiptLookup['key_id'] ?? '';
                $existingProviderOrder['amount_paise'] = (int)($existingProviderOrder['amount'] ?? 0);
                $existingProviderOrder['currency'] = strtoupper((string)($existingProviderOrder['currency'] ?? ''));
                $existingProviderOrder['status'] = strtolower((string)($existingProviderOrder['status'] ?? ''));
                if ($existingProviderOrder['gateway_order_id'] === '') {
                    $rejectPaymentStart(503, ['success' => false, 'error' => 'payment_status_unavailable', 'message' => 'Razorpay did not return an order ID for the saved reservation.']);
                }
            }
            if ((int)($existingProviderOrder['amount_paise'] ?? 0) !== (int)round($amount * 100)
                || strtoupper((string)($existingProviderOrder['currency'] ?? '')) !== 'INR') {
                $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'The saved Razorpay order does not match the current order total. Contact support before retrying.']);
            }
            if (($existingProviderOrder['status'] ?? '') === 'paid') {
                $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'Razorpay reports this order as paid. Do not retry payment; contact support if the order has not updated.']);
            }
            if (!in_array(($existingProviderOrder['status'] ?? ''), ['created', 'attempted'], true)) {
                $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_attempt_unavailable', 'message' => 'The saved Razorpay attempt cannot be resumed. Contact support before retrying.']);
            }
            if (trim((string)($existingAttempt['gateway_order_id'] ?? '')) === '') {
                $attachProviderOrder = $db->prepare("UPDATE payment_transactions SET gateway_order_id = ? WHERE id = ? AND gateway = 'razorpay' AND status = 'pending' AND gateway_order_id IS NULL");
                $attachProviderOrder->execute([$existingProviderOrder['gateway_order_id'], (int)$existingAttempt['id']]);
                $storedOrderId = $db->prepare('SELECT gateway_order_id FROM payment_transactions WHERE id = ? AND gateway = ? AND status = ?');
                $storedOrderId->execute([(int)$existingAttempt['id'], 'razorpay', 'pending']);
                if (!hash_equals((string)$existingProviderOrder['gateway_order_id'], (string)$storedOrderId->fetchColumn())) {
                    $rejectPaymentStart(503, ['success' => false, 'error' => 'payment_reservation_failed', 'message' => 'Razorpay order could not be attached to its saved reservation. Contact support before retrying.']);
                }
            }
            echo json_encode([
                'success' => true, 'gateway' => 'razorpay',
                'gateway_order_id' => $existingProviderOrder['gateway_order_id'],
                'key_id' => $existingProviderOrder['key_id'],
                'amount_paise' => $existingProviderOrder['amount_paise'],
                'currency' => 'INR', 'resumed' => true
            ]);
            exit;
        }

        if ($gateway === 'cashfree') {
            $db->commit();
            $existingGatewayOrderId = trim((string)($existingAttempt['gateway_order_id'] ?? ''));
            if ($existingGatewayOrderId === '') {
                $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'The saved Cashfree reservation is incomplete. Contact support before retrying.']);
            }
            $existingProviderOrder = PaymentManager::fetchCashfreeOrder($existingGatewayOrderId);
            if (empty($existingProviderOrder['success']) && (int)($existingProviderOrder['http_status'] ?? 0) === 404) {
                $providerReservationId = (int)$existingAttempt['id'];
                $providerOrderIdToCreate = $existingGatewayOrderId;
            } elseif (empty($existingProviderOrder['success'])) {
                $rejectPaymentStart(503, ['success' => false, 'error' => 'payment_status_unavailable', 'message' => 'The saved Cashfree attempt could not be verified. Do not start another payment yet.']);
            } else {
                if (abs((float)($existingProviderOrder['order_amount'] ?? 0) - $amount) > 0.009
                    || strtoupper((string)($existingProviderOrder['order_currency'] ?? '')) !== 'INR') {
                    $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'The saved Cashfree order does not match the current order total. Contact support before retrying.']);
                }
                $cashfreeStatus = strtoupper((string)($existingProviderOrder['order_status'] ?? ''));
                if ($cashfreeStatus === 'ACTIVE' && trim((string)($existingProviderOrder['payment_session_id'] ?? '')) !== '') {
                    echo json_encode([
                        'success' => true, 'gateway' => 'cashfree',
                        'payment_session_id' => $existingProviderOrder['payment_session_id'],
                        'cf_order_id' => $existingGatewayOrderId,
                        'environment' => $existingProviderOrder['environment'], 'resumed' => true
                    ]);
                    exit;
                }
                if ($cashfreeStatus === 'PAID') {
                    $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'Cashfree reports this order as paid. Do not retry payment; contact support if the order has not updated.']);
                }
                if (!in_array($cashfreeStatus, ['EXPIRED', 'TERMINATED'], true)) {
                    $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_attempt_unavailable', 'message' => 'The saved Cashfree attempt cannot be resumed or safely replaced. Contact support before retrying.']);
                }
                $db->beginTransaction();
                $retryLockClause = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                $retryOrderStmt = $db->prepare('SELECT total_amount, payment_status, payment_method FROM orders WHERE order_number = ? LIMIT 1' . $retryLockClause);
                $retryOrderStmt->execute([$orderNumber]);
                $retryOrder = $retryOrderStmt->fetch(\PDO::FETCH_ASSOC);
                if (!$retryOrder || strtolower((string)($retryOrder['payment_status'] ?? '')) !== 'pending'
                    || abs((float)($retryOrder['total_amount'] ?? 0) - $amount) > 0.009
                    || !in_array(strtolower((string)($retryOrder['payment_method'] ?? '')), $gatewayMethods['cashfree'], true)) {
                    $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'The order changed while checking the expired Cashfree session. Refresh and contact support if this continues.']);
                }
                $retryCaptureStmt = $db->prepare("SELECT id FROM payment_transactions WHERE order_number = ? AND status = 'captured' LIMIT 1");
                $retryCaptureStmt->execute([$orderNumber]);
                if ($retryCaptureStmt->fetchColumn() !== false) {
                    $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'A captured payment is already recorded for this order. Do not retry payment.']);
                }
                $retryAttemptStmt = $db->prepare("SELECT id FROM payment_transactions WHERE id = ? AND order_number = ? AND gateway = 'cashfree' AND status = 'pending' AND gateway_order_id = ? LIMIT 1");
                $retryAttemptStmt->execute([(int)$existingAttempt['id'], $orderNumber, $existingGatewayOrderId]);
                if ($retryAttemptStmt->fetchColumn() === false) {
                    $rejectPaymentStart(409, ['success' => false, 'error' => 'payment_in_progress', 'message' => 'The Cashfree attempt changed while it was being checked. Retry the current saved attempt.']);
                }
                $retireAttempt = $db->prepare("UPDATE payment_transactions SET status = 'failed' WHERE id = ? AND status = 'pending'");
                $retireAttempt->execute([(int)$existingAttempt['id']]);
                if ($retireAttempt->rowCount() !== 1) {
                    $rejectPaymentStart(503, ['success' => false, 'error' => 'payment_status_unavailable', 'message' => 'The expired Cashfree attempt could not be retired safely.']);
                }
                $providerOrderIdToCreate = PaymentManager::newCashfreeOrderId($orderNumber);
                $providerReservationId = PaymentManager::recordTransaction([
                    'order_number' => $orderNumber,
                    'customer_name' => $customerName,
                    'customer_phone' => $customerPhone,
                    'gateway' => 'cashfree',
                    'payment_method' => 'cashfree_pg',
                    'amount' => $amount,
                    'currency' => 'INR',
                    'status' => 'pending',
                    'gateway_order_id' => $providerOrderIdToCreate,
                    'webhook_payload' => ['ip' => $clientIp, 'user_agent' => $userAgent, 'timestamp' => time(), 'intent' => 'provider_order_reserved'],
                    'notes' => 'Payment Order Reserved'
                ]);
                if ($providerReservationId <= 0) {
                    $rejectPaymentStart(503, ['success' => false, 'error' => 'payment_reservation_failed', 'message' => 'A new Cashfree attempt could not be reserved safely. Contact support before retrying.']);
                }
                $newProviderReservation = true;
                $db->commit();
            }
        } else {
            $db->commit();
            if ($gateway === 'direct_upi') {
                echo json_encode(['success' => true, 'gateway' => 'direct_upi', 'data' => PaymentManager::generateUpiPayload($orderNumber, $amount, $customerName), 'resumed' => true]);
            } elseif ($gateway === 'cod') {
                $fee = max(0.0, (float)($lockedOrder['payment_fee'] ?? 0));
                echo json_encode(['success' => true, 'gateway' => 'cod', 'order_number' => $orderNumber, 'handling_fee' => $fee, 'total_amount' => $amount, 'resumed' => true]);
            } elseif (in_array($gateway, ['whatsapp', 'whatsapp_pay'], true)) {
                echo json_encode(['success' => true, 'gateway' => 'whatsapp_pay', 'order_number' => $orderNumber, 'amount' => $amount, 'resumed' => true]);
            } else {
                echo json_encode(['success' => true, 'gateway' => 'bank_wire', 'order_number' => $orderNumber, 'amount' => $amount, 'resumed' => true]);
            }
            exit;
        }
    }

    if (in_array($gateway, ['razorpay', 'cashfree'], true)) {
        if ($providerReservationId === 0) {
            $providerOrderIdToCreate = $gateway === 'cashfree' ? PaymentManager::newCashfreeOrderId($orderNumber) : '';
            $providerReservationId = PaymentManager::recordTransaction([
                'order_number' => $orderNumber,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'gateway' => $intentLedgerGateway,
                'payment_method' => $intentLedgerMethod,
                'amount' => $amount,
                'currency' => 'INR',
                'status' => 'pending',
                'gateway_order_id' => $providerOrderIdToCreate !== '' ? $providerOrderIdToCreate : null,
                'webhook_payload' => ['ip' => $clientIp, 'user_agent' => $userAgent, 'timestamp' => time(), 'intent' => 'provider_order_reserved'],
                'notes' => 'Payment Order Reserved'
            ]);
            if ($providerReservationId <= 0) {
                $rejectPaymentStart(503, ['success' => false, 'error' => 'payment_reservation_failed', 'message' => 'The payment attempt could not be reserved safely. Please retry.']);
            }
            $newProviderReservation = true;
        }
        if ($db->inTransaction()) $db->commit();
    }
} catch (\Throwable $e) {
    if ($db->inTransaction()) {
        try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
    }
    error_log('Payment intent serialization failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'payment_status_unavailable', 'message' => 'Payment history could not be checked safely. Do not retry yet; please contact support.']);
    exit;
}

$paymentResponseBufferLevel = ob_get_level();
ob_start();
try {
    switch ($gateway) {
        case 'direct_upi':
            $payload = PaymentManager::generateUpiPayload($orderNumber, $amount, $customerName);
            // Log pending transaction with full audit metadata
            if (!$persistPaymentIntent([
                'order_number'    => $orderNumber,
                'customer_name'   => $customerName,
                'customer_phone'  => $customerPhone,
                'gateway'         => 'direct_upi',
                'payment_method'  => 'upi',
                'amount'          => $amount,
                'currency'        => 'INR',
                'status'          => 'pending',
                'webhook_payload' => [
                    'ip'         => $clientIp,
                    'user_agent' => $userAgent,
                    'timestamp'  => time(),
                    'intent'     => 'direct_upi_created'
                ],
                'notes'           => 'Direct UPI Intent Generated'
            ])) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Payment attempt could not be saved. Please retry.']);
                break;
            }
            echo json_encode([
                'success' => true,
                'gateway' => 'direct_upi',
                'data'    => $payload
            ]);
            break;

        case 'razorpay':
            $receiptLookup = PaymentManager::fetchRazorpayOrdersByReceipt(PaymentManager::razorpayReceiptForOrder($orderNumber));
            if (empty($receiptLookup['success'])) {
                if (!empty($receiptLookup['configuration_error'])) {
                    $failReservation = $db->prepare("UPDATE payment_transactions SET status = 'failed', notes = 'Razorpay configuration unavailable before order creation' WHERE id = ? AND gateway = 'razorpay' AND status = 'pending' AND gateway_order_id IS NULL");
                    $failReservation->execute([$providerReservationId]);
                }
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'payment_status_unavailable', 'message' => 'Razorpay could not confirm the saved payment reservation. Please retry later.']);
                break;
            }
            $receiptOrders = $receiptLookup['orders'] ?? [];
            if (count($receiptOrders) > 1) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'Multiple Razorpay orders share this receipt. Contact support before retrying payment.']);
                break;
            }
            if ($receiptOrders !== []) {
                $existingProviderOrder = $receiptOrders[0];
                $existingGatewayOrderId = trim((string)($existingProviderOrder['id'] ?? ''));
                $existingStatus = strtolower((string)($existingProviderOrder['status'] ?? ''));
                if ($existingGatewayOrderId === ''
                    || (int)($existingProviderOrder['amount'] ?? 0) !== (int)round($amount * 100)
                    || strtoupper((string)($existingProviderOrder['currency'] ?? '')) !== 'INR') {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'The Razorpay order found for this receipt does not match the saved order total. Contact support before retrying.']);
                    break;
                }
                if ($existingStatus === 'paid') {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'payment_reconciliation_required', 'message' => 'Razorpay reports this order as paid. Do not retry payment; contact support if the order has not updated.']);
                    break;
                }
                if (!in_array($existingStatus, ['created', 'attempted'], true)) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'payment_attempt_unavailable', 'message' => 'The Razorpay order cannot be resumed. Contact support before retrying.']);
                    break;
                }
                $providerUpdate = $db->prepare("UPDATE payment_transactions SET gateway_order_id = ?, notes = 'Razorpay Order Created' WHERE id = ? AND gateway = 'razorpay' AND status = 'pending' AND gateway_order_id IS NULL");
                $providerUpdate->execute([$existingGatewayOrderId, $providerReservationId]);
                $storedOrderId = $db->prepare('SELECT gateway_order_id FROM payment_transactions WHERE id = ? AND gateway = ? AND status = ?');
                $storedOrderId->execute([$providerReservationId, 'razorpay', 'pending']);
                if (!hash_equals($existingGatewayOrderId, (string)$storedOrderId->fetchColumn())) {
                    http_response_code(503);
                    echo json_encode(['success' => false, 'error' => 'payment_reservation_failed', 'message' => 'The Razorpay order could not be attached to its saved reservation. Contact support before retrying.']);
                    break;
                }
                echo json_encode([
                    'success' => true, 'gateway' => 'razorpay',
                    'gateway_order_id' => $existingGatewayOrderId,
                    'key_id' => $receiptLookup['key_id'],
                    'amount_paise' => (int)$existingProviderOrder['amount'],
                    'currency' => 'INR', 'resumed' => !$newProviderReservation
                ]);
                break;
            }

            if (!$newProviderReservation) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'payment_status_unavailable', 'message' => 'The saved Razorpay reservation has no matching provider order yet. Contact support before retrying.']);
                break;
            }
            $res = PaymentManager::createRazorpayOrder($orderNumber, $amount, $customerEmail, $customerPhone);
            if (empty($res['success'])) {
                $httpStatus = (int)($res['http_status'] ?? 0);
                $configurationError = !empty($res['configuration_error']);
                if (PaymentManager::shouldRetireProviderReservation($res)) {
                    $failReservation = $db->prepare("UPDATE payment_transactions SET status = 'failed', notes = 'Razorpay rejected the order request' WHERE id = ? AND status = 'pending' AND gateway_order_id IS NULL");
                    $failReservation->execute([$providerReservationId]);
                }
                $retryable = !empty($res['ambiguous']) || $httpStatus === 0 || in_array($httpStatus, [408, 425], true);
                http_response_code($configurationError || $retryable ? 503 : ($httpStatus === 429 ? 429 : 400));
                echo json_encode(['success' => false, 'error' => ($retryable || $configurationError) ? 'payment_status_unavailable' : 'razorpay_order_rejected', 'message' => ($retryable || $configurationError) ? 'Razorpay order creation could not be confirmed. Retry this same order later or contact support.' : 'Razorpay rejected the order request. Please contact support.']);
                break;
            }
            $providerUpdate = $db->prepare("UPDATE payment_transactions SET gateway_order_id = ?, notes = 'Razorpay Order Created' WHERE id = ? AND gateway = 'razorpay' AND status = 'pending' AND gateway_order_id IS NULL");
            $providerUpdate->execute([(string)$res['gateway_order_id'], $providerReservationId]);
            $storedOrderId = $db->prepare('SELECT gateway_order_id FROM payment_transactions WHERE id = ? AND gateway = ? AND status = ?');
            $storedOrderId->execute([$providerReservationId, 'razorpay', 'pending']);
            if (!hash_equals((string)$res['gateway_order_id'], (string)$storedOrderId->fetchColumn())) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'payment_reservation_failed', 'message' => 'Razorpay order was created and is held for reconciliation. Contact support before retrying.']);
                break;
            }
            echo json_encode([
                'success' => true, 'gateway' => 'razorpay',
                'gateway_order_id' => $res['gateway_order_id'], 'key_id' => $res['key_id'],
                'amount_paise' => $res['amount_paise'], 'currency' => $res['currency']
            ]);
            break;

        case 'cashfree':
            $res = PaymentManager::createCashfreeOrder($orderNumber, $amount, $customerPhone, $customerName, $customerEmail, $providerOrderIdToCreate);
            if ($res['success']) {
                if (!hash_equals((string)$providerOrderIdToCreate, (string)($res['cf_order_id'] ?? ''))) {
                    http_response_code(503);
                    echo json_encode(['success' => false, 'error' => 'payment_reservation_failed', 'message' => 'Cashfree order did not match its saved reservation. Contact support before retrying.']);
                    break;
                }
                $providerUpdate = $db->prepare("UPDATE payment_transactions SET notes = 'Cashfree Session Created' WHERE id = ? AND gateway = 'cashfree' AND status = 'pending' AND gateway_order_id = ?");
                $providerUpdate->execute([$providerReservationId, $providerOrderIdToCreate]);
                $storedOrderId = $db->prepare('SELECT gateway_order_id FROM payment_transactions WHERE id = ? AND gateway = ? AND status = ?');
                $storedOrderId->execute([$providerReservationId, 'cashfree', 'pending']);
                if (!hash_equals((string)$providerOrderIdToCreate, (string)$storedOrderId->fetchColumn())) {
                    http_response_code(503);
                    echo json_encode(['success' => false, 'error' => 'payment_reservation_failed', 'message' => 'Cashfree session was created but its reservation could not be confirmed. Contact support before retrying.']);
                    break;
                }
                echo json_encode([
                    'success'            => true,
                    'gateway'            => 'cashfree',
                    'payment_session_id' => $res['payment_session_id'],
                    'cf_order_id'        => $res['cf_order_id'],
                    'environment'        => $res['environment']
                ]);
            } else {
                $providerStatus = (int)($res['http_status'] ?? 0);
                $configurationError = !empty($res['configuration_error']);
                if (PaymentManager::shouldRetireProviderReservation($res, true)) {
                    $failReservation = $db->prepare("UPDATE payment_transactions SET status = 'failed', notes = 'Cashfree rejected the order request' WHERE id = ? AND gateway = 'cashfree' AND status = 'pending' AND gateway_order_id = ?");
                    $failReservation->execute([$providerReservationId, $providerOrderIdToCreate]);
                }
                $retryable = !empty($res['ambiguous']) || $providerStatus === 0 || in_array($providerStatus, [408, 425, 429], true);
                http_response_code($retryable || $configurationError ? 503 : 400);
                echo json_encode(['success' => false, 'error' => ($retryable || $configurationError) ? 'payment_status_unavailable' : 'cashfree_order_rejected', 'message' => ($retryable || $configurationError) ? 'Cashfree order creation could not be confirmed. Retry this same order later; do not select another payment method.' : 'Cashfree rejected the order request. Please contact support.']);
            }
            break;

        case 'cod':
            $fee = max(0.0, (float)($order['payment_fee'] ?? 0));
            $totalWithFee = $amount;

            if (!$persistPaymentIntent([
                'order_number'    => $orderNumber,
                'customer_name'   => $customerName,
                'customer_phone'  => $customerPhone,
                'gateway'         => 'cod',
                'payment_method'  => 'cash_on_delivery',
                'amount'          => $totalWithFee,
                'currency'        => 'INR',
                'status'          => 'pending',
                'webhook_payload' => [
                    'ip'           => $clientIp,
                    'user_agent'   => $userAgent,
                    'handling_fee' => $fee
                ],
                'notes'           => 'Cash on Delivery Booking'
            ])) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Payment method could not be saved to the order ledger. Please retry.']);
                break;
            }

            echo json_encode([
                'success'      => true,
                'gateway'      => 'cod',
                'order_number' => $orderNumber,
                'handling_fee' => $fee,
                'total_amount' => $totalWithFee
            ]);
            break;

        case 'whatsapp':
        case 'whatsapp_pay':
            if (!$persistPaymentIntent([
                'order_number'    => $orderNumber,
                'customer_name'   => $customerName,
                'customer_phone'  => $customerPhone,
                'gateway'         => 'whatsapp_pay',
                'payment_method'  => 'whatsapp',
                'amount'          => $amount,
                'currency'        => 'INR',
                'status'          => 'pending',
                'notes'           => 'Direct WhatsApp Order Initiated'
            ])) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Payment method could not be saved to the order ledger. Please retry.']);
                break;
            }

            echo json_encode([
                'success'      => true,
                'gateway'      => 'whatsapp_pay',
                'order_number' => $orderNumber,
                'amount'       => $amount
            ]);
            break;

        case 'bank_wire':
        case 'neft':
            if (!$persistPaymentIntent([
                'order_number'    => $orderNumber,
                'customer_name'   => $customerName,
                'customer_phone'  => $customerPhone,
                'gateway'         => 'direct_upi',
                'payment_method'  => 'bank_wire',
                'amount'          => $amount,
                'currency'        => 'INR',
                'status'          => 'pending',
                'notes'           => 'B2B Bank Wire / NEFT Booking'
            ])) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Payment method could not be saved to the order ledger. Please retry.']);
                break;
            }

            echo json_encode([
                'success'      => true,
                'gateway'      => 'bank_wire',
                'order_number' => $orderNumber,
                'amount'       => $amount
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Unsupported payment gateway: ' . $gateway]);
    }
    $paymentResponse = ob_get_clean();
    if ($db->inTransaction()) {
        if ((int)http_response_code() >= 400) $db->rollBack();
        else $db->commit();
    }
    echo $paymentResponse;
} catch (\Throwable $e) {
    while (ob_get_level() > $paymentResponseBufferLevel) ob_end_clean();
    if ($db->inTransaction()) {
        try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
    }
    error_log('Payment order creation API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Payment could not be started. Please try again shortly.']);
}
