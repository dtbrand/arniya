<?php

declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\ProductImportCsv;
use PHPUnit\Framework\TestCase;

final class ProductImportCsvTest extends TestCase
{
    public function testMapsUniqueHeadersAndRemovesExportBom(): void
    {
        $result = ProductImportCsv::mapHeaders(["\xEF\xBB\xBFtitle", 'sku', 'retail_price']);

        self::assertNull($result['error']);
        self::assertSame(['title' => 0, 'sku' => 1, 'retail_price' => 2], $result['map']);
    }

    public function testRejectsDuplicateHeadersAfterCaseAndWhitespaceNormalization(): void
    {
        $result = ProductImportCsv::mapHeaders(['title', ' SKU ', 'sku', 'retail_price']);

        self::assertSame([], $result['map']);
        self::assertStringContainsString('headers must be unique', (string)$result['error']);
    }

    public function testRejectsMultipleAliasesForTheSameCatalogField(): void
    {
        $result = ProductImportCsv::mapHeaders(['title', 'product_title', 'retail_price']);

        self::assertSame([], $result['map']);
        self::assertStringContainsString('more than one column for product title', (string)$result['error']);
    }
}
