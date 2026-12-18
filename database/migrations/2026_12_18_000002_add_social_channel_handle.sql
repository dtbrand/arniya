-- The social channel admin editor stores a handle for operator clarity.
-- Older installs created social_channels without this field; add it safely.
SET @social_handle_exists = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'social_channels'
      AND COLUMN_NAME = 'handle'
);
SET @social_handle_ddl = IF(
    @social_handle_exists = 0,
    'ALTER TABLE `social_channels` ADD COLUMN `handle` VARCHAR(100) NULL AFTER `display_name`',
    'SELECT 1'
);
PREPARE social_handle_stmt FROM @social_handle_ddl;
EXECUTE social_handle_stmt;
DEALLOCATE PREPARE social_handle_stmt;
