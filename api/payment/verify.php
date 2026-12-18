<?php
require_once __DIR__ . '/../cors.php';
cors_json();

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use POST to verify a payment.']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/PhoneNumber.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\Database;
use DTBrand\PaymentManager;
use DTBrand\Auth;

Auth::initSession();

$rawInput = file_get_contents('php://input');
$decodedInput = json_decode($rawInput, true);
$input = is_array($decodedInput) ? $decodedInput : $_POST;
foreach (['gateway', 'order_number', 'razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature', 'utr_reference', 'utr', 'cf_payment_id', 'cf_order_id', 'gateway_order_id', 'csrf_token', '_csrf'] as $field) {
    if (array_key_exists($field, $input) && !is_string($input[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'message' => 'Payment verification fields must be plain text.']);
        exit;
    }
}
foreach (['gateway' => 30, 'order_number' => 128, 'razorpay_order_id' => 128, 'razorpay_payment_id' => 128,
    'razorpay_signature' => 256, 'utr_reference' => 32, 'utr' => 32, 'cf_payment_id' => 128,
    'cf_order_id' => 128, 'gateway_order_id' => 128, 'csrf_token' => 512, '_csrf' => 512] as $field => $maxLength) {
    if (array_key_exists($field, $input) && strlen($input[$field]) > $maxLength) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Payment verification field exceeds its allowed length.']);
        exit;
    }
}
dt_api_require_csrf(null, $input);

$gateway = trim($input['gateway'] ?? '');
$orderNumber = trim($input['order_number'] ?? '');

if (empty($gateway) || empty($orderNumber)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing gateway or order number']);
    exit;
}
if (!in_array($gateway, ['razorpay', 'direct_upi', 'cashfree'], true)
    || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $orderNumber)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_payment_request', 'message' => 'Payment gateway or order number is invalid.']);
    exit;
}

$db = Database::getConnection();
if ($db === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Payment verification is unavailable while order storage is offline.']);
    exit;
}

try {
    $orderStmt = $db->prepare("SELECT customer_id, customer_phone, payment_status, payment_method FROM orders WHERE order_number = ? LIMIT 1");
    $orderStmt->execute([$orderNumber]);
    $savedOrder = $orderStmt->fetch(\PDO::FETCH_ASSOC);
} catch (\Throwable $e) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'Saved order could not be verified.']);
    exit;
}
if (!$savedOrder) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Order not found.']);
    exit;
}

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
$orderCustomerId = (int)($savedOrder['customer_id'] ?? 0);
$phoneDigits = static fn($value): string => \DTBrand\PhoneNumber::ownershipKey((string)$value);
$sessionAccessAt = (int)($_SESSION['_checkout_order_access'][$orderNumber] ?? 0);
$hasGuestSessionAccess = $sessionAccessAt > 0 && $sessionAccessAt >= time() - 7200;
$isOwner = ($userId > 0 && $orderCustomerId > 0 && $userId === $orderCustomerId)
    || ($userId > 0 && $phoneDigits($currentUser['phone'] ?? '') !== ''
        && $phoneDigits($currentUser['phone'] ?? '') === $phoneDigits($savedOrder['customer_phone'] ?? ''));
if (!$isAdmin && !$isOwner && !$hasGuestSessionAccess) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'You cannot verify payment for this order.']);
    exit;
}
if (strtolower((string)($savedOrder['payment_status'] ?? '')) === 'paid') {
    echo json_encode(['success' => true, 'already_paid' => true, 'message' => 'Order is already paid.']);
    exit;
}
if (strtolower((string)($savedOrder['payment_status'] ?? '')) !== 'pending') {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'This order is not awaiting payment.']);
    exit;
}

// Keep the transaction ledger capture and the order/stock commit atomic. A
// failed inventory reconciliation must leave the gateway attempt recoverable.
$commitVerifiedCapture = static function (string $gatewayName, string $gatewayOrderId, string $paymentId, ?string $signature = null) use ($db, $orderNumber): bool {
    $ownsTransaction = false;
    try {
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $ownsTransaction = true;
        }
        $lock = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $lookup = $db->prepare('SELECT id FROM payment_transactions WHERE order_number = ? AND gateway = ? AND gateway_order_id = ? ORDER BY id DESC LIMIT 1' . $lock);
        $lookup->execute([$orderNumber, $gatewayName, $gatewayOrderId]);
        $transactionId = (int)$lookup->fetchColumn();
        if ($transactionId <= 0) throw new \RuntimeException('The verified payment transaction was not found.');

        if ($gatewayName === 'razorpay') {
            $update = $db->prepare("UPDATE payment_transactions SET status = 'captured', gateway_payment_id = ?, gateway_signature = ?, updated_at = NOW() WHERE id = ?");
            $update->execute([$paymentId, (string)$signature, $transactionId]);
        } else {
            $update = $db->prepare("UPDATE payment_transactions SET status = 'captured', gateway_payment_id = ?, updated_at = NOW() WHERE id = ?");
            $update->execute([$paymentId, $transactionId]);
        }
        if (!PaymentManager::markOrderPaidAndAdjustStock($orderNumber, $gatewayName, $paymentId)) {
            throw new \RuntimeException('Verified payment could not be committed with inventory reconciliation.');
        }
        if ($ownsTransaction && $db->inTransaction()) $db->commit();
        return true;
    } catch (\Throwable $commitError) {
        if ($ownsTransaction && $db->inTransaction()) {
            try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
        }
        error_log('Verified payment ledger/order commit failed: ' . $commitError->getMessage());
        return false;
    }
};

try {
    switch ($gateway) {
        case 'razorpay':
            $rzpOrderId = trim((string)($input['razorpay_order_id'] ?? ''));
            $rzpPaymentId = trim((string)($input['razorpay_payment_id'] ?? ''));
            $rzpSignature = trim((string)($input['razorpay_signature'] ?? ''));

            if (empty($rzpOrderId) || empty($rzpPaymentId) || empty($rzpSignature)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Incomplete Razorpay signature payload']);
                exit;
            }

            $isValid = PaymentManager::verifyRazorpaySignature($rzpOrderId, $rzpPaymentId, $rzpSignature);
            if ($isValid) {
                $gatewayCheck = PaymentManager::verifyRazorpayPaymentDetails($rzpOrderId, $rzpPaymentId);
                if (empty($gatewayCheck['verified'])) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => $gatewayCheck['error'] ?? 'Razorpay could not confirm this payment.']);
                    exit;
                }
                $txStmt = $db ? $db->prepare("SELECT amount FROM payment_transactions WHERE order_number = ? AND gateway = 'razorpay' AND gateway_order_id = ? ORDER BY id DESC LIMIT 1") : null;
                if (!$txStmt) {
                    http_response_code(503);
                    echo json_encode(['success' => false, 'error' => 'Payment order could not be verified.']);
                    exit;
                }
                $txStmt->execute([$orderNumber, $rzpOrderId]);
                $expectedAmount = $txStmt->fetchColumn();
                if ($expectedAmount === false || !PaymentManager::verifyStoredCapture($orderNumber, 'razorpay', $rzpOrderId, (float)$gatewayCheck['amount'], (string)$gatewayCheck['currency'])) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'Payment does not match the saved order.']);
                    exit;
                }
                if (!$commitVerifiedCapture('razorpay', $rzpOrderId, $rzpPaymentId, $rzpSignature)) {
                    http_response_code(503);
                    echo json_encode(['success' => false, 'error' => 'Verified payment could not be committed to the order. Please retry.']);
                    exit;
                }

                echo json_encode([
                    'success'            => true,
                    'message'            => 'Razorpay payment verified, captured, and stock adjusted successfully',
                    'gateway_payment_id' => $rzpPaymentId
                ]);
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Invalid Razorpay payment signature']);
            }
            break;

        case 'direct_upi':
            $utr = trim((string)($input['utr_reference'] ?? ($input['utr'] ?? '')));
            if (!preg_match('/^\d{12}$/', $utr)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Please provide a valid 12-digit UPI UTR / Transaction Reference Number']);
                exit;
            }

            if (!in_array(strtolower((string)($savedOrder['payment_method'] ?? '')), ['direct_upi', 'upi'], true)) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'UTR submission is only available for Direct UPI orders.']);
                exit;
            }

            $utrCheck = $db->prepare("SELECT order_number FROM payment_transactions WHERE utr_reference = ? AND order_number <> ? AND status <> 'failed' LIMIT 1");
            $utrCheck->execute([$utr, $orderNumber]);
            if ($utrCheck->fetchColumn()) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'This UTR reference has already been submitted for another order.']);
                exit;
            }

            if ($db) {
                $pendingTx = $db->prepare("SELECT id FROM payment_transactions WHERE order_number = ? AND gateway = 'direct_upi' AND status IN ('pending', 'authorized') ORDER BY id DESC LIMIT 1");
                $pendingTx->execute([$orderNumber]);
                $pendingTxId = (int)$pendingTx->fetchColumn();
                if ($pendingTxId <= 0) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'No pending Direct UPI payment attempt exists for this order.']);
                    exit;
                }
                $stmt = $db->prepare("
                    UPDATE `payment_transactions` 
                    SET `utr_reference` = :utr, `status` = 'authorized', `notes` = 'Customer submitted UTR reference', `updated_at` = NOW()
                    WHERE `id` = :id AND `order_number` = :ord AND `gateway` = 'direct_upi' AND `status` IN ('pending', 'authorized')
                ");
                try {
                    $stmt->execute([':utr' => $utr, ':id' => $pendingTxId, ':ord' => $orderNumber]);
                } catch (\Throwable $utrWriteError) {
                    if ((string)$utrWriteError->getCode() === '23000') {
                        http_response_code(409);
                        echo json_encode(['success' => false, 'error' => 'This UTR reference has already been submitted for another payment.']);
                        exit;
                    }
                    throw $utrWriteError;
                }
                if ($stmt->rowCount() < 1) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'No pending Direct UPI payment attempt exists for this order.']);
                    exit;
                }

                $db->prepare("UPDATE `orders` SET `payment_status` = 'pending', `payment_gateway` = 'direct_upi' WHERE `order_number` = ?")
                    ->execute([$orderNumber]);
                try {
                    $db->prepare("UPDATE `orders` SET `payment_utr` = ? WHERE `order_number` = ?")
                        ->execute([$utr, $orderNumber]);
                } catch (\Throwable $optionalSchemaField) {
                    // The transaction ledger remains authoritative on older
                    // installations that have not added orders.payment_utr.
                }
            }

            echo json_encode([
                'success' => true,
                'message' => 'UPI UTR reference recorded successfully. Order awaiting admin verification.',
                'utr'     => $utr
            ]);
            break;

        case 'cashfree':
            $cfPaymentId = trim((string)($input['cf_payment_id'] ?? ''));
            $cfOrderId = trim((string)($input['cf_order_id'] ?? ($input['gateway_order_id'] ?? '')));

            $cfCheck = PaymentManager::verifyCashfreeOrderPayment($orderNumber, $cfPaymentId, $cfOrderId);
            if (empty($cfCheck['verified'])) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error'   => $cfCheck['error'] ?? 'Cashfree payment could not be verified'
                ]);
                exit;
            }
            $verifiedPaymentId = (string)($cfCheck['cf_payment_id'] ?? $cfPaymentId);
            $verifiedOrderId = $cfOrderId !== '' ? $cfOrderId : (string)($cfCheck['cf_order_id'] ?? '');
            if (empty($cfCheck['payment_amount']) || !PaymentManager::verifyStoredCapture($orderNumber, 'cashfree', $verifiedOrderId, (float)$cfCheck['payment_amount'], 'INR')) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Payment does not match the saved order.']);
                exit;
            }

            if (!$commitVerifiedCapture('cashfree', $verifiedOrderId, $verifiedPaymentId)) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'Verified payment could not be committed to the order. Please retry.']);
                exit;
            }

            echo json_encode([
                'success'            => true,
                'gateway_payment_id' => $verifiedPaymentId,
                'message'            => 'Cashfree payment verified and stock adjusted successfully'
            ]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Unsupported payment verification gateway: ' . $gateway]);
    }
} catch (\Throwable $e) {
    error_log('Payment verification API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Payment verification could not be completed. Please contact support if payment was deducted.']);
}
