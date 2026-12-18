-- Keep MySQL ENUM values aligned with OrderManager::updateStatus().
-- Legacy order_status values are retained for existing rows.

SET @dt_has_fulfillment_status = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'fulfillment_status'
);
SET @dt_fulfillment_status_sql = IF(
    @dt_has_fulfillment_status > 0,
    'ALTER TABLE `orders` MODIFY COLUMN `fulfillment_status` ENUM(''pending'', ''confirmed'', ''unfulfilled'', ''processing'', ''packed'', ''dispatched'', ''shipped'', ''out_for_delivery'', ''delivered'', ''cancelled'', ''return_initiated'', ''returned'', ''refunded'') NULL DEFAULT ''processing''',
    'SELECT 1'
);
PREPARE dt_fulfillment_status_stmt FROM @dt_fulfillment_status_sql;
EXECUTE dt_fulfillment_status_stmt;
DEALLOCATE PREPARE dt_fulfillment_status_stmt;

SET @dt_has_order_status = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'order_status'
);
SET @dt_order_status_sql = IF(
    @dt_has_order_status > 0,
    'ALTER TABLE `orders` MODIFY COLUMN `order_status` ENUM(''new'', ''pending'', ''confirmed'', ''unfulfilled'', ''processing'', ''packed'', ''dispatched'', ''shipped'', ''out_for_delivery'', ''delivered'', ''cancelled'', ''return_initiated'', ''returned'', ''refunded'') NULL DEFAULT ''new''',
    'SELECT 1'
);
PREPARE dt_order_status_stmt FROM @dt_order_status_sql;
EXECUTE dt_order_status_stmt;
DEALLOCATE PREPARE dt_order_status_stmt;
