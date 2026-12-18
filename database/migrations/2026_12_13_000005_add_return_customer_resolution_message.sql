-- Store an explicitly customer-facing resolution note separately from internal admin notes.
ALTER TABLE `order_returns`
    ADD COLUMN `customer_message` TEXT NULL AFTER `admin_notes`;
