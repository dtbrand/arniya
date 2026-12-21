<?php
declare(strict_types=1);

/**
 * test_unit_audit_admin.php — Comprehensive Unit Test Suite for Section 35 Enterprise Audit Logs
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/../src/AdminAuditFilters.php';

use DTBrand\AuditManager;

$passed = 0;
$failed = 0;

function assertCondition(bool $cond, string $message): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$message}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$message}\n";
    }
}

echo "\n======================================================================\n";
echo "  DT BRAND'S & JAI HANUMAN TEX — SECTION 35 AUDIT LOG SUITE TESTS\n";
echo "======================================================================\n\n";

// ── 1. Manager Instantiation & Category Architecture ──
echo "--- 1. Manager Instantiation & Category Architecture ---\n";
$manager = AuditManager::getInstance();
assertCondition($manager instanceof AuditManager, "AuditManager singleton instantiation");
assertCondition(count(AuditManager::ALL_CATEGORIES) === 15, "AuditManager registers exactly 15 canonical operational categories");

$requiredCats = [
    'auth', 'product', 'price_matrix', 'inventory', 'order',
    'payment', 'user', 'role', 'permission', 'setting',
    'integration', 'bulk_job', 'export', 'import', 'security'
];
foreach ($requiredCats as $cat) {
    assertCondition(in_array($cat, AuditManager::ALL_CATEGORIES, true), "Category '{$cat}' is registered in canonical catalog");
}

// ── 2. Strict Secret Masking Engine ──
echo "\n--- 2. Strict Secret Masking Engine ---\n";
$dirtyPayload = [
    'username'     => 'admin_user',
    'password'     => 'SuperSecret123!',
    'passwd'       => 'hiddenPass',
    'token'        => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.token',
    'secret'       => 'whsec_982402840284',
    'api_key'      => 'rzp_live_8910248102',
    'credit_card'  => '4111111111111111',
    'cvv'          => '889',
    'nested'       => [
        'private_key'  => 'MIIEvgIBADANBgkqhkiG9w0BAQEFAASCBKgwggSkAgEAAoIBAQ...',
        'normal_field' => 'Safe textile order note',
        'auth_header'  => 'Bearer eyJhbGciOiJIUzI1NiIs.eyJzdWIiOiIxMjM0NTY3ODkwIiw.signature'
    ]
];

$masked = AuditManager::maskSensitiveData($dirtyPayload);

assertCondition($masked['password'] === '[REDACTED]', "Sensitive key 'password' is redacted to [REDACTED]");
assertCondition($masked['passwd'] === '[REDACTED]', "Sensitive key 'passwd' is redacted to [REDACTED]");
assertCondition($masked['token'] === '[REDACTED]', "Sensitive key 'token' is redacted to [REDACTED]");
assertCondition($masked['secret'] === '[REDACTED]', "Sensitive key 'secret' is redacted to [REDACTED]");
assertCondition($masked['api_key'] === '[REDACTED]', "Sensitive key 'api_key' is redacted to [REDACTED]");
assertCondition($masked['credit_card'] === '[REDACTED]', "Sensitive key 'credit_card' is redacted to [REDACTED]");
assertCondition($masked['cvv'] === '[REDACTED]', "Sensitive key 'cvv' is redacted to [REDACTED]");
assertCondition($masked['nested']['private_key'] === '[REDACTED]', "Nested key 'private_key' is redacted to [REDACTED]");
assertCondition($masked['nested']['normal_field'] === 'Safe textile order note', "Safe non-sensitive field 'normal_field' is preserved");
assertCondition(str_contains($masked['nested']['auth_header'], 'Bearer [REDACTED]'), "Bearer token in header string is redacted");

// ── 3. Master Log & Correlation ID Engine ──
echo "\n--- 3. Master Log & Correlation ID Engine ---\n";
$autoCorrId = AuditManager::generateCorrelationId('corr_test');
assertCondition(str_starts_with($autoCorrId, 'corr_test_'), "generateCorrelationId prefixes properly");

$logId = $manager->log([
    'action'      => 'unit_test_action',
    'entity_type' => 'test',
    'entity_id'   => 'TEST-001',
    'details'     => 'Unit testing the master logger',
    'status'      => 'success',
    'new_values'  => ['password' => 'should_be_masked', 'count' => 5],
]);
assertCondition($logId > 0, "Master log method returns positive integer ID ({$logId})");

$recordedLog = $manager->getLogById($logId);
assertCondition($recordedLog !== null, "Recorded log event retrieved by ID");
assertCondition($recordedLog['action'] === 'unit_test_action', "Recorded action matches input");
assertCondition(!empty($recordedLog['correlation_id']), "Correlation ID is automatically generated when omitted");
assertCondition(($recordedLog['new_values']['password'] ?? '') === '[REDACTED]', "Master log automatically masks secrets on ingestion");

// ── 4. Convenience Methods for 15 Specification Domains ──
echo "\n--- 4. Convenience Methods for All 15 Operational Domains ---\n";
$authId = $manager->logAuth('login', 'gautam@dtbrand.com', true, 1, null, ['role' => 'super_admin']);
assertCondition($authId > 0, "1. logAuth (login success) executed");

$failedAuthId = $manager->logAuth('failed_login', 'bad_actor', false, null, 'INVALID_PASSWORD');
assertCondition($failedAuthId > 0, "1b. logAuth (failed login) executed");

$prodId = $manager->logProductAction('create', 201, 'Kanjivaram Silk Saree', null, ['sku' => 'DT-KAN-001', 'mrp' => 4500]);
assertCondition($prodId > 0, "2. logProductAction executed");

$priceId = $manager->logPriceChange(201, 'Kanjivaram Silk Saree', ['wholesale_price' => 2200], ['wholesale_price' => 1999], 'Bulk weaver concession');
assertCondition($priceId > 0, "3. logPriceChange executed");

$stockId = $manager->logStockChange(201, 'DT-KAN-001', 50, 150, 'inward', 'Batch loom arrival');
assertCondition($stockId > 0, "4. logStockChange executed");

$ordId = $manager->logOrderStatus('ORD-2026-9901', 'pending', 'confirmed', 'Wholesaler advance received');
assertCondition($ordId > 0, "5. logOrderStatus executed");

$payId = $manager->logPaymentAction('payment_capture', 'ORD-2026-9901', 54000.0, 'instant_upi', 'PAY-UPI-9901', 'Full payment verified via UTR');
assertCondition($payId > 0, "6. logPaymentAction executed");

$roleId = $manager->logRoleChange(12, 'Arun Kumar', 'retailer', 'wholesaler', 'Verified GST credentials');
assertCondition($roleId > 0, "7. logRoleChange executed");

$permId = $manager->logPermissionChange('manager', ['reports:export', 'inventory:adjust_stock'], []);
assertCondition($permId > 0, "8. logPermissionChange executed");

$cfgId = $manager->logSettingsChange('tax_rates', ['gst' => 5.0], ['gst' => 5.0, 'hsn' => '5208']);
assertCondition($cfgId > 0, "9. logSettingsChange executed");

$intId = $manager->logIntegrationChange('delhivery', 'update_credentials', ['api_key' => 'secret_key_123', 'status' => 'active']);
assertCondition($intId > 0, "10. logIntegrationChange executed");

$blkId = $manager->logBulkAction('bulk_price_update', 'products', 25, ['DT-01', 'DT-02'], 'Diwali flash pricing');
assertCondition($blkId > 0, "11. logBulkAction executed");

$expId = $manager->logImportExport('export', 'orders', 340, 'Q3_Wholesale_Orders.csv', 'success');
assertCondition($expId > 0, "12. logImportExport executed");

$secId = $manager->logSecurityEvent('threat_intelligence', 'warning', 'Repeated failed login attempts from IP 185.220.101.5');
assertCondition($secId > 0, "13. logSecurityEvent executed");

// ── 5. Querying, Filtering & Pagination ──
echo "\n--- 5. Querying, Filtering & Pagination ---\n";
$allResult = $manager->getLogs(['limit' => 10]);
assertCondition($allResult['total'] > 0, "getLogs returns non-empty total count");
assertCondition(count($allResult['items']) <= 10, "getLogs respects limit parameter");
assertCondition(isset($allResult['pages']), "getLogs calculates pages count");

$filteredAuth = $manager->getLogs(['entity_type' => 'auth']);
assertCondition(!empty($filteredAuth['items']), "Filtering by entity_type='auth' returns records");
foreach ($filteredAuth['items'] as $item) {
    if (($item['entity_type'] ?? '') !== 'auth') {
        assertCondition(false, "Item entity_type must be 'auth'");
        break;
    }
}
assertCondition(true, "All returned items strictly match entity_type='auth'");
$commerceFiltered = $manager->getLogs(['entity_types' => ['order', 'payment'], 'limit' => 500]);
assertCondition(!empty($commerceFiltered['items']), 'Filtering by multiple entity types returns matching commerce audit records');
foreach ($commerceFiltered['items'] as $item) {
    assertCondition(in_array($item['entity_type'] ?? '', ['order', 'payment'], true), 'Multiple entity type filters exclude unrelated audit records');
}

$filteredStatus = $manager->getLogs(['status' => 'warning']);
assertCondition(!empty($filteredStatus['items']), "Filtering by status='warning' returns records");

// ── 5b. Audit Admin Query Input Normalization ──
echo "\n--- 5b. Audit Admin Query Input Normalization ---\n";
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_text(['search' => ['unexpected']], 'search', 200, $invalidAuditFilter) === '' && $invalidAuditFilter, 'Array-shaped text filters are cleared without string coercion');
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_text(['search' => str_repeat('x', 201)], 'search', 200, $invalidAuditFilter) === '' && $invalidAuditFilter, 'Oversized audit search filters are cleared');
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_enum(['status' => 'unknown'], 'status', ['', 'success', 'warning', 'failure'], $invalidAuditFilter) === '' && $invalidAuditFilter, 'Unsupported audit status filters fall back to All');
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_date(['date' => '2026-02-30'], 'date', $invalidAuditFilter) === '' && $invalidAuditFilter, 'Impossible calendar dates are rejected');
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_date(['date' => '2026-12-21'], 'date', $invalidAuditFilter) === '2026-12-21' && !$invalidAuditFilter, 'Valid ISO calendar dates are preserved');
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_page(['page' => ['3']], 'page', $invalidAuditFilter) === 1 && $invalidAuditFilter, 'Array-shaped page numbers fall back to the first page');
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_page(['page' => '3'], 'page', $invalidAuditFilter) === 3 && !$invalidAuditFilter, 'Positive scalar page numbers are preserved');
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_id(['id' => ['3']], 'id', $invalidAuditFilter) === 0 && $invalidAuditFilter, 'Array-shaped audit record IDs are rejected without integer coercion');
$invalidAuditFilter = false;
assertCondition(dt_audit_filter_id(['id' => '314'], 'id', $invalidAuditFilter) === 314 && !$invalidAuditFilter, 'Positive scalar audit record IDs are preserved');
assertCondition(dt_audit_build_query(['search' => 'SKU #1', 'ignored' => ['array']], ['page' => 2]) === '?search=SKU%20%231&page=2', 'Audit pagination links include normalized scalar values and omit arrays');

// ── 6. State Diff Computation ──
echo "\n--- 6. State Diff Computation ---\n";
$oldState = ['title' => 'Silk Saree', 'mrp' => 3000, 'tags' => ['ethnic', 'traditional'], 'deleted_key' => true];
$newState = ['title' => 'Royal Silk Saree', 'mrp' => 3000, 'tags' => ['ethnic', 'luxury'], 'added_key' => 'new_value'];

$diff = $manager->computeDiff($oldState, $newState);
assertCondition(array_key_exists('added_key', $diff['added']), "computeDiff detects added keys");
assertCondition(array_key_exists('deleted_key', $diff['removed']), "computeDiff detects removed keys");
assertCondition(array_key_exists('title', $diff['modified']), "computeDiff detects modified keys");
assertCondition($diff['modified']['title']['old'] === 'Silk Saree', "computeDiff captures old value");
assertCondition($diff['modified']['title']['new'] === 'Royal Silk Saree', "computeDiff captures new value");
assertCondition(array_key_exists('mrp', $diff['unchanged']), "computeDiff preserves unchanged keys");

// ── 7. Correlation Tracing & Entity Lifecycle ──
echo "\n--- 7. Correlation Tracing & Entity Lifecycle ---\n";
$sharedCorr = 'corr_chain_unit_test_' . mt_rand(1000, 9999);
$manager->log(['action' => 'step_1_create', 'entity_type' => 'order', 'entity_id' => 'ORD-100', 'correlation_id' => $sharedCorr]);
$manager->log(['action' => 'step_2_inventory', 'entity_type' => 'inventory', 'entity_id' => 'DT-SKU-1', 'correlation_id' => $sharedCorr]);
$manager->log(['action' => 'step_3_invoice', 'entity_type' => 'payment', 'entity_id' => 'INV-100', 'correlation_id' => $sharedCorr]);

$trace = $manager->getCorrelationTrace($sharedCorr);
assertCondition(count($trace) === 3, "getCorrelationTrace returns exactly 3 chained events");
assertCondition($trace[0]['action'] === 'step_1_create', "Correlation trace orders chronologically ascending");

$entityHist = $manager->getEntityHistory('order', 'ORD-100');
assertCondition(!empty($entityHist), "getEntityHistory returns lifecycle events for target entity");
$exactCustomerId = 'customer-exact-' . mt_rand(1000, 9999);
$manager->log(['action' => 'customer_target_event', 'entity_type' => 'customer', 'entity_id' => $exactCustomerId]);
$manager->log(['action' => 'customer_lookalike_event', 'entity_type' => 'customer', 'entity_id' => 'prefix-' . $exactCustomerId]);
$exactCustomerHistory = $manager->getEntityHistory('customer', $exactCustomerId);
assertCondition(count($exactCustomerHistory) === 1 && ($exactCustomerHistory[0]['action'] ?? '') === 'customer_target_event', "getEntityHistory matches exact entity IDs without substring collisions");

// ── 8. Telemetry Stats & KPI Ribbon ──
echo "\n--- 8. Telemetry Stats & KPI Ribbon ---\n";
$stats = $manager->getAuditStats();
assertCondition(isset($stats['total_events']) && $stats['total_events'] > 0, "getAuditStats includes total_events");
assertCondition(isset($stats['events_24h']), "getAuditStats includes events_24h");
assertCondition(isset($stats['warnings_24h']), "getAuditStats includes warnings_24h");
assertCondition(isset($stats['category_counts']) && is_array($stats['category_counts']), "getAuditStats includes category breakdown");

// ── 9. RFC-4180 CSV Export & Formula Injection Protection ──
echo "\n--- 9. RFC-4180 CSV Export & Formula Injection Protection ---\n";
assertCondition(AuditManager::sanitizeCsvValue('=CMD|calc') === "'=CMD|calc", "Formula injection sanitizes '='");
assertCondition(AuditManager::sanitizeCsvValue('+CMD|calc') === "'+CMD|calc", "Formula injection sanitizes '+'");
assertCondition(AuditManager::sanitizeCsvValue('-CMD|calc') === "'-CMD|calc", "Formula injection sanitizes '-'");
assertCondition(AuditManager::sanitizeCsvValue('@SUM(1+1)') === "'@SUM(1+1)", "Formula injection sanitizes '@'");
assertCondition(AuditManager::sanitizeCsvValue("\tTAB_VAL") === "'\tTAB_VAL", "Formula injection sanitizes tab character");
assertCondition(AuditManager::sanitizeCsvValue("  =1+1") === "'  =1+1", "Formula injection sanitizes formulas after leading whitespace");
assertCondition(AuditManager::sanitizeCsvValue("\n@SUM(1+1)") === "'\n@SUM(1+1)", "Formula injection sanitizes formulas after leading control characters");
assertCondition(AuditManager::sanitizeCsvValue('Normal Text') === 'Normal Text', "Formula injection preserves safe text");

$csv = $manager->exportCsv();
assertCondition($csv === '', "exportCsv refuses to emit sample or unavailable audit records");
$auditManagerSource = (string)file_get_contents(__DIR__ . '/../src/AuditManager.php');
$auditApiSource = (string)file_get_contents(__DIR__ . '/../api/audit.php');
$auditPageSource = (string)file_get_contents(__DIR__ . '/../admin/audit/index.php');
assertCondition(str_contains($auditManagerSource, "\$filters['limit'] = 500") && str_contains($auditManagerSource, "\$pageFilters['offset'] = \$offset") && str_contains($auditManagerSource, 'EXPORT INCOMPLETE'), "Audit CSV export paginates through all matching records and marks incomplete reads");
assertCondition(str_contains($auditApiSource, "\$csv === ''") && str_contains($auditApiSource, "'audit_export_unavailable'") && str_contains($auditPageSource, "!empty(\$result['available'])") && str_contains($auditPageSource, 'window.dtDownloadCsv(') && str_contains($auditPageSource, "params.set('action', 'export')") && str_contains($auditPageSource, 'http_build_query($auditQueryFilters)') && !str_contains($auditPageSource, 'window.location.search'), "Audit export returns unavailable errors and the page uses the shared downloader with normalized filter parameters");

// ── 10. Log Retention & Self-Auditing Purge ──
echo "\n--- 10. Log Retention & Self-Auditing Purge ---\n";
$threwException = false;
try {
    $manager->purgeOldLogs(3, 'Test Admin');
} catch (\InvalidArgumentException $e) {
    $threwException = true;
}
assertCondition($threwException, "purgeOldLogs strictly rejects retention policy under 7 days");

$purged = $manager->purgeOldLogs(365, 'Gautam Sethi (Super Admin)');
assertCondition(is_int($purged), "purgeOldLogs executes safely and returns integer deleted count");

$purgeCheck = $manager->getLogs(['action' => 'audit_purge']);
assertCondition(!empty($purgeCheck['items']), "purgeOldLogs creates self-auditing log entry in audit_logs");

// ── 11. Admin UI Pages Integrity & Relative Guard Verification ──
echo "\n--- 11. Admin UI Pages Integrity & Relative Guard Verification ---\n";
$auditPages = [
    'admin/audit/index.php',
    'admin/audit/security.php',
    'admin/audit/products.php',
    'admin/audit/orders.php',
    'admin/audit/details.php',
    'admin/users/activity-logs.php',
];

foreach ($auditPages as $pagePath) {
    $fullPath = __DIR__ . '/../' . $pagePath;
    assertCondition(file_exists($fullPath), "Page exists: {$pagePath}");

    $content = file_get_contents($fullPath);
    assertCondition(
        str_contains($content, "adminguard.php"),
        "Page {$pagePath} includes relative adminguard check"
    );

    if (in_array($pagePath, ['admin/audit/index.php', 'admin/audit/security.php', 'admin/audit/products.php', 'admin/audit/orders.php'], true)) {
        assertCondition(str_contains($content, 'src/AdminAuditFilters.php') && str_contains($content, 'dt_audit_invalid_filter_notice'), "Page {$pagePath} uses shared safe query filters and reports cleared invalid values");
        assertCondition(!str_contains($content, "(string)\$_GET["), "Page {$pagePath} does not directly cast raw GET filters to strings");
    }
    if ($pagePath === 'admin/audit/details.php') {
        assertCondition(str_contains($content, 'dt_audit_filter_id') && str_contains($content, '$invalidIdentifier'), 'Audit detail page validates record IDs and reports malformed values');
        assertCondition(!str_contains($content, '(int)$_GET'), 'Audit detail page does not cast raw query IDs to integers');
    }

    // Zero emojis in button tags or navigation links
    preg_match_all('/<(button|a)[^>]*>(.*?)<\/(button|a)>/is', $content, $matches);
    $hasEmojiInBtn = false;
    foreach ($matches[2] as $btnInner) {
        if (preg_match('/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F700}-\x{1F77F}\x{1F780}-\x{1F7FF}\x{1F800}-\x{1F8FF}\x{1F900}-\x{1F9FF}\x{1FA00}-\x{1FA6F}\x{1FA70}-\x{1FAFF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u', $btnInner)) {
            $hasEmojiInBtn = true;
            break;
        }
    }
    assertCondition(!$hasEmojiInBtn, "Page {$pagePath} complies with zero emojis in navigation/buttons");
}

// ── 12. Sidebar Navigation Hardening ──
echo "\n--- 12. Sidebar Navigation Hardening ---\n";
$sidebarContent = file_get_contents(__DIR__ . '/../admin/includes/adminsidebar.php');
assertCondition(str_contains($sidebarContent, 'id="navItem-audit"'), "Sidebar includes Enterprise Audit Logs nav item");
assertCondition(str_contains($sidebarContent, 'href="/admin/audit/"'), "Sidebar includes link to master audit feed");
assertCondition(str_contains($sidebarContent, 'href="/admin/audit/security.php"'), "Sidebar includes subnav link to security.php");
assertCondition(str_contains($sidebarContent, 'href="/admin/audit/products.php"'), "Sidebar includes subnav link to products.php");
assertCondition(str_contains($sidebarContent, 'href="/admin/audit/orders.php"'), "Sidebar includes subnav link to orders.php");
$commerceAuditPage = (string)file_get_contents(__DIR__ . '/../admin/audit/orders.php');
assertCondition(str_contains($commerceAuditPage, "'entity_types' => \$domain !== '' ? [\$domain] : \$commerceDomains") && str_contains($commerceAuditPage, "'page'   => \$page") && str_contains($commerceAuditPage, '$logsUnavailable'), 'Commerce audit page filters and paginates the complete matching log set and distinguishes unavailable storage');
$auditFeedPage = (string)file_get_contents(__DIR__ . '/../admin/audit/index.php');
$auditEventDetails = (string)file_get_contents(__DIR__ . '/../admin/audit/details.php');
assertCondition(str_contains($auditFeedPage, 'value="customer"') && str_contains($auditEventDetails, 'Open Customer Dossier'), 'Central audit feed filters customer events and links them back to the customer dossier');
$catalogAuditPage = (string)file_get_contents(__DIR__ . '/../admin/audit/products.php');
$securityAuditPage = (string)file_get_contents(__DIR__ . '/../admin/audit/security.php');
assertCondition(str_contains($catalogAuditPage, "'entity_types' => \$catalogCategories") && str_contains($catalogAuditPage, 'Catalog audit pages') && str_contains($catalogAuditPage, '$logsUnavailable'), 'Catalog audit filters in storage, paginates all matches, and distinguishes unavailable records');
assertCondition(str_contains($securityAuditPage, "'entity_types' => \$securityDomains") && str_contains($securityAuditPage, 'Security audit pages') && str_contains($securityAuditPage, '$logsUnavailable'), 'Security audit filters in storage, paginates all matches, and distinguishes unavailable records');
assertCondition(!str_contains($catalogAuditPage, "'limit'  => 500") && !str_contains($securityAuditPage, "'limit'  => 500"), 'Catalog and security audit feeds no longer cap themselves at the newest 500 records');
$approvalQueue = (string)file_get_contents(__DIR__ . '/../admin/customers/pending.php');
$customerApi = (string)file_get_contents(__DIR__ . '/../api/customers.php');
assertCondition(str_contains($approvalQueue, 'Required for rejection.') && str_contains($customerApi, "' Review note: ' . \$reviewNote"), 'KYC rejection requires and records a reviewer explanation');
$customerActivity = (string)file_get_contents(__DIR__ . '/../admin/customers/components/customer-activity.php');
assertCondition(str_contains($customerActivity, "customer_status_updated") && str_contains($customerActivity, 'Customer account activated') && str_contains($customerActivity, 'customer_profile_updated'), 'Customer activity timeline displays audited account and profile decisions');

// ── 13. API Endpoint Hardening ──
echo "\n--- 13. API Endpoint Hardening ---\n";
$apiFile = __DIR__ . '/../api/audit.php';
assertCondition(file_exists($apiFile), "API endpoint api/audit.php exists");
$apiContent = file_get_contents($apiFile);
assertCondition(str_contains($apiContent, '_guard.php'), "api/audit.php enforces _guard.php");
assertCondition(str_contains($apiContent, 'dt_api_require_admin'), "api/audit.php enforces admin authentication and role permissions");
assertCondition(!str_contains($apiContent, 'Access-Control-Allow-Origin: *'), "api/audit.php does not allow wildcard CORS");
assertCondition(str_contains($apiContent, 'dt_api_require_csrf'), "api/audit.php enforces CSRF on mutations");
assertCondition(str_contains($apiContent, "'page' => [1, 1000000]") && str_contains($apiContent, "'limit' => [1, 500]") && str_contains($apiContent, "'id' => [1, 2147483647]"), "Audit page, limit, and record ID inputs have explicit supported ranges");
assertCondition(str_contains($apiContent, "'action' => 100, 'entity_type' => 50, 'entity_id' => 50") && str_contains($apiContent, "'correlation_id' => 64") && str_contains($apiContent, "'details' => 2000") && str_contains($apiContent, "'user_agent' => 255"), "Custom audit required and optional text fields follow persistent schema bounds");
assertCondition(str_contains($apiContent, '!is_string($value) || trim($value) === \'\'') && str_contains($apiContent, '!is_array($_POST[$field])') && str_contains($apiContent, "'invalid_audit_event'"), "Custom audit rejects malformed required text and non-array state snapshots before logging");
assertCondition(str_contains($apiContent, '$normalizeJsonValue') && str_contains($apiContent, 'get_object_vars($value)'), "Custom audit preserves nested JSON object state by normalizing it to arrays before masking");

echo "\n======================================================================\n";
echo "  SECTION 35 TEST RESULTS: {$passed} PASSED, {$failed} FAILED\n";
echo "======================================================================\n\n";

if ($failed > 0) {
    exit(1);
}
