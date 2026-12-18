-- Keep the supported legacy `staff` role visible and configurable in the
-- admin role matrix. No permissions are seeded, so this role remains denied
-- every module until a Super Admin grants specific capabilities.
INSERT INTO `admin_roles` (`slug`, `name`, `description`, `is_system`) VALUES
('staff', 'Restricted Staff', 'Legacy-compatible staff role with no module access until permissions are assigned.', 1)
ON DUPLICATE KEY UPDATE
    `name` = VALUES(`name`),
    `description` = VALUES(`description`),
    `is_system` = VALUES(`is_system`);
