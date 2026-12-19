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

/**
 * seo-panel.php — Category & Collection Search Engine Optimization Panel Component
 * DT Brand's & Jai Hanuman Tex
 */
use DTBrand\ProductCatalog;
use DTBrand\Database;

$current_seo_tab = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$seoCategoryContext = $current_seo_tab === 'category.php'
    || ($current_seo_tab === 'view.php' && isset($cat['id']) && (int)$cat['id'] > 0);
if ($seoCategoryContext) $current_seo_tab = 'category.php';
$seoCategories = ProductCatalog::getCategoriesWithDetails(false);
$seoCollections = [];
$seoCategoryCount = count($seoCategories);
$seoCollectionCount = null;
$seoContextReady = true;
$seoDb = Database::getConnection();
if ($seoDb !== null && !Database::isMockMode() && $seoContextReady) {
    try {
        $seoCollections = $seoDb->query('SELECT id, title, slug FROM curated_collections ORDER BY display_order ASC, id ASC')->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        $seoCollectionCount = count($seoCollections);
    } catch (\Throwable $e) {
        $seoCollectionCount = null;
    }
}
$seo_cat_name = 'Homepage';
$seo_cat_slug = '';
$seo_route = '/';
$seo_legacy_route = '';
$seoEntityId = 0;
$seoContextError = '';
if ($current_seo_tab === 'category.php') {
    $rawSeoCategoryId = $_GET['category_id'] ?? (isset($cat['id']) ? (string)$cat['id'] : null);
    $seoCategoryIdWasRequested = array_key_exists('category_id', $_GET);
    $seoEntityId = is_string($rawSeoCategoryId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawSeoCategoryId) ? (int)$rawSeoCategoryId : 0;
    $selectedSeoCategory = null;
    foreach ($seoCategories as $seoCategory) {
        if ((int)($seoCategory['id'] ?? 0) === $seoEntityId) { $selectedSeoCategory = $seoCategory; break; }
    }
    if (!$selectedSeoCategory && !$seoCategoryIdWasRequested && $seoCategories) { $selectedSeoCategory = $seoCategories[0]; $seoEntityId = (int)$selectedSeoCategory['id']; }
    if ($selectedSeoCategory) {
        $seo_cat_name = (string)$selectedSeoCategory['name'];
        $seo_cat_slug = (string)$selectedSeoCategory['slug'];
        $seo_route = '/shop.php?category=' . rawurlencode($seo_cat_name);
    } else {
        $seo_cat_name = 'Category';
        $seoContextReady = false;
        $seoContextError = $seoCategoryIdWasRequested ? 'The requested category no longer exists. Choose a saved category before editing SEO.' : 'No saved categories are available for SEO editing.';
    }
} elseif ($current_seo_tab === 'collections.php') {
    $rawSeoCollectionId = $_GET['collection_id'] ?? null;
    $seoCollectionIdWasRequested = array_key_exists('collection_id', $_GET);
    $seoEntityId = is_string($rawSeoCollectionId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawSeoCollectionId) ? (int)$rawSeoCollectionId : 0;
    $selectedSeoCollection = null;
    foreach ($seoCollections as $seoCollection) {
        if ((int)($seoCollection['id'] ?? 0) === $seoEntityId) { $selectedSeoCollection = $seoCollection; break; }
    }
    if (!$selectedSeoCollection && !$seoCollectionIdWasRequested && $seoCollections) { $selectedSeoCollection = $seoCollections[0]; $seoEntityId = (int)$selectedSeoCollection['id']; }
    if ($selectedSeoCollection) {
        $seo_cat_name = (string)$selectedSeoCollection['title'];
        $seo_cat_slug = (string)$selectedSeoCollection['slug'];
        $seo_route = '/collection/' . rawurlencode($seo_cat_slug);
        $seo_legacy_route = '/collection.php?slug=' . rawurlencode($seo_cat_slug);
    } else {
        $seo_cat_name = 'Collection';
        $seoContextReady = false;
        $seoContextError = $seoCollectionIdWasRequested ? 'The requested collection no longer exists. Choose a saved collection before editing SEO.' : 'No saved collections are available for SEO editing.';
    }
}
$seo_title = "{$seo_cat_name} | DT Brand's & Jai Hanuman Tex";
$seo_desc = "Explore {$seo_cat_name} from DT Brand's & Jai Hanuman Tex.";
$seoTextLength = static fn(string $value): int => function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
$seoStored = [];
if ($seoDb !== null && !Database::isMockMode()) {
    try {
        $seoStmt = $seoDb->prepare('SELECT meta_title, meta_description, meta_keywords, og_title, og_description, og_image, canonical_url FROM seo_metadata WHERE page_route = ? LIMIT 1');
        $seoStmt->execute([$seo_route]);
        $seoStored = $seoStmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        if (!$seoStored && $seo_legacy_route !== '') {
            $seoStmt->execute([$seo_legacy_route]);
            $seoStored = $seoStmt->fetch(\PDO::FETCH_ASSOC) ?: [];
        }
    } catch (\Throwable $e) {
        $seoStored = [];
    }
}
$seo_title = trim((string)($seoStored['meta_title'] ?? '')) !== '' ? (string)$seoStored['meta_title'] : $seo_title;
$seo_desc = trim((string)($seoStored['meta_description'] ?? '')) !== '' ? (string)$seoStored['meta_description'] : $seo_desc;
$seo_keywords = (string)($seoStored['meta_keywords'] ?? '');
$seo_canonical = trim((string)($seoStored['canonical_url'] ?? '')) ?: ('https://jaihanumantex.in' . $seo_route);
$seo_og_image = trim((string)($seoStored['og_image'] ?? ''));
?>
<!-- ══ Smart SEO Suite Sub-Navigation Bar ══ -->
<div class="dt-page-subnav" style="margin-bottom:14px; gap:8px;">
    <a href="/admin/catalogue/seo/index.php" class="dt-subnav-pill <?php echo ($current_seo_tab === 'index.php') ? 'active' : ''; ?>" style="text-decoration:none;">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><line x1="2" y1="12" x2="22" y2="12"></line><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path></svg>
        <span>Global &amp; Products SEO</span>
    </a>
    <a href="/admin/catalogue/seo/category.php" class="dt-subnav-pill <?php echo ($current_seo_tab === 'category.php') ? 'active' : ''; ?>" style="text-decoration:none;">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"></path></svg>
        <span>Categories SEO (<?= $seoCategoryCount ?>)</span>
    </a>
    <a href="/admin/catalogue/seo/collections.php" class="dt-subnav-pill <?php echo ($current_seo_tab === 'collections.php') ? 'active' : ''; ?>" style="text-decoration:none;">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
        <span>Collections SEO (<?= $seoCollectionCount === null ? '—' : (int)$seoCollectionCount ?>)</span>
    </a>
</div>

<div class="dt-cat-card">
    <div class="dt-cat-card-header">
        <h3 class="dt-cat-card-title">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <span>Search Engine Optimization &amp; Google Rich Snippets</span>
        </h3>
        <div style="display:flex; gap:6px; align-items:center;">
            <?php if ($current_seo_tab === 'category.php' && $seoCategories): ?>
                <label class="sr-only" for="seoCategorySelect">Choose category for SEO</label>
                <select id="seoCategorySelect" class="wp-select" onchange="window.location.href='?category_id='+encodeURIComponent(this.value)">
                    <?php foreach ($seoCategories as $seoCategory): ?><option value="<?= (int)$seoCategory['id'] ?>" <?= (int)$seoCategory['id'] === $seoEntityId ? 'selected' : '' ?>><?= htmlspecialchars((string)$seoCategory['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                </select>
            <?php elseif ($current_seo_tab === 'collections.php' && $seoCollections): ?>
                <label class="sr-only" for="seoCollectionSelect">Choose collection for SEO</label>
                <select id="seoCollectionSelect" class="wp-select" onchange="window.location.href='?collection_id='+encodeURIComponent(this.value)">
                    <?php foreach ($seoCollections as $seoCollection): ?><option value="<?= (int)$seoCollection['id'] ?>" <?= (int)$seoCollection['id'] === $seoEntityId ? 'selected' : '' ?>><?= htmlspecialchars((string)$seoCollection['title'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?>
                </select>
            <?php endif; ?>
            <button type="button" class="dt-btn-action-sm pale-gold" <?= !$seoContextReady ? 'disabled' : '' ?> onclick="window.DT_CATALOGUE.generateSeoDraft(<?php echo htmlspecialchars(json_encode((string)($seo_cat_name), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($seo_cat_slug), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" style="height:28px; padding:0 10px; font-size:11px;" title="Generate an SEO draft from this saved page name">
                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                <span>Generate SEO Draft</span>
            </button>
            <button type="button" class="dt-btn-action-sm gold" <?= !$seoContextReady ? 'disabled' : '' ?> onclick="window.dtSaveSeoSettings(<?php echo htmlspecialchars(json_encode((string)$seo_route, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" style="height:28px; padding:0 12px; font-size:11px;">Save SEO Settings</button>
        </div>
    </div>

    <div style="padding:16px;">
        <?php if ($seoContextError !== ''): ?><div role="alert" style="margin-bottom:12px; padding:12px; color:#92400E; background:#FFFBEB; border:1px solid #FDE68A; border-radius:6px;"><?= htmlspecialchars($seoContextError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
        <div style="display:grid; grid-template-columns:1.2fr 1fr; gap:18px;">
            <!-- Inputs -->
            <div>
                <div class="dt-form-group">
                    <label class="dt-form-label">SEO Title (Title Tag)</label>
                    <input type="text" id="seoTitleInput" class="dt-form-input" maxlength="255" value="<?php echo htmlspecialchars($seo_title, ENT_QUOTES, 'UTF-8'); ?>" oninput="document.getElementById('serpTitleDisplay').textContent = this.value; document.getElementById('seoTitleCount').textContent = this.value.length + ' / 60';">
                    <div class="dt-char-meter ok">
                        <span>Optimal length: 50–60 characters</span>
                        <span id="seoTitleCount"><?php echo $seoTextLength($seo_title); ?> / 60</span>
                    </div>
                </div>

                <div class="dt-form-group">
                    <label class="dt-form-label">Meta Description</label>
                    <textarea id="seoDescInput" class="dt-form-textarea" rows="3" maxlength="5000" oninput="document.getElementById('serpDescDisplay').textContent = this.value; document.getElementById('seoDescCount').textContent = this.value.length + ' / 160';"><?php echo htmlspecialchars($seo_desc, ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <div class="dt-char-meter ok">
                        <span>Optimal length: 140–160 characters</span>
                        <span id="seoDescCount"><?php echo $seoTextLength($seo_desc); ?> / 160</span>
                    </div>
                </div>

                <div class="dt-form-group">
                    <label class="dt-form-label">Focus SEO Keywords</label>
                    <input type="text" id="seoKeywordsInput" class="dt-form-input" maxlength="1000" value="<?php echo htmlspecialchars($seo_keywords, ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="dt-form-group">
                    <label class="dt-form-label" for="seoCanonicalInput">Canonical URL</label>
                    <input type="url" id="seoCanonicalInput" class="dt-form-input" maxlength="255" value="<?= htmlspecialchars($seo_canonical, ENT_QUOTES, 'UTF-8') ?>" placeholder="https://jaihanumantex.in/">
                    <small style="color:#64748b;">Leave blank to use this page’s default canonical URL.</small>
                </div>
                <div class="dt-form-group">
                    <label class="dt-form-label" for="seoOgImageInput">Open Graph Image URL</label>
                    <input type="text" id="seoOgImageInput" class="dt-form-input" maxlength="255" value="<?= htmlspecialchars($seo_og_image, ENT_QUOTES, 'UTF-8') ?>" placeholder="/assets/images/uploads/social-preview.jpg">
                </div>
<script>
window.dtSaveSeoSettings = function(routeSlug) {
    var payload = {
        action: 'save_seo',
        page_route: routeSlug || '/',
        meta_title: (document.getElementById('seoTitleInput')?.value || '').trim(),
        meta_description: (document.getElementById('seoDescInput')?.value || '').trim(),
        meta_keywords: (document.getElementById('seoKeywordsInput')?.value || '').trim(),
        canonical_url: (document.getElementById('seoCanonicalInput')?.value || '').trim(),
        og_image: (document.getElementById('seoOgImageInput')?.value || '').trim()
    };
    window.dtAdminFetch('/api/content.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    })
    .then(function(response) {
        return response.json().then(function(body) { return { ok: response.ok, body: body }; });
    })
    .then(function(result) {
        var res = result.body;
        if (!result.ok || !res || res.success !== true) throw new Error((res && res.message) || 'SEO settings could not be saved.');
        if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast(res.message || 'SEO settings saved!');
    })
    .catch(function(error) { if (window.DT_CATALOGUE) window.DT_CATALOGUE.showToast(error.message || 'Network error saving SEO settings.'); });
};
</script>
            </div>

            <!-- Google SERP Live Snippet Box -->
            <div>
                <label class="dt-form-label">Google Search Result Preview (SERP)</label>
                <div class="dt-serp-preview">
                    <div class="dt-serp-header">
                        <div class="dt-serp-favicon">DT</div>
                        <div class="dt-serp-meta">
                            <div class="dt-serp-sitename">DT Brand's &amp; Jai Hanuman Tex</div>
                    <div class="dt-serp-url">https://jaihanumantex.in<?= htmlspecialchars($seo_route, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>
                    <span class="dt-serp-title" id="serpTitleDisplay"><?php echo htmlspecialchars($seo_title, ENT_QUOTES, 'UTF-8'); ?></span>
                    <div class="dt-serp-snippet" id="serpDescDisplay">
                        <?php echo htmlspecialchars($seo_desc, ENT_QUOTES, 'UTF-8'); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
