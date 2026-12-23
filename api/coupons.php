<?php
/**
 * coupons.php — Section 26 Coupon Code Management, Validation & Audit API
 * DT Brand's & Jai Hanuman Tex
 *
 * Actions:
 *   - validate (Public / Storefront): Checks code validity, subtotal, role/channel, limits
 *   - get_all (Admin): Lists coupons with full stats and status
 *   - create (Admin): Mints new coupon with Section 26 rules
 *   - update (Admin): Updates coupon properties or toggles status
 *   - delete (Admin): Permanently removes coupon
 *   - usages (Admin): Lists coupon redemptions / usage ledger
 *   - audit (Admin): Returns coupon security audit trail and policy check
 *   - extend (Admin): Extends expiration or resets limits
 */
require_once __DIR__ . '/cors.php';
cors_json();
require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/DiscountEngine.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;
use DTBrand\DiscountEngine;
use DTBrand\Auth;

/** Persist coupon mutation evidence in the same transaction as the mutation. */
function dt_coupon_write_audit(PDO $pdo, ?int $couponId, string $code, string $action, string $details): void
{
    $actor = (string)($_SESSION['admin_user']['name'] ?? ($_SESSION['admin_user']['email'] ?? 'Admin'));
    $stmt = $pdo->prepare('INSERT INTO coupon_audit_logs (coupon_id, coupon_code, action, actor, ip_address, details) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([$couponId, strtoupper(trim($code)), $action, $actor, $_SERVER['REMOTE_ADDR'] ?? null, $details]);
    if ($stmt->rowCount() !== 1) {
        throw new \RuntimeException('Coupon audit event was not persisted.');
    }
}

$rawAction = $_REQUEST['action'] ?? 'get_all';
if (!is_string($rawAction)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
    exit;
}
$action = trim($rawAction);
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$actionMethods = [
    'validate' => ['GET'],
    'get_all' => ['GET'],
    'usages' => ['GET'],
    'audit' => ['GET'],
    'create' => ['POST'],
    'update' => ['POST'],
    'delete' => ['POST'],
    'extend' => ['POST'],
];
if (!isset($actionMethods[$action])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Coupon action is not supported.']);
    exit;
}
if (!in_array($method, $actionMethods[$action], true)) {
    http_response_code(405);
    header('Allow: ' . implode(', ', $actionMethods[$action]));
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use the supported HTTP method for this coupon action.']);
    exit;
}
$fieldRules = [
    'get_all' => ['status' => ['text', 30], 'channel' => ['text', 32]],
    'usages' => ['search' => ['text', 120], 'code' => ['text', 50], 'limit' => ['integer', 3]],
    'audit' => ['limit' => ['integer', 3]],
    'create' => [
        'code' => ['text', 50], 'title' => ['text', 150], 'discount_type' => ['text', 20],
        'channel' => ['text', 32], 'starts_at' => ['text', 40], 'expires_at' => ['text', 40], 'status' => ['text', 20],
        'discount_value' => ['money', 99999999.99], 'min_order_value' => ['money', 99999999.99], 'min_order_amount' => ['money', 99999999.99],
        'max_discount' => ['money', 99999999.99], 'max_discount_amount' => ['money', 99999999.99], 'usage_limit' => ['integer', 10], 'per_user_limit' => ['integer', 10],
    ],
    'update' => [
        'id' => ['integer', 10], 'status' => ['text', 20], 'title' => ['text', 150], 'discount_type' => ['text', 20],
        'channel' => ['text', 32], 'starts_at' => ['text', 40], 'expires_at' => ['text', 40],
        'discount_value' => ['money', 99999999.99], 'min_order_value' => ['money', 99999999.99],
        'max_discount' => ['money', 99999999.99], 'usage_limit' => ['integer', 10], 'per_user_limit' => ['integer', 10],
    ],
    'delete' => ['id' => ['integer', 10]],
    'extend' => ['id' => ['integer', 10], 'days' => ['integer', 4], 'add_limit' => ['integer', 7]],
];
if (isset($fieldRules[$action])) {
    $input = in_array($action, ['get_all', 'usages', 'audit'], true) ? $_GET : $_POST;
    foreach ($fieldRules[$action] as $key => [$type, $maxLength]) {
        if (!array_key_exists($key, $input)) continue;
        $value = $input[$key];
        $valid = match ($type) {
            'text' => is_string($value) && strlen($value) <= $maxLength,
            'integer' => (is_int($value) || (is_string($value) && preg_match('/^-?[0-9]{1,' . $maxLength . '}$/', $value))),
            'money' => ((is_int($value) || is_float($value))
                    && is_finite((float)$value) && (float)$value >= 0 && (float)$value <= $maxLength
                    && round((float)$value, 2) === (float)$value)
                || (is_string($value) && preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D', $value) && (float)$value <= $maxLength),
            default => false,
        };
        if (!$valid) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $key, 'message' => 'Coupon field has an invalid format.']);
            exit;
        }
    }
}
if ($action === 'get_all') {
    $couponFilterAllowlist = [
        'status' => ['all', 'active', 'inactive', 'expired'],
        'channel' => ['all', 'customer', 'retail', 'wholesale', 'wholesaler', 'retailer', 'reseller'],
    ];
    foreach ($couponFilterAllowlist as $field => $allowedValues) {
        if (!array_key_exists($field, $_GET)) continue;
        $normalized = strtolower(trim($_GET[$field]));
        // Empty query values have historically meant “no filter”.
        if ($normalized === '') $normalized = 'all';
        if (!in_array($normalized, $allowedValues, true)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'invalid_filter',
                'field' => $field,
                'message' => 'Choose a supported coupon filter.',
            ]);
            exit;
        }
        $_GET[$field] = $normalized;
    }
}
$couponValidationInput = null;
if ($action === 'validate') {
    $rawCode = $_REQUEST['code'] ?? '';
    $rawSubtotal = $_REQUEST['subtotal'] ?? 0;
    $rawChannel = $_REQUEST['channel'] ?? ($_REQUEST['role'] ?? 'all');
    $rawPhone = $_REQUEST['phone'] ?? ($_REQUEST['customer_phone'] ?? '');
    $rawCustomerId = $_REQUEST['customer_id'] ?? null;
    $validCustomerId = $rawCustomerId === null || $rawCustomerId === ''
        || (is_int($rawCustomerId) && $rawCustomerId >= 0)
        || (is_string($rawCustomerId) && preg_match('/^[0-9]{1,10}$/', $rawCustomerId));
    if (!is_string($rawCode) || strlen($rawCode) > 50
        || !(is_string($rawSubtotal) || is_int($rawSubtotal) || is_float($rawSubtotal))
        || !is_numeric($rawSubtotal) || !is_finite((float)$rawSubtotal) || (float)$rawSubtotal < 0 || (float)$rawSubtotal > 9999999999.99
        || !is_string($rawChannel) || strlen($rawChannel) > 32
        || !is_string($rawPhone) || strlen($rawPhone) > 40
        || !$validCustomerId) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_coupon_request', 'message' => 'Coupon code, subtotal, channel, phone, or customer ID has an invalid format.']);
        exit;
    }
    $couponValidationInput = [
        'code' => strtoupper(trim($rawCode)),
        'subtotal' => (float)$rawSubtotal,
        'channel' => trim($rawChannel),
        'phone' => trim($rawPhone),
        'customer_id' => ($rawCustomerId === null || $rawCustomerId === '') ? null : (int)$rawCustomerId,
    ];
}
$pdo = Database::getConnection();

$couponPermissionIntent = match ($action) {
    'create' => 'create coupons',
    'update', 'extend' => 'edit coupons',
    'delete' => 'delete coupons',
    'audit' => 'view coupon audit logs',
    default => 'view coupons',
};

// Storefront checkout validation is public. Admin coupon operations use
// separate matrix actions so edit access cannot create or delete coupons.
if ($action !== 'validate') {
    dt_api_require_admin($couponPermissionIntent);
}
if ($action !== 'validate' && $method !== 'GET') {
    dt_api_require_csrf();
}

// ── OFFLINE / MOCK MODE ──
if ($pdo === null || Database::isMockMode()) {
    // Coupon previews affect the amount a shopper expects to pay. Never let
    // an offline/demo fixture authorize a discount for a real checkout.
    if ($action === 'validate') {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'error' => 'coupon_storage_unavailable',
            'discount' => 0,
            'message' => 'Coupon validation is temporarily unavailable. Please try again.'
        ]);
        exit;
    }

    $mock = [
        ['id' => 1, 'code' => 'FESTIVE25',   'title' => 'Festive Silk Promo', 'discount_type' => 'percentage', 'discount_value' => 25.00, 'min_order_value' => 1999.00,  'max_discount' => 1500.00, 'usage_limit' => 500, 'used_count' => 142, 'channel' => 'all', 'status' => 'active', 'starts_at' => '2026-01-01 00:00:00', 'expires_at' => '2026-12-31 23:59:59'],
        ['id' => 2, 'code' => 'VIPRESELLER', 'title' => 'VIP Dropship Boost', 'discount_type' => 'percentage', 'discount_value' => 15.00, 'min_order_value' => 3000.00,  'max_discount' => 2000.00, 'usage_limit' => 200, 'used_count' => 88, 'channel' => 'reseller', 'status' => 'active', 'starts_at' => '2026-01-01 00:00:00', 'expires_at' => '2026-12-31 23:59:59'],
        ['id' => 3, 'code' => 'BULK50',      'title' => 'Wholesale Depot Incentive', 'discount_type' => 'percentage', 'discount_value' => 50.00, 'min_order_value' => 20000.00, 'max_discount' => 10000.00, 'usage_limit' => 50, 'used_count' => 19, 'channel' => 'wholesaler', 'status' => 'active', 'starts_at' => '2026-01-01 00:00:00', 'expires_at' => '2026-12-31 23:59:59'],
        ['id' => 4, 'code' => 'SUMMEREXPIRED', 'title' => 'Old Summer Saree Sale', 'discount_type' => 'flat', 'discount_value' => 500.00, 'min_order_value' => 2500.00, 'max_discount' => 500.00, 'usage_limit' => 100, 'used_count' => 100, 'channel' => 'all', 'status' => 'expired', 'starts_at' => '2025-06-01 00:00:00', 'expires_at' => '2025-08-31 23:59:59'],
    ];

    if ($action === 'usages') {
        echo json_encode([
            'success' => true,
            'usages' => [
                ['id' => 1, 'coupon_code' => 'FESTIVE25', 'order_number' => 'DT-ORD-90281', 'customer_name' => 'Meera Ben', 'customer_phone' => '9825100000', 'order_subtotal' => 4500.00, 'discount_amount' => 1125.00, 'channel' => 'customer', 'created_at' => '2026-09-10 14:20:00'],
                ['id' => 2, 'coupon_code' => 'VIPRESELLER', 'order_number' => 'DT-ORD-90280', 'customer_name' => 'Pooja Fashion Hub', 'customer_phone' => '917046363528', 'order_subtotal' => 8900.00, 'discount_amount' => 1335.00, 'channel' => 'reseller', 'created_at' => '2026-09-09 11:15:00']
            ]
        ]);
        exit;
    }

    if ($action === 'audit') {
        echo json_encode([
            'success' => true,
            'audit' => [
                ['id' => 1, 'coupon_code' => 'FESTIVE25', 'action' => 'created', 'actor' => 'Super Admin', 'details' => 'Created Festive Silk Promo (25% off up to ₹1,500)', 'created_at' => '2026-09-01 10:00:00'],
                ['id' => 2, 'coupon_code' => 'VIPRESELLER', 'action' => 'status_changed', 'actor' => 'Super Admin', 'details' => 'Activated VIP Dropship Boost', 'created_at' => '2026-09-02 12:30:00']
            ]
        ]);
        exit;
    }

    if (in_array($action, ['create', 'update', 'delete', 'extend'], true)) {
        http_response_code(503);
        echo json_encode(['success' => false, 'message' => 'Coupon changes are unavailable while the database is offline.']);
        exit;
    }

    if ($action !== 'get_all') {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action parameter.']);
        exit;
    }

    echo json_encode(['success' => true, 'count' => count($mock), 'coupons' => $mock]);
    exit;
}

try {
    // ── 1. VALIDATE COUPON (Storefront / Checkout API) ──
    if ($action === 'validate') {
        $code = $couponValidationInput['code'];
        $subtotal = $couponValidationInput['subtotal'];
        $phone = $couponValidationInput['phone'];
        $customerId = null;
        $channel = 'customer';

        // Public callers may suggest identity fields for compatibility, but
        // logged-in pricing and redemption limits must use the live account.
        if (dt_api_is_admin()) {
            $adminChannel = dt_api_normalize_role($couponValidationInput['channel']);
            $channel = in_array($adminChannel, ['customer', 'retail', 'wholesale', 'retailer', 'reseller'], true)
                ? $adminChannel
                : 'customer';
            $customerId = $couponValidationInput['customer_id'];
        } else {
            $currentUser = Auth::getCurrentUser();
            if (!empty($currentUser['id'])) {
                $activeCustomer = dt_api_get_active_customer($currentUser);
                if ($activeCustomer !== null) {
                    $channel = dt_api_normalize_role((string)($activeCustomer['type'] ?? 'customer'));
                    if ($channel === 'retail' || !in_array($channel, ['customer', 'wholesale', 'retailer', 'reseller'], true)) {
                        $channel = 'customer';
                    }
                    $phone = (string)($activeCustomer['phone'] ?? '');
                    $customerId = (int)$activeCustomer['id'];
                }
            }
        }

        if ($code === '') {
            echo json_encode(['success' => false, 'discount' => 0, 'message' => 'Please enter a coupon code.']);
            exit;
        }

        $result = DiscountEngine::applyCoupon($code, $subtotal, null, $channel, $phone, $customerId);

        echo json_encode([
            'success' => $result['valid'],
            'code' => $code,
            'discount' => $result['discount'],
            'discount_type' => $result['discount_type'] ?? 'percentage',
            'discount_value' => $result['discount_value'] ?? 0,
            'title' => $result['title'] ?? '',
            'message' => $result['message']
        ]);
        exit;
    }

    // ── 2. GET ALL COUPONS (Admin) ──
    if ($action === 'get_all') {
        $filterStatus = trim($_GET['status'] ?? '');
        $filterChannel = trim($_GET['channel'] ?? '');

        $sql = "SELECT * FROM `coupons` WHERE 1=1";
        $params = [];

        if (!empty($filterStatus) && $filterStatus !== 'all') {
            $sql .= " AND `status` = ?";
            $params[] = $filterStatus;
        }

        if (!empty($filterChannel) && $filterChannel !== 'all') {
            $sql .= " AND (`channel` = ? OR `channel` = 'all')";
            $params[] = $filterChannel;
        }

        $sql .= " ORDER BY `id` DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $coupons = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        echo json_encode(['success' => true, 'count' => count($coupons), 'coupons' => $coupons]);
        exit;
    }

    // ── 3. CREATE COUPON (Admin) ──
    if ($action === 'create') {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $title = trim($_POST['title'] ?? ('Coupon ' . $code));
        $rawType = strtolower(trim($_POST['discount_type'] ?? 'percentage'));
        $type = ($rawType === 'flat' || $rawType === 'fixed') ? 'flat' : 'percentage';
        $val = (float)($_POST['discount_value'] ?? 10);
        $min = (float)($_POST['min_order_value'] ?? $_POST['min_order_amount'] ?? 0);
        $maxDiscount = (float)($_POST['max_discount'] ?? $_POST['max_discount_amount'] ?? 0);
        $usageLimit = isset($_POST['usage_limit']) ? (int)$_POST['usage_limit'] : 1000;
        $perUserLimit = isset($_POST['per_user_limit']) ? (int)$_POST['per_user_limit'] : 0;
        $channel = trim($_POST['channel'] ?? 'all');
        $startsAt = !empty($_POST['starts_at']) ? trim($_POST['starts_at']) : date('Y-m-d H:i:s');
        $expiresAt = !empty($_POST['expires_at']) ? trim($_POST['expires_at']) : null;
        $status = strtolower(trim($_POST['status'] ?? 'active'));

        $validChannels = ['all', 'customer', 'retail', 'wholesale', 'wholesaler', 'retailer', 'reseller'];
        $titleLength = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
        $validExpiry = $expiresAt === null || strtotime($expiresAt) !== false;
        if (!preg_match('/^[A-Z0-9_-]{2,50}$/', $code)
            || $title === '' || $titleLength > 150
            || !in_array($rawType, ['percentage', 'flat', 'fixed'], true)
            || !is_finite($val) || $val <= 0 || (($rawType === 'percentage') && $val > 100)
            || !is_finite($min) || $min < 0 || !is_finite($maxDiscount) || $maxDiscount < 0
            || $usageLimit < 0 || $usageLimit > 2147483647 || $perUserLimit < 0 || $perUserLimit > 2147483647
            || !in_array($channel, $validChannels, true)
            || !in_array($status, ['active', 'inactive', 'expired'], true)
            || strtotime($startsAt) === false || !$validExpiry
            || ($expiresAt !== null && strtotime($expiresAt) < strtotime($startsAt))) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Coupon details are invalid. Check the code, discount, limits, channel, status, and dates.']);
            exit;
        }

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO `coupons`
                (`code`, `title`, `discount_type`, `discount_value`, `min_order_value`, `min_order_amount`, `max_discount`, `usage_limit`, `per_user_limit`, `channel`, `starts_at`, `expires_at`, `status`)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $code, $title, $type, $val, $min, $min, $maxDiscount, $usageLimit, $perUserLimit, $channel, $startsAt, $expiresAt, $status
            ]);
            $couponId = (int)$pdo->lastInsertId();
            dt_coupon_write_audit($pdo, $couponId > 0 ? $couponId : null, $code, 'created', "Created promo code with value {$val} ({$type})");
            $pdo->commit();
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $driverError = (int)($e->errorInfo[1] ?? 0);
            $driverMessage = (string)($e->errorInfo[2] ?? '');
            $duplicateCode = $driverError === 1062
                || ($driverError === 19 && preg_match('/UNIQUE constraint failed:\s*coupons\.code\b/i', $driverMessage) === 1);
            if ($duplicateCode) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'duplicate_coupon_code', 'message' => 'This coupon code already exists. Choose another code or update the existing coupon.']);
                exit;
            }
            error_log('Coupon creation was rolled back because persistence failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'coupon_write_unavailable', 'message' => 'Coupon was not created because its audit record could not be confirmed.']);
            exit;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Coupon creation was rolled back because persistence failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'coupon_write_unavailable', 'message' => 'Coupon was not created because its audit record could not be confirmed.']);
            exit;
        }

        echo json_encode(['success' => true, 'message' => "Coupon {$code} successfully created in live database!"]);
        exit;
    }

    // ── 4. UPDATE COUPON / TOGGLE STATUS (Admin) ──
    if ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'A valid coupon ID is required.']);
            exit;
        }

        $stmtFetch = $pdo->prepare("SELECT * FROM `coupons` WHERE `id` = ? LIMIT 1");
        $stmtFetch->execute([$id]);
        $existing = $stmtFetch->fetch(\PDO::FETCH_ASSOC);

        if (!$existing) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Coupon not found in database.']);
            exit;
        }

        $status = isset($_POST['status']) ? strtolower(trim((string)$_POST['status'])) : $existing['status'];
        $title = isset($_POST['title']) ? trim($_POST['title']) : trim((string)($existing['title'] ?? ''));
        if ($title === '') {
            $title = 'Coupon ' . (string)$existing['code'];
        }
        $rawType = strtolower(trim((string)($_POST['discount_type'] ?? ($existing['discount_type'] ?? 'percentage'))));
        $type = ($rawType === 'flat' || $rawType === 'fixed') ? 'flat' : 'percentage';
        $value = isset($_POST['discount_value']) ? (float)$_POST['discount_value'] : (float)($existing['discount_value'] ?? 0);
        $storedMinOrder = (float)($existing['min_order_value'] ?? 0);
        if ($storedMinOrder <= 0) $storedMinOrder = (float)($existing['min_order_amount'] ?? 0);
        $storedMaxDiscount = (float)($existing['max_discount'] ?? 0);
        if ($storedMaxDiscount <= 0) $storedMaxDiscount = (float)($existing['max_discount_amount'] ?? 0);
        $minOrder = isset($_POST['min_order_value']) ? (float)$_POST['min_order_value'] : $storedMinOrder;
        $maxDiscount = isset($_POST['max_discount']) ? (float)$_POST['max_discount'] : $storedMaxDiscount;
        $usageLimit = isset($_POST['usage_limit']) ? (int)$_POST['usage_limit'] : (int)($existing['usage_limit'] ?? 1000);
        $perUserLimit = isset($_POST['per_user_limit']) ? (int)$_POST['per_user_limit'] : (int)($existing['per_user_limit'] ?? 0);
        $channel = isset($_POST['channel']) ? trim((string)$_POST['channel']) : (string)($existing['channel'] ?? 'all');
        $startsAt = isset($_POST['starts_at']) ? trim((string)$_POST['starts_at']) : trim((string)($existing['starts_at'] ?? ''));
        if ($startsAt === '') $startsAt = date('Y-m-d H:i:s');
        $expiresAt = isset($_POST['expires_at']) ? trim((string)$_POST['expires_at']) : ($existing['expires_at'] ?? null);

        $titleLength = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
        $validChannels = ['all', 'customer', 'retail', 'wholesale', 'wholesaler', 'retailer', 'reseller'];
        $validExpiry = $expiresAt === null || $expiresAt === '' || strtotime($expiresAt) !== false;
        if (!in_array($status, ['active', 'inactive', 'expired'], true)
            || $title === '' || $titleLength > 150 || $usageLimit < 0 || $usageLimit > 2147483647
            || $perUserLimit < 0 || $perUserLimit > 2147483647
            || !in_array($rawType, ['percentage', 'flat', 'fixed'], true)
            || !is_finite($value) || $value <= 0 || ($rawType === 'percentage' && $value > 100)
            || !is_finite($minOrder) || $minOrder < 0 || !is_finite($maxDiscount) || $maxDiscount < 0
            || !in_array($channel, $validChannels, true)
            || strtotime($startsAt) === false || !$validExpiry
            || ($expiresAt !== null && $expiresAt !== '' && strtotime($expiresAt) < strtotime($startsAt))) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Coupon update details are invalid.']);
            exit;
        }
        $expiresAt = $expiresAt === '' ? null : $expiresAt;

        try {
            $pdo->beginTransaction();
            $updateStmt = $pdo->prepare("UPDATE `coupons` SET `status` = ?, `title` = ?, `discount_type` = ?, `discount_value` = ?, `min_order_value` = ?, `min_order_amount` = ?, `max_discount` = ?, `usage_limit` = ?, `per_user_limit` = ?, `channel` = ?, `starts_at` = ?, `expires_at` = ? WHERE `id` = ?");
            $updateStmt->execute([$status, $title, $type, $value, $minOrder, $minOrder, $maxDiscount, $usageLimit, $perUserLimit, $channel, $startsAt, $expiresAt === '' ? null : $expiresAt, $id]);
            dt_coupon_write_audit($pdo, $id, (string)$existing['code'], 'updated', "Updated coupon rules; status {$status}; total limit {$usageLimit}; per-customer limit {$perUserLimit}");
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Coupon update was rolled back because persistence failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'coupon_write_unavailable', 'message' => 'Coupon changes were not saved because their audit record could not be confirmed.']);
            exit;
        }

        echo json_encode(['success' => true, 'id' => $id, 'status' => $status, 'message' => "Coupon {$existing['code']} updated successfully!"]);
        exit;
    }

    // ── 5. DELETE COUPON (Admin) ──
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'A valid coupon ID is required.']);
            exit;
        }

        try {
            $pdo->beginTransaction();
            $lockClause = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $stmtCode = $pdo->prepare("SELECT code FROM `coupons` WHERE `id` = ? LIMIT 1{$lockClause}");
            $stmtCode->execute([$id]);
            $code = (string)$stmtCode->fetchColumn();

            if ($code === '') {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['success' => false, 'id' => $id, 'message' => 'Coupon no longer exists.']);
                exit;
            }

            $actor = (string)($_SESSION['admin_user']['name'] ?? ($_SESSION['admin_user']['email'] ?? 'Admin'));
            $audit = $pdo->prepare("INSERT INTO `coupon_audit_logs` (coupon_id, coupon_code, action, actor, ip_address, details) VALUES (?, ?, ?, ?, ?, ?)");
            $audit->execute([$id, strtoupper(trim($code)), 'deleted', $actor, $_SERVER['REMOTE_ADDR'] ?? null, "Permanently deleted coupon #{$id}"]);
            if ($audit->rowCount() !== 1) {
                throw new \RuntimeException('Coupon delete audit was not recorded.');
            }

            $stmt = $pdo->prepare("DELETE FROM `coupons` WHERE `id` = ?");
            $stmt->execute([$id]);
            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('Coupon row was not deleted.');
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                try { $pdo->rollBack(); } catch (\Throwable $rollbackError) {}
            }
            error_log('Coupon deletion was rolled back because audit persistence failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'coupon_delete_unavailable', 'message' => 'Coupon could not be deleted because its audit record was not confirmed.']);
            exit;
        }

        echo json_encode(['success' => true, 'id' => $id, 'message' => "Coupon #{$id} ({$code}) removed successfully."]);
        exit;
    }

    // ── 6. USAGES / REDEMPTIONS LEDGER (Admin) ──
    if ($action === 'usages') {
        $search = trim($_GET['search'] ?? '');
        $code = trim($_GET['code'] ?? '');
        $limit = max(1, min(200, (int)($_GET['limit'] ?? 50)));

        try {
            $sql = "SELECT * FROM `coupon_usages` WHERE 1=1";
            $params = [];

            if (!empty($code)) {
                $sql .= " AND `coupon_code` = ?";
                $params[] = strtoupper($code);
            }

            if (!empty($search)) {
                $sql .= " AND (`coupon_code` LIKE ? OR `order_number` LIKE ? OR `customer_phone` LIKE ? OR `customer_name` LIKE ?)";
                $params[] = "%{$search}%";
                $params[] = "%{$search}%";
                $params[] = "%{$search}%";
                $params[] = "%{$search}%";
            }

            $sql .= " ORDER BY `id` DESC LIMIT {$limit}";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $usages = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            echo json_encode(['success' => true, 'count' => count($usages), 'usages' => $usages]);
        } catch (\Throwable $e) {
            error_log('[Coupons API] usage ledger lookup failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Coupon usage data is temporarily unavailable.']);
        }
        exit;
    }

    // ── 7. COUPON AUDIT TRAIL (Admin) ──
    if ($action === 'audit') {
        $limit = max(1, min(200, (int)($_GET['limit'] ?? 50)));

        try {
            $stmt = $pdo->prepare("SELECT * FROM `coupon_audit_logs` ORDER BY `id` DESC LIMIT {$limit}");
            $stmt->execute();
            $logs = $stmt->fetchAll(\PDO::FETCH_ASSOC);

            echo json_encode(['success' => true, 'count' => count($logs), 'audit' => $logs]);
        } catch (\Throwable $e) {
            error_log('[Coupons API] audit lookup failed: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Coupon audit data is temporarily unavailable.']);
        }
        exit;
    }

    // ── 8. EXTEND EXPIRY / RESET LIMITS (Admin) ──
    if ($action === 'extend') {
        $id = (int)($_POST['id'] ?? 0);
        $days = (int)($_POST['days'] ?? 30);
        $addLimit = (int)($_POST['add_limit'] ?? 500);

        if ($id <= 0 || $days < 1 || $days > 3650 || $addLimit < 0 || $addLimit > 1000000) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Coupon ID, extension days, or usage increase is invalid.']);
            exit;
        }

        $exists = $pdo->prepare('SELECT `code` FROM `coupons` WHERE `id` = ? LIMIT 1');
        $exists->execute([$id]);
        $couponCode = $exists->fetchColumn();
        if ($couponCode === false) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Coupon not found.']);
            exit;
        }

        try {
            $pdo->beginTransaction();
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $stmt = $pdo->prepare("UPDATE `coupons` SET `status` = 'active', `expires_at` = CASE WHEN `expires_at` IS NULL OR `expires_at` < CURRENT_TIMESTAMP THEN datetime(CURRENT_TIMESTAMP, '+' || ? || ' days') ELSE datetime(`expires_at`, '+' || ? || ' days') END, `usage_limit` = COALESCE(`usage_limit`, 0) + ? WHERE `id` = ?");
                $stmt->execute([$days, $days, $addLimit, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE `coupons` SET `status` = 'active', `expires_at` = DATE_ADD(GREATEST(COALESCE(`expires_at`, NOW()), NOW()), INTERVAL ? DAY), `usage_limit` = COALESCE(`usage_limit`, 0) + ? WHERE `id` = ?");
                $stmt->execute([$days, $addLimit, $id]);
            }
            if ($stmt->rowCount() !== 1) {
                throw new \RuntimeException('Coupon extension did not change the expected row.');
            }
            dt_coupon_write_audit($pdo, $id, (string)$couponCode, 'extended', "Extended by {$days} days and added {$addLimit} uses");
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Coupon extension was rolled back because persistence failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'coupon_write_unavailable', 'message' => 'Coupon extension was not saved because its audit record could not be confirmed.']);
            exit;
        }

        echo json_encode(['success' => true, 'message' => "Coupon extended by {$days} days and +{$addLimit} usage quota."]);
        exit;
    }

    echo json_encode(['success' => false, 'message' => 'Invalid action parameter.']);
} catch (\Throwable $e) {
    error_log('Coupons API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Coupon request could not be processed. Please try again shortly.']);
}
