<?php
/**
 * api/retailer.php — Retailer B2B Live Database & Dashboard API
 * DT Brand's & Jai Hanuman Tex — Live Production Standard
 */

require_once __DIR__ . '/cors.php';
cors_json();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/CustomerManager.php';
require_once __DIR__ . '/../src/OrderManager.php';
require_once __DIR__ . '/../src/ProductCatalog.php';
require_once __DIR__ . '/../src/RateLimiter.php';
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_b2b_helpers.php';

use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\CustomerManager;
use DTBrand\OrderManager;
use DTBrand\ProductCatalog;

try {
    Auth::initSession();
    $pdo = Database::getConnection();
    $rawInput = file_get_contents('php://input');
    $decodedInput = json_decode($rawInput, true);
    $jsonData = is_array($decodedInput) ? $decodedInput : [];
    $data = !empty($jsonData) ? $jsonData : $_REQUEST;

    $rawAction = $data['action'] ?? ($_GET['action'] ?? 'get_dashboard');
    if (!is_string($rawAction) || strlen($rawAction) > 60) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
        exit;
    }
    $action = trim($rawAction);
    $validationData = array_merge($_GET, $data);
    foreach (['user_id', 'customer_id', 'product_id', 'id', 'address_id', 'transaction_id'] as $field) {
        if (!array_key_exists($field, $validationData)) continue;
        $value = $validationData[$field];
        if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => $field, 'message' => 'Retailer customer, product, and address IDs must be non-negative integers.']);
            exit;
        }
    }
    foreach (['csrf_token', '_csrf', 'phone', 'name', 'company_name', 'business_name', 'shop_name', 'email', 'city', 'state', 'gstin', 'gst_number', 'pan', 'new_password', 'current_password', 'customer_phone', 'address', 'address_line1', 'address_line2', 'pincode', 'address_type', 'note', 'format', 'channel', 'payment_method', 'order_id', 'order_number'] as $field) {
        if (array_key_exists($field, $validationData) && (!is_string($validationData[$field]) || strlen($validationData[$field]) > 1000)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Retailer request field must be bounded plain text.']);
            exit;
        }
    }
    if (array_key_exists('amount', $validationData) && !dt_b2b_is_valid_wallet_amount_input($validationData['amount'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_amount', 'message' => 'Wallet amount must be a positive INR value with at most two decimal places.']);
        exit;
    }
    $currentUser = Auth::getCurrentUser();
    $allowedPortalRoles = ['retailer', 'retail'];

    // ── 1. GET DASHBOARD & USER DATA (GET/POST) ──
    if ($action === 'get_dashboard') {
        $isAdmin = dt_api_is_admin();
        if ($isAdmin) {
            dt_api_require_module_permission('customers', 'view', 'view retailer customer data');
            dt_api_require_module_permission('orders', 'view', 'view retailer orders');
        }
        $authUserId = (int)($currentUser['id'] ?? 0);
        if (!$isAdmin && $authUserId > 0) {
            $roleUser = dt_api_require_role($allowedPortalRoles, 'access the Retailer B2B dashboard');
            $authUserId = (int)($roleUser['id'] ?? $authUserId);
        }
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? $authUserId)) : $authUserId;
        $cust = null;
        $orders = [];
        $wallet = dt_b2b_get_wallet(null, 0);
        $kpis = [
            'total_orders' => 0,
            'lifetime_spend' => 0.0,
            'pending_orders' => 0,
            'tier' => 'Verified Retailer (Tier 1)',
            'credit_limit' => 0.0,
            'outstanding_balance' => 0.0
        ];

        if ($isAdmin && $userId <= 0 && $pdo !== null && !Database::isMockMode()) {
            $phoneInput = trim((string)($data['phone'] ?? ($_GET['phone'] ?? '')));
            if (!empty($phoneInput)) {
                $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phoneInput);
                if ($normalizedPhone !== null) {
                    $pStmt = $pdo->prepare("SELECT id FROM customers WHERE " . \DTBrand\PhoneNumber::sqlDigitsExpression('phone') . " LIKE ? AND type IN ('retailer', 'retail') LIMIT 1");
                    $pStmt->execute(['%' . $normalizedPhone]);
                    $pRow = $pStmt->fetch(\PDO::FETCH_ASSOC);
                    if ($pRow && !empty($pRow['id'])) {
                        $userId = (int)$pRow['id'];
                    }
                }
            }
        }

        if ($userId > 0 && $pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->prepare("SELECT id, name, business_name, phone, email, type, city, state, tier, gstin, gst_verified, pan, credit_limit, outstanding_balance, kyc_status, created_at FROM customers WHERE id = ? LIMIT 1");
                $stmt->execute([$userId]);
                $cust = $stmt->fetch(\PDO::FETCH_ASSOC);

                if ($cust) {
                    $orders = OrderManager::getByCustomerOrPhone($userId, $cust['phone'] ?? '');
                    $wallet = dt_b2b_get_wallet($pdo, $userId);

                    $spend = 0.0;
                    $pending = 0;
                    foreach ($orders as $ro) {
                        $amt = (float)($ro['total_amount'] ?? 0);
                        $spend += $amt;
                        $st = strtolower((string)($ro['status'] ?? ''));
                        if (in_array($st, ['pending', 'processing', 'unfulfilled', 'in_transit', 'dispatched', 'shipped'], true)) {
                            $pending++;
                        }
                    }

                    $kpis['total_orders'] = count($orders);
                    $kpis['lifetime_spend'] = round($spend, 2);
                    $kpis['pending_orders'] = $pending;
                    $kpis['tier'] = !empty($cust['tier']) ? $cust['tier'] : 'Verified Retailer (Tier 1)';
                    $kpis['credit_limit'] = (float)($cust['credit_limit'] ?? 0);
                    $kpis['outstanding_balance'] = (float)($cust['outstanding_balance'] ?? 0);
                }
            } catch (\Throwable $e) {
                error_log('Retailer get_dashboard error: ' . $e->getMessage());
            }
        }

        echo json_encode([
            'success' => true,
            'is_logged_in' => ($cust !== null),
            'user' => $cust,
            'kpis' => $kpis,
            'orders' => $orders,
            'wallet' => $wallet
        ]);
        exit;
    }

    // ── 1B. GET RETAILER ORDERS (GET/POST) ──
    if ($action === 'get_orders') {
        $isAdmin = dt_api_is_admin();
        $authUserId = (int)($currentUser['id'] ?? 0);
        if (!$isAdmin && $authUserId <= 0) {
            echo json_encode([
                'success' => true,
                'count' => 0,
                'orders' => []
            ]);
            exit;
        }
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Retailer orders');
        $authUserId = $isAdmin ? $authUserId : (int)($roleUser['id'] ?? $authUserId);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? $authUserId)) : $authUserId;
        $userPhone = $isAdmin ? (string)($data['phone'] ?? ($_GET['phone'] ?? ($currentUser['phone'] ?? ''))) : (string)($roleUser['phone'] ?? '');

        $orders = OrderManager::getByCustomerOrPhone($userId, $userPhone);
        echo json_encode([
            'success' => true,
            'count' => count($orders),
            'orders' => $orders
        ]);
        exit;
    }

    // ── 1C. GET SINGLE ORDER DETAILS WITH LINE ITEMS & TIMELINE (GET/POST) ──
    if ($action === 'get_order_details' || $action === 'track_order') {
        if (dt_api_is_admin()) {
            dt_api_require_module_permission('orders', 'view', 'view retailer order details');
        }
        $orderId = trim($data['order_id'] ?? ($data['id'] ?? ($_GET['id'] ?? ($_GET['order_id'] ?? ($_GET['order_number'] ?? '')))));
        if (empty($orderId)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Order ID or order number is required']);
            exit;
        }

        $order = OrderManager::getOrderDetails($orderId);
        if (!$order) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Order not found']);
            exit;
        }

        $isAdmin = dt_api_is_admin();
        $inputPhone = trim((string)($data['phone'] ?? ($_GET['phone'] ?? '')));
        if (!dt_b2b_authorize_order_view($action, $orderId, $order, $currentUser, $isAdmin, $inputPhone)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Access denied. Order details are restricted to the verified order owner.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'order' => $order
        ]);
        exit;
    }

    // ── 2. UPDATE PROFILE & PASSWORD (POST) ──
    if ($action === 'update_profile') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'update Retailer profile');
        dt_b2b_require_post_csrf($data);
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? $authUserId) : $authUserId;
        if ($userId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Please sign in to update profile']);
            exit;
        }

        $name = trim((string)($data['name'] ?? ($data['company_name'] ?? '')));
        $phone = trim((string)($data['phone'] ?? ''));
        $email = trim((string)($data['email'] ?? ''));
        $city = trim((string)($data['city'] ?? ''));
        $state = trim((string)($data['state'] ?? ''));
        $gstin = strtoupper(trim((string)($data['gstin'] ?? '')));
        $pan = strtoupper(trim((string)($data['pan'] ?? '')));

        if (empty($name) && (!empty($gstin) || isset($data['company_name']))) {
            $name = trim((string)($data['company_name'] ?? ($currentUser['name'] ?? '')));
        }

        if (empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Full Name / Enterprise Name is required']);
            exit;
        }

        $res = Auth::updateProfile($userId, [
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'city' => $city,
            'state' => $state,
            'gstin' => $gstin,
            'pan' => $pan
        ]);

        if (!$res['success']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $res['message']]);
            exit;
        }

        $newPass = trim((string)($data['new_password'] ?? ''));
        $curPass = trim((string)($data['current_password'] ?? ''));
        if (!empty($newPass)) {
            $pRes = Auth::changePassword($userId, $curPass, $newPass);
            if (!$pRes['success']) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => $pRes['message']]);
                exit;
            }
        }

        $freshUser = CustomerManager::getById($userId);

        echo json_encode([
            'success' => true,
            'message' => 'Retailer profile updated successfully in live database',
            'user' => $freshUser
        ]);
        exit;
    }

    // ── 3. UPDATE GST & TAX PROFILE (POST) ──
    if ($action === 'update_gst' || $action === 'save_tax_profile') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'update GST tax profile');
        dt_b2b_require_post_csrf($data);
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($data['customer_id'] ?? $authUserId)) : $authUserId;
        if ($userId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Please sign in to update GST details']);
            exit;
        }

        $compName = trim((string)($data['company_name'] ?? ($data['name'] ?? '')));
        $gstin = strtoupper(preg_replace('/\s+/', '', (string)($data['gstin'] ?? ($data['gst_number'] ?? ''))));
        $pan = strtoupper(preg_replace('/\s+/', '', (string)($data['pan'] ?? '')));

        if (!empty($gstin) && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid GSTIN format (e.g. 24AAAAA0000A1Z5)']);
            exit;
        }
        if ($pan !== '' && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $pan)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_pan', 'message' => 'Enter a valid 10-character PAN.']);
            exit;
        }

        $existingTaxProfile = CustomerManager::getById($userId);
        if ($existingTaxProfile === null) {
            $taxProfileLookupStatus = CustomerManager::getLookupStatus();
            http_response_code(in_array($taxProfileLookupStatus, ['found', 'not_found'], true) ? 404 : 503);
            echo json_encode(['success' => false, 'error' => 'tax_profile_unavailable', 'message' => 'The saved tax profile could not be confirmed. Please retry shortly.']);
            exit;
        }
        $existingType = strtolower(trim((string)($existingTaxProfile['type'] ?? '')));
        $effectivePan = array_key_exists('pan', $data) ? $pan : strtoupper(trim((string)($existingTaxProfile['pan'] ?? '')));
        if ($gstin === '' && in_array($existingType, ['wholesale', 'wholesaler', 'retailer', 'reseller'], true)
            && !preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $effectivePan)) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'trade_identity_required', 'message' => 'Keep a valid PAN on this trade account before removing its GSTIN.']);
            exit;
        }

        $updateData = ['gstin' => $gstin];
        if (array_key_exists('pan', $data)) {
            $updateData['pan'] = $pan;
        }
        if (!empty($compName)) {
            $updateData['business_name'] = $compName;
        }

        $res = Auth::updateProfile($userId, $updateData);
        if (!$res['success']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $res['message']]);
            exit;
        }

        $freshUser = CustomerManager::getById($userId);

        echo json_encode([
            'success' => true,
            'message' => 'GST and business tax profile saved.',
            'gstin' => $freshUser['gstin'] ?? $gstin,
            'pan' => $freshUser['pan'] ?? $pan,
            'company_name' => $freshUser['business_name'] ?? $compName,
            'kyc_status' => $freshUser['kyc_status'] ?? null,
            'user' => $freshUser
        ]);
        exit;
    }

    // ── 3B. SAVE ADDRESS BOOK (POST) ──
    if ($action === 'save_address') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'save Retailer address');
        dt_b2b_require_post_csrf($data);
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($data['customer_id'] ?? $authUserId)) : $authUserId;

        if ($userId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Please sign in to save address']);
            exit;
        }

        $res = Auth::saveAddress($userId, $data);
        if (!$res['success']) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => $res['message']]);
            exit;
        }

        $freshUser = CustomerManager::getById($userId);
        $addressRead = dt_b2b_read_customer_addresses($userId);
        $addresses = $addressRead['addresses'];

        echo json_encode([
            'success' => true,
            'message' => $addressRead['status'] === 'database' ? 'Address book updated successfully in live database!' : 'Address was saved, but its updated list could not be confirmed.',
            'address' => $res['address'] ?? null,
            'addresses' => $addresses,
            'addresses_status' => $addressRead['status'],
            'user' => $freshUser
        ]);
        exit;
    }

    // ── 3B-1. SET DEFAULT SHIPPING DESTINATION (POST) ──
    if ($action === 'set_default_shipping' || $action === 'set_default_address') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'update default shipping address');
        dt_b2b_require_post_csrf($data);
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($data['customer_id'] ?? $authUserId)) : $authUserId;
        $addressId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        if ($userId <= 0 || $addressId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Valid user and address ID required']);
            exit;
        }
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'address_storage_unavailable', 'message' => 'Address storage is unavailable.']);
            exit;
        }
        $mutation = dt_b2b_set_default_shipping($pdo, $userId, $addressId);
        if (!$mutation['success']) {
            http_response_code((int)$mutation['status']);
            echo json_encode(['success' => false, 'error' => 'default_address_update_failed', 'message' => $mutation['message']]);
            exit;
        }
        $addressRead = dt_b2b_read_customer_addresses($userId);
        $addresses = $addressRead['addresses'];
        echo json_encode(['success' => true, 'message' => $addressRead['status'] === 'database' ? 'Default shipping address updated successfully!' : 'Default shipping address updated, but its list could not be confirmed.', 'addresses' => $addresses, 'addresses_status' => $addressRead['status']]);
        exit;
    }

    // ── 3B-2. DELETE ADDRESS (POST) ──
    if ($action === 'delete_address' || $action === 'delete') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'delete Retailer address');
        dt_b2b_require_post_csrf($data);
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($data['customer_id'] ?? $authUserId)) : $authUserId;
        $addressId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        if ($userId <= 0 || $addressId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Valid user and address ID required']);
            exit;
        }
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'address_storage_unavailable', 'message' => 'Address storage is unavailable.']);
            exit;
        }
        $mutation = dt_b2b_delete_shipping_address($pdo, $userId, $addressId);
        if (!$mutation['success']) {
            http_response_code((int)$mutation['status']);
            echo json_encode(['success' => false, 'error' => 'address_delete_failed', 'message' => $mutation['message']]);
            exit;
        }
        $addressRead = dt_b2b_read_customer_addresses($userId);
        $addresses = $addressRead['addresses'];
        echo json_encode(['success' => true, 'message' => $addressRead['status'] === 'database' ? 'Address deleted successfully!' : 'Address deleted, but its list could not be confirmed.', 'addresses' => $addresses, 'addresses_status' => $addressRead['status']]);
        exit;
    }

    // ── 3B-3. GET ADDRESSES (GET/POST) ──
    if ($action === 'get_addresses') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Retailer addresses');
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? $authUserId)) : $authUserId;
        if ($isAdmin && $userId <= 0 && $pdo !== null && !Database::isMockMode()) {
            $phoneInput = trim((string)($data['phone'] ?? ($_GET['phone'] ?? '')));
            if (!empty($phoneInput)) {
                $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phoneInput);
                if ($normalizedPhone !== null) {
                    $pStmt = $pdo->prepare("SELECT id FROM customers WHERE " . \DTBrand\PhoneNumber::sqlDigitsExpression('phone') . " LIKE ? AND type IN ('retailer', 'retail') LIMIT 1");
                    $pStmt->execute(['%' . $normalizedPhone]);
                    $pRow = $pStmt->fetch(\PDO::FETCH_ASSOC);
                    if ($pRow && !empty($pRow['id'])) $userId = (int)$pRow['id'];
                }
            }
        }
        if ($userId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Please sign in to view addresses']);
            exit;
        }
        $addressRead = dt_b2b_read_customer_addresses($userId);
        if ($addressRead['status'] !== 'database') {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'address_data_unavailable', 'data_status' => $addressRead['status'], 'message' => 'Saved addresses could not be confirmed.']);
            exit;
        }
        echo json_encode(['success' => true, 'addresses' => $addressRead['addresses']]);
        exit;
    }

    // ── 3C. GET FRESH PROFILE DATA (GET/POST) ──
    if ($action === 'get_profile') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Retailer profile');
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? $authUserId)) : $authUserId;
        if ($isAdmin && $userId <= 0 && $pdo !== null && !Database::isMockMode()) {
            $phoneInput = trim((string)($data['phone'] ?? ($_GET['phone'] ?? '')));
            if (!empty($phoneInput)) {
                $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phoneInput);
                if ($normalizedPhone !== null) {
                    $pStmt = $pdo->prepare("SELECT id FROM customers WHERE " . \DTBrand\PhoneNumber::sqlDigitsExpression('phone') . " LIKE ? AND type IN ('retailer', 'retail') LIMIT 1");
                    $pStmt->execute(['%' . $normalizedPhone]);
                    $pRow = $pStmt->fetch(\PDO::FETCH_ASSOC);
                    if ($pRow && !empty($pRow['id'])) $userId = (int)$pRow['id'];
                }
            }
        }
        if ($userId <= 0) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Please sign in to view profile']);
            exit;
        }

        $freshUser = CustomerManager::getById($userId);
        $addressRead = dt_b2b_read_customer_addresses($userId);
        $addresses = $addressRead['addresses'];

        echo json_encode([
            'success' => true,
            'user' => $freshUser,
            'addresses' => $addresses,
            'addresses_status' => $addressRead['status']
        ]);
        exit;
    }

    // ── 4. SUBMIT KYC APPLICATION (POST) ──
    if ($action === 'apply_kyc') {
        dt_b2b_require_post_csrf($data);
        $name = trim((string)($data['name'] ?? ''));
        $shopName = trim((string)($data['shop_name'] ?? ''));
        $phone = trim((string)($data['phone'] ?? ''));
        $email = trim((string)($data['email'] ?? ''));
        $gstin = strtoupper(trim((string)($data['gstin'] ?? '')));
        $pan = strtoupper(trim((string)($data['pan'] ?? '')));
        $city = trim((string)($data['city'] ?? ''));
        $state = trim((string)($data['state'] ?? ''));
        $businessType = 'retailer';

        if (empty($phone) || empty($name)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Customer name and phone number are required']);
            exit;
        }

        $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phone);
        if ($normalizedPhone === null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_phone', 'message' => 'Enter a valid 10-digit Indian mobile number.']);
            exit;
        }
        $phone = $normalizedPhone;

        if (!empty($gstin) && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid GSTIN format (e.g. 24AAAAA0000A1Z5)']);
            exit;
        }

        $clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: 'unknown';
        \RateLimiter::enforce('retailer_kyc_apply_ip', $clientIp, 30, 15);
        \RateLimiter::enforce('retailer_kyc_apply_phone', $normalizedPhone, 5, 15);

        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'customer_storage_unavailable', 'message' => 'The retailer application could not be saved. Try again when customer storage is available.']);
            exit;
        }

        $existing = CustomerManager::getByPhone($phone);
        $lookupStatus = CustomerManager::getLookupStatus();
        if (!in_array($lookupStatus, ['found', 'not_found'], true)) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'customer_lookup_unavailable', 'message' => 'The retailer application could not be checked against existing customer records. Try again shortly.']);
            exit;
        }
        $authUserId = (int)($currentUser['id'] ?? 0);
        if ($existing && !dt_api_is_admin() && (int)$existing['id'] !== $authUserId) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'This phone is already registered. Please sign in to submit or update KYC details.']);
            exit;
        }
        if ($existing) {
            $stmt = $pdo->prepare("
                UPDATE customers
                SET name = ?, business_name = COALESCE(?, business_name), email = COALESCE(?, email),
                    gstin = COALESCE(?, gstin), pan = COALESCE(?, pan),
                    city = COALESCE(?, city), state = COALESCE(?, state), kyc_status = 'pending'
                WHERE id = ?
            ");
            $stmt->execute([
                $name,
                $shopName ?: null,
                $email ?: null,
                $gstin ?: null,
                $pan ?: null,
                $city ?: null,
                $state ?: null,
                (int)$existing['id']
            ]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO customers
                (name, business_name, phone, email, type, city, state, gstin, pan, kyc_status, tier, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'B2B Verified Tier 1', 'pending', NOW())
            ");
            $stmt->execute([
                $name,
                $shopName ?: null,
                $phone,
                $email ?: null,
                $businessType,
                $city,
                $state,
                $gstin ?: null,
                $pan ?: null
            ]);
        }

        echo json_encode([
            'success' => true,
            'message' => 'B2B Retailer KYC application submitted successfully and queued for review.',
            'status' => 'pending',
            'phone' => $phone
        ]);
        exit;
    }

    // ── 5. CHECK KYC STATUS (GET) ──
    if ($action === 'check_status') {
        $phone = trim((string)($data['phone'] ?? ($_GET['phone'] ?? '')));
        $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phone);
        if ($normalizedPhone === null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_phone', 'message' => 'Enter a valid 10-digit Indian mobile number.']);
            exit;
        }
        $clientIp = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP) ?: 'unknown';
        \RateLimiter::enforce('retailer_kyc_status_ip', $clientIp, 30, 15);
        \RateLimiter::enforce('retailer_kyc_status_phone', $normalizedPhone, 5, 15);
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'customer_storage_unavailable', 'message' => 'Retailer verification status is temporarily unavailable.']);
            exit;
        }

        $cust = CustomerManager::getByPhone($normalizedPhone);
        $lookupStatus = CustomerManager::getLookupStatus();
        if (!in_array($lookupStatus, ['found', 'not_found'], true)) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'customer_lookup_unavailable', 'message' => 'Retailer verification status could not be confirmed. Try again shortly.']);
            exit;
        }

        echo json_encode([
            'success' => true,
            'kyc_status' => $cust['kyc_status'] ?? 'unverified',
            'is_verified' => (($cust['kyc_status'] ?? '') === 'verified'),
            'tier' => $cust['tier'] ?? null
        ]);
        exit;
    }

    // ── 6. WALLET LEDGER & TOP-UP / WITHDRAWAL REQUESTS ──
    if ($action === 'get_wallet') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Retailer wallet', false);
        $userId = (int)($roleUser['id'] ?? 0);
        echo json_encode(['success' => true, 'wallet' => dt_b2b_get_wallet($pdo, $userId)]);
        exit;
    }

    if ($action === 'wallet_topup_request' || $action === 'wallet_withdraw_request') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'manage Retailer wallet', false);
        dt_b2b_require_post_csrf($data);
        $userId = (int)($roleUser['id'] ?? 0);
        if ($userId <= 0 || $pdo === null || Database::isMockMode()) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Wallet unavailable in current session.']);
            exit;
        }
        $amount = (float)($data['amount'] ?? 0);
        $channel = trim((string)($data['channel'] ?? 'rtgs'));
        $kind = ($action === 'wallet_withdraw_request') ? 'withdraw' : 'topup';
        $note = trim((string)($data['note'] ?? ($kind === 'topup' ? ('Retailer wallet top-up request via ' . strtoupper($channel)) : 'Retailer bank payout request')));
        $wRes = dt_b2b_submit_wallet_request($pdo, $userId, $kind, $amount, $note);
        if (empty($wRes['success'])) {
            http_response_code(400);
            echo json_encode($wRes);
            exit;
        }
        echo json_encode([
            'success' => true,
            'message' => $kind === 'topup'
                ? 'Wallet recharge request ₹' . number_format($amount) . ' submitted for payment verification.'
                : 'Payout withdrawal request ₹' . number_format($amount) . ' submitted to finance desk.',
            'wallet' => $wRes['wallet']
        ]);
        exit;
    }

    // ── 7. EXPORT B2B LIVE CATALOG (JSON / CSV, ROLE-SCOPED) ──
    if ($action === 'export_catalog') {
        dt_api_require_role($allowedPortalRoles, 'export Retailer B2B catalog');
        $format = strtolower(trim((string)($data['format'] ?? ($_GET['format'] ?? 'json'))));
        if (!in_array($format, ['json', 'csv'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'unsupported_export_format', 'message' => 'Choose JSON or CSV format.']);
            exit;
        }
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'catalog_data_unavailable', 'message' => 'The retailer catalog could not be loaded from live storage.']);
            exit;
        }
        try {
            $expectedProductCount = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE status IN ('in_stock','low_stock','out_of_stock')")->fetchColumn();
        } catch (\Throwable $e) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'catalog_data_unavailable', 'message' => 'The retailer catalog could not be loaded from live storage.']);
            exit;
        }
        $allProducts = ProductCatalog::getAll();
        if (count($allProducts) !== $expectedProductCount) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'catalog_data_incomplete', 'message' => 'The retailer catalog could not be verified as complete. Retry later.']);
            exit;
        }
        $catalog = [];

        foreach ($allProducts as $p) {
            $pd = ProductCatalog::getPriceDisplay($p, 'retailer');
            $catalog[] = [
                'id' => (int)($p['id'] ?? 0),
                'sku' => (string)($p['sku'] ?? ''),
                'name' => (string)($p['name'] ?? ''),
                'category' => (string)($p['category'] ?? ''),
                'fabric' => (string)($p['fabric'] ?? ''),
                'retail_price' => (float)$pd['effective_price'],
                'moq' => (int)($p['moq'] ?? 1),
                'stock_qty' => (int)($p['stock_qty'] ?? 0),
                'image' => (string)($p['image'] ?? '')
            ];
        }

        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="DT_Brands_Retailer_Catalog_' . date('Ymd') . '.csv"');
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'SKU', 'Product Name', 'Category', 'Fabric', 'Retailer Trade Price (INR)', 'MOQ', 'Stock Qty']);
            foreach ($catalog as $row) {
                $sanitized = [];
                foreach ([
                    $row['id'],
                    $row['sku'],
                    $row['name'],
                    $row['category'],
                    $row['fabric'],
                    $row['retail_price'],
                    $row['moq'],
                    $row['stock_qty']
                ] as $val) {
                    $sVal = (string)$val;
                    if ($sVal !== '' && preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $sVal)) {
                        $sVal = "'" . $sVal;
                    }
                    $sanitized[] = $sVal;
                }
                fputcsv($out, $sanitized);
            }
            fclose($out);
            exit;
        }

        echo json_encode([
            'success' => true,
            'generated_at' => date('Y-m-d H:i:s'),
            'total_products' => count($catalog),
            'catalog' => $catalog
        ]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid retailer action specified']);
    exit;

} catch (\Throwable $e) {
    error_log('Retailer API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'The retailer service could not complete this request. Please try again shortly.']);
    exit;
}
