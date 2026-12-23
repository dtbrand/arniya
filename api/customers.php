<?php
/**
 * api/customers.php — Customer, Partner, Wholesale & Reseller Identity API
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/CustomerManager.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\CustomerManager;
use DTBrand\Database;
use DTBrand\AuditManager;
use DTBrand\PhoneNumber;

$requestMethod = strtoupper((string)$method);
$rawInput = '';
$jsonData = [];
$requestData = $_POST;
if (!in_array($requestMethod, ['GET', 'HEAD'], true)) {
    $rawInput = (string)file_get_contents('php://input');
    $decodedInput = json_decode($rawInput, true);
    if (is_array($decodedInput)) {
        $jsonData = $decodedInput;
        $requestData = array_merge($_POST, $decodedInput);
    }
}
$rawRequestedAction = $requestData['action'] ?? ($_GET['action'] ?? (in_array($requestMethod, ['GET', 'HEAD'], true) ? 'list' : ($requestMethod === 'DELETE' ? 'delete' : 'create')));
if (!is_string($rawRequestedAction) || strlen($rawRequestedAction) > 30) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Customer action must be bounded plain text.']);
    exit;
}
$requestedAction = trim($rawRequestedAction);
$allowedActions = in_array($requestMethod, ['GET', 'HEAD'], true)
    ? ['list', 'credit_receipts', 'balance_adjustments']
    : ($requestMethod === 'DELETE' ? ['delete'] : ($requestMethod === 'POST'
        ? ['create', 'update', 'delete', 'update_status', 'update_type', 'update_kyc_status', 'update_credit', 'record_credit_receipt', 'adjust_balance', 'log_export']
        : []));
if (!in_array($requestedAction, $allowedActions, true)) {
    http_response_code($allowedActions === [] ? 405 : 400);
    echo json_encode(['success' => false, 'error' => $allowedActions === [] ? 'method_not_allowed' : 'invalid_action', 'message' => 'Customer action is not supported for this method.']);
    exit;
}
if (!in_array($requestMethod, ['GET', 'HEAD'], true)) {
    foreach (['id'] as $field) {
        $value = $requestData[$field] ?? ($_GET[$field] ?? null);
        if ($value === null || $value === '') continue;
        if (!(is_int($value) && $value >= 0 && $value <= 9999999999) && !(is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value))) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_id', 'field' => $field, 'message' => 'Customer ID must be a non-negative integer.']);
            exit;
        }
    }
    $customerTextLimits = [
        'name' => 150, 'first_name' => 100, 'last_name' => 100, 'phone' => 30, 'email' => 254,
        'business_name' => 150, 'company_name' => 150, 'gstin' => 20, 'gst_number' => 20,
        'pan' => 20, 'type' => 30, 'tier' => 80, 'city' => 100, 'state' => 100,
        'status' => 20, 'kyc_status' => 20, 'review_note' => 500, 'address' => 255,
        'address_line1' => 255, 'landmark' => 255, 'address_line2' => 255,
        'postal_code' => 20, 'pincode' => 20, 'password' => 1024, 'format' => 20, 'scope' => 30,
        'receipt_id' => 64, 'payment_method' => 24, 'reference' => 100, 'receipt_note' => 500,
        'adjustment_id' => 64, 'adjustment_reason' => 500, 'adjustment_reference' => 100,
    ];
    foreach ($customerTextLimits as $field => $maxLength) {
        if (!array_key_exists($field, $requestData)) continue;
        if (!is_string($requestData[$field]) || strlen($requestData[$field]) > $maxLength) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Customer field must be bounded plain text.']);
            exit;
        }
    }
    if (array_key_exists('phone', $requestData) && PhoneNumber::normalizeIndianMobile($requestData['phone']) === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_phone', 'field' => 'phone', 'message' => 'Enter a valid 10-digit Indian mobile number.']);
        exit;
    }
    foreach (['credit_limit' => 9999999999.99, 'commission_rate' => 100.0, 'amount' => 9999999999.99] as $field => $maxValue) {
        if (!array_key_exists($field, $requestData)) continue;
        $value = $requestData[$field];
        if (!(is_int($value) || is_float($value) || (is_string($value) && preg_match('/^[0-9]{1,10}(?:\\.[0-9]{1,2})?$/D', $value)))
            || !is_finite((float)$value) || (float)$value < 0 || (float)$value > $maxValue
            || round((float)$value, 2) !== (float)$value) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_amount', 'field' => $field, 'message' => 'Customer financial values must fit their column range and use at most two decimal places.']);
            exit;
        }
    }
}
$readCustomerId = 0;
$readCustomerType = '';
$readCustomerSearch = '';
if (in_array($requestMethod, ['GET', 'HEAD'], true)) {
    $rawCustomerId = $_GET['id'] ?? null;
    $rawCustomerType = $_GET['type'] ?? '';
    $rawCustomerSearch = $_GET['search'] ?? '';
    $validCustomerId = $rawCustomerId === null
        || (is_int($rawCustomerId) && $rawCustomerId >= 0)
        || (is_string($rawCustomerId) && preg_match('/^[0-9]{1,10}$/D', $rawCustomerId));
    if (!$validCustomerId || !is_string($rawCustomerType) || strlen($rawCustomerType) > 40
        || !is_string($rawCustomerSearch) || strlen($rawCustomerSearch) > 120) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_query', 'message' => 'Customer ID, type, or search has an invalid format.']);
        exit;
    }
    $readCustomerId = $rawCustomerId !== null ? (int)$rawCustomerId : 0;
    $readCustomerType = trim($rawCustomerType);
    $readCustomerSearch = trim($rawCustomerSearch);
    $rawAdjustmentId = $_GET['adjustment_id'] ?? '';
    if ($requestedAction === 'balance_adjustments' && $rawAdjustmentId !== ''
        && (!is_string($rawAdjustmentId) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,63}$/D', $rawAdjustmentId))) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_adjustment_id', 'message' => 'Adjustment ID has an invalid format.']);
        exit;
    }
}
$adminIntent = match ($requestedAction) {
    'create' => 'create customers',
    'delete' => 'delete customers',
    'update', 'update_status', 'update_type', 'update_kyc_status', 'update_credit', 'record_credit_receipt' => 'edit customers',
    'adjust_balance' => 'adjust balance',
    'log_export' => 'export customers',
    default => in_array($requestMethod, ['GET', 'HEAD'], true) ? 'view customers' : 'edit customers',
};

// Admin-only in full. Every action here touches customer records — names,
// phone numbers, GSTINs, credit limits and outstanding balances — so even the
// read side is privileged. This endpoint previously had no authentication at
// all: anyone who knew the URL could list the entire customer book or edit and
// delete records. Customers manage their own profile through /api/auth.php,
// which scopes every change to their own session.
dt_api_require_admin($adminIntent);
if (!in_array($requestMethod, ['GET', 'HEAD'], true)) {
    dt_api_require_csrf();
}

$persistCustomerAudit = static function (\PDO $pdo, AuditManager $audit, string $action, int $customerId, ?array $oldValues, ?array $newValues, string $details): bool {
    $logId = $audit->log([
        'action' => $action,
        'entity_type' => 'customer',
        'entity_id' => (string)$customerId,
        'old_values' => $oldValues,
        'new_values' => $newValues,
        'details' => $details,
    ]);
    if ($logId <= 0) return false;
    $check = $pdo->prepare("SELECT id FROM audit_logs WHERE id = ? AND action = ? AND entity_type = 'customer' AND entity_id = ? LIMIT 1");
    $check->execute([$logId, $action, (string)$customerId]);
    return $check->fetchColumn() !== false;
};
$customerAuditSnapshot = static function (array $customer): array {
    $snapshot = [];
    foreach (['type', 'requested_trade_type', 'tier', 'status', 'credit_limit', 'outstanding_balance', 'commission_rate'] as $field) {
        if (array_key_exists($field, $customer)) $snapshot[$field] = $customer[$field];
    }
    return $snapshot;
};
$runAuditedCustomerMutation = static function (int $customerId, string $auditAction, callable $mutator, callable $snapshot, string $failureMessage, int $failureStatus = 400) use ($persistCustomerAudit): array {
    $audit = AuditManager::getInstance();
    $pdo = Database::getConnection();
    if (!$audit->isAvailable() || $pdo === null || Database::isMockMode()) {
        return ['success' => false, 'status' => 503, 'message' => 'Audit storage is unavailable. The customer record was not changed.'];
    }
    $before = CustomerManager::getById($customerId);
    if (!$before) return ['success' => false, 'status' => 404, 'message' => 'Customer not found.'];

    $ownsTransaction = !$pdo->inTransaction();
    try {
        if ($ownsTransaction) $pdo->beginTransaction();
        if (!$mutator()) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            return ['success' => false, 'status' => $failureStatus, 'message' => $failureMessage];
        }
        $after = CustomerManager::getById($customerId);
        if (!$after || !$persistCustomerAudit($pdo, $audit, $auditAction, $customerId, $snapshot($before), $snapshot($after), 'Customer financial or account-classification setting changed through the admin customer API.')) {
            throw new \RuntimeException('Customer field update audit could not be confirmed.');
        }
        if ($ownsTransaction) $pdo->commit();
        return ['success' => true, 'customer' => $after];
    } catch (\Throwable $e) {
        if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
        error_log('Customer mutation and audit failed: ' . $e->getMessage());
        return ['success' => false, 'status' => 503, 'message' => 'The customer change could not be saved with its audit record. No change was committed.'];
    }
};

try {
    $method = $requestMethod;

    // ── 1. WRITE ACTIONS (POST / PUT / DELETE) ──
    if ($method === 'POST' || $method === 'PUT' || $method === 'DELETE') {
        $data = $requestData;

        $action = trim($rawRequestedAction);
        $targetId = (int)($data['id'] ?? ($_GET['id'] ?? 0));

        if ($action === 'log_export') {
            $format = strtolower(trim((string)($data['format'] ?? '')));
            $scope = strtolower(trim((string)($data['scope'] ?? '')));
            $rowCount = filter_var($data['row_count'] ?? null, FILTER_VALIDATE_INT);
            $fieldCount = filter_var($data['field_count'] ?? null, FILTER_VALIDATE_INT);
            $validScopes = ['all', 'vip', 'frequent', 'gujarat', 'wholesale', 'reseller', 'retailer', 'retail', 'active', 'pending', 'dormant'];
            if (!in_array($format, ['csv', 'excel', 'pdf'], true) || !in_array($scope, $validScopes, true)
                || $rowCount === false || $rowCount < 1 || $rowCount > 100000
                || $fieldCount === false || $fieldCount < 1 || $fieldCount > 40) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Invalid customer export metadata.']);
                exit;
            }
            $audit = AuditManager::getInstance();
            $pdo = Database::getConnection();
            if (!$audit->isAvailable() || $pdo === null) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Audit storage is unavailable; customer export was stopped.']);
                exit;
            }
            $event = 'customer_export_downloaded';
            $logId = $audit->log([
                'action' => $event,
                'entity_type' => 'export',
                'entity_id' => 'customers',
                'new_values' => ['format' => $format, 'scope' => $scope, 'row_count' => $rowCount, 'field_count' => $fieldCount],
                'details' => 'Customer data export generated by an authorized administrator.',
            ]);
            $check = $logId > 0 ? $pdo->prepare("SELECT id FROM audit_logs WHERE id = ? AND action = ? AND entity_type = 'export' AND entity_id = 'customers' LIMIT 1") : false;
            if ($check === false) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Customer export audit could not be saved.']);
                exit;
            }
            $check->execute([$logId, $event]);
            if ($check->fetchColumn() === false) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Customer export audit could not be confirmed.']);
                exit;
            }
            echo json_encode(['success' => true, 'message' => 'Export recorded.']);
            exit;
        }

        if ($action === 'create') {
            $audit = AuditManager::getInstance();
            $pdo = Database::getConnection();
            if (!$audit->isAvailable() || $pdo === null) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Audit storage is unavailable. Customer was not created.'], JSON_PRETTY_PRINT);
                exit;
            }
            $ownsTransaction = !$pdo->inTransaction();
            try {
                if ($ownsTransaction) $pdo->beginTransaction();
                $res = CustomerManager::create($data);
                if (empty($res['success']) || (int)($res['id'] ?? 0) <= 0) {
                    if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                    http_response_code(400);
                    echo json_encode($res, JSON_PRETTY_PRINT);
                    exit;
                }
                $createdCustomer = CustomerManager::getById((int)$res['id']);
                if (!$createdCustomer || !$persistCustomerAudit($pdo, $audit, 'customer_created', (int)$res['id'], null, [
                    'type' => (string)($createdCustomer['type'] ?? 'retail'),
                    'status' => (string)($createdCustomer['status'] ?? 'unknown'),
                    'kyc_status' => (string)($createdCustomer['kyc_status'] ?? 'unverified'),
                    'credit_limit' => (float)($createdCustomer['credit_limit'] ?? 0),
                ], 'Customer account created through the admin customer API.')) {
                    throw new \RuntimeException('Customer creation audit could not be confirmed.');
                }
                if ($ownsTransaction) $pdo->commit();
                http_response_code(201);
                echo json_encode($res, JSON_PRETTY_PRINT);
            } catch (\Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Customer creation and audit failed: ' . $e->getMessage());
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Customer could not be created with its audit record. No change was committed.'], JSON_PRETTY_PRINT);
            }
            exit;
        }

        if ($action === 'update') {
            if (array_key_exists('outstanding_balance', $data)) {
                http_response_code(400);
                echo json_encode([
                    'success' => false,
                    'error' => 'balance_requires_ledger',
                    'field' => 'outstanding_balance',
                    'message' => 'Outstanding balance is ledger-controlled and cannot be edited in a customer profile. Record customer payments through the credit receipt action.',
                ], JSON_PRETTY_PRINT);
                exit;
            }
            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Customer ID required.'], JSON_PRETTY_PRINT);
                exit;
            }
            $beforeUpdate = CustomerManager::getById($targetId);
            if (!$beforeUpdate) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Customer not found.'], JSON_PRETTY_PRINT);
                exit;
            }
            $audit = AuditManager::getInstance();
            $pdo = Database::getConnection();
            if (!$audit->isAvailable() || $pdo === null) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Audit storage is unavailable. Customer profile was not changed.'], JSON_PRETTY_PRINT);
                exit;
            }
            $categoryFields = [
                'name' => 'contact profile', 'phone' => 'contact profile', 'email' => 'contact profile',
                'business_name' => 'business identity', 'gstin' => 'business identity', 'gst_number' => 'business identity', 'pan' => 'business identity',
                'city' => 'location', 'state' => 'location', 'type' => 'account classification', 'tier' => 'account classification',
                'status' => 'account status', 'credit_limit' => 'financial terms',
                'commission_rate' => 'financial terms',
            ];
            $changedCategories = [];
            foreach ($categoryFields as $field => $category) {
                if (isset($data[$field])) $changedCategories[$category] = true;
            }
            $ownsTransaction = !$pdo->inTransaction();
            try {
                if ($ownsTransaction) $pdo->beginTransaction();
                $res = CustomerManager::update($targetId, $data);
                if (empty($res['success'])) {
                    if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                    http_response_code(400);
                    echo json_encode($res, JSON_PRETTY_PRINT);
                    exit;
                }
                $afterUpdate = CustomerManager::getById($targetId);
                $safeCategories = array_keys($changedCategories);
                if (!$afterUpdate || !$persistCustomerAudit($pdo, $audit, 'customer_profile_updated', $targetId,
                    $customerAuditSnapshot($beforeUpdate),
                    $customerAuditSnapshot($afterUpdate) + ['changed_categories' => $safeCategories],
                    'Admin updated customer profile categories: ' . implode(', ', $safeCategories) . '. Sensitive field values were excluded.')) {
                    throw new \RuntimeException('Customer profile audit could not be confirmed.');
                }
                if ($ownsTransaction) $pdo->commit();
                echo json_encode($res, JSON_PRETTY_PRINT);
            } catch (\Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Customer profile update and audit failed: ' . $e->getMessage());
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Customer profile could not be saved with its audit record. No change was committed.'], JSON_PRETTY_PRINT);
            }
            exit;
        }

        if ($action === 'delete') {
            if ($targetId <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Customer ID required.'], JSON_PRETTY_PRINT);
                exit;
            }
            $beforeDelete = CustomerManager::getById($targetId);
            if (!$beforeDelete) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Customer not found.'], JSON_PRETTY_PRINT);
                exit;
            }
            $audit = AuditManager::getInstance();
            $pdo = Database::getConnection();
            if (!$audit->isAvailable() || $pdo === null) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Audit storage is unavailable. Customer was not deleted.'], JSON_PRETTY_PRINT);
                exit;
            }
            $ownsTransaction = !$pdo->inTransaction();
            try {
                if ($ownsTransaction) $pdo->beginTransaction();
                $deleteFailureReason = null;
                if (!CustomerManager::delete($targetId, $deleteFailureReason)) {
                    if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                    $hasProtectedHistory = $deleteFailureReason === 'protected_history';
                    http_response_code($hasProtectedHistory ? 409 : 400);
                    echo json_encode([
                        'success' => false,
                        'id' => $targetId,
                        'error' => $deleteFailureReason ?? 'delete_failed',
                        'message' => $hasProtectedHistory
                            ? 'This customer has order, return, wallet, or credit-receipt history and cannot be permanently deleted. Suspend the account instead.'
                            : 'Customer could not be deleted.',
                    ], JSON_PRETTY_PRINT);
                    exit;
                }
                $deletedAudit = $persistCustomerAudit($pdo, $audit, 'customer_deleted', $targetId, [
                    'type' => (string)($beforeDelete['type'] ?? 'retail'),
                    'status' => (string)($beforeDelete['status'] ?? 'unknown'),
                    'kyc_status' => (string)($beforeDelete['kyc_status'] ?? 'unverified'),
                ], null, 'Customer account deleted through the admin customer API. PII was excluded from this audit event.');
                if (!$deletedAudit) throw new \RuntimeException('Customer deletion audit could not be confirmed.');
                if ($ownsTransaction) $pdo->commit();
                echo json_encode(['success' => true, 'id' => $targetId, 'message' => 'Customer deleted.'], JSON_PRETTY_PRINT);
            } catch (\Throwable $e) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Customer deletion and audit failed: ' . $e->getMessage());
                http_response_code(503);
                echo json_encode(['success' => false, 'id' => $targetId, 'message' => 'Customer could not be deleted with its audit record. No change was committed.'], JSON_PRETTY_PRINT);
            }
            exit;
        }

        if ($action === 'update_status') {
            if ($targetId <= 0 || empty($data['status'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Customer ID and status required.'], JSON_PRETTY_PRINT);
                exit;
            }
            $newStatus = strtolower(trim($data['status']));
            if (!in_array($newStatus, ['active', 'pending', 'suspended'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Status must be active, pending or suspended.'], JSON_PRETTY_PRINT);
                exit;
            }
            $statusBefore = CustomerManager::getById($targetId);
            if (!$statusBefore) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Customer not found.'], JSON_PRETTY_PRINT);
                exit;
            }
            $statusAudit = AuditManager::getInstance();
            if (!$statusAudit->isAvailable()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Audit storage is unavailable. Account status was not changed.'], JSON_PRETTY_PRINT);
                exit;
            }
            $pdo = Database::getConnection();
            $ownsTransaction = $pdo !== null && !$pdo->inTransaction();
            $statusFailureCode = 503;
            $isRetailerApplication = strtolower((string)($statusBefore['type'] ?? '')) === 'retail'
                && strtolower((string)($statusBefore['requested_trade_type'] ?? '')) === 'retailer';
            $promotesRetailerApplication = $newStatus === 'active' && $isRetailerApplication;
            try {
                if ($pdo === null) throw new \RuntimeException('Customer database is unavailable.');
                if ($ownsTransaction) $pdo->beginTransaction();
                $ok = $promotesRetailerApplication
                    ? CustomerManager::approveRetailerApplication($targetId)
                    : CustomerManager::updateStatus($targetId, $newStatus);
                if (!$ok) {
                    $statusFailureCode = 400;
                    throw new \RuntimeException('Customer status could not be updated.');
                }
                $previousStatus = strtolower((string)($statusBefore['status'] ?? 'unknown'));
                if ($previousStatus !== $newStatus || $promotesRetailerApplication) {
                    $statusLogId = $statusAudit->log([
                        'action' => 'customer_status_updated',
                        'entity_type' => 'customer',
                        'entity_id' => (string)$targetId,
                        'old_values' => ['account_status' => $previousStatus] + ($promotesRetailerApplication ? [
                            'type' => 'retail', 'requested_trade_type' => 'retailer',
                        ] : []),
                        'new_values' => ['account_status' => $newStatus] + ($promotesRetailerApplication ? [
                            'type' => 'retailer', 'requested_trade_type' => null,
                        ] : []),
                        'details' => $promotesRetailerApplication
                            ? 'Retailer application approved after KYC verification through the admin customer API.'
                            : 'Customer account status changed through the admin customer API.',
                    ]);
                    $statusAuditCheck = $pdo->prepare("SELECT id FROM audit_logs WHERE id = ? AND action = ? AND entity_type = ? AND entity_id = ? LIMIT 1");
                    $statusAuditCheck->execute([$statusLogId, 'customer_status_updated', 'customer', (string)$targetId]);
                    if ($statusLogId <= 0 || !$statusAuditCheck->fetchColumn()) {
                        throw new \RuntimeException('Customer status audit could not be confirmed.');
                    }
                }
                if ($ownsTransaction) $pdo->commit();
            } catch (\Throwable $e) {
                if ($ownsTransaction && $pdo && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Customer status change and audit failed: ' . $e->getMessage());
                if ($newStatus === 'active' && (in_array(strtolower((string)($statusBefore['type'] ?? '')), ['wholesale', 'retailer', 'reseller'], true) || $isRetailerApplication)
                    && strtolower((string)($statusBefore['kyc_status'] ?? 'unverified')) !== 'verified') {
                    $statusFailureCode = 409;
                }
                http_response_code($statusFailureCode);
                echo json_encode(['success' => false, 'id' => $targetId, 'message' => $statusFailureCode === 409
                    ? 'Verify trade KYC before activating this account.'
                    : 'Account status could not be saved with its audit record. No change was committed.'], JSON_PRETTY_PRINT);
                exit;
            }
            echo json_encode(['success' => true, 'id' => $targetId, 'status' => $newStatus, 'type' => $promotesRetailerApplication ? 'retailer' : (string)($statusBefore['type'] ?? '')], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'update_kyc_status') {
            if ($targetId <= 0 || !isset($data['kyc_status']) || !is_string($data['kyc_status'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Customer ID and a valid KYC status are required.'], JSON_PRETTY_PRINT);
                exit;
            }
            $newKycStatus = strtolower(trim($data['kyc_status']));
            if (!in_array($newKycStatus, ['unverified', 'pending', 'verified', 'rejected'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'KYC status must be unverified, pending, verified, or rejected.'], JSON_PRETTY_PRINT);
                exit;
            }
            $rawReviewNote = $data['review_note'] ?? '';
            if (!is_string($rawReviewNote)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Review note must be plain text.'], JSON_PRETTY_PRINT);
                exit;
            }
            $reviewNote = trim((string)preg_replace('/[\x00-\x1F\x7F]/', ' ', $rawReviewNote));
            $reviewNoteLength = function_exists('mb_strlen') ? mb_strlen($reviewNote, 'UTF-8') : strlen($reviewNote);
            if ($reviewNoteLength > 500 || ($newKycStatus === 'rejected' && $reviewNote === '')) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => $newKycStatus === 'rejected'
                    ? 'A short review reason is required when rejecting KYC.'
                    : 'Review note must be 500 characters or fewer.'], JSON_PRETTY_PRINT);
                exit;
            }
            $beforeKyc = CustomerManager::getById($targetId);
            if (!$beforeKyc) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Customer not found.'], JSON_PRETTY_PRINT);
                exit;
            }
            if ($newKycStatus === 'verified') {
                $verificationBlock = CustomerManager::getKycVerificationBlockReason($targetId);
                if ($verificationBlock !== null) {
                    http_response_code(409);
                    echo json_encode(['success' => false, 'message' => $verificationBlock], JSON_PRETTY_PRINT);
                    exit;
                }
            }
            $audit = AuditManager::getInstance();
            if (!$audit->isAvailable()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Audit storage is unavailable. KYC status was not changed.'], JSON_PRETTY_PRINT);
                exit;
            }
            $pdo = Database::getConnection();
            $ownsTransaction = $pdo !== null && !$pdo->inTransaction();
            $failureCode = 503;
            try {
                if ($pdo === null) throw new \RuntimeException('Customer database is unavailable.');
                if ($ownsTransaction) $pdo->beginTransaction();
                if (!CustomerManager::updateKycStatus($targetId, $newKycStatus)) {
                    $failureCode = 400;
                    throw new \RuntimeException('KYC status could not be updated.');
                }
                $afterKyc = CustomerManager::getById($targetId);
                $logId = $audit->log([
                    'action' => 'customer_kyc_status_updated',
                    'entity_type' => 'customer',
                    'entity_id' => (string)$targetId,
                    'old_values' => [
                        'kyc_status' => (string)($beforeKyc['kyc_status'] ?? 'unverified'),
                        'account_status' => (string)($beforeKyc['status'] ?? 'unknown'),
                        'type' => (string)($beforeKyc['type'] ?? 'retail'),
                        'requested_trade_type' => (string)($beforeKyc['requested_trade_type'] ?? ''),
                        'gst_verified' => (bool)($beforeKyc['gst_verified'] ?? false),
                    ],
                    'new_values' => [
                        'kyc_status' => $newKycStatus,
                        'account_status' => (string)($afterKyc['status'] ?? 'unknown'),
                        'type' => (string)($afterKyc['type'] ?? 'retail'),
                        'requested_trade_type' => (string)($afterKyc['requested_trade_type'] ?? ''),
                        'gst_verified' => (bool)($afterKyc['gst_verified'] ?? false),
                    ],
                    'details' => 'KYC decision recorded from the trade account approval queue.' . ($reviewNote !== '' ? ' Review note: ' . $reviewNote : ''),
                ]);
                $auditCheck = $pdo->prepare("SELECT id FROM audit_logs WHERE id = ? AND action = ? AND entity_type = ? AND entity_id = ? LIMIT 1");
                $auditCheck->execute([$logId, 'customer_kyc_status_updated', 'customer', (string)$targetId]);
                if ($logId <= 0 || !$auditCheck->fetchColumn()) {
                    throw new \RuntimeException('KYC audit entry could not be confirmed.');
                }
                if ($ownsTransaction) $pdo->commit();
            } catch (\Throwable $e) {
                if ($ownsTransaction && $pdo && $pdo->inTransaction()) $pdo->rollBack();
                error_log('Customer KYC decision and audit failed: ' . $e->getMessage());
                http_response_code($failureCode);
                echo json_encode(['success' => false, 'message' => 'KYC decision could not be saved with its audit record. No change was committed.'], JSON_PRETTY_PRINT);
                exit;
            }
            echo json_encode(['success' => true, 'id' => $targetId, 'kyc_status' => $newKycStatus, 'message' => 'KYC review status saved.'], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'update_type') {
            if ($targetId <= 0 || empty($data['type'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Customer ID and customer type required.'], JSON_PRETTY_PRINT);
                exit;
            }
            $newType = strtolower(trim($data['type']));
            // `customer` is an application/session role; the persisted
            // customers.type ENUM uses `retail` for that account class.
            if ($newType === 'customer') {
                $newType = 'retail';
            }
            if (!in_array($newType, ['wholesale', 'reseller', 'retail', 'retailer'], true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Type must be retail, retailer, wholesale, or reseller.'], JSON_PRETTY_PRINT);
                exit;
            }
            $typeResult = $runAuditedCustomerMutation(
                $targetId,
                'customer_type_updated',
                static fn(): bool => CustomerManager::updateType($targetId, $newType),
                static fn(array $customer): array => [
                    'type' => (string)($customer['type'] ?? ''),
                    'requested_trade_type' => (string)($customer['requested_trade_type'] ?? ''),
                ],
                'Verify trade KYC before assigning an active wholesale, retailer, or reseller account.',
                409
            );
            if (empty($typeResult['success'])) http_response_code((int)$typeResult['status']);
            echo json_encode(['success' => (bool)$typeResult['success'], 'id' => $targetId, 'type' => $newType, 'message' => $typeResult['message'] ?? 'Customer account type updated and audited.'], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'update_credit') {
            if ($targetId <= 0 || !isset($data['credit_limit'])) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Customer ID and credit limit required.'], JSON_PRETTY_PRINT);
                exit;
            }
            if (!is_numeric($data['credit_limit']) || !is_finite((float)$data['credit_limit']) || (float)$data['credit_limit'] < 0 || (float)$data['credit_limit'] > 9999999999.99) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Credit limit must be a finite amount between 0 and 9,999,999,999.99.'], JSON_PRETTY_PRINT);
                exit;
            }
            $creditLimit = (float)$data['credit_limit'];
            $creditResult = $runAuditedCustomerMutation(
                $targetId,
                'customer_credit_limit_updated',
                static fn(): bool => CustomerManager::updateCreditLimit($targetId, $creditLimit),
                static fn(array $customer): array => ['credit_limit' => (float)($customer['credit_limit'] ?? 0)],
                'Credit limit was not changed. Check the amount and customer record.'
            );
            if (empty($creditResult['success'])) http_response_code((int)$creditResult['status']);
            echo json_encode(['success' => (bool)$creditResult['success'], 'id' => $targetId, 'credit_limit' => $creditResult['customer']['credit_limit'] ?? null, 'message' => $creditResult['message'] ?? 'Customer credit limit updated and audited.'], JSON_PRETTY_PRINT);
            exit;
        }

        if ($action === 'record_credit_receipt') {
            $receiptId = trim((string)($data['receipt_id'] ?? ''));
            $rawAmount = $data['amount'] ?? null;
            $paymentMethod = strtolower(trim((string)($data['payment_method'] ?? 'bank_transfer')));
            $reference = trim((string)($data['reference'] ?? ''));
            $receiptNote = trim((string)($data['receipt_note'] ?? ''));
            $reference = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $reference) ?? '';
            $receiptNote = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $receiptNote) ?? '';
            $allowedPaymentMethods = ['upi', 'bank_transfer', 'cash', 'cheque', 'other'];
            if ($targetId <= 0 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,63}$/D', $receiptId)
                || !(is_int($rawAmount) || is_float($rawAmount) || (is_string($rawAmount) && preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $rawAmount)))
                || !is_finite((float)$rawAmount) || (float)$rawAmount <= 0 || (float)$rawAmount > 9999999999.99
                || !in_array($paymentMethod, $allowedPaymentMethods, true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Provide a customer ID, unique receipt ID, positive INR amount with at most two decimal places, and supported payment method. Receipts apply to the customer account balance and are not allocated to an invoice.'], JSON_PRETTY_PRINT);
                exit;
            }

            $amountCents = (int)round((float)$rawAmount * 100);
            if ($amountCents <= 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Receipt amount must be at least ₹0.01.'], JSON_PRETTY_PRINT);
                exit;
            }
            $amount = sprintf('%d.%02d', intdiv($amountCents, 100), $amountCents % 100);
            $idempotencyHash = hash('sha256', serialize([
                'customer_id' => $targetId,
                'amount_paise' => $amountCents,
                'payment_method' => $paymentMethod,
                'reference' => $reference,
                'receipt_note' => $receiptNote,
            ]));

            $audit = AuditManager::getInstance();
            $pdo = Database::getConnection();
            if (!$audit->isAvailable() || $pdo === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Persistent audit and customer storage are required. No receipt was recorded.'], JSON_PRETTY_PRINT);
                exit;
            }

            try {
                if ($pdo->inTransaction()) {
                    throw new \RuntimeException('Credit receipt cannot take ownership of an active transaction.');
                }
                $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
                // Use PDO-managed transactions on both drivers so commit and
                // rollback state stays consistent across supported PHP versions.
                // SQLite's conditional balance update below rejects stale writers.
                $pdo->beginTransaction();

                $existingStmt = $pdo->prepare('SELECT receipt_id, customer_id, amount, balance_before, balance_after, idempotency_hash FROM customer_credit_receipts WHERE receipt_id = ? LIMIT 1');
                $existingStmt->execute([$receiptId]);
                $existingReceipt = $existingStmt->fetch(\PDO::FETCH_ASSOC);
                if ($existingReceipt) {
                    if ((int)$existingReceipt['customer_id'] !== $targetId
                        || !hash_equals((string)$existingReceipt['idempotency_hash'], $idempotencyHash)) {
                        $pdo->rollBack();
                        http_response_code(409);
                        echo json_encode(['success' => false, 'error' => 'receipt_id_conflict', 'message' => 'This receipt ID was already used for different receipt details. No balance was changed.'], JSON_PRETTY_PRINT);
                        exit;
                    }
                    $pdo->commit();
                    echo json_encode([
                        'success' => true,
                        'already_recorded' => true,
                        'allocation' => 'customer_account_balance_only',
                        'receipt_id' => $receiptId,
                        'amount' => number_format((float)$existingReceipt['amount'], 2, '.', ''),
                        'outstanding_balance' => number_format((float)$existingReceipt['balance_after'], 2, '.', ''),
                        'message' => 'This customer-account receipt was already recorded; the balance was not changed again and no invoice allocation was made.',
                    ], JSON_PRETTY_PRINT);
                    exit;
                }

                $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
                $customerStmt = $pdo->prepare('SELECT id, type, outstanding_balance FROM customers WHERE id = ? LIMIT 1' . $lockClause);
                $customerStmt->execute([$targetId]);
                $customer = $customerStmt->fetch(\PDO::FETCH_ASSOC);
                if (!$customer) {
                    $pdo->rollBack();
                    http_response_code(404);
                    echo json_encode(['success' => false, 'message' => 'Customer not found. No receipt was recorded.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $rawBalance = $customer['outstanding_balance'] ?? 0;
                if (!is_numeric($rawBalance) || !is_finite((float)$rawBalance) || (float)$rawBalance < 0) {
                    throw new \RuntimeException('Saved customer outstanding balance is invalid.');
                }
                $balanceCents = (int)round((float)$rawBalance * 100);
                $balanceBefore = sprintf('%d.%02d', intdiv($balanceCents, 100), $balanceCents % 100);
                if ($amountCents > $balanceCents) {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode([
                        'success' => false,
                        'error' => 'receipt_exceeds_outstanding',
                        'outstanding_balance' => $balanceBefore,
                        'message' => 'Receipt amount cannot exceed the saved outstanding balance of ₹' . number_format($balanceCents / 100, 2, '.', ',') . '.',
                    ], JSON_PRETTY_PRINT);
                    exit;
                }

                $balanceAfterCents = $balanceCents - $amountCents;
                $balanceAfter = sprintf('%d.%02d', intdiv($balanceAfterCents, 100), $balanceAfterCents % 100);
                // Keep the stored column bare in the predicate. SQLite can drop
                // numeric affinity through COALESCE(column, 0), causing a valid
                // numeric string to compare lexicographically and suppress writes.
                $update = $pdo->prepare('UPDATE customers SET outstanding_balance = ? WHERE id = ? AND outstanding_balance >= ?');
                $update->execute([$balanceAfter, $targetId, $amount]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'balance_changed', 'message' => 'Customer balance changed while recording the receipt. Refresh and retry with a new receipt ID.'], JSON_PRETTY_PRINT);
                    exit;
                }

                $actorId = (int)($_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? ($_SESSION['admin_user']['id'] ?? 0));
                $insert = $pdo->prepare('INSERT INTO customer_credit_receipts (receipt_id, customer_id, amount, balance_before, balance_after, currency, payment_method, reference_text, receipt_note, idempotency_hash, received_by) VALUES (?, ?, ?, ?, ?, \'INR\', ?, ?, ?, ?, ?)');
                $insert->execute([
                    $receiptId, $targetId, $amount, $balanceBefore, $balanceAfter, $paymentMethod,
                    $reference !== '' ? $reference : null, $receiptNote !== '' ? $receiptNote : null,
                    $idempotencyHash, $actorId > 0 ? $actorId : null,
                ]);
                if ($insert->rowCount() !== 1) {
                    throw new \RuntimeException('Customer receipt ledger insert was not confirmed.');
                }

                $verifyReceipt = $pdo->prepare('SELECT customer_id, amount, balance_before, balance_after, idempotency_hash FROM customer_credit_receipts WHERE receipt_id = ? LIMIT 1');
                $verifyReceipt->execute([$receiptId]);
                $savedReceipt = $verifyReceipt->fetch(\PDO::FETCH_ASSOC);
                if (!$savedReceipt || (int)$savedReceipt['customer_id'] !== $targetId
                    || (int)round((float)$savedReceipt['amount'] * 100) !== $amountCents
                    || (int)round((float)$savedReceipt['balance_before'] * 100) !== $balanceCents
                    || (int)round((float)$savedReceipt['balance_after'] * 100) !== $balanceAfterCents
                    || !hash_equals((string)$savedReceipt['idempotency_hash'], $idempotencyHash)) {
                    throw new \RuntimeException('Customer receipt ledger row could not be verified.');
                }

                if (!$persistCustomerAudit($pdo, $audit, 'customer_credit_receipt_recorded', $targetId,
                    ['outstanding_balance' => $balanceBefore],
                    [
                        'outstanding_balance' => $balanceAfter,
                        'receipt_id' => $receiptId,
                        'receipt_amount' => $amount,
                        'currency' => 'INR',
                        'payment_method' => $paymentMethod,
                    ],
                    'A customer trade-credit receipt was recorded; balance reduction and receipt ledger entry were committed together.')) {
                    throw new \RuntimeException('Customer credit receipt audit could not be confirmed.');
                }

                $pdo->commit();
                http_response_code(201);
                echo json_encode([
                    'success' => true,
                    'already_recorded' => false,
                    'allocation' => 'customer_account_balance_only',
                    'receipt_id' => $receiptId,
                    'amount' => $amount,
                    'balance_before' => $balanceBefore,
                    'outstanding_balance' => $balanceAfter,
                    'message' => 'Customer-account receipt recorded and outstanding balance reduced. It is not allocated to a specific invoice.',
                ], JSON_PRETTY_PRINT);
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Customer trade-credit receipt failed: ' . $e->getMessage());
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Receipt, balance, and audit storage could not all be confirmed. No receipt was committed.'], JSON_PRETTY_PRINT);
            }
            exit;
        }

        if ($action === 'adjust_balance') {
            $adjustmentId = trim((string)($data['adjustment_id'] ?? ''));
            $rawAdjustment = $data['adjustment_amount'] ?? null;
            $reason = trim((string)($data['adjustment_reason'] ?? ''));
            $reference = trim((string)($data['adjustment_reference'] ?? ''));
            $reason = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $reason) ?? '';
            $reference = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $reference) ?? '';
            $validAdjustment = is_int($rawAdjustment) || is_float($rawAdjustment)
                || (is_string($rawAdjustment) && preg_match('/^-?[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $rawAdjustment));
            if ($targetId <= 0 || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._:-]{7,63}$/D', $adjustmentId)
                || !$validAdjustment || !is_finite((float)$rawAdjustment)
                || abs((float)$rawAdjustment) > 9999999999.99
                || round((float)$rawAdjustment, 2) !== (float)$rawAdjustment
                || strlen($reason) < 10 || strlen($reason) > 500 || strlen($reference) > 100) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_adjustment', 'message' => 'Provide a unique adjustment ID, a non-zero INR amount with at most two decimals, a reason of at least 10 characters, and an optional reference.'], JSON_PRETTY_PRINT);
                exit;
            }

            $adjustmentCents = (int)round((float)$rawAdjustment * 100);
            if ($adjustmentCents === 0) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_adjustment', 'field' => 'adjustment_amount', 'message' => 'Adjustment amount cannot be zero.'], JSON_PRETTY_PRINT);
                exit;
            }
            $formatCents = static function (int $cents): string {
                $absolute = abs($cents);
                return ($cents < 0 ? '-' : '') . sprintf('%d.%02d', intdiv($absolute, 100), $absolute % 100);
            };
            $adjustmentAmount = $formatCents($adjustmentCents);
            $idempotencyHash = hash('sha256', serialize([
                'customer_id' => $targetId,
                'adjustment_cents' => $adjustmentCents,
                'reason' => $reason,
                'reference' => $reference,
            ]));

            $audit = AuditManager::getInstance();
            $pdo = Database::getConnection();
            if (!$audit->isAvailable() || $pdo === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'Persistent audit and customer storage are required. No balance adjustment was recorded.'], JSON_PRETTY_PRINT);
                exit;
            }

            try {
                if ($pdo->inTransaction()) throw new \RuntimeException('Balance adjustment cannot take ownership of an active transaction.');
                $pdo->beginTransaction();
                $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
                $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
                $customerStmt = $pdo->prepare('SELECT id, outstanding_balance FROM customers WHERE id = ? LIMIT 1' . $lockClause);
                $customerStmt->execute([$targetId]);
                $customer = $customerStmt->fetch(\PDO::FETCH_ASSOC);
                if (!$customer) {
                    $pdo->rollBack();
                    http_response_code(404);
                    echo json_encode(['success' => false, 'error' => 'customer_not_found', 'message' => 'Customer not found. No balance adjustment was recorded.'], JSON_PRETTY_PRINT);
                    exit;
                }
                $rawBalance = $customer['outstanding_balance'] ?? 0;
                if (!is_numeric($rawBalance) || !is_finite((float)$rawBalance) || (float)$rawBalance < 0) {
                    throw new \RuntimeException('Saved customer outstanding balance is invalid.');
                }
                $balanceBeforeCents = (int)round((float)$rawBalance * 100);

                // Serialize same-customer submissions before checking the retry key.
                $existingStmt = $pdo->prepare('SELECT adjustment_id, customer_id, adjustment_amount, balance_before, balance_after, idempotency_hash FROM customer_balance_adjustments WHERE adjustment_id = ? LIMIT 1' . $lockClause);
                $existingStmt->execute([$adjustmentId]);
                $existing = $existingStmt->fetch(\PDO::FETCH_ASSOC);
                if ($existing) {
                    if ((int)$existing['customer_id'] !== $targetId
                        || !hash_equals((string)$existing['idempotency_hash'], $idempotencyHash)) {
                        $pdo->rollBack();
                        http_response_code(409);
                        echo json_encode(['success' => false, 'error' => 'adjustment_id_conflict', 'message' => 'This adjustment ID already belongs to different saved details. No balance was changed.'], JSON_PRETTY_PRINT);
                        exit;
                    }
                    $pdo->commit();
                    echo json_encode([
                        'success' => true,
                        'already_recorded' => true,
                        'adjustment_id' => $adjustmentId,
                        'adjustment_amount' => number_format((float)$existing['adjustment_amount'], 2, '.', ''),
                        'balance_before' => number_format((float)$existing['balance_before'], 2, '.', ''),
                        'balance_after' => number_format((float)$existing['balance_after'], 2, '.', ''),
                        'outstanding_balance' => $formatCents($balanceBeforeCents),
                        'message' => 'This balance adjustment was already recorded; the balance was not changed again.',
                    ], JSON_PRETTY_PRINT);
                    exit;
                }

                $balanceAfterCents = $balanceBeforeCents + $adjustmentCents;
                if ($balanceAfterCents < 0) {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'adjustment_below_zero', 'outstanding_balance' => $formatCents($balanceBeforeCents), 'message' => 'A balance adjustment cannot reduce the customer outstanding balance below zero.'], JSON_PRETTY_PRINT);
                    exit;
                }
                if ($balanceAfterCents > 999999999999) {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'adjustment_out_of_range', 'message' => 'The adjusted balance exceeds the customer balance column limit.'], JSON_PRETTY_PRINT);
                    exit;
                }

                $balanceBefore = $formatCents($balanceBeforeCents);
                $balanceAfter = $formatCents($balanceAfterCents);
                $update = $pdo->prepare('UPDATE customers SET outstanding_balance = ? WHERE id = ? AND outstanding_balance = ?');
                $update->execute([$balanceAfter, $targetId, $balanceBefore]);
                if ($update->rowCount() !== 1) {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode(['success' => false, 'error' => 'balance_changed', 'message' => 'Customer balance changed while recording the adjustment. Refresh and retry with a new adjustment ID.'], JSON_PRETTY_PRINT);
                    exit;
                }

                $actorId = (int)($_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? ($_SESSION['admin_user']['id'] ?? 0));
                $insert = $pdo->prepare('INSERT INTO customer_balance_adjustments (adjustment_id, customer_id, adjustment_amount, balance_before, balance_after, currency, reason, reference_text, idempotency_hash, adjusted_by) VALUES (?, ?, ?, ?, ?, \'INR\', ?, ?, ?, ?)');
                $insert->execute([
                    $adjustmentId, $targetId, $adjustmentAmount, $balanceBefore, $balanceAfter,
                    $reason, $reference !== '' ? $reference : null, $idempotencyHash, $actorId > 0 ? $actorId : null,
                ]);
                if ($insert->rowCount() !== 1) throw new \RuntimeException('Balance adjustment ledger insert was not confirmed.');

                $verifyStmt = $pdo->prepare('SELECT customer_id, adjustment_amount, balance_before, balance_after, idempotency_hash FROM customer_balance_adjustments WHERE adjustment_id = ? LIMIT 1');
                $verifyStmt->execute([$adjustmentId]);
                $saved = $verifyStmt->fetch(\PDO::FETCH_ASSOC);
                if (!$saved || (int)$saved['customer_id'] !== $targetId
                    || (int)round((float)$saved['adjustment_amount'] * 100) !== $adjustmentCents
                    || (int)round((float)$saved['balance_before'] * 100) !== $balanceBeforeCents
                    || (int)round((float)$saved['balance_after'] * 100) !== $balanceAfterCents
                    || !hash_equals((string)$saved['idempotency_hash'], $idempotencyHash)) {
                    throw new \RuntimeException('Balance adjustment ledger row could not be verified.');
                }

                if (!$persistCustomerAudit($pdo, $audit, 'customer_balance_adjusted', $targetId,
                    ['outstanding_balance' => $balanceBefore],
                    [
                        'outstanding_balance' => $balanceAfter,
                        'adjustment_id' => $adjustmentId,
                        'adjustment_amount' => $adjustmentAmount,
                        'currency' => 'INR',
                        'reason' => $reason,
                        'reference' => $reference,
                    ],
                    'A reason-required append-only customer balance adjustment was recorded with its ledger entry.')) {
                    throw new \RuntimeException('Balance adjustment audit could not be confirmed.');
                }

                $pdo->commit();
                http_response_code(201);
                echo json_encode([
                    'success' => true,
                    'already_recorded' => false,
                    'adjustment_id' => $adjustmentId,
                    'adjustment_amount' => $adjustmentAmount,
                    'balance_before' => $balanceBefore,
                    'outstanding_balance' => $balanceAfter,
                    'message' => 'Reasoned customer balance adjustment recorded in the append-only ledger.',
                ], JSON_PRETTY_PRINT);
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                error_log('Customer balance adjustment failed: ' . $e->getMessage());
                http_response_code(503);
                echo json_encode(['success' => false, 'message' => 'The adjustment, balance, and audit could not all be confirmed. No change was committed.'], JSON_PRETTY_PRINT);
            }
            exit;
        }

        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Unsupported customer action.'], JSON_PRETTY_PRINT);
        exit;
    }

    // ── 2. READ ACTIONS (GET) ──
    $id = $readCustomerId;
    $type = $readCustomerType;
    $search = $readCustomerSearch;

    if ($requestedAction === 'credit_receipts') {
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Customer ID is required to read receipt history.'], JSON_PRETTY_PRINT);
            exit;
        }
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'receipt_ledger_unavailable', 'data_status' => 'unavailable', 'message' => 'Customer receipt history is unavailable. Confirm database storage and the receipt-ledger migration.'], JSON_PRETTY_PRINT);
            exit;
        }
        try {
            $customerCheck = $pdo->prepare('SELECT id FROM customers WHERE id = ? LIMIT 1');
            $customerCheck->execute([$id]);
            if (!$customerCheck->fetchColumn()) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'customer_not_found', 'message' => 'Customer not found.'], JSON_PRETTY_PRINT);
                exit;
            }
            $receiptStmt = $pdo->prepare('SELECT receipt_id, amount, balance_before, balance_after, currency, payment_method, reference_text, receipt_note, created_at FROM customer_credit_receipts WHERE customer_id = ? ORDER BY created_at DESC, receipt_id DESC LIMIT 100');
            $receiptStmt->execute([$id]);
            $receipts = array_map(static function (array $row): array {
                return [
                    'receipt_id' => (string)($row['receipt_id'] ?? ''),
                    'amount' => number_format((float)($row['amount'] ?? 0), 2, '.', ''),
                    'balance_before' => number_format((float)($row['balance_before'] ?? 0), 2, '.', ''),
                    'balance_after' => number_format((float)($row['balance_after'] ?? 0), 2, '.', ''),
                    'currency' => (string)($row['currency'] ?? 'INR'),
                    'payment_method' => (string)($row['payment_method'] ?? ''),
                    'reference' => (string)($row['reference_text'] ?? ''),
                    'note' => (string)($row['receipt_note'] ?? ''),
                    'created_at' => (string)($row['created_at'] ?? ''),
                ];
            }, $receiptStmt->fetchAll(\PDO::FETCH_ASSOC) ?: []);
            echo json_encode([
                'success' => true,
                'data_status' => 'database',
                'customer_id' => $id,
                'allocation' => 'customer_account_balance_only',
                'count' => count($receipts),
                'receipts' => $receipts,
                'message' => 'Recent customer-account receipts loaded. Receipts are not allocated to individual invoices.',
            ], JSON_PRETTY_PRINT);
        } catch (\Throwable $e) {
            error_log('Customer receipt history could not be read: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'receipt_ledger_unavailable', 'data_status' => 'unavailable', 'message' => 'Customer receipt history could not be confirmed. Verify the receipt-ledger migration and retry.'], JSON_PRETTY_PRINT);
        }
        exit;
    }

    if ($requestedAction === 'balance_adjustments') {
        if ($id <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Customer ID is required to read balance adjustment history.'], JSON_PRETTY_PRINT);
            exit;
        }
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'adjustment_ledger_unavailable', 'data_status' => 'unavailable', 'message' => 'Balance adjustment history is unavailable. Confirm database storage and the adjustment-ledger migration.'], JSON_PRETTY_PRINT);
            exit;
        }
        try {
            $customerCheck = $pdo->prepare('SELECT id FROM customers WHERE id = ? LIMIT 1');
            $customerCheck->execute([$id]);
            if (!$customerCheck->fetchColumn()) {
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'customer_not_found', 'message' => 'Customer not found.'], JSON_PRETTY_PRINT);
                exit;
            }
            $adjustmentId = is_string($_GET['adjustment_id'] ?? null) ? trim($_GET['adjustment_id']) : '';
            if ($adjustmentId !== '') {
                $stmt = $pdo->prepare('SELECT adjustment_id, adjustment_amount, balance_before, balance_after, currency, reason, reference_text, created_at FROM customer_balance_adjustments WHERE customer_id = ? AND adjustment_id = ? LIMIT 1');
                $stmt->execute([$id, $adjustmentId]);
            } else {
                $stmt = $pdo->prepare('SELECT adjustment_id, adjustment_amount, balance_before, balance_after, currency, reason, reference_text, created_at FROM customer_balance_adjustments WHERE customer_id = ? ORDER BY created_at DESC, adjustment_id DESC LIMIT 100');
                $stmt->execute([$id]);
            }
            $adjustments = array_map(static function (array $row): array {
                return [
                    'adjustment_id' => (string)($row['adjustment_id'] ?? ''),
                    'adjustment_amount' => number_format((float)($row['adjustment_amount'] ?? 0), 2, '.', ''),
                    'balance_before' => number_format((float)($row['balance_before'] ?? 0), 2, '.', ''),
                    'balance_after' => number_format((float)($row['balance_after'] ?? 0), 2, '.', ''),
                    'currency' => (string)($row['currency'] ?? 'INR'),
                    'reason' => (string)($row['reason'] ?? ''),
                    'reference' => (string)($row['reference_text'] ?? ''),
                    'created_at' => (string)($row['created_at'] ?? ''),
                ];
            }, $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: []);
            echo json_encode([
                'success' => true,
                'data_status' => 'database',
                'customer_id' => $id,
                'count' => count($adjustments),
                'adjustments' => $adjustments,
                'message' => 'Recent append-only customer balance adjustments loaded.',
            ], JSON_PRETTY_PRINT);
        } catch (\Throwable $e) {
            error_log('Customer balance adjustment history could not be read: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'adjustment_ledger_unavailable', 'data_status' => 'unavailable', 'message' => 'Balance adjustment history could not be confirmed. Verify the adjustment-ledger migration and retry.'], JSON_PRETTY_PRINT);
        }
        exit;
    }

    if ($id > 0) {
        $customer = CustomerManager::getById($id);
        if ($customer) {
            echo json_encode(['success' => true, 'customer' => $customer], JSON_PRETTY_PRINT);
        } else {
            $lookupStatus = CustomerManager::getLookupStatus();
            $notFound = $lookupStatus === 'not_found';
            http_response_code($notFound ? 404 : 503);
            echo json_encode(['success' => false, 'error' => $notFound ? 'customer_not_found' : 'customer_data_unavailable', 'data_status' => $lookupStatus, 'message' => $notFound ? 'Customer not found.' : 'Customer data could not be confirmed. Try again shortly.'], JSON_PRETTY_PRINT);
        }
        exit;
    }

    $allCustomers = CustomerManager::getAll();
    $customerReadStatus = CustomerManager::getReadStatus();
    if ($customerReadStatus !== 'database') {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'customer_data_unavailable', 'data_status' => $customerReadStatus, 'message' => 'Customer records could not be confirmed. An empty result is not authoritative.'], JSON_PRETTY_PRINT);
        exit;
    }
    $customers = $allCustomers;
    if ($type !== '' && $type !== 'all') {
        $customers = array_values(array_filter($customers, static fn(array $customer): bool => strcasecmp((string)($customer['type'] ?? ''), $type) === 0));
    }

    if (!empty($search)) {
        $term = strtolower($search);
        $customers = array_values(array_filter($customers, function($c) use ($term) {
            return strpos(strtolower($c['name'] ?? ''), $term) !== false ||
                   strpos(strtolower($c['phone'] ?? ''), $term) !== false ||
                   strpos(strtolower($c['email'] ?? ''), $term) !== false ||
                   strpos(strtolower($c['city'] ?? ''), $term) !== false;
        }));
    }

    echo json_encode([
        'success' => true,
        'count' => count($customers),
        'stats' => CustomerManager::getStats($allCustomers),
        'customers' => $customers
    ], JSON_PRETTY_PRINT);

} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Customer request could not be completed. Please try again shortly.'], JSON_PRETTY_PRINT);
}
