<?php
/**
 * Read the complete live product list for inventory screens.
 * ProductCatalog intentionally returns an empty array for both an empty
 * catalogue and some failed reads, so compare it with a direct row count.
 */
if (!function_exists('dt_inventory_read_catalog')) {
    function dt_inventory_read_catalog(): array
    {
        $pdo = \DTBrand\Database::getConnection();
        if ($pdo === null || \DTBrand\Database::isMockMode()) {
            return ['available' => false, 'products' => []];
        }

        try {
            $countStatement = $pdo->query('SELECT COUNT(*) FROM products');
            if ($countStatement === false) {
                throw new \RuntimeException('The product count could not be read.');
            }
            $count = $countStatement->fetchColumn();
            if (!is_numeric($count) || (int)$count < 0) {
                throw new \RuntimeException('The product count response was invalid.');
            }

            $products = \DTBrand\ProductCatalog::getAll(true);
            if (count($products) !== (int)$count) {
                throw new \RuntimeException('The product list was incomplete.');
            }

            $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            $columnsStatement = $driver === 'sqlite'
                ? $pdo->query('PRAGMA table_info(product_variants)')
                : $pdo->query('SHOW COLUMNS FROM product_variants');
            if ($columnsStatement === false) {
                throw new \RuntimeException('Variant columns could not be read.');
            }
            $columnRows = $columnsStatement->fetchAll(\PDO::FETCH_ASSOC);
            if ($columnRows === []) {
                throw new \RuntimeException('Variant storage is unavailable.');
            }
            $hasStatus = false;
            foreach ($columnRows as $column) {
                $columnName = strtolower((string)($driver === 'sqlite' ? ($column['name'] ?? '') : ($column['Field'] ?? '')));
                if ($columnName === 'status') $hasStatus = true;
            }
            $activeClause = $hasStatus
                ? " AND LOWER(TRIM(COALESCE(v.status, 'active'))) NOT IN ('inactive','disabled','draft','archived','deleted')"
                : '';
            $variantCountStatement = $pdo->query(
                "SELECT COUNT(*) FROM product_variants v INNER JOIN products p ON p.id = v.product_id
                 WHERE (COALESCE(v.color_name, '') <> '' OR COALESCE(v.size_name, '') <> ''){$activeClause}"
            );
            if ($variantCountStatement === false) {
                throw new \RuntimeException('Variant records could not be counted.');
            }
            $expectedVariants = $variantCountStatement->fetchColumn();
            if (!is_numeric($expectedVariants) || (int)$expectedVariants < 0) {
                throw new \RuntimeException('The variant count response was invalid.');
            }
            $actualVariants = 0;
            foreach ($products as $product) {
                foreach ((array)($product['variants'] ?? []) as $variant) {
                    if (is_array($variant) && (int)($variant['id'] ?? $variant['variant_id'] ?? 0) > 0) $actualVariants++;
                }
            }
            if ($actualVariants !== (int)$expectedVariants) {
                throw new \RuntimeException('The variant list was incomplete.');
            }

            return ['available' => true, 'products' => $products];
        } catch (\Throwable $e) {
            error_log('[INVENTORY CATALOG] Product list could not be verified: ' . $e->getMessage());
            return ['available' => false, 'products' => []];
        }
    }
}
