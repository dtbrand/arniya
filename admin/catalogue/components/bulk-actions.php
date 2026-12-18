<?php
/* Require the admin guard before handling catalogue data. */
$__dtg = __DIR__ . '/../../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * bulk-actions.php — Catalogue Bulk Actions Processing Component
 * DT Brand's & Jai Hanuman Tex
 */
?>
<div class="dt-cat-card" style="padding:14px; background:#FAF5E8; border:1px solid #D4AF37;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px;">
        <div style="font-size:12px; font-weight:700; color:#8A681F; display:flex; align-items:center; gap:6px;">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
            <span>Run an operation on the checked category rows below.</span>
        </div>
        <div style="display:flex; gap:6px;">
            <button type="button" class="dt-btn-action-sm pale-gold" onclick="window.DT_CATALOGUE.applyBulkAction('activate', 'cat-row-chk')">Bulk Activate</button>
            <button type="button" class="dt-btn-action-sm pale-gold" onclick="window.DT_CATALOGUE.applyBulkAction('deactivate', 'cat-row-chk')">Bulk Deactivate</button>
            <button type="button" class="dt-btn-action-sm danger" onclick="window.DT_CATALOGUE.applyBulkAction('delete', 'cat-row-chk')">Delete Selected</button>
        </div>
    </div>
</div>
