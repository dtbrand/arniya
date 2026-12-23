<?php
/**
 * test_unit_coupons_and_discounts.php
 * Automated Unit Test Suite for Section 26 (Coupons, Discounts, Channel Isolation & Redemptions)
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/DiscountEngine.php';

use DTBrand\Database;
use DTBrand\DiscountEngine;

$passed = 0;
$failed = 0;

function assertCondition(bool $cond, string $msg): void {
    global $passed, $failed;
    if ($cond) {
        echo "  [PASS] {$msg}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$msg}\n";
        $failed++;
    }
}

echo "=== DT BRAND'S SECTION 26: COUPONS & DISCOUNTS UNIT TESTS ===\n";

// 1. Setup SQLite in-memory database with Section 26 schema
$sqlite = new \PDO('sqlite::memory:');
$sqlite->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

$sqlite->exec("
CREATE TABLE coupons (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    title TEXT DEFAULT '',
    discount_type TEXT NOT NULL,
    discount_value REAL NOT NULL,
    min_order_value REAL DEFAULT 0,
    min_order_amount REAL DEFAULT 0,
    max_discount REAL DEFAULT 0,
    usage_limit INTEGER DEFAULT 1000,
    used_count INTEGER DEFAULT 0,
    times_used INTEGER DEFAULT 0,
    per_user_limit INTEGER DEFAULT 0,
    channel TEXT DEFAULT 'all',
    status TEXT DEFAULT 'active',
    starts_at TEXT DEFAULT NULL,
    expires_at TEXT DEFAULT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE coupon_usages (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    coupon_id INTEGER NULL,
    coupon_code TEXT NOT NULL,
    order_id INTEGER NULL,
    order_number TEXT NULL,
    customer_id INTEGER NULL,
    customer_phone TEXT NULL,
    customer_name TEXT NULL,
    order_subtotal REAL DEFAULT 0,
    discount_amount REAL DEFAULT 0,
    channel TEXT DEFAULT 'customer',
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE coupon_audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    coupon_id INTEGER NULL,
    coupon_code TEXT NOT NULL,
    action TEXT NOT NULL,
    actor TEXT DEFAULT 'Admin',
    ip_address TEXT NULL,
    details TEXT NULL,
    created_at TEXT DEFAULT CURRENT_TIMESTAMP
);
");

// Seed test coupons
$now = date('Y-m-d H:i:s');
$yesterday = date('Y-m-d H:i:s', strtotime('-1 day'));
$tomorrow = date('Y-m-d H:i:s', strtotime('+1 day'));
$lastMonth = date('Y-m-d H:i:s', strtotime('-30 days'));
$nextMonth = date('Y-m-d H:i:s', strtotime('+30 days'));

$sqlite->exec("
INSERT INTO coupons (code, title, discount_type, discount_value, min_order_value, max_discount, usage_limit, used_count, channel, status, starts_at, expires_at)
VALUES 
('UNIVERSAL10', 'Universal 10%', 'percentage', 10, 1000, 500, 100, 5, 'all', 'active', '{$yesterday}', '{$nextMonth}'),
('WHOLESALE500', 'Wholesale Depot Flat', 'flat', 500, 10000, 500, 50, 10, 'wholesaler', 'active', '{$yesterday}', '{$nextMonth}'),
('FIXED500', 'Legacy Fixed Coupon', 'fixed', 500, 1000, 0, 100, 0, 'all', 'active', '{$yesterday}', '{$nextMonth}'),
('RESELLER15', 'Reseller VIP Tier', 'percentage', 15, 2000, 1000, 50, 5, 'reseller', 'active', '{$yesterday}', '{$nextMonth}'),
('EXHAUSTED', 'Usage Limit Reached', 'percentage', 20, 500, 0, 10, 10, 'all', 'active', '{$yesterday}', '{$nextMonth}'),
('FUTURECOUPON', 'Upcoming Festival', 'percentage', 30, 500, 0, 100, 0, 'all', 'active', '{$tomorrow}', '{$nextMonth}'),
('PASTEXPIRED', 'Old Expired Promo', 'percentage', 25, 500, 0, 100, 20, 'all', 'active', '{$lastMonth}', '{$yesterday}');
UPDATE coupons SET per_user_limit = 1 WHERE code = 'UNIVERSAL10';
");

Database::setPdo($sqlite, false);
$sqlite->exec("INSERT INTO coupon_usages (coupon_code, customer_phone, channel) VALUES ('UNIVERSAL10', '+1 98765 43210', 'customer')");

// Test 1: Normal Universal Coupon
$res1 = DiscountEngine::applyCoupon('UNIVERSAL10', 3000.0, null, 'customer');
assertCondition($res1['valid'] === true, "Universal coupon valid for customer role");
assertCondition($res1['discount'] == 300.0, "10% of 3000 = 300 discount");

// Test 2: Percentage Max Cap Enforcement
$res2 = DiscountEngine::applyCoupon('UNIVERSAL10', 10000.0, null, 'customer');
assertCondition($res2['valid'] === true, "Coupon valid for 10000 cart");
assertCondition($res2['discount'] == 500.0, "Discount capped at max_discount 500 (10% of 10000 is 1000, capped to 500)");

// Test 3: Below Minimum Order Spend
$res3 = DiscountEngine::applyCoupon('UNIVERSAL10', 800.0, null, 'customer');
assertCondition($res3['valid'] === false, "Order below minimum (800 < 1000) rejected");
assertCondition(strpos(strtolower($res3['message']), 'minimum order') !== false, "Rejection message explains minimum spend requirement");

// Test 4: Channel / Role Isolation
// Reseller trying to use Wholesale coupon
$res4 = DiscountEngine::applyCoupon('WHOLESALE500', 15000.0, null, 'reseller');
assertCondition($res4['valid'] === false, "Wholesale coupon rejected for Reseller role");
assertCondition(strpos(strtolower($res4['message']), 'wholesaler') !== false, "Error message states coupon is reserved for Wholesaler partners");

// Wholesaler using Wholesale coupon
$res5 = DiscountEngine::applyCoupon('WHOLESALE500', 15000.0, null, 'wholesale');
assertCondition($res5['valid'] === true, "Wholesaler-only coupon accepts the canonical wholesale checkout role");
assertCondition($res5['discount'] == 500.0, "Flat 500 discount applied");

// Flat and fixed are both accepted as stored values during schema migration.
$resFixed = DiscountEngine::applyCoupon('FIXED500', 2000.0, null, 'customer');
assertCondition($resFixed['valid'] === true && $resFixed['discount'] == 500.0, "Legacy fixed coupon remains valid and calculates as a flat discount");

$mainSchema = file_get_contents(__DIR__ . '/../database/schema.sql') ?: '';
$couponMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_17_000001_fix_coupons_missing_columns.sql') ?: '';
$couponCreateMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000002_create_coupon_usages_and_audit.sql') ?: '';
$couponLimitMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_19_000007_set_coupon_per_user_default_unlimited.sql') ?: '';
assertCondition((bool)preg_match("/discount_type`\\s+ENUM\\('percentage',\\s*'flat',\\s*'fixed'\\)/", $mainSchema), "Baseline schema reference accepts percentage, flat, and fixed coupon types");
assertCondition(str_contains($mainSchema, '`min_order_value` DECIMAL(10,2)') && str_contains($mainSchema, '`min_order_amount` DECIMAL(10,2)'), "Baseline schema reference contains both minimum-order aliases used by the API and discount engine");
assertCondition(str_contains($mainSchema, '`channel` VARCHAR(50) NOT NULL DEFAULT \'all\''), "Baseline schema reference allows the supported coupon channel names");
assertCondition(str_contains($couponMigration, "ENUM('percentage', 'flat', 'fixed')"), "Upgrade migration expands the coupon enum without dropping legacy fixed values");
assertCondition(str_contains($couponMigration, 'INSERT IGNORE INTO `coupons`') && !str_contains($couponMigration, 'ON DUPLICATE KEY UPDATE'), "Coupon defaults are inserted only when missing and do not overwrite admin-edited rows");
assertCondition(str_contains($couponCreateMigration, '`per_user_limit` INT DEFAULT 0'), "Fresh coupon schemas use the documented zero-means-unlimited per-customer default");
assertCondition(str_contains($couponLimitMigration, 'ALTER COLUMN `per_user_limit` SET DEFAULT 0') && !str_contains($couponLimitMigration, 'UPDATE `coupons`'), "Upgrade migration changes only the per-customer default and preserves existing coupon limits");
assertCondition(str_contains($couponMigration, 'WHEN `min_order_amount` IS NULL OR `min_order_amount` = 0.00') && !str_contains($couponMigration, 'GREATEST(`used_count`'), "Coupon metadata backfill preserves configured minimums and never fabricates usage counters");
$pricingAdmin = file_get_contents(__DIR__ . '/../admin/pricing/discounts.php') ?: '';
assertCondition(!str_contains($pricingAdmin, "fetch('/api/coupons.php'") && substr_count($pricingAdmin, "window.dtAdminFetch('/api/coupons.php'") === 2, "Pricing coupon create and status actions use the CSRF-aware admin fetch helper");
$couponApi = file_get_contents(__DIR__ . '/../api/coupons.php') ?: '';
assertCondition(str_contains($couponApi, "in_array(\$action, ['create', 'update', 'delete', 'extend'], true)") && str_contains($couponApi, 'Coupon changes are unavailable while the database is offline.'), "Offline coupon writes return an unavailable error instead of false success");
assertCondition(str_contains($couponApi, 'dt_api_get_active_customer($currentUser)') && str_contains($couponApi, "\$customerId = (int)\$activeCustomer['id']") && str_contains($couponApi, "\$channel = 'customer'"), "Public coupon previews derive signed-in role and identity from a live account; guests default to customer channel");
assertCondition(str_contains($couponApi, "\$_POST['per_user_limit']") && str_contains($couponApi, "? (int)\$_POST['per_user_limit'] : 0") && str_contains($couponApi, '`per_user_limit` = ?') && str_contains($couponApi, '`discount_type` = ?') && str_contains($couponApi, 'dt_coupon_write_audit'), "Coupon create defaults per-customer redemption to unlimited, edits persist the full rule set, and mutations require durable audit records");
assertCondition(str_contains($couponApi, "'error' => 'coupon_storage_unavailable'") && strpos($couponApi, "if (\$action === 'validate')") < strpos($couponApi, "\$mock = [") && !str_contains($couponApi, 'DiscountEngine::applyCoupon($code, $subtotal, $mock, $channel)'), "Offline/demo coupon fixtures cannot authorize storefront discounts");
$couponStudio = file_get_contents(__DIR__ . '/../admin/marketing/coupons.php') ?: '';
$expiredStudio = file_get_contents(__DIR__ . '/../admin/marketing/expired.php') ?: '';
$usageStudio = file_get_contents(__DIR__ . '/../admin/marketing/usage.php') ?: '';
$auditStudio = file_get_contents(__DIR__ . '/../admin/marketing/audit.php') ?: '';
$marketingStudio = file_get_contents(__DIR__ . '/../admin/marketing/index.php') ?: '';
$discountRulesStudio = file_get_contents(__DIR__ . '/../admin/marketing/discount-rules.php') ?: '';
$discountEngineSource = file_get_contents(__DIR__ . '/../src/DiscountEngine.php') ?: '';
$cartManagerSource = file_get_contents(__DIR__ . '/../src/CartManager.php') ?: '';
$orderManagerSource = file_get_contents(__DIR__ . '/../src/OrderManager.php') ?: '';
assertCondition(str_contains($couponStudio, 'if (Database::isDemoMode())') && str_contains($expiredStudio, 'if (Database::isDemoMode())'), "Coupon admin examples require explicit demo mode and outage counts are unavailable");
assertCondition(str_contains($couponStudio, 'use DTBrand\\AdminSecurityManager;') && substr_count($couponStudio, 'AdminSecurityManager::checkCurrentPermission') === 3, "Coupon Studio imports the namespaced permission manager before checking admin actions");
assertCondition(str_contains($couponStudio, 'newCouponPerUserLimit') && str_contains($couponStudio, 'function submitCouponEdit') && str_contains($couponStudio, 'openEditCouponModal') && str_contains($couponStudio, "'inactive' : 'active'"), "Coupon Studio exposes per-customer limits, full edit controls, and a real inactive state");
assertCondition(str_contains($couponStudio, "checkCurrentPermission('coupons', 'create')") && str_contains($couponStudio, "checkCurrentPermission('coupons', 'edit')") && str_contains($couponStudio, "checkCurrentPermission('coupons', 'delete')") && str_contains($expiredStudio, "checkCurrentPermission('coupons', 'edit')"), "Coupon admin controls match the API's create, edit, and delete permission grants");
assertCondition(str_contains($expiredStudio, 'Quota exhausted') && str_contains($expiredStudio, "'action', needsExtension ? 'extend' : 'update'") && str_contains($expiredStudio, 'Deactivated by an administrator'), "Expired coupon view distinguishes inactive, expired, and exhausted vouchers and reactivates without needless quota changes");
$pricingCouponStudio = file_get_contents(__DIR__ . '/../admin/pricing/discounts.php') ?: '';
assertCondition(str_contains($pricingCouponStudio, 'cpPerUserLimit') && str_contains($pricingCouponStudio, "'per_user_limit'") && str_contains($pricingCouponStudio, "? 'inactive' : 'active'"), "Pricing coupon form persists per-customer limits and deactivation does not mark a coupon expired");
assertCondition(str_contains($usageStudio, 'Coupon usage export is unavailable until live ledger data can be read.') && str_contains($usageStudio, 'if (Database::isDemoMode())') && str_contains($usageStudio, 'Coupon redemption records are unavailable'), "Coupon usage examples require explicit demo mode and outage data cannot be exported or shown as empty");
assertCondition(str_contains($auditStudio, 'if (Database::isDemoMode())') && str_contains($auditStudio, 'Demo audit events are shown;') && str_contains($auditStudio, 'Coupon audit records are unavailable'), "Coupon audit examples require explicit demo mode and database outages are reported");
assertCondition(str_contains($marketingStudio, 'if (Database::isDemoMode())') && str_contains($marketingStudio, 'Delivery tracking is not connected') && str_contains($marketingStudio, 'Campaign attribution is not connected'), "Marketing hub separates demo coupon data from unavailable delivery and ROI metrics");
assertCondition(str_contains($marketingStudio, "\$c['used_count'] ?? \$c['times_used'] ?? 0") && str_contains($marketingStudio, "\$cp['used_count'] ?? \$cp['times_used'] ?? 0"), "Marketing coupon redemption counts read either persisted usage counter alias");
assertCondition(str_contains($discountRulesStudio, 'Read-only checkout rules') && str_contains($discountRulesStudio, 'Quantity-based volume discounts are not connected') && !str_contains($discountRulesStudio, 'Active Enforcement') && !str_contains($discountRulesStudio, 'Configure automated cart-level volume discounts'), "Discount rules page describes read-only implemented behavior without claiming unimplemented volume tiers");
assertCondition(str_contains($discountRulesStudio, 'Wholesale Single-Piece MCQ Requirement') && str_contains($discountRulesStudio, 'Full-Set Access Control') && str_contains($discountRulesStudio, 'Saved Coupon Discounts'), "Discount rules page documents MCQ, full-set eligibility, and saved coupon enforcement");
assertCondition(!str_contains($cartManagerSource, 'PricingCalculator::calculateTieredVolumeDiscount(') && !str_contains($orderManagerSource, 'PricingCalculator::calculateTieredVolumeDiscount('), "Cart and order paths do not apply the standalone quantity-tier calculator as an automatic checkout discount");
assertCondition(str_contains($discountEngineSource, 'Database::isDemoMode()') && !str_contains($discountEngineSource, 'Database::isMockMode() && empty($availableCoupons)'), "Built-in coupon examples require explicit demo state rather than a database outage");
$liveOnlyCoupon = DiscountEngine::applyCoupon('FESTIVE25', 3000.0, null, 'customer');
assertCondition($liveOnlyCoupon['valid'] === false, "Hardcoded demo coupon is not accepted when the live coupon table has no matching row");

// Test 5: Exhausted Quota (used_count >= usage_limit)
$res6 = DiscountEngine::applyCoupon('EXHAUSTED', 2000.0, null, 'customer');
assertCondition($res6['valid'] === false, "Exhausted coupon rejected");
assertCondition(strpos(strtolower($res6['message']), 'limit') !== false, "Rejection message states limit reached");

// Test 6: Scheduled Future Coupon (starts_at > now)
$res7 = DiscountEngine::applyCoupon('FUTURECOUPON', 2000.0, null, 'customer');
assertCondition($res7['valid'] === false, "Future coupon rejected before start date");
assertCondition(strpos(strtolower($res7['message']), 'future promotion') !== false || strpos(strtolower($res7['message']), 'not yet active') !== false, "Message explains future activation");

// Test 7: Expired Coupon (expires_at < now)
$res8 = DiscountEngine::applyCoupon('PASTEXPIRED', 2000.0, null, 'customer');
assertCondition($res8['valid'] === false, "Past expired coupon rejected");

// Test 8: Case & Whitespace Normalization
$res9 = DiscountEngine::applyCoupon('  universal10  ', 2000.0, null, 'customer');
assertCondition($res9['valid'] === true, "Lowercase code with leading/trailing spaces normalized and accepted");
assertCondition($res9['discount'] == 200.0, "Correct discount of 200 calculated");
$suffixCollisionCoupon = DiscountEngine::applyCoupon('UNIVERSAL10', 2000.0, null, 'customer', '+91 98765 43210');
assertCondition($suffixCollisionCoupon['valid'] === true, "Foreign phone usage with a shared suffix does not consume an Indian customer's per-user coupon limit");

// Test 9: Real Redemption Recording & Audit Logging
$recorded = DiscountEngine::recordRedemption(
    'UNIVERSAL10',
    101,
    'DT-ORD-99901',
    42,
    '9876543210',
    'Anjali Sharma',
    200.0,
    2000.0,
    'customer'
);
assertCondition($recorded === true, "recordRedemption executed successfully");

// Verify usage count incremented
$usedCheck = (int)$sqlite->query("SELECT used_count FROM coupons WHERE code = 'UNIVERSAL10'")->fetchColumn();
assertCondition($usedCheck === 6, "used_count incremented from 5 to 6 in coupons table");

// Verify coupon_usages row
$usageRow = $sqlite->query("SELECT * FROM coupon_usages WHERE coupon_code = 'UNIVERSAL10' AND order_number = 'DT-ORD-99901'")->fetch(\PDO::FETCH_ASSOC);
assertCondition(!empty($usageRow), "Row inserted in coupon_usages ledger");
assertCondition((float)$usageRow['discount_amount'] == 200.0, "Discount amount matches 200.00 in ledger");
assertCondition($usageRow['customer_phone'] === '9876543210', "Customer phone recorded in ledger");
$sqlite->exec("CREATE TRIGGER reject_coupon_usage BEFORE INSERT ON coupon_usages BEGIN SELECT RAISE(ABORT, 'test usage ledger failure'); END");
$failedRedemption = DiscountEngine::recordRedemption('UNIVERSAL10', 991, 'DT-ORD-FAIL-LEDGER', 43, '9825012346', 'Test Customer', 200.0, 2000.0, 'customer');
$afterFailedRedemptionCount = (int)$sqlite->query("SELECT used_count FROM coupons WHERE code = 'UNIVERSAL10'")->fetchColumn();
$sqlite->exec('DROP TRIGGER reject_coupon_usage');
assertCondition($failedRedemption === false && $afterFailedRedemptionCount === 6, "Coupon counter rolls back when usage history insert fails");
$orderManagerSource = file_get_contents(__DIR__ . '/../src/OrderManager.php') ?: '';
assertCondition(str_contains($orderManagerSource, '$couponRecorded = DiscountEngine::recordRedemption(') && str_contains($orderManagerSource, 'if (!$couponRecorded) {'), "Order creation aborts if coupon usage cannot be persisted");
$usedIndianPhoneCoupon = DiscountEngine::applyCoupon('UNIVERSAL10', 2000.0, null, 'customer', '+91 98765 43210');
assertCondition($usedIndianPhoneCoupon['valid'] === false && strpos(strtolower($usedIndianPhoneCoupon['message']), 'already used') !== false, "Canonical Indian phone usage enforces the per-user coupon limit across supported formats");

// Verify audit log
$auditCount = (int)$sqlite->query("SELECT COUNT(*) FROM coupon_audit_logs WHERE coupon_code = 'UNIVERSAL10'")->fetchColumn();
assertCondition($auditCount >= 1, "Audit log row inserted in coupon_audit_logs");

// Test 10: getActiveCoupons filters
$activeCoupons = DiscountEngine::getActiveCoupons(10, 'all');
$activeCodes = array_column($activeCoupons, 'code');
assertCondition(in_array('UNIVERSAL10', $activeCodes, true), "UNIVERSAL10 present in active coupons list");
assertCondition(!in_array('EXHAUSTED', $activeCodes, true), "Quota-exhausted coupon is hidden from active coupon lists");
$wholesaleActiveCodes = array_column(DiscountEngine::getActiveCoupons(10, 'wholesale'), 'code');
assertCondition(in_array('WHOLESALE500', $wholesaleActiveCodes, true), "Wholesaler channel aliases normalize consistently in active coupon lists");
assertCondition(!in_array('PASTEXPIRED', $activeCodes, true), "PASTEXPIRED filtered out from active coupons list");
assertCondition(!in_array('FUTURECOUPON', $activeCodes, true), "FUTURECOUPON filtered out from active coupons list");

$sqlite->exec('DROP TABLE coupons');
$couponLookupFailure = DiscountEngine::applyCoupon('FESTIVE25', 3000.0, null, 'customer');
assertCondition($couponLookupFailure['valid'] === false && strpos(strtolower($couponLookupFailure['message']), 'unavailable') !== false, "Coupon lookup database failure reports service unavailable without applying demo discounts");

Database::setPdo($sqlite, true);
$mockCoupon = DiscountEngine::applyCoupon('FESTIVE25', 2500.0, [[
    'id' => 99, 'code' => 'FESTIVE25', 'title' => 'Mock Coupon', 'discount_type' => 'percentage',
    'discount_value' => 25, 'min_order_value' => 1000, 'max_discount' => 1000, 'status' => 'active'
]], 'customer');
assertCondition($mockCoupon['valid'] === true && $mockCoupon['discount'] === 625.0, "Explicit mock coupon data remains usable in offline mode");

Database::setPdo(null, false);
$mockModeProperty = new \ReflectionProperty(Database::class, 'isMockMode');
$mockModeProperty->setValue(null, true);
assertCondition(Database::isMockMode() && !Database::isDemoMode(), "A failed database connection can be in legacy mock mode without being an explicit demo");
$outageCoupon = DiscountEngine::applyCoupon('FESTIVE25', 2500.0, null, 'customer');
assertCondition($outageCoupon['valid'] === false && strpos(strtolower($outageCoupon['message']), 'unavailable') !== false, "Coupon service refuses demo fallback discounts during a database outage");

// Cleanup
Database::setPdo(null, true);

echo "\n=======================================================\n";
echo "Section 26 Test Summary: {$passed} Passed, {$failed} Failed\n";
echo "=======================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
