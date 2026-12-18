-- ==============================================================================
-- Section 32: Integrations Admin Architecture Migration
-- DT Brand's & Jai Hanuman Tex — Production Master Migration
-- Creates: integrations, integration_logs, integration_diagnostics
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `integrations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `slug` VARCHAR(64) UNIQUE NOT NULL,
    `name` VARCHAR(128) NOT NULL,
    `category` VARCHAR(32) NOT NULL DEFAULT 'system',
    `description` TEXT NULL,
    `status` ENUM('active', 'inactive', 'testing', 'error') DEFAULT 'inactive',
    `is_enabled` TINYINT(1) DEFAULT 0,
    `config_json` TEXT NULL,
    `webhook_url` VARCHAR(255) NULL,
    `webhook_status` ENUM('active', 'inactive', 'unconfigured', 'degraded') DEFAULT 'unconfigured',
    `last_request_at` DATETIME NULL,
    `last_request_status` VARCHAR(32) NULL DEFAULT NULL,
    `last_error_at` DATETIME NULL,
    `last_error_message` TEXT NULL,
    `last_ping_latency_ms` INT NULL DEFAULT NULL,
    `health_score` INT NULL DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_category` (`category`),
    INDEX `idx_status` (`status`),
    INDEX `idx_is_enabled` (`is_enabled`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `integration_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `integration_slug` VARCHAR(64) NOT NULL,
    `action` VARCHAR(128) NOT NULL,
    `status` ENUM('success', 'failed', 'warning') DEFAULT 'warning',
    `http_status` INT NULL DEFAULT NULL,
    `latency_ms` INT NULL DEFAULT NULL,
    `endpoint` VARCHAR(255) NULL,
    `payload_summary` TEXT NULL,
    `response_summary` TEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_slug` (`integration_slug`),
    INDEX `idx_status` (`status`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `integration_diagnostics` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `integration_slug` VARCHAR(64) NOT NULL,
    `check_name` VARCHAR(128) NOT NULL,
    `status` ENUM('passed', 'warning', 'failed') DEFAULT 'warning',
    `details` TEXT NULL,
    `checked_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_diag_slug` (`integration_slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Provider registry metadata only. Real secrets and connection health are supplied by
-- administrators and verified by actual connector probes; this project does not
-- ship those provider connectors. Keep every initial record unconfigured.
INSERT IGNORE INTO `integrations`
    (`slug`, `name`, `category`, `description`, `status`, `is_enabled`, `config_json`, `webhook_url`, `webhook_status`, `last_request_at`, `last_request_status`, `last_ping_latency_ms`, `health_score`)
VALUES
('razorpay', 'Razorpay Payments', 'payment', 'Provider registry entry. Configure credentials and verify a live connector before use.', 'inactive', 0, NULL, NULL, 'unconfigured', NULL, NULL, NULL, NULL),
('cashfree', 'Cashfree Payments', 'payment', 'Provider registry entry. Configure credentials and verify a live connector before use.', 'inactive', 0, NULL, NULL, 'unconfigured', NULL, NULL, NULL, NULL),
('delhivery', 'Delhivery Logistics', 'shipping', 'Provider registry entry. Configure credentials and verify a live connector before use.', 'inactive', 0, NULL, NULL, 'unconfigured', NULL, NULL, NULL, NULL),
('bluedart', 'Blue Dart Logistics', 'shipping', 'Provider registry entry. Configure credentials and verify a live connector before use.', 'inactive', 0, NULL, NULL, 'unconfigured', NULL, NULL, NULL, NULL),
('tci', 'TCI Freight Logistics', 'shipping', 'Provider registry entry. Configure credentials and verify a live connector before use.', 'inactive', 0, NULL, NULL, 'unconfigured', NULL, NULL, NULL, NULL),
('whatsapp', 'WhatsApp Business', 'messaging', 'Provider registry entry. Configure credentials and verify a live connector before use.', 'inactive', 0, NULL, NULL, 'unconfigured', NULL, NULL, NULL, NULL),
('email', 'Transactional Email', 'messaging', 'Provider registry entry. Configure SMTP credentials and verify delivery before use.', 'inactive', 0, NULL, NULL, 'unconfigured', NULL, NULL, NULL, NULL),
('sms', 'SMS Gateway', 'messaging', 'Provider registry entry. Configure credentials and verify a live connector before use.', 'inactive', 0, NULL, NULL, 'unconfigured', NULL, NULL, NULL, NULL);
