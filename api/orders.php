<?php
/**
 * api/orders.php — Order Creation & Tracking API
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();
header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
header('Referrer-Policy: no-referrer');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/PricingCalculator.php';
require_once __DIR__ . '/../src/OrderManager.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/../src/CheckoutManager.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/RateLimiter.php';
require_once __DIR__ . '/../src/PhoneNumber.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\OrderManager;
use DTBrand\CheckoutManager;
use DTBrand\Database;
use DTBrand\Auth;

try {
    Auth::initSession();
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if (!in_array($method, ['GET', 'POST'], true)) {
        http_response_code(405);
        header('Allow: GET, POST, OPTIONS');
        echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Order API method is not supported.']);
        exit;
    }

    // Track order or list orders
    if ($method === 'GET') {
        $rawAction = $_GET['action'] ?? '';
        if (!is_string($rawAction)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Action must be plain text.']);
            exit;
        }
        $action = trim($rawAction);
        if (strlen($action) > 30 || !in_array($action, ['', 'analytics', 'my_orders', 'details', 'get_order_details'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Order read action is not supported.']);
            exit;
        }
        foreach (['range' => 10, 'phone' => 40] as $field => $maxLength) {
            if (!array_key_exists($field, $_GET)) continue;
            if (!is_string($_GET[$field]) || strlen($_GET[$field]) > $maxLength) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $field, 'message' => 'Order filter must be bounded plain text.']);
                exit;
            }
        }
        if (isset($_GET['range']) && !in_array(strtoupper($_GET['range']), ['1W', '1M', '1Y', 'ALL'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => 'range', 'message' => 'Unsupported analytics range.']);
            exit;
        }
        foreach (['customer_id'] as $field) {
            if (!array_key_exists($field, $_GET)) continue;
            $value = $_GET[$field];
            if ($field === 'customer_id') {
                $valid = (is_int($value) && $value >= 0 && $value <= 9999999999)
                    || (is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value));
            } else {
                $valid = (is_int($value) && $value >= 0 && $value <= 9999999999)
                    || (is_string($value) && $value !== '' && strlen($value) <= 128 && preg_match('/^[A-Za-z0-9_-]+$/D', $value));
            }
            if (!$valid) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $field, 'message' => 'Order selector has an invalid format.']);
                exit;
            }
        }
        if ($action === 'analytics') {
            // Admin-only: shop-wide revenue. The only caller is the admin
            // dashboard chart (admin/Asset/js/admin.js).
            dt_api_require_admin('view order analytics');

            // `range` used to be read and then ignored: both queries below
            // summed the whole order book, so 1W, 1M and 1Y all returned the
            // same lifetime figure. Each range now maps to a real window, and
            // the previous window of equal length comes back with it so the
            // caller can show a genuine growth number.
            $range = strtoupper(trim($_GET['range'] ?? '1M'));
            $windows = ['1W' => 7, '1M' => 30, '1Y' => 365, 'ALL' => 0];
            if (!array_key_exists($range, $windows)) { $range = '1M'; }
            $days = $windows[$range];

            $pdo = Database::getConnection();
            $totalSales = 0.0;
            $orderCount = 0;
            $prevSales  = 0.0;
            $prevCount  = 0;
            // fulfillment_status != 'cancelled' evaluates to NULL, not TRUE, for
            // a NULL row, so NULL-status orders were silently dropped from both
            // aggregates. COALESCE keeps them counted.
            $notCancelled = "COALESCE(`fulfillment_status`, 'unfulfilled') <> 'cancelled'";
            if ($pdo !== null && !Database::isMockMode()) {
                try {
                    $curWhere  = $notCancelled;
                    $prevWhere = null;
                    if ($days > 0) {
                        $curWhere  .= " AND `created_at` >= (CURDATE() - INTERVAL " . ($days - 1) . " DAY)";
                        $prevWhere  = $notCancelled
                            . " AND `created_at` >= (CURDATE() - INTERVAL " . (($days * 2) - 1) . " DAY)"
                            . " AND `created_at` <  (CURDATE() - INTERVAL " . ($days - 1) . " DAY)";
                    }
                    $row = $pdo->query(
                        "SELECT COALESCE(SUM(`total_amount`), 0) AS s, COUNT(*) AS c FROM `orders` WHERE {$curWhere}"
                    )->fetch(\PDO::FETCH_ASSOC) ?: [];
                    $totalSales = (float)($row['s'] ?? 0);
                    $orderCount = (int)($row['c'] ?? 0);

                    if ($prevWhere !== null) {
                        $pRow = $pdo->query(
                            "SELECT COALESCE(SUM(`total_amount`), 0) AS s, COUNT(*) AS c FROM `orders` WHERE {$prevWhere}"
                        )->fetch(\PDO::FETCH_ASSOC) ?: [];
                        $prevSales = (float)($pRow['s'] ?? 0);
                        $prevCount = (int)($pRow['c'] ?? 0);
                    }
                } catch (\Throwable $e) {
                    error_log('Order analytics query failed: ' . $e->getMessage());
                }
            }
            $growth = $prevSales > 0
                ? round((($totalSales - $prevSales) / $prevSales) * 100, 1)
                : ($totalSales > 0 ? 100.0 : 0.0);
            echo json_encode([
                'success'          => true,
                'range'            => $range,
                'days'             => $days,
                'total_sales'      => round($totalSales, 2),
                'order_count'      => $orderCount,
                'prev_total_sales' => round($prevSales, 2),
                'prev_order_count' => $prevCount,
                'growth_pct'       => $growth,
            ]);
            exit;
        }

        // Customer Order History (My Orders) - Requires customer authentication
        if ($action === 'my_orders') {
            $currentUser = Auth::getCurrentUser();
            $isAdmin = dt_api_is_admin();
            if ($isAdmin) {
                // Admin customer lookups expose full order records and legacy
                // phone matches; require the normal order read grant first.
                dt_api_require_admin('view customer order history', 'orders');
            }
            if (!$isAdmin && !empty($currentUser['id'])) {
                $activeCustomer = dt_api_get_active_customer($currentUser);
                if ($activeCustomer === null) {
                    Auth::logout();
                    http_response_code(403);
                    echo json_encode(['success' => false, 'error' => 'account_inactive', 'message' => 'An active account is required to view order history.']);
                    exit;
                }
                $currentUser = $activeCustomer;
            }
            $authUserId = (int)($currentUser['id'] ?? 0);

            if ($isAdmin) {
                $targetPhone = (string)($currentUser['phone'] ?? ($_GET['phone'] ?? ''));
                $targetId = (int)($currentUser['id'] ?? ($_GET['customer_id'] ?? 0));

                if ($targetId <= 0 && !empty($targetPhone)) {
                    $pdo = Database::getConnection();
                    if ($pdo !== null && !Database::isMockMode()) {
                        $targetPhoneKey = \DTBrand\PhoneNumber::normalizeIndianMobile($targetPhone);
                        if ($targetPhoneKey !== null) {
                            $phoneDigitsSql = \DTBrand\PhoneNumber::sqlDigitsExpression('phone');
                            $pStmt = $pdo->prepare("SELECT id, phone FROM customers WHERE {$phoneDigitsSql} LIKE ? ORDER BY id DESC");
                            $pStmt->execute(['%' . $targetPhoneKey]);
                            foreach ($pStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $pRow) {
                                $storedPhoneKey = \DTBrand\PhoneNumber::normalizeIndianMobile((string)($pRow['phone'] ?? ''));
                                if ($storedPhoneKey !== null && hash_equals($targetPhoneKey, $storedPhoneKey) && !empty($pRow['id'])) {
                                    $targetId = (int)$pRow['id'];
                                    $targetPhone = (string)$pRow['phone'];
                                    break;
                                }
                            }
                        }
                    }
                }
            } else {
                $targetId = $authUserId;
                $targetPhone = (string)($currentUser['phone'] ?? '');
            }

            if ($targetId <= 0) {
                http_response_code(401);
                echo json_encode(['success' => false, 'error' => 'unauthorized', 'message' => 'Customer authentication required. Please sign in to view your orders.']);
                exit;
            }
            
            $orders = OrderManager::getByCustomerOrPhone($targetId, $targetPhone, $isAdmin);
            echo json_encode([
                'success' => true,
                'count'   => count($orders),
                'orders'  => $orders
            ]);
            exit;
        }

        // Single Order Details with full line items & timeline history
        if ($action === 'details' || $action === 'get_order_details') {
            $rawOrderId = $_GET['order_id'] ?? ($_GET['id'] ?? ($_GET['order_number'] ?? ''));
            if (!is_string($rawOrderId) && !is_int($rawOrderId)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_order_id', 'message' => 'Order ID or order number must be plain text.']);
                exit;
            }
            $orderId = trim((string)$rawOrderId);
            if ($orderId === '' || strlen($orderId) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Order ID or order number required.']);
                exit;
            }

            $currentUser = Auth::getCurrentUser();
            $isAdmin = dt_api_is_admin();
            if ($isAdmin) {
                dt_api_require_admin('view order details', 'orders');
            }
            if (!$isAdmin && !empty($currentUser['id'])) {
                $activeCustomer = dt_api_get_active_customer($currentUser);
                if ($activeCustomer === null) {
                    Auth::logout();
                    http_response_code(403);
                    echo json_encode(['success' => false, 'error' => 'account_inactive', 'message' => 'An active account is required to view order details.']);
                    exit;
                }
                $currentUser = $activeCustomer;
            }

            // Unauthenticated visitors cannot view order details; require login immediately
            if (!$isAdmin) {
                $userId = (int)($currentUser['id'] ?? 0);
                if ($userId <= 0) {
                    http_response_code(401);
                    echo json_encode(['success' => false, 'error' => 'unauthorized', 'message' => 'Sign in required to view order details. For guest order tracking, please use track order with order number and phone number.']);
                    exit;
                }
            }

            $order = OrderManager::getOrderDetails($orderId);
            if (!$order) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Order not found.']);
                exit;
            }

            // Security verification: must be admin OR verified order owner
            if (!$isAdmin) {
                $userId = (int)($currentUser['id'] ?? 0);

                $orderCustId = (int)($order['customer_id'] ?? 0);
                $isOwner = ($orderCustId > 0 && $orderCustId === $userId);

                if (!$isOwner) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Access denied to this order record.']);
                    exit;
                }
            }

            echo json_encode(['success' => true, 'order' => $order]);
            exit;
        }

        $rawTrackingOrderNumber = $_GET['order_number'] ?? '';
        $rawTrackingPhone = $_GET['phone'] ?? '';
        if (!is_string($rawTrackingOrderNumber) || strlen($rawTrackingOrderNumber) > 100
            || !is_string($rawTrackingPhone) || strlen($rawTrackingPhone) > 40) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_tracking_input', 'message' => 'Order number and phone must be bounded plain text.']);
            exit;
        }
        $orderNumber = trim($rawTrackingOrderNumber);
        $phone = trim($rawTrackingPhone);

        // Self-service order tracking. A buyer must present BOTH the order number
        // and the phone number on that order, so knowing one alone reveals
        // nothing. Order numbers are sequential (DT-ORD-90281, DT-ORD-89412...),
        // so accepting an order number by itself let anyone walk the whole order
        // book — names, phone numbers, addresses and amounts. Requiring the pair
        // keeps the feature usable without making it enumerable.
        if ($orderNumber !== '' && $phone !== '' && !dt_api_is_admin()) {
            $trackingPhoneKey = static fn($value): string => \DTBrand\PhoneNumber::ownershipKey((string)$value);
            $phoneDigitCount = strlen(preg_replace('/\D+/', '', $phone));
            $validTrackingInput = strlen($orderNumber) <= 100 && preg_match('/^[A-Za-z0-9_-]+$/', $orderNumber)
                && preg_match('/^[0-9+() -]{10,20}$/', $phone)
                && $phoneDigitCount >= 10 && $phoneDigitCount <= 15;
            if (!$validTrackingInput) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_tracking_input', 'message' => 'Order number or phone format is invalid.']);
                exit;
            }
            \RateLimiter::enforce('guest_order_tracking_api', (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'), 8, 15);
            $order = $validTrackingInput ? OrderManager::getByOrderNumber($orderNumber) : null;
            if ($order && $trackingPhoneKey($order['customer_phone'] ?? '') !== ''
                && hash_equals($trackingPhoneKey($order['customer_phone'] ?? ''), $trackingPhoneKey($phone))) {
                // Return only shipment tracking fields, never the full order row
                // with customer PII, shipping address, payment and totals.
                echo json_encode(['success' => true, 'order' => [
                    'order_number' => (string)($order['order_number'] ?? ''),
                    'status' => (string)($order['status'] ?? ''),
                    'fulfillment_status' => (string)($order['fulfillment_status'] ?? ''),
                    'tracking_number' => (string)($order['tracking_number'] ?? ($order['awb_number'] ?? '')),
                    'courier_name' => (string)($order['courier_name'] ?? ''),
                    'created_at' => (string)($order['created_at'] ?? ''),
                    'updated_at' => (string)($order['updated_at'] ?? ''),
                ]]);
            } else {
                // Deliberately identical for "no such order" and "wrong phone",
                // so this cannot be used to test whether an order exists.
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'No order found for that order number and phone number.']);
            }
            exit;
        }

        // Everything below reads other people's orders in bulk, so it is
        // admin-only. None of these had any authentication: a bare
        // GET /api/orders.php returned OrderManager::getAll() — every order in
        // the shop with customer names, phone numbers and totals — and
        // ?phone= let anyone dump a given customer's full order history.
        dt_api_require_admin('read order records');

        if (!empty($orderNumber)) {
            $order = OrderManager::getByOrderNumber($orderNumber);
            if ($order) {
                echo json_encode(['success' => true, 'order' => $order]);
            } else {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Order not found.']);
            }
            exit;
        }

        if (!empty($phone)) {
            $orders = OrderManager::getByPhone($phone);
            echo json_encode(['success' => true, 'count' => count($orders), 'orders' => $orders]);
            exit;
        }

        echo json_encode(['success' => true, 'orders' => OrderManager::getAll()]);
        exit;
    }

    // Order Actions (Create, Update Status, Delete)
    if ($method === 'POST') {
        $rawInput = file_get_contents('php://input');
        $jsonData = json_decode($rawInput, true);
        $data = is_array($jsonData) ? $jsonData : $_POST;
        if (empty($data) && !empty($rawInput)) {
            parse_str($rawInput, $data);
        }

        $rawAction = $data['action'] ?? 'create';
        if (!is_string($rawAction) || strlen($rawAction) > 30) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Order action must be bounded plain text.']);
            exit;
        }
        $action = trim($rawAction);
        $allowedOrderActions = ['create', 'update_status', 'delete', 'bulk_delete', 'bulk_update_status', 'save_notes', 'add_note', 'update_address'];
        if (!in_array($action, $allowedOrderActions, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Order action is not supported.']);
            exit;
        }
        foreach (['csrf_token' => 512, 'order_number' => 50, 'status' => 40, 'tracking_number' => 100, 'courier_name' => 100,
            'reason' => 500, 'notes' => 10000, 'note' => 5000, 'customer_name' => 150,
            'customer_phone' => 30, 'customer_email' => 150, 'shipping_address' => 2000, 'shipping_city' => 100,
            'shipping_state' => 100, 'shipping_pincode' => 10, 'billing_name' => 150,
            'billing_gstin' => 20, 'billing_address' => 2000, 'billing_city' => 100,
            'billing_state' => 100, 'billing_pincode' => 10, 'channel' => 30,
            'payment_method' => 30, 'idempotency_key' => 64] as $field => $maxLength) {
            if (!array_key_exists($field, $data)) continue;
            if (!is_string($data[$field]) || strlen($data[$field]) > $maxLength) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Order field must be bounded plain text.']);
                exit;
            }
        }
        foreach (['order_id', 'id'] as $field) {
            if (!array_key_exists($field, $data)) continue;
            $value = $data[$field];
            if (!(is_int($value) && $value >= 0 && $value <= 9999999999)
                && !(is_string($value) && $value !== '' && strlen($value) <= 128 && preg_match('/^[A-Za-z0-9_-]+$/D', $value))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_order_id', 'field' => $field, 'message' => 'Order ID must be a bounded identifier.']);
                exit;
            }
        }
        if ($action === 'create' && isset($data['order_number']) && $data['order_number'] !== ''
            && !preg_match('/^[A-Za-z0-9_-]{1,50}$/D', $data['order_number'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_order_number', 'field' => 'order_number', 'message' => 'Order number must be a bounded identifier.']);
            exit;
        }
        $isValidShippingAmount = static function (mixed $value): bool {
            if (is_int($value) || is_float($value)) {
                $number = (float)$value;
                return is_finite($number) && $number >= 0 && $number <= 1000000
                    && round($number, 2) === $number;
            }
            return is_string($value)
                && preg_match('/^[0-9]{1,7}(?:\\.[0-9]{1,2})?$/D', $value)
                && (float)$value <= 1000000;
        };
        if (array_key_exists('shipping', $data)) {
            $shipping = $data['shipping'];
            if (!$isValidShippingAmount($shipping)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_amount', 'field' => 'shipping', 'message' => 'Shipping fee must be within the configured limit and use at most two decimal places.']);
                exit;
            }
        }
        if (in_array($action, ['bulk_delete', 'bulk_update_status'], true)) {
            $ids = $data['order_ids'] ?? ($data['ids'] ?? null);
            if (!is_array($ids) || !array_is_list($ids) || count($ids) < 1 || count($ids) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_order_ids', 'message' => 'Bulk order actions require a list of 1 to 100 IDs.']);
                exit;
            }
            foreach ($ids as $orderIdValue) {
                if (!(is_int($orderIdValue) && $orderIdValue > 0 && $orderIdValue <= 9999999999)
                    && !(is_string($orderIdValue) && preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $orderIdValue))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_order_ids', 'message' => 'Bulk order IDs must be bounded scalar identifiers.']);
                    exit;
                }
            }
        }
        if ($action === 'create' && array_key_exists('items', $data)) {
            $items = $data['items'];
            if (is_string($items) && strlen($items) <= 50000) $items = json_decode($items, true);
            if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_items', 'message' => 'Order items must be a list of 1 to 100 rows.']);
                exit;
            }
            foreach ($items as $item) {
                if (!is_array($item)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_items', 'message' => 'Each order item must be an object.']);
                    exit;
                }
                $productId = $item['product_id'] ?? ($item['id'] ?? null);
                $quantity = $item['quantity'] ?? ($item['qty'] ?? 1);
                if ((!(is_int($productId) && $productId > 0 && $productId <= 9999999999) && !(is_string($productId) && preg_match('/^[1-9][0-9]{0,9}$/D', $productId)))
                    || (!(is_int($quantity) && $quantity > 0 && $quantity <= 1000000) && !(is_string($quantity) && preg_match('/^[1-9][0-9]{0,6}$/D', $quantity)))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_items', 'message' => 'Each order item requires a valid product ID and positive quantity.']);
                    exit;
                }
                if (array_key_exists('variant_id', $item) && (!(is_int($item['variant_id']) && $item['variant_id'] >= 0 && $item['variant_id'] <= 9999999999)
                    && !(is_string($item['variant_id']) && preg_match('/^[0-9]{1,10}$/D', $item['variant_id'])))) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_items', 'message' => 'Order item variant ID must be a non-negative integer.']);
                    exit;
                }
                foreach (['sku' => 128, 'title' => 200] as $itemField => $maxLength) {
                    if (array_key_exists($itemField, $item) && (!is_string($item[$itemField]) || strlen($item[$itemField]) > $maxLength)) {
                        http_response_code(400);
                        echo json_encode(['success' => false, 'error' => 'invalid_items', 'message' => 'Order item text must be bounded plain text.']);
                        exit;
                    }
                }
            }
            $data['items'] = $items;
        }

        // Update Order Status / Tracking
        if ($action === 'update_status') {
            // Admin-only: the caller is the admin order screen
            // (admin/orders/assets/js/order-status.js). Unauthenticated, this let
            // anyone mark any order paid, dispatched or cancelled.
            dt_api_require_admin('update an order');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);

            $orderId = $data['order_id'] ?? ($data['id'] ?? '');
            $rawStatus = $data['status'] ?? 'processing';
            $rawTracking = $data['tracking_number'] ?? null;
            $rawCourier = $data['courier_name'] ?? null;
            $rawReason = $data['reason'] ?? '';
            if ((!is_string($orderId) && !is_int($orderId)) || !is_string($rawStatus)
                || ($rawTracking !== null && !is_string($rawTracking))
                || ($rawCourier !== null && !is_string($rawCourier))
                || !is_string($rawReason)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Order status fields must use plain text values and a valid order ID.']);
                exit;
            }
            $orderId = trim((string)$orderId);
            $status = trim($rawStatus);
            $tracking = $rawTracking !== null && trim($rawTracking) !== '' ? trim($rawTracking) : null;
            $courier = $rawCourier !== null && trim($rawCourier) !== '' ? trim($rawCourier) : null;
            $reason = trim($rawReason);

            if (strlen($reason) > 500 || ($tracking !== null && strlen($tracking) > 100) || ($courier !== null && strlen($courier) > 100)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Tracking and carrier values are limited to 100 characters; reason text is limited to 500 characters.']);
                exit;
            }

            if ($orderId === '' || strlen($orderId) > 128 || $status === '') {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'A valid order ID and fulfillment status are required.']);
                exit;
            }

            $adminActor = is_array($_SESSION['admin_user'] ?? null)
                ? trim((string)($_SESSION['admin_user']['name'] ?? $_SESSION['admin_user']['email'] ?? ''))
                : '';
            if ($adminActor === '') {
                $adminId = (int)($_SESSION['admin_user']['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
                $adminActor = $adminId > 0 ? 'Admin #' . $adminId : 'Admin';
            }
            if (Database::getConnection() === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Order status storage is unavailable; no status was changed.']);
                exit;
            }
            $ok = OrderManager::updateStatus($orderId, $status, $tracking, $courier, $adminActor, $reason);
            $updatedOrder = $ok ? OrderManager::getOrderDetails($orderId) : null;
            echo json_encode([
                'success' => $ok, 
                'order_id' => $orderId, 
                'status' => $status, 
                'order' => $updatedOrder,
                'message' => $ok ? 'Order fulfillment status saved. Payment status and WhatsApp notifications were not changed.' : 'Order status was not changed. Check the current stage, shipment evidence, and delivery/return/cancellation prerequisites.'
            ]);
            exit;
        }

        // Delete Order (Single)
        if ($action === 'delete') {
            // Admin-only, and irreversible.
            dt_api_require_admin('delete an order');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);

            $orderId = $data['order_id'] ?? ($data['id'] ?? '');
            if (!is_scalar($orderId) || trim((string)$orderId) === '' || strlen((string)$orderId) > 128) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'A valid order ID is required for deletion.']);
                exit;
            }
            if (Database::getConnection() === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Order storage is unavailable; no order was deleted.']);
                exit;
            }
            $ok = OrderManager::deleteOrder($orderId);
            echo json_encode(['success' => $ok, 'order_id' => $orderId, 'message' => $ok
                ? 'Order permanently deleted.'
                : 'Order was not deleted. It may be paid, have a payment attempt or unreleased stock reservation, or a related-record deletion failed.']);
            exit;
        }

        // Bulk Delete Orders (Multi-Select)
        if ($action === 'bulk_delete') {
            dt_api_require_admin('bulk delete orders');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);

            $orderIds = $data['order_ids'] ?? ($data['ids'] ?? []);
            if (!is_array($orderIds) || empty($orderIds)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Valid array of order IDs required for bulk deletion.']);
                exit;
            }
            if (count($orderIds) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Bulk deletion is limited to 100 orders per request.']);
                exit;
            }
            if (Database::getConnection() === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Order storage is unavailable; no orders were deleted.']);
                exit;
            }
            $result = OrderManager::bulkDeleteOrders($orderIds);
            if (!empty($result['message']) && empty($result['success'])) {
                http_response_code(400);
            }
            echo json_encode([
                'success' => $result['success'],
                'deleted_count' => $result['deleted_count'],
                'failed_count' => $result['failed_count'],
                'deleted_ids' => $result['deleted_ids'],
                'failed_ids' => $result['failed_ids'],
                'partial' => $result['partial'],
                'message' => $result['message'] ?? ($result['partial']
                    ? "Deleted {$result['deleted_count']} order(s); {$result['failed_count']} could not be deleted."
                    : ($result['success']
                        ? "Successfully permanently deleted {$result['deleted_count']} order(s) from database."
                        : 'No selected orders could be deleted.'))
            ]);
            exit;
        }

        // Bulk Update Status (Multi-Select)
        if ($action === 'bulk_update_status') {
            dt_api_require_admin('bulk update order status');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);

            $orderIds = $data['order_ids'] ?? ($data['ids'] ?? []);
            $rawStatus = $data['status'] ?? 'processing';
            if (!is_string($rawStatus) || strlen($rawStatus) > 40) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'A valid fulfillment status is required.']);
                exit;
            }
            $status = trim($rawStatus);

            if (!is_array($orderIds) || empty($orderIds)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Valid array of order IDs required for bulk update.']);
                exit;
            }

            if (count($orderIds) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Bulk status updates are limited to 100 orders per request.']);
                exit;
            }

            $adminActor = is_array($_SESSION['admin_user'] ?? null)
                ? trim((string)($_SESSION['admin_user']['name'] ?? $_SESSION['admin_user']['email'] ?? ''))
                : '';
            if ($adminActor === '') {
                $adminId = (int)($_SESSION['admin_user']['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
                $adminActor = $adminId > 0 ? 'Admin #' . $adminId : 'Admin';
            }
            if (Database::getConnection() === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Order status storage is unavailable; no orders were changed.']);
                exit;
            }
            $result = OrderManager::bulkUpdateStatus($orderIds, $status, null, null, $adminActor);
            if (!empty($result['message']) && empty($result['success'])) {
                http_response_code(400);
            }
            echo json_encode([
                'success' => $result['success'],
                'updated_count' => $result['updated_count'],
                'failed_count' => $result['failed_count'],
                'updated_ids' => $result['updated_ids'],
                'failed_ids' => $result['failed_ids'],
                'partial' => $result['partial'],
                'status' => $status,
                'message' => $result['message'] ?? ($result['partial']
                    ? "Updated {$result['updated_count']} order(s); {$result['failed_count']} could not be updated."
                    : ($result['success']
                        ? "Successfully updated {$result['updated_count']} order(s) to " . strtoupper(str_replace('_', ' ', $status)) . " in live database."
                        : 'No selected orders could be updated.'))
            ]);
            exit;
        }

        // Save / Update Internal Order Notes in MariaDB
        if ($action === 'save_notes' || $action === 'add_note') {
            dt_api_require_admin('update order notes');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);
            $rawOrderId = $data['order_id'] ?? ($data['id'] ?? '');
            if (!is_scalar($rawOrderId) || trim((string)$rawOrderId) === '' || strlen((string)$rawOrderId) > 128) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'A valid order ID is required.']);
                exit;
            }
            $orderId = trim((string)$rawOrderId);
            $pdo = Database::getConnection();
            if ($pdo === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Database unavailable.']);
                exit;
            }
            $notesRaw = $data['notes'] ?? ($data['note'] ?? '');
            if (!is_array($notesRaw) || count($notesRaw) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Notes must be a list containing no more than 100 entries.']);
                exit;
            }
            $deleteNoteIds = $data['delete_note_ids'] ?? [];
            if (!is_array($deleteNoteIds) || count($deleteNoteIds) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid note deletion request.']);
                exit;
            }
            $deleteNoteIds = array_values(array_unique(array_filter(array_map(
                static fn($id): string => is_scalar($id) ? trim((string)$id) : '',
                $deleteNoteIds
            ), static fn(string $id): bool => $id !== '' && strlen($id) <= 80)));

            $ownsTransaction = false;
            try {
                if (!$pdo->inTransaction()) {
                    $pdo->beginTransaction();
                    $ownsTransaction = true;
                }
                $lockClause = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                $savedOrder = null;
                $find = $pdo->prepare("SELECT id, order_number, notes FROM orders WHERE order_number = ? LIMIT 1{$lockClause}");
                $find->execute([$orderId]);
                $savedOrder = $find->fetch(PDO::FETCH_ASSOC) ?: null;
                if (ctype_digit($orderId)) {
                    $numericId = ltrim($orderId, '0');
                    $numericId = $numericId === '' ? '0' : $numericId;
                    $maxId = (string)PHP_INT_MAX;
                    $withinIdRange = strlen($numericId) < strlen($maxId)
                        || (strlen($numericId) === strlen($maxId) && strcmp($numericId, $maxId) <= 0);
                    if (!$savedOrder && $withinIdRange && (int)$numericId > 0) {
                        $find = $pdo->prepare("SELECT id, order_number, notes FROM orders WHERE id = ? LIMIT 1{$lockClause}");
                        $find->execute([(int)$numericId]);
                        $savedOrder = $find->fetch(PDO::FETCH_ASSOC) ?: null;
                    }
                }
                if (!$savedOrder) {
                    if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                    http_response_code(404);
                    echo json_encode(['success' => false, 'message' => 'Order was not found; no notes were saved.']);
                    exit;
                }

                $storedNotes = (string)($savedOrder['notes'] ?? '');
                $decodedStored = json_decode($storedNotes, true);
                if (!is_array($decodedStored) && trim($storedNotes) !== '') {
                    $legacyText = trim(preg_replace('/\[(?:stock_reserved|stock_released|paid_order_cancel_refund_required|late_payment_after_cancel_refund_required|duplicate_payment_capture_refund_required|duplicate_utr_review_required)\]/', '', $storedNotes) ?? $storedNotes);
                    $decodedStored = $legacyText !== '' ? [[
                        'id' => 'note_1', 'author' => 'Admin Staff', 'role' => 'Staff Note',
                        'tag' => 'Order Note', 'time' => '', 'text' => $legacyText
                    ]] : [];
                }
                $existingById = [];
                $oldPosition = 0;
                foreach (is_array($decodedStored) ? $decodedStored : [] as $oldNote) {
                    $oldPosition++;
                    if (is_array($oldNote) && !empty($oldNote['text'])) {
                        $oldNoteId = is_scalar($oldNote['id'] ?? null) ? trim((string)$oldNote['id']) : '';
                        if ($oldNoteId === '') $oldNoteId = 'note_' . $oldPosition;
                        $oldNote['id'] = $oldNoteId;
                        $existingById[$oldNoteId] = $oldNote;
                    }
                }
                preg_match_all('/\[(?:stock_reserved|stock_released|paid_order_cancel_refund_required|late_payment_after_cancel_refund_required|duplicate_payment_capture_refund_required|duplicate_utr_review_required)\]/', $storedNotes, $markerMatches);
                $systemMarkers = array_values(array_unique($markerMatches[0] ?? []));
                $adminSession = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
                $adminName = trim((string)($adminSession['name'] ?? $adminSession['email'] ?? ''));
                if ($adminName === '') {
                    $adminId = (int)($adminSession['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
                    $adminName = $adminId > 0 ? 'Admin #' . $adminId : 'Admin';
                }
                $adminRole = trim((string)($adminSession['role'] ?? $_SESSION['admin_role'] ?? 'Administrator')) ?: 'Administrator';
                $allowedTags = ['Dispatch Verification', 'QC Audit', 'Payment Verification', 'Customer Follow-up', 'Urgent Attention', 'Drawer Note', 'Order Note'];
                $normalizedNotes = [];
                $seenNoteIds = [];
                $includedExistingIds = [];
                foreach ($notesRaw as $note) {
                    if (!is_array($note)) {
                        http_response_code(400);
                        throw new InvalidArgumentException('Each note must be a structured note entry.');
                    }
                    if (!is_string($note['text'] ?? null)) {
                        http_response_code(400);
                        throw new InvalidArgumentException('Each note must contain plain text.');
                    }
                    $noteText = trim($note['text']);
                    $textLength = function_exists('mb_strlen') ? mb_strlen($noteText, 'UTF-8') : strlen($noteText);
                    if ($noteText === '' || $textLength > 2000) {
                        http_response_code(400);
                        throw new InvalidArgumentException('Each note must contain 1 to 2,000 characters.');
                    }
                    if (preg_match('/\[(?:stock_reserved|stock_released|paid_order_cancel_refund_required|late_payment_after_cancel_refund_required|duplicate_payment_capture_refund_required|duplicate_utr_review_required)\]/', $noteText)) {
                        http_response_code(400);
                        throw new InvalidArgumentException('System payment and inventory markers cannot be entered as staff notes.');
                    }
                    $noteId = is_scalar($note['id'] ?? null) ? trim((string)$note['id']) : '';
                    if ($noteId === '' || strlen($noteId) > 80) $noteId = bin2hex(random_bytes(12));
                    if (isset($seenNoteIds[$noteId])) {
                        http_response_code(400);
                        throw new InvalidArgumentException('Each saved note must have a unique identifier.');
                    }
                    $seenNoteIds[$noteId] = true;
                    if (isset($existingById[$noteId])) {
                        $normalizedNotes[] = $existingById[$noteId];
                        $includedExistingIds[$noteId] = true;
                        continue;
                    }
                    $tag = is_string($note['tag'] ?? null) ? trim($note['tag']) : 'Order Note';
                    $normalizedNotes[] = [
                        'id' => $noteId,
                        'author' => $adminName,
                        'role' => $adminRole,
                        'tag' => in_array($tag, $allowedTags, true) ? $tag : 'Order Note',
                        'time' => date('Y-m-d H:i:s'),
                        'text' => $noteText,
                    ];
                }
                foreach ($existingById as $existingId => $existingNote) {
                    if (!isset($includedExistingIds[$existingId]) && !in_array($existingId, $deleteNoteIds, true)) {
                        $normalizedNotes[] = $existingNote;
                    }
                }
                if (count($normalizedNotes) > 100) {
                    http_response_code(400);
                    throw new InvalidArgumentException('An order can contain no more than 100 staff notes.');
                }
                if ($systemMarkers !== []) $normalizedNotes[] = ['_system_flags' => $systemMarkers];
                $notesVal = json_encode($normalizedNotes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                if (strlen($notesVal) > 64000) {
                    http_response_code(400);
                    throw new InvalidArgumentException('The saved note history exceeds the 64 KB limit.');
                }
                $update = $pdo->prepare('UPDATE orders SET notes = ?, updated_at = NOW() WHERE id = ?');
                $update->execute([$notesVal, (int)$savedOrder['id']]);
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->commit();
                echo json_encode(['success' => true, 'order_id' => $orderId, 'note_count' => count($normalizedNotes) - ($systemMarkers !== [] ? 1 : 0), 'message' => 'Order notes saved.']);
            } catch (InvalidArgumentException) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                echo json_encode(['success' => false, 'message' => 'Notes were invalid or exceeded the allowed limits. No changes were saved.']);
            } catch (Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Order notes save failed: ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Order notes could not be saved. Please retry.']);
            }
            exit;
        }

        // Update Order Shipping Address & Consignee in MariaDB
        if ($action === 'update_address') {
            dt_api_require_admin('update order shipping and billing addresses');
            dt_api_require_csrf($data['csrf_token'] ?? null, $data);
            $orderId = trim((string)($data['order_id'] ?? ($data['id'] ?? '')));
            $fields = [
                'customer_name' => trim((string)($data['customer_name'] ?? '')),
                'customer_phone' => trim((string)($data['customer_phone'] ?? '')),
                'shipping_address' => trim((string)($data['shipping_address'] ?? '')),
                'shipping_city' => trim((string)($data['shipping_city'] ?? '')),
                'shipping_state' => trim((string)($data['shipping_state'] ?? '')),
                'shipping_pincode' => trim((string)($data['shipping_pincode'] ?? '')),
                'billing_name' => trim((string)($data['billing_name'] ?? '')),
                'billing_gstin' => strtoupper(trim((string)($data['billing_gstin'] ?? ''))),
                'billing_address' => trim((string)($data['billing_address'] ?? '')),
                'billing_city' => trim((string)($data['billing_city'] ?? '')),
                'billing_state' => trim((string)($data['billing_state'] ?? '')),
                'billing_pincode' => trim((string)($data['billing_pincode'] ?? '')),
            ];
            if ($orderId === '' || in_array('', array_intersect_key($fields, array_flip([
                'customer_name', 'customer_phone', 'shipping_address', 'shipping_city', 'shipping_state', 'shipping_pincode',
                'billing_name', 'billing_address', 'billing_city', 'billing_state', 'billing_pincode'
            ])), true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Complete all required shipping and billing fields before saving.']);
                exit;
            }
            $maxLengths = ['customer_name' => 150, 'customer_phone' => 20, 'shipping_address' => 2000, 'shipping_city' => 100, 'shipping_state' => 100, 'shipping_pincode' => 10, 'billing_name' => 150, 'billing_gstin' => 20, 'billing_address' => 2000, 'billing_city' => 100, 'billing_state' => 100, 'billing_pincode' => 10];
            foreach ($maxLengths as $field => $maxLength) {
                $fieldLength = function_exists('mb_strlen') ? mb_strlen($fields[$field], 'UTF-8') : strlen($fields[$field]);
                if ($fieldLength > $maxLength) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'message' => 'One or more address fields exceed their allowed length.']);
                    exit;
                }
            }
            if (!preg_match('/^[0-9]{6}$/', $fields['shipping_pincode']) || !preg_match('/^[0-9]{6}$/', $fields['billing_pincode'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Enter a valid six-digit shipping and billing pincode.']);
                exit;
            }
            if (!preg_match('/^[+0-9().\-\s]{7,20}$/', $fields['customer_phone'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Enter a valid contact phone number.']);
                exit;
            }
            if ($fields['billing_gstin'] !== '' && !preg_match('/^[0-9A-Z]{15}$/', $fields['billing_gstin'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'GSTIN must contain 15 letters or digits.']);
                exit;
            }
            $pdo = Database::getConnection();
            if ($pdo === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Database unavailable.']);
                exit;
            }
            try {
                $columnNames = array_keys($fields);
                $columnMarks = implode(',', array_fill(0, count($columnNames), '?'));
                $exists = $pdo->prepare('SELECT id FROM orders WHERE order_number = ? LIMIT 1');
                $exists->execute([$orderId]);
                $orderDbId = (int)$exists->fetchColumn();
                if ($orderDbId <= 0 && ctype_digit($orderId)) {
                    $numericId = ltrim($orderId, '0');
                    $numericId = $numericId === '' ? '0' : $numericId;
                    if (strlen($numericId) <= 18) {
                        $exists = $pdo->prepare('SELECT id FROM orders WHERE id = ? LIMIT 1');
                        $exists->execute([(int)$numericId]);
                        $orderDbId = (int)$exists->fetchColumn();
                    }
                }
                if ($orderDbId <= 0) {
                    http_response_code(404);
                    echo json_encode(['success' => false, 'message' => 'Saved order not found.']);
                    exit;
                }
                $pdo->beginTransaction();
                $sql = 'UPDATE orders SET ' . implode(', ', array_map(static fn($column) => "`{$column}` = ?", $columnNames)) . ', updated_at = NOW() WHERE id = ?';
                $st = $pdo->prepare($sql);
                $ok = $st->execute(array_merge(array_values($fields), [$orderDbId]));
                if (!$ok) throw new RuntimeException('Address update did not complete.');
                $pdo->commit();
            } catch (\Throwable $addressError) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Order address update failed: ' . $addressError->getMessage());
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Address changes could not be saved. Confirm the latest order-address database migration is applied, then retry.']);
                exit;
            }
            \DTBrand\AuditManager::logQuick('order', 'order_address_updated', [
                'order_id' => $orderDbId,
                'updated_fields' => array_keys($fields),
            ]);
            echo json_encode(['success' => true, 'order_id' => $orderId, 'shipping_address' => $fields['shipping_address'], 'billing_address' => $fields['billing_address'], 'message' => 'Shipping and billing details saved to this order.']);
            exit;
        }

        // Create Order
        if (!empty($data['items']) && is_string($data['items'])) {
            $data['items'] = json_decode($data['items'], true);
        }

        if (empty($data['items']) || !is_array($data['items'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Order must contain items array.']);
            exit;
        }

        // Every non-admin request must pass the full server-authoritative
        // checkout pipeline, even when it omits required contact/address data.
        // Otherwise an incomplete payload could fall through to the lower-level
        // order service and set payment_status=paid directly.
        if (!dt_api_is_admin()) {
            $idempotencyKey = trim((string)($data['idempotency_key'] ?? ''));
            if (empty($idempotencyKey)) {
                $rawHeaderKey = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? '');
                if (!is_string($rawHeaderKey)) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_idempotency_key', 'message' => 'Idempotency key must be plain text.']);
                    exit;
                }
                $idempotencyKey = trim($rawHeaderKey);
                if (strlen($idempotencyKey) > 64) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_idempotency_key', 'message' => 'Idempotency key must not exceed 64 characters.']);
                    exit;
                }
            }

            $checkoutRes = CheckoutManager::processCheckout($data, $idempotencyKey ?: null);
            if (!empty($checkoutRes['success'])) {
                echo json_encode([
                    'success' => true,
                    'order'   => [
                        'id'             => $checkoutRes['order_id'],
                        'order_number'   => $checkoutRes['order_number'],
                        'customer_name'  => $checkoutRes['customer_name'],
                        'customer_phone' => $checkoutRes['customer_phone'],
                        'total_amount'   => $checkoutRes['grand_total'],
                        'payment_method' => $checkoutRes['payment_method'],
                        'payment_status' => $checkoutRes['payment_status'],
                        'pricing'        => $checkoutRes['pricing'],
                        'reused'         => $checkoutRes['reused_session']
                    ],
                    'checkout' => $checkoutRes,
                    'message'  => $checkoutRes['message']
                ], JSON_PRETTY_PRINT);
            } else {
                http_response_code(($checkoutRes['step'] ?? 0) === 12 ? 503 : 400);
                echo json_encode([
                    'success' => false,
                    'step'    => $checkoutRes['step'] ?? null,
                    'message' => $checkoutRes['error'] ?? 'Checkout validation failed.',
                    'errors'  => $checkoutRes['errors'] ?? [$checkoutRes['error'] ?? 'Validation error'],
                    'idempotency_conflict' => !empty($checkoutRes['idempotency_conflict'])
                ], JSON_PRETTY_PRINT);
            }
            exit;
        }

        dt_api_require_admin('create orders');
        dt_api_require_csrf($data['csrf_token'] ?? null, $data);

        // Manual order creation cannot assert that money was captured/refunded
        // or that a shipment was delivered. Those states require their own
        // verified payment and fulfilment workflows.
        $orderDb = Database::getConnection();
        if ($orderDb === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'message' => 'Order creation is unavailable because live database storage is not connected.']);
            exit;
        }

        $manualChannel = strtolower(trim((string)($data['channel'] ?? 'retail')));
        $manualPaymentMethod = strtolower(trim((string)($data['payment_method'] ?? '')));
        $allowedManualChannels = ['retail', 'wholesale', 'retailer', 'reseller', 'whatsapp'];
        $allowedManualMethods = ['direct_upi', 'razorpay', 'cashfree', 'cod', 'bank_transfer', 'whatsapp_pay', 'credit'];
        if (!in_array($manualChannel, $allowedManualChannels, true)
            || !in_array($manualPaymentMethod, $allowedManualMethods, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Select a supported order channel and payment method.']);
            exit;
        }

        if ($manualPaymentMethod === 'credit' && !in_array($manualChannel, ['wholesale', 'retailer'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Trade credit is available only for wholesale and retailer orders.']);
            exit;
        }

        $customerName = trim((string)($data['customer_name'] ?? ''));
        $customerPhone = trim((string)($data['customer_phone'] ?? ''));
        $customerEmail = trim((string)($data['customer_email'] ?? ''));
        $shippingAddress = trim((string)($data['shipping_address'] ?? ''));
        if ($customerName === '' || strlen($customerName) > 150 || $customerPhone === '' || strlen($customerPhone) > 20
            || $shippingAddress === '' || strlen($shippingAddress) > 2000
            || ($customerEmail !== '' && (strlen($customerEmail) > 150 || filter_var($customerEmail, FILTER_VALIDATE_EMAIL) === false))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Enter a valid customer name, phone, and email address.']);
            exit;
        }

        if (count($data['items']) > 100) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'An order can contain no more than 100 line items.']);
            exit;
        }
        foreach ($data['items'] as $item) {
            $productId = filter_var($item['id'] ?? ($item['product_id'] ?? null), FILTER_VALIDATE_INT);
            $quantity = filter_var($item['quantity'] ?? ($item['qty'] ?? null), FILTER_VALIDATE_INT);
            if ($productId === false || $productId < 1 || $quantity === false || $quantity < 1 || $quantity > 1000000) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Each line item must use a valid product and a positive whole-number quantity.']);
                exit;
            }
        }

        $shippingFee = $data['shipping'] ?? 0;
        if (!$isValidShippingAmount($shippingFee)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Shipping fee must be between ₹0 and ₹10,00,000 with at most two decimal places.']);
            exit;
        }

        $data['channel'] = $manualChannel;
        $data['payment_method'] = $manualPaymentMethod;
        $data['payment_status'] = $manualPaymentMethod === 'credit' ? 'credit' : 'pending';
        $data['fulfillment_status'] = 'processing';
        $data['shipping'] = (float)$shippingFee;
        $data['customer_name'] = $customerName;
        $data['customer_phone'] = $customerPhone;
        $data['customer_email'] = $customerEmail;
        $data['shipping_address'] = $shippingAddress;
        $res = OrderManager::createOrder($data);
        if ($res['success']) {
            echo json_encode([
                'success' => true,
                'order' => $res,
                'message' => 'Order successfully created in live database.'
            ], JSON_PRETTY_PRINT);
        } else {
            http_response_code(400);
            echo json_encode($res, JSON_PRETTY_PRINT);
        }
        exit;
    }

} catch (\Throwable $e) {
    error_log('Orders API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'The order service could not complete this request. Please try again shortly.']);
}
