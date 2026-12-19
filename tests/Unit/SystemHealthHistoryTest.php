<?php
declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\SystemManager;
use PHPUnit\Framework\TestCase;

final class SystemHealthHistoryTest extends TestCase
{
    private ?\PDO $pdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo = dt_test_sqlite_pdo();
        $this->pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE system_health_history (' .
            'id INTEGER PRIMARY KEY AUTOINCREMENT, ' .
            'overall_status TEXT NOT NULL, ' .
            'pillars_json TEXT NOT NULL, ' .
            'checked_at TEXT NOT NULL)'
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

    public function testSnapshotStoresOnlyAllowlistedStatusAndLatencyFields(): void
    {
        $manager = SystemManager::getInstance($this->pdo);
        $health = [
            'overall' => 'PASS',
            'checked_at' => 'untrusted timestamp is ignored',
            'server' => 'private-host.example',
            'pillars' => [
                [
                    'name' => 'DATABASE',
                    'status' => 'PASS',
                    'latency' => 12.34,
                    'value' => 'MySQL 8.0 private-host.example',
                    'error' => 'private database detail',
                    'ip_address' => '192.0.2.1',
                ],
                ['name' => 'untrusted_host', 'status' => 'fail', 'error' => 'secret'],
                ['name' => 'php', 'status' => 'untrusted', 'value' => 'secret'],
            ],
        ];

        $this->assertTrue($manager->recordHealthSnapshot($health));
        $this->assertSame('saved', $manager->getHealthHistoryWriteStatus());

        $raw = $this->pdo->query('SELECT overall_status, pillars_json FROM system_health_history')->fetch(\PDO::FETCH_ASSOC);
        $this->assertSame('pass', $raw['overall_status']);
        $this->assertSame(
            [['name' => 'database', 'status' => 'pass', 'latency' => 12.3]],
            json_decode($raw['pillars_json'], true)
        );
        $this->assertStringNotContainsString('private-host', $raw['pillars_json']);
        $this->assertStringNotContainsString('secret', $raw['pillars_json']);

        $history = $manager->getHealthHistory();
        $this->assertSame('database', $manager->getHealthHistoryReadStatus());
        $this->assertCount(1, $history);
        $this->assertSame('pass', $history[0]['overall_status']);
        $this->assertSame('database', $history[0]['pillars'][0]['name']);
    }

    public function testHistoryLimitIsClampedAndOldSnapshotsArePruned(): void
    {
        $manager = SystemManager::getInstance($this->pdo);
        $insert = $this->pdo->prepare(
            'INSERT INTO system_health_history (overall_status, pillars_json, checked_at) VALUES (?, ?, ?)'
        );
        foreach (['2025-01-01 00:00:00', '2026-12-18 10:00:00', '2026-12-18 11:00:00'] as $timestamp) {
            $insert->execute(['pass', '[]', $timestamp]);
        }

        $this->assertCount(2, $manager->getHealthHistory(2));
        $this->assertCount(1, $manager->getHealthHistory(0));

        $this->assertTrue($manager->recordHealthSnapshot([
            'overall' => 'warn',
            'pillars' => [['name' => 'php', 'status' => 'warn', 'latency' => null]],
        ]));
        $this->assertSame(0, (int)$this->pdo->query(
            "SELECT COUNT(*) FROM system_health_history WHERE checked_at < datetime('now', '-90 days')"
        )->fetchColumn());
    }

    public function testMissingMigrationReportsReadAndWriteErrors(): void
    {
        $this->pdo->exec('DROP TABLE system_health_history');
        $manager = SystemManager::getInstance($this->pdo);

        $this->assertFalse($manager->recordHealthSnapshot([
            'overall' => 'pass',
            'pillars' => [['name' => 'php', 'status' => 'pass']],
        ]));
        $this->assertSame('query_error', $manager->getHealthHistoryWriteStatus());
        $this->assertSame([], $manager->getHealthHistory());
        $this->assertSame('query_error', $manager->getHealthHistoryReadStatus());
    }

    public function testDemoModeDoesNotClaimSnapshotsWerePersisted(): void
    {
        Database::setPdo(null, true);
        SystemManager::resetInstance();
        $manager = SystemManager::getInstance();

        $this->assertFalse($manager->recordHealthSnapshot(['pillars' => []]));
        $this->assertSame('demo', $manager->getHealthHistoryWriteStatus());
        $this->assertSame([], $manager->getHealthHistory());
        $this->assertSame('demo', $manager->getHealthHistoryReadStatus());
    }

    public function testConnectionFailureIsUnavailableRatherThanDemo(): void
    {
        $databaseEnv = ['DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_NAME', 'DB_USERNAME', 'DB_USER', 'DB_PASSWORD', 'DB_PASS'];
        $originalEnv = [];
        foreach ($databaseEnv as $name) {
            $originalEnv[$name] = getenv($name);
        }

        try {
            putenv('DB_HOST=127.0.0.1');
            putenv('DB_PORT=1');
            putenv('DB_DATABASE=dt_health_outage_test');
            putenv('DB_NAME=dt_health_outage_test');
            putenv('DB_USERNAME=dt_health_outage_test');
            putenv('DB_USER=dt_health_outage_test');
            putenv('DB_PASSWORD=invalid');
            putenv('DB_PASS=invalid');
            Database::reset();

            $this->assertNull(Database::getConnection());
            $this->assertTrue(Database::isMockMode());
            $this->assertFalse(Database::isDemoMode());

            SystemManager::resetInstance();
            $manager = SystemManager::getInstance();
            $this->assertFalse($manager->recordHealthSnapshot([
                'overall' => 'pass',
                'pillars' => [['name' => 'php', 'status' => 'pass']],
            ]));
            $this->assertSame('unavailable', $manager->getHealthHistoryWriteStatus());
            $this->assertSame([], $manager->getHealthHistory());
            $this->assertSame('unavailable', $manager->getHealthHistoryReadStatus());
        } finally {
            foreach ($originalEnv as $name => $value) {
                if ($value === false) {
                    putenv($name);
                } else {
                    putenv($name . '=' . $value);
                }
            }
            Database::setPdo($this->pdo, false);
            SystemManager::resetInstance();
        }
    }
}
