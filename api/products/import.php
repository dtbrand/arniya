<?php
/**
 * api/products/import.php — Real CSV bulk product import
 * DT Brand's & Jai Hanuman Tex
 *
 * Backs admin/products/imports/index.php. The wizard used to be pure theatre:
 * a hardcoded 250-row "validation" with an "Execute Import Now" button that
 * only fired a toast and advanced to a fake success screen. This endpoint
 * parses the actually-uploaded CSV and inserts every valid row through
 * ProductCatalog::create — the same write path as the single product form.
 *
 * CSV columns (header row required, case-insensitive):
 *   title* (or name), sku, category (name), retail_price* (or price),
 *   mrp, wholesale_price, reseller_price, stock_qty, fabric, occasion,
 *   description, status
 * * = required. Rows missing a required column are skipped and reported.
 */

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../_guard.php';

use DTBrand\Database;
use DTBrand\ProductCatalog;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

dt_api_require_admin('import products');
dt_api_require_csrf();

if (empty($_FILES['file']) || !is_uploaded_file($_FILES['file']['tmp_name'] ?? '')) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'No CSV file received. Choose a file first.']);
    exit;
}

$upload = $_FILES['file'];
if ($upload['error'] !== UPLOAD_ERR_OK) {
    $uploadError = (int)$upload['error'];
    $uploadMessages = [
        UPLOAD_ERR_INI_SIZE => 'The server upload limit was exceeded. Reduce the CSV file size or ask the host administrator to raise the upload limit.',
        UPLOAD_ERR_FORM_SIZE => 'The uploaded CSV exceeds the form size limit.',
        UPLOAD_ERR_PARTIAL => 'The CSV upload was interrupted. Try uploading the file again.',
        UPLOAD_ERR_NO_FILE => 'No CSV file was received. Choose a file and try again.',
        UPLOAD_ERR_NO_TMP_DIR => 'The server upload temporary directory is unavailable. Contact the host administrator.',
        UPLOAD_ERR_CANT_WRITE => 'The server could not save the uploaded file. Contact the host administrator.',
        UPLOAD_ERR_EXTENSION => 'A server extension stopped the upload. Contact the host administrator.',
    ];
    http_response_code(in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? 413 : 400);
    echo json_encode(['success' => false, 'message' => $uploadMessages[$uploadError] ?? 'The CSV could not be uploaded. Try again or contact the host administrator.']);
    exit;
}
if ((int)($upload['size'] ?? 0) > 25 * 1024 * 1024) {
    http_response_code(413);
    echo json_encode(['success' => false, 'message' => 'CSV files must be 25 MB or smaller. Nothing was imported.']);
    exit;
}

// CSV only. A .xlsx would need a parser library the host does not have, so
// the wizard offers a downloadable CSV template instead.
$originalName = strtolower((string)$upload['name']);
if (!str_ends_with($originalName, '.csv')) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Only .csv files are supported. Download the template, fill it in, and re-upload.']);
    exit;
}

$handle = fopen($upload['tmp_name'], 'r');
if ($handle === false) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not read the uploaded file.']);
    exit;
}

// ── Parse header row ──
$header = fgetcsv($handle);
if ($header === false || count($header) === 0) {
    fclose($handle);
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'The file is empty or missing a header row.']);
    exit;
}
$map = [];
foreach ($header as $i => $col) {
    $key = strtolower(trim((string)$col));
    // Product exports include a UTF-8 BOM for spreadsheet compatibility.
    // Remove it from the first column name so exported CSVs can be re-imported.
    if ($i === 0) {
        $key = preg_replace('/^\xEF\xBB\xBF/', '', $key) ?? $key;
    }
    $map[$key] = $i;
}
$hasTitleColumn = count(array_intersect(['title', 'name', 'product_title', 'product name'], array_keys($map))) > 0;
$hasPriceColumn = count(array_intersect(['retail_price', 'price', 'selling_price'], array_keys($map))) > 0;
if (!$hasTitleColumn || !$hasPriceColumn) {
    fclose($handle);
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'CSV header must include a title column (title, name, or product_title) and a retail price column (retail_price, price, or selling_price). Nothing was imported.'
    ]);
    exit;
}
$pick = static function (array $row, array $names) use ($map): string {
    foreach ($names as $n) {
        if (isset($map[$n]) && isset($row[$map[$n]])) {
            return trim((string)$row[$map[$n]]);
        }
    }
    return '';
};

// Enforce the batch size advertised by the import wizard before creating any
// products, so oversized files cannot leave a partially imported catalog.
$dataRows = 0;
while (($row = fgetcsv($handle)) !== false) {
    if ($row === [null] || (count($row) === 1 && trim((string)$row[0]) === '')) {
        continue;
    }
    $dataRows++;
    if ($dataRows > 5000) {
        fclose($handle);
        http_response_code(413);
        echo json_encode(['success' => false, 'message' => 'A batch may contain at most 5,000 product rows. Nothing was imported.']);
        exit;
    }
}
rewind($handle);
fgetcsv($handle); // Skip the header again before the import pass.

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    fclose($handle);
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Database unreachable — nothing was imported.']);
    exit;
}

// ProductCatalog::create() makes a duplicate SKU unique by suffixing it.
// Imports must preserve the submitted identifier, so reject existing SKUs
// before writes instead of silently changing the imported data.
$incomingSkus = [];
while (($row = fgetcsv($handle)) !== false) {
    if ($row === [null] || (count($row) === 1 && trim((string)$row[0]) === '')) {
        continue;
    }
    $sku = trim($pick($row, ['sku', 'sku_code']));
    if ($sku !== '') {
        $incomingSkus[strtoupper($sku)] = $sku;
    }
}
$existingSkus = [];
try {
    foreach (array_chunk(array_values($incomingSkus), 500) as $skuBatch) {
        $placeholders = implode(',', array_fill(0, count($skuBatch), '?'));
        $stmt = $pdo->prepare('SELECT UPPER(sku) AS sku_key FROM products WHERE UPPER(sku) IN (' . $placeholders . ')');
        $stmt->execute($skuBatch);
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $skuKey) {
            $existingSkus[strtoupper((string)$skuKey)] = true;
        }
    }
} catch (\Throwable $e) {
    error_log('Product CSV import duplicate SKU check failed: ' . $e->getMessage());
    fclose($handle);
    http_response_code(503);
    echo json_encode(['success' => false, 'message' => 'Could not verify existing product SKUs. Nothing was imported.']);
    exit;
}
rewind($handle);
fgetcsv($handle); // Skip the header again before the import pass.

$totalRows = 0;
$imported = 0;
$failed = 0;
$errors = [];
$seenSkus = [];
$isValidProductImportMoney = static function (string $value): bool {
    return preg_match('/^[0-9]{1,8}(?:\\.[0-9]{1,2})?$/D', $value) === 1
        && (float)$value <= 99999999.99;
};

while (($row = fgetcsv($handle)) !== false) {
    if ($row === [null] || (count($row) === 1 && trim((string)$row[0]) === '')) {
        continue; // blank line
    }
    $totalRows++;

    $title = $pick($row, ['title', 'name', 'product_title', 'product name']);
    $priceRaw = $pick($row, ['retail_price', 'price', 'selling_price']);
    $skuIn = $pick($row, ['sku', 'sku_code']);

    if ($title === '' || !$isValidProductImportMoney($priceRaw) || (float)$priceRaw <= 0) {
        $failed++;
        $errors[] = 'Row ' . $totalRows . ': missing title or a valid positive retail price — skipped.';
        continue;
    }

    $invalidNumericField = '';
    foreach ([
        'mrp' => $pick($row, ['mrp', 'retail_mrp']),
        'wholesale price' => $pick($row, ['wholesale_price', 'wholesale_rate']),
        'reseller price' => $pick($row, ['reseller_price']),
        'stock quantity' => $pick($row, ['stock_qty', 'stock', 'qty']),
    ] as $field => $rawValue) {
        if ($rawValue === '') {
            continue;
        }
        $isValidValue = $field === 'stock quantity'
            ? preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $rawValue) === 1 && (int)$rawValue <= 1000000000
            : $isValidProductImportMoney($rawValue);
        if (!$isValidValue) {
            $invalidNumericField = $field;
            break;
        }
    }
    if ($invalidNumericField !== '') {
        $failed++;
        $errors[] = 'Row ' . $totalRows . ': invalid ' . $invalidNumericField . ' value — skipped.';
        continue;
    }
    if ($skuIn !== '' && mb_strlen($skuIn, 'UTF-8') > 40) {
        $failed++;
        $errors[] = 'Row ' . $totalRows . ': SKU exceeds the 40-character catalog limit — skipped without changing the submitted SKU.';
        continue;
    }
    $statusRaw = $pick($row, ['status']);
    if ($statusRaw !== '') {
        $statusValue = str_replace([' ', '-'], '_', strtolower($statusRaw));
        if (in_array($statusValue, ['published', 'active'], true)) {
            $statusValue = 'in_stock';
        }
        if (!in_array($statusValue, ['in_stock', 'low_stock', 'out_of_stock', 'draft'], true)) {
            $failed++;
            $errors[] = 'Row ' . $totalRows . ': invalid product status — use in_stock, low_stock, out_of_stock, or draft.';
            continue;
        }
    }
    if ($skuIn !== '' && isset($seenSkus[strtoupper($skuIn)])) {
        $failed++;
        $errors[] = 'Row ' . $totalRows . ': duplicate SKU "' . $skuIn . '" inside this file — skipped.';
        continue;
    }
    if ($skuIn !== '' && isset($existingSkus[strtoupper($skuIn)])) {
        $failed++;
        $errors[] = 'Row ' . $totalRows . ': SKU "' . $skuIn . '" already exists in the catalog — skipped.';
        continue;
    }

    $payload = [
        'title'           => $title,
        'sku'             => $skuIn,
        'category'        => $pick($row, ['category', 'category_name']),
        'retail_price'    => (float)$priceRaw,
        'mrp'             => (float)($pick($row, ['mrp', 'retail_mrp']) ?: 0),
        'wholesale_price' => (float)($pick($row, ['wholesale_price', 'wholesale_rate']) ?: 0),
        'reseller_price'  => (float)($pick($row, ['reseller_price']) ?: 0),
        'stock_qty'       => (int)($pick($row, ['stock_qty', 'stock', 'qty']) ?: 0),
        'fabric'          => $pick($row, ['fabric']),
        'occasion'        => $pick($row, ['occasion']),
        'description'     => $pick($row, ['description', 'details']),
        'status'          => $pick($row, ['status']) ?: 'in_stock',
    ];

    $res = ProductCatalog::create($payload);
    if (!empty($res['success'])) {
        $imported++;
        if ($skuIn !== '') {
            $seenSkus[strtoupper($skuIn)] = true;
        }
        ProductCatalog::invalidateCache();
    } else {
        $failed++;
        $errors[] = 'Row ' . $totalRows . ' ("' . mb_substr($title, 0, 40) . '"): ' . (string)($res['message'] ?? 'rejected');
    }
}
fclose($handle);

// Cap the error list so a 5,000-row bad file cannot blow the response up.
$errors = array_slice($errors, 0, 50);

echo json_encode([
    'success' => true,
    'total_rows' => $totalRows,
    'imported' => $imported,
    'failed' => $failed,
    'errors' => $errors,
    'message' => $imported . ' of ' . $totalRows . ' rows imported.'
        . ($failed > 0 ? ' ' . $failed . ' row(s) need attention.' : ''),
], JSON_PRETTY_PRINT);
