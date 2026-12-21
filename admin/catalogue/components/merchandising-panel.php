<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/ProductCatalog.php';
require_once __DIR__ . '/../../../src/Database.php';
require_once __DIR__ . '/../../../src/AdminInput.php';

/**
 * merchandising-panel.php — Products and persisted merchandising preferences.
 */
$merchCategories = \DTBrand\ProductCatalog::getCategoriesWithDetails(false);
$merchCategoryId = isset($cat) && is_array($cat)
    ? (\DTBrand\AdminInput::positiveId($cat['id'] ?? null) ?? 0)
    : (\DTBrand\AdminInput::positiveIdFromQuery($_GET, 'category_id') ?? 0);
$merchCategory = null;
foreach ($merchCategories as $candidate) {
    if ((int)($candidate['id'] ?? 0) === $merchCategoryId) {
        $merchCategory = $candidate;
        break;
    }
}
if (!$merchCategory && $merchCategories) {
    $merchCategory = $merchCategories[0];
    $merchCategoryId = (int)($merchCategory['id'] ?? 0);
}
$merchCategoryName = (string)($merchCategory['name'] ?? '');
$merchProducts = [];
foreach (\DTBrand\ProductCatalog::getAll(true) as $product) {
    $sameCategory = (int)($product['category_id'] ?? 0) === $merchCategoryId;
    if (!$sameCategory && $merchCategoryName !== '') {
        $sameCategory = strcasecmp(trim((string)($product['category'] ?? '')), trim($merchCategoryName)) === 0;
    }
    if ($sameCategory) {
        $merchProducts[] = $product;
    }
}

$merchSettings = [];
$merchDb = \DTBrand\Database::getConnection();
if ($merchDb !== null && !\DTBrand\Database::isMockMode() && $merchCategoryId > 0) {
    try {
        $settingKey = 'merchandising_order_category_' . $merchCategoryId;
        $stmt = $merchDb->prepare('SELECT value FROM settings WHERE key_name = ? LIMIT 1');
        $stmt->execute([$settingKey]);
        $decodedSettings = json_decode((string)$stmt->fetchColumn(), true);
        if (is_array($decodedSettings)) {
            foreach ($decodedSettings as $setting) {
                $productId = (int)($setting['product_id'] ?? 0);
                if ($productId > 0) {
                    $merchSettings[$productId] = $setting;
                }
            }
        }
    } catch (\Throwable $e) {
        $merchSettings = [];
    }
}
usort($merchProducts, static function (array $a, array $b) use ($merchSettings): int {
    $aSetting = $merchSettings[(int)($a['id'] ?? 0)] ?? [];
    $bSetting = $merchSettings[(int)($b['id'] ?? 0)] ?? [];
    $aPinned = !empty($aSetting['pinned']) ? 1 : 0;
    $bPinned = !empty($bSetting['pinned']) ? 1 : 0;
    return ($bPinned <=> $aPinned)
        ?: ((int)($aSetting['position'] ?? PHP_INT_MAX) <=> (int)($bSetting['position'] ?? PHP_INT_MAX))
        ?: ((int)($a['id'] ?? 0) <=> (int)($b['id'] ?? 0));
});
$merchEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<div class="dt-cat-card">
    <div class="dt-cat-card-header">
        <h3 class="dt-cat-card-title">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="#8A681F" stroke="#8A681F" stroke-width="1.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
            <span>Product Merchandising<?= $merchCategoryName !== '' ? ': ' . $merchEscape($merchCategoryName) : '' ?></span>
        </h3>
        <div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
            <label for="merchCategorySelect" class="sr-only">Choose category</label>
            <select id="merchCategorySelect" class="wp-select" onchange="if(this.value) window.location.href='/admin/catalogue/merchandising.php?category_id='+encodeURIComponent(this.value)" style="height:28px; font-size:11.5px; min-width:200px;">
                <?php foreach ($merchCategories as $option): ?><option value="<?= (int)$option['id'] ?>" <?= (int)$option['id'] === $merchCategoryId ? 'selected' : '' ?>><?= $merchEscape($option['name']) ?> (<?= (int)($option['products_count'] ?? 0) ?> products)</option><?php endforeach; ?>
            </select>
            <button type="button" class="dt-btn-action-sm gold" onclick="window.dtSaveMerchandising('category_<?= $merchCategoryId ?>')" style="height:28px; padding:0 12px; font-size:11px;">Save Merchandising</button>
        </div>
    </div>
    <script>
    window.dtSaveMerchandising = function(categoryKey) {
        var items = Array.from(document.querySelectorAll('.dt-merch-item')).map(function(card, idx) {
            var positionSelect = card.querySelector('.dt-merch-pos-select');
            return {
                product_id: Number(card.dataset.productId) || 0,
                position: positionSelect ? Number(positionSelect.value) : idx + 1,
                pinned: card.classList.contains('is-pinned'),
                hidden: card.classList.contains('is-hidden')
            };
        });
        var positions = items.map(function(item) { return item.position; });
        if (new Set(positions).size !== positions.length) {
            if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast('Choose a unique display position for every product before saving.');
            return;
        }
        window.dtAdminFetch('/api/content.php', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'save_merchandising', category: categoryKey, items: items })
        })
        .then(function(response) { return response.json(); })
        .then(function(result) {
            if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast(result && result.success ? 'Merchandising preferences saved.' : ((result && result.message) || 'Could not save merchandising preferences.'));
        })
        .catch(function() { if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast('Network error saving merchandising preferences.'); });
    };
    </script>
    <div style="padding:16px;">
        <?php if (!$merchCategory): ?>
            <p style="color:#64748b;">No saved categories are available.</p>
        <?php elseif (!$merchProducts): ?>
            <p style="color:#64748b;">No products are assigned to this category.</p>
        <?php else: ?>
        <div class="dt-merch-grid">
            <?php foreach ($merchProducts as $index => $product):
                $productId = (int)($product['id'] ?? 0);
                $preference = $merchSettings[$productId] ?? [];
                $position = max(1, (int)($preference['position'] ?? ($index + 1)));
                $pinned = !empty($preference['pinned']);
                $hidden = !empty($preference['hidden']);
                $productTitle = (string)($product['title'] ?? $product['name'] ?? 'Product');
                $productImage = (string)($product['image'] ?? '/assets/images/no-image.svg');
                $productWholesale = (float)($product['wholesale_price'] ?? 0);
            ?>
            <div class="dt-merch-item<?= $pinned ? ' is-pinned' : '' ?><?= $hidden ? ' is-hidden' : '' ?>" id="merch-item-<?= $productId ?>" data-product-id="<?= $productId ?>">
                <span class="dt-merch-rank-badge">#<?= $position ?><?= $pinned ? ' PINNED' : '' ?></span>
                <img src="<?= $merchEscape($productImage) ?>" onerror="this.src='/assets/images/no-image.svg';" class="dt-merch-img" alt="<?= $merchEscape($productTitle) ?>">
                <strong style="font-size:12px; color:#181512; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?= $merchEscape($productTitle) ?></strong>
                <div style="font-size:11px; color:#15803D; font-weight:700; margin:2px 0;"><?= $productWholesale > 0 ? '₹' . number_format($productWholesale) : 'Wholesale price not set' ?><?= $productWholesale > 0 ? ' <small style="color:#64748b;">(Wholesale)</small>' : '' ?></div>
                <div class="dt-merch-ctrls">
                    <select class="dt-merch-pos-select" aria-label="Display position for <?= $merchEscape($productTitle) ?>">
                        <?php for ($pos = 1; $pos <= count($merchProducts); $pos++): ?><option value="<?= $pos ?>" <?= $pos === $position ? 'selected' : '' ?>>Position <?= $pos ?></option><?php endfor; ?>
                    </select>
                    <button type="button" class="dt-btn-action-sm pale-gold" onclick="window.DT_MERCH.togglePin(this, 'merch-item-<?= $productId ?>', <?= htmlspecialchars(json_encode($productTitle, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)" style="height:22px; padding:0 6px; font-size:10px;"><?= $pinned ? 'Pinned' : 'Pin' ?></button>
                    <button type="button" class="dt-btn-action-sm pale-gold" onclick="window.DT_MERCH.toggleHide(this, 'merch-item-<?= $productId ?>', <?= htmlspecialchars(json_encode($productTitle, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)" style="height:22px; padding:0 5px; font-size:10px;" title="Toggle visibility"><?= $hidden ? 'Hidden' : 'Visible' ?></button>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
