<?php
namespace DTBrand;

/**
 * AdminSecurityManager.php — Enterprise Admin Security, Roles, Permissions & Audit Engine
 * DT Brand's & Jai Hanuman Tex — Live Production Architecture with Resilient Mock Fallback
 * Section 34: Admin Users / Roles / Permissions
 */

require_once __DIR__ . '/Database.php';

class AdminSecurityManager
{
    private static ?AdminSecurityManager $instance = null;
    private ?\PDO $pdo = null;
    private string $activeSessionsReadStatus = 'unknown';
    private string $rolePermissionsReadStatus = 'unknown';
    private array $readStatuses = [];

    public function getActiveSessionsReadStatus(): string
    {
        return $this->activeSessionsReadStatus;
    }

    public function getRolePermissionsReadStatus(): string
    {
        return $this->rolePermissionsReadStatus;
    }

    public function getReadStatus(string $resource): string
    {
        return $this->readStatuses[$resource] ?? 'unknown';
    }

    public const ADMIN_ROLES = ['super_admin', 'admin', 'manager', 'catalog_staff', 'support_staff', 'staff'];

    private static function isBoundedUtf8Text($value, int $maxLength): bool
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1) return false;
        $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value);
        return is_int($length) && $length <= $maxLength;
    }

    private static function isValidSessionId(string $sessionId): bool
    {
        return strlen($sessionId) >= 1 && strlen($sessionId) <= 128 && preg_match('/\A[!-~]+\z/D', $sessionId) === 1;
    }

    /**
     * Supported modules in the admin console.
     */
    public const MODULES = [
        'products'      => 'Products & Catalog',
        'orders'        => 'Orders & Fulfillment',
        'customers'     => 'Customer & B2B Directory',
        'inventory'     => 'Warehouse & Stock Ledger',
        'payments'      => 'Payments & Reconciliation',
        'shipping'      => 'Shipping & Courier SLA',
        'coupons'       => 'Coupons & Discount Rules',
        'reviews'       => 'Customer Reviews Moderation',
        'marketing'     => 'Marketing Banners & Campaigns',
        'notifications' => 'Notifications & Alerts',
        'integrations'  => 'Integrations & Webhooks',
        'reports'       => 'Reports & Business Intelligence',
        'users'         => 'Staff & Admin Accounts',
        'system'        => 'System Configuration & Security'
    ];

    /**
     * Supported permission actions across modules.
     */
    public const ACTIONS = [
        'view'                => 'View records and details',
        'create'              => 'Create new records',
        'edit'                => 'Modify existing records',
        'delete'              => 'Permanently delete records',
        'archive'             => 'Archive outdated records',
        'restore'             => 'Restore archived records',
        'import'              => 'Import batch data from CSV/Excel',
        'export'              => 'Export records to CSV/Excel',
        'approve'             => 'Approve pending tickets/orders/reviews',
        'publish'             => 'Publish live to storefront',
        'adjust_stock'        => 'Perform manual stock adjustments',
        'adjust_balance'      => 'Record reasoned customer balance adjustments',
        'manage_expenses'     => 'Record, inspect, and reverse operating expenses',
        'refund'              => 'Process payment/credit refunds',
        'manage_users'        => 'Create and modify admin staff accounts',
        'manage_settings'     => 'Update core application configurations',
        'manage_integrations' => 'Configure third-party gateways and keys',
        'view_logs'           => 'Inspect security trails and audit logs'
    ];

    /**
     * Default role-permission baseline fallback when DB table is empty.
     */
    private const DEFAULT_MATRIX = [
        'super_admin' => ['*' => ['*']],
        'admin' => [
            'products'      => ['view', 'create', 'edit', 'delete', 'archive', 'restore', 'import', 'export', 'publish'],
            'orders'        => ['view', 'create', 'edit', 'export', 'approve', 'refund'],
            'customers'     => ['view', 'create', 'edit', 'export', 'approve', 'adjust_balance'],
            'inventory'     => ['view', 'adjust_stock', 'export', 'import'],
            'payments'      => ['view', 'export', 'refund', 'approve'],
            'shipping'      => ['view', 'edit', 'export'],
            'coupons'       => ['view', 'create', 'edit', 'delete', 'publish'],
            'reviews'       => ['view', 'view_logs', 'approve', 'delete'],
            'marketing'     => ['view', 'create', 'edit', 'publish'],
            'notifications' => ['view', 'create', 'edit'],
            'integrations'  => ['view'],
            'reports'       => ['view', 'export', 'manage_expenses'],
            'users'         => ['view'],
            'system'        => ['view_logs']
        ],
        'manager' => [
            'products'      => ['view'],
            'orders'        => ['view', 'edit', 'export', 'approve'],
            'customers'     => ['view', 'edit'],
            'inventory'     => ['view', 'adjust_stock', 'export'],
            'payments'      => ['view', 'export'],
            'shipping'      => ['view', 'edit', 'export'],
            'coupons'       => ['view'],
            'reviews'       => ['view'],
            'marketing'     => ['view'],
            'reports'       => ['view', 'export'],
            'users'         => ['view'],
            'system'        => ['view_logs']
        ],
        'catalog_staff' => [
            'products'      => ['view', 'create', 'edit', 'archive', 'export', 'publish'],
            'inventory'     => ['view'],
            'marketing'     => ['view'],
            'reviews'       => ['view'],
            'reports'       => ['view']
        ],
        'support_staff' => [
            'products'      => ['view'],
            'orders'        => ['view', 'edit'],
            'customers'     => ['view'],
            'shipping'      => ['view'],
            'reviews'       => ['view', 'approve'],
            'reports'       => ['view']
        ],
        // Legacy staff accounts start with no module permissions; a Super Admin
        // can grant narrowly scoped capabilities through the matrix studio.
        'staff' => []
    ];

    public function __construct(?\PDO $pdo = null)
    {
        if ($pdo !== null) {
            $this->pdo = $pdo;
        } else {
            try {
                $this->pdo = Database::getConnection();
            } catch (\Throwable $e) {
                $this->pdo = null;
            }
        }
        $this->ensureTables();
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Self-heal tables on installs before migration execution.
     */
    public function ensureTables(): void
    {
        if ($this->pdo === null || Database::isMockMode()) {
            return;
        }

        try {
            $this->pdo->exec("
                CREATE TABLE IF NOT EXISTS `admin_roles` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `slug` VARCHAR(50) NOT NULL UNIQUE,
                    `name` VARCHAR(100) NOT NULL,
                    `description` VARCHAR(255) DEFAULT NULL,
                    `is_system` TINYINT(1) DEFAULT 0,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX `idx_admin_roles_slug` (`slug`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

                CREATE TABLE IF NOT EXISTS `admin_permissions` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `module` VARCHAR(50) NOT NULL,
                    `action` VARCHAR(50) NOT NULL,
                    `description` VARCHAR(255) DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uq_module_action` (`module`, `action`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

                CREATE TABLE IF NOT EXISTS `admin_role_permissions` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `role_slug` VARCHAR(50) NOT NULL,
                    `module` VARCHAR(50) NOT NULL,
                    `action` VARCHAR(50) NOT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE KEY `uq_role_module_action` (`role_slug`, `module`, `action`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

                CREATE TABLE IF NOT EXISTS `admin_sessions` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `session_id` VARCHAR(128) NOT NULL UNIQUE,
                    `user_id` INT NOT NULL,
                    `user_name` VARCHAR(150) NOT NULL,
                    `role` VARCHAR(50) NOT NULL,
                    `ip_address` VARCHAR(45) NOT NULL,
                    `user_agent` TEXT,
                    `device_type` VARCHAR(50) DEFAULT 'desktop',
                    `location` VARCHAR(100) DEFAULT 'Surat, Gujarat, IN',
                    `status` ENUM('active', 'revoked', 'expired') DEFAULT 'active',
                    `last_activity` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_asess_user` (`user_id`),
                    INDEX `idx_asess_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

                CREATE TABLE IF NOT EXISTS `admin_login_audit` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `user_id` INT DEFAULT NULL,
                    `attempted_identity` VARCHAR(150) NOT NULL,
                    `ip_address` VARCHAR(45) NOT NULL,
                    `user_agent` TEXT,
                    `status` ENUM('success', 'failed_password', 'account_inactive', 'user_not_found', 'session_revoked', 'rate_limited') NOT NULL,
                    `failure_reason` VARCHAR(255) DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_ala_status` (`status`),
                    INDEX `idx_ala_created` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

                CREATE TABLE IF NOT EXISTS `security_events` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `category` ENUM('auth', 'permission_denied', 'session_revoked', 'role_changed', 'password_changed', 'account_created', 'account_deactivated', 'brute_force_alert', 'sensitive_export', 'security_policy') NOT NULL,
                    `severity` ENUM('info', 'warning', 'critical') DEFAULT 'info',
                    `actor_id` INT DEFAULT NULL,
                    `actor_name` VARCHAR(150) DEFAULT 'system',
                    `target_type` VARCHAR(50) DEFAULT NULL,
                    `target_id` VARCHAR(50) DEFAULT NULL,
                    `description` TEXT NOT NULL,
                    `metadata_json` JSON DEFAULT NULL,
                    `ip_address` VARCHAR(45) DEFAULT NULL,
                    `user_agent` TEXT DEFAULT NULL,
                    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX `idx_sec_category` (`category`),
                    INDEX `idx_sec_severity` (`severity`),
                    INDEX `idx_sec_created` (`created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            ");
        } catch (\Throwable $e) {
            // Non-blocking initialization
        }
    }

    // =========================================================================
    // 1. PERMISSIONS & ROLE MATRIX ENGINE
    // =========================================================================

    /**
     * Evaluate if a given role possesses permission for a module action.
     * Section 34 Mandate: Super-admin behavior must be explicit.
     */
    public function hasPermission(string $role, string $module, string $action): bool
    {
        $role = strtolower(trim($role));
        $module = strtolower(trim($module));
        $action = strtolower(trim($action));

        // 1. Super-Admin explicit bypass
        if ($role === 'super_admin') {
            return true;
        }

        // 2. A saved role matrix is authoritative for that role. This allows
        // administrators to revoke a baseline permission as well as grant one.
        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $roleStmt = $this->pdo->prepare(
                    "SELECT COUNT(*) FROM admin_role_permissions WHERE role_slug = ?"
                );
                $roleStmt->execute([$role]);
                if ((int)$roleStmt->fetchColumn() > 0) {
                    $stmt = $this->pdo->prepare(
                        "SELECT 1 FROM admin_role_permissions
                         WHERE role_slug = ? AND module = ? AND action = ?
                         LIMIT 1"
                    );
                    $stmt->execute([$role, $module, $action]);
                    return (bool)$stmt->fetchColumn();
                }
            } catch (\Throwable $e) {
                // A live permission store failure must not silently grant the
                // broader in-memory baseline.
                return false;
            }
        }

        // 3. In-memory baseline for installations without saved assignments.
        if (isset(self::DEFAULT_MATRIX[$role])) {
            $roleRules = self::DEFAULT_MATRIX[$role];
            if (isset($roleRules['*']) && in_array('*', $roleRules['*'], true)) {
                return true;
            }
            if (isset($roleRules[$module]) && in_array($action, $roleRules[$module], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if currently signed-in admin has a permission.
     */
    public static function checkCurrentPermission(string $module, string $action): bool
    {
        if (session_status() === PHP_SESSION_NONE) {
            $sessionConfig = dirname(__DIR__) . '/config/session.php';
            if (is_file($sessionConfig)) {
                require_once $sessionConfig;
            }
            if (function_exists('dt_session_start')) {
                dt_session_start();
            } else {
                @session_start();
            }
        }

        $role = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? ''));
        if ($role === '') {
            return false;
        }

        return self::getInstance()->hasPermission($role, $module, $action);
    }

    /**
     * Get all permissions assigned to a role.
     */
    public function getRolePermissions(string $role): array
    {
        $role = strtolower(trim($role));

        if ($role === 'super_admin') {
            $this->rolePermissionsReadStatus = 'immutable';
            $all = [];
            foreach (self::MODULES as $mod => $name) {
                foreach (array_keys(self::ACTIONS) as $act) {
                    $all[$mod][] = $act;
                }
            }
            return $all;
        }

        $perms = [];
        $hasSavedMatrix = false;
        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $this->pdo->prepare(
                    "SELECT module, action FROM admin_role_permissions WHERE role_slug = ?"
                );
                $stmt->execute([$role]);
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $hasSavedMatrix = true;
                    if (($row['module'] ?? '') === '__none__') continue;
                    $perms[$row['module']][] = $row['action'];
                }
                $this->rolePermissionsReadStatus = 'database';
            } catch (\Throwable $e) {
                $this->rolePermissionsReadStatus = 'query_error';
                return [];
            }
        } else {
            $this->rolePermissionsReadStatus = Database::isMockMode() ? 'demo' : 'unavailable';
        }

        if (!$hasSavedMatrix && empty($perms) && isset(self::DEFAULT_MATRIX[$role])) {
            return self::DEFAULT_MATRIX[$role];
        }

        return $perms;
    }

    /**
     * Save new permission assignments for a role.
     */
    public function saveRolePermissions(string $role, array $assignments, string $updatedBy = 'Super Admin'): array
    {
        $role = strtolower(trim($role));
        if ($role === 'super_admin') {
            return ['success' => false, 'message' => 'Super Admin always retains unrestricted access across all modules.'];
        }

        if (!in_array($role, self::ADMIN_ROLES, true)) {
            return ['success' => false, 'message' => 'Choose a supported administrative role.'];
        }

        $normalized = [];
        foreach ($assignments as $module => $acts) {
            if (!is_string($module) || !isset(self::MODULES[$module]) || !is_array($acts)) {
                return ['success' => false, 'message' => 'The permission matrix contains an unsupported module.'];
            }
            foreach ($acts as $action) {
                if (!is_string($action) || !isset(self::ACTIONS[$action])) {
                    return ['success' => false, 'message' => 'The permission matrix contains an unsupported action.'];
                }
                $normalized[$module][$action] = true;
            }
        }
        foreach ($normalized as $module => $actionSet) {
            $normalized[$module] = array_keys($actionSet);
        }

        if ($this->pdo === null || Database::isMockMode()) {
            return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'Permissions were not saved because persistent database storage is unavailable.'];
        }

        if ($this->pdo !== null) {
            try {
                $this->pdo->beginTransaction();

                $del = $this->pdo->prepare("DELETE FROM admin_role_permissions WHERE role_slug = ?");
                $del->execute([$role]);

                $ins = $this->pdo->prepare(
                    "INSERT INTO admin_role_permissions (role_slug, module, action) VALUES (?, ?, ?)"
                );

                $count = 0;
                foreach ($normalized as $mod => $acts) {
                    if (!is_array($acts)) continue;
                    foreach ($acts as $act) {
                        $ins->execute([$role, $mod, $act]);
                        $count++;
                    }
                }
                // Keep an explicit empty assignment distinguishable from a
                // role that has never had a custom matrix saved.
                if ($count === 0) {
                    $ins->execute([$role, '__none__', '__none__']);
                }

                // Keep the policy change and its audit record atomic. A role
                // grant must never commit if its security event cannot persist.
                if (!$this->recordSecurityEvent(
                    'security_policy',
                    'info',
                    "Updated permissions for role '{$role}' ({$count} actions assigned)",
                    ['role' => $role, 'count' => $count],
                    null,
                    $updatedBy
                )) {
                    throw new \RuntimeException('Security policy audit event could not be persisted.');
                }

                $this->pdo->commit();

                return ['success' => true, 'message' => "Successfully updated {$count} permissions for role '{$role}'.", 'count' => $count];
            } catch (\Throwable $e) {
                if ($this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                error_log('Admin role permission update failed: ' . $e->getMessage());
                return ['success' => false, 'error' => 'persistence_failed', 'message' => 'Permissions and their audit record could not be saved. Please retry.'];
            }
        }

        return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'Permissions were not saved because persistent database storage is unavailable.'];
    }

    /**
     * Get all available modules and permission actions.
     */
    public function getAllPermissions(): array
    {
        return [
            'modules' => self::MODULES,
            'actions' => self::ACTIONS
        ];
    }

    // =========================================================================
    // 2. ADMIN USERS & ROLES ROSTER
    // =========================================================================

    /**
     * Fetch all admin staff accounts from users table with metadata.
     */
    public function getAdminUsers(): array
    {
        if ($this->pdo !== null && !Database::isMockMode()) {
            $sessionsAreCurrent = $this->expireStaleAdminSessions();
            $sessionCountReadFailed = !$sessionsAreCurrent;
            $sessionCountStmt = null;
            if ($sessionsAreCurrent) {
                try {
                    // Validate the count query even when the roster is empty so
                    // the summary cannot claim session telemetry is healthy
                    // without confirming the required session columns.
                    $sessionCountStmt = $this->pdo->prepare(
                        "SELECT COUNT(*) FROM admin_sessions WHERE user_id = ? AND status = 'active'"
                    );
                    if (!$sessionCountStmt || !$sessionCountStmt->execute([-1])) {
                        throw new \RuntimeException('Admin session count query did not execute.');
                    }
                    if (!is_numeric($sessionCountStmt->fetchColumn())) {
                        throw new \RuntimeException('Admin session count query returned no count.');
                    }
                } catch (\Throwable $ex) {
                    $sessionCountStmt = null;
                    $sessionCountReadFailed = true;
                }
            }
            try {
                $stmt = $this->pdo->query(
                    "SELECT id, name, email, phone, role, status, last_login, created_at
                     FROM users 
                     ORDER BY (role = 'super_admin') DESC, id ASC"
                );
                $users = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                // Attach active session counts
                foreach ($users as &$u) {
                    if ($sessionCountReadFailed || !$sessionCountStmt) {
                        $u['active_sessions'] = null;
                    } else {
                        try {
                            if (!$sessionCountStmt->execute([(int)$u['id']])) {
                                throw new \RuntimeException('Admin session count query did not execute.');
                            }
                            $sessionCount = $sessionCountStmt->fetchColumn();
                            if (!is_numeric($sessionCount)) {
                                throw new \RuntimeException('Admin session count query returned no count.');
                            }
                            $u['active_sessions'] = (int)$sessionCount;
                        } catch (\Throwable $ex) {
                            $u['active_sessions'] = null;
                            $sessionCountReadFailed = true;
                        }
                    }
                    $u['timeago'] = self::formatTimeAgo($u['last_login']);
                }
                unset($u);
                $this->readStatuses['admin_users'] = 'database';
                $this->readStatuses['admin_session_counts'] = $sessionCountReadFailed ? 'query_error' : 'database';
                return $users;
            } catch (\Throwable $e) {
                $this->readStatuses['admin_users'] = 'query_error';
                $this->readStatuses['admin_session_counts'] = 'query_error';
                error_log('Admin account roster read failed: ' . $e->getMessage());
                return [];
            }
        }

        $this->readStatuses['admin_users'] = Database::isMockMode() ? 'demo' : 'unavailable';
        $this->readStatuses['admin_session_counts'] = Database::isMockMode() ? 'demo' : 'unavailable';
        if ($this->readStatuses['admin_users'] !== 'demo') return [];
        // Mock fallback roster
        return [
            [
                'id' => 1,
                'name' => 'DT Brand Admin',
                'email' => 'admin@dtbrand.in',
                'phone' => '+91 88906 39215',
                'role' => 'super_admin',
                'status' => 'active',
                'last_login' => date('Y-m-d H:i:s', time() - 900),
                'created_at' => '2026-01-01 00:00:00',
                'active_sessions' => 1,
                'timeago' => '15 min ago'
            ],
            [
                'id' => 2,
                'name' => 'Surat Operations Dispatch',
                'email' => 'dispatch@dtbrand.in',
                'phone' => '+91 70463 63528',
                'role' => 'manager',
                'status' => 'active',
                'last_login' => date('Y-m-d H:i:s', time() - 7200),
                'created_at' => '2026-02-15 10:30:00',
                'active_sessions' => 1,
                'timeago' => '2 hours ago'
            ],
            [
                'id' => 3,
                'name' => 'Textile Catalog Merchandiser',
                'email' => 'catalog@dtbrand.in',
                'phone' => '+91 98251 44021',
                'role' => 'catalog_staff',
                'status' => 'active',
                'last_login' => date('Y-m-d H:i:s', time() - 86400),
                'created_at' => '2026-03-01 11:00:00',
                'active_sessions' => 0,
                'timeago' => '1 day ago'
            ]
        ];
    }

    /**
     * Create a new administrator/staff user.
     */
    public function createAdminUser(array $data, string $createdBy = 'Super Admin'): array
    {
        $nameValue = $data['name'] ?? '';
        $emailValue = $data['email'] ?? '';
        $phoneValue = $data['phone'] ?? '';
        $roleValue = $data['role'] ?? 'staff';
        $password = $data['password'] ?? '';
        if (!is_string($nameValue) || !is_string($emailValue) || !is_string($phoneValue)
            || !is_string($roleValue) || !is_string($password)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Account fields must be plain text.'];
        }
        $name = trim($nameValue);
        $email = strtolower(trim($emailValue));
        $phone = trim($phoneValue);
        $role = strtolower(trim($roleValue));

        if ($name === '' || $email === '' || strlen($password) < 8 || strlen($password) > 72 || trim($password) === '') {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Name, valid email, and a non-blank password of 8 to 72 bytes are required.'];
        }
        if (!self::isBoundedUtf8Text($name, 150) || !self::isBoundedUtf8Text($email, 150) || !self::isBoundedUtf8Text($phone, 20)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Name and email must be at most 150 characters; phone must be at most 20 characters.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Please provide a valid email address.'];
        }
        if (!in_array($role, self::ADMIN_ROLES, true)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Choose a supported administrative role.'];
        }

        if ($this->pdo !== null && !Database::isMockMode()) {
            $ownsTransaction = false;
            try {
                $dup = Database::fetchOne('SELECT id FROM users WHERE email = ? LIMIT 1', [$email]);
                if ($dup) {
                    return ['success' => false, 'error' => 'duplicate_email', 'message' => 'An account with that email address already exists.'];
                }

                $hash = password_hash($password, PASSWORD_BCRYPT);
                $createdAt = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()';
                $ins = $this->pdo->prepare(
                    "INSERT INTO users (name, email, phone, password_hash, role, status, created_at)
                     VALUES (?, ?, ?, ?, ?, 'active', {$createdAt})"
                );
                $ins->execute([$name, $email, $phone, $hash, $role]);
                $newId = (int)$this->pdo->lastInsertId();

                $this->recordSecurityEvent(
                    'account_created',
                    'info',
                    "Created staff account '{$name}' ({$email}) with role '{$role}'",
                    ['user_id' => $newId, 'email' => $email, 'role' => $role],
                    $newId,
                    $createdBy
                );

                return ['success' => true, 'message' => "Account '{$name}' created successfully.", 'id' => $newId];
            } catch (\Throwable $e) {
                error_log('Admin account creation failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'The account could not be created. Please verify the details and retry.'];
            }
        }

        return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'The account was not created because persistent database storage is unavailable.'];
    }

    /**
     * Update admin user profile details.
     */
    public function updateAdminUser(int $id, array $data, string $updatedBy = 'Super Admin'): array
    {
        if ($id <= 0) {
            return ['success' => false, 'message' => 'Invalid user ID.'];
        }

        $nameValue = $data['name'] ?? '';
        $emailValue = $data['email'] ?? '';
        $phoneValue = $data['phone'] ?? '';
        $roleValue = $data['role'] ?? '';
        if (!is_string($nameValue) || !is_string($emailValue) || !is_string($phoneValue) || !is_string($roleValue)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Account fields must be plain text.'];
        }
        $name = trim($nameValue);
        $email = strtolower(trim($emailValue));
        $phone = trim($phoneValue);
        $role = strtolower(trim($roleValue));

        if ($name === '' || $email === '') {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Name and email are required.'];
        }
        if (!self::isBoundedUtf8Text($name, 150) || !self::isBoundedUtf8Text($email, 150) || !self::isBoundedUtf8Text($phone, 20)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Name and email must be at most 150 characters; phone must be at most 20 characters.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Please provide a valid email address.'];
        }
        if ($role !== '' && !in_array($role, self::ADMIN_ROLES, true)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Choose a supported administrative role.'];
        }

        if ($this->pdo !== null && !Database::isMockMode()) {
            $ownsTransaction = false;
            try {
                if (!$this->pdo->inTransaction()) {
                    $this->pdo->beginTransaction();
                    $ownsTransaction = true;
                }
                $driver = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
                $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
                $existingStmt = $this->pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1' . $lockClause);
                $existingStmt->execute([$id]);
                $existing = $existingStmt->fetch(\PDO::FETCH_ASSOC);
                if (!$existing) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'User account not found.'];
                }

                $emailOwnerStmt = $this->pdo->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $emailOwnerStmt->execute([$email, $id]);
                if ($emailOwnerStmt->fetchColumn() !== false) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return ['success' => false, 'error' => 'duplicate_email', 'message' => 'Another account already uses that email address.'];
                }

                // Protect last super admin demotion
                if ($existing['role'] === 'super_admin' && $role !== '' && $role !== 'super_admin') {
                    $supersStmt = $this->pdo->query("SELECT id FROM users WHERE role = 'super_admin' AND status = 'active' ORDER BY id{$lockClause}");
                    $otherSuperIds = array_filter(array_map('intval', $supersStmt->fetchAll(\PDO::FETCH_COLUMN)), static fn(int $superId): bool => $superId !== $id);
                    if (count($otherSuperIds) === 0) {
                        if ($ownsTransaction) $this->pdo->rollBack();
                        return ['success' => false, 'message' => 'Cannot demote the last remaining Super Admin account.'];
                    }
                }

                $newRole = $role !== '' ? $role : $existing['role'];
                $upd = $this->pdo->prepare(
                    "UPDATE users SET name = ?, email = ?, phone = ?, role = ? WHERE id = ?"
                );
                $upd->execute([$name, $email, $phone, $newRole, $id]);

                if (strtolower((string)$existing['role']) !== $newRole) {
                    // A role change must take effect on already signed-in devices too.
                    if ($this->revokeAllOtherSessions($id, '', $updatedBy) === null) {
                        throw new \RuntimeException('Could not revoke sessions after role change.');
                    }
                }
                if ($ownsTransaction) $this->pdo->commit();

                $this->recordSecurityEvent(
                    'role_changed',
                    'info',
                    "Updated account profile and role for '{$name}' (ID #{$id})",
                    ['user_id' => $id, 'role' => $newRole],
                    $id,
                    $updatedBy
                );

                return ['success' => true, 'message' => "Account details for '{$name}' updated successfully."];
            } catch (\Throwable $e) {
                if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
                error_log('Admin account update failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'The account could not be updated. Please retry.'];
            }
        }

        return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'Account details were not updated because persistent database storage is unavailable.'];
    }

    /**
     * Toggle active/inactive status of an account.
     */
    public function toggleUserStatus(int $id, string $updatedBy = 'Super Admin'): array
    {
        return $this->changeUserStatus($id, null, $updatedBy);
    }

    /** Set account status explicitly without a read-then-toggle race. */
    public function setUserStatus(int $id, string $status, string $updatedBy = 'Super Admin'): array
    {
        $status = strtolower(trim($status));
        if (!in_array($status, ['active', 'inactive'], true)) {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Choose active or inactive status.'];
        }
        return $this->changeUserStatus($id, $status, $updatedBy);
    }

    private function changeUserStatus(int $id, ?string $requestedStatus, string $updatedBy): array
    {
        if ($this->pdo !== null && !Database::isMockMode()) {
            $ownsTransaction = false;
            try {
                if (!$this->pdo->inTransaction()) {
                    $this->pdo->beginTransaction();
                    $ownsTransaction = true;
                }
                $driver = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
                $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
                $userStmt = $this->pdo->prepare('SELECT id, name, role, status FROM users WHERE id = ? LIMIT 1' . $lockClause);
                $userStmt->execute([$id]);
                $u = $userStmt->fetch(\PDO::FETCH_ASSOC);
                if (!$u) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'User account not found.'];
                }

                $newStatus = $requestedStatus ?? (($u['status'] === 'active') ? 'inactive' : 'active');
                if ($newStatus === $u['status']) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return ['success' => true, 'status' => $newStatus, 'message' => "Account is already '{$newStatus}'."];
                }

                // Prevent deactivating the last active super admin
                if ($u['role'] === 'super_admin' && $newStatus === 'inactive') {
                    $supersStmt = $this->pdo->query("SELECT id FROM users WHERE role = 'super_admin' AND status = 'active' ORDER BY id{$lockClause}");
                    $otherSuperIds = array_filter(array_map('intval', $supersStmt->fetchAll(\PDO::FETCH_COLUMN)), static fn(int $superId): bool => $superId !== $id);
                    if (count($otherSuperIds) === 0) {
                        if ($ownsTransaction) $this->pdo->rollBack();
                        return ['success' => false, 'message' => 'Cannot deactivate the sole remaining Super Admin account.'];
                    }
                }

                $up = $this->pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
                $up->execute([$newStatus, $id]);

                // If deactivating, revoke all active sessions
                if ($newStatus === 'inactive') {
                    if ($this->revokeAllOtherSessions($id, '', $updatedBy) === null) {
                        throw new \RuntimeException('Could not revoke sessions after deactivation.');
                    }
                }
                if ($ownsTransaction) $this->pdo->commit();

                $this->recordSecurityEvent(
                    'account_deactivated',
                    $newStatus === 'inactive' ? 'warning' : 'info',
                    "Account '{$u['name']}' status changed to '{$newStatus}'",
                    ['user_id' => $id, 'status' => $newStatus],
                    $id,
                    $updatedBy
                );

                return ['success' => true, 'status' => $newStatus, 'message' => "Account status changed to '{$newStatus}'."];
            } catch (\Throwable $e) {
                if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
                error_log('Admin account status update failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'The account status could not be updated. Please retry.'];
            }
        }

        return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'Account status was not changed because persistent database storage is unavailable.'];
    }

    /**
     * Reset password for an admin user.
     */
    public function resetUserPassword(int $id, string $newPassword, string $updatedBy = 'Super Admin'): array
    {
        if ($id <= 0 || strlen($newPassword) < 8 || strlen($newPassword) > 72 || trim($newPassword) === '') {
            return ['success' => false, 'error' => 'invalid_input', 'message' => 'Choose an account and a non-blank password of 8 to 72 bytes.'];
        }

        if ($this->pdo !== null && !Database::isMockMode()) {
            $ownsTransaction = false;
            try {
                if (!$this->pdo->inTransaction()) {
                    $this->pdo->beginTransaction();
                    $ownsTransaction = true;
                }
                $lock = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
                $lookup = $this->pdo->prepare('SELECT id, name, email FROM users WHERE id = ? LIMIT 1' . $lock);
                $lookup->execute([$id]);
                $u = $lookup->fetch(\PDO::FETCH_ASSOC);
                if (!$u) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'User account not found.'];
                }

                $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                $up = $this->pdo->prepare("UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?");
                $up->execute([$hash, $id]);

                // Terminate all existing sessions to enforce re-authentication
                if ($this->revokeAllOtherSessions($id, '', $updatedBy) === null) {
                    throw new \RuntimeException('Could not revoke sessions after password reset.');
                }
                if ($ownsTransaction) $this->pdo->commit();

                $this->recordSecurityEvent(
                    'password_changed',
                    'warning',
                    "Password reset performed for account '{$u['name']}' ({$u['email']})",
                    ['user_id' => $id],
                    $id,
                    $updatedBy
                );

                return ['success' => true, 'message' => "Password reset successfully for '{$u['name']}'."];
            } catch (\Throwable $e) {
                if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
                error_log('Admin password reset failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'The password could not be reset. Please retry.'];
            }
        }

        return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'Password was not reset because persistent database storage is unavailable.'];
    }

    /**
     * Delete an admin user account.
     */
    public function deleteAdminUser(int $id, string $deletedBy = 'Super Admin'): array
    {
        if ($this->pdo !== null && !Database::isMockMode()) {
            $ownsTransaction = false;
            try {
                if (!$this->pdo->inTransaction()) {
                    $this->pdo->beginTransaction();
                    $ownsTransaction = true;
                }
                $driver = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
                $lockClause = $driver === 'mysql' ? ' FOR UPDATE' : '';
                $userStmt = $this->pdo->prepare('SELECT id, name, role FROM users WHERE id = ? LIMIT 1' . $lockClause);
                $userStmt->execute([$id]);
                $u = $userStmt->fetch(\PDO::FETCH_ASSOC);
                if (!$u) {
                    if ($ownsTransaction) $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'User account not found.'];
                }

                if ($u['role'] === 'super_admin') {
                    $supersStmt = $this->pdo->query("SELECT id FROM users WHERE role = 'super_admin' AND status = 'active' ORDER BY id{$lockClause}");
                    $otherSuperIds = array_filter(array_map('intval', $supersStmt->fetchAll(\PDO::FETCH_COLUMN)), static fn(int $superId): bool => $superId !== $id);
                    if (count($otherSuperIds) === 0) {
                        if ($ownsTransaction) $this->pdo->rollBack();
                        return ['success' => false, 'message' => 'Cannot delete the only Super Admin account.'];
                    }
                }

                if ($this->revokeAllOtherSessions($id, '', $deletedBy) === null) {
                    throw new \RuntimeException('Could not revoke sessions before account deletion.');
                }
                $del = $this->pdo->prepare("DELETE FROM users WHERE id = ?");
                $del->execute([$id]);
                if ($del->rowCount() < 1) throw new \RuntimeException('Account deletion did not affect a row.');
                if ($ownsTransaction) $this->pdo->commit();

                $this->recordSecurityEvent(
                    'account_deactivated',
                    'critical',
                    "Permanently deleted admin account '{$u['name']}' (ID #{$id})",
                    ['user_id' => $id, 'role' => $u['role']],
                    $id,
                    $deletedBy
                );

                return ['success' => true, 'message' => "Account '{$u['name']}' deleted successfully."];
            } catch (\Throwable $e) {
                if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
                error_log('Admin account deletion failed: ' . $e->getMessage());
                return ['success' => false, 'message' => 'The account could not be deleted. Please retry.'];
            }
        }

        return ['success' => false, 'error' => 'storage_unavailable', 'message' => 'The account was not deleted because persistent database storage is unavailable.'];
    }

    /**
     * Fetch all defined roles with user counts.
     */
    public function getRoles(): array
    {
        $roleCounts = ['super_admin' => 0, 'admin' => 0, 'manager' => 0, 'catalog_staff' => 0, 'support_staff' => 0, 'staff' => 0];

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                foreach ($this->pdo->query("SELECT role, COUNT(*) as c FROM users GROUP BY role") as $r) {
                    $roleCounts[$r['role']] = (int)$r['c'];
                }
                $this->readStatuses['roles'] = 'database';
            } catch (\Throwable $e) {
                $this->readStatuses['roles'] = 'query_error';
                error_log('Admin role counts read failed: ' . $e->getMessage());
            }
        } else {
            $this->readStatuses['roles'] = Database::isMockMode() ? 'demo' : 'unavailable';
        }

        return [
            [
                'slug' => 'super_admin',
                'name' => 'Super Admin',
                'description' => 'Unrestricted master console authority, permission matrix control, and staff credential management.',
                'scope' => 'All 14 Modules + System Bypass',
                'user_count' => $roleCounts['super_admin'] ?? 1,
                'is_system' => true
            ],
            [
                'slug' => 'admin',
                'name' => 'Administrator',
                'description' => 'Commercial management across catalog, wholesale tiers, customer directory, and financial transactions.',
                'scope' => '12 Modules (Products, Orders, Customers, Inventory, Payments)',
                'user_count' => $roleCounts['admin'] ?? 0,
                'is_system' => true
            ],
            [
                'slug' => 'manager',
                'name' => 'Operations Manager',
                'description' => 'Operational supervision over customer order fulfillments, physical inventory audits, and carrier manifests.',
                'scope' => 'Operations (Orders, Stock Adjustments, Shipping & Logistics)',
                'user_count' => $roleCounts['manager'] ?? 1,
                'is_system' => true
            ],
            [
                'slug' => 'catalog_staff',
                'name' => 'Catalog Staff',
                'description' => 'Textile design cataloging, fabric specifications, high-resolution media curation, and variant listings.',
                'scope' => 'Catalog & Media (Products, Fabric Tags, Marketing Sliders)',
                'user_count' => $roleCounts['catalog_staff'] ?? 1,
                'is_system' => false
            ],
            [
                'slug' => 'support_staff',
                'name' => 'Customer Support Staff',
                'description' => 'Direct B2B concierge, order dispatch status lookups, and customer feedback moderation.',
                'scope' => 'Customer Care (Orders Read, Customer Lookup, Review Moderation)',
                'user_count' => $roleCounts['support_staff'] ?? 0,
                'is_system' => false
            ],
            [
                'slug' => 'staff',
                'name' => 'Restricted Staff',
                'description' => 'Legacy-compatible staff role with no module access until a Super Admin assigns specific permissions.',
                'scope' => 'No module access by default',
                'user_count' => $roleCounts['staff'],
                'is_system' => true
            ]
        ];
    }

    // =========================================================================
    // 3. ACTIVE SESSIONS MANAGEMENT
    // =========================================================================

    /**
     * Record a new active admin session.
     */
    public function recordSession(int $userId, string $name, string $role, string $sessionId, string $ip, string $userAgent): bool
    {
        if ($this->pdo === null || Database::isMockMode()) {
            return false;
        }

        try {
            $device = self::detectDeviceType($userAgent);
            $driver = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            $sql = $driver === 'sqlite'
                ? "INSERT INTO admin_sessions (session_id,user_id,user_name,role,ip_address,user_agent,device_type,status,last_activity,created_at) VALUES (?,?,?,?,?,? ,?,'active',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ON CONFLICT(session_id) DO UPDATE SET user_name=excluded.user_name,role=excluded.role,ip_address=excluded.ip_address,user_agent=excluded.user_agent,device_type=excluded.device_type,status='active',last_activity=CURRENT_TIMESTAMP"
                : "INSERT INTO admin_sessions (session_id, user_id, user_name, role, ip_address, user_agent, device_type, status, last_activity, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', NOW(), NOW()) ON DUPLICATE KEY UPDATE `user_name` = VALUES(`user_name`), `role` = VALUES(`role`), `ip_address` = VALUES(`ip_address`), `user_agent` = VALUES(`user_agent`), `device_type` = VALUES(`device_type`), `status` = 'active', `last_activity` = NOW()";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([$sessionId, $userId, $name, $role, $ip, $userAgent, $device]);
            return true;
        } catch (\Throwable $e) {
            error_log('Record session error: ' . $e->getMessage());
            return false;
        }
    }

    /** Validate the current admin session against persisted user and revocation state. */
    public static function validateCurrentAdminSession(): bool
    {
        $sessionConfig = dirname(__DIR__) . '/config/session.php';
        if (is_file($sessionConfig)) require_once $sessionConfig;
        if (function_exists('dt_session_start')) {
            dt_session_start();
        } elseif (session_status() === PHP_SESSION_NONE && !(PHP_SAPI === 'cli' && !empty($_SESSION))) {
            @session_start();
        }
        $pdo = Database::getConnection();
        // Admin authentication depends on the persisted account status, current
        // role, and revocation state. A PHP session alone is not sufficient when
        // that source of truth is unavailable.
        if ($pdo === null || Database::isMockMode()) return false;

        $admin = is_array($_SESSION['admin_user'] ?? null) ? $_SESSION['admin_user'] : [];
        $userId = (int)($admin['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? 0);
        $role = strtolower((string)($admin['role'] ?? $_SESSION['admin_role'] ?? ''));
        $sessionId = session_id();
        if ($userId <= 0 || $sessionId === '' || !in_array($role, self::ADMIN_ROLES, true)) return false;

        try {
            $userStmt = $pdo->prepare('SELECT `name`, `role`, `status` FROM `users` WHERE `id` = ? LIMIT 1');
            $userStmt->execute([$userId]);
            $user = $userStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$user || strtolower((string)$user['status']) !== 'active' || strtolower((string)$user['role']) !== $role) return false;

            $sessionStmt = $pdo->prepare('SELECT `role`, `status` FROM `admin_sessions` WHERE `session_id` = ? AND `user_id` = ? LIMIT 1');
            $sessionStmt->execute([$sessionId, $userId]);
            $record = $sessionStmt->fetch(\PDO::FETCH_ASSOC);
            if ($record && (strtolower((string)$record['status']) !== 'active' || strtolower((string)$record['role']) !== $role)) return false;
            if (!$record) {
                // A periodic PHP session-ID rotation may have changed the
                // session ID in this request. Move only the matching, active
                // registry row; never create a replacement from session data.
                $previousSessionId = $_SESSION['_dt_admin_rotated_from_session_id'] ?? '';
                if (!is_string($previousSessionId) || $previousSessionId === '' || $previousSessionId === $sessionId) return false;
                $rotate = $pdo->prepare("UPDATE `admin_sessions` SET `session_id` = ?, `last_activity` = CURRENT_TIMESTAMP WHERE `session_id` = ? AND `user_id` = ? AND `role` = ? AND `status` = 'active'");
                $rotate->execute([$sessionId, $previousSessionId, $userId, $role]);
                if ($rotate->rowCount() !== 1) return false;

                $sessionStmt->execute([$sessionId, $userId]);
                $record = $sessionStmt->fetch(\PDO::FETCH_ASSOC);
                if (!$record || strtolower((string)$record['status']) !== 'active' || strtolower((string)$record['role']) !== $role) return false;
            }
            unset($_SESSION['_dt_admin_rotated_from_session_id']);

            $touch = $pdo->prepare("UPDATE `admin_sessions` SET `last_activity` = CURRENT_TIMESTAMP WHERE `session_id` = ? AND `user_id` = ? AND `status` = 'active'");
            $touch->execute([$sessionId, $userId]);
            return true;
        } catch (\Throwable $e) {
            error_log('Admin session validation failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Retrieve list of active admin sessions.
     */
    private function expireStaleAdminSessions(): bool
    {
        if ($this->pdo === null || Database::isMockMode()) return false;
        try {
            $driver = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            $idleSeconds = defined('DT_SESSION_IDLE_TIMEOUT_SECONDS') ? max(1, (int)DT_SESSION_IDLE_TIMEOUT_SECONDS) : 7200;
            $cutoff = $driver === 'mysql'
                ? "(last_activity IS NULL OR last_activity < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL {$idleSeconds} SECOND))"
                : "(last_activity IS NULL OR datetime(last_activity) < datetime('now', '-{$idleSeconds} seconds'))";
            $stmt = $this->pdo->prepare("UPDATE admin_sessions SET status = 'expired' WHERE status = 'active' AND {$cutoff}");
            return $stmt->execute();
        } catch (\Throwable $e) {
            error_log('Stale admin session cleanup failed: ' . $e->getMessage());
            return false;
        }
    }

    public function getActiveSessions(?int $userId = null): array
    {
        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                if (!$this->expireStaleAdminSessions()) {
                    throw new \RuntimeException('Stale admin sessions could not be expired.');
                }
                $sql = "SELECT id, session_id, user_id, user_name, role, ip_address, user_agent, device_type, location, status, last_activity, created_at
                        FROM admin_sessions 
                        WHERE status = 'active'";
                $params = [];
                if ($userId !== null && $userId > 0) {
                    $sql .= " AND user_id = ?";
                    $params[] = $userId;
                }
                $sql .= " ORDER BY last_activity DESC LIMIT 50";

                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                $currentSessionId = session_id();
                foreach ($rows as &$r) {
                    $r['is_current'] = ($r['session_id'] === $currentSessionId);
                    $r['timeago'] = self::formatTimeAgo($r['last_activity']);
                    $r['browser'] = self::detectBrowser($r['user_agent']);
                    unset($r['session_id']);
                }
                unset($r);
                $this->activeSessionsReadStatus = 'database';
                return $rows;
            } catch (\Throwable $e) {
                $this->activeSessionsReadStatus = 'query_error';
                error_log('AdminSecurityManager::getActiveSessions failed to read active sessions: ' . $e->getMessage());
                return [];
            }
        } else {
            $this->activeSessionsReadStatus = Database::isMockMode() ? 'demo' : 'unavailable';
        }

        if ($this->activeSessionsReadStatus !== 'demo') return [];
        // Mock fallback active sessions
        return [
            [
                'id' => 1,
                'user_id' => 1,
                'user_name' => 'DT Brand Admin',
                'role' => 'super_admin',
                'ip_address' => '192.0.2.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/128.0.0.0',
                'device_type' => 'desktop',
                'location' => 'Surat, Gujarat, IN',
                'status' => 'active',
                'last_activity' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s', time() - 3600),
                'is_current' => true,
                'timeago' => 'Just now',
                'browser' => 'Chrome on Windows'
            ],
            [
                'id' => 2,
                'user_id' => 2,
                'user_name' => 'Surat Operations Dispatch',
                'role' => 'manager',
                'ip_address' => '103.241.226.11',
                'user_agent' => 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) Mobile/15E148',
                'device_type' => 'mobile',
                'location' => 'Surat, Gujarat, IN',
                'status' => 'active',
                'last_activity' => date('Y-m-d H:i:s', time() - 1200),
                'created_at' => date('Y-m-d H:i:s', time() - 7200),
                'is_current' => false,
                'timeago' => '20 min ago',
                'browser' => 'Mobile Safari on iOS'
            ]
        ];
    }

    /**
     * Terminate / revoke an active admin session.
     */
    public function revokeSession(string $sessionId, string $revokedBy = 'Super Admin'): bool
    {
        if (!self::isValidSessionId($sessionId) || $this->pdo === null || Database::isMockMode()) return false;
        try {
            $stmt = $this->pdo->prepare(
                "UPDATE admin_sessions SET status = 'revoked' WHERE session_id = ? AND status = 'active'"
            );
            $stmt->execute([$sessionId]);
            if ($stmt->rowCount() < 1) return false;

            $this->recordSessionRevocationEvent($sessionId, $revokedBy);
            return true;
        } catch (\Throwable $e) {
            error_log('Admin session revocation failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Revoke by the non-secret database row id used by the admin page. */
    public function revokeSessionByRecordId(int $recordId, string $revokedBy = 'Super Admin'): bool
    {
        if ($recordId <= 0 || $this->pdo === null || Database::isMockMode()) return false;
        try {
            $lookup = $this->pdo->prepare("SELECT session_id FROM admin_sessions WHERE id = ? AND status = 'active' LIMIT 1");
            $lookup->execute([$recordId]);
            $sessionId = $lookup->fetchColumn();
            if (!is_string($sessionId) || !self::isValidSessionId($sessionId)) return false;
            $update = $this->pdo->prepare("UPDATE admin_sessions SET status = 'revoked' WHERE id = ? AND status = 'active'");
            $update->execute([$recordId]);
            if ($update->rowCount() < 1) return false;
            $this->recordSessionRevocationEvent($sessionId, $revokedBy);
            return true;
        } catch (\Throwable $e) {
            error_log('Admin session record revocation failed: ' . $e->getMessage());
            return false;
        }
    }

    private function recordSessionRevocationEvent(string $sessionId, string $revokedBy): void
    {
        $fingerprint = hash('sha256', $sessionId);
        $this->recordSecurityEvent(
            'session_revoked',
            'warning',
            "Admin session fingerprint {$fingerprint} was revoked by {$revokedBy}",
            ['session_fingerprint' => $fingerprint],
            null,
            $revokedBy
        );
    }

    /**
     * Terminate all other sessions for a given user.
     */
    public function revokeAllOtherSessions(int $userId, string $keepSessionId = '', string $revokedBy = 'Super Admin'): ?int
    {
        if ($userId <= 0 || $this->pdo === null || Database::isMockMode()) return null;
        try {
                $sql = "UPDATE admin_sessions SET status = 'revoked' WHERE user_id = ? AND status = 'active'";
                $params = [$userId];
                if ($keepSessionId !== '') {
                    $sql .= " AND session_id != ?";
                    $params[] = $keepSessionId;
                }
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $affected = $stmt->rowCount();

                if ($affected > 0) {
                    $this->recordSecurityEvent(
                        'session_revoked',
                        'warning',
                        "Revoked {$affected} other active sessions for user ID #{$userId}",
                        ['user_id' => $userId, 'revoked_count' => $affected],
                        $userId,
                        $revokedBy
                    );
                }
                return $affected;
        } catch (\Throwable $e) {
            error_log('Admin bulk session revocation failed: ' . $e->getMessage());
            return null;
        }
    }

    /** Revoke every other active administrator session while preserving the caller. */
    public function revokeAllOtherAdminSessions(string $keepSessionId, string $revokedBy = 'Super Admin', int $actorId = 0): ?int
    {
        if ($keepSessionId === '' || $this->pdo === null || Database::isMockMode()) return null;
        try {
            if (!$this->expireStaleAdminSessions()) return null;
            $stmt = $this->pdo->prepare(
                "UPDATE admin_sessions SET status = 'revoked' WHERE status = 'active' AND session_id != ?"
            );
            $stmt->execute([$keepSessionId]);
            $affected = $stmt->rowCount();
            if ($affected > 0) {
                $this->recordSecurityEvent(
                    'session_revoked',
                    'warning',
                    "Revoked {$affected} active administrator sessions across all accounts",
                    ['scope' => 'all_admins_except_current', 'revoked_count' => $affected],
                    $actorId > 0 ? $actorId : null,
                    $revokedBy
                );
            }
            return $affected;
        } catch (\Throwable $e) {
            error_log('Global admin session revocation failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Check if a session has been revoked.
     */
    public function isSessionRevoked(string $sessionId): bool
    {
        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $this->pdo->prepare(
                    "SELECT status FROM admin_sessions WHERE session_id = ? LIMIT 1"
                );
                $stmt->execute([$sessionId]);
                $status = $stmt->fetchColumn();
                return ($status === 'revoked');
            } catch (\Throwable $e) {
                return false;
            }
        }
        return false;
    }

    // =========================================================================
    // 4. LOGIN AUDIT LEDGER
    // =========================================================================

    /**
     * Record an administrative login attempt.
     */
    public function recordLoginAttempt(
        string $identity,
        bool $success,
        ?int $userId = null,
        ?string $reason = null,
        ?string $ip = null,
        ?string $userAgent = null
    ): void {
        $ip = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = $userAgent ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'CLI / Test');
        $status = $success ? 'success' : match ($reason) {
            'inactive' => 'account_inactive',
            'user_not_found' => 'user_not_found',
            'rate_limited' => 'rate_limited',
            default => 'failed_password'
        };

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $createdAt = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()';
                $stmt = $this->pdo->prepare(
                    "INSERT INTO admin_login_audit (user_id, attempted_identity, ip_address, user_agent, status, failure_reason, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, {$createdAt})"
                );
                $stmt->execute([$userId, $identity, $ip, $userAgent, $status, $reason]);
            } catch (\Throwable $e) {
                // Non-blocking audit record
            }
        }
    }

    /**
     * Retrieve login attempts audit trail with filtering.
     */
    public function getLoginAudit(array $filters = []): array
    {
        $limit = max(1, min(500, (int)($filters['limit'] ?? 50)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $status = trim((string)($filters['status'] ?? ''));
        $search = trim((string)($filters['search'] ?? ''));

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $sql = "SELECT id, user_id, attempted_identity, ip_address, user_agent, status, failure_reason, created_at
                        FROM admin_login_audit WHERE 1=1";
                $params = [];

                if ($status !== '' && $status !== 'all') {
                    $sql .= " AND status = ?";
                    $params[] = $status;
                }
                if ($search !== '') {
                    $sql .= " AND (attempted_identity LIKE ? OR ip_address LIKE ?)";
                    $params[] = "%{$search}%";
                    $params[] = "%{$search}%";
                }

                $sql .= " ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as &$r) {
                    $r['timeago'] = self::formatTimeAgo($r['created_at']);
                    $r['browser'] = self::detectBrowser($r['user_agent']);
                }
                unset($r);
                $this->readStatuses['login_audit'] = 'database';
                return $rows;
            } catch (\Throwable $e) {
                $this->readStatuses['login_audit'] = 'query_error';
                error_log('Admin login audit read failed: ' . $e->getMessage());
                return [];
            }
        }

        $this->readStatuses['login_audit'] = Database::isMockMode() ? 'demo' : 'unavailable';
        if ($this->readStatuses['login_audit'] !== 'demo') return [];
        // Mock fallback rows
        return [
            [
                'id' => 101,
                'user_id' => 1,
                'attempted_identity' => 'admin@dtbrand.in',
                'ip_address' => '192.0.2.1',
                'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/128.0.0.0',
                'status' => 'success',
                'failure_reason' => null,
                'created_at' => date('Y-m-d H:i:s', time() - 900),
                'timeago' => '15 min ago',
                'browser' => 'Chrome on Windows'
            ],
            [
                'id' => 102,
                'user_id' => 2,
                'attempted_identity' => 'dispatch@dtbrand.in',
                'ip_address' => '103.241.226.11',
                'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)',
                'status' => 'success',
                'failure_reason' => null,
                'created_at' => date('Y-m-d H:i:s', time() - 7200),
                'timeago' => '2 hours ago',
                'browser' => 'Safari on Mac'
            ],
            [
                'id' => 103,
                'user_id' => null,
                'attempted_identity' => 'intruder_probe@gmail.com',
                'ip_address' => '185.220.101.5',
                'user_agent' => 'Python-urllib/3.11',
                'status' => 'user_not_found',
                'failure_reason' => 'User identity does not exist',
                'created_at' => date('Y-m-d H:i:s', time() - 21600),
                'timeago' => '6 hours ago',
                'browser' => 'Automated Tool'
            ]
        ];
    }

    /** Count filtered persisted records for pagination without loading the full ledger. */
    public function countAuditRecords(string $type, array $filters = []): ?int
    {
        if (!in_array($type, ['login', 'events'], true)) return null;
        $resource = $type === 'events' ? 'security_events' : 'login_audit';
        if ($this->pdo === null || Database::isMockMode()) {
            $this->readStatuses[$resource] = Database::isMockMode() ? 'demo' : 'unavailable';
            return null;
        }

        $params = [];
        if ($type === 'events') {
            $sql = 'SELECT COUNT(*) FROM security_events WHERE 1=1';
            $severity = trim((string)($filters['severity'] ?? ''));
            $category = trim((string)($filters['category'] ?? ''));
            if ($severity !== '' && $severity !== 'all') { $sql .= ' AND severity = ?'; $params[] = $severity; }
            if ($category !== '' && $category !== 'all') { $sql .= ' AND category = ?'; $params[] = $category; }
        } else {
            $sql = 'SELECT COUNT(*) FROM admin_login_audit WHERE 1=1';
            $status = trim((string)($filters['status'] ?? ''));
            $search = trim((string)($filters['search'] ?? ''));
            if ($status !== '' && $status !== 'all') { $sql .= ' AND status = ?'; $params[] = $status; }
            if ($search !== '') { $sql .= ' AND (attempted_identity LIKE ? OR ip_address LIKE ?)'; $params[] = "%{$search}%"; $params[] = "%{$search}%"; }
        }

        try {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $this->readStatuses[$resource] = 'database';
            return (int)$stmt->fetchColumn();
        } catch (\Throwable $e) {
            $this->readStatuses[$resource] = 'query_error';
            error_log('Admin audit record count failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Get aggregate login statistics.
     */
    public function getLoginStats(): array
    {
        $stats = [
            'total' => 0,
            'success_24h' => 0,
            'failed_24h' => 0,
            'unique_ips_24h' => 0
        ];

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $driver = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
                $since24h = $driver === 'sqlite' ? "datetime('now', '-24 hours')" : 'DATE_SUB(NOW(), INTERVAL 24 HOUR)';
                $q = $this->pdo->query(
                    "SELECT
                        COUNT(*) as total,
                        COALESCE(SUM(CASE WHEN status = 'success' AND created_at >= {$since24h} THEN 1 ELSE 0 END), 0) as s24,
                        COALESCE(SUM(CASE WHEN status != 'success' AND created_at >= {$since24h} THEN 1 ELSE 0 END), 0) as f24,
                        COUNT(DISTINCT CASE WHEN created_at >= {$since24h} THEN ip_address ELSE NULL END) as ip24
                     FROM admin_login_audit"
                )->fetch(\PDO::FETCH_ASSOC);

                if ($q) {
                    $stats['total'] = (int)($q['total'] ?? 0);
                    $stats['success_24h'] = (int)($q['s24'] ?? 0);
                    $stats['failed_24h'] = (int)($q['f24'] ?? 0);
                    $stats['unique_ips_24h'] = (int)($q['ip24'] ?? 0);
                }
                $this->readStatuses['login_stats'] = 'database';
            } catch (\Throwable $e) {
                $this->readStatuses['login_stats'] = 'query_error';
                error_log('Admin login statistics read failed: ' . $e->getMessage());
                return $stats;
            }
        } else {
            $this->readStatuses['login_stats'] = Database::isMockMode() ? 'demo' : 'unavailable';
        }

        if ($this->readStatuses['login_stats'] === 'demo') {
            $stats = [
                'total' => 142,
                'success_24h' => 18,
                'failed_24h' => 2,
                'unique_ips_24h' => 5
            ];
        }

        return $stats;
    }

    // =========================================================================
    // 5. SECURITY EVENTS & THREAT MONITORING
    // =========================================================================

    /**
     * Record a system security event.
     */
    public function recordSecurityEvent(
        string $category,
        string $severity,
        string $description,
        ?array $meta = null,
        ?int $actorId = null,
        ?string $actorName = null,
        ?string $ip = null
    ): bool {
        $ip = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'CLI / System Engine';
        $metaJson = $meta !== null ? json_encode($meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $createdAt = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'sqlite' ? 'CURRENT_TIMESTAMP' : 'NOW()';
                $stmt = $this->pdo->prepare(
                    "INSERT INTO security_events (category, severity, actor_id, actor_name, description, metadata_json, ip_address, user_agent, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, {$createdAt})"
                );
                $stmt->execute([$category, $severity, $actorId, $actorName ?? 'system', $description, $metaJson, $ip, $userAgent]);
                return true;
            } catch (\Throwable $e) {
                // Callers that protect a security-sensitive mutation can fail
                // closed when its durable audit row is required.
                return false;
            }
        }

        return false;
    }

    /**
     * Fetch security events with filters.
     */
    public function getSecurityEvents(array $filters = []): array
    {
        $limit = max(1, min(500, (int)($filters['limit'] ?? 50)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        $severity = trim((string)($filters['severity'] ?? ''));
        $category = trim((string)($filters['category'] ?? ''));

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $sql = "SELECT id, category, severity, actor_id, actor_name, target_type, target_id, description, metadata_json, ip_address, user_agent, created_at
                        FROM security_events WHERE 1=1";
                $params = [];

                if ($severity !== '' && $severity !== 'all') {
                    $sql .= " AND severity = ?";
                    $params[] = $severity;
                }
                if ($category !== '' && $category !== 'all') {
                    $sql .= " AND category = ?";
                    $params[] = $category;
                }

                $sql .= " ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rows as &$r) {
                    $r['timeago'] = self::formatTimeAgo($r['created_at']);
                    $r['meta'] = !empty($r['metadata_json']) ? json_decode($r['metadata_json'], true) : [];
                }
                unset($r);
                $this->readStatuses['security_events'] = 'database';
                return $rows;
            } catch (\Throwable $e) {
                $this->readStatuses['security_events'] = 'query_error';
                error_log('Admin security event read failed: ' . $e->getMessage());
                return [];
            }
        }

        $this->readStatuses['security_events'] = Database::isMockMode() ? 'demo' : 'unavailable';
        if ($this->readStatuses['security_events'] !== 'demo') return [];
        // Mock fallback rows
        return [
            [
                'id' => 1,
                'category' => 'auth',
                'severity' => 'info',
                'actor_id' => 1,
                'actor_name' => 'DT Brand Admin',
                'description' => 'Master Administrator authenticated via secure console',
                'ip_address' => '192.0.2.1',
                'created_at' => date('Y-m-d H:i:s', time() - 900),
                'timeago' => '15 min ago',
                'meta' => []
            ],
            [
                'id' => 2,
                'category' => 'security_policy',
                'severity' => 'info',
                'actor_id' => 1,
                'actor_name' => 'DT Brand Admin',
                'description' => 'Granular Role-Permission matrix initialized and calibrated',
                'ip_address' => '192.0.2.1',
                'created_at' => date('Y-m-d H:i:s', time() - 3600),
                'timeago' => '1 hour ago',
                'meta' => ['modules' => 14, 'actions' => 16]
            ],
            [
                'id' => 3,
                'category' => 'brute_force_alert',
                'severity' => 'warning',
                'actor_id' => null,
                'actor_name' => 'Firewall Guardian',
                'description' => 'Multiple failed admin authentication attempts detected and throttled',
                'ip_address' => '185.220.101.5',
                'created_at' => date('Y-m-d H:i:s', time() - 21600),
                'timeago' => '6 hours ago',
                'meta' => ['attempts' => 5, 'ip' => '185.220.101.5']
            ]
        ];
    }

    /**
     * Compute comprehensive security health overview.
     */
    public function getSecurityOverview(): array
    {
        $users = $this->getAdminUsers();
        $sessions = $this->getActiveSessions();
        $loginStats = $this->getLoginStats();

        $activeStaff = 0;
        foreach ($users as $u) {
            if (($u['status'] ?? 'active') === 'active') {
                $activeStaff++;
            }
        }

        // Calculate security health score (0 - 100)
        $score = 100;
        if ($loginStats['failed_24h'] > 10) $score -= 15;
        elseif ($loginStats['failed_24h'] > 3) $score -= 5;

        $hasMultipleSupers = false;
        $superCount = 0;
        foreach ($users as $u) {
            if ($u['role'] === 'super_admin' && $u['status'] === 'active') {
                $superCount++;
            }
        }
        if ($superCount > 1) $hasMultipleSupers = true;

        $dataLive = $this->getReadStatus('admin_users') === 'database'
            && $this->getReadStatus('admin_session_counts') === 'database'
            && $this->activeSessionsReadStatus === 'database'
            && $this->getReadStatus('login_stats') === 'database';

        return [
            'total_staff'        => count($users),
            'active_staff'       => $activeStaff,
            'active_sessions'    => count($sessions),
            'signins_24h'        => $loginStats['success_24h'],
            'failed_attempts_24h'=> $loginStats['failed_24h'],
            'health_score'       => max(60, $score),
            'super_admin_count'  => $superCount,
            'data_live'          => $dataLive,
            'status_label'       => $score >= 90 ? 'Optimal' : ($score >= 75 ? 'Guarded' : 'Elevated Threat')
        ];
    }

    // =========================================================================
    // 6. EXPORT ENGINE WITH CSV FORMULA INJECTION SANITIZATION
    // =========================================================================

    /**
     * Export login audit or security event logs to RFC-4180 CSV with formula sanitization.
     */
    public function exportAuditCsv(string $type = 'login', array $filters = []): string
    {
        if (!in_array($type, ['login', 'events'], true)) return '';
        if ($this->pdo === null || Database::isMockMode()) return '';
        $output = fopen('php://temp', 'r+');
        $status = trim((string)($filters['status'] ?? ''));
        $search = trim((string)($filters['search'] ?? ''));
        $category = trim((string)($filters['category'] ?? ''));
        $severity = trim((string)($filters['severity'] ?? ''));
        if ($type === 'events') {
            $countSql = 'SELECT COUNT(*) FROM security_events WHERE 1=1';
            $countParams = [];
            if ($severity !== '' && $severity !== 'all') { $countSql .= ' AND severity = ?'; $countParams[] = $severity; }
            if ($category !== '' && $category !== 'all') { $countSql .= ' AND category = ?'; $countParams[] = $category; }
        } else {
            $countSql = 'SELECT COUNT(*) FROM admin_login_audit WHERE 1=1';
            $countParams = [];
            if ($status !== '' && $status !== 'all') { $countSql .= ' AND status = ?'; $countParams[] = $status; }
            if ($search !== '') { $countSql .= ' AND (attempted_identity LIKE ? OR ip_address LIKE ?)'; $countParams[] = "%{$search}%"; $countParams[] = "%{$search}%"; }
        }
        try {
            $countStmt = $this->pdo->prepare($countSql);
            $countStmt->execute($countParams);
            $expectedCount = (int)$countStmt->fetchColumn();
        } catch (\Throwable $e) {
            error_log('Admin audit export count failed: ' . $e->getMessage());
            fclose($output);
            return '';
        }
        if ($type === 'events') {
            fputcsv($output, ['Event ID', 'Category', 'Severity', 'Actor', 'Description', 'Client IP', 'Timestamp'], ',', '"', '');
        } else {
            fputcsv($output, ['Record ID', 'Attempted Identity', 'Status', 'Failure Reason', 'Client IP', 'Browser / Agent', 'Timestamp'], ',', '"', '');
        }
        $exportedCount = 0;
        for ($offset = 0; $offset < $expectedCount; $offset += 500) {
            $pageFilters = $filters;
            $pageFilters['limit'] = 500;
            $pageFilters['offset'] = $offset;
            $rows = $type === 'events' ? $this->getSecurityEvents($pageFilters) : $this->getLoginAudit($pageFilters);
            if ($this->getReadStatus($type === 'events' ? 'security_events' : 'login_audit') !== 'database') break;
            foreach ($rows as $row) {
                if ($type === 'events') {
                    $values = [$row['id'] ?? '', $row['category'] ?? '', $row['severity'] ?? '', $row['actor_name'] ?? '', $row['description'] ?? '', $row['ip_address'] ?? '', $row['created_at'] ?? ''];
                } else {
                    $values = [$row['id'] ?? '', $row['attempted_identity'] ?? '', $row['status'] ?? '', $row['failure_reason'] ?? 'N/A', $row['ip_address'] ?? '', $row['browser'] ?? ($row['user_agent'] ?? ''), $row['created_at'] ?? ''];
                }
                fputcsv($output, array_map(static fn($value): string => self::sanitizeCsvValue((string)$value), $values), ',', '"', '');
            }
            $exportedCount += count($rows);
            if (count($rows) < min(500, $expectedCount - $offset)) break;
        }
        if ($exportedCount !== $expectedCount) {
            fputcsv($output, ['EXPORT INCOMPLETE', 'Expected ' . $expectedCount . ' records; exported ' . $exportedCount . '. Retry after checking audit storage.'], ',', '"', '');
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);
        return $csv ?: '';
    }

    /**
     * Neutralize CSV formula injection attacks by prefixing sensitive symbols with a single quote.
     */
    public static function sanitizeCsvValue(string $val): string
    {
        if (preg_match('/^(?:[\t\r]|[\s\x00-\x1F]*[=+@-])/', $val)) {
            return "'" . $val;
        }
        return $val;
    }

    // =========================================================================
    // HELPER FUNCTIONS
    // =========================================================================

    public static function formatTimeAgo(?string $ts): string
    {
        if (empty($ts)) return 'Never';
        $diff = time() - (int)strtotime($ts);
        if ($diff < 60) return 'Just now';
        if ($diff < 3600) return floor($diff / 60) . ' min ago';
        if ($diff < 86400) return floor($diff / 3600) . ' hours ago';
        return floor($diff / 86400) . ' days ago';
    }

    public static function detectDeviceType(?string $ua): string
    {
        if (empty($ua)) return 'desktop';
        if (preg_match('/(tablet|ipad|playbook|silk)|(android(?!.*mobi))/i', $ua)) {
            return 'tablet';
        }
        if (preg_match('/(mobi|iphone|ipod|blackberry|opera mini|iemobile)/i', $ua)) {
            return 'mobile';
        }
        return 'desktop';
    }

    public static function detectBrowser(?string $ua): string
    {
        if (empty($ua)) return 'Unknown';
        if (strpos($ua, 'Chrome') !== false) return 'Chrome';
        if (strpos($ua, 'Safari') !== false) return 'Safari';
        if (strpos($ua, 'Firefox') !== false) return 'Firefox';
        if (strpos($ua, 'Edge') !== false) return 'Edge';
        if (strpos($ua, 'curl') !== false) return 'cURL CLI';
        if (strpos($ua, 'Python') !== false) return 'Python Script';
        return 'Browser';
    }
}
