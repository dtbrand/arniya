<?php
/**
 * api/variants.php — High-Performance Product Variants REST API & Real Database CRUD Engine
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

use DTBrand\Database;
use DTBrand\ProductCatalog;

final class DtVariantStockApiException extends RuntimeException
{
    public readonly string $safeMessage;

    public function __construct(
        public readonly string $apiError,
        string $message,
        public readonly int $httpStatus
    ) {
        $this->safeMessage = $message;
        parent::__construct($message);
    }
}

try {
    // ── 1. WRITE ACTIONS (POST / PUT / DELETE) ──
    if ($method === 'POST' || $method === 'PUT' || $method === 'DELETE') {
        $rawInput = file_get_contents('php://input');
        $decodedInput = json_decode($rawInput, true);
        $jsonData = is_array($decodedInput) ? $decodedInput : [];
        $data = !empty($jsonData) ? $jsonData : $_POST;

        $rawAction = $data['action'] ?? ($_GET['action'] ?? ($method === 'DELETE' ? 'delete' : 'save'));
        if (!is_string($rawAction) || strlen($rawAction) > 30) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
            exit;
        }
        $action = trim($rawAction);
        if (!in_array($action, ['delete', 'create', 'save', 'generate_matrix', 'bulk_update'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Variant action is not supported.']);
            exit;
        }
        $idFields = ['id', 'product_id', 'color_id', 'size_id'];
        foreach ($idFields as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) continue;
            $value = $data[$field];
            if (!(is_int($value) && $value >= 0 && $value <= 9999999999) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => $field, 'message' => 'Variant identifiers must be non-negative integers.']);
                exit;
            }
        }
        $textLimits = ['sku' => 100, 'color_name' => 100, 'size_name' => 100, 'image' => 2048, 'status' => 20];
        foreach ($textLimits as $field => $maxLength) {
            if (!array_key_exists($field, $data)) continue;
            if (!is_string($data[$field]) || strlen($data[$field]) > $maxLength) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Variant field must be bounded plain text.']);
                exit;
            }
        }
        if (array_key_exists('status', $data) && !in_array($data['status'], ['active', 'inactive'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => 'status', 'message' => 'Variant status must be active or inactive.']);
            exit;
        }
        $isValidVariantAmount = static function (mixed $value): bool {
            if (is_int($value) || is_float($value)) {
                $number = (float)$value;
                return is_finite($number) && $number >= 0 && $number <= 99999999.99
                    && round($number, 2) === $number;
            }
            return is_string($value)
                && preg_match('/^[0-9]{1,8}(?:\\.[0-9]{1,2})?$/D', $value)
                && (float)$value <= 99999999.99;
        };
        $decimalFields = ['price', 'mrp', 'wholesale_price', 'reseller_price', 'base_price', 'base_mrp', 'base_wholesale_price', 'base_reseller_price'];
        foreach ($decimalFields as $field) {
            if (!array_key_exists($field, $data)) continue;
            $value = $data[$field];
            if (!$isValidVariantAmount($value)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_amount', 'field' => $field, 'message' => 'Variant prices must fit the DECIMAL(10,2) range and use at most two decimal places.']);
                exit;
            }
        }
        foreach (['stock_qty', 'base_stock'] as $field) {
            if (!array_key_exists($field, $data)) continue;
            $value = $data[$field];
            if (!((is_int($value) || (is_string($value) && preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $value)))
                && (int)$value >= 0 && (int)$value <= 1000000000)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_stock', 'field' => $field, 'message' => 'Stock must be a non-negative integer.']);
                exit;
            }
        }
        if ($action === 'generate_matrix') {
            foreach (['color_ids', 'size_ids'] as $field) {
                if (!array_key_exists($field, $data)) continue;
                $ids = $data[$field];
                if (!is_array($ids) || !array_is_list($ids) || count($ids) > 100) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_matrix', 'field' => $field, 'message' => 'Matrix selectors must be lists of at most 100 IDs.']);
                    exit;
                }
                foreach ($ids as $idValue) {
                    if (!(is_int($idValue) && $idValue > 0 && $idValue <= 9999999999) && !(is_string($idValue) && preg_match('/^[1-9][0-9]{0,9}$/D', $idValue))) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'invalid_matrix', 'field' => $field, 'message' => 'Matrix selectors must contain positive integer IDs.']);
                        exit;
                    }
                }
            }
            $colorCount = count($data['color_ids'] ?? []) ?: 1;
            $sizeCount = count($data['size_ids'] ?? []) ?: 1;
            if ($colorCount * $sizeCount > 500) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'matrix_too_large', 'message' => 'A variant matrix may create at most 500 combinations.']);
                exit;
            }
        }
        if ($action === 'bulk_update') {
            $updates = $data['variants'] ?? null;
            if (!is_array($updates) || !array_is_list($updates) || count($updates) > 500) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_variants', 'message' => 'Bulk updates must be a list of at most 500 variants.']);
                exit;
            }
            $seenBulkIds = [];
            foreach ($updates as $update) {
                if (!is_array($update) || !isset($update['id'])
                    || (!(is_int($update['id']) && $update['id'] > 0 && $update['id'] <= 9999999999) && !(is_string($update['id']) && preg_match('/^[1-9][0-9]{0,9}$/D', $update['id'])))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_variants', 'message' => 'Each bulk update must include a positive variant ID.']);
                    exit;
                }
                $bulkIdKey = (string)$update['id'];
                if (isset($seenBulkIds[$bulkIdKey])) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'duplicate_variant_id', 'message' => 'A variant can appear only once in a bulk update.']);
                    exit;
                }
                $seenBulkIds[$bulkIdKey] = true;
                foreach (['price', 'mrp'] as $field) {
                    if (array_key_exists($field, $update) && !$isValidVariantAmount($update[$field])) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'invalid_variants', 'field' => $field, 'message' => 'Bulk prices must fit the DECIMAL(10,2) range and use at most two decimal places.']);
                        exit;
                    }
                }
                if (array_key_exists('stock_qty', $update) && (!((is_int($update['stock_qty']) || (is_string($update['stock_qty']) && preg_match('/^(?:0|[1-9][0-9]{0,9})$/D', $update['stock_qty']))) && (int)$update['stock_qty'] >= 0 && (int)$update['stock_qty'] <= 1000000000))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_variants', 'field' => 'stock_qty', 'message' => 'Bulk stock must be a non-negative integer.']);
                    exit;
                }
            }
        }
        $variantStockChangeRequested = match ($action) {
            'generate_matrix' => (int)($data['base_stock'] ?? 10) > 0,
            'create' => (int)($data['stock_qty'] ?? 10) > 0,
            'save' => (int)($data['id'] ?? 0) > 0
                ? array_key_exists('stock_qty', $data)
                : (int)($data['stock_qty'] ?? 10) > 0,
            'bulk_update' => count(array_filter(
                $data['variants'],
                static fn(array $variant): bool => array_key_exists('stock_qty', $variant)
            )) > 0,
            default => false,
        };
        $rawVariantStockKey = $data['idempotency_key'] ?? null;
        if ($rawVariantStockKey !== null
            && (!is_string($rawVariantStockKey) || !preg_match('/^[a-fA-F0-9]{64}$/D', trim($rawVariantStockKey)))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_idempotency_key', 'message' => 'Variant stock retry keys must be 64-character hexadecimal values.']);
            exit;
        }
        if ($variantStockChangeRequested && $rawVariantStockKey === null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'idempotency_key_required', 'message' => 'A retry-safe request key is required whenever a variant action can change stock.']);
            exit;
        }
        $variantStockRequestKey = is_string($rawVariantStockKey) ? trim($rawVariantStockKey) : '';
        $variantStockMovementKey = static function (string $scope) use ($variantStockRequestKey): string {
            return hash('sha256', $variantStockRequestKey . "\0" . $scope);
        };
        $applyVariantStockMovement = static function (
            int $productId,
            int $delta,
            string $reason,
            int $variantId,
            string $reference,
            string $movementType,
            string $scope
        ) use ($variantStockMovementKey): array {
            $result = ProductCatalog::adjustStock(
                $productId,
                $delta,
                $reason,
                'Admin',
                $variantId,
                $reference,
                $movementType,
                null,
                $variantStockMovementKey($scope)
            );
            if (empty($result['success'])) {
                $error = (string)($result['error'] ?? 'stock_adjustment_failed');
                $status = $error === 'idempotency_schema_unavailable' ? 503 : 409;
                throw new DtVariantStockApiException(
                    $error,
                    (string)($result['message'] ?? 'Variant stock could not be updated.'),
                    $status
                );
            }
            return $result;
        };
        if ($action === 'delete') {
            $deleteId = $data['id'] ?? ($_GET['id'] ?? null);
            if (!(is_int($deleteId) && $deleteId > 0 && $deleteId <= 9999999999) && !(is_string($deleteId) && preg_match('/^[1-9][0-9]{0,9}$/D', $deleteId))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => 'id', 'message' => 'A positive variant ID is required.']);
                exit;
            }
        }
        $permissionIntent = match ($action) {
            'delete' => 'delete product variants',
            'create' => 'create product variants',
            'save' => !empty($data['id']) ? 'edit product variants' : 'create product variants',
            'generate_matrix' => 'edit product variants',
            'bulk_update' => 'edit product variants',
            default => 'edit product variants',
        };
        dt_api_require_admin($permissionIntent);
        if ($variantStockChangeRequested) {
            dt_api_require_module_permission('inventory', 'adjust_stock', 'change product variant stock');
        }
        dt_api_require_csrf();
        $pdo = Database::getConnection();

        if ($pdo === null && !Database::isMockMode()) {
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'error' => 'Database connection unavailable'
            ]);
            exit;
        }

        // ── ACTION: GENERATE MATRIX (Colors x Sizes) ──
        if ($action === 'generate_matrix') {
            $productId = (int)($data['product_id'] ?? 0);
            $colorIds = is_array($data['color_ids'] ?? null) ? $data['color_ids'] : [];
            $sizeIds = is_array($data['size_ids'] ?? null) ? $data['size_ids'] : [];
            $basePrice = (float)($data['base_price'] ?? 0);
            $baseMrp = (float)($data['base_mrp'] ?? ($basePrice * 1.5));
            $baseStock = (int)($data['base_stock'] ?? 10);
            $baseWholesale = (float)($data['base_wholesale_price'] ?? ($basePrice * 0.85));
            $baseReseller = (float)($data['base_reseller_price'] ?? ($basePrice * 0.90));

            if ($productId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Invalid product_id']);
                exit;
            }

            if (empty($colorIds)) $colorIds = [null];
            if (empty($sizeIds)) $sizeIds = [null];

            $createdCount = 0;
            $colorsLookup = [];
            $sizesLookup = [];

            if ($pdo !== null) {
                $ownsTransaction = !$pdo->inTransaction();
                try {
                if ($ownsTransaction) $pdo->beginTransaction();
                $cRows = $pdo->query("SELECT id, name FROM product_colors")->fetchAll();
                foreach ($cRows as $r) $colorsLookup[$r['id']] = $r['name'];

                $sRows = $pdo->query("SELECT id, name FROM product_sizes")->fetchAll();
                foreach ($sRows as $r) $sizesLookup[$r['id']] = $r['name'];

                $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
                $productStmt = $pdo->prepare('SELECT sku FROM products WHERE id = ? LIMIT 1' . $lock);
                $productStmt->execute([$productId]);
                $pRow = $productStmt->fetch(PDO::FETCH_ASSOC);
                if (!$pRow) throw new RuntimeException('Product not found.');
                if (ProductCatalog::hasPendingFullSetReservation($productId)) {
                    throw new RuntimeException(ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE);
                }
                $baseSku = $pRow['sku'] ?? 'PROD' . $productId;

                $stmt = $pdo->prepare("
                    INSERT INTO product_variants 
                    (product_id, color_id, color_name, size_id, size_name, sku, stock_qty, mrp, price, wholesale_price, reseller_price, status)
                    VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, 'active')
                    ON DUPLICATE KEY UPDATE 
                    price = VALUES(price), mrp = VALUES(mrp), status = 'active'
                ");

                foreach ($colorIds as $cId) {
                    foreach ($sizeIds as $sId) {
                        $cName = $cId ? ($colorsLookup[$cId] ?? null) : null;
                        $sName = $sId ? ($sizesLookup[$sId] ?? null) : null;
                        $vSku = ProductCatalog::buildVariantSku(
                            $productId,
                            (string)$baseSku,
                            $cId ? (int)$cId : null,
                            (string)($cName ?? ''),
                            $sId ? (int)$sId : null,
                            (string)($sName ?? '')
                        );

                        $stmt->execute([
                            $productId,
                            $cId ?: null,
                            $cName,
                            $sId ?: null,
                            $sName,
                            $vSku,
                            $baseMrp,
                            $basePrice,
                            $baseWholesale,
                            $baseReseller
                        ]);
                        if ($stmt->rowCount() === 1) {
                            $newVariantId = (int)$pdo->lastInsertId();
                            if ($newVariantId > 0 && $baseStock > 0) {
                                $applyVariantStockMovement($productId, $baseStock, 'Variant matrix created', $newVariantId, 'VARIANT-MATRIX-' . $newVariantId, 'inward', 'matrix:' . $productId . ':' . $newVariantId);
                            }
                            $createdCount++;
                        }
                    }
                }
                if ($ownsTransaction) $pdo->commit();
                } catch (Throwable $e) {
                    if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                    error_log('[Variant matrix generation] ' . $e->getMessage());
                    if ($e instanceof DtVariantStockApiException) {
                        http_response_code($e->httpStatus);
                        echo json_encode(['success' => false, 'error' => $e->apiError, 'message' => $e->safeMessage]);
                        exit;
                    }
                    http_response_code(409);
                    $isVariantSetLocked = $e->getMessage() === ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE;
                    $message = $isVariantSetLocked
                        ? ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE
                        : 'Variant matrix generation failed. No changes were saved.';
                    echo json_encode(['success' => false, 'error' => 'matrix_generation_failed', 'message' => $message]);
                    exit;
                }
            }

            echo json_encode([
                'success' => true,
                'message' => "Added {$createdCount} new variant(s). Existing stock balances were preserved.",
                'count' => $createdCount
            ]);
            exit;
        }

        // ── ACTION: SAVE / CREATE SINGLE VARIANT ──
        if ($action === 'create' || $action === 'save') {
            $id = (int)($data['id'] ?? 0);
            $productId = (int)($data['product_id'] ?? 0);
            $colorId = !empty($data['color_id']) ? (int)$data['color_id'] : null;
            $colorName = trim($data['color_name'] ?? '');
            $sizeId = !empty($data['size_id']) ? (int)$data['size_id'] : null;
            $sizeName = trim($data['size_name'] ?? '');
            $sku = trim($data['sku'] ?? '');
            $stockQty = array_key_exists('stock_qty', $data)
                ? (int)$data['stock_qty']
                : ($id > 0 ? null : 10);
            $price = (float)($data['price'] ?? 0);
            $mrp = (float)($data['mrp'] ?? 0);
            $wholesalePrice = (float)($data['wholesale_price'] ?? 0);
            $resellerPrice = (float)($data['reseller_price'] ?? 0);
            $image = trim($data['image'] ?? '');
            $status = in_array($data['status'] ?? 'active', ['active', 'inactive']) ? $data['status'] : 'active';

            if ($productId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Valid product_id is required']);
                exit;
            }

            if ($pdo === null) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'database_unavailable']);
                exit;
            }

            $ownsTransaction = !$pdo->inTransaction();
            try {
                if ($ownsTransaction) $pdo->beginTransaction();
                $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
                $productStmt = $pdo->prepare('SELECT id, sku FROM products WHERE id = ? LIMIT 1' . $lock);
                $productStmt->execute([$productId]);
                $parentProduct = $productStmt->fetch(PDO::FETCH_ASSOC);
                if (!$parentProduct) throw new RuntimeException('Product not found.');

                if ($id > 0) {
                    $existingStmt = $pdo->prepare('SELECT id, product_id, sku, stock_qty, color_name, size_name, status FROM product_variants WHERE id = ? LIMIT 1' . $lock);
                    $existingStmt->execute([$id]);
                    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
                    if (!$existing || (int)$existing['product_id'] !== $productId) {
                        throw new RuntimeException('Variant does not belong to the selected product.');
                    }
                    if (ProductCatalog::hasPendingFullSetReservation($productId)) {
                        $wasActive = strtolower(trim((string)($existing['status'] ?? 'active'))) === 'active';
                        $willBeActive = $status === 'active';
                        $oldPair = strtolower(trim((string)($existing['color_name'] ?? '')) . '|' . trim((string)($existing['size_name'] ?? '')));
                        $newPair = strtolower($colorName . '|' . $sizeName);
                        if ($wasActive !== $willBeActive || ($wasActive && $oldPair !== $newPair)) {
                            throw new RuntimeException(ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE);
                        }
                    }
                    $stockDelta = $stockQty !== null ? $stockQty - (int)($existing['stock_qty'] ?? 0) : 0;
                    if ($stockDelta !== 0) {
                        $applyVariantStockMovement($productId, $stockDelta, 'Variant admin edit', $id, 'VARIANT-EDIT-' . $id, 'adjustment', 'save:' . $id);
                    }
                    $stmt = $pdo->prepare("UPDATE product_variants
                        SET color_id = ?, color_name = ?, size_id = ?, size_name = ?, sku = ?,
                            mrp = ?, price = ?, wholesale_price = ?, reseller_price = ?, image = ?, status = ?
                        WHERE id = ? AND product_id = ?");
                    $stmt->execute([$colorId, $colorName, $sizeId, $sizeName, $sku, $mrp, $price, $wholesalePrice, $resellerPrice, $image, $status, $id, $productId]);
                } else {
                    if ($status === 'active' && ProductCatalog::hasPendingFullSetReservation($productId)) {
                        throw new RuntimeException(ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE);
                    }
                    if ($sku === '') {
                        $sku = ProductCatalog::buildVariantSku(
                            $productId,
                            (string)($parentProduct['sku'] ?? ''),
                            $colorId,
                            $colorName,
                            $sizeId,
                            $sizeName
                        );
                    }
                    $stmt = $pdo->prepare("INSERT INTO product_variants
                        (product_id, color_id, color_name, size_id, size_name, sku, stock_qty, mrp, price, wholesale_price, reseller_price, image, status)
                        VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$productId, $colorId, $colorName, $sizeId, $sizeName, $sku, $mrp, $price, $wholesalePrice, $resellerPrice, $image, $status]);
                    $id = (int)$pdo->lastInsertId();
                    if ($stockQty !== null && $stockQty > 0) {
                        $applyVariantStockMovement($productId, $stockQty, 'Variant created', $id, 'VARIANT-CREATE-' . $id, 'inward', 'create:' . $id);
                    }
                }
                if ($ownsTransaction) $pdo->commit();
                ProductCatalog::invalidateCache();
                echo json_encode(['success' => true, 'message' => 'Variant saved successfully', 'variant_id' => $id]);
            } catch (Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                error_log('[Variant save] ' . $e->getMessage());
                if ($e instanceof DtVariantStockApiException) {
                    http_response_code($e->httpStatus);
                    echo json_encode(['success' => false, 'error' => $e->apiError, 'message' => $e->safeMessage]);
                    exit;
                }
                http_response_code(409);
                $isVariantSetLocked = $e->getMessage() === ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE;
                $message = $isVariantSetLocked
                    ? ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE
                    : 'Variant could not be saved. Check the selected product, SKU, and stock, then retry.';
                echo json_encode(['success' => false, 'error' => 'variant_save_failed', 'message' => $message]);
            }
            exit;
        }

        // ── ACTION: DELETE VARIANT ──
        if ($action === 'delete' || $method === 'DELETE') {
            $id = (int)($data['id'] ?? ($_GET['id'] ?? 0));
            $result = ProductCatalog::deleteVariantSafely($id);
            if (empty($result['success'])) http_response_code(409);
            echo json_encode($result);
            exit;
        }

        // ── ACTION: BULK STOCK / PRICE UPDATE ──
        if ($action === 'bulk_update') {
            $updates = is_array($data['variants'] ?? null) ? $data['variants'] : [];
            $updated = 0;
            if ($pdo === null) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'database_unavailable']);
                exit;
            }
            $ownsTransaction = !$pdo->inTransaction();
            try {
                if ($ownsTransaction) $pdo->beginTransaction();
                $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
                $find = $pdo->prepare('SELECT id, product_id, sku, stock_qty, price, mrp FROM product_variants WHERE id = ? LIMIT 1');
                $lockProduct = $pdo->prepare('SELECT id FROM products WHERE id = ? LIMIT 1' . $lock);
                $lockVariant = $pdo->prepare('SELECT id, product_id, sku, stock_qty, price, mrp FROM product_variants WHERE id = ? LIMIT 1' . $lock);
                $savePrices = $pdo->prepare('UPDATE product_variants SET price = ?, mrp = ? WHERE id = ?');
                foreach ($updates as $u) {
                    $vId = (int)$u['id'];
                    $find->execute([$vId]);
                    $current = $find->fetch(PDO::FETCH_ASSOC);
                    if (!$current) throw new RuntimeException('Variant #' . $vId . ' no longer exists; nothing was saved.');
                    $lockProduct->execute([(int)$current['product_id']]);
                    if (!$lockProduct->fetchColumn()) throw new RuntimeException('Parent product for variant #' . $vId . ' no longer exists.');
                    $lockVariant->execute([$vId]);
                    $current = $lockVariant->fetch(PDO::FETCH_ASSOC);
                    if (!$current) throw new RuntimeException('Variant #' . $vId . ' changed during this update; retry the operation.');
                    if (array_key_exists('stock_qty', $u)) {
                        $stockDelta = (int)$u['stock_qty'] - (int)($current['stock_qty'] ?? 0);
                        if ($stockDelta !== 0) {
                            $applyVariantStockMovement((int)$current['product_id'], $stockDelta, 'Bulk variant edit', $vId, 'VARIANT-BULK-' . $vId, 'adjustment', 'bulk:' . $vId);
                        }
                    }
                    $price = array_key_exists('price', $u) ? (float)$u['price'] : (float)($current['price'] ?? 0);
                    $mrp = array_key_exists('mrp', $u) ? (float)$u['mrp'] : (float)($current['mrp'] ?? 0);
                    $savePrices->execute([$price, $mrp, $vId]);
                    $updated++;
                }
                if ($ownsTransaction) $pdo->commit();
                ProductCatalog::invalidateCache();
                echo json_encode(['success' => true, 'message' => "Updated {$updated} variants in bulk", 'updated' => $updated]);
            } catch (Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                error_log('[Variant bulk update] ' . $e->getMessage());
                if ($e instanceof DtVariantStockApiException) {
                    http_response_code($e->httpStatus);
                    echo json_encode(['success' => false, 'error' => $e->apiError, 'message' => $e->safeMessage, 'updated' => 0]);
                    exit;
                }
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'bulk_update_failed', 'message' => 'The bulk update failed. No variant changes were saved.', 'updated' => 0]);
            }
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported product variant action.']);
        exit;
    }

    // ── 2. READ ACTION (GET) ──
    $getAction = $_GET['action'] ?? '';
    if (!is_string($getAction) || strlen($getAction) > 20 || !in_array($getAction, ['', 'export'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Variant read action is not supported.']);
        exit;
    }
    if ($getAction === 'export') {
        $rawIds = $_GET['ids'] ?? '';
        if (!is_string($rawIds) || strlen($rawIds) > 60000 || !preg_match('/^[1-9][0-9]{0,9}(?:,[1-9][0-9]{0,9})*$/D', $rawIds)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_selection', 'message' => 'Variant selection must be a comma-separated list of IDs.']);
            exit;
        }
        dt_api_require_admin('export product variants');
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'variant_data_unavailable']);
            exit;
        }
        $ids = array_values(array_unique(array_map('intval', explode(',', $rawIds))));
        if (!$ids || count($ids) > 5000) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'invalid_selection', 'message' => 'Select between 1 and 5,000 variants to export.']);
            exit;
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT v.id, v.sku, v.color_name, v.size_name, v.stock_qty, v.mrp, v.price, p.title AS product_title FROM product_variants v LEFT JOIN products p ON p.id = v.product_id WHERE v.id IN ({$placeholders}) ORDER BY v.id ASC");
        $stmt->execute($ids);
        $variants = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        if (count($variants) !== count($ids)) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'selected_variants_missing', 'message' => 'One or more selected variants could not be found; no partial export was generated.']);
            exit;
        }
        $safeCsvText = static function ($value): string {
            $text = (string)$value;
            if (preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $text)) return "'" . $text;
            return $text;
        };
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="dt-product-variants-' . date('Ymd-Hi') . '.csv"');
        $output = fopen('php://output', 'w');
        fputs($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Variant ID', 'Product', 'SKU', 'Color', 'Size', 'Stock', 'MRP (INR)', 'Price (INR)']);
        foreach ($variants as $variant) {
            fputcsv($output, [
                (int)$variant['id'], $safeCsvText($variant['product_title'] ?? ''),
                $safeCsvText($variant['sku'] ?? ''), $safeCsvText($variant['color_name'] ?? ''),
                $safeCsvText($variant['size_name'] ?? ''), (int)$variant['stock_qty'],
                number_format((float)$variant['mrp'], 2, '.', ''), number_format((float)$variant['price'], 2, '.', ''),
            ]);
        }
        fclose($output);
        exit;
    }

    foreach (['product_id', 'id'] as $key) {
        if (!array_key_exists($key, $_GET)) continue;
        $value = $_GET[$key];
        if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_product_id', 'message' => 'Product ID must be a non-negative integer.']);
            exit;
        }
    }
    $productId = isset($_GET['product_id']) ? (int)$_GET['product_id'] : (isset($_GET['id']) ? (int)$_GET['id'] : 0);
    $pdo = Database::getConnection();

    if ($pdo !== null && !Database::isMockMode()) {
        if ($productId > 0) {
            $stmt = $pdo->prepare("
                SELECT v.*, c.hex_code as color_hex, s.sort_order as size_sort
                FROM product_variants v
                LEFT JOIN product_colors c ON v.color_id = c.id
                LEFT JOIN product_sizes s ON v.size_id = s.id
                WHERE v.product_id = ?
                ORDER BY v.id ASC
            ");
            $stmt->execute([$productId]);
            $variants = $stmt->fetchAll() ?: [];
        } else {
            $stmt = $pdo->query("
                SELECT v.*, p.title as product_title, c.hex_code as color_hex
                FROM product_variants v
                LEFT JOIN products p ON v.product_id = p.id
                LEFT JOIN product_colors c ON v.color_id = c.id
                ORDER BY v.product_id DESC, v.id ASC
                LIMIT 100
            ");
            $variants = $stmt->fetchAll() ?: [];
        }
    } else {
        $variants = [];
    }

    echo json_encode([
        'success' => true,
        'count' => count($variants),
        'variants' => $variants
    ], JSON_PRETTY_PRINT);
    exit;

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Variant request could not be completed. Please try again shortly.'
    ]);
    exit;
}
