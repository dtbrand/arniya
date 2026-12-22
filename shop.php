<?php
/**
 * shop.php — MAIN PAGE (single complete HTML document)
 * Includes shophader.php and shopbottomfotoer.php as partials.
 * Premium Ethnic-Wear Shop — DT Brand's
 */

require_once __DIR__ . '/includes/bootstrap.php';

require_once __DIR__ . '/src/ProductCatalog.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/Auth.php';
require_once __DIR__ . '/src/BannerRenderer.php';
require_once __DIR__ . '/src/StorefrontBrandSettings.php';

use DTBrand\ProductCatalog;
use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\StorefrontBrandSettings;

$storefrontBrand = StorefrontBrandSettings::load(Database::getConnection());

// ── Dynamic Database-First Catalog Loader with Role-Based Visibility ──
$currentUser = Auth::getVerifiedCurrentUser();
$csrfToken = Auth::generateCsrfToken();
$currentUserRole = 'guest';
if (Auth::isAdminLoggedIn()) {
    $currentUserRole = 'admin';
} elseif ($currentUser) {
    $currentUserRole = strtolower(trim((string)($currentUser['type'] ?? ($currentUser['role'] ?? 'customer'))));
}

$allProducts = ProductCatalog::getForRole($currentUserRole);
$products = $allProducts;

$selectedCategory = isset($_GET['category']) ? trim($_GET['category']) : (isset($_GET['cat']) ? trim($_GET['cat']) : '');
$selectedSubCategory = isset($_GET['subcategory']) ? trim($_GET['subcategory']) : (isset($_GET['subcat']) ? trim($_GET['subcat']) : '');
$shopNoImage = ProductCatalog::NO_IMAGE;

$initialSearch = isset($_GET['search']) ? trim($_GET['search']) : (isset($_GET['q']) ? trim($_GET['q']) : '');

// Brand pages must use the same role-filtered catalogue as the normal shop.
$selectedBrandSlug = '';
$selectedBrand = null;
$brandRouteError = '';
$brandRouteRequested = array_key_exists('brand', $_GET);
if ($brandRouteRequested) {
    if (!is_string($_GET['brand'])) {
        http_response_code(400);
        $brandRouteError = 'The brand link is invalid.';
    } else {
        $selectedBrandSlug = strtolower(trim($_GET['brand']));
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,149}$/', $selectedBrandSlug)) {
            http_response_code(404);
            $brandRouteError = 'This brand page could not be found.';
        } else {
            $shopDb = Database::getConnection();
            if ($shopDb === null || Database::isMockMode()) {
                http_response_code(503);
                $brandRouteError = 'Brand details are temporarily unavailable. Please try again shortly.';
            } else {
                try {
                    $brandStmt = $shopDb->prepare("SELECT id, name, slug, description, logo_url, seo_title, seo_description FROM product_brands WHERE slug = ? AND status = 'active' LIMIT 1");
                    $brandStmt->execute([$selectedBrandSlug]);
                    $selectedBrand = $brandStmt->fetch(PDO::FETCH_ASSOC) ?: null;
                    if ($selectedBrand === null) {
                        http_response_code(404);
                        $brandRouteError = 'This brand page is unavailable.';
                    } else {
                        $selectedBrand['id'] = (int)$selectedBrand['id'];
                        $products = array_values(array_filter($products, static function (array $product) use ($selectedBrand): bool {
                            return (int)($product['brand_id'] ?? 0) === (int)$selectedBrand['id'];
                        }));
                    }
                } catch (Throwable $e) {
                    http_response_code(503);
                    $selectedBrand = null;
                    $brandRouteError = 'Brand details are temporarily unavailable. Please try again shortly.';
                }
            }
        }
    }
}
if ($brandRouteRequested && $selectedBrand === null) {
    $products = [];
}

$categories = array_unique(array_merge(['All'], $brandRouteRequested
    ? array_values(array_filter(array_map(static fn(array $product): string => trim((string)($product['category'] ?? '')), $products)))
    : ProductCatalog::getCategories()));
$categoriesDetails = ProductCatalog::getCategoriesWithDetails();
$shopFacetColorsByKey = [];
$shopFacetSizesByKey = [];
$shopFacetFabricsByKey = [];
$shopMaxDiscount = 0;
$shopObservedMaxPrice = 0;
foreach ($products as $facetProduct) {
    foreach ((array)($facetProduct['colors'] ?? []) as $facetColor) {
        $facetColor = trim((string)$facetColor);
        if ($facetColor !== '') $shopFacetColorsByKey[strtolower($facetColor)] = $facetColor;
    }
    foreach ((array)($facetProduct['size'] ?? []) as $facetSize) {
        $facetSize = trim((string)$facetSize);
        if ($facetSize !== '') $shopFacetSizesByKey[strtolower($facetSize)] = $facetSize;
    }
    $facetFabric = trim((string)($facetProduct['fabric'] ?? ''));
    if ($facetFabric !== '') $shopFacetFabricsByKey[strtolower($facetFabric)] = $facetFabric;
    $facetPrice = ProductCatalog::getPriceDisplay($facetProduct, $currentUserRole);
    $facetBase = (float)($facetPrice['base_price'] ?? 0);
    $facetEffective = (float)($facetPrice['effective_price'] ?? 0);
    if (!empty($facetPrice['is_purchasable']) && $facetEffective > 0) {
        $shopObservedMaxPrice = max($shopObservedMaxPrice, $facetEffective);
    }
    if ($facetBase > $facetEffective && $facetBase > 0) {
        $shopMaxDiscount = max($shopMaxDiscount, (int)round((($facetBase - $facetEffective) / $facetBase) * 100));
    }
}
uasort($shopFacetColorsByKey, 'strnatcasecmp');
uasort($shopFacetSizesByKey, 'strnatcasecmp');
uasort($shopFacetFabricsByKey, 'strnatcasecmp');
$shopFacetColors = array_values($shopFacetColorsByKey);
$shopFacetSizes = array_values($shopFacetSizesByKey);
$shopFacetFabrics = array_values($shopFacetFabricsByKey);
$shopDiscountThresholds = array_values(array_filter([10, 20, 25], static fn($threshold) => $shopMaxDiscount >= $threshold));
$shopPriceMin = 0;
$shopPriceMax = max(30000, (int)(ceil($shopObservedMaxPrice / 100) * 100));
$shopPricePresets = [
    ['min' => $shopPriceMin, 'max' => min(3000, $shopPriceMax), 'label' => $shopPriceMax <= 3000 ? 'All Prices' : 'Under ₹3k'],
];
if ($shopPriceMax > 3000) $shopPricePresets[] = ['min' => 3000, 'max' => min(8000, $shopPriceMax), 'label' => '₹3k – ₹8k'];
if ($shopPriceMax > 8000) $shopPricePresets[] = ['min' => 8000, 'max' => min(15000, $shopPriceMax), 'label' => '₹8k – ₹15k'];
if ($shopPriceMax > 15000) $shopPricePresets[] = ['min' => 15000, 'max' => $shopPriceMax, 'label' => '₹15k+'];
$shopStockStates = [];
foreach ($products as $stockProduct) {
    $stockState = !empty($stockProduct['in_stock']) ? 'In Stock' : 'Out of Stock';
    $shopStockStates[$stockState] = true;
}
$shopHeroSlides = [];
foreach ($categories as $categoryName) {
    $categoryName = trim((string)$categoryName);
    if ($categoryName === '' || strcasecmp($categoryName, 'All') === 0) continue;
    $categoryProducts = array_values(array_filter($products, static function ($product) use ($categoryName) {
        return strcasecmp(trim((string)($product['category'] ?? '')), $categoryName) === 0;
    }));
    if (!$categoryProducts) continue;

    $categoryImage = '';
    foreach ($categoriesDetails as $categoryDetail) {
        if (strcasecmp((string)($categoryDetail['name'] ?? ''), $categoryName) === 0 && !empty($categoryDetail['has_image'])) {
            $categoryImage = (string)($categoryDetail['image'] ?? '');
            break;
        }
    }
    if ($categoryImage === '') {
        foreach ($categoryProducts as $categoryProduct) {
            if (!empty($categoryProduct['has_photo'])) {
                $categoryImage = (string)($categoryProduct['image'] ?? '');
                break;
            }
        }
    }
    $shopHeroSlides[] = [
        'category' => $categoryName,
        'count' => count($categoryProducts),
        'image' => $categoryImage !== '' ? $categoryImage : $shopNoImage,
    ];
    if (count($shopHeroSlides) >= 3) break;
}
$categorySlugParam = trim((string)($_GET['category_slug'] ?? ''));
$invalidCategorySlug = false;
if ($categorySlugParam !== '') {
    $matchedCategoryName = null;
    if (preg_match('/^[a-z0-9_-]{1,150}$/i', $categorySlugParam)) {
        foreach ($categoriesDetails as $categoryDetail) {
            if (strcasecmp((string)($categoryDetail['slug'] ?? ''), $categorySlugParam) === 0) {
                $matchedCategoryName = (string)($categoryDetail['name'] ?? '');
                break;
            }
        }
    }
    if ($matchedCategoryName !== null && $selectedCategory === '') {
        $selectedCategory = $matchedCategoryName;
    } elseif ($matchedCategoryName === null) {
        $selectedCategory = '__unknown_category_slug__';
        $invalidCategorySlug = true;
        http_response_code(404);
    }
}
$subcategoriesList = ProductCatalog::getSubcategories();
$total_products = count($products);
$shopRouteParams = [];
if ($selectedBrand !== null) $shopRouteParams['brand'] = (string)$selectedBrand['slug'];
if (!$invalidCategorySlug && $selectedCategory !== '' && strcasecmp($selectedCategory, 'All') !== 0) {
    $shopRouteParams['category'] = $selectedCategory;
}
$shopSeoRoute = $shopRouteParams ? '/shop.php?' . http_build_query($shopRouteParams) : '/shop.php';
$shopSeo = [];
$shopSeoDb = $shopDb ?? Database::getConnection();
if ($shopSeoDb !== null && !Database::isMockMode()) {
    try {
        $shopSeoStmt = $shopSeoDb->prepare('SELECT meta_title, meta_description, og_title, og_description, og_image, canonical_url FROM seo_metadata WHERE page_route = ? LIMIT 1');
        $shopSeoStmt->execute([$shopSeoRoute]);
        $shopSeo = $shopSeoStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        $shopSeo = [];
    }
}
$brandSeoTitle = trim((string)($selectedBrand['seo_title'] ?? ''));
$brandSeoDescription = trim((string)($selectedBrand['seo_description'] ?? ''));
$shopSeoTitle = $brandSeoTitle ?: (trim((string)($shopSeo['meta_title'] ?? '')) ?: ($selectedBrand !== null
    ? (string)$selectedBrand['name'] . " — Shop | DT Brand's"
    : ($selectedCategory !== '' ? $selectedCategory . " — Shop | DT Brand's" : "Shop — DT Brand's | Ethnic Luxury")));
$shopSeoDescription = $brandSeoDescription ?: (trim((string)($shopSeo['meta_description'] ?? '')) ?: ($selectedBrand !== null
    ? "Shop the " . (string)$selectedBrand['name'] . " collection at DT Brand's."
    : "Shop premium Indian ethnic wear — silk sarees, kurtis, lehengas and designer gowns at DT Brand's."));
$shopOgTitle = trim((string)($shopSeo['og_title'] ?? '')) ?: $shopSeoTitle;
$shopOgDescription = trim((string)($shopSeo['og_description'] ?? '')) ?: $shopSeoDescription;
$shopOgImage = trim((string)($shopSeo['og_image'] ?? ''));
if (str_starts_with($shopOgImage, '/assets/images/') && !preg_match('#(?:^|/)\.\.(?:/|$)#', $shopOgImage)) {
    $shopOgImage = 'https://jaihanumantex.in' . $shopOgImage;
} elseif (!preg_match('#^https://#i', $shopOgImage) || !filter_var($shopOgImage, FILTER_VALIDATE_URL)) {
    $shopOgImage = 'https://jaihanumantex.in/assets/images/logo.png';
}
$shopCanonical = trim((string)($shopSeo['canonical_url'] ?? ''));
if (!filter_var($shopCanonical, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $shopCanonical)) {
    $shopCanonical = 'https://jaihanumantex.in' . $shopSeoRoute;
}
$safeJsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="description" content="<?= htmlspecialchars($shopSeoDescription, ENT_QUOTES, 'UTF-8') ?>" />
<link rel="canonical" href="<?= htmlspecialchars($shopCanonical, ENT_QUOTES, 'UTF-8') ?>">
<title><?= htmlspecialchars($shopSeoTitle, ENT_QUOTES, 'UTF-8') ?></title>

<!-- ════ OPEN GRAPH & SOCIAL PREVIEW ENGINE ════ -->
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?= htmlspecialchars($storefrontBrand['title'], ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:title" content="<?= htmlspecialchars($shopOgTitle, ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:description" content="<?= htmlspecialchars($shopOgDescription, ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:url" content="<?= htmlspecialchars($shopCanonical, ENT_QUOTES, 'UTF-8') ?>">
<meta property="og:image" content="<?= htmlspecialchars($shopOgImage, ENT_QUOTES, 'UTF-8') ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= htmlspecialchars($shopOgTitle, ENT_QUOTES, 'UTF-8') ?>">
<meta name="twitter:description" content="<?= htmlspecialchars($shopOgDescription, ENT_QUOTES, 'UTF-8') ?>">

<meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#8A681F">

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700;800&family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />

<link rel="stylesheet" href="/assets/css/shop.css?v=<?= @filemtime(__DIR__ . '/assets/css/shop.css') ?: '3.2.1' ?>">

    <!-- ════════════ GLOBAL PRODUCTS & MODAL ENGINE BOOTSTRAP ════════════ -->
    <script>
        window.DT_CSRF_TOKEN = <?php echo json_encode($csrfToken, $safeJsonFlags | JSON_UNESCAPED_SLASHES); ?>;
        window.DT_CURRENT_USER = <?php echo json_encode($currentUser ? ['id' => (int)$currentUser['id'], 'name' => (string)($currentUser['name'] ?? ''), 'type' => $currentUserRole] : null, $safeJsonFlags | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
        window.allProducts = <?php echo json_encode(array_values($products), $safeJsonFlags | JSON_UNESCAPED_UNICODE); ?>;
        <?php $GLOBALS['dt_all_products_bootstrapped'] = true; ?>
        window.catalogProducts = window.allProducts;
        window.products = window.allProducts;
        window.shopProductsData = window.allProducts;
        window.allCategories = <?php echo json_encode($categoriesDetails, $safeJsonFlags | JSON_UNESCAPED_UNICODE); ?>;
        window.allSubCategories = <?php echo json_encode($subcategoriesList, $safeJsonFlags | JSON_UNESCAPED_UNICODE); ?>;
        window.initialCategory = <?php echo json_encode($selectedCategory ?: 'All', $safeJsonFlags | JSON_UNESCAPED_UNICODE); ?>;
        window.initialSubCategory = <?php echo json_encode($selectedSubCategory ?: '', $safeJsonFlags | JSON_UNESCAPED_UNICODE); ?>;
        window.initialSearchQuery = <?php echo json_encode($initialSearch, $safeJsonFlags | JSON_UNESCAPED_UNICODE); ?>;
        window.shopPriceMin = <?= (int)$shopPriceMin ?>;
        window.shopPriceMax = <?= (int)$shopPriceMax ?>;
        window.openQuickView = function(id) { if(typeof window.openQV === 'function') window.openQV(id); };
        window.openQuickViewModal = function(id) { if(typeof window.openQV === 'function') window.openQV(id); };
    </script>
    <script src="/assets/js/dt-cart-owner.js?v=<?= @filemtime(__DIR__ . '/assets/js/dt-cart-owner.js') ?: '1' ?>"></script>
</head>
<body>

<!-- ════════════ HEADER PARTIAL ════════════ -->
<?php include_once __DIR__ . '/includes/shophader.php'; ?>

<!-- ════════════ PAGE ════════════ -->
<div class="page-wrapper">

    <?php if ($invalidCategorySlug): ?>
    <div role="alert" style="max-width:1200px;margin:16px auto;padding:14px 18px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;">This category link is no longer available. Browse all products or choose a category from the menu.</div>
    <?php endif; ?>
    <?php if ($brandRouteError !== ''): ?>
    <div role="alert" style="max-width:1200px;margin:16px auto;padding:14px 18px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;"><?= htmlspecialchars($brandRouteError, ENT_QUOTES, 'UTF-8') ?> <a href="/shop.php" style="color:inherit;font-weight:700;">Browse all products</a></div>
    <?php endif; ?>

    <?php if (isset($_GET['restricted']) && $_GET['restricted'] === 'full_set'): ?>
    <div style="max-width: 1200px; margin: 16px auto 0; padding: 14px 20px; background: linear-gradient(135deg, #FFFBEB 0%, #FEF3C7 100%); border: 1.5px solid #D4AF37; border-radius: 12px; display: flex; align-items: center; justify-content: space-between; gap: 14px; box-shadow: 0 4px 15px rgba(212,175,55,0.15);">
        <div style="display: flex; align-items: center; gap: 12px;">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
            </svg>
            <div>
                <strong style="color: #111827; font-size: 0.92rem; display: block; font-family: 'Inter', sans-serif;">Full-Set Access Notice</strong>
                <span style="color: #5A4210; font-size: 0.82rem; font-family: 'Inter', sans-serif;">Full-set products are available to Retailer and Wholesale account types. Sign in with an eligible account to view full-set prices and order.</span>
            </div>
        </div>
        <a href="/login.php" class="dt-btn dt-btn-gold" style="padding: 8px 18px; font-size: 0.8rem; text-decoration: none; white-space: nowrap;">Sign In</a>
    </div>
    <?php endif; ?>

    <!-- ════ CATALOG CATEGORY SLIDER ════ -->
    <?php if ($shopHeroSlides): ?>
    <section class="hero-banner-section" aria-label="Shop product categories">
        <div class="hero-banner-container" id="heroBannerContainer">
            <div class="hero-banner-track" id="heroBannerTrack">
                <?php foreach ($shopHeroSlides as $heroIndex => $heroSlide): ?>
                <div class="hero-banner-slide hero-slide-<?= ($heroIndex % 3) + 1 ?>" role="group" aria-roledescription="slide" aria-label="<?= ($heroIndex + 1) ?> of <?= count($shopHeroSlides) ?>: <?= htmlspecialchars($heroSlide['category'], ENT_QUOTES, 'UTF-8') ?>" aria-hidden="<?= $heroIndex === 0 ? 'false' : 'true' ?>"<?= $heroIndex === 0 ? '' : ' inert' ?>>
                    <div class="hero-slide-content">
                        <span class="hero-slide-tag">SHOP BY CATEGORY</span>
                        <h2 class="hero-slide-title"><?= htmlspecialchars($heroSlide['category'], ENT_QUOTES, 'UTF-8') ?></h2>
                        <p class="hero-slide-desc"><?= (int)$heroSlide['count'] ?> products currently listed in this category.</p>
                        <button type="button" class="hero-slide-btn dt-btn dt-btn-gold" aria-label="Browse <?= htmlspecialchars($heroSlide['category'], ENT_QUOTES, 'UTF-8') ?>" onclick="if(typeof window.filterByBanner==='function') window.filterByBanner(<?= htmlspecialchars(json_encode($heroSlide['category'], $safeJsonFlags), ENT_QUOTES, 'UTF-8') ?>);">Browse Category <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="margin-left:4px;"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg></button>
                    </div>
                    <div class="hero-slide-img-wrap">
                        <img src="<?= htmlspecialchars($heroSlide['image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($heroSlide['category'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy" />
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Left / Right Navigation Arrows -->
            <?php if (count($shopHeroSlides) > 1): ?>
                    <button type="button" class="hero-banner-arrow prev dt-btn dt-btn-pale" id="heroBannerPrevBtn" aria-label="Previous category">
                <svg viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
            </button>
                    <button type="button" class="hero-banner-arrow next dt-btn dt-btn-pale" id="heroBannerNextBtn" aria-label="Next category">
                <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
            </button>

            <!-- Bottom Indicator Dots -->
            <div class="hero-banner-dots" id="heroBannerDots" role="group" aria-label="Choose category slide">
                <?php foreach ($shopHeroSlides as $heroIndex => $heroSlide): ?>
                <button type="button" class="hero-banner-dot<?= $heroIndex === 0 ? ' active' : '' ?>" data-slide="<?= $heroIndex ?>" aria-label="Show <?= htmlspecialchars($heroSlide['category'], ENT_QUOTES, 'UTF-8') ?>" aria-pressed="<?= $heroIndex === 0 ? 'true' : 'false' ?>"></button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- ════ ROUND SUB-CATEGORY SLIDER (Positioned directly under Banner Slider) ════ -->
    <nav class="cat-slider-section" aria-label="Sub categories">
        <div class="cat-slider-track" id="catSliderTrack">
            <!-- Dynamically populated from JS -->
        </div>
    </nav>

    <!-- ════ SHOP LAYOUT: SIDEBAR + PRODUCTS ════ -->
    <div class="shop-layout">

    <!-- ── Desktop Left Sidebar Filter ── -->
    <aside class="filter-sidebar" id="desktopFilterSidebar" aria-label="Filter products">

        <div class="sf-header">
            <span class="sf-title">
                Filters
                <span class="sf-title-badge" id="sfActiveBadge" style="display:none;">0</span>
            </span>
                    <button type="button" class="sf-clear-all" id="sfClearAll">Clear All</button>
        </div>

        <!-- Category Section -->
        <div class="sf-section open" id="sec-category">
            <button type="button" class="sf-section-btn" aria-expanded="true">
                <span class="sf-section-title-wrap">
                    Category
                    <span class="sf-sec-badge" id="badge-category">All</span>
                </span>
                <svg class="sf-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div class="sf-section-body">
                <div class="sf-chips" role="group" aria-label="Category">
                    <?php foreach ($categories as $catItem): 
                        $isAct = ($catItem === 'All' && empty($selectedCategory)) || (strtolower($catItem) === strtolower($selectedCategory));
                    ?>
                    <button type="button" class="sf-chip <?= $isAct ? 'active' : '' ?>" data-sf-type="category" data-sf-val="<?= htmlspecialchars($catItem) ?>" aria-pressed="<?= $isAct ? 'true' : 'false' ?>"><?= htmlspecialchars($catItem) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Price Range Section -->
        <div class="sf-section open" id="sec-price">
            <button type="button" class="sf-section-btn" aria-expanded="true">
                <span class="sf-section-title-wrap">
                    Price Range
                    <span class="sf-sec-badge" id="badge-price">Custom</span>
                </span>
                <svg class="sf-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div class="sf-section-body">
                <div class="price-display-card">
                    <div class="price-pill">
                        <span class="price-pill-lbl">MIN</span>
                        <span class="price-pill-val" id="sfPriceMinLabel">₹<?= number_format($shopPriceMin) ?></span>
                    </div>
                    <div class="price-pill-sep">—</div>
                    <div class="price-pill">
                        <span class="price-pill-lbl">MAX</span>
                        <span class="price-pill-val" id="sfPriceMaxLabel">₹<?= number_format($shopPriceMax) ?></span>
                    </div>
                </div>
                <div class="sf-range-track">
                    <div class="sf-range-fill" id="sfRangeFill"></div>
                    <input type="range" class="sf-range" id="sfPriceMin" min="<?= (int)$shopPriceMin ?>" max="<?= (int)$shopPriceMax ?>" step="100" value="<?= (int)$shopPriceMin ?>" aria-label="Min price" />
                    <input type="range" class="sf-range" id="sfPriceMax" min="<?= (int)$shopPriceMin ?>" max="<?= (int)$shopPriceMax ?>" step="100" value="<?= (int)$shopPriceMax ?>" aria-label="Max price" />
                </div>
                <div class="price-presets" role="group" aria-label="Price range presets">
                    <?php foreach ($shopPricePresets as $pricePreset): ?>
                    <button type="button" class="price-preset-chip" data-min="<?= (int)$pricePreset['min'] ?>" data-max="<?= (int)$pricePreset['max'] ?>"><?= htmlspecialchars($pricePreset['label'], ENT_QUOTES, 'UTF-8') ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Color Section -->
        <?php if ($shopFacetColors): ?>
        <div class="sf-section" id="sec-color">
            <button type="button" class="sf-section-btn" aria-expanded="false">
                <span class="sf-section-title-wrap">
                    Colour
                    <span class="sf-sec-badge" id="badge-color">0</span>
                </span>
                <svg class="sf-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div class="sf-section-body">
                <div class="sf-swatches" role="group" aria-label="Colour">
                    <?php
                    $shopColorPalette = ['black' => '#111827', 'white' => '#FFFFFF', 'red' => '#B91C1C', 'green' => '#15803D', 'blue' => '#1D4ED8', 'navy' => '#1E3A8A', 'maroon' => '#881337', 'pink' => '#DB2777', 'yellow' => '#EAB308', 'orange' => '#EA580C', 'purple' => '#7E22CE', 'brown' => '#78350F', 'grey' => '#64748B', 'gray' => '#64748B', 'gold' => '#B8860B', 'beige' => '#D6C6A5', 'cream' => '#F5F0E1', 'teal' => '#0F766E'];
                    foreach ($shopFacetColors as $facetColor):
                        $facetColorLower = strtolower($facetColor);
                        $facetHex = '#B8860B';
                        foreach ($shopColorPalette as $colorWord => $colorHex) {
                            if (str_contains($facetColorLower, $colorWord)) { $facetHex = $colorHex; break; }
                        }
                    ?>
                    <button type="button" class="sf-swatch-wrapper" data-sf-type="color" data-sf-val="<?= htmlspecialchars($facetColor, ENT_QUOTES, 'UTF-8') ?>" aria-label="Filter by color <?= htmlspecialchars($facetColor, ENT_QUOTES, 'UTF-8') ?>" aria-pressed="false">
                        <span class="sf-swatch-circle" style="background:<?= $facetHex ?>;"></span>
                        <span class="sf-swatch-text"><?= htmlspecialchars($facetColor, ENT_QUOTES, 'UTF-8') ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Size Section -->
        <?php if ($shopFacetSizes): ?>
        <div class="sf-section" id="sec-size">
            <button type="button" class="sf-section-btn" aria-expanded="false">
                <span class="sf-section-title-wrap">
                    Size
                    <span class="sf-sec-badge" id="badge-size">0</span>
                </span>
                <svg class="sf-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div class="sf-section-body">
                <div class="sf-chips" role="group" aria-label="Size">
                    <?php foreach ($shopFacetSizes as $facetSize): ?>
                    <button type="button" class="sf-chip" data-sf-type="size" data-sf-val="<?= htmlspecialchars($facetSize, ENT_QUOTES, 'UTF-8') ?>" aria-pressed="false"><?= htmlspecialchars($facetSize, ENT_QUOTES, 'UTF-8') ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Fabric Section -->
        <?php if ($shopFacetFabrics): ?>
        <div class="sf-section" id="sec-fabric">
            <button type="button" class="sf-section-btn" aria-expanded="false">
                <span class="sf-section-title-wrap">
                    Fabric
                    <span class="sf-sec-badge" id="badge-fabric">0</span>
                </span>
                <svg class="sf-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div class="sf-section-body">
                <div class="sf-chips" role="group" aria-label="Fabric">
                    <?php foreach ($shopFacetFabrics as $facetFabric): ?>
                    <button type="button" class="sf-chip" data-sf-type="fabric" data-sf-val="<?= htmlspecialchars($facetFabric, ENT_QUOTES, 'UTF-8') ?>" aria-pressed="false"><?= htmlspecialchars($facetFabric, ENT_QUOTES, 'UTF-8') ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Discount Section -->
        <?php if ($shopDiscountThresholds): ?>
        <div class="sf-section" id="sec-discount">
            <button type="button" class="sf-section-btn" aria-expanded="false">
                <span class="sf-section-title-wrap">
                    Discount
                    <span class="sf-sec-badge" id="badge-discount">0</span>
                </span>
                <svg class="sf-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div class="sf-section-body">
                <div class="sf-chips" role="group" aria-label="Discount">
                    <?php foreach ($shopDiscountThresholds as $threshold): ?>
                    <button type="button" class="sf-chip" data-sf-type="discount" data-sf-val="<?= (int)$threshold ?>" aria-pressed="false"><?= (int)$threshold ?>% &amp; above</button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Availability Section -->
        <div class="sf-section" id="sec-availability">
            <button type="button" class="sf-section-btn" aria-expanded="false">
                <span class="sf-section-title-wrap">
                    Availability
                    <span class="sf-sec-badge" id="badge-availability">Active</span>
                </span>
                <svg class="sf-chevron" viewBox="0 0 24 24"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </button>
            <div class="sf-section-body">
                <div class="sf-chips" role="group" aria-label="Availability">
                    <button type="button" class="sf-chip" data-sf-type="availability" data-sf-val="In Stock" aria-pressed="false">In Stock</button>
                    <button type="button" class="sf-chip" data-sf-type="availability" data-sf-val="Out of Stock" aria-pressed="false">Out of Stock</button>
                </div>
            </div>
        </div>

    </aside>

    <!-- ── Products Main Area ── -->
    <div class="products-area">

        <?php if ($selectedBrand !== null): ?>
        <section aria-labelledby="brandShopHeading" style="margin:0 0 16px;padding:18px 20px;border:1px solid #E2E8F0;border-left:4px solid #B8860B;border-radius:12px;background:#fff;display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;">
            <div>
                <p style="margin:0 0 4px;color:#8A681F;font-size:.74rem;font-weight:800;letter-spacing:.08em;text-transform:uppercase;">Brand Collection</p>
                <h1 id="brandShopHeading" style="margin:0;color:#111827;font-size:clamp(1.25rem,3vw,1.7rem);font-weight:800;"><?= htmlspecialchars((string)$selectedBrand['name'], ENT_QUOTES, 'UTF-8') ?></h1>
                <?php if (trim((string)($selectedBrand['description'] ?? '')) !== ''): ?>
                <p style="margin:6px 0 0;color:#475569;line-height:1.55;"><?= nl2br(htmlspecialchars((string)$selectedBrand['description'], ENT_QUOTES, 'UTF-8')) ?></p>
                <?php endif; ?>
            </div>
            <a href="/shop.php" class="dt-btn dt-btn-pale" style="display:inline-flex;align-items:center;justify-content:center;min-height:40px;padding:0 14px;text-decoration:none;white-space:nowrap;">All Products</a>
        </section>
        <?php endif; ?>

        <!-- Top Desktop Sort Header -->
        <div class="products-top-bar">
            <span class="ptb-count" id="ptbCount">Showing <?= $total_products ?> Products</span>
            <div class="ptb-sort-wrap">
                <span class="ptb-sort-label">Sort by:</span>
                <select class="ptb-sort-select" id="ptbSortSelect" aria-label="Sort products">
                    <option value="recommended">Recommended</option>
                    <option value="newest">Newest First</option>
                    <option value="price_asc">Price — Low to High</option>
                    <option value="price_desc">Price — High to Low</option>
                    <option value="discount">Best Discount</option>
                </select>
            </div>
        </div>

        <!-- Main Products Listing -->
        <main class="products-section" aria-label="Product listing">

            <?php if ($selectedCategory !== '' && $selectedCategory !== 'All'): ?>
                <?= \DTBrand\BannerRenderer::render('category_header') ?>
            <?php endif; ?>
            <?= \DTBrand\BannerRenderer::render('whatsapp_catalog') ?>

            <!-- Dynamic Active Filter Tags -->
            <div class="active-filter-bar" id="activeFilterBar" role="status" aria-live="polite">
                <span class="active-filter-label">Active Filters:</span>
                <div id="activeFilterTagsWrap" style="display:flex;gap:6px;flex-wrap:wrap;"></div>
            </div>

            <!-- Products Grid -->
            <div class="products-grid" id="productsGrid" role="list">
            <?php foreach ($products as $p): ?>
            <?php
                // Everything below comes from the row. Where a value is genuinely
                // missing the card says so instead of inventing one: the image
                // used to fall back to /assets/images/product1.png, a product
                // with no variants was printed as "1 Colours", and a product
                // with no size rows was printed as "Free Size".
                $pName       = (string)($p['name'] ?? '');
                $badge_class = !empty($p['badge']) ? 'badge-' . strtolower(preg_replace('/[^a-z0-9]+/i', '-', (string)$p['badge'])) : '';
                $pHasPhoto   = !empty($p['has_photo']);
                $pImg        = $pHasPhoto ? (string)$p['image'] : $shopNoImage;
                $pCols       = array_values(array_filter((array)($p['colors'] ?? []), static fn($c) => trim((string)$c) !== ''));
                $pSizes      = array_values(array_filter((array)($p['size'] ?? []), static fn($s) => trim((string)$s) !== ''));
                $size_str    = implode(',', $pSizes);
                $pHasVideo   = !empty($p['has_video']);
                
                // Use centralized price display resolver
                $priceDisplay = ProductCatalog::getPriceDisplay($p, $currentUserRole);
                $pDispPrice = $priceDisplay['effective_price'];
                $pBasePrice = $priceDisplay['base_price'];
                $pSaleDisc = $priceDisplay['sale_price'];
                $pShowSale = $priceDisplay['show_sale'];
                $pPriceLabel = $priceDisplay['price_label'];
                $pStrikePrice = $pShowSale ? $pBasePrice : (float)($p['mrp'] ?? ($p['old_price'] ?? 0));
                $pDiscountPct = ($pStrikePrice > $pDispPrice && $pStrikePrice > 0) ? (int)round((($pStrikePrice - $pDispPrice) / $pStrikePrice) * 100) : 0;
            ?>
            <article
                class="product-card"
                role="listitem"
                data-product-id="<?= (int)$p['id'] ?>"
                data-created-at="<?= htmlspecialchars((string)($p['created_at'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                data-sku="<?= htmlspecialchars((string)($p['sku'] ?? '')) ?>"
                data-category="<?= htmlspecialchars((string)($p['category'] ?? ($p['category_name'] ?? ''))) ?>"
                data-subcategory="<?= htmlspecialchars((string)($p['sub_category'] ?? ($p['subcategory'] ?? ''))) ?>"
                data-price="<?= (float)$pDispPrice ?>"
                data-color="<?= htmlspecialchars(implode(', ', $pCols), ENT_QUOTES, 'UTF-8') ?>"
                data-size="<?= htmlspecialchars($size_str) ?>"
                data-fabric="<?= htmlspecialchars((string)($p['fabric'] ?? '')) ?>"
                data-discount="<?= (int)$pDiscountPct ?>"
                data-has-video="<?= $pHasVideo ? '1' : '0' ?>"
                data-stock="<?= !empty($p['in_stock']) ? 'In Stock' : 'Out of Stock' ?>"
                aria-label="<?= htmlspecialchars($pName) ?>"
            >
                <div class="card-image-wrap">
                    <a href="/product.php?id=<?= (int)$p['id'] ?>" style="display:block;width:100%;height:100%;">
                        <img src="<?= htmlspecialchars($pImg) ?>" alt="<?= htmlspecialchars($pName) ?>" class="card-img" loading="lazy"<?= $pHasPhoto ? '' : ' style="object-fit:contain;padding:18%;opacity:.6;"' ?> />
                    </a>

                    <?php if (!empty($p['badge'])): ?>
                    <span class="card-badge <?= $badge_class ?>"><?= htmlspecialchars((string)$p['badge']) ?></span>
                    <?php endif; ?>

                    <button type="button" class="card-wishlist-btn" data-id="<?= (int)$p['id'] ?>" aria-label="Wishlist <?= htmlspecialchars($pName) ?>" aria-pressed="false" onclick="event.preventDefault();event.stopPropagation();if(typeof window.dtToggleWishlist==='function'){window.dtToggleWishlist(<?= (int)$p['id'] ?>);}else if(typeof window.toggleWishlistProduct==='function'){window.toggleWishlistProduct(<?= (int)$p['id'] ?>);}">
                        <svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                    </button>

                    <button type="button" class="card-mobile-qv-btn quick-view-btn" data-id="<?= (int)$p['id'] ?>" aria-label="Quick view <?= htmlspecialchars($pName, ENT_QUOTES, 'UTF-8') ?>">
                        <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>

                    <div class="card-quick-view">
                        <button type="button" class="quick-view-btn" data-id="<?= (int)$p['id'] ?>" aria-label="Quick view <?= htmlspecialchars($pName, ENT_QUOTES, 'UTF-8') ?>">Quick View</button>
                    </div>

                    <!-- Share Button on Photo (Directly Above Category Tag) -->
                    <button type="button" class="card-share-btn" data-id="<?= (int)$p['id'] ?>" aria-label="Share <?= htmlspecialchars($pName) ?>" title="Share <?= htmlspecialchars($pName) ?>" onclick="event.stopPropagation();event.preventDefault();if(typeof window.shareProductCard==='function'){window.shareProductCard(<?= (int)$p['id'] ?>);}">
                        <svg viewBox="0 0 24 24"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                    </button>

                    <!-- Category Box on Photo Bottom-Right Corner -->
                    <?php if (trim((string)($p['category'] ?? '')) !== ''): ?>
                    <span class="card-cat-photo-tag"><?= htmlspecialchars((string)$p['category']) ?></span>
                    <?php endif; ?>
                </div>

                <div class="card-body">
                    <!-- Product Title -->
                    <h2 class="card-name">
                        <a href="/product.php?id=<?= (int)$p['id'] ?>" style="color:inherit;text-decoration:none;">
                            <?= htmlspecialchars($pName) ?>
                        </a>
                    </h2>

                    <!-- Colours and sizes, from product_variants only -->
                    <?php if (!empty($pCols) || !empty($pSizes)): ?>
                    <div class="card-info-text-row">
                        <?php if (!empty($pCols)): ?>
                        <span class="card-colors-text" title="<?= htmlspecialchars(implode(', ', $pCols)) ?>"><?= count($pCols) ?> Colour<?= count($pCols) === 1 ? '' : 's' ?></span>
                        <?php endif; ?>
                        <?php if (!empty($pSizes)): ?>
                        <span class="card-sizes-text"><?= htmlspecialchars(implode(', ', $pSizes)) ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <div class="card-price-row">
                        <?php if ($pDispPrice > 0): ?>
                        <span class="card-price">&#8377;<?= number_format($pDispPrice) ?></span>
                        <?php else: ?>
                        <span class="card-price" style="font-size:.82em;">Price on request</span>
                        <?php endif; ?>
                        <?php if ($pStrikePrice > $pDispPrice && $pDispPrice > 0): ?>
                        <span class="card-old-price">&#8377;<?= number_format($pStrikePrice) ?></span>
                        <?php endif; ?>
                        <?php if ($pSaleDisc > 0): ?>
                        <span class="card-price-discount" style="background:#FEF3C7; color:#B45309; font-weight:800; font-size:10px; padding:2px 6px; border-radius:3px;">SAVE &#8377;<?= (int)$pSaleDisc ?></span>
                        <?php elseif ($pDiscountPct > 0): ?>
                        <span class="card-price-discount"><?= $pDiscountPct ?>% OFF</span>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
            </div>

            <!-- No Products Found Message -->
            <div class="no-products-found" id="noProductsMsg" style="<?= $total_products === 0 ? '' : 'display:none;' ?>">
                <h3 class="np-title">No Matching Products</h3>
                <p class="np-desc"><?= $total_products === 0 && $brandRouteError !== ''
                    ? htmlspecialchars($brandRouteError, ENT_QUOTES, 'UTF-8')
                    : ($total_products === 0 && $selectedBrand !== null
                    ? 'There are no products assigned to ' . htmlspecialchars((string)$selectedBrand['name'], ENT_QUOTES, 'UTF-8') . ' yet.'
                    : ($total_products === 0 && $selectedCategory !== '' && strtolower($selectedCategory) !== 'all'
                    ? 'Nothing is listed under &ldquo;' . htmlspecialchars($selectedCategory) . '&rdquo; yet.'
                    : "We couldn't find any items matching your selected filter criteria.")) ?></p>
                <button type="button" class="np-reset-btn" id="npResetBtn">Clear All Filters</button>
            </div>
        </main>

    </div><!-- /.products-area -->
    </div><!-- /.shop-layout -->
</div><!-- /.page-wrapper -->

<!-- ════════════ QUICK VIEW PARTIAL ════════════ -->
<?php include_once __DIR__ . '/Shared/quickview.php'; ?>

<!-- ════════════ SMART WHATSAPP SHARE MODAL ════════════ -->
<?php include_once __DIR__ . '/Shared/smartshare.php'; ?>

<!-- ════════════ TOAST ════════════ -->
<div class="toast-container" id="toastContainer" aria-live="assertive" aria-atomic="true"></div>

<!-- ════════════ BOTTOM BAR PARTIAL ════════════ -->
<?php include_once __DIR__ . '/includes/shopbottomfotoer.php'; ?>

<!-- ════════════ MASTER SCRIPT ENGINE ════════════ -->
    <script src="/assets/js/shop.js?v=1787019062"></script>

<!-- ════════════ INSTAGRAM REELS VIDEO FEED PARTIAL ════════════ -->
<?php include_once __DIR__ . '/Shared/reels.php'; ?>

<!-- ════════════ CART PARTIAL ════════════ -->
<?php include_once __DIR__ . '/Shared/cart.php'; ?>

<!-- ════════════ WISHLIST PARTIAL ════════════ -->
<?php include_once __DIR__ . '/Shared/wishlist.php'; ?>

<!-- ════════════ CHECKOUT MODAL & ORDER SYSTEM ════════════ -->
<?php include_once __DIR__ . '/Shared/checkout.php'; ?>

<!-- ════ GLOBAL REAL-TIME CART & WISHLIST SYNC ENGINE ════ -->
<script src="/assets/js/dt-cart-sync.js?v=<?= @filemtime(__DIR__ . '/assets/js/dt-cart-sync.js') ?: '3.3.0' ?>"></script>

<?php include_once __DIR__ . '/includes/footer.php'; ?>
</body>
</html>
