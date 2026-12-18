<?php
/**
 * Add deterministic, non-customer fixtures to the disposable CI database.
 * This script must never be run against a production database.
 */

require_once __DIR__ . '/../../src/Database.php';

$appEnvironment = strtolower(trim((string)(getenv('APP_ENV') ?: '')));
$databaseHost = strtolower(trim((string)(getenv('DB_HOST') ?: '')));
$databaseName = strtolower(trim((string)(getenv('DB_NAME') ?: '')));
if (
    $appEnvironment !== 'testing'
    || !in_array($databaseHost, ['127.0.0.1', 'localhost'], true)
    || !str_contains($databaseName, 'candidate')
) {
    fwrite(STDERR, "Refusing to seed outside the isolated CI candidate database.\n");
    exit(1);
}

$pdo = \DTBrand\Database::getConnection();
if ($pdo === null || \DTBrand\Database::isMockMode()) {
    fwrite(STDERR, "Candidate database connection is unavailable.\n");
    exit(1);
}

$pdo->beginTransaction();
try {
    $category = $pdo->prepare(
        "INSERT INTO categories (name, slug, description, display_order, status)
         VALUES (?, ?, ?, ?, 'active')
         ON DUPLICATE KEY UPDATE name = VALUES(name), status = 'active'"
    );
    $category->execute(['E2E Fixture Category', 'e2e-fixture-category', 'Disposable browser-test fixture.', 1]);

    $categoryLookup = $pdo->prepare('SELECT id FROM categories WHERE slug = ? LIMIT 1');
    $categoryLookup->execute(['e2e-fixture-category']);
    $categoryId = (int)$categoryLookup->fetchColumn();
    if ($categoryId <= 0) {
        throw new RuntimeException('Could not resolve the E2E fixture category.');
    }

    $product = $pdo->prepare(
        "INSERT INTO products
            (id, sku, title, slug, category_id, category_name, mrp, retail_price,
             wholesale_price, reseller_price, stock_qty, primary_image, status, description)
         VALUES
            (13, 'E2E-FIXTURE-001', 'E2E Fixture Saree', 'e2e-fixture-saree', ?, ?,
             1000.00, 900.00, 800.00, 850.00, 10, '/assets/images/no-image.svg',
             'in_stock', 'Disposable browser-test product; not customer or production data.')
         ON DUPLICATE KEY UPDATE
            title = VALUES(title), category_id = VALUES(category_id),
            category_name = VALUES(category_name), stock_qty = VALUES(stock_qty),
            status = VALUES(status)"
    );
    $product->execute([$categoryId, 'E2E Fixture Category']);
    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, 'Candidate fixture setup failed: ' . $error->getMessage() . "\n");
    exit(1);
}

echo "Disposable E2E category and product fixtures are ready.\n";
