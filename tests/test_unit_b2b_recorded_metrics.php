<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$paths = [
    'wholesale' => $root . '/wholesale.php',
    'retailer' => $root . '/retailer.php',
    'wholesaleJs' => $root . '/assets/js/wholesale.js',
    'retailerJs' => $root . '/assets/js/retailer.js',
    'resellerJs' => $root . '/assets/js/reseller.js',
];
$sources = [];
foreach ($paths as $name => $path) {
    $sources[$name] = file_get_contents($path);
    if (!is_string($sources[$name])) {
        fwrite(STDERR, "FAIL: Could not read {$name} source\n");
        exit(1);
    }
}
$all = implode("\n", $sources);
$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

foreach (['wholesale', 'retailer'] as $portal) {
    $assert(str_contains($sources[$portal], '$realKpis[\'tier\']'), "{$portal} tier must derive from its account record");
    $assert(str_contains($sources[$portal], "'tier' => " . '$tierName'), "{$portal} dashboard must publish the saved tier value");
    $assert(str_contains($sources[$portal], 'not configured'), "{$portal} dashboard must label an unconfigured sales target");
    $assert(!str_contains($sources[$portal], '$targetQuota = 250000'), "{$portal} must not invent a target quota");
    $assert(!str_contains($sources[$portal], 'Surat Silk Cluster'), "{$portal} report must not show an unverified business address");
}
$assert(!str_contains($all, 'TXN-CREDIT-ALLOCATION'), 'Credit limits must not be exported as wallet transactions');
$assert(str_contains($sources['wholesaleJs'], 'window.b2bWallet') && str_contains($sources['retailerJs'], 'window.b2bWallet'), 'Wallet exports must read the actual wallet ledger');
$assert(str_contains($sources['wholesaleJs'], 'Tier schedule not configured') && str_contains($sources['retailerJs'], 'Tier schedule not configured'), 'Client tier helpers must not invent thresholds or rebates');
$assert(str_contains($sources['wholesaleJs'], 'gst_amount') && str_contains($sources['retailerJs'], 'gst_amount'), 'GST analytics must read recorded order fields');
foreach (['FY 2026-27 (Q1 & Q2)', 'GSTR matched', '100% Claimable', '1.8 Days', '5% Margin Rebate', '15% Margin Rebate'] as $claim) {
    $assert(!str_contains($all, $claim), "Unverified dashboard claim remains: {$claim}");
}

fwrite(STDOUT, "PASS: {$checks} B2B recorded-metrics checks\n");
