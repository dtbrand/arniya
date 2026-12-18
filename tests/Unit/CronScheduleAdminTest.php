<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\AuditManager;
use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class CronScheduleAdminTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->exec(
            'CREATE TABLE cron_jobs (' .
            'job_code TEXT PRIMARY KEY, ' .
            'schedule TEXT NOT NULL, ' .
            'next_run_at TEXT NULL)'
        );
        $this->pdo->exec("INSERT INTO cron_jobs (job_code, schedule, next_run_at) VALUES ('test_job', '0 * * * *', NULL)");
        Database::setPdo($this->pdo, false);
        AuditManager::resetInstance();
        SystemManager::resetInstance();
    }

    protected function tearDown(): void
    {
        SystemManager::resetInstance();
        AuditManager::resetInstance();
        Database::setPdo(null, true);
        $this->pdo = null;
        parent::tearDown();
    }

    public function testValidScheduleIsPersistedWithCalculatedNextRunAndInvalidOrMissingJobsAreRejected(): void
    {
        $manager = SystemManager::getInstance($this->pdo);

        $this->assertTrue($manager->saveCronSchedule('test_job', '*/15 * * * *'));
        $saved = $this->pdo->query("SELECT schedule, next_run_at FROM cron_jobs WHERE job_code = 'test_job'")->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('*/15 * * * *', $saved['schedule']);
        $this->assertNotEmpty($saved['next_run_at']);
        $this->assertFalse($manager->saveCronSchedule('test_job', '61 * * * *'));
        $this->assertFalse($manager->saveCronSchedule('missing_job', '0 * * * *'));

        $unchanged = $this->pdo->query("SELECT schedule FROM cron_jobs WHERE job_code = 'test_job'")->fetchColumn();
        $this->assertSame('*/15 * * * *', $unchanged);
    }
}
