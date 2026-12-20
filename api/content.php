<?php
/**
 * api/content.php — Storefront Dynamic Content & Marketing Hydration API
 * DT Brand's & Jai Hanuman Tex
 * 
 * Central public REST endpoint powering dynamic storefront rendering:
 * - Homepage layout & sections
 * - Hero sliders & promotional banners
 * - Announcements marquee
 * - Curated collections & pinned product lists
 * - SEO metadata & OpenGraph tags
 * - Reseller / WhatsApp share templates with placeholder resolution
 * - Social channels & official WhatsApp concierge
 */

declare(strict_types=1);

require_once __DIR__ . '/cors.php';
cors_preflight();
cors_headers();

if (!headers_sent()) {
    header('Content-Type: application/json; charset=UTF-8');
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ContentManager.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\ContentManager;
use DTBrand\Database;
use DTBrand\ProductCatalog;

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$rawInput = $method === 'GET' ? '' : (string)file_get_contents('php://input');
$jsonBody = $rawInput !== '' ? (json_decode($rawInput, true) ?: []) : [];
$postData = array_merge($_POST, is_array($jsonBody) ? $jsonBody : []);
$rawAction = $postData['action'] ?? ($_GET['action'] ?? 'homepage');
if (!is_string($rawAction)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Action must be plain text.']);
    exit;
}
$action = trim($rawAction);
if ($method === 'GET') {
    $contentQueryLimits = [
        'placement' => 40, 'slug' => 120, 'type' => 40, 'route' => 200, 'key' => 80,
        'product_title' => 150, 'mrp' => 32, 'reseller_price' => 32, 'reseller_margin' => 32,
        'shop_url' => 500, 'order_link' => 500, 'phone' => 40,
    ];
    foreach ($contentQueryLimits as $field => $maxLength) {
        if (!array_key_exists($field, $_GET)) continue;
        $value = $_GET[$field];
        if (!is_string($value) || strlen($value) > $maxLength) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $field, 'message' => 'Content filter must be bounded plain text.']);
            exit;
        }
    }
}

if ($method === 'POST' || $method === 'PUT' || $method === 'DELETE') {
    $requestedBannerStatus = is_string($postData['status'] ?? null) ? strtolower(trim($postData['status'])) : '';
    $requestedCmsStatus = is_string($postData['status'] ?? null) ? strtolower(trim($postData['status'])) : '';
    $permissionIntent = match ($action) {
        'delete_banner' => 'delete marketing banners',
        'reorder_banners' => 'edit marketing banners',
        'reorder_sections' => 'edit homepage layout',
        'publish_all_cms', 'toggle_banner', 'toggle_section' => 'publish storefront content',
        'save_banner' => !empty($postData['id']) ? 'edit marketing banners' : 'create marketing banners',
        'save_cms_page' => !empty($postData['id']) ? 'edit CMS pages' : 'create CMS pages',
        default => 'edit storefront content and merchandising',
    };
    dt_api_require_admin($permissionIntent);
    if (($action === 'save_banner' && ($requestedBannerStatus === '' ? !array_key_exists('status', $postData) : $requestedBannerStatus === 'active'))
        || ($action === 'save_cms_page' && $requestedCmsStatus === 'published')) {
        // Creating or editing live content is a content permission plus a
        // separate publish grant; draft/inactive edits remain editable only.
        dt_api_require_admin('publish storefront content');
    }
    dt_api_require_csrf();
    $pdo = Database::getConnection();
    if ($pdo === null || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Database unavailable — content changes require live MariaDB.']);
        exit;
    }

    try {
        switch ($action) {
            case 'save_banner':
                foreach (['title', 'subtitle', 'cta_text', 'cta_link', 'link', 'placement', 'slot', 'image', 'desk_img', 'image_mobile', 'mobile_img', 'status'] as $bannerField) {
                    if (array_key_exists($bannerField, $postData) && !is_string($postData[$bannerField])) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Banner fields must be plain text.']);
                        exit;
                    }
                }
                $rawPriority = $postData['display_order'] ?? ($postData['priority'] ?? 1);
                if (!(is_int($rawPriority) && $rawPriority >= 1 && $rawPriority <= 99)
                    && !(is_string($rawPriority) && preg_match('/^[1-9][0-9]?$/D', $rawPriority))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Banner priority must be a whole number from 1 to 99.']);
                    exit;
                }
                $rawBannerId = $postData['id'] ?? 0;
                if (!(is_int($rawBannerId) && $rawBannerId >= 0 && $rawBannerId <= 9999999999)
                    && !(is_string($rawBannerId) && preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $rawBannerId))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Banner ID must be a non-negative integer.']);
                    exit;
                }
                $bid = (int)$rawBannerId;
                $title = trim((string)($postData['title'] ?? ''));
                if ($title === '') {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Banner title is required.']);
                    exit;
                }
                $subtitle = trim((string)($postData['subtitle'] ?? ''));
                $ctaText = trim((string)($postData['cta_text'] ?? ($postData['cta'] ?? 'Explore')));
                $ctaLink = trim((string)($postData['cta_link'] ?? ($postData['link'] ?? '/shop')));
                $placement = trim((string)($postData['placement'] ?? ($postData['slot'] ?? 'hero')));
                $deskImg = trim((string)($postData['image'] ?? ($postData['desk_img'] ?? '/assets/images/product1.png')));
                $mobImg = trim((string)($postData['image_mobile'] ?? ($postData['mobile_img'] ?? '')));
                if ($mobImg === '') $mobImg = $deskImg;
                $placementKey = trim((string)preg_replace('/[^a-z0-9]+/i', '_', strtolower($placement)), '_');
                $placementAliases = [
                    'hero' => 'hero_slider', 'homepage_main_top_hero_slider' => 'hero_slider',
                    'promo_strip' => 'promo_banner', 'cart_checkout_top_offer_strip' => 'checkout_offer',
                    'category_page_header_banner' => 'category_header', 'collection_spotlight_banner' => 'collection_spotlight',
                    'whatsapp_catalog_promo_card' => 'whatsapp_catalog', 'bottom_footer_promotional_ribbon' => 'footer_ribbon',
                ];
                $placement = $placementAliases[$placementKey] ?? $placementKey;
                $priority = (int)$rawPriority;
                $rawStatus = strtolower(trim((string)($postData['status'] ?? 'active')));
                if (!in_array($rawStatus, ['active', 'inactive'], true)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Banner status must be active or inactive.']);
                    exit;
                }
                $status = $rawStatus;

                $validPlacements = ['hero_slider', 'category_header', 'collection_spotlight', 'checkout_offer', 'whatsapp_catalog', 'footer_ribbon'];
                $safeBannerUrl = static function(string $url, bool $image = false): bool {
                    if ($url === '' || preg_match('/[\r\n\x00]/', $url) || str_contains($url, '\\')) return false;
                    if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
                        $path = (string)(parse_url($url, PHP_URL_PATH) ?: '');
                        return $path !== '' && (!$image || strpos($path, '/assets/images/') === 0)
                            && !preg_match('#(?:^|/)\.\.(?:/|$)#', $path);
                    }
                    return (bool)preg_match('#^https://#i', $url) && filter_var($url, FILTER_VALIDATE_URL) !== false;
                };
                $bannerLength = static fn(string $value): int => function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
                if ($title === '' || $bannerLength($title) > 150 || $bannerLength($subtitle) > 255 || $bannerLength($ctaText) > 50
                    || strlen($deskImg) > 255 || strlen($mobImg) > 255
                    || !in_array($placement, $validPlacements, true) || !$safeBannerUrl($ctaLink)
                    || !$safeBannerUrl($deskImg, true) || !$safeBannerUrl($mobImg, true)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Check banner text lengths, destination URL, image URLs, and placement.']);
                    exit;
                }

                if ($bid > 0) {
                    $bannerExists = $pdo->prepare('SELECT id FROM banners WHERE id = ? LIMIT 1');
                    $bannerExists->execute([$bid]);
                    if (!$bannerExists->fetchColumn()) {
                        http_response_code(404);
                        echo json_encode(['success' => false, 'message' => 'Banner not found. Reload the banner list and try again.']);
                        exit;
                    }
                    $st = $pdo->prepare("UPDATE banners SET title=?, subtitle=?, cta_text=?, cta_link=?, cta_url=?, placement=?, image=?, image_url=?, image_mobile=?, display_order=?, status=?, updated_at=NOW() WHERE id=?");
                    $st->execute([$title, $subtitle, $ctaText, $ctaLink, $ctaLink, $placement, $deskImg, $deskImg, $mobImg, $priority, $status, $bid]);
                } else {
                    $st = $pdo->prepare("INSERT INTO banners (banner_type, placement, title, subtitle, cta_text, cta_link, cta_url, image, image_url, image_mobile, status, display_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())");
                    $st->execute([$placement, $placement, $title, $subtitle, $ctaText, $ctaLink, $ctaLink, $deskImg, $deskImg, $mobImg, $status, $priority]);
                    $bid = (int)$pdo->lastInsertId();
                }
                echo json_encode(['success' => true, 'id' => $bid, 'message' => 'Banner saved live to MariaDB.']);
                exit;

            case 'toggle_banner':
                $rawBannerId = $postData['id'] ?? 0;
                $bannerId = is_int($rawBannerId)
                    ? $rawBannerId
                    : (is_string($rawBannerId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawBannerId)
                        ? filter_var($rawBannerId, FILTER_VALIDATE_INT)
                        : false);
                if ($bannerId === false || $bannerId <= 0 || $bannerId > 2147483647) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Valid banner ID required.']);
                    exit;
                }
                $bid = $bannerId;
                $pdo->beginTransaction();
                try {
                    $lockSuffix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                    $cur = $pdo->prepare('SELECT status FROM banners WHERE id = ? LIMIT 1' . $lockSuffix);
                    $cur->execute([$bid]);
                    $row = $cur->fetch(PDO::FETCH_ASSOC);
                    if (!$row) {
                        $pdo->rollBack();
                        http_response_code(404);
                        echo json_encode(['success' => false, 'message' => 'Banner not found.']);
                        exit;
                    }
                    $next = $row['status'] === 'active' ? 'inactive' : 'active';
                    $updateBanner = $pdo->prepare('UPDATE banners SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                    if (!$updateBanner->execute([$next, $bid]) || $updateBanner->rowCount() !== 1) {
                        throw new \RuntimeException('Banner status update failed.');
                    }
                    $pdo->commit();
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $error;
                }
                echo json_encode(['success' => true, 'id' => $bid, 'status' => $next, 'message' => 'Banner status set to ' . $next . '.']);
                exit;

            case 'delete_banner':
                $rawBannerId = $postData['id'] ?? 0;
                $bannerId = is_int($rawBannerId)
                    ? $rawBannerId
                    : (is_string($rawBannerId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawBannerId)
                        ? filter_var($rawBannerId, FILTER_VALIDATE_INT)
                        : false);
                if ($bannerId === false || $bannerId <= 0 || $bannerId > 2147483647) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Valid banner ID required.']);
                    exit;
                }
                $bid = $bannerId;
                $pdo->beginTransaction();
                try {
                    $lockSuffix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                    $bannerExists = $pdo->prepare('SELECT id FROM banners WHERE id = ? LIMIT 1' . $lockSuffix);
                    $bannerExists->execute([$bid]);
                    if ($bannerExists->fetchColumn() === false) {
                        $pdo->rollBack();
                        http_response_code(404);
                        echo json_encode(['success' => false, 'message' => 'Banner not found. It may already have been removed.']);
                        exit;
                    }
                    $deleteBanner = $pdo->prepare('DELETE FROM banners WHERE id = ?');
                    if (!$deleteBanner->execute([$bid]) || $deleteBanner->rowCount() !== 1) {
                        throw new \RuntimeException('Banner deletion failed.');
                    }
                    $pdo->commit();
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $error;
                }
                echo json_encode(['success' => true, 'id' => $bid, 'message' => 'Banner deleted from database.']);
                exit;

            case 'reorder_banners':
                $orderIds = $postData['order'] ?? [];
                if (is_string($orderIds)) {
                    $decodedOrder = json_decode($orderIds, true);
                    $orderIds = json_last_error() === JSON_ERROR_NONE ? $decodedOrder : null;
                }
                if (!is_array($orderIds) || !array_is_list($orderIds) || count($orderIds) > 500) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Banner order must be a list of at most 500 IDs.']);
                    exit;
                }
                $normalizedOrder = [];
                $seenBannerIds = [];
                foreach ($orderIds as $idValue) {
                    if (!(is_int($idValue) && $idValue > 0 && $idValue <= 9999999999)
                        && !(is_string($idValue) && preg_match('/^[1-9][0-9]{0,9}$/D', $idValue))) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Every banner order value must be a positive integer ID.']);
                        exit;
                    }
                    $bannerId = (int)$idValue;
                    if (isset($seenBannerIds[$bannerId])) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Banner order cannot contain duplicate IDs.']);
                        exit;
                    }
                    $seenBannerIds[$bannerId] = true;
                    $normalizedOrder[] = $bannerId;
                }
                $existingBannerIds = array_map('intval', $pdo->query('SELECT id FROM banners ORDER BY id ASC')->fetchAll(PDO::FETCH_COLUMN));
                $submittedSet = $normalizedOrder;
                sort($submittedSet);
                if ($submittedSet !== $existingBannerIds) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Reload the banner list before saving; the order must include every saved banner exactly once.']);
                    exit;
                }
                $pdo->beginTransaction();
                try {
                    $updateOrder = $pdo->prepare('UPDATE banners SET display_order = ?, updated_at = NOW() WHERE id = ?');
                    foreach ($normalizedOrder as $idx => $bannerId) {
                        $updateOrder->execute([$idx + 1, $bannerId]);
                    }
                    $pdo->commit();
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $error;
                }
                echo json_encode(['success' => true, 'count' => count($normalizedOrder), 'message' => 'Banner sequence updated in database.']);
                exit;

            case 'toggle_section':
                $rawSectionId = $postData['id'] ?? 0;
                $sectionId = is_int($rawSectionId)
                    ? $rawSectionId
                    : (is_string($rawSectionId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawSectionId)
                        ? filter_var($rawSectionId, FILTER_VALIDATE_INT)
                        : false);
                if ($sectionId === false || $sectionId <= 0 || $sectionId > 2147483647) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Valid section ID required.']);
                    exit;
                }
                $sid = $sectionId;
                $rawIsActive = $postData['is_active'] ?? null;
                if (!in_array($rawIsActive, [true, false, 0, 1, '0', '1'], true)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Section visibility must be an explicit boolean value.']);
                    exit;
                }
                $isActive = in_array($rawIsActive, [true, 1, '1'], true) ? 1 : 0;
                $pdo->beginTransaction();
                try {
                    $lockSuffix = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                    $sectionExists = $pdo->prepare('SELECT id, section_key, section_type FROM homepage_sections WHERE id = ? LIMIT 1' . $lockSuffix);
                    $sectionExists->execute([$sid]);
                    $sectionRow = $sectionExists->fetch(PDO::FETCH_ASSOC);
                    if (!$sectionRow) {
                        $pdo->rollBack();
                        http_response_code(404);
                        echo json_encode(['success' => false, 'message' => 'Homepage section not found. Reload the layout and try again.']);
                        exit;
                    }
                    if (!\DTBrand\HomepageSectionLayout::supports((string)($sectionRow['section_key'] ?? ''), (string)($sectionRow['section_type'] ?? ''))) {
                        $pdo->rollBack();
                        http_response_code(422);
                        echo json_encode(['success' => false, 'message' => 'This section has no connected storefront template and cannot be toggled here.']);
                        exit;
                    }
                    $updateSection = $pdo->prepare('UPDATE homepage_sections SET is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                    if (!$updateSection->execute([$isActive, $sid])) {
                        throw new \RuntimeException('Homepage section update failed.');
                    }
                    $pdo->commit();
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $error;
                }
                echo json_encode(['success' => true, 'id' => $sid, 'is_active' => $isActive, 'message' => 'Homepage section updated live.']);
                exit;

            case 'reorder_sections':
                $sections = $postData['sections'] ?? null;
                if (is_string($sections)) {
                    $sections = json_decode($sections, true);
                }
                if (!is_array($sections) || !array_is_list($sections) || count($sections) > 500) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Homepage sections must be a list of no more than 500 saved rows.']);
                    exit;
                }

                $normalizedSections = [];
                $seenSectionIds = [];
                foreach ($sections as $index => $section) {
                    if (!is_array($section) || !array_key_exists('id', $section) || !array_key_exists('display_order', $section)) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Each homepage row needs a saved ID and position.']);
                        exit;
                    }
                    $rawSectionId = $section['id'];
                    $sectionIdValid = (is_int($rawSectionId) && $rawSectionId > 0)
                        || (is_string($rawSectionId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawSectionId));
                    $sectionId = $sectionIdValid ? (int)$rawSectionId : 0;
                    $rawOrder = $section['display_order'];
                    $orderValid = (is_int($rawOrder) && $rawOrder > 0)
                        || (is_string($rawOrder) && preg_match('/^[1-9][0-9]{0,2}$/D', $rawOrder));
                    $displayOrder = $orderValid ? (int)$rawOrder : 0;
                    $rawActive = $section['is_active'] ?? null;
                    $activeValid = is_bool($rawActive) || in_array($rawActive, [0, 1, '0', '1'], true);
                    if (!$sectionIdValid || $sectionId > 2147483647 || !$orderValid || $displayOrder !== $index + 1
                        || !$activeValid || isset($seenSectionIds[$sectionId])) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Homepage rows need unique saved IDs, sequential positions, and explicit visibility values.']);
                        exit;
                    }
                    $seenSectionIds[$sectionId] = true;
                    $normalizedSections[] = [
                        'id' => $sectionId,
                        'display_order' => $displayOrder,
                        'is_active' => in_array($rawActive, [true, 1, '1'], true) ? 1 : 0,
                    ];
                }

                $pdo->beginTransaction();
                try {
                    $lockSuffix = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                    $savedStmt = $pdo->query('SELECT id, is_active FROM homepage_sections ORDER BY id ASC' . $lockSuffix);
                    if ($savedStmt === false) {
                        throw new \RuntimeException('Homepage section rows could not be locked.');
                    }
                    $savedRows = $savedStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                    $savedIds = array_map(static fn(array $row): int => (int)$row['id'], $savedRows);
                    $requestedIds = array_column($normalizedSections, 'id');
                    sort($savedIds);
                    sort($requestedIds);
                    if ($savedIds !== $requestedIds) {
                        $pdo->rollBack();
                        http_response_code(409);
                        echo json_encode(['success' => false, 'message' => 'Homepage sections changed since this page was loaded. Reload before saving.']);
                        exit;
                    }
                    $savedActiveById = [];
                    foreach ($savedRows as $savedRow) {
                        $savedActiveById[(int)$savedRow['id']] = (int)$savedRow['is_active'];
                    }
                    foreach ($normalizedSections as $section) {
                        if (($savedActiveById[$section['id']] ?? null) !== $section['is_active']
                            && !\DTBrand\AdminSecurityManager::checkCurrentPermission('marketing', 'publish')) {
                            $pdo->rollBack();
                            dt_api_require_admin('publish storefront content');
                        }
                    }
                    $updateSection = $pdo->prepare('UPDATE homepage_sections SET display_order = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                    foreach ($normalizedSections as $section) {
                        $updateSection->execute([$section['display_order'], $section['is_active'], $section['id']]);
                    }
                    $pdo->commit();
                } catch (\Throwable $error) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $error;
                }
                echo json_encode(['success' => true, 'count' => count($normalizedSections), 'message' => 'Homepage layout saved.']);
                exit;

            case 'save_seo':
                foreach (['page_route', 'slug', 'meta_title', 'meta_description', 'meta_keywords', 'canonical_url', 'og_image'] as $seoField) {
                    if (array_key_exists($seoField, $postData) && !is_string($postData[$seoField])) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'SEO fields must be plain text.']);
                        exit;
                    }
                }
                $route = trim((string)($postData['page_route'] ?? ($postData['slug'] ?? '/')));
                $title = trim((string)($postData['meta_title'] ?? ''));
                $desc = trim((string)($postData['meta_description'] ?? ''));
                $kw = trim((string)($postData['meta_keywords'] ?? ''));
                $canonicalUrl = trim((string)($postData['canonical_url'] ?? ''));
                $ogImage = trim((string)($postData['og_image'] ?? ''));
                if ($route === '') { $route = '/'; }
                $textLength = static fn(string $value): int => function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
                if ($route[0] !== '/' || preg_match('/[\r\n\x00]/', $route) || $textLength($route) > 191) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'SEO route must be a local path of 191 characters or fewer.']);
                    exit;
                }
                if ($textLength($title) > 255 || $textLength($desc) > 5000 || $textLength($kw) > 1000) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'SEO title, description, or keywords exceed the supported length.']);
                    exit;
                }
                $canonicalParts = $canonicalUrl !== '' ? parse_url($canonicalUrl) : [];
                $ogImageParts = $ogImage !== '' ? parse_url($ogImage) : [];
                $validCanonical = $canonicalUrl === '' || (strlen($canonicalUrl) <= 255
                    && is_array($canonicalParts) && strtolower((string)($canonicalParts['scheme'] ?? '')) === 'https'
                    && !empty($canonicalParts['host']) && !isset($canonicalParts['user']) && !isset($canonicalParts['pass'])
                    && filter_var($canonicalUrl, FILTER_VALIDATE_URL) !== false);
                $validOgImage = $ogImage === '' || (strlen($ogImage) <= 255 && !preg_match('/[\x00-\x20\x7F]/', $ogImage) && !str_contains($ogImage, '\\')
                    && is_array($ogImageParts) && (
                        (str_starts_with($ogImage, '/') && !str_starts_with($ogImage, '//')
                            && strpos((string)($ogImageParts['path'] ?? ''), '/assets/images/') === 0
                            && !preg_match('#(?:^|/)\.\.(?:/|$)#', (string)($ogImageParts['path'] ?? '')))
                        || (strtolower((string)($ogImageParts['scheme'] ?? '')) === 'https'
                            && !empty($ogImageParts['host']) && !isset($ogImageParts['user']) && !isset($ogImageParts['pass'])
                            && filter_var($ogImage, FILTER_VALIDATE_URL) !== false)
                    ));
                if (!$validCanonical || !$validOgImage) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Canonical URLs must be valid HTTPS URLs and Open Graph images must be safe image paths or HTTPS URLs (255 characters max).']);
                    exit;
                }
                $ex = $pdo->prepare("SELECT id FROM seo_metadata WHERE page_route = ? LIMIT 1");
                $ex->execute([$route]);
                $rowId = $ex->fetchColumn();
                if ($rowId) {
                    $pdo->prepare("UPDATE seo_metadata SET meta_title=?, meta_description=?, meta_keywords=?, og_title=?, og_description=?, canonical_url=NULLIF(?, ''), og_image=NULLIF(?, ''), updated_at=NOW() WHERE id=?")
                        ->execute([$title, $desc, $kw, $title, $desc, $canonicalUrl, $ogImage, (int)$rowId]);
                } else {
                    $pdo->prepare("INSERT INTO seo_metadata (page_route, meta_title, meta_description, meta_keywords, og_title, og_description, canonical_url, og_image, updated_at) VALUES (?, ?, ?, ?, ?, ?, NULLIF(?, ''), NULLIF(?, ''), NOW())")
                        ->execute([$route, $title, $desc, $kw, $title, $desc, $canonicalUrl, $ogImage]);
                }
                echo json_encode(['success' => true, 'page_route' => $route, 'message' => 'SEO metadata saved to database.']);
                exit;

            case 'save_menu':
                $items = $postData['items'] ?? [];
                if (is_string($items)) { $items = json_decode($items, true) ?: []; }
                if (!is_array($items) || !array_is_list($items) || count($items) > 100) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Menu must contain no more than 100 items.']);
                    exit;
                }
                $normalizedMenu = [];
                foreach (array_values($items) as $menuItem) {
                    if (!is_array($menuItem) || !is_string($menuItem['label'] ?? null) || !is_string($menuItem['url'] ?? null)) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Each menu row needs a text label and URL.']);
                        exit;
                    }
                    $label = trim($menuItem['label']);
                    $url = trim($menuItem['url']);
                    $urlParts = parse_url($url);
                    $isSafeLocalPath = str_starts_with($url, '/') && !str_starts_with($url, '//')
                        && is_array($urlParts) && !preg_match('#(?:^|/)\.\.(?:/|$)#', (string)($urlParts['path'] ?? ''));
                    $isSafeExternalUrl = is_array($urlParts)
                        && in_array(strtolower((string)($urlParts['scheme'] ?? '')), ['http', 'https'], true)
                        && !empty($urlParts['host']) && !isset($urlParts['user']) && !isset($urlParts['pass'])
                        && filter_var($url, FILTER_VALIDATE_URL) !== false;
                    $isSafeAnchor = str_starts_with($url, '#') && !preg_match('/[\x00-\x20\x7F]/', $url) && !str_contains($url, '\\');
                    $childValue = $menuItem['is_child'] ?? false;
                    $validChildValue = is_bool($childValue) || in_array($childValue, [0, 1, '0', '1'], true);
                    if ($label === '' || mb_strlen($label) > 100 || mb_strlen($url) > 500
                        || preg_match('/[\x00-\x1F\x7F]/', $label) || preg_match('/[\x00-\x20\x7F]/', $url) || str_contains($url, '\\')
                        || (!$isSafeLocalPath && !$isSafeExternalUrl && !$isSafeAnchor) || !$validChildValue) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Menu items need a label and a safe site path or HTTP(S) link.']);
                        exit;
                    }
                    $normalizedMenu[] = [
                        'order' => count($normalizedMenu) + 1,
                        'label' => $label,
                        'url' => $url,
                        'is_child' => !empty($menuItem['is_child']),
                    ];
                }
                $jsonVal = json_encode($normalizedMenu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                $pdo->prepare("INSERT INTO settings (`key_name`, `value`) VALUES ('store_navigation_menu', ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)")->execute([$jsonVal]);
                echo json_encode(['success' => true, 'count' => count($normalizedMenu), 'message' => 'Menu settings saved.']);
                exit;

            case 'save_merchandising':
                $categoryKey = (string)($postData['category'] ?? '');
                $rawMerchItems = $postData['items'] ?? null;
                if (!preg_match('/^category_([1-9][0-9]{0,9})$/D', $categoryKey, $categoryMatch)
                    || !is_array($rawMerchItems) || !array_is_list($rawMerchItems) || count($rawMerchItems) > 500) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'A valid category and product list are required.']);
                    exit;
                }
                $categoryId = (int)$categoryMatch[1];
                $category = Database::fetchOne('SELECT id, name FROM categories WHERE id = ? LIMIT 1', [$categoryId]);
                $submittedItems = $rawMerchItems;
                if (!$category || count($submittedItems) > 500) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'The category is unavailable or the product list is too large.']);
                    exit;
                }
                $normalizedItems = [];
                $seenProductIds = [];
                $seenPositions = [];
                foreach ($submittedItems as $submittedItem) {
                    if (!is_array($submittedItem) || array_is_list($submittedItem)) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Every merchandising row must contain a product ID, unique position, and visibility settings.']);
                        exit;
                    }
                    $rawProductId = $submittedItem['product_id'] ?? null;
                    $rawPosition = $submittedItem['position'] ?? null;
                    if ((!is_int($rawProductId) && !(is_string($rawProductId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawProductId)))
                        || (!is_int($rawPosition) && !(is_string($rawPosition) && preg_match('/^[1-9][0-9]{0,2}$/D', $rawPosition)))
                        || !array_key_exists('pinned', $submittedItem) || !is_bool($submittedItem['pinned'])
                        || !array_key_exists('hidden', $submittedItem) || !is_bool($submittedItem['hidden'])) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Merchandising product IDs, positions, and flags are invalid.']);
                        exit;
                    }
                    $productId = (int)$rawProductId;
                    $position = (int)$rawPosition;
                    if ($productId <= 0 || $position < 1 || $position > 500 || isset($seenProductIds[$productId]) || isset($seenPositions[$position])) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'Each product and display position must be unique and between 1 and 500.']);
                        exit;
                    }
                    $seenProductIds[$productId] = true;
                    $seenPositions[$position] = true;
                    $normalizedItems[] = [
                        'product_id' => $productId,
                        'position' => $position,
                        'pinned' => $submittedItem['pinned'],
                        'hidden' => $submittedItem['hidden'],
                    ];
                }
                if ($normalizedItems) {
                    $ids = array_column($normalizedItems, 'product_id');
                    $placeholders = implode(',', array_fill(0, count($ids), '?'));
                    $productStmt = $pdo->prepare("SELECT id FROM products WHERE id IN ($placeholders) AND (category_id = ? OR category_name = ?)");
                    $productStmt->execute([...$ids, $categoryId, (string)$category['name']]);
                    $validIds = array_map('intval', $productStmt->fetchAll(\PDO::FETCH_COLUMN));
                    sort($validIds);
                    $submittedIds = $ids;
                    sort($submittedIds);
                    if ($validIds !== $submittedIds) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'message' => 'One or more products do not belong to this category.']);
                        exit;
                    }
                }
                $catKey = 'category_' . $categoryId;
                $jsonVal = json_encode($normalizedItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                $settingKey = 'merchandising_order_' . strtolower($catKey);
                $pdo->prepare("INSERT INTO settings (`key_name`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)")->execute([$settingKey, $jsonVal]);
                echo json_encode(['success' => true, 'message' => 'Merchandising positions & pins saved to MariaDB.']);
                exit;

            case 'save_cms_page':
                $rawId = $postData['id'] ?? 0;
                $idValid = (is_int($rawId) && $rawId >= 0)
                    || (is_string($rawId) && preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $rawId));
                $cmsId = $idValid ? (int)$rawId : 0;
                $rawSlug = $postData['slug'] ?? null;
                $rawTitle = $postData['title'] ?? null;
                $rawContent = $postData['content'] ?? '';
                $rawStatus = $postData['status'] ?? 'draft';
                if (!$idValid || $cmsId > 2147483647 || !is_string($rawSlug) || !is_string($rawTitle)
                    || !is_string($rawContent) || !is_string($rawStatus)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'CMS fields must use valid text values and an optional saved page ID.']);
                    exit;
                }

                $slug = trim($rawSlug);
                $title = trim($rawTitle);
                $content = $rawContent;
                $status = strtolower(trim($rawStatus));
                $titleLength = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
                if ($slug === '' || strlen($slug) > 100
                    || !preg_match('~^/?[A-Za-z0-9][A-Za-z0-9/_-]*$~D', $slug)
                    || str_contains($slug, '//') || str_contains($slug, '..') || str_ends_with($slug, '/')
                    || preg_match('/[\x00-\x1F\x7F]/', $title)
                    || $title === '' || $titleLength > 255 || strlen($content) > 1048576
                    || !in_array($status, ['draft', 'published', 'archived'], true)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Check the CMS slug, title, content size, and status.']);
                    exit;
                }

                // /about-us is a dedicated storefront route controlled by the
                // About editor. Keep old CMS rows editable for unpublishing, but
                // do not create or republish a competing page at that URL.
                $isReservedAboutSlug = strtolower(trim($slug, '/')) === 'about-us';
                if ($isReservedAboutSlug && ($cmsId === 0 || $status === 'published')) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'The /about-us URL is reserved for the Brand Story page. Manage it in the About editor.']);
                    exit;
                }

                if ($cmsId > 0) {
                    $ex = $pdo->prepare('SELECT id, status FROM cms_pages WHERE id = ? AND slug = ? LIMIT 1');
                    $ex->execute([$cmsId, $slug]);
                    $existingCmsPage = $ex->fetch(\PDO::FETCH_ASSOC);
                    if (!$existingCmsPage) {
                        http_response_code(404);
                        echo json_encode(['success' => false, 'message' => 'Saved CMS page not found. Reload the page and try again.']);
                        exit;
                    }
                    if (strtolower(trim((string)($existingCmsPage['status'] ?? ''))) === 'published' && $status !== 'published') {
                        // Unpublishing is a publication-state change too; do not
                        // rely on the admin UI to hide this API capability.
                        dt_api_require_admin('publish storefront content');
                    }
                    $pdo->prepare('UPDATE cms_pages SET title=?, content=?, status=?, updated_at=CURRENT_TIMESTAMP WHERE id=?')
                        ->execute([$title, $content, $status, $cmsId]);
                } else {
                    $ex = $pdo->prepare('SELECT id FROM cms_pages WHERE slug = ? LIMIT 1');
                    $ex->execute([$slug]);
                    if ($ex->fetchColumn()) {
                        http_response_code(409);
                        echo json_encode(['success' => false, 'message' => 'A CMS page already uses this slug. Reload and edit the saved page.']);
                        exit;
                    }
                    $pdo->prepare('INSERT INTO cms_pages (slug, title, content, status, created_at, updated_at) VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)')
                        ->execute([$slug, $title, $content, $status]);
                    $cmsId = (int)$pdo->lastInsertId();
                }
                echo json_encode(['success' => true, 'id' => $cmsId, 'slug' => $slug, 'status' => $status, 'message' => 'CMS page saved as ' . $status . '.']);
                exit;

            case 'publish_all_cms':
                $pdo->exec("UPDATE cms_pages SET status = 'published', updated_at = CURRENT_TIMESTAMP WHERE LOWER(REPLACE(slug, '/', '')) <> 'about-us'");
                echo json_encode(['success' => true, 'message' => 'All eligible CMS pages synchronized and published live. The dedicated Brand Story route was left unchanged.']);
                exit;

            default:
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Unsupported content write action: ' . $action]);
                exit;
        }
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Content request could not be completed. Please try again shortly.']);
        exit;
    }
}

try {
    switch ($action) {
        case 'homepage':
            $sections = ContentManager::getHomepageSections(true);
            $banners = ContentManager::getBanners(true, 'hero');
            $promoBanners = ContentManager::getBanners(true, 'promo_strip');
            $announcements = ContentManager::getAnnouncements(true, 'topbar');
            $collections = ContentManager::getCuratedCollections(true);
            $featuredProducts = ContentManager::getCuratedProducts('featured', true);
            $bestSellers = ContentManager::getCuratedProducts('bestseller', true);
            $newArrivals = ContentManager::getCuratedProducts('new_arrival', true);
            $seo = ContentManager::getSeoMetadata('/');
            $socials = ContentManager::getSocialChannels(true);

            echo json_encode([
                'success' => true,
                'data' => [
                    'sections' => $sections,
                    'hero_banners' => $banners,
                    'promo_banners' => $promoBanners,
                    'announcements' => $announcements,
                    'collections' => $collections,
                    'curated_products' => [
                        'featured' => $featuredProducts,
                        'bestseller' => $bestSellers,
                        'new_arrival' => $newArrivals,
                    ],
                    'seo' => $seo,
                    'social_channels' => $socials,
                ],
                'timestamp' => time()
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'banners':
            $placement = isset($_GET['placement']) && $_GET['placement'] !== '' ? (string)$_GET['placement'] : null;
            $banners = ContentManager::getBanners(true, $placement);
            echo json_encode([
                'success' => true,
                'placement' => $placement ?? 'all',
                'count' => count($banners),
                'banners' => $banners
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'sliders':
            $sliders = ContentManager::getHeroSliders(true);
            echo json_encode([
                'success' => true,
                'count' => count($sliders),
                'sliders' => $sliders
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'sections':
            $sections = ContentManager::getHomepageSections(true);
            echo json_encode([
                'success' => true,
                'count' => count($sections),
                'sections' => $sections
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'collections':
            $slug = strtolower(trim((string)($_GET['slug'] ?? '')));
            if ($slug !== '') {
                $collection = ContentManager::getCuratedCollectionBySlug($slug);
                $collectionIsActive = $collection
                    && (array_key_exists('is_active', $collection)
                        ? (int)$collection['is_active'] === 1
                        : strtolower((string)($collection['status'] ?? 'active')) === 'active');
                if (!$collectionIsActive) {
                    http_response_code(404);
                    echo json_encode(['success' => false, 'error' => 'Collection not found'], JSON_UNESCAPED_SLASHES);
                    exit;
                }
                echo json_encode(['success' => true, 'collection' => $collection], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            } else {
                $collections = ContentManager::getCuratedCollections(true);
                echo json_encode([
                    'success' => true,
                    'count' => count($collections),
                    'collections' => $collections
                ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            }
            break;

        case 'curated_products':
            $listType = trim((string)($_GET['type'] ?? 'featured'));
            $products = ContentManager::getCuratedProducts($listType, true);
            echo json_encode([
                'success' => true,
                'type' => $listType,
                'count' => count($products),
                'products' => $products
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'announcements':
            $placement = trim((string)($_GET['placement'] ?? 'topbar'));
            $announcements = ContentManager::getAnnouncements(true, $placement);
            echo json_encode([
                'success' => true,
                'placement' => $placement,
                'count' => count($announcements),
                'announcements' => $announcements
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'seo':
            $pageRoute = trim((string)($_GET['route'] ?? '/'));
            $seo = ContentManager::getSeoMetadata($pageRoute);
            echo json_encode([
                'success' => true,
                'route' => $pageRoute,
                'seo' => $seo
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'share_template':
            $templateKey = trim((string)($_GET['key'] ?? 'reseller_product_card'));
            $template = ContentManager::getShareTemplateByKey($templateKey);
            if (!$template) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'Share template not found'], JSON_UNESCAPED_SLASHES);
                exit;
            }

            // Optional placeholder replacements
            $vars = [
                'product_title' => (string)($_GET['product_title'] ?? 'Banarasi Silk Saree'),
                'mrp' => (string)($_GET['mrp'] ?? '3499'),
                'reseller_price' => (string)($_GET['reseller_price'] ?? '1899'),
                'reseller_margin' => (string)($_GET['reseller_margin'] ?? '1600'),
                'shop_url' => (string)($_GET['shop_url'] ?? 'https://jaihanumantex.in/shop'),
                'order_link' => (string)($_GET['order_link'] ?? 'https://jaihanumantex.in/shop?ref=reseller'),
                'phone' => (string)($_GET['phone'] ?? '+91 70463 63528'),
            ];

            $rendered = ContentManager::renderShareTemplate($template['content_body'] ?? '', $vars);

            echo json_encode([
                'success' => true,
                'template' => $template,
                'rendered' => $rendered,
                'whatsapp_url' => 'https://api.whatsapp.com/send?text=' . rawurlencode($rendered)
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        case 'social_links':
            $socials = ContentManager::getSocialChannels(true);
            echo json_encode([
                'success' => true,
                'count' => count($socials),
                'channels' => $socials
            ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Invalid action parameter',
                'supported_actions' => [
                    'homepage', 'banners', 'sliders', 'sections',
                    'collections', 'curated_products', 'announcements',
                    'seo', 'share_template', 'social_links'
                ]
            ], JSON_UNESCAPED_SLASHES);
            break;
    }
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Content request could not be completed. Please try again shortly.'
    ], JSON_UNESCAPED_SLASHES);
}
