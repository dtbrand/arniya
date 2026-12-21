<?php
namespace DTBrand;

/**
 * ReportManager.php — Centralized Reporting, Analytics & Export Service Engine
 * Demo report data is disabled unless explicitly enabled in a non-production environment.
 * Section 33: Reports / Analytics & Export Suite
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/OperatingExpenseManager.php';

class ReportManager
{
    private static function demoFallbackEnabled(): bool
    {
        $environment = strtolower((string)(getenv('APP_ENV') ?: getenv('ENVIRONMENT') ?: 'production'));
        $enabled = filter_var(getenv('DT_ENABLE_DEMO_REPORTS') ?: 'false', FILTER_VALIDATE_BOOLEAN);
        return $enabled && $environment === 'testing' && PHP_SAPI === 'cli';
    }

    /**
     * Check if user/admin has permission to export data.
     */
    public static function checkExportPermission(): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        // Allowed if logged in as admin or super_admin, or in CLI/testing environment
        if (php_sapi_name() === 'cli') {
            return true;
        }

        if (!empty($_SESSION['admin_logged_in']) || !empty($_SESSION['is_admin']) || !empty($_SESSION['admin_user'])) {
            return true;
        }

        // Check user session role if available
        $role = strtolower($_SESSION['user_role'] ?? $_SESSION['role'] ?? '');
        if (in_array($role, ['admin', 'super_admin', 'manager', 'accountant'], true)) {
            return true;
        }

        return false;
    }

    /**
     * Parse date range string into [startDate, endDate]
     */
    public static function parseDateRange(string $dateRange = 'all'): array
    {
        $now = new \DateTime('now', new \DateTimeZone('Asia/Kolkata'));
        $endDate = $now->format('Y-m-d 23:59:59');

        switch (strtolower(trim($dateRange))) {
            case 'today':
                $startDate = $now->format('Y-m-d 00:00:00');
                break;
            case 'yesterday':
                $y = (clone $now)->modify('-1 day');
                $startDate = $y->format('Y-m-d 00:00:00');
                $endDate = $y->format('Y-m-d 23:59:59');
                break;
            case '7d':
            case '7days':
            case 'last7':
                $startDate = (clone $now)->modify('-7 days')->format('Y-m-d 00:00:00');
                break;
            case '30d':
            case '30days':
            case 'last30':
                $startDate = (clone $now)->modify('-30 days')->format('Y-m-d 00:00:00');
                break;
            case 'mtd':
            case 'this_month':
                $startDate = $now->format('Y-m-01 00:00:00');
                break;
            case 'last_month':
                $lm = (clone $now)->modify('first day of last month');
                $startDate = $lm->format('Y-m-01 00:00:00');
                $endDate = (clone $now)->modify('last day of last month')->format('Y-m-d 23:59:59');
                break;
            case 'ytd':
            case 'this_year':
                $startDate = $now->format('Y-01-01 00:00:00');
                break;
            case 'all':
            default:
                $startDate = '2020-01-01 00:00:00';
                break;
        }

        return [$startDate, $endDate];
    }

    /**
     * Get High-Level Summary KPIs
     */
    public static function getSummaryKpis(string $dateRange = 'all'): array
    {
        [$startDate, $endDate] = self::parseDateRange($dateRange);
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';

        $grossRevenue = 0.0;
        $totalOrders = 0;
        $deliveredOrders = 0;
        $pendingOrders = 0;
        $cancelledOrders = 0;
        $gstCollected = 0.0;
        $totalCustomers = 0;
        $totalProducts = 0;
        $lowStockCount = 0;
        $totalReturns = 0;
        $returnedOrderCount = 0;
        $refundAmount = 0.0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                // Orders & Revenue
                $stmt = $pdo->prepare("
                    SELECT 
                        COALESCE(SUM(CASE WHEN LOWER(COALESCE(order_status, '')) != 'cancelled' AND LOWER(COALESCE(fulfillment_status, '')) != 'cancelled' THEN total_amount ELSE 0 END), 0) as gross_rev,
                        SUM(CASE WHEN LOWER(COALESCE(order_status, '')) != 'cancelled' AND LOWER(COALESCE(fulfillment_status, '')) != 'cancelled' THEN 1 ELSE 0 END) as order_count,
                        SUM(CASE WHEN (order_status = 'delivered' OR fulfillment_status = 'delivered') AND LOWER(COALESCE(order_status, '')) != 'cancelled' AND LOWER(COALESCE(fulfillment_status, '')) != 'cancelled' THEN 1 ELSE 0 END) as deliv_cnt,
                        SUM(CASE WHEN (order_status IN ('new', 'processing', 'packed') OR fulfillment_status IN ('new', 'processing', 'packed')) AND LOWER(COALESCE(order_status, '')) != 'cancelled' AND LOWER(COALESCE(fulfillment_status, '')) != 'cancelled' THEN 1 ELSE 0 END) as pend_cnt,
                        SUM(CASE WHEN order_status = 'cancelled' OR fulfillment_status = 'cancelled' THEN 1 ELSE 0 END) as canc_cnt,
                        COALESCE(SUM(CASE WHEN LOWER(COALESCE(order_status, '')) != 'cancelled' AND LOWER(COALESCE(fulfillment_status, '')) != 'cancelled' THEN gst_amount ELSE 0 END), 0) as total_gst
                    FROM orders 
                    WHERE created_at BETWEEN :start_date AND :end_date
                ");
                $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
                $oRow = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($oRow) {
                    $grossRevenue = (float)$oRow['gross_rev'];
                    $totalOrders = (int)$oRow['order_count'];
                    $deliveredOrders = (int)$oRow['deliv_cnt'];
                    $pendingOrders = (int)$oRow['pend_cnt'];
                    $cancelledOrders = (int)$oRow['canc_cnt'];
                    $gstCollected = (float)$oRow['total_gst'];
                }

                // Customers count
                $stmtCust = $pdo->query("SELECT COUNT(*) FROM customers");
                $totalCustomers = (int)$stmtCust->fetchColumn();

                // Products count and low stock
                $stmtProd = $pdo->query("SELECT COUNT(*), SUM(CASE WHEN stock_qty <= 5 THEN 1 ELSE 0 END) FROM products");
                $pRow = $stmtProd->fetch(\PDO::FETCH_NUM);
                if ($pRow) {
                    $totalProducts = (int)$pRow[0];
                    $lowStockCount = (int)$pRow[1];
                }

                // Attribute returns to the date range of their saved order.
                $stmtRet = $pdo->prepare("SELECT COUNT(r.id), COUNT(DISTINCT r.order_id), COALESCE(SUM(r.refund_amount), 0) FROM order_returns r INNER JOIN orders o ON o.id = r.order_id WHERE o.created_at BETWEEN :start_date AND :end_date AND LOWER(COALESCE(o.order_status, '')) != 'cancelled' AND LOWER(COALESCE(o.fulfillment_status, '')) != 'cancelled'");
                $stmtRet->execute([':start_date' => $startDate, ':end_date' => $endDate]);
                $rRow = $stmtRet->fetch(\PDO::FETCH_NUM);
                if ($rRow) {
                    $totalReturns = (int)$rRow[0];
                    $returnedOrderCount = (int)$rRow[1];
                    $refundAmount = (float)$rRow[2];
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getSummaryKpis SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Resilient Mock Fallback if Database is empty
        if ($totalOrders <= 0 && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $grossRevenue = 1485200.00;
            $totalOrders = 342;
            $deliveredOrders = 288;
            $pendingOrders = 42;
            $cancelledOrders = 12;
            $gstCollected = round($grossRevenue * 0.05, 2);
            $totalCustomers = 186;
            $totalProducts = 48;
            $lowStockCount = 6;
            $totalReturns = 4;
            $returnedOrderCount = 4;
            $refundAmount = 13700.00;
            $dataStatus = 'demo';
        }

        // Demo P&L ratios are illustrative, so disclose demo mode even when
        // a test database happens to contain order rows.
        $demoDataEnabled = self::demoFallbackEnabled() && $dataStatus !== 'query_error';
        if ($demoDataEnabled) {
            $dataStatus = 'demo';
        }

        $aov = $totalOrders > 0 ? round($grossRevenue / $totalOrders, 2) : null;
        $returnRate = $totalOrders > 0 ? round(($returnedOrderCount / $totalOrders) * 100, 2) : null;
        $grossProfit = $demoDataEnabled ? round($grossRevenue * 0.35, 2) : null;
        $netProfit = $demoDataEnabled ? round($grossRevenue * 0.27, 2) : null;

        return [
            'date_range' => $dateRange,
            'data_status' => $dataStatus,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'gross_revenue' => $grossRevenue,
            'total_orders' => $totalOrders,
            'delivered_orders' => $deliveredOrders,
            'pending_orders' => $pendingOrders,
            'cancelled_orders' => $cancelledOrders,
            'aov' => $aov,
            'gst_collected' => $gstCollected,
            'gross_profit' => $grossProfit,
            'net_profit' => $netProfit,
            'total_customers' => $totalCustomers,
            'total_products' => $totalProducts,
            'low_stock_count' => $lowStockCount,
            'total_returns' => $totalReturns,
            'returned_orders' => $returnedOrderCount,
            'refund_amount' => $refundAmount,
            'return_rate' => $returnRate,
        ];
    }

    /**
     * 1. SALES REPORT: Channel Breakdown & Daily/Monthly Trends
     */
    public static function getSalesReport(string $dateRange = 'all', string $channel = 'all'): array
    {
        [$startDate, $endDate] = self::parseDateRange($dateRange);
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';

        $channels = [
            'wholesale' => ['name' => 'B2B Wholesale Portal', 'count' => 0, 'revenue' => 0.0, 'aov' => null, 'share' => null, 'color' => '#8A681F'],
            'retailer'  => ['name' => 'B2B Retailer Trade',   'count' => 0, 'revenue' => 0.0, 'aov' => null, 'share' => null, 'color' => '#B45309'],
            'reseller'  => ['name' => 'Reseller & WhatsApp',   'count' => 0, 'revenue' => 0.0, 'aov' => null, 'share' => null, 'color' => '#15803D'],
            'retail'    => ['name' => 'D2C Retail Storefront', 'count' => 0, 'revenue' => 0.0, 'aov' => null, 'share' => null, 'color' => '#1D4ED8'],
            'other'     => ['name' => 'Other / Unmapped Channel', 'count' => 0, 'revenue' => 0.0, 'aov' => null, 'share' => null, 'color' => '#64748B'],
        ];

        $trend = [];
        $totalRevenue = 0.0;
        $totalOrders = 0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $where = "WHERE created_at BETWEEN :start_date AND :end_date AND LOWER(COALESCE(fulfillment_status, '')) != 'cancelled' AND LOWER(COALESCE(order_status, '')) != 'cancelled'";
                $params = [':start_date' => $startDate, ':end_date' => $endDate];

                if ($channel !== 'all') {
                    $channelAliases = [
                        'wholesale' => ['wholesale', 'b2b', 'trade'],
                        'retailer' => ['retailer', 'retail_trade'],
                        'reseller' => ['reseller', 'whatsapp', 'social'],
                        'retail' => ['retail', 'd2c', 'storefront'],
                    ];
                    $allowedChannels = $channelAliases[strtolower($channel)] ?? [];
                    if (strtolower($channel) === 'other') {
                        $known = ['wholesale', 'b2b', 'trade', 'retailer', 'retail_trade', 'reseller', 'whatsapp', 'social', 'retail', 'd2c', 'storefront'];
                        $placeholders = [];
                        foreach ($known as $i => $knownChannel) {
                            $placeholder = ':known_channel_' . $i;
                            $placeholders[] = $placeholder;
                            $params[$placeholder] = $knownChannel;
                        }
                        $where .= " AND LOWER(COALESCE(channel, 'retail')) NOT IN (" . implode(',', $placeholders) . ")";
                    } elseif ($allowedChannels) {
                        $placeholders = [];
                        foreach ($allowedChannels as $i => $allowedChannel) {
                            $placeholder = ':channel_' . $i;
                            $placeholders[] = $placeholder;
                            $params[$placeholder] = $allowedChannel;
                        }
                        $where .= " AND LOWER(COALESCE(channel, 'retail')) IN (" . implode(',', $placeholders) . ")";
                    } else {
                        $where .= ' AND 1 = 0';
                    }
                }

                $stmt = $pdo->prepare("
                    SELECT 
                        LOWER(COALESCE(channel, 'retail')) as ch,
                        COUNT(*) as cnt,
                        COALESCE(SUM(total_amount), 0) as rev
                    FROM orders
                    $where
                    GROUP BY ch
                ");
                $stmt->execute($params);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $chKey = $r['ch'];
                    $map = 'other';
                    if (in_array($chKey, ['wholesale', 'b2b', 'trade'], true)) $map = 'wholesale';
                    elseif (in_array($chKey, ['retailer', 'retail_trade'], true)) $map = 'retailer';
                    elseif (in_array($chKey, ['reseller', 'whatsapp', 'social'], true)) $map = 'reseller';
                    elseif (in_array($chKey, ['retail', 'd2c', 'storefront'], true)) $map = 'retail';

                    $channels[$map]['count'] += (int)$r['cnt'];
                    $channels[$map]['revenue'] += (float)$r['rev'];
                    $totalOrders += (int)$r['cnt'];
                    $totalRevenue += (float)$r['rev'];
                }

                // Daily Trend for last 14 days
                $stmtTrend = $pdo->prepare("
                    SELECT DATE(created_at) as dt, COUNT(*) as cnt, COALESCE(SUM(total_amount), 0) as rev
                    FROM orders
                    $where
                    GROUP BY DATE(created_at)
                    ORDER BY dt ASC
                    LIMIT 30
                ");
                $stmtTrend->execute($params);
                $trend = $stmtTrend->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                error_log("ReportManager::getSalesReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if ($totalRevenue <= 0 && $dataStatus !== 'query_error' && self::demoFallbackEnabled() && $dateRange === 'all' && $channel === 'all') {
            $dataStatus = 'demo';
            $channels['wholesale'] = ['name' => 'B2B Wholesale Portal', 'count' => 84, 'revenue' => 742500.00, 'aov' => 8839.28, 'share' => 50.0, 'color' => '#8A681F'];
            $channels['retailer']  = ['name' => 'B2B Retailer Trade',   'count' => 96, 'revenue' => 386100.00, 'aov' => 4021.87, 'share' => 26.0, 'color' => '#B45309'];
            $channels['reseller']  = ['name' => 'Reseller & WhatsApp',   'count' => 72, 'revenue' => 207900.00, 'aov' => 2887.50, 'share' => 14.0, 'color' => '#15803D'];
            $channels['retail']    = ['name' => 'D2C Retail Storefront', 'count' => 90, 'revenue' => 148700.00, 'aov' => 1652.22, 'share' => 10.0, 'color' => '#1D4ED8'];
            $totalOrders = 342;
            $totalRevenue = 1485200.00;

            // Generate sample trend
            for ($i = 13; $i >= 0; $i--) {
                $d = (new \DateTimeImmutable('today', new \DateTimeZone('Asia/Kolkata')))->modify("-$i days")->format('Y-m-d');
                $trend[] = [
                    'dt' => $d,
                    'cnt' => 10 + (($i * 7) % 19),
                    'rev' => 45000 + (($i * 7919) % 70001)
                ];
            }
        } else {
            foreach ($channels as $k => $c) {
                $channels[$k]['aov'] = $c['count'] > 0 ? round($c['revenue'] / $c['count'], 2) : null;
                $channels[$k]['share'] = $totalRevenue > 0 ? round(($c['revenue'] / $totalRevenue) * 100, 1) : null;
            }
        }

        return [
            'date_range' => $dateRange,
            'data_status' => $dataStatus,
            'channel_filter' => $channel,
            'total_revenue' => $totalRevenue,
            'total_orders' => $totalOrders,
            'channels' => $channels,
            'trend' => $trend,
        ];
    }

    /**
     * 2. ORDERS REPORT: Funnel, Status Velocity, and Turnaround SLAs
     */
    public static function getOrdersReport(string $dateRange = 'all', string $status = 'all'): array
    {
        [$startDate, $endDate] = self::parseDateRange($dateRange);
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';

        $statusFunnel = [
            'new'        => ['label' => 'New / Placed',    'count' => 0, 'color' => '#64748B'],
            'processing' => ['label' => 'Processing',      'count' => 0, 'color' => '#D4AF37'],
            'packed'     => ['label' => 'Packed / Ready',  'count' => 0, 'color' => '#B45309'],
            'shipped'    => ['label' => 'In Transit',      'count' => 0, 'color' => '#1D4ED8'],
            'delivered'  => ['label' => 'Delivered',       'count' => 0, 'color' => '#15803D'],
            'cancelled'  => ['label' => 'Cancelled',       'count' => 0, 'color' => '#DC2626'],
            'returned'   => ['label' => 'Returned',        'count' => 0, 'color' => '#9333EA'],
            'other'      => ['label' => 'Other / Not Recorded', 'count' => 0, 'color' => '#64748B'],
        ];

        $paymentStatus = [
            'paid'     => ['label' => 'Paid / Captured', 'count' => 0, 'amount' => 0.0],
            'pending'  => ['label' => 'Payment Pending', 'count' => 0, 'amount' => 0.0],
            'refunded' => ['label' => 'Order marked refunded; verify payment ledger', 'count' => 0, 'amount' => 0.0],
            'partially_refunded' => ['label' => 'Order marked partially refunded; verify payment ledger', 'count' => 0, 'amount' => 0.0],
            'failed'   => ['label' => 'Failed',          'count' => 0, 'amount' => 0.0],
            'unknown'  => ['label' => 'Other / Not Recorded', 'count' => 0, 'amount' => 0.0],
        ];

        $totalOrders = 0;
        $totalAmount = 0.0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $where = 'WHERE created_at BETWEEN :start_date AND :end_date';
                $params = [':start_date' => $startDate, ':end_date' => $endDate];
                $effectiveStatusSql = "CASE
                    WHEN LOWER(TRIM(COALESCE(fulfillment_status, ''))) = 'cancelled' OR LOWER(TRIM(COALESCE(order_status, ''))) = 'cancelled' THEN 'cancelled'
                    WHEN LOWER(TRIM(COALESCE(fulfillment_status, ''))) IN ('return_initiated', 'returned', 'refunded') THEN LOWER(TRIM(fulfillment_status))
                    WHEN LOWER(TRIM(COALESCE(order_status, ''))) IN ('return_initiated', 'returned', 'refunded') THEN LOWER(TRIM(order_status))
                    WHEN LOWER(TRIM(COALESCE(fulfillment_status, ''))) = 'delivered' OR LOWER(TRIM(COALESCE(order_status, ''))) = 'delivered' THEN 'delivered'
                    ELSE LOWER(COALESCE(NULLIF(TRIM(fulfillment_status), ''), NULLIF(TRIM(order_status), ''), 'new'))
                END";
                $filterStatus = strtolower(trim($status));
                $statusAliases = [
                    'new' => ['new', 'pending', 'confirmed'],
                    'processing' => ['processing', 'unfulfilled'],
                    'packed' => ['packed'],
                    'shipped' => ['dispatched', 'shipped', 'out_for_delivery'],
                    'delivered' => ['delivered'],
                    'cancelled' => ['cancelled'],
                    'returned' => ['return_initiated', 'returned', 'refunded'],
                ];
                if (isset($statusAliases[$filterStatus])) {
                    $statusPlaceholders = [];
                    foreach ($statusAliases[$filterStatus] as $i => $alias) {
                        $placeholder = ':status_' . $i;
                        $statusPlaceholders[] = $placeholder;
                        $params[$placeholder] = $alias;
                    }
                    $where .= " AND $effectiveStatusSql IN (" . implode(',', $statusPlaceholders) . ")";
                }

                $stmt = $pdo->prepare("
                    SELECT 
                        $effectiveStatusSql as st,
                        COALESCE(NULLIF(TRIM(payment_status), ''), 'unknown') as pay_st,
                        COUNT(*) as cnt,
                        COALESCE(SUM(total_amount), 0) as tot
                    FROM orders
                    $where
                    GROUP BY st, pay_st
                ");
                $stmt->execute($params);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $st = strtolower($r['st']);
                    $pst = strtolower($r['pay_st']);
                    $cnt = (int)$r['cnt'];
                    $tot = (float)$r['tot'];

                    $bucket = 'other';
                    if (in_array($st, ['new', 'pending', 'confirmed'], true)) $bucket = 'new';
                    elseif (in_array($st, ['unfulfilled', 'processing'], true)) $bucket = 'processing';
                    elseif ($st === 'packed') $bucket = 'packed';
                    elseif (in_array($st, ['dispatched', 'shipped', 'out_for_delivery'], true)) $bucket = 'shipped';
                    elseif ($st === 'delivered') $bucket = 'delivered';
                    elseif ($st === 'cancelled') $bucket = 'cancelled';
                    elseif (in_array($st, ['return_initiated', 'returned', 'refunded'], true)) $bucket = 'returned';
                    $statusFunnel[$bucket]['count'] += $cnt;

                    if (isset($paymentStatus[$pst])) {
                        $paymentStatus[$pst]['count'] += $cnt;
                        $paymentStatus[$pst]['amount'] += $tot;
                    } else {
                        $paymentStatus['unknown']['count'] += $cnt;
                        $paymentStatus['unknown']['amount'] += $tot;
                    }

                    $totalOrders += $cnt;
                    $totalAmount += $tot;
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getOrdersReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if ($totalOrders <= 0 && $dataStatus !== 'query_error' && self::demoFallbackEnabled() && $dateRange === 'all' && strtolower(trim($status)) === 'all') {
            $dataStatus = 'demo';
            $statusFunnel['new']['count'] = 18;
            $statusFunnel['processing']['count'] = 24;
            $statusFunnel['packed']['count'] = 16;
            $statusFunnel['shipped']['count'] = 45;
            $statusFunnel['delivered']['count'] = 223;
            $statusFunnel['cancelled']['count'] = 12;
            $statusFunnel['returned']['count'] = 4;
            $totalOrders = 342;
            $totalAmount = 1485200.00;

            $paymentStatus['paid']     = ['label' => 'Paid / Captured', 'count' => 312, 'amount' => 1380500.00];
            $paymentStatus['pending']  = ['label' => 'Payment Pending', 'count' => 20,  'amount' => 78200.00];
            $paymentStatus['refunded'] = ['label' => 'Refunded',        'count' => 4,   'amount' => 13700.00];
            $paymentStatus['failed']   = ['label' => 'Failed',          'count' => 6,   'amount' => 12800.00];
        }

        $fulfillmentRate = $totalOrders > 0 ? round(($statusFunnel['delivered']['count'] / $totalOrders) * 100, 1) : null;
        $cancellationRate = $totalOrders > 0 ? round(($statusFunnel['cancelled']['count'] / $totalOrders) * 100, 1) : null;

        return [
            'total_orders' => $totalOrders,
            'data_status' => $dataStatus,
            'total_amount' => $totalAmount,
            'fulfillment_rate' => $fulfillmentRate,
            'cancellation_rate' => $cancellationRate,
            'funnel' => $statusFunnel,
            'payment_status' => $paymentStatus,
            'status_filter' => $status,
        ];
    }

    /**
     * 3. REVENUE REPORT: Detailed P&L Statement & COGS Breakdown
     */
    public static function getRevenueReport(string $dateRange = 'all'): array
    {
        $kpis = self::getSummaryKpis($dateRange);
        $dataStatus = $kpis['data_status'] ?? 'unavailable';
        $grossRevenue = in_array($dataStatus, ['unavailable', 'query_error'], true) ? null : (float)$kpis['gross_revenue'];

        [$expenseStart, $expenseEnd] = self::parseDateRange($dateRange);
        $expenseSummary = OperatingExpenseManager::getReportSummary(substr($expenseStart, 0, 10), substr($expenseEnd, 0, 10));
        $actualOperatingExpenses = ($expenseSummary['success'] ?? false) ? (float)$expenseSummary['total'] : null;

        // Received stock is not yet costed through sales, so gross/net profit
        // remain unavailable. Show actual operating ledger rows separately.
        if ($dataStatus !== 'demo') {
            return [
                'gross_revenue' => $grossRevenue,
                'total_cogs' => null,
                'cogs_items' => [],
                'gross_profit' => null,
                'gross_margin_pct' => null,
                'operating_expenses' => $actualOperatingExpenses,
                'operating_expense_count' => $expenseSummary['count'] ?? null,
                'expense_data_status' => $expenseSummary['data_status'] ?? 'unavailable',
                'net_profit' => null,
                'net_margin_pct' => null,
                'gst_provision' => $grossRevenue === null ? null : $kpis['gst_collected'],
                'pnl_available' => false,
                'data_mode' => 'live',
                'data_status' => $dataStatus,
            ];
        }

        // High-precision textile manufacturing P&L ratios (65% COGS, 35% Gross Margin, 27% Net Margin)
        $cogsItems = [
            ['name' => 'Raw Silk & Katan Yarn Sourcing', 'pct' => 38.0, 'amount' => round($grossRevenue * 0.38, 2), 'desc' => 'Mulberry & pure katan silk yarn lots'],
            ['name' => 'Tested Gold & Silver Zari Metallurgy', 'pct' => 10.0, 'amount' => round($grossRevenue * 0.10, 2), 'desc' => 'Authentic Surat metallic zari spools'],
            ['name' => 'Weaving & Artisanal Wages',      'pct' => 9.0,  'amount' => round($grossRevenue * 0.09, 2), 'desc' => 'Surat powerloom & Varanasi master weavers'],
            ['name' => 'Fulfillment & Freight Logistics', 'pct' => 4.5,  'amount' => round($grossRevenue * 0.045, 2), 'desc' => 'Delhivery, BlueDart & TCI surface transit'],
            ['name' => 'Packaging & Silk Mark Certification', 'pct' => 1.5, 'amount' => round($grossRevenue * 0.015, 2), 'desc' => 'Gold foil packaging & Silk Mark tagging'],
            ['name' => 'Payment Gateway & Banking Fees',  'pct' => 2.0,  'amount' => round($grossRevenue * 0.02, 2), 'desc' => 'Razorpay, Cashfree & UPI fees'],
        ];

        $totalCogs = 0.0;
        foreach ($cogsItems as $c) {
            $totalCogs += $c['amount'];
        }

        $grossProfit = round($grossRevenue - $totalCogs, 2);
        $operatingExpenses = round($grossRevenue * 0.08, 2); // Depot rent, power, admin
        $netProfit = round($grossProfit - $operatingExpenses, 2);

        return [
            'gross_revenue' => $grossRevenue,
            'total_cogs' => $totalCogs,
            'cogs_items' => $cogsItems,
            'gross_profit' => $grossProfit,
            'gross_margin_pct' => $grossRevenue > 0 ? round(($grossProfit / $grossRevenue) * 100, 1) : 35.0,
            'operating_expenses' => $operatingExpenses,
            'operating_expense_count' => null,
            'expense_data_status' => 'demo',
            'net_profit' => $netProfit,
            'net_margin_pct' => $grossRevenue > 0 ? round(($netProfit / $grossRevenue) * 100, 1) : 27.0,
            'gst_provision' => $kpis['gst_collected'],
            'pnl_available' => true,
            'data_mode' => 'demo',
            'data_status' => 'demo',
        ];
    }

    /**
     * 4. PRODUCTS PERFORMANCE REPORT: Top Sellers, Velocity & Margins
     */
    public static function getProductsPerformanceReport(int $limit = 50): array
    {
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';
        $products = [];

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->prepare("
                    SELECT 
                        p.id,
                        p.title,
                        p.sku,
                        COALESCE(NULLIF(p.category_name, ''), 'Uncategorized') as category,
                        p.retail_price as price,
                        NULL as cost_price,
                        p.stock_qty as stock,
                        COALESCE(oi.units_sold, 0) as units_sold,
                        COALESCE(oi.total_gmv, 0) as total_gmv
                    FROM products p
                    LEFT JOIN (
                        SELECT oi.product_id, SUM(oi.quantity) as units_sold, SUM(oi.total_price) as total_gmv
                        FROM order_items oi
                        INNER JOIN orders o ON o.id = oi.order_id
                        WHERE LOWER(COALESCE(o.payment_status, '')) IN ('paid', 'completed', 'credit')
                          AND LOWER(COALESCE(o.fulfillment_status, '')) NOT IN ('cancelled', 'return_initiated', 'returned', 'refunded')
                          AND LOWER(COALESCE(o.order_status, '')) NOT IN ('cancelled', 'return_initiated', 'returned', 'refunded')
                        GROUP BY oi.product_id
                    ) oi ON p.id = oi.product_id
                    GROUP BY p.id
                    ORDER BY total_gmv DESC, units_sold DESC
                    " . ($limit > 0 ? "LIMIT :lim" : "") . "
                ");
                if ($limit > 0) {
                    $stmt->bindValue(':lim', $limit, \PDO::PARAM_INT);
                }
                $stmt->execute();
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $units = (int)$r['units_sold'];
                    $gmv = (float)$r['total_gmv'];
                    $price = (float)$r['price'];
                    $cost = $r['cost_price'] === null ? null : (float)$r['cost_price'];
                    $margin = $cost !== null && $price > 0 ? round((($price - $cost) / $price) * 100, 1) : null;

                    $velocity = 'Medium';
                    if ($units >= 50) $velocity = 'Fast Mover';
                    elseif ($units <= 5) $velocity = 'Slow Mover';

                    $products[] = [
                        'id' => (int)$r['id'],
                        'title' => $r['title'],
                        'sku' => $r['sku'],
                        'category' => $r['category'],
                        'price' => $price,
                        'cost_price' => $cost,
                        'margin_pct' => $margin,
                        'stock' => (int)$r['stock'],
                        'units_sold' => $units,
                        'total_gmv' => $gmv,
                        'velocity' => $velocity,
                    ];
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getProductsPerformanceReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if (empty($products) && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            $sampleProducts = [
                ['id' => 101, 'title' => 'Kanchipuram Pure Silk Gold Brocade Saree', 'sku' => 'KAN-SILK-001', 'category' => 'Silk Sarees', 'price' => 4500.00, 'cost_price' => 2900.00, 'stock' => 28, 'units_sold' => 142, 'total_gmv' => 639000.00, 'velocity' => 'Fast Mover'],
                ['id' => 102, 'title' => 'Banarasi Katan Silk Floral Kadwa Zari Saree', 'sku' => 'BAN-KAT-002', 'category' => 'Silk Sarees', 'price' => 3800.00, 'cost_price' => 2450.00, 'stock' => 15, 'units_sold' => 98,  'total_gmv' => 372400.00, 'velocity' => 'Fast Mover'],
                ['id' => 103, 'title' => 'Paithani Pure Silk Peacock Border Masterpiece', 'sku' => 'PAI-SILK-003', 'category' => 'Silk Sarees', 'price' => 5200.00, 'cost_price' => 3350.00, 'stock' => 12, 'units_sold' => 48,  'total_gmv' => 249600.00, 'velocity' => 'Medium'],
                ['id' => 104, 'title' => 'Surat Designer Viscose Georgette Anarkali Kurti', 'sku' => 'ANA-GEO-004', 'category' => 'Kurtis & Sets', 'price' => 1850.00, 'cost_price' => 1150.00, 'stock' => 45, 'units_sold' => 64,  'total_gmv' => 118400.00, 'velocity' => 'Medium'],
                ['id' => 105, 'title' => 'Chanderi Zari Butta Festive Partywear Saree', 'sku' => 'CHA-ZAR-005', 'category' => 'Festive Wear', 'price' => 2200.00, 'cost_price' => 1400.00, 'stock' => 3,  'units_sold' => 38,  'total_gmv' => 83600.00, 'velocity' => 'Medium'],
                ['id' => 106, 'title' => 'Bandhani Handloom Pure Georgette Gharchola', 'sku' => 'BAN-GHA-006', 'category' => 'Wedding Collection', 'price' => 6500.00, 'cost_price' => 4200.00, 'stock' => 4,  'units_sold' => 12,  'total_gmv' => 78000.00, 'velocity' => 'Slow Mover'],
            ];

            foreach ($sampleProducts as $sp) {
                $sp['margin_pct'] = round((($sp['price'] - $sp['cost_price']) / $sp['price']) * 100, 1);
                $products[] = $sp;
            }
        }

        return ['data_status' => $dataStatus, 'products' => $products];
    }

    /**
     * 5. CATEGORIES REPORT: Volume, GMV, and Margin Contribution
     */
    public static function getCategoriesReport(): array
    {
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';
        $categories = [];
        $totalGmv = 0.0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->query("
                    SELECT 
                        COALESCE(NULLIF(p.category_name, ''), 'Uncategorized') as category_name,
                        COUNT(DISTINCT p.id) as product_count,
                        COALESCE(SUM(oi.units_sold), 0) as units_sold,
                        COALESCE(SUM(oi.total_gmv), 0) as gmv,
                        COALESCE(AVG(p.retail_price), 0) as avg_price
                    FROM products p
                    LEFT JOIN (
                        SELECT oi.product_id, SUM(oi.quantity) as units_sold, SUM(oi.total_price) as total_gmv
                        FROM order_items oi
                        INNER JOIN orders o ON o.id = oi.order_id
                        WHERE LOWER(COALESCE(o.payment_status, '')) IN ('paid', 'completed', 'credit')
                          AND LOWER(COALESCE(o.fulfillment_status, '')) NOT IN ('cancelled', 'return_initiated', 'returned', 'refunded')
                          AND LOWER(COALESCE(o.order_status, '')) NOT IN ('cancelled', 'return_initiated', 'returned', 'refunded')
                        GROUP BY oi.product_id
                    ) oi ON p.id = oi.product_id
                    GROUP BY category_name
                    ORDER BY gmv DESC
                ");
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $gmv = (float)$r['gmv'];
                    $totalGmv += $gmv;
                    $categories[] = [
                        'name' => $r['category_name'],
                        'products_count' => (int)$r['product_count'],
                        'units_sold' => (int)$r['units_sold'],
                        'gmv' => $gmv,
                        'avg_price' => round((float)$r['avg_price'], 2),
                        'share_pct' => null,
                    ];
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getCategoriesReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if (empty($categories) && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            $categories = [
                ['name' => 'Silk Sarees',        'products_count' => 24, 'units_sold' => 288, 'gmv' => 1261000.00, 'avg_price' => 4378.00, 'share_pct' => 84.9],
                ['name' => 'Kurtis & Sets',      'products_count' => 12, 'units_sold' => 64,  'gmv' => 118400.00,  'avg_price' => 1850.00, 'share_pct' => 8.0],
                ['name' => 'Festive Wear',       'products_count' => 8,  'units_sold' => 38,  'gmv' => 83600.00,   'avg_price' => 2200.00, 'share_pct' => 5.6],
                ['name' => 'Wedding Collection', 'products_count' => 4,  'units_sold' => 12,  'gmv' => 78000.00,   'avg_price' => 6500.00, 'share_pct' => 5.2],
            ];
            $totalGmv = 1541000.00;
        } else {
            foreach ($categories as $k => $c) {
                $categories[$k]['share_pct'] = $totalGmv > 0 ? round(($c['gmv'] / $totalGmv) * 100, 1) : null;
            }
        }

        return [
            'data_status' => $dataStatus,
            'total_gmv' => $totalGmv,
            'categories' => $categories,
        ];
    }

    /**
     * 6. INVENTORY REPORT: Recorded Stock, Listed-Price Exposure & Alerts
     */
    public static function getInventoryReport(): array
    {
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';
        $totalItems = 0;
        $totalUnits = 0;
        $costValuation = null;
        $retailValuation = 0.0;
        $inStockCount = 0;
        $lowStockCount = 0;
        $outOfStockCount = 0;
        $inventoryLedger = [];

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->query("
                    SELECT 
                        id, title, sku, 
                        COALESCE(NULLIF(category_name, ''), 'Uncategorized') as category,
                        stock_qty,
                        retail_price,
                        NULL as cost_price
                    FROM products
                    ORDER BY stock_qty ASC
                ");
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $stock = (int)$r['stock_qty'];
                    $price = (float)$r['retail_price'];
                    $cost = $r['cost_price'] === null ? null : (float)$r['cost_price'];

                    $totalItems++;
                    $totalUnits += $stock;
                    if ($cost !== null) {
                        $costValuation = ($costValuation ?? 0.0) + ($stock * $cost);
                    }
                    $retailValuation += ($stock * $price);

                    $st = 'In Stock';
                    if ($stock <= 0) {
                        $st = 'Out of Stock';
                        $outOfStockCount++;
                    } elseif ($stock <= 5) {
                        $st = 'Low Stock';
                        $lowStockCount++;
                    } else {
                        $inStockCount++;
                    }

                    $inventoryLedger[] = [
                        'id' => (int)$r['id'],
                        'title' => $r['title'],
                        'sku' => $r['sku'],
                        'category' => $r['category'],
                        'stock' => $stock,
                        'cost_price' => $cost,
                        'retail_price' => $price,
                        'total_cost_value' => $cost === null ? null : round($stock * $cost, 2),
                        'total_retail_value' => round($stock * $price, 2),
                        'status' => $st,
                    ];
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getInventoryReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if ($totalItems <= 0 && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            $totalItems = 48;
            $totalUnits = 420;
            $costValuation = 1260000.00;
            $retailValuation = 1940000.00;
            $inStockCount = 40;
            $lowStockCount = 6;
            $outOfStockCount = 2;

            $inventoryLedger = [
                ['id' => 101, 'title' => 'Kanchipuram Pure Silk Gold Brocade Saree', 'sku' => 'KAN-SILK-001', 'category' => 'Silk Sarees', 'stock' => 28, 'cost_price' => 2900.00, 'retail_price' => 4500.00, 'total_cost_value' => 81200.00, 'total_retail_value' => 126000.00, 'status' => 'In Stock'],
                ['id' => 102, 'title' => 'Banarasi Katan Silk Floral Kadwa Zari Saree', 'sku' => 'BAN-KAT-002', 'category' => 'Silk Sarees', 'stock' => 15, 'cost_price' => 2450.00, 'retail_price' => 3800.00, 'total_cost_value' => 36750.00, 'total_retail_value' => 57000.00, 'status' => 'In Stock'],
                ['id' => 105, 'title' => 'Chanderi Zari Butta Festive Partywear Saree', 'sku' => 'CHA-ZAR-005', 'category' => 'Festive Wear', 'stock' => 3, 'cost_price' => 1400.00, 'retail_price' => 2200.00, 'total_cost_value' => 4200.00, 'total_retail_value' => 6600.00, 'status' => 'Low Stock'],
                ['id' => 106, 'title' => 'Bandhani Handloom Pure Georgette Gharchola', 'sku' => 'BAN-GHA-006', 'category' => 'Wedding Collection', 'stock' => 0, 'cost_price' => 4200.00, 'retail_price' => 6500.00, 'total_cost_value' => 0.00, 'total_retail_value' => 0.00, 'status' => 'Out of Stock'],
            ];
        }

        $grossMarginPotential = $costValuation !== null && $retailValuation > 0
            ? round((($retailValuation - $costValuation) / $retailValuation) * 100, 1)
            : null;

        return [
            'data_status' => $dataStatus,
            'total_items' => $totalItems,
            'total_units' => $totalUnits,
            'cost_valuation' => $costValuation,
            'retail_valuation' => $retailValuation,
            'margin_potential_pct' => $grossMarginPotential,
            'in_stock_count' => $inStockCount,
            'low_stock_count' => $lowStockCount,
            'out_of_stock_count' => $outOfStockCount,
            'ledger' => $inventoryLedger,
        ];
    }

    /**
     * 7. CUSTOMERS REPORT: Acquisition, Top Spenders, and Geography
     */
    public static function getCustomersReport(string $roleFilter = 'all', int $limit = 50): array
    {
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';
        $customers = [];
        $stateSplit = [];
        $totalCustomers = 0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $where = "1=1";
                $params = [];
                if ($roleFilter !== 'all') {
                    $roleAliases = [
                        'customer' => ['customer', 'retail_customer', 'retail'],
                        'retailer' => ['retailer', 'retail_trade'],
                        'reseller' => ['reseller', 'social_reseller'],
                        'wholesaler' => ['wholesaler', 'wholesale'],
                    ];
                    $values = $roleAliases[strtolower($roleFilter)] ?? [strtolower($roleFilter)];
                    $typePlaceholders = [];
                    $tierPlaceholders = [];
                    foreach ($values as $i => $value) {
                        $typeKey = ':type_role_' . $i;
                        $tierKey = ':tier_role_' . $i;
                        $typePlaceholders[] = $typeKey;
                        $tierPlaceholders[] = $tierKey;
                        $params[$typeKey] = $value;
                        $params[$tierKey] = $value;
                    }
                    $where .= " AND (LOWER(TRIM(COALESCE(c.type, ''))) IN (" . implode(',', $typePlaceholders) . ') OR LOWER(TRIM(COALESCE(c.tier, \'\'))) IN (' . implode(',', $tierPlaceholders) . '))';
                }

                $stmt = $pdo->prepare("
                    SELECT 
                        c.id, c.name, c.email, c.phone, 
                        COALESCE(NULLIF(TRIM(c.business_name), ''), 'Not recorded') as company_name,
                        CASE
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) IN ('retail', 'customer', 'retail_customer') THEN 'customer'
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) IN ('wholesale', 'wholesaler') THEN 'wholesaler'
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) IN ('retailer', 'retail_trade') THEN 'retailer'
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) IN ('reseller', 'social_reseller') THEN 'reseller'
                            ELSE 'other'
                        END as role,
                        c.city,
                        c.state,
                        COUNT(o.id) as order_count,
                        COALESCE(SUM(o.total_amount), 0) as total_spent,
                        MAX(o.created_at) as last_order_date
                    FROM customers c
                    LEFT JOIN orders o ON c.id = o.customer_id
                        AND LOWER(COALESCE(o.fulfillment_status, '')) != 'cancelled'
                        AND LOWER(COALESCE(o.order_status, '')) != 'cancelled'
                    WHERE $where
                    GROUP BY c.id
                    ORDER BY total_spent DESC
                    " . ($limit > 0 ? "LIMIT :lim" : "") . "
                ");
                $queryParams = $params;
                if ($limit > 0) {
                    $queryParams[':lim'] = $limit;
                }
                $stmt->execute($queryParams);
                $customers = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM customers c WHERE $where");
                $countStmt->execute($params);
                $totalCustomers = (int)$countStmt->fetchColumn();

                // Geographic state split
                $stmtState = $pdo->prepare("SELECT COALESCE(NULLIF(TRIM(c.state), ''), 'Not recorded') as st, COUNT(*) as cnt FROM customers c WHERE $where GROUP BY st ORDER BY cnt DESC LIMIT 10");
                $stmtState->execute($params);
                $stateSplit = $stmtState->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\Throwable $e) {
                error_log("ReportManager::getCustomersReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if (empty($customers) && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            $customers = [
                ['id' => 1, 'name' => 'Rajesh Texfab Surat', 'email' => 'rajesh@surattex.in', 'phone' => '+91 98251 22334', 'company_name' => 'Rajesh Textiles Pvt Ltd', 'role' => 'wholesaler', 'city' => 'Surat', 'state' => 'Gujarat', 'order_count' => 14, 'total_spent' => 245000.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-1 day'))],
                ['id' => 2, 'name' => 'Vandana Vastra Niketan', 'email' => 'contact@vandanavastra.com', 'phone' => '+91 94140 33219', 'company_name' => 'Vandana Vastra Niketan', 'role' => 'retailer', 'city' => 'Jaipur', 'state' => 'Rajasthan', 'order_count' => 9, 'total_spent' => 98500.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-3 days'))],
                ['id' => 3, 'name' => 'Meera Boutique Reselling', 'email' => 'meera.boutique@gmail.com', 'phone' => '+91 98790 12345', 'company_name' => 'Meera Sarees Boutique', 'role' => 'reseller', 'city' => 'Ahmedabad', 'state' => 'Gujarat', 'order_count' => 18, 'total_spent' => 84200.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-2 days'))],
                ['id' => 4, 'name' => 'Pooja Sharma', 'email' => 'pooja.sharma99@gmail.com', 'phone' => '+91 98980 99887', 'company_name' => 'Direct Buyer', 'role' => 'customer', 'city' => 'Mumbai', 'state' => 'Maharashtra', 'order_count' => 3, 'total_spent' => 14850.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-5 days'))],
            ];
            $totalCustomers = 186;
            $stateSplit = [
                ['st' => 'Gujarat', 'cnt' => 88],
                ['st' => 'Maharashtra', 'cnt' => 42],
                ['st' => 'Rajasthan', 'cnt' => 28],
                ['st' => 'Madhya Pradesh', 'cnt' => 16],
                ['st' => 'Delhi NCR', 'cnt' => 12],
            ];
            if (strtolower($roleFilter) !== 'all') {
                $demoRoleAliases = [
                    'customer' => ['customer', 'retail'],
                    'retailer' => ['retailer'],
                    'reseller' => ['reseller'],
                    'wholesaler' => ['wholesaler'],
                ];
                $allowedDemoRoles = $demoRoleAliases[strtolower($roleFilter)] ?? [strtolower($roleFilter)];
                $customers = array_values(array_filter($customers, static function (array $customer) use ($allowedDemoRoles): bool {
                    return in_array(strtolower((string)($customer['role'] ?? '')), $allowedDemoRoles, true);
                }));
                $totalCustomers = count($customers);
                $stateCounts = [];
                foreach ($customers as $customer) {
                    $state = (string)($customer['state'] ?? 'Not recorded');
                    $stateCounts[$state] = ($stateCounts[$state] ?? 0) + 1;
                }
                $stateSplit = [];
                foreach ($stateCounts as $state => $count) {
                    $stateSplit[] = ['st' => $state, 'cnt' => $count];
                }
            }
        }

        return [
            'data_status' => $dataStatus,
            'total_customers' => $totalCustomers,
            'customers' => $customers,
            'state_distribution' => $stateSplit,
        ];
    }

    /**
     * 8. ROLE DISTRIBUTION REPORT: Guest, Customer, Retailer, Reseller, Wholesaler
     */
    public static function getRoleDistributionReport(): array
    {
        $roles = [
            'guest'      => ['name' => 'Guest Shopper',  'users_count' => 0, 'orders_count' => 0, 'revenue' => 0.0, 'aov' => null, 'badge_color' => '#64748B'],
            'customer'   => ['name' => 'Retail Customer', 'users_count' => 0, 'orders_count' => 0, 'revenue' => 0.0, 'aov' => null, 'badge_color' => '#1D4ED8'],
            'retailer'   => ['name' => 'B2B Retailer',    'users_count' => 0, 'orders_count' => 0, 'revenue' => 0.0, 'aov' => null, 'badge_color' => '#B45309'],
            'reseller'   => ['name' => 'Social Reseller', 'users_count' => 0, 'orders_count' => 0, 'revenue' => 0.0, 'aov' => null, 'badge_color' => '#15803D'],
            'wholesaler' => ['name' => 'Bulk Wholesaler', 'users_count' => 0, 'orders_count' => 0, 'revenue' => 0.0, 'aov' => null, 'badge_color' => '#8A681F'],
            'other'      => ['name' => 'Other / Unmapped Role', 'users_count' => 0, 'orders_count' => 0, 'revenue' => 0.0, 'aov' => null, 'badge_color' => '#64748B'],
        ];

        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';
        $totalRev = 0.0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                // Customer role counts
                $stmt = $pdo->query("SELECT CASE
                    WHEN LOWER(COALESCE(NULLIF(TRIM(type), ''), NULLIF(TRIM(tier), ''), 'customer')) = 'guest' THEN 'guest'
                    WHEN LOWER(COALESCE(NULLIF(TRIM(type), ''), NULLIF(TRIM(tier), ''), 'customer')) IN ('retail', 'customer', 'retail_customer') THEN 'customer'
                    WHEN LOWER(COALESCE(NULLIF(TRIM(type), ''), NULLIF(TRIM(tier), ''), 'customer')) IN ('retailer', 'retail_trade') THEN 'retailer'
                    WHEN LOWER(COALESCE(NULLIF(TRIM(type), ''), NULLIF(TRIM(tier), ''), 'customer')) IN ('reseller', 'social_reseller') THEN 'reseller'
                    WHEN LOWER(COALESCE(NULLIF(TRIM(type), ''), NULLIF(TRIM(tier), ''), 'customer')) IN ('wholesale', 'wholesaler') THEN 'wholesaler'
                    ELSE 'other' END AS r, COUNT(*) AS cnt FROM customers GROUP BY r");
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $rKey = $row['r'];
                    if (isset($roles[$rKey])) {
                        $roles[$rKey]['users_count'] = (int)$row['cnt'];
                    }
                }

                // Orders by role
                $stmtOrd = $pdo->query("
                    SELECT 
                        CASE
                            WHEN c.id IS NULL THEN 'guest'
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) = 'guest' THEN 'guest'
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) IN ('retail', 'customer', 'retail_customer') THEN 'customer'
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) IN ('retailer', 'retail_trade') THEN 'retailer'
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) IN ('reseller', 'social_reseller') THEN 'reseller'
                            WHEN LOWER(COALESCE(NULLIF(TRIM(c.type), ''), NULLIF(TRIM(c.tier), ''), 'customer')) IN ('wholesale', 'wholesaler') THEN 'wholesaler'
                            ELSE 'other'
                        END as r,
                        COUNT(o.id) as cnt,
                        COALESCE(SUM(o.total_amount), 0) as rev
                    FROM orders o
                    LEFT JOIN customers c ON o.customer_id = c.id
                    WHERE LOWER(COALESCE(o.fulfillment_status, '')) != 'cancelled'
                      AND LOWER(COALESCE(o.order_status, '')) != 'cancelled'
                    GROUP BY r
                ");
                while ($row = $stmtOrd->fetch(\PDO::FETCH_ASSOC)) {
                    $rKey = $row['r'];
                    if (isset($roles[$rKey])) {
                        $roles[$rKey]['orders_count'] += (int)$row['cnt'];
                        $roles[$rKey]['revenue'] += (float)$row['rev'];
                        $totalRev += (float)$row['rev'];
                    }
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getRoleDistributionReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if ($totalRev <= 0 && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            $roles['guest']['users_count'] = 450;
            $roles['guest']['orders_count'] = 36;
            $roles['guest']['revenue'] = 45000.00;
            $roles['guest']['aov'] = 1250.00;

            $roles['customer']['users_count'] = 120;
            $roles['customer']['orders_count'] = 54;
            $roles['customer']['revenue'] = 103700.00;
            $roles['customer']['aov'] = 1920.37;

            $roles['retailer']['users_count'] = 32;
            $roles['retailer']['orders_count'] = 96;
            $roles['retailer']['revenue'] = 386100.00;
            $roles['retailer']['aov'] = 4021.87;

            $roles['reseller']['users_count'] = 24;
            $roles['reseller']['orders_count'] = 72;
            $roles['reseller']['revenue'] = 207900.00;
            $roles['reseller']['aov'] = 2887.50;

            $roles['wholesaler']['users_count'] = 10;
            $roles['wholesaler']['orders_count'] = 84;
            $roles['wholesaler']['revenue'] = 742500.00;
            $roles['wholesaler']['aov'] = 8839.28;
            $totalRev = 1485200.00;
        } else {
            foreach ($roles as $k => $v) {
                $roles[$k]['aov'] = $v['orders_count'] > 0 ? round($v['revenue'] / $v['orders_count'], 2) : null;
            }
        }

        return [
            'data_status' => $dataStatus,
            'total_revenue' => $totalRev,
            'roles' => $roles,
        ];
    }

    /**
     * 9. ROLE SPECIFIC REPORT: Retailer, Reseller, or Wholesaler Deep Dive
     */
    public static function getRoleSpecificReport(string $role = 'retailer'): array
    {
        $role = strtolower(trim($role));
        if (!in_array($role, ['retailer', 'reseller', 'wholesaler'], true)) {
            $role = 'retailer';
        }

        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';
        $buyers = [];
        $totalRev = 0.0;
        $totalOrders = 0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $roleAliases = [
                    'wholesaler' => ['wholesaler', 'wholesale'],
                    'retailer' => ['retailer', 'retail_trade'],
                    'reseller' => ['reseller', 'social_reseller'],
                ][$role];
                $typePlaceholders = [];
                $tierPlaceholders = [];
                $params = [];
                foreach ($roleAliases as $i => $alias) {
                    $typeKey = ':type_role_' . $i;
                    $tierKey = ':tier_role_' . $i;
                    $typePlaceholders[] = $typeKey;
                    $tierPlaceholders[] = $tierKey;
                    $params[$typeKey] = $alias;
                    $params[$tierKey] = $alias;
                }
                $stmt = $pdo->prepare("
                    SELECT 
                        c.id, c.name, c.business_name as company_name, c.phone, c.city, c.state,
                        COUNT(o.id) as order_count,
                        COALESCE(SUM(o.total_amount), 0) as total_revenue,
                        MAX(o.created_at) as last_order_date
                    FROM customers c
                    JOIN orders o ON c.id = o.customer_id
                    WHERE (LOWER(TRIM(COALESCE(c.type, ''))) IN (" . implode(',', $typePlaceholders) . ")
                       OR LOWER(TRIM(COALESCE(c.tier, ''))) IN (" . implode(',', $tierPlaceholders) . "))
                      AND LOWER(COALESCE(o.fulfillment_status, '')) != 'cancelled'
                      AND LOWER(COALESCE(o.order_status, '')) != 'cancelled'
                    GROUP BY c.id
                    ORDER BY total_revenue DESC
                ");
                $stmt->execute($params);
                $buyers = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($buyers as $b) {
                    $totalRev += (float)$b['total_revenue'];
                    $totalOrders += (int)$b['order_count'];
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getRoleSpecificReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if (empty($buyers) && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            if ($role === 'wholesaler') {
                $buyers = [
                    ['id' => 1, 'name' => 'Rajesh Patel', 'company_name' => 'Rajesh Textiles Pvt Ltd', 'phone' => '+91 98251 22334', 'city' => 'Surat', 'state' => 'Gujarat', 'order_count' => 14, 'total_revenue' => 245000.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-1 day'))],
                    ['id' => 8, 'name' => 'Mahaveer Silk Mills', 'company_name' => 'Mahaveer Sarees', 'phone' => '+91 98250 88771', 'city' => 'Varanasi', 'state' => 'Uttar Pradesh', 'order_count' => 18, 'total_revenue' => 312000.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-2 days'))],
                ];
                $totalRev = 557000.00;
                $totalOrders = 32;
            } elseif ($role === 'reseller') {
                $buyers = [
                    ['id' => 3, 'name' => 'Meera Patel', 'company_name' => 'Meera Sarees Boutique', 'phone' => '+91 98790 12345', 'city' => 'Ahmedabad', 'state' => 'Gujarat', 'order_count' => 18, 'total_revenue' => 84200.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-2 days'))],
                    ['id' => 9, 'name' => 'Ananya Sharma', 'company_name' => 'Ananya Fashion Hub', 'phone' => '+91 98981 11223', 'city' => 'Jaipur', 'state' => 'Rajasthan', 'order_count' => 12, 'total_revenue' => 54300.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-4 days'))],
                ];
                $totalRev = 138500.00;
                $totalOrders = 30;
            } else { // retailer
                $buyers = [
                    ['id' => 2, 'name' => 'Vandana Vastra Niketan', 'company_name' => 'Vandana Vastra Niketan', 'phone' => '+91 94140 33219', 'city' => 'Jaipur', 'state' => 'Rajasthan', 'order_count' => 9, 'total_revenue' => 98500.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-3 days'))],
                    ['id' => 10, 'name' => 'Shree Krishna Saree Emporium', 'company_name' => 'Krishna Emporium', 'phone' => '+91 98240 55667', 'city' => 'Indore', 'state' => 'Madhya Pradesh', 'order_count' => 11, 'total_revenue' => 114200.00, 'last_order_date' => date('Y-m-d H:i:s', strtotime('-1 day'))],
                ];
                $totalRev = 212700.00;
                $totalOrders = 20;
            }
        }

        return [
            'data_status' => $dataStatus,
            'role' => $role,
            'total_revenue' => $totalRev,
            'total_orders' => $totalOrders,
            'aov' => $totalOrders > 0 ? round($totalRev / $totalOrders, 2) : 0.0,
            'buyers' => $buyers,
        ];
    }

    /**
     * 10. PAYMENTS REPORT: Gateway Breakdown & Settlement Status
     */
    public static function getPaymentsReport(string $dateRange = 'all'): array
    {
        [$startDate, $endDate] = self::parseDateRange($dateRange);
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';

        $gateways = [
            'upi'           => ['name' => 'Instant UPI / QR Code',  'count' => 0, 'amount' => 0.0, 'demo_fee_estimate' => null, 'color' => '#15803D'],
            'razorpay'      => ['name' => 'Razorpay Gateway',       'count' => 0, 'amount' => 0.0, 'demo_fee_estimate' => null, 'color' => '#1D4ED8'],
            'cashfree'      => ['name' => 'Cashfree Drop PG',       'count' => 0, 'amount' => 0.0, 'demo_fee_estimate' => null, 'color' => '#9333EA'],
            'cod'           => ['name' => 'Cash on Delivery (COD)', 'count' => 0, 'amount' => 0.0, 'demo_fee_estimate' => null, 'color' => '#B45309'],
            'bank_transfer' => ['name' => 'IMPS / RTGS Wire',       'count' => 0, 'amount' => 0.0, 'demo_fee_estimate' => null, 'color' => '#8A681F'],
            'unknown'       => ['name' => 'Other / Not Recorded',  'count' => 0, 'amount' => 0.0, 'demo_fee_estimate' => null, 'color' => '#64748B'],
        ];

        $totalPaidOrderAmount = 0.0;
        $paidOrderCount = 0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->prepare("
                    SELECT 
                        LOWER(COALESCE(NULLIF(TRIM(payment_method), ''), 'unknown')) as pm,
                        COUNT(*) as cnt,
                        COALESCE(SUM(total_amount), 0) as tot
                    FROM orders
                    WHERE created_at BETWEEN :start_date AND :end_date
                      AND payment_status IN ('paid', 'completed')
                    GROUP BY pm
                ");
                $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $pm = $r['pm'];
                    $map = 'unknown';
                    if (strpos($pm, 'upi') !== false || strpos($pm, 'bhim') !== false) $map = 'upi';
                    elseif (strpos($pm, 'razor') !== false) $map = 'razorpay';
                    elseif (strpos($pm, 'cashfree') !== false) $map = 'cashfree';
                    elseif (in_array($pm, ['cod', 'cash_on_delivery'], true) || strpos($pm, 'cod') !== false) $map = 'cod';
                    elseif (strpos($pm, 'bank') !== false || strpos($pm, 'wire') !== false) $map = 'bank_transfer';

                    $cnt = (int)$r['cnt'];
                    $tot = (float)$r['tot'];
                    $gateways[$map]['count'] += $cnt;
                    $gateways[$map]['amount'] += $tot;
                    $totalPaidOrderAmount += $tot;
                    $paidOrderCount += $cnt;
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getPaymentsReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if ($totalPaidOrderAmount <= 0 && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            $gateways['upi']['count'] = 184;
            $gateways['upi']['amount'] = 824000.00;
            $gateways['upi']['demo_fee_estimate'] = 0.00;

            $gateways['razorpay']['count'] = 76;
            $gateways['razorpay']['amount'] = 345000.00;
            $gateways['razorpay']['demo_fee_estimate'] = 6900.00;

            $gateways['cashfree']['count'] = 32;
            $gateways['cashfree']['amount'] = 142000.00;
            $gateways['cashfree']['demo_fee_estimate'] = 2698.00;

            $gateways['cod']['count'] = 28;
            $gateways['cod']['amount'] = 68200.00;
            $gateways['cod']['demo_fee_estimate'] = 1023.00;

            $gateways['bank_transfer']['count'] = 22;
            $gateways['bank_transfer']['amount'] = 106000.00;
            $gateways['bank_transfer']['demo_fee_estimate'] = 0.00;

            $totalPaidOrderAmount = 1485200.00;
            $paidOrderCount = 342;
        }

        $totalGatewayFees = 0.0;
        foreach ($gateways as $k => $g) {
            if ($g['demo_fee_estimate'] !== null) {
                $totalGatewayFees += $g['demo_fee_estimate'];
            }
            $gateways[$k]['share_pct'] = $totalPaidOrderAmount > 0 ? round(($g['amount'] / $totalPaidOrderAmount) * 100, 1) : null;
        }

        return [
            'data_status' => $dataStatus,
            'total_paid_order_amount' => $totalPaidOrderAmount,
            'paid_order_count' => $paidOrderCount,
            'demo_fee_estimate' => $dataStatus === 'demo' ? $totalGatewayFees : null,
            'demo_net_amount_estimate' => $dataStatus === 'demo' ? round($totalPaidOrderAmount - $totalGatewayFees, 2) : null,
            'gateways' => $gateways,
        ];
    }

    /**
     * 11. SHIPPING REPORT: Carrier assignments and recorded order status counts
     */
    public static function getShippingReport(string $dateRange = 'all'): array
    {
        [$startDate, $endDate] = self::parseDateRange($dateRange);
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';

        $carriers = [
            'delhivery' => ['name' => 'Delhivery Express', 'orders' => 0, 'delivered' => 0, 'returned' => 0, 'avg_days' => null, 'cost' => 0.0, 'color' => '#DC2626'],
            'bluedart'  => ['name' => 'BlueDart Air Cargo', 'orders' => 0, 'delivered' => 0, 'returned' => 0, 'avg_days' => null, 'cost' => 0.0, 'color' => '#1D4ED8'],
            'tci'       => ['name' => 'TCI Freight B2B',   'orders' => 0, 'delivered' => 0, 'returned' => 0, 'avg_days' => null, 'cost' => 0.0, 'color' => '#8A681F'],
            'other'     => ['name' => 'Other / Not Recorded', 'orders' => 0, 'delivered' => 0, 'returned' => 0, 'avg_days' => null, 'cost' => 0.0, 'color' => '#64748B'],
        ];

        $totalDispatched = 0;
        $totalDelivered = 0;
        $totalReturned = 0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->prepare("
                    SELECT 
                        LOWER(COALESCE(courier_partner, 'delhivery')) as cp,
                        COUNT(*) as total_orders,
                        SUM(CASE WHEN order_status = 'delivered' OR fulfillment_status = 'delivered' THEN 1 ELSE 0 END) as deliv_orders,
                        SUM(CASE WHEN order_status = 'returned' OR fulfillment_status = 'returned' THEN 1 ELSE 0 END) as returned_orders,
                        COALESCE(SUM(shipping_fee), 0) as total_cost
                    FROM orders
                    WHERE created_at BETWEEN :start_date AND :end_date
                      AND courier_partner IS NOT NULL AND courier_partner != ''
                    GROUP BY cp
                ");
                $stmt->execute([':start_date' => $startDate, ':end_date' => $endDate]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $cp = $r['cp'];
                    $map = 'other';
                    if (strpos($cp, 'delhivery') !== false) $map = 'delhivery';
                    if (strpos($cp, 'blue') !== false) $map = 'bluedart';
                    elseif (strpos($cp, 'tci') !== false) $map = 'tci';

                    $carriers[$map]['orders'] += (int)$r['total_orders'];
                    $carriers[$map]['delivered'] += (int)$r['deliv_orders'];
                    $carriers[$map]['returned'] += (int)$r['returned_orders'];
                    $totalReturned += (int)$r['returned_orders'];
                    $totalDelivered += (int)$r['deliv_orders'];
                    $carriers[$map]['cost'] += (float)$r['total_cost'];
                    $totalDispatched += (int)$r['total_orders'];
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getShippingReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if ($totalDispatched <= 0 && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            $carriers['delhivery']['orders'] = 194;
            $carriers['delhivery']['delivered'] = 186;
            $carriers['delhivery']['returned'] = 5;
            $carriers['delhivery']['cost'] = 19400.00;

            $carriers['bluedart']['orders'] = 86;
            $carriers['bluedart']['delivered'] = 84;
            $carriers['bluedart']['returned'] = 1;
            $carriers['bluedart']['cost'] = 17200.00;

            $carriers['tci']['orders'] = 62;
            $carriers['tci']['delivered'] = 60;
            $carriers['tci']['returned'] = 1;
            $carriers['tci']['cost'] = 18600.00;

            $totalDispatched = 342;
            $totalDelivered = 330;
            $totalReturned = 7;
        }

        foreach ($carriers as $k => $c) {
            $carriers[$k]['success_rate'] = null;
            $carriers[$k]['rto_rate'] = null;
        }

        return [
            'data_status' => $dataStatus,
            'total_dispatched' => $totalDispatched,
            'total_rto_rate' => null,
            'total_delivered_status_count' => $totalDelivered,
            'total_returned_status_count' => $totalReturned,
            'origin_hub' => 'Not recorded',
            'carriers' => $carriers,
        ];
    }

    /**
     * 12. COUPONS REPORT: Recorded coupon and redemption ledger summary
     */
    public static function getCouponsReport(): array
    {
        $pdo = Database::getConnection();
        $dataStatus = ($pdo !== null && !Database::isMockMode()) ? 'database' : 'unavailable';
        $coupons = [];
        $totalDiscountGiven = 0.0;
        $totalGmvGenerated = 0.0;
        $totalRedemptions = 0;

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $pdo->query("
                    SELECT 
                        c.code, c.title, c.discount_type, c.discount_value,
                        c.used_count, c.status,
                        COUNT(cu.id) as recorded_redemptions,
                        COALESCE(SUM(cu.discount_amount), 0) as total_discount,
                        COALESCE(SUM(cu.order_subtotal), 0) as attributed_order_subtotal
                    FROM coupons c
                    LEFT JOIN coupon_usages cu ON cu.coupon_code = c.code
                    GROUP BY c.id
                    ORDER BY recorded_redemptions DESC, c.code ASC
                ");
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as $r) {
                    $used = (int)$r['recorded_redemptions'];
                    $disc = (float)$r['total_discount'];
                    $gmv = (float)$r['attributed_order_subtotal'];

                    $totalRedemptions += $used;
                    $totalDiscountGiven += $disc;
                    $totalGmvGenerated += $gmv;

                    $coupons[] = [
                        'code' => $r['code'],
                        'title' => $r['title'],
                        'type' => $r['discount_type'],
                        'value' => (float)$r['discount_value'],
                        'used_count' => $used,
                        'total_discount' => $disc,
                        'attributed_order_subtotal' => $gmv,
                        'gmv_generated' => $gmv,
                        'status' => $r['status'],
                        'subtotal_discount_ratio' => $disc > 0 ? round($gmv / $disc, 1) : null,
                    ];
                }
            } catch (\Throwable $e) {
                error_log("ReportManager::getCouponsReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if (empty($coupons) && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $dataStatus = 'demo';
            $coupons = [
                ['code' => 'DIWALI2026', 'title' => 'Festive 10% Off Saree Promo', 'type' => 'percentage', 'value' => 10.0, 'used_count' => 124, 'total_discount' => 45200.00, 'gmv_generated' => 452000.00, 'status' => 'active'],
                ['code' => 'SURATFIRST', 'title' => 'First Wholesale Order Flat ₹500', 'type' => 'fixed', 'value' => 500.0, 'used_count' => 42, 'total_discount' => 21000.00, 'gmv_generated' => 294000.00, 'status' => 'active'],
                ['code' => 'RESELLERVIP', 'title' => 'Reseller Margin Bonus 5%', 'type' => 'percentage', 'value' => 5.0, 'used_count' => 38, 'total_discount' => 12400.00, 'gmv_generated' => 198000.00, 'status' => 'active'],
                ['code' => 'BULK1000', 'title' => 'Wholesale Bale Bulk Bonus', 'type' => 'fixed', 'value' => 1000.0, 'used_count' => 18, 'total_discount' => 18000.00, 'gmv_generated' => 324000.00, 'status' => 'active'],
            ];
            $totalRedemptions = 222;
            $totalDiscountGiven = 96600.00;
            $totalGmvGenerated = 1268000.00;
            foreach ($coupons as &$coupon) {
                $coupon['attributed_order_subtotal'] = $coupon['gmv_generated'];
                $coupon['subtotal_discount_ratio'] = $coupon['total_discount'] > 0 ? round($coupon['gmv_generated'] / $coupon['total_discount'], 1) : null;
            }
            unset($coupon);
        }

        return [
            'total_redemptions' => in_array($dataStatus, ['unavailable', 'query_error'], true) ? null : $totalRedemptions,
            'total_discount_recorded' => in_array($dataStatus, ['unavailable', 'query_error'], true) ? null : $totalDiscountGiven,
            'total_gmv_generated' => in_array($dataStatus, ['unavailable', 'query_error'], true) ? null : $totalGmvGenerated,
            'effective_discount_pct' => !in_array($dataStatus, ['unavailable', 'query_error'], true) && $totalGmvGenerated > 0 ? round(($totalDiscountGiven / $totalGmvGenerated) * 100, 1) : null,
            'data_status' => $dataStatus,
            'coupons' => $coupons,
        ];
    }

    /**
     * 13. RETURNS & REFUNDS REPORT: Return Rate, Reasons, and Volume
     */
    public static function getReturnsReport(bool $includeAllRecords = false): array
    {
        $pdo = Database::getConnection();
        $returns = [];
        $totalReturns = 0;
        $totalRefundAmount = 0.0;
        $dataStatus = 'unavailable';

        $reasons = [
            'fabric_defect'       => ['label' => 'Fabric / Weaving Snag', 'count' => 0],
            'size_misfit'         => ['label' => 'Size Misfit',           'count' => 0],
            'color_variation'     => ['label' => 'Color Shade Difference','count' => 0],
            'wrong_item'          => ['label' => 'Wrong SKU Dispatched',  'count' => 0],
            'damaged_in_transit'  => ['label' => 'Damaged in Transit',    'count' => 0],
            'customer_cancelled'  => ['label' => 'Customer Change of Mind','count' => 0],
            'other'               => ['label' => 'Other / Not Recorded', 'count' => 0],
        ];

        $statusCounts = [
            'requested'        => 0,
            'approved'         => 0,
            'pickup_scheduled' => 0,
            'received'         => 0,
            'inspected'        => 0,
            'refunded'         => 0,
            'replaced'         => 0,
            'rejected'         => 0,
            'other'            => 0,
        ];

        if ($pdo !== null && !Database::isMockMode()) {
            try {
                $summary = $pdo->query('SELECT COUNT(*) AS total_returns, COALESCE(SUM(refund_amount), 0) AS total_refund_amount FROM order_returns')->fetch(\PDO::FETCH_ASSOC) ?: [];
                $totalReturns = (int)($summary['total_returns'] ?? 0);
                $totalRefundAmount = (float)($summary['total_refund_amount'] ?? 0);

                $reasonStmt = $pdo->query('SELECT reason, COUNT(*) AS case_count FROM order_returns GROUP BY reason');
                foreach ($reasonStmt->fetchAll(\PDO::FETCH_ASSOC) as $reasonRow) {
                    $reasonKey = (string)($reasonRow['reason'] ?? '');
                    $reasonBucket = isset($reasons[$reasonKey]) ? $reasonKey : 'other';
                    $reasons[$reasonBucket]['count'] += (int)$reasonRow['case_count'];
                }

                $statusStmt = $pdo->query('SELECT status, COUNT(*) AS case_count FROM order_returns GROUP BY status');
                foreach ($statusStmt->fetchAll(\PDO::FETCH_ASSOC) as $statusRow) {
                    $statusKey = (string)($statusRow['status'] ?? '');
                    $statusBucket = isset($statusCounts[$statusKey]) ? $statusKey : 'other';
                    $statusCounts[$statusBucket] += (int)$statusRow['case_count'];
                }

                $recordsSql = $includeAllRecords
                    ? 'SELECT * FROM order_returns ORDER BY id DESC'
                    : 'SELECT * FROM order_returns ORDER BY id DESC LIMIT 50';
                $recordsStmt = $pdo->query($recordsSql);
                $returns = $recordsStmt->fetchAll(\PDO::FETCH_ASSOC);
                $dataStatus = 'database';
            } catch (\Throwable $e) {
                error_log("ReportManager::getReturnsReport SQL fallback: " . $e->getMessage());
                $dataStatus = 'query_error';
            }
        }

        // Mock Fallback
        if (empty($returns) && $dataStatus !== 'query_error' && self::demoFallbackEnabled()) {
            $returns = [
                ['id' => 1, 'return_number' => 'RET-2026-001', 'order_number' => 'DTB-1001', 'customer_name' => 'Pooja Sharma', 'customer_phone' => '+91 98251 44520', 'return_type' => 'refund', 'reason' => 'fabric_defect', 'status' => 'refunded', 'items_count' => 1, 'refund_amount' => 2450.00, 'courier_partner' => 'Delhivery Express', 'created_at' => date('Y-m-d H:i:s', strtotime('-12 days'))],
                ['id' => 2, 'return_number' => 'RET-2026-002', 'order_number' => 'DTB-1002', 'customer_name' => 'Vandana Vastra Niketan', 'customer_phone' => '+91 94140 33219', 'return_type' => 'replacement', 'reason' => 'size_misfit', 'status' => 'replaced', 'items_count' => 2, 'refund_amount' => 3800.00, 'courier_partner' => 'BlueDart Air Cargo', 'created_at' => date('Y-m-d H:i:s', strtotime('-8 days'))],
                ['id' => 3, 'return_number' => 'RET-2026-003', 'order_number' => 'DTB-1003', 'customer_name' => 'Meera Patel', 'customer_phone' => '+91 98790 12345', 'return_type' => 'refund', 'reason' => 'color_variation', 'status' => 'inspected', 'items_count' => 1, 'refund_amount' => 1850.00, 'courier_partner' => 'Delhivery Express', 'created_at' => date('Y-m-d H:i:s', strtotime('-3 days'))],
                ['id' => 4, 'return_number' => 'RET-2026-004', 'order_number' => 'DTB-1004', 'customer_name' => 'Kavita Boutique', 'customer_phone' => '+91 98980 99887', 'return_type' => 'store_credit', 'reason' => 'damaged_in_transit', 'status' => 'approved', 'items_count' => 3, 'refund_amount' => 5600.00, 'courier_partner' => 'TCI Freight', 'created_at' => date('Y-m-d H:i:s', strtotime('-1 day'))],
            ];
            $totalReturns = 4;
            $totalRefundAmount = 13700.00;
            $reasons['fabric_defect']['count'] = 1;
            $reasons['size_misfit']['count'] = 1;
            $reasons['color_variation']['count'] = 1;
            $reasons['damaged_in_transit']['count'] = 1;
            $statusCounts['refunded'] = 1;
            $statusCounts['replaced'] = 1;
            $statusCounts['inspected'] = 1;
            $statusCounts['approved'] = 1;
            $dataStatus = 'demo';
        }

        return [
            'total_returns' => $totalReturns,
            'total_refund_amount' => $totalRefundAmount,
            'data_status' => $dataStatus,
            'reasons' => $reasons,
            'status_breakdown' => $statusCounts,
            'records' => $returns,
        ];
    }

    /**
     * Sanitize values for CSV injection safety (RFC-4180 / Excel formula protection)
     */
    public static function sanitizeCsvValue($val): string
    {
        $str = (string)$val;
        if ($str !== '' && preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $str)) {
            return "'" . $str;
        }
        return $str;
    }

    /**
     * Universal CSV Export Generator
     */
    public static function exportToCsv(string $reportType, string $dateRange = 'all', array $filters = []): void
    {
        $reportType = strtolower(trim($reportType));
        if (!self::checkExportPermission()) {
            header('HTTP/1.1 403 Forbidden');
            echo "Access Denied: You do not have permission to export reports.";
            exit;
        }

        $supportedReportTypes = ['sales', 'orders', 'revenue', 'pnl', 'products', 'categories', 'inventory', 'customers', 'roles', 'payments', 'shipping', 'coupons', 'returns'];
        if (!in_array(strtolower($reportType), $supportedReportTypes, true)) {
            http_response_code(400);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'error' => 'unsupported_report_type', 'message' => 'The requested report type is not available for export.']);
            exit;
        }

        $returnsExport = null;
        $paymentsExport = null;
        $shippingExport = null;
        $couponsExport = null;
        $categoriesExport = null;
        $revenueExport = null;
        $productsExport = null;
        $inventoryExport = null;
        $salesExport = null;
        $ordersExport = null;
        $customersExport = null;
        $rolesExport = null;
        if ($reportType === 'returns') {
            $returnsExport = self::getReturnsReport(true);
            if (($returnsExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Return records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'payments') {
            $paymentsExport = self::getPaymentsReport($dateRange);
            if (($paymentsExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Payment records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'shipping') {
            $shippingExport = self::getShippingReport($dateRange);
            if (($shippingExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Shipping records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'coupons') {
            $couponsExport = self::getCouponsReport();
            if (($couponsExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Coupon redemption records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'categories') {
            $categoriesExport = self::getCategoriesReport();
            if (($categoriesExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Category records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if (in_array($reportType, ['revenue', 'pnl'], true)) {
            $revenueExport = self::getRevenueReport($dateRange);
            if (($revenueExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Revenue records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'products') {
            $productsExport = self::getProductsPerformanceReport(0);
            if (($productsExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Product records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'inventory') {
            $inventoryExport = self::getInventoryReport();
            if (($inventoryExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Inventory records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'sales') {
            $salesExport = self::getSalesReport($dateRange, $filters['channel'] ?? 'all');
            if (($salesExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Sales records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'orders') {
            $ordersExport = self::getOrdersReport($dateRange, $filters['status'] ?? 'all');
            if (($ordersExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Order records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'customers') {
            $customersExport = self::getCustomersReport($filters['role'] ?? 'all', 0);
            if (($customersExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Customer records could not be loaded; no CSV was generated.']);
                exit;
            }
        }
        if ($reportType === 'roles') {
            $rolesExport = self::getRoleDistributionReport();
            if (($rolesExport['data_status'] ?? 'unavailable') !== 'database') {
                http_response_code(503);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['success' => false, 'error' => 'report_data_unavailable', 'message' => 'Role records could not be loaded; no CSV was generated.']);
                exit;
            }
        }

        $filename = "DT_Brand_Report_" . preg_replace('/[^a-zA-Z0-9_-]/', '_', $reportType) . "_" . date('Y_m_d_His') . ".csv";

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        // Output UTF-8 BOM for Excel compatibility
        fputs($out, "\xEF\xBB\xBF");

        switch ($reportType) {
            case 'sales':
                $rep = $salesExport ?? self::getSalesReport($dateRange, $filters['channel'] ?? 'all');
                fputcsv($out, ['Channel Code', 'Channel Name', 'Orders', 'Recorded Order Value (INR)', 'Average Order Value (INR)', 'Share (%)']);
                foreach ($rep['channels'] as $code => $c) {
                    fputcsv($out, [
                        self::sanitizeCsvValue($code),
                        self::sanitizeCsvValue($c['name']),
                        $c['count'],
                        number_format($c['revenue'], 2, '.', ''),
                        $c['aov'] === null ? 'N/A' : number_format($c['aov'], 2, '.', ''),
                        $c['share'] === null ? 'N/A' : $c['share'] . '%'
                    ]);
                }
                break;

            case 'orders':
                $rep = $ordersExport ?? self::getOrdersReport($dateRange, $filters['status'] ?? 'all');
                fputcsv($out, ['Status Code', 'Status Description', 'Orders Count', 'Share of Filtered Orders (%)']);
                foreach ($rep['funnel'] as $st => $item) {
                    $share = $rep['total_orders'] > 0 ? round(($item['count'] / $rep['total_orders']) * 100, 1) : null;
                    fputcsv($out, [
                        self::sanitizeCsvValue($st),
                        self::sanitizeCsvValue($item['label']),
                        $item['count'],
                        $share === null ? 'N/A' : $share . '%'
                    ]);
                }
                break;

            case 'revenue':
            case 'pnl':
                $rep = $revenueExport ?? self::getRevenueReport($dateRange);
                fputcsv($out, ['Financial Item', 'Percentage (%)', 'Amount (INR)', 'Notes']);
                fputcsv($out, [self::sanitizeCsvValue('Recorded Order Value'), $rep['gross_revenue'] === null ? 'N/A' : '100.0%', $rep['gross_revenue'] === null ? 'N/A' : number_format($rep['gross_revenue'], 2, '.', ''), self::sanitizeCsvValue('Non-cancelled saved order totals; payment collection and refund reconciliation are not implied')]);
                foreach ($rep['cogs_items'] as $ci) {
                    fputcsv($out, [
                        self::sanitizeCsvValue($ci['name']),
                        $ci['pct'] . '%',
                        number_format($ci['amount'], 2, '.', ''),
                        self::sanitizeCsvValue($ci['desc'])
                    ]);
                }
                fputcsv($out, [self::sanitizeCsvValue('TOTAL COGS'), '', $rep['total_cogs'] === null ? 'N/A' : number_format($rep['total_cogs'], 2, '.', ''), self::sanitizeCsvValue('Requires recorded purchase costs')]);
                fputcsv($out, [self::sanitizeCsvValue('GROSS PROFIT'), $rep['gross_margin_pct'] === null ? 'N/A' : $rep['gross_margin_pct'] . '%', $rep['gross_profit'] === null ? 'N/A' : number_format($rep['gross_profit'], 2, '.', ''), self::sanitizeCsvValue('Requires recorded purchase costs')]);
                $expenseNote = ($rep['data_mode'] ?? '') === 'demo'
                    ? 'Demo estimate'
                    : (($rep['expense_data_status'] ?? '') === 'unavailable' || ($rep['expense_data_status'] ?? '') === 'query_error'
                        ? 'Expense ledger unavailable'
                        : 'Recorded app ledger entries: ' . (int)($rep['operating_expense_count'] ?? 0));
                fputcsv($out, [self::sanitizeCsvValue('Operating & Warehouse Expenses'), 'N/A', $rep['operating_expenses'] === null ? 'N/A' : number_format($rep['operating_expenses'], 2, '.', ''), self::sanitizeCsvValue($expenseNote)]);
                fputcsv($out, [self::sanitizeCsvValue('NET RETAINED PROFIT'), $rep['net_margin_pct'] === null ? 'N/A' : $rep['net_margin_pct'] . '%', $rep['net_profit'] === null ? 'N/A' : number_format($rep['net_profit'], 2, '.', ''), self::sanitizeCsvValue('Requires cost and expense ledgers')]);
                fputcsv($out, [self::sanitizeCsvValue('GST amount recorded on orders'), 'N/A', number_format($rep['gst_provision'], 2, '.', ''), self::sanitizeCsvValue('Aggregated saved order GST; verify tax rates and filing treatment with accounting records')]);
                break;

            case 'products':
                $prods = $productsExport ?? self::getProductsPerformanceReport(0);
                fputcsv($out, ['Product ID', 'SKU', 'Title', 'Category', 'Listed Unit Price (INR)', 'Cost Price (INR)', 'Margin (%)', 'Stock', 'Lifetime Units Sold', 'Recorded Order Item Total (INR)', 'Lifetime Volume Band']);
                foreach ($prods['products'] as $p) {
                    fputcsv($out, [
                        $p['id'],
                        self::sanitizeCsvValue($p['sku']),
                        self::sanitizeCsvValue($p['title']),
                        self::sanitizeCsvValue($p['category']),
                        number_format($p['price'], 2, '.', ''),
                        $p['cost_price'] === null ? 'N/A' : number_format($p['cost_price'], 2, '.', ''),
                        $p['margin_pct'] === null ? 'N/A' : $p['margin_pct'] . '%',
                        $p['stock'],
                        $p['units_sold'],
                        number_format($p['total_gmv'], 2, '.', ''),
                        self::sanitizeCsvValue($p['velocity'])
                    ]);
                }
                break;

            case 'categories':
                $cats = $categoriesExport ?? self::getCategoriesReport();
                fputcsv($out, ['Category Name', 'Products', 'Units Sold', 'Recorded Order Item Total (INR)', 'Average Listed Price (INR)', 'Item Total Share (%)']);
                foreach ($cats['categories'] as $c) {
                    fputcsv($out, [
                        self::sanitizeCsvValue($c['name']),
                        $c['products_count'],
                        $c['units_sold'],
                        number_format($c['gmv'], 2, '.', ''),
                        number_format($c['avg_price'], 2, '.', ''),
                        $c['share_pct'] === null ? 'N/A' : $c['share_pct'] . '%'
                    ]);
                }
                break;

            case 'inventory':
                $inv = $inventoryExport ?? self::getInventoryReport();
                fputcsv($out, ['Product ID', 'SKU', 'Title', 'Category', 'Recorded Stock Units', 'Current Unit Cost (INR)', 'Listed Unit Price (INR)', 'Current Stock Cost Value (INR)', 'Listed Price Estimate (INR)', 'Status']);
                foreach ($inv['ledger'] as $row) {
                    fputcsv($out, [
                        $row['id'],
                        self::sanitizeCsvValue($row['sku']),
                        self::sanitizeCsvValue($row['title']),
                        self::sanitizeCsvValue($row['category']),
                        $row['stock'],
                        $row['cost_price'] === null ? 'N/A' : number_format($row['cost_price'], 2, '.', ''),
                        number_format($row['retail_price'], 2, '.', ''),
                        $row['total_cost_value'] === null ? 'N/A' : number_format($row['total_cost_value'], 2, '.', ''),
                        number_format($row['total_retail_value'], 2, '.', ''),
                        self::sanitizeCsvValue($row['status'])
                    ]);
                }
                break;

            case 'customers':
                $cust = $customersExport ?? self::getCustomersReport($filters['role'] ?? 'all', 0);
                fputcsv($out, ['Customer ID', 'Name', 'Company / Firm', 'Phone', 'Email', 'Role', 'City', 'State', 'Non-cancelled Orders', 'Recorded Order Total (INR)', 'Last Order Date']);
                foreach ($cust['customers'] as $c) {
                    fputcsv($out, [
                        $c['id'],
                        self::sanitizeCsvValue($c['name']),
                        self::sanitizeCsvValue($c['company_name']),
                        self::sanitizeCsvValue($c['phone']),
                        self::sanitizeCsvValue($c['email']),
                        self::sanitizeCsvValue($c['role']),
                        self::sanitizeCsvValue($c['city']),
                        self::sanitizeCsvValue($c['state']),
                        $c['order_count'],
                        number_format($c['total_spent'], 2, '.', ''),
                        self::sanitizeCsvValue($c['last_order_date'])
                    ]);
                }
                break;

            case 'roles':
                $roles = $rolesExport ?? self::getRoleDistributionReport();
                fputcsv($out, ['Role Code', 'Role Name', 'User Accounts', 'Orders Count', 'Total Revenue (INR)', 'AOV (INR)']);
                foreach ($roles['roles'] as $code => $r) {
                    fputcsv($out, [
                        self::sanitizeCsvValue($code),
                        self::sanitizeCsvValue($r['name']),
                        $r['users_count'],
                        $r['orders_count'],
                        number_format($r['revenue'], 2, '.', ''),
                        $r['aov'] === null ? 'N/A' : number_format($r['aov'], 2, '.', '')
                    ]);
                }
                break;

            case 'payments':
                $pay = $paymentsExport ?? self::getPaymentsReport($dateRange);
                fputcsv($out, ['Payment Method Code', 'Payment Method Name', 'Paid Orders', 'Paid Order Amount (INR)', 'Demo Estimated Gateway Fee (INR)', 'Share of Paid Order Amount (%)']);
                foreach ($pay['gateways'] as $id => $g) {
                    fputcsv($out, [
                        self::sanitizeCsvValue($id),
                        self::sanitizeCsvValue($g['name']),
                        $g['count'],
                        number_format($g['amount'], 2, '.', ''),
                        $g['demo_fee_estimate'] === null ? 'N/A' : number_format($g['demo_fee_estimate'], 2, '.', ''),
                        $g['share_pct'] === null ? 'N/A' : $g['share_pct'] . '%'
                    ]);
                }
                break;

            case 'shipping':
                $ship = $shippingExport ?? self::getShippingReport($dateRange);
                fputcsv($out, ['Carrier Code', 'Carrier Name', 'Orders with Carrier Assigned', 'Orders with Delivered Status', 'Orders with Returned Status', 'Recorded Shipping Fee (INR)']);
                foreach ($ship['carriers'] as $code => $c) {
                    fputcsv($out, [
                        self::sanitizeCsvValue($code),
                        self::sanitizeCsvValue($c['name']),
                        $c['orders'],
                        $c['delivered'],
                        $c['returned'],
                        number_format($c['cost'], 2, '.', '')
                    ]);
                }
                break;

            case 'coupons':
                $coup = $couponsExport ?? self::getCouponsReport();
                fputcsv($out, ['Coupon Code', 'Campaign Title', 'Type', 'Value', 'Recorded Redemptions', 'Recorded Discount (INR)', 'Attributed Order Subtotal (INR)', 'Status', 'Attributed Subtotal / Recorded Discount']);
                foreach ($coup['coupons'] as $c) {
                    fputcsv($out, [
                        self::sanitizeCsvValue($c['code']),
                        self::sanitizeCsvValue($c['title']),
                        self::sanitizeCsvValue($c['type']),
                        $c['value'],
                        $c['used_count'],
                        number_format($c['total_discount'], 2, '.', ''),
                        number_format($c['attributed_order_subtotal'] ?? $c['gmv_generated'], 2, '.', ''),
                        self::sanitizeCsvValue($c['status']),
                        $c['subtotal_discount_ratio'] === null ? 'N/A' : $c['subtotal_discount_ratio'] . 'x'
                    ]);
                }
                break;

            case 'returns':
                $ret = $returnsExport ?? self::getReturnsReport(true);
                fputcsv($out, ['Return Number', 'Order Number', 'Customer Name', 'Phone', 'Return Type', 'Reason', 'Status', 'Items Qty', 'Recorded Return Amount (INR)', 'Courier Partner', 'Date']);
                foreach ($ret['records'] as $r) {
                    fputcsv($out, [
                        self::sanitizeCsvValue($r['return_number']),
                        self::sanitizeCsvValue($r['order_number']),
                        self::sanitizeCsvValue($r['customer_name']),
                        self::sanitizeCsvValue($r['customer_phone']),
                        self::sanitizeCsvValue($r['return_type']),
                        self::sanitizeCsvValue($r['reason']),
                        self::sanitizeCsvValue($r['status']),
                        $r['items_count'],
                        number_format((float)$r['refund_amount'], 2, '.', ''),
                        self::sanitizeCsvValue($r['courier_partner']),
                        self::sanitizeCsvValue($r['created_at'])
                    ]);
                }
                break;

            default:
                fputcsv($out, ['Error', 'Unsupported report type: ' . $reportType]);
                break;
        }

        fclose($out);
        exit;
    }

    /** Download the generated CSV with content that spreadsheet applications can open. */
    public static function exportToExcel(string $reportType, string $dateRange = 'all', array $filters = []): void
    {
        if (!self::checkExportPermission()) {
            header('HTTP/1.1 403 Forbidden');
            echo "Access Denied: You do not have permission to export reports.";
            exit;
        }

        self::exportToCsv($reportType, $dateRange, $filters);
    }
}
