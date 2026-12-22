<?php
/**
 * test_unit_reports_admin.php — Comprehensive Unit Test Suite for Reports & Analytics Admin (Section 33)
 * DT Brand's & Jai Hanuman Tex — Master Wholesale Architecture
 */

use DTBrand\ReportManager;
use DTBrand\AdminInput;

require_once __DIR__ . '/../src/ReportManager.php';
require_once __DIR__ . '/../src/AdminInput.php';
require_once __DIR__ . '/../admin/reports/report-filters.php';
\DTBrand\Database::setPdo(null, true);
putenv('APP_ENV=testing');
putenv('DT_ENABLE_DEMO_REPORTS=true');

$passed = 0;
$failed = 0;
$testNum = 0;

function assertTest($condition, $message) {
    global $passed, $failed, $testNum;
    $testNum++;
    if ($condition) {
        $passed++;
        echo "  [PASS] #$testNum: $message\n";
    } else {
        $failed++;
        echo "  [FAIL] #$testNum: $message\n";
    }
}

echo "========================================================================\n";
echo "  REPORTS & ANALYTICS ADMIN (SECTION 33) UNIT TESTS\n";
echo "========================================================================\n\n";

// --- 1. Export Permission & Security ---
echo "--- Group 1: Export Permission & Security ---\n";
assertTest(ReportManager::checkExportPermission() === true, "CLI environment automatically grants export permission for test harnesses");
assertTest(ReportManager::sanitizeCsvValue("  =1+1") === "'  =1+1", "Whitespace-prefixed spreadsheet formulas are escaped");
assertTest(ReportManager::sanitizeCsvValue("\t@SUM(A1:A2)") === "'\t@SUM(A1:A2)", "Control-character-prefixed spreadsheet formulas are escaped");
assertTest(ReportManager::sanitizeCsvValue('Regular report label') === 'Regular report label', "Safe report text remains unchanged");

$_SESSION['admin_logged_in'] = true;
assertTest(ReportManager::checkExportPermission() === true, "Session with admin_logged_in=true is authorized");
unset($_SESSION['admin_logged_in']);

// --- 2. CSV Injection Sanitization ---
echo "\n--- Group 2: CSV Injection Sanitization ---\n";
assertTest(ReportManager::sanitizeCsvValue("=cmd|' /C calc'!A0") === "'=cmd|' /C calc'!A0", "Formula starting with '=' is safely escaped with leading quote");
assertTest(ReportManager::sanitizeCsvValue("+12345") === "'+12345", "Formula starting with '+' is safely escaped");
assertTest(ReportManager::sanitizeCsvValue("-SUM(A1:A10)") === "'-SUM(A1:A10)", "Formula starting with '-' is safely escaped");
assertTest(ReportManager::sanitizeCsvValue("@HYPERLINK('bad.com')") === "'@HYPERLINK('bad.com')", "Formula starting with '@' is safely escaped");
assertTest(ReportManager::sanitizeCsvValue("Pure Silk Saree") === "Pure Silk Saree", "Normal text is preserved unmodified");
assertTest(ReportManager::sanitizeCsvValue(4500) === "4500", "Numeric values are converted safely to string");

// --- 3. Date Range Parsing ---
echo "\n--- Group 3: Date Range Parsing ---\n";
[$sAll, $eAll] = ReportManager::parseDateRange('all');
assertTest(strpos($sAll, '2020-01-01') === 0, "Range 'all' starts at 2020-01-01");

[$sToday, $eToday] = ReportManager::parseDateRange('today');
$expectedToday = (new \DateTime('now', new \DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
assertTest($expectedToday === substr($sToday, 0, 10), "Range 'today' starts at today's date ($expectedToday)");

[$s7d, $e7d] = ReportManager::parseDateRange('7d');
assertTest(strtotime($s7d) < strtotime($e7d), "Range '7d' start date is before end date");
$rangeDateSpan = static function (string $start, string $end): int {
    $startDate = new \DateTimeImmutable(substr($start, 0, 10));
    $endDate = new \DateTimeImmutable(substr($end, 0, 10));
    return (int)$startDate->diff($endDate)->days + 1;
};
[$s30d, $e30d] = ReportManager::parseDateRange('30d');
assertTest($rangeDateSpan($s7d, $e7d) === 7 && $rangeDateSpan($s30d, $e30d) === 30,
    "Last 7 Days and Last 30 Days include exactly 7 and 30 calendar dates");

[$sMtd, $eMtd] = ReportManager::parseDateRange('mtd');
assertTest(date('Y-m-01') === substr($sMtd, 0, 10), "Range 'mtd' starts on first day of month");
$validReportFilter = dt_reports_normalize_filter('today', ['all', 'today', '7d'], 'all');
$arrayReportFilter = dt_reports_normalize_filter(['today'], ['all', 'today', '7d'], 'all');
$unknownReportFilter = dt_reports_normalize_filter('tomorrow', ['all', 'today', '7d'], 'all');
assertTest($validReportFilter === ['value' => 'today', 'invalid' => false]
    && $arrayReportFilter === ['value' => 'all', 'invalid' => true]
    && $unknownReportFilter === ['value' => 'all', 'invalid' => true],
    'Report page filters accept allowlisted scalar values and safely reject arrays or unknown values');

// --- 4. Summary KPIs ---
echo "\n--- Group 4: Summary KPIs ---\n";
$kpis = ReportManager::getSummaryKpis('all');
assertTest(is_array($kpis), "Summary KPIs returns array");
assertTest(isset($kpis['gross_revenue']) && $kpis['gross_revenue'] > 0, "Gross revenue is positive");
assertTest(isset($kpis['total_orders']) && $kpis['total_orders'] > 0, "Total orders count is positive");
assertTest(isset($kpis['aov']) && $kpis['aov'] > 0, "Average Order Value (AOV) is positive");
assertTest(isset($kpis['gross_profit']) && $kpis['gross_profit'] > 0, "Gross profit is calculated");
assertTest(isset($kpis['net_profit']) && $kpis['net_profit'] > 0, "Net profit is calculated");
assertTest(isset($kpis['total_customers']) && $kpis['total_customers'] > 0, "Total customers count is present");
assertTest(isset($kpis['total_products']) && $kpis['total_products'] > 0, "Total products count is present");
assertTest(isset($kpis['return_rate']) && $kpis['return_rate'] >= 0, "Return rate % is calculated");
assertTest(($kpis['data_status'] ?? '') === 'demo', "Summary KPIs identify opt-in demo metrics");

// Demo metrics must never appear in a production environment, even if the
// development opt-in is accidentally set.
putenv('APP_ENV=production');
$demoFlagBeforeProdCheck = getenv('DT_ENABLE_DEMO_REPORTS');
$prodKpis = ReportManager::getSummaryKpis('all');
assertTest((int)($prodKpis['total_orders'] ?? -1) === 0, "Production report disables demo metrics");
assertTest(($prodKpis['data_status'] ?? '') === 'unavailable', "Missing production database is reported as unavailable, not as an empty report");
assertTest((ReportManager::getProductsPerformanceReport()['data_status'] ?? '') === 'unavailable' && (ReportManager::getInventoryReport()['data_status'] ?? '') === 'unavailable', "Product and inventory reports identify a missing database");
assertTest((ReportManager::getCustomersReport()['data_status'] ?? '') === 'unavailable' && (ReportManager::getRoleDistributionReport()['data_status'] ?? '') === 'unavailable' && (ReportManager::getRoleSpecificReport('retailer')['data_status'] ?? '') === 'unavailable', "Customer and role reports identify a missing database");
$prodPnl = ReportManager::getRevenueReport('all');
assertTest(empty($prodPnl['pnl_available']) && $prodPnl['gross_profit'] === null && $prodPnl['net_profit'] === null && ($prodPnl['data_status'] ?? '') === 'unavailable' && $prodPnl['gross_revenue'] === null, "Production P&L preserves unavailable source state and does not invent costs, margins, or revenue");
$emptySummaryPdo = new PDO('sqlite::memory:');
$emptySummaryPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$emptySummaryPdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, customer_id INTEGER, total_amount REAL, gst_amount REAL, order_status TEXT, fulfillment_status TEXT, payment_status TEXT, payment_method TEXT, channel TEXT, courier_partner TEXT, shipping_fee REAL, created_at TEXT);");
$emptySummaryPdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, business_name TEXT, type TEXT, tier TEXT, city TEXT, state TEXT);");
$emptySummaryPdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, title TEXT, sku TEXT, category_name TEXT, retail_price REAL, stock_qty INTEGER);");
$emptySummaryPdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, quantity INTEGER, total_price REAL);");
$emptySummaryPdo->exec("CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INTEGER, refund_amount REAL, created_at TEXT);");
$emptySummaryPdo->exec("CREATE TABLE coupons (id INTEGER PRIMARY KEY, code TEXT, title TEXT, discount_type TEXT, discount_value REAL, used_count INTEGER, status TEXT);");
$emptySummaryPdo->exec("CREATE TABLE coupon_usages (id INTEGER PRIMARY KEY, coupon_code TEXT, discount_amount REAL, order_subtotal REAL);");
\DTBrand\Database::setPdo($emptySummaryPdo, false);
$emptySummary = ReportManager::getSummaryKpis('all');
assertTest(($emptySummary['data_status'] ?? '') === 'database' && $emptySummary['total_orders'] === 0, "A successful query with no rows is identified as a real empty database result");
putenv('APP_ENV=production');
$zeroOrderSummary = ReportManager::getSummaryKpis('all');
$zeroOrderSales = ReportManager::getSalesReport('all');
$zeroOrderFunnel = ReportManager::getOrdersReport('all');
assertTest($zeroOrderSummary['aov'] === null && $zeroOrderSummary['return_rate'] === null, "Summary ratios are unavailable when there are no orders");
assertTest(($zeroOrderSales['total_orders'] ?? -1) === 0 && $zeroOrderSales['channels']['retail']['aov'] === null && $zeroOrderSales['channels']['retail']['share'] === null, "Sales AOV and channel shares are unavailable when their denominators are zero");
assertTest(($zeroOrderFunnel['total_orders'] ?? -1) === 0 && $zeroOrderFunnel['fulfillment_rate'] === null && $zeroOrderFunnel['cancellation_rate'] === null, "Order funnel rates are unavailable when there are no orders");
$emptySummaryPdo->beginTransaction();
$todayOrderDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i:s');
$dateBoundOrders = $emptySummaryPdo->prepare('INSERT INTO orders (id, total_amount, created_at, order_status, fulfillment_status, gst_amount) VALUES (?, ?, ?, ?, ?, ?)');
$dateBoundOrders->execute([9001, 100, $todayOrderDate, 'processing', 'processing', 10]);
$dateBoundOrders->execute([9002, 200, '2020-01-15 12:00:00', 'processing', 'processing', 20]);
$dateBoundOrders->execute([9003, 500, $todayOrderDate, 'cancelled', 'cancelled', 50]);
$dateBoundReturns = $emptySummaryPdo->prepare('INSERT INTO order_returns (order_id, refund_amount, created_at) VALUES (?, ?, ?)');
$dateBoundReturns->execute([9001, 10, $todayOrderDate]);
$dateBoundReturns->execute([9001, 20, $todayOrderDate]);
$dateBoundReturns->execute([9002, 100, '2020-01-16 12:00:00']);
$dateBoundReturns->execute([9003, 500, $todayOrderDate]);
$todaySummary = ReportManager::getSummaryKpis('today');
$allTimeSummary = ReportManager::getSummaryKpis('all');
assertTest($todaySummary['total_orders'] === 1 && $todaySummary['gross_revenue'] === 100.0 && $todaySummary['gst_collected'] === 10.0 && $todaySummary['cancelled_orders'] === 1, "Summary recorded order value and GST exclude cancelled orders while retaining their separate cancellation count");
assertTest($todaySummary['total_returns'] === 2 && $todaySummary['returned_orders'] === 1 && $todaySummary['refund_amount'] === 30.0 && $todaySummary['return_rate'] === 100.0, "Summary return totals follow the selected order period and calculate rate from distinct returned orders");
assertTest($allTimeSummary['total_orders'] === 2 && $allTimeSummary['total_returns'] === 3 && $allTimeSummary['returned_orders'] === 2 && $allTimeSummary['refund_amount'] === 130.0 && $allTimeSummary['cancelled_orders'] === 1, "All-time summary includes matching non-cancelled return ledger rows and keeps cancelled orders separate");
$emptySummaryPdo->rollBack();
assertTest((ReportManager::getProductsPerformanceReport()['data_status'] ?? '') === 'database' && (ReportManager::getProductsPerformanceReport()['products'] ?? null) === [], "A valid empty products query is distinguished from an unavailable report");
$emptySummaryPdo->exec("INSERT INTO products (id, title, sku, category_name, retail_price, stock_qty) VALUES (1, 'Product One', 'P-1', 'Test', 10, 2), (2, 'Product Two', 'P-2', 'Test', 20, 3), (3, 'Product Three', 'P-3', 'Test', 30, 4)");
$limitedProducts = ReportManager::getProductsPerformanceReport(1);
$allProducts = ReportManager::getProductsPerformanceReport(0);
assertTest(count($limitedProducts['products'] ?? []) === 1 && count($allProducts['products'] ?? []) === 3, "Product report limit is optional so exports can include every product");
$emptySummaryPdo->beginTransaction();
$emptySummaryPdo->exec("INSERT INTO orders (id, total_amount, created_at, order_status, fulfillment_status, payment_status) VALUES
    (9101, 100, datetime('now'), 'processing', 'processing', 'paid'),
    (9102, 1000, datetime('now'), 'cancelled', 'cancelled', 'paid'),
    (9103, 500, datetime('now'), 'processing', 'processing', 'pending'),
    (9104, 400, datetime('now'), 'processing', 'processing', 'refunded'),
    (9105, 300, datetime('now'), 'returned', 'returned', 'paid')");
$emptySummaryPdo->exec("INSERT INTO order_items (order_id, product_id, quantity, total_price) VALUES
    (9101, 1, 2, 100), (9102, 1, 10, 1000), (9103, 1, 5, 500), (9104, 1, 4, 400), (9105, 1, 3, 300)");
$nonCancelledProductSales = ReportManager::getProductsPerformanceReport(0);
$nonCancelledCategorySales = ReportManager::getCategoriesReport();
$productOneSales = array_values(array_filter($nonCancelledProductSales['products'], static fn(array $product): bool => $product['id'] === 1))[0] ?? [];
assertTest(($productOneSales['units_sold'] ?? 0) === 2 && ($productOneSales['total_gmv'] ?? 0) === 100.0 && ($nonCancelledCategorySales['total_gmv'] ?? 0) === 100.0, "Product and category sales use canonical total_price and exclude pending, cancelled, refunded, and returned orders");
$emptySummaryPdo->rollBack();
$unsoldCategories = ReportManager::getCategoriesReport();
assertTest(count($unsoldCategories['categories'] ?? []) === 1 && $unsoldCategories['categories'][0]['share_pct'] === null, "Category subtotal share is unavailable when categories have no recorded sales");
$emptySummaryPdo->exec("DELETE FROM products");
assertTest((ReportManager::getInventoryReport()['data_status'] ?? '') === 'database' && (ReportManager::getInventoryReport()['total_items'] ?? -1) === 0, "A valid empty inventory query is distinguished from zero stock due to query failure");
assertTest((ReportManager::getCustomersReport()['data_status'] ?? '') === 'database' && (ReportManager::getCustomersReport()['customers'] ?? null) === [], "A valid empty customer query is distinguished from a failed read");
assertTest((ReportManager::getRoleDistributionReport()['data_status'] ?? '') === 'database' && (float)(ReportManager::getRoleDistributionReport()['total_revenue'] ?? -1) === 0.0, "A valid empty role report is distinguished from a failed read");
assertTest(ReportManager::getRoleDistributionReport()['roles']['customer']['aov'] === null, "Role AOV is unavailable for a role with no orders");
assertTest((ReportManager::getRoleSpecificReport('retailer')['data_status'] ?? '') === 'database', "A valid empty deep-dive role query is identified as database-backed");
assertTest((ReportManager::getPaymentsReport('all')['data_status'] ?? '') === 'database' && ReportManager::getPaymentsReport('all')['demo_fee_estimate'] === null && ReportManager::getPaymentsReport('all')['demo_net_amount_estimate'] === null, "Live payment report does not present estimated fees or net amounts as settlement data");
assertTest(ReportManager::getPaymentsReport('all')['gateways']['razorpay']['share_pct'] === null, "Gateway share is unavailable when recorded collected volume is zero");
$emptySummaryPdo->beginTransaction();
$paymentMethods = $emptySummaryPdo->prepare("INSERT INTO orders (total_amount, payment_status, payment_method, created_at) VALUES (?, 'paid', ?, datetime('now'))");
$paymentMethods->execute([250, 'cash_on_delivery']);
$paymentMethods->execute([300, 'direct_upi']);
$paymentMethods->execute([400, 'razorpay']);
$mappedPaymentReport = ReportManager::getPaymentsReport('all');
assertTest(($mappedPaymentReport['gateways']['cod']['count'] ?? 0) === 1
    && ($mappedPaymentReport['gateways']['cod']['amount'] ?? 0) === 250.0
    && ($mappedPaymentReport['gateways']['upi']['count'] ?? 0) === 1
    && ($mappedPaymentReport['gateways']['razorpay']['count'] ?? 0) === 1,
    "Payment report maps stored cash_on_delivery and gateway method identifiers to the correct recorded rails");
$emptySummaryPdo->rollBack();
assertTest((ReportManager::getShippingReport('all')['data_status'] ?? '') === 'database' && ReportManager::getShippingReport('all')['total_dispatched'] === 0 && ReportManager::getShippingReport('all')['total_rto_rate'] === null, "Empty shipping data does not fabricate transit or return rates");
assertTest((ReportManager::getCouponsReport()['data_status'] ?? '') === 'database' && ReportManager::getCouponsReport()['total_discount_recorded'] === 0.0 && ReportManager::getCouponsReport()['effective_discount_pct'] === null, "Empty coupon tables report zero recorded usage without synthetic discount or ROI estimates");
assertTest((ReportManager::getCategoriesReport()['data_status'] ?? '') === 'database' && ReportManager::getCategoriesReport()['categories'] === [], "Empty category data is distinguished from unavailable or demo data");
$emptySummaryPdo->exec("INSERT INTO orders (total_amount, gst_amount, order_status, fulfillment_status, payment_status, channel, created_at) VALUES (100, 0, 'processing', 'processing', NULL, 'retail', datetime('now'))");
$nullPaymentOrderReport = ReportManager::getOrdersReport('all');
assertTest(($nullPaymentOrderReport['payment_status']['unknown']['count'] ?? 0) === 1 && ($nullPaymentOrderReport['payment_status']['paid']['count'] ?? 0) === 0, "An order with a missing payment status is not counted as paid");
$emptySummaryPdo->exec("INSERT INTO orders (total_amount, gst_amount, order_status, fulfillment_status, payment_status, channel, created_at) VALUES (200, 0, 'confirmed', 'dispatched', 'paid', 'b2b', datetime('now')), (300, 0, 'processing', 'unfulfilled', 'pending', 'retail', datetime('now')), (400, 0, 'return_initiated', 'return_initiated', 'refunded', 'retail', datetime('now')), (500, 0, 'awaiting_partner', 'awaiting_partner', 'pending', 'retail', datetime('now')), (120, 0, 'processing', 'processing', 'pending', 'affiliate', datetime('now')), (999, 0, 'cancelled', 'processing', 'paid', 'wholesale', datetime('now'))");
$mappedStatuses = ReportManager::getOrdersReport('all');
assertTest(($mappedStatuses['funnel']['shipped']['count'] ?? 0) === 1 && ($mappedStatuses['funnel']['processing']['count'] ?? 0) === 3 && ($mappedStatuses['funnel']['returned']['count'] ?? 0) === 1 && ($mappedStatuses['funnel']['other']['count'] ?? 0) === 1, "Persisted dispatch, unfulfilled, return, and unknown states map to truthful funnel buckets");
$shippedOnly = ReportManager::getOrdersReport('all', 'shipped');
assertTest(($shippedOnly['total_orders'] ?? 0) === 1 && ($shippedOnly['funnel']['shipped']['count'] ?? 0) === 1, "Order status filter applies to recognized status aliases");
$wholesaleSales = ReportManager::getSalesReport('all', 'wholesale');
assertTest(($wholesaleSales['total_orders'] ?? 0) === 1 && ($wholesaleSales['total_revenue'] ?? 0) === 200.0, "Sales channel filter includes B2B aliases and excludes orders cancelled in either status field");
assertTest((ReportManager::getSalesReport('all', 'other')['total_revenue'] ?? 0) === 120.0, "Unknown channel labels are kept in the other bucket instead of silently counted as retail");
$emptySummaryPdo->exec("INSERT INTO orders (total_amount, order_status, fulfillment_status, payment_status, channel, created_at) VALUES (600, 'delivered', 'processing', 'paid', 'retail', datetime('now')), (610, 'processing', '', 'pending', 'retail', datetime('now'))");
$conflictingOrderStates = ReportManager::getOrdersReport('all');
assertTest(($conflictingOrderStates['funnel']['delivered']['count'] ?? 0) === 1 && ($conflictingOrderStates['funnel']['processing']['count'] ?? 0) === 4, "Order funnel prioritizes a recorded delivered state and falls back when the fulfillment status is blank");
$emptySummaryPdo->exec("INSERT INTO orders (total_amount, order_status, fulfillment_status, payment_status, courier_partner, shipping_fee, created_at) VALUES (700, 'delivered', 'delivered', 'paid', 'Test Courier', 25, datetime('now')), (800, 'returned', 'returned', 'refunded', 'Test Courier', 35, datetime('now'))");
$recordedShipping = ReportManager::getShippingReport('all');
assertTest(($recordedShipping['carriers']['other']['orders'] ?? 0) === 2 && ($recordedShipping['carriers']['other']['delivered'] ?? 0) === 1 && ($recordedShipping['carriers']['other']['returned'] ?? 0) === 1 && ($recordedShipping['total_delivered_status_count'] ?? 0) === 1 && ($recordedShipping['total_returned_status_count'] ?? 0) === 1, "Shipping report aggregates recorded delivered and returned states by carrier");
assertTest(($recordedShipping['carriers']['other']['success_rate'] ?? null) === null && ($recordedShipping['carriers']['other']['rto_rate'] ?? null) === null && ($recordedShipping['total_rto_rate'] ?? null) === null, "Shipping report leaves unsupported carrier success and RTO rates unavailable");
$emptySummaryPdo->exec("INSERT INTO customers (id, name, email, phone, business_name, type, tier, city, state) VALUES (1, 'Retail account', 'retail@example.test', '111', '', 'retail', NULL, NULL, NULL), (2, 'Unmapped account', 'other@example.test', '222', NULL, 'enterprise', NULL, 'Pune', NULL), (3, 'Wholesale account', 'bulk@example.test', '333', NULL, 'wholesale', NULL, NULL, NULL)");
$emptySummaryPdo->exec("UPDATE orders SET customer_id = 3 WHERE total_amount = 200");
$customerRoleAlias = ReportManager::getCustomersReport('customer');
assertTest(($customerRoleAlias['total_customers'] ?? 0) === 1 && ($customerRoleAlias['customers'][0]['role'] ?? '') === 'customer' && ($customerRoleAlias['state_distribution'][0]['st'] ?? '') === 'Not recorded', "Customer report maps the schema's retail role and preserves missing geography");
$limitedCustomers = ReportManager::getCustomersReport('all', 1);
$allCustomers = ReportManager::getCustomersReport('all', 0);
assertTest(count($limitedCustomers['customers'] ?? []) === 1 && count($allCustomers['customers'] ?? []) === 3 && ($allCustomers['total_customers'] ?? 0) === 3, "Customer report supports complete export results while preserving a limited page view");
$roleAliasReport = ReportManager::getRoleDistributionReport();
assertTest(($roleAliasReport['roles']['customer']['users_count'] ?? 0) === 1 && ($roleAliasReport['roles']['wholesaler']['orders_count'] ?? 0) === 1 && ($roleAliasReport['roles']['other']['users_count'] ?? 0) === 1, "Role report maps stored role aliases and includes unknown accounts instead of dropping them");
$wholesaleDetailDb = ReportManager::getRoleSpecificReport('wholesaler');
assertTest(($wholesaleDetailDb['data_status'] ?? '') === 'database' && ($wholesaleDetailDb['buyers'][0]['name'] ?? '') === 'Wholesale account', "Wholesale deep dive includes the stored wholesale role alias");
assertTest(($nullPaymentOrderReport['data_status'] ?? '') === 'database' && (ReportManager::getSalesReport('all')['data_status'] ?? '') === 'database', "Sales and order reports identify successful database reads");
\DTBrand\Database::setPdo(new PDO('sqlite::memory:'), false);
$failedSummary = ReportManager::getSummaryKpis('all');
assertTest(($failedSummary['data_status'] ?? '') === 'query_error', "A failed report query is distinguished from both empty data and unavailable database");
assertTest((ReportManager::getSalesReport('all')['data_status'] ?? '') === 'query_error' && (ReportManager::getOrdersReport('all')['data_status'] ?? '') === 'query_error', "Sales and order query failures are reported instead of appearing as zero metrics");
assertTest((ReportManager::getProductsPerformanceReport()['data_status'] ?? '') === 'query_error' && (ReportManager::getInventoryReport()['data_status'] ?? '') === 'query_error', "Product and inventory query failures are reported instead of appearing as empty lists");
assertTest((ReportManager::getCustomersReport()['data_status'] ?? '') === 'query_error' && (ReportManager::getRoleDistributionReport()['data_status'] ?? '') === 'query_error' && (ReportManager::getRoleSpecificReport('retailer')['data_status'] ?? '') === 'query_error', "Customer and role query failures are reported instead of appearing empty");
assertTest((ReportManager::getPaymentsReport('all')['data_status'] ?? '') === 'query_error' && (ReportManager::getShippingReport('all')['data_status'] ?? '') === 'query_error', "Payment and shipping query failures are reported instead of appearing empty");
$failedCouponReport = ReportManager::getCouponsReport();
assertTest(($failedCouponReport['data_status'] ?? '') === 'query_error' && $failedCouponReport['total_redemptions'] === null && $failedCouponReport['total_gmv_generated'] === null, "Coupon query failures are reported with unavailable aggregate values instead of zero totals");
assertTest((ReportManager::getCategoriesReport()['data_status'] ?? '') === 'query_error', "Category query failures are reported instead of appearing as empty data");
putenv('APP_ENV=testing');
putenv('DT_ENABLE_DEMO_REPORTS=true');
assertTest((ReportManager::getSummaryKpis('all')['data_status'] ?? '') === 'query_error'
    && ReportManager::getSummaryKpis('all')['gross_profit'] === null
    && ReportManager::getSummaryKpis('all')['net_profit'] === null,
    "Opt-in demo mode cannot replace failed summary reads with sample revenue or profit");
assertTest((ReportManager::getProductsPerformanceReport()['data_status'] ?? '') === 'query_error' && (ReportManager::getInventoryReport()['data_status'] ?? '') === 'query_error' && (ReportManager::getSalesReport('all')['data_status'] ?? '') === 'query_error' && (ReportManager::getOrdersReport('all')['data_status'] ?? '') === 'query_error', "Opt-in demo mode cannot hide report query failures");
assertTest((ReportManager::getPaymentsReport('all')['data_status'] ?? '') === 'query_error' && (ReportManager::getShippingReport('all')['data_status'] ?? '') === 'query_error', "Opt-in demo mode cannot hide payment or shipping query failures");
putenv('APP_ENV=production');
putenv('DT_ENABLE_DEMO_REPORTS=false');
\DTBrand\Database::setPdo(null, true);
putenv('APP_ENV=testing');
$reportsIndex = file_get_contents(__DIR__ . '/../admin/reports/index.php');
assertTest(str_contains($reportsIndex, 'Summary metrics could not be loaded') && str_contains($reportsIndex, '$summaryUnavailable ? \'N/A\''), "Reports dashboard distinguishes unavailable metrics from a genuine zero");
assertTest(str_contains($reportsIndex, '$salesUnavailable') && str_contains($reportsIndex, 'Channel sales data could not be loaded'), "Reports dashboard handles channel query errors independently from summary KPIs");
$salesPage = file_get_contents(__DIR__ . '/../admin/reports/sales.php');
$ordersPage = file_get_contents(__DIR__ . '/../admin/reports/orders.php');
$reportsApiSource = file_get_contents(__DIR__ . '/../api/reports.php');
$reportRangeCss = file_get_contents(__DIR__ . '/../admin/reports/report-range-controls.css');
$reportManagerSource = file_get_contents(__DIR__ . '/../src/ReportManager.php');
$exportStudioPage = file_get_contents(__DIR__ . '/../admin/reports/export.php');
$productsPage = file_get_contents(__DIR__ . '/../admin/reports/products.php');
$productLimitInputIsValidated = str_contains($productsPage, "choiceFromQuery(\$_GET, 'limit', \$limitChoices, '50')")
    && str_contains($productsPage, 'The requested product report limit is unsupported. Showing the top 50 products.')
    && !str_contains($productsPage, "max(1, (int)\$_GET['limit'])");
assertTest($productLimitInputIsValidated, "Product report limit is scalar-safe, capped to visible options, and has an invalid-input notice");
assertTest(AdminInput::choiceFromQuery(['limit' => ['999999']], 'limit', ['25', '50', '100'], '50') === '50'
    && AdminInput::choiceFromQuery(['limit' => '-1'], 'limit', ['25', '50', '100'], '50') === '50'
    && AdminInput::choiceFromQuery(['limit' => '999999'], 'limit', ['25', '50', '100'], '50') === '50'
    && AdminInput::choiceFromQuery(['limit' => '100'], 'limit', ['25', '50', '100'], '50') === '100', "Product report limit rejects arrays, negative and oversized values, and preserves supported values");
$revenuePage = file_get_contents(__DIR__ . '/../admin/reports/revenue.php');
$inventoryPage = file_get_contents(__DIR__ . '/../admin/reports/inventory.php');
$customersPage = file_get_contents(__DIR__ . '/../admin/reports/customers.php');
$rolesPage = file_get_contents(__DIR__ . '/../admin/reports/roles.php');
$paymentsPage = file_get_contents(__DIR__ . '/../admin/reports/payments.php');
$couponsPage = file_get_contents(__DIR__ . '/../admin/reports/coupons.php');
$categoriesPage = file_get_contents(__DIR__ . '/../admin/reports/categories.php');
$shippingPage = file_get_contents(__DIR__ . '/../admin/reports/shipping.php');
$customerRoleFilterIsValidated = str_contains($customersPage, 'is_string($rawRoleFilter)')
    && str_contains($customersPage, "['all', 'wholesaler', 'retailer', 'reseller', 'customer']");
$roleViewFilterIsValidated = str_contains($rolesPage, 'is_string($rawActiveRole)')
    && str_contains($rolesPage, "['all', 'wholesaler', 'retailer', 'reseller']");
assertTest($customerRoleFilterIsValidated && $roleViewFilterIsValidated, "Customer and role reports constrain URL filters to supported scalar roles");
$reportEntryPages = ['index', 'sales', 'orders', 'revenue', 'products', 'categories', 'inventory', 'customers', 'roles', 'payments', 'shipping', 'coupons', 'returns', 'gst', 'export'];
$reportGuardsFailClosed = true;
foreach ($reportEntryPages as $reportEntryPage) {
    $entrySource = file_get_contents(__DIR__ . '/../admin/reports/' . $reportEntryPage . '.php');
    $reportGuardsFailClosed = $reportGuardsFailClosed && str_contains($entrySource, 'Admin access guard is unavailable.') && str_contains($entrySource, 'http_response_code(503)') && str_contains($entrySource, "require_once \$__dtg;");
}
assertTest($reportGuardsFailClosed, "All report entry pages fail closed if the admin access guard is missing");
$reportFilterPages = ['index', 'sales', 'orders', 'revenue', 'payments', 'shipping', 'export'];
$reportFiltersFailSafe = true;
foreach ($reportFilterPages as $reportFilterPage) {
    $reportPageSource = file_get_contents(__DIR__ . '/../admin/reports/' . $reportFilterPage . '.php');
    $reportFiltersFailSafe = $reportFiltersFailSafe
        && str_contains($reportPageSource, "require_once __DIR__ . '/report-filters.php';")
        && str_contains($reportPageSource, 'dt_reports_normalize_filter(');
    if ($reportFilterPage !== 'export') $reportFiltersFailSafe = $reportFiltersFailSafe && str_contains($reportPageSource, 'dt_reports_filter_warning(');
}
assertTest($reportFiltersFailSafe, "Report pages validate filter shapes before typed report calls and disclose fallback selections");
$pageFatalCheck = file_get_contents(__DIR__ . '/../scripts/check-page-fatals.php') ?: '';
assertTest(str_contains($pageFatalCheck, "'admin/reports/report-filters.php'"), "Admin page smoke test excludes the shared report filter include from direct-page rendering");
assertTest(str_contains($salesPage, 'Sales data could not be loaded') && str_contains($salesPage, '$reportUnavailable ? \'N/A\''), "Sales report marks failed data unavailable instead of displaying zeros");
assertTest(str_contains($salesPage, 'Recorded order value by saved sales channel')
    && str_contains($salesPage, 'do not represent collected cash')
    && str_contains($salesPage, '>Recorded Order Value<')
    && str_contains($salesPage, '>Order Value Share<')
    && !str_contains($salesPage, 'Total Invoiced Sales')
    && !str_contains($salesPage, 'Gross Sales Invoiced')
    && !str_contains($salesPage, 'Real-time revenue attribution'), "Sales report describes saved order totals without claiming invoices, real-time revenue, or collected cash");
assertTest(str_contains($salesPage, '&amp;range=<?= rawurlencode($range) ?>&amp;format=csv'),
    'Channel CSV exports preserve the active report date range');
assertTest(str_contains($ordersPage, 'Order report data could not be loaded') && str_contains($ordersPage, '$reportUnavailable ? \'N/A\''), "Orders report marks failed data unavailable instead of displaying zeros");
assertTest(str_contains($ordersPage, 'order-status-filter') && str_contains($ordersPage, 'Delivery timestamps and service level durations are not part of this report'), "Orders report exposes its status filter and avoids unsupported delivery SLA claims");
assertTest(str_contains($reportsApiSource, "http_response_code(503)") && str_contains($reportsApiSource, 'report_data_unavailable'), "Reports API returns a service error when a status-aware report source is unavailable");
assertTest(str_contains($reportsApiSource, "error_log('Reports API failure: '") && str_contains($reportsApiSource, "'error' => 'internal_error'") && !str_contains($reportsApiSource, "'error' => \$e->getMessage()"), "Reports API logs internal failures without exposing exception details to clients");
assertTest(str_contains($reportsApiSource, 'invalid_export_options') && str_contains($reportsApiSource, 'invalid_date_range') && str_contains($reportsApiSource, 'supportedRanges') && str_contains($reportsApiSource, 'supportedTypes') && str_contains($reportManagerSource, 'unsupported_report_type'), "Reports API rejects unknown report types, date ranges, and output formats instead of defaulting to all time");
assertTest(str_contains($reportManagerSource, '$customersExport = self::getCustomersReport') && str_contains($reportManagerSource, '$rolesExport = self::getRoleDistributionReport'), "Customer and role CSV exports preflight their data sources");
assertTest(str_contains($exportStudioPage, 'Excel-readable CSV (.csv)') && !str_contains($exportStudioPage, 'PDF sheets') && str_contains($exportStudioPage, 'Export restricted'), "Export Studio describes actual file formats and permission state");
assertTest(str_contains($exportStudioPage, 'invalid_export_options') && str_contains($exportStudioPage, 'dt_reports_normalize_filter(') && str_contains($exportStudioPage, 'This Calendar Year (YTD)'), "Export Studio rejects invalid download options and labels calendar-year filters accurately");
assertTest(
    str_contains($exportStudioPage, "if (\$reportType === 'pnl')")
        && str_contains($exportStudioPage, "\$reportType = 'revenue';")
        && str_contains($exportStudioPage, "'revenue'    => ['name' => 'Revenue & P&L Statement'"),
    "Export Studio maps the valid P&L page alias to its Revenue & P&L catalog entry"
);
$supportedExportRanges = [];
$exportRangeOptions = [];
$rangeSourcePrefix = "dt_reports_normalize_filter(\$_GET['range'] ?? null, [";
$rangeSourceStart = strpos($exportStudioPage, $rangeSourcePrefix);
if ($rangeSourceStart !== false) {
    $rangeSourceStart += strlen($rangeSourcePrefix);
    $rangeSourceEnd = strpos($exportStudioPage, "], 'all')", $rangeSourceStart);
    $rangeSource = $rangeSourceEnd === false ? '' : substr($exportStudioPage, $rangeSourceStart, $rangeSourceEnd - $rangeSourceStart);
    preg_match_all("/'([^']+)'/", $rangeSource, $supportedRangeValues);
    $supportedExportRanges = $supportedRangeValues[1] ?? [];
}
if (preg_match('/<select name="range"[^>]*>(.*?)<\\/select>/s', $exportStudioPage, $rangeSelectMatch) === 1) {
    preg_match_all('/<option value="([^"]+)"/', $rangeSelectMatch[1], $rangeOptionValues);
    $exportRangeOptions = $rangeOptionValues[1] ?? [];
}
assertTest(
    $supportedExportRanges !== [] && $supportedExportRanges === $exportRangeOptions,
    "Export Studio exposes exactly every backend-supported date range, including yesterday and last month"
);
assertTest(str_contains($exportStudioPage, 'data-export-type=') && str_contains($exportStudioPage, 'data-export-format="csv"') && str_contains($exportStudioPage, 'Excel-readable CSV'), "Export Studio format actions use the error-aware export flow and describe Excel output as CSV");
assertTest(str_contains($exportStudioPage, 'Date ranges apply to sales, orders, revenue, payments, and shipping exports') && str_contains($exportStudioPage, 'The date range does not apply'), "Export Studio identifies lifetime reports and current snapshots that ignore the selected date range");
assertTest(str_contains($reportsIndex, 'Payment Method Summary') && !str_contains($reportsIndex, 'Bank settlement') && !str_contains($reportsIndex, 'delivery SLAs') && !str_contains($reportsIndex, 'Campaign ROI'), "Reports hub cards avoid claiming unrecorded gateway settlements, transit SLAs, or campaign ROI");
assertTest(str_contains($productsPage, 'Product report data could not be loaded') && str_contains($productsPage, '$reportUnavailable'), "Product report displays a clear source error instead of a blank result");
assertTest(str_contains($productsPage, 'Recorded Order Item Total') && !str_contains($productsPage, 'Subtotal') && str_contains($reportManagerSource, 'Recorded Order Item Total (INR)') && !str_contains($reportManagerSource, 'Recorded Order Item Subtotal (INR)'), "Product page and CSV label the canonical total_price values as order item totals");
assertTest(str_contains($productsPage, 'Lifetime Volume Band') && str_contains($productsPage, 'Recorded Purchase Cost') && !str_contains($productsPage, 'stock turn velocity'), "Product report labels lifetime unit bands and does not claim an unavailable stock turn or cost");
assertTest(str_contains($revenuePage, 'Revenue records could not be loaded') && str_contains($revenuePage, '$revenueUnavailable'), "Revenue report exposes failed and unavailable source states");
assertTest(!str_contains($revenuePage, 'EBITDA') && str_contains($revenuePage, 'NET RETAINED PROFIT'), "Revenue report does not label profit as EBITDA without recorded depreciation and amortization inputs");
assertTest(str_contains($revenuePage, 'Recorded Order Value') && str_contains($revenuePage, 'does not represent collected cash') && !str_contains($revenuePage, 'GROSS BILLED REVENUE') && str_contains($reportManagerSource, 'payment collection and refund reconciliation are not implied'), "Revenue report and CSV describe non-cancelled order totals without claiming collected or recognized revenue");
$extractReportRanges = static function (string $source) use ($rangeSourcePrefix): array {
    $supportedRanges = [];
    $visibleRanges = [];
    $rangeSourceStart = strpos($source, $rangeSourcePrefix);
    if ($rangeSourceStart !== false) {
        $rangeSourceStart += strlen($rangeSourcePrefix);
        $rangeSourceEnd = strpos($source, "], 'all')", $rangeSourceStart);
        $rangeSource = $rangeSourceEnd === false ? '' : substr($source, $rangeSourceStart, $rangeSourceEnd - $rangeSourceStart);
        preg_match_all("/'([^']+)'/", $rangeSource, $supportedRangeMatches);
        $supportedRanges = $supportedRangeMatches[1] ?? [];
    }
    if (preg_match('/<div class="dt-report-pill-group">(.*?)<\/div>/s', $source, $rangeGroupMatch) === 1) {
        preg_match_all('/\bdata-range="([^"]+)"/', $rangeGroupMatch[1], $visibleRangeMatches);
        $visibleRanges = $visibleRangeMatches[1] ?? [];
    }
    return [$supportedRanges, $visibleRanges];
};
foreach ([
    'Reports dashboard' => $reportsIndex,
    'Sales' => $salesPage,
    'Orders' => $ordersPage,
    'Revenue & P&L' => $revenuePage,
    'Payments' => $paymentsPage,
    'Shipping' => $shippingPage,
] as $reportName => $reportPageSource) {
    [$supportedRanges, $visibleRanges] = $extractReportRanges($reportPageSource);
    assertTest(
        $supportedRanges !== [] && $supportedRanges === $visibleRanges && str_contains($reportPageSource, '/admin/reports/report-range-controls.css'),
        "{$reportName} exposes all supported date ranges and loads responsive controls"
    );
}
assertTest(str_contains($reportRangeCss, '.dt-report-pill-group {') && str_contains($reportRangeCss, 'flex-wrap: wrap;') && str_contains($reportRangeCss, 'max-width: 100%;') && str_contains($reportRangeCss, 'min-height: 38px;'), "Report date-range controls wrap within mobile width and meet the touch-target height");
assertTest(str_contains($inventoryPage, 'Inventory data could not be loaded') && str_contains($inventoryPage, '$reportUnavailable'), "Inventory report displays a clear source error instead of zero stock");
assertTest(str_contains($inventoryPage, 'current-stock cost value is unavailable') && str_contains($inventoryPage, 'Listed Price Exposure'), "Inventory report distinguishes listed-price exposure from reconciled stock cost");
assertTest(str_contains($customersPage, 'Customer report data could not be loaded') && str_contains($customersPage, '$reportUnavailable'), "Customer report displays a clear source error instead of an empty customer list");
assertTest(str_contains($customersPage, 'Recorded Order Total') && !str_contains($customersPage, 'Lifetime Value (LTV)'), "Customer report labels saved order totals without presenting them as calculated lifetime value");
assertTest(str_contains($rolesPage, 'Role report data could not be loaded') && str_contains($rolesPage, '$reportUnavailable'), "Role report displays a clear source error instead of zero role metrics");
assertTest(str_contains($rolesPage, '5 Roles + Other') && !str_contains($rolesPage, "?: 'Surat'"), "Role report includes unknown roles and does not invent a city for missing records");
assertTest(str_contains($paymentsPage, 'Payment report data could not be loaded') && str_contains($paymentsPage, '$reportUnavailable'), "Payments report distinguishes unavailable data from zero collections");
assertTest(str_contains($paymentsPage, 'Share of Paid Order Amount') && str_contains($paymentsPage, "\$g['share_pct'] === null") && str_contains($paymentsPage, 'Recorded Payment Method'), "Payment report labels its method grouping and share denominator accurately");
assertTest(str_contains($couponsPage, 'Coupon data could not be loaded') && str_contains($couponsPage, 'Attributed Order Subtotal') && !str_contains($couponsPage, 'Campaign ROI') && !str_contains($reportManagerSource, 'roi_ratio'), "Coupons page labels ledger attribution without claiming campaign ROI");
assertTest(str_contains($categoriesPage, 'Category data could not be loaded') && str_contains($categoriesPage, 'Recorded Order Item Total') && str_contains($categoriesPage, 'Item Total Share') && !str_contains($categoriesPage, 'Subtotal'), "Category report distinguishes missing data and labels canonical totals and their share accurately");
assertTest(str_contains($reportManagerSource, 'Item Total Share (%)') && !str_contains($reportManagerSource, 'Subtotal Share (%)'), "Category CSV labels its total_price denominator accurately");
assertTest(str_contains($shippingPage, 'Shipping report data could not be loaded') && str_contains($shippingPage, '$reportUnavailable'), "Shipping report distinguishes unavailable data from zero shipments");
assertTest(str_contains($shippingPage, 'Orders with Returned Status') && !str_contains($shippingPage, 'RTO Count') && !str_contains($shippingPage, 'Delivery Success Rate') && str_contains($reportManagerSource, 'Orders with Returned Status'), "Shipping report and CSV label saved order states without claiming carrier RTO or success metrics");
putenv('APP_ENV=testing');
putenv('DT_ENABLE_DEMO_REPORTS=' . ($demoFlagBeforeProdCheck === false ? 'true' : $demoFlagBeforeProdCheck));

// --- 5. Sales Report & Channel Analytics ---
echo "\n--- Group 5: Sales Report & Channel Analytics ---\n";
$sales = ReportManager::getSalesReport('all');
assertTest(is_array($sales), "Sales report returns array");
assertTest(isset($sales['total_revenue']) && $sales['total_revenue'] > 0, "Sales total revenue is positive");
assertTest(isset($sales['channels']) && count($sales['channels']) === 5, "Sales report includes four known channels and an other bucket");
assertTest(isset($sales['channels']['wholesale']['name']), "Wholesale channel is defined");
assertTest(isset($sales['channels']['retailer']['name']), "Retailer channel is defined");
assertTest(isset($sales['channels']['reseller']['name']), "Reseller channel is defined");
assertTest(isset($sales['channels']['retail']['name']), "Retail channel is defined");
assertTest($sales['channels']['wholesale']['revenue'] > 0, "Wholesale revenue is recorded");
assertTest($sales['channels']['wholesale']['share'] > 0, "Wholesale share is calculated");
assertTest(is_array($sales['trend']), "Sales daily trend array is present");

// Test Channel Filter
$filteredSales = ReportManager::getSalesReport('all', 'wholesale');
assertTest(is_array($filteredSales), "Filtered sales query runs cleanly");

// --- 6. Orders Funnel Report ---
echo "\n--- Group 6: Orders Funnel Report ---\n";
$orders = ReportManager::getOrdersReport('all');
assertTest(is_array($orders), "Orders report returns array");
assertTest(isset($orders['total_orders']) && $orders['total_orders'] > 0, "Total orders count is present");
assertTest(isset($orders['funnel']) && count($orders['funnel']) === 8, "Funnel includes standard fulfillment stages plus an explicit unknown bucket");
assertTest(isset($orders['funnel']['new']['count']), "Funnel has 'new' stage");
assertTest(isset($orders['funnel']['processing']['count']), "Funnel has 'processing' stage");
assertTest(isset($orders['funnel']['packed']['count']), "Funnel has 'packed' stage");
assertTest(isset($orders['funnel']['shipped']['count']), "Funnel has 'shipped' stage");
assertTest(isset($orders['funnel']['delivered']['count']), "Funnel has 'delivered' stage");
assertTest(isset($orders['funnel']['cancelled']['count']), "Funnel has 'cancelled' stage");
assertTest(isset($orders['funnel']['returned']['count']), "Funnel has 'returned' stage");
assertTest(isset($orders['payment_status']['paid']), "Payment status tracks 'paid' orders");
assertTest($orders['fulfillment_rate'] > 0, "Fulfillment rate % is calculated");

// --- 7. Revenue & P&L Statement Report ---
echo "\n--- Group 7: Revenue & P&L Statement Report ---\n";
$pnl = ReportManager::getRevenueReport('all');
assertTest(is_array($pnl), "Revenue report returns array");
assertTest($pnl['gross_revenue'] > 0, "P&L gross revenue is positive");
assertTest($pnl['total_cogs'] > 0, "P&L total COGS is calculated");
assertTest(is_array($pnl['cogs_items']) && count($pnl['cogs_items']) >= 6, "COGS includes at least 6 granular manufacturing cost items");
assertTest($pnl['gross_profit'] === round($pnl['gross_revenue'] - $pnl['total_cogs'], 2), "Gross profit equals Revenue minus COGS");
assertTest($pnl['operating_expenses'] > 0, "Operating expenses are calculated");
assertTest($pnl['net_profit'] === round($pnl['gross_profit'] - $pnl['operating_expenses'], 2), "Net profit equals Gross Profit minus Operating Expenses");
assertTest($pnl['gross_margin_pct'] >= 30.0, "Gross margin is at wholesale benchmark (>30%)");
assertTest($pnl['net_margin_pct'] >= 20.0, "Net margin is at wholesale benchmark (>20%)");

// --- 8. Product Sales Performance Report ---
echo "\n--- Group 8: Product Sales Performance Report ---\n";
$productReport = ReportManager::getProductsPerformanceReport(20);
$prods = $productReport['products'] ?? [];
assertTest(is_array($prods) && !empty($prods), "Product performance returns list of products");
assertTest(($productReport['data_status'] ?? '') === 'demo', "Product report identifies opted-in demo fixtures");
$p0 = $prods[0];
assertTest(isset($p0['title']) && !empty($p0['title']), "Product has title");
assertTest(isset($p0['sku']) && !empty($p0['sku']), "Product has SKU");
assertTest(isset($p0['category']), "Product has category");
assertTest(isset($p0['price']) && $p0['price'] > 0, "Product has selling price");
assertTest(isset($p0['cost_price']) && $p0['cost_price'] > 0, "Product has cost price");
assertTest(isset($p0['margin_pct']), "Product has margin %");
assertTest(isset($p0['units_sold']), "Product has units sold");
assertTest(isset($p0['total_gmv']), "Product has total GMV");
assertTest(in_array($p0['velocity'], ['Fast Mover', 'Medium', 'Slow Mover'], true), "Product has valid velocity badge");

// --- 9. Categories Report ---
echo "\n--- Group 9: Categories Report ---\n";
$cats = ReportManager::getCategoriesReport();
assertTest(is_array($cats), "Categories report returns array");
assertTest($cats['total_gmv'] > 0, "Category total GMV is positive");
assertTest(is_array($cats['categories']) && !empty($cats['categories']), "Categories array is populated");
$c0 = $cats['categories'][0];
assertTest(isset($c0['name']), "Category has name");
assertTest(isset($c0['products_count']), "Category has products count");
assertTest(isset($c0['units_sold']), "Category has units sold");
assertTest(isset($c0['gmv']) && $c0['gmv'] > 0, "Category has GMV");
assertTest(isset($c0['share_pct']) && $c0['share_pct'] > 0, "Category has share %");

// --- 10. Inventory Valuation & Stock Turn ---
echo "\n--- Group 10: Inventory Valuation & Stock Turn ---\n";
$inv = ReportManager::getInventoryReport();
assertTest(is_array($inv), "Inventory report returns array");
assertTest(($inv['data_status'] ?? '') === 'demo', "Inventory report identifies opted-in demo fixtures");
assertTest($inv['total_items'] > 0, "Inventory total items count is positive");
assertTest($inv['total_units'] > 0, "Inventory total units count is positive");
assertTest($inv['cost_valuation'] > 0, "Cost valuation is positive");
assertTest($inv['retail_valuation'] > $inv['cost_valuation'], "Retail valuation is strictly greater than wholesale cost valuation");
assertTest($inv['margin_potential_pct'] > 0, "Inventory margin potential % is positive");
assertTest($inv['in_stock_count'] > 0, "In stock items count is positive");
assertTest(is_array($inv['ledger']) && !empty($inv['ledger']), "Inventory ledger contains SKU rows");
$i0 = $inv['ledger'][0];
assertTest(isset($i0['sku']) && isset($i0['total_cost_value']) && isset($i0['total_retail_value']), "Ledger row has SKU, cost value, retail value");
$receiptCostPdo = new PDO('sqlite::memory:');
$receiptCostPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$receiptCostPdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, title TEXT, sku TEXT, category_name TEXT, stock_qty INTEGER, retail_price REAL);
    CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY, product_id INTEGER, receipt_unit_cost DECIMAL(12,2));
    INSERT INTO products VALUES (1, 'Recorded Cost Probe', 'COST-1', 'Silk', 3, 100);
    INSERT INTO inventory_ledger VALUES (1, 1, 60.00)");
\DTBrand\Database::setPdo($receiptCostPdo, false);
$liveInventory = ReportManager::getInventoryReport();
assertTest(($liveInventory['data_status'] ?? '') === 'database' && $liveInventory['cost_valuation'] === null
    && ($liveInventory['ledger'][0]['cost_price'] ?? null) === null && (float)$liveInventory['retail_valuation'] === 300.0,
    "A recorded receipt unit cost is not misrepresented as a reconciled current-stock valuation");
\DTBrand\Database::setPdo(null, true);

// --- 11. Customers & Lifetime Value ---
echo "\n--- Group 11: Customers & Lifetime Value ---\n";
$cust = ReportManager::getCustomersReport('all');
assertTest(is_array($cust), "Customers report returns array");
assertTest(($cust['data_status'] ?? '') === 'demo', "Customers report identifies opted-in demo fixtures");
assertTest($cust['total_customers'] > 0, "Total customers count is positive");
assertTest(is_array($cust['customers']) && !empty($cust['customers']), "Customers list is populated");
$cu0 = $cust['customers'][0];
assertTest(isset($cu0['name']) && isset($cu0['total_spent']), "Customer record has name and total spent");
assertTest(is_array($cust['state_distribution']) && !empty($cust['state_distribution']), "State geographic distribution is populated");

// Test role filter
$custRole = ReportManager::getCustomersReport('wholesaler');
assertTest(is_array($custRole) && count($custRole['customers']) === 1 && $custRole['customers'][0]['role'] === 'wholesaler' && array_sum(array_column($custRole['state_distribution'], 'cnt')) === 1, "Customer role filter applies to both demo customer rows and geographic summary");

// --- 12. Role Distribution Report ---
echo "\n--- Group 12: Role Distribution Report ---\n";
$roles = ReportManager::getRoleDistributionReport();
assertTest(is_array($roles), "Role distribution report returns array");
assertTest(($roles['data_status'] ?? '') === 'demo', "Role distribution identifies opted-in demo fixtures");
assertTest($roles['total_revenue'] > 0, "Role distribution total revenue is positive");
assertTest(count($roles['roles']) === 6, "Role distribution contains five official roles plus an other bucket");
assertTest(isset($roles['roles']['guest']), "Role contains 'guest'");
assertTest(isset($roles['roles']['customer']), "Role contains 'customer'");
assertTest(isset($roles['roles']['retailer']), "Role contains 'retailer'");
assertTest(isset($roles['roles']['reseller']), "Role contains 'reseller'");
assertTest(isset($roles['roles']['wholesaler']), "Role contains 'wholesaler'");

// Test role specific deep dive
$rWholesale = ReportManager::getRoleSpecificReport('wholesaler');
assertTest(is_array($rWholesale) && $rWholesale['role'] === 'wholesaler', "Wholesaler deep dive returns correct role");
assertTest(($rWholesale['data_status'] ?? '') === 'demo', "Role-specific reports identify opted-in demo fixtures");
assertTest(is_array($rWholesale['buyers']), "Wholesaler deep dive includes buyers array");

$rRetailer = ReportManager::getRoleSpecificReport('retailer');
assertTest(is_array($rRetailer) && $rRetailer['role'] === 'retailer', "Retailer deep dive returns correct role");

$rReseller = ReportManager::getRoleSpecificReport('reseller');
assertTest(is_array($rReseller) && $rReseller['role'] === 'reseller', "Reseller deep dive returns correct role");

// --- 13. Payments & Gateway Reconciliation ---
echo "\n--- Group 13: Payments & Gateway Reconciliation ---\n";
$pay = ReportManager::getPaymentsReport('all');
assertTest(is_array($pay), "Payments report returns array");
assertTest(($pay['data_status'] ?? '') === 'demo', "Payments report identifies opted-in demo fixtures");
assertTest($pay['total_paid_order_amount'] > 0, "Paid order amount is positive");
assertTest($pay['paid_order_count'] > 0, "Paid order count is positive");
assertTest($pay['demo_net_amount_estimate'] > 0, "Opt-in demo net amount estimate is positive");
assertTest(isset($pay['gateways']['upi']), "Gateways includes Instant UPI");
assertTest(isset($pay['gateways']['razorpay']), "Gateways includes Razorpay");
assertTest(isset($pay['gateways']['cashfree']), "Gateways includes Cashfree");
assertTest(isset($pay['gateways']['cod']), "Gateways includes COD");
assertTest(isset($pay['gateways']['bank_transfer']), "Gateways includes Bank Transfer / Wire");

// --- 14. Shipping & Logistics SLA ---
echo "\n--- Group 14: Shipping & Logistics SLA ---\n";
$ship = ReportManager::getShippingReport('all');
assertTest(is_array($ship), "Shipping report returns array");
assertTest(($ship['data_status'] ?? '') === 'demo', "Shipping report identifies opted-in demo fixtures");
assertTest($ship['total_dispatched'] > 0, "Total dispatched parcels is positive");
assertTest(($ship['origin_hub'] ?? '') === 'Not recorded', "Shipping report does not invent an origin hub");
assertTest(isset($ship['carriers']['delhivery']), "Carriers includes Delhivery Express");
assertTest(isset($ship['carriers']['bluedart']), "Carriers includes BlueDart Air Cargo");
assertTest(isset($ship['carriers']['tci']), "Carriers includes TCI Freight");
assertTest(($ship['carriers']['delhivery']['returned'] ?? 0) === 5 && ($ship['total_delivered_status_count'] ?? 0) === 330 && ($ship['total_returned_status_count'] ?? 0) === 7 && $ship['carriers']['delhivery']['success_rate'] === null, "Shipping report shows saved status counts without inferring carrier success or RTO rates");
$shippingPage = file_get_contents(__DIR__ . '/../admin/reports/shipping.php');
assertTest(str_contains($shippingPage, 'Orders with Returned Status') && !str_contains($shippingPage, 'RTO Count') && !str_contains($shippingPage, 'Delivery Success Rate'), "Shipping UI distinguishes order return statuses from carrier RTO and success metrics");

// --- 15. Coupons & Discount Efficiency ---
echo "\n--- Group 15: Coupons & Discount Efficiency ---\n";
$coup = ReportManager::getCouponsReport();
assertTest(is_array($coup), "Coupons report returns array");
assertTest($coup['total_redemptions'] > 0, "Total redemptions count is positive");
assertTest($coup['total_discount_recorded'] > 0, "Recorded coupon discount is positive");
assertTest($coup['total_gmv_generated'] > 0, "Total GMV generated via coupons is positive");
assertTest(is_array($coup['coupons']) && !empty($coup['coupons']), "Coupons list is populated");
$cp0 = $coup['coupons'][0];
assertTest(isset($cp0['code']) && isset($cp0['subtotal_discount_ratio']), "Coupon record identifies the attributed subtotal-to-discount ratio");

// --- 16. Returns & Refunds Report ---
echo "\n--- Group 16: Returns & Refunds Report ---\n";
$ret = ReportManager::getReturnsReport();
assertTest(is_array($ret), "Returns report returns array");
assertTest($ret['total_returns'] > 0, "Total return cases is positive");
assertTest($ret['total_refund_amount'] > 0, "Total refund amount is positive");
assertTest(($ret['data_status'] ?? '') === 'demo', "Opted-in CLI fixture data is identified as demo");
assertTest(isset($ret['reasons']['fabric_defect']), "Reasons tracks fabric defect");
assertTest(isset($ret['reasons']['size_misfit']), "Reasons tracks size misfit");
assertTest(isset($ret['reasons']['color_variation']), "Reasons tracks color variation");
assertTest(is_array($ret['records']) && !empty($ret['records']), "Returns records array is populated");
$rt0 = $ret['records'][0];
assertTest(isset($rt0['return_number']) && isset($rt0['order_number']), "Return record has return number and order number");
$returnsPage = file_get_contents(__DIR__ . '/../admin/reports/returns.php');
assertTest(str_contains($returnsPage, 'Return data could not be loaded') && str_contains($returnsPage, 'not confirmed zero totals'), "Returns report distinguishes query failure from an empty result");
assertTest(!str_contains($returnsPage, 'Industry-Low Return Rate') && !str_contains($returnsPage, 'Bank / UPI Disbursed') && !str_contains($returnsPage, 'Fabric / Snag</div>'), "Returns report no longer shows unsupported payout, industry, or static reason claims");
assertTest(str_contains($returnsPage, 'Saved Return Status Counts') && str_contains($returnsPage, 'Latest 50') && !str_contains($returnsPage, "?: 'Delhivery'"), "Returns page shows stored status groups, clarifies its row limit, and preserves missing carrier values");
$reportManagerSource = file_get_contents(__DIR__ . '/../src/ReportManager.php');
assertTest(str_contains($reportManagerSource, "self::getReturnsReport(true)") && str_contains($reportManagerSource, 'report_data_unavailable'), "Returns CSV exports all cases and refuses to produce an empty success file when its source is unavailable");
assertTest(str_contains($reportManagerSource, 'Recorded Return Amount (INR)'), "Returns CSV labels the stored case amount without claiming payout settlement");
$reportsIndexSource = file_get_contents(__DIR__ . '/../admin/reports/index.php');
$revenueReportSource = file_get_contents(__DIR__ . '/../admin/reports/revenue.php');
$gstReportSource = file_get_contents(__DIR__ . '/../admin/reports/gst.php');
$salesReportSource = file_get_contents(__DIR__ . '/../admin/reports/sales.php');
$adminGuardSource = file_get_contents(__DIR__ . '/../admin/includes/adminguard.php');
$reportsClientSource = file_get_contents(__DIR__ . '/../admin/reports/reports.js');
assertTest(str_contains($reportsClientSource, "contentType.indexOf('text/csv') === -1") && str_contains($reportsClientSource, "response.json().catch") && str_contains($reportsClientSource, 'window.showToast(error.message'), "Report export UI handles server errors instead of downloading error JSON as a report");
$adminSidebarSource = file_get_contents(__DIR__ . '/../admin/includes/adminsidebar.php');
assertTest(str_contains($reportsIndexSource, 'Saved GST Totals') && !str_contains($reportsIndexSource, '5% Textile Rate') && !str_contains($reportsIndexSource, 'GSTR-1 Ready'), "Reports dashboard does not assert an unverified GST rate or filing readiness");
assertTest(str_contains($reportManagerSource, 'GST amount recorded on orders') && !str_contains($reportManagerSource, 'GST Tax Provision (5%)'), "Revenue CSV exports recorded GST without assuming a fixed rate");
assertTest(str_contains($reportManagerSource, 'getProductsPerformanceReport(0)') && !str_contains($reportManagerSource, 'getProductsPerformanceReport(200)'), "Product CSV export requests the complete product set instead of silently stopping at 200");
assertTest(str_contains($reportManagerSource, "getCustomersReport(\$filters['role'] ?? 'all', 0)"), "Customer CSV export requests the complete matching customer set");
assertTest(str_contains($revenueReportSource, 'Demo estimate') && !str_contains($revenueReportSource, '>Disbursed</span>'), "Revenue statement does not present unrecorded expenses as settled or disbursed");
assertTest(str_contains($gstReportSource, 'Recorded Order Tax Summary') && str_contains($gstReportSource, "'gst_amount'") && str_contains($gstReportSource, 'query_error'), "GST report summarizes saved tax fields and exposes query failures");
assertTest(str_contains($gstReportSource, 'window.dtDownloadCsv(') && !str_contains($gstReportSource, 'href="/admin/reports/gst.php?download=recorded_gst'), "Recorded tax CSV uses the shared downloader to show server errors in the page");
assertTest(str_contains($salesReportSource, 'window.dtDownloadCsv(') && !str_contains($salesReportSource, 'href="/api/reports.php?action=export&type=sales'), "Sales channel CSV uses the shared downloader to show server errors in the page");
assertTest(str_contains($revenueReportSource, 'window.dtDownloadCsv(') && !str_contains($revenueReportSource, 'href="/admin/reports/revenue.php?download=pnl'), "Revenue CSV uses the shared downloader to show server errors in the page");
assertTest(str_contains($gstReportSource, 'fulfillment_status') && !str_contains($gstReportSource, 'shipping_state') && !str_contains($gstReportSource, 'order_status'), "GST report query uses fields present in the production orders schema variant");
assertTest(!str_contains($gstReportSource, 'GSTR-1') && !str_contains($gstReportSource, '5007') && !str_contains($gstReportSource, '1.05'), "GST report avoids unsupported filing, HSN, and assumed-rate claims");
assertTest(str_contains($adminGuardSource, "\$relativePath === 'reports/gst.php'") && str_contains($adminGuardSource, "\$_GET['download'] ?? '') === 'recorded_gst'") && str_contains($adminGuardSource, "\$pageAction = 'export'") && str_contains($gstReportSource, 'report_data_unavailable') && str_contains($gstReportSource, 'Export unavailable'), "Recorded tax export uses shared report export permission and reports unavailable source data");
assertTest(str_contains($adminSidebarSource, 'Recorded Order Tax Summary') && !str_contains($adminSidebarSource, 'GST &amp; GSTR-1 Ledger'), "Admin navigation describes the saved tax report without implying filing readiness");

$returnsPdo = new PDO('sqlite::memory:');
$returnsPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$returnsPdo->exec("CREATE TABLE order_returns (id INTEGER PRIMARY KEY, return_number TEXT, order_number TEXT, customer_name TEXT, customer_phone TEXT, return_type TEXT, reason TEXT, status TEXT, items_count INTEGER, refund_amount REAL, courier_partner TEXT, created_at TEXT)");
$returnInsert = $returnsPdo->prepare("INSERT INTO order_returns (return_number, order_number, customer_name, customer_phone, return_type, reason, status, items_count, refund_amount, courier_partner, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, datetime('now'))");
for ($returnIndex = 1; $returnIndex <= 52; $returnIndex++) {
    $returnInsert->execute(['RET-UNIT-' . $returnIndex, 'ORDER-' . $returnIndex, 'Test Customer', '', 'refund', 'fabric_defect', $returnIndex === 1 ? 'refunded' : 'requested', 1, 100, 'Test Courier']);
}
$returnInsert->execute(['RET-UNIT-UNKNOWN', 'ORDER-UNKNOWN', 'Test Customer', '', 'refund', 'new_reason', 'new_status', 1, 100, 'Test Courier']);
putenv('APP_ENV=production');
\DTBrand\Database::setPdo($returnsPdo, false);
$databaseReturns = ReportManager::getReturnsReport();
assertTest(($databaseReturns['data_status'] ?? '') === 'database', "Database-backed return report labels its source");
assertTest(($databaseReturns['total_returns'] ?? 0) === 53 && count($databaseReturns['records'] ?? []) === 50, "Returns report aggregates all cases while listing only the latest 50");
assertTest(count(ReportManager::getReturnsReport(true)['records'] ?? []) === 53, "Full return export mode includes every saved case");
assertTest(($databaseReturns['total_refund_amount'] ?? 0) === 5300.0 && ($databaseReturns['reasons']['fabric_defect']['count'] ?? 0) === 52 && ($databaseReturns['reasons']['other']['count'] ?? 0) === 1, "Return report aggregates recorded amounts and preserves unknown reasons");
assertTest(($databaseReturns['status_breakdown']['requested'] ?? 0) === 51 && ($databaseReturns['status_breakdown']['refunded'] ?? 0) === 1 && ($databaseReturns['status_breakdown']['other'] ?? 0) === 1, "Return status totals include an explicit unknown-status bucket");

\DTBrand\Database::setPdo(new PDO('sqlite::memory:'), false);
$failedReturns = ReportManager::getReturnsReport();
assertTest(($failedReturns['data_status'] ?? '') === 'query_error', "A failed returns query is reported instead of an empty result");
assertTest(($failedReturns['records'] ?? []) === [], "Opt-in demo fixtures do not hide a failed returns query");
putenv('APP_ENV=testing');
\DTBrand\Database::setPdo(null, true);

// --- 17. REST API Endpoints ---
echo "\n--- Group 17: REST API Endpoints ---\n";
$apiActions = [
    'stats', 'sales', 'orders', 'revenue', 'products', 'categories',
    'inventory', 'customers', 'roles', 'role_detail', 'payments',
    'shipping', 'coupons', 'returns'
];

foreach ($apiActions as $act) {
    $cmd = "php " . escapeshellarg(__DIR__ . '/run_api_action.php') . " GET " . escapeshellarg("api/reports.php?action=" . $act);
    $rawOut = shell_exec($cmd);
    $resp = json_decode($rawOut, true);
    assertTest(is_array($resp) && empty($resp['success']) && ($resp['error'] ?? '') === 'unauthorized', "REST API action '$act' rejects a synthetic session without persisted admin authentication");
}

// Test Invalid API Action
$cmdInvalid = "php " . escapeshellarg(__DIR__ . '/run_api_action.php') . " GET " . escapeshellarg("api/reports.php?action=invalid_action_xyz");
$rawOut = shell_exec($cmdInvalid);
$resp = json_decode($rawOut, true);
assertTest(is_array($resp) && empty($resp['success']) && ($resp['error'] ?? '') === 'unauthorized', "REST API rejects unauthenticated requests before dispatching even an invalid action");

echo "\n========================================================================\n";
echo "  TEST SUMMARY: $passed PASSED, $failed FAILED (Total: $testNum)\n";
echo "========================================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
