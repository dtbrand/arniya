<?php
declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../scripts/package-artifact.php');
$checks = [
    'Artifact output is confined to the project dist directory' => str_contains($source, '$root . \'/dist\'') && str_contains($source, 'realpath($distDir)') && str_contains($source, '$resolvedDistDir, $root . DIRECTORY_SEPARATOR'),
    'Artifact filenames are unique and archives are never opened with overwrite' => str_contains($source, 'date(\'Ymd-His\')') && str_contains($source, 'bin2hex(random_bytes(4))') && !str_contains($source, 'ZipArchive::OVERWRITE'),
    'Runtime cron locks and local database files are excluded' => str_contains($source, "'storage/cron-locks'") && str_contains($source, "'sqlite'") && str_contains($source, "'db'"),
    'Symlink files are excluded from discovery and required-file fallback' => str_contains($source, '$file->isLink()') && str_contains($source, '!is_link($p)'),
    'ZIP add and finalize errors remove incomplete output and fail' => str_contains($source, '!$zip->addFile') && str_contains($source, '!$zip->close()') && str_contains($source, '@unlink($zipPath)'),
];

$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if (!$passed) $failed++;
}
echo 'Package artifact checks: ' . (count($checks) - $failed) . ' passed, ' . $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
