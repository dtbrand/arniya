<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SystemStorageMetricsTest extends TestCase
{
    public function testStoragePageCountsRegularFilesAndSumsOnlyTheirBytes(): void
    {
        $page = (string)file_get_contents(__DIR__ . '/../../admin/system/storage.php');
        $fileGuard = strpos($page, 'if (!$f->isFile()) continue;');
        $countIncrement = strpos($page, '$fileCount++;');
        $sizeAddition = strpos($page, '$size += $fileSize;');

        $this->assertNotFalse($fileGuard);
        $this->assertNotFalse($countIncrement);
        $this->assertNotFalse($sizeAddition);
        $this->assertLessThan($countIncrement, $fileGuard);
        $this->assertLessThan($sizeAddition, $fileGuard);
        $this->assertStringContainsString("if (!is_int(\$fileSize) || \$fileSize < 0)", $page);
    }
}
