<?php
/* Require the admin guard before handling inventory requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * export.php — Warehouse Inventory & Wholesale Price Exposure Exporter
 * DT Brand's & Jai Hanuman Tex — Master Wholesale Architecture
 */

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../../src/InventoryManager.php';

use DTBrand\Database;
use DTBrand\ProductCatalog;
use DTBrand\InventoryManager;

$exportType = trim($_GET['type'] ?? 'stock');

$sanitizeCsv = static function ($val) {
    $str = (string)$val;
    if ($str !== '' && preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $str)) {
        return "'" . $str;
    }
    return $str;
};

// 1. Direct CSV Download for Ledger
if ($exportType === 'ledger') {
    $pdo = Database::getConnection();
    if ($pdo === null || Database::isMockMode()) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Inventory ledger export is unavailable until live inventory data can be read.');
    }
    try {
        // Count through the same join used by getLedger so query failures
        // cannot be mistaken for a genuinely empty movement history.
        $totalRecords = (int)$pdo->query('SELECT COUNT(*) FROM inventory_ledger l LEFT JOIN products p ON l.product_id = p.id')->fetchColumn();
    } catch (\Throwable $e) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Inventory ledger export is unavailable until live inventory data can be read.');
    }
    $filename = "DT_Brands_Inventory_Ledger_" . date('Y-m-d') . ".csv";
    $out = fopen('php://temp/maxmemory:2097152', 'w+');
    if ($out === false) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Inventory ledger export could not be prepared. No file was generated.');
    }
    fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM
    fputcsv($out, ['Audit ID', 'Timestamp', 'SKU', 'Product Title', 'Movement Type', 'Previous Qty', 'Adjustment Qty', 'New Qty', 'Receipt Unit Cost (INR)', 'Reason / Observation', 'Reference ID', 'Operator']);

    $exportedRecords = 0;
    for ($offset = 0; $offset < $totalRecords; $offset += 1000) {
        $records = InventoryManager::getLedger([], 1000, $offset);
        foreach ($records as $r) {
            fputcsv($out, [
                $r['id'],
                $sanitizeCsv($r['created_at']),
                $sanitizeCsv($r['sku'] ?? ''),
                $sanitizeCsv($r['product_title'] ?? ''),
                $sanitizeCsv(strtoupper($r['movement_type'] ?? '')),
                (int)$r['previous_qty'],
                (int)$r['adjustment_qty'],
                (int)$r['new_qty'],
                ($r['receipt_unit_cost'] ?? null) === null ? '' : number_format((float)$r['receipt_unit_cost'], 2, '.', ''),
                $sanitizeCsv($r['reason'] ?? ''),
                $sanitizeCsv($r['reference_id'] ?? ''),
                $sanitizeCsv($r['operator'] ?? '')
            ]);
        }
        $exportedRecords += count($records);
        if (count($records) < min(1000, $totalRecords - $offset)) {
            break;
        }
    }
    if ($exportedRecords !== $totalRecords) {
        fclose($out);
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Inventory ledger changed or could not be read completely. No file was generated; retry after checking inventory storage.');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    rewind($out);
    fpassthru($out);
    fclose($out);
    exit;
}

// 2. Direct CSV Download for Current Wholesale Price Exposure Estimate
if (isset($_GET['download']) && $_GET['download'] === '1') {
    $pdo = Database::getConnection();
    if ($pdo === null || Database::isMockMode()) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Wholesale-price estimate export is unavailable until live product data can be read.');
    }
    try {
        $productCount = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    } catch (\Throwable $e) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Wholesale-price estimate export is unavailable until live product data can be read.');
    }
    try {
        $allProds = ProductCatalog::getAll(true);
    } catch (\Throwable $e) {
        error_log('Inventory stock export product read failed: ' . $e->getMessage());
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Wholesale-price estimate export is unavailable until the complete product list can be read.');
    }
    if (count($allProds) !== $productCount) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Wholesale-price estimate export is unavailable because the complete product list could not be read. No file was generated.');
    }
    $filename = "DT_Brands_Wholesale_Price_Estimate_" . date('Y-m-d') . ".csv";

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF"); // UTF-8 BOM
    fputcsv($out, ['Product ID', 'SKU', 'Product Title', 'Category', 'Recorded Stock Units', 'Wholesale Price (INR)', 'Retail Price (INR)', 'Wholesale Price Estimate (INR, not acquisition valuation)', 'Stock Status', 'Variant ID', 'Variant SKU', 'Variant Attributes', 'Variant Stock Units', 'Variant Stock Status']);

    foreach ($allProds as $p) {
        $qty = (int)($p['stock_qty'] ?? 0);
        $wp = (float)($p['wholesale_price'] ?? 0);
        $retailPrice = (float)($p['retail_price'] ?? 0);
        $wholesaleExposure = round($qty * $wp, 2);
        $status = $qty <= 0 ? 'Out of Stock' : ($qty <= 25 ? 'Low Stock' : 'In Stock');
        $variants = array_values(array_filter((array)($p['variants'] ?? []), static function ($variant) {
            return is_array($variant) && (int)($variant['id'] ?? $variant['variant_id'] ?? 0) > 0;
        }));
        if ($variants === []) $variants = [null];
        foreach ($variants as $variantIndex => $variant) {
            $variantQty = $variant === null ? '' : (int)($variant['stock_qty'] ?? 0);
            $variantStatus = $variant === null ? '' : ((int)$variantQty <= 0 ? 'Out of Stock' : ((int)$variantQty <= 25 ? 'Low Stock' : 'In Stock'));
            $variantAttributes = $variant === null ? '' : implode(' / ', array_filter([
                (string)($variant['color'] ?? ''),
                (string)($variant['size'] ?? '')
            ]));
            $firstRow = $variantIndex === 0;
            fputcsv($out, [
                $p['id'],
                $sanitizeCsv($p['sku'] ?? ''),
                $sanitizeCsv($p['title'] ?? ''),
                $sanitizeCsv($p['category'] ?? ''),
                $firstRow ? $qty : '',
                $firstRow ? number_format($wp, 2, '.', '') : '',
                $firstRow ? number_format($retailPrice, 2, '.', '') : '',
                $firstRow ? number_format($wholesaleExposure, 2, '.', '') : '',
                $firstRow ? $sanitizeCsv($status) : '',
                $variant === null ? '' : (int)($variant['id'] ?? $variant['variant_id']),
                $variant === null ? '' : $sanitizeCsv($variant['sku'] ?? ''),
                $variant === null ? '' : $sanitizeCsv($variantAttributes),
                $variantQty,
                $sanitizeCsv($variantStatus)
            ]);
        }
    }
    fclose($out);
    exit;
}

$page_title = "Inventory Stock & Wholesale Price Estimate Exporter";
$active_nav = "inventory";
$metricsAvailable = Database::getConnection() !== null && !Database::isMockMode();
$metrics = ['total_skus' => null, 'total_stock_units' => null, 'valuation_formatted' => null];
if ($metricsAvailable) {
    try {
        $pdo = Database::getConnection();
        $expectedProductCount = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
        $metrics = InventoryManager::getSummaryMetrics();
        if ((int)$metrics['total_skus'] !== $expectedProductCount) throw new RuntimeException('Product count mismatch.');
    } catch (\Throwable $e) {
        error_log('Inventory export studio metrics failed: ' . $e->getMessage());
        $metricsAvailable = false;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Export Studio — DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:8px; margin:0;">
                        <span>Inventory Stock &amp; Wholesale Price Estimate Exporter</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;">CSV Exports</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Generate UTF-8 CSV snapshots of saved stock and movement records. Review the exported figures before using them for accounting or external reporting.</p>
                </div>
                <div class="adm-page-actions">
                    <a href="/admin/inventory/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Inventory Depot</span>
                    </a>
                </div>
            </div>

            <!-- Submodule Navigation -->
            <?php include_once __DIR__ . '/components/nav.php'; ?>

            <!-- Export Cards Grid -->
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:18px; max-width:960px; margin-top:20px;">
                <!-- Card 1: Current Stock Levels -->
                <div class="adm-card" style="padding:24px; display:flex; flex-direction:column; justify-content:space-between;">
                    <div>
                        <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">
                            <div style="width:40px; height:40px; border-radius:10px; background:#FAF5E8; border:1.5px solid #D4AF37; display:flex; align-items:center; justify-content:center;">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                            </div>
                            <div>
                                <h3 style="margin:0; font-size:16px; font-weight:800; color:#181512;">Current Product Stock Position</h3>
                                <span style="font-size:11.5px; color:#64748B;">Saved active and draft products</span>
                            </div>
                        </div>
                        <p style="font-size:12.5px; color:#475569; line-height:1.5; margin-bottom:16px;">
                            Includes SKU, category, current stock, and listed prices. The exposure figure uses wholesale prices, not recorded product cost; warehouse locations are not included.
                        </p>
                        <div style="background:#FAF8F4; border:1px solid #EAE5D9; border-radius:8px; padding:12px; margin-bottom:20px; font-size:12px;">
                            <div>Total SKUs: <strong><?= $metricsAvailable ? number_format($metrics['total_skus']) : 'N/A' ?></strong></div>
                            <div style="margin-top:4px;">Recorded Stock Units: <strong><?= $metricsAvailable ? number_format($metrics['total_stock_units']) . ' pcs' : 'N/A' ?></strong></div>
                            <div style="margin-top:4px;">Wholesale Price Exposure: <strong style="color:#8A681F;"><?= $metricsAvailable ? htmlspecialchars($metrics['valuation_formatted'], ENT_QUOTES, 'UTF-8') : 'N/A' ?></strong></div>
                        </div>
                    </div>
                    <button type="button" onclick="window.dtDownloadCsv('/admin/inventory/export.php?download=1', 'DT_Brands_Wholesale_Price_Estimate.csv')" class="dt-btn dt-btn-gold" style="height:40px; display:inline-flex; align-items:center; justify-content:center; gap:8px; font-size:13px; font-weight:800;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Download Wholesale Price Estimate CSV</span>
                    </button>
                </div>

                <!-- Card 2: Inventory Movement Ledger -->
                <div class="adm-card" style="padding:24px; display:flex; flex-direction:column; justify-content:space-between;">
                    <div>
                        <div style="display:flex; align-items:center; gap:12px; margin-bottom:12px;">
                            <div style="width:40px; height:40px; border-radius:10px; background:#DCFCE7; border:1.5px solid #86EFAC; display:flex; align-items:center; justify-content:center;">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                            </div>
                            <div>
                                <h3 style="margin:0; font-size:16px; font-weight:800; color:#181512;">Stock Movement Audit Journal</h3>
                                <span style="font-size:11.5px; color:#64748B;">Saved movement records</span>
                            </div>
                        </div>
                        <p style="font-size:12.5px; color:#475569; line-height:1.5; margin-bottom:16px;">
                            Saved manual stock movements and order processing deductions or restocks, with recorded quantities, reason, reference, and authenticated admin attribution when available.
                        </p>
                        <div style="background:#FAF8F4; border:1px solid #EAE5D9; border-radius:8px; padding:12px; margin-bottom:20px; font-size:12px;">
                            <div>Encoding: <strong>UTF-8 with BOM (\xEF\xBB\xBF)</strong></div>
                            <div style="margin-top:4px;">Security: <strong>Formula Injection Sanitized</strong></div>
                            <div style="margin-top:4px;">Compatibility: <strong>Spreadsheet applications that support UTF-8 CSV</strong></div>
                        </div>
                    </div>
                    <button type="button" onclick="window.dtDownloadCsv('/admin/inventory/export.php?type=ledger', 'DT_Brands_Inventory_Ledger.csv')" class="dt-btn dt-btn-dark" style="height:40px; display:inline-flex; align-items:center; justify-content:center; gap:8px; font-size:13px; font-weight:750;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Download Movement Ledger CSV</span>
                    </button>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
