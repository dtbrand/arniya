-- Add the receipt-history index with a metadata guard. MySQL DDL is not rolled
-- back with the migration ledger write, so this must safely succeed on retry.
SET @customer_credit_receipts_index_sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'customer_credit_receipts'
          AND INDEX_NAME = 'idx_customer_credit_receipts_customer_created'
    ),
    'SELECT 1',
    'CREATE INDEX `idx_customer_credit_receipts_customer_created` ON `customer_credit_receipts` (`customer_id`, `created_at`)'
);
PREPARE customer_credit_receipts_index_stmt FROM @customer_credit_receipts_index_sql;
EXECUTE customer_credit_receipts_index_stmt;
DEALLOCATE PREPARE customer_credit_receipts_index_stmt;
