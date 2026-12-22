<?php

declare(strict_types=1);

namespace DTBrand;

use PDO;
use Throwable;

/** Loads the saved dispatch origin, with environment values as safe fallbacks. */
final class DispatchOriginSettings
{
    /**
     * @param array{name?: mixed, address?: mixed, gstin?: mixed, phone?: mixed} $environment
     * @return array{name: string, address: string, gstin: string, phone: string}
     */
    public static function load(?PDO $pdo, array $environment = []): array
    {
        $saved = [];
        if ($pdo !== null) {
            try {
                $stmt = $pdo->prepare(
                    'SELECT key_name, `value` FROM settings WHERE key_name IN (?, ?, ?, ?)'
                );
                $stmt->execute([
                    'warehouse_address',
                    'warehouse_city',
                    'warehouse_state',
                    'warehouse_pincode'
                ]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $saved[(string)$row['key_name']] = $row['value'] ?? '';
                }
            } catch (Throwable $e) {
                error_log('Saved dispatch origin could not be loaded.');
            }
        }

        return self::resolve($saved, $environment);
    }

    /**
     * @param array<string, mixed> $saved
     * @param array{name?: mixed, address?: mixed, gstin?: mixed, phone?: mixed} $environment
     * @return array{name: string, address: string, gstin: string, phone: string}
     */
    public static function resolve(array $saved, array $environment = []): array
    {
        $addressLines = [];
        $street = self::plainText($saved['warehouse_address'] ?? '');
        $city = self::plainText($saved['warehouse_city'] ?? '');
        $state = self::plainText($saved['warehouse_state'] ?? '');
        $pincode = self::plainText($saved['warehouse_pincode'] ?? '');

        if ($street !== '') {
            $addressLines[] = $street;
            $locality = implode(', ', array_values(array_filter([$city, $state], static fn (string $v): bool => $v !== '')));
            if ($locality !== '') {
                $addressLines[] = $locality;
            }
            if (preg_match('/^[1-9][0-9]{5}$/D', $pincode) === 1) {
                $addressLines[] = 'PIN: ' . $pincode;
            }
        }

        $savedAddress = implode("\n", $addressLines);
        $fallbackAddress = self::plainText($environment['address'] ?? '');

        return [
            'name' => self::plainText($environment['name'] ?? '') ?: 'Not recorded',
            'address' => $savedAddress !== '' ? $savedAddress : ($fallbackAddress !== '' ? $fallbackAddress : 'Not recorded'),
            'gstin' => self::plainText($environment['gstin'] ?? '') ?: 'Not recorded',
            'phone' => self::plainText($environment['phone'] ?? '') ?: 'Not recorded'
        ];
    }

    private static function plainText(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
