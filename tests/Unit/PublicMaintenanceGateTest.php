<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\PublicMaintenanceGate;
use PHPUnit\Framework\TestCase;

final class PublicMaintenanceGateTest extends TestCase
{
    public function testPrimaryStorefrontEntrypointsLoadTheGateBeforeRendering(): void
    {
        foreach (['index.php', 'shop.php', 'collection.php'] as $entrypoint) {
            $source = file_get_contents(dirname(__DIR__, 2) . '/' . $entrypoint);
            $this->assertIsString($source, $entrypoint . ' can be read');
            $bootstrap = strpos($source, "require_once __DIR__ . '/includes/bootstrap.php';");
            $render = strpos($source, '<!doctype html');
            if ($render === false) {
                $render = strpos($source, '<!DOCTYPE html');
            }
            $this->assertNotFalse($bootstrap, $entrypoint . ' loads the shared public bootstrap');
            $this->assertTrue($render === false || $bootstrap < $render, $entrypoint . ' gates requests before HTML output');
        }
    }

    public function testGateCoversPublicPagesAndLeavesOperationalRoutesAvailable(): void
    {
        foreach (['/', '/shop.php', '/checkout.php', '/account.php', '/cms-page.php'] as $path) {
            $this->assertTrue(PublicMaintenanceGate::shouldEnforcePath($path), $path . ' is covered by maintenance mode');
        }

        foreach ([
            '/admin/',
            '/admin/system/maintenance.php',
            '/admin.php',
            '/adminlogin.php',
            '/admin-reset-password.php',
            '/api/orders.php',
            '/db_reset_migrations.php',
            '/dt_install_direct.php',
            '/health.php',
            '/install.php',
            '/logout.php',
            '/reset-password.php',
            '/sitemap.php'
        ] as $path) {
            $this->assertFalse(PublicMaintenanceGate::shouldEnforcePath($path), $path . ' stays available during maintenance');
        }
    }

    public function testExplicitMaintenanceSettingOverridesLegacyFeatureFlagFallback(): void
    {
        $this->assertFalse(PublicMaintenanceGate::resolveMaintenanceState(['maintenance_mode' => '0'], true));
        $this->assertTrue(PublicMaintenanceGate::resolveMaintenanceState(['maintenance_mode' => '1'], false));
        $this->assertFalse(PublicMaintenanceGate::resolveMaintenanceState(['maintenance_mode' => null], true));
        $this->assertTrue(PublicMaintenanceGate::resolveMaintenanceState([], true));
        $this->assertFalse(PublicMaintenanceGate::resolveMaintenanceState([], false));
    }
}
