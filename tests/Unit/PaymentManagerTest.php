<?php

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;
use DTBrand\PaymentManager;
use DTBrand\Database;
use PDO;

/**
 * PaymentManagerTest — Enterprise Unit tests for the Multi-Gateway Payment Processing Suite.
 * 
 * Verifies:
 * 1. Gateway catalog discovery and public configuration secret masking.
 * 2. Direct UPI NPCI spec URI generation, formatted Rupee amounts, and 1-tap mobile app deep links.
 * 3. Razorpay HMAC-SHA256 verification and Cashfree webhook signature verification.
 * 4. In-memory SQLite transaction ledger auditing (`payment_transactions`).
 * 5. Order payment status updates and inventory stock decrement audit protections.
 * 6. Gateway configuration persistence and retrieval (`payment_gateways`).
 */
class PaymentManagerTest extends TestCase
{
    private ?PDO $sqlitePdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        Database::setPdo(null, true);
    }

    protected function tearDown(): void
    {
        Database::reset();
        $this->sqlitePdo = null;
        parent::tearDown();
    }

    /**
     * Build an in-memory SQLite database matching DT Brand's payment schema.
     */
    private function createSqliteDatabase(): PDO
    {
        $pdo = dt_test_sqlite_pdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        dt_test_sqlite_create_function($pdo, 'NOW', static fn() => date('Y-m-d H:i:s'));
        dt_test_sqlite_create_function($pdo, 'now', static fn() => date('Y-m-d H:i:s'));
        dt_test_sqlite_create_function($pdo, 'GREATEST', static fn(...$args) => max($args));
        dt_test_sqlite_create_function($pdo, 'greatest', static fn(...$args) => max($args));

        $pdo->exec("
            CREATE TABLE payment_gateways (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                gateway_key TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                description TEXT DEFAULT '',
                is_active INTEGER DEFAULT 1,
                is_test_mode INTEGER DEFAULT 0,
                is_recommended INTEGER DEFAULT 0,
                config_json TEXT DEFAULT '{}',
                sort_order INTEGER DEFAULT 0,
                created_at TEXT,
                updated_at TEXT
            );

            CREATE TABLE payment_transactions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER DEFAULT NULL,
                order_number TEXT NOT NULL,
                customer_id INTEGER DEFAULT NULL,
                customer_name TEXT DEFAULT NULL,
                customer_phone TEXT DEFAULT NULL,
                gateway TEXT NOT NULL,
                payment_method TEXT DEFAULT 'upi',
                amount REAL DEFAULT 0.0,
                currency TEXT DEFAULT 'INR',
                status TEXT DEFAULT 'pending',
                gateway_order_id TEXT DEFAULT NULL,
                gateway_payment_id TEXT DEFAULT NULL,
                gateway_signature TEXT DEFAULT NULL,
                utr_reference TEXT DEFAULT NULL,
                gateway_event_id TEXT DEFAULT NULL,
                failure_reason TEXT DEFAULT NULL,
                webhook_payload TEXT DEFAULT NULL,
                notes TEXT DEFAULT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_number TEXT NOT NULL UNIQUE,
                payment_status TEXT DEFAULT 'pending',
                payment_gateway TEXT DEFAULT NULL,
                gateway_payment_id TEXT DEFAULT NULL,
                notes TEXT DEFAULT NULL,
                stock_decremented INTEGER DEFAULT 0,
                updated_at TEXT
            );

            CREATE TABLE order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                quantity INTEGER NOT NULL DEFAULT 1
            );

            CREATE TABLE products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sku TEXT,
                title TEXT NOT NULL,
                stock_qty INTEGER NOT NULL DEFAULT 0
            );

            CREATE TABLE inventory_ledger (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                variant_id INTEGER DEFAULT NULL,
                sku TEXT DEFAULT NULL,
                movement_type TEXT NOT NULL,
                previous_qty INTEGER NOT NULL DEFAULT 0,
                adjustment_qty INTEGER NOT NULL DEFAULT 0,
                new_qty INTEGER NOT NULL DEFAULT 0,
                reason TEXT DEFAULT NULL,
                reference_id TEXT DEFAULT NULL,
                operator TEXT DEFAULT 'System/PaymentManager',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            );
        ");

        $this->sqlitePdo = $pdo;
        Database::setPdo($pdo, false);
        return $pdo;
    }

    public function testGetAllGatewaysReturnsCompleteSuite(): void
    {
        $gateways = PaymentManager::getAllGateways(false);
        $this->assertIsArray($gateways);

        $expectedKeys = ['direct_upi', 'razorpay', 'cashfree', 'cod', 'whatsapp_pay'];
        foreach ($expectedKeys as $key) {
            $this->assertArrayHasKey($key, $gateways, "Expected gateway key '{$key}' missing from suite.");
            $this->assertNotEmpty($gateways[$key]['name']);
            $this->assertIsArray($gateways[$key]['config']);
        }
    }

    public function testGetActiveGatewaysFiltersProperly(): void
    {
        $activeGateways = PaymentManager::getAllGateways(true);
        $this->assertIsArray($activeGateways);

        foreach ($activeGateways as $k => $g) {
            $this->assertTrue($g['is_active'], "Gateway '{$k}' in active list must have is_active true.");
        }
    }

    public function testGetSingleGatewayByKey(): void
    {
        $upi = PaymentManager::getGateway('direct_upi');
        $this->assertNotNull($upi);
        $this->assertEquals('direct_upi', $upi['gateway_key']);
        $this->assertArrayHasKey('upi_vpa', $upi['config']);

        $cod = PaymentManager::getGateway('cod');
        $this->assertNotNull($cod);
        $this->assertEquals('cod', $cod['gateway_key']);

        $nonExistent = PaymentManager::getGateway('non_existent_gateway_xyz');
        $this->assertNull($nonExistent);
    }

    public function testCashfreeOrderIdsStayWithinProviderRulesAndAreUniquePerAttempt(): void
    {
        $first = PaymentManager::newCashfreeOrderId(str_repeat('ORDER-', 20));
        $second = PaymentManager::newCashfreeOrderId(str_repeat('ORDER-', 20));
        $idempotencyKey = PaymentManager::cashfreeIdempotencyKey($first);

        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{3,45}$/D', $first);
        $this->assertLessThanOrEqual(45, strlen($first));
        $this->assertNotSame($first, $second, 'Separate Cashfree attempts must receive distinct provider order IDs.');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}-[a-f0-9]{4}-5[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $idempotencyKey);
        $this->assertSame($idempotencyKey, PaymentManager::cashfreeIdempotencyKey($first), 'A saved Cashfree order must keep the same idempotency key across retries.');
        $this->assertNotSame($idempotencyKey, PaymentManager::cashfreeIdempotencyKey($second));
        $receipt = PaymentManager::razorpayReceiptForOrder(str_repeat('ORDER-', 20));
        $this->assertLessThanOrEqual(40, strlen($receipt));
        $this->assertSame($receipt, PaymentManager::razorpayReceiptForOrder(str_repeat('ORDER-', 20)));
    }

    public function testProviderReservationsRetireOnlyAfterDefinitiveRejections(): void
    {
        $this->assertTrue(PaymentManager::shouldRetireProviderReservation(['configuration_error' => true]));
        $this->assertTrue(PaymentManager::shouldRetireProviderReservation(['http_status' => 400]));
        $this->assertTrue(PaymentManager::shouldRetireProviderReservation(['http_status' => 422]));

        foreach ([0, 408, 409, 425, 429, 500, 503] as $status) {
            $this->assertFalse(
                PaymentManager::shouldRetireProviderReservation(['http_status' => $status, 'ambiguous' => true]),
                'Ambiguous or transient provider responses must keep their durable reservation.'
            );
        }
        foreach ([408, 425] as $status) {
            $this->assertFalse(
                PaymentManager::shouldRetireProviderReservation(['http_status' => $status]),
                'Retryable provider responses must preserve the same saved attempt.'
            );
        }
        $this->assertTrue(PaymentManager::shouldRetireProviderReservation(['http_status' => 429]));
        $this->assertFalse(PaymentManager::shouldRetireProviderReservation(['http_status' => 429], true));
    }

    public function testGetPublicConfigMasksSecrets(): void
    {
        $public = PaymentManager::getPublicConfig();
        $this->assertIsArray($public);
        $this->assertSame([], $public, 'Mock/offline gateway defaults must never be sent as public checkout configuration.');

        foreach ($public as $key => $data) {
            $this->assertArrayHasKey('gateway_key', $data);
            $this->assertArrayHasKey('config', $data);

            $cfg = $data['config'];
            // Secrets must never be exposed to public frontend
            $this->assertArrayNotHasKey('key_secret', $cfg, "Secret key leaked in public config for '{$key}'");
            $this->assertArrayNotHasKey('secret_key', $cfg, "Secret key leaked in public config for '{$key}'");
            $this->assertArrayNotHasKey('api_secret', $cfg, "API secret leaked in public config for '{$key}'");
            $this->assertArrayNotHasKey('password', $cfg, "Password leaked in public config for '{$key}'");
        }
    }

    public function testConfiguredPublicGatewaysComeOnlyFromSavedActiveRows(): void
    {
        $pdo = $this->createSqliteDatabase();
        $pdo->exec("INSERT INTO payment_gateways (gateway_key, name, description, is_active, is_test_mode, is_recommended, config_json, sort_order)
            VALUES ('razorpay', 'Razorpay Test', 'Saved test gateway', 1, 1, 0,
            '{\"key_id\":\"rzp_test_public\",\"key_secret\":\"private-secret\",\"webhook_secret\":\"private-hook\"}', 1)");
        $pdo->exec("INSERT INTO payment_gateways (gateway_key, name, description, is_active, is_test_mode, is_recommended, config_json, sort_order)
            VALUES ('cashfree', 'Cashfree Disabled', 'Disabled gateway', 0, 1, 0,
            '{\"app_id\":\"disabled-app\",\"secret_key\":\"private-secret\"}', 2)");

        $public = PaymentManager::getPublicConfig();

        $this->assertSame(['razorpay'], array_keys($public), 'Only saved active gateways should be exposed to checkout.');
        $this->assertSame('rzp_test_public', $public['razorpay']['config']['key_id']);
        $this->assertArrayNotHasKey('key_secret', $public['razorpay']['config']);
        $this->assertArrayNotHasKey('webhook_secret', $public['razorpay']['config']);
    }

    public function testConnectedEmptyGatewayTableDoesNotRestoreStaticDefaults(): void
    {
        $this->createSqliteDatabase();

        $this->assertSame([], PaymentManager::getAllGateways(true));
        $this->assertSame([], PaymentManager::getPublicConfig());
    }

    public function testMockGatewayDefaultsDoNotMarkUnconfiguredProcessorsActive(): void
    {
        Database::setPdo(null, true);

        $active = PaymentManager::getAllGateways(true);
        $all = PaymentManager::getAllGateways(false);

        $this->assertArrayNotHasKey('razorpay', $active);
        $this->assertArrayNotHasKey('cashfree', $active);
        $this->assertFalse($all['razorpay']['is_active']);
        $this->assertFalse($all['cashfree']['is_active']);
        $this->assertTrue($all['razorpay']['is_test_mode']);
        $this->assertTrue($all['cashfree']['is_test_mode']);
    }

    public function testGenerateUpiPayloadStructure(): void
    {
        $orderNo = 'ORD-2026-TEST-99';
        $amount = 2499.50;
        $customerName = 'Boutique Buyer';

        $payload = PaymentManager::generateUpiPayload($orderNo, $amount, $customerName);

        $this->assertEquals($orderNo, $payload['order_number']);
        $this->assertEquals($amount, $payload['amount']);
        $this->assertStringContainsString('₹', $payload['amount_fmt']);
        $this->assertNotEmpty($payload['upi_vpa']);
        $this->assertNotEmpty($payload['payee_name']);

        // Verify NPCI UPI URI Specification
        $upiUri = $payload['upi_uri'];
        $this->assertStringStartsWith('upi://pay?', $upiUri);
        $this->assertStringContainsString('cu=INR', $upiUri);
        $this->assertStringContainsString('am=2499.50', $upiUri);
        $this->assertStringContainsString('tr=' . $orderNo, $upiUri);

        // Verify native mobile app deep links
        $appLinks = $payload['app_links'];
        $this->assertIsArray($appLinks);
        $this->assertArrayHasKey('gpay', $appLinks);
        $this->assertArrayHasKey('phonepe', $appLinks);
        $this->assertArrayHasKey('paytm', $appLinks);
        $this->assertArrayHasKey('cred', $appLinks);
        $this->assertArrayHasKey('bhim', $appLinks);

        $this->assertStringStartsWith('gpay://', $appLinks['gpay']);
        $this->assertStringStartsWith('phonepe://', $appLinks['phonepe']);
        $this->assertStringStartsWith('paytmmp://', $appLinks['paytm']);
        $this->assertStringStartsWith('cred://', $appLinks['cred']);
        $this->assertStringStartsWith('bhim://', $appLinks['bhim']);
    }

    public function testVerifyRazorpaySignatureFailsWhenSecretUnset(): void
    {
        $orderId = 'order_DA1234567890';
        $paymentId = 'pay_DA0987654321';
        $fakeSig = 'fake_signature_hex_digest';

        $result = PaymentManager::verifyRazorpaySignature($orderId, $paymentId, $fakeSig);
        $this->assertFalse($result);
    }

    public function testVerifyRazorpaySignatureWithConfiguredSecret(): void
    {
        $pdo = $this->createSqliteDatabase();

        $secret = 'rzp_sec_test_998811';
        $pdo->exec("
            INSERT INTO payment_gateways (gateway_key, name, is_active, config_json)
            VALUES ('razorpay', 'Razorpay Online', 1, '{\"key_id\":\"rzp_test_123\",\"key_secret\":\"{$secret}\"}')
        ");

        $orderId = 'order_ABC12345';
        $paymentId = 'pay_XYZ98765';
        $validSignature = hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);

        $this->assertTrue(PaymentManager::verifyRazorpaySignature($orderId, $paymentId, $validSignature));
        $this->assertFalse(PaymentManager::verifyRazorpaySignature($orderId, $paymentId, 'invalid_corrupted_signature'));
    }

    public function testProviderVerificationFailuresUseRetryableServerStatuses(): void
    {
        $this->assertSame(503, PaymentManager::classifyProviderVerificationHttpStatus(false, false, 0));
        $this->assertSame(503, PaymentManager::classifyProviderVerificationHttpStatus(true, true, 0));
        $this->assertSame(503, PaymentManager::classifyProviderVerificationHttpStatus(true, false, 429));
        $this->assertSame(503, PaymentManager::classifyProviderVerificationHttpStatus(true, false, 502));
        $this->assertSame(409, PaymentManager::classifyProviderVerificationHttpStatus(true, false, 404));
        $this->assertSame(502, PaymentManager::classifyProviderVerificationHttpStatus(true, false, 200));

        $verifyEndpoint = (string)file_get_contents(__DIR__ . '/../../api/payment/verify.php');
        $this->assertSame(2, substr_count($verifyEndpoint, '$verificationStatus = (int)('));
        $this->assertSame(2, substr_count($verifyEndpoint, 'in_array($verificationStatus, [409, 502, 503], true)'));
    }

    public function testVerifyCashfreeWebhookSignature(): void
    {
        $pdo = $this->createSqliteDatabase();

        $cfSecret = 'cf_webhook_sec_445566';
        $pdo->exec("
            INSERT INTO payment_gateways (gateway_key, name, is_active, config_json)
            VALUES ('cashfree', 'Cashfree PG', 1, '{\"app_id\":\"cf_app\",\"secret_key\":\"cf_sec\",\"webhook_secret\":\"{$cfSecret}\"}')
        ");

        $rawBody = '{"data":{"order":{"order_id":"DT_ORD_100","order_amount":3500.00}}}';
        $timestamp = time();
        $validSignature = base64_encode(hash_hmac('sha256', $timestamp . $rawBody, $cfSecret, true));

        $this->assertTrue(PaymentManager::verifyCashfreeWebhookSignature($rawBody, $validSignature, $timestamp));
        $this->assertFalse(PaymentManager::verifyCashfreeWebhookSignature($rawBody, 'invalid_base64_sig', $timestamp));

        $partialPayment = PaymentManager::getCashfreeWebhookPaymentDetails([
            'order' => ['order_amount' => 2.00, 'order_currency' => 'INR'],
            'payment' => ['payment_amount' => 1.00, 'payment_currency' => 'INR'],
        ]);
        $this->assertSame(1.00, $partialPayment['amount']);
        $this->assertSame('INR', $partialPayment['currency']);

        $incompletePayment = PaymentManager::getCashfreeWebhookPaymentDetails([
            'order' => ['order_amount' => 2.00, 'order_currency' => 'INR'],
            'payment' => [],
        ]);
        $this->assertSame(0, $incompletePayment['amount']);
        $this->assertSame('', $incompletePayment['currency']);

        $orderOnlyEvent = PaymentManager::getCashfreeWebhookPaymentDetails([
            'order' => ['order_amount' => 2.00, 'order_currency' => 'INR'],
        ]);
        $this->assertSame(2.00, $orderOnlyEvent['amount']);
        $this->assertSame('INR', $orderOnlyEvent['currency']);

        $this->assertTrue(PaymentManager::cashfreePaymentCurrencyMatchesSavedIntent(['payment_currency' => 'INR'], 'INR'));
        $this->assertTrue(PaymentManager::cashfreePaymentCurrencyMatchesSavedIntent(['payment_currency' => 'inr'], 'INR'));
        $this->assertFalse(PaymentManager::cashfreePaymentCurrencyMatchesSavedIntent(['payment_currency' => 'USD'], 'INR'));
        $this->assertFalse(PaymentManager::cashfreePaymentCurrencyMatchesSavedIntent([], 'INR'));
        $this->assertFalse(PaymentManager::cashfreePaymentCurrencyMatchesSavedIntent(['payment_currency' => "INR\n"], 'INR'));

        $paymentList = [
            ['cf_payment_id' => 'cf-failed', 'payment_status' => 'FAILED', 'payment_amount' => 2.00, 'payment_currency' => 'INR'],
            ['cf_payment_id' => 'cf-partial', 'payment_status' => 'SUCCESS', 'payment_amount' => 1.00, 'payment_currency' => 'INR'],
            ['cf_payment_id' => 'cf-full', 'payment_status' => 'SUCCESS', 'payment_amount' => 2.00, 'payment_currency' => 'INR'],
        ];
        $selectedPayment = PaymentManager::findCashfreePaymentMatchingSavedIntent($paymentList, '', 2.00, 'INR');
        $this->assertTrue($selectedPayment['success']);
        $this->assertSame('cf-full', $selectedPayment['payment']['cf_payment_id']);
        $selectedAfterCurrencyMismatch = PaymentManager::findCashfreePaymentMatchingSavedIntent([
            ['cf_payment_id' => 'cf-usd', 'payment_status' => 'SUCCESS', 'payment_amount' => 2.00, 'payment_currency' => 'USD'],
            $paymentList[2],
        ], '', 2.00, 'INR');
        $this->assertTrue($selectedAfterCurrencyMismatch['success']);
        $explicitPartialPayment = PaymentManager::findCashfreePaymentMatchingSavedIntent($paymentList, 'cf-partial', 2.00, 'INR');
        $this->assertFalse($explicitPartialPayment['success']);
        $this->assertSame('Cashfree payment amount mismatch.', $explicitPartialPayment['error']);
        $malformedPayment = PaymentManager::findCashfreePaymentMatchingSavedIntent([
            ['cf_payment_id' => 'cf-bad', 'payment_status' => 'SUCCESS', 'payment_amount' => '2.000', 'payment_currency' => 'INR'],
        ], '', 2.00, 'INR');
        $this->assertFalse($malformedPayment['success']);
        $subPaisePayment = PaymentManager::findCashfreePaymentMatchingSavedIntent([
            ['cf_payment_id' => 'cf-subpaise', 'payment_status' => 'SUCCESS', 'payment_amount' => 2.001, 'payment_currency' => 'INR'],
        ], '', 2.00, 'INR');
        $this->assertFalse($subPaisePayment['success']);
        $verifyEndpoint = (string)file_get_contents(__DIR__ . '/../../api/payment/verify.php');
        $paymentManagerSource = (string)file_get_contents(__DIR__ . '/../../src/PaymentManager.php');
        $this->assertStringContainsString('$verifiedCurrency = strtoupper(trim((string)($cfCheck[\'payment_currency\'] ?? \'\')));', $verifyEndpoint);
        $this->assertStringContainsString("(float)\$cfCheck['payment_amount'], \$verifiedCurrency)", $verifyEndpoint);
        $this->assertStringContainsString('findCashfreePaymentMatchingSavedIntent($payments, $cfPaymentId, $expectedAmount, $expectedCurrency)', $paymentManagerSource);
    }

    public function testVerifyRazorpayWebhookSignature(): void
    {
        $pdo = $this->createSqliteDatabase();

        $rzpSecret = 'rzp_wh_secret_998877';
        $pdo->exec("
            INSERT INTO payment_gateways (gateway_key, name, is_active, config_json)
            VALUES ('razorpay', 'Razorpay PG', 1, '{\"key_id\":\"rzp_key\",\"key_secret\":\"rzp_sec\",\"webhook_secret\":\"{$rzpSecret}\"}')
        ");

        $rawBody = '{"event":"payment.captured","payload":{"payment":{"entity":{"id":"pay_123","amount":50000}}}}';
        $validSignature = hash_hmac('sha256', $rawBody, $rzpSecret);

        $this->assertTrue(PaymentManager::verifyRazorpayWebhookSignature($rawBody, $validSignature));
        $this->assertFalse(PaymentManager::verifyRazorpayWebhookSignature($rawBody, 'invalid_razorpay_sig'));
    }

    public function testInMemorySqliteRecordTransaction(): void
    {
        $pdo = $this->createSqliteDatabase();

        $txData = [
            'order_id' => 10,
            'order_number' => 'DT-ORD-9001',
            'customer_name' => 'Meera Ben',
            'customer_phone' => '9876500001',
            'gateway' => 'direct_upi',
            'payment_method' => 'upi',
            'amount' => 4500.00,
            'currency' => 'INR',
            'status' => 'captured',
            'utr_reference' => 'UTR123456789012',
            'webhook_payload' => ['event' => 'payment.captured', 'time' => time()],
            'notes' => 'Direct UPI Payment Verified'
        ];

        $txId = PaymentManager::recordTransaction($txData);
        $this->assertGreaterThan(0, $txId);

        $row = $pdo->query("SELECT * FROM payment_transactions WHERE id = {$txId}")->fetch();
        $this->assertNotEmpty($row);
        $this->assertEquals('DT-ORD-9001', $row['order_number']);
        $this->assertEquals(4500.00, (float)$row['amount']);
        $this->assertEquals('captured', $row['status']);
        $this->assertEquals('UTR123456789012', $row['utr_reference']);
        $this->assertStringContainsString('payment.captured', $row['webhook_payload']);
    }

    public function testDifferentWebhookEventsForSameCaptureUseOneFinancialLedgerRow(): void
    {
        $pdo = $this->createSqliteDatabase();
        $pdo->exec("INSERT INTO orders (order_number) VALUES ('DT-RZP-DEDUP-1001')");

        $paymentCapturedId = PaymentManager::recordTransaction([
            'order_number' => 'DT-RZP-DEDUP-1001',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_rzp_1001',
            'gateway_payment_id' => 'pay_rzp_1001',
            'gateway_event_id' => 'evt_payment_captured_1001',
            'amount' => 1500.00,
            'currency' => 'INR',
            'status' => 'captured',
            'webhook_payload' => ['event' => 'payment.captured'],
        ]);
        $orderPaidId = PaymentManager::recordTransaction([
            'order_number' => 'DT-RZP-DEDUP-1001',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_rzp_1001',
            'gateway_payment_id' => 'pay_rzp_1001',
            'gateway_event_id' => 'evt_order_paid_1001',
            'amount' => 1500.00,
            'currency' => 'INR',
            'status' => 'captured',
            'webhook_payload' => ['event' => 'order.paid'],
        ]);

        $this->assertGreaterThan(0, $paymentCapturedId);
        $this->assertSame($paymentCapturedId, $orderPaidId);
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE gateway = 'razorpay' AND gateway_payment_id = 'pay_rzp_1001' AND status = 'captured'")->fetchColumn());
        $this->assertSame(150000, (int)round((float)$pdo->query("SELECT SUM(amount) FROM payment_transactions WHERE gateway = 'razorpay' AND gateway_payment_id = 'pay_rzp_1001' AND status = 'captured'")->fetchColumn() * 100));

        $conflictId = PaymentManager::recordTransaction([
            'order_number' => 'DT-RZP-DEDUP-1001',
            'gateway' => 'razorpay',
            'gateway_order_id' => 'order_rzp_1001',
            'gateway_payment_id' => 'pay_rzp_1001',
            'gateway_event_id' => 'evt_conflicting_amount_1001',
            'amount' => 1600.00,
            'currency' => 'INR',
            'status' => 'captured',
        ]);
        $this->assertSame(0, $conflictId, 'A reused provider payment ID with different amount must not create or overwrite a ledger capture.');
    }

    public function testStoredDuplicateCaptureVerificationRequiresPaidOrderAndExactSavedAttempt(): void
    {
        $pdo = $this->createSqliteDatabase();
        $pdo->exec("INSERT INTO orders (order_number, payment_status) VALUES ('DT-DUP-VERIFY-01', 'paid')");
        $pdo->exec("INSERT INTO payment_transactions (order_number, gateway, amount, currency, status, gateway_order_id) VALUES ('DT-DUP-VERIFY-01', 'cashfree', 1250.00, 'INR', 'pending', 'cf_order_saved_01')");

        $this->assertTrue(PaymentManager::verifyStoredDuplicateCapture('DT-DUP-VERIFY-01', 'cashfree', 'cf_order_saved_01', 1250.00));
        $this->assertFalse(PaymentManager::verifyStoredDuplicateCapture('DT-DUP-VERIFY-01', 'cashfree', 'cf_order_saved_01', 1250.01));
        $this->assertFalse(PaymentManager::verifyStoredDuplicateCapture('DT-DUP-VERIFY-01', 'cashfree', 'cf_order_other_01', 1250.00));

        $pdo->exec("INSERT INTO orders (order_number, payment_status) VALUES ('DT-DUP-VERIFY-02', 'pending')");
        $pdo->exec("INSERT INTO payment_transactions (order_number, gateway, amount, currency, status, gateway_order_id) VALUES ('DT-DUP-VERIFY-02', 'cashfree', 1250.00, 'INR', 'pending', 'cf_order_saved_02')");
        $this->assertFalse(PaymentManager::verifyStoredDuplicateCapture('DT-DUP-VERIFY-02', 'cashfree', 'cf_order_saved_02', 1250.00));
        $this->assertFalse(PaymentManager::verifyStoredDuplicateCapture('DT-DUP-VERIFY-01', 'direct_upi', 'cf_order_saved_01', 1250.00));
    }

    public function testVerifiedDuplicateCaptureIsRecordedOnceWithoutOverwritingOrReducingStockAgain(): void
    {
        $pdo = $this->createSqliteDatabase();
        $pdo->exec("INSERT INTO products (id, sku, title, stock_qty) VALUES (90, 'SKU-DUP-CAPTURE', 'Duplicate Capture Test', 5)");
        $pdo->exec("INSERT INTO orders (id, order_number, payment_status) VALUES (90, 'DT-DUP-CAPTURE-01', 'pending')");
        $pdo->exec("INSERT INTO order_items (order_id, product_id, quantity) VALUES (90, 90, 2)");
        $pdo->exec("INSERT INTO payment_transactions (order_number, gateway, payment_method, amount, currency, status, gateway_order_id) VALUES ('DT-DUP-CAPTURE-01', 'razorpay', 'card', 100.00, 'INR', 'pending', 'rzp_order_01')");

        $first = PaymentManager::commitVerifiedCapture('DT-DUP-CAPTURE-01', 'razorpay', 'rzp_order_01', 'pay_primary_01', 100.00, 'INR', 'signature-primary');
        $this->assertTrue($first['success']);
        $this->assertFalse($first['already_paid']);
        $this->assertFalse($first['refund_review_required']);
        $this->assertSame(3, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 90')->fetchColumn());

        $pdo->exec("INSERT INTO payment_transactions (order_number, gateway, payment_method, amount, currency, status, gateway_order_id) VALUES ('DT-DUP-CAPTURE-01', 'cashfree', 'card', 100.00, 'INR', 'pending', 'cf_order_01')");
        $second = PaymentManager::commitVerifiedCapture('DT-DUP-CAPTURE-01', 'cashfree', 'cf_order_01', 'cf_payment_extra_01', 100.00);
        $this->assertTrue($second['success']);
        $this->assertTrue($second['already_paid']);
        $this->assertTrue($second['duplicate_capture']);
        $this->assertTrue($second['refund_review_required']);

        $pdo->exec("INSERT INTO payment_transactions (order_number, gateway, payment_method, amount, currency, status, gateway_order_id) VALUES ('DT-DUP-CAPTURE-01', 'cashfree', 'card', 100.00, 'INR', 'pending', 'cf_order_01')");
        $third = PaymentManager::commitVerifiedCapture('DT-DUP-CAPTURE-01', 'cashfree', 'cf_order_01', 'cf_payment_extra_02', 100.00);
        $this->assertTrue($third['success']);
        $this->assertTrue($third['refund_review_required']);

        $this->assertSame('pay_primary_01', (string)$pdo->query("SELECT gateway_payment_id FROM orders WHERE order_number = 'DT-DUP-CAPTURE-01'")->fetchColumn());
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE gateway = 'razorpay' AND gateway_payment_id = 'pay_primary_01' AND status = 'captured'")->fetchColumn());
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE gateway = 'cashfree' AND gateway_payment_id = 'cf_payment_extra_01' AND status = 'captured'")->fetchColumn());
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE gateway = 'cashfree' AND gateway_payment_id = 'cf_payment_extra_02' AND status = 'captured'")->fetchColumn());

        $retry = PaymentManager::commitVerifiedCapture('DT-DUP-CAPTURE-01', 'cashfree', 'cf_order_01', 'cf_payment_extra_01', 100.00);
        $this->assertTrue($retry['success']);
        $this->assertSame(3, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 90')->fetchColumn());
        $notes = (string)$pdo->query("SELECT notes FROM orders WHERE order_number = 'DT-DUP-CAPTURE-01'")->fetchColumn();
        $this->assertSame(1, substr_count($notes, '[duplicate_payment_capture_refund_required]'));
    }

    public function testVerifiedCaptureRemainsDurableWhenInventorySettlementFailsAndCanBeRetried(): void
    {
        $pdo = $this->createSqliteDatabase();
        $pdo->exec("INSERT INTO products (id, sku, title, stock_qty) VALUES (91, 'SKU-CAPTURE-RECOVERY', 'Capture Recovery Test', 5)");
        $pdo->exec("INSERT INTO orders (id, order_number, payment_status) VALUES (91, 'DT-CAPTURE-RECOVERY-01', 'pending')");
        $pdo->exec("INSERT INTO order_items (order_id, product_id, quantity) VALUES (91, 91, 2)");
        $pdo->exec("INSERT INTO payment_transactions (order_number, gateway, payment_method, amount, currency, status, gateway_order_id) VALUES ('DT-CAPTURE-RECOVERY-01', 'razorpay', 'card', 100.00, 'INR', 'pending', 'rzp_recovery_01')");
        $pdo->exec("CREATE TRIGGER reject_capture_recovery_stock BEFORE UPDATE OF stock_qty ON products WHEN OLD.id = 91 BEGIN SELECT RAISE(ABORT, 'simulated inventory write failure'); END");

        $failedSettlement = PaymentManager::commitVerifiedCapture('DT-CAPTURE-RECOVERY-01', 'razorpay', 'rzp_recovery_01', 'pay_recovery_01', 100.00, 'INR', 'signature-recovery');
        $this->assertTrue($failedSettlement['success']);
        $this->assertTrue($failedSettlement['capture_recorded']);
        $this->assertTrue($failedSettlement['reconciliation_required']);
        $this->assertSame('pending', (string)$pdo->query("SELECT payment_status FROM orders WHERE order_number = 'DT-CAPTURE-RECOVERY-01'")->fetchColumn());
        $this->assertSame(5, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 91')->fetchColumn());
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'DT-CAPTURE-RECOVERY-01' AND gateway_payment_id = 'pay_recovery_01' AND status = 'captured'")->fetchColumn());
        $this->assertSame(0, (int)$pdo->query("SELECT COUNT(*) FROM inventory_ledger WHERE reference_id = 'DT-CAPTURE-RECOVERY-01'")->fetchColumn());

        $pdo->exec('DROP TRIGGER reject_capture_recovery_stock');
        $retriedSettlement = PaymentManager::commitVerifiedCapture('DT-CAPTURE-RECOVERY-01', 'razorpay', 'rzp_recovery_01', 'pay_recovery_01', 100.00, 'INR', 'signature-recovery');
        $this->assertTrue($retriedSettlement['success']);
        $this->assertTrue($retriedSettlement['capture_recorded']);
        $this->assertFalse($retriedSettlement['reconciliation_required']);
        $this->assertSame('paid', (string)$pdo->query("SELECT payment_status FROM orders WHERE order_number = 'DT-CAPTURE-RECOVERY-01'")->fetchColumn());
        $this->assertSame(3, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 91')->fetchColumn());
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM payment_transactions WHERE order_number = 'DT-CAPTURE-RECOVERY-01' AND gateway_payment_id = 'pay_recovery_01' AND status = 'captured'")->fetchColumn());
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM inventory_ledger WHERE reference_id = 'DT-CAPTURE-RECOVERY-01'")->fetchColumn());
    }

    public function testCancellationDetectionUsesEveryPersistedOrderStatusColumn(): void
    {
        $this->assertFalse(PaymentManager::isCancelledOrderRow(['fulfillment_status' => 'processing', 'order_status' => 'packed', 'status' => 'pending']));
        $this->assertTrue(PaymentManager::isCancelledOrderRow(['fulfillment_status' => 'cancelled', 'order_status' => 'processing']));
        $this->assertTrue(PaymentManager::isCancelledOrderRow(['fulfillment_status' => 'processing', 'order_status' => 'cancelled']));
        $this->assertTrue(PaymentManager::isCancelledOrderRow(['fulfillment_status' => 'processing', 'status' => 'cancelled']));
    }

    public function testInMemorySqliteMarkOrderPaidAndAdjustStock(): void
    {
        $pdo = $this->createSqliteDatabase();

        // 1. Insert product with stock_qty = 100
        $pdo->exec("INSERT INTO products (id, title, stock_qty) VALUES (1, 'Kanjivaram Silk Saree', 100)");

        // 2. Insert order
        $pdo->exec("INSERT INTO orders (id, order_number, payment_status) VALUES (50, 'DT-ORD-AUDIT-01', 'pending')");

        // 3. Insert order item for product 1 with quantity 15
        $pdo->exec("INSERT INTO order_items (order_id, product_id, quantity) VALUES (50, 1, 15)");

        $res = PaymentManager::markOrderPaidAndAdjustStock('DT-ORD-AUDIT-01', 'razorpay', 'pay_RAZORPAY_7788');
        $this->assertTrue($res);

        // Verify order payment status updated
        $order = $pdo->query("SELECT payment_status, payment_gateway, gateway_payment_id FROM orders WHERE id = 50")->fetch();
        $this->assertEquals('paid', $order['payment_status']);
        $this->assertEquals('razorpay', $order['payment_gateway']);
        $this->assertEquals('pay_RAZORPAY_7788', $order['gateway_payment_id']);

        // Verify product stock decremented from 100 to 85
        $stock = (int)$pdo->query("SELECT stock_qty FROM products WHERE id = 1")->fetchColumn();
        $this->assertEquals(85, $stock);

        // Verify idempotency: duplicate webhook / callback must not double-decrement stock
        $res2 = PaymentManager::markOrderPaidAndAdjustStock('DT-ORD-AUDIT-01', 'razorpay', 'pay_RAZORPAY_7788');
        $this->assertTrue($res2);
        $stockAfterRetry = (int)$pdo->query("SELECT stock_qty FROM products WHERE id = 1")->fetchColumn();
        $this->assertEquals(85, $stockAfterRetry);
    }

    public function testInMemorySqliteSaveAndGetGatewayConfig(): void
    {
        $this->createSqliteDatabase();

        $saved = PaymentManager::saveGatewayConfig('direct_upi', [
            'name' => 'Custom Lightning Fast UPI',
            'description' => 'Direct bank transfer via UPI QR',
            'is_active' => 1,
            'is_recommended' => 1,
            'config' => [
                'upi_vpa' => 'master@icici',
                'upi_name' => 'DT Brands Surat',
                'mcc' => '5691'
            ]
        ]);
        $this->assertTrue($saved);

        $retrieved = PaymentManager::getGateway('direct_upi');
        $this->assertNotNull($retrieved);
        $this->assertEquals('Custom Lightning Fast UPI', $retrieved['name']);
        $this->assertEquals(1, $retrieved['is_active']);
        $this->assertEquals('master@icici', $retrieved['config']['upi_vpa']);
    }

    public function testCodConfigurationDefaults(): void
    {
        $cod = PaymentManager::getGateway('cod');
        $this->assertNotNull($cod);
        $cfg = $cod['config'] ?? [];

        $this->assertArrayHasKey('min_order', $cfg);
        $this->assertArrayHasKey('max_order', $cfg);
        $this->assertGreaterThan(0, (float)$cfg['min_order']);
        $this->assertGreaterThan((float)$cfg['min_order'], (float)$cfg['max_order']);
    }

    public function testWhatsAppPayConfigurationDefaults(): void
    {
        $waPay = PaymentManager::getGateway('whatsapp_pay');
        $this->assertNotNull($waPay);
        $cfg = $waPay['config'] ?? [];

        $this->assertArrayHasKey('phone', $cfg);
        $this->assertEquals('917046363528', $cfg['phone']);
    }
}
