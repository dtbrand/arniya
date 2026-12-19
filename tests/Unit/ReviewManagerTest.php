<?php

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\ReviewManager;
use PDO;
use PHPUnit\Framework\TestCase;

final class ReviewManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Database::reset();
        ReviewManager::resetMockData();
    }

    protected function tearDown(): void
    {
        Database::reset();
        ReviewManager::resetMockData();
        parent::tearDown();
    }

    public function testModerationRejectsMissingReviewId(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (1, 'pending')");
        Database::setPdo($pdo, false);

        $this->assertFalse(ReviewManager::moderateReview(99999, 'approved', 'Admin', 'Missing row'));
        $this->assertSame(0, (int)$pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'review_audit_logs'")->fetchColumn());
    }

    public function testModerationDatabaseFailureDoesNotFallBackToMockSuccess(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE reviews (id INTEGER PRIMARY KEY, status TEXT);
            INSERT INTO reviews (id, status) VALUES (1, 'pending')");
        Database::setPdo($pdo, false);

        // Mock review #1 exists after resetMockData(). A persistent write error
        // must still fail instead of succeeding against that in-memory fixture.
        $this->assertFalse(ReviewManager::moderateReview(1, 'approved', 'Admin', 'Must not be mocked'));
        $this->assertSame('pending', $pdo->query('SELECT status FROM reviews WHERE id = 1')->fetchColumn());
    }

    public function testModerationOfAnExistingReviewRemainsIdempotentlySuccessful(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (7, 'pending')");
        Database::setPdo($pdo, false);

        $this->assertTrue(ReviewManager::moderateReview(7, 'approved', 'Admin', 'Verified'));
        $this->assertTrue(ReviewManager::moderateReview(7, 'approved', 'Admin', 'Verified'));
        $this->assertSame('approved', $pdo->query('SELECT status FROM reviews WHERE id = 7')->fetchColumn());
    }

    private function createReviewDatabase(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE reviews (
            id INTEGER PRIMARY KEY,
            status TEXT,
            moderated_by TEXT,
            moderated_at TEXT,
            moderation_notes TEXT,
            flag_reason TEXT,
            updated_at TEXT
        )');
        return $pdo;
    }
}
