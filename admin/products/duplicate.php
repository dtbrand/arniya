<?php
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
require_once __DIR__ . '/../../src/AdminInput.php';

use DTBrand\AdminInput;

/**
 * duplicate.php — 1-Click Product Cloner
 * DT Brand's & Jai Hanuman Tex
 *
 * A missing or non-numeric id used to default to 101, which is not a product in
 * this database, so "Duplicate" silently opened a blank Add Product form as if
 * the clone had loaded. An invalid id now goes back to the catalogue instead.
 */
$id = AdminInput::positiveIdFromQuery($_GET, 'id') ?? 0;
if ($id <= 0) {
    header("Location: /admin/products/");
    exit;
}
header("Location: /admin/products/add.php?cloned_from=" . $id);
exit;
