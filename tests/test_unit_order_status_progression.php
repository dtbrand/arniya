<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/OrderManager.php';
require_once __DIR__ . '/../src/CompanyProfileSettings.php';

use DTBrand\Database;
use DTBrand\OrderManager;
use DTBrand\CompanyProfileSettings;

if (class_exists('Pdo\\Sqlite')) {
    $pdo = new \Pdo\Sqlite('sqlite::memory:');
} else {
    $pdo = new PDO('sqlite::memory:');
}
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$nowFunction = static fn(): string => date('Y-m-d H:i:s');
if ($pdo instanceof \Pdo\Sqlite) {
    $pdo->createFunction('NOW', $nowFunction);
} else {
    $pdo->sqliteCreateFunction('NOW', $nowFunction);
}
$pdo->exec("CREATE TABLE orders (
    id INTEGER PRIMARY KEY, order_number TEXT UNIQUE, fulfillment_status TEXT, order_status TEXT,
    payment_status TEXT, tracking_number TEXT, awb_number TEXT, courier_name TEXT, courier_partner TEXT
)");
$pdo->exec("CREATE TABLE order_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, previous_status TEXT, new_status TEXT,
    comment TEXT, updated_by TEXT, created_at TEXT
)");
$pdo->exec('CREATE TABLE settings (key_name TEXT PRIMARY KEY, value TEXT)');
$pdo->exec("INSERT INTO orders VALUES (1, 'ORDER-1', 'processing', 'processing', 'paid', NULL, NULL, NULL, NULL)");
Database::setPdo($pdo, false);

$failures = [];
$profileInsert = $pdo->prepare('INSERT INTO settings (key_name, value) VALUES (?, ?)');
foreach ([
    'company_legal_name' => 'DT Brands Trading Private Limited',
    'company_gstin' => '24ABCDE1234F1Z5',
    'company_address' => 'Unit 8, Textile Market',
    'company_state' => 'Gujarat',
    'company_pincode' => '395002',
    'support_phone' => '+91 70000 11111',
    'support_email' => 'accounts@example.in'
] as $key => $value) {
    $profileInsert->execute([$key, $value]);
}
$savedBusinessProfile = CompanyProfileSettings::load($pdo, ['name' => 'Environment Name']);
if ($savedBusinessProfile !== [
    'legal_name' => 'DT Brands Trading Private Limited',
    'gstin' => '24ABCDE1234F1Z5',
    'address' => "Unit 8, Textile Market\nGujarat\nPIN: 395002",
    'phone' => '+91 70000 11111',
    'email' => 'accounts@example.in'
]) {
    $failures[] = 'Saved company and support settings should be used for the printable order summary.';
}
$pdo->exec('DELETE FROM settings');
$environmentBusinessProfile = CompanyProfileSettings::load($pdo, [
    'name' => 'Environment Business',
    'gstin' => 'ENV-GSTIN',
    'address' => 'Environment Address',
    'phone' => 'Environment Phone',
    'email' => 'environment@example.in'
]);
if ($environmentBusinessProfile['legal_name'] !== 'Environment Business'
    || $environmentBusinessProfile['address'] !== 'Environment Address'
    || $environmentBusinessProfile['email'] !== 'environment@example.in') {
    $failures[] = 'Environment business values should remain as safe fallbacks when settings are empty.';
}
$pdo->exec("INSERT INTO settings (key_name, value) VALUES ('company_gstin', ''), ('support_email', '')");
$explicitlyBlankProfile = CompanyProfileSettings::load($pdo, [
    'gstin' => 'STALE-ENV-GSTIN',
    'email' => 'stale@example.in'
]);
if ($explicitlyBlankProfile['gstin'] !== 'Not recorded' || $explicitlyBlankProfile['email'] !== 'Not recorded') {
    $failures[] = 'Explicitly cleared company fields must not be replaced with stale environment values.';
}
$pdo->exec('DELETE FROM settings');
if (!OrderManager::updateStatus('ORDER-1', 'delivered', null, null, 'Test Admin', 'Delivery receipt verified')) {
    $failures[] = 'A forward fulfillment transition should be accepted.';
}
$historyAfterForward = (int)$pdo->query('SELECT COUNT(*) FROM order_status_history')->fetchColumn();
if ($historyAfterForward !== 1) $failures[] = 'A successful status transition should write one history row.';
$forwardComment = (string)$pdo->query('SELECT comment FROM order_status_history ORDER BY id DESC LIMIT 1')->fetchColumn();
if (!str_contains($forwardComment, 'Reason: Delivery receipt verified')) $failures[] = 'A supplied status reason should be written to order history.';

if (OrderManager::updateStatus('ORDER-1', 'processing')) {
    $failures[] = 'A backward transition from delivered to processing should be rejected.';
}
$statusAfterBackward = (string)$pdo->query("SELECT fulfillment_status FROM orders WHERE id = 1")->fetchColumn();
$historyAfterBackward = (int)$pdo->query('SELECT COUNT(*) FROM order_status_history')->fetchColumn();
if ($statusAfterBackward !== 'delivered' || $historyAfterBackward !== 1) {
    $failures[] = 'A rejected backward transition must leave status and history unchanged.';
}

if (!OrderManager::updateStatus('ORDER-1', 'return_initiated')) {
    $failures[] = 'Delivered orders should be allowed to enter return_initiated.';
}
if (!OrderManager::updateStatus('ORDER-1', 'delivered')) {
    $failures[] = 'A return-in-progress order should be allowed to resume delivered status.';
}

$pdo->exec("INSERT INTO orders VALUES (4, 'ORDER-RETURN-GUARD', '', 'delivered', 'paid', NULL, NULL, NULL, NULL)");
if (!OrderManager::updateStatus('ORDER-RETURN-GUARD', 'return_initiated')) {
    $failures[] = 'A blank fulfillment field should fall back to the saved delivered order_status for return initiation.';
}

$pdo->exec("INSERT INTO orders VALUES (3, 'ORDER-AUDIT-FAIL', 'processing', 'processing', 'paid', NULL, NULL, NULL, NULL);
CREATE TRIGGER fail_order_status_history BEFORE INSERT ON order_status_history WHEN NEW.order_id = 3 BEGIN SELECT RAISE(ABORT, 'history unavailable'); END;");
$historyFailureResult = OrderManager::updateStatus('ORDER-AUDIT-FAIL', 'packed');
$historyFailureStatus = (string)$pdo->query('SELECT fulfillment_status FROM orders WHERE id = 3')->fetchColumn();
if ($historyFailureResult || $historyFailureStatus !== 'processing') {
    $failures[] = 'A status audit write failure must roll back the order status change.';
}

$pdo->exec("INSERT INTO orders VALUES (2, 'ORDER-2', 'processing', 'processing', 'paid', NULL, NULL, NULL, NULL)");
if (OrderManager::updateStatus('ORDER-2', 'shipped')) {
    $failures[] = 'Shipment status must reject missing carrier and tracking values.';
}
if (OrderManager::updateStatus('ORDER-2', 'shipped', '-', 'VRL Logistics')) {
    $failures[] = 'Shipment status must reject placeholder text instead of an issued carrier tracking value.';
}
if (!OrderManager::updateStatus('ORDER-2', 'shipped', 'VRL-REAL-1203', 'VRL Logistics')) {
    $failures[] = 'Shipment status should accept a carrier and issued tracking value.';
}
$shipment = $pdo->query("SELECT tracking_number, courier_name FROM orders WHERE id = 2")->fetch(PDO::FETCH_ASSOC);
if (($shipment['tracking_number'] ?? '') !== 'VRL-REAL-1203' || ($shipment['courier_name'] ?? '') !== 'VRL Logistics') {
    $failures[] = 'Accepted carrier and tracking values should be persisted.';
}
$historyBeforeRetry = (int)$pdo->query('SELECT COUNT(*) FROM order_status_history WHERE order_id = 2')->fetchColumn();
if (!OrderManager::updateStatus('ORDER-2', 'shipped', '-', 'not recorded')) {
    $failures[] = 'An identical retry of a saved status update should be idempotently successful.';
}
if ((int)$pdo->query('SELECT COUNT(*) FROM order_status_history WHERE order_id = 2')->fetchColumn() !== $historyBeforeRetry) {
    $failures[] = 'An identical status retry must not add duplicate history.';
}
$savedRetryTracking = $pdo->query('SELECT tracking_number FROM orders WHERE id = 2')->fetchColumn();
if ($savedRetryTracking !== 'VRL-REAL-1203') {
    $failures[] = 'Placeholder values in a status retry must not overwrite a previously saved issued tracking number.';
}
$pdo->exec("INSERT INTO orders VALUES (9, 'ORDER-CARRIER-GUARD', 'dispatched', 'dispatched', 'paid', 'CROSS-CARRIER-AWB', 'CROSS-CARRIER-AWB', 'BlueDart Express', 'BlueDart Express')");
if (OrderManager::updateStatus('CROSS-CARRIER-AWB', 'delivered', 'CROSS-CARRIER-AWB', 'Delhivery Express', 'Delhivery Webhook', '', 'Delhivery Express')) {
    $failures[] = 'A carrier callback must not update an AWB assigned to a different carrier.';
}
$crossCarrierState = $pdo->query("SELECT fulfillment_status,courier_name FROM orders WHERE id = 9")->fetch(PDO::FETCH_ASSOC);
if (($crossCarrierState['fulfillment_status'] ?? '') !== 'dispatched' || ($crossCarrierState['courier_name'] ?? '') !== 'BlueDart Express') {
    $failures[] = 'A mismatched carrier callback must leave shipment status and saved carrier unchanged.';
}
if (!OrderManager::updateStatus('CROSS-CARRIER-AWB', 'delivered', 'CROSS-CARRIER-AWB', 'BlueDart Express', 'BlueDart Webhook', '', 'Blue Dart')) {
    $failures[] = 'A callback from the assigned carrier should update its shipment despite provider display-name spacing.';
}
$pdo->exec("INSERT INTO orders VALUES (10, 'ORDER-RTO-CARRIER', 'out_for_delivery', 'out_for_delivery', 'paid', 'DLV-RTO-10', 'DLV-RTO-10', 'Delhivery Express', 'Delhivery Express')");
if (!OrderManager::updateStatus('DLV-RTO-10', 'returned', 'DLV-RTO-10', 'Delhivery Express', 'Delhivery Webhook', '', 'Delhivery Express')) {
    $failures[] = 'The assigned carrier must persist a return-to-sender event from an in-transit state.';
}
if ($pdo->query("SELECT fulfillment_status FROM orders WHERE id = 10")->fetchColumn() !== 'returned') {
    $failures[] = 'A carrier return-to-sender callback must save returned as the fulfillment state.';
}
$pdo->exec("INSERT INTO orders VALUES (11, 'ORDER-RTO-ADMIN-GUARD', 'out_for_delivery', 'out_for_delivery', 'paid', 'DLV-RTO-11', 'DLV-RTO-11', 'Delhivery Express', 'Delhivery Express')");
if (OrderManager::updateStatus('DLV-RTO-11', 'returned')) {
    $failures[] = 'An admin/customer status update must not bypass return_initiated for an in-transit order.';
}
$pdo->exec("INSERT INTO orders VALUES (12, 'ORDER-RTO-CROSS-CARRIER', 'dispatched', 'dispatched', 'paid', 'DLV-RTO-12', 'DLV-RTO-12', 'BlueDart Express', 'BlueDart Express')");
if (OrderManager::updateStatus('DLV-RTO-12', 'returned', 'DLV-RTO-12', 'Delhivery Express', 'Delhivery Webhook', '', 'Delhivery Express')) {
    $failures[] = 'A carrier return-to-sender callback must not update an AWB assigned to another carrier.';
}
if (OrderManager::updateStatus('ORDER-2', 'returned')) {
    $failures[] = 'An order cannot skip delivery and return initiation to become returned.';
}
if (OrderManager::updateStatus('ORDER-2', 'return_initiated')) {
    $failures[] = 'A shipped order cannot start a return before it has been delivered.';
}
if (OrderManager::updateStatus('ORDER-2', 'cancelled')) {
    $failures[] = 'A shipped order must use the delivery/return workflow instead of cancellation.';
}
$pdo->exec("INSERT INTO orders VALUES (13, 'ORDER-DIVERGED-CANCELLATION', 'shipped', 'cancelled', 'paid', 'DLV-DIVERGED-13', 'DLV-DIVERGED-13', 'Delhivery Express', 'Delhivery Express')");
$divergedHistoryBefore = (int)$pdo->query("SELECT COUNT(*) FROM order_status_history WHERE order_id = 13")->fetchColumn();
if (OrderManager::updateStatus('ORDER-DIVERGED-CANCELLATION', 'delivered')
    || OrderManager::updateStatus('ORDER-DIVERGED-CANCELLATION', 'shipped')) {
    $failures[] = 'A cancelled state in either saved status column must block forward transitions and stale same-status retries.';
}
$divergedState = $pdo->query('SELECT fulfillment_status, order_status FROM orders WHERE id = 13')->fetch(PDO::FETCH_ASSOC);
$divergedHistoryAfter = (int)$pdo->query("SELECT COUNT(*) FROM order_status_history WHERE order_id = 13")->fetchColumn();
if (($divergedState['fulfillment_status'] ?? '') !== 'shipped'
    || ($divergedState['order_status'] ?? '') !== 'cancelled'
    || $divergedHistoryAfter !== $divergedHistoryBefore) {
    $failures[] = 'A rejected transition from mismatched cancelled/shipped columns must preserve both fields and status history.';
}
$historyBeforeBulkRetry = (int)$pdo->query('SELECT COUNT(*) FROM order_status_history WHERE order_id = 2')->fetchColumn();
$bulkRetry = OrderManager::bulkUpdateStatus(['ORDER-2', 'ORDER-2'], 'shipped', null, null, 'Bulk Test Admin');
if (($bulkRetry['updated_count'] ?? 0) !== 1 || ($bulkRetry['failed_count'] ?? 0) !== 0
    || (int)$pdo->query('SELECT COUNT(*) FROM order_status_history WHERE order_id = 2')->fetchColumn() !== $historyBeforeBulkRetry) {
    $failures[] = 'Duplicate order IDs in a bulk retry should count once and must not create duplicate status history.';
}
$oversizedBatch = OrderManager::bulkUpdateStatus(array_fill(0, 101, 'ORDER-2'), 'shipped');
if (!empty($oversizedBatch['success']) || ($oversizedBatch['updated_count'] ?? -1) !== 0) {
    $failures[] = 'Bulk status updates must reject batches larger than 100 orders without applying changes.';
}
$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, product_title TEXT);
INSERT INTO orders VALUES (5, 'ORDER-DELETE-ROLLBACK', 'processing', 'processing', 'pending', NULL, NULL, NULL, NULL);
INSERT INTO order_items (order_id, product_title) VALUES (5, 'Rollback fixture');
CREATE TRIGGER fail_order_item_delete BEFORE DELETE ON order_items WHEN OLD.order_id = 5 BEGIN SELECT RAISE(ABORT, 'item delete unavailable'); END;");
if (OrderManager::deleteOrder('ORDER-DELETE-ROLLBACK')
    || (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE id = 5")->fetchColumn() !== 1
    || (int)$pdo->query("SELECT COUNT(*) FROM order_items WHERE order_id = 5")->fetchColumn() !== 1) {
    $failures[] = 'A line-item deletion failure must roll back the parent order deletion.';
}
$pdo->exec('DROP TRIGGER fail_order_item_delete');
$pdo->exec("INSERT INTO orders VALUES (6, 'ORDER-DELETE-ELIGIBLE', 'processing', 'processing', 'pending', NULL, NULL, NULL, NULL);
INSERT INTO order_items (order_id, product_title) VALUES (6, 'Eligible fixture');
INSERT INTO order_status_history (order_id, previous_status, new_status, comment, updated_by, created_at) VALUES (6, 'pending', 'processing', '', 'Test Admin', CURRENT_TIMESTAMP);");
if (!OrderManager::deleteOrder('6')
    || (int)$pdo->query("SELECT COUNT(*) FROM order_items WHERE order_id = 6")->fetchColumn() !== 0
    || (int)$pdo->query("SELECT COUNT(*) FROM order_status_history WHERE order_id = 6")->fetchColumn() !== 0) {
    $failures[] = 'An eligible unpaid order should delete atomically with its items and status history.';
}
$oversizedDelete = OrderManager::bulkDeleteOrders(array_fill(0, 101, 'ORDER-DELETE-ROLLBACK'));
if (!empty($oversizedDelete['success']) || ($oversizedDelete['deleted_count'] ?? -1) !== 0) {
    $failures[] = 'Bulk deletion must reject batches larger than 100 orders without applying changes.';
}
$pdo->exec("ALTER TABLE orders ADD COLUMN notes TEXT;
CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, order_number TEXT);
INSERT INTO orders VALUES (7, 'ORDER-DELETE-PAYMENT', 'processing', 'processing', 'pending', NULL, NULL, NULL, NULL, NULL);
INSERT INTO payment_transactions (order_id, order_number) VALUES (7, 'ORDER-DELETE-PAYMENT');
INSERT INTO orders VALUES (8, 'ORDER-DELETE-STOCK', 'processing', 'processing', 'pending', NULL, NULL, NULL, NULL, '[stock_reserved]');");
if (OrderManager::deleteOrder('ORDER-DELETE-PAYMENT')
    || (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE id = 7")->fetchColumn() !== 1
    || OrderManager::deleteOrder('ORDER-DELETE-STOCK')
    || (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE id = 8")->fetchColumn() !== 1) {
    $failures[] = 'Orders with payment attempts or unreleased stock reservations must be preserved.';
}

// Numeric business order numbers must take precedence over unrelated numeric
// database IDs in every order lookup and mutation path.
$pdo->exec("INSERT INTO orders VALUES
    (82, 'COLLISION-DB-82', 'processing', 'processing', 'pending', NULL, NULL, NULL, NULL, NULL),
    (83, '82', 'processing', 'processing', 'paid', NULL, NULL, NULL, NULL, NULL)");
$collisionDetails = OrderManager::getOrderDetails('82');
if (($collisionDetails['id'] ?? 0) !== 83 || ($collisionDetails['order_number'] ?? '') !== '82') {
    $failures[] = 'Order details must resolve a numeric business order number before a colliding database ID.';
}
if (OrderManager::deleteOrder('82')
    || (int)$pdo->query('SELECT COUNT(*) FROM orders WHERE id = 82')->fetchColumn() !== 1) {
    $failures[] = 'Deleting a paid numeric business order must not delete a different unpaid order with the same numeric database ID.';
}
if (!OrderManager::updateStatus('82', 'packed')
    || $pdo->query('SELECT fulfillment_status FROM orders WHERE id = 83')->fetchColumn() !== 'packed'
    || $pdo->query('SELECT fulfillment_status FROM orders WHERE id = 82')->fetchColumn() !== 'processing') {
    $failures[] = 'Status updates must target the row matching a numeric business order number, not a colliding database ID.';
}

// The original production schema stores order state in order_status only.
if (class_exists('Pdo\\Sqlite')) {
    $legacyPdo = new \Pdo\Sqlite('sqlite::memory:');
} else {
    $legacyPdo = new PDO('sqlite::memory:');
}
$legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$legacyPdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, phone TEXT, type TEXT);
CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, customer_id INTEGER, customer_name TEXT, customer_phone TEXT, channel TEXT, total_amount REAL, payment_method TEXT, payment_status TEXT, order_status TEXT, tracking_number TEXT, awb_number TEXT, created_at TEXT);
CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_title TEXT, sku TEXT);
INSERT INTO orders VALUES (1, 'LEGACY-NEW', NULL, 'Legacy Buyer', '9876543210', 'retail', 100, 'cod', 'pending', 'new', NULL, NULL, datetime('now'));
INSERT INTO orders VALUES (2, 'LEGACY-SHIPPED', NULL, 'Legacy Buyer', '9876543210', 'retail', 100, 'cod', 'pending', 'shipped', NULL, NULL, datetime('now'));
INSERT INTO orders VALUES (3, 'LEGACY-EMPTY', NULL, NULL, NULL, NULL, 0, NULL, NULL, NULL, NULL, NULL, NULL);");
Database::setPdo($legacyPdo, false);
$legacyOrders = OrderManager::getAll();
$legacyStatuses = array_column($legacyOrders, 'status', 'id');
if (($legacyStatuses['LEGACY-NEW'] ?? null) !== 'pending' || ($legacyStatuses['LEGACY-SHIPPED'] ?? null) !== 'shipped') {
    $failures[] = 'Order list should read order_status on legacy schemas and normalize new to pending.';
}
$legacyDetail = OrderManager::getOrderDetails('LEGACY-NEW');
if (!$legacyDetail || ($legacyDetail['items_read_available'] ?? false) !== true
    || OrderManager::getLastOrderDetailsReadStatus() !== 'available') {
    $failures[] = 'A missing catalogue image join must not make readable order_items unavailable.';
}
if (OrderManager::getOrderDetails('MISSING-ORDER') !== null || OrderManager::getLastOrderDetailsReadStatus() !== 'not_found') {
    $failures[] = 'A confirmed missing order must be distinguishable from an unavailable order read.';
}
$legacyNew = array_values(array_filter($legacyOrders, static fn(array $order): bool => $order['id'] === 'LEGACY-NEW'))[0] ?? [];
if (($legacyNew['items_summary'] ?? '') !== 'Items not recorded') {
    $failures[] = 'Order list must use explicit placeholders instead of invented item, carrier, or tracking values.';
}
$legacyEmpty = array_values(array_filter($legacyOrders, static fn(array $order): bool => $order['id'] === 'LEGACY-EMPTY'))[0] ?? [];
if (($legacyEmpty['phone'] ?? '') !== 'Not recorded' || ($legacyEmpty['payment'] ?? '') !== 'Not recorded'
    || ($legacyEmpty['payment_status'] ?? '') !== 'unknown' || ($legacyEmpty['shipping'] ?? '') !== 'Not assigned'
    || ($legacyEmpty['tracking'] ?? '') !== '—' || ($legacyEmpty['date'] ?? '') !== 'Not recorded'
    || ($legacyEmpty['source'] ?? '') !== 'Not recorded') {
    $failures[] = 'Missing order fields must remain visibly unknown instead of receiving invented defaults.';
}
$legacyPdo->exec('DELETE FROM orders');
$emptyOrders = OrderManager::getAll();
if ($emptyOrders !== [] || !OrderManager::wasLastGetAllReadAvailable()) {
    $failures[] = 'A successful empty order query should be distinguishable from a failed order query.';
}
$legacyPdo->exec("INSERT INTO orders VALUES (4, 'LEGACY-NO-ITEM-TABLE', NULL, 'Legacy Buyer', '9876543210', 'retail', 100, 'cod', 'pending', 'processing', NULL, NULL, datetime('now'))");
$legacyPdo->exec('DROP TABLE order_items');
$legacyDetailWithoutLines = OrderManager::getOrderDetails('LEGACY-NO-ITEM-TABLE');
if (!$legacyDetailWithoutLines || ($legacyDetailWithoutLines['items_read_available'] ?? true) !== false
    || OrderManager::getLastOrderDetailsReadStatus() !== 'available') {
    $failures[] = 'A saved order should remain readable when its line-item table query fails, with line-item availability reported separately.';
}
$unavailablePdo = new PDO('sqlite::memory:');
$unavailablePdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::setPdo($unavailablePdo, false);
OrderManager::getAll();
if (OrderManager::wasLastGetAllReadAvailable()) {
    $failures[] = 'A failed order query should mark the order read as unavailable.';
}
if (OrderManager::getOrderDetails('UNKNOWN') !== null || OrderManager::getLastOrderDetailsReadStatus() !== 'unavailable') {
    $failures[] = 'A failed order detail query should report unavailable rather than not found.';
}

$schemaSql = file_get_contents(__DIR__ . '/../database/schema.sql') ?: '';
$masterSql = file_get_contents(__DIR__ . '/../database/arniya_master_production.sql') ?: '';
$enumMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_13_000006_sync_order_status_enums.sql') ?: '';
$adminActions = file_get_contents(__DIR__ . '/../admin/orders/components/order-actions.php') ?: '';
$statusClient = file_get_contents(__DIR__ . '/../admin/orders/assets/js/order-status.js') ?: '';
$ordersApi = file_get_contents(__DIR__ . '/../api/orders.php') ?: '';
$orderManagerSource = file_get_contents(__DIR__ . '/../src/OrderManager.php') ?: '';
$orderTable = file_get_contents(__DIR__ . '/../admin/orders/components/order-table.php') ?: '';
$orderStats = file_get_contents(__DIR__ . '/../admin/orders/components/order-stats.php') ?: '';
$ordersIndex = file_get_contents(__DIR__ . '/../admin/orders/index.php') ?: '';
$orderListClient = file_get_contents(__DIR__ . '/../admin/orders/assets/js/order-list.js') ?: '';
$orderFiltersClient = file_get_contents(__DIR__ . '/../admin/orders/assets/js/order-filters.js') ?: '';
$orderFiltersPanel = file_get_contents(__DIR__ . '/../admin/orders/components/order-filters.php') ?: '';
$orderSearchPanel = file_get_contents(__DIR__ . '/../admin/orders/components/order-search.php') ?: '';
$statusFilterMarkupStart = strpos($orderSearchPanel, 'id="statusFilterSelect"');
$paymentFilterMarkupStart = strpos($orderSearchPanel, 'id="paymentFilterSelect"');
$statusFilterMarkup = ($statusFilterMarkupStart !== false && $paymentFilterMarkupStart !== false)
    ? substr($orderSearchPanel, $statusFilterMarkupStart, $paymentFilterMarkupStart - $statusFilterMarkupStart)
    : '';
$failedOrdersPage = file_get_contents(__DIR__ . '/../admin/orders/failed.php') ?: '';
$refundedOrdersPage = file_get_contents(__DIR__ . '/../admin/orders/refunded.php') ?: '';
$orderTableClient = file_get_contents(__DIR__ . '/../admin/orders/assets/js/order-list.js') ?: '';
$orderViewPage = file_get_contents(__DIR__ . '/../admin/orders/view.php') ?: '';
$orderViewItems = file_get_contents(__DIR__ . '/../admin/orders/components/order-items.php') ?: '';
$orderViewSummary = file_get_contents(__DIR__ . '/../admin/orders/components/order-summary.php') ?: '';
$orderViewAddress = file_get_contents(__DIR__ . '/../admin/orders/components/order-address.php') ?: '';
$shippingSummary = file_get_contents(__DIR__ . '/../admin/orders/components/shipping-summary.php') ?: '';
$orderActionsSource = file_get_contents(__DIR__ . '/../admin/orders/components/order-actions.php') ?: '';
$orderViewJavaScript = file_get_contents(__DIR__ . '/../admin/orders/assets/js/order-view.js') ?: '';
$orderApiSource = file_get_contents(__DIR__ . '/../api/orders.php') ?: '';
$addressSnapshotMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_17_000002_add_order_address_snapshots.sql') ?: '';
$productionSchema = file_get_contents(__DIR__ . '/../database/arniya_master_production.sql') ?: '';
$orderInvoice = file_get_contents(__DIR__ . '/../admin/orders/invoice.php') ?: '';
$invoicePreview = file_get_contents(__DIR__ . '/../admin/orders/components/invoice-preview.php') ?: '';
if (!str_contains($orderInvoice, 'CompanyProfileSettings::load')
    || !str_contains($invoicePreview, '$businessProfile[\'legal_name\']')
    || !str_contains($invoicePreview, '$businessProfile[\'gstin\']')
    || !str_contains($invoicePreview, '$businessProfile[\'address\']')
    || !str_contains($invoicePreview, 'not a tax invoice')
    || str_contains($invoicePreview, 'accounts@jaihanumantex.in')
    || str_contains($invoicePreview, '+91 70463 63528')) {
    $failures[] = 'The order summary must render saved legal profile values and clearly remain non-statutory.';
}
$packingPreview = file_get_contents(__DIR__ . '/../admin/orders/components/packing-slip-preview.php') ?: '';
$shippingSheetPage = file_get_contents(__DIR__ . '/../admin/orders/shipping-label.php') ?: '';
$shippingSheetPreview = file_get_contents(__DIR__ . '/../admin/orders/components/shipping-label-preview.php') ?: '';
$packingPage = file_get_contents(__DIR__ . '/../admin/orders/packing-slip.php') ?: '';
$orderViewClient = file_get_contents(__DIR__ . '/../admin/orders/assets/js/order-view.js') ?: '';
$paymentOrderView = (string)file_get_contents(__DIR__ . '/../admin/payments/view.php');
$marketingUsageView = (string)file_get_contents(__DIR__ . '/../admin/marketing/usage.php');
$orderActivity = file_get_contents(__DIR__ . '/../admin/orders/components/order-activity.php') ?: '';
$orderStatusTimeline = file_get_contents(__DIR__ . '/../admin/orders/components/order-status-timeline.php') ?: '';
$bulkActions = file_get_contents(__DIR__ . '/../admin/orders/assets/js/bulk-actions.js') ?: '';
$schemaStatuses = ['pending', 'confirmed', 'unfulfilled', 'processing', 'packed', 'dispatched', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'return_initiated', 'returned'];
foreach ($schemaStatuses as $statusValue) {
    if (!str_contains($schemaSql, "'{$statusValue}'") || !str_contains($masterSql, "'{$statusValue}'") || !str_contains($enumMigration, "''{$statusValue}''")) {
        $failures[] = "Status '{$statusValue}' must exist in the checked-in schemas and live migration.";
    }
}
if (str_contains($adminActions, 'autoGenerateAWB') || str_contains($adminActions, 'VRL-99821')) {
    $failures[] = 'The status dialog must not generate or prefill a fake carrier tracking number.';
}
if (str_contains($adminActions, 'modalNotifyWhatsApp') || str_contains($statusClient, 'WhatsApp alert dispatched')) {
    $failures[] = 'The status dialog must not claim an automatic WhatsApp notification.';
}
if (!str_contains($statusClient, "                reason\n") || !str_contains($ordersApi, "\$adminActor, \$reason") || !str_contains($orderManagerSource, "' | Reason: ' . \$reason")) {
    $failures[] = 'A supplied order status reason must flow from the UI into saved history.';
}
if (!str_contains($ordersApi, 'Action must be plain text.')
    || !str_contains($ordersApi, "\$rawAction = \$_GET['action'] ?? ''")
    || !str_contains($ordersApi, "\$rawAction = \$data['action'] ?? 'create'")
    || !str_contains($ordersApi, 'Order status fields must use plain text values and a valid order ID.')
    || !str_contains($ordersApi, '$rawTracking !== null && !is_string($rawTracking)')
    || !str_contains($ordersApi, '$rawCourier !== null && !is_string($rawCourier)')
    || !str_contains($ordersApi, "\$orderId === '' || strlen(\$orderId) > 128 || \$status === ''")) {
    $failures[] = 'Order status API must reject malformed array/object fields before trimming or persistence.';
}
$bulkClient = (string)file_get_contents(__DIR__ . '/../admin/orders/assets/js/bulk-actions.js');
if (!str_contains($ordersApi, 'count($orderIds) > 100') || !str_contains($orderManagerSource, 'count($orderIds) > 100')
    || !str_contains($ordersApi, 'bulkUpdateStatus($orderIds, $status, null, null, $adminActor)')
    || !str_contains($ordersApi, 'Order status storage is unavailable; no orders were changed.')
    || !str_contains($bulkClient, 'statusUpdateInFlight') || !str_contains($bulkClient, 'button.disabled = true')) {
    $failures[] = 'Bulk status requests must be capped, attributable to the admin, and protected from duplicate submissions.';
}
$orderActions = (string)file_get_contents(__DIR__ . '/../admin/orders/components/order-actions.php');
if (!str_contains($ordersApi, "dt_api_require_admin('delete an order')")
    || !str_contains($ordersApi, "dt_api_require_csrf(\$data['csrf_token'] ?? null, \$data)")
    || !str_contains($ordersApi, 'Bulk deletion is limited to 100 orders per request.')
    || !str_contains($orderManagerSource, 'strlen($id) > 128')
    || !str_contains($orderManagerSource, 'strpos($orderNotes, \'[stock_reserved]\')')
    || !str_contains($orderActions, 'unreleased stock reservations cannot be deleted')
    || !str_contains($bulkClient, 'this.deleteInFlight')) {
    $failures[] = 'Order deletion must require admin CSRF, bound bulk input, preserve payment/stock safeguards, and prevent duplicate clicks.';
}
$noteUi = (string)file_get_contents(__DIR__ . '/../admin/orders/components/order-notes.php');
$noteJs = (string)file_get_contents(__DIR__ . '/../admin/orders/assets/js/order-view.js');
$noteBlockStart = strpos($ordersApi, "if (\$action === 'save_notes' || \$action === 'add_note')");
$noteBlockEnd = $noteBlockStart === false ? false : strpos($ordersApi, '// Update Order Shipping Address', $noteBlockStart);
$noteResolver = $noteBlockStart !== false && $noteBlockEnd !== false
    ? substr($ordersApi, $noteBlockStart, $noteBlockEnd - $noteBlockStart)
    : '';
$shippingSummary = (string)file_get_contents(__DIR__ . '/../admin/orders/components/shipping-summary.php');
if ($noteResolver === ''
    || strpos($noteResolver, 'WHERE order_number = ?') === false
    || strpos($noteResolver, 'WHERE id = ?') === false
    || strpos($noteResolver, 'WHERE order_number = ?') > strpos($noteResolver, 'WHERE id = ?')
    || !str_contains($shippingSummary, "rawurlencode((string)(\$order['id'] ?? ''))")
    || str_contains($shippingSummary, "\$order['db_id'] ?? \$order['id']")) {
    $failures[] = 'Order notes and shipment documents must resolve the saved business order number before database-ID fallback.';
}
if (!str_contains($ordersApi, 'count($notesRaw) > 100')
    || !str_contains($ordersApi, "FOR UPDATE")
    || !str_contains($ordersApi, "'_system_flags' => \$systemMarkers")
    || !str_contains($ordersApi, "'author' => \$adminName")
    || !str_contains($ordersApi, '$deleteNoteIds = $data[\'delete_note_ids\'] ?? [];')
    || !str_contains($ordersApi, '!in_array($existingId, $deleteNoteIds, true)')
    || !str_contains($noteUi, 'data-note-id=')
    || !str_contains($noteUi, 'admin-note-<?= (int)$noteIndex ?>')
    || !str_contains($noteJs, 'notesMutationInFlight')
    || !str_contains($noteJs, 'card.dataset.noteId || card.id')
    || !str_contains($noteJs, 'makeAdminNoteId()')
    || str_contains($noteJs, "Gautam Sethi")
    || !str_contains($noteJs, 'response.ok')) {
    $failures[] = 'Order notes must have bounded writes, retain system markers, attribute new entries, and persist add/delete changes safely.';
}
if (str_contains($paymentOrderView, 'orders/view.php?order_number=')
    || str_contains($marketingUsageView, 'orders/view.php?order_number=')
    || !str_contains($paymentOrderView, 'orders/view.php?id=')
    || !str_contains($marketingUsageView, 'orders/view.php?id=')) {
    $failures[] = 'Payment and coupon usage order links must use the order detail route parameter it supports.';
}
if (!str_contains($orderTable, "\$orderRowId = (int)(\$o['db_id'] ?? 0)")
    || !str_contains($orderTable, 'data-id="<?= htmlspecialchars($orderReference')
    || !str_contains($orderTable, 'data-db-id="<?= $orderRowId ?>"')
    || !str_contains($bulkActions, 'orders.find(o => String(o.id) === String(id))')) {
    $failures[] = 'Order table rows must keep business references for actions and numeric database IDs for detail rows.';
}
if (!str_contains($bulkActions, "if (row.style.display === 'none') return;")
    || !str_contains($bulkActions, 'onFilterChanged: function()')
    || !str_contains($bulkActions, "row.dataset.filterMatch !== 'false'")
    || !str_contains($orderListClient, 'window.DT_BULK_ACTIONS.onFilterChanged()')
    || !str_contains($bulkActions, 'window.setTimeout(() => window.location.reload(), 600)')) {
    $failures[] = 'Order bulk selection must track visible filtered rows and refresh server-derived counters after status changes.';
}
if (!str_contains($orderTable, 'id="ordersPaginationControls"')
    || !str_contains($orderTable, 'data-page-action="next"')
    || !str_contains($orderListClient, 'pageSize: 25')
    || !str_contains($orderListClient, 'renderCurrentPage: function()')
    || !str_contains($orderListClient, 'handlePaginationClick: function(event)')
    || !str_contains($orderListClient, "row.dataset.filterMatch = 'true'")
    || !str_contains($orderListClient, "row.style.display = isOnPage ? '' : 'none'")
    || !str_contains($orderTable, 'Showing ')) {
    $failures[] = 'Order table pagination controls must page filtered rows, keep selection state, and report the visible range.';
}
if (!str_contains($orderTable, 'Order data unavailable')
    || !str_contains($orderTable, 'data-source-available=')
    || !str_contains($orderStats, 'DATA UNAVAILABLE')
    || !str_contains($orderManagerSource, 'wasLastGetAllReadAvailable')) {
    $failures[] = 'Order admin views should label database read failures as unavailable, not as zero orders.';
}
if (!str_contains($ordersIndex, '$ordersSnapshot = \\DTBrand\\OrderManager::getAll()')
    || !str_contains($ordersIndex, '$ordersSnapshotAvailable = \\DTBrand\\OrderManager::wasLastGetAllReadAvailable()')
    || !str_contains($orderTable, 'window.SERVER_ORDERS =')
    || !str_contains($orderTable, '$ordersSnapshot')
    || !str_contains($orderStats, '$ordersSnapshot')) {
    $failures[] = 'Orders dashboard counts, KPIs, table, and client state should share one confirmed server snapshot.';
}
if (!str_contains($orderManagerSource, 'first_item_sku')
    || !str_contains($orderManagerSource, "\$trackingValue = trim((string)(\$r['tracking_number'] ?? ''))")
    || !str_contains($orderTable, 'data-sku=')
    || !str_contains($orderTable, 'data-tracking=')
    || !str_contains($orderListClient, 'sku.includes(query)')
    || !str_contains($orderListClient, 'tracking.includes(query)')) {
    $failures[] = 'Order search should cover saved SKU and carrier tracking fields advertised by the search box.';
}
if (!str_contains($orderTable, 'data-channel=')
    || !str_contains($orderTable, 'data-method=')
    || !str_contains($orderTable, 'data-courier=')
    || !str_contains($orderTable, 'data-order-date=')
    || !str_contains($orderListClient, 'matchesSegment && matchesMethod && matchesCourier && matchesDate')
    || !str_contains($orderFiltersPanel, 'id="advancedCustomerSegment"')
    || !str_contains($orderFiltersPanel, 'id="advancedPaymentMethod"')
    || !str_contains($orderFiltersPanel, 'id="advancedCourier"')
    || !str_contains($orderFiltersClient, 'Start date must be on or before the end date.')
    || !str_contains($orderFiltersClient, 'formatLocalDate')
    || !str_contains($orderFiltersClient, "status.value = 'all'")
    || str_contains($statusFilterMarkup, '<option value="refunded">Refunded</option>')) {
    $failures[] = 'Advanced order filters must apply saved customer, payment, courier, and date fields; reset the toolbar; and keep refund status out of fulfillment status.';
}
if (!str_contains($orderViewPage, "'payment_fee' => isset(\$dbOrder['payment_fee'])")
    || !str_contains($orderViewSummary, 'Payment Handling Fee')
    || !str_contains($orderInvoice, "'payment_fee'    => isset(\$rawOrder['payment_fee'])")
    || !str_contains($invoicePreview, 'Payment Handling Fee')
    || !str_contains($invoicePreview, 'Saved Discount:')) {
    $failures[] = 'Order detail and printable summary must disclose saved payment fees and discounts in their financial breakdown.';
}
if (!str_contains($orderViewPage, "'selling_type' => (string)(\$ir['selling_type'] ?? 'single_piece')")
    || !str_contains($orderViewItems, "\$oiSellingType === 'full_set' ? 'sets' : 'pcs'")
    || !str_contains($orderInvoice, "'selling_type' => (string)(\$it['selling_type'] ?? 'single_piece')")
    || !str_contains($invoicePreview, "=== 'full_set' ? ' sets' : ' pcs'")
    || !str_contains($packingPreview, "=== 'full_set') ? 'sets' : 'pcs'")) {
    $failures[] = 'Full-set line items must be labeled as sets on detail and printable documents, while single-piece quantities remain pieces.';
}
if (!str_contains($orderViewPage, '$itemsReadAvailable = true;')
    || !str_contains($orderViewPage, '$itemsReadAvailable = false;')
    || !str_contains($orderViewItems, 'Line items could not be read from the database.')) {
    $failures[] = 'A failed line-item query must be distinguishable from an order with zero stored items.';
}
if (str_contains($orderViewAddress, 'Wholesale Consignee (Surat Depot)')
    || str_contains($orderViewAddress, 'Godown 12, Transport Nagar')
    || str_contains($orderViewAddress, '24AAECJ1928K1Z5')
    || !str_contains($orderViewAddress, 'Billing address not recorded')) {
    $failures[] = 'The order address component must not supply a fabricated buyer, address, or GSTIN.';
}
if (!str_contains($orderViewJavaScript, "action: 'update_address'")
    || !str_contains($orderViewJavaScript, 'billing_gstin: billGstin')
    || !str_contains($orderViewJavaScript, 'Reflect edited values only after the server confirms persistence.')) {
    $failures[] = 'Order address edits must send billing and shipping snapshots and update rendered values only after server confirmation.';
}
if (str_contains($orderStatusTimeline, '11:20 AM')
    || str_contains($orderStatusTimeline, 'Est. Tomorrow')
    || str_contains($orderStatusTimeline, 'Payment Confirmed')
    || !str_contains($orderStatusTimeline, "\$order['history']")
    || !str_contains($orderStatusTimeline, "'return_initiated'")
    || !str_contains($orderStatusTimeline, "'returned'")) {
    $failures[] = 'Fulfillment timeline must use saved timestamps, distinguish fulfillment from payment, and include the return lifecycle.';
}
if (!str_contains($statusClient, 'window.currentOrder')
    || !str_contains($statusClient, 'modal.dataset.saving')
    || !str_contains($statusClient, 'result?.message')
    || str_contains($statusClient, 'statusOrderMap[newStatus]')) {
    $failures[] = 'Status controls must load the current order, guard duplicate submissions, and rely on a server-rendered timeline after save.';
}
if (!str_contains($orderViewClient, "function isPaymentSettled(order)")
    || !str_contains($orderViewClient, "order.payment_status : '').trim().toLowerCase() === 'paid'")
    || substr_count($orderViewClient, 'isPaymentSettled(o)') !== 2
    || str_contains($orderViewClient, "['delivered', 'shipped', 'confirmed', 'completed']")) {
    $failures[] = 'Customer ledger settlement must follow the saved payment state in both totals and per-order balances.';
}
if (str_contains($statusClient, 'badgeEl.innerHTML')
    || !str_contains($statusClient, 'labelEl.textContent = st.replace')
    || !str_contains($statusClient, 'badgeEl.replaceChildren(dotEl, labelEl)')) {
    $failures[] = 'The status badge fallback must render saved status text without interpreting it as HTML.';
}
if (str_contains($adminActions, 'Confirmed / Payment Verified')
    || !str_contains($adminActions, '<option value="dispatched">Dispatched</option>')
    || !str_contains($orderManagerSource, "\$status === 'return_initiated' && \$previousState !== 'delivered'")
    || !str_contains($orderManagerSource, "\$status === 'returned' && \$previousState !== 'return_initiated'")
    || !str_contains($orderManagerSource, "\$status === 'cancelled' && in_array(\$previousState")) {
    $failures[] = 'Status controls and server transitions must keep payment state separate and enforce return/cancellation prerequisites.';
}
if (str_contains($shippingSheetPage, 'Total {$totalQty} pcs')
    || str_contains($shippingSheetPreview, 'ITEM / SKU')
    || str_contains($shippingSheetPreview, 'QC: Not recorded')
    || !str_contains($shippingSheetPreview, 'NOT A CARRIER LABEL')
    || !str_contains($packingPreview, 'Order Qty')
    || !str_contains($packingPreview, 'QC Status')
    || !str_contains($packingPreview, 'Order item data could not be read')
    || !str_contains($packingPage, 'OrderManager::getLastOrderDetailsReadStatus()')) {
    $failures[] = 'Address sheets and packing slips must show their saved purpose, distinguish order quantity from packed/QC results, and expose unavailable reads.';
}
if (!str_contains($orderApiSource, "dt_api_require_csrf(\$data['csrf_token'] ?? null, \$data)")
    || !str_contains($orderApiSource, "'/^[0-9]{6}$/'")
    || !str_contains($orderApiSource, 'billing_pincode')
    || !str_contains($orderApiSource, 'beginTransaction()')
    || !str_contains($addressSnapshotMigration, 'billing_gstin')
    || !str_contains($productionSchema, '`billing_address` TEXT DEFAULT NULL')) {
    $failures[] = 'Admin address persistence must validate inputs, require CSRF, write an atomic saved-order snapshot, and provide schema columns.';
}
if (!str_contains($orderManagerSource, "'shipping_city' => \$shippingCity")
    || !str_contains($orderManagerSource, "'shipping_state' => \$shippingState")
    || !str_contains($orderManagerSource, "'shipping_pincode' => \$shippingPincode")) {
    $failures[] = 'Checkout-provided shipping city, state, and pincode must be persisted with newly created orders.';
}
if (str_contains($shippingSummary, 'Print Label')
    || !str_contains($shippingSummary, 'Print Address Sheet')
    || str_contains($shippingSummary, 'dt-kpi-badge up')) {
    $failures[] = 'The shipping summary must not call an internal address sheet a carrier label or style an unassigned carrier as active.';
}
if (!str_contains($orderViewPage, "SELECT previous_status, new_status, comment, updated_by, created_at FROM order_status_history")
    || !str_contains($orderViewPage, "\$viewOrderId = (int)(\$order['db_id'] ?? 0)")
    || !str_contains($orderActivity, "\$order['history']")
    || str_contains($orderActivity, 'Gautam Sethi')
    || str_contains($orderActivity, 'Automatic ICICI Gateway Webhook')) {
    $failures[] = 'Order detail activity must use saved history and its detail links must use the database ID.';
}
if (str_contains($orderTable, 'executeBulkPrintLabels()')
    || str_contains($orderTable, 'executeBulkPrintInvoices()')
    || str_contains($orderTable, 'executeBulkPrintPackingSlips()')
    || str_contains($bulkActions, 'VRL-99821')
    || str_contains($bulkActions, 'Kanjivaram Pure Silk')
    || str_contains($bulkActions, 'QC PASS')
    || str_contains($bulkActions, 'Wholesale Partner')
    || str_contains($bulkActions, 'amount || 45000')) {
    $failures[] = 'Bulk order documents must not use invented carrier, tax, item, QC, or customer data.';
}
if (!str_contains($bulkActions, 'Batch labels are unavailable')
    || !str_contains($bulkActions, 'Batch invoices are unavailable')
    || !str_contains($bulkActions, 'Batch packing slips are unavailable')
    || str_contains($bulkActions, "result.push({\n                        id:")) {
    $failures[] = 'Unavailable batch document actions must disclose their status and must not fabricate selected order data.';
}
if (str_contains($adminActions, 'Official Courier AWB Barcode')
    || str_contains($orderViewClient, 'Official Courier AWB Barcode')
    || !str_contains($adminActions, 'Carrier label and barcode are not generated by this page')
    || !str_contains($orderViewClient, 'Print Address Sheet')
    || str_contains($adminActions, 'QC Pass Verified')) {
    $failures[] = 'Single-order print controls must describe the saved address sheet accurately and must not claim a carrier barcode or QC pass.';
}
if (!str_contains($failedOrdersPage, '$filter_payment_status = "failed"')
    || !str_contains($refundedOrdersPage, '$filter_payment_status = "refunded"')
    || !str_contains($orderTable, "\$rowPaymentStatus === 'partially_refunded'")
    || !str_contains($orderStats, "\$paymentState = strtolower((string)(\$ord['payment_status'] ?? 'pending'))")
    || !str_contains($orderStats, "['refunded', 'partially_refunded']")
    || !str_contains($refundedOrdersPage, "'partially_refunded'")
    || !str_contains($orderTableClient, "payment === 'partially_refunded'")
    || !str_contains($orderStats, "'filter_type' => 'payment'")
    || !str_contains($orderListClient, "filterType === 'payment' ? 'paymentFilterSelect' : 'statusFilterSelect'")) {
    $failures[] = 'Failed and refunded order views must count and filter payment state separately from fulfillment state.';
}
if (!str_contains($orderStatusTimeline, "'key' => 'return_initiated', 'label' => 'Return initiated'")
    || !str_contains($orderStatusTimeline, "'key' => 'returned', 'label' => 'Returned'")
    || !str_contains($statusClient, 'window.location.reload(), 600')) {
    $failures[] = 'The server-rendered order timeline should represent return stages without resetting to the first step.';
}

Database::setPdo(null, true);
$offlineStatusUpdate = OrderManager::updateStatus('ORDER-1', 'cancelled');
$offlineBulkStatusUpdate = OrderManager::bulkUpdateStatus(['ORDER-1'], 'cancelled');
if ($offlineStatusUpdate || !empty($offlineBulkStatusUpdate['success']) || ($offlineBulkStatusUpdate['updated_count'] ?? 0) !== 0) {
    $failures[] = 'Single and bulk order status updates must fail when persistent storage is unavailable.';
}
if (!str_contains($orderManagerSource, 'if ($db === null || Database::isMockMode())')
    || !str_contains($ordersApi, 'Order status storage is unavailable; no status was changed.')) {
    $failures[] = 'Order status updates must report storage unavailability instead of false success.';
}
Database::reset();
if ($failures) {
    foreach ($failures as $failure) fwrite(STDERR, "[FAIL] {$failure}\n");
    fwrite(STDERR, count($failures) . " order progression assertion(s) failed.\n");
    exit(1);
}
fwrite(STDOUT, "Order status, detail-read, and document assertions passed.\n");
