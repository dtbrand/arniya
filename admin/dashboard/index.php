<?php
/* Require the admin guard before displaying protected admin content. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * index.php — Admin Dashboard Direct Loader
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../admin.php';