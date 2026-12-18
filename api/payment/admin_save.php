<?php
header('Content-Type: application/json');
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use POST to update payment gateway settings.']);
    exit;
}
require_once __DIR__ . '/../_guard.php';
dt_api_require_admin('manage integrations');
dt_api_require_csrf(null, $_POST);

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';

use DTBrand\PaymentManager;

$rawInput = file_get_contents('php://input');
$decodedInput = json_decode($rawInput, true);
$input = is_array($decodedInput) ? $decodedInput : $_POST;
foreach (['gateway_key', 'name', 'description', 'csrf_token', '_csrf'] as $field) {
    if (array_key_exists($field, $input) && !is_string($input[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'message' => 'Payment gateway fields must be plain text.']);
        exit;
    }
}
if (isset($input['config']) && !is_array($input['config'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_field', 'message' => 'Gateway configuration must be an object.']);
    exit;
}

$gatewayKey = trim($input['gateway_key'] ?? '');
if (empty($gatewayKey)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing gateway_key parameter']);
    exit;
}
if (!PaymentManager::isGatewayConfigValid($gatewayKey, $input)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_gateway_config', 'message' => 'Gateway configuration has invalid values.']);
    exit;
}

try {
    $ok = PaymentManager::saveGatewayConfig($gatewayKey, $input);
    if ($ok) {
        echo json_encode([
            'success' => true,
            'message' => 'Payment gateway settings saved successfully'
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to save gateway configuration']);
    }
} catch (\Throwable $e) {
    error_log('Payment gateway settings save failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Payment gateway settings could not be saved.']);
}
