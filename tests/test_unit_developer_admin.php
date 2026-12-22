<?php
declare(strict_types=1);

/**
 * tests/test_unit_developer_admin.php — Comprehensive Unit Test Suite
 * Section 37: Developer & API Admin Suite
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/DeveloperManager.php';
require_once __DIR__ . '/../src/AuditManager.php';

use DTBrand\Database;
use DTBrand\DeveloperManager;
use DTBrand\AuditManager;

echo "═══════════════════════════════════════════════════════════════════\n";
echo "🧪 DT Brand's — Section 37: Developer & API Admin Test Suite\n";
echo "═══════════════════════════════════════════════════════════════════\n\n";

$passed = 0;
$failed = 0;

function assertTest(string $desc, bool $condition, string $details = ''): void {
    global $passed, $failed;
    if ($condition) {
        echo "  ✅ PASS: {$desc}\n";
        $passed++;
    } else {
        echo "  ❌ FAIL: {$desc}" . ($details ? " ({$details})" : '') . "\n";
        $failed++;
    }
}

$dev = DeveloperManager::getInstance();

// 1. Singleton Instantiation
assertTest('DeveloperManager singleton instantiation', $dev instanceof DeveloperManager);

// 2. API Registry
$registry = $dev->getApiRegistry();
assertTest('API Registry returns populated array', is_array($registry) && count($registry) >= 10);
assertTest('API Registry contains health endpoint', isset($registry['api/health.php']));
assertTest('API Registry contains products endpoint', isset($registry['api/products.php']));
assertTest('API Registry contains orders endpoint', isset($registry['api/orders.php']));
assertTest('API Registry contains payments endpoint', isset($registry['api/payments.php']));

// 3. cURL Snippet Generator
$curlHealth = $dev->generateCurlSnippet('api/health.php');
assertTest('cURL generator produces a credential-free snippet for public GET endpoints',
    str_starts_with($curlHealth, 'curl -X GET')
        && !str_contains($curlHealth, 'Authorization:')
        && $dev->canGenerateCurlSnippet('api/products.php')
        && str_contains($dev->generateCurlSnippet('api/products.php'), '/api/products.php'));
$curlShipping = $dev->generateCurlSnippet('api/shipping.php');
assertTest('Shipping cURL example includes the public action and required sample pincode',
    $dev->canGenerateCurlSnippet('api/shipping.php')
        && str_contains($curlShipping, 'action=check_pincode')
        && str_contains($curlShipping, 'pincode=395002'));
$curlWhatsApp = $dev->generateCurlSnippet('api/whatsapp.php');
assertTest('cURL generator refuses endpoints requiring CSRF, a session, or unsupported API-key authentication',
    $curlWhatsApp === ''
        && !$dev->canGenerateCurlSnippet('api/whatsapp.php')
        && !$dev->canGenerateCurlSnippet('api/cart.php')
        && $dev->generateCurlSnippet('api/system.php') === '');

// 4. API Health & Latency Monitor
$health = $dev->getApiHealth();
assertTest('API Health does not invent an unperformed probe score', $health['health_score'] === null && $health['status'] === 'unavailable');
assertTest('API Health does not invent latency', $health['avg_latency_ms'] === null);
assertTest('API Health returns endpoints matrix', !empty($health['endpoints']) && count($health['endpoints']) >= 5);
$developerOverviewSource = (string)file_get_contents(__DIR__ . '/../admin/developer/index.php');
$developerHealthSource = (string)file_get_contents(__DIR__ . '/../admin/developer/api-health.php');
$developerRegistrySource = (string)file_get_contents(__DIR__ . '/../admin/developer/api-registry.php');
$developerScriptSource = (string)file_get_contents(__DIR__ . '/../admin/developer/developer.js');
$developerQueueSource = (string)file_get_contents(__DIR__ . '/../admin/developer/queue.php');
$developerWebhooksSource = (string)file_get_contents(__DIR__ . '/../admin/developer/webhooks.php');
$developerMigrationsSource = (string)file_get_contents(__DIR__ . '/../admin/developer/migrations.php');
$developerManagerSource = (string)file_get_contents(__DIR__ . '/../src/DeveloperManager.php');
$developerDiagnosticsSource = (string)file_get_contents(__DIR__ . '/../admin/developer/diagnostics.php');
assertTest('Developer UI disables nonfunctional endpoint probe buttons and labels the API inventory accurately',
    str_contains($developerOverviewSource, 'Live endpoint probes and request telemetry are unavailable.')
        && str_contains($developerOverviewSource, 'Live request testing is unavailable.')
        && !str_contains($developerOverviewSource, 'live tester')
        && str_contains($developerOverviewSource, 'disabled aria-disabled="true"')
        && str_contains($developerOverviewSource, 'Endpoint inventory and current probe availability.')
        && str_contains($developerOverviewSource, 'Database::isDemoMode()')
        && !str_contains($developerOverviewSource, 'real-time response latency bars')
        && !str_contains($developerOverviewSource, 'DevStudio.pingEndpoint(')
        && str_contains($developerHealthSource, 'API Probe Availability')
        && str_contains($developerHealthSource, 'Measured Latency')
        && str_contains($developerHealthSource, 'Reload Endpoint Inventory')
        && str_contains($developerHealthSource, 'disabled aria-disabled="true"')
        && !str_contains($developerHealthSource, 'testHealthRow(')
        && str_contains($developerRegistrySource, 'API Registry &amp; cURL Examples')
        && !str_contains($developerRegistrySource, 'Interactive Playground')
        && str_contains($developerRegistrySource, 'Registry State')
        && str_contains($developerRegistrySource, 'disabled aria-disabled="true"')
        && !str_contains($developerRegistrySource, 'DevStudio.pingEndpoint(')
        && !str_contains($developerScriptSource, 'pingEndpoint'));
assertTest('Developer queue UI disables unavailable execution and retry controls without implying success',
    str_contains($developerQueueSource, 'Job execution, retries, and worker status are unavailable')
        && str_contains($developerQueueSource, 'disabled aria-disabled="true"')
        && !str_contains($developerQueueSource, 'DevStudio.runAllPendingJobs(')
        && !str_contains($developerQueueSource, 'DevStudio.runQueueJob(')
        && !str_contains($developerQueueSource, 'retryJob(')
        && !str_contains($developerScriptSource, 'runQueueJob')
        && !str_contains($developerScriptSource, 'runAllPendingJobs')
        && str_contains($developerQueueSource, 'getQueueReadStatus()')
        && str_contains($developerQueueSource, "['unavailable', 'query_error']")
        && !str_contains($developerQueueSource, 'Database::isMockMode()'));
assertTest('Developer queue and webhook pages normalize malformed GET filters before reading records',
    str_contains($developerQueueSource, '$rawFilterStatus = $_GET[\'status\'] ?? \'all\';')
        && str_contains($developerQueueSource, 'is_string($rawFilterStatus)')
        && str_contains($developerQueueSource, "['all', 'pending', 'running', 'completed', 'failed']")
        && str_contains($developerWebhooksSource, 'is_string($rawFilterStatus)')
        && str_contains($developerWebhooksSource, "['all', 'received', 'processing', 'processed', 'pending', 'delivered', 'failed']")
        && str_contains($developerWebhooksSource, 'is_string($rawFilterGateway)')
        && str_contains($developerWebhooksSource, 'is_string($rawFilterDirection)'));
assertTest('Developer migration page uses database read state instead of fixed live-schema claims',
    str_contains($developerMigrationsSource, "\$migStatus['read_status']")
        && str_contains($developerMigrationsSource, "\$migStatus['applied_count']")
        && str_contains($developerMigrationsSource, "\$migStatus['pending_count']")
        && str_contains($developerMigrationsSource, 'Applied and pending totals are unavailable.')
        && !str_contains($developerMigrationsSource, '100% Up to Date')
        && !str_contains($developerMigrationsSource, 'InnoDB')
        && !str_contains($developerMigrationsSource, '2026_09_12_13')
        && !str_contains($developerMigrationsSource, 'md5(')
        && !str_contains($developerManagerSource, 'Canonical Live'));
assertTest('Developer webhook and queue records distinguish sample data from database outages',
    str_contains($developerWebhooksSource, "['unavailable', 'query_error']")
        && str_contains($developerWebhooksSource, 'No empty result is assumed.')
        && !str_contains($developerWebhooksSource, 'Database::isMockMode()')
        && str_contains($developerOverviewSource, '$webhookCount === null')
        && str_contains($developerOverviewSource, 'Webhook records are unavailable; an empty list is not confirmed.')
        && str_contains($developerRegistrySource, 'API Registry &amp; cURL Examples')
        && str_contains($developerRegistrySource, 'Live requests are unavailable.')
        && !str_contains($developerRegistrySource, 'live test runner')
        && !str_contains($developerRegistrySource, '99.98%')
        && !str_contains($developerRegistrySource, 'live endpoint ping'));
assertTest('HMAC tool is labeled as a local calculation rather than webhook verification',
    str_contains($developerWebhooksSource, 'Local calculation only; no provider request')
        && str_contains($developerWebhooksSource, 'no signature verification')
        && str_contains($developerManagerSource, 'this does not verify a received webhook.'));
assertTest('Developer API key registry does not imply authentication or expose unsupported mutations',
    str_contains($developerDiagnosticsSource, 'Developer API key authentication, creation, and revocation are unavailable.')
        && str_contains($developerDiagnosticsSource, 'Listed records do not authorize API requests.')
        && str_contains($developerDiagnosticsSource, "['status'], ['unavailable', 'query_error']")
        && str_contains($developerDiagnosticsSource, 'Creation unavailable')
        && str_contains($developerDiagnosticsSource, 'Revocation unavailable')
        && str_contains($developerDiagnosticsSource, 'Registered only')
        && !str_contains($developerDiagnosticsSource, 'API Key Successfully Created!')
        && !str_contains($developerDiagnosticsSource, "DevStudio.post('api_key_create'")
        && !str_contains($developerDiagnosticsSource, "DevStudio.post('api_key_revoke'")
        && !str_contains($developerDiagnosticsSource, 'openCreateKeyModal(')
        && !str_contains($developerDiagnosticsSource, 'executeRevokeKey('));
assertTest('Developer registry disables cURL buttons when the current endpoint cannot run without session credentials',
    str_contains($developerRegistrySource, '$dev->canGenerateCurlSnippet((string)$key)')
        && str_contains($developerRegistrySource, 'cURL examples are limited to public GET endpoints')
        && !str_contains($developerManagerSource, 'dthub_live_YOUR_TOKEN'));

// 5. Endpoint Live Ping
$pingResult = $dev->pingEndpoint('/api/health.php', 'GET');
assertTest('Ping does not claim an HTTP response without making a request', $pingResult['status'] === 'unavailable' && $pingResult['status_code'] === null);
assertTest('Ping does not invent request latency', $pingResult['latency_ms'] === null);

// 6. Webhook Events
$webhooks = $dev->getWebhookEvents();
$webhookReadStatus = $dev->getWebhookReadStatus();
assertTest('Webhook ledger identifies demo, unavailable, and database read states',
    in_array($webhookReadStatus, ['database', 'demo', 'unavailable', 'query_error'], true)
        && is_array($webhooks)
        && ($webhookReadStatus !== 'unavailable' || $webhooks === [])
        && ($webhookReadStatus !== 'demo' || count($webhooks) >= 3));
$inbound = $dev->getWebhookEvents(['direction' => 'inbound']);
assertTest('Webhook events filter by inbound works',
    $dev->getWebhookReadStatus() === 'demo' ? count($inbound) >= 2 : ($dev->getWebhookReadStatus() === 'unavailable' ? $inbound === [] : is_array($inbound)));

// 7. Webhook Redelivery
$retryRes = $dev->retryWebhook('evt_fail_05');
assertTest('Webhook retry reports unavailable instead of faking delivery', ($retryRes['success'] ?? true) === false && $retryRes['status'] === 'unavailable');

// 8. HMAC-SHA256 Signature Sandbox
$hmacTest = $dev->testHmacSignature('razorpay', '{"order_id":123}', 'secret_xyz');
assertTest('HMAC calculator generates 64-char sha256 hex digest', strlen($hmacTest['calculated_signature']) === 64);
assertTest('HMAC calculator outputs proper gateway header', str_contains($hmacTest['headers_format'], 'X-Razorpay-Signature:'));
$cashfreeTimestamp = '1712345678';
$cashfreePayload = '{"type":"PAYMENT_SUCCESS_WEBHOOK"}';
$cashfreeSecret = 'cashfree_test_secret';
$cashfreeHmac = $dev->testHmacSignature('cashfree', $cashfreePayload, $cashfreeSecret, $cashfreeTimestamp);
$cashfreeExpected = base64_encode(hash_hmac('sha256', $cashfreeTimestamp . $cashfreePayload, $cashfreeSecret, true));
assertTest('Cashfree HMAC sandbox matches timestamp plus raw-body signature format',
    $cashfreeHmac['calculated_signature'] === $cashfreeExpected
        && str_contains($cashfreeHmac['headers_format'], 'x-webhook-timestamp: ' . $cashfreeTimestamp)
        && str_contains($cashfreeHmac['headers_format'], 'x-webhook-signature: ' . $cashfreeExpected));
$customHmac = $dev->testHmacSignature('custom', '{"event":"test"}', 'custom_secret');
assertTest('Custom webhook HMAC uses a raw-body hex digest and standard signature header',
    $customHmac['calculated_signature'] === hash_hmac('sha256', '{"event":"test"}', 'custom_secret')
        && str_contains($customHmac['headers_format'], 'X-Signature: ' . $customHmac['calculated_signature']));

// 9. Queue Statistics & Jobs
$qStats = $dev->getQueueStats();
assertTest('Queue statistics returns counts and a read status',
    array_key_exists('pending', $qStats) && array_key_exists('completed', $qStats) && array_key_exists('failed', $qStats)
        && in_array($qStats['read_status'] ?? '', ['database', 'demo', 'unavailable', 'query_error'], true));
$qJobs = $dev->getQueueJobs('all');
assertTest('Queue jobs are sample rows only in explicit demo mode',
    is_array($qJobs)
        && ($dev->getQueueReadStatus() !== 'unavailable' || $qJobs === [])
        && ($dev->getQueueReadStatus() !== 'demo' || count($qJobs) >= 3));

// 10. Queue Job Execution & Retry
$runRes = $dev->runQueueJob('job_rep_904');
assertTest('Queue run reports unavailable until a real handler exists', ($runRes['success'] ?? true) === false && $runRes['status'] === 'unavailable');
$retryJobRes = $dev->retryQueueJob('job_sync_905');
assertTest('Queue retry reports unavailable until retry handling exists', ($retryJobRes['success'] ?? true) === false && $retryJobRes['status'] === 'unavailable');

// 11. System Route Map & Completeness (Section 38 & 122)
$routes = $dev->getRouteMap();
assertTest('Route map contains admin and API routes', is_array($routes) && count($routes) >= 25);
$missingViews = array_filter($routes, fn($r) => ($r['file_exists'] ?? false) === false);
assertTest('Zero missing views in route map (Section 122 compliance)', count($missingViews) === 0, count($missingViews) . ' missing views found');

// 12. Safe System Diagnostics & Zero Secret Leakage
$diag = $dev->getDiagnostics();
assertTest('Diagnostics returns PHP version and server OS', !empty($diag['php_version']) && !empty($diag['server_os']));
assertTest('Diagnostics returns memory metrics', !empty($diag['memory_current']) && !empty($diag['memory_peak']));
assertTest('Diagnostics does not invent a database connection or latency', $diag['database_latency_ms'] === null && in_array($diag['database_status'], ['unavailable', 'unknown', 'degraded'], true));
assertTest('Diagnostics environment reports presence without revealing credentials', isset($diag['sanitized_env']['DB_PASS']) && !preg_match('/^[A-Za-z0-9_-]{8,}$/', $diag['sanitized_env']['DB_PASS']));

// 13. API Keys Management
$keyRegistryRead = $dev->getApiKeyRegistryRead();
$keys = $keyRegistryRead['keys'];
assertTest('API key registry reports its read state and returns only matching rows',
    in_array($keyRegistryRead['status'], ['database', 'demo', 'unavailable', 'query_error'], true)
        && is_array($keys)
        && $dev->getApiKeys() === $keys
        && ($keyRegistryRead['status'] !== 'unavailable' || $keys === []));
$originalPdo = Database::getConnection();
$originalDemoMode = Database::isDemoMode();
Database::setPdo(null, false);
DeveloperManager::resetInstance();
$unavailableManager = DeveloperManager::getInstance();
$unavailableKeyRead = $unavailableManager->getApiKeyRegistryRead();
$unavailableWebhookRows = $unavailableManager->getWebhookEvents();
$unavailableQueueRows = $unavailableManager->getQueueJobs();
$unavailableQueueStats = $unavailableManager->getQueueStats();
assertTest('API key registry does not substitute demo rows when database storage is unavailable',
    $unavailableKeyRead['status'] === 'unavailable' && $unavailableKeyRead['keys'] === []);
assertTest('Webhook and queue reads do not substitute demo rows during database outages',
    $unavailableManager->getWebhookReadStatus() === 'unavailable'
        && $unavailableWebhookRows === []
        && $unavailableManager->getQueueReadStatus() === 'unavailable'
        && $unavailableQueueRows === []
        && $unavailableQueueStats['read_status'] === 'unavailable'
        && $unavailableQueueStats['pending'] === null);

Database::setPdo(null, true);
DeveloperManager::resetInstance();
$demoManager = DeveloperManager::getInstance();
$demoKeyRead = $demoManager->getApiKeyRegistryRead();
$demoWebhookRows = $demoManager->getWebhookEvents();
$demoQueueRows = $demoManager->getQueueJobs();
assertTest('API key registry identifies explicit demo rows separately', $demoKeyRead['status'] === 'demo' && count($demoKeyRead['keys']) >= 1);
assertTest('Webhook and queue sample rows are returned only in explicit demo mode',
    $demoManager->getWebhookReadStatus() === 'demo'
        && count($demoWebhookRows) >= 3
        && $demoManager->getQueueReadStatus() === 'demo'
        && count($demoQueueRows) >= 3);

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $brokenRegistryPdo = new PDO('sqlite::memory:');
    $brokenRegistryPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    Database::setPdo($brokenRegistryPdo, false);
    DeveloperManager::resetInstance();
    $brokenRegistryDev = DeveloperManager::getInstance($brokenRegistryPdo);
    $queueInsert = $brokenRegistryPdo->prepare("INSERT INTO queue_jobs (job_id, job_type, status) VALUES (:job_id, 'test', :status)");
    for ($queueIndex = 1; $queueIndex <= 1001; $queueIndex++) {
        $queueInsert->execute([':job_id' => 'queue-count-' . $queueIndex, ':status' => $queueIndex % 2 === 0 ? 'completed' : 'pending']);
    }
    $completeQueueStats = $brokenRegistryDev->getQueueStats();
    assertTest('Queue statistics count every saved job, not only the latest 1,000 rows',
        $completeQueueStats['read_status'] === 'database'
            && $completeQueueStats['total'] === 1001
            && $completeQueueStats['pending'] === 501
            && $completeQueueStats['completed'] === 500);
    $canonicalMigrationFiles = glob(__DIR__ . '/../database/migrations/*.sql') ?: [];
    sort($canonicalMigrationFiles, SORT_STRING);
    if ($canonicalMigrationFiles === []) {
        assertTest('Developer migration ledger fixture has a canonical SQL file', false);
    } else {
        $brokenRegistryPdo->exec('CREATE TABLE _migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration TEXT NOT NULL, description TEXT NULL, applied_at TEXT NULL, execution_time_ms INTEGER NULL)');
        $migrationInsert = $brokenRegistryPdo->prepare('INSERT INTO _migrations (migration, description, applied_at, execution_time_ms) VALUES (:migration, :description, :applied_at, :execution_time_ms)');
        $firstMigrationName = basename($canonicalMigrationFiles[0]);
        $migrationInsert->execute([
            ':migration' => $firstMigrationName,
            ':description' => 'Test applied migration',
            ':applied_at' => '2026-12-20 12:00:00',
            ':execution_time_ms' => 17,
        ]);
        $migrationStatus = $brokenRegistryDev->getMigrationStatus();
        $normalizedMigrations = $brokenRegistryDev->getMigrations();
        $firstMigrationRecord = array_values(array_filter($normalizedMigrations, static fn(array $migration): bool => $migration['file'] === $firstMigrationName))[0] ?? [];
        assertTest('Developer migration manager derives applied totals from the database ledger',
            $migrationStatus['read_status'] === 'database'
                && $migrationStatus['available'] === true
                && $migrationStatus['applied_count'] === 1
                && ($firstMigrationRecord['status'] ?? '') === 'applied'
                && ($firstMigrationRecord['executed'] ?? false) === true
                && ($firstMigrationRecord['executed_at'] ?? '') === '2026-12-20 12:00:00'
                && ($firstMigrationRecord['path'] ?? '') === 'database/migrations/' . $firstMigrationName
                && strlen((string)($firstMigrationRecord['checksum'] ?? '')) === 64);
        $brokenRegistryPdo->exec('DROP TABLE _migrations');
        $unavailableMigrationStatus = $brokenRegistryDev->getMigrationStatus();
        $unknownMigrations = $brokenRegistryDev->getMigrations();
        assertTest('Developer migration manager keeps statuses unknown after a ledger query failure',
            $unavailableMigrationStatus['read_status'] === 'query_error'
                && $unavailableMigrationStatus['applied_count'] === null
                && $unavailableMigrationStatus['pending_count'] === null
                && !empty($unknownMigrations)
                && ($unknownMigrations[0]['status'] ?? '') === 'unknown'
                && array_key_exists('executed', $unknownMigrations[0])
                && $unknownMigrations[0]['executed'] === null
                && array_key_exists('executed_at', $unknownMigrations[0])
                && $unknownMigrations[0]['executed_at'] === null);
    }
    $brokenRegistryPdo->exec('DROP TABLE developer_api_keys');
    $queryErrorKeyRead = $brokenRegistryDev->getApiKeyRegistryRead();
    $brokenRegistryPdo->exec('DROP TABLE webhook_events');
    $queryErrorWebhookRows = $brokenRegistryDev->getWebhookEvents();
    $brokenRegistryPdo->exec('DROP TABLE queue_jobs');
    $queryErrorQueueStats = $brokenRegistryDev->getQueueStats();
    assertTest('API key registry separates query errors from confirmed empty results',
        $queryErrorKeyRead['status'] === 'query_error' && $queryErrorKeyRead['keys'] === []);
    assertTest('Webhook and queue query errors remain distinct from empty ledgers',
        $brokenRegistryDev->getWebhookReadStatus() === 'query_error'
            && $queryErrorWebhookRows === []
            && $queryErrorQueueStats['read_status'] === 'query_error'
            && $queryErrorQueueStats['pending'] === null);
} else {
    assertTest('API key registry query-error fixture requires SQLite', false);
}
Database::setPdo($originalPdo, $originalDemoMode);
DeveloperManager::resetInstance();
$dev = DeveloperManager::getInstance($originalPdo);

$newKey = $dev->createApiKey('Automated Unit Test Key', 'test_runner', ['test:run'], 100);
assertTest('API key creation does not return a token that would not be persisted or authenticated', empty($newKey['success']) && $newKey['plain_token'] === null);
$revokeRes = $dev->revokeApiKey(1);
assertTest('API key revocation does not claim unsupported persistence', $revokeRes === false);

$devApiHarness = __DIR__ . '/run_developer_api_action.php';
$invokeDeveloperApi = static function (array $payload) use ($devApiHarness): array {
    $encoded = base64_encode((string)json_encode($payload));
    $cmd = 'php ' . escapeshellarg($devApiHarness) . ' ' . escapeshellarg($encoded);
    return json_decode((string)shell_exec($cmd), true) ?: [];
};
$apiKeysReadResponse = $invokeDeveloperApi(['action' => 'api_keys']);
assertTest('Developer API key listing includes a database read state',
    ($apiKeysReadResponse['status'] ?? '') === 'success'
        && ($apiKeysReadResponse['read_status'] ?? '') === 'database'
        && is_array($apiKeysReadResponse['keys'] ?? null)
        && $apiKeysReadResponse['keys'] === []);
$apiPublicCurl = $invokeDeveloperApi(['action' => 'curl_snippet', 'endpoint' => 'api/search.php']);
$apiAdminCurl = $invokeDeveloperApi(['action' => 'curl_snippet', 'endpoint' => 'api/system.php']);
$apiShippingCurl = $invokeDeveloperApi(['action' => 'curl_snippet', 'endpoint' => 'api/shipping.php']);
assertTest('Developer cURL API returns a public GET snippet without a fake bearer credential',
    ($apiPublicCurl['status'] ?? '') === 'success'
        && str_starts_with((string)($apiPublicCurl['curl'] ?? ''), 'curl -X GET')
        && !str_contains((string)($apiPublicCurl['curl'] ?? ''), 'Authorization:'));
assertTest('Developer cURL API refuses an admin endpoint instead of inventing an API-key credential',
    ($apiAdminCurl['status'] ?? '') === 'unavailable'
        && str_contains((string)($apiAdminCurl['message'] ?? ''), 'Session, CSRF, and API-key authentication'));
assertTest('Developer cURL API returns a valid required-parameter example for public shipping GET',
    ($apiShippingCurl['status'] ?? '') === 'success'
        && str_contains((string)($apiShippingCurl['curl'] ?? ''), 'action=check_pincode')
        && str_contains((string)($apiShippingCurl['curl'] ?? ''), 'pincode=395002'));
$apiTelemetryResponse = $invokeDeveloperApi(['action' => 'telemetry']);
assertTest('Developer telemetry distinguishes unavailable lifetime total from bounded recent webhook rows',
    ($apiTelemetryResponse['status'] ?? '') === 'success'
        && array_key_exists('total_webhooks', $apiTelemetryResponse['data'] ?? [])
        && $apiTelemetryResponse['data']['total_webhooks'] === null
        && ($apiTelemetryResponse['data']['recent_webhooks_returned'] ?? null) === 0
        && ($apiTelemetryResponse['data']['webhooks_read_status'] ?? '') === 'database');
$apiCustomHmac = $invokeDeveloperApi([
    'action' => 'hmac_test',
    'gateway' => 'custom',
    'payload' => '{"event":"test"}',
    'secret' => 'custom_secret',
]);
assertTest('Developer HMAC API accepts the Custom gateway exposed by its UI',
    ($apiCustomHmac['status'] ?? '') === 'success'
        && ($apiCustomHmac['data']['gateway'] ?? '') === 'custom'
        && str_contains((string)($apiCustomHmac['data']['headers_format'] ?? ''), 'X-Signature:'));
$apiCashfreeHmacNewline = $invokeDeveloperApi([
    'action' => 'hmac_test',
    'gateway' => 'cashfree',
    'payload' => '{}',
    'secret' => 'cashfree_test_secret',
    'timestamp' => "1712345678\n",
]);
assertTest('Developer HMAC API rejects Cashfree timestamps with trailing newline characters',
    ($apiCashfreeHmacNewline['status'] ?? '') === 'error'
        && str_contains((string)($apiCashfreeHmacNewline['message'] ?? ''), 'numeric Cashfree webhook timestamp'));
$apiUnknownHmac = $invokeDeveloperApi([
    'action' => 'hmac_test',
    'gateway' => 'unknown',
    'payload' => '{}',
    'secret' => 'custom_secret',
]);
assertTest('Developer HMAC API still rejects unsupported gateway names',
    ($apiUnknownHmac['status'] ?? '') === 'error'
        && ($apiUnknownHmac['error'] ?? '') === 'invalid_field'
        && ($apiUnknownHmac['field'] ?? '') === 'gateway');
$apiWebhooksReadResponse = $invokeDeveloperApi(['action' => 'webhooks']);
assertTest('Developer webhook API identifies an empty database ledger as a successful database read',
    ($apiWebhooksReadResponse['status'] ?? '') === 'success'
        && ($apiWebhooksReadResponse['read_status'] ?? '') === 'database'
        && ($apiWebhooksReadResponse['count'] ?? null) === 0
        && ($apiWebhooksReadResponse['events'] ?? null) === []);
$apiQueueReadResponse = $invokeDeveloperApi(['action' => 'queue']);
assertTest('Developer queue API identifies an empty database queue as a successful database read',
    ($apiQueueReadResponse['status'] ?? '') === 'success'
        && ($apiQueueReadResponse['read_status'] ?? '') === 'database'
        && ($apiQueueReadResponse['jobs'] ?? null) === []
        && ($apiQueueReadResponse['stats']['pending'] ?? null) === 0);
$apiMigrationReadResponse = $invokeDeveloperApi(['action' => 'migrations']);
assertTest('Developer migration API reports a confirmed database ledger and pending files',
    ($apiMigrationReadResponse['status'] ?? '') === 'success'
        && ($apiMigrationReadResponse['available'] ?? false) === true
        && ($apiMigrationReadResponse['read_status'] ?? '') === 'database'
        && ($apiMigrationReadResponse['data']['summary']['pending_count'] ?? null) > 0
        && count($apiMigrationReadResponse['data']['migrations'] ?? []) > 0);
$apiMigrationReadErrorResponse = $invokeDeveloperApi(['action' => 'migrations', '_simulate_read_error' => 'migrations']);
assertTest('Developer migration API preserves ledger query failures and unknown row states',
    ($apiMigrationReadErrorResponse['status'] ?? '') === 'success'
        && ($apiMigrationReadErrorResponse['available'] ?? true) === false
        && ($apiMigrationReadErrorResponse['read_status'] ?? '') === 'query_error'
        && array_key_exists('pending_count', $apiMigrationReadErrorResponse['data']['summary'] ?? [])
        && $apiMigrationReadErrorResponse['data']['summary']['pending_count'] === null
        && ($apiMigrationReadErrorResponse['data']['migrations'][0]['status'] ?? '') === 'unknown');
$apiWebhookReadErrorResponse = $invokeDeveloperApi(['action' => 'webhooks', '_simulate_read_error' => 'webhook_events']);
assertTest('Developer webhook API reports a failed ledger query instead of successful empty results',
    ($apiWebhookReadErrorResponse['status'] ?? '') === 'error'
        && ($apiWebhookReadErrorResponse['read_status'] ?? '') === 'query_error'
        && ($apiWebhookReadErrorResponse['events'] ?? null) === []);
$apiQueueReadErrorResponse = $invokeDeveloperApi(['action' => 'queue', '_simulate_read_error' => 'queue_jobs']);
assertTest('Developer queue API reports a failed job query instead of zero jobs',
    ($apiQueueReadErrorResponse['status'] ?? '') === 'error'
        && ($apiQueueReadErrorResponse['read_status'] ?? '') === 'query_error'
        && ($apiQueueReadErrorResponse['jobs'] ?? null) === []
        && array_key_exists('pending', $apiQueueReadErrorResponse['stats'] ?? [])
        && $apiQueueReadErrorResponse['stats']['pending'] === null);
$apiQueueRun = $invokeDeveloperApi(['action' => 'queue_run']);
assertTest('Developer API queue_run returns error when no queue processor exists', ($apiQueueRun['status'] ?? '') === 'error' && ($apiQueueRun['result']['processed_count'] ?? -1) === 0);
$apiWebhookRetry = $invokeDeveloperApi(['action' => 'webhook_retry', 'event_id' => 'evt_fail_05']);
assertTest('Developer API webhook_retry refuses to claim redelivery', ($apiWebhookRetry['status'] ?? '') === 'error' && str_contains((string)($apiWebhookRetry['message'] ?? ''), 'not implemented'));
$apiKeyCreate = $invokeDeveloperApi(['action' => 'api_key_create', 'name' => 'Test key']);
assertTest('Developer API does not expose a non-persisted API key', ($apiKeyCreate['status'] ?? '') === 'error' && !isset($apiKeyCreate['data']['plain_token']));
$apiPing = $invokeDeveloperApi(['action' => 'api_ping', 'endpoint' => '/api/health.php']);
assertTest('Developer API ping does not return a simulated success response', ($apiPing['status'] ?? '') === 'error' && array_key_exists('latency_ms', $apiPing['ping'] ?? []) && $apiPing['ping']['latency_ms'] === null);

// 14. File-level Syntax Linting
$filesToLint = [
    __DIR__ . '/../src/DeveloperManager.php',
    __DIR__ . '/../api/developer.php',
    __DIR__ . '/../admin/developer/index.php',
    __DIR__ . '/../admin/developer/api-registry.php',
    __DIR__ . '/../admin/developer/api-health.php',
    __DIR__ . '/../admin/developer/webhooks.php',
    __DIR__ . '/../admin/developer/queue.php',
    __DIR__ . '/../admin/developer/routes.php',
    __DIR__ . '/../admin/developer/migrations.php',
    __DIR__ . '/../admin/developer/diagnostics.php',
    __DIR__ . '/../admin/includes/adminsidebar.php'
];

foreach ($filesToLint as $f) {
    $cleanPath = realpath($f) ?: $f;
    $basename = basename($f);
    $proc = proc_open(['php', '-l', $cleanPath], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $returnCode = proc_close($proc);
    $output = trim($stdout . ' ' . $stderr);
    assertTest("Syntax lint for {$basename}", $returnCode === 0, $output);
}

echo "\n───────────────────────────────────────────────────────────────────\n";
echo "📊 Results: {$passed} Passed, {$failed} Failed\n";
echo "───────────────────────────────────────────────────────────────────\n";

if ($failed > 0) {
    exit(1);
}
echo "✨ 100% SECTION 37 DEVELOPER ADMIN UNIT TESTS PASSED!\n";
exit(0);
