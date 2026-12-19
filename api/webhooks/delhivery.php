<?php
/**
 * api/webhooks/delhivery.php — Delhivery Logistics Push Tracking Webhook
 * DT Brand's & Jai Hanuman Tex
 */

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'status' => 'METHOD_NOT_ALLOWED']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/OrderManager.php';

use DTBrand\Database;
use DTBrand\OrderManager;

$rawPayload = file_get_contents('php://input');
if (!is_string($rawPayload) || $rawPayload === '' || strlen($rawPayload) > 1048576) {
    http_response_code(is_string($rawPayload) && strlen($rawPayload) > 1048576 ? 413 : 400);
    echo json_encode(['success' => false, 'status' => 'INVALID_OR_OVERSIZED_PAYLOAD']);
    exit;
}

$eventData = json_decode($rawPayload, true);
if (!is_array($eventData)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'status' => 'INVALID_JSON']);
    exit;
}

$pdo = Database::getConnection();

// Verify configured shared webhook secret/token if set in environment or integrations
$expectedSecret = trim((string)(getenv('DELHIVERY_WEBHOOK_SECRET') ?: ''));
if ($expectedSecret === '' && $pdo !== null && !Database::isMockMode()) {
    try {
        $cfgJson = $pdo->query("SELECT config_json FROM integrations WHERE slug = 'delhivery' LIMIT 1")->fetchColumn();
        $cfg = $cfgJson ? (json_decode((string)$cfgJson, true) ?: []) : [];
        $cand = trim((string)($cfg['webhook_secret'] ?? ''));
        if ($cand !== '' && strpos($cand, '•') === false) {
            $expectedSecret = $cand;
        }
    } catch (\Throwable $e) {}
}

if ($expectedSecret === '') {
    http_response_code(503);
    echo json_encode(['success' => false, 'status' => 'WEBHOOK_SECRET_NOT_CONFIGURED']);
    exit;
}
$rawProvidedSig = $_SERVER['HTTP_X_DELHIVERY_SIGNATURE'] ?? ($_SERVER['HTTP_X_WEBHOOK_TOKEN'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? ''));
$providedSig = is_string($rawProvidedSig) && strlen($rawProvidedSig) <= 256 ? trim($rawProvidedSig) : '';
$sigValid = hash_equals($expectedSecret, $providedSig)
    || hash_equals(hash_hmac('sha256', $rawPayload, $expectedSecret), $providedSig);
if (!$sigValid) {
    http_response_code(401);
    echo json_encode(['success' => false, 'status' => 'INVALID_WEBHOOK_SIGNATURE']);
    exit;
}

if ($pdo === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'status' => 'WEBHOOK_STORAGE_UNAVAILABLE']);
    exit;
}

$rawAwb = $eventData['Shipment']['AWB'] ?? ($eventData['waybill'] ?? ($eventData['awb'] ?? ''));
$rawStatus = $eventData['Shipment']['Status']['Status'] ?? ($eventData['status'] ?? '');
if (!(is_string($rawAwb) || is_int($rawAwb)) || strlen((string)$rawAwb) > 100) $rawAwb = '';
if (!is_string($rawStatus) || strlen($rawStatus) > 150 || preg_match('/[\x00-\x1F\x7F]/', $rawStatus)) $rawStatus = '';
$awb = trim((string)$rawAwb);
$status = strtolower(trim($rawStatus));
if ($awb === '' || $status === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'status' => 'TRACKING_FIELDS_REQUIRED']);
    exit;
}
if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,99}$/D', $awb)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'status' => 'TRACKING_FIELDS_REQUIRED']);
    exit;
}
$eventId = 'dlv_' . substr(hash('sha256', $rawPayload), 0, 60);

if ($pdo === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'status' => 'WEBHOOK_STORAGE_UNAVAILABLE']);
    exit;
}

try {
    // Claim or serialize this event by its unique key. Keep the claim, order
    // update, and processed marker in one transaction so concurrent retries
    // cannot reset a completed event or apply it twice.
    $pdo->beginTransaction();
    $insStmt = $pdo->prepare("
        INSERT INTO webhook_events
            (event_id, event_type, direction, source_gateway, payload_json, signature, status, attempts, created_at, updated_at)
        VALUES (?, ?, 'inbound', 'delhivery', ?, ?, 'processing', 1, NOW(), NOW())
        ON DUPLICATE KEY UPDATE attempts = attempts + 1, updated_at = NOW()
    ");
    $insStmt->execute([$eventId, 'shipment.' . substr(preg_replace('/[^a-z0-9_]+/', '_', $status), 0, 48), $rawPayload, $providedSig]);

    $lockSuffix = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $eventStmt = $pdo->prepare('SELECT id, status FROM webhook_events WHERE event_id = ? LIMIT 1' . $lockSuffix);
    $eventStmt->execute([$eventId]);
    $storedEvent = $eventStmt->fetch(\PDO::FETCH_ASSOC);
    if (!$storedEvent) {
        throw new \RuntimeException('Webhook event claim could not be read.');
    }
    if (($storedEvent['status'] ?? '') === 'processed') {
        $pdo->commit();
        echo json_encode(['success' => true, 'status' => 'REPLAY_IGNORED', 'event_id' => $eventId]);
        exit;
    }

    $newOrderStatus = null;
    if (strpos($status, 'delivered') !== false) {
        $newOrderStatus = 'delivered';
    } elseif (strpos($status, 'out for delivery') !== false || strpos($status, 'out_for_delivery') !== false) {
        $newOrderStatus = 'out_for_delivery';
    } elseif (strpos($status, 'in transit') !== false || strpos($status, 'dispatched') !== false || strpos($status, 'shipped') !== false) {
        $newOrderStatus = 'dispatched';
    } elseif (strpos($status, 'cancel') !== false) {
        $newOrderStatus = 'cancelled';
    } elseif (strpos($status, 'rto') !== false || strpos($status, 'return') !== false) {
        $newOrderStatus = 'returned';
    }
    if ($newOrderStatus !== null) {
        $statusUpdated = OrderManager::updateStatus($awb, $newOrderStatus, $awb, 'Delhivery Express', 'Delhivery Webhook', '', 'Delhivery Express');
        if (!$statusUpdated) {
            throw new \RuntimeException('Delhivery shipment status was not persisted.');
        }
    }

    $markStmt = $pdo->prepare("UPDATE webhook_events SET status = 'processed', updated_at = NOW() WHERE event_id = ?");
    $markStmt->execute([$eventId]);
    $pdo->commit();
} catch (\Throwable $e) {
    if ($pdo->inTransaction()) {
        try { $pdo->rollBack(); } catch (\Throwable $rollbackError) {}
    }
    error_log('Delhivery webhook error: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'status' => 'WEBHOOK_PROCESSING_FAILED']);
    exit;
}

echo json_encode(['success' => true, 'status' => 'DELHIVERY_WEBHOOK_PROCESSED', 'event_id' => $eventId]);
