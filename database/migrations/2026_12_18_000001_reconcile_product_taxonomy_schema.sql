-- Keep the product attribute API and the deployed taxonomy tables in sync.
-- Older installations may have the original enum without values_json, while
-- the previous API-created table used display labels and wider text columns.

SET @attr_values_json_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'product_attributes'
      AND COLUMN_NAME = 'values_json'
);
SET @attr_values_json_ddl = IF(
    @attr_values_json_exists = 0,
    'ALTER TABLE `product_attributes` ADD COLUMN `values_json` TEXT NULL AFTER `type`',
    'SELECT 1'
);
PREPARE attr_values_json_stmt FROM @attr_values_json_ddl;
EXECUTE attr_values_json_stmt;
DEALLOCATE PREPARE attr_values_json_stmt;

SET @brand_seo_title_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_brands' AND COLUMN_NAME = 'seo_title'
);
SET @brand_seo_title_ddl = IF(
    @brand_seo_title_exists = 0,
    'ALTER TABLE `product_brands` ADD COLUMN `seo_title` VARCHAR(255) NULL AFTER `logo_url`',
    'SELECT 1'
);
PREPARE brand_seo_title_stmt FROM @brand_seo_title_ddl;
EXECUTE brand_seo_title_stmt;
DEALLOCATE PREPARE brand_seo_title_stmt;

SET @brand_seo_description_exists = (
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'product_brands' AND COLUMN_NAME = 'seo_description'
);
SET @brand_seo_description_ddl = IF(
    @brand_seo_description_exists = 0,
    'ALTER TABLE `product_brands` ADD COLUMN `seo_description` VARCHAR(500) NULL AFTER `seo_title`',
    'SELECT 1'
);
PREPARE brand_seo_description_stmt FROM @brand_seo_description_ddl;
EXECUTE brand_seo_description_stmt;
DEALLOCATE PREPARE brand_seo_description_stmt;

-- The brand picker used to be disconnected from product storage. Preserve any
-- legacy text assignments when they match an existing house label.
SET @legacy_product_brand_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'products'
      AND COLUMN_NAME = 'brand'
);
SET @brand_backfill_sql = IF(
    @legacy_product_brand_exists > 0,
    'UPDATE `products` p INNER JOIN `product_brands` b ON LOWER(TRIM(p.`brand`)) = LOWER(TRIM(b.`name`)) SET p.`brand_id` = b.`id` WHERE p.`brand_id` IS NULL',
    'SELECT 1'
);
PREPARE brand_backfill_stmt FROM @brand_backfill_sql;
EXECUTE brand_backfill_stmt;
DEALLOCATE PREPARE brand_backfill_stmt;

UPDATE `product_attributes`
SET `type` = CASE LOWER(TRIM(`type`))
    WHEN 'color swatch / hex' THEN 'swatch'
    WHEN 'text badge / pill' THEN 'text'
    WHEN 'size specification' THEN 'size'
    WHEN 'dropdown menu' THEN 'select'
    WHEN 'text' THEN 'text'
    WHEN 'select' THEN 'select'
    WHEN 'color' THEN 'color'
    WHEN 'size' THEN 'size'
    WHEN 'swatch' THEN 'swatch'
    ELSE 'text'
END;

ALTER TABLE `product_attributes`
    MODIFY COLUMN `name` VARCHAR(150) NOT NULL,
    MODIFY COLUMN `slug` VARCHAR(150) NOT NULL,
    MODIFY COLUMN `type` ENUM('text','select','color','size','swatch') NOT NULL DEFAULT 'text';
