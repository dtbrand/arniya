<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/ProductCatalog.php';
require_once __DIR__ . '/../../../src/AdminInput.php';

$subcategoryCategories = \DTBrand\ProductCatalog::getCategoriesWithDetails(false);
$subcategoryData = isset($subcategory_data) && is_array($subcategory_data) ? $subcategory_data : [];
$subcategoryId = (int)($subcategoryData['id'] ?? 0);
$subcategoryName = (string)($subcategoryData['name'] ?? '');
$subcategoryDescription = (string)($subcategoryData['description'] ?? '');
$subcategoryParentId = \DTBrand\AdminInput::positiveId($subcategoryData['category_id'] ?? null)
    ?? (\DTBrand\AdminInput::positiveIdFromQuery($_GET, 'category_id') ?? 0);
$subcategoryStatus = strtolower((string)($subcategoryData['status'] ?? 'active')) === 'inactive' ? 'inactive' : 'active';
$subcategoryFormDisabled = !empty($subcategory_form_error);
?>
<form id="subcategoryForm" class="dt-form-grid" onsubmit="return window.DT_SUBCATEGORIES.saveForm(event)">
    <input type="hidden" id="subcategoryId" value="<?= $subcategoryId ?>">
    <?php if (!empty($subcategory_form_error)): ?><div role="alert" style="grid-column:1/-1; padding:12px; color:#991B1B; background:#FEF2F2; border:1px solid #FECACA; border-radius:6px;"><?= htmlspecialchars((string)$subcategory_form_error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <div class="dt-form-card" style="grid-column:1/-1; max-width:760px;">
        <h2 class="dt-form-card-title">Subcategory details</h2>
        <div class="dt-form-group">
            <label class="dt-form-label" for="subcategoryName">Subcategory name <span style="color:#DC2626;">*</span></label>
            <input type="text" id="subcategoryName" class="dt-form-input" maxlength="100" required value="<?= htmlspecialchars($subcategoryName, ENT_QUOTES, 'UTF-8') ?>" placeholder="e.g. Banarasi Brocade">
        </div>
        <div class="dt-form-group">
            <label class="dt-form-label" for="subcategoryParent">Parent category <span style="color:#DC2626;">*</span></label>
            <select id="subcategoryParent" class="dt-form-select" required>
                <option value="">Choose a parent category</option>
                <?php foreach ($subcategoryCategories as $parent): $parentId = (int)($parent['id'] ?? 0); if ($parentId <= 0) continue; ?>
                    <option value="<?= $parentId ?>" <?= $parentId === $subcategoryParentId ? 'selected' : '' ?>><?= htmlspecialchars((string)($parent['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="dt-form-group">
            <label class="dt-form-label" for="subcategoryDescription">Description</label>
            <textarea id="subcategoryDescription" class="dt-form-textarea" maxlength="2000" rows="4" placeholder="Describe this product sub-line."><?= htmlspecialchars($subcategoryDescription, ENT_QUOTES, 'UTF-8') ?></textarea>
        </div>
        <div class="dt-form-group">
            <label class="dt-form-label" for="subcategoryStatus">Status</label>
            <select id="subcategoryStatus" class="dt-form-select">
                <option value="active" <?= $subcategoryStatus === 'active' ? 'selected' : '' ?>>Active</option>
                <option value="inactive" <?= $subcategoryStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
            </select>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="submit" class="dt-btn-action-sm gold" style="min-width:150px; height:36px; justify-content:center;" <?= $subcategoryFormDisabled ? 'disabled' : '' ?>><?= $subcategoryId > 0 ? 'Save Changes' : 'Create Subcategory' ?></button>
            <a href="/admin/catalogue/subcategories/" class="dt-btn-action-sm pale-gold" style="height:36px; justify-content:center; text-decoration:none;">Cancel</a>
        </div>
    </div>
</form>
