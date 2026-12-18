-- Keep payment status enums compatible with the refund ledger's supported states.
-- Preserve legacy `credit` values while adding the missing partial-refund value.

SET @dt_has_order_payment_status = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'payment_status'
);
SET @dt_order_payment_status_sql = IF(
    @dt_has_order_payment_status > 0,
    'ALTER TABLE `orders` MODIFY COLUMN `payment_status` ENUM(''pending'', ''paid'', ''credit'', ''failed'', ''partially_refunded'', ''refunded'') NULL DEFAULT ''pending''',
    'SELECT 1'
);
PREPARE dt_order_payment_status_stmt FROM @dt_order_payment_status_sql;
EXECUTE dt_order_payment_status_stmt;
DEALLOCATE PREPARE dt_order_payment_status_stmt;
