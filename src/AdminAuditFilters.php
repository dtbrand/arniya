<?php
declare(strict_types=1);

/**
 * Read a bounded string query parameter without coercing arrays or objects.
 */
function dt_audit_filter_text(array $query, string $key, int $maxLength, bool &$invalid): string
{
    if (!array_key_exists($key, $query) || $query[$key] === null) {
        return '';
    }

    if (!is_string($query[$key])) {
        $invalid = true;
        return '';
    }

    $value = trim($query[$key]);
    if (strlen($value) > $maxLength) {
        $invalid = true;
        return '';
    }

    return $value;
}

/**
 * Read a string query parameter restricted to the values offered by its UI.
 * The empty string is the explicit "all" choice for these filters.
 *
 * @param list<string> $allowedValues
 */
function dt_audit_filter_enum(array $query, string $key, array $allowedValues, bool &$invalid): string
{
    $value = dt_audit_filter_text($query, $key, 64, $invalid);
    if (!in_array($value, $allowedValues, true)) {
        $invalid = true;
        return '';
    }

    return $value;
}

/**
 * Accept calendar-valid YYYY-MM-DD dates only.
 */
function dt_audit_filter_date(array $query, string $key, bool &$invalid): string
{
    $value = dt_audit_filter_text($query, $key, 10, $invalid);
    if ($value === '') {
        return '';
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts)
        || !checkdate((int)($parts[2] ?? 0), (int)($parts[3] ?? 0), (int)($parts[1] ?? 0))) {
        $invalid = true;
        return '';
    }

    return $value;
}

/**
 * Read a positive page number without integer overflow or array coercion.
 */
function dt_audit_filter_page(array $query, string $key, bool &$invalid): int
{
    if (!array_key_exists($key, $query) || $query[$key] === null || $query[$key] === '') {
        return 1;
    }

    $raw = $query[$key];
    if (!is_string($raw) || !preg_match('/^[1-9]\d{0,8}$/D', $raw)) {
        $invalid = true;
        return 1;
    }

    return (int)$raw;
}

/**
 * Read a positive integer identifier suitable for an audit record lookup.
 */
function dt_audit_filter_id(array $query, string $key, bool &$invalid): int
{
    if (!array_key_exists($key, $query) || $query[$key] === null || $query[$key] === '') {
        return 0;
    }

    $raw = $query[$key];
    if (!is_string($raw) || !preg_match('/^[1-9]\d{0,9}$/D', $raw)) {
        $invalid = true;
        return 0;
    }

    return (int)$raw;
}

/**
 * Build a pagination link from already-normalized values only.
 *
 * @param array<string, mixed> $filters
 * @param array<string, mixed> $overrides
 */
function dt_audit_build_query(array $filters, array $overrides = []): string
{
    $params = [];
    foreach ([$filters, $overrides] as $values) {
        foreach ($values as $key => $value) {
            if (is_string($key) && $key !== '' && (is_string($value) || is_int($value))) {
                $params[$key] = $value;
            }
        }
    }

    return '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Shared message for query values discarded by the audit filter readers.
 */
function dt_audit_invalid_filter_notice(bool $invalid): string
{
    if (!$invalid) {
        return '';
    }

    return '<div role="status" style="margin:0 0 16px;padding:12px 14px;border:1px solid #FDE68A;border-radius:8px;background:#FFFBEB;color:#713F12;font-weight:600;">One or more filter values were invalid or too long and have been cleared.</div>';
}
