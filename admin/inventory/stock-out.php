<?php
/* Require the admin guard before handling inventory requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * stock-out.php - DT Brand's Admin Stock Outward & Dispatch Log
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/components/variant-data.php';
require_once __DIR__ . '/components/catalog-read.php';

$page_title = "Stock Outward & Dispatch Log";
$active_nav = "inventory";
$active_subnav = "stock-out";
$inventoryCatalog = dt_inventory_read_catalog();
$inventoryAvailable = $inventoryCatalog['available'];
$products = $inventoryCatalog['products'];
$inventoryWritable = $inventoryAvailable && $products !== [];
$initialIdempotencyKey = bin2hex(random_bytes(32));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock Outward &amp; Dispatch Log - DT Brand's Admin</title>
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
                        <span>Stock Outward &amp; Dispatch Log</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;">Manual Stock Movement</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Record a verified manual stock deduction with its purpose or reference. The change and authenticated admin are saved to the inventory ledger.</p>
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
                <div role="alert" style="margin:0 0 16px;padding:12px 16px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">Live product stock could not be fully verified. Stock dispatch is disabled until the database returns a complete product list.</div>
            <?php elseif ($products === []): ?>
                <div role="status" style="margin:0 0 16px;padding:12px 16px;border:1px solid #CBD5E1;border-radius:10px;background:#F8FAFC;color:#334155;font-weight:600;">No products are saved yet, so stock cannot be dispatched.</div>
            <?php endif; ?>

            <!-- Outward Dispatch Form Card -->
            <div class="adm-card" style="max-width:800px; margin-bottom:18px;">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title"><span style="display:inline-flex; align-items:center; gap:6px;"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>Post Stock Outward Dispatch</span></h3>
                    <span class="adm-badge" style="background:#FEF2F2; color:#DC2626; border:1px solid #FCA5A5; font-weight:700; font-size:11.5px;">Inventory Ledger Movement</span>
                </div>
                <form id="stockOutwardForm" onsubmit="handleStockOutward(event)" style="padding:18px 20px;">
                    <input type="hidden" id="outwardIdempotencyKey" value="<?= htmlspecialchars($initialIdempotencyKey, ENT_QUOTES, 'UTF-8') ?>">
                    <div class="dt-stock-grid">
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Select Saree SKU / Product *</label>
                            <select id="outwardProductSelect" class="adm-form-select" required <?= $inventoryWritable ? '' : 'disabled' ?> style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 10px;">
                                <?php if (!$inventoryAvailable): ?><option value="">Live product data unavailable</option>
                                <?php elseif ($products === []): ?><option value="">No saved products</option>
                                <?php else: foreach ($products as $p): ?>
                                    <option value="<?= (int)$p['id'] ?>" data-product-stock="<?= max(0, (int)($p['stock_qty'] ?? 0)) ?>" data-sku="<?= htmlspecialchars((string)($p['sku'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-title="<?= htmlspecialchars((string)($p['title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" data-variants="<?= dt_inventory_variants_attribute($p['variants'] ?? []) ?>">
                                        <?= htmlspecialchars((string)($p['sku'] ?? 'SKU'), ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string)($p['title'] ?? 'Product'), ENT_QUOTES, 'UTF-8') ?> (Avail: <?= (int)($p['stock_qty'] ?? 0) ?>)
                                    </option>
                                <?php endforeach; endif; ?>
                            </select>
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" for="outwardVariantSelect" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Stock source *</label>
                            <select id="outwardVariantSelect" class="adm-form-select" style="width:100%; min-height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:6px 10px;"></select>
                            <small id="outwardVariantNote" style="display:block; margin-top:5px; color:#64748B;"></small>
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Deducted Quantity (Pcs) *</label>
                            <input type="number" id="outwardQty" class="adm-form-input" min="1" max="500" required style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:700; padding:0 12px; box-sizing:border-box;">
                        </div>
                        <div class="adm-form-group">
                            <label class="adm-form-label" style="font-weight:700; font-size:0.75rem; color:#181512; margin-bottom:4px; display:block;">Purpose / Dispatch Reference *</label>
                            <input type="text" id="outwardReason" class="adm-form-input" maxlength="255" required placeholder="Enter the actual purpose or order reference" style="width:100%; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:600; padding:0 12px; box-sizing:border-box;">
                        </div>
                    </div>
                    
                    <div style="margin-top:20px; display:flex; justify-content:flex-end; gap:10px;">
                        <a href="/admin/inventory/" class="dt-btn dt-btn-pale" style="text-decoration:none;">Cancel</a>
                        <button type="submit" class="dt-btn dt-btn-danger" <?= $inventoryWritable ? '' : 'disabled' ?> style="display:inline-flex; align-items:center; gap:6px;">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.8"><polyline points="20 6 9 17 4 12"></polyline></svg>
                            <span>- Confirm Stock Outward</span>
                        </button>
                    </div>
                </form>
            </div>

<?php
$outwardLogs = [];
$pdo = \DTBrand\Database::getConnection();
if ($pdo !== null && !\DTBrand\Database::isMockMode()) {
    try {
        $outwardLogs = \DTBrand\Database::query("
            SELECT oi.quantity, oi.product_title, oi.sku, o.order_number, o.created_at, o.courier_name
            FROM order_items oi
            JOIN orders o ON oi.order_id = o.id
            WHERE LOWER(COALESCE(o.order_status, '')) <> 'cancelled'
              AND LOWER(COALESCE(o.fulfillment_status, '')) <> 'cancelled'
            ORDER BY oi.id DESC
            LIMIT 15
        ");
    } catch (\Throwable $e) {
        error_log("Stock outward query error: " . $e->getMessage());
    }
}
?>
            <!-- Outward Log Table Card -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title" style="display:flex; align-items:center; gap:8px;">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.3"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                        <span>Recent Order Items</span>
                    </h3>
                    <span class="adm-badge" style="background:#FAF5E8; color:#8A681F; border:1px solid #D4AF37; font-weight:800; font-size:11.5px;">Order Records</span>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Timestamp</th>
                                <th>SKU &amp; Product</th>
                                <th>Order Quantity</th>
                                <th>Order Number</th>
                                <th>Courier</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($outwardLogs)): ?>
                                <?php foreach ($outwardLogs as $log): ?>
                                    <tr>
                                        <td><?= date('d M Y, h:i A', strtotime($log['created_at'])) ?></td>
                                        <td><code style="background:#FAF5E8; padding:2px 6px; border-radius:4px; color:#8A681F; font-weight:700;"><?= htmlspecialchars((string)($log['sku'] ?? ''), ENT_QUOTES, 'UTF-8') ?></code> <?= htmlspecialchars((string)($log['product_title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><strong><?= (int)$log['quantity'] ?> pcs</strong></td>
                                        <td>#<?= htmlspecialchars((string)$log['order_number'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td style="text-align:right;"><?= htmlspecialchars((string)($log['courier_name'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" style="text-align:center; padding:32px; color:#64748B;">
                                        No order items are available to display.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script>
let outwardIdempotencyStorageReady = false;
(() => {
    const keyInput = document.getElementById('outwardIdempotencyKey');
    if (!keyInput) return;
    try {
        const storageKey = 'dt:inventory:outward:idempotency:v1';
        const savedKey = sessionStorage.getItem(storageKey);
        if (/^[a-f0-9]{64}$/i.test(savedKey || '')) keyInput.value = savedKey;
        else if (/^[a-f0-9]{64}$/i.test(keyInput.value)) sessionStorage.setItem(storageKey, keyInput.value);
        outwardIdempotencyStorageReady = sessionStorage.getItem(storageKey) === keyInput.value;
    } catch (error) {
        outwardIdempotencyStorageReady = false;
    }
})();

function rotateOutwardIdempotencyKey() {
    try {
        const storageKey = 'dt:inventory:outward:idempotency:v1';
        const bytes = new Uint8Array(32);
        crypto.getRandomValues(bytes);
        const nextKey = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        document.getElementById('outwardIdempotencyKey').value = nextKey;
        sessionStorage.setItem(storageKey, nextKey);
        outwardIdempotencyStorageReady = true;
    } catch (error) {
        document.getElementById('outwardIdempotencyKey').value = '';
        outwardIdempotencyStorageReady = false;
        try { sessionStorage.removeItem('dt:inventory:outward:idempotency:v1'); } catch (storageError) {}
    }
}

function handleStockOutward(e) {
    e.preventDefault();
    const select = document.getElementById('outwardProductSelect');
    const id = select.value;
    const selectedOpt = select.options[select.selectedIndex];
    const title = selectedOpt.getAttribute('data-title') || 'Product';
    const variantSelect = document.getElementById('outwardVariantSelect');
    const variantId = variantSelect && /^[1-9][0-9]{0,9}$/.test(variantSelect.value) ? variantSelect.value : '';
    if (variantSelect?.required && !variantSelect.value) {
        if (typeof window.showToast === 'function') window.showToast('Select the dispatched variant or product-level stock source.', 'error');
        return;
    }
    const qty = Number(document.getElementById('outwardQty').value);
    const reason = document.getElementById('outwardReason').value.trim();
    const idempotencyKey = document.getElementById('outwardIdempotencyKey')?.value || '';
    const button = e.submitter;
    const originalButton = button ? button.innerHTML : '';
    if (!Number.isInteger(qty) || qty < 1 || qty > 500) {
        if (typeof window.showToast === 'function') window.showToast('Enter a whole-number outward quantity from 1 to 500.', 'error');
        return;
    }
    if (!reason) {
        if (typeof window.showToast === 'function') window.showToast('Enter the actual purpose or dispatch reference.', 'error');
        return;
    }
    if (!/^[a-f0-9]{64}$/i.test(idempotencyKey) || !outwardIdempotencyStorageReady) {
        if (typeof window.showToast === 'function') window.showToast('A persistent safe retry key is unavailable. Enable site storage and reload before saving stock.', 'error');
        return;
    }
    if (button) { button.disabled = true; button.textContent = 'Saving outward stock...'; }

    const params = new URLSearchParams();
    params.append('action', 'adjust_stock');
    params.append('id', id);
    params.append('adjustment', -qty);
    params.append('reason', reason);
    params.append('movement_type', 'outward');
    params.append('idempotency_key', idempotencyKey);
    if (variantId) params.append('variant_id', variantId);

    window.dtAdminFetch('/api/products.php', { method: 'POST', body: params })
        .then(async res => ({ res, data: await res.json() }))
        .then(({ res, data }) => {
            if (!res.ok || !data || !data.success) {
                if (data && data.error === 'idempotency_key_reused') rotateOutwardIdempotencyKey();
                throw new Error(data && data.message ? data.message : 'Outward stock was not saved.');
            }
            rotateOutwardIdempotencyKey();
            if (typeof window.showToast === 'function') window.showToast(data.message || `Deducted ${qty} pcs for "${title}".`, 'success');
            setTimeout(() => { window.location.href = '/admin/inventory/ledger.php'; }, 600);
        })
        .catch(error => {
            if (button) { button.disabled = false; button.innerHTML = originalButton; }
            if (typeof window.showToast === 'function') window.showToast(error.message || 'Outward stock failed. No success was confirmed.', 'error');
        });
}
</script>
<script src="/admin/inventory/assets/variant-stock-picker.js?v=1"></script>
<script>window.dtInventoryVariantStockPicker({ productSelectId: 'outwardProductSelect', variantSelectId: 'outwardVariantSelect', noteId: 'outwardVariantNote' });</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
