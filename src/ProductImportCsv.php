<?php

declare(strict_types=1);

namespace DTBrand;

/** Header normalization and ambiguity checks for the product CSV importer. */
final class ProductImportCsv
{
    /**
     * Normalize supported CSV headers and reject duplicate/ambiguous fields.
     *
     * @param array<int, mixed> $headers
     * @return array{map: array<string, int>, error: ?string}
     */
    public static function mapHeaders(array $headers): array
    {
        $map = [];
        foreach ($headers as $index => $header) {
            $key = strtolower(trim((string)$header));
            if ($index === 0) {
                $key = preg_replace('/^\xEF\xBB\xBF/', '', $key) ?? $key;
            }
            if ($key !== '' && array_key_exists($key, $map)) {
                return [
                    'map' => [],
                    'error' => 'CSV headers must be unique after case and whitespace normalization. Nothing was imported.'
                ];
            }
            $map[$key] = $index;
        }

        $aliasGroups = [
            'product title' => ['title', 'name', 'product_title', 'product name'],
            'retail price' => ['retail_price', 'price', 'selling_price'],
            'SKU' => ['sku', 'sku_code'],
            'category' => ['category', 'category_name'],
            'MRP' => ['mrp', 'retail_mrp'],
            'wholesale price' => ['wholesale_price', 'wholesale_rate'],
            'stock quantity' => ['stock_qty', 'stock', 'qty'],
            'description' => ['description', 'details'],
        ];
        foreach ($aliasGroups as $fieldName => $aliases) {
            if (count(array_intersect($aliases, array_keys($map))) > 1) {
                return [
                    'map' => [],
                    'error' => 'CSV includes more than one column for ' . $fieldName . '. Keep one supported header for that field. Nothing was imported.'
                ];
            }
        }

        return ['map' => $map, 'error' => null];
    }
}
