<?php
/**
 * api/auth.php — Authentication, Profile & Session Management REST API
 * DT Brand's & Jai Hanuman Tex
 */

require_once __DIR__ . '/cors.php';
cors_json();

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/CartManager.php';
require_once __DIR__ . '/../src/MarketingConsentManager.php';
require_once __DIR__ . '/../src/RateLimiter.php';
require_once __DIR__ . '/_guard.php';
require_once __DIR__ . '/auth_action.php';

use DTBrand\Auth;
use DTBrand\CartManager;
use DTBrand\Database;
use DTBrand\MarketingConsentManager;

try {
    Auth::initSession();
    $preAuthSessionId = session_id();
    $rawInput = file_get_contents('php://input');
    $decodedData = json_decode($rawInput, true);
    $jsonData = is_array($decodedData) ? $decodedData : [];
    $data = is_array($decodedData) ? $decodedData : $_POST;
    $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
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
    $requireTextFields = static function (array $payload, array $fields): bool {
        foreach ($fields as $field) {
            if (array_key_exists($field, $payload) && !is_string($payload[$field])) return false;
        }
        return true;
    };
    $customerSessionActions = ['me', 'update_profile', 'get_addresses', 'save_address', 'set_default_address', 'set_default_shipping', 'set_default', 'delete_address', 'delete', 'change_password', 'get_whatsapp_marketing_consent', 'set_whatsapp_marketing_consent'];
    if (in_array($action, $customerSessionActions, true) && !empty($_SESSION['user']['id'])) {
        $activeCustomer = dt_api_get_active_customer($_SESSION['user']);
        if ($activeCustomer === null) {
            Auth::logout();
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'account_inactive', 'message' => 'An active account is required for this action.']);
            exit;
        }
        $_SESSION['user'] = array_merge($_SESSION['user'], $activeCustomer);
        $_SESSION['user_type'] = (string)($activeCustomer['type'] ?? '');
    }
    $readActions = ['session', 'me', 'get_addresses'];
    $writeActions = [
        'login', 'register', 'logout', 'update_profile', 'save_address',
        'set_default_address', 'set_default_shipping', 'set_default',
        'delete_address', 'delete', 'change_password', 'forgot_password', 'reset_password', 'admin_login',
        'admin_forgot_password', 'admin_reset_password', 'set_whatsapp_marketing_consent'
    ];
    $readActions[] = 'get_whatsapp_marketing_consent';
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
    }

    $textFieldsByAction = [
        'login' => ['identity', 'phone', 'email', 'password'],
        'update_profile' => ['name', 'phone', 'email', 'city', 'state', 'gstin', 'gst_number', 'pan'],
        'change_password' => ['current_password', 'new_password'],
        'forgot_password' => ['identity', 'phone', 'email'],
        'reset_password' => ['token', 'new_password'],
        'admin_forgot_password' => ['email'],
        'admin_reset_password' => ['token', 'new_password'],
        'admin_login' => ['email', 'username', 'phone', 'identity', 'password']
    ];
    if (isset($textFieldsByAction[$action]) && !$requireTextFields($data, $textFieldsByAction[$action])) {
        $message = match ($action) {
            'login' => 'Sign-in fields must be plain text.',
            'update_profile' => 'Profile fields must be plain text.',
            'change_password' => 'Password fields must be plain text.',
            'forgot_password' => 'Account identity must be plain text.',
            'reset_password' => 'Password reset fields must be plain text.',
            'admin_forgot_password' => 'Administrator email must be plain text.',
            'admin_reset_password' => 'Administrator password reset fields must be plain text.',
            default => 'Administrative sign-in fields must be plain text.'
        };
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'invalid_field', 'message' => $message]);
        exit;
    }

    // Count only CSRF-valid write attempts, so third parties cannot exhaust an
    // address's login budget with unauthenticated cross-site form submissions.
    $authLimits = [
        'login' => [5, 15],
        'register' => [3, 60],
        'admin_login' => [5, 15],
        'forgot_password' => [2, 60],
        'reset_password' => [3, 60],
        'admin_forgot_password' => [2, 60],
        'admin_reset_password' => [3, 60],
    ];
    if (isset($authLimits[$action])) {
        $remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $rateLimitKey = filter_var($remoteIp, FILTER_VALIDATE_IP) ? $remoteIp : 'unknown';
        \RateLimiter::enforce($action, $rateLimitKey, $authLimits[$action][0], $authLimits[$action][1]);
    }

    if ($action === 'login') {
        // Accept any of the field names the storefront forms use for the
        // phone-or-email identity. Auth::login() resolves either against
        // customers.phone / customers.email.
        $phoneOrEmail = trim($data['identity'] ?? ($data['phone'] ?? ($data['email'] ?? '')));
        $password = $data['password'] ?? '';
        $res = Auth::login($phoneOrEmail, $password);
        if (!$res['success']) {
            http_response_code(401);
        } elseif (!empty($res['user']['id'])) {
            CartManager::mergeGuestCartToCustomer($preAuthSessionId, (int)$res['user']['id']);
        }
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'register') {
        $res = Auth::register($data);
        if (!$res['success']) {
            http_response_code(400);
        } elseif (!empty($res['user']['id'])) {
            CartManager::mergeGuestCartToCustomer($preAuthSessionId, (int)$res['user']['id']);
        }
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'logout') {
        Auth::logout();
        echo json_encode(['success' => true, 'message' => 'Logged out successfully.'], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'update_profile') {
        dt_api_require_csrf(null, $data);
        // The customer id comes from the SERVER session only. Never from the
        // request body — otherwise any visitor could edit anyone's profile by
        // posting a different id.
        $current = Auth::getCurrentUser();
        if ($current === null || empty($current['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Please sign in to update your profile.']);
            exit;
        }
        $profileData = [
            'name'  => trim($data['name'] ?? ''),
            'phone' => trim($data['phone'] ?? ''),
            'email' => trim($data['email'] ?? ''),
            'city'  => trim($data['city'] ?? ''),
            'state' => trim($data['state'] ?? '')
        ];
        if (array_key_exists('gstin', $data) || array_key_exists('gst_number', $data)) {
            $profileData['gstin'] = trim($data['gstin'] ?? $data['gst_number'] ?? '');
        }
        if (array_key_exists('pan', $data)) $profileData['pan'] = trim($data['pan']);
        $res = Auth::updateProfile((int)$current['id'], $profileData);
        if (!$res['success']) {
            http_response_code(400);
        } else {
            // Hand the refreshed session user back so the client can re-render
            // from server truth instead of guessing what was saved.
            $res['user'] = Auth::getCurrentUser();
        }
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'get_whatsapp_marketing_consent') {
        $current = Auth::getCurrentUser();
        if ($current === null || empty($current['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'authentication_required', 'message' => 'Please sign in to view your WhatsApp marketing preference.']);
            exit;
        }
        $manager = new MarketingConsentManager(Database::getConnection());
        $result = $manager->getWhatsAppMarketingConsent((int)$current['id']);
        if (!$result['success']) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'consent_storage_unavailable', 'message' => 'Your WhatsApp marketing preference could not be confirmed.']);
            exit;
        }
        echo json_encode($result);
        exit;
    }

    if ($action === 'set_whatsapp_marketing_consent') {
        $current = Auth::getCurrentUser();
        if ($current === null || empty($current['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'authentication_required', 'message' => 'Please sign in to update your WhatsApp marketing preference.']);
            exit;
        }
        $consentState = $data['consent_state'] ?? null;
        if (!is_string($consentState) || !in_array($consentState, ['opted_in', 'opted_out'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'invalid_consent_state', 'message' => 'Choose whether to receive promotional WhatsApp messages.']);
            exit;
        }
        $manager = new MarketingConsentManager(Database::getConnection());
        $result = $manager->setWhatsAppMarketingConsent((int)$current['id'], $consentState);
        if (!$result['success']) {
            $activeCustomerRequired = ($result['error'] ?? '') === 'active_customer_required';
            http_response_code($activeCustomerRequired ? 403 : 503);
            echo json_encode([
                'success' => false,
                'error' => $result['error'] ?? 'consent_storage_unavailable',
                'message' => $activeCustomerRequired
                    ? 'An active customer account is required to update this preference.'
                    : 'Your WhatsApp marketing preference could not be saved.'
            ]);
            exit;
        }
        echo json_encode($result);
        exit;
    }

    if ($action === 'get_addresses') {
        $current = Auth::getCurrentUser();
        if ($current === null || empty($current['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Please sign in to view saved addresses.']);
            exit;
        }
        $addressReadStatus = 'unknown';
        $addresses = Auth::getCustomerAddresses((int)$current['id'], $addressReadStatus);
        if ($addressReadStatus !== 'database') {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'address_data_unavailable', 'data_status' => $addressReadStatus, 'message' => 'Saved addresses could not be confirmed.']);
            exit;
        }
        echo json_encode(['success' => true, 'addresses' => $addresses], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'save_address') {
        dt_api_require_csrf(null, $data);
        $current = Auth::getCurrentUser();
        if ($current === null || empty($current['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Please sign in to save address.']);
            exit;
        }
        $targetId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        if ($targetId <= 0 || empty($data['id'])) {
            $data['is_new'] = true;
        }
        $res = Auth::saveAddress((int)$current['id'], $data);
        if (!$res['success']) {
            http_response_code(400);
        } else {
            $addressReadStatus = 'unknown';
            $refreshedAddresses = Auth::getCustomerAddresses((int)$current['id'], $addressReadStatus);
            $res['addresses'] = $addressReadStatus === 'database' ? $refreshedAddresses : null;
            $res['addresses_status'] = $addressReadStatus;
            if ($addressReadStatus !== 'database') $res['message'] = 'Address was saved, but the updated address list could not be confirmed.';
        }
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'set_default_address' || $action === 'set_default_shipping' || $action === 'set_default') {
        dt_api_require_csrf(null, $data);
        $current = Auth::getCurrentUser();
        if ($current === null || empty($current['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Please sign in to update default address.']);
            exit;
        }
        $addressId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        $type = strtolower(trim((string)($data['type'] ?? 'shipping')));
        if (!in_array($type, ['billing', 'shipping'], true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Address type must be billing or shipping.']);
            exit;
        }
        if ($addressId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Valid address ID is required.']);
            exit;
        }
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'The saved address could not be updated because the database is unavailable.']);
            exit;
        }
        try {
            Auth::ensureAddressTable($pdo);
            $pdo->beginTransaction();
            if (!Auth::lockAddressBook($pdo, (int)$current['id'])) throw new \RuntimeException('Customer address book could not be locked.');
            $targetStmt = $pdo->prepare("SELECT `id`, `address_type`, `recipient_name`, `city`, `state` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? LIMIT 1");
            $targetStmt->execute([$addressId, (int)$current['id']]);
            $target = $targetStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            if (!$target) {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'address_not_found', 'message' => 'Address not found for this account.']);
                exit;
            }

            if ($type === 'billing') {
                $pdo->prepare("UPDATE `addresses` SET `address_type` = 'shipping', `is_default` = 0 WHERE `customer_id` = ? AND `address_type` = 'billing' AND `id` != ?")
                    ->execute([(int)$current['id'], $addressId]);
                $setDefault = $pdo->prepare("UPDATE `addresses` SET `address_type` = 'billing', `is_default` = 1 WHERE `id` = ? AND `customer_id` = ?");
                $setDefault->execute([$addressId, (int)$current['id']]);
                $sync = $pdo->prepare("UPDATE `customers` SET `name` = CASE WHEN ? != '' THEN ? ELSE `name` END, `city` = CASE WHEN ? != '' THEN ? ELSE `city` END, `state` = CASE WHEN ? != '' THEN ? ELSE `state` END WHERE `id` = ?");
                $sync->execute([(string)($target['recipient_name'] ?? ''), (string)($target['recipient_name'] ?? ''), (string)($target['city'] ?? ''), (string)($target['city'] ?? ''), (string)($target['state'] ?? ''), (string)($target['state'] ?? ''), (int)$current['id']]);
            } else {
                if (strtolower((string)$target['address_type']) === 'billing') {
                    $pdo->rollBack();
                    http_response_code(400);
                    echo json_encode(['success' => false, 'error' => 'invalid_address_type', 'message' => 'Choose a shipping address to set the default shipping destination.']);
                    exit;
                }
                $pdo->prepare("UPDATE `addresses` SET `is_default` = 0 WHERE `customer_id` = ? AND `address_type` != 'billing'")
                    ->execute([(int)$current['id']]);
                $setDefault = $pdo->prepare("UPDATE `addresses` SET `is_default` = 1 WHERE `id` = ? AND `customer_id` = ? AND `address_type` != 'billing'");
                $setDefault->execute([$addressId, (int)$current['id']]);
            }
            $verify = $pdo->prepare("SELECT `id` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? AND `is_default` = 1 AND `address_type` = ? LIMIT 1");
            $verify->execute([$addressId, (int)$current['id'], $type === 'billing' ? 'billing' : $target['address_type']]);
            if ($verify->fetchColumn() === false) throw new \RuntimeException('Default address update could not be confirmed.');
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Customer default address update failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'address_update_failed', 'message' => 'The default address could not be updated. Try again shortly.']);
            exit;
        }
        $addressReadStatus = 'unknown';
        $addresses = Auth::getCustomerAddresses((int)$current['id'], $addressReadStatus);
        echo json_encode(['success' => true, 'message' => $addressReadStatus === 'database' ? 'Default ' . $type . ' address updated successfully.' : 'Default address updated, but its list could not be confirmed.', 'addresses' => $addressReadStatus === 'database' ? $addresses : null, 'addresses_status' => $addressReadStatus], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'delete_address' || $action === 'delete') {
        dt_api_require_csrf(null, $data);
        $current = Auth::getCurrentUser();
        if ($current === null || empty($current['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Please sign in to delete address.']);
            exit;
        }
        $addressId = (int)($data['id'] ?? ($data['address_id'] ?? 0));
        if ($addressId <= 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Valid address ID is required.']);
            exit;
        }
        $pdo = Database::getConnection();
        if ($pdo === null || Database::isMockMode()) {
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'database_unavailable', 'message' => 'The saved address could not be deleted because the database is unavailable.']);
            exit;
        }
        try {
            Auth::ensureAddressTable($pdo);
            $pdo->beginTransaction();
            if (!Auth::lockAddressBook($pdo, (int)$current['id'])) throw new \RuntimeException('Customer address book could not be locked.');
            $targetStmt = $pdo->prepare("SELECT `id`, `address_type`, `is_default` FROM `addresses` WHERE `id` = ? AND `customer_id` = ? LIMIT 1");
            $targetStmt->execute([$addressId, (int)$current['id']]);
            $target = $targetStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
            if (!$target || strtolower((string)$target['address_type']) === 'billing') {
                $pdo->rollBack();
                http_response_code(404);
                echo json_encode(['success' => false, 'error' => 'address_not_found', 'message' => 'Shipping address not found for this account.']);
                exit;
            }

            $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM addresses WHERE customer_id = ? AND address_type != 'billing'");
            $cntStmt->execute([(int)$current['id']]);
            if ((int)$cntStmt->fetchColumn() <= 1) {
                $pdo->rollBack();
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Cannot delete your only saved shipping address. A customer must have at least one registered address.']);
                exit;
            }

            $deleteStmt = $pdo->prepare("DELETE FROM addresses WHERE id = ? AND customer_id = ? AND address_type != 'billing'");
            $deleteStmt->execute([$addressId, (int)$current['id']]);
            if ($deleteStmt->rowCount() !== 1) throw new \RuntimeException('Address deletion did not affect exactly one row.');

            $defCheck = $pdo->prepare("SELECT COUNT(*) FROM addresses WHERE customer_id = ? AND is_default = 1 AND address_type != 'billing'");
            $defCheck->execute([(int)$current['id']]);
            if ((int)$defCheck->fetchColumn() === 0) {
                $pdo->prepare("UPDATE addresses SET is_default = 1 WHERE customer_id = ? AND address_type != 'billing' ORDER BY id DESC LIMIT 1")->execute([(int)$current['id']]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Customer address deletion failed: ' . $e->getMessage());
            http_response_code(503);
            echo json_encode(['success' => false, 'error' => 'address_delete_failed', 'message' => 'The address could not be deleted. Try again shortly.']);
            exit;
        }
        $addressReadStatus = 'unknown';
        $addresses = Auth::getCustomerAddresses((int)$current['id'], $addressReadStatus);
        echo json_encode(['success' => true, 'message' => $addressReadStatus === 'database' ? 'Address deleted successfully.' : 'Address deleted, but its list could not be confirmed.', 'addresses' => $addressReadStatus === 'database' ? $addresses : null, 'addresses_status' => $addressReadStatus], JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'change_password') {
        dt_api_require_csrf(null, $data);
        $current = Auth::getCurrentUser();
        if ($current === null || empty($current['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Please sign in to change your password.']);
            exit;
        }
        $res = Auth::changePassword(
            (int)$current['id'],
            (string)($data['current_password'] ?? ''),
            (string)($data['new_password'] ?? '')
        );
        if (!$res['success']) {
            http_response_code(400);
        }
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'forgot_password') {
        // The response never reveals whether a registered email matched.
        $identity = trim($data['identity'] ?? ($data['phone'] ?? ($data['email'] ?? '')));
        $res = Auth::requestPasswordReset($identity);
        if (!$res['success']) {
            http_response_code(($res['error'] ?? '') === 'password_reset_delivery_unavailable' ? 503 : 400);
        }
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'reset_password') {
        $token = trim($data['token'] ?? '');
        $newPassword = $data['new_password'] ?? '';
        if ($token === '' || $newPassword === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'reset_fields_required', 'message' => 'Reset token and new password are required.']);
            exit;
        }
        $res = Auth::resetPassword($token, $newPassword);
        if (!$res['success']) http_response_code(400);
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'admin_forgot_password') {
        $res = Auth::requestAdminPasswordReset(trim($data['email'] ?? ''));
        if (!$res['success']) {
            http_response_code(($res['error'] ?? '') === 'admin_password_reset_delivery_unavailable' ? 503 : 400);
        }
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'admin_reset_password') {
        $token = trim($data['token'] ?? '');
        $newPassword = $data['new_password'] ?? '';
        if ($token === '' || $newPassword === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'reset_fields_required', 'message' => 'Reset token and new password are required.']);
            exit;
        }
        $res = Auth::resetAdminPassword($token, $newPassword);
        if (!$res['success']) http_response_code(($res['error'] ?? '') === 'storage_unavailable' ? 503 : 400);
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'admin_login') {
        $email = trim($data['email'] ?? ($data['username'] ?? ($data['phone'] ?? ($data['identity'] ?? ''))));
        $password = $data['password'] ?? '';
        $res = Auth::adminLogin($email, $password);

        if (!$res['success']) {
            http_response_code(401);
        }
        echo json_encode($res, JSON_PRETTY_PRINT);
        exit;
    }

    if ($action === 'me') {
        $user = Auth::getCurrentUser();
        if ($user !== null) {
            $user = dt_api_get_active_customer($user);
            if ($user === null) Auth::logout();
        }
        if ($user === null) {
            http_response_code(401);
            echo json_encode(['success' => false, 'error' => 'unauthenticated', 'message' => 'Not authenticated.']);
        } else {
            echo json_encode(['success' => true, 'user' => $user], JSON_PRETTY_PRINT);
        }
        exit;
    }

    if ($action === 'session') {
        $user = Auth::getCurrentUser();
        if ($user && !empty($user['id'])) {
            $user = null;
            $pdo = Database::getConnection();
            if ($pdo !== null && !Database::isMockMode()) {
                try {
                    $stmt = $pdo->prepare("SELECT id, name, phone, email, type, tier, city, state, credit_limit, status, kyc_status FROM customers WHERE id = ? LIMIT 1");
                    $stmt->execute([(int)$_SESSION['user']['id']]);
                    $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                    if ($row && dt_api_customer_can_access_account($row)) {
                        $_SESSION['user'] = array_merge($_SESSION['user'], $row);
                        $_SESSION['user_type'] = (string)($row['type'] ?? '');
                        $user = $_SESSION['user'];
                    } else {
                        unset($_SESSION['user'], $_SESSION['user_type']);
                    }
                } catch (\Throwable $sessionError) {
                    error_log('DT auth session validation failed: ' . $sessionError->getMessage());
                    unset($_SESSION['user'], $_SESSION['user_type']);
                }
            } else {
                unset($_SESSION['user'], $_SESSION['user_type']);
            }
        }
        $isAdmin = dt_api_is_admin();
        $admin = $_SESSION['admin_user'] ?? ($_SESSION['admin'] ?? null);
        $csrfToken = Auth::generateCsrfToken();
        echo json_encode([
            'authenticated' => ($user !== null),
            'user' => $user,
            'admin_authenticated' => $isAdmin,
            'admin' => $admin,
            'csrf_token' => $csrfToken
        ], JSON_PRETTY_PRINT);
        exit;
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid auth action.']);

} catch (\Throwable $e) {
    // The raw exception text used to be returned as the JSON message, so any
    // schema or connection fault surfaced in the storefront's alert box as a
    // PDO string naming tables and columns. Log it, answer plainly.
    error_log('DT api/auth.php failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Something went wrong on our side. Please try again shortly, or message us on WhatsApp.']);
}
