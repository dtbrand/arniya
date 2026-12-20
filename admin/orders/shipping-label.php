<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * shipping-label.php — Internal shipment address sheet (not a carrier label)
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/OrderManager.php';

use DTBrand\OrderManager;

$rawOrderId = $_GET['id'] ?? null;
if ($rawOrderId !== null && !is_string($rawOrderId)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Invalid order ID. Open an order from the list.');
}
$order_id = is_string($rawOrderId) ? trim($rawOrderId) : '';
$rawOrder = null;

if (!empty($order_id)) {
    $rawOrder = OrderManager::getOrderDetails($order_id);
}

if (!$rawOrder) {
    $readUnavailable = OrderManager::getLastOrderDetailsReadStatus() === 'unavailable';
    http_response_code($readUnavailable ? 503 : 404);
    exit($readUnavailable ? 'Order data is temporarily unavailable. Retry before printing.' : 'Saved order not found. Select an existing order before generating this document.');
}

if ($rawOrder) {
    $order = [
        'id'            => $rawOrder['order_number'] ?? ('DTB-' . str_pad($rawOrder['id'], 6, '0', STR_PAD_LEFT)),
        'tracking_id'   => !empty($rawOrder['tracking_number']) ? $rawOrder['tracking_number'] : '-',
        'customer'      => $rawOrder['customer_name'] ?? 'Not recorded',
        'phone'         => $rawOrder['customer_phone'] ?? 'Not recorded',
        'address'       => [
            'shipping'  => trim(implode(', ', array_filter([(string)($rawOrder['shipping_address'] ?? ''), trim(implode(' ', array_filter([(string)($rawOrder['shipping_city'] ?? ''), (string)($rawOrder['shipping_state'] ?? '')]))), (string)($rawOrder['shipping_pincode'] ?? '')])))
        ]
    ];
}

$page_title = "Shipment Address Sheet " . $order['id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?> — DT Brand's</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/orders.css?v=<?= @filemtime(__DIR__ . '/assets/css/orders.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/documents.css?v=<?= @filemtime(__DIR__ . '/assets/css/documents.css') ?: '3.2.1' ?>">
</head>
<body style="background:#F1F5F9; padding:24px 0;">

<div class="dt-doc-actions-bar" style="max-width:440px; margin:0 auto 16px auto; display:flex; justify-content:space-between; align-items:center;">
    <a href="/admin/orders/view.php?id=<?php echo rawurlencode((string)$order['id']); ?>" class="dt-btn dt-btn-pale"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right:4px;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>Back to Order</a>
    <button type="button" class="dt-btn dt-btn-gold" onclick="window.DT_DOCS.printDoc()">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
        <span>Print Address Sheet</span>
    </button>
</div>

<?php include __DIR__ . '/components/shipping-label-preview.php'; ?>

<script src="/admin/orders/assets/js/orders.js?v=<?= @filemtime(__DIR__ . '/assets/js/orders.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/documents.js?v=<?= @filemtime(__DIR__ . '/assets/js/documents.js') ?: '3.2.1' ?>"></script>
</body>
</html>
