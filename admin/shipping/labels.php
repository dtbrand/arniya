<?php
/* Require the admin guard before handling shipping requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * labels.php — Internal shipment address sheet (not a carrier label)
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/DispatchOriginSettings.php';

use DTBrand\Database;
use DTBrand\DispatchOriginSettings;

$page_title = "Shipping Labels & Dispatch Manifest Studio";
$active_nav = "shipping";
$active_subnav = "labels";

$rawOrderId = $_GET['order_id'] ?? '';
$orderIdValid = is_string($rawOrderId) && strlen($rawOrderId) <= 100;
$orderId = $orderIdValid ? trim($rawOrderId) : '';
$pdo = Database::getConnection();
$orderList = [];
$selectedOrder = null;
$ordersReadStatus = Database::isMockMode() ? 'demo' : ($pdo === null ? 'unavailable' : 'query_error');

if ($pdo !== null && !Database::isMockMode()) {
    try {
        $stmt = $pdo->query("SELECT * FROM `orders` ORDER BY id DESC LIMIT 50");
        $orderList = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $ordersReadStatus = $orderList === [] ? 'empty' : 'available';
    } catch (\Throwable $e) {
        error_log('Shipping label order lookup failed: ' . $e->getMessage());
        $ordersReadStatus = 'query_error';
    }
}

if (!empty($orderId)) {
    foreach ($orderList as $o) {
        if ((string)$o['id'] === $orderId || (string)($o['order_number'] ?? '') === $orderId) {
            $selectedOrder = $o;
            break;
        }
    }
}

if ($orderId === '' && $orderIdValid && !$selectedOrder && !empty($orderList)) {
    $selectedOrder = $orderList[0];
}
$orderSelectionMissing = $orderId !== '' && !$selectedOrder && $ordersReadStatus === 'available';

$savedOrderNumber = trim((string)($selectedOrder['order_number'] ?? ''));
$orderNum = $selectedOrder ? ($savedOrderNumber !== '' ? $savedOrderNumber : ('DTB-' . str_pad((string)$selectedOrder['id'], 6, '0', STR_PAD_LEFT))) : 'Not recorded';
$awb = trim((string)($selectedOrder['tracking_number'] ?? '')) ?: trim((string)($selectedOrder['awb_number'] ?? ''));
$courier = trim((string)($selectedOrder['courier_name'] ?? $selectedOrder['courier_partner'] ?? '')) ?: 'Not assigned';
$buyerName = trim((string)($selectedOrder['customer_name'] ?? '')) ?: 'Not recorded';
$buyerPhone = trim((string)($selectedOrder['customer_phone'] ?? '')) ?: 'Not recorded';
$shippingAddress = trim((string)($selectedOrder['shipping_address'] ?? '')) ?: 'Not recorded';
$orderTotal = isset($selectedOrder['total_amount']) && is_numeric($selectedOrder['total_amount']) ? (float)$selectedOrder['total_amount'] : null;
$payMethod = trim((string)($selectedOrder['payment_method'] ?? ''));
$isCod = $payMethod !== '' && (stripos($payMethod, 'cod') !== false || stripos($payMethod, 'cash on delivery') !== false);

preg_match('/\b\d{6}\b/', $shippingAddress, $pinMatch);
$pincode = $pinMatch[0] ?? 'Not recorded';
$dispatchOrigin = DispatchOriginSettings::load(Database::isMockMode() ? null : $pdo, [
    'name' => getenv('BUSINESS_NAME') ?: '',
    'address' => getenv('BUSINESS_ADDRESS') ?: '',
    'gstin' => getenv('BUSINESS_GSTIN') ?: '',
    'phone' => getenv('BUSINESS_PHONE') ?: ''
]);
$sellerName = $dispatchOrigin['name'];
$sellerAddress = $dispatchOrigin['address'];
$sellerGstin = $dispatchOrigin['gstin'];
$sellerPhone = $dispatchOrigin['phone'];

$rupeeSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; display:inline-block;"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shipping Labels &amp; Barcode Studio — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&family=Libre+Barcode+39+Text&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <style>
        /* Thermal 4x6 Label Container */
        .dt-thermal-label {
            width: 420px;
            min-height: 590px;
            background: #FFFFFF;
            border: 2px solid #111827;
            border-radius: 4px;
            margin: 0 auto;
            padding: 16px;
            box-sizing: border-box;
            font-family: 'Inter', sans-serif;
            color: #111827;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            position: relative;
        }

        .dt-label-header {
            border-bottom: 2px solid #111827;
            padding-bottom: 10px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
        }

        .dt-label-brand-title {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-weight: 900;
            font-size: 15px;
            letter-spacing: -0.02em;
            color: #111827;
            margin: 0;
            line-height: 1.2;
        }

        .dt-label-brand-sub {
            font-size: 9.5px;
            color: #4B5563;
            margin: 2px 0 0 0;
            font-weight: 600;
        }

        .dt-label-section {
            border-bottom: 1.5px solid #111827;
            padding: 8px 0;
            font-size: 11px;
        }

        .dt-barcode-box {
            text-align: center;
            padding: 10px 0 6px 0;
            border-bottom: 2px solid #111827;
        }

        .dt-barcode-text {
            font-family: monospace;
            font-weight: 800;
            font-size: 14px;
            letter-spacing: 2px;
            margin-top: 4px;
            color: #111827;
        }

        .dt-label-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            border-bottom: 1.5px solid #111827;
        }

        .dt-label-cell {
            padding: 8px;
            font-size: 11px;
        }

        .dt-label-cell:first-child {
            border-right: 1.5px solid #111827;
        }

        .dt-label-tag {
            font-weight: 800;
            font-size: 13px;
            padding: 4px 8px;
            display: inline-block;
            border: 1.5px solid #111827;
            text-align: center;
        }

        /* Print Media Styles for 4x6 / A4 */
        @media print {
            body * {
                visibility: hidden;
            }
            .adm-sidebar, .adm-header, .adm-page-head, .dt-label-controls, .adm-footer {
                display: none !important;
            }
            #thermalLabelPrintArea, #thermalLabelPrintArea * {
                visibility: visible;
            }
            #thermalLabelPrintArea {
                position: absolute;
                left: 0;
                top: 0;
                width: 4in;
                height: 6in;
                margin: 0;
                padding: 10px;
                border: none !important;
                box-shadow: none !important;
            }
            @page {
                size: 4in 6in;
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
            <?php if (!$orderIdValid): ?>
            <div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">The requested order selector is invalid. Choose an order from the list.</div>
            <?php elseif ($ordersReadStatus === 'demo'): ?>
            <div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;font-weight:600;">Demo mode: saved order records are not connected, so no sample order is shown or printable.</div>
            <?php elseif ($ordersReadStatus === 'unavailable' || $ordersReadStatus === 'query_error'): ?>
            <div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #FECACA;border-radius:10px;background:#FEF2F2;color:#991B1B;font-weight:600;">Saved orders could not be read. An empty list cannot be confirmed; printing is disabled.</div>
            <?php elseif ($ordersReadStatus === 'empty'): ?>
            <div role="status" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #CBD5E1;border-radius:10px;background:#F8FAFC;color:#334155;font-weight:600;">No saved orders were found.</div>
            <?php elseif ($orderSelectionMissing): ?>
            <div role="alert" class="adm-alert" style="margin:0 0 18px;padding:12px 16px;border:1px solid #FDE68A;border-radius:10px;background:#FFFBEB;color:#713F12;font-weight:600;">That order is not in the latest 50 saved orders. Choose one from the list.</div>
            <?php endif; ?>

            <div class="adm-page-head dt-label-controls" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:16px;">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title" style="display:flex; align-items:center; gap:8px; margin:0;">
                        <span>Shipment Address Sheet</span>
                        <span class="adm-badge gold">Internal use only</span>
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0 0; color:#64748B; font-size:0.82rem;">Print saved recipient details. This page does not generate a carrier label or barcode.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="/admin/shipping/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>All Shipments</span>
                    </a>
                    <button type="button" class="dt-btn dt-btn-gold" style="height:32px; font-size:12px; font-weight:800; display:inline-flex; align-items:center; gap:6px;" onclick="window.print()" <?= $selectedOrder ? '' : 'disabled' ?>>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#111827" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                        <span>Print Address Sheet</span>
                    </button>
                </div>
            </div>

            <!-- Selector Toolbar -->
            <div class="adm-card dt-label-controls" style="margin-bottom:20px; padding:14px 18px; background:#FAF8F4; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <label style="font-size:12px; font-weight:700; color:#374151;">Select saved order (latest 50):</label>
                    <select onchange="location.href='/admin/shipping/labels.php?order_id=' + this.value;" style="border:1px solid #D1D5DB; border-radius:6px; padding:6px 12px; font-size:12.5px; font-weight:700; color:#111827; background:#FFFFFF;">
                        <?php if ($orderList === []): ?><option value=""><?= $ordersReadStatus === 'empty' ? 'No saved orders' : 'Order list unavailable' ?></option><?php endif; ?>
                        <?php foreach ($orderList as $ol): ?>
                            <?php $oid = $ol['id']; $onum = $ol['order_number'] ?? ('DTB-' . $oid); ?>
                            <option value="<?= $oid ?>" <?= ((string)$oid === (string)($selectedOrder['id'] ?? '') || $onum === ($selectedOrder['order_number'] ?? '')) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($onum, ENT_QUOTES, 'UTF-8') ?> — <?= htmlspecialchars((string)($ol['customer_name'] ?? 'Not recorded'), ENT_QUOTES, 'UTF-8') ?> (₹<?= isset($ol['total_amount']) && is_numeric($ol['total_amount']) ? number_format((float)$ol['total_amount'], 2) : 'Not recorded' ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="font-size:12px; font-weight:700; color:#8A681F; display:inline-flex; align-items:center; gap:6px;">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 14 14"></polyline></svg>
                    <span><?= $selectedOrder ? 'Saved order selected' : 'No saved order available' ?></span>
                </div>
            </div>

            <!-- Print Preview Section -->
            <div style="padding:20px 0; background:#F8FAFC; border-radius:12px; border:1px solid #E2E8F0; text-align:center;">
                <div id="thermalLabelPrintArea" class="dt-thermal-label">
                    <!-- Brand & Courier Header -->
                    <div class="dt-label-header">
                        <div style="text-align:left;">
                            <h2 class="dt-label-brand-title">DT BRAND'S &amp; JAI HANUMAN TEX</h2>
                            <p class="dt-label-brand-sub">INTERNAL ADDRESS SHEET • NOT A CARRIER LABEL</p>
                            <p style="font-size:9px; color:#4B5563; margin:2px 0 0 0;">GSTIN: <?= htmlspecialchars($sellerGstin, ENT_QUOTES, 'UTF-8') ?> | Contact: <?= htmlspecialchars($sellerPhone, ENT_QUOTES, 'UTF-8') ?></p>
                        </div>
                        <div style="text-align:right;">
                                <div style="font-weight:900; font-size:14px; text-transform:uppercase;"><?= htmlspecialchars($courier, ENT_QUOTES, 'UTF-8') ?></div>
                            <span class="dt-label-tag" style="margin-top:4px; font-size:11px; background:#F8FAFC; color:#334155;">
                                <?= htmlspecialchars($payMethod !== '' ? strtoupper($payMethod) : 'PAYMENT NOT RECORDED', ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </div>

                    <!-- Carrier barcode is not generated by this app. -->
                    <div class="dt-barcode-box">
                        <div style="font-weight:700; color:#64748B;">Carrier barcode: Not generated</div>
                        <div class="dt-barcode-text"><?= htmlspecialchars($awb !== '' ? $awb : 'Tracking reference not recorded', ENT_QUOTES, 'UTF-8') ?></div>
                        <div style="font-size:10px; color:#4B5563; font-weight:600;">Saved tracking reference only</div>
                    </div>

                    <!-- Routing Pincode & Order Ref -->
                    <div class="dt-label-grid">
                        <div class="dt-label-cell" style="text-align:left;">
                            <span style="font-size:9.5px; font-weight:700; color:#64748B; text-transform:uppercase;">Destination PIN</span>
                            <div style="font-size:22px; font-weight:900; letter-spacing:1px; margin-top:2px;"><?= htmlspecialchars($pincode, ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                        <div class="dt-label-cell" style="text-align:right;">
                            <span style="font-size:9.5px; font-weight:700; color:#64748B; text-transform:uppercase;">Order Reference</span>
                            <div style="font-size:15px; font-weight:800; margin-top:4px; font-family:monospace;"><?= htmlspecialchars($orderNum) ?></div>
                        </div>
                    </div>

                    <!-- Ship To / Consignee Details -->
                    <div class="dt-label-section" style="text-align:left;">
                        <div style="font-size:9.5px; font-weight:800; color:#64748B; text-transform:uppercase; margin-bottom:4px;">SHIP TO / RECIPIENT:</div>
                        <div style="font-weight:900; font-size:14px; color:#111827; margin-bottom:2px;"><?= htmlspecialchars($buyerName) ?></div>
                            <div style="font-size:11px; line-height:1.4; color:#1F2937; margin-bottom:4px; font-weight:500;">
                            <?= nl2br(htmlspecialchars($shippingAddress, ENT_QUOTES, 'UTF-8')) ?>
                        </div>
                        <div style="font-weight:700; font-size:12px; color:#111827;">Phone: <?= htmlspecialchars($buyerPhone) ?></div>
                    </div>

                    <!-- Consignment Specifications -->
                    <div class="dt-label-grid">
                        <div class="dt-label-cell" style="text-align:left;">
                            <div style="font-size:9.5px; font-weight:700; color:#64748B;">CONSIGNMENT WEIGHT</div>
                            <div style="font-weight:800; font-size:12px; margin-top:2px;">Not recorded</div>
                            <div style="font-size:9.5px; font-weight:700; color:#64748B; margin-top:4px;">DIMENSIONS</div>
                            <div style="font-weight:800; font-size:11px;">Not recorded</div>
                        </div>
                        <div class="dt-label-cell" style="text-align:right;">
                            <div style="font-size:9.5px; font-weight:700; color:#64748B;">COLLECTIBLE AMOUNT</div>
                            <div style="font-size:18px; font-weight:900; margin-top:2px; display:inline-flex; align-items:center; gap:2px;">
                                <?= $isCod && $orderTotal !== null ? $rupeeSvg . ' ' . number_format($orderTotal, 2) : ($isCod ? 'Not recorded' : ($payMethod !== '' ? 'Not applicable' : 'Not recorded')) ?>
                            </div>
                            <div style="font-size:9.5px; font-weight:700; color:#64748B; margin-top:4px;">ORDER DATE</div>
                            <div style="font-weight:800; font-size:11px;"><?= htmlspecialchars(!empty($selectedOrder['created_at']) ? date('d-M-Y', strtotime($selectedOrder['created_at'])) : 'Not recorded', ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    </div>

                    <!-- Shipper Return Address -->
                    <div style="text-align:left; padding-top:8px; font-size:9.5px; color:#4B5563; line-height:1.3;">
                        <strong>SHIPPER:</strong><br>
                        <?= htmlspecialchars($sellerName, ENT_QUOTES, 'UTF-8') ?><br>
                        <?= nl2br(htmlspecialchars($sellerAddress, ENT_QUOTES, 'UTF-8')) ?><br>
                        Contact: <?= htmlspecialchars($sellerPhone, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
</body>
</html>
