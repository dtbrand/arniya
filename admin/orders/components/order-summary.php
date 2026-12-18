<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * order-summary.php — Financial Pricing Summary Component
 * DT Brand's & Jai Hanuman Tex
 */
$subtotal = isset($order['subtotal']) ? (float)$order['subtotal'] : null;
$discount = isset($order['discount']) ? (float)$order['discount'] : null;
$tax_gst = isset($order['gst_amount']) ? (float)$order['gst_amount'] : null;
$shipping_cost = isset($order['shipping_fee']) ? (float)$order['shipping_fee'] : null;
$payment_fee = isset($order['payment_fee']) ? (float)$order['payment_fee'] : null;
$grand_total = isset($order['amount']) ? (float)$order['amount'] : null;
$paymentState = !empty($order['payment_status']) ? (string)$order['payment_status'] : 'unknown';
$formatSummaryAmount = static fn($value): string => $value === null ? 'Not recorded' : number_format((float)$value, 2);
?>
<div class="dt-detail-card">
    <div class="dt-detail-card-head">
        <h3 class="dt-detail-card-title">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
            <span>Payment &amp; Financial Summary</span>
        </h3>
        <span class="dt-pay-badge <?= htmlspecialchars(preg_replace('/[^a-z0-9_-]/', '-', strtolower($paymentState)), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(strtoupper($paymentState), ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <div class="dt-detail-card-body" style="padding:10px 16px;">
        <table class="dt-summary-table" style="width:100%;">
            <tr>
                <td class="dt-sum-label">Item Subtotal</td>
                <td class="dt-sum-val">
                    <div style="display:flex; align-items:center; justify-content:flex-end; gap:2px;">
                        <svg class="dt-rupee-svg" viewBox="0 0 24 24" width="11" height="11"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        <span><?php echo $formatSummaryAmount($subtotal); ?></span>
                    </div>
                </td>
            </tr>
            <tr>
                <td class="dt-sum-label">Saved Discount</td>
                <td class="dt-sum-val" style="color:#15803D;">
                    <div style="display:flex; align-items:center; justify-content:flex-end; gap:2px;">
                        <span>-</span>
                        <svg class="dt-rupee-svg" viewBox="0 0 24 24" width="11" height="11"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        <span><?php echo $formatSummaryAmount($discount); ?></span>
                    </div>
                </td>
            </tr>
            <tr>
                <td class="dt-sum-label">Saved GST</td>
                <td class="dt-sum-val">
                    <div style="display:flex; align-items:center; justify-content:flex-end; gap:2px;">
                        <span>+</span>
                        <svg class="dt-rupee-svg" viewBox="0 0 24 24" width="11" height="11"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        <span><?php echo $formatSummaryAmount($tax_gst); ?></span>
                    </div>
                </td>
            </tr>
            <tr>
                <td class="dt-sum-label">Saved Shipping Fee</td>
                <td class="dt-sum-val" style="font-weight:700;">
                    <div style="display:flex; align-items:center; justify-content:flex-end; gap:2px;">
                        <svg class="dt-rupee-svg" viewBox="0 0 24 24" width="11" height="11"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        <span><?php echo $formatSummaryAmount($shipping_cost); ?></span>
                    </div>
                </td>
            </tr>
            <tr>
                <td class="dt-sum-label">Payment Handling Fee</td>
                <td class="dt-sum-val">
                    <div style="display:flex; align-items:center; justify-content:flex-end; gap:2px;">
                        <svg class="dt-rupee-svg" viewBox="0 0 24 24" width="11" height="11"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        <span><?php echo $formatSummaryAmount($payment_fee); ?></span>
                    </div>
                </td>
            </tr>
            <tr class="dt-sum-total" style="border-top:1px solid #E2DFD7; font-weight:800; font-size:13px; color:#181512;">
                <td class="dt-sum-label" style="padding-top:8px;">Grand Total Valuation</td>
                <td class="dt-sum-val" style="padding-top:8px; color:#8A681F;">
                    <div style="display:flex; align-items:center; justify-content:flex-end; gap:2px;">
                        <svg class="dt-rupee-svg" viewBox="0 0 24 24" width="13" height="13"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        <span><?php echo $formatSummaryAmount($grand_total); ?></span>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</div>
