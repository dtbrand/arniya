<?php
/* Require the admin guard before handling product data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;
/**
 * product-activity.php — Saved product timestamps
 */
?>
<div class="dt-form-section">
    <div class="dt-form-sec-head">
        <h3 class="dt-form-sec-title" style="display:flex; align-items:center; gap:8px;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            <span>Product Record</span>
        </h3>
    </div>
    <div class="dt-form-sec-body">
        <?php
        $recordDates = array_filter([
            'Created' => $product['created_at'] ?? null,
            'Last updated' => $product['updated_at'] ?? null,
        ]);
        if (!$recordDates): ?>
            <p>No saved timestamps are available for this product.</p>
        <?php else: ?>
            <dl class="dt-timeline">
                <?php foreach ($recordDates as $label => $date): ?>
                    <dt><?= $label ?></dt>
                    <dd><?= htmlspecialchars((string)$date, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></dd>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </div>
</div>
