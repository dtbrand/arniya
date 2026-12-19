-- Give the standard Admin role the dedicated audited adjustment capability.
-- Super Admin remains unrestricted; Manager and support role grants are untouched.
INSERT INTO `admin_role_permissions` (`role_slug`, `module`, `action`)
SELECT 'admin', 'customers', 'adjust_balance'
WHERE NOT EXISTS (
    SELECT 1
    FROM `admin_role_permissions`
    WHERE `role_slug` = 'admin'
      AND `module` = 'customers'
      AND `action` = 'adjust_balance'
);
