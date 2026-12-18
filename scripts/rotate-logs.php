<?php
/**
 * rotate-logs.php — Automated Log Rotation & Storage Management Utility
 * DT Brand's & Jai Hanuman Tex
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("Not found.\n");
}

$logDir = __DIR__ . '/../logs';
$maxAgeDays = 14;

if (is_link($logDir)) {
    fwrite(STDERR, "Log rotation refused: the logs directory is a symbolic link.\n");
    exit(2);
}

if (!is_dir($logDir)) {
    echo "No logs directory found to rotate.\n";
    exit(0);
}

echo "=== DT Brand's Log Rotation Engine ===\n";
echo "Retention Policy: {$maxAgeDays} Days\n";

$now = time();
$files = glob($logDir . '/*.log');
$deleted = 0;

foreach ($files as $file) {
    // Do not follow or rotate links, and treat failed metadata/deletion as an error.
    if (!is_link($file) && is_file($file)) {
        $mtime = filemtime($file);
        if ($mtime === false) {
            fwrite(STDERR, "Could not read log timestamp: " . basename($file) . "\n");
            continue;
        }
        $ageDays = ($now - $mtime) / (60 * 60 * 24);
        if ($ageDays > $maxAgeDays) {
            if (!unlink($file)) {
                fwrite(STDERR, "Could not delete expired log: " . basename($file) . "\n");
                continue;
            }
            echo "Deleted expired log: " . basename($file) . " (Age: " . round($ageDays, 1) . " days)\n";
            $deleted++;
        }
    }
}

echo "Log rotation completed. Expired logs removed: {$deleted}\n";
