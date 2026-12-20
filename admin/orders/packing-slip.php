<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * packing-slip.php — Warehouse Packing Slip Page
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/OrderManager.php';

use DTBrand\Database;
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
    $parsedItems = [];
    if (!empty($rawOrder['items']) && is_array($rawOrder['items'])) {
        foreach ($rawOrder['items'] as $it) {
            $parsedItems[] = [
                'name'       => $it['product_title'] ?? 'Description not recorded',
                'sku'        => $it['sku'] ?? 'Not recorded',
                'variant'    => trim(($it['variant_color'] ?? '') . ' ' . ($it['variant_size'] ?? '')),
                'color_name' => $it['variant_color'] ?? '',
                'image'      => !empty($it['primary_image']) ? $it['primary_image'] : '/assets/images/no-image.svg',
                'qty'        => (int)($it['quantity'] ?? 0),
                'selling_type' => (string)($it['selling_type'] ?? 'single_piece')
            ];
        }
    }

    $order = [
        'id'            => $rawOrder['order_number'] ?? ('DTB-' . str_pad($rawOrder['id'], 6, '0', STR_PAD_LEFT)),
        'date'          => !empty($rawOrder['created_at']) ? date('d M Y', strtotime($rawOrder['created_at'])) : 'Not recorded',
        'customer'      => $rawOrder['customer_name'] ?? 'Not recorded',
        'customer_name' => $rawOrder['billing_name'] ?? ($rawOrder['customer_name'] ?? 'Not recorded'),
        'company_name'  => '',
        'phone'         => $rawOrder['customer_phone'] ?? 'Not recorded',
        'shipping'      => $rawOrder['courier_name'] ?? 'Not recorded',
        'tracking'      => $rawOrder['tracking_number'] ?? '-',
        'address'       => [
            'billing'  => trim(implode(', ', array_filter([(string)($rawOrder['billing_address'] ?? ''), trim(implode(' ', array_filter([(string)($rawOrder['billing_city'] ?? ''), (string)($rawOrder['billing_state'] ?? '')]))), (string)($rawOrder['billing_pincode'] ?? '')]))),
            'shipping' => trim(implode(', ', array_filter([(string)($rawOrder['shipping_address'] ?? ''), trim(implode(' ', array_filter([(string)($rawOrder['shipping_city'] ?? ''), (string)($rawOrder['shipping_state'] ?? '')]))), (string)($rawOrder['shipping_pincode'] ?? '')])))
        ],
        'items'         => $parsedItems,
        'items_read_available' => !array_key_exists('items_read_available', $rawOrder) || !empty($rawOrder['items_read_available'])
    ];
}

$page_title = "Packing Slip " . $order['id'];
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

<div class="dt-doc-actions-bar" style="max-width:860px; margin:0 auto 16px auto; display:flex; justify-content:space-between; align-items:center;">
    <a href="/admin/orders/view.php?id=<?php echo rawurlencode((string)$order['id']); ?>" class="dt-btn dt-btn-pale">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
        <span>Back to Order</span>
    </a>
    <button type="button" class="dt-btn dt-btn-gold" onclick="window.DT_DOCS.printDoc()">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
        <span>Print Packing Slip</span>
    </button>
</div>

<?php include __DIR__ . '/components/packing-slip-preview.php'; ?>

<script src="/admin/orders/assets/js/orders.js?v=<?= @filemtime(__DIR__ . '/assets/js/orders.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/documents.js?v=<?= @filemtime(__DIR__ . '/assets/js/documents.js') ?: '3.2.1' ?>"></script>
</body>
</html>
