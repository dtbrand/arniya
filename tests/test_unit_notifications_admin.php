<?php
/**
 * test_unit_notifications_admin.php — Comprehensive Unit Test Suite
 * Section 31: Multi-Channel Notification Engine & Admin Suite
 * DT Brand's & Jai Hanuman Tex Autonomous Protocol
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/NotificationManager.php';

use DTBrand\Database;
use DTBrand\NotificationManager;

$testsPassed = 0;
$testsFailed = 0;

function assertCondition(bool $condition, string $testName): void {
    global $testsPassed, $testsFailed;
    if ($condition) {
        echo " [PASS] $testName\n";
        $testsPassed++;
    } else {
        echo " [FAIL] $testName\n";
        $testsFailed++;
    }
}

echo "\n============================================================\n";
echo "  SECTION 31: NOTIFICATION ADMIN & MULTI-CHANNEL ENGINE TESTS\n";
echo "============================================================\n\n";

// 1. NotificationManager In-Memory Mock Initialization
Database::setPdo(null, true); // Tests opt into fixtures explicitly; production outages are not demo mode.
NotificationManager::resetMockData();
$stats = NotificationManager::getNotificationStats();
assertCondition(!empty($stats['total_dispatched']), "NotificationManager initializes with realistic mock data");
assertCondition($stats['delivery_rate'] >= 90.0, "Initial delivery success rate satisfies high delivery target (rate: {$stats['delivery_rate']}%)");
assertCondition($stats['active_templates'] >= 8, "Initial active templates >= 8 handloom workflows");
assertCondition($stats['active_providers'] >= 4, "Initial active providers >= 4 multi-channel gateways");

// 2. Templates Retrieval & Channel Filtering
$allTemplates = NotificationManager::getTemplates();
assertCondition(count($allTemplates) >= 8, "getTemplates() returns all templates (count: " . count($allTemplates) . ")");

$waTemplates = NotificationManager::getTemplates(['channel' => 'whatsapp']);
assertCondition(count($waTemplates) >= 3, "getTemplates(['channel' => 'whatsapp']) filters to WhatsApp HSM templates");

$emailTemplates = NotificationManager::getTemplates(['channel' => 'email']);
assertCondition(count($emailTemplates) >= 2, "getTemplates(['channel' => 'email']) filters to Email templates");

$smsTemplates = NotificationManager::getTemplates(['channel' => 'sms']);
assertCondition(count($smsTemplates) >= 2, "getTemplates(['channel' => 'sms']) filters to DLT SMS templates");

$pushTemplates = NotificationManager::getTemplates(['channel' => 'push']);
assertCondition(count($pushTemplates) >= 1, "getTemplates(['channel' => 'push']) filters to Push templates");

// 3. Template By Key Lookup
$tplOrderWa = NotificationManager::getTemplateByKey('dt_order_placed_wa');
assertCondition($tplOrderWa !== null && $tplOrderWa['channel'] === 'whatsapp', "getTemplateByKey('dt_order_placed_wa') retrieves WhatsApp template");
assertCondition(!empty($tplOrderWa['meta_template_id']), "WhatsApp template contains Meta WABA template ID");

$tplOrderSms = NotificationManager::getTemplateByKey('dt_order_placed_sms');
assertCondition($tplOrderSms !== null && !empty($tplOrderSms['dlt_template_id']), "SMS template contains TRAI DLT template ID");

// 4. Safe Template Variable Substitution
$renderedWa = NotificationManager::renderTemplate(
    "Namaste {{customer_name}}! Order #{{order_no}} of Rs.{{amount}} is packed.",
    ['customer_name' => 'Kavita Sundaram', 'order_no' => 'DT-99120', 'amount' => '3,450']
);
assertCondition(str_contains($renderedWa, "Namaste Kavita Sundaram!"), "renderTemplate correctly substitutes {{customer_name}}");
assertCondition(str_contains($renderedWa, "Order #DT-99120"), "renderTemplate correctly substitutes {{order_no}}");
assertCondition(str_contains($renderedWa, "Rs.3,450"), "renderTemplate correctly substitutes {{amount}}");
assertCondition(!str_contains($renderedWa, "{{"), "renderTemplate leaves zero unrendered double-curly tags");

// 5. Template CRUD: Save & Delete
$newTemplateSaved = NotificationManager::saveTemplate([
    'template_key' => 'dt_test_festive_offer',
    'channel' => 'whatsapp',
    'title' => 'Festive Silk Discount Offer',
    'category' => 'Marketing',
    'content' => 'Dear {{customer_name}}, get 15% off on our authentic Banarasi silk weaves!',
    'variables_json' => ['customer_name', 'discount']
]);
assertCondition($newTemplateSaved === true, "saveTemplate() returns true on valid template registration");
assertCondition(NotificationManager::saveTemplate([
    'template_key' => 'invalid channel template',
    'channel' => 'carrier',
    'title' => 'Invalid template',
    'content' => 'Invalid'
]) === false, "saveTemplate() rejects unsupported channels and invalid template keys");
assertCondition(NotificationManager::saveTemplate([
    'template_key' => 'dt_test_too_long_title',
    'channel' => 'email',
    'title' => str_repeat('T', 151),
    'content' => 'Invalid'
]) === false, "saveTemplate() enforces the database title limit before attempting persistence");

$retrievedSaved = NotificationManager::getTemplateByKey('dt_test_festive_offer');
assertCondition($retrievedSaved !== null && $retrievedSaved['title'] === 'Festive Silk Discount Offer', "New template is retrievable by key");

$deletedTpl = NotificationManager::deleteTemplate((int)$retrievedSaved['id']);
assertCondition($deletedTpl === true, "deleteTemplate() successfully removes template");
assertCondition(NotificationManager::getTemplateByKey('dt_test_festive_offer') === null, "Deleted template is no longer present");

// 6. Send Notification Multi-Channel Simulation
$dispatchResult = NotificationManager::sendNotification(
    'whatsapp',
    '+91 98201 12345',
    'dt_order_placed_wa',
    ['customer_name' => 'Meera Patel', 'order_no' => 'DT-77123', 'item_count' => '3', 'amount' => '8,900'],
    ['recipient_name' => 'Meera Patel']
);
assertCondition($dispatchResult['success'] === true && !empty($dispatchResult['demo']), "sendNotification() clearly marks mock dispatch as demo-only");
assertCondition($dispatchResult['status'] === 'delivered', "mock dispatch records simulated delivery status");
assertCondition(!empty($dispatchResult['log_id']), "sendNotification() returns valid delivery log ID");
assertCondition(str_contains($dispatchResult['rendered_message'], 'Meera Patel'), "sendNotification() substitutes parameters into rendered message");

// 7. Delivery Logs Ledger
$logs = NotificationManager::getLogs(['limit' => 50]);
assertCondition(count($logs) >= 6, "getLogs() returns recent multi-channel dispatches");

$logFound = false;
foreach ($logs as $l) {
    if ($l['id'] === $dispatchResult['log_id']) {
        $logFound = true;
        break;
    }
}
assertCondition($logFound, "Newly dispatched message is present in delivery logs ledger");

// 8. Dead-Letter Queue (Failed Messages) & Single Retry
$failedLogs = NotificationManager::getFailedMessages();
assertCondition(count($failedLogs) >= 1, "getFailedMessages() isolates messages with status = 'failed'");
$firstFailedId = (int)$failedLogs[0]['id'];

$retryRes = NotificationManager::retryMessage($firstFailedId);
assertCondition($retryRes['success'] === true && !empty($retryRes['demo']), "retryMessage() clearly marks the in-memory retry as demo-only");
assertCondition($retryRes['status'] === 'delivered', "mock retry updates only the simulated status");

// 9. Batch Retry All Failed Messages
$batchRes = NotificationManager::batchRetry([5, 6]);
assertCondition($batchRes['success'] === true && !empty($batchRes['demo']), "batchRetry() clearly marks in-memory updates as demo-only");
assertCondition($batchRes['recovered_count'] >= 1, "batchRetry() recovers failed messages from dead-letter queue");

// 10. Gateway Providers & MANDATORY SECRET MASKING
$providers = NotificationManager::getProviders();
assertCondition(count($providers) === 4, "getProviders() returns all 4 cloud gateways");

$allSecretsMasked = true;
$foundMaskedString = false;
foreach ($providers as $p) {
    $rawJson = $p['config_json'] ?? '';
    // Look for any plaintext tokens or passwords that are not masked
    $cfg = json_decode($rawJson, true) ?: [];
    foreach (['password', 'access_token', 'auth_key', 'server_key'] as $k) {
        if (isset($cfg[$k])) {
            if ($cfg[$k] !== '••••••••••••••••') {
                $allSecretsMasked = false;
            } else {
                $foundMaskedString = true;
            }
        }
    }
}
assertCondition($allSecretsMasked && $foundMaskedString, "MANDATORY SECRET MASKING: All sensitive keys strictly masked with '••••••••••••••••'");
$nestedSecrets = json_decode(NotificationManager::maskSecretsInJson(json_encode([
    'API_KEY' => 'plaintext-api-key',
    'nested' => [
        'client_secret' => 'plaintext-client-secret',
        'refreshToken' => 'plaintext-refresh-token',
        'public_endpoint' => 'https://provider.example.test/api',
    ],
    'server-key' => 'plaintext-server-key',
])), true);
assertCondition(
    ($nestedSecrets['API_KEY'] ?? '') === '••••••••••••••••'
        && ($nestedSecrets['nested']['client_secret'] ?? '') === '••••••••••••••••'
        && ($nestedSecrets['nested']['refreshToken'] ?? '') === '••••••••••••••••'
        && ($nestedSecrets['server-key'] ?? '') === '••••••••••••••••'
        && ($nestedSecrets['nested']['public_endpoint'] ?? '') === 'https://provider.example.test/api',
    'Provider config masking recursively redacts varied credential keys and preserves public settings'
);

// 11. Provider Latency Handshake Test
$pingRes = NotificationManager::testProvider('whatsapp_cloud');
assertCondition($pingRes['success'] === true && !empty($pingRes['demo']) && $pingRes['status'] === 'demo', "testProvider('whatsapp_cloud') labels its response as demo-only");
assertCondition($pingRes['latency_ms'] > 0 && $pingRes['latency_ms'] < 1000, "demo provider response returns a placeholder latency ({$pingRes['latency_ms']}ms)");

// 12. Fail-Closed Adminguard on All Notification Admin Pages
$pagesToCheck = [
    __DIR__ . '/../admin/notifications/index.php',
    __DIR__ . '/../admin/notifications/templates.php',
    __DIR__ . '/../admin/notifications/email.php',
    __DIR__ . '/../admin/notifications/sms.php',
    __DIR__ . '/../admin/notifications/whatsapp.php',
    __DIR__ . '/../admin/notifications/push.php',
    __DIR__ . '/../admin/notifications/logs.php',
    __DIR__ . '/../admin/notifications/failed.php',
    __DIR__ . '/../admin/notifications/providers.php',
];

$allAdminguardSecure = true;
foreach ($pagesToCheck as $f) {
    if (!file_exists($f)) {
        $allAdminguardSecure = false;
        echo "Missing file: $f\n";
        continue;
    }
    $content = file_get_contents($f);
    if (!str_contains($content, "__DIR__ . '/../includes/adminguard.php'") || !str_contains($content, 'if (!is_file($__dtg))') || !str_contains($content, 'require_once $__dtg;')) {
        $allAdminguardSecure = false;
        echo "Adminguard check failed in: " . basename($f) . "\n";
    }
}
assertCondition($allAdminguardSecure, "Fail-closed adminguard present on all 9 Section 31 admin pages");

// 13. 100% Real Vector SVG Icon Check (Zero emojis in UI buttons/nav)
$allVectorSvg = true;
foreach ($pagesToCheck as $f) {
    $content = file_get_contents($f);
    // Ensure <svg is used
    if (!str_contains($content, '<svg')) {
        $allVectorSvg = false;
        echo "Missing SVG in: " . basename($f) . "\n";
    }
}
assertCondition($allVectorSvg, "100% Real Vector SVG standard satisfied on all 9 notification admin pages");

// 14. Sidebar Integration Check
$sidebarContent = file_get_contents(__DIR__ . '/../admin/includes/adminsidebar.php');
assertCondition(str_contains($sidebarContent, 'admSubmenu-notifications'), "adminsidebar.php contains expandable notifications submenu");
assertCondition(str_contains($sidebarContent, 'sb_notif_failed_count'), "adminsidebar.php calculates failed notifications counter badge");
assertCondition(str_contains($sidebarContent, '/admin/notifications/templates.php'), "adminsidebar.php links to templates.php");
assertCondition(str_contains($sidebarContent, '/admin/notifications/email.php'), "adminsidebar.php links to email.php");
assertCondition(str_contains($sidebarContent, '/admin/notifications/sms.php'), "adminsidebar.php links to sms.php");
assertCondition(str_contains($sidebarContent, '/admin/notifications/whatsapp.php'), "adminsidebar.php links to whatsapp.php");
assertCondition(str_contains($sidebarContent, '/admin/notifications/push.php'), "adminsidebar.php links to push.php");
assertCondition(str_contains($sidebarContent, '/admin/notifications/logs.php'), "adminsidebar.php links to logs.php");
assertCondition(str_contains($sidebarContent, '/admin/notifications/failed.php'), "adminsidebar.php links to failed.php");
assertCondition(str_contains($sidebarContent, '/admin/notifications/providers.php'), "adminsidebar.php links to providers.php");

$providerPageSource = file_get_contents(__DIR__ . '/../admin/notifications/providers.php');
$pushPageSource = file_get_contents(__DIR__ . '/../admin/notifications/push.php');
$hubPageSource = file_get_contents(__DIR__ . '/../admin/notifications/index.php');
$logsPageSource = file_get_contents(__DIR__ . '/../admin/notifications/logs.php');
$failedPageSource = file_get_contents(__DIR__ . '/../admin/notifications/failed.php');
$emailPageSource = file_get_contents(__DIR__ . '/../admin/notifications/email.php');
$smsPageSource = file_get_contents(__DIR__ . '/../admin/notifications/sms.php');
$whatsappPageSource = file_get_contents(__DIR__ . '/../admin/notifications/whatsapp.php');
$templatePageSource = file_get_contents(__DIR__ . '/../admin/notifications/templates.php');
$whatsappAdminPageSource = file_get_contents(__DIR__ . '/../admin/whatsapp/index.php');
$whatsappAdminTemplatesSource = file_get_contents(__DIR__ . '/../admin/whatsapp/templates.php');
$whatsappAdminJsSource = file_get_contents(__DIR__ . '/../admin/whatsapp/whatsapp.js');
assertCondition(str_contains($providerPageSource, 'unverified') && str_contains($providerPageSource, 'Health check unavailable') && !str_contains($providerPageSource, "?? 35") && !str_contains($providerPageSource, "?? 'now'"), "Provider page avoids claiming live health or fabricating missing latency and check time");
assertCondition(str_contains($providerPageSource, '$providerConfigValue') && str_contains($providerPageSource, 'is_scalar($v)'), "Provider configuration view safely renders recursively masked nested settings");
assertCondition(str_contains($pushPageSource, 'Live broadcasts are disabled') && str_contains($pushPageSource, 'Health check unavailable') && !str_contains($pushPageSource, '28ms') && !str_contains($pushPageSource, 'fcm-ref') && !str_contains($pushPageSource, 'Broadcast confirmed on FCM topic'), "Push page labels unavailable delivery and removes fabricated provider and inspection results");
assertCondition(str_contains($hubPageSource, 'Provider delivery and live health checks are not implemented') && str_contains($hubPageSource, "'Unavailable'") && str_contains($hubPageSource, "'disabled title=\"Provider dispatch is not implemented\"'"), "Notification hub does not claim live delivery or enable unsupported production dispatch");
assertCondition(str_contains($hubPageSource, "'failed' && \$notificationsDemoMode") && str_contains($hubPageSource, 'Demo retry') && str_contains($hubPageSource, 'disabled title="Live notification retry is not implemented"') && str_contains($hubPageSource, 'Retry unavailable'), "Notification hub retries only demo rows and disables impossible live retries");
assertCondition(str_contains($logsPageSource, 'Saved notification log entries') && str_contains($logsPageSource, 'provider receipt and latency data may be unavailable'), "Notification logs page distinguishes saved status from live provider receipt");
assertCondition(str_contains($failedPageSource, 'Batch retry demo rows') && str_contains($failedPageSource, 'Live notification retry is not implemented') && !str_contains($failedPageSource, 'primary fallback cluster'), "Failed queue page limits retry UI to demo data and removes unsupported fallback claims");
assertCondition(str_contains($failedPageSource, 'getFailedMessageCount()') && str_contains($failedPageSource, 'Showing <?= (int)$failedRangeStart ?>') && str_contains($failedPageSource, 'rel="next"'), "Failed queue reports the real total and exposes bounded paging controls");
assertCondition(str_contains($logsPageSource, 'Live notification retry is not implemented'), "Notification logs page disables retry when provider dispatch is unavailable");
assertCondition(str_contains($emailPageSource, 'SMTP delivery and provider health checks are not implemented') && str_contains($emailPageSource, 'Live SMTP delivery is not implemented') && !str_contains($emailPageSource, '58ms'), "Email console disables unsupported live delivery and removes fake relay health");
assertCondition(str_contains($emailPageSource, 'No provider reference recorded') && str_contains($emailPageSource, 'Audit unavailable') && !str_contains($emailPageSource, 'smtp-ref') && !str_contains($emailPageSource, 'Message verified via Hostinger SMTP relay'), "Email logs show missing provider receipts honestly and do not claim verification");
assertCondition(str_contains($smsPageSource, 'SMS delivery and provider health checks are not implemented') && str_contains($smsPageSource, 'Live SMS delivery is not implemented') && !str_contains($smsPageSource, '35ms'), "SMS console disables unsupported live delivery and removes fake gateway latency");
assertCondition(str_contains($smsPageSource, 'No provider reference recorded') && str_contains($smsPageSource, 'Audit unavailable') && !str_contains($smsPageSource, 'msg91-ref') && !str_contains($smsPageSource, 'SMS verified via MSG91 DLT gateway') && !str_contains($smsPageSource, '140116123456789'), "SMS logs avoid fabricated receipts, verification, and provider identifiers");
assertCondition(str_contains($whatsappPageSource, 'WhatsApp delivery and provider health checks are not implemented') && str_contains($whatsappPageSource, 'Live WhatsApp delivery is not implemented') && !str_contains($whatsappPageSource, '1029384756') && !str_contains($whatsappPageSource, '9876543210'), "WhatsApp console disables unsupported live delivery and removes unverified provider IDs");
assertCondition(!str_contains($whatsappPageSource, 'Message verified via Meta Cloud API') && !str_contains($whatsappPageSource, "?: 'wamid-ref'") && str_contains($whatsappPageSource, 'Saved log record') && str_contains($whatsappPageSource, 'Demo: '), "WhatsApp log avoids fake provider verification and marks demo statuses and missing references");
assertCondition(str_contains($templatePageSource, 'Provider approval and message delivery are not verified here') && str_contains($templatePageSource, 'Send unavailable') && str_contains($templatePageSource, 'disabled title="Provider dispatch is not implemented"'), "Template screen labels approval IDs as unverified and disables unsupported production test sends");
assertCondition(str_contains($templatePageSource, '$templatePersistenceAvailable') && str_contains($templatePageSource, 'Template persistence requires an available database') && str_contains($templatePageSource, 'disabled title="Persistent database storage is unavailable"'), "Template screen disables edits when database persistence is unavailable");
assertCondition(str_contains($templatePageSource, 'is_string($rawChannelFilter)') && str_contains($templatePageSource, 'is_string($rawCategoryFilter)') && str_contains($templatePageSource, 'is_string($rawTemplateSearch)') && str_contains($templatePageSource, 'substr(trim($rawTemplateSearch), 0, 200)'), "Template filters accept only supported scalar options and bound search text");
assertCondition(str_contains($logsPageSource, 'is_string($rawChannelFilter)') && str_contains($logsPageSource, 'is_string($rawStatusFilter)') && str_contains($logsPageSource, 'is_string($rawLogSearch)') && str_contains($logsPageSource, 'substr(trim($rawLogSearch), 0, 200)'), "Notification log filters accept only supported scalar options and bound search text");
assertCondition(str_contains($templatePageSource, 'value="in_app"') && str_contains($templatePageSource, 'maxlength="80"') && str_contains($templatePageSource, 'maxlength="150"'), "Template editor exposes every stored channel and matches key/title database limits");
assertCondition(str_contains($whatsappAdminPageSource, 'disabled aria-disabled="true"') && str_contains($whatsappAdminTemplatesSource, 'disabled aria-disabled="true"') && str_contains($whatsappAdminTemplatesSource, 'Not configured') && !str_contains($whatsappAdminJsSource, "fetch('/api/whatsapp.php?action=test_ping')") && str_contains($whatsappAdminJsSource, 'health checks are unavailable'), "WhatsApp admin does not offer a ping action that always fails without a provider health client");

$notificationDeleteDb = new PDO('sqlite::memory:');
$notificationDeleteDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$notificationDeleteDb->exec("CREATE TABLE notification_templates (
    id INTEGER PRIMARY KEY AUTOINCREMENT, template_key TEXT UNIQUE, channel TEXT, title TEXT, subject TEXT,
    category TEXT, content TEXT, variables_json TEXT, is_active INTEGER, meta_template_id TEXT,
    dlt_template_id TEXT, created_at TEXT, updated_at TEXT
)");
$notificationDeleteDb->exec("INSERT INTO notification_templates (id,template_key,channel,title,subject,category,content,variables_json,is_active,created_at,updated_at)
    VALUES (1,'dt_channel_edit','whatsapp','Original title',NULL,'Transactional','Original body','[]',1,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)");
Database::setPdo($notificationDeleteDb, false);
assertCondition(NotificationManager::saveTemplate([
    'template_key' => 'dt_channel_edit', 'channel' => 'email', 'title' => 'Updated title',
    'category' => 'Transactional', 'content' => 'Updated body', 'variables_json' => [], 'is_active' => 1,
]), "saveTemplate() updates an existing template's channel along with its other fields");
$savedTemplateChannel = $notificationDeleteDb->query("SELECT channel FROM notification_templates WHERE template_key='dt_channel_edit'")->fetchColumn();
assertCondition($savedTemplateChannel === 'email', 'An edited notification template persists its selected channel');
assertCondition(NotificationManager::deleteTemplate(1) === true, "deleteTemplate() reports success after deleting an existing database record");
assertCondition(NotificationManager::deleteTemplate(999) === false, "deleteTemplate() reports failure when a database record does not exist");
Database::reset();

$unavailableNotificationDb = new PDO('sqlite::memory:');
$unavailableNotificationDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
Database::setPdo($unavailableNotificationDb, false);
$unavailableNotificationStats = NotificationManager::getNotificationStats();
$unavailableNotificationLogs = NotificationManager::getLogs();
$unavailableFailedCount = NotificationManager::getFailedMessageCount();
$unavailableNotificationTemplates = NotificationManager::getTemplates();
$unavailableNotificationProviders = NotificationManager::getProviders();
assertCondition(($unavailableNotificationStats['data_status'] ?? '') === 'query_error', "Notification statistics mark failed database reads as query errors");
assertCondition($unavailableNotificationLogs === [] && NotificationManager::getLastLogsDataStatus() === 'query_error', "Notification log reader distinguishes a failed query from a real empty result");
assertCondition($unavailableFailedCount === null && NotificationManager::getLastLogsDataStatus() === 'query_error', "Failed queue count distinguishes a failed query from a real empty queue");
assertCondition($unavailableNotificationTemplates === [] && NotificationManager::getLastTemplatesDataStatus() === 'query_error', "Notification template reader distinguishes a failed query from a real empty result");
assertCondition($unavailableNotificationProviders === [] && NotificationManager::getLastProvidersDataStatus() === 'query_error', "Notification provider reader distinguishes a failed query from a real empty result");
Database::reset();

// An actual unavailable DB uses the legacy mock guard, but it must not reveal
// demo data or simulate provider actions. Model the failed-connection state
// without depending on network access or configured developer credentials.
Database::setPdo(null, false);
$mockFlag = new ReflectionProperty(Database::class, 'isMockMode');
$mockFlag->setValue(null, true);
NotificationManager::resetMockData();
assertCondition(Database::isMockMode() && !Database::isDemoMode(), "Unavailable database is a write-guard mock state, not explicit demo mode");
$outageTemplates = NotificationManager::getTemplates();
$outageLogs = NotificationManager::getLogs();
$outageProviders = NotificationManager::getProviders();
$outageStats = NotificationManager::getNotificationStats();
assertCondition($outageTemplates === [] && NotificationManager::getLastTemplatesDataStatus() === 'unavailable', "Database outage hides sample templates and reports unavailable status");
assertCondition(NotificationManager::getTemplateByKey('dt_order_placed_wa') === null, "Database outage cannot resolve a sample template by key");
assertCondition($outageLogs === [] && NotificationManager::getLastLogsDataStatus() === 'unavailable', "Database outage hides sample delivery logs");
assertCondition($outageProviders === [] && NotificationManager::getLastProvidersDataStatus() === 'unavailable', "Database outage hides sample provider configuration");
assertCondition(($outageStats['data_status'] ?? '') === 'unavailable' && ($outageStats['total_dispatched'] ?? -1) === 0, "Database outage does not return sample notification metrics");
assertCondition(NotificationManager::saveTemplate([
    'template_key' => 'dt_outage_write',
    'channel' => 'email',
    'title' => 'Outage write test',
    'content' => 'This must not be stored in memory.'
]) === false && NotificationManager::deleteTemplate(1) === false, "Database outage rejects template mutations without demo persistence");
$outageDispatch = NotificationManager::sendNotification('email', 'buyer@example.test', 'dt_order_placed_wa');
$outageRetry = NotificationManager::retryMessage(1);
$outageBatchRetry = NotificationManager::batchRetry([1]);
$outageProviderTest = NotificationManager::testProvider('whatsapp_cloud');
assertCondition(($outageDispatch['status'] ?? '') === 'unavailable' && empty($outageDispatch['demo']) && empty($outageDispatch['message_id']), "Database outage does not simulate notification delivery");
assertCondition(($outageRetry['status'] ?? '') === 'unavailable' && empty($outageRetry['demo']), "Database outage does not simulate a message retry");
assertCondition(($outageBatchRetry['success'] ?? true) === false && empty($outageBatchRetry['demo']), "Database outage does not simulate batch retries");
assertCondition(($outageProviderTest['status'] ?? '') === 'unavailable' && empty($outageProviderTest['demo']) && array_key_exists('latency_ms', $outageProviderTest) && $outageProviderTest['latency_ms'] === null, "Database outage does not simulate provider health or latency");
Database::reset();
Database::setPdo(null, true);
NotificationManager::resetMockData();

// 15. REST API contract checks. Authentication/permission behavior is exercised
// in test_unit_api_security_headers_uploads.php with a persistent SQLite session.
$notificationApiSource = (string)file_get_contents(__DIR__ . '/../api/notifications.php');
assertCondition(str_contains($notificationApiSource, "dt_api_require_admin('view notifications')"), "Notification API gates read actions with the view permission");
assertCondition(str_contains($notificationApiSource, "dt_api_require_admin('delete notification records')"), "Notification template and record deletes require delete permission");
assertCondition(str_contains($notificationApiSource, "'method_not_allowed'"), "Notification mutations reject GET requests");
assertCondition(str_contains($notificationApiSource, 'dt_api_require_csrf();'), "Notification API validates CSRF before writes");
assertCondition(str_contains($notificationApiSource, 'Persistent database storage is required to change templates.'), "Notification template writes fail clearly when persistence is unavailable");
assertCondition(str_contains($notificationApiSource, "'demo' => Database::isDemoMode()") && str_contains($notificationApiSource, "'data_status' => Database::getConnectionStatus()"), "Notification API identifies explicit demo data separately from database outages");
assertCondition(str_contains($notificationApiSource, "'Notification record not found'") && str_contains($notificationApiSource, "'A positive notification ID is required.'"), "Notification delete API rejects invalid IDs and reports missing records instead of false success");
assertCondition(str_contains($notificationApiSource, "'total_count' => \$totalCount") && str_contains($notificationApiSource, "'has_more' =>") && str_contains($notificationApiSource, "'offset' => \$filters['offset']"), "Failed notification API returns pagination metadata and continuation state");
assertCondition(str_contains($notificationApiSource, "!in_array(\$action, ['logs', 'failed'], true)"), "Failed notification API validates offset pagination inputs");

$failedQueueDb = new PDO('sqlite::memory:');
$failedQueueDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$failedQueueDb->exec('CREATE TABLE notification_logs (
    id INTEGER PRIMARY KEY, channel TEXT, recipient TEXT, recipient_name TEXT,
    message TEXT, subject TEXT, status TEXT
)');
$failedQueueInsert = $failedQueueDb->prepare('INSERT INTO notification_logs (id, channel, recipient, recipient_name, message, subject, status) VALUES (?, ?, ?, ?, ?, ?, ?)');
for ($failedQueueId = 1; $failedQueueId <= 205; $failedQueueId++) {
    $failedQueueInsert->execute([$failedQueueId, 'email', 'buyer' . $failedQueueId . '@example.test', 'Buyer ' . $failedQueueId, 'Order update', 'Order update', 'failed']);
}
Database::setPdo($failedQueueDb, false);
$failedQueueTotal = NotificationManager::getFailedMessageCount();
$failedQueueFilteredTotal = NotificationManager::getFailedMessageCount(['channel' => 'email', 'search' => 'buyer199@example.test']);
$failedQueuePageOne = NotificationManager::getFailedMessages(['limit' => 100, 'offset' => 0]);
$failedQueuePageTwo = NotificationManager::getFailedMessages(['limit' => 100, 'offset' => 100]);
$failedQueuePageThree = NotificationManager::getFailedMessages(['limit' => 100, 'offset' => 200]);
$failedQueueAllIds = array_merge(
    array_column($failedQueuePageOne, 'id'),
    array_column($failedQueuePageTwo, 'id'),
    array_column($failedQueuePageThree, 'id')
);
assertCondition($failedQueueTotal === 205, 'Failed queue count includes records beyond the previous 100-row display cap');
assertCondition($failedQueueFilteredTotal === 1, 'Failed queue total honors channel and search filters');
assertCondition(count($failedQueuePageOne) === 100 && count($failedQueuePageTwo) === 100 && count($failedQueuePageThree) === 5, 'Failed queue pagination returns complete pages and the final partial page');
assertCondition(count(array_unique($failedQueueAllIds)) === 205, 'Failed queue pages cover every record exactly once without overlap');
Database::reset();

echo "\n============================================================\n";
echo "  SECTION 31 TEST RESULTS: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
echo "============================================================\n\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
