<?php
/* Require the admin guard before handling shipping requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * index.php - DT Brand's Admin Shipping Module
 * Section 27: Shipping Admin Architecture & Logistics Suite
 * DT Brand's & Jai Hanuman Tex — Surat Logistics Depot
 */
require_once __DIR__ . '/../../src/Database.php';

use DTBrand\Database;

$page_title = "Shipping Logistics & Courier Hub";
$active_nav = "shipping";
$active_subnav = "shipments";

$pdo = Database::getConnection();
$dashboardOrderLimit = 100;
$shipmentsList = [];
$dashboardAvailable = false;
$trackedCount = 0;
$totalDispatches = 0;
$inTransitCount = 0;
$deliveredCount = 0;
$exceptionCount = 0;

if ($pdo !== null && !Database::isMockMode()) {
    try {
        $stmt = $pdo->query("SELECT * FROM `orders` ORDER BY id DESC LIMIT " . $dashboardOrderLimit);
        $orders = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $dashboardAvailable = true;
        foreach ($orders as $s) {
            $f = strtolower(trim((string)($s['fulfillment_status'] ?? ($s['order_status'] ?? ($s['status'] ?? '')))));
            $savedTracking = trim((string)($s['tracking_number'] ?? ''));
            if ($savedTracking === '') $savedTracking = trim((string)($s['awb_number'] ?? ''));
            $hasTracking = $savedTracking !== '' && !in_array(strtolower($savedTracking), ['—', '-', 'not recorded', 'n/a'], true);
            if ($hasTracking || in_array($f, ['processing', 'packed', 'dispatched', 'in_transit', 'out_for_delivery', 'shipped', 'delivered', 'returned', 'cancelled', 'failed'], true)) {
                $shipmentsList[] = $s;
            }
            if ($hasTracking) $trackedCount++;
            if ($f === 'dispatched' || $f === 'in_transit' || $f === 'out_for_delivery' || $f === 'shipped') {
                $inTransitCount++;
            } elseif ($f === 'delivered') {
                $deliveredCount++;
            } elseif ($f === 'returned' || $f === 'cancelled' || $f === 'failed') {
                $exceptionCount++;
            }
        }
        $totalDispatches = $trackedCount;
    } catch (\Throwable $e) {
        error_log('Shipping dashboard orders unavailable: ' . $e->getMessage());
    }
}

$rupeeSvg = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; display:inline-block;"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shipping Logistics &amp; Courier Hub - DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <style>
        .dt-filter-pill {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            border-radius: 20px;
            padding: 5px 12px;
            font-size: 12px;
            font-weight: 600;
            color: #4B5563;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .dt-filter-pill:hover, .dt-filter-pill.active {
            background: #FAF5E8;
            border-color: #8A681F;
            color: #8A681F;
            font-weight: 700;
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
                        <span>Shipping Logistics &amp; Courier Hub</span>
                        <span class="adm-badge gold">Carrier integrations not connected</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Review saved order tracking details and fulfillment statuses. Carrier live tracking is not connected.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="/admin/shipping/labels.php" class="dt-btn dt-btn-gold" style="text-decoration:none; height:32px; font-size:12px; font-weight:800; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                        <span>Address Sheets</span>
                    </a>
                    <a href="/admin/shipping/tracking.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>
                        <span>Saved Tracking</span>
                    </a>
                    <a href="/admin/shipping/zones.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="1 6 1 22 8 18 16 22 23 18 23 2 16 6 8 2 1 6"></polygon><line x1="8" y1="2" x2="8" y2="18"></line><line x1="16" y1="6" x2="16" y2="22"></line></svg>
                        <span>Zones</span>
                    </a>
                    <a href="/admin/shipping/rates.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path></svg>
                        <span>Rate Matrix</span>
                    </a>
                    <a href="/admin/shipping/exceptions.php" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#DC2626" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
                        <span>NDR Exceptions</span>
                    </a>
                </div>
            </div>

            <div role="note" style="margin:0 0 14px; padding:10px 14px; border:1px solid #EAE5D9; border-radius:8px; background:#FAF8F4; color:#475569; font-size:12px;">
                Dashboard counts and shipment rows are based on the latest <?= (int)$dashboardOrderLimit ?> saved orders. They are not all-time totals; older orders are outside this dashboard view.
            </div>

            <!-- KPI Metric Cards -->
            <div class="adm-kpi-grid">
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Saved AWB / Tracking</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $dashboardAvailable ? $totalDispatches . ' Orders' : '—' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up"><?= $dashboardAvailable ? 'Saved tracking identifiers' : 'Database unavailable' ?></span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Orders in Shipping Workflow</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $dashboardAvailable ? count($shipmentsList) : '—' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up"><?= $dashboardAvailable ? 'Saved orders only' : 'Database unavailable' ?></span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Saved In-Transit Status</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $dashboardAvailable ? $inTransitCount . ' Orders' : '—' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up">No carrier live feed</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Delivered Orders</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $dashboardAvailable ? $deliveredCount . ' Orders' : '—' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up">Saved order status</span>
                    </div>
                </div>
            </div>

            <!-- Shipments Table Card -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                    <h3 class="adm-card-title"><span>Saved Shipping Orders</span></h3>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <button type="button" onclick="window.dtDownloadCsv('/admin/orders/export.php?download=1&amp;format=csv', 'dtbrand-orders.csv')" class="dt-btn dt-btn-pale" style="height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                            <span>Export Orders CSV</span>
                        </button>
                    </div>
                </div>

                <!-- Instant Search & Status Filter Bar -->
                <div style="padding:12px 18px; border-bottom:1px solid #E5E7EB; background:#FAF8F4; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                    <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
                        <button type="button" class="dt-filter-pill active" onclick="filterShipments('all', this)">All (<?= $dashboardAvailable ? count($shipmentsList) : '—' ?>)</button>
                        <button type="button" class="dt-filter-pill" onclick="filterShipments('active', this)">In Transit (<?= $dashboardAvailable ? $inTransitCount : '—' ?>)</button>
                        <button type="button" class="dt-filter-pill" onclick="filterShipments('delivered', this)">Delivered (<?= $dashboardAvailable ? $deliveredCount : '—' ?>)</button>
                        <button type="button" class="dt-filter-pill" onclick="filterShipments('exception', this)">Returned / Cancelled (<?= $dashboardAvailable ? $exceptionCount : '—' ?>)</button>
                    </div>
                    <div style="position:relative; width:260px;">
                        <input type="text" id="shipmentSearchInput" placeholder="Search AWB, Order #, Customer..." oninput="searchShipments(this.value)" style="width:100%; border:1px solid #D1D5DB; border-radius:6px; padding:6px 10px 6px 30px; font-size:12.5px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#9CA3AF" stroke-width="2.2" style="position:absolute; left:9px; top:8px; pointer-events:none;"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    </div>
                </div>

                <?php if (!$dashboardAvailable): ?>
                    <div role="status" style="padding:18px; color:#92400E; background:#FFFBEB; border:1px solid #FDE68A; border-radius:8px; margin:12px;">Order data is unavailable. Check the database connection; no sample shipments are shown.</div>
                <?php elseif (empty($shipmentsList)): ?>
                    <div role="status" style="padding:18px; color:#475569;">No saved orders currently have shipping workflow status or a tracking identifier.</div>
                <?php else: ?>
                <div class="adm-table-responsive">
                    <table class="adm-table" id="shipmentsTable">
                        <thead>
                            <tr>
                                <th>AWB / Tracking #</th>
                                <th>Order Number</th>
                                <th>Courier Partner</th>
                                <th>Customer &amp; City</th>
                                <th>Channel</th>
                                <th>Order Value</th>
                                <th>Tracking Status</th>
                                <th style="text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($shipmentsList as $sh): ?>
                                <?php
                                $tracking = trim((string)($sh['tracking_number'] ?? ''));
                                if ($tracking === '') $tracking = trim((string)($sh['awb_number'] ?? ''));
                                $trackingRecorded = $tracking !== '' && !in_array(strtolower($tracking), ['—', '-', 'not recorded', 'n/a'], true);
                                if (!$trackingRecorded) $tracking = 'Not recorded';
                                $orderNum = trim((string)($sh['order_number'] ?? '')) ?: 'Not recorded';
                                $courier = trim((string)($sh['courier_name'] ?? ($sh['courier_partner'] ?? ''))) ?: 'Not recorded';
                                $customer = trim((string)($sh['customer_name'] ?? ($sh['customer'] ?? ''))) ?: 'Not recorded';
                                $city = $sh['shipping_city'] ?? '';
                                $fStatus = strtolower(trim((string)($sh['fulfillment_status'] ?? ($sh['order_status'] ?? ($sh['status'] ?? '')))));
                                if ($fStatus === '') $fStatus = 'not_recorded';
                                $badgeClass = $fStatus === 'delivered' ? 'success' : ($fStatus === 'cancelled' || $fStatus === 'returned' || $fStatus === 'failed' ? 'danger' : 'info');
                                $orderTotal = isset($sh['total_amount']) && is_numeric($sh['total_amount']) ? (float)$sh['total_amount'] : null;
                                $orderId = (int)($sh['id'] ?? 0);
                                
                                $externalTrackUrl = '';
                                if ($trackingRecorded && stripos($courier, 'delhivery') !== false) {
                                    $externalTrackUrl = 'https://track.delhivery.com/?wbn=' . urlencode($tracking);
                                } elseif ($trackingRecorded && stripos($courier, 'bluedart') !== false) {
                                    $externalTrackUrl = 'https://www.bluedart.com/tracking';
                                } elseif ($trackingRecorded && stripos($courier, 'tci') !== false) {
                                    $externalTrackUrl = 'https://tcil.com/tcil/tracking.html';
                                } elseif ($trackingRecorded && stripos($courier, 'dtdc') !== false) {
                                    $externalTrackUrl = 'https://tracking.dtdc.com/ct/track';
                                }
                                ?>
                                <tr data-status="<?= htmlspecialchars($fStatus) ?>" data-text="<?= strtolower(htmlspecialchars($tracking . ' ' . $orderNum . ' ' . $courier . ' ' . $customer . ' ' . $city)) ?>">
                                    <td>
                                        <code style="font-size:11.5px; background:#FAF5E8; padding:3px 7px; border-radius:4px; color:#8A681F; font-weight:700; border:1px solid #D4AF37; letter-spacing:0.5px;"><?= htmlspecialchars($tracking) ?></code>
                                    </td>
                                    <td>
                                        <?php if ($orderId > 0): ?><a href="/admin/orders/view.php?id=<?= rawurlencode($orderNum) ?>" style="color:#111827; font-weight:700; text-decoration:none;">
                                            <?= htmlspecialchars($orderNum) ?>
                                        </a><?php else: ?><?= htmlspecialchars($orderNum) ?><?php endif; ?>
                                    </td>
                                    <td>
                                        <span style="font-weight:600; color:#181512; font-size:12.5px;"><?= htmlspecialchars($courier) ?></span>
                                    </td>
                                    <td>
                                        <div style="font-weight:600; color:#181512;"><?= htmlspecialchars($customer) ?></div>
                                        <?php if (!empty($city)): ?>
                                            <div style="font-size:11px; color:#64748B;"><?= htmlspecialchars($city) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="adm-badge gold"><?= strtoupper(htmlspecialchars((string)($sh['channel'] ?? 'Not recorded'))) ?></span>
                                    </td>
                                    <td>
                                        <span style="font-weight:700; color:#111827; font-size:12.5px; display:inline-flex; align-items:center; gap:2px;">
                                            <?= $orderTotal !== null ? $rupeeSvg . ' ' . number_format($orderTotal, 2) : 'Not recorded' ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="adm-badge <?= $badgeClass ?>" style="text-transform:capitalize;"><?= str_replace('_', ' ', $fStatus) ?></span>
                                    </td>
                                    <td style="text-align:right;">
                                        <div style="display:inline-flex; gap:5px;">
                                            <a class="dt-btn dt-btn-gold" style="height:26px; padding:0 8px; font-size:11px; text-decoration:none; display:inline-flex; align-items:center; gap:4px; font-weight:800;" href="/admin/shipping/tracking.php?order_id=<?= $orderId ?>&awb=<?= urlencode($trackingRecorded ? $tracking : '') ?>">
                                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>
                                                <span>Saved Status</span>
                                            </a>
                                            <a class="dt-btn dt-btn-pale" style="height:26px; padding:0 8px; font-size:11px; text-decoration:none; display:inline-flex; align-items:center; gap:4px; font-weight:700;" href="/admin/shipping/labels.php?order_id=<?= $orderId ?>" title="Open internal address sheet">
                                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                                                <span>Address sheet</span>
                                            </a>
                                            <?php if ($externalTrackUrl !== ''): ?><a class="dt-btn dt-btn-pale" style="height:26px; padding:0 6px; font-size:11px; text-decoration:none; display:inline-flex; align-items:center;" target="_blank" rel="noopener" title="Open external carrier tracking page" href="<?= htmlspecialchars($externalTrackUrl) ?>">
                                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
                                            </a><?php else: ?><span class="adm-badge" title="Tracking link unavailable without a saved AWB and known carrier">No carrier link</span><?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script>
var activeStatusFilter = 'all';
var currentSearchQuery = '';

function filterShipments(status, btn) {
    activeStatusFilter = status;
    document.querySelectorAll('.dt-filter-pill').forEach(function(p) { p.classList.remove('active'); });
    btn.classList.add('active');
    applyShipmentFilters();
}

function searchShipments(q) {
    currentSearchQuery = (q || '').trim().toLowerCase();
    applyShipmentFilters();
}

function applyShipmentFilters() {
    var rows = document.querySelectorAll('#shipmentsTable tbody tr');
    rows.forEach(function(row) {
        var status = (row.getAttribute('data-status') || '').toLowerCase();
        var text = (row.getAttribute('data-text') || '');

        var statusMatch = false;
        if (activeStatusFilter === 'all') {
            statusMatch = true;
        } else if (activeStatusFilter === 'active') {
            statusMatch = (status === 'dispatched' || status === 'in_transit' || status === 'out_for_delivery' || status === 'shipped');
        } else if (activeStatusFilter === 'delivered') {
            statusMatch = (status === 'delivered');
        } else if (activeStatusFilter === 'exception') {
            statusMatch = (status === 'returned' || status === 'cancelled' || status === 'failed');
        }

        var searchMatch = true;
        if (currentSearchQuery !== '') {
            searchMatch = (text.indexOf(currentSearchQuery) !== -1);
        }

        row.style.display = (statusMatch && searchMatch) ? '' : 'none';
    });
}
</script>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
