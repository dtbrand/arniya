<?php
/**
 * api/reseller.php — Reseller Margin Sharing, CRM Customer Management & Database API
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
require_once __DIR__ . '/../src/PricingCalculator.php';
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/_b2b_helpers.php';

use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\CustomerManager;
use DTBrand\OrderManager;
use DTBrand\ProductCatalog;
use DTBrand\PricingCalculator;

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
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be bounded plain text.']);
        exit;
    }
    $action = trim($rawAction);
    $validationData = array_merge($_GET, $data);
    foreach (['user_id', 'customer_id', 'product_id', 'id', 'address_id', 'transaction_id', 'lead_id'] as $field) {
        if (!array_key_exists($field, $validationData)) continue;
        $value = $validationData[$field];
        if (!(is_int($value) && $value >= 0) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => $field, 'message' => 'Reseller customer, product, address, and transaction IDs must be non-negative integers.']);
            exit;
        }
    }
    foreach (['csrf_token', '_csrf', 'phone', 'mobile', 'whatsapp', 'name', 'company_name', 'business_name', 'email', 'city', 'state', 'gstin', 'gst_number', 'pan', 'new_password', 'current_password', 'customer_phone', 'address', 'address_line1', 'address_line2', 'pincode', 'address_type', 'note', 'format', 'decision', 'channel', 'payment_method', 'order_id', 'order_number'] as $field) {
        if (array_key_exists($field, $validationData) && (!is_string($validationData[$field]) || strlen($validationData[$field]) > 1000)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Reseller request field must be bounded plain text.']);
            exit;
        }
    }
    if (array_key_exists('amount', $validationData) && !dt_b2b_is_valid_wallet_amount_input($validationData['amount'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_amount', 'message' => 'Wallet amount must be a positive INR value with at most two decimal places.']);
        exit;
    }
    $currentUser = Auth::getCurrentUser();
    $allowedPortalRoles = ['reseller'];

    // ── Admin review for pending B2B wallet top-ups and payouts ──
    if ($action === 'admin_wallet_requests') {
        if (!dt_api_is_admin()) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Admin sign-in required.']);
            exit;
        }
        dt_api_require_module_permission('payments', 'view', 'view B2B wallet requests');
        $rawPage = $_GET['page'] ?? '1';
        if (!(is_int($rawPage) && $rawPage > 0) && !(is_string($rawPage) && preg_match('/^[1-9][0-9]{0,8}$/D', $rawPage))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_page', 'message' => 'Wallet request page must be a positive integer.']);
            exit;
        }
        $requestedPage = (int)$rawPage;
        if ($requestedPage > 1000000) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_page', 'message' => 'Wallet request page is outside the supported range.']);
            exit;
        }
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Wallet storage is unavailable.']);
            exit;
        }
        $walletQueue = dt_b2b_list_pending_wallet_requests($pdo, $requestedPage);
        echo json_encode(['success' => true] + $walletQueue);
        exit;
    }

    if ($action === 'admin_settle_wallet_request') {
        if (!dt_api_is_admin()) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'Admin sign-in required.']);
            exit;
        }
        dt_api_require_module_permission('payments', 'approve', 'approve B2B wallet requests');
        dt_b2b_require_post_csrf($data);
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Wallet storage is unavailable.']);
            exit;
        }
        try {
            // Ensure the audit schema exists before the settlement transaction.
            // MySQL schema setup may execute DDL, which can implicitly commit.
            require_once __DIR__ . '/../src/AuditManager.php';
            $auditLogger = \DTBrand\AuditManager::getInstance();
        } catch (\Throwable $auditSetupError) {
            error_log('B2B wallet settlement audit initialization failed: ' . $auditSetupError->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'Wallet settlement audit storage is unavailable; no wallet change was made.']);
            exit;
        }

        $adminSession = is_array($_SESSION['admin_user'] ?? null)
            ? $_SESSION['admin_user']
            : (is_array($_SESSION['admin'] ?? null) ? $_SESSION['admin'] : []);
        $adminId = (int)($adminSession['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
        $adminName = trim((string)($adminSession['name'] ?? $adminSession['email'] ?? $adminSession['username'] ?? $_SESSION['admin_user_name'] ?? 'admin'));
        if ($adminName === '') $adminName = 'admin';
        $adminRole = (string)($adminSession['role'] ?? $_SESSION['admin_role'] ?? 'admin');
        $transactionId = (int)($data['transaction_id'] ?? 0);
        $decision = strtolower(trim((string)($data['decision'] ?? '')));
        $auditWriter = static function (array $event) use ($auditLogger, $adminId, $adminName, $adminRole): bool {
            return $auditLogger->log([
                'action' => 'b2b_wallet_request_' . (string)$event['status'],
                'entity_type' => 'payment',
                'entity_id' => (string)$event['transaction_id'],
                'user_id' => $adminId > 0 ? $adminId : null,
                'user_name' => $adminName,
                'actor_role' => $adminRole,
                'old_values' => [
                    'status' => 'pending',
                    'balance' => $event['old_balance'],
                    'pending_payout' => $event['old_pending_payout'],
                ],
                'new_values' => [
                    'status' => $event['status'],
                    'transaction_type' => $event['transaction_type'],
                    'amount' => $event['amount'],
                    'balance' => $event['balance'],
                    'pending_payout' => $event['pending_payout'],
                    'decision' => $event['decision'],
                    'customer_id' => $event['customer_id'],
                ],
                'status' => 'success',
                'details' => 'B2B wallet request decision and balance change recorded atomically.',
                'require_persistent' => true,
            ]) > 0;
        };
        $settlement = dt_b2b_settle_wallet_request($pdo, $transactionId, $decision, $auditWriter);
        if (empty($settlement['success'])) {
            http_response_code(($settlement['error_code'] ?? '') === 'audit_unavailable' ? 503 : 409);
            echo json_encode($settlement);
            exit;
        }
        echo json_encode(['success' => true, 'message' => 'Wallet request ' . $settlement['status'] . '.', 'wallet' => $settlement]);
        exit;
    }

    // ── 1. GET RESELLER DASHBOARD & REAL DATABASE ORDERS (GET/POST) ──
    if ($action === 'get_dashboard') {
        $isAdmin = dt_api_is_admin();
        if ($isAdmin) {
            dt_api_require_module_permission('customers', 'view', 'view reseller customer data');
            dt_api_require_module_permission('orders', 'view', 'view reseller orders');
        }
        $authUserId = (int)($currentUser['id'] ?? 0);
        if (!$isAdmin && $authUserId > 0) {
            $roleUser = dt_api_require_role($allowedPortalRoles, 'access the Reseller B2B dashboard');
            $authUserId = (int)($roleUser['id'] ?? $authUserId);
        }
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? $authUserId)) : $authUserId;
        $cust = null;
        $orders = [];
        $crmContacts = [];
        $wallet = dt_b2b_get_wallet(null, 0);
        $kpis = [
            'total_orders' => 0,
            'lifetime_spend' => 0.0,
            'total_earnings' => 0.0,
            'pending_orders' => 0,
            'tier' => 'Verified Reseller Partner',
            'commission_rate' => 0.0
        ];

        if ($isAdmin && $userId <= 0 && $pdo !== null && !Database::isMockMode()) {
            $phoneInput = trim((string)($data['phone'] ?? ($_GET['phone'] ?? '')));
            if (!empty($phoneInput)) {
                $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phoneInput);
                if ($normalizedPhone !== null) {
                    $pStmt = $pdo->prepare("SELECT id FROM customers WHERE " . \DTBrand\PhoneNumber::sqlDigitsExpression('phone') . " LIKE ? AND type = 'reseller' LIMIT 1");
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
                $stmt = $pdo->prepare("SELECT id, name, business_name, phone, email, type, city, state, tier, gstin, gst_verified, pan, commission_rate, kyc_status, created_at FROM customers WHERE id = ? LIMIT 1");
                $stmt->execute([$userId]);
                $cust = $stmt->fetch(\PDO::FETCH_ASSOC);

                if ($cust) {
                    $orders = OrderManager::getByCustomerOrPhone($userId, $cust['phone'] ?? '');
                    $wallet = dt_b2b_get_wallet($pdo, $userId);

                    $crmStmt = $pdo->prepare("SELECT id, name, phone AS mobile, phone AS whatsapp, email, city, state, pincode, address, notes, next_followup_at, status, created_at, updated_at FROM reseller_customers WHERE reseller_id = ? ORDER BY updated_at DESC, id DESC LIMIT 200");
                    $crmStmt->execute([$userId]);
                    $crmContacts = $crmStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                    foreach ($crmContacts as &$cc) {
                        $cc = dt_b2b_hydrate_reseller_crm_row($cc);
                    }
                    unset($cc);

                    $spend = 0.0;
                    $pending = 0;
                    $commRate = max(0.0, (float)($cust['commission_rate'] ?? 0));

                    foreach ($orders as &$ro) {
                        $amt = (float)($ro['total_amount'] ?? 0);
                        $spend += $amt;
                        $ro['channel'] = 'reseller';
                        $ro['estimated_margin'] = $commRate > 0 ? round($amt * ($commRate / 100), 2) : null;
                        $st = strtolower((string)($ro['fulfillment_status'] ?? ($ro['status'] ?? '')));
            if (in_array($st, ['pending', 'confirmed', 'processing', 'packed', 'unfulfilled', 'in_transit', 'dispatched', 'shipped', 'out_for_delivery'], true)) {
                            $pending++;
                        }
                    }
                    unset($ro);

                    $kpis['total_orders'] = count($orders);
                    $kpis['lifetime_spend'] = round($spend, 2);
                    $kpis['total_earnings'] = round($spend * ($commRate / 100), 2);
                    $kpis['pending_orders'] = $pending;
                    $kpis['tier'] = !empty($cust['tier']) ? $cust['tier'] : 'Verified Reseller Partner';
                    $kpis['commission_rate'] = $commRate;
                }
            } catch (\Throwable $e) {
                error_log('Reseller get_dashboard error: ' . $e->getMessage());
            }
        }

        echo json_encode([
            'success' => true,
            'is_logged_in' => ($cust !== null),
            'user' => $cust,
            'kpis' => $kpis,
            'orders' => $orders,
            'wallet' => $wallet,
            'crm_customers' => $crmContacts
        ]);
        exit;
    }

    // ── 1B. GET RESELLER ORDERS (GET/POST) ──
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
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Reseller orders');
        $authUserId = $isAdmin ? $authUserId : (int)($roleUser['id'] ?? $authUserId);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? $authUserId)) : $authUserId;
        $userPhone = $isAdmin ? (string)($data['phone'] ?? ($_GET['phone'] ?? ($currentUser['phone'] ?? ''))) : (string)($roleUser['phone'] ?? '');

        $orders = OrderManager::getByCustomerOrPhone($userId, $userPhone);
        $commRate = $isAdmin ? 0.0 : max(0.0, (float)($roleUser['commission_rate'] ?? 0));
        if ($isAdmin && $pdo !== null && !Database::isMockMode()) {
            $rateStmt = $pdo->prepare('SELECT commission_rate FROM customers WHERE id = ? LIMIT 1');
            $rateStmt->execute([$userId]);
            $commRate = max(0.0, (float)$rateStmt->fetchColumn());
        }
        foreach ($orders as &$ro) {
            $amt = (float)($ro['total_amount'] ?? 0);
            $ro['channel'] = 'reseller';
            $ro['estimated_margin'] = $commRate > 0 ? round($amt * ($commRate / 100), 2) : null;
        }
        unset($ro);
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
            dt_api_require_module_permission('orders', 'view', 'view reseller order details');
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

    // ── 2. CALCULATE MARGIN & GENERATE SMART SHARE LINK (GET/POST) ──
    if ($action === 'calculate' || $action === 'calculate_margin') {
        if (dt_api_is_admin()) {
            dt_api_require_module_permission('products', 'view', 'calculate reseller product margins');
        } else {
            dt_api_require_role($allowedPortalRoles, 'calculate reseller product margins', false);
        }
        $productId = (int)($data['product_id'] ?? ($_GET['product_id'] ?? 0));
        $marginPercent = max(5, min(50, (float)($data['margin_percent'] ?? ($_GET['margin_percent'] ?? 15.0))));

        if ($productId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Product ID is required']);
            exit;
        }

        $product = ProductCatalog::getById($productId);
        if (!$product) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Product not found']);
            exit;
        }

        if (($product['selling_type'] ?? 'single_piece') === 'full_set' || !empty($product['is_full_set'])) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'message' => 'Full Set products are exclusive to Wholesale & Retail trade channels. Reseller partners can only calculate margins and share single piece catalog.'
            ]);
            exit;
        }

        $resellerBase = (float)($product['effective_reseller_price'] ?? ($product['reseller_price'] ?? 0));
        if ($resellerBase <= 0) {
            $resellerBase = (float)($product['retail_price'] ?? 0);
        }

        $marginAmount = round($resellerBase * ($marginPercent / 100), 2);
        $finalSellingPrice = $resellerBase + $marginAmount;
        $userName = $currentUser['name'] ?? 'Reseller Partner';

        $siteHost = trim((string)(getenv('APP_URL') ?: 'https://jaihanumantex.in'));
        if (!filter_var($siteHost, FILTER_VALIDATE_URL) || !in_array(strtolower((string)parse_url($siteHost, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            $siteHost = 'https://jaihanumantex.in';
        }
        $siteHost = rtrim($siteHost, '/');
        $shareUrl = rtrim($siteHost, '/') . "/product.php?id={$product['id']}&ref=reseller_" . ($currentUser['id'] ?? 'vip');

        echo json_encode([
            'success' => true,
            'product' => [
                'id' => $product['id'],
                'name' => $product['name'] ?? ($product['title'] ?? ''),
                'reseller_base_price' => $resellerBase,
                'margin_percent' => $marginPercent,
                'reseller_profit' => $marginAmount,
                'final_customer_price' => $finalSellingPrice,
                'smart_share_url' => $shareUrl,
                'whatsapp_share_text' => "🌟 *Exclusive Pure Silk Handloom Collection* 🌟\n\n🛍️ *Product:* " . ($product['name'] ?? 'Silk Saree') . "\n✨ *Fabric:* " . ($product['fabric'] ?? 'Pure Silk') . "\n💰 *Special Boutique Price:* ₹" . number_format($finalSellingPrice) . " / pc (Free Delivery)\n\n📦 *Order Directly via WhatsApp:*\nhttps://wa.me/917046363528?text=" . urlencode("Hello, I want to order " . ($product['name'] ?? 'product') . " at Rs " . $finalSellingPrice . " via Reseller Partner.") . "\n\n— {$userName} (DT Brand's Verified Partner)"
            ]
        ]);
        exit;
    }

    // ── 3. UPDATE PROFILE & PASSWORD (POST) ──
    if ($action === 'update_profile') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'update Reseller profile');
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
        $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phone);
        if (strlen($name) > 150 || $normalizedPhone === null) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Enter a valid name and 10-digit Indian mobile number.']);
            exit;
        }
        $phone = $normalizedPhone;
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Enter a valid email address.']);
            exit;
        }

        $newPass = trim((string)($data['new_password'] ?? ''));
        $curPass = trim((string)($data['current_password'] ?? ''));
        if ($newPass !== '' && ($curPass === '' || strlen($newPass) < 6)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Enter your current password and a new password of at least 6 characters.']);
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
            'message' => 'Reseller partner profile updated successfully in live database',
            'user' => $freshUser
        ]);
        exit;
    }

    // ── 3B. UPDATE GST & TAX PROFILE (POST) ──
    if ($action === 'update_gst' || $action === 'save_tax_profile') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'update Reseller tax profile');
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
        if ($gstin !== '' && ($compName === '' || strlen($compName) > 150)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Enter the registered business name for this GSTIN.']);
            exit;
        }

        // User-entered GSTIN is format-checked only. Keep verification only if
        // this is the same non-empty number already verified by an admin.
        $existingTaxProfile = CustomerManager::getById($userId);
        $sameVerifiedGstin = $gstin !== ''
            && strtoupper((string)($existingTaxProfile['gstin'] ?? '')) === $gstin
            && !empty($existingTaxProfile['gst_verified']);
        $updateData = ['gstin' => $gstin, 'pan' => $pan];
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
            'message' => $sameVerifiedGstin
                ? 'Tax profile updated. The existing GSTIN verification status was retained.'
                : 'Tax profile updated. GSTIN format was checked; government registration was not verified.',
            'gstin' => $gstin,
            'gst_verified' => $sameVerifiedGstin,
            'pan' => $pan,
            'company_name' => $compName,
            'user' => $freshUser
        ]);
        exit;
    }

    // ── 3C. SAVE ADDRESS BOOK (POST) ──
    if ($action === 'save_address') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'save Reseller address');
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

    // ── 3C-1. SET DEFAULT SHIPPING DESTINATION (POST) ──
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
            echo json_encode(['success' => false, 'error' => 'Address storage is unavailable. Please try again later.']);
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

    // ── 3C-2. DELETE ADDRESS (POST) ──
    if ($action === 'delete_address' || $action === 'delete') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'delete Reseller address');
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
            echo json_encode(['success' => false, 'error' => 'Address storage is unavailable. Please try again later.']);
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

    // ── 3C-3. GET ADDRESSES (GET/POST) ──
    if ($action === 'get_addresses') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Reseller addresses');
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? $authUserId)) : $authUserId;
        if ($isAdmin && $userId <= 0 && $pdo !== null && !Database::isMockMode()) {
            $phoneInput = trim((string)($data['phone'] ?? ($_GET['phone'] ?? '')));
            if (!empty($phoneInput)) {
                $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phoneInput);
                if ($normalizedPhone !== null) {
                    $pStmt = $pdo->prepare("SELECT id FROM customers WHERE " . \DTBrand\PhoneNumber::sqlDigitsExpression('phone') . " LIKE ? AND type = 'reseller' LIMIT 1");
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

    // ── 3D. GET FRESH PROFILE DATA (GET/POST) ──
    if ($action === 'get_profile') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Reseller profile');
        $isAdmin = !empty($roleUser['is_admin']);
        $authUserId = (int)($roleUser['id'] ?? 0);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? $authUserId)) : $authUserId;
        if ($isAdmin && $userId <= 0 && $pdo !== null && !Database::isMockMode()) {
            $phoneInput = trim((string)($data['phone'] ?? ($_GET['phone'] ?? '')));
            if (!empty($phoneInput)) {
                $normalizedPhone = \DTBrand\PhoneNumber::normalizeIndianMobile($phoneInput);
                if ($normalizedPhone !== null) {
                    $pStmt = $pdo->prepare("SELECT id FROM customers WHERE " . \DTBrand\PhoneNumber::sqlDigitsExpression('phone') . " LIKE ? AND type = 'reseller' LIMIT 1");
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

    // ── 4. RESELLER END-BUYER CRM CRUD (BACKED BY reseller_customers TABLE) ──
    if ($action === 'get_crm_customers') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Reseller CRM customers');
        $isAdmin = !empty($roleUser['is_admin']);
        $userId = $isAdmin ? (int)($data['user_id'] ?? ($_GET['user_id'] ?? 0)) : (int)($roleUser['id'] ?? 0);
        $rows = [];
        if ($userId > 0 && $pdo !== null && !Database::isMockMode()) {
            $stmt = $pdo->prepare("SELECT id, name, phone AS mobile, email, city, state, pincode, address, notes, next_followup_at, status, created_at, updated_at FROM reseller_customers WHERE reseller_id = ? ORDER BY updated_at DESC, id DESC LIMIT 200");
            $stmt->execute([$userId]);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$r) {
                $r = dt_b2b_hydrate_reseller_crm_row($r);
            }
            unset($r);
        }
        echo json_encode(['success' => true, 'customers' => $rows]);
        exit;
    }

    if ($action === 'save_crm_customer') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'save Reseller CRM customer', false);
        dt_b2b_require_post_csrf($data);
        $userId = (int)($roleUser['id'] ?? 0);
        if ($userId <= 0 || $pdo === null || Database::isMockMode()) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Authenticated reseller session required']);
            exit;
        }
        $custId = (int)($data['id'] ?? 0);
        $cName = trim((string)($data['name'] ?? ''));
        $cPhone = preg_replace('/\D+/', '', (string)($data['mobile'] ?? ($data['phone'] ?? '')));
        $cWhatsApp = preg_replace('/\D+/', '', (string)($data['whatsapp'] ?? $cPhone));
        $cEmail = trim((string)($data['email'] ?? ''));
        $cPincode = trim((string)($data['pincode'] ?? ''));
        if ($cName === '' || dt_b2b_text_length($cName) > 150 || !preg_match('/^[6-9][0-9]{9}$/', $cPhone)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Enter a customer name and valid 10-digit Indian mobile number.']);
            exit;
        }
        if ($cWhatsApp !== '' && !preg_match('/^[6-9][0-9]{9}$/', $cWhatsApp)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Enter a valid 10-digit Indian WhatsApp number.']);
            exit;
        }
        if ($cEmail !== '' && (!filter_var($cEmail, FILTER_VALIDATE_EMAIL) || dt_b2b_text_length($cEmail) > 150)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Enter a valid email address.']);
            exit;
        }
        if ($cPincode !== '' && !preg_match('/^[0-9]{6}$/', $cPincode)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'PIN code must contain six digits.']);
            exit;
        }
        $tags = is_array($data['tags'] ?? null) ? array_slice(array_values(array_unique(array_filter(array_map(static function ($tag) {
            return is_scalar($tag) ? mb_substr(trim((string)$tag), 0, 50) : '';
        }, $data['tags']), static function ($tag) { return $tag !== ''; }))), 0, 20) : ['Regular'];
        $city = trim((string)($data['city'] ?? ''));
        $state = trim((string)($data['state'] ?? ''));
        $address = trim((string)($data['address'] ?? ''));
        if (dt_b2b_text_length($city) > 100 || dt_b2b_text_length($state) > 100 || dt_b2b_text_length($address) > 10000) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'City, state, or address is longer than the supported limit.']);
            exit;
        }
        $notes = is_array($data['notes'] ?? null) ? array_slice($data['notes'], 0, 100) : [];
        $followups = is_array($data['followups'] ?? null) ? array_slice($data['followups'], 0, 100) : [];
        foreach ($followups as $followup) {
            if (!is_array($followup)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Follow-up data is invalid.']);
                exit;
            }
            $followDate = trim((string)($followup['date'] ?? ''));
            $followTime = trim((string)($followup['time'] ?? '11:00'));
            $followStatus = strtolower(trim((string)($followup['status'] ?? 'pending')));
            $validDate = \DateTime::createFromFormat('!Y-m-d', $followDate);
            if (!$validDate || $validDate->format('Y-m-d') !== $followDate || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $followTime) || !in_array($followStatus, ['pending', 'completed', 'rescheduled', 'cancelled'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Follow-up date, time, or status is invalid.']);
                exit;
            }
        }
        $metaPayload = json_encode([
            'whatsapp'  => $cWhatsApp !== '' ? $cWhatsApp : $cPhone,
            'tags'      => $tags ?: ['Regular'],
            'notes'     => $notes,
            'followups' => $followups
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($metaPayload === false || strlen($metaPayload) > 200000) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'CRM notes, tags, and follow-ups exceed the allowed size.']);
            exit;
        }

        $activeFollowupTimes = [];
        foreach ($followups as $fu) {
            if (!in_array(strtolower((string)($fu['status'] ?? '')), ['completed', 'cancelled'], true) && !empty($fu['date'])) {
                $activeFollowupTimes[] = trim((string)$fu['date']) . ' ' . (trim((string)($fu['time'] ?? '11:00')) . ':00');
            }
        }
        sort($activeFollowupTimes, SORT_STRING);
        $nextFollow = $activeFollowupTimes[0] ?? null;

        if ($custId > 0) {
            $upd = $pdo->prepare("
                UPDATE reseller_customers
                SET name = ?, phone = ?, email = ?, city = ?, state = ?, pincode = ?, address = ?, notes = ?, next_followup_at = ?
                WHERE id = ? AND reseller_id = ?
            ");
            $upd->execute([
                $cName, $cPhone,
                $cEmail !== '' ? $cEmail : null,
                $city,
                $state,
                $cPincode,
                $address,
                $metaPayload, $nextFollow, $custId, $userId
            ]);
            $exists = $pdo->prepare("SELECT id FROM reseller_customers WHERE id = ? AND reseller_id = ? LIMIT 1");
            $exists->execute([$custId, $userId]);
            if (!$exists->fetchColumn()) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'CRM customer not found']);
                exit;
            }
        } else {
            $ins = $pdo->prepare("
                INSERT INTO reseller_customers (reseller_id, name, phone, email, city, state, pincode, address, notes, next_followup_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $ins->execute([
                $userId, $cName, $cPhone,
                $cEmail !== '' ? $cEmail : null,
                $city,
                $state,
                $cPincode,
                $address,
                $metaPayload, $nextFollow
            ]);
            $custId = (int)$pdo->lastInsertId();
        }
        echo json_encode(['success' => true, 'id' => $custId, 'message' => 'CRM customer synced to database.']);
        exit;
    }

    if ($action === 'delete_crm_customer') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'delete Reseller CRM customer', false);
        dt_b2b_require_post_csrf($data);
        $userId = (int)($roleUser['id'] ?? 0);
        $custId = (int)($data['id'] ?? 0);
        if ($userId <= 0 || $custId <= 0 || $pdo === null || Database::isMockMode()) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Valid CRM customer ID required']);
            exit;
        }
        $delete = $pdo->prepare("DELETE FROM reseller_customers WHERE id = ? AND reseller_id = ?");
        $delete->execute([$custId, $userId]);
        if ($delete->rowCount() < 1) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'CRM customer not found']);
            exit;
        }
        echo json_encode(['success' => true, 'message' => 'Customer removed from CRM']);
        exit;
    }

    // ── 5. RESELLER WALLET LEDGER ──
    if ($action === 'get_wallet') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'view Reseller wallet', false);
        $userId = (int)($roleUser['id'] ?? 0);
        echo json_encode(['success' => true, 'wallet' => dt_b2b_get_wallet($pdo, $userId)]);
        exit;
    }

    if ($action === 'wallet_topup_request' || $action === 'wallet_withdraw_request') {
        $roleUser = dt_api_require_role($allowedPortalRoles, 'manage Reseller wallet', false);
        dt_b2b_require_post_csrf($data);
        $userId = (int)($roleUser['id'] ?? 0);
        if ($userId <= 0 || $pdo === null || Database::isMockMode()) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Wallet unavailable']);
            exit;
        }
        $amount = (float)($data['amount'] ?? 0);
        $kind = ($action === 'wallet_withdraw_request') ? 'withdraw' : 'topup';
        $note = trim((string)($data['note'] ?? ($kind === 'topup' ? 'Reseller wallet top-up request' : 'Reseller wallet withdrawal request')));
        if ($kind === 'topup') {
            $channel = strtolower(trim((string)($data['channel'] ?? '')));
            if (!in_array($channel, ['rtgs', 'upi'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'Choose RTGS/NEFT or UPI as the intended payment method.']);
                exit;
            }
            $note = 'Top-up request; intended payment method: ' . strtoupper($channel);
        }
        $wRes = dt_b2b_submit_wallet_request($pdo, $userId, $kind, $amount, $note);
        if (empty($wRes['success'])) {
            http_response_code(400);
            echo json_encode($wRes);
            exit;
        }
        echo json_encode(['success' => true, 'message' => 'Wallet request recorded in live ledger.', 'wallet' => $wRes['wallet']]);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid reseller action specified']);
    exit;

} catch (\Throwable $e) {
    error_log('Reseller API error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'The reseller service could not complete this request. Please try again shortly.']);
    exit;
}
