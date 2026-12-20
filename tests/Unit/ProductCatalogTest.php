<?php

namespace DTBrand\Tests\Unit;

use PHPUnit\Framework\TestCase;
use DTBrand\ProductCatalog;
use DTBrand\Database;
use PDO;

/**
 * ProductCatalogTest — Enterprise Unit Test Suite for DT Brand's Ethnic Saree Merchandising Engine.
 * 
 * Verifies:
 * 1. Offline empty-grid resilience (honest empty catalogue rather than fake merchandise when DB is down).
 * 2. Helper algorithms: slugify, embedUrl (YouTube/Instagram/Vimeo), colorHex & swatches.
 * 3. In-memory SQLite fixture with authentic ethnic saree rows, gallery media, variants, and reviews.
 * 4. Merchandising computations: discount %, effective customer/wholesale/reseller prices, boutique margins.
 * 5. Full set vs single piece selling types, active variant piece counting, and wholesale MOQ lot tiers.
 * 6. Category & subcategory real-count aggregation (products table as source of truth).
 * 7. Verified reviews and star histogram breakdown (5..1).
 * 8. Search, category, fabric, and price filtering.
 * 9. Product creation validation, unique SKU/slug generation, and partial field updates without gallery loss.
 */
class ProductCatalogTest extends TestCase
{
    private ?PDO $sqlitePdo = null;

    protected function setUp(): void
    {
        parent::setUp();
        ProductCatalog::invalidateCache();
        Database::setPdo(null, true);
    }

    protected function tearDown(): void
    {
        ProductCatalog::invalidateCache();
        Database::reset();
        $this->sqlitePdo = null;
        parent::tearDown();
    }

    public function testStorefrontBootstrapsTheCatalogOnlyOnce(): void
    {
        $shopPage = (string)file_get_contents(dirname(__DIR__, 2) . '/shop.php');

        self::assertSame(1, substr_count($shopPage, 'window.allProducts = <?php echo json_encode('));
        self::assertStringContainsString('window.shopProductsData = window.allProducts;', $shopPage);
        self::assertStringNotContainsString('window.shopProductsData = <?= json_encode(array_values($products)', $shopPage);
    }

    /**
     * Build an in-memory SQLite database matching DT Brand's catalog schema.
     */
    private function createSqliteCatalog(): PDO
    {
        $pdo = dt_test_sqlite_pdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        // Register MySQL NOW() compatibility function
        dt_test_sqlite_create_function($pdo, 'NOW', static fn() => date('Y-m-d H:i:s'));
        dt_test_sqlite_create_function($pdo, 'now', static fn() => date('Y-m-d H:i:s'));

        $pdo->exec("
            CREATE TABLE products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sku TEXT NOT NULL,
                title TEXT NOT NULL,
                slug TEXT NOT NULL,
                category_id INTEGER DEFAULT 0,
                category_name TEXT DEFAULT '',
                fabric TEXT DEFAULT '',
                weave TEXT DEFAULT '',
                zari_type TEXT DEFAULT '',
                pallu_style TEXT DEFAULT '',
                blouse_piece TEXT DEFAULT '',
                occasion TEXT DEFAULT '',
                mrp REAL DEFAULT 0,
                retail_price REAL DEFAULT 0,
                customer_price REAL DEFAULT NULL,
                customer_sale_price REAL DEFAULT NULL,
                sale_price REAL DEFAULT 0,
                wholesale_price REAL DEFAULT 0,
                reseller_price REAL DEFAULT 0,
                moq_single INTEGER DEFAULT 1,
                moq_half_set INTEGER DEFAULT 0,
                moq_full_set INTEGER DEFAULT 0,
                moq_master_bale INTEGER DEFAULT 0,
                stock_qty INTEGER DEFAULT 0,
                rating REAL DEFAULT 0,
                reviews_count INTEGER DEFAULT 0,
                primary_image TEXT DEFAULT '',
                badge TEXT DEFAULT '',
                is_featured INTEGER DEFAULT 0,
                is_bestseller INTEGER DEFAULT 0,
                status TEXT DEFAULT 'in_stock',
                selling_type TEXT DEFAULT 'single_piece',
                description TEXT DEFAULT '',
                created_at TEXT
            );

            CREATE TABLE product_media (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                image_url TEXT NOT NULL,
                is_primary INTEGER DEFAULT 0,
                sort_order INTEGER DEFAULT 0
            );

            CREATE TABLE product_variants (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                color_id INTEGER DEFAULT NULL,
                color_name TEXT DEFAULT NULL,
                size_id INTEGER DEFAULT NULL,
                size_name TEXT DEFAULT NULL,
                sku TEXT DEFAULT '',
                stock_qty INTEGER DEFAULT 0,
                price REAL DEFAULT NULL,
                retail_price REAL DEFAULT NULL,
                retailer_price REAL DEFAULT NULL,
                wholesale_price REAL DEFAULT NULL,
                reseller_price REAL DEFAULT NULL,
                retail_sale_price REAL DEFAULT NULL,
                retailer_sale_price REAL DEFAULT NULL,
                wholesale_sale_price REAL DEFAULT NULL,
                reseller_sale_price REAL DEFAULT NULL,
                customer_price REAL DEFAULT NULL,
                customer_sale_price REAL DEFAULT NULL,
                full_set_retailer_price REAL DEFAULT NULL,
                full_set_wholesale_price REAL DEFAULT NULL,
                full_set_retailer_sale_price REAL DEFAULT NULL,
                full_set_wholesale_sale_price REAL DEFAULT NULL,
                selling_type TEXT DEFAULT 'single_piece',
                image TEXT DEFAULT NULL
            );

            CREATE TABLE reviews (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                product_id INTEGER NOT NULL,
                customer_name TEXT NOT NULL,
                rating INTEGER NOT NULL,
                review_title TEXT DEFAULT '',
                review_text TEXT DEFAULT '',
                verified_buyer INTEGER DEFAULT 0,
                status TEXT DEFAULT 'pending',
                created_at TEXT
            );

            CREATE TABLE categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL,
                description TEXT DEFAULT '',
                image TEXT DEFAULT '',
                banner_image TEXT DEFAULT '',
                display_order INTEGER DEFAULT 0,
                status TEXT DEFAULT 'active'
            );

            CREATE TABLE subcategories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                category_id INTEGER NOT NULL,
                name TEXT NOT NULL,
                slug TEXT NOT NULL,
                description TEXT DEFAULT '',
                status TEXT DEFAULT 'active'
            );

            CREATE TABLE product_colors (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                hex_code TEXT NOT NULL,
                status TEXT DEFAULT 'active'
            );

            CREATE TABLE product_sizes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                status TEXT DEFAULT 'active'
            );
        ");

        return $pdo;
    }

    /**
     * Seed realistic ethnic saree merchandise data into the in-memory database.
     */
    private function seedCatalog(PDO $pdo): void
    {
        // 1. Categories
        $pdo->exec("
            INSERT INTO categories (id, name, slug, display_order, status) VALUES
            (1, 'Pure Silk Sarees', 'pure-silk-sarees', 1, 'active'),
            (2, 'Banarasi Brocade', 'banarasi-brocade', 2, 'active'),
            (3, 'Chanderi Cotton', 'chanderi-cotton', 3, 'active'),
            (4, 'Archived Heritage', 'archived-heritage', 4, 'inactive');
        ");

        // 2. Subcategories
        $pdo->exec("
            INSERT INTO subcategories (id, category_id, name, slug, status) VALUES
            (1, 1, 'Kanjivaram Silk', 'kanjivaram-silk', 'active'),
            (2, 1, 'Mysore Silk', 'mysore-silk', 'active'),
            (3, 2, 'Katan Silk Banarasi', 'katan-silk-banarasi', 'active');
        ");

        // 3. Colors Palette
        $pdo->exec("
            INSERT INTO product_colors (name, hex_code, status) VALUES
            ('Royal Crimson', '#991B1B', 'active'),
            ('Peacock Blue', '#0369A1', 'active'),
            ('Mustard Gold', '#CA8A04', 'active');
        ");

        // 4. Products
        // Product 1: Kanjivaram Bridal Silk (in_stock, single_piece)
        $pdo->exec("
            INSERT INTO products (
                id, sku, title, slug, category_id, category_name, fabric, weave, zari_type,
                pallu_style, blouse_piece, occasion, mrp, retail_price, customer_price, sale_price,
                wholesale_price, reseller_price, moq_single, moq_half_set, moq_full_set, moq_master_bale,
                stock_qty, primary_image, badge, is_featured, is_bestseller, status, selling_type,
                description, created_at
            ) VALUES (
                1, 'DT-KANJI-01', 'Kanjivaram Pure Zari Bridal Saree', 'kanjivaram-pure-zari-bridal-saree',
                1, 'Pure Silk Sarees', 'Kanchipuram Silk', 'Handloom Jacquard', 'Pure Gold Zari',
                'Grand Rich Pallu', 'Unstitched 0.8m', 'Bridal & Wedding', 9999.00, 6999.00, 7499.00, 500.00,
                4800.00, 5400.00, 1, 6, 12, 60,
                35, '/assets/images/kanji-primary.jpg', 'Bestseller', 1, 1, 'in_stock', 'single_piece',
                'Authentic hand-woven pure silk saree with pure zari borders.', '2026-01-01 10:00:00'
            );
        ");

        // Product 2: Banarasi Katan Silk (low_stock, full_set)
        $pdo->exec("
            INSERT INTO products (
                id, sku, title, slug, category_id, category_name, fabric, weave, zari_type,
                pallu_style, blouse_piece, occasion, mrp, retail_price, customer_price, sale_price,
                wholesale_price, reseller_price, moq_single, moq_half_set, moq_full_set, moq_master_bale,
                stock_qty, primary_image, badge, is_featured, is_bestseller, status, selling_type,
                description, created_at
            ) VALUES (
                2, 'DT-BANAR-02', 'Banarasi Katan Floral Jaal Saree', 'banarasi-katan-floral-jaal-saree',
                2, 'Banarasi Brocade', 'Pure Katan Silk', 'Kadwa Handloom', 'Antique Silver Zari',
                'Traditional Floral Pallu', 'Running Blouse 0.8m', 'Festive & Reception', 12500.00, 8999.00, NULL, 0.00,
                6500.00, 7200.00, 1, 4, 8, 48,
                4, '/assets/images/banar-primary.jpg', 'Exclusive', 1, 0, 'low_stock', 'full_set',
                'Regal Banarasi silk masterpiece woven with intricate kadwa floral jaal.', '2026-01-02 11:00:00'
            );
        ");

        // Product 3: Chanderi Cotton Silk (draft — must NOT leak to public storefront)
        $pdo->exec("
            INSERT INTO products (
                id, sku, title, slug, category_id, category_name, fabric, weave, mrp,
                retail_price, stock_qty, status, selling_type, created_at
            ) VALUES (
                3, 'DT-CHAND-03', 'Chanderi Handloom Cotton Silk', 'chanderi-handloom-cotton-silk',
                3, 'Chanderi Cotton', 'Cotton Silk', 'Chanderi Handloom', 3500.00,
                2499.00, 20, 'draft', 'single_piece', '2026-01-03 12:00:00'
            );
        ");

        // 5. Media Gallery for Product 1 (Photos and YouTube embed)
        $pdo->exec("
            INSERT INTO product_media (product_id, image_url, is_primary, sort_order) VALUES
            (1, '/assets/images/kanji-primary.jpg', 1, 0),
            (1, '/assets/images/kanji-pallu.jpg', 0, 1),
            (1, 'https://www.youtube.com/watch?v=saree12345', 0, 2);
        ");

        // 6. Variants for Product 1 (2 colors) and Product 2 (4 set pieces)
        $pdo->exec("
            INSERT INTO product_variants (product_id, color_name, size_name, sku, stock_qty, price) VALUES
            (1, 'Royal Crimson', 'Free Size', 'DT-KANJI-01-CRIMSON', 20, 6999.00),
            (1, 'Peacock Blue', 'Free Size', 'DT-KANJI-01-BLUE', 15, 6999.00),
            (2, 'Mustard Gold', 'Free Size', 'DT-BANAR-02-GOLD', 1, 8999.00),
            (2, 'Ruby Crimson', 'Free Size', 'DT-BANAR-02-RUBY', 1, 8999.00),
            (2, 'Emerald Green', 'Free Size', 'DT-BANAR-02-GREEN', 1, 8999.00),
            (2, 'Royal Violet', 'Free Size', 'DT-BANAR-02-VIOLET', 1, 8999.00);
        ");

        // 7. Reviews for Product 1 (One 5-star, One 4-star, One pending which must not show)
        $pdo->exec("
            INSERT INTO reviews (product_id, customer_name, rating, review_title, review_text, verified_buyer, status, created_at) VALUES
            (1, 'Ananya Sharma', 5, 'Exquisite Kanjivaram!', 'The zari quality and heavy pallu are majestic.', 1, 'approved', '2026-02-01 10:00:00'),
            (1, 'Meera Patel', 4, 'Very elegant', 'Rich silk fabric, exactly as photographed.', 1, 'approved', '2026-02-02 11:00:00'),
            (1, 'Spam Reviewer', 1, 'Fake comment', 'Pending review text', 0, 'pending', '2026-02-03 12:00:00');
        ");
    }

    /** Capture the form's inventory baseline for stock-sensitive update tests. */
    private function withStockSnapshot(PDO $pdo, int $productId, array $data, bool $includeVariants = true): array
    {
        $productStmt = $pdo->prepare('SELECT stock_qty FROM products WHERE id = ?');
        $productStmt->execute([$productId]);
        $snapshot = [
            'product_stock_qty' => (int)$productStmt->fetchColumn(),
            'variants' => null
        ];
        if ($includeVariants) {
            $variantStmt = $pdo->prepare('SELECT id, stock_qty FROM product_variants WHERE product_id = ? ORDER BY id ASC');
            $variantStmt->execute([$productId]);
            $snapshot['variants'] = array_map(static fn(array $row): array => [
                'id' => (int)$row['id'],
                'stock_qty' => (int)($row['stock_qty'] ?? 0)
            ], $variantStmt->fetchAll(PDO::FETCH_ASSOC) ?: []);
        }
        $data['stock_snapshot'] = $snapshot;
        return $data;
    }

    private function createInventoryLedger(PDO $pdo): void
    {
        $pdo->exec('CREATE TABLE inventory_ledger (
            id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, variant_id INTEGER,
            sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER,
            reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT
        )');
    }

    // ─── Offline Empty-Grid Resilience Tests ─────────────────────────────────

    public function testGetAllReturnsEmptyWhenDatabaseUnreachable(): void
    {
        Database::setPdo(null, true);
        $products = ProductCatalog::getAll();
        $this->assertIsArray($products);
        $this->assertSame([], $products);
    }

    public function testUnfilteredPageUsesPublicRoleVisibilityAndBoundedHydration(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $guestPage = ProductCatalog::getUnfilteredPageForRole('guest', 1, 0);
        $this->assertSame(1, $guestPage['total_count']);
        $this->assertCount(1, $guestPage['products']);
        $this->assertSame('DT-KANJI-01', $guestPage['products'][0]['sku']);
        $this->assertNull($guestPage['products'][0]['wholesale_price']);

        $wholesalePage = ProductCatalog::getUnfilteredPageForRole('wholesale', 1, 1);
        $this->assertSame(2, $wholesalePage['total_count']);
        $this->assertCount(1, $wholesalePage['products']);
        $this->assertSame('DT-BANAR-02', $wholesalePage['products'][0]['sku']);
        $this->assertSame(4, count($wholesalePage['products'][0]['variants']));

        $outOfRangePage = ProductCatalog::getUnfilteredPageForRole('wholesale', 1, 100);
        $this->assertSame(2, $outOfRangePage['total_count']);
        $this->assertSame([], $outOfRangePage['products']);
    }

    public function testGetByIdReturnsNullWhenMissingOrOffline(): void
    {
        Database::setPdo(null, true);
        $this->assertNull(ProductCatalog::getById(1));
        $this->assertNull(ProductCatalog::getById(-5));
        $this->assertNull(ProductCatalog::getById(0));
    }

    public function testGetBySlugAndSkuReturnNullWhenOffline(): void
    {
        Database::setPdo(null, true);
        $this->assertNull(ProductCatalog::getBySlug('kanjivaram-pure-zari-bridal-saree'));
        $this->assertNull(ProductCatalog::getBySku('DT-KANJI-01'));
        $this->assertNull(ProductCatalog::getBySlug(''));
        $this->assertNull(ProductCatalog::getBySku(''));
    }

    public function testGetCategoriesReturnsEmptyWhenOffline(): void
    {
        Database::setPdo(null, true);
        $this->assertSame([], ProductCatalog::getCategories());
        $this->assertSame([], ProductCatalog::getCategoriesWithDetails());
        $this->assertSame([], ProductCatalog::getSubcategories());
    }

    public function testPublicStatusesDoNotLeakDraftsWhenOffline(): void
    {
        Database::setPdo(null, true);
        $this->assertSame([], ProductCatalog::getAll(false));
        $this->assertSame([], ProductCatalog::getAll(true));
    }

    // ─── Pure Utility & Transformation Tests ─────────────────────────────────

    public function testSlugifyGeneratesCleanAsciiSlugs(): void
    {
        $this->assertEquals('kanjivaram-pure-silk-saree', ProductCatalog::slugify('Kanjivaram Pure Silk Saree'));
        $this->assertEquals('banarasi-zari-brocade', ProductCatalog::slugify('Banarasi Zari & Brocade!'));
        $this->assertEquals('chanderi-cotton-silk-festive-2026', ProductCatalog::slugify('Chanderi Cotton Silk (Festive 2026)'));
        $this->assertEquals('', ProductCatalog::slugify(''));
        $this->assertEquals('', ProductCatalog::slugify('   ---   '));
    }

    public function testEmbedUrlConvertsSupportedSocialVideoLinks(): void
    {
        // Standard YouTube Watch Link
        $ytWatch = ProductCatalog::embedUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        $this->assertEquals('https://www.youtube.com/embed/dQw4w9WgXcQ', $ytWatch);

        // YouTube Shortened URL (youtu.be)
        $ytShort = ProductCatalog::embedUrl('https://youtu.be/dQw4w9WgXcQ');
        $this->assertEquals('https://www.youtube.com/embed/dQw4w9WgXcQ', $ytShort);

        // YouTube Shorts URL
        $ytShorts = ProductCatalog::embedUrl('https://youtube.com/shorts/abcdef12345');
        $this->assertEquals('https://www.youtube.com/embed/abcdef12345', $ytShorts);

        // Instagram Reels URL
        $igReel = ProductCatalog::embedUrl('https://www.instagram.com/reel/C123456789/');
        $this->assertEquals('https://www.instagram.com/reel/C123456789/embed', $igReel);

        // Instagram Post URL
        $igPost = ProductCatalog::embedUrl('https://www.instagram.com/p/C987654321/');
        $this->assertEquals('https://www.instagram.com/p/C987654321/embed', $igPost);

        // Vimeo URL
        $vimeo = ProductCatalog::embedUrl('https://vimeo.com/12345678');
        $this->assertEquals('https://player.vimeo.com/video/12345678', $vimeo);

        // Unsupported / Invalid / Direct file URLs
        $this->assertEquals('', ProductCatalog::embedUrl('https://example.com/video.mp4'));
        $this->assertEquals('', ProductCatalog::embedUrl(''));
        $this->assertEquals('', ProductCatalog::embedUrl('invalid-url-string'));
    }

    public function testColorHexFallsBackToMasterBrandGoldWhenUnknown(): void
    {
        Database::setPdo(null, true);
        // Default brand gold fallback is #8A681F
        $this->assertEquals('#8A681F', ProductCatalog::colorHex('unknown_custom_shade'));
    }

    public function testCreateValidationsRequireTitleAndSellingPrice(): void
    {
        Database::setPdo(null, true);

        $noTitle = ProductCatalog::create(['title' => '', 'retail_price' => 5000]);
        $this->assertFalse($noTitle['success']);
        $this->assertStringContainsString('title is required', strtolower($noTitle['message']));

        $noPrice = ProductCatalog::create(['title' => 'Kanjivaram Silk', 'retail_price' => 0]);
        $this->assertFalse($noPrice['success']);
        $this->assertStringContainsString('selling price is required', strtolower($noPrice['message']));

        // Offline database guard
        $offlineCreate = ProductCatalog::create(['title' => 'Kanjivaram Silk', 'retail_price' => 5000]);
        $this->assertFalse($offlineCreate['success']);
        $this->assertStringContainsString('database is not reachable', strtolower($offlineCreate['message']));
    }

    // ─── Comprehensive In-Memory SQLite Fixture Tests ───────────────────────

    public function testGetAllFiltersDraftsAndComputesMerchandisingPricing(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        // 1. Public storefront (includeDrafts: false) -> must return only products 1 and 2, omitting draft 3
        $publicCatalog = ProductCatalog::getAll(false);
        $this->assertCount(2, $publicCatalog, "Public catalog must omit draft products.");

        $p1 = $publicCatalog[0];
        $this->assertEquals(1, $p1['id']);
        $this->assertEquals('DT-KANJI-01', $p1['sku']);
        $this->assertEquals('Kanjivaram Pure Zari Bridal Saree', $p1['title']);
        $this->assertEquals('in_stock', $p1['status']);
        $this->assertTrue($p1['in_stock']);
        $this->assertTrue($p1['is_featured']);
        $this->assertTrue($p1['is_bestseller']);
        $this->assertEquals('Bestseller', $p1['badge']);

        // Pricing computations for Product 1:
        // MRP: 9999, Retail: 6999, Sale Discount: 500
        // Effective Trade Price = max(0, 6999 - 500) = 6499
        // Customer Price: 7499 -> Effective Customer Price = max(0, 7499 - 500) = 6999
        // Effective Wholesale Price = max(0, 4800 - 500) = 4300
        // Effective Reseller Price = max(0, 5400 - 500) = 4900
        // Boutique Margin = Effective Customer (6999) - Effective Trade (6499) = 500
        $this->assertEquals(9999.0, $p1['mrp']);
        $this->assertEquals(6999.0, $p1['retail_price']);
        $this->assertEquals(500.0, $p1['sale_price']);
        $this->assertEquals(6499.0, $p1['effective_price']);
        $this->assertEquals(6999.0, $p1['effective_customer_price']);
        $this->assertEquals(4300.0, $p1['effective_wholesale_price']);
        $this->assertEquals(4900.0, $p1['effective_reseller_price']);
        $this->assertEquals(500.0, $p1['boutique_margin']);

        // MRP Discount %: round(((9999 - 6999) / 9999) * 100) = 30%
        $this->assertEquals(30, $p1['discount']);

        // MOQ Lots structure
        $this->assertEquals(1, $p1['moq_lots']['single']);
        $this->assertEquals(6, $p1['moq_lots']['half_set']);
        $this->assertEquals(12, $p1['moq_lots']['full_set']);
        $this->assertEquals(60, $p1['moq_lots']['master_bale']);

        // Selling Type
        $this->assertEquals('single_piece', $p1['selling_type']);
        $this->assertTrue($p1['is_single_piece']);
        $this->assertFalse($p1['is_full_set']);

        // 2. Admin catalog (includeDrafts: true) -> must return all 3 products including draft
        ProductCatalog::invalidateCache();
        $adminCatalog = ProductCatalog::getAll(true);
        $this->assertCount(3, $adminCatalog, "Admin catalog must include drafts.");
        $this->assertEquals('draft', $adminCatalog[2]['status']);
    }

    public function testGetByIdResolvesGalleryVariantsAndReviewStats(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $product = ProductCatalog::getById(1);
        $this->assertNotNull($product);

        // Media Gallery
        $this->assertTrue($product['has_photo']);
        $this->assertCount(2, $product['images']);
        $this->assertEquals('/assets/images/kanji-primary.jpg', $product['image']);
        $this->assertEquals('/assets/images/kanji-primary.jpg', $product['images'][0]);
        $this->assertEquals('/assets/images/kanji-pallu.jpg', $product['images'][1]);

        // Video embed resolution (YouTube embed URL)
        $this->assertTrue($product['has_video']);
        $this->assertCount(1, $product['embeds']);
        $this->assertEquals('https://www.youtube.com/embed/saree12345', $product['embed']);

        // Variants Matrix
        $this->assertCount(2, $product['variants']);
        $this->assertEquals(['Royal Crimson', 'Peacock Blue'], $product['colors']);
        $this->assertEquals(['Free Size'], $product['sizes']);

        // Approved Reviews & Rating calculation
        // Review 1: 5 stars, Review 2: 4 stars. (Pending review ignored)
        // Count: 2, Average: 4.5
        $this->assertEquals(2, $product['reviews_count']);
        $this->assertEquals(4.5, $product['rating']);
    }

    public function testFullSetSellingTypeAndVariantPieceCount(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        // Product 2: Banarasi Katan (selling_type = full_set)
        $p2 = ProductCatalog::getById(2);
        $this->assertNotNull($p2);

        $this->assertEquals('full_set', $p2['selling_type']);
        $this->assertTrue($p2['is_full_set']);
        $this->assertFalse($p2['is_single_piece']);
        $this->assertEquals(4, $p2['full_set_pieces']);
        $this->assertCount(4, $p2['full_set_variants']);
    }

    public function testGetBySlugAndGetBySkuWithDatabase(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $bySlug = ProductCatalog::getBySlug('kanjivaram-pure-zari-bridal-saree');
        $this->assertNotNull($bySlug);
        $this->assertEquals(1, $bySlug['id']);

        $bySku = ProductCatalog::getBySku('DT-KANJI-01');
        $this->assertNotNull($bySku);
        $this->assertEquals(1, $bySku['id']);

        $missingSlug = ProductCatalog::getBySlug('non-existent-saree-slug');
        $this->assertNull($missingSlug);

        $missingSku = ProductCatalog::getBySku('DT-NOT-FOUND-999');
        $this->assertNull($missingSku);
    }

    public function testGetCategoriesWithDetailsCalculatesRealProductCounts(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $categories = ProductCatalog::getCategoriesWithDetails(true);
        $this->assertIsArray($categories);
        // Only active categories returned (3 active, 1 inactive)
        $this->assertCount(3, $categories);

        // Category 1: Pure Silk Sarees has Product 1 (in_stock) -> count = 1
        $this->assertEquals('Pure Silk Sarees', $categories[0]['name']);
        $this->assertEquals(1, $categories[0]['products_count']);

        // Category 2: Banarasi Brocade has Product 2 (low_stock) -> count = 1
        $this->assertEquals('Banarasi Brocade', $categories[1]['name']);
        $this->assertEquals(1, $categories[1]['products_count']);

        // Category 3: Chanderi Cotton has Product 3 (draft -> excluded from public statuses) -> count = 0
        $this->assertEquals('Chanderi Cotton', $categories[2]['name']);
        $this->assertEquals(0, $categories[2]['products_count']);
    }

    public function testGetSubcategoriesFiltersCorrectly(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        // All active subcategories
        $allSubs = ProductCatalog::getSubcategories();
        $this->assertCount(3, $allSubs);

        // Filtered by Category 1 (Pure Silk)
        $silkSubs = ProductCatalog::getSubcategories(1);
        $this->assertCount(2, $silkSubs);
        $this->assertEquals('Kanjivaram Silk', $silkSubs[0]['name']);
        $this->assertEquals('Mysore Silk', $silkSubs[1]['name']);

        // Filtered by Category 2 (Banarasi)
        $banarSubs = ProductCatalog::getSubcategories(2);
        $this->assertCount(1, $banarSubs);
        $this->assertEquals('Katan Silk Banarasi', $banarSubs[0]['name']);
    }

    public function testGetReviewsAndReviewBreakdown(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        // Product 1 has 2 approved reviews
        $reviews = ProductCatalog::getReviews(1);
        $this->assertCount(2, $reviews);
        $this->assertEquals('Meera Patel', $reviews[0]['name']); // Newest first
        $this->assertEquals(4, $reviews[0]['rating']);
        $this->assertEquals('Ananya Sharma', $reviews[1]['name']);
        $this->assertEquals(5, $reviews[1]['rating']);
        $this->assertTrue($reviews[1]['verified']);

        // Star breakdown: 5-star = 1, 4-star = 1, others = 0
        $breakdown = ProductCatalog::reviewBreakdown(1);
        $this->assertEquals(1, $breakdown[5]);
        $this->assertEquals(1, $breakdown[4]);
        $this->assertEquals(0, $breakdown[3]);
        $this->assertEquals(0, $breakdown[2]);
        $this->assertEquals(0, $breakdown[1]);
    }

    public function testColorSwatchesAndColorHex(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $swatches = ProductCatalog::colorSwatches();
        $this->assertArrayHasKey('royal crimson', $swatches);
        $this->assertEquals('#991B1B', $swatches['royal crimson']);
        $this->assertArrayHasKey('peacock blue', $swatches);
        $this->assertEquals('#0369A1', $swatches['peacock blue']);

        // Exact match
        $this->assertEquals('#991B1B', ProductCatalog::colorHex('Royal Crimson'));
        $this->assertEquals('#0369A1', ProductCatalog::colorHex('peacock blue'));

        // Fallback gold for unknown color
        $this->assertEquals('#8A681F', ProductCatalog::colorHex('Unknown Magenta'));
    }

    public function testFilterByCriteriaAndSearch(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        // Filter by category
        $silkOnly = ProductCatalog::filter(['category' => 'Pure Silk Sarees']);
        $this->assertCount(1, $silkOnly);
        $this->assertEquals('DT-KANJI-01', $silkOnly[0]['sku']);

        // Filter by fabric
        $katanOnly = ProductCatalog::filter(['fabric' => 'Pure Katan Silk']);
        $this->assertCount(1, $katanOnly);
        $this->assertEquals('DT-BANAR-02', $katanOnly[0]['sku']);

        // Filter by price range
        $under7000 = ProductCatalog::filter(['max_price' => 7000]);
        $this->assertCount(1, $under7000);
        $this->assertEquals('DT-KANJI-01', $under7000[0]['sku']);

        // Search term across title
        $searchJaal = ProductCatalog::filter(['search' => 'Jaal']);
        $this->assertCount(1, $searchJaal);
        $this->assertEquals('DT-BANAR-02', $searchJaal[0]['sku']);

        // Search term across SKU
        $searchSku = ProductCatalog::filter(['search' => 'KANJI']);
        $this->assertCount(1, $searchSku);
        $this->assertEquals('DT-KANJI-01', $searchSku[0]['sku']);
    }

    public function testPriceFiltersUseRoleSpecificEffectivePrice(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        // Product 1's guest effective price is above 6,600, while the saved
        // retailer price less the sale discount is below that threshold.
        $guestResults = ProductCatalog::filter(['role' => 'guest', 'max_price' => 6600]);
        $retailerResults = ProductCatalog::filter(['role' => 'retailer', 'max_price' => 6600]);

        $this->assertNotContains('DT-KANJI-01', array_column($guestResults, 'sku'));
        $this->assertContains('DT-KANJI-01', array_column($retailerResults, 'sku'));
    }

    public function testGetRecommendationsExcludesCurrentProduct(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $recs = ProductCatalog::getRecommendations(1, 4);
        $this->assertCount(1, $recs);
        $this->assertEquals(2, $recs[0]['id']);

        $recsNone = ProductCatalog::getRecommendations(2, 4);
        $this->assertCount(1, $recsNone);
        $this->assertEquals(1, $recsNone[0]['id']);
    }

    public function testCreateProductWithVariantsAndMedia(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $payload = [
            'title' => 'Paithani Pure Silk Peacock Saree',
            'category_id' => 1,
            'retail_price' => 8499.00,
            'mrp' => 11999.00,
            'wholesale_price' => 5999.00,
            'reseller_price' => 6999.00,
            'fabric' => 'Paithani Silk',
            'stock_qty' => 15,
            'selling_type' => 'single_piece',
            'primary_image' => '/assets/images/paithani-1.jpg',
            'gallery' => ['/assets/images/paithani-1.jpg', '/assets/images/paithani-2.jpg'],
            'variants' => [
                ['color' => 'Mustard Gold', 'size' => 'Free Size', 'stock_qty' => 10, 'hex' => '#CA8A04'],
                ['color' => 'Royal Crimson', 'size' => 'Free Size', 'stock_qty' => 5, 'hex' => '#991B1B']
            ]
        ];

        $understatedStock = $payload;
        $understatedStock['stock_qty'] = 14;
        $rejected = ProductCatalog::create($understatedStock);
        $this->assertFalse($rejected['success']);
        $this->assertStringContainsString('combined stock assigned to its variants', $rejected['message']);
        $this->assertSame(3, (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(), 'Invalid aggregate stock must be rejected before creating the product row.');

        $res = ProductCatalog::create($payload);
        $this->assertTrue($res['success']);
        $this->assertGreaterThan(0, $res['id']);
        $this->assertNotEmpty($res['sku']);
        $this->assertNotEmpty($res['slug']);
        $this->assertEquals(2, $res['photos']);
        $this->assertEquals(2, $res['variants']);

        // Verify product can be retrieved
        $created = ProductCatalog::getById((int)$res['id']);
        $this->assertNotNull($created);
        $this->assertEquals('Paithani Pure Silk Peacock Saree', $created['title']);
        $this->assertEquals(8499.0, $created['retail_price']);
        $this->assertEquals(15, $created['stock_qty']);
        $this->assertCount(2, $created['images']);
        $this->assertCount(2, $created['variants']);
    }

    public function testDuplicateRejectsLegacyVariantStockMismatchWithoutWritingCopy(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec('UPDATE products SET stock_qty = 34 WHERE id = 1');
        Database::setPdo($pdo, false);

        $result = ProductCatalog::duplicate(1);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('source product total is below its saved variant stock', $result['message']);
        $this->assertSame(3, (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(), 'A mismatched source must not leave a partial duplicate.');

        $pdo->exec('UPDATE products SET stock_qty = 35 WHERE id = 1');
        $validCopy = ProductCatalog::duplicate(1);
        $this->assertTrue($validCopy['success'], $validCopy['message'] ?? 'A reconciled product should duplicate successfully.');
        $copyId = (int)$validCopy['id'];
        $this->assertSame(35, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = ' . $copyId)->fetchColumn());
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM product_variants WHERE product_id = ' . $copyId)->fetchColumn());
        $this->assertSame(3, (int)$pdo->query('SELECT COUNT(*) FROM product_media WHERE product_id = ' . $copyId)->fetchColumn());
        $this->assertSame('draft', $pdo->query('SELECT status FROM products WHERE id = ' . $copyId)->fetchColumn());
    }

    public function testDuplicateRollsBackProductWhenGalleryCopyFails(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec("CREATE TRIGGER reject_product_copy_media
            BEFORE INSERT ON product_media
            WHEN NEW.product_id <> 1
            BEGIN SELECT RAISE(ABORT, 'gallery copy rejected'); END;");
        Database::setPdo($pdo, false);

        $result = ProductCatalog::duplicate(1);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('No copy was saved', $result['message']);
        $this->assertSame(3, (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM product_variants WHERE product_id > 2')->fetchColumn());
    }

    public function testBulkAbsoluteStockEditFailsClosedAndOtherBulkEditsRemainAvailable(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $rejected = ProductCatalog::bulkUpdate([1], ['stock_qty' => 0, 'is_featured' => 0]);
        $this->assertSame(0, $rejected);
        $this->assertSame(35, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(1, (int)$pdo->query('SELECT is_featured FROM products WHERE id = 1')->fetchColumn(), 'The whole unsafe bulk payload must be a no-op.');

        $alreadyApplied = ProductCatalog::bulkUpdate([1], ['is_featured' => 1]);
        $this->assertSame(1, $alreadyApplied, 'A no-op update to an existing product should still be confirmed on databases that report changed rows only.');
        $missingProduct = ProductCatalog::bulkUpdate([999], ['is_featured' => 0]);
        $this->assertSame(0, $missingProduct, 'A missing product must not be counted as an applied bulk update.');

        $allowed = ProductCatalog::bulkUpdate([1], ['is_featured' => 0]);
        $this->assertSame(1, $allowed);
        $this->assertSame(0, (int)$pdo->query('SELECT is_featured FROM products WHERE id = 1')->fetchColumn());
    }

    public function testBulkBrandEditAcceptsOnlyExistingActiveBrandIds(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec('ALTER TABLE products ADD COLUMN brand_id INTEGER DEFAULT NULL');
        $pdo->exec("CREATE TABLE product_brands (id INTEGER PRIMARY KEY, name TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'active')");
        $pdo->exec("INSERT INTO product_brands (id, name, status) VALUES (7, 'Arniya House', 'active'), (8, 'Archived House', 'inactive')");
        Database::setPdo($pdo, false);

        $updated = ProductCatalog::bulkUpdate([1, 2], ['brand_id' => '7']);
        $this->assertSame(2, $updated);
        $this->assertSame(7, (int)$pdo->query('SELECT brand_id FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(7, (int)$pdo->query('SELECT brand_id FROM products WHERE id = 2')->fetchColumn());
        $this->assertSame(0, ProductCatalog::bulkUpdate([1], ['brand_id' => '8']), 'Inactive brands must not be assigned in bulk edits.');
        $this->assertSame(0, ProductCatalog::bulkUpdate([1], ['brand_id' => ['7']]), 'Array-shaped brand IDs must fail without coercion.');
        $this->assertSame(7, (int)$pdo->query('SELECT brand_id FROM products WHERE id = 1')->fetchColumn());
    }

    public function testBulkProductsApiRejectsAbsoluteStockBeforeCallingCatalogWriter(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 2) . '/api/products.php');
        $guard = strpos($source, "'error' => 'bulk_stock_edit_disabled'");
        $writer = strpos($source, 'ProductCatalog::bulkUpdate($ids, $data)');

        $this->assertNotFalse($guard);
        $this->assertNotFalse($writer);
        $this->assertLessThan($writer, $guard, 'The API must return its explicit 400 response before the bulk catalog write.');
        $this->assertStringContainsString('inventory movement history', $source);
        $failureResponse = strpos($source, "'error' => 'products_update_failed'");
        $successResponse = strpos($source, 'Bulk action applied to {$count} products.');
        $this->assertNotFalse($failureResponse, 'A zero-row bulk update must return an explicit error.');
        $this->assertNotFalse($successResponse);
        $this->assertLessThan($successResponse, $failureResponse, 'The API must check the writer result before returning success.');
    }

    public function testCreateRollsBackProductWhenGalleryInsertFails(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec("CREATE TRIGGER reject_product_media_insert
            BEFORE INSERT ON product_media
            WHEN NEW.image_url LIKE '%reject-gallery-write%'
            BEGIN SELECT RAISE(ABORT, 'gallery write rejected'); END;");
        Database::setPdo($pdo, false);

        $result = ProductCatalog::create([
            'title' => 'Gallery rollback test saree',
            'retail_price' => 5000,
            'primary_image' => '/assets/images/gallery-primary.jpg',
            'gallery' => [
                '/assets/images/gallery-primary.jpg',
                '/assets/images/reject-gallery-write.jpg'
            ]
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame(0, (int)$pdo->query("SELECT COUNT(*) FROM products WHERE title = 'Gallery rollback test saree'")->fetchColumn());
        $this->assertSame(3, (int)$pdo->query('SELECT COUNT(*) FROM product_media WHERE product_id = 1')->fetchColumn());
    }

    public function testUpdateRestoresProductAndGalleryWhenReplacementInsertFails(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec("CREATE TRIGGER reject_product_media_insert
            BEFORE INSERT ON product_media
            WHEN NEW.image_url LIKE '%reject-gallery-write%'
            BEGIN SELECT RAISE(ABORT, 'gallery write rejected'); END;");
        Database::setPdo($pdo, false);

        $result = ProductCatalog::update(1, [
            'title' => 'This title must roll back with the gallery',
            'gallery' => [
                '/assets/images/replacement-gallery.jpg',
                '/assets/images/reject-gallery-write.jpg'
            ]
        ]);

        $this->assertFalse($result['success']);
        $this->assertSame('Kanjivaram Pure Zari Bridal Saree', $pdo->query('SELECT title FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame([
            '/assets/images/kanji-primary.jpg',
            '/assets/images/kanji-pallu.jpg',
            'https://www.youtube.com/watch?v=saree12345'
        ], $pdo->query('SELECT image_url FROM product_media WHERE product_id = 1 ORDER BY sort_order')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function testUpdateProductPreservesExistingMediaWhenOmitted(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        // Update only title and stock_qty without providing media or variants key
        $updateRes = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'title' => 'Kanjivaram Pure Zari Bridal Saree (Updated)',
            'stock_qty' => 50
        ]));

        $this->assertTrue($updateRes['success']);

        $updated = ProductCatalog::getById(1);
        $this->assertNotNull($updated);
        $this->assertEquals('Kanjivaram Pure Zari Bridal Saree (Updated)', $updated['title']);
        $this->assertEquals(50, $updated['stock_qty']);

        // Existing media gallery must be preserved!
        $this->assertCount(2, $updated['images']);
        $this->assertEquals('/assets/images/kanji-primary.jpg', $updated['images'][0]);
    }

    public function testAdminProductEditPayloadPreservesUnsubmittedVariantPricesAndSellingType(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec("UPDATE product_variants SET
            price = 7777, retail_price = NULL, retailer_price = NULL,
            wholesale_price = 6500, reseller_price = 7200,
            retail_sale_price = 8500, retailer_sale_price = 8500,
            wholesale_sale_price = 6200, reseller_sale_price = 6900,
            customer_price = 9500, customer_sale_price = 9200,
            full_set_retailer_price = 34000, full_set_wholesale_price = 26000,
            full_set_retailer_sale_price = 33000, full_set_wholesale_sale_price = 25000,
            selling_type = 'full_set'
            WHERE id = 3");
        Database::setPdo($pdo, false);

        // This is the product editor's current collector shape: it sends SKU,
        // stock, image and price=null as its non-editing sentinel, but does not
        // expose the optional per-variant price matrix or selling_type.
        $storedRows = $pdo->query("SELECT id, color_name, size_name, sku, stock_qty
            FROM product_variants WHERE product_id = 2 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $formVariants = array_map(static fn(array $row): array => [
            'id' => (int)$row['id'],
            'color' => (string)$row['color_name'],
            'size' => (string)$row['size_name'],
            'sku' => (string)$row['sku'],
            'price' => null,
            'stock_qty' => (int)$row['stock_qty'],
            'image' => ''
        ], $storedRows);

        $result = ProductCatalog::update(2, $this->withStockSnapshot($pdo, 2, ['variants' => $formVariants]));
        $saved = $pdo->query("SELECT price, retail_price, retailer_price, wholesale_price, reseller_price,
            retail_sale_price, retailer_sale_price, wholesale_sale_price, reseller_sale_price,
            customer_price, customer_sale_price, full_set_retailer_price, full_set_wholesale_price,
            full_set_retailer_sale_price, full_set_wholesale_sale_price, selling_type
            FROM product_variants WHERE id = 3")->fetch(PDO::FETCH_ASSOC);

        $this->assertTrue($result['success'], $result['message'] ?? 'The product form variant payload failed to save.');
        $this->assertSame([
            'price' => 7777.0,
            'retail_price' => null,
            'retailer_price' => null,
            'wholesale_price' => 6500.0,
            'reseller_price' => 7200.0,
            'retail_sale_price' => 8500.0,
            'retailer_sale_price' => 8500.0,
            'wholesale_sale_price' => 6200.0,
            'reseller_sale_price' => 6900.0,
            'customer_price' => 9500.0,
            'customer_sale_price' => 9200.0,
            'full_set_retailer_price' => 34000.0,
            'full_set_wholesale_price' => 26000.0,
            'full_set_retailer_sale_price' => 33000.0,
            'full_set_wholesale_sale_price' => 25000.0,
            'selling_type' => 'full_set'
        ], $saved);
    }

    public function testUpdateCanClearOptionalTextWithoutOverwritingOmittedFields(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $untouched = ProductCatalog::update(1, ['title' => 'Metadata stays intact']);
        $this->assertTrue($untouched['success']);
        $this->assertSame('Kanchipuram Silk', $pdo->query('SELECT fabric FROM products WHERE id = 1')->fetchColumn());

        $cleared = ProductCatalog::update(1, [
            'fabric' => '',
            'weave' => '',
            'zari_type' => '',
            'pallu_style' => '',
            'blouse_piece' => '',
            'occasion' => '',
            'badge' => '',
            'description' => '',
        ]);
        $values = $pdo->query('SELECT fabric, weave, zari_type, pallu_style, blouse_piece, occasion, badge, description FROM products WHERE id = 1')->fetch(PDO::FETCH_NUM);

        $this->assertTrue($cleared['success']);
        $this->assertSame(['', '', '', '', '', '', '', ''], $values);
    }

    public function testDirectProductStockEditCannotUndercutExistingOrSubmittedVariantTotals(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $this->createInventoryLedger($pdo);
        Database::setPdo($pdo, false);

        $belowExisting = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, ['stock_qty' => 34]));
        $this->assertFalse($belowExisting['success']);
        $this->assertSame(35, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());

        $reducedVariants = [
            ['id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 10],
            ['id' => 2, 'color' => 'Peacock Blue', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-BLUE', 'stock_qty' => 10],
        ];
        $belowSubmitted = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, ['stock_qty' => 19, 'variants' => $reducedVariants]));
        $this->assertFalse($belowSubmitted['success']);
        $this->assertSame(35, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame([20, 15], array_map('intval', $pdo->query('SELECT stock_qty FROM product_variants WHERE product_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));

        $valid = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, ['stock_qty' => 20, 'variants' => $reducedVariants]));
        $this->assertTrue($valid['success'], $valid['message'] ?? 'The valid aggregate stock edit failed.');
        $this->assertSame(20, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(20, (int)$pdo->query('SELECT SUM(stock_qty) FROM product_variants WHERE product_id = 1')->fetchColumn());
    }

    public function testStaleProductEditSnapshotRejectsAfterInventoryMovementWithoutChangingProductOrStock(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $stalePagePayload = $this->withStockSnapshot($pdo, 1, [
            'title' => 'Title from the stale edit page',
            'stock_qty' => 35,
            'variants' => [
                ['id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 20],
                ['id' => 2, 'color' => 'Peacock Blue', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-BLUE', 'stock_qty' => 15]
            ]
        ]);

        // Simulate checkout moving one unit after the page loaded at 35 / 20 / 15.
        $pdo->exec('UPDATE products SET stock_qty = 34 WHERE id = 1');
        $pdo->exec('UPDATE product_variants SET stock_qty = 19 WHERE id = 1');

        $result = ProductCatalog::update(1, $stalePagePayload);

        $this->assertFalse($result['success']);
        $this->assertSame('stale_stock_snapshot', $result['error'] ?? null);
        $this->assertSame(ProductCatalog::STALE_PRODUCT_STOCK_SNAPSHOT_MESSAGE, $result['message']);
        $this->assertSame('Kanjivaram Pure Zari Bridal Saree', $pdo->query('SELECT title FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(34, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame([19, 15], array_map('intval', $pdo->query('SELECT stock_qty FROM product_variants WHERE product_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function testCurrentStockSnapshotAllowsIntentionalProductAndVariantStockEdit(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $this->createInventoryLedger($pdo);
        Database::setPdo($pdo, false);

        $result = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'title' => 'Intentional inventory edit',
            'stock_qty' => 20,
            'variants' => [
                ['id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 10],
                ['id' => 2, 'color' => 'Peacock Blue', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-BLUE', 'stock_qty' => 10]
            ]
        ]));

        $this->assertTrue($result['success'], $result['message'] ?? 'A fresh inventory snapshot should permit an intentional stock edit.');
        $this->assertSame(20, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame([10, 10], array_map('intval', $pdo->query('SELECT stock_qty FROM product_variants WHERE product_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function testQuickEditAcceptsJsonProductOnlySnapshotForFreshIntentionalStockChange(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $payload = $this->withStockSnapshot($pdo, 1, [
            'title' => 'Quick edit with fresh baseline',
            'stock_qty' => 40
        ]);
        $payload['stock_snapshot']['variants_active_only'] = true;
        $payload['stock_snapshot'] = json_encode($payload['stock_snapshot']);
        $result = ProductCatalog::update(1, $payload);

        $this->assertTrue($result['success'], $result['message'] ?? 'A fresh quick-edit snapshot should permit a product-level stock edit.');
        $this->assertSame(40, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
    }

    public function testQuickEditRejectsSnapshotWhenVariantStockChangesIndependently(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $payload = $this->withStockSnapshot($pdo, 1, [
            'title' => 'Quick edit must not hide a changed variant',
            'stock_qty' => 40
        ]);
        $payload['stock_snapshot']['variants_active_only'] = true;
        $payload['stock_snapshot'] = json_encode($payload['stock_snapshot']);
        $pdo->exec('UPDATE product_variants SET stock_qty = 19 WHERE id = 1');

        $result = ProductCatalog::update(1, $payload);

        $this->assertFalse($result['success']);
        $this->assertSame('stale_stock_snapshot', $result['error'] ?? null);
        $this->assertSame('Kanjivaram Pure Zari Bridal Saree', $pdo->query('SELECT title FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(35, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(19, (int)$pdo->query('SELECT stock_qty FROM product_variants WHERE id = 1')->fetchColumn());
    }

    public function testVariantEditsKeepStableIdsAuditStockAndArchiveReferencedRows(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec("ALTER TABLE product_variants ADD COLUMN status TEXT NOT NULL DEFAULT 'active';
            CREATE TABLE inventory_ledger (
                id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL, variant_id INTEGER,
                sku TEXT, movement_type TEXT, previous_qty INTEGER, adjustment_qty INTEGER, new_qty INTEGER,
                reason TEXT, reference_id TEXT, operator TEXT, created_at TEXT
            );
            CREATE TABLE order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, variant_id INTEGER);
            INSERT INTO order_items (variant_id) VALUES (2);");
        Database::setPdo($pdo, false);

        $beforeIds = $pdo->query('SELECT id FROM product_variants WHERE product_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $blockedRemoval = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'title' => 'This title must roll back',
            'variants' => [[
                'id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size',
                'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 20
            ]]
        ]));
        $this->assertFalse($blockedRemoval['success']);
        $this->assertSame('Kanjivaram Pure Zari Bridal Saree', $pdo->query('SELECT title FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM product_variants WHERE product_id = 1')->fetchColumn());

        // The edit form omits inactive rows. Their stock and audit history must
        // survive an unrelated save, while the public catalogue keeps hiding them.
        $pdo->exec("UPDATE product_variants SET status = 'inactive' WHERE id = 2");
        $inactiveOmission = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'title' => 'Product saved with inactive inventory preserved',
            'variants' => [[
                'id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size',
                'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 20
            ]]
        ]));
        $this->assertTrue($inactiveOmission['success'], $inactiveOmission['message'] ?? 'Inactive variant omission blocked an unrelated product edit');
        $this->assertSame('inactive', $pdo->query('SELECT status FROM product_variants WHERE id = 2')->fetchColumn());
        $this->assertSame(15, (int)$pdo->query('SELECT stock_qty FROM product_variants WHERE id = 2')->fetchColumn());
        $this->assertSame(35, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(1, count(ProductCatalog::getById(1)['variants']), 'Inactive stocked options remain hidden from sellable catalogue data.');
        $lowerThanInactiveStock = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'stock_qty' => 25,
            'variants' => [[
                'id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size',
                'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 20
            ]]
        ]));
        $this->assertFalse($lowerThanInactiveStock['success'], 'Product stock cannot be reduced below a preserved inactive variant inventory total.');
        $this->assertSame(35, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());

        $updated = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'variants' => [
                ['id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 25],
                ['id' => 2, 'color' => 'Peacock Blue', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-BLUE', 'stock_qty' => 0]
            ]
        ]));
        $this->assertTrue($updated['success'], $updated['message'] ?? 'Variant update failed');
        $afterIds = $pdo->query('SELECT id FROM product_variants WHERE product_id = 1 ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame($beforeIds, $afterIds, 'Existing option IDs remain unchanged after an edit.');
        $this->assertSame(25, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn(), 'The product aggregate follows variant stock changes when its own stock was not edited.');
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM inventory_ledger WHERE variant_id IN (1, 2)')->fetchColumn(), 'Each variant stock edit receives an inventory ledger entry.');

        $removeReferenced = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'variants' => [[
                'id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size',
                'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 25
            ]]
        ]));
        $this->assertTrue($removeReferenced['success'], $removeReferenced['message'] ?? 'Referenced variant archive failed');
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM product_variants WHERE product_id = 1')->fetchColumn(), 'A referenced variant is retained instead of being deleted.');
        $this->assertSame('inactive', $pdo->query('SELECT status FROM product_variants WHERE id = 2')->fetchColumn());
        $this->assertSame(1, count(ProductCatalog::getById(1)['variants']), 'Archived variants are hidden from the sellable catalogue.');

        $unsafeDelete = ProductCatalog::deleteVariantSafely(1);
        $this->assertFalse($unsafeDelete['success'], 'The separate variant delete API also blocks removal while stock remains.');
        $safeArchive = ProductCatalog::deleteVariantSafely(2);
        $this->assertTrue($safeArchive['success']);
        $this->assertTrue($safeArchive['archived'], 'A variant referenced by order and ledger history remains stored as inactive.');
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM product_variants WHERE product_id = 1')->fetchColumn());
    }

    public function testVariantStockEditRollsBackWhenInventoryLedgerIsUnavailable(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $result = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'title' => 'This edit must roll back',
            'variants' => [
                ['id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 21],
                ['id' => 2, 'color' => 'Peacock Blue', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-BLUE', 'stock_qty' => 15],
            ],
        ]));

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('inventory ledger is unavailable or incomplete', strtolower((string)($result['message'] ?? '')));
        $this->assertSame('Kanjivaram Pure Zari Bridal Saree', $pdo->query('SELECT title FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(35, (int)$pdo->query('SELECT stock_qty FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(20, (int)$pdo->query('SELECT stock_qty FROM product_variants WHERE id = 1')->fetchColumn());
    }

    public function testVariantPayloadCannotClaimAnotherProductsVariantId(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $result = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'variants' => [[
                'id' => 5, 'color' => 'Royal Crimson', 'size' => 'Free Size',
                'sku' => 'FORGED', 'stock_qty' => 1
            ]]
        ]));

        $this->assertFalse($result['success']);
        $this->assertSame('DT-KANJI-01-CRIMSON', $pdo->query('SELECT sku FROM product_variants WHERE id = 1')->fetchColumn());
    }

    public function testPendingFullSetReservationLocksActiveVariantMembershipUntilOrderIsCancelled(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec("ALTER TABLE product_variants ADD COLUMN status TEXT NOT NULL DEFAULT 'active';
            CREATE TABLE orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT, payment_status TEXT,
                fulfillment_status TEXT, order_status TEXT, stock_decremented INTEGER DEFAULT 0, notes TEXT
            );
            CREATE TABLE order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, product_id INTEGER,
                variant_id INTEGER, selling_type TEXT
            );
            INSERT INTO orders (order_number, payment_status, fulfillment_status, stock_decremented, notes)
                VALUES ('DT-FULLSET-LOCK', 'pending', 'processing', 1, '[stock_reserved]');
            INSERT INTO order_items (order_id, product_id, variant_id, selling_type)
                VALUES (1, 1, NULL, 'full_set');");
        Database::setPdo($pdo, false);

        $this->assertTrue(ProductCatalog::hasPendingFullSetReservation(1));
        $pdo->exec("UPDATE orders SET stock_decremented = 0, notes = '[stockXreserved]' WHERE id = 1");
        $this->assertFalse(ProductCatalog::hasPendingFullSetReservation(1), 'Reservation markers must match exactly; underscores in SQL LIKE patterns are wildcards.');
        $pdo->exec("UPDATE orders SET stock_decremented = 1, notes = '[stock_reserved]' WHERE id = 1");
        $pdo->exec("UPDATE orders SET payment_status = 'paid' WHERE id = 1");
        $this->assertFalse(ProductCatalog::hasPendingFullSetReservation(1), 'Paid cancellations do not restore reserved stock.');
        $pdo->exec("UPDATE orders SET payment_status = 'pending' WHERE id = 1");
        $pdo->exec("UPDATE orders SET order_status = 'delivered' WHERE id = 1");
        $this->assertTrue(ProductCatalog::hasPendingFullSetReservation(1), 'Cancellation uses fulfillment_status first, so the lock must follow that same authoritative status.');
        $pdo->exec("UPDATE orders SET order_status = 'processing' WHERE id = 1");
        $unchangedSet = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, ['variants' => [
            ['id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 20],
            ['id' => 2, 'color' => 'Peacock Blue', 'size' => 'Free Size', 'sku' => 'DT-KANJI-01-BLUE', 'stock_qty' => 15],
        ]]));
        $this->assertTrue($unchangedSet['success'], $unchangedSet['message'] ?? 'A stock/price edit that preserves set membership should remain available.');

        $removedOption = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, [
            'title' => 'This title must roll back',
            'variants' => [[
                'id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size',
                'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 20
            ]]
        ]));
        $this->assertFalse($removedOption['success']);
        $this->assertSame(ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE, $removedOption['message']);
        $this->assertSame('Kanjivaram Pure Zari Bridal Saree', $pdo->query('SELECT title FROM products WHERE id = 1')->fetchColumn());
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM product_variants WHERE product_id = 1 AND status = \'active\'')->fetchColumn());

        $pdo->exec('UPDATE product_variants SET stock_qty = 0 WHERE product_id = 1');
        $deleteResult = ProductCatalog::deleteVariantSafely(2);
        $this->assertFalse($deleteResult['success']);
        $this->assertSame(ProductCatalog::PENDING_FULL_SET_VARIANT_LOCK_MESSAGE, $deleteResult['message']);

        $pdo->exec("UPDATE orders SET fulfillment_status = 'cancelled', stock_decremented = 0, notes = '[stock_released]' WHERE id = 1");
        $this->assertFalse(ProductCatalog::hasPendingFullSetReservation(1));
        $afterCancellation = ProductCatalog::update(1, $this->withStockSnapshot($pdo, 1, ['variants' => [[
            'id' => 1, 'color' => 'Royal Crimson', 'size' => 'Free Size',
            'sku' => 'DT-KANJI-01-CRIMSON', 'stock_qty' => 0
        ]]]));
        $this->assertTrue($afterCancellation['success'], $afterCancellation['message'] ?? 'Variant membership should unlock after the reservation is cancelled.');
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM product_variants WHERE product_id = 1')->fetchColumn());
    }

    public function testProductDeletionCannotInvalidatePendingStockReservations(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        $pdo->exec("CREATE TABLE orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT, payment_status TEXT,
                fulfillment_status TEXT, order_status TEXT, stock_decremented INTEGER DEFAULT 0, notes TEXT
            );
            CREATE TABLE order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT, order_id INTEGER, product_id INTEGER,
                variant_id INTEGER, selling_type TEXT
            );
            INSERT INTO orders (order_number, payment_status, fulfillment_status, order_status, stock_decremented, notes)
                VALUES ('DT-RESERVED-DELETE', 'pending', 'processing', 'processing', 1, '[stock_reserved]');
            INSERT INTO order_items (order_id, product_id, variant_id, selling_type)
                VALUES (1, 1, 1, 'single_piece');");
        Database::setPdo($pdo, false);

        $this->assertTrue(ProductCatalog::hasPendingInventoryReservation(1));
        $this->assertFalse(ProductCatalog::hasPendingFullSetReservation(1));
        $this->assertFalse(ProductCatalog::delete(1));
        $this->assertSame(1, (int)$pdo->query('SELECT COUNT(*) FROM products WHERE id = 1')->fetchColumn());

        $this->assertSame(0, ProductCatalog::bulkDelete([1, 2]));
        $this->assertSame(2, (int)$pdo->query('SELECT COUNT(*) FROM products WHERE id IN (1, 2)')->fetchColumn(), 'A blocked bulk delete rolls back every selected product.');

        $pdo->exec("UPDATE orders SET fulfillment_status = 'cancelled', order_status = 'cancelled', stock_decremented = 0, notes = '[stock_released]' WHERE id = 1");
        $this->assertFalse(ProductCatalog::hasPendingInventoryReservation(1));
        $this->assertTrue(ProductCatalog::delete(1));
        $this->assertSame(2, ProductCatalog::bulkDelete([2, 3]));
        $this->assertSame(0, (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
    }

    public function testNoOpProductUpdateStillConfirmsTheSavedRowExists(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);
        $productCountBefore = (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();

        $existing = ProductCatalog::update(1, []);
        $missing = ProductCatalog::update(99999, []);
        $missingWithChanges = ProductCatalog::update(99999, ['title' => 'Missing product']);

        $this->assertTrue($existing['success'], 'An unchanged update to a saved product should remain an honest no-op success.');
        $this->assertSame('No changes to update.', $existing['message']);
        $this->assertFalse($missing['success'], 'A missing product must not receive a no-op success response.');
        $this->assertSame('product_not_found', $missing['error'] ?? null);
        $this->assertFalse($missingWithChanges['success']);
        $this->assertSame('product_not_found', $missingWithChanges['error'] ?? null);
        $this->assertSame($productCountBefore, (int)$pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
    }

    public function testStatusUpdateRejectsMissingProductsAndAcceptsIdempotentRetries(): void
    {
        $pdo = $this->createSqliteCatalog();
        $this->seedCatalog($pdo);
        Database::setPdo($pdo, false);

        $this->assertFalse(ProductCatalog::updateStatus(99999, 'draft'), 'A successful SQL execution with no matching product must not be reported as an update.');
        $this->assertTrue(ProductCatalog::updateStatus(1, 'in_stock'));
        $this->assertTrue(ProductCatalog::updateStatus(1, 'in_stock'), 'Repeating the already-saved status must remain successful.');
        $this->assertSame('in_stock', $pdo->query('SELECT status FROM products WHERE id = 1')->fetchColumn());
    }
}
