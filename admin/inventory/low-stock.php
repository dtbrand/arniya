<?php
/* Require the admin guard before handling inventory requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * low-stock.php - DT Brand's Admin Low Stock & Critical Restock Alarms
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../../src/Database.php';

use DTBrand\ProductCatalog;
use DTBrand\Database;

$page_title = "Low Stock Watchlist";
$active_nav = "inventory";
$active_subnav = "low-stock";

$inventoryAvailable = Database::getConnection() !== null && !Database::isMockMode();
$allProducts = $inventoryAvailable ? ProductCatalog::getAll(true) : [];
$lowStockItems = [];
foreach ($allProducts as $p) {
    $variants = array_values(array_filter((array)($p['variants'] ?? []), static function ($variant) {
        return is_array($variant) && (int)($variant['id'] ?? $variant['variant_id'] ?? 0) > 0;
    }));
    if ($variants !== []) {
        foreach ($variants as $variant) {
            $qty = (int)($variant['stock_qty'] ?? 0);
            if ($qty <= 25) $lowStockItems[] = ['product' => $p, 'variant' => $variant, 'stock_qty' => $qty];
        }
    } elseif ((int)($p['stock_qty'] ?? 0) <= 25) {
        $lowStockItems[] = ['product' => $p, 'variant' => null, 'stock_qty' => (int)($p['stock_qty'] ?? 0)];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Low Stock Watchlist - DT Brand's Admin</title>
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
                        <span>Low Stock Watchlist</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;"><?= $inventoryAvailable ? count($lowStockItems) . ' SKUs Low' : 'Inventory unavailable' ?></span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Reorder watchlist for products with 25 units or fewer. Purchase orders are not connected here; record stock inward only after goods are received.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px;">
                    <a href="/admin/inventory/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right:4px;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>Inventory Depot</a>
                </div>
            </div>

            <!-- Submodule Navigation -->
            <?php include_once __DIR__ . '/components/nav.php'; ?>

            <!-- Table Card -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title"><span>Reorder Watchlist</span></h3>
                    <span class="adm-badge" style="background:#FEF2F2; color:#DC2626; border:1px solid #FCA5A5; font-weight:800; font-size:11.5px;">Safety threshold: 25 units</span>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>SKU, Variant &amp; Product</th>
                                <th>Category</th>
                                <th>Available Stock</th>
                                <th>Safety Threshold</th>
                                <th>Unit MRP</th>
                                <th style="text-align:right;">Received Stock</th>
                            </tr>
                        </thead>
                        <tbody id="lowStockTableBody">
                            <?php if (!$inventoryAvailable): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;color:#B91C1C;">Inventory data is unavailable. Check the database connection before making stock decisions.</td></tr>
                            <?php elseif (empty($lowStockItems)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;color:#64748B;">No products are at or below the 25-unit reorder threshold.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($lowStockItems as $item): ?>
                                <?php
                                $product = $item['product'];
                                $variant = $item['variant'];
                                $stock = (int)$item['stock_qty'];
                                $isCritical = $stock <= 10;
                                $variantId = (int)($variant['id'] ?? $variant['variant_id'] ?? 0);
                                $itemSku = (string)($variant['sku'] ?? $product['sku'] ?? '');
                                $variantLabel = implode(' / ', array_filter([(string)($variant['color'] ?? ''), (string)($variant['size'] ?? '')]));
                                $receiptUrl = '/admin/inventory/stock-in.php?product_id=' . (int)$product['id']
                                    . ($variantId > 0 ? '&variant_id=' . $variantId : '');
                                ?>
                                <tr>
                                    <td>
                                        <code style="font-size:11.5px; background:#FAF5E8; padding:2px 6px; border-radius:4px; color:#8A681F; font-weight:700; border:1px solid #D4AF37;"><?= htmlspecialchars($itemSku, ENT_QUOTES, 'UTF-8') ?></code>
                                        <div style="font-weight:700; font-size:12.5px; margin-top:3px; color:#181512;"><?= htmlspecialchars((string)($product['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                                        <?php if ($variantLabel !== ''): ?><small style="color:#64748B;"><?= htmlspecialchars($variantLabel, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?>
                                    </td>
                                    <td><span class="adm-badge gold"><?= htmlspecialchars((string)($product['category'] ?? 'Uncategorized'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td>
                                        <strong style="color:<?= $isCritical ? '#DC2626' : '#B45309' ?>; font-size:13px;"><?= $stock ?> units</strong>
                                    </td>
                                    <td><span style="color:#64748B; font-weight:600;">25 units</span></td>
                                    <td>
                                        <span style="display:inline-flex; align-items:center; gap:2px; font-weight:800; color:#181512;">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                            <span><?= number_format((float)($product['mrp'] ?? 0)) ?></span>
                                        </span>
                                    </td>
                                    <td style="text-align:right;">
                                        <a href="<?= htmlspecialchars($receiptUrl, ENT_QUOTES, 'UTF-8') ?>" class="dt-btn dt-btn-pale" style="height:28px; padding:0 12px; font-size:11.5px; font-weight:800; display:inline-flex;align-items:center;text-decoration:none;">Record Received Stock</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
