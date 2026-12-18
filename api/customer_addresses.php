<?php
/**
 * api/customer_addresses.php — Admin Customer Address Management API
 * DT Brand's & Jai Hanuman Tex — Luxury Master Design System
 *
 * Dedicated endpoint for viewing, creating, updating, setting default shipping,
 * setting default billing, and deleting addresses for any customer in the CRM.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/CustomerManager.php';
require_once __DIR__ . '/../src/AuditManager.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\Database;
use DTBrand\Auth;
use DTBrand\CustomerManager;
use DTBrand\AuditManager;

$requestMethod = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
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
$rawRequestedAction = $requestData['action'] ?? ($_GET['action'] ?? 'save');
if (!is_string($rawRequestedAction) || strlen($rawRequestedAction) > 40) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be bounded plain text.']);
    exit;
}
$requestedAction = trim($rawRequestedAction);
$rawCustomerId = $requestData['customer_id'] ?? ($_GET['customer_id'] ?? null);
$validInteger = static function ($value): bool {
    return (is_int($value) && $value >= 0) || (is_string($value) && preg_match('/^[0-9]{1,10}$/D', $value));
};
if ($rawCustomerId !== null && !$validInteger($rawCustomerId)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_customer_id', 'message' => 'Customer ID must be a non-negative integer.']);
    exit;
}
if ($requestMethod === 'POST') {
    foreach (['id', 'address_id'] as $field) {
        if (array_key_exists($field, $requestData) && !$validInteger($requestData[$field])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_address_id', 'field' => $field, 'message' => 'Address ID must be a non-negative integer.']);
            exit;
        }
    }
    foreach (['csrf_token', '_csrf', 'address_line1', 'address', 'address_line2', 'recipient_name', 'recipient_phone', 'city', 'state', 'pincode', 'landmark', 'address_type'] as $field) {
        if (array_key_exists($field, $requestData) && (!is_string($requestData[$field]) || strlen($requestData[$field]) > 500)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => $field, 'message' => 'Address field must be bounded plain text.']);
            exit;
        }
    }
    if (array_key_exists('is_default', $requestData)
        && !in_array($requestData['is_default'], [0, 1, '0', '1', true, false, 'true', 'false'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'field' => 'is_default', 'message' => 'Default address flag must be boolean.']);
        exit;
    }
}
$adminIntent = match ($requestedAction) {
    'delete' => 'delete customer addresses',
    'save' => !empty($requestData['id']) || !empty($requestData['address_id'])
        ? 'edit customer addresses'
        : 'create customer addresses',
    'set_default_shipping', 'set_default_billing' => 'edit customer addresses',
    default => 'edit customer addresses',
};

// Admin authentication required, with per-action module permissions.
dt_api_require_admin($adminIntent);
if (!in_array($requestMethod, ['GET', 'HEAD'], true)) {
    dt_api_require_csrf();
}

function dt_addr_json(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

function dt_addr_record_change(\PDO $pdo, AuditManager $audit, int $customerId, string $action, ?array $oldValues, array $newValues): bool
{
    $logId = $audit->log([
        'action' => $action,
        'entity_type' => 'customer',
        'entity_id' => (string)$customerId,
        'old_values' => $oldValues,
        'new_values' => $newValues,
        'details' => 'Customer address metadata changed by an administrator; address and contact fields are excluded from audit data.',
    ]);
    if ($logId <= 0) return false;
    $check = $pdo->prepare("SELECT id FROM audit_logs WHERE id = ? AND action = ? AND entity_type = 'customer' AND entity_id = ? LIMIT 1");
    $check->execute([$logId, $action, (string)$customerId]);
    return $check->fetchColumn() !== false;
}

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    dt_addr_json(503, [
        'success' => false,
        'message' => 'Database connection unavailable. Please check database configuration.'
    ]);
}

$method = $requestMethod;

// ── 1. GET: Fetch all addresses for a customer ──
if ($method === 'GET') {
    $customerId = (int)($_GET['customer_id'] ?? 0);
    if ($customerId <= 0) {
        dt_addr_json(400, ['success' => false, 'message' => 'Valid customer_id is required.']);
    }

    try {
        $customerStmt = $pdo->prepare('SELECT `id` FROM `customers` WHERE `id` = ? LIMIT 1');
        $customerStmt->execute([$customerId]);
        if ($customerStmt->fetchColumn() === false) {
            dt_addr_json(404, ['success' => false, 'error' => 'customer_not_found', 'message' => 'Customer not found.']);
        }
        $readStatus = 'unknown';
        $addresses = Auth::getCustomerAddresses($customerId, $readStatus);
        if ($readStatus !== 'database') {
            dt_addr_json(503, [
                'success' => false,
                'error' => 'address_data_unavailable',
                'data_status' => $readStatus,
                'message' => 'Saved addresses could not be confirmed; the empty result is not authoritative.',
            ]);
        }
        dt_addr_json(200, [
            'success' => true,
            'customer_id' => $customerId,
            'count' => count($addresses),
            'addresses' => $addresses
        ]);
    } catch (\Throwable $e) {
        error_log('Admin customer address list read failed: ' . $e->getMessage());
        dt_addr_json(503, ['success' => false, 'error' => 'address_data_unavailable', 'message' => 'Addresses could not be confirmed because the database read failed.']);
    }
}

// ── 2. POST: Save / Set Default / Delete ──
if ($method === 'POST') {
    $data = $requestData;

    $rawAction = $data['action'] ?? 'save';
    if (!is_string($rawAction)) {
        dt_addr_json(400, ['success' => false, 'message' => 'Action must be plain text.']);
    }
    $action = trim($rawAction);
    $customerId = (int)($data['customer_id'] ?? ($_GET['customer_id'] ?? 0));

    if ($customerId <= 0) {
        dt_addr_json(400, ['success' => false, 'message' => 'Valid customer_id is required.']);
    }

    // ── 2A. SAVE (Add or Edit Address) ──
    if ($action === 'save') {
        $addr1 = trim((string)($data['address_line1'] ?? ($data['address'] ?? '')));
        $city  = trim((string)($data['city'] ?? ''));
        $state = trim((string)($data['state'] ?? ''));
        $pin   = trim((string)($data['pincode'] ?? ''));

        if ($addr1 === '' || $city === '' || $state === '' || !preg_match('/^\d{6}$/', $pin)) {
            dt_addr_json(400, [
                'success' => false,
                'message' => 'Address line 1, city, state, and a valid 6-digit PIN code are required.'
            ]);
        }

        $addressId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        if ($addressId <= 0) {
            $data['is_new'] = true;
        }

        $audit = AuditManager::getInstance();
        if (!$audit->isAvailable()) {
            dt_addr_json(503, ['success' => false, 'message' => 'Audit storage is unavailable; the address was not saved.']);
        }
        try {
            Auth::ensureAddressTable($pdo);
            $oldAddress = null;
            if ($addressId > 0) {
                $beforeStmt = $pdo->prepare('SELECT `id`, `address_type`, `is_default` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? LIMIT 1');
                $beforeStmt->execute([$addressId, $customerId]);
                $oldAddress = $beforeStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            }
            $ownsTransaction = !$pdo->inTransaction();
            if ($ownsTransaction) $pdo->beginTransaction();

            $res = Auth::saveAddress($customerId, $data);
            if (empty($res['success']) || (int)($res['address_id'] ?? 0) <= 0) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                dt_addr_json(400, $res);
            }
            $savedAddressId = (int)$res['address_id'];
            $afterStmt = $pdo->prepare('SELECT `id`, `address_type`, `is_default` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? LIMIT 1');
            $afterStmt->execute([$savedAddressId, $customerId]);
            $savedAddress = $afterStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            if (!$savedAddress) throw new \RuntimeException('Saved address could not be confirmed.');

            $auditAction = $oldAddress ? 'customer_address_updated' : 'customer_address_created';
            $auditId = $audit->log([
                'action' => $auditAction,
                'entity_type' => 'customer',
                'entity_id' => (string)$customerId,
                'old_values' => $oldAddress ? ['address_type' => (string)$oldAddress['address_type'], 'is_default' => (int)$oldAddress['is_default']] : null,
                'new_values' => ['address_id' => $savedAddressId, 'address_type' => (string)$savedAddress['address_type'], 'is_default' => (int)$savedAddress['is_default']],
                'details' => 'Customer address changed by an administrator; address and contact fields are excluded from audit data.',
            ]);
            $auditCheck = $auditId > 0 ? $pdo->prepare("SELECT id FROM audit_logs WHERE id = ? AND action = ? AND entity_type = 'customer' AND entity_id = ? LIMIT 1") : false;
            if ($auditCheck === false) throw new \RuntimeException('Address audit could not be saved.');
            $auditCheck->execute([$auditId, $auditAction, (string)$customerId]);
            if ($auditCheck->fetchColumn() === false) throw new \RuntimeException('Address audit could not be confirmed.');
            if ($ownsTransaction) $pdo->commit();
        } catch (\Throwable $e) {
            if (isset($ownsTransaction) && $ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('Admin customer address save failed: ' . $e->getMessage());
            dt_addr_json(503, ['success' => false, 'message' => 'Address was not saved because its change could not be confirmed in the audit ledger.']);
        }

        $updatedAddressesStatus = 'unknown';
        $updatedAddresses = Auth::getCustomerAddresses($customerId, $updatedAddressesStatus);
        dt_addr_json(200, [
            'success' => true,
            'message' => $updatedAddressesStatus === 'database' ? 'Address successfully saved to database!' : 'Address was saved, but the updated address list could not be confirmed.',
            'address_id' => $res['address_id'] ?? 0,
            'address' => $res['address'] ?? null,
            'addresses' => $updatedAddressesStatus === 'database' ? $updatedAddresses : null,
            'addresses_status' => $updatedAddressesStatus,
        ]);
    }

    // ── 2B. SET AS DEFAULT SHIPPING ──
    if ($action === 'set_default_shipping') {
        $addressId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        if ($addressId <= 0) {
            dt_addr_json(400, ['success' => false, 'message' => 'Valid address ID is required.']);
        }

        $audit = AuditManager::getInstance();
        if (!$audit->isAvailable()) dt_addr_json(503, ['success' => false, 'message' => 'Audit storage is unavailable; the default address was not changed.']);
        try {
            Auth::ensureAddressTable($pdo);
            $targetStmt = $pdo->prepare("SELECT `id`, `address_type`, `is_default` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? LIMIT 1");
            $targetStmt->execute([$addressId, $customerId]);
            $target = $targetStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            if (!$target) dt_addr_json(404, ['success' => false, 'message' => 'Address not found for this customer.']);
            if (strtolower((string)$target['address_type']) === 'billing') dt_addr_json(400, ['success' => false, 'message' => 'A billing address cannot be the default shipping address.']);

            $ownsTransaction = !$pdo->inTransaction();
            if ($ownsTransaction) $pdo->beginTransaction();
            if (!Auth::lockAddressBook($pdo, $customerId)) throw new \RuntimeException('Customer address book could not be locked.');
            $targetStmt->execute([$addressId, $customerId]);
            $target = $targetStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            if (!$target) throw new \RuntimeException('Shipping address disappeared before the update.');
            $unsetDefault = $pdo->prepare("UPDATE addresses SET is_default = 0 WHERE customer_id = ? AND address_type != 'billing'");
            $unsetDefault->execute([$customerId]);
            $setStmt = $pdo->prepare("UPDATE addresses SET is_default = 1 WHERE id = ? AND customer_id = ?");
            $setStmt->execute([$addressId, $customerId]);
            $verifyStmt = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing' AND `is_default` = 1 LIMIT 1");
            $verifyStmt->execute([$addressId, $customerId]);
            if ($verifyStmt->fetchColumn() === false) throw new \RuntimeException('Default shipping address update could not be confirmed.');
            $after = ['address_id' => $addressId, 'address_type' => (string)$target['address_type'], 'is_default' => 1];
            $before = ['address_id' => $addressId, 'address_type' => (string)$target['address_type'], 'is_default' => (int)$target['is_default']];
            if (!dt_addr_record_change($pdo, $audit, $customerId, 'customer_address_default_changed', $before, $after)) throw new \RuntimeException('Default shipping audit could not be confirmed.');
            if ($ownsTransaction) $pdo->commit();
        } catch (\Throwable $e) {
            if (isset($ownsTransaction) && $ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('Admin default shipping address update failed: ' . $e->getMessage());
            dt_addr_json(503, ['success' => false, 'message' => 'Default shipping address was not changed because its audit event could not be confirmed.']);
        }
        $updatedAddressesStatus = 'unknown';
        $updatedAddresses = Auth::getCustomerAddresses($customerId, $updatedAddressesStatus);
        dt_addr_json(200, ['success' => true, 'message' => $updatedAddressesStatus === 'database' ? 'Default shipping destination updated successfully!' : 'Default shipping was updated, but the address list could not be confirmed.', 'addresses' => $updatedAddressesStatus === 'database' ? $updatedAddresses : null, 'addresses_status' => $updatedAddressesStatus]);
    }

    // ── 2C. SET AS DEFAULT BILLING ──
    if ($action === 'set_default_billing') {
        $addressId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        if ($addressId <= 0) {
            dt_addr_json(400, ['success' => false, 'message' => 'Valid address ID is required.']);
        }

        $audit = AuditManager::getInstance();
        if (!$audit->isAvailable()) dt_addr_json(503, ['success' => false, 'message' => 'Audit storage is unavailable; the billing address was not changed.']);
        try {
            Auth::ensureAddressTable($pdo);
            $fStmt = $pdo->prepare("SELECT `id`, `recipient_name`, `city`, `state`, `address_type`, `is_default` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? LIMIT 1");
            $fStmt->execute([$addressId, $customerId]);
            $addrRow = $fStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            if (!$addrRow) dt_addr_json(404, ['success' => false, 'message' => 'Address not found for this customer.']);

            $ownsTransaction = !$pdo->inTransaction();
            if ($ownsTransaction) $pdo->beginTransaction();
            if (!Auth::lockAddressBook($pdo, $customerId)) throw new \RuntimeException('Customer address book could not be locked.');
            $fStmt->execute([$addressId, $customerId]);
            $addrRow = $fStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            if (!$addrRow) throw new \RuntimeException('Billing address disappeared before the update.');
            $oldBillingCountStmt = $pdo->prepare("SELECT COUNT(*) FROM `addresses` WHERE `customer_id` = ? AND `address_type` = 'billing'");
            $oldBillingCountStmt->execute([$customerId]);
            $oldBillingCount = (int)$oldBillingCountStmt->fetchColumn();
            $unsetBilling = $pdo->prepare("UPDATE addresses SET address_type = 'shipping' WHERE customer_id = ? AND address_type = 'billing'");
            $unsetBilling->execute([$customerId]);
            $setBilling = $pdo->prepare("UPDATE addresses SET address_type = 'billing', is_default = 1 WHERE id = ? AND customer_id = ?");
            $setBilling->execute([$addressId, $customerId]);
            $verifyBilling = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? AND `address_type` = 'billing' AND `is_default` = 1 LIMIT 1");
            $verifyBilling->execute([$addressId, $customerId]);
            if ($verifyBilling->fetchColumn() === false) throw new \RuntimeException('Billing address update could not be confirmed.');

            $upCust = $pdo->prepare("
                UPDATE customers
                SET name = CASE WHEN ? != '' THEN ? ELSE name END,
                    city = CASE WHEN ? != '' THEN ? ELSE city END,
                    state = CASE WHEN ? != '' THEN ? ELSE state END
                WHERE id = ?
            ");
            $recName = (string)($addrRow['recipient_name'] ?? '');
            $cCity = (string)($addrRow['city'] ?? '');
            $cState = (string)($addrRow['state'] ?? '');
            $upCust->execute([$recName, $recName, $cCity, $cCity, $cState, $cState, $customerId]);

            $before = ['billing_address_count' => $oldBillingCount];
            $after = ['address_id' => $addressId, 'address_type' => 'billing', 'is_default' => 1, 'customer_identity_synced' => true];
            if (!dt_addr_record_change($pdo, $audit, $customerId, 'customer_billing_address_changed', $before, $after)) throw new \RuntimeException('Billing address audit could not be confirmed.');
            if ($ownsTransaction) $pdo->commit();
        } catch (\Throwable $e) {
            if (isset($ownsTransaction) && $ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('Admin billing address update failed: ' . $e->getMessage());
            dt_addr_json(503, ['success' => false, 'message' => 'Billing address was not changed because its audit event could not be confirmed.']);
        }
        $updatedAddressesStatus = 'unknown';
        $updatedAddresses = Auth::getCustomerAddresses($customerId, $updatedAddressesStatus);
        dt_addr_json(200, ['success' => true, 'message' => $updatedAddressesStatus === 'database' ? 'Registered GST billing address updated successfully!' : 'Billing address was updated, but the address list could not be confirmed.', 'addresses' => $updatedAddressesStatus === 'database' ? $updatedAddresses : null, 'addresses_status' => $updatedAddressesStatus]);
    }

    // ── 2D. DELETE ADDRESS ──
    if ($action === 'delete') {
        $addressId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        if ($addressId <= 0) {
            dt_addr_json(400, ['success' => false, 'message' => 'Valid address ID is required.']);
        }

        $audit = AuditManager::getInstance();
        if (!$audit->isAvailable()) dt_addr_json(503, ['success' => false, 'message' => 'Audit storage is unavailable; the address was not deleted.']);
        $ownsTransaction = !$pdo->inTransaction();
        try {
            Auth::ensureAddressTable($pdo);
            if ($ownsTransaction) $pdo->beginTransaction();
            if (!Auth::lockAddressBook($pdo, $customerId)) throw new \RuntimeException('Customer address book could not be locked.');
            $targetStmt = $pdo->prepare("SELECT `id`, `address_type`, `is_default` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? LIMIT 1");
            $targetStmt->execute([$addressId, $customerId]);
            $target = $targetStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            if (!$target) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                dt_addr_json(404, ['success' => false, 'message' => 'Address not found for this customer.']);
            }

            $isShippingAddress = strtolower((string)($target['address_type'] ?? '')) !== 'billing';
            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM addresses WHERE customer_id = ? AND address_type != 'billing'");
            $cntStmt->execute([$customerId]);
            $total = (int)$cntStmt->fetchColumn();
            if ($isShippingAddress && $total <= 1) {
                if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
                dt_addr_json(409, ['success' => false, 'message' => 'Keep at least one shipping address on the customer account.']);
            }

            $delStmt = $pdo->prepare("DELETE FROM addresses WHERE id = ? AND customer_id = ?");
            $delStmt->execute([$addressId, $customerId]);
            if ($delStmt->rowCount() !== 1) throw new \RuntimeException('Address deletion did not affect exactly one row.');
            if ($isShippingAddress && !empty($target['is_default'])) {
                $defaultStmt = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `customer_id` = ? AND `is_default` = 1 AND `address_type` != 'billing' ORDER BY `id` DESC LIMIT 1");
                $defaultStmt->execute([$customerId]);
                if ($defaultStmt->fetchColumn() === false) {
                    $replacementStmt = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `customer_id` = ? AND `address_type` != 'billing' ORDER BY `id` DESC LIMIT 1");
                    $replacementStmt->execute([$customerId]);
                    $replacementId = (int)$replacementStmt->fetchColumn();
                    if ($replacementId <= 0) throw new \RuntimeException('Replacement shipping address could not be found.');
                    $promoteStmt = $pdo->prepare("UPDATE `addresses` SET `is_default` = 1 WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing'");
                    $promoteStmt->execute([$replacementId, $customerId]);
                    $promoteVerify = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing' AND `is_default` = 1 LIMIT 1");
                    $promoteVerify->execute([$replacementId, $customerId]);
                    if ($promoteVerify->fetchColumn() === false) throw new \RuntimeException('Replacement default shipping address could not be confirmed.');
                }
            }
            $before = ['address_id' => $addressId, 'address_type' => (string)$target['address_type'], 'is_default' => (int)$target['is_default']];
            if (!dt_addr_record_change($pdo, $audit, $customerId, 'customer_address_deleted', $before, ['address_deleted' => true])) throw new \RuntimeException('Address deletion audit could not be confirmed.');
            if ($ownsTransaction) $pdo->commit();
        } catch (\Throwable $e) {
            if ($ownsTransaction && $pdo->inTransaction()) $pdo->rollBack();
            error_log('Admin customer address deletion failed: ' . $e->getMessage());
            dt_addr_json(503, ['success' => false, 'message' => 'Address was not deleted because its audit event could not be confirmed.']);
        }
        $updatedAddressesStatus = 'unknown';
        $updatedAddresses = Auth::getCustomerAddresses($customerId, $updatedAddressesStatus);
        dt_addr_json(200, ['success' => true, 'message' => $updatedAddressesStatus === 'database' ? 'Address removed successfully!' : 'Address was removed, but the updated list could not be confirmed.', 'addresses' => $updatedAddressesStatus === 'database' ? $updatedAddresses : null, 'addresses_status' => $updatedAddressesStatus]);
    }

    dt_addr_json(400, ['success' => false, 'message' => 'Unrecognized action: ' . htmlspecialchars($action)]);
}

dt_addr_json(405, ['success' => false, 'message' => 'Method not allowed.']);
