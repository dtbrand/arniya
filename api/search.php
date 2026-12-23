<?php
/**
 * api/search.php — Live High-Speed Predictive Autocomplete & Faceted Search API
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/RateLimiter.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;
use DTBrand\ProductCatalog;
use DTBrand\Auth;

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Search requests require GET.']);
    exit;
}
$rawQuery = $_GET['q'] ?? ($_GET['query'] ?? ($_GET['search'] ?? ''));
$rawCategory = $_GET['category'] ?? ($_GET['cat'] ?? '');
$rawLimit = $_GET['limit'] ?? 15;
if (!is_string($rawQuery) || strlen($rawQuery) > 480
    || !is_string($rawCategory) || strlen($rawCategory) > 400
    || (!(is_int($rawLimit) && $rawLimit >= 0) && !(is_string($rawLimit) && preg_match('/^[0-9]{1,10}$/D', $rawLimit)))) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_query', 'message' => 'Search text, category, or result limit has an invalid format.']);
    exit;
}
$parsedLimit = filter_var($rawLimit, FILTER_VALIDATE_INT);
$limit = $parsedLimit === false ? 15 : max(1, min(30, $parsedLimit));

$clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: '127.0.0.1';
\RateLimiter::enforce('catalog_search', $clientIp, 120, 1);

Auth::initSession();
$currentUser = Auth::getCurrentUser();
$userRole = 'guest';
$isAdmin = dt_api_is_admin();
if ($isAdmin) {
    // Admin search is role-enriched and can include draft catalog fields and
    // wholesale prices, so the admin's products.view grant must be explicit.
    dt_api_require_admin('view product search results', 'products');
    $userRole = 'admin';
} elseif ($currentUser) {
    $userRole = dt_api_resolve_customer_role($currentUser);
}
if ($userRole === 'wholesaler') { $userRole = 'wholesale'; }
if ($userRole === '' || $userRole === 'retail') { $userRole = 'customer'; }

$q = trim($rawQuery);
$category = trim($rawCategory);
$q = function_exists('mb_substr') ? mb_substr($q, 0, 120, 'UTF-8') : substr($q, 0, 120);
$category = function_exists('mb_substr') ? mb_substr($category, 0, 100, 'UTF-8') : substr($category, 0, 100);

$results = [
    'query' => $q,
    'total' => 0,
    'categories' => [],
    'products' => [],
    'suggestions' => [],
    'limit' => $limit,
    'has_more' => false
];

// 1. Fetch matching categories
$pdo = Database::getConnection();
if ($pdo !== null && !Database::isMockMode()) {
    try {
        // Reuse the catalog's active-only category source and real product
        // counts; the stored categories.products_count values are stale seeds.
        $activeCategories = ProductCatalog::getCategoriesWithDetails(true);
        if ($q !== '') {
            $needle = strtolower($q);
            $activeCategories = array_values(array_filter($activeCategories, static function(array $c) use ($needle): bool {
                return str_contains(strtolower((string)($c['name'] ?? '')), $needle)
                    || str_contains(strtolower((string)($c['description'] ?? '')), $needle);
            }));
        }
        $results['categories'] = array_slice($activeCategories, 0, $q !== '' ? 5 : 6);
    } catch (\Throwable $e) {}
}

// 2. Fetch matching products or trending products if q is empty
$all = ProductCatalog::getForRole($userRole);
$matchedProducts = [];

$searchTokens = [];
if (!empty($q)) {
    $normalizedQ = strtolower($q);
    $normalizedQ = str_replace(['sarees', 'lehengas', 'gowns', 'kurtis'], ['saree', 'lehenga', 'gown', 'kurti'], $normalizedQ);
    $searchTokens = array_values(array_filter(preg_split('/[\s,\-\+]+/', $normalizedQ), fn($t) => strlen($t) > 0));
}

foreach ($all as $p) {
    if (!empty($category) && strtolower($category) !== 'all') {
        $pCat = strtolower($p['category'] ?? ($p['category_name'] ?? ''));
        $targetCat = strtolower($category);
        $targetCat = str_replace(['sarees', 'lehengas', 'gowns', 'kurtis'], ['saree', 'lehenga', 'gown', 'kurti'], $targetCat);
        if ($pCat !== $targetCat && strpos($pCat, $targetCat) === false && strpos($targetCat, $pCat) === false) {
            continue;
        }
    }

    if (!empty($searchTokens)) {
        $pTitle = strtolower($p['title'] ?? ($p['name'] ?? ''));
        $pSku = strtolower($p['sku'] ?? '');
        $pCat = strtolower($p['category'] ?? ($p['category_name'] ?? ''));
        $pSub = strtolower($p['sub_category'] ?? ($p['subcategory'] ?? ''));
        $pFabric = strtolower($p['fabric'] ?? '');
        $pColor = strtolower($p['color'] ?? '');
        $pDesc = strtolower($p['description'] ?? '');

        // Build comprehensive search corpus including synonyms like banarasi <-> varanasi, silk, zari, katan, kadwa
        $corpus = "{$pTitle} {$pSku} {$pCat} {$pSub} {$pFabric} {$pColor} {$pDesc}";
        if (strpos($corpus, 'varanasi') !== false || strpos($corpus, 'kadwa') !== false || strpos($corpus, 'katan') !== false) {
            $corpus .= ' banarasi banaras';
        }
        if (strpos($corpus, 'kanjivaram') !== false || strpos($corpus, 'brocade') !== false) {
            $corpus .= ' kanchipuram zari silk';
        }
        if (strpos($corpus, 'paithani') !== false) {
            $corpus .= ' yeola silk maharashtra';
        }

        // Token match: check how many tokens match
        $matchedCount = 0;
        foreach ($searchTokens as $token) {
            $tokenBase = (strlen($token) > 3 && substr($token, -1) === 's') ? substr($token, 0, -1) : $token;
            if (strpos($corpus, $token) !== false || strpos($corpus, $tokenBase) !== false) {
                $matchedCount++;
            }
        }

        $minRequired = count($searchTokens) === 1 ? 1 : max(1, (int)ceil(count($searchTokens) * 0.5));
        if ($matchedCount < $minRequired) {
            continue;
        }
    }

    $pName = (string)($p['title'] ?? ($p['name'] ?? ''));
    $pPrice = (float)($p['effective_price'] ?? ($p['price'] ?? 0));
    $pOldPrice = (float)($p['base_price'] ?? 0);
    $pDiscPct = ($pOldPrice > $pPrice && $pOldPrice > 0) ? (int)round((($pOldPrice - $pPrice) / $pOldPrice) * 100) : 0;
    $pImg = !empty($p['image']) ? $p['image'] : ProductCatalog::NO_IMAGE;

    $isTradeUser = in_array($userRole, ['admin', 'wholesale'], true);
    $wsPrice = ($isTradeUser && isset($p['wholesale_price'])) ? (float)$p['wholesale_price'] : null;

    $matchedProducts[] = [
        'id' => (int)$p['id'],
        'sku' => (string)($p['sku'] ?? ''),
        'title' => $pName,
        'name' => $pName,
        'category' => (string)($p['category'] ?? ($p['category_name'] ?? '')),
        'sub_category' => (string)($p['sub_category'] ?? ($p['subcategory'] ?? '')),
        'fabric' => (string)($p['fabric'] ?? ''),
        'color' => (string)($p['color'] ?? ''),
        'price' => $pPrice,
        'old_price' => $pOldPrice,
        'discount_pct' => $pDiscPct,
        'wholesale_price' => $wsPrice,
        'image' => $pImg,
        'has_photo' => !empty($p['has_photo']),
        'badge' => (string)($p['badge'] ?? ''),
        'rating' => (float)($p['rating'] ?? 0),
        'in_stock' => (bool)($p['in_stock'] ?? false),
        'stock_qty' => (int)($p['stock_qty'] ?? 0),
        'url' => '/product.php?id=' . (int)$p['id']
    ];
}

$results['total'] = count($matchedProducts);
$results['products'] = array_slice($matchedProducts, 0, $limit);
$results['has_more'] = count($matchedProducts) > count($results['products']);

// 3. Generate predictive & trending query suggestions from real catalog
$featuredProducts = array_values(array_filter($all, static function(array $product): bool {
    return !empty($product['is_featured']);
}));
$trendingTags = array_values(array_unique(array_filter(array_map(static function(array $product): string {
    return trim((string)($product['title'] ?? ($product['name'] ?? '')));
}, array_slice($featuredProducts, 0, 10)))));

$suggestions = [];
if (!empty($q)) {
    foreach ($results['categories'] as $c) {
        $suggestions[] = $c['name'];
    }
    foreach ($matchedProducts as $p) {
        $suggestions[] = $p['title'];
        if (!empty($p['fabric']) && !in_array($p['fabric'] . ' Sarees', $suggestions)) {
            $suggestions[] = $p['fabric'] . ' Sarees';
        }
    }
    $results['suggestions'] = array_values(array_unique(array_slice($suggestions, 0, 8)));
} else {
    $results['suggestions'] = $trendingTags;
}
$results['trending'] = $trendingTags;

echo json_encode([
    'success' => true,
    'data' => $results,
    'results' => $results
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
exit;
