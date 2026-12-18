-- Enforce one payment transaction per provider event so concurrent webhook
-- deliveries cannot create duplicate financial ledger rows. Preserve existing
-- duplicate ledger rows and their original event IDs in notes for audit review.
UPDATE `payment_transactions`
SET `gateway_event_id` = NULL
WHERE `gateway_event_id` IS NOT NULL AND TRIM(`gateway_event_id`) = '';

UPDATE `payment_transactions` AS older
INNER JOIN `payment_transactions` AS newer
    ON newer.`gateway` = older.`gateway`
   AND newer.`gateway_event_id` = older.`gateway_event_id`
   AND newer.`id` > older.`id`
SET older.`notes` = CONCAT(COALESCE(older.`notes`, ''), ' [legacy_duplicate_gateway_event: ', older.`gateway_event_id`, ']')
WHERE older.`gateway_event_id` IS NOT NULL
  AND COALESCE(older.`notes`, '') NOT LIKE '%[legacy_duplicate_gateway_event:%';

UPDATE `payment_transactions` AS older
INNER JOIN `payment_transactions` AS newer
    ON newer.`gateway` = older.`gateway`
   AND newer.`gateway_event_id` = older.`gateway_event_id`
   AND newer.`id` > older.`id`
SET older.`gateway_event_id` = NULL
WHERE older.`gateway_event_id` IS NOT NULL;

SET @dt_has_event_unique = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payment_transactions'
      AND INDEX_NAME = 'uq_payment_gateway_event'
);
SET @dt_add_event_unique = IF(
    @dt_has_event_unique = 0,
    'ALTER TABLE `payment_transactions` ADD UNIQUE INDEX `uq_payment_gateway_event` (`gateway`, `gateway_event_id`)',
    'SELECT 1'
);
PREPARE dt_event_unique_stmt FROM @dt_add_event_unique;
EXECUTE dt_event_unique_stmt;
DEALLOCATE PREPARE dt_event_unique_stmt;
