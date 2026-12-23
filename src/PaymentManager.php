<?php
namespace DTBrand;

use PDO;
use Exception;

/**
 * PaymentManager — Unified Enterprise Payment Processing & Audit Engine
 * Supports: Instant UPI Deep Linking & Dynamic QR Studio, Razorpay PG, Cashfree PG, COD & WhatsApp Pay
 * DT Brand's & Jai Hanuman Tex
 */
class PaymentManager
{
    /** Map provider lookup failures to stable API statuses without exposing provider response bodies. */
    public static function classifyProviderVerificationHttpStatus(bool $credentialsAvailable, bool $transportFailed, int $providerHttpCode): int
    {
        if (!$credentialsAvailable || $transportFailed
            || in_array($providerHttpCode, [401, 403, 408, 425, 429], true)
            || $providerHttpCode >= 500) {
            return 503;
        }
        if ($providerHttpCode >= 200 && $providerHttpCode < 300) return 502;
        return 409;
    }

    private static ?array $cachedGateways = null;

    /**
     * Get configured gateways from storage. Static defaults are used only by
     * explicit mock/offline callers; a connected but unconfigured database
     * must not silently advertise payment methods that have not been saved.
     */
    public static function getAllGateways(bool $onlyActive = false): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return self::getDefaultGateways($onlyActive);
        }

        try {
            $sql = "SELECT * FROM `payment_gateways` " . ($onlyActive ? "WHERE `is_active` = 1 " : "") . "ORDER BY `sort_order` ASC, `id` ASC";
            $stmt = $db->query($sql);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            if (empty($rows)) {
                return [];
            }

            $gateways = [];
            foreach ($rows as $r) {
                $config = json_decode($r['config_json'] ?? '{}', true) ?: [];
                $gateways[$r['gateway_key']] = [
                    'id'             => (int)$r['id'],
                    'gateway_key'    => $r['gateway_key'],
                    'name'           => $r['name'],
                    'description'    => $r['description'],
                    'is_active'      => (bool)$r['is_active'],
                    'is_test_mode'   => (bool)$r['is_test_mode'],
                    'is_recommended' => (bool)$r['is_recommended'],
                    'sort_order'     => (int)$r['sort_order'],
                    'config'         => $config,
                    'updated_at'     => $r['updated_at'] ?? date('Y-m-d H:i:s')
                ];
            }
            return $gateways;
        } catch (\Throwable $e) {
            error_log("PaymentManager::getAllGateways error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Get single gateway by key
     */
    public static function getGateway(string $key): ?array
    {
        $all = self::getAllGateways(false);
        return $all[$key] ?? null;
    }

    /**
     * Get gateway configuration array by key
     */
    public static function getConfig(string $key): array
    {
        $gw = self::getGateway($key);
        return is_array($gw) && !empty($gw['config']) && is_array($gw['config']) ? $gw['config'] : [];
    }

    /**
     * Get safe public configuration payload for Storefront Checkout
     */
    public static function getPublicConfig(): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return [];
        }

        $gateways = self::getAllGateways(true);
        $publicList = [];

        foreach ($gateways as $k => $g) {
            $cfg = $g['config'] ?? [];
            $safeCfg = [];

            switch ($k) {
                case 'direct_upi':
                    $safeCfg = [
                        'upi_vpa'       => $cfg['upi_vpa'] ?? '917046363528@okaxis',
                        'upi_name'      => $cfg['upi_name'] ?? "DT Brand's & Jai Hanuman Tex",
                        'mcc'           => $cfg['mcc'] ?? '5691',
                        'auto_open_app' => !empty($cfg['auto_open_app']),
                        'dynamic_qr'    => !empty($cfg['dynamic_qr'])
                    ];
                    break;
                case 'razorpay':
                    $safeCfg = [
                        'key_id'       => $cfg['key_id'] ?? (getenv('RAZORPAY_KEY_ID') ?: ''),
                        'is_test'      => !empty($g['is_test_mode']),
                        'theme_color'  => $cfg['theme_color'] ?? '#8A681F'
                    ];
                    break;
                case 'cashfree':
                    $safeCfg = [
                        'app_id'      => $cfg['app_id'] ?? '',
                        'is_test'     => !empty($g['is_test_mode']),
                        'theme_color' => $cfg['theme_color'] ?? '#8A681F'
                    ];
                    break;
                case 'cod':
                    $safeCfg = [
                        'handling_fee'    => (float)($cfg['handling_fee'] ?? 0),
                        'min_order'       => (float)($cfg['min_order'] ?? 299),
                        'max_order'       => (float)($cfg['max_order'] ?? 25000),
                    ];
                    break;
                case 'whatsapp_pay':
                    $safeCfg = [
                        'phone'         => $cfg['phone'] ?? '917046363528',
                        'auto_upi_link' => !empty($cfg['auto_upi_link']),
                        'welcome_msg'   => $cfg['welcome_msg'] ?? "Namaste! I would like to place an order from DT Brand's."
                    ];
                    break;
            }

            $publicList[$k] = [
                'gateway_key'    => $k,
                'name'           => $g['name'],
                'description'    => $g['description'],
                'is_recommended' => $g['is_recommended'],
                'sort_order'     => $g['sort_order'],
                'config'         => $safeCfg
            ];
        }

        return $publicList;
    }

    /**
     * Generate Instant Direct UPI Deep Link & QR string
     */
    public static function generateUpiPayload(string $orderNumber, float $amount, string $customerName = ''): array
    {
        $upiGate = self::getGateway('direct_upi');
        $cfg = $upiGate['config'] ?? [];

        $vpa = trim((string)($cfg['upi_vpa'] ?? '917046363528@okaxis'));
        $payeeName = trim((string)($cfg['upi_name'] ?? 'DT Brands Jai Hanuman Tex'));
        $mcc = trim((string)($cfg['mcc'] ?? '5691'));
        $note = "Order " . $orderNumber . ($customerName ? " - " . substr($customerName, 0, 15) : "");
        $amtFormatted = number_format($amount, 2, '.', '');

        // Standard NPCI UPI URI Specification
        $params = [
            'pa' => $vpa,
            'pn' => $payeeName,
            'mc' => $mcc,
            'tr' => $orderNumber,
            'tn' => $note,
            'am' => $amtFormatted,
            'cu' => 'INR'
        ];

        $upiUri = "upi://pay?" . http_build_query($params);

        // Dedicated app deep links
        $gpayUri = "gpay://upi/pay?" . http_build_query($params);
        $phonepeUri = "phonepe://pay?" . http_build_query($params);
        $paytmUri = "paytmmp://pay?" . http_build_query($params);
        $credUri = "cred://upi/pay?" . http_build_query($params);
        $bhimUri = "bhim://pay?" . http_build_query($params);

        return [
            'order_number'    => $orderNumber,
            'amount'          => $amount,
            'amount_fmt'      => '₹' . number_format($amount, 2),
            'upi_vpa'         => $vpa,
            'payee_name'      => $payeeName,
            'upi_uri'         => $upiUri,
            'qr_data'         => $upiUri,
            'app_links'       => [
                'generic' => $upiUri,
                'gpay'    => $gpayUri,
                'phonepe' => $phonepeUri,
                'paytm'   => $paytmUri,
                'cred'    => $credUri,
                'bhim'    => $bhimUri
            ]
        ];
    }

    /**
     * Create Razorpay Standard Order
     */
    public static function createRazorpayOrder(string $orderNumber, float $amount, string $customerEmail = '', string $customerPhone = ''): array
    {
        $rzpGate = self::getGateway('razorpay');
        $cfg = $rzpGate['config'] ?? [];

        $keyId = trim((string)($cfg['key_id'] ?? (getenv('RAZORPAY_KEY_ID') ?: '')));
        $keySecret = trim((string)($cfg['key_secret'] ?? (getenv('RAZORPAY_KEY_SECRET') ?: '')));

        if (empty($keyId) || empty($keySecret)) {
            return [
                'success' => false,
                'error' => 'Razorpay API credentials not configured.',
                'configuration_error' => true
            ];
        }
        $testKeyMismatch = (!empty($rzpGate['is_test_mode']) && str_starts_with($keyId, 'rzp_live_'))
            || (empty($rzpGate['is_test_mode']) && str_starts_with($keyId, 'rzp_test_'));
        if ($testKeyMismatch) {
            return [
                'success' => false,
                'error' => 'Razorpay key ID does not match the selected test or live mode.',
                'configuration_error' => true
            ];
        }
        if (!function_exists('curl_init')) {
            return ['success' => false, 'error' => 'Razorpay HTTP client is unavailable.', 'configuration_error' => true];
        }

        $amountInPaise = (int)round($amount * 100);
        $payload = [
            'amount'          => $amountInPaise,
            'currency'        => 'INR',
            'receipt'         => self::razorpayReceiptForOrder($orderNumber),
            'payment_capture' => 1,
            'notes'           => [
                'order_number' => $orderNumber,
                'store'        => "DT Brand's & Jai Hanuman Tex"
            ]
        ];

        $ch = curl_init('https://api.razorpay.com/v1/orders');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_USERPWD        => $keyId . ':' . $keySecret,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 15
        ]);

        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        $json = json_decode((string)$res, true) ?: [];

        if ($httpCode >= 200 && $httpCode < 300 && !empty($json['id'])) {
            return [
                'success'          => true,
                'gateway_order_id' => $json['id'],
                'amount_paise'     => $json['amount'],
                'currency'         => $json['currency'],
                'key_id'           => $keyId
            ];
        }

        return [
            'success' => false,
            'error' => $json['error']['description'] ?? 'Failed to initialize Razorpay order.',
            'http_status' => (int)$httpCode,
            'ambiguous' => $res === false || (int)$httpCode >= 500 || (int)$httpCode === 409,
            'transport_error' => $curlError !== ''
        ];
    }

    /** Fetch the provider's canonical order before resuming a saved checkout attempt. */
    public static function fetchRazorpayOrder(string $gatewayOrderId): array
    {
        $gate = self::getGateway('razorpay');
        $cfg = $gate['config'] ?? [];
        $keyId = trim((string)($cfg['key_id'] ?? (getenv('RAZORPAY_KEY_ID') ?: '')));
        $keySecret = trim((string)($cfg['key_secret'] ?? (getenv('RAZORPAY_KEY_SECRET') ?: '')));
        $gatewayOrderId = trim($gatewayOrderId);
        if ($keyId === '' || $keySecret === '' || $gatewayOrderId === '' || !function_exists('curl_init')) {
            return ['success' => false, 'error' => 'Razorpay order lookup is unavailable.'];
        }

        $ch = curl_init('https://api.razorpay.com/v1/orders/' . rawurlencode($gatewayOrderId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $keyId . ':' . $keySecret,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            error_log('Razorpay order lookup failed: ' . ($curlError !== '' ? $curlError : 'HTTP ' . $httpCode));
            return ['success' => false, 'error' => 'Razorpay order status could not be verified.'];
        }

        $json = json_decode((string)$response, true);
        if (!is_array($json) || !hash_equals($gatewayOrderId, (string)($json['id'] ?? ''))) {
            return ['success' => false, 'error' => 'Razorpay returned an invalid order response.'];
        }

        return [
            'success' => true,
            'gateway_order_id' => (string)$json['id'],
            'amount_paise' => (int)($json['amount'] ?? 0),
            'currency' => strtoupper((string)($json['currency'] ?? '')),
            'status' => strtolower((string)($json['status'] ?? '')),
            'key_id' => $keyId
        ];
    }

    /** Keep a stable Razorpay receipt within its 40-character provider limit. */
    public static function razorpayReceiptForOrder(string $orderNumber): string
    {
        $orderNumber = trim($orderNumber);
        return strlen($orderNumber) <= 40 ? $orderNumber : 'dt_' . substr(hash('sha256', $orderNumber), 0, 32);
    }

    /**
     * Retire a provider reservation only when creation definitely did not
     * succeed. Transient and ambiguous responses must keep the same attempt.
     */
    public static function shouldRetireProviderReservation(array $result, bool $supportsIdempotentRetry = false): bool
    {
        if (!empty($result['configuration_error'])) return true;
        $status = (int)($result['http_status'] ?? 0);
        if (!empty($result['ambiguous']) || $status < 400 || $status >= 500) return false;
        if (in_array($status, [408, 425], true)) return false;
        return !($supportsIdempotentRetry && $status === 429);
    }

    /** Recover a Razorpay order when a local reservation survived a process interruption. */
    public static function fetchRazorpayOrdersByReceipt(string $receipt): array
    {
        $gate = self::getGateway('razorpay');
        $cfg = $gate['config'] ?? [];
        $keyId = trim((string)($cfg['key_id'] ?? (getenv('RAZORPAY_KEY_ID') ?: '')));
        $keySecret = trim((string)($cfg['key_secret'] ?? (getenv('RAZORPAY_KEY_SECRET') ?: '')));
        $receipt = trim($receipt);
        if ($keyId === '' || $keySecret === '' || $receipt === '' || !function_exists('curl_init')) {
            return ['success' => false, 'configuration_error' => true, 'error' => 'Razorpay order lookup is unavailable.'];
        }

        $url = 'https://api.razorpay.com/v1/orders?' . http_build_query(['count' => 100, 'receipt' => $receipt]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $keyId . ':' . $keySecret,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            error_log('Razorpay receipt lookup failed: ' . ($curlError !== '' ? $curlError : 'HTTP ' . $httpCode));
            return ['success' => false, 'error' => 'Razorpay order status could not be verified.'];
        }

        $json = json_decode((string)$response, true);
        if (!is_array($json) || !is_array($json['items'] ?? null)) {
            return ['success' => false, 'error' => 'Razorpay returned an invalid order list.'];
        }
        $orders = [];
        foreach ($json['items'] as $item) {
            if (is_array($item) && hash_equals($receipt, (string)($item['receipt'] ?? ''))) $orders[] = $item;
        }
        return ['success' => true, 'orders' => $orders, 'key_id' => $keyId];
    }

    /**
     * Verify Razorpay payment signature
     */
    public static function verifyRazorpaySignature(string $orderId, string $paymentId, string $signature): bool
    {
        $rzpGate = self::getGateway('razorpay');
        $cfg = $rzpGate['config'] ?? [];
        $keySecret = trim((string)($cfg['key_secret'] ?? (getenv('RAZORPAY_KEY_SECRET') ?: '')));

        if (empty($keySecret)) {
            return false;
        }

        $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $keySecret);
        return hash_equals($expected, $signature);
    }

    /** Fetch Razorpay's canonical payment record instead of trusting callback fields. */
    public static function verifyRazorpayPaymentDetails(string $orderId, string $paymentId): array
    {
        $gate = self::getGateway('razorpay');
        $cfg = $gate['config'] ?? [];
        $keyId = trim((string)($cfg['key_id'] ?? (getenv('RAZORPAY_KEY_ID') ?: '')));
        $keySecret = trim((string)($cfg['key_secret'] ?? (getenv('RAZORPAY_KEY_SECRET') ?: '')));
        $orderId = trim($orderId);
        $paymentId = trim($paymentId);
        if ($keyId === '' || $keySecret === '' || $orderId === '' || $paymentId === '' || !function_exists('curl_init')) {
            return ['verified' => false, 'http_status' => 503, 'error' => 'Razorpay payment verification is unavailable.'];
        }

        $ch = curl_init('https://api.razorpay.com/v1/payments/' . rawurlencode($paymentId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERPWD => $keyId . ':' . $keySecret,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            error_log('Razorpay payment lookup failed: ' . ($curlError !== '' ? $curlError : 'HTTP ' . $httpCode));
            return [
                'verified' => false,
                'http_status' => self::classifyProviderVerificationHttpStatus(true, $response === false || $curlError !== '', $httpCode),
                'error' => 'Razorpay could not confirm this payment.'
            ];
        }
        $payment = json_decode((string)$response, true);
        if (!is_array($payment)) {
            return ['verified' => false, 'http_status' => 502, 'error' => 'Razorpay returned an invalid payment verification response.'];
        }
        if ((string)($payment['id'] ?? '') !== $paymentId
            || (string)($payment['order_id'] ?? '') !== $orderId
            || strtolower((string)($payment['status'] ?? '')) !== 'captured'
            || strtoupper((string)($payment['currency'] ?? '')) !== 'INR'
            || (int)($payment['amount'] ?? 0) <= 0) {
            return ['verified' => false, 'error' => 'Razorpay payment is not captured for the saved gateway order.'];
        }

        return [
            'verified' => true,
            'amount' => ((int)$payment['amount']) / 100,
            'currency' => 'INR',
            'payment' => $payment
        ];
    }

    /**
     * Verify Razorpay webhook signature
     */
    public static function verifyRazorpayWebhookSignature(string $rawBody, string $signature): bool
    {
        $rzpGate = self::getGateway('razorpay');
        $cfg = $rzpGate['config'] ?? [];
        $webhookSecret = trim((string)($cfg['webhook_secret'] ?? (getenv('RAZORPAY_WEBHOOK_SECRET') ?: '')));

        if (empty($webhookSecret) || empty($signature)) {
            return false;
        }

        $expected = hash_hmac('sha256', $rawBody, $webhookSecret);
        return hash_equals($expected, $signature);
    }

    /**
     * Verify Cashfree webhook signature
     */
    public static function verifyCashfreeWebhookSignature(string $rawBody, string $signature, string|int $timestamp = ''): bool
    {
        $cfGate = self::getGateway('cashfree');
        $cfg = $cfGate['config'] ?? [];
        $webhookSecret = trim((string)($cfg['webhook_secret'] ?? ($cfg['secret_key'] ?? (getenv('CASHFREE_WEBHOOK_SECRET') ?: getenv('CASHFREE_SECRET_KEY') ?: ''))));

        if (empty($webhookSecret) || empty($signature) || empty($timestamp)) {
            return false;
        }

        $expected = base64_encode(hash_hmac('sha256', (string)$timestamp . $rawBody, $webhookSecret, true));
        return hash_equals($expected, $signature);
    }

    /**
     * Read the amount and currency Cashfree actually reports for a payment.
     * A payment callback can describe a partial payment where payment_amount
     * is lower than order_amount. Only an order-only callback may fall back to
     * the full order amount; a present payment object must provide its own
     * amount and currency or the caller receives fail-closed values.
     *
     * @return array{amount: mixed, currency: mixed}
     */
    public static function getCashfreeWebhookPaymentDetails(array $eventData): array
    {
        $orderData = is_array($eventData['order'] ?? null) ? $eventData['order'] : [];
        $paymentData = is_array($eventData['payment'] ?? null) ? $eventData['payment'] : [];
        $hasPaymentPayload = array_key_exists('payment', $eventData);

        return [
            'amount' => $hasPaymentPayload
                ? ($paymentData['payment_amount'] ?? 0)
                : ($orderData['order_amount'] ?? 0),
            'currency' => $hasPaymentPayload
                ? ($paymentData['payment_currency'] ?? '')
                : ($orderData['order_currency'] ?? 'INR'),
        ];
    }

    /** Match a Cashfree API payment's reported currency to the saved payment intent. */
    public static function cashfreePaymentCurrencyMatchesSavedIntent(array $payment, string $expectedCurrency): bool
    {
        $rawCurrency = $payment['payment_currency'] ?? null;
        if (!is_string($rawCurrency) || trim($rawCurrency) !== $rawCurrency) return false;
        $currency = strtoupper($rawCurrency);
        $expected = strtoupper(trim($expectedCurrency));
        return preg_match('/^[A-Z]{3}$/D', $currency) === 1
            && preg_match('/^[A-Z]{3}$/D', $expected) === 1
            && $currency === $expected;
    }

    /** Select a successful Cashfree transaction that matches this saved payment intent. */
    public static function findCashfreePaymentMatchingSavedIntent(array $payments, string $expectedPaymentId, float $expectedAmount, string $expectedCurrency): array
    {
        if (!is_finite($expectedAmount) || $expectedAmount <= 0
            || preg_match('/^[A-Z]{3}$/D', strtoupper(trim($expectedCurrency))) !== 1) {
            return ['success' => false, 'error' => 'No valid saved Cashfree payment intent exists for this order.'];
        }

        $expectedPaise = (int)round($expectedAmount * 100);
        $lastError = 'Cashfree payment not confirmed as SUCCESS.';
        foreach ($payments as $payment) {
            if (!is_array($payment) || !is_string($payment['payment_status'] ?? null)
                || strtoupper($payment['payment_status']) !== 'SUCCESS') {
                continue;
            }

            $paymentId = $payment['cf_payment_id'] ?? null;
            if (!is_string($paymentId) || $paymentId === ''
                || ($expectedPaymentId !== '' && !hash_equals($expectedPaymentId, $paymentId))) {
                continue;
            }

            if (!self::cashfreePaymentCurrencyMatchesSavedIntent($payment, $expectedCurrency)) {
                $lastError = 'Cashfree payment currency does not match the saved order.';
                continue;
            }

            $rawAmount = $payment['payment_amount'] ?? null;
            $amount = is_int($rawAmount) || is_float($rawAmount) || is_string($rawAmount) ? (float)$rawAmount : NAN;
            if ((!is_int($rawAmount) && !is_float($rawAmount) && !is_string($rawAmount))
                || (is_string($rawAmount) && (!preg_match('/^(?:0|[1-9][0-9]*)(?:\.[0-9]{1,2})?$/D', $rawAmount) || trim($rawAmount) !== $rawAmount))
                || !is_numeric($rawAmount) || !is_finite($amount) || $amount <= 0
                || abs($amount - round($amount, 2)) > 0.0000001
                || (int)round($amount * 100) !== $expectedPaise) {
                $lastError = 'Cashfree payment amount mismatch.';
                continue;
            }

            return ['success' => true, 'payment' => $payment, 'amount' => $amount];
        }

        return ['success' => false, 'error' => $lastError];
    }

    /**
     * Server-side verification of a Cashfree PG order payment via Cashfree /pg/orders/{order_id}/payments
     */
    public static function verifyCashfreeOrderPayment(string $orderNumber, string $cfPaymentId = '', string $cfOrderId = ''): array
    {
        $cfGate = self::getGateway('cashfree');
        $cfg = $cfGate['config'] ?? [];
        $appId = trim((string)($cfg['app_id'] ?? (getenv('CASHFREE_APP_ID') ?: '')));
        $secretKey = trim((string)($cfg['secret_key'] ?? (getenv('CASHFREE_SECRET_KEY') ?: '')));
        $isTest = !empty($cfGate['is_test_mode']);

        if (empty($appId) || empty($secretKey)) {
            return [
                'success'  => false,
                'verified' => false,
                'http_status' => 503,
                'error'    => 'Cashfree API credentials not configured; cannot verify payment server-side.'
            ];
        }

        $lookupOrderId = $cfOrderId;
        $expectedAmount = null;
        $expectedCurrency = null;
        $db = Database::getConnection();
        if ($db) {
            try {
                $stmt = $cfOrderId !== ''
                    ? $db->prepare("SELECT gateway_order_id, amount, currency FROM `payment_transactions` WHERE `order_number` = :ord AND `gateway` = 'cashfree' AND `gateway_order_id` = :gateway_order_id ORDER BY id DESC LIMIT 1")
                    : $db->prepare("SELECT gateway_order_id, amount, currency FROM `payment_transactions` WHERE `order_number` = :ord AND `gateway` = 'cashfree' ORDER BY id DESC LIMIT 1");
                $params = [':ord' => $orderNumber];
                if ($cfOrderId !== '') $params[':gateway_order_id'] = $cfOrderId;
                $stmt->execute($params);
                $tx = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($tx) {
                    if ($lookupOrderId === '' && !empty($tx['gateway_order_id'])) {
                        $lookupOrderId = (string)$tx['gateway_order_id'];
                    }
                    $expectedAmount = (float)$tx['amount'];
                    $expectedCurrency = strtoupper(trim((string)($tx['currency'] ?? '')));
                }
            } catch (\Throwable $e) {}
        }

        if ($lookupOrderId === '') {
            return [
                'success'  => false,
                'verified' => false,
                'error'    => 'Missing Cashfree gateway_order_id for this order.'
            ];
        }
        if ($cfOrderId !== '' && $lookupOrderId !== $cfOrderId) {
            return ['success' => false, 'verified' => false, 'error' => 'Cashfree order does not match this saved order.'];
        }
        if ($expectedAmount === null || $expectedAmount <= 0 || $expectedCurrency === '') {
            return ['success' => false, 'verified' => false, 'error' => 'No saved Cashfree payment attempt exists for this order.'];
        }

        $baseUrl = $isTest ? 'https://sandbox.cashfree.com/pg' : 'https://api.cashfree.com/pg';
        $ch = curl_init($baseUrl . '/orders/' . rawurlencode($lookupOrderId) . '/payments');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Accept: application/json',
                'x-client-id: ' . $appId,
                'x-client-secret: ' . $secretKey,
                'x-api-version: 2023-08-01'
            ],
            CURLOPT_TIMEOUT        => 15
        ]);
        $resp = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err || $httpCode < 200 || $httpCode >= 300) {
            return [
                'success'  => false,
                'verified' => false,
                'http_status' => self::classifyProviderVerificationHttpStatus(true, $resp === false || $err !== '', $httpCode),
                'error'    => 'Cashfree verification request failed' . ($err ? ': ' . $err : ' (HTTP ' . $httpCode . ')')
            ];
        }

        $payments = json_decode((string)$resp, true);
        if (!is_array($payments)) {
            return ['success' => false, 'verified' => false, 'http_status' => 502, 'error' => 'Invalid Cashfree verification response.'];
        }

        $matchedPayment = self::findCashfreePaymentMatchingSavedIntent($payments, $cfPaymentId, $expectedAmount, $expectedCurrency);
        if (empty($matchedPayment['success']) || !is_array($matchedPayment['payment'] ?? null)) {
            return [
                'success' => false,
                'verified' => false,
                'error' => $matchedPayment['error'] ?? 'Cashfree payment not confirmed as SUCCESS.'
            ];
        }

        $payment = $matchedPayment['payment'];
        $paymentId = (string)$payment['cf_payment_id'];
        $amount = (float)$matchedPayment['amount'];
        $currency = (string)$payment['payment_currency'];
        if (!self::verifyStoredCapture($orderNumber, 'cashfree', $lookupOrderId, $amount, $currency)
            && !self::verifyStoredDuplicateCapture($orderNumber, 'cashfree', $lookupOrderId, $amount, $currency)) {
            return [
                'success' => false,
                'verified' => false,
                'error' => 'Cashfree payment does not match the saved order.'
            ];
        }

        return [
            'success' => true,
            'verified' => true,
            'cf_payment_id' => $paymentId,
            'payment_amount' => $amount,
            'payment_currency' => strtoupper(trim($currency)),
            'cf_order_id' => $lookupOrderId
        ];
    }

    /**
     * Create Cashfree Order
     */
    public static function createCashfreeOrder(string $orderNumber, float $amount, string $customerPhone, string $customerName = 'Customer', string $customerEmail = 'customer@dtbrands.com', string $gatewayOrderId = ''): array
    {
        $cfGate = self::getGateway('cashfree');
        $cfg = $cfGate['config'] ?? [];

        $appId = trim((string)($cfg['app_id'] ?? (getenv('CASHFREE_APP_ID') ?: '')));
        $secretKey = trim((string)($cfg['secret_key'] ?? (getenv('CASHFREE_SECRET_KEY') ?: '')));
        $isTest = !empty($cfGate['is_test_mode']);

        if (empty($appId) || empty($secretKey) || !function_exists('curl_init')) {
            return [
                'success' => false,
                'error' => 'Cashfree API credentials or HTTP client are not configured.',
                'configuration_error' => true
            ];
        }

        $baseUrl = $isTest ? 'https://sandbox.cashfree.com/pg' : 'https://api.cashfree.com/pg';
        $payload = [
            'order_id'       => $gatewayOrderId !== '' ? $gatewayOrderId : self::newCashfreeOrderId($orderNumber),
            'order_amount'   => (float)number_format($amount, 2, '.', ''),
            'order_currency' => 'INR',
            'customer_details' => [
                'customer_id'    => 'CUST_' . preg_replace('/[^0-9]/', '', $customerPhone ?: '0000000000'),
                'customer_name'  => $customerName ?: 'Customer',
                'customer_phone' => preg_replace('/[^0-9]/', '', $customerPhone ?: '9999999999'),
                'customer_email' => $customerEmail ?: 'guest@jaihanumantex.in'
            ],
            'order_meta' => [
                'return_url' => 'https://jaihanumantex.in/checkout.php?status=success&cashfree_order_id={order_id}&app_order_number=' . rawurlencode($orderNumber)
            ]
        ];

        $ch = curl_init($baseUrl . '/orders');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-client-id: ' . $appId,
                'x-client-secret: ' . $secretKey,
                'x-api-version: 2023-08-01',
                'x-idempotency-key: ' . self::cashfreeIdempotencyKey($payload['order_id'])
            ],
            CURLOPT_TIMEOUT        => 15
        ]);

        $res = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode((string)$res, true) ?: [];

        if ($httpCode >= 200 && $httpCode < 300 && !empty($json['payment_session_id'])
            && hash_equals((string)$payload['order_id'], (string)($json['order_id'] ?? ''))) {
            return [
                'success'            => true,
                'payment_session_id' => $json['payment_session_id'],
                'cf_order_id'        => $json['order_id'] ?? '',
                'environment'        => $isTest ? 'sandbox' : 'production'
            ];
        }

        return [
            'success' => false,
            'error' => $json['message'] ?? 'Failed to initialize Cashfree payment session.',
            'http_status' => (int)$httpCode,
            'ambiguous' => $res === false || (int)$httpCode >= 500 || (int)$httpCode === 409
        ];
    }

    /** Cashfree order IDs are limited to 45 safe characters and must be unique per attempt. */
    public static function newCashfreeOrderId(string $orderNumber): string
    {
        return 'dt_' . substr(hash('sha256', trim($orderNumber)), 0, 18) . '_' . bin2hex(random_bytes(10));
    }

    /** Derive one valid Cashfree idempotency UUID for each saved provider order ID. */
    public static function cashfreeIdempotencyKey(string $gatewayOrderId): string
    {
        $hex = substr(hash('sha256', 'cashfree-order:' . trim($gatewayOrderId)), 0, 32);
        $hex[12] = '5';
        $hex[16] = dechex((hexdec($hex[16]) & 0x03) | 0x08);
        return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
    }

    /** Fetch an existing Cashfree order to safely resume or retire a saved attempt. */
    public static function fetchCashfreeOrder(string $gatewayOrderId): array
    {
        $gate = self::getGateway('cashfree');
        $cfg = $gate['config'] ?? [];
        $appId = trim((string)($cfg['app_id'] ?? (getenv('CASHFREE_APP_ID') ?: '')));
        $secretKey = trim((string)($cfg['secret_key'] ?? (getenv('CASHFREE_SECRET_KEY') ?: '')));
        $gatewayOrderId = trim($gatewayOrderId);
        if ($appId === '' || $secretKey === '' || $gatewayOrderId === '' || !function_exists('curl_init')) {
            return ['success' => false, 'error' => 'Cashfree order lookup is unavailable.'];
        }

        $isTest = !empty($gate['is_test_mode']);
        $baseUrl = $isTest ? 'https://sandbox.cashfree.com/pg' : 'https://api.cashfree.com/pg';
        $ch = curl_init($baseUrl . '/orders/' . rawurlencode($gatewayOrderId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'x-client-id: ' . $appId,
                'x-client-secret: ' . $secretKey,
                'x-api-version: 2023-08-01'
            ],
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);
        if ($response === false || $httpCode < 200 || $httpCode >= 300) {
            error_log('Cashfree order lookup failed: ' . ($curlError !== '' ? $curlError : 'HTTP ' . $httpCode));
            return ['success' => false, 'http_status' => $httpCode, 'error' => 'Cashfree order status could not be verified.'];
        }

        $json = json_decode((string)$response, true);
        if (!is_array($json) || !hash_equals($gatewayOrderId, (string)($json['order_id'] ?? ''))) {
            return ['success' => false, 'error' => 'Cashfree returned an invalid order response.'];
        }

        return [
            'success' => true,
            'cf_order_id' => (string)$json['order_id'],
            'payment_session_id' => (string)($json['payment_session_id'] ?? ''),
            'order_amount' => (float)($json['order_amount'] ?? 0),
            'order_currency' => strtoupper((string)($json['order_currency'] ?? '')),
            'order_status' => strtoupper((string)($json['order_status'] ?? '')),
            'environment' => $isTest ? 'sandbox' : 'production'
        ];
    }

    /**
     * Record payment transaction in audit log
     */
    public static function recordTransaction(array $data): int
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return 1;
        }

        $ownsTransaction = false;
        try {
            $eventId = trim((string)($data['gateway_event_id'] ?? ''));
            $gateway = strtolower(trim((string)($data['gateway'] ?? 'direct_upi')));
            $paymentId = trim((string)($data['gateway_payment_id'] ?? ''));
            $incomingStatus = strtolower(trim((string)($data['status'] ?? 'pending')));

            // A provider can emit different events for one captured payment
            // (for example Razorpay payment.captured and order.paid). Serialize
            // captures on their order row, then reuse the existing transaction
            // only when its order, amount and currency all agree. The webhook
            // event ledger still records each distinct provider event.
            if ($incomingStatus === 'captured' && $paymentId !== '') {
                $ownsTransaction = !$db->inTransaction();
                if ($ownsTransaction) $db->beginTransaction();

                $orderNumber = trim((string)($data['order_number'] ?? ''));
                if ($orderNumber !== '') {
                    $lockClause = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                    $orderLock = $db->prepare('SELECT id FROM orders WHERE order_number = ? LIMIT 1' . $lockClause);
                    $orderLock->execute([$orderNumber]);
                    $orderLock->fetchColumn();
                }

                $captureLookup = $db->prepare(
                    "SELECT id, order_number, amount, currency, gateway_order_id FROM payment_transactions WHERE gateway = ? AND gateway_payment_id = ? AND status = 'captured' ORDER BY id ASC LIMIT 1"
                );
                $captureLookup->execute([$gateway, $paymentId]);
                $existingCapture = $captureLookup->fetch(PDO::FETCH_ASSOC);
                if ($existingCapture) {
                    $existingGatewayOrderId = trim((string)($existingCapture['gateway_order_id'] ?? ''));
                    $incomingGatewayOrderId = trim((string)($data['gateway_order_id'] ?? ''));
                    $sameCapture = (string)$existingCapture['order_number'] === $orderNumber
                        && (int)round((float)$existingCapture['amount'] * 100) === (int)round((float)($data['amount'] ?? 0) * 100)
                        && strtoupper((string)$existingCapture['currency']) === strtoupper((string)($data['currency'] ?? 'INR'))
                        && ($existingGatewayOrderId === '' || $incomingGatewayOrderId === '' || hash_equals($existingGatewayOrderId, $incomingGatewayOrderId));
                    if (!$sameCapture) {
                        if ($ownsTransaction && $db->inTransaction()) $db->rollBack();
                        return 0;
                    }
                    if ($ownsTransaction && $db->inTransaction()) $db->commit();
                    return (int)$existingCapture['id'];
                }
            }

            $hasEventId = false;
            $hasFailureReason = false;
            try {
                if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                    $ptInfo = $db->query("PRAGMA table_info(`payment_transactions`)")->fetchAll(PDO::FETCH_ASSOC);
                    $names = array_column($ptInfo, 'name');
                    $hasEventId = in_array('gateway_event_id', $names, true);
                    $hasFailureReason = in_array('failure_reason', $names, true);
                } else {
                    $c1 = $db->query("SHOW COLUMNS FROM `payment_transactions` LIKE 'gateway_event_id'");
                    $hasEventId = ($c1 && $c1->fetch());
                    $c2 = $db->query("SHOW COLUMNS FROM `payment_transactions` LIKE 'failure_reason'");
                    $hasFailureReason = ($c2 && $c2->fetch());
                }
            } catch (\Throwable $pe) {}

            if ($hasEventId && $eventId !== '') {
                $existing = $db->prepare('SELECT id FROM payment_transactions WHERE gateway = ? AND gateway_event_id = ? ORDER BY id DESC LIMIT 1');
                $existing->execute([$gateway, $eventId]);
                $existingId = (int)$existing->fetchColumn();
                if ($existingId > 0) {
                    $updates = ['status = ?', 'amount = ?', 'currency = ?', 'gateway_order_id = ?', 'gateway_payment_id = ?', 'webhook_payload = ?', 'notes = ?'];
                    $updateParams = [
                        $data['status'] ?? 'pending',
                        (float)($data['amount'] ?? 0),
                        $data['currency'] ?? 'INR',
                        $data['gateway_order_id'] ?? null,
                        $data['gateway_payment_id'] ?? null,
                        isset($data['webhook_payload']) ? (is_array($data['webhook_payload']) ? json_encode($data['webhook_payload']) : (string)$data['webhook_payload']) : null,
                        $data['notes'] ?? null,
                    ];
                    if ($hasFailureReason) {
                        $updates[] = 'failure_reason = ?';
                        $updateParams[] = $data['failure_reason'] ?? null;
                    }
                    $updateParams[] = $existingId;
                    $update = $db->prepare('UPDATE payment_transactions SET ' . implode(', ', $updates) . ' WHERE id = ?');
                    $updated = $update->execute($updateParams);
                    if ($ownsTransaction && $db->inTransaction()) $db->commit();
                    return $updated ? $existingId : 0;
                }
            }

            $extraCols = "";
            $extraVals = "";
            $params = [
                ':order_id'           => $data['order_id'] ?? null,
                ':order_number'       => $data['order_number'] ?? 'ORD-0',
                ':customer_id'        => $data['customer_id'] ?? null,
                ':customer_name'      => $data['customer_name'] ?? null,
                ':customer_phone'     => $data['customer_phone'] ?? null,
                ':gateway'            => $data['gateway'] ?? 'direct_upi',
                ':payment_method'     => $data['payment_method'] ?? 'upi',
                ':amount'             => (float)($data['amount'] ?? 0.00),
                ':currency'           => $data['currency'] ?? 'INR',
                ':status'             => $data['status'] ?? 'pending',
                ':gateway_order_id'   => $data['gateway_order_id'] ?? null,
                ':gateway_payment_id' => $data['gateway_payment_id'] ?? null,
                ':gateway_signature'  => $data['gateway_signature'] ?? null,
                ':utr_reference'      => $data['utr_reference'] ?? null,
                ':webhook_payload'    => isset($data['webhook_payload']) ? (is_array($data['webhook_payload']) ? json_encode($data['webhook_payload']) : (string)$data['webhook_payload']) : null,
                ':notes'              => $data['notes'] ?? null
            ];

            if ($hasEventId) {
                $extraCols .= ", `gateway_event_id`";
                $extraVals .= ", :gateway_event_id";
                $params[':gateway_event_id'] = $data['gateway_event_id'] ?? null;
            }
            if ($hasFailureReason) {
                $extraCols .= ", `failure_reason`";
                $extraVals .= ", :failure_reason";
                $params[':failure_reason'] = $data['failure_reason'] ?? null;
            }

            $stmt = $db->prepare("
                INSERT INTO `payment_transactions` (
                    `order_id`, `order_number`, `customer_id`, `customer_name`, `customer_phone`,
                    `gateway`, `payment_method`, `amount`, `currency`, `status`,
                    `gateway_order_id`, `gateway_payment_id`, `gateway_signature`,
                    `utr_reference`, `webhook_payload`, `notes` {$extraCols}
                ) VALUES (
                    :order_id, :order_number, :customer_id, :customer_name, :customer_phone,
                    :gateway, :payment_method, :amount, :currency, :status,
                    :gateway_order_id, :gateway_payment_id, :gateway_signature,
                    :utr_reference, :webhook_payload, :notes {$extraVals}
                )
            ");

            $stmt->execute($params);
            $transactionId = (int)$db->lastInsertId();
            if ($ownsTransaction && $db->inTransaction()) $db->commit();
            return $transactionId;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $db->inTransaction()) {
                try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
            }
            error_log("PaymentManager::recordTransaction error: " . $e->getMessage());
            return 0;
        }
    }

    /**
     * Verify a gateway capture against the persisted order total and the
     * gateway order created for that order. Client or webhook payload values
     * never establish the expected amount.
     */
    public static function verifyStoredCapture(string $orderNumber, string $gateway, string $gatewayOrderId, float $capturedAmount, string $currency = 'INR'): bool
    {
        $orderNumber = trim($orderNumber);
        $gateway = strtolower(trim($gateway));
        $gatewayOrderId = trim($gatewayOrderId);
        if ($orderNumber === '' || $gatewayOrderId === '' || strtoupper(trim($currency)) !== 'INR' || $capturedAmount <= 0) {
            return false;
        }

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) return false;

        try {
            $orderStmt = $db->prepare('SELECT total_amount, payment_status FROM orders WHERE order_number = ? LIMIT 1');
            $orderStmt->execute([$orderNumber]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
            if (!$order || !in_array(strtolower((string)$order['payment_status']), ['pending', 'paid'], true)) return false;

            $txStmt = $db->prepare("SELECT amount, currency FROM payment_transactions WHERE order_number = ? AND gateway = ? AND gateway_order_id = ? ORDER BY id DESC");
            $txStmt->execute([$orderNumber, $gateway, $gatewayOrderId]);
            $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);
            if ($transactions === []) return false;

            $expectedPaise = (int)round((float)$order['total_amount'] * 100);
            $capturedPaise = (int)round($capturedAmount * 100);
            $savedOrderAttemptExists = false;
            foreach ($transactions as $transaction) {
                if (strtoupper((string)($transaction['currency'] ?? 'INR')) !== 'INR') continue;
                if ((int)round((float)$transaction['amount'] * 100) === $expectedPaise) {
                    $savedOrderAttemptExists = true;
                    break;
                }
            }
            return $expectedPaise > 0 && $savedOrderAttemptExists && $capturedPaise === $expectedPaise;
        } catch (\Throwable $e) {
            error_log('Stored payment capture verification failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Verify a second provider capture against its exact saved gateway attempt.
     * This deliberately applies only after the order is already paid: it allows
     * reconciliation when the order total changed between payment attempts,
     * without allowing an old amount to settle an unpaid order.
     */
    public static function verifyStoredDuplicateCapture(string $orderNumber, string $gateway, string $gatewayOrderId, float $capturedAmount, string $currency = 'INR'): bool
    {
        $orderNumber = trim($orderNumber);
        $gateway = strtolower(trim($gateway));
        $gatewayOrderId = trim($gatewayOrderId);
        if ($orderNumber === '' || $gatewayOrderId === ''
            || !in_array($gateway, ['razorpay', 'cashfree'], true)
            || strtoupper(trim($currency)) !== 'INR'
            || !is_finite($capturedAmount) || $capturedAmount <= 0) {
            return false;
        }

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) return false;

        try {
            $orderStmt = $db->prepare("SELECT payment_status FROM orders WHERE order_number = ? LIMIT 1");
            $orderStmt->execute([$orderNumber]);
            if (strtolower((string)$orderStmt->fetchColumn()) !== 'paid') return false;

            $txStmt = $db->prepare("SELECT amount, currency FROM payment_transactions WHERE order_number = ? AND gateway = ? AND gateway_order_id = ? ORDER BY id DESC LIMIT 1");
            $txStmt->execute([$orderNumber, $gateway, $gatewayOrderId]);
            $transaction = $txStmt->fetch(PDO::FETCH_ASSOC);
            if (!$transaction || strtoupper((string)($transaction['currency'] ?? 'INR')) !== 'INR') return false;

            $ledgerPaise = (int)round((float)$transaction['amount'] * 100);
            $capturedPaise = (int)round($capturedAmount * 100);
            return $ledgerPaise > 0 && $ledgerPaise === $capturedPaise;
        } catch (\Throwable $e) {
            error_log('Stored duplicate payment capture verification failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Durably persist a provider-verified capture, then reconcile order state.
     * Capture evidence commits before the separately atomic order/inventory
     * settlement so an inventory failure can never erase externally captured
     * funds. A second payment ID on one provider order gets its own ledger row.
     *
     * @return array{success: bool, capture_recorded?: bool, reconciliation_required?: bool, already_paid?: bool, duplicate_capture?: bool, refund_review_required?: bool}
     */
    public static function commitVerifiedCapture(
        string $orderNumber,
        string $gateway,
        string $gatewayOrderId,
        string $paymentId,
        float $capturedAmount,
        string $currency = 'INR',
        ?string $signature = null
    ): array {
        $orderNumber = trim($orderNumber);
        $gateway = strtolower(trim($gateway));
        $gatewayOrderId = trim($gatewayOrderId);
        $paymentId = trim($paymentId);
        $currency = strtoupper(trim($currency));
        if ($orderNumber === '' || !in_array($gateway, ['razorpay', 'cashfree'], true)
            || $gatewayOrderId === '' || $paymentId === '' || $currency !== 'INR'
            || !is_finite($capturedAmount) || $capturedAmount <= 0) {
            return ['success' => false];
        }

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) return ['success' => false];

        // A caller-owned transaction cannot be committed independently. Do not
        // claim durable capture evidence when an outer rollback could erase it.
        if ($db->inTransaction()) return ['success' => false];

        try {
            $db->beginTransaction();
            $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
            $orderStmt = $db->prepare('SELECT payment_status, payment_gateway, gateway_payment_id FROM orders WHERE order_number = ? LIMIT 1' . $lock);
            $orderStmt->execute([$orderNumber]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) throw new \RuntimeException('Saved order was not found.');

            $orderStatus = strtolower((string)($order['payment_status'] ?? ''));
            if (!in_array($orderStatus, ['pending', 'paid'], true)) {
                throw new \RuntimeException('Saved order is not awaiting payment or already paid.');
            }
            $attemptStmt = $db->prepare('SELECT * FROM payment_transactions WHERE order_number = ? AND gateway = ? AND gateway_order_id = ? ORDER BY id DESC LIMIT 1' . $lock);
            $attemptStmt->execute([$orderNumber, $gateway, $gatewayOrderId]);
            $attempt = $attemptStmt->fetch(PDO::FETCH_ASSOC);
            if (!$attempt || strtoupper((string)($attempt['currency'] ?? 'INR')) !== $currency
                || (int)round((float)($attempt['amount'] ?? 0) * 100) !== (int)round($capturedAmount * 100)) {
                throw new \RuntimeException('Verified capture does not match its saved gateway attempt.');
            }

            $captureStmt = $db->prepare("SELECT id, order_number, gateway_order_id, amount, currency FROM payment_transactions WHERE gateway = ? AND gateway_payment_id = ? AND status = 'captured' ORDER BY id ASC LIMIT 1" . $lock);
            $captureStmt->execute([$gateway, $paymentId]);
            $existingCapture = $captureStmt->fetch(PDO::FETCH_ASSOC);
            if ($existingCapture) {
                $sameCapture = (string)$existingCapture['order_number'] === $orderNumber
                    && (string)($existingCapture['gateway_order_id'] ?? '') === $gatewayOrderId
                    && strtoupper((string)($existingCapture['currency'] ?? 'INR')) === $currency
                    && (int)round((float)$existingCapture['amount'] * 100) === (int)round($capturedAmount * 100);
                if (!$sameCapture) throw new \RuntimeException('Provider payment ID is already assigned to a different capture.');
            } else {
                $attemptPaymentId = trim((string)($attempt['gateway_payment_id'] ?? ''));
                $attemptStatus = strtolower((string)($attempt['status'] ?? ''));
                if ($attemptPaymentId === '' || hash_equals($attemptPaymentId, $paymentId)) {
                    $update = $db->prepare("UPDATE payment_transactions SET status = 'captured', gateway_payment_id = ?, gateway_signature = ?, updated_at = NOW() WHERE id = ?");
                    $update->execute([$paymentId, $gateway === 'razorpay' ? (string)$signature : (string)($attempt['gateway_signature'] ?? ''), (int)$attempt['id']]);
                } elseif ($attemptStatus !== 'captured' || !hash_equals($attemptPaymentId, $paymentId)) {
                    $newCaptureId = self::recordTransaction([
                        'order_id' => $attempt['order_id'] ?? null,
                        'order_number' => $orderNumber,
                        'customer_id' => $attempt['customer_id'] ?? null,
                        'customer_name' => $attempt['customer_name'] ?? null,
                        'customer_phone' => $attempt['customer_phone'] ?? null,
                        'gateway' => $gateway,
                        'payment_method' => $attempt['payment_method'] ?? $gateway,
                        'amount' => $capturedAmount,
                        'currency' => $currency,
                        'status' => 'captured',
                        'gateway_order_id' => $gatewayOrderId,
                        'gateway_payment_id' => $paymentId,
                        'gateway_signature' => $gateway === 'razorpay' ? (string)$signature : null,
                        'notes' => 'Additional provider capture recorded for refund review'
                    ]);
                    if ($newCaptureId <= 0) throw new \RuntimeException('Additional captured payment could not be recorded.');
                }
            }

            $alreadyPaid = $orderStatus === 'paid';
            $samePrimaryCapture = strtolower(trim((string)($order['payment_gateway'] ?? ''))) === $gateway
                && trim((string)($order['gateway_payment_id'] ?? '')) !== ''
                && hash_equals(trim((string)$order['gateway_payment_id']), $paymentId);
            $duplicateCapture = $alreadyPaid && !$samePrimaryCapture;
            if ($db->inTransaction()) $db->commit();

            // Capture evidence is now durable. Keep the order and its inventory
            // changes in markOrderPaidAndAdjustStock's separate transaction.
            try {
                $settled = self::markOrderPaidAndAdjustStock($orderNumber, $gateway, $paymentId);
            } catch (\Throwable $settlementError) {
                $settled = false;
                error_log('Verified payment settlement failed after durable capture: ' . $settlementError->getMessage());
            }

            return [
                'success' => true,
                'capture_recorded' => true,
                'reconciliation_required' => !$settled,
                'already_paid' => $alreadyPaid,
                'duplicate_capture' => $duplicateCapture,
                'refund_review_required' => $duplicateCapture
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
            }
            error_log('Verified payment capture commit failed: ' . $e->getMessage());
            return ['success' => false];
        }
    }

    /** Treat any persisted fulfillment status column as authoritative cancellation evidence. */
    public static function isCancelledOrderRow(array $order): bool
    {
        foreach (['fulfillment_status', 'order_status', 'status'] as $statusColumn) {
            if (strtolower(trim((string)($order[$statusColumn] ?? ''))) === 'cancelled') return true;
        }
        return false;
    }

    /**
     * Mark Order as Paid & Decrement Stock in Database (Audit Safeguard)
     */
    public static function markOrderPaidAndAdjustStock(string $orderNumber, string $gateway, string $paymentRef = '', array $extraData = []): bool
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return true;
        }

        $ownsTransaction = false;
        try {
            $driver = $db->getAttribute(PDO::ATTR_DRIVER_NAME);
            if (!$db->inTransaction()) {
                $db->beginTransaction();
                $ownsTransaction = true;
            }
            // Idempotency check (Section 23 & 34: Safe against duplicate callbacks)
            $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
            $stmtCheck = $db->prepare("SELECT * FROM `orders` WHERE `order_number` = :ord LIMIT 1{$lockClause}");
            $stmtCheck->execute([':ord' => $orderNumber]);
            $currentOrder = $stmtCheck->fetch(PDO::FETCH_ASSOC);
            $currentStatus = $currentOrder['payment_status'] ?? false;

            if ($currentStatus === false) {
                if ($ownsTransaction) $db->rollBack();
                return false;
            }
            if (strtolower((string)$currentStatus) === 'paid') {
                $existingGateway = strtolower(trim((string)($currentOrder['payment_gateway'] ?? '')));
                $existingPaymentRef = trim((string)($currentOrder['gateway_payment_id'] ?? ''));
                $incomingPaymentRef = trim($paymentRef);
                if ($existingGateway !== strtolower(trim($gateway))
                    || $existingPaymentRef === ''
                    || $incomingPaymentRef === ''
                    || !hash_equals($existingPaymentRef, $incomingPaymentRef)) {
                    $duplicateNote = '[duplicate_payment_capture_refund_required]';
                    if (!str_contains((string)($currentOrder['notes'] ?? ''), $duplicateNote)) {
                        $notesSql = $driver === 'sqlite'
                            ? "COALESCE(`notes`, '') || ' {$duplicateNote}'"
                            : "CONCAT(COALESCE(`notes`, ''), ' {$duplicateNote}')";
                        $noteUpdate = $db->prepare("UPDATE `orders` SET `notes` = {$notesSql} WHERE `order_number` = :ord");
                        $noteUpdate->execute([':ord' => $orderNumber]);
                    }
                }
                if ($ownsTransaction) $db->commit();
                return true;
            }

            $cancelledAfterReservation = self::isCancelledOrderRow($currentOrder);

            // 1. Update Order Table
            $stmtOrder = $db->prepare("
                UPDATE `orders` 
                SET `payment_status` = 'paid', 
                    `payment_gateway` = :gateway, 
                    `gateway_payment_id` = :pid,
                    `updated_at` = NOW()
                WHERE `order_number` = :ord
            ");
            $stmtOrder->execute([
                ':gateway' => $gateway,
                ':pid'     => $paymentRef,
                ':ord'     => $orderNumber
            ]);

            if ($cancelledAfterReservation) {
                // A gateway may report a capture after an unpaid order was
                // cancelled and stock released. Record the real payment, keep
                // fulfillment cancelled, and flag it for refund reconciliation.
                try {
                    $noteAppend = $driver === 'sqlite'
                        ? "COALESCE(`notes`, '') || ' [late_payment_after_cancel_refund_required]'"
                        : "CONCAT(COALESCE(`notes`, ''), ' [late_payment_after_cancel_refund_required]')";
                    $db->prepare("UPDATE `orders` SET `notes` = {$noteAppend} WHERE `order_number` = :ord")
                        ->execute([':ord' => $orderNumber]);
                } catch (\Throwable $noteError) {
                    error_log('Late cancelled-order payment note could not be saved: ' . $noteError->getMessage());
                }
                if ($ownsTransaction) $db->commit();
                return true;
            }

            // 2. Fetch order items to decrement inventory stock safely (if not already reserved)
            $alreadyDecremented = false;
            try {
                $checkNotes = $db->prepare("SELECT notes, stock_decremented FROM `orders` WHERE `order_number` = :ord LIMIT 1");
                $checkNotes->execute([':ord' => $orderNumber]);
                $orderRow = $checkNotes->fetch(PDO::FETCH_ASSOC);
                if ($orderRow) {
                    if (!empty($orderRow['stock_decremented']) || (isset($orderRow['notes']) && strpos((string)$orderRow['notes'], '[stock_reserved]') !== false)) {
                        $alreadyDecremented = true;
                    }
                }
            } catch (\Throwable $ne) {
                // Fallback to notes query if stock_decremented column is not yet present
                try {
                    $fallbackNotes = $db->prepare("SELECT notes FROM `orders` WHERE `order_number` = :ord LIMIT 1");
                    $fallbackNotes->execute([':ord' => $orderNumber]);
                    $orderNotes = (string)$fallbackNotes->fetchColumn();
                    if (strpos($orderNotes, '[stock_reserved]') !== false) {
                        $alreadyDecremented = true;
                    }
                } catch (\Throwable $fe) {}
            }

            if (!$alreadyDecremented) {
                $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
                $hasVarIdCol = true;
                try {
                    if ($isSqlite) {
                        $oiInfo = $db->query("PRAGMA table_info(`order_items`)")->fetchAll(PDO::FETCH_ASSOC);
                        $hasVarIdCol = in_array('variant_id', array_column($oiInfo, 'name'), true);
                    } else {
                        $checkOi = $db->query("SHOW COLUMNS FROM `order_items` LIKE 'variant_id'");
                        $hasVarIdCol = ($checkOi && $checkOi->fetch());
                    }
                } catch (\Throwable $oe) {
                    $hasVarIdCol = false;
                }

                $selectCols = $hasVarIdCol ? "`product_id`, `quantity`, `variant_id`" : "`product_id`, `quantity`";
                $stmtItems = $db->prepare("
                    SELECT {$selectCols} 
                    FROM `order_items` 
                    WHERE `order_id` = (SELECT `id` FROM `orders` WHERE `order_number` = :ord LIMIT 1)
                ");
                $stmtItems->execute([':ord' => $orderNumber]);
                $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

                if (empty($items)) {
                    throw new \RuntimeException("Order {$orderNumber} has no line items to reconcile against inventory.");
                }

                    $col = 'stock_qty';
                    try {
                        if ($isSqlite) {
                            $pInfo = $db->query("PRAGMA table_info(`products`)")->fetchAll(PDO::FETCH_ASSOC);
                            $colNames = array_column($pInfo, 'name');
                            if (in_array('stock_qty', $colNames, true)) {
                                $col = 'stock_qty';
                            } elseif (in_array('stock', $colNames, true)) {
                                $col = 'stock';
                            }
                        } else {
                            $check = $db->query("SHOW COLUMNS FROM `products` LIKE 'stock_qty'");
                            if ($check && !$check->fetch()) {
                                $col = 'stock';
                            }
                        }
                    } catch (\Throwable $te) {
                        $col = 'stock_qty';
                    }

                    $safeStockExpr = $isSqlite ? "MAX(0, `{$col}` - :qty_dec)" : "GREATEST(0, `{$col}` - :qty_dec)";
                    $stmtDec = $db->prepare("
                        UPDATE `products` 
                        SET `{$col}` = {$safeStockExpr}
                        WHERE `id` = :pid AND `{$col}` >= :qty_chk
                    ");

                    $safeVarStockExpr = $isSqlite ? "MAX(0, `stock_qty` - :qty_dec)" : "GREATEST(0, `stock_qty` - :qty_dec)";
                    $stmtDecVar = null;
                    try {
                        $stmtDecVar = $db->prepare("
                            UPDATE `product_variants` 
                            SET `stock_qty` = {$safeVarStockExpr}
                            WHERE `id` = :vid AND `stock_qty` >= :qty_chk
                        ");
                    } catch (\Throwable $ve) {}

                    foreach ($items as $item) {
                        $pid = (int)($item['product_id'] ?? 0);
                        $qty = (int)($item['quantity'] ?? 1);
                        $vid = (int)($item['variant_id'] ?? 0);
                        if ($pid <= 0 || $qty <= 0) {
                            throw new \RuntimeException("Order {$orderNumber} contains an invalid inventory line item.");
                        }
                        $stmtDec->execute([':qty_dec' => $qty, ':qty_chk' => $qty, ':pid' => $pid]);
                        if ($stmtDec->rowCount() !== 1) {
                            throw new \RuntimeException("Inventory stock could not be decremented for product #{$pid}.");
                        }

                        // Log to inventory_ledger
                        try {
                            $nowSql = $isSqlite ? "datetime('now')" : "NOW()";
                            $db->prepare("
                                INSERT INTO `inventory_ledger`
                                (`product_id`, `variant_id`, `sku`, `movement_type`, `previous_qty`, `adjustment_qty`, `new_qty`, `reason`, `reference_id`, `operator`, `created_at`)
                                SELECT `id`, :vid, `sku`, 'order_deduction', `{$col}` + :qty_prev, :qty_adj, `{$col}`, :reason, :ref, 'System/PaymentManager', {$nowSql}
                                FROM `products` WHERE `id` = :pid LIMIT 1
                            ")->execute([
                                ':vid' => $vid > 0 ? $vid : null,
                                ':qty_prev' => $qty,
                                ':qty_adj' => -$qty,
                                ':reason' => "Order #{$orderNumber} verified payment ({$gateway})",
                                ':ref' => $orderNumber,
                                ':pid' => $pid
                            ]);
                        } catch (\Throwable $le) {
                            // Stock changes and the movement ledger are one
                            // financial/inventory operation. Do not report a
                            // successful capture reconciliation if its audit
                            // row could not be written; the surrounding
                            // transaction will roll back the order and stock.
                            throw new \RuntimeException('Inventory movement could not be recorded.', 0, $le);
                        }
                        if ($vid > 0) {
                            if ($stmtDecVar === null) {
                                throw new \RuntimeException("Variant inventory could not be accessed for variant #{$vid}.");
                            }
                            $stmtDecVar->execute([':qty_dec' => $qty, ':qty_chk' => $qty, ':vid' => $vid]);
                            if ($stmtDecVar->rowCount() !== 1) {
                                throw new \RuntimeException("Inventory stock could not be decremented for variant #{$vid}.");
                            }
                        }
                    }

                    // Mark as stock decremented & reserved to prevent any future duplicate decrement
                    try {
                        $updNoteSql = $isSqlite
                            ? "UPDATE `orders` SET `stock_decremented` = 1, `notes` = COALESCE(`notes`, '') || ' [stock_reserved]' WHERE `order_number` = :ord"
                            : "UPDATE `orders` SET `stock_decremented` = 1, `notes` = CASE WHEN `notes` IS NULL OR `notes` = '' THEN '[stock_reserved]' ELSE CONCAT(`notes`, ' [stock_reserved]') END WHERE `order_number` = :ord";
                        $db->prepare($updNoteSql)->execute([':ord' => $orderNumber]);
                    } catch (\Throwable $noteEx) {
                        try {
                            $db->prepare("UPDATE `orders` SET `notes` = CONCAT(COALESCE(`notes`, ''), ' [stock_reserved]') WHERE `order_number` = :ord")->execute([':ord' => $orderNumber]);
                        } catch (\Throwable $fEx) {}
                    }
            }

            if ($ownsTransaction) $db->commit();
            return true;
        } catch (\Throwable $e) {
            if ($ownsTransaction && $db->inTransaction()) {
                try { $db->rollBack(); } catch (\Throwable $rollbackError) {}
            }
            error_log("PaymentManager::markOrderPaidAndAdjustStock error: " . $e->getMessage());
            return false;
        }
    }

    private static function gatewayConfigKeys(): array
    {
        return [
            'direct_upi' => ['upi_vpa', 'upi_name', 'mcc', 'auto_open_app', 'dynamic_qr'],
            'razorpay' => ['key_id', 'key_secret', 'webhook_secret', 'theme_color'],
            'cashfree' => ['app_id', 'secret_key', 'webhook_secret', 'theme_color'],
            'cod' => ['handling_fee', 'min_order', 'max_order'],
            'whatsapp_pay' => ['phone', 'auto_upi_link', 'welcome_msg']
        ];
    }

    /** Validate gateway fields before attempting persistent storage. */
    public static function isGatewayConfigValid(string $gatewayKey, array $data): bool
    {
        $configKeys = self::gatewayConfigKeys();
        if (!isset($configKeys[$gatewayKey])) {
            return false;
        }
        if (array_key_exists('config', $data) && !is_array($data['config'])) {
            return false;
        }
        foreach (['is_active', 'is_test_mode', 'is_recommended'] as $flagKey) {
            if (array_key_exists($flagKey, $data) && !in_array($data[$flagKey], [0, 1, '0', '1'], true)) {
                return false;
            }
        }
        $submittedConfig = is_array($data['config'] ?? null) ? $data['config'] : [];
        foreach ($submittedConfig as $configKey => $value) {
            if (!in_array($configKey, $configKeys[$gatewayKey], true) || !is_scalar($value)) {
                return false;
            }
            $textValue = trim((string)$value);
            if (strlen($textValue) > 4096) return false;
            if (in_array($configKey, ['handling_fee', 'min_order', 'max_order'], true) && $textValue !== '') {
                $amount = (is_int($value) || is_float($value) || is_string($value)) ? (float)$value : INF;
                $validText = !is_string($value) || preg_match('/^[0-9]{1,8}(?:\\.[0-9]{1,2})?$/D', $textValue) === 1;
                if (!$validText || !is_finite($amount) || $amount < 0 || $amount > 10000000
                    || round($amount, 2) !== $amount) {
                    return false;
                }
            }
            if ($configKey === 'theme_color' && $textValue !== '' && !preg_match('/^#[0-9A-Fa-f]{6}$/', $textValue)) return false;
            if ($configKey === 'mcc' && $textValue !== '' && !preg_match('/^\d{4}$/', $textValue)) return false;
            if ($configKey === 'phone' && $textValue !== '' && !preg_match('/^\+?\d{10,15}$/', $textValue)) return false;
            if ($configKey === 'upi_vpa' && $textValue !== '' && !preg_match('/^[A-Za-z0-9._-]{2,256}@[A-Za-z0-9.-]{2,64}$/', $textValue)) return false;
        }
        foreach (['auto_open_app', 'dynamic_qr', 'auto_upi_link'] as $configFlag) {
            if (array_key_exists($configFlag, $submittedConfig) && !in_array($submittedConfig[$configFlag], [0, 1, '0', '1', false, true, ''], true)) {
                return false;
            }
        }
        if ($gatewayKey === 'cod') {
            $min = isset($submittedConfig['min_order']) && is_numeric($submittedConfig['min_order']) ? (float)$submittedConfig['min_order'] : null;
            $max = isset($submittedConfig['max_order']) && is_numeric($submittedConfig['max_order']) ? (float)$submittedConfig['max_order'] : null;
            if ($min !== null && $max !== null && $min > $max) return false;
        }

        return true;
    }

    /**
     * Save/Update Payment Gateway Settings from Admin Console
     */
    public static function saveGatewayConfig(string $gatewayKey, array $data): bool
    {
        $configKeys = self::gatewayConfigKeys();
        if (!self::isGatewayConfigValid($gatewayKey, $data)) return false;

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return false;
        }

        try {
            $existing = self::getGateway($gatewayKey);
            $name = $data['name'] ?? ($existing['name'] ?? ucfirst($gatewayKey));
            $desc = $data['description'] ?? ($existing['description'] ?? '');
            $isActive = isset($data['is_active']) ? (int)$data['is_active'] : (int)($existing['is_active'] ?? 1);
            $isTest = isset($data['is_test_mode']) ? (int)$data['is_test_mode'] : (int)($existing['is_test_mode'] ?? 0);
            $isRec = isset($data['is_recommended']) ? (int)$data['is_recommended'] : (int)($existing['is_recommended'] ?? 0);
            $sortOrder = isset($data['sort_order']) ? (int)$data['sort_order'] : (int)($existing['sort_order'] ?? 0);
            $existingConfig = is_array($existing['config'] ?? null) ? $existing['config'] : [];
            $submittedConfig = is_array($data['config'] ?? null) ? $data['config'] : [];
            $config = $existingConfig;
            $secretKeys = ['key_secret', 'secret_key', 'webhook_secret'];
            foreach ($configKeys[$gatewayKey] as $configKey) {
                if (!array_key_exists($configKey, $submittedConfig)) {
                    continue;
                }
                $value = $submittedConfig[$configKey];
                if (in_array($configKey, $secretKeys, true) && (!is_scalar($value) || trim((string)$value) === '')) {
                    continue;
                }
                if (is_scalar($value) || $value === null) {
                    $config[$configKey] = $value;
                }
            }

            if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $stmt = $db->prepare("
                    INSERT INTO `payment_gateways` (
                        `gateway_key`, `name`, `description`, `is_active`, `is_test_mode`, `is_recommended`, `config_json`, `sort_order`
                    ) VALUES (
                        :key, :name, :desc, :active, :test, :rec, :cfg, :sort
                    ) ON CONFLICT(`gateway_key`) DO UPDATE SET
                        `name` = excluded.`name`,
                        `description` = excluded.`description`,
                        `is_active` = excluded.`is_active`,
                        `is_test_mode` = excluded.`is_test_mode`,
                        `is_recommended` = excluded.`is_recommended`,
                        `config_json` = excluded.`config_json`,
                        `sort_order` = excluded.`sort_order`
                ");
            } else {
                $stmt = $db->prepare("
                    INSERT INTO `payment_gateways` (
                        `gateway_key`, `name`, `description`, `is_active`, `is_test_mode`, `is_recommended`, `config_json`, `sort_order`
                    ) VALUES (
                        :key, :name, :desc, :active, :test, :rec, :cfg, :sort
                    ) ON DUPLICATE KEY UPDATE
                        `name` = VALUES(`name`),
                        `description` = VALUES(`description`),
                        `is_active` = VALUES(`is_active`),
                        `is_test_mode` = VALUES(`is_test_mode`),
                        `is_recommended` = VALUES(`is_recommended`),
                        `config_json` = VALUES(`config_json`),
                        `sort_order` = VALUES(`sort_order`)
                ");
            }

            return $stmt->execute([
                ':key'    => $gatewayKey,
                ':name'   => $name,
                ':desc'   => $desc,
                ':active' => $isActive,
                ':test'   => $isTest,
                ':rec'    => $isRec,
                ':cfg'    => json_encode($config),
                ':sort'   => $sortOrder
            ]);
        } catch (\Throwable $e) {
            error_log("PaymentManager::saveGatewayConfig error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Fallback default gateways when database is unavailable
     */
    private static function getDefaultGateways(bool $onlyActive = false): array
    {
        $list = [
            'direct_upi' => [
                'id'             => 1,
                'gateway_key'    => 'direct_upi',
                'name'           => 'Instant UPI / Dynamic QR (0% Fee)',
                'description'    => 'Direct 1-Click App Auto-Open (Google Pay, PhonePe, Paytm, BHIM, CRED) & Dynamic Desktop QR',
                'is_active'      => true,
                'is_test_mode'   => false,
                'is_recommended' => true,
                'sort_order'     => 1,
                'config'         => [
                    'upi_vpa'       => '917046363528@okaxis',
                    'upi_name'      => "DT Brand's & Jai Hanuman Tex",
                    'mcc'           => '5691',
                    'auto_open_app' => true,
                    'dynamic_qr'    => true
                ]
            ],
            'razorpay' => [
                'id'             => 2,
                'gateway_key'    => 'razorpay',
                'name'           => 'Razorpay Online Payments',
                'description'    => 'Cards, Net Banking (50+ Banks), UPI, Wallets, PayLater & EMI',
                'is_active'      => false,
                'is_test_mode'   => true,
                'is_recommended' => false,
                'sort_order'     => 2,
                'config'         => [
                    'key_id'         => getenv('RAZORPAY_KEY_ID') ?: '',
                    'key_secret'     => getenv('RAZORPAY_KEY_SECRET') ?: '',
                    'webhook_secret' => getenv('RAZORPAY_WEBHOOK_SECRET') ?: '',
                    'theme_color'    => '#8A681F'
                ]
            ],
            'cashfree' => [
                'id'             => 3,
                'gateway_key'    => 'cashfree',
                'name'           => 'Cashfree Payment Gateway',
                'description'    => 'Fast checkout via Cashfree PG, Instant UPI Intent & Netbanking',
                'is_active'      => false,
                'is_test_mode'   => true,
                'is_recommended' => false,
                'sort_order'     => 3,
                'config'         => [
                    'app_id'         => '',
                    'secret_key'     => '',
                    'webhook_secret' => '',
                    'theme_color'    => '#8A681F'
                ]
            ],
            'cod' => [
                'id'             => 4,
                'gateway_key'    => 'cod',
                'name'           => 'Cash on Delivery (COD)',
                'description'    => 'Doorstep cash payment upon delivery with flexible order limits',
                'is_active'      => true,
                'is_test_mode'   => false,
                'is_recommended' => false,
                'sort_order'     => 4,
                'config'         => [
                    'handling_fee' => 0,
                    'min_order'    => 299,
                    'max_order'    => 25000
                ]
            ],
            'whatsapp_pay' => [
                'id'             => 5,
                'gateway_key'    => 'whatsapp_pay',
                'name'           => 'Direct WhatsApp Order & Pay',
                'description'    => '1-Click WhatsApp Concierge order with embedded instant payment link',
                'is_active'      => true,
                'is_test_mode'   => false,
                'is_recommended' => false,
                'sort_order'     => 5,
                'config'         => [
                    'phone'         => '917046363528',
                    'auto_upi_link' => true,
                    'welcome_msg'   => "Namaste! I would like to place an order from DT Brand's."
                ]
            ]
        ];

        if (!$onlyActive) {
            return $list;
        }

        return array_filter($list, static fn(array $gateway): bool => !empty($gateway['is_active']));
    }

    private static array $mockWebhooks = [];

    /**
     * Mask sensitive API key or secret for zero secret exposure
     */
    public static function maskSecret(?string $secret): string
    {
        if (empty($secret)) {
            return '••••••••••••';
        }
        $len = strlen($secret);
        if ($len <= 6) {
            return '••••••••••••';
        }
        return '••••••••••••' . substr($secret, -4);
    }

    /**
     * Check whether an incoming webhook event has already been processed (Idempotency Guard)
     */
    public static function isWebhookEventProcessed(string $gateway, string $eventId): bool
    {
        if (empty($eventId)) {
            return false;
        }
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return isset(self::$mockWebhooks[$gateway . ':' . $eventId]) && self::$mockWebhooks[$gateway . ':' . $eventId] === 'PROCESSED';
        }

        try {
            // Check if table exists
            $stmt = $db->prepare("SELECT COUNT(*) FROM `payment_webhooks` WHERE `gateway` = :gw AND `event_id` = :eid AND `status` = 'PROCESSED' LIMIT 1");
            $stmt->execute([':gw' => $gateway, ':eid' => $eventId]);
            return ((int)$stmt->fetchColumn() > 0);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Record incoming webhook event with deduplication and replay protection (Section 28)
     */
    public static function recordWebhookEvent(string $gateway, ?string $eventId, string $eventType, ?string $signature, $payload, string $status = 'PROCESSED', ?string $ipAddress = null): array
    {
        $db = Database::getConnection();
        $payloadStr = is_array($payload) ? json_encode($payload) : (string)$payload;
        $ip = $ipAddress ?: ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

        if ($db === null && !Database::isMockMode()) {
            return ['idempotent' => false, 'status' => 'STORAGE_FAILED', 'event_id' => $eventId, 'message' => 'Webhook event could not be durably recorded.'];
        }
        if ($db === null && Database::isMockMode()) {
            $key = $gateway . ':' . (string)$eventId;
            $existingStatus = strtoupper((string)(self::$mockWebhooks[$key] ?? ''));
            if (!empty($eventId) && in_array($existingStatus, ['PROCESSING', 'PROCESSED'], true)) {
                return ['idempotent' => false, 'status' => 'REPLAY_IGNORED', 'event_id' => $eventId, 'message' => 'Duplicate webhook event is already processing or processed.'];
            }
            if (!empty($eventId)) self::$mockWebhooks[$key] = $status;
            return ['idempotent' => true, 'status' => $status, 'event_id' => $eventId, 'message' => 'Webhook event recorded successfully.'];
        }

        try {
            if ($db !== null && !Database::isMockMode()) {
                $db->prepare("
                    INSERT INTO `payment_webhooks` 
                    (`gateway`, `event_id`, `event_type`, `signature_header`, `payload_json`, `status`, `ip_address`, `processed_at`)
                    VALUES (:gw, :eid, :etype, :sig, :payload, :status, :ip, CURRENT_TIMESTAMP)
                ")->execute([
                    ':gw'      => $gateway,
                    ':eid'     => $eventId,
                    ':etype'   => $eventType,
                    ':sig'     => $signature,
                    ':payload' => $payloadStr,
                    ':status'  => $status,
                    ':ip'      => $ip
                ]);
            }
        } catch (\Throwable $e) {
            // The unique (gateway, event_id) index arbitrates simultaneous
            // deliveries. Process a previously failed event by atomically
            // claiming its row; an already processing/processed event is a replay.
            if ($db !== null && !Database::isMockMode() && !empty($eventId)) {
                try {
                    $existingStmt = $db->prepare('SELECT status FROM `payment_webhooks` WHERE `gateway` = ? AND `event_id` = ? ORDER BY `id` LIMIT 1');
                    $existingStmt->execute([$gateway, $eventId]);
                    $existingStatus = strtoupper(trim((string)$existingStmt->fetchColumn()));
                    $retryCondition = '';
                    if ($existingStatus === 'FAILED') {
                        $retryCondition = "`status` = 'FAILED'";
                    } elseif ($existingStatus === 'PROCESSING') {
                        $staleCutoff = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
                            ? "`status` = 'PROCESSING' AND `processed_at` < datetime('now', '-15 minutes')"
                            : "`status` = 'PROCESSING' AND `processed_at` < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE)";
                        $retryCondition = $staleCutoff;
                    }
                    if ($retryCondition !== '') {
                        $retryStmt = $db->prepare("UPDATE `payment_webhooks` SET `event_type` = ?, `signature_header` = ?, `payload_json` = ?, `status` = 'PROCESSING', `ip_address` = ?, `processed_at` = CURRENT_TIMESTAMP WHERE `gateway` = ? AND `event_id` = ? AND {$retryCondition}");
                        $retryStmt->execute([$eventType, $signature, $payloadStr, $ip, $gateway, $eventId]);
                        if ($retryStmt->rowCount() === 1) {
                            return ['idempotent' => true, 'status' => 'PROCESSING', 'event_id' => $eventId, 'message' => 'Webhook event was claimed for processing or retry.'];
                        }
                    }
                    if (in_array($existingStatus, ['PROCESSING', 'PROCESSED', 'FAILED'], true)) {
                        return ['idempotent' => false, 'status' => 'REPLAY_IGNORED', 'event_id' => $eventId, 'message' => 'Duplicate webhook event is already processing or processed.'];
                    }
                } catch (\Throwable $lookupError) {
                    error_log('PaymentManager::recordWebhookEvent duplicate lookup error: ' . $lookupError->getMessage());
                }
            }
            error_log("PaymentManager::recordWebhookEvent error: " . $e->getMessage());
            return ['idempotent' => false, 'status' => 'STORAGE_FAILED', 'event_id' => $eventId, 'message' => 'Webhook event could not be durably recorded.'];
        }

        return [
            'idempotent' => true,
            'status'     => $status,
            'event_id'   => $eventId,
            'message'    => 'Webhook event recorded successfully.'
        ];
    }

    /** Update the durable webhook ledger after processing has actually finished. */
    public static function updateWebhookEventStatus(string $gateway, string $eventId, string $status): bool
    {
        $gateway = strtolower(trim($gateway));
        $eventId = trim($eventId);
        $status = strtoupper(trim($status));
        if ($gateway === '' || $eventId === '' || !in_array($status, ['PROCESSING', 'PROCESSED', 'FAILED'], true)) return false;

        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            self::$mockWebhooks[$gateway . ':' . $eventId] = $status;
            return true;
        }

        try {
            $stmt = $db->prepare('UPDATE payment_webhooks SET status = ?, processed_at = CURRENT_TIMESTAMP WHERE gateway = ? AND event_id = ?');
            if (!$stmt->execute([$status, $gateway, $eventId])) return false;
            try {
                $db->prepare('UPDATE webhook_events SET status = ?, updated_at = NOW() WHERE event_id = ? AND source_gateway = ?')
                    ->execute([strtolower($status), $eventId, $gateway]);
            } catch (\Throwable $secondaryLedgerError) {
                // The payment ledger is authoritative; the generic webhook
                // delivery ledger is supplementary on installations where it exists.
            }
            return true;
        } catch (\Throwable $e) {
            error_log('PaymentManager::updateWebhookEventStatus error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * 3-Way Financial Reconciliation Engine (Orders vs Payment Transactions vs Settlements)
     */
    public static function reconcileOrders(array $filters = []): array
    {
        $db = Database::getConnection();
        if ($db === null || Database::isMockMode()) {
            return [
                'available' => false,
                'error' => 'Live payment database is unavailable; reconciliation was not run.',
                'summary' => [
                    'total_orders'         => 0,
                    'reconciled_count'     => 0,
                    'discrepancy_count'    => 0,
                    'matched_amount'       => 0.0,
                    'discrepancy_amount'   => 0.0,
                    'unpaid_captured_count'=> 0,
                    'credit_receivable_count' => 0,
                    'credit_receivable_amount' => 0.0
                ],
                'records' => []
            ];
        }

        try {
            $hasOrderNumberFilter = array_key_exists('order_numbers', $filters);
            $orderNumbers = [];
            if ($hasOrderNumberFilter) {
                if (!is_array($filters['order_numbers'])) {
                    throw new \InvalidArgumentException('Reconciliation order-number filter must be an array.');
                }
                foreach ($filters['order_numbers'] as $orderNumber) {
                    if (!is_scalar($orderNumber)) continue;
                    $orderNumber = trim((string)$orderNumber);
                    if ($orderNumber !== '') $orderNumbers[$orderNumber] = $orderNumber;
                }
                $orderNumbers = array_values($orderNumbers);
                if (count($orderNumbers) > 1000) {
                    throw new \InvalidArgumentException('Reconciliation order-number filter is too large.');
                }
            }

            $limit = max(1, min(1000, (int)($filters['limit'] ?? ($hasOrderNumberFilter ? max(1, count($orderNumbers)) : 100))));
            $offset = max(0, (int)($filters['offset'] ?? 0));
            $orderSql = "SELECT `id`, `order_number`, `customer_id`, `total_amount`, `payment_status`, `payment_gateway`, `gateway_payment_id`, `notes`, `created_at` FROM `orders`";
            if ($hasOrderNumberFilter) {
                if ($orderNumbers === []) {
                    $orderSql .= ' WHERE 1 = 0';
                    $orderStmt = $db->query($orderSql . " ORDER BY `id` DESC LIMIT {$limit} OFFSET {$offset}");
                } else {
                    $placeholders = implode(',', array_fill(0, count($orderNumbers), '?'));
                    $orderStmt = $db->prepare($orderSql . " WHERE `order_number` IN ({$placeholders}) ORDER BY `id` DESC LIMIT {$limit} OFFSET {$offset}");
                    $orderStmt->execute($orderNumbers);
                }
            } else {
                $orderStmt = $db->query($orderSql . " ORDER BY `id` DESC LIMIT {$limit} OFFSET {$offset}");
            }
            $orders = $orderStmt->fetchAll(PDO::FETCH_ASSOC);

            $creditCustomerIds = [];
            foreach ($orders as $order) {
                if (strtolower((string)($order['payment_status'] ?? '')) !== 'credit'
                    || strpos((string)($order['notes'] ?? ''), '[credit_receivable_reversed]') !== false) continue;
                $customerId = (int)($order['customer_id'] ?? 0);
                if ($customerId > 0) $creditCustomerIds[$customerId] = $customerId;
            }
            $creditCustomerBalances = [];
            if ($creditCustomerIds !== []) {
                $placeholders = implode(',', array_fill(0, count($creditCustomerIds), '?'));
                $customerStmt = $db->prepare("SELECT `id`, `outstanding_balance` FROM `customers` WHERE `id` IN ({$placeholders})");
                $customerStmt->execute(array_values($creditCustomerIds));
                foreach ($customerStmt->fetchAll(PDO::FETCH_ASSOC) as $customerBalance) {
                    $creditCustomerBalances[(int)$customerBalance['id']] = max(0.0, (float)($customerBalance['outstanding_balance'] ?? 0));
                }
            }

            $records = [];
            $totalOrders = count($orders);
            $reconciledCount = 0;
            $discrepancyCount = 0;
            $matchedAmount = 0.0;
            $discrepancyAmount = 0.0;
            $unpaidCapturedCount = 0;
            $creditReceivableCount = 0;
            $creditReceivableAmount = 0.0;
            $countedCreditCustomers = [];

            foreach ($orders as $ord) {
                $orderNum = $ord['order_number'];
                $orderAmt = (float)($ord['total_amount'] ?? 0);
                $orderStatus = (string)($ord['payment_status'] ?? 'pending');
                $normalizedOrderStatus = strtolower(trim($orderStatus));
                $refundOrderStatuses = ['refunded', 'partially_refunded'];
                $isRefundOrder = in_array($normalizedOrderStatus, $refundOrderStatuses, true);

                // Find corresponding captured transaction
                $txStmt = $db->prepare("
                    SELECT `id`, `amount`, `status`, `gateway`, `gateway_payment_id`, `utr_reference`, `created_at`
                    FROM `payment_transactions` 
                    WHERE `order_number` = :ord 
                    ORDER BY `id` DESC
                ");
                $txStmt->execute([':ord' => $orderNum]);
                $transactions = $txStmt->fetchAll(PDO::FETCH_ASSOC);
                $capturedTransactions = array_values(array_filter(
                    $transactions,
                    static fn(array $transaction): bool => strtolower((string)($transaction['status'] ?? '')) === 'captured'
                ));
                $refundedTransactions = array_values(array_filter(
                    $transactions,
                    static fn(array $transaction): bool => strtolower((string)($transaction['status'] ?? '')) === 'refunded'
                ));
                $recordedRefundAmount = array_sum(array_map(
                    static fn(array $transaction): float => max(0.0, (float)($transaction['amount'] ?? 0)),
                    $refundedTransactions
                ));
                // A later failed retry must not hide an earlier successful capture.
                // Prefer the newest captured row for reconciliation, falling back to
                // the newest attempt only when no capture exists.
                $tx = $isRefundOrder && $refundedTransactions !== []
                    ? $refundedTransactions[0]
                    : ($capturedTransactions[0] ?? ($transactions[0] ?? null));
                $failedAttemptCount = count(array_filter(
                    $transactions,
                    static fn(array $transaction): bool => strtolower((string)($transaction['status'] ?? '')) === 'failed'
                ));

                $txAmt = $isRefundOrder && $refundedTransactions !== []
                    ? $recordedRefundAmount
                    : ($tx ? (float)$tx['amount'] : 0.0);
                $txStatus = $tx ? strtolower((string)$tx['status']) : 'none';
                $txGateway = $tx ? (string)$tx['gateway'] : ($ord['payment_gateway'] ?: 'unknown');
                $txRef = $tx ? ($tx['gateway_payment_id'] ?: $tx['utr_reference'] ?: '-') : '-';

                $status = 'matched';
                $diff = abs($orderAmt - $txAmt);
                $recordDiscrepancyAmount = $diff;
                $note = 'Financial ledger verified';
                $duplicateCaptureMarker = '[duplicate_payment_capture_refund_required]';
                $duplicateCaptureCount = max(
                    substr_count((string)($ord['notes'] ?? ''), $duplicateCaptureMarker),
                    max(0, count($capturedTransactions) - 1)
                );
                $latePaymentMarker = '[late_payment_after_cancel_refund_required]';
                $latePaymentCount = substr_count((string)($ord['notes'] ?? ''), $latePaymentMarker);
                $duplicateUtrMarker = '[duplicate_utr_review_required]';
                $duplicateUtrCount = substr_count((string)($ord['notes'] ?? ''), $duplicateUtrMarker);

                if ($duplicateUtrCount > 0) {
                    $status = 'duplicate_utr_review';
                    $note = 'This order shares a UTR with another order; verify ownership and reconcile the payment assignment.';
                    $discrepancyCount++;
                    $recordDiscrepancyAmount = $orderAmt;
                    $discrepancyAmount += $recordDiscrepancyAmount;
                } elseif ($isRefundOrder) {
                    if ($duplicateCaptureCount > 0 || $latePaymentCount > 0) {
                        $status = $duplicateCaptureCount > 0
                            ? 'duplicate_capture_review'
                            : 'late_payment_refund_review';
                        $reviewNotes = [];
                        if ($duplicateCaptureCount > 0) {
                            $reviewNotes[] = 'Multiple provider captures were recorded or suspected; review transactions and whether the excess capture was fully refunded.';
                        }
                        if ($latePaymentCount > 0) {
                            $reviewNotes[] = 'Payment was captured after order cancellation; review refund reconciliation.';
                        }
                        $note = implode(' ', $reviewNotes);
                        $discrepancyCount++;
                        $recordDiscrepancyAmount = $orderAmt * ($duplicateCaptureCount + $latePaymentCount);
                        $discrepancyAmount += $recordDiscrepancyAmount;
                    } elseif ($refundedTransactions === []) {
                        $status = 'refund_ledger_missing';
                        $note = $normalizedOrderStatus === 'refunded'
                            ? 'Order is marked fully refunded, but no processed refund transaction is recorded.'
                            : 'Order is marked partially refunded, but no processed refund transaction is recorded.';
                        $recordDiscrepancyAmount = $normalizedOrderStatus === 'refunded' ? $orderAmt : 0.0;
                        $discrepancyCount++;
                        $discrepancyAmount += $recordDiscrepancyAmount;
                    } elseif ($normalizedOrderStatus === 'refunded') {
                        $refundDifference = abs($orderAmt - $recordedRefundAmount);
                        if ($orderAmt <= 0 || $recordedRefundAmount <= 0 || $refundDifference > 0.05) {
                            $status = 'refund_amount_mismatch';
                            $note = 'Order is marked fully refunded, but the recorded refund total does not match the order total.';
                            $recordDiscrepancyAmount = $refundDifference > 0.05 ? $refundDifference : max($orderAmt, $recordedRefundAmount);
                            $discrepancyCount++;
                            $discrepancyAmount += $recordDiscrepancyAmount;
                        } else {
                            $status = 'refunded_recorded';
                            $note = 'Full refund is recorded in the payment ledger and matches the order total.';
                            $recordDiscrepancyAmount = 0.0;
                        }
                    } elseif ($orderAmt <= 0 || $recordedRefundAmount <= 0 || $recordedRefundAmount >= $orderAmt - 0.05) {
                        $status = 'refund_amount_mismatch';
                        $note = 'Order is marked partially refunded, but the recorded refund total is missing or not below the order total.';
                        $recordDiscrepancyAmount = abs($orderAmt - $recordedRefundAmount);
                        $discrepancyCount++;
                        $discrepancyAmount += $recordDiscrepancyAmount;
                    } else {
                        $status = 'partial_refund_recorded';
                        $remainingAmount = max(0.0, $orderAmt - $recordedRefundAmount);
                        $note = 'Partial refund of ₹' . number_format($recordedRefundAmount, 2, '.', ',')
                            . ' is recorded; ₹' . number_format($remainingAmount, 2, '.', ',') . ' remains after the refund.';
                        $recordDiscrepancyAmount = 0.0;
                    }
                } elseif ($normalizedOrderStatus === 'paid') {
                    if ($duplicateCaptureCount > 0 || $latePaymentCount > 0) {
                        $status = $duplicateCaptureCount > 0
                            ? 'duplicate_capture_review'
                            : 'late_payment_refund_review';
                        $reviewNotes = [];
                        if ($duplicateCaptureCount > 0) $reviewNotes[] = 'Multiple provider captures were recorded or suspected; review transactions and any excess refund.';
                        if ($latePaymentCount > 0) $reviewNotes[] = 'Payment was captured after order cancellation; review refund reconciliation.';
                        $note = implode(' ', $reviewNotes);
                        $discrepancyCount++;
                        $recordDiscrepancyAmount = $orderAmt * ($duplicateCaptureCount + $latePaymentCount);
                        $discrepancyAmount += $recordDiscrepancyAmount;
                    } elseif ($refundedTransactions !== []) {
                        $status = 'refund_order_status_mismatch';
                        $note = 'A processed refund is recorded, but the order still shows paid; review the saved order status.';
                        $recordDiscrepancyAmount = $recordedRefundAmount;
                        $discrepancyCount++;
                        $discrepancyAmount += $recordDiscrepancyAmount;
                    } elseif (!$tx || $txStatus !== 'captured') {
                        $status = 'missing_gateway';
                        $note = 'Order marked paid in storefront, but no captured gateway transaction found';
                        $discrepancyCount++;
                        $discrepancyAmount += $orderAmt;
                    } elseif ($diff > 0.05) {
                        $status = 'discrepancy';
                        $note = "Amount mismatch: Order is {$orderAmt}, Gateway captured {$txAmt}";
                        $discrepancyCount++;
                        $discrepancyAmount += $diff;
                    } else {
                        $reconciledCount++;
                        $matchedAmount += $orderAmt;
                        if ($failedAttemptCount > 0) {
                            $note = 'Financial ledger verified against the captured transaction; '
                                . $failedAttemptCount . ' failed payment attempt(s) also recorded.';
                        }
                    }
                } elseif ($normalizedOrderStatus === 'credit' && (!$tx || $txStatus !== 'captured')) {
                    // Trade-credit orders create a customer receivable rather
                    // than a gateway capture. Keep them out of gateway variance
                    // and report the saved customer-account balance separately.
                    if (strpos((string)($ord['notes'] ?? ''), '[credit_receivable_reversed]') !== false) {
                        $status = 'credit_cancelled_reversed';
                        $note = 'Trade-credit order was cancelled and its receivable reversal is recorded.';
                    } else {
                        $customerId = (int)($ord['customer_id'] ?? 0);
                        if ($customerId <= 0 || !array_key_exists($customerId, $creditCustomerBalances)) {
                            $status = 'credit_customer_review';
                            $note = 'Trade-credit order has no readable saved customer balance; reconcile the customer account before closing this order.';
                            $recordDiscrepancyAmount = $orderAmt;
                            $discrepancyCount++;
                            $discrepancyAmount += $orderAmt;
                        } else {
                            $accountBalance = $creditCustomerBalances[$customerId];
                            $status = $accountBalance > 0 ? 'credit_receivable' : 'credit_account_settled';
                            $ord['customer_outstanding_balance'] = $accountBalance;
                            if ($accountBalance > 0 && !isset($countedCreditCustomers[$customerId])) {
                                $countedCreditCustomers[$customerId] = true;
                                $creditReceivableCount++;
                                $creditReceivableAmount += $accountBalance;
                            }
                            $note = 'Customer-account outstanding: ₹' . number_format($accountBalance, 2, '.', ',')
                                . '. Trade-credit receipts are not allocated to individual invoices; no gateway transaction is expected.';
                        }
                    }
                    if ($status !== 'credit_customer_review') $recordDiscrepancyAmount = 0.0;
                } else {
                    if ($refundedTransactions !== []) {
                        $status = 'refund_order_status_mismatch';
                        $note = 'A processed refund is recorded, but the order payment status is not marked refunded; review the saved order status.';
                        $recordDiscrepancyAmount = $recordedRefundAmount;
                        $discrepancyCount++;
                        $discrepancyAmount += $recordDiscrepancyAmount;
                    } elseif ($tx && $txStatus === 'captured') {
                        $status = 'unpaid_order';
                        $note = 'Payment was captured by gateway, but order status remains unpaid/pending!';
                        $unpaidCapturedCount++;
                        $discrepancyCount++;
                        $discrepancyAmount += $txAmt;
                    } else {
                        $status = 'pending_unpaid';
                        $note = 'Pending order and pending payment';
                    }
                }

                $records[] = [
                    'order_id'           => $ord['id'],
                    'order_number'       => $orderNum,
                    'order_amount'       => $orderAmt,
                    'order_status'       => $orderStatus,
                    'customer_outstanding_balance' => $ord['customer_outstanding_balance'] ?? null,
                    'gateway'            => $txGateway,
                    'gateway_amount'     => $txAmt,
                    'gateway_status'     => $txStatus,
                    'gateway_ref'        => $txRef,
                    'gateway_attempt_count' => count($transactions),
                    'captured_attempt_count' => count($capturedTransactions),
                    'failed_attempt_count' => $failedAttemptCount,
                    'discrepancy_amount' => $recordDiscrepancyAmount,
                    'status'             => $status,
                    'notes'              => $note,
                    'date'               => $ord['created_at']
                ];
            }

            return [
                'available' => true,
                'summary' => [
                    'total_orders'          => $totalOrders,
                    'reconciled_count'      => $reconciledCount,
                    'discrepancy_count'     => $discrepancyCount,
                    'matched_amount'        => $matchedAmount,
                    'discrepancy_amount'    => $discrepancyAmount,
                    'unpaid_captured_count' => $unpaidCapturedCount,
                    'credit_receivable_count' => $creditReceivableCount,
                    'credit_receivable_amount' => $creditReceivableAmount
                ],
                'records' => $records
            ];
        } catch (\Throwable $e) {
            error_log("PaymentManager::reconcileOrders error: " . $e->getMessage());
            return [
                'available' => false,
                'error' => 'Reconciliation could not be completed because the payment database query failed.',
                'summary' => [
                    'total_orders'         => 0,
                    'reconciled_count'     => 0,
                    'discrepancy_count'    => 0,
                    'matched_amount'       => 0.0,
                    'discrepancy_amount'   => 0.0,
                    'unpaid_captured_count'=> 0,
                    'credit_receivable_count' => 0,
                    'credit_receivable_amount' => 0.0
                ],
                'records' => []
            ];
        }
    }
}
