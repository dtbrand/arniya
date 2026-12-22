<?php

declare(strict_types=1);

namespace DTBrand;

use PDO;
use Throwable;

/** Loads the legal business profile used on printable order summaries. */
final class CompanyProfileSettings
{
    /**
     * @param array{name?: mixed, gstin?: mixed, address?: mixed, phone?: mixed, email?: mixed} $environment
     * @return array{legal_name: string, gstin: string, address: string, phone: string, email: string}
     */
    public static function load(?PDO $pdo, array $environment = []): array
    {
        $saved = [];
        if ($pdo !== null) {
            try {
                $stmt = $pdo->prepare(
                    'SELECT key_name, `value` FROM settings WHERE key_name IN (?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    'company_legal_name',
                    'company_gstin',
                    'company_address',
                    'company_state',
                    'company_pincode',
                    'support_phone',
                    'support_email'
                ]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $saved[(string)$row['key_name']] = $row['value'] ?? '';
                }
            } catch (Throwable $e) {
                error_log('Saved company profile could not be loaded.');
            }
        }

        return self::resolve($saved, $environment);
    }

    /**
     * @param array<string, mixed> $saved
     * @param array{name?: mixed, gstin?: mixed, address?: mixed, phone?: mixed, email?: mixed} $environment
     * @return array{legal_name: string, gstin: string, address: string, phone: string, email: string}
     */
    public static function resolve(array $saved, array $environment = []): array
    {
        $savedAddress = array_key_exists('company_address', $saved)
            ? self::plainText($saved['company_address'])
            : self::plainText($environment['address'] ?? '');
        $address = $savedAddress;
        if ($savedAddress !== '') {
            $state = self::plainText($saved['company_state'] ?? '');
            $pincode = self::plainText($saved['company_pincode'] ?? '');
            if ($state !== '') {
                $address .= "\n" . $state;
            }
            if (preg_match('/^[1-9][0-9]{5}$/D', $pincode) === 1) {
                $address .= "\nPIN: " . $pincode;
            }
        }

        $email = self::settingOrEnvironment($saved, 'support_email', $environment, 'email');
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $email = '';
        }

        return [
            'legal_name' => self::settingOrEnvironment($saved, 'company_legal_name', $environment, 'name') ?: 'Not recorded',
            'gstin' => self::settingOrEnvironment($saved, 'company_gstin', $environment, 'gstin') ?: 'Not recorded',
            'address' => $address !== '' ? $address : 'Not recorded',
            'phone' => self::settingOrEnvironment($saved, 'support_phone', $environment, 'phone') ?: 'Not recorded',
            'email' => $email !== '' ? $email : 'Not recorded'
        ];
    }

    /** @param array<string, mixed> $saved @param array<string, mixed> $environment */
    private static function settingOrEnvironment(array $saved, string $key, array $environment, string $environmentKey): string
    {
        return array_key_exists($key, $saved)
            ? self::plainText($saved[$key])
            : self::plainText($environment[$environmentKey] ?? '');
    }

    private static function plainText(mixed $value): string
    {
        return is_scalar($value) ? trim((string)$value) : '';
    }
}
