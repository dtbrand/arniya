<?php
/**
 * api/products/export.php — Real product CSV export
 * DT Brand's & Jai Hanuman Tex
 *
 * Backs admin/products/exports/index.php. The Export Studio used to toast
 * "Generating export…" and deliver nothing. This streams a genuine CSV built
 * from the live products table — using the importer's supported column names.
 * Re-import still applies the normal SKU, category, status, and price validation.
 *
 * Scopes: all | wholesale | inventory
 */

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\Database;
use DTBrand\ProductCatalog;

dt_api_require_admin('export products');

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to download a product export.']);
    exit;
}

$rawScope = $_GET['scope'] ?? 'all';
if (!is_string($rawScope) || strlen($rawScope) > 20) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'invalid_export_scope', 'message' => 'Choose a supported product export scope.']);
    exit;
}
$scope = strtolower(trim($rawScope));
$selectedIds = [];
if ($scope === 'selected') {
    $rawIds = $_GET['ids'] ?? '';
    if (!is_string($rawIds)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_selection', 'message' => 'Select between 1 and 5,000 products to export.']);
        exit;
    }
    $rawSelectedIds = explode(',', $rawIds);
    $validSelectedIds = count($rawSelectedIds) > 0 && count($rawSelectedIds) <= 5000;
    foreach ($rawSelectedIds as $rawSelectedId) {
        if (!preg_match('/^\d+$/', trim($rawSelectedId)) || (int)$rawSelectedId <= 0) {
            $validSelectedIds = false;
            break;
        }
    }
    if (!$validSelectedIds) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_selection', 'message' => 'Select between 1 and 5,000 products to export.']);
        exit;
    }
    $selectedIds = array_values(array_unique(array_map('intval', $rawSelectedIds)));
    if (count($selectedIds) !== count($rawSelectedIds)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_selection', 'message' => 'The selected product list contains duplicate IDs. Refresh the catalog and try again.']);
        exit;
    }
} elseif (!in_array($scope, ['all', 'wholesale', 'inventory'], true)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'invalid_export_scope', 'message' => 'Choose a supported product export scope.']);
    exit;
}

// ProductCatalog::getAll() returns [] for both an empty catalog and an
// unavailable/error result. Confirm the live source and compare row counts
// before sending a CSV so a failed read cannot masquerade as an empty export.
$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'catalog_unavailable', 'message' => 'The live product catalog is unavailable; no export was generated.']);
    exit;
}

try {
    $expectedProductCount = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    $products = ProductCatalog::getAll(true); // exports include drafts for the owner
} catch (\Throwable $e) {
    error_log('Product catalog export failed: ' . $e->getMessage());
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'catalog_unavailable', 'message' => 'The live product catalog could not be read; no export was generated.']);
    exit;
}
if (count($products) !== $expectedProductCount) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'catalog_incomplete', 'message' => 'The complete product catalog could not be read; no export was generated.']);
    exit;
}

if ($scope === 'selected') {
    $idLookup = array_fill_keys($selectedIds, true);
    $products = array_values(array_filter($products, static fn(array $p): bool => isset($idLookup[(int)($p['id'] ?? 0)])));
    if (count($products) !== count($selectedIds)) {
        http_response_code(404);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'selected_products_missing', 'message' => 'One or more selected products could not be found; no partial export was generated.']);
        exit;
    }
} elseif ($scope === 'wholesale') {
    $products = array_values(array_filter($products, static function (array $p): bool {
        return (float)($p['wholesale_price'] ?? 0) > 0;
    }));
} elseif ($scope === 'inventory') {
    $products = array_values(array_filter($products, static function (array $p): bool {
        return (int)($p['stock_qty'] ?? 0) <= 20; // low/no stock focus
    }));
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="dtbrand-' . $scope . '-export-' . date('Ymd-Hi') . '.csv"');
header('Pragma: no-cache');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel opens UTF-8 correctly
$safeCsvText = static function ($value): string {
    $text = (string)$value;
    // Spreadsheet apps may evaluate formula cells after ignoring leading
    // whitespace/control characters. Prefix an apostrophe before the original
    // value so exported catalog text remains inert when opened in Excel.
    if (preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $text)) {
        return "'" . $text;
    }
    return $text;
};
fputcsv($out, [
    'title', 'sku', 'category', 'retail_price', 'mrp', 'wholesale_price',
    'reseller_price', 'stock_qty', 'fabric', 'occasion', 'description', 'status',
]);

foreach ($products as $p) {
    fputcsv($out, [
        $safeCsvText($p['title'] ?? ''),
        $safeCsvText($p['sku'] ?? ''),
        $safeCsvText($p['category'] ?? ''),
        (float)($p['retail_price'] ?? 0),
        (float)($p['mrp'] ?? 0),
        (float)($p['wholesale_price'] ?? 0),
        (float)($p['reseller_price'] ?? 0),
        (int)($p['stock_qty'] ?? 0),
        $safeCsvText($p['fabric'] ?? ''),
        $safeCsvText($p['occasion'] ?? ''),
        $safeCsvText($p['description'] ?? ''),
        $safeCsvText($p['status'] ?? ''),
    ]);
}
fclose($out);
