<?php
/** Safe, minimal variant payload for the inventory adjustment selectors. */
if (!function_exists('dt_inventory_variants_attribute')) {
    function dt_inventory_variants_attribute($variants): string
    {
        $options = [];
        if (is_array($variants)) {
            foreach ($variants as $variant) {
                if (!is_array($variant)) continue;
                $id = filter_var($variant['id'] ?? $variant['variant_id'] ?? null, FILTER_VALIDATE_INT);
                if ($id === false || $id <= 0) continue;
                $options[] = [
                    'id' => $id,
                    'sku' => (string)($variant['sku'] ?? ''),
                    'color' => (string)($variant['color'] ?? $variant['color_name'] ?? ''),
                    'size' => (string)($variant['size'] ?? $variant['size_name'] ?? ''),
                    'stock_qty' => max(0, (int)($variant['stock_qty'] ?? 0)),
                ];
            }
        }
        $json = json_encode($options, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
        return htmlspecialchars($json === false ? '[]' : $json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
