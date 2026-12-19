-- Append-only audit ledger for reasoned corrections to historical customer balances.
CREATE TABLE IF NOT EXISTS `customer_balance_adjustments` (
    `adjustment_id` VARCHAR(64) NOT NULL,
    `customer_id` INT NOT NULL,
    `adjustment_amount` DECIMAL(12,2) NOT NULL,
    `balance_before` DECIMAL(12,2) NOT NULL,
    `balance_after` DECIMAL(12,2) NOT NULL,
    `currency` VARCHAR(3) NOT NULL DEFAULT 'INR',
    `reason` VARCHAR(500) NOT NULL,
    `reference_text` VARCHAR(100) DEFAULT NULL,
    `idempotency_hash` CHAR(64) NOT NULL,
    `adjusted_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`adjustment_id`),
    INDEX `idx_customer_balance_adjustments_customer_created` (`customer_id`, `created_at`),
    CONSTRAINT `fk_customer_balance_adjustments_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
