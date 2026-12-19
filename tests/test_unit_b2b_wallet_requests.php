<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/_b2b_helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE wallets (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER UNIQUE, balance NUMERIC, pending_payout NUMERIC, lifetime_earned NUMERIC)');
$pdo->exec('CREATE TABLE wallet_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, wallet_id INTEGER, customer_id INTEGER, order_id INTEGER, transaction_type TEXT, amount NUMERIC, balance_after NUMERIC, reference_note TEXT, status TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP)');
$failed = 0;
$auditWriter = static fn(array $event): bool => true;
$assert = static function (bool $ok, string $label) use (&$failed): void {
    if ($ok) echo "[PASS] {$label}\n";
    else { $failed++; echo "[FAIL] {$label}\n"; }
};

$topup = dt_b2b_submit_wallet_request($pdo, 10, 'topup', 5000.25, 'UPI top-up');
$assert(!empty($topup['success']) && !empty($topup['wallet']['available']) && (float)$topup['wallet']['balance'] === 0.0, 'top-up request records as pending without crediting balance');
$topupTx = (int)$pdo->query("SELECT id FROM wallet_transactions WHERE customer_id=10 AND transaction_type='credit'")->fetchColumn();
$approved = dt_b2b_settle_wallet_request($pdo, $topupTx, 'approve', $auditWriter);
$assert(!empty($approved['success']) && (float)$approved['balance'] === 5000.25, 'approved top-up moves the pending amount into wallet balance');

$withdrawal = dt_b2b_submit_wallet_request($pdo, 10, 'withdraw', 4000.00, 'Payout request');
$assert(!empty($withdrawal['success']) && (float)$withdrawal['wallet']['pending_payout'] === 4000.0, 'withdrawal reserves funds as pending payout');
$excess = dt_b2b_submit_wallet_request($pdo, 10, 'withdraw', 1001.00, 'Exceeds available');
$assert(empty($excess['success']), 'withdrawal cannot exceed unreserved wallet balance');
$withdrawalTx = (int)$pdo->query("SELECT id FROM wallet_transactions WHERE customer_id=10 AND transaction_type='payout' ORDER BY id DESC LIMIT 1")->fetchColumn();
$rejected = dt_b2b_settle_wallet_request($pdo, $withdrawalTx, 'reject', $auditWriter);
$assert(!empty($rejected['success']) && (float)$rejected['balance'] === 5000.25 && (float)$rejected['pending_payout'] === 0.0, 'rejected withdrawal releases funds without debiting wallet');

$pdo->exec("INSERT INTO wallets (customer_id,balance,pending_payout,lifetime_earned) VALUES (20,1000,0,0)");
$pdo->exec("CREATE TRIGGER ignore_wallet_reservation BEFORE UPDATE ON wallets WHEN OLD.customer_id = 20 BEGIN SELECT RAISE(IGNORE); END");
$ignoredReservation = dt_b2b_submit_wallet_request($pdo, 20, 'withdraw', 600.00, 'Ignored reservation test');
$ignoredWallet = $pdo->query('SELECT balance,pending_payout FROM wallets WHERE customer_id=20')->fetch(PDO::FETCH_ASSOC);
$ignoredLedgerCount = (int)$pdo->query("SELECT COUNT(*) FROM wallet_transactions WHERE customer_id=20 AND transaction_type='payout'")->fetchColumn();
$assert(empty($ignoredReservation['success']) && (float)$ignoredWallet['balance'] === 1000.0
    && (float)$ignoredWallet['pending_payout'] === 0.0 && $ignoredLedgerCount === 0,
    'an ignored payout reservation rolls back and does not create a pending ledger request');

echo (6 - $failed) . ' passed / 6 total\n';
exit($failed === 0 ? 0 : 1);
