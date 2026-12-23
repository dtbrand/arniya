<?php
/**
 * api/_guard.php — Admin authorisation guard for JSON API endpoints.
 * DT Brand's & Jai Hanuman Tex
 *
 * The admin console pages are protected by admin/includes/adminguard.php, which
 * redirects a browser to /admin/login.php. That is the wrong behaviour for an
 * API: a fetch() would silently receive a login page as its "JSON" response.
 * This guard is the API-shaped equivalent — it answers 401 with a JSON body and
 * stops the script.
 *
 * Every endpoint that can WRITE admin-owned data must call dt_api_require_admin()
 * before doing so. Endpoints that mix public reads with admin writes (products,
 * coupons) call it per action rather than at the top of the file, so the
 * storefront keeps working.
 *
 * It reads the same session keys the console guard sets, so one admin login
 * covers both.
 */

if (!function_exists('dt_api_is_admin')) {
    /**
     * True only when this request carries a real, logged-in admin session.
     */
    function dt_api_is_admin(): bool
    {
        // 1. Ensure centralized session configuration is loaded
        $sessConfig = __DIR__ . '/../config/session.php';
        if (file_exists($sessConfig)) {
            require_once $sessConfig;
        }

        if (function_exists('dt_session_start')) {
            dt_session_start();
        } elseif (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        // 2. Check standard admin session indicators.
        $isAdmin = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
            || !empty($_SESSION['admin_user']['id'])
            || (!empty($_SESSION['admin']) && is_array($_SESSION['admin']))
            || !empty($_SESSION['admin_user_id'])
            || !empty($_SESSION['admin_id']);

        // 3. Check if standard PHPSESSID has the session if different session_name was active
        if (!empty($_COOKIE['PHPSESSID']) && session_name() !== 'PHPSESSID') {
            $currName = session_name();
            @session_write_close();
            session_name('PHPSESSID');
            @session_start();
            $isAdmin = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
                 || (!empty($_SESSION['admin_user']['id']))
                 || (!empty($_SESSION['admin']) && is_array($_SESSION['admin']))
                 || !empty($_SESSION['admin_user_id'])
                 || !empty($_SESSION['admin_id']);
            if (!$isAdmin) {
                @session_write_close();
                session_name($currName);
                @session_start();
            }
        }

        if (!$isAdmin) return false;
        require_once __DIR__ . '/../src/AdminSecurityManager.php';
        $valid = \DTBrand\AdminSecurityManager::validateCurrentAdminSession();
        if (!$valid) {
            unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_role'], $_SESSION['admin_user_id'], $_SESSION['admin_id']);
            @session_regenerate_id(true);
        }
        return $valid;
    }
}

if (!function_exists('dt_api_require_admin')) {
    /** Resolve an admin API path to the permission module it controls. */
    function dt_api_permission_module(): ?string
    {
        $path = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $path = preg_replace('~^.*?/api/~', '', $path) ?? '';
        $path = strtolower(trim($path, '/'));
        $routes = [
            'admin_security.php' => 'users', 'users.php' => 'users', 'download_product_media.php' => 'products',
            'products.php' => 'products', 'search.php' => 'products', 'products/index.php' => 'products', 'products/import.php' => 'products', 'products/export.php' => 'products', 'pricing.php' => 'products',
            'attributes.php' => 'products', 'brands.php' => 'products', 'categories.php' => 'products', 'categories/index.php' => 'products',
            'variants.php' => 'products', 'upload.php' => 'products', 'media/index.php' => 'products', 'media/delete.php' => 'products',
            'orders.php' => 'orders', 'orders/index.php' => 'orders', 'returns.php' => 'orders', 'customers.php' => 'customers', 'customers/index.php' => 'customers', 'customer_notes.php' => 'customers',
            'payment/create_order.php' => 'payments', 'payment/verify.php' => 'payments', 'payments/upi_status.php' => 'payments',
            'customer_addresses.php' => 'customers', 'coupons.php' => 'coupons',
            'shipping.php' => 'shipping', 'shipping/index.php' => 'shipping', 'shipping/test.php' => 'shipping',
            'payments/upi_verify.php' => 'payments', 'reviews.php' => 'reviews',
            'payment/admin_save.php' => 'integrations', 'payment/test_webhook.php' => 'payments',
            'content.php' => 'marketing', 'notifications.php' => 'notifications', 'notifications/index.php' => 'notifications', 'whatsapp.php' => 'notifications', 'whatsapp/index.php' => 'notifications',
            'whatsapp/audience.php' => 'customers', 'whatsapp/inbox.php' => 'customers', 'integrations.php' => 'integrations',
            'reports.php' => 'reports', 'settings.php' => 'system', 'system.php' => 'system',
            'audit.php' => 'system',
            'system/backup.php' => 'system', 'backup_download.php' => 'system',
            'db_audit.php' => 'system', 'db_health.php' => 'system', 'db_optimize.php' => 'system',
            'developer.php' => 'system', 'seed_demo_catalog.php' => 'products'
        ];
        return $routes[$path] ?? null;
    }

    /** Infer the least-privilege action represented by this request. */
    function dt_api_request_hint($value): string
    {
        return is_string($value) ? $value : '';
    }

    function dt_api_permission_action(string $what): string
    {
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $intent = strtolower(implode(' ', array_filter([
            $what,
            dt_api_request_hint($_GET['action'] ?? ''),
            dt_api_request_hint($_POST['action'] ?? ''),
            dt_api_request_hint($_POST['operation'] ?? ''),
            dt_api_request_hint($_POST['op'] ?? '')
        ])));
        if (preg_match('~manage[_ -]?expenses|operating expenses~i', $intent)) return 'manage_expenses';
        if (in_array($method, ['GET', 'HEAD'], true)) {
            $readIntent = strtolower(dt_api_request_hint($_GET['action'] ?? '')) . ' ' . strtolower($what);
            if (preg_match('~export|download~i', $readIntent)) return 'export';
            if (preg_match('~import~i', $readIntent)) return 'import';
            if (preg_match('~audit~i', $readIntent)) return 'view_logs';
            return 'view';
        }
        $rules = [
            'export|download' => 'export', 'import' => 'import',
            'purge|retention' => 'delete',
            'refund' => 'refund', 'adjust[_ -]?stock|stock[_ -]?adjust' => 'adjust_stock',
            'adjust[_ -]?balance' => 'adjust_balance',
            'manage[_ -]?expenses|operating expenses' => 'manage_expenses',
            'publish' => 'publish',
            'approve|reject|deny|moderate|verify|resolve|mark[_ -]?paid|schedule return|record return|complete return inspection' => 'approve',
            'manage[_ -]?users|admin users|staff accounts' => 'manage_users',
            'manage[_ -]?settings|settings|configuration|developer console|database|security tools|system governance' => 'manage_settings',
            'manage[_ -]?integrations|integrations|webhook' => 'manage_integrations',
            'view[_ -]?audit|audit ledger|audit logs|audit log' => 'view_logs',
            'restore|unarchive' => 'restore',
            'delete|remove|bulk delete' => 'delete',
            'archive' => 'archive',
            'create|add|new|insert' => 'create',
            'update|edit|save|change|reply|note|address|status|rate|zone|label|test' => 'edit'
        ];
        foreach ($rules as $pattern => $action) {
            if (preg_match('~' . $pattern . '~i', $intent)) return $action;
        }
        return $method === 'GET' || $method === 'HEAD' ? 'view' : ($method === 'DELETE' ? 'delete' : 'edit');
    }

    /** Resolve audit reads only to modules whose RBAC matrix defines view_logs. */
    function dt_api_permission_action_for_module(string $module, string $what): string
    {
        $action = dt_api_permission_action($what);
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($module === 'system' && in_array($method, ['GET', 'HEAD'], true) && $action !== 'export') {
            // System pages are guarded by view_logs; keep their read APIs aligned
            // while retaining stricter permissions for exports and all writes.
            return 'view_logs';
        }
        if ($action === 'view_logs' && !in_array($module, ['system', 'reviews'], true)) {
            // Module audit pages are already guarded by that module's view access.
            return 'view';
        }
        return $action;
    }

    /** Stop with JSON 401/403 unless the admin has the required permission. */
    function dt_api_require_admin(string $what = '', ?string $moduleOverride = null): void
    {
        $authorized = dt_api_is_admin();
        $status = 401;
        $error = 'unauthorized';
        $message = 'Admin sign-in required' . ($what !== '' ? ' to ' . $what : '') . '. Please sign in at /admin/login.php and try again.';
        if ($authorized) {
            $module = $moduleOverride ?? dt_api_permission_module();
            $action = $module !== null ? dt_api_permission_action_for_module($module, $what) : dt_api_permission_action($what);
            $authorized = $module !== null && \DTBrand\AdminSecurityManager::checkCurrentPermission($module, $action);
            if (!$authorized) {
                $status = 403;
                $error = 'forbidden';
                $message = 'Your admin role does not have permission to ' . ($what !== '' ? $what : 'perform this action') . '.';
            }
        }
        if ($authorized) return;

        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'error'   => $error,
            'message' => $message
        ]);
        exit;
    }
}

if (!function_exists('dt_api_require_csrf')) {
    /**
     * Enforce CSRF token verification on mutating requests.
     * Checks input payload ('csrf_token', '_csrf'), POST params, or HTTP headers.
     */
    function dt_api_require_csrf($token = null, ?array $payload = null): void
    {
        $sessConfig = __DIR__ . '/../config/session.php';
        if (file_exists($sessConfig)) {
            require_once $sessConfig;
        }

        $tokenCandidates = [
            $token,
            $payload['csrf_token'] ?? null,
            $payload['_csrf'] ?? null,
            $_POST['csrf_token'] ?? null,
            $_POST['_csrf'] ?? null,
            $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null,
            $_SERVER['HTTP_X_XSRF_TOKEN'] ?? null,
        ];
        $token = null;
        foreach ($tokenCandidates as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                $token = $candidate;
                break;
            }
        }

        $isValid = false;
        if (function_exists('dt_csrf_validate')) {
            $isValid = dt_csrf_validate($token);
        } elseif (class_exists('DTBrand\\Auth')) {
            $isValid = \DTBrand\Auth::validateCsrfToken($token);
        } elseif (!empty($_SESSION['csrf_token']) && !empty($token)) {
            $isValid = hash_equals((string)$_SESSION['csrf_token'], (string)$token);
        }

        if ($isValid) {
            return;
        }

        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'error'   => 'csrf_invalid',
            'message' => 'Invalid or missing CSRF security token. Please refresh and try again.'
        ]);
        exit;
    }
}

if (!function_exists('dt_api_error_response')) {
    /**
     * Return a standardized, safe JSON error response for uncaught exceptions.
     * Generates a correlation request ID, logs diagnostic details internally,
     * and guarantees that database credentials, SQL queries, and filesystem paths
     * are never leaked to the public response.
     */
    function dt_api_error_response(\Throwable $e, int $httpCode = 500, string $context = '', bool $exit = true): void
    {
        $requestId = 'req_' . substr(md5(uniqid((string)mt_rand(), true)), 0, 12);
        error_log("[{$requestId}] API Error in {$context}: " . $e->getMessage() . " at " . $e->getFile() . ":" . $e->getLine());

        if (!headers_sent()) {
            http_response_code($httpCode);
            header('Content-Type: application/json; charset=utf-8');
        }

        echo json_encode([
            'success'    => false,
            'error'      => 'server_error',
            'message'    => 'An unexpected system error occurred. Please try again shortly, or message our official WhatsApp concierge at +91 70463 63528.',
            'request_id' => $requestId
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if ($exit) {
            exit;
        }
    }
}

if (!function_exists('dt_api_normalize_role')) {
    /**
     * Canonicalize customer account roles across aliases.
     */
    function dt_api_normalize_role(?string $role): string
    {
        $r = strtolower(trim((string)$role));
        if ($r === 'wholesaler') {
            return 'wholesale';
        }
        if ($r === 'customer') {
            return 'retail';
        }
        return $r;
    }
}

if (!function_exists('dt_api_resolve_customer_role')) {
    /**
     * Resolve pricing role from the active customer row, never from stale session claims.
     * A missing row, inactive account, or database error receives customer pricing.
     */
    function dt_api_resolve_customer_role(?array $user): string
    {
        $customer = dt_api_get_active_customer($user);
        if ($customer === null) return is_array($user) && (int)($user['id'] ?? 0) > 0 ? 'customer' : 'guest';
        try {
            $role = dt_api_normalize_role((string)($customer['type'] ?? ''));
            return in_array($role, ['retail', 'retailer', 'wholesale', 'reseller'], true) ? $role : 'customer';
        } catch (\Throwable $e) { return 'customer'; }
    }
}

if (!function_exists('dt_api_customer_can_access_account')) {
    /** Return whether a saved customer row is eligible for authenticated access. */
    function dt_api_customer_can_access_account(array $customer): bool
    {
        if (strtolower(trim((string)($customer['status'] ?? ''))) !== 'active') return false;
        $type = strtolower(trim((string)($customer['type'] ?? '')));
        $requiresVerifiedKyc = in_array($type, ['wholesale', 'retailer', 'reseller'], true);
        return !$requiresVerifiedKyc
            || strtolower(trim((string)($customer['kyc_status'] ?? 'unverified'))) === 'verified';
    }
}

if (!function_exists('dt_api_get_active_customer')) {
    /** Return refreshed identity only for a live active customer; null fails closed. */
    function dt_api_get_active_customer(?array $user): ?array
    {
        $userId = is_array($user) ? (int)($user['id'] ?? 0) : 0;
        if ($userId <= 0) return null;
        require_once __DIR__ . '/../src/Database.php';
        require_once __DIR__ . '/../src/Auth.php';
        $pdo = \DTBrand\Database::getConnection();
        if ($pdo === null || \DTBrand\Database::isMockMode()) return null;
        try {
            $stmt = $pdo->prepare("SELECT id, type, status, kyc_status, phone, password_hash FROM customers WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row || !\DTBrand\Auth::customerSessionCredentialMatches($user, (string)($row['password_hash'] ?? ''))
                || !dt_api_customer_can_access_account($row)) {
                if (is_array($_SESSION['user'] ?? null) && (int)($_SESSION['user']['id'] ?? 0) === $userId) {
                    unset($_SESSION['user'], $_SESSION['user_type'], $_SESSION['customer_credential_fingerprint']);
                }
                return null;
            }
            unset($row['password_hash']);
            return array_merge($user, $row);
        } catch (\Throwable $e) {
            error_log('Active customer session check failed: ' . $e->getMessage());
            return null;
        }
    }
}

if (!function_exists('dt_api_require_customer')) {
    /**
     * Require an authenticated, active customer session backed by live DB row.
     * Halts with 401/403 JSON when unauthenticated or inactive.
     */
    function dt_api_require_customer(bool $requireActive = true): array
    {
        $sessConfig = __DIR__ . '/../config/session.php';
        if (file_exists($sessConfig)) {
            require_once $sessConfig;
        }
        if (function_exists('dt_session_start')) {
            dt_session_start();
        } elseif (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }

        $user = $_SESSION['user'] ?? null;
        $userId = is_array($user) ? (int)($user['id'] ?? 0) : 0;
        if ($userId <= 0) {
            if (!headers_sent()) {
                http_response_code(401);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success' => false,
                'error'   => 'unauthorized',
                'message' => 'Authentication required. Please sign in to continue.'
            ]);
            exit;
        }

        $respond = static function (int $status, string $error, string $message, bool $clearSession = false): void {
            if ($clearSession) unset($_SESSION['user'], $_SESSION['user_type']);
            if (!headers_sent()) {
                http_response_code($status);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['success' => false, 'error' => $error, 'message' => $message]);
            exit;
        };

        require_once __DIR__ . '/../src/Database.php';
        require_once __DIR__ . '/../src/Auth.php';
        $pdo = \DTBrand\Database::getConnection();
        if ($pdo === null || \DTBrand\Database::isMockMode()) {
            $respond(503, 'customer_store_unavailable', 'Customer account status could not be verified. Please try again shortly.');
        }

        try {
            $stmt = $pdo->prepare("SELECT id, name, business_name, phone, email, type, city, state, tier, gstin, gst_verified, pan, kyc_status, credit_limit, outstanding_balance, commission_rate, status, password_hash FROM customers WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                $respond(401, 'account_not_found', 'Account session is no longer valid. Please sign in again.', true);
            }
            if (!\DTBrand\Auth::customerSessionCredentialMatches($user, (string)($row['password_hash'] ?? ''))) {
                unset($_SESSION['customer_credential_fingerprint']);
                $respond(401, 'session_revoked', 'Your password changed after this session was created. Sign in again to continue.', true);
            }
            unset($row['password_hash']);
            if ($requireActive && strtolower((string)($row['status'] ?? '')) !== 'active') {
                $respond(403, 'account_inactive', 'Your account is currently ' . ($row['status'] ?? 'inactive') . '. Contact support to reactivate.', true);
            }
            if ($requireActive && in_array(strtolower((string)($row['type'] ?? '')), ['wholesale', 'retailer', 'reseller'], true)
                && strtolower((string)($row['kyc_status'] ?? 'unverified')) !== 'verified') {
                $respond(403, 'trade_kyc_required', 'Trade access is unavailable until your business KYC is verified.', true);
            }
            $_SESSION['user'] = array_merge($user, [
                'id'                  => (int)$row['id'],
                'name'                => (string)$row['name'],
                'business_name'       => (string)($row['business_name'] ?? ''),
                'phone'               => (string)$row['phone'],
                'email'               => (string)($row['email'] ?? ''),
                'type'                => (string)($row['type'] ?? 'retail'),
                'city'                => (string)($row['city'] ?? ''),
                'state'               => (string)($row['state'] ?? ''),
                'tier'                => (string)($row['tier'] ?? 'Standard'),
                'gstin'               => (string)($row['gstin'] ?? ''),
                'gst_verified'        => (bool)($row['gst_verified'] ?? false),
                'pan'                 => (string)($row['pan'] ?? ''),
                'kyc_status'          => (string)($row['kyc_status'] ?? 'unverified'),
                'credit_limit'        => (float)($row['credit_limit'] ?? 0),
                'outstanding_balance' => (float)($row['outstanding_balance'] ?? 0),
                'commission_rate'     => (float)($row['commission_rate'] ?? 0),
                'status'              => (string)($row['status'] ?? 'active'),
            ]);
            $_SESSION['user_type'] = $_SESSION['user']['type'];
            return $_SESSION['user'];
        } catch (\Throwable $e) {
            error_log('dt_api_require_customer DB error: ' . $e->getMessage());
            $respond(503, 'customer_store_unavailable', 'Customer account status could not be verified. Please try again shortly.');
        }
    }
}

if (!function_exists('dt_api_require_role')) {
    /** Require one explicit RBAC module permission for an authenticated admin. */
    function dt_api_require_module_permission(string $module, string $action, string $what = ''): void
    {
        if (!dt_api_is_admin()) {
            return;
        }
        if (\DTBrand\AdminSecurityManager::checkCurrentPermission($module, $action)) {
            return;
        }
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode([
            'success' => false,
            'error' => 'forbidden',
            'message' => 'Your admin role does not have permission to ' . ($what !== '' ? $what : 'access this resource') . '.'
        ]);
        exit;
    }

    /**
     * Enforce that the caller holds one of the allowed B2B/customer roles (or admin if $allowAdmin).
     * Returns authenticated user/admin context array; halts with 401/403 JSON otherwise.
     */
    function dt_api_require_role(array $allowedRoles, string $what = '', bool $allowAdmin = true): array
    {
        if ($allowAdmin && dt_api_is_admin()) {
            $script = strtolower(str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '')));
            if (preg_match('~/(?:wholesale|retailer|reseller)\.php$~', $script)) {
                $intent = strtolower($what . ' ' . dt_api_request_hint($_GET['action'] ?? '') . ' ' . dt_api_request_hint($_POST['action'] ?? ''));
                if (preg_match('~order~', $intent)) {
                    $module = 'orders';
                } elseif (preg_match('~wallet~', $intent)) {
                    $module = 'payments';
                } elseif (preg_match('~catalog|rate sheet|export~', $intent)) {
                    $module = 'products';
                } else {
                    $module = 'customers';
                }
                $permissionAction = dt_api_permission_action($what);
                dt_api_require_module_permission($module, $permissionAction, $what);
            }
            return [
                'id'       => (int)($_SESSION['admin_user']['id'] ?? ($_SESSION['admin_user_id'] ?? 0)),
                'type'     => 'admin',
                'is_admin' => true,
            ];
        }

        $user = dt_api_require_customer(true);
        $rawType = strtolower(trim((string)($user['type'] ?? '')));
        $normType = dt_api_normalize_role($rawType);

        $permitted = false;
        foreach ($allowedRoles as $r) {
            $rLow = strtolower(trim((string)$r));
            $rNorm = dt_api_normalize_role($rLow);
            if ($rawType === $rLow || $normType === $rNorm) {
                $permitted = true;
                break;
            }
        }

        if (!$permitted) {
            if (!headers_sent()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode([
                'success'       => false,
                'error'         => 'forbidden_role',
                'required_role' => array_values($allowedRoles),
                'current_role'  => $rawType,
                'message'       => 'Access restricted' . ($what !== '' ? ' to ' . $what : '') . '. Your account tier (' . $rawType . ') is not authorized for this portal.'
            ]);
            exit;
        }

        $user['is_admin'] = false;
        return $user;
    }
}


