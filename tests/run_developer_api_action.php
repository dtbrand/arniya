<?php
declare(strict_types=1);

/** Isolated API integration harness with a persisted, valid SQLite admin session. */
require_once __DIR__ . '/../src/Database.php';

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo json_encode(['status' => 'harness_error', 'message' => 'PDO SQLite driver is required']);
    exit(2);
}

session_id('dt-developer-api-unit-test');
session_start();
$_SESSION = [
    'admin_logged_in' => true,
    'admin_user' => ['id' => 1, 'name' => 'Developer API Test Admin', 'email' => 'admin@example.test', 'role' => 'super_admin'],
    'csrf_token' => bin2hex(random_bytes(32)),
];

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL, role TEXT NOT NULL, status TEXT NOT NULL)");
$pdo->exec("CREATE TABLE admin_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT UNIQUE, user_id INTEGER NOT NULL, user_name TEXT, role TEXT NOT NULL, ip_address TEXT, user_agent TEXT, device_type TEXT, status TEXT NOT NULL, last_activity TEXT, created_at TEXT)");
$user = $pdo->prepare("INSERT INTO users (id, name, role, status) VALUES (1, 'Developer API Test Admin', 'super_admin', 'active')");
$user->execute();
$session = $pdo->prepare("INSERT INTO admin_sessions (session_id, user_id, user_name, role, ip_address, user_agent, device_type, status, last_activity, created_at) VALUES (?, 1, 'Developer API Test Admin', 'super_admin', '127.0.0.1', 'DT Developer API unit harness', 'test', 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
$session->execute([session_id()]);
$pdo->exec("CREATE TABLE _migrations (id INTEGER PRIMARY KEY AUTOINCREMENT, migration TEXT NOT NULL, description TEXT NULL, applied_at TEXT NULL, execution_time_ms INTEGER NULL)");
DTBrand\Database::setPdo($pdo, false);
require_once __DIR__ . '/../src/DeveloperManager.php';
DTBrand\DeveloperManager::resetInstance();
$developerManager = DTBrand\DeveloperManager::getInstance($pdo);

$_SERVER['REQUEST_URI'] = '/api/developer.php';
$_SERVER['SCRIPT_NAME'] = '/api/developer.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$_SERVER['HTTP_USER_AGENT'] = 'DT Developer API unit harness';
$_SERVER['HTTP_X_CSRF_TOKEN'] = $_SESSION['csrf_token'];
$payload = base64_decode((string)($argv[1] ?? ''), true);
$decodedPayload = is_string($payload) ? (json_decode($payload, true) ?: []) : [];
$simulateReadError = $decodedPayload['_simulate_read_error'] ?? null;
if (in_array($simulateReadError, ['webhook_events', 'queue_jobs'], true)) {
    $pdo->exec('DROP TABLE `' . $simulateReadError . '`');
    unset($decodedPayload['_simulate_read_error']);
} elseif ($simulateReadError === 'migrations') {
    $pdo->exec('DROP TABLE `_migrations`');
    unset($decodedPayload['_simulate_read_error']);
}
$isReadAction = is_array($decodedPayload) && in_array(($decodedPayload['action'] ?? null), ['api_keys', 'telemetry', 'webhooks', 'queue', 'migrations', 'curl_snippet'], true);
$_SERVER['REQUEST_METHOD'] = $isReadAction ? 'GET' : 'POST';
$_POST = $isReadAction ? [] : (is_array($decodedPayload) ? $decodedPayload : []);
$_GET = $isReadAction && is_array($decodedPayload) ? $decodedPayload : [];

require __DIR__ . '/../api/developer.php';
