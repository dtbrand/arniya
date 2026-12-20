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
assertTest('cURL generator produces valid GET curl command', str_starts_with($curlHealth, 'curl -X GET'));
$curlWhatsApp = $dev->generateCurlSnippet('api/whatsapp.php');
assertTest('cURL generator produces valid POST curl command with body', str_starts_with($curlWhatsApp, 'curl -X POST') && str_contains($curlWhatsApp, '-d'));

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
$developerDiagnosticsSource = (string)file_get_contents(__DIR__ . '/../admin/developer/diagnostics.php');
assertTest('Developer UI disables nonfunctional endpoint probe buttons and labels the API inventory accurately',
    str_contains($developerOverviewSource, 'Live endpoint probes and request telemetry are unavailable.')
        && str_contains($developerOverviewSource, 'Live request testing is unavailable.')
        && !str_contains($developerOverviewSource, 'live tester')
        && str_contains($developerOverviewSource, 'disabled aria-disabled="true"')
        && str_contains($developerOverviewSource, 'Endpoint inventory and current probe availability.')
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
        && !str_contains($developerScriptSource, 'runAllPendingJobs'));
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

// 5. Endpoint Live Ping
$pingResult = $dev->pingEndpoint('/api/health.php', 'GET');
assertTest('Ping does not claim an HTTP response without making a request', $pingResult['status'] === 'unavailable' && $pingResult['status_code'] === null);
assertTest('Ping does not invent request latency', $pingResult['latency_ms'] === null);

// 6. Webhook Events
$webhooks = $dev->getWebhookEvents();
assertTest('Webhook events ledger returns records', is_array($webhooks) && count($webhooks) >= 3);
assertTest('Webhook ledger identifies demo records as non-persistent sample data', $dev->getWebhookReadStatus() === 'demo');
$inbound = $dev->getWebhookEvents(['direction' => 'inbound']);
assertTest('Webhook events filter by inbound works', count($inbound) >= 2);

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

// 9. Queue Statistics & Jobs
$qStats = $dev->getQueueStats();
assertTest('Queue statistics returns counts', isset($qStats['pending'], $qStats['completed'], $qStats['failed']));
$qJobs = $dev->getQueueJobs('all');
assertTest('Queue jobs list returns records', is_array($qJobs) && count($qJobs) >= 3);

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
$unavailableKeyRead = DeveloperManager::getInstance()->getApiKeyRegistryRead();
assertTest('API key registry does not substitute demo rows when database storage is unavailable',
    $unavailableKeyRead['status'] === 'unavailable' && $unavailableKeyRead['keys'] === []);

Database::setPdo(null, true);
DeveloperManager::resetInstance();
$demoKeyRead = DeveloperManager::getInstance()->getApiKeyRegistryRead();
assertTest('API key registry identifies explicit demo rows separately', $demoKeyRead['status'] === 'demo' && count($demoKeyRead['keys']) >= 1);

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $brokenRegistryPdo = new PDO('sqlite::memory:');
    $brokenRegistryPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    Database::setPdo($brokenRegistryPdo, false);
    DeveloperManager::resetInstance();
    $brokenRegistryDev = DeveloperManager::getInstance($brokenRegistryPdo);
    $brokenRegistryPdo->exec('DROP TABLE developer_api_keys');
    $queryErrorKeyRead = $brokenRegistryDev->getApiKeyRegistryRead();
    assertTest('API key registry separates query errors from confirmed empty results',
        $queryErrorKeyRead['status'] === 'query_error' && $queryErrorKeyRead['keys'] === []);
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
