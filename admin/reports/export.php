<?php
/**
 * export.php — DT Brand's & Jai Hanuman Tex Unified Export Studio & Executive Print Hub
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

$hasExportPermission = ReportManager::checkExportPermission();

$supportedTypes = ['sales', 'orders', 'revenue', 'pnl', 'products', 'categories', 'inventory', 'customers', 'roles', 'payments', 'shipping', 'coupons', 'returns'];
$typeFilter = dt_reports_normalize_filter($_GET['type'] ?? null, $supportedTypes, 'sales');
$rangeFilter = dt_reports_normalize_filter($_GET['range'] ?? null, ['all', 'today', 'yesterday', '7d', '30d', 'mtd', 'last_month', 'ytd'], 'all');
$formatFilter = dt_reports_normalize_filter($_GET['format'] ?? null, ['', 'csv', 'excel'], '');
$reportType = $typeFilter['value'];
$range = $rangeFilter['value'];
$format = $formatFilter['value'];
$invalidReportFilter = $typeFilter['invalid'] || $rangeFilter['invalid'] || $formatFilter['invalid'];

// Direct trigger download if a format field is supplied.
if (array_key_exists('format', $_GET)) {
    if (!$hasExportPermission) {
        http_response_code(403);
        exit("Permission Denied: You do not have authorization to download exports.");
    }

    if ($invalidReportFilter || !in_array($format, ['csv', 'excel'], true)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_export_options', 'message' => 'Choose a supported report, date range, and CSV format.']);
        exit;
    }

    if ($format === 'excel') {
        ReportManager::exportToExcel($reportType, $range);
    } else {
        ReportManager::exportToCsv($reportType, $range);
    }
    exit;
}

// P&L is a supported export alias for the Revenue & P&L catalog entry. Keep
// page views on that same report instead of silently showing the Sales default.
if ($reportType === 'pnl') {
    $reportType = 'revenue';
}

$reportTypes = ['sales', 'orders', 'revenue', 'products', 'categories', 'inventory', 'customers', 'roles', 'payments', 'shipping', 'coupons', 'returns'];
if (!in_array($reportType, $reportTypes, true)) {
    $reportType = 'sales';
}
$validRanges = ['all', 'today', 'yesterday', '7d', '30d', 'mtd', 'last_month', 'ytd'];
if (!in_array($range, $validRanges, true)) {
    $range = 'all';
}

$page_title = "Unified Export Studio & Print Hub";
$active_nav = "reports";
$current_subnav = "export";

$reportCatalog = [
    'sales'      => ['name' => 'Sales & Channel Analytics',     'desc' => 'Recorded order value, counts, and shares across known and other channels.'],
    'orders'     => ['name' => 'Orders Funnel & Status Mix',    'desc' => 'Saved order and fulfillment status counts with optional status filtering.'],
    'revenue'    => ['name' => 'Revenue & P&L Statement',       'desc' => 'Recorded order revenue; illustrative P&L appears only in opted-in demo mode.'],
    'products'   => ['name' => 'Product Sales Performance',     'desc' => 'All-time units and recorded order item totals; listed price and current stock. The date range does not apply.'],
    'categories' => ['name' => 'Category Sales',                'desc' => 'All-time recorded order item totals and current product counts by category. The date range does not apply.'],
    'inventory'  => ['name' => 'Inventory & Stock Levels',      'desc' => 'Current stock snapshot and listed-price values; cost where stored. The date range does not apply.'],
    'customers'  => ['name' => 'Customer Report',                'desc' => 'Customer records and all-time saved order counts and spend. The date range does not apply.'],
    'roles'      => ['name' => 'Role Distribution Matrix',      'desc' => 'Saved customer accounts and all-time order totals by assigned role. The date range does not apply.'],
    'payments'   => ['name' => 'Payment Method Summary',        'desc' => 'Order totals grouped by recorded payment method; gateway fees are not stored here.'],
    'shipping'   => ['name' => 'Shipping & Carrier Summary',    'desc' => 'Saved carrier assignments and recorded delivery/return statuses.'],
    'coupons'    => ['name' => 'Coupons & Recorded Redemptions','desc' => 'Coupon definitions and all-time redemption-ledger counts and amounts. The date range does not apply.'],
    'returns'    => ['name' => 'Returns & Refund Cases',        'desc' => 'All saved return cases and recorded return amounts. The date range does not apply.'],
];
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
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <?php dt_reports_filter_warning($invalidReportFilter); ?>
            
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Unified Export Studio &amp; Print Hub</span>
                        <span class="dt-badge gold">Data Exporter</span>
                    </h1>
                    <p class="adm-page-subtitle">Permission-controlled CSV exports and Excel-readable CSV downloads. Date ranges apply to sales, orders, revenue, payments, and shipping exports; the other reports show all-time records or a current snapshot. Printed reports use your browser print dialog.</p>
                </div>
                <div class="adm-page-actions">
                    <a href="/admin/reports/" class="dt-btn dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        Back to BI Hub
                    </a>
                </div>
            </div>

            <!-- Permission Notice -->
            <div style="background:#FAF5E8; border:1px solid #D4AF37; border-radius:10px; padding:14px 18px; margin-bottom:24px; display:flex; align-items:center; justify-content:space-between;">
                <div style="display:flex; align-items:center; gap:12px;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
                    <div>
                        <div style="font-weight:800; font-size:0.9rem; color:#111827;">Export Security &amp; Permission Status</div>
                        <div style="font-size:0.78rem; color:#705114;">Exports are restricted to authenticated admin and managerial sessions. Formula injection sanitization is active.</div>
                    </div>
                </div>
                        <span class="dt-badge <?= $hasExportPermission ? 'emerald' : 'crimson' ?>" style="font-weight:800;"><?= $hasExportPermission ? 'Export permitted' : 'Export restricted' ?></span>
            </div>

            <!-- Export Form Card -->
            <div class="dt-report-table-card" style="padding:24px; margin-bottom:24px;">
                <h2 style="font-size:1.1rem; font-weight:800; margin-bottom:16px; color:#111827;">Configure Custom Report Export</h2>
                
                <form method="GET" action="/admin/reports/export.php" style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px; align-items:end;">
                    <div>
                        <label style="display:block; font-size:0.75rem; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:6px;">Select Report Entity</label>
                        <select name="type" class="dt-report-select" style="width:100%; height:40px; padding:8px 12px; border:1px solid #CBD5E1; border-radius:8px; font-size:0.85rem; font-weight:600; color:#111827; background:#FFFFFF;">
                            <?php foreach ($reportCatalog as $key => $r): ?>
                            <option value="<?= $key ?>" <?= $reportType === $key ? 'selected' : '' ?>><?= htmlspecialchars($r['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label style="display:block; font-size:0.75rem; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:6px;">Date Range (Supported Reports)</label>
                        <select name="range" class="dt-report-select" style="width:100%; height:40px; padding:8px 12px; border:1px solid #CBD5E1; border-radius:8px; font-size:0.85rem; font-weight:600; color:#111827; background:#FFFFFF;">
                            <option value="all" <?= $range === 'all' ? 'selected' : '' ?>>All Time (Complete Ledger)</option>
                            <option value="today" <?= $range === 'today' ? 'selected' : '' ?>>Today</option>
                            <option value="yesterday" <?= $range === 'yesterday' ? 'selected' : '' ?>>Yesterday</option>
                            <option value="7d" <?= $range === '7d' ? 'selected' : '' ?>>Last 7 Days</option>
                            <option value="30d" <?= $range === '30d' ? 'selected' : '' ?>>Last 30 Days</option>
                            <option value="mtd" <?= $range === 'mtd' ? 'selected' : '' ?>>This Month (MTD)</option>
                            <option value="last_month" <?= $range === 'last_month' ? 'selected' : '' ?>>Last Month</option>
                            <option value="ytd" <?= $range === 'ytd' ? 'selected' : '' ?>>This Calendar Year (YTD)</option>
                        </select>
                    </div>

                    <div>
                        <label style="display:block; font-size:0.75rem; font-weight:700; color:#475569; text-transform:uppercase; margin-bottom:6px;">Target Format</label>
                        <select name="format" class="dt-report-select" style="width:100%; height:40px; padding:8px 12px; border:1px solid #CBD5E1; border-radius:8px; font-size:0.85rem; font-weight:600; color:#111827; background:#FFFFFF;">
                            <option value="csv">Standard CSV (RFC-4180 + UTF-8 BOM)</option>
                            <option value="excel">Excel-readable CSV (.csv)</option>
                        </select>
                    </div>

                    <div>
                        <button type="submit" class="dt-btn dt-btn-gold" style="width:100%; height:40px; justify-content:center;" <?= $hasExportPermission ? '' : 'disabled' ?>>
                            <?php if (!$hasExportPermission): ?>
                            <span>Export Permission Required</span>
                            <?php else: ?>
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                            Generate &amp; Download
                            <?php endif; ?>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Quick Export Directory Table -->
            <div class="dt-report-table-card">
                <div class="dt-report-table-header">
                    <div class="dt-report-table-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        <span>Direct 1-Click Export Station</span>
                    </div>
                </div>
                <div class="adm-table-responsive" style="overflow-x:auto;">
                    <table class="dt-report-table">
                        <thead>
                            <tr>
                                <th>Report Domain</th>
                                <th>Report Scope &amp; Contents</th>
                                <th style="text-align:center;">Download CSV</th>
                                <th style="text-align:center;">Download Excel-readable CSV</th>
                                <th style="text-align:center;">Live View</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reportCatalog as $key => $r): ?>
                            <tr>
                                <td style="font-weight:700; color:#111827;"><?= htmlspecialchars($r['name']) ?></td>
                                <td style="color:#64748B; font-size:0.78rem;"><?= htmlspecialchars($r['desc']) ?></td>
                                <td style="text-align:center;">
                                    <?php if ($hasExportPermission): ?>
                                    <button type="button" data-export-type="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" data-export-format="csv" class="dt-btn dt-btn-pale" style="padding:4px 10px; font-size:0.72rem;">CSV</button>
                                    <?php else: ?><span class="dt-badge crimson">Restricted</span><?php endif; ?>
                                </td>
                                <td style="text-align:center;">
                                    <?php if ($hasExportPermission): ?>
                                    <button type="button" data-export-type="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>" data-export-format="excel" class="dt-btn dt-btn-gold" style="padding:4px 10px; font-size:0.72rem;">Excel CSV</button>
                                    <?php else: ?><span class="dt-badge crimson">Restricted</span><?php endif; ?>
                                </td>
                                <td style="text-align:center;">
                                    <a href="/admin/reports/<?= $key ?>.php" class="dt-btn dt-btn-pale" style="padding:4px 8px; font-size:0.72rem;">View &rarr;</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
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
