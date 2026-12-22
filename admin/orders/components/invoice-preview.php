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
 * invoice-preview.php — Saved order financial summary component (not a tax invoice)
 * DT Brand's & Jai Hanuman Tex
 */
$order_id = trim((string)($order['id'] ?? '')) ?: 'Not recorded';
$inv_date = trim((string)($order['date'] ?? '')) ?: 'Not recorded';
$customer = !empty($order['customer']) ? $order['customer'] : 'Not recorded';
$billing_name = !empty($order['billing_name']) ? $order['billing_name'] : $customer;
$billing_addr = !empty($order['address']['billing']) ? $order['address']['billing'] : 'Billing address not recorded';
$shipping_addr = !empty($order['address']['shipping']) ? $order['address']['shipping'] : 'Shipping address not recorded';
$items = !empty($order['items']) ? $order['items'] : [];
$businessProfile = is_array($order['business_profile'] ?? null) ? $order['business_profile'] : [];
$businessLegalName = trim((string)($businessProfile['legal_name'] ?? '')) ?: 'Not recorded';
$businessGstin = trim((string)($businessProfile['gstin'] ?? '')) ?: 'Not recorded';
$businessAddress = trim((string)($businessProfile['address'] ?? '')) ?: 'Not recorded';
$businessPhone = trim((string)($businessProfile['phone'] ?? '')) ?: 'Not recorded';
$businessEmail = trim((string)($businessProfile['email'] ?? '')) ?: 'Not recorded';
$itemsReadAvailable = !array_key_exists('items_read_available', $order) || !empty($order['items_read_available']);
$subtotal = isset($order['amount']) && is_numeric($order['amount']) ? (float)$order['amount'] : null;
$discount = array_key_exists('discount', $order) ? $order['discount'] : null;
$tax_gst = array_key_exists('gst_amount', $order) ? $order['gst_amount'] : null;
$gst_rate = array_key_exists('gst_rate', $order) ? $order['gst_rate'] : null;
$shipping_fee = array_key_exists('shipping_fee', $order) ? $order['shipping_fee'] : null;
$payment_fee = array_key_exists('payment_fee', $order) ? $order['payment_fee'] : null;
$grand_total = isset($order['total_amount']) && is_numeric($order['total_amount']) ? (float)$order['total_amount'] : null;
?>
<div class="dt-doc-container">
    <!-- Letterhead Header with Real Brand Logo -->
    <div class="dt-doc-header" style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #8A681F; padding-bottom:16px; margin-bottom:20px;">
        <div style="display:flex; align-items:center; gap:16px;">
            <img src="/assets/images/logo.png" onerror="this.onerror=null; this.src='/assets/images/logo.png';" alt="DT Brand's Logo" style="height:54px; width:auto; max-width:180px; object-fit:contain; display:block; flex-shrink:0;">
            <div>
                <h2 class="dt-doc-brand-title" style="margin:0; font-size:20px; font-weight:800; color:#181512; letter-spacing:-0.02em; line-height:1.2;">DT BRAND'S &amp; JAI HANUMAN TEX</h2>
                <div class="dt-doc-brand-subtitle" style="font-size:11px; color:#64748B; margin-top:3px; line-height:1.35;">
                    DT Brand's &amp; Jai Hanuman Tex<br>
                    Legal entity: <strong><?= htmlspecialchars($businessLegalName, ENT_QUOTES, 'UTF-8') ?></strong><br>
                    GSTIN: <strong><?= htmlspecialchars($businessGstin, ENT_QUOTES, 'UTF-8') ?></strong>
                    <?php if ($businessAddress !== 'Not recorded'): ?><br>Registered address: <?= nl2br(htmlspecialchars($businessAddress, ENT_QUOTES, 'UTF-8')) ?><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="dt-doc-meta-box">
            <span class="dt-doc-meta-title" style="font-size:17px; font-weight:800; color:#8A681F; letter-spacing:0.5px;">ORDER SUMMARY</span>
            <div><span style="font-size:9.5px; background:#FEF3C7; border:1px solid #D4AF37; color:#705114; font-weight:800; padding:1px 6px; border-radius:4px;">NOT A TAX INVOICE</span></div>
            <span style="margin-top:2px;">Invoice reference: <strong>Not assigned</strong></span>
            <span>Order ID: <strong><?php echo htmlspecialchars($order_id, ENT_QUOTES, 'UTF-8'); ?></strong></span>
            <span>Date: <strong><?= htmlspecialchars($inv_date, ENT_QUOTES, 'UTF-8') ?></strong></span>
        </div>
    </div>

    <!-- 2-Column Address Cards -->
    <div class="dt-doc-grid-2" style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:20px;">
        <div class="dt-doc-address-card" style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px 14px; font-size:11.5px; line-height:1.5;">
            <div class="dt-doc-address-title" style="font-size:10px; font-weight:800; text-transform:uppercase; color:#8A681F; margin-bottom:4px;">Customer:</div>
            <strong style="font-size:13px; color:#181512;"><?php echo htmlspecialchars($billing_name, ENT_QUOTES, 'UTF-8'); ?></strong><br>
            <?php echo nl2br(htmlspecialchars($billing_addr)); ?>
        </div>
        <div class="dt-doc-address-card" style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px 14px; font-size:11.5px; line-height:1.5;">
            <div class="dt-doc-address-title" style="font-size:10px; font-weight:800; text-transform:uppercase; color:#8A681F; margin-bottom:4px;">Saved Shipping Address:</div>
            <strong style="font-size:13px; color:#181512;"><?php echo htmlspecialchars($customer); ?></strong><br>
            <?php echo nl2br(htmlspecialchars($shipping_addr)); ?>
        </div>
    </div>

    <!-- Items Table -->
    <table class="dt-doc-table" style="width:100%; border-collapse:collapse; margin-bottom:16px; font-size:11.5px;">
        <thead>
            <tr style="background:#181512; color:#FAF5E8;">
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:left;">#</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:left;">Item Description</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:center;">HSN Code</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:center;">Qty</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:right;">Rate (₹)</th>
                <th style="padding:8px 10px; font-size:10.5px; text-transform:uppercase; text-align:right;">Amount (₹)</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($items)): ?>
            <tr>
                <td colspan="6" style="padding:16px; text-align:center; color:#64748B;"><?php echo $itemsReadAvailable ? 'No order items were recorded.' : 'Order item data could not be read. Retry after the database issue is resolved.'; ?></td>
            </tr>
            <?php else: ?>
            <?php foreach ($items as $idx => $it): ?>
            <tr style="border-bottom:1px solid #E2E8F0;">
                <td style="padding:10px; color:#64748B; vertical-align:middle;"><?php echo ($idx + 1); ?></td>
                <td style="padding:10px; vertical-align:middle;">
                    <div style="display:flex; align-items:center; gap:12px;">
                        <img src="<?= htmlspecialchars((string)($it['image'] ?? '/assets/images/no-image.svg'), ENT_QUOTES, 'UTF-8') ?>" onerror="this.onerror=null; this.src='/assets/images/no-image.svg';" alt="Product Photo" style="width:42px; height:42px; border-radius:6px; object-fit:cover; border:1px solid #E2DFD7; background:#FAF8F4; flex-shrink:0;">
                        <div>
                            <strong style="color:#181512; font-size:12.5px; line-height:1.3; display:block;"><?php echo htmlspecialchars($it['name']); ?></strong>
                            <div style="display:flex; align-items:center; gap:8px; margin-top:2px;">
                                <span style="font-size:10px; color:#8A681F; font-weight:700; font-family:monospace;">SKU: <?php echo htmlspecialchars($it['sku'] ?? 'Not recorded'); ?></span>
                                <?php if (!empty($it['variant'])): ?>
                                <span style="display:inline-flex; align-items:center; gap:4px; font-size:10px; color:#475569; background:#FAF8F4; padding:1px 6px; border-radius:4px; border:1px solid #E2DFD7;">
                                    <span><?php echo htmlspecialchars($it['variant']); ?></span>
                                </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </td>
                <td style="padding:10px; text-align:center; font-family:monospace; color:#475569; vertical-align:middle;">Not recorded</td>
                <td style="padding:10px; text-align:center; font-weight:800; font-size:12px; vertical-align:middle;"><?php echo isset($it['qty']) && is_numeric($it['qty']) ? (int)$it['qty'] . (($it['selling_type'] ?? '') === 'full_set' ? ' sets' : ' pcs') : 'Not recorded'; ?></td>
                <td style="padding:10px; text-align:right; font-weight:600; vertical-align:middle;">₹<?php echo isset($it['price']) && is_numeric($it['price']) ? number_format((float)$it['price'], 2) : 'Not recorded'; ?><?php if (($it['selling_type'] ?? '') === 'full_set' && isset($it['price']) && is_numeric($it['price'])): ?><span style="font-size:9px; color:#64748B;"> / set</span><?php endif; ?></td>
                <td style="padding:10px; text-align:right; font-weight:800; color:#181512; vertical-align:middle;">₹<?php echo isset($it['line_total']) && is_numeric($it['line_total']) ? number_format((float)$it['line_total'], 2) : 'Not recorded'; ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Payment Strip & Totals Grid -->
    <div style="display:grid; grid-template-columns:1fr auto; gap:20px; align-items:start; margin-bottom:20px;">
        <div style="background:#FAF8F4; border:1px solid #E2DFD7; border-radius:6px; padding:12px 14px; font-size:11px; line-height:1.5;">
            <div style="font-size:10px; font-weight:800; text-transform:uppercase; color:#8A681F; margin-bottom:3px;">Settlement &amp; Bank Clearance:</div>
            <strong>Payment Mode:</strong> <?php echo htmlspecialchars($order['payment_method'] ?? 'Not recorded'); ?><br>
            <strong>Payment Reference:</strong> <?php echo htmlspecialchars($order['payment_ref'] ?? 'Not recorded'); ?><br>
            <strong>Payment Status:</strong> <span style="color:<?php echo (($order['payment_status'] ?? '') === 'paid') ? '#15803D' : '#64748B'; ?>; font-weight:800;"><?php echo strtoupper(htmlspecialchars($order['payment_status'] ?? 'Not recorded')); ?></span>
        </div>

        <div class="dt-doc-totals-wrap" style="min-width:280px;">
            <table class="dt-doc-totals" style="width:100%; border-collapse:collapse; font-size:11.5px;">
                <tr>
                    <td style="padding:4px 8px; color:#64748B;">Item Subtotal:</td>
                    <td style="padding:4px 8px; text-align:right; font-weight:700;">₹<?php echo $subtotal === null ? 'Not recorded' : number_format($subtotal, 2); ?></td>
                </tr>
                <tr>
                    <td style="padding:4px 8px; color:#64748B;">Saved Discount:</td>
                    <td style="padding:4px 8px; text-align:right; color:#15803D;"><?php echo $discount === null ? 'Not recorded' : '−₹' . number_format((float)$discount, 2); ?></td>
                </tr>
                <tr>
                    <td style="padding:4px 8px; color:#64748B;">GST (saved order amount):</td>
                    <td style="padding:4px 8px; text-align:right; color:#181512;">₹<?php echo $tax_gst === null ? 'Not recorded' : number_format((float)$tax_gst, 2); ?></td>
                </tr>
                <tr>
                    <td style="padding:4px 8px; color:#64748B;">GST Rate:</td>
                    <td style="padding:4px 8px; text-align:right; color:#181512;"><?php echo $gst_rate === null ? 'Not recorded' : number_format((float)$gst_rate, 2) . '%'; ?></td>
                </tr>
                <tr>
                    <td style="padding:4px 8px; color:#64748B;">Shipping Fee:</td>
                    <td style="padding:4px 8px; text-align:right; color:#181512;"><?php echo $shipping_fee === null ? 'Not recorded' : '₹' . number_format((float)$shipping_fee, 2); ?></td>
                </tr>
                <tr>
                    <td style="padding:4px 8px; color:#64748B;">Payment Handling Fee:</td>
                    <td style="padding:4px 8px; text-align:right; color:#181512;"><?php echo $payment_fee === null ? 'Not recorded' : '₹' . number_format((float)$payment_fee, 2); ?></td>
                </tr>
                <tr class="total-row" style="background:#FAF5E8; border-top:2px solid #8A681F; border-bottom:2px solid #8A681F;">
                    <td style="padding:8px; font-weight:800; font-size:13px; color:#181512;">Grand Total:</td>
                    <td style="padding:8px; text-align:right; font-weight:800; font-size:15px; color:#8A681F;"><?php echo $grand_total === null ? 'Not recorded' : '₹' . number_format($grand_total, 2); ?></td>
                </tr>
            </table>
        </div>
    </div>

    <!-- Authorized Signatory Stamp Footer -->
    <div class="dt-doc-footer" style="border-top:1px solid #E2DFD7; padding-top:12px; font-size:10px; color:#64748B; display:flex; justify-content:space-between; align-items:center;">
        <div>
            This is a computer-generated order summary from DT Brand's &amp; Jai Hanuman Tex; it is not a tax invoice.<br>
            Support: <?= htmlspecialchars($businessEmail, ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars($businessPhone, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div style="text-align:right; font-weight:700; color:#181512;">
            Authorized Accounting Signatory<br>
            <span style="font-weight:400; font-size:9px; color:#8A681F;">Authorized signatory</span>
        </div>
    </div>
</div>
