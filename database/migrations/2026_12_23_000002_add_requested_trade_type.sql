-- Preserve a retail customer's requested trade role until an administrator
-- approves the retailer application after KYC review.
SET @_x = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'customers'
      AND COLUMN_NAME = 'requested_trade_type'
);
SET @_s = IF(
    @_x = 0,
    "ALTER TABLE `customers` ADD COLUMN `requested_trade_type` ENUM('retailer', 'wholesale', 'reseller') NULL DEFAULT NULL AFTER `type`",
    'SELECT 1'
);
PREPARE _st FROM @_s;
EXECUTE _st;
DEALLOCATE PREPARE _st;
