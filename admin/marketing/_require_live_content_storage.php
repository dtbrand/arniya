<?php
/**
 * Prevent direct marketing admin forms from reporting transient ContentManager mock writes as saved.
 * Include after Database.php on pages that mutate ContentManager records.
 */

if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
    $contentDb = \DTBrand\Database::getConnection();
    if ($contentDb === null || \DTBrand\Database::isMockMode()) {
        http_response_code(503);
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Content save unavailable</title><body style="font:16px system-ui,sans-serif;max-width:640px;margin:12vh auto;padding:24px;color:#1f2937"><h1>Content changes were not saved</h1><p>The marketing database is unavailable or running in demo mode. Connect the live database, then return to the admin page and try again.</p><p><a href="/admin/marketing/">Return to Marketing Admin</a></p></body></html>';
        exit;
    }
}
