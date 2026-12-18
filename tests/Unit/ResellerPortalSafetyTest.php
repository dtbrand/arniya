<?php

declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class ResellerPortalSafetyTest extends TestCase
{
    private function portalSource(string $name): string
    {
        return (string)file_get_contents(__DIR__ . '/../../assets/js/' . $name . '.js');
    }

    private function sourceSection(string $source, string $start, string $end): string
    {
        $startAt = strpos($source, $start);
        if ($startAt === false) {
            return '';
        }

        $endAt = strpos($source, $end, $startAt + strlen($start));
        return $endAt === false ? '' : substr($source, $startAt, $endAt - $startAt);
    }

    public function testAddressAndCrmDeletionFailClosedWithoutConfirmationUi(): void
    {
        foreach (['reseller', 'retailer', 'wholesale'] as $portal) {
            $source = $this->portalSource($portal);

            $this->assertStringContainsString('Secure confirmation is unavailable. The address was not removed.', $source);
            $this->assertDoesNotMatchRegularExpression('/else\s*\{\s*performDelete\(\);/s', $source);
        }

        $reseller = $this->portalSource('reseller');
        $this->assertStringContainsString('Secure confirmation is unavailable. The customer was not removed.', $reseller);
        $this->assertStringContainsString('Secure confirmation is unavailable. The reminder was not removed.', $reseller);
        $this->assertDoesNotMatchRegularExpression('/else\s*\{\s*(?:remove|doDelete)\(\);/s', $reseller);
    }

    public function testQuickOrderResetAndProductSelectionMaintainValidMinimumQuantities(): void
    {
        $source = $this->portalSource('reseller');
        $reset = $this->sourceSection($source, 'function resetQoProductSelection() {', 'function handleQoProductChange(');
        $change = $this->sourceSection($source, 'function handleQoProductChange(prodId) {', 'function calculateQoProfit() {');

        $this->assertNotSame('', $reset, 'Quick-order reset handler exists.');
        $this->assertNotSame('', $change, 'Quick-order product-change handler exists.');
        $this->assertStringNotContainsString('qoProductMinimumQuantity(p)', $reset);
        $this->assertStringContainsString("qtyEl.min = '1';", $reset);
        $this->assertStringContainsString("qtyEl.value = '1';", $reset);
        $this->assertStringContainsString('var minimumQty = qoProductMinimumQuantity(p);', $change);
        $this->assertStringContainsString('qtyEl.min = String(minimumQty);', $change);
        $this->assertStringContainsString('if (Number(qtyEl.value) < minimumQty) qtyEl.value = String(minimumQty);', $change);
    }
}
