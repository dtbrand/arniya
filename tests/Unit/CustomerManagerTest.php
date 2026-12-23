<?php

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;
use DTBrand\CustomerManager;
use DTBrand\Database;
use PDO;

/**
 * CustomerManagerTest — Enterprise Unit Test Suite for Customer & B2B Partner Identity Engine.
 * 
 * Verifies:
 * 1. Offline mock fail-closed contracts (honest empty arrays and rejected mutations rather than fabricated state).
 * 2. In-memory SQLite lifecycle: customer creation, bcrypt hashing, duplicate phone prevention, and address persistence.
 * 3. Targeted lookups (getById), type filtering (getByType: wholesale, reseller, retail), and full roster retrieval.
 * 4. Safe updates with ENUM validation for type & status.
 * 5. Trade approval workflow (pending -> active) and credit limit extensions.
 * 6. Clean cascaded deletion of customers and associated address rows.
 * 7. B2B financial metrics and CRM statistics aggregation.
 */
class CustomerManagerTest extends TestCase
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
     * Build an in-memory SQLite database matching DT Brand's customer & address schema.
     */
    private function createSqliteDatabase(): PDO
    {
        $pdo = dt_test_sqlite_pdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // Register MySQL compatibility functions
        dt_test_sqlite_create_function($pdo, 'NOW', static fn() => date('Y-m-d H:i:s'));
        dt_test_sqlite_create_function($pdo, 'now', static fn() => date('Y-m-d H:i:s'));

        $pdo->exec("
            CREATE TABLE customers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                business_name TEXT DEFAULT NULL,
                phone TEXT NOT NULL UNIQUE,
                email TEXT DEFAULT '',
                password_hash TEXT NOT NULL,
                gstin TEXT DEFAULT '',
                gst_verified INTEGER DEFAULT 0,
                pan TEXT DEFAULT '',
                kyc_status TEXT DEFAULT 'unverified',
                type TEXT DEFAULT 'retail',
                requested_trade_type TEXT DEFAULT NULL,
                tier TEXT DEFAULT '',
                city TEXT DEFAULT '',
                state TEXT DEFAULT '',
                credit_limit REAL DEFAULT 0.0,
                outstanding_balance REAL DEFAULT 0.0,
                total_orders INTEGER DEFAULT 0,
                lifetime_spend REAL DEFAULT 0.0,
                commission_rate REAL DEFAULT 0.0,
                status TEXT DEFAULT 'active',
                created_at TEXT
            );

            CREATE TABLE addresses (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                recipient_name TEXT NOT NULL,
                phone TEXT NOT NULL,
                address_line1 TEXT NOT NULL,
                address_line2 TEXT DEFAULT '',
                city TEXT NOT NULL,
                state TEXT NOT NULL,
                pincode TEXT NOT NULL,
                address_type TEXT DEFAULT 'home',
                is_default INTEGER DEFAULT 1,
                created_at TEXT
            );

            CREATE TABLE orders (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, order_number TEXT);
            CREATE TABLE order_returns (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, return_number TEXT);
            CREATE TABLE wallets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                balance REAL NOT NULL DEFAULT 0,
                pending_payout REAL NOT NULL DEFAULT 0,
                lifetime_earned REAL NOT NULL DEFAULT 0
            );
            CREATE TABLE wallet_transactions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                wallet_id INTEGER NOT NULL,
                customer_id INTEGER NOT NULL,
                amount REAL NOT NULL DEFAULT 0
            );
        ");

        $this->sqlitePdo = $pdo;
        Database::setPdo($pdo, false);
        return $pdo;
    }

    public function testGetAllOfflineReturnsEmptyArray(): void
    {
        $customers = CustomerManager::getAll();
        $this->assertIsArray($customers);
        $this->assertEmpty($customers, 'Offline database must return empty customer list rather than sample identities.');
    }

    public function testGetByIdOfflineReturnsNull(): void
    {
        $this->assertNull(CustomerManager::getById(1));
        $this->assertNull(CustomerManager::getById(-1));
    }

    public function testCreateRequiresNameAndPhone(): void
    {
        $resNoName = CustomerManager::create(['phone' => '9876543210']);
        $this->assertFalse($resNoName['success']);
        $this->assertStringContainsString('name is required', $resNoName['message']);

        $resNoPhone = CustomerManager::create(['name' => 'Boutique Owner']);
        $this->assertFalse($resNoPhone['success']);
        $this->assertStringContainsString('phone number is required', $resNoPhone['message']);
    }

    public function testCreateOfflineFailsGracefully(): void
    {
        $res = CustomerManager::create([
            'name' => 'Offline Shopper',
            'phone' => '9876543210'
        ]);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('database is unavailable', $res['message']);
    }

    public function testUpdateOfflineFailsGracefully(): void
    {
        $res = CustomerManager::update(1, ['name' => 'New Name']);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('database is unavailable', $res['message']);
    }

    public function testDeleteOfflineReturnsFalse(): void
    {
        $this->assertFalse(CustomerManager::delete(1));
        $this->assertFalse(CustomerManager::delete(-1));
    }

    public function testUpdateStatusOfflineReturnsFalse(): void
    {
        $this->assertFalse(CustomerManager::updateStatus(1, 'active'));
    }

    public function testInMemorySqliteCreateCustomerAndVerify(): void
    {
        $pdo = $this->createSqliteDatabase();

        $res = CustomerManager::create([
            'name' => 'Radhika Textiles',
            'phone' => '9876512345',
            'email' => 'radhika@surattextiles.in',
            'type' => 'wholesale',
            'tier' => 'Diamond Elite',
            'city' => 'Surat',
            'state' => 'Gujarat',
            'business_name' => 'Radhika Textile House',
            'gstin' => '24AAACT1234F1Z5',
            'pan' => 'AAACT1234F',
            'credit_limit' => 150000.0,
            'address' => 'Shop 42, Millenium Textile Market, Ring Road',
            'pincode' => '395002'
        ]);

        $this->assertTrue($res['success']);
        $this->assertGreaterThan(0, $res['id']);

        // Verify database customer row
        $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->execute([$res['id']]);
        $cust = $stmt->fetch();

        $this->assertNotEmpty($cust);
        $this->assertEquals('Radhika Textiles', $cust['name']);
        $this->assertEquals('9876512345', $cust['phone']);
        $this->assertEquals('wholesale', $cust['type']);
        $this->assertEquals('pending', $cust['status']);
        $this->assertEquals('pending', $cust['kyc_status']);
        $this->assertEquals('24AAACT1234F1Z5', $cust['gstin']);
        $this->assertEquals('Radhika Textile House', $cust['business_name']);
        $this->assertEquals('AAACT1234F', $cust['pan']);
        $this->assertEquals('pending', $cust['status']);
        $this->assertEquals('pending', $cust['kyc_status']);
        $this->assertEquals(150000.0, (float)$cust['credit_limit']);

        // Verify address row was saved
        $addrStmt = $pdo->prepare("SELECT * FROM addresses WHERE customer_id = ?");
        $addrStmt->execute([$res['id']]);
        $addr = $addrStmt->fetch();

        $this->assertNotEmpty($addr);
        $this->assertEquals('Shop 42, Millenium Textile Market, Ring Road', $addr['address_line1']);
        $this->assertEquals('395002', $addr['pincode']);
        $this->assertEquals('warehouse', $addr['address_type']);
    }

    public function testInMemorySqliteDuplicatePhoneRejected(): void
    {
        $this->createSqliteDatabase();

        $c1 = CustomerManager::create(['name' => 'User One', 'phone' => '9800000001']);
        $this->assertTrue($c1['success']);

        $c2 = CustomerManager::create(['name' => 'User Two', 'phone' => '9800000001']);
        $this->assertFalse($c2['success']);
        $this->assertStringContainsString('already exists', $c2['message']);
    }

    public function testApplicationCustomerAliasPersistsAsRetailEnum(): void
    {
        $pdo = $this->createSqliteDatabase();

        $created = CustomerManager::create([
            'name' => 'Retail Alias Customer',
            'phone' => '9800000099',
            'type' => 'customer',
        ]);

        $this->assertTrue($created['success']);
        $stmt = $pdo->prepare('SELECT type FROM customers WHERE id = ?');
        $stmt->execute([$created['id']]);
        $this->assertSame('retail', $stmt->fetchColumn());
    }

    public function testInMemorySqliteGetByIdAndGetAll(): void
    {
        $this->createSqliteDatabase();

        $c1 = CustomerManager::create(['name' => 'Meera Patel', 'phone' => '9800000002', 'city' => 'Ahmedabad']);
        $c2 = CustomerManager::create(['name' => 'Ananya Sharma', 'phone' => '9800000003', 'city' => 'Jaipur']);

        $all = CustomerManager::getAll();
        $this->assertCount(2, $all);
        $this->assertEquals('Meera Patel', $all[0]['name']);
        $this->assertEquals('Ananya Sharma', $all[1]['name']);

        $fetched = CustomerManager::getById($c1['id']);
        $this->assertNotNull($fetched);
        $this->assertEquals('Meera Patel', $fetched['name']);
        $this->assertEquals('Ahmedabad', $fetched['city']);
    }

    public function testInMemorySqliteGetByType(): void
    {
        $this->createSqliteDatabase();

        CustomerManager::create(['name' => 'Wholesale Mart', 'phone' => '9811111111', 'type' => 'wholesale']);
        CustomerManager::create(['name' => 'Boutique Reseller', 'phone' => '9822222222', 'type' => 'reseller']);
        CustomerManager::create(['name' => 'Retail Customer', 'phone' => '9833333333', 'type' => 'retail']);

        $wholesale = CustomerManager::getByType('wholesale');
        $this->assertCount(1, $wholesale);
        $this->assertEquals('Wholesale Mart', $wholesale[0]['name']);

        $resellers = CustomerManager::getByType('reseller');
        $this->assertCount(1, $resellers);
        $this->assertEquals('Boutique Reseller', $resellers[0]['name']);

        $retail = CustomerManager::getByType('retail');
        $this->assertCount(1, $retail);
        $this->assertEquals('Retail Customer', $retail[0]['name']);
    }

    public function testInMemorySqliteUpdateCustomerFields(): void
    {
        $pdo = $this->createSqliteDatabase();

        $c = CustomerManager::create(['name' => 'Original Name', 'phone' => '9844444444']);
        $id = $c['id'];

        $up = CustomerManager::update($id, [
            'name' => 'Updated Boutique Name',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'gstin' => '27ABCDE1234F1Z5'
        ]);

        $this->assertTrue($up['success']);

        $row = CustomerManager::getById($id);
        $this->assertEquals('Updated Boutique Name', $row['name']);
        $this->assertEquals('Mumbai', $row['city']);
        $this->assertEquals('Maharashtra', $row['state']);
        $this->assertEquals('27ABCDE1234F1Z5', $row['gstin']);
    }

    public function testTradeIdentityEditsResetKycAndWithdrawStaleGstVerification(): void
    {
        $this->createSqliteDatabase();
        $created = CustomerManager::create([
            'name' => 'Trade Contact',
            'business_name' => 'Original Textile House',
            'phone' => '9844444491',
            'type' => 'wholesale',
        ]);
        $id = (int)$created['id'];

        $this->assertTrue(CustomerManager::update($id, [
            'business_name' => 'Original Textile House',
            'gstin' => '24AAAAA0000A1Z5',
            'pan' => 'ABCDE1234F',
        ])['success']);
        $this->assertTrue(CustomerManager::updateKycStatus($id, 'verified'));
        $this->assertTrue(CustomerManager::updateStatus($id, 'active'));

        $sameIdentity = CustomerManager::update($id, [
            'business_name' => 'Original Textile House',
            'gstin' => '24AAAAA0000A1Z5',
            'pan' => 'ABCDE1234F',
        ]);
        $this->assertTrue($sameIdentity['success']);
        $this->assertSame('verified', CustomerManager::getById($id)['kyc_status']);
        $this->assertSame('active', CustomerManager::getById($id)['status']);
        $this->assertTrue(CustomerManager::getById($id)['gst_verified']);

        $businessNameChanged = CustomerManager::update($id, ['business_name' => 'Updated Textile House']);
        $this->assertTrue($businessNameChanged['success']);
        $afterBusinessChange = CustomerManager::getById($id);
        $this->assertSame('pending', $afterBusinessChange['kyc_status']);
        $this->assertSame('pending', $afterBusinessChange['status']);
        $this->assertTrue($afterBusinessChange['gst_verified'], 'Changing the firm name starts KYC review while retaining verification of the unchanged GSTIN itself.');

        $this->assertTrue(CustomerManager::updateKycStatus($id, 'verified'));
        $this->assertTrue(CustomerManager::updateStatus($id, 'active'));
        $gstinChanged = CustomerManager::update($id, ['gstin' => '24BBBBB1111B1Z6']);
        $this->assertTrue($gstinChanged['success']);
        $afterGstinChange = CustomerManager::getById($id);
        $this->assertSame('pending', $afterGstinChange['kyc_status']);
        $this->assertSame('pending', $afterGstinChange['status']);
        $this->assertFalse($afterGstinChange['gst_verified']);
        $this->assertSame('ABCDE1234F', $afterGstinChange['pan']);
    }

    public function testTradeIdentityEditRejectsInvalidIdentifiersAndRemovingTheLastOne(): void
    {
        $this->createSqliteDatabase();
        $created = CustomerManager::create([
            'name' => 'Trade Contact',
            'phone' => '9844444492',
            'type' => 'reseller',
        ]);
        $id = (int)$created['id'];
        $this->assertTrue(CustomerManager::update($id, ['gstin' => '24AAAAA0000A1Z5'])['success']);

        $invalidGstin = CustomerManager::update($id, ['gstin' => 'not-a-gstin']);
        $invalidPan = CustomerManager::update($id, ['pan' => 'BAD-PAN']);
        $removeBoth = CustomerManager::update($id, ['gstin' => '', 'pan' => '']);
        $saved = CustomerManager::getById($id);

        $this->assertFalse($invalidGstin['success']);
        $this->assertFalse($invalidPan['success']);
        $this->assertFalse($removeBoth['success']);
        $this->assertSame('24AAAAA0000A1Z5', $saved['gstin']);
        $this->assertSame('', $saved['pan']);
    }

    public function testUpdateNormalizesFormattedIndianPhoneNumber(): void
    {
        $pdo = $this->createSqliteDatabase();
        $customer = CustomerManager::create(['name' => 'Phone Update Customer', 'phone' => '9844444444']);
        $id = $customer['id'];

        $result = CustomerManager::update($id, ['phone' => '+91 98765-43210']);

        $this->assertTrue($result['success']);
        $stmt = $pdo->prepare('SELECT phone FROM customers WHERE id = ?');
        $stmt->execute([$id]);
        $this->assertSame('9876543210', $stmt->fetchColumn());
        $this->assertSame($id, CustomerManager::getByPhone('+91 98765 43210')['id']);
    }

    public function testPhoneLookupRefreshesFoundMissingAndQueryErrorStates(): void
    {
        $pdo = $this->createSqliteDatabase();
        $customer = CustomerManager::create(['name' => 'Phone Lookup Customer', 'phone' => '9876543210']);

        $found = CustomerManager::getByPhone('+91 98765 43210');
        $this->assertSame($customer['id'], $found['id'] ?? null);
        $this->assertSame('found', CustomerManager::getLookupStatus());

        $this->assertNull(CustomerManager::getByPhone('9876500000'));
        $this->assertSame('not_found', CustomerManager::getLookupStatus());

        $pdo->exec('DROP TABLE customers');
        $this->assertNull(CustomerManager::getByPhone('9876543210'));
        $this->assertSame('query_error', CustomerManager::getLookupStatus());
    }

    public function testInvalidAndUnavailablePhoneLookupsDoNotRetainPreviousState(): void
    {
        $this->createSqliteDatabase();
        CustomerManager::create(['name' => 'Phone State Customer', 'phone' => '9876543210']);
        $this->assertNotNull(CustomerManager::getByPhone('+91 98765 43210'));
        $this->assertSame('found', CustomerManager::getLookupStatus());
        $this->assertNull(CustomerManager::getByPhone('123'));
        $this->assertSame('not_found', CustomerManager::getLookupStatus());

        Database::setPdo(null, true);
        $this->assertNull(CustomerManager::getByPhone('9876543210'));
        $this->assertSame('unavailable', CustomerManager::getLookupStatus());
    }

    public function testUpdateRejectsInvalidPhoneAndPreservesStoredIdentity(): void
    {
        $pdo = $this->createSqliteDatabase();
        $customer = CustomerManager::create(['name' => 'Phone Update Customer', 'phone' => '9844444444']);
        $id = $customer['id'];

        $result = CustomerManager::update($id, ['phone' => '123']);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('valid 10-digit Indian mobile number', $result['message']);
        $stmt = $pdo->prepare('SELECT phone FROM customers WHERE id = ?');
        $stmt->execute([$id]);
        $this->assertSame('9844444444', $stmt->fetchColumn());
    }

    public function testInMemorySqliteUpdateInvalidStatusOrTypeRejected(): void
    {
        $this->createSqliteDatabase();

        $c = CustomerManager::create(['name' => 'Status Test User', 'phone' => '9855555555']);
        $id = $c['id'];

        $upBadStatus = CustomerManager::update($id, ['status' => 'banned_user']);
        $this->assertFalse($upBadStatus['success']);
        $this->assertStringContainsString('Status must be active, pending or suspended', $upBadStatus['message']);

        $upBadType = CustomerManager::update($id, ['type' => 'invalid_role']);
        $this->assertFalse($upBadType['success']);
        $this->assertStringContainsString('Account type must be', $upBadType['message']);
    }

    public function testInMemorySqliteUpdateStatus(): void
    {
        $this->createSqliteDatabase();

        $c = CustomerManager::create(['name' => 'Pending Partner', 'phone' => '9866666666', 'status' => 'pending']);
        $id = $c['id'];

        // Approve trade account
        $res = CustomerManager::updateStatus($id, 'active');
        $this->assertTrue($res);

        $row = CustomerManager::getById($id);
        $this->assertEquals('active', $row['status']);

        // Invalid status returns false
        $this->assertFalse(CustomerManager::updateStatus($id, 'unknown_status'));
    }

    public function testInMemorySqliteUpdateType(): void
    {
        $this->createSqliteDatabase();

        $c = CustomerManager::create(['name' => 'Retail Promoted', 'phone' => '9877777777', 'type' => 'retail']);
        $id = $c['id'];

        $this->assertFalse(CustomerManager::updateType($id, 'reseller'));
        $this->assertTrue(CustomerManager::update($id, ['gstin' => '24AAACT1234F1Z5', 'pan' => 'AAACT1234F'])['success']);
        $this->assertTrue(CustomerManager::updateKycStatus($id, 'verified'));
        $res = CustomerManager::updateType($id, 'reseller');
        $this->assertTrue($res);

        $row = CustomerManager::getById($id);
        $this->assertEquals('reseller', $row['type']);

        // Invalid type returns false
        $this->assertFalse(CustomerManager::updateType($id, 'alien_type'));
    }

    public function testTradeAccountsRequireKycBeforeActivation(): void
    {
        $pdo = $this->createSqliteDatabase();
        $created = CustomerManager::create([
            'name' => 'Trade Applicant', 'phone' => '9877777701', 'type' => 'wholesale', 'status' => 'active'
        ]);
        $id = (int)$created['id'];
        $row = CustomerManager::getById($id);
        $this->assertSame('pending', $row['status']);
        $this->assertSame('pending', $row['kyc_status']);
        $this->assertFalse(CustomerManager::updateStatus($id, 'active'));
        $this->assertFalse(CustomerManager::updateKycStatus($id, 'verified'));
        $this->assertStringContainsString('Add a GSTIN or PAN', (string)CustomerManager::getKycVerificationBlockReason($id));

        $this->assertTrue(CustomerManager::update($id, ['gstin' => '24AAACT1234F1Z5'])['success']);
        $this->assertTrue(CustomerManager::updateKycStatus($id, 'verified'));
        $this->assertTrue((bool)CustomerManager::getById($id)['gst_verified'], 'An admin KYC verification records the valid submitted trade GSTIN as administrator verified.');
        $this->assertTrue(CustomerManager::updateStatus($id, 'active'));
        $this->assertSame('active', CustomerManager::getById($id)['status']);

        $this->assertTrue(CustomerManager::updateKycStatus($id, 'rejected'));
        $this->assertSame('suspended', CustomerManager::getById($id)['status']);
        $this->assertFalse((bool)CustomerManager::getById($id)['gst_verified'], 'Withdrawing trade KYC also withdraws the GST verification signal.');
    }

    public function testRetailerApplicationPromotionWaitsForKycAndAdminApproval(): void
    {
        $pdo = $this->createSqliteDatabase();
        $created = CustomerManager::create([
            'name' => 'Retail Applicant', 'phone' => '9877777702', 'type' => 'retail', 'status' => 'active'
        ]);
        $id = (int)$created['id'];
        $pdo->prepare("UPDATE customers SET requested_trade_type = 'retailer', kyc_status = 'pending', gstin = ? WHERE id = ?")
            ->execute(['24AAACT1234F1Z5', $id]);

        $this->assertFalse(CustomerManager::approveRetailerApplication($id), 'KYC approval alone must not grant retailer role.');
        $this->assertFalse(CustomerManager::updateStatus($id, 'active'), 'The generic status action must not bypass retailer application approval.');
        $this->assertNull(CustomerManager::getKycVerificationBlockReason($id));
        $this->assertTrue(CustomerManager::updateKycStatus($id, 'verified'));
        $reviewed = CustomerManager::getById($id);
        $this->assertSame('retail', $reviewed['type']);
        $this->assertSame('retailer', $reviewed['requested_trade_type']);
        $this->assertSame('active', $reviewed['status'], 'The existing retail account keeps its original access during the review.');
        $this->assertTrue($reviewed['gst_verified']);

        $identityEdit = CustomerManager::update($id, ['business_name' => 'Updated Retail Shop']);
        $this->assertTrue($identityEdit['success']);
        $afterIdentityEdit = CustomerManager::getById($id);
        $this->assertSame('pending', $afterIdentityEdit['kyc_status']);
        $this->assertSame('active', $afterIdentityEdit['status']);
        $this->assertSame('retailer', $afterIdentityEdit['requested_trade_type']);
        $this->assertFalse(CustomerManager::approveRetailerApplication($id), 'Changing submitted legal identity requires a fresh review.');
        $this->assertTrue(CustomerManager::updateKycStatus($id, 'verified'));

        $this->assertTrue(CustomerManager::approveRetailerApplication($id));
        $approved = CustomerManager::getById($id);
        $this->assertSame('retailer', $approved['type']);
        $this->assertSame('', $approved['requested_trade_type']);
        $this->assertSame('active', $approved['status']);
        $this->assertSame('verified', $approved['kyc_status']);
    }

    public function testRejectedRetailerApplicationKeepsRetailAccessAndClearsRequest(): void
    {
        $pdo = $this->createSqliteDatabase();
        $created = CustomerManager::create([
            'name' => 'Retail Applicant', 'phone' => '9877777703', 'type' => 'retail', 'status' => 'active'
        ]);
        $id = (int)$created['id'];
        $pdo->prepare("UPDATE customers SET requested_trade_type = 'retailer', kyc_status = 'pending', gstin = ? WHERE id = ?")
            ->execute(['24AAACT1234F1Z5', $id]);

        $this->assertTrue(CustomerManager::updateKycStatus($id, 'rejected'));
        $rejected = CustomerManager::getById($id);
        $this->assertSame('retail', $rejected['type']);
        $this->assertSame('', $rejected['requested_trade_type']);
        $this->assertSame('active', $rejected['status']);
        $this->assertSame('rejected', $rejected['kyc_status']);
        $this->assertFalse($rejected['gst_verified']);
    }

    public function testInMemorySqliteUpdateCreditLimit(): void
    {
        $this->createSqliteDatabase();

        $c = CustomerManager::create(['name' => 'Credit Account', 'phone' => '9888888888', 'credit_limit' => 50000.0]);
        $id = $c['id'];

        $res = CustomerManager::updateCreditLimit($id, 250000.0);
        $this->assertTrue($res);

        $row = CustomerManager::getById($id);
        $this->assertEquals(250000.0, (float)$row['credit_limit']);

        // Negative credit limit rejected
        $this->assertFalse(CustomerManager::updateCreditLimit($id, -500.0));
    }

    public function testInMemorySqliteDeleteCustomerAndAssociatedAddresses(): void
    {
        $pdo = $this->createSqliteDatabase();

        $c = CustomerManager::create([
            'name' => 'Delete Target',
            'phone' => '9899999999',
            'address' => 'House 101, Textile Street',
            'city' => 'Surat',
            'state' => 'Gujarat',
            'pincode' => '395003'
        ]);
        $id = $c['id'];

        $del = CustomerManager::delete($id);
        $this->assertTrue($del);

        // Verify customer removed
        $this->assertNull(CustomerManager::getById($id));

        // Verify address removed
        $addrCount = (int)$pdo->query("SELECT COUNT(*) FROM addresses WHERE customer_id = {$id}")->fetchColumn();
        $this->assertEquals(0, $addrCount);
    }

    public function testPermanentDeleteIsBlockedWhenCommerceOrWalletHistoryExists(): void
    {
        $pdo = $this->createSqliteDatabase();
        $customer = CustomerManager::create([
            'name' => 'History Protected Customer',
            'phone' => '9899999988',
            'address' => 'House 202, Textile Street',
            'city' => 'Surat',
            'state' => 'Gujarat',
            'pincode' => '395003'
        ]);
        $id = (int)$customer['id'];
        $pdo->prepare('INSERT INTO orders (customer_id, order_number) VALUES (?, ?)')->execute([$id, 'DT-HISTORY-1001']);
        $pdo->prepare('INSERT INTO wallets (customer_id, balance) VALUES (?, ?)')->execute([$id, 250.00]);
        $walletId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO wallet_transactions (wallet_id, customer_id, amount) VALUES (?, ?, ?)')->execute([$walletId, $id, 250.00]);

        $failureReason = null;
        $deleted = CustomerManager::delete($id, $failureReason);
        $this->assertFalse($deleted);
        $this->assertSame('protected_history', $failureReason);
        $this->assertNotNull(CustomerManager::getById($id));
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE customer_id = {$id}")->fetchColumn());
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM wallet_transactions WHERE customer_id = {$id}")->fetchColumn());
        $this->assertSame(1, (int)$pdo->query("SELECT COUNT(*) FROM addresses WHERE customer_id = {$id}")->fetchColumn());
    }

    public function testInMemorySqliteGetStatsAggregation(): void
    {
        $this->createSqliteDatabase();

        CustomerManager::create([
            'name' => 'Wholesale 1',
            'phone' => '9801111111',
            'type' => 'wholesale',
            'credit_limit' => 200000.0
        ]);
        CustomerManager::create([
            'name' => 'Wholesale 2',
            'phone' => '9802222222',
            'type' => 'wholesale',
            'credit_limit' => 300000.0
        ]);
        CustomerManager::create([
            'name' => 'Reseller 1',
            'phone' => '9803333333',
            'type' => 'reseller',
            'credit_limit' => 50000.0
        ]);
        CustomerManager::create([
            'name' => 'Retail 1',
            'phone' => '9804444444',
            'type' => 'retail'
        ]);

        $stats = CustomerManager::getStats();

        $this->assertEquals(4, $stats['total_customers']);
        $this->assertEquals(2, $stats['wholesale_count']);
        $this->assertEquals(1, $stats['reseller_count']);
        $this->assertEquals(1, $stats['retail_count']);
        $this->assertEquals(550000.0, $stats['credit_extended']);
    }
}
