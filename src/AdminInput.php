<?php
declare(strict_types=1);

namespace DTBrand;

/**
 * Scalar-safe readers for small admin UI query parameters.
 */
final class AdminInput
{
    /**
     * Return a positive canonical integer ID, or null for malformed values.
     */
    public static function positiveId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', $value)) {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return is_int($id) ? $id : null;
    }

    /**
     * Parse an admin customer reference in its documented plain ID or CUST-ID form.
     * Whitespace, punctuation variants, and array values are rejected.
     */
    public static function customerId(mixed $value): ?int
    {
        if (!is_string($value)) {
            return null;
        }

        if (preg_match('/^CUST-([1-9][0-9]{0,9})$/D', $value, $matches) === 1) {
            return self::positiveId($matches[1]);
        }

        return self::positiveId($value);
    }

    /**
     * Read a documented customer ID from a query array without coercion.
     *
     * @param array<string, mixed> $query
     */
    public static function customerIdFromQuery(array $query, string $key): ?int
    {
        return self::customerId($query[$key] ?? null);
    }

    /**
     * Read a positive ID from a query array without coercing arrays to ints.
     *
     * @param array<string, mixed> $query
     */
    public static function positiveIdFromQuery(array $query, string $key): ?int
    {
        return self::positiveId($query[$key] ?? null);
    }

    /**
     * Read an exact allowlisted query value, using a fallback on malformed data.
     *
     * @param array<string, mixed> $query
     * @param list<string> $allowedValues
     */
    public static function choiceFromQuery(array $query, string $key, array $allowedValues, string $fallback = ''): string
    {
        $value = $query[$key] ?? null;
        if (!is_string($value) || strlen($value) > 64 || !in_array($value, $allowedValues, true)) {
            return $fallback;
        }

        return $value;
    }

    /**
     * Check a query flag without string coercion.
     *
     * @param array<string, mixed> $query
     */
    public static function queryEquals(array $query, string $key, string $expected): bool
    {
        return is_string($query[$key] ?? null) && $query[$key] === $expected;
    }
}
