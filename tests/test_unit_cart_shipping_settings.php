<?php
declare(strict_types=1);

require_once __DIR__ . '/_sqlite_compat.php';
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/CartManager.php';

use DTBrand\CartManager;
use DTBrand\Database;

$checks = 0;
$failed = 0;
$assert = static function (bool $condition, string $message) use (&$checks, &$failed): void {
    $checks++;
    if ($condition) echo "[PASS] {$message}\n";
    else { $failed++; echo "[FAIL] {$message}\n"; }
};

$pdo = dt_test_sqlite_pdo();
$pdo->exec('CREATE TABLE settings (key_name TEXT PRIMARY KEY, value TEXT)');
Database::setPdo($pdo, false);

$defaults = CartManager::getShippingRatesForRole('customer');
$tradeDefaults = CartManager::getShippingRatesForRole('wholesale');
$assert($defaults['standard_rate'] === 150.0 && $defaults['free_shipping_threshold'] === 1999.0, 'Checkout uses the established shipping configuration when no saved overrides exist');
$assert($tradeDefaults['standard_rate'] === 150.0 && $tradeDefaults['is_trade_user'] === true, 'Trade accounts fall back to the standard checkout rate until a trade override is saved');

$insert = $pdo->prepare('INSERT INTO settings (key_name, value) VALUES (?, ?)');
foreach ([
    'free_shipping_threshold' => '3000',
    'flat_shipping_retail' => '99',
    'flat_shipping_trade' => '249'
] as $key => $value) {
    $insert->execute([$key, $value]);
}

$customerRates = CartManager::getShippingRatesForRole('customer');
$wholesaleRates = CartManager::getShippingRatesForRole('wholesale');
$retailerRates = CartManager::getShippingRatesForRole('retailer');
$assert($customerRates['standard_rate'] === 99.0 && $customerRates['free_shipping_threshold'] === 3000.0, 'Saved retail rate and free-shipping threshold reach customer checkout calculations');
$assert($wholesaleRates['standard_rate'] === 249.0 && $retailerRates['standard_rate'] === 249.0, 'Saved trade rate applies to wholesale and retailer checkout roles');

$pdo->exec("UPDATE settings SET value = '0' WHERE key_name IN ('free_shipping_threshold', 'flat_shipping_retail')");
$zeroRates = CartManager::getShippingRatesForRole('customer');
$assert($zeroRates['standard_rate'] === 0.0 && $zeroRates['free_shipping_threshold'] === 0.0, 'An explicit zero is preserved as a valid shipping override');

$pdo->exec("UPDATE settings SET value = '-1' WHERE key_name = 'flat_shipping_trade'");
$invalidTradeRate = CartManager::getShippingRatesForRole('wholesale');
$assert($invalidTradeRate['standard_rate'] === 0.0, 'Invalid negative trade rates fall back to the valid retail rate');

Database::setPdo(null, true);
$mockRates = CartManager::getShippingRatesForRole('customer');
$assert($mockRates['standard_rate'] === 150.0 && $mockRates['free_shipping_threshold'] === 1999.0, 'Mock mode ignores persisted overrides and uses checkout configuration safely');

echo "{$checks} checks, {$failed} failures\n";
exit($failed === 0 ? 0 : 1);
