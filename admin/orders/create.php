<?php
declare(strict_types=1);

/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * create.php - Manual order creation console.
 */

$page_title = 'Create Manual Order';
$active_nav = 'orders';
$active_subnav = 'create';

require_once __DIR__ . '/../../src/ProductCatalog.php';
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PricingCalculator.php';
require_once __DIR__ . '/../../src/OrderManager.php';

use DTBrand\ProductCatalog;
use DTBrand\OrderManager;

$products = ProductCatalog::getAll(true);
$configuredGstRate = \DTBrand\PricingCalculator::getConfiguredGstRate();
$codHandlingFee = OrderManager::getConfiguredOrderPaymentFee('cod');
$productPayload = array_map(static function (array $p): array {
    return [
        'id' => (int)($p['id'] ?? 0),
        'sku' => (string)($p['sku'] ?? ''),
        'name' => (string)($p['name'] ?? ($p['title'] ?? 'Product')),
        'selling_type' => (string)($p['selling_type'] ?? 'single_piece'),
        'stock_qty' => (int)($p['stock_qty'] ?? ($p['stock'] ?? 0)),
        'variants' => array_values(array_map(static function (array $variant): array {
            return [
                'id' => (int)($variant['id'] ?? ($variant['variant_id'] ?? 0)),
                'color' => (string)($variant['color'] ?? ($variant['color_name'] ?? '')),
                'size' => (string)($variant['size'] ?? ($variant['size_name'] ?? '')),
                'sku' => (string)($variant['sku'] ?? ''),
                'stock_qty' => max(0, (int)($variant['stock_qty'] ?? 0)),
                'status' => strtolower((string)($variant['status'] ?? 'active')),
            ];
        }, array_values(array_filter($p['variants'] ?? [], 'is_array')))),
        'customer_price' => (float)($p['customer_price'] ?? $p['retail_price'] ?? 0),
        'effective_customer_price' => (float)($p['effective_customer_price'] ?? $p['effective_price'] ?? 0),
        'retail_price' => (float)($p['retail_price'] ?? 0),
        'effective_retail_price' => (float)($p['effective_retail_price'] ?? $p['effective_price'] ?? 0),
        'effective_wholesale_price' => (float)($p['effective_wholesale_price'] ?? $p['effective_price'] ?? 0),
        'effective_reseller_price' => (float)($p['effective_reseller_price'] ?? $p['effective_price'] ?? 0),
        'effective_full_set_retailer_price' => (float)($p['effective_full_set_retailer_price'] ?? 0),
        'effective_full_set_wholesale_price' => (float)($p['effective_full_set_wholesale_price'] ?? 0),
        'full_set_retailer_price' => (float)($p['full_set_retailer_price'] ?? 0),
        'full_set_wholesale_price' => (float)($p['full_set_wholesale_price'] ?? 0),
        'full_set_retailer_sale_price' => (float)($p['full_set_retailer_sale_price'] ?? 0),
        'full_set_wholesale_sale_price' => (float)($p['full_set_wholesale_sale_price'] ?? 0),
        'has_full_set_retailer_sale_price' => !empty($p['has_full_set_retailer_sale_price']),
        'has_full_set_wholesale_sale_price' => !empty($p['has_full_set_wholesale_sale_price']),
        'sale_price' => (float)($p['sale_price'] ?? 0),
        'full_set_pieces' => (int)($p['full_set_pieces'] ?? 1),
        'wholesaler_mcq' => (int)($p['wholesaler_mcq'] ?? 0),
    ];
}, $products);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Manual Order — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/orders.css?v=<?= @filemtime(__DIR__ . '/assets/css/orders.css') ?: '3.2.1' ?>">
    <style>
        .dt-create-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.45fr) minmax(280px, 0.55fr);
            gap: 16px;
            align-items: start;
        }
        .dt-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 12px;
        }
        .dt-field label {
            display: block;
            margin-bottom: 5px;
            font-size: 11px;
            font-weight: 800;
            color: #705114;
            text-transform: uppercase;
            letter-spacing: 0.02em;
        }
        .dt-field input,
        .dt-field select,
        .dt-field textarea {
            width: 100%;
            min-height: 38px;
            padding: 8px 10px;
            border: 1.2px solid #E5E1D7;
            border-radius: 8px;
            background: #FFFFFF;
            color: #111827;
            font: 600 13px 'Inter', 'Plus Jakarta Sans', sans-serif;
        }
        .dt-field textarea {
            min-height: 80px;
            resize: vertical;
        }
        .dt-line-items {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .dt-line-row {
            display: grid;
            grid-template-columns: minmax(220px, 1fr) 90px 116px 110px 38px;
            gap: 8px;
            align-items: center;
            padding: 9px;
            border: 1px solid #E5E1D7;
            border-radius: 8px;
            background: #FAF8F4;
        }
        .dt-line-product-group {
            display: flex;
            min-width: 0;
            flex-direction: column;
            gap: 6px;
        }
        .dt-line-product-group select,
        .dt-line-qty {
            width: 100%;
            min-width: 0;
            min-height: 36px;
            border: 1px solid #D6D3D1;
            border-radius: 6px;
            padding: 6px 8px;
            background: #FFFFFF;
            color: #1F2937;
            font: 600 12px 'Inter', 'Plus Jakarta Sans', sans-serif;
        }
        .dt-money-cell {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 4px;
            font-weight: 800;
            color: #111827;
        }
        .dt-money-cell svg {
            width: 13px;
            height: 13px;
            fill: none;
            stroke: currentColor;
            stroke-width: 2.2;
        }
        .dt-summary-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 0;
            border-bottom: 1px dashed #E5E1D7;
            color: #334155;
            font-weight: 700;
        }
        .dt-summary-row strong {
            color: #111827;
            font-size: 15px;
        }
        .dt-create-alert {
            display: none;
            margin-bottom: 12px;
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 12px;
            font-weight: 700;
        }
        .dt-create-alert.success {
            display: block;
            background: #DCFCE7;
            color: #166534;
            border: 1px solid #BBF7D0;
        }
        .dt-create-alert.error {
            display: block;
            background: #FEE2E2;
            color: #991B1B;
            border: 1px solid #FECACA;
        }
        @media (max-width: 1024px) {
            .dt-create-grid {
                grid-template-columns: 1fr;
            }
            .dt-line-row {
                grid-template-columns: 1fr 86px 100px 100px 38px;
            }
        }
        @media (max-width: 680px) {
            .dt-line-row {
                grid-template-columns: 1fr 76px;
            }
            .dt-line-product-group {
                grid-column: 1 / -1;
            }
            .dt-line-row .dt-price-preview,
            .dt-line-row .dt-line-total,
            .dt-line-row .dt-remove-wrap {
                grid-column: span 1;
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
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Create Manual Order</span>
                        <span class="adm-badge gold">Admin Checkout</span>
                    </h1>
                    <p class="adm-page-subtitle">Create a verified back-office order using the same pricing and stock engine as checkout.</p>
                </div>
                <div class="adm-page-actions">
                    <a href="/admin/orders/" class="dt-btn dt-btn-pale">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Back to Orders</span>
                    </a>
                </div>
            </div>

            <div id="dtCreateOrderAlert" class="dt-create-alert"></div>

            <form id="dtCreateOrderForm" class="dt-create-grid">
                <section class="adm-card">
                    <div class="adm-card-head">
                        <h3 class="adm-card-title">Order Details</h3>
                    </div>
                    <div class="dt-form-grid">
                        <div class="dt-field">
                            <label for="customerName">Customer Name</label>
                            <input id="customerName" name="customer_name" type="text" placeholder="Registered business or buyer name" required>
                        </div>
                        <div class="dt-field">
                            <label for="customerPhone">Customer Phone</label>
                            <input id="customerPhone" name="customer_phone" type="tel" placeholder="10 digit mobile number" required>
                        </div>
                        <div class="dt-field">
                            <label for="customerEmail">Customer Email</label>
                            <input id="customerEmail" name="customer_email" type="email" placeholder="billing@example.com">
                        </div>
                        <div class="dt-field">
                            <label for="orderChannel">Channel</label>
                            <select id="orderChannel" name="channel">
                                <option value="retail">Retail Customer</option>
                                <option value="wholesale">Wholesale</option>
                                <option value="retailer">Retailer</option>
                                <option value="reseller">Reseller</option>
                                <option value="whatsapp">WhatsApp Order</option>
                            </select>
                        </div>
                        <div class="dt-field">
                            <label for="paymentMethod">Payment Method</label>
                            <select id="paymentMethod" name="payment_method">
                                <option value="direct_upi">Direct UPI</option>
                                <option value="razorpay">Razorpay</option>
                                <option value="cashfree">Cashfree</option>
                                <option value="cod">Cash on Delivery</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="whatsapp_pay">WhatsApp Pay</option>
                                <option value="credit">Trade Credit</option>
                            </select>
                        </div>
                        <div class="dt-field">
                            <label>Initial Order State</label>
                            <div style="min-height:38px;display:flex;align-items:center;padding:8px 10px;border:1.2px solid #E5E1D7;border-radius:8px;background:#FAF8F4;color:#334155;font:600 12px 'Inter',sans-serif;">Processing · payment pending unless Trade Credit is selected</div>
                        </div>
                        <div class="dt-field">
                            <label for="shippingFee">Shipping Fee</label>
                            <input id="shippingFee" name="shipping" type="number" min="0" step="0.01" value="0">
                        </div>
                        <div class="dt-field">
                            <label for="gstRate">Configured GST Rate</label>
                            <input id="gstRate" type="number" min="0" max="100" step="0.01" value="<?= htmlspecialchars((string)$configuredGstRate, ENT_QUOTES, 'UTF-8') ?>" readonly aria-readonly="true">
                        </div>
                    </div>

                    <div class="dt-field" style="margin-top:12px;">
                        <label for="shippingAddress">Shipping Address</label>
                        <textarea id="shippingAddress" name="shipping_address" maxlength="2000" placeholder="Complete delivery address" required></textarea>
                    </div>
                </section>

                <aside class="adm-card">
                    <div class="adm-card-head">
                        <h3 class="adm-card-title">Order Summary</h3>
                    </div>
                    <div class="dt-summary-row">
                        <span>Items</span>
                        <strong id="summaryItems">0</strong>
                    </div>
                    <div class="dt-summary-row">
                        <span>Subtotal</span>
                        <strong class="dt-money-cell"><svg viewBox="0 0 24 24"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg><span id="summarySubtotal">0</span></strong>
                    </div>
                    <div class="dt-summary-row">
                        <span>GST</span>
                        <strong class="dt-money-cell"><svg viewBox="0 0 24 24"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg><span id="summaryGst">0</span></strong>
                    </div>
                    <div class="dt-summary-row">
                        <span>Shipping</span>
                        <strong class="dt-money-cell"><svg viewBox="0 0 24 24"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg><span id="summaryShipping">0</span></strong>
                    </div>
                    <div class="dt-summary-row" id="summaryPaymentFeeRow" hidden>
                        <span>COD Handling Fee</span>
                        <strong class="dt-money-cell"><svg viewBox="0 0 24 24"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg><span id="summaryPaymentFee">0</span></strong>
                    </div>
                    <div class="dt-summary-row" style="border-bottom:0;">
                        <span>Estimated Total</span>
                        <strong class="dt-money-cell" style="font-size:18px; color:#8A681F;"><svg viewBox="0 0 24 24"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg><span id="summaryTotal">0</span></strong>
                    </div>
                    <button type="submit" class="dt-btn dt-btn-gold" style="width:100%; height:40px; margin-top:12px;">
                        <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                        <span>Create Order</span>
                    </button>
                </aside>

                <section class="adm-card" style="grid-column:1 / -1;">
                    <div class="adm-card-head">
                        <h3 class="adm-card-title">Line Items</h3>
                        <button type="button" class="dt-btn dt-btn-pale" id="addLineBtn">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            <span>Add Item</span>
                        </button>
                    </div>
                    <?php if (empty($productPayload)): ?>
                        <div style="padding:16px; border:1px dashed #D4AF37; border-radius:8px; background:#FAF5E8; color:#705114; font-weight:700;">No products are available from the database. Order creation will be ready after the product catalog connection is restored.</div>
                    <?php endif; ?>
                    <div id="lineItems" class="dt-line-items"></div>
                </section>
            </form>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script>
window.DT_ORDER_PRODUCTS = <?php echo json_encode($productPayload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
window.DT_ORDER_COD_HANDLING_FEE = <?= json_encode($codHandlingFee, JSON_PRESERVE_ZERO_FRACTION) ?>;

(function() {
    'use strict';

    const products = Array.isArray(window.DT_ORDER_PRODUCTS) ? window.DT_ORDER_PRODUCTS : [];
    const lineItems = document.getElementById('lineItems');
    const form = document.getElementById('dtCreateOrderForm');
    const addLineBtn = document.getElementById('addLineBtn');
    const channelEl = document.getElementById('orderChannel');
    const shippingEl = document.getElementById('shippingFee');
    const gstEl = document.getElementById('gstRate');
    const paymentMethodEl = document.getElementById('paymentMethod');
    const alertEl = document.getElementById('dtCreateOrderAlert');
    let lineSeq = 0;

    function money(n) {
        return Number(n || 0).toLocaleString('en-IN', { maximumFractionDigits: 2 });
    }

    function productPrice(product, channel) {
        if (!product) return 0;
        if (product.selling_type === 'full_set') {
            if (channel === 'wholesale') {
                return product.has_full_set_wholesale_sale_price
                    ? Number(product.full_set_wholesale_sale_price || 0)
                    : Math.max(0, Number(product.full_set_wholesale_price || 0) - Number(product.sale_price || 0));
            }
            if (channel === 'retailer') {
                return product.has_full_set_retailer_sale_price
                    ? Number(product.full_set_retailer_sale_price || 0)
                    : Math.max(0, Number(product.full_set_retailer_price || 0) - Number(product.sale_price || 0));
            }
        }
        if (channel === 'wholesale') return Number(product.effective_wholesale_price || 0);
        if (channel === 'reseller') return Number(product.effective_reseller_price || 0);
        if (channel === 'retailer') return Number(product.effective_retail_price || 0);
        return Number(product.effective_customer_price || 0);
    }

    function getProduct(id) {
        return products.find(function(p) { return String(p.id) === String(id); }) || null;
    }

    function getSellableVariants(product) {
        if (!product || product.selling_type === 'full_set' || !Array.isArray(product.variants)) return [];
        return product.variants.filter(function(variant) {
            return Number(variant.id || 0) > 0
                && String(variant.status || 'active').toLowerCase() === 'active'
                && (String(variant.color || '').trim() !== '' || String(variant.size || '').trim() !== '');
        });
    }

    function getSelectedVariant(product, variantId) {
        return getSellableVariants(product).find(function(variant) {
            return String(variant.id) === String(variantId);
        }) || null;
    }

    function configureVariantSelect(row) {
        const product = getProduct(row.querySelector('.dt-line-product').value);
        const variantSelect = row.querySelector('.dt-line-variant');
        const variants = getSellableVariants(product);
        variantSelect.replaceChildren();

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = variants.length ? 'Select color / size' : 'No variant required';
        variantSelect.appendChild(placeholder);

        variants.forEach(function(variant) {
            const option = document.createElement('option');
            option.value = String(variant.id);
            const details = [variant.color, variant.size].filter(function(value) { return String(value || '').trim() !== ''; }).join(' / ');
            const sku = String(variant.sku || '').trim();
            const stock = Math.max(0, Number(variant.stock_qty || 0));
            option.textContent = (details || sku || 'Variant') + (sku && details ? ' · ' + sku : '') + ' · Stock ' + stock;
            option.disabled = stock <= 0;
            variantSelect.appendChild(option);
        });

        variantSelect.value = '';
        variantSelect.required = variants.length > 0;
        variantSelect.disabled = variants.length === 0;
        variantSelect.hidden = variants.length === 0;
    }

    function rowTemplate() {
        lineSeq += 1;
        const row = document.createElement('div');
        row.className = 'dt-line-row';
        row.dataset.line = String(lineSeq);
        row.innerHTML =
            '<div class="dt-line-product-group"><select class="dt-line-product" required><option value="">Select product</option></select><select class="dt-line-variant" aria-label="Product color and size" hidden disabled><option value="">No variant required</option></select></div>' +
            '<input class="dt-line-qty" type="number" min="1" step="1" value="1" required>' +
            '<div class="dt-money-cell dt-price-preview"><svg viewBox="0 0 24 24"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg><span>0</span></div>' +
            '<div class="dt-money-cell dt-line-total"><svg viewBox="0 0 24 24"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg><span>0</span></div>' +
            '<div class="dt-remove-wrap"><button type="button" class="dt-btn dt-btn-pale dt-line-remove" title="Remove item" style="width:32px;height:32px;padding:0;"><svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.4"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button></div>';

        const productSelect = row.querySelector('.dt-line-product');
        products.forEach(function(product) {
            const option = document.createElement('option');
            option.value = String(product.id);
            option.textContent = (product.sku ? product.sku + ' - ' : '') + product.name;
            productSelect.appendChild(option);
        });

        productSelect.addEventListener('change', function() {
            configureVariantSelect(row);
            recalc();
        });
        row.querySelector('.dt-line-variant').addEventListener('change', recalc);
        row.querySelector('.dt-line-qty').addEventListener('input', recalc);
        row.querySelector('.dt-line-remove').addEventListener('click', function() {
            row.remove();
            if (!lineItems.children.length && products.length) addLine();
            recalc();
        });

        return row;
    }

    function addLine() {
        if (!products.length) return;
        lineItems.appendChild(rowTemplate());
        recalc();
    }

    function recalc() {
        const channel = channelEl.value || 'retail';
        let subtotal = 0;
        let itemCount = 0;

        lineItems.querySelectorAll('.dt-line-row').forEach(function(row) {
            const product = getProduct(row.querySelector('.dt-line-product').value);
            const qty = Math.max(1, Number(row.querySelector('.dt-line-qty').value || 1));
            const unit = productPrice(product, channel);
            const pieces = product && product.selling_type === 'full_set' ? Math.max(1, Number(product.full_set_pieces || 1)) : 1;
            const total = unit * qty * pieces;
            row.querySelector('.dt-price-preview span').textContent = money(unit);
            row.querySelector('.dt-line-total span').textContent = money(total);
            if (product) {
                subtotal += total;
                itemCount += qty;
            }
        });

        const shipping = Math.max(0, Number(shippingEl.value || 0));
        const gstRate = Math.max(0, Number(gstEl.value || 0));
        const gst = subtotal * gstRate / 100;
        const paymentFee = paymentMethodEl.value === 'cod' ? Math.max(0, Number(window.DT_ORDER_COD_HANDLING_FEE || 0)) : 0;
        const total = subtotal + gst + shipping + paymentFee;

        document.getElementById('summaryItems').textContent = String(itemCount);
        document.getElementById('summarySubtotal').textContent = money(subtotal);
        document.getElementById('summaryGst').textContent = money(gst);
        document.getElementById('summaryShipping').textContent = money(shipping);
        document.getElementById('summaryPaymentFee').textContent = money(paymentFee);
        document.getElementById('summaryPaymentFeeRow').hidden = paymentFee <= 0;
        document.getElementById('summaryTotal').textContent = money(total);
    }

    function showAlert(message, type) {
        alertEl.className = 'dt-create-alert ' + (type || 'error');
        alertEl.textContent = message;
    }

    form.addEventListener('submit', function(event) {
        event.preventDefault();
        const items = [];
        const channel = channelEl.value || 'retail';
        let itemIssue = '';

        lineItems.querySelectorAll('.dt-line-row').forEach(function(row) {
            const product = getProduct(row.querySelector('.dt-line-product').value);
            if (!product) return;
            const qty = Math.max(1, parseInt(row.querySelector('.dt-line-qty').value || '1', 10));
            const requiredVariants = getSellableVariants(product);
            const variant = getSelectedVariant(product, row.querySelector('.dt-line-variant').value);
            if (requiredVariants.length && !variant) {
                itemIssue = 'Choose an available color and size for each variant-based product.';
                return;
            }
            if (product.selling_type === 'full_set' && !['wholesale', 'retailer'].includes(channel)) {
                itemIssue = 'Full Set products can only be ordered through the Wholesale or Retailer channel.';
            }
            if (channel === 'wholesale' && product.selling_type === 'single_piece' && Number(product.wholesaler_mcq || 0) > 0
                && (qty < Number(product.wholesaler_mcq) || qty % Number(product.wholesaler_mcq) !== 0)) {
                itemIssue = 'Wholesale quantities must match a whole multiple of each product’s minimum lot.';
            }
            const physicalQty = product.selling_type === 'full_set' ? qty * Math.max(1, Number(product.full_set_pieces || 1)) : qty;
            if (physicalQty > Number(product.stock_qty || 0) || (variant && qty > Number(variant.stock_qty || 0))) {
                itemIssue = 'One or more selected products do not have enough recorded stock for the requested quantity.';
            }
            const orderItem = {
                id: product.id,
                quantity: qty,
                price: productPrice(product, channel)
            };
            if (variant) {
                orderItem.variant_id = Number(variant.id);
                orderItem.color = String(variant.color || '');
                orderItem.size = String(variant.size || '');
            }
            items.push(orderItem);
        });

        if (!items.length) {
            showAlert('Add at least one valid product before creating the order.', 'error');
            return;
        }
        if (itemIssue) {
            showAlert(itemIssue, 'error');
            return;
        }

        const payload = {
            action: 'create',
            customer_name: document.getElementById('customerName').value.trim(),
            customer_phone: document.getElementById('customerPhone').value.trim(),
            customer_email: document.getElementById('customerEmail').value.trim(),
            shipping_address: document.getElementById('shippingAddress').value.trim(),
            channel: channel,
            is_trade_order: ['wholesale', 'retailer'].includes(channel),
            payment_method: document.getElementById('paymentMethod').value,
            shipping: Math.max(0, Number(shippingEl.value || 0)),
            items: items
        };

        const headers = new Headers({ 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' });
        if (window.DT_ADMIN_CSRF_TOKEN) headers.set('X-CSRF-Token', window.DT_ADMIN_CSRF_TOKEN);

        const submitBtn = form.querySelector('button[type="submit"]');
        const originalHtml = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.3"><circle cx="12" cy="12" r="10"></circle><path d="M12 6v6l4 2"></path></svg><span>Creating...</span>';

        fetch('/api/orders.php', {
            method: 'POST',
            credentials: 'same-origin',
            headers: headers,
            body: JSON.stringify(payload)
        })
        .then(function(response) { return response.json().then(function(data) { return { ok: response.ok, data: data }; }); })
        .then(function(result) {
            if (!result.ok || !result.data.success) {
                throw new Error(result.data.message || 'Order creation failed.');
            }
            const order = result.data.order || {};
            const confirmedTotal = Number(order.total_amount);
            const totalMessage = Number.isFinite(confirmedTotal) ? ' · Server-calculated total ₹' + money(confirmedTotal) : '';
            showAlert('Order created successfully: ' + (order.order_number || 'new order') + totalMessage, 'success');
            setTimeout(function() {
                window.location.href = '/admin/orders/view.php?id=' + encodeURIComponent(order.order_number || order.id || '');
            }, 700);
        })
        .catch(function(error) {
            showAlert(error.message || 'Order creation failed.', 'error');
        })
        .finally(function() {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalHtml;
        });
    });

    [channelEl, shippingEl, gstEl, paymentMethodEl].forEach(function(el) { el.addEventListener('input', recalc); el.addEventListener('change', recalc); });
    addLineBtn.addEventListener('click', addLine);
    addLine();
})();
</script>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
