<?php
/* Fail closed when this shared catalogue handler is requested directly. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/* Shared database-backed handler for collection create and edit pages. */
require_once __DIR__ . '/../../includes/adminguard.php';
require_once __DIR__ . '/../../../src/Database.php';
require_once __DIR__ . '/../../../src/ProductCatalog.php';

$collectionId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: 0;
$collection = [];
$collectionFormError = '';
$collectionDb = \DTBrand\Database::getConnection();
$collectionProductOptions = \DTBrand\ProductCatalog::getAll(false);

if ($collectionDb === null || \DTBrand\Database::isMockMode()) {
    $collectionFormError = 'Collection storage is unavailable. Check the database connection.';
} else {
    if ($collectionId > 0) {
        try {
            $stmt = $collectionDb->prepare('SELECT id, title, slug, tagline, image_url, badge, display_order, is_active, product_ids_json FROM curated_collections WHERE id = ? LIMIT 1');
            $stmt->execute([$collectionId]);
            $collection = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
            if (!$collection) {
                http_response_code(404);
                $collectionFormError = 'No saved collection matches this ID.';
            }
        } catch (\Throwable $e) {
            $collectionFormError = 'Collection data could not be loaded.';
        }
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $collectionFormError === '') {
        $csrfToken = $_POST['_csrf'] ?? '';
        if (!is_string($csrfToken) || !function_exists('dt_csrf_validate') || !dt_csrf_validate($csrfToken)) {
            http_response_code(403);
            $collectionFormError = 'Your session token expired. Reload this page and try again.';
        } else {
            $textFieldsValid = true;
            foreach (['title', 'slug', 'tagline', 'image_url', 'badge'] as $field) {
                if (isset($_POST[$field]) && !is_string($_POST[$field])) $textFieldsValid = false;
            }
            $title = trim((string)(is_string($_POST['title'] ?? null) ? $_POST['title'] : ''));
            $slug = strtolower(trim((string)(is_string($_POST['slug'] ?? null) ? $_POST['slug'] : '')));
            $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
            $tagline = trim((string)(is_string($_POST['tagline'] ?? null) ? $_POST['tagline'] : ''));
            $imageUrl = trim((string)(is_string($_POST['image_url'] ?? null) ? $_POST['image_url'] : ''));
            $badge = trim((string)(is_string($_POST['badge'] ?? null) ? $_POST['badge'] : ''));
            $rawDisplayOrder = $_POST['display_order'] ?? '1';
            $displayOrder = (is_string($rawDisplayOrder) || is_int($rawDisplayOrder))
                ? filter_var($rawDisplayOrder, FILTER_VALIDATE_INT) : false;
            $isActive = isset($_POST['is_active']) ? 1 : 0;
            $rawIds = $_POST['product_ids'] ?? [];
            $rawIdValues = is_array($rawIds) && array_is_list($rawIds) ? $rawIds : null;
            $productIds = [];
            if ($rawIdValues === null || count($rawIdValues) > 200) {
                $collectionFormError = 'Choose up to 200 products from the product list.';
                $rawIdValues = [];
            }
            foreach ($rawIdValues as $rawId) {
                if (!is_string($rawId) && !is_int($rawId)) {
                    $collectionFormError = 'Choose products from the product list, using valid product IDs.';
                    break;
                }
                $rawId = trim((string)$rawId);
                if ($rawId === '') continue;
                if (!ctype_digit($rawId) || (int)$rawId <= 0) {
                    $collectionFormError = 'Choose products from the product list, using valid product IDs.';
                    break;
                }
                $productIds[] = (int)$rawId;
            }
            $productIds = array_values(array_unique($productIds));

            $lengthOf = static fn(string $value): int => function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
            if (!$textFieldsValid && $collectionFormError === '') {
                $collectionFormError = 'Collection text fields must be plain text.';
            } elseif ($collectionFormError !== '') {
                // Keep the specific product selection error.
            } elseif ($title === '' || $lengthOf($title) > 150 || $slug === '' || $lengthOf($slug) > 150) {
                $collectionFormError = 'Enter a title (up to 150 characters) and a valid URL slug.';
            } elseif ($lengthOf($tagline) > 255 || $lengthOf($badge) > 100 || $displayOrder === false || $displayOrder < 0) {
                $collectionFormError = 'Check the tagline, badge, and display order values.';
            } elseif (strlen($imageUrl) > 255) {
                $collectionFormError = 'Image URL must be 255 characters or fewer.';
            } elseif ($imageUrl !== '' && (function(string $url): bool {
                if (preg_match('/[\x00-\x20\x7F]/', $url) || str_contains($url, '\\')) return false;
                $parts = parse_url($url);
                if (!is_array($parts)) return false;
                if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
                    return !preg_match('#(?:^|/)\.\.(?:/|$)#', (string)($parts['path'] ?? ''));
                }
                return in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
                    && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
                    && filter_var($url, FILTER_VALIDATE_URL) !== false;
            })($imageUrl)) {
                $collectionFormError = 'Image URL must be a safe site path or valid HTTP(S) URL.';
            } elseif (count($productIds) > 200) {
                $collectionFormError = 'A collection can include at most 200 product IDs.';
            } else {
                try {
                    $slugCheck = $collectionDb->prepare('SELECT id FROM curated_collections WHERE slug = ? AND id <> ? LIMIT 1');
                    $slugCheck->execute([$slug, $collectionId]);
                    if ($slugCheck->fetchColumn()) {
                        $collectionFormError = 'That URL slug is already used by another collection.';
                    } else {
                        if ($productIds) {
                            $placeholders = implode(',', array_fill(0, count($productIds), '?'));
                            $productStmt = $collectionDb->prepare("SELECT id FROM products WHERE status IN ('in_stock', 'low_stock', 'out_of_stock') AND id IN ($placeholders)");
                            $productStmt->execute($productIds);
                            $validIds = array_map('intval', $productStmt->fetchAll(\PDO::FETCH_COLUMN));
                            sort($validIds);
                            $requestedIds = $productIds;
                            sort($requestedIds);
                            if ($validIds !== $requestedIds) {
                                $collectionFormError = 'One or more selected products are unavailable or unpublished.';
                            }
                        }
                        if ($collectionFormError === '') {
                            $payload = [$title, $slug, $tagline, $imageUrl, $badge, (int)$displayOrder, $isActive, json_encode($productIds, JSON_THROW_ON_ERROR)];
                            if ($collectionId > 0) {
                                $save = $collectionDb->prepare('UPDATE curated_collections SET title=?, slug=?, tagline=?, image_url=?, badge=?, display_order=?, is_active=?, product_ids_json=?, updated_at=NOW() WHERE id=?');
                                $save->execute([...$payload, $collectionId]);
                            } else {
                                $save = $collectionDb->prepare('INSERT INTO curated_collections (title, slug, tagline, image_url, badge, display_order, is_active, product_ids_json) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                                $save->execute($payload);
                                $collectionId = (int)$collectionDb->lastInsertId();
                            }
                            header('Location: /admin/catalogue/collections/edit.php?id=' . $collectionId . '&saved=1', true, 303);
                            exit;
                        }
                    }
                } catch (\Throwable $e) {
                    $collectionFormError = 'Collection could not be saved. Check the database schema and try again.';
                }
            }
            if ($collectionFormError !== '') {
                $collection = array_merge($collection, [
                    'id' => $collectionId, 'title' => $title, 'slug' => $slug, 'tagline' => $tagline,
                    'image_url' => $imageUrl, 'badge' => $badge, 'display_order' => (int)($displayOrder ?: 0),
                    'is_active' => $isActive, 'product_ids_json' => json_encode($productIds)
                ]);
            }
        }
    }
}

$assignedProductIds = json_decode((string)($collection['product_ids_json'] ?? '[]'), true);
$assignedProductIds = is_array($assignedProductIds) ? array_values(array_unique(array_filter(array_map('intval', $assignedProductIds), static fn(int $id): bool => $id > 0))) : [];
