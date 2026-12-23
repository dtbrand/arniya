<?php
/**
 * tests/test_unit_api_security_headers_uploads.php
 * Automated Test Suite for Sections 55–61:
 * - Section 55 & 56: Enterprise API Security & Completeness (Admin lockdown of all admin endpoints)
 * - Section 57: Safe Error Handling & Diagnostics (dt_api_error_response, correlation ID, error masking)
 * - Section 58: Safe Public Diagnostics (api/health.php zero-leakage check)
 * - Section 59: Secure Upload Architecture (MIME verification, derived extensions, .htaccess execution block)
 * - Section 60 & 61: Security Headers & HTTPS Cookie Security (CORS, CSRF headers, Permissions-Policy, HSTS, X-Frame-Options)
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/session.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/MarketingConsentManager.php';
require_once __DIR__ . '/../api/_guard.php';
require_once __DIR__ . '/../api/auth_action.php';
require_once __DIR__ . '/../api/cors.php';

use DTBrand\Database;

$passed = 0;
$failed = 0;
$tests  = [];

function run_test(string $name, callable $fn): void {
    global $passed, $failed, $tests;
    try {
        $result = $fn();
        if ($result === true) {
            $passed++;
            $tests[] = ['name' => $name, 'status' => 'PASS', 'error' => null];
            echo "  [PASS] {$name}\n";
        } else {
            $failed++;
            $tests[] = ['name' => $name, 'status' => 'FAIL', 'error' => 'Returned false'];
            echo "  [FAIL] {$name}: Returned false\n";
        }
    } catch (\Throwable $e) {
        $failed++;
        $tests[] = ['name' => $name, 'status' => 'FAIL', 'error' => $e->getMessage()];
        echo "  [FAIL] {$name}: " . $e->getMessage() . "\n";
    }
}

/**
 * Robust cross-platform subprocess invoker via proc_open stdin pipe.
 * Uses register_shutdown_function to capture http_response_code and output even after exit;.
 */
function invoke_endpoint(string $scriptRelativePath, ?array $session = null, array $get = [], array $post = [], array $server = [], array $setupSql = [], ?string $inspectSql = null, bool $mockDatabase = false, bool $seedGuestCart = false): array {
    $target = realpath(__DIR__ . '/../' . $scriptRelativePath);
    if (!$target || !file_exists($target)) {
        return ['status' => 404, 'body' => '', 'json' => null];
    }

    $code = "<?php\n";
    $code .= "register_shutdown_function(function() {\n";
    $code .= "    global \$testPdo, \$inspectSql;\n";
    $code .= "    \$out = ob_get_clean();\n";
    $code .= "    \$code = http_response_code();\n";
    $code .= "    \$meta = ['status' => \$code, 'output' => \$out];\n";
    $code .= "    if (is_string(\$inspectSql) && \$inspectSql !== '') { try { \$meta['inspect'] = \$testPdo->query(\$inspectSql)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable \$e) { \$meta['inspect_error'] = \$e->getMessage(); } }\n";
    $code .= "    echo '__DT_SPLIT__' . json_encode(\$meta);\n";
    $code .= "});\n";
    $code .= "ob_start();\n";
    $code .= "require_once " . var_export(__DIR__ . '/../src/Database.php', true) . ";\n";
    if ($seedGuestCart) {
        $code .= "\$testPdo = class_exists('Pdo\\\\Sqlite') ? new \\Pdo\\Sqlite('sqlite::memory:') : new PDO('sqlite::memory:');\n";
    } else {
        $code .= "\$testPdo = new PDO('sqlite::memory:');\n";
    }
    $code .= "\$testPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);\n";
    $code .= "\$testPdo->exec(\"CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, role TEXT, status TEXT)\");\n";
    $code .= "\$testPdo->exec(\"CREATE TABLE integrations (id INTEGER PRIMARY KEY, slug TEXT, category TEXT, config_json TEXT)\");\n";
    $code .= "\$testPdo->exec(\"INSERT INTO users (id,name,email,role,status) VALUES (1,'Test Owner','owner@example.test','super_admin','active'),(2,'Test Admin','admin@example.test','admin','active'),(3,'Test Catalog','catalog@example.test','catalog_staff','active'),(4,'Test Staff','staff@example.test','staff','active'),(5,'Test Support','support@example.test','support_staff','active')\");\n";
    $code .= "\$testPdo->exec(\"CREATE TABLE admin_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT UNIQUE, user_id INTEGER, user_name TEXT, role TEXT, ip_address TEXT, user_agent TEXT, device_type TEXT, status TEXT, last_activity TEXT, created_at TEXT)\");\n";
    $code .= "\$testPdo->exec(\"CREATE TABLE admin_role_permissions (role_slug TEXT, module TEXT, action TEXT)\");\n";
    $code .= "\$testPdo->exec(\"CREATE TABLE security_events (id INTEGER PRIMARY KEY AUTOINCREMENT, category TEXT, severity TEXT, actor_id INTEGER, actor_name TEXT, description TEXT, metadata_json TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT)\");\n";
    $code .= "\$testPdo->exec(\"CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, phone TEXT, type TEXT, requested_trade_type TEXT NULL, status TEXT, kyc_status TEXT DEFAULT 'unverified', lifetime_spend NUMERIC, password_hash TEXT)\");\n";
    $code .= "\$testPdo->exec(\"INSERT INTO customers VALUES (1,'Wholesale Test','919100000001','wholesale',NULL,'active','verified',1000,'api-test-password-1'),(2,'Retail Test','919100000002','retail',NULL,'active','unverified',500,'api-test-password-2'),(3,'Reseller Test','919100000003','reseller',NULL,'active','verified',750,'api-test-password-3'),(5,'Wishlist Customer','919100000005','retail',NULL,'active','unverified',0,'api-test-password-5')\");\n";
    $code .= "\$testPdo->exec(\"CREATE TABLE customer_whatsapp_marketing_consent_events (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, consent_state TEXT NOT NULL, source TEXT NOT NULL DEFAULT 'account_settings', recorded_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)\");\n";
    foreach ($setupSql as $setupStatement) {
        if (is_string($setupStatement) && trim($setupStatement) !== '') {
            $code .= "\$testPdo->exec(" . var_export($setupStatement, true) . ");\n";
        }
    }
    $code .= "\\DTBrand\\Database::setPdo(\$testPdo, " . ($mockDatabase ? 'true' : 'false') . ");\n";
    $code .= "\$inspectSql = " . var_export($inspectSql, true) . ";\n";
    $code .= "if (session_status() === PHP_SESSION_NONE) session_start();\n";
    if ($session !== null) {
        $code .= "\$_SESSION = " . var_export($session, true) . ";\n";
    } else {
        $code .= "\$_SESSION = [];\n";
    }
    // Synthetic admin sessions in endpoint tests must mirror a real login:
    // authentication requires an active persisted registry row, not only PHP
    // session fields. Missing-row denial is covered by the dedicated session
    // revocation suite.
    $code .= "if (!empty(\$_SESSION['admin_logged_in']) && is_array(\$_SESSION['admin_user'] ?? null)) { try { \$testAdmin = \$_SESSION['admin_user']; \$testAdminId = (int)(\$testAdmin['id'] ?? 0); \$testAdminRole = strtolower((string)(\$testAdmin['role'] ?? \$_SESSION['admin_role'] ?? '')); if (\$testAdminId > 0 && \$testAdminRole !== '') { \$testAdminName = (string)(\$testAdmin['name'] ?? 'Test Administrator'); \$testAdminInsert = \$testPdo->prepare(\"INSERT INTO admin_sessions (session_id,user_id,user_name,role,ip_address,user_agent,device_type,status,last_activity,created_at) VALUES (?,?,?,?,?,?,'test','active',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)\"); \$testAdminInsert->execute([session_id(), \$testAdminId, \$testAdminName, \$testAdminRole, '127.0.0.1', 'API security test']); } } catch (Throwable \$testAdminSessionError) {} }\n";
    $code .= "if (is_array(\$_SESSION['user'] ?? null) && (int)(\$_SESSION['user']['id'] ?? 0) > 0 && empty(\$_SESSION['customer_credential_fingerprint'])) { try { \$credentialStmt = \$testPdo->prepare('SELECT password_hash FROM customers WHERE id = ? LIMIT 1'); \$credentialStmt->execute([(int)\$_SESSION['user']['id']]); \$credentialHash = \$credentialStmt->fetchColumn(); if (is_string(\$credentialHash) && \$credentialHash !== '') \$_SESSION['customer_credential_fingerprint'] = hash('sha256', \$credentialHash); } catch (Throwable \$credentialError) {} }\n";
    if ($seedGuestCart) {
        $code .= "if (method_exists(\$testPdo, 'createFunction')) { \$testPdo->createFunction('NOW', static fn() => gmdate('Y-m-d H:i:s')); } else { \$testPdo->sqliteCreateFunction('NOW', static fn() => gmdate('Y-m-d H:i:s')); }\n";
        $code .= "\$testPdo->exec(\"CREATE TABLE IF NOT EXISTS cart_items (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NULL, session_id TEXT NOT NULL, product_id INTEGER NOT NULL, variant_id INTEGER NULL, color TEXT NULL, size TEXT NULL, lot_type TEXT NOT NULL DEFAULT 'single', quantity INTEGER NOT NULL DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)\");\n";
        $code .= "\$testPdo->prepare(\"INSERT INTO cart_items (customer_id, session_id, product_id, variant_id, color, size, lot_type, quantity) VALUES (NULL, ?, 101, NULL, 'Navy', 'M', 'single', 2)\")->execute([session_id()]);\n";
    }
    $code .= "\$_GET = " . var_export($get, true) . ";\n";
    $code .= "\$_POST = " . var_export($post, true) . ";\n";
    $code .= "\$_REQUEST = array_merge(\$_GET, \$_POST);\n";
    $code .= "\$_SERVER = array_merge([\n";
    $code .= "    'REQUEST_METHOD' => " . var_export($post ? 'POST' : 'GET', true) . ",\n";
    $code .= "    'REMOTE_ADDR' => '127.0.0.1',\n";
    $code .= "    'HTTP_HOST' => 'localhost',\n";
    $code .= "    'SCRIPT_NAME' => " . var_export('/' . ltrim($scriptRelativePath, '/'), true) . ",\n";
    $code .= "], " . var_export($server, true) . ");\n";
    $code .= "require " . var_export($target, true) . ";\n";

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w']
    ];
    $proc = proc_open('php', $descriptors, $pipes);
    if (!is_resource($proc)) {
        return ['status' => 0, 'body' => '', 'json' => null];
    }
    fwrite($pipes[0], $code);
    fclose($pipes[0]);
    $raw = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);

    $parts = explode('__DT_SPLIT__', $raw);
    if (count($parts) < 2) {
        $json = json_decode($raw, true);
        return ['status' => 200, 'body' => $raw, 'json' => $json];
    }
    $meta = json_decode($parts[1], true);
    $status = (!empty($meta['status']) && is_numeric($meta['status'])) ? (int)$meta['status'] : 200;
    $body = $meta['output'] ?? '';
    return [
        'status' => $status,
        'body'   => $body,
        'json'   => json_decode($body, true),
        'inspect' => $meta['inspect'] ?? null,
        'inspect_error' => $meta['inspect_error'] ?? null,
    ];
}

echo "\n========================================================================\n";
echo "   DT BRAND'S ENTERPRISE API SECURITY & HEADERS SUITE (SECTIONS 55–61)\n";
echo "========================================================================\n\n";

// ============================================================================
// SECTION 55 & 56: ENTERPRISE API SECURITY & ADMIN LOCKDOWN
// ============================================================================
echo "--- Sections 55 & 56: API Security & Admin Lockdown ---\n";

run_test("Sec55.1: api/reports.php Blocks Unauthenticated Access (401)", function() {
    $res = invoke_endpoint('api/reports.php', null, ['action' => 'dashboard_kpis']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.1a: Reports and exports accept GET only", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $postExport = invoke_endpoint('api/reports.php', $superAdmin, [], ['action' => 'export', 'type' => 'customers']);
    $patchReport = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'dashboard_kpis'], [], ['REQUEST_METHOD' => 'PATCH']);
    return $postExport['status'] === 405
        && ($postExport['json']['error'] ?? '') === 'method_not_allowed'
        && $patchReport['status'] === 405
        && ($patchReport['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.1b: Reports API rejects array-shaped date filters", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $res = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'sales', 'range' => ['today']]);
    return $res['status'] === 400
        && ($res['json']['error'] ?? '') === 'invalid_query'
        && ($res['json']['field'] ?? '') === 'range';
});

run_test("Sec55.1c: Operating expense API gates ledger access and validates dates and CSRF", function() {
    $manager = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'manager']];
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'expense-test-csrf'];
    $deniedRead = invoke_endpoint('api/expenses.php', $manager, ['action' => 'list'], [], [], ["UPDATE users SET role = 'manager' WHERE id = 2"]);
    $invalidDate = invoke_endpoint('api/expenses.php', $superAdmin, ['action' => 'list', 'from_date' => '2026-02-30']);
    $missingCsrf = invoke_endpoint('api/expenses.php', $superAdmin, [], [
        'action' => 'create', 'amount' => '20.00', 'category' => 'fees', 'description' => 'CSRF guard probe',
        'incurred_on' => '2026-12-20', 'idempotency_key' => str_repeat('a', 32),
    ], ['REQUEST_METHOD' => 'POST']);
    $expenseSchema = "CREATE TABLE operating_expense_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT, entry_type TEXT NOT NULL, amount_signed DECIMAL(12,2) NOT NULL,
        category TEXT NOT NULL, description TEXT NOT NULL, incurred_on TEXT NOT NULL, vendor TEXT NULL,
        reference_text TEXT NULL, reverses_entry_id INTEGER NULL UNIQUE, idempotency_hash TEXT NOT NULL UNIQUE,
        request_fingerprint TEXT NOT NULL, recorded_by INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )";
    $created = invoke_endpoint('api/expenses.php', $superAdmin, [], [
        'action' => 'create', 'csrf_token' => 'expense-test-csrf', 'amount' => '42.50', 'category' => 'fees',
        'description' => 'Gateway statement fee', 'incurred_on' => '2026-12-20', 'vendor' => 'Payment provider',
        'reference_text' => 'FEE-2026-12', 'idempotency_key' => str_repeat('6', 32),
    ], ['REQUEST_METHOD' => 'POST'], [$expenseSchema], 'SELECT entry_type, amount_signed, category, description, recorded_by FROM operating_expense_ledger');
    $expenseExportSchema = "CREATE TABLE operating_expense_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT, entry_type TEXT NOT NULL, amount_signed DECIMAL(12,2) NOT NULL,
        category TEXT NOT NULL, description TEXT NOT NULL, incurred_on TEXT NOT NULL, vendor TEXT NULL,
        reference_text TEXT NULL, reverses_entry_id INTEGER NULL, idempotency_hash TEXT NOT NULL,
        request_fingerprint TEXT NOT NULL, recorded_by INTEGER NULL, created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )";
    $expenseExportRow = "INSERT INTO operating_expense_ledger
        (entry_type, amount_signed, category, description, incurred_on, vendor, reference_text, idempotency_hash, request_fingerprint)
        VALUES ('expense', 42.50, 'fees', 'Gateway statement fee', '2026-12-20', 'Payment provider', 'FEE-2026-12', 'expense-export-test', 'expense-export-test')";
    $managerExpenseGrant = "INSERT INTO admin_role_permissions (role_slug, module, action) VALUES ('manager', 'reports', 'manage_expenses')";
    $managerExportGrant = "INSERT INTO admin_role_permissions (role_slug, module, action) VALUES ('manager', 'reports', 'export')";
    $expenseExportDenied = invoke_endpoint('api/expenses.php', $manager, ['action' => 'export'], [], [], [
        "UPDATE users SET role = 'manager' WHERE id = 2", $expenseExportSchema, $expenseExportRow, $managerExpenseGrant,
    ]);
    $expenseExportAllowed = invoke_endpoint('api/expenses.php', $manager, ['action' => 'export'], [], [], [
        "UPDATE users SET role = 'manager' WHERE id = 2", $expenseExportSchema, $expenseExportRow, $managerExpenseGrant, $managerExportGrant,
    ]);
    $unauthenticated = invoke_endpoint('api/expenses.php', null, ['action' => 'list']);
    $ok = $deniedRead['status'] === 403 && ($deniedRead['json']['error'] ?? '') === 'forbidden'
        && $invalidDate['status'] === 400 && ($invalidDate['json']['error'] ?? '') === 'invalid_filter'
        && $missingCsrf['status'] === 403 && ($missingCsrf['json']['error'] ?? '') === 'csrf_invalid'
        && $created['status'] === 200 && ($created['json']['success'] ?? false) === true
        && count($created['inspect'] ?? []) === 1 && (float)($created['inspect'][0]['amount_signed'] ?? 0) === 42.5
        && ($created['inspect'][0]['entry_type'] ?? '') === 'expense' && (int)($created['inspect'][0]['recorded_by'] ?? 0) === 1
        && $expenseExportDenied['status'] === 403 && ($expenseExportDenied['json']['error'] ?? '') === 'forbidden'
        && $expenseExportAllowed['status'] === 200 && str_contains($expenseExportAllowed['body'], 'Gateway statement fee')
        && $unauthenticated['status'] === 401 && ($unauthenticated['json']['error'] ?? '') === 'unauthorized';
    if (!$ok) fwrite(STDERR, 'Expense API security results: ' . json_encode(array_map(static fn(array $result): array => ['status' => $result['status'], 'json' => $result['json']], [$deniedRead, $invalidDate, $missingCsrf, $expenseExportDenied, $expenseExportAllowed, $unauthenticated])) . "\n");
    return $ok;
});

run_test("Sec55.1d: OpenAPI customer, expense, and backup contracts match live routes", function() {
    $customerApi = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $backupApi = (string)file_get_contents(__DIR__ . '/../api/system/backup.php');
    $expenseApi = (string)file_get_contents(__DIR__ . '/../api/expenses.php');
    $openApi = (string)file_get_contents(__DIR__ . '/../docs/openapi.yaml');
    $customerStart = strpos($openApi, '  /api/customers.php:');
    $customerEnd = $customerStart === false ? false : strpos($openApi, "\n  /api/expenses.php:", $customerStart);
    $expenseStart = strpos($openApi, '  /api/expenses.php:');
    $expenseEnd = $expenseStart === false ? false : strpos($openApi, "\n  /api/payments.php:", $expenseStart);
    $backupStart = strpos($openApi, '  /api/system/backup.php:');
    if ($customerStart === false || $customerEnd === false || $expenseStart === false || $expenseEnd === false || $backupStart === false) return false;
    $customerSpec = substr($openApi, $customerStart, $customerEnd - $customerStart);
    $expenseSpec = substr($openApi, $expenseStart, $expenseEnd - $expenseStart);
    $backupSpec = substr($openApi, $backupStart);
    foreach (['list', 'credit_receipts', 'balance_adjustments'] as $action) {
        if (!str_contains($customerApi, "'{$action}'") || !str_contains($customerSpec, $action)) return false;
    }
    $customerActions = ['create', 'update', 'delete', 'update_status', 'update_type', 'update_kyc_status', 'update_credit', 'record_credit_receipt', 'adjust_balance', 'log_export'];
    foreach ($customerActions as $action) {
        if (!str_contains($customerApi, "'{$action}'") || !str_contains($customerSpec, $action)) return false;
    }
    return str_contains($customerApi, "\$requestMethod === 'DELETE' ? ['delete']")
        && str_contains($customerSpec, '    delete:')
        && str_contains($customerSpec, 'application/x-www-form-urlencoded:')
        && str_contains($customerSpec, 'X-CSRF-Token')
        && str_contains($backupApi, "'list' => 'GET'")
        && str_contains($backupApi, "'download' => 'GET'")
        && str_contains($backupApi, "'create' => 'POST'")
        && str_contains($backupApi, "'verify' => 'POST'")
        && str_contains($backupSpec, 'enum: [list, download]')
        && str_contains($backupSpec, 'enum: [create, verify]')
        && str_contains($backupSpec, 'name:')
        && !str_contains($backupSpec, '- name: file')
        && str_contains($expenseApi, "['list', 'export']")
        && str_contains($expenseApi, "['create', 'reverse']")
        && str_contains($expenseSpec, 'enum: [list, export]')
        && str_contains($expenseSpec, 'enum: [create, reverse]')
        && str_contains($expenseSpec, 'reports.manage_expenses')
        && str_contains($expenseSpec, 'reports.export');
});

run_test("Sec55.2: api/notifications.php Blocks Unauthenticated Access (401)", function() {
    $res = invoke_endpoint('api/notifications.php', null, ['action' => 'list']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.2c: Notification API rejects malformed action selectors", function() {
    $res = invoke_endpoint('api/notifications.php', null, ['action' => ['delete']]);
    return $res['status'] === 400 && ($res['json']['error'] ?? '') === 'invalid_action';
});

run_test("Sec55.2d: Notification feed rejects malformed limits and unread filters", function() {
    $limit = invoke_endpoint('api/notifications.php', null, ['limit' => ['50']]);
    $unread = invoke_endpoint('api/notifications.php', null, ['unread_only' => 'maybe']);
    $api = (string)file_get_contents(__DIR__ . '/../api/notifications.php');
    return $limit['status'] === 400
        && ($limit['json']['error'] ?? '') === 'invalid_limit'
        && $unread['status'] === 400
        && str_contains($api, 'min(100, (int)$rawLimit)');
});
run_test("Sec55.2e: Notification actions reject malformed IDs, text, pagination, and retry lists", function() {
    $id = invoke_endpoint('api/notifications.php', null, [], ['action' => 'delete', 'id' => ['1']]);
    $text = invoke_endpoint('api/notifications.php', null, [], ['action' => 'create', 'title' => ['News']]);
    $limit = invoke_endpoint('api/notifications.php', null, ['action' => 'logs', 'limit' => ['50']]);
    $logIds = invoke_endpoint('api/notifications.php', null, [], ['action' => 'batch_retry', 'log_ids' => [['1'], '2']]);
    return $id['status'] === 400
        && ($id['json']['error'] ?? '') === 'invalid_id'
        && $text['status'] === 400
        && ($text['json']['error'] ?? '') === 'invalid_field'
        && $limit['status'] === 400
        && $logIds['status'] === 400;
});

run_test("Sec55.2g: Failed notification API paginates beyond the first 100 records", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $setup = [
        'CREATE TABLE notification_logs (id INTEGER PRIMARY KEY, channel TEXT, recipient TEXT, recipient_name TEXT, message TEXT, subject TEXT, status TEXT)',
    ];
    $rows = [];
    for ($id = 1; $id <= 205; $id++) {
        $rows[] = "($id, 'email', 'buyer$id@example.test', 'Buyer $id', 'Order update', 'Order update', 'failed')";
    }
    $setup[] = 'INSERT INTO notification_logs (id, channel, recipient, recipient_name, message, subject, status) VALUES ' . implode(',', $rows);

    $pageOne = invoke_endpoint('api/notifications.php', $session, ['action' => 'failed', 'limit' => '100', 'offset' => '0'], [], [], $setup);
    $pageTwo = invoke_endpoint('api/notifications.php', $session, ['action' => 'failed', 'limit' => '100', 'offset' => '100'], [], [], $setup);
    $pageThree = invoke_endpoint('api/notifications.php', $session, ['action' => 'failed', 'limit' => '100', 'offset' => '200'], [], [], $setup);
    return $pageOne['status'] === 200
        && $pageTwo['status'] === 200
        && $pageThree['status'] === 200
        && ($pageOne['json']['total_count'] ?? 0) === 205
        && ($pageOne['json']['offset'] ?? -1) === 0
        && ($pageOne['json']['limit'] ?? 0) === 100
        && ($pageOne['json']['has_more'] ?? false) === true
        && count($pageOne['json']['failed_messages'] ?? []) === 100
        && ($pageTwo['json']['offset'] ?? -1) === 100
        && ($pageTwo['json']['has_more'] ?? false) === true
        && count($pageTwo['json']['failed_messages'] ?? []) === 100
        && ($pageThree['json']['offset'] ?? -1) === 200
        && ($pageThree['json']['has_more'] ?? true) === false
        && count($pageThree['json']['failed_messages'] ?? []) === 5;
});

run_test("Sec55.2f: Notification feed and mark-read are scoped to the signed-in admin recipient", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin'], 'csrf_token' => 'test-csrf'];
    $setup = [
        'CREATE TABLE notifications (id INTEGER PRIMARY KEY, user_id INTEGER NULL, customer_id INTEGER NULL, type TEXT, title TEXT, message TEXT, link TEXT, is_read INTEGER DEFAULT 0, created_at TEXT)',
        "INSERT INTO notifications (id,user_id,title,message,is_read) VALUES (1,2,'Admin notice','Admin message',0),(2,99,'Other recipient notice','Other message',0)",
        "INSERT INTO notifications (id,customer_id,title,message,is_read) VALUES (3,77,'Customer notice','Customer message',0)",
    ];
    $missingId = invoke_endpoint('api/notifications.php', $session, [], [
        'action' => 'mark_read', 'csrf_token' => 'test-csrf',
    ], [], $setup, 'SELECT id, user_id, customer_id, is_read FROM notifications ORDER BY id');
    if ($missingId['status'] !== 400
        || ($missingId['json']['error'] ?? '') !== 'invalid_id'
        || count($missingId['inspect'] ?? []) !== 3
        || (int)($missingId['inspect'][0]['is_read'] ?? 1) !== 0
        || (int)($missingId['inspect'][1]['is_read'] ?? 1) !== 0
        || (int)($missingId['inspect'][2]['is_read'] ?? 1) !== 0) {
        return false;
    }
    $singleId = invoke_endpoint('api/notifications.php', $session, [], [
        'action' => 'mark_read', 'id' => 1, 'csrf_token' => 'test-csrf',
    ], [], $setup, 'SELECT id, user_id, customer_id, is_read FROM notifications ORDER BY id');
    if ($singleId['status'] !== 200
        || ($singleId['json']['success'] ?? false) !== true
        || count($singleId['inspect'] ?? []) !== 3
        || (int)($singleId['inspect'][0]['is_read'] ?? 0) !== 1
        || (int)($singleId['inspect'][1]['is_read'] ?? 1) !== 0
        || (int)($singleId['inspect'][2]['is_read'] ?? 1) !== 0) {
        return false;
    }
    $foreignId = invoke_endpoint('api/notifications.php', $session, [], [
        'action' => 'mark_read', 'id' => 2, 'csrf_token' => 'test-csrf',
    ], [], $setup, 'SELECT id, user_id, customer_id, is_read FROM notifications ORDER BY id');
    $customerId = invoke_endpoint('api/notifications.php', $session, [], [
        'action' => 'mark_read', 'id' => 3, 'csrf_token' => 'test-csrf',
    ], [], $setup, 'SELECT id, user_id, customer_id, is_read FROM notifications ORDER BY id');
    $feed = invoke_endpoint('api/notifications.php', $session, [], [], [], $setup);
    $feedRows = $feed['json']['notifications'] ?? null;
    return $foreignId['status'] === 404
        && (int)($foreignId['inspect'][1]['is_read'] ?? 1) === 0
        && $customerId['status'] === 404
        && (int)($customerId['inspect'][2]['is_read'] ?? 1) === 0
        && $feed['status'] === 200
        && is_array($feedRows)
        && count($feedRows) === 1
        && (int)($feedRows[0]['id'] ?? 0) === 1
        && (int)($feed['json']['unread_count'] ?? -1) === 1;
});

run_test("Sec55.2a: Notification destructive GET actions are rejected before execution", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $deleteTemplate = invoke_endpoint('api/notifications.php', $session, ['action' => 'delete_template', 'id' => 1]);
    $deleteNotice = invoke_endpoint('api/notifications.php', $session, ['action' => 'delete', 'id' => 1]);
    return $deleteTemplate['status'] === 405
        && ($deleteTemplate['json']['error'] ?? '') === 'method_not_allowed'
        && $deleteNotice['status'] === 405
        && ($deleteNotice['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.2b: Notification template deletion requires delete permission", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/notifications.php', $session, [], [
        'action' => 'delete_template', 'id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.3: api/seed_demo_catalog.php Blocks Unauthenticated Access (401)", function() {
    $res = invoke_endpoint('api/seed_demo_catalog.php', null);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.3a: WhatsApp CRM API blocks anonymous private actions", function() {
    $res = invoke_endpoint('api/whatsapp.php', null, [], ['action' => 'broadcast']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.3b: WhatsApp CRM API enforces CSRF on admin writes", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => str_repeat('b', 64)];
    $res = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'broadcast']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.3b1: WhatsApp writes reject GET and require POST plus CSRF", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $getTemplateSave = invoke_endpoint('api/whatsapp.php', $session, ['action' => 'save_template', 'title' => 'Injected'], []);
    $getTemplateDelete = invoke_endpoint('api/whatsapp.php', $session, ['action' => 'delete_template', 'id' => '1'], []);
    $getLeadUpdate = invoke_endpoint('api/whatsapp.php', $session, ['action' => 'update_lead_status', 'lead_id' => '2', 'status' => 'suspended'], []);
    $malformedAction = invoke_endpoint('api/whatsapp.php', null, ['action' => ['save_template']], []);
    $postTemplateWithoutCsrf = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'save_template', 'title' => 'No CSRF', 'content' => 'Test']);
    $postTemplateDeleteWithoutCsrf = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'delete_template', 'id' => '1']);
    $postLeadWithoutCsrf = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => '2', 'status' => 'suspended']);
    $read = invoke_endpoint('api/whatsapp.php', null, ['action' => 'get_info']);
    return $getTemplateSave['status'] === 405
        && ($getTemplateSave['json']['error'] ?? '') === 'method_not_allowed'
        && $getTemplateDelete['status'] === 405
        && ($getTemplateDelete['json']['error'] ?? '') === 'method_not_allowed'
        && $getLeadUpdate['status'] === 405
        && ($getLeadUpdate['json']['error'] ?? '') === 'method_not_allowed'
        && $malformedAction['status'] === 400
        && ($malformedAction['json']['error'] ?? '') === 'invalid_action'
        && $postTemplateWithoutCsrf['status'] === 403
        && ($postTemplateWithoutCsrf['json']['error'] ?? '') === 'csrf_invalid'
        && $postTemplateDeleteWithoutCsrf['status'] === 403
        && ($postTemplateDeleteWithoutCsrf['json']['error'] ?? '') === 'csrf_invalid'
        && $postLeadWithoutCsrf['status'] === 403
        && ($postLeadWithoutCsrf['json']['error'] ?? '') === 'csrf_invalid'
        && $read['status'] === 200
        && ($read['json']['success'] ?? false) === true;
});

run_test("Sec55.3b2: Public WhatsApp links bound input and preserve paise", function() {
    $oversizedText = invoke_endpoint('api/whatsapp.php', null, [
        'action' => 'generate_link', 'text' => str_repeat('x', 2001)
    ]);
    $arrayType = invoke_endpoint('api/whatsapp.php', null, [
        'action' => 'generate_link', 'type' => ['order']
    ]);
    $invalidPrice = invoke_endpoint('api/whatsapp.php', null, [
        'action' => 'generate_link', 'type' => 'product_enquiry', 'price' => '12.345'
    ]);
    $missingOrder = invoke_endpoint('api/whatsapp.php', null, [
        'action' => 'generate_link', 'type' => 'order'
    ]);
    $validPrice = invoke_endpoint('api/whatsapp.php', null, [
        'action' => 'generate_link', 'type' => 'product_enquiry', 'product_name' => 'Silk Saree', 'price' => '1234.50'
    ]);

    return $oversizedText['status'] === 400
        && ($oversizedText['json']['error'] ?? '') === 'invalid_link_field'
        && $arrayType['status'] === 400
        && ($arrayType['json']['error'] ?? '') === 'invalid_link_type'
        && $invalidPrice['status'] === 400
        && ($invalidPrice['json']['error'] ?? '') === 'invalid_link_price'
        && $missingOrder['status'] === 400
        && ($missingOrder['json']['error'] ?? '') === 'invalid_order_number'
        && $validPrice['status'] === 200
        && str_contains((string)($validPrice['json']['message'] ?? ''), '₹1,234.50');
});

run_test("Sec55.3a1: Guarded API proxy paths resolve to their permission modules", function() {
    $expected = [
        '/api/products/index.php' => 'products',
        '/api/categories/index.php' => 'products',
        '/api/orders/index.php' => 'orders',
        '/api/customers/index.php' => 'customers',
        '/api/notifications/index.php' => 'notifications',
        '/api/shipping/index.php' => 'shipping',
        '/api/whatsapp/index.php' => 'notifications',
        '/api/whatsapp/audience.php' => 'customers',
        '/api/media/index.php' => 'products'
    ];
    $originalScript = $_SERVER['SCRIPT_NAME'] ?? null;
    foreach ($expected as $script => $module) {
        $_SERVER['SCRIPT_NAME'] = $script;
        if (dt_api_permission_module() !== $module) {
            if ($originalScript === null) unset($_SERVER['SCRIPT_NAME']); else $_SERVER['SCRIPT_NAME'] = $originalScript;
            return false;
        }
    }
    if ($originalScript === null) unset($_SERVER['SCRIPT_NAME']); else $_SERVER['SCRIPT_NAME'] = $originalScript;
    return true;
});

run_test("Sec55.3a2: Module audit reads use permissions supported by that module", function() {
    return dt_api_permission_action_for_module('shipping', 'view shipping audit logs') === 'view'
        && dt_api_permission_action_for_module('reviews', 'view review audit logs') === 'view_logs'
        && dt_api_permission_action_for_module('system', 'view audit logs') === 'view_logs';
});

run_test("Sec55.3a2a: Permission inference ignores non-string request hints", function() {
    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldGet = $_GET ?? [];
    $oldPost = $_POST ?? [];
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET = ['action' => ['export']];
    $_POST = ['action' => ['delete'], 'operation' => ['purge'], 'op' => ['write']];
    $result = dt_api_permission_action('view orders') === 'view';
    if ($oldMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $oldMethod;
    $_GET = $oldGet;
    $_POST = $oldPost;
    return $result;
});

run_test("Sec55.3a2b: Brand CRUD intents map to their distinct permission actions", function() {
    $originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $originalGet = $_GET ?? [];
    $originalPost = $_POST ?? [];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = [];
    $_POST = [];
    $result = dt_api_permission_action('create product brands') === 'create'
        && dt_api_permission_action('edit product brands') === 'edit'
        && dt_api_permission_action('delete product brands') === 'delete'
        && dt_api_permission_action('edit product brand logos') === 'edit';
    if ($originalMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $originalMethod;
    $_GET = $originalGet;
    $_POST = $originalPost;
    return $result;
});

run_test("Sec55.3a2e: Archive and restore intents map to their dedicated RBAC actions", function() {
    $originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $originalGet = $_GET ?? [];
    $originalPost = $_POST ?? [];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = [];
    $_POST = [];
    $result = dt_api_permission_action('archive products') === 'archive'
        && dt_api_permission_action('restore product') === 'restore'
        && dt_api_permission_action('unarchive product') === 'restore'
        && dt_api_permission_action('delete archived products') === 'delete';
    if ($originalMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $originalMethod;
    $_GET = $originalGet;
    $_POST = $originalPost;
    return $result;
});

run_test("Sec55.3a2c: Brand reads and deletions enforce the caller's product permissions", function() {
    $catalogStaff = ['admin_logged_in' => true, 'admin_user' => ['id' => 3, 'role' => 'catalog_staff'], 'csrf_token' => 'test-csrf'];
    $restrictedStaff = ['admin_logged_in' => true, 'admin_user' => ['id' => 4, 'role' => 'staff']];
    $delete = invoke_endpoint('api/brands.php', $catalogStaff, [], ['action' => 'delete', 'id' => '1', 'csrf_token' => 'test-csrf']);
    $read = invoke_endpoint('api/brands.php', $restrictedStaff, ['action' => 'list']);
    return $delete['status'] === 403
        && ($delete['json']['error'] ?? '') === 'forbidden'
        && $read['status'] === 403
        && ($read['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.3a2d: Creating a brand cannot upsert and overwrite an existing slug", function() {
    $brandApi = (string)file_get_contents(__DIR__ . '/../api/brands.php');
    return str_contains($brandApi, 'duplicate_brand_slug')
        && str_contains($brandApi, 'http_response_code(409)')
        && !str_contains($brandApi, 'ON DUPLICATE KEY UPDATE');
});

run_test("Sec55.3a3: Every actual return lifecycle intent requires approval permission", function() {
    $originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $originalGet = $_GET ?? [];
    $originalPost = $_POST ?? [];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = [];
    $_POST = [];
    $expectedIntents = [
        'approve' => 'approve return request',
        'reject' => 'reject return request',
        'schedule_pickup' => 'schedule return pickup',
        'mark_received' => 'record return receipt',
        'mark_inspected' => 'complete return inspection',
    ];
    $source = (string)file_get_contents(__DIR__ . '/../api/returns.php');
    foreach ($expectedIntents as $action => $intent) {
        if (!str_contains($source, "'{$action}' => '{$intent}'")) {
            if ($originalMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $originalMethod;
            $_GET = $originalGet;
            $_POST = $originalPost;
            return false;
        }
        if (dt_api_permission_action_for_module('orders', $intent) !== 'approve') {
            if ($originalMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $originalMethod;
            $_GET = $originalGet;
            $_POST = $originalPost;
            return false;
        }
    }
    if ($originalMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $originalMethod;
    $_GET = $originalGet;
    $_POST = $originalPost;
    return true;
});

run_test("Sec55.3a3a: Return state and durable audit event commit or roll back together", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $tables = [
        'CREATE TABLE order_returns (id INTEGER PRIMARY KEY, return_number TEXT, status TEXT, admin_notes TEXT, updated_at TEXT, courier_partner TEXT, awb_number TEXT, customer_message TEXT)',
        "INSERT INTO order_returns (id,return_number,status,admin_notes) VALUES (1,'RET-AUDIT-FAIL','requested','')",
        'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT, user_id INTEGER, user_name TEXT, actor_role TEXT, action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT, new_values TEXT, status TEXT NOT NULL DEFAULT \'success\', details TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $rejectAudit = $tables;
    $rejectAudit[] = "CREATE TRIGGER reject_return_audit BEFORE INSERT ON audit_logs WHEN NEW.action = 'return_approve' BEGIN SELECT RAISE(ABORT, 'audit storage unavailable'); END";
    $failedAudit = invoke_endpoint('api/returns.php', $session, [], [
        'action' => 'approve', 'return_id' => 'RET-AUDIT-FAIL', 'csrf_token' => 'test-csrf',
    ], [], $rejectAudit, "SELECT status, (SELECT COUNT(*) FROM audit_logs WHERE action = 'return_approve') AS audit_count FROM order_returns WHERE id = 1");
    if ($failedAudit['status'] !== 500
        || ($failedAudit['inspect'][0]['status'] ?? '') !== 'requested'
        || (int)($failedAudit['inspect'][0]['audit_count'] ?? -1) !== 0) {
        return false;
    }

    $successfulAudit = invoke_endpoint('api/returns.php', $session, [], [
        'action' => 'approve', 'return_id' => 'RET-AUDIT-FAIL', 'csrf_token' => 'test-csrf',
    ], [], $tables, "SELECT status, (SELECT COUNT(*) FROM audit_logs WHERE action = 'return_approve') AS audit_count FROM order_returns WHERE id = 1");
    return $successfulAudit['status'] === 200
        && ($successfulAudit['json']['success'] ?? false) === true
        && ($successfulAudit['inspect'][0]['status'] ?? '') === 'approved'
        && (int)($successfulAudit['inspect'][0]['audit_count'] ?? 0) === 1;
});

run_test("Sec55.3a3b: Customer return requests roll back when persistent audit storage fails", function() {
    $session = [
        'user' => ['id' => 2, 'type' => 'retail', 'name' => 'Retail Test', 'phone' => '919100000002'],
        'csrf_token' => 'test-csrf',
    ];
    $tables = [
        "CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, customer_id INTEGER, customer_name TEXT, customer_phone TEXT, fulfillment_status TEXT, order_status TEXT, total_amount REAL)",
        "INSERT INTO orders VALUES (72,'ORDER-RETURN-AUDIT',2,'Retail Test','919100000002','delivered','delivered',1000)",
        'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, quantity INTEGER)',
        'INSERT INTO order_items VALUES (1,72,2)',
        'CREATE TABLE order_returns (id INTEGER PRIMARY KEY AUTOINCREMENT, return_number TEXT, order_id INTEGER, order_number TEXT, customer_id INTEGER, customer_name TEXT, customer_phone TEXT, return_type TEXT, reason TEXT, reason_details TEXT, status TEXT, items_count INTEGER, refund_amount REAL)',
        'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT, user_id INTEGER, user_name TEXT, actor_role TEXT, action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT, new_values TEXT, status TEXT NOT NULL DEFAULT \'success\', details TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $rejectAudit = $tables;
    $rejectAudit[] = "CREATE TRIGGER reject_return_request_audit BEFORE INSERT ON audit_logs WHEN NEW.action = 'return_requested' BEGIN SELECT RAISE(ABORT, 'audit storage unavailable'); END";
    $failedAudit = invoke_endpoint('api/returns.php', $session, [], [
        'action' => 'create', 'csrf_token' => 'test-csrf', 'order_number' => 'ORDER-RETURN-AUDIT',
        'return_type' => 'refund', 'reason' => 'fabric_defect', 'reason_details' => 'The fabric has a visible defect.',
    ], [], $rejectAudit, 'SELECT (SELECT COUNT(*) FROM order_returns) AS return_count, (SELECT COUNT(*) FROM audit_logs WHERE action = \'return_requested\') AS audit_count');
    if ($failedAudit['status'] !== 500
        || (int)($failedAudit['inspect'][0]['return_count'] ?? -1) !== 0
        || (int)($failedAudit['inspect'][0]['audit_count'] ?? -1) !== 0) {
        return false;
    }

    $successfulAudit = invoke_endpoint('api/returns.php', $session, [], [
        'action' => 'create', 'csrf_token' => 'test-csrf', 'order_number' => 'ORDER-RETURN-AUDIT',
        'return_type' => 'refund', 'reason' => 'fabric_defect', 'reason_details' => 'The fabric has a visible defect.',
    ], [], $tables, 'SELECT (SELECT COUNT(*) FROM order_returns) AS return_count, (SELECT COUNT(*) FROM audit_logs WHERE action = \'return_requested\') AS audit_count');
    return $successfulAudit['status'] === 201
        && ($successfulAudit['json']['success'] ?? false) === true
        && (int)($successfulAudit['inspect'][0]['return_count'] ?? 0) === 1
        && (int)($successfulAudit['inspect'][0]['audit_count'] ?? 0) === 1;
});

run_test("Sec55.3a4: Shipping route probe uses shipping edit permission", function() {
    $originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $action = dt_api_permission_action_for_module('shipping', 'test shipping courier routes');
    if ($originalMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $originalMethod;
    return $action === 'edit';
});

run_test("Sec55.3a4b: Delivery exception updates use shipping edit permission", function() {
    $originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $action = dt_api_permission_action_for_module('shipping', 'update delivery exception');
    if ($originalMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $originalMethod;
    $shippingApi = (string)file_get_contents(__DIR__ . '/../api/shipping.php');
    return $action === 'edit' && str_contains($shippingApi, "dt_api_require_admin('update delivery exception')");
});

run_test("Sec55.3a5: System read APIs use view_logs while exports retain export permission", function() {
    $originalMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $systemRead = dt_api_permission_action_for_module('system', 'access developer console');
    $systemDiagnostic = dt_api_permission_action_for_module('system', 'inspect database health');
    $systemExport = dt_api_permission_action_for_module('system', 'export audit logs');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $systemWrite = dt_api_permission_action_for_module('system', 'manage system settings');
    if ($originalMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $originalMethod;
    return $systemRead === 'view_logs'
        && $systemDiagnostic === 'view_logs'
        && $systemExport === 'export'
        && $systemWrite === 'manage_settings';
});

run_test("Sec55.3c: WhatsApp inbound webhook rejects missing or invalid HMAC", function() {
    $res = invoke_endpoint('api/webhooks/whatsapp.php', null, [], [], ['REQUEST_METHOD' => 'POST']);
    $webhookSource = (string)file_get_contents(__DIR__ . '/../api/webhooks/whatsapp.php');
    return $res['status'] === 400
        && ($res['json']['error'] ?? '') === 'empty_webhook_payload'
        && str_contains($webhookSource, "hash_equals(\$expectedSignature, \$signature)")
        && str_contains($webhookSource, "getenv('WHATSAPP_APP_SECRET')");
});

run_test("Sec55.3d: WhatsApp audience endpoint supports all contact tiers", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 5, 'role' => 'support_staff']];
    $optIn = ["INSERT INTO customer_whatsapp_marketing_consent_events (customer_id, consent_state) VALUES (1, 'opted_in')"];
    $res = invoke_endpoint('api/whatsapp/audience.php', $session, ['type' => 'all'], [], [], $optIn);
    $arrayType = invoke_endpoint('api/whatsapp/audience.php', $session, ['type' => ['all']]);
    $wrongMethod = invoke_endpoint('api/whatsapp/audience.php', ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']], [], [], ['REQUEST_METHOD' => 'POST']);
    return $res['status'] === 200 && ($res['json']['success'] ?? false) === true
        && ($res['json']['type'] ?? '') === 'all' && !empty($res['json']['customers'])
        && $arrayType['status'] === 400 && ($arrayType['json']['error'] ?? '') === 'invalid_audience_type'
        && !str_contains($arrayType['body'], 'Array to string conversion')
        && $wrongMethod['status'] === 405 && ($wrongMethod['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.3d2: WhatsApp audience pages include only explicit opt-ins through both routes", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 5, 'role' => 'support_staff']];
    $setup = [
        'DELETE FROM customers',
        'DELETE FROM customer_whatsapp_marketing_consent_events',
        "WITH RECURSIVE audience_rows(row_no) AS (SELECT 1 UNION ALL SELECT row_no + 1 FROM audience_rows WHERE row_no < 503)
         INSERT INTO customers (id, name, phone, type, status, kyc_status, lifetime_spend, password_hash)
         SELECT row_no + 1000, 'Synthetic audience ' || row_no, '9191' || printf('%06d', row_no), 'retail', 'active', 'unverified', 600 - row_no, 'test-hash'
         FROM audience_rows",
        "WITH RECURSIVE opted_rows(row_no) AS (SELECT 1 UNION ALL SELECT row_no + 1 FROM opted_rows WHERE row_no < 502)
         INSERT INTO customer_whatsapp_marketing_consent_events (customer_id, consent_state)
         SELECT row_no + 1000, 'opted_in' FROM opted_rows",
        "INSERT INTO customer_whatsapp_marketing_consent_events (customer_id, consent_state) VALUES (1001, 'opted_out')",
    ];
    $responses = [];
    foreach (['standalone' => 'api/whatsapp/audience.php', 'legacy' => 'api/whatsapp.php'] as $routeType => $route) {
        $get = $routeType === 'legacy' ? ['action' => 'get_audience', 'type' => 'retail', 'page' => '1'] : ['type' => 'retail', 'page' => '1'];
        $nextGet = array_merge($get, ['page' => '2']);
        $first = invoke_endpoint($route, $session, $get, [], [], $setup);
        $second = invoke_endpoint($route, $session, $nextGet, [], [], $setup);
        $responses[$routeType] = [$first, $second];
    }
    $badPage = invoke_endpoint('api/whatsapp/audience.php', $session, ['type' => 'retail', 'page' => ['2']]);
    foreach ($responses as [$first, $second]) {
        $returnedNames = array_column(array_merge($first['json']['customers'] ?? [], $second['json']['customers'] ?? []), 'name');
        if ($first['status'] !== 200 || $second['status'] !== 200
            || ($first['json']['count'] ?? 0) !== 500 || ($first['json']['total_count'] ?? 0) !== 501
            || ($first['json']['page'] ?? 0) !== 1 || ($first['json']['has_more'] ?? false) !== true
            || ($first['json']['consent_scope'] ?? '') !== 'whatsapp_marketing_opted_in'
            || count($first['json']['customers'] ?? []) !== 500
            || ($second['json']['count'] ?? 0) !== 1 || ($second['json']['total_count'] ?? 0) !== 501
            || ($second['json']['page'] ?? 0) !== 2 || ($second['json']['has_more'] ?? true) !== false
            || count($second['json']['customers'] ?? []) !== 1
            || in_array('Synthetic audience 1', $returnedNames, true)
            || in_array('Synthetic audience 503', $returnedNames, true)) return false;
    }
    return $badPage['status'] === 400
        && ($badPage['json']['error'] ?? '') === 'invalid_page';
});

run_test("Sec55.3d2a: WhatsApp audience routes fail closed when consent storage is missing", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 5, 'role' => 'support_staff']];
    $missingConsentLedger = ['DROP TABLE customer_whatsapp_marketing_consent_events'];
    $legacy = invoke_endpoint('api/whatsapp.php', $session, ['action' => 'get_audience', 'type' => 'all'], [], [], $missingConsentLedger);
    $standalone = invoke_endpoint('api/whatsapp/audience.php', $session, ['type' => 'all'], [], [], $missingConsentLedger);
    return $legacy['status'] === 503
        && ($legacy['json']['error'] ?? '') === 'audience_unavailable'
        && $standalone['status'] === 503
        && ($standalone['json']['error'] ?? '') === 'audience_unavailable'
        && empty($legacy['json']['customers'])
        && empty($standalone['json']['customers']);
});

run_test("Sec55.3d3: Customer WhatsApp consent is private, CSRF-protected, explicit, and append-only", function() {
    $customer = ['csrf_token' => 'marketing-consent-csrf', 'user' => ['id' => 2, 'name' => 'Retail Test', 'type' => 'retail']];
    $anonymous = invoke_endpoint('api/auth.php', null, ['action' => 'get_whatsapp_marketing_consent']);
    $unknown = invoke_endpoint('api/auth.php', $customer, ['action' => 'get_whatsapp_marketing_consent']);
    $missingCsrf = invoke_endpoint('api/auth.php', ['user' => $customer['user']], [], [
        'action' => 'set_whatsapp_marketing_consent', 'consent_state' => 'opted_in'
    ]);
    $invalidState = invoke_endpoint('api/auth.php', $customer, [], [
        'action' => 'set_whatsapp_marketing_consent', 'consent_state' => ['opted_in'], 'csrf_token' => 'marketing-consent-csrf'
    ]);
    $optedIn = invoke_endpoint('api/auth.php', $customer, [], [
        'action' => 'set_whatsapp_marketing_consent', 'consent_state' => 'opted_in', 'csrf_token' => 'marketing-consent-csrf'
    ], [], [], "SELECT customer_id, consent_state FROM customer_whatsapp_marketing_consent_events WHERE customer_id = 2 ORDER BY id");
    $repeatOptIn = invoke_endpoint('api/auth.php', $customer, [], [
        'action' => 'set_whatsapp_marketing_consent', 'consent_state' => 'opted_in', 'csrf_token' => 'marketing-consent-csrf'
    ], [], ["INSERT INTO customer_whatsapp_marketing_consent_events (customer_id, consent_state) VALUES (2, 'opted_in')"],
        "SELECT customer_id, consent_state FROM customer_whatsapp_marketing_consent_events WHERE customer_id = 2 ORDER BY id");
    $optedOut = invoke_endpoint('api/auth.php', $customer, [], [
        'action' => 'set_whatsapp_marketing_consent', 'consent_state' => 'opted_out', 'csrf_token' => 'marketing-consent-csrf'
    ], [], ["INSERT INTO customer_whatsapp_marketing_consent_events (customer_id, consent_state) VALUES (2, 'opted_in')"],
        "SELECT customer_id, consent_state FROM customer_whatsapp_marketing_consent_events WHERE customer_id = 2 ORDER BY id");

    $managerPdo = new PDO('sqlite::memory:');
    $managerPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $managerPdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, status TEXT NOT NULL)");
    $managerPdo->exec("CREATE TABLE customer_whatsapp_marketing_consent_events (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, consent_state TEXT NOT NULL, source TEXT NOT NULL, recorded_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)");
    $managerPdo->exec("INSERT INTO customers (id, status) VALUES (1, 'active'), (2, 'suspended')");
    $manager = new \DTBrand\MarketingConsentManager($managerPdo);
    $managerUnknown = $manager->getWhatsAppMarketingConsent(1);
    $managerOptIn = $manager->setWhatsAppMarketingConsent(1, 'opted_in');
    $managerRepeat = $manager->setWhatsAppMarketingConsent(1, 'opted_in');
    $managerOptOut = $manager->setWhatsAppMarketingConsent(1, 'opted_out');
    $inactive = $manager->setWhatsAppMarketingConsent(2, 'opted_in');
    $managerEvents = (int)$managerPdo->query('SELECT COUNT(*) FROM customer_whatsapp_marketing_consent_events WHERE customer_id = 1')->fetchColumn();
    $accountUi = (string)file_get_contents(__DIR__ . '/../account.php');

    return $anonymous['status'] === 401
        && $unknown['status'] === 200 && ($unknown['json']['consent_state'] ?? '') === 'unknown'
        && $missingCsrf['status'] === 403
        && $invalidState['status'] === 400
        && $optedIn['status'] === 200 && ($optedIn['json']['consent_state'] ?? '') === 'opted_in'
        && count($optedIn['inspect'] ?? []) === 1
        && $repeatOptIn['status'] === 200 && ($repeatOptIn['json']['changed'] ?? true) === false
        && count($repeatOptIn['inspect'] ?? []) === 1
        && $optedOut['status'] === 200 && ($optedOut['json']['consent_state'] ?? '') === 'opted_out'
        && count($optedOut['inspect'] ?? []) === 2
        && ($optedOut['inspect'][1]['consent_state'] ?? '') === 'opted_out'
        && $managerUnknown['success'] && $managerUnknown['consent_state'] === 'unknown'
        && $managerOptIn['success'] && $managerRepeat['success'] && $managerRepeat['changed'] === false
        && $managerOptOut['success'] && !$inactive['success'] && $inactive['error'] === 'active_customer_required'
        && $managerEvents === 2
        && str_contains($accountUi, 'id="whatsappMarketingConsentPanel"')
        && str_contains($accountUi, 'id="whatsappMarketingConsentToggle"')
        && str_contains($accountUi, "action: 'set_whatsapp_marketing_consent'");
});

run_test("Sec55.3d1: WhatsApp inbox is admin-gated, bounded, and serves stored threads", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $setup = [
        "CREATE TABLE whatsapp_inbound_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, message_id TEXT UNIQUE NOT NULL, sender_wa_id TEXT NOT NULL, sender_name TEXT, message_type TEXT NOT NULL, message_text TEXT NOT NULL, provider_timestamp TEXT, received_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)",
        "INSERT INTO whatsapp_inbound_messages (message_id,sender_wa_id,sender_name,message_type,message_text,provider_timestamp) VALUES ('wamid.inbox-1','919100000001','Inbox Customer','text','Later provider message','2025-01-01 10:01:00'),('wamid.inbox-2','919100000001','Inbox Customer','text','Earlier provider message','2025-01-01 10:00:00'),('wamid.inbox-3','919100000001','Inbox Customer','text','Oldest provider message','2025-01-01 09:00:00'),('wamid.inbox-4','919100000002','Second Customer','image','Image message','2025-01-01 10:02:00')",
    ];
    $unauthorized = invoke_endpoint('api/whatsapp/inbox.php', null, ['view' => 'conversations'], [], [], $setup);
    $conversations = invoke_endpoint('api/whatsapp/inbox.php', $session, ['view' => 'conversations', 'limit' => '1'], [], [], $setup);
    $secondConversationPage = invoke_endpoint('api/whatsapp/inbox.php', $session, ['view' => 'conversations', 'limit' => '1', 'offset' => '1'], [], [], $setup);
    $cursor = $conversations['json']['cursor'] ?? [];
    $stableCursorPage = invoke_endpoint('api/whatsapp/inbox.php', $session, [
        'view' => 'conversations',
        'limit' => '1',
        'before_at' => $cursor['before_at'] ?? '',
        'before_id' => $cursor['before_id'] ?? '',
    ], [], [], array_merge($setup, [
        "INSERT INTO whatsapp_inbound_messages (message_id,sender_wa_id,sender_name,message_type,message_text,provider_timestamp) VALUES ('wamid.inbox-new','919100000003','Newest Customer','text','Arrived during paging','2025-01-01 10:03:00')",
        "INSERT INTO whatsapp_inbound_messages (message_id,sender_wa_id,sender_name,message_type,message_text,provider_timestamp) VALUES ('wamid.inbox-old','919100000004','Older Customer','text','Older than the next page','2025-01-01 08:00:00')",
    ]));
    $stableCursorLastPage = invoke_endpoint('api/whatsapp/inbox.php', $session, [
        'view' => 'conversations',
        'limit' => '1',
        'before_at' => $stableCursorPage['json']['cursor']['before_at'] ?? '',
        'before_id' => $stableCursorPage['json']['cursor']['before_id'] ?? '',
    ], [], [], array_merge($setup, [
        "INSERT INTO whatsapp_inbound_messages (message_id,sender_wa_id,sender_name,message_type,message_text,provider_timestamp) VALUES ('wamid.inbox-new','919100000003','Newest Customer','text','Arrived during paging','2025-01-01 10:03:00')",
        "INSERT INTO whatsapp_inbound_messages (message_id,sender_wa_id,sender_name,message_type,message_text,provider_timestamp) VALUES ('wamid.inbox-old','919100000004','Older Customer','text','Older than the next page','2025-01-01 08:00:00')",
    ]));
    $invalidCursor = invoke_endpoint('api/whatsapp/inbox.php', $session, ['view' => 'conversations', 'before_at' => 'not-a-timestamp', 'before_id' => '4'], [], [], $setup);
    $thread = invoke_endpoint('api/whatsapp/inbox.php', $session, ['view' => 'messages', 'sender' => '919100000001', 'limit' => '2'], [], [], $setup);
    $older = invoke_endpoint('api/whatsapp/inbox.php', $session, ['view' => 'messages', 'sender' => '919100000001', 'before_id' => '2'], [], [], $setup);
    $badSender = invoke_endpoint('api/whatsapp/inbox.php', $session, ['view' => 'messages', 'sender' => ['919100000001']], [], [], $setup);
    $wrongMethod = invoke_endpoint('api/whatsapp/inbox.php', $session, [], ['view' => 'conversations'], [], $setup);

    return $unauthorized['status'] === 401
        && $conversations['status'] === 200
        && ($conversations['json']['total'] ?? 0) === 2
        && count($conversations['json']['conversations'] ?? []) === 1
        && ($conversations['json']['has_more'] ?? false) === true
        && ($cursor['before_id'] ?? '') === (string)($conversations['json']['conversations'][0]['id'] ?? '')
        && ($conversations['json']['conversations'][0]['sender_wa_id'] ?? '') === '919100000002'
        && ($secondConversationPage['json']['conversations'][0]['message_text'] ?? '') === 'Later provider message'
        && ($secondConversationPage['json']['conversations'][0]['message_count'] ?? 0) === 3
        && $stableCursorPage['status'] === 200
        && ($stableCursorPage['json']['conversations'][0]['sender_wa_id'] ?? '') === '919100000001'
        && ($stableCursorPage['json']['conversations'][0]['message_text'] ?? '') === 'Later provider message'
        && ($stableCursorPage['json']['has_more'] ?? false) === true
        && $stableCursorLastPage['status'] === 200
        && ($stableCursorLastPage['json']['conversations'][0]['sender_wa_id'] ?? '') === '919100000004'
        && ($stableCursorLastPage['json']['has_more'] ?? true) === false
        && $invalidCursor['status'] === 400
        && ($invalidCursor['json']['error'] ?? '') === 'invalid_conversation_cursor'
        && ($thread['json']['messages'][0]['message_id'] ?? '') === 'wamid.inbox-2'
        && ($thread['json']['messages'][1]['message_id'] ?? '') === 'wamid.inbox-1'
        && ($thread['json']['has_more'] ?? false) === true
        && ($older['json']['messages'][0]['message_id'] ?? '') === 'wamid.inbox-3'
        && ($older['json']['has_more'] ?? true) === false
        && $badSender['status'] === 400
        && ($badSender['json']['error'] ?? '') === 'invalid_sender'
        && $wrongMethod['status'] === 405
        && ($wrongMethod['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.3d2: WhatsApp inbox returns unavailable rather than fabricated empty data", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $res = invoke_endpoint('api/whatsapp/inbox.php', $session, ['view' => 'conversations']);
    return $res['status'] === 503
        && ($res['json']['success'] ?? true) === false
        && ($res['json']['error'] ?? '') === 'inbox_unavailable'
        && !array_key_exists('conversations', $res['json'] ?? []);
});

run_test("Sec55.3e: WhatsApp customer data reads and status updates use customer grants", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 5, 'role' => 'support_staff'], 'csrf_token' => 'test-csrf'];
    $optedIn = ["INSERT INTO customer_whatsapp_marketing_consent_events (customer_id, consent_state) VALUES (2, 'opted_in')"];
    $audience = invoke_endpoint('api/whatsapp.php', $session, ['action' => 'get_audience', 'type' => 'retail'], [], [], $optedIn);
    $leadUpdate = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => '2', 'status' => 'active', 'csrf_token' => 'test-csrf']);
    return $audience['status'] === 200
        && ($audience['json']['success'] ?? false) === true
        && !empty($audience['json']['customers'])
        && $leadUpdate['status'] === 403
        && ($leadUpdate['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.3e3: WhatsApp lead status rejects malformed IDs and status values", function() {
    $csrf = 'wa-lead-status-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $invalidId = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => ['2'], 'status' => 'suspended', 'csrf_token' => $csrf]);
    $oversizedId = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => '2147483648', 'status' => 'suspended', 'csrf_token' => $csrf]);
    $invalidStatus = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => '2', 'status' => ['suspended'], 'csrf_token' => $csrf]);
    $missingStatus = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => '2', 'csrf_token' => $csrf]);
    return $invalidId['status'] === 400 && ($invalidId['json']['error'] ?? '') === 'invalid_lead_id'
        && $oversizedId['status'] === 400 && ($oversizedId['json']['error'] ?? '') === 'invalid_lead_id'
        && $invalidStatus['status'] === 400 && ($invalidStatus['json']['error'] ?? '') === 'invalid_lead_status'
        && $missingStatus['status'] === 400 && ($missingStatus['json']['error'] ?? '') === 'invalid_lead_status'
        && !str_contains($invalidStatus['body'], 'Array to string conversion');
});

run_test("Sec55.3e4: WhatsApp lead status update and persistent audit record commit together", function() {
    $csrf = 'wa-lead-status-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $inspect = "SELECT status, (SELECT COUNT(*) FROM audit_logs WHERE action = 'update_lead_status' AND entity_id = '2') AS audit_count FROM customers WHERE id = 2";
    $updated = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => '2', 'status' => 'suspended', 'csrf_token' => $csrf], [], [], $inspect);
    $stale = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => '99', 'status' => 'suspended', 'csrf_token' => $csrf]);
    $row = $updated['inspect'][0] ?? [];
    return $updated['status'] === 200 && ($updated['json']['success'] ?? false) === true
        && ($row['status'] ?? '') === 'suspended' && (int)($row['audit_count'] ?? 0) === 1
        && $stale['status'] === 404 && ($stale['json']['error'] ?? '') === 'lead_not_found';
});

run_test("Sec55.3e5: WhatsApp lead audit failure rolls back the status change", function() {
    $csrf = 'wa-lead-status-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $auditSchema = "CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL, user_name TEXT DEFAULT 'system', actor_role TEXT DEFAULT 'admin', action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL, status TEXT NOT NULL DEFAULT 'success', details TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)";
    $rejectAudit = "CREATE TRIGGER reject_whatsapp_lead_audit BEFORE INSERT ON audit_logs WHEN NEW.action = 'update_lead_status' BEGIN SELECT RAISE(FAIL, 'audit unavailable'); END";
    $inspect = "SELECT status, (SELECT COUNT(*) FROM audit_logs WHERE action = 'update_lead_status' AND entity_id = '2') AS audit_count FROM customers WHERE id = 2";
    $res = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'update_lead_status', 'lead_id' => '2', 'status' => 'suspended', 'csrf_token' => $csrf], [], [$auditSchema, $rejectAudit], $inspect);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 503 && ($res['json']['error'] ?? '') === 'lead_audit_unavailable'
        && ($row['status'] ?? '') === 'active' && (int)($row['audit_count'] ?? -1) === 0;
});

run_test("Sec55.3f: WhatsApp template writes reject array-shaped and oversized fields", function() {
    $csrf = 'wa-template-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $base = ['action' => 'save_template', 'title' => 'Dispatch notice', 'content' => 'Order {{order_number}} dispatched.', 'csrf_token' => $csrf];
    $arrayTitle = invoke_endpoint('api/whatsapp.php', $session, [], array_merge($base, ['title' => ['Dispatch notice']]));
    $arrayContent = invoke_endpoint('api/whatsapp.php', $session, [], array_merge($base, ['content' => ['Message']]));
    $longMetaId = invoke_endpoint('api/whatsapp.php', $session, [], array_merge($base, ['meta_template_id' => str_repeat('m', 101)]));
    $arrayActive = invoke_endpoint('api/whatsapp.php', $session, [], array_merge($base, ['is_active' => ['1']]));
    return $arrayTitle['status'] === 400 && ($arrayTitle['json']['error'] ?? '') === 'invalid_template_field'
        && $arrayContent['status'] === 400 && ($arrayContent['json']['error'] ?? '') === 'invalid_template_field'
        && $longMetaId['status'] === 400 && ($longMetaId['json']['error'] ?? '') === 'invalid_template_field'
        && $arrayActive['status'] === 400 && ($arrayActive['json']['error'] ?? '') === 'invalid_template_field'
        && !str_contains($arrayTitle['body'], 'Array to string conversion')
        && !str_contains($arrayContent['body'], 'Array to string conversion');
});

run_test("Sec55.3f1: WhatsApp template create and edit persist exact values with durable audit", function() {
    $csrf = 'wa-template-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $templateSchema = "CREATE TABLE notification_templates (
        id INTEGER PRIMARY KEY AUTOINCREMENT, template_key TEXT NOT NULL UNIQUE, channel TEXT NOT NULL,
        title TEXT NOT NULL, subject TEXT NULL, category TEXT NOT NULL, content TEXT NOT NULL,
        variables_json TEXT NOT NULL, is_active INTEGER NOT NULL, meta_template_id TEXT NULL,
        dlt_template_id TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
    )";
    $inspect = "SELECT template_key, title, content, meta_template_id, category,
        (SELECT COUNT(*) FROM audit_logs WHERE action = 'save_template' AND entity_id = 'wa_dispatch_test') AS audit_count
        FROM notification_templates WHERE template_key = 'wa_dispatch_test'";
    $create = invoke_endpoint('api/whatsapp.php', $session, [], [
        'action' => 'save_template', 'csrf_token' => $csrf, 'template_key' => 'wa_dispatch_test',
        'title' => 'Dispatch notice', 'content' => 'Order {{order_number}} dispatched.',
        'category' => 'Utility', 'meta_template_id' => ''
    ], [], [$templateSchema], $inspect);
    $update = invoke_endpoint('api/whatsapp.php', $session, [], [
        'action' => 'save_template', 'csrf_token' => $csrf, 'template_key' => 'wa_dispatch_test',
        'title' => 'Dispatch update', 'content' => 'Order {{order_number}} is now with the carrier.',
        'category' => 'Utility', 'meta_template_id' => 'meta_ref_01', 'is_active' => '0'
    ], [], [$templateSchema, "INSERT INTO notification_templates (template_key, channel, title, category, content, variables_json, is_active, created_at, updated_at) VALUES ('wa_dispatch_test', 'whatsapp', 'Dispatch notice', 'Utility', 'Order {{order_number}} dispatched.', '[]', 0, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)"], $inspect);
    $generated = invoke_endpoint('api/whatsapp.php', $session, [], [
        'action' => 'save_template', 'csrf_token' => $csrf, 'title' => 'Dispatch notice',
        'content' => 'A newly created template with its own generated key.'
    ], [], [$templateSchema], "SELECT template_key FROM notification_templates WHERE title = 'Dispatch notice'");
    $createdRow = $create['inspect'][0] ?? [];
    $updatedRow = $update['inspect'][0] ?? [];
    return $create['status'] === 200 && ($create['json']['success'] ?? false) === true
        && ($create['json']['template']['meta_template_id'] ?? null) === null
        && ($createdRow['title'] ?? '') === 'Dispatch notice' && (int)($createdRow['audit_count'] ?? 0) === 1
        && $update['status'] === 200 && ($update['json']['success'] ?? false) === true
        && ($update['json']['template']['meta_template_id'] ?? '') === 'meta_ref_01'
        && ($update['json']['template']['is_active'] ?? 1) === 0
        && ($updatedRow['title'] ?? '') === 'Dispatch update' && ($updatedRow['content'] ?? '') === 'Order {{order_number}} is now with the carrier.'
        && (int)($updatedRow['audit_count'] ?? 0) === 1
        && $generated['status'] === 200 && ($generated['json']['success'] ?? false) === true
        && preg_match('/^dt_dispatch_notice_[a-f0-9]{16}$/D', (string)($generated['json']['template']['template_key'] ?? '')) === 1;
});

run_test("Sec55.3f2: WhatsApp template audit failure rolls back saved content", function() {
    $csrf = 'wa-template-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $templateSchema = "CREATE TABLE notification_templates (
        id INTEGER PRIMARY KEY AUTOINCREMENT, template_key TEXT NOT NULL UNIQUE, channel TEXT NOT NULL,
        title TEXT NOT NULL, subject TEXT NULL, category TEXT NOT NULL, content TEXT NOT NULL,
        variables_json TEXT NOT NULL, is_active INTEGER NOT NULL, meta_template_id TEXT NULL,
        dlt_template_id TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
    )";
    $auditSchema = "CREATE TABLE audit_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL,
        user_name TEXT DEFAULT 'system', actor_role TEXT DEFAULT 'admin', action TEXT NOT NULL,
        entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL,
        status TEXT NOT NULL DEFAULT 'success', details TEXT NULL, ip_address TEXT NULL,
        user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )";
    $rejectAudit = "CREATE TRIGGER reject_whatsapp_template_audit BEFORE INSERT ON audit_logs WHEN NEW.action = 'save_template' BEGIN SELECT RAISE(FAIL, 'audit unavailable'); END";
    $inspect = "SELECT COUNT(*) AS template_count FROM notification_templates WHERE template_key = 'wa_dispatch_test'";
    $res = invoke_endpoint('api/whatsapp.php', $session, [], [
        'action' => 'save_template', 'csrf_token' => $csrf, 'template_key' => 'wa_dispatch_test',
        'title' => 'Dispatch notice', 'content' => 'Order {{order_number}} dispatched.',
        'category' => 'Utility'
    ], [], [$templateSchema, $auditSchema, $rejectAudit], $inspect);
    return $res['status'] === 503 && ($res['json']['error'] ?? '') === 'template_audit_unavailable'
        && (int)($res['inspect'][0]['template_count'] ?? -1) === 0;
});

run_test("Sec55.3f3: WhatsApp template save requires the notifications edit grant", function() {
    $csrf = 'wa-template-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 5, 'role' => 'support_staff'], 'csrf_token' => $csrf];
    $res = invoke_endpoint('api/whatsapp.php', $session, [], [
        'action' => 'save_template', 'csrf_token' => $csrf, 'title' => 'Dispatch notice',
        'content' => 'Order dispatched.'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.3f4: WhatsApp template deletion validates IDs and deletes only the WhatsApp channel with a durable audit", function() {
    $csrf = 'wa-template-delete-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $base = ['action' => 'delete_template', 'csrf_token' => $csrf];
    $arrayId = invoke_endpoint('api/whatsapp.php', $session, [], array_merge($base, ['id' => ['7']]));
    $zeroId = invoke_endpoint('api/whatsapp.php', $session, [], array_merge($base, ['id' => '0']));
    $oversizedId = invoke_endpoint('api/whatsapp.php', $session, [], array_merge($base, ['id' => '2147483648']));
    $templateSchema = "CREATE TABLE notification_templates (
        id INTEGER PRIMARY KEY AUTOINCREMENT, template_key TEXT NOT NULL UNIQUE, channel TEXT NOT NULL,
        title TEXT NOT NULL, subject TEXT NULL, category TEXT NOT NULL, content TEXT NOT NULL,
        variables_json TEXT NOT NULL, is_active INTEGER NOT NULL, meta_template_id TEXT NULL,
        dlt_template_id TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
    )";
    $auditSchema = "CREATE TABLE audit_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL,
        user_name TEXT DEFAULT 'system', actor_role TEXT DEFAULT 'admin', action TEXT NOT NULL,
        entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL,
        status TEXT NOT NULL DEFAULT 'success', details TEXT NULL, ip_address TEXT NULL,
        user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )";
    $seedTemplates = "INSERT INTO notification_templates (id, template_key, channel, title, category, content, variables_json, is_active, created_at, updated_at) VALUES
        (7, 'wa_delete_test', 'whatsapp', 'Dispatch notice', 'Utility', 'Private body must not be copied into the audit.', '[]', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP),
        (8, 'email_keep_test', 'email', 'Email notice', 'Utility', 'Email body remains intact.', '[]', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
    $inspect = "SELECT (SELECT COUNT(*) FROM notification_templates WHERE id = 7) AS deleted_count,
        (SELECT COUNT(*) FROM notification_templates WHERE id = 8) AS other_channel_count,
        (SELECT COUNT(*) FROM audit_logs WHERE action = 'delete_template' AND entity_id = 'wa_delete_test') AS audit_count,
        (SELECT old_values FROM audit_logs WHERE action = 'delete_template' AND entity_id = 'wa_delete_test' LIMIT 1) AS audit_values";
    $deleted = invoke_endpoint('api/whatsapp.php', $session, [], array_merge($base, ['id' => '7']), [], [$templateSchema, $auditSchema, $seedTemplates], $inspect);
    $row = $deleted['inspect'][0] ?? [];
    $auditValues = (string)($row['audit_values'] ?? '');
    return $arrayId['status'] === 400 && ($arrayId['json']['error'] ?? '') === 'invalid_template_id'
        && $zeroId['status'] === 400 && ($zeroId['json']['error'] ?? '') === 'invalid_template_id'
        && $oversizedId['status'] === 400 && ($oversizedId['json']['error'] ?? '') === 'invalid_template_id'
        && $deleted['status'] === 200 && ($deleted['json']['success'] ?? false) === true
        && ($deleted['json']['template_key'] ?? '') === 'wa_delete_test'
        && (int)($row['deleted_count'] ?? -1) === 0 && (int)($row['other_channel_count'] ?? -1) === 1
        && (int)($row['audit_count'] ?? -1) === 1
        && str_contains($auditValues, hash('sha256', 'Private body must not be copied into the audit.'))
        && !str_contains($auditValues, 'Private body must not be copied into the audit.');
});

run_test("Sec55.3f5: WhatsApp template deletion returns 404 for stale IDs and rolls back when audit fails", function() {
    $csrf = 'wa-template-delete-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $templateSchema = "CREATE TABLE notification_templates (
        id INTEGER PRIMARY KEY AUTOINCREMENT, template_key TEXT NOT NULL UNIQUE, channel TEXT NOT NULL,
        title TEXT NOT NULL, subject TEXT NULL, category TEXT NOT NULL, content TEXT NOT NULL,
        variables_json TEXT NOT NULL, is_active INTEGER NOT NULL, meta_template_id TEXT NULL,
        dlt_template_id TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
    )";
    $auditSchema = "CREATE TABLE audit_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL,
        user_name TEXT DEFAULT 'system', actor_role TEXT DEFAULT 'admin', action TEXT NOT NULL,
        entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL,
        status TEXT NOT NULL DEFAULT 'success', details TEXT NULL, ip_address TEXT NULL,
        user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )";
    $seed = "INSERT INTO notification_templates (id, template_key, channel, title, category, content, variables_json, is_active, created_at, updated_at) VALUES (9, 'wa_delete_rollback', 'whatsapp', 'Dispatch notice', 'Utility', 'Keep this row if audit fails.', '[]', 1, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)";
    $rejectAudit = "CREATE TRIGGER reject_whatsapp_template_delete_audit BEFORE INSERT ON audit_logs WHEN NEW.action = 'delete_template' BEGIN SELECT RAISE(FAIL, 'audit unavailable'); END";
    $inspect = "SELECT COUNT(*) AS template_count FROM notification_templates WHERE id = 9";
    $stale = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'delete_template', 'csrf_token' => $csrf, 'id' => '99'], [], [$templateSchema, $auditSchema], $inspect);
    $auditFailure = invoke_endpoint('api/whatsapp.php', $session, [], ['action' => 'delete_template', 'csrf_token' => $csrf, 'id' => '9'], [], [$templateSchema, $auditSchema, $seed, $rejectAudit], $inspect);
    return $stale['status'] === 404 && ($stale['json']['error'] ?? '') === 'template_not_found'
        && (int)($stale['inspect'][0]['template_count'] ?? -1) === 0
        && $auditFailure['status'] === 503 && ($auditFailure['json']['error'] ?? '') === 'template_audit_unavailable'
        && (int)($auditFailure['inspect'][0]['template_count'] ?? -1) === 1;
});

run_test("Sec55.3f6: WhatsApp template deletion requires the notifications delete grant", function() {
    $csrf = 'wa-template-delete-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 5, 'role' => 'support_staff'], 'csrf_token' => $csrf];
    $res = invoke_endpoint('api/whatsapp.php', $session, [], [
        'action' => 'delete_template', 'csrf_token' => $csrf, 'id' => '1'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.3e1: Unavailable WhatsApp customer storage fails closed without sample contacts", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $missingCustomerTable = ['DROP TABLE customers'];
    $legacy = invoke_endpoint('api/whatsapp.php', $session, ['action' => 'get_audience', 'type' => 'all'], [], [], $missingCustomerTable);
    $broadcast = invoke_endpoint('api/whatsapp/audience.php', $session, ['type' => 'all'], [], [], $missingCustomerTable);

    foreach ([$legacy, $broadcast] as $response) {
        if ($response['status'] !== 503
            || ($response['json']['success'] ?? true) !== false
            || ($response['json']['error'] ?? '') !== 'audience_unavailable'
            || array_key_exists('customers', $response['json'] ?? [])
            || array_key_exists('count', $response['json'] ?? [])) {
            return false;
        }
    }

    return !str_contains($legacy['body'], '919820112345')
        && !str_contains($broadcast['body'], '919820112345');
});

run_test("Sec55.3e2: A real empty WhatsApp audience remains a successful empty result", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $emptyRows = ['DELETE FROM customers'];
    $legacy = invoke_endpoint('api/whatsapp.php', $session, ['action' => 'get_audience', 'type' => 'all'], [], [], $emptyRows);
    $broadcast = invoke_endpoint('api/whatsapp/audience.php', $session, ['type' => 'all'], [], [], $emptyRows);

    foreach ([$legacy, $broadcast] as $response) {
        if ($response['status'] !== 200
            || ($response['json']['success'] ?? false) !== true
            || ($response['json']['count'] ?? -1) !== 0
            || ($response['json']['customers'] ?? null) !== []) {
            return false;
        }
    }

    return true;
});

run_test("Sec55.4: api/system.php Blocks Unauthenticated Access (401)", function() {
    $res = invoke_endpoint('api/system.php', null, ['action' => 'health']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.4m4: System toggles reject missing or malformed boolean state before dispatch", function() {
    $csrf = 'system-toggle-test-csrf';
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $toggleCases = [
        ['feature_flag_toggle', 'enabled', ['bad'], ['key' => 'test_flag']],
        ['feature_flag_toggle', 'enabled', 'maybe', ['key' => 'test_flag']],
        ['cron_toggle', 'enabled', ['bad'], ['job' => 'snapshot']],
        ['cron_toggle', 'enabled', 'maybe', ['job' => 'snapshot']],
        ['maintenance_toggle', 'enable', ['bad'], []],
        ['maintenance_toggle', 'enable', 'maybe', []],
    ];

    foreach ($toggleCases as [$action, $field, $value, $extra]) {
        $post = array_merge(['action' => $action, '_csrf' => $csrf], $extra, [$field => $value]);
        $res = invoke_endpoint('api/system.php', $session, [], $post);
        if ($res['status'] !== 400
            || ($res['json']['error'] ?? '') !== 'invalid_boolean_field'
            || ($res['json']['field'] ?? '') !== $field) {
            return false;
        }
    }

    foreach ([
        ['feature_flag_toggle', 'enabled', ['key' => 'test_flag']],
        ['cron_toggle', 'enabled', ['job' => 'snapshot']],
        ['maintenance_toggle', 'enable', []],
    ] as [$action, $field, $extra]) {
        $post = array_merge(['action' => $action, '_csrf' => $csrf], $extra);
        $res = invoke_endpoint('api/system.php', $session, [], $post);
        if ($res['status'] !== 400
            || ($res['json']['error'] ?? '') !== 'invalid_boolean_field'
            || ($res['json']['field'] ?? '') !== $field) {
            return false;
        }
    }

    $api = (string)file_get_contents(__DIR__ . '/../api/system.php');
    return str_contains($api, "'1', 'true' => true")
        && str_contains($api, "'0', 'false' => false")
        && !str_contains($api, "(bool)(\$_POST['enabled'] ?? false)");
});

run_test("Sec55.4m4a: Feature-flag API distinguishes an empty registry from a failed registry read", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'system-flag-read-test-csrf',
    ];
    $res = invoke_endpoint('api/system.php', $session, ['action' => 'feature_flags'], [], [], [
        'CREATE TABLE feature_flags (id INTEGER PRIMARY KEY, flag_key TEXT NOT NULL)',
    ]);
    return $res['status'] === 200
        && ($res['json']['success'] ?? false) === true
        && ($res['json']['available'] ?? false) === true
        && ($res['json']['read_status'] ?? '') === 'query_error'
        && ($res['json']['flags'] ?? null) === [];
});

run_test("Sec55.4m4b: Cron API distinguishes an empty registry from a failed registry read", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'system-cron-read-test-csrf',
    ];
    $res = invoke_endpoint('api/system.php', $session, ['action' => 'cron_list'], [], [], [
        'CREATE TABLE cron_jobs (job_code TEXT NOT NULL)',
    ]);
    return $res['status'] === 200
        && ($res['json']['success'] ?? false) === true
        && ($res['json']['available'] ?? false) === true
        && ($res['json']['read_status'] ?? '') === 'query_error'
        && ($res['json']['jobs'] ?? null) === [];
});

run_test("Sec55.4m4c: Migration API distinguishes an empty ledger from a failed ledger read", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'system-migration-read-test-csrf',
    ];
    $res = invoke_endpoint('api/system.php', $session, ['action' => 'migrations'], [], [], [
        'CREATE TABLE _migrations (migration TEXT NOT NULL)',
    ]);
    return $res['status'] === 200
        && ($res['json']['success'] ?? false) === true
        && ($res['json']['available'] ?? false) === true
        && ($res['json']['read_status'] ?? '') === 'query_error'
        && ($res['json']['migrations'] ?? null) === [];
});

run_test("Sec55.4m4d: System log API preserves database read failures with fallback metadata", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'system-log-read-test-csrf',
    ];
    $res = invoke_endpoint('api/system.php', $session, ['action' => 'logs_tail'], [], [], [
        'CREATE TABLE system_logs (id INTEGER PRIMARY KEY, message TEXT NOT NULL)',
    ]);
    $logResult = $res['json']['logs'] ?? [];
    $logRows = $logResult['logs'] ?? [];
    return $res['status'] === 200
        && ($res['json']['success'] ?? false) === true
        && ($logResult['structured_read_status'] ?? '') === 'query_error'
        && in_array($logResult['read_status'] ?? '', ['query_error', 'partial'], true)
        && array_reduce($logRows, static fn(bool $onlyFallback, array $row): bool => $onlyFallback && ($row['channel'] ?? '') === 'php_error', true);
});

run_test("Sec55.4m4e: Maintenance settings API exposes schema read failures", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'system-settings-read-test-csrf',
    ];
    $res = invoke_endpoint('api/system.php', $session, ['action' => 'settings', 'section' => 'maintenance'], [], [], [
        'CREATE TABLE settings (key_name TEXT NOT NULL UNIQUE)',
    ]);
    return $res['status'] === 200
        && ($res['json']['success'] ?? false) === true
        && ($res['json']['available'] ?? false) === true
        && ($res['json']['read_status'] ?? '') === 'query_error'
        && is_array($res['json']['settings'] ?? null);
});

run_test("Sec55.4m5: System Governance validates text fields before dispatch and re-auth", function() {
    $csrf = 'system-text-test-csrf';
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $cases = [
        ['feature_flag_toggle', 'key', ['enabled' => 0], true],
        ['cron_run', 'job', [], true],
        ['cron_toggle', 'job', ['enabled' => 0], true],
        ['cache_purge', 'type', [], false],
        ['maintenance_toggle', 'password', ['enable' => 0], true],
        ['backup_delete', 'file', ['password' => 'unused-test-password'], true],
        ['backup_delete', 'password', ['file' => 'snapshot-test.sql'], true],
        ['logs_flush', 'password', [], true],
        ['logs_flush', 'level', ['password' => 'unused-test-password'], false],
        ['db_optimize', 'password', [], true],
        ['cron_save', 'job', ['schedule' => '* * * * *'], true],
        ['cron_save', 'schedule', ['job' => 'snapshot'], true],
    ];

    foreach ($cases as [$action, $field, $extra, $required]) {
        $post = array_merge(['action' => $action, '_csrf' => $csrf], $extra, [$field => ['bad']]);
        $res = invoke_endpoint('api/system.php', $session, [], $post);
        if ($res['status'] !== 400
            || ($res['json']['error'] ?? '') !== 'invalid_text_field'
            || ($res['json']['field'] ?? '') !== $field) {
            return false;
        }

        if ($required) {
            $post = array_merge(['action' => $action, '_csrf' => $csrf], $extra);
            $res = invoke_endpoint('api/system.php', $session, [], $post);
            if ($res['status'] !== 400
                || ($res['json']['error'] ?? '') !== 'invalid_text_field'
                || ($res['json']['field'] ?? '') !== $field) {
                return false;
            }
        }
    }

    $api = (string)file_get_contents(__DIR__ . '/../api/system.php');
    return str_contains($api, "!is_string(\$_POST[\$field])")
        && !str_contains($api, "(string)(\$_POST['password'] ?? '')");
});

run_test("Sec55.4m5a: Generic settings writes cannot bypass maintenance re-auth", function() {
    $csrf = 'system-settings-allowlist-csrf';
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $schema = [
        'CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key_name TEXT UNIQUE NOT NULL, value TEXT, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $generalBypass = invoke_endpoint('api/system.php', $session, [], [
        'action' => 'general', '_csrf' => $csrf, 'maintenance_mode' => '1',
    ], [], $schema, "SELECT value FROM settings WHERE key_name = 'maintenance_mode'");
    $maintenanceBypass = invoke_endpoint('api/system.php', $session, [], [
        'action' => 'general', 'section' => 'maintenance', '_csrf' => $csrf, 'maintenance_mode' => '1',
    ], [], $schema, "SELECT value FROM settings WHERE key_name = 'maintenance_mode'");
    $crossSectionWrite = invoke_endpoint('api/system.php', $session, [], [
        'action' => 'payments', 'section' => 'maintenance', '_csrf' => $csrf, 'maintenance_message' => 'Unexpected section write',
    ], [], $schema);

    return $generalBypass['status'] === 400
        && ($generalBypass['json']['error'] ?? '') === 'invalid_settings_section'
        && ($generalBypass['inspect'] ?? null) === []
        && $maintenanceBypass['status'] === 400
        && ($maintenanceBypass['json']['error'] ?? '') === 'unsupported_settings_field'
        && ($maintenanceBypass['inspect'] ?? null) === []
        && $crossSectionWrite['status'] === 400
        && ($crossSectionWrite['json']['error'] ?? '') === 'invalid_settings_section';
});

run_test("Sec55.4m5a1: Legacy general settings writes are rejected", function() {
    $csrf = 'system-general-inert-options-csrf';
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $schema = [
        'CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key_name TEXT UNIQUE NOT NULL, value TEXT, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $unsupported = ['items_per_page', 'enable_registration', 'enable_reviews', 'enable_wishlist', 'enable_catalogue_mode', 'debug_mode'];

    foreach ($unsupported as $key) {
        $result = invoke_endpoint('api/system.php', $session, [], [
            'action' => 'general',
            '_csrf' => $csrf,
            $key => '1',
        ], [], $schema, "SELECT value FROM settings WHERE key_name = '{$key}'");
        if ($result['status'] !== 400
            || ($result['json']['error'] ?? '') !== 'invalid_settings_section'
            || ($result['inspect'] ?? null) !== []) {
            return false;
        }
    }

    return true;
});

run_test("Sec55.4m5a2: Legacy system settings writes cannot bypass dedicated module owners", function() {
    $csrf = 'system-dedicated-settings-csrf';
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $schema = [
        'CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key_name TEXT UNIQUE NOT NULL, value TEXT, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $sections = [
        'general' => 'site_name',
        'mail' => 'smtp_host',
        'seo' => 'meta_title',
        'b2b' => 'min_wholesale_order',
        'payments' => 'enable_upi',
        'security' => 'enforce_2fa',
        'notifications_settings' => 'email_notify_orders',
    ];
    foreach ($sections as $section => $key) {
        $res = invoke_endpoint('api/system.php', $session, [], [
            'action' => $section,
            '_csrf' => $csrf,
            $key => '1',
        ], [], $schema, "SELECT value FROM settings WHERE key_name = '{$key}'");
        if ($res['status'] !== 400
            || ($res['json']['error'] ?? '') !== 'invalid_settings_section'
            || ($res['inspect'] ?? null) !== []) {
            return false;
        }
    }

    $read = invoke_endpoint('api/system.php', $session, ['action' => 'settings', 'section' => 'seo'], [], [], $schema);
    return $read['status'] === 400
        && ($read['json']['error'] ?? '') === 'invalid_settings_section';
});

run_test("Sec55.4m5a3: Cron schedules cannot be saved for jobs without handlers", function() {
    $csrf = 'system-cron-unhandled-schedule-csrf';
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $schema = [
        'CREATE TABLE cron_jobs (job_code TEXT PRIMARY KEY, schedule TEXT NOT NULL, next_run_at TEXT NULL)',
        "INSERT INTO cron_jobs (job_code, schedule, next_run_at) VALUES ('legacy_inventory_sync', '0 * * * *', NULL)",
    ];
    $res = invoke_endpoint('api/system.php', $session, [], [
        'action' => 'cron_save',
        '_csrf' => $csrf,
        'job' => 'legacy_inventory_sync',
        'schedule' => '*/15 * * * *',
    ], [], $schema, "SELECT schedule, next_run_at FROM cron_jobs WHERE job_code = 'legacy_inventory_sync'");
    return $res['status'] === 400
        && ($res['json']['error'] ?? '') === 'unsupported_cron_job'
        && ($res['inspect'][0]['schedule'] ?? null) === '0 * * * *'
        && array_key_exists('next_run_at', $res['inspect'][0] ?? [])
        && $res['inspect'][0]['next_run_at'] === null;
});

run_test("Sec55.4m5b: Maintenance settings reject malformed ETA values before persistence", function() {
    $csrf = 'maintenance-eta-validation-csrf';
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $schema = [
        'CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key_name TEXT UNIQUE NOT NULL, value TEXT, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $invalid = invoke_endpoint('api/system.php', $session, [], [
        'action' => 'general',
        'section' => 'maintenance',
        'maintenance_eta' => 'not a date',
        '_csrf' => $csrf,
    ], [], $schema, 'SELECT COUNT(*) AS total FROM settings');

    return $invalid['status'] === 400
        && ($invalid['json']['error'] ?? '') === 'invalid_maintenance_eta'
        && (int)($invalid['inspect'][0]['total'] ?? -1) === 0;
});

run_test("Sec55.4m6: System Governance GET filters reject malformed query shapes", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
    ];
    $cases = [
        [['action' => 'settings', 'section' => ['general']], 'section'],
        [['action' => 'logs_tail', 'level' => ['error']], 'level'],
        [['action' => 'logs_tail', 'limit' => ['100']], 'limit'],
        [['action' => 'logs_tail', 'limit' => 'many'], 'limit'],
        [['action' => 'logs_tail', 'q' => ['failure']], 'q'],
    ];

    foreach ($cases as [$query, $field]) {
        $res = invoke_endpoint('api/system.php', $session, $query);
        if ($res['status'] !== 400
            || ($res['json']['error'] ?? '') !== 'invalid_query_field'
            || ($res['json']['field'] ?? '') !== $field) {
            return false;
        }
    }

    $api = (string)file_get_contents(__DIR__ . '/../api/system.php');
    return str_contains($api, "preg_match('/^\\d+\$/D', \$_GET[\$field])")
        && str_contains($api, "min(\$maximum, max(\$minimum, (int)\$_GET[\$field]))");
});

run_test("Sec55.4m7: System log page validates filters before loading log storage", function() {
    $page = (string)file_get_contents(__DIR__ . '/../admin/system/logs.php');
    $validationAt = strpos($page, '$rejectInvalidLogFilter = static function');
    $managerAt = strpos($page, '$sm   = SystemManager::getInstance();');
    return $validationAt !== false
        && $managerAt !== false
        && $validationAt < $managerAt
        && str_contains($page, "!is_string(\$rawLevel)")
        && str_contains($page, "['debug', 'info', 'notice', 'warning', 'error', 'critical']")
        && str_contains($page, "!preg_match('/^\\d+\$/D', \$rawLimit)")
        && str_contains($page, "!is_string(\$rawSearch)")
        && !str_contains($page, "(string)(\$_GET['level'] ?? '')");
});

run_test("Sec55.4m8: Cron controls encode job codes, validate schedules, and follow admin roles", function() {
    $page = (string)file_get_contents(__DIR__ . '/../admin/system/cron.php');
    $api = (string)file_get_contents(__DIR__ . '/../api/system.php');
    return str_contains($page, 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT')
        && str_contains($page, 'onchange="sysCronToggle(<?= $jobCodeJs ?>, this.checked, this)"')
        && str_contains($page, "'onclick=\"sysCronRun(' . \$jobCodeJs . ', this)\"'")
        && str_contains($page, '$canManageCron = $sessionRole === \'super_admin\'')
        && str_contains($page, 'class="sys-cron-editor" hidden')
        && str_contains($page, "action: 'cron_save', job, schedule")
        && str_contains($api, "if (!\\DTBrand\\CronSchedule::isValid(\$schedule))")
        && !str_contains($page, "sysCronToggle('<?= htmlspecialchars(\$job['job_code'] ?? '') ?>'")
        && !str_contains($page, "htmlspecialchars(\$jobCode, ENT_QUOTES, 'UTF-8') .");
});

run_test("Sec55.4h: Review inspector blocks anonymous access", function() {
    $res = invoke_endpoint('api/reviews.php', null, ['action' => 'inspect', 'id' => '1']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.4i: Review moderation list requires a role permission", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 4, 'role' => 'staff']];
    $res = invoke_endpoint('api/reviews.php', $session, ['status' => 'pending']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4j: Category include flags cannot reveal inactive categories anonymously", function() {
    $res = invoke_endpoint('api/categories.php', null, ['all' => '1', 'include_inactive' => '1']);
    if ($res['status'] !== 200 || !is_array($res['json']['raw_categories'] ?? null)) return false;
    foreach ($res['json']['raw_categories'] as $category) {
        if (strtolower((string)($category['status'] ?? '')) !== 'active') return false;
    }
    $api = (string)file_get_contents(__DIR__ . '/../api/categories.php');
    return str_contains($api, '$categoryNames = ProductCatalog::getCategories(!$showAll);');
});

run_test("Sec55.4j1: Public brand lists exclude inactive brands", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/brands.php');
    return str_contains($api, '$brandVisibility = dt_api_is_admin() ? \'\' : " WHERE status = \'active\'";')
        && str_contains($api, 'FROM product_brands" . $brandVisibility . " ORDER BY id ASC');
});

run_test("Sec55.4j2: Product listing caps page size and reports pagination metadata", function() {
    $oversized = invoke_endpoint('api/products.php', null, ['limit' => '999999', 'offset' => '12']);
    $malformed = invoke_endpoint('api/products.php', null, ['limit' => ['bad'], 'offset' => ['bad']]);
    $developerRegistry = (string)file_get_contents(__DIR__ . '/../src/DeveloperManager.php');
    $apiDocs = (string)file_get_contents(__DIR__ . '/../API.md');
    $openApi = (string)file_get_contents(__DIR__ . '/../docs/openapi.yaml');
    $productApi = (string)file_get_contents(__DIR__ . '/../api/products.php');
    return $oversized['status'] === 200
        && ($oversized['json']['limit'] ?? null) === 100
        && ($oversized['json']['offset'] ?? null) === 12
        && is_int($oversized['json']['total_count'] ?? null)
        && is_bool($oversized['json']['has_more'] ?? null)
        && $malformed['status'] === 200
        && ($malformed['json']['limit'] ?? null) === 50
        && ($malformed['json']['offset'] ?? null) === 0
        && str_contains($developerRegistry, "'default' => '50'")
        && str_contains($developerRegistry, "'name' => 'offset'")
        && str_contains($apiDocs, 'accepts `offset` (0–1,000,000)')
        && str_contains($openApi, 'total_count:')
        && str_contains($openApi, 'has_more:')
        && str_contains($productApi, 'ProductCatalog::getUnfilteredPageForRole($userRole, $limit, $offset, $isAdmin)')
        && str_contains($productApi, "if (\$sort === 'recommended' && count(\$criteria) === 1)");
});
run_test("Sec55.4j2c: Unfiltered product API pages bound reads and preserve public visibility", function() {
    $setup = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT, title TEXT, slug TEXT, category_id INTEGER, category_name TEXT, brand_id INTEGER, mrp REAL, retail_price REAL, customer_price REAL, customer_sale_price REAL, sale_price REAL, wholesale_price REAL, reseller_price REAL, stock_qty INTEGER, primary_image TEXT, status TEXT, selling_type TEXT, description TEXT, moq_single INTEGER, moq_half_set INTEGER, moq_full_set INTEGER, moq_master_bale INTEGER)",
        "INSERT INTO products (id,sku,title,slug,category_id,category_name,mrp,retail_price,wholesale_price,reseller_price,stock_qty,status,selling_type) VALUES (1,'SKU-1','Public One','public-one',1,'Sarees',100,90,70,80,3,'in_stock','single_piece'),(2,'SKU-2','Trade Set','trade-set',1,'Sarees',200,180,140,160,4,'low_stock','full_set'),(3,'SKU-3','Draft Product','draft-product',1,'Sarees',300,280,240,260,2,'draft','single_piece'),(4,'SKU-4','Public Two','public-two',1,'Sarees',400,380,340,360,5,'out_of_stock','single_piece')",
        "CREATE TABLE product_media (id INTEGER PRIMARY KEY, product_id INTEGER, image_url TEXT, is_primary INTEGER, sort_order INTEGER)",
        "CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, status TEXT, sku TEXT, color_name TEXT, size_name TEXT, stock_qty INTEGER, price REAL, retail_price REAL, retailer_price REAL, wholesale_price REAL, reseller_price REAL, retail_sale_price REAL, retailer_sale_price REAL, wholesale_sale_price REAL, reseller_sale_price REAL, customer_price REAL, customer_sale_price REAL, full_set_retailer_price REAL, full_set_wholesale_price REAL, full_set_retailer_sale_price REAL, full_set_wholesale_sale_price REAL, selling_type TEXT, image TEXT)",
        "CREATE TABLE reviews (id INTEGER PRIMARY KEY, product_id INTEGER, status TEXT, rating INTEGER)"
    ];
    $firstPage = invoke_endpoint('api/products.php', null, ['limit' => '1'], [], [], $setup);
    $secondPage = invoke_endpoint('api/products.php', null, ['limit' => '1', 'offset' => '1'], [], [], $setup);
    $firstProduct = $firstPage['json']['products'][0] ?? [];
    return $firstPage['status'] === 200
        && ($firstPage['json']['total_count'] ?? null) === 2
        && ($firstPage['json']['count'] ?? null) === 1
        && ($firstPage['json']['has_more'] ?? null) === true
        && ($firstProduct['id'] ?? null) === 1
        && array_key_exists('wholesale_price', $firstProduct)
        && $firstProduct['wholesale_price'] === null
        && $secondPage['status'] === 200
        && ($secondPage['json']['products'][0]['id'] ?? null) === 4
        && ($secondPage['json']['has_more'] ?? null) === false;
});
run_test("Sec55.4j2a: Product listing rejects malformed identity and text filters", function() {
    $role = invoke_endpoint('api/products.php', null, ['role' => ['admin']]);
    $id = invoke_endpoint('api/products.php', null, ['id' => ['1']]);
    $search = invoke_endpoint('api/products.php', null, ['search' => str_repeat('p', 201)]);
    $price = invoke_endpoint('api/products.php', null, ['min_price' => ['10']]);
    return $role['status'] === 400
        && ($role['json']['error'] ?? '') === 'invalid_role'
        && $id['status'] === 400
        && $search['status'] === 400
        && $price['status'] === 400;
});
run_test("Sec55.4j2b: Variant listing rejects malformed product selectors", function() {
    $productId = invoke_endpoint('api/variants.php', null, ['product_id' => ['1']]);
    $legacyId = invoke_endpoint('api/variants.php', null, ['id' => ['1']]);
    return $productId['status'] === 400
        && ($productId['json']['error'] ?? '') === 'invalid_product_id'
        && $legacyId['status'] === 400;
});

run_test("Sec55.4j3: Search uses active real catalog data and escapes HTML suggestions", function() {
    $invalidInput = invoke_endpoint('api/search.php', null, ['q' => ['bad']]);
    $invalidCategory = invoke_endpoint('api/search.php', null, ['cat' => ['bad']]);
    $invalidLimit = invoke_endpoint('api/search.php', null, ['limit' => ['bad']]);
    $oversizedQuery = invoke_endpoint('api/search.php', null, ['q' => str_repeat('q', 481)]);
    $oversizedLimit = invoke_endpoint('api/search.php', null, ['limit' => '999']);
    $wrongMethod = invoke_endpoint('api/search.php', null, [], [], ['REQUEST_METHOD' => 'POST']);
    $api = (string)file_get_contents(__DIR__ . '/../api/search.php');
    $desktop = (string)file_get_contents(__DIR__ . '/../assets/js/header.js');
    $mobileDesktop = (string)file_get_contents(__DIR__ . '/../includes/shophader.php');
    $developerRegistry = (string)file_get_contents(__DIR__ . '/../src/DeveloperManager.php');
    $openApi = (string)file_get_contents(__DIR__ . '/../docs/openapi.yaml');
    return $invalidInput['status'] === 400
        && ($invalidInput['json']['error'] ?? '') === 'invalid_query'
        && $invalidCategory['status'] === 400
        && $invalidLimit['status'] === 400
        && $oversizedQuery['status'] === 400
        && $oversizedLimit['status'] === 200
        && ($oversizedLimit['json']['data']['limit'] ?? null) === 30
        && $wrongMethod['status'] === 405
        && ($wrongMethod['json']['error'] ?? '') === 'method_not_allowed'
        && str_contains($api, 'ProductCatalog::getCategoriesWithDetails(true)')
        && str_contains($api, "ProductCatalog::NO_IMAGE")
        && str_contains($api, "!empty(\$product['is_featured'])")
        && str_contains($api, "RateLimiter::enforce('catalog_search', \$clientIp, 120, 1)")
        && !str_contains($api, "?? 4.8")
        && !str_contains($api, "?? 50")
        && !str_contains($api, 'round($pPrice * 1.35)')
        && str_contains($desktop, 'function escapeSearchHtml(value)')
        && str_contains($desktop, 'function safeSearchProductUrl(product)')
        && str_contains($desktop, 'function safeSearchImage(value)')
        && str_contains($desktop, 'Array.isArray(data.products)')
        && str_contains($mobileDesktop, 'function escapeSearchHtml(value)')
        && str_contains($mobileDesktop, 'function safeSearchProductUrl(product)')
        && str_contains($mobileDesktop, 'function safeSearchImage(value)')
        && str_contains($mobileDesktop, 'Array.isArray(data.products)')
        && str_contains($mobileDesktop, 'data-search-submit="1"')
        && str_contains($mobileDesktop, 'requestId !== searchSuggestionSequences[source]')
        && str_contains($desktop, 'requestId !== searchRequestSequence')
        && !str_contains($mobileDesktop, 'onclick="if(typeof performSearch')
        && str_contains($developerRegistry, "'name' => 'limit', 'type' => 'int', 'required' => false, 'default' => '15'")
        && str_contains($openApi, '  /api/search.php:');
});

run_test("Sec55.4k: Audit CSV export blocks anonymous access", function() {
    $res = invoke_endpoint('api/audit.php', null, ['action' => 'export']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.4k1: Central audit API rejects malformed lookup and pagination fields", function() {
    $id = invoke_endpoint('api/audit.php', null, ['action' => 'detail', 'id' => ['1']]);
    $limit = invoke_endpoint('api/audit.php', null, ['action' => 'logs', 'limit' => ['50']]);
    $search = invoke_endpoint('api/audit.php', null, ['action' => 'logs', 'search' => str_repeat('a', 201)]);
    return $id['status'] === 400
        && ($id['json']['error'] ?? '') === 'invalid_query'
        && $limit['status'] === 400
        && $search['status'] === 400;
});

run_test("Sec55.4l: Regular admin cannot export central audit records", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin']];
    $res = invoke_endpoint('api/audit.php', $session, ['action' => 'export']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4m: Central audit API blocks writes without CSRF", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $res = invoke_endpoint('api/audit.php', $session, [], ['action' => 'log']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.4m1: Central audit actions enforce method, CSRF, and append privilege", function() {
    $superAdmin = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'audit-test-token'
    ];
    $regularAdmin = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'audit-test-token'
    ];
    $getAppend = invoke_endpoint('api/audit.php', $superAdmin, ['action' => 'log'], [], ['REQUEST_METHOD' => 'GET']);
    $postRead = invoke_endpoint('api/audit.php', $superAdmin, [], ['action' => 'logs', 'csrf_token' => 'audit-test-token'], ['REQUEST_METHOD' => 'POST']);
    $regularAppend = invoke_endpoint('api/audit.php', $regularAdmin, [], ['action' => 'log', 'csrf_token' => 'audit-test-token'], ['REQUEST_METHOD' => 'POST']);
    $validEmptyAppend = invoke_endpoint('api/audit.php', $superAdmin, [], ['action' => 'log', 'csrf_token' => 'audit-test-token'], ['REQUEST_METHOD' => 'POST']);
    $api = (string)file_get_contents(__DIR__ . '/../api/audit.php');

    return $getAppend['status'] === 405
        && ($getAppend['json']['error'] ?? '') === 'method_not_allowed'
        && $postRead['status'] === 405
        && ($postRead['json']['error'] ?? '') === 'method_not_allowed'
        && $regularAppend['status'] === 403
        && ($regularAppend['json']['error'] ?? '') === 'forbidden'
        && $validEmptyAppend['status'] === 400
        && str_contains($api, "if (\$action === 'log' && strtolower((string)(\$_SESSION['admin_user']['role'] ?? \$_SESSION['admin_role'] ?? '')) !== 'super_admin')");
});

run_test("Sec55.4m1a: Audit purge retention rejects malformed and out-of-range values", function() {
    $csrf = 'audit-retention-test-csrf';
    $superAdmin = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $array = invoke_endpoint('api/audit.php', $superAdmin, [], [
        'action' => 'purge', 'retention_days' => ['90'], '_csrf' => $csrf,
    ]);
    $text = invoke_endpoint('api/audit.php', $superAdmin, [], [
        'action' => 'purge', 'retention_days' => '90days', '_csrf' => $csrf,
    ]);
    $tooShort = invoke_endpoint('api/audit.php', $superAdmin, [], [
        'action' => 'purge', 'retention_days' => '6', '_csrf' => $csrf,
    ]);
    $tooLong = invoke_endpoint('api/audit.php', $superAdmin, [], [
        'action' => 'purge', 'retention_days' => '3651', '_csrf' => $csrf,
    ]);
    foreach ([$array, $text, $tooShort, $tooLong] as $response) {
        if ($response['status'] !== 400 || ($response['json']['error'] ?? '') !== 'invalid_retention_days'
            || str_contains($response['body'], 'Array to int conversion')) return false;
    }
    return true;
});

run_test("Sec55.4m2: Store settings rejects unsupported HTTP methods before reads", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $patch = invoke_endpoint('api/settings.php', $superAdmin, [], [], ['REQUEST_METHOD' => 'PATCH']);
    return $patch['status'] === 405
        && ($patch['json']['error'] ?? '') === 'method_not_allowed'
        && str_contains((string)file_get_contents(__DIR__ . '/../api/settings.php'), "in_array(\$method, ['GET', 'POST'], true)");
});

run_test("Sec55.4m2a: Store and CMS setting writes require their own RBAC grants", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin'], 'csrf_token' => 'test-csrf'];
    $settingsSchema = [
        'CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key_name TEXT UNIQUE NOT NULL, value TEXT, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)'
    ];
    $cmsSave = invoke_endpoint('api/settings.php', $session, [], [
        'settings' => ['about_headline' => 'Updated brand story'], 'csrf_token' => 'test-csrf'
    ], [], $settingsSchema, "SELECT value FROM settings WHERE key_name = 'about_headline'");
    $storeDenied = invoke_endpoint('api/settings.php', $session, [], [
        'settings' => ['site_name' => 'Unauthorized store rename'], 'csrf_token' => 'test-csrf'
    ], [], $settingsSchema);
    $systemOnly = invoke_endpoint('api/settings.php', $session, [], [
        'settings' => ['contact_showroom_address' => 'Unauthorized contact edit'], 'csrf_token' => 'test-csrf'
    ], [], array_merge($settingsSchema, [
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','system','manage_settings')"
    ]));
    $editOnly = invoke_endpoint('api/settings.php', $session, [], [
        'settings' => ['about_headline' => 'Publish permission missing'], 'csrf_token' => 'test-csrf'
    ], [], array_merge($settingsSchema, [
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','marketing','edit')"
    ]));
    $mixed = invoke_endpoint('api/settings.php', [
        'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'
    ], [], [
        'settings' => ['site_name' => 'Mixed', 'about_headline' => 'Mixed'], 'csrf_token' => 'test-csrf'
    ], [], $settingsSchema, 'SELECT COUNT(*) AS total FROM settings');
    return $cmsSave['status'] === 200
        && ($cmsSave['json']['success'] ?? false) === true
        && ($cmsSave['inspect'][0]['value'] ?? '') === 'Updated brand story'
        && $storeDenied['status'] === 403
        && ($storeDenied['json']['error'] ?? '') === 'forbidden'
        && $systemOnly['status'] === 403
        && $editOnly['status'] === 403
        && $mixed['status'] === 400
        && ($mixed['json']['error'] ?? '') === 'mixed_settings_permissions'
        && (int)($mixed['inspect'][0]['total'] ?? -1) === 0;
});

run_test("Sec55.4m2b: Store and public CMS email settings reject malformed addresses", function() {
    $csrf = 'settings-email-validation-csrf';
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $schema = [
        'CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key_name TEXT UNIQUE NOT NULL, value TEXT, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $general = invoke_endpoint('api/settings.php', $session, [], [
        'settings' => ['support_email' => 'bad address'], 'csrf_token' => $csrf
    ], [], $schema, 'SELECT COUNT(*) AS total FROM settings');
    $contact = invoke_endpoint('api/settings.php', $session, [], [
        'settings' => ['contact_support_email' => 'not-an-email'], 'csrf_token' => $csrf
    ], [], $schema, 'SELECT COUNT(*) AS total FROM settings');

    return $general['status'] === 400
        && ($general['json']['error'] ?? '') === 'invalid_email'
        && (int)($general['inspect'][0]['total'] ?? -1) === 0
        && $contact['status'] === 400
        && ($contact['json']['error'] ?? '') === 'invalid_email'
        && (int)($contact['inspect'][0]['total'] ?? -1) === 0;
});

run_test("Sec55.4m3: Database backup actions reject method mismatches before filesystem access", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $downloadPost = invoke_endpoint('api/backup_download.php', $superAdmin, [], [], ['REQUEST_METHOD' => 'POST']);
    $createGet = invoke_endpoint('api/system/backup.php', $superAdmin, ['action' => 'create']);
    $listPost = invoke_endpoint('api/system/backup.php', $superAdmin, [], ['action' => 'list']);
    return $downloadPost['status'] === 405
        && ($downloadPost['json']['error'] ?? '') === 'method_not_allowed'
        && $createGet['status'] === 405
        && ($createGet['json']['error'] ?? '') === 'method_not_allowed'
        && $listPost['status'] === 405
        && ($listPost['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.4m9: Backup selectors reject arrays and path-shaped filenames", function() {
    $csrf = 'backup-selector-test-csrf';
    $superAdmin = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $downloadArray = invoke_endpoint('api/system/backup.php', $superAdmin, ['action' => 'download', 'name' => ['dt_snapshot_test.sql']]);
    $downloadPath = invoke_endpoint('api/system/backup.php', $superAdmin, ['action' => 'download', 'name' => '../dt_snapshot_test.sql']);
    $verifyArray = invoke_endpoint('api/system/backup.php', $superAdmin, [], ['action' => 'verify', 'name' => ['dt_snapshot_test.sql'], '_csrf' => $csrf]);
    $verifyPath = invoke_endpoint('api/system/backup.php', $superAdmin, [], ['action' => 'verify', 'name' => '../dt_snapshot_test.sql', '_csrf' => $csrf]);
    $legacyArray = invoke_endpoint('api/backup_download.php', $superAdmin, ['file' => ['dt_snapshot_test.sql']]);
    $legacyPath = invoke_endpoint('api/backup_download.php', $superAdmin, ['file' => '../dt_snapshot_test.sql']);

    return $downloadArray['status'] === 400
        && ($downloadArray['json']['error'] ?? '') === 'invalid_snapshot_name'
        && $downloadPath['status'] === 400
        && ($downloadPath['json']['error'] ?? '') === 'invalid_snapshot_name'
        && $verifyArray['status'] === 400
        && ($verifyArray['json']['error'] ?? '') === 'invalid_snapshot_name'
        && $verifyPath['status'] === 400
        && ($verifyPath['json']['error'] ?? '') === 'invalid_snapshot_name'
        && $legacyArray['status'] === 400
        && $legacyPath['status'] === 400;
});

run_test("Sec55.4m10: GET backup listing does not create storage", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $backupDir = dirname(__DIR__) . '/backups';
    $storageWasAbsent = !file_exists($backupDir) && !is_link($backupDir);
    $res = invoke_endpoint('api/system/backup.php', $superAdmin, ['action' => 'list']);
    $api = (string)file_get_contents(__DIR__ . '/../api/system/backup.php');

    return $res['status'] === 200
        && ($res['json']['success'] ?? false) === true
        && ($res['json']['read_status'] ?? '') === 'unavailable'
        && ($res['json']['available'] ?? true) === false
        && !str_contains($api, '@mkdir($backupDir')
        && (!$storageWasAbsent || (!file_exists($backupDir) && !is_link($backupDir)));
});

run_test("Sec55.4m11: System API rejects array-shaped CSRF tokens without conversion warnings", function() {
    $superAdmin = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'valid-system-csrf-token',
    ];
    $response = invoke_endpoint('api/system.php', $superAdmin, [], [
        'action' => 'cache_purge',
        'type' => 'all',
        '_csrf' => ['malformed-token'],
    ]);
    return $response['status'] === 403
        && ($response['json']['error'] ?? '') === 'csrf_invalid'
        && !str_contains($response['body'], 'Array to string conversion');
});

run_test("Sec55.4m12: Shared CSRF guard rejects array tokens without conversion warnings", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $explicitToken = invoke_endpoint('api/returns.php', $superAdmin, [], [
        'action' => 'approve', 'return_id' => 'RET-TEST-1', 'csrf_token' => ['malformed-token']
    ]);
    $postToken = invoke_endpoint('api/customer_notes.php', $superAdmin, [], [
        'customer_id' => '1', 'note_text' => 'A note that must not be stored.', '_csrf' => ['malformed-token']
    ]);
    $guard = (string)file_get_contents(__DIR__ . '/../api/_guard.php');
    return $explicitToken['status'] === 403
        && ($explicitToken['json']['error'] ?? '') === 'csrf_invalid'
        && !str_contains($explicitToken['body'], 'Array to string conversion')
        && $postToken['status'] === 403
        && ($postToken['json']['error'] ?? '') === 'csrf_invalid'
        && !str_contains($postToken['body'], 'Array to string conversion')
        && str_contains($guard, 'if (is_string($candidate) && $candidate !== \'\')')
        && !str_contains($guard, '(string)$payload[\'csrf_token\']');
});

run_test("Sec55.4n: Payment gateway settings block anonymous writes", function() {
    $res = invoke_endpoint('api/payment/admin_save.php', null, [], ['gateway_key' => 'razorpay']);
    $superAdmin = ['csrf_token' => 'test-csrf', 'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $invalidCod = invoke_endpoint('api/payment/admin_save.php', $superAdmin, [], [
        'gateway_key' => 'cod', 'config' => ['handling_fee' => 12.345], 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized'
        && $invalidCod['status'] === 400 && ($invalidCod['json']['error'] ?? '') === 'invalid_gateway_config';
});

run_test("Sec55.4n1: Payment administration endpoints reject GET before dispatch", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $settingsGet = invoke_endpoint('api/payment/admin_save.php', $superAdmin, ['gateway_key' => 'razorpay'], [], ['REQUEST_METHOD' => 'GET']);
    $webhookGet = invoke_endpoint('api/payment/test_webhook.php', $superAdmin, [], [], ['REQUEST_METHOD' => 'GET']);
    return $settingsGet['status'] === 405
        && ($settingsGet['json']['error'] ?? '') === 'method_not_allowed'
        && $webhookGet['status'] === 405
        && ($webhookGet['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.4o: Payment webhook simulation requires privileged role", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin']];
    $res = invoke_endpoint('api/payment/test_webhook.php', $session, [], ['gateway' => 'razorpay']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4p: Admin role can view review moderation history", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin']];
    $res = invoke_endpoint('api/reviews.php', $session, ['action' => 'audit']);
    return $res['status'] === 200 && ($res['json']['success'] ?? false) === true;
});

run_test("Sec55.4q: Catalog staff cannot view review moderation history", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 3, 'role' => 'catalog_staff']];
    $res = invoke_endpoint('api/reviews.php', $session, ['action' => 'audit']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4q1: Review moderators without delete permission cannot delete reviews", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 5, 'role' => 'support_staff'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/reviews.php', $session, [], [
        'action' => 'delete', 'id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4q2: Review replies use the review approval permission", function() {
    $source = (string)file_get_contents(__DIR__ . '/../api/reviews.php');
    return str_contains($source, "dt_api_require_admin('approve review replies')")
        && str_contains($source, "\$postAction === 'delete' ? 'delete reviews' : 'moderate reviews'");
});

run_test("Sec55.4q3: Public review writes require CSRF and are bounded to saved public products", function() {
    $missingCsrf = invoke_endpoint('api/reviews.php', null, [], [
        'product_id' => '1', 'name' => 'Test Shopper', 'rating' => '5', 'review_text' => 'A sufficiently detailed review.'
    ]);
    $api = (string)file_get_contents(__DIR__ . '/../api/reviews.php');
    $manager = (string)file_get_contents(__DIR__ . '/../src/ReviewManager.php');
    $pdpJs = (string)file_get_contents(__DIR__ . '/../assets/js/singleproduct.js');
    return $missingCsrf['status'] === 403
        && ($missingCsrf['json']['error'] ?? '') === 'csrf_invalid'
        && str_contains($api, "dt_api_require_admin('moderate reviews')")
        && str_contains($api, "dt_api_require_csrf(\$csrfToken, \$csrfPayload)")
        && str_contains($api, "RateLimiter::enforce('review_submission', \$clientIp, 5, 15)")
        && str_contains($api, 'ProductCatalog::isPublicProduct($product)')
        && str_contains($api, 'ReviewManager::createReview($reviewData, $isAdmin)')
        && str_contains($manager, 'Review could not be saved to persistent storage.')
        && str_contains($pdpJs, "'X-CSRF-Token': csrfMeta ? csrfMeta.content : ''");
});

run_test("Sec55.4q4: Public review reads hide contact/moderation data and fail closed without records", function() {
    $list = invoke_endpoint('api/reviews.php', null, ['limit' => '999999']);
    $api = (string)file_get_contents(__DIR__ . '/../api/reviews.php');
    $productPage = (string)file_get_contents(__DIR__ . '/../product.php');
    $checks = [
        $list['status'] === 503,
        ($list['json']['error'] ?? '') === 'review_data_unavailable',
        str_contains($api, "\$filters['public_only'] = true;"),
        str_contains($api, "'customer_name' => (string)(\$review['customer_name'] ?? '')"),
        !str_contains(substr($api, strpos($api, 'if (!$isAdmin || $statusParam === \'\')')), 'customer_email'),
        str_contains($productPage, '$revVerified = !empty($rev[\'verified\'])'),
        str_contains($productPage, '<?php if ($revVerified): ?>'),
        !str_contains($productPage, 'Helpful (1)'),
    ];
    return !in_array(false, $checks, true);
});

run_test("Sec55.4q5: Product rating summary, histogram, and cards use only valid approved ratings", function() {
    $catalog = (string)file_get_contents(__DIR__ . '/../src/ProductCatalog.php');
    $reviewManager = (string)file_get_contents(__DIR__ . '/../src/ReviewManager.php');
    $productPage = (string)file_get_contents(__DIR__ . '/../product.php');
    return substr_count($catalog, "status = 'approved' AND rating BETWEEN 1 AND 5") >= 3
        && str_contains($reviewManager, "r.rating BETWEEN 1 AND 5")
        && str_contains($productPage, 'Customer Review<?=')
        && str_contains($productPage, 'Based on <?= (int)$reviewTotal ?> approved review')
        && str_contains($productPage, 'No approved reviews yet')
        && !str_contains($productPage, '100% Recommended')
        && !str_contains($productPage, 'Verified Customer Reviews')
        && !str_contains($productPage, 'Submit Verified Review');
});

run_test("Sec55.4q6: Public payment methods match configured checkout gateways and channel eligibility", function() {
    $paymentGatewayFixture = [
        "CREATE TABLE payment_gateways (id INTEGER PRIMARY KEY, gateway_key TEXT, name TEXT, description TEXT, is_active INTEGER, is_test_mode INTEGER, is_recommended INTEGER, config_json TEXT, sort_order INTEGER, updated_at TEXT)",
        "INSERT INTO payment_gateways VALUES (1, 'direct_upi', 'Direct UPI', 'Test configured UPI', 1, 0, 1, '{\"upi_vpa\":\"merchant@example.test\",\"upi_name\":\"Test Merchant\",\"mcc\":\"5691\"}', 1, '2026-12-18 00:00:00')",
        "INSERT INTO payment_gateways VALUES (2, 'cod', 'Cash on Delivery', 'Test COD', 1, 0, 0, '{\"min_order\":299,\"max_order\":25000}', 2, '2026-12-18 00:00:00')",
        "INSERT INTO payment_gateways VALUES (3, 'razorpay', 'Razorpay', 'Disabled test gateway', 0, 1, 0, '{\"key_id\":\"\"}', 3, '2026-12-18 00:00:00')",
    ];
    $retail = invoke_endpoint('api/payments.php', null, ['action' => 'get_methods', 'channel' => 'retail'], [], [], $paymentGatewayFixture);
    $trade = invoke_endpoint('api/payments.php', null, ['action' => 'get_methods', 'channel' => 'retailer'], [], [], $paymentGatewayFixture);
    $retailMethods = $retail['json']['methods'] ?? [];
    $tradeMethods = $trade['json']['methods'] ?? [];
    $retailIds = array_column($retailMethods, 'id');
    $tradeIds = array_column($tradeMethods, 'id');
    return $retail['status'] === 200 && $trade['status'] === 200
        && in_array('direct_upi', $retailIds, true)
        && !in_array('wallet', $retailIds, true)
        && !in_array('bank_transfer', $retailIds, true)
        && !in_array('cod', $tradeIds, true)
        && !str_contains(json_encode($retailMethods), '50200088921102')
        && str_contains((string)file_get_contents(__DIR__ . '/../api/payments.php'), 'PaymentManager::getPublicConfig()');
});

run_test("Sec55.4q7: Product browser payload uses role-safe prices and WhatsApp quote matches selection", function() {
    $productPage = (string)file_get_contents(__DIR__ . '/../product.php');
    $pdpJs = (string)file_get_contents(__DIR__ . '/../assets/js/singleproduct.js');
    return str_contains($productPage, 'ProductCatalog::getPriceDisplay($item, $pdpUserRole)')
        && str_contains($productPage, "ProductCatalog::getPriceDisplay(\$item, \$pdpUserRole)['is_purchasable']")
        && str_contains($productPage, "unset(\$clientProductData[\$restrictedPriceField])")
        && str_contains($productPage, 'json_encode($clientProductData,')
        && str_contains($pdpJs, 'Number(sel.price) || Number(currentProduct.price)')
        && str_contains($pdpJs, 'currentProduct.full_set_pieces')
        && str_contains($pdpJs, 'Estimated Product Total:')
        && str_contains($pdpJs, 'NEW ORDER REQUEST');
});

run_test("Sec55.4q8: Wholesale product quantity cap remains on full MCQ multiples", function() {
    $pdpJs = (string)file_get_contents(__DIR__ . '/../assets/js/singleproduct.js');
    $maxValidQty = static fn(int $step): int => max($step, (int)floor(500 / $step) * $step);
    return str_contains($pdpJs, 'Math.floor(500 / step) * step')
        && !str_contains($pdpJs, 'if (currentQty > 500) currentQty = 500;')
        && $maxValidQty(3) === 498
        && $maxValidQty(128) === 384
        && $maxValidQty(600) === 600;
});

run_test("Sec55.4q9: WhatsApp order contact accepts only valid 10-digit Indian mobiles", function() {
    $pdpJs = (string)file_get_contents(__DIR__ . '/../assets/js/singleproduct.js');
    $productPage = (string)file_get_contents(__DIR__ . '/../product.php');
    return str_contains($pdpJs, 'function normalizeIndianMobile(rawValue)')
        && str_contains($pdpJs, "digits.length === 12 && digits.startsWith('91')")
        && str_contains($pdpJs, "digits.length === 11 && digits.startsWith('0')")
        && str_contains($pdpJs, "return /^[6-9][0-9]{9}$/.test(digits) ? digits : ''")
        && !str_contains($pdpJs, 'cleanP.slice(-10)')
        && str_contains($productPage, 'inputmode="numeric" maxlength="16"');
});

run_test("Sec55.4r: Payment order creation rejects client-only amounts without a saved order", function() {
    $csrf = str_repeat('a', 64);
    $res = invoke_endpoint('api/payment/create_order.php', ['csrf_token' => $csrf], [], [
        'csrf_token' => $csrf,
        'order_number' => 'CLIENT-SUBMITTED-ONLY', 'gateway' => 'razorpay', 'amount' => 1
    ]);
    return $res['status'] === 503 && ($res['json']['success'] ?? true) === false;
});

run_test("Sec55.4r7: Manual orders cannot forge payment, fulfillment, pricing, or live-storage state", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/orders.php');
    $page = (string)file_get_contents(__DIR__ . '/../admin/orders/create.php');
    $catalog = (string)file_get_contents(__DIR__ . '/../src/ProductCatalog.php');
    return str_contains($api, "Database::isMockMode()")
        && str_contains($api, "\$data['payment_status'] = \$manualPaymentMethod === 'credit' ? 'credit' : 'pending';")
        && str_contains($api, "\$data['fulfillment_status'] = 'processing';")
        && str_contains($api, "\$quantity === false || \$quantity < 1")
        && str_contains($api, "\$manualPaymentMethod === 'credit'")
        && !str_contains($page, '<option value="paid">')
        && !str_contains($page, '<option value="refunded">')
        && str_contains($page, 'maxlength="2000" placeholder="Complete delivery address" required')
        && str_contains($page, 'aria-readonly="true"')
        && str_contains($page, 'effective_full_set_wholesale_price')
        && str_contains($page, 'Server-calculated total')
        && str_contains($page, 'Full Set products can only be ordered')
        && str_contains($page, 'whole multiple of each product')
        && str_contains($page, 'do not have enough recorded stock')
        && str_contains($catalog, "'has_full_set_retailer_sale_price' =>")
        && str_contains($catalog, "'has_full_set_wholesale_sale_price' =>");
});

run_test("Sec55.4r1: Payment order creation enforces active gateway and COD limits from saved configuration", function() {
    $source = file_get_contents(__DIR__ . '/../api/payment/create_order.php');
    $checkout = file_get_contents(__DIR__ . '/../Shared/checkout.php');
    return str_contains($source, 'PaymentManager::getGateway($gatewayConfigKey)')
        && str_contains($source, "empty(\$gatewayConfig['is_active'])")
        && str_contains($source, "['min_order']")
        && str_contains($source, "['max_order']")
        && str_contains($checkout, 'window.paymentGatewaysConfig || {}')
        && str_contains($checkout, "option.style.display = isAvailable ? '' : 'none'")
        && !str_contains($checkout, "activePaymentMethod === 'cod' || activePaymentMethod === 'whatsapp'");
});

run_test("Sec55.4r2: Enabled Cashfree checkout is selectable and verifies server-side before success", function() {
    $source = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
    return str_contains($source, 'data-method="cashfree"')
        && str_contains($source, "cashfree: 'cashfree'")
        && str_contains($source, 'launchCashfreeCheckout(data, currentOrderData)')
        && str_contains($source, "gateway: 'cashfree'")
        && str_contains($source, 'completeOrderSuccess(order.order_number, order, data.gateway_payment_id || \'\')');
});

run_test("Sec55.4r4: COD handling fee is shown and comes from persisted server-side order totals", function() {
    $checkout = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
    $orderManager = (string)file_get_contents(__DIR__ . '/../src/OrderManager.php');
    $createOrder = (string)file_get_contents(__DIR__ . '/../api/payment/create_order.php');
    $schema = (string)file_get_contents(__DIR__ . '/../database/schema.sql');
    return str_contains($checkout, 'id="coPaymentFeeRow"')
        && substr_count($checkout, 'window.paymentGatewaysConfig?.cod?.config?.handling_fee') >= 2
        && str_contains($orderManager, "PaymentManager::getGateway('cod')")
        && str_contains($orderManager, "ordersHasColumn(\$db, 'payment_fee')")
        && str_contains($schema, '`payment_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00')
        && str_contains($createOrder, "'payment_fee'")
        && str_contains($createOrder, '$totalWithFee = $amount;');
});

run_test("Sec55.4r5: Checkout displays configured GST and adopts the server-priced order total", function() {
    $checkout = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
    $orderManager = (string)file_get_contents(__DIR__ . '/../src/OrderManager.php');
    return str_contains($checkout, 'window.DT_CHECKOUT_GST_RATE')
        && str_contains($checkout, 'id="coGstVal"')
        && str_contains($checkout, 'var serverTotal = Number(res && res.checkout && res.checkout.grand_total')
        && str_contains($orderManager, 'PricingCalculator::getConfiguredGstRate()')
        && !str_contains($checkout, 'Included (100% Tax Paid)');
});

run_test("Sec55.4r5a: Checkout rejects inactive or unconfigured gateways and enforces COD eligibility and limits before order creation", function() {
    $checkout = (string)file_get_contents(__DIR__ . '/../src/CheckoutManager.php');
    return str_contains($checkout, 'PaymentManager::getGateway($gatewayKey)')
        && str_contains($checkout, "if (!\$gateway || empty(\$gateway['is_active']))")
        && str_contains($checkout, "!in_array(\$resolvedRole, ['guest', 'customer'], true)")
        && str_contains($checkout, "'cashfree' => trim")
        && str_contains($checkout, "if (\$paymentMethod === 'cod')")
        && str_contains($checkout, "\$codMinimum = max(0.0, (float)(\$gatewayConfig['min_order'] ?? 0))")
        && str_contains($checkout, "\$codMinimum > 0 && \$codTotal < \$codMinimum")
        && str_contains($checkout, "\$codMaximum > 0 && \$codTotal > \$codMaximum");
});

run_test("Sec55.4r6: Checkout replaces client cart prices with server-validated line items", function() {
    $checkout = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
    $checkoutManager = (string)file_get_contents(__DIR__ . '/../src/CheckoutManager.php');
    return str_contains($checkoutManager, "'items'              => \$checkoutItems")
        && str_contains($checkoutManager, "'subtotal' => (float)(\$item['subtotal']")
        && !str_contains(substr($checkoutManager, strpos($checkoutManager, '$checkoutItems = array_map'), strpos($checkoutManager, '// Gateway creation')), "'stock_available'")
        && str_contains($checkout, 'Array.isArray(res.checkout.items)')
        && str_contains($checkout, 'lineTotal / qty')
        && str_contains($checkout, "localStorage.setItem('dtbrands_cart', JSON.stringify(cart))");
});

run_test("Sec55.4r6a: Order variants must belong to the submitted product and match available stock", function() {
    $manager = (string)file_get_contents(__DIR__ . '/../src/OrderManager.php');
    return str_contains($manager, 'A submitted variant must belong to this product')
        && str_contains($manager, 'selected variant is not available for this product')
        && str_contains($manager, 'has insufficient stock)')
        && str_contains($manager, 'WHERE id = ? AND product_id = ? AND stock_qty >= ?')
        && str_contains($manager, '$variantByIdStockStmt->execute([$qty, $varId, $prodId, $qty])');
});

run_test("Sec55.4r8: Customer pricing roles come from active database rows, not stale sessions", function() {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, type TEXT, status TEXT, kyc_status TEXT DEFAULT 'unverified', phone TEXT, password_hash TEXT)");
    $pdo->exec("INSERT INTO customers (id, type, status, kyc_status, phone, password_hash) VALUES (1, 'wholesale', 'active', 'verified', '9876500001', 'role-test-hash-1'), (2, 'reseller', 'pending', 'pending', '9876500002', 'role-test-hash-2'), (3, 'retailer', 'suspended', 'unverified', '9876500003', 'role-test-hash-3'), (4, 'retailer', 'active', 'pending', '9876500004', 'role-test-hash-4')");
    Database::setPdo($pdo, false);
    $bindRoleSession = static function (int $id, string $type) use ($pdo): void {
        $stmt = $pdo->prepare('SELECT password_hash FROM customers WHERE id = ?');
        $stmt->execute([$id]);
        $passwordHash = (string)$stmt->fetchColumn();
        $_SESSION['user'] = ['id' => $id, 'type' => $type];
        $_SESSION['customer_credential_fingerprint'] = hash('sha256', $passwordHash);
    };
    $bindRoleSession(1, 'customer');
    $activeRole = dt_api_resolve_customer_role(['id' => 1, 'type' => 'customer']);
    $bindRoleSession(2, 'wholesale');
    $pendingRole = dt_api_resolve_customer_role(['id' => 2, 'type' => 'wholesale']);
    $bindRoleSession(3, 'wholesale');
    $suspendedRole = dt_api_resolve_customer_role(['id' => 3, 'type' => 'wholesale']);
    $bindRoleSession(4, 'retailer');
    $unverifiedBusinessRole = dt_api_resolve_customer_role(['id' => 4, 'type' => 'retailer']);
    Database::setPdo(null, true);
    $bindRoleSession(1, 'wholesale');
    $offlineRole = dt_api_resolve_customer_role(['id' => 1, 'type' => 'wholesale']);
    Database::reset();
    $products = (string)file_get_contents(__DIR__ . '/../api/products.php');
    $search = (string)file_get_contents(__DIR__ . '/../api/search.php');
    $wishlist = (string)file_get_contents(__DIR__ . '/../api/wishlist.php');
    $orders = (string)file_get_contents(__DIR__ . '/../api/orders.php');
    $paymentCreate = (string)file_get_contents(__DIR__ . '/../api/payment/create_order.php');
    $paymentVerify = (string)file_get_contents(__DIR__ . '/../api/payment/verify.php');
    $upiStatus = (string)file_get_contents(__DIR__ . '/../api/payments/upi_status.php');
    $returns = (string)file_get_contents(__DIR__ . '/../api/returns.php');
    $auth = (string)file_get_contents(__DIR__ . '/../api/auth.php');
    $authRouter = (string)file_get_contents(__DIR__ . '/../api/auth/index.php');
    $mediaDownload = (string)file_get_contents(__DIR__ . '/../api/download_product_media.php');
    $guard = (string)file_get_contents(__DIR__ . '/../api/_guard.php');
    $authClass = (string)file_get_contents(__DIR__ . '/../src/Auth.php');
    $checkoutManager = (string)file_get_contents(__DIR__ . '/../src/CheckoutManager.php');
    return $activeRole === 'wholesale'
        && $pendingRole === 'customer'
        && $suspendedRole === 'customer'
        && $unverifiedBusinessRole === 'customer'
        && $offlineRole === 'customer'
        && str_contains($products, 'dt_api_resolve_customer_role($currentUser)')
        && str_contains($search, 'dt_api_resolve_customer_role($currentUser)')
        && str_contains($wishlist, 'dt_api_resolve_customer_role($currentUser)')
        && substr_count($orders, 'dt_api_get_active_customer($currentUser)') >= 2
        && str_contains($paymentCreate, 'dt_api_get_active_customer($currentUser)')
        && str_contains($paymentVerify, 'dt_api_get_active_customer($currentUser)')
        && str_contains($upiStatus, 'dt_api_get_active_customer($user)')
        && str_contains($returns, 'dt_api_get_active_customer($customer)')
        && str_contains($auth, 'dt_api_get_active_customer($_SESSION[\'user\'])')
        && substr_count($authRouter, 'dt_api_get_active_customer($user)') >= 3
        && str_contains($authRouter, "'logged_in' => (\$currentUser !== null)")
        && str_contains($mediaDownload, 'dt_api_resolve_customer_role($downloadUser)')
        && str_contains($guard, "'customer_store_unavailable'")
        && str_contains($guard, 'dt_api_require_customer DB error:')
        && str_contains($guard, 'SELECT id, type, status, kyc_status, phone, password_hash FROM customers WHERE id = ? LIMIT 1')
        && str_contains($guard, '$pdo === null || \\DTBrand\\Database::isMockMode()')
        && str_contains($authClass, 'function getVerifiedCurrentUser()')
        && str_contains($authClass, 'DT verified customer session lookup failed:')
        && str_contains((string)file_get_contents(__DIR__ . '/../index.php'), 'Auth::getVerifiedCurrentUser()')
        && str_contains((string)file_get_contents(__DIR__ . '/../shop.php'), 'Auth::getVerifiedCurrentUser()')
        && str_contains((string)file_get_contents(__DIR__ . '/../product.php'), 'Auth::getVerifiedCurrentUser()')
        && str_contains((string)file_get_contents(__DIR__ . '/../checkout.php'), 'Auth::getVerifiedCurrentUser()')
        && str_contains($checkoutManager, "Your account is not active.")
        && str_contains($checkoutManager, "Checkout customer status lookup failed:");
});

run_test("Sec55.4r27: Single-product recommendations use the caller's catalog visibility and price rules", function() {
    $products = (string)file_get_contents(__DIR__ . '/../api/products.php');
    $start = strpos($products, '// Recommendations are public API output too');
    $end = strpos($products, "echo json_encode([", $start === false ? 0 : $start);
    $recommendationBlock = ($start !== false && $end !== false) ? substr($products, $start, $end - $start) : '';
    return $recommendationBlock !== ''
        && str_contains($recommendationBlock, "if (!\$isTradeRole)")
        && str_contains($recommendationBlock, "!== 'full_set'")
        && str_contains($recommendationBlock, 'ProductCatalog::getPriceDisplay($recommended, $userRole)')
        && str_contains($recommendationBlock, '$maskRolePrices($recommended, $userRole, $isAdmin)');
});

run_test("Sec55.4r28: Product API price sorting orders the same effective prices it returns", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/products.php');
    return str_contains($api, "(float)(\$a['effective_price'] ?? 0) <=> (float)(\$b['effective_price'] ?? 0)")
        && str_contains($api, "(float)(\$b['effective_price'] ?? 0) <=> (float)(\$a['effective_price'] ?? 0)");
});

run_test("Sec55.4r9: Trade KYC decisions require durable audit storage and record before-after status", function() {
    $customersApi = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $actionStart = strpos($customersApi, "if (\$action === 'update_kyc_status')");
    $actionEnd = strpos($customersApi, "if (\$action === 'update_type')", $actionStart ?: 0);
    if ($actionStart === false || $actionEnd === false) return false;
    $action = substr($customersApi, $actionStart, $actionEnd - $actionStart);
    return str_contains($action, 'AuditManager::getInstance()')
        && str_contains($action, 'if (!$audit->isAvailable())')
        && str_contains($action, "'entity_type' => 'customer'")
        && str_contains($action, "'old_values' =>")
        && str_contains($action, "'new_values' =>")
        && str_contains($action, "'gst_verified' => (bool)(\$beforeKyc['gst_verified'] ?? false)")
        && str_contains($action, "'gst_verified' => (bool)(\$afterKyc['gst_verified'] ?? false)")
        && str_contains($action, "'account_status' =>")
        && str_contains($action, "\$newKycStatus === 'rejected'")
        && str_contains($action, "' Review note: ' . \$reviewNote");
});

run_test("Sec55.4r10: Customer account status changes commit with their audit records", function() {
    $customersApi = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $actionStart = strpos($customersApi, "if (\$action === 'update_status')");
    $actionEnd = strpos($customersApi, "if (\$action === 'update_kyc_status')", $actionStart ?: 0);
    if ($actionStart === false || $actionEnd === false) return false;
    $action = substr($customersApi, $actionStart, $actionEnd - $actionStart);
    return str_contains($action, "'action' => 'customer_status_updated'")
        && str_contains($action, "'old_values' => ['account_status' => \$previousStatus]")
        && str_contains($action, "'new_values' => ['account_status' => \$newStatus]")
        && str_contains($action, '$pdo->beginTransaction()')
        && str_contains($action, '$pdo->commit()')
        && str_contains($action, '$pdo->rollBack()');
});

run_test("Sec55.4r11: Admin customer creation and deletion are audited without retaining PII", function() {
    $customersApi = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $createStart = strpos($customersApi, "if (\$action === 'create')");
    $updateStart = strpos($customersApi, "if (\$action === 'update')", $createStart ?: 0);
    $deleteStart = strpos($customersApi, "if (\$action === 'delete')", $updateStart ?: 0);
    $statusStart = strpos($customersApi, "if (\$action === 'update_status')", $deleteStart ?: 0);
    if ($createStart === false || $updateStart === false || $deleteStart === false || $statusStart === false) return false;
    $create = substr($customersApi, $createStart, $updateStart - $createStart);
    $delete = substr($customersApi, $deleteStart, $statusStart - $deleteStart);
    return str_contains($create, "'customer_created'")
        && str_contains($delete, "'customer_deleted'")
        && str_contains($delete, 'protected_history')
        && str_contains($delete, 'http_response_code($hasProtectedHistory ? 409 : 400)')
        && str_contains($delete, 'Suspend the account instead.')
        && str_contains($create, '$pdo->beginTransaction()')
        && str_contains($delete, '$pdo->beginTransaction()')
        && str_contains($delete, 'PII was excluded from this audit event.')
        && str_contains($customersApi, '$persistCustomerAudit');
});

run_test("Sec55.4r29: Customer creation audit records the initial credit limit", function() {
    $customersApi = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $createStart = strpos($customersApi, "if (\$action === 'create')");
    $updateStart = strpos($customersApi, "if (\$action === 'update')", $createStart ?: 0);
    if ($createStart === false || $updateStart === false) return false;
    $create = substr($customersApi, $createStart, $updateStart - $createStart);
    return str_contains($create, "'customer_created'")
        && str_contains($create, "'credit_limit' => (float)(\$createdCustomer['credit_limit'] ?? 0)")
        && str_contains($create, '$persistCustomerAudit');
});

run_test("Sec55.4r12: Customer profile edits are atomic and audit only safe snapshots/categories", function() {
    $customersApi = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $actionStart = strpos($customersApi, "if (\$action === 'update')");
    $actionEnd = strpos($customersApi, "if (\$action === 'delete')", $actionStart ?: 0);
    if ($actionStart === false || $actionEnd === false) return false;
    $action = substr($customersApi, $actionStart, $actionEnd - $actionStart);
    return str_contains($action, "'customer_profile_updated'")
        && str_contains($action, "'business identity'")
        && str_contains($action, "'changed_categories' => \$safeCategories")
        && str_contains($action, '$customerAuditSnapshot($beforeUpdate)')
        && str_contains($action, '$pdo->beginTransaction()')
        && str_contains($action, '$pdo->rollBack()')
        && str_contains($customersApi, "['type', 'requested_trade_type', 'tier', 'status', 'credit_limit', 'outstanding_balance', 'commission_rate']")
        && str_contains($action, "'error' => 'balance_requires_ledger'")
        && !str_contains($action, "'outstanding_balance' => 'financial terms'");
});

run_test("Sec55.4r15: Customer exports require export permission, CSRF, and a confirmed non-PII audit record", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $actionStart = strpos($api, "if (\$action === 'log_export')");
    $actionEnd = strpos($api, "if (\$action === 'create')", $actionStart ?: 0);
    if ($actionStart === false || $actionEnd === false) return false;
    $action = substr($api, $actionStart, $actionEnd - $actionStart);
    return str_contains($api, "'log_export' => 'export customers'")
        && str_contains($api, 'dt_api_require_csrf()')
        && str_contains($action, "'entity_type' => 'export'")
        && str_contains($action, "'row_count' => \$rowCount")
        && str_contains($action, "'field_count' => \$fieldCount")
        && str_contains($action, 'fetchColumn()')
        && !str_contains($action, "'phone' =>")
        && !str_contains($action, "'email' =>")
        && !str_contains($action, "'gstin' =>");
});

run_test("Sec55.4r16: Report CSV and Excel exports require confirmed audit storage", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/reports.php');
    $exportStart = strpos($api, "if (\$action === 'export')");
    $jsonStart = strpos($api, '// JSON API Response', $exportStart ?: 0);
    if ($exportStart === false || $jsonStart === false) return false;
    $export = substr($api, $exportStart, $jsonStart - $exportStart);
    return str_contains($api, "dt_api_require_admin('access financial and sales reports')")
        && str_contains($export, "'action' => \$auditAction")
        && str_contains($export, "'entity_type' => 'export'")
        && str_contains($export, "'entity_id' => \$type")
        && str_contains($export, "'format' => \$exportFormat")
        && str_contains($export, 'auditCheck->fetchColumn()')
        && str_contains($export, "ReportManager::exportToCsv(\$type, \$range, \$filters)")
        && !str_contains($export, "'customer_phone' =>");
});
run_test("Sec55.4r16a: Reports API validates filter shapes and caps product row limits", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/reports.php');
    return str_contains($api, '$invalidReportField')
        && str_contains($api, "!is_string(\$rawRange)")
        && str_contains($api, "\$invalidReportField = 'limit';")
        && str_contains($api, 'min(500, (int)$_GET[\'limit\'])');
});

run_test("Sec55.4r16b: Reports reject unsupported action-specific enum filters and keep supported values", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $invalidOrders = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'orders', 'status' => 'unknown']);
    $invalidSales = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'sales', 'channel' => 'unknown']);
    $invalidCustomers = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'customers', 'role' => 'unknown']);
    $invalidRoleDetail = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'role_detail', 'role' => 'customer']);
    $invalidExport = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'export', 'type' => 'orders', 'status' => 'unknown']);
    $validOrders = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'orders', 'status' => 'RETURNED']);
    $validSales = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'sales', 'channel' => 'RETAIL']);
    $validCustomers = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'customers', 'role' => 'CUSTOMER']);
    $validRoleDetail = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'role_detail', 'role' => 'RESELLER']);
    $validExport = invoke_endpoint('api/reports.php', $superAdmin, ['action' => 'export', 'type' => 'customers', 'role' => 'CUSTOMER']);
    foreach ([$invalidOrders, $invalidSales, $invalidCustomers, $invalidRoleDetail, $invalidExport] as $invalid) {
        if ($invalid['status'] !== 400 || ($invalid['json']['error'] ?? '') !== 'invalid_report_filter') return false;
    }
    foreach ([$validOrders, $validSales, $validCustomers, $validRoleDetail, $validExport] as $valid) {
        if (($valid['json']['error'] ?? '') === 'invalid_report_filter') return false;
    }
    return ($invalidOrders['json']['field'] ?? '') === 'status'
        && ($invalidSales['json']['field'] ?? '') === 'channel'
        && ($invalidCustomers['json']['field'] ?? '') === 'role'
        && ($invalidRoleDetail['json']['field'] ?? '') === 'role'
        && ($invalidExport['json']['field'] ?? '') === 'status';
});

run_test("Sec55.4r17: Admin customer address saves commit with non-PII audit data", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/customer_addresses.php');
    $auth = (string)file_get_contents(__DIR__ . '/../src/Auth.php');
    $saveStart = strpos($api, "if (\$action === 'save')");
    $defaultStart = strpos($api, "if (\$action === 'set_default_shipping')", $saveStart ?: 0);
    if ($saveStart === false || $defaultStart === false) return false;
    $save = substr($api, $saveStart, $defaultStart - $saveStart);
    return str_contains($api, "dt_api_require_csrf()")
        && str_contains($api, "'create customer addresses'")
        && str_contains($save, "preg_match('/^\\d{6}$/', \$pin)")
        && str_contains($save, '$pdo->beginTransaction()')
        && str_contains($save, "'customer_address_created'")
        && str_contains($save, 'auditCheck->fetchColumn()')
        && str_contains($save, 'address and contact fields are excluded')
        && str_contains($auth, "'A complete address is required.'")
        && !str_contains($save, "'address_line1' =>")
        && !str_contains($save, "'phone' =>");
});

run_test("Sec55.4r18: Default and delete address actions verify ownership and audit atomically", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/customer_addresses.php');
    $shippingStart = strpos($api, "if (\$action === 'set_default_shipping')");
    $billingStart = strpos($api, "if (\$action === 'set_default_billing')", $shippingStart ?: 0);
    $deleteStart = strpos($api, "if (\$action === 'delete')", $billingStart ?: 0);
    $end = strpos($api, "dt_addr_json(400, ['success' => false, 'message' => 'Unrecognized action", $deleteStart ?: 0);
    if ($shippingStart === false || $billingStart === false || $deleteStart === false || $end === false) return false;
    $shipping = substr($api, $shippingStart, $billingStart - $shippingStart);
    $billing = substr($api, $billingStart, $deleteStart - $billingStart);
    $delete = substr($api, $deleteStart, $end - $deleteStart);
    foreach ([$shipping, $billing, $delete] as $action) {
        if (!str_contains($action, 'WHERE `id` = ? AND `customer_id` = ?')
            || !str_contains($action, '$pdo->beginTransaction()')
            || !str_contains($action, 'Auth::lockAddressBook($pdo, $customerId)')
            || !str_contains($action, 'dt_addr_record_change(')) return false;
    }
    return str_contains($shipping, 'customer_address_default_changed')
        && str_contains($shipping, 'Default shipping address update could not be confirmed.')
        && str_contains($billing, 'customer_billing_address_changed')
        && str_contains($billing, 'Billing address update could not be confirmed.')
        && str_contains($delete, 'customer_address_deleted')
        && str_contains($delete, '$delStmt->rowCount() !== 1')
        && str_contains($delete, "AND address_type != 'billing'")
        && str_contains($delete, 'Keep at least one shipping address on the customer account.')
        && str_contains($delete, 'Replacement default shipping address could not be confirmed.')
        && !str_contains($api, "'address_line1' => \$addrRow");
});

run_test("Sec55.4r19: Customer address API distinguishes an empty list from failed reads", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/customer_addresses.php');
    $readStart = strpos($api, "if (\$method === 'GET')");
    $postStart = strpos($api, "if (\$method === 'POST')", $readStart ?: 0);
    if ($readStart === false || $postStart === false) return false;
    $read = substr($api, $readStart, $postStart - $readStart);
    return str_contains($read, "SELECT `id` FROM `customers` WHERE `id` = ? LIMIT 1")
        && str_contains($read, "'customer_not_found'")
        && str_contains($read, 'Auth::getCustomerAddresses($customerId, $readStatus)')
        && str_contains($read, "\$readStatus !== 'database'")
        && str_contains($read, "'address_data_unavailable'")
        && str_contains($api, "'addresses' => \$updatedAddressesStatus === 'database' ? \$updatedAddresses : null");
});

run_test("Sec55.4r20: Customer and trade portal address APIs expose failed list reads", function() {
    $customerApi = (string)file_get_contents(__DIR__ . '/../api/auth.php');
    if (!str_contains($customerApi, "'address_data_unavailable'")
        || !str_contains($customerApi, 'Auth::getCustomerAddresses((int)$current[\'id\'], $addressReadStatus)')
        || !str_contains($customerApi, "'addresses_status' => \$addressReadStatus")) return false;

    foreach (['retailer', 'reseller', 'wholesale'] as $portal) {
        $api = (string)file_get_contents(__DIR__ . '/../api/' . $portal . '.php');
        if (!str_contains($api, 'dt_b2b_read_customer_addresses($userId)')
            || !str_contains($api, "'error' => 'address_data_unavailable'")
            || !str_contains($api, "'addresses_status' => \$addressRead['status']")) return false;
    }
    $helper = (string)file_get_contents(__DIR__ . '/../api/_b2b_helpers.php');
    return str_contains($helper, 'function dt_b2b_read_customer_addresses')
        && str_contains($helper, "'addresses' => \$status === 'database' ? \$addresses : null");
});

run_test("Sec55.4r21: Customer-owned default address updates verify ownership and use the real schema", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/auth.php');
    $start = strpos($api, "if (\$action === 'set_default_address'");
    $end = strpos($api, "if (\$action === 'delete_address'", $start ?: 0);
    if ($start === false || $end === false) return false;
    $action = substr($api, $start, $end - $start);
    return str_contains($action, 'WHERE `id` = ? AND `customer_id` = ?')
        && str_contains($action, '$pdo->beginTransaction()')
        && str_contains($action, 'Auth::lockAddressBook')
        && str_contains($action, '$pdo->rollBack()')
        && str_contains($action, "`address_type` = 'billing'")
        && str_contains($action, 'Default address update could not be confirmed.')
        && !str_contains($action, 'is_billing_default');
});

run_test("Sec55.4r22: Customer-owned address deletion is scoped and transactional", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/auth.php');
    $start = strpos($api, "if (\$action === 'delete_address'");
    $end = strpos($api, "if (\$action === 'change_password'", $start ?: 0);
    if ($start === false || $end === false) return false;
    $action = substr($api, $start, $end - $start);
    return str_contains($action, 'WHERE `id` = ? AND `customer_id` = ?')
        && str_contains($action, '$pdo->beginTransaction()')
        && str_contains($action, 'Auth::lockAddressBook')
        && str_contains($action, '$pdo->rollBack()')
        && str_contains($action, '$deleteStmt->rowCount() !== 1')
        && str_contains($action, 'Cannot delete your only saved shipping address.');
});

run_test("Sec55.4r23: All trade portal address mutations use shared ownership-safe transactions", function() {
    $helper = (string)file_get_contents(__DIR__ . '/../api/_b2b_helpers.php');
    foreach (['retailer', 'reseller', 'wholesale'] as $portal) {
        $api = (string)file_get_contents(__DIR__ . '/../api/' . $portal . '.php');
        if (!str_contains($api, 'dt_b2b_set_default_shipping($pdo, $userId, $addressId)')
            || !str_contains($api, 'dt_b2b_delete_shipping_address($pdo, $userId, $addressId)')) return false;
    }
    return str_contains($helper, "WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing'")
        && str_contains($helper, '$pdo->beginTransaction()')
        && str_contains($helper, '$pdo->commit()')
        && str_contains($helper, '$pdo->rollBack()')
        && str_contains($helper, "'status' => 409")
        && str_contains($helper, '$delete->rowCount() !== 1');
});

run_test("Sec55.4r24: Customer type and credit changes commit with verified audit records", function() {
    $api = str_replace("\r\n", "\n", (string)file_get_contents(__DIR__ . '/../api/customers.php'));
    $manager = str_replace("\r\n", "\n", (string)file_get_contents(__DIR__ . '/../src/CustomerManager.php'));
    $typeStart = strpos($api, "if (\$action === 'update_type')");
    $creditStart = strpos($api, "if (\$action === 'update_credit')", $typeStart ?: 0);
    $end = strpos($api, "http_response_code(400);\n        echo json_encode(['success' => false, 'message' => 'Unsupported customer action.", $creditStart ?: 0);
    if ($typeStart === false || $creditStart === false || $end === false) return false;
    $type = substr($api, $typeStart, $creditStart - $typeStart);
    $credit = substr($api, $creditStart, $end - $creditStart);
    return str_contains($api, '$runAuditedCustomerMutation = static function')
        && str_contains($api, "'customer_type_updated'")
        && str_contains($api, "'customer_credit_limit_updated'")
        && str_contains($api, '$persistCustomerAudit')
        && str_contains($api, '$pdo->beginTransaction()')
        && str_contains($type, '$runAuditedCustomerMutation(')
        && str_contains($credit, '$runAuditedCustomerMutation(')
        && str_contains($credit, 'is_finite((float)$data[\'credit_limit\'])')
        && str_contains($manager, '9999999999.99');
});

run_test("Sec55.4r25: Customer API distinguishes empty reads from database failures", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $manager = (string)file_get_contents(__DIR__ . '/../src/CustomerManager.php');
    $idStart = strpos($api, 'if ($id > 0)');
    $listStart = strpos($api, '$allCustomers = CustomerManager::getAll();', $idStart ?: 0);
    $end = strpos($api, 'if (!empty($search))', $listStart ?: 0);
    if ($idStart === false || $listStart === false || $end === false) return false;
    $idRead = substr($api, $idStart, $listStart - $idStart);
    $listRead = substr($api, $listStart, $end - $listStart);
    return str_contains($idRead, 'CustomerManager::getLookupStatus()')
        && str_contains($idRead, '$notFound ? 404 : 503')
        && str_contains($listRead, 'CustomerManager::getReadStatus()')
        && str_contains($listRead, 'if ($customerReadStatus !==')
        && str_contains($api, 'CustomerManager::getStats($allCustomers)')
        && str_contains($manager, 'public static function getStats(?array $customers = null)')
        && str_contains($manager, '$customers ?? self::getAll()');
});

run_test("Sec55.4r26: Internal customer notes commit with metadata-only audit events", function() {
    $api = str_replace("\r\n", "\n", (string)file_get_contents(__DIR__ . '/../api/customer_notes.php'));
    $createStart = strpos($api, "// ── CREATE ──\nif (\$method === 'POST')");
    $deleteStart = strpos($api, "if (\$method === 'DELETE')", $createStart ?: 0);
    if ($createStart === false || $deleteStart === false) return false;
    $create = substr($api, $createStart, $deleteStart - $createStart);
    $delete = substr($api, $deleteStart);
    return str_contains($api, "'GET' => 'view customer notes'")
        && str_contains($api, "'DELETE' => 'delete customer notes'")
        && str_contains($api, "default => 'edit customer notes'")
        && str_contains($api, 'dt_api_require_admin($notePermissionIntent)')
        && str_contains($api, 'dt_api_require_csrf()')
        && str_contains($api, 'function dt_notes_record_audit(')
        && str_contains($create, 'Audit storage is unavailable; the note was not saved.')
        && str_contains($create, "'customer_note_created'")
        && str_contains($create, "'note_length' => \$noteLength")
        && str_contains($create, 'SELECT `id`, `author_name`, `note_text`, `is_important`, `created_at`')
        && str_contains($create, '$savedNote = $verify->fetch(\\PDO::FETCH_ASSOC)')
        && str_contains($delete, "'customer_note_deleted'")
        && str_contains($delete, '$stmt->rowCount() !== 1')
        && str_contains($api, 'Note content was excluded from the audit record.')
        && str_contains($api, 'function_exists(\'mb_strlen\')');
});

run_test("Sec55.4r26a: Customer note deletion requires delete permission, not customer edit", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'customer-note-delete-csrf',
    ];
    $schema = [
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','customers','view'),('admin','customers','edit')",
    ];
    $response = invoke_endpoint('api/customer_notes.php', $session, ['id' => '1'], [], [
        'REQUEST_METHOD' => 'DELETE',
        'HTTP_X_CSRF_TOKEN' => 'customer-note-delete-csrf',
    ], $schema);
    return $response['status'] === 403 && ($response['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4r27: Customer notes reject malformed IDs, text, flags, and methods", function() {
    $csrf = 'customer-notes-input-csrf';
    $superAdmin = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $getId = invoke_endpoint('api/customer_notes.php', $superAdmin, ['customer_id' => ['1']]);
    $postCustomerId = invoke_endpoint('api/customer_notes.php', $superAdmin, [], [
        'customer_id' => ['1'], 'note_text' => 'Private staff note', 'is_important' => 0, '_csrf' => $csrf,
    ]);
    $postText = invoke_endpoint('api/customer_notes.php', $superAdmin, [], [
        'customer_id' => '1', 'note_text' => ['Private staff note'], 'is_important' => 0, '_csrf' => $csrf,
    ]);
    $postFlag = invoke_endpoint('api/customer_notes.php', $superAdmin, [], [
        'customer_id' => '1', 'note_text' => 'Private staff note', 'is_important' => 'yes', '_csrf' => $csrf,
    ]);
    $deleteId = invoke_endpoint('api/customer_notes.php', $superAdmin, ['id' => ['1']], [], [
        'REQUEST_METHOD' => 'DELETE', 'HTTP_X_CSRF_TOKEN' => $csrf,
    ]);
    $wrongMethod = invoke_endpoint('api/customer_notes.php', $superAdmin, [], [], ['REQUEST_METHOD' => 'PUT']);

    return $getId['status'] === 400 && ($getId['json']['error'] ?? '') === 'invalid_customer_id'
        && $postCustomerId['status'] === 400 && ($postCustomerId['json']['error'] ?? '') === 'invalid_customer_id'
        && $postText['status'] === 400 && ($postText['json']['error'] ?? '') === 'invalid_note_text'
        && $postFlag['status'] === 400 && ($postFlag['json']['error'] ?? '') === 'invalid_important_flag'
        && $deleteId['status'] === 400 && ($deleteId['json']['error'] ?? '') === 'invalid_note_id'
        && $wrongMethod['status'] === 405 && ($wrongMethod['json']['error'] ?? '') === 'method_not_allowed'
        && !str_contains($postText['body'], 'Array to string conversion');
});

run_test("Sec55.4r13: Trade KYC cannot be verified without a valid GSTIN or PAN", function() {
    $manager = (string)file_get_contents(__DIR__ . '/../src/CustomerManager.php');
    $api = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $queue = (string)file_get_contents(__DIR__ . '/../admin/customers/pending.php');
    return str_contains($manager, 'function getKycVerificationBlockReason')
        && str_contains($manager, 'Add a GSTIN or PAN before marking trade KYC verified.')
        && str_contains($manager, "if (\$status === 'verified' && self::getKycVerificationBlockReason(\$id) !== null)")
        && str_contains($api, '$verificationBlock = CustomerManager::getKycVerificationBlockReason($targetId)')
        && str_contains($queue, 'Edit business identity')
        && str_contains($queue, 'Correct the invalid GSTIN before verification.');
});

run_test("Sec55.4r14: Trade KYC queue displays the registered business name", function() {
    $queue = (string)file_get_contents(__DIR__ . '/../admin/customers/pending.php');
    return str_contains($queue, 'SELECT `id`, `name`, `business_name`')
        && str_contains($queue, 'Business:')
        && str_contains($queue, 'htmlspecialchars($businessName, ENT_QUOTES, \'UTF-8\')');
});

run_test("Sec55.4r14a: KYC queue includes active retail customers awaiting KYC review", function() {
    $queue = (string)file_get_contents(__DIR__ . '/../admin/customers/pending.php');
    return str_contains($queue, "WHERE `type` IN ('retail', 'retailer', 'wholesale', 'reseller')")
        && str_contains($queue, "AND (`status` = 'pending' OR `kyc_status` = 'pending')");
});

run_test("Sec55.4r14b: Retailer application approval waits for verified KYC and preserves rejected retail accounts", function() {
    $retailerApi = (string)file_get_contents(__DIR__ . '/../api/retailer.php');
    $customersApi = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $manager = (string)file_get_contents(__DIR__ . '/../src/CustomerManager.php');
    $queue = (string)file_get_contents(__DIR__ . '/../admin/customers/pending.php');
    $migration = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_23_000002_add_requested_trade_type.sql');
    return str_contains($retailerApi, "requested_trade_type = CASE WHEN type = 'retail' THEN 'retailer' ELSE NULL END")
        && str_contains($customersApi, 'CustomerManager::approveRetailerApplication($targetId)')
        && str_contains($manager, "requested_trade_type = 'retailer' AND kyc_status = 'verified'")
        && str_contains($manager, '$clearRejectedRetailerRequest = $isRetailerApplication && $status === \'rejected\';')
        && str_contains($queue, "'Retailer Application'")
        && str_contains($queue, "'Reject Application'")
        && str_contains($migration, "ADD COLUMN `requested_trade_type` ENUM('retailer', 'wholesale', 'reseller')");
});

run_test("Sec55.4r14c: Admin approval promotes a verified retail application and commits its role audit", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'retailer-approval-csrf'];
    $customerSchema = "CREATE TABLE customers (
        id INTEGER PRIMARY KEY, name TEXT NOT NULL, business_name TEXT NULL, phone TEXT NOT NULL,
        email TEXT NULL, type TEXT NOT NULL, requested_trade_type TEXT NULL, city TEXT NULL, state TEXT NULL, tier TEXT NULL,
        credit_limit NUMERIC DEFAULT 0, outstanding_balance NUMERIC DEFAULT 0, total_orders INTEGER DEFAULT 0,
        lifetime_spend NUMERIC DEFAULT 0, commission_rate NUMERIC DEFAULT 0, gstin TEXT NULL,
        gst_verified INTEGER DEFAULT 0, pan TEXT NULL, status TEXT NOT NULL, created_at TEXT NULL,
        kyc_status TEXT NOT NULL DEFAULT 'unverified', password_hash TEXT NULL
    )";
    $auditSchema = "CREATE TABLE audit_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL,
        user_name TEXT DEFAULT 'system', actor_role TEXT DEFAULT 'admin', action TEXT NOT NULL,
        entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL,
        status TEXT NOT NULL DEFAULT 'success', details TEXT NULL, ip_address TEXT NULL,
        user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP
    )";
    $response = invoke_endpoint('api/customers.php', $session, [], [
        'action' => 'update_status', 'id' => '202', 'status' => 'active', 'csrf_token' => 'retailer-approval-csrf',
    ], [], [
        'DROP TABLE customers',
        $customerSchema,
        $auditSchema,
        "INSERT INTO customers (id,name,phone,type,requested_trade_type,status,kyc_status,gstin,gst_verified,pan) VALUES (202,'Retail Applicant','9876500202','retail','retailer','active','verified','24AAAAA0000A1Z5',1,'ABCDE1234F')",
    ], "SELECT type, requested_trade_type, status, kyc_status,
        (SELECT COUNT(*) FROM audit_logs WHERE action='customer_status_updated' AND entity_id='202') AS audit_count,
        (SELECT old_values FROM audit_logs WHERE action='customer_status_updated' AND entity_id='202' LIMIT 1) AS old_values,
        (SELECT new_values FROM audit_logs WHERE action='customer_status_updated' AND entity_id='202' LIMIT 1) AS new_values
        FROM customers WHERE id=202");
    $saved = $response['inspect'][0] ?? [];
    return $response['status'] === 200
        && ($response['json']['success'] ?? false) === true
        && ($response['json']['type'] ?? '') === 'retailer'
        && ($saved['type'] ?? '') === 'retailer'
        && array_key_exists('requested_trade_type', $saved) && $saved['requested_trade_type'] === null
        && ($saved['status'] ?? '') === 'active'
        && ($saved['kyc_status'] ?? '') === 'verified'
        && (int)($saved['audit_count'] ?? 0) === 1
        && str_contains((string)($saved['old_values'] ?? ''), '"type":"retail"')
        && str_contains((string)($saved['new_values'] ?? ''), '"type":"retailer"');
});

run_test("Sec55.4r7: Checkout cart names and metadata render as text instead of HTML", function() {
    $checkout = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
    $rendererStart = strpos($checkout, 'window.renderCheckoutItems = function()');
    $rendererEnd = strpos($checkout, '/* Coupon Logic', $rendererStart ?: 0);
    if ($rendererStart === false || $rendererEnd === false) return false;
    $renderer = substr($checkout, $rendererStart, $rendererEnd - $rendererStart);
    return str_contains($renderer, 'name.textContent = itemName')
        && str_contains($renderer, 'meta.textContent =')
        && !str_contains($renderer, 'listContainer.innerHTML')
        && str_contains($renderer, "parsedImageUrl.protocol === 'https:' || parsedImageUrl.protocol === 'http:'");
});

run_test("Sec55.4r3: Cashfree redirect return binds its provider order to the saved app order", function() {
    $checkout = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
    $manager = (string)file_get_contents(__DIR__ . '/../src/PaymentManager.php');
    return str_contains($manager, 'cashfree_order_id={order_id}&app_order_number=')
        && str_contains($checkout, "cashfreeReturnParams.get('cashfree_order_id')")
        && str_contains($checkout, "cashfreeReturnParams.get('app_order_number')")
        && str_contains($checkout, "sessionStorage.setItem('dt_cashfree_return_' + order.order_number")
        && str_contains($checkout, "cf_order_id: returnedCfOrder");
});

run_test("Sec55.4s: Public payment endpoints use the origin allowlist", function() {
    $createSource = file_get_contents(__DIR__ . '/../api/payment/create_order.php');
    $configSource = file_get_contents(__DIR__ . '/../api/payment/config.php');
    return str_contains($createSource, "require_once __DIR__ . '/../cors.php'")
        && str_contains($configSource, "require_once __DIR__ . '/../cors.php'")
        && !str_contains($createSource, 'Access-Control-Allow-Origin: *')
        && !str_contains($configSource, 'Access-Control-Allow-Origin: *');
});

run_test("Sec55.4s1: Inline payment gateway configuration is HTML-safe encoded", function() {
    $checkout = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
    return str_contains($checkout, 'json_encode($paymentGateways, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE)');
});

run_test("Sec55.4s2: Inline checkout user, address, and product data use HTML-safe JSON encoding", function() {
    $standalone = (string)file_get_contents(__DIR__ . '/../checkout.php');
    $shared = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
    $safeFlags = 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE';
    return str_contains($standalone, 'json_encode($dbProductsForCheckout, $safeJsonFlags)')
        && str_contains($standalone, 'json_encode($currentUser ?')
        && str_contains($standalone, '$safeJsonFlags | JSON_UNESCAPED_UNICODE')
        && substr_count($shared, $safeFlags) >= 4
        && str_contains($shared, 'json_encode($coSavedAddresses ?? [], ' . $safeFlags . ')');
});

run_test("Sec55.4s3: Home, product, cart, and wishlist bootstrap data use HTML-safe JSON encoding", function() {
    $flags = 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE';
    $index = (string)file_get_contents(__DIR__ . '/../index.php');
    $product = (string)file_get_contents(__DIR__ . '/../product.php');
    $cart = (string)file_get_contents(__DIR__ . '/../Shared/cart.php');
    $wishlistPartial = (string)file_get_contents(__DIR__ . '/../Shared/wishlist.php');
    $wishlistPage = (string)file_get_contents(__DIR__ . '/../wishlist.php');
    return str_contains($index, '$safeJsonFlags')
        && str_contains($index, 'json_encode(array_values($products), $safeJsonFlags)')
        && str_contains($product, '$safeJsonFlags | JSON_UNESCAPED_UNICODE')
        && str_contains($product, 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE')
        && str_contains($cart, 'json_encode($dbProductsForCart, ' . $flags . ')')
        && str_contains($wishlistPartial, 'json_encode($dbProductsForWishlist, ' . $flags . ')')
        && str_contains($wishlistPage, '$safeJsonFlags');
});

run_test("Sec55.4s4: Trade storefront order data uses HTML-safe JSON encoding", function() {
    $flags = 'JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE';
    foreach (['wholesale.php', 'retailer.php', 'reseller.php'] as $page) {
        $source = (string)file_get_contents(__DIR__ . '/../' . $page);
        if (!str_contains($source, 'json_encode($realOrders, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | ' . $flags . ')')) return false;
    }
    return true;
});

run_test("Sec55.4s5: Admin customer, order, product, and search data use script-safe JSON", function() {
    $checks = [
        ['../admin/includes/adminheader.php', 'json_encode($hdrProds, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG'],
        ['../admin/includes/adminheader.php', 'json_encode($hdrOrders, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG'],
        ['../admin/includes/adminheader.php', 'json_encode($hdrPartners, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG'],
        ['../admin/customers/index.php', 'json_encode($customersList, JSON_HEX_TAG'],
        ['../admin/customers/active.php', 'json_encode($customersList, JSON_HEX_TAG'],
        ['../admin/customers/inactive.php', 'json_encode($customersList, JSON_HEX_TAG'],
        ['../admin/customers/wholesalers.php', 'json_encode($customersList, JSON_HEX_TAG'],
        ['../admin/customers/retailers.php', 'json_encode($customersList, JSON_HEX_TAG'],
        ['../admin/customers/resellers.php', 'json_encode($customersList, JSON_HEX_TAG'],
        ['../admin/orders/components/order-table.php', '$ordersClientPayload = json_encode('],
        ['../admin/orders/export.php', 'json_encode($export_orders, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG'],
        ['../admin/orders/create.php', 'json_encode($productPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG'],
        ['../admin/products/edit.php', 'JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG'],
        ['../admin/products/index.php', 'json_encode(array_values($categoriesList), JSON_HEX_TAG'],
        ['../admin/products/components/product-variants.php', 'json_encode($vSeedVariants, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG'],
        ['../admin/products/components/product-form.php', 'json_encode($pfAllSubCats, JSON_HEX_TAG']
    ];
    foreach ($checks as [$path, $snippet]) {
        $source = (string)file_get_contents(__DIR__ . '/' . $path);
        if (!str_contains($source, $snippet) || !str_contains($source, 'JSON_INVALID_UTF8_SUBSTITUTE')) return false;
    }
    $header = (string)file_get_contents(__DIR__ . '/../admin/includes/adminheader.php');
    return str_contains($header, 'message.textContent = String(msg || \'\')')
        && !str_contains($header, '<span>${msg}</span>');
});

run_test("Sec55.4s6: Admin marketing and shipping row payloads are safe in inline event attributes", function() {
    $files = [
        '../admin/marketing/social.php' => '$c',
        '../admin/marketing/share-templates.php' => '$t',
        '../admin/marketing/homepage.php' => '$sec',
        '../admin/marketing/banners.php' => '$b',
        '../admin/marketing/announcements.php' => '$a',
        '../admin/shipping/zones.php' => '$z',
        '../admin/shipping/exceptions.php' => '$ex'
    ];
    foreach ($files as $path => $rowVar) {
        $source = (string)file_get_contents(__DIR__ . '/' . $path);
        if (!str_contains($source, 'htmlspecialchars(json_encode(' . $rowVar . ', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES')) return false;
    }
    $collections = (string)file_get_contents(__DIR__ . '/../admin/marketing/collections.php');
    return str_contains($collections, '/admin/catalogue/collections/edit.php?id=')
        && !str_contains($collections, 'openEditCollectionModal(<?php');
});

run_test("Sec55.4s7: Trade product click payloads and cart/account bootstrap data are script-safe", function() {
    $flags = 'JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE';
    foreach (['wholesale.php', 'retailer.php', 'reseller.php'] as $page) {
        $source = (string)file_get_contents(__DIR__ . '/../' . $page);
        if (substr_count($source, 'json_encode($prod, ' . $flags . ')') !== 8) return false;
        if (!str_contains($source, 'json_encode($walletData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG')) return false;
    }
    $cart = (string)file_get_contents(__DIR__ . '/../cart.php');
    $account = (string)file_get_contents(__DIR__ . '/../account.php');
    $singleHeader = (string)file_get_contents(__DIR__ . '/../includes/singelproduthader.php');
    return str_contains($cart, '$safeJsonFlags')
        && str_contains($account, 'json_encode($acCsrf, JSON_HEX_TAG')
        && str_contains($singleHeader, '$shJsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;')
        && substr_count($singleHeader, ', $shJsonFlags)') === 15;
});

run_test("Sec55.4s8: Admin live search renders database values without inline JavaScript", function() {
    $header = (string)file_get_contents(__DIR__ . '/../admin/includes/adminheader.php');
    $dashboard = (string)file_get_contents(__DIR__ . '/../admin/assets/js/admin.js');
    $headerStart = strpos($header, 'window.handleAdmHeaderLiveSearch = function(query, isMobile) {');
    $headerEnd = strpos($header, 'window.selectSearchProduct = function(prodId, sku) {', $headerStart === false ? 0 : $headerStart);
    $dashboardStart = strpos($dashboard, 'function handleGlobalSearch(query, isMobile) {');
    $dashboardEnd = strpos($dashboard, 'window.selectSearchProduct = function(prodId, sku) {', $dashboardStart === false ? 0 : $dashboardStart);
    if ($headerStart === false || $headerEnd === false || $dashboardStart === false || $dashboardEnd === false) return false;

    $headerSearch = substr($header, $headerStart, $headerEnd - $headerStart);
    $dashboardSearch = substr($dashboard, $dashboardStart, $dashboardEnd - $dashboardStart);
    $delegatedActions = str_contains($header, 'function bindAdmSearchResultActions()')
        && str_contains($header, "container.addEventListener('click', activateSearchAction)")
        && str_contains($header, "container.addEventListener('keydown', activateSearchAction)")
        && str_contains($header, "item.dataset.searchQuery || ''");

    return $delegatedActions
        && str_contains($headerSearch, 'data-search-action="product"')
        && str_contains($headerSearch, 'data-search-action="order"')
        && str_contains($headerSearch, 'data-search-action="partner"')
        && str_contains($headerSearch, 'escapeAdmSearchHtml(query)')
        && str_contains($dashboardSearch, 'data-search-action="product"')
        && str_contains($dashboardSearch, 'data-search-action="order"')
        && str_contains($dashboardSearch, 'data-search-action="partner"')
        && str_contains($dashboardSearch, 'data-search-query="${escapeHtml(query)}"')
        && !str_contains($headerSearch, 'onclick=')
        && !str_contains($dashboardSearch, 'onclick=')
        && !str_contains($headerSearch, '${query}')
        && !str_contains($headerSearch, '${p.name}')
        && !str_contains($headerSearch, '${pt.name}')
        && !str_contains($dashboardSearch, "onclick=\"window.executeGlobalSearch('");
});

run_test("Sec55.4s9: Reseller support tickets escape user fields and encode follow-up links", function() {
    $source = (string)file_get_contents(__DIR__ . '/../assets/js/reseller.js');
    $start = strpos($source, 'function renderTicketsView() {');
    $end = strpos($source, 'function handleCreateTicket(e) {', $start === false ? 0 : $start);
    if ($start === false || $end === false) return false;

    $renderer = substr($source, $start, $end - $start);
    foreach ([
        'var ticketId = escapeWsHtml(t.id || \'\');',
        'var orderId = escapeWsHtml(t.orderId || \'\');',
        'var status = escapeWsHtml(t.status || \'\');',
        'var category = escapeWsHtml(t.category || \'\');',
        'var message = escapeWsHtml(t.message || \'\');',
        'var date = escapeWsHtml(t.date || \'\');',
        'encodeURIComponent(\'Hi, following up on Reseller Ticket #\' + String(t.id || \'\'))',
        'target="_blank" rel="noopener noreferrer"',
    ] as $safeContract) {
        if (!str_contains($renderer, $safeContract)) return false;
    }

    return !str_contains($renderer, '${t.id}')
        && !str_contains($renderer, '${t.orderId}')
        && !str_contains($renderer, '${t.status}')
        && !str_contains($renderer, '${t.category}')
        && !str_contains($renderer, '${t.message}')
        && !str_contains($renderer, '${t.date}');
});

run_test("Sec55.4s10: Reseller billing address preview inserts saved fields as text", function() {
    $source = (string)file_get_contents(__DIR__ . '/../assets/js/reseller.js');
    $start = strpos($source, 'window.handleSaveMainAddressForm = function(e) {');
    $end = strpos($source, '/* ── Dynamic Warehouse & Secondary Delivery Address Controllers ── */', $start === false ? 0 : $start);
    if ($start === false || $end === false) return false;

    $saveHandler = substr($source, $start, $end - $start);
    return str_contains($saveHandler, 'bFullEl.appendChild(document.createTextNode(addr))')
        && str_contains($saveHandler, 'bFullEl.appendChild(document.createTextNode(city + \', \' + state + \' - \' + pin))')
        && str_contains($saveHandler, 'gstStrong.textContent = gstin')
        && !str_contains($saveHandler, 'bFullEl.innerHTML')
        && !str_contains($saveHandler, '<strong>\' + gstin');
});

run_test("Sec55.4s11: Reseller report CSV neutralizes formulas and uses a UTF-8 Blob download", function() {
    $source = (string)file_get_contents(__DIR__ . '/../assets/js/reseller.js');
    $start = strpos($source, 'function exportReportsToCsv() {');
    $end = strpos($source, 'function downloadWalletStatement() {', $start === false ? 0 : $start);
    if ($start === false || $end === false) return false;

    $exporter = substr($source, $start, $end - $start);
    return str_contains($exporter, '].map(resellerCsvCell)')
        && str_contains($exporter, 'headers.map(resellerCsvCell)')
        && str_contains($exporter, "new Blob(['\\uFEFF' + csvText]")
        && str_contains($exporter, 'URL.createObjectURL(')
        && str_contains($exporter, 'URL.revokeObjectURL(objectUrl)')
        && !str_contains($exporter, 'encodeURI(')
        && !str_contains($exporter, 'o.productName.replace(');
});

run_test("Sec55.4s12: Storefront toast messages render as text", function() {
    $source = (string)file_get_contents(__DIR__ . '/../assets/js/core.js');
    $start = strpos($source, 'window.showToast = function (msg, explicitType) {');
    $end = strpos($source, '// Global Cart State Manager', $start === false ? 0 : $start);
    if ($start === false || $end === false) return false;

    $toast = substr($source, $start, $end - $start);
    return str_contains($toast, "var cleanMessage = String(msg == null ? '' : msg);")
        && str_contains($toast, 'messageNode.textContent = cleanMessage')
        && str_contains($toast, "var lowerMessage = cleanMessage.toLowerCase()")
        && !str_contains($toast, "' + msg + '");
});

run_test("Sec55.4s13: Checkout order numbers are bounded before retry identity is used", function() {
    $arrayOrderNumber = invoke_endpoint('api/orders.php', null, [], [
        'action' => 'create', 'order_number' => ['DT-ORD-ABC'],
        'items' => [['product_id' => 1, 'quantity' => 1]]
    ]);
    $oversizedOrderNumber = invoke_endpoint('api/orders.php', null, [], [
        'action' => 'create', 'order_number' => str_repeat('A', 51),
        'items' => [['product_id' => 1, 'quantity' => 1]]
    ]);
    $malformedOrderNumber = invoke_endpoint('api/orders.php', null, [], [
        'action' => 'create', 'order_number' => 'DT-ORD/ABC',
        'items' => [['product_id' => 1, 'quantity' => 1]]
    ]);
    $checkoutManager = (string)file_get_contents(__DIR__ . '/../src/CheckoutManager.php');
    return $arrayOrderNumber['status'] === 400 && ($arrayOrderNumber['json']['field'] ?? '') === 'order_number'
        && $oversizedOrderNumber['status'] === 400 && ($oversizedOrderNumber['json']['field'] ?? '') === 'order_number'
        && $malformedOrderNumber['status'] === 400 && ($malformedOrderNumber['json']['error'] ?? '') === 'invalid_order_number'
        && str_contains($checkoutManager, "'order_number'       => trim((string)(\$payload['order_number'] ?? ''))");
});

run_test("Sec55.4s14: Active cart drawer escapes local and catalogue product fields", function() {
    $cart = (string)file_get_contents(__DIR__ . '/../Shared/cart.php');
    $rendererStart = strpos($cart, 'window.renderCart = function()');
    $rendererEnd = strpos($cart, 'window.addRecToCart = function(productId)', $rendererStart === false ? 0 : $rendererStart);
    if ($rendererStart === false || $rendererEnd === false) return false;
    $renderer = substr($cart, $rendererStart, $rendererEnd - $rendererStart);
    return str_contains($cart, 'function escapeCartHtml(value)')
        && str_contains($cart, 'function safeCartImage(value)')
        && str_contains($renderer, 'escapeCartHtml(p.name || p.title ||')
        && str_contains($renderer, 'safeCartImage(p.image || p.img)')
        && str_contains($renderer, 'Number.isSafeInteger(recId)')
        && str_contains($renderer, 'escapeCartHtml(item.name ||')
        && str_contains($renderer, 'escapeCartHtml(item.size ||')
        && str_contains($renderer, 'escapeCartHtml(item.color ||')
        && str_contains($renderer, 'safeCartImage(item.image || item.img)')
        && !str_contains($renderer, "' + (item.name ||")
        && !str_contains($renderer, "' + (p.name ||");
});

run_test("Sec55.4s15: Quick view escapes catalog fields and restricts media sources", function() {
    $quickview = (string)file_get_contents(__DIR__ . '/../Shared/quickview.php');
    return str_contains($quickview, 'function escapeQvHtml(value)')
        && str_contains($quickview, 'function safeQvImage(value)')
        && str_contains($quickview, 'var productName = escapeQvHtml(savedName);')
        && str_contains($quickview, "var badgeText = escapeQvHtml(p.badge || '')")
        && str_contains($quickview, 'escapeQvHtml(s)')
        && str_contains($quickview, 'safeQvImage(p.image ||')
        && str_contains($quickview, "Object.prototype.hasOwnProperty.call(colorHexMap, colorName)")
        && str_contains($quickview, "escapeQvHtml('https://api.whatsapp.com/send?")
        && !str_contains($quickview, "'<h2 class=\"modal-name\">' + p.name");
});
run_test("Sec55.4s15a: Quick view never invents missing product details, options, or photos", function() {
    $quickview = (string)file_get_contents(__DIR__ . '/../Shared/quickview.php');
    $quickViewStart = strpos($quickview, 'window.openQV = function(id)');
    $quickViewEnd = $quickViewStart === false ? false : strpos($quickview, 'window.openQuickView = window.openQV;', $quickViewStart);
    $quickViewController = ($quickViewStart !== false && $quickViewEnd !== false)
        ? substr($quickview, $quickViewStart, $quickViewEnd - $quickViewStart)
        : '';
    return $quickViewController !== ''
        && str_contains($quickViewController, 'window.currentQVProduct = null;')
        && str_contains($quickViewController, "window.showToast('This product is no longer available.', 'error')")
        && str_contains($quickViewController, 'No size information listed')
        && str_contains($quickViewController, 'No colour information listed')
        && str_contains($quickview, 'return [safeQvImage(p.image || p.primary_image || \'\')];')
        && str_contains($quickViewController, 'Number.isFinite(productPrice) && productPrice > 0')
        && str_contains($quickViewController, 'Price on request')
        && !str_contains($quickViewController, 'x.name == lookup')
        && !str_contains($quickViewController, 'Fallback product if not in array')
        && !str_contains($quickViewController, '/assets/images/product1.png')
        && !str_contains($quickViewController, "['Free Size']")
        && !str_contains($quickViewController, "['Standard']");
});
run_test("Sec55.4s15b: Product details modal uses only saved attributes and neutral unknown states", function() {
    $quickview = (string)file_get_contents(__DIR__ . '/../Shared/quickview.php');
    $controllerStart = strpos($quickview, 'window.openProductDetails = function(id)');
    $controllerEnd = $controllerStart === false ? false : strpos($quickview, 'window.closeProductDetails = function()', $controllerStart);
    $controller = ($controllerStart !== false && $controllerEnd !== false)
        ? substr($quickview, $controllerStart, $controllerEnd - $controllerStart)
        : '';
    return $controller !== ''
        && str_contains($controller, 'var p = hasLookup ? products.find(function(x)')
        && str_contains($controller, 'window.closeProductDetails();')
        && str_contains($controller, 'p.description || p.short_description')
        && str_contains($controller, 'p.fabric || p.material || \'Not specified\'')
        && str_contains($controller, "savedStock === true || savedStock === 1 || savedStock === '1'")
        && str_contains($controller, 'Not listed')
        && str_contains($controller, 'Price on request')
        && !str_contains($controller, 'x.name == lookup')
        && !str_contains($controller, "p = id;")
        && !str_contains($controller, "'/assets/images/product1.png'")
        && !str_contains($controller, "['Free Size']")
        && !str_contains($controller, "['Standard']")
        && !str_contains($quickview, '<span class="pd-size-pill">Free Size</span>')
        && !str_contains($quickview, '<span class="pd-size-pill">Maroon</span>')
        && !str_contains($quickview, 'Handcrafted luxury ethnic wear from DT Brand');
});

run_test("Sec55.4s16: Shoppable reels restrict media kinds, protocols, and embed hosts", function() {
    $reels = (string)file_get_contents(__DIR__ . '/../Shared/reels.php');
    return str_contains($reels, 'function reSafeMediaSource(value, kind)')
        && str_contains($reels, "url.protocol !== 'http:' && url.protocol !== 'https:'")
        && str_contains($reels, "var kind = requestedKind === 'embed' ? 'embed' : 'video'")
        && str_contains($reels, "var embedHosts = ['youtube.com', 'youtu.be', 'instagram.com', 'vimeo.com']")
        && str_contains($reels, "data-media=\"' + mediaKind + '\"")
        && !str_contains($reels, "data-media=\"' + media.kind + '\"");
});

run_test("Sec55.4s17: Product page does not serialize raw wholesaler variant pricing", function() {
    $product = str_replace("\r\n", "\n", (string)file_get_contents(__DIR__ . '/../product.php'));
    $restrictedFieldsStart = strpos($product, "foreach ([\n            'customer_price'");
    $restrictedFieldsEnd = strpos($product, '] as $restrictedPriceField)', $restrictedFieldsStart === false ? 0 : $restrictedFieldsStart);
    if ($restrictedFieldsStart === false || $restrictedFieldsEnd === false) return false;
    $restrictedFields = substr($product, $restrictedFieldsStart, $restrictedFieldsEnd - $restrictedFieldsStart);
    return str_contains($restrictedFields, "'wholesaler_mcq_variants'")
        && str_contains($product, "\$clientProductData['variants'] = \$safeVariants(")
        && str_contains($product, "\$clientProductData['full_set_variants'] = \$safeVariants(")
        && str_contains($product, 'json_encode($clientProductData,');
});

run_test("Sec55.4s18: Shop page encodes every inline bootstrap value for HTML script context", function() {
    $shop = (string)file_get_contents(__DIR__ . '/../shop.php');
    $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
    $encodedAttack = json_encode('</script><script>alert(1)</script>', $flags);
    foreach (preg_split('/\\R/', $shop) as $line) {
        if (str_contains($line, 'json_encode(') && !str_contains($line, '$safeJsonFlags')) return false;
    }
    return str_contains($shop, '$safeJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;')
        && str_contains($shop, 'window.allProducts = <?php echo json_encode(array_values($products), $safeJsonFlags | JSON_UNESCAPED_UNICODE); ?>;')
        && str_contains($shop, 'window.shopProductsData = window.allProducts;')
        && !str_contains($shop, 'window.shopProductsData = <?= json_encode(array_values($products)')
        && str_contains($shop, 'json_encode($categoriesDetails, $safeJsonFlags | JSON_UNESCAPED_UNICODE)')
        && str_contains($shop, 'json_encode($subcategoriesList, $safeJsonFlags | JSON_UNESCAPED_UNICODE)')
        && is_string($encodedAttack) && !str_contains($encodedAttack, '</script>') && str_contains($encodedAttack, '\\u003C');
});

run_test("Sec55.4s19: Product header share payload uses script-safe JSON flags", function() {
    $header = (string)file_get_contents(__DIR__ . '/../includes/singelproduthader.php');
    foreach (preg_split('/\\R/', $header) as $line) {
        if (str_contains($line, 'json_encode(') && !str_contains($line, '$shJsonFlags')) return false;
    }
    return str_contains($header, '$shJsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;')
        && str_contains($header, "json_encode((string)(\$product['name'] ?? ''), \$shJsonFlags)")
        && str_contains($header, 'json_encode($shImages, $shJsonFlags)')
        && str_contains($header, 'json_encode(implode(\', \', $shColors), $shJsonFlags)');
});

run_test("Sec55.4s20: Account dashboard location renders saved profile values as text", function() {
    $account = (string)file_get_contents(__DIR__ . '/../Shared/Auth/myaccount.php');
    $start = strpos($account, 'function renderAuthState(userRaw)');
    $end = strpos($account, "var role = (user.role || 'Retailer').toLowerCase();", $start === false ? 0 : $start);
    if ($start === false || $end === false) return false;
    $renderer = substr($account, $start, $end - $start);
    return str_contains($renderer, "document.createElementNS(locationSvgNs, 'svg')")
        && str_contains($renderer, 'locEl.replaceChildren(locationIcon, document.createTextNode(`${user.city}, ${user.state}, ${user.country || \'India\'}`))')
        && !str_contains($renderer, 'locEl.innerHTML')
        && !str_contains($renderer, "' + user.city + '");
});

run_test("Sec55.4t: Manual UPI payment verification blocks anonymous requests", function() {
    $res = invoke_endpoint('api/payments/upi_verify.php', null, [], ['order_number' => 'ORD-1', 'utr_reference' => '123456789012']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.4t1: Payment verification rejects non-POST methods", function() {
    $res = invoke_endpoint('api/payment/verify.php', null);
    return $res['status'] === 405 && ($res['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.4t2: Direct UPI UTR submission locks the order and rejects cancelled orders", function() {
    $csrf = 'test-direct-upi-submit-csrf';
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $fixture = static function (string $fulfillmentStatus) use ($csrf, $admin): array {
        $setup = [
            'CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, customer_id INTEGER, customer_phone TEXT, payment_status TEXT, payment_method TEXT, payment_gateway TEXT, gateway_payment_id TEXT, fulfillment_status TEXT, order_status TEXT, status TEXT)',
            'CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY, order_number TEXT, gateway TEXT, status TEXT, utr_reference TEXT, notes TEXT, updated_at TEXT)',
            "INSERT INTO orders VALUES (1, 'ORDER-UPI-SUBMIT', 0, '9876543210', 'pending', 'direct_upi', NULL, NULL, '{$fulfillmentStatus}', '{$fulfillmentStatus}', '{$fulfillmentStatus}')",
            "INSERT INTO payment_transactions VALUES (10, 'ORDER-UPI-SUBMIT', 'direct_upi', 'pending', NULL, '', datetime('now'))",
        ];
        return invoke_endpoint('api/payment/verify.php', $admin, [], [
            'gateway' => 'direct_upi', 'order_number' => 'ORDER-UPI-SUBMIT', 'utr_reference' => '123456789012', 'csrf_token' => $csrf,
        ], [], $setup, 'SELECT o.fulfillment_status, p.status AS transaction_status, p.utr_reference FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number', false, true);
    };
    $cancelled = $fixture('cancelled');
    $cancelledRow = $cancelled['inspect'][0] ?? [];
    $pending = $fixture('processing');
    $pendingRow = $pending['inspect'][0] ?? [];
    return $cancelled['status'] === 409
        && ($cancelledRow['fulfillment_status'] ?? '') === 'cancelled'
        && ($cancelledRow['transaction_status'] ?? '') === 'pending'
        && ($cancelledRow['utr_reference'] ?? null) === null
        && $pending['status'] === 200
        && ($pending['json']['success'] ?? false) === true
        && ($pendingRow['fulfillment_status'] ?? '') === 'processing'
        && ($pendingRow['transaction_status'] ?? '') === 'authorized'
        && ($pendingRow['utr_reference'] ?? '') === '123456789012';
});

run_test("Sec55.4u: Manual UPI payment verification requires CSRF for admins", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin']];
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], ['order_number' => 'ORD-1', 'utr_reference' => '123456789012']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.4u1: Manual UPI verification accepts CSRF from its decoded JSON body", function() {
    $source = (string)file_get_contents(__DIR__ . '/../api/payments/upi_verify.php');
    $decodePos = strpos($source, '$jsonData = is_string($rawInput) ? json_decode($rawInput, true) : null;');
    $mergePos = strpos($source, '$data = array_merge($_POST, $jsonData);');
    $csrfPos = strpos($source, 'dt_api_require_csrf($data[\'csrf_token\'] ?? null, $data);');
    $fieldPos = strpos($source, '$orderNumberValue = $data[\'order_number\'] ?? \'\';');
    return $decodePos !== false
        && $mergePos !== false
        && $csrfPos !== false
        && $fieldPos !== false
        && $decodePos < $mergePos
        && $mergePos < $csrfPos
        && $csrfPos < $fieldPos;
});

run_test("Sec55.4u1a: Manual UPI verification rejects malformed selected transaction IDs", function() {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], ['order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'transaction_id' => ['1'], 'csrf_token' => $csrf]);
    return $res['status'] === 400 && ($res['json']['success'] ?? true) === false;
});

$manualUpiSchemaSql = [
    'CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT UNIQUE, customer_id INTEGER, total_amount NUMERIC, payment_status TEXT, payment_method TEXT, payment_gateway TEXT, gateway_payment_id TEXT, fulfillment_status TEXT, order_status TEXT, status TEXT, notes TEXT, stock_decremented INTEGER DEFAULT 0, updated_at TEXT)',
    'CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NULL, order_number TEXT, customer_id INTEGER NULL, customer_name TEXT NULL, customer_phone TEXT NULL, gateway TEXT, payment_method TEXT, amount NUMERIC, currency TEXT, status TEXT, gateway_order_id TEXT NULL, gateway_payment_id TEXT NULL, gateway_signature TEXT NULL, utr_reference TEXT UNIQUE NULL, webhook_payload TEXT NULL, notes TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP, gateway_event_id TEXT NULL, failure_reason TEXT NULL)',
    'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, quantity INTEGER, variant_id INTEGER NULL)',
    'CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT, stock_qty INTEGER)',
    'CREATE TABLE product_variants (id INTEGER PRIMARY KEY, stock_qty INTEGER)',
    'CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT)',
    "INSERT INTO orders (id,order_number,customer_id,total_amount,payment_status,payment_method,payment_gateway,gateway_payment_id,fulfillment_status,order_status,status,notes,stock_decremented) VALUES (10,'ORD-UPI-1',2,100,'pending','direct_upi',NULL,NULL,'processing','processing','processing','',0)",
    'INSERT INTO order_items (id,order_id,product_id,quantity,variant_id) VALUES (1,10,20,2,NULL)',
    "INSERT INTO products (id,sku,stock_qty) VALUES (20,'UPI-SKU-20',10)",
];

run_test("Sec55.4u2: Manual UPI approval commits the durable actor audit with paid order and stock", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $queueSetup = array_merge($manualUpiSchemaSql, ["INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',100,'INR','pending','123456789012','Customer-submitted UTR')"]);
    $inspect = "SELECT o.payment_status, p.id AS transaction_id, p.status AS transaction_status, p.utr_reference, pr.stock_qty, a.action, a.user_id, a.user_name, a.actor_role, a.status AS audit_status FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 JOIN audit_logs a ON a.entity_id = CAST(p.id AS TEXT) WHERE o.order_number = 'ORD-UPI-1' ORDER BY a.id DESC LIMIT 1";
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], ['order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'transaction_id' => '50', 'csrf_token' => $csrf], [], $queueSetup, $inspect, false, true);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 200
        && ($res['json']['success'] ?? false) === true
        && ($row['payment_status'] ?? '') === 'paid'
        && (int)($row['transaction_id'] ?? 0) === 50
        && ($row['transaction_status'] ?? '') === 'captured'
        && ($row['utr_reference'] ?? '') === '123456789012'
        && (int)($row['stock_qty'] ?? -1) === 8
        && ($row['action'] ?? '') === 'manual_upi_payment_verified'
        && (int)($row['user_id'] ?? 0) === 1
        && ($row['user_name'] ?? '') === 'Test Owner'
        && ($row['actor_role'] ?? '') === 'super_admin'
        && ($row['audit_status'] ?? '') === 'success';
});

run_test("Sec55.4u2a: A stale pending-payment queue selection cannot approve another UPI transaction", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $queueSetup = array_merge($manualUpiSchemaSql, ["INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',100,'INR','pending','123456789012','Customer-submitted UTR')"]);
    $inspect = "SELECT o.payment_status, p.status AS transaction_status, pr.stock_qty FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], ['order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'transaction_id' => '51', 'csrf_token' => $csrf], [], $queueSetup, $inspect, false, true);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 409
        && ($res['json']['success'] ?? true) === false
        && ($row['payment_status'] ?? '') === 'pending'
        && ($row['transaction_status'] ?? '') === 'pending'
        && (int)($row['stock_qty'] ?? -1) === 10;
});

run_test("Sec55.4u2b: A paid order rejects a pending UPI transaction as an approval", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $setup = array_merge($manualUpiSchemaSql, [
        "UPDATE orders SET payment_status = 'paid' WHERE order_number = 'ORD-UPI-1'",
        "INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',100,'INR','pending','123456789012','Customer-submitted UTR')",
    ]);
    $inspect = "SELECT o.payment_status, p.status AS transaction_status, pr.stock_qty FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], ['order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'transaction_id' => '50', 'csrf_token' => $csrf], [], $setup, $inspect, false, true);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 409
        && ($res['json']['success'] ?? true) === false
        && ($row['payment_status'] ?? '') === 'paid'
        && ($row['transaction_status'] ?? '') === 'pending'
        && (int)($row['stock_qty'] ?? -1) === 10;
});

run_test("Sec55.4u2c: Matching captured UPI retries remain idempotent for paid orders", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $setup = array_merge($manualUpiSchemaSql, [
        "UPDATE orders SET payment_status = 'paid' WHERE order_number = 'ORD-UPI-1'",
        "INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',100,'INR','captured','123456789012','Manually verified UPI')",
    ]);
    $inspect = "SELECT o.payment_status, p.status AS transaction_status, pr.stock_qty FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], ['order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'transaction_id' => '50', 'csrf_token' => $csrf], [], $setup, $inspect, false, true);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 200
        && ($res['json']['success'] ?? false) === true
        && ($res['json']['already_paid'] ?? false) === true
        && (int)($res['json']['transaction_id'] ?? 0) === 50
        && ($row['payment_status'] ?? '') === 'paid'
        && ($row['transaction_status'] ?? '') === 'captured'
        && (int)($row['stock_qty'] ?? -1) === 10;
});

run_test("Sec55.4u3: UPI audit insert failure rolls back paid order and stock but retains captured evidence", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $auditSchema = 'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL, user_name TEXT DEFAULT \'system\', actor_role TEXT DEFAULT \'admin\', action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL, status TEXT NOT NULL DEFAULT \'success\', details TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)';
    $trigger = "CREATE TRIGGER reject_upi_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(FAIL, 'audit unavailable'); END";
    $setup = array_merge($manualUpiSchemaSql, [$auditSchema, $trigger]);
    $inspect = "SELECT o.payment_status, p.status AS transaction_status, p.utr_reference, pr.stock_qty, (SELECT COUNT(*) FROM audit_logs) AS audit_count FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], ['order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'csrf_token' => $csrf], [], $setup, $inspect, false, true);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 503
        && ($res['json']['success'] ?? true) === false
        && ($row['payment_status'] ?? '') === 'pending'
        && ($row['transaction_status'] ?? '') === 'captured'
        && ($row['utr_reference'] ?? '') === '123456789012'
        && (int)($row['stock_qty'] ?? -1) === 10
        && (int)($row['audit_count'] ?? -1) === 0;
});

run_test("Sec55.4u4: UPI inventory reconciliation failure retains evidence and persists a warning audit", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $trigger = "CREATE TRIGGER reject_upi_inventory BEFORE INSERT ON inventory_ledger BEGIN SELECT RAISE(FAIL, 'inventory ledger unavailable'); END";
    $setup = array_merge($manualUpiSchemaSql, [$trigger]);
    $inspect = "SELECT o.payment_status, p.status AS transaction_status, pr.stock_qty, a.action, a.user_id, a.status AS audit_status FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 JOIN audit_logs a ON a.entity_id = CAST(p.id AS TEXT) WHERE o.order_number = 'ORD-UPI-1' ORDER BY a.id DESC LIMIT 1";
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], ['order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'csrf_token' => $csrf], [], $setup, $inspect, false, true);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 503
        && ($res['json']['success'] ?? true) === false
        && ($row['payment_status'] ?? '') === 'pending'
        && ($row['transaction_status'] ?? '') === 'captured'
        && (int)($row['stock_qty'] ?? -1) === 10
        && ($row['action'] ?? '') === 'manual_upi_payment_reconciliation_required'
        && (int)($row['user_id'] ?? 0) === 1
        && ($row['audit_status'] ?? '') === 'warning';
});

run_test("Sec55.4u5: Matching captured Direct UPI evidence can retry order and inventory reconciliation", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $auditSchema = 'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL, user_name TEXT DEFAULT \'system\', actor_role TEXT DEFAULT \'admin\', action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL, status TEXT NOT NULL DEFAULT \'success\', details TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)';
    $setup = array_merge($manualUpiSchemaSql, [$auditSchema, "INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',100,'INR','captured','123456789012','Manually verified via admin UPI verification')"]);
    $inspect = "SELECT o.payment_status, o.payment_gateway, o.gateway_payment_id, p.status AS transaction_status, p.utr_reference, pr.stock_qty, (SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'ORD-UPI-1') AS transaction_count, (SELECT COUNT(*) FROM inventory_ledger WHERE reference_id = 'ORD-UPI-1') AS inventory_count, (SELECT COUNT(*) FROM audit_logs WHERE action = 'manual_upi_payment_verified') AS success_audit_count FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], [
        'order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'transaction_id' => '50', 'operation' => 'retry_reconciliation', 'csrf_token' => $csrf,
    ], [], $setup, $inspect, false, true);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 200 && ($res['json']['success'] ?? false) === true
        && (int)($res['json']['transaction_id'] ?? 0) === 50
        && ($row['payment_status'] ?? '') === 'paid'
        && ($row['payment_gateway'] ?? '') === 'direct_upi' && ($row['gateway_payment_id'] ?? '') === '123456789012'
        && ($row['transaction_status'] ?? '') === 'captured' && ($row['utr_reference'] ?? '') === '123456789012'
        && (int)($row['stock_qty'] ?? -1) === 8 && (int)($row['transaction_count'] ?? -1) === 1
        && (int)($row['inventory_count'] ?? -1) === 1 && (int)($row['success_audit_count'] ?? -1) === 1;
});

run_test("Sec55.4u6: Captured UPI retry is limited to the exact INR manual-verification transaction", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $auditSchema = 'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL, user_name TEXT DEFAULT \'system\', actor_role TEXT DEFAULT \'admin\', action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL, status TEXT NOT NULL DEFAULT \'success\', details TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)';
    $inspect = "SELECT o.payment_status, p.status AS transaction_status, pr.stock_qty FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    $cases = [
        ['approve-captured', 'INR', 'Manually verified via admin UPI verification', 'captured', 100, 'approve', '123456789012', '123456789012'],
        ['approve-wrong-currency', 'USD', 'Customer-submitted UTR', 'pending', 100, 'approve', '123456789012', '123456789012'],
        ['retry-pending', 'INR', 'Customer-submitted UTR', 'pending', 100, 'retry_reconciliation', '123456789012', '123456789012'],
        ['retry-wrong-utr', 'INR', 'Manually verified via admin UPI verification', 'captured', 100, 'retry_reconciliation', '123456789012', '123456789013'],
        ['retry-wrong-amount', 'INR', 'Manually verified via admin UPI verification', 'captured', 99, 'retry_reconciliation', '123456789012', '123456789012'],
        ['retry-wrong-currency', 'USD', 'Manually verified via admin UPI verification', 'captured', 100, 'retry_reconciliation', '123456789012', '123456789012'],
        ['retry-missing-provenance', 'INR', 'Imported captured row', 'captured', 100, 'retry_reconciliation', '123456789012', '123456789012'],
    ];
    foreach ($cases as [$caseName, $currency, $notes, $status, $amount, $operation, $savedUtr, $submittedUtr]) {
        $setup = array_merge($manualUpiSchemaSql, [$auditSchema, "INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',{$amount},'{$currency}','{$status}','{$savedUtr}','{$notes}')"]);
        $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], [
            'order_number' => 'ORD-UPI-1', 'utr_reference' => $submittedUtr, 'transaction_id' => '50', 'operation' => $operation, 'csrf_token' => $csrf,
        ], [], $setup, $inspect, false, true);
        $row = $res['inspect'][0] ?? [];
        if ($res['status'] !== 409 || ($res['json']['success'] ?? true) !== false
            || ($row['payment_status'] ?? '') !== 'pending' || ($row['transaction_status'] ?? '') !== $status
            || (int)($row['stock_qty'] ?? -1) !== 10) return false;
    }
    return true;
});

run_test("Sec55.4u7: Cancelled UPI orders preserve stock and explicitly require refund reconciliation", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $auditSchema = 'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL, user_name TEXT DEFAULT \'system\', actor_role TEXT DEFAULT \'admin\', action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL, status TEXT NOT NULL DEFAULT \'success\', details TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)';
    $inspect = "SELECT o.payment_status, o.fulfillment_status, o.order_status, o.status, o.stock_decremented, p.status AS transaction_status, pr.stock_qty, (SELECT COUNT(*) FROM inventory_ledger WHERE reference_id = 'ORD-UPI-1') AS inventory_count, (SELECT COUNT(*) FROM audit_logs WHERE action = 'manual_upi_payment_verified') AS audit_count FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    foreach (['fulfillment_status', 'order_status', 'status'] as $cancelledColumn) {
        $setup = array_merge($manualUpiSchemaSql, [$auditSchema, "UPDATE orders SET `{$cancelledColumn}` = 'cancelled' WHERE order_number = 'ORD-UPI-1'", "INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',100,'INR','captured','123456789012','Manually verified via admin UPI verification')"]);
        $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], [
            'order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'transaction_id' => '50', 'operation' => 'retry_reconciliation', 'csrf_token' => $csrf,
        ], [], $setup, $inspect, false, true);
        $row = $res['inspect'][0] ?? [];
        if ($res['status'] !== 200 || ($res['json']['success'] ?? false) !== true
            || ($res['json']['stock_adjusted'] ?? true) !== false
            || ($res['json']['reconciliation_required'] ?? false) !== true
            || !str_contains((string)($res['json']['message'] ?? ''), 'remains cancelled')
            || ($row['payment_status'] ?? '') !== 'paid'
            || ($row[$cancelledColumn] ?? '') !== 'cancelled'
            || ($row['transaction_status'] ?? '') !== 'captured'
            || (int)($row['stock_qty'] ?? -1) !== 10
            || (int)($row['stock_decremented'] ?? -1) !== 0
            || (int)($row['inventory_count'] ?? -1) !== 0
            || (int)($row['audit_count'] ?? -1) !== 1) return false;
    }
    return true;
});

run_test("Sec55.4u8: UPI evidence rejection cancels the unpaid order, releases stock, and commits an admin audit atomically", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $auditSchema = 'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL, user_name TEXT DEFAULT \'system\', actor_role TEXT DEFAULT \'admin\', action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL, status TEXT NOT NULL DEFAULT \'success\', details TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)';
    $inspection = "SELECT o.payment_status, o.fulfillment_status, o.order_status, o.stock_decremented, o.notes, p.status AS transaction_status, p.utr_reference, pr.stock_qty, (SELECT COUNT(*) FROM inventory_ledger WHERE reference_id = 'ORD-UPI-1' AND movement_type = 'order_cancellation') AS release_count, (SELECT COUNT(*) FROM audit_logs WHERE action = 'upi_payment_evidence_rejected_order_cancelled') AS success_audit_count, (SELECT COUNT(*) FROM audit_logs WHERE action = 'upi_payment_evidence_rejection_failed') AS warning_audit_count FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    $admin = ['csrf_token' => $csrf, 'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin']];
    $payload = ['transaction_id' => '50', 'order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'reason' => 'UTR not found in bank statement', 'csrf_token' => $csrf];
    $requestFixture = static function (array $extraSetup = []) use ($manualUpiSchemaSql, $auditSchema, $admin, $payload, $inspection): array {
        $setup = array_merge($manualUpiSchemaSql, [
            $auditSchema,
            "UPDATE orders SET stock_decremented = 1, notes = '[stock_reserved]' WHERE order_number = 'ORD-UPI-1'",
            'UPDATE products SET stock_qty = 8 WHERE id = 20',
            "INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',100,'INR','pending','123456789012','Customer-submitted UTR')",
        ], $extraSetup);
        return invoke_endpoint('api/payments/upi_reject.php', $admin, [], $payload, [], $setup, $inspection, false, true);
    };

    $unauthorized = invoke_endpoint('api/payments/upi_reject.php', null, [], $payload);
    $missingCsrf = invoke_endpoint('api/payments/upi_reject.php', $admin, [], array_diff_key($payload, ['csrf_token' => true]));
    $invalidReason = invoke_endpoint('api/payments/upi_reject.php', $admin, [], array_merge($payload, ['reason' => 'bad']));
    if ($unauthorized['status'] !== 401 || $missingCsrf['status'] !== 403 || $invalidReason['status'] !== 400) return false;

    $success = $requestFixture();
    $successRow = $success['inspect'][0] ?? [];
    if ($success['status'] !== 200 || ($success['json']['success'] ?? false) !== true
        || ($successRow['payment_status'] ?? '') !== 'pending'
        || ($successRow['fulfillment_status'] ?? '') !== 'cancelled'
        || ($successRow['order_status'] ?? '') !== 'cancelled'
        || ($successRow['transaction_status'] ?? '') !== 'failed'
        || ($successRow['utr_reference'] ?? '') !== '123456789012'
        || (int)($successRow['stock_qty'] ?? -1) !== 10
        || (int)($successRow['stock_decremented'] ?? -1) !== 0
        || !str_contains((string)($successRow['notes'] ?? ''), '[stock_released]')
        || (int)($successRow['release_count'] ?? 0) !== 1
        || (int)($successRow['success_audit_count'] ?? 0) !== 1) return false;

    $legacyUnpaid = $requestFixture(["UPDATE orders SET payment_status = 'unpaid' WHERE order_number = 'ORD-UPI-1'"]);
    $legacyUnpaidRow = $legacyUnpaid['inspect'][0] ?? [];
    if ($legacyUnpaid['status'] !== 200 || ($legacyUnpaid['json']['success'] ?? false) !== true
        || ($legacyUnpaidRow['payment_status'] ?? '') !== 'unpaid'
        || ($legacyUnpaidRow['fulfillment_status'] ?? '') !== 'cancelled'
        || ($legacyUnpaidRow['transaction_status'] ?? '') !== 'failed'
        || (int)($legacyUnpaidRow['stock_qty'] ?? -1) !== 10
        || (int)($legacyUnpaidRow['success_audit_count'] ?? 0) !== 1) return false;

    $stockFailure = $requestFixture(["CREATE TRIGGER reject_upi_rejection_release BEFORE INSERT ON inventory_ledger BEGIN SELECT RAISE(FAIL, 'inventory release ledger rejected'); END"]);
    $failureRow = $stockFailure['inspect'][0] ?? [];
    return $stockFailure['status'] === 503
        && ($stockFailure['json']['reconciliation_required'] ?? false) === true
        && ($failureRow['payment_status'] ?? '') === 'pending'
        && ($failureRow['fulfillment_status'] ?? '') === 'processing'
        && ($failureRow['transaction_status'] ?? '') === 'pending'
        && (int)($failureRow['stock_qty'] ?? -1) === 8
        && (int)($failureRow['stock_decremented'] ?? -1) === 1
        && (int)($failureRow['release_count'] ?? 0) === 0
        && (int)($failureRow['success_audit_count'] ?? 0) === 0
        && (int)($failureRow['warning_audit_count'] ?? 0) === 1;
});

run_test("Sec55.4u9: Legacy unpaid Direct UPI orders can be approved against their exact INR UTR", function() use ($manualUpiSchemaSql) {
    $csrf = 'test-manual-upi-csrf';
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => $csrf];
    $setup = array_merge($manualUpiSchemaSql, [
        "UPDATE orders SET payment_status = 'unpaid' WHERE order_number = 'ORD-UPI-1'",
        "INSERT INTO payment_transactions (id,order_number,gateway,payment_method,amount,currency,status,utr_reference,notes) VALUES (50,'ORD-UPI-1','direct_upi','upi',100,'INR','pending','123456789012','Customer-submitted UTR')",
    ]);
    $inspect = "SELECT o.payment_status, p.status AS transaction_status, pr.stock_qty, (SELECT COUNT(*) FROM inventory_ledger WHERE reference_id = 'ORD-UPI-1') AS inventory_count, (SELECT COUNT(*) FROM audit_logs WHERE action = 'manual_upi_payment_verified') AS audit_count FROM orders o JOIN payment_transactions p ON p.order_number = o.order_number JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-UPI-1'";
    $res = invoke_endpoint('api/payments/upi_verify.php', $session, [], [
        'order_number' => 'ORD-UPI-1', 'utr_reference' => '123456789012', 'transaction_id' => '50', 'csrf_token' => $csrf,
    ], [], $setup, $inspect, false, true);
    $row = $res['inspect'][0] ?? [];
    return $res['status'] === 200 && ($res['json']['success'] ?? false) === true
        && ($row['payment_status'] ?? '') === 'paid'
        && ($row['transaction_status'] ?? '') === 'captured'
        && (int)($row['stock_qty'] ?? -1) === 8
        && (int)($row['inventory_count'] ?? 0) === 1
        && (int)($row['audit_count'] ?? 0) === 1;
});

run_test("Sec55.4v: UPI status polling is owner-gated and cannot mark orders paid", function() {
    $source = file_get_contents(__DIR__ . '/../api/payments/upi_status.php');
    return str_contains($source, 'Auth::getCurrentUser()')
        && str_contains($source, 'dt_api_is_admin()')
        && str_contains($source, 'hasGuestSessionAccess')
        && !str_contains($source, "UPDATE orders SET payment_status = 'paid'");
});

run_test("Sec55.4w: Failed gateway attempts keep the reserved order retryable", function() {
    $razorpay = file_get_contents(__DIR__ . '/../api/payments/razorpay_webhook.php');
    $cashfree = file_get_contents(__DIR__ . '/../api/payments/cashfree_webhook.php');
    return !str_contains($razorpay, "UPDATE orders SET payment_status = 'failed'")
        && !str_contains($cashfree, "UPDATE orders SET payment_status = 'failed'");
});

run_test("Sec55.4w2: Legacy provider webhook URLs delegate to the canonical verified handlers", function() {
    $razorpay = (string)file_get_contents(__DIR__ . '/../api/payments/razorpay_webhook.php');
    $cashfree = (string)file_get_contents(__DIR__ . '/../api/payments/cashfree_webhook.php');
    return str_contains($razorpay, "require __DIR__ . '/../webhooks/razorpay.php';")
        && str_contains($cashfree, "require __DIR__ . '/../webhooks/cashfree.php';");
});

run_test("Sec55.4w1: Legacy payment write actions are retired instead of trusting caller-supplied amounts/signatures", function() {
    $source = file_get_contents(__DIR__ . '/../api/payments.php');
    $res = invoke_endpoint('api/payments.php', null, [], ['action' => 'verify_signature', 'order_number' => 'ORD-ANY', 'razorpay_order_id' => 'order_fake', 'razorpay_payment_id' => 'pay_fake', 'razorpay_signature' => 'fake']);
    return $res['status'] === 410
        && ($res['json']['verify_endpoint'] ?? '') === '/api/payment/verify.php'
        && !str_contains($source, "SET payment_status = 'paid'")
        && !str_contains($source, 'razorpay_signature');
});

run_test("Sec55.4x: All order mutations enforce CSRF and status values are whitelisted", function() {
    $api = file_get_contents(__DIR__ . '/../api/orders.php');
    $manager = file_get_contents(__DIR__ . '/../src/OrderManager.php');
    return substr_count($api, 'dt_api_require_csrf($data[\'csrf_token\'] ?? null, $data)') >= 6
        && str_contains($manager, 'if (!in_array($status, $allowedStatuses, true))');
});

run_test("Sec55.4x1: Wishlist writes require POST and strict CSRF even for fresh sessions", function() {
    $api = file_get_contents(__DIR__ . '/../api/wishlist.php');
    $getMutation = invoke_endpoint('api/wishlist.php', [], ['action' => 'clear']);
    return str_contains($api, "if (\$method !== 'POST')")
        && str_contains($api, 'dt_api_require_csrf($data[\'csrf_token\'] ?? null, $data)')
        && $getMutation['status'] === 405;
});

run_test("Sec55.4x1a: Wishlist API preserves storage and reports failed registered-customer writes", function() {
    $session = [
        'user' => ['id' => 5, 'name' => 'Wishlist Customer', 'type' => 'retail', 'status' => 'active'],
        'csrf_token' => 'wishlist-storage-csrf',
        'wishlist_items' => [1],
    ];
    $setup = [
        'CREATE TABLE wishlist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, product_id INTEGER NOT NULL, variant_id INTEGER NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
        'INSERT INTO wishlist_items (customer_id, product_id) VALUES (5, 1)',
        "CREATE TRIGGER reject_wishlist_clear BEFORE DELETE ON wishlist_items BEGIN SELECT RAISE(ABORT, 'clear rejected'); END",
    ];
    $response = invoke_endpoint(
        'api/wishlist.php',
        $session,
        [],
        ['action' => 'clear', 'customer_id' => '5', 'csrf_token' => 'wishlist-storage-csrf'],
        [],
        $setup,
        'SELECT COUNT(*) AS saved_count FROM wishlist_items WHERE customer_id = 5'
    );
    $api = (string)file_get_contents(__DIR__ . '/../api/wishlist.php');
    return $response['status'] === 503
        && ($response['json']['success'] ?? true) === false
        && ($response['json']['status'] ?? '') === 'failed'
        && (int)($response['inspect'][0]['saved_count'] ?? 0) === 1
        && str_contains($api, "if (in_array(\$action, \$writeActions, true) && (!is_array(\$result) || empty(\$result['success'])))")
        && str_contains($api, 'if ($cleared) $_SESSION[\'wishlist_items\'] = []');
});

run_test("Sec55.4x1b: Wishlist API reports failed registered-customer reads instead of an empty list", function() {
    $session = [
        'user' => ['id' => 5, 'name' => 'Wishlist Customer', 'type' => 'retail', 'status' => 'active'],
        'wishlist_items' => [],
    ];
    $response = invoke_endpoint(
        'api/wishlist.php',
        $session,
        ['action' => 'view', 'customer_id' => '5']
    );

    return $response['status'] === 503
        && ($response['json']['success'] ?? true) === false
        && ($response['json']['error'] ?? '') === 'wishlist_storage_unavailable'
        && ($response['json']['storage_status'] ?? '') === 'query_error'
        && !array_key_exists('items', $response['json'] ?? []);
});

run_test("Sec55.4x1c: Guest wishlist items are persisted before a customer account read", function() {
    $session = [
        'user' => ['id' => 5, 'name' => 'Wishlist Customer', 'type' => 'retail', 'status' => 'active'],
        'wishlist_items' => [1],
    ];
    $setup = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT, title TEXT, slug TEXT, category_id INTEGER DEFAULT 0, category_name TEXT DEFAULT '', mrp REAL DEFAULT 0, retail_price REAL DEFAULT 0, wholesale_price REAL DEFAULT 0, reseller_price REAL DEFAULT 0, stock_qty INTEGER DEFAULT 3, primary_image TEXT DEFAULT '', status TEXT DEFAULT 'in_stock', selling_type TEXT DEFAULT 'single_piece')",
        "INSERT INTO products (id, sku, title, slug, mrp, retail_price, stock_qty, status) VALUES (1, 'WISH-1', 'Wishlist Product', 'wishlist-product', 1000, 800, 3, 'in_stock')",
        'CREATE TABLE product_media (id INTEGER PRIMARY KEY, product_id INTEGER, image_url TEXT, is_primary INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0)',
        'CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, sku TEXT, color_name TEXT, size_name TEXT, stock_qty INTEGER DEFAULT 0, status TEXT DEFAULT \'active\')',
        'CREATE TABLE reviews (id INTEGER PRIMARY KEY, product_id INTEGER, status TEXT, rating INTEGER)',
        'CREATE TABLE wishlist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, product_id INTEGER NOT NULL, variant_id INTEGER NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $response = invoke_endpoint(
        'api/wishlist.php',
        $session,
        ['action' => 'view', 'customer_id' => '5'],
        [],
        [],
        $setup,
        'SELECT COUNT(*) AS saved_count FROM wishlist_items WHERE customer_id = 5'
    );

    return $response['status'] === 200
        && ($response['json']['success'] ?? false) === true
        && (int)($response['json']['count'] ?? 0) === 1
        && (int)($response['inspect'][0]['saved_count'] ?? 0) === 1
        && (int)($response['json']['items'][0]['id'] ?? 0) === 1;
});

run_test("Sec55.4x1d: Admin wishlist views never import the administrator session into a customer account", function() {
    $adminSession = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'wishlist_items' => [1],
    ];
    $setup = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT, title TEXT, slug TEXT, category_id INTEGER DEFAULT 0, category_name TEXT DEFAULT '', mrp REAL DEFAULT 0, retail_price REAL DEFAULT 0, wholesale_price REAL DEFAULT 0, reseller_price REAL DEFAULT 0, stock_qty INTEGER DEFAULT 3, primary_image TEXT DEFAULT '', status TEXT DEFAULT 'in_stock', selling_type TEXT DEFAULT 'single_piece')",
        "INSERT INTO products (id, sku, title, slug, mrp, retail_price, stock_qty, status) VALUES (1, 'WISH-1', 'Wishlist Product', 'wishlist-product', 1000, 800, 3, 'in_stock')",
        'CREATE TABLE product_media (id INTEGER PRIMARY KEY, product_id INTEGER, image_url TEXT, is_primary INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0)',
        'CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, sku TEXT, color_name TEXT, size_name TEXT, stock_qty INTEGER DEFAULT 0, status TEXT DEFAULT \'active\')',
        'CREATE TABLE reviews (id INTEGER PRIMARY KEY, product_id INTEGER, status TEXT, rating INTEGER)',
        'CREATE TABLE wishlist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, product_id INTEGER NOT NULL, variant_id INTEGER NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
    ];
    $response = invoke_endpoint(
        'api/wishlist.php',
        $adminSession,
        ['action' => 'view', 'customer_id' => '5'],
        [],
        [],
        $setup,
        'SELECT COUNT(*) AS saved_count FROM wishlist_items WHERE customer_id = 5'
    );

    return $response['status'] === 200
        && ($response['json']['success'] ?? false) === true
        && (int)($response['json']['count'] ?? -1) === 0
        && (int)($response['inspect'][0]['saved_count'] ?? -1) === 0;
});

run_test("Sec55.4x1f: Admin customer wishlist access honors view and edit permissions", function() {
    $support = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 5, 'role' => 'support_staff'],
        'csrf_token' => 'wishlist-admin-csrf',
    ];
    $setup = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT, title TEXT, slug TEXT, category_id INTEGER DEFAULT 0, category_name TEXT DEFAULT '', mrp REAL DEFAULT 0, retail_price REAL DEFAULT 0, wholesale_price REAL DEFAULT 0, reseller_price REAL DEFAULT 0, stock_qty INTEGER DEFAULT 3, primary_image TEXT DEFAULT '', status TEXT DEFAULT 'in_stock', selling_type TEXT DEFAULT 'single_piece')",
        "INSERT INTO products (id, sku, title, slug, mrp, retail_price, stock_qty, status) VALUES (1, 'WISH-RBAC-1', 'Wishlist RBAC Product', 'wishlist-rbac-product', 1000, 800, 3, 'in_stock')",
        'CREATE TABLE product_media (id INTEGER PRIMARY KEY, product_id INTEGER, image_url TEXT, is_primary INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0)',
        'CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, sku TEXT, color_name TEXT, size_name TEXT, stock_qty INTEGER DEFAULT 0, status TEXT DEFAULT \'active\')',
        'CREATE TABLE reviews (id INTEGER PRIMARY KEY, product_id INTEGER, status TEXT, rating INTEGER)',
        'CREATE TABLE wishlist_items (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, product_id INTEGER NOT NULL, variant_id INTEGER NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
        'INSERT INTO wishlist_items (customer_id, product_id) VALUES (5, 1)',
    ];
    $view = invoke_endpoint('api/wishlist.php', $support, ['action' => 'view', 'customer_id' => '5'], [], [], $setup);
    $edit = invoke_endpoint('api/wishlist.php', $support, [], [
        'action' => 'clear', 'customer_id' => '5', 'csrf_token' => 'wishlist-admin-csrf',
    ], ['REQUEST_METHOD' => 'POST'], $setup, 'SELECT COUNT(*) AS saved_count FROM wishlist_items WHERE customer_id = 5');

    return $view['status'] === 200
        && ($view['json']['success'] ?? false) === true
        && (int)($view['json']['count'] ?? 0) === 1
        && $edit['status'] === 403
        && ($edit['json']['error'] ?? '') === 'forbidden'
        && (int)($edit['inspect'][0]['saved_count'] ?? -1) === 1;
});

run_test("Sec55.4x1e: Wishlist writes reject stale-page account ownership", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/wishlist.php');
    $session = ['user' => ['id' => 2, 'name' => 'Retail Test', 'type' => 'retail'], 'csrf_token' => 'test-csrf'];
    $response = invoke_endpoint(
        'api/wishlist.php',
        $session,
        [],
        ['action' => 'clear', 'csrf_token' => 'test-csrf'],
        ['HTTP_X_DT_ACCOUNT_OWNER' => 'account:99']
    );
    return $response['status'] === 409
        && ($response['json']['error'] ?? '') === 'wishlist_owner_changed'
        && str_contains($api, '!hash_equals($actualWishlistOwner, $expectedWishlistOwner)');
});

run_test("Sec55.4x2: Cart writes require POST and strict CSRF even for fresh sessions", function() {
    $api = file_get_contents(__DIR__ . '/../api/cart.php');
    $getMutation = invoke_endpoint('api/cart.php', [], ['action' => 'clear']);
    $postWithoutToken = invoke_endpoint('api/cart.php', [], [], ['action' => 'clear']);
    return str_contains($api, "if (\$method !== 'POST')")
        && str_contains($api, 'dt_api_require_csrf($data[\'csrf_token\'] ?? null, $data)')
        && $getMutation['status'] === 405
        && $postWithoutToken['status'] === 403;
});

run_test("Sec55.4x2c: Cart API confirms the session owner and rejects stale-page writes", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/cart.php');
    $guestView = invoke_endpoint('api/cart.php', null, ['action' => 'view']);
    $customerSession = ['user' => ['id' => 2, 'name' => 'Retail Test', 'type' => 'retail'], 'csrf_token' => 'test-csrf'];
    $customerView = invoke_endpoint('api/cart.php', $customerSession, ['action' => 'view']);
    $staleWrite = invoke_endpoint(
        'api/cart.php',
        $customerSession,
        [],
        ['action' => 'sync', 'items' => [], 'csrf_token' => 'test-csrf'],
        ['HTTP_X_DT_CART_OWNER' => 'account:customer:99']
    );
    return ($guestView['json']['success'] ?? false) === true
        && ($guestView['json']['cart_owner'] ?? '') === 'guest'
        && ($customerView['json']['success'] ?? false) === true
        && ($customerView['json']['cart_owner'] ?? '') === 'account:customer:2'
        && $staleWrite['status'] === 409
        && ($staleWrite['json']['error'] ?? '') === 'cart_owner_changed'
        && str_contains($api, '!hash_equals($cartOwner, $expectedCartOwner)');
});

run_test("Sec55.4x2d: Cart trade pricing requires verified live KYC and recognizes approved retailer promotion", function() {
    $setupSql = [
        "INSERT INTO customers (id,name,phone,type,requested_trade_type,status,kyc_status,lifetime_spend,password_hash) VALUES (6,'Pending Retailer','919100000006','retailer','retailer','active','pending',0,'api-test-password-6'), (7,'Approved Retailer','919100000007','retailer',NULL,'active','verified',0,'api-test-password-7')"
    ];
    $pendingSession = ['user' => ['id' => 6, 'name' => 'Pending Retailer', 'type' => 'retail']];
    $approvedSession = ['user' => ['id' => 7, 'name' => 'Approved Retailer', 'type' => 'retail']];
    $pending = invoke_endpoint('api/cart.php', $pendingSession, ['action' => 'view'], [], [], $setupSql);
    $approved = invoke_endpoint('api/cart.php', $approvedSession, ['action' => 'view'], [], [], $setupSql);
    $api = (string)file_get_contents(__DIR__ . '/../api/cart.php');
    return $pending['status'] === 200
        && ($pending['json']['user_type'] ?? '') === 'customer'
        && ($pending['json']['cart_owner'] ?? '') === 'account:customer:6'
        && $approved['status'] === 200
        && ($approved['json']['user_type'] ?? '') === 'retailer'
        && ($approved['json']['cart_owner'] ?? '') === 'account:retailer:7'
        && str_contains($api, 'dt_api_resolve_customer_role($currentUser)')
        && !str_contains($api, 'SELECT type, status FROM customers WHERE id = ? LIMIT 1');
});

run_test("Sec55.4x2a: Cart API rejects malformed selectors and item lists before mutation", function() {
    $badAction = invoke_endpoint('api/cart.php', null, [], ['action' => ['clear']]);
    $badItem = invoke_endpoint('api/cart.php', null, [], ['action' => 'add', 'item' => ['product_id' => ['1']]]);
    $badItems = invoke_endpoint('api/cart.php', null, [], ['action' => 'sync', 'items' => 'not-a-list']);
    $badQuantity = invoke_endpoint('api/cart.php', null, [], ['action' => 'save', 'items' => [['product_id' => '1', 'qty' => '1000001']]]);
    return $badAction['status'] === 400
        && ($badAction['json']['error'] ?? '') === 'invalid_action'
        && $badItem['status'] === 400
        && ($badItem['json']['error'] ?? '') === 'invalid_cart_item'
        && $badItems['status'] === 400
        && ($badItems['json']['error'] ?? '') === 'invalid_cart'
        && $badQuantity['status'] === 400;
});

run_test("Sec55.4x2b: Cart API exposes failed persistence and preserves the previous saved cart", function() {
    $setupSql = [
        "CREATE TABLE cart_items (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NULL, session_id TEXT NOT NULL, product_id INTEGER NOT NULL, variant_id INTEGER NULL, color TEXT NULL, size TEXT NULL, lot_type TEXT NOT NULL DEFAULT 'single', quantity INTEGER NOT NULL DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TRIGGER reject_cart_delete BEFORE DELETE ON cart_items WHEN OLD.customer_id IS NULL OR OLD.customer_id = 0 BEGIN SELECT RAISE(FAIL, 'cart write unavailable'); END"
    ];
    $response = invoke_endpoint('api/cart.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'sync', 'items' => [['product_id' => 202, 'qty' => 1]], 'csrf_token' => 'test-csrf'
    ], [], $setupSql,
        'SELECT customer_id, product_id, quantity FROM cart_items ORDER BY id', false, true);
    $rows = $response['inspect'] ?? [];
    $syncPreserved = $response['status'] === 503
        && ($response['json']['error'] ?? '') === 'cart_storage_unavailable'
        && count($rows) === 1
        && $rows[0]['customer_id'] === null
        && (int)($rows[0]['product_id'] ?? 0) === 101
        && (int)($rows[0]['quantity'] ?? 0) === 2;
    $mergeSetupSql = [
        "CREATE TABLE cart_items (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NULL, session_id TEXT NOT NULL, product_id INTEGER NOT NULL, variant_id INTEGER NULL, color TEXT NULL, size TEXT NULL, lot_type TEXT NOT NULL DEFAULT 'single', quantity INTEGER NOT NULL DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TRIGGER reject_customer_cart_insert BEFORE INSERT ON cart_items WHEN NEW.customer_id IS NOT NULL AND NEW.customer_id > 0 BEGIN SELECT RAISE(FAIL, 'customer cart write unavailable'); END"
    ];
    $merge = invoke_endpoint('api/cart.php', [
        'csrf_token' => 'test-csrf', 'user' => ['id' => 2, 'name' => 'Retail Test', 'type' => 'retail']
    ], [], [
        'action' => 'merge', 'items' => [['product_id' => 202, 'qty' => 1]], 'csrf_token' => 'test-csrf'
    ], [], $mergeSetupSql,
        'SELECT customer_id, product_id, quantity FROM cart_items ORDER BY id', false, true);
    $mergeRows = $merge['inspect'] ?? [];
    $insertFailurePreserved = $merge['status'] === 503
        && ($merge['json']['error'] ?? '') === 'cart_storage_unavailable'
        && count($mergeRows) === 1
        && $mergeRows[0]['customer_id'] === null
        && (int)($mergeRows[0]['product_id'] ?? 0) === 101;
    $cleanupSetupSql = [
        "CREATE TABLE cart_items (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NULL, session_id TEXT NOT NULL, product_id INTEGER NOT NULL, variant_id INTEGER NULL, color TEXT NULL, size TEXT NULL, lot_type TEXT NOT NULL DEFAULT 'single', quantity INTEGER NOT NULL DEFAULT 1, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TRIGGER reject_guest_cart_cleanup BEFORE DELETE ON cart_items WHEN OLD.customer_id IS NULL OR OLD.customer_id = 0 BEGIN SELECT RAISE(FAIL, 'guest cart cleanup unavailable'); END"
    ];
    $cleanupFailure = invoke_endpoint('api/cart.php', [
        'csrf_token' => 'test-csrf', 'user' => ['id' => 2, 'name' => 'Retail Test', 'type' => 'retail']
    ], [], [
        'action' => 'merge', 'items' => [['product_id' => 202, 'qty' => 1]], 'csrf_token' => 'test-csrf'
    ], [], $cleanupSetupSql,
        'SELECT customer_id, product_id, quantity FROM cart_items ORDER BY id', false, true);
    $cleanupRows = $cleanupFailure['inspect'] ?? [];
    return $syncPreserved
        && $insertFailurePreserved
        && $cleanupFailure['status'] === 503
        && ($cleanupFailure['json']['error'] ?? '') === 'cart_storage_unavailable'
        && count($cleanupRows) === 1
        && $cleanupRows[0]['customer_id'] === null
        && (int)($cleanupRows[0]['product_id'] ?? 0) === 101;
});

run_test("Sec55.4x3: Auth mutations require POST and strict CSRF", function() {
    $api = file_get_contents(__DIR__ . '/../api/auth.php');
    $getLogout = invoke_endpoint('api/auth.php', [], ['action' => 'logout']);
    $loginWithoutToken = invoke_endpoint('api/auth.php', [], [], ['action' => 'login', 'phone' => '0000000000', 'password' => 'invalid']);
    $logoutWithoutToken = invoke_endpoint('api/auth.php', [], [], ['action' => 'logout']);
    return str_contains($api, 'dt_api_require_csrf($data[\'csrf_token\'] ?? null, $data)')
        && $getLogout['status'] === 405
        && $loginWithoutToken['status'] === 403
        && $logoutWithoutToken['status'] === 403;
});

run_test("Sec55.4x4: Legacy auth endpoint enforces POST and CSRF", function() {
    $api = file_get_contents(__DIR__ . '/../api/auth/index.php');
    $getLogout = invoke_endpoint('api/auth/index.php', [], ['action' => 'logout']);
    $loginWithoutToken = invoke_endpoint('api/auth/index.php', [], [], ['action' => 'login', 'phone' => '0000000000', 'password' => 'invalid']);
    return str_contains($api, 'dt_api_require_csrf($data[\'csrf_token\'] ?? null, $data)')
        && str_contains($api, 'cors_json();')
        && $getLogout['status'] === 405
        && $loginWithoutToken['status'] === 403;
});

run_test("Sec55.4x4b1: Auth aliases resolve JSON actions and reject conflicting selectors", function() {
    $jsonOnly = dt_auth_resolve_action([], [], ['action' => ' login ']);
    $conflicting = dt_auth_resolve_action(['action' => 'logout'], [], ['action' => 'login']);
    $malformed = dt_auth_resolve_action([], ['action' => ['login']], []);
    $rootConflict = invoke_endpoint('api/auth.php', null, ['action' => 'logout'], ['action' => 'login']);
    $nestedConflict = invoke_endpoint('api/auth/index.php', null, ['action' => 'logout'], ['action' => 'login']);
    return $jsonOnly === ['action' => 'login', 'error' => null]
        && ($conflicting['error'] ?? '') === 'conflicting_action'
        && ($malformed['error'] ?? '') === 'invalid_action'
        && $rootConflict['status'] === 400
        && ($rootConflict['json']['error'] ?? '') === 'conflicting_action'
        && $nestedConflict['status'] === 400
        && ($nestedConflict['json']['error'] ?? '') === 'conflicting_action';
});

run_test("Sec55.4x4b2: Auth aliases expose session reads and reject unknown actions", function() {
    $me = invoke_endpoint('api/auth.php', null, ['action' => 'me']);
    $session = invoke_endpoint('api/auth/index.php', null);
    $unknown = invoke_endpoint('api/auth/index.php', null, ['action' => 'profile']);
    return $me['status'] === 401
        && ($me['json']['error'] ?? '') === 'unauthenticated'
        && $session['status'] === 200
        && ($session['json']['authenticated'] ?? true) === false
        && $unknown['status'] === 400
        && ($unknown['json']['error'] ?? '') === 'invalid_action';
});

run_test("Sec55.4x4b3: Primary and legacy auth session routes both revoke unverified trade sessions", function() {
    $staleTradeSession = ['user' => ['id' => 1, 'name' => 'Stale Trade User', 'type' => 'retail']];
    $setup = [
        'ALTER TABLE customers ADD COLUMN email TEXT',
        'ALTER TABLE customers ADD COLUMN tier TEXT',
        'ALTER TABLE customers ADD COLUMN city TEXT',
        'ALTER TABLE customers ADD COLUMN state TEXT',
        'ALTER TABLE customers ADD COLUMN credit_limit NUMERIC'
    ];
    foreach (['wholesale', 'retailer', 'reseller'] as $tradeRole) {
        $roleSetup = array_merge($setup, ["UPDATE customers SET type = '{$tradeRole}', status = 'active', kyc_status = 'pending' WHERE id = 1"]);
        foreach (['api/auth.php', 'api/auth/index.php'] as $route) {
            $response = invoke_endpoint($route, $staleTradeSession, ['action' => 'session'], [], [], $roleSetup);
            if ($response['status'] !== 200
                || ($response['json']['authenticated'] ?? true) !== false
                || ($response['json']['user'] ?? null) !== null) {
                return false;
            }
        }
    }
    $verifiedSetup = array_merge($setup, ["UPDATE customers SET type = 'wholesale', status = 'active', kyc_status = 'verified' WHERE id = 1"]);
    $verified = invoke_endpoint('api/auth.php', $staleTradeSession, ['action' => 'session'], [], [], $verifiedSetup);
    return $verified['status'] === 200
        && ($verified['json']['authenticated'] ?? false) === true
        && ($verified['json']['user']['type'] ?? '') === 'wholesale'
        && ($verified['json']['user']['kyc_status'] ?? '') === 'verified';
});

run_test("Sec55.4x4c: Legacy auth route rejects malformed actions and token fields", function() {
    $badAction = invoke_endpoint('api/auth/index.php', null, ['action' => ['reset_password']]);
    $badToken = invoke_endpoint('api/auth/index.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'reset_password', 'token' => ['bad'], 'new_password' => 'new-password', 'csrf_token' => 'test-csrf'
    ]);
    return $badAction['status'] === 400
        && ($badAction['json']['error'] ?? '') === 'invalid_action'
        && $badToken['status'] === 400
        && ($badToken['json']['error'] ?? '') === 'invalid_field';
});

run_test("Sec55.4x4a: Legacy auth route dispatches invalid credentials and registration safely", function() {
    $session = ['csrf_token' => 'test-csrf'];
    $server = ['REMOTE_ADDR' => '198.51.100.' . random_int(1, 254)];
    $login = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'login', 'identity' => '', 'password' => '', 'csrf_token' => 'test-csrf'
    ], $server);
    $adminLogin = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'admin_login', 'email' => '', 'password' => '', 'csrf_token' => 'test-csrf'
    ], $server);
    $register = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'register', 'name' => '', 'phone' => '', 'password' => '', 'csrf_token' => 'test-csrf'
    ], $server);
    return $login['status'] === 401 && ($login['json']['success'] ?? true) === false
        && $adminLogin['status'] === 401 && ($adminLogin['json']['success'] ?? true) === false
        && $register['status'] === 400 && ($register['json']['success'] ?? true) === false;
});

run_test("Sec55.4x4h: Legacy auth alias merges persisted guest carts after successful login and registration", function() {
    $password = 'CartMergePass@123';
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);
    $quote = static fn(string $value): string => "'" . str_replace("'", "''", $value) . "'";
    $setupSql = [
        'ALTER TABLE customers ADD COLUMN email TEXT',
        'ALTER TABLE customers ADD COLUMN business_name TEXT',
        'ALTER TABLE customers ADD COLUMN city TEXT',
        'ALTER TABLE customers ADD COLUMN state TEXT',
        'ALTER TABLE customers ADD COLUMN tier TEXT',
        'ALTER TABLE customers ADD COLUMN credit_limit NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN outstanding_balance NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN gstin TEXT',
        'ALTER TABLE customers ADD COLUMN pan TEXT',
        'ALTER TABLE customers ADD COLUMN created_at TEXT',
        'ALTER TABLE customers ADD COLUMN last_login TEXT',
        "INSERT INTO customers (id, name, phone, type, status, kyc_status, email, password_hash, city, state, tier, credit_limit, outstanding_balance) VALUES (20, 'Cart Merge Customer', '919100000020', 'retail', 'active', 'unverified', 'cart-merge@example.test', " . $quote($passwordHash) . ", 'Surat', 'Gujarat', 'Standard', 0, 0)"
    ];
    $login = invoke_endpoint('api/auth/index.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'login', 'identity' => '919100000020', 'password' => $password, 'csrf_token' => 'test-csrf'
    ], ['REMOTE_ADDR' => '198.51.100.' . random_int(1, 254)], $setupSql,
        'SELECT customer_id, session_id, product_id, quantity FROM cart_items ORDER BY id', false, true);
    $register = invoke_endpoint('api/auth/index.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'register', 'name' => 'New Cart Customer', 'phone' => '919100000021',
        'email' => 'new-cart@example.test', 'password' => $password, 'type' => 'retail',
        'city' => 'Surat', 'state' => 'Gujarat', 'csrf_token' => 'test-csrf'
    ], ['REMOTE_ADDR' => '203.0.113.' . random_int(1, 254)], $setupSql,
        'SELECT customer_id, session_id, product_id, quantity FROM cart_items ORDER BY id', false, true);
    $hasMergedCart = static function (array $response): bool {
        $rows = $response['inspect'] ?? [];
        $customerId = (int)($response['json']['user']['id'] ?? 0);
        return $customerId > 0 && count($rows) === 1
            && (int)($rows[0]['customer_id'] ?? 0) === $customerId
            && (int)($rows[0]['product_id'] ?? 0) === 101
            && (int)($rows[0]['quantity'] ?? 0) === 2;
    };
    $legacyRoute = (string)file_get_contents(__DIR__ . '/../api/auth/index.php');
    $registrationMerges = preg_match('/case \'register\':(?:(?!case ).)*CartManager::mergeGuestCartToCustomer/s', $legacyRoute) === 1;
    $ok = $login['status'] === 200
        && ($login['json']['success'] ?? false) === true
        && $hasMergedCart($login)
        && $register['status'] === 200
        && ($register['json']['success'] ?? false) === true
        && $hasMergedCart($register)
        && $registrationMerges;
    return $ok;
});

run_test("Sec55.4x4b: Legacy auth route protects profile changes and validates password reset", function() {
    $session = ['csrf_token' => 'test-csrf'];
    $server = ['REMOTE_ADDR' => '198.51.100.' . random_int(1, 254)];
    $profile = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'update_profile', 'name' => 'Unauthorized Update', 'csrf_token' => 'test-csrf'
    ], $server);
    $password = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'change_password', 'current_password' => 'x', 'new_password' => 'new-password', 'csrf_token' => 'test-csrf'
    ], $server);
    $forgot = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'forgot_password', 'identity' => '', 'csrf_token' => 'test-csrf'
    ], $server);
    $reset = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'reset_password', 'token' => '', 'new_password' => '', 'csrf_token' => 'test-csrf'
    ], $server);
    return $profile['status'] === 401 && $password['status'] === 401
        && ($forgot['json']['success'] ?? true) === false
        && $reset['status'] === 400 && ($reset['json']['success'] ?? true) === false;
});

run_test("Sec55.4x4c: Customer profile updates cannot set administrator GST verification", function() {
    $session = [
        'csrf_token' => 'test-csrf',
        'user' => ['id' => 2, 'name' => 'Retail Test', 'type' => 'retail']
    ];
    $setup = [
        "ALTER TABLE customers ADD COLUMN email TEXT DEFAULT ''",
        'ALTER TABLE customers ADD COLUMN city TEXT',
        'ALTER TABLE customers ADD COLUMN state TEXT',
        'ALTER TABLE customers ADD COLUMN gstin TEXT',
        'ALTER TABLE customers ADD COLUMN pan TEXT',
        'ALTER TABLE customers ADD COLUMN gst_verified INTEGER NOT NULL DEFAULT 0'
    ];
    $rejected = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'update_profile', 'name' => 'Forged GST Verification',
        'gst_verified' => true, 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT name, gst_verified FROM customers WHERE id = 2');
    $saved = $rejected['inspect'][0] ?? [];
    return $rejected['status'] === 400
        && ($rejected['json']['error'] ?? '') === 'admin_verification_required'
        && ($saved['name'] ?? '') === 'Retail Test'
        && (int)($saved['gst_verified'] ?? -1) === 0;
});

run_test("Sec55.4x4d: Authenticated customers can still save allowlisted profile fields", function() {
    $session = [
        'csrf_token' => 'test-csrf',
        'user' => ['id' => 2, 'name' => 'Retail Test', 'type' => 'retail']
    ];
    $setup = [
        "ALTER TABLE customers ADD COLUMN email TEXT DEFAULT ''",
        'ALTER TABLE customers ADD COLUMN city TEXT',
        'ALTER TABLE customers ADD COLUMN state TEXT',
        'ALTER TABLE customers ADD COLUMN gstin TEXT',
        'ALTER TABLE customers ADD COLUMN pan TEXT',
        'ALTER TABLE customers ADD COLUMN gst_verified INTEGER NOT NULL DEFAULT 0'
    ];
    $updated = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'update_profile', 'name' => 'Updated Retail Name', 'city' => 'Surat', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT name, city, gst_verified FROM customers WHERE id = 2');
    $saved = $updated['inspect'][0] ?? [];
    return $updated['status'] === 200
        && ($updated['json']['success'] ?? false) === true
        && ($saved['name'] ?? '') === 'Updated Retail Name'
        && ($saved['city'] ?? '') === 'Surat'
        && (int)($saved['gst_verified'] ?? -1) === 0;
});

// Windows cannot attest to mode 0700 for a custom counter directory.
// Use unique documentation addresses and remove only this run's keys.
function authFixtureAddress(string $action, string $identity = ''): string {
    $ip = '2001:db8::' . bin2hex(random_bytes(2)) . ':' . bin2hex(random_bytes(2));
    if (PHP_OS_FAMILY === 'Windows') {
        register_shutdown_function(static function () use ($ip, $action, $identity): void {
            require_once __DIR__ . '/../src/RateLimiter.php';
            RateLimiter::clear($action, $ip);
            if ($identity !== '') RateLimiter::clear($action, $ip . ':' . $identity);
        });
    }
    return $ip;
}

run_test("Sec55.4x4f: Password recovery is generic, disabled safely, and reset actions are protected", function() {
    $previousRateLimitDirectory = getenv('DT_RATE_LIMIT_DIR');
    $rateLimitDirectory = rtrim((string)(getenv('TMPDIR') ?: sys_get_temp_dir()), '/\\') . DIRECTORY_SEPARATOR . 'dt_admin_recovery_test_' . bin2hex(random_bytes(6));
    if (!mkdir($rateLimitDirectory, 0700)) return false;
    putenv(PHP_OS_FAMILY === 'Windows' ? 'DT_RATE_LIMIT_DIR' : 'DT_RATE_LIMIT_DIR=' . $rateLimitDirectory);
    $primaryIp = authFixtureAddress('forgot_password');
    $legacyIp = authFixtureAddress('forgot_password');
    $adminPrimaryIp = authFixtureAddress('admin_forgot_password');
    $adminLegacyIp = authFixtureAddress('admin_forgot_password');
    $primary = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'forgot_password', 'identity' => 'known-customer@example.test', 'csrf_token' => 'test-csrf'
    ], ['REMOTE_ADDR' => $primaryIp]);
    $legacy = invoke_endpoint('api/auth/index.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'forgot_password', 'identity' => 'not-registered@example.test', 'csrf_token' => 'test-csrf'
    ], ['REMOTE_ADDR' => $legacyIp]);
    $adminPrimary = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'admin_forgot_password', 'email' => 'known-admin@example.test', 'csrf_token' => 'test-csrf'
    ], ['REMOTE_ADDR' => $adminPrimaryIp]);
    $adminLegacy = invoke_endpoint('api/auth/index.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'admin_forgot_password', 'email' => 'missing-admin@example.test', 'csrf_token' => 'test-csrf'
    ], ['REMOTE_ADDR' => $adminLegacyIp]);
    $adminForgotGet = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], ['action' => 'admin_forgot_password']);
    $adminResetMissing = invoke_endpoint('api/auth/index.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'admin_reset_password', 'token' => '', 'new_password' => '', 'csrf_token' => 'test-csrf'
    ], ['REMOTE_ADDR' => '198.51.100.' . random_int(1, 254)]);
    $adminResetArrayToken = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'admin_reset_password', 'token' => ['bad'], 'new_password' => 'NewAdminPass@123', 'csrf_token' => 'test-csrf'
    ]);
    $resetMissingFields = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'reset_password', 'token' => '', 'new_password' => '', 'csrf_token' => 'test-csrf'
    ], ['REMOTE_ADDR' => '198.51.100.240']);
    $resetGet = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], ['action' => 'reset_password']);
    $resetArrayToken = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'reset_password', 'token' => ['malformed'], 'new_password' => 'NewPass@123', 'csrf_token' => 'test-csrf'
    ]);
    if ($previousRateLimitDirectory === false) putenv('DT_RATE_LIMIT_DIR');
    else putenv('DT_RATE_LIMIT_DIR=' . $previousRateLimitDirectory);
    foreach (glob($rateLimitDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
        if (is_file($file)) @unlink($file);
    }
    @rmdir($rateLimitDirectory);
    $authSource = (string)file_get_contents(__DIR__ . '/../src/Auth.php');
    return $primary['status'] === 503 && $legacy['status'] === 503
        && ($primary['json']['error'] ?? '') === 'password_reset_delivery_unavailable'
        && ($legacy['json']['error'] ?? '') === 'password_reset_delivery_unavailable'
        && ($primary['json']['message'] ?? '') === ($legacy['json']['message'] ?? null)
        && $adminPrimary['status'] === 503 && $adminLegacy['status'] === 503
        && ($adminPrimary['json']['error'] ?? '') === 'admin_password_reset_delivery_unavailable'
        && ($adminLegacy['json']['error'] ?? '') === 'admin_password_reset_delivery_unavailable'
        && ($adminPrimary['json']['message'] ?? '') === ($adminLegacy['json']['message'] ?? null)
        && $adminForgotGet['status'] === 405
        && ($adminForgotGet['json']['error'] ?? '') === 'method_not_allowed'
        && $adminResetMissing['status'] === 400
        && ($adminResetMissing['json']['error'] ?? '') === 'reset_fields_required'
        && $adminResetArrayToken['status'] === 400
        && ($adminResetArrayToken['json']['error'] ?? '') === 'invalid_field'
        && $resetMissingFields['status'] === 400
        && ($resetMissingFields['json']['error'] ?? '') === 'reset_fields_required'
        && $resetGet['status'] === 405
        && ($resetGet['json']['error'] ?? '') === 'method_not_allowed'
        && $resetArrayToken['status'] === 400
        && ($resetArrayToken['json']['error'] ?? '') === 'invalid_field'
        && str_contains($authSource, "hash('sha256', \$token)")
        && str_contains($authSource, 'reset_expires > NOW()')
        && !str_contains($authSource, 'Password reset instructions have been sent.');
});

run_test("Sec55.4x4f1: Customer and admin recovery screens never claim an unsent link or OTP", function() {
    $adminSources = [
        (string)file_get_contents(__DIR__ . '/../adminlogin.php'),
        (string)file_get_contents(__DIR__ . '/../admin/login.php')
    ];
    foreach ($adminSources as $source) {
        if (!str_contains($source, 'id="adminRecoveryEmail"')
            || !str_contains($source, 'admin_forgot_password')
            || !str_contains($source, "'X-CSRF-Token': csrf")
            || !str_contains($source, 'id="adminRecoveryStatus"')
            || str_contains($source, 'Automated admin password recovery is not configured')
            || str_contains($source, 'OTP Sent Successfully')
            || str_contains($source, 'Transmitting OTP')
            || str_contains($source, 'function handleForgotSubmit')) {
            return false;
        }
    }
    if (!str_contains($adminSources[0], 'is_string($csrfCandidate) && dt_csrf_validate($csrfCandidate)')
        || !str_contains($adminSources[0], 'name="csrf_token" value="<?php echo htmlspecialchars($loginCsrfToken')
        || !str_contains($adminSources[1], 'name="csrf_token" value="<?php echo htmlspecialchars($loginCsrfToken')) {
        return false;
    }
    $accountSources = [
        (string)file_get_contents(__DIR__ . '/../account.php'),
        (string)file_get_contents(__DIR__ . '/../Shared/Auth/myaccount.php')
    ];
    $resetPage = (string)file_get_contents(__DIR__ . '/../reset-password.php');
    $adminResetPage = (string)file_get_contents(__DIR__ . '/../admin-reset-password.php');
    foreach ($accountSources as $accountSource) {
        if (!str_contains($accountSource, 'id="forgotEmail"')
            || !str_contains($accountSource, 'WhatsApp account support')
            || str_contains($accountSource, 'Send Reset Link via WhatsApp')
            || str_contains($accountSource, 'Password reset request initiated. Redirecting to WhatsApp Concierge.')) {
            return false;
        }
    }
    return str_contains($accountSources[0], 'Automated email recovery is temporarily unavailable')
        && str_contains($accountSources[0], 'action=forgot_password')
        && str_contains($accountSources[1], "params.append('action', 'forgot_password')")
        && !str_contains($accountSources[1], 'account: " + input')
        && str_contains($resetPage, 'location.hash.slice(1)')
        && str_contains($resetPage, 'history.replaceState')
        && str_contains($resetPage, 'Cache-Control: no-store')
        && str_contains($resetPage, "'X-CSRF-Token': csrf")
        && str_contains($resetPage, "token: window.DT_RESET_TOKEN")
        && str_contains($adminResetPage, 'location.hash.slice(1)')
        && str_contains($adminResetPage, 'history.replaceState')
        && str_contains($adminResetPage, 'action=admin_reset_password')
        && str_contains($adminResetPage, 'token: window.DT_ADMIN_RESET_TOKEN')
        && str_contains($adminResetPage, "'X-CSRF-Token': csrf");
});

run_test("Sec55.4x4g: Password policy rejects short Unicode and bcrypt-overlength passwords consistently", function() {
    $tooLong = str_repeat('x', 73);
    $register = \DTBrand\Auth::register(['name' => 'Test User', 'phone' => '919123456789', 'password' => $tooLong]);
    $change = \DTBrand\Auth::changePassword(1, 'current', $tooLong);
    $reset = \DTBrand\Auth::resetPassword('not-used-token', $tooLong);
    $shortUnicode = \DTBrand\Auth::changePassword(1, 'current', str_repeat('é', 5));
    return ($register['error'] ?? '') === 'password_too_long'
        && ($change['error'] ?? '') === 'password_too_long'
        && ($reset['error'] ?? '') === 'password_too_long'
        && ($shortUnicode['error'] ?? '') === 'password_too_short'
        && str_contains((string)file_get_contents(__DIR__ . '/../src/Auth.php'), "strlen(\$password) > 72")
        && !str_contains((string)file_get_contents(__DIR__ . '/../api/auth/index.php'), 'strlen($newPassword) < 6');
});

run_test("Sec55.4x4h: Registration validates form field shapes and contact formats before persistence", function() {
    $base = ['name' => 'Test Customer', 'phone' => '+91 98765 43210', 'password' => 'Secure123'];
    $badName = \DTBrand\Auth::register(array_merge($base, ['name' => ['unexpected']]));
    $badPhone = \DTBrand\Auth::register(['name' => 'Test Customer', 'phone' => 'not-a-phone', 'password' => 'Secure123']);
    $badEmail = \DTBrand\Auth::register(['name' => 'Test Customer', 'phone' => '9876543210', 'email' => 'invalid-email', 'password' => 'Secure123']);
    $longName = \DTBrand\Auth::register(['name' => str_repeat('N', 151), 'phone' => '9876543210', 'password' => 'Secure123']);
    $foreignPhone = \DTBrand\Auth::register(['name' => 'Test Customer', 'phone' => '+1 98765 43210', 'password' => 'Secure123']);
    $overlongPhone = \DTBrand\Auth::register(['name' => 'Test Customer', 'phone' => '98765432100', 'password' => 'Secure123']);
    $authSource = (string)file_get_contents(__DIR__ . '/../src/Auth.php');
    return ($badName['error'] ?? '') === 'invalid_field'
        && ($badPhone['error'] ?? '') === 'invalid_phone'
        && ($foreignPhone['error'] ?? '') === 'invalid_phone'
        && ($overlongPhone['error'] ?? '') === 'invalid_phone'
        && ($badEmail['error'] ?? '') === 'invalid_email'
        && ($longName['error'] ?? '') === 'name_too_long'
        && str_contains($authSource, 'PhoneNumber::normalizeIndianMobile($phone)')
        && str_contains($authSource, 'PhoneNumber::normalizeIndianMobile((string)$data[\'phone\'])')
        && str_contains($authSource, 'PhoneNumber::normalizeIndianMobile($identity)')
        && str_contains($authSource, 'PhoneNumber::normalizeIndianMobile($email)')
        && str_contains($authSource, '$findExistingRegistration')
        && !str_contains($authSource, 'substr($cleanDigits, -10)')
        && !str_contains($authSource, 'substr($bootstrapPhone, -10)');
});

run_test("Sec55.4x4i: Auth endpoint rejects malformed actions and login identity fields", function() {
    $badAction = invoke_endpoint('api/auth.php', null, [], ['action' => ['login']]);
    $badIdentity = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
        'action' => 'login', 'identity' => ['unexpected'], 'password' => 'not-a-real-password', 'csrf_token' => 'test-csrf'
    ]);
    $source = (string)file_get_contents(__DIR__ . '/../api/auth.php');
    $fieldGuardPosition = strpos($source, '$textFieldsByAction = [');
    $rateLimitPosition = strpos($source, '$authLimits = [');
    return $badAction['status'] === 400
        && ($badAction['json']['error'] ?? '') === 'invalid_action'
        && $badIdentity['status'] === 400
        && ($badIdentity['json']['error'] ?? '') === 'invalid_field'
        && str_contains($source, '$requireTextFields = static function (array $payload, array $fields): bool')
        && $fieldGuardPosition !== false && $rateLimitPosition !== false && $fieldGuardPosition < $rateLimitPosition;
});

run_test("Sec55.4x4c: Legacy auth route logout actions return confirmed JSON success", function() {
    $session = ['csrf_token' => 'test-csrf', 'user' => ['id' => 9], 'admin_logged_in' => true];
    $logout = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'logout', 'csrf_token' => 'test-csrf'
    ]);
    $adminLogout = invoke_endpoint('api/auth/index.php', $session, [], [
        'action' => 'admin_logout', 'csrf_token' => 'test-csrf'
    ]);
    return $logout['status'] === 200 && ($logout['json']['success'] ?? false) === true
        && $adminLogout['status'] === 200 && ($adminLogout['json']['success'] ?? false) === true;
});

run_test("Sec55.4x4d: Legacy auth route allows five failed logins and rate-limits the sixth", function() {
    $rateLimitDirectory = rtrim((string)(getenv('TMPDIR') ?: sys_get_temp_dir()), '/\\') . DIRECTORY_SEPARATOR . 'dt_auth_route_test_' . bin2hex(random_bytes(6));
    if (!mkdir($rateLimitDirectory, 0700)) return false;
    putenv(PHP_OS_FAMILY === 'Windows' ? 'DT_RATE_LIMIT_DIR' : 'DT_RATE_LIMIT_DIR=' . $rateLimitDirectory);
    $statuses = [];
    $forgotStatuses = [];
    $resetStatuses = [];
    try {
        $identity = 'route-test-' . bin2hex(random_bytes(4)) . '@example.test';
        $ip = authFixtureAddress('login', $identity);
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $response = invoke_endpoint('api/auth/index.php', ['csrf_token' => 'test-csrf'], [], [
                'action' => 'login', 'identity' => $identity, 'password' => 'invalid-password', 'csrf_token' => 'test-csrf'
            ], ['REMOTE_ADDR' => $ip]);
            $statuses[] = $response['status'];
        }
    } finally {
        putenv('DT_RATE_LIMIT_DIR');
        foreach (glob($rateLimitDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (is_file($file)) @unlink($file);
        }
        @rmdir($rateLimitDirectory);
    }
    return $statuses === [401, 401, 401, 401, 401, 429];
});

run_test("Sec55.4x4e: Main auth endpoint rate-limits login attempts", function() {
    $rateLimitDirectory = rtrim((string)(getenv('TMPDIR') ?: sys_get_temp_dir()), '/\\') . DIRECTORY_SEPARATOR . 'dt_auth_main_test_' . bin2hex(random_bytes(6));
    if (!mkdir($rateLimitDirectory, 0700)) return false;
    putenv(PHP_OS_FAMILY === 'Windows' ? 'DT_RATE_LIMIT_DIR' : 'DT_RATE_LIMIT_DIR=' . $rateLimitDirectory);
    $statuses = [];
    $forgotStatuses = [];
    try {
        $identity = 'main-route-test-' . bin2hex(random_bytes(4)) . '@example.test';
        $ip = authFixtureAddress('login', $identity);
        $forgotIp = authFixtureAddress('forgot_password');
        $resetIp = authFixtureAddress('reset_password');
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $response = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
                'action' => 'login', 'identity' => $identity, 'password' => 'invalid-password', 'csrf_token' => 'test-csrf'
            ], ['REMOTE_ADDR' => $ip]);
            $statuses[] = $response['status'];
        }
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $response = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
                'action' => 'forgot_password', 'identity' => 'reset-test@example.test', 'csrf_token' => 'test-csrf'
            ], ['REMOTE_ADDR' => $forgotIp]);
            $forgotStatuses[] = $response['status'];
        }
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $response = invoke_endpoint('api/auth.php', ['csrf_token' => 'test-csrf'], [], [
                'action' => 'reset_password', 'token' => 'invalid-reset-token', 'new_password' => 'NewPass@123', 'csrf_token' => 'test-csrf'
            ], ['REMOTE_ADDR' => $resetIp]);
            $resetStatuses[] = $response['status'];
        }
    } finally {
        putenv('DT_RATE_LIMIT_DIR');
        foreach (glob($rateLimitDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            if (is_file($file)) @unlink($file);
        }
        @rmdir($rateLimitDirectory);
    }
    $source = (string)file_get_contents(__DIR__ . '/../api/auth.php');
    return $statuses === [401, 401, 401, 401, 401, 429]
        && $forgotStatuses === [503, 503, 429]
        && $resetStatuses === [400, 400, 400, 429]
        && str_contains($source, "'forgot_password' => [2, 60]")
        && str_contains($source, "'reset_password' => [3, 60]")
        && str_contains($source, "'register' => [3, 60]");
});

run_test("Sec55.4x5: B2B portals never report failed profile or address saves as successful", function() {
    foreach (['wholesale.js', 'retailer.js', 'reseller.js'] as $file) {
        $source = file_get_contents(__DIR__ . '/../assets/js/' . $file);
        if (str_contains($source, "'Profile saved locally.', 'success'")
            || str_contains($source, "'Address updated locally.'")
            || str_contains($source, "'Billing address updated locally.', 'success'")
            || str_contains($source, "'GST profile saved.', 'success'")
            || str_contains($source, "'Saved locally. Refreshing Address Book...', 'success'")
            || str_contains($source, "'Updated default shipping destination.', 'success'")) {
            return false;
        }
        if (substr_count($source, "if (!res || !res.success)") < 1) return false;
    }
    return true;
});

run_test("Sec55.4x6: B2B credit-limit buttons open an actual credit-review contact flow", function() {
    foreach (['wholesale.js', 'retailer.js', 'reseller.js'] as $file) {
        $source = file_get_contents(__DIR__ . '/../assets/js/' . $file);
        if (!str_contains($source, 'https://wa.me/917046363528?text=')
            || str_contains($source, 'Credit Limit Boost Request submitted to DT Brand')) {
            return false;
        }
    }
    return true;
});

run_test("Sec55.4x7: Customer and B2B logout clear local identity only after server confirmation", function() {
    $files = [
        __DIR__ . '/../account.php',
        __DIR__ . '/../assets/js/wholesale.js',
        __DIR__ . '/../assets/js/retailer.js',
        __DIR__ . '/../assets/js/reseller.js'
    ];
    foreach ($files as $file) {
        $source = file_get_contents($file);
        if (!str_contains($source, 'Server did not confirm sign out.')
            || !str_contains($source, 'if (!response.ok || !result || !result.success)')) {
            return false;
        }
    }
    return true;
});

run_test("Sec55.4x8: B2B API mutations require POST and CSRF, including admin wallet settlement", function() {
    $helper = file_get_contents(__DIR__ . '/../api/_b2b_helpers.php');
    $wholesale = file_get_contents(__DIR__ . '/../api/wholesale.php');
    $retailer = file_get_contents(__DIR__ . '/../api/retailer.php');
    $reseller = file_get_contents(__DIR__ . '/../api/reseller.php');
    return str_contains($helper, "strtoupper((string)(\$_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST'")
        && str_contains($helper, 'dt_api_require_csrf($payload[\'csrf_token\'] ?? null, $payload)')
        && substr_count($wholesale, 'dt_b2b_require_post_csrf($data);') === 6
        && substr_count($retailer, 'dt_b2b_require_post_csrf($data);') === 7
        && substr_count($reseller, 'dt_b2b_require_post_csrf($data);') === 9;
});

run_test("Sec55.4x9: B2B admin access follows RBAC and wallet APIs stay customer-scoped", function() {
    $guard = file_get_contents(__DIR__ . '/../api/_guard.php');
    $sources = [
        'Wholesale' => file_get_contents(__DIR__ . '/../api/wholesale.php'),
        'Retailer' => file_get_contents(__DIR__ . '/../api/retailer.php'),
        'Reseller' => file_get_contents(__DIR__ . '/../api/reseller.php')
    ];
    if (!str_contains($guard, 'dt_api_require_module_permission($module, $permissionAction, $what)')) return false;
    foreach ($sources as $portalName => $source) {
        if (substr_count($source, "dt_api_require_module_permission('customers', 'view'") !== 1
            || substr_count($source, "dt_api_require_module_permission('orders', 'view'") !== 2
            || !str_contains($source, "'view {$portalName} wallet', false)")
            || !str_contains($source, "'manage {$portalName} wallet', false)")) {
            return false;
        }
    }
    return true;
});

run_test("Sec55.4x10: B2B APIs and wallet helper mask internal exception details", function() {
    foreach (['wholesale.php', 'retailer.php', 'reseller.php'] as $file) {
        $source = file_get_contents(__DIR__ . '/../api/' . $file);
        if (!str_contains($source, 'error_log(') || str_contains($source, "'error' => '" . ucfirst(str_replace('.php', '', $file)) . " API error: ' . \$e->getMessage()")) {
            return false;
        }
    }
    $helper = file_get_contents(__DIR__ . '/../api/_b2b_helpers.php');
    return str_contains($helper, "error_log('B2B wallet ledger update failed: ' . \$e->getMessage())")
        && str_contains($helper, 'Wallet request could not be saved. Please try again shortly.')
        && !str_contains($helper, "'error' => 'Wallet ledger update failed: ' . \$e->getMessage()");
});

run_test("Sec55.4x11: Storefront cart, order, review, and payment APIs mask exception details", function() {
    $files = [
        'cart.php', 'wishlist.php', 'orders.php', 'payment/verify.php',
        'payment/create_order.php', 'payments.php', 'coupons.php', 'reviews.php'
    ];
    foreach ($files as $file) {
        $source = file_get_contents(__DIR__ . '/../api/' . $file);
        if (!str_contains($source, 'error_log(')) return false;
        foreach (preg_split('/\R/', $source) as $line) {
            if (str_contains($line, '$e->getMessage()') && !str_contains($line, 'error_log(')) return false;
        }
    }
    return true;
});

run_test("Sec55.4x12: Catalog, customer, shipping, and admin APIs do not return raw exceptions", function() {
    $files = [
        'brands.php', 'attributes.php', 'settings.php', 'content.php', 'categories.php',
        'products.php', 'variants.php', 'customers.php', 'customer_addresses.php',
        'shipping.php', 'system/backup.php', 'db_optimize.php', 'download_product_media.php'
    ];
    foreach ($files as $file) {
        $source = file_get_contents(__DIR__ . '/../api/' . $file);
        foreach (preg_split('/\R/', $source) as $line) {
            $exactSafeVariantLock = str_contains($line, 'ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE');
            if (str_contains($line, '$e->getMessage()') && !str_contains($line, 'error_log(') && !$exactSafeVariantLock) return false;
        }
    }
    return true;
});

run_test("Product media ZIP fails closed when any source is omitted or unavailable", function() {
    $source = file_get_contents(__DIR__ . '/../api/download_product_media.php');
    return str_contains($source, '$failedMedia++')
        && str_contains($source, "'included_media' => \$addedMedia")
        && str_contains($source, "'success' => false")
        && str_contains($source, "http_response_code(503)")
        && str_contains($source, "'total_media' => \$availableMediaCount")
        && str_contains($source, "'truncated' => \$omittedMedia > 0")
        && str_contains($source, "@chmod(\$tmpFile, 0600)")
        && str_contains($source, "if (\$zip instanceof \\ZipArchive)")
        && str_contains($source, "is_file(\$tmpFile)")
        && str_contains($source, "addFromString('Product-Details.txt', \$txt)");
});

run_test("Product media client ZIP never silently skips failed files or claims a partial archive is complete", function() {
    $source = file_get_contents(__DIR__ . '/../Shared/smartshare.php');
    $zipClient = strpos($source, 'function downloadZipProductMedia(item, onProgress)');
    $zipServer = strpos($source, 'function downloadServerProductMediaZip(item)');
    $zipBlock = $zipClient === false || $zipServer === false ? '' : substr($source, $zipClient, $zipServer - $zipClient);
    return $zipBlock !== ''
        && str_contains($zipBlock, 'Promise.all(fetchPromises)')
        && str_contains($zipBlock, "throw new Error('A product image could not be loaded.')")
        && str_contains($zipBlock, "throw new Error('A product video could not be loaded.')")
        && str_contains($zipBlock, 'downloadServerProductMediaZip(item)')
        && !str_contains($zipBlock, '.catch(function() {})');
});

run_test("Sec55.4x13: WhatsApp API masks internal exception messages", function() {
    $source = file_get_contents(__DIR__ . '/../api/whatsapp.php');
    return str_contains($source, "error_log('WhatsApp API failure: ' . \$e->getMessage())")
        && str_contains($source, 'WhatsApp request could not be completed. Please try again shortly.')
        && !str_contains($source, "WhatsApp engine error: ' . \$e->getMessage()");
});

run_test("Sec55.4y: Return lifecycle actions are admin/CSRF protected and use guarded status transitions", function() {
    $api = file_get_contents(__DIR__ . '/../api/returns.php');
    $guard = file_get_contents(__DIR__ . '/../api/_guard.php');
    $page = file_get_contents(__DIR__ . '/../admin/orders/returns.php');
    $client = file_get_contents(__DIR__ . '/../admin/orders/assets/js/returns.js');
    $migration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000009_create_returns_and_reports_tables.sql');
    return str_contains($api, 'dt_api_require_admin')
        && str_contains($api, 'dt_api_require_csrf')
        && str_contains($api, "'schedule_pickup' => ['to' => 'pickup_scheduled', 'from' => ['approved']]")
        && str_contains($api, "'reject' => ['to' => 'rejected', 'from' => ['requested', 'inspected']]")
        && str_contains($api, "'mark_received' => ['to' => 'received', 'from' => ['pickup_scheduled']]")
        && str_contains($api, "'mark_inspected' => ['to' => 'inspected', 'from' => ['received']]")
        && str_contains($api, 'WHERE id = ? AND status IN')
        && str_contains($api, 'WHERE return_number = ? LIMIT 1')
        && !str_contains($api, 'CAST(id AS CHAR)')
        && str_contains($api, 'strlen($remarks) < 5')
        && str_contains($api, "(\$action === 'reject' && strlen(\$remarks) < 5)")
        && str_contains($api, 'Refund or replacement has not been issued.')
        && str_contains($api, "'entity_type' => 'order_return'")
        && str_contains($api, "'old_values' => ['status' => (string)\$record['status']]")
        && str_contains($api, 'customer_message = ?')
        && str_contains($guard, "'returns.php' => 'orders'")
        && str_contains($page, 'FROM order_returns r LEFT JOIN customers c')
        && str_contains($page, "in_array(\$rawStatus, \$pickupStatuses, true)")
        && str_contains($page, "'amount' => \$refundAmount")
        && str_contains($client, "'Not recorded'")
        && str_contains($page, 'o.id = r.order_id AND o.order_number = r.order_number')
        && !str_contains($migration, 'INSERT IGNORE INTO `order_returns`')
        && !str_contains($migration, 'RET-2026-001')
        && str_contains($client, "fetcher('/api/returns.php'")
        && str_contains($client, 'payload.courier_partner')
        && str_contains($client, "['requested', 'inspected'].includes(data.rawStatus)")
        && str_contains($client, 'id="rmaCourierInput" maxlength="50"')
        && str_contains($client, "mark_inspected: ['received']")
        && !str_contains($client, 'RMA_DATA')
        && !str_contains($client, 'sendWhatsApp')
        && str_contains($page, "\$returnAmounts['settled']")
        && str_contains($page, "\$returnDataAvailable = false")
        && str_contains($page, "Returns unavailable")
        && str_contains($page, 'No zero counts are being reported')
        && str_contains($page, 'if (!$returnDataAvailable):')
        && str_contains($client, 'window.location.reload()');
});
run_test("Sec55.4z: Anonymous RMA mutations receive JSON 401", function() {
    $res = invoke_endpoint('api/returns.php', null, [], ['action' => 'approve', 'return_id' => 'RET-TEST-1']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});
run_test("Sec55.4z1: Review, category, and customer APIs reject array-shaped action selectors", function() {
    $reviews = (string)file_get_contents(__DIR__ . '/../api/reviews.php');
    $categories = (string)file_get_contents(__DIR__ . '/../api/categories.php');
    $customers = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    return str_contains($reviews, '$rawAction = $_GET[\'action\'] ?? \'\'')
        && str_contains($reviews, 'if (!is_string($rawAction))')
        && str_contains($categories, '$rawRequestedAction = $requestData[\'action\']')
        && (str_contains($categories, 'if (!is_string($rawRequestedAction))') || str_contains($categories, 'if (!is_string($rawRequestedAction) || strlen($rawRequestedAction) > 30)'))
        && str_contains($customers, '$rawRequestedAction = $requestData[\'action\']')
        && (str_contains($customers, 'if (!is_string($rawRequestedAction))') || str_contains($customers, 'if (!is_string($rawRequestedAction) || strlen($rawRequestedAction) > 30)'));
});
run_test("Sec55.4z2: Remaining action-routed APIs reject non-text selectors", function() {
    $files = ['content.php', 'products.php', 'customer_addresses.php', 'wishlist.php', 'pricing.php', 'system.php'];
    foreach ($files as $file) {
        $source = (string)file_get_contents(__DIR__ . '/../api/' . $file);
        if (!str_contains($source, 'if (!is_string($rawAction))')
            && !str_contains($source, 'if (!is_string($rawAction) || strlen($rawAction) > 20)')
            && !str_contains($source, 'if (!is_string($rawAction) || strlen($rawAction) > 30)')
            && !str_contains($source, 'if (!is_string($rawRequestedAction))')) return false;
    }
    return true;
});
run_test("Sec55.4z3: Audit, reports, staff, and taxonomy APIs reject non-text actions", function() {
    $files = ['audit.php', 'admin_security.php', 'reports.php', 'users.php', 'developer.php', 'attributes.php'];
    foreach ($files as $file) {
        $source = (string)file_get_contents(__DIR__ . '/../api/' . $file);
        if (!str_contains($source, 'if (!is_string($rawAction))')
            && !str_contains($source, 'if (!is_string($rawAction) || strlen($rawAction) > 30)')
            && !str_contains($source, 'if (!is_string($rawAction) || strlen($rawAction) > 60)')) return false;
    }
    return true;
});
run_test("Sec55.4z4: Shipping, payment, variant, portal, and coupon APIs reject malformed actions", function() {
    $cases = [
        ['api/shipping.php', ['action' => ['check_pincode']], []],
        ['api/payments.php', ['action' => ['get_methods']], []],
        ['api/wholesale.php', ['action' => ['get_dashboard']], []],
        ['api/variants.php', [], ['action' => ['save']]],
        ['api/retailer.php', ['action' => ['get_dashboard']], []],
        ['api/reseller.php', ['action' => ['get_dashboard']], []],
        ['api/coupons.php', ['action' => ['validate']], []],
    ];
    foreach ($cases as [$path, $get, $post]) {
        $res = invoke_endpoint($path, null, $get, $post);
        if ($res['status'] !== 400 || ($res['json']['error'] ?? '') !== 'invalid_action') return false;
    }
    return true;
});
run_test("Sec55.4z4a: Wholesale portal rejects malformed customer selectors and contact fields", function() {
    $userId = invoke_endpoint('api/wholesale.php', null, ['action' => 'get_dashboard', 'user_id' => ['1']]);
    $phone = invoke_endpoint('api/wholesale.php', null, ['action' => 'get_dashboard', 'phone' => ['9876543210']]);
    return $userId['status'] === 400
        && ($userId['json']['error'] ?? '') === 'invalid_id'
        && $phone['status'] === 400
        && ($phone['json']['error'] ?? '') === 'invalid_field';
});
run_test("Sec55.4z4b: Retailer portal rejects malformed customer selectors and contact fields", function() {
    $userId = invoke_endpoint('api/retailer.php', null, ['action' => 'get_dashboard', 'user_id' => ['1']]);
    $phone = invoke_endpoint('api/retailer.php', null, ['action' => 'get_dashboard', 'phone' => ['9876543210']]);
    return $userId['status'] === 400
        && ($userId['json']['error'] ?? '') === 'invalid_id'
        && $phone['status'] === 400
        && ($phone['json']['error'] ?? '') === 'invalid_field';
});
run_test("Sec55.4z4b1: Retailer KYC validates phone, requires persistent storage, and saves canonical phone digits", function() {
    $session = ['csrf_token' => 'retailer-kyc-test-csrf'];
    $applicationPhone = '9' . str_pad((string)random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
    $applicationIp = '203.0.113.' . random_int(1, 254);
    $basePost = [
        'action' => 'apply_kyc',
        'csrf_token' => 'retailer-kyc-test-csrf',
        'name' => 'KYC Test Retailer',
        'shop_name' => 'KYC Test Shop',
        'phone' => '123',
    ];
    $invalidPhone = invoke_endpoint('api/retailer.php', $session, [], $basePost, [], [], null, true);

    $unavailablePost = array_merge($basePost, ['phone' => '+91 ' . $applicationPhone]);
    $unavailable = invoke_endpoint('api/retailer.php', $session, [], $unavailablePost, ['REMOTE_ADDR' => $applicationIp], [], null, true);

    $failedLookup = invoke_endpoint(
        'api/retailer.php',
        $session,
        [],
        $unavailablePost,
        ['REMOTE_ADDR' => $applicationIp],
        [
            'DROP TABLE customers',
            'CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, phone TEXT)',
        ],
        'SELECT COUNT(*) AS customer_count FROM customers'
    );

    $customerSchema = "CREATE TABLE customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, business_name TEXT NULL, phone TEXT NOT NULL UNIQUE,
        email TEXT NULL, type TEXT NOT NULL, requested_trade_type TEXT NULL, city TEXT NULL, state TEXT NULL, tier TEXT NULL,
        credit_limit NUMERIC DEFAULT 0, outstanding_balance NUMERIC DEFAULT 0, total_orders INTEGER DEFAULT 0,
        lifetime_spend NUMERIC DEFAULT 0, commission_rate NUMERIC DEFAULT 0, gstin TEXT NULL, gst_verified INTEGER DEFAULT 0, pan TEXT NULL,
        status TEXT NOT NULL, created_at TEXT NULL, kyc_status TEXT NOT NULL DEFAULT 'unverified', password_hash TEXT NULL
    )";
    $saved = invoke_endpoint(
        'api/retailer.php',
        $session,
        [],
        $unavailablePost,
        ['REMOTE_ADDR' => $applicationIp],
        ['DROP TABLE customers', $customerSchema],
        'SELECT phone, name, business_name FROM customers',
        false,
        true
    );
    $existingPhone = '9' . str_pad((string)random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
    $existingUpdate = invoke_endpoint(
        'api/retailer.php',
        ['csrf_token' => 'retailer-kyc-test-csrf', 'user' => ['id' => 201, 'type' => 'retail']],
        [],
        array_merge($basePost, ['name' => 'Updated Contact', 'shop_name' => 'Updated Textile Shop', 'phone' => $existingPhone]),
        ['REMOTE_ADDR' => '203.0.113.' . random_int(1, 254)],
        [
            'DROP TABLE customers',
            $customerSchema,
            "INSERT INTO customers (id, name, business_name, phone, email, type, city, state, tier, credit_limit, outstanding_balance, total_orders, lifetime_spend, commission_rate, gstin, gst_verified, pan, status, created_at, kyc_status, password_hash)
             VALUES (201, 'Original Contact', 'Original Shop', '" . $existingPhone . "', NULL, 'retail', NULL, NULL, NULL, 0, 0, 0, 0, 0, NULL, 0, NULL, 'active', CURRENT_TIMESTAMP, 'unverified', 'kyc-test-password-hash')",
        ],
        'SELECT name, business_name, phone, kyc_status, requested_trade_type FROM customers WHERE id = 201',
        false,
        true
    );
    $applicationThrottlePhone = '8' . str_pad((string)random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
    $applicationThrottleIp = '192.0.2.' . random_int(1, 254);
    $applicationThrottleResponses = [];
    $applicationThrottlePost = array_merge($basePost, ['phone' => $applicationThrottlePhone]);
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $applicationThrottleResponses[] = invoke_endpoint('api/retailer.php', $session, [], $applicationThrottlePost, [
            'REMOTE_ADDR' => $applicationThrottleIp,
        ], [], null, true);
    }
    $applicationThrottlePassed = count($applicationThrottleResponses) === 6
        && count(array_filter(array_slice($applicationThrottleResponses, 0, 5), static fn(array $response): bool => $response['status'] === 503)) === 5
        && $applicationThrottleResponses[5]['status'] === 429
        && ($applicationThrottleResponses[5]['json']['error'] ?? '') === 'rate_limited';

    $statusPhoneNumber = '9' . str_pad((string)random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
    $statusIp = '198.51.100.' . random_int(1, 254);
    $statusUnavailable = invoke_endpoint('api/retailer.php', null, [
        'action' => 'check_status', 'phone' => '+91 ' . $statusPhoneNumber,
    ], [], ['REMOTE_ADDR' => $statusIp], [], null, true);
    $statusPhone = invoke_endpoint('api/retailer.php', null, [
        'action' => 'check_status', 'phone' => '+91 ' . $statusPhoneNumber,
    ], [], ['REMOTE_ADDR' => $statusIp], [
        'DROP TABLE customers',
        "CREATE TABLE customers (
            id INTEGER PRIMARY KEY, name TEXT, business_name TEXT, phone TEXT, email TEXT, type TEXT,
            requested_trade_type TEXT NULL, city TEXT, state TEXT, tier TEXT, credit_limit NUMERIC, outstanding_balance NUMERIC,
            total_orders INTEGER, lifetime_spend NUMERIC, commission_rate NUMERIC, gstin TEXT,
            gst_verified INTEGER, pan TEXT, status TEXT, created_at TEXT, kyc_status TEXT
        )",
        "INSERT INTO customers VALUES (99, 'Private KYC Name', NULL, '" . $statusPhoneNumber . "', NULL, 'retailer', NULL, NULL, NULL,
            'KYC Pending', 0, 0, 0, 0, 0, NULL, 0, NULL, 'active', CURRENT_TIMESTAMP, 'pending')",
    ]);
    $statusInvalidPhone = invoke_endpoint('api/retailer.php', null, [
        'action' => 'check_status', 'phone' => '123',
    ]);
    $throttlePhone = '8' . str_pad((string)random_int(0, 999999999), 9, '0', STR_PAD_LEFT);
    $throttleIp = '192.0.2.' . random_int(1, 254);
    $throttleResponses = [];
    for ($attempt = 0; $attempt < 6; $attempt++) {
        $throttleResponses[] = invoke_endpoint('api/retailer.php', null, [
            'action' => 'check_status', 'phone' => $throttlePhone,
        ], [], ['REMOTE_ADDR' => $throttleIp], [], null, true);
    }
    $kycThrottlePassed = count($throttleResponses) === 6
        && count(array_filter(array_slice($throttleResponses, 0, 5), static fn(array $response): bool => $response['status'] === 503)) === 5
        && $throttleResponses[5]['status'] === 429
        && ($throttleResponses[5]['json']['error'] ?? '') === 'rate_limited';

    $checks = $invalidPhone['status'] === 400
        && ($invalidPhone['json']['error'] ?? '') === 'invalid_phone'
        && $unavailable['status'] === 503
        && ($unavailable['json']['error'] ?? '') === 'customer_storage_unavailable'
        && $failedLookup['status'] === 503
        && ($failedLookup['json']['error'] ?? '') === 'customer_lookup_unavailable'
        && (int)($failedLookup['inspect'][0]['customer_count'] ?? -1) === 0
        && $saved['status'] === 200
        && ($saved['json']['success'] ?? false) === true
        && ($saved['json']['phone'] ?? '') === $applicationPhone
        && ($saved['inspect'][0]['phone'] ?? '') === $applicationPhone
        && ($saved['inspect'][0]['name'] ?? '') === 'KYC Test Retailer'
        && ($saved['inspect'][0]['business_name'] ?? '') === 'KYC Test Shop'
        && $existingUpdate['status'] === 200
        && ($existingUpdate['inspect'][0]['name'] ?? '') === 'Updated Contact'
        && ($existingUpdate['inspect'][0]['business_name'] ?? '') === 'Updated Textile Shop'
        && ($existingUpdate['inspect'][0]['kyc_status'] ?? '') === 'pending'
        && ($existingUpdate['inspect'][0]['requested_trade_type'] ?? '') === 'retailer'
        && $statusUnavailable['status'] === 503
        && ($statusUnavailable['json']['error'] ?? '') === 'customer_storage_unavailable'
        && $statusInvalidPhone['status'] === 400
        && ($statusInvalidPhone['json']['error'] ?? '') === 'invalid_phone'
        && $statusPhone['status'] === 200
        && ($statusPhone['json']['success'] ?? false) === true
        && ($statusPhone['json']['kyc_status'] ?? '') === 'pending'
        && ($statusPhone['json']['is_verified'] ?? true) === false
        && !isset($statusPhone['json']['customer'], $statusPhone['json']['name'], $statusPhone['json']['phone'])
        && $kycThrottlePassed
        && $applicationThrottlePassed;
    if (!$checks) {
        throw new \RuntimeException(json_encode([
            'invalid_phone' => [$invalidPhone['status'], $invalidPhone['json']],
            'storage_unavailable' => [$unavailable['status'], $unavailable['json']],
            'lookup_unavailable' => [$failedLookup['status'], $failedLookup['json'], $failedLookup['inspect']],
            'saved' => [$saved['status'], $saved['json'], $saved['inspect']],
            'existing_update' => [$existingUpdate['status'], $existingUpdate['json'], $existingUpdate['inspect']],
            'application_throttle' => array_map(static fn(array $response): array => [$response['status'], $response['json']['error'] ?? null], $applicationThrottleResponses),
            'status_unavailable' => [$statusUnavailable['status'], $statusUnavailable['json']],
            'status_invalid_phone' => [$statusInvalidPhone['status'], $statusInvalidPhone['json']],
            'status_lookup' => [$statusPhone['status'], $statusPhone['json']],
            'status_throttle' => array_map(static fn(array $response): array => [$response['status'], $response['json']['error'] ?? null], $throttleResponses),
        ], JSON_UNESCAPED_SLASHES) ?: 'Retailer KYC outcome details could not be encoded.');
    }
    return true;
});
run_test("Sec55.4z4b2: Retailer GST profile saves business name without replacing the contact name", function() {
    $schema = "CREATE TABLE customers (
        id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, business_name TEXT NULL, phone TEXT NOT NULL UNIQUE,
        email TEXT NULL, type TEXT NOT NULL, requested_trade_type TEXT NULL, city TEXT NULL, state TEXT NULL, tier TEXT NULL,
        credit_limit NUMERIC DEFAULT 0, outstanding_balance NUMERIC DEFAULT 0, total_orders INTEGER DEFAULT 0,
        lifetime_spend NUMERIC DEFAULT 0, commission_rate NUMERIC DEFAULT 0, gstin TEXT NULL,
        gst_verified INTEGER DEFAULT 0, pan TEXT NULL, status TEXT NOT NULL, created_at TEXT NULL,
        kyc_status TEXT NOT NULL DEFAULT 'unverified', password_hash TEXT NULL
    )";
    $response = invoke_endpoint(
        'api/retailer.php',
        ['csrf_token' => 'retailer-gst-test-csrf', 'user' => ['id' => 202, 'type' => 'retailer']],
        [],
        [
            'action' => 'update_gst',
            'csrf_token' => 'retailer-gst-test-csrf',
            'gst_type' => 'gst',
            'company_name' => 'Verified Textile House',
            'gstin' => '24BBBBB1111B1Z6',
        ],
        [],
        [
            'DROP TABLE customers',
            $schema,
            "INSERT INTO customers (id, name, business_name, phone, type, gstin, gst_verified, pan, status, kyc_status, password_hash)
             VALUES (202, 'Personal Contact', 'Old Firm', '9876500202', 'retailer', '24AAAAA0000A1Z5', 1, 'AAAAA0000A', 'active', 'verified', 'retailer-gst-test-hash')",
        ],
        'SELECT name, business_name, gstin, pan, kyc_status, gst_verified FROM customers WHERE id = 202',
        false,
        true
    );
    $unchangedIdentity = invoke_endpoint(
        'api/retailer.php',
        ['csrf_token' => 'retailer-gst-test-csrf', 'user' => ['id' => 203, 'type' => 'retailer']],
        [],
        [
            'action' => 'update_gst',
            'csrf_token' => 'retailer-gst-test-csrf',
            'gst_type' => 'gst',
            'company_name' => 'Verified Textile House',
            'gstin' => '24BBBBB1111B1Z6',
        ],
        [],
        [
            'DROP TABLE customers',
            $schema,
            "INSERT INTO customers (id, name, business_name, phone, type, gstin, gst_verified, pan, status, kyc_status, password_hash)
             VALUES (203, 'Personal Contact', 'Verified Textile House', '9876500203', 'retailer', '24BBBBB1111B1Z6', 1, 'AAAAA0000A', 'active', 'verified', 'retailer-gst-test-hash')",
        ],
        'SELECT kyc_status, gst_verified, pan FROM customers WHERE id = 203',
        false,
        true
    );
    $removeOnlyTaxId = invoke_endpoint(
        'api/retailer.php',
        ['csrf_token' => 'retailer-gst-test-csrf', 'user' => ['id' => 204, 'type' => 'retailer']],
        [],
        [
            'action' => 'update_gst',
            'csrf_token' => 'retailer-gst-test-csrf',
            'gst_type' => 'non_gst',
            'company_name' => 'Identity Safe Shop',
            'gstin' => '',
        ],
        [],
        [
            'DROP TABLE customers',
            $schema,
            "INSERT INTO customers (id, name, business_name, phone, type, gstin, gst_verified, pan, status, kyc_status, password_hash)
             VALUES (204, 'Identity Contact', 'Identity Safe Shop', '9876500204', 'retailer', '24AAAAA0000A1Z5', 1, NULL, 'active', 'verified', 'retailer-gst-test-hash')",
        ],
        'SELECT gstin, kyc_status FROM customers WHERE id = 204',
        false,
        true
    );
    $invalidPan = invoke_endpoint(
        'api/retailer.php',
        ['csrf_token' => 'retailer-gst-test-csrf', 'user' => ['id' => 205, 'type' => 'retailer']],
        [],
        [
            'action' => 'update_gst',
            'csrf_token' => 'retailer-gst-test-csrf',
            'gst_type' => 'gst',
            'company_name' => 'Identity Safe Shop',
            'gstin' => '24AAAAA0000A1Z5',
            'pan' => 'NOT-A-PAN',
        ],
        [],
        [
            'DROP TABLE customers',
            $schema,
            "INSERT INTO customers (id, name, business_name, phone, type, gstin, gst_verified, pan, status, kyc_status, password_hash)
             VALUES (205, 'Identity Contact', 'Identity Safe Shop', '9876500205', 'retailer', '24AAAAA0000A1Z5', 1, 'AAAAA0000A', 'active', 'verified', 'retailer-gst-test-hash')",
        ],
        'SELECT pan, kyc_status FROM customers WHERE id = 205',
        false,
        true
    );
    return $response['status'] === 200
        && ($response['json']['success'] ?? false) === true
        && ($response['json']['pan'] ?? '') === 'AAAAA0000A'
        && ($response['json']['kyc_status'] ?? '') === 'pending'
        && ($response['inspect'][0]['name'] ?? '') === 'Personal Contact'
        && ($response['inspect'][0]['business_name'] ?? '') === 'Verified Textile House'
        && ($response['inspect'][0]['gstin'] ?? '') === '24BBBBB1111B1Z6'
        && ($response['inspect'][0]['pan'] ?? '') === 'AAAAA0000A'
        && ($response['inspect'][0]['gst_verified'] ?? null) === 0
        && ($response['inspect'][0]['kyc_status'] ?? '') === 'pending'
        && $unchangedIdentity['status'] === 200
        && ($unchangedIdentity['json']['success'] ?? false) === true
        && ($unchangedIdentity['inspect'][0]['kyc_status'] ?? '') === 'verified'
        && ($unchangedIdentity['inspect'][0]['gst_verified'] ?? null) === 1
        && ($unchangedIdentity['inspect'][0]['pan'] ?? '') === 'AAAAA0000A'
        && $removeOnlyTaxId['status'] === 409
        && ($removeOnlyTaxId['json']['error'] ?? '') === 'trade_identity_required'
        && ($removeOnlyTaxId['inspect'][0]['gstin'] ?? '') === '24AAAAA0000A1Z5'
        && ($removeOnlyTaxId['inspect'][0]['kyc_status'] ?? '') === 'verified'
        && $invalidPan['status'] === 400
        && ($invalidPan['json']['error'] ?? '') === 'invalid_pan'
        && ($invalidPan['inspect'][0]['pan'] ?? '') === 'AAAAA0000A'
        && ($invalidPan['inspect'][0]['kyc_status'] ?? '') === 'verified';
});
run_test("Sec55.4z4b3: Retailer GST save refreshes the canonical saved business name in browser state", function() {
    $script = (string)file_get_contents(__DIR__ . '/../assets/js/retailer.js');
    return str_contains($script, "var savedBusinessName = res.user && typeof res.user.business_name === 'string' ? res.user.business_name : compName;")
        && str_contains($script, 'user.business_name = savedBusinessName;');
});
run_test("Sec55.4z4b4: Trade portal pages use live active-and-KYC-verified sessions", function() {
    $authSource = (string)file_get_contents(__DIR__ . '/../src/Auth.php');
    if (!str_contains($authSource, "['wholesale', 'wholesaler', 'retailer', 'reseller']")) return false;
    foreach (['wholesale.php', 'retailer.php', 'reseller.php'] as $portal) {
        $source = (string)file_get_contents(__DIR__ . '/../' . $portal);
        if (!str_contains($source, 'Auth::getVerifiedCurrentUser()') || str_contains($source, 'Auth::getCurrentUser()')) return false;
    }
    return true;
});
run_test("Sec55.4z4b5: Trade KYC reset compares old identity values before the SQL update changes them", function() {
    $authSource = (string)file_get_contents(__DIR__ . '/../src/Auth.php');
    return str_contains($authSource, 'array_unshift($fields, $kycStatusAssignment);')
        && str_contains($authSource, '$params = array_merge($kycIdentityParams, $params);')
        && str_contains($authSource, "LOWER(COALESCE(`requested_trade_type`, '')) = 'retailer'");
});
run_test("Sec55.4z4b6: Contact profile saves preserve omitted GST and PAN across all B2B portals", function() {
    $schema = "CREATE TABLE customers (
        id INTEGER PRIMARY KEY, name TEXT NOT NULL, business_name TEXT NULL, phone TEXT NOT NULL UNIQUE,
        email TEXT NULL, type TEXT NOT NULL, requested_trade_type TEXT NULL, city TEXT NULL, state TEXT NULL, tier TEXT NULL,
        credit_limit NUMERIC DEFAULT 0, outstanding_balance NUMERIC DEFAULT 0, total_orders INTEGER DEFAULT 0,
        lifetime_spend NUMERIC DEFAULT 0, commission_rate NUMERIC DEFAULT 0, gstin TEXT NULL,
        gst_verified INTEGER DEFAULT 0, pan TEXT NULL, status TEXT NOT NULL, created_at TEXT NULL,
        kyc_status TEXT NOT NULL DEFAULT 'unverified', password_hash TEXT NULL
    )";
    $addresses = "CREATE TABLE addresses (
        id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, address_line1 TEXT, address_line2 TEXT,
        city TEXT, state TEXT, pincode TEXT, address_type TEXT, is_default INTEGER DEFAULT 0
    )";
    $responses = [];
    foreach ([
        ['api/retailer.php', 'retailer', 301],
        ['api/wholesale.php', 'wholesale', 302],
        ['api/reseller.php', 'reseller', 303],
        ['api/auth.php', 'retailer', 304],
    ] as [$endpoint, $type, $id]) {
        $token = 'profile-tax-preserve-' . $id;
        $responses[] = invoke_endpoint(
            $endpoint,
            ['csrf_token' => $token, 'user' => ['id' => $id, 'type' => $type, 'status' => 'active']],
            [],
            ['action' => 'update_profile', 'csrf_token' => $token, 'name' => 'Updated Contact', 'phone' => '9876500' . str_pad((string)$id, 3, '0', STR_PAD_LEFT), 'email' => 'updated-' . $id . '@example.test'],
            [],
            [
                'DROP TABLE customers',
                $schema,
                'DROP TABLE IF EXISTS addresses',
                $addresses,
                sprintf("INSERT INTO customers (id,name,business_name,phone,email,type,city,state,tier,credit_limit,outstanding_balance,total_orders,lifetime_spend,commission_rate,gstin,gst_verified,pan,status,created_at,kyc_status,password_hash) VALUES (%d,'Original Contact','Original Trade Name','9876500%03d','old-%d@example.test','%s','Surat','Gujarat','Verified',0,0,0,0,0,'24AAAAA0000A1Z5',1,'ABCDE1234F','active',CURRENT_TIMESTAMP,'verified','test-profile-password')", (int)$id, (int)$id, (int)$id, $type)
            ],
            'SELECT name,business_name,gstin,gst_verified,pan,kyc_status FROM customers WHERE id = ' . (int)$id
        );
    }

    foreach ($responses as $response) {
        if ($response['status'] !== 200 || ($response['json']['success'] ?? false) !== true) return false;
        $row = $response['inspect'][0] ?? [];
        if (($row['gstin'] ?? '') !== '24AAAAA0000A1Z5' || (int)($row['gst_verified'] ?? 0) !== 1
            || ($row['pan'] ?? '') !== 'ABCDE1234F' || ($row['kyc_status'] ?? '') !== 'verified'
            || ($row['business_name'] ?? '') !== 'Original Trade Name') return false;
    }
    return count($responses) === 4;
});
run_test("Sec55.4z4b7: Shared B2B tax save preserves PAN and saves firm names without replacing contacts", function() {
    $schema = "CREATE TABLE customers (
        id INTEGER PRIMARY KEY, name TEXT NOT NULL, business_name TEXT NULL, phone TEXT NOT NULL UNIQUE,
        email TEXT NULL, type TEXT NOT NULL, requested_trade_type TEXT NULL, city TEXT NULL, state TEXT NULL, tier TEXT NULL,
        credit_limit NUMERIC DEFAULT 0, outstanding_balance NUMERIC DEFAULT 0, total_orders INTEGER DEFAULT 0,
        lifetime_spend NUMERIC DEFAULT 0, commission_rate NUMERIC DEFAULT 0, gstin TEXT NULL,
        gst_verified INTEGER DEFAULT 0, pan TEXT NULL, status TEXT NOT NULL, created_at TEXT NULL,
        kyc_status TEXT NOT NULL DEFAULT 'unverified', password_hash TEXT NULL
    )";
    $addresses = "CREATE TABLE addresses (
        id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, address_line1 TEXT, address_line2 TEXT,
        city TEXT, state TEXT, pincode TEXT, address_type TEXT, is_default INTEGER DEFAULT 0
    )";
    $responses = [];
    foreach ([
        ['api/retailer.php', 'retailer', 311],
        ['api/wholesale.php', 'wholesale', 312],
        ['api/reseller.php', 'reseller', 313],
    ] as [$endpoint, $type, $id]) {
        $token = 'tax-profile-preserve-' . $id;
        $responses[] = invoke_endpoint(
            $endpoint,
            ['csrf_token' => $token, 'user' => ['id' => $id, 'type' => $type, 'status' => 'active']],
            [],
            ['action' => 'update_gst', 'csrf_token' => $token, 'company_name' => 'Updated Textile House', 'gstin' => '24BBBBB1111B1Z6'],
            [],
            [
                'DROP TABLE customers',
                $schema,
                'DROP TABLE IF EXISTS addresses',
                $addresses,
                sprintf("INSERT INTO customers (id,name,business_name,phone,email,type,city,state,tier,credit_limit,outstanding_balance,total_orders,lifetime_spend,commission_rate,gstin,gst_verified,pan,status,created_at,kyc_status,password_hash) VALUES (%d,'Personal Contact','Old Textile House','9876500%03d','old-%d@example.test','%s','Surat','Gujarat','Verified',0,0,0,0,0,'24AAAAA0000A1Z5',1,'ABCDE1234F','active',CURRENT_TIMESTAMP,'verified','test-tax-password')", (int)$id, (int)$id, (int)$id, $type)
            ],
            'SELECT name,business_name,gstin,gst_verified,pan,kyc_status FROM customers WHERE id = ' . (int)$id
        );
    }

    foreach ($responses as $response) {
        if ($response['status'] !== 200 || ($response['json']['success'] ?? false) !== true
            || ($response['json']['pan'] ?? '') !== 'ABCDE1234F'
            || ($response['json']['company_name'] ?? '') !== 'Updated Textile House'
            || ($response['json']['kyc_status'] ?? '') !== 'pending') return false;
        $row = $response['inspect'][0] ?? [];
        if (($row['name'] ?? '') !== 'Personal Contact' || ($row['business_name'] ?? '') !== 'Updated Textile House'
            || ($row['gstin'] ?? '') !== '24BBBBB1111B1Z6' || (int)($row['gst_verified'] ?? 1) !== 0
            || ($row['pan'] ?? '') !== 'ABCDE1234F' || ($row['kyc_status'] ?? '') !== 'pending') return false;
    }
    return count($responses) === 3;
});
run_test("Sec55.4z4b8: Tax save preserves both identifiers when callers update only the firm name", function() {
    $schema = "CREATE TABLE customers (
        id INTEGER PRIMARY KEY, name TEXT NOT NULL, business_name TEXT NULL, phone TEXT NOT NULL UNIQUE,
        email TEXT NULL, type TEXT NOT NULL, requested_trade_type TEXT NULL, city TEXT NULL, state TEXT NULL, tier TEXT NULL,
        credit_limit NUMERIC DEFAULT 0, outstanding_balance NUMERIC DEFAULT 0, total_orders INTEGER DEFAULT 0,
        lifetime_spend NUMERIC DEFAULT 0, commission_rate NUMERIC DEFAULT 0, gstin TEXT NULL,
        gst_verified INTEGER DEFAULT 0, pan TEXT NULL, status TEXT NOT NULL, created_at TEXT NULL,
        kyc_status TEXT NOT NULL DEFAULT 'unverified', password_hash TEXT NULL
    )";
    $response = invoke_endpoint(
        'api/wholesale.php',
        ['csrf_token' => 'tax-business-only-test', 'user' => ['id' => 321, 'type' => 'wholesale', 'status' => 'active']],
        [],
        ['action' => 'update_gst', 'csrf_token' => 'tax-business-only-test', 'company_name' => 'Renamed Textile House'],
        [],
        [
            'DROP TABLE customers',
            $schema,
            'DROP TABLE IF EXISTS addresses',
            "CREATE TABLE addresses (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER NOT NULL, address_line1 TEXT, address_line2 TEXT, city TEXT, state TEXT, pincode TEXT, address_type TEXT, is_default INTEGER DEFAULT 0)",
            "INSERT INTO customers (id,name,business_name,phone,email,type,city,state,tier,credit_limit,outstanding_balance,total_orders,lifetime_spend,commission_rate,gstin,gst_verified,pan,status,created_at,kyc_status,password_hash) VALUES (321,'Personal Contact','Old Textile House','9876500321','old-321@example.test','wholesale','Surat','Gujarat','Verified',0,0,0,0,0,'24AAAAA0000A1Z5',1,'ABCDE1234F','active',CURRENT_TIMESTAMP,'verified','test-tax-password')"
        ],
        'SELECT name,business_name,gstin,gst_verified,pan,kyc_status FROM customers WHERE id = 321'
    );
    $row = $response['inspect'][0] ?? [];
    return $response['status'] === 200
        && ($response['json']['success'] ?? false) === true
        && ($row['name'] ?? '') === 'Personal Contact'
        && ($row['business_name'] ?? '') === 'Renamed Textile House'
        && ($row['gstin'] ?? '') === '24AAAAA0000A1Z5'
        && (int)($row['gst_verified'] ?? 0) === 1
        && ($row['pan'] ?? '') === 'ABCDE1234F'
        && ($row['kyc_status'] ?? '') === 'pending';
});
run_test("Sec55.4z4c: Reseller portal rejects malformed customer selectors and contact fields", function() {
    $userId = invoke_endpoint('api/reseller.php', null, ['action' => 'get_dashboard', 'user_id' => ['1']]);
    $phone = invoke_endpoint('api/reseller.php', null, ['action' => 'get_dashboard', 'phone' => ['9876543210']]);
    $action = invoke_endpoint('api/reseller.php', null, ['action' => str_repeat('a', 61)]);
    return $userId['status'] === 400
        && ($userId['json']['error'] ?? '') === 'invalid_id'
        && $phone['status'] === 400
        && ($phone['json']['error'] ?? '') === 'invalid_field'
        && $action['status'] === 400
        && ($action['json']['error'] ?? '') === 'invalid_action';
});
run_test("Sec55.4z4c1: Wholesale, retailer, and reseller wallet APIs reject malformed INR amounts", function() {
    $cases = [
        ['api/wholesale.php', ['amount' => ['5000']]],
        ['api/retailer.php', ['amount' => '1e6']],
        ['api/reseller.php', ['amount' => 100000000.00]],
        ['api/wholesale.php', ['amount' => 10.999]],
    ];
    foreach ($cases as [$path, $amount]) {
        $post = array_merge(['action' => 'wallet_topup_request'], $amount);
        $res = invoke_endpoint($path, null, [], $post);
        if ($res['status'] !== 400 || ($res['json']['error'] ?? '') !== 'invalid_amount') return false;
    }
    require_once __DIR__ . '/../api/_b2b_helpers.php';
    return dt_b2b_is_valid_wallet_amount_input(5000)
        && dt_b2b_is_valid_wallet_amount_input(5000.5)
        && dt_b2b_is_valid_wallet_amount_input('99999999.99')
        && !dt_b2b_is_valid_wallet_amount_input('1e6')
        && !dt_b2b_is_valid_wallet_amount_input(10.999)
        && !dt_b2b_is_valid_wallet_amount_input(100000000)
        && !dt_b2b_is_valid_wallet_amount_input(['5000']);
});
run_test("Sec55.4z4c2: All B2B wallet top-up forms state the server's ₹5,000 minimum", function() {
    foreach (['wholesale', 'retailer', 'reseller'] as $portal) {
        $source = (string)file_get_contents(__DIR__ . '/../assets/js/' . $portal . '.js');
        if (!str_contains($source, 'amount < 5000') || !str_contains($source, '₹5,000')) return false;
    }
    return true;
});
run_test("Sec55.4z4d: B2B admin phone selectors and reseller profile updates use strict normalization", function() {
    $sources = [
        (string)file_get_contents(__DIR__ . '/../api/wholesale.php'),
        (string)file_get_contents(__DIR__ . '/../api/retailer.php'),
        (string)file_get_contents(__DIR__ . '/../api/reseller.php'),
    ];
    foreach ($sources as $source) {
        if (!str_contains($source, 'PhoneNumber::normalizeIndianMobile($phoneInput)')
            || !str_contains($source, 'PhoneNumber::sqlDigitsExpression(\'phone\')')
            || str_contains($source, 'substr($digits, -10)')) {
            return false;
        }
    }
    $reseller = $sources[2];
    $orders = (string)file_get_contents(__DIR__ . '/../api/orders.php');
    foreach (['retailer.php', 'wholesale.php', 'reseller.php'] as $page) {
        $pageSource = (string)file_get_contents(__DIR__ . '/../' . $page);
        if (!str_contains($pageSource, 'PhoneNumber::normalizeIndianMobile((string)$activeUserPhone)')
            || str_contains($pageSource, 'substr($activeUserPhoneDigits, -10)')) {
            return false;
        }
    }
    return str_contains($reseller, 'PhoneNumber::normalizeIndianMobile($phone)')
        && str_contains($reseller, '$phone = $normalizedPhone;')
        && str_contains($orders, 'PhoneNumber::normalizeIndianMobile($targetPhone)')
        && !str_contains($orders, 'substr($digits, -10)');
});
run_test("Sec55.4z5: Guest tracking and payment ownership use shared country-aware phone keys", function() {
    $orders = (string)file_get_contents(__DIR__ . '/../api/orders.php');
    $createPayment = (string)file_get_contents(__DIR__ . '/../api/payment/create_order.php');
    $verifyPayment = (string)file_get_contents(__DIR__ . '/../api/payment/verify.php');
    return str_contains($orders, 'PhoneNumber::ownershipKey')
        && str_contains($createPayment, 'PhoneNumber::ownershipKey')
        && str_contains($verifyPayment, 'PhoneNumber::ownershipKey')
        && !str_contains($createPayment, 'substr($digits, -10)')
        && !str_contains($verifyPayment, 'substr($digits, -10)');
});
run_test("Sec55.4z5a: Guest order tracking rejects malformed inputs before rate limiting", function() {
    $arrayOrder = invoke_endpoint('api/orders.php', null, ['order_number' => ['ORDER-1'], 'phone' => '9876543210']);
    $oversizedPhone = invoke_endpoint('api/orders.php', null, ['order_number' => 'ORDER-1', 'phone' => str_repeat('9', 41)]);
    $badFormat = invoke_endpoint('api/orders.php', null, ['order_number' => 'ORDER!1', 'phone' => '9876543210']);
    $source = (string)file_get_contents(__DIR__ . '/../api/orders.php');
    return $arrayOrder['status'] === 400
        && ($arrayOrder['json']['error'] ?? '') === 'invalid_tracking_input'
        && $oversizedPhone['status'] === 400
        && $badFormat['status'] === 400
        && strpos($source, '$validTrackingInput)') < strpos($source, "RateLimiter::enforce('guest_order_tracking_api'");
});
run_test("Sec55.4z6: Payment create, verify, and settings reject malformed field types", function() {
    $customerSession = ['csrf_token' => 'test-csrf'];
    $adminSession = ['csrf_token' => 'test-csrf', 'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $create = invoke_endpoint('api/payment/create_order.php', $customerSession, [], [
        'gateway' => ['razorpay'], 'order_number' => 'ORDER-1', 'csrf_token' => 'test-csrf'
    ]);
    $verify = invoke_endpoint('api/payment/verify.php', $customerSession, [], [
        'gateway' => 'razorpay', 'order_number' => 'ORDER-1', 'razorpay_signature' => ['bad'], 'csrf_token' => 'test-csrf'
    ]);
    $settings = invoke_endpoint('api/payment/admin_save.php', $adminSession, [], [
        'gateway_key' => ['razorpay'], 'csrf_token' => 'test-csrf'
    ]);
    return $create['status'] === 400 && ($create['json']['error'] ?? '') === 'invalid_field'
        && $verify['status'] === 400 && ($verify['json']['error'] ?? '') === 'invalid_field'
        && $settings['status'] === 400 && ($settings['json']['error'] ?? '') === 'invalid_field';
});
run_test("Sec55.4z7: API privileged shortcuts require a persisted admin session", function() {
    $files = ['payment/create_order.php', 'payment/verify.php', 'payments/upi_status.php', 'search.php', 'wishlist.php', 'download_product_media.php'];
    foreach ($files as $file) {
        $source = (string)file_get_contents(__DIR__ . '/../api/' . $file);
        if (!str_contains($source, 'dt_api_is_admin()') || str_contains($source, 'Auth::isAdminLoggedIn()')) return false;
    }
    $upiStatus = (string)file_get_contents(__DIR__ . '/../api/payments/upi_status.php');
    return str_contains($upiStatus, 'PhoneNumber::ownershipKey') && !str_contains($upiStatus, 'substr($digits, -10)');
});
run_test("Sec55.4z7a: Restricted admins cannot read customer orders or draft product media without module grants", function() {
    $unprivilegedStaff = ['admin_logged_in' => true, 'admin_user' => ['id' => 4, 'role' => 'staff']];
    $myOrders = invoke_endpoint('api/orders.php', $unprivilegedStaff, ['action' => 'my_orders', 'customer_id' => '5']);
    $orderDetails = invoke_endpoint('api/orders.php', $unprivilegedStaff, ['action' => 'details', 'order_id' => 'ORDER-RESTRICTED-1']);
    $mediaJson = invoke_endpoint('api/download_product_media.php', $unprivilegedStaff, ['mode' => 'json', 'id' => '1']);
    $mediaZip = invoke_endpoint('api/download_product_media.php', $unprivilegedStaff, ['mode' => 'zip', 'id' => '1']);
    $ordersViewer = ['admin_logged_in' => true, 'admin_user' => ['id' => 5, 'role' => 'support_staff']];
    $catalogExporter = ['admin_logged_in' => true, 'admin_user' => ['id' => 3, 'role' => 'catalog_staff']];
    $authorizedOrderLookup = invoke_endpoint('api/orders.php', $ordersViewer, ['action' => 'details', 'order_id' => 'ORDER-RESTRICTED-1']);
    $authorizedMediaLookup = invoke_endpoint('api/download_product_media.php', $catalogExporter, ['mode' => 'json', 'id' => '1']);
    $mediaSource = (string)file_get_contents(__DIR__ . '/../api/download_product_media.php');
    $guardSource = (string)file_get_contents(__DIR__ . '/../api/_guard.php');

    return $myOrders['status'] === 403 && ($myOrders['json']['error'] ?? '') === 'forbidden'
        && $orderDetails['status'] === 403 && ($orderDetails['json']['error'] ?? '') === 'forbidden'
        && $mediaJson['status'] === 403 && ($mediaJson['json']['error'] ?? '') === 'forbidden'
        && $mediaZip['status'] === 403 && ($mediaZip['json']['error'] ?? '') === 'forbidden'
        && $authorizedOrderLookup['status'] === 404
        && $authorizedMediaLookup['status'] === 404
        && str_contains($mediaSource, "dt_api_require_admin('export product media', 'products')")
        && str_contains($guardSource, "'download_product_media.php' => 'products'");
});
run_test("Sec55.4z7b: Admin product detail, listing, and search require products.view", function() {
    $unprivilegedStaff = ['admin_logged_in' => true, 'admin_user' => ['id' => 4, 'role' => 'staff']];
    $catalogViewer = ['admin_logged_in' => true, 'admin_user' => ['id' => 3, 'role' => 'catalog_staff']];
    $byId = invoke_endpoint('api/products.php', $unprivilegedStaff, ['id' => '1']);
    $bySku = invoke_endpoint('api/products.php', $unprivilegedStaff, ['sku' => 'DRAFT-1']);
    $list = invoke_endpoint('api/products.php', $unprivilegedStaff, ['limit' => '1']);
    $search = invoke_endpoint('api/search.php', $unprivilegedStaff, ['q' => 'draft']);
    $attributeSetup = [
        'CREATE TABLE product_attributes (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, type TEXT, values_json TEXT, status TEXT, created_at TEXT, updated_at TEXT)',
        "INSERT INTO product_attributes VALUES (1, 'Fabric', 'fabric', 'text', '[]', 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP), (2, 'Internal Grade', 'internal-grade', 'text', '[]', 'inactive', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)",
    ];
    $attributes = invoke_endpoint('api/attributes.php', $unprivilegedStaff, ['action' => 'list'], [], [], $attributeSetup);
    $authorizedProduct = invoke_endpoint('api/products.php', $catalogViewer, ['id' => '1']);
    $authorizedSearch = invoke_endpoint('api/search.php', $catalogViewer, ['q' => 'draft']);
    $authorizedAttributes = invoke_endpoint('api/attributes.php', $catalogViewer, ['action' => 'list'], [], [], $attributeSetup);
    $publicAttributes = invoke_endpoint('api/attributes.php', null, ['action' => 'list'], [], [], $attributeSetup);
    $guard = (string)file_get_contents(__DIR__ . '/../api/_guard.php');

    return $byId['status'] === 403 && ($byId['json']['error'] ?? '') === 'forbidden'
        && $bySku['status'] === 403 && ($bySku['json']['error'] ?? '') === 'forbidden'
        && $list['status'] === 403 && ($list['json']['error'] ?? '') === 'forbidden'
        && $search['status'] === 403 && ($search['json']['error'] ?? '') === 'forbidden'
        && $attributes['status'] === 403 && ($attributes['json']['error'] ?? '') === 'forbidden'
        && $authorizedProduct['status'] === 404
        && $authorizedSearch['status'] === 200
        && $authorizedAttributes['status'] === 200
        && (int)($authorizedAttributes['json']['count'] ?? 0) === 2
        && $publicAttributes['status'] === 200
        && (int)($publicAttributes['json']['count'] ?? 0) === 1
        && str_contains($guard, "'search.php' => 'products'");
});
run_test("Sec55.4z7c: Admin payment status and payment writes require payments grants", function() {
    $unprivilegedStaff = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 4, 'role' => 'staff'],
        'csrf_token' => 'restricted-payment-csrf',
    ];
    $status = invoke_endpoint('api/payments/upi_status.php', $unprivilegedStaff, ['order_number' => 'ORDER-1']);
    $create = invoke_endpoint('api/payment/create_order.php', $unprivilegedStaff, [], [
        'gateway' => 'razorpay', 'order_number' => 'ORDER-1', 'csrf_token' => 'restricted-payment-csrf',
    ]);
    $verify = invoke_endpoint('api/payment/verify.php', $unprivilegedStaff, [], [
        'gateway' => 'razorpay', 'order_number' => 'ORDER-1', 'csrf_token' => 'restricted-payment-csrf',
    ]);
    $paymentsAdmin = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'payments-admin-csrf',
    ];
    $authorizedStatus = invoke_endpoint('api/payments/upi_status.php', $paymentsAdmin, ['order_number' => 'ORDER-1']);
    $authorizedCreate = invoke_endpoint('api/payment/create_order.php', $paymentsAdmin, [], [
        'gateway' => 'razorpay', 'order_number' => 'ORDER-1', 'csrf_token' => 'payments-admin-csrf',
    ]);
    $authorizedVerify = invoke_endpoint('api/payment/verify.php', $paymentsAdmin, [], [
        'gateway' => 'razorpay', 'order_number' => 'ORDER-1', 'csrf_token' => 'payments-admin-csrf',
    ]);

    return $status['status'] === 403 && ($status['json']['error'] ?? '') === 'forbidden'
        && $create['status'] === 403 && ($create['json']['error'] ?? '') === 'forbidden'
        && $verify['status'] === 403 && ($verify['json']['error'] ?? '') === 'forbidden'
        && $authorizedStatus['status'] !== 403
        && $authorizedCreate['status'] !== 403
        && $authorizedVerify['status'] !== 403;
});
run_test("Sec55.4z8: UPI status polling rejects malformed and oversized order numbers", function() {
    $malformed = invoke_endpoint('api/payments/upi_status.php', null, ['order_number' => ['ORDER-1']]);
    $oversized = invoke_endpoint('api/payments/upi_status.php', null, ['order_number' => str_repeat('A', 101)]);
    return $malformed['status'] === 400
        && ($malformed['json']['error'] ?? '') === 'invalid_order_number'
        && $oversized['status'] === 400;
});
run_test("Sec55.4z9: Product media download rejects malformed query parameter shapes", function() {
    $arrayId = invoke_endpoint('api/download_product_media.php', null, ['id' => ['1']]);
    $arrayMode = invoke_endpoint('api/download_product_media.php', null, ['mode' => ['json']]);
    $longSku = invoke_endpoint('api/download_product_media.php', null, ['sku' => str_repeat('S', 129)]);
    return $arrayId['status'] === 400
        && ($arrayId['json']['error'] ?? '') === 'invalid_query'
        && $arrayMode['status'] === 400
        && $longSku['status'] === 400;
});
run_test("Sec55.4z9a: Product media download is read-only and accepts GET only", function() {
    $post = invoke_endpoint('api/download_product_media.php', null, [], ['id' => '1']);
    return $post['status'] === 405
        && ($post['json']['error'] ?? '') === 'method_not_allowed'
        && str_contains((string)file_get_contents(__DIR__ . '/../api/download_product_media.php'), "header('Allow: GET')");
});
run_test("Sec55.4z9b: Product media details use canonical saved WhatsApp settings", function() {
    $source = (string)file_get_contents(__DIR__ . '/../api/download_product_media.php');
    return str_contains($source, 'PublicContactSettings::loadWhatsApp')
        && !str_contains($source, 'setting_key')
        && !str_contains($source, 'setting_value');
});
run_test("Sec55.4z10: Order detail lookup rejects malformed and oversized identifiers", function() {
    $malformed = invoke_endpoint('api/orders.php', null, ['action' => 'details', 'order_id' => ['ORDER-1']]);
    $oversized = invoke_endpoint('api/orders.php', null, ['action' => 'details', 'order_id' => str_repeat('O', 101)]);
    return $malformed['status'] === 400
        && ($malformed['json']['error'] ?? '') === 'invalid_order_id'
        && $oversized['status'] === 400;
});
run_test("Sec55.4z11: Wishlist rejects malformed product, variant, and customer IDs", function() {
    $product = invoke_endpoint('api/wishlist.php', null, ['action' => 'view', 'product_id' => ['1']]);
    $customer = invoke_endpoint('api/wishlist.php', null, ['action' => 'view', 'customer_id' => ['1']]);
    return $product['status'] === 400
        && ($product['json']['error'] ?? '') === 'invalid_id'
        && $customer['status'] === 400;
});
run_test("Sec55.4z12: Customer list rejects malformed ID and text filters", function() {
    $id = invoke_endpoint('api/customers.php', null, ['id' => ['1']]);
    $type = invoke_endpoint('api/customers.php', null, ['type' => ['wholesale']]);
    $search = invoke_endpoint('api/customers.php', null, ['search' => str_repeat('x', 121)]);
    return $id['status'] === 400
        && ($id['json']['error'] ?? '') === 'invalid_query'
        && $type['status'] === 400
        && $search['status'] === 400;
});
run_test("Sec55.4z13: Public coupon validation rejects malformed input values", function() {
    $code = invoke_endpoint('api/coupons.php', null, ['action' => 'validate', 'code' => ['SAVE10']]);
    $subtotal = invoke_endpoint('api/coupons.php', null, ['action' => 'validate', 'code' => 'SAVE10', 'subtotal' => ['100']]);
    $customer = invoke_endpoint('api/coupons.php', null, ['action' => 'validate', 'code' => 'SAVE10', 'customer_id' => ['1']]);
    return $code['status'] === 400
        && ($code['json']['error'] ?? '') === 'invalid_coupon_request'
        && $subtotal['status'] === 400
        && $customer['status'] === 400;
});
run_test("Sec55.4z13a: Coupon previews derive logged-in role and redemption identity from the saved account", function() {
    $setupSql = [
        "CREATE TABLE coupons (id INTEGER PRIMARY KEY, code TEXT NOT NULL, title TEXT DEFAULT '', discount_type TEXT NOT NULL, discount_value REAL NOT NULL, min_order_value REAL DEFAULT 0, min_order_amount REAL DEFAULT 0, max_discount REAL DEFAULT 0, usage_limit INTEGER DEFAULT 0, used_count INTEGER DEFAULT 0, times_used INTEGER DEFAULT 0, per_user_limit INTEGER DEFAULT 0, channel TEXT DEFAULT 'all', status TEXT DEFAULT 'active', starts_at TEXT NULL, expires_at TEXT NULL)",
        "CREATE TABLE coupon_usages (id INTEGER PRIMARY KEY, coupon_id INTEGER NULL, coupon_code TEXT NOT NULL, order_id INTEGER NULL, order_number TEXT NULL, customer_id INTEGER NULL, customer_phone TEXT NULL, customer_name TEXT NULL, order_subtotal REAL DEFAULT 0, discount_amount REAL DEFAULT 0, channel TEXT DEFAULT 'customer', created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
        "INSERT INTO coupons (id,code,title,discount_type,discount_value,min_order_value,max_discount,usage_limit,per_user_limit,channel,status) VALUES (1,'TRADEONLY','Trade only','percentage',10,0,100,100,0,'wholesaler','active'),(2,'ONEUSE','One use','percentage',10,0,100,100,1,'all','active')",
        "INSERT INTO coupon_usages (id,coupon_code,customer_id,customer_phone) VALUES (1,'ONEUSE',1,'919100000001')"
    ];
    $query = ['action' => 'validate', 'code' => 'TRADEONLY', 'subtotal' => '1000', 'channel' => 'wholesale', 'customer_id' => '1', 'phone' => '919100000001'];
    $guestSpoof = invoke_endpoint('api/coupons.php', null, $query, [], [], $setupSql);
    $retailSpoof = invoke_endpoint('api/coupons.php', ['user' => ['id' => 2, 'name' => 'Retail Test', 'type' => 'retail']], $query, [], [], $setupSql);
    $wholesaleSpoof = invoke_endpoint('api/coupons.php', ['user' => ['id' => 1, 'name' => 'Wholesale Test', 'type' => 'wholesale']], array_merge($query, ['channel' => 'customer', 'customer_id' => '2', 'phone' => '919100000002']), [], [], $setupSql);
    $identitySpoof = invoke_endpoint('api/coupons.php', ['user' => ['id' => 1, 'name' => 'Wholesale Test', 'type' => 'wholesale']], array_merge($query, ['code' => 'ONEUSE', 'channel' => 'customer', 'customer_id' => '2', 'phone' => '919100000002']), [], [], $setupSql);
    return $guestSpoof['status'] === 200
        && ($guestSpoof['json']['success'] ?? true) === false
        && $retailSpoof['status'] === 200
        && ($retailSpoof['json']['success'] ?? true) === false
        && $wholesaleSpoof['status'] === 200
        && ($wholesaleSpoof['json']['success'] ?? false) === true
        && $identitySpoof['status'] === 200
        && ($identitySpoof['json']['success'] ?? true) === false
        && str_contains(strtolower((string)($identitySpoof['json']['message'] ?? '')), 'maximum allowed times');
});
run_test("Sec55.4z14: Coupon admin actions reject malformed field types", function() {
    $create = invoke_endpoint('api/coupons.php', null, [], ['action' => 'create', 'title' => ['Bad']]);
    $exponentMoney = invoke_endpoint('api/coupons.php', null, [], ['action' => 'create', 'discount_value' => '1e2']);
    $overPrecisionMoney = invoke_endpoint('api/coupons.php', null, [], ['action' => 'create', 'discount_value' => '12.345']);
    $overflowMoney = invoke_endpoint('api/coupons.php', null, [], ['action' => 'create', 'min_order_value' => '100000000.00']);
    $update = invoke_endpoint('api/coupons.php', null, [], ['action' => 'update', 'id' => ['1']]);
    $delete = invoke_endpoint('api/coupons.php', null, [], ['action' => 'delete', 'id' => ['1']]);
    $list = invoke_endpoint('api/coupons.php', null, ['action' => 'get_all', 'status' => ['active']]);
    return $create['status'] === 400
        && ($create['json']['error'] ?? '') === 'invalid_field'
        && $exponentMoney['status'] === 400 && ($exponentMoney['json']['field'] ?? '') === 'discount_value'
        && $overPrecisionMoney['status'] === 400 && ($overPrecisionMoney['json']['field'] ?? '') === 'discount_value'
        && $overflowMoney['status'] === 400 && ($overflowMoney['json']['field'] ?? '') === 'min_order_value'
        && $update['status'] === 400
        && $delete['status'] === 400
        && $list['status'] === 400;
});
run_test("Sec55.4z14f: Coupon list filters reject unsupported enums and accept supported or empty filters", function() {
    $invalidStatus = invoke_endpoint('api/coupons.php', null, ['action' => 'get_all', 'status' => 'paused']);
    $invalidChannel = invoke_endpoint('api/coupons.php', null, ['action' => 'get_all', 'channel' => 'affiliate']);
    $validFilters = invoke_endpoint('api/coupons.php', null, ['action' => 'get_all', 'status' => 'ACTIVE', 'channel' => 'RETAILER']);
    $emptyFilters = invoke_endpoint('api/coupons.php', null, ['action' => 'get_all', 'status' => '', 'channel' => '']);
    return $invalidStatus['status'] === 400
        && ($invalidStatus['json']['error'] ?? '') === 'invalid_filter'
        && ($invalidStatus['json']['field'] ?? '') === 'status'
        && $invalidChannel['status'] === 400
        && ($invalidChannel['json']['error'] ?? '') === 'invalid_filter'
        && ($invalidChannel['json']['field'] ?? '') === 'channel'
        && $validFilters['status'] === 401
        && $emptyFilters['status'] === 401;
});
run_test("Sec55.4z14a: Coupon actions require their intended HTTP methods", function() {
    $createGet = invoke_endpoint('api/coupons.php', null, ['action' => 'create', 'code' => 'SAVE10']);
    $deleteGet = invoke_endpoint('api/coupons.php', null, ['action' => 'delete', 'id' => '1']);
    $validatePost = invoke_endpoint('api/coupons.php', null, [], ['action' => 'validate', 'code' => 'SAVE10']);
    return $createGet['status'] === 405
        && $deleteGet['status'] === 405
        && $validatePost['status'] === 405
        && ($createGet['json']['error'] ?? '') === 'method_not_allowed';
});
run_test("Sec55.4z14b: Coupon actions use granular permissions and create does not overwrite codes", function() {
    $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
    $oldGet = $_GET ?? [];
    $oldPost = $_POST ?? [];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET = [];
    $_POST = [];
    $actionMapping = dt_api_permission_action('create coupons') === 'create'
        && dt_api_permission_action('edit coupons') === 'edit'
        && dt_api_permission_action('delete coupons') === 'delete';
    if ($oldMethod === null) unset($_SERVER['REQUEST_METHOD']); else $_SERVER['REQUEST_METHOD'] = $oldMethod;
    $_GET = $oldGet;
    $_POST = $oldPost;
    $couponApi = (string)file_get_contents(__DIR__ . '/../api/coupons.php');
    return $actionMapping
        && str_contains($couponApi, 'duplicate_coupon_code')
        && !str_contains($couponApi, 'ON DUPLICATE KEY UPDATE');
});
run_test("Sec55.4z14c: Coupon delete rolls back when its audit record cannot be written", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => 'coupon-delete-csrf'];
    $fixture = [
        "CREATE TABLE coupons (id INTEGER PRIMARY KEY, code TEXT NOT NULL)",
        "INSERT INTO coupons (id, code) VALUES (1, 'SAVE10')",
        "CREATE TABLE coupon_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, coupon_id INTEGER, coupon_code TEXT NOT NULL, action TEXT NOT NULL, actor TEXT, ip_address TEXT, details TEXT)",
        "CREATE TRIGGER reject_coupon_audit BEFORE INSERT ON coupon_audit_logs BEGIN SELECT RAISE(FAIL, 'audit rejected'); END"
    ];
    $failedAudit = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'delete', 'id' => '1', 'csrf_token' => 'coupon-delete-csrf'
    ], [], $fixture, "SELECT (SELECT COUNT(*) FROM coupons WHERE id = 1) AS coupon_count, (SELECT COUNT(*) FROM coupon_audit_logs WHERE coupon_id = 1 AND action = 'deleted') AS audit_count");

    $successFixture = array_slice($fixture, 0, 3);
    $successfulDelete = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'delete', 'id' => '1', 'csrf_token' => 'coupon-delete-csrf'
    ], [], $successFixture, "SELECT (SELECT COUNT(*) FROM coupons WHERE id = 1) AS coupon_count, (SELECT COUNT(*) FROM coupon_audit_logs WHERE coupon_id = 1 AND action = 'deleted') AS audit_count");

    return $failedAudit['status'] === 503
        && ($failedAudit['json']['error'] ?? '') === 'coupon_delete_unavailable'
        && (int)($failedAudit['inspect'][0]['coupon_count'] ?? -1) === 1
        && (int)($failedAudit['inspect'][0]['audit_count'] ?? -1) === 0
        && $successfulDelete['status'] === 200
        && ($successfulDelete['json']['success'] ?? false) === true
        && (int)($successfulDelete['inspect'][0]['coupon_count'] ?? -1) === 0
        && (int)($successfulDelete['inspect'][0]['audit_count'] ?? -1) === 1;
});
run_test("Sec55.4z14d: Coupon creation defaults per-customer limit to unlimited and edit saves all rule fields", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => 'coupon-edit-csrf'];
    $schema = [
        "CREATE TABLE coupons (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE, title TEXT, discount_type TEXT, discount_value REAL, min_order_value REAL, min_order_amount REAL, max_discount REAL, usage_limit INTEGER, used_count INTEGER DEFAULT 0, per_user_limit INTEGER DEFAULT 0, channel TEXT, starts_at TEXT, expires_at TEXT, status TEXT)",
        "CREATE TABLE coupon_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, coupon_id INTEGER, coupon_code TEXT NOT NULL, action TEXT NOT NULL, actor TEXT, ip_address TEXT, details TEXT)",
    ];
    $created = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'create', 'csrf_token' => 'coupon-edit-csrf', 'code' => 'OPENLIMIT', 'discount_value' => '15',
        'usage_limit' => '50', 'starts_at' => '2026-12-19 00:00:00', 'expires_at' => '2027-03-19 23:59:59',
    ], [], $schema, 'SELECT coupons.per_user_limit, coupon_audit_logs.action AS audit_action FROM coupons LEFT JOIN coupon_audit_logs ON coupon_audit_logs.coupon_id = coupons.id WHERE coupons.code = \'OPENLIMIT\'');
    $seed = array_merge($schema, [
        "INSERT INTO coupons (id,code,title,discount_type,discount_value,min_order_value,min_order_amount,max_discount,usage_limit,used_count,per_user_limit,channel,starts_at,expires_at,status) VALUES (1,'EDITME','Before','percentage',10,100,100,200,300,4,0,'customer','2026-12-01 00:00:00','2027-01-31 23:59:59','inactive')",
    ]);
    $updated = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'update', 'csrf_token' => 'coupon-edit-csrf', 'id' => '1', 'title' => 'After', 'status' => 'active',
        'discount_type' => 'flat', 'discount_value' => '250', 'min_order_value' => '1200', 'max_discount' => '250',
        'usage_limit' => '80', 'per_user_limit' => '2', 'channel' => 'wholesaler',
        'starts_at' => '2026-12-20 00:00:00', 'expires_at' => '2027-06-30 23:59:59',
    ], [], $seed, 'SELECT title,status,discount_type,discount_value,min_order_value,max_discount,usage_limit,per_user_limit,channel,starts_at,expires_at FROM coupons WHERE id = 1');
    $row = $updated['inspect'][0] ?? [];
    return $created['status'] === 200 && (int)($created['inspect'][0]['per_user_limit'] ?? -1) === 0 && ($created['inspect'][0]['audit_action'] ?? '') === 'created'
        && $updated['status'] === 200 && ($updated['json']['success'] ?? false) === true
        && ($row['title'] ?? '') === 'After' && ($row['status'] ?? '') === 'active'
        && ($row['discount_type'] ?? '') === 'flat' && (float)($row['discount_value'] ?? 0) === 250.0
        && (float)($row['min_order_value'] ?? 0) === 1200.0 && (float)($row['max_discount'] ?? 0) === 250.0
        && (int)($row['usage_limit'] ?? -1) === 80 && (int)($row['per_user_limit'] ?? -1) === 2
        && ($row['channel'] ?? '') === 'wholesaler' && ($row['expires_at'] ?? '') === '2027-06-30 23:59:59';
});
run_test("Sec55.4z14e: Coupon create and edit roll back when audit persistence fails", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'], 'csrf_token' => 'coupon-write-audit-csrf'];
    $schema = [
        "CREATE TABLE coupons (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL UNIQUE, title TEXT, discount_type TEXT, discount_value REAL, min_order_value REAL, min_order_amount REAL, max_discount REAL, usage_limit INTEGER, used_count INTEGER DEFAULT 0, per_user_limit INTEGER DEFAULT 0, channel TEXT, starts_at TEXT, expires_at TEXT, status TEXT)",
        "CREATE TABLE coupon_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, coupon_id INTEGER, coupon_code TEXT NOT NULL, action TEXT NOT NULL, actor TEXT, ip_address TEXT, details TEXT)",
        "INSERT INTO coupons (id,code,title,discount_type,discount_value,min_order_value,min_order_amount,max_discount,usage_limit,used_count,per_user_limit,channel,starts_at,expires_at,status) VALUES (1,'AUDITME','Before','percentage',10,100,100,0,100,0,0,'all','2026-12-01 00:00:00',NULL,'inactive')",
    ];
    $rejectCreate = array_merge($schema, ["CREATE TRIGGER reject_coupon_create_audit BEFORE INSERT ON coupon_audit_logs WHEN NEW.action = 'created' BEGIN SELECT RAISE(FAIL, 'audit rejected'); END"]);
    $create = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'create', 'csrf_token' => 'coupon-write-audit-csrf', 'code' => 'NOAUDIT', 'discount_value' => '10',
    ], [], $rejectCreate, 'SELECT COUNT(*) AS coupon_count FROM coupons WHERE code = \'NOAUDIT\'');
    $rejectUpdate = array_merge($schema, ["CREATE TRIGGER reject_coupon_update_audit BEFORE INSERT ON coupon_audit_logs WHEN NEW.action = 'updated' BEGIN SELECT RAISE(FAIL, 'audit rejected'); END"]);
    $update = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'update', 'csrf_token' => 'coupon-write-audit-csrf', 'id' => '1', 'title' => 'Changed', 'status' => 'active',
    ], [], $rejectUpdate, 'SELECT title,status FROM coupons WHERE id = 1');
    $duplicate = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'create', 'csrf_token' => 'coupon-write-audit-csrf', 'code' => 'AUDITME', 'discount_value' => '10',
    ], [], $schema, 'SELECT COUNT(*) AS coupon_count FROM coupons WHERE code = \'AUDITME\'');
    $rejectExtend = array_merge($schema, ["CREATE TRIGGER reject_coupon_extend_audit BEFORE INSERT ON coupon_audit_logs WHEN NEW.action = 'extended' BEGIN SELECT RAISE(FAIL, 'audit rejected'); END"]);
    $extend = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'extend', 'csrf_token' => 'coupon-write-audit-csrf', 'id' => '1', 'days' => '30', 'add_limit' => '500',
    ], [], $rejectExtend, 'SELECT status,usage_limit,expires_at FROM coupons WHERE id = 1');
    $extended = invoke_endpoint('api/coupons.php', $admin, [], [
        'action' => 'extend', 'csrf_token' => 'coupon-write-audit-csrf', 'id' => '1', 'days' => '30', 'add_limit' => '500',
    ], [], $schema, 'SELECT coupons.status,coupons.usage_limit,coupons.expires_at,coupon_audit_logs.action AS audit_action FROM coupons LEFT JOIN coupon_audit_logs ON coupon_audit_logs.coupon_id = coupons.id WHERE coupons.id = 1');
    return $create['status'] === 503 && ($create['json']['error'] ?? '') === 'coupon_write_unavailable'
        && (int)($create['inspect'][0]['coupon_count'] ?? -1) === 0
        && $update['status'] === 503 && ($update['json']['error'] ?? '') === 'coupon_write_unavailable'
        && ($update['inspect'][0]['title'] ?? '') === 'Before' && ($update['inspect'][0]['status'] ?? '') === 'inactive'
        && $duplicate['status'] === 409 && ($duplicate['json']['error'] ?? '') === 'duplicate_coupon_code'
        && (int)($duplicate['inspect'][0]['coupon_count'] ?? -1) === 1
        && $extend['status'] === 503 && ($extend['json']['error'] ?? '') === 'coupon_write_unavailable'
        && ($extend['inspect'][0]['status'] ?? '') === 'inactive' && (int)($extend['inspect'][0]['usage_limit'] ?? -1) === 100
        && ($extend['inspect'][0]['expires_at'] ?? null) === null
        && $extended['status'] === 200 && ($extended['json']['success'] ?? false) === true
        && ($extended['inspect'][0]['status'] ?? '') === 'active' && (int)($extended['inspect'][0]['usage_limit'] ?? -1) === 600
        && ($extended['inspect'][0]['expires_at'] ?? '') !== '' && ($extended['inspect'][0]['audit_action'] ?? '') === 'extended';
});
run_test("Sec55.4z15: Review API rejects malformed IDs, pagination, and filters", function() {
    $id = invoke_endpoint('api/reviews.php', null, ['action' => 'inspect', 'id' => ['1']]);
    $limit = invoke_endpoint('api/reviews.php', null, ['action' => 'audit', 'limit' => ['50']]);
    $search = invoke_endpoint('api/reviews.php', null, ['action' => 'list', 'search' => str_repeat('r', 201)]);
    return $id['status'] === 400
        && ($id['json']['error'] ?? '') === 'invalid_query'
        && $limit['status'] === 400
        && $search['status'] === 400;
});
run_test("Sec55.4z16: Review mutations reject malformed IDs, text, actions, and batch lists", function() {
    $id = invoke_endpoint('api/reviews.php', null, [], ['action' => 'approve', 'id' => ['1']]);
    $title = invoke_endpoint('api/reviews.php', null, [], ['title' => ['Bad']]);
    $action = invoke_endpoint('api/reviews.php', null, [], ['action' => ['delete']]);
    $unknown = invoke_endpoint('api/reviews.php', null, [], ['action' => 'purge_all']);
    $ids = invoke_endpoint('api/reviews.php', null, [], ['action' => 'batch_approve', 'ids' => [['1'], '2']]);
    return $id['status'] === 400 && ($id['json']['error'] ?? '') === 'invalid_id'
        && $title['status'] === 400 && ($title['json']['error'] ?? '') === 'invalid_field'
        && $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $unknown['status'] === 400 && ($unknown['json']['error'] ?? '') === 'invalid_action'
        && $ids['status'] === 400 && ($ids['json']['error'] ?? '') === 'invalid_ids';
});
run_test("Sec55.4z17: Wishlist API rejects unsupported and oversized actions", function() {
    $unknown = invoke_endpoint('api/wishlist.php', null, ['action' => 'export_all']);
    $oversized = invoke_endpoint('api/wishlist.php', null, ['action' => str_repeat('a', 21)]);
    $array = invoke_endpoint('api/wishlist.php', null, ['action' => ['clear']]);
    return $unknown['status'] === 400 && ($unknown['json']['error'] ?? '') === 'invalid_action'
        && $oversized['status'] === 400 && ($oversized['json']['error'] ?? '') === 'invalid_action'
        && $array['status'] === 400 && ($array['json']['error'] ?? '') === 'invalid_action';
});
run_test("Sec55.4aa: Customer RMA creation requires session ownership, delivered order, CSRF, and prevents duplicate open claims", function() {
    $api = file_get_contents(__DIR__ . '/../api/returns.php');
    $account = file_get_contents(__DIR__ . '/../account.php');
    $orders = file_get_contents(__DIR__ . '/../src/OrderManager.php');
    $returnsPage = file_get_contents(__DIR__ . '/../admin/orders/returns.php');
    $anonymous = invoke_endpoint('api/returns.php', null, [], ['action' => 'create', 'order_number' => 'ORDER-1']);
    $cancelledDivergence = invoke_endpoint('api/returns.php', [
        'user' => ['id' => 1, 'type' => 'wholesale', 'name' => 'Wholesale Test', 'phone' => '919100000001'],
        'csrf_token' => 'test-csrf',
    ], [], [
        'action' => 'create', 'csrf_token' => 'test-csrf', 'order_number' => 'ORDER-DUAL-CANCEL',
        'return_type' => 'refund', 'reason' => 'fabric_defect', 'reason_details' => 'Cancelled order return test',
    ], [], [
        "CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, customer_id INTEGER, customer_name TEXT, customer_phone TEXT, fulfillment_status TEXT, order_status TEXT, total_amount REAL)",
        "INSERT INTO orders VALUES (71, 'ORDER-DUAL-CANCEL', 1, 'Wholesale Test', '919100000001', 'delivered', 'cancelled', 1000)",
        "CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, quantity INTEGER)",
        "INSERT INTO order_items VALUES (1, 71, 1)",
        "CREATE TABLE order_returns (id INTEGER PRIMARY KEY AUTOINCREMENT, return_number TEXT, order_id INTEGER, order_number TEXT, customer_id INTEGER, customer_name TEXT, customer_phone TEXT, return_type TEXT, reason TEXT, reason_details TEXT, status TEXT, items_count INTEGER, refund_amount REAL)",
    ], 'SELECT COUNT(*) AS count FROM order_returns');
    return $anonymous['status'] === 401
        && str_contains($api, '$customerId = (int)($customer[\'id\'] ?? 0)')
        && str_contains($api, 'AND customer_id = ?')
        && str_contains($api, '$fulfillment !== \'delivered\'')
        && str_contains($api, 'A return request is already open for this order.')
        && str_contains($api, "COALESCE(status, 'requested') <> 'rejected'")
        && str_contains($api, 'resolved refunds/replacements must also block a')
        && !str_contains($api, "NOT IN ('rejected', 'refunded', 'replaced')")
        && str_contains($api, "'action' => 'return_requested'")
        && str_contains($api, "'entity_type' => 'order_return'")
        && str_contains($api, 'This order has no returnable line items recorded.')
        && str_contains($api, 'is_string($rawOrderNumber)')
        && str_contains($api, '$detailsLength < 5 || $detailsLength > 1500')
        && str_contains($api, "\$orderStatus = strtolower(trim((string)(\$order['order_status'] ?? '')))")
        && str_contains($api, "\$isCancelled || \$fulfillment !== 'delivered'")
        && $cancelledDivergence['status'] === 404
        && ($cancelledDivergence['inspect'][0]['count'] ?? -1) === 0
        && str_contains($api, 'dt_api_require_csrf($payload[\'csrf_token\'] ?? null, $payload)')
        && str_contains($account, "'X-CSRF-Token': sessionData.csrf_token")
        && str_contains($account, 'This form does not upload photos or videos.')
        && str_contains($account, 'This request does not select order lines.')
        && str_contains($account, '/terms.php#terms-4')
        && str_contains($returnsPage, 'affected items not individually recorded')
        && !str_contains($account, 'value="customer_cancelled"')
        && str_contains($orders, "FROM order_returns WHERE order_id = ? ORDER BY id DESC LIMIT 1")
        && str_contains($orders, 'courier_partner, awb_number')
        && str_contains($orders, 'customer_message, created_at')
        && str_contains($orders, 'SELECT return_number, return_type, status, courier_partner, awb_number, created_at FROM order_returns')
        && str_contains($account, 'Saved reverse shipment reference:')
        && str_contains($account, 'escapeCustomerOrderAttribute(returnAwb)')
        && str_contains($account, 'Return decision:')
        && str_contains($account, 'escapeCustomerOrderAttribute(returnCustomerMessage)')
        && str_contains($account, 'ord.return_request');
});

run_test("Sec55.4a: Admin security log export blocks unauthenticated access", function() {
    $res = invoke_endpoint('api/admin_security.php', null, ['action' => 'export_logs', 'type' => 'login']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.4b: Admin security mutations require CSRF", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $res = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'create_user']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.4b1: Signed-in Super Admin cannot deactivate its own account", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $res = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'toggle_user_status', 'id' => '1', 'csrf_token' => 'test-csrf']);
    return $res['status'] === 409 && ($res['json']['error'] ?? '') === 'self_deactivation';
});

run_test("Sec55.4b2: Signed-in Super Admin cannot demote its own account", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $res = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'update_user', 'id' => '1', 'name' => 'Owner', 'email' => 'owner@example.test', 'role' => 'admin', 'csrf_token' => 'test-csrf']);
    return $res['status'] === 409 && ($res['json']['error'] ?? '') === 'self_role_change';
});

run_test("Sec55.4b3: Session revocation accepts bounded record IDs and rejects malformed references", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $invalidArray = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'revoke_session', 'session_record_id' => ['1'], 'csrf_token' => 'test-csrf']);
    $overlongToken = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'revoke_session', 'session_id' => str_repeat('x', 129), 'csrf_token' => 'test-csrf']);
    $missingRecord = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'revoke_session', 'session_record_id' => '999', 'csrf_token' => 'test-csrf']);
    return $invalidArray['status'] === 400
        && ($invalidArray['json']['error'] ?? '') === 'invalid_session_reference'
        && $overlongToken['status'] === 400
        && ($overlongToken['json']['error'] ?? '') === 'invalid_session_reference'
        && $missingRecord['status'] === 404;
});

run_test("Sec55.4b4: Admin security binds session revocation and read actions to HTTP methods", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $getRevokeAll = invoke_endpoint('api/admin_security.php', $superAdmin, ['action' => 'revoke_all_other_sessions']);
    $postSessions = invoke_endpoint('api/admin_security.php', $superAdmin, [], ['action' => 'sessions']);
    $getCreate = invoke_endpoint('api/admin_security.php', $superAdmin, ['action' => 'create_user']);
    $postRevokeMissingCsrf = invoke_endpoint('api/admin_security.php', $superAdmin, [], ['action' => 'revoke_all_other_sessions']);
    return $getRevokeAll['status'] === 405
        && ($getRevokeAll['json']['error'] ?? '') === 'method_not_allowed'
        && $postSessions['status'] === 405
        && ($postSessions['json']['error'] ?? '') === 'method_not_allowed'
        && $getCreate['status'] === 405
        && ($getCreate['json']['error'] ?? '') === 'method_not_allowed'
        && $postRevokeMissingCsrf['status'] === 403
        && ($postRevokeMissingCsrf['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.4c: Legacy admin-user mutations require CSRF", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $res = invoke_endpoint('api/users.php', $session, [], ['action' => 'create']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.4d: Admin security API does not allow wildcard CORS", function() {
    $source = file_get_contents(__DIR__ . '/../api/admin_security.php');
    return is_string($source) && !str_contains($source, "Access-Control-Allow-Origin: *");
});

run_test("Sec55.4e: Regular admins cannot read staff session records", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin']];
    $res = invoke_endpoint('api/admin_security.php', $session, ['action' => 'sessions']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4f: Regular admins cannot export login records", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin']];
    $res = invoke_endpoint('api/admin_security.php', $session, ['action' => 'export_logs', 'type' => 'login']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4f0: Admin security export and role filters reject array values", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $exportType = invoke_endpoint('api/admin_security.php', $session, ['action' => 'export_logs', 'type' => ['events']]);
    $category = invoke_endpoint('api/admin_security.php', $session, ['action' => 'export_logs', 'type' => 'events', 'category' => ['security']]);
    $role = invoke_endpoint('api/admin_security.php', $session, ['action' => 'role_permissions', 'role' => ['admin']]);
    return $exportType['status'] === 400
        && ($exportType['json']['error'] ?? '') === 'invalid_query'
        && $category['status'] === 400
        && $role['status'] === 400;
});

run_test("Sec55.4f0a: Public content API rejects malformed query filters", function() {
    $placement = invoke_endpoint('api/content.php', null, ['action' => 'banners', 'placement' => ['hero']]);
    $slug = invoke_endpoint('api/content.php', null, ['action' => 'collections', 'slug' => ['summer']]);
    $phone = invoke_endpoint('api/content.php', null, ['action' => 'share_template', 'phone' => str_repeat('9', 41)]);
    return $placement['status'] === 400
        && ($placement['json']['error'] ?? '') === 'invalid_query'
        && $slug['status'] === 400
        && $phone['status'] === 400;
});

run_test("Sec55.4f1: Role-permission reads reject unknown role slugs", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $res = invoke_endpoint('api/admin_security.php', $session, ['action' => 'role_permissions', 'role' => 'unexpected']);
    return $res['status'] === 400 && ($res['json']['error'] ?? '') === 'invalid_role';
});

run_test("Sec55.4f1a: Role-permission saves reject malformed, oversized, and immutable matrices", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $list = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'save_permissions', 'role' => 'manager', 'permissions' => '[]', 'csrf_token' => 'test-csrf']);
    $missing = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'save_permissions', 'role' => 'manager', 'csrf_token' => 'test-csrf']);
    $oversized = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'save_permissions', 'role' => 'manager', 'permissions' => str_repeat(' ', 16385), 'csrf_token' => 'test-csrf']);
    $immutable = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'save_permissions', 'role' => 'super_admin', 'permissions' => '{}', 'csrf_token' => 'test-csrf']);
    $badGrant = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'save_permissions', 'role' => 'manager', 'permissions' => '{"unknown_module":["view"]}', 'csrf_token' => 'test-csrf']);
    return $list['status'] === 400
        && ($list['json']['error'] ?? '') === 'invalid_permission_matrix'
        && $missing['status'] === 400
        && ($missing['json']['error'] ?? '') === 'invalid_permission_matrix'
        && $oversized['status'] === 400
        && ($oversized['json']['error'] ?? '') === 'invalid_permission_matrix'
        && $immutable['status'] === 409
        && ($immutable['json']['error'] ?? '') === 'immutable_role'
        && $badGrant['status'] === 400
        && ($badGrant['json']['error'] ?? '') === 'invalid_permission_matrix';
});

run_test("Sec55.4f1b: Role-permission saves accept valid and explicitly empty matrices", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $valid = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'save_permissions', 'role' => 'manager', 'permissions' => '{"orders":["view"]}', 'csrf_token' => 'test-csrf']);
    $empty = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'save_permissions', 'role' => 'manager', 'permissions' => '{}', 'csrf_token' => 'test-csrf']);
    return $valid['status'] === 200
        && ($valid['json']['success'] ?? false) === true
        && ($valid['json']['count'] ?? -1) === 1
        && $empty['status'] === 200
        && ($empty['json']['success'] ?? false) === true
        && ($empty['json']['count'] ?? -1) === 0;
});
run_test("Sec55.4f1c: Role-permission updates roll back when their security event is rejected", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $res = invoke_endpoint('api/admin_security.php', $session, [], [
        'action' => 'save_permissions', 'role' => 'manager', 'permissions' => '{"orders":["view"]}', 'csrf_token' => 'test-csrf',
    ], [], [
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('manager','system','manage_settings')",
        "CREATE TRIGGER reject_role_policy_audit BEFORE INSERT ON security_events WHEN NEW.category = 'security_policy' BEGIN SELECT RAISE(FAIL, 'audit rejected'); END",
    ], "SELECT (SELECT COUNT(*) FROM admin_role_permissions WHERE role_slug = 'manager') AS grant_count, (SELECT module FROM admin_role_permissions WHERE role_slug = 'manager' LIMIT 1) AS module, (SELECT COUNT(*) FROM security_events WHERE category = 'security_policy') AS audit_count");
    return $res['status'] === 503 && ($res['json']['error'] ?? '') === 'persistence_failed'
        && (int)($res['inspect'][0]['grant_count'] ?? -1) === 1
        && ($res['inspect'][0]['module'] ?? '') === 'system'
        && (int)($res['inspect'][0]['audit_count'] ?? -1) === 0;
});

run_test("Sec55.4f2: Ordinary admin can access admin security read APIs", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin']];
    $res = invoke_endpoint('api/admin_security.php', $session, ['action' => 'overview']);
    return $res['status'] !== 403 && ($res['json']['error'] ?? '') !== 'forbidden';
});

run_test("Sec55.4f3: Customer deletion requires the delete permission", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/customers.php', $session, [], [
        'action' => 'delete', 'id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4f3a: Customer address API rejects malformed customer and address fields", function() {
    $getId = invoke_endpoint('api/customer_addresses.php', null, ['customer_id' => ['7']]);
    $postAddress = invoke_endpoint('api/customer_addresses.php', null, [], [
        'action' => 'save', 'customer_id' => '7', 'address_line1' => ['Main Street']
    ]);
    $postDefault = invoke_endpoint('api/customer_addresses.php', null, [], [
        'action' => 'save', 'customer_id' => '7', 'address_line1' => 'Main Street', 'is_default' => ['1']
    ]);
    return $getId['status'] === 400
        && ($getId['json']['error'] ?? '') === 'invalid_customer_id'
        && $postAddress['status'] === 400
        && ($postAddress['json']['error'] ?? '') === 'invalid_field'
        && $postDefault['status'] === 400;
});

run_test("Sec55.4f4: Customer address deletion requires the delete permission", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/customer_addresses.php', $session, [], [
        'action' => 'delete', 'customer_id' => 1, 'address_id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4f5: Content deletion and publishing use dedicated permissions", function() {
    $contentApi = (string)file_get_contents(__DIR__ . '/../api/content.php');
    return str_contains($contentApi, "'delete_banner' => 'delete marketing banners'")
        && str_contains($contentApi, "'publish_all_cms', 'toggle_banner', 'toggle_section' => 'publish storefront content'")
        && str_contains($contentApi, "dt_api_require_admin('publish storefront content')")
        && str_contains($contentApi, "\$action === 'save_cms_page' && \$requestedCmsStatus === 'published'")
        && str_contains($contentApi, "'reorder_sections' => 'edit homepage layout'")
        && str_contains($contentApi, "default => 'edit storefront content and merchandising'");
});

run_test("Sec55.4f5a0: Banner toggle and deletion reject malformed or stale IDs", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'test-csrf'
    ];
    $schema = [
        'CREATE TABLE banners (id INTEGER PRIMARY KEY, title TEXT, status TEXT, updated_at TEXT)',
        "INSERT INTO banners VALUES (1,'First Banner','active',NULL),(2,'Second Banner','inactive',NULL)"
    ];
    $missingToggle = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_banner', 'id' => 9, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,status FROM banners ORDER BY id');
    $validToggle = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_banner', 'id' => 1, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,status FROM banners ORDER BY id');
    $malformedToggle = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_banner', 'id' => '1suffix', 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,status FROM banners ORDER BY id');
    $missingDelete = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'delete_banner', 'id' => 9, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,status FROM banners ORDER BY id');
    $validDelete = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'delete_banner', 'id' => 2, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,status FROM banners ORDER BY id');
    $malformedDelete = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'delete_banner', 'id' => ['2'], 'csrf_token' => 'test-csrf'
    ], [], $schema);
    $oversizedToggle = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_banner', 'id' => '2147483648', 'csrf_token' => 'test-csrf'
    ], [], $schema);
    return $missingToggle['status'] === 404
        && ($missingToggle['json']['success'] ?? true) === false
        && count($missingToggle['inspect'] ?? []) === 2
        && $validToggle['status'] === 200
        && ($validToggle['json']['status'] ?? '') === 'inactive'
        && ($validToggle['inspect'][0]['status'] ?? '') === 'inactive'
        && $malformedToggle['status'] === 400
        && ($malformedToggle['inspect'][0]['status'] ?? '') === 'active'
        && $missingDelete['status'] === 404
        && count($missingDelete['inspect'] ?? []) === 2
        && $validDelete['status'] === 200
        && count($validDelete['inspect'] ?? []) === 1
        && (int)($validDelete['inspect'][0]['id'] ?? 0) === 1
        && $malformedDelete['status'] === 400
        && $oversizedToggle['status'] === 400;
});

run_test("Sec55.4f5a: CMS page edits require edit permission, stable IDs, and strict create conflict handling", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'test-csrf'
    ];
    $cmsSchema = [
        'CREATE TABLE cms_pages (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE, title TEXT, content TEXT, status TEXT, created_at TEXT, updated_at TEXT)',
        "INSERT INTO cms_pages (id,slug,title,content,status) VALUES (7,'/privacy-policy','Old title','Old body','draft')",
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','marketing','edit')"
    ];
    $edit = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'save_cms_page', 'id' => 7, 'slug' => '/privacy-policy', 'title' => 'Updated title',
        'content' => 'Updated body', 'status' => 'draft', 'csrf_token' => 'test-csrf'
    ], [], $cmsSchema, 'SELECT id,title,content,status FROM cms_pages');
    $duplicate = invoke_endpoint('api/content.php', [
        'admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin'], 'csrf_token' => 'test-csrf'
    ], [], [
        'action' => 'save_cms_page', 'slug' => '/privacy-policy', 'title' => 'Overwrite attempt',
        'content' => 'Should not replace saved row', 'status' => 'draft', 'csrf_token' => 'test-csrf'
    ], [], [
        $cmsSchema[0], $cmsSchema[1],
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','marketing','create')"
    ]);
    $create = invoke_endpoint('api/content.php', [
        'admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin'], 'csrf_token' => 'test-csrf'
    ], [], [
        'action' => 'save_cms_page', 'slug' => '/new-policy', 'title' => 'New policy',
        'content' => 'Draft text', 'csrf_token' => 'test-csrf'
    ], [], [
        $cmsSchema[0],
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','marketing','create')"
    ], 'SELECT id,slug,status FROM cms_pages');
    $malformed = invoke_endpoint('api/content.php', [
        'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'
    ], [], [
        'action' => 'save_cms_page', 'slug' => ['/privacy-policy'], 'title' => 'Bad',
        'content' => 'Bad shape', 'status' => ['published'], 'csrf_token' => 'test-csrf'
    ], [], [$cmsSchema[0]]);
    return $edit['status'] === 200
        && ($edit['json']['success'] ?? false) === true
        && ($edit['inspect'][0]['title'] ?? '') === 'Updated title'
        && $duplicate['status'] === 409
        && ($duplicate['json']['success'] ?? true) === false
        && $create['status'] === 200
        && ($create['json']['status'] ?? '') === 'draft'
        && ($create['inspect'][0]['slug'] ?? '') === '/new-policy'
        && $malformed['status'] === 400
        && ($malformed['json']['success'] ?? true) === false;
});

run_test("Sec55.4f5a2: CMS cannot publish a duplicate Brand Story route", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'test-csrf'
    ];
    $schema = [
        'CREATE TABLE cms_pages (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE, title TEXT, content TEXT, status TEXT, created_at TEXT, updated_at TEXT)',
        "INSERT INTO cms_pages (id,slug,title,content,status) VALUES (9,'/about-us','Legacy Brand Story','Old content','published')",
        "INSERT INTO cms_pages (id,slug,title,content,status) VALUES (10,'/privacy-policy','Privacy','Draft privacy page','draft')",
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','marketing','create'),('admin','marketing','edit'),('admin','marketing','publish')"
    ];
    $createReserved = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'save_cms_page', 'slug' => '/about-us', 'title' => 'Duplicate story',
        'content' => 'Duplicate content', 'status' => 'draft', 'csrf_token' => 'test-csrf'
    ], [], [$schema[0], $schema[3]], 'SELECT id,slug,status FROM cms_pages');
    $unpublishLegacy = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'save_cms_page', 'id' => 9, 'slug' => '/about-us', 'title' => 'Legacy Brand Story',
        'content' => 'Old content', 'status' => 'archived', 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,slug,status FROM cms_pages');
    $republishSchema = [
        $schema[0],
        "INSERT INTO cms_pages (id,slug,title,content,status) VALUES (9,'/about-us','Legacy Brand Story','Old content','archived')",
        $schema[2],
        $schema[3]
    ];
    $republishAll = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'publish_all_cms', 'csrf_token' => 'test-csrf'
    ], [], $republishSchema, 'SELECT id,slug,status FROM cms_pages');
    return $createReserved['status'] === 409
        && ($createReserved['json']['success'] ?? true) === false
        && $unpublishLegacy['status'] === 200
        && ($unpublishLegacy['json']['success'] ?? false) === true
        && ($unpublishLegacy['inspect'][0]['status'] ?? '') === 'archived'
        && $republishAll['status'] === 200
        && ($republishAll['inspect'][0]['status'] ?? '') === 'archived'
        && ($republishAll['inspect'][1]['status'] ?? '') === 'published';
});

run_test("Sec55.4f5a1: Unpublishing a CMS page requires the publish grant", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'test-csrf'
    ];
    $schema = [
        'CREATE TABLE cms_pages (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE, title TEXT, content TEXT, status TEXT, created_at TEXT, updated_at TEXT)',
        "INSERT INTO cms_pages (id,slug,title,content,status) VALUES (8,'/live-policy','Live title','Live body','published')",
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','marketing','edit')"
    ];
    $demote = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'save_cms_page', 'id' => 8, 'slug' => '/live-policy', 'title' => 'Live title',
        'content' => 'Live body', 'status' => 'draft', 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT status FROM cms_pages WHERE id = 8');
    return $demote['status'] === 403
        && ($demote['json']['success'] ?? true) === false
        && ($demote['inspect'][0]['status'] ?? '') === 'published';
});

run_test("Sec55.4f5b: Homepage layout preserves every section and requires publish permission for visibility changes", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'test-csrf'
    ];
    $schema = [
        'CREATE TABLE homepage_sections (id INTEGER PRIMARY KEY, title TEXT, display_order INTEGER, is_active INTEGER, updated_at TEXT)',
        "INSERT INTO homepage_sections VALUES (1,'First',1,1,NULL),(2,'Second',2,0,NULL)",
        "INSERT INTO admin_role_permissions (role_slug,module,action) VALUES ('admin','marketing','edit')"
    ];
    $reorder = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'reorder_sections', 'sections' => [
            ['id' => 2, 'display_order' => 1, 'is_active' => 0],
            ['id' => 1, 'display_order' => 2, 'is_active' => 1]
        ], 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,display_order,is_active FROM homepage_sections ORDER BY display_order');
    $partial = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'reorder_sections', 'sections' => [
            ['id' => 1, 'display_order' => 1, 'is_active' => 1]
        ], 'csrf_token' => 'test-csrf'
    ], [], $schema);
    $publishDenied = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'reorder_sections', 'sections' => [
            ['id' => 1, 'display_order' => 1, 'is_active' => 0],
            ['id' => 2, 'display_order' => 2, 'is_active' => 0]
        ], 'csrf_token' => 'test-csrf'
    ], [], $schema);
    return $reorder['status'] === 200
        && ($reorder['json']['success'] ?? false) === true
        && count($reorder['inspect'] ?? []) === 2
        && (int)($reorder['inspect'][0]['id'] ?? 0) === 2
        && $partial['status'] === 409
        && $publishDenied['status'] === 403;
});

run_test("Sec55.4f5b1: Homepage section toggle validates visibility and rejects stale IDs", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'test-csrf'
    ];
    $schema = [
        'CREATE TABLE homepage_sections (id INTEGER PRIMARY KEY, section_key TEXT, section_type TEXT, title TEXT, display_order INTEGER, is_active INTEGER, updated_at TEXT)',
        "INSERT INTO homepage_sections VALUES (2,'featured_products','product_carousel','Saved Section',1,0,NULL),(3,'custom_html','custom_html','Unmapped Section',2,1,NULL)"
    ];
    $missing = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_section', 'id' => 9, 'is_active' => 1, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,is_active FROM homepage_sections ORDER BY id');
    $updated = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_section', 'id' => 2, 'is_active' => 1, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,is_active FROM homepage_sections ORDER BY id');
    $sameState = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_section', 'id' => 2, 'is_active' => 0, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,is_active FROM homepage_sections ORDER BY id');
    $invalidState = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_section', 'id' => 2, 'is_active' => 2, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,is_active FROM homepage_sections ORDER BY id');
    $malformedId = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_section', 'id' => '2garbage', 'is_active' => 1, 'csrf_token' => 'test-csrf'
    ], [], $schema);
    $oversizedId = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_section', 'id' => '2147483648', 'is_active' => 1, 'csrf_token' => 'test-csrf'
    ], [], $schema);
    $unsupported = invoke_endpoint('api/content.php', $session, [], [
        'action' => 'toggle_section', 'id' => 3, 'is_active' => 0, 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT id,is_active FROM homepage_sections ORDER BY id');
    return $missing['status'] === 404
        && ($missing['json']['success'] ?? true) === false
        && (int)($missing['inspect'][0]['is_active'] ?? -1) === 0
        && $updated['status'] === 200
        && ($updated['json']['is_active'] ?? null) === 1
        && (int)($updated['inspect'][0]['is_active'] ?? 0) === 1
        && $sameState['status'] === 200
        && (int)($sameState['inspect'][0]['is_active'] ?? -1) === 0
        && $invalidState['status'] === 400
        && (int)($invalidState['inspect'][0]['is_active'] ?? 0) === 0
        && $malformedId['status'] === 400
        && $oversizedId['status'] === 400
        && $unsupported['status'] === 422
        && (int)($unsupported['inspect'][1]['is_active'] ?? 0) === 1;
});

run_test("Sec55.4f6: Catalog staff cannot delete category records", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 3, 'role' => 'catalog_staff'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/categories.php', $session, [], [
        'action' => 'delete_subcategory', 'id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4f6a: Subcategory API refuses deletion while products remain assigned", function() {
    $categoriesApi = (string)file_get_contents(__DIR__ . '/../api/categories.php');
    return str_contains($categoriesApi, 'SELECT id, name, category_id FROM subcategories WHERE id = ? LIMIT 1')
        && str_contains($categoriesApi, 'dt_category_subcategory_product_count($targetId, (int)$subcategory[\'category_id\'], (string)$subcategory[\'name\'])')
        && str_contains($categoriesApi, 'subcategory_id IS NULL AND category_id = ?')
        && str_contains($categoriesApi, 'Reassign them before deleting it.')
        && str_contains($categoriesApi, "http_response_code(409);");
});

run_test("Sec55.4f7: Catalog staff cannot delete product variants", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 3, 'role' => 'catalog_staff'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/variants.php', $session, [], [
        'action' => 'delete', 'id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4f8: Catalog staff cannot delete product attributes", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 3, 'role' => 'catalog_staff'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/attributes.php', $session, [], [
        'action' => 'delete', 'id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4f9: Catalog staff cannot delete products without delete permission", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 3, 'role' => 'catalog_staff'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'delete', 'id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4fa: Catalog staff cannot adjust stock without adjust_stock permission", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 3, 'role' => 'catalog_staff'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 5, 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.4fb: Stock adjustment API rejects fractional quantities", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Audit Admin'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => '1.5', 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 400 && str_contains($res['json']['message'] ?? '', 'whole number');
});

run_test("Sec55.4fb1: Stock API infers omitted movement types without contradicting quantity sign", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Audit Admin'],
        'csrf_token' => 'test-csrf'
    ];
    $schema = [
        'CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER NOT NULL, title TEXT, sku TEXT)',
        "INSERT INTO products VALUES (1,10,'Inventory test item','INV-TEST-1')",
        'CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER, reason TEXT, reference_id TEXT, idempotency_hash CHAR(64) NULL UNIQUE, request_fingerprint CHAR(64) NULL, operator TEXT, created_at TEXT)',
    ];
    $badInward = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => -2, 'reason' => 'Inward receipt correction', 'idempotency_key' => str_repeat('1', 64), 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT stock_qty FROM products WHERE id = 1');
    $badOutward = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 2, 'reason' => 'Outward dispatch correction', 'idempotency_key' => str_repeat('2', 64), 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT stock_qty FROM products WHERE id = 1');
    $validAdjustment = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => -2, 'reason' => 'Physical count reconciliation', 'idempotency_key' => str_repeat('c', 64), 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT movement_type, adjustment_qty, previous_qty, new_qty FROM inventory_ledger');
    $neutralOutward = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => -2, 'reason' => 'Admin quick adjustment', 'idempotency_key' => str_repeat('d', 64), 'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT movement_type, adjustment_qty FROM inventory_ledger');

    return $badInward['status'] === 400
        && ($badInward['json']['success'] ?? true) === false
        && (int)($badInward['inspect'][0]['stock_qty'] ?? -1) === 10
        && ($badInward['json']['error'] ?? '') === 'invalid_movement_direction'
        && $badOutward['status'] === 400
        && ($badOutward['json']['success'] ?? true) === false
        && (int)($badOutward['inspect'][0]['stock_qty'] ?? -1) === 10
        && ($badOutward['json']['error'] ?? '') === 'invalid_movement_direction'
        && $validAdjustment['status'] === 200
        && ($validAdjustment['json']['success'] ?? false) === true
        && ($validAdjustment['inspect'][0]['movement_type'] ?? '') === 'adjustment'
        && (int)($validAdjustment['inspect'][0]['adjustment_qty'] ?? 0) === -2
        && $neutralOutward['status'] === 200
        && ($neutralOutward['json']['success'] ?? false) === true
        && ($neutralOutward['inspect'][0]['movement_type'] ?? '') === 'outward'
        && (int)($neutralOutward['inspect'][0]['adjustment_qty'] ?? 0) === -2;
});

run_test("Sec55.4fc: Manual stock adjustment API rejects unsupported movement types", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Audit Admin'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => '1', 'movement_type' => 'order_deduction', 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 400 && str_contains($res['json']['message'] ?? '', 'Unsupported manual stock movement type');
});

run_test("Sec55.4fc1: Stock API validates receipt cost and supplier evidence for inward stock", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Audit Admin'],
        'csrf_token' => 'test-csrf'
    ];
    $malformedCost = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'inward',
        'receipt_unit_cost' => ['12.50'], 'csrf_token' => 'test-csrf'
    ]);
    $booleanCost = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'inward',
        'receipt_unit_cost' => true, 'csrf_token' => 'test-csrf'
    ]);
    $costOnOutward = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => -1, 'movement_type' => 'outward',
        'receipt_unit_cost' => '12.50', 'csrf_token' => 'test-csrf'
    ]);
    $malformedSupplier = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'inward',
        'receipt_supplier' => ['Mill'], 'csrf_token' => 'test-csrf'
    ]);
    $supplierOnOutward = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => -1, 'movement_type' => 'outward',
        'receipt_supplier' => 'Test Mill', 'csrf_token' => 'test-csrf'
    ]);
    $oversizedSupplier = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'inward',
        'receipt_supplier' => str_repeat('S', 121), 'csrf_token' => 'test-csrf'
    ]);
    $oversizedReference = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'inward',
        'reference_id' => str_repeat('R', 101), 'csrf_token' => 'test-csrf'
    ]);
    $missingIdempotencyKey = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'inward',
        'csrf_token' => 'test-csrf'
    ]);
    $missingOutwardIdempotencyKey = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => -1, 'movement_type' => 'outward',
        'csrf_token' => 'test-csrf'
    ]);
    $blankAdjustmentReason = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'adjustment',
        'reason' => '   ', 'idempotency_key' => str_repeat('e', 64), 'csrf_token' => 'test-csrf'
    ]);
    $legacySchema = [
        'CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER NOT NULL, title TEXT, sku TEXT)',
        "INSERT INTO products VALUES (1,10,'Inventory test item','INV-TEST-1')",
        'CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, receipt_unit_cost DECIMAL(12,2) NULL, new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT)',
    ];
    $missingIdempotencySchema = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'inward',
        'idempotency_key' => str_repeat('a', 64), 'csrf_token' => 'test-csrf'
    ], [], $legacySchema, 'SELECT stock_qty FROM products WHERE id = 1');
    $missingSupplierSchema = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'movement_type' => 'inward',
        'receipt_supplier' => 'Test Mill', 'idempotency_key' => str_repeat('b', 64), 'csrf_token' => 'test-csrf'
    ], [], $legacySchema, 'SELECT stock_qty FROM products WHERE id = 1');
    return $malformedCost['status'] === 400
        && str_contains($malformedCost['json']['message'] ?? '', 'decimal amount')
        && $booleanCost['status'] === 400
        && str_contains($booleanCost['json']['message'] ?? '', 'decimal amount')
        && $costOnOutward['status'] === 400
        && str_contains($costOnOutward['json']['message'] ?? '', 'only be used for inward stock')
        && $malformedSupplier['status'] === 400
        && str_contains($malformedSupplier['json']['message'] ?? '', 'Receipt supplier')
        && $supplierOnOutward['status'] === 400
        && str_contains($supplierOnOutward['json']['message'] ?? '', 'only be used for inward stock')
        && $oversizedSupplier['status'] === 400
        && str_contains($oversizedSupplier['json']['message'] ?? '', '120 characters')
        && $oversizedReference['status'] === 400
        && ($oversizedReference['json']['field'] ?? '') === 'reference_id'
        && $missingIdempotencyKey['status'] === 400
        && ($missingIdempotencyKey['json']['error'] ?? '') === 'idempotency_key_required'
        && $missingOutwardIdempotencyKey['status'] === 400
        && ($missingOutwardIdempotencyKey['json']['error'] ?? '') === 'idempotency_key_required'
        && $blankAdjustmentReason['status'] === 400
        && ($blankAdjustmentReason['json']['error'] ?? '') === 'adjustment_reason_required'
        && $missingIdempotencySchema['status'] === 503
        && ($missingIdempotencySchema['json']['error'] ?? '') === 'idempotency_schema_unavailable'
        && $missingSupplierSchema['status'] === 503
        && ($missingSupplierSchema['json']['error'] ?? '') === 'receipt_supplier_schema_unavailable'
        && (int)($missingIdempotencySchema['inspect'][0]['stock_qty'] ?? -1) === 10;
});

run_test("Sec55.4fd: Stock adjustment API rejects malformed variant IDs", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Audit Admin'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'variant_id' => ['unexpected'], 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 400 && ($res['json']['error'] ?? '') === 'invalid_id'
        && ($res['json']['field'] ?? '') === 'variant_id';
});

run_test("Sec55.4fe: Stock adjustment API rejects variant IDs beyond the supported integer range", function() {
    $session = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Audit Admin'],
        'csrf_token' => 'test-csrf'
    ];
    $res = invoke_endpoint('api/products.php', $session, [], [
        'action' => 'adjust_stock', 'id' => 1, 'delta' => 1, 'variant_id' => '10000000000', 'csrf_token' => 'test-csrf'
    ]);
    return $res['status'] === 400 && ($res['json']['error'] ?? '') === 'invalid_id'
        && ($res['json']['field'] ?? '') === 'variant_id';
});

run_test("Sec55.4g: Regular admins cannot revoke staff sessions", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin', 'csrf_token' => 'test-csrf'], 'csrf_token' => 'test-csrf'];
    $res = invoke_endpoint('api/admin_security.php', $session, [], ['action' => 'revoke_session', 'session_id' => 'sess_x', '_csrf' => 'test-csrf']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.5: api/developer.php Blocks Ordinary Customers Having user_id (401)", function() {
    // Customer session: has user_id but role is customer
    $customerSession = [
        'user_id' => 888,
        'user' => ['id' => 888, 'role' => 'customer', 'name' => 'Shopper Test']
    ];
    $res = invoke_endpoint('api/developer.php', $customerSession, ['action' => 'telemetry']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.5a: A customer role field alone cannot authenticate as admin", function() {
    $customerSession = ['user' => ['id' => 888, 'role' => 'admin', 'name' => 'Customer Record']];
    $res = invoke_endpoint('api/developer.php', $customerSession, ['action' => 'telemetry']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.5b: Pricing history rejects sessions without an admin session marker", function() {
    $customerSession = ['user' => ['id' => 888, 'role' => 'admin']];
    $res = invoke_endpoint('api/pricing.php', $customerSession, ['action' => 'history']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.5b1: Pricing history rejects malformed selectors and filters", function() {
    $productId = invoke_endpoint('api/pricing.php', null, ['action' => 'history', 'product_id' => ['1']]);
    $limit = invoke_endpoint('api/pricing.php', null, ['action' => 'history', 'limit' => ['25']]);
    $search = invoke_endpoint('api/pricing.php', null, ['action' => 'history', 'search' => str_repeat('x', 201)]);
    return $productId['status'] === 400
        && ($productId['json']['error'] ?? '') === 'invalid_query'
        && $limit['status'] === 400
        && $search['status'] === 400;
});

run_test("Sec55.5c: Pricing history mutations require CSRF", function() {
    $adminSession = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $res = invoke_endpoint('api/pricing.php', $adminSession, [], ['action' => 'record']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.5d: Pricing history rejects malformed record fields before ledger access", function() {
    $adminSession = [
        'admin_logged_in' => true,
        'csrf_token' => 'test-csrf',
        'admin_user' => ['id' => 1, 'role' => 'super_admin', 'csrf_token' => 'test-csrf']
    ];
    $base = [
        'action' => 'record', '_csrf' => 'test-csrf', 'product_id' => '12',
        'product_type' => 'single_piece', 'role_tier' => 'wholesale',
        'field_name' => 'wholesale_price', 'old_price' => '10.00', 'new_price' => '12.50'
    ];
    $cases = [
        ['product_id' => ['12']], ['product_id' => 4294967296],
        ['product_type' => ['single_piece']], ['product_type' => 'unknown'],
        ['field_name' => 'full_set_wholesale_price', 'product_type' => 'single_piece'],
        ['role_tier' => 'customer'], ['field_name' => ['wholesale_price']],
        ['field_name' => 'private_cost'], ['old_price' => ['10.00']],
        ['new_price' => '1e4'], ['new_price' => '-1'], ['new_price' => '10000000000.00'],
        ['new_price' => null], ['change_reason' => ['for test']],
        ['change_reason' => str_repeat('x', 256)]
    ];
    foreach ($cases as $override) {
        $res = invoke_endpoint('api/pricing.php', $adminSession, [], array_merge($base, $override));
        if ($res['status'] !== 400 || ($res['json']['error'] ?? '') !== 'invalid_payload') return false;
    }
    $badCsrf = invoke_endpoint('api/pricing.php', $adminSession, [], array_merge($base, ['_csrf' => ['test-csrf']]));
    return $badCsrf['status'] === 403 && ($badCsrf['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.6: api/developer.php Allows Authenticated Admin", function() {
    $adminSession = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin']
    ];
    $res = invoke_endpoint('api/developer.php', $adminSession, ['action' => 'telemetry']);
    return $res['status'] === 200 && ($res['json']['status'] ?? '') === 'success';
});

run_test("Sec55.6b: All developer POST actions require CSRF", function() {
    $adminSession = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin']
    ];
    $res = invoke_endpoint('api/developer.php', $adminSession, [], ['action' => 'api_ping', 'endpoint' => '/api/health.php']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'csrf_invalid';
});

run_test("Sec55.6c: Developer API binds read and mutation actions to HTTP methods", function() {
    $csrf = 'developer-method-test-csrf';
    $adminSession = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $getCreateKey = invoke_endpoint('api/developer.php', $adminSession, ['action' => 'api_key_create']);
    $getRunQueue = invoke_endpoint('api/developer.php', $adminSession, ['action' => 'queue_run']);
    $postRead = invoke_endpoint('api/developer.php', $adminSession, [], ['action' => 'telemetry', '_csrf' => $csrf]);
    $delete = invoke_endpoint('api/developer.php', $adminSession, ['action' => 'api_key_create'], [], ['REQUEST_METHOD' => 'DELETE']);

    return $getCreateKey['status'] === 405
        && ($getCreateKey['json']['error'] ?? '') === 'method_not_allowed'
        && $getRunQueue['status'] === 405
        && ($getRunQueue['json']['error'] ?? '') === 'method_not_allowed'
        && $postRead['status'] === 405
        && ($postRead['json']['error'] ?? '') === 'method_not_allowed'
        && $delete['status'] === 405
        && ($delete['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.6d: Developer API rejects malformed action fields and unknown registry targets", function() {
    $csrf = 'developer-input-test-csrf';
    $adminSession = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => $csrf,
    ];
    $badGateway = invoke_endpoint('api/developer.php', $adminSession, [], [
        'action' => 'hmac_test', 'gateway' => ['razorpay'], 'secret' => 'test-secret', '_csrf' => $csrf,
    ]);
    $customGateway = invoke_endpoint('api/developer.php', $adminSession, [], [
        'action' => 'hmac_test', 'gateway' => 'custom', 'payload' => '{"event":"test"}', 'secret' => 'test-secret', '_csrf' => $csrf,
    ]);
    $badQueueFilter = invoke_endpoint('api/developer.php', $adminSession, ['action' => 'queue', 'status' => ['pending']]);
    $badWebhookFilter = invoke_endpoint('api/developer.php', $adminSession, ['action' => 'webhooks', 'direction' => ['inbound']]);
    $badKeyName = invoke_endpoint('api/developer.php', $adminSession, [], [
        'action' => 'api_key_create', 'name' => ['test'], '_csrf' => $csrf,
    ]);
    $unknownPing = invoke_endpoint('api/developer.php', $adminSession, [], [
        'action' => 'api_ping', 'endpoint' => '/../../.env', 'method' => 'GET', '_csrf' => $csrf,
    ]);
    $unknownCurl = invoke_endpoint('api/developer.php', $adminSession, ['action' => 'curl_snippet', 'endpoint' => 'api/health.php;whoami']);

    $responses = [$badGateway, $badQueueFilter, $badWebhookFilter, $badKeyName, $unknownPing, $unknownCurl];
    foreach ($responses as $response) {
        if ($response['status'] !== 400 || ($response['json']['error'] ?? '') !== 'invalid_field'
            || str_contains($response['body'], 'Array to string conversion')) return false;
    }
    return $customGateway['status'] === 200 && ($customGateway['json']['status'] ?? '') === 'success'
        && ($customGateway['json']['data']['gateway'] ?? '') === 'custom'
        && str_contains((string)($customGateway['json']['data']['headers_format'] ?? ''), 'X-Signature:');
});

run_test("Sec55.6a: Restricted staff role cannot access developer system APIs", function() {
    $staffSession = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 3, 'role' => 'catalog_staff']
    ];
    $res = invoke_endpoint('api/developer.php', $staffSession, ['action' => 'telemetry']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

run_test("Sec55.7: api/integrations.php Blocks Unauthenticated Access (401)", function() {
    $res = invoke_endpoint('api/integrations.php', null, ['action' => 'stats']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.8: api/integrations.php Allows Authenticated Admin", function() {
    $adminSession = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin']
    ];
    $res = invoke_endpoint('api/integrations.php', $adminSession, ['action' => 'stats']);
    return $res['status'] === 200 && isset($res['json']['stats']);
});

run_test("Sec55.8b: Integration reads and mutations are bound to their HTTP methods", function() {
    $adminSession = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 2, 'role' => 'admin'],
        'csrf_token' => 'integration-test-token'
    ];
    $getToggle = invoke_endpoint('api/integrations.php', $adminSession, ['action' => 'toggle', 'slug' => 'cashfree']);
    $getSave = invoke_endpoint('api/integrations.php', $adminSession, ['action' => 'save_config', 'slug' => 'cashfree']);
    $postRead = invoke_endpoint('api/integrations.php', $adminSession, [], ['action' => 'stats', 'csrf_token' => 'integration-test-token']);
    return $getToggle['status'] === 405
        && ($getToggle['json']['error'] ?? '') === 'method_not_allowed'
        && $getSave['status'] === 405
        && ($getSave['json']['error'] ?? '') === 'method_not_allowed'
        && $postRead['status'] === 405
        && ($postRead['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec55.8c: Integration toggles require an explicit scalar enabled state", function() {
    $superAdmin = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'integration-test-token'
    ];
    $missing = invoke_endpoint('api/integrations.php', $superAdmin, [], [
        'action' => 'toggle', 'slug' => 'cashfree', 'csrf_token' => 'integration-test-token'
    ]);
    $arrayValue = invoke_endpoint('api/integrations.php', $superAdmin, [], [
        'action' => 'toggle', 'slug' => 'cashfree', 'is_enabled' => ['1'], 'csrf_token' => 'integration-test-token'
    ]);
    return $missing['status'] === 400
        && ($missing['json']['error'] ?? '') === 'missing_enabled'
        && $arrayValue['status'] === 400
        && ($arrayValue['json']['error'] ?? '') === 'invalid_enabled';
});

run_test("Sec55.8a: Integration API rejects malformed actions and slugs", function() {
    $adminSession = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $badAction = invoke_endpoint('api/integrations.php', $adminSession, ['action' => ['stats']]);
    $badSlug = invoke_endpoint('api/integrations.php', $adminSession, ['action' => 'detail', 'slug' => ['razorpay']]);
    $badCategory = invoke_endpoint('api/integrations.php', $adminSession, ['action' => 'list', 'category' => ['payments']]);
    $badStatus = invoke_endpoint('api/integrations.php', $adminSession, ['action' => 'logs', 'status' => ['failed']]);
    $badLimit = invoke_endpoint('api/integrations.php', $adminSession, ['action' => 'logs', 'limit' => ['50']]);
    $source = (string)file_get_contents(__DIR__ . '/../api/integrations.php');
    return $badAction['status'] === 400 && ($badAction['json']['error'] ?? '') === 'invalid_action'
        && $badSlug['status'] === 400 && ($badSlug['json']['error'] ?? '') === 'invalid_slug'
        && $badCategory['status'] === 400 && ($badCategory['json']['error'] ?? '') === 'invalid_category'
        && $badStatus['status'] === 400 && ($badStatus['json']['error'] ?? '') === 'invalid_status'
        && $badLimit['status'] === 400 && ($badLimit['json']['error'] ?? '') === 'invalid_limit'
        && str_contains($source, 'is_object($decodedConfigObject)')
        && str_contains($source, 'Integration configuration must be valid JSON object data.');
});

run_test("Sec55.9: api/db_health.php Blocks Unauthenticated Access (401)", function() {
    $res = invoke_endpoint('api/db_health.php', null, ['action' => 'status']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec55.10: api/db_sync.php Is Permanently Disabled (403 Forbidden)", function() {
    $res = invoke_endpoint('api/db_sync.php', null, ['key' => 'legacy-invalid-test-value']);
    return $res['status'] === 403 && ($res['json']['error'] ?? '') === 'forbidden';
});

// ============================================================================
// SECTION 57: SAFE ERROR HANDLING & CORRELATION IDS
// ============================================================================
echo "--- Section 57: Safe Error Handling & Correlation IDs ---\n";

run_test("Sec57.1: dt_api_error_response Generates Masked Error & Correlation ID", function() {
    ob_start();
    try {
        throw new \RuntimeException("Table '[REDACTED_DATABASE].secret_credentials' doesn't exist for user 'db_admin' using password 'SuperSecretPassword'");
    } catch (\Throwable $e) {
        dt_api_error_response($e, 500, 'test_unit', false);
    }
    $output = ob_get_clean();
    $data = json_decode($output, true);

    if (!is_array($data)) {
        return false;
    }

    // Must have success: false
    if (($data['success'] ?? true) !== false) {
        return false;
    }

    // Must have request_id correlation UUID (12+ hex characters)
    $requestId = $data['request_id'] ?? '';
    if (empty($requestId) || !preg_match('/^req_[a-f0-9]{12,}$/', $requestId)) {
        return false;
    }

    // Must NOT leak database credentials or table names in client message
    if (strpos($data['message'] ?? '', 'SuperSecretPassword') !== false) {
        return false;
    }
    if (strpos($data['message'] ?? '', 'secret_credentials') !== false) {
        return false;
    }

    return !array_key_exists('detail', $data)
        && strpos($output, 'SuperSecretPassword') === false
        && strpos($output, 'secret_credentials') === false;
});

run_test("Sec57.2: dt_api_error_response Returns Safe Generic Message in Production", function() {
    ob_start();
    try {
        throw new \PDOException("SQLSTATE[HY000] [2002] Connection refused host=[REDACTED_HOST] port=3306");
    } catch (\Throwable $e) {
        dt_api_error_response($e, 503, 'pdo_test', false);
    }
    $output = ob_get_clean();
    $data = json_decode($output, true);

    // Should be generic and not contain IP address
    return isset($data['message'])
        && strpos($data['message'], '[REDACTED_HOST]') === false
        && !array_key_exists('detail', $data)
        && strpos($output, 'Connection refused') === false;
});

// ============================================================================
// SECTION 58: SAFE PUBLIC DIAGNOSTICS
// ============================================================================
echo "--- Section 58: Safe Public Diagnostics ---\n";

run_test("Sec58.1: api/health.php Reports the connected candidate and subsystem statuses", function() {
    $res = invoke_endpoint('api/health.php', null);
    if ($res['status'] !== 200 || !is_array($res['json'])) {
        return false;
    }

    $json = $res['json'];
    return ($json['status'] ?? '') === 'healthy' 
        && ($json['subsystems']['database_pdo'] ?? '') === 'CONNECTED'
        && ($json['subsystems']['database_state'] ?? '') === 'connected'
        && isset($json['subsystems']['api_router'])
        && isset($json['subsystems']['cart_session']);
});

run_test("Sec58.1a: api/health.php reports database loss as degraded readiness", function() {
    $res = invoke_endpoint('api/health.php', null, [], [], [], [], null, true);
    return $res['status'] === 503
        && ($res['json']['status'] ?? '') === 'degraded'
        && ($res['json']['subsystems']['database_pdo'] ?? '') === 'UNAVAILABLE'
        && ($res['json']['subsystems']['database_state'] ?? '') === 'demo'
        && ($res['json']['subsystems']['order_processor'] ?? '') === 'DEGRADED';
});

run_test("Sec58.2: api/health.php Zero Credentials & Zero Hostname Leakage", function() {
    $res = invoke_endpoint('api/health.php', null);
    $body = $res['body'];

    $forbiddenStrings = ['[REDACTED_SECRET]', 'u602484543', '[REDACTED_HOST]', 'password', 'secret'];
    foreach ($forbiddenStrings as $str) {
        if (stripos($body, $str) !== false) {
            return false;
        }
    }
    return true;
});

// ============================================================================
// SECTION 59: SECURE FILE UPLOAD ARCHITECTURE
// ============================================================================
echo "--- Section 59: Secure File Upload Architecture ---\n";

run_test("Sec59.1: api/upload.php Blocks Anonymous / Non-Admin Uploads (401)", function() {
    $res = invoke_endpoint('api/upload.php', null, [], ['action' => 'upload']);
    return $res['status'] === 401 && ($res['json']['error'] ?? '') === 'unauthorized';
});

run_test("Sec59.1e: Upload endpoint rejects unsupported methods before admin auth", function() {
    $res = invoke_endpoint('api/upload.php', null, [], [], ['REQUEST_METHOD' => 'GET']);
    return $res['status'] === 405 && ($res['json']['message'] ?? '') === 'Method Not Allowed';
});

run_test("Sec59.1f: Upload endpoint validates PHP file metadata before MIME inspection", function() {
    $uploadApi = (string)file_get_contents(__DIR__ . '/../api/upload.php');
    return str_contains($uploadApi, 'if (!is_array($uploadedFile))')
        && str_contains($uploadApi, '!is_int($uploadError)')
        && str_contains($uploadApi, '!is_uploaded_file($tmpName)')
        && str_contains($uploadApi, '!is_int($reportedSize) || $reportedSize < 1')
        && str_contains($uploadApi, 'finfo_open(FILEINFO_MIME_TYPE)')
        && str_contains($uploadApi, 'Unsupported file type.')
        && !str_contains($uploadApi, 'Upload error code:');
});

run_test("Sec59.1g: Media deletion rejects path-shaped and unsupported filenames", function() {
    $deleteApi = (string)file_get_contents(__DIR__ . '/../api/media/delete.php');
    return str_contains($deleteApi, 'is_string($rawFilename)')
        && str_contains($deleteApi, 'basename($filename) !== $filename')
        && str_contains($deleteApi, 'strlen($filename) > 255')
        && str_contains($deleteApi, 'in_array($extension, $allowedExtensions, true)')
        && str_contains($deleteApi, 'basename($target) !== $filename')
        && str_contains($deleteApi, 'dt_api_require_csrf()');
});

run_test("Sec59.1h: Media upload pickers and client checks match the server MIME and size policy", function() {
    $productUploader = (string)file_get_contents(__DIR__ . '/../admin/products/media/upload.php');
    $mediaUploader = (string)file_get_contents(__DIR__ . '/../admin/media/upload.php');
    $productGallery = (string)file_get_contents(__DIR__ . '/../admin/products/components/product-gallery.php');
    $galleryScript = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/product-gallery.js');
    $acceptedTypes = 'image/jpeg,image/png,image/webp,image/gif,video/mp4';
    return str_contains($productUploader, 'accept="' . $acceptedTypes . '"')
        && str_contains($mediaUploader, 'accept="' . $acceptedTypes . '"')
        && substr_count($productGallery, 'accept="image/jpeg,image/png,image/webp,image/gif"') >= 2
        && substr_count($productUploader, "'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4'") === 1
        && substr_count($mediaUploader, "'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'video/mp4'") === 1
        && str_contains($productUploader, '25 * 1024 * 1024')
        && str_contains($mediaUploader, '25 * 1024 * 1024')
        && str_contains($galleryScript, "var IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif']")
        && str_contains($galleryScript, "file.type !== 'video/mp4'");
});

run_test("Sec59.1i: Brand logo upload policy matches UI and failed saves stay visible", function() {
    $brandApi = (string)file_get_contents(__DIR__ . '/../api/brands.php');
    $brandIndex = (string)file_get_contents(__DIR__ . '/../admin/products/brands/index.php');
    $brandAdd = (string)file_get_contents(__DIR__ . '/../admin/products/brands/add.php');
    $brandEdit = (string)file_get_contents(__DIR__ . '/../admin/products/brands/edit.php');
    $variants = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/variants.js');
    $types = 'image/jpeg,image/png,image/webp';
    return str_contains($brandApi, "'image/jpeg' => 'jpg'")
        && str_contains($brandApi, "'image/png' => 'png'")
        && str_contains($brandApi, "'image/webp' => 'webp'")
        && str_contains($brandApi, "!is_uploaded_file(\$uploadedFile['tmp_name'])")
        && str_contains($brandApi, 'brand_logo_upload_requested()')
        && str_contains($brandApi, 'reject_brand_logo_upload()')
        && substr_count($brandIndex, 'accept="' . $types . '"') === 2
        && substr_count($brandAdd, 'accept="' . $types . '"') === 1
        && substr_count($brandEdit, 'accept="' . $types . '"') === 1
        && str_contains($brandAdd, 'data.success !== true')
        && str_contains($brandEdit, 'data.success !== true')
        && str_contains($brandIndex, 'Brand creation failed. Please retry.')
        && str_contains($variants, 'accept="image/jpeg,image/png,image/webp,image/gif"')
        && !str_contains($brandAdd, 'SVG')
        && !str_contains($brandEdit, 'SVG accepted')
        && !str_contains($brandIndex, 'or SVG emblem');
});

run_test("Sec59.1j: Catalogue category and banner image selections upload and persist bounded URLs", function() {
    $catalogueJs = (string)file_get_contents(__DIR__ . '/../admin/catalogue/assets/js/catalogue.js');
    $categoryJs = (string)file_get_contents(__DIR__ . '/../admin/catalogue/assets/js/categories.js');
    $categoryForm = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/category-form.php');
    $bannerAdd = (string)file_get_contents(__DIR__ . '/../admin/catalogue/banners/add.php');
    $bannerEdit = (string)file_get_contents(__DIR__ . '/../admin/catalogue/banners/edit.php');
    $categoryApi = (string)file_get_contents(__DIR__ . '/../api/categories.php');
    $contentApi = (string)file_get_contents(__DIR__ . '/../api/content.php');
    return str_contains($catalogueJs, "'/api/upload.php'")
        && str_contains($catalogueJs, 'waitForImageUploads')
        && str_contains($categoryJs, "image: document.getElementById('catImage')")
        && str_contains($categoryJs, "banner_image: document.getElementById('catBannerImage')")
        && str_contains($categoryForm, 'id="catImage"')
        && str_contains($categoryForm, 'id="catBannerImage"')
        && substr_count($categoryForm, 'accept="image/jpeg,image/png,image/webp,image/gif"') === 2
        && str_contains($bannerAdd, 'await window.DT_CATALOGUE.waitForImageUploads')
        && str_contains($bannerEdit, 'await window.DT_CATALOGUE.waitForImageUploads')
        && str_contains($categoryApi, "'image' => 255, 'banner_image' => 255")
        && str_contains($contentApi, 'strlen($deskImg) > 255 || strlen($mobImg) > 255');
});

run_test("Sec59.1l: Banner placement/status fields persist and reorder is usable and exact", function() {
    $addPage = (string)file_get_contents(__DIR__ . '/../admin/catalogue/banners/add.php');
    $editPage = (string)file_get_contents(__DIR__ . '/../admin/catalogue/banners/edit.php');
    $reorderPage = (string)file_get_contents(__DIR__ . '/../admin/catalogue/banners/reorder.php');
    $bannerManager = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/banner-manager.php');
    $contentApi = (string)file_get_contents(__DIR__ . '/../api/content.php');
    return str_contains($addPage, 'id="bannerPlacement"')
        && str_contains($addPage, 'id="bannerStatus"')
        && str_contains($addPage, "getElementById('bannerPlacement')")
        && str_contains($editPage, "getElementById('bannerStatus')")
        && str_contains($editPage, '$bannerIsActive ? \'selected\'')
        && !str_contains($addPage, 'Scheduled</option>')
        && !str_contains($editPage, 'Scheduled</option>')
        && !str_contains($addPage, 'selects[3]')
        && !str_contains($editPage, 'slotSel[3]')
        && str_contains($reorderPage, 'window.dtMoveBanner')
        && str_contains($reorderPage, 'result.res.success !== true')
        && str_contains($bannerManager, 'Move up')
        && str_contains($bannerManager, 'dtRefreshBannerSummary')
        && str_contains($contentApi, 'Banner order cannot contain duplicate IDs.')
        && str_contains($contentApi, 'must include every saved banner exactly once')
        && str_contains($contentApi, '$pdo->beginTransaction()')
        && str_contains($contentApi, 'Banner status must be active or inactive.');
});

run_test("Sec59.1j: Media deletion refuses files still referenced by product and site records", function() {
    require_once __DIR__ . '/../src/MediaReferenceGuard.php';
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE products (primary_image TEXT)');
    $pdo->exec('CREATE TABLE product_media (image_url TEXT)');
    $pdo->exec('CREATE TABLE product_variants (image TEXT)');
    $pdo->exec('CREATE TABLE categories (image TEXT, banner_image TEXT)');
    $pdo->exec('CREATE TABLE banners (image_url TEXT)');
    $pdo->exec("INSERT INTO products VALUES ('/assets/images/uploads/shared_100%.jpg')");
    $pdo->exec("INSERT INTO product_media VALUES ('https://shop.example.test/assets/images/uploads/shared_100%25.jpg?fit=cover')");
    $pdo->exec("INSERT INTO product_variants VALUES ('assets/images/uploads/shared_100%.jpg')");
    $pdo->exec("INSERT INTO categories VALUES ('/assets/images/uploads/shared_100%.jpg', NULL)");
    $pdo->exec("INSERT INTO banners VALUES ('/assets/images/uploads/other.jpg')");
    $references = \DTBrand\MediaReferenceGuard::findReferences($pdo, 'shared_100%.jpg');
    $tables = array_column($references, 'table');
    $deleteApi = (string)file_get_contents(__DIR__ . '/../api/media/delete.php');
    return in_array('products', $tables, true)
        && in_array('product_media', $tables, true)
        && in_array('product_variants', $tables, true)
        && in_array('categories', $tables, true)
        && !in_array('banners', $tables, true)
        && str_contains($deleteApi, 'MediaReferenceGuard::findReferences($pdo, $filename)')
        && str_contains($deleteApi, "'error' => 'media_in_use'")
        && strpos($deleteApi, 'if ($references !== [])') < strpos($deleteApi, '@unlink($target)');
});

run_test("Sec59.1k: Product editor cleans only unreferenced media after removal, save, or navigation", function() {
    $gallery = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/product-gallery.js');
    $form = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/product-form.js');
    $variants = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/variants.js');
    return str_contains($gallery, "window.dtAdminFetch('/api/media/delete.php'")
        && str_contains($gallery, "window.addEventListener('pagehide'")
        && str_contains($gallery, 'window.dtCleanupDiscardedMedia = function ()')
        && str_contains($gallery, 'window.dtFinalizeMediaSave = function ()')
        && str_contains($gallery, 'existingAtOpen')
        && str_contains($form, "window.dtFinalizeMediaSave()")
        && str_contains($form, "window.dtCleanupDiscardedMedia()")
        && substr_count($variants, 'window.dtCleanupDiscardedMedia()') >= 2;
});

run_test("Sec59.1m: Media library fails safe on read/delete errors and keeps live counts accurate", function() {
    $mediaLibrary = (string)file_get_contents(__DIR__ . '/../admin/products/media/index.php');
    return str_contains($mediaLibrary, '$mediaLoadError = null;')
        && str_contains($mediaLibrary, '$files = @scandir($uploadDir)')
        && str_contains($mediaLibrary, 'is_link($full) || !is_file($full)')
        && str_contains($mediaLibrary, "'modified_at' => \$modifiedAt")
        && str_contains($mediaLibrary, 'rel="noopener noreferrer"')
        && str_contains($mediaLibrary, 'response.ok')
        && str_contains($mediaLibrary, 'data.success !== true')
        && str_contains($mediaLibrary, 'The confirmation dialog is unavailable')
        && str_contains($mediaLibrary, 'navigator.clipboard.writeText(absoluteUrl)')
        && str_contains($mediaLibrary, 'document.execCommand(\'copy\')')
        && str_contains($mediaLibrary, 'function updateMediaStats()')
        && str_contains($mediaLibrary, 'id="mediaTotalSize"');
});

run_test("Sec59.1a: Brand logos use verified raster MIME types and reject SVG", function() {
    $brandApi = (string)file_get_contents(__DIR__ . '/../api/brands.php');
    return str_contains($brandApi, "'image/jpeg' => 'jpg'")
        && str_contains($brandApi, "'image/png' => 'png'")
        && str_contains($brandApi, "'image/webp' => 'webp'")
        && str_contains($brandApi, 'finfo_file($finfo, $uploadedFile[\'tmp_name\'])')
        && !str_contains($brandApi, "'svg'");
});

run_test("Sec59.1b: Product CSV export neutralizes spreadsheet formulas in text fields", function() {
    $exportApi = (string)file_get_contents(__DIR__ . '/../api/products/export.php');
    return str_contains($exportApi, "preg_match('/^(?:[\\t\\r]|[\\s\\x00-\\x1F]*[=+@-])/', \$text)")
        && str_contains($exportApi, "\$scope === 'selected'")
        && str_contains($exportApi, "return \"'\" . \$text;")
        && str_contains($exportApi, "(float)(\$p['retail_price'] ?? 0)")
        && str_contains($exportApi, "(int)(\$p['stock_qty'] ?? 0)");
});

run_test("Sec59.1b0: Selected product export rejects malformed, duplicate, and oversized ID lists", function() {
    $exportApi = (string)file_get_contents(__DIR__ . '/../api/products/export.php');
    return str_contains($exportApi, 'count($rawSelectedIds) <= 5000')
        && str_contains($exportApi, 'preg_match')
        && str_contains($exportApi, 'duplicate IDs');
});

run_test("Sec59.1b0a: Product export rejects malformed scopes, selectors, and methods", function() {
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $scopeArray = invoke_endpoint('api/products/export.php', $superAdmin, ['scope' => ['all']]);
    $idsArray = invoke_endpoint('api/products/export.php', $superAdmin, ['scope' => 'selected', 'ids' => ['1']]);
    $post = invoke_endpoint('api/products/export.php', $superAdmin, [], [], ['REQUEST_METHOD' => 'POST']);
    return $scopeArray['status'] === 400 && ($scopeArray['json']['error'] ?? '') === 'invalid_export_scope'
        && !str_contains($scopeArray['body'], 'Array to string conversion')
        && $idsArray['status'] === 400 && ($idsArray['json']['error'] ?? '') === 'invalid_selection'
        && $post['status'] === 405 && ($post['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec59.1b1: Product CSV importer strips the export BOM from its first header", function() {
    $exportApi = (string)file_get_contents(__DIR__ . '/../api/products/export.php');
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    $importHeaders = (string)file_get_contents(__DIR__ . '/../src/ProductImportCsv.php');
    $headers = str_getcsv("\xEF\xBB\xBFtitle,sku", ',', '"', '');
    $firstKey = strtolower(trim((string)($headers[0] ?? '')));
    $firstKey = preg_replace('/^\xEF\xBB\xBF/', '', $firstKey) ?? $firstKey;
    return str_contains($exportApi, 'fwrite($out, "\\xEF\\xBB\\xBF")')
        && str_contains($importApi, 'ProductImportCsv::mapHeaders($header)')
        && str_contains($importHeaders, "preg_replace('/^\\xEF\\xBB\\xBF/'")
        && $firstKey === 'title';
});

run_test("Sec59.1b14: Product CSV import rejects duplicate and ambiguous field headers before database access", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    $importHeaders = (string)file_get_contents(__DIR__ . '/../src/ProductImportCsv.php');
    return str_contains($importApi, 'ProductImportCsv::mapHeaders($header)')
        && str_contains($importHeaders, 'CSV headers must be unique after case and whitespace normalization')
        && str_contains($importHeaders, 'CSV includes more than one column for ')
        && strpos($importApi, "if (\$headerMapping['error'] !== null)") < strpos($importApi, '$pdo = Database::getConnection()');
});

run_test("Sec59.1b3: Product CSV import enforces the advertised file and batch limits before writes", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    return str_contains($importApi, "25 * 1024 * 1024")
        && str_contains($importApi, "A batch may contain at most 5,000 product rows. Nothing was imported.")
        && strpos($importApi, '$dataRows > 5000') < strpos($importApi, '$pdo = Database::getConnection()')
        && str_contains($importApi, 'rewind($handle)');
});

run_test("Sec59.1b7: Product CSV import rejects SKUs already present in the live catalog", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    return str_contains($importApi, 'SELECT UPPER(sku) AS sku_key FROM products WHERE UPPER(sku) IN (')
        && str_contains($importApi, 'isset($existingSkus[strtoupper($skuIn)])')
        && str_contains($importApi, 'already exists in the catalog')
        && strpos($importApi, '$existingSkus = [];') < strpos($importApi, '$res = ProductCatalog::create($payload)');
});

run_test("Sec59.1b13: Product CSV import rejects SKUs that ProductCatalog would truncate", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    $catalog = (string)file_get_contents(__DIR__ . '/../src/ProductCatalog.php');
    $maxSku = 40;
    $exactLimitSku = str_repeat('A', $maxSku);
    $overLimitSku = $exactLimitSku . 'B';
    return mb_strlen($exactLimitSku, 'UTF-8') === $maxSku
        && mb_strlen($overLimitSku, 'UTF-8') === $maxSku + 1
        && str_contains($catalog, 'mb_substr($sku, 0, 40)')
        && str_contains($importApi, 'mb_strlen($skuIn, \'UTF-8\') > 40')
        && str_contains($importApi, 'SKU exceeds the 40-character catalog limit')
        && strpos($importApi, 'SKU exceeds the 40-character catalog limit') < strpos($importApi, '$res = ProductCatalog::create($payload)');
});

run_test("Sec59.1b8: Product CSV import rejects malformed numeric prices and stock before writes", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    return str_contains($importApi, '$isValidProductImportMoney($priceRaw)')
        && str_contains($importApi, '[0-9]{1,8}')
        && str_contains($importApi, '[0-9]{1,2}')
        && str_contains($importApi, '99999999.99')
        && str_contains($importApi, '(int)$rawValue <= 1000000000')
        && str_contains($importApi, 'invalidNumericField')
        && strpos($importApi, '$invalidNumericField !==') < strpos($importApi, '$res = ProductCatalog::create($payload)');
});

run_test("Sec59.1b9: Product CSV import rejects missing required headers before database access", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    return str_contains($importApi, '$hasTitleColumn')
        && str_contains($importApi, '$hasPriceColumn')
        && str_contains($importApi, 'CSV header must include a title column')
        && strpos($importApi, 'if (!$hasTitleColumn || !$hasPriceColumn)') < strpos($importApi, '$pdo = Database::getConnection()');
});

run_test("Sec59.1b10: Product CSV import rejects unknown statuses instead of defaulting them to in-stock", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    return str_contains($importApi, "['in_stock', 'low_stock', 'out_of_stock', 'draft']")
        && str_contains($importApi, 'invalid product status')
        && strpos($importApi, 'if (!in_array($statusValue') < strpos($importApi, '$res = ProductCatalog::create($payload)');
});

run_test("Sec59.1b11: Product CSV API accepts only files named with the CSV extension", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    return str_contains($importApi, 'if (!str_ends_with($originalName, \'.csv\'))')
        && !str_contains($importApi, 'mime_content_type($upload[\'tmp_name\'])')
        && str_contains($importApi, 'Only .csv files are supported.');
});

run_test("Sec59.1b12: Product CSV API explains upload failures without exposing raw error codes", function() {
    $importApi = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
    return str_contains($importApi, 'UPLOAD_ERR_INI_SIZE =>')
        && str_contains($importApi, 'UPLOAD_ERR_PARTIAL =>')
        && str_contains($importApi, 'UPLOAD_ERR_NO_TMP_DIR =>')
        && str_contains($importApi, 'The server upload limit was exceeded')
        && !str_contains($importApi, 'Upload error code');
});

run_test("Sec59.1b2: Product import template download keeps its object URL alive through browser handoff", function() {
    $importPage = (string)file_get_contents(__DIR__ . '/../admin/products/imports/index.php');
    return str_contains($importPage, "const objectUrl = URL.createObjectURL(blob)")
        && str_contains($importPage, "document.body.appendChild(a)")
        && str_contains($importPage, "window.setTimeout(function() { URL.revokeObjectURL(objectUrl); }, 1000)");
});

run_test("Sec59.1b4: Product import screen hides nonfunctional demo steps and removes false capability claims", function() {
    $importPage = (string)file_get_contents(__DIR__ . '/../admin/products/imports/index.php');
    return str_contains($importPage, 'class="dt-stepper-wrap" style="display:none;"')
        && str_contains($importPage, 'id="stepPane2" class="wp-table-card" hidden')
        && str_contains($importPage, 'id="stepPane6" class="wp-table-card" hidden')
        && str_contains($importPage, 'Known CSV names')
        && str_contains($importPage, 'Duplicate SKUs rejected')
        && !str_contains($importPage, '99.2% Accuracy')
        && !str_contains($importPage, 'Tally, Busy &amp; Excel');
});

run_test("Sec59.1b5: Product import drop zone accepts valid CSV files and rejects unsupported drops", function() {
    $importPage = (string)file_get_contents(__DIR__ . '/../admin/products/imports/index.php');
    return str_contains($importPage, "zone.addEventListener('drop'")
        && str_contains($importPage, "transfer.items.add(file)")
        && str_contains($importPage, "if (!/\\.csv\$/i.test(file.name))")
        && str_contains($importPage, "file.size > 25 * 1024 * 1024")
        && str_contains($importPage, "zone.classList.add('is-dragging')");
});

run_test("Sec59.1b6: Product import prevents duplicate submissions and allows a new batch after results", function() {
    $importPage = (string)file_get_contents(__DIR__ . '/../admin/products/imports/index.php');
    return str_contains($importPage, "if (productImportInProgress) return")
        && str_contains($importPage, "button.disabled = busy")
        && str_contains($importPage, 'function startNewProductImport()')
        && str_contains($importPage, "setProductImportBusy(false)")
        && str_contains($importPage, "Number(data.imported) === 0");
});

run_test("Sec59.1c: Wholesale catalog exports require a portal role and verified live catalog data", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/wholesale.php');
    return str_contains($api, 'dt_api_require_role')
        && str_contains($api, 'export Wholesale B2B rate sheet')
        && str_contains($api, "Database::isMockMode()")
        && str_contains($api, 'catalog_data_incomplete')
        && str_contains($api, "['json', 'csv']");
});

run_test("Sec59.1c1: Wholesale CSV includes every MOQ tier exposed by the catalog API", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/wholesale.php');
    return str_contains($api, "'single_moq' => (int)(\$p['moq_lots']['single'] ?? 1)")
        && str_contains($api, "'half_set_moq' => (int)(\$p['moq_lots']['half_set'] ?? 4)")
        && str_contains($api, "'full_set_moq' => (int)(\$p['moq_lots']['full_set'] ?? 8)")
        && str_contains($api, "'master_bale_moq' => (int)(\$p['moq_lots']['master_bale'] ?? 24)")
        && str_contains($api, "'Single Piece MOQ'")
        && str_contains($api, "\$row['single_moq']");
});

run_test("Sec59.1d: Retailer catalog exports require a portal role and verified live catalog data", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/retailer.php');
    return str_contains($api, 'dt_api_require_role')
        && str_contains($api, 'export Retailer B2B catalog')
        && str_contains($api, "Database::isMockMode()")
        && str_contains($api, 'catalog_data_incomplete')
        && str_contains($api, "['json', 'csv']");
});

run_test("Sec59.2: Upload Directory .htaccess Exists & Blocks Script Execution", function() {
    $uploadDir = realpath(__DIR__ . '/../assets/images/uploads');
    if (!$uploadDir || !is_dir($uploadDir)) {
        mkdir(__DIR__ . '/../assets/images/uploads', 0755, true);
        $uploadDir = realpath(__DIR__ . '/../assets/images/uploads');
    }

    $htaccess = $uploadDir . '/.htaccess';
    if (!file_exists($htaccess)) {
        // Trigger upload.php in admin mode to generate .htaccess if missing
        invoke_endpoint('api/upload.php', ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'admin']], [], ['action' => 'upload']);
    }

    if (!file_exists($htaccess)) {
        return false;
    }

    $content = file_get_contents($htaccess);
    return strpos($content, 'php_flag engine off') !== false
        && strpos($content, 'Require all denied') !== false;
});

// ============================================================================
// SECTION 60 & 61: SECURITY HEADERS & HTTPS COOKIE SECURITY
// ============================================================================
echo "--- Sections 60 & 61: Security Headers & HTTPS Cookie Security ---\n";

run_test("Sec60.1: cors_headers() Whitelists CSRF Headers", function() {
    $code = "<?php
    require_once " . var_export(realpath(__DIR__ . '/../api/cors.php'), true) . ";
    cors_headers();
    echo json_encode(cors_get_sent_headers());
    ";
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open('php', $descriptors, $pipes);
    fwrite($pipes[0], $code);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $headers = json_decode((string)$out, true) ?: [];

    $allowHeaders = '';
    foreach ($headers as $h) {
        if (stripos($h, 'Access-Control-Allow-Headers:') === 0) {
            $allowHeaders = $h;
            break;
        }
    }

    return stripos($allowHeaders, 'X-CSRF-Token') !== false
        && stripos($allowHeaders, 'X-XSRF-Token') !== false
        && stripos($allowHeaders, 'X-DT-Cart-Owner') !== false
        && stripos($allowHeaders, 'X-DT-Account-Owner') !== false;
});

run_test("Sec60.2: cors_headers() Enforces Permissions-Policy & Frame Options", function() {
    $code = "<?php
    require_once " . var_export(realpath(__DIR__ . '/../api/cors.php'), true) . ";
    cors_headers();
    echo json_encode(cors_get_sent_headers());
    ";
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open('php', $descriptors, $pipes);
    fwrite($pipes[0], $code);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $headers = json_decode((string)$out, true) ?: [];

    $hasPermissionsPolicy = false;
    $hasFrameOptions = false;
    $hasContentTypeOptions = false;
    $hasStrictApiCsp = false;

    foreach ($headers as $h) {
        if (stripos($h, 'Permissions-Policy:') === 0 && stripos($h, 'geolocation=()') !== false) {
            $hasPermissionsPolicy = true;
        }
        if (stripos($h, 'X-Frame-Options: SAMEORIGIN') === 0) {
            $hasFrameOptions = true;
        }
        if (stripos($h, 'X-Content-Type-Options: nosniff') === 0) {
            $hasContentTypeOptions = true;
        }
        if (stripos($h, 'Content-Security-Policy:') === 0
            && stripos($h, "default-src 'none'") !== false
            && stripos($h, "frame-ancestors 'none'") !== false
            && stripos($h, 'unsafe-inline') === false) {
            $hasStrictApiCsp = true;
        }
    }

    return $hasPermissionsPolicy && $hasFrameOptions && $hasContentTypeOptions && $hasStrictApiCsp;
});

run_test("Sec60.2a: Root HTML responses receive non-breaking CSP baseline restrictions", function() {
    $htaccess = (string)file_get_contents(__DIR__ . '/../.htaccess');
    return preg_match('/^\s*Header append Content-Security-Policy "object-src \'none\'; base-uri \'self\'; frame-ancestors \'self\'"\s*$/mi', $htaccess) === 1;
});

run_test("Sec60.2b: Shared PHP partials cannot be requested directly over HTTP", function() {
    $htaccess = (string)file_get_contents(__DIR__ . '/../.htaccess');
    return preg_match('/^\s*RewriteRule\s+\^\([^)]*\bShared\b[^)]*\)\/\s+-\s+\[F,L,NC\]\s*$/mi', $htaccess) === 1;
});

run_test("Sec60.3: cors_headers() Enforces HSTS on HTTPS Requests", function() {
    $code = "<?php
    \$_SERVER['HTTPS'] = 'on';
    require_once " . var_export(realpath(__DIR__ . '/../api/cors.php'), true) . ";
    cors_headers();
    echo json_encode(cors_get_sent_headers());
    ";
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open('php', $descriptors, $pipes);
    fwrite($pipes[0], $code);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $headers = json_decode((string)$out, true) ?: [];

    $hasHsts = false;
    foreach ($headers as $h) {
        if (stripos($h, 'Strict-Transport-Security:') === 0 && stripos($h, 'max-age=31536000') !== false) {
            $hasHsts = true;
            break;
        }
    }

    return $hasHsts;
});

run_test("Sec61.1: Session Cookies Configured with HttpOnly & SameSite Lax", function() {
    $code = "<?php
    require_once " . var_export(realpath(__DIR__ . '/../config/session.php'), true) . ";
    echo json_encode([
        'httponly' => ini_get('session.cookie_httponly'),
        'samesite' => ini_get('session.cookie_samesite')
    ]);
    ";
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open('php', $descriptors, $pipes);
    fwrite($pipes[0], $code);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);
    $data = json_decode((string)$out, true) ?: [];

    return ($data['httponly'] === '1' || $data['httponly'] === true)
        && strtolower((string)$data['samesite']) === 'lax';
});

run_test("Sec61.2: Attribute API rejects malformed actions, IDs, text, and values JSON", function() {
    $action = invoke_endpoint('api/attributes.php', null, [], ['action' => ['delete']]);
    $id = invoke_endpoint('api/attributes.php', null, [], ['action' => 'delete', 'id' => ['1']]);
    $name = invoke_endpoint('api/attributes.php', null, [], ['action' => 'create', 'name' => ['Bad']]);
    $values = invoke_endpoint('api/attributes.php', null, [], ['action' => 'create', 'name' => 'Size', 'values' => '{bad json']);
    return $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $id['status'] === 400 && ($id['json']['error'] ?? '') === 'invalid_id'
        && $name['status'] === 400 && ($name['json']['error'] ?? '') === 'invalid_field'
        && $values['status'] === 400 && ($values['json']['error'] ?? '') === 'invalid_field';
});

run_test("Sec61.3: Variant API validates write amounts, matrices, bulk rows, and export selectors", function() {
    $action = invoke_endpoint('api/variants.php', null, [], ['action' => ['save']]);
    $price = invoke_endpoint('api/variants.php', null, [], ['action' => 'save', 'price' => ['12']]);
    $priceOverflow = invoke_endpoint('api/variants.php', null, [], ['action' => 'save', 'price' => '100000000.00']);
    $pricePrecision = invoke_endpoint('api/variants.php', null, [], ['action' => 'save', 'price' => 12.345]);
    $matrix = invoke_endpoint('api/variants.php', null, [], ['action' => 'generate_matrix', 'color_ids' => [['1']]]);
    $bulk = invoke_endpoint('api/variants.php', null, [], ['action' => 'bulk_update', 'variants' => [['id' => 1, 'price' => ['10']]]]);
    $bulkOverflow = invoke_endpoint('api/variants.php', null, [], ['action' => 'bulk_update', 'variants' => [['id' => 1, 'price' => '100000000.00']]]);
    $bulkPrecision = invoke_endpoint('api/variants.php', null, [], ['action' => 'bulk_update', 'variants' => [['id' => 1, 'price' => 12.345]]]);
    $export = invoke_endpoint('api/variants.php', null, ['action' => 'export', 'ids' => ['1']]);
    return $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $price['status'] === 400 && ($price['json']['error'] ?? '') === 'invalid_amount'
        && $priceOverflow['status'] === 400 && ($priceOverflow['json']['field'] ?? '') === 'price'
        && $pricePrecision['status'] === 400 && ($pricePrecision['json']['field'] ?? '') === 'price'
        && $matrix['status'] === 400 && ($matrix['json']['error'] ?? '') === 'invalid_matrix'
        && $bulk['status'] === 400 && ($bulk['json']['error'] ?? '') === 'invalid_variants'
        && $bulkOverflow['status'] === 400 && ($bulkOverflow['json']['field'] ?? '') === 'price'
        && $bulkPrecision['status'] === 400 && ($bulkPrecision['json']['field'] ?? '') === 'price'
        && $export['status'] === 400 && ($export['json']['error'] ?? '') === 'invalid_selection';
});

run_test("Sec61.3a: Variant API blocks full-set membership edits while stock is reserved", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $setup = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT, stock_qty INTEGER DEFAULT 0)",
        "INSERT INTO products (id, sku, stock_qty) VALUES (1, 'DT-LOCK', 2)",
        "CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, color_id INTEGER, color_name TEXT, size_id INTEGER, size_name TEXT, sku TEXT, stock_qty INTEGER DEFAULT 0, mrp NUMERIC DEFAULT 0, price NUMERIC DEFAULT 0, wholesale_price NUMERIC DEFAULT 0, reseller_price NUMERIC DEFAULT 0, image TEXT DEFAULT '', status TEXT DEFAULT 'active')",
        "INSERT INTO product_variants (id, product_id, color_name, size_name, sku, stock_qty, mrp, price, status) VALUES (1, 1, 'Ruby', 'Free Size', 'DT-LOCK-RUBY', 0, 100, 80, 'active')",
        "CREATE TABLE product_colors (id INTEGER PRIMARY KEY, name TEXT)",
        "INSERT INTO product_colors (id, name) VALUES (1, 'Ruby')",
        "CREATE TABLE product_sizes (id INTEGER PRIMARY KEY, name TEXT)",
        "INSERT INTO product_sizes (id, name) VALUES (1, 'Free Size')",
        "CREATE TABLE orders (id INTEGER PRIMARY KEY, payment_status TEXT, fulfillment_status TEXT, order_status TEXT, stock_decremented INTEGER DEFAULT 0, notes TEXT)",
        "INSERT INTO orders VALUES (1, 'pending', 'processing', 'processing', 1, '[stock_reserved]')",
        "CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, variant_id INTEGER, selling_type TEXT)",
        "INSERT INTO order_items VALUES (1, 1, 1, NULL, 'full_set')"
    ];
    $save = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'save', 'id' => 1, 'product_id' => 1, 'color_name' => 'Changed Ruby',
        'size_name' => 'Free Size', 'sku' => 'DT-LOCK-RUBY', 'stock_qty' => 0,
        'idempotency_key' => str_repeat('a', 64),
        'price' => 80, 'mrp' => 100, 'wholesale_price' => 0, 'reseller_price' => 0,
        'image' => '', 'status' => 'active', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT color_name FROM product_variants WHERE id = 1');
    $matrix = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'generate_matrix', 'product_id' => 1, 'color_ids' => [1], 'size_ids' => [1],
        'base_price' => 80, 'base_mrp' => 100, 'base_stock' => 0, 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT COUNT(*) AS variant_count FROM product_variants');
    $delete = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'delete', 'id' => 1, 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT COUNT(*) AS variant_count FROM product_variants');
    $lockMessage = "Full-set variants are locked while an unpaid order can still be cancelled. Cancel or finish that order before changing the active variant set.";
    return $save['status'] === 409 && ($save['json']['message'] ?? '') === $lockMessage
        && ($save['inspect'][0]['color_name'] ?? '') === 'Ruby'
        && $matrix['status'] === 409 && ($matrix['json']['message'] ?? '') === $lockMessage
        && (int)($matrix['inspect'][0]['variant_count'] ?? 0) === 1
        && $delete['status'] === 409 && ($delete['json']['message'] ?? '') === $lockMessage
        && (int)($delete['inspect'][0]['variant_count'] ?? 0) === 1;
});

run_test("Sec61.3b: Variant stock writes require retry-safe request keys", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $newVariant = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'create', 'product_id' => 1, 'stock_qty' => 4, 'csrf_token' => 'test-csrf'
    ]);
    $defaultStockVariant = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'save', 'product_id' => 1, 'csrf_token' => 'test-csrf'
    ]);
    $matrix = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'generate_matrix', 'product_id' => 1, 'color_ids' => [], 'size_ids' => [],
        'base_stock' => 4, 'csrf_token' => 'test-csrf'
    ]);
    $bulk = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'bulk_update', 'variants' => [['id' => 1, 'stock_qty' => 4]], 'csrf_token' => 'test-csrf'
    ]);
    $malformed = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'create', 'product_id' => 1, 'stock_qty' => 4,
        'idempotency_key' => ['not-a-string'], 'csrf_token' => 'test-csrf'
    ]);
    return $newVariant['status'] === 400 && ($newVariant['json']['error'] ?? '') === 'idempotency_key_required'
        && $defaultStockVariant['status'] === 400 && ($defaultStockVariant['json']['error'] ?? '') === 'idempotency_key_required'
        && $matrix['status'] === 400 && ($matrix['json']['error'] ?? '') === 'idempotency_key_required'
        && $bulk['status'] === 400 && ($bulk['json']['error'] ?? '') === 'idempotency_key_required'
        && $malformed['status'] === 400 && ($malformed['json']['error'] ?? '') === 'invalid_idempotency_key';
});

run_test("Sec61.3e: Variant stock changes require the separate inventory adjustment grant", function() {
    $catalogStaff = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 3, 'name' => 'Test Catalog', 'role' => 'catalog_staff'],
        'csrf_token' => 'variant-stock-permission-csrf',
    ];
    $requestKey = str_repeat('a', 64);
    $csrf = 'variant-stock-permission-csrf';
    $create = invoke_endpoint('api/variants.php', $catalogStaff, [], [
        'action' => 'create', 'product_id' => 1, 'sku' => 'VARIANT-RBAC-1', 'stock_qty' => 3,
        'idempotency_key' => $requestKey, 'csrf_token' => $csrf,
    ]);
    $save = invoke_endpoint('api/variants.php', $catalogStaff, [], [
        'action' => 'save', 'id' => 1, 'product_id' => 1, 'stock_qty' => 3,
        'idempotency_key' => $requestKey, 'csrf_token' => $csrf,
    ]);
    $matrix = invoke_endpoint('api/variants.php', $catalogStaff, [], [
        'action' => 'generate_matrix', 'product_id' => 1, 'color_ids' => [], 'size_ids' => [],
        'base_stock' => 3, 'idempotency_key' => $requestKey, 'csrf_token' => $csrf,
    ]);
    $bulk = invoke_endpoint('api/variants.php', $catalogStaff, [], [
        'action' => 'bulk_update', 'variants' => [['id' => 1, 'stock_qty' => 3]],
        'idempotency_key' => $requestKey, 'csrf_token' => $csrf,
    ]);
    foreach ([$create, $save, $matrix, $bulk] as $response) {
        if ($response['status'] !== 403 || ($response['json']['error'] ?? '') !== 'forbidden') return false;
    }
    return true;
});

run_test("Sec61.3c: Variant edits preserve saved stock when stock_qty is omitted", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $schema = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT, stock_qty INTEGER DEFAULT 0)",
        "INSERT INTO products VALUES (1, 'DT-VAR-PRODUCT', 30)",
        "CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, color_id INTEGER, color_name TEXT, size_id INTEGER, size_name TEXT, sku TEXT, stock_qty INTEGER DEFAULT 0, mrp NUMERIC DEFAULT 0, price NUMERIC DEFAULT 0, wholesale_price NUMERIC DEFAULT 0, reseller_price NUMERIC DEFAULT 0, image TEXT DEFAULT '', status TEXT DEFAULT 'active')",
        "INSERT INTO product_variants (id, product_id, color_name, size_name, sku, stock_qty, mrp, price) VALUES (1, 1, 'Ruby', 'Free Size', 'DT-VAR-RUBY', 7, 100, 80)",
        "CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY, product_id INTEGER, variant_id INTEGER, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT)"
    ];
    $save = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'save', 'id' => 1, 'product_id' => 1, 'color_name' => 'Ruby',
        'size_name' => 'Free Size', 'sku' => 'DT-VAR-RUBY', 'price' => 85, 'mrp' => 100,
        'wholesale_price' => 0, 'reseller_price' => 0, 'image' => '', 'status' => 'active',
        'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT stock_qty FROM product_variants WHERE id = 1');
    return $save['status'] === 200 && ($save['json']['success'] ?? false) === true
        && (int)($save['inspect'][0]['stock_qty'] ?? -1) === 7;
});

run_test("Sec61.3d: Variant stock writes fail closed when retry-safe ledger columns are missing", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $schema = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT, stock_qty INTEGER DEFAULT 0)",
        "INSERT INTO products VALUES (1, 'DT-VAR-PRODUCT', 30)",
        "CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, color_id INTEGER, color_name TEXT, size_id INTEGER, size_name TEXT, sku TEXT, stock_qty INTEGER DEFAULT 0, mrp NUMERIC DEFAULT 0, price NUMERIC DEFAULT 0, wholesale_price NUMERIC DEFAULT 0, reseller_price NUMERIC DEFAULT 0, image TEXT DEFAULT '', status TEXT DEFAULT 'active')",
        "INSERT INTO product_variants (id, product_id, color_name, size_name, sku, stock_qty, mrp, price) VALUES (1, 1, 'Ruby', 'Free Size', 'DT-VAR-RUBY', 7, 100, 80)",
        "CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY, product_id INTEGER, variant_id INTEGER, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT)"
    ];
    $save = invoke_endpoint('api/variants.php', $admin, [], [
        'action' => 'save', 'id' => 1, 'product_id' => 1, 'color_name' => 'Ruby',
        'size_name' => 'Free Size', 'sku' => 'DT-VAR-RUBY', 'stock_qty' => 8,
        'idempotency_key' => str_repeat('c', 64), 'price' => 85, 'mrp' => 100,
        'wholesale_price' => 0, 'reseller_price' => 0, 'image' => '', 'status' => 'active',
        'csrf_token' => 'test-csrf'
    ], [], $schema, 'SELECT stock_qty FROM product_variants WHERE id = 1');
    return $save['status'] === 503 && ($save['json']['error'] ?? '') === 'idempotency_schema_unavailable'
        && (int)($save['inspect'][0]['stock_qty'] ?? -1) === 7;
});

run_test("Sec61.4: Brand API rejects malformed actions, IDs, text, and status", function() {
    $action = invoke_endpoint('api/brands.php', null, [], ['action' => ['create']]);
    $id = invoke_endpoint('api/brands.php', null, [], ['action' => 'delete', 'id' => ['1']]);
    $description = invoke_endpoint('api/brands.php', null, [], ['action' => 'create', 'description' => ['x']]);
    $status = invoke_endpoint('api/brands.php', null, [], ['action' => 'create', 'status' => 'pending']);
    $method = invoke_endpoint('api/brands.php', null, [], [], ['REQUEST_METHOD' => 'PUT']);
    return $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $id['status'] === 400 && ($id['json']['error'] ?? '') === 'invalid_id'
        && $description['status'] === 400 && ($description['json']['error'] ?? '') === 'invalid_field'
        && $status['status'] === 400 && ($status['json']['error'] ?? '') === 'invalid_field'
        && $method['status'] === 405 && ($method['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec61.4a: Attribute writes preserve unique keys, canonical types, and saved terms", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Test Owner'], 'csrf_token' => 'test-csrf'];
    $setup = [
        "CREATE TABLE product_attributes (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, type TEXT NOT NULL, values_json TEXT, status TEXT DEFAULT 'active', created_at TEXT, updated_at TEXT)",
        "INSERT INTO product_attributes (name, slug, type, values_json) VALUES ('Color', 'color', 'swatch', '[{\"name\":\"Silk\",\"hex\":null}]')"
    ];
    $duplicate = invoke_endpoint('api/attributes.php', $admin, [], [
        'action' => 'create', 'name' => 'Replacement', 'slug' => 'color', 'type' => 'text', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT name, type, values_json FROM product_attributes WHERE slug = \'color\'');
    $invalidType = invoke_endpoint('api/attributes.php', $admin, [], [
        'action' => 'create', 'name' => 'Pattern', 'slug' => 'pattern', 'type' => 'unsupported', 'csrf_token' => 'test-csrf'
    ], [], $setup);
    $invalidHex = invoke_endpoint('api/attributes.php', $admin, [], [
        'action' => 'add_term', 'id' => '1', 'term_name' => 'Red', 'hex' => 'red', 'csrf_token' => 'test-csrf'
    ], [], $setup);
    $duplicateTerm = invoke_endpoint('api/attributes.php', $admin, [], [
        'action' => 'add_term', 'id' => '1', 'term_name' => 'Silk', 'hex' => '', 'csrf_token' => 'test-csrf'
    ], [], $setup);
    $missing = invoke_endpoint('api/attributes.php', $admin, [], [
        'action' => 'update', 'id' => '999', 'name' => 'Missing', 'csrf_token' => 'test-csrf'
    ], [], $setup);
    return $duplicate['status'] === 409
        && ($duplicate['inspect'][0]['name'] ?? '') === 'Color'
        && $invalidType['status'] === 400
        && $invalidHex['status'] === 400
        && $duplicateTerm['status'] === 409
        && $missing['status'] === 404;
});

run_test("Sec61.4b: Brand edits clear optional fields, protect assigned products, and report missing rows", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Test Owner'], 'csrf_token' => 'test-csrf'];
    $setup = [
        "CREATE TABLE product_brands (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, description TEXT, logo_url TEXT, seo_title TEXT, seo_description TEXT, tier TEXT, status TEXT DEFAULT 'active', created_at TEXT, updated_at TEXT)",
        "INSERT INTO product_brands (name, slug, description, seo_title, seo_description, tier) VALUES ('Brand One', 'brand-one', 'Old description', 'Old SEO title', 'Old SEO description', 'Old tier')",
        "CREATE TABLE products (id INTEGER PRIMARY KEY AUTOINCREMENT, brand_id INTEGER, stock_qty INTEGER DEFAULT 0, wholesale_price NUMERIC DEFAULT 0)",
        "INSERT INTO products (brand_id, stock_qty, wholesale_price) VALUES (1, 4, 250)"
    ];
    $clear = invoke_endpoint('api/brands.php', $admin, [], [
        'action' => 'update', 'id' => '1', 'description' => '', 'tier' => '', 'seo_title' => '', 'seo_description' => '', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT description, tier, seo_title, seo_description FROM product_brands WHERE id = 1');
    $linkedDelete = invoke_endpoint('api/brands.php', $admin, [], [
        'action' => 'delete', 'id' => '1', 'csrf_token' => 'test-csrf'
    ], [], $setup);
    $missingDelete = invoke_endpoint('api/brands.php', $admin, [], [
        'action' => 'delete', 'id' => '99', 'csrf_token' => 'test-csrf'
    ], [], $setup);
    return $clear['status'] === 200
        && array_key_exists('description', $clear['inspect'][0] ?? [])
        && $clear['inspect'][0]['description'] === null
        && array_key_exists('tier', $clear['inspect'][0] ?? [])
        && $clear['inspect'][0]['tier'] === null
        && array_key_exists('seo_title', $clear['inspect'][0] ?? [])
        && $clear['inspect'][0]['seo_title'] === null
        && array_key_exists('seo_description', $clear['inspect'][0] ?? [])
        && $clear['inspect'][0]['seo_description'] === null
        && $linkedDelete['status'] === 409
        && ($linkedDelete['json']['error'] ?? '') === 'brand_in_use'
        && $missingDelete['status'] === 404;
});

run_test("Sec61.4c: Product editor, save API, filters, and duplicate path share brand IDs", function() {
    $productForm = (string)file_get_contents(__DIR__ . '/../admin/products/components/product-form.php');
    $formScript = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/product-form.js');
    $productApi = (string)file_get_contents(__DIR__ . '/../api/products.php');
    $catalog = (string)file_get_contents(__DIR__ . '/../src/ProductCatalog.php');
    $productIndex = (string)file_get_contents(__DIR__ . '/../admin/products/index.php');
    $brandEdit = (string)file_get_contents(__DIR__ . '/../admin/products/brands/edit.php');
    $shop = (string)file_get_contents(__DIR__ . '/../shop.php');
    $taxonomyMigration = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_18_000001_reconcile_product_taxonomy_schema.sql');
    return str_contains($productForm, 'id="pFormBrand"')
        && str_contains($productForm, 'FROM product_brands WHERE status = \'active\'')
        && str_contains($formScript, "payload.brand_id = parseInt(brandSelect.value, 10) || 0")
        && str_contains($productApi, "['id', 'category_id', 'subcategory_id', 'variant_id', 'brand_id']")
        && str_contains($catalog, "SELECT id FROM product_brands WHERE id = ? AND status = 'active' LIMIT 1")
        && str_contains($catalog, "'brand_id' => " . '$brandId')
        && str_contains($catalog, "'brand_id', 'category_name'")
        && str_contains($productIndex, 'data-brand-id=')
        && str_contains($brandEdit, 'WHERE brand_id = ?')
        && str_contains($brandEdit, '/shop.php?brand=')
        && str_contains($shop, "array_key_exists('brand', \$_GET)")
        && str_contains($shop, "status = 'active' LIMIT 1")
        && str_contains($shop, "(int)(\$product['brand_id'] ?? 0) === (int)\$selectedBrand['id']")
        && str_contains($shop, 'Brand Collection')
        && str_contains($taxonomyMigration, 'ADD COLUMN `values_json` TEXT NULL')
        && str_contains($taxonomyMigration, 'ADD COLUMN `seo_title` VARCHAR(255) NULL')
        && str_contains($taxonomyMigration, 'ADD COLUMN `seo_description` VARCHAR(500) NULL')
        && str_contains($taxonomyMigration, 'SET p.`brand_id` = b.`id`');
});

run_test("Sec61.5: Category API validates action, fields, bulk IDs, and reorder rows", function() {
    $action = invoke_endpoint('api/categories.php', null, [], ['action' => ['delete']]);
    $id = invoke_endpoint('api/categories.php', null, [], ['action' => 'delete', 'id' => ['1']]);
    $name = invoke_endpoint('api/categories.php', null, [], ['action' => 'create', 'name' => ['Bad']]);
    $bulk = invoke_endpoint('api/categories.php', null, [], ['action' => 'bulk_delete', 'ids' => [['1'], '2']]);
    $order = invoke_endpoint('api/categories.php', null, [], ['action' => 'reorder', 'items' => [['id' => 1, 'order' => ['2']]]]);
    $method = invoke_endpoint('api/categories.php', null, [], [], ['REQUEST_METHOD' => 'PUT']);
    return $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $id['status'] === 400 && ($id['json']['error'] ?? '') === 'invalid_id'
        && $name['status'] === 400 && ($name['json']['error'] ?? '') === 'invalid_field'
        && $bulk['status'] === 400 && ($bulk['json']['error'] ?? '') === 'invalid_ids'
        && $order['status'] === 400 && ($order['json']['error'] ?? '') === 'invalid_order'
        && $method['status'] === 405 && ($method['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec61.5d: Category rename is atomic, duplicate names are rejected, and reference checks fail closed", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Test Owner'], 'csrf_token' => 'test-csrf'];
    $setup = [
        "CREATE TABLE categories (id INTEGER PRIMARY KEY, name TEXT NOT NULL, slug TEXT NOT NULL, description TEXT, image TEXT, banner_image TEXT, products_count INTEGER DEFAULT 0, display_order INTEGER DEFAULT 0, status TEXT DEFAULT 'active', created_at TEXT)",
        "INSERT INTO categories (id, name, slug) VALUES (1, 'Old Name', 'old-name')",
        "INSERT INTO categories (id, name, slug) VALUES (2, 'Existing Name', 'existing-name')",
        "CREATE TABLE products (id INTEGER PRIMARY KEY, category_id INTEGER, category_name TEXT, subcategory_id INTEGER)",
        "INSERT INTO products (id, category_id, category_name) VALUES (11, 1, 'Old Name')"
    ];
    $rename = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'update', 'id' => '1', 'name' => 'Renamed', 'slug' => 'renamed', 'status' => 'active', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT c.name, p.category_name FROM categories c JOIN products p ON p.category_id = c.id WHERE c.id = 1');
    $duplicate = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'update', 'id' => '1', 'name' => 'Existing Name', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT name FROM categories WHERE id = 1');
    $linkedDelete = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'delete', 'id' => '1', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT name FROM categories WHERE id = 1');
    $failedReferenceCheck = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'delete', 'id' => '1', 'csrf_token' => 'test-csrf'
    ], [], array_slice($setup, 0, 3), 'SELECT name FROM categories WHERE id = 1');
    $rollbackSetup = array_merge(array_slice($setup, 0, 3), [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, category_id INTEGER)",
        "INSERT INTO products (id, category_id) VALUES (11, 1)"
    ]);
    $rollback = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'update', 'id' => '1', 'name' => 'Renamed', 'csrf_token' => 'test-csrf'
    ], [], $rollbackSetup, 'SELECT name FROM categories WHERE id = 1');
    $bulkDuplicates = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'bulk_delete', 'ids' => ['2', '2'], 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT COUNT(*) AS n FROM categories WHERE id = 2');
    $tooLongName = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'create', 'name' => str_repeat('A', 101), 'csrf_token' => 'test-csrf'
    ], [], $setup);

    $checks = [
        $rename['status'] === 200,
        ($rename['json']['success'] ?? false) === true,
        ($rename['inspect'][0]['name'] ?? '') === 'Renamed',
        ($rename['inspect'][0]['category_name'] ?? '') === 'Renamed',
        ($duplicate['json']['success'] ?? true) === false,
        ($duplicate['inspect'][0]['name'] ?? '') === 'Old Name',
        $linkedDelete['status'] === 409,
        ($linkedDelete['inspect'][0]['name'] ?? '') === 'Old Name',
        $failedReferenceCheck['status'] === 503,
        ($failedReferenceCheck['inspect'][0]['name'] ?? '') === 'Old Name',
        ($rollback['json']['success'] ?? true) === false,
        ($rollback['inspect'][0]['name'] ?? '') === 'Old Name',
        ($bulkDuplicates['json']['affected_count'] ?? 0) === 1,
        ($bulkDuplicates['json']['skipped_count'] ?? -1) === 0,
        (int)($bulkDuplicates['inspect'][0]['n'] ?? -1) === 0,
        ($tooLongName['json']['success'] ?? true) === false
    ];
    if (in_array(false, $checks, true)) {
        error_log('[TEST DIAGNOSTIC] Category regression results: ' . json_encode([
            'rename' => [$rename['status'], $rename['json'], $rename['inspect']],
            'duplicate' => [$duplicate['json'], $duplicate['inspect']],
            'linked_delete' => [$linkedDelete['status'], $linkedDelete['json']],
            'failed_reference' => [$failedReferenceCheck['status'], $failedReferenceCheck['json']],
            'rollback' => [$rollback['json'], $rollback['inspect']],
            'bulk_duplicates' => [$bulkDuplicates['json'], $bulkDuplicates['inspect']],
            'too_long_name' => $tooLongName['json']
        ]));
    }
    return !in_array(false, $checks, true);
});

run_test("Sec61.5e: Subcategory admin filters combine, edits preserve descriptions, and failed deletes stay visible", function() {
    $list = (string)file_get_contents(__DIR__ . '/../admin/products/subcategories/index.php');
    $add = (string)file_get_contents(__DIR__ . '/../admin/products/subcategories/add.php');
    $edit = (string)file_get_contents(__DIR__ . '/../admin/products/subcategories/edit.php');
    $categoryJs = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/categories.js');
    $categoryApi = (string)file_get_contents(__DIR__ . '/../api/categories.php');
    return str_contains($list, 'p.subcategory_id IS NULL AND p.category_id = s.category_id')
        && str_contains($list, 'data-parent-id=')
        && str_contains($list, 'function applySubcatFilters()')
        && str_contains($list, 'matchesSearch && matchesParent')
        && !str_contains($list, '.catch(() => window.location.reload())')
        && str_contains($add, "params.append('description'")
        && str_contains($edit, "SELECT id, name, slug, category_id, description, status FROM subcategories")
        && str_contains($edit, 'id="subcatDescription"')
        && str_contains($edit, "params.append('description'")
        && str_contains($edit, 'Subcategory data is temporarily unavailable')
        && str_contains($add, 'Parent categories could not be loaded')
        && str_contains($categoryJs, 'delete confirmation is unavailable')
        && str_contains($categoryApi, "http_response_code(409);")
        && str_contains($categoryApi, "'error' => 'duplicate_subcategory'")
        && str_contains($categoryApi, 'dt_category_subcategory_product_count');
});

run_test("Sec61.5f: Subcategory duplicate and linked-product guards preserve saved rows", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin', 'name' => 'Test Owner'], 'csrf_token' => 'test-csrf'];
    $setup = [
        "CREATE TABLE categories (id INTEGER PRIMARY KEY, name TEXT NOT NULL, slug TEXT NOT NULL, display_order INTEGER DEFAULT 0, status TEXT DEFAULT 'active')",
        "INSERT INTO categories (id, name, slug) VALUES (1, 'Sarees', 'sarees')",
        "CREATE TABLE subcategories (id INTEGER PRIMARY KEY, category_id INTEGER, name TEXT NOT NULL, slug TEXT NOT NULL, description TEXT, status TEXT DEFAULT 'active')",
        "INSERT INTO subcategories (id, category_id, name, slug, description) VALUES (7, 1, 'Silk', 'silk', 'Saved description')",
        "CREATE TABLE products (id INTEGER PRIMARY KEY, category_id INTEGER, subcategory_id INTEGER, subcategory TEXT)",
        "INSERT INTO products (id, category_id, subcategory_id, subcategory) VALUES (22, 1, 7, 'Silk')"
    ];
    $duplicate = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'create_subcategory', 'category_id' => '1', 'name' => 'Silk', 'description' => 'New description', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT description FROM subcategories WHERE id = 7');
    $delete = invoke_endpoint('api/categories.php', $admin, [], [
        'action' => 'delete_subcategory', 'id' => '7', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT description FROM subcategories WHERE id = 7');
    return $duplicate['status'] === 409
        && ($duplicate['json']['error'] ?? '') === 'duplicate_subcategory'
        && ($duplicate['inspect'][0]['description'] ?? '') === 'Saved description'
        && $delete['status'] === 409
        && ($delete['inspect'][0]['description'] ?? '') === 'Saved description';
});

run_test("Sec61.5a: Category admin controls reflect real status and use persisted bulk actions", function() {
    $table = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/category-table.php');
    $filters = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/category-filters.php');
    $bulk = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/bulk-actions.php');
    $categoryJs = (string)file_get_contents(__DIR__ . '/../admin/catalogue/assets/js/categories.js');
    $productCategoryJs = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/categories.js');
    $productCategoryIndex = (string)file_get_contents(__DIR__ . '/../admin/products/categories/index.php');
    return str_contains($table, "data-status=\"<?= \$catStatus === 'Active' ? 'active' : 'inactive' ?>\"")
        && !str_contains($table, 'toggleFeatured')
        && !str_contains($filters, 'Mark as Featured')
        && !str_contains($filters, 'Active (14)')
        && !str_contains($filters, 'Inactive (2)')
        && str_contains($bulk, "applyBulkAction('activate', 'cat-row-chk')")
        && str_contains($bulk, "applyBulkAction('deactivate', 'cat-row-chk')")
        && str_contains($bulk, "applyBulkAction('delete', 'cat-row-chk')")
        && !str_contains($bulk, 'showToast(\'Selected items')
        && !str_contains($categoryJs, 'toggleFeatured')
        && str_contains($productCategoryIndex, 'matchesSearch && matchesStatus')
        && str_contains($productCategoryIndex, 'rows[i].style.display === \'none\'')
        && str_contains($productCategoryJs, 'delete confirmation is unavailable');
});

run_test("Sec61.5b: Store navigation rejects malformed links and keeps builder feedback in sync", function() {
    $contentApi = (string)file_get_contents(__DIR__ . '/../api/content.php');
    $contentManager = (string)file_get_contents(__DIR__ . '/../src/ContentManager.php');
    $navigationJs = (string)file_get_contents(__DIR__ . '/../admin/catalogue/assets/js/navigation.js');
    $navigationBuilder = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/navigation-builder.php');
    return str_contains($contentApi, '!array_is_list($items)')
        && str_contains($contentApi, '!is_string($menuItem[\'url\'] ?? null)')
        && str_contains($contentApi, "!isset(\$urlParts['user']) && !isset(\$urlParts['pass'])")
        && str_contains($contentManager, 'filter_var($url, FILTER_VALIDATE_URL) !== false')
        && str_contains($navigationBuilder, 'ContentManager::getStoreNavigationMenu()')
        && str_contains($navigationJs, 'if (!this.insertItem(title, url, false)) return;')
        && str_contains($navigationJs, 'this.updateBadge();')
        && str_contains($navigationJs, 'Save Menu Settings to publish it.');
});

run_test("Sec61.5c: SEO canonical and Open Graph fields persist and render with blank-value fallbacks", function() {
    $contentApi = (string)file_get_contents(__DIR__ . '/../api/content.php');
    $seoPanel = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/seo-panel.php');
    $home = (string)file_get_contents(__DIR__ . '/../index.php');
    $shop = (string)file_get_contents(__DIR__ . '/../shop.php');
    $collection = (string)file_get_contents(__DIR__ . '/../collection.php');
    return str_contains($seoPanel, 'id="seoCanonicalInput"')
        && str_contains($seoPanel, 'id="seoOgImageInput"')
        && str_contains($seoPanel, 'canonical_url: (document.getElementById(\'seoCanonicalInput\')')
        && str_contains($seoPanel, 'og_image: (document.getElementById(\'seoOgImageInput\')')
        && str_contains($contentApi, 'canonical_url=NULLIF(?, \'\'), og_image=NULLIF(?, \'\')')
        && str_contains($contentApi, 'FILTER_VALIDATE_URL')
        && str_contains($home, 'og_image') && str_contains($home, '?: "DT Brand\'s')
        && str_contains($shop, 'og_image')
        && str_contains($shop, '$brandSeoTitle ?:')
        && str_contains($shop, '$brandSeoDescription ?:')
        && str_contains($shop, '?: ($selectedBrand !== null')
        && str_contains($shop, '$selectedCategory . " — Shop | DT Brand\'s"')
        && str_contains($collection, 'canonical_url') && str_contains($collection, 'og_image')
        && str_contains($collection, '?: (($collection[\'title\']');
});

run_test("Sec61.6: Customer API validates action, profile fields, IDs, and financial values", function() {
    $action = invoke_endpoint('api/customers.php', null, [], ['action' => ['update']]);
    $unknown = invoke_endpoint('api/customers.php', null, [], ['action' => 'bulk_purge']);
    $id = invoke_endpoint('api/customers.php', null, [], ['action' => 'update', 'id' => ['1']]);
    $phone = invoke_endpoint('api/customers.php', null, [], ['action' => 'update', 'phone' => ['123']]);
    $credit = invoke_endpoint('api/customers.php', null, [], ['action' => 'update_credit', 'id' => '1', 'credit_limit' => ['100']]);
    $creditPrecision = invoke_endpoint('api/customers.php', null, [], ['action' => 'update_credit', 'id' => '1', 'credit_limit' => 100.125]);
    $rate = invoke_endpoint('api/customers.php', null, [], ['action' => 'update', 'commission_rate' => '101']);
    $ratePrecision = invoke_endpoint('api/customers.php', null, [], ['action' => 'update', 'commission_rate' => 5.555]);
    $method = invoke_endpoint('api/customers.php', null, [], [], ['REQUEST_METHOD' => 'PATCH']);
    return $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $unknown['status'] === 400 && ($unknown['json']['error'] ?? '') === 'invalid_action'
        && $id['status'] === 400 && ($id['json']['error'] ?? '') === 'invalid_id'
        && $phone['status'] === 400 && ($phone['json']['error'] ?? '') === 'invalid_field'
        && $credit['status'] === 400 && ($credit['json']['error'] ?? '') === 'invalid_amount'
        && $creditPrecision['status'] === 400 && ($creditPrecision['json']['field'] ?? '') === 'credit_limit'
        && $rate['status'] === 400 && ($rate['json']['error'] ?? '') === 'invalid_amount'
        && $ratePrecision['status'] === 400 && ($ratePrecision['json']['field'] ?? '') === 'commission_rate'
        && $method['status'] === 405 && ($method['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec61.6e: Generic customer profile updates cannot bypass the credit receipt ledger", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $res = invoke_endpoint('api/customers.php', $session, [], [
        'action' => 'update', 'id' => '1', 'outstanding_balance' => '0.00', 'csrf_token' => 'test-csrf',
    ], [], ['ALTER TABLE customers ADD COLUMN outstanding_balance NUMERIC DEFAULT 1200.00'],
        'SELECT outstanding_balance FROM customers WHERE id = 1');
    return $res['status'] === 400
        && ($res['json']['error'] ?? '') === 'balance_requires_ledger'
        && (float)($res['inspect'][0]['outstanding_balance'] ?? -1) === 1200.00;
});

run_test("Sec61.6f: Audited administrator KYC review controls GST verification", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $setup = [
        'ALTER TABLE customers ADD COLUMN business_name TEXT',
        'ALTER TABLE customers ADD COLUMN email TEXT',
        'ALTER TABLE customers ADD COLUMN city TEXT',
        'ALTER TABLE customers ADD COLUMN state TEXT',
        'ALTER TABLE customers ADD COLUMN tier TEXT',
        'ALTER TABLE customers ADD COLUMN credit_limit NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN outstanding_balance NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN total_orders INTEGER DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN commission_rate NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN gstin TEXT',
        'ALTER TABLE customers ADD COLUMN gst_verified INTEGER NOT NULL DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN pan TEXT',
        'ALTER TABLE customers ADD COLUMN created_at TEXT',
        "UPDATE customers SET type='wholesale', status='pending', kyc_status='pending', gstin='24AAAAA0000A1Z5', pan='ABCDE1234F', gst_verified=0 WHERE id=1"
    ];
    $response = invoke_endpoint('api/customers.php', $session, [], [
        'action' => 'update_kyc_status', 'id' => '1', 'kyc_status' => 'verified', 'csrf_token' => 'test-csrf'
    ], [], $setup,
        "SELECT gst_verified, kyc_status, status, (SELECT COUNT(*) FROM audit_logs WHERE action='customer_kyc_status_updated' AND entity_id='1') AS audit_count FROM customers WHERE id=1");
    $saved = $response['inspect'][0] ?? [];
    return $response['status'] === 200
        && ($response['json']['success'] ?? false) === true
        && (int)($saved['gst_verified'] ?? 0) === 1
        && ($saved['kyc_status'] ?? '') === 'verified'
        && ($saved['status'] ?? '') === 'pending'
        && (int)($saved['audit_count'] ?? 0) === 1;
});

run_test("Sec61.6j: Admin edits to verified trade identity force pending KYC and clear changed GST verification", function() {
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $setup = [
        'ALTER TABLE customers ADD COLUMN business_name TEXT',
        'ALTER TABLE customers ADD COLUMN email TEXT',
        'ALTER TABLE customers ADD COLUMN city TEXT',
        'ALTER TABLE customers ADD COLUMN state TEXT',
        'ALTER TABLE customers ADD COLUMN tier TEXT',
        'ALTER TABLE customers ADD COLUMN credit_limit NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN outstanding_balance NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN total_orders INTEGER DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN commission_rate NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN gstin TEXT',
        'ALTER TABLE customers ADD COLUMN gst_verified INTEGER NOT NULL DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN pan TEXT',
        'ALTER TABLE customers ADD COLUMN created_at TEXT',
        "UPDATE customers SET type='wholesale', status='active', kyc_status='verified', business_name='Old Textile House', gstin='24AAAAA0000A1Z5', pan='ABCDE1234F', gst_verified=1 WHERE id=1"
    ];
    $response = invoke_endpoint('api/customers.php', $session, [], [
        'action' => 'update', 'id' => '1', 'business_name' => 'New Textile House',
        'gstin' => '24BBBBB1111B1Z6', 'pan' => 'ABCDE1234F', 'status' => 'active', 'csrf_token' => 'test-csrf'
    ], [], $setup,
        "SELECT name,business_name,gstin,gst_verified,pan,kyc_status,status,(SELECT COUNT(*) FROM audit_logs WHERE action='customer_profile_updated' AND entity_id='1') AS audit_count FROM customers WHERE id=1");
    $saved = $response['inspect'][0] ?? [];
    $editSource = (string)file_get_contents(__DIR__ . '/../admin/customers/edit.php');
    return $response['status'] === 200
        && ($response['json']['success'] ?? false) === true
        && str_contains((string)($response['json']['message'] ?? ''), 'KYC review is pending')
        && str_contains((string)($response['json']['message'] ?? ''), 'GSTIN administrator verification was cleared')
        && ($saved['name'] ?? '') === 'Wholesale Test'
        && ($saved['business_name'] ?? '') === 'New Textile House'
        && ($saved['gstin'] ?? '') === '24BBBBB1111B1Z6'
        && (int)($saved['gst_verified'] ?? 1) === 0
        && ($saved['pan'] ?? '') === 'ABCDE1234F'
        && ($saved['kyc_status'] ?? '') === 'pending'
        && ($saved['status'] ?? '') === 'pending'
        && (int)($saved['audit_count'] ?? 0) === 1
        && str_contains($editSource, 'const profileSaveMessage = typeof data.message');
});

run_test("Sec61.6a: Trade-credit receipt action requires admin CSRF and validates positive INR paise amounts", function() {
    $anonymous = invoke_endpoint('api/customers.php', null, [], [
        'action' => 'record_credit_receipt', 'id' => '1', 'receipt_id' => 'receipt-test-0001',
        'amount' => '1.00', 'csrf_token' => 'test-csrf',
    ]);
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $noCsrf = invoke_endpoint('api/customers.php', ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']], [], [
        'action' => 'record_credit_receipt', 'id' => '1', 'receipt_id' => 'receipt-test-0001', 'amount' => '1.00',
    ]);
    $zero = invoke_endpoint('api/customers.php', $session, [], [
        'action' => 'record_credit_receipt', 'id' => '1', 'receipt_id' => 'receipt-test-0001',
        'amount' => '0.00', 'csrf_token' => 'test-csrf',
    ]);
    $precision = invoke_endpoint('api/customers.php', $session, [], [
        'action' => 'record_credit_receipt', 'id' => '1', 'receipt_id' => 'receipt-test-0001',
        'amount' => '1.001', 'csrf_token' => 'test-csrf',
    ]);
    return $anonymous['status'] === 401 && ($anonymous['json']['error'] ?? '') === 'unauthorized'
        && $noCsrf['status'] === 403
        && $zero['status'] === 400
        && $precision['status'] === 400 && ($precision['json']['field'] ?? '') === 'amount';
});

run_test("Sec61.6b: Credit receipts reduce trade outstanding once and reject excess or conflicting retries", function() {
    $schema = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_19_000004_create_customer_credit_receipts.sql');
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $payload = [
        'action' => 'record_credit_receipt', 'id' => '1', 'receipt_id' => 'receipt-test-0001',
        'amount' => '25.50', 'payment_method' => 'bank_transfer', 'reference' => 'BANK-REF-1',
        'csrf_token' => 'test-csrf',
    ];
    $base = [
        'ALTER TABLE customers ADD COLUMN business_name TEXT',
        'ALTER TABLE customers ADD COLUMN email TEXT',
        'ALTER TABLE customers ADD COLUMN city TEXT',
        'ALTER TABLE customers ADD COLUMN state TEXT',
        'ALTER TABLE customers ADD COLUMN tier TEXT',
        'ALTER TABLE customers ADD COLUMN credit_limit NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN outstanding_balance NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN total_orders INTEGER DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN commission_rate NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN gstin TEXT',
        'ALTER TABLE customers ADD COLUMN gst_verified INTEGER DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN pan TEXT',
        'ALTER TABLE customers ADD COLUMN created_at TEXT',
        "UPDATE customers SET type='wholesale', status='active', outstanding_balance=100.00 WHERE id=1",
        $schema,
    ];
    $inspect = "SELECT (SELECT outstanding_balance FROM customers WHERE id=1) AS balance, (SELECT COUNT(*) FROM customer_credit_receipts WHERE receipt_id='receipt-test-0001') AS receipt_count, (SELECT COUNT(*) FROM audit_logs WHERE action='customer_credit_receipt_recorded' AND entity_id='1') AS audit_count";
    $recorded = invoke_endpoint('api/customers.php', $session, [], $payload, [], $base, $inspect);

    $fingerprint = hash('sha256', serialize([
        'customer_id' => 1,
        'amount_paise' => 2550,
        'payment_method' => 'bank_transfer',
        'reference' => 'BANK-REF-1',
        'receipt_note' => '',
    ]));
    $duplicateSetup = array_merge($base, [
        "INSERT INTO customer_credit_receipts (receipt_id, customer_id, amount, balance_before, balance_after, currency, payment_method, reference_text, receipt_note, idempotency_hash, received_by) VALUES ('receipt-test-0001', 1, 25.50, 100.00, 74.50, 'INR', 'bank_transfer', 'BANK-REF-1', NULL, '{$fingerprint}', 1)",
        "UPDATE customers SET outstanding_balance=74.50 WHERE id=1",
    ]);
    $duplicate = invoke_endpoint('api/customers.php', $session, [], $payload, [], $duplicateSetup, $inspect);
    $conflictingPayload = $payload;
    $conflictingPayload['amount'] = '25.00';
    $conflict = invoke_endpoint('api/customers.php', $session, [], $conflictingPayload, [], $duplicateSetup, $inspect);

    $overpaySetup = $base;
    $overpaySetup[13] = "UPDATE customers SET type='wholesale', status='active', outstanding_balance=20.00 WHERE id=1";
    $overpay = invoke_endpoint('api/customers.php', $session, [], $payload, [], $overpaySetup, $inspect);

    $retailSetup = array_merge($base, ["UPDATE customers SET outstanding_balance=15.00 WHERE id=2"]);
    $retailPayload = $payload;
    $retailPayload['id'] = '2';
    $retailPayload['receipt_id'] = 'receipt-retail-0001';
    $retailPayload['amount'] = '5.00';
    $retailInspect = "SELECT (SELECT outstanding_balance FROM customers WHERE id=2) AS balance, (SELECT COUNT(*) FROM customer_credit_receipts WHERE receipt_id='receipt-retail-0001') AS receipt_count";
    $retailReceipt = invoke_endpoint('api/customers.php', $session, [], $retailPayload, [], $retailSetup, $retailInspect);

    return $recorded['status'] === 201 && ($recorded['json']['success'] ?? false) === true
        && ($recorded['json']['outstanding_balance'] ?? '') === '74.50'
        && (float)($recorded['inspect'][0]['balance'] ?? -1) === 74.5
        && (int)($recorded['inspect'][0]['receipt_count'] ?? -1) === 1
        && (int)($recorded['inspect'][0]['audit_count'] ?? -1) === 1
        && $duplicate['status'] === 200 && ($duplicate['json']['already_recorded'] ?? false) === true
        && (float)($duplicate['inspect'][0]['balance'] ?? -1) === 74.5
        && (int)($duplicate['inspect'][0]['receipt_count'] ?? -1) === 1
        && $conflict['status'] === 409 && ($conflict['json']['error'] ?? '') === 'receipt_id_conflict'
        && (float)($conflict['inspect'][0]['balance'] ?? -1) === 74.5
        && $overpay['status'] === 409 && ($overpay['json']['error'] ?? '') === 'receipt_exceeds_outstanding'
        && (float)($overpay['inspect'][0]['balance'] ?? -1) === 20.0
        && (int)($overpay['inspect'][0]['receipt_count'] ?? -1) === 0
        && (int)($overpay['inspect'][0]['audit_count'] ?? -1) === 0
        && $retailReceipt['status'] === 201 && ($retailReceipt['json']['allocation'] ?? '') === 'customer_account_balance_only'
        && (float)($retailReceipt['inspect'][0]['balance'] ?? -1) === 10.0
        && (int)($retailReceipt['inspect'][0]['receipt_count'] ?? -1) === 1;
});

run_test("Sec61.6c: Receipt ledger or audit persistence failures roll back the balance reduction", function() {
    $schema = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_19_000004_create_customer_credit_receipts.sql');
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $payload = [
        'action' => 'record_credit_receipt', 'id' => '1', 'receipt_id' => 'receipt-failure-0001',
        'amount' => '25.50', 'payment_method' => 'cash', 'csrf_token' => 'test-csrf',
    ];
    $base = [
        'ALTER TABLE customers ADD COLUMN business_name TEXT',
        'ALTER TABLE customers ADD COLUMN email TEXT',
        'ALTER TABLE customers ADD COLUMN city TEXT',
        'ALTER TABLE customers ADD COLUMN state TEXT',
        'ALTER TABLE customers ADD COLUMN tier TEXT',
        'ALTER TABLE customers ADD COLUMN credit_limit NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN outstanding_balance NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN total_orders INTEGER DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN commission_rate NUMERIC DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN gstin TEXT',
        'ALTER TABLE customers ADD COLUMN gst_verified INTEGER DEFAULT 0',
        'ALTER TABLE customers ADD COLUMN pan TEXT',
        'ALTER TABLE customers ADD COLUMN created_at TEXT',
        "UPDATE customers SET type='wholesale', status='active', outstanding_balance=100.00 WHERE id=1",
        $schema,
    ];
    $inspect = "SELECT (SELECT outstanding_balance FROM customers WHERE id=1) AS balance, (SELECT COUNT(*) FROM customer_credit_receipts) AS receipt_count, (SELECT COUNT(*) FROM audit_logs WHERE action='customer_credit_receipt_recorded') AS audit_count";
    $receiptFailureSetup = array_merge($base, [
        "CREATE TRIGGER ignore_customer_credit_receipt BEFORE INSERT ON customer_credit_receipts BEGIN SELECT RAISE(IGNORE); END",
    ]);
    $receiptFailure = invoke_endpoint('api/customers.php', $session, [], $payload, [], $receiptFailureSetup, $inspect);

    $balanceFailureSetup = array_merge($base, [
        "CREATE TRIGGER ignore_customer_balance_update BEFORE UPDATE OF outstanding_balance ON customers WHEN OLD.id=1 BEGIN SELECT RAISE(IGNORE); END",
    ]);
    $balanceFailure = invoke_endpoint('api/customers.php', $session, [], $payload, [], $balanceFailureSetup, $inspect);

    $auditSchema = "CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL, user_name TEXT DEFAULT 'system', actor_role TEXT DEFAULT 'admin', action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL, status TEXT NOT NULL DEFAULT 'success', details TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)";
    $auditFailureSetup = array_merge($base, [
        $auditSchema,
        "CREATE TRIGGER ignore_customer_credit_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(IGNORE); END",
    ]);
    $auditFailure = invoke_endpoint('api/customers.php', $session, [], $payload, [], $auditFailureSetup, $inspect);

    return $receiptFailure['status'] === 503
        && (float)($receiptFailure['inspect'][0]['balance'] ?? -1) === 100.0
        && (int)($receiptFailure['inspect'][0]['receipt_count'] ?? -1) === 0
        && (int)($receiptFailure['inspect'][0]['audit_count'] ?? -1) === 0
        && $balanceFailure['status'] === 409 && ($balanceFailure['json']['error'] ?? '') === 'balance_changed'
        && (float)($balanceFailure['inspect'][0]['balance'] ?? -1) === 100.0
        && (int)($balanceFailure['inspect'][0]['receipt_count'] ?? -1) === 0
        && (int)($balanceFailure['inspect'][0]['audit_count'] ?? -1) === 0
        && $auditFailure['status'] === 503
        && (float)($auditFailure['inspect'][0]['balance'] ?? -1) === 100.0
        && (int)($auditFailure['inspect'][0]['receipt_count'] ?? -1) === 0
        && (int)($auditFailure['inspect'][0]['audit_count'] ?? -1) === 0;
});

run_test("Sec61.6g: Historical balance adjustments require a dedicated permission, CSRF, a signed amount, and a meaningful reason", function() {
    $anonymous = invoke_endpoint('api/customers.php', null, [], [
        'action' => 'adjust_balance', 'id' => '1', 'adjustment_id' => 'adjust-test-0001',
        'adjustment_amount' => '1.00', 'adjustment_reason' => 'Documented correction', 'csrf_token' => 'test-csrf',
    ]);
    $restrictedAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 2, 'role' => 'admin'], 'csrf_token' => 'test-csrf'];
    $managerDenied = invoke_endpoint('api/customers.php', $restrictedAdmin, [], [
        'action' => 'adjust_balance', 'id' => '1', 'adjustment_id' => 'adjust-test-0001',
        'adjustment_amount' => '1.00', 'adjustment_reason' => 'Documented correction', 'csrf_token' => 'test-csrf',
    ], [], ["INSERT INTO admin_role_permissions (role_slug, module, action) VALUES ('admin', 'customers', 'view')"]);
    $superAdmin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $noCsrf = invoke_endpoint('api/customers.php', ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']], [], [
        'action' => 'adjust_balance', 'id' => '1', 'adjustment_id' => 'adjust-test-0001',
        'adjustment_amount' => '1.00', 'adjustment_reason' => 'Documented correction',
    ]);
    $zero = invoke_endpoint('api/customers.php', $superAdmin, [], [
        'action' => 'adjust_balance', 'id' => '1', 'adjustment_id' => 'adjust-test-0001',
        'adjustment_amount' => '0.00', 'adjustment_reason' => 'Documented correction', 'csrf_token' => 'test-csrf',
    ]);
    $precision = invoke_endpoint('api/customers.php', $superAdmin, [], [
        'action' => 'adjust_balance', 'id' => '1', 'adjustment_id' => 'adjust-test-0001',
        'adjustment_amount' => '-1.001', 'adjustment_reason' => 'Documented correction', 'csrf_token' => 'test-csrf',
    ]);
    $shortReason = invoke_endpoint('api/customers.php', $superAdmin, [], [
        'action' => 'adjust_balance', 'id' => '1', 'adjustment_id' => 'adjust-test-0001',
        'adjustment_amount' => '-1.00', 'adjustment_reason' => 'Fix', 'csrf_token' => 'test-csrf',
    ]);
    return $anonymous['status'] === 401 && $managerDenied['status'] === 403
        && $noCsrf['status'] === 403
        && $zero['status'] === 400 && ($zero['json']['error'] ?? '') === 'invalid_adjustment'
        && $precision['status'] === 400 && ($precision['json']['error'] ?? '') === 'invalid_adjustment'
        && $shortReason['status'] === 400 && ($shortReason['json']['error'] ?? '') === 'invalid_adjustment';
});

run_test("Sec61.6h: Balance adjustments are atomic, append-only, reasoned, and idempotent", function() {
    $schema = "CREATE TABLE customer_balance_adjustments (adjustment_id TEXT PRIMARY KEY, customer_id INTEGER NOT NULL, adjustment_amount NUMERIC NOT NULL, balance_before NUMERIC NOT NULL, balance_after NUMERIC NOT NULL, currency TEXT NOT NULL DEFAULT 'INR', reason TEXT NOT NULL, reference_text TEXT NULL, idempotency_hash TEXT NOT NULL, adjusted_by INTEGER NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)";
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $payload = [
        'action' => 'adjust_balance', 'id' => '1', 'adjustment_id' => 'adjust-test-0001',
        'adjustment_amount' => '25.50', 'adjustment_reason' => 'Correct historical invoice posting',
        'adjustment_reference' => 'INV-LEGACY-18', 'csrf_token' => 'test-csrf',
    ];
    $base = [
        'ALTER TABLE customers ADD COLUMN outstanding_balance NUMERIC DEFAULT 0',
        "UPDATE customers SET outstanding_balance=100.00 WHERE id=1",
        $schema,
    ];
    $inspect = "SELECT (SELECT outstanding_balance FROM customers WHERE id=1) AS balance, (SELECT COUNT(*) FROM customer_balance_adjustments WHERE customer_id=1) AS adjustment_count, (SELECT COUNT(*) FROM audit_logs WHERE action='customer_balance_adjusted' AND entity_id='1') AS audit_count";
    $saved = invoke_endpoint('api/customers.php', $session, [], $payload, [], $base, $inspect);

    $fingerprint = hash('sha256', serialize([
        'customer_id' => 1,
        'adjustment_cents' => 2550,
        'reason' => 'Correct historical invoice posting',
        'reference' => 'INV-LEGACY-18',
    ]));
    $duplicateSetup = array_merge($base, [
        "INSERT INTO customer_balance_adjustments (adjustment_id, customer_id, adjustment_amount, balance_before, balance_after, currency, reason, reference_text, idempotency_hash, adjusted_by) VALUES ('adjust-test-0001', 1, 25.50, 100.00, 125.50, 'INR', 'Correct historical invoice posting', 'INV-LEGACY-18', '{$fingerprint}', 1)",
        'UPDATE customers SET outstanding_balance=138.25 WHERE id=1',
    ]);
    $duplicate = invoke_endpoint('api/customers.php', $session, [], $payload, [], $duplicateSetup, $inspect);
    $conflictingPayload = $payload;
    $conflictingPayload['adjustment_amount'] = '20.00';
    $conflict = invoke_endpoint('api/customers.php', $session, [], $conflictingPayload, [], $duplicateSetup, $inspect);

    $negativePayload = $payload;
    $negativePayload['adjustment_id'] = 'adjust-test-0002';
    $negativePayload['adjustment_amount'] = '-25.50';
    $negativeSetup = $base;
    $negativeSetup[1] = 'UPDATE customers SET outstanding_balance=100.00 WHERE id=1';
    $negative = invoke_endpoint('api/customers.php', $session, [], $negativePayload, [], $negativeSetup, $inspect);

    $belowZeroSetup = $base;
    $belowZeroSetup[1] = 'UPDATE customers SET outstanding_balance=20.00 WHERE id=1';
    $belowZero = invoke_endpoint('api/customers.php', $session, [], $negativePayload, [], $belowZeroSetup, $inspect);

    $history = invoke_endpoint('api/customers.php', $session, ['action' => 'balance_adjustments', 'id' => '1', 'adjustment_id' => 'adjust-test-0001'], [], [], $duplicateSetup);
    $adjustmentApiSource = (string)file_get_contents(__DIR__ . '/../api/customers.php');
    $customerLockPosition = strpos($adjustmentApiSource, "\$customerStmt = \$pdo->prepare('SELECT id, outstanding_balance FROM customers");
    $retryLookupPosition = strpos($adjustmentApiSource, "\$existingStmt = \$pdo->prepare('SELECT adjustment_id, customer_id, adjustment_amount");
    return $saved['status'] === 201 && ($saved['json']['success'] ?? false) === true
        && ($saved['json']['outstanding_balance'] ?? '') === '125.50'
        && (float)($saved['inspect'][0]['balance'] ?? -1) === 125.5
        && (int)($saved['inspect'][0]['adjustment_count'] ?? -1) === 1
        && (int)($saved['inspect'][0]['audit_count'] ?? -1) === 1
        && $duplicate['status'] === 200 && ($duplicate['json']['already_recorded'] ?? false) === true
        && ($duplicate['json']['outstanding_balance'] ?? '') === '138.25'
        && (float)($duplicate['inspect'][0]['balance'] ?? -1) === 138.25
        && (int)($duplicate['inspect'][0]['adjustment_count'] ?? -1) === 1
        && $conflict['status'] === 409 && ($conflict['json']['error'] ?? '') === 'adjustment_id_conflict'
        && $negative['status'] === 201 && ($negative['json']['outstanding_balance'] ?? '') === '74.50'
        && (float)($negative['inspect'][0]['balance'] ?? -1) === 74.5
        && $belowZero['status'] === 409 && ($belowZero['json']['error'] ?? '') === 'adjustment_below_zero'
        && (float)($belowZero['inspect'][0]['balance'] ?? -1) === 20.0
        && (int)($belowZero['inspect'][0]['adjustment_count'] ?? -1) === 0
        && $history['status'] === 200 && ($history['json']['adjustments'][0]['adjustment_id'] ?? '') === 'adjust-test-0001'
        && $customerLockPosition !== false && $retryLookupPosition !== false && $customerLockPosition < $retryLookupPosition
        && str_contains($adjustmentApiSource, "\$lockClause = \$driver === 'mysql' ? ' FOR UPDATE' : '';");
});

run_test("Sec61.6i: Balance, ledger, and audit failures roll back historical adjustments", function() {
    $schema = "CREATE TABLE customer_balance_adjustments (adjustment_id TEXT PRIMARY KEY, customer_id INTEGER NOT NULL, adjustment_amount NUMERIC NOT NULL, balance_before NUMERIC NOT NULL, balance_after NUMERIC NOT NULL, currency TEXT NOT NULL DEFAULT 'INR', reason TEXT NOT NULL, reference_text TEXT NULL, idempotency_hash TEXT NOT NULL, adjusted_by INTEGER NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)";
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $payload = [
        'action' => 'adjust_balance', 'id' => '1', 'adjustment_id' => 'adjust-failure-0001',
        'adjustment_amount' => '5.00', 'adjustment_reason' => 'Correct missing invoice row', 'csrf_token' => 'test-csrf',
    ];
    $base = [
        'ALTER TABLE customers ADD COLUMN outstanding_balance NUMERIC DEFAULT 0',
        'UPDATE customers SET outstanding_balance=100.00 WHERE id=1',
        $schema,
    ];
    $inspect = "SELECT (SELECT outstanding_balance FROM customers WHERE id=1) AS balance, (SELECT COUNT(*) FROM customer_balance_adjustments) AS adjustment_count, (SELECT COUNT(*) FROM audit_logs WHERE action='customer_balance_adjusted') AS audit_count";
    $ledgerFailure = invoke_endpoint('api/customers.php', $session, [], $payload, [], array_merge($base, [
        'CREATE TRIGGER ignore_customer_balance_adjustment BEFORE INSERT ON customer_balance_adjustments BEGIN SELECT RAISE(IGNORE); END',
    ]), $inspect);
    $balanceFailure = invoke_endpoint('api/customers.php', $session, [], $payload, [], array_merge($base, [
        "CREATE TRIGGER ignore_balance_adjustment_update BEFORE UPDATE OF outstanding_balance ON customers WHEN OLD.id=1 BEGIN SELECT RAISE(IGNORE); END",
    ]), $inspect);
    $auditFailure = invoke_endpoint('api/customers.php', $session, [], $payload, [], array_merge($base, [
        'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, correlation_id TEXT NULL, user_id INTEGER NULL, user_name TEXT DEFAULT \'system\', actor_role TEXT DEFAULT \'admin\', action TEXT NOT NULL, entity_type TEXT NOT NULL, entity_id TEXT NOT NULL, old_values TEXT NULL, new_values TEXT NULL, status TEXT NOT NULL DEFAULT \'success\', details TEXT NULL, ip_address TEXT NULL, user_agent TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP)',
        'CREATE TRIGGER ignore_customer_balance_adjustment_audit BEFORE INSERT ON audit_logs BEGIN SELECT RAISE(IGNORE); END',
    ]), $inspect);
    return $ledgerFailure['status'] === 503 && (float)($ledgerFailure['inspect'][0]['balance'] ?? -1) === 100.0
        && (int)($ledgerFailure['inspect'][0]['adjustment_count'] ?? -1) === 0
        && (int)($ledgerFailure['inspect'][0]['audit_count'] ?? -1) === 0
        && $balanceFailure['status'] === 409 && (float)($balanceFailure['inspect'][0]['balance'] ?? -1) === 100.0
        && (int)($balanceFailure['inspect'][0]['adjustment_count'] ?? -1) === 0
        && $auditFailure['status'] === 503 && (float)($auditFailure['inspect'][0]['balance'] ?? -1) === 100.0
        && (int)($auditFailure['inspect'][0]['adjustment_count'] ?? -1) === 0
        && (int)($auditFailure['inspect'][0]['audit_count'] ?? -1) === 0;
});

run_test("Sec61.6d: Receipt history is view-permission protected, bounded, and distinguishes missing storage from empty history", function() {
    $schema = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_19_000004_create_customer_credit_receipts.sql');
    $session = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $anonymous = invoke_endpoint('api/customers.php', null, ['action' => 'credit_receipts', 'id' => '1']);
    $missingLedger = invoke_endpoint('api/customers.php', $session, ['action' => 'credit_receipts', 'id' => '1']);
    $empty = invoke_endpoint('api/customers.php', $session, ['action' => 'credit_receipts', 'id' => '1'], [], [], [$schema]);
    $missingCustomer = invoke_endpoint('api/customers.php', $session, ['action' => 'credit_receipts', 'id' => '999'], [], [], [$schema]);

    $values = [];
    for ($i = 1; $i <= 101; $i++) {
        $receiptId = sprintf('read-receipt-%04d', $i);
        $values[] = "('{$receiptId}', 1, 1.00, 100.00, 99.00, 'INR', 'bank_transfer', NULL, NULL, '" . str_repeat('a', 64) . "', 1)";
    }
    $ledgerRows = 'INSERT INTO customer_credit_receipts (receipt_id, customer_id, amount, balance_before, balance_after, currency, payment_method, reference_text, receipt_note, idempotency_hash, received_by) VALUES ' . implode(',', $values);
    $bounded = invoke_endpoint('api/customers.php', $session, ['action' => 'credit_receipts', 'id' => '1'], [], [], [$schema, $ledgerRows]);
    $firstReceipt = $bounded['json']['receipts'][0] ?? [];

    return $anonymous['status'] === 401 && ($anonymous['json']['error'] ?? '') === 'unauthorized'
        && $missingLedger['status'] === 503 && ($missingLedger['json']['data_status'] ?? '') === 'unavailable'
        && $empty['status'] === 200 && ($empty['json']['success'] ?? false) === true
        && ($empty['json']['data_status'] ?? '') === 'database' && ($empty['json']['count'] ?? -1) === 0
        && $missingCustomer['status'] === 404 && ($missingCustomer['json']['error'] ?? '') === 'customer_not_found'
        && $bounded['status'] === 200 && ($bounded['json']['count'] ?? -1) === 100
        && count($bounded['json']['receipts'] ?? []) === 100
        && !array_key_exists('ip_address', $firstReceipt) && !array_key_exists('user_agent', $firstReceipt)
        && ($bounded['json']['allocation'] ?? '') === 'customer_account_balance_only';
});

run_test("Sec61.7: Product API bounds write actions, prices, media lists, and bulk IDs", function() {
    $action = invoke_endpoint('api/products.php', null, [], ['action' => ['delete']]);
    $price = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'retail_price' => ['10']]);
    $priceOverflow = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'retail_price' => '100000000.00']);
    $pricePrecision = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'retail_price' => 12.345]);
    $category = invoke_endpoint('api/products.php', null, [], ['action' => 'update', 'category_id' => ['1']]);
    $media = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'images' => [['url' => ['bad']]]]);
    $bulk = invoke_endpoint('api/products.php', null, [], ['action' => 'bulk_delete', 'ids' => [['1'], '2']]);
    $bulkStatus = invoke_endpoint('api/products.php', null, [], ['action' => 'bulk_update_status', 'ids' => ['bad'], 'status' => 'in_stock']);
    $invalidVariants = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'variants' => 'Array']);
    $nestedVariantImage = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'variants' => [['color' => 'Red', 'image' => ['bad']]]]);
    $fractionalVariantStock = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'variants' => [['size' => 'M', 'stock_qty' => '1.5']]]);
    $invalidVariantPrice = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'variants' => [['color' => 'Red', 'price' => ['10']]]]);
    $nestedPriceOverflow = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'variants' => [['color' => 'Red', 'price' => '100000000.00']]]);
    $nestedPricePrecision = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'variants' => [['color' => 'Red', 'price' => 12.345]]]);
    $tooManyVariants = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'variants' => array_fill(0, 501, [])]);
    $longImage = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'primary_image' => '/' . str_repeat('x', 255)]);
    $unsafeImageScheme = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'primary_image' => 'javascript:alert(1)']);
    $longGalleryUrl = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'gallery' => ['/' . str_repeat('x', 255)]]);
    $badVariantHex = invoke_endpoint('api/products.php', null, [], ['action' => 'create', 'variants' => [['color' => 'Red', 'hex' => '#abcde']]]);
    $catalogMediaContract = (function() {
        require_once __DIR__ . '/../src/ProductCatalog.php';
        $method = new \ReflectionMethod(\DTBrand\ProductCatalog::class, 'storableMedia');
        return $method->invoke(null, '/assets/images/products/photo.jpg') === '/assets/images/products/photo.jpg'
            && $method->invoke(null, 'https://cdn.example.test/photo.jpg') === 'https://cdn.example.test/photo.jpg'
            && $method->invoke(null, 'javascript:alert(1)') === ''
            && $method->invoke(null, 'blob:https://example.test/id') === ''
            && $method->invoke(null, "image.jpg\nX-Header: value") === ''
            && $method->invoke(null, '/' . str_repeat('x', 255)) === '';
    })();
    $method = invoke_endpoint('api/products.php', null, [], [], ['REQUEST_METHOD' => 'PATCH']);
    return $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $price['status'] === 400 && ($price['json']['error'] ?? '') === 'invalid_amount'
        && $priceOverflow['status'] === 400 && ($priceOverflow['json']['field'] ?? '') === 'retail_price'
        && $pricePrecision['status'] === 400 && ($pricePrecision['json']['field'] ?? '') === 'retail_price'
        && $category['status'] === 400 && ($category['json']['error'] ?? '') === 'invalid_id'
        && $media['status'] === 400 && ($media['json']['error'] ?? '') === 'invalid_media'
        && $invalidVariants['status'] === 400 && ($invalidVariants['json']['error'] ?? '') === 'invalid_variants'
        && $nestedVariantImage['status'] === 400 && ($nestedVariantImage['json']['error'] ?? '') === 'invalid_variant_field'
        && $fractionalVariantStock['status'] === 400 && ($fractionalVariantStock['json']['error'] ?? '') === 'invalid_variant_field'
        && $invalidVariantPrice['status'] === 400 && ($invalidVariantPrice['json']['error'] ?? '') === 'invalid_variant_field'
        && $nestedPriceOverflow['status'] === 400 && ($nestedPriceOverflow['json']['field'] ?? '') === 'price'
        && $nestedPricePrecision['status'] === 400 && ($nestedPricePrecision['json']['field'] ?? '') === 'price'
        && $tooManyVariants['status'] === 400 && ($tooManyVariants['json']['error'] ?? '') === 'invalid_variants'
        && $longImage['status'] === 400 && ($longImage['json']['error'] ?? '') === 'invalid_field'
        && $unsafeImageScheme['status'] === 400 && ($unsafeImageScheme['json']['error'] ?? '') === 'invalid_media'
        && $longGalleryUrl['status'] === 400 && ($longGalleryUrl['json']['error'] ?? '') === 'invalid_media'
        && $badVariantHex['status'] === 400 && ($badVariantHex['json']['error'] ?? '') === 'invalid_variant_field'
        && $catalogMediaContract
        && $bulk['status'] === 400 && ($bulk['json']['error'] ?? '') === 'invalid_ids'
        && $bulkStatus['status'] === 400 && ($bulkStatus['json']['error'] ?? '') === 'invalid_ids'
        && $method['status'] === 405 && ($method['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec61.7a: Product delete APIs reject pending reservations without partial bulk deletion", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $setup = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT)",
        "INSERT INTO products (id, sku) VALUES (1, 'DT-DELETE-1'), (2, 'DT-DELETE-2')",
        "CREATE TABLE orders (id INTEGER PRIMARY KEY, payment_status TEXT, fulfillment_status TEXT, order_status TEXT, stock_decremented INTEGER DEFAULT 0, notes TEXT)",
        "INSERT INTO orders VALUES (1, 'pending', 'processing', 'processing', 1, '[stock_reserved]')",
        "CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, product_id INTEGER, selling_type TEXT)",
        "INSERT INTO order_items VALUES (1, 1, 1, 'single_piece')"
    ];
    $single = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'delete', 'id' => 1, 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT COUNT(*) AS product_count FROM products');
    $bulk = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'bulk_delete', 'ids' => ['1', '2'], 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT COUNT(*) AS product_count FROM products');
    $message = 'This product cannot be deleted while an unpaid order still reserves its stock. Cancel or finish that order first.';
    return $single['status'] === 409 && ($single['json']['error'] ?? '') === 'product_stock_reserved'
        && ($single['json']['message'] ?? '') === $message
        && (int)($single['inspect'][0]['product_count'] ?? 0) === 2
        && $bulk['status'] === 409 && ($bulk['json']['error'] ?? '') === 'product_stock_reserved'
        && str_contains((string)($bulk['json']['message'] ?? ''), $message)
        && (int)($bulk['inspect'][0]['product_count'] ?? 0) === 2;
});

run_test("Sec61.7d: Product no-op update confirms the target exists", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $setup = [
        'CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER NOT NULL DEFAULT 0)',
        'INSERT INTO products (id, stock_qty) VALUES (1, 5)'
    ];
    $existing = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'update', 'id' => '1', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT COUNT(*) AS product_count FROM products');
    $missing = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'update', 'id' => '999', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT COUNT(*) AS product_count FROM products');
    $missingWithChanges = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'update', 'id' => '999', 'title' => 'Missing item', 'csrf_token' => 'test-csrf'
    ], [], $setup, 'SELECT COUNT(*) AS product_count FROM products');
    $unavailable = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'update', 'id' => '999', 'csrf_token' => 'test-csrf'
    ]);

    return $existing['status'] === 200 && ($existing['json']['success'] ?? false) === true
        && ($existing['json']['message'] ?? '') === 'No changes to update.'
        && $missing['status'] === 404 && ($missing['json']['success'] ?? true) === false
        && ($missing['json']['error'] ?? '') === 'product_not_found'
        && $missingWithChanges['status'] === 404 && ($missingWithChanges['json']['error'] ?? '') === 'product_not_found'
        && (int)($missing['inspect'][0]['product_count'] ?? 0) === 1
        && $unavailable['status'] === 503 && ($unavailable['json']['error'] ?? '') === 'product_lookup_failed';
});

run_test("Sec61.7c: Product bulk actions report persisted counts and never toast success after transport or write failures", function() {
    $admin = ['admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin'], 'csrf_token' => 'test-csrf'];
    $setup = [
        "CREATE TABLE products (id INTEGER PRIMARY KEY, is_featured INTEGER NOT NULL DEFAULT 1, status TEXT NOT NULL DEFAULT 'in_stock')",
        "INSERT INTO products (id, is_featured, status) VALUES (1, 1, 'in_stock')"
    ];
    $noOp = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'bulk_update', 'ids' => ['1'], 'is_featured' => 1, 'csrf_token' => 'test-csrf'
    ], [], $setup);
    $missing = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'bulk_update', 'ids' => ['999'], 'is_featured' => 0, 'csrf_token' => 'test-csrf'
    ], [], $setup);
    $rejectSetup = array_merge($setup, [
        "CREATE TRIGGER reject_product_bulk_update BEFORE UPDATE ON products BEGIN SELECT RAISE(ABORT, 'bulk update rejected'); END"
    ]);
    $writeFailure = invoke_endpoint('api/products.php', $admin, [], [
        'action' => 'bulk_update_status', 'ids' => ['1'], 'status' => 'draft', 'csrf_token' => 'test-csrf'
    ], [], $rejectSetup);
    $client = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/bulk-actions.js');
    return $noOp['status'] === 200 && ($noOp['json']['success'] ?? false) === true
        && ($noOp['json']['affected_count'] ?? 0) === 1
        && $missing['status'] === 409 && ($missing['json']['success'] ?? true) === false
        && ($missing['json']['error'] ?? '') === 'products_update_failed'
        && $writeFailure['status'] === 409 && ($writeFailure['json']['success'] ?? true) === false
        && ($writeFailure['json']['error'] ?? '') === 'products_update_failed'
        && str_contains($client, 'Number.isInteger(res.affected_count)')
        && str_contains($client, '.catch(err =>')
        && str_contains($client, 'Action failed: ${(err && err.message)')
        && !str_contains($client, 'processed!');
});

run_test("Sec61.7b: Product edit form includes blank optional metadata so saved values can be cleared", function() {
    $form = (string)file_get_contents(__DIR__ . '/../admin/products/assets/js/product-form.js');
    if (!str_contains($form, 'includeEmpty === true') || !str_contains($form, 'if (!el) { return; }')) return false;
    $editableOptionalFields = [
        "addIf(payload, 'subcategory', 'pFormSubCat', isUpdate)",
        "addIf(payload, 'fabric', 'pFormFabric', isUpdate)",
        "addIf(payload, 'weave', 'pFormWeave', isUpdate)",
        "addIf(payload, 'description', 'pFormDesc', isUpdate)",
        "addIf(payload, 'badge', 'pFormBadge', isUpdate)",
        "addIf(payload, 'blouse_piece', 'pFormBlouse', isUpdate)",
        "addIf(payload, 'pallu_style', 'pFormPallu', isUpdate)",
        "addIf(payload, 'zari_type', 'pFormZari', isUpdate)",
        "addIf(payload, 'occasion', 'pFormOccasion', isUpdate)",
    ];
    foreach ($editableOptionalFields as $call) {
        if (!str_contains($form, $call)) return false;
    }
    return true;
});

run_test("Sec61.7c: Supplier-text import does not target an unsaved purchase-cost field", function() {
    $form = (string)file_get_contents(__DIR__ . '/../admin/products/components/product-form.php');
    return str_contains($form, 'Supplier price/cost text is not imported')
        && str_contains($form, 'enter reviewed selling prices in the pricing section')
        && !str_contains($form, 'pFormCost')
        && !str_contains($form, 'dtSuggestFromCost')
        && !str_contains($form, 'Price: 1200');
});

run_test("Sec61.8: Orders API validates actions, bulk IDs, order items, fees, and methods", function() {
    $action = invoke_endpoint('api/orders.php', null, [], ['action' => ['delete']]);
    $unknown = invoke_endpoint('api/orders.php', null, [], ['action' => 'force_paid']);
    $bulk = invoke_endpoint('api/orders.php', null, [], ['action' => 'bulk_delete', 'ids' => [['1'], '2']]);
    $items = invoke_endpoint('api/orders.php', null, [], ['action' => 'create', 'items' => [['product_id' => ['1'], 'quantity' => 1]]]);
    $shipping = invoke_endpoint('api/orders.php', null, [], ['action' => 'create', 'shipping' => ['12']]);
    $shippingPrecision = invoke_endpoint('api/orders.php', null, [], ['action' => 'create', 'shipping' => 12.345]);
    $shippingExponent = invoke_endpoint('api/orders.php', null, [], ['action' => 'create', 'shipping' => '1e2']);
    $shippingOverLimit = invoke_endpoint('api/orders.php', null, [], ['action' => 'create', 'shipping' => '1000000.01']);
    $range = invoke_endpoint('api/orders.php', null, ['action' => 'analytics', 'range' => ['1M']]);
    $method = invoke_endpoint('api/orders.php', null, [], [], ['REQUEST_METHOD' => 'PATCH']);
    return $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $unknown['status'] === 400 && ($unknown['json']['error'] ?? '') === 'invalid_action'
        && $bulk['status'] === 400 && ($bulk['json']['error'] ?? '') === 'invalid_order_ids'
        && $items['status'] === 400 && ($items['json']['error'] ?? '') === 'invalid_items'
        && $shipping['status'] === 400 && ($shipping['json']['error'] ?? '') === 'invalid_amount'
        && $shippingPrecision['status'] === 400 && ($shippingPrecision['json']['field'] ?? '') === 'shipping'
        && $shippingExponent['status'] === 400 && ($shippingExponent['json']['field'] ?? '') === 'shipping'
        && $shippingOverLimit['status'] === 400 && ($shippingOverLimit['json']['field'] ?? '') === 'shipping'
        && $range['status'] === 400 && ($range['json']['error'] ?? '') === 'invalid_query'
        && $method['status'] === 405 && ($method['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec61.8a: Single and bulk order deletes check persistent storage before mutation", function() {
    $api = (string)file_get_contents(__DIR__ . '/../api/orders.php');
    $singleBranch = strstr($api, "if (\$action === 'delete')");
    $singleBranch = $singleBranch !== false ? strstr($singleBranch, '// Bulk Delete Orders', true) : false;
    $bulkBranch = strstr($api, "if (\$action === 'bulk_delete')");
    $bulkBranch = $bulkBranch !== false ? strstr($bulkBranch, "if (\$action === 'bulk_update_status')", true) : false;
    return $singleBranch !== false && $bulkBranch !== false
        && str_contains($singleBranch, "Database::getConnection() === null || Database::isMockMode()")
        && str_contains($singleBranch, "'error' => 'storage_unavailable'")
        && str_contains($bulkBranch, "Database::getConnection() === null || Database::isMockMode()")
        && str_contains($bulkBranch, "'error' => 'storage_unavailable'");
});

run_test("Sec61.9: Payment creation and verification bound order and gateway fields", function() {
    $session = ['csrf_token' => 'test-csrf'];
    $createLong = invoke_endpoint('api/payment/create_order.php', $session, [], ['gateway' => 'razorpay', 'order_number' => str_repeat('O', 129), 'csrf_token' => 'test-csrf']);
    $createEmail = invoke_endpoint('api/payment/create_order.php', $session, [], ['gateway' => 'razorpay', 'order_number' => 'ORDER-1', 'customer_email' => 'not-an-email', 'csrf_token' => 'test-csrf']);
    $verifyGateway = invoke_endpoint('api/payment/verify.php', $session, [], ['gateway' => 'unknown', 'order_number' => 'ORDER-1', 'csrf_token' => 'test-csrf']);
    $verifyLong = invoke_endpoint('api/payment/verify.php', $session, [], ['gateway' => 'razorpay', 'order_number' => 'ORDER-1', 'razorpay_payment_id' => str_repeat('p', 129), 'csrf_token' => 'test-csrf']);
    return $createLong['status'] === 400 && ($createLong['json']['field'] ?? '') === 'order_number'
        && $createEmail['status'] === 400
        && $verifyGateway['status'] === 400 && ($verifyGateway['json']['error'] ?? '') === 'invalid_payment_request'
        && $verifyLong['status'] === 400 && ($verifyLong['json']['field'] ?? '') === 'razorpay_payment_id';
});

run_test("Sec61.9a: Captured payment evidence blocks a second gateway intent while reconciliation is pending", function() {
    $sessionFor = static fn(string $orderNumber): array => [
        'csrf_token' => 'captured-retry-csrf',
        '_checkout_order_access' => [$orderNumber => time()],
    ];
    $createCapturedFixture = static function (string $orderNumber, string $capturedGateway, string $requestedGateway) use ($sessionFor): array {
        $setup = [
            "CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT UNIQUE, customer_id INTEGER NULL, total_amount NUMERIC NOT NULL, payment_fee NUMERIC NOT NULL DEFAULT 0, payment_status TEXT NOT NULL, payment_method TEXT NOT NULL, payment_gateway TEXT NULL, gateway_payment_id TEXT NULL, customer_name TEXT, customer_phone TEXT)",
            "INSERT INTO orders (id, order_number, total_amount, payment_status, payment_method, customer_name, customer_phone) VALUES (1, '{$orderNumber}', 250.00, 'pending', 'online', 'Guest Buyer', '9876543210')",
            "CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT NOT NULL, gateway TEXT NOT NULL, status TEXT NOT NULL, amount NUMERIC NOT NULL, currency TEXT NOT NULL, gateway_order_id TEXT, gateway_payment_id TEXT)",
            "INSERT INTO payment_transactions (order_number, gateway, status, amount, currency, gateway_order_id, gateway_payment_id) VALUES ('{$orderNumber}', '{$capturedGateway}', 'captured', 250.00, 'INR', 'provider-order-{$capturedGateway}', 'provider-payment-{$capturedGateway}')",
        ];
        return invoke_endpoint('api/payment/create_order.php', $sessionFor($orderNumber), [], [
            'gateway' => $requestedGateway,
            'order_number' => $orderNumber,
            'csrf_token' => 'captured-retry-csrf',
        ], [], $setup,
            "SELECT payment_status, (SELECT COUNT(*) FROM payment_transactions WHERE order_number = '{$orderNumber}') AS transaction_count FROM orders WHERE order_number = '{$orderNumber}'");
    };

    $razorpayCapture = $createCapturedFixture('ORDER-RZP-CAPTURE-PENDING', 'razorpay', 'cashfree');
    $cashfreeCapture = $createCapturedFixture('ORDER-CF-CAPTURE-PENDING', 'cashfree', 'razorpay');
    foreach ([$razorpayCapture, $cashfreeCapture] as $result) {
        if ($result['status'] !== 409
            || ($result['json']['error'] ?? '') !== 'payment_reconciliation_required'
            || ($result['inspect'][0]['payment_status'] ?? '') !== 'pending'
            || (int)($result['inspect'][0]['transaction_count'] ?? 0) !== 1) return false;
    }
    return true;
});

run_test("Sec61.9c: Authorized and duplicate provider intents block new payable attempts", function() {
    $orderNumber = 'ORDER-PROVIDER-INTENT-GUARD';
    $session = [
        'csrf_token' => 'provider-intent-csrf',
        '_checkout_order_access' => [$orderNumber => time()],
    ];
    $invokeFixture = static function (array $attempts, string $requestedGateway = 'razorpay') use ($session, $orderNumber): array {
        $setup = [
            "CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT UNIQUE, customer_id INTEGER NULL, total_amount NUMERIC NOT NULL, payment_fee NUMERIC NOT NULL DEFAULT 0, payment_status TEXT NOT NULL, payment_method TEXT NOT NULL, payment_gateway TEXT NULL, gateway_payment_id TEXT NULL, customer_name TEXT, customer_phone TEXT)",
            "INSERT INTO orders (id, order_number, total_amount, payment_status, payment_method, customer_name, customer_phone) VALUES (1, '{$orderNumber}', 250.00, 'pending', 'online', 'Guest Buyer', '9876543210')",
            "CREATE TABLE payment_gateways (id INTEGER PRIMARY KEY, gateway_key TEXT, name TEXT, description TEXT, is_active INTEGER, is_test_mode INTEGER, is_recommended INTEGER, config_json TEXT, sort_order INTEGER, updated_at TEXT)",
            "INSERT INTO payment_gateways (gateway_key, name, description, is_active, is_test_mode, is_recommended, config_json, sort_order) VALUES ('razorpay', 'Razorpay Test', 'Test provider', 1, 1, 0, '{\"key_id\":\"rzp_test_api\",\"key_secret\":\"unit-test-secret\"}', 1)",
            "INSERT INTO payment_gateways (gateway_key, name, description, is_active, is_test_mode, is_recommended, config_json, sort_order) VALUES ('cashfree', 'Cashfree Test', 'Test provider', 1, 1, 0, '{\"app_id\":\"cf_test_api\",\"secret_key\":\"unit-test-secret\"}', 2)",
            "CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT NOT NULL, gateway TEXT NOT NULL, payment_method TEXT NOT NULL, status TEXT NOT NULL, amount NUMERIC NOT NULL, currency TEXT NOT NULL, gateway_order_id TEXT, gateway_payment_id TEXT)",
        ];
        foreach ($attempts as $attempt) {
            $setup[] = "INSERT INTO payment_transactions (order_number, gateway, payment_method, status, amount, currency, gateway_order_id) VALUES ('{$orderNumber}', 'razorpay', 'online', '{$attempt['status']}', 250.00, 'INR', '{$attempt['gateway_order_id']}')";
        }
        return invoke_endpoint('api/payment/create_order.php', $session, [], [
            'gateway' => $requestedGateway, 'order_number' => $orderNumber, 'csrf_token' => 'provider-intent-csrf'
        ], [], $setup,
            "SELECT COUNT(*) AS attempt_count FROM payment_transactions WHERE order_number = '{$orderNumber}'");
    };

    $authorized = $invokeFixture([['status' => 'authorized', 'gateway_order_id' => 'rzp-authorized-1']]);
    if ($authorized['status'] !== 409
        || ($authorized['json']['error'] ?? '') !== 'payment_reconciliation_required'
        || (int)($authorized['inspect'][0]['attempt_count'] ?? 0) !== 1) return false;

    $duplicates = $invokeFixture([
        ['status' => 'pending', 'gateway_order_id' => 'rzp-pending-1'],
        ['status' => 'pending', 'gateway_order_id' => 'rzp-pending-2'],
    ]);
    if ($duplicates['status'] !== 409
        || ($duplicates['json']['error'] ?? '') !== 'payment_reconciliation_required'
        || (int)($duplicates['inspect'][0]['attempt_count'] ?? 0) !== 2) return false;

    $crossGateway = $invokeFixture([['status' => 'pending', 'gateway_order_id' => 'rzp-pending-cross']], 'cashfree');
    return $crossGateway['status'] === 409
        && ($crossGateway['json']['error'] ?? '') === 'payment_in_progress'
        && (int)($crossGateway['inspect'][0]['attempt_count'] ?? 0) === 1;
});

run_test("Sec61.9d: Provider reservation is persisted before network creation and safely failed on missing credentials", function() {
    $orderNumber = 'ORDER-PROVIDER-RESERVATION';
    $session = ['csrf_token' => 'provider-reservation-csrf', '_checkout_order_access' => [$orderNumber => time()]];
    $setup = [
        "CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT UNIQUE, customer_id INTEGER NULL, total_amount NUMERIC NOT NULL, payment_fee NUMERIC NOT NULL DEFAULT 0, payment_status TEXT NOT NULL, payment_method TEXT NOT NULL, payment_gateway TEXT NULL, gateway_payment_id TEXT NULL, customer_name TEXT, customer_phone TEXT)",
        "INSERT INTO orders (id, order_number, total_amount, payment_status, payment_method, customer_name, customer_phone) VALUES (1, '{$orderNumber}', 250.00, 'pending', 'online', 'Guest Buyer', '9876543210')",
        "CREATE TABLE payment_gateways (id INTEGER PRIMARY KEY, gateway_key TEXT, name TEXT, description TEXT, is_active INTEGER, is_test_mode INTEGER, is_recommended INTEGER, config_json TEXT, sort_order INTEGER, updated_at TEXT)",
        "INSERT INTO payment_gateways (gateway_key, name, description, is_active, is_test_mode, is_recommended, config_json, sort_order) VALUES ('razorpay', 'Razorpay Test', 'Test provider', 1, 1, 0, '{}', 1)",
        "CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER NULL, order_number TEXT NOT NULL, customer_id INTEGER NULL, customer_name TEXT NULL, customer_phone TEXT NULL, gateway TEXT NOT NULL, payment_method TEXT NOT NULL, amount NUMERIC NOT NULL, currency TEXT NOT NULL, status TEXT NOT NULL, gateway_order_id TEXT NULL, gateway_payment_id TEXT NULL, gateway_signature TEXT NULL, utr_reference TEXT NULL, webhook_payload TEXT NULL, notes TEXT NULL)",
    ];
    $result = invoke_endpoint('api/payment/create_order.php', $session, [], [
        'gateway' => 'razorpay', 'order_number' => $orderNumber, 'csrf_token' => 'provider-reservation-csrf'
    ], [], $setup,
        "SELECT status, gateway_order_id, notes FROM payment_transactions WHERE order_number = '{$orderNumber}' ORDER BY id DESC LIMIT 1");
    $ok = $result['status'] === 503
        && ($result['json']['error'] ?? '') === 'payment_status_unavailable'
        && ($result['inspect'][0]['status'] ?? '') === 'failed'
        && ($result['inspect'][0]['gateway_order_id'] ?? null) === null
        && str_contains((string)($result['inspect'][0]['notes'] ?? ''), 'configuration');
    return $ok;
});

run_test("Sec61.9b: Admin captured-payment reconciliation validates evidence, settles stock atomically, and audits retries", function() {
    $admin = [
        'csrf_token' => 'test-csrf',
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin'],
    ];
    $request = ['transaction_id' => 1, 'order_number' => 'ORD-CAPTURE-RETRY', 'csrf_token' => 'test-csrf'];
    $invokeFixture = static function (array $overrides = [], array $extraSql = []) use ($admin, $request): array {
        $setup = [
            "CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT UNIQUE, total_amount NUMERIC NOT NULL, payment_status TEXT NOT NULL, payment_method TEXT NOT NULL, payment_gateway TEXT NULL, gateway_payment_id TEXT NULL, stock_decremented INTEGER NOT NULL DEFAULT 0, notes TEXT NULL, updated_at TEXT NULL, fulfillment_status TEXT NULL, order_status TEXT NULL, status TEXT NULL)",
            "INSERT INTO orders (id, order_number, total_amount, payment_status, payment_method) VALUES (1, 'ORD-CAPTURE-RETRY', 250.00, 'pending', 'razorpay')",
            "CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY, order_number TEXT NOT NULL, gateway TEXT NOT NULL, status TEXT NOT NULL, amount NUMERIC NOT NULL, currency TEXT NOT NULL, gateway_order_id TEXT, gateway_payment_id TEXT)",
            "INSERT INTO payment_transactions (id, order_number, gateway, status, amount, currency, gateway_order_id, gateway_payment_id) VALUES (1, 'ORD-CAPTURE-RETRY', 'razorpay', 'captured', 250.00, 'INR', 'rzp-order-1', 'rzp-payment-1')",
            "CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER NOT NULL, product_id INTEGER NOT NULL, quantity INTEGER NOT NULL, variant_id INTEGER NULL)",
            "INSERT INTO order_items (id, order_id, product_id, quantity) VALUES (1, 1, 20, 2)",
            "CREATE TABLE products (id INTEGER PRIMARY KEY, sku TEXT NOT NULL, stock_qty INTEGER NOT NULL)",
            "INSERT INTO products (id, sku, stock_qty) VALUES (20, 'SKU-20', 10)",
            "CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT)",
        ];
        foreach ($overrides as $override) $setup[] = $override;
        foreach ($extraSql as $statement) $setup[] = $statement;
        return invoke_endpoint('api/payments/reconcile_captured.php', $admin, [], $request, [], $setup,
            "SELECT o.payment_status, o.payment_gateway, o.gateway_payment_id, o.stock_decremented, pr.stock_qty, (SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'ORD-CAPTURE-RETRY' AND status = 'captured') AS capture_count, (SELECT COUNT(*) FROM inventory_ledger WHERE reference_id = 'ORD-CAPTURE-RETRY') AS inventory_count, (SELECT COUNT(*) FROM audit_logs WHERE action = 'captured_gateway_reconciliation_retried') AS success_audit_count, (SELECT COUNT(*) FROM audit_logs WHERE action = 'captured_gateway_reconciliation_failed') AS warning_audit_count FROM orders o JOIN products pr ON pr.id = 20 WHERE o.order_number = 'ORD-CAPTURE-RETRY'", false, true);
    };

    $unauthorized = invoke_endpoint('api/payments/reconcile_captured.php', null, [], $request);
    $missingCsrf = invoke_endpoint('api/payments/reconcile_captured.php', $admin, [], ['transaction_id' => 1, 'order_number' => 'ORD-CAPTURE-RETRY']);
    $malformedId = invoke_endpoint('api/payments/reconcile_captured.php', $admin, [], ['transaction_id' => ['1'], 'order_number' => 'ORD-CAPTURE-RETRY', 'csrf_token' => 'test-csrf']);
    $wrongMethod = invoke_endpoint('api/payments/reconcile_captured.php', $admin, [], [], ['REQUEST_METHOD' => 'PATCH']);
    if ($unauthorized['status'] !== 401 || $missingCsrf['status'] !== 403 || $malformedId['status'] !== 400 || $wrongMethod['status'] !== 405) return false;

    $success = $invokeFixture();
    if ($success['status'] !== 200 || empty($success['json']['success'])
        || ($success['inspect'][0]['payment_status'] ?? '') !== 'paid'
        || ($success['inspect'][0]['payment_gateway'] ?? '') !== 'razorpay'
        || ($success['inspect'][0]['gateway_payment_id'] ?? '') !== 'rzp-payment-1'
        || (int)($success['inspect'][0]['stock_decremented'] ?? 0) !== 1
        || (int)($success['inspect'][0]['stock_qty'] ?? -1) !== 8
        || (int)($success['inspect'][0]['capture_count'] ?? 0) !== 1
        || (int)($success['inspect'][0]['inventory_count'] ?? 0) !== 1
        || (int)($success['inspect'][0]['success_audit_count'] ?? 0) !== 1) return false;

    $amountMismatch = $invokeFixture(["UPDATE orders SET total_amount = 251.00 WHERE order_number = 'ORD-CAPTURE-RETRY'"]);
    $duplicateCapture = $invokeFixture([], ["INSERT INTO payment_transactions (id, order_number, gateway, status, amount, currency, gateway_order_id, gateway_payment_id) VALUES (2, 'ORD-CAPTURE-RETRY', 'cashfree', 'captured', 250.00, 'INR', 'cf-order-2', 'cf-payment-2')"]);
    $cancelledOrder = $invokeFixture(["UPDATE orders SET status = 'cancelled' WHERE order_number = 'ORD-CAPTURE-RETRY'"]);
    foreach ([$amountMismatch, $duplicateCapture, $cancelledOrder] as $blocked) {
        if ($blocked['status'] !== 409
            || ($blocked['inspect'][0]['payment_status'] ?? '') !== 'pending'
            || (int)($blocked['inspect'][0]['stock_qty'] ?? -1) !== 10
            || (int)($blocked['inspect'][0]['inventory_count'] ?? 0) !== 0) return false;
    }

    $stockFailure = $invokeFixture([], ["CREATE TRIGGER reject_reconcile_stock BEFORE UPDATE OF stock_qty ON products BEGIN SELECT RAISE(FAIL, 'stock update rejected'); END"]);
    return $stockFailure['status'] === 503
        && ($stockFailure['json']['reconciliation_required'] ?? false) === true
        && ($stockFailure['inspect'][0]['payment_status'] ?? '') === 'pending'
        && (int)($stockFailure['inspect'][0]['stock_qty'] ?? -1) === 10
        && (int)($stockFailure['inspect'][0]['capture_count'] ?? 0) === 1
        && (int)($stockFailure['inspect'][0]['inventory_count'] ?? 0) === 0
        && (int)($stockFailure['inspect'][0]['success_audit_count'] ?? 0) === 0
        && (int)($stockFailure['inspect'][0]['warning_audit_count'] ?? 0) === 1;
});

run_test("Sec61.10: Shipping API validates action, tracking, zone, shipment, and exception inputs", function() {
    $action = invoke_endpoint('api/shipping.php', null, [], ['action' => ['save_zone']]);
    $pin = invoke_endpoint('api/shipping.php', null, [], ['action' => 'check_pincode', 'pincode' => ['395003']]);
    $track = invoke_endpoint('api/shipping.php', null, ['action' => 'track', 'awb' => ['AWB123']]);
    $zone = invoke_endpoint('api/shipping.php', null, [], ['action' => 'save_zone', 'zone_name' => ['West']]);
    $zonePrecision = invoke_endpoint('api/shipping.php', null, [], ['action' => 'save_zone', 'base_rate' => 12.345]);
    $zoneOverflow = invoke_endpoint('api/shipping.php', null, [], ['action' => 'save_zone', 'free_threshold' => '100000000.00']);
    $shippingAdmin = ['csrf_token' => 'test-csrf', 'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'role' => 'super_admin']];
    $rateExponent = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'update_rates', 'csrf_token' => 'test-csrf',
        'rates' => [['zone_code' => 'W', 'zone_name' => 'West', 'base_rate' => '1e2', 'per_unit_rate' => '0', 'free_threshold' => '0']]
    ]);
    $ratePrecision = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'update_rates', 'csrf_token' => 'test-csrf',
        'rates' => [['zone_code' => 'W', 'zone_name' => 'West', 'base_rate' => 12.345, 'per_unit_rate' => 0, 'free_threshold' => 0]]
    ]);
    $rateMissing = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'update_rates', 'csrf_token' => 'test-csrf',
        'rates' => [['zone_code' => 'W', 'zone_name' => 'West', 'per_unit_rate' => 0, 'free_threshold' => 0]]
    ]);
    $rateBlank = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'update_rates', 'csrf_token' => 'test-csrf',
        'rates' => [['zone_code' => 'W', 'zone_name' => 'West', 'base_rate' => '', 'per_unit_rate' => 0, 'free_threshold' => 0]]
    ]);
    $manifest = invoke_endpoint('api/shipping.php', null, ['action' => 'get_shipments', 'limit' => ['100']]);
    $exception = invoke_endpoint('api/shipping.php', null, [], ['action' => 'resolve_exception', 'exception_id' => ['1']]);
    $method = invoke_endpoint('api/shipping.php', null, [], [], ['REQUEST_METHOD' => 'PATCH']);
    return $action['status'] === 400 && ($action['json']['error'] ?? '') === 'invalid_action'
        && $pin['status'] === 400 && ($pin['json']['error'] ?? '') === 'invalid_pincode'
        && $track['status'] === 400 && ($track['json']['error'] ?? '') === 'invalid_awb'
        && $zone['status'] === 400 && ($zone['json']['error'] ?? '') === 'invalid_zone'
        && $zonePrecision['status'] === 400 && ($zonePrecision['json']['field'] ?? '') === 'base_rate'
        && $zoneOverflow['status'] === 400 && ($zoneOverflow['json']['field'] ?? '') === 'free_threshold'
        && $rateExponent['status'] === 400
        && $ratePrecision['status'] === 400
        && $rateMissing['status'] === 400
        && $rateBlank['status'] === 400
        && $manifest['status'] === 400 && ($manifest['json']['error'] ?? '') === 'invalid_pagination_or_filter'
        && $exception['status'] === 400 && ($exception['json']['error'] ?? '') === 'invalid_exception'
        && $method['status'] === 405 && ($method['json']['error'] ?? '') === 'method_not_allowed';
});

run_test("Sec61.10c: Shipping rate, zone, and exception changes roll back when audit persistence fails", function() {
    $shippingAdmin = ['csrf_token' => 'test-csrf', 'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin']];
    $auditTable = "CREATE TABLE shipping_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, event_type TEXT NOT NULL, carrier TEXT NULL, awb_number TEXT NULL, order_number TEXT NULL, admin_user TEXT NOT NULL, ip_address TEXT NULL, details TEXT NULL, status_code INTEGER DEFAULT 200, created_at TEXT DEFAULT CURRENT_TIMESTAMP)";
    $rejectAudit = "CREATE TRIGGER reject_shipping_audit BEFORE INSERT ON shipping_audit_logs BEGIN SELECT RAISE(FAIL, 'audit rejected'); END";
    $rateSetup = [
        "CREATE TABLE shipping_zones (id INTEGER PRIMARY KEY AUTOINCREMENT, zone_code TEXT NOT NULL UNIQUE, zone_name TEXT NOT NULL, state_names TEXT NULL, city_names TEXT NULL, pincode_prefixes TEXT NULL, base_rate REAL NOT NULL DEFAULT 0, per_unit_rate REAL NOT NULL DEFAULT 0, free_threshold REAL NOT NULL DEFAULT 0, sla TEXT NOT NULL DEFAULT '', is_active INTEGER NOT NULL DEFAULT 0, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)",
        "INSERT INTO shipping_zones (zone_code, zone_name, city_names, base_rate, per_unit_rate, free_threshold, sla) VALUES ('W', 'Original West', 'Surat', 10, 1, 500, 'Existing')",
        $auditTable,
        $rejectAudit,
    ];
    $zoneSetup = [
        $rateSetup[0],
        "INSERT INTO shipping_zones (zone_code, zone_name, city_names, base_rate, per_unit_rate, free_threshold, sla) VALUES ('W', 'Original West', 'Surat', 10, 1, 500, 'Existing')",
        $auditTable,
        $rejectAudit,
    ];
    $exceptionSetup = [
        "CREATE TABLE shipping_exceptions (id INTEGER PRIMARY KEY, status TEXT NOT NULL, resolution_notes TEXT NULL, resolved_at TEXT NULL, updated_at TEXT NULL)",
        "INSERT INTO shipping_exceptions (id, status, resolution_notes) VALUES (7, 'PENDING', '')",
        $auditTable,
        $rejectAudit,
    ];
    $rateResult = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'update_rates', 'csrf_token' => 'test-csrf',
        'rates' => [['zone_code' => 'W', 'zone_name' => 'Changed West', 'coverage' => 'Surat', 'base_rate' => '29.50', 'per_unit_rate' => '2.00', 'free_threshold' => '1000.00', 'sla' => 'Updated']]
    ], [], $rateSetup, "SELECT zone_name, base_rate, (SELECT COUNT(*) FROM shipping_audit_logs) AS audit_count FROM shipping_zones WHERE zone_code = 'W'");
    $zoneResult = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'save_zone', 'csrf_token' => 'test-csrf', 'zone_code' => 'W', 'zone_name' => 'Changed West',
        'state_names' => 'Gujarat', 'city_names' => 'Surat', 'pincode_prefixes' => '39',
        'base_rate' => '29.50', 'per_unit_rate' => '2.00', 'free_threshold' => '1000.00', 'sla' => 'Updated', 'is_active' => 1,
    ], [], $zoneSetup, "SELECT zone_name, base_rate, (SELECT COUNT(*) FROM shipping_audit_logs) AS audit_count FROM shipping_zones WHERE zone_code = 'W'");
    $exceptionResult = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'resolve_exception', 'csrf_token' => 'test-csrf', 'exception_id' => 7, 'status' => 'RESOLVED', 'notes' => 'Customer confirmed delivery'
    ], [], $exceptionSetup, "SELECT status, resolution_notes, (SELECT COUNT(*) FROM shipping_audit_logs) AS audit_count FROM shipping_exceptions WHERE id = 7");
    return $rateResult['status'] === 503 && ($rateResult['inspect'][0]['zone_name'] ?? '') === 'Original West'
        && (float)($rateResult['inspect'][0]['base_rate'] ?? -1) === 10.0 && (int)($rateResult['inspect'][0]['audit_count'] ?? -1) === 0
        && $zoneResult['status'] === 503 && ($zoneResult['inspect'][0]['zone_name'] ?? '') === 'Original West'
        && (float)($zoneResult['inspect'][0]['base_rate'] ?? -1) === 10.0 && (int)($zoneResult['inspect'][0]['audit_count'] ?? -1) === 0
        && $exceptionResult['status'] === 503 && ($exceptionResult['inspect'][0]['status'] ?? '') === 'PENDING'
        && ($exceptionResult['inspect'][0]['resolution_notes'] ?? '') === '' && (int)($exceptionResult['inspect'][0]['audit_count'] ?? -1) === 0;
});

run_test("Sec61.10d: Successful shipping mutations and audit records commit together", function() {
    $shippingAdmin = ['csrf_token' => 'test-csrf', 'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin']];
    $auditTable = "CREATE TABLE shipping_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, event_type TEXT NOT NULL, carrier TEXT NULL, awb_number TEXT NULL, order_number TEXT NULL, admin_user TEXT NOT NULL, ip_address TEXT NULL, details TEXT NULL, status_code INTEGER DEFAULT 200, created_at TEXT DEFAULT CURRENT_TIMESTAMP)";
    $zoneTable = "CREATE TABLE shipping_zones (id INTEGER PRIMARY KEY AUTOINCREMENT, zone_code TEXT NOT NULL UNIQUE, zone_name TEXT NOT NULL, state_names TEXT NULL, city_names TEXT NULL, pincode_prefixes TEXT NULL, base_rate REAL NOT NULL DEFAULT 0, per_unit_rate REAL NOT NULL DEFAULT 0, free_threshold REAL NOT NULL DEFAULT 0, sla TEXT NOT NULL DEFAULT '', is_active INTEGER NOT NULL DEFAULT 0, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)";
    $rateResult = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'update_rates', 'csrf_token' => 'test-csrf',
        'rates' => [['zone_code' => 'W', 'zone_name' => 'West', 'coverage' => 'Surat', 'base_rate' => '29.50', 'per_unit_rate' => '2.00', 'free_threshold' => '1000.00', 'sla' => 'Updated']]
    ], [], [$zoneTable, $auditTable], "SELECT zone_name, base_rate, (SELECT COUNT(*) FROM shipping_audit_logs WHERE event_type = 'RATE_UPDATE') AS audit_count FROM shipping_zones WHERE zone_code = 'W'");
    $zoneResult = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'save_zone', 'csrf_token' => 'test-csrf', 'zone_code' => 'W', 'zone_name' => 'West',
        'state_names' => 'Gujarat', 'city_names' => 'Surat', 'pincode_prefixes' => '39',
        'base_rate' => '29.50', 'per_unit_rate' => '2.00', 'free_threshold' => '1000.00', 'sla' => 'Updated', 'is_active' => 1,
    ], [], [$zoneTable, $auditTable], "SELECT zone_name, base_rate, (SELECT COUNT(*) FROM shipping_audit_logs WHERE event_type = 'ZONE_UPDATE') AS audit_count FROM shipping_zones WHERE zone_code = 'W'");
    $exceptionResult = invoke_endpoint('api/shipping.php', $shippingAdmin, [], [
        'action' => 'resolve_exception', 'csrf_token' => 'test-csrf', 'exception_id' => 7, 'status' => 'RESOLVED', 'notes' => 'Customer confirmed delivery'
    ], [], ["CREATE TABLE shipping_exceptions (id INTEGER PRIMARY KEY, status TEXT NOT NULL, resolution_notes TEXT NULL, resolved_at TEXT NULL, updated_at TEXT NULL)", "INSERT INTO shipping_exceptions (id, status) VALUES (7, 'PENDING')", $auditTable], "SELECT status, resolution_notes, resolved_at, (SELECT COUNT(*) FROM shipping_audit_logs WHERE event_type = 'EXCEPTION_RESOLVE') AS audit_count FROM shipping_exceptions WHERE id = 7");
    return $rateResult['status'] === 200 && ($rateResult['json']['success'] ?? false) === true
        && ($rateResult['inspect'][0]['zone_name'] ?? '') === 'West' && (float)($rateResult['inspect'][0]['base_rate'] ?? 0) === 29.5 && (int)($rateResult['inspect'][0]['audit_count'] ?? 0) === 1
        && $zoneResult['status'] === 200 && ($zoneResult['json']['success'] ?? false) === true
        && ($zoneResult['inspect'][0]['zone_name'] ?? '') === 'West' && (float)($zoneResult['inspect'][0]['base_rate'] ?? 0) === 29.5 && (int)($zoneResult['inspect'][0]['audit_count'] ?? 0) === 1
        && $exceptionResult['status'] === 200 && ($exceptionResult['json']['success'] ?? false) === true
        && ($exceptionResult['inspect'][0]['status'] ?? '') === 'RESOLVED' && ($exceptionResult['inspect'][0]['resolution_notes'] ?? '') === 'Customer confirmed delivery'
        && !empty($exceptionResult['inspect'][0]['resolved_at']) && (int)($exceptionResult['inspect'][0]['audit_count'] ?? 0) === 1;
});

run_test("Sec61.10e: Editing an inactive shipping zone preserves its state unless explicitly activated", function() {
    $shippingAdmin = ['csrf_token' => 'test-csrf', 'admin_logged_in' => true, 'admin_user' => ['id' => 1, 'name' => 'Test Owner', 'role' => 'super_admin']];
    $setup = [
        "CREATE TABLE shipping_zones (id INTEGER PRIMARY KEY AUTOINCREMENT, zone_code TEXT NOT NULL UNIQUE, zone_name TEXT NOT NULL, state_names TEXT NULL, city_names TEXT NULL, pincode_prefixes TEXT NULL, base_rate REAL NOT NULL DEFAULT 0, per_unit_rate REAL NOT NULL DEFAULT 0, free_threshold REAL NOT NULL DEFAULT 0, sla TEXT NOT NULL DEFAULT '', is_active INTEGER NOT NULL DEFAULT 0, updated_at TEXT DEFAULT CURRENT_TIMESTAMP)",
        "INSERT INTO shipping_zones (zone_code, zone_name, base_rate, per_unit_rate, free_threshold, is_active) VALUES ('W', 'Inactive West', 10, 1, 500, 0)",
        "CREATE TABLE shipping_audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, event_type TEXT NOT NULL, carrier TEXT NULL, awb_number TEXT NULL, order_number TEXT NULL, admin_user TEXT NOT NULL, ip_address TEXT NULL, details TEXT NULL, status_code INTEGER DEFAULT 200, created_at TEXT DEFAULT CURRENT_TIMESTAMP)",
    ];
    $editPayload = [
        'action' => 'save_zone', 'csrf_token' => 'test-csrf', 'zone_code' => 'W', 'zone_name' => 'Renamed West',
        'state_names' => 'Gujarat', 'city_names' => 'Surat', 'pincode_prefixes' => '39',
        'base_rate' => '19.00', 'per_unit_rate' => '2.00', 'free_threshold' => '900.00', 'sla' => 'Planning note', 'is_active' => '0',
    ];
    $inactiveEdit = invoke_endpoint('api/shipping.php', $shippingAdmin, [], $editPayload, [], $setup, "SELECT is_active, zone_name, (SELECT COUNT(*) FROM shipping_audit_logs) AS audit_count FROM shipping_zones WHERE zone_code = 'W'");
    $activatePayload = $editPayload;
    $activatePayload['is_active'] = '1';
    $activateResult = invoke_endpoint('api/shipping.php', $shippingAdmin, [], $activatePayload, [], $setup, "SELECT is_active, zone_name FROM shipping_zones WHERE zone_code = 'W'");
    return $inactiveEdit['status'] === 200 && ($inactiveEdit['json']['success'] ?? false) === true
        && (int)($inactiveEdit['inspect'][0]['is_active'] ?? -1) === 0 && ($inactiveEdit['inspect'][0]['zone_name'] ?? '') === 'Renamed West'
        && (int)($inactiveEdit['inspect'][0]['audit_count'] ?? 0) === 1
        && $activateResult['status'] === 200 && ($activateResult['json']['success'] ?? false) === true
        && (int)($activateResult['inspect'][0]['is_active'] ?? -1) === 1;
});

run_test("Sec61.10a: Shipping rate matrix validates visible required fields before sending", function() {
    $ui = (string)file_get_contents(__DIR__ . '/../admin/shipping/rates.php');
    $saveFunction = strstr($ui, 'function saveShippingRateMatrix()');
    return $saveFunction !== false
        && str_contains($saveFunction, 'form.checkValidity()')
        && str_contains($saveFunction, 'input.value.trim()')
        && str_contains($saveFunction, 'Number.isFinite(input.valueAsNumber)')
        && !str_contains($saveFunction, "parseFloat(r.querySelector('.rate-base').value) || 0")
        && !str_contains($saveFunction, "parseFloat(r.querySelector('.rate-per-unit').value) || 0")
        && !str_contains($saveFunction, "parseFloat(r.querySelector('.rate-free-threshold').value) || 0");
});

run_test("Sec61.10b: Shipment tracking falls back to legacy status and does not hide cancellation", function() {
    $setup = [
        "CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, fulfillment_status TEXT, order_status TEXT, tracking_number TEXT, awb_number TEXT, courier_name TEXT, courier_partner TEXT)",
        "INSERT INTO orders VALUES (1, 'ORDER-TRACK-LEGACY', '', 'delivered', 'TRACK-LEGACY-1', NULL, NULL, NULL)",
        "INSERT INTO orders VALUES (2, 'ORDER-TRACK-CANCELLED', 'delivered', 'cancelled', 'TRACK-CANCELLED-2', NULL, NULL, NULL)",
    ];
    $legacy = invoke_endpoint('api/shipping.php', null, ['action' => 'track', 'awb' => 'TRACK-LEGACY-1'], [], [], $setup);
    $cancelled = invoke_endpoint('api/shipping.php', null, ['action' => 'track', 'awb' => 'TRACK-CANCELLED-2'], [], [], $setup);
    return ($legacy['json']['current_status'] ?? '') === 'Delivered'
        && ($cancelled['json']['current_status'] ?? '') === 'Cancelled';
});

run_test("Sec61.11: Carrier webhooks require POST, bounded signatures, and canonical status mapping", function() {
    $files = [
        'bluedart.php' => ["'', 'BlueDart Express')", 'CarrierStatusMapper::blueDart'],
        'delhivery.php' => ["'', 'Delhivery Express')", 'CarrierStatusMapper::delhivery'],
        'tci.php' => ["'', 'TCI Freight Express')", 'CarrierStatusMapper::tci'],
    ];
    foreach ($files as $file => [$carrierGuard, $statusMapper]) {
        $source = (string)file_get_contents(__DIR__ . '/../api/webhooks/' . $file);
        if (!str_contains($source, "!== 'POST'")
            || !str_contains($source, 'strlen($rawPayload) > 1048576')
            || !str_contains($source, 'is_string($rawProvidedSig)')
            || !str_contains($source, 'TRACKING_FIELDS_REQUIRED')
            || !str_contains($source, $carrierGuard)
            || !str_contains($source, "src/CarrierStatusMapper.php")
            || !str_contains($source, $statusMapper)) return false;
    }
    return true;
});

run_test("Sec61.12: Payment and WhatsApp webhooks bound signed requests and event fields", function() {
    $razorpay = (string)file_get_contents(__DIR__ . '/../api/webhooks/razorpay.php');
    $cashfree = (string)file_get_contents(__DIR__ . '/../api/webhooks/cashfree.php');
    $whatsapp = (string)file_get_contents(__DIR__ . '/../api/webhooks/whatsapp.php');
    return str_contains($razorpay, "!== 'POST'") && str_contains($razorpay, 'strlen($rawBody) > 1048576')
        && str_contains($razorpay, 'is_string($rawSignature)') && str_contains($razorpay, 'Invalid Razorpay payment entity.')
        && str_contains($cashfree, "!== 'POST'") && str_contains($cashfree, 'strlen($rawBody) > 1048576')
        && str_contains($cashfree, 'is_string($rawSignature)') && str_contains($cashfree, 'Invalid Cashfree payment amount.')
        && str_contains($whatsapp, "!== 'POST'") && str_contains($whatsapp, 'strlen($rawPayload) > 1048576')
        && str_contains($whatsapp, 'is_string($rawSignature)') && str_contains($whatsapp, 'Invalid verification challenge');
});

echo "\n========================================================================\n";
echo "   RESULTS: {$passed} PASSED / " . ($passed + $failed) . " TOTAL (" . ($failed === 0 ? "100% SUCCESS" : "FAILURES DETECTED") . ")\n";
echo "========================================================================\n\n";

exit($failed > 0 ? 1 : 0);
