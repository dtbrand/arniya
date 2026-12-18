<?php

declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AdminFooterStatusTest extends TestCase
{
    public function testFooterLinksToMeasuredHealthInsteadOfReportingFixedInfrastructureClaims(): void
    {
        $root = __DIR__ . '/../../';
        $footer = (string)file_get_contents($root . 'admin/includes/adminfooter.php');
        $healthPage = (string)file_get_contents($root . 'admin/system/health.php');

        $this->assertStringContainsString('href="/admin/system/health.php"', $footer);
        $this->assertStringContainsString('System Health Monitor', $footer);
        $this->assertStringContainsString('Run current server checks from the monitor.', $footer);
        $this->assertStringContainsString('$sm->runHealthChecks()', $healthPage);
        $this->assertStringNotContainsString('Hostinger Live Cloud: Synchronized', $footer);
        $this->assertStringNotContainsString('DB Version: <strong>v2.8.4 Enterprise', $footer);
        $this->assertStringNotContainsString('Active CRM WebSockets: <strong>14 Sessions', $footer);
        $this->assertStringNotContainsString('adm-dock-live-dot', $footer);
    }

    public function testWhatsAppDockDoesNotShowAnUnmeasuredLiveIndicator(): void
    {
        $css = (string)file_get_contents(__DIR__ . '/../../admin/assets/css/admin.css');

        $this->assertStringNotContainsString('adm-dock-live-dot', $css);
    }
}
