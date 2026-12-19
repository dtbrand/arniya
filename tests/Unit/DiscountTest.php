<?php
namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;
use DTBrand\DiscountEngine;
use DTBrand\Database;

/**
 * DiscountTest — Comprehensive validations for the live coupon engine.
 *
 * Tests contract adherence, offline resilience, SQL coupon validation,
 * percentage caps, flat discounts, minimum order requirements, and expiry checks.
 */
class DiscountTest extends TestCase
{
    private ?\PDO $testPdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->testPdo = $this->createTestDatabase();
    }

    protected function tearDown(): void
    {
        Database::setPdo(null, true);
        $this->testPdo = null;
        parent::tearDown();
    }

    private function createTestDatabase(): \PDO
    {
        $pdo = dt_test_sqlite_pdo();
        $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $pdo->exec("
            CREATE TABLE coupons (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT NOT NULL,
                discount_type TEXT NOT NULL,
                discount_value REAL NOT NULL,
                min_order_value REAL DEFAULT 0,
                max_discount REAL DEFAULT 0,
                status TEXT DEFAULT 'active',
                usage_limit INTEGER DEFAULT 1000,
                used_count INTEGER DEFAULT 0,
                times_used INTEGER DEFAULT 0,
                per_user_limit INTEGER DEFAULT 0,
                channel TEXT DEFAULT 'all',
                starts_at TEXT DEFAULT NULL,
                expires_at TEXT DEFAULT NULL
            )
        ");
        $pdo->exec("
            CREATE TABLE coupon_usages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                coupon_id INTEGER NULL,
                coupon_code TEXT NOT NULL,
                order_id INTEGER NULL,
                order_number TEXT NULL,
                customer_id INTEGER NULL,
                customer_phone TEXT NULL,
                customer_name TEXT NULL,
                order_subtotal REAL DEFAULT 0,
                discount_amount REAL DEFAULT 0,
                channel TEXT DEFAULT 'customer',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            );
            CREATE TABLE coupon_audit_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                coupon_id INTEGER NULL,
                coupon_code TEXT NOT NULL,
                action TEXT NOT NULL,
                actor TEXT DEFAULT 'Admin',
                ip_address TEXT NULL,
                details TEXT NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            );
        ");
        $pdo->exec("
            INSERT INTO coupons (code, discount_type, discount_value, min_order_value, max_discount, status) VALUES
            ('SAVE10', 'percentage', 10, 1000, 0, 'active'),
            ('FLAT500', 'flat', 500, 2000, 0, 'active'),
            ('MEGA50CAP', 'percentage', 50, 1000, 1500, 'active'),
            ('EXPIRED20', 'percentage', 20, 500, 0, 'expired')
        ");
        return $pdo;
    }

    public function testEmptyCodeIsRejected(): void
    {
        $result = DiscountEngine::applyCoupon('', 5000.0);
        $this->assertFalse($result['valid']);
        $this->assertEquals(0.0, $result['discount']);
        $this->assertStringContainsString('enter a coupon', strtolower((string)($result['message'] ?? '')));
    }

    public function testInvalidCouponReturnsFalse(): void
    {
        Database::setPdo($this->testPdo);
        $result = DiscountEngine::applyCoupon('NOPE_' . bin2hex(random_bytes(4)), 5000.0);
        $this->assertFalse($result['valid']);
        $this->assertEquals(0.0, $result['discount']);
        $this->assertStringContainsString('invalid or expired', strtolower((string)($result['message'] ?? '')));
    }

    public function testUnreachableDatabaseReturnsExplicitInvalid(): void
    {
        Database::setPdo(null, true);
        $result = DiscountEngine::applyCoupon('SAVE10', 5000.0);
        $this->assertFalse($result['valid']);
        $this->assertEquals(0.0, $result['discount']);
        $this->assertStringContainsString('unavailable', strtolower((string)($result['message'] ?? '')));
    }

    public function testApplyPercentageCouponWithoutCap(): void
    {
        Database::setPdo($this->testPdo);
        $result = DiscountEngine::applyCoupon('SAVE10', 5000.0);
        $this->assertTrue($result['valid']);
        $this->assertEquals(500.0, $result['discount']);
        $this->assertEquals('SAVE10', $result['code']);
        $this->assertStringContainsString('500.00', $result['message']);
    }

    public function testApplyPercentageCouponWithCap(): void
    {
        Database::setPdo($this->testPdo);
        // 50% of 10000 = 5000, but capped at 1500
        $result = DiscountEngine::applyCoupon('MEGA50CAP', 10000.0);
        $this->assertTrue($result['valid']);
        $this->assertEquals(1500.0, $result['discount']);
    }

    public function testApplyFlatCoupon(): void
    {
        Database::setPdo($this->testPdo);
        $result = DiscountEngine::applyCoupon('FLAT500', 3000.0);
        $this->assertTrue($result['valid']);
        $this->assertEquals(500.0, $result['discount']);
    }

    public function testFlatCouponDoesNotExceedSubtotal(): void
    {
        Database::setPdo($this->testPdo);
        // If subtotal is 400 and flat coupon is 500, discount capped at 400
        $this->testPdo->exec("INSERT INTO coupons (code, discount_type, discount_value, min_order_value, max_discount, status) VALUES ('FLATSMALL', 'flat', 500, 100, 0, 'active')");
        $result = DiscountEngine::applyCoupon('FLATSMALL', 400.0);
        $this->assertTrue($result['valid']);
        $this->assertEquals(400.0, $result['discount']);
    }

    public function testMinimumOrderValueEnforced(): void
    {
        Database::setPdo($this->testPdo);
        // FLAT500 requires min 2000; test with 1500
        $result = DiscountEngine::applyCoupon('FLAT500', 1500.0);
        $this->assertFalse($result['valid']);
        $this->assertEquals(0.0, $result['discount']);
        $this->assertStringContainsString('minimum order value', strtolower((string)($result['message'] ?? '')));
    }

    public function testExpiredCouponRejected(): void
    {
        Database::setPdo($this->testPdo);
        $result = DiscountEngine::applyCoupon('EXPIRED20', 2000.0);
        $this->assertFalse($result['valid']);
        $this->assertEquals(0.0, $result['discount']);
        $this->assertStringContainsString('invalid or expired', strtolower((string)($result['message'] ?? '')));
    }

    public function testCodeNormalizationCaseAndWhitespace(): void
    {
        Database::setPdo($this->testPdo);
        $result = DiscountEngine::applyCoupon('  save10  ', 5000.0);
        $this->assertTrue($result['valid']);
        $this->assertEquals(500.0, $result['discount']);
        $this->assertEquals('SAVE10', $result['code']);
    }

    public function testGetActiveCoupons(): void
    {
        Database::setPdo($this->testPdo);
        $coupons = DiscountEngine::getActiveCoupons();
        $this->assertIsArray($coupons);
        // Must contain active coupons, not expired
        $codes = array_column($coupons, 'code');
        $this->assertContains('SAVE10', $codes);
        $this->assertContains('FLAT500', $codes);
        $this->assertContains('MEGA50CAP', $codes);
        $this->assertNotContains('EXPIRED20', $codes);
    }

    public function testRedemptionRechecksGlobalAndPerUserLimitsInsideTheTransaction(): void
    {
        Database::setPdo($this->testPdo);
        $this->testPdo->exec("INSERT INTO coupons (code, discount_type, discount_value, usage_limit, per_user_limit) VALUES
            ('LOCKED-OUT', 'flat', 100, 1, 10),
            ('USER-ONCE', 'flat', 100, 10, 1)");

        $globalPreviewA = DiscountEngine::applyCoupon('LOCKED-OUT', 1000.0, null, 'customer', '9825012345', 10);
        $globalPreviewB = DiscountEngine::applyCoupon('LOCKED-OUT', 1000.0, null, 'customer', '9825098765', 11);
        self::assertTrue($globalPreviewA['valid']);
        self::assertTrue($globalPreviewB['valid'], 'Both previews can be valid before either checkout commits.');
        self::assertTrue(DiscountEngine::recordRedemption('LOCKED-OUT', 1, 'ORDER-LIMIT-A', 10, '9825012345', 'A', 100.0, 1000.0));
        self::assertFalse(DiscountEngine::recordRedemption('LOCKED-OUT', 2, 'ORDER-LIMIT-B', 11, '9825098765', 'B', 100.0, 1000.0));
        self::assertSame(1, (int)$this->testPdo->query("SELECT used_count FROM coupons WHERE code = 'LOCKED-OUT'")->fetchColumn());
        self::assertSame(1, (int)$this->testPdo->query("SELECT COUNT(*) FROM coupon_usages WHERE coupon_code = 'LOCKED-OUT'")->fetchColumn());

        $userPreviewA = DiscountEngine::applyCoupon('USER-ONCE', 1000.0, null, 'customer', '9825012345', 10);
        $userPreviewB = DiscountEngine::applyCoupon('USER-ONCE', 1000.0, null, 'customer', '9825012345', 10);
        self::assertTrue($userPreviewA['valid']);
        self::assertTrue($userPreviewB['valid'], 'Concurrent/stale previews can both pass before redemption is recorded.');
        self::assertTrue(DiscountEngine::recordRedemption('USER-ONCE', 3, 'ORDER-USER-A', 10, '9825012345', 'A', 100.0, 1000.0));
        self::assertFalse(DiscountEngine::recordRedemption('USER-ONCE', 4, 'ORDER-USER-B', 10, '9825012345', 'A', 100.0, 1000.0));
        self::assertSame(1, (int)$this->testPdo->query("SELECT used_count FROM coupons WHERE code = 'USER-ONCE'")->fetchColumn());
        self::assertSame(1, (int)$this->testPdo->query("SELECT COUNT(*) FROM coupon_usages WHERE coupon_code = 'USER-ONCE'")->fetchColumn());
    }

    public function testPerUserCouponLookupFailsClosedWhenUsageLedgerCannotBeRead(): void
    {
        Database::setPdo($this->testPdo);
        $this->testPdo->exec("INSERT INTO coupons (code, discount_type, discount_value, per_user_limit) VALUES ('LEDGER-DOWN', 'flat', 100, 1)");
        $this->testPdo->exec('DROP TABLE coupon_usages');

        $result = DiscountEngine::applyCoupon('LEDGER-DOWN', 1000.0, null, 'customer', '9825012345', 10);

        self::assertFalse($result['valid']);
        self::assertSame(0.0, $result['discount']);
        self::assertStringContainsString('unavailable', strtolower((string)$result['message']));
    }

    public function testFormatDiscountBadge(): void
    {
        $flatCoupon = ['discount_type' => 'flat', 'discount_value' => 500.0];
        $this->assertEquals('₹500 FLAT OFF', DiscountEngine::formatDiscountBadge($flatCoupon));

        $percentWithCap = ['discount_type' => 'percentage', 'discount_value' => 15.0, 'max_discount' => 1000.0];
        $this->assertEquals('15% OFF (Up to ₹1,000)', DiscountEngine::formatDiscountBadge($percentWithCap));

        $purePercent = ['discount_type' => 'percentage', 'discount_value' => 10.0, 'max_discount' => 0.0];
        $this->assertEquals('10% OFF', DiscountEngine::formatDiscountBadge($purePercent));
    }

    public function testCalculateCartDiscountReturnsNumeric(): void
    {
        Database::setPdo($this->testPdo);
        $disc = DiscountEngine::calculateCartDiscount('SAVE10', 5000.0);
        $this->assertEquals(500.0, $disc);

        $discInvalid = DiscountEngine::calculateCartDiscount('INVALID_CODE', 10000.0);
        $this->assertEquals(0.0, $discInvalid);
    }
}
