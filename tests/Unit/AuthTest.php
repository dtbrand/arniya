<?php

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;
use DTBrand\Auth;
use DTBrand\Database;
use DTBrand\MailService;
use PDO;

require_once __DIR__ . '/../../api/_guard.php';

/**
 * AuthTest — Enterprise Authentication & Role Management Unit Test Suite.
 *
 * Verifies:
 * 1. Customer & partner input validations (blank fields, short password).
 * 2. Offline security fail-closed contract (never fabricate privileged sessions when DB is down).
 * 3. Session lifecycle & cleanup (customer logout, admin logout).
 * 4. Admin login input validation and invalid credential rejection.
 * 5. In-memory SQLite fixture for real bcrypt registration, duplicate detection,
 *    password verification, session population, profile updates, and password changes.
 */
class AuthTest extends TestCase
{
    private ?PDO $sqlitePdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        Auth::initSession();
        Auth::logout();
        Auth::adminLogout();
        MailService::setSenderForTests(null);
        Database::setPdo(null, true);
    }

    protected function tearDown(): void
    {
        Auth::logout();
        Auth::adminLogout();
        MailService::setSenderForTests(null);
        Database::reset();
        $this->sqlitePdo = null;
        parent::tearDown();
    }

    /**
     * Build an in-memory SQLite database matching DT Brand's customer schema.
     */
    private function createSqliteAuthDb(): PDO
    {
        $pdo = dt_test_sqlite_pdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        dt_test_sqlite_create_function($pdo, 'NOW', static fn() => date('Y-m-d H:i:s'));
        dt_test_sqlite_create_function($pdo, 'now', static fn() => date('Y-m-d H:i:s'));

        $pdo->exec("
            CREATE TABLE customers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                business_name TEXT DEFAULT NULL,
                phone TEXT NOT NULL,
                email TEXT DEFAULT '',
                password_hash TEXT DEFAULT NULL,
                type TEXT DEFAULT 'customer',
                requested_trade_type TEXT DEFAULT NULL,
                tier TEXT DEFAULT 'Standard',
                city TEXT DEFAULT '',
                state TEXT DEFAULT '',
                gstin TEXT DEFAULT NULL,
                gst_verified INTEGER DEFAULT 0,
                kyc_status TEXT DEFAULT 'unverified',
                pan TEXT DEFAULT NULL,
                commission_rate REAL DEFAULT 0,
                credit_limit REAL DEFAULT 0,
                outstanding_balance REAL DEFAULT 0,
                status TEXT DEFAULT 'active',
                last_login TEXT DEFAULT NULL,
                reset_token TEXT DEFAULT NULL,
                reset_expires TEXT DEFAULT NULL,
                created_at TEXT
            );

            CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                phone TEXT DEFAULT NULL,
                password_hash TEXT DEFAULT NULL,
                role TEXT DEFAULT 'admin',
                status TEXT DEFAULT 'active',
                last_login TEXT DEFAULT NULL,
                reset_token TEXT DEFAULT NULL,
                reset_expires TEXT DEFAULT NULL,
                created_at TEXT
            );

            CREATE TABLE admin_sessions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                session_id TEXT UNIQUE,
                user_id INTEGER NOT NULL,
                user_name TEXT,
                role TEXT,
                ip_address TEXT,
                user_agent TEXT,
                device_type TEXT,
                status TEXT DEFAULT 'active',
                last_activity TEXT,
                created_at TEXT
            );

            CREATE TABLE security_events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                category TEXT,
                severity TEXT,
                actor_id INTEGER,
                actor_name TEXT,
                description TEXT,
                metadata_json TEXT,
                ip_address TEXT,
                user_agent TEXT,
                created_at TEXT
            );
        ");

        return $pdo;
    }

    // ─── Input Validation & Offline Security Contracts ──────────────────────

    public function testRegisterRejectsBlankFields(): void
    {
        $res = Auth::register([
            'name' => '',
            'phone' => '',
            'password' => '',
        ]);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('required', strtolower((string)($res['message'] ?? '')));
    }

    public function testRegisterRejectsShortPassword(): void
    {
        $res = Auth::register([
            'name' => 'Boutique Owner',
            'phone' => '9876543210',
            'password' => '123',
        ]);
        $this->assertFalse($res['success']);
        $this->assertStringContainsStringIgnoringCase('at least 6', (string)($res['message'] ?? ''));
    }

    public function testLoginRejectsBlankFields(): void
    {
        $res = Auth::login('', '');
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('required', strtolower((string)($res['message'] ?? '')));

        $res2 = Auth::login('9876543210', '');
        $this->assertFalse($res2['success']);
    }

    public function testLoginFailsClosedWhenDatabaseOffline(): void
    {
        Database::setPdo(null, true);
        $res = Auth::login('9876543210', 'Password@123');
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('unavailable', strtolower((string)($res['message'] ?? '')));
    }

    public function testVerifiedCurrentUserRefreshesLiveRoleAndClearsInactiveOrUnverifiedSession(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $storedPasswordHash = password_hash('Partner@123', PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO customers (name, phone, password_hash, type, status, kyc_status) VALUES ('Live Partner', '9876500001', ?, 'reseller', 'active', 'verified')")
            ->execute([$storedPasswordHash]);
        $customerId = (int)$pdo->lastInsertId();

        $_SESSION['user'] = ['id' => $customerId, 'name' => 'Stale Name', 'type' => 'retail'];
        $_SESSION['customer_credential_fingerprint'] = hash('sha256', $storedPasswordHash);
        $activeUser = Auth::getVerifiedCurrentUser();
        $this->assertSame('Live Partner', $activeUser['name']);
        $this->assertSame('reseller', $activeUser['type']);
        $this->assertSame('active', $activeUser['status']);

        $pdo->exec("UPDATE customers SET kyc_status = 'pending' WHERE id = " . $customerId);
        $this->assertNull(Auth::getVerifiedCurrentUser());
        $this->assertFalse(Auth::isLoggedIn());
        $pdo->exec("UPDATE customers SET kyc_status = 'verified' WHERE id = " . $customerId);
        $_SESSION['user'] = ['id' => $customerId, 'name' => 'Stale Name', 'type' => 'reseller'];
        $_SESSION['customer_credential_fingerprint'] = hash('sha256', $storedPasswordHash);

        $pdo->exec("UPDATE customers SET status = 'pending' WHERE id = " . $customerId);
        $this->assertNull(Auth::getVerifiedCurrentUser());
        $this->assertFalse(Auth::isLoggedIn());

        Database::setPdo(null, true);
        $_SESSION['user'] = ['id' => $customerId, 'name' => 'Offline Stale', 'type' => 'wholesale'];
        $this->assertNull(Auth::getVerifiedCurrentUser());
        $this->assertFalse(Auth::isLoggedIn());
    }

    public function testLogoutClearsCustomerSession(): void
    {
        $_SESSION['user'] = ['id' => 42, 'name' => 'Meera Patel', 'type' => 'wholesale'];
        $_SESSION['user_type'] = 'wholesale';
        $_SESSION['customer_credential_fingerprint'] = str_repeat('a', 64);

        Auth::logout();

        $this->assertFalse(Auth::isLoggedIn());
        $this->assertNull(Auth::getCurrentUser());
        $this->assertArrayNotHasKey('user', $_SESSION);
        $this->assertArrayNotHasKey('user_type', $_SESSION);
        $this->assertArrayNotHasKey('customer_credential_fingerprint', $_SESSION);
    }

    public function testPasswordResetRevokesPreviouslyAuthenticatedCustomerSessions(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $oldHash = password_hash('OldPass@123', PASSWORD_BCRYPT);
        $rawToken = bin2hex(random_bytes(32));
        $pdo->prepare('INSERT INTO customers (name, phone, password_hash, reset_token, reset_expires, type, status) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['Session Reset Buyer', '9876543214', $oldHash, hash('sha256', $rawToken), date('Y-m-d H:i:s', time() + 300), 'retail', 'active']);
        $customerId = (int)$pdo->lastInsertId();
        $_SESSION['user'] = ['id' => $customerId, 'name' => 'Session Reset Buyer', 'type' => 'retail'];
        $_SESSION['customer_credential_fingerprint'] = hash('sha256', $oldHash);
        $sessionIssuedBeforeReset = $_SESSION;

        $reset = Auth::resetPassword($rawToken, 'NewPass@123');
        $_SESSION = $sessionIssuedBeforeReset;

        $this->assertTrue($reset['success']);
        $this->assertNull(Auth::getCurrentUser(), 'An older login session must be rejected once the password hash changes.');
        $this->assertArrayNotHasKey('customer_credential_fingerprint', $_SESSION);
    }

    public function testPasswordChangeRevokesOtherCustomerSessions(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $oldHash = password_hash('OldPass@123', PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO customers (name, phone, password_hash, type, status, kyc_status) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute(['Session Change Buyer', '9876543215', $oldHash, 'retail', 'active', 'unverified']);
        $customerId = (int)$pdo->lastInsertId();
        $_SESSION['user'] = ['id' => $customerId, 'name' => 'Session Change Buyer', 'type' => 'retail'];
        $_SESSION['customer_credential_fingerprint'] = hash('sha256', $oldHash);
        $sessionIssuedBeforeChange = $_SESSION;

        $changed = Auth::changePassword($customerId, 'OldPass@123', 'NewPass@456');
        $_SESSION = $sessionIssuedBeforeChange;

        $this->assertTrue($changed['success']);
        $this->assertNull(Auth::getCurrentUser(), 'A second customer session must be rejected after a password change.');
        $this->assertArrayNotHasKey('customer_credential_fingerprint', $_SESSION);
    }

    public function testApiCustomerGuardRejectsSessionAfterPasswordReset(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $oldHash = password_hash('OldPass@123', PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO customers (name, phone, password_hash, type, status, kyc_status) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute(['Guard Reset Buyer', '9876543216', $oldHash, 'retail', 'active', 'unverified']);
        $customerId = (int)$pdo->lastInsertId();
        $_SESSION['user'] = ['id' => $customerId, 'name' => 'Guard Reset Buyer', 'type' => 'retail'];
        $_SESSION['customer_credential_fingerprint'] = hash('sha256', $oldHash);
        $pdo->prepare('UPDATE customers SET password_hash = ? WHERE id = ?')->execute([password_hash('NewPass@123', PASSWORD_BCRYPT), $customerId]);

        $this->assertNull(\dt_api_get_active_customer($_SESSION['user']));
        $this->assertArrayNotHasKey('user', $_SESSION);
        $this->assertArrayNotHasKey('customer_credential_fingerprint', $_SESSION);
    }

    public function testAdminLogoutClearsAdminSession(): void
    {
        $pdo = $this->createSqliteAuthDb();
        $pdo->exec("INSERT INTO users (id, name, email, role, status) VALUES (1, 'DT Staff', 'staff@example.test', 'super_admin', 'active')");
        Database::setPdo($pdo, false);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = ['id' => 1, 'name' => 'DT Staff', 'role' => 'super_admin'];
        $_SESSION['admin_role'] = 'super_admin';
        $sessionStmt = $pdo->prepare("INSERT INTO admin_sessions (session_id, user_id, user_name, role, status, last_activity, created_at) VALUES (?, 1, 'DT Staff', 'super_admin', 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        $sessionStmt->execute([session_id()]);

        $this->assertTrue(Auth::isAdminLoggedIn());

        Auth::adminLogout();

        $this->assertFalse(Auth::isAdminLoggedIn());
        $this->assertArrayNotHasKey('admin_logged_in', $_SESSION);
        $this->assertArrayNotHasKey('admin_user', $_SESSION);
        $this->assertArrayNotHasKey('admin_role', $_SESSION);
    }

    public function testAdminLoggedInRejectsAndClearsRevokedPersistedSessions(): void
    {
        $pdo = $this->createSqliteAuthDb();
        $pdo->exec("INSERT INTO users (id, name, email, role, status) VALUES (1, 'DT Staff', 'staff@example.test', 'super_admin', 'active')");
        Database::setPdo($pdo, false);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_user'] = ['id' => 1, 'name' => 'DT Staff', 'role' => 'super_admin'];
        $_SESSION['admin_role'] = 'super_admin';
        $sessionStmt = $pdo->prepare("INSERT INTO admin_sessions (session_id, user_id, user_name, role, status, last_activity, created_at) VALUES (?, 1, 'DT Staff', 'super_admin', 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
        $sessionStmt->execute([session_id()]);

        $this->assertTrue(Auth::isAdminLoggedIn(), 'An active persisted admin session should remain authenticated.');
        $pdo->prepare("UPDATE admin_sessions SET status = 'revoked' WHERE session_id = ? AND user_id = 1")->execute([session_id()]);

        $this->assertFalse(Auth::isAdminLoggedIn(), 'A revoked registry row must invalidate stale PHP session claims.');
        $this->assertArrayNotHasKey('admin_user', $_SESSION);
        $this->assertArrayNotHasKey('admin_logged_in', $_SESSION);
        $this->assertArrayNotHasKey('admin_role', $_SESSION);
    }

    public function testAdminLoginRejectsBlankFields(): void
    {
        $res1 = Auth::adminLogin('', '');
        $this->assertFalse($res1['success']);

        $res2 = Auth::adminLogin('admin@dtbrand.in', '');
        $this->assertFalse($res2['success']);
    }

    public function testAdminLoginRejectsInvalidCredentials(): void
    {
        Database::setPdo(null, true);
        $res = Auth::adminLogin('unknown_staff@dtbrand.in', 'WrongPass@999');
        $this->assertFalse($res['success']);
    }

    public function testChangePasswordValidatesLength(): void
    {
        $res = Auth::changePassword(1, 'OldPass@123', 'short');
        $this->assertFalse($res['success']);
        $this->assertStringContainsStringIgnoringCase('at least 6', (string)($res['message'] ?? ''));
    }

    public function testResetPasswordConsumesOnlyOneValidUnexpiredToken(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $oldHash = password_hash('OldPass@123', PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO customers (name, phone, password_hash, reset_token, reset_expires) VALUES (?, ?, ?, ?, ?)')
            ->execute(['Reset Customer', '9876543201', $oldHash, 'valid-reset-token', date('Y-m-d H:i:s', time() + 300)]);
        $pdo->prepare('INSERT INTO customers (name, phone, password_hash, reset_token, reset_expires) VALUES (?, ?, ?, ?, ?)')
            ->execute(['Expired Customer', '9876543202', $oldHash, 'expired-reset-token', date('Y-m-d H:i:s', time() - 300)]);

        $success = Auth::resetPassword('valid-reset-token', 'NewPass@123');
        $this->assertTrue($success['success']);
        $saved = $pdo->query("SELECT password_hash, reset_token, reset_expires FROM customers WHERE phone = '9876543201'")->fetch();
        $this->assertTrue(password_verify('NewPass@123', $saved['password_hash']));
        $this->assertNull($saved['reset_token']);
        $this->assertNull($saved['reset_expires']);

        $replay = Auth::resetPassword('valid-reset-token', 'AnotherPass@123');
        $this->assertFalse($replay['success']);
        $this->assertStringContainsString('Invalid or expired', $replay['message']);

        $expired = Auth::resetPassword('expired-reset-token', 'NewPass@456');
        $this->assertFalse($expired['success']);
        $expiredHash = $pdo->query("SELECT password_hash FROM customers WHERE phone = '9876543202'")->fetchColumn();
        $this->assertTrue(password_verify('OldPass@123', $expiredHash));
    }

    public function testPasswordResetEmailsOnlyActiveAccountsAndStoresOnlyTokenDigest(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $pdo->prepare('INSERT INTO customers (name, phone, email, password_hash, type, status, kyc_status) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['Reset Customer', '9876543211', 'reset.customer@example.test', password_hash('OldPass@123', PASSWORD_BCRYPT), 'retail', 'active', 'unverified']);
        $pdo->prepare('INSERT INTO customers (name, phone, email, password_hash, type, status, kyc_status) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['Pending Trade', '9876543212', 'pending.trade@example.test', password_hash('OldPass@123', PASSWORD_BCRYPT), 'wholesale', 'active', 'pending']);

        $sent = [];
        MailService::setSenderForTests(static function (string $to, string $subject, string $html, string $text) use (&$sent): bool {
            $sent[] = compact('to', 'subject', 'html', 'text');
            return true;
        });

        $previousAppUrl = getenv('APP_URL');
        $previousAppEnv = getenv('APP_ENV');
        putenv('APP_URL=https://jaihanumantex.in');
        putenv('APP_ENV=production');
        $known = Auth::requestPasswordReset('RESET.CUSTOMER@example.test');
        $unknown = Auth::requestPasswordReset('missing@example.test');
        $pendingTrade = Auth::requestPasswordReset('pending.trade@example.test');
        if ($previousAppUrl === false) putenv('APP_URL'); else putenv('APP_URL=' . $previousAppUrl);
        if ($previousAppEnv === false) putenv('APP_ENV'); else putenv('APP_ENV=' . $previousAppEnv);
        $this->assertTrue($known['success']);
        $this->assertSame($known['message'], $unknown['message']);
        $this->assertSame($known['message'], $pendingTrade['message']);
        $this->assertCount(1, $sent);
        $this->assertSame('reset.customer@example.test', $sent[0]['to']);
        $this->assertStringContainsString('#token=', $sent[0]['text']);
        $this->assertStringNotContainsString('?token=', $sent[0]['text']);
        $this->assertStringContainsString('https://jaihanumantex.in/reset-password.php#token=', $sent[0]['text']);
        $this->assertMatchesRegularExpression('/#token=([a-f0-9]{64})/', $sent[0]['text']);
        preg_match('/#token=([a-f0-9]{64})/', $sent[0]['text'], $tokenMatch);
        $rawToken = $tokenMatch[1] ?? '';

        $saved = $pdo->query("SELECT reset_token, reset_expires FROM customers WHERE email = 'reset.customer@example.test'")->fetch();
        $this->assertSame(hash('sha256', $rawToken), $saved['reset_token']);
        $this->assertNotSame($rawToken, $saved['reset_token']);
        $this->assertGreaterThan(time(), strtotime($saved['reset_expires']));
        $this->assertLessThanOrEqual(time() + 1801, strtotime($saved['reset_expires']));

        $completed = Auth::resetPassword($rawToken, 'NewPass@789');
        $this->assertTrue($completed['success']);
        $replayed = Auth::resetPassword($rawToken, 'AnotherPass@789');
        $this->assertFalse($replayed['success']);
    }

    public function testPasswordResetDeliveryFailureClearsTokenAndKeepsGenericResponse(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $pdo->prepare('INSERT INTO customers (name, phone, email, password_hash, type, status) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute(['Reset Customer', '9876543213', 'delivery.failure@example.test', password_hash('OldPass@123', PASSWORD_BCRYPT), 'retail', 'active']);
        MailService::setSenderForTests(static fn(): bool => false);

        $failedDelivery = Auth::requestPasswordReset('delivery.failure@example.test');
        $unknown = Auth::requestPasswordReset('missing.failure@example.test');
        $saved = $pdo->query("SELECT reset_token, reset_expires FROM customers WHERE email = 'delivery.failure@example.test'")->fetch();

        $this->assertTrue($failedDelivery['success']);
        $this->assertSame($failedDelivery['message'], $unknown['message']);
        $this->assertNull($saved['reset_token']);
        $this->assertNull($saved['reset_expires']);
    }

    public function testAdminPasswordRecoveryIsGenericDigestOnlyOneTimeAndRevokesSessions(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)')
            ->execute(['Recovery Admin', 'admin.recovery@example.test', password_hash('OldAdminPass@123', PASSWORD_BCRYPT), 'manager', 'active']);
        $adminId = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)')
            ->execute(['Inactive Admin', 'inactive.admin@example.test', password_hash('OldAdminPass@123', PASSWORD_BCRYPT), 'admin', 'inactive']);
        $pdo->prepare("INSERT INTO admin_sessions (session_id, user_id, user_name, role, ip_address, user_agent, device_type, status, last_activity, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)")
            ->execute(['recovery-session-a', $adminId, 'Recovery Admin', 'manager', '127.0.0.1', 'Test Agent', 'desktop']);
        $pdo->prepare("INSERT INTO admin_sessions (session_id, user_id, user_name, role, ip_address, user_agent, device_type, status, last_activity, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)")
            ->execute(['recovery-session-b', $adminId, 'Recovery Admin', 'manager', '127.0.0.2', 'Test Agent', 'mobile']);

        $sent = [];
        MailService::setSenderForTests(static function (string $to, string $subject, string $html, string $text) use (&$sent): bool {
            $sent[] = compact('to', 'subject', 'html', 'text');
            return true;
        });
        $previous = [];
        foreach (['APP_URL', 'APP_ENV', 'ADMIN_EMAIL', 'ADMIN_PASSWORD', 'ADMIN_PHONE'] as $key) $previous[$key] = getenv($key);
        putenv('APP_URL=https://jaihanumantex.in');
        putenv('APP_ENV=production');
        putenv('ADMIN_EMAIL=bootstrap.admin@example.test');
        putenv('ADMIN_PASSWORD=BootstrapPassword!123');
        putenv('ADMIN_PHONE=919999999999');
        $pdo->prepare('INSERT INTO users (name, email, phone, password_hash, role, status) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute(['Bootstrap Admin', 'bootstrap.admin@example.test', '919999999999', password_hash('BootstrapPassword!123', PASSWORD_BCRYPT), 'super_admin', 'active']);

        $known = Auth::requestAdminPasswordReset('ADMIN.RECOVERY@example.test');
        $unknown = Auth::requestAdminPasswordReset('missing.admin@example.test');
        $inactive = Auth::requestAdminPasswordReset('inactive.admin@example.test');
        $bootstrap = Auth::requestAdminPasswordReset('bootstrap.admin@example.test');
        foreach ($previous as $key => $value) {
            if ($value === false) putenv($key); else putenv($key . '=' . $value);
        }

        $this->assertTrue($known['success']);
        $this->assertSame($known['message'], $unknown['message']);
        $this->assertSame($known['message'], $inactive['message']);
        $this->assertSame($known['message'], $bootstrap['message']);
        $this->assertCount(1, $sent);
        $this->assertSame('admin.recovery@example.test', $sent[0]['to']);
        $this->assertStringContainsString('https://jaihanumantex.in/admin-reset-password.php#token=', $sent[0]['text']);
        $this->assertMatchesRegularExpression('/#token=([a-f0-9]{64})/', $sent[0]['text']);
        preg_match('/#token=([a-f0-9]{64})/', $sent[0]['text'], $tokenMatch);
        $rawToken = $tokenMatch[1] ?? '';
        $saved = $pdo->prepare('SELECT reset_token, reset_expires FROM users WHERE id = ?');
        $saved->execute([$adminId]);
        $tokenRow = $saved->fetch();
        $this->assertSame(hash('sha256', $rawToken), $tokenRow['reset_token']);
        $this->assertNotSame($rawToken, $tokenRow['reset_token']);
        $this->assertGreaterThan(time(), strtotime((string)$tokenRow['reset_expires']));

        $completed = Auth::resetAdminPassword($rawToken, 'NewAdminPassword!456');
        $this->assertTrue($completed['success']);
        $credentials = $pdo->prepare('SELECT password_hash, reset_token, reset_expires FROM users WHERE id = ?');
        $credentials->execute([$adminId]);
        $savedCredentials = $credentials->fetch();
        $this->assertTrue(password_verify('NewAdminPassword!456', $savedCredentials['password_hash']));
        $this->assertNull($savedCredentials['reset_token']);
        $this->assertNull($savedCredentials['reset_expires']);
        $sessionStatuses = $pdo->query("SELECT status FROM admin_sessions WHERE user_id = {$adminId}")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(['revoked', 'revoked'], $sessionStatuses);
        $replay = Auth::resetAdminPassword($rawToken, 'AnotherAdminPassword!789');
        $this->assertFalse($replay['success']);
    }

    public function testAdminPasswordRecoveryRollsBackWhenSessionRevocationStorageIsUnavailable(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $rawToken = bin2hex(random_bytes(32));
        $oldHash = password_hash('OldAdminPassword!123', PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role, status, reset_token, reset_expires) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['Recovery Admin', 'atomic.admin@example.test', $oldHash, 'admin', 'active', hash('sha256', $rawToken), date('Y-m-d H:i:s', time() + 300)]);
        $adminId = (int)$pdo->lastInsertId();
        $pdo->exec('DROP TABLE admin_sessions');

        $result = Auth::resetAdminPassword($rawToken, 'NewAdminPassword!123');
        $saved = $pdo->prepare('SELECT password_hash, reset_token, reset_expires FROM users WHERE id = ?');
        $saved->execute([$adminId]);
        $credentials = $saved->fetch();

        $this->assertFalse($result['success']);
        $this->assertTrue(password_verify('OldAdminPassword!123', $credentials['password_hash']));
        $this->assertSame(hash('sha256', $rawToken), $credentials['reset_token']);
        $this->assertNotNull($credentials['reset_expires']);
        $this->assertFalse($pdo->inTransaction());
    }

    public function testAdminPasswordRecoveryDeliveryFailureClearsPendingToken(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)')
            ->execute(['Recovery Admin', 'mail.failure.admin@example.test', password_hash('OldAdminPassword!123', PASSWORD_BCRYPT), 'admin', 'active']);
        MailService::setSenderForTests(static fn(): bool => false);
        $previousUrl = getenv('APP_URL');
        $previousEnv = getenv('APP_ENV');
        putenv('APP_URL=https://jaihanumantex.in');
        putenv('APP_ENV=production');
        $result = Auth::requestAdminPasswordReset('mail.failure.admin@example.test');
        if ($previousUrl === false) putenv('APP_URL'); else putenv('APP_URL=' . $previousUrl);
        if ($previousEnv === false) putenv('APP_ENV'); else putenv('APP_ENV=' . $previousEnv);
        $saved = $pdo->query("SELECT reset_token, reset_expires FROM users WHERE email = 'mail.failure.admin@example.test'")->fetch();

        $this->assertTrue($result['success']);
        $this->assertNull($saved['reset_token']);
        $this->assertNull($saved['reset_expires']);
    }

    public function testAdminPasswordRecoveryRollsBackWhenAuditWriteFails(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $rawToken = bin2hex(random_bytes(32));
        $oldHash = password_hash('OldAdminPassword!789', PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO users (name, email, password_hash, role, status, reset_token, reset_expires) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute(['Recovery Admin', 'audit.failure.admin@example.test', $oldHash, 'admin', 'active', hash('sha256', $rawToken), gmdate('Y-m-d H:i:s', time() + 300)]);
        $adminId = (int)$pdo->lastInsertId();
        $pdo->exec("CREATE TRIGGER reject_admin_reset_audit BEFORE INSERT ON security_events WHEN NEW.category = 'password_changed' BEGIN SELECT RAISE(ABORT, 'audit write rejected'); END");

        $result = Auth::resetAdminPassword($rawToken, 'NewAdminPassword!789');
        $saved = $pdo->prepare('SELECT password_hash, reset_token, reset_expires FROM users WHERE id = ?');
        $saved->execute([$adminId]);
        $credentials = $saved->fetch();

        $this->assertFalse($result['success']);
        $this->assertTrue(password_verify('OldAdminPassword!789', $credentials['password_hash']));
        $this->assertSame(hash('sha256', $rawToken), $credentials['reset_token']);
        $this->assertNotNull($credentials['reset_expires']);
        $this->assertFalse($pdo->inTransaction());
    }

    public function testResetPasswordFailsClosedWhenCredentialUpdateFails(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $oldHash = password_hash('OldPass@123', PASSWORD_BCRYPT);
        $pdo->prepare('INSERT INTO customers (name, phone, password_hash, reset_token, reset_expires) VALUES (?, ?, ?, ?, ?)')
            ->execute(['Reset Customer', '9876543203', $oldHash, 'write-fails-token', date('Y-m-d H:i:s', time() + 300)]);
        $pdo->exec("CREATE TRIGGER reject_reset BEFORE UPDATE OF password_hash ON customers BEGIN SELECT RAISE(ABORT, 'write rejected'); END");

        $result = Auth::resetPassword('write-fails-token', 'NewPass@123');
        $saved = $pdo->query("SELECT password_hash, reset_token FROM customers WHERE phone = '9876543203'")->fetch();
        $this->assertFalse($result['success']);
        $this->assertSame('write-fails-token', $saved['reset_token']);
        $this->assertTrue(password_verify('OldPass@123', $saved['password_hash']));
    }

    public function testUpdateProfileRejectsWhenDatabaseOffline(): void
    {
        Database::setPdo(null, true);
        $res = Auth::updateProfile(1, ['name' => 'Updated Name']);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('unavailable', strtolower((string)($res['message'] ?? '')));
    }

    // ─── In-Memory SQLite Fixture Tests ─────────────────────────────────────

    public function testTradeRegistrationWaitsForApprovalAndCannotLoginBeforeApproval(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $res = Auth::register([
            'name' => 'Radhika Textiles', 'phone' => '9876543210', 'email' => 'radhika@textiles.in',
            'password' => 'Wholesale@2026', 'type' => 'wholesale', 'city' => 'Surat', 'state' => 'Gujarat',
            'business_name' => 'Radhika Textiles', 'gstin' => '24AAACT1234F1Z5',
        ]);
        $this->assertTrue($res['success']);
        $storedPhone = $pdo->query("SELECT phone FROM customers WHERE email = 'radhika@textiles.in'")->fetchColumn();
        $this->assertSame('9876543210', $storedPhone);
        $this->assertTrue($res['pending_approval']);
        $this->assertArrayNotHasKey('user', $res);
        $this->assertFalse(Auth::isLoggedIn());
        $stored = $pdo->query("SELECT * FROM customers WHERE phone = '9876543210'")->fetch();
        $this->assertSame('pending', $stored['status']);
        $this->assertSame('pending', $stored['kyc_status']);
        $this->assertTrue(password_verify('Wholesale@2026', $stored['password_hash']));
        $this->assertFalse(Auth::login('9876543210', 'Wholesale@2026')['success']);
        // Even a direct status change cannot bypass the persisted KYC gate.
        $pdo->exec("UPDATE customers SET status = 'active' WHERE phone = '9876543210'");
        $this->assertFalse(Auth::login('9876543210', 'Wholesale@2026')['success']);
        $pdo->exec("UPDATE customers SET kyc_status = 'verified' WHERE phone = '9876543210'");
        $this->assertTrue(Auth::login('9876543210', 'Wholesale@2026')['success']);
    }

    public function testRetailerBusinessRegistrationAlsoWaitsForKycApproval(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $res = Auth::register(['name' => 'Boutique Owner', 'phone' => '9876543299', 'password' => 'Retailer@2026', 'type' => 'retailer', 'business_name' => 'Boutique House', 'pan' => 'ABCDE1234F']);
        $this->assertTrue($res['success']);
        $this->assertTrue($res['pending_approval']);
        $this->assertFalse(Auth::isLoggedIn());
        $stored = $pdo->query("SELECT status, kyc_status FROM customers WHERE phone = '9876543299'")->fetch();
        $this->assertSame('pending', $stored['status']);
        $this->assertSame('pending', $stored['kyc_status']);
    }

    public function testRetailRegistrationIsActiveAndSignsIn(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $res = Auth::register(['name' => 'Retail Buyer', 'phone' => '9876543211', 'password' => 'Retail@2026', 'type' => 'retail']);
        $this->assertTrue($res['success']);
        $this->assertArrayHasKey('user', $res);
        $this->assertTrue(Auth::isLoggedIn());
        $this->assertSame('active', $pdo->query("SELECT status FROM customers WHERE phone = '9876543211'")->fetchColumn());
    }

    public function testPasswordlessGuestRowCannotBeClaimedDuringRegistration(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $pdo->prepare("INSERT INTO customers (name, phone, email, password_hash, type, status) VALUES ('Guest', ?, '', NULL, 'retail', 'active')")->execute(['9876543212']);
        $res = Auth::register(['name' => 'Attacker', 'phone' => '9876543212', 'password' => 'Claim@2026', 'type' => 'wholesale']);
        $this->assertFalse($res['success']);
        $this->assertFalse(Auth::isLoggedIn());
        $row = $pdo->query("SELECT name, password_hash, type FROM customers WHERE phone = '9876543212'")->fetch();
        $this->assertSame('Guest', $row['name']);
        $this->assertNull($row['password_hash']);
        $this->assertSame('retail', $row['type']);
    }

    public function testRegisterFailsClosedWhenDatabaseOffline(): void
    {
        Database::setPdo(null, true);
        $res = Auth::register(['name' => 'Buyer', 'phone' => '9876543213', 'password' => 'Password@2026', 'type' => 'retail']);
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('unavailable', strtolower($res['message']));
        $this->assertFalse(Auth::isLoggedIn());
    }

    public function testRegisterDuplicatePhoneIsRejected(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);

        $first = Auth::register([
            'name' => 'First Buyer',
            'phone' => '9123456780',
            'email' => 'first@buyer.in',
            'password' => 'Secret@123',
            'type' => 'customer'
        ]);
        $this->assertTrue($first['success']);

        // Attempting to register again with same phone
        $second = Auth::register([
            'name' => 'Second Buyer',
            'phone' => '9123456780',
            'email' => 'second@buyer.in',
            'password' => 'Secret@456',
            'type' => 'customer'
        ]);
        $this->assertFalse($second['success']);
        $this->assertStringContainsString('already exists', strtolower((string)($second['message'] ?? '')));
    }

    public function testCustomerIdentityIsNotInstalledWithoutAnActiveSession(): void
    {
        $this->assertTrue(session_write_close());
        try {
            $before = $_SESSION;
            $establish = new \ReflectionMethod(Auth::class, 'establishCustomerSession');
            $failure = $establish->invoke(null, ['id' => 42], 'fixture-hash');
            $this->assertFalse($failure['success']);
            $this->assertSame($before, $_SESSION);
        } finally {
            session_start();
        }
    }

    public function testLoginSuccessAndFailureWithSqlite(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);

        // Seed an active customer
        $hash = password_hash('Passcode@999', PASSWORD_BCRYPT);
        $pdo->prepare("
            INSERT INTO customers (name, phone, email, password_hash, type, tier, city, state, status, kyc_status)
            VALUES ('Boutique Queen', '9898989898', 'queen@boutique.in', ?, 'reseller', 'Gold VIP', 'Jaipur', 'Rajasthan', 'active', 'verified')
        ")->execute([$hash]);

        // 1. Successful login by phone
        $previousSessionId = session_id();
        $loginPhone = Auth::login('9898989898', 'Passcode@999');
        $this->assertNotSame($previousSessionId, session_id());
        $this->assertTrue($loginPhone['success']);
        $this->assertEquals('Boutique Queen', $loginPhone['user']['name']);
        $this->assertEquals('reseller', $loginPhone['user']['type']);
        $this->assertTrue(Auth::isLoggedIn());

        // 2. Successful login by email
        Auth::logout();
        $loginEmail = Auth::login('queen@boutique.in', 'Passcode@999');
        $this->assertTrue($loginEmail['success']);
        $this->assertTrue(Auth::isLoggedIn());

        // 3. Failed login with wrong password
        Auth::logout();
        $badPass = Auth::login('9898989898', 'WrongPassword@000');
        $this->assertFalse($badPass['success']);
        $this->assertFalse(Auth::isLoggedIn());
        $this->assertStringContainsString('invalid', strtolower((string)($badPass['message'] ?? '')));
    }

    public function testRegistrationDoesNotTreatForeignPhoneSuffixAsDuplicate(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $pdo->prepare("INSERT INTO customers (name, phone, email, password_hash, type, status) VALUES (?, ?, ?, ?, 'retail', 'active')")
            ->execute(['Foreign Customer', '+1 98765 43210', 'foreign@example.test', password_hash('ForeignPass123', PASSWORD_BCRYPT)]);

        $result = Auth::register([
            'name' => 'Indian Customer', 'phone' => '+91 98765 43210', 'email' => 'indian@example.test',
            'password' => 'IndianPass123'
        ]);
        $stored = $pdo->query("SELECT phone FROM customers WHERE email = 'indian@example.test'")->fetchColumn();
        $this->assertTrue($result['success']);
        $this->assertSame('9876543210', $stored);
    }

    public function testCustomerPhoneLoginSelectsExactNormalizedNumberAmongSuffixCandidates(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);
        $pdo->prepare("INSERT INTO customers (name, phone, email, password_hash, type, status) VALUES (?, ?, ?, ?, 'retail', 'active')")
            ->execute(['Indian Customer', '+91 98765 43210', 'indian@example.test', password_hash('IndianPass123', PASSWORD_BCRYPT)]);
        $pdo->prepare("INSERT INTO customers (name, phone, email, password_hash, type, status) VALUES (?, ?, ?, ?, 'retail', 'active')")
            ->execute(['Foreign Customer', '+1 98765 43210', 'foreign@example.test', password_hash('ForeignPass123', PASSWORD_BCRYPT)]);

        $result = Auth::login('09876543210', 'IndianPass123');
        $this->assertTrue($result['success']);
        $this->assertSame('indian@example.test', $result['user']['email']);
        $invalidIdentity = Auth::login('text 9876543210', 'IndianPass123');
        $this->assertFalse($invalidIdentity['success']);
    }

    public function testUpdateProfileAndChangePasswordInSqlite(): void
    {
        $pdo = $this->createSqliteAuthDb();
        Database::setPdo($pdo, false);

        $hash = password_hash('OldPass@123', PASSWORD_BCRYPT);
        $pdo->prepare("
            INSERT INTO customers (name, phone, email, password_hash, type, city, state, status)
            VALUES ('Ananya Sharma', '9000012345', 'ananya@sharma.in', ?, 'customer', 'Mumbai', 'Maharashtra', 'active')
        ")->execute([$hash]);
        $customerId = (int)$pdo->lastInsertId();

        // Sign in user into session
        $_SESSION['user'] = [
            'id' => $customerId,
            'name' => 'Ananya Sharma',
            'phone' => '9000012345',
            'email' => 'ananya@sharma.in',
            'city' => 'Mumbai',
            'state' => 'Maharashtra'
        ];

        // 1. Update Profile
        $updRes = Auth::updateProfile($customerId, [
            'name' => 'Ananya S. Sharma',
            'city' => 'Pune',
            'phone' => '+91 91234 56789'
        ]);
        $this->assertTrue($updRes['success']);

        // Verify in DB and session
        $row = $pdo->query("SELECT name, city, phone FROM customers WHERE id = $customerId")->fetch();
        $this->assertEquals('Ananya S. Sharma', $row['name']);
        $this->assertEquals('Pune', $row['city']);
        $this->assertEquals('9123456789', $row['phone']);
        $this->assertEquals('Ananya S. Sharma', $_SESSION['user']['name']);
        $this->assertEquals('Pune', $_SESSION['user']['city']);
        $this->assertEquals('9123456789', $_SESSION['user']['phone']);

        $pdo->exec("UPDATE customers SET gstin = '24AAACT1234F1Z5', gst_verified = 1 WHERE id = {$customerId}");
        $_SESSION['user']['gstin'] = '24AAACT1234F1Z5';
        $_SESSION['user']['gst_verified'] = true;
        $sameGstinUpdate = Auth::updateProfile($customerId, ['gstin' => '24AAACT1234F1Z5', 'gst_verified' => false]);
        $this->assertTrue($sameGstinUpdate['success']);
        $this->assertSame(1, (int)$pdo->query("SELECT gst_verified FROM customers WHERE id = {$customerId}")->fetchColumn(), 'Profile updates cannot alter the admin verification flag for an unchanged GSTIN.');

        $changedGstinUpdate = Auth::updateProfile($customerId, ['gstin' => '24AAACT1234F1Z6', 'gst_verified' => true]);
        $this->assertTrue($changedGstinUpdate['success']);
        $this->assertSame(0, (int)$pdo->query("SELECT gst_verified FROM customers WHERE id = {$customerId}")->fetchColumn(), 'Changing GSTIN clears its prior administrator verification.');
        $this->assertFalse((bool)($_SESSION['user']['gst_verified'] ?? false), 'Changing GSTIN clears the session verification indicator too.');

        $invalidPhoneUpdate = Auth::updateProfile($customerId, ['phone' => '+1 91234 56789']);
        $phoneAfterInvalidUpdate = $pdo->query("SELECT phone FROM customers WHERE id = $customerId")->fetchColumn();
        $this->assertFalse($invalidPhoneUpdate['success']);
        $this->assertSame('invalid_phone', $invalidPhoneUpdate['error']);
        $this->assertSame('9123456789', $phoneAfterInvalidUpdate);

        $pdo->prepare("INSERT INTO customers (name, phone, type, requested_trade_type, kyc_status, business_name, gstin, status) VALUES (?, ?, 'retail', 'retailer', 'verified', ?, ?, 'active')")
            ->execute(['Retail Applicant', '9000012346', 'Original Shop', '24AAACT1234F1Z5']);
        $retailerApplicationId = (int)$pdo->lastInsertId();
        $retailerApplicationEdit = Auth::updateProfile($retailerApplicationId, ['business_name' => 'Changed Shop']);
        $retailerApplication = $pdo->query("SELECT type, requested_trade_type, kyc_status, status FROM customers WHERE id = " . $retailerApplicationId)->fetch(PDO::FETCH_ASSOC);
        $this->assertTrue($retailerApplicationEdit['success']);
        $this->assertSame('retail', $retailerApplication['type']);
        $this->assertSame('retailer', $retailerApplication['requested_trade_type']);
        $this->assertSame('pending', $retailerApplication['kyc_status']);
        $this->assertSame('active', $retailerApplication['status']);

        $pendingToken = bin2hex(random_bytes(32));
        $pendingDigest = hash('sha256', $pendingToken);
        $pdo->prepare("UPDATE customers SET reset_token = ?, reset_expires = datetime('now', '+30 minutes') WHERE id = ?")
            ->execute([$pendingDigest, $customerId]);
        $recovery = $pdo->prepare('SELECT reset_token, reset_expires FROM customers WHERE id = ?');

        // 2. Change Password with wrong old password -> fails
        $badOld = Auth::changePassword($customerId, 'WrongOldPass', 'NewPass@456');
        $this->assertFalse($badOld['success']);
        $recovery->execute([$customerId]);
        $this->assertSame($pendingDigest, $recovery->fetchColumn());
        $recovery->closeCursor();
        $this->assertStringContainsString('current password does not match', strtolower((string)($badOld['message'] ?? '')));

        // 3. Change Password with correct old password -> succeeds
        $goodChange = Auth::changePassword($customerId, 'OldPass@123', 'NewPass@456');
        $this->assertTrue($goodChange['success']);
        $recovery->execute([$customerId]);
        $this->assertSame([null, null], $recovery->fetch(PDO::FETCH_NUM));
        $recovery->closeCursor();
        $this->assertFalse(Auth::resetPassword($pendingToken, 'UnusedPass@789')['success']);

        // 4. Verify login with new password succeeds
        Auth::logout();
        $loginNew = Auth::login('9123456789', 'NewPass@456');
        $this->assertTrue($loginNew['success']);
    }
}
