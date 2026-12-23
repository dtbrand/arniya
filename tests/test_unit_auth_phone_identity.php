<?php
declare(strict_types=1);

error_reporting(E_ALL & ~E_DEPRECATED);
if (session_status() === PHP_SESSION_NONE) session_start();

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';

use DTBrand\Auth;
use DTBrand\Database;

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$pdo->sqliteCreateFunction('NOW', static fn(): string => date('Y-m-d H:i:s'));
$pdo->exec("CREATE TABLE customers (
    id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, business_name TEXT, phone TEXT NOT NULL UNIQUE,
    email TEXT DEFAULT '', password_hash TEXT, type TEXT DEFAULT 'retail', requested_trade_type TEXT DEFAULT NULL, tier TEXT DEFAULT 'Standard',
    city TEXT DEFAULT '', state TEXT DEFAULT '', gstin TEXT, pan TEXT, status TEXT DEFAULT 'active',
    kyc_status TEXT DEFAULT 'unverified', credit_limit REAL DEFAULT 0, outstanding_balance REAL DEFAULT 0,
    gst_verified INTEGER DEFAULT 0, created_at TEXT, last_login TEXT
)");
$pdo->exec("CREATE TABLE users (
    id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, phone TEXT,
    password_hash TEXT NOT NULL, role TEXT DEFAULT 'admin', status TEXT DEFAULT 'active',
    last_login TEXT, created_at TEXT
)");
$pdo->exec("CREATE TABLE admin_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT, session_id TEXT NOT NULL UNIQUE, user_id INTEGER NOT NULL,
    user_name TEXT NOT NULL, role TEXT NOT NULL, ip_address TEXT NOT NULL, user_agent TEXT,
    device_type TEXT DEFAULT 'desktop', status TEXT DEFAULT 'active', last_activity TEXT, created_at TEXT
)");

$foreignHash = password_hash('ForeignPass123', PASSWORD_BCRYPT);
$pdo->prepare("INSERT INTO customers (name, phone, email, password_hash, type, status) VALUES (?, ?, ?, ?, 'retail', 'active')")
    ->execute(['Foreign Customer', '+1 98765 43210', 'foreign@example.test', $foreignHash]);
$pdo->prepare("INSERT INTO users (name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, 'admin', 'active')")
    ->execute(['Indian Admin', 'indian-admin@example.test', '+91 98765 43210', password_hash('IndianAdmin123', PASSWORD_BCRYPT)]);
$pdo->prepare("INSERT INTO users (name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, 'admin', 'active')")
    ->execute(['Foreign Admin', 'foreign-admin@example.test', '+1 98765 43210', password_hash('ForeignAdmin123', PASSWORD_BCRYPT)]);

Database::setPdo($pdo, false);
$rateLimitDir = sys_get_temp_dir() . '/dt-auth-phone-' . bin2hex(random_bytes(6));
if (!mkdir($rateLimitDir, 0700, true)) {
    fwrite(STDERR, "Could not create isolated auth test rate-limit directory.\n");
    exit(1);
}
// Windows fileperms() cannot attest to POSIX 0700 for a custom directory.
// Exercise the normal application store with a unique test identity there.
putenv(PHP_OS_FAMILY === 'Windows' ? 'DT_RATE_LIMIT_DIR' : 'DT_RATE_LIMIT_DIR=' . $rateLimitDir);
putenv('ADMIN_EMAIL=');
putenv('ADMIN_PASSWORD=');
putenv('ADMIN_PHONE=');
$_SERVER['REMOTE_ADDR'] = '2001:db8::' . bin2hex(random_bytes(2)) . ':' . bin2hex(random_bytes(2));

$registration = Auth::register([
    'name' => 'Indian Customer', 'phone' => '+91 98765 43210', 'email' => 'indian@example.test', 'password' => 'IndianPass123'
]);
$storedPhone = $pdo->query("SELECT phone FROM customers WHERE email = 'indian@example.test'")->fetchColumn();
$customerLogin = Auth::login('09876543210', 'IndianPass123');
$junkPhoneLogin = Auth::login('text 9876543210', 'IndianPass123');
$adminLogin = Auth::adminLogin('+91 98765 43210', 'IndianAdmin123');

foreach (['09876543210', 'text 9876543210'] as $identity) {
    RateLimiter::clear('login', $_SERVER['REMOTE_ADDR'] . ':' . $identity);
}
RateLimiter::clear('admin_login', $_SERVER['REMOTE_ADDR'] . ':+91 98765 43210');
$files = glob($rateLimitDir . '/ratelimit_*') ?: [];
foreach ($files as $file) @unlink($file);
@rmdir($rateLimitDir);

if (empty($registration['success']) || $storedPhone !== '9876543210'
    || empty($customerLogin['success']) || ($customerLogin['user']['email'] ?? '') !== 'indian@example.test'
    || !empty($junkPhoneLogin['success']) || empty($adminLogin['success'])
    || ($adminLogin['admin']['email'] ?? '') !== 'indian-admin@example.test') {
    fwrite(STDERR, "Phone identity tests failed for registration, customer login, or admin login.\n");
    exit(1);
}

fwrite(STDOUT, "Auth phone identity suite: 7 checks passed.\n");
