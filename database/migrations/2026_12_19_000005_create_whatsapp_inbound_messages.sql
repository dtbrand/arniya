-- Minimal searchable projection for signed WhatsApp Cloud API inbound messages.
-- Raw provider payloads remain in webhook_events for audit and replay.
CREATE TABLE IF NOT EXISTS `whatsapp_inbound_messages` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `message_id` VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `sender_wa_id` VARCHAR(16) NOT NULL,
    `sender_name` VARCHAR(150) DEFAULT NULL,
    `message_type` VARCHAR(32) NOT NULL DEFAULT 'unknown',
    `message_text` TEXT NOT NULL,
    `provider_timestamp` DATETIME DEFAULT NULL,
    `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_whatsapp_inbound_message_id` (`message_id`),
    KEY `idx_whatsapp_inbound_sender_id` (`sender_wa_id`, `id`),
    KEY `idx_whatsapp_inbound_received_at` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
