<?php
declare(strict_types=1);

require_once __DIR__ . '/cors.php';
cors_json();

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to read expenses and POST to record or reverse them.']);
    exit;
}

require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/OperatingExpenseManager.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Auth;
use DTBrand\OperatingExpenseManager;

Auth::initSession();
$payload = $_POST;
if ($method === 'POST') {
    $contentType = strtolower(trim(explode(';', (string)($_SERVER['CONTENT_TYPE'] ?? ''), 2)[0]));
    if ($contentType === 'application/json' || str_ends_with($contentType, '+json')) {
        $rawBody = file_get_contents('php://input', false, null, 0, 1048577);
        if (!is_string($rawBody) || strlen($rawBody) > 1048576) {
            http_response_code(413);
            echo json_encode(['success' => false, 'error' => 'request_too_large', 'message' => 'Expense JSON requests are limited to 1 MB.']);
            exit;
        }
        $decoded = json_decode($rawBody, true);
        if (!is_array($decoded)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_json', 'message' => 'Expense request body must be a JSON object.']);
            exit;
        }
        $payload = array_merge($payload, $decoded);
    }
}
$rawAction = $method === 'GET' ? ($_GET['action'] ?? 'list') : ($payload['action'] ?? '');
if (!is_string($rawAction) || strlen($rawAction) > 20) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Expense action must be bounded plain text.']);
    exit;
}
$action = strtolower(trim($rawAction));
$allowed = $method === 'GET' ? ['list', 'export'] : ['create', 'reverse'];
if (!in_array($action, $allowed, true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Expense action is not supported for this method.']);
    exit;
}

dt_api_require_admin('manage expenses', 'reports');

if ($method === 'GET') {
    if ($action === 'export') {
        dt_api_require_admin('export', 'reports');
    }

    $filters = [];
    foreach (['from_date', 'to_date', 'category', 'search'] as $field) {
        if (!isset($_GET[$field])) continue;
        if (!is_string($_GET[$field]) || strlen($_GET[$field]) > ($field === 'search' ? 120 : 40)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_filter', 'field' => $field, 'message' => 'Expense filter has an invalid format.']);
            exit;
        }
        $filters[$field] = trim($_GET[$field]);
    }
    if (($filters['from_date'] ?? '') !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $filters['from_date'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_filter', 'field' => 'from_date', 'message' => 'Use a valid YYYY-MM-DD start date.']);
        exit;
    }
    foreach (['from_date', 'to_date'] as $dateField) {
        if (($filters[$dateField] ?? '') === '') continue;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $filters[$dateField]);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if ($date === false || $date->format('Y-m-d') !== $filters[$dateField]
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_filter', 'field' => $dateField, 'message' => 'Choose a real calendar date in YYYY-MM-DD format.']);
            exit;
        }
    }
    if (($filters['to_date'] ?? '') !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $filters['to_date'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_filter', 'field' => 'to_date', 'message' => 'Use a valid YYYY-MM-DD end date.']);
        exit;
    }
    if (($filters['from_date'] ?? '') !== '' && ($filters['to_date'] ?? '') !== '' && $filters['from_date'] > $filters['to_date']) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_filter', 'message' => 'The start date must not be after the end date.']);
        exit;
    }
    if (($filters['category'] ?? '') !== '' && !isset(OperatingExpenseManager::CATEGORIES[$filters['category']])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_filter', 'field' => 'category', 'message' => 'Choose a supported expense category.']);
        exit;
    }

    if ($action === 'export') {
        $result = OperatingExpenseManager::getEntries($filters, 1000, 0);
        if (!$result['success']) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => $result['message']]);
            exit;
        }
        if (($result['total'] ?? 0) > count($result['entries'] ?? [])) {
            http_response_code(413);
            echo json_encode(['success' => false, 'error' => 'export_too_large', 'message' => 'Narrow the date or category filters to export at most 1,000 ledger rows.']);
            exit;
        }
        $sanitize = static function ($value): string {
            $text = (string)$value;
            return preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $text) ? "'" . $text : $text;
        };
        $stream = fopen('php://temp/maxmemory:1048576', 'w+');
        if ($stream === false) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'export_unavailable', 'message' => 'Expense export could not be prepared.']);
            exit;
        }
        fputs($stream, "\xEF\xBB\xBF");
        fputcsv($stream, ['Entry ID', 'Type', 'Date', 'Category', 'Signed Amount (INR)', 'Description', 'Vendor', 'Reference', 'Reverses Entry ID', 'Created At']);
        foreach ($result['entries'] as $entry) {
            fputcsv($stream, [
                (int)$entry['id'], $sanitize($entry['entry_type']), $sanitize($entry['incurred_on']),
                $sanitize(OperatingExpenseManager::CATEGORIES[$entry['category']] ?? $entry['category']),
                number_format((float)$entry['amount_signed'], 2, '.', ''), $sanitize($entry['description']),
                $sanitize($entry['vendor'] ?? ''), $sanitize($entry['reference_text'] ?? ''),
                $entry['reverses_entry_id'] === null ? '' : (int)$entry['reverses_entry_id'], $sanitize($entry['created_at']),
            ]);
        }
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="DT_Brands_Operating_Expenses.csv"');
        rewind($stream);
        fpassthru($stream);
        fclose($stream);
        exit;
    }

    $rawPage = $_GET['page'] ?? '1';
    if (!(is_string($rawPage) && preg_match('/^[1-9][0-9]{0,4}$/D', $rawPage)) || (int)$rawPage > 33334) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_page', 'message' => 'Expense page must be a positive integer.']);
        exit;
    }
    $perPage = 30;
    $result = OperatingExpenseManager::getEntries($filters, $perPage, ((int)$rawPage - 1) * $perPage);
    if (!$result['success']) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => $result['message']]);
        exit;
    }
    echo json_encode(['success' => true] + $result + ['page' => (int)$rawPage, 'per_page' => $perPage]);
    exit;
}

dt_api_require_csrf($payload['csrf_token'] ?? null, $payload);
$actor = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
$actorId = (int)($actor['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
if ($action === 'create') {
    foreach (['amount', 'category', 'description', 'incurred_on', 'idempotency_key'] as $field) {
        if (!isset($payload[$field]) || (!is_string($payload[$field]) && !is_int($payload[$field]) && !is_float($payload[$field]))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Expense fields must use plain text or numeric values.']);
            exit;
        }
    }
    foreach (['vendor' => 120, 'reference_text' => 100] as $field => $maxLength) {
        if (isset($payload[$field]) && (!is_string($payload[$field]) || strlen($payload[$field]) > $maxLength)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Expense text field is invalid or too long.']);
            exit;
        }
    }
    $result = OperatingExpenseManager::recordExpense(
        (string)$payload['amount'], (string)$payload['category'], (string)$payload['description'],
        (string)$payload['incurred_on'], (string)($payload['vendor'] ?? ''), (string)($payload['reference_text'] ?? ''),
        (string)$payload['idempotency_key'], $actorId
    );
} else {
    $rawId = $payload['entry_id'] ?? null;
    $reason = $payload['reason'] ?? null;
    $key = $payload['idempotency_key'] ?? null;
    if (!(is_int($rawId) || (is_string($rawId) && preg_match('/^[1-9][0-9]{0,18}$/D', $rawId)))
        || !is_string($reason) || !is_string($key)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_reversal', 'message' => 'Reversal fields have an invalid format.']);
        exit;
    }
    $result = OperatingExpenseManager::reverseExpense((int)$rawId, $reason, $key, $actorId);
}

if (!$result['success']) {
    $status = match ($result['error'] ?? '') {
        'invalid_expense', 'invalid_reversal' => 400,
        'not_found' => 404,
        'idempotency_conflict', 'already_reversed' => 409,
        default => 503,
    };
    http_response_code($status);
}
echo json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
