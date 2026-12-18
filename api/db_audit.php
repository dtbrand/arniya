<?php
/**
 * Retired legacy schema auditor/seeder.
 * Use reviewed, versioned migrations through the authenticated CLI workflow.
 */
require_once __DIR__ . '/cors.php';
cors_json();
require_once __DIR__ . '/_guard.php';
dt_api_require_admin('access retired database audit endpoint');
http_response_code(410);
echo json_encode([
    'success' => false,
    'message' => 'This legacy endpoint is retired. It no longer creates, seeds, or truncates database tables.'
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
