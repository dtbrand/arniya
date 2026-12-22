<?php

namespace DTBrand;

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/PricingCalculator.php';
require_once __DIR__ . '/PaymentManager.php';
require_once __DIR__ . '/PhoneNumber.php';
require_once __DIR__ . '/OrderNumberSettings.php';

/**
 * OrderManager — Multi-Channel Order Processing, Stock Management & Fulfillment Engine
 * DT Brand's & Jai Hanuman Tex — Live Production Standard
 */
class OrderManager
{
    private static bool $lastGetAllReadAvailable = false;
    private static string $lastOrderDetailsReadStatus = 'unavailable';

    /** Read state for the most recent getOrderDetails() call: available, not_found, unavailable. */
    public static function getLastOrderDetailsReadStatus(): string
    {
        return self::$lastOrderDetailsReadStatus;
    }

    public static function wasLastGetAllReadAvailable(): bool
    {
        return self::$lastGetAllReadAvailable;
    }

    /** Return the server-configured fee that applies to a saved order payment method. */
    public static function getConfiguredOrderPaymentFee(string $paymentMethod): float
    {
        if (strtolower(trim($paymentMethod)) !== 'cod') {
            return 0.0;
        }

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode() || !self::ordersHasColumn($db, 'payment_fee')) {
            return 0.0;
        }

        $gateway = PaymentManager::getGateway('cod');
        if (empty($gateway['is_active'])) {
            return 0.0;
        }

        $rawFee = $gateway['config']['handling_fee'] ?? 0;
        if (!is_numeric($rawFee) || !is_finite((float)$rawFee)) {
            return 0.0;
        }

        return max(0.0, round((float)$rawFee, 2));
    }

    /**
     * In-memory cache for idempotency keys when in mock/offline mode or testing
     */
    private static array $mockIdempotencyCache = [];

    /**
     * Resolve the real discount a coupon grants for a given subtotal, read
     * straight from the live `coupons` table. This is the authoritative
     * server-side computation — it mirrors dt_coupon_apply() in
     * /api/coupons.php so the storefront preview and the stored order always
     * agree, and a tampered client "discount" value can never be honoured.
     */
    private static function resolveCouponDiscount(string $code, float $subtotal, string $channel = 'all', ?string $customerPhone = null, ?int $customerId = null): float
    {
        $code = strtoupper(trim($code));
        if ($code === '') {
            return 0.0;
        }
        require_once __DIR__ . '/DiscountEngine.php';
        $res = DiscountEngine::applyCoupon($code, $subtotal, null, $channel, $customerPhone, $customerId);
        return $res['valid'] ? (float)$res['discount'] : 0.0;
    }

    /**
     * Decide which channel an order is really placed on.
     *
     * The channel selects the price tier, so it can never come from the
     * request: otherwise a retail visitor could post channel=wholesale and buy
     * at bulk rates. Back-office staff genuinely do raise orders on any
     * channel, so an authenticated admin session is still trusted.
     */
    private static function resolveChannel(array $orderData): string
    {
        $requested = strtolower(trim((string)($orderData['channel'] ?? '')));
        $allowed = ['retail', 'wholesale', 'reseller', 'retailer', 'whatsapp'];

        if (session_status() === PHP_SESSION_NONE) {
            $sessionConfig = dirname(__DIR__) . '/config/session.php';
            if (is_file($sessionConfig)) {
                require_once $sessionConfig;
            }
            if (function_exists('dt_session_start')) {
                dt_session_start();
            } else {
                @session_start();
            }
        }

        if (!empty($_SESSION['admin_logged_in'])) {
            return in_array($requested, $allowed, true) ? $requested : 'retail';
        }

        // A request body cannot prove customer ownership. Resolve trade pricing
        // only from the authenticated session; guests cannot borrow a verified
        // business customer's numeric ID to receive wholesale prices.
        $customerId = (int)($_SESSION['user']['id'] ?? 0);
        if ($customerId > 0) {
            $db = Database::getConnection();
            if ($db !== null && !Database::isMockMode()) {
                try {
                    $stmt = $db->prepare("SELECT type, status, kyc_status FROM customers WHERE id = ? LIMIT 1");
                    $stmt->execute([$customerId]);
                    $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                    if ($row && ($row['status'] ?? '') === 'active') {
                        $verified = strtolower((string)($row['type'] ?? ''));
                        $kycVerified = strtolower(trim((string)($row['kyc_status'] ?? ''))) === 'verified';
                        if ($kycVerified && in_array($verified, ['wholesale', 'reseller', 'retailer'], true)) {
                            return $verified;
                        }
                    }
                    return ($requested === 'whatsapp') ? 'whatsapp' : 'retail';
                } catch (\Throwable $e) {
                    return ($requested === 'whatsapp') ? 'whatsapp' : 'retail';
                }
            }
        }

        // Only verified admin sessions may place direct B2B/trade orders on behalf of a customer
        if (in_array($requested, ['wholesale', 'retailer', 'reseller'], true)
            && !empty($orderData['is_trade_order'])
            && !empty($_SESSION['admin_logged_in'])
        ) {
            return $requested;
        }

        return ($requested === 'whatsapp') ? 'whatsapp' : 'retail';
    }

    /**
     * Map a channel to the products column holding that tier's unit price.
     * Values are a fixed whitelist, never interpolated from user input.
     */
    private static function priceColumnFor(string $channel): string
    {
        if ($channel === 'wholesale') {
            return 'wholesale_price';
        }
        if ($channel === 'reseller') {
            return 'reseller_price';
        }
        return 'retail_price';
    }

    /**
     * Look up the authoritative unit price, SKU and title for every product in
     * the bag, straight from the products table at the order's tier.
     *
     * Returns [productId => ['price' => float, 'sku' => string, 'title' => string]].
     * Products missing from the result do not exist and must not be sold.
     */
    private static function resolveItemPrices(\PDO $pdo, array $items, string $channel): array
    {
        $ids = [];
        foreach ($items as $it) {
            $id = (int)($it['id'] ?? $it['product_id'] ?? 0);
            if ($id > 0) {
                $ids[$id] = true;
            }
        }
        if (empty($ids)) {
            return [];
        }

        $ids = array_keys($ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        try {
            $stmt = $pdo->prepare(
                "SELECT * FROM products WHERE id IN ({$placeholders})"
            );
            $stmt->execute($ids);
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return [];
        }

        $out = [];
        $activeVariantFilter = self::activeVariantFilter($pdo);
        foreach ($rows as $row) {
            $sellingType = trim((string)($row['selling_type'] ?? 'single_piece')) ?: 'single_piece';
            $saleDisc = (float)($row['sale_price'] ?? 0);

            if ($sellingType === 'full_set') {
                if ($channel === 'retailer') {
                    $fsRetSale = (isset($row['full_set_retailer_sale_price']) && (float)$row['full_set_retailer_sale_price'] > 0) ? (float)$row['full_set_retailer_sale_price'] : null;
                    if ($fsRetSale !== null) {
                        $price = max(0, $fsRetSale);
                    } else {
                        $basePrice = (isset($row['full_set_retailer_price']) && (float)$row['full_set_retailer_price'] > 0) ? (float)$row['full_set_retailer_price'] : (float)($row['retail_price'] ?? 0);
                        if ($basePrice <= 0) { $basePrice = (float)($row['wholesale_price'] ?? 0); }
                        if ($basePrice <= 0) { $basePrice = (float)($row['mrp'] ?? 0); }
                        $price = max(0, $basePrice - $saleDisc);
                    }
                } else { // wholesale
                    $fsWsSale = (isset($row['full_set_wholesale_sale_price']) && (float)$row['full_set_wholesale_sale_price'] > 0) ? (float)$row['full_set_wholesale_sale_price'] : null;
                    if ($fsWsSale !== null) {
                        $price = max(0, $fsWsSale);
                    } else {
                        $basePrice = (isset($row['full_set_wholesale_price']) && (float)$row['full_set_wholesale_price'] > 0) ? (float)$row['full_set_wholesale_price'] : (float)($row['wholesale_price'] ?? 0);
                        if ($basePrice <= 0) { $basePrice = (float)($row['retail_price'] ?? 0); }
                        if ($basePrice <= 0) { $basePrice = (float)($row['mrp'] ?? 0); }
                        $price = max(0, $basePrice - $saleDisc);
                    }
                }
            } else {
                if ($channel === 'wholesale') {
                    $wsSale = (isset($row['wholesale_sale_price']) && (float)$row['wholesale_sale_price'] > 0) ? (float)$row['wholesale_sale_price'] : null;
                    if ($wsSale !== null) {
                        $price = max(0, $wsSale);
                    } else {
                        $basePrice = (float)($row['wholesale_price'] ?? 0);
                        if ($basePrice <= 0) { $basePrice = (float)($row['retail_price'] ?? 0); }
                        if ($basePrice <= 0) { $basePrice = (float)($row['mrp'] ?? 0); }
                        $price = max(0, $basePrice - $saleDisc);
                    }
                } elseif ($channel === 'reseller') {
                    $resSale = (isset($row['reseller_sale_price']) && (float)$row['reseller_sale_price'] > 0) ? (float)$row['reseller_sale_price'] : null;
                    if ($resSale !== null) {
                        $price = max(0, $resSale);
                    } else {
                        $basePrice = (float)($row['reseller_price'] ?? 0);
                        if ($basePrice <= 0) { $basePrice = (float)($row['retail_price'] ?? 0); }
                        if ($basePrice <= 0) { $basePrice = (float)($row['mrp'] ?? 0); }
                        $price = max(0, $basePrice - $saleDisc);
                    }
                } elseif ($channel === 'retailer') {
                    $retSale = (isset($row['retailer_sale_price']) && (float)$row['retailer_sale_price'] > 0) ? (float)$row['retailer_sale_price'] : null;
                    if ($retSale !== null) {
                        $price = max(0, $retSale);
                    } else {
                        $basePrice = (float)($row['retail_price'] ?? 0);
                        if ($basePrice <= 0) { $basePrice = (float)($row['wholesale_price'] ?? 0); }
                        if ($basePrice <= 0) { $basePrice = (float)($row['mrp'] ?? 0); }
                        $price = max(0, $basePrice - $saleDisc);
                    }
                } else { // guest / customer
                    $custSalePrice = (float)($row['customer_sale_price'] ?? 0);
                    $custPrice = (float)($row['customer_price'] ?? 0);
                    if ($custSalePrice > 0) {
                        $price = $custSalePrice;
                    } elseif ($custPrice > 0) {
                        $price = max(0, $custPrice - $saleDisc);
                    } else {
                        $basePrice = (float)($row['retail_price'] ?? 0);
                        if ($basePrice <= 0) { $basePrice = (float)($row['mrp'] ?? 0); }
                        $price = max(0, $basePrice - $saleDisc);
                    }
                }
            }

            // Fetch active variants for this product
            $vRows = [];
            try {
                $vStmt = $pdo->prepare("SELECT * FROM product_variants WHERE product_id = ?{$activeVariantFilter} ORDER BY id ASC");
                $vStmt->execute([(int)$row['id']]);
                $vRows = $vStmt->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\Throwable $ve) {
                $vRows = [];
            }

            $out[(int)$row['id']] = [
                'price'           => round($price, 2),
                'sku'             => (string)$row['sku'],
                'title'           => (string)$row['title'],
                'stock'           => (int)$row['stock_qty'],
                'status'          => strtolower((string)$row['status']),
                'selling_type'    => $sellingType,
                'variants'        => $vRows,
                'full_set_pieces' => max(1, count($vRows))
            ];
        }
        return $out;
    }

    /**
     * Create order record with real MySQL transaction & stock decrement
     */
    public static function createOrder(array $orderData): array
    {
        $pdo = Database::getConnection();
        $liveDb = ($pdo !== null && !Database::isMockMode());
        $orderNumber = !empty($orderData['order_number'])
            ? trim((string)$orderData['order_number'])
            : OrderNumberSettings::generate($pdo);
        $items = $orderData['items'] ?? [];
        $idempotencyKey = trim((string)($orderData['idempotency_key'] ?? ''));
        if (strlen($idempotencyKey) > 64) {
            return [
                'success' => false,
                'id' => 0,
                'order_number' => $orderNumber,
                'items' => is_array($items) ? $items : [],
                'items_count' => is_array($items) ? count($items) : 0,
                'error' => 'idempotency_key_too_long',
                'message' => 'The idempotency key must not exceed 64 characters.',
            ];
        }
        // This cache only models idempotency when no durable database exists.
        // A live request must always compare against the persisted order and
        // its line items, even when it repeats a key in the same PHP process.
        if (!$liveDb && $idempotencyKey !== '' && isset(self::$mockIdempotencyCache[$idempotencyKey])) {
            return self::$mockIdempotencyCache[$idempotencyKey];
        }

        // Channel first: it decides the price tier, so it must be settled before
        // anything is priced.
        $channel = self::resolveChannel($orderData);
        $isTradeChannel = in_array($channel, ['wholesale', 'retailer'], true);

        // Unit prices are read from the products table, never from the request.
        // A tampered "price" (or "mrp"/"total") in the payload is now ignored.
        $catalog = $liveDb ? self::resolveItemPrices($pdo, $items, $channel) : [];

        $subtotal = 0.0;
        $pricedItems = [];
        $missing = [];
        $unavailable = [];

        foreach ($items as $item) {
            $prodId = (int)($item['id'] ?? $item['product_id'] ?? 0);
            $qty = max(1, (int)($item['quantity'] ?? $item['qty'] ?? 1));

            if ($liveDb) {
                if (!isset($catalog[$prodId])) {
                    // Refuse to invent a price for something not in the catalogue.
                    $missing[] = ($prodId > 0 ? ('#' . $prodId) : 'item with no product id');
                    continue;
                }
                $row = $catalog[$prodId];
                $sellingType = $row['selling_type'];

                // Full Set Role Security Check
                if ($sellingType === 'full_set' && !$isTradeChannel) {
                    $unavailable[] = $row['title'] . ' (Full Set products are exclusively available to verified Retailers & Wholesalers)';
                    continue;
                }

                // A submitted variant must belong to this product and match
                // the selected color/size. Otherwise a caller could pair a
                // product with another product's variant ID.
                if ($sellingType !== 'full_set') {
                    $variants = is_array($row['variants'] ?? null) ? $row['variants'] : [];
                    $requestedVariantId = (int)($item['variant_id'] ?? 0);
                    $requestedColor = trim((string)($item['color'] ?? $item['variant_color'] ?? ''));
                    $requestedSize = trim((string)($item['size'] ?? $item['variant_size'] ?? ''));
                    $matchedVariant = null;

                    if ($requestedVariantId > 0) {
                        foreach ($variants as $variant) {
                            if ((int)($variant['id'] ?? 0) === $requestedVariantId) {
                                $matchedVariant = $variant;
                                break;
                            }
                        }
                    } elseif ($variants !== [] && $requestedColor !== '' && $requestedSize !== '') {
                        foreach ($variants as $variant) {
                            if (strcasecmp((string)($variant['color_name'] ?? ''), $requestedColor) === 0
                                && strcasecmp((string)($variant['size_name'] ?? ''), $requestedSize) === 0) {
                                $matchedVariant = $variant;
                                break;
                            }
                        }
                    }

                    if ($requestedVariantId > 0 || $variants !== []) {
                        $matchedColor = trim((string)($matchedVariant['color_name'] ?? ''));
                        $matchedSize = trim((string)($matchedVariant['size_name'] ?? ''));
                        $variantStatus = strtolower(trim((string)($matchedVariant['status'] ?? 'active')));
                        if (!$matchedVariant || $variantStatus !== 'active'
                            || ($requestedColor !== '' && strcasecmp($matchedColor, $requestedColor) !== 0)
                            || ($requestedSize !== '' && strcasecmp($matchedSize, $requestedSize) !== 0)) {
                            $unavailable[] = $row['title'] . ' (selected variant is not available for this product)';
                            continue;
                        }
                        if ((int)($matchedVariant['stock_qty'] ?? 0) < $qty) {
                            $unavailable[] = $row['title'] . ' (' . $matchedColor . ' / ' . $matchedSize . ' has insufficient stock)';
                            continue;
                        }
                        $item['variant_id'] = (int)$matchedVariant['id'];
                        $item['color'] = $matchedColor;
                        $item['size'] = $matchedSize;
                        if (!empty($matchedVariant['sku'])) {
                            $item['sku'] = (string)$matchedVariant['sku'];
                        }
                    }
                }

                // Wholesaler MCQ Validation for Single Piece
                // Wholesaler must purchase the full MCQ (Available Colors × Available Sizes) or valid multiples
                if ($sellingType === 'single_piece' && $channel === 'wholesale') {
                    $mcqCalc = ProductCatalog::calculateWholesalerMcq(['variants' => $row['variants'] ?? []]);
                    $requiredMcq = (int)($mcqCalc['mcq'] ?? 0);
                    $colorsCount = (int)($mcqCalc['color_count'] ?? 0);
                    $sizesCount = (int)($mcqCalc['size_count'] ?? 0);

                    if ($requiredMcq > 0) {
                        if ($qty < $requiredMcq || ($qty % $requiredMcq !== 0)) {
                            $unavailable[] = $row['title'] . " (Wholesale MCQ requires full lot multiples of {$requiredMcq} pieces [{$colorsCount} Colours × {$sizesCount} Sizes], but {$qty} requested)";
                            continue;
                        }
                    }
                }

                // Don't sell drafts, discontinued lines, or more than is on hand
                if ($row['status'] === 'draft' || $row['status'] === 'out_of_stock') {
                    $unavailable[] = $row['title'] . ' (not available)';
                    continue;
                }

                $price = $row['price'];
                $item['price'] = $price;
                $item['sku'] = !empty($item['sku']) ? $item['sku'] : $row['sku'];
                $item['title'] = $row['title'];
                $item['selling_type'] = $sellingType;
                $item['variants'] = $row['variants'];
                $item['full_set_pieces'] = $row['full_set_pieces'];

                if ($sellingType === 'full_set') {
                    $fullSetPieces = $row['full_set_pieces'];
                    $lineTotal = round($price * $fullSetPieces * $qty, 2);
                } else {
                    $lineTotal = round($price * $qty, 2);
                }
            } else {
                // Offline/demo mode cannot verify anything against the DB.
                $price = (float)($item['price'] ?? 0);
                $sellingType = $item['selling_type'] ?? 'single_piece';
                $lineTotal = round($price * $qty, 2);
            }

            $item['product_id'] = $prodId;
            $item['quantity'] = $qty;
            $item['line_total'] = $lineTotal;
            $pricedItems[] = $item;
            $subtotal += $lineTotal;
        }

        if (!empty($missing)) {
            return [
                'success' => false,
                'order_number' => $orderNumber,
                'message' => 'These products are no longer available: ' . implode(', ', $missing) . '. Please refresh your bag and try again.',
                'items' => $items,
                'items_count' => count($items),
                'total_amount' => 0.0
            ];
        }

        if (!empty($unavailable)) {
            return [
                'success' => false,
                'order_number' => $orderNumber,
                'message' => 'Sorry, we cannot fulfil this order: ' . implode('; ', $unavailable) . '.',
                'items' => $items,
                'items_count' => count($items),
                'total_amount' => 0.0
            ];
        }

        if (empty($pricedItems)) {
            return [
                'success' => false,
                'order_number' => $orderNumber,
                'message' => 'This order has no valid items.',
                'items' => [],
                'items_count' => 0,
                'total_amount' => 0.0
            ];
        }

        $items = $pricedItems;
        $subtotal = round($subtotal, 2);

        // Discount is server-authoritative: never trust a client-supplied
        // amount. It is honoured only when a live, active coupon justifies it
        // for this subtotal. Offline/mock mode cannot verify against the DB, so
        $couponCode = (string)($orderData['coupon_code'] ?? '');
        // Customer ownership and customer-specific coupon eligibility must be
        // derived from the active session. Only a verified admin may select a
        // customer on behalf of the account; guests are matched by phone below.
        $customerId = !empty($_SESSION['admin_logged_in'])
            ? (int)($orderData['customer_id'] ?? 0)
            : (int)($_SESSION['user']['id'] ?? 0);
        $customerName = trim($orderData['customer_name'] ?? 'Direct Customer');
        $customerPhone = trim($orderData['customer_phone'] ?? '');

        if (Database::isMockMode()) {
            $discount = max(0.0, min((float)($orderData['discount'] ?? 0.0), $subtotal));
        } else {
            $discount = self::resolveCouponDiscount($couponCode, $subtotal, $channel, $customerPhone, $customerId);
        }
        $shipping = (float)($orderData['shipping'] ?? 0.0);
        $gstRate = PricingCalculator::getConfiguredGstRate();
        // Handling fee is sourced from the server-side gateway config and
        // persisted separately so checkout, payment ledger, and order totals agree.
        $paymentMethod = strtolower(trim((string)($orderData['payment_method'] ?? 'direct_upi')));
        $paymentFee = $liveDb ? self::getConfiguredOrderPaymentFee($paymentMethod) : 0.0;

        $calc = PricingCalculator::calculateOrderTotal($subtotal, $discount, $shipping, $gstRate);
        $grandTotal = round((float)($calc['grand_total'] ?? $subtotal) + $paymentFee, 2);
        $calc['payment_fee'] = $paymentFee;
        $calc['grand_total'] = $grandTotal;
        $calc['formatted_grand_total'] = PricingCalculator::formatInr($grandTotal);
        $gstAmount = (float)($calc['gst_amount'] ?? $calc['gst'] ?? 0.0);
        $shippingAddress = trim((string)($orderData['shipping_address'] ?? ''));
        $shippingCity = trim((string)($orderData['shipping_city'] ?? ''));
        $shippingState = trim((string)($orderData['shipping_state'] ?? ''));
        $shippingPincode = trim((string)($orderData['shipping_pincode'] ?? ''));
        // $channel was already resolved from the session above — do not re-read
        // it from the request here.
        $paymentStatus = $orderData['payment_status'] ?? 'pending';
        $fulfillmentStatus = $orderData['fulfillment_status'] ?? 'processing';

        // A signed-in customer's order always belongs to them, so a posted
        // customer_id cannot be used to attribute spend to somebody else.
        if (empty($_SESSION['admin_logged_in']) && !empty($_SESSION['user']['id'])) {
            $customerId = (int)$_SESSION['user']['id'];
        }

        $isCreditOrder = strtolower(trim((string)$paymentStatus)) === 'credit';
        if ($isCreditOrder !== ($paymentMethod === 'credit')
            || ($isCreditOrder && (empty($_SESSION['admin_logged_in'])
                || !in_array($channel, ['wholesale', 'retailer'], true)
                || $customerId <= 0))) {
            return [
                'success' => false,
                'id' => 0,
                'order_number' => $orderNumber,
                'message' => 'Trade credit requires an administrator, a saved wholesale or retailer customer, and matching credit payment fields.',
            ];
        }

        // ── ENTERPRISE IDEMPOTENCY & ACTIVE ORDER REUSE GUARD ──
        // Eliminates duplicate order creation when users change payment methods,
        // retry failed payments, or double-click submit during checkout.
        if ($liveDb) {
            $passedOrderNum = trim((string)($orderData['order_number'] ?? ''));
            $phoneKey = PhoneNumber::normalizeIndianMobile($customerPhone);

            $existing = null;
            $matchedByIdempotencyKey = false;

            // Step 0: Check by idempotency_key if provided
            if ($idempotencyKey !== '') {
                try {
                    if (self::ordersHasColumn($pdo, 'idempotency_key')) {
                        $idemStmt = $pdo->prepare("SELECT * FROM orders WHERE idempotency_key = ? LIMIT 1");
                        $idemStmt->execute([$idempotencyKey]);
                        $foundIdem = $idemStmt->fetch(\PDO::FETCH_ASSOC);
                        if ($foundIdem) {
                            $existing = $foundIdem;
                            $matchedByIdempotencyKey = true;
                        }
                    }
                } catch (\Throwable $ie) {}
            }

            // An idempotency key is bound to the original buyer, address,
            // channel, total and exact line items. Reusing a key for an edited
            // cart must never return an old order alongside new checkout data.
            if ($matchedByIdempotencyKey && !self::idempotencyPayloadMatches(
                $pdo,
                $existing,
                $items,
                $channel,
                $customerPhone,
                $shippingAddress,
                $grandTotal,
                $paymentFee
            )) {
                return [
                    'success' => false,
                    'id' => 0,
                    'order_number' => (string)($existing['order_number'] ?? ''),
                    'message' => 'This checkout retry key is already bound to a different order request. Start a new checkout.',
                    'idempotency_conflict' => true
                ];
            }

            if ($matchedByIdempotencyKey) {
                $existingFulfillment = strtolower(trim((string)(
                    $existing['fulfillment_status'] ?? ($existing['order_status'] ?? ($existing['status'] ?? ''))
                )));
                if ($existingFulfillment === 'cancelled') {
                    return [
                        'success' => false,
                        'id' => 0,
                        'order_number' => (string)($existing['order_number'] ?? ''),
                        'message' => 'This unpaid order was cancelled after its payment window expired. Start checkout again to place a new order.',
                        'idempotency_conflict' => true
                    ];
                }

                if (!in_array(strtolower((string)($existing['payment_status'] ?? '')), ['pending', 'unpaid', 'credit'], true)) {
                    return self::reusedOrderResult(
                        $existing,
                        $items,
                        $orderData,
                        $customerName,
                        $customerPhone,
                        $shippingAddress,
                        $channel,
                        $calc,
                        (float)($existing['total_amount'] ?? $grandTotal),
                        'The existing order for this checkout retry key was reused.'
                    );
                }
            }

            // Step 1: Check by explicit order_number if provided
            if (!$existing && !empty($passedOrderNum)) {
                $checkStmt = $pdo->prepare("SELECT * FROM orders WHERE order_number = ? LIMIT 1");
                $checkStmt->execute([$passedOrderNum]);
                $existing = $checkStmt->fetch(\PDO::FETCH_ASSOC);
            }

            // Step 2: Check for rapid double-click duplicate (exact same total & phone within 15 seconds)
            if (!$existing && empty($passedOrderNum) && $phoneKey !== null) {
                $isSqlite = ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite');
                $timeClause = $isSqlite
                    ? "created_at >= datetime('now', '-15 seconds')"
                    : "created_at >= (NOW() - INTERVAL 15 SECOND)";
                $dedupStmt = $pdo->prepare("
                    SELECT * FROM orders 
                    WHERE " . PhoneNumber::sqlDigitsExpression('customer_phone') . " LIKE ?
                      AND channel = ?
                      AND ABS(total_amount - ?) < 0.01
                      AND payment_status IN ('pending', 'unpaid')
                      AND {$timeClause}
                    ORDER BY id DESC LIMIT 50
                ");
                $dedupStmt->execute(['%' . $phoneKey, $channel, $grandTotal]);
                foreach ($dedupStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $candidate) {
                    $candidatePhoneKey = PhoneNumber::normalizeIndianMobile((string)($candidate['customer_phone'] ?? ''));
                    if ($candidatePhoneKey === null || !hash_equals($phoneKey, $candidatePhoneKey)) continue;
                    $foundStatus = strtolower(trim((string)($candidate['fulfillment_status'] ?? ($candidate['order_status'] ?? ($candidate['status'] ?? '')))));
                    if ($foundStatus !== 'cancelled') {
                        $existing = $candidate;
                        break;
                    }
                }
            }

            // A caller-provided order number can point at another buyer's
            // pending order. Reuse only when the persisted buyer, address,
            // channel, total, and line items match this request. A rapid
            // duplicate candidate with a different cart is ignored so a new
            // order can be created; an explicit conflicting number is rejected.
            if ($existing && !$matchedByIdempotencyKey && !self::idempotencyPayloadMatches(
                $pdo,
                $existing,
                $items,
                $channel,
                $customerPhone,
                $shippingAddress,
                $grandTotal,
                $paymentFee
            )) {
                if ($passedOrderNum !== '') {
                    return [
                        'success' => false,
                        'id' => 0,
                        'order_number' => '',
                        'message' => 'This order number cannot be reused for a different buyer or checkout request.',
                        'idempotency_conflict' => true
                    ];
                }
                $existing = null;
            }

            if ($existing) {
                $existingFulfillment = strtolower(trim((string)(
                    $existing['fulfillment_status'] ?? ($existing['order_status'] ?? ($existing['status'] ?? ''))
                )));
                if ($existingFulfillment === 'cancelled') {
                    return [
                        'success' => false,
                        'id' => 0,
                        'order_number' => (string)($existing['order_number'] ?? ''),
                        'message' => 'This unpaid order was cancelled after its payment window expired. Start checkout again to place a new order.',
                        'idempotency_conflict' => true
                    ];
                }
            }

            // Step 3: If an active pending order exists, update payment details and return existing order
            if ($existing && in_array(strtolower((string)($existing['payment_status'] ?? '')), ['pending', 'unpaid', 'credit'], true)) {
                $dbOrderId = (int)$existing['id'];
                $orderNumber = (string)$existing['order_number'];
                $orderTotal = $grandTotal;

                try {
                    $updCols = "payment_method = ?, customer_name = ?, total_amount = ?";
                    $updParams = [$paymentMethod, $customerName, $grandTotal];
                    if (self::ordersHasColumn($pdo, 'payment_fee')) {
                        $updCols .= ', payment_fee = ?';
                        $updParams[] = $paymentFee;
                    }
                    if ($shippingAddress !== '' && self::ordersHasColumn($pdo, 'shipping_address')) {
                        $updCols .= ", shipping_address = ?";
                        $updParams[] = $shippingAddress;
                    }
                    foreach (['shipping_city' => $shippingCity, 'shipping_state' => $shippingState, 'shipping_pincode' => $shippingPincode] as $addressColumn => $addressValue) {
                        if ($addressValue !== '' && self::ordersHasColumn($pdo, $addressColumn)) {
                            $updCols .= ", {$addressColumn} = ?";
                            $updParams[] = $addressValue;
                        }
                    }
                    $updParams[] = $dbOrderId;
                    $pdo->prepare("UPDATE orders SET {$updCols} WHERE id = ?")->execute($updParams);
                } catch (\Throwable $uex) {
                    error_log('DT Order deduplication update failed: ' . $uex->getMessage());
                }

                return self::reusedOrderResult(
                    $existing,
                    $items,
                    $orderData,
                    $customerName,
                    $customerPhone,
                    $shippingAddress,
                    $channel,
                    $calc,
                    $orderTotal,
                    'Active order session reused and updated.'
                );
            }
        }

        $dbOrderId = 0;
        $dbPublicMessage = null;

        if ($liveDb) {
            try {
                $pdo->beginTransaction();

                // If customerId is 0, lookup by phone or insert guest customer
                if ($customerId <= 0 && !empty($customerPhone)) {
                    $cStmt = $pdo->prepare("SELECT id FROM customers WHERE phone = ? LIMIT 1");
                    $cStmt->execute([$customerPhone]);
                    $existing = $cStmt->fetch(\PDO::FETCH_ASSOC);
                    if ($existing) {
                        $customerId = (int)$existing['id'];
                    } else {
                        $custType = in_array($channel, ['retail', 'wholesale', 'reseller'], true) ? $channel : 'retail';

                        // A guest has no password, so this INSERT never named
                        // password_hash. On the current schema the column is
                        // nullable and that is fine, but a database created from
                        // the older schema.sql declares it VARCHAR(255) NOT NULL
                        // with no default - and MySQL in strict mode then rejects
                        // the row with "Field 'password_hash' doesn't have a
                        // default value". That happens inside this transaction, so
                        // the whole order was rolled back and guest checkout failed
                        // outright. Ask the live table what it needs and satisfy it:
                        // '' is written only when the column refuses NULL, and an
                        // empty hash is exactly what "no password set" means
                        // everywhere else (Auth::login refuses it and
                        // Auth::register lets the owner claim the row later).
                        $custCols = "name, phone, email, type, status, created_at";
                        $custVals = "?, ?, ?, ?, 'active', NOW()";
                        $custParams = [$customerName, $customerPhone, $orderData['customer_email'] ?? '', $custType];
                        try {
                            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
                                $pwStmt = $pdo->query("SHOW COLUMNS FROM `customers` LIKE 'password_hash'");
                                $pwCol = $pwStmt ? $pwStmt->fetch(\PDO::FETCH_ASSOC) : null;
                                if ($pwCol && ($pwCol['Null'] ?? 'YES') === 'NO' && ($pwCol['Default'] ?? null) === null) {
                                    $custCols = "name, phone, email, password_hash, type, status, created_at";
                                    $custVals = "?, ?, ?, ?, ?, 'active', NOW()";
                                    $custParams = [$customerName, $customerPhone, $orderData['customer_email'] ?? '', '', $custType];
                                }
                            }
                        } catch (\Exception $pwEx) {
                            // Column introspection is a convenience, not a
                            // requirement; fall through to the standard insert.
                            error_log('DT guest customer column check failed: ' . $pwEx->getMessage());
                        }

                        $insCust = $pdo->prepare("INSERT INTO customers ({$custCols}) VALUES ({$custVals})");
                        $insCust->execute($custParams);
                        $customerId = (int)$pdo->lastInsertId();
                    }
                }

                if ($isCreditOrder) {
                    if (!self::tableHasColumn($pdo, 'customers', 'credit_limit')
                        || !self::tableHasColumn($pdo, 'customers', 'outstanding_balance')) {
                        throw new \RuntimeException('Trade credit terms are unavailable for this customer database.');
                    }
                    $creditLock = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
                    $creditCustomerStmt = $pdo->prepare("SELECT type, status, credit_limit, outstanding_balance FROM customers WHERE id = ? LIMIT 1{$creditLock}");
                    $creditCustomerStmt->execute([$customerId]);
                    $creditCustomer = $creditCustomerStmt->fetch(\PDO::FETCH_ASSOC);
                    if (!$creditCustomer
                        || strtolower(trim((string)($creditCustomer['type'] ?? ''))) !== $channel
                        || strtolower(trim((string)($creditCustomer['status'] ?? ''))) !== 'active') {
                        throw new \RuntimeException('Trade credit is limited to an active customer whose saved account type matches the order channel.');
                    }
                    $creditLimit = max(0.0, (float)$creditCustomer['credit_limit']);
                    $outstanding = max(0.0, (float)$creditCustomer['outstanding_balance']);
                    if ($grandTotal > max(0.0, $creditLimit - $outstanding) + 0.004) {
                        throw new \RuntimeException('Trade credit limit exceeded. Available credit: ₹' . number_format(max(0.0, $creditLimit - $outstanding), 2) . '.');
                    }
                    $creditUpdate = $pdo->prepare("UPDATE customers
                        SET outstanding_balance = COALESCE(outstanding_balance, 0) + ?
                        WHERE id = ? AND LOWER(COALESCE(type, '')) = ? AND LOWER(COALESCE(status, '')) = 'active'
                          AND COALESCE(outstanding_balance, 0) + ? <= COALESCE(credit_limit, 0)");
                    $creditUpdate->execute([$grandTotal, $customerId, $channel, $grandTotal]);
                    if ($creditUpdate->rowCount() !== 1) {
                        throw new \RuntimeException('Trade credit balance update could not be confirmed; the order was not saved.');
                    }
                }

                // Map and validate status enums
                $validFulfillment = in_array($fulfillmentStatus, ['unfulfilled','processing','dispatched','delivered','cancelled']) ? $fulfillmentStatus : 'processing';
                $validPayment = in_array($paymentStatus, ['pending','paid','credit','refunded']) ? $paymentStatus : 'pending';

                // Insert into orders table. shipping_address is included only when the
                // live table actually has the column, so order creation never fails on a
                // database that predates the column (it self-heals once migrate.php re-runs).
                $cols = "order_number, customer_id, customer_name, customer_phone, channel, subtotal, discount, gst_rate, gst_amount, shipping_fee, total_amount, payment_method, payment_status, fulfillment_status, tracking_number, courier_name";
                $vals = "?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, NULL";
                $orderParams = [
                    $orderNumber,
                    $customerId,
                    $customerName,
                    $customerPhone,
                    $channel,
                    $subtotal,
                    $discount,
                    $gstRate,
                    $gstAmount,
                    $shipping,
                    $grandTotal,
                    $paymentMethod,
                    $validPayment,
                    $validFulfillment
                ];

                if (self::ordersHasColumn($pdo, 'payment_fee')) {
                    $cols .= ', payment_fee';
                    $vals .= ', ?';
                    $orderParams[] = $paymentFee;
                }

                if ($shippingAddress !== '' && self::ordersHasColumn($pdo, 'shipping_address')) {
                    $cols .= ", shipping_address";
                    $vals .= ", ?";
                    $orderParams[] = $shippingAddress;
                }
                foreach (['shipping_city' => $shippingCity, 'shipping_state' => $shippingState, 'shipping_pincode' => $shippingPincode] as $addressColumn => $addressValue) {
                    if ($addressValue !== '' && self::ordersHasColumn($pdo, $addressColumn)) {
                        $cols .= ", {$addressColumn}";
                        $vals .= ", ?";
                        $orderParams[] = $addressValue;
                    }
                }

                if (self::ordersHasColumn($pdo, 'notes')) {
                    $cols .= ", notes";
                    $vals .= ", ?";
                    $orderParams[] = '[stock_reserved]';
                }

                if ($idempotencyKey !== '' && self::ordersHasColumn($pdo, 'idempotency_key')) {
                    $cols .= ", idempotency_key";
                    $vals .= ", ?";
                    $orderParams[] = $idempotencyKey;
                }

                if (self::ordersHasColumn($pdo, 'stock_decremented')) {
                    $cols .= ", stock_decremented";
                    $vals .= ", 1";
                }

                $stmt = $pdo->prepare("INSERT INTO orders ({$cols}, created_at) VALUES ({$vals}, NOW())");
                $stmt->execute($orderParams);
                $dbOrderId = (int)$pdo->lastInsertId();

                // Insert order items & update product stock. The chosen colour and
                // size are stored when the live table has the columns (added by
                // database/migrate.php); on an older database the order still
                // saves, just without the variant, instead of failing outright.
                $hasVariantCols = self::tableHasColumn($pdo, 'order_items', 'variant_color')
                    && self::tableHasColumn($pdo, 'order_items', 'variant_size');
                $hasSellingTypeCol = self::tableHasColumn($pdo, 'order_items', 'selling_type');
                $hasVariantIdCol = self::tableHasColumn($pdo, 'order_items', 'variant_id');

                if ($hasVariantCols && $hasSellingTypeCol && $hasVariantIdCol) {
                    $itemStmt = $pdo->prepare("
                        INSERT INTO order_items (order_id, product_id, variant_id, product_title, sku, selling_type, variant_color, variant_size, unit_price, quantity, total_price)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                } elseif ($hasVariantCols && $hasSellingTypeCol) {
                    $itemStmt = $pdo->prepare("
                        INSERT INTO order_items (order_id, product_id, product_title, sku, selling_type, variant_color, variant_size, unit_price, quantity, total_price)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                } elseif ($hasVariantCols) {
                    $itemStmt = $pdo->prepare("
                        INSERT INTO order_items (order_id, product_id, product_title, sku, variant_color, variant_size, unit_price, quantity, total_price)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                } else {
                    $itemStmt = $pdo->prepare("
                        INSERT INTO order_items (order_id, product_id, product_title, sku, unit_price, quantity, total_price)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                }

                $isSqlite = ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite');
                $safeStockExpr = $isSqlite ? "MAX(0, stock_qty - ?)" : "GREATEST(0, stock_qty - ?)";

                $stockStmt = $pdo->prepare("
                    UPDATE products
                    SET stock_qty = {$safeStockExpr}
                    WHERE id = ? AND stock_qty >= ?
                ");

                $variantByIdStockStmt = $pdo->prepare("
                    UPDATE product_variants
                    SET stock_qty = {$safeStockExpr}
                    WHERE id = ? AND product_id = ? AND stock_qty >= ?
                ");

                $variantStockStmt = $pdo->prepare("
                    UPDATE product_variants
                    SET stock_qty = {$safeStockExpr}
                    WHERE product_id = ? AND LOWER(color_name) = LOWER(?) AND LOWER(size_name) = LOWER(?) AND stock_qty >= ?
                ");

                $activeVariantFilter = self::activeVariantFilter($pdo);
                $variantAllStockStmt = $pdo->prepare("
                    UPDATE product_variants
                    SET stock_qty = {$safeStockExpr}
                    WHERE product_id = ? AND stock_qty >= ?{$activeVariantFilter}
                ");
                $ledgerStockStmt = $pdo->prepare('SELECT stock_qty FROM products WHERE id = ? LIMIT 1');
                $ledgerInsertStmt = $pdo->prepare("INSERT INTO inventory_ledger
                    (product_id, variant_id, sku, movement_type, previous_qty, adjustment_qty, new_qty, reason, reference_id, operator, created_at)
                    VALUES (?, ?, ?, 'order_deduction', ?, ?, ?, ?, ?, 'System/OrderManager', NOW())");

                foreach ($items as $it) {
                    // $items has already been rewritten with catalogue prices,
                    // titles and SKUs, so nothing here comes from the request.
                    $prodId = (int)($it['product_id'] ?? $it['id'] ?? 0);
                    $prodTitle = $it['title'] ?? $it['name'] ?? 'Silk Saree';
                    $prodSku = $it['sku'] ?? 'DT-SKU';
                    $unitPrice = (float)($it['price'] ?? 0);
                    $qty = max(1, (int)($it['quantity'] ?? $it['qty'] ?? 1));
                    $sellingType = $it['selling_type'] ?? 'single_piece';
                    $varId = null;
                    $totalPhysicalQty = $qty;

                    if ($sellingType === 'full_set') {
                        $fullSetPieces = max(1, (int)($it['full_set_pieces'] ?? 1));
                        $totalPhysicalQty = $qty * $fullSetPieces;
                        $totalItemPrice = round($unitPrice * $fullSetPieces * $qty, 2);
                        $vColor = 'All Configured Colors';
                        $vSize  = 'All Configured Sizes';

                        if ($hasVariantCols && $hasSellingTypeCol && $hasVariantIdCol) {
                            $itemStmt->execute([$dbOrderId, $prodId, null, $prodTitle, $prodSku, 'full_set', $vColor, $vSize, $unitPrice, $qty, $totalItemPrice]);
                        } elseif ($hasVariantCols && $hasSellingTypeCol) {
                            $itemStmt->execute([$dbOrderId, $prodId, $prodTitle, $prodSku, 'full_set', $vColor, $vSize, $unitPrice, $qty, $totalItemPrice]);
                        } elseif ($hasVariantCols) {
                            $itemStmt->execute([$dbOrderId, $prodId, $prodTitle, $prodSku, $vColor, $vSize, $unitPrice, $qty, $totalItemPrice]);
                        } else {
                            $itemStmt->execute([$dbOrderId, $prodId, $prodTitle, $prodSku, $unitPrice, $qty, $totalItemPrice]);
                        }

                        // Decrement products table stock
                        $stockStmt->execute([$totalPhysicalQty, $prodId, $totalPhysicalQty]);
                        if ($stockStmt->rowCount() !== 1) {
                            throw new \RuntimeException("Insufficient stock to reserve full-set product #{$prodId}.");
                        }
                        // The priced catalogue snapshot was read before this
                        // transaction. Recheck after locking product stock so a
                        // concurrent admin variant edit cannot silently change
                        // the set represented by this order line.
                        if (!self::fullSetVariantSetMatches($pdo, $prodId, is_array($it['variants'] ?? null) ? $it['variants'] : [])) {
                            throw new \RuntimeException("The full-set options for product #{$prodId} changed during checkout. Refresh the catalogue and try again.");
                        }
                        // Decrement each variant in product_variants
                        $variantAllStockStmt->execute([$qty, $prodId, $qty]);
                        $expectedVariants = is_array($it['variants'] ?? null) ? count($it['variants']) : 0;
                        if ($expectedVariants > 0 && $variantAllStockStmt->rowCount() !== $expectedVariants) {
                            throw new \RuntimeException("One or more variants for full-set product #{$prodId} could not be reserved.");
                        }
                    } else {
                        $totalItemPrice = round($unitPrice * $qty, 2);
                        $vColor = self::variantValue($it['color'] ?? $it['variant_color'] ?? '', ['standard']);
                        $vSize  = self::variantValue($it['size'] ?? $it['variant_size'] ?? '', ['standard']);
                        $varId  = !empty($it['variant_id']) ? (int)$it['variant_id'] : null;

                        // If variant_id is provided, populate variant color, size, and SKU from product variants if empty
                        if ($varId > 0 && !empty($it['variants']) && is_array($it['variants'])) {
                            foreach ($it['variants'] as $vCandidate) {
                                if ((int)$vCandidate['id'] === $varId) {
                                    if (empty($vColor) && !empty($vCandidate['color_name'])) {
                                        $vColor = $vCandidate['color_name'];
                                    }
                                    if (empty($vSize) && !empty($vCandidate['size_name'])) {
                                        $vSize = $vCandidate['size_name'];
                                    }
                                    if (!empty($vCandidate['sku'])) {
                                        $prodSku = $vCandidate['sku'];
                                    }
                                    break;
                                }
                            }
                        }

                        // If varId is not provided, try to match by color & size
                        if (!$varId && !empty($it['variants']) && is_array($it['variants'])) {
                            foreach ($it['variants'] as $vCandidate) {
                                if (strcasecmp((string)($vCandidate['color_name'] ?? ''), (string)$vColor) === 0 && strcasecmp((string)($vCandidate['size_name'] ?? ''), (string)$vSize) === 0) {
                                    $varId = (int)$vCandidate['id'];
                                    if (!empty($vCandidate['sku'])) {
                                        $prodSku = $vCandidate['sku'];
                                    }
                                    break;
                                }
                            }
                        }

                        if ($hasVariantCols && $hasSellingTypeCol && $hasVariantIdCol) {
                            $itemStmt->execute([$dbOrderId, $prodId, $varId, $prodTitle, $prodSku, 'single_piece', $vColor, $vSize, $unitPrice, $qty, $totalItemPrice]);
                        } elseif ($hasVariantCols && $hasSellingTypeCol) {
                            $itemStmt->execute([$dbOrderId, $prodId, $prodTitle, $prodSku, 'single_piece', $vColor, $vSize, $unitPrice, $qty, $totalItemPrice]);
                        } elseif ($hasVariantCols) {
                            $itemStmt->execute([$dbOrderId, $prodId, $prodTitle, $prodSku, $vColor, $vSize, $unitPrice, $qty, $totalItemPrice]);
                        } else {
                            $itemStmt->execute([$dbOrderId, $prodId, $prodTitle, $prodSku, $unitPrice, $qty, $totalItemPrice]);
                        }

                        // Decrement products table stock
                        $stockStmt->execute([$qty, $prodId, $qty]);
                        if ($stockStmt->rowCount() !== 1) {
                            throw new \RuntimeException("Insufficient stock to reserve product #{$prodId}.");
                        }

                        // Decrement specific variant stock by ID if present, otherwise by color & size
                        if ($varId && $varId > 0) {
                            $variantByIdStockStmt->execute([$qty, $varId, $prodId, $qty]);
                            if ($variantByIdStockStmt->rowCount() !== 1) {
                                throw new \RuntimeException("Insufficient stock to reserve variant #{$varId}.");
                            }
                        } elseif (is_string($vColor) && $vColor !== '' && is_string($vSize) && $vSize !== '') {
                            $variantStockStmt->execute([$qty, $prodId, $vColor, $vSize, $qty]);
                            if ($variantStockStmt->rowCount() !== 1) {
                                throw new \RuntimeException("Selected variant stock could not be reserved for product #{$prodId}.");
                            }
                        }
                    }

                    $movementQty = $sellingType === 'full_set' ? $totalPhysicalQty : $qty;
                    $ledgerVariantId = $sellingType === 'full_set' ? null : ($varId !== null && $varId > 0 ? $varId : null);
                    $ledgerStockStmt->execute([$prodId]);
                    $stockAfter = $ledgerStockStmt->fetchColumn();
                    if ($stockAfter === false) {
                        throw new \RuntimeException("Inventory ledger could not read the reserved stock for product #{$prodId}.");
                    }
                    $stockAfter = (int)$stockAfter;
                    $stockBefore = $stockAfter + $movementQty;
                    $ledgerInsertStmt->execute([
                        $prodId,
                        $ledgerVariantId,
                        substr((string)$prodSku, 0, 100),
                        $stockBefore,
                        -$movementQty,
                        $stockAfter,
                        'Checkout stock reservation',
                        substr($orderNumber, 0, 100),
                    ]);
                    if ($ledgerInsertStmt->rowCount() !== 1) {
                        throw new \RuntimeException("Inventory deduction audit could not be confirmed for product #{$prodId}.");
                    }
                }

                // Update customer total_orders and lifetime_spend
                if ($customerId > 0) {
                    try {
                        $pdo->prepare("
                            UPDATE customers 
                            SET total_orders = COALESCE(total_orders, 0) + 1, 
                                lifetime_spend = COALESCE(lifetime_spend, 0) + ? 
                            WHERE id = ?
                        ")->execute([$grandTotal, $customerId]);
                    } catch (\Exception $ce) {}
                }

                // Record verified coupon redemption in coupon_usages ledger
                if ($discount > 0 && !empty($couponCode)) {
                    try {
                        require_once __DIR__ . '/DiscountEngine.php';
                        $couponRecorded = DiscountEngine::recordRedemption(
                            $couponCode,
                            $dbOrderId,
                            $orderNumber,
                            $customerId,
                            $customerPhone,
                            $customerName,
                            $discount,
                            $subtotal,
                            $channel
                        );
                        if (!$couponRecorded) {
                            throw new \RuntimeException('Coupon redemption could not be recorded.');
                        }
                    } catch (\Throwable $cpe) {
                        throw new \RuntimeException('Coupon redemption could not be recorded.', 0, $cpe);
                    }
                }

                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (self::isUniqueConstraintViolation($e) && $idempotencyKey !== '' && self::ordersHasColumn($pdo, 'idempotency_key')) {
                    try {
                        $winnerStmt = $pdo->prepare('SELECT * FROM orders WHERE idempotency_key = ? ORDER BY id ASC LIMIT 1');
                        $winnerStmt->execute([$idempotencyKey]);
                        $winner = $winnerStmt->fetch(\PDO::FETCH_ASSOC);
                        if (is_array($winner)) {
                            if (!self::idempotencyPayloadMatches(
                                $pdo,
                                $winner,
                                $items,
                                $channel,
                                $customerPhone,
                                $shippingAddress,
                                $grandTotal,
                                $paymentFee
                            )) {
                                return [
                                    'success' => false,
                                    'id' => 0,
                                    'order_number' => (string)($winner['order_number'] ?? ''),
                                    'message' => 'This checkout retry key is already bound to a different order request. Start a new checkout.',
                                    'idempotency_conflict' => true
                                ];
                            }
                            $winnerFulfillment = strtolower(trim((string)(
                                $winner['fulfillment_status'] ?? ($winner['order_status'] ?? ($winner['status'] ?? ''))
                            )));
                            if ($winnerFulfillment === 'cancelled') {
                                return [
                                    'success' => false,
                                    'id' => 0,
                                    'order_number' => (string)($winner['order_number'] ?? ''),
                                    'message' => 'This unpaid order was cancelled after its payment window expired. Start checkout again to place a new order.',
                                    'idempotency_conflict' => true
                                ];
                            }
                            return self::reusedOrderResult(
                                $winner,
                                $items,
                                $orderData,
                                $customerName,
                                $customerPhone,
                                $shippingAddress,
                                $channel,
                                $calc,
                                (float)($winner['total_amount'] ?? $grandTotal),
                                'Concurrent checkout request safely reused the existing order.'
                            );
                        }
                    } catch (\Throwable $winnerLookupError) {
                        error_log('DT checkout idempotency winner lookup failed: ' . $winnerLookupError->getMessage());
                    }
                }
                // lastInsertId() is assigned before stock reservation and item
                // persistence finish. A later exception rolls the transaction
                // back, so never expose that now-invalid ID as a successful order.
                $dbOrderId = 0;
                error_log('[ORDER CREATION ERROR] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
                $dbPublicMessage = ($e instanceof \RuntimeException && !($e instanceof \PDOException))
                    ? $e->getMessage()
                    : 'Order could not be saved. Confirm the saved details and retry.';
            }
        }

        $isSuccess = $liveDb ? ($dbOrderId > 0) : true;
        $orderResultPayload = [
            'success' => $isSuccess,
            'id' => $dbOrderId,
            'message' => $isSuccess ? null : ($dbPublicMessage ?? 'Order could not be saved. Confirm the saved details and retry.'),
            'order_number' => $orderNumber,
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'shipping_address' => $shippingAddress,
            'customer_email' => $orderData['customer_email'] ?? '',
            'channel' => $channel,
            'items' => $items,
            'items_count' => count($items),
            'pricing' => $calc,
            'total_amount' => $grandTotal,
            'payment_status' => $paymentStatus,
            'fulfillment_status' => $fulfillmentStatus,
            'created_at' => date('Y-m-d H:i:s'),
            'whatsapp_notice' => self::generateWhatsAppNotice(
                $orderNumber,
                $grandTotal,
                $customerName,
                (float)($calc['gst_rate'] ?? $gstRate)
            )
        ];

        if (!$liveDb && $idempotencyKey !== '') {
            self::$mockIdempotencyCache[$idempotencyKey] = $orderResultPayload;
        }

        return $orderResultPayload;
    }

    /** Build the same response shape for a durable idempotency retry winner. */
    private static function reusedOrderResult(
        array $existing,
        array $items,
        array $orderData,
        string $customerName,
        string $customerPhone,
        string $shippingAddress,
        string $channel,
        array $calc,
        float $totalAmount,
        string $message
    ): array {
        $orderNumber = (string)($existing['order_number'] ?? '');
        return [
            'success' => true,
            'id' => (int)($existing['id'] ?? 0),
            'order_number' => $orderNumber,
            'customer_name' => $customerName,
            'customer_phone' => $customerPhone,
            'shipping_address' => $shippingAddress,
            'customer_email' => $orderData['customer_email'] ?? ($existing['customer_email'] ?? ''),
            'channel' => $existing['channel'] ?? $channel,
            'items' => $items,
            'items_count' => count($items),
            'pricing' => $calc,
            'total_amount' => $totalAmount,
            'payment_status' => $existing['payment_status'] ?? 'pending',
            'fulfillment_status' => $existing['fulfillment_status'] ?? 'processing',
            'created_at' => $existing['created_at'] ?? date('Y-m-d H:i:s'),
            'whatsapp_notice' => self::generateWhatsAppNotice(
                $orderNumber,
                $totalAmount,
                $customerName,
                (float)($existing['gst_rate'] ?? ($calc['gst_rate'] ?? 5.0))
            ),
            'reused' => true,
            'message' => $message,
        ];
    }

    private static function isUniqueConstraintViolation(\Throwable $error): bool
    {
        if (!$error instanceof \PDOException) return false;
        $sqlState = (string)($error->errorInfo[0] ?? $error->getCode());
        $driverCode = (int)($error->errorInfo[1] ?? 0);
        return $sqlState === '23000' && in_array($driverCode, [19, 1062, 1555, 2067], true);
    }

    /**
     * Probe (once, cached) whether the live `orders` table has a given column.
     * Lets writes stay compatible with databases created before a column existed.
     */
    private static function ordersHasColumn(\PDO $pdo, string $column): bool
    {
        return self::tableHasColumn($pdo, 'orders', $column);
    }

    /**
     * Resolve an order reference without allowing a numeric business number to
     * be shadowed by an unrelated database primary key. Tracking identifiers
     * are considered after business references for admin lookups, and before
     * them for carrier callbacks that supply an expected carrier.
     */
    private static function findOrderRowByIdentifier(
        \PDO $pdo,
        string $identifier,
        bool $includeTracking = true,
        bool $forUpdate = false,
        bool $preferTracking = false
    ): ?array {
        $identifier = trim($identifier);
        if ($identifier === '') return null;

        $trackingFields = [];
        if ($includeTracking && self::ordersHasColumn($pdo, 'tracking_number')) {
            $trackingFields[] = 'tracking_number';
        }
        if ($includeTracking && self::ordersHasColumn($pdo, 'awb_number')) {
            $trackingFields[] = 'awb_number';
        }

        $numericId = null;
        if (ctype_digit($identifier)) {
            $normalizedDigits = ltrim($identifier, '0');
            $normalizedDigits = $normalizedDigits === '' ? '0' : $normalizedDigits;
            $maxId = (string)PHP_INT_MAX;
            if (strlen($normalizedDigits) < strlen($maxId)
                || (strlen($normalizedDigits) === strlen($maxId) && strcmp($normalizedDigits, $maxId) <= 0)) {
                $candidate = (int)$normalizedDigits;
                if ($candidate > 0) $numericId = $candidate;
            }
        }

        $fields = $preferTracking ? $trackingFields : [];
        $fields[] = 'order_number';
        if ($numericId !== null) $fields[] = 'id';
        if (!$preferTracking) $fields = array_merge($fields, $trackingFields);

        $lockClause = $forUpdate && $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        foreach (array_unique($fields) as $field) {
            $value = $field === 'id' ? $numericId : $identifier;
            $stmt = $pdo->prepare("SELECT * FROM orders WHERE {$field} = ? LIMIT 1{$lockClause}");
            $stmt->execute([$value]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (is_array($row)) return $row;
        }

        return null;
    }

    /** Only active catalog variants belong to a sellable full set. */
    private static function activeVariantFilter(\PDO $pdo): string
    {
        return self::tableHasColumn($pdo, 'product_variants', 'status')
            ? " AND LOWER(COALESCE(status, 'active')) = 'active'"
            : '';
    }

    /** Confirm checkout's prepriced full-set options are still the sellable set. */
    private static function fullSetVariantSetMatches(\PDO $pdo, int $productId, array $expectedVariants): bool
    {
        $stmt = $pdo->prepare('SELECT color_name, size_name FROM product_variants WHERE product_id = ?' . self::activeVariantFilter($pdo));
        $stmt->execute([$productId]);
        $currentPairs = array_map(static function (array $row): string {
            return strtolower(trim((string)($row['color_name'] ?? '')) . '|' . trim((string)($row['size_name'] ?? '')));
        }, $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []);
        $expectedPairs = array_map(static function ($row): string {
            if (!is_array($row)) return '';
            return strtolower(trim((string)($row['color_name'] ?? '')) . '|' . trim((string)($row['size_name'] ?? '')));
        }, $expectedVariants);
        sort($currentPairs, SORT_STRING);
        sort($expectedPairs, SORT_STRING);
        return $currentPairs === $expectedPairs;
    }

    /** Verify that a persisted order is an exact match for an idempotent retry. */
    private static function idempotencyPayloadMatches(
        \PDO $pdo,
        array $order,
        array $items,
        string $channel,
        string $customerPhone,
        string $shippingAddress,
        float $grandTotal,
        float $paymentFee = 0.0
    ): bool {
        $orderPhone = PhoneNumber::normalizeIndianMobile((string)($order['customer_phone'] ?? ''));
        $retryPhone = PhoneNumber::normalizeIndianMobile($customerPhone);

        if ($orderPhone === null || $retryPhone === null || !hash_equals($orderPhone, $retryPhone)
            || strtolower((string)($order['channel'] ?? '')) !== strtolower($channel)
            || abs(((float)($order['total_amount'] ?? 0) - max(0.0, (float)($order['payment_fee'] ?? 0))) - ($grandTotal - $paymentFee)) >= 0.01) {
            return false;
        }
        if (self::ordersHasColumn($pdo, 'shipping_address')
            && trim((string)($order['shipping_address'] ?? '')) !== trim($shippingAddress)) {
            return false;
        }

        try {
            $hasVariantId = self::tableHasColumn($pdo, 'order_items', 'variant_id');
            $hasSellingType = self::tableHasColumn($pdo, 'order_items', 'selling_type');
            $variantExpr = $hasVariantId ? 'variant_id' : '0 AS variant_id';
            $sellingExpr = $hasSellingType ? 'selling_type' : "'single_piece' AS selling_type";
            $stmt = $pdo->prepare("SELECT product_id, {$variantExpr}, {$sellingExpr}, quantity, unit_price FROM order_items WHERE order_id = ?");
            $stmt->execute([(int)($order['id'] ?? 0)]);
            $storedItems = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return false;
        }

        $normalize = static function (array $rows, bool $fromDatabase): array {
            $normalized = [];
            foreach ($rows as $row) {
                $normalized[] = [
                    (int)($row['product_id'] ?? $row['id'] ?? 0),
                    (int)($row['variant_id'] ?? 0),
                    strtolower((string)($row['selling_type'] ?? 'single_piece')),
                    max(1, (int)($row['quantity'] ?? $row['qty'] ?? 1)),
                    round((float)($fromDatabase ? ($row['unit_price'] ?? 0) : ($row['price'] ?? $row['unit_price'] ?? 0)), 2)
                ];
            }
            sort($normalized);
            return $normalized;
        };

        return $normalize($storedItems, true) === $normalize($items, false);
    }

    /**
     * Same probe for any table, so item writes can adapt to a database that
     * predates the order_items variant columns.
     */
    private static function tableHasColumn(\PDO $pdo, string $table, string $column): bool
    {
        static $cache = null;
        if (!$cache instanceof \WeakMap) {
            $cache = new \WeakMap();
        }
        $key = $table . '.' . $column;
        $connectionCache = $cache[$pdo] ?? [];
        if (array_key_exists($key, $connectionCache)) {
            return $connectionCache[$key];
        }
        $remember = static function (bool $found) use (&$cache, $pdo, $key): bool {
            $connectionCache = $cache[$pdo] ?? [];
            $connectionCache[$key] = $found;
            $cache[$pdo] = $connectionCache;
            return $found;
        };
        if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
            return $remember(false);
        }
        try {
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $stmt = $pdo->query("PRAGMA table_info(`{$table}`)");
                $cols = $stmt ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
                $found = false;
                foreach ($cols as $c) {
                    if (strcasecmp((string)($c['name'] ?? ''), $column) === 0) {
                        $found = true;
                        break;
                    }
                }
                return $remember($found);
            }

            // Standard ANSI / MariaDB / MySQL information_schema check
            $stmt = $pdo->prepare("SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1");
            $stmt->execute([$table, $column]);
            $found = (bool)$stmt->fetchColumn();
            if (!$found) {
                // Direct SHOW COLUMNS query inspection fallback
                $colRows = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                foreach ($colRows as $cr) {
                    if (strcasecmp((string)($cr['Field'] ?? ''), $column) === 0) {
                        $found = true;
                        break;
                    }
                }
            }
            return $remember($found);
        } catch (\Throwable $e) {
            return $remember(false);
        }
    }

    /**
     * Normalise a chosen variant. Returns null for an empty value or for one of
     * the placeholder labels the storefront used when nothing was selected, so a
     * blank column means "shopper did not choose" rather than "chose Standard".
     */
    private static function variantValue($raw, array $placeholders = []): ?string
    {
        $val = trim((string)$raw);
        if ($val === '' || in_array(strtolower($val), $placeholders, true)) {
            return null;
        }
        return mb_substr($val, 0, 60);
    }

    /**
     * Get single order by order number
     */
    public static function getByOrderNumber(string $orderNumber): ?array
    {
        return self::getOrderDetails($orderNumber);
    }

    /**
     * Get orders by customer ID or customer phone number
     */
    public static function getByCustomerOrPhone(int $customerId, string $phone, bool $includeLegacyUnowned = false): array
    {
        $db = Database::getConnection();
        if ($db !== null && !Database::isMockMode()) {
            try {
                $phoneKey = PhoneNumber::normalizeIndianMobile($phone);
                $phoneParam = $phoneKey !== null ? ('%' . $phoneKey) : '---NO-PHONE---';
                $legacyPhoneClause = $includeLegacyUnowned
                    ? " OR ((o.customer_id IS NULL OR o.customer_id = 0)
                           AND (REPLACE(REPLACE(REPLACE(REPLACE(o.customer_phone, ' ', ''), '-', ''), '+91', ''), '+', '') LIKE ?
                                OR o.customer_phone LIKE ?))"
                    : '';
                $params = [$customerId, $customerId];
                if ($includeLegacyUnowned) {
                    $params[] = $phoneParam;
                    $params[] = $phoneParam;
                }

                $stmt = $db->prepare("
                    SELECT o.*,
                           COALESCE(o.fulfillment_status, o.order_status, 'processing') as status,
                           o.courier_name as courier,
                           COALESCE(o.tracking_number, '') as awb,
                           CASE 
                               WHEN o.customer_name IS NOT NULL AND o.customer_name != '' THEN o.customer_name 
                               WHEN c.name IS NOT NULL AND c.name != '' THEN c.name 
                           ELSE 'Not recorded'
                           END as display_customer_name,
                           CASE 
                               WHEN o.customer_phone IS NOT NULL AND o.customer_phone != '' THEN o.customer_phone 
                               WHEN c.phone IS NOT NULL AND c.phone != '' THEN c.phone 
                               ELSE '' 
                           END as display_customer_phone,
                           (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as items_count
                    FROM orders o
                    LEFT JOIN customers c ON o.customer_id = c.id
                    WHERE (? > 0 AND o.customer_id = ?)
                       {$legacyPhoneClause}
                    ORDER BY o.id DESC LIMIT 100
                ");
                $stmt->execute($params);
                $orders = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                if ($includeLegacyUnowned) {
                    $orders = array_values(array_filter($orders, static function (array $candidate) use ($phoneKey): bool {
                        if ((int)($candidate['customer_id'] ?? 0) > 0) return true;
                        if ($phoneKey === null) return false;
                        $candidatePhoneKey = PhoneNumber::normalizeIndianMobile((string)($candidate['customer_phone'] ?? ''));
                        return $candidatePhoneKey !== null && hash_equals($phoneKey, $candidatePhoneKey);
                    }));
                }

                // Fetch line items for each order
                foreach ($orders as &$ord) {
                    $orderId = (int)$ord['id'];
                    $iStmt = $db->prepare("SELECT oi.*, p.primary_image FROM order_items oi LEFT JOIN products p ON oi.product_id = p.id WHERE oi.order_id = ? ORDER BY oi.id ASC");
                    $iStmt->execute([$orderId]);
                    $items = $iStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];

                    foreach ($items as &$it) {
                        $it['img'] = !empty($it['primary_image']) ? $it['primary_image'] : '/assets/images/placeholder-product.svg';
                    }
                    unset($it);

                    $ord['items'] = $items;
                    $savedTracking = (string)($ord['tracking_number'] ?? ($ord['awb_number'] ?? ''));
                    if (strpos($savedTracking, 'TRK-') === 0 || (!$savedTracking && in_array(strtolower((string)($ord['courier'] ?? '')), ['delhivery express', 'delhivery logistics'], true))) {
                        $ord['tracking_number'] = '';
                        $ord['awb_number'] = '';
                        $ord['courier'] = '';
                    }
                    $firstItem = $items[0] ?? [];
                    $itemCount = count($items);
                    $quantityTotal = array_sum(array_map(static fn(array $item): int => (int)($item['quantity'] ?? 0), $items));
                    $ord['productName'] = !empty($firstItem['product_title'])
                        ? ($firstItem['product_title'] . ($itemCount > 1 ? " (+".($itemCount-1)." more)" : ""))
                        : ('Order #' . ($ord['order_number'] ?? $orderId));
                    $ord['sku'] = (string)($firstItem['sku'] ?? ('SKU-' . $orderId));
                    $ord['image'] = (string)($firstItem['img'] ?? '/assets/images/placeholder-product.svg');
                    $ord['color'] = (string)($firstItem['variant_color'] ?? 'Standard');
                    $ord['qty'] = $quantityTotal;
                    $ord['total'] = (float)($ord['total_amount'] ?? 0);
                    $ord['payment'] = (string)($ord['payment_method'] ?? 'Not recorded');
                    $ord['date'] = date('d M Y, h:i A', strtotime($ord['created_at'] ?? 'now'));

                    // Return cases are optional on older database installs. Load
                    // the customer's latest saved case without making order history
                    // depend on the returns migration being present.
                    $ord['return_request'] = null;
                    try {
                        $returnStmt = $db->prepare('SELECT return_number, return_type, status, courier_partner, awb_number, customer_message, created_at FROM order_returns WHERE order_id = ? ORDER BY id DESC LIMIT 1');
                        $returnStmt->execute([$orderId]);
                        $returnRecord = $returnStmt->fetch(\PDO::FETCH_ASSOC);
                        if ($returnRecord) $ord['return_request'] = $returnRecord;
                    } catch (\Throwable $returnLookupError) {
                        // Keep older installs usable before the customer-message migration.
                        try {
                            $legacyReturnStmt = $db->prepare('SELECT return_number, return_type, status, courier_partner, awb_number, created_at FROM order_returns WHERE order_id = ? ORDER BY id DESC LIMIT 1');
                            $legacyReturnStmt->execute([$orderId]);
                            $legacyReturnRecord = $legacyReturnStmt->fetch(\PDO::FETCH_ASSOC);
                            if ($legacyReturnRecord) {
                                $legacyReturnRecord['customer_message'] = null;
                                $ord['return_request'] = $legacyReturnRecord;
                            }
                        } catch (\Throwable $legacyReturnLookupError) {
                            // The RMA table is not installed on all legacy sites yet.
                        }
                    }
                }
                unset($ord);

                return $orders;
            } catch (\Exception $e) {
                error_log("OrderManager::getByCustomerOrPhone error: " . $e->getMessage());
                return [];
            }
        }
        return [];
    }

    /**
     * Get orders by customer phone number
     */
    public static function getByPhone(string $phone): array
    {
        return self::getByCustomerOrPhone(0, $phone, true);
    }

    /**
     * Generate official WhatsApp dispatch message
     */
    public static function generateWhatsAppNotice(
        string $orderNumber,
        float $grandTotal,
        string $customerName,
        float $gstRate = 5.0
    ): string
    {
        if (!is_finite($gstRate) || $gstRate < 0 || $gstRate > 100) {
            $gstRate = 5.0;
        }
        $gstLabel = rtrim(rtrim(number_format($gstRate, 2, '.', ''), '0'), '.');
        $formattedTotal = '₹' . number_format($grandTotal, 2);
        return "Namaste {$customerName} ji! 🙏\n" .
               "Your DT Brand's & Jai Hanuman Tex order *{$orderNumber}* has been confirmed.\n" .
               "Order Total: *{$formattedTotal}* (GST {$gstLabel}% included).\n" .
               "Tracking link will be shared once dispatched.\n" .
               "Thank you for choosing luxury authentic handlooms! 🌸";
    }

    /**
     * Get all orders dynamically from database
     */
    public static function getAll(): array
    {
        self::$lastGetAllReadAvailable = false;
        $db = Database::getConnection();
        if ($db !== null && !Database::isMockMode()) {
            try {
                $getAllStmt = $db->prepare("
                    SELECT o.*, 
                           CASE 
                               WHEN o.customer_name IS NOT NULL AND o.customer_name != '' THEN o.customer_name 
                               WHEN c.name IS NOT NULL AND c.name != '' THEN c.name 
                               ELSE 'Not recorded'
                           END as display_name,
                           CASE 
                               WHEN o.customer_phone IS NOT NULL AND o.customer_phone != '' THEN o.customer_phone 
                               WHEN c.phone IS NOT NULL AND c.phone != '' THEN c.phone 
                               ELSE 'Not recorded'
                           END as display_phone,
                           COALESCE(NULLIF(c.type, ''), NULLIF(o.channel, ''), 'Not recorded') as display_type,
                           (SELECT COUNT(*) FROM order_items WHERE order_id = o.id) as real_items_count,
                           (SELECT product_title FROM order_items WHERE order_id = o.id ORDER BY id ASC LIMIT 1) as first_item_name,
                           (SELECT sku FROM order_items WHERE order_id = o.id ORDER BY id ASC LIMIT 1) as first_item_sku
                    FROM orders o
                    LEFT JOIN customers c ON o.customer_id = c.id
                    ORDER BY o.id DESC
                ");
                $getAllStmt->execute();
                $rows = $getAllStmt->fetchAll(\PDO::FETCH_ASSOC);
                self::$lastGetAllReadAvailable = true;
                if (!empty($rows)) {
                    $result = [];
                    foreach ($rows as $r) {
                        $storedStatus = strtolower(trim((string)($r['fulfillment_status'] ?? $r['order_status'] ?? $r['status'] ?? 'pending')));
                        // Older supported schemas store fulfillment in order_status
                        // and use "new" for the initial state.
                        $displayStatus = $storedStatus === 'new' ? 'pending' : ($storedStatus !== '' ? $storedStatus : 'pending');
                        $itemCount = (int)($r['real_items_count'] ?? 0);
                        $summary = $r['first_item_name'] ? ($r['first_item_name'] . ($itemCount > 1 ? " (+".($itemCount-1)." more)" : "")) : 'Items not recorded';
                        $trackingValue = trim((string)($r['tracking_number'] ?? ''));
                        if ($trackingValue === '') $trackingValue = trim((string)($r['awb_number'] ?? ''));
                        $courierValue = trim((string)($r['courier_name'] ?? ''));
                        if ($courierValue === '') $courierValue = trim((string)($r['courier_partner'] ?? ''));

                        $result[] = [
                            'id' => $r['order_number'] ?? ('DTB-' . str_pad($r['id'], 6, '0', STR_PAD_LEFT)),
                            'db_id' => (int)$r['id'],
                            'customer_id' => (int)($r['customer_id'] ?? 0),
                            'customer' => $r['display_name'],
                            'customer_type' => ucfirst($r['display_type']),
                            'phone' => $r['display_phone'],
                            'date' => !empty($r['created_at']) ? date('d M Y, h:i A', strtotime($r['created_at'])) : 'Not recorded',
                            'date_iso' => !empty($r['created_at']) && strtotime((string)$r['created_at']) !== false ? date('Y-m-d', strtotime((string)$r['created_at'])) : '',
                            'items_count' => $itemCount . ($itemCount > 1 ? ' items' : ' item'),
                            'items_summary' => $summary,
                            'sku' => (string)($r['first_item_sku'] ?? ''),
                            'amount' => isset($r['total_amount']) && is_numeric($r['total_amount']) ? (float)$r['total_amount'] : null,
                            'payment' => !empty($r['payment_method']) ? $r['payment_method'] : 'Not recorded',
                            'payment_ref' => !empty($r['gateway_payment_id']) ? (string)$r['gateway_payment_id'] : 'Not recorded',
                            'payment_gateway' => !empty($r['payment_gateway']) ? (string)$r['payment_gateway'] : 'Not recorded',
                            'payment_status' => !empty($r['payment_status']) ? $r['payment_status'] : 'unknown',
                            'shipping' => $courierValue !== '' ? $courierValue : 'Not assigned',
                            'tracking' => $trackingValue !== '' ? $trackingValue : '—',
                            'status' => $displayStatus,
                            'source' => !empty($r['channel']) ? ucfirst($r['channel']) : 'Not recorded',
                            'updated' => !empty($r['updated_at']) ? date('d M Y, h:i A', strtotime($r['updated_at'])) : 'Not recorded'
                        ];
                    }
                    return $result;
                }
            } catch (\Throwable $e) {
                self::$lastGetAllReadAvailable = false;
                error_log("OrderManager::getAll error: " . $e->getMessage());
            }
        }

        return [];
    }

    /**
     * Get Orders by Customer ID
     */
    public static function getByCustomerId(int $customerId): array
    {
        $db = Database::getConnection();
        if ($db !== null && !Database::isMockMode()) {
            try {
                return Database::query("
                    SELECT * FROM orders 
                    WHERE customer_id = ? 
                    ORDER BY id DESC
                ", [$customerId]);
            } catch (\Exception $e) {
                return [];
            }
        }
        return [];
    }

    /**
     * Update Order Fulfillment Status by ID or Order Number with Audit Trail Logging
     */
    public static function cancelStalePendingOrders(int $olderThanHours = 24, int $limit = 100): array
    {
        $olderThanHours = max(1, min(720, $olderThanHours));
        $limit = max(1, min(500, $limit));
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return ['success' => false, 'cancelled' => 0, 'skipped' => 0, 'review_held' => 0, 'error' => 'Persistent order storage is unavailable.'];
        }
        if (!self::ordersHasColumn($db, 'payment_status') || !self::ordersHasColumn($db, 'created_at')) {
            return ['success' => false, 'cancelled' => 0, 'skipped' => 0, 'review_held' => 0, 'error' => 'Order status or creation timestamp columns are unavailable.'];
        }
        foreach (['order_number', 'gateway', 'status', 'utr_reference'] as $paymentColumn) {
            if (!self::tableHasColumn($db, 'payment_transactions', $paymentColumn)) {
                return ['success' => false, 'cancelled' => 0, 'skipped' => 0, 'review_held' => 0, 'error' => 'Payment review storage is unavailable; stale orders were not cancelled.'];
            }
        }

        try {
            $cutoff = date('Y-m-d H:i:s', time() - ($olderThanHours * 3600));
            $stateColumn = '';
            foreach (['fulfillment_status', 'order_status', 'status'] as $candidateColumn) {
                if (self::ordersHasColumn($db, $candidateColumn)) {
                    $stateColumn = $candidateColumn;
                    break;
                }
            }
            $notCancelled = $stateColumn !== ''
                ? " AND LOWER(COALESCE(`{$stateColumn}`, '')) <> 'cancelled'"
                : '';
            $hasSubmittedUtr = "EXISTS (
                SELECT 1 FROM payment_transactions AS review_payment
                WHERE review_payment.order_number = orders.order_number
                  AND LOWER(COALESCE(review_payment.gateway, '')) = 'direct_upi'
                  AND LOWER(COALESCE(review_payment.status, '')) IN ('pending', 'authorized')
                  AND review_payment.utr_reference IS NOT NULL
                  AND TRIM(review_payment.utr_reference) <> ''
            )";
            $staleOrderFilter = "WHERE LOWER(COALESCE(payment_status, 'pending')) IN ('pending', 'unpaid')
                   AND LOWER(COALESCE(payment_method, '')) NOT IN ('cod', 'cash_on_delivery')
                   AND created_at <= ?
                   {$notCancelled}";
            $reviewCountStmt = $db->prepare("SELECT COUNT(*) FROM orders {$staleOrderFilter} AND {$hasSubmittedUtr}");
            $reviewCountStmt->execute([$cutoff]);
            $reviewHeld = (int)$reviewCountStmt->fetchColumn();
            $stmt = $db->prepare(
                "SELECT order_number FROM orders
                 {$staleOrderFilter}
                   AND NOT {$hasSubmittedUtr}
                 ORDER BY created_at ASC
                 LIMIT {$limit}"
            );
            $stmt->execute([$cutoff]);
            $orderNumbers = $stmt->fetchAll(\PDO::FETCH_COLUMN) ?: [];
        } catch (\Throwable $e) {
            error_log('Stale pending order query failed: ' . $e->getMessage());
            return ['success' => false, 'cancelled' => 0, 'skipped' => 0, 'review_held' => 0, 'error' => 'Pending orders or submitted UTR reviews could not be scanned; no stale order was cancelled.'];
        }

        $cancelled = 0;
        $skipped = 0;
        foreach ($orderNumbers as $orderNumber) {
            if (self::updateStatus(
                (string)$orderNumber,
                'cancelled',
                null,
                null,
                'System/TimeoutCleanup',
                "Automatically cancelled unpaid order older than {$olderThanHours} hours."
            )) {
                $cancelled++;
            } else {
                // This includes orders that raced with payment capture or were
                // changed by an administrator; their state must be reconciled.
                $skipped++;
            }
        }
        return ['success' => true, 'cancelled' => $cancelled, 'skipped' => $skipped, 'review_held' => $reviewHeld, 'scanned' => count($orderNumbers)];
    }

    public static function updateStatus($orderIdentifier, string $status, ?string $trackingNumber = null, ?string $courier = null, string $updatedBy = 'Admin', string $reason = '', ?string $expectedCarrier = null): bool
    {
        $status = strtolower(trim($status));
        $reason = trim($reason);
        $trackingNumber = $trackingNumber !== null ? trim($trackingNumber) : null;
        $courier = $courier !== null ? trim($courier) : null;
        if ($trackingNumber !== null && in_array(strtolower($trackingNumber), ['', '—', '-', 'not assigned', 'not recorded', 'not available', 'n/a'], true)) {
            $trackingNumber = null;
        }
        if ($courier !== null && in_array(strtolower($courier), ['', '—', '-', 'not assigned', 'not recorded', 'not available', 'n/a', 'standard logistics'], true)) {
            $courier = null;
        }
        if (strlen($reason) > 500) return false;
        $allowedStatuses = [
            'pending', 'confirmed', 'unfulfilled', 'processing', 'packed',
            'dispatched', 'shipped', 'out_for_delivery', 'delivered',
            'return_initiated', 'cancelled', 'returned'
        ];
        if (!in_array($status, $allowedStatuses, true)) {
            return false;
        }

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return false;
        }
        if ($db !== null && !Database::isMockMode()) {
            $ownsTransaction = false;
            try {
                if (!$db->inTransaction()) {
                    $db->beginTransaction();
                    $ownsTransaction = true;
                }
                // 1. Resolve the exact business reference before any numeric
                // database-ID fallback. Carrier callbacks prefer their AWB.
                $currentOrder = self::findOrderRowByIdentifier(
                    $db,
                    (string)$orderIdentifier,
                    true,
                    true,
                    $expectedCarrier !== null
                );

                if (!$currentOrder) {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }

                if ($expectedCarrier !== null) {
                    $expectedCarrierKey = self::carrierIdentity($expectedCarrier);
                    $savedCarrierNames = [];
                    foreach (['courier_name', 'courier_partner'] as $carrierColumn) {
                        $savedName = trim((string)($currentOrder[$carrierColumn] ?? ''));
                        if ($savedName !== '') $savedCarrierNames[] = self::carrierIdentity($savedName);
                    }
                    if ($expectedCarrierKey === '' || $savedCarrierNames === []
                        || in_array('', $savedCarrierNames, true)
                        || array_filter($savedCarrierNames, static fn(string $saved): bool => !hash_equals($expectedCarrierKey, $saved)) !== []) {
                        if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                        return false;
                    }
                }

                $savedFulfillmentStatus = strtolower(trim((string)($currentOrder['fulfillment_status'] ?? '')));
                $savedOrderStatus = strtolower(trim((string)($currentOrder['order_status'] ?? ($currentOrder['status'] ?? ''))));
                $hasSavedCancellation = $savedFulfillmentStatus === 'cancelled' || $savedOrderStatus === 'cancelled';
                $prevStatus = $savedFulfillmentStatus;
                if ($prevStatus === '') {
                    $prevStatus = $savedOrderStatus !== '' ? $savedOrderStatus : 'pending';
                }
                if ($prevStatus === 'new') $prevStatus = 'pending';
                $orderDbId = (int)($currentOrder['id'] ?? 0);
                $orderNumber = (string)($currentOrder['order_number'] ?? $orderIdentifier);

                // Either saved status column can be stale on legacy rows. A
                // cancellation in either source is terminal, including when a
                // callback repeats the status that remains in the other field.
                if ($hasSavedCancellation && $status !== 'cancelled') {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }

                // Retries of an identical status request are successful but do
                // not create duplicate history rows or repeat side effects.
                if ($status === $prevStatus) {
                    $existingTracking = trim((string)($currentOrder['tracking_number'] ?? ($currentOrder['awb_number'] ?? '')));
                    $existingCourier = trim((string)($currentOrder['courier_name'] ?? ($currentOrder['courier_partner'] ?? '')));
                    $incomingTracking = trim((string)$trackingNumber);
                    $incomingCourier = trim((string)$courier);
                    $trackingUnchanged = $incomingTracking === '' || hash_equals($existingTracking, $incomingTracking);
                    $courierUnchanged = $incomingCourier === '' || hash_equals($existingCourier, $incomingCourier);
                    if ($trackingUnchanged && $courierUnchanged) {
                        if ($ownsTransaction && $db->inTransaction()) $db->commit();
                        return true;
                    }
                }

                if (in_array($status, ['shipped', 'dispatched', 'out_for_delivery'], true)) {
                    $effectiveTracking = trim((string)$trackingNumber);
                    if (in_array(strtolower($effectiveTracking), ['', '—', '-', 'not assigned', 'not recorded', 'not available', 'n/a'], true)) {
                        $effectiveTracking = trim((string)($currentOrder['tracking_number'] ?? $currentOrder['awb_number'] ?? ''));
                    }
                    $effectiveCourier = trim((string)$courier);
                    if ($effectiveCourier === '') $effectiveCourier = trim((string)($currentOrder['courier_name'] ?? ''));
                    if ($effectiveCourier === '') $effectiveCourier = trim((string)($currentOrder['courier_partner'] ?? ''));
                    if (in_array(strtolower($effectiveTracking), ['', '—', '-', 'not assigned', 'not recorded', 'not available', 'n/a'], true)
                        || in_array(strtolower($effectiveCourier), ['', '—', '-', 'not assigned', 'not recorded', 'not available', 'n/a', 'standard logistics'], true)) {
                        if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                        return false;
                    }
                }

                $progressionRank = [
                    'pending' => 0, 'unfulfilled' => 0, 'confirmed' => 1, 'processing' => 2,
                    'packed' => 3, 'dispatched' => 4, 'shipped' => 4, 'out_for_delivery' => 5,
                    'delivered' => 6, 'return_initiated' => 7, 'returned' => 8
                ];
                $previousState = strtolower(trim((string)$prevStatus));
                if ($status === 'return_initiated' && $previousState !== 'delivered') {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }
                // A carrier-confirmed return-to-sender is not a customer return.
                // The carrier identity was verified above; permit its final
                // callback from an active shipping state without weakening the
                // customer return_initiated -> returned transition.
                $carrierReturnToSender = $status === 'returned'
                    && $expectedCarrier !== null
                    && in_array($previousState, ['dispatched', 'shipped', 'out_for_delivery'], true);
                if ($status === 'returned' && $previousState !== 'return_initiated' && !$carrierReturnToSender) {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }
                if ($status === 'cancelled' && in_array($previousState, ['dispatched', 'shipped', 'out_for_delivery', 'delivered', 'return_initiated', 'returned'], true)) {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }
                if (isset($progressionRank[$previousState], $progressionRank[$status])
                    && $progressionRank[$status] < $progressionRank[$previousState]
                    && !($previousState === 'return_initiated' && $status === 'delivered')) {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }

                // Paid orders are not restocked by a fulfillment cancellation;
                // refunds/returns need their own verified inventory workflow.
                if (strtolower($status) === 'cancelled' && strtolower((string)$prevStatus) !== 'cancelled'
                    && strtolower((string)($currentOrder['payment_status'] ?? 'pending')) !== 'paid') {
                    self::releaseReservedOrderStock($db, $currentOrder);
                }

                // Trade-credit orders create a customer receivable at checkout.
                // Reverse it with cancellation or a completed return so a failed
                // balance write cannot leave a closed order consuming credit.
                $creditReceivableReversed = 0.0;
                if (in_array($status, ['cancelled', 'returned'], true)
                    && strtolower((string)$prevStatus) !== $status
                    && strtolower((string)($currentOrder['payment_status'] ?? '')) === 'credit') {
                    $creditReceivableReversed = self::reverseTradeCreditReceivable($db, $currentOrder);
                }

                $paidCancellation = $status === 'cancelled'
                    && strtolower((string)$prevStatus) !== 'cancelled'
                    && strtolower((string)($currentOrder['payment_status'] ?? 'pending')) === 'paid';
                if ($paidCancellation) {
                    if (!self::ordersHasColumn($db, 'notes')) {
                        throw new \RuntimeException('Paid order cancellation requires an audit note field; cancellation was not applied.');
                    }
                    if (strpos((string)($currentOrder['notes'] ?? ''), '[paid_order_cancel_refund_required]') === false) {
                        $noteAppend = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite'
                            ? "COALESCE(`notes`, '') || ' [paid_order_cancel_refund_required]'"
                            : "CONCAT(COALESCE(`notes`, ''), ' [paid_order_cancel_refund_required]')";
                        $db->prepare("UPDATE orders SET notes = {$noteAppend} WHERE id = ?")
                            ->execute([$orderDbId]);
                    }
                }

                // Build dynamic update SET based on available columns
                $setCols = [];
                $params = [];

                if (self::ordersHasColumn($db, 'fulfillment_status')) {
                    $setCols[] = "fulfillment_status = ?";
                    $params[] = $status;
                }
                if (self::ordersHasColumn($db, 'order_status')) {
                    $setCols[] = "order_status = ?";
                    $params[] = $status;
                }
                if (self::ordersHasColumn($db, 'status')) {
                    $setCols[] = "status = ?";
                    $params[] = $status;
                }
                if (self::ordersHasColumn($db, 'tracking_number')) {
                    $setCols[] = "tracking_number = COALESCE(?, tracking_number)";
                    $params[] = $trackingNumber;
                }
                if (self::ordersHasColumn($db, 'awb_number')) {
                    $setCols[] = "awb_number = COALESCE(?, awb_number)";
                    $params[] = $trackingNumber;
                }
                if (self::ordersHasColumn($db, 'courier_name')) {
                    $setCols[] = "courier_name = COALESCE(?, courier_name)";
                    $params[] = $courier;
                }
                if (self::ordersHasColumn($db, 'courier_partner')) {
                    $setCols[] = "courier_partner = COALESCE(?, courier_partner)";
                    $params[] = $courier;
                }
                if (self::ordersHasColumn($db, 'updated_at')) {
                    $setCols[] = "updated_at = NOW()";
                }

                if (empty($setCols)) {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }

                $setSql = implode(', ', $setCols);
                $params[] = $orderDbId;

                // The locked primary key is the authoritative row selector.
                // An OR against order_number could mutate a second row when a
                // numeric order reference happens to equal another row's ID.
                $stmt = $db->prepare("UPDATE orders SET {$setSql} WHERE id = ?");
                $res = $stmt->execute($params);

                // 2. Log in order_status_history if table exists
                if ($res && $orderDbId > 0) {
                    $hasHistory = false;
                    try {
                        $hasHistory = self::tableHasColumn($db, 'order_status_history', 'order_id');
                        if ($hasHistory) {
                            $hasPrev = self::tableHasColumn($db, 'order_status_history', 'previous_status');
                            $hasNew = self::tableHasColumn($db, 'order_status_history', 'new_status');
                            $hasFrom = self::tableHasColumn($db, 'order_status_history', 'from_status');
                            $hasTo = self::tableHasColumn($db, 'order_status_history', 'to_status');
                            $hasComment = self::tableHasColumn($db, 'order_status_history', 'comment');
                            $hasNotes = self::tableHasColumn($db, 'order_status_history', 'notes');
                            $hasUpdatedBy = self::tableHasColumn($db, 'order_status_history', 'updated_by');
                            $hasCreatedBy = self::tableHasColumn($db, 'order_status_history', 'created_by');

                            $comment = "Order status updated to " . ucfirst(str_replace('_', ' ', $status)) . ($trackingNumber ? " (AWB: {$trackingNumber})" : "");
                            if ($creditReceivableReversed > 0) {
                                $comment .= ' | Trade-credit receivable reversed: ₹' . number_format($creditReceivableReversed, 2, '.', ',');
                            }
                            if ($reason !== '') $comment .= ' | Reason: ' . $reason;

                            $hCols = ['order_id'];
                            $hVals = ['?'];
                            $hParams = [$orderDbId];

                            if ($hasPrev && $hasNew) {
                                $hCols[] = 'previous_status'; $hVals[] = '?'; $hParams[] = $prevStatus;
                                $hCols[] = 'new_status'; $hVals[] = '?'; $hParams[] = $status;
                            } elseif ($hasFrom && $hasTo) {
                                $hCols[] = 'from_status'; $hVals[] = '?'; $hParams[] = $prevStatus;
                                $hCols[] = 'to_status'; $hVals[] = '?'; $hParams[] = $status;
                            }

                            if ($hasComment) {
                                $hCols[] = 'comment'; $hVals[] = '?'; $hParams[] = $comment;
                            } elseif ($hasNotes) {
                                $hCols[] = 'notes'; $hVals[] = '?'; $hParams[] = $comment;
                            }

                            if ($hasUpdatedBy) {
                                $hCols[] = 'updated_by'; $hVals[] = '?'; $hParams[] = $updatedBy;
                            } elseif ($hasCreatedBy) {
                                $hCols[] = 'created_by'; $hVals[] = '?'; $hParams[] = $updatedBy;
                            }

                            $hCols[] = 'created_at';
                            $hVals[] = 'NOW()';

                            $hSql = "INSERT INTO order_status_history (" . implode(', ', $hCols) . ") VALUES (" . implode(', ', $hVals) . ")";
                            $hStmt = $db->prepare($hSql);
                            $hStmt->execute($hParams);
                        }
                    } catch (\Throwable $ex) {
                        if ($hasHistory) {
                            // A configured audit history must commit with the
                            // status change; otherwise leave both unchanged.
                            throw $ex;
                        }
                        error_log("order_status_history unavailable on legacy schema: " . $ex->getMessage());
                    }
                }

                if (!$res) {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }
                if ($ownsTransaction && $db->inTransaction()) $db->commit();

                return $res;
            } catch (\Throwable $e) {
                if ($ownsTransaction && $db->inTransaction()) {
                    try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
                }
                error_log("OrderManager::updateStatus error: " . $e->getMessage());
                return false;
            }
        }
        return false;
    }

    /** Normalize known carrier display-name variants to stable provider identities. */
    private static function carrierIdentity(string $carrier): string
    {
        $compact = strtolower((string)preg_replace('/[^a-z0-9]/i', '', trim($carrier)));
        if (str_contains($compact, 'delhivery')) return 'delhivery';
        if (str_contains($compact, 'bluedart')) return 'bluedart';
        if (str_contains($compact, 'tci')) return 'tci';
        return $compact;
    }

    /** Restore inventory exactly once when an unpaid reserved order is cancelled. */
    private static function releaseReservedOrderStock(\PDO $db, array $order): void
    {
        $notes = (string)($order['notes'] ?? '');
        $hasStockFlag = self::ordersHasColumn($db, 'stock_decremented');
        $reserved = ($hasStockFlag && !empty($order['stock_decremented']))
            || strpos($notes, '[stock_reserved]') !== false;

        // A gateway may have recorded capture before it acquires the order lock.
        // Keep the reservation intact until that capture is reconciled to the order.
        if (!empty($order['order_number'])) {
            try {
                $captured = $db->prepare("SELECT COUNT(*) FROM payment_transactions WHERE order_number = ? AND LOWER(status) IN ('captured', 'paid')");
                $captured->execute([(string)$order['order_number']]);
                if ((int)$captured->fetchColumn() > 0) {
                    throw new \RuntimeException('A captured payment is awaiting reconciliation; cancellation was not applied.');
                }
                // The expiry query is only a best-effort prefilter. Recheck
                // under the order transaction so a UTR submitted between the
                // scan and this cancellation cannot lose its review window.
                if (self::tableHasColumn($db, 'payment_transactions', 'gateway')
                    && self::tableHasColumn($db, 'payment_transactions', 'utr_reference')) {
                    $submittedUtr = $db->prepare("SELECT COUNT(*) FROM payment_transactions WHERE order_number = ? AND LOWER(COALESCE(gateway, '')) = 'direct_upi' AND LOWER(status) IN ('pending', 'authorized') AND utr_reference IS NOT NULL AND TRIM(utr_reference) <> ''");
                    $submittedUtr->execute([(string)$order['order_number']]);
                    if ((int)$submittedUtr->fetchColumn() > 0) {
                        throw new \RuntimeException('Submitted UPI evidence needs admin review; cancellation was not applied.');
                    }
                }
            } catch (\RuntimeException $e) {
                throw $e;
            } catch (\Throwable $e) {
                error_log('Captured payment cancellation guard unavailable: ' . $e->getMessage());
                throw new \RuntimeException('Payment ledger could not be checked; cancellation was not applied.', 0, $e);
            }
        }
        if (!$reserved || strpos($notes, '[stock_released]') !== false) return;

        $items = $db->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
        $items->execute([(int)($order['id'] ?? 0)]);
        $rows = $items->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        if (!$rows) {
            throw new \RuntimeException('Cannot release inventory for a cancelled order with no line items.');
        }

        $stockColumn = self::tableHasColumn($db, 'products', 'stock_qty') ? 'stock_qty' : 'stock';
        if (!self::tableHasColumn($db, 'products', $stockColumn)) {
            throw new \RuntimeException('Product inventory column is unavailable; order cancellation was not applied.');
        }
        $restoreProduct = $db->prepare("UPDATE products SET `{$stockColumn}` = `{$stockColumn}` + ? WHERE id = ?");
        $hasVariantId = self::tableHasColumn($db, 'order_items', 'variant_id');
        $hasSellingType = self::tableHasColumn($db, 'order_items', 'selling_type');
        $hasVariantColor = self::tableHasColumn($db, 'order_items', 'variant_color');
        $hasVariantSize = self::tableHasColumn($db, 'order_items', 'variant_size');

        foreach ($rows as $item) {
            $productId = (int)($item['product_id'] ?? 0);
            $quantity = (int)($item['quantity'] ?? 0);
            if ($productId <= 0 || $quantity <= 0) {
                throw new \RuntimeException('Cancelled order contains an invalid inventory line item.');
            }

            $variantId = $hasVariantId ? (int)($item['variant_id'] ?? 0) : 0;
            $sellingType = $hasSellingType ? strtolower((string)($item['selling_type'] ?? 'single_piece')) : 'single_piece';
            $variantCount = 0;
            $activeVariantFilter = '';
            if ($sellingType === 'full_set') {
                $activeVariantFilter = self::activeVariantFilter($db);
                $countStmt = $db->prepare('SELECT COUNT(*) FROM product_variants WHERE product_id = ?' . $activeVariantFilter);
                $countStmt->execute([$productId]);
                $variantCount = (int)$countStmt->fetchColumn();
                if ($variantCount <= 0) $variantCount = 1;
            }
            $productRestoreQty = $sellingType === 'full_set' ? $quantity * $variantCount : $quantity;
            $restoreProduct->execute([$productRestoreQty, $productId]);
            if ($restoreProduct->rowCount() !== 1) {
                throw new \RuntimeException("Could not restore stock for product #{$productId}.");
            }

            if ($sellingType === 'full_set') {
                if ($variantCount > 0) {
                    $restoreVariants = $db->prepare('UPDATE product_variants SET stock_qty = stock_qty + ? WHERE product_id = ?' . $activeVariantFilter);
                    $restoreVariants->execute([$quantity, $productId]);
                    if ($restoreVariants->rowCount() !== $variantCount) {
                        throw new \RuntimeException("Could not restore all variant stock for full-set product #{$productId}.");
                    }
                }
            } elseif ($variantId > 0) {
                $restoreVariant = $db->prepare('UPDATE product_variants SET stock_qty = stock_qty + ? WHERE id = ? AND product_id = ?');
                $restoreVariant->execute([$quantity, $variantId, $productId]);
                if ($restoreVariant->rowCount() !== 1) {
                    throw new \RuntimeException("Could not restore stock for variant #{$variantId}.");
                }
            } elseif ($hasVariantColor && $hasVariantSize
                && trim((string)($item['variant_color'] ?? '')) !== ''
                && trim((string)($item['variant_size'] ?? '')) !== '') {
                $restoreVariant = $db->prepare('UPDATE product_variants SET stock_qty = stock_qty + ? WHERE product_id = ? AND LOWER(color_name) = LOWER(?) AND LOWER(size_name) = LOWER(?)');
                $restoreVariant->execute([$quantity, $productId, $item['variant_color'], $item['variant_size']]);
                if ($restoreVariant->rowCount() !== 1) {
                    throw new \RuntimeException("Could not restore selected variant stock for product #{$productId}.");
                }
            }

            try {
                $newQtyStmt = $db->prepare("SELECT `{$stockColumn}` FROM products WHERE id = ?");
                $newQtyStmt->execute([$productId]);
                $newQty = (int)$newQtyStmt->fetchColumn();
                $nowSql = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? "datetime('now')" : 'NOW()';
                $db->prepare("INSERT INTO inventory_ledger (product_id, variant_id, sku, movement_type, previous_qty, adjustment_qty, new_qty, reason, reference_id, operator, created_at) SELECT id, ?, sku, 'order_cancellation', ?, ?, ?, ?, ?, 'System/OrderManager', {$nowSql} FROM products WHERE id = ? LIMIT 1")
                    ->execute([$variantId > 0 ? $variantId : null, $newQty - $productRestoreQty, $productRestoreQty, $newQty, 'Cancelled unpaid order stock release', (string)($order['order_number'] ?? ''), $productId]);
            } catch (\Throwable $ledgerError) {
                error_log('Cancelled order stock release ledger warning: ' . $ledgerError->getMessage());
                throw new \RuntimeException('Inventory audit could not be recorded; cancellation was not applied.', 0, $ledgerError);
            }
        }

        if ($hasStockFlag) {
            $db->prepare("UPDATE orders SET stock_decremented = 0 WHERE id = ?")->execute([(int)$order['id']]);
        }
        if (self::ordersHasColumn($db, 'notes')) {
            $updatedNotes = trim(str_replace('[stock_reserved]', '', $notes) . ' [stock_released]');
            $db->prepare('UPDATE orders SET notes = ? WHERE id = ?')->execute([$updatedNotes, (int)$order['id']]);
        }
    }

    /** Reverse the receivable opened by a trade-credit order cancellation. */
    private static function reverseTradeCreditReceivable(\PDO $db, array $order): float
    {
        if (!self::ordersHasColumn($db, 'notes')
            || !self::ordersHasColumn($db, 'customer_id')
            || !self::ordersHasColumn($db, 'total_amount')
            || !self::tableHasColumn($db, 'customers', 'outstanding_balance')) {
            throw new \RuntimeException('Trade-credit balance audit fields are unavailable; cancellation was not applied.');
        }

        $customerId = (int)($order['customer_id'] ?? 0);
        $amount = round((float)($order['total_amount'] ?? 0), 2);
        if ($customerId <= 0 || $amount <= 0) {
            throw new \RuntimeException('Trade-credit order has no valid customer receivable; cancellation was not applied.');
        }

        $lock = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
        $customer = $db->prepare("SELECT outstanding_balance FROM customers WHERE id = ? LIMIT 1{$lock}");
        $customer->execute([$customerId]);
        $balance = $customer->fetchColumn();
        if ($balance === false || (float)$balance + 0.00001 < $amount) {
            throw new \RuntimeException('Trade-credit balance is lower than this order; cancellation requires receivable review.');
        }

        // Keep the indexed numeric column bare in the predicate: wrapping it in
        // COALESCE removes SQLite's column affinity and can compare bound money
        // values as text, rejecting an otherwise exact balance match.
        $update = $db->prepare('UPDATE customers SET outstanding_balance = ROUND(COALESCE(outstanding_balance, 0) - ?, 2) WHERE id = ? AND outstanding_balance >= ?');
        $update->execute([$amount, $customerId, $amount]);
        if ($update->rowCount() !== 1) {
            throw new \RuntimeException('Trade-credit balance could not be reversed; cancellation was not applied.');
        }

        $orderId = (int)($order['id'] ?? 0);
        if ($orderId <= 0) {
            throw new \RuntimeException('Trade-credit order identifier is unavailable; cancellation was not applied.');
        }
        $notesStmt = $db->prepare('SELECT notes FROM orders WHERE id = ? LIMIT 1');
        $notesStmt->execute([$orderId]);
        $savedNotes = $notesStmt->fetchColumn();
        if ($savedNotes === false) {
            throw new \RuntimeException('Trade-credit cancellation audit row could not be loaded; cancellation was not applied.');
        }
        // Stock release may already have appended its own marker in this same
        // transaction, so read the current note value instead of the stale order
        // snapshot fetched before that side effect.
        $notes = (string)$savedNotes;
        if (strpos($notes, '[credit_receivable_reversed]') === false) {
            $suffix = ' [credit_receivable_reversed]';
            if (strpos($notes, '[stock_released]') !== false) {
                $notes = trim(str_replace('[stock_released]', '', $notes)) . $suffix . ' [stock_released]';
            } else {
                $notes = trim($notes) . $suffix;
            }
            $noteUpdate = $db->prepare('UPDATE orders SET notes = ? WHERE id = ?');
            $noteUpdate->execute([trim($notes), $orderId]);
            if ($noteUpdate->rowCount() !== 1) {
                throw new \RuntimeException('Trade-credit reversal audit could not be recorded; cancellation was not applied.');
            }
        }

        return $amount;
    }

    /** Return whether the saved order is cancelled; null means the state was unavailable. */
    public static function isOrderCancelled(string $orderNumber): ?bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) return null;
        try {
            $stmt = $db->prepare('SELECT fulfillment_status FROM orders WHERE order_number = ? LIMIT 1');
            $stmt->execute([trim($orderNumber)]);
            $status = $stmt->fetchColumn();
            if ($status === false) return null;
            return strtolower((string)$status) === 'cancelled';
        } catch (\Throwable $e) {
            error_log('Order cancellation state lookup failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get Complete Order Details with Items and Status History
     */
    public static function getOrderDetails($orderIdentifier): ?array
    {
        self::$lastOrderDetailsReadStatus = 'unavailable';
        $db = Database::getConnection();
        if ($db !== null && !Database::isMockMode()) {
            try {
                $order = self::findOrderRowByIdentifier($db, (string)$orderIdentifier);

                if ($order) {
                    self::$lastOrderDetailsReadStatus = 'available';
                    $orderId = (int)$order['id'];
                    $order['items_read_available'] = true;
                    try {
                        $itemsStmt = $db->prepare("
                            SELECT oi.*, p.primary_image
                            FROM order_items oi
                            LEFT JOIN products p ON oi.product_id = p.id
                            WHERE oi.order_id = ?
                            ORDER BY oi.id ASC
                        ");
                        $itemsStmt->execute([$orderId]);
                        $items = $itemsStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                    } catch (\Throwable $itemsError) {
                        try {
                            // Product imagery is optional catalogue data. A missing
                            // image column/table must not hide readable saved order lines.
                            $itemsStmt = $db->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
                            $itemsStmt->execute([$orderId]);
                            $items = $itemsStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                            error_log('OrderManager::getOrderDetails catalogue image lookup unavailable: ' . $itemsError->getMessage());
                        } catch (\Throwable $lineItemsError) {
                            $items = [];
                            $order['items_read_available'] = false;
                            error_log('OrderManager::getOrderDetails line-item read failed: ' . $lineItemsError->getMessage());
                        }
                    }
                    foreach ($items as &$it) {
                        $it['img'] = !empty($it['primary_image']) ? $it['primary_image'] : '/assets/images/placeholder-product.svg';
                    }
                    unset($it);
                    $order['items'] = $items;

                    $order['status'] = $order['fulfillment_status'] ?? ($order['order_status'] ?? ($order['status'] ?? 'processing'));
                    $order['courier'] = $order['courier_name'] ?? ($order['courier_partner'] ?? '');
                    $order['awb'] = $order['tracking_number'] ?? ($order['awb_number'] ?? '');
                    if (strpos((string)$order['awb'], 'TRK-') === 0 || (!$order['awb'] && in_array(strtolower((string)$order['courier']), ['delhivery express', 'delhivery logistics'], true))) {
                        $order['awb'] = '';
                        $order['courier'] = '';
                    }
                    $order['total'] = (float)($order['total_amount'] ?? 0);
                    $order['subtotal'] = (float)($order['subtotal'] ?? 0);
                    $order['discount'] = (float)($order['discount'] ?? 0);
                    $order['tax'] = (float)($order['gst_amount'] ?? 0);
                    $order['payment'] = (string)($order['payment_method'] ?? 'Not recorded');
                    $order['date'] = date('d M Y, h:i A', strtotime($order['created_at'] ?? 'now'));

                    // Status history
                    $order['history'] = [];
                    try {
                        $histStmt = $db->prepare("SELECT * FROM order_status_history WHERE order_id = ? ORDER BY id ASC");
                        $histStmt->execute([$orderId]);
                        $order['history'] = $histStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
                    } catch (\Exception $he) {
                        $order['history'] = [];
                    }

                    return $order;
                }
                self::$lastOrderDetailsReadStatus = 'not_found';
            } catch (\Throwable $e) {
                error_log("OrderManager::getOrderDetails error: " . $e->getMessage());
                return null;
            }
        }
        return null;
    }

    /**
     * Delete an eligible order and its line items and status history atomically.
     */
    public static function deleteOrder($orderId): bool
    {
        $orderId = trim((string)$orderId);
        if ($orderId === '') {
            return false;
        }

        $db = Database::getConnection();
        if ($db !== null && !Database::isMockMode()) {
            $ownsTransaction = false;
            try {
                if (!$db->inTransaction()) {
                    $db->beginTransaction();
                    $ownsTransaction = true;
                }

                // Serialize deletion against payment capture and prefer the
                // business order number before falling back to a numeric PK.
                $orderRow = self::findOrderRowByIdentifier($db, $orderId, false, true);

                if (!$orderRow) {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }

                if (strtolower((string)($orderRow['payment_status'] ?? '')) === 'paid') {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }

                // A reserved order must pass through the cancellation workflow so
                // inventory is restored exactly once and the release is audited.
                // Deleting the row directly would permanently lose that evidence.
                $orderNotes = (string)($orderRow['notes'] ?? '');
                $stockReserved = !empty($orderRow['stock_decremented'])
                    || (strpos($orderNotes, '[stock_reserved]') !== false
                        && strpos($orderNotes, '[stock_released]') === false);
                if ($stockReserved) {
                    if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                    return false;
                }

                $numericId = (int)$orderRow['id'];
                $orderNumber = (string)$orderRow['order_number'];

                try {
                    // Keep the financial audit trail intact once any payment attempt
                    // has been recorded. Pending attempts may still complete later.
                    $ledgerStmt = $db->prepare("SELECT COUNT(*) FROM payment_transactions WHERE order_number = ?");
                    $ledgerStmt->execute([$orderNumber]);
                    if ((int)$ledgerStmt->fetchColumn() > 0) {
                        if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                        return false;
                    }
                } catch (\PDOException $ledgerError) {
                    $missingLedgerTable = preg_match('/no such table|doesn.t exist|unknown table/i', $ledgerError->getMessage()) === 1;
                    if (!$missingLedgerTable) throw $ledgerError;
                    // Older databases may not have a transaction ledger yet;
                    // other ledger errors fail closed to avoid deleting across a DB fault.
                    error_log('Order delete payment ledger unavailable on legacy schema: ' . $ledgerError->getMessage());
                }

                // 2. Cascade delete order_items
                try {
                    $itStmt = $db->prepare("DELETE FROM order_items WHERE order_id = ?");
                    $itStmt->execute([$numericId]);
                } catch (\Throwable $ie) {
                    if (preg_match('/no such table|doesn.t exist|unknown table/i', $ie->getMessage()) !== 1) throw $ie;
                    error_log("Order delete skipped unavailable legacy order_items table: " . $ie->getMessage());
                }

                // 3. Cascade delete order_status_history
                try {
                    $histStmt = $db->prepare("DELETE FROM order_status_history WHERE order_id = ?");
                    $histStmt->execute([$numericId]);
                } catch (\Throwable $he) {
                    if (preg_match('/no such table|doesn.t exist|unknown table/i', $he->getMessage()) !== 1) throw $he;
                    error_log("Order delete skipped unavailable legacy order_status_history table: " . $he->getMessage());
                }

                // A row with any payment attempt is rejected above; keep the ledger intact.

                // 4. Delete order from orders table
                $stmt = $db->prepare("DELETE FROM orders WHERE id = ?");
                $ok = $stmt->execute([$numericId]);
                if (!$ok || $stmt->rowCount() !== 1) {
                    throw new \RuntimeException('The order row was not deleted.');
                }

                if ($ownsTransaction && $db->inTransaction()) {
                    $db->commit();
                }

                return $ok;
            } catch (\Throwable $e) {
                if ($ownsTransaction && $db->inTransaction()) {
                    try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
                }
                error_log("OrderManager::deleteOrder error: " . $e->getMessage());
                return false;
            }
        }
        // A missing connection or demo-mode adapter cannot confirm a persistent
        // deletion. Never report a destructive write as successful in that case.
        return false;
    }

    /**
     * Bulk Delete Orders permanently
     */
    public static function bulkDeleteOrders(array $orderIds): array
    {
        $deletedCount = 0;
        $deletedIds = [];
        $failedIds = [];
        $seenIds = [];

        if (count($orderIds) > 100) {
            return [
                'success' => false,
                'partial' => false,
                'deleted_count' => 0,
                'failed_count' => count($orderIds),
                'deleted_ids' => [],
                'failed_ids' => [],
                'message' => 'Bulk deletion is limited to 100 orders per request.'
            ];
        }

        foreach ($orderIds as $rawId) {
            if (!is_scalar($rawId)) {
                $failedIds[] = '[invalid-id]';
                continue;
            }
            $id = trim((string)$rawId);
            if ($id === '') {
                $failedIds[] = '[empty-id]';
                continue;
            }
            if (strlen($id) > 128) {
                $failedIds[] = '[invalid-id]';
                continue;
            }
            if (isset($seenIds[$id])) continue;
            $seenIds[$id] = true;

            if (self::deleteOrder($id)) {
                $deletedCount++;
                $deletedIds[] = $id;
            } else {
                $failedIds[] = $id;
            }
        }

        return [
            'success' => $deletedCount > 0,
            'partial' => $deletedCount > 0 && !empty($failedIds),
            'deleted_count' => $deletedCount,
            'failed_count' => count($failedIds),
            'deleted_ids' => $deletedIds,
            'failed_ids' => $failedIds
        ];
    }

    /**
     * Bulk Update Orders status
     */
    public static function bulkUpdateStatus(array $orderIds, string $status, ?string $tracking = null, ?string $courier = null, string $updatedBy = 'Admin'): array
    {
        $updatedCount = 0;
        $updatedIds = [];
        $failedIds = [];
        $normalizedIds = [];
        $seenIds = [];

        if (count($orderIds) > 100) {
            return [
                'success' => false,
                'partial' => false,
                'updated_count' => 0,
                'failed_count' => count($orderIds),
                'updated_ids' => [],
                'failed_ids' => [],
                'status' => $status,
                'message' => 'Bulk status updates are limited to 100 orders per request.'
            ];
        }

        foreach ($orderIds as $rawId) {
            if (!is_scalar($rawId)) {
                $failedIds[] = '[invalid-id]';
                continue;
            }
            $id = trim((string)$rawId);
            if ($id === '') {
                $failedIds[] = '[empty-id]';
                continue;
            }

            if (strlen($id) > 128) {
                $failedIds[] = '[invalid-id]';
                continue;
            }

            if (isset($seenIds[$id])) continue;
            $seenIds[$id] = true;
            $normalizedIds[] = $id;
        }

        foreach ($normalizedIds as $id) {
            if (self::updateStatus($id, $status, $tracking, $courier, $updatedBy)) {
                $updatedCount++;
                $updatedIds[] = $id;
            } else {
                $failedIds[] = $id;
            }
        }

        return [
            'success' => $updatedCount > 0,
            'partial' => $updatedCount > 0 && !empty($failedIds),
            'updated_count' => $updatedCount,
            'failed_count' => count($failedIds),
            'updated_ids' => $updatedIds,
            'failed_ids' => $failedIds,
            'status' => $status
        ];
    }
}



