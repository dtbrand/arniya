<?php
declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../scripts/build-deploy-folder.php');
$rootPhp = preg_match('/\$rootPhp\s*=\s*\[([\s\S]*?)\];/', $source, $rootPhpMatch) === 1
    ? $rootPhpMatch[1]
    : '';
$rootFiles = preg_match('/\$rootFiles\s*=\s*\[([\s\S]*?)\];/', $source, $rootFilesMatch) === 1
    ? $rootFilesMatch[1]
    : '';
$requiredRootPages = [
    'admin-reset-password.php', 'admin.php', 'adminlogin.php', 'cms-page.php', 'collection.php',
    'reset-password.php', 'sitemap.php', 'track.php',
];
$includesRequiredPages = $rootPhp !== '';
foreach ($requiredRootPages as $requiredRootPage) {
    $includesRequiredPages = $includesRequiredPages
        && preg_match('/[\'"]' . preg_quote($requiredRootPage, '/') . '[\'"]/', $rootPhp) === 1;
}
$requiredRootFiles = ['.user.ini', 'manifest.json', 'robots.txt'];
$includesRequiredFiles = $rootFiles !== '';
foreach ($requiredRootFiles as $requiredRootFile) {
    $includesRequiredFiles = $includesRequiredFiles
        && preg_match('/[\'"]' . preg_quote($requiredRootFile, '/') . '[\'"]/', $rootFiles) === 1;
}
$checks = [
    'Output path is confined to the project build directory' => str_contains($source, '$src . \'/build\'') && str_contains($source, 'realpath($buildRoot)') && str_contains($source, '$resolvedBuildRoot, $src . DIRECTORY_SEPARATOR'),
    'Existing output is refused without deleting or overwriting it' => str_contains($source, 'if (file_exists($dest))') && str_contains($source, 'Existing files were not changed') && !str_contains($source, 'RecursiveDirectoryIterator($dest'),
    'Hard-coded Windows desktop paths are removed' => !str_contains($source, 'C:/Users/sai/Desktop'),
    'Runtime storage, environment secrets, and uploads are excluded from copied content' => preg_match('/\$copyDirs\s*=\s*\[([\s\S]*?)\];/', $source, $copyDirs) === 1 && !str_contains($copyDirs[1], "'storage'") && str_contains($source, '$base === \'.env\'') && str_contains($source, 'assets/images/uploads/'),
    'Upload execution guard is restored in the empty runtime upload directory' => str_contains($source, 'assets/images/uploads/.htaccess') && str_contains($source, 'copy($uploadGuard, $p . \'/.htaccess\')'),
    'Deployment folder includes every root-level route and required web metadata file' => $includesRequiredPages && $includesRequiredFiles,
];

$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if (!$passed) $failed++;
}
echo 'Deploy folder builder checks: ' . (count($checks) - $failed) . ' passed, ' . $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
