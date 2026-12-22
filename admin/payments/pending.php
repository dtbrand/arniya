<?php
/* Require the admin guard before handling payment records. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * pending.php - DT Brand's Admin Pending Payments & UTR Verification
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/AdminSecurityManager.php';

use DTBrand\Database;
use DTBrand\AdminSecurityManager;

$page_title = "Pending Payments & UTR Verification";
$active_nav = "payments";
$active_subnav = "pending";

$pdo = Database::getConnection();
$pendingTransactions = [];
$pendingCount = 0;
$pendingPageSize = 50;
$pendingPage = 1;
$pendingTotalPages = 1;
$pageValue = $_GET['page'] ?? '1';
$validatedPage = (is_string($pageValue) || is_int($pageValue))
    ? filter_var($pageValue, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if ($validatedPage !== false) {
    $pendingPage = (int)$validatedPage;
}
$pendingReadStatus = 'unavailable';
$canApprovePayments = AdminSecurityManager::checkCurrentPermission('payments', 'approve');
$pageCsrfToken = function_exists('dt_csrf_token') ? dt_csrf_token() : (string)($_SESSION['csrf_token'] ?? '');
$pendingQueueFilter = "p.`status` IN ('pending', 'authorized') OR (p.`status` = 'captured' AND p.`gateway` = 'direct_upi' AND o.`payment_status` IN ('pending', 'unpaid') AND o.`payment_method` IN ('direct_upi', 'upi') AND p.`notes` LIKE '%Manually verified via admin UPI verification%') OR (p.`status` = 'captured' AND p.`gateway` IN ('razorpay', 'cashfree') AND o.`payment_status` = 'pending')";

if (!$canApprovePayments) {
    http_response_code(403);
    exit('You do not have permission to approve payments.');
}

if (Database::isDemoMode() && ($pdo === null || Database::isMockMode())) {
    $pendingReadStatus = 'demo';
} elseif ($pdo !== null && !Database::isMockMode()) {
    try {
        $countStmt = $pdo->query("SELECT COUNT(*) FROM `payment_transactions` AS p LEFT JOIN `orders` AS o ON o.`order_number` = p.`order_number` WHERE ({$pendingQueueFilter})");
        $pendingCount = (int)$countStmt->fetchColumn();
        $pendingTotalPages = max(1, (int)ceil($pendingCount / $pendingPageSize));
        $pendingPage = min($pendingPage, $pendingTotalPages);
        $pendingOffset = ($pendingPage - 1) * $pendingPageSize;

        $stmt = $pdo->prepare("
            SELECT p.*, o.`payment_status` AS `order_payment_status`, o.`payment_method` AS `order_payment_method`, o.`total_amount` AS `order_total_amount`,
                (SELECT COUNT(*) FROM `payment_transactions` AS captured
                 WHERE captured.`order_number` = p.`order_number` AND captured.`status` = 'captured') AS `order_captured_count`
            FROM `payment_transactions` AS p
            LEFT JOIN `orders` AS o ON o.`order_number` = p.`order_number`
            WHERE ({$pendingQueueFilter})
            ORDER BY p.`id` DESC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', $pendingPageSize, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $pendingOffset, PDO::PARAM_INT);
        $stmt->execute();
        $pendingTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $pendingReadStatus = 'database';
    } catch (\Throwable $e) {
        $pendingReadStatus = 'query_error';
        error_log('Pending payment queue read failed: ' . $e->getMessage());
    }
}

$rupeeSvg = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1px; display:inline-block;"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pending Payments &amp; UTR Verification - DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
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
                        <span>Pending Payments &amp; UTR Verification</span>
                        <span class="adm-badge gold"><?= $pendingReadStatus === 'database' ? number_format($pendingCount) : '—' ?> Needs Review</span>
                    </h1>
                    <p class="adm-page-subtitle">Verify pending payment references and retry reconciliation for captured UPI, Razorpay, and Cashfree transactions whose order or inventory settlement did not finish.</p>
                </div>
                <div class="adm-page-actions">
                    <a href="/admin/payments/" class="dt-btn dt-btn-pale" style="text-decoration:none; height:32px; font-size:12px; font-weight:700; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        <span>Back to Payments Ledger</span>
                    </a>
                    <a href="/admin/settings/payment.php" class="dt-btn dt-btn-gold" style="text-decoration:none; height:32px; font-size:12px; font-weight:800; display:inline-flex; align-items:center; gap:6px;">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                        <span>Gateway Settings</span>
                    </a>
                </div>
            </div>

            <div id="paymentReviewFeedback" class="upi-approval-feedback" role="status" aria-live="polite" hidden></div>
            <?php if ($pendingReadStatus !== 'database'): ?>
                <div role="status" style="background:#FFFBEB; border:1px solid #F59E0B; color:#92400E; padding:12px 16px; border-radius:8px; margin-bottom:16px; font-weight:600;">
                    <?php if ($pendingReadStatus === 'demo'): ?>
                        Demo mode is active. This page is not connected to the live payment queue.
                    <?php elseif ($pendingReadStatus === 'query_error'): ?>
                        Pending payment records could not be loaded. The queue status is unknown; retry after the database issue is resolved.
                    <?php else: ?>
                        The live payment database is unavailable. Pending payment status cannot be confirmed.
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="adm-table-card">
                <div class="adm-table-toolbar">
                    <div><h3 style="font-family:var(--adm-font-serif); font-size:1.05rem; font-weight:800; margin:0;">Pending &amp; Reconciliation Queue</h3></div>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Tx ID</th>
                                <th>Order Number</th>
                                <th>Customer</th>
                                <th>Gateway</th>
                                <th>Transaction State</th>
                                <th>Amount</th>
                                <th>UTR / Reference</th>
                                <th>Date &amp; Time</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($pendingTransactions)): ?>
                                <?php foreach ($pendingTransactions as $tx): ?>
                                    <?php
                                        $transactionStatus = strtolower((string)($tx['status'] ?? ''));
                                        $transactionGateway = strtolower((string)($tx['gateway'] ?? ''));
                                        $orderPaymentStatus = strtolower((string)($tx['order_payment_status'] ?? ''));
                                        $savedUtr = trim((string)($tx['utr_reference'] ?? ''));
                                        $hasSubmittedUtr = $savedUtr !== '';
                                        $hasValidUtr = preg_match('/^\d{12}$/D', $savedUtr) === 1;
                                        $isCapturedRecovery = $transactionStatus === 'captured'
                                            && $transactionGateway === 'direct_upi'
                                            && strtoupper((string)($tx['currency'] ?? '')) === 'INR'
                                            && str_contains((string)($tx['notes'] ?? ''), 'Manually verified via admin UPI verification')
                                            && in_array($orderPaymentStatus, ['pending', 'unpaid'], true)
                                            && in_array(strtolower((string)($tx['order_payment_method'] ?? '')), ['direct_upi', 'upi'], true)
                                            && $hasValidUtr
                                            && isset($tx['order_total_amount'])
                                            && (int)round((float)($tx['amount'] ?? 0) * 100) === (int)round((float)$tx['order_total_amount'] * 100);
                                        $isCapturedGatewayRecovery = $transactionStatus === 'captured'
                                            && in_array($transactionGateway, ['razorpay', 'cashfree'], true)
                                            && strtolower((string)($tx['order_payment_status'] ?? '')) === 'pending'
                                            && in_array(strtolower((string)($tx['order_payment_method'] ?? '')), [$transactionGateway, 'online'], true)
                                            && strtoupper((string)($tx['currency'] ?? '')) === 'INR'
                                            && trim((string)($tx['gateway_order_id'] ?? '')) !== ''
                                            && trim((string)($tx['gateway_payment_id'] ?? '')) !== ''
                                            && (int)($tx['order_captured_count'] ?? 0) === 1
                                            && isset($tx['order_total_amount'])
                                            && (int)round((float)($tx['amount'] ?? 0) * 100) === (int)round((float)$tx['order_total_amount'] * 100);
                                    ?>
                                    <tr>
                                        <td>#<?= $tx['id'] ?></td>
                                        <td><strong><?= htmlspecialchars($tx['order_number']) ?></strong></td>
                                        <td>
                                            <?= htmlspecialchars($tx['customer_name'] ?? 'Guest') ?><br>
                                            <span style="font-size:0.75rem; color:#64748B;"><?= htmlspecialchars($tx['customer_phone'] ?? '') ?></span>
                                        </td>
                                        <td>
                                            <span class="adm-badge <?= $tx['gateway'] === 'direct_upi' ? 'gold' : 'blue' ?>">
                                                <?= strtoupper(htmlspecialchars($tx['gateway'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="adm-badge <?= $transactionStatus === 'captured' ? 'gold' : 'blue' ?>">
                                                <?= htmlspecialchars(ucfirst($transactionStatus !== '' ? $transactionStatus : 'Unknown')) ?>
                                            </span>
                                        </td>
                                        <td><strong style="color:#8A681F;"><?= $rupeeSvg ?> <?= number_format((float)$tx['amount'], 2) ?></strong></td>
                                        <td>
                                            <?php if (!empty($tx['utr_reference'])): ?>
                                                <code style="background:#FAF5E8; padding:3px 8px; border-radius:4px; font-weight:800; color:#8A681F;"><?= htmlspecialchars($tx['utr_reference']) ?></code>
                                            <?php else: ?>
                                                <span style="color:#94A3B8; font-size:0.75rem;">Awaiting UTR</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:0.75rem; color:#64748B;"><?= date('d M Y, h:i A', strtotime($tx['created_at'])) ?></td>
                                        <td>
                                            <?php if (strtolower((string)($tx['order_payment_status'] ?? '')) === 'paid'): ?>
                                                <span style="color:#92400E; font-size:0.75rem; font-weight:700;">Order already paid; review payment ledger</span>
                                            <?php elseif (empty($tx['order_payment_status'])): ?>
                                                <span style="color:#B91C1C; font-size:0.75rem; font-weight:700;">Order not found; approval blocked</span>
                                            <?php elseif (!in_array($orderPaymentStatus, ['pending', 'unpaid'], true)): ?>
                                                <span style="color:#92400E; font-size:0.75rem; font-weight:700;">Order state blocks approval</span>
                                            <?php elseif (in_array($transactionGateway, ['razorpay', 'cashfree'], true) && $isCapturedGatewayRecovery): ?>
                                            <form class="gateway-reconcile-form" style="margin:0;">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pageCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="transaction_id" value="<?= (int)$tx['id'] ?>">
                                                <input type="hidden" name="order_number" value="<?= htmlspecialchars($tx['order_number'], ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" class="dt-btn dt-btn-gold dt-btn-sm" style="padding:4px 10px; font-size:0.75rem; display:inline-flex; align-items:center; gap:5px;">
                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                    <span>Retry Order Settlement</span>
                                                </button>
                                            </form>
                                            <?php elseif (in_array($transactionGateway, ['razorpay', 'cashfree'], true) && $transactionStatus === 'captured'): ?>
                                                <span style="color:#92400E; font-size:0.75rem; font-weight:700;">Captured payment needs amount, gateway, currency, or duplicate-capture review; retry is blocked</span>
                                            <?php elseif (!in_array(strtolower((string)($tx['order_payment_method'] ?? '')), ['direct_upi', 'upi'], true)): ?>
                                                <span style="color:#92400E; font-size:0.75rem; font-weight:700;">Order payment method mismatch</span>
                                            <?php elseif ($transactionGateway === 'direct_upi' && in_array($transactionStatus, ['pending', 'authorized'], true) && $hasSubmittedUtr): ?>
                                            <div style="display:grid; gap:8px; min-width:190px;">
                                                <?php if ($hasValidUtr): ?>
                                                    <form class="upi-approval-form" style="margin:0;">
                                                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pageCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="transaction_id" value="<?= (int)$tx['id'] ?>">
                                                        <input type="hidden" name="order_number" value="<?= htmlspecialchars($tx['order_number'], ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="utr_reference" value="<?= htmlspecialchars($savedUtr, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="operation" value="approve">
                                                        <button type="submit" class="dt-btn dt-btn-gold dt-btn-sm" style="padding:4px 10px; font-size:0.75rem; display:inline-flex; align-items:center; gap:5px;">
                                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                            <span>Approve &amp; Mark Paid</span>
                                                        </button>
                                                    </form>
                                                <?php else: ?>
                                                    <span style="color:#92400E; font-size:0.75rem; font-weight:700;">Submitted UTR format is invalid; rejection is available below.</span>
                                                <?php endif; ?>
                                                <form class="upi-reject-form" style="display:grid; gap:6px; margin:0;">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pageCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="transaction_id" value="<?= (int)$tx['id'] ?>">
                                                    <input type="hidden" name="order_number" value="<?= htmlspecialchars($tx['order_number'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="utr_reference" value="<?= htmlspecialchars($savedUtr, ENT_QUOTES, 'UTF-8') ?>">
                                                    <label style="display:grid; gap:4px; color:#64748B; font-size:0.68rem; font-weight:700;">
                                                        Rejection reason (required)
                                                        <input type="text" name="reason" minlength="4" maxlength="300" required autocomplete="off" placeholder="e.g. UTR not found in bank statement" style="width:100%; min-height:34px; padding:6px 8px; border:1px solid #D4AF37; border-radius:6px; font-size:0.72rem;">
                                                    </label>
                                                    <span style="color:#92400E; font-size:0.68rem;">Use only after checking the bank record. This cancels the order and releases its stock reservation.</span>
                                                    <button type="submit" class="dt-btn dt-btn-pale dt-btn-sm" style="justify-self:start; padding:4px 10px; font-size:0.75rem; display:inline-flex; align-items:center; gap:5px;">
                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                                                        <span>Reject UTR &amp; Cancel Order</span>
                                                    </button>
                                                </form>
                                            </div>
                                            <?php elseif ($transactionGateway === 'direct_upi' && $isCapturedRecovery): ?>
                                                <form class="upi-approval-form" style="margin:0;">
                                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($pageCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="transaction_id" value="<?= (int)$tx['id'] ?>">
                                                    <input type="hidden" name="order_number" value="<?= htmlspecialchars($tx['order_number'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="utr_reference" value="<?= htmlspecialchars($savedUtr, ENT_QUOTES, 'UTF-8') ?>">
                                                    <input type="hidden" name="operation" value="retry_reconciliation">
                                                    <button type="submit" class="dt-btn dt-btn-gold dt-btn-sm" style="padding:4px 10px; font-size:0.75rem; display:inline-flex; align-items:center; gap:5px;">
                                                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                        <span>Retry Reconciliation</span>
                                                    </button>
                                                </form>
                                            <?php elseif ($transactionStatus === 'captured'): ?>
                                                <span style="color:#92400E; font-size:0.75rem; font-weight:700;">Captured UPI evidence needs order, UTR, currency, or amount review; retry is blocked</span>
                                            <?php else: ?>
                                                <span style="color:#64748B; font-size:0.75rem;">Awaiting verified gateway or UTR</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" style="text-align:center; padding:35px; color:#64748B;">
                                        <?php if ($pendingReadStatus === 'database' && $pendingCount === 0): ?>
                                            No pending or recoverable transaction rows were found in the live queue.
                                        <?php elseif ($pendingReadStatus === 'database'): ?>
                                            The queue changed while loading this page. Refresh to see the latest pending transactions.
                                        <?php elseif ($pendingReadStatus === 'demo'): ?>
                                            No live payment queue is available in demo mode.
                                        <?php elseif ($pendingReadStatus === 'query_error'): ?>
                                            Payment records are temporarily unavailable. No all-clear status is being reported.
                                        <?php else: ?>
                                            Connect the live database to view pending payments. No all-clear status is being reported.
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <?php if ($pendingReadStatus === 'database' && $pendingCount > 0 && !empty($pendingTransactions)): ?>
                    <?php $pendingFirstRow = ($pendingPage - 1) * $pendingPageSize + 1; ?>
                    <?php $pendingLastRow = min($pendingFirstRow + count($pendingTransactions) - 1, $pendingCount); ?>
                    <nav aria-label="Pending payment pages" style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; padding:14px 16px; border-top:1px solid #E2E8F0;">
                        <span style="color:#64748B; font-size:0.8rem; font-weight:600;">Showing <?= number_format($pendingFirstRow) ?>–<?= number_format($pendingLastRow) ?> of <?= number_format($pendingCount) ?> review transactions</span>
                        <div style="display:flex; flex-wrap:wrap; gap:8px;">
                            <?php if ($pendingPage > 1): ?>
                                <a class="dt-btn dt-btn-pale" href="?page=<?= $pendingPage - 1 ?>" aria-label="Previous pending payment page">Previous</a>
                            <?php endif; ?>
                            <?php if ($pendingPage < $pendingTotalPages): ?>
                                <a class="dt-btn dt-btn-pale" href="?page=<?= $pendingPage + 1 ?>" aria-label="Next pending payment page">Next</a>
                            <?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            </div>
            
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
<style>
.upi-approval-feedback {
    padding: 12px 16px;
    margin-bottom: 16px;
    border: 1px solid #64748B;
    border-radius: 8px;
    background: #F8FAFC;
    color: #1F2937;
    font-weight: 700;
}
.upi-approval-feedback[data-state="success"] {
    border-color: #15803D;
    background: #E8F5E9;
    color: #166534;
}
.upi-approval-feedback[data-state="error"] {
    border-color: #DC2626;
    background: #FEF2F2;
    color: #991B1B;
}
.upi-approval-feedback[hidden] {
    display: none;
}
.upi-approval-form button:disabled {
    opacity: 0.7;
    cursor: wait;
}
.upi-reject-form button:disabled {
    opacity: 0.7;
    cursor: wait;
}
</style>
<script>
document.querySelectorAll('.upi-approval-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const label = button?.querySelector('span');
        const feedback = document.getElementById('paymentReviewFeedback');
        if (!button || !feedback || button.disabled) return;

        const originalLabel = label?.textContent || 'Approve & Mark Paid';
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        if (label) label.textContent = 'Verifying…';
        feedback.hidden = false;
        feedback.dataset.state = '';
        feedback.textContent = 'Saving the UPI verification and audit record…';

        try {
            const fields=new FormData(form);
            const response = await fetch('/api/payments/upi_verify.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    transaction_id: fields.get('transaction_id'),
                    order_number: fields.get('order_number'),
                    utr_reference: fields.get('utr_reference'),
                    operation: fields.get('operation'),
                    csrf_token: fields.get('csrf_token')
                })
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result || result.success !== true) {
                throw new Error(result?.message || 'UPI verification could not be completed. Check the transaction ledger before retrying.');
            }

            feedback.dataset.state = 'success';
            feedback.textContent = result.message || 'UPI payment verified and durably audited.';
            window.setTimeout(() => window.location.reload(), 600);
        } catch (error) {
            feedback.dataset.state = 'error';
            feedback.textContent = error instanceof Error
                ? error.message
                : 'UPI verification could not be completed. Check the transaction ledger before retrying.';
            button.disabled = false;
            button.removeAttribute('aria-busy');
            if (label) label.textContent = originalLabel;
        }
    });
});

document.querySelectorAll('.upi-reject-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const label = button?.querySelector('span');
        const feedback = document.getElementById('paymentReviewFeedback');
        if (!button || !feedback || button.disabled) return;
        const originalLabel = label?.textContent || 'Reject UTR & Cancel Order';
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        if (label) label.textContent = 'Rejecting and releasing stock…';
        feedback.hidden = false;
        feedback.dataset.state = '';
        feedback.textContent = 'Saving the rejection, cancellation, inventory release, and audit record together…';

        try {
            const fields = new FormData(form);
            const response = await fetch('/api/payments/upi_reject.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    transaction_id: fields.get('transaction_id'),
                    order_number: fields.get('order_number'),
                    utr_reference: fields.get('utr_reference'),
                    reason: fields.get('reason'),
                    csrf_token: fields.get('csrf_token')
                })
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result || result.success !== true) {
                throw new Error(result?.message || 'UPI rejection and order cancellation could not be completed.');
            }
            feedback.dataset.state = 'success';
            feedback.textContent = result.message || 'UPI evidence rejected and order cancellation audited.';
            window.setTimeout(() => window.location.reload(), 600);
        } catch (error) {
            feedback.dataset.state = 'error';
            feedback.textContent = error instanceof Error ? error.message : 'UPI rejection and order cancellation could not be completed.';
            button.disabled = false;
            button.removeAttribute('aria-busy');
            if (label) label.textContent = originalLabel;
        }
    });
});

document.querySelectorAll('.gateway-reconcile-form').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button[type="submit"]');
        const label = button?.querySelector('span');
        const feedback = document.getElementById('paymentReviewFeedback');
        if (!button || !feedback || button.disabled) return;
        const originalLabel = label?.textContent || 'Retry Order Settlement';
        button.disabled = true;
        button.setAttribute('aria-busy', 'true');
        if (label) label.textContent = 'Reconciling…';
        feedback.hidden = false;
        feedback.dataset.state = '';
        feedback.textContent = 'Checking the saved captured payment and retrying order settlement…';

        try {
            const fields = new FormData(form);
            const response = await fetch('/api/payments/reconcile_captured.php', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    transaction_id: fields.get('transaction_id'),
                    order_number: fields.get('order_number'),
                    csrf_token: fields.get('csrf_token')
                })
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result || result.success !== true) {
                throw new Error(result?.message || 'Captured payment reconciliation could not be completed.');
            }
            feedback.dataset.state = 'success';
            feedback.textContent = result.message || 'Captured payment reconciliation completed.';
            window.setTimeout(() => window.location.reload(), 600);
        } catch (error) {
            feedback.dataset.state = 'error';
            feedback.textContent = error instanceof Error ? error.message : 'Captured payment reconciliation could not be completed.';
            button.disabled = false;
            button.removeAttribute('aria-busy');
            if (label) label.textContent = originalLabel;
        }
    });
});
</script>
</body>
</html>
