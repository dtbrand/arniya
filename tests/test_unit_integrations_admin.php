<?php
/**
 * DT Brand's & Jai Hanuman Tex — Section 32: Integrations Admin Unit Test Suite
 * Validates gateway health, strict secret masking, 5-point safe diagnostics,
 * connection pings, webhooks, REST API actions, and UI security standards.
 */

declare(strict_types=1);

require_once __DIR__ . '/../src/IntegrationManager.php';
require_once __DIR__ . '/../src/AdminInput.php';
use DT\Services\IntegrationManager;
use DTBrand\AdminInput;

class IntegrationsAdminTest
{
    private int $passed = 0;
    private int $failed = 0;
    private array $failures = [];
    private IntegrationManager $manager;

    public function __construct()
    {
        // Standalone mock manager for clean unit testing
        $this->manager = new IntegrationManager(null, true);
    }

    private function assert(bool $condition, string $testName, string $details = ''): void
    {
        if ($condition) {
            $this->passed++;
            echo "  [PASS] {$testName}\n";
        } else {
            $this->failed++;
            $msg = "  [FAIL] {$testName}" . ($details ? " - {$details}" : '');
            $this->failures[] = $msg;
            echo "{$msg}\n";
        }
    }

    public function runAll(): void
    {
        echo "\n=======================================================\n";
        echo "  DT BRAND'S & JAI HANUMAN TEX — SECTION 32 INTEGRATIONS TEST\n";
        echo "=======================================================\n\n";

        $this->testDefaultIntegrationsSeeded();
        $this->testCategoryFiltering();
        $this->testMandatorySecretMaskingGuarantee();
        $this->testGetBySlug();
        $this->testToggleStatus();
        $this->testSaveConfigPreservesMaskedSecrets();
        $this->testConnectionTesting();
        $this->testSafeFivePointDiagnostics();
        $this->testIntegrationLogs();
        $this->testIntegrationStats();
        $this->testIntegrationReadSourceStatus();
        $this->testDualRelativeAdminguardAcrossAllPages();
        $this->testZeroEmojisAndRealVectorSVGStandard();
        $this->testRestApiEndpoints();

        echo "\n-------------------------------------------------------\n";
        echo "RESULTS: {$this->passed} PASSED, {$this->failed} FAILED.\n";
        echo "-------------------------------------------------------\n\n";

        if ($this->failed > 0) {
            echo "FAILURES:\n" . implode("\n", $this->failures) . "\n";
            exit(1);
        }
    }

    private function testDefaultIntegrationsSeeded(): void
    {
        echo "--- 1. Default Integrations Suite ---\n";
        $all = $this->manager->getAll();
        $this->assert(count($all) >= 8, 'Default integrations count >= 8', 'Found: ' . count($all));

        $slugs = array_column($all, 'slug');
        $expectedSlugs = ['razorpay', 'cashfree', 'delhivery', 'bluedart', 'tci', 'whatsapp', 'email', 'sms'];
        foreach ($expectedSlugs as $slug) {
            $this->assert(in_array($slug, $slugs, true), "Gateway seeded: {$slug}");
        }
    }

    private function testCategoryFiltering(): void
    {
        echo "\n--- 2. Category Filtering ---\n";
        $payment = $this->manager->getAll('payment');
        $this->assert(count($payment) >= 2, 'Payment category count >= 2');
        foreach ($payment as $p) {
            $this->assert($p['category'] === 'payment', "Item {$p['slug']} belongs to payment");
        }

        $shipping = $this->manager->getAll('shipping');
        $this->assert(count($shipping) >= 3, 'Shipping category count >= 3 (Delhivery, BlueDart, TCI)');
        foreach ($shipping as $s) {
            $this->assert($s['category'] === 'shipping', "Item {$s['slug']} belongs to shipping");
        }

        $messaging = $this->manager->getAll('messaging');
        $this->assert(count($messaging) >= 3, 'Messaging category count >= 3 (WhatsApp, Email, SMS)');
        foreach ($messaging as $m) {
            $this->assert($m['category'] === 'messaging', "Item {$m['slug']} belongs to messaging");
        }
    }

    private function testMandatorySecretMaskingGuarantee(): void
    {
        echo "\n--- 3. Mandatory Secret Masking Guarantee (Zero Secret Exposure) ---\n";
        $all = $this->manager->getAll();
        $sensitiveKeys = ['api_key', 'api_secret', 'secret_key', 'auth_token', 'access_token', 'webhook_secret', 'password', 'license_key'];

        foreach ($all as $item) {
            $config = $item['config'] ?? [];
            foreach ($config as $k => $v) {
                if (in_array(strtolower($k), $sensitiveKeys, true)) {
                    $this->assert(
                        is_string($v) && strpos($v, '••••') !== false,
                        "Sensitive key '{$k}' in '{$item['slug']}' is strictly masked",
                        "Actual value: {$v}"
                    );
                }
            }
        }

        $arbitraryConfig = $this->manager->maskConfig([
            'apiKey' => 'private-api-key-value',
            'refresh_token' => 123456789,
            'credentials' => ['value' => 'private-credential-value'],
            'nested' => ['Authorization' => 'Bearer private-auth-value'],
            'mode' => 'production'
        ]);
        $maskedJson = json_encode($arbitraryConfig);
        $this->assert(
            is_string($maskedJson)
                && !str_contains($maskedJson, 'private-api-key-value')
                && !str_contains($maskedJson, '123456789')
                && !str_contains($maskedJson, 'private-credential-value')
                && !str_contains($maskedJson, 'private-auth-value'),
            'Camel-case, numeric, credential, and nested authorization secrets are all masked'
        );
        $this->assert(($arbitraryConfig['mode'] ?? null) === 'production', 'Non-secret integration config remains readable after masking');
    }

    private function testGetBySlug(): void
    {
        echo "\n--- 4. Single Gateway Lookup ---\n";
        $rzp = $this->manager->getBySlug('razorpay');
        $this->assert($rzp !== null && $rzp['slug'] === 'razorpay', 'Lookup razorpay succeeded');
        $this->assert($rzp['name'] === 'Razorpay Payments', 'Razorpay display name correct');
        $this->assert(!empty($rzp['webhook_url']), 'Razorpay has active webhook endpoint');

        $nonExistent = $this->manager->getBySlug('non_existent_gateway_xyz');
        $this->assert($nonExistent === null, 'Lookup non-existent gateway returns null');
    }

    private function testToggleStatus(): void
    {
        echo "\n--- 5. Toggle Status Management ---\n";
        $resDisable = $this->manager->toggleStatus('cashfree', false);
        $this->assert($resDisable === false, 'Demo mode refuses to report a non-persistent gateway toggle as saved');
        $cfDisabled = $this->manager->getBySlug('cashfree');
        $this->assert((int)$cfDisabled['is_enabled'] === 1, 'Cashfree mock state remains unchanged after rejected toggle');
        $this->assert($cfDisabled['status'] === 'active', 'Cashfree mock status remains active after rejected toggle');

        $resEnable = $this->manager->toggleStatus('cashfree', true);
        $this->assert($resEnable === false, 'Demo mode refuses to report a non-persistent gateway toggle as saved');
        $cfEnabled = $this->manager->getBySlug('cashfree');
        $this->assert((int)$cfEnabled['is_enabled'] === 1, 'Cashfree is_enabled is 1');
        $this->assert($cfEnabled['status'] === 'active', 'Cashfree mock status remains active');
    }

    private function testSaveConfigPreservesMaskedSecrets(): void
    {
        echo "\n--- 6. Config Saving & Secret Preservation ---\n";
        // Attempt to save config with masked secret bullets submitted
        $updatePayload = [
            'api_key' => 'rzp_live_••••••••••••', // masked
            'api_secret' => '••••••••••••••••',     // masked
            'mode' => 'production_hardened',        // new setting
            'auto_capture' => 1
        ];

        $saved = $this->manager->saveConfig('razorpay', $updatePayload);
        $this->assert($saved === false, 'Demo mode refuses to report a non-persistent config save as successful');

        $updatedRaw = $this->manager->getRawConfig('razorpay');
        $this->assert($updatedRaw['mode'] !== 'production_hardened', 'Rejected demo config update leaves the mock config unchanged');
        $this->assert(!empty($updatedRaw['api_key']), 'Original secret was preserved and not blanked');
    }

    private function testConnectionTesting(): void
    {
        echo "\n--- 7. Connection Testing & Latency Pings ---\n";
        $gateways = ['razorpay', 'delhivery', 'bluedart', 'tci', 'whatsapp', 'email', 'sms'];

        foreach ($gateways as $slug) {
            $res = $this->manager->testConnection($slug);
            $this->assert($res['success'] === false, "Connection test for {$slug} does not claim an unperformed probe succeeded");
            $this->assert($res['status'] === 'unavailable' && $res['http_status'] === null, "No fabricated HTTP response is returned for {$slug}");
            $this->assert($res['latency_ms'] === null, "No fabricated latency is returned for {$slug}");
            $this->assert(str_contains($res['diagnosis'], 'not implemented'), "Unavailable connector is explained for {$slug}");
        }
    }

    private function testSafeFivePointDiagnostics(): void
    {
        echo "\n--- 8. Safe 5-Point Diagnostic Suite ---\n";
        $diag = $this->manager->runDiagnostics('whatsapp');
        $this->assert($diag['success'] === false, 'Diagnostics do not claim unavailable probes passed');
        $this->assert($diag['all_passed'] === false && $diag['status'] === 'unavailable', 'Unavailable diagnostics are explicitly marked');
        $this->assert(count($diag['checks']) === 0, 'No synthetic diagnostic checks are returned');
    }

    private function testIntegrationLogs(): void
    {
        echo "\n--- 9. Integration Request Logging ---\n";
        $logged = $this->manager->logRequest('delhivery', 'tracking_sync', 'success', 200, 75, 'https://track.delhivery.com/api', '{"awb":"12891"}', '{"status":"Delivered"}', '127.0.0.1');
        $this->assert($logged === false, 'Demo-only in-memory log writes are not reported as persisted');

        $logs = $this->manager->getLogs('delhivery', 'success', 5);
        $this->assert(!empty($logs), 'getLogs retrieved logged records');
        $this->assert($logs[0]['integration_slug'] === 'delhivery', 'Most recent log is for delhivery');
        $this->assert($logs[0]['action'] === 'tracking_sync', 'Action matches tracking_sync');
        $this->assert($this->manager->getLogsReadStatus() === 'demo', 'Mock request log source is explicitly identified as demo');

        $this->manager->logRequest('email', 'redaction_test', 'success', 200, 1, null, '{"api_key":"must-not-leak","safe":"visible"}');
        $redacted = $this->manager->getLogs('email', 'success', 5);
        $this->assert(!empty($redacted) && strpos((string)$redacted[0]['payload_summary'], 'must-not-leak') === false && strpos((string)$redacted[0]['payload_summary'], '••••') !== false, 'Credential-like fields are masked in integration logs');

        if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $emptyLogPdo = new PDO('sqlite::memory:');
            $emptyLogPdo->exec('CREATE TABLE integration_logs (id INTEGER PRIMARY KEY, integration_slug TEXT, status TEXT)');
            $dbLogManager = new IntegrationManager($emptyLogPdo);
            $this->assert($dbLogManager->getLogs() === [] && $dbLogManager->getLogsReadStatus() === 'database', 'A successful empty database result is not replaced by demo rows');

            $brokenLogManager = new IntegrationManager(new PDO('sqlite::memory:'));
            $this->assert($brokenLogManager->getLogs() === [] && $brokenLogManager->getLogsReadStatus() === 'query_error', 'A failed log query is reported without demo fallback');
        }
    }

    private function testIntegrationStats(): void
    {
        echo "\n--- 10. Dashboard Aggregate Stats ---\n";
        $stats = $this->manager->getStats();
        $this->assert($stats['total_integrations'] >= 8, 'Total integrations >= 8');
        $this->assert($stats['active_integrations'] >= 8, 'Active integrations >= 8');
        $this->assert($stats['connected_gateways'] === null, 'Live connectivity remains unknown until a real connector probe runs');
        $this->assert($stats['average_latency_ms'] === null, 'Average latency stays unavailable until real probes run');
        $this->assert($stats['webhook_health_score'] === null, 'Webhook delivery health stays unavailable without a delivery probe');
        $dashboard = (string)file_get_contents(__DIR__ . '/../admin/integrations/index.php');
        $this->assert(str_contains($dashboard, "\$stats['connected_gateways'] === null ? '—'") && str_contains($dashboard, 'Live connector probes unavailable'), 'Integrations dashboard shows an unknown value and explains the unavailable probe');
    }

    private function testIntegrationReadSourceStatus(): void
    {
        echo "\n--- 11. Integration Storage Source Status ---\n";
        $this->manager->getAll();
        $this->assert($this->manager->getIntegrationsReadStatus() === 'demo', 'Sample integration records identify their demo source');

        $outageManager = new IntegrationManager(null, false);
        $this->assert($outageManager->getAll() === [] && $outageManager->getIntegrationsReadStatus() === 'unavailable', 'An unavailable database never returns sample integration rows');
        $this->assert($outageManager->getBySlug('razorpay') === null && $outageManager->getIntegrationsReadStatus() === 'unavailable', 'An unavailable database cannot resolve a sample gateway');
        $outageStats = $outageManager->getStats();
        $this->assert(($outageStats['total_integrations'] ?? -1) === 0 && ($outageStats['demo'] ?? true) === false, 'Unavailable integration stats do not count demo rows');
        $this->assert($outageManager->getLogs() === [] && $outageManager->getLogsReadStatus() === 'unavailable', 'An unavailable database never returns sample integration logs');
        $this->assert($outageManager->logRequest('razorpay', 'outage_probe') === false, 'An unavailable database does not append synthetic integration logs');
        $this->assert(($outageManager->testConnection('razorpay')['demo'] ?? true) === false, 'An unavailable database is not labelled as demo by the connection API');
        $outageDiagnostics = $outageManager->runDiagnostics('razorpay');
        $this->assert(($outageDiagnostics['status'] ?? '') === 'unavailable' && ($outageDiagnostics['demo'] ?? true) === false, 'Unavailable integration storage does not look like a missing gateway or demo diagnostics');

        if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $emptyPdo = new PDO('sqlite::memory:');
            $emptyPdo->exec('CREATE TABLE integrations (id INTEGER PRIMARY KEY, slug TEXT, category TEXT, config_json TEXT)');
            $emptyManager = new IntegrationManager($emptyPdo);
            $this->assert($emptyManager->getAll() === [] && $emptyManager->getIntegrationsReadStatus() === 'database', 'A reachable empty integrations table is distinguished from demo data');

            $brokenManager = new IntegrationManager(new PDO('sqlite::memory:'));
            $this->assert($brokenManager->getAll() === [] && $brokenManager->getIntegrationsReadStatus() === 'query_error', 'A missing integrations table is reported as a storage query error');
            $this->assert(!$brokenManager->saveConfig('razorpay', ['mode' => 'live']), 'Configuration writes fail closed when stored config cannot be read');

            $writePdo = new PDO('sqlite::memory:');
            if (method_exists($writePdo, 'createFunction')) {
                $writePdo->createFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
            } else {
                $writePdo->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
            }
            $writePdo->exec('CREATE TABLE integrations (id INTEGER PRIMARY KEY, slug TEXT UNIQUE, name TEXT, category TEXT, status TEXT, is_enabled INTEGER, config_json TEXT, updated_at TEXT)');
            $writePdo->exec('CREATE TABLE integration_logs (id INTEGER PRIMARY KEY, integration_slug TEXT, action TEXT, status TEXT, http_status INTEGER, latency_ms INTEGER, endpoint TEXT, payload_summary TEXT, response_summary TEXT, ip_address TEXT, created_at TEXT)');
            $writePdo->exec("INSERT INTO integrations (slug, name, category, status, is_enabled, config_json) VALUES ('razorpay', 'Razorpay', 'payment', 'inactive', 0, '{\"api_secret\":\"keep-this-secret\",\"mode\":\"test\"}')");
            $writeManager = new IntegrationManager($writePdo);
            $this->assert($writeManager->toggleStatus('razorpay', false), 'An already-applied integration toggle returns success idempotently');
            $this->assert($writeManager->toggleStatus('razorpay', true), 'A real saved integration toggle succeeds');
            $this->assert($writeManager->saveConfig('razorpay', ['api_secret' => '••••••••', 'mode' => 'live']), 'A valid stored integration config saves');
            $savedConfig = $writeManager->getRawConfig('razorpay');
            $this->assert(($savedConfig['api_secret'] ?? '') === 'keep-this-secret' && ($savedConfig['mode'] ?? '') === 'live', 'Saving masked config preserves the stored secret and updates ordinary settings');
            $this->assert(!$writeManager->saveConfig('razorpay', ['mode' => ['nested' => 'invalid']]), 'Nested config values are rejected');
            $this->assert(!$writeManager->saveConfig('missing-provider', ['mode' => 'live']), 'Unknown integration config cannot report a successful save');
        }
    }

    private function testDualRelativeAdminguardAcrossAllPages(): void
    {
        echo "\n--- 11. Fail-Closed Adminguard Verification ---\n";
        $files = [
            'admin/integrations/index.php',
            'admin/integrations/payment.php',
            'admin/integrations/shipping.php',
            'admin/integrations/messaging.php',
            'admin/integrations/webhooks.php',
            'admin/integrations/diagnostics.php',
            'admin/integrations/logs.php'
        ];

        foreach ($files as $f) {
            $path = __DIR__ . '/../' . $f;
            $this->assert(is_file($path), "File exists: {$f}");
            $content = file_get_contents($path);
            $hasGuard = strpos($content, "__DIR__ . '/../includes/adminguard.php'") !== false
                && strpos($content, 'if (!is_file($__dtg))') !== false
                && strpos($content, 'require_once $__dtg;') !== false;
            $this->assert($hasGuard, "Fail-closed adminguard check present in {$f}");
        }

        foreach ($files as $f) {
            $content = (string)file_get_contents(__DIR__ . '/../' . $f);
            $this->assert(
                str_contains($content, "require_once __DIR__ . '/../../src/Database.php';")
                    && str_contains($content, '\\DTBrand\\Database::getConnection()'),
                "Integration page uses the shared database connection: {$f}"
            );
        }

        $integrationJs = (string)file_get_contents(__DIR__ . '/../admin/integrations/integrations.js');
        $this->assert(substr_count($integrationJs, "(window.dtAdminFetch || fetch)('/api/integrations.php'") >= 3, 'Integration POST actions use the admin CSRF fetch helper');
        $this->assert(str_contains($integrationJs, 'control.checked = !isChecked') && str_contains($integrationJs, 'finally(() => { if (control) control.disabled = false; })'), 'Failed toggles restore switch state and release the control');
        $logPage = (string)file_get_contents(__DIR__ . '/../admin/integrations/logs.php');
        $this->assert(str_contains($logPage, 'getLogsReadStatus') && str_contains($logPage, 'Demo integration log examples'), 'Integration log page identifies demo and unavailable sources');
        $this->assert(str_contains($logPage, "choiceFromQuery(\$_GET, 'slug', \$slugChoices, 'all')")
            && str_contains($logPage, "choiceFromQuery(\$_GET, 'status', \$statusChoices, 'all')")
            && str_contains($logPage, "choiceFromQuery(\$_GET, 'limit', \$limitChoices, '50')"), 'Integration log filters are scalar-safe and allowlisted before manager reads');
        $this->assert(AdminInput::choiceFromQuery(['slug' => ['razorpay']], 'slug', ['all', 'razorpay'], 'all') === 'all'
            && AdminInput::choiceFromQuery(['status' => 'unknown'], 'status', ['all', 'success', 'failed', 'warning'], 'all') === 'all'
            && AdminInput::choiceFromQuery(['limit' => '100'], 'limit', ['25', '50', '100'], '50') === '100', 'Integration log filters reject arrays and unsupported options while preserving valid values');
        foreach (['index.php', 'payment.php', 'shipping.php', 'messaging.php', 'diagnostics.php', 'webhooks.php'] as $page) {
            $source = (string)file_get_contents(__DIR__ . '/../admin/integrations/' . $page);
            $this->assert(!str_contains($source, 'Database::isMockMode()') && str_contains($source, "'unavailable'"), "Integration page {$page} distinguishes outages from demo data");
        }
    }

    private function testZeroEmojisAndRealVectorSVGStandard(): void
    {
        echo "\n--- 12. 100% Real Vector SVG Icon Standard (Zero Emojis) ---\n";
        $files = [
            'admin/integrations/index.php',
            'admin/integrations/payment.php',
            'admin/integrations/shipping.php',
            'admin/integrations/messaging.php',
            'admin/integrations/webhooks.php',
            'admin/integrations/diagnostics.php',
            'admin/integrations/logs.php'
        ];

        foreach ($files as $f) {
            $content = file_get_contents(__DIR__ . '/../' . $f);
            // Verify real vector SVG tags are present
            $svgCount = substr_count($content, '<svg');
            $this->assert($svgCount >= 5, "Real vector SVG icons present in {$f} (Found: {$svgCount})");

            // Verify button styling mandate
            $hasStyledButtons = strpos($content, 'dt-btn') !== false || strpos($content, 'adm-btn') !== false;
            $this->assert($hasStyledButtons, "Luxury styled buttons mandate met in {$f}");
        }
    }

    private function testRestApiEndpoints(): void
    {
        echo "\n--- 13. REST API Endpoint Action Suite ---\n";
        $harness = __DIR__ . '/run_api_action.php';

        $actions = [
            ['method' => 'GET', 'url' => 'api/integrations.php?action=stats'],
            ['method' => 'GET', 'url' => 'api/integrations.php?action=list&category=payment'],
            ['method' => 'GET', 'url' => 'api/integrations.php?action=detail&slug=delhivery'],
            ['method' => 'GET', 'url' => 'api/integrations.php?action=logs'],
            ['method' => 'GET', 'url' => 'api/integrations.php?action=diagnostics&slug=whatsapp'],
            ['method' => 'POST', 'url' => 'api/integrations.php', 'post' => ['action' => 'test_connection', 'slug' => 'bluedart']],
            ['method' => 'POST', 'url' => 'api/integrations.php', 'post' => ['action' => 'save_config', 'slug' => 'razorpay', 'config' => ['mode' => 'test']]],
            ['method' => 'POST', 'url' => 'api/integrations.php', 'post' => ['action' => 'toggle', 'slug' => 'tci', 'is_enabled' => 1]]
        ];

        foreach ($actions as $act) {
            $postArg = isset($act['post']) ? escapeshellarg(base64_encode(json_encode($act['post']))) : '""';
            $method = $act['method'];
            $url = $act['url'];
            $cmd = 'php "' . $harness . '" ' . $method . ' ' . escapeshellarg($url) . ' ' . $postArg . ' none';
            $output = shell_exec($cmd);
            $this->assert(!empty($output), "API action {$url} executed");
            $json = json_decode((string)$output, true);
            $this->assert(is_array($json) && ($json['success'] ?? null) === false && ($json['error'] ?? '') === 'unauthorized', "API action {$url} fails closed without persisted admin authentication");
        }
    }
}

$test = new IntegrationsAdminTest();
$test->runAll();
