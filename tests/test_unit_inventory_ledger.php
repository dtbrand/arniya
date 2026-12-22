<?php
/**
 * test_unit_inventory_ledger.php — Unit tests for InventoryManager and ProductCatalog stock adjustments
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/InventoryManager.php';
require_once __DIR__ . '/../admin/inventory/components/catalog-read.php';

use DTBrand\Database;
use DTBrand\ProductCatalog;
use DTBrand\InventoryManager;

$passed = 0;
$failed = 0;

function assert_test($condition, $name) {
    global $passed, $failed;
    if ($condition) {
        echo "  [PASS] {$name}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$name}\n";
        $failed++;
    }
}

echo "=== DT BRAND'S INVENTORY & LEDGER AUDIT TEST SUITE ===\n\n";

// Test 1: Summary Metrics Structure
$metrics = InventoryManager::getSummaryMetrics();
assert_test(is_array($metrics), "Summary metrics is an array");
assert_test(isset($metrics['total_skus']) && is_int($metrics['total_skus']), "Metrics has total_skus int");
assert_test(isset($metrics['total_stock_units']) && is_int($metrics['total_stock_units']), "Metrics has total_stock_units int");
assert_test(isset($metrics['total_valuation']) && is_numeric($metrics['total_valuation']), "Metrics has total_valuation numeric");
assert_test(isset($metrics['valuation_formatted']) && str_starts_with($metrics['valuation_formatted'], '₹'), "Metrics has valuation_formatted with Indian Rupee symbol");
assert_test(isset($metrics['low_stock_count']), "Metrics has low_stock_count");
assert_test(isset($metrics['out_of_stock_count']), "Metrics has out_of_stock_count");

// Test 2: Inventory Ledger Methods
$ledger = InventoryManager::getLedger();
assert_test(is_array($ledger), "getLedger() returns an array");

$count = InventoryManager::getLedgerCount();
assert_test(is_int($count) && $count >= 0, "getLedgerCount() returns non-negative integer");

// Test 3: ProductCatalog::adjustStock input validation
$invalidZero = ProductCatalog::adjustStock(0, 10);
assert_test($invalidZero['success'] === false, "adjustStock(0, 10) rejected with success=false");

$invalidNegative = ProductCatalog::adjustStock(-5, 10);
assert_test($invalidNegative['success'] === false, "adjustStock(-5, 10) rejected with success=false");
$stableVariantSku = ProductCatalog::buildVariantSku(7, 'DT-SILK-EXTENDED-PRODUCT-CODE', 2, 'Ruby', 3, 'Free Size');
$replayedVariantSku = ProductCatalog::buildVariantSku(7, 'DT-SILK-EXTENDED-PRODUCT-CODE', 2, 'Ruby', 3, 'Free Size');
$differentVariantSku = ProductCatalog::buildVariantSku(7, 'DT-SILK-EXTENDED-PRODUCT-CODE', 2, 'Ruby', 4, 'Free Size');
assert_test($stableVariantSku !== '' && $stableVariantSku === $replayedVariantSku
    && $stableVariantSku !== $differentVariantSku && strlen($stableVariantSku) <= 50,
    "Generated variant SKUs remain stable across retries and distinct across option combinations");

// Test 4: Verify in-memory SQLite schema for inventory_ledger
$sqlite = new \PDO('sqlite::memory:');
$sqlite->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

$sqlite->exec("
    CREATE TABLE products (
        id INTEGER PRIMARY KEY,
        stock_qty INTEGER DEFAULT 50,
        title TEXT,
        sku TEXT,
        category TEXT,
        wholesale_price REAL DEFAULT 1500
    );
    CREATE TABLE product_variants (
        id INTEGER PRIMARY KEY,
        product_id INTEGER NOT NULL,
        sku TEXT NOT NULL,
        color_name TEXT,
        size_name TEXT,
        stock_qty INTEGER NOT NULL DEFAULT 0,
        status TEXT DEFAULT 'active'
    );
    CREATE TABLE inventory_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        product_id INTEGER NOT NULL,
        variant_id INTEGER NULL,
        sku TEXT,
        movement_type TEXT NOT NULL,
        previous_qty INTEGER NOT NULL,
        adjustment_qty INTEGER NOT NULL,
        receipt_unit_cost DECIMAL(12,2) NULL,
        receipt_supplier TEXT NULL,
        new_qty INTEGER NOT NULL,
        reason TEXT,
        reference_id TEXT,
        operator TEXT,
        created_at TEXT
    );
    INSERT INTO products (id, stock_qty, title, sku, category, wholesale_price)
    VALUES (1, 100, 'Kanjivaram Silk Saree', 'DT-KJ-01', 'Silk Sarees', 2500);
    INSERT INTO products (id, stock_qty, title, sku, category, wholesale_price)
    VALUES (2, 12, 'Mysore Silk Saree', 'DT-MS-02', 'Silk Sarees', 2100);
    INSERT INTO product_variants (id, product_id, sku, color_name, size_name, stock_qty)
    VALUES (1, 1, 'DT-KJ-01-RED-M', 'Red', 'M', 20), (2, 1, 'DT-KJ-01-BLUE-M', 'Blue', 'M', 10);
");

// Verify SQLite MAX expression prevents negative stock
$isSqlite = ($sqlite->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite');
assert_test($isSqlite === true, "SQLite driver correctly identified");

$safeStockExpr = $isSqlite ? "MAX(0, COALESCE(stock_qty, 0) + ?)" : "GREATEST(0, COALESCE(stock_qty, 0) + ?)";
$stmt = $sqlite->prepare("UPDATE products SET stock_qty = {$safeStockExpr} WHERE id = ?");
$stmt->execute([-150, 1]); // Deduct 150 from 100 -> should be 0, never negative!

$check = $sqlite->query("SELECT stock_qty FROM products WHERE id = 1")->fetchColumn();
assert_test((int)$check === 0, "SQLite MAX(0, stock_qty - delta) safely clamps negative stock to 0");

// Increment stock by +75
$stmt->execute([75, 1]);
$check2 = $sqlite->query("SELECT stock_qty FROM products WHERE id = 1")->fetchColumn();
assert_test((int)$check2 === 75, "Stock correctly incremented to 75 units");

// Exercise the real adjustment path, including stock/ledger atomicity.
Database::setPdo($sqlite, false);
$ledgerAvailable = InventoryManager::isLedgerAvailable();
assert_test($ledgerAvailable, "Ledger availability check confirms a readable ledger schema");
$legacySqlite = new \PDO('sqlite::memory:');
$legacySqlite->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$legacySqlite->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER NOT NULL, title TEXT, sku TEXT);
    CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL, stock_qty INTEGER NOT NULL, sku TEXT);
    CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT);
    INSERT INTO products VALUES (1, 10, 'Legacy item', 'LEGACY-1');");
Database::setPdo($legacySqlite, false);
$legacyReceipt = ProductCatalog::adjustStock(1, 2, 'Legacy schema cost guard', 'Unit Test', null, 'LEGACY-COST-1', 'inward', '25.00');
assert_test(!($legacyReceipt['success'] ?? true)
    && ($legacyReceipt['error'] ?? '') === 'receipt_cost_schema_unavailable'
    && (int)$legacySqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn() === 10
    && (int)$legacySqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn() === 0,
    "Receipt-cost entry fails closed on an unmigrated database without changing stock or ledger history");
$legacySupplier = ProductCatalog::adjustStock(1, 2, 'Legacy schema supplier guard', 'Unit Test', null, 'LEGACY-SUPPLIER-1', 'inward', null, null, 'Test Mill');
assert_test(!($legacySupplier['success'] ?? true)
    && ($legacySupplier['error'] ?? '') === 'receipt_supplier_schema_unavailable'
    && (int)$legacySqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn() === 10
    && (int)$legacySqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn() === 0,
    "Receipt-supplier entry fails closed on an unmigrated database without changing stock or ledger history");
Database::setPdo($sqlite, false);
$adjustResult = ProductCatalog::adjustStock(1, 5, 'Test inward receipt', 'Unit Test', null, 'TEST-1', 'inward', '2500.5', null, 'Test Mill');
$savedStock = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$savedLedger = $sqlite->query('SELECT previous_qty, adjustment_qty, receipt_unit_cost, receipt_supplier, new_qty FROM inventory_ledger ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
assert_test(($adjustResult['success'] ?? false) && $savedStock === 80, "Stock adjustment commits the changed quantity");
assert_test($savedLedger && (int)$savedLedger['previous_qty'] === 75 && (int)$savedLedger['adjustment_qty'] === 5 && (string)$savedLedger['receipt_unit_cost'] === '2500.5' && ($savedLedger['receipt_supplier'] ?? '') === 'Test Mill' && (int)$savedLedger['new_qty'] === 80, "Stock adjustment commits unit cost and supplier with the matching inward receipt entry");
InventoryManager::getLedger();
InventoryManager::getLedgerCount();
assert_test(InventoryManager::getLastLedgerDataStatus() === 'available' && InventoryManager::getLastLedgerCountStatus() === 'available', "Ledger readers expose successful populated reads separately from empty and failed queries");
$supplierSearchRows = InventoryManager::getLedger(['search' => 'Test Mill']);
$supplierSearchCount = InventoryManager::getLedgerCount(['search' => 'Test Mill']);
assert_test(count($supplierSearchRows) === 1
    && ($supplierSearchRows[0]['receipt_supplier'] ?? '') === 'Test Mill'
    && $supplierSearchCount === 1,
    "Inventory ledger search and pagination count include structured receipt suppliers");

$legacySearchDb = new \PDO('sqlite::memory:');
$legacySearchDb->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$legacySearchDb->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER, title TEXT, sku TEXT, category TEXT, wholesale_price REAL);
    CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY, product_id INTEGER, variant_id INTEGER, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT);
    INSERT INTO products VALUES (1, 1, 'Legacy item', 'LEGACY-SEARCH-1', 'Test', 10);
    INSERT INTO inventory_ledger VALUES (1, 1, NULL, 'LEGACY-SEARCH-1', 'inward', 0, 1, 1, 'Supplier: Legacy Mill', NULL, 'Test', '2026-12-22 00:00:00');");
Database::setPdo($legacySearchDb, false);
$legacySearchRows = InventoryManager::getLedger(['search' => 'Legacy Mill']);
$legacySearchCount = InventoryManager::getLedgerCount(['search' => 'Legacy Mill']);
assert_test(count($legacySearchRows) === 1 && $legacySearchCount === 1,
    "Supplier-aware ledger search still reads legacy schemas without the supplier column");
Database::setPdo($sqlite, false);

$wrongInwardDirection = ProductCatalog::adjustStock(1, -3, 'Invalid inward test', 'Unit Test', null, '', 'inward');
$wrongOutwardDirection = ProductCatalog::adjustStock(1, 3, 'Invalid outward test', 'Unit Test', null, '', 'outward');
$invalidReceiptCostPrecision = ProductCatalog::adjustStock(1, 1, 'Invalid cost test', 'Unit Test', null, '', 'inward', '1.999');
$costOnAdjustment = ProductCatalog::adjustStock(1, 1, 'Adjustment cost test', 'Unit Test', null, '', 'adjustment', '12.00');
$supplierOnOutward = ProductCatalog::adjustStock(1, -1, 'Supplier on dispatch test', 'Unit Test', null, '', 'outward', null, null, 'Test Mill');
$oversizedSupplier = ProductCatalog::adjustStock(1, 1, 'Oversized supplier test', 'Unit Test', null, '', 'inward', null, null, str_repeat('S', 121));
$afterWrongDirectionsStock = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$afterWrongDirectionsLedgerCount = (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn();
assert_test(!($wrongInwardDirection['success'] ?? true) && !($wrongOutwardDirection['success'] ?? true)
    && $afterWrongDirectionsStock === 80 && $afterWrongDirectionsLedgerCount === 1,
    "Stock movement direction must agree with its signed quantity before stock or ledger writes");
assert_test(!($invalidReceiptCostPrecision['success'] ?? true) && !($costOnAdjustment['success'] ?? true)
    && (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn() === 80
    && (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn() === 1,
    "Receipt unit cost rejects unsupported precision and non-inward movements without changing stock");
assert_test(!($supplierOnOutward['success'] ?? true) && !($oversizedSupplier['success'] ?? true)
    && (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn() === 80
    && (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn() === 1,
    "Receipt supplier rejects non-inward movements and values over 120 characters without changing stock");

$zeroResult = ProductCatalog::adjustStock(1, 0, 'No-op');
$overdrawResult = ProductCatalog::adjustStock(1, -100, 'Overdraw test');
$afterRejectedStock = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$afterRejectedLedgerCount = (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn();
assert_test(!($zeroResult['success'] ?? true) && !($overdrawResult['success'] ?? true) && $afterRejectedStock === 80 && $afterRejectedLedgerCount === 1, "Zero and overdraw adjustments are rejected without stock or ledger changes");

$sqlite->beginTransaction();
$nestedAdjustment = ProductCatalog::adjustStock(1, -5, 'Nested transaction test');
$sqlite->rollBack();
$afterOuterRollback = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$afterOuterLedgerCount = (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn();
assert_test(($nestedAdjustment['success'] ?? false) && $afterOuterRollback === 80 && $afterOuterLedgerCount === 1, "Stock adjustment savepoint rolls back with its caller transaction");

$variantReceipt = ProductCatalog::adjustStock(1, 5, 'Variant receipt test', 'Unit Test', 1, 'VARIANT-TEST', 'inward');
$variantParentStock = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$variantStock = (int)$sqlite->query('SELECT stock_qty FROM product_variants WHERE id = 1')->fetchColumn();
$variantLedger = $sqlite->query('SELECT variant_id, sku, previous_qty, adjustment_qty, new_qty FROM inventory_ledger ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
assert_test(($variantReceipt['success'] ?? false) && $variantParentStock === 85 && $variantStock === 25
    && (int)($variantReceipt['product_stock'] ?? 0) === 85 && (int)($variantReceipt['variant_stock'] ?? 0) === 25,
    "Variant stock receipt updates both the sellable variant and product aggregate");
assert_test($variantLedger && (int)$variantLedger['variant_id'] === 1 && $variantLedger['sku'] === 'DT-KJ-01-RED-M'
    && (int)$variantLedger['previous_qty'] === 20 && (int)$variantLedger['adjustment_qty'] === 5 && (int)$variantLedger['new_qty'] === 25,
    "Variant adjustment ledger identifies the variant SKU and records variant quantities");
$productLevelOverdraw = ProductCatalog::adjustStock(1, -51, 'Unassigned stock reconciliation', 'Unit Test', null, 'PRODUCT-OVERDRAW', 'adjustment');
$afterProductLevelOverdraw = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$afterProductLevelOverdrawLedger = (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn();
assert_test(!($productLevelOverdraw['success'] ?? true) && $afterProductLevelOverdraw === 85
    && $afterProductLevelOverdrawLedger === 2
    && str_contains($productLevelOverdraw['message'] ?? '', 'assigned to variants'),
    "Product-level stock cannot fall below the combined quantity already assigned to variants");
$unassignedReceipt = ProductCatalog::adjustStock(1, -50, 'Unassigned stock reconciliation', 'Unit Test', null, 'PRODUCT-RECONCILE', 'adjustment');
$afterUnassignedReceipt = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$unassignedLedger = $sqlite->query('SELECT variant_id, previous_qty, adjustment_qty, new_qty FROM inventory_ledger ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
assert_test(($unassignedReceipt['success'] ?? false) && $afterUnassignedReceipt === 35
    && $unassignedLedger && $unassignedLedger['variant_id'] === null
    && (int)$unassignedLedger['previous_qty'] === 85
    && (int)$unassignedLedger['adjustment_qty'] === -50
    && (int)$unassignedLedger['new_qty'] === 35,
    "A valid unassigned-stock correction preserves variant quantities and records its product-level ledger movement");
$variantOverdraw = ProductCatalog::adjustStock(1, -26, 'Variant overdraw test', 'Unit Test', 1, '', 'outward');
$afterVariantOverdrawProduct = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$afterVariantOverdrawVariant = (int)$sqlite->query('SELECT stock_qty FROM product_variants WHERE id = 1')->fetchColumn();
$afterVariantOverdrawLedger = (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn();
assert_test(!($variantOverdraw['success'] ?? true) && $afterVariantOverdrawProduct === 35
    && $afterVariantOverdrawVariant === 25 && $afterVariantOverdrawLedger === 3,
    "Variant overdraw is rejected atomically without changing either stock balance or the ledger");
$wrongProductVariant = ProductCatalog::adjustStock(2, 1, 'Wrong product variant test', 'Unit Test', 1, '', 'inward');
$afterWrongProductStock = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 2')->fetchColumn();
$afterWrongProductLedger = (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn();
assert_test(!($wrongProductVariant['success'] ?? true) && $afterWrongProductStock === 12 && $afterWrongProductLedger === 3,
    "Variant IDs are ownership-checked against the requested product before stock writes");

$inferredWrongInward = ProductCatalog::adjustStock(1, -2, 'Inward receipt correction', 'Unit Test');
$inferredWrongOutward = ProductCatalog::adjustStock(1, 2, 'Outward dispatch correction', 'Unit Test');
$afterInferredDirectionStock = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
$afterInferredDirectionLedger = (int)$sqlite->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn();
assert_test(!($inferredWrongInward['success'] ?? true) && !($inferredWrongOutward['success'] ?? true)
    && $afterInferredDirectionStock === 35 && $afterInferredDirectionLedger === 3,
    "Reason-inferred inward/outward movements reject contradictory signed quantities before stock or ledger writes");

$physicalCountAdjustment = ProductCatalog::adjustStock(1, 2, 'Physical count reconciliation', 'Unit Test', null, 'PHYSICAL-COUNT-1');
$physicalCountLedger = $sqlite->query('SELECT movement_type, previous_qty, adjustment_qty, new_qty FROM inventory_ledger ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
assert_test(($physicalCountAdjustment['success'] ?? false) && (int)($physicalCountAdjustment['product_stock'] ?? 0) === 37
    && $physicalCountLedger && $physicalCountLedger['movement_type'] === 'adjustment'
    && (int)$physicalCountLedger['previous_qty'] === 35 && (int)$physicalCountLedger['adjustment_qty'] === 2
    && (int)$physicalCountLedger['new_qty'] === 37,
    "Valid physical-count reconciliation remains an adjustment when the stock delta is positive");

$sqlite->exec('DROP TABLE inventory_ledger');
$ledgerUnavailable = InventoryManager::isLedgerAvailable();
assert_test(!$ledgerUnavailable, "Ledger availability check detects a missing ledger table");
InventoryManager::getLedger();
InventoryManager::getLedgerCount();
assert_test(InventoryManager::getLastLedgerDataStatus() === 'query_error' && InventoryManager::getLastLedgerCountStatus() === 'query_error', "Ledger readers preserve query errors instead of presenting zero rows as a valid empty result");
$ledgerFailure = ProductCatalog::adjustStock(1, 4, 'Missing ledger test');
$afterLedgerFailureStock = (int)$sqlite->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn();
assert_test(!($ledgerFailure['success'] ?? true) && $afterLedgerFailureStock === 37, "Ledger write failure rolls back the stock update and reports failure");
Database::reset();

$variantAdjustment = ProductCatalog::adjustStock(1, 1, 'Variant test', 'Unit Test', 99);
assert_test(!($variantAdjustment['success'] ?? true) && str_contains($variantAdjustment['message'] ?? '', 'database'), "Variant adjustment fails closed when persistent storage is unavailable");

$inventoryFormFiles = ['stock-in.php', 'stock-out.php', 'adjustment.php'];
$inventoryFormsHonorApi = true;
foreach ($inventoryFormFiles as $inventoryFormFile) {
    $inventoryForm = file_get_contents(__DIR__ . '/../admin/inventory/' . $inventoryFormFile);
    $inventoryFormsHonorApi = $inventoryFormsHonorApi
        && str_contains($inventoryForm, '!res.ok || !data || !data.success')
        && str_contains($inventoryForm, 'No success was confirmed');
}
assert_test($inventoryFormsHonorApi, "Inventory forms display API failures and do not redirect as if stock was saved");
$lowStockPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/low-stock.php');
$stockInPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/stock-in.php');
$stockOutPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/stock-out.php');
$adjustmentPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/adjustment.php');
$inventoryOverview = (string)file_get_contents(__DIR__ . '/../admin/inventory/index.php');
$inventoryManager = (string)file_get_contents(__DIR__ . '/../src/InventoryManager.php');
$inventoryExport = (string)file_get_contents(__DIR__ . '/../admin/inventory/export.php');
$inventoryIndexPage = $inventoryOverview;
$inventoryExportPage = $inventoryExport;
$productApi = (string)file_get_contents(__DIR__ . '/../api/products.php');
$variantsApi = (string)file_get_contents(__DIR__ . '/../api/variants.php');
assert_test(
    str_contains($variantsApi, "'idempotency_key_required'")
        && str_contains($variantsApi, '$variantStockMovementKey(')
        && str_contains($variantsApi, 'ProductCatalog::buildVariantSku(')
        && !str_contains($variantsApi, 'uniqid()')
        && str_contains($variantsApi, '($id > 0 ? null : 10)'),
    "Variant stock API requires retry keys, uses scoped ledger keys, stable SKUs, and preserves omitted stock fields"
);
assert_test(
    !str_contains($lowStockPage, 'reorderSingleSku')
        && !str_contains($lowStockPage, 'reorderAllCritical')
        && !str_contains($lowStockPage, '/api/products.php')
        && !str_contains($lowStockPage, 'array_slice(')
        && str_contains($lowStockPage, 'Record Received Stock')
        && str_contains($lowStockPage, 'Inventory data is unavailable'),
    "Low-stock watchlist does not fabricate alerts or mutate stock before goods are received"
);
assert_test(
    str_contains($stockInPage, 'FILTER_VALIDATE_INT')
        && str_contains($stockInPage, '$requestedProductId')
        && str_contains($stockInPage, "'selected'")
        && str_contains($stockInPage, "params.append('receipt_supplier', supplier)"),
    "Low-stock receipt link preselects a validated product and sends supplier identity on stock-in"
);
assert_test(str_contains($productApi, "\$data['receipt_supplier']")
    && str_contains($productApi, 'receipt_supplier_schema_unavailable')
    && str_contains($stockInPage, 'id="inwardMillInput" class="adm-form-input" maxlength="120"')
    && str_contains($inventoryExport, "\$r['receipt_supplier'] ?? ''")
    && str_contains(file_get_contents(__DIR__ . '/../admin/inventory/ledger.php'), "\$rec['receipt_supplier'] ?? ''"),
    "Receipt supplier is validated by the API and visible in inventory ledger and export");
assert_test(
    !str_contains($inventoryOverview, 'onchange="window.showToast(\'Filter applied!\')"')
        && !str_contains($inventoryOverview, 'Surat Central Hub</td>')
        && str_contains($inventoryOverview, 'Warehouse-level balances are not tracked')
        && str_contains($inventoryOverview, 'Database unavailable')
        && str_contains($inventoryOverview, 'newQty <= 25'),
    "Inventory overview does not claim unsupported warehouse filters and uses the shared low-stock threshold"
);
assert_test(
    str_contains($inventoryManager, '$stockLevel <= 25')
        && str_contains($inventoryExport, '$qty <= 25')
        && !str_contains($inventoryExport, '$qty <= 15'),
    "Inventory metrics and stock export use the 25-unit watchlist threshold"
);
assert_test(
    str_contains($productApi, 'FILTER_VALIDATE_INT')
        && str_contains($productApi, 'non-zero whole number')
        && str_contains($productApi, 'Stock movement type must be text.')
        && str_contains($productApi, "['inward', 'outward', 'adjustment']")
        && str_contains($productApi, 'Movement type does not match the quantity direction')
        && !str_contains($productApi, '$data[\'operator\']'),
    "Stock adjustment API validates quantity direction and movement type and uses the authenticated operator"
);
assert_test(
    str_contains($inventoryOverview, '!res.ok')
        && str_contains($inventoryOverview, "params.append('movement_type', 'adjustment')")
        && str_contains($inventoryOverview, 'Stock adjustment was not saved.')
        && str_contains($inventoryOverview, 'No change was confirmed.'),
    "Inventory quick adjustments only update the UI after API success and surface failures"
);
assert_test(
    str_contains($inventoryOverview, 'Low Variant Stock')
        && str_contains($inventoryOverview, 'Adjust Variant Stock')
        && str_contains($stockInPage, 'data-variants')
        && str_contains($stockInPage, 'variant_id')
        && str_contains($stockOutPage, 'variant_id')
        && str_contains($adjustmentPage, 'variant-stock-picker.js')
        && str_contains($lowStockPage, '&variant_id='),
    "Admin inventory controls expose variant stock, preserve low-stock selection, and avoid product-only quick edits"
);
$catalogReader = (string)file_get_contents(__DIR__ . '/../admin/inventory/components/catalog-read.php');
assert_test(
    str_contains($catalogReader, "SELECT COUNT(*) FROM products")
        && str_contains($catalogReader, 'The product list was incomplete.')
        && str_contains($catalogReader, 'The variant list was incomplete.')
        && str_contains($inventoryOverview, 'dt_inventory_read_catalog()')
        && str_contains($lowStockPage, 'dt_inventory_read_catalog()')
        && str_contains($stockInPage, 'dt_inventory_read_catalog()')
        && str_contains($stockOutPage, 'dt_inventory_read_catalog()')
        && str_contains($adjustmentPage, 'dt_inventory_read_catalog()')
        && str_contains($inventoryExportPage, 'dt_inventory_read_catalog()')
        && str_contains($inventoryExportPage, 'complete product and variant lists can be read')
        && str_contains($stockInPage, '<?= $inventoryWritable ? \'\' : \'disabled\' ?>')
        && str_contains($stockOutPage, '<?= $inventoryWritable ? \'\' : \'disabled\' ?>')
        && str_contains($adjustmentPage, '<?= $inventoryWritable ? \'\' : \'disabled\' ?>'),
    "Inventory pages validate complete product and variant reads and disable stock forms when live data is unavailable"
);
assert_test(
    str_contains(file_get_contents(__DIR__ . '/../admin/inventory/assets/variant-stock-picker.js'), 'assignedVariantStock')
        && str_contains(file_get_contents(__DIR__ . '/../admin/inventory/assets/variant-stock-picker.js'), 'Product-level / unassigned stock (current:')
        && str_contains($stockInPage, 'data-product-stock=')
        && str_contains($stockOutPage, 'data-product-stock=')
        && str_contains($adjustmentPage, 'data-product-stock='),
    "Inventory forms display the derived unassigned balance alongside variant balances"
);
assert_test(
    str_contains($inventoryExportPage, 'Variant Stock Units')
        && str_contains($inventoryExportPage, 'Variant SKU')
        && str_contains($inventoryExportPage, '$firstRow ? $qty :'),
    "Inventory CSV exports variant balances without repeating aggregate totals"
);
assert_test(
    !str_contains($stockInPage, 'value="50"')
        && !str_contains($stockInPage, 'Jai Hanuman Tex Mills')
        && !str_contains($stockInPage, 'Bhiwandi Western Hub'),
    "Stock receipt form does not prefill fictional quantities, suppliers, or warehouse balances"
);
$receiptCostMigration = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_20_000003_add_receipt_unit_cost_to_inventory_ledger.sql');
$inventoryIdempotencyMigration = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_22_000001_add_inventory_ledger_idempotency.sql');
$schemaSql = (string)file_get_contents(__DIR__ . '/../database/schema.sql');
$ledgerPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/ledger.php');
assert_test(
    str_contains($stockInPage, 'id="inwardUnitCost"')
        && str_contains($stockInPage, "params.append('receipt_unit_cost', unitCost)")
        && str_contains($stockInPage, 'id="inwardReferenceInput"')
        && str_contains($stockInPage, 'maxlength="100" placeholder="Supplier invoice or receipt number"')
        && str_contains($productApi, "'reference_id' => 100, 'ref' => 100")
        && str_contains($productApi, 'Stock reference must be text of 100 characters or fewer.')
        && str_contains($ledgerPage, 'Receipt Unit Cost')
        && str_contains($inventoryExport, 'Receipt Unit Cost (INR)')
        && str_contains($receiptCostMigration, 'information_schema.COLUMNS')
        && str_contains($receiptCostMigration, 'DECIMAL(12,2) NULL DEFAULT NULL')
        && str_contains($schemaSql, '`receipt_unit_cost` DECIMAL(12,2) NULL DEFAULT NULL'),
    "Receipt costs and invoice references flow through stock entry, append-only ledger, CSV export, and rerunnable schema migration"
);
assert_test(
    str_contains($stockInPage, 'id="inwardIdempotencyKey"')
        && str_contains($stockInPage, "params.append('idempotency_key', idempotencyKey)")
        && str_contains($stockInPage, "sessionStorage.getItem(storageKey)")
        && str_contains($stockInPage, 'if (!inwardIdempotencyStorageReady)')
        && str_contains($stockInPage, "sessionStorage.removeItem('dt:inventory:inward:idempotency:v1')")
        && str_contains($productApi, 'idempotency_key_required')
        && str_contains($productApi, '$idempotencyKey, $receiptSupplier);')
        && str_contains($inventoryIdempotencyMigration, 'information_schema.COLUMNS')
        && str_contains($inventoryIdempotencyMigration, 'request_fingerprint')
        && str_contains($inventoryIdempotencyMigration, 'uq_inv_ledger_idempotency')
        && str_contains($schemaSql, '`request_fingerprint` CHAR(64) NULL DEFAULT NULL'),
    "Stock receipt form, API, product manager, and schema share retry-safe receipt keys"
);
assert_test(
    str_contains($stockOutPage, 'id="outwardIdempotencyKey"')
        && str_contains($stockOutPage, "params.append('idempotency_key', idempotencyKey)")
        && str_contains($adjustmentPage, 'id="adjustIdempotencyKey"')
        && str_contains($adjustmentPage, "params.append('idempotency_key', idempotencyKey)")
        && str_contains($adjustmentPage, "const reason = document.getElementById('adjustReasonInput').value.trim()")
        && str_contains($adjustmentPage, 'Enter the verified stock discrepancy and audit reason.')
        && str_contains($inventoryOverview, 'dtInventoryQuickAdjustRequestKey')
        && str_contains($inventoryOverview, "params.append('idempotency_key', requestKey.key)")
        && str_contains($inventoryOverview, 'dt:inventory:quick-adjust:v1:')
        && str_contains($productApi, 'A valid retry-safe request key is required for manual stock changes.'),
    "Dispatch, reconciliation, and quick stock changes require persistent retry keys and a verified reason"
);
$productAdminJs = (string)file_get_contents(__DIR__ . '/../admin/products/products.js');
assert_test(
    str_contains($productAdminJs, "params.set('idempotency_key', idempotencyKey)")
        && str_contains($productAdminJs, 'dt:products:stock-adjust:v1:')
        && str_contains($productAdminJs, "sessionStorage.removeItem(storageKey)"),
    "Legacy product quick-adjust caller preserves retry identity until confirmed success"
);
$ledgerPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/ledger.php');
assert_test(
    str_contains($stockOutPage, 'Recent Order Items')
        && str_contains($stockOutPage, "LOWER(COALESCE(o.order_status, '')) <> 'cancelled'")
        && str_contains($stockOutPage, "LOWER(COALESCE(o.fulfillment_status, '')) <> 'cancelled'")
        && !str_contains($stockOutPage, 'Surat Dispatch Lead')
        && !str_contains($stockOutPage, 'Placed orders will automatically log stock deductions here'),
    "Stock-out page excludes cancellations recorded in either order state and does not invent an operator"
);
assert_test(
    str_contains($ledgerPage, 'isLedgerAvailable()')
        && str_contains($ledgerPage, 'getLastLedgerDataStatus()')
        && str_contains($ledgerPage, 'getLastLedgerCountStatus()')
        && str_contains($ledgerPage, "preg_match('/^[1-9][0-9]{0,5}$/D', \$rawPage)")
        && str_contains($ledgerPage, '$page = min($page, $totalPages)')
        && str_contains($ledgerPage, '$ledgerReadMismatch')
        && str_contains($ledgerPage, 'Ledger records changed while this page was loading')
        && str_contains($ledgerPage, 'An empty result cannot be confirmed')
        && str_contains($ledgerPage, 'is_scalar($value)')
        && str_contains($ledgerPage, '$validDate')
        && str_contains($ledgerPage, '$allowedMovementTypes')
        && str_contains($ledgerPage, 'Search SKU / Product / Supplier / Ref'),
    "Ledger checks schema availability and validates untrusted filter parameters"
);
$inventoryExportPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/export.php');
$inventoryIndexPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/index.php');
$inventoryLedgerPage = (string)file_get_contents(__DIR__ . '/../admin/inventory/ledger.php');
assert_test(
    str_contains($inventoryExportPage, 'window.dtDownloadCsv(')
        && str_contains($inventoryIndexPage, 'window.dtDownloadCsv(')
        && str_contains($inventoryLedgerPage, 'window.dtDownloadCsv('),
    "Inventory export buttons surface server errors through the shared CSV handler"
);
assert_test(
    str_contains($inventoryIndexPage, 'Purchase Receipt Cost Coverage')
        && str_contains($inventoryIndexPage, 'getReceiptCostSummary()')
        && str_contains($inventoryIndexPage, 'do not represent current stock valuation or sales COGS')
        && str_contains($inventoryIndexPage, 'stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path>')
        && !str_contains($inventoryIndexPage, '₹<?= number_format((float)$receiptCostSummary[\'recorded_cost\']')
        && str_contains($inventoryIndexPage, 'Receipt-cost coverage could not be loaded'),
    "Inventory overview shows recorded receipt-cost coverage without claiming current valuation or COGS"
);
assert_test(
    str_contains($inventoryExportPage, 'is_string($rawExportType)')
        && str_contains($inventoryExportPage, "['stock', 'ledger']"),
    "Inventory export accepts only supported scalar export types"
);

$catalogReadDb = new \PDO('sqlite::memory:');
$catalogReadDb->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$catalogReadDb->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, title TEXT, sku TEXT, stock_qty INTEGER DEFAULT 0, status TEXT DEFAULT 'in_stock');
    CREATE TABLE product_media (id INTEGER PRIMARY KEY, product_id INTEGER, image_url TEXT, is_primary INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0);
    CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, color_name TEXT, size_name TEXT, sku TEXT, stock_qty INTEGER DEFAULT 0, status TEXT DEFAULT 'active');
    CREATE TABLE reviews (id INTEGER PRIMARY KEY, product_id INTEGER, rating INTEGER, status TEXT);
    INSERT INTO products (id, title, sku, stock_qty) VALUES (1, 'Inventory Test Saree', 'INV-TEST-1', 3);
    INSERT INTO product_variants (id, product_id, color_name, size_name, sku, stock_qty) VALUES (1, 1, 'Ruby', 'Free Size', 'INV-TEST-1-RUBY', 3);");
Database::setPdo($catalogReadDb, false);
ProductCatalog::invalidateCache();
$verifiedCatalog = dt_inventory_read_catalog();
assert_test(($verifiedCatalog['available'] ?? false) && count($verifiedCatalog['products'] ?? []) === 1,
    "Inventory catalog reader accepts a complete live product and variant read");
$catalogReadDb->exec('DROP TABLE product_variants');
ProductCatalog::invalidateCache();
$partialCatalog = dt_inventory_read_catalog();
assert_test(!($partialCatalog['available'] ?? true) && ($partialCatalog['products'] ?? []) === [],
    "Inventory catalog reader rejects a product list when variant storage cannot be verified");
$catalogReadDb->exec("CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, color_name TEXT, size_name TEXT, sku TEXT, stock_qty INTEGER DEFAULT 0);
    INSERT INTO product_variants (id, product_id, color_name, size_name, sku, stock_qty) VALUES (2, 1, 'Navy', 'Free Size', 'INV-TEST-1-NAVY', 0);");
ProductCatalog::invalidateCache();
$legacyCatalog = dt_inventory_read_catalog();
assert_test(($legacyCatalog['available'] ?? false) && count($legacyCatalog['products'][0]['variants'] ?? []) === 1,
    "Inventory catalog reader supports legacy variant schemas without a status column");
$catalogReadDb->exec('DROP TABLE product_variants');
ProductCatalog::invalidateCache();
Database::reset();
ProductCatalog::invalidateCache();
$unavailableCatalog = dt_inventory_read_catalog();
assert_test(!($unavailableCatalog['available'] ?? true) && ($unavailableCatalog['products'] ?? []) === [],
    "Inventory catalog reader does not present sample rows as live stock when storage is unavailable");

$receiptCostDb = new \PDO('sqlite::memory:');
$receiptCostDb->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$receiptCostDb->exec("CREATE TABLE inventory_ledger (
        id INTEGER PRIMARY KEY,
        movement_type TEXT NOT NULL,
        adjustment_qty INTEGER NOT NULL,
        receipt_unit_cost DECIMAL(12,2) NULL
    );
    INSERT INTO inventory_ledger VALUES
        (1, 'inward', 5, 2500.50),
        (2, 'inward', 3, NULL),
        (3, 'inward', 2, 10.00),
        (4, 'order_deduction', -4, NULL),
        (5, 'inward', -1, NULL);");
Database::setPdo($receiptCostDb, false);
$receiptCostSummary = InventoryManager::getReceiptCostSummary();
assert_test(($receiptCostSummary['data_status'] ?? '') === 'database'
    && (int)$receiptCostSummary['movement_count'] === 3
    && (int)$receiptCostSummary['costed_movement_count'] === 2
    && (int)$receiptCostSummary['uncosted_movement_count'] === 1
    && (int)$receiptCostSummary['received_units'] === 10
    && (int)$receiptCostSummary['costed_units'] === 7
    && (int)$receiptCostSummary['uncosted_units'] === 3
    && abs((float)$receiptCostSummary['recorded_cost'] - 12522.50) < 0.001
    && abs((float)$receiptCostSummary['coverage_pct'] - 70.0) < 0.001,
    "Receipt-cost coverage counts only positive inward units and preserves recorded cost totals");
$receiptCostDb->exec('DELETE FROM inventory_ledger');
$emptyReceiptCostSummary = InventoryManager::getReceiptCostSummary();
assert_test(($emptyReceiptCostSummary['data_status'] ?? '') === 'database'
    && (int)$emptyReceiptCostSummary['received_units'] === 0
    && (float)$emptyReceiptCostSummary['recorded_cost'] === 0.0
    && $emptyReceiptCostSummary['coverage_pct'] === null,
    "A readable empty receipt ledger is distinct from unavailable storage and has no fabricated coverage percentage");
$receiptCostDb->exec('DROP TABLE inventory_ledger');
$receiptCostUnavailable = InventoryManager::getReceiptCostSummary();
assert_test(($receiptCostUnavailable['data_status'] ?? '') === 'query_error'
    && $receiptCostUnavailable['received_units'] === null
    && $receiptCostUnavailable['recorded_cost'] === null,
    "Receipt-cost coverage reports a query failure as unavailable instead of zero");
Database::reset();
$noDatabaseReceiptCost = InventoryManager::getReceiptCostSummary();
assert_test(($noDatabaseReceiptCost['data_status'] ?? '') === 'unavailable'
    && $noDatabaseReceiptCost['received_units'] === null,
    "Receipt-cost coverage reports a missing database as unavailable rather than an empty ledger");

$idempotentStockDb = new \PDO('sqlite::memory:');
$idempotentStockDb->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$idempotentStockDb->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER NOT NULL, title TEXT, sku TEXT);
    CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL, stock_qty INTEGER NOT NULL, sku TEXT);
    CREATE TABLE inventory_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT,
        movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, receipt_unit_cost DECIMAL(12,2) NULL, receipt_supplier TEXT NULL,
        new_qty INTEGER, reason TEXT, reference_id TEXT, idempotency_hash CHAR(64) NULL UNIQUE,
        request_fingerprint CHAR(64) NULL, operator TEXT, created_at TEXT
    );
    INSERT INTO products VALUES (1, 10, 'Retry-safe stock item', 'RETRY-1');");
Database::setPdo($idempotentStockDb, false);
$receiptKey = str_repeat('a', 64);
$firstReceipt = ProductCatalog::adjustStock(1, 3, 'Retry-safe receipt', 'Unit Test', null, 'RECEIPT-RETRY-1', 'inward', '15.25', $receiptKey);
$replayedReceipt = ProductCatalog::adjustStock(1, 3, 'Retry-safe receipt', 'Unit Test', null, 'RECEIPT-RETRY-1', 'inward', '15.25', $receiptKey);
$conflictingReceipt = ProductCatalog::adjustStock(1, 4, 'Retry-safe receipt', 'Unit Test', null, 'RECEIPT-RETRY-1', 'inward', '15.25', $receiptKey);
assert_test(($firstReceipt['success'] ?? false)
    && ($replayedReceipt['success'] ?? false)
    && ($replayedReceipt['idempotent_replay'] ?? false)
    && ($conflictingReceipt['error'] ?? '') === 'idempotency_key_reused'
    && (int)$idempotentStockDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn() === 13
    && (int)$idempotentStockDb->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn() === 1,
    "Duplicate receipt retries return the saved success, while reused keys with changed quantities cannot adjust stock");

$manualMovementDb = new \PDO('sqlite::memory:');
$manualMovementDb->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$manualMovementDb->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER NOT NULL, title TEXT, sku TEXT);
    CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL, stock_qty INTEGER NOT NULL, sku TEXT);
    CREATE TABLE inventory_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT,
        movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, receipt_unit_cost DECIMAL(12,2) NULL, receipt_supplier TEXT NULL,
        new_qty INTEGER, reason TEXT, reference_id TEXT, idempotency_hash CHAR(64) NULL UNIQUE,
        request_fingerprint CHAR(64) NULL, operator TEXT, created_at TEXT
    );
    INSERT INTO products VALUES (1, 20, 'Manual movement item', 'MANUAL-1');");
Database::setPdo($manualMovementDb, false);
$adjustmentKey = str_repeat('f', 64);
$outwardKey = str_repeat('9', 64);
$firstAdjustment = ProductCatalog::adjustStock(1, -2, 'Verified count correction', 'Unit Test', null, 'COUNT-1', 'adjustment', null, $adjustmentKey);
$replayedAdjustment = ProductCatalog::adjustStock(1, -2, 'Verified count correction', 'Unit Test', null, 'COUNT-1', 'adjustment', null, $adjustmentKey);
$firstOutward = ProductCatalog::adjustStock(1, -3, 'Dispatch order OUT-1', 'Unit Test', null, 'OUT-1', 'outward', null, $outwardKey);
$replayedOutward = ProductCatalog::adjustStock(1, -3, 'Dispatch order OUT-1', 'Unit Test', null, 'OUT-1', 'outward', null, $outwardKey);
assert_test(($firstAdjustment['success'] ?? false)
    && ($replayedAdjustment['idempotent_replay'] ?? false)
    && ($firstOutward['success'] ?? false)
    && ($replayedOutward['idempotent_replay'] ?? false)
    && str_contains((string)($replayedOutward['message'] ?? ''), 'stock movement')
    && (int)$manualMovementDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn() === 15
    && (int)$manualMovementDb->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn() === 2,
    "Dispatch and physical-count retries do not repeat stock reductions or ledger movements");

$limitReplayDb = new \PDO('sqlite::memory:');
$limitReplayDb->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$limitReplayDb->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER NOT NULL, title TEXT, sku TEXT);
    CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER NOT NULL, stock_qty INTEGER NOT NULL, sku TEXT);
    CREATE TABLE inventory_ledger (
        id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT,
        movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, receipt_unit_cost DECIMAL(12,2) NULL, receipt_supplier TEXT NULL,
        new_qty INTEGER, reason TEXT, reference_id TEXT, idempotency_hash CHAR(64) NULL UNIQUE,
        request_fingerprint CHAR(64) NULL, operator TEXT, created_at TEXT
    );
    INSERT INTO products VALUES (1, 999999999, 'At-limit retry item', 'RETRY-LIMIT-1');");
Database::setPdo($limitReplayDb, false);
$limitReceiptKey = str_repeat('c', 64);
$limitReceipt = ProductCatalog::adjustStock(1, 1, 'At-limit receipt', 'Unit Test', null, 'RECEIPT-LIMIT-1', 'inward', null, $limitReceiptKey, 'Limit Mill');
$limitReplayDb->exec('UPDATE products SET stock_qty = 1000000000 WHERE id = 1');
$limitReplay = ProductCatalog::adjustStock(1, 1, 'At-limit receipt', 'Unit Test', null, 'RECEIPT-LIMIT-1', 'inward', null, $limitReceiptKey, 'Limit Mill');
$limitConflict = ProductCatalog::adjustStock(1, 1, 'At-limit receipt', 'Unit Test', null, 'RECEIPT-LIMIT-1', 'inward', null, $limitReceiptKey, 'Different Mill');
assert_test(($limitReceipt['success'] ?? false)
    && ($limitReplay['idempotent_replay'] ?? false)
    && ($limitConflict['error'] ?? '') === 'idempotency_key_reused'
    && (int)$limitReplayDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn() === 1000000000
    && (int)$limitReplayDb->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn() === 1,
    "Receipt replay and key-reuse checks run before current stock-limit validation");

$legacyIdempotentDb = new \PDO('sqlite::memory:');
$legacyIdempotentDb->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$legacyIdempotentDb->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, stock_qty INTEGER NOT NULL, title TEXT, sku TEXT);
    CREATE TABLE inventory_ledger (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER NULL, sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, receipt_unit_cost DECIMAL(12,2) NULL, new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT);
    INSERT INTO products VALUES (1, 10, 'Legacy stock item', 'LEGACY-RETRY-1');");
Database::setPdo($legacyIdempotentDb, false);
$legacyIdempotentReceipt = ProductCatalog::adjustStock(1, 3, 'Legacy retry test', 'Unit Test', null, '', 'inward', null, str_repeat('b', 64));
assert_test(($legacyIdempotentReceipt['error'] ?? '') === 'idempotency_schema_unavailable'
    && (int)$legacyIdempotentDb->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn() === 10
    && (int)$legacyIdempotentDb->query('SELECT COUNT(*) FROM inventory_ledger')->fetchColumn() === 0,
    "Inward retry protection fails closed before stock changes when the key migration is missing");
Database::reset();

// Test 5: Check movement type determination logic
$reasonInward = 'Consignment received at Surat Central';
$mtypeInward = str_contains(strtolower($reasonInward), 'received') ? 'inward' : 'adjustment';
assert_test($mtypeInward === 'inward', "Reason containing 'received' classified as inward");

$reasonOutward = 'Wholesale dispatch lot #12';
$mtypeOutward = str_contains(strtolower($reasonOutward), 'dispatch') ? 'outward' : 'adjustment';
assert_test($mtypeOutward === 'outward', "Reason containing 'dispatch' classified as outward");

echo "\nTests Complete: {$passed} Passed, {$failed} Failed\n";
exit($failed > 0 ? 1 : 0);
