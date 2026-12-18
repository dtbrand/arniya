<?php

declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class AdminConfirmationTest extends TestCase
{
    private const CONFIRMATION_FILES = [
        'admin/marketing/sliders.php',
        'admin/marketing/share-templates.php',
        'admin/marketing/index.php',
        'admin/marketing/collections.php',
        'admin/marketing/banners.php',
        'admin/marketing/announcements.php',
        'admin/marketing/expired.php',
        'admin/marketing/coupons.php',
        'admin/categories.php',
        'admin/products.php',
        'admin/customers/edit.php',
        'admin/customers/pending.php',
        'admin/customers/assets/js/customer-list.js',
        'admin/customers/assets/js/customer-view.js',
        'admin/customers/assets/js/bulk-actions.js',
    ];

    private function source(string $path): string
    {
        return (string)file_get_contents(__DIR__ . '/../../' . $path);
    }

    public function testAdminDestructiveActionsDoNotUseNativeBrowserConfirmation(): void
    {
        foreach (self::CONFIRMATION_FILES as $path) {
            $this->assertDoesNotMatchRegularExpression('/\bconfirm\s*\(/', $this->source($path), $path);
        }
    }

    public function testSharedConfirmationHelperFailsClosedAndResubmitsFormsOnlyAfterApproval(): void
    {
        $source = $this->source('admin/assets/js/admin-confirm.js');

        $this->assertStringContainsString("if (typeof window.dtShowConfirmModal !== 'function')", $source);
        $this->assertStringContainsString('No action was taken.', $source);
        $this->assertStringContainsString('event.preventDefault();', $source);
        $this->assertStringContainsString("form.dataset.dtConfirmApproved === '1'", $source);
        $this->assertStringContainsString('form.requestSubmit(event.submitter)', $source);
        $this->assertStringContainsString('HTMLFormElement.prototype.submit.call(form)', $source);
        $this->assertStringContainsString("form.dataset.dtConfirmApproved = '1'", $source);
    }

    public function testConfirmationProviderLoadsOnAdminHeaderAndStandaloneLegacyCatalogPages(): void
    {
        $header = $this->source('admin/includes/adminheader.php');
        $this->assertStringContainsString('/admin/assets/js/admin-confirm.js', $header);

        foreach (['admin/categories.php', 'admin/products.php'] as $path) {
            $source = $this->source($path);
            $this->assertStringContainsString('/admin/assets/js/admin-confirm.js', $source, $path);
            $this->assertStringContainsString('dtConfirmAdminForm(this, event,', $source, $path);
        }

        foreach ([
            'admin/customers/index.php' => '/admin/customers/assets/js/customer-list.js',
            'admin/customers/view.php' => '/admin/customers/assets/js/customer-view.js',
            'admin/customers/pending.php' => 'function dtReviewTradeKyc',
        ] as $path => $controller) {
            $source = $this->source($path);
            $this->assertStringContainsString("include_once __DIR__ . '/../includes/adminheader.php'", $source, $path);
            $this->assertLessThan(strpos($source, $controller), strpos($source, "include_once __DIR__ . '/../includes/adminheader.php'"), $path);
        }
    }
}
