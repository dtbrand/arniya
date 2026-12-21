<?php
/**
 * revenue.php — DT Brand's & Jai Hanuman Tex Master Revenue & Net Profit Statement Engine
 * Section 33: Reports / Analytics & Export Suite
 */

/* DT admin access guard */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

require_once __DIR__ . '/report-filters.php';
require_once __DIR__ . '/../../src/ReportManager.php';
use DTBrand\ReportManager;

$rangeFilter = dt_reports_normalize_filter($_GET['range'] ?? null, ['all', 'today', 'yesterday', '7d', '30d', 'mtd', 'last_month', 'ytd'], 'all');
$range = $rangeFilter['value'];
$invalidReportFilter = $rangeFilter['invalid'];

// Handle Direct CSV Export if requested
if (isset($_GET['download']) && in_array($_GET['download'], ['pnl', 'csv', 'excel'], true)) {
    if ($invalidReportFilter) {
        http_response_code(400);
        exit('Choose a supported report date range before exporting.');
    }
    if ($_GET['download'] === 'excel') {
        ReportManager::exportToExcel('revenue', $range);
    } else {
        ReportManager::exportToCsv('revenue', $range);
    }
    exit;
}

$revData = ReportManager::getRevenueReport($range);
$revenueUnavailable = in_array($revData['data_status'] ?? 'unavailable', ['unavailable', 'query_error'], true);

$page_title = "Recorded Order Value & P&L Statement";
$active_nav = "reports";
$current_subnav = "revenue";

$rupeeSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-1.5px; display:inline-block;"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700;800&family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/reports/reports.css?v=<?= @filemtime(__DIR__ . '/reports.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/reports/report-range-controls.css?v=<?= @filemtime(__DIR__ . '/report-range-controls.css') ?: '1' ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <?php dt_reports_filter_warning($invalidReportFilter); ?>

            <?php if ($revenueUnavailable): ?>
            <div role="alert" style="margin:0 0 16px;padding:14px 16px;border:1px solid #DC2626;border-radius:10px;background:#FEF2F2;color:#991B1B;">Revenue records could not be loaded. Check the order data source, then refresh.</div>
            <?php elseif (($revData['data_mode'] ?? '') === 'demo'): ?>
            <div role="status" style="margin:0 0 16px;padding:14px 16px;border:1px solid #D97706;border-radius:10px;background:#FFFBEB;color:#92400E;">
                Demo figures are enabled for this non-production environment. They are illustrative and are not business records.
            </div>
            <?php elseif (empty($revData['pnl_available'])): ?>
            <div role="status" style="margin:0 0 16px;padding:14px 16px;border:1px solid #D4AF37;border-radius:10px;background:#FAF5E8;color:#5A4210;">
                Revenue and app-recorded operating expense entries are read from saved records. Profit and margins remain unavailable until sold quantities are matched to recorded purchase costs using a documented costing method.
            </div>
            <?php endif; ?>
            
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Recorded Order Value &amp; P&amp;L Statement</span>
                        <span class="dt-badge emerald">P&amp;L Ledger</span>
                    </h1>
                    <p class="adm-page-subtitle">This report sums saved orders that are not marked cancelled; the total can include unpaid or refunded orders and does not represent collected cash. Profit and margin remain unavailable until sold quantities can be matched to recorded purchase costs.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:10px; align-items:center;">
                    <a href="/admin/reports/" class="dt-btn dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        All Reports
                    </a>
                    <button type="button" onclick="window.dtDownloadCsv('/admin/reports/revenue.php?download=pnl&amp;range=<?= rawurlencode($range) ?>', 'dtbrand-revenue.csv')" class="dt-btn dt-btn-gold">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        Download P&amp;L Statement
                    </button>
                </div>
            </div>

            <!-- Toolbar -->
            <div class="dt-report-toolbar">
                <div class="dt-report-toolbar-left">
                    <span style="font-size:0.8rem; font-weight:700; color:#64748B;">Time Window:</span>
                    <div class="dt-report-pill-group">
                        <button type="button" class="dt-report-pill <?= $range === 'all' ? 'active' : '' ?>" data-range="all">All Time</button>
                        <button type="button" class="dt-report-pill <?= $range === 'today' ? 'active' : '' ?>" data-range="today">Today</button>
                        <button type="button" class="dt-report-pill <?= $range === 'yesterday' ? 'active' : '' ?>" data-range="yesterday">Yesterday</button>
                        <button type="button" class="dt-report-pill <?= $range === '7d' ? 'active' : '' ?>" data-range="7d">Last 7 Days</button>
                        <button type="button" class="dt-report-pill <?= $range === '30d' ? 'active' : '' ?>" data-range="30d">Last 30 Days</button>
                        <button type="button" class="dt-report-pill <?= $range === 'mtd' ? 'active' : '' ?>" data-range="mtd">This Month</button>
                        <button type="button" class="dt-report-pill <?= $range === 'last_month' ? 'active' : '' ?>" data-range="last_month">Last Month</button>
                        <button type="button" class="dt-report-pill <?= $range === 'ytd' ? 'active' : '' ?>" data-range="ytd">This Year (YTD)</button>
                    </div>
                </div>
                <div class="dt-report-toolbar-right">
                    <button type="button" class="dt-btn dt-btn-pale dt-print-trigger" style="padding:6px 12px; font-size:0.75rem;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                        Print Statement
                    </button>
                </div>
            </div>

            <!-- Summary KPI Ribbon -->
            <div class="dt-report-kpi-grid">
                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Recorded Order Value</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $revenueUnavailable || $revData['gross_revenue'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['gross_revenue']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge emerald"><?= $revenueUnavailable ? 'Unavailable' : 'Non-cancelled saved orders' ?></span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Total Manufacturing COGS</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $revData['total_cogs'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['total_cogs']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge amber"><?= empty($revData['pnl_available']) ? 'Purchase cost data required' : 'Direct Material &amp; Labor' ?></span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Gross Trading Margin</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $revData['gross_profit'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['gross_profit']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge gold"><?= $revData['gross_margin_pct'] === null ? 'N/A' : $revData['gross_margin_pct'] . '%' ?> Gross Margin</span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Net Retained Profit</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $revData['net_profit'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['net_profit']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge emerald"><?= $revData['net_margin_pct'] === null ? 'N/A' : $revData['net_margin_pct'] . '%' ?> Net Margin</span>
                    </div>
                </div>
            </div>

            <!-- Detailed Statement Ledger Table -->
            <div class="dt-report-table-card">
                <div class="dt-report-table-header">
                    <div class="dt-report-table-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                        <span>Executive Profit &amp; Loss Statement Ledger</span>
                    </div>
                </div>
                <div class="adm-table-responsive" style="overflow-x:auto;">
                    <table class="dt-report-table">
                        <thead>
                            <tr>
                                <th>Ledger Account / Expense Category</th>
                                <th>Operational Description</th>
                                <th style="text-align:right;">Amount (INR)</th>
                                <th style="text-align:center;">Share of Order Value</th>
                                <th style="text-align:center;">Accounting Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr style="background:#F8FAFC; font-weight:800;">
                                <td style="color:#111827;">RECORDED ORDER VALUE</td>
                                <td style="color:#64748B;">Saved B2B and D2C order totals before collection or refund reconciliation</td>
                                <td style="text-align:right; color:#111827;"><?= $revenueUnavailable || $revData['gross_revenue'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['gross_revenue'], 2) ?></td>
                                <td style="text-align:center;"><span class="dt-badge gold"><?= $revenueUnavailable ? 'N/A' : '100.0%' ?></span></td>
                                <td style="text-align:center;"><span class="dt-badge emerald"><?= $revenueUnavailable ? 'Unavailable' : 'Order records' ?></span></td>
                            </tr>
                            <?php foreach ($revData['cogs_items'] as $item): ?>
                            <tr>
                                <td style="padding-left:28px; font-weight:600; color:#334155;"><?= htmlspecialchars($item['name']) ?></td>
                                <td style="color:#64748B; font-size:0.78rem;"><?= htmlspecialchars($item['desc']) ?></td>
                                <td style="text-align:right; color:#B45309; font-weight:700;">- <?= $rupeeSvg ?> <?= number_format($item['amount'], 2) ?></td>
                                <td style="text-align:center; color:#64748B;"><?= $item['pct'] ?>%</td>
                                <td style="text-align:center;"><span class="dt-badge blue"><?= ($revData['data_mode'] ?? '') === 'demo' ? 'Demo estimate' : 'Not recorded' ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                            <tr style="background:#FAF8F4; font-weight:800; border-top:2px solid #E6CA65;">
                                <td style="color:#8A681F;">TOTAL COST OF GOODS SOLD (COGS)</td>
                                <td style="color:#64748B;">Direct textile procurement &amp; artisanal production</td>
                                <td style="text-align:right; color:#B45309;"><?= $revData['total_cogs'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['total_cogs'], 2) ?></td>
                                <td style="text-align:center;"><?= $revData['gross_margin_pct'] === null ? 'N/A' : round(100 - $revData['gross_margin_pct'], 1) . '%' ?></td>
                                <td style="text-align:center;"><span class="dt-badge amber"><?= ($revData['data_mode'] ?? '') === 'demo' ? 'Demo estimate' : 'Not recorded' ?></span></td>
                            </tr>
                            <tr style="background:#F0FDF4; font-weight:800;">
                                <td style="color:#15803D;">GROSS TRADING PROFIT</td>
                                <td style="color:#64748B;">Revenue less recorded costs, when cost data is available</td>
                                <td style="text-align:right; color:#15803D;"><?= $revData['gross_profit'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['gross_profit'], 2) ?></td>
                                <td style="text-align:center;"><span class="dt-badge gold"><?= $revData['gross_margin_pct'] === null ? 'N/A' : $revData['gross_margin_pct'] . '%' ?></span></td>
                                <td style="text-align:center;"><span class="dt-badge emerald"><?= empty($revData['pnl_available']) ? 'Unavailable' : 'Retained' ?></span></td>
                            </tr>
                            <tr>
                                <td style="padding-left:28px; font-weight:600; color:#334155;">Operating &amp; Depot Overheads</td>
                                <td style="color:#64748B; font-size:0.78rem;">App-entered expense rows for this date range; completeness depends on capture and supporting records</td>
                                <td style="text-align:right; color:#DC2626; font-weight:700;">- <?= $revData['operating_expenses'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['operating_expenses'], 2) ?></td>
                                <td style="text-align:center; color:#64748B;"><?= $revData['operating_expenses'] === null ? 'N/A' : (int)($revData['operating_expense_count'] ?? 0) . ' ledger rows' ?></td>
                                <td style="text-align:center;"><span class="dt-badge blue"><?= ($revData['data_mode'] ?? '') === 'demo' ? 'Demo estimate' : (($revData['expense_data_status'] ?? '') === 'unavailable' || ($revData['expense_data_status'] ?? '') === 'query_error' ? 'Unavailable' : 'App ledger entries') ?></span></td>
                            </tr>
                            <tr style="background:#ECFDF5; font-weight:800; font-size:0.95rem; border-top:2px solid #15803D;">
                                <td style="color:#111827;">NET RETAINED PROFIT</td>
                                <td style="color:#64748B;">Post-Operational Retained Net Earnings</td>
                                <td style="text-align:right; color:#15803D;"><?= $revData['net_profit'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($revData['net_profit'], 2) ?></td>
                                <td style="text-align:center;"><span class="dt-badge emerald"><?= $revData['net_margin_pct'] === null ? 'N/A' : $revData['net_margin_pct'] . '%' ?></span></td>
                                <td style="text-align:center;"><span class="dt-badge emerald"><?= empty($revData['pnl_available']) ? 'Unavailable' : 'Surplus' ?></span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
<script src="/admin/reports/reports.js?v=<?= @filemtime(__DIR__ . '/reports.js') ?: '3.2.1' ?>"></script>
</body>
</html>
