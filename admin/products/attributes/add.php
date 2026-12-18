<?php
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * add.php — Add Attribute Form
 * DT Brand's & Jai Hanuman Tex
 */
header("Location: /admin/products/attributes/index.php?action=new_attribute");
exit;