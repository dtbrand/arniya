<?php
declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../scripts/build-deploy-folder.php');
$checks = [
    'Output path is confined to the project build directory' => str_contains($source, '$src . \'/build\'') && str_contains($source, 'realpath($buildRoot)') && str_contains($source, '$resolvedBuildRoot, $src . DIRECTORY_SEPARATOR'),
    'Existing output is refused without deleting or overwriting it' => str_contains($source, 'if (file_exists($dest))') && str_contains($source, 'Existing files were not changed') && !str_contains($source, 'RecursiveDirectoryIterator($dest'),
    'Hard-coded Windows desktop paths are removed' => !str_contains($source, 'C:/Users/sai/Desktop'),
    'Runtime storage, environment secrets, and uploads are excluded from copied content' => preg_match('/\$copyDirs\s*=\s*\[([\s\S]*?)\];/', $source, $copyDirs) === 1 && !str_contains($copyDirs[1], "'storage'") && str_contains($source, '$base === \'.env\'') && str_contains($source, 'assets/images/uploads/'),
    'Upload execution guard is restored in the empty runtime upload directory' => str_contains($source, 'assets/images/uploads/.htaccess') && str_contains($source, 'copy($uploadGuard, $p . \'/.htaccess\')'),
];

$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if (!$passed) $failed++;
}
echo 'Deploy folder builder checks: ' . (count($checks) - $failed) . ' passed, ' . $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
