<?php

declare(strict_types=1);

namespace DTBrand;

/** Resolves public customer-contact values from the specific CMS field first. */
final class PublicContactSettings
{
    /**
     * Load the saved public WhatsApp override and General fallback from the canonical settings schema.
     * @return array{display: string, target: string}
     */
    public static function loadWhatsApp(?\PDO $pdo, string $fallback = '+91 70463 63528'): array
    {
        $settings = [];
        if ($pdo !== null) {
            try {
                $stmt = $pdo->prepare('SELECT `key_name`, `value` FROM `settings` WHERE `key_name` IN (?, ?)');
                $stmt->execute(['contact_whatsapp_hotline', 'whatsapp_number']);
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $settings[(string)$row['key_name']] = $row['value'] ?? '';
                }
            } catch (\Throwable $error) {
                error_log('Public WhatsApp settings could not be read.');
            }
        }

        return self::resolveWhatsApp($settings, $fallback);
    }

    /**
     * @param array<string, mixed> $settings
     * @return array{display: string, target: string}
     */
    public static function resolveWhatsApp(array $settings, string $fallback = '+91 70463 63528'): array
    {
        $override = self::resolveWhatsAppOverride($settings);
        if ($override !== '') {
            return ['display' => $override, 'target' => preg_replace('/[^0-9]/', '', $override) ?? ''];
        }

        $candidate = self::plainText($settings['whatsapp_number'] ?? '');
        $digits = preg_replace('/[^0-9]/', '', $candidate) ?? '';
        if ($digits !== '') {
            return ['display' => $candidate, 'target' => $digits];
        }

        $fallback = self::plainText($fallback);
        $fallbackDigits = preg_replace('/[^0-9]/', '', $fallback) ?? '';
        if ($fallbackDigits === '') {
            $fallback = '+91 70463 63528';
            $fallbackDigits = '917046363528';
        }

        return ['display' => $fallback, 'target' => $fallbackDigits];
    }

    /** @param array<string, mixed> $settings */
    public static function resolveWhatsAppOverride(array $settings): string
    {
        $candidate = self::plainText($settings['contact_whatsapp_hotline'] ?? '');
        $digits = preg_replace('/[^0-9]/', '', $candidate) ?? '';
        return $digits !== '' ? $candidate : '';
    }

    /** @param array<string, mixed> $settings */
    public static function resolveSupportEmail(array $settings, string $fallback = ''): string
    {
        foreach (['contact_support_email', 'support_email'] as $key) {
            $candidate = self::plainText($settings[$key] ?? '');
            if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL) !== false) {
                return $candidate;
            }
        }

        $fallback = self::plainText($fallback);
        return $fallback !== '' && filter_var($fallback, FILTER_VALIDATE_EMAIL) !== false ? $fallback : '';
    }

    private static function plainText(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
