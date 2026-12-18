<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/** Internal address sheet. This page does not create a carrier label. */
$order_id = trim((string)($order['id'] ?? '')) ?: 'Not recorded';
$customer = trim((string)($order['customer'] ?? '')) ?: 'Not recorded';
$shipping_addr = trim((string)($order['address']['shipping'] ?? '')) ?: 'Shipping address not recorded';
$phone = trim((string)($order['phone'] ?? '')) ?: 'Not recorded';
$tracking_id = trim((string)($order['tracking_id'] ?? ''));
?>
<section class="dt-doc-container" style="max-width:620px;">
    <div style="background:#fff; border:2px solid #181512; border-radius:8px; padding:22px; box-sizing:border-box;">
        <header style="display:flex; justify-content:space-between; gap:16px; align-items:flex-start; border-bottom:2px solid #181512; padding-bottom:12px; margin-bottom:18px;">
            <div>
                <h1 style="margin:0; color:#181512; font-size:20px; font-weight:800;">Shipment Address Sheet</h1>
                <div style="margin-top:4px; color:#64748B; font-size:11px; font-weight:700;">INTERNAL USE • NOT A CARRIER LABEL</div>
            </div>
            <div style="text-align:right; font-size:11px; color:#475569;">Order reference<br><strong style="font:800 14px monospace; color:#181512;"><?php echo htmlspecialchars($order_id, ENT_QUOTES, 'UTF-8'); ?></strong></div>
        </header>

        <div style="border-bottom:1px solid #E2DFD7; padding-bottom:14px;">
            <div style="font-size:10px; font-weight:800; color:#8A681F; letter-spacing:.5px;">DELIVER TO</div>
            <div style="margin-top:5px; color:#181512; font-size:17px; font-weight:800;"><?php echo htmlspecialchars($customer, ENT_QUOTES, 'UTF-8'); ?></div>
            <div style="margin-top:4px; color:#334155; font-size:13px; line-height:1.5;"><?php echo nl2br(htmlspecialchars($shipping_addr, ENT_QUOTES, 'UTF-8')); ?></div>
            <div style="margin-top:6px; color:#475569; font-size:12px;">Contact: <?php echo htmlspecialchars($phone, ENT_QUOTES, 'UTF-8'); ?></div>
        </div>

        <div style="display:flex; justify-content:space-between; gap:12px; padding-top:12px; color:#475569; font-size:11px;">
            <span>Tracking reference: <strong style="font-family:monospace; color:#181512;"><?php echo htmlspecialchars($tracking_id !== '' && $tracking_id !== '-' ? $tracking_id : 'Not recorded', ENT_QUOTES, 'UTF-8'); ?></strong></span>
            <span>Packing details: see order packing slip</span>
        </div>
    </div>
</section>
