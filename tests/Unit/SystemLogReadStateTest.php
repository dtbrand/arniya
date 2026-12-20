<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemLogReadStateTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE system_logs (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'channel TEXT NOT NULL, ' .
            'level TEXT NOT NULL, ' .
            'message TEXT NOT NULL, ' .
            'context TEXT NULL, ' .
            'created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)'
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

    public function testConfirmedEmptySystemLogTableIsDifferentFromAQueryFailure(): void
    {
        $manager = SystemManager::getInstance($this->pdo);

        $empty = $manager->getSystemLogs();
        $this->assertSame('database', $empty['read_status']);
        $this->assertSame('database', $empty['structured_read_status']);
        $this->assertSame([], $empty['logs']);

        $this->pdo->exec('DROP TABLE system_logs');
        $this->pdo->exec('CREATE TABLE system_logs (id INTEGER PRIMARY KEY, message TEXT NOT NULL)');
        $failed = $manager->getSystemLogs();
        $this->assertSame('query_error', $failed['structured_read_status']);
        $this->assertContains($failed['read_status'], ['query_error', 'partial']);
        foreach ($failed['logs'] as $log) {
            $this->assertSame('php_error', $log['channel'] ?? null);
        }
    }

    public function testLogApiAndPageExposePartialReadFailures(): void
    {
        $api = (string)file_get_contents(__DIR__ . '/../../api/system.php');
        $page = (string)file_get_contents(__DIR__ . '/../../admin/system/logs.php');

        $this->assertStringContainsString("'logs' => \$sm->getSystemLogs", $api);
        $this->assertStringContainsString("\$logReadStatus === 'partial'", $page);
        $this->assertStringContainsString('Results may contain only entries from the local PHP error log.', $page);
        $this->assertStringContainsString('structured_read_status', (string)file_get_contents(__DIR__ . '/../../src/SystemManager.php'));
    }
}
