<?php
/** Shared scalar and allowlist validation for report page query filters. */
if (!function_exists('dt_reports_normalize_filter')) {
    /** @return array{value:string, invalid:bool} */
    function dt_reports_normalize_filter($rawValue, array $allowed, string $fallback): array
    {
        if (!in_array($fallback, $allowed, true)) $fallback = $allowed[0] ?? '';
        if ($rawValue === null) return ['value' => $fallback, 'invalid' => false];
        if (!is_string($rawValue) || !in_array($rawValue, $allowed, true)) {
            return ['value' => $fallback, 'invalid' => true];
        }
        return ['value' => $rawValue, 'invalid' => false];
    }
}

if (!function_exists('dt_reports_filter_warning')) {
    function dt_reports_filter_warning(bool $invalid): void
    {
        if (!$invalid) return;
        echo '<div role="alert" style="margin:0 0 16px;padding:12px 14px;border:1px solid #D97706;border-radius:10px;background:#FFFBEB;color:#92400E;">An unsupported report filter was ignored. The report is showing its default selection.</div>';
    }
}
