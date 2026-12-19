-- Enforce one durable order per checkout idempotency key. Existing duplicate
-- order rows are preserved; only their non-canonical key association is cleared
-- after recording it in an internal reconciliation ledger.

SET @idempotency_col_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'idempotency_key'
);
SET @idempotency_col_sql = IF(
    @idempotency_col_exists = 0,
    'ALTER TABLE `orders` ADD COLUMN `idempotency_key` VARCHAR(64) NULL DEFAULT NULL AFTER `order_number`',
    'SELECT 1'
);
PREPARE _idem_stmt FROM @idempotency_col_sql;
EXECUTE _idem_stmt;
DEALLOCATE PREPARE _idem_stmt;

CREATE TABLE IF NOT EXISTS `order_idempotency_conflicts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `idempotency_key` VARCHAR(64) NOT NULL,
    `order_id` BIGINT UNSIGNED NOT NULL,
    `canonical_order_id` BIGINT UNSIGNED NOT NULL,
    `detected_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_order_idempotency_conflict_order` (`order_id`),
    KEY `idx_order_idempotency_conflict_key` (`idempotency_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Empty strings are not valid keys; normalize them before installing the
-- unique index so multiple legacy empty values remain harmless.
UPDATE `orders`
SET `idempotency_key` = NULL
WHERE `idempotency_key` IS NOT NULL AND TRIM(`idempotency_key`) = '';

INSERT INTO `order_idempotency_conflicts` (`idempotency_key`, `order_id`, `canonical_order_id`)
SELECT duplicate_orders.`idempotency_key`, duplicate_orders.`id`, duplicate_keys.`canonical_order_id`
FROM `orders` AS duplicate_orders
INNER JOIN (
    SELECT `idempotency_key`, MIN(`id`) AS `canonical_order_id`
    FROM `orders`
    WHERE `idempotency_key` IS NOT NULL AND TRIM(`idempotency_key`) <> ''
    GROUP BY `idempotency_key`
    HAVING COUNT(*) > 1
) AS duplicate_keys ON duplicate_keys.`idempotency_key` = duplicate_orders.`idempotency_key`
WHERE duplicate_orders.`id` <> duplicate_keys.`canonical_order_id`
ON DUPLICATE KEY UPDATE
    `idempotency_key` = VALUES(`idempotency_key`),
    `canonical_order_id` = VALUES(`canonical_order_id`);

UPDATE `orders` AS conflicted_order
INNER JOIN `order_idempotency_conflicts` AS conflict_record ON conflict_record.`order_id` = conflicted_order.`id`
SET conflicted_order.`idempotency_key` = NULL
WHERE conflicted_order.`idempotency_key` = conflict_record.`idempotency_key`;

SET @unique_idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders' AND INDEX_NAME = 'uq_orders_idempotency_key'
);
SET @unique_idx_sql = IF(
    @unique_idx_exists = 0,
    'ALTER TABLE `orders` ADD UNIQUE KEY `uq_orders_idempotency_key` (`idempotency_key`)',
    'SELECT 1'
);
PREPARE _idem_stmt FROM @unique_idx_sql;
EXECUTE _idem_stmt;
DEALLOCATE PREPARE _idem_stmt;

-- Replace the old lookup-only index with the unique index to avoid storing two
-- indexes over the same column on upgrades from the original migration.
SET @legacy_idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'
      AND INDEX_NAME = 'idx_orders_idempotency' AND NON_UNIQUE = 1
);
SET @legacy_idx_sql = IF(
    @legacy_idx_exists > 0,
    'ALTER TABLE `orders` DROP INDEX `idx_orders_idempotency`',
    'SELECT 1'
);
PREPARE _idem_stmt FROM @legacy_idx_sql;
EXECUTE _idem_stmt;
DEALLOCATE PREPARE _idem_stmt;
