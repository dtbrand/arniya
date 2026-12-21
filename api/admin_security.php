<?php
/**
 * api/admin_security.php — DT Brand's & Jai Hanuman Tex Admin Security & Roles REST API
 * Section 34: Admin Users / Roles / Permissions
 */

header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-Requested-With, X-CSRF-Token');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/../src/AdminSecurityManager.php';

use DTBrand\AdminSecurityManager;
use DTBrand\Database;

dt_api_require_admin('view admin users');

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST, OPTIONS');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET or POST for this endpoint.']);
    exit;
}

$rawAction = $_GET['action'] ?? $_POST['action'] ?? 'overview';
if (!is_string($rawAction) || strlen($rawAction) > 60) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Action must be bounded plain text.']);
    exit;
}
$action = strtolower(trim($rawAction));
$readActions = ['overview', 'stats', 'users', 'roles', 'role_permissions', 'permissions', 'sessions', 'login_audit', 'security_events', 'export_logs'];
$writeActions = ['create_user', 'update_user', 'toggle_user_status', 'reset_password', 'delete_user', 'save_permissions', 'revoke_session', 'revoke_all_other_sessions'];
if (!in_array($action, array_merge($readActions, $writeActions), true)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Unsupported admin security action.']);
    exit;
}
if ((in_array($action, $readActions, true) && $method !== 'GET')
    || (in_array($action, $writeActions, true) && $method !== 'POST')) {
    http_response_code(405);
    header('Allow: ' . (in_array($action, $readActions, true) ? 'GET' : 'POST') . ', OPTIONS');
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use the supported HTTP method for this admin security action.']);
    exit;
}
if ($method === 'POST') dt_api_require_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null, $_POST);

$sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? 'admin'));
$adminName = (string)($_SESSION['admin_user']['name'] ?? 'Administrator');
$currentAdminId = (int)($_SESSION['admin_user']['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? ($_SESSION['admin']['id'] ?? 0));
$adminSecurityTextFilters = [
    'type' => 20, 'category' => 40, 'severity' => 30, 'status' => 30,
    'search' => 200, 'role' => 100,
];
foreach ($adminSecurityTextFilters as $field => $maxLength) {
    $source = $field === 'role' ? ($_GET[$field] ?? ($_POST[$field] ?? null)) : ($_GET[$field] ?? null);
    if ($source !== null && (!is_string($source) || strlen($source) > $maxLength)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $field, 'message' => 'Admin security filter must be bounded plain text.']);
        exit;
    }
}

// These filters are interpolated into manager query parameters and pagination
// is converted to integers there. Validate the scalar form and useful bounds
// here so array-shaped or absurd values never reach those casts.
$adminSecurityNumericFilters = [
    'limit' => ['max_digits' => 3, 'min' => 1, 'max' => 500],
    'offset' => ['max_digits' => 10, 'min' => 0, 'max' => 1000000000],
];
foreach ($adminSecurityNumericFilters as $field => $bounds) {
    if (!array_key_exists($field, $_GET)) continue;
    $rawValue = $_GET[$field];
    if (!is_string($rawValue) || !preg_match('/^[0-9]{1,' . $bounds['max_digits'] . '}$/D', $rawValue)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $field, 'message' => 'Admin security pagination must be a bounded whole number.']);
        exit;
    }
    $numericValue = (int)$rawValue;
    if ($numericValue < $bounds['min'] || $numericValue > $bounds['max']) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $field, 'message' => 'Admin security pagination is outside the supported range.']);
        exit;
    }
    $_GET[$field] = $numericValue;
}

$adminSecurityEnumFilters = [
    'login_audit' => [
        'status' => ['', 'all', 'success', 'failed_password', 'account_inactive', 'user_not_found', 'session_revoked', 'rate_limited'],
    ],
    'security_events' => [
        'category' => ['', 'all', 'auth', 'permission_denied', 'session_revoked', 'role_changed', 'password_changed', 'account_created', 'account_deactivated', 'brute_force_alert', 'sensitive_export', 'security_policy'],
        'severity' => ['', 'all', 'info', 'warning', 'critical'],
    ],
    'export_logs' => [
        'status' => ['', 'all', 'success', 'failed_password', 'account_inactive', 'user_not_found', 'session_revoked', 'rate_limited'],
        'category' => ['', 'all', 'auth', 'permission_denied', 'session_revoked', 'role_changed', 'password_changed', 'account_created', 'account_deactivated', 'brute_force_alert', 'sensitive_export', 'security_policy'],
        'severity' => ['', 'all', 'info', 'warning', 'critical'],
    ],
];
foreach ($adminSecurityEnumFilters[$action] ?? [] as $field => $allowedValues) {
    if (!isset($_GET[$field])) continue;
    $normalizedValue = strtolower(trim($_GET[$field]));
    if (!in_array($normalizedValue, $allowedValues, true)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'invalid_query', 'field' => $field, 'message' => 'Choose a supported admin security filter value.']);
        exit;
    }
    $_GET[$field] = $normalizedValue;
}

$superAdminOnlyActions = ['export_logs', 'sessions', 'login_audit', 'security_events', 'revoke_session', 'revoke_all_other_sessions'];
if (in_array($action, $superAdminOnlyActions, true) && $sessionRole !== 'super_admin') {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => 'forbidden', 'message' => 'Super Admin access is required for this security action.']);
    exit;
}

$manager = AdminSecurityManager::getInstance();

// For CSV log export action
if ($action === 'export_logs') {
    $type = isset($_GET['type']) ? strtolower(trim((string)$_GET['type'])) : 'login';
    if (!in_array($type, ['login', 'events'], true)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_export_type', 'message' => 'Choose a supported audit export type.']);
        exit;
    }
    $statusResource = $type === 'events' ? 'security_events' : 'login_audit';
    $exportFilters = $type === 'events'
        ? ['category' => (string)($_GET['category'] ?? ''), 'severity' => (string)($_GET['severity'] ?? ''), 'limit' => 100]
        : ['status' => (string)($_GET['status'] ?? ''), 'search' => (string)($_GET['search'] ?? ''), 'limit' => 100];
    if (Database::getConnection() === null || Database::isMockMode()) {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'audit_storage_unavailable', 'message' => 'Audit export requires persistent database storage.']);
        exit;
    }
    if ($type === 'events') $manager->getSecurityEvents($exportFilters);
    else $manager->getLoginAudit($exportFilters);
    $readStatus = $manager->getReadStatus($statusResource);
    if ($readStatus !== 'database') {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'audit_data_unavailable', 'message' => 'Audit records could not be read from persistent storage.']);
        exit;
    }
    $csv = $manager->exportAuditCsv($type, $exportFilters);
    if ($csv === '') {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => 'audit_export_unavailable', 'message' => 'The complete filtered audit export could not be read.']);
        exit;
    }
    $filename = "security_{$type}_audit_" . date('Ymd_His') . ".csv";

    if (!headers_sent()) {
        header('Content-Type: text/csv; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        header('Cache-Control: max-age=0, no-cache, must-revalidate, proxy-revalidate');
    }
    echo $csv;
    exit;
}

if (!headers_sent()) {
    header('Content-Type: application/json; charset=utf-8');
}

try {
    switch ($action) {
        case 'overview':
        case 'stats':
            $overview = $manager->getSecurityOverview();
            echo json_encode(['success' => !empty($overview['data_live']), 'action' => $action, 'data_status' => !empty($overview['data_live']) ? 'database' : 'unavailable', 'data' => $overview]);
            break;

        case 'users':
            $users = $manager->getAdminUsers();
            $readStatus = $manager->getReadStatus('admin_users');
            $sessionCountsStatus = $manager->getReadStatus('admin_session_counts');
            if ($readStatus === 'query_error') http_response_code(503);
            echo json_encode(['success' => $readStatus !== 'query_error', 'action' => $action, 'data_status' => $readStatus, 'session_counts_status' => $sessionCountsStatus, 'count' => count($users), 'data' => $users]);
            break;

        case 'create_user':
            if ($sessionRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Only Super Admin may create new administrative staff accounts.']);
                break;
            }
            $res = $manager->createAdminUser($_POST, $adminName);
            if (($res['error'] ?? '') === 'storage_unavailable') http_response_code(503);
            echo json_encode($res);
            break;

        case 'update_user':
            if ($sessionRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Only Super Admin may modify administrative accounts.']);
                break;
            }
            $rawId = $_POST['id'] ?? null;
            $id = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            $requestedRole = $_POST['role'] ?? '';
            if ($id === false || !is_string($requestedRole)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_account_update', 'message' => 'Provide a valid account id and plain-text role.']);
                break;
            }
            if ((int)$id === $currentAdminId && trim($requestedRole) !== '' && strtolower(trim($requestedRole)) !== 'super_admin') {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'self_role_change', 'message' => 'You cannot remove your own Super Admin role. Use another active Super Admin account to change ownership.']);
                break;
            }
            $res = $manager->updateAdminUser($id, $_POST, $adminName);
            if (($res['error'] ?? '') === 'storage_unavailable') http_response_code(503);
            echo json_encode($res);
            break;

        case 'toggle_user_status':
            if ($sessionRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Only Super Admin may activate/deactivate accounts.']);
                break;
            }
            $rawId = $_POST['id'] ?? null;
            $id = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($id === false) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_account_id', 'message' => 'Provide a valid account id.']);
                break;
            }
            if ((int)$id === $currentAdminId) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'self_deactivation', 'message' => 'You cannot deactivate or reactivate your own signed-in account here.']);
                break;
            }
            $res = $manager->toggleUserStatus((int)$id, $adminName);
            if (($res['error'] ?? '') === 'storage_unavailable') http_response_code(503);
            echo json_encode($res);
            break;

        case 'reset_password':
            if ($sessionRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Only Super Admin may reset staff passwords.']);
                break;
            }
            $rawId = $_POST['id'] ?? null;
            $id = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            $newPass = $_POST['password'] ?? null;
            if ($id === false || !is_string($newPass)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_password_reset', 'message' => 'Provide a valid account id and plain-text password.']);
                break;
            }
            $res = $manager->resetUserPassword((int)$id, $newPass, $adminName);
            if (($res['error'] ?? '') === 'storage_unavailable') http_response_code(503);
            echo json_encode($res);
            break;

        case 'delete_user':
            if ($sessionRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Only Super Admin may delete staff accounts.']);
                break;
            }
            $rawId = $_POST['id'] ?? null;
            $id = is_string($rawId) ? filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            if ($id === false) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_account_id', 'message' => 'Provide a valid account id.']);
                break;
            }
            if ((int)$id === $currentAdminId) {
                echo json_encode(['success' => false, 'message' => 'You cannot delete your own active administrator account.']);
                break;
            }
            $res = $manager->deleteAdminUser((int)$id, $adminName);
            if (($res['error'] ?? '') === 'storage_unavailable') http_response_code(503);
            echo json_encode($res);
            break;

        case 'roles':
            $roles = $manager->getRoles();
            $readStatus = $manager->getReadStatus('roles');
            if ($readStatus === 'query_error') http_response_code(503);
            echo json_encode(['success' => $readStatus !== 'query_error', 'action' => $action, 'data_status' => $readStatus, 'data' => $roles]);
            break;

        case 'role_permissions':
            $roleSlug = strtolower(trim((string)($_GET['role'] ?? $_POST['role'] ?? 'admin')));
            if (!in_array($roleSlug, AdminSecurityManager::ADMIN_ROLES, true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_role', 'message' => 'Choose a supported administrative role.']);
                break;
            }
            $perms = $manager->getRolePermissions($roleSlug);
            $readStatus = $manager->getRolePermissionsReadStatus();
            if (in_array($readStatus, ['query_error', 'unavailable'], true)) http_response_code(503);
            echo json_encode(['success' => !in_array($readStatus, ['query_error', 'unavailable'], true), 'action' => $action, 'role' => $roleSlug, 'data_status' => $readStatus, 'data' => $perms]);
            break;

        case 'save_permissions':
            if ($sessionRole !== 'super_admin') {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Only Super Admin may modify the role permission matrix.']);
                break;
            }
            $rawRoleSlug = $_POST['role'] ?? null;
            if (!is_string($rawRoleSlug) || strlen($rawRoleSlug) > 32) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_role', 'message' => 'Choose a supported administrative role.']);
                break;
            }
            $roleSlug = strtolower(trim($rawRoleSlug));
            if (!in_array($roleSlug, AdminSecurityManager::ADMIN_ROLES, true)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_role', 'message' => 'Choose a supported administrative role.']);
                break;
            }
            if ($roleSlug === 'super_admin') {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'immutable_role', 'message' => 'The Super Admin permission matrix is immutable.']);
                break;
            }
            if (!array_key_exists('permissions', $_POST)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_permission_matrix', 'message' => 'Provide the permission matrix; use an empty JSON object to revoke all grants.']);
                break;
            }
            $rawMatrix = $_POST['permissions'];
            if (is_string($rawMatrix)) {
                if (strlen($rawMatrix) > 16384) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_permission_matrix', 'message' => 'Permission matrix exceeds the maximum supported size.']);
                    break;
                }
                $decodedMatrix = json_decode($rawMatrix, false, 4);
                if (!is_object($decodedMatrix) || json_last_error() !== JSON_ERROR_NONE) {
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_permission_matrix', 'message' => 'Permission matrix must be a JSON object containing module action lists.']);
                    break;
                }
                $rawMatrix = get_object_vars($decodedMatrix);
            }
            if (!is_array($rawMatrix)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_permission_matrix', 'message' => 'Permission matrix must be a JSON object.']);
                break;
            }
            $matrixShapeIsValid = count($rawMatrix) <= count(AdminSecurityManager::MODULES);
            foreach ($rawMatrix as $module => $actions) {
                if (!is_string($module) || !isset(AdminSecurityManager::MODULES[$module]) || !is_array($actions) || count($actions) > count(AdminSecurityManager::ACTIONS)) {
                    $matrixShapeIsValid = false;
                    break;
                }
            }
            if (!$matrixShapeIsValid) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_permission_matrix', 'message' => 'Permission matrix contains too many or unsupported module/action entries.']);
                break;
            }
            $res = $manager->saveRolePermissions($roleSlug, $rawMatrix, $adminName);
            if (in_array(($res['error'] ?? ''), ['storage_unavailable', 'persistence_failed'], true)) {
                http_response_code(503);
            } elseif (empty($res['success'])) {
                http_response_code(400);
                $res['error'] = $res['error'] ?? 'invalid_permission_matrix';
            }
            echo json_encode($res);
            break;

        case 'permissions':
            $all = $manager->getAllPermissions();
            echo json_encode(['success' => true, 'action' => $action, 'data' => $all]);
            break;

        case 'sessions':
            $sessions = $manager->getActiveSessions();
            $readStatus = $manager->getActiveSessionsReadStatus();
            if ($readStatus === 'query_error') http_response_code(503);
            echo json_encode(['success' => $readStatus !== 'query_error', 'demo' => $readStatus === 'demo', 'data_status' => $readStatus, 'action' => $action, 'count' => count($sessions), 'data' => $sessions]);
            break;

        case 'revoke_session':
            $sessionRecordIdRaw = $_POST['session_record_id'] ?? null;
            $sessionRecordId = $sessionRecordIdRaw === null
                ? null
                : (is_string($sessionRecordIdRaw) ? filter_var($sessionRecordIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false);
            $sessionId = $_POST['session_id'] ?? null;
            $validLegacySessionId = is_string($sessionId) && strlen($sessionId) <= 128 && preg_match('/\A[!-~]+\z/D', $sessionId) === 1;
            if (($sessionRecordIdRaw !== null && ($sessionRecordId === false || $sessionRecordId === null))
                || ($sessionRecordIdRaw === null && !$validLegacySessionId)) {
                http_response_code(400);
                echo json_encode(['success' => false, 'error' => 'invalid_session_reference', 'message' => 'Provide a valid saved session record id.']);
                break;
            }
            if (Database::getConnection() === null || Database::isMockMode()) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'The session was not revoked because persistent session storage is unavailable.']);
                break;
            }
            $ok = $sessionRecordId !== null
                ? $manager->revokeSessionByRecordId((int)$sessionRecordId, $adminName)
                : $manager->revokeSession($sessionId, $adminName);
            if (!$ok) http_response_code(404);
            echo json_encode(['success' => $ok, 'message' => $ok ? 'Session successfully terminated.' : 'No active matching session record was revoked.']);
            break;

        case 'revoke_all_other_sessions':
            $currentSessId = session_id();
            $count = $manager->revokeAllOtherAdminSessions($currentSessId, $adminName, $currentAdminId);
            if ($count === null) {
                http_response_code(503);
                echo json_encode(['success' => false, 'error' => 'storage_unavailable', 'message' => 'Sessions were not revoked because persistent session storage is unavailable.']);
            } else {
                echo json_encode(['success' => true, 'revoked_count' => $count, 'message' => "Terminated {$count} other active administrator session(s)."]);
            }
            break;

        case 'login_audit':
            $logins = $manager->getLoginAudit($_GET);
            $loginStats = $manager->getLoginStats();
            $auditStatus = $manager->getReadStatus('login_audit');
            $statsStatus = $manager->getReadStatus('login_stats');
            $readFailed = in_array('query_error', [$auditStatus, $statsStatus], true);
            if ($readFailed) http_response_code(503);
            echo json_encode(['success' => !$readFailed, 'action' => $action, 'data_status' => $auditStatus, 'stats_status' => $statsStatus, 'stats' => $loginStats, 'data' => $logins]);
            break;

        case 'security_events':
            $events = $manager->getSecurityEvents($_GET);
            $readStatus = $manager->getReadStatus('security_events');
            if ($readStatus === 'query_error') http_response_code(503);
            echo json_encode(['success' => $readStatus !== 'query_error', 'action' => $action, 'data_status' => $readStatus, 'count' => count($events), 'data' => $events]);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => "Unsupported action '{$action}'."]);
            break;
    }
} catch (\Throwable $e) {
    $requestId = 'admsec_' . bin2hex(random_bytes(6));
    error_log("[{$requestId}] Admin security API failure: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'server_exception',
        'message' => 'The request could not be completed. Please retry or contact support.',
        'request_id' => $requestId
    ]);
}
