<?php
/**
 * Prevent direct marketing admin forms from reporting transient ContentManager mock writes as saved.
 * Include after Database.php on pages that mutate ContentManager records.
 */

$contentDb = \DTBrand\Database::getConnection();
$contentStorageAvailable = $contentDb !== null && !\DTBrand\Database::isMockMode();

if (!function_exists('dt_content_read_status_notice')) {
    function dt_content_read_status_notice(string $resourceLabel, string $status): void
    {
        if ($status === 'connected') return;

        $label = trim($resourceLabel);
        if ($status === 'demo') {
            $role = 'status';
            $style = 'background:#FFFBEB;border:1px solid #FCD34D;color:#92400E;';
            $message = "The data shown for {$label} is demo-only, not saved database content. Changes are disabled.";
        } elseif ($status === 'unavailable') {
            $role = 'alert';
            $style = 'background:#FEF2F2;border:1px solid #FCA5A5;color:#991B1B;';
            $message = "Saved {$label} could not be read because the content database is unavailable. An empty list does not confirm that no records exist.";
        } else {
            $role = 'alert';
            $style = 'background:#FEF2F2;border:1px solid #FCA5A5;color:#991B1B;';
            $message = "Saved {$label} could not be read. Check the database connection and table schema; an empty list does not confirm that no records exist.";
        }

        echo '<div role="' . $role . '" style="' . $style . 'padding:12px 14px;border-radius:8px;margin-bottom:16px;font-weight:600;">'
            . htmlspecialchars($message, ENT_QUOTES, 'UTF-8')
            . '</div>';

        echo <<<'HTML'
<script>
(function () {
    var lockContentMutations = function () {
        var reason = 'Content storage is not ready; changes are disabled.';
        document.querySelectorAll('form[method="post" i] button[type="submit"], form[method="post" i] input[type="submit"]').forEach(function (element) {
            if (element.closest('.adm-sidebar, .adm-header')) return;
            element.disabled = true;
            element.setAttribute('aria-disabled', 'true');
            element.title = reason;
        });
        document.querySelectorAll('button[onclick]').forEach(function (element) {
            if (!/\bopen(?:Add|Edit)\w*\s*\(/.test(element.getAttribute('onclick') || '')) return;
            element.disabled = true;
            element.setAttribute('aria-disabled', 'true');
            element.title = reason;
        });
        document.querySelectorAll('a[href*="/admin/catalogue/collections/add.php"], a[href*="/admin/catalogue/collections/edit.php"]').forEach(function (element) {
            element.setAttribute('aria-disabled', 'true');
            element.setAttribute('tabindex', '-1');
            element.title = reason;
            element.style.pointerEvents = 'none';
            element.style.opacity = '.55';
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', lockContentMutations, { once: true });
    } else {
        lockContentMutations();
    }
})();
</script>
HTML;
    }
}

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    if (!$contentStorageAvailable) {
        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Content save unavailable</title><body style="font:16px system-ui,sans-serif;max-width:640px;margin:12vh auto;padding:24px;color:#1f2937"><h1>Content changes were not saved</h1><p>The marketing database is unavailable or running in demo mode. Connect the live database, then return to the admin page and try again.</p><p><a href="/admin/marketing/">Return to Marketing Admin</a></p></body></html>';
        exit;
    }
}
