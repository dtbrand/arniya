<?php
/* Require the admin guard before handling shipping requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * tracking.php — DT Brand's Master Multi-Carrier Tracking Hub
 * DT Brand's & Jai Hanuman Tex — Saved Order Status View
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PhoneNumber.php';
require_once __DIR__ . '/../../src/ShippingTracking.php';
use DTBrand\Database;
use DTBrand\PhoneNumber;
use DTBrand\ShippingTracking;

$pdo = Database::getConnection();
$shippingOrders = [];
$trackingDataAvailable = false;
$trackingOrderLimit = 100;
$firstAwb = '';
$firstCarrier = 'Not recorded';

if ($pdo !== null && !Database::isMockMode()) {
    try {
        $shippingOrders = Database::query("
            SELECT o.*, c.name as joined_customer_name,
                   COALESCE(NULLIF(TRIM(c.phone), ''), o.customer_phone) as consignee_phone,
                   c.city as customer_city
            FROM orders o
            LEFT JOIN customers c ON o.customer_id = c.id
            WHERE LOWER(COALESCE(o.fulfillment_status, '')) != 'cancelled'
              AND LOWER(COALESCE(o.order_status, '')) != 'cancelled'
            ORDER BY o.id DESC
            LIMIT {$trackingOrderLimit}
        ");
        $trackingDataAvailable = true;

        foreach ($shippingOrders as &$so) {
            $savedTracking = trim((string)($so['tracking_number'] ?? ''));
            if ($savedTracking === '') $savedTracking = trim((string)($so['awb_number'] ?? ''));
            if (in_array(strtolower($savedTracking), ['', '—', '-', 'not recorded', 'n/a'], true)) $savedTracking = '';
            $so['tracking_number'] = $savedTracking;
            $so['courier_name'] = trim((string)($so['courier_name'] ?? ($so['courier_partner'] ?? ''))) ?: 'Not recorded';
            $so['customer_name'] = trim((string)($so['customer_name'] ?? ($so['joined_customer_name'] ?? ''))) ?: 'Not recorded';
            $rawConsigneePhone = trim((string)($so['consignee_phone'] ?? ''));
            $indiaPhone = PhoneNumber::normalizeIndianMobile($rawConsigneePhone);
            $so['display_phone'] = $indiaPhone !== null ? '+91 ' . $indiaPhone : $rawConsigneePhone;

            $destCity = trim((string)($so['customer_city'] ?? ''));
            $addr = trim((string)($so['shipping_address'] ?? ''));
            if ($destCity === '' && $addr !== '') {
                $parts = array_map('trim', explode(',', $addr));
                if (count($parts) >= 3) {
                    $candidate = trim(preg_replace('/\s*-\s*\d+/', '', $parts[count($parts) - 2]));
                    if ($candidate !== '') $destCity = $candidate;
                }
            }
            $so['destination_city'] = $destCity !== '' ? $destCity : 'Not recorded';
        }
        unset($so);

        foreach ($shippingOrders as $so) {
            if (!empty($so['tracking_number'])) {
                $firstAwb = $so['tracking_number'];
                $firstCarrier = $so['courier_name'];
                break;
            }
        }
    } catch (\Throwable $e) {
        error_log('Shipping tracking page data unavailable: ' . $e->getMessage());
        $shippingOrders = [];
    }
}

$initialTrackingSelection = ShippingTracking::resolveInitialOrderSelection(
    $shippingOrders,
    $_GET['order_id'] ?? null,
    $_GET['awb'] ?? null
);

$page_title = "Multi-Carrier Consignment Tracking Hub";
$active_nav = "shipping";
$active_subnav = "tracking";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <style>
        .dt-track-timeline {
            display: flex;
            justify-content: space-between;
            position: relative;
            margin: 28px 0 16px 0;
        }
        .dt-track-timeline::before {
            content: '';
            position: absolute;
            top: 14px;
            left: 30px;
            right: 30px;
            height: 3px;
            background: #EAE5D9;
            z-index: 1;
        }
        .dt-track-progress {
            position: absolute;
            top: 14px;
            left: 30px;
            width: 12%;
            height: 3px;
            background: linear-gradient(90deg, #8A681F 0%, #15803D 100%);
            z-index: 2;
            transition: width 0.4s ease;
        }
        .dt-track-step {
            position: relative;
            z-index: 3;
            text-align: center;
            flex: 1;
        }
        .dt-track-dot {
            width: 28px;
            height: 28px;
            border-radius: 50%;
            background: #FFFFFF;
            border: 2.5px solid #EAE5D9;
            margin: 0 auto 8px auto;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            font-weight: 800;
            color: #78716C;
            transition: all 0.25s ease;
        }
        .dt-track-step.done .dt-track-dot {
            background: #15803D;
            border-color: #15803D;
            color: #FFFFFF;
            box-shadow: 0 0 8px rgba(21, 128, 61, 0.35);
        }
        .dt-track-step.active .dt-track-dot {
            background: linear-gradient(135deg, #B8860B 0%, #D4AF37 100%);
            border-color: #8A681F;
            color: #111827;
            box-shadow: 0 0 12px rgba(212,175,55,0.7);
            transform: scale(1.08);
        }
        .dt-track-title {
            font-size: 11.5px;
            font-weight: 700;
            color: #181512;
        }
        .dt-track-sub {
            font-size: 10.5px;
            color: #64748B;
            margin-top: 2px;
        }
        .dt-track-highlight-row {
            background: #FAF5E8 !important;
            border-left: 3px solid #8A681F !important;
        }
        @media (max-width: 700px) {
            .dt-track-timeline {
                flex-direction: column;
                gap: 16px;
            }
            .dt-track-timeline::before, .dt-track-progress {
                display: none;
            }
            .dt-track-step {
                display: flex;
                align-items: center;
                gap: 12px;
                text-align: left;
            }
            .dt-track-dot {
                margin: 0;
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
                        <span>Multi-Carrier Tracking Hub</span>
                        <span class="adm-badge gold" style="font-size:0.68rem;">Carrier live tracking unavailable</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Review tracking identifiers and fulfillment status saved on orders. No live carrier feed is connected. This page searches the latest <?= (int)$trackingOrderLimit ?> non-cancelled orders; use the order list to find older records.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px;">
                    <a href="/admin/shipping/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Shipping Suite</span>
                    </a>
                </div>
            </div>

            <!-- Search Bar Card -->
            <div class="adm-card" style="margin-bottom:16px;">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title" style="display:flex; align-items:center; gap:8px;">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.3"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        <span>Saved Order Tracking Lookup</span>
                    </h3>
                    <span class="adm-badge" style="background:#DCFCE7; color:#15803D; font-weight:700; font-size:11.5px;">Saved order data</span>
                </div>
                <div style="padding:16px 18px;">
                    <form onsubmit="handleTrackAWB(event)" style="display:flex; gap:10px; flex-wrap:wrap;">
                        <input type="text" id="awbSearchInput" class="adm-form-input" style="flex:1; min-width:240px; height:38px; border:1.5px solid #EAE5D9; border-radius:8px; font-weight:700; padding:0 12px;" value="<?= htmlspecialchars($firstAwb) ?>" placeholder="Search a saved AWB or order number">
                        <button type="submit" class="dt-btn dt-btn-gold" style="height:38px; display:inline-flex; align-items:center; gap:6px;">
                            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#111827" stroke-width="2.8"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            <span>Track Consignment</span>
                        </button>
                    </form>

                    <!-- Active Tracking Dossier -->
                    <div id="trackingResultBox" style="margin-top:20px; background:#FAF8F4; border:1.5px solid #EAE5D9; border-radius:10px; padding:18px;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px; border-bottom:1px solid #EAE5D9; padding-bottom:14px; margin-bottom:16px;">
                            <div>
                                <span style="font-size:11px; color:#64748B; font-weight:700; text-transform:uppercase;">Tracking ID / AWB</span>
                                <div style="font-size:1.15rem; font-weight:900; color:#181512; display:flex; align-items:center; gap:8px; margin-top:2px;">
                                    <span id="activeAwbNumber"><?= htmlspecialchars($firstAwb ?: 'Not recorded') ?></span>
                                    <span id="activeCarrierBadge" class="adm-badge" style="background:#EFF6FF; color:#1D4ED8; font-weight:700;"><?= htmlspecialchars($firstCarrier) ?></span>
                                    <button type="button" class="dt-btn dt-btn-pale" id="copyAwbButton" onclick="copyAwbToClipboard()" title="Copy saved AWB" style="padding:2px 8px; height:24px; font-size:10.5px;" <?= $firstAwb === '' ? 'disabled' : '' ?>>
                                        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                                        <span>Copy</span>
                                    </button>
                                </div>
                                <div style="font-size:11.5px; color:#64748B; margin-top:4px;">
                                    Consignee: <strong id="activeConsigneeName" style="color:#111827;">Not recorded</strong> • Destination: <strong id="activeDestinationCity" style="color:#111827;">Not recorded</strong>
                                </div>
                            </div>
                            <div style="text-align:right;">
                                <span style="font-size:11px; color:#64748B; font-weight:700; text-transform:uppercase;">Saved Fulfillment Status</span>
                                <div id="activeMilestoneText" style="font-size:1rem; font-weight:800; color:#15803D; margin-top:2px;">No order selected</div>
                                <div id="activeOrderRefText" style="font-size:11.5px; color:#64748B; margin-top:4px;">Order: <strong style="color:#8A681F;">—</strong></div>
                            </div>
                        </div>

                        <!-- Step Timeline -->
                        <div class="dt-track-timeline">
                            <div id="trackProgressBar" class="dt-track-progress" style="width:0%;"></div>
                            <div id="trackStep1" class="dt-track-step active">
                                <div class="dt-track-dot">1</div>
                                <div class="dt-track-title">Order saved</div>
                                <div id="trackSub1" class="dt-track-sub">Saved order status</div>
                            </div>
                            <div id="trackStep2" class="dt-track-step">
                                <div class="dt-track-dot">2</div>
                                <div class="dt-track-title">Dispatched</div>
                                <div id="trackSub2" class="dt-track-sub">Carrier event unavailable</div>
                            </div>
                            <div id="trackStep3" class="dt-track-step">
                                <div class="dt-track-dot">3</div>
                                <div class="dt-track-title">In Transit</div>
                                <div id="trackSub3" class="dt-track-sub">Carrier event unavailable</div>
                            </div>
                            <div id="trackStep4" class="dt-track-step">
                                <div class="dt-track-dot">4</div>
                                <div class="dt-track-title">Delivered</div>
                                <div id="trackSub4" class="dt-track-sub">Saved delivered status</div>
                            </div>
                        </div>

                        <!-- Actions & External Link Row -->
                        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; margin-top:20px; padding-top:14px; border-top:1px solid #EAE5D9;">
                            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                                <a id="externalCarrierLink" href="#" hidden target="_blank" rel="noopener noreferrer" class="dt-btn dt-btn-pale" style="text-decoration:none; height:30px; font-size:11.5px; display:inline-flex; align-items:center; gap:5px;">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                                    <span id="externalCarrierLinkText">External carrier page</span>
                                </a>
                                <a id="viewOrderDetailsLink" href="/admin/orders/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:30px; font-size:11.5px; display:inline-flex; align-items:center; gap:5px;">
                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                                    <span>View Full Order Dossier</span>
                                </a>
                            </div>
                            <div style="display:flex; align-items:center; gap:8px;">
                                <span style="font-size:11px; color:#64748B; font-weight:700;">Admin-set status:</span>
                                <button type="button" id="btnMarkDispatched" class="dt-btn dt-btn-pale" onclick="quickUpdateStatus('dispatched')" <?= $shippingOrders === [] ? 'disabled' : '' ?> style="height:28px; font-size:11px; padding:0 8px;">Mark Dispatched</button>
                                <button type="button" id="btnMarkShipped" class="dt-btn dt-btn-pale" onclick="quickUpdateStatus('shipped')" <?= $shippingOrders === [] ? 'disabled' : '' ?> style="height:28px; font-size:11px; padding:0 8px;">Mark Shipped</button>
                                <button type="button" id="btnMarkDelivered" class="dt-btn dt-btn-emerald" onclick="quickUpdateStatus('delivered')" <?= $shippingOrders === [] ? 'disabled' : '' ?> style="height:28px; font-size:11px; padding:0 10px; color:#FFFFFF;">Mark Delivered</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Active Dispatches Table Card -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title" style="display:flex; align-items:center; gap:8px;">
                        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.3"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                        <span>Saved Orders &amp; Fulfillment Status</span>
                    </h3>
                    <span class="adm-badge" style="background:#FAF5E8; color:#8A681F; border:1px solid #D4AF37; font-weight:800; font-size:11.5px;">Latest <?= count($shippingOrders) ?> / <?= (int)$trackingOrderLimit ?> Orders</span>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table" id="dispatchesTable">
                        <thead>
                            <tr>
                                <th>Order Ref</th>
                                <th>Consignee</th>
                                <th>Carrier &amp; AWB</th>
                                <th>Destination</th>
                                <th>Order Value</th>
                                <th>Status Checkpoint</th>
                                <th style="text-align:right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($shippingOrders)): ?>
                                <?php foreach ($shippingOrders as $so): ?>
                                    <?php
                                        $orderRef = trim((string)($so['order_number'] ?? '')) ?: 'Not recorded';
                                        $awb = trim((string)($so['tracking_number'] ?? ''));
                                        if ($awb === '') $awb = 'Not recorded';
                                        $carrier = trim((string)($so['courier_name'] ?? '')) ?: 'Not recorded';
                                        $st = strtolower(trim((string)($so['fulfillment_status'] ?? ($so['order_status'] ?? ''))));
                                        if ($st === '') $st = 'not_recorded';
                                        $badgeClass = 'info';
                                        if (in_array($st, ['pending', 'processing', 'unfulfilled'])) $badgeClass = 'warning';
                                        elseif (in_array($st, ['cancelled', 'returned', 'failed'], true)) $badgeClass = 'danger';
                                    ?>
                                    <tr id="row-order-<?= (int)$so['id'] ?>" data-awb="<?= htmlspecialchars($awb) ?>" data-order-id="<?= (int)$so['id'] ?>">
                                        <td>
                                            <a href="/admin/orders/view.php?id=<?= rawurlencode((string)($so['order_number'] ?? '')) ?>" style="color:#8A681F; font-weight:800; text-decoration:none;">
                                                #<?= htmlspecialchars($orderRef) ?>
                                            </a>
                                        </td>
                                        <td>
                                            <div style="font-weight:700; color:#181512;"><?= htmlspecialchars($so['customer_name'] ?? 'Not recorded') ?></div>
                                            <?php if (!empty($so['consignee_phone'])): ?>
                                                <div style="font-size:11px; color:#64748B;"><?= htmlspecialchars((string)($so['display_phone'] ?? $so['consignee_phone'])) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <code style="background:#FAF5E8; padding:2px 6px; border-radius:4px; color:#8A681F; font-weight:700; font-size:11.5px;"><?= htmlspecialchars($awb) ?></code>
                                            <div style="font-size:11px; color:#64748B; margin-top:2px;"><?= htmlspecialchars($carrier) ?></div>
                                        </td>
                                        <td><?= htmlspecialchars((string)($so['destination_city'] ?? 'Not recorded')) ?></td>
                                        <td>
                                            <div style="font-weight:800; color:#181512; display:flex; align-items:center; gap:2px;">
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                                <span><?= isset($so['total_amount']) && is_numeric($so['total_amount']) ? number_format((float)$so['total_amount'], 2) : 'Not recorded' ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="adm-badge <?= $badgeClass ?>" id="tableStatusBadge_<?= (int)$so['id'] ?>"><?= ucfirst(htmlspecialchars(str_replace('_', ' ', $st))) ?></span>
                                        </td>
                                        <td style="text-align:right;">
                                            <button type="button" class="dt-btn dt-btn-pale dt-btn-sm" onclick="quickTrack(<?php echo htmlspecialchars(json_encode((string)($awb), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?= (int)$so['id'] ?>)">Track</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php elseif (!$trackingDataAvailable): ?>
                                <tr><td colspan="7" style="text-align:center; padding:32px; color:#92400E;">Order data is unavailable; check the database connection.</td></tr>
                            <?php else: ?>
                                <tr><td colspan="7" style="text-align:center; padding:32px; color:#64748B;">No saved orders were found in the available result set.</td></tr>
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
window.DT_SHIPPING_ORDERS = <?php echo json_encode($shippingOrders, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
window.DT_SHIPPING_INITIAL_SELECTION = <?php echo json_encode($initialTrackingSelection, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
var currentTrackedOrder = null;

function renderTelemetry(order) {
    if (!order) return;
    currentTrackedOrder = order;
    ['btnMarkDispatched', 'btnMarkShipped', 'btnMarkDelivered'].forEach(function(id) {
        var button = document.getElementById(id);
        if (button) button.disabled = false;
    });

    var awb = String(order.tracking_number || order.awb_number || '').trim();
    var hasAwb = awb !== '' && !['—', '-', 'not recorded', 'n/a'].includes(awb.toLowerCase());
    if (!hasAwb) awb = 'Not recorded';
    var carrier = String(order.courier_name || order.courier_partner || '').trim() || 'Not recorded';
    var consignee = String(order.customer_name || '').trim() || 'Not recorded';
    var city = String(order.destination_city || '').trim() || 'Not recorded';
    var st = String(order.fulfillment_status || order.order_status || '').trim().toLowerCase() || 'not_recorded';
    var orderRef = String(order.order_number || '').trim() || 'Not recorded';
    var searchIn = document.getElementById('awbSearchInput');

    var awbEl = document.getElementById('activeAwbNumber');
    var carEl = document.getElementById('activeCarrierBadge');
    var conEl = document.getElementById('activeConsigneeName');
    var cityEl = document.getElementById('activeDestinationCity');
    var milesEl = document.getElementById('activeMilestoneText');
    var refEl = document.getElementById('activeOrderRefText');
    if (awbEl) awbEl.textContent = awb;
    if (carEl) carEl.textContent = carrier;
    if (conEl) conEl.textContent = consignee;
    if (cityEl) cityEl.textContent = city;
    if (searchIn) searchIn.value = hasAwb ? awb : orderRef;
    var copyButton = document.getElementById('copyAwbButton');
    if (copyButton) copyButton.disabled = !hasAwb;
    if (refEl) refEl.innerHTML = 'Order: <strong style="color:#8A681F;">' + escapeHtml(orderRef) + '</strong>';
    if (milesEl) milesEl.textContent = st === 'not_recorded' ? 'No saved fulfillment status' : 'Saved order status: ' + st.replace(/_/g, ' ');

    ['trackSub1', 'trackSub2', 'trackSub3', 'trackSub4'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.textContent = 'Saved order status only';
    });

    var progressByStatus = {
        pending: 0, confirmed: 0, unfulfilled: 0, processing: 0,
        packed: 1, dispatched: 2, shipped: 3, in_transit: 3,
        out_for_delivery: 3, delivered: 4
    };
    var currentStep = progressByStatus[st];
    var steps = [1, 2, 3, 4].map(function(n) { return document.getElementById('trackStep' + n); });
    steps.forEach(function(step, index) {
        if (!step) return;
        step.classList.remove('done', 'active');
        if (typeof currentStep === 'number') {
            if (index < currentStep) step.classList.add('done');
            else if (index === currentStep && currentStep < 4) step.classList.add('active');
        }
    });
    var progress = document.getElementById('trackProgressBar');
    if (progress) progress.style.width = (typeof currentStep === 'number' ? [0, 25, 50, 75, 100][currentStep] : 0) + '%';

    var extLink = document.getElementById('externalCarrierLink');
    var extText = document.getElementById('externalCarrierLinkText');
    var carrierKey = carrier.toLowerCase();
    var trackUrl = '';
    if (hasAwb && carrierKey.indexOf('delhivery') !== -1) {
        trackUrl = 'https://www.delhivery.com/track/package/' + encodeURIComponent(awb);
    } else if (hasAwb && (carrierKey.indexOf('bluedart') !== -1 || carrierKey.indexOf('blue dart') !== -1)) {
        trackUrl = 'https://www.bluedart.com/tracking?trackNumber=' + encodeURIComponent(awb);
    } else if (hasAwb && carrierKey.indexOf('dtdc') !== -1) {
        trackUrl = 'https://www.dtdc.in/';
    } else if (hasAwb && carrierKey.indexOf('vrl') !== -1) {
        trackUrl = 'https://www.vrlgroup.in/';
    } else if (hasAwb && carrierKey.indexOf('tci') !== -1) {
        trackUrl = 'https://tcil.com/tcil/tracking.html';
    }
    if (extLink) {
        if (trackUrl) {
            extLink.href = trackUrl;
            extLink.hidden = false;
        } else {
            extLink.href = '#';
            extLink.hidden = true;
        }
    }
    if (extText) extText.textContent = 'Open external carrier page';

    var viewLink = document.getElementById('viewOrderDetailsLink');
    var orderIdentifier = String(order.order_number || order.id || '');
    if (viewLink && orderIdentifier) viewLink.href = '/admin/orders/view.php?id=' + encodeURIComponent(orderIdentifier);
    document.querySelectorAll('#dispatchesTable tbody tr').forEach(function(row) {
        row.classList.remove('dt-track-highlight-row');
    });
    if (order.id) {
        var selectedRow = document.getElementById('row-order-' + order.id);
        if (selectedRow) selectedRow.classList.add('dt-track-highlight-row');
    }
}

function clearTrackingDossier(message) {
    currentTrackedOrder = null;
    var values = {
        activeAwbNumber: 'Not recorded',
        activeCarrierBadge: 'Not recorded',
        activeConsigneeName: 'Not recorded',
        activeDestinationCity: 'Not recorded',
        activeMilestoneText: message || 'No saved order matches this AWB or order number',
        activeOrderRefText: 'Order: Not recorded'
    };
    Object.keys(values).forEach(function(id) {
        var element = document.getElementById(id);
        if (element) element.textContent = values[id];
    });
    ['trackSub1', 'trackSub2', 'trackSub3', 'trackSub4'].forEach(function(id) {
        var element = document.getElementById(id);
        if (element) element.textContent = 'No saved order selected';
    });
    [1, 2, 3, 4].forEach(function(number) {
        var step = document.getElementById('trackStep' + number);
        if (step) step.classList.remove('done', 'active');
    });
    var progress = document.getElementById('trackProgressBar');
    if (progress) progress.style.width = '0%';
    var copyButton = document.getElementById('copyAwbButton');
    if (copyButton) copyButton.disabled = true;
    var externalLink = document.getElementById('externalCarrierLink');
    if (externalLink) { externalLink.href = '#'; externalLink.hidden = true; }
    var viewLink = document.getElementById('viewOrderDetailsLink');
    if (viewLink) viewLink.href = '/admin/orders/';
    ['btnMarkDispatched', 'btnMarkShipped', 'btnMarkDelivered'].forEach(function(id) {
        var button = document.getElementById(id);
        if (button) button.disabled = true;
    });
    document.querySelectorAll('#dispatchesTable tbody tr').forEach(function(row) {
        row.classList.remove('dt-track-highlight-row');
    });
}

function handleTrackAWB(e) {
    if (e && e.preventDefault) e.preventDefault();
    var inputEl = document.getElementById('awbSearchInput');
    var input = inputEl ? inputEl.value.trim() : '';
    if (!input) return;

    var orders = window.DT_SHIPPING_ORDERS || [];
    var match = orders.find(function(order) {
        var savedAwb = String(order.tracking_number || order.awb_number || '').toLowerCase();
        return (savedAwb && savedAwb === input.toLowerCase())
            || (order.order_number && String(order.order_number).toLowerCase() === input.toLowerCase());
    });

    if (match) {
        renderTelemetry(match);
        if (typeof window.showToast === 'function') window.showToast('Saved order record found. Carrier live tracking is unavailable.');
        return;
    }
    clearTrackingDossier('No saved order matches this AWB or order number');
    if (typeof window.showToast === 'function') window.showToast('No match in the latest <?= (int)$trackingOrderLimit ?> non-cancelled orders. Check the full order list for older records.', 'error');
}

function quickTrack(awb, orderId) {
    var orders = window.DT_SHIPPING_ORDERS || [];
    var match = orders.find(function(order) { return Number(order.id) === Number(orderId); });
    if (!match) {
        if (typeof window.showToast === 'function') window.showToast('Saved order record is unavailable.', 'error');
        return;
    }
    renderTelemetry(match);
    window.scrollTo({ top: 120, behavior: 'smooth' });
}

function quickUpdateStatus(newStatus) {
    if (!currentTrackedOrder || !currentTrackedOrder.id) {
        if (typeof window.showToast === 'function') {
            window.showToast('Please select an active order from the table to update status.');
        }
        return;
    }

    var orderId = currentTrackedOrder.id;
    var carrier = String(currentTrackedOrder.courier_name || currentTrackedOrder.courier_partner || '').trim();
    var tracking = String(currentTrackedOrder.tracking_number || currentTrackedOrder.awb_number || '').trim();
    if (['—', '-', 'not recorded', 'n/a'].includes(tracking.toLowerCase())) tracking = '';
    if (['dispatched', 'shipped'].includes(newStatus) && (!tracking || !carrier || carrier === 'Not recorded')) {
        if (typeof window.showToast === 'function') window.showToast('Save a carrier-issued AWB and carrier name before marking this order dispatched or shipped.', 'error');
        return;
    }

    window.dtAdminFetch('/api/orders.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'update_status',
            order_id: orderId,
            status: newStatus,
            courier_name: carrier,
            tracking_number: tracking
        })
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
        if (res && res.success) {
            currentTrackedOrder.fulfillment_status = newStatus;
            currentTrackedOrder.order_status = newStatus;
            renderTelemetry(currentTrackedOrder);

            // Update badge in table
            var badgeEl = document.getElementById('tableStatusBadge_' + orderId);
            if (badgeEl) {
                badgeEl.textContent = newStatus.charAt(0).toUpperCase() + newStatus.slice(1).replace('_', ' ');
                badgeEl.className = 'adm-badge ' + (newStatus === 'delivered' ? 'success' : 'warning');
            }

            if (typeof window.showToast === 'function') {
                window.showToast('Order #' + orderId + ' updated to ' + newStatus.toUpperCase());
            }
        } else {
            if (typeof window.showToast === 'function') {
                window.showToast('Failed to update status: ' + ((res && (res.error || res.message)) || 'The server returned an invalid response.'), 'error');
            }
        }
    })
    .catch(function(err) {
        console.error('Update status error:', err);
        if (typeof window.showToast === 'function') {
            window.showToast('Status update request failed: ' + (err && err.message ? err.message : 'Network or server error.'), 'error');
        }
    });
}

function copyAwbToClipboard() {
    var awb = document.getElementById('activeAwbNumber')?.textContent || '';
    if (!awb || ['—', '-', 'not recorded', 'n/a'].includes(awb.trim().toLowerCase())) return;
    navigator.clipboard.writeText(awb).then(function() {
        if (typeof window.showToast === 'function') {
            window.showToast('AWB copied to clipboard: ' + awb);
        }
    }).catch(function() {});
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, function(m) {
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
    });
}

// Initialize with first consignment
document.addEventListener('DOMContentLoaded', function() {
    var orders = window.DT_SHIPPING_ORDERS || [];
    var initialSelection = window.DT_SHIPPING_INITIAL_SELECTION || { requested: false, order_id: null };
    if (initialSelection.requested) {
        var requestedOrder = initialSelection.order_id
            ? orders.find(function(order) { return Number(order.id) === Number(initialSelection.order_id); })
            : null;
        if (requestedOrder) renderTelemetry(requestedOrder);
        else clearTrackingDossier('No saved order matches the requested tracking link');
        return;
    }
    if (orders.length > 0) {
        renderTelemetry(orders[0]);
    }
});
</script>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
