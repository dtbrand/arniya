<?php

namespace DTBrand\Tests\Unit;

use DTBrand\Database;
use DTBrand\ProductCatalog;
use DTBrand\WishlistManager;
use PDO;
use PHPUnit\Framework\TestCase;

final class WishlistManagerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Database::reset();
        ProductCatalog::invalidateCache();
    }

    protected function tearDown(): void
    {
        Database::reset();
        ProductCatalog::invalidateCache();
        parent::tearDown();
    }

    public function testRegisteredWishlistAddFailsWhenInsertFails(): void
    {
        $pdo = $this->createWishlistDatabase();
        $pdo->exec("CREATE TRIGGER reject_wishlist_insert BEFORE INSERT ON wishlist_items BEGIN SELECT RAISE(ABORT, 'insert rejected'); END;");
        Database::setPdo($pdo, false);

        $result = WishlistManager::addItem(5, 1);
        $this->assertFalse($result['success']);
        $this->assertSame('storage_error', $result['error']);
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM wishlist_items')->fetchColumn());
    }

    public function testRegisteredWishlistAddIsIdempotent(): void
    {
        $pdo = $this->createWishlistDatabase();
        Database::setPdo($pdo, false);

        $first = WishlistManager::addItem(5, 1, 10);
        $retry = WishlistManager::addItem(5, 1, 10);
        $otherVariant = WishlistManager::addItem(5, 1, 11);

        $this->assertTrue($first['success']);
        $this->assertTrue($retry['success']);
        $this->assertTrue($retry['already_present']);
        $this->assertTrue($otherVariant['success']);
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM wishlist_items WHERE customer_id = 5 AND product_id = 1')->fetchColumn());
    }

    public function testRegisteredWishlistRemoveFailsWithoutClearingSessionState(): void
    {
        $pdo = $this->createWishlistDatabase();
        $pdo->exec("INSERT INTO wishlist_items (customer_id, product_id, variant_id) VALUES (5, 1, NULL);
            CREATE TRIGGER reject_wishlist_delete BEFORE DELETE ON wishlist_items BEGIN SELECT RAISE(ABORT, 'delete rejected'); END;");
        Database::setPdo($pdo, false);

        $result = WishlistManager::removeItem(5, 1);
        $this->assertFalse($result['success']);
        $this->assertSame('storage_error', $result['error']);
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM wishlist_items WHERE customer_id = 5 AND product_id = 1')->fetchColumn());
    }

    public function testToggleDoesNotTurnAReadFailureIntoAnAdd(): void
    {
        $pdo = $this->createWishlistDatabase();
        $pdo->exec('DROP TABLE wishlist_items');
        Database::setPdo($pdo, false);

        $result = WishlistManager::toggleItem(5, 1);
        $this->assertFalse($result['success']);
        $this->assertSame('storage_error', $result['error']);
        $this->assertFalse($pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = 'wishlist_items'")->fetchColumn() > 0);
    }

    public function testClearWishlistFailsWhenPersistentTableIsUnavailable(): void
    {
        $pdo = $this->createWishlistDatabase();
        $pdo->exec('DROP TABLE wishlist_items');
        Database::setPdo($pdo, false);

        $this->assertFalse(WishlistManager::clearWishlist(5));
    }

    public function testRegisteredWishlistReadReportsDatabaseQueryFailure(): void
    {
        $pdo = $this->createWishlistDatabase();
        $pdo->exec('DROP TABLE wishlist_items');
        Database::setPdo($pdo, false);

        $items = WishlistManager::getWishlist(5, 'customer', [1]);

        $this->assertSame([], $items);
        $this->assertSame('query_error', WishlistManager::getLastReadStatus());
    }

    public function testRegisteredWishlistReadReportsUnavailableStorage(): void
    {
        Database::setPdo(null, true);

        $items = WishlistManager::getWishlist(5, 'customer', [1]);

        $this->assertSame([], $items);
        $this->assertSame('storage_unavailable', WishlistManager::getLastReadStatus());
    }

    public function testGuestWishlistReadReportsSessionSource(): void
    {
        $pdo = $this->createWishlistDatabase(false);
        Database::setPdo($pdo, false);

        $items = WishlistManager::getWishlist(0, 'guest', [1]);

        $this->assertCount(1, $items);
        $this->assertSame('session', WishlistManager::getLastReadStatus());
    }

    public function testRegisteredWishlistReadDoesNotMergeUnpersistedSessionItems(): void
    {
        $pdo = $this->createWishlistDatabase();
        Database::setPdo($pdo, false);

        $items = WishlistManager::getWishlist(5, 'customer', [1]);

        $this->assertSame([], $items);
        $this->assertSame('database', WishlistManager::getLastReadStatus());
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM wishlist_items')->fetchColumn());
    }

    public function testSessionWishlistImportPersistsItemsAndIsRetrySafe(): void
    {
        $pdo = $this->createWishlistDatabase();
        Database::setPdo($pdo, false);

        $first = WishlistManager::importSessionItems(5, [1]);
        $retry = WishlistManager::importSessionItems(5, [1]);

        $this->assertTrue($first['success']);
        $this->assertTrue($retry['success']);
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM wishlist_items WHERE customer_id = 5 AND product_id = 1')->fetchColumn());
    }

    public function testSessionWishlistImportFailsWhenPersistentTableIsUnavailable(): void
    {
        $pdo = $this->createWishlistDatabase(false);
        Database::setPdo($pdo, false);

        $result = WishlistManager::importSessionItems(5, [1]);

        $this->assertFalse($result['success']);
        $this->assertSame('storage_error', $result['error']);
    }

    public function testSessionWishlistImportDoesNotMistakeProductLookupFailureForADeletedProduct(): void
    {
        $pdo = $this->createWishlistDatabase(false);
        $pdo->exec('DROP TABLE products');
        Database::setPdo($pdo, false);

        $result = WishlistManager::importSessionItems(5, [1]);

        $this->assertFalse($result['success']);
        $this->assertSame('storage_error', $result['error']);
    }

    public function testGuestWishlistOperationsRemainSessionBased(): void
    {
        $pdo = $this->createWishlistDatabase(false);
        Database::setPdo($pdo, false);

        $this->assertTrue(WishlistManager::addItem(0, 1)['success']);
        $this->assertTrue(WishlistManager::removeItem(0, 1)['success']);
        $this->assertTrue(WishlistManager::toggleItem(0, 1, null, [1])['success']);
        $this->assertSame('removed', WishlistManager::toggleItem(0, 1, null, [1])['status']);
        $this->assertTrue(WishlistManager::clearWishlist(0));
    }

    public function testRegisteredToggleTargetsTheSelectedVariant(): void
    {
        $pdo = $this->createWishlistDatabase();
        $pdo->exec('INSERT INTO wishlist_items (customer_id, product_id, variant_id) VALUES (5, 1, 10), (5, 1, 11)');
        Database::setPdo($pdo, false);

        $result = WishlistManager::toggleItem(5, 1, 11);
        $this->assertTrue($result['success']);
        $this->assertSame('removed', $result['status']);
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM wishlist_items WHERE customer_id = 5 AND product_id = 1 AND variant_id = 10')->fetchColumn());
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM wishlist_items WHERE customer_id = 5 AND product_id = 1 AND variant_id = 11')->fetchColumn());
    }

    private function createWishlistDatabase(bool $withWishlist = true): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("CREATE TABLE products (
                id INTEGER PRIMARY KEY, sku TEXT, title TEXT, slug TEXT, category_id INTEGER DEFAULT 0,
                category_name TEXT DEFAULT '', mrp REAL DEFAULT 0, retail_price REAL DEFAULT 0,
                wholesale_price REAL DEFAULT 0, reseller_price REAL DEFAULT 0, stock_qty INTEGER DEFAULT 0,
                primary_image TEXT DEFAULT '', status TEXT DEFAULT 'in_stock', selling_type TEXT DEFAULT 'single_piece'
            );
            CREATE TABLE product_media (id INTEGER PRIMARY KEY, product_id INTEGER, image_url TEXT, is_primary INTEGER DEFAULT 0, sort_order INTEGER DEFAULT 0);
            CREATE TABLE product_variants (id INTEGER PRIMARY KEY, product_id INTEGER, sku TEXT, color_name TEXT, size_name TEXT, stock_qty INTEGER DEFAULT 0, status TEXT DEFAULT 'active');
            CREATE TABLE reviews (id INTEGER PRIMARY KEY, product_id INTEGER, status TEXT, rating INTEGER);
            INSERT INTO products (id, sku, title, slug, mrp, retail_price, stock_qty, status) VALUES (1, 'TEST-1', 'Test Product', 'test-product', 1000, 800, 4, 'in_stock');");
        if ($withWishlist) {
            $pdo->exec('CREATE TABLE wishlist_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                customer_id INTEGER NOT NULL,
                product_id INTEGER NOT NULL,
                variant_id INTEGER NULL,
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )');
        }
        return $pdo;
    }
}
