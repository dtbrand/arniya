<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemBackupReadStateTest extends TestCase
{
    private ?\PDO $pdo = null;
    private string $fixtureRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $tmpDir = getenv('TMPDIR');
        if (!is_string($tmpDir) || !is_dir($tmpDir)) {
            $this->markTestSkipped('TMPDIR is not available for isolated backup fixtures.');
        }
        $this->fixtureRoot = rtrim($tmpDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'dt-backup-read-state-' . bin2hex(random_bytes(8));
        if (!mkdir($this->fixtureRoot, 0700, true)) {
            $this->fail('Could not create isolated backup fixture.');
        }
        $this->pdo = dt_test_sqlite_pdo();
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

    public function testBackupDirectoryReadStatusDistinguishesMissingAndAvailableDirectories(): void
    {
        $missing = $this->fixtureRoot . DIRECTORY_SEPARATOR . 'missing';
        $available = $this->fixtureRoot . DIRECTORY_SEPARATOR . 'available';
        mkdir($available, 0700);

        $this->assertSame('unavailable', $this->readStatus($missing));
        $this->assertSame('ok', $this->readStatus($available));
    }

    public function testBackupDirectoryReadStatusRejectsSymlinkedArchiveDirectory(): void
    {
        $target = $this->fixtureRoot . DIRECTORY_SEPARATOR . 'target';
        $link = $this->fixtureRoot . DIRECTORY_SEPARATOR . 'archive-link';
        mkdir($target, 0700);
        if (!@symlink($target, $link)) {
            $this->markTestSkipped('This filesystem does not permit isolated symlink fixtures.');
        }

        $this->assertSame('unsafe_path', $this->readStatus($link));
    }

    public function testBackupListApiAndAdminPageExposeArchiveReadState(): void
    {
        $api = (string)file_get_contents(__DIR__ . '/../../api/system.php');
        $dedicatedApi = (string)file_get_contents(__DIR__ . '/../../api/system/backup.php');
        $page = (string)file_get_contents(__DIR__ . '/../../admin/system/backups.php');

        $this->assertStringContainsString("'read_status' => \$backupReadResult['status']", $api);
        $this->assertStringContainsString("'database_available' => \$sm->isDatabaseAvailable()", $api);
        $this->assertStringContainsString('$backupReadResult = SystemManager::getInstance()->getBackupHistoryReadResult();', $dedicatedApi);
        $this->assertStringContainsString("'read_status' => \$backupStoreStatus", $dedicatedApi);
        $this->assertStringContainsString('$backupReadResult = $sm->getBackupHistoryReadResult();', $page);
        $this->assertStringContainsString("\$backupCanManage = strtolower((string)(\$_SESSION['admin_user']['role'] ?? '')) === 'super_admin';", $page);
        $this->assertStringContainsString('<?php if ($backupCanManage): ?>', $page);
        $this->assertStringContainsString('Backup directory is a symlink and was blocked for safety.', $page);
        $this->assertStringNotContainsString('$backupStoreAvailable = is_dir($backupDir) && is_readable($backupDir);', $page);
    }

    private function readStatus(string $directory): string
    {
        $manager = SystemManager::getInstance($this->pdo);
        $method = new \ReflectionMethod(SystemManager::class, 'getBackupDirectoryReadStatus');
        return (string)$method->invoke($manager, $directory);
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
