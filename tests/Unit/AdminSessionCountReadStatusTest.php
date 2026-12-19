<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\AdminSecurityManager;
use DTBrand\Database;
use PHPUnit\Framework\TestCase;

final class AdminSessionCountReadStatusTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function tearDown(): void
    {
        Database::setPdo(null, true);
        $this->pdo = null;
        parent::tearDown();
    }

    public function testSessionCountFailureIsUnknownWhileRosterRemainsReadable(): void
    {
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->exec(
            'CREATE TABLE users (' .
            'id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, role TEXT, status TEXT, ' .
            'last_login TEXT, created_at TEXT)'
        );
        $this->pdo->exec("INSERT INTO users VALUES (1, 'Test Admin', 'admin@example.test', '', 'super_admin', 'active', NULL, CURRENT_TIMESTAMP)");
        // Simulate a partially upgraded legacy session schema. Account rows are
        // readable, but status and user_id required for a trustworthy count are not.
        $this->pdo->exec('CREATE TABLE admin_sessions (id INTEGER PRIMARY KEY, legacy_session_value TEXT)');
        Database::setPdo($this->pdo, false);

        $manager = new AdminSecurityManager($this->pdo);
        $users = $manager->getAdminUsers();

        $this->assertCount(1, $users);
        $this->assertNull($users[0]['active_sessions']);
        $this->assertSame('database', $manager->getReadStatus('admin_users'));
        $this->assertSame('query_error', $manager->getReadStatus('admin_session_counts'));
    }

    public function testPerUserCountQueryFailureIsUnknownEvenWhenCleanupSucceeds(): void
    {
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->exec(
            'CREATE TABLE users (' .
            'id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, role TEXT, status TEXT, ' .
            'last_login TEXT, created_at TEXT)'
        );
        $this->pdo->exec("INSERT INTO users VALUES (1, 'Test Admin', 'admin@example.test', '', 'super_admin', 'active', NULL, CURRENT_TIMESTAMP)");
        // Stale cleanup only needs status/last_activity. Omitting user_id lets
        // cleanup succeed while the per-account count query fails separately.
        $this->pdo->exec('CREATE TABLE admin_sessions (id INTEGER PRIMARY KEY, status TEXT, last_activity TEXT)');
        Database::setPdo($this->pdo, false);

        $manager = new AdminSecurityManager($this->pdo);
        $users = $manager->getAdminUsers();

        $this->assertCount(1, $users);
        $this->assertNull($users[0]['active_sessions']);
        $this->assertSame('database', $manager->getReadStatus('admin_users'));
        $this->assertSame('query_error', $manager->getReadStatus('admin_session_counts'));
    }

    public function testCountSchemaIsValidatedForAnEmptyRoster(): void
    {
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->exec(
            'CREATE TABLE users (' .
            'id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, role TEXT, status TEXT, ' .
            'last_login TEXT, created_at TEXT)'
        );
        // Cleanup succeeds, but the count query's user_id column is missing.
        $this->pdo->exec('CREATE TABLE admin_sessions (id INTEGER PRIMARY KEY, status TEXT, last_activity TEXT)');
        Database::setPdo($this->pdo, false);

        $manager = new AdminSecurityManager($this->pdo);
        $users = $manager->getAdminUsers();

        $this->assertSame([], $users);
        $this->assertSame('database', $manager->getReadStatus('admin_users'));
        $this->assertSame('query_error', $manager->getReadStatus('admin_session_counts'));
    }

    public function testConfirmedEmptySessionCountRemainsZero(): void
    {
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->exec(
            'CREATE TABLE users (' .
            'id INTEGER PRIMARY KEY, name TEXT, email TEXT, phone TEXT, role TEXT, status TEXT, ' .
            'last_login TEXT, created_at TEXT)'
        );
        $this->pdo->exec("INSERT INTO users VALUES (1, 'Test Admin', 'admin@example.test', '', 'super_admin', 'active', NULL, CURRENT_TIMESTAMP)");
        $this->pdo->exec('CREATE TABLE admin_sessions (id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT, last_activity TEXT)');
        Database::setPdo($this->pdo, false);

        $manager = new AdminSecurityManager($this->pdo);
        $users = $manager->getAdminUsers();

        $this->assertCount(1, $users);
        $this->assertSame(0, $users[0]['active_sessions']);
        $this->assertSame('database', $manager->getReadStatus('admin_users'));
        $this->assertSame('database', $manager->getReadStatus('admin_session_counts'));
    }

    public function testBothAdminUserPagesRenderUnknownCountsAsUnavailable(): void
    {
        foreach (['admin/users/index.php', 'admin/users/admins.php'] as $page) {
            $source = (string)file_get_contents(dirname(__DIR__, 2) . '/' . $page);
            $this->assertStringContainsString("is_numeric(\$u['active_sessions'] ?? null)", $source, $page);
            $this->assertStringContainsString('Unavailable', $source, $page);
            $this->assertStringContainsString('sessionCountsReadStatus', $source, $page);
        }
    }
}
