<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * category-table.php — Category Table Component
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../../src/ProductCatalog.php';
require_once __DIR__ . '/../../../src/Database.php';

use DTBrand\ProductCatalog;
use DTBrand\Database;

$categoriesList = [];
$categoryLoadError = false;
$subcategoryCountsByCategory = [];
$categoryDb = Database::getConnection();
if ($categoryDb === null || Database::isMockMode()) {
    $categoryLoadError = true;
} else {
    try {
        $categoriesList = ProductCatalog::getCategoriesWithDetails(false);
        $subcategoryRows = Database::query('SELECT category_id, COUNT(*) AS subcategory_count FROM subcategories GROUP BY category_id');
        foreach ($subcategoryRows as $subcategoryRow) {
            $subcategoryCountsByCategory[(int)$subcategoryRow['category_id']] = (int)$subcategoryRow['subcategory_count'];
        }
    } catch (\Throwable $e) {
        $categoriesList = [];
        $subcategoryCountsByCategory = [];
        $categoryLoadError = true;
    }
}
$totalCatCount = count($categoriesList);
?>
<div class="dt-cat-card">
    <div class="dt-cat-card-header">
        <h3 class="dt-cat-card-title">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>
            <span>Primary Categories (<?= $totalCatCount ?> Nodes)</span>
        </h3>
        <div style="display:flex; gap:6px; align-items:center;">
            <a href="/admin/catalogue/categories/add.php" class="dt-btn-action-sm gold" style="height:28px; padding:0 12px; font-size:11px;">
                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.8"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                <span>Add Category</span>
            </a>
            <a href="/admin/catalogue/categories/reorder.php" class="dt-btn-action-sm pale-gold" style="height:28px; padding:0 10px; font-size:11px;">
                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2"><polyline points="7 11 12 6 17 11"></polyline><polyline points="17 13 12 18 7 13"></polyline></svg>
                <span>Reorder</span>
            </a>
        </div>
    </div>

    <div class="dt-cat-table-wrap">
        <table class="dt-cat-table" id="catListTable">
            <thead>
                <tr>
                    <th style="width:30px; text-align:center;"><input type="checkbox" onchange="window.DT_CATALOGUE.toggleSelectAll(this, 'cat-row-chk')" style="cursor:pointer;"></th>
                    <th style="width:50px;">Image</th>
                    <th>Category Name</th>
                    <th>Slug</th>
                    <th>Subcategories</th>
                    <th>Products</th>
                    <th>Media</th>
                    <th>Status</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($categoryLoadError): ?>
                    <tr><td colspan="9" style="padding:18px; color:#B45309;">Category data is unavailable. Check the database connection and catalogue tables.</td></tr>
                <?php elseif (!$categoriesList): ?>
                    <tr><td colspan="9" style="padding:18px; color:#64748b;">No categories have been saved yet.</td></tr>
                <?php else: ?>
                <?php foreach ($categoriesList as $idx => $cat): ?>
                    <?php
                    $catId = (int)($cat['id'] ?? ($idx + 1));
                    $catName = (string)($cat['name'] ?? 'Category');
                    $catSlug = (string)($cat['slug'] ?? strtolower(str_replace(' ', '-', $catName)));
                    $catImg = !empty($cat['has_image']) ? (string)($cat['image'] ?? '') : '';
                    
                    // Count real products matching this category
                    $matchingProds = (int)($cat['products_count'] ?? 0);
                    $skuDisplay = $matchingProds > 0 ? "{$matchingProds} SKUs" : "0 SKUs";
                    $catStatus = strtolower((string)($cat['status'] ?? '')) === 'active' ? 'Active' : 'Inactive';
                    $mediaLabel = !empty($cat['banner_image']) ? 'Banner set' : (!empty($cat['has_image']) ? 'Image set' : 'No media');
                    ?>
                    <tr id="cat-row-<?= $catId ?>" data-status="<?= $catStatus === 'Active' ? 'active' : 'inactive' ?>">
                        <td style="text-align:center;"><input type="checkbox" class="cat-row-chk" value="<?= $catId ?>"></td>
                        <td><?php if ($catImg !== ''): ?><img src="<?= htmlspecialchars($catImg, ENT_QUOTES, 'UTF-8') ?>" onerror="this.src='/assets/images/no-image.svg';" style="width:36px; height:36px; border-radius:4px; object-fit:cover; border:1px solid #e2e8f0;"><?php else: ?><span style="color:#64748b;">—</span><?php endif; ?></td>
                        <td>
                            <a href="/admin/catalogue/categories/view.php?id=<?= $catId ?>" style="font-weight:700; color:#181512; text-decoration:none; font-size:12.5px;"><?= htmlspecialchars((string)$catName, ENT_QUOTES, 'UTF-8') ?></a>
                            <div style="font-size:11px; color:#64748b; margin-top:2px;">Catalog category</div>
                        </td>
                        <td><code style="font-size:11px; background:#f1f5f9; padding:2px 5px; border-radius:3px;"><?= htmlspecialchars((string)$catSlug, ENT_QUOTES, 'UTF-8') ?></code></td>
                        <td><span class="dt-badge blue"><?= (int)($subcategoryCountsByCategory[$catId] ?? 0) ?></span></td>
                        <td><strong><?= $skuDisplay ?></strong></td>
                        <td><span class="dt-badge gold"><?= htmlspecialchars($mediaLabel, ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td><span class="dt-badge <?= $catStatus === 'Active' ? 'green' : 'red' ?>"><?= $catStatus ?></span></td>
                        <td style="text-align:right;">
                            <div style="display:inline-flex; gap:4px;">
                                <a href="/admin/catalogue/categories/view.php?id=<?= $catId ?>" class="dt-btn-action-sm pale-gold" style="height:24px; padding:0 8px; font-size:11px;">View</a>
                                <a href="/admin/catalogue/categories/edit.php?id=<?= $catId ?>" class="dt-btn-action-sm pale-gold" style="height:24px; padding:0 8px; font-size:11px;">Edit</a>
                                <button type="button" class="dt-btn-action-sm danger" onclick="window.DT_CATALOGUE.deleteRow(<?php echo htmlspecialchars(json_encode((string)('cat-row-' . (string)$catId), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($catName), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" style="height:24px; padding:0 6px; display:inline-flex; align-items:center; justify-content:center;" title="Delete Category"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Table Footer with Real Statistics -->
    <div class="dt-cat-card-footer" style="padding:10px 14px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; border-top:1px solid #e2e8f0; font-size:11.5px; color:#64748b;">
        <div>Showing <strong><?= $totalCatCount ?></strong> of <strong><?= $totalCatCount ?></strong> Primary Taxonomy Nodes</div>
        <div style="display:flex; gap:8px;">
            <a href="/admin/catalogue/hierarchy.php" class="dt-btn-action-sm pale-gold" style="height:26px; padding:0 10px; font-size:11px;">Open Tree Hierarchy</a>
            <a href="/admin/catalogue/collections.php" class="dt-btn-action-sm gold" style="height:26px; padding:0 10px; font-size:11px;">View Collections</a>
        </div>
    </div>
</div>
