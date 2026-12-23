<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemManagerMaintenanceRequestTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->exec(
            'CREATE TABLE settings (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'key_name TEXT NOT NULL UNIQUE, value TEXT NULL)'
        );
        $this->pdo->exec(
            'CREATE TABLE feature_flags (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'flag_key TEXT NOT NULL UNIQUE, title TEXT NOT NULL, description TEXT NULL, ' .
            'is_enabled INTEGER NOT NULL DEFAULT 0, category TEXT NOT NULL DEFAULT "core", updated_at TEXT NULL)'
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

    public function testMaintenanceBlocksPublicRequestsAndHonorsAdminIpAndSecretBypasses(): void
    {
        $this->pdo->exec("INSERT INTO settings (key_name, value) VALUES ('maintenance_mode', '1'), ('maintenance_bypass_key', 'test-secret'), ('maintenance_whitelist_ips', '203.0.113.8, 192.0.2.4')");
        $manager = SystemManager::getInstance($this->pdo);

        $this->assertTrue($manager->checkRequestMaintenance('198.51.100.9'));
        $this->assertFalse($manager->checkRequestMaintenance('203.0.113.8'));
        $this->assertFalse($manager->checkRequestMaintenance('198.51.100.9', 'test-secret'));
        $this->assertFalse($manager->checkRequestMaintenance('198.51.100.9', null, ['role' => 'super_admin']));
        $this->assertFalse($manager->checkRequestMaintenance('198.51.100.9', null, ['role' => 'manager']));
    }

    public function testEnabledMaintenanceFeatureFlagAlsoBlocksAndDisabledStateAllowsRequests(): void
    {
        $this->pdo->exec("INSERT INTO feature_flags (flag_key, title, is_enabled) VALUES ('maintenance_mode', 'Maintenance', 1)");
        $manager = SystemManager::getInstance($this->pdo);

        $this->assertTrue($manager->checkRequestMaintenance('198.51.100.9'));
        $this->pdo->exec("UPDATE feature_flags SET is_enabled = 0 WHERE flag_key = 'maintenance_mode'");
        $this->assertFalse($manager->checkRequestMaintenance('198.51.100.9'));
    }

    public function testExplicitOffSettingOverridesAndSynchronizesLegacyMaintenanceFlag(): void
    {
        $this->pdo->exec("INSERT INTO settings (key_name, value) VALUES ('maintenance_mode', '0')");
        $this->pdo->exec("INSERT INTO feature_flags (flag_key, title, is_enabled) VALUES ('maintenance_mode', 'Maintenance', 1)");
        $manager = SystemManager::getInstance($this->pdo);

        $this->assertFalse($manager->isMaintenanceActive(), 'An explicit off setting must override a stale enabled registry row.');
        $result = $manager->toggleMaintenanceMode(false);

        $this->assertTrue($result['success']);
        $this->assertFalse($manager->isMaintenanceActive());
        $this->assertSame(0, (int)$this->pdo->query("SELECT is_enabled FROM feature_flags WHERE flag_key = 'maintenance_mode'")->fetchColumn());
    }

    public function testExplicitNullMaintenanceSettingDoesNotFallBackToLegacyFlag(): void
    {
        $this->pdo->exec("INSERT INTO settings (key_name, value) VALUES ('maintenance_mode', NULL)");
        $this->pdo->exec("INSERT INTO feature_flags (flag_key, title, is_enabled) VALUES ('maintenance_mode', 'Maintenance', 1)");

        $this->assertFalse(SystemManager::getInstance($this->pdo)->isMaintenanceActive());
    }
}
