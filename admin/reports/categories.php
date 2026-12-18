<?php
/**
 * categories.php — DT Brand's & Jai Hanuman Tex Category Sales & Margins
 * Section 33: Reports / Analytics & Export Suite
 */

/* DT admin access guard */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

require_once __DIR__ . '/../../src/ReportManager.php';
use DTBrand\ReportManager;

$catData = ReportManager::getCategoriesReport();
$categoryUnavailable = in_array($catData['data_status'] ?? 'unavailable', ['unavailable', 'query_error'], true);
$categoryDemo = ($catData['data_status'] ?? '') === 'demo';

$page_title = "Category Sales";
$active_nav = "reports";
$current_subnav = "categories";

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
                        <span>Category Sales</span>
                        <span class="dt-badge gold">Product Mix</span>
                    </h1>
                    <p class="adm-page-subtitle">Review product counts, recorded order item subtotals, and category share.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:10px; align-items:center;">
                    <a href="/admin/reports/" class="dt-btn dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        All Reports
                    </a>
                    <button type="button" class="dt-btn dt-btn-gold" data-export-type="categories" data-export-format="csv">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        Export Categories CSV
                    </button>
                </div>
            </div>

            <?php if ($categoryUnavailable): ?>
                <div class="dt-report-alert" role="alert">Category data could not be loaded. Check the products and order items tables, then refresh.</div>
            <?php elseif ($categoryDemo): ?>
                <div class="dt-report-alert" role="status">Demo category data is shown. It does not represent live catalog or order records.</div>
            <?php endif; ?>

            <!-- Summary KPI Ribbon -->
            <div class="dt-report-kpi-grid">
                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Total Catalog GMV</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>
                        </div>
                    </div>
                    <div class="dt-report-kpi-val"><?= $categoryUnavailable ? 'N/A' : $rupeeSvg . ' ' . number_format($catData['total_gmv']) ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge emerald"><?= $categoryUnavailable ? 'Source unavailable' : count($catData['categories']) . ' Categories' ?></span>
                    </div>
                </div>

                <div class="dt-report-kpi-card">
                    <div class="dt-report-kpi-top">
                        <span class="dt-report-kpi-label">Top Category Pillar</span>
                        <div class="dt-report-kpi-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                        </div>
                    </div>
                    <?php $topCat = !empty($catData['categories']) ? $catData['categories'][0] : null; ?>
                    <div class="dt-report-kpi-val"><?= $categoryUnavailable ? 'N/A' : ($topCat ? htmlspecialchars($topCat['name']) : 'None recorded') ?></div>
                    <div class="dt-report-kpi-sub">
                        <span class="dt-badge gold"><?= $categoryUnavailable || !$topCat || $topCat['share_pct'] === null ? 'Share unavailable' : $topCat['share_pct'] . '% of recorded subtotal' ?></span>
                    </div>
                </div>
            </div>

            <!-- Categories Table Card -->
            <div class="dt-report-table-card">
                <div class="dt-report-table-header">
                    <div class="dt-report-table-title">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                        <span>Category Pillars &amp; Commercial Breakdown</span>
                    </div>
                </div>
                <div class="adm-table-responsive" style="overflow-x:auto;">
                    <table class="dt-report-table">
                        <thead>
                            <tr>
                                <th>Category Name</th>
                                <th style="text-align:center;">Products</th>
                                <th style="text-align:center;">Units Sold</th>
                                <th style="text-align:right;">Average Price Point</th>
                                <th style="text-align:right;">Recorded Order Item Subtotal</th>
                                <th style="text-align:center;">Subtotal Share</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($categoryUnavailable): ?>
                            <tr><td colspan="6">Category data is unavailable.</td></tr>
                            <?php elseif (empty($catData['categories'])): ?>
                            <tr><td colspan="6">No categories found.</td></tr>
                            <?php endif; ?>
                            <?php foreach ($catData['categories'] as $c): ?>
                            <tr>
                                <td style="font-weight:700; color:#111827;"><?= htmlspecialchars($c['name']) ?></td>
                                <td style="text-align:center; font-weight:700;"><?= number_format($c['products_count']) ?></td>
                                <td style="text-align:center; font-weight:800;"><?= number_format($c['units_sold']) ?></td>
                                <td style="text-align:right; color:#475569;"><?= $rupeeSvg ?> <?= number_format($c['avg_price']) ?></td>
                                <td style="text-align:right; font-weight:800; color:#111827;"><?= $rupeeSvg ?> <?= number_format($c['gmv']) ?></td>
                                <td style="text-align:center;">
                                    <div style="display:flex; align-items:center; gap:8px; justify-content:center;">
                                        <div class="dt-progress-bar-wrap" style="width:90px;">
                                            <div class="dt-progress-bar-fill" style="width:<?= $c['share_pct'] ?? 0 ?>%;"></div>
                                        </div>
                                        <span style="font-size:0.78rem; font-weight:800;"><?= $c['share_pct'] === null ? 'N/A' : $c['share_pct'] . '%' ?></span>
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
