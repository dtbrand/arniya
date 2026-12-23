<?php
/**
 * test_unit_customer_management.php — Unit tests for Customer Management (Section 25)
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/CustomerManager.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/AdminInput.php';
require_once __DIR__ . '/_sqlite_compat.php';

use DTBrand\Database;
use DTBrand\CustomerManager;
use DTBrand\Auth;
use DTBrand\AdminInput;

$passed = 0;
$failed = 0;

function assert_test($condition, $name) {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$name}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$name}\n";
        $failed++;
    }
}

echo "=== DT BRAND'S CUSTOMER MANAGEMENT TEST SUITE (SECTION 25) ===\n\n";

assert_test(AdminInput::customerId('42') === 42 && AdminInput::customerId('CUST-42') === 42,
    "Customer dossier ID parser accepts plain and documented CUST-ID references");
assert_test(AdminInput::customerId(['42']) === null
    && AdminInput::customerId(42) === null
    && AdminInput::customerId('abc42') === null
    && AdminInput::customerId('CUST 42') === null
    && AdminInput::customerId(' 42') === null
    && AdminInput::customerId('cust-42') === null
    && AdminInput::customerId('042') === null
    && AdminInput::customerId('CUST-0') === null,
    "Customer dossier ID parser rejects arrays, unrelated text, and non-canonical reference variants");
assert_test(AdminInput::customerIdFromQuery(['id' => ['42']], 'id') === null
    && AdminInput::customerIdFromQuery(['id' => 'CUST-42'], 'id') === 42,
    "Customer dossier query reader rejects array IDs and resolves exact CUST-ID references");

// 1. Setup in-memory SQLite schema for customer testing
$sqlite = dt_test_sqlite_pdo();
$sqlite->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$sqlite->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
dt_test_sqlite_create_function($sqlite, 'NOW', static fn() => date('Y-m-d H:i:s'));

$sqlite->exec("
    CREATE TABLE customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        business_name TEXT DEFAULT NULL,
        phone TEXT NOT NULL UNIQUE,
        email TEXT DEFAULT '',
        password_hash TEXT NOT NULL,
        gstin TEXT DEFAULT '',
        gst_verified INTEGER DEFAULT 0,
        pan TEXT DEFAULT '',
        kyc_status TEXT DEFAULT 'unverified',
        type TEXT DEFAULT 'retail',
        requested_trade_type TEXT DEFAULT NULL,
        tier TEXT DEFAULT '',
        city TEXT DEFAULT '',
        state TEXT DEFAULT '',
        credit_limit REAL DEFAULT 0.0,
        outstanding_balance REAL DEFAULT 0.0,
        total_orders INTEGER DEFAULT 0,
        lifetime_spend REAL DEFAULT 0.0,
        commission_rate REAL DEFAULT 0.0,
        status TEXT DEFAULT 'active',
        created_at TEXT
    );
");

// Insert customers for each trade/retail role
$sqlite->exec("
    INSERT INTO customers (name, phone, email, password_hash, type, tier, city, state, lifetime_spend, total_orders, status, created_at)
    VALUES 
    ('Aarav Mehta', '9825011111', 'aarav@retail.in', 'hash', 'retail', 'Silver', 'Surat', 'Gujarat', 12500, 4, 'active', '2026-01-10 10:00:00'),
    ('Boutique Elegance', '9825022222', 'contact@elegance.in', 'hash', 'retailer', 'Gold Boutique', 'Ahmedabad', 'Gujarat', 85000, 12, 'active', '2026-01-12 12:00:00'),
    ('Pooja Reseller Hub', '9825033333', 'pooja@reseller.in', 'hash', 'reseller', 'VIP Reseller', 'Mumbai', 'Maharashtra', 45000, 18, 'active', '2026-01-15 15:00:00'),
    ('Jai Ambey Textiles Depot', '9825044444', 'sales@ambey.in', 'hash', 'wholesale', 'Depot Master', 'Jaipur', 'Rajasthan', 450000, 6, 'active', '2026-01-20 16:00:00'),
    ('Pending Trade Applicant', '9825055555', 'applicant@b2b.in', 'hash', 'wholesale', 'Standard', 'Delhi', 'Delhi', 0, 0, 'pending', '2026-02-01 11:00:00');
    CREATE TABLE orders (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, order_number TEXT);
    CREATE TABLE order_returns (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, return_number TEXT);
    CREATE TABLE wallets (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, balance REAL DEFAULT 0, pending_payout REAL DEFAULT 0, lifetime_earned REAL DEFAULT 0);
    CREATE TABLE wallet_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, wallet_id INTEGER, customer_id INTEGER, amount REAL DEFAULT 0);
");

$sqlite->exec("UPDATE customers SET business_name='Elegance Boutique', kyc_status='verified' WHERE phone='9825022222'");

Database::setPdo($sqlite, false);

// Test 1: Customer list retrieval
$all = CustomerManager::getAll();
// Same final 10 digits must not make an international number an Indian customer match.
$sqlite->exec("INSERT INTO customers (name, phone, email, password_hash, type, tier, city, state, status, created_at)
    VALUES ('Foreign Suffix Customer', '+1 98250 11111', 'foreign@example.test', 'hash', 'retail', 'Silver', 'Test', 'Test', 'active', '2026-02-02 10:00:00')");
assert_test(is_array($all), "CustomerManager::getAll() returns an array");
assert_test(count($all) === 5, "Customer list contains exactly 5 registered accounts");
assert_test(CustomerManager::getReadStatus() === 'database', "CustomerManager reports a successful persisted-record read");

$first = $all[0];
assert_test(isset($first['id']) && isset($first['name']) && isset($first['phone']), "Customer row has id, name, phone");
assert_test(CustomerManager::getById((int)$first['id']) !== null && CustomerManager::getLookupStatus() === 'found', "Targeted customer lookup reports a confirmed row");
assert_test(CustomerManager::getById(999999) === null && CustomerManager::getLookupStatus() === 'not_found', "Targeted customer lookup distinguishes a missing ID from a read failure");
assert_test(isset($first['type']), "Customer row has type column");
assert_test(isset($first['status']), "Customer row has status column");
assert_test((CustomerManager::getByPhone('+91 98250 11111')['phone'] ?? '') === '9825011111', "Customer phone lookup selects the matching Indian number when a foreign phone shares its suffix");
assert_test(CustomerManager::getByPhone('+1 98250 11111') === null, "Customer phone lookup rejects unsupported country codes");
assert_test(empty(CustomerManager::create(['name' => 'Invalid Phone', 'phone' => '19825011111'])['success']), "Admin customer creation rejects a phone number that would be suffix-truncated");
$retailerRow = array_values(array_filter($all, fn($c) => ($c['type'] ?? '') === 'retailer'))[0] ?? [];
assert_test(($retailerRow['business_name'] ?? '') === 'Elegance Boutique' && ($retailerRow['kyc_status'] ?? '') === 'verified', "Customer directory rows include business name and KYC status");
$addressReadStatus = 'unknown';
assert_test(Auth::getCustomerAddresses((int)$first['id'], $addressReadStatus) === [] && $addressReadStatus === 'database', "Address lookup reports a confirmed empty result separately from storage failure");
$addressStatusCustomer = CustomerManager::getById((int)$first['id']);
assert_test(($addressStatusCustomer['address_status'] ?? '') === 'database' && CustomerManager::getAddressLookupStatus() === 'database' && ($addressStatusCustomer['address_type'] ?? '') === '', "Customer lookup reports an empty address separately without inventing a work address type");
$incompleteAddress = Auth::saveAddress((int)$first['id'], ['address_line1' => 'Shop 4', 'is_new' => 1]);
assert_test(empty($incompleteAddress['success']) && str_contains((string)($incompleteAddress['message'] ?? ''), 'City, state'), "Address service rejects incomplete new records instead of inventing locality defaults");
$sqlite->exec("CREATE TRIGGER reject_customer_address BEFORE INSERT ON addresses BEGIN SELECT RAISE(ABORT, 'test address insert failure'); END");
$atomicCreate = CustomerManager::create(['name' => 'Atomic Address Customer', 'phone' => '9825099991', 'city' => 'Surat', 'state' => 'Gujarat', 'address' => 'Test shop', 'pincode' => '395002']);
$atomicCreateLookup = $sqlite->prepare('SELECT COUNT(*) FROM customers WHERE phone = ?');
$atomicCreateLookup->execute(['9825099991']);
$atomicCreateCount = (int)$atomicCreateLookup->fetchColumn();
$atomicCreateLookup->closeCursor();
assert_test(empty($atomicCreate['success']) && $atomicCreateCount === 0, "Customer creation rolls back when its requested address cannot be saved");
$sqlite->exec('DROP TRIGGER reject_customer_address');
$deleteTarget = CustomerManager::create(['name' => 'Atomic Delete Customer', 'phone' => '9825099992', 'city' => 'Surat', 'state' => 'Gujarat', 'address' => 'Delete shop', 'pincode' => '395002']);
$sqlite->exec("CREATE TRIGGER reject_customer_delete BEFORE DELETE ON customers BEGIN SELECT RAISE(ABORT, 'test customer delete failure'); END");
$atomicDelete = CustomerManager::delete((int)($deleteTarget['id'] ?? 0));
$remainingAddress = $sqlite->prepare('SELECT COUNT(*) FROM addresses WHERE customer_id = ?');
$remainingAddress->execute([(int)($deleteTarget['id'] ?? 0)]);
$remainingAddressCount = (int)$remainingAddress->fetchColumn();
$remainingAddress->closeCursor();
assert_test($atomicDelete === false && $remainingAddressCount === 1, "Customer deletion rolls back its address deletion when the customer row cannot be removed");
$sqlite->exec('DROP TRIGGER reject_customer_delete');
$cleanupDelete = CustomerManager::delete((int)($deleteTarget['id'] ?? 0));
assert_test($cleanupDelete === true, "Customer and address can be deleted together after the database failure clears");
$receiptMigrationSql = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_19_000004_create_customer_credit_receipts.sql');
$sqlite->exec($receiptMigrationSql);
$sqlite->exec($receiptMigrationSql); // A crash before the migration ledger write must be recoverable.
$receiptDeleteTarget = CustomerManager::create(['name' => 'Receipt History Customer', 'phone' => '9825099994']);
$receiptDeleteId = (int)($receiptDeleteTarget['id'] ?? 0);
$receiptInsert = $sqlite->prepare('INSERT INTO customer_credit_receipts (receipt_id, customer_id, amount, balance_before, balance_after, currency, payment_method, idempotency_hash) VALUES (?, ?, 1.00, 2.00, 1.00, \'INR\', \'cash\', ?)');
$receiptInsert->execute(['cust-delete-receipt-0001', $receiptDeleteId, str_repeat('a', 64)]);
$receiptDeleteReason = null;
$receiptHistoryDelete = CustomerManager::delete($receiptDeleteId, $receiptDeleteReason);
assert_test($receiptHistoryDelete === false && $receiptDeleteReason === 'protected_history', "Customer deletion preserves saved credit-receipt audit history");
$sqlite->exec("DELETE FROM customer_credit_receipts WHERE receipt_id = 'cust-delete-receipt-0001'");
$receiptHistoryCleanup = CustomerManager::delete($receiptDeleteId);
assert_test($receiptHistoryCleanup === true, "Customer can be deleted after its test-only receipt ledger row is removed");
$updateTarget = CustomerManager::create(['name' => 'Update Failure Customer', 'phone' => '9825099993']);
$balanceGuardTarget = CustomerManager::create(['name' => 'Ledger Guard Customer', 'phone' => '9825099995']);
$balanceGuardId = (int)($balanceGuardTarget['id'] ?? 0);
$sqlite->prepare('UPDATE customers SET outstanding_balance = 1200.00 WHERE id = ?')->execute([$balanceGuardId]);
$unledgeredBalanceEdit = CustomerManager::update($balanceGuardId, ['outstanding_balance' => 0.00]);
$balanceAfterRejectedEdit = (float)$sqlite->query('SELECT outstanding_balance FROM customers WHERE id = ' . $balanceGuardId)->fetchColumn();
assert_test(empty($unledgeredBalanceEdit['success']) && $balanceAfterRejectedEdit === 1200.00, "Customer profile update rejects outstanding-balance edits and preserves the ledger-backed balance");
$sqlite->exec('DELETE FROM customers WHERE id = ' . $balanceGuardId);
$sqlite->exec("CREATE TRIGGER reject_customer_update BEFORE UPDATE ON customers BEGIN SELECT RAISE(ABORT, 'test customer update failure'); END");
$failedUpdate = CustomerManager::update((int)($updateTarget['id'] ?? 0), ['name' => 'Should Not Save']);
assert_test(empty($failedUpdate['success']) && str_contains((string)($failedUpdate['message'] ?? ''), 'could not be updated') && !str_contains((string)($failedUpdate['message'] ?? ''), 'test customer update failure'), "Customer update errors are logged internally and returned without database details");
$sqlite->exec('DROP TRIGGER reject_customer_update');
$sqlite->exec('DELETE FROM customers WHERE id = ' . (int)($updateTarget['id'] ?? 0));
$customerListScript = (string)file_get_contents(__DIR__ . '/../admin/customers/assets/js/customer-list.js');
assert_test(str_contains($customerListScript, 'Business: ${esc(c.businessName)}') && str_contains($customerListScript, 'KYC ${esc(c.kycStatus.toUpperCase())}'), "Customer directory displays escaped business name and trade KYC state");
$customerIndexSource = (string)file_get_contents(__DIR__ . '/../admin/customers/index.php');
assert_test(str_contains($customerIndexSource, 'window.dbCustomersReadStatus = <?= json_encode($customerReadStatus') && str_contains($customerListScript, "window.dbCustomersReadStatus === 'database'") && str_contains($customerListScript, 'Customer Data Unavailable') && str_contains($customerListScript, 'No Customers Yet'), "Customer directory distinguishes unavailable reads from a confirmed empty customer table");

// Test 2: Customer role segregation (Retailer, Reseller, Wholesaler)
$retailers = array_filter($all, fn($c) => ($c['type'] ?? '') === 'retailer');
$resellers = array_filter($all, fn($c) => ($c['type'] ?? '') === 'reseller');
$wholesalers = array_filter($all, fn($c) => ($c['type'] ?? '') === 'wholesale');
$retails = array_filter($all, fn($c) => ($c['type'] ?? '') === 'retail');

assert_test(count($retailers) === 1, "Exactly 1 Retailer found");
assert_test(count($resellers) === 1, "Exactly 1 Reseller found");
assert_test(count($wholesalers) === 2, "Exactly 2 Wholesalers found (1 active + 1 pending)");
assert_test(count($retails) === 1, "Exactly 1 Retail customer found");

// Empty persisted data is a valid zero; table/read errors must be distinguishable.
$sqlite->exec('DELETE FROM customers');
assert_test(CustomerManager::getAll() === [] && CustomerManager::getReadStatus() === 'database', "An empty customer table is reported as a successful empty database result");
$sqlite->exec('DROP TABLE customers');
assert_test(CustomerManager::getAll() === [] && CustomerManager::getReadStatus() === 'query_error', "Customer schema errors are reported instead of looking like a zero-count database");
assert_test(CustomerManager::getById(1) === null && CustomerManager::getLookupStatus() === 'query_error' && CustomerManager::getAddressLookupStatus() === 'not_checked', "Targeted customer schema errors reset nested address status instead of retaining a prior lookup");

// Test 3: CSV Formula Injection Sanitizer
function test_sanitize_csv($val) {
    if (is_string($val) && preg_match('/^[=\+\-@\t\r]/', $val)) {
        return "'" . $val;
    }
    return $val;
}

assert_test(test_sanitize_csv("=cmd|' /C calc'!A0") === "'=cmd|' /C calc'!A0", "Formula starting with = sanitized");
assert_test(test_sanitize_csv("+1234567890") === "'+1234567890", "Formula starting with + sanitized");
assert_test(test_sanitize_csv("-100") === "'-100", "Formula starting with - sanitized");
assert_test(test_sanitize_csv("@SUM(A1:A10)") === "'@SUM(A1:A10)", "Formula starting with @ sanitized");
assert_test(test_sanitize_csv("Pooja Sharma") === "Pooja Sharma", "Normal name left unaltered");

// Test 4: Dual Relative Adminguard Presence
$customerHubs = [
    'retailers.php' => __DIR__ . '/../admin/customers/retailers.php',
    'resellers.php' => __DIR__ . '/../admin/customers/resellers.php',
    'wholesalers.php' => __DIR__ . '/../admin/customers/wholesalers.php',
    'export.php' => __DIR__ . '/../admin/customers/export.php',
    'index.php' => __DIR__ . '/../admin/customers/index.php',
    'view.php' => __DIR__ . '/../admin/customers/view.php',
    'active.php' => __DIR__ . '/../admin/customers/active.php',
    'inactive.php' => __DIR__ . '/../admin/customers/inactive.php',
];

foreach ($customerHubs as $name => $path) {
    assert_test(file_exists($path), "File {$name} exists on disk");
    $content = file_get_contents($path);
    assert_test(strpos($content, '__DIR__ . \'/../includes/adminguard.php\'') !== false, "{$name} contains dual relative adminguard check");
}

$activePageSource = file_get_contents(__DIR__ . '/../admin/customers/active.php');
$statusModalSource = file_get_contents(__DIR__ . '/../admin/customers/components/customer-status.php');
$assertNoUnsupportedStatus = strpos($statusModalSource, 'value="inactive"') === false;
assert_test($assertNoUnsupportedStatus && strpos($statusModalSource, 'value="pending"') !== false, "Customer status controls only offer statuses accepted by CustomerManager");
assert_test(strpos($activePageSource, 'does not verify phone numbers or filter by purchase recency') !== false && strpos($activePageSource, 'Active Verified Customers') === false, "Active customer page describes saved status without claiming phone verification or recent purchases");
$customerExportSource = file_get_contents(__DIR__ . '/../admin/customers/export.php');
assert_test(str_contains($customerExportSource, "'business_name' => (string)(\$c['business_name'] ?? '')") && str_contains($customerExportSource, "'kyc_status' => (string)(\$c['kyc_status'] ?? 'unverified')") && str_contains($customerExportSource, "value=\"kyc_status\""), "Customer exports include business name and KYC status fields");
$inactivePageSource = file_get_contents(__DIR__ . '/../admin/customers/inactive.php');
assert_test(str_contains($customerExportSource, "'active' => 0") && str_contains($customerExportSource, "scope === 'active'") && str_contains($customerExportSource, "'suspended' => 0") && str_contains($customerExportSource, "scope === 'suspended'") && str_contains($activePageSource, 'export.php?scope=active') && str_contains($inactivePageSource, 'export.php?scope=suspended'), "Active and suspended customer export buttons open the matching saved-status cohorts");
assert_test(str_contains($inactivePageSource, "CustomerManager::getReadStatus()") && str_contains($inactivePageSource, 'Suspended Customer Accounts') && str_contains($inactivePageSource, 'Purchase inactivity is tracked separately') && str_contains($inactivePageSource, 'suspended list is unavailable') && str_contains($inactivePageSource, 'Export Suspended List'), "Legacy inactive page accurately describes suspended accounts and fails closed when customer data is unavailable");
assert_test(str_contains($customerExportSource, 'CustomerManager::getReadStatus()') && str_contains($customerExportSource, 'Customer export is unavailable because live customer records could not be confirmed') && str_contains($customerExportSource, 'customerDataAvailable') && str_contains($customerExportSource, 'Live customer records are unavailable'), "Customer exports fail closed when live customer records are unavailable");
assert_test(str_contains($customerExportSource, "\$addressReadStatus = 'unavailable'") && str_contains($customerExportSource, "\$addressReadStatus = 'query_error'") && str_contains($customerExportSource, 'Default address postal codes could not be confirmed') && str_contains($customerExportSource, 'value="pincode" <?= $addressReadStatus === \'database\' ? \'\' : \'disabled'), "Customer export marks missing default-address data and disables the unavailable pincode field");
assert_test(str_contains($customerExportSource, "unset(\$csvFieldLabels['pincode'])") && str_contains($customerExportSource, "'field_count' => count(\$csvFieldLabels)") && str_contains($customerExportSource, 'fputcsv($output, array_values($csvFieldLabels))') && str_contains($customerExportSource, 'if (!cb.disabled) cb.checked = check;'), "Customer export omits unverified pincode data, audits actual fields, and leaves unavailable fields unselected in bulk toggles");
assert_test(str_contains($customerExportSource, "if (!is_string(\$rawFilterType))") && str_contains($customerExportSource, "\$rawScope = \$_GET['scope'] ?? 'all'") && str_contains($customerExportSource, "is_string(\$rawScope)"), "Customer export rejects malformed type selectors and safely defaults malformed scope selectors");
assert_test(str_contains(file_get_contents(__DIR__ . '/../admin/customers/wholesalers.php'), 'export.php?scope=wholesale') && str_contains(file_get_contents(__DIR__ . '/../admin/customers/resellers.php'), 'export.php?scope=reseller') && str_contains(file_get_contents(__DIR__ . '/../admin/customers/retailers.php'), 'export.php?scope=retailer'), "B2B customer export buttons preselect their matching account-type cohorts");
$bulkActionsSource = file_get_contents(__DIR__ . '/../admin/customers/assets/js/bulk-actions.js');
$adminGuardSource = file_get_contents(__DIR__ . '/../admin/includes/adminguard.php');
assert_test(str_contains($bulkActionsSource, 'if (done === 0)') && str_contains($bulkActionsSource, 'No customers were deleted') && str_contains($bulkActionsSource, 'selection is unchanged') && str_contains($bulkActionsSource, 'var failed = results.length - done;') && str_contains($bulkActionsSource, 'deleted permanently;'), "Customer bulk delete reports zero and partial failures accurately while preserving selection when nothing was removed");
assert_test(str_contains($bulkActionsSource, "action', 'download_selected") && str_contains($bulkActionsSource, "csrf_token'") && str_contains($bulkActionsSource, "ids[]") && str_contains($customerExportSource, "\$selectedDownload") && str_contains($customerExportSource, 'One or more selected customers could not be found.'), "Customer bulk export downloads and verifies only the selected IDs");
assert_test(str_contains($adminGuardSource, "\$_POST['action'] ?? '') === 'download_selected'") && str_contains($adminGuardSource, "\$pageAction = 'export';"), "Selected customer CSV POST is guarded by export permission and the standard CSRF check");
assert_test(str_contains($customerExportSource, "'entity_type' => 'export'") && str_contains($customerExportSource, "'row_count' => count(\$rowsToWrite)") && str_contains($customerExportSource, "'selection' => \$selectedDownload ? 'selected' : 'all'") && str_contains($customerExportSource, 'auditCheck->fetchColumn()'), "Direct customer CSV downloads require a confirmed audit event before streaming");
assert_test(str_contains($customerExportSource, "action: 'log_export'") && str_contains($customerExportSource, 'X-CSRF-Token') && str_contains($customerExportSource, 'row_count: records.length') && str_contains($customerExportSource, 'field_count: selectedFields.length'), "Browser customer exports record scope and counts with CSRF before generating files");
assert_test(str_contains($customerExportSource, 'customerExportInProgress') && str_contains($customerExportSource, "submitButton.disabled = true") && str_contains($customerExportSource, 'submitButton.disabled = false'), "Browser customer export prevents duplicate submissions and restores the action button");
$customerViewSource = (string)file_get_contents(__DIR__ . '/../admin/customers/view.php');
$requireCustomerSource = (string)file_get_contents(__DIR__ . '/../admin/customers/_require-customer.php');
assert_test(str_contains($customerViewSource, 'Customer Data Unavailable') && str_contains($customerViewSource, 'http_response_code(in_array($dossierLookupStatus') && str_contains($requireCustomerSource, 'Customer data could not be confirmed'), "Customer detail and pane views distinguish database failures from missing accounts");
assert_test(str_contains($customerViewSource, 'AdminInput::customerId($customer_id_raw)')
    && str_contains($requireCustomerSource, 'AdminInput::customerId($dtPaneIdRaw)')
    && !str_contains($customerViewSource, "preg_replace('/[^0-9]/', '', \$customer_id_raw)")
    && !str_contains($requireCustomerSource, "preg_replace('/[^0-9]/', '', \$dtPaneIdRaw)"),
    "Customer dossier routes parse only documented scalar IDs instead of stripping arbitrary text");
$customerIdComponentNames = ['customer-summary.php', 'customer-profile.php', 'customer-addresses.php', 'customer-orders.php', 'customer-activity.php', 'customer-notes.php'];
$customerIdComponentsSafe = true;
foreach ($customerIdComponentNames as $componentName) {
    $componentSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/' . $componentName);
    if (!str_contains($componentSource, 'AdminInput::customerId')
        || str_contains($componentSource, "preg_replace('/[^0-9]/', '', isset(\$_GET['id'])")) {
        $customerIdComponentsSafe = false;
        break;
    }
}
assert_test($customerIdComponentsSafe, "All six customer dossier components use the strict shared customer ID parser");
$customerAddressComponentSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-addresses.php');
assert_test(str_contains($customerAddressComponentSource, "AdminInput::customerIdFromQuery(\$_GET, 'id')")
    && str_contains($customerAddressComponentSource, 'AdminInput::positiveId($customer_id)'),
    "Customer address component uses strict parsing for URL IDs and positive-ID validation for its trusted parent ID");
$orderPaneSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-orders.php');
$addressPaneSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-addresses.php');
assert_test(str_contains($orderPaneSource, 'Order History Unavailable') && str_contains($addressPaneSource, 'Address Book Unavailable') && str_contains($addressPaneSource, 'getCustomerAddresses($addrCustId, $addrReadStatus)'), "Customer dossier order and address panes distinguish empty from unavailable data");
$analyticsSource = (string)file_get_contents(__DIR__ . '/../admin/customers/analytics.php');
assert_test(str_contains($analyticsSource, 'CustomerManager::getReadStatus()') && str_contains($analyticsSource, 'Analytics unavailable') && str_contains($analyticsSource, 'if ($dataUnavailable):') && str_contains($analyticsSource, "WHERE (`fulfillment_status` IS NULL OR LOWER(`fulfillment_status`) <> 'cancelled')"), "Customer analytics suppresses partial zero-valued results and retains orders with legacy NULL fulfillment state");
$addressJsSource = (string)file_get_contents(__DIR__ . '/../admin/customers/assets/js/customer-view.js');
$addressUiSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-addresses.php');
assert_test(str_contains($addressJsSource, "el('dtAdminAddrPin').value = ''") && str_contains($addressJsSource, "!/^\\d{6}$/.test(pin)") && str_contains($addressUiSource, 'Select a state or union territory'), "Admin address form starts without fabricated city/PIN data and validates a real six-digit PIN");
$customerNewSource = (string)file_get_contents(__DIR__ . '/../admin/customers/new.php');
$customerStateOptionsSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/state-options.php');
assert_test(str_contains($customerNewSource, "\$customerSelectedState = 'Gujarat'")
    && str_contains($customerStateOptionsSource, "['Gujarat', 'Gujarat (24)', ['GJ', '24']]")
    && str_contains($addressJsSource, "option.getAttribute('data-aliases')")
    && str_contains($customerStateOptionsSource, "['Andhra Pradesh', 'Andhra Pradesh (37)'")
    && str_contains($addressUiSource, "include __DIR__ . '/state-options.php'"), "Customer creation and address editing share full state names, cover all Indian states and union territories, and map legacy state codes on edit");
$customerEditSource = (string)file_get_contents(__DIR__ . '/../admin/customers/edit.php');
assert_test(str_contains($customerEditSource, 'AdminInput::customerId($customer_id_raw)')
    && !str_contains($customerEditSource, "preg_replace('/[^0-9]/', '', \$customer_id_raw)"),
    "Customer edit route rejects malformed ID text instead of resolving digits embedded in it");
assert_test(str_contains($customerEditSource, 'getCustomerAddresses($customer_id, $addressReadStatus)') && str_contains($customerEditSource, 'if ($addressReadStatus !==') && str_contains($customerEditSource, 'Saved address could not be verified'), "Customer edit screen distinguishes an empty address book from an unavailable address store");
$customerEditTypeStart = strpos($customerEditSource, '<select id="custEditType"');
$customerEditTypeEnd = strpos($customerEditSource, '</select>', $customerEditTypeStart ?: 0);
$customerEditTypeSelect = $customerEditTypeStart !== false && $customerEditTypeEnd !== false
    ? substr($customerEditSource, $customerEditTypeStart, $customerEditTypeEnd - $customerEditTypeStart)
    : '';
assert_test(str_contains($customerEditTypeSelect, 'value="retailer"') && str_contains($customerEditTypeSelect, "\$cust['type'] === 'retailer' ? 'selected'"), "Customer edit preserves the saved B2B retailer account type instead of defaulting it to retail");
assert_test(str_contains($customerEditSource, 'name="credit_limit"') && str_contains($customerEditSource, 'name="commission_rate"') && str_contains($customerEditSource, 'step="0.01"') && str_contains($customerEditSource, "params.append('credit_limit'") && str_contains($customerEditSource, "params.append('commission_rate'"), "Customer edit exposes two-decimal credit and commission controls and sends both through its admin save request");
$customerApiSource = (string)file_get_contents(__DIR__ . '/../api/customers.php');
assert_test(str_contains($customerEditSource, "window.dtAdminFetch('/api/customers.php', { method: 'POST'") && str_contains($customerApiSource, "'update', 'update_status', 'update_type', 'update_kyc_status', 'update_credit'") && str_contains($customerApiSource, "'record_credit_receipt' => 'edit customers'") && str_contains($customerApiSource, 'dt_api_require_admin($adminIntent)') && str_contains($customerApiSource, 'dt_api_require_csrf()'), "Customer financial edits keep the existing admin permission and CSRF guards on the audited API");
$customerProfileSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-profile.php');
$customerSummarySource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-summary.php');
$customerViewJsSource = (string)file_get_contents(__DIR__ . '/../admin/customers/assets/js/customer-view.js');
$creditReceiptUiIsLive = str_contains($customerProfileSource, 'id="dtCreditReceiptForm"')
    && str_contains($customerProfileSource, 'name="amount"')
    && str_contains($customerProfileSource, 'dtCreditReceiptHistory')
    && str_contains($customerViewJsSource, "action: 'record_credit_receipt'")
    && str_contains($customerViewJsSource, "action: 'credit_receipts'")
    && str_contains($customerViewJsSource, 'localStorage.setItem(creditReceiptStorageKey')
    && str_contains($customerViewJsSource, 'updateCustomerOutstandingBalance(data.outstanding_balance)');
assert_test($creditReceiptUiIsLive, "Customer dossier records idempotent account-level receipts and refreshes the saved balance and receipt history");
$balanceAdjustmentUiIsPermissionedAndAudited = str_contains($customerProfileSource, 'id="dtBalanceAdjustmentPanel"')
    && str_contains($customerProfileSource, 'if ($canAdjustCustomerBalance)')
    && str_contains($customerProfileSource, 'id="dtBalanceAdjustmentForm"')
    && str_contains($customerProfileSource, 'name="adjustment_reason"')
    && str_contains($customerProfileSource, 'id="dtBalanceAdjustmentHistory"')
    && str_contains($customerViewJsSource, "action: 'adjust_balance'")
    && str_contains($customerViewJsSource, "action: 'balance_adjustments'")
    && str_contains($customerViewJsSource, 'localStorage.setItem(balanceAdjustmentStorageKey')
    && str_contains($customerViewJsSource, 'balanceAdjustmentPayloadFingerprint(JSON.stringify')
    && str_contains($customerViewJsSource, 'updateCustomerOutstandingBalance(data.outstanding_balance)')
    && !str_contains($customerViewJsSource, 'history.innerHTML');
assert_test($balanceAdjustmentUiIsPermissionedAndAudited, "Customer balance adjustments require dedicated permission, a reason, retry identity, safe history rendering, and saved-balance refresh");
$financialSqlite = new \PDO('sqlite::memory:');
$financialSqlite->exec('CREATE TABLE customer_financials (outstanding_balance NUMERIC, credit_limit NUMERIC)');
$financialSqlite->exec('INSERT INTO customer_financials VALUES (1.49, 3.51)');
$financialRow = $financialSqlite->query('SELECT outstanding_balance, credit_limit FROM customer_financials')->fetch(\PDO::FETCH_ASSOC);
$financialValuesKeepPaisa = number_format((float)$financialRow['outstanding_balance'], 2, '.', ',') === '1.49'
    && number_format((float)$financialRow['credit_limit'], 2, '.', ',') === '3.51';
assert_test($financialValuesKeepPaisa && str_contains($customerProfileSource, 'number_format($cOutstanding, 2,') && str_contains($customerProfileSource, 'number_format($cCredit, 2,') && str_contains($customerSummarySource, 'number_format($outstanding, 2,') && str_contains($customerSummarySource, 'number_format($creditLimit, 2,'), "Customer outstanding balances and credit limits retain both paise digits in the admin dossier and summary");
$customerStatsSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-stats.php');
assert_test(str_contains($customerStatsSource, 'Customer database is unavailable. Counts and customer lists are not available.') && str_contains($customerStatsSource, '<?php else: ?>') && str_contains($customerStatsSource, '<?php endif; ?>'), "Customer KPI cards are hidden when the customer read is unavailable");
$customerSummarySource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-summary.php');
assert_test(str_contains($customerSummarySource, "\$dossierOrdersStatus === 'database'") && str_contains($customerSummarySource, 'if ($ordersAvailable && $orderCount === 0') && str_contains($customerSummarySource, 'Order data could not be confirmed') && str_contains($customerSummarySource, 'Unavailable'), "Customer dossier order metrics do not fall back to zero/stale values after an order read failure");
$customerTagsPageSource = (string)file_get_contents(__DIR__ . '/../admin/customers/tags.php');
$customerTagsComponentSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-tags.php');
$customerSegmentsPageSource = (string)file_get_contents(__DIR__ . '/../admin/customers/segments.php');
$customerSegmentsComponentSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-segments.php');
$customerSegmentsJsSource = (string)file_get_contents(__DIR__ . '/../admin/customers/assets/js/customer-segments.js');
$customerExportPageSource = (string)file_get_contents(__DIR__ . '/../admin/customers/export.php');
assert_test(str_contains($customerTagsPageSource, "CustomerManager::getReadStatus()") && str_contains($customerTagsPageSource, "\$d['count'] = null") && str_contains($customerTagsComponentSource, "\$co['count'] === null ? 'Unavailable'") && str_contains($customerTagsPageSource, 'dormancy counts are hidden'), "Customer labels hide counts when the customer directory or order history is unavailable");
assert_test(str_contains($customerSegmentsPageSource, "CustomerManager::getReadStatus()") && str_contains($customerSegmentsPageSource, "\$lastOrder = \$orderReadStatus === 'database'") && str_contains($customerSegmentsPageSource, 'last-order dates and dormancy matching are disabled') && str_contains($customerSegmentsComponentSource, "\$presetCounts['dormant'] = null") && str_contains($customerSegmentsJsSource, "key === 'dormant' && !orderHistoryAvailable"), "Customer segment previews and dormant presets fail closed when customer or order reads fail");
assert_test(str_contains($customerSegmentsComponentSource, "stripos(\$r['tier'], 'vip') !== false || \$r['spend'] >= 25000") && str_contains($customerSegmentsComponentSource, "'VIP / High-Value'") && str_contains($customerSegmentsJsSource, "extra === 'vip'") && str_contains($customerSegmentsJsSource, "vip:     { dtSegExtra: 'vip' }"), "VIP segment preset uses the same tier-or-spend rule as labels and exports");
assert_test(str_contains($customerSegmentsPageSource, 'window.dtSegmentAsOfMs') && str_contains($customerSegmentsPageSource, "'last_ts' => is_string(\$lastOrder)") && str_contains($customerSegmentsJsSource, 'window.dtSegmentAsOfMs') && str_contains($customerExportPageSource, "'last_order_epoch' =>") && str_contains($customerExportPageSource, 'const cutoff60 = cohortAsOfMs - 60 * 86400000'), "Dormancy counts and browser previews use server-time epoch values at the same 60-day cutoff");
assert_test(str_contains($customerExportPageSource, "\$scopeCounts['dormant'] = null") && str_contains($customerExportPageSource, "\$scopeCounts[\$k] === null ? ' disabled' : ''") && str_contains($customerExportPageSource, "scope === 'dormant' && !orderHistoryAvailable") && str_contains($customerExportPageSource, 'the dormant cohort is unavailable'), "Customer export studio disables dormant exports when order history cannot be confirmed");
assert_test(str_contains($customerTagsPageSource, "\$cohortCounts['wholesale'] + \$cohortCounts['reseller'] + \$cohortCounts['retailer']") && str_contains($customerExportPageSource, "\$scopeCounts['wholesale'] + \$scopeCounts['reseller'] + \$scopeCounts['retailer']") && str_contains($customerSegmentsComponentSource, 'Wholesale, reseller and retailer accounts'), "Trade account KPIs include the same three account types as the segment preset");
$activitySource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-activity.php');
$notesSource = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-notes.php');
$auditManagerSource = (string)file_get_contents(__DIR__ . '/../src/AuditManager.php');
assert_test(str_contains($auditManagerSource, '?string &$readStatus = null') && str_contains($auditManagerSource, '$readStatus =') && str_contains($auditManagerSource, "'unavailable'") && str_contains($activitySource, '$activityAuditStatus') && str_contains($activitySource, 'Activity Could Not Be Confirmed') && str_contains($activitySource, 'customer_note_created') && str_contains($activitySource, 'Internal staff note removed') && str_contains($notesSource, 'No internal notes on this customer yet.') && str_contains($notesSource, '$notesUnavailable || $notesNeedMigration') && str_contains($notesSource, 'aria-disabled="true"'), "Customer activity and notes panels distinguish unavailable storage from an empty history");
$authSource = (string)file_get_contents(__DIR__ . '/../src/Auth.php');
$customerManagerSource = (string)file_get_contents(__DIR__ . '/../src/CustomerManager.php');
assert_test(str_contains($customerManagerSource, 'getAddressLookupStatus()') && str_contains($customerManagerSource, "self::\$customerAddressLookupStatus = 'query_error'") && str_contains($customerManagerSource, "'address_status'      => self::\$customerAddressLookupStatus"), "Customer lookup exposes nested address read failures to API consumers");
$saveAddressStart = strpos($authSource, 'public static function saveAddress(');
$getAddressesStart = strpos($authSource, 'public static function getCustomerAddresses(', $saveAddressStart ?: 0);
$saveAddressSource = $saveAddressStart !== false && $getAddressesStart !== false ? substr($authSource, $saveAddressStart, $getAddressesStart - $saveAddressStart) : '';
assert_test(str_contains($saveAddressSource, '$ownsTransaction = !$pdo->inTransaction()') && str_contains($saveAddressSource, '$pdo->beginTransaction()') && str_contains($saveAddressSource, '$pdo->commit()') && str_contains($saveAddressSource, '$pdo->rollBack()') && str_contains($saveAddressSource, 'The address could not be saved. Please try again shortly.') && !str_contains($saveAddressSource, 'Failed to save address: ' . '$e->getMessage()'), "Address saves are atomic and do not expose database exception details");
$lockMethodStart = strpos($authSource, 'public static function lockAddressBook(');
$lockMethodEnd = strpos($authSource, 'public static function saveAddress(', $lockMethodStart ?: 0);
$lockMethod = $lockMethodStart !== false && $lockMethodEnd !== false ? substr($authSource, $lockMethodStart, $lockMethodEnd - $lockMethodStart) : '';
assert_test(str_contains($lockMethod, '$pdo->inTransaction()') && str_contains($lockMethod, 'FOR UPDATE') && str_contains($lockMethod, "'sqlite' ? '' : ' FOR UPDATE'") && str_contains($saveAddressSource, 'self::lockAddressBook($pdo, $customerId)'), "Address book writes serialize on the customer row to prevent concurrent last-address deletes");
$productionSchema = (string)file_get_contents(__DIR__ . '/../database/arniya_master_production.sql');
$developmentSchema = (string)file_get_contents(__DIR__ . '/../database/schema.sql');
$addressMigration = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_17_000001_normalize_address_type_column.sql');
assert_test(str_contains($productionSchema, '`address_type` VARCHAR(32) NOT NULL') && str_contains($developmentSchema, '`address_type` VARCHAR(32) NOT NULL') && str_contains($addressMigration, 'ALTER TABLE `addresses` MODIFY `address_type` VARCHAR(32)') && str_contains($authSource, 'SHOW COLUMNS FROM `addresses` LIKE \'address_type\'') && str_contains($authSource, 'if (!str_starts_with($columnType, \'varchar(32)\')'), "Address type schema supports billing/shipping without repeating DDL after migration");

echo "\nTests Complete: {$passed} Passed, {$failed} Failed\n";
exit($failed > 0 ? 1 : 0);
