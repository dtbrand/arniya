<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * refunds.php — Refund Management & Credit Notes Ledger
 * DT Brand's & Jai Hanuman Tex — Live Database Wiring
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';

$page_title = "Refund Management & Credit Notes";
$active_nav = "orders";
$active_subnav = "refunds";

$refundOrders = [];
$refundLedgerByOrder = [];
$refundReconciliationByOrder = [];
$totalSettled = 0;
$settledCount = 0;
$pendingCount = 0;
$pendingApproval = 0;
$gatewayFollowupCount = 0;
$gatewayFollowupValue = 0.0;
$creditFollowupCount = 0;
$creditFollowupValue = 0.0;
$refundLedgerAvailable = false;
$refundReconciliationAvailable = false;
$refundDataAvailable = false;
$refundLoadError = false;
$refundReviewStatuses = [
    'refund_ledger_missing',
    'refund_amount_mismatch',
    'refund_order_status_mismatch',
    'duplicate_capture_review',
    'late_payment_refund_review',
    'duplicate_utr_review',
];

try {
    $pdo = \DTBrand\Database::getConnection();
    if ($pdo !== null && !\DTBrand\Database::isMockMode()) {
        try {
            $ledgerStmt = $pdo->query("SELECT order_number, COUNT(*) AS refund_count, COALESCE(SUM(amount), 0) AS refund_amount, MAX(created_at) AS refund_date FROM payment_transactions WHERE status = 'refunded' GROUP BY order_number");
            if (!$ledgerStmt instanceof \PDOStatement) {
                throw new \RuntimeException('Refund ledger query did not return a statement.');
            }
            $ledgerRows = $ledgerStmt->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($ledgerRows as $refundRow) {
                $refundLedgerByOrder[(string)$refundRow['order_number']] = $refundRow;
            }
            $refundLedgerAvailable = true;
        } catch (\Throwable $ledgerError) {
            // Legacy installs may lack the payment ledger; order status alone is not settlement proof.
            $refundLoadError = true;
            $refundLedgerAvailable = false;
            $refundLedgerByOrder = [];
            error_log('Refund settlement ledger unavailable: ' . $ledgerError->getMessage());
        }
        $refundOrderFilter = "o.payment_status IN ('refunded', 'partially_refunded')
               OR COALESCE(o.notes, '') LIKE '%[paid_order_cancel_refund_required]%'
               OR COALESCE(o.notes, '') LIKE '%[late_payment_after_cancel_refund_required]%'";
        if ($refundLedgerAvailable) {
            $refundOrderFilter .= " OR EXISTS (
                   SELECT 1 FROM payment_transactions refund_tx
                   WHERE refund_tx.order_number = o.order_number
                     AND refund_tx.status = 'refunded'
               )";
        }
        $stmt = $pdo->query("
            SELECT o.*, c.name as buyer_name, c.phone as buyer_phone, c.type as buyer_type, c.city as buyer_city 
            FROM orders o 
            LEFT JOIN customers c ON o.customer_id = c.id 
            WHERE ({$refundOrderFilter})
            ORDER BY o.id DESC
        ");
        if (!$stmt instanceof \PDOStatement) {
            throw new \RuntimeException('Refund orders query did not return a statement.');
        }
        $refundOrders = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $refundDataAvailable = true;

        // Settlement controls rely on the shared payment reconciliation rules:
        // a refund row alone does not prove that the full order was refunded.
        $refundReconciliationAvailable = $refundLedgerAvailable;
        if ($refundReconciliationAvailable && $refundOrders !== []) {
            $orderNumbers = [];
            foreach ($refundOrders as $refundOrder) {
                $orderNumber = trim((string)($refundOrder['order_number'] ?? ''));
                if ($orderNumber !== '') $orderNumbers[$orderNumber] = $orderNumber;
            }
            foreach (array_chunk(array_values($orderNumbers), 500) as $orderNumberChunk) {
                $reconciliation = \DTBrand\PaymentManager::reconcileOrders([
                    'order_numbers' => $orderNumberChunk,
                    'limit' => count($orderNumberChunk),
                ]);
                if (empty($reconciliation['available'])) {
                    $refundReconciliationAvailable = false;
                    $refundReconciliationByOrder = [];
                    break;
                }
                foreach (($reconciliation['records'] ?? []) as $record) {
                    $orderNumber = (string)($record['order_number'] ?? '');
                    if ($orderNumber !== '') $refundReconciliationByOrder[$orderNumber] = $record;
                }
            }
            if ($refundReconciliationAvailable && count($refundReconciliationByOrder) !== count($orderNumbers)) {
                $refundReconciliationAvailable = false;
                $refundReconciliationByOrder = [];
            }
            if (!$refundReconciliationAvailable) $refundLoadError = true;
        }
        
        foreach ($refundOrders as $ro) {
            $amt = (float)($ro['total_amount'] ?? 0);
            $paySt = strtolower($ro['payment_status'] ?? '');
            $orderRefundLedger = $refundLedgerByOrder[(string)($ro['order_number'] ?? '')] ?? null;
            $orderReconciliation = $refundReconciliationByOrder[(string)($ro['order_number'] ?? '')] ?? null;
            $reconciliationStatus = strtolower((string)($orderReconciliation['status'] ?? ''));
            $requiresRefundReview = in_array($reconciliationStatus, $refundReviewStatuses, true);
            $needsRefund = strpos((string)($ro['notes'] ?? ''), '[paid_order_cancel_refund_required]') !== false
                || strpos((string)($ro['notes'] ?? ''), '[late_payment_after_cancel_refund_required]') !== false;
            $hasRefundLedger = (int)($orderRefundLedger['refund_count'] ?? 0) > 0;
            if ($reconciliationStatus === 'refunded_recorded') {
                $totalSettled += (float)($orderRefundLedger['refund_amount'] ?? 0);
                $settledCount++;
            } elseif ($needsRefund || ($refundLedgerAvailable && in_array($paySt, ['refunded', 'partially_refunded'], true)) || $requiresRefundReview) {
                $pendingValue = $amt;
                if ($reconciliationStatus === 'partial_refund_recorded') {
                    $pendingValue = max(0.0, $amt - (float)($orderRefundLedger['refund_amount'] ?? 0));
                } elseif ((float)($orderReconciliation['discrepancy_amount'] ?? 0) > 0) {
                    $pendingValue = (float)$orderReconciliation['discrepancy_amount'];
                }
                $pendingApproval += $pendingValue;
                $pendingCount++;
                $method = strtolower((string)($ro['payment_method'] ?? ''));
                if (strpos($method, 'credit') !== false || strpos($method, 'ledger') !== false) {
                    $creditFollowupCount++;
                    $creditFollowupValue += $pendingValue;
                } elseif (strpos($method, 'razorpay') !== false || strpos($method, 'cashfree') !== false || strpos($method, 'upi') !== false) {
                    $gatewayFollowupCount++;
                    $gatewayFollowupValue += $pendingValue;
                }
            }
        }
    }
} catch (\Throwable $e) {
    $refundOrders = [];
    $refundDataAvailable = false;
    $refundLedgerAvailable = false;
    $refundReconciliationAvailable = false;
    $refundLedgerByOrder = [];
    $refundReconciliationByOrder = [];
    $totalSettled = 0;
    $settledCount = 0;
    $pendingCount = 0;
    $pendingApproval = 0;
    $gatewayFollowupCount = 0;
    $gatewayFollowupValue = 0.0;
    $creditFollowupCount = 0;
    $creditFollowupValue = 0.0;
    $refundLoadError = true;
}
$refundFollowupMetricsAvailable = $refundDataAvailable && $refundLedgerAvailable && $refundReconciliationAvailable;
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
    <link rel="stylesheet" href="/admin/orders/assets/css/refunds.css?v=<?= @filemtime(__DIR__ . '/assets/css/refunds.css') ?: '3.2.1' ?>">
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
                            <span>Refunds &amp; Credit Notes Ledger</span>
                            <span class="dt-title-counter-badge">
                                <span class="dt-counter-dot" style="background:#8A681F; box-shadow:0 0 0 2px rgba(138,104,31,0.2);"></span>
                                <strong style="display:inline-flex; align-items:center;"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; margin-right:2px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg><?php echo ($refundLedgerAvailable && $refundReconciliationAvailable) ? number_format($totalSettled) : '—'; ?></strong> <?= ($refundLedgerAvailable && $refundReconciliationAvailable) ? 'Fully reconciled' : 'Settlement unavailable' ?>
                            </span>
                        </h1>
                        <p class="dt-orders-subtitle">Review saved refund statuses against payment transaction records. This queue does not issue payouts.</p>
                    </div>
                    <div class="dt-orders-actions">
                        <a href="/admin/orders/index.php" class="dt-btn dt-btn-pale">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="15 18 9 12 15 6"></polyline></svg>
                            <span>Back to Orders</span>
                        </a>
                        <button type="button" class="dt-btn dt-btn-pale" disabled title="A verified server-side refund payout workflow is not configured" style="opacity:.65;cursor:not-allowed;">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="#181512" stroke-width="2.4"><path d="M12 5v14M5 12h14"></path></svg>
                            <span>Refund payout unavailable</span>
                        </button>
                    </div>
                </div>

                <!-- 4-Card Refund Executive Metrics Ribbon -->
                <div class="dt-refunds-kpi-grid">
                    <div class="dt-master-kpi-card active">
                        <div class="dt-kpi-header">
                            <span class="dt-kpi-tag">TOTAL SETTLED VOLUME</span>
                            <div class="dt-kpi-icon-pill gold">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                            </div>
                        </div>
                        <div class="dt-kpi-number-wrap">
                            <span class="dt-kpi-main-number" style="display:inline-flex; align-items:center; gap:2px;">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                <span><?php echo ($refundLedgerAvailable && $refundReconciliationAvailable) ? number_format($totalSettled) : '—'; ?></span>
                            </span>
                            <span class="dt-kpi-trend-pill <?= ($refundLedgerAvailable && $refundReconciliationAvailable) ? 'up' : 'amber' ?>"><?= ($refundLedgerAvailable && $refundReconciliationAvailable) ? 'Reconciliation Available' : 'Reconciliation Unavailable' ?></span>
                        </div>
                        <div class="dt-kpi-footer">
                            <span><?php echo $refundDataAvailable ? count($refundOrders) : '—'; ?> Total Records</span>
                            <span class="dt-kpi-arrow"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg></span>
                        </div>
                    </div>

                    <div class="dt-master-kpi-card">
                        <div class="dt-kpi-header">
                            <span class="dt-kpi-tag">PENDING REFUND FOLLOW-UP</span>
                            <div class="dt-kpi-icon-pill amber">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.3"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                            </div>
                        </div>
                        <div class="dt-kpi-number-wrap">
                            <span class="dt-kpi-main-number" style="display:inline-flex; align-items:center; gap:2px;">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                <span><?php echo $refundFollowupMetricsAvailable ? number_format($pendingApproval) : '—'; ?></span>
                            </span>
                            <span class="dt-kpi-trend-pill amber"><?= $refundFollowupMetricsAvailable ? 'Order &amp; Ledger Reconciled' : 'Follow-up Totals Unavailable' ?></span>
                        </div>
                        <div class="dt-kpi-footer">
                            <span>Value requiring order and ledger review</span>
                            <span class="dt-kpi-arrow"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg></span>
                        </div>
                    </div>

                    <div class="dt-master-kpi-card">
                        <div class="dt-kpi-header">
                            <span class="dt-kpi-tag">GATEWAY REFUND FOLLOW-UP</span>
                            <div class="dt-kpi-icon-pill blue">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
                            </div>
                        </div>
                        <div class="dt-kpi-number-wrap">
                            <span class="dt-kpi-main-number" style="display:inline-flex; align-items:center; gap:2px;">
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                <span><?php echo $refundFollowupMetricsAvailable ? number_format($gatewayFollowupValue) : '—'; ?></span>
                            </span>
                            <span class="dt-kpi-trend-pill blue"><?php echo $refundFollowupMetricsAvailable ? number_format($gatewayFollowupCount) . ' Cases' : 'Data unavailable'; ?></span>
                        </div>
                        <div class="dt-kpi-footer">
                            <span>Gateway-method value requiring follow-up</span>
                            <span class="dt-kpi-arrow"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg></span>
                        </div>
                    </div>

                    <div class="dt-master-kpi-card">
                        <div class="dt-kpi-header">
                            <span class="dt-kpi-tag">CREDIT PAYMENT FOLLOW-UP</span>
                            <div class="dt-kpi-icon-pill emerald">
                                <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                            </div>
                        </div>
                        <div class="dt-kpi-number-wrap">
                            <span class="dt-kpi-main-number"><?php echo $refundFollowupMetricsAvailable ? number_format($creditFollowupCount) . ' Cases' : '—'; ?></span>
                            <span class="dt-kpi-trend-pill emerald"><?php echo $refundFollowupMetricsAvailable ? 'Review required' : 'Data unavailable'; ?></span>
                        </div>
                        <div class="dt-kpi-footer">
                            <span style="display:inline-flex; align-items:center; gap:2px;">
                                <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                <span><?php echo $refundFollowupMetricsAvailable ? number_format($creditFollowupValue) : '—'; ?> Credit-method order value</span>
                            </span>
                            <span class="dt-kpi-arrow"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg></span>
                        </div>
                    </div>
                </div>

                <?php if ($refundLoadError): ?>
                <div role="status" style="margin:10px 0;padding:10px 14px;border:1px solid #F59E0B;border-radius:8px;background:#FFFBEB;color:#713F12;font-size:12px;font-weight:700;">
                    Refund evidence is partially unavailable. A case is marked settled only when the recorded refund total matches the order and reconciliation has no review flags. Check unknown cases in All Refunds.
                </div>
                <?php endif; ?>

                <!-- Interactive Subnav Filter Pills -->
                <div class="dt-refund-subnav">
                    <button type="button" onclick="window.DT_REFUNDS.filterByStatus('all', this)" class="dt-refund-subnav-pill active">All Refunds <small><?php echo $refundDataAvailable ? count($refundOrders) : '—'; ?></small></button>
                    <button type="button" onclick="window.DT_REFUNDS.filterByStatus('pending', this)" class="dt-refund-subnav-pill">Pending Follow-up <small><?php echo $refundFollowupMetricsAvailable ? $pendingCount : '—'; ?></small></button>
                    <button type="button" onclick="window.DT_REFUNDS.filterByStatus('processing', this)" class="dt-refund-subnav-pill">Gateway Follow-up <small><?php echo $refundFollowupMetricsAvailable ? $gatewayFollowupCount : '—'; ?></small></button>
                    <button type="button" onclick="window.DT_REFUNDS.filterByStatus('settled', this)" class="dt-refund-subnav-pill">Refund Fully Reconciled <small><?php echo ($refundLedgerAvailable && $refundReconciliationAvailable) ? $settledCount : '—'; ?></small></button>
                </div>

                <!-- Toolbar & Debounced Live Search -->
                <div class="dt-refund-toolbar">
                    <div class="dt-refund-toolbar-left">
                        <input type="text" id="refundSearchInput" oninput="window.DT_REFUNDS.handleSearch(this.value)" placeholder="Search Refund ID, Order ID, Customer, UTR..." class="dt-order-search-input" style="height:36px; padding-left:12px; width:100%; border-radius:6px; box-sizing:border-box;">
                        <button type="button" onclick="document.getElementById('refundSearchInput').value=''; window.DT_REFUNDS.handleSearch('');" style="position:absolute; right:8px; top:50%; transform:translateY(-50%); border:none; background:transparent; cursor:pointer; color:#94A3B8; font-size:12px;" title="Clear Search"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:block;"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg></button>
                    </div>
                    <div class="dt-refund-toolbar-right">
                        <!-- Filter by saved order payment method; refund payout channels are not recorded here. -->
                        <select id="paymentMethodFilterSelect" onchange="window.DT_REFUNDS.filterByMethod(this.value)" class="dt-order-search-input" style="height:36px; font-weight:700; border-radius:6px; min-width:180px;">
                            <option value="all">All Payment Methods</option>
                            <option value="upi">Direct UPI</option>
                            <option value="razorpay">Razorpay</option>
                            <option value="cashfree">Cashfree</option>
                            <option value="bank_transfer">Bank Transfer</option>
                            <option value="wallet">Wallet</option>
                            <option value="credit">B2B Credit</option>
                            <option value="cod">Cash on Delivery</option>
                            <option value="whatsapp">WhatsApp Order</option>
                            <option value="not_recorded">Not recorded</option>
                        </select>

                        <!-- Hide / Show Columns Options Dropdown (Like Orders Section) -->
                        <div class="dt-col-dropdown-wrap" style="position:relative;">
                            <button type="button" class="dt-btn dt-btn-pale" style="height:36px; padding:0 10px; font-size:11.5px; font-weight:700; white-space:nowrap; display:inline-flex; align-items:center; gap:5px;" onclick="window.DT_REFUNDS.toggleColumnMenu(event)" title="Show or Hide Table Columns">
                                <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2">
                                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                                    <line x1="9" y1="3" x2="9" y2="21"></line>
                                    <line x1="15" y1="3" x2="15" y2="21"></line>
                                </svg>
                                <span>Columns</span>
                                <svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 12 15 18 9"></polyline></svg>
                            </button>
                            
                            <div id="refundColumnVisibilityMenu" class="dt-col-menu" style="display:none; position:absolute; right:0; top:calc(100% + 6px); width:230px; background:#FFFFFF; border:1px solid #D4AF37; border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,0.14); padding:10px 12px; z-index:99999;">
                                <div style="font-size:10.5px; font-weight:800; color:#8A681F; text-transform:uppercase; letter-spacing:0.04em; margin-bottom:8px; display:flex; justify-content:space-between; align-items:center; border-bottom:1px dashed #E2DFD7; padding-bottom:6px;">
                                    <span>Toggle Visible Columns</span>
                                    <button type="button" onclick="window.DT_REFUNDS.resetAllColumns()" style="background:none; border:none; font-size:10px; color:#1D4ED8; font-weight:700; cursor:pointer; padding:0;">Reset All</button>
                                </div>
                                <div style="display:flex; flex-direction:column; gap:5px; font-size:11px; color:#1E293B;">
                                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" data-col="col-ref-id" checked onchange="window.DT_REFUNDS.toggleColumn('col-ref-id', this.checked)"> <span>Record Ref</span></label>
                                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" data-col="col-ref-order" checked onchange="window.DT_REFUNDS.toggleColumn('col-ref-order', this.checked)"> <span>Order Ref</span></label>
                                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" data-col="col-ref-customer" checked onchange="window.DT_REFUNDS.toggleColumn('col-ref-customer', this.checked)"> <span>Customer &amp; Consignee</span></label>
                                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" data-col="col-ref-gateway" checked onchange="window.DT_REFUNDS.toggleColumn('col-ref-gateway', this.checked)"> <span>Order Payment Method</span></label>
                                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" data-col="col-ref-amount" checked onchange="window.DT_REFUNDS.toggleColumn('col-ref-amount', this.checked)"> <span style="display:inline-flex; align-items:center;">Amount (<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px;" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>)</span></label>
                                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" data-col="col-ref-status" checked onchange="window.DT_REFUNDS.toggleColumn('col-ref-status', this.checked)"> <span>Settlement Status</span></label>
                                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" data-col="col-ref-settlement" checked onchange="window.DT_REFUNDS.toggleColumn('col-ref-settlement', this.checked)"> <span>Date / UTR Reference</span></label>
                                    <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="checkbox" data-col="col-ref-actions" checked onchange="window.DT_REFUNDS.toggleColumn('col-ref-actions', this.checked)"> <span>Row Actions</span></label>
                                </div>
                            </div>
                        </div>

                        <button type="button" onclick="window.location.reload();" class="dt-btn dt-btn-pale" style="height:36px; padding:0 12px; font-size:11.5px; font-weight:700; white-space:nowrap; display:inline-flex; align-items:center; gap:5px;">
                            <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.3"><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>
                            <span>Refresh</span>
                        </button>
                    </div>
                </div>

                <!-- Master Refund Ledger Table -->
                <div class="dt-order-table-card">
                    <div class="dt-refund-table-wrap">
                        <table class="dt-order-table" id="refundLedgerTable" style="min-width:1080px; width:100%;">
                            <thead>
                                <tr>
                                    <th class="col-ref-id" style="width:100px; white-space:nowrap;">Record Ref</th>
                                    <th class="col-ref-order" style="width:110px; white-space:nowrap;">Order Ref</th>
                                    <th class="col-ref-customer" style="min-width:210px;">Customer &amp; Consignee</th>
                                    <th class="col-ref-gateway" style="min-width:180px;">Order Payment Method</th>
                                    <th class="col-ref-amount" style="width:145px; white-space:nowrap;">Order / Recorded Refund</th>
                                    <th class="col-ref-status" style="width:120px; white-space:nowrap;">Status</th>
                                    <th class="col-ref-settlement" style="width:150px; white-space:nowrap;">Settlement Date / UTR</th>
                                    <th class="col-ref-actions" style="width:250px; text-align:right; white-space:nowrap;">Actions</th>
                                </tr>
                            </thead>
                            <tbody id="refundTableBody">
                                <?php if (empty($refundOrders)): ?>
                                    <tr>
                                        <td colspan="8" style="text-align:center; padding: 48px 16px; background:#FAF8F4; border-radius:12px;">
                                            <svg viewBox="0 0 24 24" width="38" height="38" fill="none" stroke="#8A681F" stroke-width="2" style="margin-bottom:10px;">
                                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                                            </svg>
                                            <h4 style="margin: 0 0 6px 0; font-size: 1.05rem; font-weight: 800; color: #181512;"><?= !$refundDataAvailable ? 'Refund data unavailable' : 'No refund follow-up records found' ?></h4>
                                            <p style="margin: 0 0 16px 0; font-size: 0.82rem; color: #64748B;"><?= !$refundDataAvailable ? 'The order database could not be read. Refresh after database connectivity is restored.' : (!$refundLedgerAvailable ? 'Order records loaded, but payment ledger evidence could not be read; settlement status is unknown.' : 'No orders currently require refund follow-up based on the saved order records.') ?></p>
                                            <a href="/admin/orders/index.php" class="dt-btn dt-btn-gold" style="display:inline-flex; width:auto; padding:8px 20px; font-size:0.82rem; text-decoration:none; margin:0 auto;">
                                                <span>View Live Orders Center <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-left:4px;"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg></span>
                                            </a>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($refundOrders as $ro): 
                                        $refId = (string)($ro['order_number'] ?: ('DTB-' . $ro['id']));
                                        $ordNum = $refId;
                                        $ordNumHtml = htmlspecialchars($refId, ENT_QUOTES, 'UTF-8');
                                        $custName = htmlspecialchars($ro['customer_name'] ?: ($ro['buyer_name'] ?: 'Direct Customer'));
                                        $custPhone = htmlspecialchars($ro['customer_phone'] ?: ($ro['buyer_phone'] ?: ''));
                                        $custCity = htmlspecialchars($ro['buyer_city'] ?: 'Location not recorded', ENT_QUOTES, 'UTF-8');
                                        $paymentMethod = trim((string)($ro['payment_method'] ?? ''));
                                        $paymentMethodKey = strtolower($paymentMethod);
                                        $paymentMethodLabels = [
                                            'direct_upi' => 'Direct UPI', 'upi' => 'UPI',
                                            'razorpay' => 'Razorpay', 'cashfree' => 'Cashfree', 'cashfree_pg' => 'Cashfree',
                                            'bank_transfer' => 'Bank Transfer', 'wallet' => 'Wallet', 'credit' => 'B2B Credit',
                                            'cod' => 'Cash on Delivery', 'cash_on_delivery' => 'Cash on Delivery',
                                            'whatsapp' => 'WhatsApp Order'
                                        ];
                                        $method = htmlspecialchars($paymentMethodLabels[$paymentMethodKey] ?? ($paymentMethod !== '' ? $paymentMethod : 'Not recorded'), ENT_QUOTES, 'UTF-8');
                                        $amount = (float)($ro['total_amount'] ?? 0);
                                        $payStatus = strtolower($ro['payment_status'] ?? '');
                                        $orderRefundLedger = $refundLedgerByOrder[(string)($ro['order_number'] ?? '')] ?? null;
                                        $orderReconciliation = $refundReconciliationByOrder[(string)($ro['order_number'] ?? '')] ?? null;
                                        $reconciliationStatus = strtolower((string)($orderReconciliation['status'] ?? ''));
                                        $requiresRefundReview = in_array($reconciliationStatus, $refundReviewStatuses, true);
                                        $refundLedgerCount = (int)($orderRefundLedger['refund_count'] ?? 0);
                                        $refundLedgerAmount = (float)($orderRefundLedger['refund_amount'] ?? 0);
                                        $isSettled = $reconciliationStatus === 'refunded_recorded';
                                        $isPartialRefund = $reconciliationStatus === 'partial_refund_recorded';
                                        $evidenceUnavailable = !$refundLedgerAvailable || !$refundReconciliationAvailable || $orderReconciliation === null;
                                        $notes = (string)($ro['notes'] ?? '');
                                        $refundRequired = !$isSettled && ($requiresRefundReview || in_array($payStatus, ['refunded', 'partially_refunded'], true) ||
                                            strpos($notes, '[paid_order_cancel_refund_required]') !== false
                                            || strpos($notes, '[late_payment_after_cancel_refund_required]') !== false
                                        );
                                        $paymentMethodKey = strtolower((string)($ro['payment_method'] ?? ''));
                                        $followupGroup = $refundRequired
                                            ? ((strpos($paymentMethodKey, 'credit') !== false || strpos($paymentMethodKey, 'ledger') !== false)
                                                ? 'credit'
                                                : ((strpos($paymentMethodKey, 'razorpay') !== false || strpos($paymentMethodKey, 'cashfree') !== false || strpos($paymentMethodKey, 'upi') !== false) ? 'gateway' : 'other'))
                                            : 'none';
                                        $statusClass = $isSettled ? 'delivered' : 'pending';
                                        $statusLabel = $evidenceUnavailable ? 'Reconciliation Unavailable' : ($isSettled ? 'Refund Fully Reconciled' : ($isPartialRefund ? 'Partial Refund — Follow-up' : ($refundRequired ? 'Refund Follow-up Required' : 'Review Required')));
                                        $dateStr = !empty($ro['created_at']) && strtotime((string)$ro['created_at']) !== false ? date('d M Y', strtotime((string)$ro['created_at'])) : 'Not recorded';
                                        $refundDateStr = !empty($orderRefundLedger['refund_date']) ? date('d M Y', strtotime($orderRefundLedger['refund_date'])) : 'Not recorded';
                                        $utrStr = htmlspecialchars('Not recorded', ENT_QUOTES, 'UTF-8');
                                        $rowReason = $evidenceUnavailable
                                            ? 'Payment ledger reconciliation is unavailable or no matching order record was returned; settlement evidence is unknown.'
                                            : ($isSettled
                                                ? 'The recorded refund total matches the order total and no reconciliation review flag remains.'
                                                : (string)($orderReconciliation['notes'] ?? ($refundRequired ? 'Refund follow-up is required; settlement is not fully reconciled.' : 'Refund status requires review.')));
                                    ?>
                                    <tr data-refund-id="<?php echo htmlspecialchars($refId, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-order-id="<?php echo htmlspecialchars((string)($ro['order_number'] ?: ('DTB-' . $ro['id'])), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-customer="<?php echo htmlspecialchars($ro['customer_name'] ?: ($ro['buyer_name'] ?: 'Direct Customer'), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-contact="<?php echo htmlspecialchars($ro['customer_phone'] ?: ($ro['buyer_phone'] ?: ''), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-location="<?php echo htmlspecialchars($ro['buyer_city'] ?: '—', ENT_QUOTES, 'UTF-8'); ?>"
                                        data-method="<?php echo htmlspecialchars($paymentMethod, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-method-label="<?php echo $method; ?>"
                                        data-amount="<?php echo number_format($amount, 2, '.', ''); ?>"
                                        data-refund-ledger-amount="<?php echo number_format($refundLedgerAmount, 2, '.', ''); ?>"
                                        data-refund-recorded="<?php echo $isSettled ? 'true' : 'false'; ?>"
                                        data-ledger-available="<?php echo $refundLedgerAvailable ? 'true' : 'false'; ?>"
                                        data-payment-status="<?php echo htmlspecialchars($payStatus, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-followup-group="<?php echo $followupGroup; ?>"
                                        data-refund-reason="<?php echo htmlspecialchars($rowReason, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-refund-date="<?php echo htmlspecialchars($refundDateStr, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-refund-reference="<?php echo $utrStr; ?>"
                                        data-status="<?php echo $evidenceUnavailable ? 'unavailable' : ($isSettled ? 'settled' : 'pending'); ?>"
                                        data-refund-required="<?php echo $refundRequired ? 'true' : 'false'; ?>">
                                        <td class="col-ref-id" style="white-space:nowrap; font-weight:800; color:#8A681F;"><?php echo htmlspecialchars($refId, ENT_QUOTES, 'UTF-8'); ?></td>
                                        <td class="col-ref-order" style="white-space:nowrap;"><a href="/admin/orders/view.php?id=<?php echo rawurlencode($refId); ?>" class="dt-order-id-link"><?php echo $ordNumHtml; ?></a></td>
                                        <td class="col-ref-customer">
                                            <div style="font-weight:750; color:#181512; font-size:12px; line-height:1.3;"><?php echo $custName; ?></div>
                                            <div style="font-size:11px; color:#64748B; margin-top:2px;"><?php echo $custCity; ?><?php echo $custPhone ? ' • Ph: ' . $custPhone : ''; ?></div>
                                        </td>
                                        <td class="col-ref-gateway" style="font-size:11.5px; color:#475569; font-weight:600;"><?php echo $method; ?></td>
                                        <td class="col-ref-amount" style="font-weight:800; color:#DC2626; font-size:12.5px; white-space:nowrap;">
                                            <div style="display:flex; flex-direction:column; gap:3px;">
                                            <span style="display:inline-flex; align-items:center; gap:2px; color:#334155;">
                                                <svg viewBox="0 0 24 24" width="11" height="11" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                                <span>Order: <?php echo number_format($amount, 2); ?></span>
                                            </span>
                                            <span style="font-size:10.5px;color:<?php echo $isSettled ? '#15803D' : ($refundLedgerCount > 0 ? '#B45309' : '#64748B'); ?>;">Refund ledger: <?php echo $refundLedgerCount > 0 ? '₹' . number_format($refundLedgerAmount, 2) : 'Not recorded'; ?></span>
                                            <?php if ($isPartialRefund): ?><span style="font-size:10px;color:#B45309;">Remaining follow-up: ₹<?php echo number_format(max(0.0, $amount - $refundLedgerAmount), 2); ?></span><?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="col-ref-status" style="white-space:nowrap;"><span class="dt-status-badge <?php echo $statusClass; ?>"><span class="dt-status-dot"></span><span><?php echo $statusLabel; ?></span></span></td>
                                        <td class="col-ref-settlement" style="white-space:nowrap;">
                                            <div style="font-size:11.5px; color:#181512; font-weight:700;"><?php echo $dateStr; ?></div>
                                            <div style="font-size:10px; color:#64748B; margin-top:1px;">REF: <?php echo $utrStr; ?></div>
                                        </td>
                                        <td class="col-ref-actions" style="text-align:right; white-space:nowrap;">
                                            <div style="display:inline-flex; align-items:center; justify-content:flex-end; gap:6px;">
                                                <button type="button" onclick="window.DT_REFUNDS.viewRefundDetails(<?php echo htmlspecialchars(json_encode((string)($refId), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" class="dt-btn dt-btn-pale" style="height:28px; padding:0 9px; font-size:11px;" title="View Full Details">
                                                    <svg viewBox="0 0 24 24" width="11.5" height="11.5" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                    <span>View</span>
                                                </button>
                                                <button type="button" <?php echo $isSettled ? '' : 'disabled'; ?> onclick="window.DT_REFUNDS.downloadCreditNotePDF(<?php echo htmlspecialchars(json_encode((string)($refId), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($ordNum), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($refundLedgerAmount), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($custName), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" class="dt-btn dt-btn-pale" style="height:28px; padding:0 9px; font-size:11px;" title="<?php echo $isSettled ? 'Recorded Refund Statement' : 'A full matching refund and clear reconciliation are required'; ?>">
                                                    <svg viewBox="0 0 24 24" width="11.5" height="11.5" fill="none" stroke="currentColor" stroke-width="2.3"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                                                    <span>Statement</span>
                                                </button>
                                                <button type="button" <?php echo $isSettled ? '' : 'disabled'; ?> onclick="window.DT_REFUNDS.shareWhatsApp(<?php echo htmlspecialchars(json_encode((string)($refId), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($refundLedgerAmount), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($custName), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" class="dt-btn dt-btn-emerald" style="height:28px; padding:0 9px; font-size:11px; display:inline-flex; align-items:center; gap:4px;" title="<?php echo $isSettled ? 'Share fully reconciled refund status' : 'A full matching refund and clear reconciliation are required'; ?>">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
                                                    <span>WhatsApp</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <?php include __DIR__ . '/components/refund-panel.php'; ?>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/orders/assets/js/orders.js?v=<?= @filemtime(__DIR__ . '/assets/js/orders.js') ?: '3.2.1' ?>"></script>
<script src="/admin/orders/assets/js/refunds.js?v=<?= @filemtime(__DIR__ . '/assets/js/refunds.js') ?: '3.2.1' ?>"></script>
</body>
</html>
