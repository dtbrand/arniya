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
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM review_audit_logs')->fetchColumn());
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
        $this->assertSame(2, (int)$pdo->query("SELECT COUNT(*) FROM review_audit_logs WHERE review_id = 7 AND action = 'approved'")->fetchColumn());
    }

    public function testModerationRollsBackWhenAuditWriteFails(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (9, 'pending');
            CREATE TRIGGER reject_review_audit BEFORE INSERT ON review_audit_logs BEGIN SELECT RAISE(ABORT, 'audit rejected'); END;");
        Database::setPdo($pdo, false);

        $this->assertFalse(ReviewManager::moderateReview(9, 'approved', 'Admin', 'Test audit failure'));
        $this->assertSame('pending', $pdo->query('SELECT status FROM reviews WHERE id = 9')->fetchColumn());
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM review_audit_logs')->fetchColumn());
    }

    public function testStoreReplyRejectsMissingReviewAndPersistentWriteFailure(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (1, 'pending');
            CREATE TRIGGER reject_review_reply BEFORE UPDATE ON reviews WHEN OLD.id = 1 BEGIN SELECT RAISE(ABORT, 'reply rejected'); END;");
        Database::setPdo($pdo, false);

        $this->assertFalse(ReviewManager::saveStoreReply(99999, 'A reply', 'Admin'));
        $this->assertFalse(ReviewManager::saveStoreReply(1, 'A reply', 'Admin'), 'A database error must not succeed against the demo review with ID 1.');
        $this->assertSame('pending', $pdo->query('SELECT status FROM reviews WHERE id = 1')->fetchColumn());
    }

    public function testStoreReplyForExistingReviewIsSavedAndIdempotent(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (7, 'pending')");
        Database::setPdo($pdo, false);

        $this->assertTrue(ReviewManager::saveStoreReply(7, 'Thank you for your feedback.', 'Admin'));
        $this->assertTrue(ReviewManager::saveStoreReply(7, 'Thank you for your feedback.', 'Admin'));
        $this->assertSame('Thank you for your feedback.', $pdo->query('SELECT store_reply FROM reviews WHERE id = 7')->fetchColumn());
    }

    public function testReplyRollsBackWhenAuditWriteFails(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (9, 'pending');
            CREATE TRIGGER reject_review_audit BEFORE INSERT ON review_audit_logs BEGIN SELECT RAISE(ABORT, 'audit rejected'); END;");
        Database::setPdo($pdo, false);

        $this->assertFalse(ReviewManager::saveStoreReply(9, 'A saved reply', 'Admin'));
        $this->assertNull($pdo->query('SELECT store_reply FROM reviews WHERE id = 9')->fetchColumn());
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM review_audit_logs')->fetchColumn());
    }

    public function testDeleteRejectsMissingRowsAndDoesNotFallBackAfterDatabaseFailure(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (1, 'pending');
            CREATE TRIGGER reject_review_delete BEFORE DELETE ON reviews BEGIN SELECT RAISE(ABORT, 'delete rejected'); END;");
        Database::setPdo($pdo, false);

        $this->assertFalse(ReviewManager::deleteReview(99999, 'Admin', 'Missing row'));
        $this->assertFalse(ReviewManager::deleteReview(1, 'Admin', 'Database failure'));
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM reviews WHERE id = 1')->fetchColumn());
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM review_audit_logs')->fetchColumn());
    }

    public function testDeleteRollsBackWhenAuditWriteFails(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (9, 'pending');
            CREATE TRIGGER reject_review_audit BEFORE INSERT ON review_audit_logs BEGIN SELECT RAISE(ABORT, 'audit rejected'); END;");
        Database::setPdo($pdo, false);

        $this->assertFalse(ReviewManager::deleteReview(9, 'Admin', 'Test audit failure'));
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM reviews WHERE id = 9')->fetchColumn());
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM review_audit_logs')->fetchColumn());
    }

    public function testDeleteRemovesExistingReviewAndRejectsRepeat(): void
    {
        $pdo = $this->createReviewDatabase();
        $pdo->exec("INSERT INTO reviews (id, status) VALUES (7, 'pending')");
        Database::setPdo($pdo, false);

        $this->assertTrue(ReviewManager::deleteReview(7, 'Admin', 'Requested by customer'));
        $this->assertFalse(ReviewManager::deleteReview(7, 'Admin', 'Repeat request'));
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM reviews WHERE id = 7')->fetchColumn());
    }

    private function createReviewDatabase(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('CREATE TABLE reviews (
            id INTEGER PRIMARY KEY,
            status TEXT,
            store_reply TEXT,
            store_replied_at TEXT,
            store_replied_by TEXT,
            moderated_by TEXT,
            moderated_at TEXT,
            moderation_notes TEXT,
            flag_reason TEXT,
            updated_at TEXT
        )');
        $pdo->exec('CREATE TABLE review_audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            review_id INTEGER NOT NULL,
            action TEXT NOT NULL,
            performed_by TEXT NOT NULL,
            ip_address TEXT,
            user_agent TEXT,
            details TEXT,
            created_at TEXT
        )');
        return $pdo;
    }
}
