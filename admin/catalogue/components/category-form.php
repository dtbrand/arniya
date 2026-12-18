<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * category-form.php — Master Category Add/Edit Form Component
 * DT Brand's & Jai Hanuman Tex
 */
$cat = isset($category_data) ? $category_data : [
    'id' => 0,
    'name' => '',
    'slug' => '',
    'parent' => '',
    'desc' => '',
    'short_desc' => '',
    'image' => '/assets/images/no-image.svg',
    'banner' => '',
    'display_style' => 'banner_grid',
    'active' => 1,
    'featured' => 1,
    'show_menu' => 1,
    'show_home' => 1,
    'show_search' => 1,
    'show_filters' => 1
];
$categoryFormDisabled = !empty($category_form_error);
?>
<form onsubmit="return window.DT_CATEGORIES.saveCategoryForm(event)" class="dt-form-grid">
    <input type="hidden" id="catId" value="<?= (int)($cat['id'] ?? 0) ?>">
    <?php if ($categoryFormDisabled): ?><div role="alert" style="grid-column:1/-1; padding:12px; color:#991B1B; background:#FEF2F2; border:1px solid #FECACA; border-radius:6px;"><?= htmlspecialchars((string)$category_form_error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    <!-- Left 2-Col Main Section -->
    <div>
        <div class="dt-form-card">
            <h4 class="dt-form-card-title">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                <span>Basic Category Information</span>
            </h4>

            <div class="dt-form-group">
                <label class="dt-form-label" for="catName">Category Name <span style="color:#DC2626;">*</span></label>
                <input type="text" id="catName" class="dt-form-input" value="<?php echo htmlspecialchars($cat['name']); ?>" required placeholder="e.g. Silk Sarees & Handlooms" oninput="window.DT_CATALOGUE.generateSlug('catName', 'catSlug')">
            </div>

            <div class="dt-form-group">
                <label class="dt-form-label" for="catSlug">URL Slug</label>
                <input type="text" id="catSlug" class="dt-form-input" value="<?php echo htmlspecialchars($cat['slug']); ?>" placeholder="e.g. silk-sarees">
                <small style="font-size:10.5px; color:#64748b;">Unique URL identifier in shop: <code>/shop/category/slug</code></small>
            </div>

            <div class="dt-form-group">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
                    <label class="dt-form-label" for="catDesc" style="margin-bottom:0;">Detailed Description</label>
                    <button type="button" class="dt-btn-action-sm pale-gold" onclick="window.DT_CATALOGUE.generateCategoryDescriptionDraft('catDesc', document.getElementById('catName').value)" style="height:22px; padding:0 8px; font-size:10.5px;" title="Generate a neutral description draft">
                        <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                        <span>Draft Description</span>
                    </button>
                </div>
                <textarea id="catDesc" class="dt-form-textarea" rows="4" placeholder="Rich wholesale catalog description, fabric specifications, Surat depot stock info..."><?php echo htmlspecialchars($cat['desc']); ?></textarea>
            </div>

        </div>

        <!-- Media Assets Card -->
        <div class="dt-form-card">
            <h4 class="dt-form-card-title">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                <span>Category Media &amp; Banners</span>
            </h4>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:14px;">
                <div class="dt-form-group">
                    <label class="dt-form-label">Category Thumbnail (1:1 Ratio)</label>
                    <input type="hidden" id="catImage" value="<?= htmlspecialchars((string)($cat['image'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="dt-upload-zone" onclick="document.getElementById('catThumbUpload').click()">
                        <img id="catThumbPreview" data-saved-url="<?= htmlspecialchars((string)($cat['image'] ?: '/assets/images/no-image.svg'), ENT_QUOTES, 'UTF-8') ?>" src="<?= htmlspecialchars((string)($cat['image'] ?: '/assets/images/no-image.svg'), ENT_QUOTES, 'UTF-8') ?>" class="dt-preview-thumb" style="margin:0 auto 8px auto; display:block;">
                        <input type="file" id="catThumbUpload" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;" onchange="window.DT_CATALOGUE.previewImage(this, 'catThumbPreview').then(url => { if (url) document.getElementById('catImage').value = url; })">
                        <span style="font-size:11px; font-weight:700; color:#8A681F;">Click to Upload Thumbnail</span>
                    </div>
                </div>

                <div class="dt-form-group">
                    <label class="dt-form-label">Category Hero Banner (Desktop / Mobile)</label>
                    <input type="hidden" id="catBannerImage" value="<?= htmlspecialchars((string)($cat['banner'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="dt-upload-zone" onclick="document.getElementById('catBannerUpload').click()">
                        <img id="catBannerPreview" data-saved-url="<?= htmlspecialchars((string)($cat['banner'] ?: '/assets/images/no-image.svg'), ENT_QUOTES, 'UTF-8') ?>" src="<?= htmlspecialchars((string)($cat['banner'] ?: '/assets/images/no-image.svg'), ENT_QUOTES, 'UTF-8') ?>" style="width:100%; height:60px; object-fit:cover; border-radius:4px; margin-bottom:8px; display:block;">
                        <input type="file" id="catBannerUpload" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;" onchange="window.DT_CATALOGUE.previewImage(this, 'catBannerPreview').then(url => { if (url) document.getElementById('catBannerImage').value = url; })">
                        <span style="font-size:11px; font-weight:700; color:#8A681F;">Click to Upload Hero Banner</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right 1-Col Settings Section -->
    <div>
        <!-- Publish & Visibility Card -->
        <div class="dt-form-card">
            <h4 class="dt-form-card-title">
                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                <span>Publishing &amp; Visibility</span>
            </h4>

            <div style="display:flex; flex-direction:column; gap:10px;">
                <label style="display:flex; align-items:center; gap:8px; font-size:12px; font-weight:600; cursor:pointer;">
                    <input type="checkbox" id="catActiveChk" <?= !empty($cat['active']) ? 'checked' : '' ?> style="width:15px; height:15px;">
                    <span>Active Status (Live on Store)</span>
                </label>
            </div>

            <div style="margin-top:16px; display:flex; flex-direction:column; gap:8px;">
                <button type="submit" class="dt-btn-action-sm gold" style="height:34px; justify-content:center; font-size:12px;" <?= $categoryFormDisabled ? 'disabled' : '' ?>>
                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.8"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    <span>Save Category</span>
                </button>
                <a href="/admin/catalogue/categories/" class="dt-btn-action-sm pale-gold" style="height:32px; justify-content:center; font-size:11.5px; text-decoration:none;">Cancel &amp; Return</a>
            </div>
        </div>
    </div>
</form>
