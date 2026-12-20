-- Optional recorded unit acquisition cost for received stock. Historical rows
-- remain NULL; no selling-price or other synthetic cost is backfilled.
SET @inventory_ledger_receipt_unit_cost_sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'inventory_ledger'
          AND COLUMN_NAME = 'receipt_unit_cost'
    ),
    'SELECT 1',
    'ALTER TABLE `inventory_ledger` ADD COLUMN `receipt_unit_cost` DECIMAL(12,2) NULL DEFAULT NULL AFTER `adjustment_qty`'
);
PREPARE inventory_ledger_receipt_unit_cost_stmt FROM @inventory_ledger_receipt_unit_cost_sql;
EXECUTE inventory_ledger_receipt_unit_cost_stmt;
DEALLOCATE PREPARE inventory_ledger_receipt_unit_cost_stmt;
