<?php
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * history.php — Product Export History Deep-Link
 * DT Brand's & Jai Hanuman Tex
 */
header("Location: /admin/products/exports/index.php?tab=history");
exit;