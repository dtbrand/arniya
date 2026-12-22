<?php

declare(strict_types=1);

namespace DTBrand;

/** Resolves public customer-contact values from the specific CMS field first. */
final class PublicContactSettings
{
    /**
     * @param array<string, mixed> $settings
     * @return array{display: string, target: string}
     */
    public static function resolveWhatsApp(array $settings, string $fallback = '+91 70463 63528'): array
    {
        foreach (['contact_whatsapp_hotline', 'whatsapp_number'] as $key) {
            $candidate = self::plainText($settings[$key] ?? '');
            $digits = preg_replace('/[^0-9]/', '', $candidate) ?? '';
            if ($digits !== '') {
                return ['display' => $candidate, 'target' => $digits];
            }
        }

        $fallback = self::plainText($fallback);
        $fallbackDigits = preg_replace('/[^0-9]/', '', $fallback) ?? '';
        if ($fallbackDigits === '') {
            $fallback = '+91 70463 63528';
            $fallbackDigits = '917046363528';
        }

        return ['display' => $fallback, 'target' => $fallbackDigits];
    }

    private static function plainText(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
