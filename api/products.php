<?php
/**
 * api/products.php — High-Performance Product Catalog REST API & Real Database CRUD Engine
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array(strtoupper((string)$method), ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, PUT, DELETE, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Product API method is not supported.']);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\ProductCatalog;
use DTBrand\Database;
use DTBrand\Auth;

try {

    // ── Session init for role-based pricing (Section 12, 14, 32, 33) ──
    Auth::initSession();
    $writeRawInput = '';
    $writeJsonData = [];
    $writeData = $_POST;
    if (in_array($method, ['POST', 'PUT', 'DELETE'], true)) {
        $writeRawInput = (string)file_get_contents('php://input');
        $decodedWriteData = json_decode($writeRawInput, true);
        if (is_array($decodedWriteData)) {
            $writeJsonData = $decodedWriteData;
            $writeData = array_merge($_POST, $decodedWriteData);
        }
    }
    $currentUser = Auth::getCurrentUser() ?? ($_SESSION['user'] ?? null);
    $sessionRole = dt_api_resolve_customer_role($currentUser);
    $rawRequestedRole = $_REQUEST['role'] ?? ($_REQUEST['channel'] ?? '');
    if (!is_string($rawRequestedRole) || strlen($rawRequestedRole) > 32) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_role', 'message' => 'Requested product role must be plain text.']);
        exit;
    }
    if ($method === 'GET') {
        $idValue = $_GET['id'] ?? null;
        $validId = $idValue === null || (is_int($idValue) && $idValue >= 0)
            || (is_string($idValue) && preg_match('/^[0-9]{1,10}$/D', $idValue));
        $textBounds = ['sku' => 128, 'category' => 100, 'fabric' => 100, 'search' => 200, 'sort' => 40];
        $invalidProductField = $validId ? null : 'id';
        foreach ($textBounds as $key => $maxLength) {
            if ($invalidProductField !== null || !array_key_exists($key, $_GET)) continue;
            if (!is_string($_GET[$key]) || strlen($_GET[$key]) > $maxLength) $invalidProductField = $key;
        }
        foreach (['min_price', 'max_price'] as $key) {
            if ($invalidProductField !== null || !array_key_exists($key, $_GET)) continue;
            $value = $_GET[$key];
            if (!(is_int($value) || is_float($value) || is_string($value)) || !is_numeric($value)
                || !is_finite((float)$value) || (float)$value < 0 || (float)$value > 9999999999.99) $invalidProductField = $key;
        }
        if ($invalidProductField !== null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $invalidProductField, 'message' => 'Product filter has an invalid format.']);
            exit;
        }
    }
    $requestedRole = strtolower(trim($rawRequestedRole));
    if ($requestedRole === 'wholesaler') { $requestedRole = 'wholesale'; }
    if ($requestedRole === 'retail') { $requestedRole = 'customer'; }

    $isAdmin = dt_api_is_admin();
    if ($isAdmin && strtoupper((string)$method) === 'GET') {
        // Public catalog reads remain open to shoppers; an admin session can
        // also reveal drafts and every price tier, so require products.view.
        dt_api_require_admin('view products', 'products');
    }
    if ($isAdmin) {
        $userRole = in_array($requestedRole, ['wholesale', 'retailer', 'reseller', 'customer', 'guest'], true) ? $requestedRole : 'admin';
    } elseif ($sessionRole !== 'guest') {
        $userRole = $sessionRole === 'retail' ? 'customer' : $sessionRole;
    } else {
        $userRole = 'guest';
    }
    $isTradeRole = ($userRole === 'admin' || $userRole === 'wholesale' || $userRole === 'retailer');

    // Strict Role-Price Masking Helper (Section 7, 8, 12, 32: Zero Role-Price Leakage)
    $maskRolePrices = static function(array &$item, string $role, bool $isAdminUser) {
        ProductCatalog::maskRolePrices($item, $role, $isAdminUser);
    };

    // ── 1. WRITE ACTIONS (POST / PUT / DELETE) ──
    if ($method === 'POST' || $method === 'PUT' || $method === 'DELETE') {
        // Admin-only. GET reads stay public because the storefront quickview and
        // smart-share modals fetch /api/products.php?id=… (assets/js/modals.js),
        // but every write caller lives under /admin/ — the product form, the
        // product list, bulk actions and the five inventory screens.
        //
        // This block had no authentication, so any visitor could create, edit,
        // duplicate, bulk-delete or re-price the entire catalogue, and
        // action=adjust_stock let them rewrite stock levels at will.
        $data = $writeData;
        $rawAction = $data['action'] ?? ($method === 'DELETE' ? 'delete' : 'create');
        if (!is_string($rawAction) || strlen($rawAction) > 30) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Product action must be bounded plain text.']);
            exit;
        }
        $action = trim($rawAction);
        $allowedWriteActions = ['create', 'duplicate', 'update', 'quick_edit', 'bulk_update', 'bulk_update_status', 'adjust_stock', 'delete', 'trash', 'bulk_delete', 'toggle_status'];
        if (!in_array($action, $allowedWriteActions, true) || ($method === 'DELETE' && !in_array($action, ['delete', 'trash'], true))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Product action is not supported for this method.']);
            exit;
        }
        foreach (['id', 'category_id', 'subcategory_id', 'variant_id', 'brand_id'] as $field) {
            $value = $data[$field] ?? ($field === 'id' ? ($_GET['id'] ?? null) : null);
            if ($value === null || $value === '') continue;
            if (!(is_int($value) && $value >= 0 && $value <= 9999999999) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => $field, 'message' => 'Product identifiers must be non-negative integers.']);
                exit;
            }
        }
        $productTextLimits = [
            'title' => 200, 'name' => 200, 'sku' => 128, 'slug' => 200, 'category' => 100,
            'category_name' => 100, 'subcategory' => 100, 'subcategory_name' => 100,
            'fabric' => 100, 'weave' => 100, 'zari_type' => 100, 'pallu_style' => 100,
            'border' => 100, 'blouse_piece' => 100, 'blouse' => 100, 'occasion' => 100,
            'description' => 10000, 'short_description' => 2000, 'status' => 30, 'stock_status' => 30,
            'image' => 255, 'primary_image' => 255,
            'selling_type' => 20, 'reason' => 255, 'movement_type' => 20, 'reference_id' => 100, 'ref' => 100,
        ];
        foreach ($productTextLimits as $field => $maxLength) {
            if (!array_key_exists($field, $data)) continue;
            if (!is_string($data[$field]) || strlen($data[$field]) > $maxLength) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Product field must be bounded plain text.']);
                exit;
            }
        }
        $invalidMediaUrl = static function ($url): bool {
            if (!is_string($url) || strlen($url) > 255) return true;
            $url = trim($url);
            if ($url === '') return false;
            if (preg_match('/[\x00-\x1F\x7F]/', $url) || str_contains($url, '\\')) return true;
            if (preg_match('/^[a-z][a-z0-9+.-]*:/i', $url)) {
                $parts = parse_url($url);
                return !is_array($parts)
                    || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
                    || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']);
            }
            return false;
        };
        foreach (['image', 'primary_image'] as $field) {
            if (array_key_exists($field, $data) && $invalidMediaUrl($data[$field])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_media', 'field' => $field, 'message' => 'Product image URL must be a supported local path or HTTP(S) URL of at most 255 characters.']);
                exit;
            }
        }
        $productAmountFields = ['price', 'mrp', 'retail_price', 'customer_price', 'customer_sale_price', 'sale_price', 'sale_discount', 'wholesale_price', 'wholesale_sale_price', 'reseller_price', 'reseller_sale_price', 'retailer_sale_price', 'full_set_retailer_price', 'full_set_retailer_sale_price', 'full_set_wholesale_price', 'full_set_wholesale_sale_price'];
        $isValidProductAmount = static function (mixed $value): bool {
            if (is_int($value) || is_float($value)) {
                $number = (float)$value;
                return is_finite($number) && $number >= 0 && $number <= 99999999.99
                    && round($number, 2) === $number;
            }
            return is_string($value)
                && preg_match('/^[0-9]{1,8}(?:\\.[0-9]{1,2})?$/D', $value)
                && (float)$value <= 99999999.99;
        };
        foreach ($productAmountFields as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) continue;
            $value = $data[$field];
            if (!$isValidProductAmount($value)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_amount', 'field' => $field, 'message' => 'Product prices must fit the DECIMAL(10,2) range and use at most two decimal places.']);
                exit;
            }
        }
        foreach (['stock_qty', 'adjustment', 'delta'] as $field) {
            if (!array_key_exists($field, $data)) continue;
            $value = $data[$field];
            $pattern = in_array($field, ['adjustment', 'delta'], true) ? '/^-?[0-9]{1,10}$/D' : '/^[0-9]{1,10}$/D';
            if (!(is_int($value) || (is_string($value) && preg_match($pattern, $value))) || !is_finite((float)$value)
                || ($field === 'stock_qty' && ((float)$value < 0 || (float)$value > 1000000000))
                || ($field !== 'stock_qty' && ((float)$value < -1000000000 || (float)$value > 1000000000))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_stock', 'field' => $field, 'message' => 'Stock values must be bounded whole numbers.']);
                exit;
            }
        }
        foreach (['gallery', 'images', 'media', 'videos', 'video', 'embeds', 'embed'] as $field) {
            if (!array_key_exists($field, $data)) continue;
            $rawMedia = $data[$field];
            if (is_string($rawMedia)) {
                if (strlen($rawMedia) > 30000) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_media', 'field' => $field, 'message' => 'Product media list is too large.']);
                    exit;
                }
                $decodedMedia = json_decode($rawMedia, true);
                if (is_array($decodedMedia)) $rawMedia = $decodedMedia;
                else $rawMedia = array_values(array_filter(array_map('trim', explode(',', $rawMedia)), static fn(string $url): bool => $url !== ''));
            }
            if (!is_array($rawMedia) || !array_is_list($rawMedia) || count($rawMedia) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_media', 'field' => $field, 'message' => 'Product media must be a list of at most 100 entries.']);
                exit;
            }
            foreach ($rawMedia as $mediaEntry) {
                $url = is_array($mediaEntry) ? ($mediaEntry['url'] ?? ($mediaEntry['src'] ?? null)) : $mediaEntry;
                if ($invalidMediaUrl($url)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_media', 'field' => $field, 'message' => 'Each media entry must contain a bounded URL string.']);
                    exit;
                }
            }
            $data[$field] = $rawMedia;
        }
        if (array_key_exists('variants', $data)) {
            $rawVariants = $data['variants'];
            if (is_string($rawVariants)) {
                if (strlen($rawVariants) > 500000) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_variants', 'message' => 'Variant data is too large.']);
                    exit;
                }
                $decodedVariants = json_decode($rawVariants, true);
                if (!is_array($decodedVariants)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_variants', 'message' => 'Variants must be a valid list.']);
                    exit;
                }
                $rawVariants = $decodedVariants;
            }
            if (!is_array($rawVariants) || !array_is_list($rawVariants) || count($rawVariants) > 500) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_variants', 'message' => 'Variants must be a list of at most 500 rows.']);
                exit;
            }
            $variantTextLimits = [
                'color' => 50, 'color_name' => 50, 'size' => 50, 'size_name' => 50,
                'sku' => 50, 'hex' => 9, 'hex_code' => 9, 'image' => 255, 'selling_type' => 20,
            ];
            $variantPriceFields = [
                'price', 'retail_price', 'retailer_price', 'wholesale_price', 'reseller_price',
                'retail_sale_price', 'retailer_sale_price', 'wholesale_sale_price', 'reseller_sale_price',
                'customer_price', 'customer_sale_price', 'full_set_retailer_price',
                'full_set_wholesale_price', 'full_set_retailer_sale_price', 'full_set_wholesale_sale_price',
            ];
            foreach ($rawVariants as $variantIndex => $variant) {
                if (!is_array($variant)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_variant', 'index' => $variantIndex, 'message' => 'Each variant must be an object.']);
                    exit;
                }
                if (array_key_exists('id', $variant) && $variant['id'] !== null && $variant['id'] !== '') {
                    $variantId = $variant['id'];
                    if (!(is_int($variantId) && $variantId > 0 && $variantId <= 9999999999)
                        && !(is_string($variantId) && preg_match('/^[1-9][0-9]{0,9}$/D', $variantId))) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'invalid_variant_id', 'index' => $variantIndex, 'message' => 'Variant IDs must be positive integers.']);
                        exit;
                    }
                }
                foreach ($variantTextLimits as $field => $maxLength) {
                    if (!array_key_exists($field, $variant)) continue;
                    if (!is_string($variant[$field]) || strlen($variant[$field]) > $maxLength) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'invalid_variant_field', 'field' => $field, 'index' => $variantIndex, 'message' => 'Variant text fields must be bounded plain text.']);
                        exit;
                    }
                }
                if (isset($variant['selling_type']) && !in_array($variant['selling_type'], ['single_piece', 'full_set'], true)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_variant_field', 'field' => 'selling_type', 'index' => $variantIndex, 'message' => 'Variant selling type is not supported.']);
                    exit;
                }
                foreach (['hex', 'hex_code'] as $field) {
                    if (isset($variant[$field]) && $variant[$field] !== ''
                        && !preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/D', $variant[$field])) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'invalid_variant_field', 'field' => $field, 'index' => $variantIndex, 'message' => 'Variant colour must be a valid hexadecimal colour.']);
                        exit;
                    }
                }
                if (array_key_exists('image', $variant) && $invalidMediaUrl($variant['image'])) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_variant_field', 'field' => 'image', 'index' => $variantIndex, 'message' => 'Variant image URL must be a supported local path or HTTP(S) URL of at most 255 characters.']);
                    exit;
                }
                foreach (['stock_qty', 'stock'] as $field) {
                    if (!array_key_exists($field, $variant)) continue;
                    $value = $variant[$field];
                    if (!(is_int($value) || (is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value)))
                        || (float)$value < 0 || (float)$value > 1000000000) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'invalid_variant_field', 'field' => $field, 'index' => $variantIndex, 'message' => 'Variant stock must be a bounded whole number.']);
                        exit;
                    }
                }
                foreach ($variantPriceFields as $field) {
                    if (!array_key_exists($field, $variant) || $variant[$field] === null || $variant[$field] === '') continue;
                    $value = $variant[$field];
                    if (!$isValidProductAmount($value)) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'invalid_variant_field', 'field' => $field, 'index' => $variantIndex, 'message' => 'Variant prices must fit the DECIMAL(10,2) range and use at most two decimal places.']);
                        exit;
                    }
                }
            }
            $data['variants'] = $rawVariants;
        }
        if (in_array($action, ['bulk_delete', 'bulk_update', 'bulk_update_status'], true)) {
            $rawIds = $data['ids'] ?? null;
            if (is_string($rawIds) && strlen($rawIds) <= 6000 && preg_match('/^[1-9][0-9]{0,9}(?:,[1-9][0-9]{0,9})*$/D', $rawIds)) {
                $ids = explode(',', $rawIds);
            } elseif (is_array($rawIds) && array_is_list($rawIds) && count($rawIds) <= 500) {
                $ids = $rawIds;
            } else {
                $ids = null;
            }
            if ($ids === null || count($ids) < 1 || count($ids) > 500) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Bulk product actions require a list of 1 to 500 IDs.']);
                exit;
            }
            foreach ($ids as $idValue) {
                if (!(is_int($idValue) && $idValue > 0 && $idValue <= 9999999999) && !(is_string($idValue) && preg_match('/^[1-9][0-9]{0,9}$/D', $idValue))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_ids', 'message' => 'Bulk product IDs must be positive integers.']);
                    exit;
                }
            }
            $data['ids'] = $ids;
        }
        foreach (['status', 'stock_status'] as $statusField) {
            if (array_key_exists($statusField, $data) && !in_array($data[$statusField], ['in_stock', 'out_of_stock', 'low_stock', 'active', 'inactive', 'published', 'draft'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $statusField, 'message' => 'Product status is not supported.']);
                exit;
            }
        }
        $productPermissionIntent = match ($action) {
            'create', 'duplicate' => 'create products',
            'update', 'quick_edit', 'bulk_update', 'bulk_update_status' => 'edit products',
            'adjust_stock' => 'adjust stock',
            'delete', 'trash', 'bulk_delete' => 'delete products',
            'toggle_status' => in_array(strtolower((string)($data['status'] ?? '')), ['active', 'published'], true)
                ? 'publish products'
                : 'archive products',
            default => 'edit products',
        };
        dt_api_require_admin($productPermissionIntent);
        dt_api_require_csrf();

        $targetId = (int)($data['id'] ?? ($_GET['id'] ?? 0));

        // Create Product
        if ($action === 'create') {
            $res = ProductCatalog::create($data);
            if ($res['success']) {
                http_response_code(201);
                echo json_encode($res, JSON_PRETTY_PRINT);
            } else {
                http_response_code(400);
                echo json_encode($res, JSON_PRETTY_PRINT);
            }
            exit;
        }

        // Update / Quick Edit Product
        if ($action === 'update' || $action === 'quick_edit') {
            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Product ID is required for update.'], JSON_PRETTY_PRINT);
                exit;
            }
            $res = ProductCatalog::update($targetId, $data);
            if (($res['error'] ?? '') === 'stale_stock_snapshot') {
                http_response_code(409);
            } elseif (($res['error'] ?? '') === 'product_not_found') {
                http_response_code(404);
            } elseif (($res['error'] ?? '') === 'product_lookup_failed') {
                http_response_code(503);
            }
            echo json_encode($res, JSON_PRETTY_PRINT);
            exit;
        }

        // Adjust Stock (Increment / Decrement Delta)
        if ($action === 'adjust_stock') {
            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Product ID is required for stock adjustment.'], JSON_PRETTY_PRINT);
                exit;
            }
            $rawDelta = $data['adjustment'] ?? $data['delta'] ?? null;
            $delta = is_int($rawDelta) || (is_string($rawDelta) && preg_match('/^-?\\d+$/D', $rawDelta))
                ? filter_var($rawDelta, FILTER_VALIDATE_INT)
                : false;
            if ($delta === false || $delta === 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Stock adjustment must be a non-zero whole number.'], JSON_PRETTY_PRINT);
                exit;
            }
            $rawReason = $data['reason'] ?? '';
            if (!is_scalar($rawReason) || strlen((string)$rawReason) > 255) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Stock adjustment reason must be text of 255 characters or fewer.'], JSON_PRETTY_PRINT);
                exit;
            }
            $reason = trim((string)$rawReason);
            $operator = trim((string)($currentUser['name'] ?? ($currentUser['username'] ?? 'Admin')));
            $rawMovementType = $data['movement_type'] ?? '';
            if (!is_string($rawMovementType)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Stock movement type must be text.'], JSON_PRETTY_PRINT);
                exit;
            }
            $movementType = trim($rawMovementType);
            if ($movementType !== '' && !in_array($movementType, ['inward', 'outward', 'adjustment'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Unsupported manual stock movement type.'], JSON_PRETTY_PRINT);
                exit;
            }
            if (($movementType === 'inward' && $delta < 0) || ($movementType === 'outward' && $delta > 0)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Movement type does not match the quantity direction; no stock was changed.'], JSON_PRETTY_PRINT);
                exit;
            }
            if ($movementType === 'adjustment' && $reason === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'adjustment_reason_required', 'message' => 'A verified audit reason is required for stock reconciliation.'], JSON_PRETTY_PRINT);
                exit;
            }
            $rawReceiptUnitCost = $data['receipt_unit_cost'] ?? null;
            $receiptUnitCost = null;
            if ($rawReceiptUnitCost !== null && $rawReceiptUnitCost !== '') {
                if (!is_string($rawReceiptUnitCost) && !is_int($rawReceiptUnitCost) && !is_float($rawReceiptUnitCost)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Receipt unit cost must be a decimal amount.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $rawReceiptUnitCost = trim((string)$rawReceiptUnitCost);
                if ($movementType !== 'inward' || !preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D', $rawReceiptUnitCost)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Receipt unit cost must be a non-negative amount with at most two decimal places and can only be used for inward stock.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $receiptUnitCost = $rawReceiptUnitCost;
            }
            $rawReceiptSupplier = $data['receipt_supplier'] ?? null;
            $receiptSupplier = null;
            if ($rawReceiptSupplier !== null && $rawReceiptSupplier !== '') {
                if (!is_string($rawReceiptSupplier) || $movementType !== 'inward') {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Receipt supplier must be at most 120 characters and can only be used for inward stock.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $receiptSupplier = trim($rawReceiptSupplier);
                $supplierLength = function_exists('mb_strlen')
                    ? mb_strlen($receiptSupplier, 'UTF-8')
                    : preg_match_all('/./us', $receiptSupplier);
                if ($supplierLength === false || $supplierLength > 120) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'Receipt supplier must be at most 120 characters and can only be used for inward stock.'], JSON_PRETTY_PRINT);
                    exit;
                }
                if ($receiptSupplier === '') $receiptSupplier = null;
            }
            $rawReference = $data['reference_id'] ?? ($data['ref'] ?? '');
            if (!is_scalar($rawReference) || strlen((string)$rawReference) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Stock reference must be text of 100 characters or fewer.'], JSON_PRETTY_PRINT);
                exit;
            }
            $ref = trim((string)$rawReference);
            $rawVariantId = $data['variant_id'] ?? null;
            if ($rawVariantId === null || $rawVariantId === '') {
                $variantId = null;
            } elseif ((is_int($rawVariantId) && $rawVariantId > 0 && $rawVariantId <= 9999999999)
                || (is_string($rawVariantId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawVariantId))) {
                $variantId = (int)$rawVariantId;
            } else {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_variant_id', 'message' => 'Variant ID must be a positive integer.'], JSON_PRETTY_PRINT);
                exit;
            }
            $rawIdempotencyKey = $data['idempotency_key'] ?? null;
            if (!is_string($rawIdempotencyKey) || !preg_match('/^[a-fA-F0-9]{64}$/D', trim($rawIdempotencyKey))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'idempotency_key_required', 'message' => 'A valid retry-safe request key is required for manual stock changes.'], JSON_PRETTY_PRINT);
                exit;
            }
            $idempotencyKey = trim($rawIdempotencyKey);
            $res = ProductCatalog::adjustStock($targetId, $delta, $reason, $operator, $variantId, $ref, $movementType, $receiptUnitCost, $idempotencyKey, $receiptSupplier);
            if (($res['error'] ?? '') === 'invalid_movement_direction') {
                http_response_code(400);
            } elseif (($res['error'] ?? '') === 'receipt_cost_schema_unavailable') {
                http_response_code(503);
            } elseif (($res['error'] ?? '') === 'receipt_supplier_schema_unavailable') {
                http_response_code(503);
            } elseif (($res['error'] ?? '') === 'idempotency_schema_unavailable') {
                http_response_code(503);
            } elseif (($res['error'] ?? '') === 'idempotency_key_reused') {
                http_response_code(409);
            }
            echo json_encode($res, JSON_PRETTY_PRINT);
            exit;
        }

        // Duplicate Product
        if ($action === 'duplicate') {
            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Product ID is required for duplication.'], JSON_PRETTY_PRINT);
                exit;
            }
            $res = ProductCatalog::duplicate($targetId);
            echo json_encode($res, JSON_PRETTY_PRINT);
            exit;
        }

        // Delete / Trash Product
        if ($action === 'delete' || $action === 'trash') {
            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Product ID is required for deletion.'], JSON_PRETTY_PRINT);
                exit;
            }
            $ok = ProductCatalog::delete($targetId, true);
            if (!$ok) {
                $reservationBlocked = ProductCatalog::hasPendingInventoryReservation($targetId);
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'error' => $reservationBlocked ? 'product_stock_reserved' : 'product_delete_failed',
                    'id' => $targetId,
                    'message' => $reservationBlocked
                        ? ProductCatalog::PENDING_PRODUCT_DELETE_LOCK_MESSAGE
                        : 'Product could not be deleted. It may no longer exist or storage may be unavailable.'
                ], JSON_PRETTY_PRINT);
                exit;
            }
            echo json_encode(['success' => true, 'id' => $targetId, 'message' => 'Product permanently removed from database.'], JSON_PRETTY_PRINT);
            exit;
        }

        // Bulk Delete Products
        if ($action === 'bulk_delete') {
            $ids = $data['ids'] ?? [];
            if (is_string($ids)) {
                $ids = array_filter(array_map('trim', explode(',', $ids)));
            }
            if (!is_array($ids) || empty($ids)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'List of product IDs required.'], JSON_PRETTY_PRINT);
                exit;
            }
            $count = ProductCatalog::bulkDelete($ids, true);
            if ($count === 0) {
                $reservationBlocked = false;
                foreach ($ids as $candidateId) {
                    if (ProductCatalog::hasPendingInventoryReservation((int)$candidateId)) {
                        $reservationBlocked = true;
                        break;
                    }
                }
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'error' => $reservationBlocked ? 'product_stock_reserved' : 'products_delete_failed',
                    'affected_count' => 0,
                    'message' => $reservationBlocked
                        ? 'No products were deleted. ' . ProductCatalog::PENDING_PRODUCT_DELETE_LOCK_MESSAGE
                        : 'No products were deleted. The selected records may be missing or storage may be unavailable.'
                ], JSON_PRETTY_PRINT);
                exit;
            }
            echo json_encode(['success' => true, 'affected_count' => $count, 'message' => "Permanently deleted {$count} products from database."], JSON_PRETTY_PRINT);
            exit;
        }

        // Bulk Update Products
        if ($action === 'bulk_update' || $action === 'bulk_update_status') {
            if (array_key_exists('stock_qty', $data)) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'bulk_stock_edit_disabled',
                    'message' => 'Bulk absolute stock edits are disabled because they bypass per-product variant validation and inventory movement history. Use Inventory > Stock Adjustment or edit one product at a time.'
                ], JSON_PRETTY_PRINT);
                exit;
            }
            $ids = $data['ids'] ?? [];
            if (is_string($ids)) {
                $ids = array_filter(array_map('trim', explode(',', $ids)));
            }
            if (!is_array($ids) || empty($ids)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'List of product IDs required for bulk update.'], JSON_PRETTY_PRINT);
                exit;
            }
            $count = ProductCatalog::bulkUpdate($ids, $data);
            if ($count < 1) {
                http_response_code(409);
                echo json_encode([
                    'success' => false,
                    'error' => 'products_update_failed',
                    'affected_count' => 0,
                    'message' => 'No products were updated. The selected records may be missing or storage may be unavailable.'
                ], JSON_PRETTY_PRINT);
                exit;
            }
            echo json_encode(['success' => true, 'affected_count' => $count, 'message' => "Bulk action applied to {$count} products."], JSON_PRETTY_PRINT);
            exit;
        }

        // Toggle Status
        if ($action === 'toggle_status') {
            if ($targetId <= 0 || empty($data['status'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Product ID and new status required.'], JSON_PRETTY_PRINT);
                exit;
            }
            $ok = ProductCatalog::updateStatus($targetId, trim($data['status']));
            echo json_encode(['success' => $ok, 'id' => $targetId, 'status' => $data['status']], JSON_PRETTY_PRINT);
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported product action.'], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 2. READ ACTIONS (GET) ──
    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    $sku = isset($_GET['sku']) ? trim($_GET['sku']) : '';
    $category = isset($_GET['category']) ? trim($_GET['category']) : '';
    $fabric = isset($_GET['fabric']) ? trim($_GET['fabric']) : '';
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $minPrice = isset($_GET['min_price']) ? (float)$_GET['min_price'] : 0;
    $maxPrice = isset($_GET['max_price']) ? (float)$_GET['max_price'] : 0;
    $sort = isset($_GET['sort']) ? trim($_GET['sort']) : 'recommended';
    $rawLimit = $_GET['limit'] ?? 50;
    $parsedLimit = (is_int($rawLimit) || (is_string($rawLimit) && preg_match('/^\d+$/D', $rawLimit)))
        ? filter_var($rawLimit, FILTER_VALIDATE_INT)
        : false;
    $limit = $parsedLimit === false ? 50 : max(1, min(100, $parsedLimit));
    $rawOffset = $_GET['offset'] ?? 0;
    $parsedOffset = (is_int($rawOffset) || (is_string($rawOffset) && preg_match('/^\d+$/D', $rawOffset)))
        ? filter_var($rawOffset, FILTER_VALIDATE_INT)
        : false;
    $offset = $parsedOffset === false ? 0 : min(1000000, max(0, $parsedOffset));

    // Single product by ID
    if ($id > 0) {
        $product = ProductCatalog::getById($id);
        if ($product && !$isAdmin && !ProductCatalog::isPublicProduct($product)) $product = null;
        if ($product) {
            // Apply role-based price filtering using centralized resolver
            $priceDisplay = ProductCatalog::getPriceDisplay($product, $userRole);
            
            if (!$priceDisplay['is_purchasable']) {
                http_response_code(403);
                echo json_encode([
                    'success' => false,
                    'message' => 'Full Set products are exclusively available to verified Retailers and Wholesalers.'
                ], JSON_PRETTY_PRINT);
                exit;
            }
            
            $product['price'] = $priceDisplay['effective_price'];
            $product['base_price'] = $priceDisplay['base_price'];
            $product['sale_price'] = $priceDisplay['sale_price'];
            $product['show_sale'] = $priceDisplay['show_sale'];
            $product['price_label'] = $priceDisplay['price_label'];
            $product['effective_price'] = $priceDisplay['effective_price'];
            
            // Hide unauthorized prices according to Master Price Matrix
            $maskRolePrices($product, $userRole, $isAdmin);
            
            // Recommendations are public API output too: apply the same trade
            // visibility and price matrix as the requested product. Returning
            // the raw catalog rows here exposed every role's prices to guests.
            $recommendations = ProductCatalog::getRecommendations($id, 4);
            if (!$isTradeRole) {
                $recommendations = array_values(array_filter($recommendations, static function(array $recommended): bool {
                    return ($recommended['selling_type'] ?? 'single_piece') !== 'full_set';
                }));
            }
            $recommendations = array_map(static function(array $recommended) use ($userRole, $isAdmin, $maskRolePrices): array {
                $recommendedPrice = ProductCatalog::getPriceDisplay($recommended, $userRole);
                $recommended['price'] = $recommendedPrice['effective_price'];
                $recommended['base_price'] = $recommendedPrice['base_price'];
                $recommended['sale_price'] = $recommendedPrice['sale_price'];
                $recommended['show_sale'] = $recommendedPrice['show_sale'];
                $recommended['price_label'] = $recommendedPrice['price_label'];
                $recommended['effective_price'] = $recommendedPrice['effective_price'];
                $recommended['is_purchasable'] = $recommendedPrice['is_purchasable'];
                $maskRolePrices($recommended, $userRole, $isAdmin);
                return $recommended;
            }, $recommendations);
            echo json_encode([
                'success' => true,
                'product' => $product,
                'recommendations' => $recommendations
            ], JSON_PRETTY_PRINT);
            exit;
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Product not found.'], JSON_PRETTY_PRINT);
            exit;
        }
    }

    // Single product by SKU
    if (!empty($sku)) {
        $product = ProductCatalog::getBySku($sku);
        if ($product && !$isAdmin && !ProductCatalog::isPublicProduct($product)) $product = null;
        if ($product) {
            // Apply role-based price filtering using centralized resolver
            $priceDisplay = ProductCatalog::getPriceDisplay($product, $userRole);
            
            if (!$priceDisplay['is_purchasable']) {
                http_response_code(403);
                echo json_encode([
                    'success' => false,
                    'message' => 'Full Set products are exclusively available to verified Retailers and Wholesalers.'
                ], JSON_PRETTY_PRINT);
                exit;
            }
            
            $product['price'] = $priceDisplay['effective_price'];
            $product['base_price'] = $priceDisplay['base_price'];
            $product['sale_price'] = $priceDisplay['sale_price'];
            $product['show_sale'] = $priceDisplay['show_sale'];
            $product['price_label'] = $priceDisplay['price_label'];
            $product['effective_price'] = $priceDisplay['effective_price'];
            
            // Hide unauthorized prices according to Master Price Matrix
            $maskRolePrices($product, $userRole, $isAdmin);
            
            echo json_encode(['success' => true, 'product' => $product], JSON_PRETTY_PRINT);
            exit;
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Product SKU not found.'], JSON_PRETTY_PRINT);
            exit;
        }
    }

    // Query list
    $criteria = [];
    if (!empty($category) && strtolower($category) !== 'all') {
        $criteria['category'] = $category;
    }
    $brandParam = trim((string)($_GET['brand'] ?? ''));
    if (!empty($brandParam) && strtolower($brandParam) !== 'all') {
        $criteria['brand'] = $brandParam;
    }
    if (!empty($fabric)) {
        $criteria['fabric'] = $fabric;
    }
    if (!empty($search)) {
        $criteria['search'] = $search;
    }
    if ($minPrice > 0) {
        $criteria['min_price'] = $minPrice;
    }
    if ($maxPrice > 0) {
        $criteria['max_price'] = $maxPrice;
    }

    $criteria['role'] = $userRole;

    // The default unfiltered listing preserves the catalog's ID order and has
    // no category merchandising rules to apply. Count and fetch only this page,
    // then hydrate side tables for those product IDs. Filtered requests retain
    // the established resolver below until each SQL predicate has parity tests.
    if ($sort === 'recommended' && count($criteria) === 1) {
        $page = ProductCatalog::getUnfilteredPageForRole($userRole, $limit, $offset, $isAdmin);
        $pageProducts = $page['products'];
        echo json_encode([
            'success' => true,
            'count' => count($pageProducts),
            'total_count' => $page['total_count'],
            'limit' => $limit,
            'offset' => $offset,
            'has_more' => ($offset + count($pageProducts)) < $page['total_count'],
            'categories' => ProductCatalog::getCategoriesWithDetails(),
            'products' => $pageProducts
        ], JSON_PRETTY_PRINT);
        exit;
    }

    $products = ProductCatalog::filter($criteria);

    // Completely omit full_set products for non-trade roles (Guest, Customer, Reseller)
    if (!$isTradeRole) {
        $products = array_values(array_filter($products, function($p) {
            return ($p['selling_type'] ?? 'single_piece') !== 'full_set';
        }));
    }

    // Apply role-based price filtering using centralized resolver
    $products = array_map(function($p) use ($userRole, $isAdmin, $maskRolePrices) {
        $priceDisplay = ProductCatalog::getPriceDisplay($p, $userRole);
        
        $p['price'] = $priceDisplay['effective_price'];
        $p['base_price'] = $priceDisplay['base_price'];
        $p['sale_price'] = $priceDisplay['sale_price'];
        $p['show_sale'] = $priceDisplay['show_sale'];
        $p['price_label'] = $priceDisplay['price_label'];
        $p['effective_price'] = $priceDisplay['effective_price'];
        $p['is_purchasable'] = $priceDisplay['is_purchasable'];
        
        $maskRolePrices($p, $userRole, $isAdmin);
        
        return $p;
    }, $products);

    // Apply category merchandising preferences to public category listings.
    // Admin lists retain hidden products so operators can still manage them.
    if (!$isAdmin && !empty($category) && strtolower($category) !== 'all' && Database::getConnection() !== null && !Database::isMockMode()) {
        try {
            $categoryLookupId = ctype_digit($category) ? (int)$category : 0;
            $categoryRow = Database::fetchOne(
                'SELECT id FROM categories WHERE (id = ? AND ? > 0) OR slug = ? OR name = ? LIMIT 1',
                [$categoryLookupId, $categoryLookupId, $category, $category]
            );
            if ($categoryRow) {
                $categoryIdForMerch = (int)$categoryRow['id'];
                $merchStmt = Database::getConnection()->prepare('SELECT value FROM settings WHERE key_name = ? LIMIT 1');
                $merchStmt->execute(['merchandising_order_category_' . $categoryIdForMerch]);
                $merchItems = json_decode((string)$merchStmt->fetchColumn(), true);
                if (is_array($merchItems)) {
                    $merchByProductId = [];
                    foreach ($merchItems as $merchItem) {
                        if (!is_array($merchItem)) {
                            continue;
                        }
                        $merchProductId = (int)($merchItem['product_id'] ?? 0);
                        if ($merchProductId > 0) {
                            $merchByProductId[$merchProductId] = [
                                'position' => max(1, (int)($merchItem['position'] ?? PHP_INT_MAX)),
                                'pinned' => !empty($merchItem['pinned']),
                                'hidden' => !empty($merchItem['hidden']),
                            ];
                        }
                    }
                    $products = array_values(array_filter($products, static function(array $product) use ($merchByProductId): bool {
                        $preference = $merchByProductId[(int)($product['id'] ?? 0)] ?? null;
                        return !$preference || !$preference['hidden'];
                    }));
                    if ($sort === 'recommended' && $merchByProductId) {
                        $originalPositions = [];
                        foreach ($products as $position => $product) {
                            $originalPositions[(int)($product['id'] ?? 0)] = $position;
                        }
                        usort($products, static function(array $a, array $b) use ($merchByProductId, $originalPositions): int {
                            $aPreference = $merchByProductId[(int)($a['id'] ?? 0)] ?? [];
                            $bPreference = $merchByProductId[(int)($b['id'] ?? 0)] ?? [];
                            return ((int)!empty($bPreference['pinned']) <=> (int)!empty($aPreference['pinned']))
                                ?: ((int)($aPreference['position'] ?? PHP_INT_MAX) <=> (int)($bPreference['position'] ?? PHP_INT_MAX))
                                ?: (($originalPositions[(int)($a['id'] ?? 0)] ?? PHP_INT_MAX) <=> ($originalPositions[(int)($b['id'] ?? 0)] ?? PHP_INT_MAX));
                        });
                    }
                }
            }
        } catch (\Throwable $e) {
            // Merchandising is optional; keep the normal category response on failure.
        }
    }

    // Apply sorting
    if ($sort === 'price_asc') {
        usort($products, fn($a, $b) => (float)($a['effective_price'] ?? 0) <=> (float)($b['effective_price'] ?? 0));
    } elseif ($sort === 'price_desc') {
        usort($products, fn($a, $b) => (float)($b['effective_price'] ?? 0) <=> (float)($a['effective_price'] ?? 0));
    } elseif ($sort === 'discount') {
        usort($products, fn($a, $b) => ($b['discount'] ?? 0) <=> ($a['discount'] ?? 0));
    } elseif ($sort === 'newest') {
        usort($products, fn($a, $b) => $b['id'] <=> $a['id']);
    }

    $totalCount = count($products);
    $products = array_slice($products, $offset, $limit);

    echo json_encode([
        'success' => true,
        'count' => count($products),
        'total_count' => $totalCount,
        'limit' => $limit,
        'offset' => $offset,
        'has_more' => ($offset + count($products)) < $totalCount,
        'categories' => ProductCatalog::getCategoriesWithDetails(),
        'products' => $products
    ], JSON_PRETTY_PRINT);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Product request could not be completed. Please try again shortly.'
    ], JSON_PRETTY_PRINT);
}

