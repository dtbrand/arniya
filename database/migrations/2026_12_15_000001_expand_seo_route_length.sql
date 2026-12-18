-- SEO route keys include query parameters for category and collection pages.
-- A 100-character column can reject otherwise valid managed collection slugs.
SET @seo_route_length = (
    SELECT CHARACTER_MAXIMUM_LENGTH
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'seo_metadata'
      AND COLUMN_NAME = 'page_route'
    LIMIT 1
);
SET @seo_route_sql = IF(
    @seo_route_length IS NOT NULL AND @seo_route_length < 191,
    'ALTER TABLE `seo_metadata` MODIFY COLUMN `page_route` VARCHAR(191) NOT NULL',
    'SELECT 1'
);
PREPARE seo_route_stmt FROM @seo_route_sql;
EXECUTE seo_route_stmt;
DEALLOCATE PREPARE seo_route_stmt;
