-- Append-only operating expense source for reports. Reversals are separate
-- negative ledger rows linked to their original entry; amounts are INR.
CREATE TABLE IF NOT EXISTS `operating_expense_ledger` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `entry_type` ENUM('expense', 'reversal') NOT NULL,
    `amount_signed` DECIMAL(12,2) NOT NULL,
    `category` VARCHAR(40) NOT NULL,
    `description` VARCHAR(500) NOT NULL,
    `incurred_on` DATE NOT NULL,
    `vendor` VARCHAR(120) DEFAULT NULL,
    `reference_text` VARCHAR(100) DEFAULT NULL,
    `reverses_entry_id` BIGINT UNSIGNED DEFAULT NULL,
    `idempotency_hash` CHAR(64) NOT NULL,
    `request_fingerprint` CHAR(64) NOT NULL,
    `recorded_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_operating_expense_idempotency` (`idempotency_hash`),
    UNIQUE KEY `uq_operating_expense_reversal` (`reverses_entry_id`),
    CONSTRAINT `fk_operating_expense_reversal` FOREIGN KEY (`reverses_entry_id`) REFERENCES `operating_expense_ledger` (`id`) ON DELETE RESTRICT,
    KEY `idx_operating_expense_incurred` (`incurred_on`, `id`),
    KEY `idx_operating_expense_category` (`category`, `incurred_on`),
    KEY `idx_operating_expense_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `admin_permissions` (`module`, `action`, `description`)
VALUES ('reports', 'manage_expenses', 'Record, inspect, and reverse operating expense entries');

INSERT IGNORE INTO `admin_role_permissions` (`role_slug`, `module`, `action`)
VALUES ('admin', 'reports', 'manage_expenses');
