<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * categories/view.php — Category Deep Details, Analytics & Linked Products
 * DT Brand's & Jai Hanuman Tex
 *
 * The previous revision rendered one of six hard-coded demo categories
 * ("420 SKUs", "24,580 views", "+18.4% growth") regardless of which category
 * id was opened. Every number now comes from the live `categories` and
 * `products` tables; when a metric has no source (page views are not tracked
 * yet) the card says so instead of inventing a figure.
 */
require_once __DIR__ . '/../../../src/Database.php';
require_once __DIR__ . '/../../../src/ProductCatalog.php';

use DTBrand\Database;
use DTBrand\ProductCatalog;

$page_title = "Category Details";
$active_nav = "catalogue";
$active_subnav = "categories";
$rawCategoryId = $_GET['id'] ?? null;
$cat_id = is_string($rawCategoryId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawCategoryId) ? (int)$rawCategoryId : 0;

$cat = null;
$catLoadError = false;
$pdoCat = Database::getConnection();
if ($cat_id <= 0) {
    http_response_code(400);
} elseif ($pdoCat === null || Database::isMockMode()) {
    http_response_code(503);
    $catLoadError = true;
} else {
    try {
        $rows = Database::query('SELECT * FROM categories WHERE id = ? LIMIT 1', [$cat_id]);
        if (!empty($rows)) {
            $cat = $rows[0];
        } else {
            http_response_code(404);
        }
    } catch (\Throwable $e) {
        http_response_code(503);
        $catLoadError = true;
    }
}

// Live product counts for this category — computed, never fabricated.
$catSkuCount = 0;
$catValuation = 0.0;
$catStockUnits = 0;
if ($cat !== null) {
    try {
        $agg = Database::fetchOne(
            'SELECT COUNT(*) AS c, COALESCE(SUM(stock_qty * wholesale_price),0) AS v, COALESCE(SUM(stock_qty),0) AS u
             FROM products p WHERE COALESCE(
                (SELECT MIN(named.id) FROM categories named WHERE LOWER(TRIM(named.name)) = LOWER(TRIM(p.category_name))),
                p.category_id
             ) = ?',
            [$cat_id]
        );
        $catSkuCount = (int)($agg['c'] ?? 0);
        $catValuation = (float)($agg['v'] ?? 0);
        $catStockUnits = (int)($agg['u'] ?? 0);
    } catch (\Throwable $e) {
        // keep zeros
    }
}
$catSubcatCount = 0;
if ($cat !== null) {
    try {
        $sc = Database::fetchOne('SELECT COUNT(*) AS c FROM subcategories WHERE category_id = ?', [$cat_id]);
        $catSubcatCount = (int)($sc['c'] ?? 0);
    } catch (\Throwable $e) {
        // keep zero
    }
}

$valuationTxt = $catValuation >= 100000
    ? ('₹' . number_format($catValuation / 100000, 2) . ' Lakhs')
    : ('₹' . number_format($catValuation, 2));
$catImageUrl = (string)($cat['image'] ?? '');
if ($catImageUrl === '') {
    $catImageUrl = '/assets/images/no-image.svg';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Category Details: <?php echo htmlspecialchars((string)$cat['name']); ?> — DT Brand's</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/products/assets/css/wordpress-style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/catalogue.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/categories.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/merchandising.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 14px 18px; width: 100%; max-width: 100%; box-sizing: border-box;">
            <?php if ($cat === null): ?>
            <section class="dt-cat-card" style="padding:20px;">
                <h1 style="font-size:20px; color:#181512;"><?= $catLoadError ? 'Category data unavailable' : 'Category not found' ?></h1>
                <p style="color:#64748b;"><?= $catLoadError ? 'The category could not be loaded. Check the database connection.' : ($cat_id <= 0 ? 'A valid category ID is required.' : 'No saved category matches this ID.') ?></p>
                <a href="/admin/catalogue/categories/" class="dt-btn-action-sm pale-gold">Back to Categories</a>
            </section>
            <?php else: ?>

            <div class="wp-heading-wrap" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div style="display:flex; align-items:center; gap:12px;">
                    <img src="<?php echo htmlspecialchars($catImageUrl); ?>" onerror="this.onerror=null; this.src='/assets/images/no-image.svg';" style="width:48px; height:48px; border-radius:6px; object-fit:cover; border:1px solid #D4AF37;">
                    <div>
                        <h1 class="wp-heading-inline" style="font-size:20px; font-weight:800; color:#181512; margin:0;"><?php echo htmlspecialchars((string)$cat['name']); ?></h1>
                        <div style="font-size:11.5px; color:#64748b; margin-top:2px;">Slug: <code>/shop/<?php echo htmlspecialchars((string)$cat['slug'], ENT_QUOTES, 'UTF-8'); ?></code> • <?php echo (int)$catSkuCount ?> linked products</div>
                    </div>
                </div>
                <div style="display:flex; gap:6px;">
                    <a href="/admin/catalogue/categories/edit.php?id=<?php echo (int)$cat_id; ?>" class="dt-btn-action-sm gold" style="height:30px; padding:0 12px; font-size:11.5px;">Edit Category</a>
                    <a href="/admin/catalogue/categories/" class="dt-btn-action-sm pale-gold" style="height:30px; padding:0 10px; font-size:11.5px;">Back to Categories</a>
                </div>
            </div>

            <!-- Mini KPI Cards for Category -->
            <div class="dt-cat-kpi-grid">
                <div class="dt-cat-kpi-card">
                    <div class="dt-cat-kpi-meta">
                        <div class="dt-cat-kpi-label">LINKED PRODUCTS</div>
                        <div class="dt-cat-kpi-val"><?php echo (int)$catSkuCount ?> SKUs</div>
                        <div class="dt-cat-kpi-sub" style="color:#15803D;"><?php echo (int)$catStockUnits ?> units in stock</div>
                    </div>
                </div>
                <div class="dt-cat-kpi-card">
                    <div class="dt-cat-kpi-meta">
                        <div class="dt-cat-kpi-label">SUBCATEGORIES</div>
                        <div class="dt-cat-kpi-val"><?php echo (int)$catSubcatCount ?></div>
                        <div class="dt-cat-kpi-sub" style="color:#1D4ED8;">live rows in subcategories table</div>
                    </div>
                </div>
                <div class="dt-cat-kpi-card">
                    <div class="dt-cat-kpi-meta">
                        <div class="dt-cat-kpi-label">CATEGORY VALUATION</div>
                        <div class="dt-cat-kpi-val"><?php echo htmlspecialchars($valuationTxt); ?></div>
                        <div class="dt-cat-kpi-sub" style="color:#8A681F;">stock × wholesale price</div>
                    </div>
                </div>
                <div class="dt-cat-kpi-card">
                    <div class="dt-cat-kpi-meta">
                        <div class="dt-cat-kpi-label">PAGE VIEWS (30 DAYS)</div>
                        <div class="dt-cat-kpi-val">—</div>
                        <div class="dt-cat-kpi-sub" style="color:#64748B;">view tracking not yet wired (see AI/KNOWN_ISSUES.md)</div>
                    </div>
                </div>
            </div>

            <!-- Linked Merchandising Section -->
            <?php
            $cat_name = (string)$cat['name'];
            include_once __DIR__ . '/../components/merchandising-panel.php';
            ?>

            <!-- SEO Preview Section -->
            <?php include_once __DIR__ . '/../components/seo-panel.php'; ?>

            <?php endif; ?>
        </main>
        <?php include_once __DIR__ . '/../../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/catalogue/assets/js/catalogue.js?v=<?php echo time(); ?>"></script>
<script src="/admin/catalogue/assets/js/categories.js?v=<?php echo time(); ?>"></script>
</body>
</html>
