<?php
/**
 * sitemap.php — Dynamic Enterprise XML Sitemap Generator
 * DT Brand's & Jai Hanuman Tex — Production SEO Engine
 *
 * Fully compliant with Google & Bing XML Sitemap 0.9 schema.
 * Uses the primary canonical domain and includes public products and collections.
 * Includes active public products, collections, and core storefront landing pages.
 * Section 64 Compliant: Zero role-specific confidential pricing leakage in structured feeds.
 */

// ── 1. Bootstrap Environment & Headers ──
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/src/Database.php';
require_once __DIR__ . '/src/ProductCatalog.php';
require_once __DIR__ . '/src/ContentManager.php';

use DTBrand\ProductCatalog;
use DTBrand\ContentManager;
use DTBrand\Database;

// Set XML headers with 1-hour client/CDN cache
header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');

// ── 2. Canonical Base URL ──
// Keep the sitemap on the primary host used by storefront canonical tags;
// request Host and forwarded-proto headers are not trusted SEO inputs.
$baseUrl = 'https://jaihanumantex.in';

// ── 3. Static Core Storefront Routes ──
$today = date('Y-m-d');
$staticPages = [
    ['loc' => '/',           'priority' => '1.0', 'changefreq' => 'daily',   'lastmod' => $today],
    ['loc' => '/shop.php',   'priority' => '0.9', 'changefreq' => 'daily',   'lastmod' => $today],
    ['loc' => '/about-us',   'priority' => '0.6', 'changefreq' => 'monthly', 'lastmod' => $today],
    ['loc' => '/contact',    'priority' => '0.6', 'changefreq' => 'monthly', 'lastmod' => $today],
    ['loc' => '/shipping',   'priority' => '0.5', 'changefreq' => 'monthly', 'lastmod' => $today],
    ['loc' => '/privacy',    'priority' => '0.5', 'changefreq' => 'monthly', 'lastmod' => $today],
    ['loc' => '/terms',      'priority' => '0.5', 'changefreq' => 'monthly', 'lastmod' => $today],
];

// ── 4. Retrieve Public Active Products ──
$products = [];
try {
    $rawProducts = ProductCatalog::filter(['role' => 'guest']);
    foreach ($rawProducts as $p) {
        // Exclude full_set products from public guest index (Section 5, 7, 64)
        if (($p['selling_type'] ?? 'single_piece') === 'full_set') {
            continue;
        }
        $pId = (int)($p['id'] ?? 0);
        if ($pId <= 0) {
            continue;
        }

        // Format ISO 8601 date
        $modDate = $today;
        if (!empty($p['updated_at'])) {
            $ts = strtotime($p['updated_at']);
            if ($ts !== false) {
                $modDate = date('Y-m-d', $ts);
            }
        } elseif (!empty($p['created_at'])) {
            $ts = strtotime($p['created_at']);
            if ($ts !== false) {
                $modDate = date('Y-m-d', $ts);
            }
        }

        $products[] = [
            'loc' => '/product/' . (preg_match('/^[A-Za-z0-9_-]{1,150}$/', (string)($p['slug'] ?? '')) ? (string)$p['slug'] : $pId),
            'priority' => '0.8',
            'changefreq' => 'weekly',
            'lastmod' => $modDate
        ];
    }
} catch (\Throwable $e) {
    // Graceful fallback if database read encounters an issue
    error_log('[SITEMAP] Product fetch error: ' . $e->getMessage());
}

// ── 5. Retrieve active curated collections ──
$collections = [];
if (Database::getConnection() !== null && !Database::isMockMode()) {
    try {
        foreach (ContentManager::getCuratedCollections(true) as $collection) {
            $slug = trim((string)($collection['slug'] ?? ''));
            if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug)) continue;
            $collectionModDate = $today;
            if (!empty($collection['updated_at'])) {
                $collectionModTime = strtotime((string)$collection['updated_at']);
                if ($collectionModTime !== false) $collectionModDate = date('Y-m-d', $collectionModTime);
            }
            $collections[] = [
                'loc' => '/collection/' . rawurlencode($slug),
                'priority' => '0.7',
                'changefreq' => 'weekly',
                'lastmod' => $collectionModDate,
            ];
        }
    } catch (\Throwable $e) {
        error_log('[SITEMAP] Collection fetch error: ' . $e->getMessage());
    }
}

// ── 5b. Retrieve only publicly published CMS pages ──
$cmsPages = [];
if (Database::getConnection() !== null && !Database::isMockMode()) {
    try {
        $cmsStmt = Database::getConnection()->query("SELECT slug, updated_at FROM cms_pages WHERE status = 'published'");
        foreach (($cmsStmt ? $cmsStmt->fetchAll(PDO::FETCH_ASSOC) : []) as $cmsPage) {
            $slug = trim((string)($cmsPage['slug'] ?? ''));
            if (strlen($slug) > 100 || !preg_match('~^/?[A-Za-z0-9][A-Za-z0-9/_-]*$~D', $slug)
                || str_contains($slug, '..') || str_contains($slug, '//')
                || strtolower(trim($slug, '/')) === 'about-us') continue;
            $cmsModDate = $today;
            if (!empty($cmsPage['updated_at'])) {
                $cmsModTime = strtotime((string)$cmsPage['updated_at']);
                if ($cmsModTime !== false) $cmsModDate = date('Y-m-d', $cmsModTime);
            }
            $cmsPages[] = [
                'loc' => '/cms-page.php?' . http_build_query(['slug' => $slug], '', '&', PHP_QUERY_RFC3986),
                'priority' => '0.5',
                'changefreq' => 'monthly',
                'lastmod' => $cmsModDate,
            ];
        }
    } catch (Throwable $e) {
        error_log('[SITEMAP] CMS page fetch error: ' . $e->getMessage());
    }
}

// ── 6. Generate XML Output ──
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php foreach ($staticPages as $page): ?>
    <url>
        <loc><?= htmlspecialchars($baseUrl . $page['loc'], ENT_XML1, 'UTF-8') ?></loc>
        <lastmod><?= htmlspecialchars($page['lastmod'], ENT_XML1, 'UTF-8') ?></lastmod>
        <changefreq><?= htmlspecialchars($page['changefreq'], ENT_XML1, 'UTF-8') ?></changefreq>
        <priority><?= htmlspecialchars($page['priority'], ENT_XML1, 'UTF-8') ?></priority>
    </url>
<?php endforeach; ?>
<?php foreach ($products as $prod): ?>
    <url>
        <loc><?= htmlspecialchars($baseUrl . $prod['loc'], ENT_XML1, 'UTF-8') ?></loc>
        <lastmod><?= htmlspecialchars($prod['lastmod'], ENT_XML1, 'UTF-8') ?></lastmod>
        <changefreq><?= htmlspecialchars($prod['changefreq'], ENT_XML1, 'UTF-8') ?></changefreq>
        <priority><?= htmlspecialchars($prod['priority'], ENT_XML1, 'UTF-8') ?></priority>
    </url>
<?php endforeach; ?>
<?php foreach ($collections as $collection): ?>
    <url>
        <loc><?= htmlspecialchars($baseUrl . $collection['loc'], ENT_XML1, 'UTF-8') ?></loc>
        <lastmod><?= htmlspecialchars($collection['lastmod'], ENT_XML1, 'UTF-8') ?></lastmod>
        <changefreq><?= htmlspecialchars($collection['changefreq'], ENT_XML1, 'UTF-8') ?></changefreq>
        <priority><?= htmlspecialchars($collection['priority'], ENT_XML1, 'UTF-8') ?></priority>
    </url>
<?php endforeach; ?>
<?php foreach ($cmsPages as $cmsPage): ?>
    <url>
        <loc><?= htmlspecialchars($baseUrl . $cmsPage['loc'], ENT_XML1, 'UTF-8') ?></loc>
        <lastmod><?= htmlspecialchars($cmsPage['lastmod'], ENT_XML1, 'UTF-8') ?></lastmod>
        <changefreq><?= htmlspecialchars($cmsPage['changefreq'], ENT_XML1, 'UTF-8') ?></changefreq>
        <priority><?= htmlspecialchars($cmsPage['priority'], ENT_XML1, 'UTF-8') ?></priority>
    </url>
<?php endforeach; ?>
</urlset>
