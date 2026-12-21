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

// Only the order owner, its guest checkout session, or an administrator may
// create a payment intent. Amount and method remain sourced from the saved row.
$currentUser = Auth::getCurrentUser();
$isAdmin = dt_api_is_admin();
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
            $res = PaymentManager::createRazorpayOrder($orderNumber, $amount, $customerEmail, $customerPhone);
            if ($res['success']) {
                if (!$persistPaymentIntent([
                    'order_number'     => $orderNumber,
                    'customer_name'    => $customerName,
                    'customer_phone'   => $customerPhone,
                    'gateway'          => 'razorpay',
                    'payment_method'   => 'online',
                    'amount'           => $amount,
                    'currency'         => 'INR',
                    'status'           => 'pending',
                    'gateway_order_id' => $res['gateway_order_id'] ?? null,
                    'webhook_payload'  => [
                        'ip'         => $clientIp,
                        'user_agent' => $userAgent,
                        'timestamp'  => time()
                    ],
                    'notes'            => 'Razorpay Order Created'
                ])) {
                    http_response_code(503);
                    echo json_encode(['success' => false, 'error' => 'Payment order was created but could not be safely recorded. Please contact support before retrying.']);
                    break;
                }
                echo json_encode([
                    'success'          => true,
                    'gateway'          => 'razorpay',
                    'gateway_order_id' => $res['gateway_order_id'],
                    'key_id'           => $res['key_id'],
                    'amount_paise'     => $res['amount_paise'],
                    'currency'         => $res['currency']
                ]);
            } else {
                http_response_code(400);
                echo json_encode($res);
            }
            break;

        case 'cashfree':
            $res = PaymentManager::createCashfreeOrder($orderNumber, $amount, $customerPhone, $customerName, $customerEmail);
            if ($res['success']) {
                if (!$persistPaymentIntent([
                    'order_number'     => $orderNumber,
                    'customer_name'    => $customerName,
                    'customer_phone'   => $customerPhone,
                    'gateway'          => 'cashfree',
                    'payment_method'   => 'cashfree_pg',
                    'amount'           => $amount,
                    'currency'         => 'INR',
                    'status'           => 'pending',
                    'gateway_order_id' => $res['cf_order_id'] ?? null,
                    'webhook_payload'  => [
                        'ip'         => $clientIp,
                        'user_agent' => $userAgent,
                        'timestamp'  => time()
                    ],
                    'notes'            => 'Cashfree Session Created'
                ])) {
                    http_response_code(503);
                    echo json_encode(['success' => false, 'error' => 'Payment session was created but could not be safely recorded. Please contact support before retrying.']);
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
                http_response_code(400);
                echo json_encode($res);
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
} catch (\Throwable $e) {
    error_log('Payment order creation API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Payment could not be started. Please try again shortly.']);
}
