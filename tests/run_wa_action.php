<?php
$raw = file_get_contents('php://stdin');
$input = json_decode($raw, true) ?: [];
$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['REQUEST_METHOD'] = $input['method'] ?? 'GET';
$_GET = $input['params'] ?? [];
$_POST = $input['params'] ?? [];
$_REQUEST = $input['params'] ?? [];
$_SERVER['SCRIPT_NAME'] = '/api/whatsapp.php';
if (session_status() === PHP_SESSION_NONE) session_start();
$_SESSION = [];
if (!in_array($_REQUEST['action'] ?? '', ['get_info', 'generate_link'], true)) {
    $_SESSION = [
        'admin_logged_in' => true,
        'admin_user' => ['id' => 1, 'role' => 'super_admin'],
        'csrf_token' => 'wa-test-csrf'
    ];
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
        $_POST['csrf_token'] = 'wa-test-csrf';
        $_REQUEST['csrf_token'] = 'wa-test-csrf';
    }
}
require_once __DIR__ . '/../src/Database.php';
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, role TEXT, status TEXT);");
$pdo->exec("INSERT INTO users (id, name, email, role, status) VALUES (1, 'Test Admin', 'admin@example.test', 'super_admin', 'active');");
$pdo->exec("CREATE TABLE admin_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT UNIQUE, user_id INTEGER, user_name TEXT, role TEXT, ip_address TEXT, user_agent TEXT, device_type TEXT, status TEXT, last_activity TEXT, created_at TEXT);");
$pdo->exec("CREATE TABLE notification_templates (id INTEGER PRIMARY KEY, template_key TEXT, channel TEXT, title TEXT, subject TEXT, category TEXT, content TEXT, variables_json TEXT, is_active INTEGER, meta_template_id TEXT, dlt_template_id TEXT, created_at TEXT, updated_at TEXT);");
$pdo->exec("CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, phone TEXT, type TEXT, status TEXT, credit_limit REAL DEFAULT 0, lifetime_spend REAL DEFAULT 0, created_at TEXT);");
$pdo->exec("INSERT INTO customers (id, name, phone, type, status, credit_limit, lifetime_spend, created_at) VALUES (1, 'Synthetic WhatsApp Test Contact', '9876543210', 'wholesale', 'active', 0, 0, CURRENT_TIMESTAMP);");
$pdo->exec("INSERT INTO notification_templates (id, template_key, channel, title, category, content, variables_json, is_active) VALUES
    (1, 'wa_order', 'whatsapp', 'Order Confirmation', 'Utility', 'Order {{order_no}} confirmed', '[]', 1),
    (2, 'wa_dispatch', 'whatsapp', 'Dispatch Notice', 'Utility', 'Order {{order_no}} dispatched', '[]', 1),
    (3, 'wa_quote', 'whatsapp', 'Wholesale Quote', 'Marketing', 'Quote for {{merchant_name}}', '[]', 1)");
$databaseMode = (string)($input['database_mode'] ?? 'connected');
if ($databaseMode === 'offline') {
    \DTBrand\Database::setPdo(null, false);
} else {
    if ($databaseMode === 'missing_templates') {
        $pdo->exec('DROP TABLE notification_templates');
    } elseif ($databaseMode === 'missing_customers') {
        $pdo->exec('DROP TABLE customers');
    }
    \DTBrand\Database::setPdo($pdo, $databaseMode === 'demo');
}
if ($databaseMode === 'many_leads' && !\DTBrand\Database::isMockMode()) {
    $extraLead = $pdo->prepare("INSERT INTO customers (id, name, phone, type, status, credit_limit, lifetime_spend, created_at) VALUES (?, ?, ?, 'retailer', 'active', 0, 0, CURRENT_TIMESTAMP)");
    for ($leadId = 2; $leadId <= 102; $leadId++) {
        $extraLead->execute([$leadId, 'Synthetic Lead ' . $leadId, '91910000' . str_pad((string)$leadId, 3, '0', STR_PAD_LEFT)]);
    }
}
if (!\DTBrand\Database::isMockMode() && !empty($_SESSION['admin_logged_in']) && is_array($_SESSION['admin_user'] ?? null)) {
    $admin = $_SESSION['admin_user'];
    $adminId = (int)($admin['id'] ?? 0);
    $adminRole = strtolower(trim((string)($admin['role'] ?? '')));
    if ($adminId > 0 && $adminRole !== '') {
        $sessionStmt = $pdo->prepare("INSERT INTO admin_sessions (session_id, user_id, user_name, role, ip_address, user_agent, device_type, status, last_activity, created_at) VALUES (?, ?, ?, ?, '127.0.0.1', 'WhatsApp API test', 'test', 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        $sessionStmt->execute([session_id(), $adminId, (string)($admin['name'] ?? 'Test Admin'), $adminRole]);
    }
}
require __DIR__ . '/../api/whatsapp.php';
