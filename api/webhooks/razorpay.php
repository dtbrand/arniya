<?php
/**
 * razorpay.php — Official Razorpay Server-to-Server Webhook Receiver
 * Handles payment.captured, order.paid, payment.failed
 * DT Brand's & Jai Hanuman Tex
 */

header('Content-Type: application/json');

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
$rawSignature = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';
$signature = is_string($rawSignature) && strlen($rawSignature) <= 256 ? $rawSignature : '';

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

$rzpGate = PaymentManager::getGateway('razorpay');
$cfg = $rzpGate['config'] ?? [];
$webhookSecret = trim((string)($cfg['webhook_secret'] ?? (getenv('RAZORPAY_WEBHOOK_SECRET') ?: '')));

if ($webhookSecret === '') {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Razorpay webhook secret not configured']);
    exit;
}

if (empty($signature)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Missing X-Razorpay-Signature header']);
    exit;
}

if (!PaymentManager::verifyRazorpayWebhookSignature($rawBody, $signature)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Invalid webhook signature']);
    exit;
}

$event = json_decode($rawBody, true);
if (!is_array($event) || !is_string($event['event'] ?? null) || trim($event['event']) === ''
    || strlen($event['event']) > 100 || preg_match('/[\x00-\x1F\x7F]/', $event['event'])) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay event payload.']);
    exit;
}
$eventType = trim($event['event']);
$rawEventId = $_SERVER['HTTP_X_RAZORPAY_EVENT_ID'] ?? ($event['id'] ?? ($event['event_id'] ?? ('rzp_' . hash('sha256', $rawBody))));
if (!(is_string($rawEventId) || is_int($rawEventId)) || strlen((string)$rawEventId) > 120) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay event identifier.']);
    exit;
}
$eventId = trim((string)$rawEventId);
if ($eventId === '' || strlen($eventId) > 120) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay event identifier.']);
    exit;
}

$db = Database::getConnection();
if ($db === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Webhook storage is temporarily unavailable.']);
    exit;
}

// Section 28: Webhook Replay Protection & Idempotency Audit
$webhookRec = PaymentManager::recordWebhookEvent('razorpay', $eventId, $eventType, $signature, $event, 'PROCESSING');
if (($webhookRec['status'] ?? '') === 'STORAGE_FAILED') {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Webhook could not be recorded; retry delivery.']);
    exit;
}
if (!$webhookRec['idempotent'] || ($webhookRec['status'] ?? '') === 'REPLAY_IGNORED') {
    http_response_code(200);
    echo json_encode([
        'status'  => 'success',
        'event'   => $eventType,
        'note'    => 'REPLAY_IGNORED',
        'message' => 'Duplicate webhook event received and ignored. Stock not decremented.'
    ]);
    exit;
}

$payload = $event['payload']['payment']['entity'] ?? ($event['payload']['order']['entity'] ?? []);
if (!is_array($payload)) {
    PaymentManager::updateWebhookEventStatus('razorpay', $eventId, 'FAILED');
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay payment entity.']);
    exit;
}

foreach (['id', 'order_id', 'receipt', 'status', 'currency', 'method'] as $field) {
    $value = $payload[$field] ?? null;
    if ($value !== null && !(is_string($value) || is_int($value))) {
        PaymentManager::updateWebhookEventStatus('razorpay', $eventId, 'FAILED');
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay payment field.']);
        exit;
    }
    if ($value !== null && strlen((string)$value) > 128) {
        PaymentManager::updateWebhookEventStatus('razorpay', $eventId, 'FAILED');
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Razorpay payment field exceeds its allowed length.']);
        exit;
    }
}
$rawNotes = $payload['notes'] ?? [];
if (!is_array($rawNotes)) {
    PaymentManager::updateWebhookEventStatus('razorpay', $eventId, 'FAILED');
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay payment notes.']);
    exit;
}
if (array_key_exists('order_number', $rawNotes)
    && (!(is_string($rawNotes['order_number']) || is_int($rawNotes['order_number'])) || strlen((string)$rawNotes['order_number']) > 128)) {
    PaymentManager::updateWebhookEventStatus('razorpay', $eventId, 'FAILED');
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay order reference.']);
    exit;
}
foreach (['error_description', 'error_reason'] as $field) {
    $value = $payload[$field] ?? null;
    if ($value !== null && (!(is_string($value) || is_int($value)) || strlen((string)$value) > 500)) {
        PaymentManager::updateWebhookEventStatus('razorpay', $eventId, 'FAILED');
        http_response_code(400);
        echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay failure details.']);
        exit;
    }
}

$rawAmountMinor = $eventType === 'order.paid' ? ($payload['amount_paid'] ?? ($payload['amount'] ?? 0)) : ($payload['amount'] ?? 0);
if (!(is_int($rawAmountMinor) || (is_string($rawAmountMinor) && preg_match('/^(?:0|[1-9][0-9]{0,11})$/D', $rawAmountMinor)))) {
    PaymentManager::updateWebhookEventStatus('razorpay', $eventId, 'FAILED');
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid Razorpay payment amount.']);
    exit;
}

$paymentId = $payload['id'] ?? '';
$orderId = $payload['order_id'] ?? '';
$receipt = $payload['receipt'] ?? ($payload['notes']['order_number'] ?? '');
$amountMinor = ($eventType === 'order.paid')
    ? (int)($payload['amount_paid'] ?? ($payload['amount'] ?? 0))
    : (int)($payload['amount'] ?? 0);
$amount = $amountMinor / 100;
$status = $payload['status'] ?? '';

if (empty($receipt) && in_array($eventType, ['payment.captured', 'payment.authorized', 'payment.failed', 'order.paid'], true)) {
    PaymentManager::updateWebhookEventStatus('razorpay', (string)$eventId, 'FAILED');
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Payment event is missing its order reference.']);
    exit;
}

if (!empty($receipt)) {
    try {
        if ($eventType === 'payment.captured' || $eventType === 'order.paid') {
            $captureOrderId = (string)($payload['order_id'] ?? ($payload['id'] ?? ''));
            if (!PaymentManager::verifyStoredCapture($receipt, 'razorpay', $captureOrderId, $amount, (string)($payload['currency'] ?? 'INR'))) {
                error_log("Razorpay compatibility webhook rejected: order or amount mismatch for {$receipt}");
                PaymentManager::updateWebhookEventStatus('razorpay', (string)$eventId, 'FAILED');
                http_response_code(202);
                echo json_encode(['success' => false, 'message' => 'Payment does not match the saved order.']);
                exit;
            }
            // Persist the verified provider capture first. If stock adjustment
            // fails, reconciliation must still show the real captured funds.
            if (PaymentManager::recordTransaction([
                'order_number'        => $receipt,
                'gateway'             => 'razorpay',
                'payment_method'      => $payload['method'] ?? 'online',
                'amount'              => $amount,
                'currency'            => $payload['currency'] ?? 'INR',
                'status'              => 'captured',
                'gateway_order_id'    => $orderId,
                'gateway_payment_id'  => $paymentId,
                'gateway_event_id'    => $eventId,
                'webhook_payload'     => $event,
                'notes'               => "Webhook event: {$eventType}"
            ]) <= 0) throw new RuntimeException('Payment transaction could not be recorded.');
            if (!PaymentManager::markOrderPaidAndAdjustStock($receipt, 'razorpay', $paymentId, $payload)) {
                throw new RuntimeException('Payment capture is recorded, but order payment and stock reconciliation failed.');
            }
        } elseif ($eventType === 'payment.failed') {
            $errorDesc = $payload['error_description'] ?? ($payload['error_reason'] ?? 'Payment failed');
            if (PaymentManager::recordTransaction([
                'order_number'        => $receipt,
                'gateway'             => 'razorpay',
                'payment_method'      => $payload['method'] ?? 'online',
                'amount'              => $amount,
                'currency'            => $payload['currency'] ?? 'INR',
                'status'              => 'failed',
                'failure_reason'      => $errorDesc,
                'gateway_order_id'    => $orderId,
                'gateway_payment_id'  => $paymentId,
                'gateway_event_id'    => $eventId,
                'webhook_payload'     => $event,
                'notes'               => "Payment failed: {$errorDesc}"
            ]) <= 0) throw new RuntimeException('Failed payment transaction could not be recorded.');
        }
    } catch (\Throwable $e) {
        error_log("Razorpay webhook error: " . $e->getMessage());
        PaymentManager::updateWebhookEventStatus('razorpay', (string)$eventId, 'FAILED');
        http_response_code(503);
        echo json_encode(['status' => 'error', 'message' => 'Webhook processing failed; retry delivery.']);
        exit;
    }
}

if (!PaymentManager::updateWebhookEventStatus('razorpay', (string)$eventId, 'PROCESSED')) {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Webhook result could not be saved; retry delivery.']);
    exit;
}
http_response_code(200);
echo json_encode(['status' => 'success', 'event' => $eventType, 'event_id' => $eventId]);
