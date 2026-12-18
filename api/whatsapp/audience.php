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
if ($pdo !== null && !Database::isMockMode()) {
    try {
        $customers = $type === 'all'
            ? Database::query(
                "SELECT name, phone FROM customers
                 WHERE status = 'active' AND phone != ''
                 ORDER BY lifetime_spend DESC, id ASC
                 LIMIT 500"
            )
            : Database::query(
                "SELECT name, phone FROM customers
                 WHERE type = ? AND status = 'active' AND phone != ''
                 ORDER BY lifetime_spend DESC, id ASC
                 LIMIT 500",
                [$type]
            );
    } catch (\Throwable $e) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Customer audience could not be loaded.']);
        exit;
    }
} elseif (!Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Customer database is unavailable.']);
    exit;
}

if (Database::isMockMode()) {
    // Seeded realistic sample audience for offline / test resilience
    $mockAudience = [
        'wholesale' => [
            ['name' => 'Rajesh Textiles (Surat Master Depot)', 'phone' => '919820112345'],
            ['name' => 'Vandana Silk Sarees (Ahmedabad)', 'phone' => '919825123456'],
            ['name' => 'Sri Balaji Handloom (Hyderabad)', 'phone' => '919848123456'],
            ['name' => 'Kalyan Silks Trade Partner', 'phone' => '919847123456']
        ],
        'reseller' => [
            ['name' => 'Meera Boutique (Pune Hub)', 'phone' => '919879198765'],
            ['name' => 'Priya Fashion Reseller', 'phone' => '919723498765'],
            ['name' => 'Radhika Ethnic World', 'phone' => '919876543210']
        ],
        'retailer' => [
            ['name' => 'Surat Designer Studio', 'phone' => '919822114455'],
            ['name' => 'Kashish Bridal Boutiques', 'phone' => '919833225566']
        ],
        'retail' => [
            ['name' => 'Anjali Sharma', 'phone' => '919811223344'],
            ['name' => 'Sunita Verma', 'phone' => '919899887766'],
            ['name' => 'Pooja Agarwal', 'phone' => '919871122334']
        ]
    ];
    $customers = $type === 'all' ? array_merge(...array_values($mockAudience)) : $mockAudience[$type];
}

echo json_encode([
    'success' => true,
    'type' => $type,
    'count' => count($customers),
    'demo' => Database::isMockMode(),
    'customers' => $customers
]);
