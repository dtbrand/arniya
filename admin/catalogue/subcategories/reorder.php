<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * subcategories/reorder.php — Explain unavailable subcategory ordering
 * DT Brand's & Jai Hanuman Tex
 */
$page_title = "Reorder Subcategories";
$active_nav = "catalogue";
$active_subnav = "subcategories";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reorder Subcategories — DT Brand's Catalogue</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/products/assets/css/wordpress-style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/catalogue.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/hierarchy.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 14px 18px; width: 100%; max-width: 100%; box-sizing: border-box;">
            
            <div class="wp-heading-wrap" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div>
                    <h1 class="wp-heading-inline" style="font-size:20px; font-weight:800; color:#181512; margin:0;">Subcategory ordering</h1>
                    <p style="font-size:12px; color:#64748b; margin:2px 0 0 0;">Custom subcategory ordering is not available in the current database schema.</p>
                </div>
            </div>
            <section class="dt-cat-card" style="padding:18px; max-width:760px;">
                <p style="margin:0 0 12px; color:#334155;">The current schema stores display order for parent categories only. This screen previously sent those parent category IDs to the category reorder API, which could unexpectedly change the main category order.</p>
                <p style="margin:0 0 16px; color:#64748b;">Subcategories are listed alphabetically within each parent category. To add manual ordering safely, the database needs a dedicated subcategory order field and matching admin controls.</p>
                <a href="/admin/catalogue/subcategories/" class="dt-btn-action-sm pale-gold" style="height:34px; padding:0 12px; text-decoration:none;">Back to Subcategories</a>
            </section>

        </main>
        <?php include_once __DIR__ . '/../../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/catalogue/assets/js/catalogue.js?v=<?php echo time(); ?>"></script>
<script src="/admin/catalogue/assets/js/hierarchy.js?v=<?php echo time(); ?>"></script>
</body>
</html>
