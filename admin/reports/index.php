<?php
/**
 * index.php — DT Brand's & Jai Hanuman Tex Master Business Intelligence & Analytics Hub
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
require_once __DIR__ . '/../../src/AdminSecurityManager.php';
use DTBrand\ReportManager;
use DTBrand\AdminSecurityManager;

$rangeFilter = dt_reports_normalize_filter($_GET['range'] ?? null, ['all', 'today', 'yesterday', '7d', '30d', 'mtd', 'last_month', 'ytd'], 'all');
$range = $rangeFilter['value'];
$invalidReportFilter = $rangeFilter['invalid'];
$kpis = ReportManager::getSummaryKpis($range);
$sales = ReportManager::getSalesReport($range);
$summaryUnavailable = in_array($kpis['data_status'] ?? 'unavailable', ['unavailable', 'query_error'], true);
$salesUnavailable = in_array($sales['data_status'] ?? 'unavailable', ['unavailable', 'query_error'], true);
$canManageExpenses = AdminSecurityManager::checkCurrentPermission('reports', 'manage_expenses');

$page_title = "Business Intelligence & Analytics Hub";
$active_nav = "reports";
$current_subnav = "reports";

// Real Indian Rupee SVG Vector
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

            <?php if ($summaryUnavailable): ?>
            <div role="alert" style="margin:0 0 16px;padding:14px 16px;border:1px solid #DC2626;border-radius:10px;background:#FEF2F2;color:#991B1B;">
                Summary metrics could not be loaded. Values are shown as unavailable; they do not mean the database contains zero records.
            </div>
            <?php elseif (($kpis['data_status'] ?? '') === 'demo'): ?>
            <div role="status" style="margin:0 0 16px;padding:14px 16px;border:1px solid #D97706;border-radius:10px;background:#FFFBEB;color:#92400E;">
                Demo figures are enabled for this test environment. They are illustrative and are not business records.
            </div>
            <?php endif; ?>
            
            <!-- Page Header -->
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Business Intelligence &amp; Analytics Hub</span>
                        <span class="dt-badge gold">Order Records</span>
                    </h1>
                    <p class="adm-page-subtitle">Unified reporting suite covering sales, orders, wholesale revenue, inventory stock and listed-price exposure, role distribution, payments, carriers, and returns.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:10px; align-items:center;">
                    <a href="/admin/reports/export.php" class="dt-btn dt-btn-pale">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        Export Studio
                    </a>
                    <button type="button" class="dt-btn dt-btn-gold dt-print-trigger">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                        Print Executive Summary
                    </button>
                </div>
            </div>

            <!-- Filter Toolbar -->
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
                    <button type="button" class="dt-btn dt-btn-pale" data-export-type="sales" data-export-format="csv" style="padding:6px 12px; font-size:0.75rem;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                        Download CSV
                    </button>
                    <button type="button" class="dt-btn dt-btn-gold" data-export-type="sales" data-export-format="excel" style="padding:6px 12px; font-size:0.75rem;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                        Download Excel
                    </button>
                </div>
            </div>

            <!-- Master KPI Ribbon Grid -->
            <div class="dt-report-kpi-grid">
                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Recorded Order Value</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $summaryUnavailable ? 'N/A' : $rupeeSvg . ' ' . number_format($kpis['gross_revenue']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge emerald"><?= $summaryUnavailable ? 'N/A' : $kpis['total_orders'] ?> Orders</span>
                        <span>AOV: <?= $summaryUnavailable || $kpis['aov'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($kpis['aov']) ?></span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Net Retained Profit</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="8" r="7"></circle><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"></polyline></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $summaryUnavailable || $kpis['net_profit'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($kpis['net_profit']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge gold">Margin requires actual cost data</span>
                        <span>Gross: <?= $summaryUnavailable || $kpis['gross_profit'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($kpis['gross_profit']) ?></span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">GST Tax Provision</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $summaryUnavailable ? 'N/A' : $rupeeSvg . ' ' . number_format($kpis['gst_collected']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge blue">Saved GST Totals</span>
                        <span>Rate and filing status require tax review</span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Returns &amp; Refunds</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $summaryUnavailable || $kpis['return_rate'] === null ? 'N/A' : $kpis['return_rate'] . '%' ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge crimson"><?= $summaryUnavailable ? 'N/A' : $kpis['total_returns'] ?> Returns</span>
                        <span><?= $summaryUnavailable ? 'N/A' : 'Return-record amount: ' . $rupeeSvg . ' ' . number_format($kpis['refund_amount']) . ' · payout unverified' ?></span>
                    </div>
                </div>
            </div>

            <!-- Section 33 Comprehensive Reports Grid (12 Reports) -->
            <div class="adm-card" style="margin-bottom:24px;">
                <div class="adm-card-head" style="border-bottom:1px solid #E2E8F0; padding:16px 20px;">
                    <h2 class="adm-card-title" style="font-size:1.1rem; font-weight:800; color:#111827;">
                        <span>All Reports &amp; Intelligence Modules</span>
                    </h2>
                </div>
                <div style="padding:20px;">
                    <div class="dt-report-cards-grid">
                        
                        <!-- 1. Sales & Channel -->
                        <a href="/admin/reports/sales.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Sales &amp; Channel Analytics</div>
                                    <div class="dt-report-nav-desc">Recorded order totals, order counts, and shares across known and other channels.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge gold">4 Channels + Other</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 2. Orders Funnel -->
                        <a href="/admin/reports/orders.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Orders Funnel &amp; Status Mix</div>
                                    <div class="dt-report-nav-desc">Saved fulfillment/order status counts, payment status totals, and cancellation share.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge blue"><?= $summaryUnavailable ? 'N/A' : $kpis['total_orders'] ?> Orders</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 3. Revenue & P&L -->
                        <a href="/admin/reports/revenue.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Revenue &amp; P&amp;L Statement</div>
                                    <div class="dt-report-nav-desc">Recorded order revenue and app-entered operating expenses; gross and net profit stay unavailable until sales can be matched to purchase costs.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge emerald">P&amp;L Ledger</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <?php if ($canManageExpenses): ?>
                        <a href="/admin/reports/expenses.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="2"></rect><path d="M8 2v4M16 2v4M7 10h10M7 14h6"></path></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Operating Expense Ledger</div>
                                    <div class="dt-report-nav-desc">Dated INR entries with invoice references and linked full reversals.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge gold">Append-only</span>
                                <span class="dt-report-nav-arrow">Manage Ledger <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>
                        <?php endif; ?>

                        <!-- 4. Products Performance -->
                        <a href="/admin/reports/products.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Product Sales Performance</div>
                                    <div class="dt-report-nav-desc">Lifetime units and recorded order item totals with current listed price and stock.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge gold"><?= $summaryUnavailable ? 'N/A' : $kpis['total_products'] ?> Products</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 5. Categories & Margins -->
                        <a href="/admin/reports/categories.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Category Sales</div>
                                    <div class="dt-report-nav-desc">Product counts and recorded order item subtotal grouped by saved category.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge blue">Category Share</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 6. Inventory & Stock Levels -->
                        <a href="/admin/reports/inventory.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Inventory &amp; Stock Levels</div>
                                    <div class="dt-report-nav-desc">Recorded stock quantities and listed-price exposure; current stock cost remains unavailable until opening stock and receipt movements are reconciled.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge amber"><?= $summaryUnavailable ? 'N/A' : $kpis['low_stock_count'] ?> Low Stock</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 7. Customer Order Summary -->
                        <a href="/admin/reports/customers.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Customer Order Summary</div>
                                    <div class="dt-report-nav-desc">Customer records, non-cancelled order totals, and saved location fields.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge emerald"><?= $summaryUnavailable ? 'N/A' : $kpis['total_customers'] ?> Buyers</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 8. Role Distribution -->
                        <a href="/admin/reports/roles.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><line x1="19" y1="8" x2="19" y2="14"></line><line x1="22" y1="11" x2="16" y2="11"></line></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Role Distribution Analytics</div>
                                    <div class="dt-report-nav-desc">Recorded accounts and non-cancelled order totals by supported role, including unmapped values.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge gold">5 Roles + Other</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 9. Payment Gateways -->
                        <a href="/admin/reports/payments.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Payment Method Summary</div>
                                    <div class="dt-report-nav-desc">Order totals grouped by saved payment method; gateway fees and bank settlement are not recorded here.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge emerald">Saved Methods</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 10. Shipping Logistics -->
                        <a href="/admin/reports/shipping.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Shipping &amp; Carrier Summary</div>
                                    <div class="dt-report-nav-desc">Saved carrier assignments with recorded delivery and return statuses; transit durations are unavailable.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge blue">3 Carriers</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 11. Coupons & Discounts -->
                        <a href="/admin/reports/coupons.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Coupons &amp; Recorded Redemptions</div>
                                    <div class="dt-report-nav-desc">Coupon definitions and redemption-ledger counts, recorded discounts, and attributed order subtotals.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge gold">Redemption Ledger</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                        <!-- 12. Returns & Refunds -->
                        <a href="/admin/reports/returns.php" class="dt-report-nav-card">
                            <div class="dt-report-nav-top">
                                <div class="dt-report-nav-icon-wrap">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>
                                </div>
                                <div>
                                    <div class="dt-report-nav-title">Returns, Exchanges &amp; Refunds</div>
                                    <div class="dt-report-nav-desc">Saved return cases, reasons, statuses, and recorded case amounts.</div>
                                </div>
                            </div>
                            <div class="dt-report-nav-bottom">
                                <span class="dt-report-nav-badge dt-badge crimson"><?= $summaryUnavailable ? 'N/A' : $kpis['total_returns'] ?> Cases</span>
                                <span class="dt-report-nav-arrow">View Report <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"></polyline></svg></span>
                            </div>
                        </a>

                    </div>
                </div>
            </div>

            <!-- Quick Channel Comparison Table -->
            <div class="dt-report-table-card">
                <div class="dt-report-table-header">
                    <div class="dt-report-table-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line></svg>
                        <span>Channel Sales Performance Breakdown</span>
                    </div>
                    <a href="/admin/reports/sales.php" class="dt-btn dt-btn-pale" style="padding:4px 10px; font-size:0.75rem;">Full Channel Analytics</a>
                </div>
                <div class="adm-table-responsive" style="overflow-x:auto;">
                    <table class="dt-report-table">
                        <thead>
                            <tr>
                                <th>Sales Channel</th>
                                <th style="text-align:center;">Orders</th>
                                <th style="text-align:right;">Recorded Order Value</th>
                                <th style="text-align:right;">Average Order Value</th>
                                <th style="text-align:center;">Revenue Share</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($salesUnavailable): ?>
                            <tr><td colspan="5" style="padding:18px;text-align:center;color:#991B1B;">Channel sales data could not be loaded.</td></tr>
                            <?php elseif (empty($sales['channels'])): ?>
                            <tr><td colspan="5" style="padding:18px;text-align:center;color:#64748B;">No channel sales records found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($sales['channels'] as $code => $ch): ?>
                            <tr>
                                <td>
                                    <div style="font-weight:700; color:#111827;"><?= htmlspecialchars($ch['name']) ?></div>
                                    <div style="font-size:0.75rem; color:#64748B;">Channel Key: <?= htmlspecialchars($code) ?></div>
                                </td>
                                <td style="text-align:center; font-weight:700;"><?= number_format($ch['count']) ?></td>
                                <td style="text-align:right; font-weight:800; color:#111827;"><?= $rupeeSvg ?> <?= number_format($ch['revenue']) ?></td>
                                <td style="text-align:right; color:#475569;"><?= $ch['aov'] === null ? 'N/A' : $rupeeSvg . ' ' . number_format($ch['aov']) ?></td>
                                <td style="text-align:center;">
                                    <div style="display:flex; align-items:center; gap:8px; justify-content:center;">
                                        <div class="dt-progress-bar-wrap" style="width:70px;">
                                            <div class="dt-progress-bar-fill" style="width:<?= $ch['share'] ?? 0 ?>%; background:<?= $ch['color'] ?>;"></div>
                                        </div>
                                        <span style="font-size:0.78rem; font-weight:800;"><?= $ch['share'] === null ? 'N/A' : $ch['share'] . '%' ?></span>
                                    </div>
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
