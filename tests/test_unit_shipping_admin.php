<?php
/**
 * test_unit_shipping_admin.php — Comprehensive Unit Verification for Section 27 (Shipping Admin)
 * DT Brand's & Jai Hanuman Tex — Surat Logistics Depot
 */

require_once __DIR__ . '/../src/DispatchOriginSettings.php';
require_once __DIR__ . '/_sqlite_compat.php';

use DTBrand\DispatchOriginSettings;

$testsPassed = 0;
$testsFailed = 0;

function dt_assert(string $desc, bool $condition, string $details = '') {
    global $testsPassed, $testsFailed;
    if ($condition) {
        $testsPassed++;
        echo "  [PASS] {$desc}\n";
    } else {
        $testsFailed++;
        echo "  [FAIL] {$desc} — {$details}\n";
    }
}

echo "========================================================================\n";
echo "  DT BRAND'S SECTION 27: SHIPPING ADMIN & LOGISTICS VERIFICATION SUITE\n";
echo "========================================================================\n\n";

// ── TEST 1: Pincode Validation Without Invented Carrier Availability ──
echo "1. Testing PIN Format Validation and Honest Carrier Availability...\n";

function isValidIndianPinFormat(string $pincode): bool {
    return preg_match('/^[1-9][0-9]{5}$/', $pincode) === 1;
}

dt_assert("Six-digit numeric PIN format is accepted", isValidIndianPinFormat('395002'));
dt_assert("PIN starting with zero is rejected", !isValidIndianPinFormat('012345'));
dt_assert("PIN shorter than six digits is rejected", !isValidIndianPinFormat('3950'));
dt_assert("Non-numeric PIN is rejected", !isValidIndianPinFormat('ABCDEF'));

$shippingApiForRates = file_get_contents(__DIR__ . '/../api/shipping.php');
$zonesPageForPin = file_get_contents(__DIR__ . '/../admin/shipping/zones.php');
dt_assert("PIN endpoint reports serviceability as unknown without a live connector",
    strpos($shippingApiForRates, "'serviceability_status' => 'not_checked'") !== false
        && strpos($shippingApiForRates, "'serviceable' => null") !== false
        && strpos($shippingApiForRates, "'estimated_days' => null") !== false
        && strpos($shippingApiForRates, "'serviceable' => true") === false
);
dt_assert("PIN checker UI does not claim courier serviceability or delivery SLA",
    strpos($zonesPageForPin, 'data.message ||') !== false
        && strpos($zonesPageForPin, 'Serviceable:') === false
        && strpos($zonesPageForPin, 'Live Route Engine') === false
);
$productPageForDelivery = file_get_contents(__DIR__ . '/../product.php');
$productJsForDelivery = file_get_contents(__DIR__ . '/../assets/js/singleproduct.js');
dt_assert("Product page and WhatsApp order request make no unsupported delivery/COD promises",
    strpos($productJsForDelivery, 'We have not checked delivery serviceability for') !== false
        && strpos($productJsForDelivery, '24–48 hours') === false
        && strpos($productJsForDelivery, '3–5 working days') === false
        && strpos($productPageForDelivery, '19,000+ Indian pincodes') === false
        && strpos($productPageForDelivery, 'Free Delivery (3–5 Days)') === false
        && strpos($productPageForDelivery, '7-Day Fast Doorstep Exchange') === false
        && strpos($productPageForDelivery, 'Request Cash on Delivery') !== false
        && strpos($productPageForDelivery, 'Send Order Request on WhatsApp') !== false
);

// ── TEST 2: No Fabricated Carrier Pricing or Rate Matrix ──
echo "\n2. Testing Carrier Rate Fail-Closed Behavior...\n";
dt_assert("Carrier rate calculation refuses to fabricate a live quote",
    strpos($shippingApiForRates, 'if ($action === \'calculate_rates\')') !== false
        && strpos($shippingApiForRates, 'http_response_code(501)') !== false
        && strpos($shippingApiForRates, 'no live carrier connector is configured') !== false
);
dt_assert("Rate matrix API has no hardcoded sample slabs",
    strpos($shippingApiForRates, '$defaultSlabs') === false
        && strpos($shippingApiForRates, '\'success\' => true, \'rates\' => $slabs') !== false
);
dt_assert("Zone list API requires admin access and returns only saved database rows",
    strpos($shippingApiForRates, '$defaultZones') === false
        && strpos($shippingApiForRates, "dt_api_require_admin('view shipping zones')") !== false
        && strpos($shippingApiForRates, '\'zones\' => $zones') !== false
);
dt_assert("Zone and rate mutations fail closed when persistence is unavailable",
    strpos($shippingApiForRates, 'no zone was saved') !== false
        && strpos($shippingApiForRates, 'no rates were saved') !== false
        && strpos($shippingApiForRates, 'saved (mock mode)') === false
        && strpos($shippingApiForRates, 'validated and saved.') === false
);
$ratesAdminContent = file_get_contents(__DIR__ . '/../admin/shipping/rates.php');
$zonesAdminContent = file_get_contents(__DIR__ . '/../admin/shipping/zones.php');
dt_assert("Rate admin screen does not claim rates are applied at checkout or show invented slabs",
    strpos($ratesAdminContent, '$defaultSlabs') === false
        && strpos($ratesAdminContent, 'Active at Checkout') === false
        && strpos($ratesAdminContent, 'not applied at checkout') !== false
        && strpos($ratesAdminContent, 'No active rate rules are configured.') !== false
        && strpos($ratesAdminContent, 'max="10000000" step="0.01"') !== false
        && strpos($ratesAdminContent, 'max="99999999.99" step="0.01"') !== false
);
dt_assert("Saving rate values preserves city mappings while coverage summaries show state and pincode data",
    strpos($ratesAdminContent, "'city_names' => (string)") !== false
        && strpos($ratesAdminContent, "'state_names'] ?? '')") !== false
        && strpos($ratesAdminContent, "'pincode_prefixes'] ?? '')") !== false
        && strpos($ratesAdminContent, 'htmlspecialchars($s[\'city_names\'] ?? \'\')') !== false
);
dt_assert("Zones screen has no default pricing/coverage fixture and labels serviceability unavailable",
    strpos($zonesAdminContent, '$defaultZones') === false
        && strpos($zonesAdminContent, '19,000+ Codes') === false
        && strpos($zonesAdminContent, 'Live Route Engine') === false
        && strpos($zonesAdminContent, 'Carrier check unavailable') !== false
        && strpos($zonesAdminContent, 'max="99999999.99" step="0.01"') !== false
);
dt_assert("Zone edits preserve active state and offer an explicit rate-matrix state control",
    strpos($zonesAdminContent, 'id="zActive"') !== false
        && strpos($zonesAdminContent, "Number(z.is_active) === 1 ? '1' : '0'") !== false
        && strpos($zonesAdminContent, "is_active: document.getElementById('zActive').value") !== false
        && strpos($zonesAdminContent, 'is_active: 1') === false
        && strpos($zonesAdminContent, 'Rate Matrix State') !== false
);

// ── TEST 3: Zero Provider Secret Exposure Audit ──
echo "\n3. Testing Zero Provider Secret Exposure (Section 27 Mandate)...\n";

$methodsContent = file_get_contents(__DIR__ . '/../admin/shipping/methods.php');
dt_assert("methods.php does not contain raw API secret values in HTML",
    strpos($methodsContent, 'sk_live') === false &&
    strpos($methodsContent, 'api_secret_key_123') === false &&
    strpos($methodsContent, '[REDACTED_SECRET]') === false
);

dt_assert("methods.php indicates that provider credentials are not configured",
    strpos($methodsContent, 'Not configured') !== false
);

dt_assert("methods.php displays Connection Status",
    strpos($methodsContent, 'Connection Status') !== false
);

dt_assert("methods.php displays Last Successful Call timestamp",
    strpos($methodsContent, 'Last Successful Call') !== false
);

dt_assert("methods.php displays Last Error",
    strpos($methodsContent, 'Last Error') !== false
);

dt_assert("methods.php marks carrier test action unavailable without a live connector",
    strpos($methodsContent, 'Connector unavailable') !== false
        && strpos($methodsContent, 'Live carrier connector is not implemented') !== false
);

// ── TEST 4: Internal Address Sheet Does Not Pretend to Be a Carrier Label ──
echo "\n4. Testing Internal Address Sheet Data Integrity...\n";

$labelsContent = file_get_contents(__DIR__ . '/../admin/shipping/labels.php');
$shippingSettingsContent = file_get_contents(__DIR__ . '/../admin/settings/shipping.php');
$orderActionsContent = file_get_contents(__DIR__ . '/../admin/orders/components/order-actions.php');
$carrierInputMatches = [];
preg_match('/<input\b(?=[^>]*\bid="modalCarrierSelect")[^>]*>/s', $orderActionsContent, $carrierInputMatches);
$carrierInputMarkup = $carrierInputMatches[0] ?? '';
$carrierInputHasValue = $carrierInputMarkup !== '' && preg_match('/\bvalue\s*=/', $carrierInputMarkup) === 1;
dt_assert("labels.php renders the saved dispatch origin through the shared settings loader",
    strpos($labelsContent, 'DispatchOriginSettings::load') !== false
        && strpos($labelsContent, 'htmlspecialchars($sellerAddress, ENT_QUOTES, \'UTF-8\')') !== false
);
dt_assert('generate_label API returns the same saved origin as the printable shipment sheet',
    str_contains($shippingApiForRates, 'DispatchOriginSettings::load($pdo')
        && str_contains($shippingApiForRates, "'address' => \$dispatchOrigin['address']")
        && str_contains($shippingApiForRates, "'company' => \$dispatchOrigin['name']")
);
$dispatchSettingsPdo = dt_test_sqlite_pdo();
$dispatchSettingsPdo->exec('CREATE TABLE settings (key_name TEXT PRIMARY KEY, value TEXT)');
$dispatchSettingsPdo->exec("INSERT INTO settings (key_name, value) VALUES
    ('warehouse_address', 'Unit 8, Textile Market'),
    ('warehouse_city', 'Surat'),
    ('warehouse_state', 'Gujarat'),
    ('warehouse_pincode', '395002')");
$dispatchOrigin = DispatchOriginSettings::load($dispatchSettingsPdo, [
    'name' => 'DT Brands',
    'address' => 'Environment fallback address',
    'gstin' => 'Not configured',
    'phone' => 'Not configured'
]);
dt_assert('Saved dispatch address, city, state, and valid PIN are used on the address sheet',
    $dispatchOrigin['address'] === "Unit 8, Textile Market\nSurat, Gujarat\nPIN: 395002"
);
$dispatchSettingsPdo->exec('DELETE FROM settings');
$dispatchSettingsPdo->exec("INSERT INTO settings (key_name, value) VALUES
    ('warehouse_city', 'Surat'),
    ('warehouse_pincode', '395002')");
$environmentDispatchOrigin = DispatchOriginSettings::load($dispatchSettingsPdo, [
    'address' => 'Environment fallback address'
]);
dt_assert('Environment dispatch address remains the fallback until a saved warehouse street address exists',
    $environmentDispatchOrigin['address'] === 'Environment fallback address'
);
$dispatchSettingsPdo->exec('DELETE FROM settings');
$dispatchSettingsPdo->exec("INSERT INTO settings (key_name, value) VALUES
    ('warehouse_address', 'Unit 8, Textile Market'),
    ('warehouse_pincode', '012345')");
$invalidPinDispatchOrigin = DispatchOriginSettings::load($dispatchSettingsPdo);
dt_assert('An invalid saved PIN is omitted from the printed dispatch address',
    $invalidPinDispatchOrigin['address'] === 'Unit 8, Textile Market'
);
dt_assert('Preferred courier setting is shown only as an escaped admin suggestion, not as an actual booking',
    str_contains($shippingSettingsContent, 'Preferred Courier Suggestion')
        && str_contains($shippingSettingsContent, 'no shipment is booked automatically')
        && str_contains($orderActionsContent, "execute(['default_courier'])")
        && str_contains($orderActionsContent, 'htmlspecialchars($preferredCourier, ENT_QUOTES, \'UTF-8\')')
        && str_contains($orderActionsContent, 'this app does not book shipments')
        && !$carrierInputHasValue
);
dt_assert("labels.php identifies an internal sheet, not a carrier label",
    strpos($labelsContent, 'NOT A CARRIER LABEL') !== false
);
dt_assert("labels.php does not invent AWBs, barcode art, or seller identity",
    strpos($labelsContent, 'md5($orderNum)') === false
        && strpos($labelsContent, 'dt-barcode-sim') === false
        && strpos($labelsContent, '24AAACD1234F1Z8') === false
);
dt_assert("labels.php disables printing when no saved order is selected",
    strpos($labelsContent, '$selectedOrder ? \'\' : \'disabled\'') !== false
);
dt_assert("labels.php distinguishes demo, empty, unavailable, and failed order reads",
    strpos($labelsContent, "'demo'") !== false
        && strpos($labelsContent, "'empty'") !== false
        && strpos($labelsContent, "'unavailable'") !== false
        && strpos($labelsContent, "'query_error'") !== false
        && strpos($labelsContent, 'An empty list cannot be confirmed') !== false
);
dt_assert("labels.php bounds the order selector and explains its latest-50 scope",
    strpos($labelsContent, 'strlen($rawOrderId) <= 100') !== false
        && strpos($labelsContent, 'latest 50 saved orders') !== false
        && strpos($labelsContent, '$orderSelectionMissing') !== false
);

// ── TEST 5: Delivery Exceptions & NDR Hub ──
echo "\n5. Testing Delivery Exceptions & NDR Workflow...\n";

$exceptionsContent = file_get_contents(__DIR__ . '/../admin/shipping/exceptions.php');
$shippingApiContent = file_get_contents(__DIR__ . '/../api/shipping.php');
dt_assert("exceptions.php contains Non-Delivery Reports table",
    strpos($exceptionsContent, 'Non-Delivery Reports &amp; Escalations') !== false
);

dt_assert("exceptions.php provides WhatsApp customer contact trigger",
    strpos($exceptionsContent, 'api.whatsapp.com/send') !== false
);

dt_assert("exceptions.php contains Re-Attempt / RTO resolution modal",
    strpos($exceptionsContent, 'dtResolveModal') !== false && strpos($exceptionsContent, 'RE_ATTEMPT_SCHEDULED') !== false
);
dt_assert("NDR admin page does not invent sample customer/order exception records",
    strpos($exceptionsContent, 'DT-2026-9042') === false
        && strpos($exceptionsContent, 'DELH9824001928') === false
        && strpos($exceptionsContent, 'exceptionsAvailable') !== false
        && strpos($exceptionsContent, 'No delivery exceptions have been recorded.') !== false
);
dt_assert("NDR KPI values distinguish unreadable storage from a verified empty ledger",
    strpos($exceptionsContent, "'Unavailable'") !== false
        && strpos($exceptionsContent, 'query_error') !== false
        && strpos($exceptionsContent, 'latest 50') !== false
        && strpos($exceptionsContent, 'Verified Customer Received') === false
        && strpos($exceptionsContent, 'Marked resolved in this ledger') !== false
);
dt_assert("NDR API returns only saved rows and reports unavailable storage honestly",
    strpos($shippingApiContent, 'DT-2026-9042') === false
        && strpos($shippingApiContent, 'DELH9824001928') === false
        && strpos($shippingApiContent, 'Shipping exception storage is unavailable.') !== false
);
dt_assert("NDR resolution rejects invalid statuses and does not claim success without persistence",
    strpos($shippingApiContent, "['RE_ATTEMPT_SCHEDULED', 'RTO_IN_TRANSIT', 'RESOLVED']") !== false
        && strpos($shippingApiContent, 'no update was saved') !== false
        && strpos($shippingApiContent, 'Delivery exception was not found.') !== false
        && strpos($shippingApiContent, 'Delivery exception could not be saved.') !== false
);

// ── TEST 6: Dual Relative Adminguard Fallback Verification ──
echo "\n6. Testing Dual Relative Adminguard Fallback on All Shipping Admin Files...\n";

$shippingFiles = [
    'admin/shipping/index.php',
    'admin/shipping/methods.php',
    'admin/shipping/rates.php',
    'admin/shipping/tracking.php',
    'admin/shipping/zones.php',
    'admin/shipping/labels.php',
    'admin/shipping/exceptions.php',
    'admin/shipping/audit.php'
];

foreach ($shippingFiles as $relPath) {
    $fullPath = __DIR__ . '/../' . $relPath;
    dt_assert("File exists: {$relPath}", file_exists($fullPath));
    $content = file_get_contents($fullPath);
    $hasGuard = (strpos($content, 'adminguard.php') !== false) &&
                (strpos($content, '__DIR__') !== false);
    dt_assert("Dual relative adminguard fallback present in {$relPath}", $hasGuard);
}

// ── TEST 7: Zero Emojis in Buttons/Navigation & 100% Rupee Standard ──
echo "\n7. Testing Zero Emojis and Indian Rupee Vector SVG Standards...\n";

$hasEmojiPattern = '/[\x{1F300}-\x{1F64F}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u';

foreach ($shippingFiles as $relPath) {
    $content = file_get_contents(__DIR__ . '/../' . $relPath);
    // Check for emojis inside buttons or links
    preg_match_all('/<(button|a)[^>]*>(.*?)<\/(button|a)>/is', $content, $matches);
    $foundEmoji = false;
    foreach ($matches[2] as $inner) {
        if (preg_match($hasEmojiPattern, $inner)) {
            $foundEmoji = true;
            break;
        }
    }
    dt_assert("Zero emojis in buttons/links for {$relPath}", !$foundEmoji);
}

// Check Indian Rupee SVG is used where pricing appears
$ratesContent = file_get_contents(__DIR__ . '/../admin/shipping/rates.php');
dt_assert("rates.php uses Indian Rupee (₹) vector SVG",
    strpos($ratesContent, '<path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path>') !== false
);

dt_assert("rates.php does not use dollar sign for pricing display",
    strpos($ratesContent, '$ ') === false && strpos($ratesContent, '$$') === false
);

// ── TEST 8: No Fabricated Carrier Health, Tracking, Labels, or Audit Events ──
echo "\n8. Testing Honest Carrier Integration and Saved Tracking Data...\n";
$shippingApi = file_get_contents(__DIR__ . '/../api/shipping.php');
$trackingBranch = strstr($shippingApi, '// ── 5. TRACK SAVED AWB STATUS');
$trackingBranch = $trackingBranch !== false ? strstr($trackingBranch, '// ── 6. GET GEOGRAPHIC', true) : false;
$carrierMethods = file_get_contents(__DIR__ . '/../admin/shipping/methods.php');
$shippingDashboard = file_get_contents(__DIR__ . '/../admin/shipping/index.php');
dt_assert("Shipping order CSV uses the shared downloader to surface export errors",
    strpos($shippingDashboard, 'window.dtDownloadCsv(') !== false
        && strpos($shippingDashboard, 'href="/admin/orders/export.php?download=1&format=csv"') === false
);
$trackingPage = file_get_contents(__DIR__ . '/../admin/shipping/tracking.php');
$shippingAuditPage = file_get_contents(__DIR__ . '/../admin/shipping/audit.php');
dt_assert("Carrier health test does not manufacture latency or operational success",
    strpos($shippingApi, "http_response_code(501)") !== false
        && strpos($shippingApi, "No connection test was performed.") !== false
        && strpos($shippingApi, "mt_rand(42, 98)") === false
);
dt_assert("Tracking response is marked as saved-order status, not carrier live tracking",
    $trackingBranch !== false
        && strpos($trackingBranch, "'tracking_source' => 'saved_order_status'") !== false
        && strpos($trackingBranch, "'carrier_live_tracking' => false") !== false
        && strpos($trackingBranch, "strtotime('-2 days')") === false
);
dt_assert("Tracking API uses the legacy-compatible status-history reader and reports its availability",
    strpos($trackingBranch, '\\DTBrand\\ShippingTracking::readStatusEvents') !== false
        && strpos($trackingBranch, "'status_history_available' => \$history['available']") !== false
);
dt_assert("Tracking API no longer hard-codes the newer history column or newest-first order",
    strpos($trackingBranch, 'SELECT new_status, created_at') === false
        && strpos($trackingBranch, 'ORDER BY id DESC') === false
);
dt_assert("Shipping address sheet no longer invents AWBs, addresses, or barcode data",
    strpos($shippingApi, "'carrier_label_generated' => false") !== false
        && strpos($shippingApi, "'barcode_svg_text' => null") !== false
        && strpos($shippingApi, "'Boutique Client'") === false
        && strpos($shippingApi, "rand(1000000000") === false
);
dt_assert("Carrier admin screen does not show fabricated operational timestamps or credentials",
    strpos($carrierMethods, "'connection_status' => 'Operational'") === false
        && strpos($carrierMethods, "'DELHIVERY_PROD'") === false
        && strpos($carrierMethods, "No live connector is implemented.") !== false
);
dt_assert("Shipping audit page contains no sample audit events",
    strpos($shippingAuditPage, "DELH9824001928") === false
        && strpos($shippingAuditPage, "Safe diagnostic ping successful") === false
        && strpos($shippingAuditPage, "No shipping audit events have been recorded.") !== false
);
dt_assert("Shipping dashboard does not invent AWBs, courier names, SLA, or fallback counts",
    strpos($shippingDashboard, 'md5($sh[\'id\'] ?? 1)') === false
        && strpos($shippingDashboard, 'Direct Customer') === false
        && strpos($shippingDashboard, '2.8 Days') === false
        && strpos($shippingDashboard, 'max(1,') === false
        && strpos($shippingDashboard, 'Carrier integrations not connected') !== false
        && strpos($shippingDashboard, 'no sample shipments are shown.') !== false
);
dt_assert("Shipping dashboard uses saved tracking identifiers only for external carrier links",
    strpos($shippingDashboard, '$trackingRecorded') !== false
        && strpos($shippingDashboard, 'No carrier link') !== false
        && strpos($shippingDashboard, 'Saved Status') !== false
);
dt_assert("Tracking hub does not invent AWBs, carrier, location, or delivery status for unknown searches",
    strpos($trackingPage, 'TRK-STANDBY') === false
        && strpos($trackingPage, 'Direct Customer') === false
        && strpos($trackingPage, 'Surat Central Depot') === false
        && strpos($trackingPage, 'renderTelemetry({') === false
        && strpos($trackingPage, 'No match in the latest <?= (int)$trackingOrderLimit ?> non-cancelled orders.') !== false
        && strpos($trackingPage, '$trackingOrderLimit = 100;') !== false
        && strpos($trackingPage, 'latest <?= (int)$trackingOrderLimit ?> non-cancelled orders; use the order list to find older records.') !== false
);
dt_assert("Tracking hub identifies saved status only and requires real tracking data before dispatch",
    strpos($trackingPage, 'No live carrier feed is connected.') !== false
        && strpos($trackingPage, 'Carrier live tracking unavailable') !== false
        && strpos($trackingPage, 'Save a carrier-issued AWB and carrier name') !== false
        && strpos($trackingPage, 'Not recorded') !== false
        && strpos($trackingPage, 'PhoneNumber::normalizeIndianMobile') !== false
        && strpos($trackingPage, 'substr(preg_replace') === false
);
dt_assert("Tracking hub excludes orders cancelled in either saved status field",
    strpos($trackingPage, "LOWER(COALESCE(o.fulfillment_status, '')) != 'cancelled'") !== false
        && strpos($trackingPage, "LOWER(COALESCE(o.order_status, '')) != 'cancelled'") !== false
        && strpos($trackingPage, "COALESCE(NULLIF(TRIM(c.phone), ''), o.customer_phone)") !== false
);
dt_assert("Tracking dashboard links select their requested saved order on page load",
    strpos($trackingPage, 'ShippingTracking::resolveInitialOrderSelection') !== false
        && strpos($trackingPage, 'window.DT_SHIPPING_INITIAL_SELECTION') !== false
        && strpos($trackingPage, 'initialSelection.order_id') !== false
        && strpos($trackingPage, "clearTrackingDossier('No saved order matches the requested tracking link')") !== false
        && strpos($shippingDashboard, 'tracking.php?order_id=<?= $orderId ?>&awb=') !== false
);
dt_assert("A failed tracking lookup clears the previous order dossier and disables status actions",
    strpos($trackingPage, 'function clearTrackingDossier(message)') !== false
        && strpos($trackingPage, "clearTrackingDossier('No saved order matches this AWB or order number')") !== false
        && strpos($trackingPage, "button.disabled = true") !== false
        && strpos($trackingPage, "href = '/admin/orders/'") !== false
);

// ── TEST 9: Shipment Manifest and Carrier Setup Truthfulness ──
echo "\n9. Testing Shipment Manifest and Carrier Setup Truthfulness...\n";
$shippingApiForManifest = file_get_contents(__DIR__ . '/../api/shipping.php');
$manifestStart = strpos($shippingApiForManifest, "if (\$action === 'get_shipments')");
$manifestEnd = strpos($shippingApiForManifest, "if (\$action === 'get_exceptions')", $manifestStart);
$manifestBlock = $manifestStart !== false && $manifestEnd !== false
    ? substr($shippingApiForManifest, $manifestStart, $manifestEnd - $manifestStart)
    : '';
dt_assert("Shipment manifest has no mock-order fallback for a valid empty result",
    $manifestBlock !== ''
        && strpos($manifestBlock, "OrderManager::getAll()") === false
        && strpos($manifestBlock, "'success' => false") !== false
        && strpos($manifestBlock, "'shipments' => []") !== false
);
dt_assert("In-transit filter does not classify processing orders as shipped",
    $manifestBlock !== ''
        && strpos($manifestBlock, "order_status IN ('shipped', 'in_transit', 'dispatched')") !== false
        && strpos($manifestBlock, "order_status IN ('shipped', 'in_transit', 'processing')") === false
);
$carrierStart = strpos($shippingApiForManifest, "if (\$action === 'get_carriers')");
$carrierEnd = strpos($shippingApiForManifest, "if (\$action === 'test_carrier')", $carrierStart);
$carrierBlock = $carrierStart !== false && $carrierEnd !== false
    ? substr($shippingApiForManifest, $carrierStart, $carrierEnd - $carrierStart)
    : '';
$baseSchema = file_get_contents(__DIR__ . '/../database/schema.sql');
$masterSchema = file_get_contents(__DIR__ . '/../database/arniya_master_production.sql');
foreach (['schema.sql' => $baseSchema, 'arniya_master_production.sql' => $masterSchema] as $schemaName => $schemaContent) {
    dt_assert("{$schemaName} defines the hybrid webhook ledger for fresh installs",
        strpos($schemaContent, 'CREATE TABLE IF NOT EXISTS `webhook_events`') !== false
            && strpos($schemaContent, '`payload_json` LONGTEXT NULL') !== false
            && strpos($schemaContent, "`source_gateway` VARCHAR(50) NOT NULL DEFAULT 'system'") !== false
            && strpos($schemaContent, '`provider` VARCHAR(50) NULL DEFAULT NULL') !== false
            && strpos($schemaContent, "'processed'") !== false
    );
}
$developerManagerSchema = file_get_contents(__DIR__ . '/../src/DeveloperManager.php');
dt_assert("Runtime-created webhook ledger supports carrier processing statuses",
    strpos($developerManagerSchema, "ENUM('received', 'processing', 'processed', 'pending', 'delivered', 'failed')") !== false
);
$carrierHealthMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_15_000002_clear_unverified_carrier_health.sql');
dt_assert("Carrier health migration clears seeded active/configured flags and demo success timestamps",
    strpos($carrierHealthMigration, "`is_active` = 0") !== false
        && strpos($carrierHealthMigration, "`is_configured` = 0") !== false
        && strpos($carrierHealthMigration, "`last_successful_call` = NULL") !== false
        && strpos($carrierHealthMigration, 'Outbound carrier connector is not implemented') !== false
        && strpos($carrierHealthMigration, '`last_error` IS NULL') !== false
        && strpos($carrierHealthMigration, "`carrier_code` = ''delhivery''") !== false
);
dt_assert("Carrier API suppresses legacy seeded configured flags and timestamps",
    $carrierBlock !== ''
        && strpos($carrierBlock, "\$carrierEntry['is_configured'] = 0") !== false
        && strpos($carrierBlock, "\$carrierEntry['last_successful_call'] = null") !== false
        && strpos($carrierBlock, "'connection_status' => 'Not connected'") !== false
);
$whatsappWebhookSource = file_get_contents(__DIR__ . '/../api/webhooks/whatsapp.php');
$developerManagerSource = file_get_contents(__DIR__ . '/../src/DeveloperManager.php');
dt_assert("WhatsApp callbacks populate both legacy and shared-ledger fields with bounded SHA-256 IDs",
    strpos($whatsappWebhookSource, "'whatsapp.callback'") !== false
        && strpos($whatsappWebhookSource, 'payload_json, signature, signature_valid') !== false
        && strpos($whatsappWebhookSource, "substr(hash('sha256', \$rawPayload), 0, 56)") !== false
        && strpos($whatsappWebhookSource, 'md5($rawPayload)') === false
);
dt_assert("Shared ledger reader normalizes migrated legacy provider, payload, event type, and timestamp fields",
    strpos($developerManagerSource, "(\$row['source_gateway'] ?? '') === 'system'") !== false
        && strpos($developerManagerSource, "(\$row['event_type'] ?? '') === 'system.event'") !== false
        && strpos($developerManagerSource, "\$row['payload_json'] = (string)\$row['payload']") !== false
        && strpos($developerManagerSource, "\$row['created_at'] = \$row['received_at']") !== false
);
$developerWebhookUi = file_get_contents(__DIR__ . '/../admin/developer/webhooks.php');
$developerApiSource = file_get_contents(__DIR__ . '/../api/developer.php');
dt_assert("HMAC sandbox has no baked-in signing secret and strictly validates Cashfree timestamps",
    strpos($developerWebhookUi, 'type="password" id="hmacSecret"') !== false
        && strpos($developerWebhookUi, 'dtbrand_webhook_secret_key_2026') === false
        && strpos($developerApiSource, "\$secret = \$readDeveloperText(\$_POST, 'secret', '', 1024);") !== false
        && strpos($developerApiSource, 'Enter a test signing secret.') !== false
        && strpos($developerApiSource, "preg_match('/^[0-9]{1,20}$/D', \$timestamp)") !== false
        && strpos($developerApiSource, "\$_POST['secret'] ?? 'test_secret_123'") === false
);
dt_assert("Developer webhook ledger recognizes processed carrier callbacks and exposes carrier filters",
    strpos($developerWebhookUi, "['processed', 'delivered']") !== false
        && strpos($developerWebhookUi, 'value="processed"') !== false
        && strpos($developerWebhookUi, 'value="processing"') !== false
        && strpos($developerWebhookUi, 'value="delhivery"') !== false
        && strpos($developerWebhookUi, 'value="bluedart"') !== false
        && strpos($developerWebhookUi, 'value="tci"') !== false
);
$developerOverviewUi = file_get_contents(__DIR__ . '/../admin/developer/index.php');
$developerScript = file_get_contents(__DIR__ . '/../admin/developer/developer.js');
dt_assert("Developer webhook tools do not advertise unavailable retry or expose retry buttons",
    strpos($developerWebhookUi, 'Automatic webhook delivery retry is not implemented.') !== false
        && strpos($developerWebhookUi, 'DevStudio.retryWebhook(') === false
        && strpos($developerScript, 'retryWebhook') === false
        && strpos($developerScript, 'redelivered successfully') === false
        && strpos($developerWebhookUi, 'Auto-retry exponential backoff') === false
        && strpos($developerOverviewUi, '1-click redelivery') === false
        && strpos($developerOverviewUi, 'webhook redelivery is unavailable') !== false
);
dt_assert("Developer webhook dashboard discloses its latest-100 scope and treats absent HTTP codes as unrecorded",
    strpos($developerWebhookUi, 'Events (latest 100 records)') !== false
        && strpos($developerWebhookUi, " : '#64748B'") !== false
);

$trackingUiForErrors = file_get_contents(__DIR__ . '/../admin/shipping/tracking.php');
dt_assert("Tracking status UI displays the order API message and network failures",
    strpos($trackingUiForErrors, 'res.error || res.message') !== false
        && strpos($trackingUiForErrors, 'Status update request failed:') !== false
);
$shippingDashboardContent = file_get_contents(__DIR__ . '/../admin/shipping/index.php');
dt_assert("Shipping dashboard discloses the latest-100-order scope for its counts",
    strpos($shippingDashboardContent, '$dashboardOrderLimit = 100;') !== false
        && strpos($shippingDashboardContent, 'They are not all-time totals; older orders are outside this dashboard view.') !== false
);
$methodsPageContent = file_get_contents(__DIR__ . '/../admin/shipping/methods.php');
dt_assert("Carrier setup screen does not claim live integrations or automatic pickup",
    strpos($methodsPageContent, 'Active Logistics Carrier Integrations') === false
        && strpos($methodsPageContent, 'Auto-Pickup Scheduling') === false
        && strpos($methodsPageContent, 'Carrier booking unavailable') !== false
        && strpos($methodsPageContent, 'No live carrier connector is configured') !== false
);
dt_assert("Carrier setup screen hides unsupported DTDC webhook route",
    strpos($methodsPageContent, "in_array(\$key, ['delhivery', 'bluedart', 'tci'], true)") !== false
        && strpos($methodsPageContent, 'cfgWebhookUnavailable') !== false
);

// ── TEST 10: Carrier Webhook Authentication, Validation, and Failure Semantics ──
echo "\n10. Testing Carrier Webhook Fail-Closed Security and Retryable Errors...\n";
$carrierWebhooks = ['delhivery', 'bluedart', 'tci'];
foreach ($carrierWebhooks as $provider) {
    $webhookContent = file_get_contents(__DIR__ . '/../api/webhooks/' . $provider . '.php');
    dt_assert("{$provider} webhook rejects requests without a configured secret",
        strpos($webhookContent, 'WEBHOOK_SECRET_NOT_CONFIGURED') !== false
            && strpos($webhookContent, 'if ($expectedSecret === \'\')') !== false
    );
    dt_assert("{$provider} webhook returns unauthorized for invalid signatures",
        strpos($webhookContent, 'INVALID_WEBHOOK_SIGNATURE') !== false
            && strpos($webhookContent, 'http_response_code(401)') !== false
            && strpos($webhookContent, 'hash_equals(') !== false
    );
    dt_assert("{$provider} webhook does not acknowledge missing tracking fields",
        strpos($webhookContent, 'TRACKING_FIELDS_REQUIRED') !== false
            && strpos($webhookContent, 'if ($awb === \'\' || $status === \'\')') !== false
    );
    dt_assert("{$provider} webhook reports unavailable storage/processing as retryable errors",
        strpos($webhookContent, 'WEBHOOK_STORAGE_UNAVAILABLE') !== false
            && strpos($webhookContent, 'WEBHOOK_PROCESSING_FAILED') !== false
            && strpos($webhookContent, 'http_response_code(503)') !== false
    );
    dt_assert("{$provider} webhook uses a stable SHA-256 event fingerprint",
        strpos($webhookContent, 'hash(\'sha256\', $rawPayload)') !== false
            && strpos($webhookContent, 'md5($rawPayload)') === false
    );
    dt_assert("{$provider} webhook does not acknowledge an unpersisted mapped status",
        strpos($webhookContent, '$statusUpdated = OrderManager::updateStatus(') !== false
            && strpos($webhookContent, 'if (!$statusUpdated)') !== false
            && strpos($webhookContent, "status = 'processed'") > strpos($webhookContent, 'if (!$statusUpdated)')
    );
    dt_assert("{$provider} webhook uses the shared ledger columns and a bounded event ID",
        strpos($webhookContent, '(event_id, event_type, direction, source_gateway, payload_json, signature, status, attempts, created_at, updated_at)') !== false
            && strpos($webhookContent, 'payload, signature_valid, received_at') === false
            && strpos($webhookContent, "\$eventId = '") !== false
            && strpos($webhookContent, "substr(hash('sha256', \$rawPayload), 0, 60)") !== false
            && strpos($webhookContent, 'processed_at = NOW()') === false
    );
    dt_assert("{$provider} webhook serializes concurrent retries without resetting processed state",
        strpos($webhookContent, '$pdo->beginTransaction();') !== false
            && strpos($webhookContent, "ON DUPLICATE KEY UPDATE attempts = attempts + 1, updated_at = NOW()") !== false
            && strpos($webhookContent, "SELECT id, status FROM webhook_events WHERE event_id = ? LIMIT 1' . \$lockSuffix") !== false
            && strpos($webhookContent, '$pdo->commit();') !== false
            && strpos($webhookContent, '$pdo->rollBack();') !== false
            && strpos($webhookContent, "ON DUPLICATE KEY UPDATE attempts = attempts + 1, status = 'processing'") === false
    );
}

// ── TEST SUMMARY ──
echo "\n========================================================================\n";
echo "  TEST SUMMARY: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
echo "========================================================================\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
