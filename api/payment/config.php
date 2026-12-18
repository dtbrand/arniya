<?php
require_once __DIR__ . '/../cors.php';
cors_json();
if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to read public payment options.']);
    exit;
}

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';

use DTBrand\PaymentManager;

try {
    $publicConfigs = PaymentManager::getPublicConfig();
    echo json_encode([
        'success'  => true,
        'gateways' => $publicConfigs,
        'timestamp'=> time()
    ]);
} catch (\Throwable $e) {
    error_log('Public payment configuration lookup failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Payment options are temporarily unavailable.'
    ]);
}
