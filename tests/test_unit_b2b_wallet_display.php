<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$paths = [
    'wholesale' => $root . '/wholesale.php',
    'retailer' => $root . '/retailer.php',
    'wholesaleJs' => $root . '/assets/js/wholesale.js',
    'retailerJs' => $root . '/assets/js/retailer.js',
];
$sources = [];
foreach ($paths as $name => $path) {
    $sources[$name] = file_get_contents($path);
    if (!is_string($sources[$name])) {
        fwrite(STDERR, "FAIL: Could not read {$name} source\n");
        exit(1);
    }
}
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

foreach (['wholesale', 'retailer'] as $portal) {
    $assert(str_contains($sources[$portal], "'balance'] ?? 0.0"), "{$portal} wallet balance must come from the wallet record");
    $assert(str_contains($sources[$portal], "'available_balance' => " . '$availableBalance'), "{$portal} must expose available credit separately");
    $assert(str_contains($sources[$portal], "'transactions'"), "{$portal} must load the wallet transaction ledger");
    $assert(str_contains($sources[$portal], 'Cash Wallet Balance'), "{$portal} must label cash balance clearly");
    $assert(str_contains($sources[$portal], 'Available Credit'), "{$portal} must display credit separately from cash");
    $assert(str_contains($sources[$portal], 'walletLedgerRows'), "{$portal} must render a wallet ledger container");
    $assert(!str_contains($sources[$portal], 'Silk Coins') && !str_contains($sources[$portal], '50 Coins = ₹1'), "{$portal} must not promise an unconfigured rewards conversion");
    $assert(!str_contains($sources[$portal], 'Order Deduction'), "{$portal} must not present order history as wallet deductions");
}
foreach (['wholesaleJs', 'retailerJs'] as $portalJs) {
    $assert(str_contains($sources[$portalJs], 'wallet.transactions'), "{$portalJs} must render actual ledger transactions");
    $assert(str_contains($sources[$portalJs], 'textContent'), "{$portalJs} must render ledger data as text");
    $assert(str_contains($sources[$portalJs], 'balance_after'), "{$portalJs} ledger rows must show the recorded post-transaction balance");
    $assert(!str_contains($sources[$portalJs], 'walletTotalCoins'), "{$portalJs} must not calculate loyalty points in client code");
}
$assert(!str_contains($sources['wholesale'], 'floor($lifetimeSpend / 100)'), 'Wholesale rewards cannot be derived from order spend');
$assert(!str_contains($sources['retailer'], 'floor($lifetimeSpend / 100)'), 'Retail rewards cannot be derived from order spend');

fwrite(STDOUT, "PASS: {$checks} B2B wallet display checks\n");
