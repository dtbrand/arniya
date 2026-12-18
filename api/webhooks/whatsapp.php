<?php
/**
 * api/webhooks/whatsapp.php — WhatsApp Cloud API Inbound Webhook & Verification Challenge
 * DT Brand's & Jai Hanuman Tex
 */

// 1. WhatsApp Verification Challenge (GET)
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'GET') {
    $verifyToken = trim((string)(getenv('WHATSAPP_VERIFY_TOKEN') ?: ''));
    $mode = $_GET['hub_mode'] ?? '';
    $token = $_GET['hub_verify_token'] ?? '';
    $challenge = $_GET['hub_challenge'] ?? '';

    if (!is_string($mode) || !is_string($token) || !is_string($challenge)
        || strlen($mode) > 32 || strlen($token) > 512 || strlen($challenge) > 512) {
        http_response_code(400);
        echo 'Invalid verification challenge';
        exit;
    }
    if ($verifyToken !== '' && $mode === 'subscribe' && hash_equals($verifyToken, $token)) {
        http_response_code(200);
        echo $challenge;
        exit;
    } else {
        http_response_code(403);
        echo 'Verification token mismatch';
        exit;
    }
}

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    echo json_encode(['error' => 'method_not_allowed']);
    exit;
}

// 2. Inbound Message / Status Webhook (POST)
if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

require_once __DIR__ . '/../../src/Database.php';

use DTBrand\Database;

$rawPayload = file_get_contents('php://input');
if (!is_string($rawPayload) || $rawPayload === '') {
    http_response_code(400);
    echo json_encode(['error' => 'empty_webhook_payload']);
    exit;
}
if (strlen($rawPayload) > 1048576) {
    http_response_code(413);
    echo json_encode(['error' => 'webhook_payload_too_large']);
    exit;
}
$eventData = json_decode($rawPayload, true);
if (!is_array($eventData)) {
    http_response_code(400);
    echo json_encode(['error' => 'invalid_webhook_payload']);
    exit;
}
$appSecret = (string)(getenv('WHATSAPP_APP_SECRET') ?: '');
$rawSignature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
$signature = is_string($rawSignature) && strlen($rawSignature) <= 256 ? $rawSignature : '';
$expectedSignature = $appSecret !== '' ? 'sha256=' . hash_hmac('sha256', $rawPayload, $appSecret) : '';
if ($appSecret === '' || $signature === '' || !hash_equals($expectedSignature, $signature)) {
    http_response_code($appSecret === '' ? 503 : 401);
    echo json_encode(['error' => $appSecret === '' ? 'webhook_not_configured' : 'invalid_signature']);
    exit;
}

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['error' => 'webhook_storage_unavailable']);
    exit;
}

if ($rawPayload !== '') {
    $eventId = 'wa_evt_' . substr(hash('sha256', $rawPayload), 0, 56);
    try {
        $stmt = $pdo->prepare("
            INSERT INTO webhook_events
                (provider, event_id, event_type, direction, source_gateway, payload, payload_json, signature, signature_valid, status, attempts, received_at, created_at, updated_at)
            VALUES ('whatsapp', ?, 'whatsapp.callback', 'inbound', 'whatsapp', ?, ?, ?, 1, 'received', 1, NOW(), NOW(), NOW())
            ON DUPLICATE KEY UPDATE attempts = attempts + 1, updated_at = NOW()
        ");
        $stmt->execute([$eventId, $rawPayload, $rawPayload, $signature]);
    } catch (\Throwable $e) {
        error_log('WhatsApp webhook persistence failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'webhook_persistence_failed']);
        exit;
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'empty_webhook_payload']);
    exit;
}

echo json_encode(['status' => 'EVENT_RECEIVED']);
