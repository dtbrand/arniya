-- Append-only evidence for real trade-credit receipts collected against a customer balance.
-- The caller-supplied receipt_id is also the idempotency key; retries cannot double-debit.
CREATE TABLE IF NOT EXISTS `customer_credit_receipts` (
    `receipt_id` VARCHAR(64) NOT NULL,
    `customer_id` INT NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL,
    `balance_before` DECIMAL(12,2) NOT NULL,
    `balance_after` DECIMAL(12,2) NOT NULL,
    `currency` VARCHAR(3) NOT NULL DEFAULT 'INR',
    `payment_method` VARCHAR(24) NOT NULL,
    `reference_text` VARCHAR(100) DEFAULT NULL,
    `receipt_note` VARCHAR(500) DEFAULT NULL,
    `idempotency_hash` CHAR(64) NOT NULL,
    `received_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`receipt_id`),
    CONSTRAINT `fk_customer_credit_receipts_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT
);

CREATE INDEX `idx_customer_credit_receipts_customer_created`
    ON `customer_credit_receipts` (`customer_id`, `created_at`);
