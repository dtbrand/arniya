<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/Database.php';
require_once __DIR__ . '/../../../src/ProductCatalog.php';
require_once __DIR__ . '/../../../src/ContentManager.php';

/**
 * navigation-builder.php — Visual Menu & Mega Menu Navigation Builder Component
 * DT Brand's & Jai Hanuman Tex
 */
$navigationCategories = \DTBrand\ProductCatalog::getCategoriesWithDetails(true);
$savedNavigation = \DTBrand\ContentManager::getStoreNavigationMenu();
$navigationMenuConfigured = $savedNavigation !== null;
$navigationItems = is_array($savedNavigation) ? $savedNavigation : [];
if (!$navigationMenuConfigured) {
    foreach ($navigationCategories as $category) {
        $categoryName = trim((string)($category['name'] ?? ''));
        if ($categoryName !== '') {
            $navigationItems[] = ['label' => $categoryName, 'url' => '/shop.php?category=' . rawurlencode($categoryName), 'is_child' => false];
        }
    }
}
$navigationEscape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<div class="dt-cat-card">
    <div class="dt-cat-card-header">
        <h3 class="dt-cat-card-title">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.2"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
            <span>Visual Navigation &amp; Mega Menu Builder</span>
        </h3>
        <button type="button" class="dt-btn-action-sm gold" onclick="window.DT_NAVIGATION.saveMenu()" style="height:28px; padding:0 12px; font-size:11px;">Save Menu Settings</button>
    </div>

    <div style="padding:16px;">
        <div class="dt-nav-builder-layout">
            <!-- Left Side: Add Links & Presets Box -->
            <div>
                <!-- Add Custom Link -->
                <div class="dt-nav-avail-box" style="margin-bottom:14px;">
                    <h4 style="font-size:12.5px; font-weight:800; color:#181512; margin:0 0 10px 0; display:flex; align-items:center; gap:6px;">
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                        <span>Add Custom Menu Link</span>
                    </h4>
                    <div class="dt-form-group">
                        <label class="dt-form-label">Link Text / Label <span style="color:#DC2626;">*</span></label>
                        <input type="text" id="newMenuTitle" class="dt-form-input" placeholder="e.g. Surat Wholesale Depot">
                    </div>
                    <div class="dt-form-group">
                        <label class="dt-form-label">Destination URL</label>
                        <input type="text" id="newMenuUrl" class="dt-form-input" placeholder="e.g. /wholesale/surat-depot">
                    </div>
                    <button type="button" class="dt-btn-action-sm gold" onclick="window.DT_NAVIGATION.addMenuItem()" style="width:100%; height:32px; justify-content:center; font-size:11.5px; font-weight:800;">+ Add to Menu Tree</button>
                </div>

                <!-- Quick Category Inserter -->
                <div class="dt-nav-avail-box">
                    <h4 style="font-size:12px; font-weight:800; color:#181512; margin:0 0 8px 0;">Quick Add Categories</h4>
                    <div style="display:flex; flex-direction:column; gap:6px;">
                        <?php if (!$navigationCategories): ?><span style="font-size:11px; color:#64748b;">No active categories are available.</span><?php endif; ?>
                        <?php foreach ($navigationCategories as $quickCategory):
                            $quickName = (string)($quickCategory['name'] ?? '');
                            if ($quickName === '') { continue; }
                            $quickUrl = '/shop.php?category=' . rawurlencode($quickName);
                        ?>
                        <button type="button" class="dt-btn-action-sm pale-gold" onclick="window.DT_NAVIGATION.quickAdd(<?= htmlspecialchars(json_encode($quickName, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>, <?= htmlspecialchars(json_encode($quickUrl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8') ?>)" style="justify-content:space-between; height:26px; font-size:11px;">
                            <span><?= $navigationEscape($quickName) ?></span>
                            <span style="color:#8A681F; font-weight:800;">+ Add</span>
                        </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Right Side: Active Menu Structure Tree -->
            <div class="dt-nav-struct-box">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px; padding-bottom:8px; border-bottom:1px solid #f1f5f9;">
                    <div>
                        <h4 style="font-size:13px; font-weight:800; color:#181512; margin:0;">Main Store Header Navigation Tree</h4>
                        <div style="font-size:11px; color:#64748b; margin-top:2px;">Drag items with mouse to reorder hierarchy. Use Indent to create sub-menus.</div>
                    </div>
                    <span class="dt-badge gold" id="menuCountBadge">Menu items</span>
                </div>

                <ul class="dt-menu-nest-list" id="navMenuList">
                    <?php foreach ($navigationItems as $index => $navigationItem): ?>
                    <li class="dt-menu-nest-item<?= !empty($navigationItem['is_child']) ? ' is-child' : '' ?>" draggable="true" id="nav-item-<?= $index + 1 ?>">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <span class="dt-menu-drag-grip" title="Drag to reorder">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="9" cy="12" r="1.2"></circle><circle cx="9" cy="5" r="1.2"></circle><circle cx="9" cy="19" r="1.2"></circle><circle cx="15" cy="12" r="1.2"></circle><circle cx="15" cy="5" r="1.2"></circle><circle cx="15" cy="19" r="1.2"></circle></svg>
                            </span>
                            <strong class="dt-menu-label" style="font-size:12px; color:#181512;"><?= $navigationEscape($navigationItem['label']) ?></strong>
                            <code class="dt-menu-url" style="font-size:10.5px; color:#64748b;"><?= $navigationEscape($navigationItem['url']) ?></code>
                        </div>
                        <div style="display:flex; gap:4px; align-items:center;">
                            <button type="button" class="dt-btn-action-sm pale-gold" onclick="window.DT_NAVIGATION.toggleIndent(this)" style="height:24px; padding:0 8px; font-size:10.5px;"><?= !empty($navigationItem['is_child']) ? 'Outdent' : 'Indent' ?></button>
                            <button type="button" class="dt-btn-action-sm danger" onclick="window.DT_NAVIGATION.removeItem(this)" style="height:24px; padding:0 6px; font-size:10.5px;" aria-label="Remove <?= $navigationEscape($navigationItem['label']) ?>">
                                <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                            </button>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <!-- Dual Live Preview Box (Desktop Mega Menu vs Mobile Navigation Drawer) -->
        <div style="margin-top:20px; padding-top:16px; border-top:1px solid #e2e8f0;">
            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:10px;">
                <h4 style="font-size:13px; font-weight:800; color:#181512; margin:0;">Menu Preview</h4>
                <div class="dt-device-switcher">
                    <button type="button" class="dt-device-btn active" id="btnNavDesk" onclick="window.DT_NAVIGATION.switchNavPreview('desk')" style="display:inline-flex; align-items:center; gap:5px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                        <span>Desktop Mega Menu</span>
                    </button>
                    <button type="button" class="dt-device-btn" id="btnNavMob" onclick="window.DT_NAVIGATION.switchNavPreview('mob')" style="display:inline-flex; align-items:center; gap:5px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
                        <span>Mobile App Drawer</span>
                    </button>
                </div>
            </div>

            <!-- Desktop Mega Menu View -->
            <div id="navPrevDesk" class="dt-mega-menu-grid">
                <div>
                    <div class="dt-mega-col-title">Silk Sarees</div>
                    <a href="javascript:void(0)" class="dt-mega-link">Kanjivaram Silk</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Banarasi Brocade</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Chanderi Zari</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Tussar Silk Handloom</a>
                </div>
                <div>
                    <div class="dt-mega-col-title">Bridal Wear</div>
                    <a href="javascript:void(0)" class="dt-mega-link">Zardosi Velvet Lehengas</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Semi-Stitched Sets</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Festive Anarkalis</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Bridal Dupattas</a>
                </div>
                <div>
                    <div class="dt-mega-col-title">Collections</div>
                    <a href="javascript:void(0)" class="dt-mega-link">Surat Heritage 2026</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Festive Season Lot</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Reseller Low MOQ Deals</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Silk Mark Certified</a>
                </div>
                <div>
                    <div class="dt-mega-col-title">Wholesale B2B</div>
                    <a href="javascript:void(0)" class="dt-mega-link">Surat Central Depot</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Bulk MOQ Enquiries</a>
                    <a href="javascript:void(0)" class="dt-mega-link">Reseller WhatsApp Hub</a>
                    <a href="javascript:void(0)" class="dt-mega-link">GST Invoice Portal</a>
                </div>
            </div>

            <!-- Mobile Off-Canvas Drawer View -->
            <div id="navPrevMob" style="display:none; padding:10px 0;">
                <div class="dt-mobile-nav-drawer">
                    <div class="dt-mob-drawer-header">
                        <span style="display:inline-flex; align-items:center; gap:6px;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#D4AF37" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"></path></svg>
                            <span>DT BRAND'S MENU</span>
                        </span>
                        <span style="display:inline-flex; align-items:center; justify-content:center; color:#D4AF37;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></span>
                    </div>
                    <div class="dt-mob-drawer-body">
                        <a href="javascript:void(0)" class="dt-mob-menu-link">
                            <span>Silk Sarees</span>
                            <span style="display:inline-flex; align-items:center;"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                        </a>
                        <a href="javascript:void(0)" class="dt-mob-menu-link is-sub">
                            <span>└ Kanjivaram Silk</span>
                        </a>
                        <a href="javascript:void(0)" class="dt-mob-menu-link is-sub">
                            <span>└ Banarasi Brocade</span>
                        </a>
                        <a href="javascript:void(0)" class="dt-mob-menu-link">
                            <span>Bridal Lehengas</span>
                            <span style="display:inline-flex; align-items:center;"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                        </a>
                        <a href="javascript:void(0)" class="dt-mob-menu-link is-sub">
                            <span>└ Zardosi Velvet</span>
                        </a>
                        <a href="javascript:void(0)" class="dt-mob-menu-link">
                            <span>Collections</span>
                            <span style="display:inline-flex; align-items:center;"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                        </a>
                        <a href="javascript:void(0)" class="dt-mob-menu-link">
                            <span>Wholesale Depot</span>
                            <span style="color:#15803D; font-size:10px;">B2B</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
