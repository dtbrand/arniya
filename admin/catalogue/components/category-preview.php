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
 * category-preview.php — Storefront preview using saved categories and public products.
 */
$previewCategories = [];
$previewProducts = [];
$previewLoadError = false;
try {
    $previewCategories = \DTBrand\ProductCatalog::getCategoriesWithDetails(false);
    $previewProducts = \DTBrand\ProductCatalog::getAll(false);
} catch (\Throwable $e) {
    $previewLoadError = true;
}
$previewCategoryId = isset($_GET['preview_category_id']) && preg_match('/^[1-9][0-9]{0,9}$/D', (string)$_GET['preview_category_id'])
    ? (int)$_GET['preview_category_id'] : 0;
$previewCategory = null;
foreach ($previewCategories as $candidate) {
    if ((int)($candidate['id'] ?? 0) === $previewCategoryId) {
        $previewCategory = $candidate;
        break;
    }
}
if ($previewCategory === null && $previewCategories) {
    $previewCategory = $previewCategories[0];
    $previewCategoryId = (int)($previewCategory['id'] ?? 0);
}
$previewNameToId = [];
foreach ($previewCategories as $candidate) {
    $candidateName = strtolower(trim((string)($candidate['name'] ?? '')));
    if ($candidateName !== '' && !isset($previewNameToId[$candidateName])) {
        $previewNameToId[$candidateName] = (int)($candidate['id'] ?? 0);
    }
}
$previewCategoryProducts = [];
if ($previewCategory !== null) {
    foreach ($previewProducts as $product) {
        $productName = strtolower(trim((string)($product['category'] ?? $product['category_name'] ?? '')));
        $resolvedCategoryId = $previewNameToId[$productName] ?? (int)($product['category_id'] ?? 0);
        if ($resolvedCategoryId === $previewCategoryId) {
            $previewCategoryProducts[] = $product;
        }
    }
}
$previewEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$previewIsActive = $previewCategory !== null && strtolower((string)($previewCategory['status'] ?? 'inactive')) === 'active';
?>
<div class="dt-cat-card">
    <div class="dt-cat-card-header" style="flex-wrap:wrap; gap:10px;">
        <h4 class="dt-cat-card-title">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="2" y="3" width="20" height="14" rx="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
            <span>Storefront Preview</span>
        </h4>
        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
            <label for="categoryPreviewSelect" class="sr-only">Preview category</label>
            <select id="categoryPreviewSelect" class="wp-select" style="height:28px; font-size:11.5px; min-width:190px;" <?= !$previewCategories ? 'disabled' : '' ?>>
                <?php foreach ($previewCategories as $option): ?>
                    <option value="<?= (int)$option['id'] ?>" <?= (int)$option['id'] === $previewCategoryId ? 'selected' : '' ?>><?= $previewEscape($option['name'] ?? 'Category') ?></option>
                <?php endforeach; ?>
            </select>
            <button type="button" class="dt-btn-action-sm pale-gold" data-preview-width="1440" aria-pressed="true" style="height:28px; font-size:11px;">Desktop</button>
            <button type="button" class="dt-btn-action-sm pale-gold" data-preview-width="768" aria-pressed="false" style="height:28px; font-size:11px;">Tablet</button>
            <button type="button" class="dt-btn-action-sm pale-gold" data-preview-width="375" aria-pressed="false" style="height:28px; font-size:11px;">Mobile</button>
        </div>
    </div>

    <div style="padding:16px; background:#f8fafc; border-bottom:1px solid #e2e8f0; overflow-x:auto;">
        <?php if ($previewCategory === null): ?>
            <div role="status" style="padding:24px; text-align:center; color:#64748b;"><?= $previewLoadError ? 'Category preview data is unavailable. Check the database connection.' : 'No saved categories are available to preview.' ?></div>
        <?php else: ?>
        <div id="categoryPreviewViewport" style="width:100%; max-width:1440px; margin:0 auto; transition:max-width .2s ease;">
            <?php $previewBanner = trim((string)($previewCategory['banner_image'] ?? '')); ?>
            <section style="position:relative; min-height:150px; padding:24px; margin-bottom:16px; border-radius:8px; overflow:hidden; background:linear-gradient(135deg, #181512, #3b3025);">
                <?php if ($previewBanner !== ''): ?><img src="<?= $previewEscape($previewBanner) ?>" alt="" onerror="this.remove();" style="position:absolute; inset:0; width:100%; height:100%; object-fit:cover; z-index:0;"><?php endif; ?>
                <div aria-hidden="true" style="position:absolute; inset:0; background:linear-gradient(90deg, rgba(17,24,39,.82), rgba(17,24,39,.22)); z-index:1;"></div>
                <div style="position:relative; z-index:2;">
                <span class="dt-badge <?= $previewIsActive ? 'green' : 'red' ?>"><?= $previewIsActive ? 'Active on storefront' : 'Inactive category' ?></span>
                <h2 style="font-family:'Cinzel',serif; font-size:22px; font-weight:800; color:#FAF5E8; margin:12px 0 6px;"><?= $previewEscape($previewCategory['name'] ?? '') ?></h2>
                <?php if (trim((string)($previewCategory['description'] ?? '')) !== ''): ?><p style="font-size:12.5px; color:#FAF5E8; max-width:700px; margin:0; line-height:1.5;"><?= nl2br($previewEscape($previewCategory['description'])) ?></p><?php else: ?><p style="font-size:12px; color:#e2e8f0; margin:0;">No category description has been saved.</p><?php endif; ?>
                </div>
            </section>
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(160px, 1fr)); gap:12px;">
                <?php if (!$previewIsActive): ?>
                    <div role="status" style="grid-column:1/-1; background:#fff; border:1px solid #e2e8f0; border-radius:6px; padding:18px; color:#64748b;">This category is inactive, so it is not shown on the public storefront.</div>
                <?php elseif (!$previewCategoryProducts): ?>
                    <div role="status" style="grid-column:1/-1; background:#fff; border:1px solid #e2e8f0; border-radius:6px; padding:18px; color:#64748b;">No publicly available products are assigned to this category.</div>
                <?php else: ?>
                    <?php foreach (array_slice($previewCategoryProducts, 0, 12) as $product):
                        $previewProductId = (int)($product['id'] ?? 0);
                        $previewProductName = (string)($product['title'] ?? $product['name'] ?? 'Product');
                        $previewProductImage = !empty($product['has_photo']) ? (string)($product['image'] ?? '') : \DTBrand\ProductCatalog::NO_IMAGE;
                        $previewPrice = \DTBrand\ProductCatalog::getPriceDisplay($product, 'customer');
                    ?>
                    <article style="background:#fff; border:1px solid #e2e8f0; border-radius:6px; padding:8px; text-align:center;">
                        <a href="/product.php?id=<?= $previewProductId ?>" style="color:inherit; text-decoration:none;">
                            <img src="<?= $previewEscape($previewProductImage) ?>" alt="<?= $previewEscape($previewProductName) ?>" loading="lazy" onerror="this.onerror=null;this.src='/assets/images/no-image.svg';" style="width:100%; height:150px; object-fit:cover; border-radius:4px; margin-bottom:6px;">
                            <div style="font-size:11.5px; font-weight:700; color:#181512;"><?= $previewEscape($previewProductName) ?></div>
                        </a>
                        <div style="font-size:12px; font-weight:800; color:#15803D; margin-top:5px;">
                            <?= !empty($previewPrice['is_purchasable']) && (float)($previewPrice['effective_price'] ?? 0) > 0 ? '₹' . number_format((float)$previewPrice['effective_price']) : $previewEscape($previewPrice['price_label'] ?? 'Contact for pricing') ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if ($previewIsActive): ?><div style="margin-top:12px;"><a href="/shop.php?category_slug=<?= rawurlencode((string)($previewCategory['slug'] ?? '')) ?>" target="_blank" rel="noopener" class="dt-btn-action-sm pale-gold" style="height:30px; padding:0 12px; text-decoration:none;">Open category storefront</a></div><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<script>
(function () {
    var selector = document.getElementById('categoryPreviewSelect');
    var viewport = document.getElementById('categoryPreviewViewport');
    if (selector) selector.addEventListener('change', function () {
        var url = new URL(window.location.href);
        url.searchParams.set('preview_category_id', selector.value);
        window.location.assign(url.toString());
    });
    document.querySelectorAll('[data-preview-width]').forEach(function (button) {
        button.addEventListener('click', function () {
            if (!viewport) return;
            var width = Number(button.dataset.previewWidth);
            if (![375, 768, 1440].includes(width)) return;
            viewport.style.maxWidth = width + 'px';
            document.querySelectorAll('[data-preview-width]').forEach(function (other) {
                other.setAttribute('aria-pressed', other === button ? 'true' : 'false');
            });
        });
    });
})();
</script>
