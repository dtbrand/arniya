<?php
/* Require the admin guard before handling order data. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * export.php — Order Export Studio & Real Data Exporter
 * DT Brand's & Jai Hanuman Tex — Master Wholesale Architecture
 */

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/OrderManager.php';

use DTBrand\Database;
use DTBrand\OrderManager;

// Live Master Order Dataset from Database
$export_orders = [];
$requestedOrderIds = [];
$orderReadStatus = 'unavailable';
if (isset($_GET['ids'])) {
    if (!is_string($_GET['ids'])) {
        http_response_code(400);
        exit('Select between 1 and 5,000 valid orders to export.');
    }
    $rawOrderIds = explode(',', $_GET['ids']);
    $validOrderIds = count($rawOrderIds) > 0 && count($rawOrderIds) <= 5000;
    foreach ($rawOrderIds as $rawOrderId) {
        if (!preg_match('/^\d+$/', trim($rawOrderId)) || (int)$rawOrderId <= 0) {
            $validOrderIds = false;
            break;
        }
    }
    if (!$validOrderIds) {
        http_response_code(400);
        exit('Select between 1 and 5,000 valid orders to export.');
    }
    $requestedOrderIds = array_values(array_unique(array_map('intval', $rawOrderIds)));
    if (count($requestedOrderIds) !== count($rawOrderIds)) {
        http_response_code(400);
        exit('The selected order list contains duplicate IDs. Refresh the order list and try again.');
    }
}
$db = Database::getConnection();
if ($db !== null && !Database::isMockMode()) {
    try {
        $orderIdFilter = $requestedOrderIds ? 'WHERE o.id IN (' . implode(',', $requestedOrderIds) . ')' : '';
        $expectedOrderCount = $requestedOrderIds
            ? (int)$db->query('SELECT COUNT(*) FROM orders WHERE id IN (' . implode(',', $requestedOrderIds) . ')')->fetchColumn()
            : (int)$db->query('SELECT COUNT(*) FROM orders')->fetchColumn();
        if ($requestedOrderIds && $expectedOrderCount !== count($requestedOrderIds)) {
            http_response_code(404);
            exit('One or more selected orders were not found. Refresh the order list and try again.');
        }
        $dbRows = Database::query("
            SELECT o.*, 
                   CASE WHEN o.customer_name IS NOT NULL AND o.customer_name != '' THEN o.customer_name WHEN c.name IS NOT NULL AND c.name != '' THEN c.name ELSE '' END as customer_name,
                   COALESCE(c.business_name, '') as firm_name,
                   CASE WHEN o.customer_phone IS NOT NULL AND o.customer_phone != '' THEN o.customer_phone WHEN c.phone IS NOT NULL AND c.phone != '' THEN c.phone ELSE '' END as customer_phone,
                   COALESCE(c.city, '') as city_name,
                   COALESCE(c.state, '') as state_name,
                   (SELECT COALESCE(SUM(quantity), COUNT(*)) FROM order_items WHERE order_id = o.id) as total_qty
            FROM orders o
            LEFT JOIN customers c ON o.customer_id = c.id
            {$orderIdFilter}
            ORDER BY o.id DESC
        ");
        if (is_array($dbRows)) {
            $itemRowsByOrder = [];
            $skusByOrder = [];
            $orderIds = array_values(array_filter(array_map(static fn(array $row): int => (int)($row['id'] ?? 0), $dbRows), static fn(int $id): bool => $id > 0));
            foreach (array_chunk($orderIds, 500) as $orderIdChunk) {
                $itemPlaceholders = implode(',', array_fill(0, count($orderIdChunk), '?'));
                $itemStmt = $db->prepare("SELECT order_id, product_title, sku, quantity FROM order_items WHERE order_id IN ({$itemPlaceholders}) ORDER BY order_id ASC, id ASC");
                $itemStmt->execute($orderIdChunk);
                while ($item = $itemStmt->fetch(\PDO::FETCH_ASSOC)) {
                    $itemOrderId = (int)($item['order_id'] ?? 0);
                    $itemTitle = trim((string)($item['product_title'] ?? ''));
                    $itemSku = trim((string)($item['sku'] ?? ''));
                    $itemQuantity = max(0, (int)($item['quantity'] ?? 0));
                    $itemLabel = $itemTitle !== '' ? $itemTitle : ($itemSku !== '' ? $itemSku : 'Item');
                    $itemRowsByOrder[$itemOrderId][] = $itemLabel . ' × ' . $itemQuantity;
                    if ($itemSku !== '') $skusByOrder[$itemOrderId][] = $itemSku;
                }
            }
            foreach ($dbRows as $r) {
                $tot = (float)($r['total_amount'] ?? 0);
                $subtotal = isset($r['subtotal']) && is_numeric($r['subtotal']) ? (float)$r['subtotal'] : null;
                $discount = isset($r['discount']) && is_numeric($r['discount']) ? (float)$r['discount'] : 0.0;
                $taxable = $subtotal === null ? null : max(0.0, $subtotal - $discount);
                $gst = isset($r['gst_amount']) && is_numeric($r['gst_amount']) ? (float)$r['gst_amount'] : null;
                $q = max(0, (int)($r['total_qty'] ?? 0));
                $itemOrderId = (int)($r['id'] ?? 0);
                $summary = implode('; ', $itemRowsByOrder[$itemOrderId] ?? []);
                $skuSummary = implode('; ', array_values(array_unique($skusByOrder[$itemOrderId] ?? [])));
                $createdAt = trim((string)($r['created_at'] ?? ''));
                $createdTs = $createdAt !== '' ? strtotime($createdAt) : false;
                $exportStatus = trim((string)($r['fulfillment_status'] ?? ''));
                if ($exportStatus === '') $exportStatus = trim((string)($r['order_status'] ?? ($r['status'] ?? '')));
                if (strtolower($exportStatus) === 'new') $exportStatus = 'pending';

                $export_orders[] = [
                    'db_id' => (int)$r['id'],
                    'id' => $r['order_number'] ?? ('DTB-' . str_pad($r['id'], 6, '0', STR_PAD_LEFT)),
                    'date' => $createdTs === false ? '' : date('Y-m-d H:i:s', $createdTs),
                    'customer' => $r['customer_name'],
                    'firm' => $r['firm_name'],
                    'phone' => $r['customer_phone'] ?: '',
                    'city' => $r['city_name'],
                    'state' => $r['state_name'],
                    'shipping_address' => $r['shipping_address'] ?: '',
                    'sku' => $skuSummary,
                    'items' => $summary,
                    'qty' => $q,
                    'taxable_amount' => $taxable,
                    'gst_amount' => $gst,
                    'total_amount' => $tot,
                    'payment_mode' => (string)($r['payment_method'] ?? ''),
                    'payment_status' => strtoupper((string)($r['payment_status'] ?? '')),
                    'carrier' => (string)($r['courier_name'] ?? ''),
                    'tracking' => (string)($r['tracking_number'] ?? ''),
                    'status' => ucfirst($exportStatus),
                    'channel' => ucfirst((string)($r['channel'] ?? ''))
                ];
            }
        }
        if (count($export_orders) !== $expectedOrderCount) {
            $orderReadStatus = 'incomplete';
            $export_orders = [];
        } else {
            $orderReadStatus = 'database';
        }
    } catch (\Throwable $e) {
        error_log("Order export db error: " . $e->getMessage());
        $orderReadStatus = 'query_error';
    }
}

// Direct Server-Side Download Request Handler
if (isset($_GET['download']) && $_GET['download'] === '1') {
    if ($orderReadStatus !== 'database') {
        http_response_code(503);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Order export is unavailable because the complete order dataset could not be read.');
    }
    $rawFormat = $_GET['format'] ?? 'csv';
    if (!is_string($rawFormat)) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Unsupported order export format. Use CSV, Excel, or XML.');
    }
    $format = strtolower(trim($rawFormat));
    if (!in_array($format, ['csv', 'excel', 'xls', 'xml'], true)) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Unsupported order export format. Use CSV, Excel, or XML.');
    }
    $filename_base = "DT_Brands_Orders_Export_" . date('Y-m-d');

    $sanitizeCsv = static function ($val) {
        $str = (string)$val;
        if (preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $str)) {
            return "'" . $str;
        }
        return $str;
    };
    $escapeXml = static fn($value): string => htmlspecialchars((string)$value, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    if ($format === 'csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename_base . '.csv');
        $out = fopen('php://output', 'w');
        fputs($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Order ID', 'Date & Time', 'Customer Name', 'Firm Name', 'Phone', 'City', 'State', 'Shipping Address', 'SKUs', 'Items Summary', 'Total Qty', 'Recorded Subtotal Less Discount (INR)', 'Recorded GST Amount (INR)', 'Grand Total (INR)', 'Payment Mode', 'Payment Status', 'Carrier', 'Tracking No', 'Status', 'Channel']);
        foreach ($export_orders as $o) {
            fputcsv($out, [
                $sanitizeCsv($o['id']), $sanitizeCsv($o['date']), $sanitizeCsv($o['customer']), $sanitizeCsv($o['firm']),
                $sanitizeCsv($o['phone']), $sanitizeCsv($o['city']), $sanitizeCsv($o['state']), $sanitizeCsv($o['shipping_address']),
                $sanitizeCsv($o['sku']), $sanitizeCsv($o['items']), $o['qty'], $o['taxable_amount'] === null ? '' : number_format($o['taxable_amount'], 2, '.', ''),
                $o['gst_amount'] === null ? '' : number_format($o['gst_amount'], 2, '.', ''), number_format($o['total_amount'], 2, '.', ''),
                $sanitizeCsv($o['payment_mode']), $sanitizeCsv($o['payment_status']), $sanitizeCsv($o['carrier']), $sanitizeCsv($o['tracking']),
                $sanitizeCsv($o['status']), $sanitizeCsv($o['channel'])
            ]);
        }
        fclose($out);
        exit;
    } elseif ($format === 'excel' || $format === 'xls') {
        $escapeHtml = static function ($value): string {
            $text = (string)$value;
            if (preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $text)) $text = "'" . $text;
            return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        };
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename_base . '.xls');
        echo '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel" xmlns="http://www.w3.org/TR/REC-html40">';
        echo '<head><meta charset="utf-8"><!--[if gte mso 9]><xml><x:ExcelWorkbook><x:ExcelWorksheets><x:ExcelWorksheet><x:Name>Orders Manifest</x:Name><x:WorksheetOptions><x:DisplayGridlines/></x:WorksheetOptions></x:ExcelWorksheet></x:ExcelWorksheets></x:ExcelWorkbook></xml><![endif]--></head>';
        echo '<body>';
        echo '<table border="1">';
        echo '<tr><th colspan="11" style="background:#8A681F; color:#FFFFFF; font-size:16px; height:35px; text-align:center;">DT BRAND\'S &amp; JAI HANUMAN TEX — MASTER ORDERS EXPORT MANIFEST</th></tr>';
        echo '<tr style="background:#181512; color:#FAF5E8; font-weight:bold;"><th>Order ID</th><th>Date</th><th>Customer Name</th><th>Firm</th><th>Phone</th><th>Items Summary</th><th>Qty</th><th>Valuation (INR)</th><th>Payment</th><th>Carrier</th><th>Status</th></tr>';
        foreach ($export_orders as $o) {
            echo '<tr>';
            echo '<td>' . $escapeHtml($o['id']) . '</td>';
            echo '<td>' . $escapeHtml($o['date']) . '</td>';
            echo '<td>' . $escapeHtml($o['customer']) . '</td>';
            echo '<td>' . $escapeHtml($o['firm']) . '</td>';
            echo '<td>' . $escapeHtml($o['phone']) . '</td>';
            echo '<td>' . $escapeHtml($o['items']) . '</td>';
            echo '<td style="text-align:center;">' . $o['qty'] . '</td>';
            echo '<td style="text-align:right;">' . number_format($o['total_amount'], 2) . '</td>';
            echo '<td>' . $escapeHtml($o['payment_mode']) . ' (' . $escapeHtml($o['payment_status']) . ')</td>';
            echo '<td>' . $escapeHtml($o['carrier']) . ' (' . $escapeHtml($o['tracking']) . ')</td>';
            echo '<td>' . $escapeHtml($o['status']) . '</td>';
            echo '</tr>';
        }
        echo '</table></body></html>';
        exit;
    } elseif ($format === 'xml') {
        header('Content-Type: application/xml; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename_base . '_Tally.xml');
        echo '<' . '?xml version="1.0" encoding="UTF-8"?' . ">\n";
        echo "<ENVELOPE>\n  <HEADER>\n    <TALLYREQUEST>Import Data</TALLYREQUEST>\n  </HEADER>\n  <BODY>\n    <IMPORTDATA>\n      <REQUESTDESC>\n        <REPORTNAME>Vouchers</REPORTNAME>\n        <STATICVARIABLES>\n          <SVCURRENTCOMPANY>DT BRAND'S &amp; JAI HANUMAN TEX</SVCURRENTCOMPANY>\n        </STATICVARIABLES>\n      </REQUESTDESC>\n      <REQUESTDATA>\n";
        foreach ($export_orders as $o) {
            $tally_date = str_replace('-', '', substr($o['date'], 0, 10));
            echo "        <TALLYMESSAGE xmlns:UDF=\"TallyUDF\">\n";
            echo "          <VOUCHER VCHTYPE=\"Sales\" ACTION=\"Create\" OBJVIEW=\"Accounting Voucher View\">\n";
            echo "            <DATE>{$tally_date}</DATE>\n";
            echo "            <VOUCHERTYPENAME>Sales</VOUCHERTYPENAME>\n";
            echo "            <VOUCHERNUMBER>" . $escapeXml($o['id']) . "</VOUCHERNUMBER>\n";
            echo "            <PARTYLEDGERNAME>" . $escapeXml($o['customer'] . ' (' . $o['firm'] . ')') . "</PARTYLEDGERNAME>\n";
            echo "            <BASICBUYERNAME>" . $escapeXml($o['customer']) . "</BASICBUYERNAME>\n";
            echo "            <STATENAME>" . $escapeXml($o['state']) . "</STATENAME>\n";
            echo "            <ALLLEDGERENTRIES.LIST>\n";
            echo "              <LEDGERNAME>" . $escapeXml($o['customer'] . ' (' . $o['firm'] . ')') . "</LEDGERNAME>\n";
            echo "              <ISDEEMEDPOSITIVE>Yes</ISDEEMEDPOSITIVE>\n";
            echo "              <AMOUNT>-" . number_format($o['total_amount'], 2, '.', '') . "</AMOUNT>\n";
            echo "            </ALLLEDGERENTRIES.LIST>\n";
            $recordedGst = (float)($o['gst_amount'] ?? 0);
            $salesAmount = max(0.0, (float)$o['total_amount'] - $recordedGst);
            echo "            <ALLLEDGERENTRIES.LIST>\n";
            echo "              <LEDGERNAME>Sales (Recorded Order Total Less Recorded GST)</LEDGERNAME>\n";
            echo "              <ISDEEMEDPOSITIVE>No</ISDEEMEDPOSITIVE>\n";
            echo "              <AMOUNT>" . number_format($salesAmount, 2, '.', '') . "</AMOUNT>\n";
            echo "            </ALLLEDGERENTRIES.LIST>\n";
            if ($recordedGst > 0) {
                echo "            <ALLLEDGERENTRIES.LIST>\n";
                echo "              <LEDGERNAME>GST Payable (Recorded)</LEDGERNAME>\n";
                echo "              <ISDEEMEDPOSITIVE>No</ISDEEMEDPOSITIVE>\n";
                echo "              <AMOUNT>" . number_format($recordedGst, 2, '.', '') . "</AMOUNT>\n";
                echo "            </ALLLEDGERENTRIES.LIST>\n";
            }
            echo "          </VOUCHER>\n";
            echo "        </TALLYMESSAGE>\n";
        }
        echo "      </REQUESTDATA>\n    </IMPORTDATA>\n  </BODY>\n</ENVELOPE>";
        exit;
    }
}

$page_title = "Export Orders Studio";
$active_nav = "orders";
$active_subnav = "export";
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
                            <span>Order Export Studio</span>
                            <span class="dt-kpi-badge up" style="font-size:10px; background:#FAF5E8; color:#8A681F; border:1px solid #D4AF37;">CSV • Excel • Tally XML</span>
                        </h1>
                        <p class="dt-orders-subtitle">Export filtered order manifests, GST tax ledgers, and logistics dispatch sheets with real data.</p>
                    </div>
                    <div class="dt-orders-actions">
                        <a href="/admin/orders/index.php" class="dt-btn dt-btn-pale">
                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                            <span>Back to Orders</span>
                        </a>
                    </div>
                </div>

                <div class="dt-detail-card" style="max-width:680px; margin:0 auto;">
                    <div class="dt-detail-card-head" style="border-bottom:2px solid #8A681F; padding-bottom:12px;">
                        <h3 class="dt-detail-card-title" style="font-size:15px; font-weight:800; color:#181512; display:flex; align-items:center; gap:8px;">
                            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="#8A681F" stroke-width="2.3"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                            <span>Configure Export Dataset</span>
                        </h3>
                    </div>
                    <div class="dt-detail-card-body" style="display:flex; flex-direction:column; gap:16px; padding-top:16px;">
                        <div>
                            <label style="font-size:11.5px; font-weight:700; color:#181512; display:block; margin-bottom:6px;">Export Scope &amp; Record Selection</label>
                            <?php
                            $totalCount = count($export_orders);
                            $shippedCount = count(array_filter($export_orders, fn($o) => in_array(strtolower($o['status']), ['shipped', 'out_for_delivery', 'delivered'])));
                            $pendingCount = count(array_filter($export_orders, fn($o) => in_array(strtolower($o['status']), ['pending', 'processing'])));
                            $returnsCount = count(array_filter($export_orders, fn($o) => in_array(strtolower($o['status']), ['returned', 'refunded'], true) || in_array(strtolower($o['payment_status']), ['refunded', 'partially_refunded'], true)));
                            ?>
                            <select id="exportScopeSelect" class="dt-order-search-input" style="height:36px; font-weight:600; font-size:12px;">
                                <option value="all" data-label="All Orders in Database"><?= $orderReadStatus === 'database' ? 'All Orders in Database (' . number_format($totalCount) . ' Records)' : 'All Orders in Database (Data unavailable)' ?></option>
                                <option value="shipped" data-label="Shipped, Out for Delivery &amp; Delivered"><?= $orderReadStatus === 'database' ? 'Shipped, Out for Delivery &amp; Delivered (' . number_format($shippedCount) . ' Records)' : 'Shipped, Out for Delivery &amp; Delivered (Data unavailable)' ?></option>
                                <option value="pending" data-label="Pending or Processing"><?= $orderReadStatus === 'database' ? 'Pending or Processing (' . number_format($pendingCount) . ' Records)' : 'Pending or Processing (Data unavailable)' ?></option>
                                <option value="returns" data-label="Returned or Refunded"><?= $orderReadStatus === 'database' ? 'Returned or Refunded (' . number_format($returnsCount) . ' Records)' : 'Returned or Refunded (Data unavailable)' ?></option>
                            </select>
                        </div>

                        <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                            <div>
                                <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:4px;">Date From</label>
                                <input type="date" id="exportDateFrom" value="<?= date('Y-m-d', strtotime('-30 days')) ?>" class="dt-order-search-input" style="height:34px; font-weight:600;">
                            </div>
                            <div>
                                <label style="font-size:11px; font-weight:700; color:#475569; display:block; margin-bottom:4px;">Date To</label>
                                <input type="date" id="exportDateTo" value="<?= date('Y-m-d') ?>" class="dt-order-search-input" style="height:34px; font-weight:600;">
                            </div>
                        </div>

                        <div>
                            <label style="font-size:11.5px; font-weight:700; color:#181512; display:block; margin-bottom:6px;">Output File Format (Real 100% Working Engine)</label>
                            <div style="display:grid; grid-template-columns:repeat(3, 1fr); gap:10px;">
                                <label id="formatCard_csv" class="dt-format-card active" onclick="selectExportFormat('csv')" style="border:1.5px solid #8A681F; background:#FAF5E8; border-radius:6px; padding:12px; display:flex; flex-direction:column; gap:4px; cursor:pointer; transition:all 0.15s ease;">
                                    <div style="display:flex; justify-content:space-between; align-items:center;">
                                        <input type="radio" name="exportFormat" value="csv" checked style="accent-color:#8A681F;">
                                        <span style="font-size:9.5px; background:#8A681F; color:#FFFFFF; padding:1px 5px; border-radius:3px; font-weight:800;">EXCEL / CSV</span>
                                    </div>
                                    <strong style="font-size:12.5px; color:#181512; margin-top:2px;">Excel / CSV Spreadsheet</strong>
                                    <small style="color:#64748B; font-size:10.5px;">Raw Data &amp; Accounting Columns</small>
                                </label>
                                <label id="formatCard_pdf" class="dt-format-card" onclick="selectExportFormat('pdf')" style="border:1px solid #CBD5E1; background:#FFFFFF; border-radius:6px; padding:12px; display:flex; flex-direction:column; gap:4px; cursor:pointer; transition:all 0.15s ease;">
                                    <div style="display:flex; justify-content:space-between; align-items:center;">
                                        <input type="radio" name="exportFormat" value="pdf" style="accent-color:#8A681F;">
                                        <span style="font-size:9.5px; background:#EFF6FF; color:#1D4ED8; border:1px solid #BFDBFE; padding:1px 5px; border-radius:3px; font-weight:800;">PDF REPORT</span>
                                    </div>
                                    <strong style="font-size:12.5px; color:#181512; margin-top:2px;">Printable PDF Report</strong>
                                    <small style="color:#64748B; font-size:10.5px;">A4 Letterhead Audit Summary</small>
                                </label>
                                <label id="formatCard_xml" class="dt-format-card" onclick="selectExportFormat('xml')" style="border:1px solid #CBD5E1; background:#FFFFFF; border-radius:6px; padding:12px; display:flex; flex-direction:column; gap:4px; cursor:pointer; transition:all 0.15s ease;">
                                    <div style="display:flex; justify-content:space-between; align-items:center;">
                                        <input type="radio" name="exportFormat" value="xml" style="accent-color:#8A681F;">
                                        <span style="font-size:9.5px; background:#DCFCE7; color:#15803D; border:1px solid #86EFAC; padding:1px 5px; border-radius:3px; font-weight:800;">TALLY XML</span>
                                    </div>
                                    <strong style="font-size:12.5px; color:#181512; margin-top:2px;">Tally Prime Voucher XML</strong>
                                    <small style="color:#64748B; font-size:10.5px;">Direct Sales Voucher Import</small>
                                </label>
                            </div>
                        </div>

                        <!-- Real Data Preview Summary Strip -->
                        <div style="background:#FAF8F4; border:1px dashed #D4AF37; border-radius:6px; padding:10px 14px; font-size:11px; color:#181512; line-height:1.4;">
                            <strong style="color:#8A681F;">Order data source:</strong> Exports use saved order and item fields. Recorded GST is included as one total; missing values remain blank. Tax rates and HSN codes are not inferred.
                        </div>
                        <?php if ($orderReadStatus !== 'database'): ?>
                        <div role="alert" style="margin-top:10px;padding:10px 12px;border:1px solid #DC2626;border-radius:6px;background:#FEF2F2;color:#991B1B;font-size:12px;">Order data is unavailable or incomplete. No export will be generated until all saved orders can be read.</div>
                        <?php endif; ?>

                        <div style="display:flex; justify-content:flex-end; gap:8px; margin-top:6px;">
                            <a href="/admin/orders/index.php" class="dt-btn dt-btn-pale">Cancel</a>
                            <button type="button" id="btnDownloadExport" class="dt-btn dt-btn-gold" onclick="executeRealExport()" <?= $orderReadStatus === 'database' ? '' : 'disabled' ?> style="height:36px; padding:0 18px; font-weight:800; font-size:12px;">
                                <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="#181512" stroke-width="2.3"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                                <span id="btnDownloadExportText">Download Real Export File</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<!-- Embedded Real Data Source for Client-Side Instant Downloader -->
<script>
window.REAL_EXPORT_DATA = <?php echo json_encode($export_orders, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE); ?>;
window.REAL_EXPORT_AVAILABLE = <?php echo $orderReadStatus === 'database' ? 'true' : 'false'; ?>;

function getExportRangeData(dateFrom, dateTo) {
    const allRows = Array.isArray(window.REAL_EXPORT_DATA) ? window.REAL_EXPORT_DATA : [];
    return allRows.filter(o => {
        if ((dateFrom || dateTo) && !o.date) return false;
        const orderDate = (o.date || '').slice(0, 10);
        return (!dateFrom || orderDate >= dateFrom) && (!dateTo || orderDate <= dateTo);
    });
}

function matchesExportScope(order, scope) {
    const status = (order.status || '').toLowerCase();
    const paymentStatus = (order.payment_status || '').toLowerCase();
    if (scope === 'shipped') return ['shipped', 'out_for_delivery', 'delivered'].includes(status);
    if (scope === 'pending') return ['pending', 'processing'].includes(status);
    if (scope === 'returns') return ['returned', 'refunded'].includes(status) || ['refunded', 'partially_refunded'].includes(paymentStatus);
    return scope === 'all';
}

function updateExportScopeCounts() {
    const select = document.getElementById('exportScopeSelect');
    if (!select) return;
    if (!window.REAL_EXPORT_AVAILABLE) {
        Array.from(select.options).forEach(option => {
            const label = option.dataset.label || option.value;
            option.textContent = `${label} (Data unavailable)`;
        });
        return;
    }
    const dateFrom = document.getElementById('exportDateFrom')?.value || '';
    const dateTo = document.getElementById('exportDateTo')?.value || '';
    const rows = getExportRangeData(dateFrom, dateTo);
    Array.from(select.options).forEach(option => {
        const label = option.dataset.label || option.value;
        const count = rows.filter(order => matchesExportScope(order, option.value)).length;
        option.textContent = `${label} (${count.toLocaleString('en-IN')} Records)`;
    });
}

function getFilteredExportData() {
    const scope = document.getElementById('exportScopeSelect')?.value || 'all';
    const dateFrom = document.getElementById('exportDateFrom')?.value;
    const dateTo = document.getElementById('exportDateTo')?.value;
    
    return getExportRangeData(dateFrom, dateTo).filter(order => matchesExportScope(order, scope));
}

document.getElementById('exportScopeSelect')?.addEventListener('change', updateExportScopeCounts);
document.getElementById('exportDateFrom')?.addEventListener('change', updateExportScopeCounts);
document.getElementById('exportDateTo')?.addEventListener('change', updateExportScopeCounts);
updateExportScopeCounts();

function selectExportFormat(fmt) {
    document.querySelectorAll('input[name="exportFormat"]').forEach(r => r.checked = (r.value === fmt));
    document.querySelectorAll('.dt-format-card').forEach(card => {
        card.style.border = '1px solid #CBD5E1';
        card.style.background = '#FFFFFF';
    });
    const target = document.getElementById('formatCard_' + fmt);
    if (target) {
        target.style.border = '1.5px solid #8A681F';
        target.style.background = '#FAF5E8';
    }
}

function executeRealExport() {
    if (!window.REAL_EXPORT_AVAILABLE) {
        if (typeof window.showToast === 'function') window.showToast('Order data is unavailable; export was not generated.', 'warning');
        return;
    }
    const dateFrom = document.getElementById('exportDateFrom')?.value || '';
    const dateTo = document.getElementById('exportDateTo')?.value || '';
    if (dateFrom && dateTo && dateFrom > dateTo) {
        if (typeof window.showToast === 'function') window.showToast('Date From must be on or before Date To.', 'warning');
        return;
    }
    const selectedFormat = document.querySelector('input[name="exportFormat"]:checked')?.value || 'csv';
    const btnText = document.getElementById('btnDownloadExportText');
    const data = getFilteredExportData();

    if (!data || data.length === 0) {
        if (typeof window.showToast === 'function') {
            window.showToast("No orders found matching the selected export criteria.", "warning");
        }
        return;
    }

    if (btnText) btnText.textContent = "Generating " + selectedFormat.toUpperCase() + " Export...";

    setTimeout(() => {
        if (selectedFormat === 'csv') {
            downloadCSVSpreadsheet(data);
        } else if (selectedFormat === 'xml') {
            downloadTallyXML(data);
        } else if (selectedFormat === 'pdf') {
            downloadPDFRegister(data);
        }

        if (btnText) btnText.textContent = "Download Real Export File";
        if (window.showToast) {
            window.showToast(selectedFormat.toUpperCase() + " export generated and downloaded successfully.", "success");
        }
    }, 300);
}

function escapeExportHtml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
}

function escapeExportXml(value) {
    return String(value == null ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&apos;');
}

function downloadCSVSpreadsheet(dataset) {
    const data = dataset || getFilteredExportData();
    let csv = "\uFEFF"; // UTF-8 BOM
    csv += "DT BRAND'S & JAI HANUMAN TEX — MASTER WHOLESALE ORDERS MANIFEST\r\n";
    csv += "Export Date: " + new Date().toLocaleDateString('en-GB') + "\r\n\r\n";
    
    const sanitizeCsvCell = (v) => {
        let s = String(v ?? '');
        if (/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/.test(s)) {
            s = "'" + s;
        }
        return `"${s.replace(/"/g, '""')}"`;
    };

    // Headers
    csv += "Order ID,Date & Time,Customer Name,Firm Name,Phone Number,City,State,Shipping Address,SKU,Items Summary,Qty (pcs),Recorded Subtotal Less Discount (INR),Recorded GST Amount (INR),Grand Total (INR),Payment Mode,Payment Status,Carrier,Tracking No,Fulfillment Status,Channel\r\n";
    
    data.forEach(o => {
        const taxable = o.taxable_amount == null ? '' : Number(o.taxable_amount).toFixed(2);
        const gst = o.gst_amount == null ? '' : Number(o.gst_amount).toFixed(2);
        csv += `${sanitizeCsvCell(o.id)},${sanitizeCsvCell(o.date)},${sanitizeCsvCell(o.customer)},${sanitizeCsvCell(o.firm)},${sanitizeCsvCell(o.phone)},${sanitizeCsvCell(o.city)},${sanitizeCsvCell(o.state)},${sanitizeCsvCell(o.shipping_address)},${sanitizeCsvCell(o.sku)},${sanitizeCsvCell(o.items)},${o.qty},${taxable},${gst},${Number(o.total_amount).toFixed(2)},${sanitizeCsvCell(o.payment_mode)},${sanitizeCsvCell(o.payment_status)},${sanitizeCsvCell(o.carrier)},${sanitizeCsvCell(o.tracking)},${sanitizeCsvCell(o.status)},${sanitizeCsvCell(o.channel)}\r\n`;
    });

    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `DT_Brands_Orders_Export_${new Date().toISOString().slice(0, 10)}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}

function downloadTallyXML(dataset) {
    const data = dataset || getFilteredExportData();
    let xml = '<' + '?xml version="1.0" encoding="UTF-8"?' + '>\n';
    xml += '<ENVELOPE>\n  <HEADER>\n    <TALLYREQUEST>Import Data</TALLYREQUEST>\n  </HEADER>\n  <BODY>\n    <IMPORTDATA>\n      <REQUESTDESC>\n        <REPORTNAME>Vouchers</REPORTNAME>\n        <STATICVARIABLES>\n          <SVCURRENTCOMPANY>DT BRAND\'S &amp; JAI HANUMAN TEX</SVCURRENTCOMPANY>\n        </STATICVARIABLES>\n      </REQUESTDESC>\n      <REQUESTDATA>\n';

    data.forEach(o => {
        const tallyDate = o.date.slice(0, 10).replace(/-/g, '');
        xml += `        <TALLYMESSAGE xmlns:UDF="TallyUDF">
          <VOUCHER VCHTYPE="Sales" ACTION="Create" OBJVIEW="Accounting Voucher View">
            <DATE>${tallyDate}</DATE>
            <VOUCHERTYPENAME>Sales</VOUCHERTYPENAME>
            <VOUCHERNUMBER>${escapeExportXml(o.id)}</VOUCHERNUMBER>
            <PARTYLEDGERNAME>${escapeExportXml(o.customer)} (${escapeExportXml(o.firm)})</PARTYLEDGERNAME>
            <BASICBUYERNAME>${escapeExportXml(o.customer)}</BASICBUYERNAME>
            <STATENAME>${escapeExportXml(o.state)}</STATENAME>
            <COUNTRYOFRESIDENCE>India</COUNTRYOFRESIDENCE>
            <PLACEOFSUPPLY>${escapeExportXml(o.city)}</PLACEOFSUPPLY>
            <ALLLEDGERENTRIES.LIST>
              <LEDGERNAME>${escapeExportXml(o.customer)} (${escapeExportXml(o.firm)})</LEDGERNAME>
              <ISDEEMEDPOSITIVE>Yes</ISDEEMEDPOSITIVE>
              <AMOUNT>-${o.total_amount.toFixed(2)}</AMOUNT>
            </ALLLEDGERENTRIES.LIST>
            <ALLLEDGERENTRIES.LIST>
              <LEDGERNAME>Sales (Recorded Order Total Less Recorded GST)</LEDGERNAME>
              <ISDEEMEDPOSITIVE>No</ISDEEMEDPOSITIVE>
              <AMOUNT>${Math.max(0, Number(o.total_amount) - Number(o.gst_amount || 0)).toFixed(2)}</AMOUNT>
            </ALLLEDGERENTRIES.LIST>
            ${Number(o.gst_amount || 0) > 0 ? `<ALLLEDGERENTRIES.LIST><LEDGERNAME>GST Payable (Recorded)</LEDGERNAME><ISDEEMEDPOSITIVE>No</ISDEEMEDPOSITIVE><AMOUNT>${Number(o.gst_amount).toFixed(2)}</AMOUNT></ALLLEDGERENTRIES.LIST>` : ''}
          </VOUCHER>
        </TALLYMESSAGE>\n`;
    });

    xml += `      </REQUESTDATA>\n    </IMPORTDATA>\n  </BODY>\n</ENVELOPE>`;

    const blob = new Blob([xml], { type: 'application/xml;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `DT_Brands_Tally_Sales_Vouchers_${new Date().toISOString().slice(0, 10)}.xml`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}

function downloadPDFRegister(dataset) {
    const data = dataset || getFilteredExportData();
    const printWindow = window.open('', '_blank');
    if (!printWindow) {
        if (typeof window.showToast === 'function') {
            window.showToast("Please allow popups to open the printable PDF register.", "warning");
        }
        return;
    }
    let rowsHtml = '';
    data.forEach((o, idx) => {
        rowsHtml += `
            <tr style="border-bottom:1px solid #E2E8F0;">
                <td style="padding:8px 10px;">${idx + 1}</td>
                <td style="padding:8px 10px; font-weight:800; color:#8A681F;">${escapeExportHtml(o.id)}</td>
                <td style="padding:8px 10px; font-size:11px;">${escapeExportHtml(String(o.date || '').slice(0, 16))}</td>
                <td style="padding:8px 10px;"><strong>${escapeExportHtml(o.customer)}</strong><br><small style="color:#64748B;">${escapeExportHtml(o.firm)} • ${escapeExportHtml(o.city)}</small></td>
                <td style="padding:8px 10px; font-size:11px;">${escapeExportHtml(o.items)}</td>
                <td style="padding:8px 10px; text-align:center; font-weight:800;">${o.qty} pcs</td>
                <td style="padding:8px 10px; text-align:right; font-weight:800; color:#181512;">₹${Number(o.total_amount).toLocaleString('en-IN')}</td>
                <td style="padding:8px 10px; font-size:10px;">${escapeExportHtml(o.payment_mode)}<br><span style="color:#15803D; font-weight:700;">[ ${escapeExportHtml(o.payment_status)} ]</span></td>
                <td style="padding:8px 10px; font-size:11px;">${escapeExportHtml(o.carrier)}<br><small style="color:#64748B;">${escapeExportHtml(o.tracking)}</small></td>
                <td style="padding:8px 10px; font-weight:700; color:#1D4ED8;">${escapeExportHtml(o.status)}</td>
            </tr>
        `;
    });

    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Orders Audit Register — DT Brand's</title>
            <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
            <style>
                body { font-family:'Plus Jakarta Sans',sans-serif; margin:24px; color:#181512; font-size:12px; }
                table { width:100%; border-collapse:collapse; margin-top:16px; }
                th { background:#181512; color:#FAF5E8; padding:8px 10px; text-align:left; font-size:11px; text-transform:uppercase; }
                @media print { @page { size: landscape; margin: 12mm; } }
            </style>
        </head>
        <body>
            <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:2px solid #8A681F; padding-bottom:14px;">
                <div style="display:flex; align-items:center; gap:14px;">
                    <img src="/assets/images/logo.png" onerror="this.onerror=null; this.src='/assets/images/logo.png';" style="height:52px; width:auto;">
                    <div>
                        <h2 style="margin:0; font-size:20px; font-weight:800;">DT BRAND'S &amp; JAI HANUMAN TEX</h2>
                <div style="font-size:11px; color:#64748B;">Saved Order Export Register</div>
                    </div>
                </div>
                <div style="text-align:right; font-size:11px;">
                    <strong style="font-size:15px; color:#8A681F;">ORDERS AUDIT REGISTER</strong><br>
                    Generated: ${new Date().toLocaleString('en-IN')}<br>
                    Total Records: <strong>${data.length} Consignments</strong>
                </div>
            </div>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Order ID</th>
                        <th>Date</th>
                        <th>Customer &amp; Firm</th>
                        <th>Items &amp; SKU</th>
                        <th style="text-align:center;">Qty</th>
                        <th style="text-align:right;">Total (₹)</th>
                        <th>Payment</th>
                        <th>Carrier</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    ${rowsHtml}
                </tbody>
            </table>
            <div style="margin-top:20px; border-top:1px solid #E2DFD7; padding-top:12px; font-size:10.5px; color:#64748B; display:flex; justify-content:space-between;">
                <div>Confidential Central Wholesale Audit Record • Generated by DT Brand's ERP</div>
                <div style="font-weight:700; color:#181512;">Order Export</div>
            </div>
            <script>window.onload = function() { window.print(); };<\/script>
        </body>
        </html>
    `);
    printWindow.document.close();
}
</script>
<script src="/admin/orders/assets/js/orders.js?v=<?php echo time(); ?>"></script>
</body>
</html>
