<?php
/**
 * api/categories.php — Category Tree & Lookbooks Feed API & Real Database CRUD
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\ProductCatalog;
use DTBrand\Database;

/** Count live product references without converting a database error into zero. */
function dt_category_subcategory_product_count(int $subcategoryId, int $categoryId, string $subcategoryName): int
{
    $pdo = Database::getConnection();
    if ($pdo === null || Database::isMockMode()) {
        throw new RuntimeException('Subcategory reference storage is unavailable.');
    }
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM products
         WHERE subcategory_id = ?
            OR (subcategory_id IS NULL AND category_id = ? AND LOWER(TRIM(COALESCE(subcategory, ''))) = LOWER(TRIM(?)))"
    );
    if (!$stmt->execute([$subcategoryId, $categoryId, $subcategoryName])) {
        throw new RuntimeException('Subcategory reference count failed.');
    }
    $count = $stmt->fetchColumn();
    if ($count === false) throw new RuntimeException('Subcategory reference count returned no result.');
    return max(0, (int)$count);
}

/** Read a taxonomy row without turning database failure into a missing record. */
function dt_category_fetch_one_strict(string $sql, array $params = []): ?array
{
    $pdo = Database::getConnection();
    if ($pdo === null || Database::isMockMode()) {
        throw new RuntimeException('Category storage is unavailable.');
    }
    $stmt = $pdo->prepare($sql);
    if (!$stmt->execute($params)) throw new RuntimeException('Category lookup failed.');
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : null;
}

$rawInput = '';
$jsonData = [];
$requestData = $_POST;
if (!in_array(strtoupper((string)$method), ['GET', 'HEAD'], true)) {
    $rawInput = (string)file_get_contents('php://input');
    $decodedInput = json_decode($rawInput, true);
    if (is_array($decodedInput)) {
        $jsonData = $decodedInput;
        $requestData = array_merge($_POST, $decodedInput);
    }
}
$method = strtoupper((string)$method);
$rawRequestedAction = $requestData['action'] ?? ($_GET['action'] ?? (in_array($method, ['GET', 'HEAD'], true) ? 'list' : ($method === 'DELETE' ? 'delete' : 'create')));
if (!is_string($rawRequestedAction) || strlen($rawRequestedAction) > 30) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Category action must be bounded plain text.']);
    exit;
}
$requestedAction = trim($rawRequestedAction);
$allowedActions = in_array($method, ['GET', 'HEAD'], true)
    ? ['list']
    : (in_array($method, ['POST', 'DELETE'], true)
        ? ['create', 'update', 'delete', 'create_subcategory', 'update_subcategory', 'delete_subcategory', 'reorder', 'bulk_delete']
        : []);
if (!in_array($requestedAction, $allowedActions, true)) {
    http_response_code($allowedActions === [] ? 405 : 400);
    echo json_encode(['success' => false, 'error' => $allowedActions === [] ? 'method_not_allowed' : 'invalid_action', 'message' => 'Category action is not supported for this method.']);
    exit;
}
if (!in_array($method, ['GET', 'HEAD'], true)) {
    foreach (['id', 'category_id'] as $field) {
        if (!array_key_exists($field, $requestData)) continue;
        $value = $requestData[$field];
        if (!(is_int($value) && $value >= 0 && $value <= 9999999999) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => $field, 'message' => 'Category IDs must be non-negative integers.']);
            exit;
        }
    }
    foreach (['name' => 150, 'slug' => 150, 'category' => 150, 'category_name' => 150, 'description' => 2000, 'image' => 255, 'banner_image' => 255, 'status' => 20] as $field => $maxLength) {
        if (!array_key_exists($field, $requestData)) continue;
        if (!is_string($requestData[$field]) || strlen($requestData[$field]) > $maxLength) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Category field must be bounded plain text.']);
            exit;
        }
    }
    foreach (['image', 'banner_image'] as $mediaField) {
        if (!isset($requestData[$mediaField]) || $requestData[$mediaField] === '') continue;
        $media = trim($requestData[$mediaField]);
        $parts = parse_url($media);
        $safeLocal = str_starts_with($media, '/') && !str_starts_with($media, '//')
            && is_array($parts) && !preg_match('#(?:^|/)\.\.(?:/|$)#', (string)($parts['path'] ?? ''));
        $safeRemote = is_array($parts) && strtolower((string)($parts['scheme'] ?? '')) === 'https'
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
        if (preg_match('/[\x00-\x1F\x7F]/', $media) || str_contains($media, '\\') || (!$safeLocal && !$safeRemote)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_media_url', 'field' => $mediaField, 'message' => 'Category images must use a safe local path or HTTPS URL up to 255 characters.']);
            exit;
        }
    }
    if (array_key_exists('display_order', $requestData)) {
        $orderValue = $requestData['display_order'];
        if (!(is_int($orderValue) && $orderValue >= 0 && $orderValue <= 1000000)
            && !(is_string($orderValue) && preg_match('/^(?:0|[1-9][0-9]{0,5})$/D', $orderValue))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => 'display_order', 'message' => 'Display order must be a non-negative integer.']);
            exit;
        }
    }
    if (isset($requestData['status']) && !in_array(strtolower($requestData['status']), ['active', 'inactive'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => 'status', 'message' => 'Category status must be active or inactive.']);
        exit;
    }
    if (in_array($requestedAction, ['bulk_delete'], true)) {
        $rawIds = $requestData['ids'] ?? null;
        if (is_string($rawIds) && strlen($rawIds) <= 6000 && preg_match('/^[1-9][0-9]{0,9}(?:,[1-9][0-9]{0,9})*$/D', $rawIds)) {
            $ids = explode(',', $rawIds);
        } elseif (is_array($rawIds) && array_is_list($rawIds) && count($rawIds) <= 500) {
            $ids = $rawIds;
        } else {
            $ids = null;
        }
        if ($ids === null || count($ids) < 1 || count($ids) > 500) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Bulk category deletion requires a list of 1 to 500 IDs.']);
            exit;
        }
        foreach ($ids as $idValue) {
            if (!(is_int($idValue) && $idValue > 0 && $idValue <= 9999999999) && !(is_string($idValue) && preg_match('/^[1-9][0-9]{0,9}$/D', $idValue))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Bulk category IDs must be positive integers.']);
                exit;
            }
        }
    }
    if ($requestedAction === 'reorder') {
        $items = $requestData['items'] ?? ($requestData['categories'] ?? $requestData['order'] ?? null);
        if (!is_array($items) || !array_is_list($items) || count($items) > 500) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_order', 'message' => 'Category order must be a list of at most 500 rows.']);
            exit;
        }
        foreach ($items as $item) {
            if (!is_array($item) || !isset($item['id'])
                || (!(is_int($item['id']) && $item['id'] > 0 && $item['id'] <= 9999999999) && !(is_string($item['id']) && preg_match('/^[1-9][0-9]{0,9}$/D', $item['id'])))
                || (isset($item['display_order']) && (!(is_int($item['display_order']) && $item['display_order'] >= 0 && $item['display_order'] <= 1000000) && !(is_string($item['display_order']) && preg_match('/^(?:0|[1-9][0-9]{0,5})$/D', $item['display_order']))))
                || (isset($item['order']) && (!(is_int($item['order']) && $item['order'] >= 0 && $item['order'] <= 1000000) && !(is_string($item['order']) && preg_match('/^(?:0|[1-9][0-9]{0,5})$/D', $item['order']))))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_order', 'message' => 'Every category order row requires a valid ID and position.']);
                exit;
            }
        }
    }
}
$categoryPermissionIntent = match ($requestedAction) {
    'create', 'create_subcategory' => 'create product categories',
    'delete', 'delete_subcategory', 'bulk_delete' => 'delete product categories',
    'update', 'update_subcategory', 'reorder' => 'edit product categories',
    default => 'edit product categories',
};

try {

    if ($method === 'POST' || $method === 'DELETE') {
        // Admin-only. GET stays public so the category feed can be read by the
        // storefront; every write caller lives under /admin/products/categories/.
        // This block was unauthenticated, so any visitor could rename, re-order,
        // create or bulk-delete the shop's entire category tree.
        dt_api_require_admin($categoryPermissionIntent);
        dt_api_require_csrf();

        $data = $requestData;

        $action = trim($rawRequestedAction);
        $targetId = (int)($data['id'] ?? ($_GET['id'] ?? 0));

        if ($action === 'create_subcategory') {
            $name = trim((string)($data['name'] ?? ''));
            $description = trim((string)($data['description'] ?? ''));
            $requestedStatus = strtolower(trim((string)($data['status'] ?? 'active')));
            $categoryId = (int)($data['category_id'] ?? 0);
            if ($name === '' || (function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name)) > 100
                || strlen($description) > 2000 || !in_array($requestedStatus, ['active', 'inactive'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Subcategory name, description, or status is invalid.']);
                exit;
            }
            if ($categoryId <= 0 && (!empty($data['category']) || !empty($data['category_name']))) {
                $cName = trim((string)($data['category'] ?? $data['category_name']));
                $foundCat = dt_category_fetch_one_strict('SELECT id FROM categories WHERE LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1', [$cName]);
                if (!empty($foundCat)) {
                    $categoryId = (int)$foundCat['id'];
                }
            }
            if ($categoryId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Subcategory name and parent category are required.'], JSON_PRETTY_PRINT);
                exit;
            }
            // The parent must exist
            $parent = dt_category_fetch_one_strict('SELECT id, name FROM categories WHERE id = ? LIMIT 1', [$categoryId]);
            if (!$parent) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Parent category #' . $categoryId . ' does not exist.'], JSON_PRETTY_PRINT);
                exit;
            }
            // Check if subcategory with same name already exists under this parent category
            $existingSub = dt_category_fetch_one_strict('SELECT id, name, slug FROM subcategories WHERE category_id = ? AND LOWER(TRIM(name)) = LOWER(TRIM(?)) LIMIT 1', [$categoryId, $name]);
            if (!empty($existingSub)) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'error' => 'duplicate_subcategory',
                    'id' => (int)$existingSub['id'],
                    'name' => $existingSub['name'],
                    'slug' => $existingSub['slug'],
                    'category_id' => $categoryId,
                    'category_name' => $parent['name'],
                    'message' => 'Subcategory "' . $existingSub['name'] . '" already exists under ' . $parent['name'] . '. Open it to edit the saved record.',
                    'already_existed' => true
                ], JSON_PRETTY_PRINT);
                exit;
            }

            $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
            if ($slug === '') {
                $slug = 'subcat-' . time();
            }
            // De-dupe the slug
            $suffix = 2;
            $candidate = $slug;
            while (dt_category_fetch_one_strict('SELECT id FROM subcategories WHERE slug = ? LIMIT 1', [$candidate])) {
                $candidate = $slug . '-' . $suffix++;
            }
            $desc = $description;
            $status = $requestedStatus;
            $ok = Database::execute(
                'INSERT INTO subcategories (category_id, name, slug, description, status) VALUES (?, ?, ?, ?, ?)',
                [$categoryId, $name, $candidate, $desc, $status]
            );
            $newSubId = $ok ? (int)Database::getConnection()->lastInsertId() : 0;
            echo json_encode([
                'success' => (bool)$ok,
                'id' => $newSubId,
                'name' => $name,
                'slug' => $candidate,
                'category_id' => $categoryId,
                'category_name' => $parent['name'],
                'message' => $ok ? 'Subcategory "' . $name . '" created under ' . $parent['name'] . '.' : 'Could not create the subcategory.'
            ], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'update_subcategory') {
            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Subcategory ID required.'], JSON_PRETTY_PRINT);
                exit;
            }
            $name = trim((string)($data['name'] ?? ''));
            $description = trim((string)($data['description'] ?? ''));
            $descriptionProvided = array_key_exists('description', $data);
            $status = strtolower(trim((string)($data['status'] ?? '')));
            $categoryId = (int)($data['category_id'] ?? 0);
            if ($name === '' || (function_exists('mb_strlen') ? mb_strlen($name, 'UTF-8') : strlen($name)) > 100
                || strlen($description) > 2000 || $categoryId <= 0 || !in_array($status, ['active', 'inactive'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Subcategory name, parent, description, or status is invalid.'], JSON_PRETTY_PRINT);
                exit;
            }
            $existingSubcategory = dt_category_fetch_one_strict('SELECT id, name, slug, category_id, description FROM subcategories WHERE id = ? LIMIT 1', [$targetId]);
            if (!$existingSubcategory) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Subcategory not found.'], JSON_PRETTY_PRINT);
                exit;
            }
            $parent = dt_category_fetch_one_strict('SELECT id FROM categories WHERE id = ? LIMIT 1', [$categoryId]);
            if (!$parent) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Parent category does not exist.'], JSON_PRETTY_PRINT);
                exit;
            }
            if ((int)$existingSubcategory['category_id'] !== $categoryId) {
                $linkedProducts = dt_category_subcategory_product_count($targetId, (int)$existingSubcategory['category_id'], (string)$existingSubcategory['name']);
                if ($linkedProducts > 0) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'Move the ' . $linkedProducts . ' linked product(s) to another subcategory before changing this parent.'], JSON_PRETTY_PRINT);
                    exit;
                }
            }
            $duplicateName = dt_category_fetch_one_strict('SELECT id FROM subcategories WHERE category_id = ? AND LOWER(TRIM(name)) = LOWER(TRIM(?)) AND id <> ? LIMIT 1', [$categoryId, $name, $targetId]);
            if ($duplicateName) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'Another subcategory already has this name under the selected parent.'], JSON_PRETTY_PRINT);
                exit;
            }
            $slug = strtolower(trim((string)preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
            if ($slug === '') $slug = 'subcat-' . $targetId;
            $baseSlug = $slug;
            $suffix = 2;
            while (dt_category_fetch_one_strict('SELECT id FROM subcategories WHERE slug = ? AND id <> ? LIMIT 1', [$slug, $targetId])) {
                $slug = $baseSlug . '-' . $suffix++;
            }
            $descriptionToSave = $descriptionProvided ? $description : (string)($existingSubcategory['description'] ?? '');
            $ok = Database::execute('UPDATE subcategories SET category_id = ?, name = ?, slug = ?, description = ?, status = ? WHERE id = ?', [$categoryId, $name, $slug, $descriptionToSave, $status, $targetId]);
            echo json_encode([
                'success' => (bool)$ok,
                'id' => $targetId,
                'message' => $ok ? 'Subcategory updated.' : 'The subcategory was not changed.'
            ], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'create') {
            $res = ProductCatalog::createCategory($data);
            echo json_encode($res, JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'update') {
            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Category ID required for update.'], JSON_PRETTY_PRINT);
                exit;
            }
            $res = ProductCatalog::updateCategory($targetId, $data);
            echo json_encode($res, JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'reorder') {
            $items = $data['items'] ?? ($data['categories'] ?? $data['order'] ?? []);
            if (is_string($items)) {
                $items = json_decode($items, true) ?: [];
            }
            if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 500) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Category order must include the full list of 1 to 500 categories.'], JSON_PRETTY_PRINT);
                exit;
            }
            $submittedIds = [];
            $submittedPositions = [];
            foreach ($items as $index => $item) {
                $id = (int)($item['id'] ?? 0);
                $position = (int)($item['display_order'] ?? ($item['order'] ?? ($index + 1)));
                if ($id <= 0 || $position <= 0 || $position > count($items) || isset($submittedIds[$id]) || isset($submittedPositions[$position])) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Category IDs and positions must be unique and positions must cover the submitted list.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $submittedIds[$id] = true;
                $submittedPositions[$position] = true;
            }
            for ($position = 1; $position <= count($items); $position++) {
                if (!isset($submittedPositions[$position])) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Category positions must be continuous from 1 through the list size.'], JSON_PRETTY_PRINT);
                    exit;
                }
            }
            $savedRows = Database::query('SELECT id FROM categories ORDER BY id ASC');
            $savedIds = array_map(static fn(array $row): int => (int)$row['id'], $savedRows);
            $orderedSubmittedIds = array_map('intval', array_keys($submittedIds));
            sort($savedIds);
            sort($orderedSubmittedIds);
            if ($savedIds !== $orderedSubmittedIds) {
                http_response_code(409);
                echo json_encode(['success' => false, 'message' => 'The category list changed. Reload it before saving the order.'], JSON_PRETTY_PRINT);
                exit;
            }
            $res = ProductCatalog::reorderCategories((array)$items);
            if (empty($res['success'])) http_response_code(400);
            echo json_encode($res, JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'delete' || $action === 'delete_subcategory') {
            // Subcategory deletion routes through the same guarded block; the
            // subcategories list passes action=delete_subcategory so we never
            // delete a parent category by mistake from that screen.
            if ($action === 'delete_subcategory') {
                if ($targetId <= 0) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Subcategory ID required.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $subcategory = dt_category_fetch_one_strict('SELECT id, name, category_id FROM subcategories WHERE id = ? LIMIT 1', [$targetId]);
                if (!$subcategory) {
                    http_response_code(404);
                    echo json_encode(['success' => false, 'message' => 'Subcategory not found.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $linkedProducts = dt_category_subcategory_product_count($targetId, (int)$subcategory['category_id'], (string)$subcategory['name']);
                if ($linkedProducts > 0) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => 'Subcategory still has ' . $linkedProducts . ' linked product(s). Reassign them before deleting it.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $ok = Database::execute('DELETE FROM subcategories WHERE id = ?', [$targetId]);
                echo json_encode([
                    'success' => (bool)$ok,
                    'id' => $targetId,
                    'message' => $ok ? 'Subcategory deleted.' : 'The subcategory was not deleted.'
                ], JSON_PRETTY_PRINT);
                exit;
            }

            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Category ID required.'], JSON_PRETTY_PRINT);
                exit;
            }
            // deleteCategory() deliberately refuses while products still point at
            // the category. Reporting that as the generic "Failed to delete"
            // left the admin guessing; the real reason and the count are named.
            $held = ProductCatalog::categoryProductCountStrict($targetId);
            if ($held === null) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'reference_check_unavailable', 'message' => 'Product references could not be checked. The category was kept unchanged.'], JSON_PRETTY_PRINT);
                exit;
            }
            if ($held > 0) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'id' => $targetId,
                    'products_count' => $held,
                    'message' => $held . ' product(s) are still in this category. Move or delete them first.'
                ], JSON_PRETTY_PRINT);
                exit;
            }
            $ok = ProductCatalog::deleteCategory($targetId);
            echo json_encode([
                'success' => $ok,
                'id' => $targetId,
                'message' => $ok ? 'Category deleted.' : 'The category was not deleted.'
            ], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'bulk_delete') {
            $ids = $data['ids'] ?? [];
            if (is_string($ids)) {
                $ids = explode(',', $ids);
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? $ids : []))));
            $count = ProductCatalog::bulkDeleteCategories($ids);
            // "Successfully removed {$count} categories" was reported even when
            // count was 0 because every category still held products.
            $skipped = max(0, count($ids) - $count);
            $msg = $count > 0
                ? ('Deleted ' . $count . ' categor' . ($count === 1 ? 'y' : 'ies') . '.')
                : 'No categories were deleted.';
            if ($skipped > 0) {
                $msg .= ' ' . $skipped . ' kept because product(s) are still filed under them.';
            }
            echo json_encode([
                'success' => ($count > 0),
                'affected_count' => $count,
                'skipped_count' => $skipped,
                'message' => $msg
            ], JSON_PRETTY_PRINT);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported category action.'], JSON_PRETTY_PRINT);
        exit;

    }

    $isAdmin = function_exists('dt_api_is_admin') && dt_api_is_admin();
    $showAll = $isAdmin;
    if ($showAll) {
        dt_api_require_admin('view product categories');
    }
    $categories = ProductCatalog::getCategoriesWithDetails(!$showAll);
    $rawCategoriesSql = "SELECT id, name, slug, status, display_order FROM categories";
    if (!$showAll) {
        $rawCategoriesSql .= " WHERE status = 'active'";
    }
    $rawCategories = Database::query($rawCategoriesSql . " ORDER BY display_order ASC, id ASC");
    // Keep this convenience list under the same public/admin visibility rule
    // as categories and raw_categories; otherwise inactive names still leaked.
    $categoryNames = ProductCatalog::getCategories(!$showAll);
    $subcategories = ProductCatalog::getSubcategories(0, !$showAll);

    echo json_encode([
        'success' => true,
        'count' => count($categories),
        'categories' => $categories,
        'category_names' => $categoryNames,
        'raw_categories' => $rawCategories,
        'subcategories' => $subcategories
    ], JSON_PRETTY_PRINT);
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Category request could not be completed. Please try again shortly.'
    ], JSON_PRETTY_PRINT);
}

