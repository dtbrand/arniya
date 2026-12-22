<?php
/* Require the admin guard before handling inventory requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * stock-in.php - DT Brand's Admin Stock Inward Consignment Entry
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/components/variant-data.php';
require_once __DIR__ . '/components/catalog-read.php';

$page_title = "Stock Inward Consignment Entry";
$active_nav = "inventory";
$active_subnav = "stock-in";
$inventoryCatalog = dt_inventory_read_catalog();
$inventoryAvailable = $inventoryCatalog['available'];
$products = $inventoryCatalog['products'];
$inventoryWritable = $inventoryAvailable && $products !== [];
$requestedProductId = filter_var($_GET['product_id'] ?? 0, FILTER_VALIDATE_INT);
$requestedProductId = ($requestedProductId !== false && $requestedProductId > 0) ? $requestedProductId : 0;
$rawRequestedVariantId = $_GET['variant_id'] ?? '';
$requestedVariantId = is_string($rawRequestedVariantId) && preg_match('/^[1-9][0-9]{0,9}$/D', $rawRequestedVariantId)
    ? $rawRequestedVariantId : '';
$initialIdempotencyKey = bin2hex(random_bytes(32));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock Inward Consignment Entry - DT Brand's Admin</title>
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
                        <span>Stock Inward Consignment Entry</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;">Manual Stock Receipt</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Record received stock against a sellable variant or product-level balance, with a supplier or receipt note. Warehouse-level balances are not tracked.</p>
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
                <div role="alert" style="margin:0 0 16px;padding:12px 16px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">Live product stock could not be fully verified. Stock entry is disabled until the database returns a complete product list.</div>
            <?php elseif ($products === []): ?>
                <div role="status" style="margin:0 0 16px;padding:12px 16px;border:1px solid #CBD5E1;border-radius:10px;background:#F8FAFC;color:#334155;font-weight:600;">No products are saved yet, so stock cannot be received.</div>
            <?php endif; ?>

            <!-- Inward Entry Form Card -->
            <div class="adm-card" style="max-width:800px;">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title"><span style="display:inline-flex; align-items:center; gap:6px;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>Consignment Entry Form</span></h3>
                    <span class="adm-badge" style="background:#DCFCE7; color:#15803D; font-weight:700; font-size:11.5px;">Ledger Recorded On Success</span>
                </div>
                <form id="stockInwardForm" onsubmit="handleStockInward(event)" style="padding:18px 20px;">
                    <input type="hidden" id="inwardIdempotencyKey" value="<?= htmlspecialchars($initialIdempotencyKey, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="dt-stock-grid">
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Select Saree SKU / Product *</label>
                            <select id="inwardProductSelect" class="adm-form-select" required <?= $inventoryWritable ? '' : 'disabled' ?> style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 10px;">
                                <?php if (!$inventoryAvailable): ?><option value="">Live product data unavailable</option>
                                <?php elseif ($products === []): ?><option value="">No saved products</option>
                                <?php else: foreach ($products as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>" <?= (int)$p['id'] === $requestedProductId ? 'selected' : '' ?> data-product-stock="<?= max(0, (int)($p['stock_qty'] ?? 0)) ?>" data-sku="<?= htmlspecialchars((string)($p['sku'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-title="<?= htmlspecialchars((string)($p['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-variants="<?= dt_inventory_variants_attribute($p['variants'] ?? []) ?>">
                                        <?= htmlspecialchars((string)($p['sku'] ?? 'SKU'), ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string)($p['title'] ?? 'Product'), ENT_QUOTES, 'UTF-8') ?> (Cur: <?= (int)($p['stock_qty'] ?? 0) ?>)
                                    </option>
                                <?php endforeach; endif; ?>
                            </select>
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="inwardVariantSelect" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Stock destination *</label>
                            <select id="inwardVariantSelect" class="adm-form-select" style="width:100%; min-height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:6px 10px;"></select>
                            <small id="inwardVariantNote" style="display:block; margin-top:5px; color:#64748B;"></small>
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Received Quantity (Pcs) *</label>
                            <input type="number" id="inwardQty" class="adm-form-input" min="1" max="1000" required style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:700; padding:0 12px; box-sizing:border-box;">
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Receipt Location Note (optional)</label>
                            <input type="text" id="inwardDepotSelect" class="adm-form-input" maxlength="90" placeholder="Optional reference only; no warehouse balance is tracked" style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 12px; box-sizing:border-box;">
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Supplier / Consignor (optional)</label>
                            <input type="text" id="inwardMillInput" class="adm-form-input" maxlength="120" placeholder="Enter the actual supplier or receipt reference" style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 12px; box-sizing:border-box;">
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="inwardUnitCost" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Recorded unit cost (₹, optional)</label>
                            <input type="number" id="inwardUnitCost" class="adm-form-input" min="0" max="9999999999.99" step="0.01" inputmode="decimal" placeholder="Leave blank if unknown" style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 12px; box-sizing:border-box;">
                            <small style="display:block; margin-top:5px; color:#64748B;">Saved only as entered for this receipt. Past stock stays uncosted; this is not a P&amp;L valuation.</small>
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="inwardReferenceInput" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Invoice / receipt reference (optional)</label>
                            <input type="text" id="inwardReferenceInput" class="adm-form-input" maxlength="100" placeholder="Supplier invoice or receipt number" style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 12px; box-sizing:border-box;">
                        </div>
                    </div>
                    
                    <div style="margin-top:20px; display:flex; justify-content:flex-end; gap:10px;">
                        <a href="/admin/inventory/" class="dt-btn dt-btn-pale" style="text-decoration:none;">Cancel</a>
                        <button type="submit" class="dt-btn dt-btn-gold" <?= $inventoryWritable ? '' : 'disabled' ?> style="display:inline-flex; align-items:center; gap:6px;">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#111827" stroke-width="2.8"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span>+ Post Inward Consignment</span>
                        </button>
                    </div>
                </form>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script>
let inwardIdempotencyStorageReady = false;
(() => {
    const keyInput = document.getElementById('inwardIdempotencyKey');
    if (!keyInput) return;
    try {
        const storageKey = 'dt:inventory:inward:idempotency:v1';
        const savedKey = sessionStorage.getItem(storageKey);
        if (/^[a-f0-9]{64}$/i.test(savedKey || '')) {
            keyInput.value = savedKey;
        } else if (/^[a-f0-9]{64}$/i.test(keyInput.value)) {
            sessionStorage.setItem(storageKey, keyInput.value);
        }
        inwardIdempotencyStorageReady = sessionStorage.getItem(storageKey) === keyInput.value;
    } catch (error) {
        inwardIdempotencyStorageReady = false;
    }
})();

function rotateInwardIdempotencyKey() {
    try {
        const storageKey = 'dt:inventory:inward:idempotency:v1';
        const bytes = new Uint8Array(32);
        crypto.getRandomValues(bytes);
        const nextKey = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        document.getElementById('inwardIdempotencyKey').value = nextKey;
        sessionStorage.setItem(storageKey, nextKey);
        inwardIdempotencyStorageReady = true;
    } catch (error) {
        document.getElementById('inwardIdempotencyKey').value = '';
        inwardIdempotencyStorageReady = false;
        try { sessionStorage.removeItem('dt:inventory:inward:idempotency:v1'); } catch (storageError) {}
    }
}

function handleStockInward(e) {
    e.preventDefault();
    const select = document.getElementById('inwardProductSelect');
    const id = select.value;
    const selectedOpt = select.options[select.selectedIndex];
    const title = selectedOpt.getAttribute('data-title') || 'Product';
    const variantSelect = document.getElementById('inwardVariantSelect');
    const variantId = variantSelect && /^[1-9][0-9]{0,9}$/.test(variantSelect.value) ? variantSelect.value : '';
    if (variantSelect?.required && !variantSelect.value) {
        if (typeof window.showToast === 'function') window.showToast('Select the received variant or product-level stock destination.', 'error');
        return;
    }
    const qty = Number(document.getElementById('inwardQty').value);
    const supplier = document.getElementById('inwardMillInput').value.trim();
    const location = document.getElementById('inwardDepotSelect').value.trim();
    const unitCost = document.getElementById('inwardUnitCost').value.trim();
    const reference = document.getElementById('inwardReferenceInput').value.trim();
    const idempotencyKey = document.getElementById('inwardIdempotencyKey')?.value || '';
    const notes = [supplier && `Supplier: ${supplier}`, location && `Location note: ${location}`].filter(Boolean).join(' | ');
    const reason = notes ? `Received stock — ${notes}` : 'Received stock';
    const button = e.submitter;
    const originalButton = button ? button.innerHTML : '';
    if (!Number.isInteger(qty) || qty < 1 || qty > 1000) {
        if (typeof window.showToast === 'function') window.showToast('Enter a whole-number inward quantity from 1 to 1,000.', 'error');
        return;
    }
    if (unitCost !== '' && (!/^(?:0|[1-9]\d{0,9})(?:\.\d{1,2})?$/.test(unitCost) || !Number.isFinite(Number(unitCost)))) {
        if (typeof window.showToast === 'function') window.showToast('Enter a non-negative unit cost with no more than two decimal places.', 'error');
        return;
    }
    if (!/^[a-f0-9]{64}$/i.test(idempotencyKey)) {
        if (typeof window.showToast === 'function') window.showToast('The safe receipt retry key is unavailable. Reload the form before trying again.', 'error');
        return;
    }
    if (!inwardIdempotencyStorageReady) {
        if (typeof window.showToast === 'function') window.showToast('This browser cannot preserve the safe receipt retry key. Enable site storage and reload before saving stock.', 'error');
        return;
    }
    if (button) { button.disabled = true; button.textContent = 'Saving inward stock...'; }

    const params = new URLSearchParams();
    params.append('action', 'adjust_stock');
    params.append('id', id);
    params.append('adjustment', qty);
    params.append('reason', reason);
    params.append('movement_type', 'inward');
    params.append('idempotency_key', idempotencyKey);
    if (supplier) params.append('receipt_supplier', supplier);
    if (reference) params.append('reference_id', reference);
    if (unitCost !== '') params.append('receipt_unit_cost', unitCost);
    if (variantId) params.append('variant_id', variantId);

    window.dtAdminFetch('/api/products.php', { method: 'POST', body: params })
        .then(async res => ({ res, data: await res.json() }))
        .then(({ res, data }) => {
            if (!res.ok || !data || !data.success) {
                if (data && data.error === 'idempotency_key_reused') rotateInwardIdempotencyKey();
                throw new Error(data && data.message ? data.message : 'Inward stock was not saved.');
            }
            rotateInwardIdempotencyKey();
            if (typeof window.showToast === 'function') window.showToast(data.message || `Recorded +${qty} pcs for "${title}".`, 'success');
            setTimeout(() => { window.location.href = '/admin/inventory/ledger.php'; }, 600);
        })
        .catch(error => {
            if (button) { button.disabled = false; button.innerHTML = originalButton; }
            if (typeof window.showToast === 'function') window.showToast(error.message || 'Inward stock failed. No success was confirmed.', 'error');
        });
}
</script>
<script src="/admin/inventory/assets/variant-stock-picker.js?v=1"></script>
<script>window.dtInventoryVariantStockPicker({ productSelectId: 'inwardProductSelect', variantSelectId: 'inwardVariantSelect', noteId: 'inwardVariantNote', initialVariantId: <?= json_encode($requestedVariantId) ?> });</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
