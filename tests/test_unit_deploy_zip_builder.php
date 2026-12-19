<?php
declare(strict_types=1);

$source = (string)file_get_contents(__DIR__ . '/../scripts/build-deploy-zip.php');
$rootFiles = preg_match('/\$rootFiles\s*=\s*\[([\s\S]*?)\];/', $source, $rootFilesMatch) === 1
    ? $rootFilesMatch[1]
    : '';
$requiredPublicFiles = [
    'admin-reset-password.php', 'admin.php', 'adminlogin.php', 'cms-page.php', 'collection.php',
    'manifest.json', 'reset-password.php', 'robots.txt', 'sitemap.php', 'track.php', '.user.ini',
];
$includesRequiredRoutes = $rootFiles !== '';
foreach ($requiredPublicFiles as $requiredPublicFile) {
    $includesRequiredRoutes = $includesRequiredRoutes
        && preg_match('/[\'"]' . preg_quote($requiredPublicFile, '/') . '[\'"]/', $rootFiles) === 1;
}
$checks = [
    'ZIP output stays in the project build directory' => str_contains($source, '$basePath . \'/build\'') && str_contains($source, 'realpath($buildRoot)'),
    'Output names are unique and existing files are never overwritten' => str_contains($source, 'bin2hex(random_bytes(4))') && str_contains($source, 'ZipArchive::CREATE)') && !str_contains($source, 'ZipArchive::OVERWRITE') && !str_contains($source, 'Cleanup any existing ZIP'),
    'Hard-coded Windows output path is removed' => !str_contains($source, 'C:/Users/sai/Desktop'),
    'Environment and local database files are excluded' => str_contains($source, "'.env'") && str_contains($source, "'sqlite'") && str_contains($source, "'db'") ,
    'Runtime session and rate-limit state are excluded from the production ZIP' => str_contains($source, "'sessions'") && str_contains($source, "'rate-limits'"),
    'Production ZIP includes every root-level route and required web metadata file' => $includesRequiredRoutes,
    'Symlinks and archive write/finalization errors fail closed' => str_contains($source, '$file->isLink()') && str_contains($source, '!$zip->addFile') && str_contains($source, '!$zip->close()'),
];

$failed = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? '[PASS] ' : '[FAIL] ') . $name . "\n";
    if (!$passed) $failed++;
}
echo 'Deploy ZIP builder checks: ' . (count($checks) - $failed) . ' passed, ' . $failed . " failed.\n";
exit($failed === 0 ? 0 : 1);
