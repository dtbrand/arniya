<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * collections/edit.php — Edit Collection
 * DT Brand's & Jai Hanuman Tex
 */
$page_title = "Edit Collection";
$active_nav = "catalogue";
$active_subnav = "collections";
$collectionId = 0;
$collection = [];
$collectionFormError = '';
require_once __DIR__ . '/form-handler.php';
if (!$collection && $collectionId > 0 && $collectionFormError === '') {
    header('Location: /admin/catalogue/collections/');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Collection: <?php echo htmlspecialchars($collection['title']); ?> — DT Brand's</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/products/assets/css/wordpress-style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/catalogue.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/categories.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/collections.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 14px 18px; width: 100%; max-width: 100%; box-sizing: border-box;">
            
            <div class="wp-heading-wrap" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div>
                    <h1 class="wp-heading-inline" style="font-size:20px; font-weight:800; color:#181512; margin:0;"><?= $collectionId > 0 ? 'Edit Collection' : 'Create Collection' ?><?= !empty($collection['title']) ? ': ' . htmlspecialchars((string)$collection['title'], ENT_QUOTES, 'UTF-8') : '' ?></h1>
                    <p style="font-size:12px; color:#64748b; margin:2px 0 0 0;">Manage products and promotional schedule for this curated collection.</p>
                </div>
                <div style="display:flex; gap:6px;">
                    <?php if ($collectionId > 0): ?><a href="/admin/catalogue/collections/view.php?id=<?php echo (int)$collectionId; ?>" class="dt-btn-action-sm pale-gold" style="height:30px; padding:0 12px; font-size:11.5px;">View Details</a><?php endif; ?>
                    <a href="/admin/catalogue/collections/" class="dt-btn-action-sm pale-gold" style="height:30px; padding:0 10px; font-size:11.5px;">Back to Collections</a>
                </div>
            </div>

            <?php include_once __DIR__ . '/../components/collection-form.php'; ?>

        </main>
        <?php include_once __DIR__ . '/../../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/catalogue/assets/js/catalogue.js?v=<?php echo time(); ?>"></script>
<script src="/admin/catalogue/assets/js/categories.js?v=<?php echo time(); ?>"></script>
<script src="/admin/catalogue/assets/js/collections.js?v=<?php echo time(); ?>"></script>
</body>
</html>
