<?php
namespace DTBrand;

/**
 * Allowlisted connection between saved homepage layout records and storefront templates.
 * Unknown section keys and types are intentionally ignored by the public renderer.
 */
final class HomepageSectionLayout
{
    private const DEFINITIONS = [
        'hero_slider' => ['section_type' => 'hero_slider', 'title' => 'Hero Banner'],
        'category_grid' => ['section_type' => 'category_grid', 'title' => 'Shop By Category'],
        'featured_products' => ['section_type' => 'product_carousel', 'title' => 'Trending Now'],
        'deals' => ['section_type' => 'product_carousel', 'title' => 'Current Offers'],
        'collections_grid' => ['section_type' => 'collection_grid', 'title' => 'Signature Collections'],
        'recommended_products' => ['section_type' => 'product_carousel', 'title' => 'Browse the Collection'],
        'customer_reviews' => ['section_type' => 'review_carousel', 'title' => 'Reviews from Our Customers'],
        'product_videos' => ['section_type' => 'video_reel', 'title' => 'Watch Product Videos'],
    ];

    /** @return array<string, array{section_type:string,title:string}> */
    public static function definitions(): array
    {
        return self::DEFINITIONS;
    }

    public static function supports(string $key, string $type): bool
    {
        return isset(self::DEFINITIONS[$key])
            && self::DEFINITIONS[$key]['section_type'] === $type;
    }

    /**
     * Normalize database or mock rows to the exact storefront section keys we render.
     * Malformed or unsupported rows cannot inject markup or affect the storefront.
     *
     * @param array<int, mixed> $rows
     * @return array<string, array{id:int,display_order:int,is_active:bool,title:string,subtitle:string}>
     */
    public static function normalize(array $rows): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $key = trim((string)($row['section_key'] ?? ''));
            $type = trim((string)($row['section_type'] ?? ''));
            if (!self::supports($key, $type)) continue;

            $id = filter_var($row['id'] ?? null, FILTER_VALIDATE_INT);
            $order = filter_var($row['display_order'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || $id <= 0 || $order === false || $order < 0 || $order > 100000) continue;

            $title = is_string($row['title'] ?? null) ? trim($row['title']) : '';
            $subtitle = is_string($row['subtitle'] ?? null) ? trim($row['subtitle']) : '';
            $normalized[$key] = [
                'id' => $id,
                'display_order' => $order,
                'is_active' => in_array($row['is_active'] ?? null, [true, 1, '1'], true),
                'title' => $title !== '' ? $title : self::DEFINITIONS[$key]['title'],
                'subtitle' => $subtitle,
            ];
        }

        return $normalized;
    }

    /** Return safe, numeric data attributes and a hidden state for one known template. */
    public static function attributes(array $layout, string $key): string
    {
        $section = $layout[$key] ?? null;
        if (!is_array($section) || !isset(self::DEFINITIONS[$key])) return '';

        $attributes = ' data-homepage-layout-key="' . htmlspecialchars($key, ENT_QUOTES, 'UTF-8') . '"'
            . ' data-homepage-layout-order="' . (int)$section['display_order'] . '"';
        if (empty($section['is_active'])) $attributes .= ' hidden style="display:none"';
        return $attributes;
    }

    public static function title(array $layout, string $key, string $fallback): string
    {
        $title = $layout[$key]['title'] ?? '';
        return is_string($title) && trim($title) !== '' ? trim($title) : $fallback;
    }

    public static function subtitle(array $layout, string $key, string $fallback = ''): string
    {
        $subtitle = $layout[$key]['subtitle'] ?? '';
        return is_string($subtitle) && trim($subtitle) !== '' ? trim($subtitle) : $fallback;
    }
}
