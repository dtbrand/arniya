<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * payment-summary.php — Payment Gateway Details Component
 * DT Brand's & Jai Hanuman Tex
 */
$pay_method = !empty($order['payment_method']) ? $order['payment_method'] : 'Not recorded';
$pay_ref = !empty($order['payment_ref']) ? $order['payment_ref'] : 'Not recorded';
$pay_gateway = !empty($order['payment_gateway']) ? $order['payment_gateway'] : 'Not recorded';
$pay_status = !empty($order['payment_status']) ? $order['payment_status'] : 'unknown';
$pay_status_class = preg_replace('/[^a-z0-9_-]/', '-', strtolower((string)$pay_status));
$pay_amount = isset($order['amount']) ? (float)$order['amount'] : null;
?>
<div class="dt-detail-card">
    <div class="dt-detail-card-head">
        <h3 class="dt-detail-card-title">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
            <span>Payment Information</span>
        </h3>
        <span class="dt-pay-badge <?= htmlspecialchars($pay_status_class, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars(strtoupper((string)$pay_status), ENT_QUOTES, 'UTF-8') ?></span>
    </div>
    <div class="dt-detail-card-body" style="font-size:11.5px; display:flex; flex-direction:column; gap:6px;">
        <div style="display:flex; justify-content:space-between;">
            <span style="color:#64748B;">Method:</span>
            <strong style="color:#181512;"><?php echo htmlspecialchars($pay_method); ?></strong>
        </div>
        <div style="display:flex; justify-content:space-between;">
            <span style="color:#64748B;">Transaction Ref:</span>
            <span style="font-family:monospace; font-weight:700; color:#0369A1;"><?php echo htmlspecialchars($pay_ref); ?></span>
        </div>
        <div style="display:flex; justify-content:space-between;">
            <span style="color:#64748B;">Order Total:</span>
            <strong style="color:#181512; font-size:12.5px;">₹<?php echo $pay_amount !== null ? number_format($pay_amount, 2) : 'Not recorded'; ?></strong>
        </div>
        <div style="display:flex; justify-content:space-between;">
            <span style="color:#64748B;">Payment Gateway:</span>
            <span style="color:#475569;"><?php echo htmlspecialchars((string)$pay_gateway, ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
    </div>
</div>
