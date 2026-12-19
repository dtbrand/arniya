<?php
/**
 * api/auth/index.php — Complete JSON REST Authentication Endpoint
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/../cors.php';
cors_json();

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/Auth.php';
require_once __DIR__ . '/../../src/CartManager.php';
require_once __DIR__ . '/../../src/RateLimiter.php';
require_once __DIR__ . '/../_guard.php';
require_once __DIR__ . '/../auth_action.php';

use DTBrand\Auth;
use DTBrand\CartManager;

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
Auth::initSession();
$preAuthSessionId = session_id();
$rawInput = file_get_contents('php://input');
$decodedData = json_decode($rawInput, true);
$jsonData = is_array($decodedData) ? $decodedData : [];
$data = is_array($decodedData) ? $decodedData : $_POST;
$actionResult = dt_auth_resolve_action($_GET, $_POST, $jsonData);
if ($actionResult['error'] !== null) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $actionResult['error'],
        'message' => $actionResult['error'] === 'conflicting_action'
            ? 'Authentication action selectors must match.'
            : 'Action must be bounded non-empty plain text.'
    ]);
    exit;
}
$action = $actionResult['action'];
$textFieldsByAction = [
    'register' => ['name', 'phone', 'email', 'password', 'type', 'city', 'state', 'business_name', 'company_name', 'gstin', 'pan'],
    'login' => ['identity', 'phone', 'email', 'password'],
    'admin_login' => ['email', 'password'],
    'update_profile' => ['name', 'phone', 'email', 'city', 'state', 'gstin', 'pan'],
    'change_password' => ['current_password', 'new_password'],
    'forgot_password' => ['identity', 'phone', 'email'],
    'reset_password' => ['token', 'new_password'],
    'admin_forgot_password' => ['email'],
    'admin_reset_password' => ['token', 'new_password'],
];
foreach (array_merge(['csrf_token', '_csrf'], $textFieldsByAction[$action] ?? []) as $field) {
    if (array_key_exists($field, $data) && !is_string($data[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'message' => 'Authentication fields must be plain text.']);
        exit;
    }
}
$writeActions = ['register', 'login', 'admin_login', 'logout', 'admin_logout', 'update_profile', 'change_password', 'forgot_password', 'reset_password', 'admin_forgot_password', 'admin_reset_password'];
$readActions = ['session', 'me'];
if (in_array($action, $writeActions, true)) {
    if ($method !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Authentication changes require POST.']);
        exit;
    }
    dt_api_require_csrf($data['csrf_token'] ?? null, $data);
} elseif (in_array($action, $readActions, true) && $method !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to read authentication state.']);
    exit;
} elseif (!in_array($action, array_merge($writeActions, $readActions), true)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_action', 'message' => 'Unknown authentication action.']);
    exit;
} elseif ($method !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['success' => false, 'error' => 'method_not_allowed', 'message' => 'Use GET to read authentication state.']);
    exit;
}
$clientIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

// Apply rate limiting based on action
if (in_array($action, ['login', 'register', 'forgot_password', 'reset_password', 'admin_login', 'admin_forgot_password', 'admin_reset_password'], true)) {
    $limits = [
        'login' => [5, 15],           // 5 attempts per 15 min
        'register' => [3, 60],        // 3 per hour
        'forgot_password' => [2, 60], // 2 per hour
        'reset_password' => [3, 60],  // 3 per hour
        'admin_login' => [5, 15],     // 5 per 15 min
        'admin_forgot_password' => [2, 60],
        'admin_reset_password' => [3, 60],
    ];
    
    if (isset($limits[$action])) {
        // RateLimiter is intentionally in the global namespace, unlike Auth.
        \RateLimiter::enforce($action, $clientIp, $limits[$action][0], $limits[$action][1]);
    }
}

switch ($action) {
    case 'session':
        $user = Auth::getCurrentUser();
        if ($user !== null) {
            $user = dt_api_get_active_customer($user);
            if ($user === null) Auth::logout();
        }
        $isAdmin = dt_api_is_admin();
        echo json_encode([
            'authenticated' => ($user !== null),
            'user' => $user,
            'admin_authenticated' => $isAdmin,
            'admin' => $isAdmin ? ($_SESSION['admin_user'] ?? ($_SESSION['admin'] ?? null)) : null,
            'csrf_token' => Auth::generateCsrfToken()
        ]);
        break;

    case 'register':
        $res = Auth::register($data);
        if (!$res['success']) {
            http_response_code(400);
        } elseif (!empty($res['user']['id'])) {
            CartManager::mergeGuestCartToCustomer($preAuthSessionId, (int)$res['user']['id']);
        }
        echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        break;

    case 'login':
        $identity = $data['identity'] ?? $data['phone'] ?? $data['email'] ?? '';
        $password = $data['password'] ?? '';
        $res = Auth::login($identity, $password);
        if (!$res['success']) {
            http_response_code(401);
        } elseif (!empty($res['user']['id'])) {
            CartManager::mergeGuestCartToCustomer($preAuthSessionId, (int)$res['user']['id']);
        }
        echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        break;

    case 'admin_login':
        $email = $data['email'] ?? '';
        $password = $data['password'] ?? '';
        $res = Auth::adminLogin($email, $password);
        if (!$res['success']) {
            http_response_code(401);
        }
        echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        break;

    case 'logout':
        Auth::logout();
        echo json_encode(['success' => true, 'message' => 'Logged out successfully']);
        break;

    case 'admin_logout':
        Auth::adminLogout();
        echo json_encode(['success' => true, 'message' => 'Admin logged out successfully']);
        break;

    case 'me':
        $user = Auth::getCurrentUser();
        if ($user !== null) {
            $user = dt_api_get_active_customer($user);
            if ($user === null) {
                Auth::logout();
            }
        }
        if ($user) {
            echo json_encode(['success' => true, 'user' => $user]);
        } else {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Not authenticated']);
        }
        break;

    case 'update_profile':
        $user = Auth::getCurrentUser();
        if ($user !== null) {
            $user = dt_api_get_active_customer($user);
            if ($user === null) Auth::logout();
        }
        if (!$user) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Authentication required']);
            break;
        }
        if (array_key_exists('gst_verified', $data)) {
            http_response_code(400);
            echo json_encode([
                'success' => false,
                'error' => 'admin_verification_required',
                'message' => 'GSTIN verification can only be changed through the administrator review workflow.'
            ]);
            break;
        }
        $profileFields = ['name', 'phone', 'email', 'city', 'state', 'gstin', 'pan'];
        $profileData = [];
        foreach ($profileFields as $field) {
            if (array_key_exists($field, $data)) {
                $profileData[$field] = trim($data[$field]);
            }
        }
        $res = Auth::updateProfile((int)$user['id'], $profileData);
        if (empty($res['success'])) http_response_code(400);
        echo json_encode($res);
        break;

    case 'change_password':
        $user = Auth::getCurrentUser();
        if ($user !== null) {
            $user = dt_api_get_active_customer($user);
            if ($user === null) Auth::logout();
        }
        if (!$user) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Authentication required']);
            break;
        }
        $current = $data['current_password'] ?? '';
        $new = $data['new_password'] ?? '';
        $res = Auth::changePassword($user['id'], $current, $new);
        if (!$res['success']) {
            http_response_code(400);
        }
        echo json_encode($res);
        break;

    case 'forgot_password':
        $identity = $data['identity'] ?? $data['phone'] ?? $data['email'] ?? '';
        $res = Auth::requestPasswordReset($identity);
        if (!$res['success']) {
            http_response_code(($res['error'] ?? '') === 'password_reset_delivery_unavailable' ? 503 : 400);
        }
        echo json_encode($res);
        break;

    case 'reset_password':
        $token = trim($data['token'] ?? '');
        $newPassword = $data['new_password'] ?? '';
        
        if (empty($token) || empty($newPassword)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Token and new password are required.']);
            break;
        }
        
        $res = Auth::resetPassword($token, $newPassword);
        if (!$res['success']) {
            http_response_code(400);
        }
        echo json_encode($res);
        break;

    case 'admin_forgot_password':
        $res = Auth::requestAdminPasswordReset(trim($data['email'] ?? ''));
        if (!$res['success']) {
            http_response_code(($res['error'] ?? '') === 'admin_password_reset_delivery_unavailable' ? 503 : 400);
        }
        echo json_encode($res);
        break;

    case 'admin_reset_password':
        $token = trim($data['token'] ?? '');
        $newPassword = $data['new_password'] ?? '';
        if ($token === '' || $newPassword === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'reset_fields_required', 'message' => 'Reset token and new password are required.']);
            break;
        }
        $res = Auth::resetAdminPassword($token, $newPassword);
        if (!$res['success']) http_response_code(($res['error'] ?? '') === 'storage_unavailable' ? 503 : 400);
        echo json_encode($res);
        break;

    default:
        $currentUser = Auth::getCurrentUser();
        if ($currentUser !== null) {
            $currentUser = dt_api_get_active_customer($currentUser);
            if ($currentUser === null) Auth::logout();
        }
        echo json_encode([
            'success' => true,
            'message' => 'Auth API ready',
            'logged_in' => ($currentUser !== null),
            'current_user' => $currentUser
        ]);
        break;
}
exit;
