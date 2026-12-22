<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/src/ContentManager.php';
require_once __DIR__ . '/src/BannerRenderer.php';
require_once __DIR__ . '/src/ProductCatalog.php';
require_once __DIR__ . '/src/Auth.php';
require_once __DIR__ . '/src/Database.php';

use DTBrand\Auth;
use DTBrand\ContentManager;
use DTBrand\Database;
use DTBrand\ProductCatalog;

$slug = strtolower(trim((string)($_GET['slug'] ?? '')));
if ($slug === '' || strlen($slug) > 150 || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) {
    http_response_code(404);
    exit('Collection not found.');
}
$requestPath = (string)(parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH) ?: '');
if ($requestPath === '/collection.php') {
    header('Location: /collection/' . rawurlencode($slug), true, 301);
    exit;
}
$collection = ContentManager::getCuratedCollectionBySlug($slug);
if (!$collection || (int)($collection['is_active'] ?? 1) !== 1) {
    http_response_code(404);
    exit('Collection not found.');
}
$role = 'guest';
$user = Auth::getVerifiedCurrentUser();
$csrfToken = Auth::generateCsrfToken();
if (Auth::isAdminLoggedIn()) $role = 'admin';
elseif ($user) $role = strtolower(trim((string)($user['type'] ?? ($user['role'] ?? 'customer'))));
$visible = [];
foreach (ProductCatalog::getForRole($role) as $product) $visible[(int)($product['id'] ?? 0)] = $product;
$rawIds = $collection['product_ids_json'] ?? $collection['product_ids'] ?? '[]';
$ids = is_array($rawIds) ? $rawIds : json_decode((string)$rawIds, true);
if (!is_array($ids)) $ids = [];
$products = [];
foreach ($ids as $id) if (isset($visible[(int)$id])) $products[] = $visible[(int)$id];
$route = '/collection/' . rawurlencode($slug);
$seo = [];
$db = Database::getConnection();
if ($db !== null && !Database::isMockMode()) {
    try {
        $stmt = $db->prepare('SELECT meta_title, meta_description, og_title, og_description, og_image, canonical_url FROM seo_metadata WHERE page_route = ? LIMIT 1');
        $stmt->execute([$route]);
        $seo = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        if (!$seo) {
            $stmt->execute(['/collection.php?slug=' . rawurlencode($slug)]);
            $seo = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        }
    } catch (Throwable $e) { $seo = []; }
}
$title = trim((string)($seo['meta_title'] ?? '')) ?: (($collection['title'] ?? 'Collection') . " | DT Brand's & Jai Hanuman Tex");
$description = trim((string)($seo['meta_description'] ?? '')) ?: (trim((string)($collection['tagline'] ?? '')) ?: "Explore this curated collection from DT Brand's & Jai Hanuman Tex.");
$ogTitle = trim((string)($seo['og_title'] ?? '')) ?: $title;
$ogDescription = trim((string)($seo['og_description'] ?? '')) ?: $description;
$canonicalUrl = trim((string)($seo['canonical_url'] ?? ''));
if (!filter_var($canonicalUrl, FILTER_VALIDATE_URL) || !preg_match('#^https://#i', $canonicalUrl) || preg_match('/[\r\n\x00]/', $canonicalUrl)) {
    $canonicalUrl = 'https://jaihanumantex.in' . $route;
}
$ogImage = trim((string)($seo['og_image'] ?? ''));
if (str_starts_with($ogImage, '/assets/images/') && !preg_match('#(?:^|/)\.\.(?:/|$)#', $ogImage)) {
    $ogImage = 'https://jaihanumantex.in' . $ogImage;
} elseif (!preg_match('#^https://#i', $ogImage) || !filter_var($ogImage, FILTER_VALIDATE_URL)) {
    $ogImage = 'https://jaihanumantex.in/assets/images/logo.png';
}
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $escape($title) ?></title><meta name="description" content="<?= $escape($description) ?>">
<meta name="csrf-token" content="<?= $escape($csrfToken) ?>">
<link rel="canonical" href="<?= $escape($canonicalUrl) ?>">
<meta property="og:type" content="website"><meta property="og:title" content="<?= $escape($ogTitle) ?>"><meta property="og:description" content="<?= $escape($ogDescription) ?>"><meta property="og:url" content="<?= $escape($canonicalUrl) ?>"><meta property="og:image" content="<?= $escape($ogImage) ?>">
<link rel="stylesheet" href="/assets/css/shop.css">
<style>.collection-page{max-width:1240px;margin:36px auto;padding:0 20px}.collection-intro{margin-bottom:24px}.collection-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:18px}.collection-product{border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;background:#fff}.collection-product img{width:100%;aspect-ratio:4/5;object-fit:cover}.collection-product h2,.collection-product p{margin:10px 12px;color:#1f2937}.collection-product a{color:inherit;text-decoration:none}@media(max-width:520px){.collection-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:10px}}</style>
</head><body>
<?php include_once __DIR__ . '/includes/shophader.php'; ?>
<main class="collection-page"><header class="collection-intro"><h1><?= $escape($collection['title'] ?? 'Collection') ?></h1><p><?= $escape($collection['tagline'] ?? '') ?></p></header>
<?= \DTBrand\BannerRenderer::render('collection_spotlight') ?>
<?php if (!$products): ?><p>No products are currently available in this collection.</p><?php else: ?><div class="collection-grid" role="list">
<?php foreach ($products as $product): $pid=(int)$product['id']; $name=(string)($product['name'] ?? 'Product'); $image=!empty($product['has_photo']) ? (string)$product['image'] : ProductCatalog::NO_IMAGE; $price=ProductCatalog::getPriceDisplay($product,$role); ?>
<article class="collection-product" role="listitem"><a href="/product.php?id=<?= $pid ?>"><img src="<?= $escape($image) ?>" alt="<?= $escape($name) ?>" loading="lazy"><h2><?= $escape($name) ?></h2></a><p><?= !empty($price['is_purchasable']) && (float)($price['effective_price'] ?? 0) > 0 ? '₹' . number_format((float)$price['effective_price']) : $escape($price['price_label'] ?? 'Contact for pricing') ?></p></article>
<?php endforeach; ?></div><?php endif; ?></main>
<div class="toast-container" id="toastContainer" aria-live="assertive" aria-atomic="true"></div>
<?php include_once __DIR__ . '/Shared/cart.php'; ?>
<?php include_once __DIR__ . '/Shared/wishlist.php'; ?>
<?php include_once __DIR__ . '/Shared/checkout.php'; ?>
<?php include_once __DIR__ . '/includes/footer.php'; ?>
</body></html>
