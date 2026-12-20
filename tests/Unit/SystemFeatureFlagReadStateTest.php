<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemFeatureFlagReadStateTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE feature_flags (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'flag_key TEXT NOT NULL UNIQUE, ' .
            'title TEXT NOT NULL, ' .
            'description TEXT NULL, ' .
            'is_enabled INTEGER NOT NULL DEFAULT 0, ' .
            'category TEXT NOT NULL DEFAULT \'core\', ' .
            'updated_by INTEGER NULL, ' .
            'updated_at TEXT DEFAULT CURRENT_TIMESTAMP, ' .
            'created_at TEXT DEFAULT CURRENT_TIMESTAMP)'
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

    public function testAConfirmedEmptyRegistryIsDifferentFromAQueryFailure(): void
    {
        $manager = SystemManager::getInstance($this->pdo);

        $empty = $manager->getFeatureFlagsReadResult();
        $this->assertSame('database', $empty['status']);
        $this->assertSame([], $empty['flags']);

        $this->pdo->exec('DROP TABLE feature_flags');
        $failed = $manager->getFeatureFlagsReadResult();
        $this->assertSame('query_error', $failed['status']);
        $this->assertSame([], $failed['flags']);
    }

    public function testFeatureFlagReadReturnsSavedRowsAndRuntimeWiringState(): void
    {
        $manager = SystemManager::getInstance($this->pdo);
        $insert = $this->pdo->prepare(
            'INSERT INTO feature_flags (flag_key, title, description, is_enabled, category) VALUES (?, ?, ?, ?, ?)'
        );
        $insert->execute(['maintenance_mode', 'Maintenance', 'Protected setting', 1, 'system']);
        $insert->execute(['reports_beta', 'Reports beta', 'Registry only', 1, 'reports']);

        $result = $manager->getFeatureFlagsReadResult();

        $this->assertSame('database', $result['status']);
        $this->assertCount(2, $result['flags']);
        $this->assertTrue($result['flags']['maintenance_mode']['runtime_wired']);
        $this->assertFalse($result['flags']['reports_beta']['runtime_wired']);
    }

    public function testFeatureFlagApiAndPageExposeUnknownReadState(): void
    {
        $api = (string)file_get_contents(__DIR__ . '/../../api/system.php');
        $page = (string)file_get_contents(__DIR__ . '/../../admin/system/feature-flags.php');

        $this->assertStringContainsString("'read_status' => \$flagReadResult['status']", $api);
        $this->assertStringContainsString("\$flagReadStatus === 'query_error'", $page);
        $this->assertStringContainsString('Registry counts unavailable', $page);
        $this->assertStringContainsString('The database returned no saved feature-flag rows.', $page);
    }
}
