<?php
/* Require the admin guard before handling inventory requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * index.php - DT Brand's Admin Inventory Module
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/InventoryManager.php';
require_once __DIR__ . '/components/catalog-read.php';

$inventoryCatalog = dt_inventory_read_catalog();
$receiptCostSummary = \DTBrand\InventoryManager::getReceiptCostSummary();
$inventoryAvailable = $inventoryCatalog['available'];
$allProds = $inventoryCatalog['products'];
$totalSkus = count($allProds);

$totalStockUnits = 0;
$totalInventoryValuation = 0;
$lowStockCount = 0;
$outOfStockCount = 0;

foreach ($allProds as $p) {
    $qty = (int)($p['stock_qty'] ?? 0);
    $wp = (float)($p['wholesale_price'] ?? 0);
    $totalStockUnits += $qty;
    $totalInventoryValuation += ($qty * $wp);
    $variants = array_values(array_filter((array)($p['variants'] ?? []), static function ($variant) {
        return is_array($variant) && (int)($variant['id'] ?? $variant['variant_id'] ?? 0) > 0;
    }));
    $stockLevels = $variants !== []
        ? array_map(static fn($variant) => (int)($variant['stock_qty'] ?? 0), $variants)
        : [$qty];
    foreach ($stockLevels as $stockLevel) {
        if ($stockLevel <= 0) $outOfStockCount++;
        elseif ($stockLevel <= 25) $lowStockCount++;
    }
}

$valFormatted = $totalInventoryValuation >= 100000
    ? '₹' . number_format($totalInventoryValuation / 100000, 2) . ' Lakhs'
    : '₹' . number_format($totalInventoryValuation);

$page_title = "Product Inventory & Stock Adjuster";
$active_nav = "inventory";
$active_subnav = "overview";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Product Inventory &amp; Stock Adjuster - DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Product Inventory &amp; Stock Adjuster</span>
                        <span class="adm-badge gold"><?= $totalSkus ?> SKUs</span>
                    </h1>
                    <p class="adm-page-subtitle">Review product stock quantities and record verified inward, outward, or adjustment movements. Warehouse-level balances are not tracked in the current inventory schema.</p>
                </div>
                <div class="adm-page-actions">
                    <a href="/admin" class="dt-btn dt-btn-pale" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:700; height:32px; padding:0 12px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Back to Main Console</span>
                    </a>
                </div>
            </div>

            <!-- Submodule Navigation -->
            <?php include_once __DIR__ . '/components/nav.php'; ?>

            <!-- KPI Metric Cards -->
            <div class="adm-kpi-grid">
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Total SKUs</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $inventoryAvailable ? number_format($totalSkus) : 'N/A' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up"><?= $inventoryAvailable ? number_format($totalStockUnits) . ' Total Units' : 'Database unavailable' ?></span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Wholesale Price Estimate</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $inventoryAvailable ? $valFormatted : 'N/A' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up">Units × wholesale price; excludes recorded costs</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Low Stock SKUs</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $inventoryAvailable ? $lowStockCount : 'N/A' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta down">25 units or fewer</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Out of Stock</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="7.86 2 16.14 2 22 7.86 22 16.14 16.14 22 7.86 22 2 16.14 2 7.86 7.86 2"></polygon><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $inventoryAvailable ? $outOfStockCount : 'N/A' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta down"><?= !$inventoryAvailable ? 'Database unavailable' : ($outOfStockCount > 0 ? 'Review stock levels' : 'No zero-stock SKUs') ?></span>
                    </div>
                </div>
            </div>

            <section class="adm-table-card" aria-labelledby="receipt-cost-coverage-title" style="padding:18px 20px; margin-bottom:24px;">
                <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:12px;">
                    <div>
                        <h2 id="receipt-cost-coverage-title" style="margin:0 0 5px;color:#111827;font-size:1rem;font-weight:800;">Purchase Receipt Cost Coverage</h2>
                        <p style="margin:0;color:#64748B;font-size:0.8rem;">Positive inward ledger entries only; these totals do not represent current stock valuation or sales COGS.</p>
                    </div>
                    <a href="/admin/inventory/ledger.php?movement_type=inward" class="dt-btn dt-btn-pale" style="text-decoration:none;min-height:38px;display:inline-flex;align-items:center;">Review Inward Ledger</a>
                </div>
                <?php if (in_array($receiptCostSummary['data_status'] ?? 'unavailable', ['unavailable', 'query_error'], true)): ?>
                    <div role="alert" style="padding:12px;border:1px solid #FECACA;border-radius:9px;background:#FEF2F2;color:#991B1B;">Receipt-cost coverage could not be loaded. Missing ledger data is not being counted as zero.</div>
                <?php else: ?>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;">
                        <div style="padding:12px;border:1px solid #EAE5D9;border-radius:9px;background:#FFFEFC;">
                            <div style="color:#64748B;font-size:0.72rem;font-weight:700;text-transform:uppercase;">Received Units with Cost</div>
                            <div style="margin-top:5px;color:#111827;font-size:1.08rem;font-weight:800;"><?= $receiptCostSummary['coverage_pct'] === null ? 'N/A' : number_format((float)$receiptCostSummary['coverage_pct'], 1) . '%' ?></div>
                            <div style="margin-top:3px;color:#64748B;font-size:0.76rem;"><?= number_format((int)$receiptCostSummary['costed_units']) ?> of <?= number_format((int)$receiptCostSummary['received_units']) ?> inward units</div>
                        </div>
                        <div style="padding:12px;border:1px solid #EAE5D9;border-radius:9px;background:#FFFEFC;">
                            <div style="color:#64748B;font-size:0.72rem;font-weight:700;text-transform:uppercase;">Inward Units Missing Cost</div>
                            <div style="margin-top:5px;color:#8A681F;font-size:1.08rem;font-weight:800;"><?= number_format((int)$receiptCostSummary['uncosted_units']) ?></div>
                            <div style="margin-top:3px;color:#64748B;font-size:0.76rem;"><?= number_format((int)$receiptCostSummary['uncosted_movement_count']) ?> receipt rows without a unit cost</div>
                        </div>
                        <div style="padding:12px;border:1px solid #EAE5D9;border-radius:9px;background:#FFFEFC;">
                            <div style="color:#64748B;font-size:0.72rem;font-weight:700;text-transform:uppercase;">Recorded Receipt Cost</div>
                            <div style="margin-top:5px;color:#111827;font-size:1.08rem;font-weight:800;display:inline-flex;align-items:center;gap:5px;">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                <?= number_format((float)$receiptCostSummary['recorded_cost'], 2) ?>
                            </div>
                            <div style="margin-top:3px;color:#64748B;font-size:0.76rem;"><?= number_format((int)$receiptCostSummary['costed_movement_count']) ?> costed inward rows</div>
                        </div>
                    </div>
                    <?php if ((int)$receiptCostSummary['movement_count'] === 0): ?>
                        <p style="margin:10px 0 0;color:#705114;font-size:0.78rem;">No positive inward receipt movements are recorded yet.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>

            <!-- Module Specific Interactive Content -->
            <div class="adm-table-card">
                <div class="adm-table-toolbar">
                    <div class="adm-table-filters" style="color:#64748B;font-size:0.82rem;">Product totals and sellable variant balances are tracked separately.</div>
                    <div class="adm-page-actions" style="display:flex; gap:8px;">
                        <a href="/admin/inventory/stock-in.php" class="dt-btn dt-btn-gold" style="text-decoration:none; height:34px; padding:0 12px; font-size:12px; font-weight:800; display:inline-flex; align-items:center; gap:6px;">+ Stock Inward</a>
                        <a href="/admin/inventory/stock-out.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:34px; padding:0 12px; font-size:12px; font-weight:750; display:inline-flex; align-items:center; gap:6px;">- Stock Outward</a>
                        <button type="button" onclick="window.dtDownloadCsv('/admin/inventory/export.php?download=1', 'DT_Brands_Wholesale_Price_Estimate.csv')" class="dt-btn dt-btn-pale" style="height:34px; padding:0 12px; font-size:12px; font-weight:750; display:inline-flex; align-items:center; gap:6px;">Export CSV</button>
                    </div>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Product &amp; SKU</th>
                                <th>Category</th>
                                <th>Product Total Units</th>
                                <th>Wholesale Rate</th>
                                <th>Inventory Status</th>
                                <th>Quick Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$inventoryAvailable): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;color:#B91C1C;">Inventory data is unavailable. Check the database connection before making stock decisions.</td></tr>
                            <?php elseif (empty($allProds)): ?>
                                <tr><td colspan="6" style="text-align:center;padding:24px;color:#64748B;">No products are currently recorded in the inventory catalogue.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($allProds as $p): ?>
                                <?php
                                $stock = (int)($p['stock_qty'] ?? 0);
                                $variants = array_values(array_filter((array)($p['variants'] ?? []), static function ($variant) {
                                    return is_array($variant) && (int)($variant['id'] ?? $variant['variant_id'] ?? 0) > 0;
                                }));
                                $variantLevels = array_map(static fn($variant) => (int)($variant['stock_qty'] ?? 0), $variants);
                                $availabilityLevels = $variants !== [] ? $variantLevels : [$stock];
                                $allOutOfStock = !empty($availabilityLevels) && count(array_filter($availabilityLevels, static fn($level) => $level > 0)) === 0;
                                $hasLowStock = count(array_filter($availabilityLevels, static fn($level) => $level > 0 && $level <= 25)) > 0;
                                $statusClass = $allOutOfStock ? 'danger' : ($hasLowStock ? 'warning' : 'success');
                                $statusText = $allOutOfStock ? 'Out of Stock' : ($hasLowStock ? ($variants !== [] ? 'Low Variant Stock' : 'Low Stock') : 'Healthy');
                                $variantCount = count($variants);
                                $lowVariantCount = count(array_filter($variantLevels, static fn($level) => $level > 0 && $level <= 25));
                                $outVariantCount = count(array_filter($variantLevels, static fn($level) => $level <= 0));
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars((string)($p['title'] ?? $p['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></strong><br>
                                        <small style="color:#7A7266;">SKU: <?= htmlspecialchars((string)($p['sku'] ?? ''), ENT_QUOTES, 'UTF-8') ?></small>
                                    </td>
                                    <td><span class="adm-badge default"><?= htmlspecialchars((string)($p['category'] ?? 'Uncategorized'), ENT_QUOTES, 'UTF-8') ?></span></td>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:6px;">
                                            <strong id="stock-val-<?= (int)$p['id'] ?>" style="<?= $stock <= 25 ? 'color:#DC2626;' : 'color:#15803D;' ?> font-size:0.95rem;"><?= number_format($stock) ?> units</strong>
                                        </div>
                                        <?php if ($variantCount > 0): ?><small style="display:block;color:#64748B;margin-top:3px;"><?= $variantCount ?> variants · <?= $lowVariantCount ?> low · <?= $outVariantCount ?> out</small><?php endif; ?>
                                    </td>
                                    <td>
                                        <span style="display:inline-flex; align-items:center; gap:2px; font-weight:800; color:#181512;">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                            <span><?= number_format((float)($p['wholesale_price'] ?? 0)) ?></span>
                                        </span>
                                    </td>
                                    <td><span id="stock-badge-<?= (int)$p['id'] ?>" class="adm-badge <?= $statusClass ?>"><?= $statusText ?></span></td>
                                    <td>
                                        <div style="display:flex; gap:4px; align-items:center;">
                                            <?php if ($variantCount > 0): ?>
                                                <a href="/admin/inventory/adjustment.php?product_id=<?= (int)$p['id'] ?>" class="dt-btn dt-btn-pale adm-btn-sm" style="text-decoration:none;font-size:0.75rem;padding:2px 8px;">Adjust Variant Stock</a>
                                            <?php else: ?>
                                                <button type="button" class="dt-btn dt-btn-pale adm-btn-sm" style="padding:2px 7px; font-size:0.75rem; font-weight:800;" onclick="quickAdjustStock(<?= (int)$p['id'] ?>, 10, <?= htmlspecialchars(json_encode((string)($p['sku'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8') ?>)">+10</button>
                                                <button type="button" class="dt-btn dt-btn-pale adm-btn-sm" style="padding:2px 7px; font-size:0.75rem; font-weight:800;" onclick="quickAdjustStock(<?= (int)$p['id'] ?>, -10, <?= htmlspecialchars(json_encode((string)($p['sku'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8') ?>)">-10</button>
                                            <?php endif; ?>
                                            <a href="/admin/products/edit.php?id=<?= (int)$p['id'] ?>" class="dt-btn dt-btn-pale adm-btn-sm" style="text-decoration:none; font-size:0.75rem; padding:2px 8px;">Edit</a>
                                        </div>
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
<script>
function dtInventoryQuickAdjustRequestKey(prodId, delta) {
    const storageKey = `dt:inventory:quick-adjust:v1:${prodId}:${delta}`;
    try {
        let key = sessionStorage.getItem(storageKey) || '';
        if (!/^[a-f0-9]{64}$/i.test(key)) {
            const bytes = new Uint8Array(32);
            crypto.getRandomValues(bytes);
            key = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
            sessionStorage.setItem(storageKey, key);
        }
        return { key, storageKey };
    } catch (error) {
        return null;
    }
}

function quickAdjustStock(prodId, delta, sku) {
    const valEl = document.getElementById('stock-val-' + prodId);
    const badgeEl = document.getElementById('stock-badge-' + prodId);
    const row = valEl ? valEl.closest('tr') : null;
    const buttons = row ? Array.from(row.querySelectorAll('button')) : [];
    if (buttons.some(button => button.disabled)) return;
    const requestKey = dtInventoryQuickAdjustRequestKey(prodId, delta);
    if (!requestKey) {
        if (typeof window.showToast === 'function') window.showToast('A persistent safe retry key is unavailable. Enable site storage before adjusting stock.', 'error');
        return;
    }
    buttons.forEach(button => { button.disabled = true; });

    const params = new URLSearchParams();
    params.append('action', 'adjust_stock');
    params.append('id', prodId);
    params.append('adjustment', delta);
    params.append('reason', `Quick ${delta > 0 ? '+' : ''}${delta} adjustment from inventory overview`);
    params.append('movement_type', 'adjustment');
    params.append('idempotency_key', requestKey.key);
    window.dtAdminFetch('/api/products.php', { method: 'POST', body: params })
        .then(async res => ({ res, data: await res.json() }))
        .then(({ res, data }) => {
            if (!res.ok || !data || !data.success || !Number.isInteger(Number(data.new_stock))) {
                if (data && data.error === 'idempotency_key_reused') {
                    try { sessionStorage.removeItem(requestKey.storageKey); } catch (storageError) {}
                }
                throw new Error(data && data.message ? data.message : 'Stock adjustment was not saved.');
            }
            try { sessionStorage.removeItem(requestKey.storageKey); } catch (error) {}
            const newQty = Number(data.new_stock);
            if (valEl) {
                valEl.textContent = newQty + ' units';
                valEl.style.color = newQty <= 25 ? '#DC2626' : '#15803D';
            }
            if (badgeEl) {
                badgeEl.className = 'adm-badge ' + (newQty <= 0 ? 'danger' : (newQty <= 25 ? 'warning' : 'success'));
                badgeEl.textContent = newQty <= 0 ? 'Out of Stock' : (newQty <= 25 ? 'Low Stock' : 'Healthy');
            }
            if (typeof window.showToast === 'function') window.showToast(`Stock for ${sku} adjusted (${delta > 0 ? '+' : ''}${delta} pcs) and recorded in ledger!`, 'success');
        })
        .catch(error => {
            if (typeof window.showToast === 'function') window.showToast(error.message || 'Stock adjustment failed. No change was confirmed.', 'error');
        })
        .finally(() => buttons.forEach(button => { button.disabled = false; }));
}
</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
