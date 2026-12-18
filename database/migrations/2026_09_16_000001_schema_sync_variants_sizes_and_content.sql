-- ============================================================================
-- Migration: 2026_09_16_000001_schema_sync_variants_sizes_and_content.sql
-- Purpose:   Sync live MariaDB schema with PHP manager classes, initialize
--            missing size/color lookup values, and align marketing metadata.
-- ============================================================================

-- 1. Orders schema parity (fulfillment statuses, payment_status failed, awb_number)
ALTER TABLE `orders`
    MODIFY COLUMN `fulfillment_status` ENUM(
        'pending', 'confirmed', 'unfulfilled', 'processing', 'packed',
        'dispatched', 'shipped', 'out_for_delivery', 'delivered',
        'cancelled', 'return_initiated', 'returned', 'refunded'
    ) NULL DEFAULT 'processing';

ALTER TABLE `orders`
    MODIFY COLUMN `payment_status` ENUM('pending', 'paid', 'failed', 'credit', 'partially_refunded', 'refunded') NULL DEFAULT 'pending';

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='orders' AND COLUMN_NAME='awb_number');
SET @_s = IF(@_x=0, 'ALTER TABLE `orders` ADD COLUMN `awb_number` VARCHAR(100) NULL DEFAULT NULL AFTER `tracking_number`', 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

-- 2. Reviews schema parity + clean 7-status seed roster + product coverage
ALTER TABLE `reviews`
    MODIFY COLUMN `status` ENUM('approved', 'pending', 'rejected', 'flagged') NULL DEFAULT 'approved';

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='reviews' AND COLUMN_NAME='updated_at');
SET @_s = IF(@_x=0, 'ALTER TABLE `reviews` ADD COLUMN `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`', 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

-- Reviews are customer-generated data and are never seeded as verified production records.

-- 3. Marketing content schema parity and non-destructive metadata backfills
SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='banners' AND COLUMN_NAME='placement');
SET @_s = IF(@_x=0, "ALTER TABLE `banners` ADD COLUMN `placement` VARCHAR(50) NULL DEFAULT 'hero_slider' AFTER `banner_type`", 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='banners' AND COLUMN_NAME='image');
SET @_s = IF(@_x=0, "ALTER TABLE `banners` ADD COLUMN `image` VARCHAR(255) NULL DEFAULT '' AFTER `cta_link`", 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='banners' AND COLUMN_NAME='cta_url');
SET @_s = IF(@_x=0, "ALTER TABLE `banners` ADD COLUMN `cta_url` VARCHAR(255) NULL DEFAULT '/shop.php' AFTER `cta_link`", 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='banners' AND COLUMN_NAME='created_at');
SET @_s = IF(@_x=0, 'ALTER TABLE `banners` ADD COLUMN `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP', 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='banners' AND COLUMN_NAME='updated_at');
SET @_s = IF(@_x=0, 'ALTER TABLE `banners` ADD COLUMN `updated_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP', 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

ALTER TABLE `banners` MODIFY COLUMN `image_url` VARCHAR(255) NOT NULL DEFAULT '';
UPDATE `banners`
SET `placement` = COALESCE(NULLIF(`placement`, ''), `banner_type`),
    `image` = COALESCE(NULLIF(`image`, ''), `image_url`),
    `cta_url` = COALESCE(NULLIF(`cta_url`, ''), NULLIF(`cta_link`, ''), '/shop.php');

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='announcements' AND COLUMN_NAME='title');
SET @_s = IF(@_x=0, "ALTER TABLE `announcements` ADD COLUMN `title` VARCHAR(150) NULL DEFAULT '' AFTER `id`", 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='announcements' AND COLUMN_NAME='placement');
SET @_s = IF(@_x=0, "ALTER TABLE `announcements` ADD COLUMN `placement` VARCHAR(50) NULL DEFAULT 'topbar' AFTER `link_url`", 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

UPDATE `announcements` SET `title` = COALESCE(NULLIF(`title`, ''), 'Store Announcement'), `placement` = COALESCE(NULLIF(`placement`, ''), 'topbar');

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='seo_metadata' AND COLUMN_NAME='og_title');
SET @_s = IF(@_x=0, 'ALTER TABLE `seo_metadata` ADD COLUMN `og_title` VARCHAR(255) NULL DEFAULT NULL AFTER `meta_keywords`', 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='seo_metadata' AND COLUMN_NAME='og_description');
SET @_s = IF(@_x=0, 'ALTER TABLE `seo_metadata` ADD COLUMN `og_description` TEXT NULL AFTER `og_title`', 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

-- SEO copy is merchant content; do not seed unverified promotional claims.

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='share_templates' AND COLUMN_NAME='template_key');
SET @_s = IF(@_x=0, 'ALTER TABLE `share_templates` ADD COLUMN `template_key` VARCHAR(100) NULL DEFAULT NULL AFTER `id`', 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

SET @_x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='share_templates' AND COLUMN_NAME='created_at');
SET @_s = IF(@_x=0, 'ALTER TABLE `share_templates` ADD COLUMN `created_at` DATETIME NULL DEFAULT CURRENT_TIMESTAMP AFTER `updated_at`', 'SELECT 1');
PREPARE _st FROM @_s; EXECUTE _st; DEALLOCATE PREPARE _st;

UPDATE `share_templates` SET `template_key` = 'reseller_product_card' WHERE `channel` = 'whatsapp' AND (`template_key` IS NULL OR `template_key` = '');
UPDATE `share_templates` SET `template_key` = 'reseller_margin_share' WHERE `channel` = 'reseller' AND (`template_key` IS NULL OR `template_key` = '');

-- Curated merchandising collections are created by administrators from verified catalog products.

-- 4. Admin role schema
ALTER TABLE `users`
    MODIFY COLUMN `role` ENUM('super_admin', 'admin', 'manager', 'catalog_staff', 'support_staff', 'staff') NULL DEFAULT 'admin';

-- Admin accounts are created securely by the installer or an administrator invitation.
-- Never seed reusable credentials or fabricated active sessions in a schema migration.

-- Product/catalog inventory is merchant data; migrations must not overwrite
-- live product fields or insert demo product records and stock balances.

-- 6. Initialize missing color and size lookup values without overwriting edits
INSERT IGNORE INTO `product_sizes` (`id`, `name`, `sort_order`, `status`) VALUES
(1, 'Free Size', 1, 'active'),
(2, 'Unstitched (6.3m)', 2, 'active'),
(3, 'Semi-Stitched', 3, 'active'),
(4, 'XS', 4, 'active'),
(5, 'S', 5, 'active'),
(6, 'M', 6, 'active'),
(7, 'L', 7, 'active'),
(8, 'XL', 8, 'active'),
(9, 'XXL', 9, 'active');

INSERT IGNORE INTO `product_colors` (`id`, `name`, `hex_code`, `status`) VALUES
(1, 'Navy', '#1B2A4A', 'active'),
(2, 'Maroon', '#6D1A24', 'active'),
(3, 'Green', '#1E5E3A', 'active'),
(4, 'Yellow', '#E5A93B', 'active'),
(5, 'Pink', '#E88B9E', 'active'),
(6, 'Red', '#B22222', 'active'),
(7, 'Orange', '#D96B27', 'active'),
(8, 'White', '#FAF8F5', 'active'),
(9, 'Black', '#1A1A1A', 'active'),
(10, 'Wine', '#4A1521', 'active'),
(11, 'Royal Blue', '#204B8C', 'active'),
(12, 'Emerald Green', '#1B5E20', 'active'),
(13, 'Peach', '#F4B2A0', 'active'),
(14, 'Peacock Teal', '#1D6870', 'active'),
(15, 'Gold', '#D4AF37', 'active');

-- Variant rows and starting stock must be created from the real catalog workflow.

-- Product gallery images for multi-angle PDP sliders
-- Product media associations are added by catalog management, not seeded here.

INSERT IGNORE INTO `_migrations` (`migration`, `applied_at`)
VALUES ('2026_09_16_000001_schema_sync_variants_sizes_and_content.sql', NOW());
