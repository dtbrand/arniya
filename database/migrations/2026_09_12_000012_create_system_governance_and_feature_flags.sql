-- ==============================================================================
-- DT BRAND'S & JAI HANUMAN TEX — DATABASE MIGRATION
-- Migration: 2026_09_12_000012_create_system_governance_and_feature_flags.sql
-- Section 36: System Admin Suite (Feature Flags, Cron Jobs, System Logs & Settings)
-- ==============================================================================

SET FOREIGN_KEY_CHECKS = 0;

-- ── 1. FEATURE FLAGS TABLE ──
CREATE TABLE IF NOT EXISTS `feature_flags` (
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
    INDEX `idx_ff_enabled` (`is_enabled`),
    INDEX `idx_ff_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. CRON / BACKGROUND JOBS REGISTRY TABLE ──
CREATE TABLE IF NOT EXISTS `cron_jobs` (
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
    INDEX `idx_cron_active` (`is_active`),
    INDEX `idx_cron_status` (`last_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. STRUCTURED SYSTEM LOGS TABLE ──
CREATE TABLE IF NOT EXISTS `system_logs` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registry rows are informational until a runtime consumer exists. Defaults stay disabled.
INSERT IGNORE INTO `feature_flags` (`flag_key`, `title`, `description`, `is_enabled`, `category`)
VALUES
    ('reseller_portal', 'Reseller Hub & Commission Engine', 'Registry placeholder; runtime toggle is not implemented.', 0, 'commerce'),
    ('wholesale_tiers', 'Wholesale Tier Pricing & MOQ Sets', 'Registry placeholder; runtime toggle is not implemented.', 0, 'commerce'),
    ('instant_upi_qr', 'Dynamic Instant UPI QR Studio', 'Registry placeholder; runtime toggle is not implemented.', 0, 'payments'),
    ('razorpay_gateway', 'Razorpay Payment Gateway', 'Registry placeholder; runtime toggle is not implemented.', 0, 'payments'),
    ('cashfree_gateway', 'Cashfree Drop PG Checkout', 'Registry placeholder; runtime toggle is not implemented.', 0, 'payments'),
    ('cod_doorstep', 'Cash on Delivery (COD) Doorstep', 'Registry placeholder; runtime toggle is not implemented.', 0, 'payments'),
    ('whatsapp_checkout', 'Direct WhatsApp Order & Pay', 'Registry placeholder; runtime toggle is not implemented.', 0, 'commerce'),
    ('reviews_auto_publish', 'Auto-Publish Customer Reviews', 'Registry placeholder; runtime toggle is not implemented.', 0, 'catalog'),
    ('audit_logging', 'Central Enterprise Audit Logging', 'Registry placeholder; runtime toggle is not implemented.', 0, 'security'),
    ('advanced_analytics', 'Interactive BI Reports & CSV Exports', 'Registry placeholder; runtime toggle is not implemented.', 0, 'reports'),
    ('inventory_auto_decrement', 'Automated Stock Decrement on Capture', 'Registry placeholder; runtime toggle is not implemented.', 0, 'inventory'),
    ('maintenance_mode', 'Site-Wide Public Maintenance Mode', 'Controlled from the protected maintenance-mode workflow.', 0, 'system');

-- Register only implemented handlers, disabled until an administrator enables them.
INSERT IGNORE INTO `cron_jobs` (`job_code`, `name`, `description`, `schedule`, `is_active`, `last_status`, `total_runs`)
VALUES
    ('order_timeout_cleanup', 'Stale Checkout & Order Reconciliation', 'Cancels abandoned unpaid orders older than 24 hours when inventory reservations can be safely released.', '*/30 * * * *', 0, 'idle', 0),
    ('backup_hourly_snapshot', 'Automated Database Snapshot', 'Creates and verifies a database snapshot in private application storage.', '0 3 * * *', 0, 'idle', 0);

-- ── 6. SEED ESSENTIAL SYSTEM GOVERNANCE SETTINGS ──
INSERT INTO `settings` (`key_name`, `value`)
VALUES
    ('app_name', 'DT Brand\'s & Jai Hanuman Tex'),
    ('app_url', 'https://jaihanumantex.in'),
    ('store_email', 'sales@jaihanumantex.in'),
    ('store_phone', '+91 70463 63528'),
    ('store_whatsapp', '917046363528'),
    ('timezone', 'Asia/Kolkata'),
    ('currency_code', 'INR'),
    ('currency_symbol', '₹'),
    ('order_prefix', 'JH-'),
    ('invoice_prefix', 'INV-'),
    ('pagination_limit', '25'),
    ('session_lifetime', '120'),
    ('rate_limit_api_rpm', '60'),
    ('debug_mode', '0'),
    ('maintenance_mode', '0'),
    ('maintenance_message', 'We are currently performing scheduled platform enhancements to bring you a more luxurious shopping experience. Our master WhatsApp concierge remains 100% active.'),
    ('maintenance_whitelist_ips', '127.0.0.1, ::1'),
    ('maintenance_bypass_key', '')
ON DUPLICATE KEY UPDATE `key_name` = `key_name`;

SET FOREIGN_KEY_CHECKS = 1;
