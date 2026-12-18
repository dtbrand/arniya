-- ============================================================================
-- Migration: 2026_09_12_000003_create_shipping_admin_tables.sql
-- Section 27: Shipping Admin Architecture & Logistics Suite
-- DT Brand's & Jai Hanuman Tex — Surat Logistics Depot
-- ============================================================================

-- 1. Shipping Geographic Zones Table
CREATE TABLE IF NOT EXISTS `shipping_zones` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `zone_code` VARCHAR(50) NOT NULL UNIQUE,
    `zone_name` VARCHAR(150) NOT NULL,
    `state_names` TEXT NULL COMMENT 'Comma-separated state names mapped to this zone',
    `city_names` TEXT NULL COMMENT 'Key cities or hubs mapped to this zone',
    `pincode_prefixes` VARCHAR(255) NULL COMMENT 'Comma-separated 2-digit pincode prefixes',
    `base_rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `per_unit_rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `free_threshold` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `sla` VARCHAR(100) NOT NULL DEFAULT 'Not configured',
    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_zone_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Carrier Integrations Metadata Table (Zero Plain Secrets Stored Here)
CREATE TABLE IF NOT EXISTS `shipping_carriers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `carrier_code` VARCHAR(50) NOT NULL UNIQUE,
    `carrier_name` VARCHAR(100) NOT NULL,
    `carrier_type` VARCHAR(50) NOT NULL DEFAULT 'express' COMMENT 'express, air, surface, b2b_cargo',
    `api_endpoint` VARCHAR(255) NOT NULL,
    `sla_description` VARCHAR(150) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
    `is_configured` TINYINT(1) NOT NULL DEFAULT 0,
    `last_successful_call` DATETIME NULL,
    `last_error` VARCHAR(255) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_carrier_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Shipping Delivery Exceptions & NDR Table
CREATE TABLE IF NOT EXISTS `shipping_exceptions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NULL,
    `order_number` VARCHAR(50) NOT NULL,
    `awb_number` VARCHAR(100) NOT NULL,
    `carrier` VARCHAR(50) NOT NULL DEFAULT 'Delhivery Express',
    `exception_type` ENUM('NDR', 'RTO_INITIATED', 'ADDRESS_INCOMPLETE', 'CUSTOMER_UNAVAILABLE', 'REFUSED_DELIVERY', 'PINCODE_UNSERVICEABLE') NOT NULL DEFAULT 'NDR',
    `exception_reason` VARCHAR(255) NOT NULL,
    `status` ENUM('PENDING', 'RE_ATTEMPT_SCHEDULED', 'RTO_IN_TRANSIT', 'RTO_DELIVERED', 'RESOLVED') NOT NULL DEFAULT 'PENDING',
    `attempts_count` INT NOT NULL DEFAULT 1,
    `customer_name` VARCHAR(150) NULL,
    `customer_phone` VARCHAR(25) NULL,
    `shipping_city` VARCHAR(100) NULL,
    `reported_at` DATETIME NOT NULL,
    `resolved_at` DATETIME NULL,
    `resolution_notes` TEXT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_exc_awb` (`awb_number`),
    INDEX `idx_exc_order` (`order_number`),
    INDEX `idx_exc_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Shipping Audit Logs Table
CREATE TABLE IF NOT EXISTS `shipping_audit_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `event_type` VARCHAR(50) NOT NULL COMMENT 'RATE_UPDATE, CARRIER_TEST, LABEL_PRINT, EXCEPTION_RESOLVE, ZONE_UPDATE',
    `carrier` VARCHAR(50) NULL,
    `awb_number` VARCHAR(100) NULL,
    `order_number` VARCHAR(50) NULL,
    `admin_user` VARCHAR(100) NOT NULL DEFAULT 'System Admin',
    `ip_address` VARCHAR(45) NULL,
    `details` TEXT NULL,
    `status_code` INT DEFAULT 200,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_audit_event` (`event_type`),
    INDEX `idx_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Zones and rates are merchant configuration; start with no active estimates.

-- 6. Seed Initial Logistics Carriers
INSERT IGNORE INTO `shipping_carriers` (`carrier_code`, `carrier_name`, `carrier_type`, `api_endpoint`, `sla_description`, `is_active`, `is_configured`, `last_successful_call`) VALUES
('delhivery', 'Delhivery', 'express', 'https://track.delhivery.com/api/v1/', NULL, 0, 0, NULL),
('bluedart', 'Blue Dart', 'air', 'https://api.bluedart.com/servlet/RoutingServlet', NULL, 0, 0, NULL),
('tci', 'TCI Freight', 'b2b_cargo', 'https://tcil.com/tcil/tracking.html', NULL, 0, 0, NULL),
('dtdc', 'DTDC', 'surface', 'https://tracking.dtdc.com/ct/track', NULL, 0, 0, NULL);
