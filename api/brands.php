<?php
/**
 * api/brands.php — Product Brands REST API & Logo Upload Engine
 * DT Brand's & Jai Hanuman Tex
 */

declare(strict_types=1);

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/../src/Database.php';
use DTBrand\Database;

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$actionValue = $_POST['action'] ?? $_GET['action'] ?? 'list';
if (!is_string($actionValue) || strlen($actionValue) > 20) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Brand action must be bounded plain text.']);
    exit;
}
$action = trim($actionValue);
$allowedActions = $method === 'GET' ? ['list'] : ($method === 'POST' ? ['create', 'update', 'delete', 'upload_logo'] : []);
if (!in_array($action, $allowedActions, true)) {
    http_response_code($allowedActions === [] ? 405 : 400);
    echo json_encode(['success' => false, 'error' => $allowedActions === [] ? 'method_not_allowed' : 'invalid_action', 'message' => 'Brand action is not supported for this method.']);
    exit;
}
$brandIdInput = $_POST['id'] ?? null;
if ($brandIdInput !== null && $brandIdInput !== ''
    && !(is_int($brandIdInput) && $brandIdInput > 0 && $brandIdInput <= 9999999999)
    && !(is_string($brandIdInput) && preg_match('/^[1-9][0-9]{0,9}$/D', $brandIdInput))) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_id', 'message' => 'Brand ID must be a positive integer.']);
    exit;
}
$brandTextLimits = ['name' => 150, 'slug' => 150, 'description' => 2000, 'tier' => 50, 'status' => 20, 'logo_url' => 255, 'seo_title' => 255, 'seo_description' => 500];
foreach ($brandTextLimits as $field => $maxLength) {
    if (!array_key_exists($field, $_POST)) continue;
    if (!is_string($_POST[$field]) || strlen($_POST[$field]) > $maxLength) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Brand field must be bounded plain text.']);
        exit;
    }
}
if (isset($_POST['status']) && !in_array($_POST['status'], ['active', 'inactive'], true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => 'status', 'message' => 'Brand status must be active or inactive.']);
    exit;
}

// Creating, renaming or deleting a brand mutates shared catalogue data, so it is admin-only.
require_once __DIR__ . '/_guard.php';
$brandPermissionIntent = match ($action) {
    'create' => 'create product brands',
    'update' => 'edit product brands',
    'delete' => 'delete product brands',
    'upload_logo' => 'edit product brand logos',
    default => 'view product brands',
};
if ($method !== 'GET' || dt_api_is_admin()) {
    // The public list stays public, but an authenticated admin receives
    // inactive brand records only after passing the catalogue view permission.
    dt_api_require_admin($brandPermissionIntent);
}
if ($method !== 'GET') {
    dt_api_require_csrf();
}

$db = Database::getConnection();

function brand_remove_uploaded_logo(string $logoUrl): void {
    if (!preg_match('#^/assets/images/brands/([a-zA-Z0-9_-]+\.(?:jpg|png|webp))$#D', $logoUrl, $matches)) return;
    $path = dirname(__DIR__) . '/assets/images/brands/' . $matches[1];
    if (is_file($path)) @unlink($path);
}

function brand_slug(string $value): string {
    return trim(strtolower((string)preg_replace('/[^a-zA-Z0-9]+/', '-', trim($value))), '-');
}

function brand_has_product_brand_id_column(\PDO $db): bool {
    try {
        if ((string)$db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $columns = $db->query('PRAGMA table_info(products)')->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($columns as $column) if (($column['name'] ?? '') === 'brand_id') return true;
            return false;
        }
        $stmt = $db->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'products' AND COLUMN_NAME = 'brand_id'");
        $stmt->execute();
        return (int)$stmt->fetchColumn() > 0;
    } catch (\Throwable $e) {
        return false;
    }
}

// Helper to handle uploaded brand logo file
function handle_brand_logo_upload(string $slugPrefix = 'brand'): string {
    $uploadedFile = $_FILES['logo'] ?? $_FILES['brand_logo'] ?? $_FILES['logo_file'] ?? null;
    if (!is_array($uploadedFile) || !isset($uploadedFile['tmp_name'], $uploadedFile['error'])
        || !is_string($uploadedFile['tmp_name']) || $uploadedFile['tmp_name'] === ''
        || !is_int($uploadedFile['error']) || $uploadedFile['error'] !== UPLOAD_ERR_OK) {
        return '';
    }

    $uploadSize = $uploadedFile['size'] ?? null;
    if (!(is_int($uploadSize) || (is_string($uploadSize) && ctype_digit($uploadSize)))
        || (int)$uploadSize <= 0 || (int)$uploadSize > 5 * 1024 * 1024 || !is_uploaded_file($uploadedFile['tmp_name'])) {
        return '';
    }
    $allowedMimeExtensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!function_exists('finfo_open')) {
        return '';
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) {
        return '';
    }
    $mimeType = finfo_file($finfo, $uploadedFile['tmp_name']);
    finfo_close($finfo);
    if (!is_string($mimeType) || !isset($allowedMimeExtensions[$mimeType])) {
        return '';
    }

    $uploadDir = dirname(__DIR__) . '/assets/images/brands';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true) && !is_dir($uploadDir)) {
        return '';
    }

    $ext = $allowedMimeExtensions[$mimeType];

    $safeSlug = preg_replace('/[^a-z0-9]+/', '_', strtolower($slugPrefix));
    if (empty($safeSlug)) { $safeSlug = 'brand'; }
    $newFilename = $safeSlug . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $targetPath = $uploadDir . '/' . $newFilename;

    if (move_uploaded_file($uploadedFile['tmp_name'], $targetPath)) {
        return '/assets/images/brands/' . $newFilename;
    }
    return '';
}

function brand_logo_upload_requested(): bool {
    foreach (['logo', 'brand_logo', 'logo_file'] as $key) {
        if (!array_key_exists($key, $_FILES)) continue;
        $file = $_FILES[$key];
        if (is_array($file) && ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE) continue;
        return true;
    }
    return false;
}

function reject_brand_logo_upload(): void {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => 'invalid_logo_upload',
        'message' => 'Logo upload failed. Choose a JPG, PNG, or WebP image under 5 MB.'
    ]);
    exit;
}

// ── 1. Create Brand ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create') {
    dt_api_require_admin('create product brands');
    $name = trim((string)($_POST['name'] ?? ''));
    if ($name === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Brand name is required']);
        exit;
    }

    if ($db === null || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'Brand changes require a live database connection.']);
        exit;
    }

    $slugInput = trim((string)($_POST['slug'] ?? ''));
    $slug = brand_slug($slugInput !== '' ? $slugInput : $name);
    if ($slug === '' || strlen($slug) > 150) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_slug', 'message' => 'Enter a valid brand slug.']);
        exit;
    }
    $desc = trim((string)($_POST['description'] ?? ''));
    $tier = trim((string)($_POST['tier'] ?? 'Primary Flagship'));
    $seoTitle = trim((string)($_POST['seo_title'] ?? ''));
    $seoDescription = trim((string)($_POST['seo_description'] ?? ''));
    $status = trim((string)($_POST['status'] ?? 'active'));
    if (!in_array($status, ['active', 'inactive'], true)) { $status = 'active'; }

    // Handle logo file or logo_url
    $logoUploadRequested = brand_logo_upload_requested();
    $uploadedLogo = handle_brand_logo_upload($slug);
    if ($logoUploadRequested && $uploadedLogo === '') reject_brand_logo_upload();
    $logo = $uploadedLogo !== '' ? $uploadedLogo : trim((string)($_POST['logo_url'] ?? ''));

    try {
        $stmt = $db->prepare("INSERT INTO product_brands (name, slug, description, logo_url, seo_title, seo_description, tier, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $slug, $desc, $logo, $seoTitle !== '' ? $seoTitle : null, $seoDescription !== '' ? $seoDescription : null, $tier, $status]);
        $newId = (int)$db->lastInsertId();

        echo json_encode([
            'success' => true,
            'message' => "Brand '{$name}' saved successfully in database",
            'id' => $newId,
            'logo_url' => $logo
        ]);
    } catch (\PDOException $e) {
        if ($uploadedLogo !== '') brand_remove_uploaded_logo($uploadedLogo);
        $driverError = (int)($e->errorInfo[1] ?? 0);
        if ((string)$e->getCode() === '23000' || in_array($driverError, [19, 1062], true)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'duplicate_brand_slug', 'message' => 'A brand with this slug already exists. Choose a different slug or edit the existing brand.']);
            exit;
        }
        error_log('[BRANDS] Create failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Brand request could not be completed. Please try again shortly.']);
    } catch (\Throwable $e) {
        if ($uploadedLogo !== '') brand_remove_uploaded_logo($uploadedLogo);
        error_log('[BRANDS] Create failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Brand request could not be completed. Please try again shortly.']);
    }
    exit;
}

// ── 2. Update Brand ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update') {
    dt_api_require_admin('edit product brands');
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Brand id is required']);
        exit;
    }
    if ($db === null || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'Brand changes require a live database connection.']);
        exit;
    }

    try {
        $existingStmt = $db->prepare('SELECT id, logo_url FROM product_brands WHERE id = ? LIMIT 1');
        $existingStmt->execute([$id]);
        $existingBrand = $existingStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($existingBrand)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'brand_not_found', 'message' => 'Brand was not found.']);
            exit;
        }

        $namePresent = array_key_exists('name', $_POST);
        $slugPresent = array_key_exists('slug', $_POST);
        $descriptionPresent = array_key_exists('description', $_POST);
        $tierPresent = array_key_exists('tier', $_POST);
        $statusPresent = array_key_exists('status', $_POST);
        $seoTitlePresent = array_key_exists('seo_title', $_POST);
        $seoDescriptionPresent = array_key_exists('seo_description', $_POST);
        $name = trim((string)($_POST['name'] ?? ''));
        $slug = brand_slug((string)($_POST['slug'] ?? ''));
        if ($namePresent && $name === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_name', 'message' => 'Brand name cannot be empty.']);
            exit;
        }
        if ($slugPresent && ($slug === '' || strlen($slug) > 150)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_slug', 'message' => 'Enter a valid brand slug.']);
            exit;
        }

        // Handle logo file or logo_url after verifying the target brand exists.
        $logoUploadRequested = brand_logo_upload_requested();
        $uploadedLogo = handle_brand_logo_upload($slug ?: ('brand_' . $id));
        if ($logoUploadRequested && $uploadedLogo === '') reject_brand_logo_upload();
        $logoUrlPresent = array_key_exists('logo_url', $_POST);
        $logoUrlInput = trim((string)($_POST['logo_url'] ?? ''));
        $newLogo = $uploadedLogo !== '' ? $uploadedLogo : ($logoUrlPresent ? $logoUrlInput : null);

        $brandFields = [];
        $brandParams = [];
        if ($namePresent) { $brandFields[] = 'name = ?'; $brandParams[] = $name; }
        if ($slugPresent) { $brandFields[] = 'slug = ?'; $brandParams[] = $slug; }
        if ($descriptionPresent) { $brandFields[] = 'description = ?'; $brandParams[] = trim((string)$_POST['description']) !== '' ? trim((string)$_POST['description']) : null; }
        if ($tierPresent) { $brandFields[] = 'tier = ?'; $brandParams[] = trim((string)$_POST['tier']) !== '' ? trim((string)$_POST['tier']) : null; }
        if ($statusPresent) { $brandFields[] = 'status = ?'; $brandParams[] = trim((string)$_POST['status']); }
        if ($seoTitlePresent) { $brandFields[] = 'seo_title = ?'; $brandParams[] = trim((string)$_POST['seo_title']) !== '' ? trim((string)$_POST['seo_title']) : null; }
        if ($seoDescriptionPresent) { $brandFields[] = 'seo_description = ?'; $brandParams[] = trim((string)$_POST['seo_description']) !== '' ? trim((string)$_POST['seo_description']) : null; }
        if ($newLogo !== null) { $brandFields[] = 'logo_url = ?'; $brandParams[] = $newLogo !== '' ? $newLogo : null; }

        if (!empty($brandFields)) {
            $brandParams[] = $id;
            $stmt = $db->prepare('UPDATE product_brands SET ' . implode(', ', $brandFields) . ' WHERE id = ?');
            $stmt->execute($brandParams);
        }

        echo json_encode([
            'success' => true,
            'message' => 'Brand updated successfully',
            'id' => $id,
            'logo_url' => $newLogo ?? ($existingBrand['logo_url'] ?? null)
        ]);
    } catch (\PDOException $e) {
        if (isset($uploadedLogo) && $uploadedLogo !== '') brand_remove_uploaded_logo($uploadedLogo);
        $driverError = (int)($e->errorInfo[1] ?? 0);
        if ((string)$e->getCode() === '23000' || in_array($driverError, [19, 1062], true)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'duplicate_brand_slug', 'message' => 'A brand with this slug already exists. Choose a different slug.']);
            exit;
        }
        error_log('[BRANDS] Update failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Brand request could not be completed. Please try again shortly.']);
    } catch (\Throwable $e) {
        if (isset($uploadedLogo) && $uploadedLogo !== '') brand_remove_uploaded_logo($uploadedLogo);
        error_log('[BRANDS] Update failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Brand request could not be completed. Please try again shortly.']);
    }
    exit;
}

// ── 3. Standalone Logo Upload ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'upload_logo') {
    dt_api_require_admin('edit product brand logos');
    $brandId = (int)($_POST['id'] ?? 0);
    $slugPrefix = trim((string)($_POST['slug'] ?? 'brand'));
    if ($brandId <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_id', 'message' => 'A brand ID is required to save its logo.']);
        exit;
    }
    if ($db === null || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'Brand logo changes require a live database connection.']);
        exit;
    }
    if (!brand_logo_upload_requested()) reject_brand_logo_upload();
    $brandCheck = $db->prepare('SELECT id FROM product_brands WHERE id = ? LIMIT 1');
    $brandCheck->execute([$brandId]);
    if (!$brandCheck->fetchColumn()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'brand_not_found', 'message' => 'Brand was not found.']);
        exit;
    }
    $logoUrl = handle_brand_logo_upload($slugPrefix);

    if ($logoUrl === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'No valid image file uploaded']);
        exit;
    }

    try {
        $stmt = $db->prepare('UPDATE product_brands SET logo_url = ? WHERE id = ?');
        $stmt->execute([$logoUrl, $brandId]);
        if ($stmt->rowCount() === 0) {
            $brandCheck->execute([$brandId]);
            if (!$brandCheck->fetchColumn()) {
                brand_remove_uploaded_logo($logoUrl);
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'brand_not_found', 'message' => 'Brand was not found.']);
                exit;
            }
        }
    } catch (\Throwable $e) {
        brand_remove_uploaded_logo($logoUrl);
        error_log('[BRANDS] Logo persistence failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Logo was uploaded but could not be saved to this brand.']);
        exit;
    }

    echo json_encode([
        'success' => true,
        'message' => 'Brand logo uploaded successfully',
        'logo_url' => $logoUrl
    ]);
    exit;
}

// ── 4. Delete Brand ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete') {
    dt_api_require_admin('delete product brands');
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Brand id is required']);
        exit;
    }
    if ($db === null || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'Brand changes require a live database connection.']);
        exit;
    }

    try {
        if (brand_has_product_brand_id_column($db)) {
            $usage = $db->prepare('SELECT COUNT(*) FROM products WHERE brand_id = ?');
            $usage->execute([$id]);
            if ((int)$usage->fetchColumn() > 0) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'brand_in_use', 'message' => 'This brand is assigned to products. Reassign those products before deleting the brand.']);
                exit;
            }
        }
        $stmt = $db->prepare("DELETE FROM product_brands WHERE id = ?");
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'brand_not_found', 'message' => 'Brand was not found.']);
            exit;
        }
        echo json_encode(['success' => true, 'message' => 'Brand deleted successfully', 'id' => $id]);
    } catch (\Throwable $e) {
        error_log('[BRANDS] Delete failed: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Brand request could not be completed. Please try again shortly.']);
    }
    exit;
}

// ── 5. List Brands (Public Read Path) ──
header('Content-Type: application/json; charset=utf-8');
if ($db === null || Database::isMockMode()) {
    http_response_code(503);
    echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'Brand data is temporarily unavailable.']);
    exit;
}

try {
    // Inactive brands are merchandising/admin data. Public consumers may only
    // see active brands; the admin brands page reads its full list server-side.
    $brandVisibility = dt_api_is_admin() ? '' : " WHERE status = 'active'";
    $stmt = $db->query("SELECT id, name, slug, description, logo_url, status, tier, created_at, updated_at FROM product_brands" . $brandVisibility . " ORDER BY id ASC");
    $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    echo json_encode(['success' => true, 'count' => count($rows), 'data' => $rows]);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Brand request could not be completed. Please try again shortly.']);
}
