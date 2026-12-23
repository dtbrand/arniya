<?php
ob_start();
/**
 * test_admin_suite_comprehensive.php — Autonomous End-to-End Test Suite for Admin Console
 * DT Brand's & Jai Hanuman Tex
 */

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REQUEST_URI'] = '/admin';

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/CustomerManager.php';
require_once __DIR__ . '/../src/OrderManager.php';
require_once __DIR__ . '/../src/ReviewManager.php';
require_once __DIR__ . '/../src/DiscountEngine.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/_sqlite_compat.php';

use DTBrand\Database;
use DTBrand\ProductCatalog;
use DTBrand\CustomerManager;
use DTBrand\OrderManager;
use DTBrand\ReviewManager;
use DTBrand\DiscountEngine;
use DTBrand\Auth;

$passed = 0;
$failed = 0;
$errors = [];

function assertTest($name, $condition, $failMsg = '') {
    global $passed, $failed, $errors;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$name}\n";
    } else {
        $failed++;
        $errors[] = "{$name}: {$failMsg}";
        echo "  [FAIL] {$name} - {$failMsg}\n";
    }
}

echo "================================================================================\n";
echo "1. ADMIN SIDEBAR NAVIGATION & ROUTE RESOLUTION TEST\n";
echo "================================================================================\n";

$sidebarFile = __DIR__ . '/../admin/includes/adminsidebar.php';
assertTest("Sidebar file exists", file_exists($sidebarFile), "adminsidebar.php missing");

$sidebarContent = file_get_contents($sidebarFile);
preg_match_all('/href=["\']([^"\']+)["\']/', $sidebarContent, $matches);
$hrefs = array_unique($matches[1] ?? []);

$testedLinks = 0;
$brokenLinks = [];

foreach ($hrefs as $h) {
    $hClean = trim($h);
    if (!$hClean || strpos($hClean, '#') === 0 || strpos($hClean, 'javascript:') === 0) continue;
    
    $cleanPath = explode('?', $hClean)[0];
    if (strpos($cleanPath, '/admin/') === 0) {
        $rel = 'admin/' . substr($cleanPath, 7);
    } elseif (strpos($cleanPath, 'admin/') === 0) {
        $rel = $cleanPath;
    } elseif (strpos($cleanPath, '/') === 0) {
        $rel = ltrim($cleanPath, '/');
    } else {
        $rel = 'admin/' . $cleanPath;
    }

    $fullPath = __DIR__ . '/../' . $rel;
    $exists = false;
    if (is_file($fullPath)) {
        $exists = true;
    } elseif (is_dir($fullPath) && is_file($fullPath . '/index.php')) {
        $exists = true;
    } elseif (is_file($fullPath . '.php')) {
        $exists = true;
    } elseif (is_file($fullPath . '/index.php')) {
        $exists = true;
    }

    if ($exists) {
        $testedLinks++;
    } else {
        $brokenLinks[] = "{$hClean} -> {$rel}";
    }
}

assertTest("All extracted sidebar links resolve to physical files ({$testedLinks} valid)", count($brokenLinks) === 0, implode(", ", $brokenLinks));

// Verify specific required submenus exist in sidebar
assertTest("WhatsApp CRM has Live Concierge & Chat submenu", strpos($sidebarContent, 'Live Concierge &amp; Chat') !== false || strpos($sidebarContent, 'Live Concierge & Chat') !== false);
assertTest("WhatsApp CRM has Broadcast Studio submenu", strpos($sidebarContent, 'Broadcast Studio') !== false);
assertTest("WhatsApp CRM has Lead Pipeline submenu", strpos($sidebarContent, 'Lead Pipeline') !== false);
assertTest("WhatsApp CRM has Message Templates submenu", strpos($sidebarContent, 'Message Templates') !== false);

assertTest("Store Settings has General Profile submenu", strpos($sidebarContent, 'Store Profile &amp; General') !== false || strpos($sidebarContent, 'Store Profile & General') !== false);
assertTest("Store Settings has Company Profile submenu", strpos($sidebarContent, 'Company &amp; Legal Profile') !== false || strpos($sidebarContent, 'Company & Legal Profile') !== false);
assertTest("Store Settings has Payment Gateways submenu", strpos($sidebarContent, 'Payment Gateways Setup') !== false);
assertTest("Store Settings has Shipping Setup submenu", strpos($sidebarContent, 'Shipping Logistics Setup') !== false || strpos($sidebarContent, 'Shipping &amp; Logistics Setup') !== false || strpos($sidebarContent, 'Shipping & Logistics Setup') !== false);

assertTest("Reports has a recorded order tax summary submenu", strpos($sidebarContent, 'Recorded Order Tax Summary') !== false);
assertTest("Users has Audit & Activity Logs submenu", strpos($sidebarContent, 'Audit &amp; Activity Logs') !== false || strpos($sidebarContent, 'Audit & Activity Logs') !== false);
assertTest("CMS Pages has Homepage CMS submenu", strpos($sidebarContent, 'Homepage CMS') !== false);

echo "\n================================================================================\n";
echo "2. CORE BUSINESS ENGINE & DATA MANAGERS TEST\n";
echo "================================================================================\n";

// In local CLI test environment where remote Hostinger MySQL 3306 is not bound locally,
// establish an in-memory SQLite test fixture for full CRUD and business logic verification.
$activePdo = Database::getConnection();
if ($activePdo === null || Database::isMockMode()) {
    $sqlite = dt_test_sqlite_pdo();
    $sqlite->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    $sqlite->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
    dt_test_sqlite_create_function($sqlite, 'NOW', static function() { return date('Y-m-d H:i:s'); });

    $sqlite->exec("
        CREATE TABLE IF NOT EXISTS categories (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            slug TEXT,
            description TEXT,
            image TEXT,
            banner_image TEXT,
            display_order INTEGER DEFAULT 0,
            status TEXT DEFAULT 'active'
        );
        CREATE TABLE IF NOT EXISTS products (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT,
            sku TEXT,
            category TEXT,
            category_id INTEGER DEFAULT 1,
            category_name TEXT DEFAULT 'Paithani',
            sub_category TEXT,
            mrp REAL,
            price REAL,
            retail_price REAL,
            wholesale_price REAL,
            reseller_price REAL,
            customer_price REAL,
            stock_qty INTEGER DEFAULT 100,
            status TEXT DEFAULT 'in_stock',
            primary_image TEXT,
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS product_variants (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER,
            sku TEXT,
            color_name TEXT,
            size_name TEXT,
            stock_qty INTEGER DEFAULT 50,
            price REAL,
            retail_price REAL,
            wholesale_price REAL,
            reseller_price REAL,
            selling_type TEXT DEFAULT 'single_piece',
            image TEXT
        );
        CREATE TABLE IF NOT EXISTS product_media (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER,
            image_url TEXT,
            is_primary INTEGER DEFAULT 0,
            sort_order INTEGER DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS customers (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            business_name TEXT,
            phone TEXT UNIQUE,
            email TEXT,
            password TEXT,
            password_hash TEXT,
            type TEXT DEFAULT 'customer',
            requested_trade_type TEXT DEFAULT NULL,
            tier TEXT,
            city TEXT,
            state TEXT,
            gstin TEXT,
            gst_verified INTEGER DEFAULT 0,
            pan TEXT,
            kyc_status TEXT DEFAULT 'unverified',
            credit_limit REAL DEFAULT 0,
            outstanding_balance REAL DEFAULT 0,
            total_orders INTEGER DEFAULT 0,
            lifetime_spend REAL DEFAULT 0,
            commission_rate REAL DEFAULT 0,
            status TEXT DEFAULT 'active',
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS addresses (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER,
            recipient_name TEXT,
            phone TEXT,
            address_line1 TEXT,
            address_line2 TEXT,
            city TEXT,
            state TEXT,
            pincode TEXT,
            address_type TEXT,
            is_default INTEGER DEFAULT 1,
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_number TEXT UNIQUE,
            customer_id INTEGER,
            customer_name TEXT,
            customer_phone TEXT,
            customer_email TEXT,
            channel TEXT DEFAULT 'retail',
            shipping_address TEXT,
            subtotal REAL DEFAULT 0,
            discount REAL DEFAULT 0,
            gst_rate REAL DEFAULT 5,
            gst_amount REAL DEFAULT 0,
            shipping_fee REAL DEFAULT 0,
            total_amount REAL,
            payment_method TEXT,
            payment_status TEXT,
            fulfillment_status TEXT,
            courier_name TEXT,
            tracking_number TEXT,
            notes TEXT,
            idempotency_key TEXT UNIQUE,
            stock_decremented INTEGER DEFAULT 0,
            created_at TEXT,
            updated_at TEXT
        );
        CREATE TABLE IF NOT EXISTS order_returns (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER,
            return_number TEXT
        );
        CREATE TABLE IF NOT EXISTS wallets (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_id INTEGER,
            balance REAL DEFAULT 0,
            pending_payout REAL DEFAULT 0,
            lifetime_earned REAL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS wallet_transactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            wallet_id INTEGER,
            customer_id INTEGER,
            amount REAL DEFAULT 0
        );
        CREATE TABLE IF NOT EXISTS order_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER,
            product_id INTEGER,
            variant_id INTEGER DEFAULT 0,
            product_title TEXT,
            sku TEXT,
            selling_type TEXT DEFAULT 'single_piece',
            variant_color TEXT,
            variant_size TEXT,
            quantity INTEGER,
            unit_price REAL,
            subtotal REAL,
            total_price REAL
        );
        CREATE TABLE IF NOT EXISTS order_status_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER,
            status TEXT,
            notes TEXT,
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS payment_transactions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER,
            order_number TEXT,
            transaction_id TEXT,
            amount REAL,
            status TEXT,
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS inventory_ledger (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER NOT NULL,
            variant_id INTEGER NULL,
            sku TEXT NULL,
            movement_type TEXT NOT NULL,
            previous_qty INTEGER NOT NULL DEFAULT 0,
            adjustment_qty INTEGER NOT NULL DEFAULT 0,
            new_qty INTEGER NOT NULL DEFAULT 0,
            reason TEXT NULL,
            reference_id TEXT NULL,
            operator TEXT NULL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS reviews (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            product_id INTEGER,
            customer_id INTEGER DEFAULT 1,
            customer_name TEXT,
            rating REAL,
            review_title TEXT,
            review_text TEXT,
            store_reply TEXT,
            status TEXT DEFAULT 'approved',
            verified_buyer INTEGER DEFAULT 1,
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS review_audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            review_id INTEGER,
            action TEXT,
            moderator_name TEXT,
            reason TEXT,
            previous_status TEXT,
            new_status TEXT,
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS coupons (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            code TEXT UNIQUE,
            title TEXT,
            description TEXT,
            discount_type TEXT,
            discount_value REAL,
            max_discount REAL,
            min_order_value REAL,
            starts_at TEXT,
            expires_at TEXT,
            total_usage_limit INTEGER,
            used_count INTEGER DEFAULT 0,
            times_used INTEGER DEFAULT 0,
            channel TEXT DEFAULT 'all',
            status TEXT DEFAULT 'active',
            created_at TEXT
        );
        CREATE TABLE IF NOT EXISTS settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            key_name TEXT UNIQUE,
            value TEXT,
            updated_at TEXT
        );
    ");

    $sqlite->exec("
        INSERT INTO categories (name, slug, status)
        VALUES ('Paithani', 'paithani', 'active'), ('Kanjivaram', 'kanjivaram', 'active'), ('Banarasi', 'banarasi', 'active');

        INSERT INTO products (title, sku, category, category_id, category_name, mrp, price, retail_price, wholesale_price, reseller_price, customer_price, stock_qty, status, primary_image, created_at)
        VALUES ('Virasat Paithani Silk Saree', 'PAITHANI-001', 'Paithani', 1, 'Paithani', 4999.00, 2499.00, 2499.00, 1850.00, 2100.00, 2499.00, 50, 'in_stock', '/assets/images/paithani-1.jpg', datetime('now'));
        
        INSERT INTO product_variants (product_id, sku, color_name, size_name, stock_qty, price, retail_price, wholesale_price, reseller_price, selling_type)
        VALUES (1, 'PAITHANI-001-RED', 'Royal Red', 'Free Size', 50, 2499.00, 2499.00, 1850.00, 2100.00, 'single_piece');

        INSERT INTO customers (name, phone, email, password_hash, type, tier, city, state, status, created_at)
        VALUES ('Rajesh Wholesalers', '+91 98250 12345', 'rajesh@example.com', 'test_hash', 'wholesale', 'Diamond Elite', 'Surat', 'Gujarat', 'active', datetime('now'));

        INSERT INTO orders (order_number, customer_id, customer_name, customer_phone, total_amount, payment_method, payment_status, fulfillment_status, created_at)
        VALUES ('DTB-000101', 1, 'Rajesh Wholesalers', '+91 98250 12345', 18500.00, 'Direct UPI', 'paid', 'processing', datetime('now'));

        INSERT INTO order_items (order_id, product_id, product_title, sku, quantity, unit_price, subtotal)
        VALUES (1, 1, 'Virasat Paithani Silk Saree', 'PAITHANI-001-RED', 10, 1850.00, 18500.00);

        INSERT INTO reviews (product_id, customer_name, rating, review_title, review_text, status, verified_buyer, created_at)
        VALUES (1, 'Pooja Sharma', 5.0, 'Luxury Weave', 'Outstanding authentic weave! Pure luxury.', 'approved', 1, datetime('now'));

        INSERT INTO coupons (code, title, discount_type, discount_value, min_order_value, status, created_at)
        VALUES ('FESTIVE500', 'Festive Offer ₹500 OFF', 'flat', 500.00, 2999.00, 'active', datetime('now'));

        INSERT INTO coupons (code, title, discount_type, discount_value, min_order_value, max_discount, status, created_at)
        VALUES ('FESTIVE25', 'Test Festive 25% Coupon', 'percentage', 25.00, 1999.00, 1500.00, 'active', datetime('now'));
    ");

    Database::setPdo($sqlite, false);
    ProductCatalog::invalidateCache();
}

$products = ProductCatalog::getAll(true);
assertTest("ProductCatalog::getAll returns products", is_array($products) && count($products) > 0, "Count: " . count($products));

$categories = ProductCatalog::getCategories();
assertTest("ProductCatalog::getCategories returns categories", is_array($categories) && count($categories) > 0, "Count: " . count($categories));

$customers = CustomerManager::getAll();
assertTest("CustomerManager::getAll returns customers", is_array($customers) && count($customers) > 0, "Count: " . count($customers));

$orders = OrderManager::getAll();
assertTest("OrderManager::getAll returns orders", is_array($orders) && count($orders) > 0, "Count: " . count($orders));

$reviews = ReviewManager::getReviews(['limit' => 10]);
assertTest("ReviewManager::getReviews returns reviews", is_array($reviews) && count($reviews) > 0, "Count: " . count($reviews));

$reviewStats = ReviewManager::getReviewStats();
assertTest("ReviewManager::getReviewStats returns valid stats", isset($reviewStats['total']) && isset($reviewStats['avg_rating']));
$savedReviewFixture = $sqlite->query('SELECT product_id, customer_name, rating, review_title, review_text, status, verified_buyer, created_at FROM reviews LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$sqlite->exec('DELETE FROM reviews');
$emptySavedReviews = ReviewManager::getReviews();
$emptySavedReviewStats = ReviewManager::getReviewStats();
$emptyReviewSource = ReviewManager::getDataStatus();
assertTest("ReviewManager does not substitute demo testimonials for a valid empty database", $emptySavedReviews === [] && ($emptyReviewSource['reviews'] ?? '') === 'database');
assertTest("ReviewManager reports zero saved-review metrics for a valid empty database", ($emptySavedReviewStats['total'] ?? -1) === 0 && ($emptySavedReviewStats['avg_rating'] ?? -1) === 0.0 && ($emptyReviewSource['stats'] ?? '') === 'database');
if (is_array($savedReviewFixture)) {
    $restoreReview = $sqlite->prepare('INSERT INTO reviews (product_id, customer_name, rating, review_title, review_text, status, verified_buyer, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $restoreReview->execute(array_values($savedReviewFixture));
}

$discounts = DiscountEngine::getAllCoupons();
assertTest("DiscountEngine::getAllCoupons returns coupon definitions", is_array($discounts) && count($discounts) > 0);

echo "\n================================================================================\n";
echo "3. CUSTOMER CRUD & DELETE LOGIC TEST\n";
echo "================================================================================\n";

// Test CustomerManager create and delete cycle
$testCustomerData = [
    'name' => 'Agent Autonomous Test Customer',
    'phone' => '+91 98980 00099',
    'email' => 'agent.test.' . time() . '@jaihanumantex.in',
    'type' => 'retail',
    'city' => 'Surat',
    'state' => 'Gujarat',
    'status' => 'active'
];

$createRes = CustomerManager::create($testCustomerData);
assertTest("CustomerManager::create succeeds", isset($createRes['success']) && $createRes['success'] === true, json_encode($createRes));

$newCustId = (int)($createRes['id'] ?? 0);
if ($newCustId > 0) {
    $found = CustomerManager::get($newCustId);
    assertTest("CustomerManager::get finds newly created customer", $found !== null && $found['name'] === $testCustomerData['name']);

    $statusUpdateOk = CustomerManager::updateStatus($newCustId, 'suspended');
    assertTest("CustomerManager::updateStatus suspends customer", $statusUpdateOk === true);

    $deleteOk = CustomerManager::delete($newCustId);
    assertTest("CustomerManager::delete permanently removes customer", $deleteOk === true);
} else {
    assertTest("Customer creation returned valid ID", false, "ID was " . $newCustId);
}

echo "\n================================================================================\n";
echo "4. SETTINGS ENGINE & KEY_NAME DATABASE ALIGNMENT TEST\n";
echo "================================================================================\n";

$settingsFile = __DIR__ . '/../admin/settings/index.php';
$settingsContent = file_get_contents($settingsFile);
assertTest("admin/settings/index.php uses key_name", strpos($settingsContent, 'key_name') !== false);
assertTest("admin/settings/index.php does not reference non-existent column group_name", strpos($settingsContent, "'general', NOW()") === false);

echo "\n================================================================================\n";
echo "5. ORDER CRUD, STATUS & BULK OPERATIONS TEST\n";
echo "================================================================================\n";

// 1. Create a test order
$testOrderData = [
    'idempotency_key' => 'admin-suite-' . bin2hex(random_bytes(8)),
    'customer_name' => 'Agent Test Wholesale Partner',
    'customer_phone' => '+91 91704 63528',
    'customer_email' => 'agent.order.' . time() . '@jaihanumantex.in',
    'channel' => 'retail',
    'shipping_address' => 'Shop 42, Textile Market, Ring Road, Surat, Gujarat - 395002',
    'payment_method' => 'direct_upi',
    'payment_status' => 'pending',
    'fulfillment_status' => 'processing',
    'items' => [
        [
            'product_id' => 1,
            'variant_id' => 1,
            'quantity' => 2
        ]
    ]
];

$orderRes = OrderManager::createOrder($testOrderData);
assertTest("OrderManager::createOrder succeeds", isset($orderRes['success']) && $orderRes['success'] === true, json_encode($orderRes));

$testOrderId = (int)($orderRes['id'] ?? 0);
$testOrderNumber = (string)($orderRes['order_number'] ?? '');

$sameRetry = OrderManager::createOrder($testOrderData);
assertTest(
    "OrderManager reuses the matching durable idempotency request",
    !empty($sameRetry['success']) && (int)($sameRetry['id'] ?? 0) === $testOrderId
);

$changedRetryData = $testOrderData;
$changedRetryData['items'][0]['quantity'] = 1;
$changedRetry = OrderManager::createOrder($changedRetryData);
assertTest(
    "OrderManager rejects reuse of an idempotency key for a changed cart",
    empty($changedRetry['success']) && !empty($changedRetry['idempotency_conflict'])
);

$changedExplicitRetryData = $testOrderData;
unset($changedExplicitRetryData['idempotency_key']);
$changedExplicitRetryData['order_number'] = $testOrderNumber;
$changedExplicitRetryData['items'][0]['quantity'] = 3;
$changedExplicitRetry = OrderManager::createOrder($changedExplicitRetryData);
assertTest(
    "OrderManager rejects explicit order-number reuse for a changed checkout payload",
    empty($changedExplicitRetry['success']) && !empty($changedExplicitRetry['idempotency_conflict'])
);

if ($testOrderId > 0) {
    // 2. Details lookup
    $details = OrderManager::getOrderDetails($testOrderId);
    assertTest("OrderManager::getOrderDetails fetches full order details", $details !== null && ($details['order_number'] ?? '') === $testOrderNumber);

    // 3. Update Status
    $statusOk = OrderManager::updateStatus($testOrderId, 'shipped', 'AWB-TEST-9901', 'Delhivery Express');
    assertTest("OrderManager::updateStatus updates tracking and fulfillment", $statusOk === true);

    // 4. Bulk Update Status
    $bulkUpdRes = OrderManager::bulkUpdateStatus([$testOrderId], 'delivered');
    assertTest("OrderManager::bulkUpdateStatus updates order to delivered", isset($bulkUpdRes['success']) && $bulkUpdRes['success'] === true && ($bulkUpdRes['updated_count'] ?? 0) >= 1);
    $backwardFulfillmentRejected = OrderManager::updateStatus($testOrderId, 'processing') === false;
    $statusAfterBackwardAttempt = OrderManager::getOrderDetails($testOrderId)['fulfillment_status'] ?? '';
    assertTest(
        "Fulfillment status cannot move backward from delivered to processing",
        $backwardFulfillmentRejected && $statusAfterBackwardAttempt === 'delivered'
    );
    $unverifiedRefundRejected = OrderManager::updateStatus($testOrderId, 'refunded') === false;
    $statusAfterUnverifiedRefund = OrderManager::getOrderDetails($testOrderId)['fulfillment_status'] ?? '';
    assertTest(
        "Generic order status mutation cannot mark an order refunded without a verified refund flow",
        $unverifiedRefundRejected && $statusAfterUnverifiedRefund === 'delivered'
    );
    $returnInitiatedAccepted = OrderManager::updateStatus($testOrderId, 'return_initiated');
    $returnInitiatedStatus = OrderManager::getOrderDetails($testOrderId)['fulfillment_status'] ?? '';
    assertTest("Return Initiated status offered by the admin UI is accepted by the backend", $returnInitiatedAccepted && $returnInitiatedStatus === 'return_initiated');
    OrderManager::updateStatus($testOrderId, 'delivered');

    $cancelTestData = $testOrderData;
    $cancelTestData['idempotency_key'] = 'cancel-stock-' . bin2hex(random_bytes(6));
    $cancelTestData['customer_phone'] = '+91 91704 63529';
    $cancelTestData['customer_email'] = 'agent.cancel.' . time() . '@jaihanumantex.in';
    $cancelTestData['items'] = [[
        'product_id' => 1,
        'variant_id' => 1,
        'color' => 'Royal Red',
        'size' => 'Free Size',
        'quantity' => 1
    ]];
    $cancelOrder = OrderManager::createOrder($cancelTestData);
    $cancelOrderId = (int)($cancelOrder['id'] ?? 0);
    $orderTestDb = Database::getConnection();
    $productStockBeforeCancel = (int)$orderTestDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
    $variantStockBeforeCancel = (int)$orderTestDb->query('SELECT stock_qty FROM product_variants WHERE id = 1')->fetchColumn();
    $cancelled = $cancelOrderId > 0 && OrderManager::updateStatus($cancelOrderId, 'cancelled');
    $productStockAfterCancel = (int)$orderTestDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
    $variantStockAfterCancel = (int)$orderTestDb->query('SELECT stock_qty FROM product_variants WHERE id = 1')->fetchColumn();
    assertTest(
        "Cancelling an unpaid order restores product and variant stock",
        $cancelled && $productStockAfterCancel === $productStockBeforeCancel + 1 && $variantStockAfterCancel === $variantStockBeforeCancel + 1
    );
    OrderManager::updateStatus($cancelOrderId, 'cancelled');
    $productStockAfterRepeatedCancel = (int)$orderTestDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
    $variantStockAfterRepeatedCancel = (int)$orderTestDb->query('SELECT stock_qty FROM product_variants WHERE id = 1')->fetchColumn();
    assertTest(
        "Repeated cancellation does not restore the same stock twice",
        $productStockAfterRepeatedCancel === $productStockAfterCancel && $variantStockAfterRepeatedCancel === $variantStockAfterCancel
    );
    $cancelledOrderReopened = OrderManager::updateStatus($cancelOrderId, 'processing');
    $statusAfterReopenAttempt = OrderManager::getOrderDetails($cancelOrderId)['fulfillment_status'] ?? '';
    assertTest(
        "A late status callback cannot reopen a cancelled order",
        !$cancelledOrderReopened && $statusAfterReopenAttempt === 'cancelled'
    );
    $bulkMixedStatus = OrderManager::bulkUpdateStatus([$testOrderId, $cancelOrderId], 'return_initiated');
    assertTest(
        "Bulk status reports successful and blocked order IDs separately",
        ($bulkMixedStatus['success'] ?? false) === true
            && ($bulkMixedStatus['partial'] ?? false) === true
            && ($bulkMixedStatus['updated_ids'] ?? []) === [(string)$testOrderId]
            && ($bulkMixedStatus['failed_ids'] ?? []) === [(string)$cancelOrderId]
            && ($bulkMixedStatus['failed_count'] ?? 0) === 1
    );
    OrderManager::updateStatus($testOrderId, 'delivered');
    OrderManager::deleteOrder($cancelOrderId);

    $capturedCancelData = $cancelTestData;
    $capturedCancelData['idempotency_key'] = 'captured-cancel-' . bin2hex(random_bytes(6));
    $capturedCancelData['customer_phone'] = '+91 91704 63530';
    $capturedCancelData['customer_email'] = 'agent.captured.cancel.' . time() . '@jaihanumantex.in';
    $capturedCancelOrder = OrderManager::createOrder($capturedCancelData);
    $capturedCancelId = (int)($capturedCancelOrder['id'] ?? 0);
    $capturedOrderDetails = $capturedCancelId > 0 ? OrderManager::getOrderDetails($capturedCancelId) : null;
    if ($capturedOrderDetails) {
        $orderTestDb->prepare("INSERT INTO payment_transactions (order_id, order_number, transaction_id, amount, status, created_at) VALUES (?, ?, ?, ?, 'captured', datetime('now'))")
            ->execute([$capturedCancelId, $capturedOrderDetails['order_number'], 'capture-before-order-reconcile-' . $capturedCancelId, (float)$capturedOrderDetails['total_amount']]);
    }
    $productStockBeforeCapturedCancel = (int)$orderTestDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
    $capturedCancelApplied = $capturedCancelId > 0 && OrderManager::updateStatus($capturedCancelId, 'cancelled');
    $productStockAfterCapturedCancel = (int)$orderTestDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
    $capturedStatus = $capturedCancelId > 0 ? (OrderManager::getOrderDetails($capturedCancelId)['fulfillment_status'] ?? '') : '';
    assertTest(
        "Cancellation is blocked while a captured gateway payment awaits reconciliation",
        !$capturedCancelApplied && $capturedStatus !== 'cancelled'
            && $productStockAfterCapturedCancel === $productStockBeforeCapturedCancel,
        'status=' . (string)$capturedStatus . ', cancelled=' . (int)$capturedCancelApplied
            . ', stock=' . $productStockBeforeCapturedCancel . '->' . $productStockAfterCapturedCancel
    );
    assertTest(
        "An order with a payment ledger record cannot be deleted before reconciliation",
        $capturedCancelId > 0 && OrderManager::deleteOrder($capturedCancelId) === false
    );
    $orderTestDb->prepare('DELETE FROM payment_transactions WHERE order_id = ?')->execute([$capturedCancelId]);
    if ($capturedCancelId > 0) OrderManager::updateStatus($capturedCancelId, 'cancelled');
    if ($capturedCancelId > 0) OrderManager::deleteOrder($capturedCancelId);

    // Exercise the cancellable pre-shipment paid-order path. Delivered orders
    // are intentionally blocked from cancellation by the fulfillment rules.
    $orderTestDb->prepare("UPDATE orders SET payment_status = 'paid', fulfillment_status = 'processing' WHERE id = ?")->execute([$testOrderId]);
    assertTest(
        "OrderManager refuses to permanently delete a paid order",
        OrderManager::deleteOrder($testOrderId) === false
    );
    $protectedBulkDelete = OrderManager::bulkDeleteOrders([$testOrderId, 'MISSING-ORDER-REGRESSION']);
    assertTest(
        "Bulk delete reports protected and missing orders as failures",
        ($protectedBulkDelete['success'] ?? true) === false
            && ($protectedBulkDelete['deleted_count'] ?? -1) === 0
            && ($protectedBulkDelete['failed_count'] ?? 0) === 2
            && ($protectedBulkDelete['failed_ids'] ?? []) === [(string)$testOrderId, 'MISSING-ORDER-REGRESSION']
    );
    assertTest("OrderManager does not report a nonexistent order as deleted", OrderManager::deleteOrder('MISSING-ORDER-REGRESSION') === false);
    $paidCancelStockBefore = (int)$orderTestDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
    $paidCancelApplied = OrderManager::updateStatus($testOrderId, 'cancelled');
    $paidCancelDetails = OrderManager::getOrderDetails($testOrderId);
    $paidCancelStockAfter = (int)$orderTestDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
    assertTest(
        "Paid order cancellation records refund follow-up and does not restock inventory",
        $paidCancelApplied
            && ($paidCancelDetails['fulfillment_status'] ?? '') === 'cancelled'
            && strpos((string)($paidCancelDetails['notes'] ?? ''), '[paid_order_cancel_refund_required]') !== false
            && $paidCancelStockAfter === $paidCancelStockBefore
    );
    $orderTestDb->prepare("UPDATE orders SET payment_status = 'pending', fulfillment_status = 'processing', notes = REPLACE(notes, '[paid_order_cancel_refund_required]', '') WHERE id = ?")
        ->execute([$testOrderId]);

    // 5. Delete Order
    OrderManager::updateStatus($testOrderId, 'cancelled');
    $deleteOrderOk = OrderManager::deleteOrder($testOrderId);
    assertTest("OrderManager::deleteOrder permanently removes order", $deleteOrderOk === true);

    // 6. Verify it is gone
    $checkDeleted = OrderManager::getOrderDetails($testOrderId);
    assertTest("Deleted order no longer found in database", $checkDeleted === null);
} else {
    assertTest("Order creation returned valid ID", false, "ID was " . $testOrderId);
}

// ============================================================================
// 6. B2B PRICING CALCULATOR & COUPON ENGINE VALIDATION TEST
// ============================================================================
echo "\n================================================================================\n";
echo "6. B2B PRICING CALCULATOR & COUPON ENGINE VALIDATION TEST\n";
echo "================================================================================\n";

require_once __DIR__ . '/../src/PricingCalculator.php';
use DTBrand\PricingCalculator;

// 1. Coupon validation for FESTIVE25
$couponRes = DiscountEngine::validateCoupon('FESTIVE25', 2500.00);
assertTest("DiscountEngine::validateCoupon validates FESTIVE25", isset($couponRes['valid']) && $couponRes['valid'] === true, json_encode($couponRes));
assertTest("FESTIVE25 applies 25% discount (₹625.00 on ₹2500.00)", (float)($couponRes['discount'] ?? 0) === 625.0);

// 2. Pricing calculation with GST and discount
$calcRes = PricingCalculator::calculateOrderTotal(2500.00, (float)($couponRes['discount'] ?? 0), 100.00, 5.0);
assertTest("PricingCalculator computes taxable amount correctly (₹1875.00)", (float)($calcRes['taxable'] ?? 0) === 1875.0);
assertTest("PricingCalculator computes 5% GST correctly (₹93.75)", (float)($calcRes['gst_amount'] ?? 0) === 93.75);
assertTest("PricingCalculator computes grand total correctly (₹2068.75)", (float)($calcRes['grand_total'] ?? 0) === 2068.75);
assertTest("PricingCalculator outputs real SVG Rupee symbol in formatted total", strpos($calcRes['formatted_grand_total'] ?? '', '<svg') !== false);

// 3. Wholesale tier pricing
$wsTierPrice = PricingCalculator::calculateWholesalePrice(1000.00, 15.0);
assertTest("PricingCalculator calculates wholesale tier price (15% off ₹1000 = ₹850)", $wsTierPrice === 850.0);

// ============================================================================
// 7. REVIEW MODERATION & INSPECTION ENGINE VALIDATION TEST
// ============================================================================
echo "\n================================================================================\n";
echo "7. REVIEW MODERATION & INSPECTION ENGINE VALIDATION TEST\n";
echo "================================================================================\n";

$revStats = ReviewManager::getReviewStats();
assertTest("ReviewManager::getReviewStats returns total count", isset($revStats['total_reviews']) && is_numeric($revStats['total_reviews']));
assertTest("ReviewManager::getReviewStats returns average rating", isset($revStats['average_rating']) && is_numeric($revStats['average_rating']));

$approvedReviews = ReviewManager::getReviews(['status' => 'approved', 'limit' => 10]);
assertTest("ReviewManager::getReviews retrieves approved reviews list", is_array($approvedReviews));

$auditLogs = ReviewManager::getAuditLogs(10);
assertTest("ReviewManager::getAuditLogs retrieves moderation audit trail", is_array($auditLogs));

// ============================================================================
// 8. CUSTOMER ADDRESS BOOK & MULTI-DESTINATION MANAGEMENT TEST
// ============================================================================
echo "\n================================================================================\n";
echo "8. CUSTOMER ADDRESS BOOK & MULTI-DESTINATION MANAGEMENT TEST\n";
echo "================================================================================\n";

// 1. Resolve valid live customer ID for foreign key compliance
$addrCustId = 101;
try {
    $pdoAddr = \DTBrand\Database::getConnection();
    if ($pdoAddr) {
        $firstCustId = (int)$pdoAddr->query("SELECT id FROM customers ORDER BY id ASC LIMIT 1")->fetchColumn();
        if ($firstCustId > 0) {
            $addrCustId = $firstCustId;
        }
    }
} catch (\Throwable $e) {}

// Save warehouse shipping address
$addrRes1 = Auth::saveAddress($addrCustId, [
    'recipient_name' => 'Surat Central Depot Godown',
    'phone' => '+91 91704 63528',
    'address_line1' => 'Plot 88, GIDC Industrial Estate, Pandesara',
    'address_line2' => 'Behind Central Bank',
    'city' => 'Surat',
    'state' => 'Gujarat',
    'pincode' => '394221',
    'address_type' => 'warehouse',
    'is_default' => 0
]);
assertTest("Auth::saveAddress saves customer warehouse destination", isset($addrRes1['success']) && $addrRes1['success'] === true, json_encode($addrRes1));

// 2. Save official billing address
$addrRes2 = Auth::saveAddress($addrCustId, [
    'recipient_name' => 'Rajesh Wholesalers Corporate HQ',
    'phone' => '+91 98250 12345',
    'address_line1' => 'Shop 104, Millennium Textile Market, Ring Road',
    'address_line2' => 'Tower A, 1st Floor',
    'city' => 'Surat',
    'state' => 'Gujarat',
    'pincode' => '395002',
    'address_type' => 'billing',
    'is_default' => 1
]);
assertTest("Auth::saveAddress saves customer official billing address", isset($addrRes2['success']) && $addrRes2['success'] === true, json_encode($addrRes2));

// 3. Retrieve all saved addresses
$allAddresses = Auth::getCustomerAddresses($addrCustId);
assertTest("Auth::getCustomerAddresses retrieves all saved addresses", is_array($allAddresses) && count($allAddresses) >= 2);
assertTest("First address in list is designated billing address", isset($allAddresses[0]['address_type']) && $allAddresses[0]['address_type'] === 'billing');
assertTest("Billing address has is_default set to 1", !empty($allAddresses[0]['is_default']));

// ============================================================================
// 9. DEVELOPER & API ADMINISTRATION SUITE (SECTION 37) VALIDATION TEST
// ============================================================================
echo "\n================================================================================\n";
echo "9. DEVELOPER & API ADMINISTRATION SUITE (SECTION 37) VALIDATION TEST\n";
echo "================================================================================\n";

require_once __DIR__ . '/../src/DeveloperManager.php';
use DTBrand\DeveloperManager;

$devManager = DeveloperManager::getInstance();

// 1. API Registry Catalog
$registry = $devManager->getApiRegistry();
assertTest("DeveloperManager::getApiRegistry returns non-empty catalog", is_array($registry) && count($registry) >= 10);
assertTest("DeveloperManager::getApiRegistry contains /api/health.php", isset($registry['/api/health.php']));

// 2. Base URL resolution & dynamic cURL snippet
$baseUrl = DeveloperManager::getBaseUrl();
assertTest("DeveloperManager::getBaseUrl returns valid URL format", filter_var($baseUrl, FILTER_VALIDATE_URL) !== false || strpos($baseUrl, 'http') === 0);
$curlSnippet = $devManager->generateCurlSnippet('api/health.php');
assertTest("DeveloperManager::generateCurlSnippet outputs a credential-free public GET command",
    str_starts_with($curlSnippet, 'curl -X GET')
        && !str_contains($curlSnippet, 'Authorization:')
        && $devManager->canGenerateCurlSnippet('api/health.php'));

// 3. API Health & Latency Telemetry
$apiHealth = $devManager->getApiHealth();
assertTest("DeveloperManager::getApiHealth does not claim unmeasured endpoint health", ($apiHealth['status'] ?? '') === 'unavailable' && array_key_exists('health_score', $apiHealth) && $apiHealth['health_score'] === null);
assertTest("DeveloperManager::getApiHealth does not claim unmeasured uptime", array_key_exists('uptime_percent', $apiHealth) && $apiHealth['uptime_percent'] === null && ($apiHealth['uptime_percent_formatted'] ?? '') === 'Unavailable');

// 4. Queue Stats & Job Execution
$queueStats = $devManager->getQueueStats();
assertTest("DeveloperManager::getQueueStats returns stats structure", isset($queueStats['pending']) && isset($queueStats['completed']));
$queueJobs = $devManager->getQueueJobs('all', 10);
assertTest("DeveloperManager::getQueueJobs returns job list", is_array($queueJobs));

// 5. Webhook Events & Dispatch
$webhooks = $devManager->getWebhookEvents();
assertTest("DeveloperManager::getWebhookEvents returns saved event rows, including a valid empty ledger", is_array($webhooks));

// 6. Route Map & Audit
$routes = $devManager->getRouteMap();
assertTest("DeveloperManager::getRouteMap returns comprehensive route table", is_array($routes) && count($routes) >= 20);

// 7. Migrations Status & Normalized Ledger
$migStatus = $devManager->getMigrationStatus();
assertTest("DeveloperManager::getMigrationStatus returns total canonical migrations", isset($migStatus['total_canonical']) && $migStatus['total_canonical'] > 0);
$migrationsList = $devManager->getMigrations();
assertTest("DeveloperManager::getMigrations returns normalized migration list", is_array($migrationsList) && count($migrationsList) > 0);
assertTest("First migration item has valid file, checksum, and status", !empty($migrationsList[0]['file']) && !empty($migrationsList[0]['checksum']) && !empty($migrationsList[0]['status']));

// 8. Diagnostics Engine
$diagnostics = $devManager->getDiagnostics();
assertTest("DeveloperManager::getDiagnostics evaluates system health status", isset($diagnostics['overall_status']) && in_array($diagnostics['overall_status'], ['optimal', 'degraded', 'warning']));

// 9. API Keys Lifecycle
$apiKeys = $devManager->getApiKeys();
assertTest("DeveloperManager::getApiKeys retrieves API key credentials", is_array($apiKeys));
$testKey = $devManager->createApiKey('Test Suite Runner Key', 'read_only', ['catalog:read'], 60, 1);
assertTest("DeveloperManager::createApiKey does not claim unsupported persistence", ($testKey['status'] ?? '') === 'unavailable' && empty($testKey['success']) && ($testKey['plain_token'] ?? null) === null);
if (!empty($testKey['key_record']['id'])) {
    $revokeOk = $devManager->revokeApiKey((int)$testKey['key_record']['id']);
    assertTest("DeveloperManager::revokeApiKey deactivates test key", $revokeOk === true);
}

// ============================================================================
// 10. SYSTEM GOVERNANCE & HIGH-AVAILABILITY SUITE (SECTION 36) VALIDATION TEST
// ============================================================================
echo "\n================================================================================\n";
echo "10. SYSTEM GOVERNANCE & HIGH-AVAILABILITY SUITE (SECTION 36) VALIDATION TEST\n";
echo "================================================================================\n";

require_once __DIR__ . '/../src/SystemManager.php';
use DTBrand\SystemManager;

$sysManager = SystemManager::getInstance();
assertTest("SystemManager::getInstance initializes singleton", $sysManager instanceof SystemManager);

// 1. 8-Pillar Health Checks
$health = $sysManager->runHealthChecks();
assertTest("SystemManager::runHealthChecks returns 8 operational pillars", isset($health['pillars']) && count($health['pillars']) >= 8);
assertTest("SystemManager::runHealthChecks computes overall status", isset($health['overall']) && in_array($health['overall'], ['pass', 'warn', 'fail']));

// 2. Telemetry & Environment
$envInfo = $sysManager->getEnvironmentInfo();
assertTest("SystemManager::getEnvironmentInfo returns PHP runtime details", !empty($envInfo['php_version']) && !empty($envInfo['os']));

// 3. Storage Analysis
$storage = $sysManager->getStorageInfo();
assertTest("SystemManager::getStorageInfo returns disk usage metrics", isset($storage['disk_free_gb']) && isset($storage['directories']));

// 4. Migration Governance
$migrations = $sysManager->getMigrationHistory();
assertTest("SystemManager::getMigrationHistory returns recorded migrations only", is_array($migrations));
assertTest("Migration history does not claim files are applied without a ledger", empty($migrations) || ($migrations[0]['status'] ?? '') === 'applied');

// 5. Cache & OPcache
$cacheStats = $sysManager->getCacheStats();
assertTest("SystemManager::getCacheStats evaluates OPcache telemetry", isset($cacheStats['opcache']['enabled']));
$purgeRes = $sysManager->purgeCache();
assertTest("SystemManager::purgeCache purges OPcache and application cache", !empty($purgeRes['success']));

// 6. Maintenance Mode Status & Toggle
$maintStatus = $sysManager->getMaintenanceStatus();
assertTest("SystemManager::getMaintenanceStatus returns active flag and message", isset($maintStatus['active']) && !empty($maintStatus['message']));

// 7. Database Backups
$backups = $sysManager->getBackupHistory();
assertTest("SystemManager::getBackupHistory retrieves snapshot backups list", is_array($backups));

// 8. Settings Management
$settings = $sysManager->getSettings();
assertTest("SystemManager::getSettings returns maintenance configuration dictionary", is_array($settings) && isset($settings['maintenance']));
$maintenanceSettings = $sysManager->getSettings('maintenance');
assertTest("SystemManager::getSettings('maintenance') returns persisted section shape", is_array($maintenanceSettings) && array_key_exists('maintenance_message', $maintenanceSettings));

// 9. Dangerous Operations Gatekeeper
$_SESSION['admin_user'] = ['id' => 1, 'role' => 'super_admin', 'name' => 'Gautam Sethi'];
$_SESSION['csrf_token'] = 'test_token_2026';
$sqlite->exec('CREATE TABLE IF NOT EXISTS admin_users (id INTEGER PRIMARY KEY, password_hash TEXT NOT NULL)');
$testReauthPassword = 'Local-Test-Reauth-Only-2026!';
$reauthInsert = $sqlite->prepare('INSERT OR REPLACE INTO admin_users (id, password_hash) VALUES (1, ?)');
$reauthInsert->execute([password_hash($testReauthPassword, PASSWORD_DEFAULT)]);
$verifyDangerous = $sysManager->verifyDangerousOperation('maintenance_toggle', $testReauthPassword, 'test_token_2026');
assertTest("SystemManager::verifyDangerousOperation verifies super_admin password", !empty($verifyDangerous['verified']) && !empty($verifyDangerous['allowed']));

// 10. Database Optimization
$optRes = $sysManager->optimizeDatabase();
assertTest("SystemManager::optimizeDatabase defragments platform tables", $optRes === true);

// ============================================================================
// 11. STORE SETTINGS & MULTI-GATEWAY STUDIO (SECTION 34) VALIDATION TEST
// ============================================================================
echo "\n================================================================================\n";
echo "11. STORE SETTINGS & MULTI-GATEWAY STUDIO (SECTION 34) VALIDATION TEST\n";
echo "================================================================================\n";

// 1. Files & Structural Integrity
$settingsFiles = [
    'admin/settings/index.php',
    'admin/settings/general.php',
    'admin/settings/company.php',
    'admin/settings/payment.php',
    'admin/settings/shipping.php',
    'admin/settings/_shared.php',
    'admin/settings/settings.css',
    'admin/settings/settings.js',
    'api/settings.php'
];
foreach ($settingsFiles as $sf) {
    assertTest("Settings file exists: {$sf}", file_exists(__DIR__ . '/../' . $sf));
}

// 2. Pure value helper; protected page loader requires a real admin session.
require_once __DIR__ . '/../admin/settings/value_helpers.php';
$testFallback = dt_set('non_existent_key_for_test', 'Default Value');
assertTest("dt_set helper returns fallback when key absent", $testFallback === 'Default Value');

// 3. Multi-Gateway Payment Configuration
require_once __DIR__ . '/../src/PaymentManager.php';
use DTBrand\PaymentManager;
$gatewayFixtureDb = Database::getConnection();
if ($gatewayFixtureDb instanceof PDO && $gatewayFixtureDb->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    // This suite uses an isolated in-memory database when the configured
    // production database is unavailable. Seed the gateway schema there so
    // the assertions exercise PaymentManager's database path, not its fallback.
    $gatewayFixtureDb->exec("CREATE TABLE IF NOT EXISTS payment_gateways (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        gateway_key TEXT NOT NULL UNIQUE,
        name TEXT NOT NULL,
        description TEXT NULL,
        is_active INTEGER NOT NULL DEFAULT 0,
        is_test_mode INTEGER NOT NULL DEFAULT 1,
        is_recommended INTEGER NOT NULL DEFAULT 0,
        config_json TEXT NULL,
        sort_order INTEGER NOT NULL DEFAULT 0,
        updated_at TEXT NULL
    )");
    $gatewayCount = (int)$gatewayFixtureDb->query('SELECT COUNT(*) FROM payment_gateways')->fetchColumn();
    if ($gatewayCount === 0) {
        $gatewayInsert = $gatewayFixtureDb->prepare('INSERT INTO payment_gateways (gateway_key, name, description, is_active, is_test_mode, is_recommended, config_json, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        $gatewayFixtures = [
            ['direct_upi', 'Direct UPI', 'Fixture UPI gateway', 1, 1, 1, json_encode(['upi_vpa' => '917046363528@okaxis', 'upi_name' => "DT Brand's & Jai Hanuman Tex", 'mcc' => '5691']), 10],
            ['razorpay', 'Razorpay', 'Fixture card gateway', 1, 1, 0, json_encode(['key_id' => 'rzp_test_fixture']), 20],
            ['cashfree', 'Cashfree', 'Fixture online gateway', 1, 1, 0, json_encode(['app_id' => 'cf_fixture']), 30],
            ['cod', 'Cash on Delivery', 'Fixture delivery gateway', 1, 1, 0, json_encode(['handling_fee' => 0, 'min_order' => 299, 'max_order' => 25000]), 40],
            ['whatsapp_pay', 'WhatsApp Pay', 'Fixture WhatsApp gateway', 1, 1, 0, json_encode(['phone' => '917046363528']), 50]
        ];
        foreach ($gatewayFixtures as $gatewayFixture) {
            $gatewayInsert->execute($gatewayFixture);
        }
    }
}
$gateways = PaymentManager::getAllGateways(false);
assertTest("PaymentManager::getAllGateways returns registered gateways", is_array($gateways) && count($gateways) >= 4);
if ($gatewayFixtureDb instanceof PDO && $gatewayFixtureDb->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
    assertTest("PaymentManager reads gateway rows from the SQLite fixture", ($gateways['direct_upi']['name'] ?? '') === 'Direct UPI');
}
assertTest("Direct UPI gateway is registered", isset($gateways['direct_upi']));
assertTest("Razorpay gateway is registered", isset($gateways['razorpay']));
assertTest("Cashfree gateway is registered", isset($gateways['cashfree']));
assertTest("Cash on Delivery gateway is registered", isset($gateways['cod']));
assertTest("WhatsApp Pay gateway is registered", isset($gateways['whatsapp_pay']));

$upiVpa = $gateways['direct_upi']['config']['upi_vpa'] ?? $gateways['direct_upi']['config']['upi_id'] ?? '';
assertTest("Direct UPI configured with official merchant VPA", strpos($upiVpa, '917046363528') !== false);

// 4. Zero Raw Browser Dialog Guarantee
$rawConfirmFound = false;
$rawAlertFound = false;
foreach ($settingsFiles as $sf) {
    if (!str_ends_with($sf, '.php') && !str_ends_with($sf, '.js')) continue;
    $content = file_get_contents(__DIR__ . '/../' . $sf);
    if (preg_match('/(?<![a-zA-Z0-9_])confirm\s*\(/', $content)) {
        $rawConfirmFound = true;
    }
    if (preg_match('/(?<![a-zA-Z0-9_])alert\s*\(/', $content)) {
        $rawAlertFound = true;
    }
}
assertTest("Store Settings suite has zero raw confirm() dialogs", !$rawConfirmFound);
assertTest("Store Settings suite has zero raw alert() dialogs", !$rawAlertFound);

echo "\n================================================================================\n";
echo "12. WHATSAPP CRM SUITE & CLOUD API VERIFICATION\n";
echo "================================================================================\n";

$waFiles = [
    'admin/whatsapp/index.php',
    'admin/whatsapp/broadcast.php',
    'admin/whatsapp/leads.php',
    'admin/whatsapp/templates.php',
    'admin/whatsapp/whatsapp.css',
    'admin/whatsapp/whatsapp.js',
    'api/whatsapp.php',
    'api/whatsapp/audience.php',
    'api/whatsapp/index.php'
];

foreach ($waFiles as $f) {
    assertTest("WhatsApp suite file exists: {$f}", file_exists(__DIR__ . '/../' . $f));
}

// Subprocess runner for testing api/whatsapp.php
function callWaApiSuite(array $params, string $method = 'GET'): array {
    $descriptor = [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]];
    $cmd = 'php ' . escapeshellarg(__DIR__ . '/run_wa_action.php');
    $proc = proc_open($cmd, $descriptor, $pipes);
    if (!is_resource($proc)) return [];
    fwrite($pipes[0], json_encode(['method' => $method, 'params' => $params]));
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return json_decode($out, true) ?: [];
}

$waInfo = callWaApiSuite(['action' => 'get_info']);
assertTest("WhatsApp API get_info returns success", ($waInfo['success'] ?? false) === true);
assertTest("WhatsApp API official number is 917046363528", ($waInfo['whatsapp_number'] ?? '') === '917046363528');

$waBcast = callWaApiSuite(['action' => 'broadcast', 'audience' => 'wholesale', 'message' => 'Festive Silk Alert'], 'POST');
assertTest("WhatsApp API refuses fake broadcast success until provider dispatch is configured", ($waBcast['success'] ?? true) === false && ($waBcast['error'] ?? '') === 'whatsapp_provider_unavailable');

$waPing = callWaApiSuite(['action' => 'test_ping']);
assertTest("WhatsApp API test_ping does not claim an unconfigured gateway is operational", ($waPing['success'] ?? true) === false && ($waPing['error'] ?? '') === 'whatsapp_provider_unavailable');

$waTpls = callWaApiSuite(['action' => 'get_templates']);
assertTest("WhatsApp API get_templates returns saved or mock templates", ($waTpls['success'] ?? false) === true && count($waTpls['templates'] ?? []) >= 3);

$campaignsAdminSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/campaigns.php');
assertTest("Marketing campaign hub does not present fabricated delivery or revenue metrics", !str_contains($campaignsAdminSource, '48,500 Contacts') && !str_contains($campaignsAdminSource, '99.2% WhatsApp Delivery') && !str_contains($campaignsAdminSource, '₹8,40,000') && str_contains($campaignsAdminSource, 'Campaign creation unavailable'));
$waHubSource = (string)file_get_contents(__DIR__ . '/../admin/whatsapp/index.php');
$waLeadSource = (string)file_get_contents(__DIR__ . '/../admin/whatsapp/leads.php');
assertTest("WhatsApp CRM demo contacts cannot open real chat links", str_contains($waHubSource, '$isDemoData || $cPhone ===') && str_contains($waLeadSource, 'if ($isDemoData):'));

// Zero raw dialogs in WhatsApp CRM files
$waRawConfirm = false;
$waRawAlert = false;
foreach ($waFiles as $f) {
    if (!str_ends_with($f, '.php') && !str_ends_with($f, '.js')) continue;
    $c = file_get_contents(__DIR__ . '/../' . $f);
    if (preg_match('/(?<![a-zA-Z0-9_])confirm\s*\(/', $c)) $waRawConfirm = true;
    if (preg_match('/(?<![a-zA-Z0-9_])alert\s*\(/', $c)) $waRawAlert = true;
}
assertTest("WhatsApp CRM suite has zero raw confirm() dialogs", !$waRawConfirm);
assertTest("WhatsApp CRM suite has zero raw alert() dialogs", !$waRawAlert);

// Sidebar Consolidation
$sb = file_get_contents(__DIR__ . '/../admin/includes/adminsidebar.php');
assertTest("Sidebar consolidates Master WhatsApp CRM", strpos($sb, 'id="navItem-whatsapp"') !== false);
assertTest("Sidebar includes Broadcast Studio", strpos($sb, '/admin/whatsapp/broadcast.php') !== false);
assertTest("Sidebar includes Lead Pipeline", strpos($sb, '/admin/whatsapp/leads.php') !== false);
assertTest("Sidebar includes Message Templates & HSM", strpos($sb, '/admin/whatsapp/templates.php') !== false);
assertTest("Sidebar includes Cloud API Gateway", strpos($sb, '/admin/whatsapp/templates.php?tab=gateway') !== false);

echo "\n================================================================================\n";
echo "13. PRODUCTS MASTER CATALOG, UI & BACKEND API VERIFICATION\n";
echo "================================================================================\n";

require_once __DIR__ . '/../src/ProductCatalog.php';

// 1. Files & Structural Integrity
$prodFiles = [
    'admin/products/index.php',
    'admin/products/add.php',
    'admin/products/edit.php',
    'admin/products/view.php',
    'admin/products/products.css',
    'admin/products/products.js',
    'admin/products/categories/index.php',
    'admin/products/subcategories/index.php',
    'admin/products/brands/index.php',
    'admin/products/attributes/index.php',
    'admin/products/reviews/index.php',
    'admin/products/media/index.php',
    'admin/products/best-sellers/index.php',
    'admin/products/new-arrivals/index.php',
    'admin/products/featured/index.php',
    'api/products.php',
    'api/categories.php',
    'api/attributes.php',
    'api/brands.php'
];

foreach ($prodFiles as $pf) {
    assertTest("Product suite file exists: {$pf}", file_exists(__DIR__ . '/../' . $pf));
}

// 2. ProductCatalog Engine Verification
$allProds = \DTBrand\ProductCatalog::getAll(true);
assertTest("ProductCatalog::getAll returns non-empty catalog", is_array($allProds) && count($allProds) >= 1);

$firstProd = $allProds[0] ?? [];
$firstId = (int)($firstProd['id'] ?? 1);
$fetchedProd = \DTBrand\ProductCatalog::getById($firstId);
assertTest("ProductCatalog::getById retrieves product record", is_array($fetchedProd) && (int)($fetchedProd['id'] ?? 0) === $firstId);
assertTest("Product has SKU and pricing fields", !empty($fetchedProd['sku']) && isset($fetchedProd['price']));

// 3. Role Pricing Matrix & Price Resolution
$custPrice = \DTBrand\ProductCatalog::resolvePrice($fetchedProd, 'customer');
$retailPrice = \DTBrand\ProductCatalog::resolvePrice($fetchedProd, 'retailer');
$resellPrice = \DTBrand\ProductCatalog::resolvePrice($fetchedProd, 'reseller');
$wholesPrice = \DTBrand\ProductCatalog::resolvePrice($fetchedProd, 'wholesale');

assertTest("resolvePrice resolves valid numeric prices for all roles", $custPrice > 0 && $retailPrice > 0 && $resellPrice > 0 && $wholesPrice > 0);
assertTest("Wholesale price is <= customer retail price", $wholesPrice <= $custPrice);

$displayPriceInfo = \DTBrand\ProductCatalog::getPriceDisplay($fetchedProd, 'customer');
assertTest("getPriceDisplay returns array with effective_price", is_array($displayPriceInfo) && isset($displayPriceInfo['effective_price']));
assertTest("getPriceDisplay effective_price matches resolvePrice", (float)$displayPriceInfo['effective_price'] === (float)$custPrice);

// 4. Role-Price Masking (Zero Role-Price Leakage Guarantee)
$sampleProduct = [
    'id' => 999,
    'name' => 'Sample Pure Silk Saree',
    'retail_price' => 2500,
    'reseller_price' => 1800,
    'wholesale_price' => 1400,
    'price' => 2500,
    'cost_price' => 1100,
    'margin_amount' => 1400
];

$maskedCustomer = $sampleProduct;
\DTBrand\ProductCatalog::maskRolePrices($maskedCustomer, 'customer', false);
assertTest("maskRolePrices hides wholesale price from customer", !isset($maskedCustomer['wholesale_price']));
assertTest("maskRolePrices hides cost_price from customer", !isset($maskedCustomer['cost_price']));
assertTest("maskRolePrices preserves retail customer price for customer", !empty($maskedCustomer['price']) || !empty($maskedCustomer['effective_price']));

$adminCopy = $sampleProduct;
\DTBrand\ProductCatalog::maskRolePrices($adminCopy, 'admin', true);
assertTest("maskRolePrices preserves wholesale_price for admin", isset($adminCopy['wholesale_price']));
assertTest("maskRolePrices preserves cost_price for admin", isset($adminCopy['cost_price']));

// 5. Zero Raw Browser Dialog Guarantee across entire admin/products/
$prodDir = __DIR__ . '/../admin/products';
$rdi = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($prodDir));
$prodRawConfirm = false;
$prodRawAlert = false;
foreach ($rdi as $file) {
    if (!$file->isFile()) continue;
    $ext = pathinfo($file->getFilename(), PATHINFO_EXTENSION);
    if (!in_array($ext, ['php', 'js'])) continue;
    $content = file_get_contents($file->getPathname());
    // Strip multi-line comments and single-line comments before checking
    $stripped = preg_replace('!/\*.*?\*/!s', '', $content);
    $stripped = preg_replace('!//.*!', '', $stripped);
    if (preg_match('/(?<![a-zA-Z0-9_])confirm\s*\(/', $stripped)) {
        $prodRawConfirm = true;
    }
    if (preg_match('/(?<![a-zA-Z0-9_])alert\s*\(/', $stripped)) {
        $prodRawAlert = true;
    }
}
assertTest("admin/products suite has zero raw confirm() dialogs", !$prodRawConfirm);
assertTest("admin/products suite has zero raw alert() dialogs", !$prodRawAlert);

// 6. Unified WhatsApp Single-Menu Consolidation Guarantee
$sidebarContent = file_get_contents(__DIR__ . '/../admin/includes/adminsidebar.php');
// Ensure no active nav link points to old duplicate notifications/whatsapp.php
$duplicateWaInSidebar = preg_match('/<a\s+href="[^"]*notifications\/whatsapp\.php"/', $sidebarContent);
assertTest("adminsidebar.php contains ZERO duplicate notification WhatsApp links", !$duplicateWaInSidebar);

$headerContent = file_get_contents(__DIR__ . '/../admin/includes/adminheader.php');
assertTest("adminheader.php live WhatsApp pill routes to unified /admin/whatsapp/", strpos($headerContent, 'href="/admin/whatsapp/"') !== false);
assertTest("adminheader.php broadcast button routes to /admin/whatsapp/broadcast.php", strpos($headerContent, '/admin/whatsapp/broadcast.php') !== false);

$notifWaContent = file_get_contents(__DIR__ . '/../admin/notifications/whatsapp.php');
assertTest("admin/notifications/whatsapp.php consolidates via 301 redirect to /admin/whatsapp/templates.php", strpos($notifWaContent, 'Location: /admin/whatsapp/templates.php') !== false);

// 7. Subprocess API Verification for api/products.php
function callProductApiSuite(array $params, string $method = 'GET', bool $isAdmin = false): array {
    $descriptor = [0 => ["pipe", "r"], 1 => ["pipe", "w"], 2 => ["pipe", "w"]];
    $cmd = 'php ' . escapeshellarg(__DIR__ . '/run_product_action.php');
    $proc = proc_open($cmd, $descriptor, $pipes);
    if (!is_resource($proc)) return [];
    fwrite($pipes[0], json_encode(['method' => $method, 'params' => $params, 'is_admin' => $isAdmin]));
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    return json_decode($out, true) ?: [];
}

$prodApiList = callProductApiSuite(['limit' => 5], 'GET');
assertTest("api/products.php GET list returns products payload", is_array($prodApiList) && (count($prodApiList) > 0 || !empty($prodApiList['products'])));

$prodApiGet = callProductApiSuite(['id' => 1], 'GET');
assertTest("api/products.php GET single product retrieves valid item", is_array($prodApiGet) && ((int)($prodApiGet['id'] ?? ($prodApiGet['product']['id'] ?? 0)) === 1));

$refundPageContent = file_get_contents(__DIR__ . '/../admin/orders/refunds.php');
assertTest(
    "Refund queue includes only settled/partial refunds and explicitly flagged refund follow-ups",
    strpos($refundPageContent, "o.payment_status IN ('refunded', 'partially_refunded')") !== false
        && strpos($refundPageContent, '[paid_order_cancel_refund_required]') !== false
        && strpos($refundPageContent, '[late_payment_after_cancel_refund_required]') !== false
        && strpos($refundPageContent, "OR o.fulfillment_status = 'cancelled'") === false
);
assertTest("Refund queue labels unresolved paid cancellations as Refund Follow-up Required", strpos($refundPageContent, "'Refund Follow-up Required'") !== false);

echo "\n================================================================================\n";
echo "SUMMARY: {$passed} PASSED, {$failed} FAILED\n";
echo "================================================================================\n";

if ($failed > 0) {
    echo "Failed tests detail:\n";
    foreach ($errors as $e) {
        echo "  - {$e}\n";
    }
    exit(1);
} else {
    echo "ALL TESTS PASSED SUCCESSFULLY! (100% SUITE PASS)\n";
    exit(0);
}


