<?php
declare(strict_types=1);

/** Read-only CLI view of persisted scheduled-job registry state. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/SystemManager.php';

use DTBrand\Database;
use DTBrand\SystemManager;

$pdo = Database::getConnection();
if ($pdo === null || Database::isMockMode()) {
    fwrite(STDERR, "Cron registry unavailable: database connection is not active. No job status was inferred.\n");
    exit(2);
}

$manager = SystemManager::getInstance();
$jobs = $manager->getCronJobs();
if ($jobs === []) {
    fwrite(STDERR, "Cron registry is empty or could not be read. No job status was inferred.\n");
    exit(2);
}

echo "DT Brand's scheduled-job registry (read-only)\n";
echo "Automatic execution: unavailable; this monitor does not run jobs.\n\n";
foreach ($jobs as $job) {
    $enabled = !empty($job['is_active']) ? 'enabled' : 'paused';
    $lastRun = $job['last_run_at'] ?: 'no verified run';
    $status = $job['last_status'] ?: 'unknown';
    $runs = max(0, (int)($job['total_runs'] ?? 0));
    echo sprintf(
        "- %-32s | %-7s | schedule: %-16s | status: %-8s | runs: %d | last run: %s\n",
        (string)($job['job_code'] ?? 'unknown'),
        $enabled,
        (string)($job['schedule'] ?? 'unknown'),
        (string)$status,
        $runs,
        (string)$lastRun
    );
}
