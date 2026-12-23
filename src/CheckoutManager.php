<?php
namespace DTBrand;

use PDO;
use Exception;

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/ProductCatalog.php';
require_once __DIR__ . '/PricingCalculator.php';
require_once __DIR__ . '/DiscountEngine.php';
require_once __DIR__ . '/CartManager.php';
require_once __DIR__ . '/OrderManager.php';
require_once __DIR__ . '/PaymentManager.php';
require_once __DIR__ . '/Money.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/PhoneNumber.php';

/**
 * CheckoutManager — Authoritative 14-Step Enterprise Checkout Pipeline
 * Master Specification V2: Section 46 (Checkout Audit)
 * 
 * The 14-Step Flow:
 *  1. Cart Validation
 *  2. Login / Guest Eligibility
 *  3. Address & Contact Validation
 *  4. Product Validation (Active & Catalog Integrity)
 *  5. Variant Validation (Active Variant & Variant Inventory)
 *  6. Role Validation (Session-Authoritative Resolution)
 *  7. Product Type Validation (Single Piece vs Full Set)
 *  8. Price Recalculation (Authoritative Role-Based Price Engine)
 *  9. Discount Validation (Coupon Engine Verification)
 * 10. Shipping Calculation (Authoritative Freight Engine)
 * 11. Total Calculation (Money-Engine Integer Arithmetic)
 * 12. Order Creation (Idempotent & Transactional DB Recording)
 * 13. Payment Initiation (Gateway Intent / Dynamic QR / PG Payload)
 * 14. Confirmation & Order Summary Payload
 *
 * DT Brand's & Jai Hanuman Tex
 */
class CheckoutManager
{
    /**
     * Resolve checkout pricing from the live customer row. Trade pricing is
     * available only to active trade accounts with verified business KYC.
     */
    public static function resolveCustomerCheckoutRole(array $customer): string
    {
        if (strtolower(trim((string)($customer['status'] ?? ''))) !== 'active') {
            return 'customer';
        }

        $role = strtolower(trim((string)($customer['type'] ?? 'customer')));
        if ($role === 'wholesaler') {
            $role = 'wholesale';
        }
        if ($role === 'retail' || $role === '') {
            return 'customer';
        }

        if (in_array($role, ['wholesale', 'retailer', 'reseller'], true)
            && strtolower(trim((string)($customer['kyc_status'] ?? 'unverified'))) !== 'verified') {
            return 'customer';
        }

        return in_array($role, ['wholesale', 'retailer', 'reseller'], true) ? $role : 'customer';
    }

    /**
     * Authoritatively process an incoming checkout submission through the 14-step pipeline
     *
     * @param array $payload Incoming checkout request data
     * @param string|null $idempotencyKey Optional idempotency key for deduplication
     * @return array Standardized checkout result payload
     */
    public static function processCheckout(array $payload, ?string $idempotencyKey = null): array
    {
        Auth::initSession();

        // ── STEP 1: CART EXTRACTION & BASIC INTEGRITY ──
        $rawItems = $payload['items'] ?? ($payload['cart'] ?? []);
        if (is_string($rawItems)) {
            $rawItems = json_decode($rawItems, true) ?: [];
        }
        if (!is_array($rawItems) || empty($rawItems)) {
            return [
                'success' => false,
                'step'    => 1,
                'error'   => 'Cart is empty. Please add products to your bag before proceeding to checkout.'
            ];
        }

        // ── STEP 2: SESSION-AUTHORITATIVE ROLE & ELIGIBILITY ──
        $currentUser = Auth::getCurrentUser();
        $isAdmin = Auth::isAdminLoggedIn();
        $rawRole = strtolower(trim((string)($payload['channel'] ?? ($payload['user_type'] ?? ''))));

        $resolvedRole = 'guest';
        if ($isAdmin) {
            $resolvedRole = in_array($rawRole, ['wholesale', 'retailer', 'reseller', 'customer'], true) ? $rawRole : 'wholesale';
        } elseif (!empty($currentUser['id'])) {
            $db = Database::getConnection();
            if ($db === null || Database::isMockMode()) {
                return [
                    'success' => false,
                    'step' => 2,
                    'error' => 'We could not verify your account status. Please try checkout again shortly.'
                ];
            }
            try {
                $uStmt = $db->prepare("SELECT type, status, kyc_status FROM customers WHERE id = ? LIMIT 1");
                $uStmt->execute([(int)$currentUser['id']]);
                $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                error_log('Checkout customer status lookup failed: ' . $e->getMessage());
                return [
                    'success' => false,
                    'step' => 2,
                    'error' => 'We could not verify your account status. Please try checkout again shortly.'
                ];
            }
            if (!$uRow || strtolower(trim((string)($uRow['status'] ?? ''))) !== 'active') {
                Auth::logout();
                return [
                    'success' => false,
                    'step' => 2,
                    'error' => 'Your account is not active. Please contact support or continue as a guest.'
                ];
            }
            $resolvedRole = self::resolveCustomerCheckoutRole($uRow);
        }

        $isTradeUser = in_array($resolvedRole, ['wholesale', 'retailer'], true);

        // ── STEP 3: ADDRESS & CONTACT VALIDATION ──
        $addressValidation = self::validateShippingAddress($payload);
        if (!$addressValidation['valid']) {
            return [
                'success' => false,
                'step'    => 3,
                'error'   => $addressValidation['message'],
                'field'   => $addressValidation['field'] ?? null
            ];
        }
        $validAddress = $addressValidation['data'];

        // Reject unsupported methods before reserving inventory, creating an
        // order, or clearing the customer's cart.
        $paymentMethod = strtolower(trim((string)($payload['payment_method'] ?? 'direct_upi')));
        $supportedPaymentMethods = ['direct_upi', 'razorpay', 'cashfree', 'cod', 'whatsapp'];
        if (!in_array($paymentMethod, $supportedPaymentMethods, true)) {
            return [
                'success' => false,
                'step' => 13,
                'error' => 'Please select a supported payment method and try again.',
                'field' => 'payment_method'
            ];
        }

        $gatewayKey = $paymentMethod === 'whatsapp' ? 'whatsapp_pay' : $paymentMethod;
        $gateway = PaymentManager::getGateway($gatewayKey);
        if (!$gateway || empty($gateway['is_active'])) {
            return [
                'success' => false,
                'step' => 13,
                'error' => 'This payment method is currently unavailable. Please choose another method.',
                'field' => 'payment_method'
            ];
        }
        if ($paymentMethod === 'cod' && !in_array($resolvedRole, ['guest', 'customer'], true)) {
            return [
                'success' => false,
                'step' => 13,
                'error' => 'Cash on Delivery is available only for retail orders.',
                'field' => 'payment_method'
            ];
        }
        $gatewayConfig = is_array($gateway['config'] ?? null) ? $gateway['config'] : [];
        $gatewayReady = match ($paymentMethod) {
            'direct_upi' => trim((string)($gatewayConfig['upi_vpa'] ?? '')) !== '',
            'razorpay' => trim((string)($gatewayConfig['key_id'] ?? getenv('RAZORPAY_KEY_ID') ?: '')) !== ''
                && trim((string)($gatewayConfig['key_secret'] ?? getenv('RAZORPAY_KEY_SECRET') ?: '')) !== '',
            'cashfree' => trim((string)($gatewayConfig['app_id'] ?? getenv('CASHFREE_APP_ID') ?: '')) !== ''
                && trim((string)($gatewayConfig['secret_key'] ?? getenv('CASHFREE_SECRET_KEY') ?: '')) !== '',
            default => true,
        };
        if (!$gatewayReady) {
            return [
                'success' => false,
                'step' => 13,
                'error' => 'This payment method is not fully configured. Please choose another method.',
                'field' => 'payment_method'
            ];
        }

        // ── STEP 4 to 8: CART VALIDATION, PRODUCT/VARIANT CHECKS & PRICE RECALCULATION ──
        $couponCode = trim((string)($payload['coupon'] ?? ($payload['coupon_code'] ?? '')));
        $gstRate = PricingCalculator::getConfiguredGstRate();

        $cartAudit = CartManager::validateAndRecalculateCart($rawItems, $resolvedRole, $couponCode, $gstRate);

        if (!$cartAudit['success'] || !empty($cartAudit['errors'])) {
            return [
                'success' => false,
                'step'    => 4,
                'error'   => implode(' ', $cartAudit['errors']),
                'errors'  => $cartAudit['errors']
            ];
        }

        $validatedItems = $cartAudit['items'];
        if (empty($validatedItems)) {
            return [
                'success' => false,
                'step'    => 4,
                'error'   => 'No valid purchasable items found in your checkout bag.'
            ];
        }

        $checkoutDb = Database::getConnection();
        if ($checkoutDb === null || Database::isMockMode()) {
            return [
                'success' => false,
                'step' => 12,
                'error' => 'Checkout is temporarily unavailable because order storage cannot be reached. Please retry shortly.'
            ];
        }

        // ── STEP 9 to 11: FINANCIALS (DISCOUNT, SHIPPING & TOTALS) ──
        $subtotal = $cartAudit['subtotal'];
        $discount = $cartAudit['discount'];
        $shipping = $cartAudit['shipping'];
        $grandTotal = $cartAudit['grand_total'];
        $gstAmount = $cartAudit['gst_amount'];
        if ($paymentMethod === 'cod') {
            $codFee = max(0.0, round((float)($gatewayConfig['handling_fee'] ?? 0), 2));
            $codTotal = round($grandTotal + $codFee, 2);
            $codMinimum = max(0.0, (float)($gatewayConfig['min_order'] ?? 0));
            $codMaximum = max(0.0, (float)($gatewayConfig['max_order'] ?? 0));
            if (($codMinimum > 0 && $codTotal < $codMinimum) || ($codMaximum > 0 && $codTotal > $codMaximum)) {
                return [
                    'success' => false,
                    'step' => 13,
                    'error' => 'This order total is outside the Cash on Delivery limits. Please choose another payment method.',
                    'field' => 'payment_method'
                ];
            }
        }

        // ── STEP 12: TRANSACTIONAL ORDER CREATION & IDEMPOTENCY ──
        $cleanIdempotencyKey = !empty($idempotencyKey) ? trim((string)$idempotencyKey) : trim((string)($payload['idempotency_key'] ?? ''));
        if (empty($cleanIdempotencyKey)) {
            $hdrKey = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ($_SERVER['HTTP_X_IDEMPOTENCY_KEY'] ?? '');
            $cleanIdempotencyKey = trim((string)$hdrKey);
        }

        $paymentStatus = 'pending';

        $orderPayload = [
            // Preserve the checkout's active order identity so an exact retry
            // can reuse its pending order and existing stock reservation.
            'order_number'       => trim((string)($payload['order_number'] ?? '')),
            'idempotency_key'    => $cleanIdempotencyKey ?: null,
            'customer_id'        => !empty($currentUser['id']) ? (int)$currentUser['id'] : 0,
            'customer_name'      => $validAddress['customer_name'],
            'customer_phone'     => $validAddress['customer_phone'],
            'customer_email'     => $validAddress['customer_email'],
            'shipping_address'   => $validAddress['full_address'],
            'shipping_city'      => $validAddress['shipping_city'],
            'shipping_state'     => $validAddress['shipping_state'],
            'shipping_pincode'   => $validAddress['shipping_pincode'],
            'channel'            => $resolvedRole,
            'is_trade_order'     => $isTradeUser,
            'items'              => $validatedItems,
            'subtotal'           => $subtotal,
            'discount'           => $discount,
            'coupon_code'        => $couponCode,
            'shipping'           => $shipping,
            'gst_rate'           => $gstRate,
            'gst_amount'         => $gstAmount,
            'total_amount'       => $grandTotal,
            'payment_method'     => $paymentMethod,
            'payment_status'     => $paymentStatus,
            'fulfillment_status' => 'processing'
        ];

        $orderResult = OrderManager::createOrder($orderPayload);
        if (empty($orderResult['success'])) {
            return [
                'success' => false,
                'step'    => 12,
                'error'   => $orderResult['message'] ?? 'Failed to record order transaction in database.'
            ];
        }

        $orderNumber = $orderResult['order_number'];
        $orderId = $orderResult['id'];
        $grandTotal = (float)($orderResult['total_amount'] ?? $grandTotal);

        // Guest buyers have no account ID to prove ownership on the following
        // payment-initiation request. Bind this order briefly to the current
        // session so that request cannot initialize another buyer's order.
        if (!isset($_SESSION['_checkout_order_access']) || !is_array($_SESSION['_checkout_order_access'])) {
            $_SESSION['_checkout_order_access'] = [];
        }
        $_SESSION['_checkout_order_access'][$orderNumber] = time();
        if (count($_SESSION['_checkout_order_access']) > 20) {
            asort($_SESSION['_checkout_order_access']);
            $_SESSION['_checkout_order_access'] = array_slice($_SESSION['_checkout_order_access'], -20, null, true);
        }

        $checkoutItems = array_map(static function (array $item): array {
            return [
                'id' => (int)($item['id'] ?? $item['product_id'] ?? 0),
                'product_id' => (int)($item['product_id'] ?? $item['id'] ?? 0),
                'variant_id' => isset($item['variant_id']) ? (int)$item['variant_id'] : null,
                'name' => (string)($item['name'] ?? ''),
                'sku' => (string)($item['sku'] ?? ''),
                'image' => (string)($item['image'] ?? ''),
                'qty' => max(1, (int)($item['qty'] ?? $item['quantity'] ?? 1)),
                'quantity' => max(1, (int)($item['quantity'] ?? $item['qty'] ?? 1)),
                'color' => (string)($item['color'] ?? ''),
                'size' => (string)($item['size'] ?? ''),
                'lot_type' => (string)($item['lot_type'] ?? 'single'),
                'unit_price' => (float)($item['unit_price'] ?? 0),
                'subtotal' => (float)($item['subtotal'] ?? $item['total_price'] ?? 0),
                'product_type' => (string)($item['product_type'] ?? 'single_piece')
            ];
        }, $validatedItems);

        // Gateway creation is handled once by api/payment/create_order.php
        // after this order response. Keeping external gateway calls out of
        // order creation prevents duplicate Razorpay/Cashfree intents.
        $paymentPayload = null;

        // ── STEP 14: CONFIRMATION & STRUCTURED RETURN ──
        return [
            'success'            => true,
            'step'               => 14,
            'order_id'           => $orderId,
            'order_number'       => $orderNumber,
            'customer_name'      => $validAddress['customer_name'],
            'customer_phone'     => $validAddress['customer_phone'],
            'customer_email'     => $validAddress['customer_email'],
            'shipping_address'   => $validAddress['full_address'],
            'channel'            => $resolvedRole,
            'payment_method'     => $paymentMethod,
            'payment_status'     => $paymentStatus,
            'items_count'        => count($validatedItems),
            'items'              => $checkoutItems,
            'total_pieces'       => $cartAudit['total_physical_pieces'],
            'pricing'            => $cartAudit['pricing'],
            'subtotal'           => $subtotal,
            'discount'           => $discount,
            'shipping'           => $shipping,
            'gst_amount'         => $gstAmount,
            'payment_fee'        => (float)($orderResult['pricing']['payment_fee'] ?? 0.0),
            'grand_total'        => $grandTotal,
            'payment_payload'    => $paymentPayload,
            'idempotency_key'    => $cleanIdempotencyKey ?: null,
            'reused_session'     => !empty($orderResult['reused']),
            'message'            => 'Order verified and securely placed through the 14-step checkout pipeline.'
        ];
    }

    /**
     * Validate and normalize customer delivery address and contact information
     */
    public static function validateShippingAddress(array $payload): array
    {
        $name = trim((string)($payload['customer_name'] ?? ($payload['name'] ?? '')));
        if (mb_strlen($name) < 2) {
            return ['valid' => false, 'message' => 'Please provide a valid recipient name (minimum 2 characters).', 'field' => 'customer_name'];
        }

        $phoneInput = $payload['customer_phone'] ?? ($payload['phone'] ?? '');
        $normalizedPhone = (is_string($phoneInput) || is_int($phoneInput))
            ? PhoneNumber::normalizeIndianMobile((string)$phoneInput)
            : null;
        if ($normalizedPhone === null) {
            return ['valid' => false, 'message' => 'Please enter a valid 10-digit mobile number for order updates and tracking.', 'field' => 'customer_phone'];
        }

        $email = trim((string)($payload['customer_email'] ?? ($payload['email'] ?? '')));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['valid' => false, 'message' => 'Please enter a valid email address or leave it blank.', 'field' => 'customer_email'];
        }

        $address = trim((string)($payload['shipping_address'] ?? ($payload['address'] ?? '')));
        if (mb_strlen($address) < 5) {
            return ['valid' => false, 'message' => 'Please enter your complete street address (flat, building, area).', 'field' => 'shipping_address'];
        }

        $city = trim((string)($payload['shipping_city'] ?? ($payload['city'] ?? '')));
        if (mb_strlen($city) < 2) {
            return ['valid' => false, 'message' => 'Please enter your city / town name.', 'field' => 'shipping_city'];
        }

        $state = trim((string)($payload['shipping_state'] ?? ($payload['state'] ?? '')));
        if (mb_strlen($state) < 2) {
            return ['valid' => false, 'message' => 'Please select or enter your state.', 'field' => 'shipping_state'];
        }

        $pincode = trim((string)($payload['shipping_pincode'] ?? ($payload['pincode'] ?? '')));
        $cleanPin = preg_replace('/[^\d]/', '', $pincode);
        if (!preg_match('/^[1-9][0-9]{5}$/', $cleanPin)) {
            return ['valid' => false, 'message' => 'Please enter a valid 6-digit Indian Postal PIN Code.', 'field' => 'shipping_pincode'];
        }

        $fullAddress = "{$address}, {$city}, {$state} - {$cleanPin}";

        return [
            'valid' => true,
            'data'  => [
                'customer_name'    => $name,
                'customer_phone'   => $normalizedPhone,
                'customer_email'   => $email,
                'shipping_address' => $address,
                'shipping_city'    => $city,
                'shipping_state'   => $state,
                'shipping_pincode' => $cleanPin,
                'full_address'     => $fullAddress
            ]
        ];
    }
}
