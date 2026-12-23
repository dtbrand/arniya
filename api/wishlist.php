<?php
/**
 * api/wishlist.php — Customer Wishlist REST & AJAX API
 * Master Specification V2: Section 45 (Wishlist Audit, IDOR Protection & CSRF Guard)
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/WishlistManager.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\ProductCatalog;
use DTBrand\WishlistManager;
use DTBrand\Auth;

try {
    Auth::initSession();

    if (!isset($_SESSION['wishlist_items']) || !is_array($_SESSION['wishlist_items'])) {
        $_SESSION['wishlist_items'] = [];
    }

    $rawInput = file_get_contents('php://input');
    $jsonData = json_decode($rawInput, true);
    $data = is_array($jsonData) ? $jsonData : $_POST;
    if (empty($data) && !empty($_GET)) {
        $data = $_GET;
    }

    $rawAction = $data['action'] ?? ($_GET['action'] ?? 'view');
    if (!is_string($rawAction) || strlen($rawAction) > 20) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be bounded plain text.']);
        exit;
    }
    $action = trim($rawAction);
    if (!in_array($action, ['view', 'add', 'remove', 'toggle', 'clear'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Wishlist action is not supported.']);
        exit;
    }
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    $readId = static function (string $key, int $default = 0) use ($data): ?int {
        $value = $data[$key] ?? ($_GET[$key] ?? null);
        if ($value === null || $value === '') return $default;
        if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) return null;
        return (int)$value;
    };
    $productId = $readId('product_id');
    $variantId = $readId('variant_id', 0);
    $requestedCustomerId = $readId('customer_id', (int)(Auth::getCurrentUser()['id'] ?? 0));
    if ($productId === null || $variantId === null || $requestedCustomerId === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_id', 'message' => 'Product, variant, and customer IDs must be non-negative integers.']);
        exit;
    }
    $variantId = $variantId > 0 ? $variantId : null;

    $currentUser = Auth::getCurrentUser();
    $isAdmin = dt_api_is_admin();
    $authUserId = (int)($currentUser['id'] ?? 0);

    // Customer-account wishlist access is an admin customer-data operation.
    // The storefront endpoint is intentionally public for guest/self access,
    // so require the matching customer permission explicitly when an admin
    // targets a registered account. Reads need customers.view; writes need
    // customers.edit. This keeps concierge access while honoring staff RBAC.
    if ($isAdmin && $requestedCustomerId > 0) {
        $adminIntent = $action === 'view' ? 'view customer wishlist' : 'edit customer wishlist';
        dt_api_require_admin($adminIntent, 'customers');
    }

    // ── IDOR GUARD (Section 45: A user must never access another user's wishlist by changing an ID) ──
    if (!WishlistManager::validateAccess($requestedCustomerId, $currentUser, $isAdmin)) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error'   => 'IDOR Violation: Access denied to another customer\'s wishlist.',
            'message' => 'Security Error: You are not authorized to access or modify this customer wishlist.'
        ], JSON_PRETTY_PRINT);
        exit;
    }

    $effectiveCustomerId = $isAdmin ? $requestedCustomerId : $authUserId;
    $expectedWishlistOwner = (string)($_SERVER['HTTP_X_DT_ACCOUNT_OWNER'] ?? '');

    // ── METHOD AND CSRF GUARDS FOR MUTATING ACTIONS ──
    $writeActions = ['add', 'remove', 'toggle', 'clear'];
    if (in_array($action, $writeActions, true)) {
        if ($method !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Wishlist changes require POST.']);
            exit;
        }
        dt_api_require_csrf($data['csrf_token'] ?? null, $data);
    } elseif ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to read wishlist data.']);
        exit;
    }

    if (strlen($expectedWishlistOwner) > 100) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_wishlist_owner', 'message' => 'Wishlist owner precondition is invalid.']);
        exit;
    }
    $actualWishlistOwner = $effectiveCustomerId > 0 ? 'account:' . $effectiveCustomerId : 'guest';
    if (in_array($action, $writeActions, true) && $expectedWishlistOwner !== '' && !hash_equals($actualWishlistOwner, $expectedWishlistOwner)) {
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'error' => 'wishlist_owner_changed',
            'customer_id' => $effectiveCustomerId,
            'message' => 'Your sign-in changed. Reload before changing the saved wishlist.'
        ]);
        exit;
    }

    // On a real sign-in, persist any guest session favorites before treating
    // the customer's database wishlist as authoritative. Admin account views
    // must never import an administrator's own session items into another user.
    if ($authUserId > 0 && !$isAdmin && $effectiveCustomerId > 0 && $action !== 'clear' && $_SESSION['wishlist_items'] !== []) {
        $importResult = WishlistManager::importSessionItems($effectiveCustomerId, $_SESSION['wishlist_items']);
        if (empty($importResult['success'])) {
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'status' => 'failed',
                'error' => 'wishlist_storage_unavailable',
                'storage_status' => (string)($importResult['error'] ?? 'storage_error'),
                'message' => 'Your guest wishlist could not be saved to your account. Please try again shortly.'
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
            exit;
        }
        $_SESSION['wishlist_items'] = [];
    }

    $status = 'view';
    $result = null;

    if ($action === 'toggle' && $productId > 0) {
        $result = WishlistManager::toggleItem($effectiveCustomerId, $productId, $variantId, $_SESSION['wishlist_items']);
        $status = $result['status'] ?? 'toggled';

        if (!empty($result['success']) && $effectiveCustomerId === 0) {
            // Synchronize session state only after the authoritative operation succeeds.
            if ($status === 'removed') {
                $_SESSION['wishlist_items'] = array_values(array_diff($_SESSION['wishlist_items'], [$productId]));
            } elseif (!in_array($productId, $_SESSION['wishlist_items'], true)) {
                $_SESSION['wishlist_items'][] = $productId;
            }
        }
    } elseif ($action === 'add' && $productId > 0) {
        $result = WishlistManager::addItem($effectiveCustomerId, $productId, $variantId);
        $status = 'added';
        if (!empty($result['success']) && $effectiveCustomerId === 0 && !in_array($productId, $_SESSION['wishlist_items'], true)) {
            $_SESSION['wishlist_items'][] = $productId;
        }
    } elseif ($action === 'remove' && $productId > 0) {
        $result = WishlistManager::removeItem($effectiveCustomerId, $productId, $variantId);
        $status = 'removed';
        if (!empty($result['success']) && $effectiveCustomerId === 0) {
            $_SESSION['wishlist_items'] = array_values(array_diff($_SESSION['wishlist_items'], [$productId]));
        }
    } elseif ($action === 'clear') {
        $cleared = WishlistManager::clearWishlist($effectiveCustomerId);
        $result = [
            'success' => $cleared,
            'error' => $cleared ? null : 'storage_unavailable',
            'message' => $cleared ? 'Wishlist cleared.' : 'Wishlist storage is unavailable; saved items were not cleared.'
        ];
        $status = 'cleared';
        if ($cleared) $_SESSION['wishlist_items'] = [];
    }

    if (in_array($action, $writeActions, true) && (!is_array($result) || empty($result['success']))) {
        $operationError = is_array($result) ? (string)($result['error'] ?? 'write_failed') : 'write_failed';
        $httpStatus = match ($operationError) {
            'storage_unavailable', 'storage_error' => 503,
            'product_not_found' => 404,
            'invalid_input' => 400,
            default => 500,
        };
        http_response_code($httpStatus);
        echo json_encode([
            'success' => false,
            'status' => 'failed',
            'message' => is_array($result) ? (string)($result['message'] ?? 'Wishlist change could not be saved.') : 'Wishlist change could not be saved.',
            'operation' => $result
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    // Role resolution for authoritative price rendering
    $userRole = 'guest';
    if ($isAdmin) {
        $userRole = 'admin';
    } elseif ($currentUser) {
        $userRole = dt_api_resolve_customer_role($currentUser);
    }
    if ($userRole === 'wholesaler') { $userRole = 'wholesale'; }
    if ($userRole === '' || $userRole === 'retail') { $userRole = 'customer'; }

    $items = WishlistManager::getWishlist(
        $effectiveCustomerId,
        $userRole,
        $effectiveCustomerId === 0 ? $_SESSION['wishlist_items'] : []
    );
    $readStatus = WishlistManager::getLastReadStatus();
    if ($effectiveCustomerId > 0 && $readStatus !== 'database') {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'status' => 'failed',
            'error' => 'wishlist_storage_unavailable',
            'storage_status' => $readStatus,
            'message' => 'Your saved wishlist could not be loaded. Please try again shortly.'
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    echo json_encode([
        'success'     => true,
        'status'      => $status,
        'count'       => count($items),
        'customer_id' => $effectiveCustomerId,
        'user_role'   => $userRole,
        'items'       => $items,
        'operation'   => $result
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

} catch (\Throwable $e) {
    error_log('Wishlist API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Wishlist could not be processed. Please try again shortly.'
    ]);
}
