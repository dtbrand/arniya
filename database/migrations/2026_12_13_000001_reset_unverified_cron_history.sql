-- Clear success counters inserted by the original cron registry seed.
-- A job with no last_run_at has no verifiable execution evidence.
UPDATE `cron_jobs`
SET `last_status` = 'idle', `total_runs` = 0, `last_duration_ms` = 0
WHERE `last_run_at` IS NULL
  AND `last_status` IN ('success', 'idle')
  AND `total_runs` > 0;
