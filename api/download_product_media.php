<?php
/**
 * api/download_product_media.php — High-Performance Product Media ZIP Downloader
 * DT Brand's & Jai Hanuman Tex
 * 
 * Bundles all HD product photos, videos, and product details into a single
 * downloadable ZIP package in 1 click (or provides JSON metadata).
 */

require_once __DIR__ . '/cors.php';
cors_json();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Only GET is supported.']);
    exit;
}

if (empty($_GET) && !empty($_SERVER['QUERY_STRING'])) {
    parse_str($_SERVER['QUERY_STRING'], $_GET);
}

$rawMode = $_GET['mode'] ?? 'zip';
$rawId = $_GET['id'] ?? null;
$rawSku = $_GET['sku'] ?? null;
if (!is_string($rawMode) || !in_array($rawMode, ['zip', 'json'], true)
    || ($rawId !== null && !((is_int($rawId) && $rawId >= 0) || (is_string($rawId) && preg_match('/^[0-9]{1,10}$/', $rawId))))
    || ($rawSku !== null && (!is_string($rawSku) || strlen($rawSku) > 128))) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'invalid_query', 'message' => 'Mode, product ID, or SKU has an invalid format.']);
    exit;
}
$mode = $rawMode;
$tmpFile = null;
$zip = null;

try {
    require_once __DIR__ . '/../src/Database.php';
    require_once __DIR__ . '/../src/ProductCatalog.php';
    require_once __DIR__ . '/../src/Auth.php';
    require_once __DIR__ . '/../src/PublicContactSettings.php';
    require_once __DIR__ . '/_guard.php';

    \DTBrand\Auth::initSession();
    $downloadUser = \DTBrand\Auth::getCurrentUser();
    $downloadIsAdmin = dt_api_is_admin();
    if ($downloadIsAdmin) {
        // This endpoint can return draft product metadata, so admin access is
        // governed by the products export grant instead of the session marker.
        dt_api_require_admin('export product media', 'products');
    }
    $downloadRole = $downloadIsAdmin ? 'admin' : dt_api_resolve_customer_role($downloadUser);
    if ($downloadRole === 'retail') $downloadRole = 'customer';

    $id = $rawId !== null ? (int)$rawId : 0;
    $sku = $rawSku !== null ? trim($rawSku) : '';

    $product = null;
    if ($id > 0) {
        $product = \DTBrand\ProductCatalog::getById($id);
    } elseif (!empty($sku)) {
        $product = \DTBrand\ProductCatalog::getBySku($sku);
    }

    if (!$product) {
        if ($mode === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Product not found']);
            exit;
        }
        http_response_code(404);
        die('Product not found.');
    }
    if (!$downloadIsAdmin && !\DTBrand\ProductCatalog::isPublicProduct($product)) {
        http_response_code(404);
        if ($mode === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'Product not found']);
        } else {
            die('Product not found.');
        }
        exit;
    }
    $downloadPrice = \DTBrand\ProductCatalog::getPriceDisplay($product, $downloadRole);
    if (empty($downloadPrice['is_purchasable'])) {
        http_response_code(403);
        if ($mode === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'message' => 'This product is restricted to verified trade accounts.']);
        } else {
            die('This product is restricted to verified trade accounts.');
        }
        exit;
    }
    $product['price'] = $downloadPrice['effective_price'];
    $product['old_price'] = $downloadPrice['base_price'];
    $product['effective_price'] = $downloadPrice['effective_price'];

    // ── Collect all photos & videos ──
    $name = (string)($product['name'] ?? 'Product');
    $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower(trim($name)));
    $slug = trim($slug, '-') ?: 'product';

    $images = [];
    $videos = [];

    // Raw images
    $rawImages = array_merge(
        (array)($product['gallery'] ?? []),
        (array)($product['images'] ?? []),
        [!empty($product['image']) ? $product['image'] : '']
    );

    foreach ($rawImages as $img) {
        $img = trim((string)$img);
        if ($img === '' || strpos($img, 'no-image.svg') !== false || substr($img, 0, 5) === 'data:') {
            continue;
        }
        if (!in_array($img, $images, true)) {
            $images[] = $img;
        }
    }
    $omittedMedia = max(0, count($images) - 40);
    $images = array_slice($images, 0, 40);

    // Raw videos
    $rawVideos = array_merge(
        (array)($product['videos'] ?? []),
        [!empty($product['video']) ? $product['video'] : '']
    );

    foreach ($rawVideos as $vid) {
        $vid = trim((string)$vid);
        if ($vid === '' || substr($vid, 0, 5) === 'data:') {
            continue;
        }
        if (!in_array($vid, $videos, true)) {
            $videos[] = $vid;
        }
    }
    $availableMediaCount = count($images) + count($videos);
    $omittedMedia += max(0, count($videos) - 20);
    $videos = array_slice($videos, 0, 20);

    // Build text details content
    $price = (float)($product['price'] ?? 0);
    $oldPrice = (float)($product['old_price'] ?? 0);
    $discount = (int)($product['discount'] ?? 0);

    $txt = "========================================================\r\n";
    $txt .= "DT BRAND'S — ETHNIC LUXURY COUTURE\r\n";
    $txt .= "========================================================\r\n\r\n";
    $txt .= "Product Name: " . $name . "\r\n";
    if (!empty($product['sku'])) $txt .= "SKU: " . $product['sku'] . "\r\n";
    if (!empty($product['category'])) $txt .= "Category: " . $product['category'] . "\r\n";
    $waDisplay = \DTBrand\PublicContactSettings::loadWhatsApp(\DTBrand\Database::getConnection())['display'];

    if ($price > 0) {
        $txt .= "Deal Price: ₹" . number_format($price);
        if ($oldPrice > $price) {
            $txt .= " (MRP: ₹" . number_format($oldPrice) . ")";
            if ($discount > 0) $txt .= " [" . $discount . "% OFF]";
        }
        $txt .= "\r\n";
    } else {
        $txt .= "Price: On Request\r\n";
    }
    if (!empty($product['fabric'])) $txt .= "Fabric: " . $product['fabric'] . "\r\n";
    if (!empty($product['colors'])) {
        $colorsStr = is_array($product['colors']) ? implode(', ', $product['colors']) : $product['colors'];
        $txt .= "Colors: " . $colorsStr . "\r\n";
    }
    if (!empty($product['sizes'])) {
        $sizesStr = is_array($product['sizes']) ? implode(', ', $product['sizes']) : $product['sizes'];
        $txt .= "Sizes: " . $sizesStr . "\r\n";
    }
    if (!empty($product['description'])) {
        $txt .= "\r\nDescription:\r\n" . strip_tags($product['description']) . "\r\n";
    }

    $txt .= "\r\n--------------------------------------------------------\r\n";
    $txt .= "Highlights:\r\n";
    $txt .= "• 100% Original Certified Handloom Heritage\r\n";
    $txt .= "• Fast Express Delivery (Dispatched in 24-48 Hours)\r\n";
    $txt .= "• 7-Day Fast Doorstep Exchange\r\n";
    $txt .= "• Complimentary Royal Box Packaging\r\n";
    $txt .= "--------------------------------------------------------\r\n";
    $txt .= "View Online: https://jaihanumantex.in/product.php?id=" . (int)$product['id'] . "\r\n";
    $txt .= "Order on WhatsApp: " . $waDisplay . "\r\n";

    if ($mode === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'id' => (int)$product['id'],
            'name' => $name,
            'slug' => $slug,
            'images' => $images,
            'videos' => $videos,
            'total_media' => $availableMediaCount,
            'truncated' => $omittedMedia > 0,
            'details_text' => $txt
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // ── Build & Stream ZIP Archive ──
    $zipFilename = $slug . '-Catalog-Media.zip';
    $rootDir = realpath(__DIR__ . '/..');

    if (class_exists('ZipArchive')) {
        $zip = new \ZipArchive();
        $tempDirectory = getenv('TMPDIR') ?: sys_get_temp_dir();
        $tmpFile = tempnam($tempDirectory, 'dt_media_');
        $zipOpened = false;
        if ($tmpFile !== false && @chmod($tmpFile, 0600) && ((@fileperms($tmpFile) & 0777) === 0600)) {
            $zipOpened = $zip->open($tmpFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true;
        }

        if ($tmpFile !== false && $zipOpened) {
            // Add product details text
            if (!$zip->addFromString('Product-Details.txt', $txt)) {
                $zip->close();
                @unlink($tmpFile);
                $tmpFile = null;
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'message' => 'Product details could not be added to the media archive.']);
                exit;
            }

            // Helper to resolve and add media
            $zipBytes = 0;
            $addedMedia = 0;
            $failedMedia = $omittedMedia;
            $maxZipBytes = 64 * 1024 * 1024;
            $maxItemBytes = 12 * 1024 * 1024;
            $addMediaFile = function($url, $suggestedName, $kind) use ($zip, $rootDir, &$zipBytes, &$addedMedia, $maxZipBytes, $maxItemBytes) {
                $url = trim((string)$url);
                $cleanUrl = strtok($url, '?#');
                $ext = strtolower(pathinfo((string)$cleanUrl, PATHINFO_EXTENSION));
                $allowedExtensions = $kind === 'video'
                    ? ['mp4', 'webm', 'mov', 'm4v']
                    : ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];
                if (!in_array($ext, $allowedExtensions, true)) $ext = $kind === 'video' ? 'mp4' : 'jpg';
                $entryName = preg_replace('/[^a-zA-Z0-9_-]/', '-', (string)$suggestedName) . '.' . $ext;

                // Local media may only come from the public image tree. Resolve
                // symlinks first so ../ paths and symlink escapes are rejected.
                if ($cleanUrl !== '' && !preg_match('#^https?://#i', $cleanUrl)) {
                    $relative = ltrim((string)$cleanUrl, '/');
                    if (strpos($relative, 'assets/images/') === 0) {
                        $imageRoot = realpath($rootDir . '/assets/images');
                        $localPath = realpath($rootDir . '/' . $relative);
                        if ($imageRoot && $localPath && strpos($localPath, $imageRoot . DIRECTORY_SEPARATOR) === 0 && is_file($localPath) && is_readable($localPath)) {
                            $size = filesize($localPath);
                            if ($size !== false && $size > 0 && $size <= $maxItemBytes && $zipBytes + $size <= $maxZipBytes && $zip->addFile($localPath, $entryName)) {
                                $zipBytes += $size;
                                $addedMedia++;
                                return true;
                            }
                        }
                    }
                    return false;
                }

                // Remote ZIP fetches are HTTPS-only, pinned to a resolved public
                // IPv4 address, never follow redirects, verify TLS, and cap bytes.
                if (!function_exists('curl_init')) return false;
                $parts = parse_url($url);
                if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
                    || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
                    || (isset($parts['port']) && (int)$parts['port'] !== 443)) return false;
                $host = strtolower((string)$parts['host']);
                $resolvedIps = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? [$host] : (gethostbynamel($host) ?: []);
                $publicIp = '';
                foreach ($resolvedIps as $resolvedIp) {
                    if (filter_var($resolvedIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                        $publicIp = $resolvedIp;
                        break;
                    }
                }
                if ($publicIp === '') return false;
                $content = '';
                $curl = curl_init($url);
                curl_setopt_array($curl, [
                    CURLOPT_RETURNTRANSFER => false,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_MAXREDIRS => 0,
                    CURLOPT_CONNECTTIMEOUT => 4,
                    CURLOPT_TIMEOUT => 12,
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_RESOLVE => [$host . ':443:' . $publicIp],
                    CURLOPT_WRITEFUNCTION => static function($handle, $chunk) use (&$content, $maxItemBytes) {
                        $length = strlen($chunk);
                        if (strlen($content) + $length > $maxItemBytes) return 0;
                        $content .= $chunk;
                        return $length;
                    },
                ]);
                $ok = curl_exec($curl);
                $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                $contentType = strtolower((string)curl_getinfo($curl, CURLINFO_CONTENT_TYPE));
                curl_close($curl);
                $mimeAllowed = $kind === 'video'
                    ? (strpos($contentType, 'video/') === 0 || strpos($contentType, 'application/octet-stream') === 0)
                    : (strpos($contentType, 'image/') === 0 || strpos($contentType, 'application/octet-stream') === 0);
                if ($ok !== true || $status < 200 || $status >= 300 || !$mimeAllowed || $content === ''
                    || $zipBytes + strlen($content) > $maxZipBytes) return false;
                if (!$zip->addFromString($entryName, $content)) return false;
                $zipBytes += strlen($content);
                $addedMedia++;
                return true;
            };

            // Add photos
            foreach ($images as $idx => $imgUrl) {
                if (!$addMediaFile($imgUrl, $slug . '-' . ($idx + 1), 'image')) $failedMedia++;
            }

            // Add videos
            foreach ($videos as $idx => $vidUrl) {
                if (!$addMediaFile($vidUrl, $slug . '-video-' . ($idx + 1), 'video')) $failedMedia++;
            }

            $closed = $zip->close();

            // Never label a partial archive as a complete catalog download.
            if ($failedMedia > 0 || !$closed) {
                @unlink($tmpFile);
                $tmpFile = null;
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => 'The complete media archive could not be prepared. Some files were unavailable or exceeded the download limits.',
                    'expected_media' => count($images) + count($videos) + $omittedMedia,
                    'included_media' => $addedMedia,
                    'failed_media' => $failedMedia,
                ], JSON_UNESCAPED_SLASHES);
                exit;
            }

            if (file_exists($tmpFile) && filesize($tmpFile) > 0) {
                header('Content-Type: application/zip');
                header('Content-Disposition: attachment; filename="' . $zipFilename . '"');
                header('Content-Length: ' . filesize($tmpFile));
                header('Cache-Control: no-cache, no-store, must-revalidate');
                header('Pragma: no-cache');
                header('Expires: 0');
                readfile($tmpFile);
                @unlink($tmpFile);
                $tmpFile = null;
                exit;
            }
            @unlink($tmpFile);
            $tmpFile = null;
        } elseif ($tmpFile !== false) {
            @unlink($tmpFile);
            $tmpFile = null;
        }
    }

    // Do not return a successful-looking metadata response to a ZIP request.
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => 'A ZIP archive could not be generated on this server. Use mode=json to retrieve the media list.',
    ], JSON_UNESCAPED_SLASHES);

} catch (\Throwable $e) {
    if ($zip instanceof \ZipArchive) {
        try { @$zip->close(); } catch (\Throwable $closeError) {}
    }
    if (is_string($tmpFile) && $tmpFile !== '' && is_file($tmpFile)) {
        @unlink($tmpFile);
    }
    if ($mode === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Media download could not be completed. Please try again shortly.'
        ], JSON_PRETTY_PRINT);
        exit;
    }
    http_response_code(500);
    die('Error processing download request.');
}
