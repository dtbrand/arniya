<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/_b2b_helpers.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('CREATE TABLE wallets (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER UNIQUE, balance NUMERIC, pending_payout NUMERIC, lifetime_earned NUMERIC)');
$pdo->exec('CREATE TABLE wallet_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, wallet_id INTEGER, customer_id INTEGER, transaction_type TEXT, amount NUMERIC, balance_after NUMERIC, reference_note TEXT, status TEXT)');

$seed = static function (int $customerId, float $balance, float $pendingPayout, string $type, float $amount) use ($pdo): int {
    $wallet = $pdo->prepare('INSERT INTO wallets (customer_id,balance,pending_payout,lifetime_earned) VALUES (?,?,?,0)');
    $wallet->execute([$customerId, $balance, $pendingPayout]);
    $walletId = (int)$pdo->lastInsertId();
    $tx = $pdo->prepare("INSERT INTO wallet_transactions (wallet_id,customer_id,transaction_type,amount,balance_after,reference_note,status) VALUES (?,?,?,?,?,'test request','pending')");
    $tx->execute([$walletId, $customerId, $type, $amount, $balance]);
    return (int)$pdo->lastInsertId();
};
$assert = static function (bool $ok, string $label) use (&$failed): void {
    if ($ok) echo "[PASS] {$label}\n";
    else { $failed++; echo "[FAIL] {$label}\n"; }
};
$failed = 0;

$topupId = $seed(1, 1000, 0, 'credit', 5000);
$topup = dt_b2b_settle_wallet_request($pdo, $topupId, 'approve');
$assert(!empty($topup['success']) && (float)$topup['balance'] === 6000.0, 'approved top-up credits wallet balance');
$assert(empty(dt_b2b_settle_wallet_request($pdo, $topupId, 'approve')['success']), 'already settled request cannot be approved twice');

$payoutId = $seed(2, 10000, 2500, 'payout', 2500);
$payout = dt_b2b_settle_wallet_request($pdo, $payoutId, 'approve');
$assert(!empty($payout['success']) && (float)$payout['balance'] === 7500.0 && (float)$payout['pending_payout'] === 0.0, 'approved payout debits balance and releases reservation');

$rejectId = $seed(3, 5000, 1000, 'payout', 1000);
$rejected = dt_b2b_settle_wallet_request($pdo, $rejectId, 'reject');
$assert(!empty($rejected['success']) && (float)$rejected['balance'] === 5000.0 && (float)$rejected['pending_payout'] === 0.0, 'rejected payout releases reservation without debit');

$shortId = $seed(4, 500, 1000, 'payout', 1000);
$short = dt_b2b_settle_wallet_request($pdo, $shortId, 'approve');
$shortState = $pdo->query('SELECT balance,pending_payout FROM wallets WHERE customer_id=4')->fetch(PDO::FETCH_ASSOC);
$assert(empty($short['success']) && (float)$shortState['balance'] === 500.0 && (float)$shortState['pending_payout'] === 1000.0, 'insufficient wallet balance leaves request and ledger unchanged');

$ignoredUpdateId = $seed(5, 100, 20, 'payout', 20);
$pdo->exec("CREATE TRIGGER ignore_wallet_balance_update BEFORE UPDATE ON wallets WHEN OLD.customer_id = 5 BEGIN SELECT RAISE(IGNORE); END");
$ignoredUpdate = dt_b2b_settle_wallet_request($pdo, $ignoredUpdateId, 'approve');
$ignoredState = $pdo->query('SELECT balance,pending_payout FROM wallets WHERE customer_id=5')->fetch(PDO::FETCH_ASSOC);
$ignoredStatus = $pdo->query('SELECT status FROM wallet_transactions WHERE id = ' . $ignoredUpdateId)->fetchColumn();
$assert(empty($ignoredUpdate['success']) && (float)$ignoredState['balance'] === 100.0
    && (float)$ignoredState['pending_payout'] === 20.0 && $ignoredStatus === 'pending',
    'an ignored wallet balance write rolls back and keeps the payout request pending');

echo (6 - $failed) . ' passed / 6 total\n';
exit($failed === 0 ? 0 : 1);
