-- Enforce one transaction row per UPI UTR. Preserve legacy duplicate values in
-- transaction notes and flag every affected order before clearing duplicate
-- references so the audit data is not silently discarded.
UPDATE `payment_transactions`
SET `utr_reference` = NULL
WHERE `utr_reference` IS NOT NULL AND TRIM(`utr_reference`) = '';

UPDATE `orders` AS o
INNER JOIN (
    SELECT DISTINCT p.`order_number`
    FROM `payment_transactions` AS p
    INNER JOIN `payment_transactions` AS p2
        ON p2.`utr_reference` = p.`utr_reference`
       AND p2.`order_number` <> p.`order_number`
    WHERE p.`utr_reference` IS NOT NULL
      AND TRIM(p.`utr_reference`) <> ''
) AS duplicate_orders ON duplicate_orders.`order_number` = o.`order_number`
SET o.`notes` = CONCAT(COALESCE(o.`notes`, ''), ' [duplicate_utr_review_required]')
WHERE COALESCE(o.`notes`, '') NOT LIKE '%[duplicate_utr_review_required]%';

UPDATE `payment_transactions` AS duplicate_tx
INNER JOIN `payment_transactions` AS canonical_tx
    ON canonical_tx.`utr_reference` = duplicate_tx.`utr_reference`
   AND canonical_tx.`id` < duplicate_tx.`id`
SET duplicate_tx.`notes` = CONCAT(COALESCE(duplicate_tx.`notes`, ''), ' [legacy_duplicate_utr_ref: ', duplicate_tx.`utr_reference`, ']'),
    duplicate_tx.`utr_reference` = NULL
WHERE duplicate_tx.`utr_reference` IS NOT NULL
  AND TRIM(duplicate_tx.`utr_reference`) <> '';

SET @dt_has_utr_unique = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payment_transactions'
      AND INDEX_NAME = 'uq_payment_utr_reference'
);
SET @dt_add_utr_unique = IF(
    @dt_has_utr_unique = 0,
    'ALTER TABLE `payment_transactions` ADD UNIQUE INDEX `uq_payment_utr_reference` (`utr_reference`)',
    'SELECT 1'
);
PREPARE dt_utr_unique_stmt FROM @dt_add_utr_unique;
EXECUTE dt_utr_unique_stmt;
DEALLOCATE PREPARE dt_utr_unique_stmt;
