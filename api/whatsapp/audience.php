<?php
/**
 * api/whatsapp/audience.php — Broadcast audience builder
 * DT Brand's & Jai Hanuman Tex
 *
 * Returns active customers of a given type (with real phone numbers) for the
 * broadcast launcher's wa.me link generation. Admin-gated: the payload is a
 * portion of the customer contact book.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\Database;

dt_api_require_admin('build a WhatsApp broadcast audience');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to read the broadcast audience.']);
    exit;
}

$allowed = ['all', 'wholesale', 'reseller', 'retailer', 'retail'];
$rawType = $_GET['type'] ?? '';
if (!is_string($rawType) || strlen($rawType) > 20) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_audience_type', 'message' => 'Audience type must be bounded plain text.']);
    exit;
}
$type = strtolower(trim($rawType));
if (!in_array($type, $allowed, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Unknown audience type. Use: ' . implode(', ', $allowed) . '.']);
    exit;
}

$customers = [];
$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode([
        'success' => false,
        'error' => 'audience_unavailable',
        'message' => 'Customer audience is unavailable while the database is offline.'
    ]);
    exit;
}

try {
    if ($type === 'all') {
        $stmt = $pdo->prepare(
            "SELECT name, phone FROM customers
             WHERE status = 'active' AND phone != ''
             ORDER BY lifetime_spend DESC, id ASC
             LIMIT 500"
        );
        $stmt->execute();
    } else {
        $stmt = $pdo->prepare(
            "SELECT name, phone FROM customers
             WHERE type = ? AND status = 'active' AND phone != ''
             ORDER BY lifetime_spend DESC, id ASC
             LIMIT 500"
        );
        $stmt->execute([$type]);
    }
    $customers = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
} catch (\Throwable $e) {
    error_log('WhatsApp broadcast audience query failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'audience_unavailable', 'message' => 'Customer audience could not be loaded.']);
    exit;
}

echo json_encode([
    'success' => true,
    'type' => $type,
    'count' => count($customers),
    'demo' => false,
    'customers' => $customers
]);
