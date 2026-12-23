<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/CronSchedule.php';

use DTBrand\CronSchedule;

$cases = [
    ['every minute', '* * * * *', '2026-12-13 10:31:00', true],
    ['step schedule match', '*/5 * * * *', '2026-12-13 10:30:00', true],
    ['step schedule miss', '*/5 * * * *', '2026-12-13 10:31:00', false],
    ['weekday and hour match', '0 10 * * 1-5', '2026-12-14 10:00:00', true],
    ['weekday and hour miss', '0 10 * * 1-5', '2026-12-13 10:00:00', false],
    ['Sunday seven alias', '0 3 * * 7', '2026-12-13 03:00:00', true],
    ['day of month and weekday use cron OR rule', '0 3 13 * 1', '2026-12-13 03:00:00', true],
];

$failed = 0;
foreach ($cases as [$label, $expression, $datetime, $expected]) {
    $actual = CronSchedule::isDue($expression, new DateTimeImmutable($datetime));
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: {$label}\n");
        $failed++;
    }
}

if (!CronSchedule::isValid('*/5 0-23 * * 0,7') || CronSchedule::isValid('61 * * * *') || CronSchedule::isValid('0 0 * *')) {
    fwrite(STDERR, "FAIL: cron expression validation\n");
    $failed++;
}

$orderManager = (string)file_get_contents(__DIR__ . '/../src/OrderManager.php');
$systemManager = (string)file_get_contents(__DIR__ . '/../src/SystemManager.php');
$runner = (string)file_get_contents(__DIR__ . '/../scripts/run-scheduled-jobs.php');
$cronAdmin = (string)file_get_contents(__DIR__ . '/../admin/system/cron.php');
$cronApi = (string)file_get_contents(__DIR__ . '/../api/system.php');
$systemJs = (string)file_get_contents(__DIR__ . '/../admin/system/system.js');
$logRotator = (string)file_get_contents(__DIR__ . '/../scripts/rotate-logs.php');
$cleanupChecks = [
    str_contains($orderManager, 'public static function cancelStalePendingOrders(int $olderThanHours = 24, int $limit = 100)'),
    str_contains($orderManager, "LOWER(COALESCE(payment_status, 'pending')) IN ('pending', 'unpaid')"),
    str_contains($orderManager, "LOWER(COALESCE(payment_method, '')) NOT IN ('cod', 'cash_on_delivery')"),
    str_contains($orderManager, 'review_payment.utr_reference IS NOT NULL') && str_contains($orderManager, "LOWER(COALESCE(review_payment.status, '')) IN ('pending', 'authorized')"),
    str_contains($orderManager, "AND NOT {\$hasSubmittedUtr}") && str_contains($orderManager, "'review_held' => \$reviewHeld"),
    str_contains($orderManager, "<> 'cancelled'"),
    str_contains($orderManager, "'cancelled',\n                null,\n                null,\n                'System/TimeoutCleanup'"),
    str_contains($orderManager, 'This unpaid order was cancelled after its payment window expired. Start checkout again'),
    str_contains($systemManager, 'OrderManager::cancelStalePendingOrders(24, 100)'),
    str_contains($systemManager, "\$result['review_held']") && str_contains($systemManager, 'with submitted UTR held for admin review'),
    str_contains($systemManager, "EXECUTABLE_CRON_JOBS = ['order_timeout_cleanup', 'backup_hourly_snapshot']"),
    str_contains($runner, 'SystemManager::cronJobHasHandler($jobCode)'),
    str_contains($cronAdmin, 'SystemManager::cronJobHasHandler($jobCode)'),
    str_contains($cronAdmin, '$canManageCron && $hasHandler') && str_contains($cronAdmin, 'Schedule unavailable'),
    str_contains($systemManager, '!self::cronJobHasHandler($job)'),
    str_contains($cronApi, 'unsupported_cron_job') && str_contains($cronApi, 'SystemManager::cronJobHasHandler($job)'),
    str_contains($cronAdmin, 'No handler'),
    str_contains($cronAdmin, '$lastStatus === \'success\' && !empty($lastRun)'),
    str_contains($systemManager, '$unsupportedCrons = count(array_filter($cronJobs'),
    str_contains($systemManager, 'has_handler'),
    str_contains($systemManager, 'implemented job(s) have a failed last status'),
    str_contains($systemManager, 'Cron job handler failed unexpectedly.'),
    str_contains($systemManager, "finally {\n            @flock(\$lockHandle, LOCK_UN);"),
    str_contains($systemManager, 'runCronJob(string $jobCode, ?int $adminId = null, ?string $scheduledMinute = null)'),
    str_contains($systemManager, "AND (`last_run_at` IS NULL OR `last_run_at` < ?)") ,
    str_contains($runner, "runCronJob(\$jobCode, null, \$now->format('Y-m-d H:i'))"),
    str_contains($runner, "already claimed this minute"),
    str_contains($runner, 'already recorded this minute'),
    str_contains($runner, "(`last_run_at` IS NULL OR `last_run_at` < ?)") ,
    str_contains($logRotator, "if (PHP_SAPI !== 'cli')"),
    str_contains($logRotator, 'is_link($logDir)'),
    str_contains($logRotator, '!is_link($file)'),
    str_contains($cronAdmin, '$canManageCron = $sessionRole === \'super_admin\''),
    str_contains($cronAdmin, 'class="sys-cron-editor" hidden'),
    str_contains($cronAdmin, 'action: \'cron_save\', job, schedule'),
    str_contains($cronAdmin, 'checkbox.checked = !enabled'),
    str_contains($cronAdmin, 'onclick="sysCronEdit(this)"'),
    str_contains($cronAdmin, 'input.value = input.defaultValue'),
    str_contains($cronAdmin, 'onchange="sysCronToggle(<?= $jobCodeJs ?>, this.checked, this)"'),
    str_contains($cronAdmin, "!\$hasHandler && !\$enabled") && str_contains($cronAdmin, 'No executable handler is available, so this job cannot be enabled.'),
    str_contains($systemManager, 'if ($isActive && !self::cronJobHasHandler($jobCode))') && str_contains($systemManager, 'cannot be enabled.'),
    str_contains($cronApi, '$result = $sm->toggleCronJob($job, $enabled, $adminId)') && str_contains($cronApi, "'message' => \$result['message']"),
    str_contains($cronAdmin, "'onclick=\"sysCronRun(' . \$jobCodeJs . ', this)\"'"),
    str_contains($systemJs, 'window.setTimeout(() => window.location.reload(), 1400)'),
    str_contains($cronApi, "if (!\\DTBrand\\CronSchedule::isValid(\$schedule))"),
    str_contains($cronApi, "'error' => 'invalid_schedule'"),
    str_contains($systemManager, 'public function saveCronSchedule(string $job, string $schedule'),
    str_contains($runner, "CronSchedule::isDue(\$schedule, \$now)"),
];
if (in_array(false, $cleanupChecks, true)) {
    fwrite(STDERR, "FAIL: cron cleanup wiring/security assertions at indexes: " . implode(',', array_keys($cleanupChecks, false, true)) . "\n");
    $failed++;
}

$nextRunCases = [
    ['2026-12-13 10:31:20', '0 10 * * *', '2026-12-14 10:00:00'],
    ['2026-12-13 10:31:00', '*/5 * * * *', '2026-12-13 10:35:00'],
    ['2026-12-13 10:30:00', '* * * * *', '2026-12-13 10:31:00'],
];
foreach ($nextRunCases as [$from, $expression, $expected]) {
    $actual = CronSchedule::nextRunAt($expression, new DateTimeImmutable($from));
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: next-run calculation for {$expression}; got " . ($actual ?? 'null') . "\n");
        $failed++;
    }
}

if ($failed > 0) exit(1);
echo 'Cron schedule tests passed: ' . (count($cases) + 1 + count($nextRunCases) + count($cleanupChecks)) . " assertions.\n";
