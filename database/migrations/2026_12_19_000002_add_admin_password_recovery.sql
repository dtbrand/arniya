-- Store only a SHA-256 digest for one-time admin recovery links.
-- The columns are nullable so existing administrators are unaffected.
SET @x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='reset_token');
SET @s = IF(@x=0, 'ALTER TABLE `users` ADD COLUMN `reset_token` VARCHAR(100) DEFAULT NULL', 'SELECT 1');
PREPARE _st FROM @s; EXECUTE _st; DEALLOCATE PREPARE _st;

SET @x = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='users' AND COLUMN_NAME='reset_expires');
SET @s = IF(@x=0, 'ALTER TABLE `users` ADD COLUMN `reset_expires` TIMESTAMP NULL DEFAULT NULL', 'SELECT 1');
PREPARE _st FROM @s; EXECUTE _st; DEALLOCATE PREPARE _st;
