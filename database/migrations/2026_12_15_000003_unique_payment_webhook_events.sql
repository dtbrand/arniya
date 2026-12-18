-- Keep one authoritative payment webhook row per provider event so only one
-- concurrent delivery can claim the event for processing. Preserve historical
-- duplicate delivery rows by clearing their event_id before adding uniqueness.
UPDATE `payment_webhooks` AS older
INNER JOIN `payment_webhooks` AS newer
    ON newer.`gateway` = older.`gateway`
   AND newer.`event_id` = older.`event_id`
   AND newer.`id` < older.`id`
SET older.`event_id` = NULL
WHERE older.`event_id` IS NOT NULL;

SET @dt_has_payment_webhook_unique = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payment_webhooks'
      AND INDEX_NAME = 'uq_payment_webhook_gateway_event'
);
SET @dt_add_payment_webhook_unique = IF(
    @dt_has_payment_webhook_unique = 0,
    'ALTER TABLE `payment_webhooks` ADD UNIQUE INDEX `uq_payment_webhook_gateway_event` (`gateway`, `event_id`)',
    'SELECT 1'
);
PREPARE dt_payment_webhook_unique_stmt FROM @dt_add_payment_webhook_unique;
EXECUTE dt_payment_webhook_unique_stmt;
DEALLOCATE PREPARE dt_payment_webhook_unique_stmt;
