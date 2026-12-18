<?php
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * edit.php — Edit Product Variant Form
 * DT Brand's & Jai Hanuman Tex
 */
$id = isset($_GET['id']) ? (int)$_GET['id'] : 1;
header("Location: /admin/products/variants/index.php?edit_id=" . $id);
exit;