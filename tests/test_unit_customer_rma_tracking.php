<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/OrderManager.php';
require_once __DIR__ . '/../src/PhoneNumber.php';
require_once __DIR__ . '/../api/_b2b_helpers.php';

use DTBrand\Database;
use DTBrand\OrderManager;

function buildRmaTrackingFixture(bool $hasCustomerMessage): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, phone TEXT)");
    $pdo->exec("CREATE TABLE orders (
        id INTEGER PRIMARY KEY, order_number TEXT, customer_id INTEGER, customer_name TEXT, customer_phone TEXT,
        fulfillment_status TEXT, order_status TEXT, courier_name TEXT, tracking_number TEXT, total_amount REAL,
        payment_method TEXT, created_at TEXT
    )");
    $pdo->exec("CREATE TABLE order_items (
        id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, product_title TEXT, sku TEXT,
        selling_type TEXT, variant_color TEXT, variant_size TEXT, unit_price REAL, quantity INTEGER, total_price REAL
    )");
    $pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, primary_image TEXT)");
    $returnColumns = 'id INTEGER PRIMARY KEY, order_id INTEGER, return_number TEXT, return_type TEXT, status TEXT, courier_partner TEXT, awb_number TEXT, created_at TEXT';
    if ($hasCustomerMessage) $returnColumns .= ', customer_message TEXT';
    $pdo->exec('CREATE TABLE order_returns (' . $returnColumns . ')');
    $pdo->exec("INSERT INTO customers VALUES (7, 'Test Customer', '9876543210')");
    $pdo->exec("INSERT INTO orders VALUES (9, 'ORDER-9', 7, 'Test Customer', '9876543210', 'delivered', 'delivered', 'Outbound Courier', 'OUT-9', 1500, 'upi', '2026-12-13 10:00:00')");
    $pdo->exec("INSERT INTO order_items VALUES (1, 9, 3, 'Silk Saree', 'SKU-3', 'single_piece', 'Red', 'Free Size', 1500, 1, 1500)");
    $pdo->exec("INSERT INTO products VALUES (3, '/assets/images/test.jpg')");
    if ($hasCustomerMessage) {
        $pdo->exec("INSERT INTO order_returns VALUES (1, 9, 'RET-UNIT-9', 'refund', 'rejected', 'Test Courier', 'RET-AWB-9', '2026-12-13 12:00:00', 'Return eligibility criteria are not met: Please contact support for more information.')");
    } else {
        $pdo->exec("INSERT INTO order_returns VALUES (1, 9, 'RET-UNIT-9', 'refund', 'pickup_scheduled', 'Test Courier', 'RET-AWB-9', '2026-12-13 12:00:00')");
    }
    return $pdo;
}

$failures = [];
$orderApiSource = (string)file_get_contents(__DIR__ . '/../api/orders.php');
$orderManagerSource = (string)file_get_contents(__DIR__ . '/../src/OrderManager.php');
$trackingPageSource = (string)file_get_contents(__DIR__ . '/../track.php');
$activeCustomerGuard = (string)file_get_contents(__DIR__ . '/../api/_guard.php');
$accountSource = (string)file_get_contents(__DIR__ . '/../account.php');
$returnsApiSource = (string)file_get_contents(__DIR__ . '/../api/returns.php');
$returnsAdminSource = (string)file_get_contents(__DIR__ . '/../admin/orders/returns.php');
$returnsPanelSource = (string)file_get_contents(__DIR__ . '/../admin/orders/components/return-panel.php');
$returnsUiSource = (string)file_get_contents(__DIR__ . '/../admin/orders/assets/js/returns.js');
$refundsAdminSource = (string)file_get_contents(__DIR__ . '/../admin/orders/refunds.php');
$refundsUiSource = (string)file_get_contents(__DIR__ . '/../admin/orders/assets/js/refunds.js');
$ordersReadmeSource = (string)file_get_contents(__DIR__ . '/../admin/orders/README.md');
$rawProductInterpolation = "' + title + '";
$b2bOrder = ['customer_id' => 99, 'customer_phone' => '+91 98765 43210'];
$validB2bGuestTrack = dt_b2b_authorize_order_view('track_order', 'ORDER-99', $b2bOrder, null, false, '09876543210');
$foreignB2bGuestTrack = dt_b2b_authorize_order_view('track_order', 'ORDER-99', $b2bOrder, null, false, '+1 98765 43210');
$overlongB2bGuestTrack = dt_b2b_authorize_order_view('track_order', 'ORDER-99', $b2bOrder, null, false, '98765432100');
$validB2bSessionPhone = dt_b2b_authorize_order_view('view_order', 'ORDER-99', $b2bOrder, ['id' => 7, 'phone' => '+91 98765 43210'], false, '');
if (!$validB2bGuestTrack || $foreignB2bGuestTrack || $overlongB2bGuestTrack || !$validB2bSessionPhone) {
    $failures[] = 'B2B order access must accept equivalent Indian phone formats and reject foreign or overlong suffix matches.';
}
if (!str_contains($accountSource, 'function safeCustomerOrderImageUrl(value)')
    || !str_contains($accountSource, "var safeTitle = escapeCustomerOrderAttribute(title)")
    || !str_contains($accountSource, 'escapeCustomerOrderAttribute(ord.tracking_number)')
    || !str_contains($accountSource, 'Line item details not recorded.')
    || str_contains($accountSource, $rawProductInterpolation)
    || str_contains($accountSource, 'VRL Logistics / Delhivery')) {
    $failures[] = 'Customer order history must escape saved values, restrict image URLs, and avoid invented line-item or courier details.';
}
if (!str_contains($orderManagerSource, 'bool $includeLegacyUnowned = false')
    || !str_contains($orderApiSource, 'getByCustomerOrPhone($targetId, $targetPhone, $isAdmin)')
    || !str_contains($orderApiSource, '$isOwner = ($orderCustId > 0 && $orderCustId === $userId)')
    || str_contains($orderApiSource, '$orderCustId <= 0 && !empty($userPhone)')) {
    $failures[] = 'Customer order history and details must require an order linked to the authenticated customer ID.';
}
if (!str_contains($orderApiSource, 'PhoneNumber::ownershipKey')
    || !str_contains($orderApiSource, 'hash_equals($trackingPhoneKey($order[\'customer_phone\'] ?? \'\'), $trackingPhoneKey($phone))')
    || str_contains($orderApiSource, 'substr($d, -10)')) {
    $failures[] = 'Guest tracking phone verification must normalize explicit Indian formats but retain international country codes to prevent suffix collisions.';
}
if (!str_contains($trackingPageSource, 'PhoneNumber::normalizeIndianMobile')
    || str_contains($trackingPageSource, 'substr($d, -10)')) {
    $failures[] = 'Public order tracking must reject unsupported country prefixes and overlong phone numbers instead of matching by the last 10 digits.';
}
if (!str_contains($returnsApiSource, 'Carrier booking is not performed by this API.')
    || !str_contains($returnsApiSource, 'carrier booking is external')
    || !str_contains($returnsUiSource, 'Saving here does not book or notify the courier.')
    || !str_contains($returnsUiSource, 'This portal stores the reference; it does not book or track the pickup.')
    || !str_contains($returnsAdminSource, 'Pickup Details Recorded')
    || !str_contains($accountSource, 'Pickup details recorded')
    || !str_contains($accountSource, 'carrier booking and live tracking are handled externally')) {
    $failures[] = 'RMA admin, API, and customer messages must identify courier details as a saved external reference, not a portal-booked pickup.';
}
if (!str_contains($returnsAdminSource, "\$returnAmountCounts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'settled' => 0]")
    || !str_contains($returnsAdminSource, 'if ($refundAmount !== null)')
    || !str_contains($returnsPanelSource, "\$returnAmountCounts['all'] ?? 0")
    || !str_contains($returnsPanelSource, "\$returnAmountCounts['settled'] ?? 0")
    || !str_contains($returnsAdminSource, "\$returnRupeeSvg = '<svg")
    || str_contains($returnsPanelSource, "'₹' . number_format(\$r['amount'])")
    || str_contains($returnsPanelSource, "₹<?php echo number_format((float)(\$returnAmounts['all'] ?? 0)); ?>")) {
    $failures[] = 'Return KPIs must show N/A when no positive claim amount is saved and render recorded rupee amounts with the shared SVG symbol.';
}
if (!str_contains($refundsAdminSource, 'disabled title="A verified server-side refund payout workflow is not configured"')
    || !str_contains($refundsUiSource, 'No refund was issued. A verified gateway refund integration and server-side ledger action are not configured.')
    || !str_contains($ordersReadmeSource, 'This module does not book pickups, issue refunds, or dispatch replacements')) {
    $failures[] = 'Refund and return documentation/actions must not claim an unconfigured payout, pickup booking, or replacement dispatch.';
}
$modernPdo = buildRmaTrackingFixture(true);
$modernPdo->exec("INSERT INTO orders (id, order_number, customer_id, customer_name, customer_phone, fulfillment_status, order_status, courier_name, tracking_number, total_amount, payment_method, created_at)
    VALUES (10, 'ORDER-OTHER-CUSTOMER', 8, 'Other Customer', '9876543210', 'delivered', 'delivered', NULL, NULL, 2500, 'upi', '2026-12-14 10:00:00')");
$modernPdo->exec("INSERT INTO orders (id, order_number, customer_id, customer_name, customer_phone, fulfillment_status, order_status, courier_name, tracking_number, total_amount, payment_method, created_at)
    VALUES (11, 'ORDER-LEGACY-UNOWNED', NULL, 'Unowned Guest Order', '9876543210', 'delivered', 'delivered', NULL, NULL, 2500, 'upi', '2026-12-14 11:00:00')");
$modernPdo->exec("INSERT INTO orders (id, order_number, customer_id, customer_name, customer_phone, fulfillment_status, order_status, courier_name, tracking_number, total_amount, payment_method, created_at)
    VALUES (12, 'ORDER-FOREIGN-SUFFIX', NULL, 'Foreign Suffix Order', '+1 98765 43210', 'delivered', 'delivered', NULL, NULL, 2500, 'upi', '2026-12-14 12:00:00')");
Database::setPdo($modernPdo, false);
$orders = OrderManager::getByCustomerOrPhone(7, '9876543210');
$case = $orders[0]['return_request'] ?? null;
if (!$case || ($case['return_number'] ?? '') !== 'RET-UNIT-9' || ($case['customer_message'] ?? '') === '') {
    $failures[] = 'Customer order history must include its latest RMA reference and customer-facing rejection message.';
}
if (($case['awb_number'] ?? '') !== 'RET-AWB-9' || ($case['courier_partner'] ?? '') !== 'Test Courier') {
    $failures[] = 'Customer order history must include saved reverse logistics details.';
}
if (count($orders) !== 1 || ($orders[0]['order_number'] ?? '') !== 'ORDER-9') {
    $failures[] = 'A matching phone number must not expose orders assigned to a different customer ID.';
}
if (count($orders) !== 1 || OrderManager::getByCustomerOrPhone(7, '9876543210', true) === []) {
    $failures[] = 'Unverified phone matches must not add legacy guest orders to customer history; explicit admin lookup remains available.';
}
$adminPhoneOrders = OrderManager::getByCustomerOrPhone(0, '9876543210', true);
if (in_array('ORDER-FOREIGN-SUFFIX', array_column($adminPhoneOrders, 'order_number'), true)) {
    $failures[] = 'Administrative phone lookup must not attach a foreign-country order through a shared 10-digit suffix.';
}
if (OrderManager::getByCustomerOrPhone(88, '0000000000') !== []) {
    $failures[] = 'An unrelated customer must not receive the return record.';
}

$legacyPdo = buildRmaTrackingFixture(false);
Database::setPdo($legacyPdo, false);
$legacyOrders = OrderManager::getByCustomerOrPhone(7, '9876543210');
$legacyCase = $legacyOrders[0]['return_request'] ?? null;
if (!$legacyCase || ($legacyCase['status'] ?? '') !== 'pickup_scheduled' || ($legacyCase['customer_message'] ?? null) !== null) {
    $failures[] = 'Legacy return schemas must keep status and AWB visible while defaulting the missing customer message to null.';
}

Database::reset();
if ($failures) {
    foreach ($failures as $failure) fwrite(STDERR, "[FAIL] {$failure}\n");
    fwrite(STDERR, count($failures) . " customer RMA tracking assertion(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "11 customer RMA/order-history assertions passed.\n");
