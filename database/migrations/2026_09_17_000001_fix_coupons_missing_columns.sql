-- Migration: Sync coupons table with Section 26 DiscountEngine & admin/api/coupons.php columns
-- DT Brand's & Jai Hanuman Tex

-- MySQL 8 does not support ADD COLUMN IF NOT EXISTS. Check the active schema
-- before each ALTER so this migration stays repeatable on MySQL and MariaDB.
SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'title');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `title` VARCHAR(150) NULL DEFAULT NULL AFTER `code`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'min_order_amount');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `min_order_amount` DECIMAL(10,2) DEFAULT 0.00 AFTER `min_order_value`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'usage_limit');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `usage_limit` INT DEFAULT 0 AFTER `max_discount`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'used_count');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `used_count` INT DEFAULT 0 AFTER `usage_limit`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'times_used');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `times_used` INT DEFAULT 0 AFTER `used_count`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'per_user_limit');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `per_user_limit` INT DEFAULT 0 AFTER `times_used`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'channel');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `channel` VARCHAR(50) NOT NULL DEFAULT ''all'' AFTER `per_user_limit`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'starts_at');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `starts_at` DATETIME NULL DEFAULT NULL AFTER `channel`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'expires_at');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `expires_at` DATETIME NULL DEFAULT NULL AFTER `starts_at`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

SET @coupon_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'coupons' AND COLUMN_NAME = 'created_at');
SET @coupon_column_ddl = IF(@coupon_column_exists = 0,
    'ALTER TABLE `coupons` ADD COLUMN `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP AFTER `status`',
    'SELECT 1');
PREPARE coupon_column_stmt FROM @coupon_column_ddl;
EXECUTE coupon_column_stmt;
DEALLOCATE PREPARE coupon_column_stmt;

-- The API writes `flat`, while older schema snapshots only allowed `fixed`.
-- Preserve both spellings so existing coupon rows stay valid during rollout.
UPDATE `coupons` SET `discount_type` = 'percentage'
WHERE `discount_type` IS NULL OR `discount_type` = '';

ALTER TABLE `coupons`
    MODIFY COLUMN `discount_type` ENUM('percentage', 'flat', 'fixed') NOT NULL DEFAULT 'percentage';

-- Backfill only missing metadata. Existing admin-entered values take precedence;
-- in particular, never invent coupon usage or reset status during an upgrade.
UPDATE `coupons`
SET `title` = COALESCE(NULLIF(`title`, ''), CONCAT('Promo ', `code`)),
    `min_order_amount` = CASE
        WHEN `min_order_amount` IS NULL OR `min_order_amount` = 0.00
            THEN COALESCE(`min_order_value`, 0.00)
        ELSE `min_order_amount`
    END;

-- Add defaults only when absent; never reactivate or rewrite a merchant-edited code.
INSERT IGNORE INTO `coupons` (`code`, `title`, `discount_type`, `discount_value`, `min_order_value`, `min_order_amount`, `max_discount`, `usage_limit`, `used_count`, `times_used`, `per_user_limit`, `channel`, `starts_at`, `expires_at`, `status`)
VALUES
    ('ROYAL10', 'Royal Festive 10% OFF', 'percentage', 10.00, 999.00, 999.00, 1500.00, 1000, 0, 0, 0, 'all', '2026-01-01 00:00:00', '2027-12-31 23:59:59', 'active'),
    ('FIRST10', 'First Order Welcome 10% OFF', 'percentage', 10.00, 999.00, 999.00, 500.00, 1000, 0, 0, 1, 'all', '2026-01-01 00:00:00', '2027-12-31 23:59:59', 'active')
