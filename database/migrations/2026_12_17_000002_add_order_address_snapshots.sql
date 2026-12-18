-- Persist shipping and billing snapshots on each order so address edits and
-- printable documents do not depend on the customer's later profile changes.
-- Each column is guarded because installations have evolved from multiple
-- historical schemas, some of which already contain the shipping fields.
SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_address');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `shipping_address` TEXT NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_city');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `shipping_city` VARCHAR(100) NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_state');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `shipping_state` VARCHAR(100) NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_pincode');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `shipping_pincode` VARCHAR(10) NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'billing_name');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `billing_name` VARCHAR(150) NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'billing_gstin');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `billing_gstin` VARCHAR(20) NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'billing_address');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `billing_address` TEXT NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'billing_city');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `billing_city` VARCHAR(100) NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'billing_state');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `billing_state` VARCHAR(100) NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;

SET @address_column_exists = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'billing_pincode');
SET @address_sql = IF(@address_column_exists = 0, 'ALTER TABLE `orders` ADD COLUMN `billing_pincode` VARCHAR(10) NULL', 'SELECT 1');
PREPARE address_stmt FROM @address_sql; EXECUTE address_stmt; DEALLOCATE PREPARE address_stmt;
