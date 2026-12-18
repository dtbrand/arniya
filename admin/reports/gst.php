<?php
/** Recorded order GST fields. This page is a review aid, not a statutory filing export. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/ReportManager.php';

use DTBrand\Database;
use DTBrand\ReportManager;

$range = isset($_GET['range']) && in_array($_GET['range'], ['all', 'today', '7d', '30d', 'mtd', 'ytd'], true) ? $_GET['range'] : 'mtd';
[$startDate, $endDate] = ReportManager::parseDateRange($range);
$pdo = Database::getConnection();
$dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';
$orders = [];
$rateGroups = [];
$recordedGst = 0.0;
$recordedGstCount = 0;
$missingGstCount = 0;
$subtotalLessDiscount = 0.0;

if ($dataStatus === 'database') {
    try {
        $stmt = $pdo->prepare("SELECT order_number, subtotal, discount, gst_rate, gst_amount, created_at FROM orders WHERE created_at BETWEEN :start_date AND :end_date AND LOWER(COALESCE(fulfillment_status, '')) != 'cancelled' ORDER BY id DESC");
        $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
        $orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($orders as $order) {
            $base = max(0.0, (float)($order['subtotal'] ?? 0) - (float)($order['discount'] ?? 0));
            $subtotalLessDiscount += $base;
            $rateKey = ($order['gst_rate'] === null || $order['gst_rate'] === '') ? 'Not recorded' : number_format((float)$order['gst_rate'], 2, '.', '') . '%';
            if (!isset($rateGroups[$rateKey])) $rateGroups[$rateKey] = ['orders' => 0, 'base' => 0.0, 'gst' => 0.0, 'gst_rows' => 0, 'missing_gst_rows' => 0];
            $rateGroups[$rateKey]['orders']++;
            $rateGroups[$rateKey]['base'] += $base;

            if ($order['gst_amount'] === null || $order['gst_amount'] === '') {
                $missingGstCount++;
                $rateGroups[$rateKey]['missing_gst_rows']++;
            } else {
                $recordedGst += (float)$order['gst_amount'];
                $recordedGstCount++;
                $rateGroups[$rateKey]['gst'] += (float)$order['gst_amount'];
                $rateGroups[$rateKey]['gst_rows']++;
            }
        }
    } catch (Throwable $e) {
        error_log('Recorded GST report query failed: ' . $e->getMessage());
        $dataStatus = 'query_error';
        $orders = [];
        $rateGroups = [];
    }
}

if (($_GET['download'] ?? '') === 'recorded_gst') {
    if (in_array($dataStatus, ['unavailable', 'query_error'], true)) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Order tax records could not be loaded; no CSV was generated.']);
        exit;
    }

    $safeCell = static function ($value): string {
        $text = (string)$value;
        return ($text !== '' && preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $text)) ? "'" . $text : $text;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=Recorded_Order_Tax_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $range) . '.csv');
    header('Pragma: no-cache');
    header('Expires: 0');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Order Number', 'Created At', 'Order Subtotal (INR)', 'Discount (INR)', 'Subtotal Less Discount (INR)', 'GST Rate (Recorded)', 'GST Amount (Recorded, INR)']);
    foreach ($orders as $order) {
        fputcsv($out, [
            $safeCell($order['order_number'] ?? ''),
            $safeCell($order['created_at'] ?? ''),
            $order['subtotal'] === null ? 'N/A' : number_format((float)$order['subtotal'], 2, '.', ''),
            $order['discount'] === null ? 'N/A' : number_format((float)$order['discount'], 2, '.', ''),
            number_format(max(0.0, (float)($order['subtotal'] ?? 0) - (float)($order['discount'] ?? 0)), 2, '.', ''),
            $order['gst_rate'] === null ? 'N/A' : number_format((float)$order['gst_rate'], 2, '.', '') . '%',
            $order['gst_amount'] === null ? 'N/A' : number_format((float)$order['gst_amount'], 2, '.', '')
        ]);
    }
    fclose($out);
    exit;
}

$page_title = 'Recorded Order Tax Summary';
$active_nav = 'reports';
$current_subnav = 'gst';
$rupeeSvg = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12M6 8h12M6 13l8.5 8M6 13h3a4 4 0 0 0 0-8"></path></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?> — DT Brand's Admin</title>
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <style>
        .gst-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px;margin:18px 0}
        .gst-card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px}
        .gst-label{font-size:.75rem;font-weight:700;color:#64748b;text-transform:uppercase}
        .gst-value{font-size:1.35rem;font-weight:800;color:#111827;margin-top:7px}
        .gst-alert{padding:13px 16px;margin:16px 0;border-radius:9px;background:#fffbeb;border:1px solid #fcd34d;color:#713f12}
        .gst-toolbar{display:flex;gap:12px;align-items:end;flex-wrap:wrap;margin:16px 0}
        .gst-toolbar select{min-height:40px;padding:8px 10px;border:1px solid #d4af37;border-radius:8px;background:#fff;color:#1f2937}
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
                    <h1 class="adm-page-title"><span>Recorded Order Tax Summary</span></h1>
                    <p class="adm-page-subtitle">Saved GST rates and amounts from non-cancelled orders. This report does not determine tax treatment, place of supply, HSN classification, or filing readiness.</p>
                </div>
                <div class="adm-page-actions" style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="/admin/reports/" class="dt-btn dt-btn-pale">Back to Reports</a>
                    <?php if ($dataStatus === 'database'): ?>
                    <button type="button" class="dt-btn dt-btn-gold" onclick="window.dtDownloadCsv('/admin/reports/gst.php?download=recorded_gst&amp;range=<?= rawurlencode($range) ?>', 'Recorded_Order_Tax_<?= htmlspecialchars($range, ENT_QUOTES, 'UTF-8') ?>.csv')">Export Recorded Order Tax CSV</button>
                    <?php else: ?>
                    <span class="dt-btn dt-btn-pale" aria-disabled="true">Export unavailable</span>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (in_array($dataStatus, ['unavailable', 'query_error'], true)): ?>
            <div class="gst-alert" role="alert">Order tax data could not be loaded. Values are unavailable, not zero.</div>
            <?php endif; ?>

            <form method="get" class="gst-toolbar">
                <label for="gst-range" style="font-size:.8rem;font-weight:700;color:#64748b;">Date range</label>
                <select id="gst-range" name="range" onchange="this.form.submit()">
                    <?php foreach (['mtd' => 'This month', 'today' => 'Today', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'ytd' => 'Year to date', 'all' => 'All time'] as $rangeKey => $rangeLabel): ?>
                    <option value="<?= htmlspecialchars($rangeKey) ?>" <?= $range === $rangeKey ? 'selected' : '' ?>><?= htmlspecialchars($rangeLabel) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="hidden" name="view" value="1">
            </form>

            <div class="gst-kpis">
                <div class="gst-card"><div class="gst-label">Orders in range</div><div class="gst-value"><?= in_array($dataStatus, ['unavailable', 'query_error'], true) ? 'N/A' : number_format(count($orders)) ?></div></div>
                <div class="gst-card"><div class="gst-label">Subtotal less discount</div><div class="gst-value"><?= in_array($dataStatus, ['unavailable', 'query_error'], true) ? 'N/A' : $rupeeSvg . ' ' . number_format($subtotalLessDiscount, 2) ?></div></div>
                <div class="gst-card"><div class="gst-label">GST amount recorded</div><div class="gst-value"><?= in_array($dataStatus, ['unavailable', 'query_error'], true) ? 'N/A' : ($recordedGstCount ? $rupeeSvg . ' ' . number_format($recordedGst, 2) : 'N/A') ?></div><div class="gst-label" style="margin-top:6px;"><?= $recordedGstCount ?> orders with amount; <?= $missingGstCount ?> missing amount</div></div>
            </div>

            <div class="dt-report-table-card">
                <div class="dt-report-table-header"><div class="dt-report-table-title"><span>Orders grouped by saved GST rate</span></div><span class="dt-badge blue"><?= htmlspecialchars($startDate) ?> to <?= htmlspecialchars($endDate) ?></span></div>
                <div class="adm-table-responsive" style="overflow-x:auto;">
                    <table class="dt-report-table">
                        <thead><tr><th>GST Rate (Recorded)</th><th style="text-align:right">Orders</th><th style="text-align:right">Subtotal Less Discount (INR)</th><th style="text-align:right">Recorded GST Amount (INR)</th><th style="text-align:right">Orders Missing GST Amount</th></tr></thead>
                        <tbody>
                            <?php if (in_array($dataStatus, ['unavailable', 'query_error'], true)): ?>
                            <tr><td colspan="5">Order tax records are unavailable.</td></tr>
                            <?php elseif (!$rateGroups): ?>
                            <tr><td colspan="5">No non-cancelled orders were found in this date range.</td></tr>
                            <?php else: foreach ($rateGroups as $rate => $group): ?>
                            <tr><td><?= htmlspecialchars($rate) ?></td><td style="text-align:right"><?= number_format($group['orders']) ?></td><td style="text-align:right"><?= $rupeeSvg ?> <?= number_format($group['base'], 2) ?></td><td style="text-align:right"><?= $group['gst_rows'] ? $rupeeSvg . ' ' . number_format($group['gst'], 2) : 'N/A' ?></td><td style="text-align:right"><?= number_format($group['missing_gst_rows']) ?></td></tr>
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
</body>
</html>
