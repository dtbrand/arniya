<?php
/**
 * index.php — DT Brand's & Jai Hanuman Tex — Premium Ethnic E-Commerce Homepage
 * ─────────────────────────────────────────────────────────────────────────────
 * INSTALL GUARD: Redirects to installer if site has not been set up yet.
 */

// ─── INSTALL GUARD ─────────────────────────────────────────────────────────
if (!file_exists(__DIR__ . '/.installed')) {
    header('Location: install.php');
    exit;
}
// ───────────────────────────────────────────────────────────────────────────

require_once __DIR__ . '/includes/bootstrap.php';

require_once __DIR__ . '/src/ProductCatalog.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/Auth.php';
require_once __DIR__ . '/src/ContentManager.php';
require_once __DIR__ . '/src/HomepageSectionLayout.php';
require_once __DIR__ . '/src/BannerRenderer.php';
require_once __DIR__ . '/src/StorefrontBrandSettings.php';

use DTBrand\ProductCatalog;
use DTBrand\HomepageSectionLayout;
use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\ContentManager;
use DTBrand\StorefrontBrandSettings;

$storefrontBrand = StorefrontBrandSettings::load(Database::getConnection());

// ── Dynamic Database-First Catalog Loader with Role-Based Visibility ──
$currentUser = Auth::getVerifiedCurrentUser();
$currentUserRole = 'guest';
if (Auth::isAdminLoggedIn()) {
    $currentUserRole = 'admin';
} elseif ($currentUser) {
    $currentUserRole = strtolower(trim((string)($currentUser['type'] ?? ($currentUser['role'] ?? 'customer'))));
}

$products = ProductCatalog::getForRole($currentUserRole);
$homeReelProducts = array_values(array_filter($products, static function ($rp) {
    return !empty($rp['has_video']) || !empty($rp['video']) || !empty($rp['videos']) || !empty($rp['embed']) || !empty($rp['embeds']);
}));
$dealProducts = [];
$dealDiscounts = [];
$dealMaxDiscount = 0;
foreach ($products as $dealCandidate) {
    $dealDisplay = ProductCatalog::getPriceDisplay($dealCandidate, $currentUserRole);
    $dealBase = (float)($dealDisplay['base_price'] ?? 0);
    $dealEffective = (float)($dealDisplay['effective_price'] ?? 0);
    $dealStock = (int)($dealCandidate['stock_qty'] ?? 0);
    $dealPct = ($dealBase > $dealEffective && $dealBase > 0) ? (int)round((($dealBase - $dealEffective) / $dealBase) * 100) : 0;
    if ($dealPct > 0 && $dealStock > 0 && !empty($dealCandidate['in_stock']) && !empty($dealDisplay['is_purchasable']) && $dealEffective > 0) {
        $dealId = (int)($dealCandidate['id'] ?? 0);
        $dealProducts[] = $dealCandidate;
        $dealDiscounts[$dealId] = $dealPct;
        $dealMaxDiscount = max($dealMaxDiscount, $dealPct);
    }
}
$homeCollections = ContentManager::getCuratedCollections(true);
$homeSectionLayout = HomepageSectionLayout::normalize(ContentManager::getHomepageSections(false));
$homeSectionAttributes = static fn(string $key): string => HomepageSectionLayout::attributes($homeSectionLayout, $key);
$homeSectionTitle = static fn(string $key, string $fallback): string => HomepageSectionLayout::title($homeSectionLayout, $key, $fallback);
$homeSectionSubtitle = static fn(string $key, string $fallback = ''): string => HomepageSectionLayout::subtitle($homeSectionLayout, $key, $fallback);

$dbCategories = [];
$dbApprovedReviews = [];
$reviewsReadAvailable = false;
$db = Database::getConnection();
if ($db !== null && !Database::isMockMode()) {
    try {
        $dbCategories = Database::query("SELECT * FROM categories WHERE status = 'active' ORDER BY display_order ASC");
    } catch (\Exception $e) {}
    try {
        $reviewStmt = $db->query("SELECT r.*, p.title AS product_title FROM reviews r LEFT JOIN products p ON p.id = r.product_id WHERE r.status = 'approved' AND r.rating BETWEEN 1 AND 5 AND TRIM(COALESCE(r.review_text, '')) <> '' ORDER BY r.id DESC LIMIT 6");
        $dbApprovedReviews = $reviewStmt->fetchAll(\PDO::FETCH_ASSOC);
        $reviewsReadAvailable = true;
    } catch (\Throwable $e) {
        $dbApprovedReviews = [];
        error_log('Homepage review read failed: ' . $e->getMessage());
    }
}
$homeHeroSlides = [];
if ($db !== null && !Database::isMockMode()) {
    foreach (ContentManager::getBanners(true, 'hero_slider') as $homeBanner) {
        $slideTitle = trim((string)($homeBanner['title'] ?? ''));
        if ($slideTitle === '') continue;
        $slideImage = trim((string)($homeBanner['image_url'] ?? ($homeBanner['image'] ?? ($homeBanner['image_mobile'] ?? ''))));
        $localImagePath = (string)(parse_url($slideImage, PHP_URL_PATH) ?: '');
        $safeLocalImage = str_starts_with($slideImage, '/assets/images/') && !preg_match('#(?:^|/)\.\.(?:/|$)#', $localImagePath);
        $safeRemoteImage = str_starts_with(strtolower($slideImage), 'https://') && filter_var($slideImage, FILTER_VALIDATE_URL) !== false;
        if (!$safeLocalImage && !$safeRemoteImage) $slideImage = '/assets/images/no-image.svg';
        $mobileSlideImage = trim((string)($homeBanner['image_mobile'] ?? ''));
        $mobileImagePath = (string)(parse_url($mobileSlideImage, PHP_URL_PATH) ?: '');
        $safeLocalMobileImage = str_starts_with($mobileSlideImage, '/assets/images/') && !preg_match('#(?:^|/)\.\.(?:/|$)#', $mobileImagePath);
        $safeRemoteMobileImage = str_starts_with(strtolower($mobileSlideImage), 'https://') && filter_var($mobileSlideImage, FILTER_VALIDATE_URL) !== false;
        if (!$safeLocalMobileImage && !$safeRemoteMobileImage) $mobileSlideImage = $slideImage;
        $slideLink = trim((string)($homeBanner['cta_url'] ?? ($homeBanner['cta_link'] ?? '/shop')));
        $safeLocalLink = str_starts_with($slideLink, '/') && !str_starts_with($slideLink, '//')
            && !preg_match('/[\r\n\x00]/', $slideLink) && !str_contains($slideLink, '\\');
        $safeRemoteLink = str_starts_with(strtolower($slideLink), 'https://') && filter_var($slideLink, FILTER_VALIDATE_URL) !== false;
        if (!$safeLocalLink && !$safeRemoteLink) $slideLink = '/shop';
        $homeHeroSlides[] = [
            'title' => $slideTitle,
            'subtitle' => trim((string)($homeBanner['subtitle'] ?? ($homeBanner['tagline'] ?? ''))),
            'badge' => trim((string)($homeBanner['badge_text'] ?? ($homeBanner['badge'] ?? ''))),
            'image' => $slideImage,
            'image_mobile' => $mobileSlideImage,
            'link' => $slideLink,
            'cta' => trim((string)($homeBanner['button_text'] ?? ($homeBanner['cta_text'] ?? 'Explore Collection'))),
        ];
    }
}
$csrfToken = Auth::generateCsrfToken();
$homeSeo = [];
if ($db !== null && !Database::isMockMode()) {
    try {
        $seoStmt = $db->prepare('SELECT meta_title, meta_description, og_title, og_description, canonical_url FROM seo_metadata WHERE page_route = ? LIMIT 1');
        $seoStmt->execute(['/']);
        $homeSeo = $seoStmt->fetch(\PDO::FETCH_ASSOC) ?: [];
    } catch (\Throwable $e) {
        $homeSeo = [];
    }
}
$homeSeoTitle = trim((string)($homeSeo['meta_title'] ?? '')) ?: "DT Brand's — Premium Ethnic Wear, Reseller & Wholesale Hub";
$homeSeoDescription = trim((string)($homeSeo['meta_description'] ?? '')) ?: "Shop ethnic wear and explore DT Brand's product catalogue.";
$homeOgTitle = trim((string)($homeSeo['og_title'] ?? '')) ?: $homeSeoTitle;
$homeOgDescription = trim((string)($homeSeo['og_description'] ?? '')) ?: $homeSeoDescription;
$homeOgImage = trim((string)($homeSeo['og_image'] ?? ''));
if (str_starts_with($homeOgImage, '/assets/images/') && !preg_match('#(?:^|/)\.\.(?:/|$)#', $homeOgImage)) {
    $homeOgImage = 'https://jaihanumantex.in' . $homeOgImage;
} elseif (!preg_match('#^https://#i', $homeOgImage) || !filter_var($homeOgImage, FILTER_VALIDATE_URL)) {
    $homeOgImage = 'https://jaihanumantex.in/assets/images/logo.png';
}
$homeCanonical = trim((string)($homeSeo['canonical_url'] ?? ''));
if (!filter_var($homeCanonical, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $homeCanonical)) {
    $homeCanonical = 'https://jaihanumantex.in/';
}

$categoriesList = [];
$categoriesDetails = ProductCatalog::getCategoriesWithDetails();
if (!empty($dbCategories)) {
    foreach ($dbCategories as $idx => $c) {
        $cName = $c['name'];
        $cCount = count(ProductCatalog::filter(['category' => $cName, 'role' => $currentUserRole]));
        if ($cCount < 1) continue;
        $rawImg = trim((string)($c['image'] ?? ''));
        $isMissingAsset = ($rawImg === '' || preg_match('#/(category-sarees|hero-banner)\.png$#i', $rawImg) || (strpos($rawImg, '/assets/') === 0 && !is_file(__DIR__ . $rawImg)));
        if ($isMissingAsset) {
            $detailMatch = null;
            foreach ($categoriesDetails as $cd) {
                if (strcasecmp((string)($cd['name'] ?? ''), $cName) === 0 && !empty($cd['image'])) {
                    $detailMatch = $cd['image'];
                    break;
                }
            }
            $rawImg = $detailMatch ?: '/assets/images/no-image.svg';
        }
        $categoriesList[] = [
            'name' => $cName,
            'slug' => $c['slug'] ?? strtolower(str_replace(' ', '-', $cName)),
            'count' => $cCount . ' Products',
            'img' => $rawImg,
            'tagline' => !empty($c['description']) ? (strlen($c['description']) > 40 ? substr($c['description'], 0, 40) . '...' : $c['description']) : 'Browse available products'
        ];
    }
}

if (empty($categoriesList)) {
    $fallbackCats = ProductCatalog::getCategories();
    foreach ($fallbackCats as $idx => $cName) {
        $cCount = count(ProductCatalog::filter(['category' => $cName, 'role' => $currentUserRole]));
        $categoriesList[] = [
            'name' => $cName,
            'slug' => strtolower(str_replace(' ', '-', $cName)),
            'count' => $cCount . ' Products',
            'img' => '/assets/images/no-image.svg',
            'tagline' => 'Browse available products'
        ];
    }
}

$total_products = count($products);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="<?= htmlspecialchars($homeSeoDescription, ENT_QUOTES, 'UTF-8') ?>" />
    <link rel="canonical" href="<?= htmlspecialchars($homeCanonical, ENT_QUOTES, 'UTF-8') ?>">
    <title><?= htmlspecialchars($homeSeoTitle, ENT_QUOTES, 'UTF-8') ?></title>

    <!-- ════ OPEN GRAPH & SOCIAL PREVIEW ENGINE ════ -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= htmlspecialchars($storefrontBrand['title'], ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:title" content="<?= htmlspecialchars($homeOgTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:description" content="<?= htmlspecialchars($homeOgDescription, ENT_QUOTES, 'UTF-8') ?>">
    <meta property="og:url" content="https://jaihanumantex.in/">
    <meta property="og:image" content="<?= htmlspecialchars($homeOgImage, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= htmlspecialchars($homeOgTitle, ENT_QUOTES, 'UTF-8') ?>">
    <meta name="twitter:description" content="<?= htmlspecialchars($homeOgDescription, ENT_QUOTES, 'UTF-8') ?>">

    <!-- ════ SCHEMA.ORG RICH SNIPPET STRUCTURED DATA ════ -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "ClothingStore",
      "name": "DT Brand's & Jai Hanuman Tex",
      "url": "https://jaihanumantex.in/",
      "logo": "https://jaihanumantex.in/assets/images/logo.png",
      "description": "Direct Surat Handloom Ethnic Wear Manufacturer, Wholesaler and Reseller Hub.",
      "telephone": "+91-70463-63528",
      "priceRange": "₹₹",
      "address": {
        "@type": "PostalAddress",
        "addressLocality": "Surat",
        "addressRegion": "Gujarat",
        "addressCountry": "IN"
      },
      "potentialAction": {
        "@type": "SearchAction",
        "target": "https://jaihanumantex.in/shop?q={search_term_string}",
        "query-input": "required name=search_term_string"
      }
    }
    </script>
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700;800&family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'" />

    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="/assets/css/home.css?v=<?php echo @filemtime(__DIR__ . '/assets/css/home.css') ?: '3.2.1'; ?>">

    <!-- ════════════ GLOBAL DATA BOOTSTRAP ════════════ -->
    <script>
        <?php $safeJsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE; ?>
        window.DT_CSRF_TOKEN = <?= json_encode($csrfToken, $safeJsonFlags) ?>;
        window.DT_CURRENT_USER = <?= json_encode($currentUser ? ['id' => (int)$currentUser['id'], 'name' => (string)($currentUser['name'] ?? ''), 'type' => $currentUserRole] : null, $safeJsonFlags | JSON_UNESCAPED_UNICODE) ?>;
        window.shopProductsData = <?php echo json_encode(array_values($products), $safeJsonFlags); ?>;
        window.allProducts = window.shopProductsData;
        <?php $GLOBALS['dt_all_products_bootstrapped'] = true; ?>
        window.catalogProducts = window.allProducts;
        window.products = window.allProducts;
        window.allCategories = <?php echo json_encode($categoriesDetails, $safeJsonFlags); ?>;
        window.openQuickView = function(id) { if(typeof window.openQV === 'function') window.openQV(id); };
        window.openQuickViewModal = function(id) { if(typeof window.openQV === 'function') window.openQV(id); };
    </script>
    <script src="/assets/js/dt-cart-owner.js?v=<?= @filemtime(__DIR__ . '/assets/js/dt-cart-owner.js') ?: '1' ?>"></script>
</head>
<body>

<!-- ════════════ SECTION 1: EXISTING HEADER PARTIAL ════════════ -->
<?php include_once __DIR__ . '/includes/shophader.php'; ?>

<div class="page-wrapper">

    <!-- ════════════ SECTION 1.5: COYU LUXURY HERO VIDEO BANNER SLIDER ════════════ -->
    <section class="coyu-hero-video-section" aria-label="<?= htmlspecialchars($homeSectionTitle('hero_slider', 'Featured Collection Banner'), ENT_QUOTES, 'UTF-8') ?>"<?= $homeSectionSubtitle('hero_slider') !== '' ? ' aria-description="' . htmlspecialchars($homeSectionSubtitle('hero_slider'), ENT_QUOTES, 'UTF-8') . '"' : '' ?><?= $homeSectionAttributes('hero_slider') ?>>
        <div class="coyu-hero-video-container">
            <div class="coyu-video-slider" id="coyuHeroVideoSlider">
                <div class="coyu-video-track">

                    <?php if ($homeHeroSlides): ?>
                    <?php foreach ($homeHeroSlides as $heroIndex => $heroSlide): ?>
                    <div class="coyu-video-slide<?php echo $heroIndex === 0 ? ' active' : ''; ?>" data-slide-index="<?php echo (int)$heroIndex; ?>">
                        <div class="coyu-video-slide-media">
                            <picture>
                                <?php if (($heroSlide['image_mobile'] ?? $heroSlide['image']) !== $heroSlide['image']): ?><source media="(max-width: 640px)" srcset="<?php echo htmlspecialchars($heroSlide['image_mobile'], ENT_QUOTES, 'UTF-8'); ?>"><?php endif; ?>
                                <img src="<?php echo htmlspecialchars($heroSlide['image'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($heroSlide['title'], ENT_QUOTES, 'UTF-8'); ?>" class="coyu-video-poster" <?php echo $heroIndex === 0 ? 'fetchpriority="high"' : 'loading="lazy"'; ?> decoding="async" />
                            </picture>
                        </div>
                        <div class="coyu-video-overlay"></div>
                        <div class="coyu-slide-content">
                            <?php if ($heroSlide['badge'] !== ''): ?><span class="coyu-slide-badge"><?php echo htmlspecialchars($heroSlide['badge'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                            <<?php echo $heroIndex === 0 ? 'h1' : 'h2'; ?> class="coyu-slide-slogan"><?php echo htmlspecialchars($heroSlide['title'], ENT_QUOTES, 'UTF-8'); ?></<?php echo $heroIndex === 0 ? 'h1' : 'h2'; ?>>
                            <?php if ($heroSlide['subtitle'] !== ''): ?><p class="coyu-slide-sub"><?php echo htmlspecialchars($heroSlide['subtitle'], ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
                            <div class="coyu-slide-cta-row">
                                <a href="<?php echo htmlspecialchars($heroSlide['link'], ENT_QUOTES, 'UTF-8'); ?>" class="coyu-slide-cta-primary"><span><?php echo htmlspecialchars($heroSlide['cta'], ENT_QUOTES, 'UTF-8'); ?></span><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php else: ?>
                    <!-- Static hero is retained until live banners are configured. -->
                    <!-- Slide 1: Primary Brand Showcase -->
                    <div class="coyu-video-slide active" data-slide-index="0">
                        <div class="coyu-video-slide-media">
                            <img src="/assets/images/product1.png" alt="Ethnic wear collection" class="coyu-video-poster" decoding="async" />
                        </div>
                        <div class="coyu-video-overlay"></div>
                        <div class="coyu-slide-content">
                            <span class="coyu-slide-badge">FEATURED COLLECTION</span>
                            <h1 class="coyu-slide-slogan">Explore the DT Brand's Collection</h1>
                            <p class="coyu-slide-sub">Browse ethnic wear and products currently available in our catalog.</p>
                            <div class="coyu-slide-cta-row">
                                <a href="/shop" class="coyu-slide-cta-primary">
                                    <span>Explore Collection</span>
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                </a>
                                <?php if (!empty($homeReelProducts)): ?><button type="button" class="coyu-slide-cta-secondary" onclick="if(typeof window.openReelsModal==='function') window.openReelsModal(0);">
                                    <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                                    <span>Watch Product Videos</span>
                                </button><?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Slide 2: Surat Wholesale & Reseller Advantage -->
                    <div class="coyu-video-slide" data-slide-index="1">
                        <div class="coyu-video-slide-media">
                            <img src="/assets/images/product2.png" alt="Wholesale and reseller catalog" class="coyu-video-poster" loading="lazy" decoding="async" />
                        </div>
                        <div class="coyu-video-overlay"></div>
                        <div class="coyu-slide-content">
                            <span class="coyu-slide-badge">B2B CATALOG</span>
                            <h2 class="coyu-slide-slogan">Wholesale & Reseller Catalog</h2>
                            <p class="coyu-slide-sub">Explore wholesale products and current trade pricing in the catalog.</p>
                            <div class="coyu-slide-cta-row">
                                <a href="/reseller" class="coyu-slide-cta-primary">
                                    <span>Start Reselling</span>
                                    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                                </a>
                                <a href="https://api.whatsapp.com/send?phone=917046363528&text=Namaste%20DT%20Brand%2C%20I%20want%20to%20place%20a%20Wholesale%20order" target="_blank" rel="noopener noreferrer" class="coyu-slide-cta-secondary" style="background:#15803D;border-color:#16A34A;">
                                    <svg viewBox="0 0 24 24" width="15" height="15" fill="currentColor"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2z"/></svg>
                                    <span>WhatsApp Orders</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    <?php endif; ?>

                </div>

                <!-- Desktop Prev / Next Nav Arrows -->
                <button type="button" class="coyu-slider-arrow prev" aria-label="Previous Slide"<?php echo count($homeHeroSlides) === 1 ? ' hidden' : ''; ?>>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="15 18 9 12 15 6"></polyline></svg>
                </button>
                <button type="button" class="coyu-slider-arrow next" aria-label="Next Slide"<?php echo count($homeHeroSlides) === 1 ? ' hidden' : ''; ?>>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"><polyline points="9 18 15 12 9 6"></polyline></svg>
                </button>

                <!-- Slider Indicators / Progress Bars -->
                <div class="coyu-slider-indicators">
                    <?php $heroIndicatorCount = $homeHeroSlides ? count($homeHeroSlides) : 2; for ($heroIndicator = 0; $heroIndicator < $heroIndicatorCount; $heroIndicator++): ?>
                    <div class="coyu-indicator-bar<?php echo $heroIndicator === 0 ? ' active' : ''; ?>" data-index="<?php echo $heroIndicator; ?>"><div class="coyu-indicator-fill"></div></div>
                    <?php endfor; ?>
                </div>
            </div>
        </div>
    </section>

    <?= \DTBrand\BannerRenderer::render('promo_banner', 'dt-placement-banner--strip') ?>

    <!-- ════════════ SECTION 2: QUICK ACCESS BAR (COYU ROUNDED OVERLAP CARD SHEET) ════════════ -->
    <section class="home-quick-access-section" aria-label="Quick Access">
        <div class="home-section-container">
            <div class="quick-access-grid">
                <a href="/shop.php" class="quick-card card-shop">
                    <div class="quick-card-icon-wrap icon-shop">
                        <svg viewBox="0 0 24 24" class="quick-card-svg"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                    </div>
                    <div class="quick-card-info">
                        <span class="quick-card-badge badge-shop">Storefront</span>
                        <h3 class="quick-card-title">Shop Collection</h3>
                        <p class="quick-card-sub">Browse products currently in the catalog</p>
                    </div>
                    <span class="quick-card-arrow" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </span>
                </a>

                <a href="/reseller.php" class="quick-card card-reseller">
                    <div class="quick-card-icon-wrap icon-reseller">
                        <svg viewBox="0 0 24 24" class="quick-card-svg"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                    </div>
                    <div class="quick-card-info">
                        <span class="quick-card-badge badge-reseller">Reseller Account</span>
                        <h3 class="quick-card-title">Start Reselling</h3>
                        <p class="quick-card-sub">Share products and manage referrals</p>
                    </div>
                    <span class="quick-card-arrow" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </span>
                </a>

                <a href="/wholesale.php" class="quick-card card-wholesale">
                    <div class="quick-card-icon-wrap icon-wholesale">
                        <svg viewBox="0 0 24 24" class="quick-card-svg"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                    </div>
                    <div class="quick-card-info">
                        <span class="quick-card-badge badge-wholesale">Trade Pricing</span>
                        <h3 class="quick-card-title">Buy Wholesale</h3>
                        <p class="quick-card-sub">Bulk Lots & Quantity Slabs</p>
                    </div>
                    <span class="quick-card-arrow" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </span>
                </a>

                <?php if (!empty($dealProducts)): ?><a href="#section-deals" class="quick-card card-offers">
                    <div class="quick-card-icon-wrap icon-offers">
                        <svg viewBox="0 0 24 24" class="quick-card-svg"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                    </div>
                    <div class="quick-card-info">
                        <span class="quick-card-badge badge-offers">Current Offers</span>
                        <h3 class="quick-card-title">Special Offers</h3>
                        <p class="quick-card-sub">Browse current catalog discounts</p>
                    </div>
                    <span class="quick-card-arrow" aria-hidden="true">
                        <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </span>
                </a><?php endif; ?>
            </div>
        </div>
    </section>

    <!-- ════════════ SECTION 5: SHOP BY CATEGORY (SMART LUXURY SCROLL RAIL) ════════════ -->
    <?php if (!empty($categoriesList)): ?>
    <section class="home-section home-category-section" id="section-categories"<?= $homeSectionAttributes('category_grid') ?>>
        <div class="home-section-container">
            <div class="home-section-header home-cat-section-header">
                <div>
                    <span class="home-section-tag"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-1px;margin-right:4px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>CURATED ETHNIC COLLECTIONS</span>
                    <h2 class="home-section-title"><?= htmlspecialchars($homeSectionTitle('category_grid', 'Shop By Category'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <?php if ($homeSectionSubtitle('category_grid') !== ''): ?><p class="home-section-desc"><?= htmlspecialchars($homeSectionSubtitle('category_grid'), ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                </div>
                <div class="home-cat-header-actions">
                    <!-- Carousel Navigation Controls -->
                    <div class="home-cat-arrows-group">
                        <button type="button" class="home-cat-scroll-arrow prev" id="catScrollPrevBtn" onclick="if(typeof scrollCatRail==='function') scrollCatRail(-1);" aria-label="Previous categories">
                            <svg viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        </button>
                        <button type="button" class="home-cat-scroll-arrow next" id="catScrollNextBtn" onclick="if(typeof scrollCatRail==='function') scrollCatRail(1);" aria-label="Next categories">
                            <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Smart Horizontal Scroll Rail -->
            <div class="home-cat-carousel-wrap">
                <div class="home-cat-scroll-track" id="homeCatScrollTrack">
                    <?php foreach ($categoriesList as $cat): ?>
                    <a class="home-cat-card" href="/shop.php?category=<?= rawurlencode((string)$cat['name']) ?>">
                        <div class="home-cat-card-img-wrap">
                            <img src="<?= htmlspecialchars((string)$cat['img'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string)$cat['name'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy" class="home-cat-card-img" />
                        </div>
                        <div class="home-cat-card-body">
                            <h3 class="home-cat-card-name"><?= htmlspecialchars((string)$cat['name'], ENT_QUOTES, 'UTF-8') ?></h3>
                            <p class="home-cat-card-tagline"><?= htmlspecialchars((string)($cat['tagline'] ?? 'Browse available products'), ENT_QUOTES, 'UTF-8') ?></p>
                            <div class="home-cat-card-footer">
                                <span class="home-cat-card-count"><?= (int)$cat['count'] ?></span>
                                <span class="home-cat-explore-btn">Explore &rsaquo;</span>
                            </div>
                        </div>
                    </a>
                    <?php endforeach; ?>
                </div>

                <!-- Custom Scroll Progress Bar -->
                <div class="home-cat-scrollbar-track" id="homeCatScrollbarTrack">
                    <div class="home-cat-scrollbar-thumb" id="homeCatScrollbarThumb"></div>
                </div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- ════════════ SECTION 6: TRENDING NOW (MAIN STOREFRONT LISTING) ════════════ -->
    <?php if (!empty($products)): ?>
    <section class="home-section home-trending-section" id="section-trending"<?= $homeSectionAttributes('featured_products') ?>>
        <div class="home-section-container">
            <div class="home-section-header home-trending-section-header">
                <div>
                    <span class="home-section-tag trending-tag"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-1px;margin-right:4px;"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 3z"></path></svg>HOTTEST PICKS THIS WEEK</span>
                    <h2 class="home-section-title"><?= htmlspecialchars($homeSectionTitle('featured_products', 'Trending Now'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <?php if ($homeSectionSubtitle('featured_products') !== ''): ?><p class="home-section-desc"><?= htmlspecialchars($homeSectionSubtitle('featured_products'), ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                </div>
                <div class="home-trending-header-actions">
                    <!-- Carousel Navigation Controls -->
                    <div class="home-trending-arrows-group">
                        <button type="button" class="trending-scroll-arrow prev" id="trendingScrollPrevBtn" onclick="if(typeof scrollTrendingRail==='function') scrollTrendingRail(-1);" aria-label="Previous products">
                            <svg viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        </button>
                        <button type="button" class="trending-scroll-arrow next" id="trendingScrollNextBtn" onclick="if(typeof scrollTrendingRail==='function') scrollTrendingRail(1);" aria-label="Next products">
                            <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Products 1-Line Continuous Rail -->
            <div class="trending-rail-container">
                <div class="products-grid products-scroll-rail" id="productsGrid" role="list">
            <?php foreach ($products as $p): ?>
            <?php
                $badge_class = !empty($p['badge']) ? 'badge-'.strtolower(preg_replace('/[^a-z0-9]/', '', $p['badge'])) : '';
                $homePriceDisplay = ProductCatalog::getPriceDisplay($p, $currentUserRole);
                $homeBasePrice = (float)($homePriceDisplay['base_price'] ?? 0);
                $homeEffectivePrice = (float)($homePriceDisplay['effective_price'] ?? 0);
                $homeDiscountPct = !empty($homePriceDisplay['show_sale']) && $homeBasePrice > $homeEffectivePrice && $homeBasePrice > 0
                    ? (int)round((($homeBasePrice - $homeEffectivePrice) / $homeBasePrice) * 100)
                    : 0;
                $homeProductInStock = !empty($p['in_stock']) && (int)($p['stock_qty'] ?? 0) > 0;
                $pCols = array_values(array_filter((array)($p['colors'] ?? []), static fn($c) => trim((string)$c) !== ''));
                $pSizes = array_values(array_filter((array)($p['size'] ?? []), static fn($s) => trim((string)$s) !== ''));
            ?>
            <article class="product-card" role="listitem" data-product-id="<?= (int)$p['id'] ?>" data-category="<?= htmlspecialchars((string)$p['category'], ENT_QUOTES, 'UTF-8') ?>" data-price="<?= $homeEffectivePrice ?>" data-color="<?= htmlspecialchars((string)$p['color'], ENT_QUOTES, 'UTF-8') ?>" data-discount="<?= $homeDiscountPct ?>">
                <div class="card-image-wrap">
                    <a href="/product.php?id=<?= (int)$p['id'] ?>" style="display:block;width:100%;height:100%;">
                        <img src="<?= htmlspecialchars($p['image']) ?>" alt="<?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>" class="card-img" loading="lazy" onerror="this.onerror=null; this.src='/assets/images/no-image.svg';" />
                    </a>

                    <?php if (!empty($p['badge'])): ?>
                    <span class="card-badge <?= $badge_class ?>"><?= htmlspecialchars($p['badge']) ?></span>
                    <?php endif; ?>

                    <button class="card-wishlist-btn" data-id="<?= (int)$p['id'] ?>" aria-label="Wishlist <?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>" onclick="event.preventDefault();event.stopPropagation();if(typeof window.dtToggleWishlist==='function'){window.dtToggleWishlist(<?= (int)$p['id'] ?>);}else if(typeof window.toggleWishlistProduct==='function'){window.toggleWishlistProduct(<?= (int)$p['id'] ?>);}">
                        <svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                    </button>

                    <button type="button" class="card-mobile-qv-btn quick-view-btn" data-id="<?= (int)$p['id'] ?>" aria-label="Quick view <?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>" onclick="openQuickViewModal(<?= (int)$p['id'] ?>)">
                        <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                    </button>

                    <div class="card-quick-view">
                        <button type="button" class="quick-view-btn" aria-label="Quick view <?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>" onclick="openQuickViewModal(<?= (int)$p['id'] ?>)">Quick View</button>
                    </div>

                    <!-- 1-Tap Share Button (Opens SmartShare) -->
                    <button type="button" class="card-share-btn" data-id="<?= (int)$p['id'] ?>" aria-label="Share <?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>" title="Share on WhatsApp" onclick="event.stopPropagation();event.preventDefault();if(typeof window.shareProductCard==='function'){window.shareProductCard(<?= (int)$p['id'] ?>);}">
                        <svg viewBox="0 0 24 24"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"/><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"/></svg>
                    </button>

                    <span class="card-cat-photo-tag"><?= htmlspecialchars((string)$p['category'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>

                <div class="card-body">
                    <div class="card-sku-rating-row">
                        <span class="card-sku-text"><?= htmlspecialchars((string)$p['sku'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if ((int)($p['reviews_count'] ?? 0) > 0 && (float)($p['rating'] ?? 0) > 0): ?>
                        <span class="card-rating-badge" style="display:inline-flex; align-items:center; gap:4px;"><svg width="10" height="10" viewBox="0 0 24 24" fill="#D4AF37" stroke="#8A681F" stroke-width="1.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg><span><?= number_format((float)$p['rating'], 1) ?> (<?= (int)$p['reviews_count'] ?>)</span></span>
                        <?php else: ?><span class="card-rating-badge">No reviews yet</span><?php endif; ?>
                    </div>

                    <h3 class="card-name">
                        <a href="/product.php?id=<?= (int)$p['id'] ?>">
                            <?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>
                        </a>
                    </h3>

                    <div class="card-info-text-row">
                        <span class="card-colors-text"><?= $pCols ? count($pCols) . ' colors' : 'Color details on request' ?></span>
                        <span class="card-sizes-text"><?= htmlspecialchars($pSizes ? implode(', ', $pSizes) : 'Size details on request', ENT_QUOTES, 'UTF-8') ?></span>
                    </div>

                    <div class="card-price-row">
                        <?php if (!empty($homePriceDisplay['is_purchasable']) && $homeEffectivePrice > 0): ?>
                        <span class="card-price">₹<?= number_format($homeEffectivePrice) ?></span>
                        <?php if ($homeDiscountPct > 0): ?>
                        <span class="card-old-price">₹<?= number_format($homeBasePrice) ?></span>
                        <?php endif; ?>
                        <?php else: ?>
                        <span class="card-price"><?= htmlspecialchars((string)($homePriceDisplay['price_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?: 'Price unavailable' ?></span>
                        <?php endif; ?>
                        <?php if ($homeDiscountPct > 0): ?>
                        <span class="card-price-discount"><?= $homeDiscountPct ?>% OFF</span>
                        <?php endif; ?>
                    </div>

                    <div class="card-btn-row">
                        <?php if ($homeProductInStock && !empty($homePriceDisplay['is_purchasable']) && $homeEffectivePrice > 0): ?>
                        <button type="button" class="card-add-cart-btn" data-id="<?= (int)$p['id'] ?>" onclick="event.preventDefault();event.stopPropagation();if(typeof window.dtAddToCart==='function'){window.dtAddToCart(<?= (int)$p['id'] ?>);}else if(typeof window.addToCart==='function'){window.addToCart(<?= (int)$p['id'] ?>,1);}">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                            <span>Add to Cart</span>
                        </button>
                        <?php else: ?><a class="card-add-cart-btn" href="/product.php?id=<?= (int)$p['id'] ?>"><?= $homeProductInStock ? 'View Details' : 'Out of Stock' ?></a><?php endif; ?>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; /* end Trending Now */ ?>

    <!-- ════════════ SECTION 11: CURRENT CATALOG OFFERS ════════════ -->
    <?php if (!empty($dealProducts)): ?>
    <section class="home-section home-deals-section" id="section-deals"<?= $homeSectionAttributes('deals') ?>>
        <div class="home-section-container">
            <div class="home-deal-header">
                <div class="deal-header-left">
                    <span class="home-section-tag deal-tag"><span class="deal-live-dot" aria-hidden="true"></span><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-1px;margin-right:4px;"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>CURRENT CATALOG OFFERS</span>
                    <h2 class="home-section-title deal-section-title"><?= htmlspecialchars($homeSectionTitle('deals', 'Current Offers'), ENT_QUOTES, 'UTF-8') ?> — Up to <?= (int)$dealMaxDiscount ?>% OFF</h2>
                    <?php if ($homeSectionSubtitle('deals') !== ''): ?><p class="home-section-desc"><?= htmlspecialchars($homeSectionSubtitle('deals'), ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                    <p class="deal-section-subtitle">Available discounts and prices are based on your account pricing.</p>
                </div>
                <div class="deal-header-actions">
                    <div class="deal-slider-arrows">
                        <button type="button" class="deal-nav-arrow deal-nav-prev dt-btn dt-btn-pale" id="dealScrollPrevBtn" onclick="if(typeof scrollDealsRail==='function') scrollDealsRail(-1);" aria-label="Previous deals"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
                        <button type="button" class="deal-nav-arrow deal-nav-next dt-btn dt-btn-pale" id="dealScrollNextBtn" onclick="if(typeof scrollDealsRail==='function') scrollDealsRail(1);" aria-label="Next deals"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
                    </div>
                </div>
            </div>

            <!-- 1 Line Continuous Scroll on Desktop / Smooth 2-Row Rail on Mobile -->
            <div class="home-deals-grid" id="homeDealsGrid">
                <?php foreach (array_slice($dealProducts, 0, 10) as $p):
                    $dealDisplay = ProductCatalog::getPriceDisplay($p, $currentUserRole);
                    $dealPrice = (float)($dealDisplay['effective_price'] ?? 0);
                    $dealMrp = (float)($dealDisplay['base_price'] ?? 0);
                    $dealSavings = max(0, $dealMrp - $dealPrice);
                    $dealStockQty = (int)($p['stock_qty'] ?? 0);
                ?>
                <div class="home-deal-card">
                    <div class="deal-card-img-wrap">
                        <span class="deal-card-badge-top">SAVE <?= (int)($dealDiscounts[(int)$p['id']] ?? 0) ?>%</span>
                        <a href="/product.php?id=<?= (int)$p['id'] ?>" class="deal-card-img-link">
                            <img src="<?= htmlspecialchars((string)$p['image']) ?>" alt="<?= htmlspecialchars((string)$p['name']) ?>" class="deal-card-img" loading="lazy" />
                        </a>
                        <?php if (!empty($p['rating'])): ?>
                        <span class="deal-img-rating-pill" aria-label="Rating <?= htmlspecialchars((string)$p['rating']) ?>">
                            <svg width="10" height="10" viewBox="0 0 24 24" fill="#D4AF37" stroke="none"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                            <span><?= htmlspecialchars((string)$p['rating']) ?></span>
                        </span>
                        <?php endif; ?>
                        <button type="button" class="deal-card-qv-btn" onclick="event.preventDefault();event.stopPropagation();if(typeof window.openQV==='function'){window.openQV(<?= (int)$p['id'] ?>);}" aria-label="Quick view <?= htmlspecialchars((string)$p['name']) ?>" title="Quick View">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                        </button>
                        <button type="button" class="deal-card-wish-btn card-wishlist-btn" data-id="<?= (int)$p['id'] ?>" onclick="event.preventDefault();event.stopPropagation();if(typeof window.dtToggleWishlist==='function'){window.dtToggleWishlist(<?= (int)$p['id'] ?>);}else if(typeof window.toggleWishlistProduct==='function'){window.toggleWishlistProduct(<?= (int)$p['id'] ?>);}" aria-label="Add to wishlist">
                            <svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                        </button>
                    </div>
                    <div class="deal-card-body">
                        <div class="deal-sku-row">
                            <span class="deal-sku-text"><?= htmlspecialchars((string)$p['sku']) ?></span>
                            <?php if ($dealSavings > 0): ?>
                            <span class="deal-save-chip">Save ₹<?= number_format($dealSavings) ?></span>
                            <?php endif; ?>
                        </div>
                        <h4 class="deal-card-title">
                            <a href="/product.php?id=<?= (int)$p['id'] ?>"><?= htmlspecialchars((string)$p['name']) ?></a>
                        </h4>
                        <div class="deal-card-prices">
                            <span class="deal-sale-price">₹<?= number_format($dealPrice) ?></span>
                            <?php if ($dealMrp > $dealPrice): ?>
                            <span class="deal-mrp">₹<?= number_format($dealMrp) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="deal-stock-bar-wrap">
                            <span class="deal-stock-text"><span class="deal-stock-dot"></span><?= $dealStockQty ?> in stock</span>
                        </div>
                        <button type="button" class="deal-btn-claim card-add-cart-btn" data-id="<?= (int)$p['id'] ?>" onclick="event.preventDefault();event.stopPropagation();if(typeof window.dtAddToCart==='function'){window.dtAddToCart(<?= (int)$p['id'] ?>);}else if(typeof window.addToCart==='function'){window.addToCart(<?= (int)$p['id'] ?>,1);}">
                            <svg class="deal-btn-bag" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                            <span>Add to Cart</span>
                            <svg class="deal-btn-arrow" viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </button>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="deal-rail-footer">
                <div class="deal-rail-progress" aria-hidden="true">
                    <div class="deal-rail-progress-fill" id="dealRailProgressFill"></div>
                </div>
                <a href="/shop.php?sort=discount" class="deal-view-all-link">Browse Products by Discount <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg></a>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- ════════════ SECTION 19: COLLECTION BANNERS ════════════ -->
    <?php if (!empty($homeCollections)): ?>
    <section class="home-section" id="section-collections"<?= $homeSectionAttributes('collections_grid') ?>>
        <div class="home-section-container">
            <div class="home-section-header">
                <div>
                    <span class="home-section-tag"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-1px;margin-right:4px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>EDITORIAL CURATIONS</span>
                    <h2 class="home-section-title"><?= htmlspecialchars($homeSectionTitle('collections_grid', 'Signature Collections'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <?php if ($homeSectionSubtitle('collections_grid') !== ''): ?><p class="home-section-desc"><?= htmlspecialchars($homeSectionSubtitle('collections_grid'), ENT_QUOTES, 'UTF-8') ?></p><?php endif; ?>
                </div>
            </div>

            <div class="collections-banner-grid">
                <?php foreach (array_slice($homeCollections, 0, 6) as $homeCollection):
                    $homeCollectionTitle = (string)($homeCollection['title'] ?? 'Collection');
                    $homeCollectionSlug = trim((string)($homeCollection['slug'] ?? ''));
                    if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $homeCollectionSlug)) continue;
                    $homeCollectionImage = trim((string)($homeCollection['image_url'] ?? ''));
                    if (!preg_match('#^(https://|/)#i', $homeCollectionImage)) $homeCollectionImage = '';
                ?>
                <a class="col-banner-card" href="/collection/<?= rawurlencode($homeCollectionSlug) ?>" style="text-decoration:none;">
                    <?php if ($homeCollectionImage !== ''): ?><img src="<?= htmlspecialchars($homeCollectionImage, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;"><?php endif; ?>
                    <span class="col-banner-content">
                        <?php if (!empty($homeCollection['badge'])): ?><span class="col-tag"><?= htmlspecialchars((string)$homeCollection['badge'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                        <span class="col-title" style="display:block;"><?= htmlspecialchars($homeCollectionTitle, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if (!empty($homeCollection['tagline'])): ?><span class="col-link"><?= htmlspecialchars((string)$homeCollection['tagline'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
                    </span>
                </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- ════════════ SECTION 20: CATALOG BROWSE (2-LINE HORIZONTAL SCROLL) ════════════ -->
    <?php if (!empty($products)): ?>
    <section class="home-section rec-section" id="section-recommended"<?= $homeSectionAttributes('recommended_products') ?>>
        <div class="home-section-container">
            <!-- Luxury Section Header with Badges, Subtitle and Controls -->
            <div class="rec-section-header">
                <div class="rec-header-titles">
                    <div class="rec-label-wrap">
                        <span class="rec-label-pill">CATALOG PICKS</span>
                    </div>
                    <h2 class="home-section-title rec-title" id="recommendedTitle"><?= htmlspecialchars($homeSectionTitle('recommended_products', 'Browse the Collection'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <p class="rec-subtitle"><?= htmlspecialchars($homeSectionSubtitle('recommended_products', 'Explore products currently available in our catalog.'), ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                
                <div class="rec-header-controls">
                    <div class="rec-nav-arrows">
                        <button type="button" class="rec-arrow-btn rec-prev-arrow" onclick="window.slideRecommended(-1)" aria-label="Previous Recommendations">
                            <svg viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        </button>
                        <button type="button" class="rec-arrow-btn rec-next-arrow" onclick="window.slideRecommended(1)" aria-label="Next Recommendations">
                            <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Category Filter Pills Bar -->
            <div class="rec-filter-pills-bar">
                <button type="button" class="rec-filter-pill active" onclick="window.filterRecommendedCategory('All', this)"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-1px;margin-right:4px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>All Picks (<?= count($products) ?>)</button>
                <?php foreach ($categoriesList as $catItem): $recCategoryName = (string)($catItem['name'] ?? ''); ?>
                <button type="button" class="rec-filter-pill" data-category-filter="<?= htmlspecialchars($recCategoryName, ENT_QUOTES, 'UTF-8') ?>" onclick="window.filterRecommendedCategory(this.dataset.categoryFilter, this)"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-1px;margin-right:4px;"><path d="M2 4l3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"></path></svg><?= htmlspecialchars($recCategoryName, ENT_QUOTES, 'UTF-8') ?></button>
                <?php endforeach; ?>
            </div>

            <!-- 2-Line Horizontal Scrolling Multi-Row Track (Desktop: 5 per row, Mobile: 2 per row) -->
            <div class="rec-scroll-wrap" id="recScrollWrap">
                <div class="rec-scroll-track" id="recommendedGrid">
                    <?php
                    foreach ($products as $p):
                        $recPrice = ProductCatalog::getPriceDisplay($p, $currentUserRole);
                        $recBasePrice = (float)($recPrice['base_price'] ?? 0);
                        $recEffectivePrice = (float)($recPrice['effective_price'] ?? 0);
                        $recDiscountPct = !empty($recPrice['show_sale']) && $recBasePrice > $recEffectivePrice && $recBasePrice > 0
                            ? (int)round((($recBasePrice - $recEffectivePrice) / $recBasePrice) * 100)
                            : 0;
                        $recRating = (float)($p['rating'] ?? 0);
                        $recReviewCount = (int)($p['reviews_count'] ?? 0);
                        $recInStock = !empty($p['in_stock']) && (int)($p['stock_qty'] ?? 0) > 0;
                    ?>
                    <article class="rec-card" data-category="<?= htmlspecialchars((string)$p['category'], ENT_QUOTES, 'UTF-8') ?>" data-product-id="<?= (int)$p['id'] ?>">
                        <!-- Pure Luxury Image Showcase with Badges & Action Overlays -->
                        <div class="rec-img-wrap">
                            <a href="/product.php?id=<?= (int)$p['id'] ?>" class="rec-img-link" title="<?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>">
                        <img src="<?= htmlspecialchars((string)$p['image'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?>" class="rec-card-img" loading="lazy" />
                            </a>
                            
                            <!-- Only show a discount when the saved role price has a real sale. -->
                            <div class="rec-badges-top">
                                <?php if ($recDiscountPct > 0): ?><span class="rec-badge-disc"><?= $recDiscountPct ?>% OFF</span><?php endif; ?>
                            </div>

                            <!-- Quick Action Buttons Overlay -->
                            <div class="rec-overlay-actions">
                                <button type="button" class="rec-action-btn rec-wishlist-btn card-wishlist-btn" data-id="<?= (int)$p['id'] ?>" onclick="event.preventDefault();event.stopPropagation();if(typeof window.dtToggleWishlist==='function'){window.dtToggleWishlist(<?= (int)$p['id'] ?>);}else if(typeof window.toggleWishlistProduct==='function'){window.toggleWishlistProduct(<?= (int)$p['id'] ?>);}" aria-label="Add to Wishlist" title="Add to Wishlist">
                                    <svg viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                                </button>
                                <button type="button" class="rec-action-btn rec-quickview-btn" onclick="if(typeof openQuickView==='function'){openQuickView(<?= (int)$p['id'] ?>);}else{window.location.href='/product.php?id=<?= (int)$p['id'] ?>';} event.stopPropagation();" aria-label="Quick View" title="Quick View">
                                    <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="rec-card-body">
                            <div class="rec-card-meta">
                                <span class="rec-card-cat"><?= htmlspecialchars((string)$p['category'], ENT_QUOTES, 'UTF-8') ?></span>
                                <span class="rec-card-rating">
                                    <?php if ($recReviewCount > 0 && $recRating > 0): ?>
                                    <svg width="10" height="10" viewBox="0 0 24 24" fill="#D4AF37" stroke="#8A681F" stroke-width="1.5"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
                                    <?= number_format($recRating, 1) ?> (<?= $recReviewCount ?>)
                                    <?php else: ?>No reviews yet<?php endif; ?>
                                </span>
                            </div>
                            <h3 class="rec-card-title">
                                <a href="/product.php?id=<?= (int)$p['id'] ?>"><?= htmlspecialchars((string)$p['name'], ENT_QUOTES, 'UTF-8') ?></a>
                            </h3>
                            <div class="rec-card-price-row">
                                <?php if (!empty($recPrice['is_purchasable']) && $recEffectivePrice > 0): ?>
                                <span class="rec-card-price">₹<?= number_format($recEffectivePrice) ?></span>
                                <?php if ($recDiscountPct > 0): ?>
                                <span class="rec-card-mrp">₹<?= number_format($recBasePrice) ?></span>
                                <?php endif; ?>
                                <?php else: ?>
                                <span class="rec-card-price-label"><?= htmlspecialchars((string)($recPrice['price_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?: 'Price unavailable' ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($recInStock && !empty($recPrice['is_purchasable']) && $recEffectivePrice > 0): ?>
                            <button type="button" class="rec-card-add-btn card-add-cart-btn" data-id="<?= (int)$p['id'] ?>" onclick="event.preventDefault();event.stopPropagation();if(typeof window.dtAddToCart==='function'){window.dtAddToCart(<?= (int)$p['id'] ?>);}else if(typeof window.addToCart==='function'){window.addToCart(<?= (int)$p['id'] ?>,1);}">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
                                <span>Add to Cart</span>
                            </button>
                            <?php else: ?>
                            <a class="rec-card-add-btn" href="/product.php?id=<?= (int)$p['id'] ?>"><?= $recInStock ? 'View Details' : 'Out of Stock' ?></a>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Scroll Progress Track Indicator -->
            <div class="rec-scrollbar-track" id="recScrollbarTrack">
                <div class="rec-scrollbar-thumb" id="recScrollbarThumb"></div>
            </div>
        </div>
    </section>
    <?php endif; /* end Recommended For You */ ?>

    <!-- ════════════ SECTION 21: RECENTLY VIEWED ════════════ -->
    <section class="home-section" id="section-recently-viewed" style="display:none;">
        <div class="home-section-container">
            <div class="home-section-header">
                <div>
                    <span class="home-section-tag"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="display:inline-block;vertical-align:-1px;margin-right:4px;"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>BROWSING HISTORY</span>
                    <h2 class="home-section-title">Recently Viewed Products</h2>
                </div>
                <div class="home-section-actions" style="display:flex; align-items:center; gap:12px;">
                    <button type="button" class="home-section-sub-link" onclick="if(typeof window.clearRecentlyViewed==='function') window.clearRecentlyViewed();" style="background:none; border:none; color:var(--dark-gold, #8A681F); font-size:0.80rem; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:4px; text-decoration:underline;"><span>Clear History</span><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
                    <div class="rv-scroll-nav-btns" style="display:flex; gap:6px;">
                        <button type="button" class="rv-nav-btn rv-prev-btn" onclick="window.slideRecentlyViewed(-1)" aria-label="Previous Recently Viewed">
                            <svg viewBox="0 0 24 24"><polyline points="15 18 9 12 15 6"></polyline></svg>
                        </button>
                        <button type="button" class="rv-nav-btn rv-next-btn" onclick="window.slideRecentlyViewed(1)" aria-label="Next Recently Viewed">
                            <svg viewBox="0 0 24 24"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </button>
                    </div>
                </div>
            </div>

            <div class="recently-viewed-rail-wrap">
                <div class="recently-viewed-track" id="recentlyViewedTrack">
                    <!-- Dynamically populated from localStorage via JS -->
                </div>
            </div>
            <div class="rv-scrollbar-track" id="rvScrollbarTrack">
                <div class="rv-scrollbar-thumb" id="rvScrollbarThumb"></div>
            </div>
        </div>
    </section>

    <!-- ════════════ SECTION 26: PUBLISHED CUSTOMER REVIEWS ════════════ -->
    <?php if (!empty($reviewsReadAvailable)): ?>
    <section class="home-section section-reviews-luxury" id="section-reviews"<?= $homeSectionAttributes('customer_reviews') ?>>
        <div class="home-section-container">
            <div class="home-section-header rev-header-flex">
                <div>
                    <span class="home-section-tag rev-section-tag">CUSTOMER FEEDBACK</span>
                    <h2 class="home-section-title"><?= htmlspecialchars($homeSectionTitle('customer_reviews', 'Reviews from Our Customers'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <p class="home-section-desc"><?= htmlspecialchars($homeSectionSubtitle('customer_reviews', 'Approved reviews shared by customers.'), ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                <?php if (count($dbApprovedReviews) > 1): ?>
                <div class="rev-nav-arrows">
                    <button type="button" class="rev-arrow-btn dt-btn dt-btn-pale" onclick="slideReviews('left')" aria-label="Previous reviews" style="display:inline-flex;align-items:center;justify-content:center;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
                    <button type="button" class="rev-arrow-btn dt-btn dt-btn-pale" onclick="slideReviews('right')" aria-label="Next reviews" style="display:inline-flex;align-items:center;justify-content:center;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
                </div>
                <?php endif; ?>
            </div>
            <div class="reviews-track-wrap">
                <div class="reviews-track active" id="tab-reviews-customers">
                    <?php if ($dbApprovedReviews): foreach ($dbApprovedReviews as $revRow):
                        $revName = trim((string)($revRow['customer_name'] ?? 'Customer')) ?: 'Customer';
                        $revRating = max(1, min(5, (int)($revRow['rating'] ?? 1)));
                        $revText = trim((string)($revRow['review_text'] ?? ''));
                        if ($revText === '') continue;
                        $revProd = trim((string)($revRow['product_title'] ?? '')) ?: 'Product review';
                        $revInitial = strtoupper(substr($revName, 0, 1));
                        $revVerified = !empty($revRow['verified_buyer']);
                    ?>
                    <article class="review-card">
                        <div class="rev-card-top">
                            <div class="rev-stars-box">
                                <span class="rev-stars" aria-label="<?= $revRating ?> out of 5 stars" style="display:inline-flex;align-items:center;gap:2px;">
                                    <?php for ($si = 0; $si < $revRating; $si++): ?><svg width="13" height="13" viewBox="0 0 24 24" fill="#D4AF37" stroke="#8A681F" stroke-width="1.5" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg><?php endfor; ?>
                                </span>
                                <span class="rev-score-badge"><?= number_format((float)$revRating, 1) ?></span>
                            </div>
                            <span class="rev-verified-badge rev-badge-retailer"><?= $revVerified ? 'Verified Purchase' : 'Approved Review' ?></span>
                        </div>
                        <div class="rev-product-pill"><span><?= htmlspecialchars($revProd, ENT_QUOTES, 'UTF-8') ?></span></div>
                        <div class="rev-text-wrap"><p class="rev-text">&ldquo;<?= htmlspecialchars($revText, ENT_QUOTES, 'UTF-8') ?>&rdquo;</p></div>
                        <div class="rev-author-row">
                            <div class="rev-avatar rev-av-gold" aria-hidden="true"><?= htmlspecialchars($revInitial, ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="rev-author-meta"><h5 class="rev-name"><?= htmlspecialchars($revName, ENT_QUOTES, 'UTF-8') ?></h5><span class="rev-location">Customer review</span></div>
                        </div>
                    </article>
                    <?php endforeach; else: ?>
                    <p class="reviews-empty-state">No approved customer reviews are available yet.</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (count($dbApprovedReviews) > 1): ?>
            <div class="rev-scrollbar-track" id="revScrollbarTrack"><div class="rev-scrollbar-thumb" id="revScrollbarThumb"></div></div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- ════════════ SECTION 29: PRODUCT VIDEO FEED ════════════ -->
    <?php if (!empty($homeReelProducts)): ?>
    <section class="home-section section-reels-luxury" id="section-reels"<?= $homeSectionAttributes('product_videos') ?>>
        <div class="home-section-container">
            <div class="home-section-header reels-header-flex">
                <div>
                    <span class="home-section-tag reels-section-tag">
                        <svg viewBox="0 0 24 24" class="tag-live-icon"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                        REAL PRODUCT VIDEOS
                    </span>
                    <h2 class="home-section-title"><?= htmlspecialchars($homeSectionTitle('product_videos', 'Watch Product Videos'), ENT_QUOTES, 'UTF-8') ?></h2>
                    <p class="home-section-desc"><?= htmlspecialchars($homeSectionSubtitle('product_videos', 'View product media and craftsmanship details before you buy.'), ENT_QUOTES, 'UTF-8') ?></p>
                </div>
                
                <div class="reels-header-controls">
                    <button type="button" class="reels-open-all-btn dt-btn dt-btn-gold" onclick="if(typeof window.openReelsModal==='function') window.openReelsModal(0);">
                        <span>Watch Product Videos</span>
                        <svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor"><polygon points="5 3 19 12 5 21 5 3"></polygon></svg>
                    </button>
                    <!-- 1-Tap Navigation Arrows -->
                    <div class="reels-nav-arrows">
                        <button type="button" class="reels-arrow-btn dt-btn dt-btn-pale" onclick="scrollReelsRail(-1)" aria-label="Previous Reels" style="display:inline-flex; align-items:center; justify-content:center;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="15 18 9 12 15 6"></polyline></svg></button>
                        <button type="button" class="reels-arrow-btn dt-btn dt-btn-pale" onclick="scrollReelsRail(1)" aria-label="Next Reels" style="display:inline-flex; align-items:center; justify-content:center;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></button>
                    </div>
                </div>
            </div>

            <!-- 1-Line Reels Scrolling Rail Wrapper -->
            <div class="reels-track-wrap">
                <div class="home-reels-strip" id="homeReelsTrack">
                    <?php foreach ($homeReelProducts as $rIdx => $rp):
                        $rImg = (!empty($rp['image']) && $rp['image'] !== '/assets/images/no-image.svg')
                            ? $rp['image'] : (!empty($rp['images'][0]) ? $rp['images'][0] : '/assets/images/no-image.svg');
                        $rName = trim((string)($rp['name'] ?? $rp['title'] ?? ''));
                        $rFabric = trim((string)($rp['fabric'] ?? ''));
                        $rCat = trim((string)($rp['category'] ?? ''));
                        $rPriceDisplay = ProductCatalog::getPriceDisplay($rp, $currentUserRole);
                        $rPrice = (float)($rPriceDisplay['effective_price'] ?? 0);
                        $rReviews = (int)($rp['reviews_count'] ?? 0);
                        $hasVid = !empty($rp['has_video']) || !empty($rp['video']) || !empty($rp['videos']) || !empty($rp['embed']) || !empty($rp['embeds']);
                    ?>
                    <div class="home-reel-card" onclick="if(typeof window.openReelsModal==='function') window.openReelsModal(<?php echo (int)$rIdx; ?>);" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();if(typeof window.openReelsModal==='function') window.openReelsModal(<?php echo (int)$rIdx; ?>);}" role="button" tabindex="0">
                        <div class="reel-media-box">
                            <img src="<?php echo htmlspecialchars($rImg); ?>" alt="<?php echo htmlspecialchars($rName); ?>" class="reel-img" loading="lazy"<?php echo $rImg === '/assets/images/no-image.svg' ? ' style="opacity:.45;"' : ''; ?> />
                            <div class="reel-top-bar">
                                <span class="reel-live-tag"><span class="reel-pulse-dot"></span> PRODUCT VIDEO</span>
                                <?php if ($rReviews > 0): ?>
                                <span class="reel-views-pill">
                                    <svg viewBox="0 0 24 24"><path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8l-6.2 3.2L7 14.2 2 9.3l6.9-1L12 2z"/></svg>
                                    <?php echo number_format($rReviews); ?> reviews
                                </span>
                                <?php endif; ?>
                            </div>
                            <div class="reel-center-play">
                                <div class="reel-play-btn">
                                    <svg viewBox="0 0 24 24" class="reel-play-svg"><polygon points="6 3 20 12 6 21 6 3"></polygon></svg>
                                </div>
                            </div>
                            <div class="reel-info-overlay">
                                <h4 class="reel-title"><?php echo htmlspecialchars($rName !== '' ? $rName : 'DT Brand\'s Attire'); ?></h4>
                                <div class="reel-meta-row">
                                    <?php $rMeta = $rFabric !== '' ? $rFabric : $rCat; ?>
                                    <?php if ($rMeta !== ''): ?>
                                    <span class="reel-fabric"><?php echo htmlspecialchars($rMeta); ?></span>
                                    <?php endif; ?>
                                    <span class="reel-price"><?php echo $rPrice > 0 ? '₹' . number_format($rPrice) : 'Price on request'; ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Real-Time Progress Scrollbar -->
            <div class="reels-scrollbar-track" id="reelsScrollbarTrack">
                <div class="reels-scrollbar-thumb" id="reelsScrollbarThumb"></div>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- ════════════ SECTION 30: WHATSAPP CONCIERGE CTA ════════════ -->
    <section class="home-wa-concierge-section">
        <div class="home-section-container">
            <div class="home-wa-card">
                <div class="home-wa-left">
                    <div class="home-wa-icon-large">
                        <svg viewBox="0 0 24 24" width="36" height="36" fill="#FFFFFF"><path d="M12.04 2c-5.46 0-9.91 4.45-9.91 9.91 0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91 0-2.65-1.03-5.14-2.9-7.01A9.816 9.816 0 0 0 12.04 2z"></path></svg>
                    </div>
                    <div>
                        <h3 class="home-wa-title">Need Styling Advice, Reseller Support or Wholesale Quotes?</h3>
                        <p class="home-wa-sub">Message us for product, reseller, and wholesale support.</p>
                    </div>
                </div>
                <div class="home-wa-right">
                    <a href="https://api.whatsapp.com/send?phone=917046363528&text=Hi%2C%20I%20would%20like%20to%20know%20more%20about%20DT%20Brand%20products%2C%20reselling%20and%20wholesale." target="_blank" rel="noopener noreferrer" class="home-wa-btn">
                        <span>Chat on WhatsApp</span>
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
                    </a>
                </div>
            </div>
        </div>
    </section>

    <script>
    (function () {
        var wrapper = document.querySelector('.page-wrapper');
        if (!wrapper) return;
        var sections = Array.prototype.slice.call(wrapper.querySelectorAll(':scope > [data-homepage-layout-key]'));
        if (sections.length < 2) return;
        var positions = new Map(sections.map(function (section, index) { return [section, index]; }));
        var ordered = sections.slice().sort(function (a, b) {
            var orderDelta = Number(a.dataset.homepageLayoutOrder) - Number(b.dataset.homepageLayoutOrder);
            return orderDelta || positions.get(a) - positions.get(b);
        });
        if (ordered.every(function (section, index) { return section === sections[index]; })) return;
        var slots = sections.map(function (section) {
            var slot = document.createComment('homepage-section-slot');
            section.parentNode.insertBefore(slot, section);
            section.remove();
            return slot;
        });
        ordered.forEach(function (section, index) {
            slots[index].parentNode.insertBefore(section, slots[index]);
        });
        slots.forEach(function (slot) { slot.remove(); });
    })();
    </script>

    <!-- ════════════ SECTION 30.5: MASTER LUXURY DESIGNER FOOTER ════════════ -->
    <?php include_once __DIR__ . '/includes/footer.php'; ?>

</div><!-- /.page-wrapper -->

<!-- ════════════ SECTION 31: SMART ANIMATED MOBILE BOTTOM FOOTER ════════════ -->
<?php include_once __DIR__ . '/includes/homebottomfooter.php'; ?>

<!-- ════════════ MASTER MODAL SYSTEM INTEGRATIONS ════════════ -->
<!-- ════ GLOBAL REAL-TIME CART & WISHLIST SYNC ENGINE ════ -->
<script src="/assets/js/dt-cart-sync.js?v=<?= @filemtime(__DIR__ . '/assets/js/dt-cart-sync.js') ?: '3.3.0' ?>"></script>

<?php include_once __DIR__ . '/Shared/quickview.php'; ?>
<?php include_once __DIR__ . '/Shared/smartshare.php'; ?>
<?php include_once __DIR__ . '/Shared/reels.php'; ?>
<?php include_once __DIR__ . '/Shared/cart.php'; ?>
<?php include_once __DIR__ . '/Shared/wishlist.php'; ?>
<?php include_once __DIR__ . '/Shared/checkout.php'; ?>


<div class="toast-container" id="toastContainer" aria-live="assertive" aria-atomic="true"></div>

<!-- ════════════ MASTER ENGINE SCRIPT ════════════ -->
<script src="/assets/js/home.js?v=<?= @filemtime(__DIR__ . '/assets/js/home.js') ?: '3.3.0' ?>"></script>

</body>
</html>
