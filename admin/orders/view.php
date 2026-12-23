<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * view.php — Premium Single Order Details Page
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/OrderManager.php';

use DTBrand\Database;
use DTBrand\OrderManager;

$rawOrderId = $_GET['id'] ?? null;
$rawDbOrderId = $_GET['db_id'] ?? null;
if ($rawOrderId !== null && !is_string($rawOrderId)) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Invalid order ID. Open an order from the list.');
}
$dbOrderId = '';
if ($rawDbOrderId !== null) {
    if (!is_string($rawDbOrderId) || !preg_match('/^[1-9][0-9]{0,17}$/D', $rawDbOrderId)) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Invalid database order ID. Open an order from the list.');
    }
    $dbOrderId = $rawDbOrderId;
}
$order_id = is_string($rawOrderId) ? trim($rawOrderId) : '';
$order = null;
$dt_order_error = '';

if ($order_id === '' && $dbOrderId === '') {
    $dt_order_error = 'No order was requested. Open an order from the list.';
}

$pdo = Database::getConnection();
if (($order_id !== '' || $dbOrderId !== '') && ($pdo === null || Database::isMockMode())) {
    $dt_order_error = 'The database is not reachable, so this order cannot be loaded.';
}

if (($order_id !== '' || $dbOrderId !== '') && $dt_order_error === '') {
    try {
        if ($dbOrderId !== '') {
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
            $stmt->execute([(int)$dbOrderId]);
            $dbOrder = $stmt->fetch(\PDO::FETCH_ASSOC);
        } else {
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = ? LIMIT 1');
            $stmt->execute([$order_id]);
            $dbOrder = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$dbOrder && ctype_digit($order_id)) {
                $numericId = ltrim($order_id, '0');
                $numericId = $numericId === '' ? '0' : $numericId;
                if (strlen($numericId) <= 18) {
                    $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
                    $stmt->execute([(int)$numericId]);
                    $dbOrder = $stmt->fetch(\PDO::FETCH_ASSOC);
                }
            }
        }

        if (!$dbOrder) {
            $requestedOrderIdentifier = $dbOrderId !== '' ? $dbOrderId : $order_id;
            $dt_order_error = 'Order "' . $requestedOrderIdentifier . '" does not exist.';
        } else {
            // Real line items. This page used to read a non-existent
            // orders.items_json column, so $parsedItems was always empty and every
            // order — however large — displayed one invented line,
            // "Royal Heritage Silk Saree / DT-SR-001", priced at the order total.
            $itemRows = [];
            $itemsReadAvailable = true;
            try {
                $iStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
                $iStmt->execute([(int)$dbOrder['id']]);
                $itemRows = $iStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $ie) {
                $itemRows = [];
                $itemsReadAvailable = false;
            }

            // DT_MARK_ORDER_ITEMS
            $parsedItems = [];
            foreach ($itemRows as $ir) {
                $variantBits = array_filter([
                    trim((string)($ir['variant_color'] ?? '')),
                    trim((string)($ir['variant_size'] ?? '')),
                ], static fn($v) => $v !== '');

                $parsedItems[] = [
                    'name'    => (string)($ir['product_title'] ?? ''),
                    'sku'     => (string)($ir['sku'] ?? ''),
                    // Blank when the shopper chose nothing, instead of the old
                    // invented "Standard 5.5m + Blouse".
                    'variant' => implode(' / ', $variantBits),
                    'qty'     => (int)($ir['quantity'] ?? 0),
                    'price'   => (float)($ir['unit_price'] ?? 0),
                    'total'   => (float)($ir['total_price'] ?? 0),
                    'selling_type' => (string)($ir['selling_type'] ?? 'single_piece'),
                    'product_id' => (int)($ir['product_id'] ?? 0),
                    'img'     => '',
                ];
            }

            // Product photos come from the catalogue, so a line shows the real
            // saree or the placeholder - never another product's picture.
            $prodIds = array_values(array_filter(array_map(static fn($i) => $i['product_id'], $parsedItems)));
            if (!empty($prodIds)) {
                try {
                    $ph = implode(',', array_fill(0, count($prodIds), '?'));
                    $pStmt = $pdo->prepare("SELECT id, primary_image FROM products WHERE id IN ({$ph})");
                    $pStmt->execute($prodIds);
                    $imgMap = [];
                    foreach ($pStmt->fetchAll(\PDO::FETCH_ASSOC) as $pr) {
                        $imgMap[(int)$pr['id']] = (string)($pr['primary_image'] ?? '');
                    }
                    foreach ($parsedItems as $k => $pi) {
                        $found = $imgMap[$pi['product_id']] ?? '';
                        $parsedItems[$k]['img'] = $found !== '' ? $found : '/assets/images/no-image.svg';
                    }
                } catch (\Exception $pe) {}
            }

            // DT_MARK_ORDER_ARRAY
            // Every value below is either stored on the row or left empty. The
            // page used to manufacture a phone number, an email, a payment
            // reference (TXN-<md5>), a tracking id (DLV-<md5>), a shipping method
            // and a Surat address for orders that had none of those.
            $custEmail = '';
            if (!empty($dbOrder['customer_id'])) {
                try {
                    $eStmt = $pdo->prepare("SELECT email FROM customers WHERE id = ? LIMIT 1");
                    $eStmt->execute([(int)$dbOrder['customer_id']]);
                    $custEmail = (string)($eStmt->fetchColumn() ?: '');
                } catch (\Exception $ee) {}
            }

            $order = [
                'id' => (string)($dbOrder['order_number'] ?: ('DTB-' . str_pad((string)$dbOrder['id'], 6, '0', STR_PAD_LEFT))),
                'db_id' => (int)$dbOrder['id'],
                'date' => !empty($dbOrder['created_at']) ? date('d M Y, h:i A', strtotime($dbOrder['created_at'])) : '',
                'customer' => (string)($dbOrder['customer_name'] ?? ''),
                'customer_type' => ucfirst((string)($dbOrder['channel'] ?? 'retail')) . ' order',
                'channel' => (string)($dbOrder['channel'] ?? ''),
                'phone' => (string)($dbOrder['customer_phone'] ?? ''),
                'email' => $custEmail,
                'status' => strtolower(trim((string)($dbOrder['fulfillment_status'] ?? ''))) ?: strtolower(trim((string)($dbOrder['order_status'] ?? 'processing'))),
                'amount' => isset($dbOrder['total_amount']) && is_numeric($dbOrder['total_amount']) ? (float)$dbOrder['total_amount'] : null,
                'subtotal' => isset($dbOrder['subtotal']) && is_numeric($dbOrder['subtotal']) ? (float)$dbOrder['subtotal'] : null,
                'discount' => isset($dbOrder['discount']) && is_numeric($dbOrder['discount']) ? (float)$dbOrder['discount'] : null,
                'gst_rate' => isset($dbOrder['gst_rate']) && is_numeric($dbOrder['gst_rate']) ? (float)$dbOrder['gst_rate'] : null,
                'gst_amount' => isset($dbOrder['gst_amount']) && is_numeric($dbOrder['gst_amount']) ? (float)$dbOrder['gst_amount'] : null,
                'shipping_fee' => isset($dbOrder['shipping_fee']) && is_numeric($dbOrder['shipping_fee']) ? (float)$dbOrder['shipping_fee'] : null,
                'payment_fee' => isset($dbOrder['payment_fee']) && is_numeric($dbOrder['payment_fee']) ? (float)$dbOrder['payment_fee'] : null,
                'payment_method' => strtoupper((string)($dbOrder['payment_method'] ?? '')),
                'payment_status' => strtolower((string)($dbOrder['payment_status'] ?? '')),
                'payment_ref' => (string)($dbOrder['gateway_payment_id'] ?? ''),
                'payment_gateway' => (string)($dbOrder['payment_gateway'] ?? ''),
                'shipping_method' => '',
                'carrier' => (string)($dbOrder['courier_name'] ?? ''),
                'tracking_id' => (string)($dbOrder['tracking_number'] ?? ''),
                'notes' => (string)($dbOrder['notes'] ?? ''),
                'items_count' => count($parsedItems),
                'shipping_city' => (string)($dbOrder['shipping_city'] ?? ''),
                'shipping_state' => (string)($dbOrder['shipping_state'] ?? ''),
                'shipping_pincode' => (string)($dbOrder['shipping_pincode'] ?? ''),
                'billing_name' => (string)($dbOrder['billing_name'] ?? ''),
                'gstin' => (string)($dbOrder['billing_gstin'] ?? ''),
                'billing_city' => (string)($dbOrder['billing_city'] ?? ''),
                'billing_state' => (string)($dbOrder['billing_state'] ?? ''),
                'billing_pincode' => (string)($dbOrder['billing_pincode'] ?? ''),
                'address' => [
                    'billing' => trim(implode(', ', array_filter([
                        (string)($dbOrder['billing_address'] ?? ''),
                        trim(implode(' ', array_filter([(string)($dbOrder['billing_city'] ?? ''), (string)($dbOrder['billing_state'] ?? '')]))),
                        (string)($dbOrder['billing_pincode'] ?? ''),
                    ]))),
                    'shipping' => trim(implode(', ', array_filter([
                        (string)($dbOrder['shipping_address'] ?? ''),
                        trim(implode(' ', array_filter([(string)($dbOrder['shipping_city'] ?? ''), (string)($dbOrder['shipping_state'] ?? '')]))),
                        (string)($dbOrder['shipping_pincode'] ?? ''),
                    ]))),
                ],
                'items' => $parsedItems,
                'items_read_available' => $itemsReadAvailable,
            ];

            $order['history'] = [];
            try {
                $historyStmt = $pdo->prepare('SELECT previous_status, new_status, comment, updated_by, created_at FROM order_status_history WHERE order_id = ? ORDER BY id ASC');
                $historyStmt->execute([(int)$dbOrder['id']]);
                $order['history'] = $historyStmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            } catch (\Throwable $historyError) {
                // Older installations may not have the optional status history table.
                $order['history_unavailable'] = true;
                error_log('Order status history unavailable for order #' . (int)$dbOrder['id'] . ': ' . $historyError->getMessage());
            }
        }
    } catch (\Exception $e) {
        $dt_order_error = 'This order could not be read: ' . $e->getMessage();
    }
}

if (is_array($order) && in_array($order['status'], ['', 'new'], true)) {
    $order['status'] = 'pending';
}

// A missing order says so. It used to fall through to a fabricated 15-piece
// Rs.54,900 "Wholesale Consignee (Surat Depot)" order, so a mistyped id looked
// like a real consignment.
if (!$order) {
    $dbDown = ($pdo === null || Database::isMockMode());
    http_response_code($dbDown ? 503 : 404);
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Order not found</title>';
    echo '<link rel="stylesheet" href="/admin/assets/css/admin.css"></head><body>';
    echo '<div style="max-width:560px;margin:80px auto;padding:28px;border:1.5px solid #D4AF37;border-radius:10px;font-family:system-ui,sans-serif;">';
    echo '<h1 style="font-size:20px;margin:0 0 10px;">Order not found</h1>';
    echo '<p style="color:#646970;">' . htmlspecialchars($dt_order_error ?: 'This order could not be loaded.') . '</p>';
    echo '<p><a href="/admin/orders/index.php">Back to orders</a></p>';
    echo '</div></body></html>';
    exit;
}

$viewOrderId = (int)($order['db_id'] ?? 0);
$viewOrderReference = (string)($order['id'] ?? $viewOrderId);
$viewOrderStatus = (string)($order['status'] ?? 'processing');
$viewOrderStatusClass = preg_replace('/[^a-z0-9_-]/', '-', strtolower($viewOrderStatus));
$page_title = "Order " . $viewOrderReference;
$active_nav = "orders";
$active_subnav = "";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/orders.css?v=<?= @filemtime(__DIR__ . '/assets/css/orders.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/order-view.css?v=<?= @filemtime(__DIR__ . '/assets/css/order-view.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/order-status.css?v=<?= @filemtime(__DIR__ . '/assets/css/order-status.css') ?: '3.2.1' ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 14px 18px; width: 100%; max-width: 100%; box-sizing: border-box;">
            
            <div class="dt-orders-container">
                <!-- Page Top Action Bar -->
                <div class="dt-orders-head">
                    <div class="dt-orders-title-group">
                        <div style="display:flex; align-items:center; gap:8px;">
                            <a href="/admin/orders/index.php" style="color:#64748B; text-decoration:none; font-size:12px; font-weight:700;"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right:4px;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>Orders</a>
                            <span style="color:#CBD5E1;">/</span>
                            <h1 class="dt-orders-title" style="margin:0; font-size:18px;">
                                <span>Order #<?= htmlspecialchars($viewOrderReference, ENT_QUOTES, 'UTF-8') ?></span>
                            </h1>
                            <span id="viewPageStatusBadge" data-order-id="<?= $viewOrderId ?>" class="dt-status-badge <?= htmlspecialchars($viewOrderStatusClass, ENT_QUOTES, 'UTF-8') ?>">
                                <span class="dt-status-dot"></span>
                                <span><?= htmlspecialchars(str_replace('_', ' ', $viewOrderStatus), ENT_QUOTES, 'UTF-8') ?></span>
                            </span>
                        </div>
                        <p class="dt-orders-subtitle">Placed on <?= htmlspecialchars((string)($order['date'] ?? 'Not recorded'), ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars(trim((string)($order['channel'] ?? '')) !== '' ? ucfirst((string)$order['channel']) . ' channel' : 'Channel not recorded', ENT_QUOTES, 'UTF-8') ?></p>
                    </div>

                    <div class="dt-orders-actions">
                        <a href="/admin/orders/invoice.php?id=<?= rawurlencode($viewOrderReference) ?>" class="dt-btn dt-btn-pale">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                            <span>Order Summary</span>
                        </a>
                        <a href="/admin/orders/packing-slip.php?id=<?= rawurlencode($viewOrderReference) ?>" class="dt-btn dt-btn-pale">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                            <span>Packing Slip</span>
                        </a>
                        <button type="button" class="dt-btn dt-btn-gold" onclick="window.DT_ORDER_STATUS.openStatusModal(<?php echo htmlspecialchars(json_encode((string)($order['id']), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($order['status']), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path></svg>
                            <span>Update Status</span>
                        </button>
                    </div>
                </div>

                <!-- Visual Order Fulfillment Stepper -->
                <?php include __DIR__ . '/components/order-status-timeline.php'; ?>

                <!-- 2-Column Responsive Order Grid -->
                <div class="dt-view-grid">
                    <!-- Left Column: Line Items, Addresses, Notes -->
                    <div>
                        <?php include __DIR__ . '/components/order-items.php'; ?>
                        <?php include __DIR__ . '/components/order-address.php'; ?>
                        <?php include __DIR__ . '/components/order-notes.php'; ?>
                        <?php include __DIR__ . '/components/order-activity.php'; ?>
                    </div>

                    <!-- Right Column: Financial Summary, Customer Profile, Payment & Shipping -->
                    <div>
                        <?php include __DIR__ . '/components/order-summary.php'; ?>
                        <?php include __DIR__ . '/components/customer-summary.php'; ?>
                        <?php include __DIR__ . '/components/shipping-summary.php'; ?>
                        <?php include __DIR__ . '/components/payment-summary.php'; ?>
                    </div>
                </div>
            </div>

            <!-- Modals -->
            <?php include __DIR__ . '/components/order-actions.php'; ?>
            <?php include __DIR__ . '/components/refund-panel.php'; ?>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script type="application/json" id="admOrderData"><?php echo json_encode($order, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?></script>
<script>window.currentOrder = JSON.parse(document.getElementById("admOrderData").textContent);</script>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/orders.js?v=<?= @filemtime(__DIR__ . '/assets/js/orders.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/order-view.js?v=<?= @filemtime(__DIR__ . '/assets/js/order-view.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/order-status.js?v=<?= @filemtime(__DIR__ . '/assets/js/order-status.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/refunds.js?v=<?= @filemtime(__DIR__ . '/assets/js/refunds.js') ?: '3.2.1' ?>"></script>
</body>
</html>
