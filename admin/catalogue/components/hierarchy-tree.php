<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/ProductCatalog.php';

/**
 * hierarchy-tree.php — Database-backed category and subcategory overview.
 */
$hierarchyCategories = \DTBrand\ProductCatalog::getCategoriesWithDetails(false);
$hierarchySubcategories = \DTBrand\ProductCatalog::getSubcategories(0, false);
$subcategoriesByParent = [];
foreach ($hierarchySubcategories as $hierarchySubcategory) {
    $parentId = (int)($hierarchySubcategory['category_id'] ?? 0);
    $subcategoriesByParent[$parentId][] = $hierarchySubcategory;
}
$treeEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<div class="dt-tree-container">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px; padding-bottom:10px; border-bottom:1px solid #e2e8f0; flex-wrap:wrap; gap:8px;">
        <div>
            <h3 style="font-size:14px; font-weight:800; color:#181512; margin:0;">Category Hierarchy</h3>
            <p style="font-size:11.5px; color:#64748b; margin:2px 0 0 0;">Saved categories, subcategory relationships, statuses, and product counts.</p>
        </div>
    </div>

    <?php if (!$hierarchyCategories): ?>
        <div class="dt-tree-empty" style="padding:24px; text-align:center; color:#64748b;">No categories are available yet. Add a category to see the hierarchy.</div>
    <?php else: ?>
    <ul class="dt-tree-root">
        <?php foreach ($hierarchyCategories as $category):
            $categoryId = (int)($category['id'] ?? 0);
            $categoryName = (string)($category['name'] ?? 'Unnamed category');
            $categoryStatus = strtolower((string)($category['status'] ?? 'inactive')) === 'active' ? 'Active' : 'Inactive';
            $categoryImage = !empty($category['has_image']) ? (string)($category['image'] ?? '') : '';
            $children = $subcategoriesByParent[$categoryId] ?? [];
            $childrenId = 'children-category-' . $categoryId;
        ?>
        <li class="dt-tree-node" id="node-category-<?= $categoryId ?>" data-cat-id="<?= $categoryId ?>">
            <div class="dt-tree-item level-0">
                <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                    <?php if ($children): ?>
                    <button type="button" class="dt-tree-toggle" aria-expanded="true" aria-controls="<?= $childrenId ?>" onclick="window.DT_HIERARCHY.toggleNode(this, '<?= $childrenId ?>')">−</button>
                    <?php endif; ?>
                    <?php if ($categoryImage !== ''): ?>
                    <img src="<?= $treeEscape($categoryImage) ?>" alt="" onerror="this.src='/assets/images/no-image.svg';" style="width:26px; height:26px; border-radius:4px; object-fit:cover;">
                    <?php endif; ?>
                    <div>
                        <a href="/admin/catalogue/categories/view.php?id=<?= $categoryId ?>" style="color:#181512; text-decoration:none; font-size:12.5px; font-weight:700;"><?= $treeEscape($categoryName) ?></a>
                    </div>
                </div>
                <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                    <span class="dt-badge green"><?= (int)($category['products_count'] ?? 0) ?> products</span>
                    <span class="dt-badge <?= $categoryStatus === 'Active' ? 'blue' : 'red' ?>"><?= $categoryStatus ?></span>
                    <a href="/admin/catalogue/categories/edit.php?id=<?= $categoryId ?>" class="dt-btn-action-sm pale-gold" style="height:24px; padding:0 8px; font-size:11px;">Edit</a>
                </div>
            </div>
            <?php if ($children): ?>
            <ul class="dt-tree-children" id="<?= $childrenId ?>">
                <?php foreach ($children as $subcategory):
                    $subcategoryId = (int)($subcategory['id'] ?? 0);
                    $subcategoryName = (string)($subcategory['name'] ?? 'Unnamed subcategory');
                    $subcategoryStatus = strtolower((string)($subcategory['status'] ?? 'inactive')) === 'active' ? 'Active' : 'Inactive';
                ?>
                <li class="dt-tree-node" id="node-subcategory-<?= $subcategoryId ?>">
                    <div class="dt-tree-item level-1">
                        <div style="display:flex; align-items:center; gap:10px; min-width:0;">
                            <span style="font-weight:600; font-size:12px;"><?= $treeEscape($subcategoryName) ?></span>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <span class="dt-badge <?= $subcategoryStatus === 'Active' ? 'green' : 'red' ?>"><?= $subcategoryStatus ?></span>
                            <a href="/admin/catalogue/subcategories/edit.php?id=<?= $subcategoryId ?>" class="dt-btn-action-sm pale-gold" style="height:22px; padding:0 6px; font-size:10.5px;">Edit</a>
                        </div>
                    </div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
