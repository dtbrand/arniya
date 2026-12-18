<?php
/** Read a setting from the shared page cache, falling back to a safe literal. */
if (!function_exists('dt_set')) {
    function dt_set(string $key, string $fallback = ''): string
    {
        global $dtSettings;
        $value = trim((string)($dtSettings[$key] ?? ''));
        return $value !== '' ? $value : $fallback;
    }
}
