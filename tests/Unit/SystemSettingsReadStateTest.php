<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemSettingsReadStateTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE settings (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'key_name TEXT NOT NULL UNIQUE, ' .
            'value TEXT NULL, ' .
            'updated_at TEXT NULL)'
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

    public function testConfirmedEmptySettingsAreDifferentFromAQueryFailureAndWritesFailClosed(): void
    {
        $manager = SystemManager::getInstance($this->pdo);
        $empty = $manager->getSettingsReadResult('maintenance');
        $this->assertSame('database', $empty['status']);
        $this->assertSame('', $empty['settings']['maintenance_message']);

        $this->pdo->exec('DROP TABLE settings');
        $this->pdo->exec('CREATE TABLE settings (key_name TEXT NOT NULL UNIQUE)');
        $failed = $manager->getSettingsReadResult('maintenance');
        $this->assertSame('query_error', $failed['status']);
        $this->assertSame('', $manager->getSettings('maintenance')['maintenance_message']);

        $save = $manager->updateSettings(['site_name' => 'Blocked update']);
        $this->assertFalse($save['success']);
        $this->assertSame(0, $save['saved']);
    }

    public function testSettingsReadPreservesStoredValuesAndSectionShape(): void
    {
        $this->pdo->exec("INSERT INTO settings (key_name, value) VALUES ('maintenance_message', 'Saved maintenance message')");
        $result = SystemManager::getInstance($this->pdo)->getSettingsReadResult('maintenance');

        $this->assertSame('database', $result['status']);
        $this->assertSame('Saved maintenance message', $result['settings']['maintenance_message']);
        $this->assertArrayHasKey('maintenance_eta', $result['settings']);
    }

    public function testSettingsApiExposesReadState(): void
    {
        $api = (string)file_get_contents(__DIR__ . '/../../api/system.php');
        $this->assertStringContainsString("'read_status' => \$settingsReadResult['status']", $api);
        $this->assertStringContainsString("'settings' => \$settingsReadResult['settings']", $api);
    }
}
