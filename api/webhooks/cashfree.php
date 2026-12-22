<?php
/**
 * cashfree.php — Official Cashfree Server-to-Server Webhook Receiver
 * Handles PAYMENT_SUCCESS_WEBHOOK, ORDER_PAID, ORDER_FAILED, ORDER_EXPIRED, PAYMENT_FAILED_WEBHOOK
 * DT Brand's & Jai Hanuman Tex
 */

header('Content-Type: application/json; charset=utf-8');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';

use DTBrand\Database;
use DTBrand\PaymentManager;

$rawBody = file_get_contents('php://input');
$rawSignature = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '';
$rawTimestamp = $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '';
$signature = is_string($rawSignature) && strlen($rawSignature) <= 256 ? $rawSignature : '';
$timestamp = (is_string($rawTimestamp) || is_int($rawTimestamp)) && strlen((string)$rawTimestamp) <= 32 ? (string)$rawTimestamp : '';

if (!is_string($rawBody) || $rawBody === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Empty webhook payload']);
    exit;
}
if (strlen($rawBody) > 1048576) {
    http_response_code(413);
    echo json_encode(['status' => 'error', 'message' => 'Webhook payload is too large']);
    exit;
}

$cfGate = PaymentManager::getGateway('cashfree');
$cfg = $cfGate['config'] ?? [];
$webhookSecret = trim((string)($cfg['webhook_secret'] ?? ($cfg['secret_key'] ?? (getenv('CASHFREE_WEBHOOK_SECRET') ?: getenv('CASHFREE_SECRET_KEY') ?: ''))));

if (empty($webhookSecret)) {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Cashfree webhook secret not configured']);
    exit;
}

if (empty($signature) || empty($timestamp)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Missing Cashfree webhook signature or timestamp']);
    exit;
}

if (!PaymentManager::verifyCashfreeWebhookSignature($rawBody, $signature, $timestamp)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree webhook signature']);
    exit;
}

$event = json_decode($rawBody, true);
if (!is_array($event)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid JSON payload']);
    exit;
}

$eventData = $event['data'] ?? [];
$orderData = $eventData['order'] ?? [];
$paymentData = $eventData['payment'] ?? [];
if (!is_array($eventData) || !is_array($orderData) || !is_array($paymentData)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree event data.']);
    exit;
}
$rawPaymentStatus = $paymentData['payment_status'] ?? null;
$rawPaymentMessage = $paymentData['payment_message'] ?? null;
if (($rawPaymentStatus !== null && (!is_string($rawPaymentStatus) || strlen($rawPaymentStatus) > 100))
    || ($rawPaymentMessage !== null && (!is_string($rawPaymentMessage) || strlen($rawPaymentMessage) > 500))) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree payment status/details.']);
    exit;
}
$rawEventType = $event['type'] ?? ($paymentData['payment_status'] ?? 'cashfree.webhook');
if (!is_string($rawEventType) || strlen($rawEventType) > 100 || preg_match('/[\x00-\x1F\x7F]/', $rawEventType)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree event type.']);
    exit;
}
$eventType = trim($rawEventType);
if ($eventType === '') {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree event type.']);
    exit;
}

$rawCfOrderId = $orderData['order_id'] ?? '';
$rawCfPaymentId = $paymentData['cf_payment_id'] ?? '';
$rawEventId = $event['id'] ?? null;
foreach (['order_id' => $rawCfOrderId, 'cf_payment_id' => $rawCfPaymentId, 'event_id' => $rawEventId] as $field => $value) {
    if ($value !== null && (!(is_string($value) || is_int($value)) || strlen((string)$value) > 120)) {
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree payment identifier.']);
        exit;
    }
}
$cfOrderId = trim((string)$rawCfOrderId);
$cfPaymentId = trim((string)$rawCfPaymentId);
$rawOrderAmount = $orderData['order_amount'] ?? 0;
if (!(is_int($rawOrderAmount) || is_float($rawOrderAmount) || (is_string($rawOrderAmount) && preg_match('/^[0-9]{1,10}(?:\\.[0-9]{1,2})?$/D', $rawOrderAmount)))
    || !is_finite((float)$rawOrderAmount) || (float)$rawOrderAmount < 0 || (float)$rawOrderAmount > 9999999999.99) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree order amount.']);
    exit;
}
$rawOrderCurrency = $orderData['order_currency'] ?? 'INR';
if (!is_string($rawOrderCurrency) || strlen($rawOrderCurrency) > 10) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree order currency.']);
    exit;
}
$cashfreePaymentDetails = PaymentManager::getCashfreeWebhookPaymentDetails($eventData);
$rawAmount = $cashfreePaymentDetails['amount'];
if (!(is_int($rawAmount) || is_float($rawAmount) || (is_string($rawAmount) && preg_match('/^[0-9]{1,10}(?:\\.[0-9]{1,2})?$/D', $rawAmount)))
    || !is_finite((float)$rawAmount) || (float)$rawAmount < 0 || (float)$rawAmount > 9999999999.99) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree payment amount.']);
    exit;
}
$rawCurrency = $cashfreePaymentDetails['currency'];
if (!is_string($rawCurrency) || strlen($rawCurrency) > 10) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree currency.']);
    exit;
}
$eventId = trim((string)($rawEventId ?? ($cfPaymentId !== '' ? 'cf_' . $cfPaymentId . '_' . $eventType : 'cf_' . hash('sha256', $rawBody))));
if ($eventId === '' || strlen($eventId) > 120) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Cashfree event identifier.']);
    exit;
}

$db = Database::getConnection();
if ($db === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Webhook storage is temporarily unavailable.']);
    exit;
}

// Replay protection & idempotency ledger
$webhookRec = PaymentManager::recordWebhookEvent('cashfree', $eventId, $eventType, $signature, $event, 'PROCESSING');
if (($webhookRec['status'] ?? '') === 'STORAGE_FAILED') {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Webhook could not be recorded; retry delivery.']);
    exit;
}
if (empty($webhookRec['idempotent']) || ($webhookRec['status'] ?? '') === 'REPLAY_IGNORED') {
    http_response_code(200);
    echo json_encode([
        'status'  => 'success',
        'event'   => $eventType,
        'note'    => 'REPLAY_IGNORED',
        'message' => 'Duplicate Cashfree webhook event ignored cleanly'
    ]);
    exit;
}

$orderNumber = '';
if ($cfOrderId !== '') {
    if ($db && !Database::isMockMode()) {
        try {
            $st = $db->prepare("SELECT order_number FROM payment_transactions WHERE gateway_order_id = ? AND gateway = 'cashfree' ORDER BY id DESC LIMIT 1");
            $st->execute([$cfOrderId]);
            $found = $st->fetchColumn();
            if ($found) {
                $orderNumber = (string)$found;
            }
        } catch (\Throwable $e) {}
    }
    if ($orderNumber === '') {
        $orderNumber = preg_replace('/_\d{10,}$/', '', $cfOrderId);
    }
}

$amount = (float)$rawAmount;
$currency = $rawCurrency;
$paymentStatus = strtoupper((string)($paymentData['payment_status'] ?? ($event['type'] ?? '')));
$pmRaw = $paymentData['payment_group'] ?? ($paymentData['payment_method'] ?? 'cashfree_pg');
$paymentMethod = is_array($pmRaw) ? (string)(array_key_first($pmRaw) ?? 'cashfree_pg') : (string)$pmRaw;

if ($orderNumber !== '') {
    try {
        if (in_array($paymentStatus, ['SUCCESS', 'PAYMENT_SUCCESS_WEBHOOK', 'ORDER_PAID'], true)) {
            $ownsCaptureTransaction = !$db->inTransaction();
            try {
                if ($ownsCaptureTransaction) $db->beginTransaction();
                $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
                $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
                $orderLock = $db->prepare('SELECT id FROM orders WHERE order_number = ? LIMIT 1' . $lockClause);
                $orderLock->execute([$orderNumber]);
                if (!$orderLock->fetchColumn()) throw new RuntimeException('Saved Cashfree order could not be locked.');

                $storedOrderMatches = PaymentManager::verifyStoredCapture(
                    $orderNumber,
                    'cashfree',
                    $cfOrderId,
                    (float)$rawOrderAmount,
                    $rawOrderCurrency
                );
                if (!$storedOrderMatches) {
                    if ($ownsCaptureTransaction && $db->inTransaction()) $db->rollBack();
                    error_log("Cashfree compatibility webhook rejected: saved order mismatch for {$orderNumber}");
                    PaymentManager::updateWebhookEventStatus('cashfree', $eventId, 'FAILED');
                    http_response_code(202);
                    echo json_encode(['status' => 'error', 'message' => 'Cashfree order does not match the saved order.']);
                    exit;
                }

                $captureMatchesOrder = PaymentManager::verifyStoredCapture($orderNumber, 'cashfree', $cfOrderId, $amount, $currency);
                $otherCaptureStmt = $db->prepare("SELECT COUNT(*) FROM payment_transactions
                    WHERE order_number = ? AND status = 'captured'
                    AND (gateway <> 'cashfree' OR gateway_payment_id IS NULL OR gateway_payment_id = '' OR gateway_payment_id <> ?)");
                $otherCaptureStmt->execute([$orderNumber, $cfPaymentId]);
                $hasOtherCapture = (int)$otherCaptureStmt->fetchColumn() > 0;
                $shouldSettleOrder = $captureMatchesOrder && !$hasOtherCapture;

                $captureNotes = !$captureMatchesOrder
                    ? 'Cashfree capture amount/currency mismatch; payment reconciliation review required.'
                    : ($hasOtherCapture
                        ? 'Multiple provider captures; payment reconciliation review required.'
                        : "Cashfree webhook: {$paymentStatus}");
                if (PaymentManager::recordTransaction([
                    'order_number'       => $orderNumber,
                    'gateway'            => 'cashfree',
                    'payment_method'     => $paymentMethod,
                    'amount'             => $amount,
                    'currency'           => $currency,
                    'status'             => 'captured',
                    'gateway_order_id'   => $cfOrderId,
                    'gateway_payment_id' => $cfPaymentId,
                    'gateway_event_id'   => $eventId,
                    'webhook_payload'    => $event,
                    'notes'              => $captureNotes
                ]) <= 0) throw new RuntimeException('Payment transaction could not be recorded.');
                if ($shouldSettleOrder && !PaymentManager::markOrderPaidAndAdjustStock($orderNumber, 'cashfree', $cfPaymentId, $event)) {
                    throw new RuntimeException('Payment capture is recorded, but order payment and stock reconciliation failed.');
                }
                if ($ownsCaptureTransaction && $db->inTransaction()) $db->commit();
            } catch (\Throwable $captureError) {
                if ($ownsCaptureTransaction && $db->inTransaction()) {
                    try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
                }
                throw $captureError;
            }
        } elseif (in_array($paymentStatus, ['FAILED', 'USER_DROPPED', 'ORDER_FAILED', 'ORDER_EXPIRED', 'PAYMENT_FAILED_WEBHOOK'], true)) {
            if (!PaymentManager::verifyStoredCapture($orderNumber, 'cashfree', $cfOrderId, (float)$rawOrderAmount, $rawOrderCurrency)) {
                error_log("Cashfree compatibility failure webhook rejected: order mismatch for {$orderNumber}");
                PaymentManager::updateWebhookEventStatus('cashfree', $eventId, 'FAILED');
                http_response_code(202);
                echo json_encode(['status' => 'error', 'message' => 'Payment does not match the saved order.']);
                exit;
            }
            if (PaymentManager::recordTransaction([
                'order_number'       => $orderNumber,
                'gateway'            => 'cashfree',
                'payment_method'     => $paymentMethod,
                'amount'             => $amount,
                'currency'           => $currency,
                'status'             => 'failed',
                'failure_reason'     => (string)($paymentData['payment_message'] ?? $paymentStatus),
                'gateway_order_id'   => $cfOrderId,
                'gateway_payment_id' => $cfPaymentId,
                'gateway_event_id'   => $eventId,
                'webhook_payload'    => $event,
                'notes'              => "Cashfree webhook failure: {$paymentStatus}"
            ]) <= 0) throw new RuntimeException('Failed payment transaction could not be recorded.');
            // A failed gateway attempt does not make the order itself terminal.
            // Keep payment_status pending so the customer can retry and a later
            // success webhook can still pass verifyStoredCapture(). The failed
            // attempt is retained in payment_transactions above.
        }
    } catch (\Throwable $e) {
        error_log("Cashfree webhook error: " . $e->getMessage());
        PaymentManager::updateWebhookEventStatus('cashfree', $eventId, 'FAILED');
        http_response_code(503);
        echo json_encode(['status' => 'error', 'message' => 'Webhook processing failed; retry delivery.']);
        exit;
    }
}

if ($orderNumber === '' && in_array($paymentStatus, ['SUCCESS', 'PAYMENT_SUCCESS_WEBHOOK', 'ORDER_PAID', 'FAILED', 'USER_DROPPED', 'ORDER_FAILED', 'ORDER_EXPIRED', 'PAYMENT_FAILED_WEBHOOK'], true)) {
    PaymentManager::updateWebhookEventStatus('cashfree', $eventId, 'FAILED');
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Order lookup failed; retry delivery.']);
    exit;
}
if (!PaymentManager::updateWebhookEventStatus('cashfree', $eventId, 'PROCESSED')) {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Webhook result could not be saved; retry delivery.']);
    exit;
}
http_response_code(200);
echo json_encode(['status' => 'success', 'event_id' => $eventId]);
