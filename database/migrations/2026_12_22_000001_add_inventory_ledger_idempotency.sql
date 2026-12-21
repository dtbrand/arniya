-- Protect manual inventory writes from duplicate retries. Existing movement
-- rows remain NULL and retain their original stock and audit history.
SET @inventory_ledger_idempotency_hash_sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'inventory_ledger'
          AND COLUMN_NAME = 'idempotency_hash'
    ),
    'SELECT 1',
    'ALTER TABLE `inventory_ledger` ADD COLUMN `idempotency_hash` CHAR(64) NULL DEFAULT NULL AFTER `reference_id`'
);
PREPARE inventory_ledger_idempotency_hash_stmt FROM @inventory_ledger_idempotency_hash_sql;
EXECUTE inventory_ledger_idempotency_hash_stmt;
DEALLOCATE PREPARE inventory_ledger_idempotency_hash_stmt;

SET @inventory_ledger_request_fingerprint_sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'inventory_ledger'
          AND COLUMN_NAME = 'request_fingerprint'
    ),
    'SELECT 1',
    'ALTER TABLE `inventory_ledger` ADD COLUMN `request_fingerprint` CHAR(64) NULL DEFAULT NULL AFTER `idempotency_hash`'
);
PREPARE inventory_ledger_request_fingerprint_stmt FROM @inventory_ledger_request_fingerprint_sql;
EXECUTE inventory_ledger_request_fingerprint_stmt;
DEALLOCATE PREPARE inventory_ledger_request_fingerprint_stmt;

SET @inventory_ledger_idempotency_index_sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'inventory_ledger'
          AND INDEX_NAME = 'uq_inv_ledger_idempotency'
    ),
    'SELECT 1',
    'ALTER TABLE `inventory_ledger` ADD UNIQUE KEY `uq_inv_ledger_idempotency` (`idempotency_hash`)'
);
PREPARE inventory_ledger_idempotency_index_stmt FROM @inventory_ledger_idempotency_index_sql;
EXECUTE inventory_ledger_idempotency_index_stmt;
DEALLOCATE PREPARE inventory_ledger_idempotency_index_stmt;
