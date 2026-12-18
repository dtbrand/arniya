<?php
declare(strict_types=1);

namespace DTBrand;

use PDO;
use RuntimeException;

/** Checks whether an uploaded asset is still referenced before it is unlinked. */
final class MediaReferenceGuard
{
    /** @return array<int, array{table:string,column:string}> */
    public static function findReferences(PDO $pdo, string $filename): array
    {
        $driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if (!in_array($driver, ['mysql', 'sqlite'], true)) {
            throw new RuntimeException('Unsupported database driver for media reference checks.');
        }

        $columns = [
            'products' => ['primary_image'],
            'product_media' => ['image_url'],
            'product_variants' => ['image'],
            'categories' => ['image', 'banner_image'],
            'subcategories' => ['image', 'banner_image'],
            'product_colors' => ['swatch_image'],
            'banners' => ['image', 'image_url', 'image_mobile'],
            'product_brands' => ['logo_url'],
            'curated_collections' => ['image_url'],
            'seo_metadata' => ['og_image'],
            'homepage_sections' => ['config_json'],
            'settings' => ['value', 'setting_value'],
            'cms_pages' => ['content'],
        ];

        $rawPath = '/assets/images/uploads/' . $filename;
        $encodedPath = '/assets/images/uploads/' . rawurlencode($filename);
        $paths = array_unique([
            $rawPath,
            $encodedPath,
            ltrim($rawPath, '/'),
            ltrim($encodedPath, '/'),
            str_replace('/', '\\', $rawPath),
        ]);
        $patterns = [];
        foreach ($paths as $path) {
            $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $path);
            $patterns[] = '%' . $escaped . '%';
        }

        $references = [];
        foreach ($columns as $table => $tableColumns) {
            foreach ($tableColumns as $column) {
                if (!self::columnExists($pdo, $driver, $table, $column)) continue;

                $quotedTable = '`' . $table . '`';
                $quotedColumn = '`' . $column . '`';
                $sql = "SELECT 1 FROM {$quotedTable} WHERE {$quotedColumn} IS NOT NULL AND ("
                    . implode(' OR ', array_fill(0, count($patterns), "{$quotedColumn} LIKE ? ESCAPE '!'"))
                    . ') LIMIT 1';
                $statement = $pdo->prepare($sql);
                $statement->execute($patterns);
                if ($statement->fetchColumn() !== false) {
                    $references[] = ['table' => $table, 'column' => $column];
                }
            }
        }

        return $references;
    }

    private static function columnExists(PDO $pdo, string $driver, string $table, string $column): bool
    {
        if ($driver === 'mysql') {
            $statement = $pdo->prepare(
                'SELECT 1 FROM information_schema.COLUMNS '
                . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1'
            );
            $statement->execute([$table, $column]);
            return $statement->fetchColumn() !== false;
        }

        $statement = $pdo->query('PRAGMA table_info("' . str_replace('"', '""', $table) . '")');
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $info) {
            if (($info['name'] ?? null) === $column) return true;
        }
        return false;
    }
}
