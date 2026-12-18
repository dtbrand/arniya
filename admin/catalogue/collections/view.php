<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/Database.php';

$page_title = 'Collection Details';
$active_nav = 'catalogue';
$active_subnav = 'collections';
$collectionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$collection = null;
$collectionLoadError = false;
$collectionDb = \DTBrand\Database::getConnection();
if ($collectionId > 0 && $collectionDb !== null && !\DTBrand\Database::isMockMode()) {
    try {
        $stmt = $collectionDb->prepare('SELECT id, title, slug, tagline, image_url, badge, display_order, is_active, product_ids_json FROM curated_collections WHERE id = ? LIMIT 1');
        $stmt->execute([$collectionId]);
        $collection = $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
    } catch (\Throwable $e) {
        $collectionLoadError = true;
    }
}
if (!$collection) {
    http_response_code($collectionLoadError ? 503 : 404);
}
$collectionEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$collectionProductIds = $collection ? json_decode((string)($collection['product_ids_json'] ?? '[]'), true) : [];
$collectionProductIds = is_array($collectionProductIds) ? array_values(array_unique(array_filter(array_map('intval', $collectionProductIds), static fn(int $id): bool => $id > 0))) : [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $collection ? 'Collection: ' . $collectionEscape($collection['title']) : 'Collection unavailable' ?> — DT Brand's Catalogue</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css">
    <link rel="stylesheet" href="/admin/products/assets/css/wordpress-style.css">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/catalogue.css">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/collections.css">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding:14px 18px; width:100%; max-width:100%; box-sizing:border-box;">
            <?php if (!$collection): ?>
                <section class="dt-cat-card" style="padding:20px;">
                    <h1 style="font-size:20px; color:#181512;"><?= $collectionLoadError ? 'Collection data unavailable' : 'Collection not found' ?></h1>
                    <p style="color:#64748b;"><?= $collectionLoadError ? 'The collection could not be loaded. Check the database connection.' : 'No saved collection matches this ID.' ?></p>
                    <a href="/admin/catalogue/collections/" class="dt-btn-action-sm pale-gold">Back to Collections</a>
                </section>
            <?php else: ?>
                <?php
                    $collectionActive = (int)($collection['is_active'] ?? 0) === 1;
                    $collectionBadge = trim((string)($collection['badge'] ?? ''));
                    $collectionImage = trim((string)($collection['image_url'] ?? ''));
                ?>
                <div class="wp-heading-wrap" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                    <div style="display:flex; align-items:center; gap:12px;">
                        <?php if ($collectionImage !== ''): ?><img src="<?= $collectionEscape($collectionImage) ?>" alt="" onerror="this.src='/assets/images/no-image.svg';" style="width:48px; height:48px; border-radius:6px; object-fit:cover; border:1px solid #D4AF37;"><?php endif; ?>
                        <div>
                            <h1 class="wp-heading-inline" style="font-size:20px; font-weight:800; color:#181512; margin:0;"><?= $collectionEscape($collection['title']) ?></h1>
                            <div style="font-size:11.5px; color:#64748b; margin-top:2px;">Slug: <code><?= $collectionEscape($collection['slug']) ?></code> · <?= count($collectionProductIds) ?> assigned products</div>
                        </div>
                    </div>
                    <div style="display:flex; gap:6px;">
                        <a href="/admin/catalogue/collections/edit.php?id=<?= (int)$collection['id'] ?>" class="dt-btn-action-sm gold">Edit Collection</a>
                        <a href="/admin/catalogue/collections/" class="dt-btn-action-sm pale-gold">Back to Collections</a>
                    </div>
                </div>
                <section class="dt-cat-card" style="padding:18px;">
                    <h2 style="font-size:15px; color:#181512; margin:0 0 12px;">Saved collection details</h2>
                    <dl style="display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:14px; margin:0;">
                        <div><dt style="color:#64748b; font-size:11px;">STATUS</dt><dd style="margin:4px 0 0;"><span class="dt-badge <?= $collectionActive ? 'green' : 'red' ?>"><?= $collectionActive ? 'Active' : 'Inactive' ?></span></dd></div>
                        <div><dt style="color:#64748b; font-size:11px;">BADGE</dt><dd style="margin:4px 0 0;"><?= $collectionBadge !== '' ? $collectionEscape($collectionBadge) : '—' ?></dd></div>
                        <div><dt style="color:#64748b; font-size:11px;">DISPLAY ORDER</dt><dd style="margin:4px 0 0;"><?= (int)($collection['display_order'] ?? 0) ?></dd></div>
                        <div><dt style="color:#64748b; font-size:11px;">ASSIGNED PRODUCTS</dt><dd style="margin:4px 0 0;"><?= count($collectionProductIds) ?></dd></div>
                    </dl>
                    <?php if (!empty($collection['tagline'])): ?><p style="margin:16px 0 0; color:#334155;"><?= nl2br($collectionEscape($collection['tagline'])) ?></p><?php endif; ?>
                    <?php if (!$collectionProductIds): ?><p style="margin:16px 0 0; color:#64748b;">No product IDs are assigned to this collection.</p><?php endif; ?>
                </section>
            <?php endif; ?>
        </main>
        <?php include_once __DIR__ . '/../../includes/adminfooter.php'; ?>
    </div>
</div>
</body>
</html>
