-- Add read access to review moderation history for the Admin role.
-- This is safe to rerun and leaves all existing custom role assignments intact.
INSERT INTO `admin_role_permissions` (`role_slug`, `module`, `action`)
SELECT 'admin', 'reviews', 'view_logs'
WHERE NOT EXISTS (
    SELECT 1
    FROM `admin_role_permissions`
    WHERE `role_slug` = 'admin'
      AND `module` = 'reviews'
      AND `action` = 'view_logs'
);
