<?php
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../../src/AdminInput.php';

use DTBrand\AdminInput;

/**
 * edit.php — Edit Product Variant Form
 * DT Brand's & Jai Hanuman Tex
 */
$id = AdminInput::positiveIdFromQuery($_GET, 'id');
$redirect = '/admin/products/variants/index.php';
if ($id !== null) {
    $redirect .= '?edit_id=' . $id;
}
header('Location: ' . $redirect);
exit;
