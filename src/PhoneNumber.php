<?php
declare(strict_types=1);

namespace DTBrand;

/** Normalize supported Indian phone formats while preserving other country codes. */
final class PhoneNumber
{
    /** Return a portable SQL expression that removes supported phone punctuation from a trusted column name. */
    public static function sqlDigitsExpression(string $column): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?$/D', $column) !== 1) {
            throw new \InvalidArgumentException('Invalid SQL column identifier.');
        }

        $expression = $column;
        foreach ([' ', "\t", '-', '+', '(', ')', '.'] as $separator) {
            $literal = str_replace("'", "''", $separator);
            $expression = "REPLACE({$expression}, '{$literal}', '')";
        }
        return $expression;
    }

    /** Normalize supported Indian mobile formats; reject numbers that would be truncated. */
    public static function normalizeIndianMobile(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || preg_match('/^\+?[0-9().\-\s]+$/D', $value) !== 1) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value) ?? '';
        if (strlen($digits) === 14 && str_starts_with($digits, '0091')) {
            $digits = substr($digits, 4);
        } elseif (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9][0-9]{9}$/D', $digits) === 1 ? $digits : null;
    }

    public static function ownershipKey(string $value): string
    {
        $digits = preg_replace('/\D+/', '', trim($value)) ?? '';
        if (strlen($digits) === 14 && str_starts_with($digits, '0091')) {
            return substr($digits, 4);
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            return substr($digits, 1);
        }
        return $digits;
    }
}
