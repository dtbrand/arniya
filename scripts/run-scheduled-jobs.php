<?php
declare(strict_types=1);

/** Execute due jobs that have an implemented handler. CLI only; invoke once per minute. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/CronSchedule.php';
require_once __DIR__ . '/../src/SystemManager.php';

use DTBrand\CronSchedule;
use DTBrand\Database;
use DTBrand\SystemManager;

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    fwrite(STDERR, "Scheduler stopped: persistent database connection is unavailable.\n");
    exit(2);
}

$manager = SystemManager::getInstance();
$jobs = $manager->getCronJobs();
if ($jobs === []) {
    fwrite(STDERR, "Scheduler stopped: no registered jobs could be read.\n");
    exit(2);
}

$now = new DateTimeImmutable('now');
$hasFailure = false;
$hasUnsupported = false;
$dueCount = 0;
foreach ($jobs as $job) {
    if (empty($job['is_active'])) continue;

    $jobCode = (string)($job['job_code'] ?? '');
    $schedule = (string)($job['schedule'] ?? '');
    if (!CronSchedule::isValid($schedule)) {
        fwrite(STDERR, "Invalid schedule for {$jobCode}; skipped.\n");
        $hasFailure = true;
        continue;
    }
    try {
        $nextRun = CronSchedule::nextRunAt($schedule, $now);
        $saveNextRun = $pdo->prepare('UPDATE `cron_jobs` SET `next_run_at` = ? WHERE `job_code` = ?');
        $saveNextRun->execute([$nextRun, $jobCode]);
    } catch (Throwable $e) {
        fwrite(STDERR, "Could not update next-run time for {$jobCode}.\n");
        $hasFailure = true;
    }
    if (!CronSchedule::isDue($schedule, $now)) continue;
    $dueCount++;

    if (!SystemManager::cronJobHasHandler($jobCode)) {
        $unsupportedMessage = 'No executable handler is implemented for this scheduled job.';
        try {
            $recordSkipped = $pdo->prepare(
                "UPDATE `cron_jobs`
                 SET `last_run_at` = ?, `last_status` = 'error', `last_error` = ?,
                     `last_duration_ms` = 0, `total_runs` = `total_runs` + 1
                 WHERE `job_code` = ? AND `is_active` = 1 AND (`last_run_at` IS NULL OR `last_run_at` < ?)"
            );
            $minute = $now->format('Y-m-d H:i:00');
            $recordSkipped->execute([$minute, $unsupportedMessage, $jobCode, $minute]);
            if ($recordSkipped->rowCount() !== 1) {
                fwrite(STDOUT, "{$jobCode}: skipped; already recorded this minute.\n");
                continue;
            }
        } catch (Throwable $e) {
            fwrite(STDERR, "Could not record unsupported due job {$jobCode}.\n");
            $hasFailure = true;
        }
        fwrite(STDERR, "Due job {$jobCode} was skipped: {$unsupportedMessage}\n");
        $hasUnsupported = true;
        continue;
    }

    $result = $manager->runCronJob($jobCode, null, $now->format('Y-m-d H:i'));
    if (($result['status'] ?? '') === 'already_ran') {
        fwrite(STDOUT, "{$jobCode}: skipped; already claimed this minute.\n");
        continue;
    }
    $label = !empty($result['success']) ? 'completed' : 'failed';
    fwrite(!empty($result['success']) ? STDOUT : STDERR, "{$jobCode}: {$label}. " . ($result['message'] ?? '') . "\n");
    if (empty($result['success'])) $hasFailure = true;
}

if ($dueCount === 0) {
    echo "No active jobs are due at " . $now->format(DateTimeInterface::ATOM) . ".\n";
}
if ($hasFailure) exit(1);
if ($hasUnsupported) exit(3);
exit(0);
