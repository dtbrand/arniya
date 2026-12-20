<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/ShippingTracking.php';

use DTBrand\ShippingTracking;

$failures = [];
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE order_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    previous_status TEXT,
    new_status TEXT,
    created_at TEXT
)");
$pdo->exec("INSERT INTO order_status_history (order_id, previous_status, new_status, created_at) VALUES
    (10, 'pending', 'confirmed', '2026-12-18 10:00:00'),
    (10, 'confirmed', 'shipped', '2026-12-18 11:00:00'),
    (11, 'pending', 'packed', '2026-12-18 12:00:00')");

$modern = ShippingTracking::readStatusEvents($pdo, 10);
if (empty($modern['available']) || count($modern['events']) !== 2
    || ($modern['events'][0]['status'] ?? '') !== 'confirmed'
    || ($modern['events'][1]['status'] ?? '') !== 'shipped') {
    $failures[] = 'Modern new_status history must be returned in oldest-to-newest order.';
}

$pdo->exec('DROP TABLE order_status_history');
$pdo->exec("CREATE TABLE order_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    from_status TEXT,
    to_status TEXT,
    created_at TEXT
)");
$pdo->exec("INSERT INTO order_status_history (order_id, from_status, to_status, created_at) VALUES
    (12, 'pending', 'processing', '2026-12-18 13:00:00'),
    (12, 'processing', 'delivered', '2026-12-18 14:00:00')");
$legacy = ShippingTracking::readStatusEvents($pdo, 12);
if (empty($legacy['available']) || count($legacy['events']) !== 2
    || ($legacy['events'][0]['status'] ?? '') !== 'processing'
    || ($legacy['events'][1]['status'] ?? '') !== 'delivered') {
    $failures[] = 'Legacy to_status history must be returned in oldest-to-newest order.';
}

$empty = ShippingTracking::readStatusEvents($pdo, 99);
if (empty($empty['available']) || $empty['events'] !== []) {
    $failures[] = 'An empty but readable status history must remain distinct from unavailable storage.';
}

$pdo->exec('DROP TABLE order_status_history');
$missing = ShippingTracking::readStatusEvents($pdo, 12);
if (!empty($missing['available']) || $missing['events'] !== []) {
    $failures[] = 'A missing history table must be reported as unavailable.';
}

$trackingOrders = [
    ['id' => 10, 'order_number' => 'JH-101', 'tracking_number' => 'AWB-101'],
    ['id' => 11, 'order_number' => 'JH-102', 'tracking_number' => 'AWB-102'],
];
$byId = ShippingTracking::resolveInitialOrderSelection($trackingOrders, '11', 'AWB-101');
if (!$byId['requested'] || $byId['order_id'] !== 11) {
    $failures[] = 'A dashboard order ID must take priority over a stale AWB query value.';
}
$byAwb = ShippingTracking::resolveInitialOrderSelection($trackingOrders, null, 'awb-102');
if (!$byAwb['requested'] || $byAwb['order_id'] !== 11) {
    $failures[] = 'A case-insensitive saved AWB must select its matching order.';
}
$byOrderNumber = ShippingTracking::resolveInitialOrderSelection($trackingOrders, null, 'JH-101');
if ($byOrderNumber['order_id'] !== 10) {
    $failures[] = 'An order-number lookup must select the matching order.';
}
$missingSelection = ShippingTracking::resolveInitialOrderSelection($trackingOrders, '99', 'missing');
if (!$missingSelection['requested'] || $missingSelection['order_id'] !== null) {
    $failures[] = 'A missing requested order must remain an explicit no-match state.';
}
$malformedSelection = ShippingTracking::resolveInitialOrderSelection($trackingOrders, ['11'], ['AWB-101']);
if (!$malformedSelection['requested'] || $malformedSelection['order_id'] !== null) {
    $failures[] = 'Array-shaped query parameters must not select an order.';
}
$defaultSelection = ShippingTracking::resolveInitialOrderSelection($trackingOrders, null, null);
if ($defaultSelection['requested'] || $defaultSelection['order_id'] !== null) {
    $failures[] = 'A request without a tracking selector must keep the default selection behavior.';
}

if ($failures !== []) {
    fwrite(STDERR, implode("\n", $failures) . "\n");
    exit(1);
}

echo "Shipping tracking history and initial-selection checks passed (10 scenarios).\n";
