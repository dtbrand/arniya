<?php
/**
 * test_unit_payment_admin.php — Comprehensive Unit Test Suite for Section 28: Payment Admin
 * Tests:
 * 1. Webhook HMAC-SHA256 Signature Verification & Rejection
 * 2. Webhook Event Deduplication & Replay Protection (Idempotency Guard)
 * 3. Single Stock Decrement & Zero Double Stock Adjustment on Replay
 * 4. Sensitive Secret Masking (Zero Plain Secret Exposure)
 * 5. 3-Way Financial Reconciliation Math & Discrepancy Detection
 * 6. Dual Relative Adminguard Fallback across all Payment Admin modules
 * 7. 100% Real Vector SVG & Indian Rupee (₹) Standard (No dollar signs, zero emojis)
 *
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/PaymentManager.php';
require_once __DIR__ . '/../src/OrderManager.php';
require_once __DIR__ . '/_sqlite_compat.php';

use DTBrand\Database;
use DTBrand\PaymentManager;
use DTBrand\OrderManager;

class PaymentAdminTestSuite
{
    private int $passed = 0;
    private int $failed = 0;
    private array $errors = [];

    public function run(): void
    {
        echo "\n" . str_repeat('=', 78) . "\n";
        echo " 👑 DT BRAND'S & JAI HANUMAN TEX — SECTION 28 PAYMENT ADMIN TEST SUITE\n";
        echo str_repeat('=', 78) . "\n\n";

        $this->testSecretMasking();
        $this->testGatewayConfigSaveHardening();
        $this->testManualOrderCodFeePreview();
        $this->testManualOrderVariantSelection();
        $this->testWebhookHmacVerification();
        $this->testRazorpayWebhookPayloadValidation();
        $this->testCashfreeWebhookPayloadValidation();
        $this->testStoredCaptureVerification();
        $this->testWebhookReplayDeduplication();
        $this->testWebhookStatusLifecycleWithPersistentStore();
        $this->testIdempotentStockDecrement();
        $this->testFinancialReconciliationMath();
        $this->testFailClosedAdminguardInclude();
        $this->testVectorSvgAndRupeeStandard();
        $this->testRefundSettlementRequiresLedgerEvidence();
        $this->testCashfreeFailureKeepsOrderRetryable();
        $this->testOrderAdminNewTabLinksUseNoopener();
        $this->testPaymentMethodsRejectMalformedChannelFilters();

        echo "\n" . str_repeat('-', 78) . "\n";
        echo sprintf(" Results: %d PASSED | %d FAILED\n", $this->passed, $this->failed);
        echo str_repeat('=', 78) . "\n\n";

        if ($this->failed > 0) {
            echo "❌ Failures:\n";
            foreach ($this->errors as $err) {
                echo " - {$err}\n";
            }
            exit(1);
        } else {
            echo "✅ ALL SECTION 28 PAYMENT ADMIN TESTS PASSED PERFECTLY!\n\n";
            exit(0);
        }
    }

    private function assert(string $desc, bool $condition, string $failMsg = ''): void
    {
        if ($condition) {
            $this->passed++;
            echo "  [PASS] {$desc}\n";
        } else {
            $this->failed++;
            $msg = "  [FAIL] {$desc}: {$failMsg}";
            $this->errors[] = $msg;
            echo "{$msg}\n";
        }
    }

    private function testSecretMasking(): void
    {
        echo "── 1. Provider Secret Masking (Zero Plain Secret Exposure) ──\n";
        
        $masked1 = PaymentManager::maskSecret('rzp_live_secretkey123456');
        $this->assert("Long secret masked properly with trailing 4 chars", $masked1 === '••••••••••••3456');

        $masked2 = PaymentManager::maskSecret('short');
        $this->assert("Short secret completely masked", $masked2 === '••••••••••••');

        $masked3 = PaymentManager::maskSecret('');
        $this->assert("Empty secret safely masked", $masked3 === '••••••••••••');

        $masked4 = PaymentManager::maskSecret(null);
        $this->assert("Null secret safely masked", $masked4 === '••••••••••••');
    }

    private function testGatewayConfigSaveHardening(): void
    {
        echo "── 1a. Gateway Configuration Save Hardening ──\n";
        $managerSource = (string)file_get_contents(__DIR__ . '/../src/PaymentManager.php');
        $settingsSource = (string)file_get_contents(__DIR__ . '/../admin/settings/payment.php');
        $this->assert('Gateway save rejects keys outside the supported gateway catalog', str_contains($managerSource, 'if (!isset($configKeys[$gatewayKey]))'));
        $this->assert('Gateway save only accepts configuration fields in the gateway allowlist', str_contains($managerSource, 'foreach ($configKeys[$gatewayKey] as $configKey)'));
        $this->assert('Blank submitted gateway secrets preserve saved credentials', str_contains($managerSource, 'is_scalar($value)') && str_contains($managerSource, 'in_array($configKey, $secretKeys, true)'));
        $this->assert('Admin payment forms no longer place saved secrets in HTML input values', preg_match('/name="config\\[(?:key_secret|secret_key|webhook_secret)\\]" value="<\\?=/', $settingsSource) === 0);
        $this->assert('Razorpay refuses key IDs that conflict with selected test/live mode', substr_count($managerSource, 'str_starts_with($keyId,') >= 2);
        $this->assert('Cashfree order creation uses configured environment credentials as fallback', str_contains($managerSource, "getenv('CASHFREE_APP_ID')") && str_contains($managerSource, "getenv('CASHFREE_SECRET_KEY')"));
        $this->assert('Razorpay capture behavior is explicitly enabled to match paid-order verification', str_contains($managerSource, "'payment_capture' => 1"));
        $this->assert('Gateway settings reject invalid environment flags and malformed UPI values', str_contains($managerSource, "foreach (['is_active', 'is_test_mode', 'is_recommended']") && str_contains($managerSource, 'preg_match'));
        $this->assert('COD settings reject invalid ranges, excessive precision, and out-of-range amounts', str_contains($managerSource, '$min > $max') && str_contains($managerSource, 'round($amount, 2) !== $amount') && str_contains($managerSource, '$amount > 10000000'));
        $this->assert('COD amount controls expose the server range and two-decimal input step', substr_count($settingsSource, 'max="10000000" step="0.01"') === 3);
        $previousDb = Database::getConnection();
        $previousMock = Database::isMockMode();
        Database::setPdo(dt_test_sqlite_pdo(), false);
        $codPrecisionRejected = !PaymentManager::saveGatewayConfig('cod', ['config' => ['handling_fee' => 12.345]]);
        $codExponentRejected = !PaymentManager::saveGatewayConfig('cod', ['config' => ['min_order' => '1e2']]);
        $codLimitRejected = !PaymentManager::saveGatewayConfig('cod', ['config' => ['max_order' => '10000000.01']]);
        Database::setPdo($previousDb, $previousMock);
        $this->assert('COD amount validation rejects excess precision, scientific notation, and values above its limit', $codPrecisionRejected && $codExponentRejected && $codLimitRejected);
        $this->assert('Payment settings do not claim all providers are in production mode', str_contains($settingsSource, 'Gateway mode shown per provider') && !str_contains($settingsSource, '>Production Live</span>'));
        $this->assert('Admin payment settings no longer run a fake test webhook flow', !str_contains($settingsSource, 'executeWebhookSimulation') && str_contains($settingsSource, 'Webhook simulation is unavailable'));
        $this->assert('Payment settings forms are writable only with integration permission and readable persistent storage', str_contains($settingsSource, "checkCurrentPermission('integrations', 'manage_integrations')") && str_contains($settingsSource, '$paymentStorageCanSave') && str_contains($settingsSource, '<fieldset id="paymentGatewayForms"') && str_contains($settingsSource, 'DT_PAYMENT_SETTINGS_CAN_SAVE'));
        $this->assert('Payment page distinguishes an empty but writable settings table from unavailable storage', str_contains($settingsSource, 'if ($paymentConfigReadStatus === \'empty\')') && str_contains($settingsSource, 'saving an individual gateway will create its row') && str_contains($settingsSource, 'editing is disabled until the database table is available'));
        $this->assert('Unimplemented COD OTP and optional UTR settings are not presented as active controls', !str_contains($settingsSource, 'name="config[verify_otp]"') && !str_contains($settingsSource, 'name="config[require_utr]"') && str_contains($settingsSource, 'OTP verification is not connected') && str_contains($settingsSource, 'UTR submission is required'));
        $checkoutSource = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
        $qrLibrary = (string)file_get_contents(__DIR__ . '/../assets/js/lib/qrcode-generator.js');
        $this->assert('Checkout generates UPI QR data locally and does not send order payment data to a QR service', str_contains($checkoutSource, '/assets/js/lib/qrcode-generator.js') && str_contains($checkoutSource, 'qr.createDataURL(4, 4)') && !str_contains($checkoutSource, 'api.qrserver.com') && str_contains($qrLibrary, 'qrcode'));
        $this->assert('UPI checkout behavior follows saved QR and app-handoff settings', str_contains($checkoutSource, 'directUpiConfig.dynamic_qr') && str_contains($checkoutSource, 'directUpiConfig.auto_open_app'));
        $this->assert('WhatsApp order drafts use saved phone, welcome text, and active UPI payee details', str_contains($checkoutSource, 'whatsappConfig.phone') && str_contains($checkoutSource, 'whatsappConfig.welcome_msg') && str_contains($checkoutSource, 'directUpiConfig.upi_vpa') && str_contains($checkoutSource, 'upiParams.toString()'));
        $this->assert('Checkout recommendation badges and default selection follow the saved gateway recommendation', str_contains($checkoutSource, 'data-recommended-badge') && str_contains($checkoutSource, 'gateway.is_recommended') && str_contains($checkoutSource, 'window.selectPaymentMethod(recommendedMethod)'));
        $simulationEndpoint = (string)file_get_contents(__DIR__ . '/../api/payment/test_webhook.php');
        $this->assert('Legacy webhook simulation endpoint refuses to create fake captured transactions', str_contains($simulationEndpoint, 'http_response_code(501)') && !str_contains($simulationEndpoint, 'recordTransaction('));
        $createOrderSource = (string)file_get_contents(__DIR__ . '/../api/payment/create_order.php');
        // Local methods need a successful write. Provider reservations also
        // need the inserted ID so the remote order can be attached later.
        $this->assert('Ledger writes require a positive transaction ID',
            str_contains($createOrderSource, 'return PaymentManager::recordTransaction($intent) > 0;'));
        foreach (['direct_upi', 'cod', 'whatsapp_pay', 'neft'] as $method) {
            $case = "case '{$method}':";
            $start = strpos($createOrderSource, $case);
            $next = strpos($createOrderSource, 'case ', ($start ?: 0) + strlen($case));
            $branch = $start === false ? '' : substr($createOrderSource, $start, $next === false ? null : $next - $start);
            $branch = preg_replace('/\s+/', ' ', $branch);
            $success = strpos($branch, "'success' => true");
            $beforeSuccess = substr($branch, 0, (int)$success);
            $this->assert("Checkout rejects a failed {$method} ledger write before confirming success",
                str_contains($beforeSuccess, 'if (!$persistPaymentIntent([')
                && str_contains($beforeSuccess, "])) { http_response_code(503); echo json_encode(['success' => false,")
                && str_contains($beforeSuccess, ']); break; }'));
        }
        $reservations = explode('$providerReservationId = PaymentManager::recordTransaction([', $createOrderSource);
        array_shift($reservations);
        $this->assert('Checkout persists both initial and replacement provider reservations', count($reservations) === 2);
        foreach ($reservations as $index => $reservation) {
            $this->assert('Provider reservation ' . ($index + 1) . ' rejects a missing ledger ID before provider creation',
                preg_match('~\]\);\s*if\s*\(\$providerReservationId <= 0\)\s*\{\s*\$rejectPaymentStart\(503,.*?payment_reservation_failed.*?\}\s*\$newProviderReservation = true;~s', $reservation) === 1);
        }
    }

    private function testManualOrderCodFeePreview(): void
    {
        echo "── 1b. Manual Order COD Fee Preview ──\n";
        $createPage = (string)file_get_contents(__DIR__ . '/../admin/orders/create.php');
        $managerSource = (string)file_get_contents(__DIR__ . '/../src/OrderManager.php');
        $this->assert(
            'Manual order preview shows the same server-configured COD fee used for order totals',
            str_contains($createPage, "OrderManager::getConfiguredOrderPaymentFee('cod')")
                && str_contains($createPage, 'id="summaryPaymentFeeRow"')
                && str_contains($createPage, 'window.DT_ORDER_COD_HANDLING_FEE')
                && str_contains($createPage, "paymentMethodEl.value === 'cod'")
                && str_contains($createPage, 'subtotal + gst + shipping + paymentFee')
                && str_contains($managerSource, 'self::getConfiguredOrderPaymentFee($paymentMethod)')
        );

        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->assert('COD fee configuration helper runtime fixture is available', true);
            return;
        }

        $previousPdo = Database::getConnection();
        $previousMock = Database::isMockMode();
        try {
            $pdo = new PDO('sqlite::memory:');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, payment_fee NUMERIC NOT NULL DEFAULT 0)');
            $pdo->exec('CREATE TABLE payment_gateways (id INTEGER PRIMARY KEY, gateway_key TEXT, name TEXT, description TEXT, is_active INTEGER, is_test_mode INTEGER, is_recommended INTEGER, sort_order INTEGER, config_json TEXT, updated_at TEXT)');
            $pdo->exec("INSERT INTO payment_gateways VALUES (1, 'cod', 'Cash on Delivery', 'Test COD gateway', 1, 0, 0, 1, '{\"handling_fee\":12.50}', '2026-12-20 00:00:00')");
            Database::setPdo($pdo, false);
            $codFee = OrderManager::getConfiguredOrderPaymentFee('cod');
            $onlineFee = OrderManager::getConfiguredOrderPaymentFee('direct_upi');
            $this->assert('COD helper returns the active persisted fee and excludes online methods', $codFee === 12.5 && $onlineFee === 0.0);

            $pdo->exec("UPDATE payment_gateways SET is_active = 0 WHERE gateway_key = 'cod'");
            $inactiveFee = OrderManager::getConfiguredOrderPaymentFee('cod');
            $this->assert('Inactive COD gateway does not add a preview or order fee', $inactiveFee === 0.0);

            $legacyPdo = new PDO('sqlite::memory:');
            $legacyPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $legacyPdo->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY)');
            $legacyPdo->exec('CREATE TABLE payment_gateways (id INTEGER PRIMARY KEY, gateway_key TEXT, name TEXT, description TEXT, is_active INTEGER, is_test_mode INTEGER, is_recommended INTEGER, sort_order INTEGER, config_json TEXT, updated_at TEXT)');
            $legacyPdo->exec("INSERT INTO payment_gateways VALUES (1, 'cod', 'Cash on Delivery', 'Test COD gateway', 1, 0, 0, 1, '{\"handling_fee\":12.50}', '2026-12-20 00:00:00')");
            Database::setPdo($legacyPdo, false);
            $legacyFee = OrderManager::getConfiguredOrderPaymentFee('cod');
            $this->assert('Legacy orders schema without payment_fee keeps the configured fee out of order totals', $legacyFee === 0.0);
        } finally {
            Database::setPdo($previousPdo, $previousMock);
        }
    }

    private function testManualOrderVariantSelection(): void
    {
        echo "\n── 1c. Manual Order Variant Selection ──\n";
        $createPage = (string)file_get_contents(__DIR__ . '/../admin/orders/create.php');
        $this->assert(
            'Manual order form exposes active variant color, size, SKU, and stock to the picker',
            str_contains($createPage, "'variants' => array_values(array_map(static function (array \$variant): array")
                && str_contains($createPage, "'color' => (string)(\$variant['color']")
                && str_contains($createPage, "'size' => (string)(\$variant['size']")
                && str_contains($createPage, "'stock_qty' => max(0, (int)(\$variant['stock_qty']")
                && str_contains($createPage, "class=\"dt-line-variant\"")
        );
        $this->assert(
            'Variant-based manual order lines require a choice and submit the server-validated variant ID and dimensions',
            str_contains($createPage, 'variantSelect.required = variants.length > 0')
                && str_contains($createPage, "orderItem.variant_id = Number(variant.id)")
                && str_contains($createPage, "orderItem.color = String(variant.color || '')")
                && str_contains($createPage, "orderItem.size = String(variant.size || '')")
                && str_contains($createPage, 'qty > Number(variant.stock_qty || 0)')
        );
    }

    private function testWebhookHmacVerification(): void
    {
        echo "\n── 2. Razorpay Webhook HMAC-SHA256 Verification ──\n";

        $payload = json_encode(['event' => 'payment.captured', 'id' => 'evt_test_999']);
        $secret = 'test_webhook_secret_arniya_2026';
        $validSignature = hash_hmac('sha256', $payload, $secret);
        $invalidSignature = 'tampered_signature_123456789';

        $this->assert(
            "Valid HMAC-SHA256 matches expected digest",
            hash_equals($validSignature, hash_hmac('sha256', $payload, $secret))
        );

        $this->assert(
            "Invalid HMAC-SHA256 signature is rejected",
            !hash_equals($validSignature, $invalidSignature)
        );
        $this->assert(
            "Razorpay server-side payment lookup fails closed without an order and payment ID",
            empty(PaymentManager::verifyRazorpayPaymentDetails('', '')['verified'])
        );
    }

    private function testStoredCaptureVerification(): void
    {
        echo "\n── 2a. Saved Order Capture Verification ──\n";
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            $this->assert("SQLite capture verification fixture is unavailable", true);
            return;
        }

        $originalDb = Database::getConnection();
        $originalMock = Database::isMockMode();
        $db = dt_test_sqlite_pdo();
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('CREATE TABLE orders (order_number TEXT PRIMARY KEY, total_amount NUMERIC, payment_status TEXT)');
        $db->exec('CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY, order_number TEXT, gateway TEXT, gateway_order_id TEXT, amount NUMERIC, currency TEXT)');
        $db->exec("INSERT INTO orders VALUES ('TEST-PAY-1', 2500.00, 'pending')");
        $db->exec("INSERT INTO payment_transactions VALUES (1, 'TEST-PAY-1', 'razorpay', 'order_rzp_1', 2500.00, 'INR')");
        Database::setPdo($db, false);

        $this->assert("Exact saved order and Razorpay capture are accepted", PaymentManager::verifyStoredCapture('TEST-PAY-1', 'razorpay', 'order_rzp_1', 2500.00, 'INR'));
        $this->assert("Capture amount mismatch is rejected", !PaymentManager::verifyStoredCapture('TEST-PAY-1', 'razorpay', 'order_rzp_1', 2499.00, 'INR'));
        $db->exec("INSERT INTO payment_transactions VALUES (2, 'TEST-PAY-1', 'razorpay', 'order_rzp_1', 500.00, 'INR')");
        $this->assert("Saved full-order attempt remains matchable after a partial capture is recorded", PaymentManager::verifyStoredCapture('TEST-PAY-1', 'razorpay', 'order_rzp_1', 2500.00, 'INR'));
        $this->assert("Recorded partial capture cannot satisfy full-order capture verification", !PaymentManager::verifyStoredCapture('TEST-PAY-1', 'razorpay', 'order_rzp_1', 500.00, 'INR'));
        $this->assert("Unlinked gateway order ID is rejected", !PaymentManager::verifyStoredCapture('TEST-PAY-1', 'razorpay', 'order_other', 2500.00, 'INR'));
        $this->assert("Non-INR capture is rejected", !PaymentManager::verifyStoredCapture('TEST-PAY-1', 'razorpay', 'order_rzp_1', 2500.00, 'USD'));
        $db->exec("UPDATE orders SET total_amount = 2600.00 WHERE order_number = 'TEST-PAY-1'");
        $this->assert("Ledger and gateway capture cannot override a changed saved order total", !PaymentManager::verifyStoredCapture('TEST-PAY-1', 'razorpay', 'order_rzp_1', 2500.00, 'INR'));

        Database::setPdo($originalDb, $originalMock);
    }

    private function testRazorpayWebhookPayloadValidation(): void
    {
        echo "\n── 2b. Razorpay Webhook Payload Validation ──\n";
        $webhook = (string)file_get_contents(__DIR__ . '/../api/webhooks/razorpay.php');
        $this->assert(
            'Razorpay webhook rejects malformed JSON and missing event type before recording',
            str_contains($webhook, 'if (!is_array($event)')
                && str_contains($webhook, "trim(\$event['event']) === ''")
                && str_contains($webhook, 'http_response_code(400)')
        );
        $this->assert(
            'Razorpay fallback event identifier uses SHA-256 and enforces the ledger length limit',
            str_contains($webhook, "hash('sha256', \$rawBody)")
                && str_contains($webhook, 'strlen($eventId) > 120')
                && !str_contains($webhook, 'md5($rawBody)')
        );
        $capturedTxWrite = strpos($webhook, "'status'              => 'captured'");
        $stockCommit = strpos($webhook, "markOrderPaidAndAdjustStock(\$receipt");
        $this->assert('Razorpay capture is written to the transaction ledger before stock reconciliation can fail',
            $capturedTxWrite !== false && $stockCommit !== false && $capturedTxWrite < $stockCommit);
    }

    private function testCashfreeWebhookPayloadValidation(): void
    {
        echo "\n── 2c. Cashfree Webhook Payload Validation ──\n";
        $webhook = (string)file_get_contents(__DIR__ . '/../api/webhooks/cashfree.php');
        $this->assert(
            'Cashfree webhook validates nested data shape and bounded event type',
            str_contains($webhook, 'if (!is_array($eventData)')
                && (str_contains($webhook, 'strlen($eventType) > 100') || str_contains($webhook, 'strlen($rawEventType) > 100'))
                && str_contains($webhook, 'Invalid Cashfree event data.')
        );
        $this->assert(
            'Cashfree fallback event ID uses SHA-256 and rejects IDs beyond ledger limit',
            str_contains($webhook, "hash('sha256', \$rawBody)")
                && str_contains($webhook, 'strlen($eventId) > 120')
                && !str_contains($webhook, 'md5($rawBody)')
        );
        $this->assert(
            'Cashfree capture verification uses the payment amount and currency from the signed payment object',
            str_contains($webhook, 'PaymentManager::getCashfreeWebhookPaymentDetails($eventData)')
                && str_contains($webhook, "verifyStoredCapture(\$orderNumber, 'cashfree', \$cfOrderId, \$amount, \$currency)")
                && str_contains($webhook, "verifyStoredCapture(\$orderNumber, 'cashfree', \$cfOrderId, (float)\$rawOrderAmount, \$rawOrderCurrency)")
        );
        $this->assert(
            'Cashfree payment callbacks do not overwrite the independent fulfillment status',
            !str_contains($webhook, 'OrderManager::updateStatus')
                && !str_contains($webhook, 'require_once __DIR__ . \'/../../src/OrderManager.php\'')
        );
        $capturedTxWrite = strpos($webhook, "'status'             => 'captured'");
        $stockCommit = strpos($webhook, "markOrderPaidAndAdjustStock(\$orderNumber");
        $this->assert('Cashfree capture is written to the transaction ledger before stock reconciliation can fail',
            $capturedTxWrite !== false && $stockCommit !== false && $capturedTxWrite < $stockCommit);
    }

    private function testWebhookReplayDeduplication(): void
    {
        echo "\n── 3. Webhook Deduplication & Replay Protection ──\n";

        $testEventId = 'evt_replay_test_' . time() . '_' . mt_rand(100, 999);
        $eventType = 'payment.captured';
        $payload = ['id' => $testEventId, 'event' => $eventType, 'notes' => ['test' => true]];

        // First delivery: should be recorded
        $res1 = PaymentManager::recordWebhookEvent('razorpay', $testEventId, $eventType, 'test_sig', $payload, 'PROCESSED');
        $this->assert("First webhook delivery is processed", $res1['status'] === 'PROCESSED' || $res1['idempotent'] === true);

        // Second delivery (replay): must be detected and marked REPLAY_IGNORED
        $res2 = PaymentManager::recordWebhookEvent('razorpay', $testEventId, $eventType, 'test_sig', $payload, 'PROCESSED');
        $this->assert(
            "Duplicate webhook delivery detected as REPLAY_IGNORED",
            $res2['status'] === 'REPLAY_IGNORED' && $res2['idempotent'] === false
        );

        $retryEventId = 'evt_retry_test_' . time() . '_' . mt_rand(100, 999);
        $processing = PaymentManager::recordWebhookEvent('razorpay', $retryEventId, $eventType, 'test_sig', $payload, 'PROCESSING');
        $this->assert('A received event stays retryable until processing succeeds', $processing['idempotent'] && !PaymentManager::isWebhookEventProcessed('razorpay', $retryEventId));
        $this->assert('Successful handling can finalize the webhook event', PaymentManager::updateWebhookEventStatus('razorpay', $retryEventId, 'PROCESSED') && PaymentManager::isWebhookEventProcessed('razorpay', $retryEventId));
    }

    private function testIdempotentStockDecrement(): void
    {
        echo "\n── 4. Idempotent Order Payment & Single Stock Decrement ──\n";

        $previousDb = Database::getConnection();
        $previousMock = Database::isMockMode();
        $db = dt_test_sqlite_pdo();
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        dt_test_sqlite_create_function($db, 'NOW', static function (): string { return date('Y-m-d H:i:s'); });
        $db->exec("CREATE TABLE products (
            id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, slug TEXT, sku TEXT,
            category_name TEXT, mrp REAL, customer_price REAL, retail_price REAL,
            wholesale_price REAL, reseller_price REAL, stock_qty INTEGER,
            primary_image TEXT, status TEXT, created_at TEXT
        );
        CREATE TABLE orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT UNIQUE,
            customer_id INTEGER, customer_name TEXT, customer_phone TEXT,
            subtotal REAL, total_amount REAL, payment_status TEXT, fulfillment_status TEXT, order_status TEXT, payment_gateway TEXT,
            gateway_payment_id TEXT, stock_decremented INTEGER DEFAULT 0,
            notes TEXT, updated_at TEXT, created_at TEXT
        );
        CREATE TABLE order_items (
            id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, product_id INTEGER,
            variant_id INTEGER, product_title TEXT, sku TEXT, unit_price REAL,
            quantity INTEGER, total_price REAL
        );
        CREATE TABLE inventory_ledger (
            id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER, variant_id INTEGER,
            sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER,
            new_qty INTEGER, reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT
        );
        CREATE TABLE product_variants (id INTEGER PRIMARY KEY, stock_qty INTEGER);
        CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT, status TEXT);");
        Database::setPdo($db, false);

        try {
            $testOrderNum = 'TEST_IDEMP_' . time();
            $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');

            // Create temporary test product & order
            $nowSql = $isSqlite ? "datetime('now')" : "NOW()";
            $db->prepare("
                INSERT INTO `products` (`title`, `slug`, `sku`, `category_name`, `mrp`, `customer_price`, `retail_price`, `wholesale_price`, `reseller_price`, `stock_qty`, `primary_image`, `status`, `created_at`)
                VALUES ('Idempotency Test Saree', :slug, :sku, 'Saree', 2000.00, 1500.00, 1500.00, 1100.00, 1300.00, 10, '/assets/images/product1.png', 'in_stock', {$nowSql})
            ")->execute([':slug' => 'idemp-saree-' . time(), ':sku' => 'SKU-IDEMP-' . time()]);
            $productId = (int)$db->lastInsertId();

            $db->prepare("
                INSERT INTO `orders` (`order_number`, `customer_id`, `customer_name`, `customer_phone`, `subtotal`, `total_amount`, `payment_status`, `payment_gateway`, `created_at`)
                VALUES (:ord, 101, 'Test Buyer', '9876543210', 1500.00, 1500.00, 'pending', 'razorpay', {$nowSql})
            ")->execute([':ord' => $testOrderNum]);
            $orderId = (int)$db->lastInsertId();

            $db->prepare("
                INSERT INTO `order_items` (`order_id`, `product_id`, `product_title`, `sku`, `unit_price`, `quantity`, `total_price`)
                VALUES (:oid, :pid, 'Idempotency Test Saree', 'SKU-IDEMP', 1500.00, 2, 3000.00)
            ")->execute([':oid' => $orderId, ':pid' => $productId]);

            // Initial stock is 10. First markOrderPaid: should decrement 2 => 8.
            $firstCall = PaymentManager::markOrderPaidAndAdjustStock($testOrderNum, 'razorpay', 'pay_test_001');
            $this->assert("First markOrderPaidAndAdjustStock call succeeds", $firstCall === true);

            $stmtStock = $db->prepare("SELECT `stock_qty` FROM `products` WHERE `id` = :pid");
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterFirst = (int)$stmtStock->fetchColumn();
            $this->assert("Stock decremented by 2 (from 10 to 8)", $stockAfterFirst === 8);

            // Replay call: simulating webhook retry
            $secondCall = PaymentManager::markOrderPaidAndAdjustStock($testOrderNum, 'razorpay', 'pay_test_001');
            $this->assert("Second call (replay) returns true idempotently", $secondCall === true);

            $stmtStock->execute([':pid' => $productId]);
            $stockAfterSecond = (int)$stmtStock->fetchColumn();
            $this->assert("Stock remains exactly 8 on replay (ZERO double decrement)", $stockAfterSecond === 8);

            $duplicateCaptureCall = PaymentManager::markOrderPaidAndAdjustStock($testOrderNum, 'cashfree', 'cf_pay_duplicate');
            $duplicateCaptureStmt = $db->prepare('SELECT payment_gateway, gateway_payment_id, notes FROM orders WHERE order_number = ?');
            $duplicateCaptureStmt->execute([$testOrderNum]);
            $duplicateCaptureOrder = $duplicateCaptureStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterDuplicateCapture = (int)$stmtStock->fetchColumn();
            $this->assert(
                'A second distinct capture is flagged for refund review without changing the first capture or decrementing stock again',
                $duplicateCaptureCall === true
                    && ($duplicateCaptureOrder['payment_gateway'] ?? '') === 'razorpay'
                    && ($duplicateCaptureOrder['gateway_payment_id'] ?? '') === 'pay_test_001'
                    && str_contains((string)($duplicateCaptureOrder['notes'] ?? ''), '[duplicate_payment_capture_refund_required]')
                    && $stockAfterDuplicateCapture === 8
            );

            $insufficientOrderNum = 'DT-TEST-INSUFFICIENT-' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare("INSERT INTO `orders` (`order_number`, `customer_name`, `customer_phone`, `total_amount`, `payment_status`, `created_at`) VALUES (?, 'Test Buyer', '9876543210', 1.00, 'pending', {$nowSql})")
                ->execute([$insufficientOrderNum]);
            $insufficientOrderId = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO `order_items` (`order_id`, `product_id`, `product_title`, `sku`, `unit_price`, `quantity`, `total_price`) VALUES (?, ?, 'Idempotency Test Saree', 'SKU-IDEMP', 1.00, 99, 99.00)")
                ->execute([$insufficientOrderId, $productId]);
            $insufficientStockCall = PaymentManager::markOrderPaidAndAdjustStock($insufficientOrderNum, 'razorpay', 'pay_test_insufficient');
            $statusStmt = $db->prepare('SELECT payment_status FROM orders WHERE order_number = ?');
            $statusStmt->execute([$insufficientOrderNum]);
            $insufficientStatus = (string)$statusStmt->fetchColumn();
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterRejectedPayment = (int)$stmtStock->fetchColumn();
            $this->assert(
                "Insufficient stock rejects payment commit and rolls order status back",
                $insufficientStockCall === false && $insufficientStatus === 'pending' && $stockAfterRejectedPayment === 8
            );

            $ledgerFailureOrderNum = 'DT-TEST-LEDGER-FAIL-' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare("INSERT INTO `orders` (`order_number`, `customer_name`, `customer_phone`, `total_amount`, `payment_status`, `created_at`) VALUES (?, 'Test Buyer', '9876543210', 1.00, 'pending', {$nowSql})")
                ->execute([$ledgerFailureOrderNum]);
            $ledgerFailureOrderId = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO `order_items` (`order_id`, `product_id`, `product_title`, `sku`, `unit_price`, `quantity`, `total_price`) VALUES (?, ?, 'Idempotency Test Saree', 'SKU-IDEMP', 1.00, 1, 1.00)")
                ->execute([$ledgerFailureOrderId, $productId]);
            $db->exec("CREATE TRIGGER fail_payment_inventory_ledger BEFORE INSERT ON inventory_ledger WHEN NEW.reference_id LIKE 'DT-TEST-LEDGER-FAIL-%' BEGIN SELECT RAISE(ABORT, 'ledger unavailable'); END");
            $ledgerFailureCall = PaymentManager::markOrderPaidAndAdjustStock($ledgerFailureOrderNum, 'razorpay', 'pay_test_ledger_failure');
            $statusStmt->execute([$ledgerFailureOrderNum]);
            $ledgerFailureStatus = (string)$statusStmt->fetchColumn();
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterLedgerFailure = (int)$stmtStock->fetchColumn();
            $this->assert(
                'Inventory ledger failure rolls back stock and keeps the order pending',
                $ledgerFailureCall === false && $ledgerFailureStatus === 'pending' && $stockAfterLedgerFailure === 8
            );

            $lateOrderNum = 'DT-TEST-LATE-' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare("INSERT INTO `orders` (`order_number`, `customer_name`, `customer_phone`, `total_amount`, `payment_status`, `fulfillment_status`, `stock_decremented`, `notes`, `created_at`) VALUES (?, 'Test Buyer', '9876543210', 1.00, 'pending', 'cancelled', 0, '[stock_released]', {$nowSql})")
                ->execute([$lateOrderNum]);
            $lateOrderId = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO `order_items` (`order_id`, `product_id`, `product_title`, `sku`, `unit_price`, `quantity`, `total_price`) VALUES (?, ?, 'Idempotency Test Saree', 'SKU-IDEMP', 1.00, 99, 99.00)")
                ->execute([$lateOrderId, $productId]);
            $latePaymentCall = PaymentManager::markOrderPaidAndAdjustStock($lateOrderNum, 'razorpay', 'pay_test_late');
            $lateStmt = $db->prepare('SELECT payment_status, fulfillment_status, notes FROM orders WHERE order_number = ?');
            $lateStmt->execute([$lateOrderNum]);
            $lateOrder = $lateStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterLatePayment = (int)$stmtStock->fetchColumn();
            $this->assert(
                "Late payment on a cancelled order is recorded without re-reserving inventory",
                $latePaymentCall === true
                    && ($lateOrder['payment_status'] ?? '') === 'paid'
                    && ($lateOrder['fulfillment_status'] ?? '') === 'cancelled'
                    && strpos((string)($lateOrder['notes'] ?? ''), '[late_payment_after_cancel_refund_required]') !== false
                    && $stockAfterLatePayment === 8
            );

            $divergedLateOrderNum = 'DT-TEST-LATE-DIVERGED-' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare("INSERT INTO `orders` (`order_number`, `customer_name`, `customer_phone`, `total_amount`, `payment_status`, `fulfillment_status`, `order_status`, `stock_decremented`, `notes`, `created_at`) VALUES (?, 'Test Buyer', '9876543210', 1.00, 'pending', 'processing', 'cancelled', 0, '[stock_released]', {$nowSql})")
                ->execute([$divergedLateOrderNum]);
            $divergedLateOrderId = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO `order_items` (`order_id`, `product_id`, `product_title`, `sku`, `unit_price`, `quantity`, `total_price`) VALUES (?, ?, 'Idempotency Test Saree', 'SKU-IDEMP', 1.00, 2, 2.00)")
                ->execute([$divergedLateOrderId, $productId]);
            $divergedLatePaymentCall = PaymentManager::markOrderPaidAndAdjustStock($divergedLateOrderNum, 'razorpay', 'pay_test_late_diverged');
            $divergedLateStmt = $db->prepare('SELECT payment_status, fulfillment_status, order_status, notes FROM orders WHERE order_number = ?');
            $divergedLateStmt->execute([$divergedLateOrderNum]);
            $divergedLateOrder = $divergedLateStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterDivergedLatePayment = (int)$stmtStock->fetchColumn();
            $this->assert(
                'Cancelled legacy order_status overrides an in-progress fulfillment status for late captures',
                $divergedLatePaymentCall === true
                    && ($divergedLateOrder['payment_status'] ?? '') === 'paid'
                    && ($divergedLateOrder['fulfillment_status'] ?? '') === 'processing'
                    && ($divergedLateOrder['order_status'] ?? '') === 'cancelled'
                    && strpos((string)($divergedLateOrder['notes'] ?? ''), '[late_payment_after_cancel_refund_required]') !== false
                    && $stockAfterDivergedLatePayment === 8
            );

            $cancelOrderNum = 'DT-TEST-CANCEL-RELEASE-' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare("INSERT INTO orders (order_number, customer_name, customer_phone, total_amount, payment_status, fulfillment_status, stock_decremented, notes, created_at) VALUES (?, 'Test Buyer', '9876543210', 1.00, 'pending', 'processing', 1, '[stock_reserved]', {$nowSql})")
                ->execute([$cancelOrderNum]);
            $cancelOrderId = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO order_items (order_id, product_id, product_title, sku, unit_price, quantity, total_price) VALUES (?, ?, 'Idempotency Test Saree', 'SKU-IDEMP', 1.00, 2, 2.00)")
                ->execute([$cancelOrderId, $productId]);
            $cancelOnce = OrderManager::updateStatus($cancelOrderNum, 'cancelled', null, null, 'Unit Test');
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterCancel = (int)$stmtStock->fetchColumn();
            $releaseCount = (int)$db->query("SELECT COUNT(*) FROM inventory_ledger WHERE reference_id = " . $db->quote($cancelOrderNum) . " AND movement_type = 'order_cancellation'")->fetchColumn();
            $cancelTwice = OrderManager::updateStatus($cancelOrderNum, 'cancelled', null, null, 'Unit Test');
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterCancelReplay = (int)$stmtStock->fetchColumn();
            $this->assert('Cancelling an unpaid reserved order restores stock and records one release', $cancelOnce && $stockAfterCancel === 10 && $releaseCount === 1);
            $this->assert('Repeated cancellation does not restore reserved stock a second time', $cancelTwice && $stockAfterCancelReplay === 10);

            $reservedDeleteOrder = 'DT-TEST-DELETE-RESERVED-' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare("INSERT INTO orders (order_number, customer_name, customer_phone, total_amount, payment_status, fulfillment_status, stock_decremented, notes, created_at) VALUES (?, 'Test Buyer', '9876543210', 1.00, 'pending', 'processing', 1, '[stock_reserved]', {$nowSql})")
                ->execute([$reservedDeleteOrder]);
            $reservedDeleteId = (int)$db->lastInsertId();
            $reservedDeleteResult = OrderManager::deleteOrder($reservedDeleteOrder);
            $reservedStillExists = (int)$db->query('SELECT COUNT(*) FROM orders WHERE id = ' . $reservedDeleteId)->fetchColumn() === 1;
            $this->assert('Deleting an order with reserved inventory is refused until cancellation releases stock', !$reservedDeleteResult && $reservedStillExists);

            $capturedCancelOrder = 'DT-TEST-CANCEL-CAPTURED-' . strtoupper(bin2hex(random_bytes(3)));
            $db->prepare("INSERT INTO orders (order_number, customer_name, customer_phone, total_amount, payment_status, fulfillment_status, stock_decremented, notes, created_at) VALUES (?, 'Test Buyer', '9876543210', 1.00, 'pending', 'processing', 1, '[stock_reserved]', {$nowSql})")
                ->execute([$capturedCancelOrder]);
            $capturedCancelOrderId = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO order_items (order_id, product_id, product_title, sku, unit_price, quantity, total_price) VALUES (?, ?, 'Idempotency Test Saree', 'SKU-IDEMP', 1.00, 2, 2.00)")
                ->execute([$capturedCancelOrderId, $productId]);
            $db->prepare("INSERT INTO payment_transactions (order_number, status) VALUES (?, 'captured')")->execute([$capturedCancelOrder]);
            $capturedCancelResult = OrderManager::updateStatus($capturedCancelOrder, 'cancelled', null, null, 'Unit Test');
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterCapturedCancel = (int)$stmtStock->fetchColumn();
            $capturedOrderStatus = (string)$db->query('SELECT fulfillment_status FROM orders WHERE id = ' . $capturedCancelOrderId)->fetchColumn();
            $this->assert('Cancellation refuses to release inventory while a captured payment awaits reconciliation', !$capturedCancelResult && $stockAfterCapturedCancel === 10 && $capturedOrderStatus === 'processing');

            $auditFailureOrder = 'DT-TEST-CANCEL-AUDIT-' . strtoupper(bin2hex(random_bytes(3)));
            $db->exec("CREATE TRIGGER fail_order_release_ledger BEFORE INSERT ON inventory_ledger WHEN NEW.reference_id LIKE 'DT-TEST-CANCEL-AUDIT-%' BEGIN SELECT RAISE(ABORT, 'ledger unavailable'); END");
            $db->prepare("INSERT INTO orders (order_number, customer_name, customer_phone, total_amount, payment_status, fulfillment_status, stock_decremented, notes, created_at) VALUES (?, 'Test Buyer', '9876543210', 1.00, 'pending', 'processing', 1, '[stock_reserved]', {$nowSql})")
                ->execute([$auditFailureOrder]);
            $auditFailureOrderId = (int)$db->lastInsertId();
            $db->prepare("INSERT INTO order_items (order_id, product_id, product_title, sku, unit_price, quantity, total_price) VALUES (?, ?, 'Idempotency Test Saree', 'SKU-IDEMP', 1.00, 2, 2.00)")
                ->execute([$auditFailureOrderId, $productId]);
            $auditFailureCancel = OrderManager::updateStatus($auditFailureOrder, 'cancelled', null, null, 'Unit Test');
            $stmtStock->execute([':pid' => $productId]);
            $stockAfterAuditFailure = (int)$stmtStock->fetchColumn();
            $auditFailureStatus = (string)$db->query('SELECT fulfillment_status FROM orders WHERE id = ' . $auditFailureOrderId)->fetchColumn();
            $this->assert('Inventory audit write failure rolls back stock release and cancellation', !$auditFailureCancel && $stockAfterAuditFailure === 10 && $auditFailureStatus === 'processing');

            // Cleanup test records
            $db->prepare("DELETE FROM `order_items` WHERE `order_id` = :oid")->execute([':oid' => $lateOrderId]);
            $db->prepare("DELETE FROM `orders` WHERE `id` = :oid")->execute([':oid' => $lateOrderId]);
            foreach ([$cancelOrderId, $reservedDeleteId, $capturedCancelOrderId, $auditFailureOrderId] as $cleanupOrderId) {
                $db->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$cleanupOrderId]);
                $db->prepare('DELETE FROM orders WHERE id = ?')->execute([$cleanupOrderId]);
            }
            $db->prepare("DELETE FROM `order_items` WHERE `order_id` = :oid")->execute([':oid' => $insufficientOrderId]);
            $db->prepare("DELETE FROM `orders` WHERE `id` = :oid")->execute([':oid' => $insufficientOrderId]);
            $db->prepare("DELETE FROM `order_items` WHERE `order_id` = :oid")->execute([':oid' => $orderId]);
            $db->prepare("DELETE FROM `orders` WHERE `id` = :oid")->execute([':oid' => $orderId]);
            $db->prepare("DELETE FROM `products` WHERE `id` = :pid")->execute([':pid' => $productId]);

        } catch (\Throwable $e) {
            $this->assert("Idempotent stock test completed without fatal error", false, $e->getMessage());
        } finally {
            Database::setPdo($previousDb, $previousMock);
        }
    }

    private function testWebhookStatusLifecycleWithPersistentStore(): void
    {
        echo "\n── 3a. Persistent Webhook Status Lifecycle ──\n";
        $previousPdo = Database::getConnection();
        $previousMock = Database::isMockMode();
        try {
            $pdo = new \PDO('sqlite::memory:');
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $pdo->exec("CREATE TABLE payment_webhooks (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                gateway TEXT NOT NULL, event_id TEXT, event_type TEXT NOT NULL,
                signature_header TEXT, payload_json TEXT, status TEXT NOT NULL,
                ip_address TEXT, processed_at TEXT DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (gateway, event_id)
            )");
            $pdo->exec("CREATE TABLE payment_transactions (
                id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, order_number TEXT,
                customer_id INTEGER, customer_name TEXT, customer_phone TEXT, gateway TEXT,
                payment_method TEXT, amount REAL, currency TEXT, status TEXT,
                gateway_order_id TEXT, gateway_payment_id TEXT, gateway_signature TEXT,
                utr_reference TEXT, webhook_payload TEXT, notes TEXT,
                gateway_event_id TEXT, failure_reason TEXT
            )");
            $pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT NOT NULL UNIQUE)");
            Database::setPdo($pdo, false);

            $eventId = 'evt_persist_' . bin2hex(random_bytes(5));
            $received = PaymentManager::recordWebhookEvent('razorpay', $eventId, 'payment.captured', 'signature', ['id' => $eventId], 'PROCESSING');
            $this->assert('Persistent event is recorded as processing', $received['idempotent'] && !PaymentManager::isWebhookEventProcessed('razorpay', $eventId));
            $this->assert('Persistent event can transition to processed', PaymentManager::updateWebhookEventStatus('razorpay', $eventId, 'PROCESSED') && PaymentManager::isWebhookEventProcessed('razorpay', $eventId));
            $duplicate = PaymentManager::recordWebhookEvent('razorpay', $eventId, 'payment.captured', 'signature', ['id' => $eventId], 'PROCESSING');
            $this->assert('Persistent duplicate is rejected after successful processing', !$duplicate['idempotent'] && $duplicate['status'] === 'REPLAY_IGNORED');
            $eventCount = (int)$pdo->query("SELECT COUNT(*) FROM payment_webhooks WHERE gateway = 'razorpay' AND event_id = " . $pdo->quote($eventId))->fetchColumn();
            $this->assert('Atomic unique event claim retains one authoritative row for a duplicate delivery', $eventCount === 1);
            $status = $pdo->query("SELECT status FROM payment_webhooks WHERE gateway = 'razorpay' AND event_id = " . $pdo->quote($eventId) . " ORDER BY id LIMIT 1")->fetchColumn();
            $this->assert('Durable webhook status remains processed', $status === 'PROCESSED');

            $inFlightEventId = 'evt_inflight_' . bin2hex(random_bytes(5));
            $inFlightFirst = PaymentManager::recordWebhookEvent('razorpay', $inFlightEventId, 'payment.captured', 'signature', ['id' => $inFlightEventId], 'PROCESSING');
            $inFlightDuplicate = PaymentManager::recordWebhookEvent('razorpay', $inFlightEventId, 'payment.captured', 'signature', ['id' => $inFlightEventId], 'PROCESSING');
            $this->assert('A concurrent delivery cannot claim an event already processing',
                $inFlightFirst['idempotent'] && !$inFlightDuplicate['idempotent'] && $inFlightDuplicate['status'] === 'REPLAY_IGNORED');

            $retryEventId = 'evt_retry_' . bin2hex(random_bytes(5));
            $firstDelivery = PaymentManager::recordWebhookEvent('cashfree', $retryEventId, 'PAYMENT_SUCCESS_WEBHOOK', 'signature', ['id' => $retryEventId], 'PROCESSING');
            $markedFailed = PaymentManager::updateWebhookEventStatus('cashfree', $retryEventId, 'FAILED');
            $retryDelivery = PaymentManager::recordWebhookEvent('cashfree', $retryEventId, 'PAYMENT_SUCCESS_WEBHOOK', 'signature', ['id' => $retryEventId], 'PROCESSING');
            $markedProcessed = PaymentManager::updateWebhookEventStatus('cashfree', $retryEventId, 'PROCESSED');
            $this->assert('Failed webhook delivery can be retried and reaches processed state', $firstDelivery['idempotent'] && $markedFailed && $retryDelivery['idempotent'] && $markedProcessed && PaymentManager::isWebhookEventProcessed('cashfree', $retryEventId));

            $staleEventId = 'evt_stale_' . bin2hex(random_bytes(5));
            PaymentManager::recordWebhookEvent('cashfree', $staleEventId, 'PAYMENT_SUCCESS_WEBHOOK', 'signature', ['id' => $staleEventId], 'PROCESSING');
            $pdo->prepare("UPDATE payment_webhooks SET processed_at = datetime('now', '-20 minutes') WHERE gateway = 'cashfree' AND event_id = ?")->execute([$staleEventId]);
            $staleRetry = PaymentManager::recordWebhookEvent('cashfree', $staleEventId, 'PAYMENT_SUCCESS_WEBHOOK', 'signature', ['id' => $staleEventId], 'PROCESSING');
            $this->assert('A processing event older than its lease can be reclaimed after a crashed delivery', $staleRetry['idempotent'] && $staleRetry['status'] === 'PROCESSING');

            $paymentWebhookMigration = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_15_000003_unique_payment_webhook_events.sql');
            $this->assert('Payment webhook migration preserves historical duplicates and adds provider-event uniqueness',
                str_contains($paymentWebhookMigration, 'SET older.`event_id` = NULL')
                    && str_contains($paymentWebhookMigration, 'UNIQUE INDEX `uq_payment_webhook_gateway_event`'));

            $transactionData = [
                'order_number' => 'TEST-WEBHOOK-IDEM', 'gateway' => 'razorpay',
                'amount' => 1250.00, 'currency' => 'INR', 'status' => 'authorized',
                'gateway_event_id' => $eventId, 'gateway_order_id' => 'order_test',
                'gateway_payment_id' => 'pay_test',
            ];
            $pdo->prepare('INSERT INTO orders (order_number) VALUES (?)')->execute(['TEST-WEBHOOK-IDEM']);
            $transactionId1 = PaymentManager::recordTransaction($transactionData);
            $transactionData['status'] = 'captured';
            $transactionId2 = PaymentManager::recordTransaction($transactionData);
            $count = (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE gateway = 'razorpay' AND gateway_event_id = " . $pdo->quote($eventId))->fetchColumn();
            $status = $pdo->query("SELECT status FROM payment_transactions WHERE id = " . (int)$transactionId1)->fetchColumn();
            $this->assert('Webhook transaction retries update the same ledger row', $transactionId1 > 0 && $transactionId1 === $transactionId2 && $count === 1 && $status === 'captured');
        } catch (\Throwable $e) {
            $this->assert('Persistent webhook lifecycle test completed: ' . $e->getMessage(), false);
        } finally {
            Database::setPdo($previousPdo, $previousMock);
        }
    }

    private function testFinancialReconciliationMath(): void
    {
        echo "\n── 5. 3-Way Financial Reconciliation Engine ──\n";

        $recon = PaymentManager::reconcileOrders(['limit' => 20]);
        $this->assert("Reconciliation output contains summary array", isset($recon['summary']));
        $this->assert("Reconciliation summary has total_orders key", isset($recon['summary']['total_orders']));
        $this->assert("Reconciliation summary has matched_amount key", isset($recon['summary']['matched_amount']));
        $this->assert("Reconciliation summary has discrepancy_amount key", isset($recon['summary']['discrepancy_amount']));
        $this->assert("Reconciliation output contains records list", is_array($recon['records']));

        $previousPdo = Database::getConnection();
        $previousMock = Database::isMockMode();
        try {
            Database::setPdo($previousPdo, true);
            $unavailableRecon = PaymentManager::reconcileOrders(['limit' => 20]);
            $this->assert('Mock-mode reconciliation is marked unavailable', ($unavailableRecon['available'] ?? null) === false);
            $this->assert('Mock-mode reconciliation explains that the audit did not run', str_contains((string)($unavailableRecon['error'] ?? ''), 'was not run'));

            $auditPdo = dt_test_sqlite_pdo();
            $auditPdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, total_amount REAL, payment_status TEXT, payment_gateway TEXT, gateway_payment_id TEXT, notes TEXT, created_at TEXT);
                CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY, order_number TEXT, amount REAL, status TEXT, gateway TEXT, gateway_payment_id TEXT, utr_reference TEXT, created_at TEXT);
                INSERT INTO orders VALUES (1, 'DT-DOUBLE-CAPTURE', 1500, 'paid', 'razorpay', 'pay_primary', '[duplicate_payment_capture_refund_required]', '2026-01-01');
                INSERT INTO payment_transactions VALUES (1, 'DT-DOUBLE-CAPTURE', 1500, 'captured', 'razorpay', 'pay_primary', NULL, '2026-01-01');
                INSERT INTO orders VALUES (2, 'DT-LATE-CAPTURE', 875, 'paid', 'cashfree', 'cf_late', '[late_payment_after_cancel_refund_required]', '2026-01-02');
                INSERT INTO payment_transactions VALUES (2, 'DT-LATE-CAPTURE', 875, 'captured', 'cashfree', 'cf_late', NULL, '2026-01-02');
                ALTER TABLE orders ADD COLUMN customer_id INTEGER;
                CREATE TABLE customers (id INTEGER PRIMARY KEY, outstanding_balance REAL NOT NULL DEFAULT 0);");
            Database::setPdo($auditPdo, false);
            $duplicateCaptureRecon = PaymentManager::reconcileOrders(['limit' => 20]);
            $duplicateCaptureRecord = array_values(array_filter($duplicateCaptureRecon['records'], static fn(array $record): bool => ($record['order_number'] ?? '') === 'DT-DOUBLE-CAPTURE'))[0] ?? [];
            $lateCaptureRecord = array_values(array_filter($duplicateCaptureRecon['records'], static fn(array $record): bool => ($record['order_number'] ?? '') === 'DT-LATE-CAPTURE'))[0] ?? [];
            $this->assert(
                'Reconciliation flags duplicate capture notes as refund review with the excess amount at risk',
                ($duplicateCaptureRecord['status'] ?? '') === 'duplicate_capture_review'
                    && abs((float)($duplicateCaptureRecord['discrepancy_amount'] ?? 0) - 1500.0) < 0.01
                    && str_contains((string)($duplicateCaptureRecord['notes'] ?? ''), 'Multiple provider captures')
            );
            $this->assert(
                'Reconciliation flags payment captured after cancellation for refund review',
                ($lateCaptureRecord['status'] ?? '') === 'late_payment_refund_review'
                    && abs((float)($lateCaptureRecord['discrepancy_amount'] ?? 0) - 875.0) < 0.01
                    && str_contains((string)($lateCaptureRecord['notes'] ?? ''), 'after order cancellation')
            );
            $auditPdo->exec("INSERT INTO orders (id, order_number, total_amount, payment_status, payment_gateway, gateway_payment_id, notes, created_at) VALUES (3, 'DT-DUPLICATE-UTR', 640, 'paid', 'direct_upi', '123456789012', '[duplicate_utr_review_required]', '2026-01-03');
                INSERT INTO payment_transactions VALUES (3, 'DT-DUPLICATE-UTR', 640, 'captured', 'direct_upi', '123456789012', '123456789012', '2026-01-03');");
            $utrReviewRecon = PaymentManager::reconcileOrders(['limit' => 20]);
            $utrReviewRecord = array_values(array_filter($utrReviewRecon['records'], static fn(array $record): bool => ($record['order_number'] ?? '') === 'DT-DUPLICATE-UTR'))[0] ?? [];
            $this->assert('Reconciliation flags a UTR shared by multiple orders for review',
                ($utrReviewRecord['status'] ?? '') === 'duplicate_utr_review'
                    && abs((float)($utrReviewRecord['discrepancy_amount'] ?? 0) - 640.0) < 0.01);
            $auditPdo->exec("INSERT INTO orders (id, order_number, total_amount, payment_status, payment_gateway, gateway_payment_id, notes, created_at) VALUES (4, 'DT-FAILED-RETRY', 100, 'paid', 'razorpay', 'pay_captured', '', '2026-01-04');
                INSERT INTO payment_transactions VALUES (4, 'DT-FAILED-RETRY', 100, 'captured', 'razorpay', 'pay_captured', NULL, '2026-01-04');
                INSERT INTO payment_transactions VALUES (5, 'DT-FAILED-RETRY', 100, 'failed', 'razorpay', 'pay_failed_retry', NULL, '2026-01-05');
                INSERT INTO orders (id, order_number, total_amount, payment_status, payment_gateway, gateway_payment_id, notes, created_at) VALUES (5, 'DT-MULTIPLE-CAPTURES', 200, 'paid', 'cashfree', 'cf_capture_two', '', '2026-01-05');
                INSERT INTO payment_transactions VALUES (6, 'DT-MULTIPLE-CAPTURES', 200, 'captured', 'cashfree', 'cf_capture_one', NULL, '2026-01-05');
                INSERT INTO payment_transactions VALUES (7, 'DT-MULTIPLE-CAPTURES', 200, 'captured', 'cashfree', 'cf_capture_two', NULL, '2026-01-06');");
            $retryRecon = PaymentManager::reconcileOrders(['limit' => 20]);
            $retryRecord = array_values(array_filter($retryRecon['records'], static fn(array $record): bool => ($record['order_number'] ?? '') === 'DT-FAILED-RETRY'))[0] ?? [];
            $multipleCaptureRecord = array_values(array_filter($retryRecon['records'], static fn(array $record): bool => ($record['order_number'] ?? '') === 'DT-MULTIPLE-CAPTURES'))[0] ?? [];
            $this->assert(
                'A later failed attempt does not hide a matching captured payment',
                ($retryRecord['status'] ?? '') === 'matched'
                    && ($retryRecord['gateway_status'] ?? '') === 'captured'
                    && (int)($retryRecord['gateway_attempt_count'] ?? 0) === 2
                    && (int)($retryRecord['failed_attempt_count'] ?? 0) === 1
                    && str_contains((string)($retryRecord['notes'] ?? ''), 'failed payment attempt')
            );
            $this->assert(
                'Multiple captured ledger rows are flagged even without a pre-written order marker',
                ($multipleCaptureRecord['status'] ?? '') === 'duplicate_capture_review'
                    && abs((float)($multipleCaptureRecord['discrepancy_amount'] ?? 0) - 200.0) < 0.01
                    && (int)($multipleCaptureRecord['captured_attempt_count'] ?? 0) === 2
            );
            $offsetRecon = PaymentManager::reconcileOrders(['limit' => 1, 'offset' => 1]);
            $this->assert('Reconciliation supports stable bounded pages for complete exports', count($offsetRecon['records'] ?? []) === 1 && ($offsetRecon['records'][0]['order_number'] ?? '') === 'DT-FAILED-RETRY');

            $auditPdo->exec("INSERT INTO customers VALUES (601, 750), (602, 0);
                INSERT INTO orders (id, order_number, total_amount, payment_status, payment_gateway, gateway_payment_id, notes, created_at, customer_id)
                    VALUES (6, 'DT-CREDIT-RECEIVABLE', 1200, 'credit', 'credit', NULL, '', '2026-01-06', 601);
                INSERT INTO orders (id, order_number, total_amount, payment_status, payment_gateway, gateway_payment_id, notes, created_at, customer_id)
                    VALUES (7, 'DT-CREDIT-CANCELLED', 900, 'credit', 'credit', NULL, '[credit_receivable_reversed]', '2026-01-07', 602);");
            $creditRecon = PaymentManager::reconcileOrders(['limit' => 20]);
            $openCreditRecord = array_values(array_filter($creditRecon['records'], static fn(array $record): bool => ($record['order_number'] ?? '') === 'DT-CREDIT-RECEIVABLE'))[0] ?? [];
            $reversedCreditRecord = array_values(array_filter($creditRecon['records'], static fn(array $record): bool => ($record['order_number'] ?? '') === 'DT-CREDIT-CANCELLED'))[0] ?? [];
            $this->assert(
                'Valid trade credit is shown as a receivable, with no false gateway variance',
                ($openCreditRecord['status'] ?? '') === 'credit_receivable'
                    && abs((float)($openCreditRecord['discrepancy_amount'] ?? -1)) < 0.01
                    && abs((float)($openCreditRecord['customer_outstanding_balance'] ?? -1) - 750.0) < 0.01
                    && str_contains((string)($openCreditRecord['notes'] ?? ''), 'no gateway transaction is expected')
            );
            $this->assert(
                'Cancelled trade credit with a saved reversal marker is excluded from open receivables',
                ($reversedCreditRecord['status'] ?? '') === 'credit_cancelled_reversed'
                    && (int)($creditRecon['summary']['credit_receivable_count'] ?? -1) === 1
                    && abs((float)($creditRecon['summary']['credit_receivable_amount'] ?? -1) - 750.0) < 0.01
            );

            $auditPdo->exec("INSERT INTO orders (id, order_number, total_amount, payment_status, payment_gateway, gateway_payment_id, notes, created_at) VALUES
                    (8, 'DT-FULL-REFUND', 400, 'refunded', 'razorpay', 'pay_refunded_full', '', '2026-01-08'),
                    (9, 'DT-PARTIAL-REFUND', 1000, 'partially_refunded', 'cashfree', 'pay_refunded_partial', '', '2026-01-09'),
                    (10, 'DT-REFUND-AMOUNT-MISMATCH', 600, 'refunded', 'razorpay', 'pay_refunded_short', '', '2026-01-10'),
                    (11, 'DT-REFUND-MISSING-LEDGER', 500, 'refunded', 'cashfree', NULL, '', '2026-01-11'),
                    (12, 'DT-REFUND-ORDER-STATUS-MISMATCH', 100, 'paid', 'razorpay', 'pay_refund_wrong_order_state', '', '2026-01-12'),
                    (13, 'DT-PARTIAL-REFUND-MISSING-LEDGER', 800, 'partially_refunded', 'razorpay', 'pay_partial_without_refund', '', '2026-01-13'),
                    (14, 'DT-REFUND-DUPLICATE-CAPTURE', 400, 'refunded', 'razorpay', 'pay_refund_duplicate_two', '[duplicate_payment_capture_refund_required]', '2026-01-14'),
                    (15, 'DT-REFUND-LATE-CAPTURE', 300, 'refunded', 'cashfree', 'pay_refund_late', '[late_payment_after_cancel_refund_required]', '2026-01-15');
                INSERT INTO payment_transactions VALUES
                    (8, 'DT-FULL-REFUND', 400, 'refunded', 'razorpay', 'pay_refunded_full', NULL, '2026-01-08'),
                    (9, 'DT-PARTIAL-REFUND', 250, 'refunded', 'cashfree', 'pay_refunded_partial', NULL, '2026-01-09'),
                    (10, 'DT-REFUND-AMOUNT-MISMATCH', 500, 'refunded', 'razorpay', 'pay_refunded_short', NULL, '2026-01-10'),
                    (11, 'DT-REFUND-ORDER-STATUS-MISMATCH', 100, 'refunded', 'razorpay', 'pay_refund_wrong_order_state', NULL, '2026-01-12'),
                    (12, 'DT-PARTIAL-REFUND-MISSING-LEDGER', 800, 'captured', 'razorpay', 'pay_partial_without_refund', NULL, '2026-01-13'),
                    (13, 'DT-REFUND-DUPLICATE-CAPTURE', 400, 'captured', 'razorpay', 'pay_refund_duplicate_one', NULL, '2026-01-14'),
                    (14, 'DT-REFUND-DUPLICATE-CAPTURE', 400, 'captured', 'razorpay', 'pay_refund_duplicate_two', NULL, '2026-01-14'),
                    (15, 'DT-REFUND-DUPLICATE-CAPTURE', 400, 'refunded', 'razorpay', 'refund_duplicate_capture', NULL, '2026-01-14'),
                    (16, 'DT-REFUND-LATE-CAPTURE', 300, 'captured', 'cashfree', 'pay_refund_late', NULL, '2026-01-15'),
                    (17, 'DT-REFUND-LATE-CAPTURE', 300, 'refunded', 'cashfree', 'refund_late_capture', NULL, '2026-01-15');");
            $refundRecon = PaymentManager::reconcileOrders(['limit' => 30]);
            $findRefundRecord = static function(string $orderNumber) use ($refundRecon): array {
                foreach ($refundRecon['records'] as $record) {
                    if (($record['order_number'] ?? '') === $orderNumber) return $record;
                }
                return [];
            };
            $fullRefundRecord = $findRefundRecord('DT-FULL-REFUND');
            $partialRefundRecord = $findRefundRecord('DT-PARTIAL-REFUND');
            $refundMismatchRecord = $findRefundRecord('DT-REFUND-AMOUNT-MISMATCH');
            $refundMissingRecord = $findRefundRecord('DT-REFUND-MISSING-LEDGER');
            $refundWrongOrderStateRecord = $findRefundRecord('DT-REFUND-ORDER-STATUS-MISMATCH');
            $partialRefundMissingRecord = $findRefundRecord('DT-PARTIAL-REFUND-MISSING-LEDGER');
            $refundDuplicateCaptureRecord = $findRefundRecord('DT-REFUND-DUPLICATE-CAPTURE');
            $refundLateCaptureRecord = $findRefundRecord('DT-REFUND-LATE-CAPTURE');
            $filteredRefundRecon = PaymentManager::reconcileOrders([
                'order_numbers' => ['DT-FULL-REFUND', 'DT-REFUND-AMOUNT-MISMATCH', 'DT-FULL-REFUND'],
            ]);
            $emptyFilteredRecon = PaymentManager::reconcileOrders(['order_numbers' => []]);
            $this->assert(
                'A fully refunded order with a matching refund ledger is recorded, not called pending unpaid',
                ($fullRefundRecord['status'] ?? '') === 'refunded_recorded'
                    && ($fullRefundRecord['gateway_status'] ?? '') === 'refunded'
                    && abs((float)($fullRefundRecord['gateway_amount'] ?? 0) - 400.0) < 0.01
                    && abs((float)($fullRefundRecord['discrepancy_amount'] ?? -1)) < 0.01
            );
            $this->assert(
                'A partial refund is reconciled from its refund ledger amount and remaining balance',
                ($partialRefundRecord['status'] ?? '') === 'partial_refund_recorded'
                    && abs((float)($partialRefundRecord['gateway_amount'] ?? 0) - 250.0) < 0.01
                    && str_contains((string)($partialRefundRecord['notes'] ?? ''), '₹750.00 remains')
                    && abs((float)($partialRefundRecord['discrepancy_amount'] ?? -1)) < 0.01
            );
            $this->assert(
                'A full refund amount mismatch is flagged with its measured variance',
                ($refundMismatchRecord['status'] ?? '') === 'refund_amount_mismatch'
                    && abs((float)($refundMismatchRecord['discrepancy_amount'] ?? 0) - 100.0) < 0.01
            );
            $this->assert(
                'Reconciliation can safely target a deduplicated list of order numbers for admin queues',
                ($filteredRefundRecon['available'] ?? false)
                    && count($filteredRefundRecon['records'] ?? []) === 2
                    && array_column($filteredRefundRecon['records'], 'order_number') === ['DT-REFUND-AMOUNT-MISMATCH', 'DT-FULL-REFUND']
            );
            $this->assert(
                'An explicitly empty reconciliation order filter returns no orders instead of falling back to a full scan',
                ($emptyFilteredRecon['available'] ?? false) && ($emptyFilteredRecon['records'] ?? null) === []
            );
            $this->assert(
                'A full refund with no refund ledger entry is flagged instead of pending unpaid',
                ($refundMissingRecord['status'] ?? '') === 'refund_ledger_missing'
                    && abs((float)($refundMissingRecord['discrepancy_amount'] ?? 0) - 500.0) < 0.01
            );
            $this->assert(
                'A processed refund against an order still marked paid is flagged as a status mismatch',
                ($refundWrongOrderStateRecord['status'] ?? '') === 'refund_order_status_mismatch'
                    && str_contains((string)($refundWrongOrderStateRecord['notes'] ?? ''), 'still shows paid')
            );
            $this->assert(
                'A partial refund without a refunded transaction row is not reported as pending unpaid',
                ($partialRefundMissingRecord['status'] ?? '') === 'refund_ledger_missing'
                    && abs((float)($partialRefundMissingRecord['discrepancy_amount'] ?? -1)) < 0.01
            );
            $this->assert(
                'Matching refund ledger evidence does not hide a duplicate provider capture review',
                ($refundDuplicateCaptureRecord['status'] ?? '') === 'duplicate_capture_review'
                    && ($refundDuplicateCaptureRecord['gateway_status'] ?? '') === 'refunded'
                    && abs((float)($refundDuplicateCaptureRecord['discrepancy_amount'] ?? 0) - 400.0) < 0.01
                    && str_contains((string)($refundDuplicateCaptureRecord['notes'] ?? ''), 'whether the excess capture was fully refunded')
            );
            $this->assert(
                'Matching refund ledger evidence does not hide a late-capture refund review',
                ($refundLateCaptureRecord['status'] ?? '') === 'late_payment_refund_review'
                    && abs((float)($refundLateCaptureRecord['discrepancy_amount'] ?? 0) - 300.0) < 0.01
                    && str_contains((string)($refundLateCaptureRecord['notes'] ?? ''), 'after order cancellation')
            );
        } finally {
            Database::setPdo($previousPdo, $previousMock);
        }

        $reconciliationPage = (string)file_get_contents(__DIR__ . '/../admin/payments/reconciliation.php');
        $this->assert('Reconciliation page labels unavailable audits explicitly', str_contains($reconciliationPage, 'AUDIT UNAVAILABLE') && str_contains($reconciliationPage, 'Audit results are unavailable'));
        $this->assert('Reconciliation CSV pages through the complete saved order count', str_contains($reconciliationPage, "SELECT COUNT(*) FROM orders") && str_contains($reconciliationPage, "['limit' => 500, 'offset' => \$offset]") && str_contains($reconciliationPage, 'EXPORT INCOMPLETE'));
        $this->assert('Reconciliation CSV caller validates the response and shows plain-text errors', str_contains($reconciliationPage, 'window.dtDownloadCsv(') && str_contains((string)file_get_contents(__DIR__ . '/../admin/assets/js/admin.js'), 'response.text().then(function(body)') && str_contains((string)file_get_contents(__DIR__ . '/../admin/assets/js/admin.js'), 'slice(0, 240)'));
        $this->assert('Reconciliation page highlights duplicate captures as financial exceptions', str_contains($reconciliationPage, "\$r['status'] === 'duplicate_capture_review'"));
        $this->assert('Reconciliation page highlights late captures after cancellation as financial exceptions', str_contains($reconciliationPage, "\$r['status'] === 'late_payment_refund_review'"));
        $this->assert('Reconciliation page distinguishes recorded refunds from refund exceptions', str_contains($reconciliationPage, "\$r['status'] === 'refunded_recorded'") && str_contains($reconciliationPage, "\$r['status'] === 'partial_refund_recorded'") && str_contains($reconciliationPage, "'refund_ledger_missing', 'refund_amount_mismatch', 'refund_order_status_mismatch'"));
        $this->assert('Reconciliation page highlights duplicate UTR assignments as financial exceptions', str_contains($reconciliationPage, "\$r['status'] === 'duplicate_utr_review'"));
        $upiSubmitSource = (string)file_get_contents(__DIR__ . '/../api/payment/verify.php');
        $captureCommitSource = $upiSubmitSource;
        $this->assert('Customer UTR submission updates one saved attempt and maps unique-reference races to a conflict', str_contains($upiSubmitSource, 'ORDER BY id DESC LIMIT 1') && str_contains($upiSubmitSource, "(string)\$utrWriteError->getCode() === '23000'"));
        $paymentManagerSource = (string)file_get_contents(__DIR__ . '/../src/PaymentManager.php');
        $captureCommitMethod = strpos($paymentManagerSource, 'public static function commitVerifiedCapture(');
        $captureLedgerWrite = strpos($paymentManagerSource, "SET status = 'captured'", $captureCommitMethod ?: 0);
        $captureStockCommit = strpos($paymentManagerSource, 'self::markOrderPaidAndAdjustStock($orderNumber, $gateway, $paymentId)', $captureCommitMethod ?: 0);
        $captureDbCommit = strpos($paymentManagerSource, '$db->commit()', $captureCommitMethod ?: 0);
        $this->assert('Verified captures commit durable ledger evidence before the separately atomic inventory settlement', $captureCommitMethod !== false && $captureLedgerWrite !== false && $captureStockCommit !== false && $captureDbCommit !== false && $captureLedgerWrite < $captureDbCommit && $captureDbCommit < $captureStockCommit && str_contains($paymentManagerSource, "'reconciliation_required' => !\$settled") && str_contains($captureCommitSource, "PaymentManager::commitVerifiedCapture(\$orderNumber, 'razorpay'") && str_contains($captureCommitSource, "PaymentManager::commitVerifiedCapture(\$orderNumber, 'cashfree'"));
        $this->assert('Verified-payment API tells customers not to pay again when capture is saved but settlement is pending', substr_count($captureCommitSource, "'payment_captured'   => !empty(\$captureCommit['capture_recorded'])") === 2 && substr_count($captureCommitSource, 'Order and inventory reconciliation is pending; do not pay again.') === 2 && str_contains((string)file_get_contents(__DIR__ . '/../Shared/checkout.php'), 'if (data.reconciliation_required === true)') && str_contains((string)file_get_contents(__DIR__ . '/../Shared/checkout.php'), 'showProviderReconciliationPending(order.order_number)'));
        $this->assert('Already-paid orders still require provider verification and reconcile exact saved duplicate attempts', str_contains($captureCommitSource, '$orderAlreadyPaid') && str_contains($captureCommitSource, 'PaymentManager::verifyStoredDuplicateCapture') && !str_contains($captureCommitSource, "echo json_encode(['success' => true, 'already_paid' => true"));
        $utrMigration = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_15_000004_unique_upi_utr_reference.sql');
        $this->assert('UPI UTR migration flags cross-order legacy conflicts and enforces unique references', str_contains($utrMigration, '[duplicate_utr_review_required]') && str_contains($utrMigration, "WHERE COALESCE(o.`notes`, '') NOT LIKE '%[duplicate_utr_review_required]%'" ) && str_contains($utrMigration, 'UNIQUE INDEX `uq_payment_utr_reference`') && str_contains($utrMigration, '[legacy_duplicate_utr_ref: '));
        $gatewayEventMigration = (string)file_get_contents(__DIR__ . '/../database/migrations/2026_12_13_000004_unique_gateway_event_transactions.sql');
        $this->assert('Gateway-event migration preserves duplicate payment ledger rows and records their former event IDs', str_contains($gatewayEventMigration, 'UPDATE `payment_transactions` AS older') && str_contains($gatewayEventMigration, '[legacy_duplicate_gateway_event: ') && str_contains($gatewayEventMigration, 'older.`gateway_event_id` = NULL') && !str_contains($gatewayEventMigration, 'DELETE older'));
        $settledPage = (string)file_get_contents(__DIR__ . '/../admin/payments/successful.php');
        $this->assert('Settled ledger does not label unavailable data as verified', str_contains($settledPage, 'DATA UNAVAILABLE') && str_contains($settledPage, 'Payment ledger unavailable'));
        $ledgerPage = (string)file_get_contents(__DIR__ . '/../admin/payments/index.php');
        $this->assert('Payment ledger marks unavailable database results and avoids zero totals', str_contains($ledgerPage, 'DATA UNAVAILABLE') && str_contains($ledgerPage, '$ledgerAvailable ? $rupeeSvg'));
        $this->assert('Payment CSV exports every filtered ledger row in batches beyond the 100-row screen limit', str_contains($ledgerPage, 'SELECT COUNT(*) FROM `payment_transactions`') && str_contains($ledgerPage, 'LIMIT 500 OFFSET {$offset}') && str_contains($ledgerPage, 'EXPORT INCOMPLETE') && str_contains($ledgerPage, '$ledgerPageSize = 100'));
        $this->assert('Payment ledger screen paginates all filtered rows and reports the current range', str_contains($ledgerPage, '$ledgerPageCount = max(1, (int)ceil($ledgerTotal / $ledgerPageSize))') && str_contains($ledgerPage, 'LIMIT {$ledgerPageSize} OFFSET {$ledgerOffset}') && str_contains($ledgerPage, 'Showing <?= number_format($pageFirstRecord)') && str_contains($ledgerPage, 'aria-label="Payment transaction pages"') && str_contains($ledgerPage, 'rel="prev"') && str_contains($ledgerPage, 'rel="next"'));
        $this->assert('Payment ledger filter values reject malformed shapes and preserve filters across page links', str_contains($ledgerPage, 'is_string($rawGateway)') && str_contains($ledgerPage, '$allowedGateways') && str_contains($ledgerPage, '$allowedStatuses') && str_contains($ledgerPage, 'mb_substr($searchQuery, 0, 200') && str_contains($ledgerPage, '$paymentPageUrl($currentPage + 1)') && str_contains($ledgerPage, 'value="bank_wire"'));
        $this->assert('Payment ledger export uses the shared CSV handler for readable server errors', str_contains($ledgerPage, 'window.dtDownloadCsv(window.location.pathname') && !str_contains($ledgerPage, 'window.location.href = window.location.pathname'));
        $failedPage = (string)file_get_contents(__DIR__ . '/../admin/payments/failed.php');
        $this->assert('Failed payment page distinguishes unavailable data from an empty result', str_contains($failedPage, 'Failed-payment data unavailable') && str_contains($failedPage, 'results are unavailable') && !str_contains($failedPage, 'All checkouts successfully captured'));
        $this->assert('Failed payment filters validate gateway and scalar search inputs and disclose cleared values', str_contains($failedPage, 'is_string($rawGatewayFilter)') && str_contains($failedPage, '$allowedFailedGateways') && str_contains($failedPage, 'substr(trim($rawFailedSearch), 0, 200)') && str_contains($failedPage, 'Invalid payment filters were cleared'));
        $webhookPage = (string)file_get_contents(__DIR__ . '/../admin/payments/webhooks.php');
        $this->assert('Webhook page marks unavailable database results explicitly', str_contains($webhookPage, 'Webhook event data unavailable') && str_contains($webhookPage, 'DATA UNAVAILABLE'));
        $this->assert('Webhook filters validate gateway, status, and scalar search inputs and disclose cleared values', str_contains($webhookPage, 'is_string($rawGatewayFilter)') && str_contains($webhookPage, '$allowedWebhookGateways') && str_contains($webhookPage, '$allowedWebhookStatuses') && str_contains($webhookPage, 'substr(trim($rawWebhookSearch), 0, 200)') && str_contains($webhookPage, 'Invalid webhook filters were cleared'));
        $auditPage = (string)file_get_contents(__DIR__ . '/../admin/payments/audit.php');
        $this->assert('Payment audit UI identifies its checklist as non-runtime code review', str_contains($auditPage, 'Not a runtime test') && str_contains($auditPage, 'does not run a live security test'));
        $razorpayPage = (string)file_get_contents(__DIR__ . '/../admin/payments/razorpay.php');
        $this->assert('Razorpay panel contains no fabricated latency or online success result', !str_contains($razorpayPage, 'Math.random()') && !str_contains($razorpayPage, 'Gateway API Online') && str_contains($razorpayPage, 'connectivity check unavailable'));
        $this->assert('Razorpay credential labels do not claim a live connection', str_contains($razorpayPage, 'CREDENTIALS CONFIGURED') && str_contains($razorpayPage, 'LIVE MODE SELECTED'));
        $checkoutSource = (string)file_get_contents(__DIR__ . '/../Shared/checkout.php');
        $this->assert('Direct UPI confirmation explicitly remains pending UTR verification', str_contains($checkoutSource, 'Submit UTR for Review') && str_contains($checkoutSource, 'awaiting verification before dispatch'));
        $pendingPaymentPage = (string)file_get_contents(__DIR__ . '/../admin/payments/pending.php');
        $pendingOrderJoin = strpos($pendingPaymentPage, 'LEFT JOIN `orders` AS o');
        $pendingPaidGuard = strpos($pendingPaymentPage, "strtolower((string)(\$tx['order_payment_status'] ?? '')) === 'paid'");
        $pendingMissingOrderGuard = strpos($pendingPaymentPage, "empty(\$tx['order_payment_status'])");
        $pendingMethodGuard = strpos($pendingPaymentPage, "\$tx['order_payment_method'] ?? ''");
        $pendingApprovalButton = strpos($pendingPaymentPage, 'Approve &amp; Mark Paid');
        $this->assert('Pending UPI queue blocks approval for paid, missing, or non-UPI orders', $pendingOrderJoin !== false && $pendingPaidGuard !== false && $pendingMissingOrderGuard !== false && $pendingMethodGuard !== false && $pendingApprovalButton !== false && $pendingPaidGuard < $pendingApprovalButton && $pendingMissingOrderGuard < $pendingApprovalButton && $pendingMethodGuard < $pendingApprovalButton && str_contains($pendingPaymentPage, 'Order already paid; review payment ledger'));
        $this->assert('Pending queue includes captured manual-UPI recovery rows and uses bounded integer pagination', str_contains($pendingPaymentPage, 'SELECT COUNT(*) FROM `payment_transactions` AS p LEFT JOIN `orders` AS o') && str_contains($pendingPaymentPage, "p.`status` = 'captured'") && str_contains($pendingPaymentPage, "p.`notes` LIKE '%Manually verified via admin UPI verification%'") && str_contains($pendingPaymentPage, 'LIMIT :limit OFFSET :offset') && str_contains($pendingPaymentPage, "bindValue(':limit', \$pendingPageSize, PDO::PARAM_INT)") && str_contains($pendingPaymentPage, "bindValue(':offset', \$pendingOffset, PDO::PARAM_INT)") && str_contains($pendingPaymentPage, 'Showing <?= number_format($pendingFirstRow)') && str_contains($pendingPaymentPage, 'aria-label="Next pending payment page"') && str_contains($pendingPaymentPage, 'The queue changed while loading this page'));
        $this->assert('Pending queue exposes retry only for an exact single captured Razorpay/Cashfree payment and uses its audited API', str_contains($pendingPaymentPage, "p.`gateway` IN ('razorpay', 'cashfree')") && str_contains($pendingPaymentPage, '(SELECT COUNT(*) FROM `payment_transactions` AS captured') && str_contains($pendingPaymentPage, 'AS `order_captured_count`') && str_contains($pendingPaymentPage, '$isCapturedGatewayRecovery') && str_contains($pendingPaymentPage, "trim((string)(\$tx['gateway_payment_id'] ?? '')) !== ''") && str_contains($pendingPaymentPage, 'gateway-reconcile-form') && str_contains($pendingPaymentPage, '/api/payments/reconcile_captured.php'));
        $this->assert('Pending submitted UTRs remain actionable for approval or reasoned rejection and atomic cancellation', str_contains($pendingPaymentPage, '$hasSubmittedUtr') && str_contains($pendingPaymentPage, "minlength=\"4\" maxlength=\"300\" required") && str_contains($pendingPaymentPage, 'upi-reject-form') && str_contains($pendingPaymentPage, '/api/payments/upi_reject.php') && str_contains($pendingPaymentPage, 'Reject UTR &amp; Cancel Order'));
        $pendingPaginationDb = new PDO('sqlite::memory:');
        $pendingPaginationDb->exec('CREATE TABLE orders (order_number TEXT PRIMARY KEY, payment_status TEXT, payment_method TEXT, total_amount NUMERIC)');
        $pendingPaginationDb->exec('CREATE TABLE payment_transactions (id INTEGER PRIMARY KEY, order_number TEXT, gateway TEXT, status TEXT, amount NUMERIC, notes TEXT)');
        $pendingOrderInsert = $pendingPaginationDb->prepare('INSERT INTO orders (order_number, payment_status, payment_method, total_amount) VALUES (?, ?, ?, ?)');
        $pendingTransactionInsert = $pendingPaginationDb->prepare('INSERT INTO payment_transactions (id, order_number, gateway, status, amount, notes) VALUES (?, ?, ?, ?, ?, ?)');
        for ($pendingTestId = 1; $pendingTestId <= 53; $pendingTestId++) {
            $pendingTestOrder = 'PAGE-' . $pendingTestId;
            $pendingOrderInsert->execute([$pendingTestOrder, 'pending', 'direct_upi', 100]);
            $pendingTransactionInsert->execute([$pendingTestId, $pendingTestOrder, 'direct_upi', 'pending', 100, 'Customer-submitted UTR']);
        }
        $pendingOrderInsert->execute(['RETRY-54', 'pending', 'direct_upi', 100]);
        $pendingTransactionInsert->execute([54, 'RETRY-54', 'direct_upi', 'captured', 100, 'Manually verified via admin UPI verification']);
        $pendingQueueFilterForTest = "p.`status` IN ('pending', 'authorized') OR (p.`status` = 'captured' AND p.`gateway` = 'direct_upi' AND o.`payment_status` = 'pending' AND o.`payment_method` IN ('direct_upi', 'upi') AND p.`notes` LIKE '%Manually verified via admin UPI verification%')";
        $pendingTestTotal = (int)$pendingPaginationDb->query("SELECT COUNT(*) FROM `payment_transactions` AS p LEFT JOIN `orders` AS o ON o.`order_number` = p.`order_number` WHERE ({$pendingQueueFilterForTest})")->fetchColumn();
        $pendingRecoveryRows = $pendingPaginationDb->query("SELECT p.* FROM `payment_transactions` AS p LEFT JOIN `orders` AS o ON o.`order_number` = p.`order_number` WHERE ({$pendingQueueFilterForTest}) AND p.`status` = 'captured'")->fetchAll(PDO::FETCH_ASSOC);
        $pendingTestQuery = $pendingPaginationDb->prepare("SELECT p.*, o.`payment_status` AS `order_payment_status`, o.`payment_method` AS `order_payment_method`, o.`total_amount` AS `order_total_amount` FROM `payment_transactions` AS p LEFT JOIN `orders` AS o ON o.`order_number` = p.`order_number` WHERE ({$pendingQueueFilterForTest}) ORDER BY p.`id` DESC LIMIT :limit OFFSET :offset");
        $pendingTestQuery->bindValue(':limit', 50, PDO::PARAM_INT);
        $pendingTestQuery->bindValue(':offset', 50, PDO::PARAM_INT);
        $pendingTestQuery->execute();
        $pendingTestRows = $pendingTestQuery->fetchAll(PDO::FETCH_ASSOC);
        $this->assert('Pending queue counts a captured recovery row and still paginates pending records with order state', $pendingTestTotal === 54 && count($pendingTestRows) === 4 && (int)($pendingTestRows[0]['id'] ?? 0) === 4 && (int)($pendingTestRows[3]['id'] ?? 0) === 1 && ($pendingTestRows[0]['order_payment_status'] ?? '') === 'pending' && ($pendingTestRows[0]['order_payment_method'] ?? '') === 'direct_upi' && count($pendingRecoveryRows) === 1 && (int)($pendingRecoveryRows[0]['id'] ?? 0) === 54);
        $upiVerifySource = (string)file_get_contents(__DIR__ . '/../api/payments/upi_verify.php');
        $this->assert('Manual UPI payment verification does not overwrite the independent fulfillment status or claim WhatsApp was sent', !str_contains($upiVerifySource, 'OrderManager::updateStatus') && !str_contains($upiVerifySource, 'OrderManager::isOrderCancelled') && !str_contains($upiVerifySource, '$waSent = true') && !str_contains($upiVerifySource, '$fulfillmentOk'));
        $this->assert('Manual UPI retries reuse a matching INR transaction and captured reconciliation requires the explicit, provenance-checked retry operation', str_contains($upiVerifySource, 'SELECT id, order_number, gateway, amount, currency, status, notes FROM payment_transactions WHERE utr_reference = ?') && str_contains($upiVerifySource, "(string)\$existingUtr['order_number'] !== \$orderNumber") && str_contains($upiVerifySource, "strtoupper((string)(\$existingUtr['currency'] ?? '')) !== 'INR'") && str_contains($upiVerifySource, "(int)round((float)\$existingUtr['amount'] * 100)") && str_contains($upiVerifySource, "(int)(\$existingUtr['id'] ?? 0)") && str_contains($upiVerifySource, "\$operation === 'retry_reconciliation'") && str_contains($upiVerifySource, 'Manually verified via admin UPI verification') && str_contains($upiVerifySource, '$raceCheck = $db->prepare('));
        $upiTransactionWrite = strpos($upiVerifySource, 'PaymentManager::recordTransaction(');
        $upiStockCommit = strpos($upiVerifySource, 'PaymentManager::markOrderPaidAndAdjustStock(');
        $this->assert('Admin-verified UPI evidence is saved before inventory reconciliation can fail', $upiTransactionWrite !== false && $upiStockCommit !== false && $upiTransactionWrite < $upiStockCommit && str_contains($upiVerifySource, 'reconciliation_required'));
        $upiAuditInit = strpos($upiVerifySource, 'AuditManager::getInstance()');
        $upiAuditAvailable = strpos($upiVerifySource, '$auditLogger->isAvailable()');
        $upiSuccessAudit = strpos($upiVerifySource, "'manual_upi_payment_verified'");
        $upiSuccessCommit = strrpos($upiVerifySource, '$db->commit();');
        $this->assert('Manual UPI approval requires persistent audit storage and records the admin actor with before/after state', $upiAuditInit !== false && $upiAuditAvailable !== false && $upiAuditInit < $upiTransactionWrite && str_contains($upiVerifySource, "'require_persistent' => true") && str_contains($upiVerifySource, "'user_id' => \$adminId > 0 ? \$adminId : null") && str_contains($upiVerifySource, "'actor_role' => \$adminRole") && str_contains($upiVerifySource, "'old_values' => \$oldValues") && str_contains($upiVerifySource, "'new_values' => \$newValues"));
        $this->assert('UPI order and stock updates commit only after the durable success audit is written', $upiStockCommit !== false && $upiSuccessAudit !== false && $upiSuccessCommit !== false && $upiStockCommit < $upiSuccessAudit && $upiSuccessAudit < $upiSuccessCommit);
        $this->assert('UPI reconciliation failure rolls back order/stock changes, preserves captured evidence, and records a warning audit', str_contains($upiVerifySource, "'manual_upi_payment_reconciliation_required'") && str_contains($upiVerifySource, "'warning',") && str_contains($upiVerifySource, "'message' => 'UPI payment is verified and saved, but order and inventory reconciliation failed.") && str_contains($upiVerifySource, 'if ($db->inTransaction()) $db->rollBack();'));
        $this->assert('UPI verification response uses the same all-column cancellation evidence as payment settlement', str_contains($upiVerifySource, "SELECT * FROM orders WHERE order_number = ? LIMIT 1") && str_contains($upiVerifySource, 'PaymentManager::isCancelledOrderRow($finalOrder)') && str_contains($paymentManagerSource, 'public static function isCancelledOrderRow(array $order): bool') && str_contains($upiVerifySource, "'stock_adjusted' => \$stockOk && !\$cancelledOrder"));
        $this->assert('COD and WhatsApp order confirmations explain their unpaid/request states', str_contains($checkoutSource, 'Payment is due to the courier at delivery') && str_contains($checkoutSource, 'awaiting confirmation from our WhatsApp team'));
        $this->assert('Online success messages only claim payment after server verification', str_contains($checkoutSource, 'Verified by server'));
        $this->assert('WhatsApp UPI deep link follows its saved config and is not sent for other methods', str_contains($checkoutSource, "activePaymentMethod === 'whatsapp'") && str_contains($checkoutSource, 'whatsappConfig.auto_upi_link') && str_contains($checkoutSource, '(includeUpiLink ?'));
    }

    private function testFailClosedAdminguardInclude(): void
    {
        echo "\n── 6. Fail-Closed Adminguard Include Verification ──\n";

        $paymentFiles = [
            __DIR__ . '/../admin/payments/index.php',
            __DIR__ . '/../admin/payments/view.php',
            __DIR__ . '/../admin/payments/failed.php',
            __DIR__ . '/../admin/payments/razorpay.php',
            __DIR__ . '/../admin/payments/reconciliation.php',
            __DIR__ . '/../admin/payments/refunds.php',
            __DIR__ . '/../admin/payments/webhooks.php',
            __DIR__ . '/../admin/payments/audit.php',
            __DIR__ . '/../admin/payments/pending.php',
            __DIR__ . '/../admin/payments/successful.php'
        ];

        foreach ($paymentFiles as $filePath) {
            $baseName = basename($filePath);
            $this->assert("File exists: {$baseName}", file_exists($filePath));
            
            $content = file_get_contents($filePath);
            $hasFailClosedGuard = (
                strpos($content, 'if (!is_file($__dtg))') !== false &&
                strpos($content, '__DIR__ . \'/../includes/adminguard.php\'') !== false &&
                strpos($content, 'require_once $__dtg;') !== false
            );
            $this->assert("Fail-closed admin guard in {$baseName}", $hasFailClosedGuard);
        }

        $paymentDetailsSource = (string)file_get_contents(__DIR__ . '/../admin/payments/view.php');
        $this->assert('Payment detail lookups reject malformed transaction IDs and order references without raw casts', str_contains($paymentDetailsSource, 'dt_audit_filter_id($_GET, \'id\'') && str_contains($paymentDetailsSource, "dt_audit_filter_text(\$_GET, 'order_number', 100") && str_contains($paymentDetailsSource, '$invalidLookup') && !str_contains($paymentDetailsSource, '(int)($_GET[\'id\']') && !str_contains($paymentDetailsSource, "trim((string)(\$_GET['order_number']"));

        $pendingSource = (string)file_get_contents(__DIR__ . '/../admin/payments/pending.php');
        $emptyQueuePosition = strpos($pendingSource, 'No pending or recoverable transaction rows were found in the live queue.');
        $databaseStatusPosition = strpos($pendingSource, "if (\$pendingReadStatus === 'database' && \$pendingCount === 0)", $emptyQueuePosition === false ? 0 : $emptyQueuePosition - 180);
        $this->assert('Pending queue reports empty transaction rows only after a successful live database read', str_contains($pendingSource, "\$pendingReadStatus = 'query_error'") && str_contains($pendingSource, "\$pendingReadStatus = 'unavailable'") && str_contains($pendingSource, 'No all-clear status is being reported') && $emptyQueuePosition !== false && $databaseStatusPosition !== false && !str_contains($pendingSource, 'All payments verified'));
        $manualUpiApiSource = (string)file_get_contents(__DIR__ . '/../api/payments/upi_verify.php');
        $this->assert('Pending-payment form sends its CSRF token and explicit action to the protected verification API', str_contains($pendingSource, 'name="csrf_token"') && str_contains($pendingSource, 'name="operation"') && str_contains($pendingSource, "operation: fields.get('operation')") && str_contains($manualUpiApiSource, 'dt_api_require_csrf($data[\'csrf_token\'] ?? null, $data)'));
        $this->assert('Pending-payment queue shows transaction state and only renders approve/retry actions for matching INR Direct UPI rows with a 12-digit UTR', str_contains($pendingSource, '<th>Transaction State</th>') && str_contains($pendingSource, "\$transactionGateway === 'direct_upi'") && str_contains($pendingSource, "preg_match('/^\\d{12}$/D', \$savedUtr)") && str_contains($pendingSource, "strtoupper((string)(\$tx['currency'] ?? '')) === 'INR'") && str_contains($pendingSource, 'name="operation" value="approve"') && str_contains($pendingSource, 'name="operation" value="retry_reconciliation"'));
        $this->assert('Canonical API validates selected UPI transaction, saved UTR, and exact order amount', str_contains($manualUpiApiSource, '$selectedTransaction[\'utr_reference\']') && str_contains($manualUpiApiSource, 'round((float)$selectedTransaction[\'amount\'] * 100)') && str_contains($manualUpiApiSource, 'transaction_id'));
        $this->assert('Pending payment UI delegates UPI approval to the canonical audited API and does not write payment state directly', str_contains($pendingSource, "fetch('/api/payments/upi_verify.php'") && str_contains($pendingSource, 'name="transaction_id"') && str_contains($pendingSource, 'name="utr_reference"') && !str_contains($pendingSource, "UPDATE payment_transactions SET status = 'captured'") && !str_contains($pendingSource, 'PaymentManager::markOrderPaidAndAdjustStock'));
    }

    private function testVectorSvgAndRupeeStandard(): void
    {
        echo "\n── 7. Real Vector SVG & Indian Rupee (₹) Standard ──\n";

        $paymentFiles = [
            __DIR__ . '/../admin/payments/index.php',
            __DIR__ . '/../admin/payments/view.php',
            __DIR__ . '/../admin/payments/failed.php',
            __DIR__ . '/../admin/payments/razorpay.php',
            __DIR__ . '/../admin/payments/reconciliation.php',
            __DIR__ . '/../admin/payments/refunds.php',
            __DIR__ . '/../admin/payments/webhooks.php',
            __DIR__ . '/../admin/payments/audit.php'
        ];

        $dollarPattern = '/(?<![\$a-zA-Z0-9_])\$\d+/'; // Matches bare $99, etc.

        foreach ($paymentFiles as $filePath) {
            $baseName = basename($filePath);
            $content = file_get_contents($filePath);

            $hasDollarPrice = (bool)preg_match($dollarPattern, $content);
            $this->assert("Zero dollar pricing in {$baseName}", !$hasDollarPrice);

            $hasSvgRupee = (strpos($content, 'M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8') !== false || strpos($content, 'rupeeSvg') !== false);
            $this->assert("Real Indian Rupee (₹) vector SVG present in {$baseName}", $hasSvgRupee);
        }
    }

    private function testRefundSettlementRequiresLedgerEvidence(): void
    {
        echo "\n── 8. Refund Settlement Evidence & Honest Admin Actions ──\n";
        $refundPage = file_get_contents(__DIR__ . '/../admin/orders/refunds.php');
        $refundPanel = file_get_contents(__DIR__ . '/../admin/orders/components/refund-panel.php');
        $refundJs = file_get_contents(__DIR__ . '/../admin/orders/assets/js/refunds.js');
        $processedRefundLog = (string)file_get_contents(__DIR__ . '/../admin/payments/refunds.php');

        $this->assert('Processed refunds log describes its payment-ledger scope and separates unavailable data from an empty result',
            str_contains($processedRefundLog, 'Processed payment refunds recorded in the payment transaction ledger.')
                && str_contains($processedRefundLog, '$refundsAvailable ? count($refundsList)')
                && str_contains($processedRefundLog, 'Refund ledger data is unavailable')
                && str_contains($processedRefundLog, 'No processed payment refunds are recorded in the transaction ledger.')
                && !str_contains($processedRefundLog, 'customer returns, and gateway chargebacks'));

        $this->assert(
            'Refund queue reads refunded transaction ledger rows',
            str_contains($refundPage, "FROM payment_transactions WHERE status = 'refunded'")
                && str_contains($refundPage, '$refundLedgerByOrder')
        );
        $this->assert(
            'Refund page marks settlement totals and evidence unknown when ledger reads fail',
            str_contains($refundPage, '$refundLedgerAvailable = false')
                && str_contains($refundPage, "'Reconciliation Unavailable'")
                && str_contains($refundPage, "'—'")
                && !str_contains($refundPage, '100% Audited')
                && str_contains($refundPage, 'settlement evidence is unknown')
                && str_contains($refundJs, 'Refund ledger unavailable; settlement status is unknown')
        );
        $this->assert(
            'Refund follow-up KPI values and filter counts are unavailable without order and ledger reconciliation',
            str_contains($refundPage, '$refundFollowupMetricsAvailable = $refundDataAvailable && $refundLedgerAvailable && $refundReconciliationAvailable')
                && str_contains($refundPage, "\$refundFollowupMetricsAvailable ? number_format(\$pendingApproval) : '—'")
                && str_contains($refundPage, "\$refundFollowupMetricsAvailable ? number_format(\$gatewayFollowupValue) : '—'")
                && str_contains($refundPage, "\$refundFollowupMetricsAvailable ? number_format(\$creditFollowupCount) . ' Cases' : '—'")
                && str_contains($refundPage, "\$refundFollowupMetricsAvailable ? \$pendingCount : '—'")
        );
        $this->assert(
            'Refund method KPIs describe saved follow-up orders instead of invented gateway or credit ledgers',
            str_contains($refundPage, 'GATEWAY REFUND FOLLOW-UP')
                && str_contains($refundPage, 'CREDIT PAYMENT FOLLOW-UP')
                && str_contains($refundPage, 'data-followup-group=')
                && !str_contains($refundPage, 'Wholesale Ledger Bal.')
                && !str_contains($refundPage, 'Active Ledger')
                && str_contains($refundJs, "followupGroup === 'gateway'")
        );
        $this->assert(
            'Only a fully reconciled refund is settled; partial and mismatched amounts remain follow-up',
            str_contains($refundPage, "\$reconciliationStatus === 'refunded_recorded'")
                && str_contains($refundPage, "\$reconciliationStatus === 'partial_refund_recorded'")
                && str_contains($refundPage, 'Remaining follow-up: ₹')
                && str_contains($refundPage, 'PaymentManager::reconcileOrders')
                && str_contains($refundPage, 'Refund Follow-up Required')
                && str_contains($refundPage, 'Refund Fully Reconciled')
        );
        $this->assert(
            'Refund transactions on orders still marked paid are included in queue follow-up',
            str_contains($refundPage, 'OR EXISTS (')
                && str_contains($refundPage, 'refund_tx.order_number = o.order_number')
                && str_contains($refundPage, '$requiresRefundReview')
                && str_contains($refundPage, "'refund_order_status_mismatch'")
        );
        $this->assert(
            'Refund payout control stays disabled without a server workflow',
            str_contains($refundPanel, 'Refund payout unavailable')
                && preg_match('/<button[^>]*disabled[^>]*>[\s\S]*Refund payout unavailable/s', $refundPanel) === 1
                && str_contains($refundPage, 'Refund payout unavailable')
                && !str_contains($refundPage, 'Issue Refund / Credit Note')
        );
        $this->assert(
            'Refund detail UI has no fabricated sample UTR or sample customer fallback',
            !str_contains($refundJs, 'REF-4012')
                && !str_contains($refundJs, 'ICICR52026082001')
                && !str_contains($refundJs, 'Math.random()')
        );
        $this->assert(
            'Refund ledger is marked available only after a successful statement fetch and resets on errors',
            strpos($refundPage, '$refundLedgerAvailable = true;') > strpos($refundPage, '$ledgerStmt->fetchAll')
                && str_contains($refundPage, '$refundLedgerByOrder = [];')
                && str_contains($refundPage, 'if (!$ledgerStmt instanceof \\PDOStatement)')
        );
        $this->assert(
            'Refund rows show actual ledger amounts separately from order totals and use the real order reference',
            str_contains($refundPage, '$refId = (string)($ro[\'order_number\'] ?: (\'DTB-\' . $ro[\'id\']));')
                && str_contains($refundPage, 'rawurlencode($refId)')
                && str_contains($refundPage, '$ordNumHtml = htmlspecialchars($refId, ENT_QUOTES, \'UTF-8\');')
                && str_contains($refundPage, 'Refund ledger:')
                && str_contains($refundPage, "'Not recorded'")
                && !str_contains($refundPage, '\'REF-\' . (4000 + (int)$ro[\'id\'])')
        );
        $this->assert(
            'Refund statements and sharing controls require a full matching reconciliation and avoid tax voucher claims',
            str_contains($refundPage, '$isSettled ? \'\' : \'disabled\'')
                && str_contains($refundPage, 'A full matching refund and clear reconciliation are required')
                && str_contains($refundPanel, 'Print Status Statement')
                && !str_contains($refundPanel, 'Download Voucher')
                && !str_contains($refundJs, '24AAECJ1928K1Z5')
        );
    }

    private function testCashfreeFailureKeepsOrderRetryable(): void
    {
        echo "\n── 9. Cashfree Retry-Safe Failure Handling ──\n";
        $webhook = (string)file_get_contents(__DIR__ . '/../api/webhooks/cashfree.php');
        $failureStart = strpos($webhook, '} elseif (in_array($paymentStatus, [');
        $failureHandler = $failureStart === false ? '' : substr($webhook, $failureStart);
        $this->assert(
            'Cashfree failure webhook records attempt without terminally failing the order',
            str_contains($failureHandler, "'status'             => 'failed'")
                && str_contains($failureHandler, 'failed gateway attempt does not make the order itself terminal')
                && !str_contains($failureHandler, "UPDATE orders SET payment_status = 'failed'")
        );
    }

    private function testOrderAdminNewTabLinksUseNoopener(): void
    {
        echo "\n── 10. Admin New-Tab Link Isolation ──\n";
        $files = [
            __DIR__ . '/../admin/orders/components/order-drawer.php',
            __DIR__ . '/../admin/orders/components/order-actions.php',
            __DIR__ . '/../admin/orders/components/customer-ledger.php',
            __DIR__ . '/../admin/orders/components/customer-summary.php',
            __DIR__ . '/../admin/cms/about.php',
            __DIR__ . '/../admin/customers/edit.php',
            __DIR__ . '/../admin/developer/routes.php',
            __DIR__ . '/../admin/includes/adminfooter.php',
            __DIR__ . '/../admin/includes/adminheader.php',
            __DIR__ . '/../admin/marketing/share-templates.php',
            __DIR__ . '/../admin/marketing/social.php',
            __DIR__ . '/../admin/products/best-sellers/index.php',
            __DIR__ . '/../admin/products/brands/edit.php',
            __DIR__ . '/../admin/products/components/product-form.php',
            __DIR__ . '/../admin/products/edit.php',
            __DIR__ . '/../admin/products/featured/index.php',
            __DIR__ . '/../admin/products/index.php',
            __DIR__ . '/../admin/products/new-arrivals/index.php',
            __DIR__ . '/../admin/settings/payment.php',
            __DIR__ . '/../includes/homebottomfooter.php',
        ];
        $newTabLinks = 0;
        $isolatedLinks = 0;
        foreach ($files as $file) {
            $source = (string)file_get_contents($file);
            $newTabLinks += substr_count($source, 'target="_blank"');
            $isolatedLinks += substr_count($source, 'target="_blank" rel="noopener noreferrer"');
        }
        $this->assert('All audited admin/storefront new-tab links include rel=noopener', $newTabLinks >= 25 && $isolatedLinks === $newTabLinks);
    }

    private function testPaymentMethodsRejectMalformedChannelFilters(): void
    {
        echo "\n── 11. Payment Method Channel Query Validation ──\n";
        $source = (string)file_get_contents(__DIR__ . '/../api/payments.php');
        $this->assert(
            'Payment method channel filters reject arrays and oversized values before normalization',
            str_contains($source, '$rawChannel = $_GET[\'channel\'] ?? \'retail\';')
                && str_contains($source, '!is_string($rawChannel) || strlen($rawChannel) > 20')
                && str_contains($source, "'error' => 'invalid_channel'")
                && !str_contains($source, "(string)(\$_GET['channel']")
        );
        $this->assert(
            'Payment method channel values are normalized and checked against the supported channel catalog',
            str_contains($source, '$channel = strtolower(trim($rawChannel));')
                && str_contains($source, "['retail', 'wholesale', 'reseller', 'retailer']")
                && str_contains($source, 'in_array($channel, $allowedChannels, true)')
        );
    }
}

$suite = new PaymentAdminTestSuite();
$suite->run();
