<?php
/**
 * api/users.php — Compatibility API for administrative account management.
 * Mutations share AdminSecurityManager's validation, audit, and session cleanup.
 */

require_once __DIR__ . '/cors.php';
cors_json();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/AdminSecurityManager.php';
require_once __DIR__ . '/_guard.php';

use DTBrand\AdminSecurityManager;
use DTBrand\Database;

dt_api_require_admin('manage admin users');

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, OPTIONS');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET or POST for this endpoint.']);
    exit;
}
if ($method === 'POST') {
    dt_api_require_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null, $_POST);
}

$rawAction = $method === 'POST' ? ($_POST['action'] ?? '') : ($_GET['action'] ?? 'list');
if (!is_string($rawAction)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be plain text.']);
    exit;
}
$action = strtolower(trim($rawAction));
$sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? ''));
$currentAdminId = (int)($_SESSION['admin_user']['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? ($_SESSION['admin']['id'] ?? 0));
$adminName = (string)($_SESSION['admin_user']['name'] ?? 'Administrator');
$manager = AdminSecurityManager::getInstance();

if ($method === 'GET') {
    if ($action !== 'list') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'GET supports only the list action.']);
        exit;
    }
    if (Database::getConnection() === null || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'The account roster requires persistent database storage.']);
        exit;
    }
    $accounts = $manager->getAdminUsers();
    if ($manager->getReadStatus('admin_users') !== 'database') {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'account_data_unavailable', 'message' => 'The account roster could not be read from persistent storage.']);
        exit;
    }
    $sessionCountsStatus = $manager->getReadStatus('admin_session_counts');
    $superAdmins = 0;
    $staff = 0;
    $activeLast24h = 0;
    foreach ($accounts as $account) {
        if (($account['role'] ?? '') === 'super_admin') $superAdmins++;
        else $staff++;
        if (!empty($account['last_login']) && strtotime((string)$account['last_login']) > time() - 86400) $activeLast24h++;
    }
    echo json_encode([
        'success' => true,
        'count' => count($accounts),
        'super_admins' => $superAdmins,
        'staff' => $staff,
        'active_last_24h' => $activeLast24h,
        'session_counts_status' => $sessionCountsStatus,
        'data' => $accounts,
    ]);
    exit;
}

if ($sessionRole !== 'super_admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'forbidden', 'message' => 'Only a Super Admin may change staff accounts.']);
    exit;
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$result = null;
if ($action === 'create') {
    $result = $manager->createAdminUser($_POST, $adminName);
} elseif ($action === 'update') {
    if ($id === false || $id === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_id', 'message' => 'A valid account id is required.']);
        exit;
    }
    $hasStatus = array_key_exists('status', $_POST);
    $hasProfileFields = count(array_intersect(['name', 'email', 'phone', 'role'], array_keys($_POST))) > 0;
    if ($hasStatus && $hasProfileFields) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'separate_updates_required', 'message' => 'Update account details and status in separate requests. No changes were made.']);
        exit;
    }
    if ($hasStatus) {
        if (!is_string($_POST['status'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_input', 'message' => 'Status must be plain text.']);
            exit;
        }
        if ((int)$id === $currentAdminId && strtolower(trim($_POST['status'])) === 'inactive') {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'self_deactivation', 'message' => 'You cannot deactivate your own signed-in account.']);
            exit;
        }
        $result = $manager->setUserStatus((int)$id, $_POST['status'], $adminName);
    } else {
        if (!$hasProfileFields) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'no_changes', 'message' => 'Provide at least one account detail to update.']);
            exit;
        }
        $accounts = $manager->getAdminUsers();
        if ($manager->getReadStatus('admin_users') !== 'database') {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'account_data_unavailable', 'message' => 'The account could not be safely updated because the current record could not be read.']);
            exit;
        }
        $existing = null;
        foreach ($accounts as $account) {
            if ((int)($account['id'] ?? 0) === (int)$id) { $existing = $account; break; }
        }
        if ($existing === null) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'not_found', 'message' => 'No such account.']);
            exit;
        }
        $profile = [];
        foreach (['name', 'email', 'phone', 'role'] as $field) {
            $profile[$field] = array_key_exists($field, $_POST) ? $_POST[$field] : (string)($existing[$field] ?? '');
        }
        if (!is_string($profile['role'])) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_role', 'message' => 'Role must be plain text.']);
            exit;
        }
        if ((int)$id === $currentAdminId && strtolower(trim((string)$profile['role'])) !== 'super_admin') {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'self_role_change', 'message' => 'You cannot remove your own Super Admin role. Use another active Super Admin account to change ownership.']);
            exit;
        }
        $result = $manager->updateAdminUser((int)$id, $profile, $adminName);
        if (!empty($result['success'])) $result['id'] = (int)$id;
    }
} elseif ($action === 'reset_password') {
    if ($id === false || $id === null || !is_string($_POST['password'] ?? null)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_input', 'message' => 'A valid account id and password are required.']);
        exit;
    }
    $result = $manager->resetUserPassword((int)$id, $_POST['password'], $adminName);
} elseif ($action === 'delete') {
    if ($id === false || $id === null) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_id', 'message' => 'A valid account id is required.']);
        exit;
    }
    if ((int)$id === $currentAdminId) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'self_delete', 'message' => 'You cannot delete your own signed-in account.']);
        exit;
    }
    $result = $manager->deleteAdminUser((int)$id, $adminName);
    if (!empty($result['success'])) $result['id'] = (int)$id;
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Choose create, update, reset_password, or delete.']);
    exit;
}

if (!is_array($result) || empty($result['success'])) {
    $error = (string)($result['error'] ?? '');
    $message = strtolower((string)($result['message'] ?? ''));
    if ($error === 'storage_unavailable') http_response_code(503);
    elseif ($error === 'duplicate_email' || str_contains($message, 'last remaining') || str_contains($message, 'sole remaining') || str_contains($message, 'last active')) http_response_code(409);
    elseif (str_contains($message, 'not found')) http_response_code(404);
    elseif ($error === 'invalid_input') http_response_code(400);
    elseif (str_contains($message, 'could not')) http_response_code(500);
}
echo json_encode($result);
