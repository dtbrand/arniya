-- Store a minimal, bounded history of system health snapshots. The JSON holds
-- only pillar names, statuses, and measured latency; it excludes raw values,
-- error messages, host details, request metadata, and credentials.
CREATE TABLE IF NOT EXISTS `system_health_history` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `overall_status` VARCHAR(16) NOT NULL,
    `pillars_json` JSON NOT NULL,
    `checked_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_system_health_history_checked_at` (`checked_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
