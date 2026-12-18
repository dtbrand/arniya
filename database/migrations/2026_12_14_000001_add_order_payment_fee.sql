-- Persist gateway-specific checkout fees with the saved order total.
SET @dt_payment_fee_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'payment_fee'
);

SET @dt_payment_fee_sql = IF(
    @dt_payment_fee_exists = 0,
    'ALTER TABLE `orders` ADD COLUMN `payment_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00',
    'SELECT 1'
);

PREPARE dt_payment_fee_stmt FROM @dt_payment_fee_sql;
EXECUTE dt_payment_fee_stmt;
DEALLOCATE PREPARE dt_payment_fee_stmt;
