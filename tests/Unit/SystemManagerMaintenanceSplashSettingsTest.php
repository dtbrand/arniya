<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemManagerMaintenanceSplashSettingsTest extends TestCase
{
    public function testCurrentStoreSettingsAndContactOverrideTakePriorityOverLegacyValues(): void
    {
        $resolved = SystemManager::resolveMaintenanceSplashSettings([
            'store_title' => 'Saved Brand & Co',
            'site_name' => 'Stale Site Name',
            'app_name' => 'Stale App Name',
            'support_phone' => '+91 90000 11111',
            'store_phone' => '+91 90000 99999',
            'contact_whatsapp_hotline' => '+91 90000 33333',
            'whatsapp_number' => '+91 90000 22222',
            'store_whatsapp' => '919000099999'
        ]);

        $this->assertSame('Saved Brand & Co', $resolved['title']);
        $this->assertSame('+91 90000 11111', $resolved['phone']);
        $this->assertSame('+91 90000 33333', $resolved['whatsapp_display']);
        $this->assertSame('919000033333', $resolved['whatsapp_target']);
    }

    public function testCurrentWhatsAppAndBrandSettingsWorkWithoutLegacyValues(): void
    {
        $resolved = SystemManager::resolveMaintenanceSplashSettings([
            'store_title' => 'Current Brand',
            'support_phone' => '7046300000',
            'whatsapp_number' => '+91 70463 00000'
        ]);

        $this->assertSame('Current Brand', $resolved['title']);
        $this->assertSame('7046300000', $resolved['phone']);
        $this->assertSame('+91 70463 00000', $resolved['whatsapp_display']);
        $this->assertSame('917046300000', $resolved['whatsapp_target']);
    }

    public function testLegacySettingsAndSafeDefaultsRemainAvailable(): void
    {
        $legacy = SystemManager::resolveMaintenanceSplashSettings([
            'app_name' => 'Legacy Brand',
            'store_phone' => '+91 70463 63528',
            'store_whatsapp' => '917046363528'
        ]);

        $this->assertSame('Legacy Brand', $legacy['title']);
        $this->assertSame('+91 70463 63528', $legacy['phone']);
        $this->assertSame('917046363528', $legacy['whatsapp_target']);

        $defaults = SystemManager::resolveMaintenanceSplashSettings([
            'store_title' => ['invalid'],
            'support_phone' => '',
            'whatsapp_number' => 'not a phone number'
        ]);

        $this->assertSame("DT Brand's (Jai Hanuman Tex)", $defaults['title']);
        $this->assertSame('Not recorded', $defaults['phone']);
        $this->assertSame('917046363528', $defaults['whatsapp_target']);
    }

    public function testMaintenanceEtaParsesInIndiaTimeAndRejectsInvalidDates(): void
    {
        $eta = SystemManager::parseMaintenanceEta('2026-12-24T16:30');

        $this->assertNotNull($eta);
        $this->assertSame('Asia/Kolkata', $eta->getTimezone()->getName());
        $this->assertSame('2026-12-24T16:30:00+05:30', $eta->format(DATE_ATOM));
        $this->assertTrue(SystemManager::isValidMaintenanceEta(''));
        $this->assertFalse(SystemManager::isValidMaintenanceEta('2026-02-30T16:30'));
        $this->assertFalse(SystemManager::isValidMaintenanceEta('tomorrow afternoon'));
        $this->assertNull(SystemManager::parseMaintenanceEta('2026-02-30T16:30'));
    }
}
