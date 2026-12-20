<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemCachePurgeTest extends TestCase
{
    private ?\PDO $pdo = null;
    private string $fixtureRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $tmpDir = getenv('TMPDIR');
        if (!is_string($tmpDir) || !is_dir($tmpDir)) {
            $this->markTestSkipped('TMPDIR is not available for isolated cache fixtures.');
        }
        $this->fixtureRoot = rtrim($tmpDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dt-cache-purge-' . bin2hex(random_bytes(8));
        if (!mkdir($this->fixtureRoot, 0700, true)) {
            $this->fail('Could not create isolated cache fixture.');
        }
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        Database::setPdo($this->pdo, false);
        SystemManager::resetInstance();
    }

    protected function tearDown(): void
    {
        $this->removeFixtureTree($this->fixtureRoot);
        SystemManager::resetInstance();
        Database::setPdo(null, true);
        $this->pdo = null;
        parent::tearDown();
    }

    public function testPurgeRemovesNestedRegularFilesAndLeavesDirectories(): void
    {
        $cacheDir = $this->fixtureRoot . DIRECTORY_SEPARATOR . 'cache';
        $nestedDir = $cacheDir . DIRECTORY_SEPARATOR . 'nested' . DIRECTORY_SEPARATOR . 'deep';
        mkdir($nestedDir, 0700, true);
        $topFile = $cacheDir . DIRECTORY_SEPARATOR . 'top.cache';
        $nestedFile = $nestedDir . DIRECTORY_SEPARATOR . 'nested.cache';
        file_put_contents($topFile, 'abc');
        file_put_contents($nestedFile, '12345');

        $result = $this->purgeDirectory($cacheDir);

        $this->assertTrue($result['success']);
        $this->assertSame(2, $result['deleted_files']);
        $this->assertFileDoesNotExist($topFile);
        $this->assertFileDoesNotExist($nestedFile);
        $this->assertDirectoryExists($nestedDir);
    }

    public function testCacheInventoryMeasuresNestedRegularFileBytes(): void
    {
        $cacheDir = $this->fixtureRoot . DIRECTORY_SEPARATOR . 'cache';
        $nestedDir = $cacheDir . DIRECTORY_SEPARATOR . 'nested';
        mkdir($nestedDir, 0700, true);
        file_put_contents($cacheDir . DIRECTORY_SEPARATOR . 'top.cache', 'abc');
        file_put_contents($nestedDir . DIRECTORY_SEPARATOR . 'nested.cache', '12345');

        $manager = SystemManager::getInstance($this->pdo);
        $method = new \ReflectionMethod(SystemManager::class, 'inspectApplicationCache');
        $result = $method->invoke($manager, (string)realpath($cacheDir));

        $this->assertTrue($result['success']);
        $this->assertCount(2, $result['files']);
        $this->assertSame(8, $result['size_bytes']);
    }

    public function testNestedSymlinkBlocksTheWholePurgeBeforeAnyFileIsDeleted(): void
    {
        $cacheDir = $this->fixtureRoot . DIRECTORY_SEPARATOR . 'cache';
        $nestedDir = $cacheDir . DIRECTORY_SEPARATOR . 'nested';
        mkdir($nestedDir, 0700, true);
        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . 'keep-until-safe.cache';
        $outsideFile = $this->fixtureRoot . DIRECTORY_SEPARATOR . 'outside.cache';
        $linkPath = $nestedDir . DIRECTORY_SEPARATOR . 'linked.cache';
        file_put_contents($cacheFile, 'keep');
        file_put_contents($outsideFile, 'outside');
        if (!@symlink($outsideFile, $linkPath)) {
            $this->markTestSkipped('This filesystem does not permit isolated symlink fixtures.');
        }

        $result = $this->purgeDirectory($cacheDir);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['deleted_files']);
        $this->assertFileExists($cacheFile);
        $this->assertFileExists($outsideFile);
        $this->assertTrue(is_link($linkPath));
    }

    public function testCacheManagerShowsRecursiveFileCacheMetrics(): void
    {
        $page = (string)file_get_contents(__DIR__ . '/../../admin/system/cache.php');
        $this->assertStringContainsString('Application File Cache', $page);
        $this->assertStringContainsString('nested cache files', $page);
        $this->assertStringContainsString('including nested files.', $page);
    }

    private function purgeDirectory(string $cacheDir): array
    {
        $manager = SystemManager::getInstance($this->pdo);
        $method = new \ReflectionMethod(SystemManager::class, 'purgeApplicationCacheDirectory');
        return $method->invoke($manager, $cacheDir);
    }

    private function removeFixtureTree(string $path): void
    {
        if ($path === '' || (!file_exists($path) && !is_link($path))) return;
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        foreach (new \FilesystemIterator($path, \FilesystemIterator::SKIP_DOTS) as $entry) {
            $this->removeFixtureTree($entry->getPathname());
        }
        @rmdir($path);
    }
}
