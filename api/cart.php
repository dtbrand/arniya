<?php
/**
 * api/cart.php — Server-Side Cart Calculation & Lot Validation API
 * Master Specification V2: Section 44 (Cart Audit)
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/PricingCalculator.php';
require_once __DIR__ . '/../src/DiscountEngine.php';
require_once __DIR__ . '/../src/CartManager.php';
require_once __DIR__ . '/../src/WishlistManager.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\ProductCatalog;
use DTBrand\PricingCalculator;
use DTBrand\DiscountEngine;
use DTBrand\CartManager;
use DTBrand\WishlistManager;
use DTBrand\Database;
use DTBrand\Auth;

try {
    $rawInput = file_get_contents('php://input');
    $jsonData = json_decode($rawInput, true);
    $data = is_array($jsonData) ? $jsonData : (!empty($_POST) ? $_POST : $_GET);
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $rawAction = $data['action'] ?? ($_GET['action'] ?? ($method === 'GET' ? 'view' : 'recalculate'));
    if (!is_string($rawAction) || strlen($rawAction) > 30) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Cart action must be bounded plain text.']);
        exit;
    }
    $action = strtolower(trim($rawAction));
    foreach (['csrf_token', '_csrf', 'user_type', 'coupon', 'coupon_code', 'color', 'size', 'lot_type'] as $field) {
        if (array_key_exists($field, $data) && (!is_string($data[$field]) || strlen($data[$field]) > 200)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Cart field must be bounded plain text.']);
            exit;
        }
    }
    $isCartId = static fn($value): bool => (is_int($value) && $value >= 0)
        || (is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value));
    $validateCartItem = static function ($item) use ($isCartId): bool {
        if (!is_array($item)) return false;
        foreach (['id', 'product_id', 'variant_id'] as $field) {
            if (array_key_exists($field, $item) && $item[$field] !== null && $item[$field] !== '' && !$isCartId($item[$field])) return false;
        }
        foreach (['color' => 100, 'size' => 100, 'lot_type' => 30, 'selling_type' => 30] as $field => $maxLength) {
            if (array_key_exists($field, $item) && (!is_string($item[$field]) || strlen($item[$field]) > $maxLength)) return false;
        }
        foreach (['qty', 'quantity'] as $field) {
            if (array_key_exists($field, $item) && !($isCartId($item[$field]) && (int)$item[$field] <= 1000000)) return false;
        }
        return true;
    };
    $rawItems = $data['items'] ?? ($data['cart'] ?? null);
    if (in_array($action, ['sync', 'save', 'merge', 'recalculate'], true) && $rawItems !== null) {
        if (!is_array($rawItems) || count($rawItems) > 100) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_cart', 'message' => 'Cart items must be a list of at most 100 items.']);
            exit;
        }
        foreach ($rawItems as $item) {
            if (!$validateCartItem($item)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_cart_item', 'message' => 'Each cart item must contain valid IDs, quantities, and bounded text fields.']);
                exit;
            }
        }
    }
    if (in_array($action, ['add', 'update', 'remove'], true)) {
        $item = $action === 'add' || $action === 'update' ? ($data['item'] ?? $data) : $data;
        if (!$validateCartItem($item)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_cart_item', 'message' => 'Cart item must contain valid IDs, quantities, and bounded text fields.']);
            exit;
        }
    }

    // Session-Authoritative Role Resolution (Section 14 & 33: Never trust client-submitted role)
    Auth::initSession();
    $sessionId = session_id();
    $currentUser = Auth::getCurrentUser() ?? ($_SESSION['user'] ?? null);
    $authUserId = !empty($currentUser['id']) ? (int)$currentUser['id'] : 0;
    $rawUserType = strtolower(trim((string)($data['user_type'] ?? '')));
    if (!empty($_SESSION['admin_logged_in'])) {
        $userType = in_array($rawUserType, ['wholesale', 'retailer', 'reseller', 'customer'], true) ? $rawUserType : 'wholesale';
    } elseif ($authUserId > 0) {
        $db = Database::getConnection();
        $verifiedType = 'customer';
        if ($db) {
            try {
                $uStmt = $db->prepare("SELECT type, status FROM customers WHERE id = ? LIMIT 1");
                $uStmt->execute([$authUserId]);
                $uRow = $uStmt->fetch(\PDO::FETCH_ASSOC);
                if ($uRow && ($uRow['status'] ?? '') === 'active') {
                    $verifiedType = strtolower(trim((string)$uRow['type']));
                }
            } catch (\Throwable $e) {}
        }
        if ($verifiedType === 'wholesaler') { $verifiedType = 'wholesale'; }
        if ($verifiedType === 'retail') { $verifiedType = 'customer'; }
        $userType = in_array($verifiedType, ['wholesale', 'retailer', 'reseller'], true) ? $verifiedType : 'customer';
    } else {
        $userType = 'guest';
    }
    $cartOwner = $authUserId > 0 ? 'account:' . $userType . ':' . $authUserId : 'guest';

    // Method and CSRF verification for mutating cart persistence actions
    $writeActions = ['sync', 'save', 'add', 'update', 'remove', 'clear', 'merge'];
    if (in_array($action, $writeActions, true)) {
        if ($method !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Cart changes require POST.']);
            exit;
        }
        dt_api_require_csrf($data['csrf_token'] ?? null, $data);
    } elseif ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to read cart data.']);
        exit;
    }

    $expectedCartOwner = (string)($_SERVER['HTTP_X_DT_CART_OWNER'] ?? '');
    if (strlen($expectedCartOwner) > 100) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_cart_owner', 'message' => 'Cart owner precondition is invalid.']);
        exit;
    }
    if (in_array($action, $writeActions, true) && $expectedCartOwner !== '' && !hash_equals($cartOwner, $expectedCartOwner)) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'error' => 'cart_owner_changed',
            'cart_owner' => $cartOwner,
            'message' => 'Your sign-in changed. Reload before changing the saved cart.'
        ]);
        exit;
    }

    $couponCode = trim((string)($data['coupon'] ?? ($data['coupon_code'] ?? '')));
    $gstRate = PricingCalculator::getConfiguredGstRate();
    $failCartPersistence = static function (): void {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'error' => 'cart_storage_unavailable',
            'message' => 'Your cart could not be saved. Please retry before checkout.'
        ]);
        exit;
    };

    if ($action === 'view') {
        $items = CartManager::getStoredItems($authUserId, $sessionId);
    } elseif ($action === 'clear') {
        if (!CartManager::clearCart($authUserId, $sessionId)) $failCartPersistence();
        $items = [];
    } elseif ($action === 'add' || $action === 'update') {
        $singleItem = is_array($data['item'] ?? null) ? $data['item'] : [
            'product_id' => (int)($data['product_id'] ?? ($data['id'] ?? 0)),
            'variant_id' => !empty($data['variant_id']) ? (int)$data['variant_id'] : null,
            'color'      => (string)($data['color'] ?? ''),
            'size'       => (string)($data['size'] ?? ''),
            'lot_type'   => (string)($data['lot_type'] ?? 'single'),
            'qty'        => (int)($data['qty'] ?? ($data['quantity'] ?? 1)),
        ];
        if (!CartManager::addOrUpdateItem($authUserId, $sessionId, $singleItem, $action === 'add')) $failCartPersistence();
        $items = CartManager::getStoredItems($authUserId, $sessionId);
    } elseif ($action === 'remove') {
        $pid = (int)($data['product_id'] ?? ($data['id'] ?? 0));
        $vid = !empty($data['variant_id']) ? (int)$data['variant_id'] : null;
        if (!CartManager::removeItem(
            $authUserId,
            $sessionId,
            $pid,
            $vid,
            (string)($data['color'] ?? ''),
            (string)($data['size'] ?? '')
        )) $failCartPersistence();
        $items = CartManager::getStoredItems($authUserId, $sessionId);
    } elseif ($action === 'merge') {
        $incomingItems = $data['items'] ?? ($data['cart'] ?? []);
        if (!is_array($incomingItems)) {
            $incomingItems = [];
        }
        if ($authUserId > 0) {
            $mergeSaved = null;
            CartManager::mergeGuestCartToCustomer($sessionId, $authUserId, $incomingItems, $mergeSaved);
            if (!$mergeSaved) $failCartPersistence();
        } elseif (!empty($incomingItems)) {
            $existingGuest = CartManager::getStoredItems(0, $sessionId);
            if (!CartManager::saveCartItems(0, $sessionId, array_merge($existingGuest, $incomingItems))) $failCartPersistence();
        }
        $items = CartManager::getStoredItems($authUserId, $sessionId);
    } elseif ($action === 'sync' || $action === 'save') {
        $items = $data['items'] ?? ($data['cart'] ?? []);
        if (!is_array($items)) {
            $items = [];
        }
        if (!CartManager::saveCartItems($authUserId, $sessionId, $items)) $failCartPersistence();
    } else {
        // Pure server-side recalculation (side-effect free)
        $items = $data['items'] ?? ($data['cart'] ?? []);
        if (!is_array($items)) {
            $items = [];
        }
    }

    // Call CartManager for authoritative recalculation
    $cartResult = CartManager::validateAndRecalculateCart($items, $userType, $couponCode, $gstRate);

    // If there are validation errors (e.g. MCQ violation, unauthorized Full Set, stale products)
    if (!$cartResult['success'] && !empty($cartResult['errors'])) {
        $hasRoleForbidden = false;
        foreach ($cartResult['errors'] as $err) {
            if (stripos($err, 'exclusively available to verified') !== false) {
                $hasRoleForbidden = true;
                break;
            }
        }

        http_response_code($hasRoleForbidden ? 403 : 400);
        echo json_encode([
            'success'               => false,
            'cart_owner'            => $cartOwner,
            'message'               => implode(' ', $cartResult['errors']),
            'errors'                => $cartResult['errors'],
            'warnings'              => $cartResult['warnings'],
            'user_type'             => $userType,
            'item_count'            => $cartResult['item_count'],
            'total_qty'             => $cartResult['total_physical_pieces'],
            'items'                 => $cartResult['items'],
            'cart'                  => $cartResult['cart'],
            'pricing'               => $cartResult['pricing'],
            'subtotal'              => $cartResult['subtotal'],
            'discount'              => $cartResult['discount'],
            'shipping'              => $cartResult['shipping'],
            'grand_total'           => $cartResult['grand_total'],
            'free_shipping'         => $cartResult['shipping_info']['is_free'],
            'free_shipping_threshold' => $cartResult['shipping_info']['free_at'],
            'shipping_rate'         => $cartResult['shipping_info']['standard_rate']
        ], JSON_PRETTY_PRINT);
        exit;
    }

    // Success response with full authoritative financial breakdown
    echo json_encode([
        'success'                 => true,
        'cart_owner'              => $cartOwner,
        'user_type'               => $userType,
        'item_count'              => $cartResult['item_count'],
        'total_qty'               => $cartResult['total_physical_pieces'],
        'items'                   => $cartResult['items'],
        'cart'                    => $cartResult['cart'],
        'pricing'                 => $cartResult['pricing'],
        'subtotal'                => $cartResult['subtotal'],
        'discount'                => $cartResult['discount'],
        'shipping'                => $cartResult['shipping'],
        'grand_total'             => $cartResult['grand_total'],
        'coupon_info'             => $cartResult['coupon_info'],
        'free_shipping'           => $cartResult['shipping_info']['is_free'],
        'free_shipping_threshold' => $cartResult['shipping_info']['free_at'],
        'shipping_rate'           => $cartResult['shipping_info']['standard_rate'],
        'warnings'                => $cartResult['warnings']
    ], JSON_PRETTY_PRINT);

} catch (\Throwable $e) {
    error_log('Cart API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Cart could not be processed. Please try again shortly.'
    ], JSON_PRETTY_PRINT);
}
