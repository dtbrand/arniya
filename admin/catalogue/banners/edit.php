<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * banners/edit.php — Edit Banner with Multi-Size & Mobile Engine
 * DT Brand's & Jai Hanuman Tex
 */
$page_title = "Edit Banner";
$active_nav = "catalogue";
$active_subnav = "banners";
require_once __DIR__ . '/../../../src/Database.php';
use DTBrand\Database;

$rawBannerId = $_GET['id'] ?? null;
$banner_id = is_string($rawBannerId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawBannerId) ? (int)$rawBannerId : 0;
$bannerFormError = '';
$dbBanner = null;
if ($banner_id <= 0) {
    http_response_code(400);
    $bannerFormError = 'A valid banner ID is required.';
} elseif (Database::getConnection() === null || Database::isMockMode()) {
    http_response_code(503);
    $bannerFormError = 'Banner storage is unavailable.';
} else {
    try {
        $dbBanner = Database::fetchOne('SELECT * FROM banners WHERE id = ? LIMIT 1', [$banner_id]);
        if (!$dbBanner) {
            http_response_code(404);
            $bannerFormError = 'No saved banner matches this ID.';
        }
    } catch (\Throwable $e) {
        http_response_code(503);
        $bannerFormError = 'Banner data could not be loaded. Check the database connection.';
    }
}
$dbBanner = $dbBanner ?: [];
$banner = [
    'title' => (string)($dbBanner['title'] ?? ''),
    'subtitle' => (string)($dbBanner['subtitle'] ?? ''),
    'cta' => (string)($dbBanner['cta_text'] ?? 'Explore Catalog'),
    'link' => (string)($dbBanner['cta_link'] ?? ($dbBanner['cta_url'] ?? '/shop')),
    'slot' => (string)($dbBanner['placement'] ?? 'hero'),
    'priority' => (int)($dbBanner['display_order'] ?? 1),
    'status' => strtolower((string)($dbBanner['status'] ?? 'active')) === 'active' ? 'Active (Visible Live)' : 'Draft / Hidden',
    'desk_img' => !empty($dbBanner['image']) ? (string)$dbBanner['image'] : '/assets/images/no-image.svg',
    'mobile_img' => !empty($dbBanner['image_mobile']) ? (string)$dbBanner['image_mobile'] : (!empty($dbBanner['image']) ? (string)$dbBanner['image'] : '/assets/images/no-image.svg'),
];
$bannerPlacementKey = trim((string)preg_replace('/[^a-z0-9]+/i', '_', strtolower((string)($dbBanner['placement'] ?? ($dbBanner['banner_type'] ?? 'hero_slider')))), '_');
$bannerPlacementValue = [
    'hero' => 'hero_slider', 'homepage_main_top_hero_slider' => 'hero_slider',
    'category_page_header_banner' => 'category_header',
    'collection_spotlight_banner' => 'collection_spotlight',
    'cart_checkout_top_offer_strip' => 'checkout_offer',
    'whatsapp_catalog_promo_card' => 'whatsapp_catalog',
    'bottom_footer_promotional_ribbon' => 'footer_ribbon',
][$bannerPlacementKey] ?? $bannerPlacementKey;
$bannerIsActive = strtolower((string)($dbBanner['status'] ?? 'active')) === 'active';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Banner: <?php echo htmlspecialchars($banner['title']); ?> — DT Brand's</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/products/assets/css/wordpress-style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/catalogue.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="/admin/catalogue/assets/css/banners.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 14px 18px; width: 100%; max-width: 100%; box-sizing: border-box;">

            <div class="wp-heading-wrap" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px;">
                <div>
                    <h1 class="wp-heading-inline" style="font-size:20px; font-weight:800; color:#181512; margin:0;">Edit Banner: <?php echo htmlspecialchars($banner['title']); ?></h1>
                    <p style="font-size:12px; color:#64748b; margin:2px 0 0 0;">Update desktop and mobile images, banner copy, placement, priority, and status.</p>
                </div>
                <div style="display:flex; gap:6px;">
                    <a href="/admin/catalogue/banners/" class="dt-btn-action-sm pale-gold" style="height:30px; padding:0 12px; font-size:11.5px; text-decoration:none;">Back to Banners</a>
                </div>
            </div>

            <?php if ($bannerFormError !== ''): ?>
                <section role="alert" class="dt-cat-card" style="padding:18px; color:#991B1B; background:#FEF2F2; border-color:#FECACA;">
                    <p style="margin:0 0 12px;"><?php echo htmlspecialchars($bannerFormError, ENT_QUOTES, 'UTF-8'); ?></p>
                    <a href="/admin/catalogue/banners/" class="dt-btn-action-sm pale-gold" style="text-decoration:none;">Back to Banners</a>
                </section>
            <?php else: ?>
            <form id="editBannerForm" onsubmit="return window.saveBannerForm(event, <?= (int)$banner_id ?>)" class="dt-form-grid">
                <!-- Left 2-Col Main Form -->
                <div>
                    <!-- 1. Banner Content & Headlines -->
                    <div class="dt-form-card">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; padding-bottom:8px; border-bottom:1px solid #f1f5f9;">
                            <h4 class="dt-form-card-title" style="margin:0; padding:0; border:none;">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                <span>Banner Content &amp; Headlines</span>
                            </h4>
                            <button type="button" class="dt-btn-action-sm pale-gold" onclick="window.DT_CATALOGUE.generateBannerCopyDraft()" style="height:24px; padding:0 8px; font-size:10.5px;" title="Generate a neutral banner copy draft">
                                <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                <span>Draft Copy</span>
                            </button>
                        </div>

                        <div class="dt-form-group">
                            <label class="dt-form-label" for="bannerTitle">Banner Title / Main Heading <span style="color:#DC2626;">*</span></label>
                            <input type="text" id="bannerTitle" class="dt-form-input" required value="<?php echo htmlspecialchars($banner['title']); ?>" placeholder="e.g. Surat Heritage Silk Festival 2026">
                        </div>

                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                            <div class="dt-form-group">
                                <label class="dt-form-label" for="bannerSubtitle">Sub-Heading / Tagline</label>
                                <input type="text" id="bannerSubtitle" class="dt-form-input" value="<?php echo htmlspecialchars($banner['subtitle']); ?>" placeholder="e.g. Direct Surat Factory Wholesale Rates">
                            </div>
                            <div class="dt-form-group">
                                <label class="dt-form-label" for="bannerCta">Call to Action (CTA) Button</label>
                                <input type="text" id="bannerCta" class="dt-form-input" value="<?php echo htmlspecialchars($banner['cta']); ?>" placeholder="e.g. Explore Wholesale Catalogues">
                            </div>
                        </div>

                        <div class="dt-form-group">
                            <label class="dt-form-label" for="bannerLink">Destination Target URL</label>
                            <input type="text" id="bannerLink" class="dt-form-input" value="<?php echo htmlspecialchars($banner['link']); ?>" placeholder="e.g. /shop/silk-sarees">
                        </div>
                    </div>

                    <!-- 2. Dual Media Assets: Desktop + Mobile Uploaders -->
                    <div class="dt-form-card">
                        <h4 class="dt-form-card-title">
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                            <span>Desktop &amp; Mobile Responsive Media Uploads</span>
                        </h4>

                        <!-- Desktop Banner Frame -->
                        <div style="margin-bottom:16px; padding-bottom:14px; border-bottom:1px solid #f1f5f9;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <label class="dt-form-label" style="margin:0; display:flex; align-items:center; gap:6px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg><span>Desktop Banner Asset</span></label>
                                <span class="dt-size-pill desktop">Recommended image: 1920 × 600 px</span>
                            </div>

                            <div class="dt-upload-zone" onclick="document.getElementById('deskBannerUpload').click()" style="padding:12px;">
                                <img id="deskBannerPreview" data-saved-url="<?php echo htmlspecialchars($banner['desk_img'], ENT_QUOTES, 'UTF-8'); ?>" src="<?php echo htmlspecialchars($banner['desk_img'], ENT_QUOTES, 'UTF-8'); ?>" alt="Desktop banner upload preview" style="width:100%; height:90px; object-fit:cover; border-radius:4px; margin-bottom:6px; border:1px solid #e2e8f0;">
                                <input type="file" id="deskBannerUpload" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;" onchange="window.DT_CATALOGUE.previewImage(this, 'deskBannerPreview')">
                                <span style="font-size:11px; font-weight:700; color:#8A681F;">Click to Change Desktop Banner Image</span>
                            </div>
                        </div>

                        <!-- Mobile Banner Frame -->
                        <div>
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:6px;">
                                <label class="dt-form-label" style="margin:0; display:flex; align-items:center; gap:6px;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg><span>Mobile Smartphone Banner Asset</span></label>
                                <span class="dt-size-pill mobile" id="mobileSizeTag">Recommended: 1080 × 520 px (2:1)</span>
                            </div>

                            <div class="dt-upload-zone" onclick="document.getElementById('mobileBannerUpload').click()" style="padding:12px;">
                                <img id="mobileBannerPreview" data-saved-url="<?php echo htmlspecialchars($banner['mobile_img'], ENT_QUOTES, 'UTF-8'); ?>" src="<?php echo htmlspecialchars($banner['mobile_img'], ENT_QUOTES, 'UTF-8'); ?>" alt="Mobile banner upload preview" style="width:100%; max-width:240px; height:110px; object-fit:cover; border-radius:6px; margin:0 auto 6px auto; display:block; border:1px solid #e2e8f0;">
                                <input type="file" id="mobileBannerUpload" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;" onchange="window.DT_CATALOGUE.previewImage(this, 'mobileBannerPreview')">
                                <span style="font-size:11px; font-weight:700; color:#8A681F;">Click to Change Dedicated Mobile Banner Image</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right 1-Col Sidebar Configuration & Live Preview -->
                <div>
                    <!-- Publish & Placement Settings -->
                    <div class="dt-form-card">
                        <h4 class="dt-form-card-title">
                            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 14 14"></polyline></svg>
                            <span>Display Slot &amp; Targeting</span>
                        </h4>

                        <div class="dt-form-group">
                            <label class="dt-form-label">Banner Slot Position</label>
                            <select class="dt-form-select" id="bannerPlacement">
                                <option value="hero_slider" <?= $bannerPlacementValue === 'hero_slider' ? 'selected' : '' ?>>Homepage Main Top Hero Slider</option>
                                <option value="category_header" <?= $bannerPlacementValue === 'category_header' ? 'selected' : '' ?>>Category Page Header Banner</option>
                                <option value="collection_spotlight" <?= $bannerPlacementValue === 'collection_spotlight' ? 'selected' : '' ?>>Collection Spotlight Banner</option>
                                <option value="checkout_offer" <?= $bannerPlacementValue === 'checkout_offer' ? 'selected' : '' ?>>Cart &amp; Checkout Top Offer Strip</option>
                                <option value="whatsapp_catalog" <?= $bannerPlacementValue === 'whatsapp_catalog' ? 'selected' : '' ?>>WhatsApp Catalog Promo Card</option>
                                <option value="footer_ribbon" <?= $bannerPlacementValue === 'footer_ribbon' ? 'selected' : '' ?>>Bottom Footer Promotional Ribbon</option>
                            </select>
                        </div>

                        <div class="dt-form-group">
                            <label class="dt-form-label">Sort Priority Order</label>
                            <input type="number" id="bannerPriority" class="dt-form-input" value="<?php echo htmlspecialchars($banner['priority']); ?>" min="1" max="99">
                        </div>

                        <div class="dt-form-group">
                            <label class="dt-form-label">Status</label>
                            <select class="dt-form-select" id="bannerStatus">
                                <option value="active" <?= $bannerIsActive ? 'selected' : '' ?>>Active (Visible Live)</option>
                                <option value="inactive" <?= !$bannerIsActive ? 'selected' : '' ?>>Draft / Hidden</option>
                            </select>
                        </div>

                        <div style="display:flex; flex-direction:column; gap:8px; margin-top:16px;">
                            <button type="submit" class="dt-btn dt-btn-gold dt-btn-action-sm gold" style="height:36px; justify-content:center; font-size:12px; font-weight:800;">Save Changes</button>
                            <a href="/admin/catalogue/banners/" class="dt-btn dt-btn-pale dt-btn-action-sm pale-gold" style="height:32px; justify-content:center; font-size:11.5px; text-decoration:none;">Cancel</a>
                        </div>
                    </div>

                    <!-- Live Device Preview Simulator -->
                    <div class="dt-form-card">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                            <h4 class="dt-form-card-title" style="margin:0; padding:0; border:none;">Live Preview</h4>
                            <div class="dt-device-switcher">
                                <button type="button" class="dt-device-btn" id="btnPrevDesk" onclick="window.DT_CATALOGUE.switchDevicePreview('desk')" style="display:inline-flex; align-items:center; gap:4px;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg><span>Desk</span></button>
                                <button type="button" class="dt-device-btn active" id="btnPrevMob" onclick="window.DT_CATALOGUE.switchDevicePreview('mob')" style="display:inline-flex; align-items:center; gap:4px;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg><span>Mobile</span></button>
                            </div>
                        </div>

                        <!-- Desktop View Container -->
                        <div id="prevBoxDesk" style="display:none; position:relative; width:100%; border:1px solid #e2e8f0; border-radius:6px; overflow:hidden; background:#181512;">
                            <img src="<?php echo htmlspecialchars($banner['desk_img'], ENT_QUOTES, 'UTF-8'); ?>" id="liveDeskImg" alt="Banner image preview" style="width:100%; height:90px; object-fit:cover; display:block;">
                            <div style="position:absolute; inset:0; display:flex; flex-direction:column; justify-content:center; align-items:flex-start; gap:4px; padding:14px; color:#fff; background:linear-gradient(90deg,rgba(17,24,39,.78),rgba(17,24,39,.08));">
                                <strong id="bannerPreviewTitleDesk">Banner title</strong><span id="bannerPreviewSubtitleDesk"></span><span id="bannerPreviewCtaDesk" style="padding:4px 9px; border-radius:4px; background:#D4AF37; color:#111827;">Explore</span>
                            </div>
                        </div>

                        <!-- Authentic Mobile Phone View Container -->
                        <div id="prevBoxMob" style="padding:6px 0;">
                            <div class="dt-mobile-phone-device">
                                <div class="dt-mobile-phone-notch"></div>
                                <div class="dt-mobile-app-header">
                                    <span><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#D4AF37" stroke-width="2.2" style="vertical-align:middle; margin-right:3px;"><path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"></path></svg>DT BRAND'S</span>
                                    <span style="font-size:8px; background:#D4AF37; color:#181512; padding:1px 4px; border-radius:3px;">SURAT B2B</span>
                                </div>
                                <div class="dt-mobile-banner-slot" id="mobBannerSlot">
                                    <img src="<?php echo htmlspecialchars($banner['mobile_img'], ENT_QUOTES, 'UTF-8'); ?>" id="liveMobImg" alt="Mobile banner image preview">
                                </div>
                                <div class="dt-mobile-banner-dots">
                                    <span class="dt-mobile-dot active"></span>
                                    <span class="dt-mobile-dot"></span>
                                    <span class="dt-mobile-dot"></span>
                                </div>
                                <div class="dt-mobile-mini-body">
                                    <strong id="bannerPreviewTitleMob" style="font-size:10px; color:#181512;">Banner title</strong>
                                    <p id="bannerPreviewSubtitleMob" style="font-size:8px; color:#64748b; margin:4px 0;"></p>
                                    <span id="bannerPreviewCtaMob" style="display:inline-block; padding:3px 7px; border-radius:4px; background:#D4AF37; color:#111827; font-size:8px;">Explore</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
            <?php endif; ?>

        </main>
        <?php include_once __DIR__ . '/../../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/catalogue/assets/js/catalogue.js?v=<?php echo time(); ?>"></script>
<script>
window.saveBannerForm = async function(e, bid) {
    if (e) e.preventDefault();
    if (!await window.DT_CATALOGUE.waitForImageUploads(['deskBannerPreview', 'mobileBannerPreview'])) return false;
    var form = e ? e.target : document.getElementById('editBannerForm');
    var slot = document.getElementById('bannerPlacement')?.value || 'hero_slider';
    var statusVal = document.getElementById('bannerStatus')?.value || 'active';
    var priInput = document.getElementById('bannerPriority');
    var desktopImage = document.getElementById('deskBannerPreview')?.getAttribute('src') || '';
    var mobileImage = document.getElementById('mobileBannerPreview')?.getAttribute('src') || '';
    if (!desktopImage || desktopImage === '/assets/images/no-image.svg') {
        if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast('Upload a desktop banner image before saving.');
        return false;
    }
    if (mobileImage === '/assets/images/no-image.svg') mobileImage = '';
    window.dtAdminFetch('/api/content.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'save_banner',
            id: Number(bid || 0),
            title: document.getElementById('bannerTitle')?.value.trim() || '',
            subtitle: document.getElementById('bannerSubtitle')?.value.trim() || '',
            cta_text: document.getElementById('bannerCta')?.value.trim() || 'Explore',
            cta_link: document.getElementById('bannerLink')?.value.trim() || '/shop',
            placement: slot,
            display_order: priInput ? Number(priInput.value || 1) : 1,
            status: statusVal,
            image: desktopImage,
            image_mobile: mobileImage
        })
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (!res || !res.success) {
            if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast((res && res.message) || 'Failed to save banner.');
            return;
        }
        if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast(res.message || 'Banner saved to database!');
        setTimeout(function() { window.location.href = '/admin/catalogue/banners/'; }, 600);
    })
    .catch(function() { if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast('Network error saving banner.'); });
    return false;
};
</script>
</body>
</html>
