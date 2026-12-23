<?php
/**
 * adminguard.php — Admin console access guard.
 *
 * Blocks unauthenticated access to the admin panel. Designed to run BEFORE any
 * page output, so a redirect via header() is reliable. It is deliberately
 * fail-closed: an internal authentication error blocks the request instead of
 * allowing the page to render without a verified admin session.
 *
 * ROLLOUT — this file does nothing until it is invoked. Two supported ways:
 *   (A) Server auto-prepend (single choke point, no per-file edits):
 *         admin/.htaccess  ->  php_value auto_prepend_file "/abs/path/to/admin/includes/adminguard.php"
 *       (or the equivalent .user.ini directive on PHP-CGI/FPM hosts like Hostinger).
 *   (B) Per-page include — require it before any request handling on every
 *       protected admin route. Resolve from the current file and fail closed:
 *         <?php
 *         $__dtg = __DIR__ . '/includes/adminguard.php';
 *         if (!is_file($__dtg)) { http_response_code(503); exit('Admin access guard is unavailable.'); }
 *         require_once $__dtg;
 *       Nested folders should adjust the relative path to admin/includes.
 *
 * Public endpoints (login / logout) are always exempted so there is no redirect
 * loop and logout can complete.
 */

if (defined('DT_ADMIN_GUARD_RAN')) {
    return; // already evaluated this request
}
define('DT_ADMIN_GUARD_RAN', true);

(function (): void {
    try {
        $sessConfig = __DIR__ . '/../../config/session.php';
        if (file_exists($sessConfig)) {
            require_once $sessConfig;
        }
        if (function_exists('dt_session_start')) {
            dt_session_start();
        } elseif (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        if (function_exists('dt_csrf_token')) {
            dt_csrf_token();
        } elseif (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        // Resolve the request path (lower-cased) from the most reliable source.
        $rawUri = $_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? '');
        $path = strtolower((string) (parse_url($rawUri, PHP_URL_PATH) ?: ($_SERVER['SCRIPT_NAME'] ?? '')));
        $script = strtolower((string) ($_SERVER['SCRIPT_NAME'] ?? ''));

        // Only guard admin-area requests. If this is somehow invoked for a
        // non-admin path (e.g. a global auto_prepend), do nothing.
        if (strpos($path, '/admin') === false && strpos($script, '/admin') === false) {
            return;
        }

        // Exempt the public authentication endpoints: login and logout pages only.
        // Do NOT exempt admin tools whose filename happens to contain 'login' (e.g. /admin/users/login-audit.php).
        $isAuthRoute = (
            $path === '/admin/login.php' ||
            $path === '/admin/logout.php' ||
            strpos($path, '/admin/login/') === 0 ||
            strpos($path, '/admin/logout/') === 0 ||
            $script === '/admin/login.php' ||
            $script === '/admin/logout.php' ||
            strpos($script, '/admin/login/') === 0
        );
        if ($isAuthRoute) {
            return;
        }

        $loggedIn = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
            || (!empty($_SESSION['admin_user']['id']))
            || (!empty($_SESSION['user']['role']) && in_array(strtolower((string)$_SESSION['user']['role']), ['admin', 'super_admin'], true))
            || (!empty($_SESSION['admin']) && is_array($_SESSION['admin']))
            || (!empty($_SESSION['admin_user_id']))
            || (!empty($_SESSION['admin_id']));

        // Fallback: check standard PHPSESSID if custom session name active
        if (!$loggedIn && !empty($_COOKIE['PHPSESSID']) && session_name() !== 'PHPSESSID') {
            $currName = session_name();
            @session_write_close();
            session_name('PHPSESSID');
            @session_start();
            $loggedIn = (!empty($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true)
                || (!empty($_SESSION['admin_user']['id']))
                || (!empty($_SESSION['user']['role']) && in_array(strtolower((string)$_SESSION['user']['role']), ['admin', 'super_admin'], true))
                || (!empty($_SESSION['admin']) && is_array($_SESSION['admin']))
                || (!empty($_SESSION['admin_user_id']))
                || (!empty($_SESSION['admin_id']));
            if (!$loggedIn) {
                @session_write_close();
                session_name($currName);
                @session_start();
            }
        }

        if ($loggedIn) {
            require_once __DIR__ . '/../../src/AdminSecurityManager.php';
            if (\DTBrand\AdminSecurityManager::validateCurrentAdminSession()) {
                // Page access is checked here as well as at the API boundary.
                // This prevents a user from opening a module URL directly
                // after its navigation item has been hidden.
                $relativePath = preg_replace('~^/admin/?~', '', $path) ?? '';
                // Directory URLs such as /admin/ have no route segment in REQUEST_URI.
                // Resolve them from the executing script so the dashboard still maps to index.php.
                if ($relativePath === '' && $script !== '') {
                    $relativePath = preg_replace('~^/admin/?~', '', $script) ?? '';
                }
                $segments = array_values(array_filter(explode('/', trim($relativePath, '/')), 'strlen'));
                $section = strtolower((string)($segments[0] ?? ''));
                $pageModules = [
                    'audit' => 'system',
                    'catalogue' => 'products',
                    'cms' => 'marketing',
                    'components' => 'system',
                    'customers' => 'customers',
                    'dashboard' => 'reports',
                    'developer' => 'system',
                    'integrations' => 'integrations',
                    'inventory' => 'inventory',
                    'marketing' => 'marketing',
                    'media' => 'products',
                    'notifications' => 'notifications',
                    'orders' => 'orders',
                    'payments' => 'payments',
                    'pricing' => 'products',
                    'products' => 'products',
                    'reports' => 'reports',
                    'reviews' => 'reviews',
                    'settings' => 'system',
                    'shipping' => 'shipping',
                    'system' => 'system',
                    'users' => 'users',
                    'whatsapp' => 'notifications',
                ];
                $rootPageModules = [
                    'admin.php' => 'reports',
                    'categories.php' => 'products',
                    'index.php' => 'reports',
                    'orders.php' => 'orders',
                    'products.php' => 'products',
                ];
                // Apache preserves the clean URL in REQUEST_URI. Resolve it
                // before applying page-specific permissions (including exports).
                if (isset($pageModules[$section])) {
                    if (count($segments) === 1 && is_file(dirname(__DIR__) . '/' . $section . '/index.php')) {
                        $segments[] = 'index.php';
                    } elseif (count($segments) === 2 && preg_match('/^[a-z0-9_-]+$/D', $segments[1])) {
                        $segments[1] .= '.php';
                    }
                    $relativePath = implode('/', $segments);
                }
                if (count($segments) <= 1) {
                    $sectionModule = $rootPageModules[$section] ?? null;
                } else {
                    $sectionModule = $pageModules[$section] ?? null;
                }
                if ($relativePath === 'settings/payment.php') {
                    // Gateway configuration is governed by integration access,
                    // matching its save API rather than the broader System page.
                    $sectionModule = 'integrations';
                }
                if (in_array($relativePath, ['marketing/coupons.php', 'marketing/expired.php', 'marketing/audit.php'], true)) {
                    // Coupon inventory, expiration records, and policy audit data
                    // use the same module grants as the coupon management API.
                    $sectionModule = 'coupons';
                }
                if ($section === 'marketing' && strtolower((string)($segments[1] ?? '')) === 'curation.php') {
                    $sectionModule = 'products';
                }
                // The legacy activity trail displays central audit records,
                // so protect it with the same dedicated permission as audit pages.
                if ($relativePath === 'users/activity-logs.php') {
                    $sectionModule = 'system';
                }
                if ($relativePath === 'marketing/usage.php') {
                    // Coupon usage rows include customer contact and order
                    // values, so govern this ledger with coupon permissions.
                    $sectionModule = 'coupons';
                }
                if ($relativePath === 'customers/segments.php'
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) {
                    // The browser receives the matching customer cohort and
                    // phone numbers to support CSV export and clipboard copy.
                    $sectionModule = 'customers';
                }
                if (in_array($relativePath, ['payments/index.php', 'payments/reconciliation.php'], true)
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)
                    && (string)($_GET['export'] ?? '') === 'csv') {
                    $sectionModule = 'payments';
                }
                if (in_array($section, ['login', 'logout'], true)) {
                    $sectionModule = null;
                }

                // Protected routes must have an explicit permission mapping.
                // A missing mapping is a deployment/configuration error, never an allow.
                if ($sectionModule === null) {
                    if (!headers_sent()) {
                        http_response_code(403);
                        header('Content-Type: text/plain; charset=utf-8');
                        header('Cache-Control: no-store');
                    }
                    echo 'This admin route is not mapped to a permission module.';
                    exit;
                }

                // A system page uses the dedicated audit permission when the
                // role matrix does not expose a general system:view action.
                $pageAction = $sectionModule === 'system' ? 'view_logs' : 'view';
                if ($relativePath === 'marketing/usage.php'
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)
                    && (string)($_GET['export'] ?? '') === 'csv') {
                    $pageAction = 'export';
                }
                if ($relativePath === 'customers/segments.php'
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) {
                    $pageAction = 'export';
                }
                if (in_array($relativePath, ['payments/index.php', 'payments/reconciliation.php'], true)
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)
                    && (string)($_GET['export'] ?? '') === 'csv') {
                    $pageAction = 'export';
                }
                if ($relativePath === 'reports/revenue.php'
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)
                    && isset($_GET['download']) && is_string($_GET['download'])
                    && in_array($_GET['download'], ['pnl', 'csv', 'excel'], true)) {
                    $sectionModule = 'reports';
                    $pageAction = 'export';
                }
                if ($relativePath === 'reports/gst.php'
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)
                    && (string)($_GET['download'] ?? '') === 'recorded_gst') {
                    $sectionModule = 'reports';
                    $pageAction = 'export';
                }
                if ($relativePath === 'index.php' && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) {
                    // The executive dashboard embeds rows and metrics from
                    // multiple modules in one document. Require view access to
                    // each module before any of that combined data is rendered.
                    $dashboardPermissions = [
                        'products' => 'view', 'orders' => 'view', 'customers' => 'view',
                        'inventory' => 'view', 'payments' => 'view', 'shipping' => 'view',
                        'coupons' => 'view', 'reviews' => 'view', 'marketing' => 'view',
                        'notifications' => 'view', 'reports' => 'view', 'users' => 'view',
                        'system' => 'view_logs',
                    ];
                    $hasFullDashboardAccess = true;
                    foreach ($dashboardPermissions as $dashboardModule => $dashboardAction) {
                        if (!\DTBrand\AdminSecurityManager::checkCurrentPermission($dashboardModule, $dashboardAction)) {
                            $hasFullDashboardAccess = false;
                            break;
                        }
                    }
                    if (!$hasFullDashboardAccess) {
                        $fallbackRoutes = [
                            'orders' => '/admin/orders/', 'products' => '/admin/products/',
                            'customers' => '/admin/customers/', 'inventory' => '/admin/inventory/',
                            'payments' => '/admin/payments/', 'reports' => '/admin/reports/',
                        ];
                        foreach ($fallbackRoutes as $fallbackModule => $fallbackRoute) {
                            if (\DTBrand\AdminSecurityManager::checkCurrentPermission($fallbackModule, 'view')) {
                                header('Location: ' . $fallbackRoute, true, 302);
                                exit;
                            }
                        }
                        if (!headers_sent()) {
                            http_response_code(403);
                            header('Content-Type: text/plain; charset=utf-8');
                            header('Cache-Control: no-store');
                        }
                        echo 'Your admin role does not have access to the combined dashboard.';
                        exit;
                    }
                }
                if ($relativePath === 'orders/export.php' && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) {
                    // The page embeds the full order dataset for client-side
                    // export, so opening it is itself an export operation.
                    $pageAction = 'export';
                }
                if ($relativePath === 'customers/export.php' && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)) {
                    // This page embeds customer contact and account data for
                    // client-side cohort exports, so access requires export permission.
                    $pageAction = 'export';
                }
                if ($relativePath === 'customers/export.php'
                    && strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST'
                    && (string)($_POST['action'] ?? '') === 'download_selected') {
                    $pageAction = 'export';
                }
                if ($relativePath === 'pricing/history.php'
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)
                    && (string)($_GET['export'] ?? '') === 'csv') {
                    $sectionModule = 'products';
                    $pageAction = 'export';
                }
                if ($relativePath === 'inventory/export.php'
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)
                    && (isset($_GET['download']) || (string)($_GET['type'] ?? '') === 'ledger')) {
                    $pageAction = 'export';
                }
                if ($relativePath === 'reports/export.php'
                    && in_array(strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')), ['GET', 'HEAD'], true)
                    && isset($_GET['format'])) {
                    $pageAction = 'export';
                }
                if (strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
                    $csrfToken = $_POST['csrf_token'] ?? $_POST['_csrf'] ?? '';
                    if (!is_string($csrfToken) || !function_exists('dt_csrf_validate') || !dt_csrf_validate($csrfToken)) {
                        if (!headers_sent()) {
                            http_response_code(419);
                            header('Content-Type: text/plain; charset=utf-8');
                            header('Cache-Control: no-store');
                        }
                        echo 'Your form session expired. Reload this page and try again.';
                        exit;
                    }

                    $intent = strtolower(trim((string)($_POST['action'] ?? $_POST['operation'] ?? '')));
                    if ($section === 'settings' || $section === 'system' || $section === 'developer') {
                        $pageAction = 'manage_settings';
                    } elseif ($section === 'integrations') {
                        $pageAction = 'manage_integrations';
                    } elseif ($section === 'marketing' && preg_match('~coupon~', $intent)) {
                        $sectionModule = 'coupons';
                    } elseif (preg_match('~approve|verify|publish~', $intent)) {
                        $pageAction = preg_match('~publish~', $intent) ? 'publish' : 'approve';
                    } elseif (preg_match('~remove_product~', $intent)) {
                        $pageAction = 'edit';
                    } elseif (preg_match('~delete|remove|purge~', $intent)) {
                        $pageAction = 'delete';
                    } elseif (preg_match('~create|add|insert~', $intent)) {
                        $pageAction = 'create';
                    } else {
                        $pageAction = 'edit';
                    }
                }
                if ($sectionModule !== null && !\DTBrand\AdminSecurityManager::checkCurrentPermission($sectionModule, $pageAction)) {
                    if (!headers_sent()) {
                        http_response_code(403);
                        header('Content-Type: text/plain; charset=utf-8');
                        header('Cache-Control: no-store');
                    }
                    echo 'Your admin role does not have permission to view this section.';
                    exit;
                }
                if (in_array($relativePath, ['whatsapp/broadcast.php', 'whatsapp/leads.php'], true)
                    && !\DTBrand\AdminSecurityManager::checkCurrentPermission('customers', 'view')) {
                    if (!headers_sent()) {
                        http_response_code(403);
                        header('Content-Type: text/plain; charset=utf-8');
                        header('Cache-Control: no-store');
                    }
                    echo 'Your admin role does not have permission to view customer contact data.';
                    exit;
                }
                return;
            }
            unset($_SESSION['admin_logged_in'], $_SESSION['admin_user'], $_SESSION['admin_role'], $_SESSION['admin_user_id'], $_SESSION['admin_id']);
            @session_regenerate_id(true);
        }

        // Not authenticated — send to the login gateway before any output.
        $target = '/admin/login/';
        if (!headers_sent()) {
            header('Location: ' . $target, true, 302);
        } else {
            // Fallback if output already began (should not happen when prepended).
            echo '<meta http-equiv="refresh" content="0;url=' . $target . '">';
            echo '<script>window.location.replace(' . json_encode($target) . ');</script>';
        }
        exit;
    } catch (\Throwable $e) {
        error_log('DT admin guard blocked a request after an authentication error: ' . $e->getMessage());
        if (!headers_sent()) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
        }
        echo 'Admin authentication could not be verified. Please retry shortly.';
        exit;
    }
})();
