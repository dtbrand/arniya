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
require_once __DIR__ . '/../../src/PaymentManager.php';
require_once __DIR__ . '/../../src/AdminSecurityManager.php';

use DTBrand\Database;
use DTBrand\PaymentManager;
use DTBrand\AdminSecurityManager;

$page_title = "Pending Payments & UTR Verification";
$active_nav = "payments";
$active_subnav = "pending";

$pdo = Database::getConnection();
$pendingTransactions = [];
$pendingReadStatus = 'unavailable';
$canApprovePayments = AdminSecurityManager::checkCurrentPermission('payments', 'approve');
$pageCsrfToken = function_exists('dt_csrf_token') ? dt_csrf_token() : (string)($_SESSION['csrf_token'] ?? '');

if (!$canApprovePayments) {
    http_response_code(403);
    exit('You do not have permission to approve payments.');
}

// Handle 1-Click Approval
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'approve_utr') {
    $submittedCsrf = (string)($_POST['_csrf'] ?? '');
    if (!function_exists('dt_csrf_validate') || !dt_csrf_validate($submittedCsrf)) {
        http_response_code(403);
        exit('Invalid security token. Refresh the page and retry.');
    }
    $txId = (int)($_POST['tx_id'] ?? 0);
    $orderNum = trim((string)($_POST['order_number'] ?? ''));
    $utrRef = trim((string)($_POST['utr_ref'] ?? ''));

    if ($pdo && !Database::isMockMode() && $txId > 0 && $orderNum !== '' && preg_match('/^\d{12}$/', $utrRef)) {
        try {
            $txStmt = $pdo->prepare("SELECT id, order_number, gateway, amount, utr_reference, status FROM payment_transactions WHERE id = ? AND order_number = ? LIMIT 1");
            $txStmt->execute([$txId, $orderNum]);
            $transaction = $txStmt->fetch(PDO::FETCH_ASSOC);
            $orderStmt = $pdo->prepare("SELECT total_amount, payment_status, payment_method FROM orders WHERE order_number = ? LIMIT 1");
            $orderStmt->execute([$orderNum]);
            $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

            if (!$transaction || !$order
                || strtolower((string)$transaction['gateway']) !== 'direct_upi'
                || !in_array(strtolower((string)$transaction['status']), ['pending', 'authorized'], true)
                || (string)$transaction['utr_reference'] !== $utrRef
                || !in_array(strtolower((string)$order['payment_method']), ['direct_upi', 'upi'], true)
                || strtolower((string)$order['payment_status']) !== 'pending'
                || (int)round((float)$transaction['amount'] * 100) !== (int)round((float)$order['total_amount'] * 100)) {
                http_response_code(409);
                $errorMsg = 'This UPI record no longer matches an unpaid order and its submitted UTR.';
            } else {
                $duplicateStmt = $pdo->prepare("SELECT id FROM payment_transactions WHERE utr_reference = ? AND id <> ? AND status IN ('captured', 'paid') LIMIT 1");
                $duplicateStmt->execute([$utrRef, $txId]);
                if ($duplicateStmt->fetchColumn()) {
                    http_response_code(409);
                    $errorMsg = 'This UTR has already been used for another payment.';
                } else {
                    $stmt1 = $pdo->prepare("UPDATE payment_transactions SET status = 'captured', notes = 'Manually approved by admin', updated_at = NOW() WHERE id = ? AND order_number = ? AND gateway = 'direct_upi' AND status IN ('pending', 'authorized')");
                    $stmt1->execute([$txId, $orderNum]);
                    if ($stmt1->rowCount() !== 1) {
                        http_response_code(409);
                        $errorMsg = 'This UPI transaction changed before approval. Refresh and verify its current status.';
                    } elseif (!PaymentManager::markOrderPaidAndAdjustStock($orderNum, 'direct_upi', $utrRef)) {
                        http_response_code(503);
                        $errorMsg = 'The UTR is verified and saved as captured, but order or inventory reconciliation failed. Review this transaction before retrying.';
                    } else {
                        $successMsg = "Order #{$orderNum} payment was verified and recorded. Review fulfillment and any reconciliation flags before dispatch.";
                    }
                }
            }

        } catch (\Throwable $e) {
            error_log('Manual payment approval failed: ' . $e->getMessage());
            http_response_code(500);
            $errorMsg = 'Payment approval failed. Check the transaction ledger before retrying.';
        }
    } else {
        http_response_code(400);
        $errorMsg = 'A valid transaction, order number, and 12-digit UTR are required.';
    }
}

if (Database::isDemoMode() && ($pdo === null || Database::isMockMode())) {
    $pendingReadStatus = 'demo';
} elseif ($pdo !== null && !Database::isMockMode()) {
    try {
        $stmt = $pdo->query("
            SELECT * FROM `payment_transactions` 
            WHERE `status` IN ('pending', 'authorized') 
            ORDER BY `id` DESC 
            LIMIT 50
        ");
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
                        <span class="adm-badge gold"><?= $pendingReadStatus === 'database' ? count($pendingTransactions) : '—' ?> Pending</span>
                    </h1>
                    <p class="adm-page-subtitle">Verify customer-submitted 12-digit UPI UTR references, NEFT Bank Wire, and pending online gateways.</p>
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

            <?php if (!empty($successMsg)): ?>
                <div style="background:#E8F5E9; border:1px solid #15803D; color:#15803D; padding:12px 16px; border-radius:8px; margin-bottom:16px; font-weight:700; display:flex; align-items:center; gap:8px;">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                    <span><?= htmlspecialchars($successMsg) ?></span>
                </div>
            <?php endif; ?>
            <?php if (!empty($errorMsg)): ?>
                <div role="alert" style="background:#FEF2F2; border:1px solid #DC2626; color:#991B1B; padding:12px 16px; border-radius:8px; margin-bottom:16px; font-weight:700;">
                    <?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>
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
                    <div><h3 style="font-family:var(--adm-font-serif); font-size:1.05rem; font-weight:800; margin:0;">Pending UTR &amp; Gateway Audit Queue</h3></div>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table">
                        <thead>
                            <tr>
                                <th>Tx ID</th>
                                <th>Order Number</th>
                                <th>Customer</th>
                                <th>Gateway</th>
                                <th>Amount</th>
                                <th>UTR / Reference</th>
                                <th>Date &amp; Time</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($pendingTransactions)): ?>
                                <?php foreach ($pendingTransactions as $tx): ?>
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
                                            <?php if (($tx['gateway'] ?? '') === 'direct_upi' && preg_match('/^\d{12}$/', (string)($tx['utr_reference'] ?? ''))): ?>
                                            <form method="POST" style="margin:0;">
                                                <input type="hidden" name="action" value="approve_utr">
                                                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($pageCsrfToken, ENT_QUOTES, 'UTF-8') ?>">
                                                <input type="hidden" name="tx_id" value="<?= $tx['id'] ?>">
                                                <input type="hidden" name="order_number" value="<?= htmlspecialchars($tx['order_number']) ?>">
                                                <input type="hidden" name="utr_ref" value="<?= htmlspecialchars($tx['utr_reference'] ?? '') ?>">
                                                <button type="submit" class="dt-btn dt-btn-gold dt-btn-sm" style="padding:4px 10px; font-size:0.75rem; display:inline-flex; align-items:center; gap:5px;">
                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                                    <span>Approve &amp; Mark Paid</span>
                                                </button>
                                            </form>
                                            <?php else: ?>
                                                <span style="color:#64748B; font-size:0.75rem;">Awaiting verified gateway or UTR</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" style="text-align:center; padding:35px; color:#64748B;">
                                        <?php if ($pendingReadStatus === 'database'): ?>
                                            All payments verified! Zero pending items in queue.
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
            </div>
            
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
