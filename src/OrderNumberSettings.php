<?php

declare(strict_types=1);

namespace DTBrand;

use PDO;
use Throwable;

/** Resolves the safe order-number prefix configured in General Store Settings. */
final class OrderNumberSettings
{
    public const DEFAULT_PREFIX = 'DT-ORD-';

    public static function loadPrefix(?PDO $pdo): string
    {
        $saved = [];
        if ($pdo !== null) {
            try {
                $stmt = $pdo->prepare('SELECT `value` FROM settings WHERE key_name = ? LIMIT 1');
                $stmt->execute(['order_prefix']);
                $value = $stmt->fetchColumn();
                if ($value !== false) {
                    $saved['order_prefix'] = $value;
                }
            } catch (Throwable $e) {
                error_log('Saved order-number prefix could not be loaded.');
            }
        }

        return self::resolvePrefix($saved);
    }

    /** @param array<string, mixed> $saved */
    public static function resolvePrefix(array $saved): string
    {
        $prefix = is_scalar($saved['order_prefix'] ?? null)
            ? trim((string)$saved['order_prefix'])
            : '';
        if (self::isValidPrefix($prefix)) {
            return $prefix;
        }

        return self::DEFAULT_PREFIX;
    }

    public static function isValidPrefix(string $prefix): bool
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,29}$/D', $prefix) === 1;
    }

    public static function generate(?PDO $pdo): string
    {
        $prefix = self::loadPrefix($pdo);
        $separator = preg_match('/[-_]$/D', $prefix) === 1 ? '' : '-';
        try {
            $suffix = strtoupper(bin2hex(random_bytes(8)));
        } catch (Throwable $e) {
            $suffix = strtoupper(substr(hash('sha256', uniqid('', true)), 0, 16));
        }

        return $prefix . $separator . $suffix;
    }
}
