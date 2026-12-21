<?php
/* Fail closed when this admin component is requested directly. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/AdminInput.php';

/* Database-backed collection editor. */
$formEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$formProductIds = $assignedProductIds ?? [];
$formSaved = \DTBrand\AdminInput::queryEquals($_GET, 'saved', '1');
$formCsrf = function_exists('dt_csrf_token') ? dt_csrf_token() : '';
$formAvailableIds = array_map(static fn($product): int => (int)($product['id'] ?? 0), $collectionProductOptions ?? []);
$formMissingIds = array_values(array_diff($formProductIds, $formAvailableIds));
?>
<form method="post" action="" class="dt-form-grid" id="collectionEditForm">
    <input type="hidden" name="_csrf" value="<?= $formEscape($formCsrf) ?>">
    <input type="hidden" name="id" value="<?= (int)($collection['id'] ?? 0) ?>">
    <?php if (!empty($collectionFormError)): ?><div role="alert" style="grid-column:1/-1; padding:12px; color:#991B1B; background:#FEF2F2; border:1px solid #FECACA; border-radius:6px;"><?= $formEscape($collectionFormError) ?></div><?php endif; ?>
    <?php if ($formSaved): ?><div role="status" style="grid-column:1/-1; padding:12px; color:#166534; background:#F0FDF4; border:1px solid #BBF7D0; border-radius:6px;">Collection saved.</div><?php endif; ?>

    <div>
        <div class="dt-form-card">
            <h2 class="dt-form-card-title">Collection details</h2>
            <div class="dt-form-group">
                <label class="dt-form-label" for="collectionTitle">Title</label>
                <input type="text" id="collectionTitle" name="title" class="dt-form-input" maxlength="150" required value="<?= $formEscape($collection['title'] ?? '') ?>">
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label" for="collectionSlug">URL slug</label>
                <input type="text" id="collectionSlug" name="slug" class="dt-form-input" maxlength="150" required value="<?= $formEscape($collection['slug'] ?? '') ?>" placeholder="e.g. festive-sarees">
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label" for="collectionTagline">Description</label>
                <textarea id="collectionTagline" name="tagline" class="dt-form-textarea" maxlength="255" rows="4"><?= $formEscape($collection['tagline'] ?? '') ?></textarea>
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label" for="collectionImage">Image URL</label>
                <input type="text" id="collectionImage" name="image_url" class="dt-form-input" maxlength="255" value="<?= $formEscape($collection['image_url'] ?? '') ?>" placeholder="/assets/images/uploads/banner.jpg">
            </div>
        </div>
    </div>

    <div>
        <div class="dt-form-card">
            <h2 class="dt-form-card-title">Publishing and assignment</h2>
            <div class="dt-form-group">
                <label class="dt-form-label" for="collectionBadge">Badge label</label>
                <input type="text" id="collectionBadge" name="badge" class="dt-form-input" maxlength="100" value="<?= $formEscape($collection['badge'] ?? '') ?>" placeholder="Optional">
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label" for="collectionOrder">Display order</label>
                <input type="number" id="collectionOrder" name="display_order" class="dt-form-input" min="0" step="1" value="<?= (int)($collection['display_order'] ?? 1) ?>" required>
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label" for="collectionProductIds">Assigned product IDs</label>
                <input type="search" id="collectionProductSearch" class="dt-form-input" placeholder="Search products by name, SKU, or category" aria-label="Search products">
                <select id="collectionProductIds" name="product_ids[]" class="dt-form-input" multiple size="10" aria-describedby="collectionProductHelp" style="min-height:220px;">
                    <?php foreach (($collectionProductOptions ?? []) as $formProduct):
                        $formProductId = (int)($formProduct['id'] ?? 0);
                        if ($formProductId <= 0) continue;
                        $formProductName = (string)($formProduct['name'] ?? ('Product #' . $formProductId));
                        $formProductSearch = strtolower($formProductName . ' ' . (string)($formProduct['sku'] ?? '') . ' ' . (string)($formProduct['category'] ?? ''));
                    ?>
                    <option value="<?= $formProductId ?>" data-search="<?= $formEscape($formProductSearch) ?>" <?= in_array($formProductId, $formProductIds, true) ? 'selected' : '' ?>>#<?= $formProductId ?> · <?= $formEscape($formProductName) ?><?= !empty($formProduct['sku']) ? ' · ' . $formEscape($formProduct['sku']) : '' ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($formMissingIds): ?><small role="status" style="color:#92400e;">Unavailable or unpublished product IDs will be removed when saved: <?= $formEscape(implode(', ', $formMissingIds)) ?>.</small><?php endif; ?>
                <small id="collectionProductHelp" style="color:#64748b;">Select up to 200 published products. Use the search field to filter; leave all options unselected to clear assignments.</small>
                <small id="collectionProductCount" aria-live="polite" style="color:#64748b;"></small>
            </div>
            <label style="display:flex; align-items:center; gap:8px; margin:14px 0; font-size:12px; font-weight:600;">
                <input type="checkbox" name="is_active" value="1" <?= (int)($collection['is_active'] ?? 1) === 1 ? 'checked' : '' ?>>
                <span>Active on storefront</span>
            </label>
            <button type="submit" class="dt-btn-action-sm gold" style="width:100%; height:36px; justify-content:center; font-size:12px;">Save Collection</button>
            <a href="/admin/catalogue/collections/" class="dt-btn-action-sm pale-gold" style="width:100%; height:32px; justify-content:center; font-size:11.5px; margin-top:8px;">Cancel</a>
        </div>
    </div>
</form>
<script>
(function () {
    var search = document.getElementById('collectionProductSearch');
    var picker = document.getElementById('collectionProductIds');
    var count = document.getElementById('collectionProductCount');
    var form = document.getElementById('collectionEditForm');
    if (!picker || !search) return;
    function updateCount() {
        var selected = Array.from(picker.selectedOptions);
        if (count) count.textContent = selected.length + ' / 200 products selected';
    }
    search.addEventListener('input', function () {
        var query = search.value.trim().toLowerCase();
        Array.from(picker.options).forEach(function (option) {
            option.hidden = query !== '' && !(option.dataset.search || '').includes(query);
        });
    });
    picker.addEventListener('change', function () {
        if (picker.selectedOptions.length > 200) {
            if (count) count.textContent = 'A collection can contain at most 200 products.';
            return;
        }
        updateCount();
    });
    if (form) form.addEventListener('submit', function (event) {
        if (picker.selectedOptions.length > 200) {
            event.preventDefault();
            if (count) count.textContent = 'A collection can contain at most 200 products.';
            picker.focus();
        }
    });
    updateCount();
})();
</script>
