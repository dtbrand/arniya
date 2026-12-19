<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * returns.php — Return Merchandise Authorization (RMA) Management
 * DT Brand's & Jai Hanuman Tex
 */
$page_title = "Return Requests & RMA Management";
$active_nav = "orders";
$active_subnav = "returns";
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
    <link rel="stylesheet" href="/admin/orders/assets/css/orders.css?v=<?= @filemtime(__DIR__ . '/assets/css/orders.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/order-list.css?v=<?= @filemtime(__DIR__ . '/assets/css/order-list.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/order-status.css?v=<?= @filemtime(__DIR__ . '/assets/css/order-status.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/orders/assets/css/returns.css?v=<?= @filemtime(__DIR__ . '/assets/css/returns.css') ?: '3.2.1' ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content" style="padding: 14px 18px; width: 100%; max-width: 100%; box-sizing: border-box;">
            
            <div class="dt-orders-container">
                <div class="dt-orders-head">
                    <div class="dt-orders-title-group">
                        <h1 class="dt-orders-title">
                            <span>Return Merchandise Authorizations (RMA)</span>
                            <span class="dt-title-counter-badge">
                                <span class="dt-counter-dot" style="background:#B45309; box-shadow:0 0 0 2px rgba(180,83,9,0.2);"></span>
<?php
require_once __DIR__ . '/../../src/Database.php';
$returns_list = [];
$returnCounts = ['all' => 0, 'requested' => 0, 'approved' => 0, 'received' => 0, 'completed' => 0];
$returnAmounts = ['all' => 0.0, 'pending' => 0.0, 'approved' => 0.0, 'settled' => 0.0];
$returnAmountCounts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'settled' => 0];
$returnRupeeSvg = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px;margin-right:3px"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
$returnLoadError = false;
$returnDataAvailable = false;
$returnStatusMap = [
    'requested' => ['pending', 'Pending Review', 'requested'],
    'approved' => ['confirmed', 'Approved for Pickup', 'approved'],
    'pickup_scheduled' => ['confirmed', 'Pickup Details Recorded', 'approved'],
    'received' => ['shipped', 'Received at Depot', 'received'],
    'inspected' => ['shipped', 'Inspection Complete', 'received'],
    'refunded' => ['delivered', 'Marked Refunded (Payout Unverified)', 'completed'],
    'replaced' => ['delivered', 'Replaced', 'completed'],
    'rejected' => ['cancelled', 'Rejected', 'completed']
];
try {
    $returnPdo = \DTBrand\Database::getConnection();
    if ($returnPdo !== null && !\DTBrand\Database::isMockMode()) {
        $returnStmt = $returnPdo->query('SELECT r.*, c.city AS customer_city FROM order_returns r LEFT JOIN customers c ON c.id = r.customer_id WHERE EXISTS (SELECT 1 FROM orders o WHERE o.id = r.order_id AND o.order_number = r.order_number) ORDER BY r.id DESC');
        if ($returnStmt === false) {
            throw new \RuntimeException('Return list query did not return a result.');
        }
        $returnRows = $returnStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($returnRows as $record) {
            $rawStatus = strtolower((string)($record['status'] ?? 'requested'));
            $mapped = $returnStatusMap[$rawStatus] ?? ['pending', 'Needs Status Review', 'requested'];
            $pickupStatuses = ['pickup_scheduled', 'received', 'inspected', 'refunded', 'replaced'];
            $savedCarrier = trim((string)($record['courier_partner'] ?? ''));
            $savedAwb = trim((string)($record['awb_number'] ?? ''));
            $pickupEvidenceSaved = in_array($rawStatus, $pickupStatuses, true) && $savedCarrier !== '' && $savedAwb !== '';
            $refundAmount = isset($record['refund_amount']) && is_numeric($record['refund_amount']) && (float)$record['refund_amount'] > 0
                ? (float)$record['refund_amount']
                : null;
            $reasonLabels = [
                'fabric_defect' => 'Fabric Defect', 'size_misfit' => 'Size Misfit',
                'color_variation' => 'Color Variation', 'wrong_item' => 'Wrong Item',
                'damaged_in_transit' => 'Damaged in Transit', 'customer_cancelled' => 'Customer Cancelled'
            ];
            $returns_list[] = [
                'id' => (string)($record['return_number'] ?? $record['id']),
                'database_id' => (int)$record['id'],
                'order_id' => (string)($record['order_number'] ?? ''),
                'type' => (string)($record['return_type'] ?? 'refund'),
                'type_label' => ucfirst(str_replace('_', ' ', (string)($record['return_type'] ?? 'return'))),
                'customer' => (string)($record['customer_name'] ?? 'Customer'),
                'contact' => (string)($record['customer_phone'] ?? ''),
                'city' => trim((string)($record['customer_city'] ?? '')) ?: 'Not recorded',
                'product' => (int)($record['items_count'] ?? 0) > 0
                    ? 'Order quantity: ' . (int)$record['items_count'] . '; affected items not individually recorded'
                    : 'Order quantity not recorded; affected items not individually recorded',
                'sku' => 'Not recorded',
                'reason' => (string)($record['reason_details'] ?: ($reasonLabels[$record['reason'] ?? ''] ?? 'Return requested')),
                'amount' => $refundAmount,
                'status' => $mapped[0],
                'raw_status' => $rawStatus,
                'status_label' => $mapped[1],
                'tab' => $mapped[2],
                'date' => !empty($record['created_at']) ? date('d M Y', strtotime((string)$record['created_at'])) : 'Not recorded',
                'carrier' => $pickupEvidenceSaved ? $savedCarrier : 'Not assigned',
                'awb' => $pickupEvidenceSaved ? $savedAwb : 'Not assigned',
                'note' => (string)($record['admin_notes'] ?: ($record['reason_details'] ?? 'No notes recorded')),
                'video_duration' => 'No evidence stored',
                'qc_status' => 'Not recorded'
            ];
            $returnCounts['all']++;
            $returnCounts[$mapped[2]]++;
            if ($refundAmount !== null) {
                $returnAmounts['all'] += $refundAmount;
                $returnAmountCounts['all']++;
                if ($mapped[2] === 'requested') {
                    $returnAmounts['pending'] += $refundAmount;
                    $returnAmountCounts['pending']++;
                }
                if ($mapped[2] === 'approved') {
                    $returnAmounts['approved'] += $refundAmount;
                    $returnAmountCounts['approved']++;
                }
                if (in_array($rawStatus, ['refunded', 'replaced'], true)) {
                    $returnAmounts['settled'] += $refundAmount;
                    $returnAmountCounts['settled']++;
                }
            }
        }
        $returnDataAvailable = true;
    } else {
        $returnLoadError = true;
    }
} catch (Throwable $returnLoadException) {
    $returnLoadError = true;
    $returnDataAvailable = false;
    $returns_list = [];
    $returnCounts = ['all' => 0, 'requested' => 0, 'approved' => 0, 'received' => 0, 'completed' => 0];
    $returnAmounts = ['all' => 0.0, 'pending' => 0.0, 'approved' => 0.0, 'settled' => 0.0];
    $returnAmountCounts = ['all' => 0, 'pending' => 0, 'approved' => 0, 'settled' => 0];
    error_log('RMA list could not be loaded: ' . $returnLoadException->getMessage());
}
?>
                                <strong><?php echo $returnDataAvailable ? number_format($returnCounts['all']) : '&mdash;'; ?></strong> <?php echo $returnDataAvailable ? 'Recorded RMAs' : 'Returns unavailable'; ?>
                            </span>
                        </h1>
                        <p class="dt-orders-subtitle">Review saved return requests, record inspection outcomes, and store courier references for pickups arranged outside this portal. This page does not book carrier pickups or issue refunds or replacements.</p>
                    </div>
                    <div class="dt-orders-actions">
                        <a href="/admin/orders/index.php" class="dt-btn dt-btn-pale">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="15 18 9 12 15 6"></polyline></svg>
                            <span>Back to Orders</span>
                        </a>
                    </div>
                </div>

                <?php if (!$returnDataAvailable): ?>
                    <div class="dt-card" role="alert" style="padding:16px 20px; border-left:3px solid #B91C1C; color:#7F1D1D;">
                        Return records are unavailable because the database could not be confirmed. No zero counts are being reported.
                    </div>
                <?php else: ?>
                <?php $current_tab = isset($_GET['tab']) && in_array($_GET['tab'], ['requested', 'approved', 'received', 'completed'], true) ? $_GET['tab'] : 'all'; ?>
                <!-- Returns Subnav -->
                <div class="dt-orders-subnav">
                    <a href="/admin/orders/returns.php" class="dt-orders-subnav-pill <?php echo $current_tab === 'all' ? 'active' : ''; ?>">All Returns <small><?php echo $returnCounts['all']; ?></small></a>
                    <a href="/admin/orders/returns.php?tab=requested" class="dt-orders-subnav-pill <?php echo $current_tab === 'requested' ? 'active' : ''; ?>">Requested <small><?php echo $returnCounts['requested']; ?></small></a>
                    <a href="/admin/orders/returns.php?tab=approved" class="dt-orders-subnav-pill <?php echo $current_tab === 'approved' ? 'active' : ''; ?>">Approved / Pickup Details <small><?php echo $returnCounts['approved']; ?></small></a>
                    <a href="/admin/orders/returns.php?tab=received" class="dt-orders-subnav-pill <?php echo $current_tab === 'received' ? 'active' : ''; ?>">Depot Inspection <small><?php echo $returnCounts['received']; ?></small></a>
                    <a href="/admin/orders/returns.php?tab=completed" class="dt-orders-subnav-pill <?php echo $current_tab === 'completed' ? 'active' : ''; ?>">Completed <small><?php echo $returnCounts['completed']; ?></small></a>
                </div>

                <!-- Return Table Panel -->
                <?php include __DIR__ . '/components/return-panel.php'; ?>
                <?php endif; ?>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/orders/assets/js/orders.js?v=<?= @filemtime(__DIR__ . '/assets/js/orders.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/returns.js?v=<?= @filemtime(__DIR__ . '/assets/js/returns.js') ?: '3.2.1' ?>"></script>
</body>
</html>
