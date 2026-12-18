<?php
declare(strict_types=1);

require_once __DIR__ . '/../api/_b2b_helpers.php';

$pdo = new PDO('sqlite::memory:');
$cases = [
    'reject non-finite amounts' => dt_b2b_submit_wallet_request($pdo, 1, 'topup', INF),
    'reject amounts beyond DECIMAL(10,2)' => dt_b2b_submit_wallet_request($pdo, 1, 'topup', 100000000.00),
    'reject oversized ledger notes' => dt_b2b_submit_wallet_request($pdo, 1, 'withdraw', 1.00, str_repeat('x', 256)),
    'enforce minimum top-up' => dt_b2b_submit_wallet_request($pdo, 1, 'topup', 4999.99),
];

$failed = 0;
foreach ($cases as $name => $result) {
    if (empty($result['success'])) {
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}\n";
    }
}

echo count($cases) - $failed . ' passed / ' . count($cases) . " total\n";
exit($failed === 0 ? 0 : 1);
