<?php
declare(strict_types=1);

namespace DTBrand;

/**
 * SystemManager.php — Central Enterprise System Administration & Governance Suite
 * DT Brand's & Jai Hanuman Tex
 *
 * Section 36: System Admin Implementation
 * General Settings, Environment Telemetry, Database Health & Optimization,
 * Migration Status, Cache Studio, Storage Usage, System Logs with Secret Redaction,
 * Cron & Background Jobs, 8-Pillar Health Engine, Maintenance Mode Controller,
 * Feature Flags Engine, and Database Snapshots & Re-Auth Restore.
 *
 * Dangerous Operations Governance:
 * Explicit super_admin permission, CSRF token validation, password re-authentication,
 * and forensic audit logging via AuditManager.
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AuditManager.php';
require_once __DIR__ . '/CronSchedule.php';
require_once __DIR__ . '/OrderManager.php';
require_once __DIR__ . '/RateLimiter.php';

class SystemManager
{
    private const EXECUTABLE_CRON_JOBS = ['order_timeout_cleanup', 'backup_hourly_snapshot'];
    private const SETTINGS_SECTION_KEYS = [
        // Legacy feature switches and pagination/debug values have no runtime
        // consumers. Keep them out of the writable settings contract until a
        // real UI and application behavior are implemented for each option.
        'general' => ['site_name', 'tagline', 'admin_email', 'support_phone', 'whatsapp_number', 'timezone', 'currency_code', 'currency_symbol', 'date_format', 'app_name', 'app_url', 'store_email', 'store_phone', 'store_whatsapp', 'currency', 'business_address', 'upi_vpa'],
        'mail' => ['mail_driver', 'smtp_host', 'smtp_port', 'smtp_user', 'smtp_username', 'smtp_pass', 'smtp_password', 'smtp_encryption', 'from_email', 'from_name', 'mail_from_email', 'mail_from_name'],
        'seo' => ['meta_title', 'meta_description', 'meta_keywords', 'og_image', 'canonical_url', 'ga_id', 'gsc_verification', 'robots'],
        'b2b' => ['min_order_qty', 'min_order_amount', 'gst_required', 'wholesale_discount_pct', 'credit_days_allowed', 'min_wholesale_order', 'min_reseller_order', 'cod_min_order', 'cod_max_order', 'cod_fee', 'reseller_commission_pct', 'credit_period_days', 'low_stock_threshold', 'auto_approve_wholesale', 'auto_approve_reseller', 'require_gst_wholesale', 'require_pan_reseller'],
        'payments' => ['upi_id', 'upi_merchant_code', 'razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret', 'razorpay_mode', 'cashfree_app_id', 'cashfree_secret_key', 'cashfree_secret', 'cashfree_mode', 'upi_vpa_primary', 'upi_mcc', 'upi_qr_expiry_min', 'enable_cod', 'enable_upi', 'enable_razorpay', 'enable_cashfree'],
        'security' => ['session_lifetime_min', 'max_login_attempts', 'lockout_minutes', 'enforce_2fa', 'require_strong_passwords', 'ip_whitelist', 'session_timeout', 'lockout_duration', 'min_password_length', 'audit_retention_days', 'log_retention_days', 'force_https', 'enable_2fa', 'rate_limit_api', 'log_all_requests'],
        'notifications_settings' => ['whatsapp_notify_orders', 'email_notify_orders', 'sms_notify_orders', 'telegram_notify_orders'],
        'maintenance' => ['maintenance_message', 'maintenance_eta', 'maintenance_whitelist_ips'],
    ];

    private static ?self $instance = null;
    private ?\PDO $pdo = null;
    private ?bool $databaseReachable = null;
    private string $healthHistoryReadStatus = 'not_checked';
    private string $healthHistoryWriteStatus = 'not_attempted';

    private function __construct(?\PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->ensureTablesExist();
    }

    public static function getInstance(?\PDO $pdo = null): self
    {
        if (self::$instance === null || $pdo !== null) {
            self::$instance = new self($pdo);
        }
        return self::$instance;
    }

    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    public static function cronJobHasHandler(string $jobCode): bool
    {
        return in_array(trim($jobCode), self::EXECUTABLE_CRON_JOBS, true);
    }

    /** True only when a real PDO connection is available for persisted operations. */
    private function databaseAvailable(): bool
    {
        if (!($this->pdo instanceof \PDO) || Database::isMockMode()) return false;
        if ($this->databaseReachable === null) {
            try {
                $this->pdo->query('SELECT 1');
                $this->databaseReachable = true;
            } catch (\Throwable $e) {
                $this->databaseReachable = false;
            }
        }
        return $this->databaseReachable;
    }

    public function isDatabaseAvailable(): bool
    {
        return $this->databaseAvailable();
    }

    public function isSystemTableAvailable(string $table): bool
    {
        $allowed = ['settings', 'feature_flags', 'cron_jobs', 'system_logs', '_migrations'];
        if (!$this->databaseAvailable() || !in_array($table, $allowed, true)) return false;
        try {
            $this->pdo->query("SELECT 1 FROM `{$table}` LIMIT 0");
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function parseIniBytes(string $value): ?float
    {
        $value = trim($value);
        if ($value === '-1') return INF;
        if (!preg_match('/^([0-9]+(?:\.[0-9]+)?)\s*([KMG]?)B?$/i', $value, $matches)) return null;
        $factor = match (strtoupper($matches[2])) {
            'G' => 1073741824,
            'M' => 1048576,
            'K' => 1024,
            default => 1
        };
        return (float)$matches[1] * $factor;
    }

    private function isOpcacheActive(): bool
    {
        if (!function_exists('opcache_get_status')) return false;
        $status = @opcache_get_status(false);
        return is_array($status) && !empty($status['opcache_enabled']);
    }

    /**
     * Self-healing table initialization
     */
    private function ensureTablesExist(): void
    {
        if ($this->pdo === null || Database::isMockMode()) {
            return;
        }

        try {
            $this->pdo->exec("CREATE TABLE IF NOT EXISTS `settings` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `key_name` VARCHAR(100) NOT NULL UNIQUE,
                `value` TEXT NULL,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->pdo->exec("CREATE TABLE IF NOT EXISTS `feature_flags` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `flag_key` VARCHAR(64) NOT NULL UNIQUE,
                `title` VARCHAR(128) NOT NULL,
                `description` VARCHAR(255) NULL,
                `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
                `category` VARCHAR(64) NOT NULL DEFAULT 'core',
                `updated_by` INT NULL,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_ff_key` (`flag_key`),
                INDEX `idx_ff_enabled` (`is_enabled`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->pdo->exec("CREATE TABLE IF NOT EXISTS `cron_jobs` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `job_code` VARCHAR(64) NOT NULL UNIQUE,
                `name` VARCHAR(128) NOT NULL,
                `description` VARCHAR(255) NULL,
                `schedule` VARCHAR(64) NOT NULL DEFAULT '0 * * * *',
                `is_active` TINYINT(1) NOT NULL DEFAULT 0,
                `last_run_at` DATETIME NULL,
                `next_run_at` DATETIME NULL,
                `last_status` ENUM('idle', 'running', 'success', 'error') NOT NULL DEFAULT 'idle',
                `last_error` TEXT NULL,
                `last_duration_ms` INT NOT NULL DEFAULT 0,
                `total_runs` INT NOT NULL DEFAULT 0,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX `idx_cron_code` (`job_code`),
                INDEX `idx_cron_active` (`is_active`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            $this->pdo->exec("CREATE TABLE IF NOT EXISTS `system_logs` (
                `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
                `channel` VARCHAR(32) NOT NULL DEFAULT 'system',
                `level` ENUM('DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL') NOT NULL DEFAULT 'INFO',
                `message` TEXT NOT NULL,
                `context` JSON NULL,
                `ip_address` VARCHAR(45) NULL,
                `user_agent` VARCHAR(255) NULL,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_syslog_channel_level` (`channel`, `level`),
                INDEX `idx_syslog_created` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } catch (\Throwable $e) {
            // Self-healing silent catch
        }
    }

    // =========================================================================
    // 1. GENERAL SYSTEM SETTINGS
    // =========================================================================

    /**
     * Read settings while preserving whether the database result is known.
     * @return array{status:'database'|'query_error'|'demo'|'unavailable',settings:array<string,mixed>}
     */
    public function getSettingsReadResult(?string $section = null): array
    {
        $settings = [];
        $readStatus = Database::isDemoMode() ? 'demo' : 'unavailable';

        if ($this->databaseAvailable()) {
            try {
                $stmt = $this->pdo->query('SELECT `key_name`, `value` FROM `settings`');
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $settings[$row['key_name']] = (string)($row['value'] ?? '');
                }
                $readStatus = 'database';
            } catch (\Throwable $e) {
                $readStatus = 'query_error';
                error_log('SystemManager settings read failed: ' . $e->getMessage());
            }
        }

        $sections = [];
        foreach (self::SETTINGS_SECTION_KEYS as $sec => $keys) {
            $sections[$sec] = [];
            foreach ($keys as $k) {
                $sections[$sec][$k] = $settings[$k] ?? '';
            }
        }

        $result = $section !== null ? ($sections[$section] ?? []) : array_merge($settings, $sections);
        return ['status' => $readStatus, 'settings' => $result];
    }

    /**
     * Retrieve all key-value settings as an associative map or by specific section.
     * @param string|null $section Optional settings section.
     * @return array<string,mixed>
     */
    public function getSettings(?string $section = null): array
    {
        return $this->getSettingsReadResult($section)['settings'];
    }

    /** @return list<string>|null */
    public function getAllowedSettingsKeys(string $section): ?array
    {
        return self::SETTINGS_SECTION_KEYS[$section] ?? null;
    }

    /**
     * Retrieve a single setting by key name with fallback default
     */
    public function getSetting(string $key, ?string $default = null): ?string
    {
        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $this->pdo->prepare('SELECT `value` FROM `settings` WHERE `key_name` = ?');
                $stmt->execute([$key]);
                $val = $stmt->fetchColumn();
                if ($val !== false && $val !== null) {
                    return (string)$val;
                }
            } catch (\Throwable $e) {}
        }
        $val = $default;
        if (is_array($val)) {
            return json_encode($val);
        }
        return $val !== null ? (string)$val : null;
    }

    /**
     * Save multiple settings keys
     * @param array<string,mixed> $kv
     * @return array{success:bool, saved:int, message:string}
     */
    public function updateSettings(array $kv, ?int $adminId = null): array
    {
        if (!$this->databaseAvailable()) {
            return ['success' => false, 'saved' => 0, 'message' => 'Settings were not saved because the database is unavailable.'];
        }
        if (array_key_exists('maintenance_eta', $kv) && !self::isValidMaintenanceEta($kv['maintenance_eta'])) {
            return ['success' => false, 'saved' => 0, 'message' => 'Estimated return time must be a valid Asia/Kolkata date and time or blank.'];
        }
        $saved = 0;
        $settingsReadResult = $this->getSettingsReadResult();
        if ($settingsReadResult['status'] !== 'database') {
            return ['success' => false, 'saved' => 0, 'message' => 'Current settings could not be read; no changes were saved.'];
        }
        $oldSettings = $settingsReadResult['settings'];

        if ($this->pdo !== null && !Database::isMockMode()) {
            $ownsTransaction = !$this->pdo->inTransaction();
            try {
                if ($ownsTransaction) $this->pdo->beginTransaction();
                $stmt = $this->pdo->prepare(
                    'INSERT INTO `settings` (`key_name`, `value`) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)'
                );
                foreach ($kv as $k => $v) {
                    $key = trim((string)$k);
                    if ($key === '' || strlen($key) > 100) continue;
                    $valStr = is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE);
                    if (preg_match('/(password|secret|token|private_key)/i', $key) && trim((string)$valStr) === '') continue;
                    $stmt->execute([$key, $valStr]);
                    $saved++;
                }
                if ($saved === 0) {
                    if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
                    return ['success' => false, 'saved' => 0, 'message' => 'No valid settings were supplied.'];
                }
                if ($ownsTransaction) $this->pdo->commit();
            } catch (\Throwable $e) {
                if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
                return ['success' => false, 'saved' => 0, 'message' => 'Settings could not be saved because of a database error.'];
            }
        } else {
            return ['success' => false, 'saved' => 0, 'message' => 'Settings were not saved because the database is unavailable.'];
        }

        // Audit log setting change
        AuditManager::getInstance()->log(
            'system',
            'update_settings',
            'settings',
            'general',
            $this->maskSensitiveData($oldSettings),
            $this->maskSensitiveData($this->getSettings()),
            'success',
            "Updated {$saved} system settings keys.",
            $adminId
        );

        return [
            'success' => true,
            'saved' => $saved,
            'message' => "Successfully saved {$saved} system setting(s)."
        ];
    }

    /**
     * Reset system settings to platform defaults
     */
    public function resetSettingsToDefault(?int $adminId = null): array
    {
        $defaults = [
            'app_name' => 'DT Brand\'s & Jai Hanuman Tex',
            'app_url' => 'https://jaihanumantex.in',
            'store_email' => 'sales@jaihanumantex.in',
            'store_phone' => '+91 70463 63528',
            'store_whatsapp' => '917046363528',
            'timezone' => 'Asia/Kolkata',
            'currency_code' => 'INR',
            'currency_symbol' => '₹',
            'order_prefix' => 'JH-',
            'invoice_prefix' => 'INV-',
            'pagination_limit' => '25',
            'session_lifetime' => '120',
            'rate_limit_api_rpm' => '60',
            'debug_mode' => '0',
            'maintenance_mode' => '0'
        ];

        return $this->updateSettings($defaults, $adminId);
    }

    // =========================================================================
    // 2. ENVIRONMENT & RUNTIME TELEMETRY
    // =========================================================================

    /**
     * Retrieve server environment diagnostics (strictly sanitizing secrets)
     * @return array<string,mixed>
     */
    public function getEnvironmentStatus(): array
    {
        $extensions = [
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'curl' => extension_loaded('curl'),
            'mbstring' => extension_loaded('mbstring'),
            'gd' => extension_loaded('gd') || extension_loaded('imagick'),
            'openssl' => extension_loaded('openssl'),
            'json' => extension_loaded('json'),
            'zip' => extension_loaded('zip'),
            'fileinfo' => extension_loaded('fileinfo'),
            'opcache' => $this->isOpcacheActive()
        ];

        $root = dirname(__DIR__);
        $diskTotal = @disk_total_space($root);
        $diskFree = @disk_free_space($root);
        $diskUsedPct = is_numeric($diskTotal) && (float)$diskTotal > 0 && is_numeric($diskFree) ? round((((float)$diskTotal - (float)$diskFree) / (float)$diskTotal) * 100, 1) : null;

        $dbConnected = false;
        $dbVersion = null;
        $dbCharset = null;
        $dbCollation = null;
        if ($this->databaseAvailable()) {
            try {
                $dbVersion = $this->pdo->getAttribute(\PDO::ATTR_SERVER_VERSION) ?: null;
                $dbConnected = true;
                if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
                    try {
                        $dbMeta = $this->pdo->query('SELECT @@character_set_database AS charset_name, @@collation_database AS collation_name')->fetch(\PDO::FETCH_ASSOC);
                        $dbCharset = $dbMeta['charset_name'] ?? null;
                        $dbCollation = $dbMeta['collation_name'] ?? null;
                    } catch (\Throwable $e) {
                        // Connectivity remains valid; the optional metadata is unavailable.
                    }
                }
            } catch (\Throwable $e) {
                $dbConnected = false;
            }
        }

        return [
            'php_version' => PHP_VERSION,
            'php_sapi' => PHP_SAPI,
            'memory_limit' => ini_get('memory_limit') ?: 'Unknown',
            'memory_current' => round(memory_get_usage(true) / (1024 * 1024), 2) . ' MB',
            'max_execution_time' => (ini_get('max_execution_time') ?: 'Unknown') . (ini_get('max_execution_time') ? 's' : ''),
            'upload_max_filesize' => ini_get('upload_max_filesize') ?: 'Unknown',
            'post_max_size' => ini_get('post_max_size') ?: 'Unknown',
            'display_errors' => (bool)ini_get('display_errors'),
            'server_os' => PHP_OS . ' (' . php_uname('m') . ')',
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'server_time' => date('Y-m-d H:i:s T'),
            'timezone' => date_default_timezone_get(),
            'project_root' => $root,
            'document_root' => $_SERVER['DOCUMENT_ROOT'] ?? null,
            'disk_total_gb' => is_numeric($diskTotal) ? round((float)$diskTotal / (1024 * 1024 * 1024), 2) : null,
            'disk_free_gb' => is_numeric($diskFree) ? round((float)$diskFree / (1024 * 1024 * 1024), 2) : null,
            'disk_used_percent' => $diskUsedPct,
            'extensions' => $extensions,
            'database' => [
                'status' => $dbConnected ? 'connected' : 'unavailable',
                'version' => $dbVersion,
                'charset' => $dbCharset,
                'collation' => $dbCollation
            ]
        ];
    }

    // =========================================================================
    // 3. DATABASE STATUS & OPTIMIZATION
    // =========================================================================

    /**
     * Get database table breakdown, row counts, and storage metrics
     * @return array<string,mixed>
     */
    public function getDatabaseStatus(): array
    {
        $tables = [];
        $totalRows = 0;
        $totalSizeKb = 0;
        $latencyMs = null;
        $queryOk = false;

        if ($this->pdo !== null && !Database::isMockMode()) {
            $t0 = microtime(true);
            try {
                $stmt = $this->pdo->query('SHOW TABLE STATUS');
                $latencyMs = round((microtime(true) - $t0) * 1000, 2);
                $queryOk = true;

                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $size = ((int)($row['Data_length'] ?? 0) + (int)($row['Index_length'] ?? 0)) / 1024;
                    $totalSizeKb += $size;
                    $totalRows += (int)($row['Rows'] ?? 0);
                    $tables[] = [
                        'name' => $row['Name'],
                        'engine' => $row['Engine'] ?? 'InnoDB',
                        'rows' => (int)($row['Rows'] ?? 0),
                        'size_kb' => round($size, 1),
                        'collation' => $row['Collation'] ?? 'utf8mb4_unicode_ci'
                    ];
                }
            } catch (\Throwable $e) {
                // Fall back
            }
        }

        return [
            'tables' => $tables,
            'table_count' => count($tables),
            'total_rows' => $totalRows,
            'total_size_mb' => round($totalSizeKb / 1024, 2),
            'latency_ms' => $latencyMs,
            'status' => $queryOk ? 'available' : 'unavailable',
            'available' => $queryOk
        ];
    }

    /**
     * Run table optimization / defragmentation
     */
    public function optimizeTables(array $tables = [], ?int $adminId = null): array
    {
        if (!$this->databaseAvailable()) return ['success' => false, 'optimized_tables' => [], 'count' => 0, 'message' => 'Tables were not optimized because the database is unavailable.'];
        $driver = (string)$this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $targetTables = $tables;
        $optimized = 0;
        $record = function (bool $success, array $targets, int $count, string $message) use ($driver, $adminId): void {
            AuditManager::getInstance()->log(
                'system', 'optimize_database', 'database', $driver,
                null, ['tables' => $targets, 'optimized_count' => $count],
                $success ? 'success' : 'failure', $message, $adminId
            );
        };

        try {
            if ($driver === 'sqlite') {
                $this->pdo->exec('PRAGMA optimize');
                $optimized = 1;
                $targetTables = ['sqlite_database'];
                $message = 'SQLite PRAGMA optimize completed.';
            } else {
                $availableTables = $this->pdo->query("SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")->fetchAll(\PDO::FETCH_COLUMN);
                $cleanTables = empty($tables)
                    ? $availableTables
                    : array_values(array_intersect(array_map('strval', $tables), $availableTables));
                if (empty($cleanTables)) {
                    $message = 'No eligible database tables were found to optimize.';
                    $record(false, [], 0, $message);
                    return ['success' => false, 'optimized_tables' => [], 'count' => 0, 'message' => $message];
                }
                $quotedTables = array_map(fn($table) => '`' . str_replace('`', '``', (string)$table) . '`', $cleanTables);
                $tableList = implode(', ', $quotedTables);
                $optStmt = $this->pdo->query("OPTIMIZE TABLE {$tableList}");
                $failedTables = [];
                if ($optStmt) {
                    do {
                        foreach ($optStmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                            if (strtolower((string)($row['Msg_type'] ?? '')) === 'error') {
                                $failedTables[] = (string)($row['Table'] ?? 'unknown');
                            }
                        }
                    } while ($optStmt->nextRowset());
                    $optStmt->closeCursor();
                }
                $targetTables = $cleanTables;
                $failedTables = array_unique($failedTables);
                $optimized = max(0, count($cleanTables) - count($failedTables));
                if ($failedTables !== []) {
                    $message = "Optimization completed with errors on " . count($failedTables) . " table(s).";
                    $record(false, $targetTables, $optimized, $message);
                    return ['success' => false, 'optimized_tables' => $targetTables, 'count' => $optimized, 'failed_tables' => array_values($failedTables), 'message' => $message];
                }
                $message = 'OPTIMIZE TABLE completed for ' . $optimized . ' table(s).';
            }
        } catch (\Throwable $e) {
            $message = 'Database optimization failed before completion.';
            $record(false, $targetTables, $optimized, $message);
            return ['success' => false, 'optimized_tables' => $targetTables, 'count' => $optimized, 'message' => $message];
        }

        $record(true, $targetTables, $optimized, $message);
        return [
            'success' => true,
            'optimized_tables' => $targetTables,
            'count' => $optimized,
            'driver' => $driver,
            'message' => $message
        ];
    }

    // =========================================================================
    // 4. MIGRATION STATUS & GOVERNANCE
    // =========================================================================

    /**
     * Inspect all canonical migration scripts and executed migration records
     * @return array<string,mixed>
     */
    public function getMigrationStatus(): array
    {
        $migDir = dirname(__DIR__) . '/database/migrations';
        $canonicalMigrations = [];

        if (is_dir($migDir)) {
            $files = glob($migDir . '/*.sql') ?: [];
            sort($files);
            foreach ($files as $file) {
                $fname = basename($file);
                $size = filesize($file);
                $sha = hash_file('sha256', $file);
                $canonicalMigrations[] = [
                    'identifier' => $fname,
                    'path' => $file,
                    'size_bytes' => $size,
                    'checksum' => $sha !== false ? $sha : null,
                    'executed' => null,
                    'status' => 'unknown'
                ];
            }
        }

        return [
            'total_canonical' => count($canonicalMigrations),
            'verified_count' => 0,
            'pending_count' => null,
            'state' => 'unknown',
            'migrations' => $canonicalMigrations
        ];
    }

    /** Compare checked-in migration files with the database ledger without applying SQL. */
    public function getMigrationGovernance(): array
    {
        $migrationDir = dirname(__DIR__) . '/database/migrations';
        $files = is_dir($migrationDir) ? (glob($migrationDir . '/*.sql') ?: []) : [];
        sort($files, SORT_STRING);
        $canonical = [];
        foreach ($files as $file) {
            $name = basename($file);
            $canonical[$name] = [
                'migration' => $name,
                'description' => 'Checked-in migration file; status depends on the database ledger.',
                'applied_at' => null,
                'execution_time_ms' => null,
                'status' => 'unknown',
            ];
        }

        if (!$this->databaseAvailable()) {
            $readStatus = Database::isDemoMode() ? 'demo' : 'unavailable';
            return ['available' => false, 'read_status' => $readStatus, 'canonical_count' => count($canonical), 'applied_count' => null, 'pending_count' => null, 'orphaned_count' => null, 'migrations' => array_values($canonical)];
        }

        try {
            $rows = $this->pdo->query('SELECT * FROM `_migrations`')->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log('SystemManager migration governance read failed: ' . $e->getMessage());
            return ['available' => false, 'read_status' => 'query_error', 'canonical_count' => count($canonical), 'applied_count' => null, 'pending_count' => null, 'orphaned_count' => null, 'migrations' => array_values($canonical)];
        }

        $appliedRecords = [];
        foreach ($rows as $row) {
            $identifier = trim((string)($row['migration'] ?? $row['filename'] ?? ''));
            if ($identifier === '') continue;
            $key = basename(str_replace('\\', '/', $identifier));
            $appliedRecords[$key] = [
                'migration' => $identifier,
                'description' => 'Recorded as applied in the database ledger.',
                'applied_at' => $row['applied_at'] ?? $row['created_at'] ?? null,
                'execution_time_ms' => isset($row['execution_time_ms']) ? (int)$row['execution_time_ms'] : null,
                'status' => 'orphaned',
            ];
        }

        $appliedCount = 0;
        $pendingCount = 0;
        foreach ($canonical as $name => &$record) {
            if (isset($appliedRecords[$name])) {
                $record = array_merge($record, $appliedRecords[$name], ['status' => 'applied']);
                unset($appliedRecords[$name]);
                $appliedCount++;
            } else {
                $record['status'] = 'pending';
                $pendingCount++;
            }
        }
        unset($record);

        $migrations = array_merge(array_values($canonical), array_values($appliedRecords));
        usort($migrations, static fn($a, $b) => strcmp((string)$a['migration'], (string)$b['migration']));
        return [
            'available' => true,
            'read_status' => 'database',
            'canonical_count' => count($canonical),
            'applied_count' => $appliedCount,
            'pending_count' => $pendingCount,
            'orphaned_count' => count($appliedRecords),
            'migrations' => $migrations,
        ];
    }

    // =========================================================================
    // 5. CACHE MANAGEMENT & PURGE
    // =========================================================================

    /**
     * Get status of OPcache, query cache, and static file cache
     * @return array<string,mixed>
     */
    public function getCacheStatus(): array
    {
        $opcache = [
            'enabled' => function_exists('opcache_get_status') && is_array(@opcache_get_status(false)),
            'memory_used_mb' => 0.0,
            'memory_free_mb' => 0.0,
            'cached_scripts' => 0,
            'hit_rate_pct' => null
        ];

        if ($opcache['enabled']) {
            $status = @opcache_get_status(false);
            if (is_array($status) && isset($status['memory_usage'])) {
                $opcache['memory_used_mb'] = round(($status['memory_usage']['used_memory'] ?? 0) / (1024 * 1024), 2);
                $opcache['memory_free_mb'] = round(($status['memory_usage']['free_memory'] ?? 0) / (1024 * 1024), 2);
                $opcache['cached_scripts'] = $status['opcache_statistics']['num_cached_scripts'] ?? 0;
                $rate = $status['opcache_statistics']['opcache_hit_rate'] ?? null;
                $opcache['hit_rate_pct'] = is_numeric($rate) ? round((float)$rate, 1) : null;
            }
        }

        $cacheDir = dirname(__DIR__) . '/cache';
        if (!file_exists($cacheDir) && !is_link($cacheDir)) {
            $cacheInventory = ['success' => true, 'files' => [], 'size_bytes' => 0, 'message' => ''];
        } elseif (is_link($cacheDir) || !is_dir($cacheDir) || !is_readable($cacheDir)) {
            $cacheInventory = ['success' => false, 'files' => [], 'size_bytes' => 0, 'message' => 'Cache path is not a readable regular directory.'];
        } else {
            $realCacheDir = realpath($cacheDir);
            $expectedParent = realpath(dirname($cacheDir));
            $cacheInventory = $realCacheDir !== false && $expectedParent !== false && dirname($realCacheDir) === $expectedParent
                ? $this->inspectApplicationCache($realCacheDir)
                : ['success' => false, 'files' => [], 'size_bytes' => 0, 'message' => 'Cache directory is outside the application root.'];
        }

        return [
            'opcache' => $opcache,
            'file_cache' => [
                'available' => $cacheInventory['success'],
                'count' => $cacheInventory['success'] ? count($cacheInventory['files']) : null,
                'size_kb' => $cacheInventory['success'] ? round($cacheInventory['size_bytes'] / 1024, 1) : null
            ],
            'asset_version' => (string)filemtime(__FILE__)
        ];
    }

    /**
     * Purge PHP Zend OPcache
     */
    public function purgeOpcache(?int $adminId = null): array
    {
        $status = function_exists('opcache_get_status') ? @opcache_get_status(false) : false;
        $supported = function_exists('opcache_reset') && is_array($status) && !empty($status['opcache_enabled']);
        $reset = false;
        if ($supported) {
            $reset = @opcache_reset();
        }

        AuditManager::getInstance()->log(
            'system',
            'purge_opcache',
            'cache',
            'opcache',
            null,
            ['reset_successful' => $reset],
            $reset ? 'success' : 'warning',
            'Purged server Zend OPcache.',
            $adminId
        );

        return [
            'success' => $reset || !$supported,
            'opcache_reset' => $reset,
            'message' => !$supported ? 'OPcache is not active; no reset was needed.' : ($reset ? 'PHP OPcache successfully purged.' : 'OPcache reset failed.')
        ];
    }

    /**
     * Flush application file-based cache and temporary buffers
     */
    public function flushApplicationCache(?int $adminId = null): array
    {
        $cacheDir = dirname(__DIR__) . '/cache';
        $purgeResult = $this->purgeApplicationCacheDirectory($cacheDir);
        if (empty($purgeResult['success'])) return $purgeResult;
        $deleted = (int)$purgeResult['deleted_files'];

        AuditManager::getInstance()->log(
            'system',
            'flush_cache',
            'cache',
            'application',
            null,
            ['deleted_files' => $deleted],
            'success',
            "Flushed application cache ({$deleted} items).",
            $adminId
        );

        return [
            'success' => true,
            'deleted_files' => $deleted,
            'message' => "Flushed {$deleted} cached application files."
        ];
    }

    /** Inspect regular cache files recursively without following or accepting symlinks. */
    private function inspectApplicationCache(string $realCacheDir): array
    {
        $files = [];
        $sizeBytes = 0;
        $pathPrefix = rtrim($realCacheDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($realCacheDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $entry) {
                $path = $entry->getPathname();
                if ($entry->isLink() || is_link($path)) {
                    return ['success' => false, 'files' => [], 'size_bytes' => 0, 'message' => 'Cache contains a symbolic link; no linked paths were purged.'];
                }
                if (!$entry->isFile()) continue;
                $realFile = realpath($path);
                if ($realFile === false || !str_starts_with($realFile, $pathPrefix)) {
                    return ['success' => false, 'files' => [], 'size_bytes' => 0, 'message' => 'Cache file is outside the expected cache directory.'];
                }
                $fileSize = $entry->getSize();
                if (!is_int($fileSize) || $fileSize < 0) {
                    return ['success' => false, 'files' => [], 'size_bytes' => 0, 'message' => 'Cache file size could not be read completely.'];
                }
                $files[] = $realFile;
                $sizeBytes += $fileSize;
            }
        } catch (\Throwable $e) {
            return ['success' => false, 'files' => [], 'size_bytes' => 0, 'message' => 'Cache directory could not be scanned completely.'];
        }

        return ['success' => true, 'files' => $files, 'size_bytes' => $sizeBytes, 'message' => ''];
    }

    /** Purge every regular file below one cache directory after a complete safe scan. */
    private function purgeApplicationCacheDirectory(string $cacheDir): array
    {
        if (is_link($cacheDir)) return ['success' => false, 'deleted_files' => 0, 'message' => 'Cache directory must not be a symbolic link.'];
        if (!file_exists($cacheDir)) return ['success' => true, 'deleted_files' => 0, 'message' => 'Application cache directory is absent; no files needed removal.'];
        if (!is_dir($cacheDir)) return ['success' => false, 'deleted_files' => 0, 'message' => 'Cache path is not a directory.'];

        $expectedParent = realpath(dirname($cacheDir));
        $realCacheDir = realpath($cacheDir);
        if ($expectedParent === false || $realCacheDir === false || dirname($realCacheDir) !== $expectedParent) {
            return ['success' => false, 'deleted_files' => 0, 'message' => 'Cache directory is outside the application root.'];
        }
        if (!is_writable($realCacheDir)) return ['success' => false, 'deleted_files' => 0, 'message' => 'Cache directory is not writable.'];

        $inventory = $this->inspectApplicationCache($realCacheDir);
        if (empty($inventory['success'])) {
            return ['success' => false, 'deleted_files' => 0, 'message' => $inventory['message']];
        }

        $deleted = 0;
        foreach ($inventory['files'] as $realFile) {
            if (is_link($realFile) || realpath($realFile) !== $realFile || !@unlink($realFile)) {
                return ['success' => false, 'deleted_files' => $deleted, 'message' => 'Some cache files could not be removed safely.'];
            }
            $deleted++;
        }

        return ['success' => true, 'deleted_files' => $deleted, 'message' => "Flushed {$deleted} cached application files."];
    }

    // =========================================================================
    // 6. STORAGE & DISK USAGE
    // =========================================================================

    /**
     * Get storage usage across key platform directories
     * @return array<string,mixed>
     */
    public function getStorageUsage(): array
    {
        $base = dirname(__DIR__);
        $dirs = [
            'uploads' => $base . '/assets/images',
            'backups' => $base . '/backups',
            'database' => $base . '/database',
            'logs' => $base . '/logs',
            'cache' => $base . '/cache'
        ];

        $usage = [];
        foreach ($dirs as $key => $dir) {
            if (!is_dir($dir) || !is_readable($dir)) {
                $usage[$key] = ['available' => false, 'count' => null, 'size_bytes' => null, 'size_mb' => null];
                continue;
            }
            $size = 0;
            $count = 0;
            $scanComplete = true;
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($iterator as $file) {
                    if (!$file->isFile()) continue;
                    $fileSize = $file->getSize();
                    if (!is_int($fileSize) || $fileSize < 0) throw new \RuntimeException('File size unavailable.');
                    $size += $fileSize;
                    $count++;
                }
            } catch (\Throwable $e) {
                $scanComplete = false;
            }
            $usage[$key] = $scanComplete
                ? ['available' => true, 'count' => $count, 'size_bytes' => $size, 'size_mb' => round($size / (1024 * 1024), 2)]
                : ['available' => false, 'count' => null, 'size_bytes' => null, 'size_mb' => null];
        }

        $diskTotal = @disk_total_space($base);
        $diskFree = @disk_free_space($base);
        $diskKnown = is_numeric($diskTotal) && is_numeric($diskFree) && (float)$diskTotal > 0;

        return [
            'directories' => $usage,
            'disk_total_gb' => $diskKnown ? round((float)$diskTotal / (1024 * 1024 * 1024), 2) : null,
            'disk_free_gb' => $diskKnown ? round((float)$diskFree / (1024 * 1024 * 1024), 2) : null,
            'disk_used_gb' => $diskKnown ? round(((float)$diskTotal - (float)$diskFree) / (1024 * 1024 * 1024), 2) : null,
            'disk_used_pct' => $diskKnown ? round((((float)$diskTotal - (float)$diskFree) / (float)$diskTotal) * 100, 1) : null
        ];
    }

    // =========================================================================
    // 7. SYSTEM LOGS FORENSIC INSPECTOR
    // =========================================================================

    /**
     * Retrieve structured system logs & recent PHP error logs with secret masking
     * @param array<string,string>|string|null $filters
     * @param int $limit
     * @param string|null $search
     * @return array<string,mixed>
     */
    public function getSystemLogs(array|string|null $filters = [], int $limit = 100, ?string $search = null): array
    {
        $limit = min(500, max(1, $limit));
        $search = $search !== null ? substr(trim($search), 0, 200) : null;
        if (is_string($filters)) {
            $filters = ['level' => $filters];
        } elseif ($filters === null) {
            $filters = [];
        }
        if ($search !== null && $search !== '') {
            $filters['search'] = $search;
        }

        $logs = [];
        $structuredAvailable = false;
        $structuredReadStatus = Database::isDemoMode() ? 'demo' : 'unavailable';

        // 1. Read from structured system_logs table if connected
        if ($this->databaseAvailable()) {
            try {
                $where = ['1=1'];
                $params = [];

                if (!empty($filters['level'])) {
                    $where[] = '`level` = ?';
                    $params[] = strtoupper((string)$filters['level']);
                }
                if (!empty($filters['channel'])) {
                    $where[] = '`channel` = ?';
                    $params[] = (string)$filters['channel'];
                }
                if (!empty($filters['search'])) {
                    $where[] = '`message` LIKE ?';
                    $params[] = '%' . (string)$filters['search'] . '%';
                }

                $sql = 'SELECT `id`, `channel`, `level`, `message`, `created_at` FROM `system_logs` WHERE ' . implode(' AND ', $where) . ' ORDER BY `id` DESC LIMIT ' . (int)$limit;
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $structuredAvailable = true;
                $structuredReadStatus = 'database';
                while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                    $logs[] = [
                        'id' => (int)$row['id'],
                        'channel' => $row['channel'],
                        'level' => strtolower((string)$row['level']),
                        'message' => $this->maskSensitiveText((string)$row['message']),
                        'context' => $this->maskSensitiveData(json_decode((string)($row['context'] ?? '{}'), true)),
                        'created_at' => $row['created_at']
                    ];
                }
            } catch (\Throwable $e) {
                $structuredReadStatus = 'query_error';
                error_log('SystemManager system log read failed: ' . $e->getMessage());
            }
        }

        // 2. Read recent entries from local error_log if present
        $errorLogPath = dirname(__DIR__) . '/error_log';
        $errorLogAvailable = is_file($errorLogPath) && is_readable($errorLogPath);
        if ($errorLogAvailable && count($logs) < $limit) {
            $recent = $this->readRecentLogLines($errorLogPath, $limit, 1048576);
            foreach (array_reverse($recent) as $idx => $line) {
                $timestamp = null;
                $message = $line;
                if (preg_match('/^\[([^\]]+)\]\s*(.*)$/', $line, $parts)) {
                    $message = $parts[2];
                    try {
                        $parsedTime = new \DateTimeImmutable($parts[1]);
                        $timestamp = $parsedTime->format('Y-m-d H:i:s');
                    } catch (\Throwable $e) {
                        $timestamp = null;
                    }
                }
                $lower = strtolower($message);
                $level = preg_match('/fatal error|uncaught|parse error|\berror\b/', $lower) ? 'error'
                    : (str_contains($lower, 'warning') ? 'warning'
                    : (str_contains($lower, 'notice') || str_contains($lower, 'deprecated') ? 'notice' : 'error'));
                if (!empty($filters['level']) && strtolower((string)$filters['level']) !== $level) continue;
                if (!empty($filters['search']) && stripos($message, (string)$filters['search']) === false) continue;

                $logs[] = [
                    'id' => 'err_' . $idx,
                    'channel' => 'php_error',
                    'level' => $level,
                    'message' => $this->maskSensitiveText($message),
                    'context' => [],
                    'created_at' => $timestamp ?? 'Unknown'
                ];
                if (count($logs) >= $limit) break;
            }
        }

        usort($logs, static function (array $a, array $b): int {
            $aTime = strtotime((string)($a['created_at'] ?? '')) ?: 0;
            $bTime = strtotime((string)($b['created_at'] ?? '')) ?: 0;
            return $bTime <=> $aTime;
        });

        $readStatus = match ($structuredReadStatus) {
            'database' => 'database',
            'query_error' => $errorLogAvailable ? 'partial' : 'query_error',
            'demo' => 'demo',
            default => $errorLogAvailable ? 'fallback' : 'unavailable',
        };

        return [
            'count' => count($logs),
            'logs' => $logs,
            'available' => $structuredAvailable || $errorLogAvailable,
            'read_status' => $readStatus,
            'structured_read_status' => $structuredReadStatus,
            'error_log_available' => $errorLogAvailable,
        ];
    }

    /** Read a bounded tail of a log file without loading the whole file into memory. */
    private function readRecentLogLines(string $path, int $maxLines, int $maxBytes): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) return [];
        try {
            if (fseek($handle, 0, SEEK_END) !== 0) return [];
            $size = ftell($handle);
            if (!is_int($size) || $size <= 0) return [];
            $offset = max(0, $size - max(4096, $maxBytes));
            if (fseek($handle, $offset) !== 0) return [];
            if ($offset > 0) fgets($handle); // discard a possibly truncated first line
            $lines = [];
            while (($line = fgets($handle)) !== false) {
                $line = trim($line);
                if ($line === '') continue;
                $lines[] = $line;
                if (count($lines) > $maxLines) array_shift($lines);
            }
            return $lines;
        } finally {
            fclose($handle);
        }
    }

    /**
     * Record a structured log entry
     */
    public function logSystemEvent(string $channel, string $level, string $message, array $context = []): bool
    {
        $channel = substr(trim($channel), 0, 32) ?: 'system';
        $level = in_array(strtoupper($level), ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL'], true) ? strtoupper($level) : 'INFO';
        $cleanMsg = $this->maskSensitiveText($message);
        $cleanCtx = $this->maskSensitiveData($context);

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $this->pdo->prepare(
                    'INSERT INTO `system_logs` (`channel`, `level`, `message`, `context`, `ip_address`, `user_agent`)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $channel,
                    $level,
                    $cleanMsg,
                    json_encode($cleanCtx, JSON_UNESCAPED_UNICODE),
                    $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                    substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)
                ]);
                return true;
            } catch (\Throwable $e) {
                return false;
            }
        }

        return false;
    }

    /**
     * Purge system logs (Dangerous Operation)
     */
    public function clearLogs(?int $adminId = null): array
    {
        if (!$this->databaseAvailable()) return ['success' => false, 'deleted_count' => 0, 'message' => 'Logs were not cleared because the database is unavailable.'];

        $errorLogPath = dirname(__DIR__) . '/error_log';
        $errorLogTarget = null;
        if (is_link($errorLogPath)) {
            return [
                'success' => false,
                'deleted_count' => 0,
                'error_log_cleared' => false,
                'message' => 'No logs were cleared because the PHP error log path is a symbolic link.'
            ];
        }
        if (file_exists($errorLogPath)) {
            $applicationRoot = realpath(dirname(__DIR__));
            $errorLogTarget = realpath($errorLogPath);
            if ($applicationRoot === false || $errorLogTarget === false || !is_file($errorLogTarget) || dirname($errorLogTarget) !== $applicationRoot) {
                return [
                    'success' => false,
                    'deleted_count' => 0,
                    'error_log_cleared' => false,
                    'message' => 'No logs were cleared because the PHP error log path is not a regular application file.'
                ];
            }
        }

        $deleted = 0;
        try {
            $deleted = $this->pdo->exec('DELETE FROM `system_logs`');
        } catch (\Throwable $e) { return ['success' => false, 'deleted_count' => 0, 'message' => 'System log table could not be cleared.']; }

        $errorLogCleared = true;
        if ($errorLogTarget !== null) {
            $errorLogCleared = @file_put_contents($errorLogTarget, '') !== false;
        }

        AuditManager::getInstance()->log(
            'system',
            'clear_logs',
            'logs',
            'system_logs',
            null,
            ['deleted_rows' => (int)$deleted, 'error_log_cleared' => $errorLogCleared],
            $errorLogCleared ? 'warning' : 'failure',
            $errorLogCleared ? 'Purged database system logs and cleared the PHP error log.' : 'Purged database system logs, but could not clear the PHP error log.',
            $adminId
        );

        return [
            'success' => $errorLogCleared,
            'deleted_count' => $deleted,
            'error_log_cleared' => $errorLogCleared,
            'message' => $errorLogCleared
                ? 'System logs and server error log purged successfully.'
                : 'Database logs were cleared, but the PHP error log could not be cleared.'
        ];
    }

    // =========================================================================
    // 8. CRON & BACKGROUND JOBS REGISTRY
    // =========================================================================

    /**
     * Read scheduled jobs with a state that distinguishes an empty registry from failure.
     * @return array{status:'database'|'query_error'|'demo'|'unavailable',jobs:array<int,array<string,mixed>>}
     */
    public function getCronJobsReadResult(): array
    {
        if (!$this->databaseAvailable()) {
            return ['status' => Database::isDemoMode() ? 'demo' : 'unavailable', 'jobs' => []];
        }

        try {
            $stmt = $this->pdo->query('SELECT * FROM `cron_jobs` ORDER BY `id` ASC');
            $jobs = [];
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $jobs[] = [
                    'id' => (int)$row['id'],
                    'job_code' => $row['job_code'],
                    'has_handler' => self::cronJobHasHandler((string)$row['job_code']),
                    'name' => $row['name'],
                    'description' => $row['description'],
                    'schedule' => $row['schedule'],
                    'is_active' => (bool)$row['is_active'],
                    'last_run_at' => $row['last_run_at'],
                    'next_run_at' => $row['next_run_at'],
                    'last_status' => $row['last_status'],
                    'last_error' => $row['last_error'],
                    'last_duration_ms' => (int)$row['last_duration_ms'],
                    'total_runs' => (int)$row['total_runs']
                ];
            }
            return ['status' => 'database', 'jobs' => $jobs];
        } catch (\Throwable $e) {
            error_log('SystemManager cron registry read failed: ' . $e->getMessage());
            return ['status' => 'query_error', 'jobs' => []];
        }
    }

    /**
     * List all scheduled jobs and their execution states for legacy callers.
     * @return array<int,array<string,mixed>>
     */
    public function getCronJobs(): array
    {
        return $this->getCronJobsReadResult()['jobs'];
    }

    /**
     * Manually trigger a background job execution
     */
    public function runCronJob(string $jobCode, ?int $adminId = null, ?string $scheduledMinute = null): array
    {
        if (!$this->databaseAvailable()) return ['success' => false, 'job_code' => $jobCode, 'status' => 'unavailable', 'message' => 'Cron job was not run because the database is unavailable.'];
        $jobCode = trim($jobCode);
        $knownJob = false;
        $jobSchedule = '';
        try {
            $check = $this->pdo->prepare('SELECT `schedule` FROM `cron_jobs` WHERE `job_code` = ? LIMIT 1');
            $check->execute([$jobCode]);
            $jobSchedule = (string)$check->fetchColumn();
            $knownJob = $jobSchedule !== '';
        } catch (\Throwable $e) {
            return ['success' => false, 'job_code' => $jobCode, 'status' => 'error', 'message' => 'Cron registry could not be read.'];
        }
        if (!$knownJob) return ['success' => false, 'job_code' => $jobCode, 'status' => 'not_found', 'message' => 'Cron job is not registered.'];
        if (!self::cronJobHasHandler($jobCode)) {
            return ['success' => false, 'job_code' => $jobCode, 'status' => 'unsupported', 'message' => 'This job is registered but has no executable handler yet.'];
        }
        $lockHandle = $this->acquireCronExecutionLock($jobCode);
        if ($lockHandle === false) {
            return ['success' => false, 'job_code' => $jobCode, 'status' => 'busy', 'message' => 'This cron job is already running.'];
        }
        // The process lock prevents overlap; this persisted minute claim also
        // prevents a second scheduler invocation from repeating a fast job.
        if ($scheduledMinute !== null) {
            $minute = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', $scheduledMinute);
            if (!$minute || $minute->format('Y-m-d H:i') !== $scheduledMinute) {
                @flock($lockHandle, LOCK_UN);
                @fclose($lockHandle);
                return ['success' => false, 'job_code' => $jobCode, 'status' => 'error', 'message' => 'Scheduled minute is invalid.'];
            }
            try {
                $claim = $this->pdo->prepare(
                    'UPDATE `cron_jobs` SET `last_run_at` = ? WHERE `job_code` = ? AND `is_active` = 1 AND (`last_run_at` IS NULL OR `last_run_at` < ?)'
                );
                $claim->execute([$minute->format('Y-m-d H:i:s'), $jobCode, $minute->format('Y-m-d H:i:s')]);
                if ($claim->rowCount() !== 1) {
                    @flock($lockHandle, LOCK_UN);
                    @fclose($lockHandle);
                    return ['success' => true, 'job_code' => $jobCode, 'status' => 'already_ran', 'message' => 'This job already ran or was claimed during the scheduled minute.'];
                }
            } catch (\Throwable $e) {
                @flock($lockHandle, LOCK_UN);
                @fclose($lockHandle);
                return ['success' => false, 'job_code' => $jobCode, 'status' => 'error', 'message' => 'Could not claim this scheduled run; execution was not attempted.'];
            }
        }
        try {
            $started = $this->pdo->prepare("UPDATE `cron_jobs` SET `last_status` = 'running', `last_error` = NULL WHERE `job_code` = ?");
            $started->execute([$jobCode]);
        } catch (\Throwable $e) {
            @flock($lockHandle, LOCK_UN);
            @fclose($lockHandle);
            return ['success' => false, 'job_code' => $jobCode, 'status' => 'error', 'message' => 'Could not record the job start; execution was not attempted.'];
        }
        $t0 = microtime(true);
        $success = true;
        $errorMsg = null;

        if (function_exists('set_time_limit')) @set_time_limit(300);

        // Always turn handler exceptions into a recorded job failure so the
        // runner can release its lock and make the job eligible for retry.
        try {
            switch ($jobCode) {
                case 'order_timeout_cleanup':
                    $result = OrderManager::cancelStalePendingOrders(24, 100);
                    $success = !empty($result['success']);
                    $errorMsg = $success
                        ? ((int)($result['cancelled'] ?? 0) . ' stale unpaid orders cancelled; '
                            . (int)($result['review_held'] ?? 0) . ' with submitted UTR held for admin review; '
                            . (int)($result['skipped'] ?? 0) . ' unchanged or awaiting reconciliation.')
                        : (string)($result['error'] ?? 'Stale pending order cleanup failed.');
                    break;
                case 'backup_hourly_snapshot':
                    $result = $this->createSnapshot($adminId);
                    $success = !empty($result['success']);
                    $errorMsg = $success ? null : (string)($result['message'] ?? 'Snapshot creation failed.');
                    break;
            }
        } catch (\Throwable $e) {
            $success = false;
            $errorMsg = 'Cron job handler failed unexpectedly.';
            error_log("Cron job '{$jobCode}' handler exception: " . $e->getMessage());
        }

        $durationMs = (int)round((microtime(true) - $t0) * 1000);
        $now = date('Y-m-d H:i:s');
        $nextRunAt = CronSchedule::nextRunAt($jobSchedule, new \DateTimeImmutable($now));
        $historySaved = true;

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $this->pdo->prepare(
                    'UPDATE `cron_jobs` SET `last_run_at` = ?, `next_run_at` = ?, `last_status` = ?, `last_error` = ?, `last_duration_ms` = ?, `total_runs` = `total_runs` + 1
                     WHERE `job_code` = ?'
                );
                $stmt->execute([$now, $nextRunAt, $success ? 'success' : 'error', $errorMsg, $durationMs, $jobCode]);
                if ($stmt->rowCount() === 0) {
                    $check = $this->pdo->prepare('SELECT 1 FROM `cron_jobs` WHERE `job_code` = ? LIMIT 1');
                    $check->execute([$jobCode]);
                    $historySaved = (bool)$check->fetchColumn();
                }
            } catch (\Throwable $e) {
                $historySaved = false;
            }
        }

        try {
            AuditManager::getInstance()->log(
                'system',
                'run_cron_job',
                'cron',
                $jobCode,
                null,
                ['duration_ms' => $durationMs, 'status' => $success ? 'success' : 'error', 'history_saved' => $historySaved],
                $success ? ($historySaved ? 'success' : 'warning') : 'error',
                !$success ? "Cron job '{$jobCode}' failed: {$errorMsg}" : ($historySaved ? "Triggered manual execution of cron job '{$jobCode}'." : "Cron job '{$jobCode}' completed, but its history could not be saved."),
                $adminId
            );
        } catch (\Throwable $e) {
            $historySaved = false;
            error_log("Cron job '{$jobCode}' audit record failed: " . $e->getMessage());
        } finally {
            @flock($lockHandle, LOCK_UN);
            @fclose($lockHandle);
        }

        return [
            'success' => $success,
            'job_code' => $jobCode,
            'duration_ms' => $durationMs,
            'status' => $success ? 'success' : 'error',
            'history_saved' => $historySaved,
            'message' => !$success ? ($errorMsg ?? 'Job execution failed.') : ($historySaved
            ? "Job '{$jobCode}' executed successfully in {$durationMs}ms." . ($errorMsg ? ' ' . $errorMsg : '')
                : "Job '{$jobCode}' executed successfully, but its run history could not be saved.")
        ];
    }

    /** Acquire a non-blocking local process lock for a registered cron handler. */
    private function acquireCronExecutionLock(string $jobCode)
    {
        $safeCode = preg_replace('/[^a-zA-Z0-9_-]/', '', $jobCode);
        if ($safeCode === '') return false;

        $applicationRoot = realpath(dirname(__DIR__));
        $storagePath = dirname(__DIR__) . '/storage';
        if ($applicationRoot === false || is_link($storagePath)) return false;
        if (!is_dir($storagePath) && !@mkdir($storagePath, 0700, true) && !is_dir($storagePath)) return false;
        if (is_link($storagePath)) return false;
        $realStorage = realpath($storagePath);
        if ($realStorage === false || dirname($realStorage) !== $applicationRoot) return false;
        $storagePermissions = @fileperms($realStorage);
        if ($storagePermissions === false || ($storagePermissions & 0022) !== 0) return false;

        $lockDir = $storagePath . '/cron-locks';
        if (is_link($lockDir)) return false;
        if (!is_dir($lockDir) && !@mkdir($lockDir, 0700, true) && !is_dir($lockDir)) return false;
        if (is_link($lockDir)) return false;
        $realLockDir = realpath($lockDir);
        if ($realLockDir === false || dirname($realLockDir) !== $realStorage || !is_dir($realLockDir)) return false;
        if (!@chmod($realLockDir, 0700) || ((@fileperms($realLockDir) ?: 0) & 0077) !== 0 || !is_writable($realLockDir)) return false;

        $lockPath = $realLockDir . DIRECTORY_SEPARATOR . $safeCode . '.lock';
        $before = @lstat($lockPath);
        if ($before !== false && (($before['mode'] & 0170000) !== 0100000)) return false;
        $handle = @fopen($lockPath, 'c');
        if ($handle === false) return false;
        $opened = @fstat($handle);
        $after = @lstat($lockPath);
        if (!is_array($opened) || !is_array($after)
            || (($opened['mode'] & 0170000) !== 0100000)
            || (($after['mode'] & 0170000) !== 0100000)
            || $opened['dev'] !== $after['dev'] || $opened['ino'] !== $after['ino']
            || !@chmod($lockPath, 0600) || ((@fileperms($lockPath) ?: 0) & 0077) !== 0) {
            @fclose($handle);
            return false;
        }
        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            @fclose($handle);
            return false;
        }
        return $handle;
    }

    /**
     * Toggle active state of a background job
     */
    public function toggleCronJob(string $jobCode, bool $isActive, ?int $adminId = null): array
    {
        if (!$this->databaseAvailable()) return ['success' => false, 'job_code' => $jobCode, 'message' => 'Cron job was not changed because the database is unavailable.'];
        $jobCode = trim($jobCode);
        if ($jobCode === '') return ['success' => false, 'job_code' => $jobCode, 'message' => 'Cron job code is required.'];
        $val = $isActive ? 1 : 0;

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $check = $this->pdo->prepare('SELECT 1 FROM `cron_jobs` WHERE `job_code` = ? LIMIT 1');
                $check->execute([$jobCode]);
                if (!$check->fetchColumn()) return ['success' => false, 'job_code' => $jobCode, 'message' => 'Cron job is not registered.'];
                if ($isActive && !self::cronJobHasHandler($jobCode)) {
                    return ['success' => false, 'job_code' => $jobCode, 'message' => 'This job has no executable handler and cannot be enabled.'];
                }
                $stmt = $this->pdo->prepare('UPDATE `cron_jobs` SET `is_active` = ? WHERE `job_code` = ?');
                $stmt->execute([$val, $jobCode]);
            } catch (\Throwable $e) { return ['success' => false, 'job_code' => $jobCode, 'message' => 'Cron job could not be updated.']; }
        }

        AuditManager::getInstance()->log(
            'system',
            'toggle_cron_job',
            'cron',
            $jobCode,
            null,
            ['is_active' => $val],
            'success',
            "Toggled cron job '{$jobCode}' active status to " . ($isActive ? 'ACTIVE' : 'INACTIVE'),
            $adminId
        );

        return [
            'success' => true,
            'job_code' => $jobCode,
            'is_active' => (bool)$val,
            'message' => "Job '{$jobCode}' is now " . ($isActive ? 'Active' : 'Paused') . "."
        ];
    }

    // =========================================================================
    // 9. COMPREHENSIVE 8-PILLAR HEALTH ENGINE
    // =========================================================================

    /**
     * Evaluates 8 critical operational pillars to compute a 0-100% health score
     * @return array<string,mixed>
     */
    public function getHealthCheck(): array
    {
        $base = dirname(__DIR__);
        $checks = [];

        // 1. Database Connectivity & Ping
        $dbOk = false;
        $dbLatency = null;
        if ($this->pdo !== null && !Database::isMockMode()) {
            $t0 = microtime(true);
            try {
                $this->pdo->query('SELECT 1');
                $dbLatency = round((microtime(true) - $t0) * 1000, 2);
                $dbOk = true;
            } catch (\Throwable $e) {
                $dbOk = false;
            }
        }
        $checks['database'] = [
            'name' => 'Database Connectivity',
            'status' => $dbOk ? 'pass' : 'fail',
            'message' => $dbOk ? "Connected (Latency: {$dbLatency}ms)" : 'Database unreachable',
            'score' => $dbOk ? 15 : 0,
            'max' => 15
        ];

        // 2. Disk Space (> 15% free space)
        $diskTotal = @disk_total_space($base);
        $diskFree = @disk_free_space($base);
        $diskKnown = is_numeric($diskTotal) && is_numeric($diskFree) && (float)$diskTotal > 0;
        $freePct = $diskKnown ? round(((float)$diskFree / (float)$diskTotal) * 100, 1) : null;
        $diskOk = $diskKnown && $freePct >= 15.0;
        $checks['disk_space'] = [
            'name' => 'Disk Space Threshold',
            'status' => !$diskKnown ? 'unknown' : ($diskOk ? 'pass' : 'warning'),
            'message' => !$diskKnown ? 'Disk capacity unavailable' : "{$freePct}% Free (" . round((float)$diskFree / (1024*1024*1024), 1) . ' GB available)',
            'score' => !$diskKnown ? 0 : ($diskOk ? 15 : 5),
            'max' => 15
        ];

        // 3. File Permissions (Writable check)
        $writableDirs = [
            'backups' => is_dir($base . '/backups') && is_writable($base . '/backups'),
            'cache' => is_dir($base . '/cache') && is_writable($base . '/cache')
        ];
        $permOk = !in_array(false, $writableDirs, true);
        $checks['file_permissions'] = [
            'name' => 'Directory Permissions',
            'status' => $permOk ? 'pass' : 'warning',
            'message' => $permOk ? 'Storage directories verified writable' : 'Some directories lack write permissions',
            'score' => $permOk ? 15 : 8,
            'max' => 15
        ];

        // 4. Critical PHP Extensions
        $requiredExt = ['pdo_mysql', 'curl', 'mbstring', 'openssl', 'json'];
        $missingExt = array_filter($requiredExt, fn($ext) => !extension_loaded($ext));
        $extOk = empty($missingExt);
        $checks['php_extensions'] = [
            'name' => 'Critical PHP Extensions',
            'status' => $extOk ? 'pass' : 'fail',
            'message' => $extOk ? 'All required extensions loaded (' . count($requiredExt) . '/' . count($requiredExt) . ')' : 'Missing: ' . implode(', ', $missingExt),
            'score' => $extOk ? 15 : 0,
            'max' => 15
        ];

        // 5. Memory Limit >= 128M
        $memLimit = ini_get('memory_limit') ?: 'Unknown';
        $memLimitBytes = $this->parseIniBytes($memLimit);
        $memOk = $memLimitBytes !== null && $memLimitBytes >= 134217728;
        $checks['memory_limit'] = [
            'name' => 'PHP Memory Limit',
            'status' => $memLimitBytes === null ? 'unknown' : ($memOk ? 'pass' : 'warning'),
            'message' => "Configured at {$memLimit}",
            'score' => $memLimitBytes === null ? 0 : ($memOk ? 10 : 5),
            'max' => 10
        ];

        // 6. SSL / HTTPS Security
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        $checks['ssl_security'] = [
            'name' => 'SSL / HTTPS Security',
            'status' => $isHttps ? 'pass' : 'warning',
            'message' => $isHttps ? 'HTTPS is active for this request' : 'HTTPS is not detected for this request',
            'score' => $isHttps ? 10 : 5,
            'max' => 10
        ];

        // 7. Payment Gateways Reachability
        $checks['payment_gateways'] = [
            'name' => 'Payment Gateway Connectivity',
            'status' => 'unknown',
            'message' => 'Gateway reachability is not checked by this local health probe',
            'score' => 0,
            'max' => 10
        ];

        // 8. Enterprise Audit Logging Active
        $checks['audit_system'] = [
            'name' => 'Enterprise Audit Logging',
            'status' => 'unknown',
            'message' => 'Audit persistence cannot be verified by this health probe',
            'score' => 0,
            'max' => 10
        ];

        $totalScore = array_sum(array_column($checks, 'score'));
        $overallStatus = $totalScore >= 90 ? 'optimal' : ($totalScore >= 70 ? 'warning' : 'critical');

        return [
            'overall_score' => $totalScore,
            'overall_status' => $overallStatus,
            'badge' => $overallStatus === 'optimal' ? '100% Operational' : 'Action Recommended',
            'checked_at' => date('Y-m-d H:i:s'),
            'checks' => $checks
        ];
    }

    // =========================================================================
    // 10. MAINTENANCE MODE CONTROLLER
    // =========================================================================

    /**
     * Check if maintenance mode is currently active
     */
    public function isMaintenanceActive(): bool
    {
        return $this->getSetting('maintenance_mode', '0') === '1'
            || $this->isFeatureEnabled('maintenance_mode', false);
    }

    /**
     * Toggle Maintenance Mode on or off
     */
    public function toggleMaintenanceMode(
        bool $active,
        ?string $message = null,
        ?string $whitelistIps = null,
        ?string $bypassKey = null,
        ?int $adminId = null
    ): array {
        if (!$this->databaseAvailable()) return ['success' => false, 'maintenance_mode' => null, 'message' => 'Maintenance mode was not changed because the database is unavailable.'];
        $updates = [
            'maintenance_mode' => $active ? '1' : '0',
            'maintenance_enabled_at' => $active ? date('Y-m-d H:i:s') : ''
        ];
        if ($message !== null) $updates['maintenance_message'] = $message;
        if ($whitelistIps !== null) $updates['maintenance_whitelist_ips'] = $whitelistIps;
        if ($bypassKey !== null) $updates['maintenance_bypass_key'] = $bypassKey;

        $settingsResult = $this->updateSettings($updates, $adminId);
        if (empty($settingsResult['success'])) return ['success' => false, 'maintenance_mode' => null, 'message' => $settingsResult['message'] ?? 'Maintenance settings could not be saved.'];

        AuditManager::getInstance()->log(
            'system',
            'toggle_maintenance_mode',
            'maintenance',
            'platform',
            null,
            ['active' => $active],
            $active ? 'warning' : 'success',
            "Platform Maintenance Mode turned " . ($active ? 'ON' : 'OFF'),
            $adminId
        );

        return [
            'success' => true,
            'maintenance_mode' => $active,
            'message' => "Platform Maintenance Mode is now " . ($active ? 'ACTIVE' : 'DISABLED') . "."
        ];
    }

    /**
     * Determine if an incoming request should be blocked by Maintenance Mode
     */
    public function checkRequestMaintenance(?string $clientIp = null, ?string $requestBypass = null, ?array $sessionUser = null): bool
    {
        if (!$this->isMaintenanceActive()) {
            return false; // Not in maintenance
        }

        // 1. Allow authenticated Admins
        if (!empty($sessionUser['role']) && in_array(strtolower((string)$sessionUser['role']), ['super_admin', 'admin', 'staff', 'manager'], true)) {
            return false;
        }

        // 2. Check secret bypass parameter / cookie
        $configuredBypass = $this->getSetting('maintenance_bypass_key', '');
        if (!empty($requestBypass) && hash_equals($configuredBypass, $requestBypass)) {
            return false;
        }

        // 3. Check IP whitelist
        $ip = $clientIp ?? ($_SERVER['REMOTE_ADDR'] ?? '');
        $whitelistStr = (string)$this->getSetting('maintenance_whitelist_ips', '127.0.0.1, ::1');
        $whitelist = array_filter(array_map('trim', explode(',', $whitelistStr)));
        if (in_array($ip, $whitelist, true)) {
            return false;
        }

        return true; // Block request
    }

    /**
     * Parse the maintenance ETA saved by the datetime-local admin control as Asia/Kolkata time.
     */
    public static function parseMaintenanceEta(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        $timezone = new \DateTimeZone('Asia/Kolkata');
        foreach (['!Y-m-d\\TH:i', '!Y-m-d\\TH:i:s'] as $format) {
            $eta = \DateTimeImmutable::createFromFormat($format, $value, $timezone);
            $errors = \DateTimeImmutable::getLastErrors();
            $roundTripFormat = ltrim($format, '!');
            if ($eta !== false
                && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $eta->format($roundTripFormat) === $value) {
                return $eta;
            }
        }

        return null;
    }

    public static function isValidMaintenanceEta(mixed $value): bool
    {
        return is_string($value) && (trim($value) === '' || self::parseMaintenanceEta($value) !== null);
    }

    /**
     * Resolve current General Store Settings first, with the older system keys as fallbacks.
     * @param array<string, mixed> $settings
     * @return array{title:string,phone:string,whatsapp_display:string,whatsapp_target:string}
     */
    public static function resolveMaintenanceSplashSettings(array $settings): array
    {
        $title = '';
        foreach (['store_title', 'site_name', 'app_name'] as $key) {
            $candidate = $settings[$key] ?? '';
            if (is_scalar($candidate) && trim((string)$candidate) !== '') {
                $title = trim((string)$candidate);
                break;
            }
        }
        if ($title === '') {
            $title = "DT Brand's (Jai Hanuman Tex)";
        }

        $phone = null;
        foreach (['support_phone', 'store_phone'] as $key) {
            if (array_key_exists($key, $settings)) {
                $candidate = $settings[$key];
                $phone = is_scalar($candidate) ? trim((string)$candidate) : '';
                break;
            }
        }
        if ($phone === null) {
            $phone = '+91 70463 63528';
        } elseif ($phone === '') {
            $phone = 'Not recorded';
        }

        $whatsapp = '';
        foreach (['contact_whatsapp_hotline', 'whatsapp_number', 'store_whatsapp'] as $key) {
            $candidate = $settings[$key] ?? '';
            if (!is_scalar($candidate)) {
                continue;
            }
            $candidate = trim((string)$candidate);
            $digits = preg_replace('/[^0-9]/', '', $candidate) ?? '';
            if ($digits !== '') {
                $whatsapp = $candidate;
                break;
            }
        }
        if ($whatsapp === '') {
            $whatsapp = '917046363528';
        }
        $whatsappTarget = preg_replace('/[^0-9]/', '', $whatsapp) ?? '917046363528';

        return [
            'title' => $title,
            'phone' => $phone,
            'whatsapp_display' => $whatsapp,
            'whatsapp_target' => $whatsappTarget !== '' ? $whatsappTarget : '917046363528'
        ];
    }

    /**
     * Render the luxury public maintenance splash page.
     */
    public function renderMaintenanceSplash(): void
    {
        $maintenanceEta = self::parseMaintenanceEta($this->getSetting('maintenance_eta', '') ?? '');
        http_response_code(503);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        if ($maintenanceEta !== null && $maintenanceEta->getTimestamp() > time()) {
            header('Retry-After: ' . gmdate('D, d M Y H:i:s', $maintenanceEta->getTimestamp()) . ' GMT');
        } else {
            header('Retry-After: 3600');
        }
        $publicSettings = self::resolveMaintenanceSplashSettings($this->getSettings());
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $msg = $escape($this->getSetting('maintenance_message', 'We are currently performing scheduled platform enhancements.') ?? '');
        $phone = $escape($publicSettings['phone']);
        $wa = $publicSettings['whatsapp_target'];
        $appName = $escape($publicSettings['title']);
        $etaMarkup = '';
        if ($maintenanceEta !== null) {
            $etaIso = $escape($maintenanceEta->format(DATE_ATOM));
            $etaLabel = $escape($maintenanceEta->format('D, j M Y \\a\\t g:i A T'));
            $etaMarkup = <<<HTML
<div class="dt-maint-eta">
    <div>Estimated return: <strong>{$etaLabel}</strong></div>
    <div id="dt-maint-eta-countdown" data-eta="{$etaIso}" role="status" aria-live="polite"></div>
</div>
<script>
(() => {
    const output = document.getElementById('dt-maint-eta-countdown');
    if (!output) return;
    const target = Date.parse(output.dataset.eta || '');
    if (!Number.isFinite(target)) return;
    const update = () => {
        const secondsLeft = Math.floor((target - Date.now()) / 1000);
        if (secondsLeft <= 0) {
            output.textContent = 'The estimated return time has passed; work is ongoing.';
            window.clearInterval(timer);
            return;
        }
        const days = Math.floor(secondsLeft / 86400);
        const hours = Math.floor((secondsLeft % 86400) / 3600);
        const minutes = Math.floor((secondsLeft % 3600) / 60);
        const seconds = secondsLeft % 60;
        output.textContent = days + 'd ' + hours + 'h ' + minutes + 'm ' + seconds + 's remaining';
    };
    const timer = window.setInterval(update, 1000);
    update();
})();
</script>
HTML;
        }

        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Scheduled Maintenance — {$appName}</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, sans-serif;
            background: #FAF8F4;
            color: #181512;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        .dt-maint-card {
            background: #FFFFFF;
            border: 1.5px solid #EAE5D9;
            border-radius: 16px;
            max-width: 540px;
            width: 100%;
            padding: 36px 32px;
            box-shadow: 0 12px 32px rgba(0,0,0,0.06);
            text-align: center;
        }
        .dt-maint-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            background: #FEF3C7;
            border: 1px solid #FDE68A;
            color: #B45309;
            font-size: 11px;
            font-weight: 800;
            border-radius: 20px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 16px;
        }
        .dt-maint-title {
            font-size: 24px;
            font-weight: 900;
            color: #181512;
            margin-bottom: 12px;
            line-height: 1.3;
        }
        .dt-maint-desc {
            font-size: 14px;
            color: #64748B;
            line-height: 1.6;
            margin-bottom: 24px;
        }
        .dt-btn-emerald {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #15803D 0%, #16A34A 100%);
            color: #FFFFFF;
            text-decoration: none;
            font-weight: 800;
            font-size: 13.5px;
            border-radius: 8px;
            box-shadow: 0 4px 14px rgba(21,128,61,0.25);
            transition: transform 0.2s;
        }
        .dt-btn-emerald:hover { transform: translateY(-1px); }
        .dt-maint-foot {
            margin-top: 24px;
            font-size: 12px;
            color: #94A3B8;
            font-weight: 600;
        }
        .dt-maint-eta {
            margin-top: 16px;
            padding: 12px 14px;
            border: 1px solid #E8D9A6;
            border-radius: 10px;
            background: #FFFCF3;
            color: #705114;
            font-size: 12px;
            line-height: 1.6;
        }
        .dt-maint-eta strong { color: #181512; }
        #dt-maint-eta-countdown { margin-top: 3px; font-weight: 800; }
    </style>
</head>
<body>
    <div class="dt-maint-card">
        <div class="dt-maint-badge">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
            <span>Scheduled Platform Upgrade</span>
        </div>
        <h1 class="dt-maint-title">{$appName}</h1>
        <p class="dt-maint-desc">{$msg}</p>
        <a href="https://wa.me/{$wa}?text=Hello%20DT%20Brand%20Concierge,%20I%20need%20assistance%20during%20maintenance" target="_blank" rel="noopener noreferrer" class="dt-btn-emerald">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
            <span>Connect on Master WhatsApp</span>
        </a>
        <div class="dt-maint-foot">Support Hotline: {$phone} &bull; Surat Depot</div>
        {$etaMarkup}
    </div>
</body>
</html>
HTML;
        exit;
    }

    // =========================================================================
    // 11. ENTERPRISE FEATURE FLAGS ENGINE
    // =========================================================================

    /**
     * Read registered flags without collapsing a failed query into a real empty registry.
     * @return array{status:'database'|'query_error'|'demo'|'unavailable',flags:array<string,array<string,mixed>>}
     */
    public function getFeatureFlagsReadResult(?string $category = null): array
    {
        if (!$this->databaseAvailable()) {
            return ['status' => Database::isDemoMode() ? 'demo' : 'unavailable', 'flags' => []];
        }

        try {
            $sql = 'SELECT * FROM `feature_flags`';
            $params = [];
            if ($category !== null) {
                $sql .= ' WHERE `category` = ?';
                $params[] = $category;
            }
            $sql .= ' ORDER BY `category` ASC, `flag_key` ASC';
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $flags = [];
            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $flags[$row['flag_key']] = [
                    'id' => (int)$row['id'],
                    'title' => $row['title'],
                    'description' => $row['description'],
                    'is_enabled' => (int)$row['is_enabled'],
                    'category' => $row['category'],
                    'runtime_wired' => (string)$row['flag_key'] === 'maintenance_mode',
                    'updated_at' => $row['updated_at']
                ];
            }
            return ['status' => 'database', 'flags' => $flags];
        } catch (\Throwable $e) {
            error_log('SystemManager feature flag read failed: ' . $e->getMessage());
            return ['status' => 'query_error', 'flags' => []];
        }
    }

    /**
     * Retrieve feature flags list for legacy callers.
     * @return array<string,array<string,mixed>>
     */
    public function getFeatureFlags(?string $category = null): array
    {
        return $this->getFeatureFlagsReadResult($category)['flags'];
    }

    /**
     * Check if a specific feature flag is enabled
     */
    public function isFeatureEnabled(string $flagKey, bool $default = false): bool
    {
        $flags = $this->getFeatureFlags();
        if (isset($flags[$flagKey])) {
            return (bool)$flags[$flagKey]['is_enabled'];
        }
        return $default;
    }

    /**
     * Toggle a feature flag on or off
     */
    public function toggleFeatureFlag(string $flagKey, bool $enabled, ?int $adminId = null): array
    {
        if (!$this->databaseAvailable()) return ['success' => false, 'flag_key' => $flagKey, 'message' => 'Feature flag was not changed because the database is unavailable.'];
        $flagKey = trim($flagKey);
        if ($flagKey === 'maintenance_mode') {
            return ['success' => false, 'flag_key' => $flagKey, 'message' => 'Use the protected Maintenance Mode control to change this flag.'];
        }
        return ['success' => false, 'flag_key' => $flagKey, 'message' => 'This registry flag has no runtime consumer and cannot be toggled yet.'];
    }

    // =========================================================================
    // 12. BACKUP & RESTORE SUITE
    // =========================================================================

    /**
     * List all database snapshot archives on disk
     * @return array<int,array<string,mixed>>
     */
    public function listSnapshots(): array
    {
        $dir = dirname(__DIR__) . '/backups';
        $out = [];
        if (!is_link($dir) && is_dir($dir)) {
            foreach (glob($dir . '/dt_snapshot_*.sql') ?: [] as $f) {
                $name = basename($f);
                $path = $this->resolveSnapshotPath($name);
                if ($path === null) continue;
                $out[] = [
                    'name' => $name,
                    'size' => (int)filesize($path),
                    'size_h' => filesize($path) >= 1048576
                        ? number_format(filesize($path) / 1048576, 2) . ' MB'
                        : number_format(filesize($path) / 1024, 1) . ' KB',
                    'sha256' => hash_file('sha256', $path),
                    'created' => date('d M Y, h:i A', (int)filemtime($path)),
                    'mtime' => (int)filemtime($path)
                ];
            }
        }
        usort($out, fn($a, $b) => $b['mtime'] <=> $a['mtime']);
        return $out;
    }

    /** Publish a verified snapshot without replacing an existing archive. */
    private function publishSnapshotFile(string $tempPath, string $destinationPath): bool
    {
        $tempDirectory = dirname($tempPath);
        if (dirname($destinationPath) !== $tempDirectory || is_link($tempDirectory)
            || is_link($tempPath) || is_link($destinationPath)
            || !preg_match('/^dt_snapshot_[A-Za-z0-9_]+_partial\.sql$/', basename($tempPath))
            || !preg_match('/^dt_snapshot_[A-Za-z0-9_]+\.sql$/', basename($destinationPath))) {
            return false;
        }

        $realDirectory = realpath($tempDirectory);
        $realTempPath = realpath($tempPath);
        if ($realDirectory === false || $realTempPath === false || dirname($realTempPath) !== $realDirectory || !is_file($realTempPath)) {
            return false;
        }
        $realDestinationPath = $realDirectory . DIRECTORY_SEPARATOR . basename($destinationPath);

        // link() is exclusive: it fails atomically if the destination already
        // exists, unlike rename() on Unix which would replace the old snapshot.
        $usedHardLink = @link($realTempPath, $realDestinationPath);
        if (!$usedHardLink) {
            if (file_exists($realDestinationPath) || is_link($realDestinationPath)
                || !$this->copySnapshotFileExclusively($realTempPath, $realDestinationPath)) {
                return false;
            }
        }
        if (!@unlink($realTempPath)) {
            if (!$usedHardLink) {
                @unlink($realDestinationPath);
            } else {
                $sourceStat = @lstat($realTempPath);
                $destinationStat = @lstat($realDestinationPath);
                if (is_array($sourceStat) && is_array($destinationStat)
                    && $sourceStat['dev'] === $destinationStat['dev']
                    && $sourceStat['ino'] === $destinationStat['ino']) {
                    @unlink($realDestinationPath);
                }
            }
            return false;
        }

        return true;
    }

    /** Copy a snapshot into an exclusively-created target when hard links are unavailable. */
    private function copySnapshotFileExclusively(string $sourcePath, string $destinationPath): bool
    {
        $source = @fopen($sourcePath, 'rb');
        if ($source === false) return false;
        $destination = @fopen($destinationPath, 'xb');
        if ($destination === false) {
            fclose($source);
            return false;
        }

        $ok = @chmod($destinationPath, 0600) && ((@fileperms($destinationPath) ?: 0) & 0777) === 0600;
        try {
            while ($ok && !feof($source)) {
                $chunk = fread($source, 1048576);
                if ($chunk === false) {
                    $ok = false;
                    break;
                }
                if ($chunk === '') {
                    if (!feof($source)) $ok = false;
                    break;
                }

                $length = strlen($chunk);
                $written = 0;
                while ($written < $length) {
                    $count = fwrite($destination, substr($chunk, $written));
                    if ($count === false || $count === 0) {
                        $ok = false;
                        break;
                    }
                    $written += $count;
                }
            }
            if ($ok && !fflush($destination)) $ok = false;
        } catch (\Throwable $e) {
            $ok = false;
        }

        if (!fclose($source)) $ok = false;
        if (!fclose($destination)) $ok = false;
        clearstatcache(true, $sourcePath);
        clearstatcache(true, $destinationPath);
        $sourceHash = $ok ? @hash_file('sha256', $sourcePath) : false;
        $destinationHash = $ok ? @hash_file('sha256', $destinationPath) : false;
        if (!is_string($sourceHash) || !is_string($destinationHash)
            || !hash_equals($sourceHash, $destinationHash)
            || @filesize($sourcePath) !== @filesize($destinationPath)) {
            $ok = false;
        }

        if (!$ok) @unlink($destinationPath);
        return $ok;
    }

    /**
     * Return true when direct grants let this account inspect all schema objects
     * that the table-only snapshot format does not serialize.
     */
    private function hasSnapshotMetadataVisibility(): bool
    {
        try {
            $schema = (string)$this->pdo->query('SELECT DATABASE()')->fetchColumn();
            if ($schema === '') return false;
            $grantRows = $this->pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(\PDO::FETCH_COLUMN);
            $schemaScope = '`' . str_replace(['\\', '`', '%', '_'], ['\\\\', '``', '\\%', '\\_'], $schema) . '`.*';
            $hasGrant = static function (array $privileges, bool $globalOnly = false) use ($grantRows, $schemaScope): bool {
                foreach ($grantRows as $grantRow) {
                    if (!preg_match('/^GRANT\\s+(.+?)\\s+ON\\s+(.+?)\\s+TO\\s+/i', (string)$grantRow, $matches)) continue;
                    $scope = trim($matches[2]);
                    if ($scope !== '*.*' && ($globalOnly || $scope !== $schemaScope)) continue;
                    $grantedPrivileges = array_map('trim', explode(',', strtoupper($matches[1])));
                    if (in_array('ALL', $grantedPrivileges, true) || in_array('ALL PRIVILEGES', $grantedPrivileges, true)) return true;
                    foreach ($privileges as $privilege) {
                        if (in_array(strtoupper($privilege), $grantedPrivileges, true)) return true;
                    }
                }
                return false;
            };

            return $hasGrant(['TRIGGER'])
                && $hasGrant(['EVENT'])
                && ($hasGrant(['SHOW_ROUTINE'], true)
                    || $hasGrant(['SELECT'], true)
                    || $hasGrant(['CREATE ROUTINE', 'ALTER ROUTINE', 'EXECUTE']));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Create a full database SQL snapshot dump
     */
    public function createSnapshot(?int $adminId = null): array
    {
        if (!$this->databaseAvailable()) return ['success' => false, 'message' => 'Snapshot was not created because the database is unavailable.'];
        if ($this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return ['success' => false, 'message' => 'SQL snapshot creation currently supports MySQL databases only.'];
        }
        $backupDir = dirname(__DIR__) . '/backups';
        if (is_link($backupDir)) return ['success' => false, 'message' => 'Backup directory must not be a symbolic link.'];
        if (!is_dir($backupDir)) {
            if (!@mkdir($backupDir, 0755, true) && !is_dir($backupDir)) {
                return ['success' => false, 'message' => 'Could not create the backup directory.'];
            }
        }
        if (!is_writable($backupDir)) return ['success' => false, 'message' => 'Backup directory is not writable.'];
        if (!@chmod($backupDir, 0700) || (fileperms($backupDir) & 0777) !== 0700) {
            return ['success' => false, 'message' => 'Backup directory permissions could not be restricted.'];
        }

        $stamp = date('Ymd_His') . '_' . bin2hex(random_bytes(16));
        $name = 'dt_snapshot_' . $stamp . '.sql';
        $path = $backupDir . '/' . $name;
        // Keep the private in-progress name within verifySnapshot's strict
        // filename allowlist; the previous `.sql.part` suffix could never pass.
        $tempName = 'dt_snapshot_' . $stamp . '_partial.sql';
        $tempPath = $backupDir . '/' . $tempName;

        if ($this->databaseAvailable()) {
            @set_time_limit(300);
            try {
                if ($this->pdo->inTransaction()) {
                    return ['success' => false, 'message' => 'Snapshot creation cannot start inside an existing database transaction.'];
                }
                if (!$this->hasSnapshotMetadataVisibility()) {
                    return ['success' => false, 'message' => 'Snapshot metadata visibility cannot be verified. Grant direct schema-level or global privileges that expose triggers, routines, and events to the database account before creating a snapshot.'];
                }
                $tableRows = $this->pdo->query("SELECT TABLE_NAME, TABLE_TYPE, ENGINE FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE()
                    ORDER BY TABLE_NAME")->fetchAll(\PDO::FETCH_ASSOC);
                $tables = array_map(static fn(array $row): string => (string)$row['TABLE_NAME'], $tableRows);
                if ($tableRows === []) {
                    return ['success' => false, 'message' => 'No database tables were found; an empty snapshot was not created.'];
                }
                foreach ($tableRows as $tableRow) {
                    if (strtoupper((string)($tableRow['TABLE_TYPE'] ?? '')) !== 'BASE TABLE') {
                        return ['success' => false, 'message' => 'Snapshot creation cannot skip non-table database objects. Remove or migrate views before creating a snapshot.'];
                    }
                    if (strcasecmp((string)($tableRow['ENGINE'] ?? ''), 'InnoDB') !== 0) {
                        return ['success' => false, 'message' => 'Snapshot creation requires every database table to use InnoDB for a consistent read. No snapshot was created.'];
                    }
                }
                $unsupportedObjects = [
                    'triggers' => 'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()',
                    'stored routines' => 'SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()',
                    'scheduled events' => 'SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()',
                ];
                foreach ($unsupportedObjects as $objectLabel => $metadataQuery) {
                    if ((int)$this->pdo->query($metadataQuery)->fetchColumn() > 0) {
                        return ['success' => false, 'message' => "Snapshot creation cannot omit database {$objectLabel}. Remove or migrate them before creating a snapshot."];
                    }
                }
                // REPEATABLE READ pins every streamed InnoDB table to the
                // same committed point-in-time view while requests continue.
                $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
                $this->pdo->beginTransaction();
                $fh = fopen($tempPath, 'x');
                if (!$fh) {
                    $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'Could not write to backups directory.'];
                }
                if (!@chmod($tempPath, 0600) || (fileperms($tempPath) & 0777) !== 0600) {
                    fclose($fh);
                    $fh = null;
                    @unlink($tempPath);
                    $this->pdo->rollBack();
                    return ['success' => false, 'message' => 'Backup file permissions could not be restricted.'];
                }
                $write = static function ($handle, string $contents): void {
                    $length = strlen($contents);
                    $written = 0;
                    while ($written < $length) {
                        $n = fwrite($handle, substr($contents, $written));
                        if ($n === false || $n === 0) throw new \RuntimeException('Snapshot write was incomplete.');
                        $written += $n;
                    }
                };

                $write($fh, "-- DT Brand's database snapshot\n");
                $write($fh, '-- Generated: ' . date('c') . "\n");
                $write($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");
                $rowCount = 0;

                foreach ($tables as $table) {
                    $quotedTable = str_replace('`', '``', (string)$table);
                    $create = $this->pdo->query("SHOW CREATE TABLE `{$quotedTable}`")->fetch(\PDO::FETCH_NUM);
                    if (!$create) continue;
                    $write($fh, "DROP TABLE IF EXISTS `{$quotedTable}`;\n");
                    $write($fh, $create[1] . ";\n\n");

                    $stmt = $this->pdo->query("SELECT * FROM `{$quotedTable}`");
                    while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                        $cols = '`' . implode('`, `', array_map(fn($column) => str_replace('`', '``', (string)$column), array_keys($row))) . '`';
                        $vals = array_map(fn($v) => $v === null ? 'NULL' : $this->pdo->quote((string)$v), array_values($row));
                        if (in_array(false, $vals, true)) throw new \RuntimeException('A database value could not be quoted for the snapshot.');
                        $write($fh, "INSERT INTO `{$quotedTable}` ({$cols}) VALUES (" . implode(', ', $vals) . ");\n");
                        $rowCount++;
                    }
                    $write($fh, "\n");
                }

                $write($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
                if (!fflush($fh)) throw new \RuntimeException('Snapshot data could not be flushed to storage.');
                if (!fclose($fh)) throw new \RuntimeException('Snapshot file could not be closed cleanly.');
                $fh = null;
                if (!$this->pdo->commit()) throw new \RuntimeException('The consistent snapshot transaction could not be committed.');
                $verification = $this->verifySnapshot($tempName);
                if (empty($verification['success'])) {
                    @unlink($tempPath);
                    return ['success' => false, 'message' => 'Backup output failed its structural integrity check.'];
                }
                if (!$this->publishSnapshotFile($tempPath, $path)) {
                    @unlink($tempPath);
                    return ['success' => false, 'message' => 'Verified backup could not be published without replacing an existing archive.'];
                }
            } catch (\Throwable $e) {
                if (isset($fh) && is_resource($fh)) fclose($fh);
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                @unlink($tempPath);
                return ['success' => false, 'message' => 'Snapshot creation failed.'];
            }
        }

        AuditManager::getInstance()->log(
            'system',
            'create_backup',
            'backup',
            $name,
            null,
            ['size' => filesize($path), 'sha256' => hash_file('sha256', $path), 'table_count' => count($tables), 'row_count' => $rowCount],
            'success',
            "Created database snapshot '{$name}'.",
            $adminId
        );

        return [
            'success' => true,
            'name' => $name,
            'size' => filesize($path),
            'sha256' => hash_file('sha256', $path),
            'table_count' => count($tables),
            'row_count' => $rowCount,
            'message' => "Database snapshot '{$name}' created successfully."
        ];
    }

    /**
     * Verify snapshot integrity (header, schema, footer)
     */
    public function verifySnapshot(string $name): array
    {
        $path = $this->resolveSnapshotPath($name);
        if ($path === null) {
            return ['success' => false, 'message' => 'Snapshot file not found.'];
        }

        $head = (string)file_get_contents($path, false, null, 0, 2048);
        $fileSize = filesize($path);
        $tail = (string)file_get_contents($path, false, null, max(0, $fileSize - 256));
        $hasCreateTable = false;
        $handle = fopen($path, 'rb');
        if ($handle !== false) {
            $carry = '';
            while (!feof($handle)) {
                $chunk = fread($handle, 65536);
                if ($chunk === false) break;
                $scan = $carry . $chunk;
                if (stripos($scan, 'CREATE TABLE') !== false) {
                    $hasCreateTable = true;
                    break;
                }
                $carry = substr($scan, -12);
            }
            fclose($handle);
        }

        $ok = $fileSize > 0
            && strpos($head, '-- DT Brand\'s database snapshot') === 0
            && $hasCreateTable
            && strpos($tail, 'SET FOREIGN_KEY_CHECKS=1;') !== false;

        return [
            'success' => $ok,
            'name' => $name,
            'sha256' => hash_file('sha256', $path),
            'message' => $ok ? 'Snapshot verified: header, schema and completion marker present.' : 'Snapshot corrupt or incomplete.'
        ];
    }

    /** Resolve a direct, regular snapshot child without following links. */
    private function resolveSnapshotPath(string $name): ?string
    {
        if (!preg_match('/^dt_snapshot_[A-Za-z0-9_]+\.sql$/', $name)) return null;
        $backupDirPath = dirname(__DIR__) . '/backups';
        if (is_link($backupDirPath)) return null;
        $backupDir = realpath($backupDirPath);
        if ($backupDir === false || !is_dir($backupDir)) return null;
        $candidate = $backupDir . DIRECTORY_SEPARATOR . $name;
        if (is_link($candidate)) return null;
        $path = realpath($candidate);
        if ($path === false || dirname($path) !== $backupDir || !is_file($path)) return null;
        return $path;
    }

    /**
     * Restore database from snapshot (Dangerous Operation)
     */
    public function restoreSnapshot(string $name, ?int $adminId = null): array
    {
        if (!$this->databaseAvailable()) return ['success' => false, 'message' => 'Snapshot restore requires a live database connection.'];
        $path = $this->resolveSnapshotPath($name);
        if ($name === '' || $path === null) {
            return ['success' => false, 'message' => 'Snapshot file not found.'];
        }

        $verify = $this->verifySnapshot($name);
        if (!$verify['success']) {
            return ['success' => false, 'message' => 'Cannot restore corrupted snapshot.'];
        }

        if ($this->databaseAvailable()) {
            @set_time_limit(600);
            try {
                $sql = file_get_contents($path);
                $this->pdo->exec($sql);
            } catch (\Throwable $e) {
                return [
                    'success' => false,
                    'message' => 'Database restore failed; some changes may have been applied. Review the database state and restore from a known-good snapshot.'
                ];
            }
        }

        AuditManager::getInstance()->log(
            'system',
            'restore_backup',
            'backup',
            $name,
            null,
            ['restored_from' => $name],
            'warning',
            "Restored entire database schema and records from snapshot '{$name}'.",
            $adminId
        );

        return [
            'success' => true,
            'name' => $name,
            'message' => "Database successfully restored from snapshot '{$name}'."
        ];
    }

    /**
     * Delete a snapshot archive from disk
     */
    public function deleteSnapshot(string $name, ?int $adminId = null): array
    {
        $path = $this->resolveSnapshotPath($name);

        if ($name === '' || $path === null) {
            return ['success' => false, 'message' => 'Snapshot not found.'];
        }

        if (!@unlink($path)) return ['success' => false, 'message' => 'Snapshot could not be deleted.'];

        AuditManager::getInstance()->log(
            'system',
            'delete_backup',
            'backup',
            $name,
            null,
            null,
            'warning',
            "Deleted database snapshot '{$name}'.",
            $adminId
        );

        return [
            'success' => true,
            'name' => $name,
            'message' => "Snapshot '{$name}' deleted from disk."
        ];
    }

    // =========================================================================
    // 13. DANGEROUS OPERATIONS SECURITY GATEKEEPER
    // =========================================================================

    /**
     * Validates CSRF token, Super Admin role, and password re-authentication
     * before executing any dangerous destructive operation.
     *
     * @param string $action Action name (e.g. 'restore_database', 'clear_logs')
     * @param string $password Current admin user password
     * @param string $csrfToken CSRF token submitted from form/modal
     * @param array<string,mixed>|null $adminUser Session admin user array
     * @return array{verified:bool, allowed:bool, error?:string|null, reason?:string|null, message:string}
     */
    public function verifyDangerousOperation(string $action, string $password, string $csrfToken, ?array $adminUser = null): array
    {
        // Detect inverted arguments: if $password is an action keyword and $action is not
        $knownActions = ['maintenance_toggle', 'backup_delete', 'logs_flush', 'restore_database', 'clear_logs', 'db_optimize'];
        if (in_array($password, $knownActions, true) && !in_array($action, $knownActions, true)) {
            $temp = $action;
            $action = $password;
            $password = $temp;
        }

        $user = $adminUser ?? ($_SESSION['admin_user'] ?? null);

        // 1. Require an authenticated super_admin for web dangerous actions.
        $role = strtolower((string)($user['role'] ?? ''));
        if ($role !== 'super_admin' && PHP_SAPI !== 'cli') {
            AuditManager::getInstance()->log(
                'system',
                'dangerous_operation_denied',
                'security',
                $action,
                null,
                ['reason' => 'insufficient_role', 'role' => $role],
                'failure',
                "Dangerous operation '{$action}' blocked: user is not super_admin."
            );
            return [
                'verified' => false,
                'allowed' => false,
                'error' => 'permission_denied',
                'reason' => 'Dangerous operations strictly require Super Admin credentials.',
                'message' => 'Dangerous operations strictly require Super Admin credentials.'
            ];
        }

        // 2. Enforce CSRF token verification
        $sessionCsrf = $_SESSION['csrf_token'] ?? '';
        if (empty($csrfToken)) {
            $rawCsrfToken = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
            $csrfToken = is_string($rawCsrfToken) ? $rawCsrfToken : '';
        }
        $csrfValid = function_exists('dt_csrf_validate')
            ? dt_csrf_validate($csrfToken)
            : (!empty($sessionCsrf) && !empty($csrfToken) && hash_equals((string)$sessionCsrf, (string)$csrfToken));
        if (!$csrfValid) {
            AuditManager::getInstance()->log(
                'system',
                'dangerous_operation_denied',
                'security',
                $action,
                null,
                ['reason' => 'invalid_csrf'],
                'failure',
                "Dangerous operation '{$action}' blocked: invalid CSRF token."
            );
            return [
                'verified' => false,
                'allowed' => false,
                'error' => 'invalid_csrf',
                'reason' => 'CSRF token validation failed. Please refresh and try again.',
                'message' => 'CSRF token validation failed. Please refresh and try again.'
            ];
        }

        // Bound password guesses for the high-impact system controls. The key
        // combines the authenticated admin and socket peer address; proxy
        // headers are intentionally ignored because they are caller supplied.
        $adminId = (int)($user['id'] ?? 0);
        $remoteIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $reauthKey = 'admin:' . $adminId . '|ip:' . ($remoteIp !== '' ? $remoteIp : 'unknown');
        $reauthRate = \RateLimiter::check('admin_dangerous_reauth', $reauthKey, 5, 15);
        if (!headers_sent()) {
            foreach (\RateLimiter::headers($reauthRate) as $header => $value) {
                header($header . ': ' . $value);
            }
        }
        if (empty($reauthRate['allowed'])) {
            $storageUnavailable = ($reauthRate['error'] ?? '') === 'storage_unavailable';
            $httpStatus = $storageUnavailable ? 503 : 429;
            if (!headers_sent()) {
                http_response_code($httpStatus);
                header('Retry-After: ' . ((int)($reauthRate['retry_after'] ?? 1) * 60));
            }
            return [
                'verified' => false,
                'allowed' => false,
                'error' => $storageUnavailable ? 'rate_limit_unavailable' : 'rate_limited',
                'http_status' => $httpStatus,
                'retry_after' => (int)($reauthRate['retry_after'] ?? 1),
                'reason' => $storageUnavailable ? 'Re-authentication is unavailable because request limiting could not be checked.' : 'Too many dangerous-operation password checks. Please wait before trying again.',
                'message' => $storageUnavailable ? 'Re-authentication is temporarily unavailable. No operation was performed.' : 'Too many password checks. Please try again later.'
            ];
        }

        // 3. Re-authenticate password against admin_users table or session hash
        $passwordValid = false;
        $adminId = $adminId > 0 ? $adminId : 1;

        if ($this->pdo !== null && !Database::isMockMode()) {
            try {
                $stmt = $this->pdo->prepare('SELECT `password_hash` FROM `admin_users` WHERE `id` = ?');
                $stmt->execute([$adminId]);
                $hash = (string)$stmt->fetchColumn();
                if ($hash !== '' && password_verify($password, $hash)) {
                    $passwordValid = true;
                }
                if (!$passwordValid) {
                    $stmt = $this->pdo->prepare("SELECT `password_hash` FROM `users` WHERE `id` = ? AND `status` = 'active'");
                    $stmt->execute([$adminId]);
                    $hash = (string)$stmt->fetchColumn();
                    $passwordValid = $hash !== '' && password_verify($password, $hash);
                }
            } catch (\Throwable $e) {}
        }

        if (!$passwordValid) {
            AuditManager::getInstance()->log(
                'system',
                'dangerous_operation_denied',
                'security',
                $action,
                null,
                ['reason' => 'reauth_password_failed'],
                'failure',
                "Dangerous operation '{$action}' blocked: password re-authentication failed.",
                $adminId
            );
            return [
                'verified' => false,
                'allowed' => false,
                'error' => 'reauth_failed',
                'reason' => 'Password re-authentication failed. Please check your password.',
                'message' => 'Password re-authentication failed. Please check your password.'
            ];
        }

        // Keep this as a consecutive-failure limit: verified administrators
        // should not consume their own retry budget during normal operations.
        \RateLimiter::clear('admin_dangerous_reauth', $reauthKey);
        return [
            'verified' => true,
            'allowed' => true,
            'error' => null,
            'reason' => null,
            'message' => 'Operation verified.'
        ];
    }

    // =========================================================================
    // 14. SYSTEM SUITE BRIDGES & HIGH-AVAILABILITY API HANDLERS
    // =========================================================================

    /**
     * Run 8-pillar system operational health checks
     * @return array{overall:string, pillars:array<int,array<string,mixed>>, checked_at:string}
     */
    public function runHealthChecks(): array
    {
        $base = dirname(__DIR__);
        $pillars = [];
        $failCount = 0;
        $warnCount = 0;

        // 1. Database Connectivity
        $dbOk = false;
        $dbLatency = null;
        $dbVersion = null;
        if ($this->databaseAvailable()) {
            $t0 = microtime(true);
            try {
                $this->pdo->query('SELECT 1');
                $dbVersion = (string)$this->pdo->getAttribute(\PDO::ATTR_SERVER_VERSION);
                $dbLatency = round((microtime(true) - $t0) * 1000, 1);
                $dbOk = true;
            } catch (\Throwable $e) {
                $dbOk = false;
            }
        }
        $dbStatus = $dbOk ? ((float)$dbLatency < 200 ? 'pass' : 'warn') : 'fail';
        if ($dbStatus === 'fail') $failCount++;
        elseif ($dbStatus === 'warn') $warnCount++;
        $pillars[] = [
            'name' => 'database',
            'status' => $dbStatus,
            'description' => 'MySQL DB connectivity & query latency',
            'value' => $dbOk ? "Connected ({$dbVersion})" : 'Connection Failed',
            'threshold' => '< 200 ms latency',
            'latency' => $dbLatency,
            'error' => $dbOk ? null : 'Cannot establish PDO connection'
        ];

        // 2. PHP Runtime & Extensions
        $phpVer = PHP_VERSION;
        $reqExt = ['pdo_mysql', 'curl', 'mbstring', 'openssl', 'json'];
        $missingExt = array_filter($reqExt, fn($ext) => !extension_loaded($ext));
        $phpOk = version_compare($phpVer, '8.1.0', '>=') && empty($missingExt);
        $phpStatus = $phpOk ? 'pass' : 'fail';
        if ($phpStatus === 'fail') $failCount++;
        $pillars[] = [
            'name' => 'php',
            'status' => $phpStatus,
            'description' => 'PHP runtime & required extensions',
            'value' => 'PHP ' . $phpVer . ' (' . PHP_SAPI . ')',
            'threshold' => '>= 8.1.0 + PDO/cURL/mbstring',
            'latency' => null,
            'error' => !empty($missingExt)
                ? 'Missing extensions: ' . implode(', ', $missingExt)
                : (!$phpOk ? 'PHP 8.1.0 or newer is required.' : null)
        ];

        // 3. Disk Space
        $docRoot = $_SERVER['DOCUMENT_ROOT'] ?? $base;
        $diskFree = @disk_free_space($docRoot);
        $diskTotal = @disk_total_space($docRoot);
        if (!is_numeric($diskFree) || !is_numeric($diskTotal) || (float)$diskTotal <= 0) {
            $diskFree = @disk_free_space($base);
            $diskTotal = @disk_total_space($base);
        }
        $diskKnown = is_numeric($diskFree) && is_numeric($diskTotal) && (float)$diskTotal > 0;
        $diskFree = $diskKnown ? (float)$diskFree : 0.0;
        $diskTotal = $diskKnown ? (float)$diskTotal : 0.0;
        $diskFreeGb = round($diskFree / (1024 * 1024 * 1024), 2);
        $diskFreePct = $diskKnown ? round(($diskFree / $diskTotal) * 100, 1) : null;
        $diskStatus = !$diskKnown ? 'unknown' : ($diskFreePct >= 15 ? 'pass' : ($diskFreePct >= 5 ? 'warn' : 'fail'));
        if ($diskStatus === 'fail') $failCount++;
        elseif ($diskStatus === 'warn') $warnCount++;
        $pillars[] = [
            'name' => 'disk',
            'status' => $diskStatus,
            'description' => 'Server filesystem disk capacity',
            'value' => $diskKnown ? "{$diskFreeGb} GB Free ({$diskFreePct}%)" : 'Unavailable',
            'threshold' => '> 15% available space',
            'latency' => null,
            'error' => $diskStatus === 'fail' ? 'Critically low disk space (< 5%)' : null
        ];

        // 4. Memory Footprint
        $memUsage = memory_get_usage(true);
        $memUsageMb = round($memUsage / 1048576, 2);
        $memLimit = ini_get('memory_limit') ?: 'Unknown';
        $memStatus = ($memUsageMb < 128) ? 'pass' : 'warn';
        $pillars[] = [
            'name' => 'memory',
            'status' => $memStatus,
            'description' => 'Active PHP process memory consumption',
            'value' => "{$memUsageMb} MB used (Limit: {$memLimit})",
            'threshold' => '< 128 MB active process',
            'latency' => null,
            'error' => null
        ];

        // 5. SSL / TLS Security
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
        $pillars[] = [
            'name' => 'ssl',
            'status' => $isHttps ? 'pass' : 'warn',
            'description' => 'TLS / HTTPS encrypted communication',
            'value' => $isHttps ? 'HTTPS detected for this request' : 'HTTPS not detected for this request',
            'threshold' => 'Valid TLS Handshake',
            'latency' => null,
            'error' => null
        ];

        // 6. Cache Throughput
        $opc = function_exists('opcache_get_status') ? @opcache_get_status(false) : null;
        $opcOn = !empty($opc['opcache_enabled']);
        $hitRate = null;
        if ($opcOn && isset($opc['opcache_statistics'])) {
            $tot = ($opc['opcache_statistics']['hits'] ?? 0) + ($opc['opcache_statistics']['misses'] ?? 0);
            $hitRate = $tot > 0 ? round(($opc['opcache_statistics']['hits'] / $tot) * 100, 1) : null;
        }
        $pillars[] = [
            'name' => 'cache',
            'status' => $opcOn && $hitRate !== null && $hitRate > 80 ? 'pass' : 'warn',
            'description' => 'Zend OPcache & filesystem caches',
            'value' => $opcOn ? ($hitRate === null ? 'OPcache active; hit rate unavailable' : "OPcache Active ({$hitRate}% hit)") : 'OPcache Inactive',
            'threshold' => 'Active & > 80% hit rate',
            'latency' => null,
            'error' => !$opcOn ? 'OPcache is not active.' : ($hitRate === null ? 'OPcache hit rate is unavailable.' : ($hitRate <= 80 ? 'OPcache hit rate is at or below the 80% target.' : null))
        ];

        // 7. Queue & Crons
        $cronReadResult = $this->getCronJobsReadResult();
        $cronJobs = $cronReadResult['jobs'];
        $cronReadStatus = $cronReadResult['status'];
        $activeCrons = count(array_filter($cronJobs, fn($j) => !empty($j['is_active'])));
        $cronKnown = $cronReadStatus === 'database';
        $failedCrons = count(array_filter($cronJobs, fn($j) => !empty($j['has_handler'])
            && in_array($j['last_status'] ?? '', ['error', 'failed'], true)));
        $unsupportedCrons = count(array_filter($cronJobs, fn($j) => !empty($j['is_active']) && empty($j['has_handler'])));
        $implementedCrons = count(array_filter($cronJobs, fn($j) => !empty($j['is_active']) && !empty($j['has_handler'])));
        $pillars[] = [
            'name' => 'queue',
            'status' => !$cronKnown || empty($cronJobs) ? 'unknown' : 'warn',
            'description' => 'Background job queues & cron scheduler',
            'value' => match ($cronReadStatus) {
                'database' => empty($cronJobs) ? 'No registered jobs' : "{$activeCrons} active schedules; {$implementedCrons} handlers, {$unsupportedCrons} without handlers; CLI runner available",
                'query_error' => 'Registry query failed',
                'demo' => 'Registry unavailable in demo mode',
                default => 'Registry unavailable',
            },
            'threshold' => 'Hosting cron invokes the runner; due handlers complete without errors',
            'latency' => null,
            'error' => $failedCrons > 0
                ? "{$failedCrons} implemented job(s) have a failed last status. Check runner invocation and job output."
                : (!$cronKnown
                    ? ($cronReadStatus === 'query_error' ? 'The cron registry query failed; saved schedule state is unknown.' : null)
                    : ($unsupportedCrons > 0
                    ? "{$unsupportedCrons} active scheduled job(s) have no handler. Hosting cron invocation and successful execution have not been verified here."
                    : (!empty($cronJobs) ? 'A local CLI runner exists; hosting cron invocation and successful execution have not been verified here.' : null)))
        ];

        // 8. Web Server
        $serverSoftware = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
        $pillars[] = [
            'name' => 'web',
            'status' => 'unknown',
            'description' => 'Web server gateway daemon',
            'value' => $serverSoftware,
            'threshold' => 'HTTP status probe not implemented',
            'latency' => null,
            'error' => 'Server software is reported by PHP; the HTTP response status is not independently checked.'
        ];

        $failCount = count(array_filter($pillars, fn($pillar) => ($pillar['status'] ?? '') === 'fail'));
        $warnCount = count(array_filter($pillars, fn($pillar) => ($pillar['status'] ?? '') === 'warn'));
        $hasUnknown = count(array_filter($pillars, fn($pillar) => ($pillar['status'] ?? '') === 'unknown')) > 0;
        $overall = $failCount > 0 ? 'fail' : (($warnCount > 0 || $hasUnknown) ? 'warn' : 'pass');

        return [
            'overall' => $overall,
            'pillars' => $pillars,
            'checked_at' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Persist a privacy-bounded health snapshot for the admin history view.
     * Values, error strings, server details, IPs, and credentials are omitted.
     */
    public function recordHealthSnapshot(array $health): bool
    {
        $this->healthHistoryWriteStatus = 'unavailable';
        if (!$this->databaseAvailable()) {
            $this->healthHistoryWriteStatus = Database::isDemoMode() ? 'demo' : 'unavailable';
            return false;
        }

        $allowedNames = ['database', 'php', 'disk', 'memory', 'ssl', 'cache', 'queue', 'web'];
        $allowedStatuses = ['pass', 'warn', 'fail', 'unknown'];
        $pillars = [];
        foreach (($health['pillars'] ?? []) as $pillar) {
            if (!is_array($pillar)) continue;
            $name = strtolower((string)($pillar['name'] ?? ''));
            $status = strtolower((string)($pillar['status'] ?? 'unknown'));
            if (!in_array($name, $allowedNames, true) || !in_array($status, $allowedStatuses, true)) continue;

            $latency = $pillar['latency'] ?? null;
            $pillars[] = [
                'name' => $name,
                'status' => $status,
                'latency' => is_numeric($latency) && is_finite((float)$latency) && (float)$latency >= 0
                    ? round((float)$latency, 1)
                    : null,
            ];
        }
        if ($pillars === []) {
            $this->healthHistoryWriteStatus = 'invalid_snapshot';
            return false;
        }

        $overall = strtolower((string)($health['overall'] ?? 'unknown'));
        if (!in_array($overall, ['pass', 'warn', 'fail'], true)) $overall = 'unknown';
        $pillarsJson = json_encode($pillars, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($pillarsJson)) {
            $this->healthHistoryWriteStatus = 'invalid_snapshot';
            return false;
        }

        try {
            $checkedAt = date('Y-m-d H:i:s');
            $stmt = $this->pdo->prepare(
                'INSERT INTO `system_health_history` (`overall_status`, `pillars_json`, `checked_at`) VALUES (?, ?, ?)'
            );
            $stmt->execute([$overall, $pillarsJson, $checkedAt]);
            $this->healthHistoryWriteStatus = 'saved';

            // Keep a bounded 90-day window without affecting a successful insert
            // if the cleanup query is unavailable on a legacy deployment.
            try {
                $cutoff = (new \DateTimeImmutable())->modify('-90 days')->format('Y-m-d H:i:s');
                $cleanup = $this->pdo->prepare('DELETE FROM `system_health_history` WHERE `checked_at` < ?');
                $cleanup->execute([$cutoff]);
            } catch (\Throwable $cleanupError) {
                error_log('SystemManager health history retention cleanup failed: ' . $cleanupError->getMessage());
            }
            return true;
        } catch (\Throwable $e) {
            $this->healthHistoryWriteStatus = 'query_error';
            error_log('SystemManager health snapshot write failed: ' . $e->getMessage());
            return false;
        }
    }

    /** Return the most recent persisted snapshots; limit is clamped before SQL. */
    public function getHealthHistory(int $limit = 20): array
    {
        $this->healthHistoryReadStatus = 'unavailable';
        if (!$this->databaseAvailable()) {
            $this->healthHistoryReadStatus = Database::isDemoMode() ? 'demo' : 'unavailable';
            return [];
        }

        $limit = max(1, min(100, $limit));
        try {
            $stmt = $this->pdo->query(
                'SELECT `id`, `overall_status`, `pillars_json`, `checked_at` FROM `system_health_history` ORDER BY `checked_at` DESC, `id` DESC LIMIT ' . $limit
            );
            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$row) {
                $decoded = json_decode((string)($row['pillars_json'] ?? ''), true);
                $row['pillars'] = is_array($decoded) ? $decoded : [];
                unset($row['pillars_json']);
            }
            unset($row);
            $this->healthHistoryReadStatus = 'database';
            return $rows;
        } catch (\Throwable $e) {
            $this->healthHistoryReadStatus = 'query_error';
            error_log('SystemManager health history read failed: ' . $e->getMessage());
            return [];
        }
    }

    public function getHealthHistoryReadStatus(): string
    {
        return $this->healthHistoryReadStatus;
    }

    public function getHealthHistoryWriteStatus(): string
    {
        return $this->healthHistoryWriteStatus;
    }

    /**
     * Get environment information for admin UI
     */
    public function getEnvironmentInfo(): array
    {
        $status = $this->getEnvironmentStatus();
        $status['os'] = $status['os'] ?? PHP_OS_FAMILY;
        $status['web_server'] = $status['web_server'] ?? ($_SERVER['SERVER_SOFTWARE'] ?? 'Unknown');
        return $status;
    }

    /**
     * Get storage usage across key platform directories
     */
    public function getStorageInfo(): array
    {
        return $this->getStorageUsage();
    }

    /**
     * Read migration history while preserving whether an empty list was confirmed.
     * @return array{status:'database'|'query_error'|'demo'|'unavailable',migrations:array<int,array<string,mixed>>}
     */
    public function getMigrationHistoryReadResult(): array
    {
        if (!$this->databaseAvailable()) {
            return ['status' => Database::isDemoMode() ? 'demo' : 'unavailable', 'migrations' => []];
        }

        try {
            $rows = $this->pdo->query('SELECT * FROM `_migrations` ORDER BY `id` ASC')->fetchAll(\PDO::FETCH_ASSOC);
            $migrations = [];
            foreach ($rows as $row) {
                $migrations[] = [
                    'migration' => $row['migration'] ?? $row['filename'] ?? 'Migration #' . ($row['id'] ?? count($migrations) + 1),
                    'description' => $row['description'] ?? 'Executed schema migration',
                    'applied_at' => $row['applied_at'] ?? $row['created_at'] ?? null,
                    'execution_time_ms' => isset($row['execution_time_ms']) ? (int)$row['execution_time_ms'] : null,
                    'status' => 'applied'
                ];
            }
            return ['status' => 'database', 'migrations' => $migrations];
        } catch (\Throwable $e) {
            error_log('SystemManager migration history read failed: ' . $e->getMessage());
            return ['status' => 'query_error', 'migrations' => []];
        }
    }

    /**
     * Get migration history records for legacy callers.
     * @return array<int,array<string,mixed>>
     */
    public function getMigrationHistory(): array
    {
        return $this->getMigrationHistoryReadResult()['migrations'];
    }

    /**
     * Get live cache statistics
     */
    public function getCacheStats(): array
    {
        return $this->getCacheStatus();
    }

    /**
     * Get maintenance mode status and parameters
     * @return array<string,mixed>
     */
    public function getMaintenanceStatus(): array
    {
        $active = $this->isMaintenanceActive();
        $msg = $this->getSetting('maintenance_message', 'We\'re performing scheduled maintenance. We\'ll be back shortly.');
        $eta = $this->getSetting('maintenance_eta');
        $ips = $this->getSetting('maintenance_whitelist_ips');
        $time = $this->getSetting('maintenance_enabled_at');
        return [
            'active' => $active,
            'available' => $this->isSystemTableAvailable('settings'),
            'message' => $msg,
            'eta' => $eta,
            'whitelist_ips' => $ips,
            'enabled_at' => $active ? $time : null,
            'enabled_by' => null
        ];
    }

    /**
     * Get database backup snapshots history
     * @return array<int,array<string,mixed>>
     */
    public function getBackupHistory(): array
    {
        $snaps = $this->listSnapshots();
        $history = [];
        foreach ($snaps as $s) {
            $verification = $this->verifySnapshot((string)$s['name']);
            $history[] = [
                'filename' => $s['name'],
                'type' => 'db',
                'size_bytes' => $s['size'],
                'created_at' => $s['created'],
                'created_by_name' => null,
                'status' => !empty($verification['success']) ? 'structure_check_passed' : 'invalid'
            ];
        }
        return $history;
    }

    /**
     * Read backup history without treating an unsafe or unavailable archive
     * directory as an empty, healthy backup store.
     *
     * @return array{status:string,backups:array<int,array<string,mixed>>}
     */
    public function getBackupHistoryReadResult(): array
    {
        $dir = dirname(__DIR__) . '/backups';
        $status = $this->getBackupDirectoryReadStatus($dir);

        return [
            'status' => $status,
            'backups' => $status === 'ok' ? $this->getBackupHistory() : [],
        ];
    }

    /** @return 'ok'|'unsafe_path'|'unavailable'|'unreadable' */
    private function getBackupDirectoryReadStatus(string $dir): string
    {
        if (is_link($dir)) return 'unsafe_path';
        if (!is_dir($dir)) return 'unavailable';
        if (!is_readable($dir)) return 'unreadable';
        return 'ok';
    }

    /**
     * Toggle site maintenance mode
     */
    public function setMaintenanceMode(bool $enable, ?int $adminId = null): bool
    {
        $res = $this->toggleMaintenanceMode($enable, adminId: $adminId);
        return !empty($res['success']);
    }

    /**
     * Trigger immediate database snapshot backup
     */
    public function triggerBackup(string $csrfToken = ''): array
    {
        return $this->createSnapshot();
    }

    /**
     * Delete a database backup snapshot
     */
    public function deleteBackup(string $file): bool
    {
        $res = $this->deleteSnapshot($file);
        return !empty($res['success']);
    }

    /**
     * Flush system logs
     */
    public function flushSystemLogs(?string $level = null, ?int $adminId = null): array
    {
        return $this->clearLogs($adminId);
    }

    /**
     * Run table optimization and defragmentation
     */
    public function optimizeDatabase(string $csrfToken = ''): bool
    {
        return !empty($this->optimizeDatabaseResult($csrfToken)['success']);
    }

    /** Run database optimization and preserve its driver-specific result details. */
    public function optimizeDatabaseResult(string $csrfToken = '', ?int $adminId = null): array
    {
        $res = $this->optimizeTables([], $adminId);
        return $res;
    }

    /**
     * Purge OPcache and application file cache
     */
    public function purgeCache(string $type = 'all', string $csrfToken = ''): array
    {
        if (!in_array($type, ['all', 'opcache', 'application'], true)) return ['success' => false, 'message' => 'Unknown cache type.'];
        $results = [];
        if ($type === 'all' || $type === 'opcache') $results[] = $this->purgeOpcache();
        if ($type === 'all' || $type === 'application') $results[] = $this->flushApplicationCache();
        $success = !in_array(false, array_column($results, 'success'), true);
        $messages = array_column($results, 'message');
        return [
            'success' => $success,
            'message' => implode(' ', $messages)
        ];
    }

    /**
     * Toggle a feature flag
     */
    public function setFeatureFlag(string $key, bool $enabled, string $csrfToken = '', ?int $adminId = null): bool
    {
        $res = $this->toggleFeatureFlag($key, $enabled, $adminId);
        return !empty($res['success']);
    }

    /**
     * Enable or disable a cron job
     */
    public function setCronEnabled(string $job, bool $enabled, string $csrfToken = '', ?int $adminId = null): bool
    {
        $res = $this->toggleCronJob($job, $enabled, $adminId);
        return !empty($res['success']);
    }

    /**
     * Save cron job schedule expression
     */
    public function saveCronSchedule(string $job, string $schedule, string $csrfToken = '', ?int $adminId = null): bool
    {
        if (!$this->databaseAvailable() || !CronSchedule::isValid($schedule)) return false;
        try {
            $before = $this->pdo->prepare('SELECT `schedule`, `next_run_at` FROM `cron_jobs` WHERE `job_code` = ? LIMIT 1');
            $before->execute([$job]);
            $old = $before->fetch(\PDO::FETCH_ASSOC);
            if (!$old) return false;
            $nextRun = CronSchedule::nextRunAt($schedule, new \DateTimeImmutable());
            $stmt = $this->pdo->prepare('UPDATE `cron_jobs` SET `schedule` = ?, `next_run_at` = ? WHERE `job_code` = ?');
            $stmt->execute([$schedule, $nextRun, $job]);
            AuditManager::getInstance()->log('system', 'save_cron_schedule', 'cron', $job, ['schedule' => $old['schedule'], 'next_run_at' => $old['next_run_at']], ['schedule' => $schedule, 'next_run_at' => $nextRun], 'success', "Saved schedule for cron job '{$job}'.", $adminId);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Save settings section
     */
    public function saveSettings(string $section, array $settings, string $csrfToken = '', ?int $adminId = null): bool
    {
        $allowedKeys = self::SETTINGS_SECTION_KEYS[$section] ?? null;
        if ($allowedKeys === null || $settings === []) return false;
        foreach ($settings as $key => $value) {
            if (!is_string($key) || !in_array($key, $allowedKeys, true) || !is_scalar($value)) return false;
            if ($key === 'maintenance_eta' && !self::isValidMaintenanceEta($value)) return false;
        }

        $role = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? $_SESSION['user']['role'] ?? ''));
        if (PHP_SAPI !== 'cli' && $role !== 'super_admin') return false;
        $csrfValid = function_exists('dt_csrf_validate')
            ? dt_csrf_validate($csrfToken)
            : (class_exists('DTBrand\\Auth')
                ? \DTBrand\Auth::validateCsrfToken($csrfToken)
                : (!empty($_SESSION['csrf_token']) && is_string($csrfToken) && hash_equals((string)$_SESSION['csrf_token'], $csrfToken)));
        if (!$csrfValid) return false;
        $res = $this->updateSettings($settings, $adminId);
        return !empty($res['success']);
    }

    // =========================================================================
    // SENSITIVE DATA MASKING UTILITIES
    // =========================================================================

    /**
     * Recursively mask sensitive fields in arrays
     */
    public function maskSensitiveData($data)
    {
        if (!is_array($data)) {
            return is_string($data) ? $this->maskSensitiveText($data) : $data;
        }

        $masked = [];
        $sensitiveKeys = '/(password|secret|token|key|auth|credit_card|cvv|salt|hash|bearer)/i';

        foreach ($data as $k => $v) {
            if (is_string($k) && preg_match($sensitiveKeys, $k)) {
                $masked[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $masked[$k] = $this->maskSensitiveData($v);
            } elseif (is_string($v)) {
                $masked[$k] = $this->maskSensitiveText($v);
            } else {
                $masked[$k] = $v;
            }
        }

        return $masked;
    }

    /**
     * Mask secrets inside unstructured text
     */
    public function maskSensitiveText(string $text): string
    {
        $text = preg_replace('/Bearer\s+[A-Za-z0-9_\-\.]+/i', 'Bearer [REDACTED]', $text);
        $text = preg_replace('/(password|pass|secret|token|api[-_]?key|client[-_]?secret)\s*[:=]\s*["\']?[^"\'\s,;]+/i', '$1=[REDACTED]', $text);
        return $text;
    }
}
