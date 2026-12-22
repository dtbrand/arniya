<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * invoice.php — Printable saved order summary (not a statutory tax invoice)
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/OrderManager.php';
require_once __DIR__ . '/../../src/CompanyProfileSettings.php';

use DTBrand\Database;
use DTBrand\OrderManager;
use DTBrand\CompanyProfileSettings;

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

// If no specific order requested or order not found, get the latest real order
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
                'name'    => $it['product_title'] ?? 'Line item description not recorded',
                'sku'     => $it['sku'] ?? '',
                'qty'     => isset($it['quantity']) && is_numeric($it['quantity']) ? (int)$it['quantity'] : null,
                'selling_type' => (string)($it['selling_type'] ?? 'single_piece'),
                'price'   => isset($it['unit_price']) && is_numeric($it['unit_price']) ? (float)$it['unit_price'] : null,
                'line_total' => isset($it['total_price']) && is_numeric($it['total_price']) ? (float)$it['total_price'] : null,
                'image'   => !empty($it['primary_image']) ? $it['primary_image'] : '/assets/images/no-image.svg',
                'variant' => trim(($it['variant_color'] ?? '') . ' ' . ($it['variant_size'] ?? ''))
            ];
        }
    }

    $order = [
        'id'             => $rawOrder['order_number'] ?? ('DTB-' . str_pad($rawOrder['id'], 6, '0', STR_PAD_LEFT)),
        'date'           => !empty($rawOrder['created_at']) ? date('d M Y', strtotime($rawOrder['created_at'])) : 'Not recorded',
        'customer'       => $rawOrder['customer_name'] ?? 'Not recorded',
        'customer_name'  => $rawOrder['customer_name'] ?? 'Not recorded',
        'billing_name'   => $rawOrder['billing_name'] ?? '',
        'company_name'   => '',
        'amount'         => isset($rawOrder['subtotal']) && is_numeric($rawOrder['subtotal']) ? (float)$rawOrder['subtotal'] : null,
        'discount'       => isset($rawOrder['discount']) && is_numeric($rawOrder['discount']) ? (float)$rawOrder['discount'] : null,
        'total_amount'   => isset($rawOrder['total_amount']) && is_numeric($rawOrder['total_amount']) ? (float)$rawOrder['total_amount'] : null,
        'gst_amount'     => isset($rawOrder['gst_amount']) && is_numeric($rawOrder['gst_amount']) ? (float)$rawOrder['gst_amount'] : null,
        'gst_rate'       => isset($rawOrder['gst_rate']) && is_numeric($rawOrder['gst_rate']) ? (float)$rawOrder['gst_rate'] : null,
        'shipping_fee'   => isset($rawOrder['shipping_fee']) && is_numeric($rawOrder['shipping_fee']) ? (float)$rawOrder['shipping_fee'] : null,
        'payment_fee'    => isset($rawOrder['payment_fee']) && is_numeric($rawOrder['payment_fee']) ? (float)$rawOrder['payment_fee'] : null,
        'payment_status' => trim((string)($rawOrder['payment_status'] ?? '')) ?: 'Unknown',
        'payment_method' => trim((string)($rawOrder['payment_method'] ?? '')) ?: 'Not recorded',
        'payment_ref'    => trim((string)($rawOrder['gateway_payment_id'] ?? '')) ?: 'Not recorded',
        'address'        => [
            'billing'  => trim(implode(', ', array_filter([
                (string)($rawOrder['billing_address'] ?? ''),
                trim(implode(' ', array_filter([(string)($rawOrder['billing_city'] ?? ''), (string)($rawOrder['billing_state'] ?? '')]))),
                (string)($rawOrder['billing_pincode'] ?? ''),
            ]))),
            'shipping' => trim(implode(', ', array_filter([
                (string)($rawOrder['shipping_address'] ?? ''),
                trim(implode(' ', array_filter([(string)($rawOrder['shipping_city'] ?? ''), (string)($rawOrder['shipping_state'] ?? '')]))),
                (string)($rawOrder['shipping_pincode'] ?? ''),
            ]))),
        ],
        'items'          => $parsedItems,
        'items_read_available' => !array_key_exists('items_read_available', $rawOrder) || !empty($rawOrder['items_read_available'])
    ];
}

$order['business_profile'] = CompanyProfileSettings::load(Database::isMockMode() ? null : Database::getConnection(), [
    'name' => getenv('BUSINESS_NAME') ?: '',
    'gstin' => getenv('BUSINESS_GSTIN') ?: '',
    'address' => getenv('BUSINESS_ADDRESS') ?: '',
    'phone' => getenv('BUSINESS_PHONE') ?: '',
    'email' => getenv('BUSINESS_EMAIL') ?: ''
]);

$page_title = "Order Summary " . $order['id'];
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

<!-- Document Actions Bar -->
<div class="dt-doc-actions-bar" style="max-width:860px; margin:0 auto 16px auto; display:flex; justify-content:space-between; align-items:center;">
    <a href="/admin/orders/view.php?id=<?php echo rawurlencode((string)$order['id']); ?>" class="dt-btn dt-btn-pale">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
        <span>Back to Order</span>
    </a>
    <div style="display:flex; gap:8px;">
        <button type="button" class="dt-btn dt-btn-pale" onclick="window.DT_DOCS.downloadPdf('Order Summary', <?php echo htmlspecialchars(json_encode((string)($order['id']), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
            <span>Print / Save as PDF</span>
        </button>
        <button type="button" class="dt-btn dt-btn-gold" onclick="window.DT_DOCS.printDoc()">
            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
            <span>Print Order Summary</span>
        </button>
    </div>
</div>

<!-- Invoice Layout Partial -->
<?php include __DIR__ . '/components/invoice-preview.php'; ?>

<script src="/admin/orders/assets/js/orders.js?v=<?= @filemtime(__DIR__ . '/assets/js/orders.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/documents.js?v=<?= @filemtime(__DIR__ . '/assets/js/documents.js') ?: '3.2.1' ?>"></script>
</body>
</html>
