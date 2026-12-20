<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemCronReadStateTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE cron_jobs (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'job_code TEXT NOT NULL UNIQUE, ' .
            'name TEXT NOT NULL, ' .
            'description TEXT NULL, ' .
            'schedule TEXT NOT NULL, ' .
            'is_active INTEGER NOT NULL DEFAULT 0, ' .
            'last_run_at TEXT NULL, ' .
            'next_run_at TEXT NULL, ' .
            'last_status TEXT NOT NULL DEFAULT \'idle\', ' .
            'last_error TEXT NULL, ' .
            'last_duration_ms INTEGER NOT NULL DEFAULT 0, ' .
            'total_runs INTEGER NOT NULL DEFAULT 0)'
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

    public function testConfirmedEmptyCronRegistryIsDifferentFromAReadFailure(): void
    {
        $manager = SystemManager::getInstance($this->pdo);

        $empty = $manager->getCronJobsReadResult();
        $this->assertSame('database', $empty['status']);
        $this->assertSame([], $empty['jobs']);

        $this->pdo->exec('DROP TABLE cron_jobs');
        $failed = $manager->getCronJobsReadResult();
        $this->assertSame('query_error', $failed['status']);
        $this->assertSame([], $failed['jobs']);

        $queuePillar = array_values(array_filter(
            $manager->runHealthChecks()['pillars'] ?? [],
            static fn(array $pillar): bool => ($pillar['name'] ?? '') === 'queue'
        ))[0] ?? [];
        $this->assertSame('Registry query failed', $queuePillar['value'] ?? null);
        $this->assertSame('unknown', $queuePillar['status'] ?? null);
    }

    public function testCronReadPreservesRegisteredJobsAndHandlerTruth(): void
    {
        $manager = SystemManager::getInstance($this->pdo);
        $insert = $this->pdo->prepare(
            'INSERT INTO cron_jobs (job_code, name, description, schedule, is_active) VALUES (?, ?, ?, ?, ?)'
        );
        $insert->execute(['backup_hourly_snapshot', 'Backup', 'Implemented handler', '0 * * * *', 1]);
        $insert->execute(['marketing_digest', 'Marketing digest', 'No handler yet', '0 8 * * *', 0]);

        $result = $manager->getCronJobsReadResult();

        $this->assertSame('database', $result['status']);
        $this->assertCount(2, $result['jobs']);
        $this->assertTrue($result['jobs'][0]['has_handler']);
        $this->assertFalse($result['jobs'][1]['has_handler']);
    }

    public function testCronApiAndPageExposeUnknownReadStateInsteadOfZero(): void
    {
        $api = (string)file_get_contents(__DIR__ . '/../../api/system.php');
        $page = (string)file_get_contents(__DIR__ . '/../../admin/system/cron.php');

        $this->assertStringContainsString("'read_status' => \$cronReadResult['status']", $api);
        $this->assertStringContainsString("Registered Cron Jobs (<?= \$cronReadStatus === 'database'", $page);
        $this->assertStringContainsString('Registry counts unavailable', $page);
        $this->assertStringContainsString('The cron registry query failed.', $page);
        $this->assertStringContainsString("'value' => match (\$cronReadStatus)", (string)file_get_contents(__DIR__ . '/../../src/SystemManager.php'));
    }
}
