<?php
/** Retired production-facing demo seeder. Keep demo data in isolated test fixtures. */
require_once __DIR__ . '/cors.php';
cors_json();
require_once __DIR__ . '/_guard.php';
dt_api_require_admin('access retired demo catalog seeder');
http_response_code(410);
echo json_encode([
    'success' => false,
    'message' => 'Demo catalog seeding is disabled on the application API. Use isolated local test fixtures.'
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
