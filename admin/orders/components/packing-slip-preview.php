<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

$order = is_array($order ?? null) ? $order : [];

/**
 * packing-slip-preview.php — Warehouse Packing Slip Component
 * DT Brand's & Jai Hanuman Tex
 */
$order_id = !empty($order['id']) ? $order['id'] : '—';
$customer = !empty($order['customer']) ? $order['customer'] : 'Not recorded';
$billing_addr = !empty($order['address']['billing']) ? $order['address']['billing'] : 'Billing address not recorded';
$shipping_addr = !empty($order['address']['shipping']) ? $order['address']['shipping'] : 'Shipping address not recorded';
$items = !empty($order['items']) ? $order['items'] : [];
$itemsReadAvailable = !array_key_exists('items_read_available', $order) || !empty($order['items_read_available']);
?>
<div class="dt-doc-container">
    <!-- Clean Executive Packing Slip Header (Logo Removed) -->
    <div class="dt-doc-header" style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #8A681F; padding-bottom:14px; margin-bottom:20px;">
        <div>
            <h1 style="margin:0; font-size:22px; font-weight:800; color:#8A681F; letter-spacing:0.5px; text-transform:uppercase;">PACKING SLIP</h1>
            <div style="margin-top:4px;">
                <span style="font-size:10px; background:#FAF5E8; border:1px solid #D4AF37; color:#8A681F; font-weight:800; padding:2px 8px; border-radius:4px;">ORDER PACKING LIST</span>
            </div>
        </div>
        <div class="dt-doc-meta-box" style="text-align:right; font-size:11.5px;">
            <span>Order ID: <strong style="font-size:13px; color:#181512;"><?php echo $order_id; ?></strong></span>
                <span>Package reference: <strong style="color:#8A681F;">Not recorded</strong></span>
            <span>Order Date: <strong style="color:#181512;"><?= htmlspecialchars((string)($order['date'] ?? 'Not recorded'), ENT_QUOTES, 'UTF-8') ?></strong></span>
        </div>
    </div>

    <!-- 2-Column Grid: Billing Name & Company Only | Shipping Destination -->
    <div class="dt-doc-grid-2" style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:20px;">
        <div class="dt-doc-address-card" style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px 14px; font-size:11.5px; line-height:1.5;">
            <div class="dt-doc-address-title" style="font-size:10px; font-weight:800; text-transform:uppercase; color:#8A681F; margin-bottom:4px; letter-spacing:0.5px;">Billed Customer &amp; Firm:</div>
            <strong style="font-size:14px; color:#181512; display:block;"><?php echo htmlspecialchars($order['customer_name'] ?? $customer); ?></strong>
            <?php if (!empty($order['company_name'])): ?>
            <div style="font-size:12px; color:#475569; margin-top:2px;">
                Firm: <strong style="color:#181512;"><?php echo htmlspecialchars($order['company_name']); ?></strong>
            </div>
            <?php endif; ?>
        </div>
        <div class="dt-doc-address-card" style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px 14px; font-size:11.5px; line-height:1.5;">
            <div class="dt-doc-address-title" style="font-size:10px; font-weight:800; text-transform:uppercase; color:#8A681F; margin-bottom:4px; letter-spacing:0.5px;">Shipping Destination:</div>
            <strong style="font-size:14px; color:#181512; display:block;"><?php echo htmlspecialchars($customer); ?></strong>
            <span style="color:#475569; font-size:12px; line-height:1.4; display:block; margin-top:2px;"><?php echo htmlspecialchars($shipping_addr); ?></span>
            <div style="font-size:11.5px; color:#181512; margin-top:4px; font-weight:700;">
                <span style="color:#8A681F; font-size:10px; font-weight:800; text-transform:uppercase;">Contact No:</span> <?php echo htmlspecialchars($order['phone'] ?? 'Not recorded'); ?>
            </div>
        </div>
    </div>

    <!-- Line Items Table with Real Product Thumbnail Photo & Color Swatch -->
    <table class="dt-doc-table" style="width:100%; border-collapse:collapse; margin-bottom:20px; font-size:11.5px;">
        <thead>
            <tr style="background:#181512; color:#FAF5E8;">
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:left; width:30px;">#</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:left;">Product &amp; Description</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:left;">Variant &amp; Color</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:center;">Order Qty</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:center;">QC Status</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($items)): ?>
            <tr>
                <td colspan="5" style="padding:16px; text-align:center; color:#64748B;"><?php echo $itemsReadAvailable ? 'No order items were recorded.' : 'Order item data could not be read. Retry after the database issue is resolved.'; ?></td>
            </tr>
            <?php else: ?>
            <?php foreach ($items as $idx => $it): ?>
            <tr style="border-bottom:1px solid #E2E8F0;">
                <td style="padding:10px; color:#64748B; vertical-align:middle;"><?php echo ($idx + 1); ?></td>
                <td style="padding:10px; vertical-align:middle;">
                    <div>
                        <strong style="color:#181512; font-size:12.5px; line-height:1.3; display:block;"><?php echo htmlspecialchars($it['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <span style="font-size:10.5px; font-family:monospace; color:#8A681F; font-weight:700;">SKU: <?php echo htmlspecialchars($it['sku'] ?? 'Not recorded', ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                </td>
                <td style="padding:10px; vertical-align:middle;">
                    <span style="font-weight:700; color:#181512; font-size:11px;"><?php echo htmlspecialchars(!empty($it['variant']) ? $it['variant'] : 'Not recorded', ENT_QUOTES, 'UTF-8'); ?></span>
                </td>
                <td style="padding:10px; text-align:center; vertical-align:middle;">
                    <span style="font-weight:800; font-size:14px; color:#181512;"><?php echo (int)($it['qty'] ?? 0); ?></span> <span style="font-size:11px; color:#64748B;"><?php echo (($it['selling_type'] ?? '') === 'full_set') ? 'sets' : 'pcs'; ?></span>
                </td>
                <td style="padding:10px; text-align:center; vertical-align:middle;">
                    <span style="font-size:10px; font-weight:700; color:#64748B;">Not recorded</span>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Footer Verification -->
    <div class="dt-doc-footer" style="border-top:1px solid #E2DFD7; padding-top:12px; font-size:10.5px; color:#64748B; display:flex; justify-content:space-between; align-items:center;">
        <div>
            QC status: <strong style="color:#64748B;">Not recorded</strong>
        </div>
        <div style="text-align:right; font-weight:700; color:#181512;">
            Packing team
        </div>
    </div>
</div>
