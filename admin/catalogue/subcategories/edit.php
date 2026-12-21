<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * subcategories/edit.php — Edit Subcategory
 * DT Brand's & Jai Hanuman Tex
 */
$page_title = "Edit Subcategory";
$active_nav = "catalogue";
$active_subnav = "subcategories";

require_once __DIR__ . '/../../../src/Database.php';
require_once __DIR__ . '/../../../src/AdminInput.php';
use DTBrand\AdminInput;
$subcat_id = AdminInput::positiveIdFromQuery($_GET, 'id') ?? 0;
$subcategory_data = [];
$subcategory_form_error = '';
if ($subcat_id > 0 && \DTBrand\Database::getConnection() !== null && !\DTBrand\Database::isMockMode()) {
    try {
        $loadedSubcategory = \DTBrand\Database::fetchOne('SELECT id, name, category_id, description, status FROM subcategories WHERE id = ? LIMIT 1', [$subcat_id]);
        if ($loadedSubcategory) $subcategory_data = $loadedSubcategory;
        else { http_response_code(404); $subcategory_form_error = 'No saved subcategory matches this ID.'; }
    } catch (\Throwable $e) {
        http_response_code(503);
        $subcategory_form_error = 'Subcategory data could not be loaded. Check the database connection.';
    }
} elseif ($subcat_id > 0) {
    http_response_code(503);
    $subcategory_form_error = 'Subcategory storage is unavailable.';
}
if ($subcat_id <= 0) {
    http_response_code(400);
    $subcategory_form_error = 'A valid subcategory ID is required.';
    $subcategory_data = ['id' => 0];
}
if (!$subcategory_data && $subcat_id > 0) $subcategory_data = ['id' => $subcat_id];
$subcategoryHeading = (string)($subcategory_data['name'] ?? 'Subcategory');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Subcategory — DT Brand's Catalogue</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/products/assets/css/wordpress-style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/catalogue.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/categories.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 14px 18px; width: 100%; max-width: 100%; box-sizing: border-box;">
            
            <div class="wp-heading-wrap" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div>
                    <h1 class="wp-heading-inline" style="font-size:20px; font-weight:800; color:#181512; margin:0;">Edit Subcategory: <?php echo htmlspecialchars($subcategoryHeading, ENT_QUOTES, 'UTF-8'); ?></h1>
                    <p style="font-size:12px; color:#64748b; margin:2px 0 0 0;">Update the saved subcategory and its parent category.</p>
                </div>
            </div>

            <?php include_once __DIR__ . '/../components/subcategory-form.php'; ?>

        </main>
        <?php include_once __DIR__ . '/../../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/catalogue/assets/js/catalogue.js?v=<?php echo time(); ?>"></script>
<script src="/admin/catalogue/assets/js/subcategories.js?v=<?php echo time(); ?>"></script>
</body>
</html>
