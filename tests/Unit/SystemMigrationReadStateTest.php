<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemMigrationReadStateTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE _migrations (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'migration TEXT NOT NULL, ' .
            'description TEXT NULL, ' .
            'applied_at TEXT NULL, ' .
            'execution_time_ms INTEGER NULL)'
        );
        Database::setPdo($this->pdo, false);
        SystemManager::resetInstance();
    }

    protected function tearDown(): void
    {
        SystemManager::resetInstance();
        Database::setPdo(null, true);
        $this->pdo = null;
        parent::tearDown();
    }

    public function testConfirmedEmptyMigrationLedgerIsDifferentFromAReadFailure(): void
    {
        $manager = SystemManager::getInstance($this->pdo);

        $empty = $manager->getMigrationHistoryReadResult();
        $this->assertSame('database', $empty['status']);
        $this->assertSame([], $empty['migrations']);

        $this->pdo->exec('DROP TABLE _migrations');
        $failed = $manager->getMigrationHistoryReadResult();
        $this->assertSame('query_error', $failed['status']);
        $this->assertSame([], $failed['migrations']);
        $this->assertSame([], $manager->getMigrationHistory());

        $governance = $manager->getMigrationGovernance();
        $this->assertFalse($governance['available']);
        $this->assertSame('query_error', $governance['read_status']);
        $this->assertNull($governance['applied_count']);
    }

    public function testMigrationHistoryPreservesAppliedLedgerRows(): void
    {
        $this->pdo->exec(
            "INSERT INTO _migrations (migration, description, applied_at, execution_time_ms) " .
            "VALUES ('2026_12_20_example.sql', 'Example migration', '2026-12-20 12:00:00', 18)"
        );

        $result = SystemManager::getInstance($this->pdo)->getMigrationHistoryReadResult();

        $this->assertSame('database', $result['status']);
        $this->assertCount(1, $result['migrations']);
        $this->assertSame('applied', $result['migrations'][0]['status']);
        $this->assertSame(18, $result['migrations'][0]['execution_time_ms']);
    }

    public function testMigrationApiAndAdminViewsExposeUnknownReadState(): void
    {
        $api = (string)file_get_contents(__DIR__ . '/../../api/system.php');
        $dashboard = (string)file_get_contents(__DIR__ . '/../../admin/system/index.php');
        $page = (string)file_get_contents(__DIR__ . '/../../admin/system/migrations.php');

        $this->assertStringContainsString("'read_status' => \$migrationReadResult['status']", $api);
        $this->assertStringContainsString("\$runCount = \$migrationReadStatus === 'database'", $dashboard);
        $this->assertStringContainsString("'query_error' => 'Ledger read failed'", $dashboard);
        $this->assertStringContainsString("\$ledgerReadStatus === 'query_error'", $page);
        $this->assertStringContainsString('the _migrations ledger query failed.', $page);
    }
}
