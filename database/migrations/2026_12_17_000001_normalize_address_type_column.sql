-- Allow billing/shipping address types while preserving existing home/work/warehouse rows.
ALTER TABLE `addresses` MODIFY `address_type` VARCHAR(32) NOT NULL DEFAULT 'home';
