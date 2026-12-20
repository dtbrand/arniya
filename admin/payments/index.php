<?php
/* Require the admin guard before handling payment records. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * index.php - DT Brand's Master Payments & Audit Ledger
 * Section 28 (Payment Admin)
 * DT Brand's & Jai Hanuman Tex
 */
require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/PaymentManager.php';

use DTBrand\Database;
use DTBrand\PaymentManager;

$page_title = "Payment Gateways & Ledger Settlement";
$active_nav = "payments";
$active_subnav = "index";

$pdo = Database::getConnection();

// Summary Metrics
$totalCollections = 0.0;
$upiCollections = 0.0;
$cardCollections = 0.0;
$codCollections = 0.0;
$pendingVerificationsCount = 0;

$rawGateway = $_GET['gateway'] ?? '';
$rawStatus = $_GET['status'] ?? '';
$rawSearch = $_GET['q'] ?? '';
$rawPage = $_GET['page'] ?? '1';
$invalidLedgerFilter = !is_string($rawGateway) || !is_string($rawStatus) || !is_string($rawSearch);
$filterGateway = is_string($rawGateway) ? strtolower(trim($rawGateway)) : '';
$filterStatus = is_string($rawStatus) ? strtolower(trim($rawStatus)) : '';
$searchQuery = is_string($rawSearch) ? trim($rawSearch) : '';
$allowedGateways = ['direct_upi', 'razorpay', 'cashfree', 'cod', 'whatsapp_pay', 'bank_wire'];
$allowedStatuses = ['captured', 'pending', 'authorized', 'failed', 'refunded'];
if ($filterGateway !== '' && !in_array($filterGateway, $allowedGateways, true)) {
    $filterGateway = '';
    $invalidLedgerFilter = true;
}
if ($filterStatus !== '' && !in_array($filterStatus, $allowedStatuses, true)) {
    $filterStatus = '';
    $invalidLedgerFilter = true;
}
if (strlen($searchQuery) > 200) {
    $searchQuery = mb_substr($searchQuery, 0, 200, 'UTF-8');
    $invalidLedgerFilter = true;
}
$currentPage = is_string($rawPage) && preg_match('/^[1-9][0-9]{0,5}$/D', $rawPage) === 1
    ? (int)$rawPage
    : 1;
if ($currentPage === 1 && $rawPage !== '1' && $rawPage !== 1) {
    $invalidLedgerFilter = true;
}

$transactions = [];
$ledgerAvailable = $pdo !== null && !Database::isMockMode();
$ledgerTotal = null;
$ledgerPageSize = 100;
$ledgerOffset = 0;
$ledgerPageCount = 1;
$whereClause = '';
$params = [];

if ($pdo !== null && !Database::isMockMode()) {
    try {
        // Compute Metrics
        $metricStmt = $pdo->query("
            SELECT 
                SUM(CASE WHEN `status` = 'captured' THEN `amount` ELSE 0 END) as total_collected,
                SUM(CASE WHEN `gateway` = 'direct_upi' AND `status` = 'captured' THEN `amount` ELSE 0 END) as upi_collected,
                SUM(CASE WHEN `gateway` IN ('razorpay', 'cashfree') AND `status` = 'captured' THEN `amount` ELSE 0 END) as card_collected,
                SUM(CASE WHEN `gateway` = 'cod' THEN `amount` ELSE 0 END) as cod_total,
                SUM(CASE WHEN `status` IN ('pending', 'authorized') THEN 1 ELSE 0 END) as pending_count
            FROM `payment_transactions`
        ");
        $metrics = $metricStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $totalCollections = (float)($metrics['total_collected'] ?? 0);
        $upiCollections = (float)($metrics['upi_collected'] ?? 0);
        $cardCollections = (float)($metrics['card_collected'] ?? 0);
        $codCollections = (float)($metrics['cod_total'] ?? 0);
        $pendingVerificationsCount = (int)($metrics['pending_count'] ?? 0);

        // Build Filtered Query
        $where = [];
        $params = [];

        if (!empty($filterGateway)) {
            $where[] = "`gateway` = :gateway";
            $params[':gateway'] = $filterGateway;
        }
        if (!empty($filterStatus)) {
            $where[] = "`status` = :status";
            $params[':status'] = $filterStatus;
        }
        if (!empty($searchQuery)) {
            $where[] = "(`order_number` LIKE :q OR `customer_name` LIKE :q OR `customer_phone` LIKE :q OR `utr_reference` LIKE :q OR `gateway_payment_id` LIKE :q)";
            $params[':q'] = "%{$searchQuery}%";
        }

        $whereClause = !empty($where) ? "WHERE " . implode(" AND ", $where) : "";
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `payment_transactions` {$whereClause}");
        $countStmt->execute($params);
        $ledgerTotal = (int)$countStmt->fetchColumn();
        $ledgerPageCount = max(1, (int)ceil($ledgerTotal / $ledgerPageSize));
        $currentPage = min($currentPage, $ledgerPageCount);
        $ledgerOffset = ($currentPage - 1) * $ledgerPageSize;

        $sql = "SELECT * FROM `payment_transactions` {$whereClause} ORDER BY `id` DESC LIMIT {$ledgerPageSize} OFFSET {$ledgerOffset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $ledgerAvailable = true;

    } catch (\Throwable $e) {
        error_log("Admin Payments index query error: " . $e->getMessage());
        $ledgerAvailable = false;
    }
}

if (($_GET['export'] ?? '') === 'csv') {
    if (!$ledgerAvailable) {
        http_response_code(503);
        exit('Payment ledger export is unavailable until live transaction data can be read.');
    }
    try {
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM `payment_transactions` {$whereClause}");
        $countStmt->execute($params);
        $expectedCount = (int)$countStmt->fetchColumn();
    } catch (\Throwable $e) {
        http_response_code(503);
        exit('Payment ledger export is unavailable because the filtered transaction count could not be read.');
    }
    $safeCell = static function ($value): string {
        $text = (string)$value;
        return $text !== '' && preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $text) ? "'" . $text : $text;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="payment_transactions_' . date('Ymd_His') . '.csv"');
    header('Cache-Control: private, no-cache, no-store, must-revalidate');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Transaction ID', 'Order Number', 'Customer', 'Phone', 'Amount (INR)', 'Gateway', 'Status', 'UTR / Gateway Reference', 'Created At']);
    $exportedCount = 0;
    try {
        for ($offset = 0; $offset < $expectedCount; $offset += 500) {
            $exportStmt = $pdo->prepare("SELECT * FROM `payment_transactions` {$whereClause} ORDER BY `id` DESC LIMIT 500 OFFSET {$offset}");
            $exportStmt->execute($params);
            $batch = $exportStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($batch as $transaction) {
                fputcsv($output, [
                    (int)($transaction['id'] ?? 0), $safeCell($transaction['order_number'] ?? ''),
                    $safeCell($transaction['customer_name'] ?? ''), $safeCell($transaction['customer_phone'] ?? ''),
                    number_format((float)($transaction['amount'] ?? 0), 2, '.', ''), $safeCell($transaction['gateway'] ?? ''),
                    $safeCell($transaction['status'] ?? ''), $safeCell($transaction['utr_reference'] ?? ($transaction['gateway_payment_id'] ?? '')),
                    $safeCell($transaction['created_at'] ?? ''),
                ]);
            }
            $exportedCount += count($batch);
            if (count($batch) < min(500, $expectedCount - $offset)) break;
        }
    } catch (\Throwable $e) {
        error_log('Payment transaction CSV export failed mid-stream: ' . $e->getMessage());
    }
    if ($exportedCount !== $expectedCount) {
        fputcsv($output, ['EXPORT INCOMPLETE', '', '', '', '', '', '', '', 'Expected ' . $expectedCount . ' transactions; exported ' . $exportedCount . '. Retry after checking payment storage.']);
    }
    fclose($output);
    exit;
}

$paginationFilters = [];
foreach (['gateway' => $filterGateway, 'status' => $filterStatus, 'q' => $searchQuery] as $key => $value) {
    if ($value !== '') {
        $paginationFilters[$key] = $value;
    }
}
$paymentPageUrl = static fn(int $page): string => '?' . http_build_query($paginationFilters + ['page' => $page]);
$hasPageRows = $ledgerAvailable && $ledgerTotal !== null && count($transactions) > 0;
$pageFirstRecord = $hasPageRows ? $ledgerOffset + 1 : 0;
$pageLastRecord = $hasPageRows ? min((int)$ledgerTotal, $ledgerOffset + count($transactions)) : 0;
$rupeeSvg = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1.5px; display:inline-block;"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Gateways &amp; Ledger Settlement - DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
    <style>
        .dt-filter-bar {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 18px;
            background: #FFFFFF;
            padding: 12px 16px;
            border-radius: 10px;
            border: 1px solid #E2E8F0;
        }
        .dt-filter-select, .dt-search-input {
            padding: 8px 12px;
            border-radius: 6px;
            border: 1px solid #CBD5E1;
            background: #F8FAFC;
            font-size: 0.82rem;
            color: #1E293B;
            font-weight: 500;
        }
        .dt-search-input { flex: 1; min-width: 200px; }
        .dt-payload-modal-bg {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.7);
            backdrop-filter: blur(4px);
            z-index: 99999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .dt-payload-modal-bg.active { display: flex; }
        .dt-payload-card {
            background: #FFFFFF;
            border-radius: 12px;
            width: 100%;
            max-width: 600px;
            max-height: 85vh;
            display: flex;
            flex-direction: column;
            border: 1.5px solid #D4AF37;
            box-shadow: 0 16px 40px rgba(0,0,0,0.25);
            overflow: hidden;
        }
        .dt-payload-body {
            padding: 16px;
            overflow-y: auto;
            background: #0F172A;
            color: #38BDF8;
            font-family: monospace;
            font-size: 0.78rem;
            line-height: 1.5;
            white-space: pre-wrap;
            word-break: break-all;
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
                        <span>Payment Gateways &amp; Ledger Settlement</span>
                        <span class="adm-badge <?= $ledgerAvailable ? 'gold' : 'amber' ?>"><?= $ledgerAvailable ? 'LIVE LEDGER' : 'DATA UNAVAILABLE' ?></span>
                    </h1>
                    <p class="adm-page-subtitle">Unified ledger tracking Instant UPI, Razorpay, Cashfree, COD, and UTR settlement verification.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:8px; flex-wrap:wrap;">
                    <a href="/admin/payments/failed.php" class="dt-btn dt-btn-pale" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:700; padding:6px 12px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#DC2626" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                        <span>Failed &amp; Recovery</span>
                    </a>
                    <a href="/admin/payments/razorpay.php" class="dt-btn dt-btn-pale" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:700; padding:6px 12px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                        <span>Razorpay</span>
                    </a>
                    <a href="/admin/payments/reconciliation.php" class="dt-btn dt-btn-pale" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:700; padding:6px 12px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                        <span>Reconciliation</span>
                    </a>
                    <a href="/admin/payments/webhooks.php" class="dt-btn dt-btn-pale" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:700; padding:6px 12px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                        <span>Webhooks</span>
                    </a>
                    <a href="/admin/payments/audit.php" class="dt-btn dt-btn-pale" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:700; padding:6px 12px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#15803D" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                        <span>Audit</span>
                    </a>
                    <a href="/admin/settings/payment.php" class="dt-btn dt-btn-gold" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px; font-size:12px; font-weight:800; padding:6px 14px;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
                        <span>Gateway Studio</span>
                    </a>
                </div>
            </div>

            <?php if (!$ledgerAvailable): ?>
                <div role="status" style="margin:0 0 16px; padding:14px 16px; border:1px solid #F59E0B; border-radius:10px; background:#FFFBEB; color:#78350F;">
                    <strong>Payment ledger unavailable.</strong> The live payment database could not be read. Totals and transaction results are not verified.
                </div>
            <?php endif; ?>
            <?php if ($invalidLedgerFilter): ?>
                <div role="status" style="margin:0 0 16px; padding:12px 16px; border:1px solid #FCD34D; border-radius:10px; background:#FFFBEB; color:#78350F;">
                    One or more filter values were invalid. Unsupported filters were cleared and the search text was limited to 200 characters.
                </div>
            <?php endif; ?>

            <!-- KPI Metric Cards with Real Indian Rupee (₹) SVGs -->
            <div class="adm-kpi-grid">
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Total Verified Revenue</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $ledgerAvailable ? $rupeeSvg . ' ' . number_format($totalCollections, 2) : '—' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up">Live Database Collections</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Instant UPI Collections</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $ledgerAvailable ? $rupeeSvg . ' ' . number_format($upiCollections, 2) : '—' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up">Direct 0% Fee UPI Transfers</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Cards &amp; NetBanking PG</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $ledgerAvailable ? $rupeeSvg . ' ' . number_format($cardCollections, 2) : '—' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up">Razorpay &amp; Cashfree</span>
                    </div>
                </div>

                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Pending Verification Queue</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#B45309" stroke-width="2.2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val" style="color:<?= !$ledgerAvailable || $pendingVerificationsCount > 0 ? '#B45309' : '#15803D' ?>;"><?= $ledgerAvailable ? $pendingVerificationsCount : '—' ?></div>
                    <div class="adm-kpi-bottom">
                        <a href="/admin/payments/pending.php" style="font-size:0.75rem; color:#8A681F; font-weight:700; text-decoration:none;">Review Pending UTRs <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-left:4px;"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg></a>
                    </div>
                </div>
            </div>

            <!-- Dynamic Search & Filters Bar -->
            <form method="GET" class="dt-filter-bar">
                <input type="text" name="q" class="dt-search-input" placeholder="Search by Order #, Customer, Phone, or UTR..." value="<?= htmlspecialchars($searchQuery) ?>">
                
                <select name="gateway" class="dt-filter-select">
                    <option value="">All Gateways</option>
                    <option value="direct_upi" <?= $filterGateway === 'direct_upi' ? 'selected' : '' ?>>Instant Direct UPI</option>
                    <option value="razorpay" <?= $filterGateway === 'razorpay' ? 'selected' : '' ?>>Razorpay PG</option>
                    <option value="cashfree" <?= $filterGateway === 'cashfree' ? 'selected' : '' ?>>Cashfree PG</option>
                    <option value="cod" <?= $filterGateway === 'cod' ? 'selected' : '' ?>>Cash on Delivery</option>
                    <option value="whatsapp_pay" <?= $filterGateway === 'whatsapp_pay' ? 'selected' : '' ?>>WhatsApp Pay</option>
                    <option value="bank_wire" <?= $filterGateway === 'bank_wire' ? 'selected' : '' ?>>Bank Transfer / NEFT</option>
                </select>

                <select name="status" class="dt-filter-select">
                    <option value="">All Statuses</option>
                    <option value="captured" <?= $filterStatus === 'captured' ? 'selected' : '' ?>>Captured / Paid</option>
                    <option value="pending" <?= $filterStatus === 'pending' ? 'selected' : '' ?>>Pending Verification</option>
                    <option value="authorized" <?= $filterStatus === 'authorized' ? 'selected' : '' ?>>Authorized</option>
                    <option value="failed" <?= $filterStatus === 'failed' ? 'selected' : '' ?>>Failed</option>
                    <option value="refunded" <?= $filterStatus === 'refunded' ? 'selected' : '' ?>>Refunded</option>
                </select>

                <button type="submit" class="dt-btn dt-btn-gold" style="padding:8px 16px; display:inline-flex; align-items:center; gap:6px; font-size:12.5px; font-weight:800;">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    <span>Filter</span>
                </button>
                <?php if (!empty($filterGateway) || !empty($filterStatus) || !empty($searchQuery)): ?>
                    <a href="/admin/payments/" class="dt-btn dt-btn-pale" style="text-decoration:none; padding:8px 14px; font-size:12px; font-weight:700;">Reset</a>
                <?php endif; ?>
            </form>

            <!-- Transactions Audit Table -->
            <div class="adm-table-card">
                <div class="adm-table-toolbar">
                    <div><h3 style="font-family:var(--adm-font-serif); font-size:1.05rem; font-weight:800; margin:0;">Transaction Audit Trail (<?= $ledgerAvailable && $ledgerTotal !== null ? number_format($ledgerTotal) . ' matching records' : 'Unavailable' ?>)</h3></div>
                    <button type="button" class="dt-btn dt-btn-pale dt-btn-sm" <?= !$ledgerAvailable ? 'disabled title="Payment ledger data is unavailable"' : '' ?> style="display:inline-flex; align-items:center; gap:6px;" onclick="exportPaymentLedgerCsv()">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Export CSV</span>
                    </button>
                </div>
                <div class="adm-table-responsive">
                    <table class="adm-table" id="paymentsLedgerTable">
                        <thead>
                            <tr>
                                <th>Tx ID</th>
                                <th>Order #</th>
                                <th>Customer</th>
                                <th>Gateway</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>UTR / Gateway Ref</th>
                                <th>Date &amp; Time</th>
                                <th>Audit</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($transactions)): ?>
                                <?php foreach ($transactions as $tx): ?>
                                    <tr>
                                        <td>#<?= $tx['id'] ?></td>
                                        <td><strong><?= htmlspecialchars($tx['order_number']) ?></strong></td>
                                        <td>
                                            <?= htmlspecialchars($tx['customer_name'] ?? 'Guest Customer') ?><br>
                                            <span style="font-size:0.72rem; color:#64748B;"><?= htmlspecialchars($tx['customer_phone'] ?? '') ?></span>
                                        </td>
                                        <td>
                                            <span class="adm-badge <?= $tx['gateway'] === 'direct_upi' ? 'gold' : ($tx['gateway'] === 'razorpay' ? 'blue' : 'gray') ?>">
                                                <?= strtoupper(htmlspecialchars($tx['gateway'])) ?>
                                            </span>
                                        </td>
                                        <td><strong><?= $rupeeSvg ?> <?= number_format((float)$tx['amount'], 2) ?></strong></td>
                                        <td>
                                            <?php 
                                             $statusBadge = 'gray';
                                             if ($tx['status'] === 'captured') $statusBadge = 'success';
                                             elseif ($tx['status'] === 'pending') $statusBadge = 'amber';
                                             elseif ($tx['status'] === 'failed') $statusBadge = 'danger';
                                            ?>
                                            <span class="adm-badge <?= $statusBadge ?>"><?= ucfirst(htmlspecialchars($tx['status'])) ?></span>
                                        </td>
                                        <td>
                                            <?php if (!empty($tx['utr_reference'])): ?>
                                                <code style="background:#FAF5E8; padding:2px 6px; border-radius:4px; color:#8A681F; font-weight:700;"><?= htmlspecialchars($tx['utr_reference']) ?></code>
                                            <?php elseif (!empty($tx['gateway_payment_id'])): ?>
                                                <span style="font-size:0.75rem; color:#475569; font-family:monospace;"><?= htmlspecialchars($tx['gateway_payment_id']) ?></span>
                                            <?php else: ?>
                                                <span style="color:#94A3B8; font-size:0.75rem;">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="font-size:0.75rem; color:#64748B;"><?= date('d M Y, h:i A', strtotime($tx['created_at'])) ?></td>
                                        <td>
                                            <div style="display:flex; gap:4px; align-items:center;">
                                                <a href="/admin/payments/view.php?id=<?= $tx['id'] ?>" class="dt-btn dt-btn-pale dt-btn-sm" style="text-decoration:none; display:inline-flex; align-items:center; gap:4px; padding:3px 8px; font-size:0.72rem; font-weight:700;">
                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                    <span>View</span>
                                                </a>
                                                <button type="button" class="dt-btn dt-btn-pale dt-btn-sm" style="display:inline-flex; align-items:center; gap:4px; padding:3px 8px; font-size:0.72rem;" onclick="viewPayload(<?= htmlspecialchars(json_encode($tx, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8') ?>)">
                                                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                                    <span>Payload</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" style="text-align:center; padding:35px; color:#64748B;">
                                        <?= $ledgerAvailable ? 'No transactions found matching current filter criteria.' : 'Transaction results are unavailable until the live payment database can be read.' ?>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if ($ledgerAvailable && $ledgerTotal !== null): ?>
                <nav aria-label="Payment transaction pages" style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; margin:12px 0 4px;">
                    <span style="font-size:0.8rem; color:#64748B;">Showing <?= number_format($pageFirstRecord) ?>–<?= number_format($pageLastRecord) ?> of <?= number_format($ledgerTotal) ?> transactions</span>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <?php if ($currentPage > 1): ?>
                            <a rel="prev" class="dt-btn dt-btn-pale" href="<?= htmlspecialchars($paymentPageUrl($currentPage - 1), ENT_QUOTES, 'UTF-8') ?>" style="text-decoration:none; min-height:36px; display:inline-flex; align-items:center;">Previous</a>
                        <?php else: ?>
                            <span class="dt-btn dt-btn-pale" aria-disabled="true" style="min-height:36px; display:inline-flex; align-items:center; opacity:0.55;">Previous</span>
                        <?php endif; ?>
                        <span aria-current="page" style="font-size:0.8rem; color:#475569; min-width:78px; text-align:center;">Page <?= number_format($currentPage) ?> of <?= number_format($ledgerPageCount) ?></span>
                        <?php if ($currentPage < $ledgerPageCount): ?>
                            <a rel="next" class="dt-btn dt-btn-gold" href="<?= htmlspecialchars($paymentPageUrl($currentPage + 1), ENT_QUOTES, 'UTF-8') ?>" style="text-decoration:none; min-height:36px; display:inline-flex; align-items:center;">Next</a>
                        <?php else: ?>
                            <span class="dt-btn dt-btn-gold" aria-disabled="true" style="min-height:36px; display:inline-flex; align-items:center; opacity:0.55;">Next</span>
                        <?php endif; ?>
                    </div>
                </nav>
            <?php endif; ?>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<!-- Modal: Raw Payload & Audit Viewer -->
<div class="dt-payload-modal-bg" id="payloadModalBg" onclick="if(event.target===this)this.classList.remove('active');">
    <div class="dt-payload-card">
        <div style="padding:14px 18px; border-bottom:1px solid #E2E8F0; display:flex; justify-content:space-between; align-items:center;">
            <h3 style="margin:0; font-size:0.95rem; font-family:var(--adm-font-serif); color:#8A681F;" id="payloadModalTitle">Transaction Audit Record</h3>
            <button type="button" class="dt-btn dt-btn-pale dt-btn-sm" style="border:none; padding:4px; display:inline-flex; align-items:center; justify-content:center; cursor:pointer;" onclick="document.getElementById('payloadModalBg').classList.remove('active')">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            </button>
        </div>
        <div class="dt-payload-body" id="payloadModalContent"></div>
    </div>
</div>

<script>
function viewPayload(tx) {
    document.getElementById('payloadModalTitle').textContent = `Transaction #${tx.id} — Order ${tx.order_number}`;
    document.getElementById('payloadModalContent').textContent = JSON.stringify(tx, null, 4);
    document.getElementById('payloadModalBg').classList.add('active');
}

function exportPaymentLedgerCsv() {
    const params = new URLSearchParams(window.location.search);
    params.set('export', 'csv');
    window.dtDownloadCsv(window.location.pathname + '?' + params.toString(), 'dtbrand-payments.csv');
}
</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
