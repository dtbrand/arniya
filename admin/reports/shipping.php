<?php
/**
 * shipping.php — DT Brand's & Jai Hanuman Tex Shipping & Carrier Summary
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
$shipData = ReportManager::getShippingReport($range);
$reportUnavailable = in_array($shipData['data_status'] ?? 'unavailable', ['unavailable', 'query_error'], true);
$demoData = ($shipData['data_status'] ?? '') === 'demo';

$page_title = "Shipping & Carrier Summary";
$active_nav = "reports";
$current_subnav = "shipping";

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

            <?php if ($reportUnavailable): ?>
            <div role="alert" style="margin:0 0 16px;padding:14px 16px;border:1px solid #DC2626;border-radius:10px;background:#FEF2F2;color:#991B1B;">Shipping report data could not be loaded. Values are unavailable, not zero.</div>
            <?php elseif ($demoData): ?>
            <div role="status" style="margin:0 0 16px;padding:14px 16px;border:1px solid #D97706;border-radius:10px;background:#FFFBEB;color:#92400E;">Demo figures are enabled for this test environment and are not shipment records.</div>
            <?php endif; ?>
            
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Shipping &amp; Carrier Summary</span>
                        <span class="dt-badge blue">Recorded Statuses</span>
                    </h1>
                    <p class="adm-page-subtitle">Review saved courier assignments, delivered and returned order status counts, and recorded shipping fees. Carrier event logs and delivery timestamps are not stored, so transit and carrier performance rates are unavailable.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:10px; align-items:center;">
                    <a href="/admin/reports/" class="dt-btn dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        All Reports
                    </a>
                    <button type="button" class="dt-btn dt-btn-gold" data-export-type="shipping" data-export-format="csv">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        Export Shipping CSV
                    </button>
                </div>
            </div>

            <!-- Toolbar -->
            <div class="dt-report-toolbar">
                <div class="dt-report-toolbar-left">
                    <span style="font-size:0.8rem; font-weight:700; color:#64748B;">Date Range:</span>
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
                        Print Sheet
                    </button>
                </div>
            </div>

            <!-- Summary KPI Ribbon -->
            <div class="dt-report-kpi-grid">
                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Orders with Carrier Assigned</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $reportUnavailable ? 'N/A' : number_format($shipData['total_dispatched']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge emerald">Origin: <?= htmlspecialchars($shipData['origin_hub']) ?></span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Orders with Delivered Status</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $reportUnavailable ? 'N/A' : number_format($shipData['total_delivered_status_count']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge blue">Saved order status</span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Orders with Returned Status</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $reportUnavailable ? 'N/A' : number_format($shipData['total_returned_status_count']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge emerald">Not an RTO event count</span>
                    </div>
                </div>
            </div>

            <!-- Carrier Table Card -->
            <div class="dt-report-table-card">
                <div class="dt-report-table-header">
                    <div class="dt-report-table-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                        <span>Carrier Assignments and Recorded Status Counts</span>
                    </div>
                </div>
                <div class="adm-table-responsive" style="overflow-x:auto;">
                    <table class="dt-report-table">
                        <thead>
                            <tr>
                                <th>Carrier Partner</th>
                                <th style="text-align:center;">Orders with Carrier Assigned</th>
                                <th style="text-align:center;">Delivered Status</th>
                                <th style="text-align:center;">Returned Status</th>
                                <th style="text-align:right;">Recorded Shipping Fee</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($reportUnavailable): ?>
                            <tr><td colspan="5" style="padding:18px;text-align:center;color:#991B1B;">Shipping report data unavailable.</td></tr>
                            <?php else: foreach ($shipData['carriers'] as $cid => $c): ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700; color:#111827;"><?= htmlspecialchars($c['name']) ?></div>
                                    <div style="font-size:0.75rem; color:#64748B;">Routing Code: <?= htmlspecialchars($cid) ?></div>
                                </td>
                                <td style="text-align:center; font-weight:700;"><?= number_format($c['orders']) ?></td>
                                <td style="text-align:center; font-weight:800; color:#15803D;"><?= number_format($c['delivered']) ?></td>
                                <td style="text-align:center; font-weight:700; color:#DC2626;"><?= number_format($c['returned']) ?></td>
                                <td style="text-align:right; font-weight:800; color:#111827;"><?= $rupeeSvg ?> <?= number_format($c['cost']) ?></td>
                            </tr>
                            <?php endforeach; endif; ?>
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
