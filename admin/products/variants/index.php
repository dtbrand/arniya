<?php
/**
 * variants/index.php — DT Brand's Master Variant & SKU Combination Matrix
 * Wholesale Dashboard & Luxury Shop Standard
 * DT Brand's & Jai Hanuman Tex
 */
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/ProductCatalog.php';
require_once __DIR__ . '/../../../src/Database.php';

use DTBrand\ProductCatalog;
use DTBrand\Database;

$page_title = "Variants Matrix";
$active_nav = "products";
$active_subnav = "variants";

$allCatalog = ProductCatalog::getAll(true);
$variants_matrix = [];
$variantLoadError = false;

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    $variantLoadError = true;
} else {
    try {
        $stmt = $pdo->query("
            SELECT v.*, p.title as parent_name, p.primary_image, p.retail_price AS product_retail_price,
                   p.mrp AS product_mrp, p.wholesale_price AS product_wholesale_price, c.hex_code as color_hex
            FROM product_variants v
            LEFT JOIN products p ON v.product_id = p.id
            LEFT JOIN product_colors c ON v.color_id = c.id
            ORDER BY v.product_id DESC, v.id ASC
        ");
        $dbVariants = $stmt->fetchAll() ?: [];
        foreach ($dbVariants as $v) {
            if (in_array(strtolower(trim((string)($v['status'] ?? 'active'))), ['inactive', 'disabled', 'draft', 'archived', 'deleted'], true)) continue;
            $pPrice = (float)($v['price'] ?? 0);
            if ($pPrice <= 0) $pPrice = (float)($v['product_retail_price'] ?? ($v['product_mrp'] ?? 0));
            $pWholesale = (float)($v['wholesale_price'] ?? 0);
            if ($pWholesale <= 0) $pWholesale = (float)($v['product_wholesale_price'] ?? 0);
            $pStock = (int)($v['stock_qty'] ?? 0);
            $variants_matrix[] = [
                'id' => (int)$v['id'],
                'parent_name' => $v['parent_name'] ?? 'Product #' . $v['product_id'],
                'parent_id' => (int)$v['product_id'],
                'sku' => $v['sku'] ?? ('VAR-' . $v['id']),
                'color' => trim((string)($v['color_name'] ?? '')) ?: '—',
                'color_hex' => (isset($v['color_hex']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$v['color_hex'])) ? (string)$v['color_hex'] : '#E2E8F0',
                'size' => trim((string)($v['size_name'] ?? '')) ?: '—',
                'retail' => $pPrice > 0 ? ('₹' . number_format($pPrice, 2)) : '—',
                'wholesale' => $pWholesale > 0 ? ('₹' . number_format($pWholesale, 2)) : '—',
                'wholesale_value' => $pWholesale,
                'stock' => $pStock,
                'status' => $pStock > 25 ? 'In Stock' : ($pStock > 0 ? 'Low Stock' : 'Out of Stock'),
                'img' => $v['image'] ?: ($v['primary_image'] ?: ProductCatalog::NO_IMAGE)
            ];
        }
    } catch (\Throwable $e) {
        $variants_matrix = [];
        $variantLoadError = true;
    }
}
$variantStockTotal = array_sum(array_column($variants_matrix, 'stock'));
$variantLowStockCount = count(array_filter($variants_matrix, static fn(array $v): bool => (int)$v['stock'] <= 25));
$variantUnpricedStockCount = count(array_filter($variants_matrix, static fn(array $v): bool => (int)$v['stock'] > 0 && (float)$v['wholesale_value'] <= 0));
$variantWholesaleValue = 0.0;
foreach ($variants_matrix as $variantRow) {
    $variantWholesaleValue += (int)$variantRow['stock'] * (float)$variantRow['wholesale_value'];
}
$variantWholesaleValueText = $variantWholesaleValue >= 100000
    ? ('₹' . number_format($variantWholesaleValue / 100000, 2) . ' Lakhs')
    : ('₹' . number_format($variantWholesaleValue, 2));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Variants Matrix — DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/products/assets/css/wordpress-style.css?v=<?php echo time(); ?>">
    <style>
    .dt-kpi-card {
        background: #fff;
        border: 1px solid rgba(212,175,55,0.4);
        border-radius: 8px;
        padding: 12px 16px;
        display: flex;
        align-items: center;
        gap: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
        transition: all 0.2s ease;
    }
    .dt-kpi-card:hover {
        border-color: #D4AF37;
        box-shadow: 0 4px 12px rgba(212,175,55,0.15);
        transform: translateY(-1px);
    }
    .dt-color-dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        border: 1px solid rgba(0,0,0,0.2);
        display: inline-block;
    }
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 16px 20px;">

            <!-- 1. Header Toolbar with Luxury Gold Buttons -->
            <div class="wp-heading-wrap" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    <h1 class="wp-heading-inline" style="font-size:22px; font-weight:800; color:#181512; margin:0;">Variant &amp; SKU Matrix</h1>
                    <span class="adm-badge gold" style="font-weight:700; font-size:11px; padding:3px 8px;">Live catalogue</span>
                </div>

                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <a href="/admin/products/" class="wp-button" style="height:32px; padding:0 12px; display:inline-flex; align-items:center; gap:5px; font-size:12px; font-weight:700; text-decoration:none; background:#FAF5E8; border:1px solid #D4AF37; color:#8A681F;">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#8A681F" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>All Products (<?php echo number_format(count($allCatalog)); ?>)</span>
                    </a>
                    <a href="/admin/products/attributes/" class="wp-button" style="height:32px; padding:0 12px; display:inline-flex; align-items:center; gap:5px; font-size:12px; font-weight:700; text-decoration:none; background:#EFF6FF; border:1px solid #93C5FD; color:#1D4ED8;">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#1D4ED8" stroke-width="2.2"><path d="M4 21v-7m0-4V3m8 18v-9m0-4V3m8 18v-5m0-4V3M1 14h6m2-6h6m2 8h6"></path></svg>
                        <span>Attributes Studio</span>
                    </a>
                </div>
            </div>

            <!-- 2. B2B Wholesale KPI Metrics Ribbon -->
            <div class="dt-kpi-ribbon">
                <div class="dt-kpi-card">
                    <div style="width:36px; height:36px; border-radius:6px; background:#FAF5E8; border:1px solid #D4AF37; display:flex; align-items:center; justify-content:center; color:#8A681F;">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                    </div>
                    <div>
                        <div style="font-size:11px; color:#646970; font-weight:600;">ACTIVE VARIANT COMBOS</div>
                        <div style="font-size:17px; font-weight:800; color:#181512;"><?php echo count($variants_matrix); ?> Combinations</div>
                    </div>
                </div>

                <div class="dt-kpi-card">
                    <div style="width:36px; height:36px; border-radius:6px; background:#DCFCE7; border:1px solid #86EFAC; display:flex; align-items:center; justify-content:center; color:#15803D;">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                    </div>
                    <div>
                        <div style="font-size:11px; color:#646970; font-weight:600;">ACTIVE VARIANT STOCK</div>
                        <div style="font-size:17px; font-weight:800; color:#15803D;"><?= number_format($variantStockTotal) ?> Units</div>
                    </div>
                </div>

                <div class="dt-kpi-card">
                    <div style="width:36px; height:36px; border-radius:6px; background:#EFF6FF; border:1px solid #93C5FD; display:flex; align-items:center; justify-content:center; color:#1D4ED8;">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                    </div>
                    <div>
                        <div style="font-size:11px; color:#646970; font-weight:600;">B2B STOCK VALUE (PRICED ONLY)</div>
                        <div style="font-size:17px; font-weight:800; color:#1D4ED8;">
                            <?= htmlspecialchars($variantWholesaleValueText) ?>
                            <?php if ($variantUnpricedStockCount > 0): ?><small style="display:block; font-size:10px; color:#64748B; font-weight:600;"><?= number_format($variantUnpricedStockCount) ?> stocked variant(s) have no wholesale price</small><?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="dt-kpi-card">
                    <div style="width:36px; height:36px; border-radius:6px; background:#FEF3C7; border:1px solid #FCD34D; display:flex; align-items:center; justify-content:center; color:#B45309;">
                        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                    </div>
                    <div>
                        <div style="font-size:11px; color:#646970; font-weight:600;">LOW STOCK REORDERS</div>
                        <div style="font-size:17px; font-weight:800; color:#B45309;"><?= number_format($variantLowStockCount) ?> Variants</div>
                    </div>
                </div>
            </div>

            <!-- 3. Top Toolbar: Bulk Actions & Rule-Compliant Search Input -->
            <div class="wp-tablenav" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-bottom:12px;">
                <div class="wp-tablenav-actions" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <select class="wp-select" id="variantBulkActionSelect" style="height:34px; font-size:12px; min-width:140px;">
                        <option value="">Bulk actions</option>
                        <option value="refresh">Reload variant data</option>
                        <option value="export">Export variant CSV</option>
                    </select>
                    <button type="button" class="wp-button" onclick="handleVariantBulkAction()" style="height:34px; font-size:12px; font-weight:700; padding:0 12px; background:#FAF5E8; border:1px solid #D4AF37; color:#8A681F;">Apply</button>
                </div>

                <!-- Mandatory Left-Aligned Search Icon with 1-Tap Clear Button -->
                <div class="wp-search-box" style="display:flex; align-items:center; gap:6px;">
                    <div style="position:relative; display:inline-flex; align-items:center;">
                        <input type="text" id="variantSearchInput" class="wp-search-input" placeholder="Search variant SKU, color..." style="height:34px; padding-left:12px; padding-right:28px; width:240px; font-size:12px; border:1px solid #c3c4c7; border-radius:4px; outline:none;" oninput="searchVariants(this.value); toggleVariantSearchClearBtn(this.value)">
                        <span id="variantSearchClearBtn" onclick="clearVariantSearch()" style="position:absolute; right:8px; cursor:pointer; color:#8c8f94; display:none; align-items:center; justify-content:center;" title="Clear search"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></span>
                    </div>
                    <button type="button" class="wp-button primary" onclick="searchVariants(document.getElementById('variantSearchInput').value)" style="height:34px; font-size:12px; font-weight:800; padding:0 14px; background:linear-gradient(135deg, #B8860B 0%, #D4AF37 50%, #E6CA65 100%); color:#111827; border:1px solid #8A681F;">Search</button>
                </div>
            </div>

            <!-- 4. High-Craft Variants Table Card -->
            <?php if ($variantLoadError): ?>
            <div role="status" style="margin-bottom:10px; padding:10px 12px; border:1px solid #FCA5A5; border-radius:6px; background:#FEF2F2; color:#991B1B; font-size:12px;">
                Variant records could not be loaded. The list and totals are unavailable until the database responds.
            </div>
            <?php elseif (!$variants_matrix): ?>
            <div role="status" style="margin-bottom:10px; padding:10px 12px; border:1px solid #D4AF37; border-radius:6px; background:#FAF5E8; color:#5A4210; font-size:12px;">
                No active variants are saved yet. Add colour or size options to a product to populate this list.
            </div>
            <?php endif; ?>
            <div class="wp-table-card" style="background:#fff; border:1px solid #c3c4c7; border-radius:6px; overflow:hidden; box-shadow:0 1px 3px rgba(0,0,0,0.05);">
                <table class="wp-list-table" id="variantsTable" style="width:100%; border-collapse:collapse;">
                    <thead>
                        <tr style="background:#f6f7f7; border-bottom:1px solid #c3c4c7;">
                            <th style="width: 36px; text-align: center; padding:10px 8px;">
                                <input type="checkbox" onchange="toggleSelectAllVariants(this)" style="cursor:pointer; width:15px; height:15px;">
                            </th>
                            <th style="width: 44px; padding:10px 8px;">Image</th>
                            <th style="padding:10px 12px;">Master Product</th>
                            <th style="padding:10px 10px;">Variant SKU</th>
                            <th style="padding:10px 10px;">Color &amp; Size</th>
                            <th style="padding:10px 10px;">Retail Price</th>
                            <th style="padding:10px 10px;">Wholesale (B2B)</th>
                            <th style="padding:10px 10px;">Stock</th>
                            <th style="padding:10px 10px;">Status</th>
                            <th style="width: 120px; text-align: right; padding:10px 12px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="variantsTableBody">
                        <?php foreach($variants_matrix as $v): ?>
                        <tr id="variant-row-<?= (int)$v['id'] ?>" style="border-bottom:1px solid #f0f0f1; transition:background 0.15s;" onmouseover="this.style.background='#FDFBF7'" onmouseout="this.style.background='transparent'">
                            <td style="text-align: center; padding:10px 8px;">
                                <input type="checkbox" class="variant-row-check" value="<?= (int)$v['id'] ?>" style="cursor:pointer; width:15px; height:15px;">
                            </td>
                            <td style="padding:8px 8px;">
                                <img src="<?php echo htmlspecialchars($v['img']); ?>" onerror="this.src='<?php echo ProductCatalog::NO_IMAGE; ?>';" style="width:38px; height:38px; object-fit:cover; border-radius:4px; border:1px solid #D4AF37; display:block;">
                            </td>
                            <td style="padding:10px 12px;">
                                <a href="/admin/products/edit.php?id=<?php echo (int)$v['parent_id']; ?>" style="font-size:13px; font-weight:700; color:#181512; text-decoration:none;">
                                    <?php echo htmlspecialchars($v['parent_name']); ?>
                                </a>
                            </td>
                            <td style="padding:10px 10px;">
                                <code style="font-size:11.5px; background:#f0f0f1; padding:2px 6px; border-radius:3px; font-weight:700; color:#8A681F;"><?php echo htmlspecialchars($v['sku']); ?></code>
                            </td>
                            <td style="padding:10px 10px;">
                                <div style="display:flex; align-items:center; gap:6px;">
                                    <span class="dt-color-dot" style="background:<?php echo $v['color_hex']; ?>;"></span>
                                    <strong style="font-size:12px; color:#181512;"><?php echo htmlspecialchars($v['color']); ?></strong>
                                </div>
                                <span style="font-size:11px; color:#646970;"><?php echo htmlspecialchars($v['size']); ?></span>
                            </td>
                            <td style="padding:10px 10px;">
                                <strong style="font-size:13px; color:#181512;"><?php echo htmlspecialchars($v['retail']); ?></strong>
                            </td>
                            <td style="padding:10px 10px;">
                                <strong style="font-size:13px; color:#8A681F;"><?php echo htmlspecialchars($v['wholesale']); ?>/pc</strong>
                            </td>
                            <td style="padding:10px 10px;">
                                <strong style="font-size:12.5px; color:<?php echo (int)$v['stock'] > 0 ? '#15803D' : '#DC2626'; ?>;"><?php echo (int)$v['stock']; ?> units</strong>
                            </td>
                            <td style="padding:10px 10px;">
                                <?php if($v['status'] === 'In Stock'): ?>
                                <span class="adm-badge" style="background:#DCFCE7; color:#15803D; font-weight:700; font-size:11px; padding:3px 8px; border-radius:12px; display:inline-flex; align-items:center; gap:4px;">
                                    <svg viewBox="0 0 24 24" width="10" height="10" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
                                    In Stock
                                </span>
                                <?php elseif($v['status'] === 'Low Stock'): ?>
                                <span class="adm-badge" style="background:#FEF2F2; color:#DC2626; font-weight:700; font-size:11px; padding:3px 8px; border-radius:12px; display:inline-flex; align-items:center; gap:4px;">
                                    <svg viewBox="0 0 24 24" width="10" height="10" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
                                    Low Stock
                                </span>
                                <?php else: ?>
                                <span class="adm-badge" style="background:#FEF2F2; color:#DC2626; font-weight:700; font-size:11px; padding:3px 8px; border-radius:12px; display:inline-flex; align-items:center; gap:4px;">
                                    <svg viewBox="0 0 24 24" width="10" height="10" fill="currentColor"><circle cx="12" cy="12" r="10"/></svg>
                                    Out of Stock
                                </span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:10px 12px; text-align:right;">
                                <a href="/admin/products/edit.php?id=<?php echo (int)$v['parent_id']; ?>#variations" class="wp-button" style="height:26px; font-size:11px; padding:0 8px; background:#FAF5E8; border:1px solid #D4AF37; color:#8A681F; font-weight:700; text-decoration:none;">
                                    Edit Variant
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$variants_matrix): ?>
                        <tr><td colspan="10" style="padding:20px; text-align:center; color:#64748B;">No variant rows to display.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </main>
        <?php include_once __DIR__ . '/../../includes/adminfooter.php'; ?>
    </div>
</div>

<script>
function toggleVariantSearchClearBtn(val) {
    const btn = document.getElementById('variantSearchClearBtn');
    if (btn) btn.style.display = val.length > 0 ? 'inline' : 'none';
}

function clearVariantSearch() {
    const input = document.getElementById('variantSearchInput');
    if (input) {
        input.value = '';
        toggleVariantSearchClearBtn('');
        searchVariants('');
        input.focus();
    }
}

function searchVariants(q) {
    const rows = document.querySelectorAll('#variantsTableBody tr');
    const term = (q || '').toLowerCase().trim();
    rows.forEach(r => {
        const txt = r.textContent.toLowerCase();
        r.style.display = txt.includes(term) ? '' : 'none';
    });
}

function toggleSelectAllVariants(master) {
    const checks = document.querySelectorAll('.variant-row-check');
    checks.forEach(c => c.checked = master.checked);
}

function handleVariantBulkAction() {
    const action = document.getElementById('variantBulkActionSelect')?.value;
    if (!action) return;
    if (action === 'refresh') {
        window.location.reload();
        return;
    }
    const selected = Array.from(document.querySelectorAll('.variant-row-check:checked')).map(c => c.value);
    if (selected.length === 0) {
        if (typeof window.showToast === 'function') window.showToast('Select at least one variant');
        return;
    }
    if (action === 'export') {
        window.dtDownloadCsv('/api/variants.php?action=export&ids=' + encodeURIComponent(selected.join(',')), 'dtbrand-variants.csv');
        return;
    }
}
</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
