<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/../src/OperatingExpenseManager.php';
require_once __DIR__ . '/../src/ReportManager.php';

use DTBrand\AuditManager;
use DTBrand\Database;
use DTBrand\OperatingExpenseManager;
use DTBrand\ReportManager;

$passed = 0;
$failed = 0;
$assert = static function (bool $condition, string $message) use (&$passed, &$failed): void {
    if ($condition) {
        echo "[PASS] {$message}\n";
        $passed++;
    } else {
        echo "[FAIL] {$message}\n";
        $failed++;
    }
};

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON');
$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$pdo->exec("CREATE TABLE operating_expense_ledger (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    entry_type TEXT NOT NULL,
    amount_signed DECIMAL(12,2) NOT NULL,
    category TEXT NOT NULL,
    description TEXT NOT NULL,
    incurred_on TEXT NOT NULL,
    vendor TEXT NULL,
    reference_text TEXT NULL,
    reverses_entry_id INTEGER NULL UNIQUE,
    idempotency_hash TEXT NOT NULL UNIQUE,
    request_fingerprint TEXT NOT NULL,
    recorded_by INTEGER NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (reverses_entry_id) REFERENCES operating_expense_ledger(id) ON DELETE RESTRICT
);
CREATE TABLE orders (
    id INTEGER PRIMARY KEY, customer_id INTEGER, total_amount REAL, gst_amount REAL,
    order_status TEXT, fulfillment_status TEXT, payment_status TEXT, payment_method TEXT,
    channel TEXT, courier_partner TEXT, shipping_fee REAL, created_at TEXT
);
CREATE TABLE customers (id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, business_name TEXT, type TEXT, tier TEXT, city TEXT, state TEXT);
CREATE TABLE products (id INTEGER PRIMARY KEY, title TEXT, sku TEXT, category_name TEXT, retail_price REAL, stock_qty INTEGER);
CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INTEGER, refund_amount REAL, created_at TEXT);
CREATE TABLE coupons (id INTEGER PRIMARY KEY, code TEXT, title TEXT, discount_type TEXT, discount_value REAL, used_count INTEGER, status TEXT);
CREATE TABLE coupon_usages (id INTEGER PRIMARY KEY, coupon_code TEXT, discount_amount REAL, order_subtotal REAL);
INSERT INTO orders (id, customer_id, total_amount, gst_amount, order_status, fulfillment_status, payment_status, payment_method, channel, shipping_fee, created_at)
VALUES (1, 1, 10000, 500, 'delivered', 'delivered', 'paid', 'upi', 'web', 0, '{$today} 10:00:00');
");

Database::setPdo($pdo, false);
AuditManager::resetInstance();

$invalidZero = OperatingExpenseManager::recordExpense('0', 'rent', 'Zero test', date('Y-m-d'), '', '', str_repeat('a', 32), 7);
$assert(!($invalidZero['success'] ?? false) && ($invalidZero['error'] ?? '') === 'invalid_expense', 'Zero INR entries are rejected');
$invalidExponent = OperatingExpenseManager::recordExpense('1e3', 'rent', 'Exponent test', date('Y-m-d'), '', '', str_repeat('b', 32), 7);
$assert(!($invalidExponent['success'] ?? false), 'Exponent-form amounts are rejected');
$invalidDate = OperatingExpenseManager::recordExpense('1.00', 'rent', 'Bad date', '2026-02-30', '', '', str_repeat('c', 32), 7);
$assert(!($invalidDate['success'] ?? false), 'Impossible calendar dates are rejected');
$invalidCategory = OperatingExpenseManager::getEntries(['category' => 'unexpected']);
$assert(!($invalidCategory['success'] ?? false), 'Unsupported category filters fail explicitly');

$firstKey = str_repeat('1', 32);
$first = OperatingExpenseManager::recordExpense('125.50', 'other', 'Courier adjustment', $today, 'Local Courier', 'INV-100', $firstKey, 7);
$assert(($first['success'] ?? false) && ($first['duplicate'] ?? true) === false, 'A valid expense is appended');
$firstId = (int)($first['id'] ?? 0);
$duplicate = OperatingExpenseManager::recordExpense('125.50', 'other', 'Courier adjustment', $today, 'Local Courier', 'INV-100', $firstKey, 7);
$assert(($duplicate['success'] ?? false) && ($duplicate['duplicate'] ?? false) && (int)$duplicate['id'] === $firstId, 'Identical retries return the original expense without another row');
$conflict = OperatingExpenseManager::recordExpense('126.50', 'other', 'Courier adjustment', $today, 'Local Courier', 'INV-100', $firstKey, 7);
$assert(!($conflict['success'] ?? true) && ($conflict['error'] ?? '') === 'idempotency_conflict', 'Reusing a request key for different details is rejected');

$second = OperatingExpenseManager::recordExpense('50.00', 'rent', 'Store room rent', $today, 'Property owner', 'RENT-DEC', str_repeat('2', 32), 7);
$assert(($second['success'] ?? false) && (int)$second['id'] !== $firstId, 'A second independent expense is appended');
$filtered = OperatingExpenseManager::getEntries(['category' => 'other', 'from_date' => $today, 'to_date' => $today, 'search' => 'Courier'], 10, 0);
$assert(($filtered['success'] ?? false) && (int)$filtered['total'] === 1 && abs((float)$filtered['amount_total'] - 125.5) < 0.001, 'Date, category, and text filters return the matching signed total');

$reverseKey = str_repeat('3', 32);
$reversal = OperatingExpenseManager::reverseExpense($firstId, 'Duplicate vendor charge', $reverseKey, 7);
$assert(($reversal['success'] ?? false) && ($reversal['duplicate'] ?? true) === false, 'A full reversal is appended as a separate ledger entry');
$reversalRow = $pdo->query('SELECT * FROM operating_expense_ledger WHERE id = ' . (int)$reversal['id'])->fetch(PDO::FETCH_ASSOC);
$assert(($reversalRow['entry_type'] ?? '') === 'reversal' && abs((float)($reversalRow['amount_signed'] ?? 0) + 125.5) < 0.001
    && (int)($reversalRow['reverses_entry_id'] ?? 0) === $firstId, 'Reversal stores the negative amount and original entry link');
$originalDeleteBlocked = false;
try {
    $pdo->prepare('DELETE FROM operating_expense_ledger WHERE id = ?')->execute([$firstId]);
} catch (PDOException $error) {
    $originalDeleteBlocked = true;
}
$assert($originalDeleteBlocked && (int)$pdo->query('SELECT COUNT(*) FROM operating_expense_ledger')->fetchColumn() === 3, 'A linked reversal prevents deleting its original ledger row');
$sameReversalRetry = OperatingExpenseManager::reverseExpense($firstId, 'Duplicate vendor charge', $reverseKey, 7);
$assert(($sameReversalRetry['success'] ?? false) && ($sameReversalRetry['duplicate'] ?? false), 'Identical reversal retries are idempotent');
$secondReversal = OperatingExpenseManager::reverseExpense($firstId, 'Duplicate vendor charge', str_repeat('4', 32), 7);
$assert(!($secondReversal['success'] ?? true) && ($secondReversal['error'] ?? '') === 'already_reversed', 'An expense cannot receive a second full reversal');

$summary = OperatingExpenseManager::getReportSummary($today, $today);
$assert(($summary['success'] ?? false) && (int)$summary['count'] === 3 && abs((float)$summary['total'] - 50.0) < 0.001, 'Report totals include signed expense and reversal rows');
$auditCount = (int)$pdo->query("SELECT COUNT(*) FROM audit_logs WHERE entity_type = 'operating_expense'")->fetchColumn();
$assert($auditCount === 3, 'Every original expense and reversal has a persistent audit event');

$pdo->exec("CREATE TRIGGER reject_expense_audit BEFORE INSERT ON audit_logs
    WHEN NEW.entity_type = 'operating_expense'
    BEGIN SELECT RAISE(ABORT, 'audit storage test failure'); END;");
$auditFailure = OperatingExpenseManager::recordExpense('9.99', 'fees', 'Audit rollback probe', $today, '', '', str_repeat('5', 32), 7);
$afterFailedAudit = (int)$pdo->query('SELECT COUNT(*) FROM operating_expense_ledger')->fetchColumn();
$assert(!($auditFailure['success'] ?? true) && $afterFailedAudit === 3, 'A failed required audit insert rolls the expense ledger write back');
$pdo->exec('DROP TRIGGER reject_expense_audit');

$livePnl = ReportManager::getRevenueReport('all');
$assert(($livePnl['data_status'] ?? '') === 'database' && (float)$livePnl['gross_revenue'] === 10000.0
    && abs((float)$livePnl['operating_expenses'] - 50.0) < 0.001
    && (int)$livePnl['operating_expense_count'] === 3
    && $livePnl['gross_profit'] === null && $livePnl['net_profit'] === null && empty($livePnl['pnl_available']),
    'Live reports show actual signed operating expense rows without inventing profit or COGS');

Database::reset();
AuditManager::resetInstance();
echo "\nOperating expense ledger tests: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
