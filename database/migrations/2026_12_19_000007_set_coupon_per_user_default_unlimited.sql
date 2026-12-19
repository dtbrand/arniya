-- Align the database default with the coupon API and admin forms.
-- This changes only the column default; existing coupon limits remain untouched.
SET @coupon_per_user_default_sql = IF(
    EXISTS(
        SELECT 1
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'coupons'
          AND COLUMN_NAME = 'per_user_limit'
    ),
    'ALTER TABLE `coupons` ALTER COLUMN `per_user_limit` SET DEFAULT 0',
    'SELECT 1'
);
PREPARE coupon_per_user_default_stmt FROM @coupon_per_user_default_sql;
EXECUTE coupon_per_user_default_stmt;
DEALLOCATE PREPARE coupon_per_user_default_stmt;
