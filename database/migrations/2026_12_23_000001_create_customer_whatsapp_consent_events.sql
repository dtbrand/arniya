-- Append-only customer decisions for promotional WhatsApp outreach.
-- Missing rows mean no consent has been recorded and must not be treated as opt-in.
CREATE TABLE IF NOT EXISTS `customer_whatsapp_marketing_consent_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` INT NOT NULL,
    `consent_state` ENUM('opted_in', 'opted_out') NOT NULL,
    `source` VARCHAR(40) NOT NULL DEFAULT 'account_settings',
    `recorded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_customer_whatsapp_consent_latest` (`customer_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
