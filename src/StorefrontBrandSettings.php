<?php

declare(strict_types=1);

namespace DTBrand;

use PDO;
use Throwable;

/** Loads customer-facing brand identity configured in General Store Settings. */
final class StorefrontBrandSettings
{
    /**
     * @param array{title?: mixed, tagline?: mixed} $defaults
     * @return array{title: string, tagline: string}
     */
    public static function load(?PDO $pdo, array $defaults = []): array
    {
        $saved = [];
        if ($pdo !== null) {
            try {
                $stmt = $pdo->prepare(
                    'SELECT key_name, `value` FROM settings WHERE key_name IN (?, ?, ?)'
                );
                $stmt->execute(['store_title', 'site_name', 'store_tagline']);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $saved[(string)$row['key_name']] = $row['value'] ?? '';
                }
            } catch (Throwable $e) {
                error_log('Saved storefront brand settings could not be loaded.');
            }
        }

        return self::resolve($saved, $defaults);
    }

    /**
     * @param array<string, mixed> $saved
     * @param array{title?: mixed, tagline?: mixed} $defaults
     * @return array{title: string, tagline: string}
     */
    public static function resolve(array $saved, array $defaults = []): array
    {
        $title = self::plainText($saved['store_title'] ?? '');
        if ($title === '') {
            $title = self::plainText($saved['site_name'] ?? '');
        }
        if ($title === '') {
            $title = self::plainText($defaults['title'] ?? "DT Brand's (Jai Hanuman Tex)");
        }

        return [
            'title' => $title,
            'tagline' => self::value($saved, 'store_tagline', $defaults['tagline'] ?? 'Premium Ethnic Wear, Reseller & Wholesale Hub')
        ];
    }

    /** @param array<string, mixed> $saved */
    private static function value(array $saved, string $key, mixed $fallback): string
    {
        $value = array_key_exists($key, $saved) ? self::plainText($saved[$key]) : self::plainText($fallback);
        return $value !== '' ? $value : self::plainText($fallback);
    }

    private static function plainText(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
