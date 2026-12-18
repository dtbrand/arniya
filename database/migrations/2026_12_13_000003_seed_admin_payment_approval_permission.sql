-- Allow the standard Admin role to approve manually verified payment records.
-- Super Admin continues to have unrestricted access; other role assignments remain unchanged.
INSERT INTO `admin_role_permissions` (`role_slug`, `module`, `action`)
SELECT 'admin', 'payments', 'approve'
WHERE NOT EXISTS (
    SELECT 1
    FROM `admin_role_permissions`
    WHERE `role_slug` = 'admin'
      AND `module` = 'payments'
      AND `action` = 'approve'
);
