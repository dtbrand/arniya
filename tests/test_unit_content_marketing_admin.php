<?php
/**
 * test_unit_content_marketing_admin.php — Section 29 Content & Marketing Admin Unit Tests
 * DT Brand's & Jai Hanuman Tex
 */

declare(strict_types=1);

putenv('APP_ENV=testing');

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ContentManager.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/AdminInput.php';

use DTBrand\Database;
use DTBrand\ContentManager;
use DTBrand\AdminInput;
use DTBrand\HomepageSectionLayout;
use DTBrand\ProductCatalog;

$totalTests = 0;
$passedTests = 0;

function assertTest(bool $condition, string $description): void {
    global $totalTests, $passedTests;
    $totalTests++;
    if ($condition) {
        $passedTests++;
        echo "  [PASS] {$description}\n";
    } else {
        echo "  [FAIL] {$description}\n";
    }
}

assertTest(AdminInput::positiveIdFromQuery(['id' => '42'], 'id') === 42, 'Admin query ID reader preserves a canonical positive ID');
assertTest(AdminInput::positiveIdFromQuery(['id' => ['42']], 'id') === null, 'Admin query ID reader rejects array values without coercion');
assertTest(AdminInput::positiveIdFromQuery(['id' => '0'], 'id') === null
    && AdminInput::positiveIdFromQuery(['id' => '01'], 'id') === null
    && AdminInput::positiveIdFromQuery(['id' => '99999999999'], 'id') === null,
    'Admin query ID reader rejects zero, non-canonical, and oversized values');
assertTest(AdminInput::choiceFromQuery(['tab' => ['history']], 'tab', ['', 'history']) === ''
    && AdminInput::choiceFromQuery(['tab' => 'history'], 'tab', ['', 'history']) === 'history',
    'Admin query choice reader falls back for arrays and preserves supported tabs');
assertTest(!AdminInput::queryEquals(['saved' => ['1']], 'saved', '1')
    && AdminInput::queryEquals(['saved' => '1'], 'saved', '1'),
    'Admin query flag reader rejects arrays and accepts the exact scalar flag');

echo "\n=======================================================\n";
echo "   DT BRAND'S SECTION 29 MARKETING ADMIN TEST SUITE   \n";
echo "=======================================================\n\n";

// Direct marketing admin forms must stop before ContentManager can mutate demo-only in-memory records.
$directWritePages = ['banners', 'sliders', 'homepage', 'collections', 'announcements', 'social', 'share-templates', 'seo', 'curation'];
$liveStorageGuarded = true;
foreach ($directWritePages as $page) {
    $pageSource = file_get_contents(__DIR__ . '/../admin/marketing/' . $page . '.php');
    if (!str_contains($pageSource, "_require_live_content_storage.php")) {
        $liveStorageGuarded = false;
        break;
    }
}
assertTest($liveStorageGuarded, 'All direct marketing ContentManager write pages fail closed when live storage is unavailable');

assertTest(is_file(__DIR__ . '/../admin/marketing/_require_live_content_storage.php'), 'Shared live content storage guard is present');

$aboutPageSource = (string)file_get_contents(__DIR__ . '/../about-us.php');
$aboutEditorSource = (string)file_get_contents(__DIR__ . '/../admin/cms/about.php');
$contactEditorSource = (string)file_get_contents(__DIR__ . '/../admin/cms/contact.php');
assertTest(str_contains($aboutPageSource, "getContactSetting('about_narrative', '', \$contactSettings)")
    && !str_contains($aboutPageSource, '100% Genuine Mill Guarantee')
    && !str_contains($aboutPageSource, '120+ Active Looms')
    && !str_contains($aboutPageSource, '24AAACR4920M1Z2'),
    'Public About page renders saved story content without invented factory or tax claims');
assertTest(str_contains($aboutEditorSource, "trim(\$aboutCfg['about_headline'] ?? '')")
    && str_contains($aboutEditorSource, '$aboutContentReadStatus')
    && str_contains($aboutEditorSource, 'Storage unavailable')
    && str_contains($aboutEditorSource, 'Not saved')
    && !str_contains($aboutEditorSource, '120+ Active Looms')
    && !str_contains($aboutEditorSource, '1994 (Surat, Gujarat)'),
    'About editor uses saved content, marks read availability, and has no fabricated default copy');
assertTest(str_contains($aboutEditorSource, 'disabled aria-disabled="true"')
    && str_contains($aboutEditorSource, "checkCurrentPermission('marketing', 'edit')")
    && str_contains($aboutEditorSource, "checkCurrentPermission('marketing', 'publish')")
    && str_contains($aboutEditorSource, 'Publishing the About page requires both Marketing edit and publish permissions.')
    && str_contains($aboutEditorSource, 'window.dtAdminFetch(\'/api/settings.php\'')
    && !str_contains($aboutEditorSource, 'Published Live')
    && !str_contains($aboutEditorSource, 'published live!'),
    'About editor disables writes on unavailable storage and reports only successful persistence');
assertTest(str_contains($contactEditorSource, "getContactVal('contact_showroom_address', '', \$contactSettings)")
    && str_contains($contactEditorSource, "'contact_support_email' => \$contactSettings['contact_support_email'] ?? ''")
    && str_contains($contactEditorSource, 'PublicContactSettings::resolveSupportEmail([')
    && str_contains($contactEditorSource, 'PublicContactSettings::resolveWhatsAppOverride($contactSettings)')
    && !str_contains($contactEditorSource, '24AAACG1289F1Z4')
    && !str_contains($contactEditorSource, 'Ring Road Textile Market, Surat, Gujarat - 395002'),
    'Contact editor uses saved support email values without inventing unverified address or GSTIN values');
assertTest(str_contains($contactEditorSource, '$contactCanEdit')
    && str_contains($contactEditorSource, "checkCurrentPermission('marketing', 'edit')")
    && str_contains($contactEditorSource, "checkCurrentPermission('marketing', 'publish')")
    && str_contains($contactEditorSource, 'Editing live contact details requires both Marketing edit and publish permissions.')
    && str_contains($contactEditorSource, 'Saved contact details could not be confirmed')
    && str_contains($contactEditorSource, 'window.dtAdminFetch(\'/api/settings.php\'')
    && !str_contains($contactEditorSource, "fetch('/api/settings.php'"),
    'Contact editor is read-only when storage is unavailable and uses the CSRF helper for saves');
$cmsHubSource = (string)file_get_contents(__DIR__ . '/../admin/cms/index.php');
$cmsHomepageSource = (string)file_get_contents(__DIR__ . '/../admin/cms/homepage.php');
$cmsApiSource = (string)file_get_contents(__DIR__ . '/../api/content.php');
assertTest(str_contains($cmsHubSource, 'data-id="<?= (int)$p[\'id\'] ?>"')
    && str_contains($cmsHubSource, "id: Number(document.getElementById('cmsEditId').value || 0)")
    && str_contains($cmsHubSource, "\$cmsCanPublish = \\DTBrand\\AdminSecurityManager::checkCurrentPermission('marketing', 'publish')"),
    'CMS editor sends saved page identity and exposes publication controls only with the publish grant');
assertTest(str_contains($cmsApiSource, "SELECT id, status FROM cms_pages WHERE id = ? AND slug = ? LIMIT 1")
    && str_contains($cmsApiSource, 'A CMS page already uses this slug.')
    && str_contains($cmsApiSource, "!in_array(\$status, ['draft', 'published', 'archived'], true)")
    && str_contains($cmsApiSource, "strtolower(trim(\$slug, '/')) === 'about-us'")
    && str_contains($cmsApiSource, "LOWER(REPLACE(slug, '/', '')) <> 'about-us'")
    && str_contains($cmsHubSource, 'Brand Story (managed in About editor)')
    && str_contains($cmsApiSource, 'strlen($content) > 1048576'),
    'CMS API validates page fields, protects the dedicated Brand Story URL, prevents slug overwrite, and binds edits to the saved ID');
$cmsPublicSource = (string)file_get_contents(__DIR__ . '/../cms-page.php');
$sitemapSource = (string)file_get_contents(__DIR__ . '/../sitemap.php');
assertTest(str_contains($cmsPublicSource, "status = 'published'")
    && str_contains($cmsPublicSource, 'htmlspecialchars(trim($paragraph), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')')
    && str_contains($cmsPublicSource, "header('Location: /about-us', true, 301)")
    && str_contains($cmsHubSource, "'/cms-page.php?' . http_build_query(['slug' => \$pageSlug]")
    && str_contains($sitemapSource, "SELECT slug, updated_at FROM cms_pages WHERE status = 'published'")
    && str_contains($sitemapSource, "strtolower(trim(\$slug, '/')) === 'about-us'"),
    'Public CMS route renders only published pages as escaped text, canonicalizes the reserved Brand Story URL, and avoids duplicate sitemap entries');
assertTest(str_contains($cmsHomepageSource, '$sectionsReadStatus')
    && str_contains($cmsHomepageSource, 'data-initial-active')
    && str_contains($cmsHomepageSource, "dtAdminFetch('/api/content.php'")
    && str_contains($cmsApiSource, 'Homepage sections changed since this page was loaded.')
    && str_contains($cmsApiSource, "checkCurrentPermission('marketing', 'publish')"),
    'Homepage layout fails closed on unavailable storage, preserves complete rows, and requires publish permission for visibility changes');
$marketingHomepageSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/homepage.php');
assertTest(str_contains($marketingHomepageSource, "checkCurrentPermission('marketing', 'create')")
    && str_contains($marketingHomepageSource, "checkCurrentPermission('marketing', 'edit')")
    && str_contains($marketingHomepageSource, "checkCurrentPermission('marketing', 'publish')")
    && str_contains($marketingHomepageSource, "'create_section' => \$homepageCanCreate && \$homepageCanPublish")
    && str_contains($marketingHomepageSource, "'update_section' => \$homepageCanEdit")
    && str_contains($marketingHomepageSource, "array_key_exists('is_active', \$_POST) && !\$homepageCanPublish")
    && str_contains($marketingHomepageSource, "'toggle_active' => \$homepageCanPublish")
    && str_contains($marketingHomepageSource, "document.getElementById('secActive').disabled = true")
    && str_contains($marketingHomepageSource, 'http_response_code(403)'),
    'Direct marketing homepage writes enforce create, edit, and publish permissions server-side');

$adminIdRoutes = [
    '../admin/products/view.php', '../admin/products/edit.php', '../admin/products/add.php', '../admin/products/duplicate.php',
    '../admin/products/categories/view.php', '../admin/products/categories/edit.php', '../admin/products/brands/edit.php',
    '../admin/products/attributes/values.php', '../admin/products/attributes/edit.php', '../admin/products/subcategories/edit.php',
    '../admin/products/variants/view.php', '../admin/products/variants/edit.php',
    '../admin/catalogue/subcategories/view.php', '../admin/catalogue/subcategories/edit.php',
];
foreach ($adminIdRoutes as $routePath) {
    $routeSource = (string)file_get_contents(__DIR__ . '/' . $routePath);
    assertTest(str_contains($routeSource, 'AdminInput::positiveIdFromQuery')
        && !str_contains($routeSource, 'intval($_GET[')
        && !str_contains($routeSource, '(int)$_GET['),
        "Admin route {$routePath} reads positive IDs without array coercion");
}
$variantAliasSource = (string)file_get_contents(__DIR__ . '/../admin/products/variants/view.php')
    . (string)file_get_contents(__DIR__ . '/../admin/products/variants/edit.php');
$attributeAliasSource = (string)file_get_contents(__DIR__ . '/../admin/products/attributes/edit.php');
assertTest(str_contains($variantAliasSource, "'/admin/products/variants/index.php'")
    && str_contains($attributeAliasSource, "'/admin/products/attributes/index.php'")
    && str_contains($variantAliasSource, '$id !== null')
    && str_contains($attributeAliasSource, '$id !== null')
    && !str_contains($variantAliasSource, ' : 1;')
    && !str_contains($attributeAliasSource, ' : 1;'),
    'Invalid or missing legacy variant and attribute IDs return to their list without defaulting to record 1');

$categoryPreviewSource = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/category-preview.php');
$subcategoryFormSource = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/subcategory-form.php');
$merchandisingPanelSource = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/merchandising-panel.php');
$collectionFormSource = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/collection-form.php');
$productExportSource = (string)file_get_contents(__DIR__ . '/../admin/products/exports/index.php');
assertTest(str_contains($categoryPreviewSource, "positiveIdFromQuery(\$_GET, 'preview_category_id')")
    && str_contains($subcategoryFormSource, "positiveIdFromQuery(\$_GET, 'category_id')")
    && str_contains($merchandisingPanelSource, "positiveIdFromQuery(\$_GET, 'category_id')"),
    'Category preview, subcategory form, and merchandising component validate category IDs as scalars');
assertTest(str_contains($collectionFormSource, "queryEquals(\$_GET, 'saved', '1')")
    && str_contains($productExportSource, "choiceFromQuery(\$_GET, 'tab', ['', 'history'])"),
    'Collection saved state and product export tabs reject malformed array flags');

$subcategoryView = (string)file_get_contents(__DIR__ . '/../admin/catalogue/subcategories/view.php');
$merchIncludePosition = strpos($subcategoryView, "include_once __DIR__ . '/../components/merchandising-panel.php'");
$merchParentContextPosition = strpos($subcategoryView, "'id' => (int)(\$subcat['category_id'] ?? 0)");
assertTest($merchParentContextPosition !== false && $merchIncludePosition !== false && $merchParentContextPosition < $merchIncludePosition,
    'Subcategory merchandising panel receives the saved parent category ID');

$subcategoryAdd = (string)file_get_contents(__DIR__ . '/../admin/catalogue/subcategories/add.php');
$subcategoryEdit = (string)file_get_contents(__DIR__ . '/../admin/catalogue/subcategories/edit.php');
$subcategoryForm = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/subcategory-form.php');
$subcategoryJs = (string)file_get_contents(__DIR__ . '/../admin/catalogue/assets/js/subcategories.js');
$subcategoryReorder = (string)file_get_contents(__DIR__ . '/../admin/catalogue/subcategories/reorder.php');
assertTest(str_contains($subcategoryAdd, 'components/subcategory-form.php') && str_contains($subcategoryEdit, 'components/subcategory-form.php')
    && str_contains($subcategoryForm, 'subcategoryParent') && str_contains($subcategoryJs, 'update_subcategory')
    && str_contains($subcategoryJs, 'create_subcategory'),
    'Subcategory create and edit pages use their dedicated subcategory API form');
assertTest(str_contains($subcategoryEdit, 'SELECT id, name, category_id, description, status FROM subcategories WHERE id = ?')
    && !str_contains($subcategoryEdit, 'Kanjivaram Silk'),
    'Subcategory edit loads the requested database record instead of demo data');
assertTest(str_contains($subcategoryReorder, 'not available in the current database schema')
    && !str_contains($subcategoryReorder, "action: 'reorder'"),
    'Subcategory reorder page cannot accidentally reorder parent categories');

$merchApi = (string)file_get_contents(__DIR__ . '/../api/content.php');
$merchPanel = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/merchandising-panel.php');
assertTest(str_contains($merchApi, '$seenPositions[$position]')
    && str_contains($merchApi, '!array_is_list($rawMerchItems)')
    && str_contains($merchPanel, 'new Set(positions).size !== positions.length'),
    'Merchandising rejects malformed rows and duplicate positions instead of silently saving a partial order');

$categoryForm = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/category-form.php');
$categoryEdit = (string)file_get_contents(__DIR__ . '/../admin/catalogue/categories/edit.php');
$categoryTree = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/hierarchy-tree.php');
$categoryReorder = (string)file_get_contents(__DIR__ . '/../admin/catalogue/categories/reorder.php');
$categoryApi = (string)file_get_contents(__DIR__ . '/../api/categories.php');
assertTest(!str_contains($categoryForm, 'catParent') && !str_contains($categoryForm, 'Featured Category')
    && !str_contains($categoryForm, 'Show in Header Mega Menu') && !str_contains($categoryForm, 'Catalogue Display Style'),
    'Category form no longer advertises parent, featured, menu, or layout settings absent from the schema');
assertTest(str_contains($categoryTree, 'data-cat-id=') && str_contains($categoryReorder, 'n.dataset.catId')
    && str_contains($categoryApi, 'The category list changed. Reload it before saving the order.'),
    'Category reorder serializes real IDs and API requires the complete current category set');
assertTest(str_contains($categoryEdit, 'No saved category matches this ID.')
    && str_contains($categoryForm, '$categoryFormDisabled ? \'disabled\' :'),
    'Category edit fails closed when the requested database row is missing');

$categoryTable = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/category-table.php');
$categoryView = (string)file_get_contents(__DIR__ . '/../admin/catalogue/categories/view.php');
$catalogSource = (string)file_get_contents(__DIR__ . '/../src/ProductCatalog.php');
assertTest(str_contains($categoryTable, 'subcategory_count') && str_contains($categoryTable, '<th>Media</th>')
    && !str_contains($categoryTable, '<th>Display Style</th>'),
    'Category table shows real subcategory totals and labels the saved media field accurately');
assertTest(str_contains($categoryView, 'Category not found') && !str_contains($categoryView, "'name' => 'Unknown category'")
    && str_contains($categoryView, 'SELECT MIN(named.id)'),
    'Category detail fails closed and uses the same single-category legacy attribution rule as the catalog');
assertTest(str_contains($catalogSource, 'COUNT(DISTINCT p.id) AS n')
    && str_contains($catalogSource, 'SELECT MIN(named.id)')
    && !str_contains($catalogSource, 'str_contains($lname, \'lehenga\')'),
    'Category product totals use exact saved names or IDs without double-counting mismatched legacy rows or textile-name heuristics');

$catalogueDashboard = (string)file_get_contents(__DIR__ . '/../admin/catalogue/index.php');
assertTest(str_contains($catalogueDashboard, 'getSubcategories(0, false)')
    && str_contains($catalogueDashboard, '$totalSubcategories ?> Subcategories')
    && str_contains($catalogueDashboard, '$dashboardCollectionCount === null')
    && !str_contains($catalogueDashboard, '$totalCats * 2')
    && !str_contains($catalogueDashboard, '$totalCats ?> Curated Collections'),
    'Catalogue dashboard flow uses saved subcategory and collection totals instead of multiplying category counts');

$categoryPreview = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/category-preview.php');
assertTest(str_contains($categoryPreview, 'getCategoriesWithDetails(false)')
    && str_contains($categoryPreview, 'getAll(false)')
    && str_contains($categoryPreview, 'data-preview-width')
    && str_contains($categoryPreview, 'category_slug=')
    && !str_contains($categoryPreview, 'Kanjivaram Gold Zari'),
    'Catalogue preview uses saved category/public products, working viewport controls, and the storefront slug route');

$seoPanel = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/seo-panel.php');
$subcategoryDetail = (string)file_get_contents(__DIR__ . '/../admin/catalogue/subcategories/view.php');
$catalogueJs = (string)file_get_contents(__DIR__ . '/../admin/catalogue/assets/js/catalogue.js');
assertTest(str_contains($seoPanel, '$seoCategoryContext')
    && str_contains($seoPanel, '$seoCategoryIdWasRequested')
    && str_contains($seoPanel, '$seoCollectionIdWasRequested')
    && str_contains($seoPanel, 'disabled')
    && str_contains($subcategoryDetail, 'does not have a dedicated public URL yet')
    && !str_contains($subcategoryDetail, "include_once __DIR__ . '/../components/seo-panel.php'"),
    'SEO editor cannot fall back to another record or homepage when the selected category or collection is missing');
assertTest(str_contains($seoPanel, 'Generate SEO Draft')
    && str_contains($catalogueJs, 'generateSeoDraft: function')
    && str_contains($catalogueJs, 'generateCategoryDescriptionDraft: function')
    && !str_contains($catalogueJs, 'AI SEO Meta Generated'),
    'Local SEO and description templates are labeled as drafts rather than AI generation');

$bannerAddPage = (string)file_get_contents(__DIR__ . '/../admin/catalogue/banners/add.php');
$bannerEditPage = (string)file_get_contents(__DIR__ . '/../admin/catalogue/banners/edit.php');
$catalogueClient = (string)file_get_contents(__DIR__ . '/../admin/catalogue/assets/js/catalogue.js');
assertTest(str_contains($bannerAddPage, 'bannerPreviewTitleDesk') && str_contains($bannerEditPage, 'bannerPreviewTitleDesk')
    && str_contains($bannerAddPage, 'bannerPreviewCtaMob') && str_contains($catalogueClient, 'updateBannerCopyPreview')
    && str_contains($catalogueClient, "targetImgId === 'deskBannerPreview'")
    && !str_contains($bannerAddPage, '₹2,850') && !str_contains($bannerEditPage, '₹3,200'),
    'Banner preview reflects edited copy and uploaded media without invented product cards');
assertTest(str_contains($bannerAddPage, 'generateBannerCopyDraft') && str_contains($bannerEditPage, 'generateBannerCopyDraft')
    && !str_contains($catalogueClient, 'AI Generated Banner Headlines & CTA'),
    'Banner copy helper is accurately labeled as a neutral draft generator');
assertTest(!str_contains($bannerAddPage, 'deskRatioSelect') && !str_contains($bannerEditPage, 'mobileRatioSelect')
    && !str_contains($bannerAddPage, 'Desktop Text Alignment') && !str_contains($bannerEditPage, 'Mobile Behavior')
    && str_contains($bannerAddPage, 'Upload a desktop banner image before saving.')
    && str_contains($bannerEditPage, 'No saved banner matches this ID.'),
    'Banner forms no longer expose unsaved layout controls, require a real desktop image, and fail closed for missing edit IDs');
$contentApi = (string)file_get_contents(__DIR__ . '/../api/content.php');
assertTest(str_contains($contentApi, "SELECT id FROM banners WHERE id = ? LIMIT 1")
    && str_contains($contentApi, 'Banner not found. Reload the banner list and try again.'),
    'Banner update API returns not found instead of success for a stale ID');
$bannerManager = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/banner-manager.php');
assertTest(str_contains($contentApi, 'Banner not found. It may already have been removed.')
    && str_contains($bannerManager, 'aria-pressed=')
    && str_contains($bannerManager, 'aria-label="Toggle status for')
    && str_contains($bannerManager, 'aria-label="Delete banner'),
    'Banner deletion reports stale IDs and list actions are keyboard accessible');

// ── TEST GROUP 1: Banners & Sliders CRUD ──
echo "--- Group 1: Banners & Sliders CRUD ---\n";
$banners = ContentManager::getBanners(true, 'hero');
assertTest(is_array($banners) && count($banners) > 0, "ContentManager::getBanners(true, 'hero') returns active hero slides");
assertTest(ContentManager::getReadStatus('banners') === 'demo', 'Banner reads identify fallback rows as demo data instead of saved database content');

$heroSliders = ContentManager::getHeroSliders(true);
assertTest(is_array($heroSliders) && count($heroSliders) > 0, "ContentManager::getHeroSliders(true) returns slides");

$testBannerId = ContentManager::createBanner([
    'title' => 'Test Silk Weave 2026',
    'subtitle' => 'Exclusive Loom Run',
    'placement' => 'hero',
    'image_url' => '/assets/images/test.jpg',
    'link_url' => '/shop?category=test',
    'button_text' => 'View Silk',
    'status' => 'active'
]);
assertTest($testBannerId > 0, "ContentManager::createBanner creates new banner ID: {$testBannerId}");

$updateOk = ContentManager::updateBanner($testBannerId, ['status' => 'inactive']);
$updatedBanner = null;
foreach (ContentManager::getBanners(false) as $banner) {
    if ((int)($banner['id'] ?? 0) === $testBannerId) { $updatedBanner = $banner; break; }
}
assertTest($updateOk && ($updatedBanner['title'] ?? '') === 'Test Silk Weave 2026'
    && ($updatedBanner['cta_url'] ?? '') === '/shop?category=test'
    && ($updatedBanner['status'] ?? '') === 'inactive',
    'Partial banner status update preserves title and destination');

$deleteOk = ContentManager::deleteBanner($testBannerId);
assertTest($deleteOk, "ContentManager::deleteBanner deletes banner");
assertTest(!ContentManager::deleteBanner($testBannerId), 'ContentManager::deleteBanner reports stale or missing banner IDs as not found');


// ── TEST GROUP 2: Homepage Sections Architecture ──
echo "\n--- Group 2: Homepage Sections Architecture ---\n";
$sections = ContentManager::getHomepageSections(false);
assertTest(is_array($sections) && count($sections) === count(HomepageSectionLayout::definitions()), "ContentManager::getHomepageSections returns the complete storefront template registry");

$layout = HomepageSectionLayout::normalize([
    ['id' => 3, 'section_key' => 'featured_products', 'section_type' => 'product_carousel', 'title' => 'Featured Sarees', 'display_order' => 7, 'is_active' => 1],
    ['id' => 4, 'section_key' => 'deals', 'section_type' => 'product_carousel', 'title' => 'Offers', 'display_order' => 4, 'is_active' => 0],
    ['id' => 8, 'section_key' => 'unsafe_markup', 'section_type' => 'custom_html', 'title' => '<script>bad()</script>', 'display_order' => 1, 'is_active' => 1],
    ['id' => 5, 'section_key' => 'deals', 'section_type' => 'hero_slider', 'title' => 'Wrong type', 'display_order' => 2, 'is_active' => 1],
]);
assertTest(count($layout) === 2
    && ($layout['featured_products']['display_order'] ?? 0) === 7
    && HomepageSectionLayout::attributes($layout, 'featured_products') !== ''
    && str_contains(HomepageSectionLayout::attributes($layout, 'deals'), 'hidden style="display:none"')
    && HomepageSectionLayout::attributes($layout, 'unsafe_markup') === '',
    'Homepage renderer accepts only allowlisted keys with matching public template types');
$homepageIndexSource = (string)file_get_contents(__DIR__ . '/../index.php');
$homepageRenderWiring = str_contains($homepageIndexSource, 'use DTBrand\\HomepageSectionLayout;')
    && str_contains($homepageIndexSource, 'ContentManager::getHomepageSections(false)')
    && str_contains($homepageIndexSource, 'data-homepage-layout-key')
    && str_contains($homepageIndexSource, 'homepage-section-slot');
foreach (array_keys(HomepageSectionLayout::definitions()) as $homepageRenderKey) {
    $homepageRenderWiring = $homepageRenderWiring && str_contains($homepageIndexSource, "homeSectionAttributes('{$homepageRenderKey}')");
}
assertTest($homepageRenderWiring, 'Every allowlisted homepage section is connected to public visibility and ordering controls');

$newSectionKey = 'customer_reviews';
$newSecId = ContentManager::createHomepageSection([
    'section_key' => $newSectionKey,
    'title' => 'Test Spotlight Section',
    'subtitle' => 'Special Spotlight',
    'section_type' => 'review_carousel',
    'display_order' => 99,
    'is_active' => 1
]);
assertTest($newSecId > 0, "ContentManager::createHomepageSection creates section");
$unsupportedSectionId = ContentManager::createHomepageSection([
    'section_key' => 'unmapped_custom_block',
    'title' => 'Unmapped Section',
    'section_type' => 'custom_html',
]);
$invalidOrderSectionId = ContentManager::createHomepageSection([
    'section_key' => 'deals',
    'title' => 'Invalid Order',
    'section_type' => 'product_carousel',
    'display_order' => 100001,
]);
$invalidVisibilitySectionId = ContentManager::createHomepageSection([
    'section_key' => 'featured_products',
    'title' => 'Invalid Visibility',
    'section_type' => 'product_carousel',
    'is_active' => 2,
]);
$duplicateSectionId = ContentManager::createHomepageSection([
    'section_key' => $newSectionKey,
    'title' => 'Overwritten Spotlight Section',
    'section_type' => 'review_carousel',
]);
$createdSection = null;
foreach (ContentManager::getHomepageSections(false) as $section) {
    if ((int)($section['id'] ?? 0) === $newSecId) { $createdSection = $section; break; }
}
assertTest($duplicateSectionId === 0 && $unsupportedSectionId === 0 && $invalidOrderSectionId === 0 && $invalidVisibilitySectionId === 0 && ($createdSection['title'] ?? '') === 'Test Spotlight Section',
    'Homepage create rejects duplicate keys, unsupported templates, and invalid order or visibility values');

$reorderOk = ContentManager::reorderHomepageSections([$newSecId => 15]);
assertTest($reorderOk, "ContentManager::reorderHomepageSections reorders successfully");

$previousReorderPdo = Database::getConnection();
$previousReorderMock = Database::isMockMode();
$reorderFixture = new \PDO('sqlite::memory:');
$reorderFixture->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$reorderFixture->exec("CREATE TABLE homepage_sections (id INTEGER PRIMARY KEY, display_order INTEGER NOT NULL, updated_at TEXT);
    INSERT INTO homepage_sections (id, display_order) VALUES (1, 1), (2, 2);
    CREATE TRIGGER reject_second_homepage_reorder BEFORE UPDATE ON homepage_sections WHEN OLD.id = 2
    BEGIN SELECT RAISE(ABORT, 'homepage section write rejected'); END;");
Database::setPdo($reorderFixture, false);
$partialReorderRejected = !ContentManager::reorderHomepageSections([1 => 10])
    && (int)$reorderFixture->query('SELECT display_order FROM homepage_sections WHERE id = 1')->fetchColumn() === 1
    && (int)$reorderFixture->query('SELECT display_order FROM homepage_sections WHERE id = 2')->fetchColumn() === 2;
assertTest($partialReorderRejected, 'Homepage section reorder rejects a stale incomplete section map without writing rows');
$failedReorderIsAtomic = !ContentManager::reorderHomepageSections([1 => 10, 2 => 20])
    && $reorderFixture->query('SELECT display_order FROM homepage_sections WHERE id = 1')->fetchColumn() === 1
    && $reorderFixture->query('SELECT display_order FROM homepage_sections WHERE id = 2')->fetchColumn() === 2;
assertTest($failedReorderIsAtomic, 'Homepage section reorder rolls back earlier rows when a later row write fails');
$reorderFixture->exec('DROP TRIGGER reject_second_homepage_reorder');
$successfulReorderUpdatesEveryRow = ContentManager::reorderHomepageSections([1 => 10, 2 => 20])
    && (int)$reorderFixture->query('SELECT display_order FROM homepage_sections WHERE id = 1')->fetchColumn() === 10
    && (int)$reorderFixture->query('SELECT display_order FROM homepage_sections WHERE id = 2')->fetchColumn() === 20;
assertTest($successfulReorderUpdatesEveryRow, 'Homepage section reorder commits every requested row together');
Database::setPdo($previousReorderPdo, $previousReorderMock);

$previousSectionCreatePdo = Database::getConnection();
$previousSectionCreateMock = Database::isMockMode();
$sectionCreateFixture = new \PDO('sqlite::memory:');
$sectionCreateFixture->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$sectionCreateFixture->exec("CREATE TABLE homepage_sections (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    section_key TEXT NOT NULL UNIQUE,
    title TEXT NOT NULL,
    subtitle TEXT,
    section_type TEXT NOT NULL,
    display_order INTEGER NOT NULL,
    is_active INTEGER NOT NULL,
    config_json TEXT,
    updated_at TEXT
);
INSERT INTO homepage_sections (id, section_key, title, section_type, display_order, is_active) VALUES (7, 'saved_section', 'Saved Section', 'product_grid', 1, 1);");
Database::setPdo($sectionCreateFixture, false);
$databaseCreatedSectionId = ContentManager::createHomepageSection([
    'section_key' => 'customer_reviews',
    'title' => 'New Section',
    'section_type' => 'review_carousel',
]);
$databaseCreatedRowId = (int)$sectionCreateFixture->query("SELECT id FROM homepage_sections WHERE section_key = 'customer_reviews'")->fetchColumn();
$databaseDuplicateRejected = ContentManager::createHomepageSection([
    'section_key' => 'customer_reviews',
    'title' => 'Must Not Replace Saved Section',
    'section_type' => 'review_carousel',
]) === 0;
$databaseExistingTitle = (string)$sectionCreateFixture->query("SELECT title FROM homepage_sections WHERE section_key = 'customer_reviews'")->fetchColumn();
$databaseInvalidOrderUpdate = !ContentManager::updateHomepageSection($databaseCreatedSectionId, ['display_order' => 100001]);
$databaseInvalidVisibilityUpdate = !ContentManager::updateHomepageSection($databaseCreatedSectionId, ['is_active' => 2]);
$databaseCreatedState = $sectionCreateFixture->query("SELECT display_order, is_active FROM homepage_sections WHERE section_key = 'customer_reviews'")->fetch(\PDO::FETCH_ASSOC);
assertTest($databaseCreatedSectionId === 8 && $databaseCreatedRowId === 8,
    'Database homepage create returns the inserted row ID instead of a success sentinel');
assertTest($databaseDuplicateRejected && $databaseExistingTitle === 'New Section'
    && $databaseInvalidOrderUpdate && $databaseInvalidVisibilityUpdate
    && (int)($databaseCreatedState['display_order'] ?? -1) === 1
    && (int)($databaseCreatedState['is_active'] ?? -1) === 1,
    'Database homepage writes reject duplicate keys and invalid state without changing existing rows');
Database::setPdo($previousSectionCreatePdo, $previousSectionCreateMock);


// ── TEST GROUP 3: Curated Collections Studio ──
echo "\n--- Group 3: Curated Collections Studio ---\n";
$collectionFormHandler = (string)file_get_contents(__DIR__ . '/../admin/catalogue/collections/form-handler.php');
$collectionForm = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/collection-form.php');
assertTest(str_contains($collectionForm, 'maxlength="255"')
    && str_contains($collectionFormHandler, 'strlen($imageUrl) > 255')
    && str_contains($collectionFormHandler, "status IN ('in_stock', 'low_stock', 'out_of_stock')")
    && str_contains($collectionFormHandler, '!is_string($_POST[$field])')
    && str_contains($collectionFormHandler, 'array_is_list($rawIds)'),
    'Collection admin validates schema-sized safe image URLs and only assigns published catalog products');
$collections = ContentManager::getCuratedCollections(true);
assertTest(is_array($collections) && count($collections) >= 3, "ContentManager::getCuratedCollections returns active collections");

$firstColSlug = $collections[0]['slug'] ?? 'surat-wedding-silks';
$colBySlug = ContentManager::getCuratedCollectionBySlug($firstColSlug);
assertTest($colBySlug !== null && ($colBySlug['slug'] ?? '') === $firstColSlug, "ContentManager::getCuratedCollectionBySlug finds collection by slug '{$firstColSlug}'");

$newColId = ContentManager::createCuratedCollection([
    'title' => 'Test Royal Georgette',
    'slug' => 'test-royal-georgette',
    'tagline' => 'Partywear Georgette',
    'image_url' => '/assets/images/test-geo.jpg',
    'product_ids' => [1, 2, 2, 0],
    'status' => 'active'
]);
assertTest($newColId > 0, "ContentManager::createCuratedCollection creates collection ID: {$newColId}");

$partialCollectionUpdate = ContentManager::updateCuratedCollection($newColId, ['status' => 'inactive']);
$preservedCollection = ContentManager::getCuratedCollectionBySlug('test-royal-georgette');
assertTest($partialCollectionUpdate && ($preservedCollection['title'] ?? '') === 'Test Royal Georgette'
    && ($preservedCollection['status'] ?? '') === 'inactive'
    && ($preservedCollection['product_ids_json'] ?? '') === '[1,2]',
    'Partial collection status update preserves metadata and assigned products');

$delColOk = ContentManager::deleteCuratedCollection($newColId);
assertTest($delColOk, "ContentManager::deleteCuratedCollection deletes collection");
assertTest(!ContentManager::deleteCuratedCollection($newColId), 'ContentManager::deleteCuratedCollection reports stale IDs as not found');


// ── TEST GROUP 4: Product Curation & Pinned Reels ──
echo "\n--- Group 4: Product Curation & Pinned Reels ---\n";
$featuredIds = ContentManager::getCuratedProductIds('featured');
assertTest(is_array($featuredIds) && count($featuredIds) > 0, "ContentManager::getCuratedProductIds('featured') returns array of product IDs");

$featuredProducts = ContentManager::getCuratedProducts('featured', true);
assertTest(is_array($featuredProducts) && count($featuredProducts) > 0, "ContentManager::getCuratedProducts('featured') resolves product objects");
assertTest(isset($featuredProducts[0]['title']) || isset($featuredProducts[0]['name']), "Resolved curated product contains name/title");

$setOk = ContentManager::setCuratedProducts('featured', [1, 2]);
assertTest($setOk, "ContentManager::setCuratedProducts('featured', [1, 2]) persists successfully");


// ── TEST GROUP 5: Announcements & Topbar Marquee ──
echo "\n--- Group 5: Announcements & Topbar Marquee ---\n";
$announcementAdminPage = (string)file_get_contents(__DIR__ . '/../admin/marketing/announcements.php');
$topbarPreviewSelection = str_contains($announcementAdminPage, '$topbarPreviewAnnouncements = array_values(array_filter(')
    && str_contains($announcementAdminPage, "static fn(\$announcement): bool => (\$announcement['placement'] ?? 'topbar') === 'topbar'")
    && str_contains($announcementAdminPage, '$firstActive = $topbarPreviewAnnouncements[0] ?? null;')
    && str_contains($announcementAdminPage, '<span>Announcement List</span>');
assertTest($topbarPreviewSelection, 'Announcement preview selects active topbar records and the table label includes inactive rows');
$announcements = ContentManager::getAnnouncements(true);
assertTest(is_array($announcements) && count($announcements) > 0, "ContentManager::getAnnouncements returns active announcements");

$newAnnId = ContentManager::createAnnouncement([
    'title' => 'Test Notice',
    'message' => 'Loom Maintenance Alert for Weekend',
    'link_url' => '/shop',
    'placement' => 'topbar',
    'status' => 'active'
]);
assertTest($newAnnId > 0, "ContentManager::createAnnouncement creates announcement ID: {$newAnnId}");

$updAnnOk = ContentManager::updateAnnouncement($newAnnId, ['status' => 'inactive']);
$updatedAnnouncement = null;
foreach (ContentManager::getAnnouncements(false) as $announcement) {
    if ((int)($announcement['id'] ?? 0) === $newAnnId) { $updatedAnnouncement = $announcement; break; }
}
assertTest($updAnnOk && ($updatedAnnouncement['message'] ?? '') === 'Loom Maintenance Alert for Weekend'
    && ($updatedAnnouncement['link_url'] ?? '') === '/shop'
    && ($updatedAnnouncement['status'] ?? '') === 'inactive',
    'Partial announcement status update preserves message and destination');

$delAnnOk = ContentManager::deleteAnnouncement($newAnnId);
assertTest($delAnnOk, "ContentManager::deleteAnnouncement deletes announcement");
assertTest(!ContentManager::deleteAnnouncement($newAnnId), 'ContentManager::deleteAnnouncement reports stale IDs as not found');


// ── TEST GROUP 6: SEO & OpenGraph Studio ──
echo "\n--- Group 6: SEO & OpenGraph Studio ---\n";
$seoHome = ContentManager::getSeoMetadata('/');
assertTest(is_array($seoHome) && !empty($seoHome['meta_title']), "ContentManager::getSeoMetadata('/') returns title tag");

$setSeoOk = ContentManager::setSeoMetadata('/wholesale', [
    'meta_title' => 'B2B Wholesale Loom Sarees Surat — DT Brand\'s',
    'meta_description' => 'Direct loom wholesale sourcing for boutiques and resellers across India.',
    'meta_keywords' => 'wholesale sarees, surat mill, loom pricing',
    'canonical_url' => 'https://jaihanumantex.in/wholesale'
]);
assertTest($setSeoOk, "ContentManager::setSeoMetadata persists SEO metadata for /wholesale");

$seoWholesale = ContentManager::getSeoMetadata('/wholesale');
assertTest(($seoWholesale['meta_title'] ?? '') === 'B2B Wholesale Loom Sarees Surat — DT Brand\'s', "Verified updated SEO metadata title for /wholesale");


// ── TEST GROUP 7: Share Templates & WhatsApp Interpolation ──
echo "\n--- Group 7: Share Templates & WhatsApp Interpolation ---\n";
$templates = ContentManager::getShareTemplates();
assertTest(is_array($templates) && count($templates) > 0, "ContentManager::getShareTemplates returns templates");

$tpl = ContentManager::getShareTemplateByKey('reseller_product_card');
assertTest($tpl !== null && !empty($tpl['content_body']), "ContentManager::getShareTemplateByKey('reseller_product_card') returns template");
$missingTpl = ContentManager::getShareTemplateByKey('missing-template-key');
assertTest($missingTpl === null, 'Unknown share-template key does not return an unrelated template');

$rendered = ContentManager::renderShareTemplate("Product: {product_title} | Price: Rs {reseller_price}", [
    'product_title' => 'Pure Paithani',
    'reseller_price' => '2450'
]);
assertTest($rendered === "Product: Pure Paithani | Price: Rs 2450", "ContentManager::renderShareTemplate interpolates variables correctly");
$testTemplateId = ContentManager::createShareTemplate([
    'template_key' => 'test_stale_delete',
    'channel' => 'whatsapp',
    'title' => 'Stale Delete Regression',
    'content_body' => 'Fixture content'
]);
$templateDeleteSucceeded = $testTemplateId > 0 && ContentManager::deleteShareTemplate($testTemplateId);
assertTest($templateDeleteSucceeded && !ContentManager::deleteShareTemplate($testTemplateId), 'Share-template deletion reports stale IDs as not found');
assertTest(!ContentManager::updateShareTemplate($testTemplateId, ['title' => 'Stale template']), 'Share-template updates report stale IDs as not found');


// ── TEST GROUP 8: Social Channels & Concierge ──
echo "\n--- Group 8: Social Channels & Concierge ---\n";
$channels = ContentManager::getSocialChannels(true);
assertTest(is_array($channels) && count($channels) >= 3, "ContentManager::getSocialChannels returns verified social channels");

$hasWa = false;
foreach ($channels as $c) {
    if (($c['channel_key'] ?? $c['platform'] ?? '') === 'whatsapp') {
        $hasWa = true;
        break;
    }
}
assertTest($hasWa, "Verified official WhatsApp concierge exists in channels list");

$testChannelId = ContentManager::createSocialChannel([
    'channel_key' => 'test_social',
    'title' => 'Test Social',
    'url' => 'https://example.com/test',
    'status' => 'active'
]);
$testChannelUpdated = ContentManager::updateSocialChannel($testChannelId, ['status' => 'inactive']);
$inactiveChannels = ContentManager::getSocialChannels(false);
$inactiveChannel = null;
foreach ($inactiveChannels as $channel) {
    if ((int)($channel['id'] ?? 0) === $testChannelId) { $inactiveChannel = $channel; break; }
}
$activeChannels = ContentManager::getSocialChannels(true);
$activeChannelIds = array_map(static fn($channel) => (int)($channel['id'] ?? 0), $activeChannels);
assertTest($testChannelUpdated && ($inactiveChannel['status'] ?? '') === 'inactive'
    && !in_array($testChannelId, $activeChannelIds, true),
    'Social-channel status update removes the channel from active results');
$socialDeleteSucceeded = $testChannelId > 0 && ContentManager::deleteSocialChannel($testChannelId);
assertTest($socialDeleteSucceeded && !ContentManager::deleteSocialChannel($testChannelId), 'Social-channel deletion reports stale IDs as not found');
assertTest(!ContentManager::updateSocialChannel($testChannelId, ['status' => 'active']), 'Social-channel updates report stale IDs as not found');

$previousSocialPdo = Database::getConnection();
$previousSocialMock = Database::isMockMode();
$socialFixture = new \PDO('sqlite::memory:');
$socialFixture->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$socialFixture->exec("CREATE TABLE social_channels (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    platform TEXT NOT NULL UNIQUE,
    display_name TEXT NOT NULL,
    handle TEXT NULL,
    account_url TEXT NOT NULL,
    icon_key TEXT NOT NULL DEFAULT 'globe',
    is_active INTEGER NOT NULL DEFAULT 0,
    sort_order INTEGER NOT NULL DEFAULT 1,
    updated_at TEXT DEFAULT CURRENT_TIMESTAMP
)");
Database::setPdo($socialFixture, false);
$dbInactiveId = ContentManager::createSocialChannel([
    'channel_key' => 'db_inactive', 'title' => 'Database Fixture', 'handle' => '@fixture',
    'url' => 'https://example.com/fixture', 'display_order' => '4', 'status' => 'inactive'
]);
$dbUpdateSafe = $dbInactiveId > 0 && ContentManager::updateSocialChannel($dbInactiveId, [
    'title' => ' Updated Fixture ', 'handle' => ' @updated ', 'url' => ' https://example.com/updated ',
    'display_order' => '7', 'status' => 'inactive'
]);
$normalizedSocialRow = $dbInactiveId > 0
    ? $socialFixture->query('SELECT display_name, handle, account_url, sort_order FROM social_channels WHERE id = ' . (int)$dbInactiveId)->fetch(\PDO::FETCH_ASSOC)
    : false;
$unsafeCreatedId = ContentManager::createSocialChannel([
    'channel_key' => 'bad_scheme', 'title' => 'Unsafe Scheme', 'url' => 'javascript:alert(1)', 'status' => 'active'
]);
$socialFixture->exec("INSERT INTO social_channels (platform, display_name, account_url, icon_key, is_active, sort_order) VALUES ('legacy_bad_url', 'Legacy Unsafe URL', 'javascript:alert(2)', 'globe', 1, 5)");
$socialDbRows = ContentManager::getSocialChannels(false);
$fixtureInactive = null;
$fixtureLegacyBadUrl = null;
foreach ($socialDbRows as $socialRow) {
    if ((int)($socialRow['id'] ?? 0) === $dbInactiveId) $fixtureInactive = $socialRow;
    if (($socialRow['platform'] ?? '') === 'legacy_bad_url') $fixtureLegacyBadUrl = $socialRow;
}
$dbUpdateUnsafeUrl = $dbInactiveId > 0 && ContentManager::updateSocialChannel($dbInactiveId, ['url' => 'data:text/html,unsafe']);
$activeSocialRows = ContentManager::getSocialChannels(true);
$activeSocialIds = array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $activeSocialRows);
Database::setPdo($previousSocialPdo, $previousSocialMock);
assertTest($dbInactiveId > 0 && ($fixtureInactive['channel_key'] ?? '') === 'db_inactive'
    && ($fixtureInactive['handle'] ?? '') === '@updated' && ($fixtureInactive['status'] ?? '') === 'inactive'
    && !in_array($dbInactiveId, $activeSocialIds, true)
    && $dbUpdateSafe && ($normalizedSocialRow['display_name'] ?? '') === 'Updated Fixture'
    && ($normalizedSocialRow['handle'] ?? '') === '@updated' && ($normalizedSocialRow['account_url'] ?? '') === 'https://example.com/updated'
    && (int)($normalizedSocialRow['sort_order'] ?? -1) === 7,
    'Social channel writes match the persisted schema, map platform/handle fields, and honor inactive creation status');
assertTest($unsafeCreatedId === 0 && !$dbUpdateUnsafeUrl && ($fixtureLegacyBadUrl['url'] ?? null) === '',
    'Social channel writes reject non-HTTP URLs and unsafe legacy links are not returned as clickable URLs');
assertTest(ContentManager::isValidSocialChannelUrl('https://example.com/channel')
    && !ContentManager::isValidSocialChannelUrl('javascript:alert(1)')
    && !ContentManager::isValidSocialChannelUrl('https://user@example.com/channel'),
    'Social channel URL validation accepts public HTTP(S) links and rejects script or credential-bearing URLs');

$socialEditorSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/social.php');
$socialManagerSource = (string)file_get_contents(__DIR__ . '/../src/ContentManager.php');
$socialMigrationSource = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_18_000002_add_social_channel_handle.sql');
assertTest(str_contains($socialManagerSource, 'INSERT INTO `social_channels` (`platform`, `display_name`, `handle`, `account_url`, `icon_key`, `is_active`, `sort_order`)')
    && !str_contains($socialManagerSource, '`channel_key`, `platform`')
    && str_contains($socialMigrationSource, "COLUMN_NAME = 'handle'")
    && str_contains($socialEditorSource, "'status' => \$readPostText('status')"),
    'Social channel writer matches the base table columns, adds the handle compatibly, and saves the selected status');
assertTest(str_contains($socialEditorSource, 'ContentManager::isValidSocialChannelUrl($rawChannelUrl)')
    && str_contains($socialEditorSource, 'rel="noopener noreferrer"')
    && str_contains($socialEditorSource, 'Preview unavailable'),
    'Social editor disables unsafe stored links and isolates safe external previews');
assertTest(str_contains($socialEditorSource, 'window.requestSocialChannelDelete')
    && str_contains($socialEditorSource, 'window.confirmSocialChannelDelete')
    && str_contains($socialEditorSource, 'aria-modal="true"')
    && !str_contains($socialEditorSource, 'confirm('),
    'Social channel removal uses the accessible styled confirmation dialog instead of a browser prompt');


// ── TEST GROUP 9: Public API (api/content.php) Simulation ──
echo "\n--- Group 9: Public API (api/content.php) Simulation ---\n";

function simulateApi(string $action): array {
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_GET['action'] = $action;
    ob_start();
    include __DIR__ . '/../api/content.php';
    $out = ob_get_clean();
    $data = json_decode($out, true);
    return is_array($data) ? $data : ['raw' => $out];
}

$apiHomepage = simulateApi('homepage');
assertTest(($apiHomepage['success'] ?? false) === true, "api/content.php?action=homepage responds success: true");
assertTest(isset($apiHomepage['data']['sections']), "api/content.php?action=homepage contains sections array");
assertTest(isset($apiHomepage['data']['hero_banners']), "api/content.php?action=homepage contains hero_banners array");

$apiBanners = simulateApi('banners');
assertTest(($apiBanners['success'] ?? false) === true && isset($apiBanners['banners']), "api/content.php?action=banners responds with banners array");

$bannerRenderer = (string)file_get_contents(__DIR__ . '/../src/BannerRenderer.php');
$homepageSource = (string)file_get_contents(__DIR__ . '/../index.php');
$recSectionStart = strpos($homepageSource, 'SECTION 20: CATALOG BROWSE');
$recSectionEnd = strpos($homepageSource, 'SECTION 21: RECENTLY VIEWED');
$recommendationMarkup = ($recSectionStart !== false && $recSectionEnd !== false && $recSectionEnd > $recSectionStart)
    ? substr($homepageSource, $recSectionStart, $recSectionEnd - $recSectionStart)
    : '';
$reviewSectionStart = strpos($homepageSource, 'SECTION 26: PUBLISHED CUSTOMER REVIEWS');
$reviewSectionEnd = strpos($homepageSource, 'SECTION 29: PRODUCT VIDEO FEED');
$reviewMarkup = ($reviewSectionStart !== false && $reviewSectionEnd !== false && $reviewSectionEnd > $reviewSectionStart)
    ? substr($homepageSource, $reviewSectionStart, $reviewSectionEnd - $reviewSectionStart)
    : '';
$legacyBannerAdmin = (string)file_get_contents(__DIR__ . '/../admin/marketing/banners.php');
$contentApiSource = (string)file_get_contents(__DIR__ . '/../api/content.php');
$shopPage = (string)file_get_contents(__DIR__ . '/../shop.php');
$shopScript = (string)file_get_contents(__DIR__ . '/../assets/js/shop.js');
$collectionPage = (string)file_get_contents(__DIR__ . '/../collection.php');
$checkoutComponent = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
$footerPartial = (string)file_get_contents(__DIR__ . '/../includes/footer.php');
assertTest(str_contains($shopPage, "BannerRenderer::render('category_header')")
    && str_contains($shopPage, "BannerRenderer::render('whatsapp_catalog')")
    && str_contains($collectionPage, "BannerRenderer::render('collection_spotlight')")
    && str_contains($checkoutComponent, "BannerRenderer::render('checkout_offer'")
    && str_contains($footerPartial, "BannerRenderer::render('footer_ribbon'"),
    'Every configurable non-hero banner placement is rendered by its storefront route');
assertTest(str_contains($bannerRenderer, 'htmlspecialchars((string)$value')
    && str_contains($bannerRenderer, "!str_starts_with(\$url")
    && str_contains($bannerRenderer, "=== 'https'")
    && str_contains($bannerRenderer, 'image_mobile')
    && str_contains($bannerRenderer, '$image ==='),
    'Banner rendering escapes output, restricts external links to HTTPS, and selects mobile media safely');
assertTest(str_contains($homepageSource, "'image_mobile' => \$mobileSlideImage")
    && str_contains($homepageSource, '<source media="(max-width: 640px)" srcset=')
    && str_contains($homepageSource, "str_contains(\$slideLink, '\\\\')")
    && str_contains($contentApiSource, "str_contains(\$url, '\\\\')")
    && !str_contains($contentApiSource, "preg_match('/[\\r\\n\\x00\\\\]/'"),
    'Homepage uses configured mobile hero media and homepage/API links reject backslashes without malformed regular expressions');
$bannerAdminList = (string)file_get_contents(__DIR__ . '/../admin/catalogue/components/banner-manager.php');
assertTest(str_contains($bannerAdminList, 'ORDER BY display_order ASC, id DESC')
    && str_contains((string)file_get_contents(__DIR__ . '/../src/ContentManager.php'), 'ORDER BY `display_order` ASC, `id` DESC'),
    'Banner admin list uses the same deterministic priority tie-breaker as storefront banner queries');
assertTest(str_contains($homepageSource, "BannerRenderer::render('promo_banner', 'dt-placement-banner--strip')")
    && str_contains($legacyBannerAdmin, "\$p === 'promo_banner' || \$p === 'promo_strip'")
    && str_contains((string)file_get_contents(__DIR__ . '/../src/ContentManager.php'), "'promo_strip' => 'promo_banner'"),
    'Legacy marketing Promo Strip aliases render on the homepage and count in the admin KPI');
assertTest($recommendationMarkup !== ''
    && str_contains($recommendationMarkup, 'ProductCatalog::getPriceDisplay($p, $currentUserRole)')
    && str_contains($recommendationMarkup, "\$p['reviews_count']")
    && str_contains($recommendationMarkup, 'data-category-filter=')
    && !str_contains($recommendationMarkup, 'array_merge($products, $products)')
    && !str_contains($recommendationMarkup, 'AI PERSONALIZED PICKS')
    && !str_contains($recommendationMarkup, '98% Match Rate')
    && !str_contains($recommendationMarkup, '4.9')
    && !str_contains($recommendationMarkup, 'round($p[\'price\'] * 0.4)'),
    'Homepage catalog cards use role-safe prices and saved review/sale data without duplicate or fabricated recommendation metrics');
assertTest($reviewMarkup !== ''
    && str_contains($reviewMarkup, 'foreach ($dbApprovedReviews as $revRow)')
    && str_contains($reviewMarkup, 'if (!empty($reviewsReadAvailable))')
    && !str_contains($reviewMarkup, '50,000+')
    && !str_contains($reviewMarkup, '4.9/5')
    && !str_contains($reviewMarkup, 'Verified Storefront Review')
    && !str_contains($reviewMarkup, 'Sunita Mehta')
    && str_contains($homepageSource, '$reviewStmt = $db->query(')
    && str_contains($homepageSource, 'fetchAll(\\PDO::FETCH_ASSOC)')
    && str_contains($homepageSource, "r.rating BETWEEN 1 AND 5")
    && str_contains($homepageSource, 'TRIM(COALESCE(r.review_text'),
    'Homepage review section displays only successfully read approved customer records and removes fabricated aggregate claims and testimonials');

$dealSectionStart = strpos($homepageSource, 'SECTION 11: CURRENT CATALOG OFFERS');
$dealSectionEnd = strpos($homepageSource, 'SECTION 19: COLLECTION BANNERS');
$dealMarkup = ($dealSectionStart !== false && $dealSectionEnd !== false && $dealSectionEnd > $dealSectionStart)
    ? substr($homepageSource, $dealSectionStart, $dealSectionEnd - $dealSectionStart)
    : '';
$reelSectionStart = strpos($homepageSource, 'SECTION 29: PRODUCT VIDEO FEED');
$reelSectionEnd = strpos($homepageSource, 'SECTION 30: WHATSAPP CONCIERGE CTA');
$reelMarkup = ($reelSectionStart !== false && $reelSectionEnd !== false && $reelSectionEnd > $reelSectionStart)
    ? substr($homepageSource, $reelSectionStart, $reelSectionEnd - $reelSectionStart)
    : '';
$homeScript = (string)file_get_contents(__DIR__ . '/../assets/js/home.js');
assertTest($dealMarkup !== ''
    && str_contains($homepageSource, 'ProductCatalog::getPriceDisplay($dealCandidate, $currentUserRole)')
    && str_contains($dealMarkup, 'ProductCatalog::getPriceDisplay($p, $currentUserRole)')
    && str_contains($dealMarkup, '$dealStockQty = (int)($p[\'stock_qty\'] ?? 0)')
    && !str_contains($dealMarkup, 'Deal of the Day — Up to 30% OFF')
    && !str_contains($dealMarkup, 'dealCountdownBox')
    && !str_contains($dealMarkup, "?? 12")
    && !str_contains($dealMarkup, '$dealStockQty = 8'),
    'Homepage deal cards use role-aware catalog prices and saved in-stock inventory without fixed discount claims, fake countdowns, or guessed stock');
assertTest($reelMarkup !== ''
    && !str_contains($reelMarkup, '$homeReelProducts = $products')
    && str_contains($reelMarkup, 'ProductCatalog::getPriceDisplay($rp, $currentUserRole)')
    && str_contains($reelMarkup, 'PRODUCT VIDEO')
    && str_contains($reelMarkup, "event.key==='Enter'||event.key===' '")
    && !str_contains($reelMarkup, 'LIVE VIDEO')
    && !str_contains($reelMarkup, "'ORIGINAL'")
    && !str_contains($reelMarkup, '100% authentic silk'),
    'Homepage video rail is limited to products with video media and uses role-aware prices and accurate labels');
assertTest(!str_contains($homeScript, 'function startDealCountdown') && !str_contains($homeScript, 'cdHours'),
    'Homepage no longer runs a fabricated end-of-day countdown without a scheduled campaign');
$categorySectionStart = strpos($homepageSource, 'SECTION 5: SHOP BY CATEGORY');
$categorySectionEnd = strpos($homepageSource, 'SECTION 6: TRENDING NOW');
$categoryMarkup = ($categorySectionStart !== false && $categorySectionEnd !== false && $categorySectionEnd > $categorySectionStart)
    ? substr($homepageSource, $categorySectionStart, $categorySectionEnd - $categorySectionStart)
    : '';
$heroMarkup = ($categorySectionStart !== false) ? substr($homepageSource, 0, $categorySectionStart) : '';
assertTest(str_contains($homepageSource, '!empty($cd[\'image\'])')
    && str_contains($homepageSource, "'img' => '/assets/images/no-image.svg'")
    && str_contains($categoryMarkup, '<a class="home-cat-card" href=')
    && str_contains($homepageSource, 'if ($cCount < 1) continue')
    && str_contains($categoryMarkup, '<?php if (!empty($categoriesList)): ?>')
    && !str_contains($homepageSource, 'Verified Mill')
    && !str_contains($homepageSource, 'Direct Surat Wholesale')
    && !str_contains($homepageSource, "'/assets/images/product' . ((\$idx % 8) + 1)")
    && !str_contains($homepageSource, 'Exclusive Collection'),
    'Homepage category cards use saved category photos and real links, with a neutral fallback instead of rotating unrelated product photos or invented mill claims');
assertTest(str_contains($heroMarkup, 'FEATURED COLLECTION')
    && !str_contains($heroMarkup, 'NEW ARRIVALS 2026')
    && !str_contains($heroMarkup, 'Surat Factory Rates. Zero Middlemen.')
    && !str_contains($heroMarkup, 'Watch Live Draping')
    && !str_contains($heroMarkup, 'FACTORY DIRECT B2B')
    && !str_contains($homepageSource, 'available live on WhatsApp')
    && str_contains($homepageSource, 'rel="noopener noreferrer" class="home-wa-btn"')
    && !str_contains($homepageSource, 'coyu-sound-toggle'),
    'Homepage fallback campaign and support copy avoid unverifiable live claims and do not display audio controls for image slides');
assertTest(str_contains($homepageSource, '<a href="/shop.php" class="quick-card card-shop">')
    && str_contains($homepageSource, '<a href="#section-deals" class="quick-card card-offers">')
    && str_contains($homepageSource, '<?php if (!empty($dealProducts)): ?><a href="#section-deals"')
    && !str_contains($homepageSource, '#section-offers')
    && !str_contains($homepageSource, "getElementById('section-trending').scrollIntoView")
    && str_contains($homepageSource, 'Browse Products by Discount')
    && str_contains($homepageSource, 'href="/shop.php?sort=discount"')
    && str_contains($shopScript, "new URLSearchParams(window.location.search).get('sort')")
    && str_contains($shopScript, "window.masterFilterState.sortBy = requestedSort")
    && str_contains($shopScript, "st.sortBy === 'newest'")
    && str_contains($shopScript, 'Date.parse(a.dataset.createdAt')
    && str_contains($shopPage, 'data-created-at=')
    && str_contains((string)file_get_contents(__DIR__ . '/../src/ProductCatalog.php'), '\'created_at\' => trim((string)($r[\'created_at\'] ?? \'\'))')
    && str_contains($shopScript, 'ptbSort.value = window.masterFilterState.sortBy'),
    'Homepage shortcuts avoid dead anchors, hide offers when no eligible deals exist, and the discount browse link selects a real role-aware sort');
$homepageCss = (string)file_get_contents(__DIR__ . '/../assets/css/home.css');
$productCardStart = strpos($homepageSource, '<article class="product-card" role="listitem"');
$productCardEnd = strpos($homepageSource, '</article>', $productCardStart !== false ? $productCardStart : 0);
$productCardMarkup = ($productCardStart !== false && $productCardEnd !== false && $productCardEnd > $productCardStart)
    ? substr($homepageSource, $productCardStart, $productCardEnd - $productCardStart)
    : '';
assertTest($productCardMarkup !== ''
    && !str_contains($productCardMarkup, 'aria-hidden="true"')
    && str_contains($productCardMarkup, 'aria-label="Quick view <?= htmlspecialchars((string)$p[\'name\']')
    && str_contains($homepageCss, '.product-card:focus-within .card-quick-view')
    && str_contains($productCardMarkup, "this.src='/assets/images/no-image.svg'")
    && !str_contains($productCardMarkup, "this.src='/assets/images/product1.png'"),
    'Homepage product quick-view controls are named and keyboard-visible, and broken product images use a neutral placeholder');
$zoomRestrictedPages = [];
foreach ([
    'index.php', 'shop.php', 'product.php', 'cart.php', 'checkout.php', 'account.php', 'contact.php',
    'shipping.php', 'track.php', 'reseller.php', 'retailer.php', 'wholesale.php', 'privacy.php', 'terms.php',
    'admin/index.php', 'admin/login.php', 'admin/orders.php', 'admin/products.php', 'admin/categories.php',
    'adminlogin.php', 'Shared/Auth/myaccount.php'
] as $viewportPath) {
    $viewportSource = (string)file_get_contents(__DIR__ . '/../' . $viewportPath);
    if (str_contains($viewportSource, 'user-scalable=no') || str_contains($viewportSource, 'maximum-scale=1.0')) {
        $zoomRestrictedPages[] = $viewportPath;
    }
}
assertTest($zoomRestrictedPages === [], 'Storefront, account, checkout, trade, and core admin pages allow mobile zoom');
$shopHeroStart = strpos($shopPage, 'CATALOG CATEGORY SLIDER');
$shopHeroEnd = strpos($shopPage, 'ROUND SUB-CATEGORY SLIDER');
$shopHeroMarkup = ($shopHeroStart !== false && $shopHeroEnd !== false && $shopHeroEnd > $shopHeroStart)
    ? substr($shopPage, $shopHeroStart, $shopHeroEnd - $shopHeroStart)
    : '';
assertTest($shopHeroMarkup !== ''
    && str_contains($shopPage, '\'category\' => $categoryName')
    && str_contains($shopPage, '\'count\' => count($categoryProducts)')
    && str_contains($shopHeroMarkup, 'Browse Category')
    && !str_contains($shopHeroMarkup, 'FESTIVE SILK UTSAV')
    && !str_contains($shopHeroMarkup, 'Flat 25% OFF')
    && !str_contains($shopHeroMarkup, 'From ₹1,499')
    && !str_contains($shopHeroMarkup, 'Complimentary Custom Fit')
    && !str_contains($shopHeroMarkup, '/assets/images/product1.png')
    && !str_contains($shopHeroMarkup, '/assets/images/product5.png')
    && !str_contains($shopHeroMarkup, '/assets/images/product6.png'),
    'Shop hero slides use only categories with visible catalog products and remove unsupported campaign claims and unrelated fixed images');
assertTest(str_contains($shopScript, "var bannerTotal = bannerSlides.length")
    && str_contains($shopScript, "slide.inert = inactive")
    && !str_contains($shopScript, 'startBannerAutoplay')
    && str_contains($shopScript, 'window.scrollTo({ top: Math.max(0, top), behavior: \'smooth\' })')
    && str_contains((string)file_get_contents(__DIR__ . '/../assets/css/shop.css'), ".hero-banner-dot {\n    width: 28px;")
    && str_contains((string)file_get_contents(__DIR__ . '/../assets/css/shop.css'), "width: 40px;\n    height: 40px;"),
    'Shop category slider follows the saved slide count, keeps inactive slides out of focus, and takes users to filtered results without autoplay');
assertTest(str_contains($shopPage, "'Out of Stock' ?>")
    && str_contains($shopPage, 'data-sf-val="Out of Stock"')
    && !str_contains($shopPage, 'data-sf-val="Pre-Order"')
    && !str_contains($shopPage, 'Pre-Order')
    && !str_contains($shopPage, '<button class="'),
    'Shop availability filters match saved stock state and every page button declares its button type');
assertTest(str_contains($shopPage, 'Full-set products are available to Retailer and Wholesale account types.')
    && str_contains($shopPage, 'Sign in with an eligible account to view full-set prices and order.')
    && !str_contains($shopPage, 'verified Retail')
    && !str_contains($shopPage, 'sign in with a wholesale account')
    && str_contains((string)file_get_contents(__DIR__ . '/../src/ProductCatalog.php'), "['admin', 'retailer', 'wholesale']"),
    'Shop full-set notice describes both account roles that the shared price/access rule actually permits');
assertTest(str_contains($shopPage, '$shopFacetColorsByKey')
    && str_contains($shopPage, 'foreach ($shopFacetColors as $facetColor)')
    && str_contains($shopPage, 'foreach ($shopFacetSizes as $facetSize)')
    && str_contains($shopPage, 'foreach ($shopFacetFabrics as $facetFabric)')
    && str_contains($shopPage, 'foreach ($shopDiscountThresholds as $threshold)')
    && !str_contains($shopPage, 'data-sf-val="Navy"')
    && !str_contains($shopPage, 'data-sf-val="Free Size"')
    && !str_contains($shopPage, 'data-sf-val="Pure Silk"')
    && str_contains($shopPage, 'data-color="<?= htmlspecialchars(implode(\', \', $pCols)')
    && str_contains($shopScript, "sw.setAttribute('aria-pressed', isActive ? 'true' : 'false')"),
    'Shop color, size, fabric, and discount filters come from the visible catalog and expose selected state to assistive technology');
assertTest(str_contains($shopPage, '$shopObservedMaxPrice')
    && str_contains($shopPage, '$shopPriceMax = max(30000, (int)(ceil($shopObservedMaxPrice / 100) * 100))')
    && str_contains($shopPage, 'window.shopPriceMin = <?= (int)$shopPriceMin ?>')
    && str_contains($shopPage, 'window.shopPriceMax = <?= (int)$shopPriceMax ?>')
    && str_contains($shopPage, 'max="<?= (int)$shopPriceMax ?>"')
    && str_contains($shopPage, 'foreach ($shopPricePresets as $pricePreset)')
    && str_contains($shopScript, 'function hasActivePriceFilter(state)')
    && str_contains($shopScript, 'minPrice: shopPriceMin')
    && str_contains($shopScript, 'maxPrice: shopPriceMax')
    && !str_contains($shopScript, 'minPrice: 500')
    && !str_contains($shopScript, 'maxPrice: 30000'),
    'Shop price bounds, presets, filter badges, and reset state follow role-visible product prices above and below the old fixed range');
assertTest(!str_contains($shopPage, 'aria-hidden="true">' . "\n" . '                        <button type="button" class="quick-view-btn"')
    && str_contains((string)file_get_contents(__DIR__ . '/../assets/css/shop.css'), '.product-card:focus-within .card-quick-view')
    && str_contains($shopPage, 'aria-label="Quick view <?= htmlspecialchars($pName'),
    'Shop product quick-view controls have accessible names and appear when keyboard focused');

$apiAnnounce = simulateApi('announcements');
assertTest(($apiAnnounce['success'] ?? false) === true && isset($apiAnnounce['announcements']), "api/content.php?action=announcements responds with announcements array");

$apiSeo = simulateApi('seo');
assertTest(($apiSeo['success'] ?? false) === true && isset($apiSeo['seo']), "api/content.php?action=seo responds with seo metadata");

$apiShare = simulateApi('share_template');
assertTest(($apiShare['success'] ?? false) === true && isset($apiShare['rendered']), "api/content.php?action=share_template renders message");

$originalContentEnv = getenv('APP_ENV');
putenv('APP_ENV=production');
Database::setPdo(null, true);
$productionHasNoDemoContent = ContentManager::getBanners(true) === []
    && ContentManager::getHomepageSections(true) === []
    && ContentManager::getCuratedCollections(true) === []
    && ContentManager::getAnnouncements(true) === []
    && ContentManager::getCuratedProductIds('featured') === []
    && ContentManager::getCuratedProducts('featured') === []
    && ContentManager::getSeoMetadata('/') === []
    && ContentManager::getShareTemplates() === []
    && ContentManager::getSocialChannels(true) === [];
assertTest($productionHasNoDemoContent, 'Production mode suppresses saved mock objects and built-in demo fallbacks when content storage is unavailable');
$productionReadStatusesAreUnavailable = ContentManager::getReadStatus('banners') === 'unavailable'
    && ContentManager::getReadStatus('homepage_sections') === 'unavailable'
    && ContentManager::getReadStatus('collections') === 'unavailable'
    && ContentManager::getReadStatus('announcements') === 'unavailable'
    && ContentManager::getReadStatus('curated_product_ids:featured') === 'unavailable'
    && ContentManager::getReadStatus('seo') === 'unavailable'
    && ContentManager::getReadStatus('share_templates') === 'unavailable'
    && ContentManager::getReadStatus('social_channels') === 'unavailable';
assertTest($productionReadStatusesAreUnavailable, 'Production content readers expose unavailable storage status for every marketing resource');
$productionMockWritesBlocked = ContentManager::createBanner(['title' => 'Unavailable', 'image_url' => '/assets/images/test.jpg']) === 0
    && ContentManager::saveHomepageSection('production_guard_test', []) === false
    && ContentManager::createCuratedCollection(['title' => 'Unavailable']) === 0
    && ContentManager::setCuratedProducts('featured', [1]) === false
    && ContentManager::createAnnouncement(['title' => 'Unavailable']) === 0
    && ContentManager::saveSeoMetadata('/production-guard-test', []) === false
    && ContentManager::createSocialChannel(['title' => 'Unavailable']) === 0;
assertTest($productionMockWritesBlocked, 'ContentManager mutations fail instead of reporting mock storage as a production save');
$originalContentPdo = Database::getConnection();
$originalContentMock = Database::isMockMode();
$emptyBannerFixture = new \PDO('sqlite::memory:');
$emptyBannerFixture->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
$emptyBannerFixture->exec('CREATE TABLE banners (id INTEGER PRIMARY KEY, status TEXT, display_order INTEGER)');
Database::setPdo($emptyBannerFixture, false);
$connectedEmptyBannerRead = ContentManager::getBanners(false) === []
    && ContentManager::getReadStatus('banners') === 'connected';
assertTest($connectedEmptyBannerRead, 'A successful empty database query is identified as connected and authoritative');
$schemaFailureFixture = new \PDO('sqlite::memory:');
$schemaFailureFixture->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
Database::setPdo($schemaFailureFixture, false);
$schemaFailureReturnsEmpty = ContentManager::getBanners(false) === []
    && ContentManager::getReadStatus('banners') === 'error';
assertTest($schemaFailureReturnsEmpty, 'A query/schema error returns no rows with an explicit error status, not a genuine-empty status');
Database::setPdo($originalContentPdo, $originalContentMock);
putenv('APP_ENV=' . ($originalContentEnv !== false ? $originalContentEnv : 'testing'));


// ── TEST GROUP 10: Admin Files Dual Adminguard & Real SVG Compliance ──
echo "\n--- Group 10: Admin Files Dual Adminguard & Real SVG Compliance ---\n";

$adminFiles = [
    'banners.php',
    'sliders.php',
    'homepage.php',
    'collections.php',
    'curation.php',
    'announcements.php',
    'seo.php',
    'share-templates.php',
    'social.php',
];

foreach ($adminFiles as $af) {
    $fullPath = __DIR__ . '/../admin/marketing/' . $af;
    assertTest(is_file($fullPath), "File admin/marketing/{$af} exists on disk");
    $content = file_get_contents($fullPath);
    assertTest(strpos($content, 'adminguard.php') !== false, "File admin/marketing/{$af} includes dual relative adminguard check");
    assertTest(strpos($content, '<svg') !== false, "File admin/marketing/{$af} uses 100% real vector SVG icons");
    assertTest(strpos($content, 'dt-btn-') !== false, "File admin/marketing/{$af} adheres to luxury styled button classes");
    assertTest(str_contains($content, 'dt_content_read_status_notice('), "File admin/marketing/{$af} displays the latest content read state");
}

$contentStorageGuardSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/_require_live_content_storage.php');
$seoAdminSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/seo.php');
$curationAdminSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/curation.php');
$bannerAdminSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/banners.php');
$sliderAdminSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/sliders.php');
$shareTemplatesAdminSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/share-templates.php');
$collectionsAdminSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/collections.php');
$marketingIndexSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/index.php');
$homepageAdminSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/homepage.php');
assertTest(str_contains($contentStorageGuardSource, 'changes are disabled')
    && str_contains($contentStorageGuardSource, 'form[method="post" i]')
    && str_contains($contentStorageGuardSource, 'aria-disabled')
    && str_contains($contentStorageGuardSource, 'empty list does not confirm'),
    'Content read failures explain the ambiguity and disable admin mutation controls');
assertTest(str_contains($seoAdminSource, "\$metaTitle = trim((string)(\$seo['meta_title'] ?? ''));")
    && str_contains($seoAdminSource, 'No saved title for this route')
    && !str_contains($seoAdminSource, 'Direct Loom Pure Silk Sarees Wholesale'),
    'SEO editor does not prefill unsaved SEO defaults as if they were persisted metadata');

assertTest(str_contains($curationAdminSource, "AdminInput::choiceFromQuery(\$_GET, 'type', \$curationTypes, 'featured')")
    && str_contains($curationAdminSource, 'The requested reel type is invalid. Showing Featured products.')
    && substr_count($curationAdminSource, "AdminInput::positiveId(\$_POST['product_id'] ?? null)") === 2
    && !str_contains($curationAdminSource, "(int)(\$_POST['product_id'] ?? 0)"),
    'Curation uses an allowlisted scalar reel filter and rejects malformed product IDs before add or remove');
assertTest(str_contains($seoAdminSource, "AdminInput::choiceFromQuery(\$_GET, 'route', \$routeChoices, '/')")
    && str_contains($seoAdminSource, 'The requested SEO route is unsupported. Showing homepage metadata.')
    && !str_contains($seoAdminSource, "(string)(\$_GET['route'] ?? '/')"),
    'SEO route filter accepts only supported scalar routes and explains its homepage fallback');
assertTest(str_contains($bannerAdminSource, "AdminInput::choiceFromQuery(\$_GET, 'placement', \$placementChoices, '')")
    && str_contains($bannerAdminSource, 'The requested banner placement is unsupported. Showing all placements.')
    && substr_count($bannerAdminSource, "AdminInput::positiveId(\$_POST['id'] ?? null)") === 3
    && !str_contains($bannerAdminSource, "(int)(\$_POST['id'] ?? 0)"),
    'Banner placement filters are allowlisted and all mutation IDs reject malformed array values');
$curationPostShapeGuard = strpos($curationAdminSource, "array_filter(\$_POST, static fn(\$value): bool => !is_string(\$value)) !== []");
$curationPostActionRead = strpos($curationAdminSource, "\$rawAction = \$_POST['action'] ?? null;");
assertTest($curationPostShapeGuard !== false && $curationPostActionRead !== false && $curationPostShapeGuard < $curationPostActionRead
    && str_contains($curationAdminSource, 'Invalid form data. Submit each field as a single value and try again.')
    && str_contains($curationAdminSource, "AdminInput::positiveId(\$_POST['product_id'] ?? null)"),
    'Curation rejects every non-scalar POST field before reading action or product ID and displays an error');
$bannerPostShapeGuard = strpos($bannerAdminSource, "array_filter(\$_POST, static fn(\$value): bool => !is_string(\$value)) !== []");
$bannerPostTitleRead = strpos($bannerAdminSource, "\$_POST['title'] ?? ''");
$bannerCreateCall = strpos($bannerAdminSource, 'ContentManager::createBanner($data)');
$bannerUpdateCall = strpos($bannerAdminSource, 'ContentManager::updateBanner($id, $data)');
$bannerDeleteCall = strpos($bannerAdminSource, 'ContentManager::deleteBanner($id)');
assertTest($bannerPostShapeGuard !== false && $bannerPostTitleRead !== false && $bannerPostShapeGuard < $bannerPostTitleRead
    && $bannerCreateCall !== false && $bannerUpdateCall !== false && $bannerDeleteCall !== false
    && $bannerPostShapeGuard < $bannerCreateCall && $bannerPostShapeGuard < $bannerUpdateCall && $bannerPostShapeGuard < $bannerDeleteCall
    && str_contains($bannerAdminSource, 'Invalid form data. Submit each field as a single value and try again.'),
    'Banner POST arrays in action, content, status, placement, order, IDs, or current status are rejected before every mutation');
$sliderPostShapeGuard = strpos($sliderAdminSource, "array_filter(\$_POST, static fn(\$value): bool => !is_string(\$value)) !== []");
assertTest($sliderPostShapeGuard !== false
    && str_contains($sliderAdminSource, "\$sliderActions = ['create_slide', 'reorder_slide', 'toggle_status', 'delete_slide']")
    && str_contains($sliderAdminSource, "\$sliderStatuses = ['active', 'inactive']")
    && substr_count($sliderAdminSource, "AdminInput::positiveId(\$_POST['id'] ?? null)") === 3
    && str_contains($sliderAdminSource, '$parseSliderOrder'),
    'Slider writes reject non-scalar fields, validate action/status choices and IDs, and bound numeric order values');
$shareTemplatePostShapeGuard = strpos($shareTemplatesAdminSource, "array_filter(\$_POST, static fn(\$value): bool => !is_string(\$value)) !== []");
assertTest($shareTemplatePostShapeGuard !== false
    && str_contains($shareTemplatesAdminSource, "\$templateActions = ['create_template', 'update_template', 'delete_template']")
    && str_contains($shareTemplatesAdminSource, "\$templateChannels = ['whatsapp', 'telegram', 'catalog', 'sms']")
    && substr_count($shareTemplatesAdminSource, "AdminInput::positiveId(\$_POST['id'] ?? null)") === 2
    && str_contains($shareTemplatesAdminSource, 'A valid share template ID is required'),
    'Share template mutations reject non-scalar fields and use allowlisted actions/channels with safe IDs');
$collectionPostShapeGuard = strpos($collectionsAdminSource, "array_filter(\$_POST, static fn(\$value): bool => !is_string(\$value)) !== []");
assertTest($collectionPostShapeGuard !== false
    && str_contains($collectionsAdminSource, "\$collectionActions = ['create_collection', 'update_collection', 'delete_collection', 'toggle_status']")
    && str_contains($collectionsAdminSource, "\$collectionStatuses = ['active', 'inactive']")
    && substr_count($collectionsAdminSource, "AdminInput::positiveId(\$_POST['id'] ?? null)") === 3
    && str_contains($collectionsAdminSource, 'A valid collection ID is required'),
    'Collection mutations reject non-scalar fields and restrict actions/statuses while validating IDs');
assertTest(str_contains($marketingIndexSource, "AdminInput::choiceFromQuery(\$_GET, 'result', array_keys(\$couponNoticeOptions), '')")
    && !str_contains($marketingIndexSource, "(string)(\$_GET['result'] ?? '')"),
    'Coupon result notices ignore unsupported or non-scalar query values safely');
assertTest(str_contains($marketingIndexSource, "array_filter(\$_POST, static fn(\$value): bool => !is_string(\$value)) !== []")
    && str_contains($marketingIndexSource, "\$couponPostActions = ['create_coupon', 'delete_coupon']")
    && strpos($marketingIndexSource, 'hasMalformedCouponField') < strpos($marketingIndexSource, "trim(\$_POST['code'] ?? '')")
    && str_contains($marketingIndexSource, "AdminInput::positiveId(\$_POST['id'] ?? null)")
    && !str_contains($marketingIndexSource, "(int)(\$_POST['id'] ?? 0)"),
    'Coupon mutations reject non-scalar fields before trim or numeric conversion and safely validate delete IDs');
assertTest(str_contains($homepageAdminSource, "\$homepageActions = ['create_section', 'update_section', 'toggle_active', 'save_orders']")
    && str_contains($homepageAdminSource, "if (\$field === 'order' && \$action === 'save_orders') continue;")
    && str_contains($homepageAdminSource, "AdminInput::positiveId(\$_POST['id'] ?? null)")
    && substr_count($homepageAdminSource, "AdminInput::positiveId(\$_POST['id'] ?? null)") === 2
    && str_contains($homepageAdminSource, "\$homepageActiveValues = ['0', '1']")
    && str_contains($homepageAdminSource, 'array_key_exists(\'is_active\', $_POST)')
    && str_contains($homepageAdminSource, 'Invalid form data. Submit each field as a single value and try again.'),
    'Homepage actions reject malformed scalar fields before casts while retaining the validated order array and safe visibility values');
$announcementPostShapeGuard = strpos($announcementAdminPage, "array_filter(\$_POST, static fn(\$value): bool => !is_string(\$value)) !== []");
$announcementActionRead = strpos($announcementAdminPage, "\$rawAction = \$_POST['action'] ?? null;");
assertTest($announcementPostShapeGuard !== false && $announcementActionRead !== false && $announcementPostShapeGuard < $announcementActionRead
    && str_contains($announcementAdminPage, "\$announcementActions = ['create_announcement', 'update_announcement', 'delete_announcement', 'toggle_status']")
    && str_contains($announcementAdminPage, "\$announcementStatuses = ['active', 'inactive']")
    && str_contains($announcementAdminPage, "\$announcementPlacements = ['topbar', 'cart_drawer', 'checkout']")
    && substr_count($announcementAdminPage, "AdminInput::positiveId(\$_POST['id'] ?? null)") === 3
    && !str_contains($announcementAdminPage, "(int)(\$_POST['id'] ?? 0)"),
    'Announcement writes guard POST scalar shapes, allowlist actions/status/placement, and validate IDs before CRUD');
$seoPostShapeGuard = strpos($seoAdminSource, "array_filter(\$_POST, static fn(\$value): bool => !is_string(\$value)) !== []");
$seoActionRead = strpos($seoAdminSource, "\$rawAction = \$_POST['action'] ?? null;");
$seoPostRouteRead = strpos($seoAdminSource, "\$_POST['page_route'] ?? '/'");
assertTest($seoPostShapeGuard !== false && $seoActionRead !== false && $seoPostRouteRead !== false
    && $seoPostShapeGuard < $seoActionRead && $seoPostShapeGuard < $seoPostRouteRead
    && str_contains($seoAdminSource, "\$seoActions = ['save_seo']")
    && str_contains($seoAdminSource, "\$_POST['og_description'] ?? ''")
    && str_contains($seoAdminSource, 'Invalid form data. Submit each field as a single value and try again.'),
    'SEO writes reject malformed action and metadata fields before route parsing or setSeoMetadata');
assertTest(AdminInput::positiveId(['1']) === null && AdminInput::positiveId('1') === 1,
    'Marketing POST ID validation rejects array input instead of coercing it into record one');

$couponUsagePage = (string)file_get_contents(__DIR__ . '/../admin/marketing/usage.php');
assertTest(str_contains($couponUsagePage, 'window.dtDownloadCsv(') && !str_contains($couponUsagePage, 'href="/admin/marketing/usage.php?export=csv'), 'Coupon usage CSV uses the shared downloader to show server errors in the page');
assertTest(str_contains($couponUsagePage, 'COUNT(*) AS total_redemptions') && str_contains($couponUsagePage, 'COALESCE(SUM(discount_amount), 0) AS total_savings') && str_contains($couponUsagePage, 'Showing the latest') && str_contains($couponUsagePage, 'Total Recorded Discounts'), 'Coupon usage totals aggregate the full ledger while the table declares its latest-100 scope');

$deleteFixture = new \PDO('sqlite::memory:');
$deleteFixture->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
foreach (['curated_collections', 'announcements', 'share_templates', 'social_channels', 'homepage_sections'] as $deleteTable) {
    if ($deleteTable === 'share_templates') {
        $deleteFixture->exec('CREATE TABLE `share_templates` (id INTEGER PRIMARY KEY, title TEXT, channel TEXT, template_body TEXT, updated_at TEXT)');
    } elseif ($deleteTable === 'social_channels') {
        $deleteFixture->exec('CREATE TABLE `social_channels` (id INTEGER PRIMARY KEY, display_name TEXT, handle TEXT, account_url TEXT, is_active INTEGER, sort_order INTEGER, updated_at TEXT)');
    } elseif ($deleteTable === 'homepage_sections') {
        $deleteFixture->exec('CREATE TABLE `homepage_sections` (id INTEGER PRIMARY KEY, section_key TEXT, section_type TEXT, title TEXT, subtitle TEXT, display_order INTEGER, is_active INTEGER, updated_at TEXT)');
        $deleteFixture->exec("INSERT INTO `homepage_sections` (id, section_key, section_type) VALUES (1, 'category_grid', 'category_grid')");
    } else {
        $deleteFixture->exec("CREATE TABLE `{$deleteTable}` (id INTEGER PRIMARY KEY)");
    }
    if ($deleteTable !== 'homepage_sections') $deleteFixture->exec("INSERT INTO `{$deleteTable}` (id) VALUES (1)");
}
Database::setPdo($deleteFixture, false);
$existingUpdateResults = [
    ContentManager::updateShareTemplate(1, ['title' => 'Existing template']),
    ContentManager::updateSocialChannel(1, ['title' => 'Existing channel']),
    ContentManager::updateHomepageSection(1, ['title' => 'Existing section']),
];
$missingUpdateResults = [
    ContentManager::updateShareTemplate(2, ['title' => 'Missing template']),
    ContentManager::updateSocialChannel(2, ['title' => 'Missing channel']),
    ContentManager::updateHomepageSection(2, ['title' => 'Missing section']),
];
$deleteOperations = [
    static fn(): bool => ContentManager::deleteCuratedCollection(1),
    static fn(): bool => ContentManager::deleteAnnouncement(1),
    static fn(): bool => ContentManager::deleteShareTemplate(1),
    static fn(): bool => ContentManager::deleteSocialChannel(1),
];
$firstDeleteResults = array_map(static fn(callable $delete): bool => $delete(), $deleteOperations);
$staleDeleteResults = array_map(static fn(callable $delete): bool => $delete(), $deleteOperations);
assertTest(!in_array(false, $existingUpdateResults, true) && !in_array(true, $missingUpdateResults, true), 'Database-backed homepage, share-template, and social-channel updates distinguish existing and stale IDs');
assertTest(!in_array(false, $firstDeleteResults, true) && !in_array(true, $staleDeleteResults, true), 'Database-backed content deletion succeeds once and reports stale IDs as missing');

echo "\n=======================================================\n";
echo "  SECTION 29 TEST RESULTS: {$passedTests} / {$totalTests} PASSED\n";
echo "=======================================================\n\n";

if ($passedTests === $totalTests) {
    exit(0);
} else {
    exit(1);
}
