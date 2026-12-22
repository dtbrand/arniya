<?php
/* Require the admin guard before handling inventory requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * adjustment.php - DT Brand's Admin Inventory Stock Reconciliation
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/components/variant-data.php';
require_once __DIR__ . '/components/catalog-read.php';

$page_title = "Inventory Stock Reconciliation";
$active_nav = "inventory";
$active_subnav = "adjustment";
$inventoryCatalog = dt_inventory_read_catalog();
$inventoryAvailable = $inventoryCatalog['available'];
$products = $inventoryCatalog['products'];
$inventoryWritable = $inventoryAvailable && $products !== [];
$initialIdempotencyKey = bin2hex(random_bytes(32));
$requestedProductId = filter_var($_GET['product_id'] ?? 0, FILTER_VALIDATE_INT);
$requestedProductId = ($requestedProductId !== false && $requestedProductId > 0) ? $requestedProductId : 0;
$rawRequestedVariantId = $_GET['variant_id'] ?? '';
$requestedVariantId = is_string($rawRequestedVariantId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawRequestedVariantId)
    ? $rawRequestedVariantId : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory Stock Reconciliation - DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <style>
        .dt-stock-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }
        @media (max-width: 768px) {
            .dt-stock-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:8px; margin:0;">
                        <span>Inventory Stock Reconciliation</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;">Stock Reconciliation</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Record a verified correction to one variant or the product-level balance. Enter the observed discrepancy and an audit reason; the authenticated admin is recorded in the ledger.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px;">
                    <a href="/admin/inventory/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Inventory Depot</span>
                    </a>
                </div>
            </div>

            <!-- Submodule Navigation -->
            <?php include_once __DIR__ . '/components/nav.php'; ?>

            <?php if (!$inventoryAvailable): ?>
                <div role="alert" style="margin:0 0 16px;padding:12px 16px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">Live product stock could not be fully verified. Reconciliation is disabled until the database returns a complete product list.</div>
            <?php elseif ($products === []): ?>
                <div role="status" style="margin:0 0 16px;padding:12px 16px;border:1px solid #CBD5E1;border-radius:10px;background:#F8FAFC;color:#334155;font-weight:600;">No products are saved yet, so stock cannot be reconciled.</div>
            <?php endif; ?>

            <!-- Adjustment Entry Form Card -->
            <div class="adm-card" style="max-width:800px;">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title"><span style="display:inline-flex; align-items:center; gap:6px;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect><path d="M9 14l2 2 4-4"></path></svg>Physical Stock Audit Form</span></h3>
                    <span class="adm-badge" style="background:#FAF5E8; color:#8A681F; border:1px solid #D4AF37; font-weight:800; font-size:11.5px;">Inventory Ledger Movement</span>
                </div>
                <form id="stockAdjustmentForm" onsubmit="handleStockAdjustment(event)" style="padding:18px 20px;">
                    <input type="hidden" id="adjustIdempotencyKey" value="<?= htmlspecialchars($initialIdempotencyKey, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="dt-stock-grid">
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Select Saree SKU / Product *</label>
                            <select id="adjustProductSelect" class="adm-form-select" required <?= $inventoryWritable ? '' : 'disabled' ?> style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 10px;">
                                <?php if (!$inventoryAvailable): ?><option value="">Live product data unavailable</option>
                                <?php elseif ($products === []): ?><option value="">No saved products</option>
                                <?php else: foreach ($products as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $requestedProductId ? 'selected' : '' ?> data-product-stock="<?= max(0, (int)($p['stock_qty'] ?? 0)) ?>" data-sku="<?= htmlspecialchars((string)($p['sku'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-title="<?= htmlspecialchars((string)($p['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-variants="<?= dt_inventory_variants_attribute($p['variants'] ?? []) ?>">
                                        <?= htmlspecialchars((string)($p['sku'] ?? 'SKU'), ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string)($p['title'] ?? 'Product'), ENT_QUOTES, 'UTF-8') ?> (Avail: <?= (int)($p['stock_qty'] ?? 0) ?>)
                                    </option>
                                <?php endforeach; endif; ?>
                            </select>
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="adjustVariantSelect" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Stock level to reconcile *</label>
                            <select id="adjustVariantSelect" class="adm-form-select" style="width:100%; min-height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:6px 10px;"></select>
                            <small id="adjustVariantNote" style="display:block; margin-top:5px; color:#64748B;"></small>
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Adjustment Quantity (+ or -) *</label>
                            <input type="number" id="adjustQty" class="adm-form-input" required style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:700; padding:0 12px; box-sizing:border-box;">
                        </div>
                        <div class="adm-form-group" style="grid-column:1 / -1;">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Audit Reason / Observation Note *</label>
                            <input type="text" id="adjustReasonInput" class="adm-form-input" maxlength="255" required placeholder="Describe the verified stock discrepancy" style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 12px; box-sizing:border-box;">
                        </div>
                    </div>
                    
                    <div style="margin-top:20px; display:flex; justify-content:flex-end; gap:10px;">
                        <a href="/admin/inventory/" class="dt-btn dt-btn-pale" style="text-decoration:none;">Cancel</a>
                        <button type="submit" class="dt-btn dt-btn-gold" <?= $inventoryWritable ? '' : 'disabled' ?> style="display:inline-flex; align-items:center; gap:6px;">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#111827" stroke-width="2.8"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span>Save &amp; Reconcile Stock</span>
                        </button>
                    </div>
                </form>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script>
let adjustmentIdempotencyStorageReady = false;
(() => {
    const keyInput = document.getElementById('adjustIdempotencyKey');
    if (!keyInput) return;
    try {
        const storageKey = 'dt:inventory:adjustment:idempotency:v1';
        const savedKey = sessionStorage.getItem(storageKey);
        if (/^[a-f0-9]{64}$/i.test(savedKey || '')) keyInput.value = savedKey;
        else if (/^[a-f0-9]{64}$/i.test(keyInput.value)) sessionStorage.setItem(storageKey, keyInput.value);
        adjustmentIdempotencyStorageReady = sessionStorage.getItem(storageKey) === keyInput.value;
    } catch (error) {
        adjustmentIdempotencyStorageReady = false;
    }
})();

function rotateAdjustmentIdempotencyKey() {
    try {
        const storageKey = 'dt:inventory:adjustment:idempotency:v1';
        const bytes = new Uint8Array(32);
        crypto.getRandomValues(bytes);
        const nextKey = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        document.getElementById('adjustIdempotencyKey').value = nextKey;
        sessionStorage.setItem(storageKey, nextKey);
        adjustmentIdempotencyStorageReady = true;
    } catch (error) {
        document.getElementById('adjustIdempotencyKey').value = '';
        adjustmentIdempotencyStorageReady = false;
        try { sessionStorage.removeItem('dt:inventory:adjustment:idempotency:v1'); } catch (storageError) {}
    }
}

function handleStockAdjustment(e) {
    e.preventDefault();
    const select = document.getElementById('adjustProductSelect');
    const id = select.value;
    const selectedOpt = select.options[select.selectedIndex];
    const title = selectedOpt.getAttribute('data-title') || 'Product';
    const variantSelect = document.getElementById('adjustVariantSelect');
    const variantId = variantSelect && /^[1-9][0-9]{0,9}$/.test(variantSelect.value) ? variantSelect.value : '';
    if (variantSelect?.required && !variantSelect.value) {
        if (typeof window.showToast === 'function') window.showToast('Select the audited variant or product-level stock.', 'error');
        return;
    }
    const qty = Number(document.getElementById('adjustQty').value);
    const reason = document.getElementById('adjustReasonInput').value.trim();
    const idempotencyKey = document.getElementById('adjustIdempotencyKey')?.value || '';
    const button = e.submitter;
    const originalButton = button ? button.innerHTML : '';
    if (!Number.isInteger(qty) || qty === 0) {
        if (typeof window.showToast === 'function') window.showToast('Enter a non-zero whole-number stock adjustment.', 'error');
        return;
    }
    if (!reason) {
        if (typeof window.showToast === 'function') window.showToast('Enter the verified stock discrepancy and audit reason.', 'error');
        return;
    }
    if (!/^[a-f0-9]{64}$/i.test(idempotencyKey) || !adjustmentIdempotencyStorageReady) {
        if (typeof window.showToast === 'function') window.showToast('A persistent safe retry key is unavailable. Enable site storage and reload before saving stock.', 'error');
        return;
    }
    if (button) { button.disabled = true; button.textContent = 'Saving adjustment...'; }

    const params = new URLSearchParams();
    params.append('action', 'adjust_stock');
    params.append('id', id);
    params.append('adjustment', qty);
    params.append('reason', reason);
    params.append('movement_type', 'adjustment');
    params.append('idempotency_key', idempotencyKey);
    if (variantId) params.append('variant_id', variantId);

    window.dtAdminFetch('/api/products.php', { method: 'POST', body: params })
        .then(async res => ({ res, data: await res.json() }))
        .then(({ res, data }) => {
            if (!res.ok || !data || !data.success) {
                if (data && data.error === 'idempotency_key_reused') rotateAdjustmentIdempotencyKey();
                throw new Error(data && data.message ? data.message : 'Stock adjustment was not saved.');
            }
            rotateAdjustmentIdempotencyKey();
            if (typeof window.showToast === 'function') window.showToast(data.message || `Stock adjusted for "${title}".`, 'success');
            setTimeout(() => { window.location.href = '/admin/inventory/ledger.php'; }, 600);
        })
        .catch(error => {
            if (button) { button.disabled = false; button.innerHTML = originalButton; }
            if (typeof window.showToast === 'function') window.showToast(error.message || 'Stock adjustment failed. No success was confirmed.', 'error');
        });
}
</script>
<script src="/admin/inventory/assets/variant-stock-picker.js?v=1"></script>
<script>window.dtInventoryVariantStockPicker({ productSelectId: 'adjustProductSelect', variantSelectId: 'adjustVariantSelect', noteId: 'adjustVariantNote', initialVariantId: <?= json_encode($requestedVariantId) ?> });</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
