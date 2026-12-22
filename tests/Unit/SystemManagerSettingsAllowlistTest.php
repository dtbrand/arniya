<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemManagerSettingsAllowlistTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->exec(
            'CREATE TABLE settings (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'key_name TEXT NOT NULL UNIQUE, ' .
            'value TEXT NULL, ' .
            'updated_at TEXT DEFAULT CURRENT_TIMESTAMP)'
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

    public function testMaintenanceSettingsAllowOnlyNonToggleConfigurationFields(): void
    {
        $manager = SystemManager::getInstance($this->pdo);

        $this->assertSame(
            ['maintenance_message', 'maintenance_eta', 'maintenance_whitelist_ips'],
            $manager->getAllowedSettingsKeys('maintenance')
        );
        $this->assertFalse($manager->saveSettings('maintenance', ['maintenance_mode' => '1'], 'test-csrf', 1));
        $this->assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn());
        $this->assertNull($manager->getAllowedSettingsKeys('unknown_section'));
    }

    public function testGeneralSettingsRejectFeatureFlagsAndValuesWithoutRuntimeConsumers(): void
    {
        $manager = SystemManager::getInstance($this->pdo);
        $unsupported = [
            'items_per_page',
            'enable_registration',
            'enable_reviews',
            'enable_wishlist',
            'enable_catalogue_mode',
            'debug_mode',
        ];
        $allowed = $manager->getAllowedSettingsKeys('general');

        $this->assertIsArray($allowed);
        foreach ($unsupported as $key) {
            $this->assertNotContains($key, $allowed, "{$key} must not be exposed as a working general setting");
        }
        $this->assertFalse($manager->saveSettings('general', array_fill_keys($unsupported, '1'), 'test-csrf', 1));
        $this->assertSame(0, (int)$this->pdo->query('SELECT COUNT(*) FROM settings')->fetchColumn());
        $this->assertContains('site_name', $allowed, 'legacy brand settings remain available for compatibility');
        $this->assertContains('support_phone', $allowed, 'supported contact settings remain available');
    }
}
