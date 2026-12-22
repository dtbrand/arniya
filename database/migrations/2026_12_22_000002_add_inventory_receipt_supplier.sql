-- Keep the supplier identity for each inward receipt as structured ledger data.
-- Historical free-text reasons are intentionally not parsed or backfilled.
SET @inventory_ledger_receipt_supplier_sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'inventory_ledger'
          AND COLUMN_NAME = 'receipt_supplier'
    ),
    'SELECT 1',
    'ALTER TABLE `inventory_ledger` ADD COLUMN `receipt_supplier` VARCHAR(120) NULL DEFAULT NULL AFTER `receipt_unit_cost`'
);
PREPARE inventory_ledger_receipt_supplier_stmt FROM @inventory_ledger_receipt_supplier_sql;
EXECUTE inventory_ledger_receipt_supplier_stmt;
DEALLOCATE PREPARE inventory_ledger_receipt_supplier_stmt;
