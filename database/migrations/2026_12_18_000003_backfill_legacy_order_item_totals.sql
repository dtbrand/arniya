-- Backfill the canonical order-item amount on databases upgraded from the
-- legacy schema, where order_items used `subtotal` and the later column was
-- added with a 0.00 default. Preserve every non-zero canonical amount.
SET @has_order_item_subtotal = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'order_items'
      AND COLUMN_NAME = 'subtotal'
);
SET @has_order_item_total_price = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'order_items'
      AND COLUMN_NAME = 'total_price'
);
SET @order_item_total_backfill_sql = IF(
    @has_order_item_subtotal > 0 AND @has_order_item_total_price > 0,
    'UPDATE `order_items` SET `total_price` = `subtotal` WHERE `total_price` = 0.00 AND `subtotal` > 0.00',
    'SET @order_item_total_backfill_skipped = 1'
);
PREPARE _order_item_total_backfill FROM @order_item_total_backfill_sql;
EXECUTE _order_item_total_backfill;
DEALLOCATE PREPARE _order_item_total_backfill;
