<?php
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * errors.php — Product Import Failed Rows & Error Log
 * DT Brand's & Jai Hanuman Tex
 */
header("Location: /admin/products/imports/index.php?tab=errors");
exit;