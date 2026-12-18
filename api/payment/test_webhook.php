<?php
header('Content-Type: application/json');
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use POST for this retired endpoint.']);
    exit;
}
require_once __DIR__ . '/../_guard.php';
dt_api_require_admin('simulate payment webhook');
dt_api_require_csrf(null, $_POST);

// This route previously inserted fabricated captured transactions into the
// financial ledger without exercising a provider webhook. Keep the endpoint
// explicit for old clients while refusing to mutate payment records.
http_response_code(501);
echo json_encode([
    'success' => false,
    'error' => 'Webhook simulation is unavailable. No payment transaction was created.'
]);
