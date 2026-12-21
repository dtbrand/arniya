-- Store private staff notes attached to customer dossiers.
-- Customer notes are operational context, so remove them with their customer.
CREATE TABLE IF NOT EXISTS `customer_notes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `author_id` INT DEFAULT NULL,
    `author_name` VARCHAR(150) NOT NULL,
    `note_text` TEXT NOT NULL,
    `is_important` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_customer_notes_customer_order` (`customer_id`, `is_important`, `created_at`, `id`),
    CONSTRAINT `fk_customer_notes_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
