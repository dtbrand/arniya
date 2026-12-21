<?php
/**
 * api/reports.php — DT Brand's & Jai Hanuman Tex Reports & Analytics REST API
 * Section 33: Reports / Analytics & Export Suite
 */

require_once __DIR__ . '/cors.php';
cors_json();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET') {
    http_response_code(405);
    header('Allow: GET, OPTIONS');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Reports are read-only; use GET for reports and exports.']);
    exit;
}

require_once __DIR__ . '/_guard.php';
dt_api_require_admin('access financial and sales reports');

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/../src/ReportManager.php';
use DTBrand\AuditManager;
use DTBrand\Database;
use DTBrand\ReportManager;

$rawAction = $_GET['action'] ?? $_POST['action'] ?? 'stats';
if (!is_string($rawAction)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
    exit;
}
$action = strtolower(trim($rawAction));
$rawRange = $_GET['range'] ?? ($_POST['range'] ?? 'all');
$rawFormat = $_GET['format'] ?? 'json';
$rawQueryFields = [
    'type' => $_GET['type'] ?? 'sales', 'channel' => $_GET['channel'] ?? 'all',
    'status' => $_GET['status'] ?? 'all', 'role' => $_GET['role'] ?? 'all',
];
$invalidReportField = null;
if (!is_string($rawRange) || strlen($rawRange) > 20) $invalidReportField = 'range';
elseif (!is_string($rawFormat) || strlen($rawFormat) > 10) $invalidReportField = 'format';
else {
    foreach ($rawQueryFields as $field => $value) {
        if (!is_string($value) || strlen($value) > 40) {
            $invalidReportField = $field;
            break;
        }
    }
}
if ($invalidReportField === null && isset($_GET['limit'])) {
    $rawLimit = $_GET['limit'];
    if (!(is_int($rawLimit) && $rawLimit >= 0) && !(is_string($rawLimit) && preg_match('/^[0-9]{1,10}$/D', $rawLimit))) {
        $invalidReportField = 'limit';
    }
}
if ($invalidReportField !== null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $invalidReportField, 'message' => 'Report filter has an invalid format.']);
    exit;
}
$range = trim($rawRange);
$format = strtolower(trim($rawFormat));
$supportedRanges = ['all', 'today', 'yesterday', '7d', '30d', 'mtd', 'last_month', 'ytd'];

if (!in_array($range, $supportedRanges, true)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'invalid_date_range', 'message' => 'Choose a supported report date range.']);
    exit;
}

/** Reject unsupported filters before a manager can treat them as an omitted filter. */
$validateReportFilter = static function (string $field, string $value, array $allowed): void {
    $normalized = strtolower(trim($value));
    if (!in_array($normalized, $allowed, true)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error' => 'invalid_report_filter',
            'field' => $field,
            'message' => 'Choose a supported report filter.',
        ]);
        exit;
    }
    $_GET[$field] = $normalized;
};

$reportFilterAllowlist = match ($action) {
    'sales' => ['channel' => ['all', 'wholesale', 'retailer', 'reseller', 'retail', 'other']],
    'orders' => ['status' => ['all', 'new', 'processing', 'packed', 'shipped', 'delivered', 'cancelled', 'returned']],
    'customers' => ['role' => ['all', 'wholesaler', 'retailer', 'reseller', 'customer']],
    'role_detail' => ['role' => ['retailer', 'reseller', 'wholesaler']],
    default => [],
};
foreach ($reportFilterAllowlist as $field => $allowedValues) {
    if (isset($_GET[$field])) {
        $validateReportFilter($field, $_GET[$field], $allowedValues);
    }
}

// Handle Export Action
if ($action === 'export') {
    $type = isset($_GET['type']) ? strtolower(trim($_GET['type'])) : 'sales';
    $exportFormat = isset($_GET['format']) ? strtolower(trim($_GET['format'])) : 'csv';
    $supportedTypes = ['sales', 'orders', 'revenue', 'pnl', 'products', 'categories', 'inventory', 'customers', 'roles', 'payments', 'shipping', 'coupons', 'returns'];
    if (!in_array($exportFormat, ['csv', 'excel'], true)
        || !in_array($type, $supportedTypes, true)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_export_options', 'message' => 'Choose a supported report, date range, and CSV format.']);
        exit;
    }
    $exportFilterAllowlist = match ($type) {
        'sales' => ['channel' => ['all', 'wholesale', 'retailer', 'reseller', 'retail', 'other']],
        'orders' => ['status' => ['all', 'new', 'processing', 'packed', 'shipped', 'delivered', 'cancelled', 'returned']],
        'customers' => ['role' => ['all', 'wholesaler', 'retailer', 'reseller', 'customer']],
        default => [],
    };
    foreach ($exportFilterAllowlist as $field => $allowedValues) {
        if (isset($_GET[$field])) {
            $validateReportFilter($field, $_GET[$field], $allowedValues);
        }
    }
    $channel = isset($_GET['channel']) ? trim($_GET['channel']) : 'all';
    $status = isset($_GET['status']) ? trim($_GET['status']) : 'all';
    $role = isset($_GET['role']) ? trim($_GET['role']) : 'all';

    $filters = ['channel' => $channel, 'status' => $status, 'role' => $role];

    // Report files may contain customer, payment, order, or revenue data.
    // Record only safe export metadata, never filter values or report rows.
    $audit = AuditManager::getInstance();
    $pdo = Database::getConnection();
    if (!$audit->isAvailable() || $pdo === null) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'audit_unavailable', 'message' => 'Report export was stopped because audit storage is unavailable.']);
        exit;
    }
    $auditAction = 'report_export_requested';
    $auditId = $audit->log([
        'action' => $auditAction,
        'entity_type' => 'export',
        'entity_id' => $type,
        'new_values' => [
            'format' => $exportFormat,
            'date_range' => $range,
            'filter_count' => count(array_filter($filters, static fn($value): bool => $value !== '' && $value !== 'all')),
        ],
        'details' => 'Authorized report export requested; payload contents are not copied into the audit ledger.',
    ]);
    $auditCheck = $auditId > 0 ? $pdo->prepare("SELECT id FROM audit_logs WHERE id = ? AND action = ? AND entity_type = 'export' AND entity_id = ? LIMIT 1") : false;
    if ($auditCheck === false) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'audit_write_failed', 'message' => 'Report export was stopped because its audit event could not be saved.']);
        exit;
    }
    $auditCheck->execute([$auditId, $auditAction, $type]);
    if ($auditCheck->fetchColumn() === false) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'audit_confirmation_failed', 'message' => 'Report export was stopped because its audit event could not be confirmed.']);
        exit;
    }

    if ($exportFormat === 'excel') {
        ReportManager::exportToExcel($type, $range, $filters);
    } else {
        ReportManager::exportToCsv($type, $range, $filters);
    }
    exit;
}

// JSON API Response
header('Content-Type: application/json; charset=utf-8');

function dt_reports_respond(string $action, array $data): void
{
    $status = $data['data_status'] ?? null;
    if (in_array($status, ['unavailable', 'query_error'], true)) {
        http_response_code(503);
        echo json_encode([
            'success' => false,
            'action' => $action,
            'error' => 'report_data_unavailable',
            'data_status' => $status,
            'message' => 'Report data could not be loaded; zero values must not be treated as an empty result.',
        ]);
        return;
    }

    echo json_encode(['success' => true, 'action' => $action, 'data' => $data]);
}

try {
    switch ($action) {
        case 'stats':
        case 'summary':
            $data = ReportManager::getSummaryKpis($range);
            dt_reports_respond($action, $data);
            break;

        case 'sales':
            $channel = isset($_GET['channel']) ? trim($_GET['channel']) : 'all';
            $data = ReportManager::getSalesReport($range, $channel);
            dt_reports_respond($action, $data);
            break;

        case 'orders':
            $status = isset($_GET['status']) ? trim($_GET['status']) : 'all';
            $data = ReportManager::getOrdersReport($range, $status);
            dt_reports_respond($action, $data);
            break;

        case 'revenue':
        case 'pnl':
            $data = ReportManager::getRevenueReport($range);
            dt_reports_respond($action, $data);
            break;

        case 'products':
            $limit = isset($_GET['limit']) ? max(1, min(500, (int)$_GET['limit'])) : 50;
            $data = ReportManager::getProductsPerformanceReport($limit);
            dt_reports_respond($action, $data);
            break;

        case 'categories':
            $data = ReportManager::getCategoriesReport();
            dt_reports_respond($action, $data);
            break;

        case 'inventory':
            $data = ReportManager::getInventoryReport();
            dt_reports_respond($action, $data);
            break;

        case 'customers':
            $role = isset($_GET['role']) ? trim($_GET['role']) : 'all';
            $data = ReportManager::getCustomersReport($role);
            dt_reports_respond($action, $data);
            break;

        case 'roles':
            $data = ReportManager::getRoleDistributionReport();
            dt_reports_respond($action, $data);
            break;

        case 'role_detail':
            $role = isset($_GET['role']) ? trim($_GET['role']) : 'retailer';
            $data = ReportManager::getRoleSpecificReport($role);
            dt_reports_respond($action, $data);
            break;

        case 'payments':
            $data = ReportManager::getPaymentsReport($range);
            dt_reports_respond($action, $data);
            break;

        case 'shipping':
            $data = ReportManager::getShippingReport($range);
            dt_reports_respond($action, $data);
            break;

        case 'coupons':
            $data = ReportManager::getCouponsReport();
            dt_reports_respond($action, $data);
            break;

        case 'returns':
            $data = ReportManager::getReturnsReport();
            dt_reports_respond($action, $data);
            break;

        default:
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'Invalid action requested: ' . htmlspecialchars($action),
                'available_actions' => [
                    'stats', 'sales', 'orders', 'revenue', 'products', 'categories',
                    'inventory', 'customers', 'roles', 'role_detail', 'payments',
                    'shipping', 'coupons', 'returns', 'export'
                ]
            ]);
            break;
    }
} catch (\Throwable $e) {
    error_log('Reports API failure: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'internal_error',
        'message' => 'The report request could not be completed.'
    ]);
}
