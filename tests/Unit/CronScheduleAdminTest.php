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
            'next_run_at TEXT NULL, ' .
            'is_active INTEGER NOT NULL DEFAULT 0)'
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
        $this->pdo->exec("INSERT INTO cron_jobs (job_code, schedule, next_run_at) VALUES ('order_timeout_cleanup', '*/30 * * * *', NULL)");

        $this->assertTrue($manager->saveCronSchedule('order_timeout_cleanup', '*/15 * * * *'));
        $saved = $this->pdo->query("SELECT schedule, next_run_at FROM cron_jobs WHERE job_code = 'order_timeout_cleanup'")->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('*/15 * * * *', $saved['schedule']);
        $this->assertNotEmpty($saved['next_run_at']);
        $this->assertFalse($manager->saveCronSchedule('order_timeout_cleanup', '61 * * * *'));
        $this->assertFalse($manager->saveCronSchedule('missing_job', '0 * * * *'));

        $unchanged = $this->pdo->query("SELECT schedule FROM cron_jobs WHERE job_code = 'order_timeout_cleanup'")->fetchColumn();
        $this->assertSame('*/15 * * * *', $unchanged);
    }

    public function testUnsupportedCronCannotSaveAnInertSchedule(): void
    {
        $manager = SystemManager::getInstance($this->pdo);

        $this->assertFalse($manager->saveCronSchedule('test_job', '*/15 * * * *'));
        $saved = $this->pdo->query("SELECT schedule, next_run_at FROM cron_jobs WHERE job_code = 'test_job'")->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('0 * * * *', $saved['schedule']);
        $this->assertNull($saved['next_run_at']);
    }

    public function testUnsupportedCronCannotBeEnabledButCanBePaused(): void
    {
        $manager = SystemManager::getInstance($this->pdo);

        $enable = $manager->toggleCronJob('test_job', true);
        $this->assertFalse($enable['success']);
        $this->assertStringContainsString('no executable handler', strtolower($enable['message']));
        $this->assertSame(0, (int)$this->pdo->query("SELECT is_active FROM cron_jobs WHERE job_code = 'test_job'")->fetchColumn());

        $this->pdo->exec("UPDATE cron_jobs SET is_active = 1 WHERE job_code = 'test_job'");
        $pause = $manager->toggleCronJob('test_job', false);
        $this->assertTrue($pause['success']);
        $this->assertSame(0, (int)$this->pdo->query("SELECT is_active FROM cron_jobs WHERE job_code = 'test_job'")->fetchColumn());
    }

    public function testImplementedCronCanBeEnabledAndMissingCronIsRejected(): void
    {
        $manager = SystemManager::getInstance($this->pdo);
        $this->pdo->exec("INSERT INTO cron_jobs (job_code, schedule) VALUES ('order_timeout_cleanup', '*/5 * * * *')");

        $enable = $manager->toggleCronJob('order_timeout_cleanup', true);
        $this->assertTrue($enable['success']);
        $this->assertSame(1, (int)$this->pdo->query("SELECT is_active FROM cron_jobs WHERE job_code = 'order_timeout_cleanup'")->fetchColumn());

        $missing = $manager->toggleCronJob('missing_job', true);
        $this->assertFalse($missing['success']);
        $this->assertSame('Cron job is not registered.', $missing['message']);
    }
}
