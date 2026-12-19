<?php
/**
 * scripts/package-artifact.php — Build the production ZIP
 * DT Brand's & Jai Hanuman Tex
 *
 * Produces a unique dist/dtbrand-production-YYYYMMDD-HHMMSS-<random>.zip containing the
 * deployable tree: application files, install.php, README, .env.example and
 * composer.lock (so `composer install --no-dev` rebuilds dependencies on the
 * server).
 *
 * Excluded: tests, scripts, node_modules, .git, .github, backups, scratch,
 * storage/logs contents, .env (secrets never travel), DT Brand/, DT Brand New/,
 * AI/ working notes, docs/.
 *
 * Packaging engine: 7z CLI when available, otherwise a PHP file manifest
 * consumed by PowerShell Compress-Archive (Windows dev boxes without the
 * zip extension).
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$distDir = $root . '/dist';
if (!is_dir($distDir)) {
    if (!mkdir($distDir, 0755, true) && !is_dir($distDir)) {
        fwrite(STDERR, "Cannot create dist output directory.\n");
        exit(1);
    }
}
$resolvedDistDir = realpath($distDir);
if ($resolvedDistDir === false || !str_starts_with($resolvedDistDir, $root . DIRECTORY_SEPARATOR)) {
    fwrite(STDERR, "Dist output must remain inside the project.\n");
    exit(1);
}
$distDir = $resolvedDistDir;

$stamp = date('Ymd-His') . '-' . bin2hex(random_bytes(4));
$zipPath = $distDir . "/dtbrand-production-{$stamp}.zip";

$excludeDirs = [
    '.git', '.github', '.uix', '.vscode', '.idea', '.antigravity', '.gemini', '.agents', '.codex',
    'node_modules', 'vendor', 'tests', 'scripts', 'backups', 'scratch',
    'dist', 'storage/logs', 'storage/cron-locks', 'storage/sessions', 'storage/rate-limits',
    'DT Brand', 'DT Brand New', 'AI', 'docs',
    '.phpunit.cache', '.phpunit-cache', 'build',
];
$excludeFiles = [
    '.env', 'composer.phar', 'phpstan.neon',
    'phpunit.xml', '.php-cs-fixer.cache',
    '.php-cs-fixer.php', 'commitlint.config.js', 'eslint.config.js',
    'lighthouserc.cjs', 'playwright.config.js', '.prettierignore',
    'renovate.json', 'release-please-config.json', '.release-please-manifest.json',
    '.prettierrc', '.stylelintrc.json', '.hadolint.yaml',
    '.hintrc', '.shellcheckrc', '.browserslistrc', '.editorconfig',
    'cspell.json', 'package.json', 'package-lock.json',
    'DT_BRAND_MASTER_DESIGN_SYSTEM.md', 'GEMINI.md',
    'MASTER_ARCHITECTURE_AUDIT.md', 'CONTRIBUTING.md',
    'image.png', 'audit-report.html',
];
$excludeExt = ['cache', 'log', 'tmp', 'sqlite', 'db', 'zip', 'pdf', 'md'];

$iter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    RecursiveIteratorIterator::LEAVES_ONLY
);

$files = [];
$totalBytes = 0;
foreach ($iter as $file) {
    /** @var SplFileInfo $file */
    if (!$file->isFile() || $file->isLink()) {
        continue;
    }
    $path = $file->getPathname();
    $rel = ltrim(str_replace('\\', '/', substr($path, strlen($root))), '/');

    $skip = false;
    foreach ($excludeDirs as $dir) {
        if (str_starts_with($rel, $dir . '/') || $rel === $dir) {
            $skip = true;
            break;
        }
    }
    if ($skip) {
        continue;
    }
    $base = basename($rel);
    if (in_array($base, $excludeFiles, true)) {
        continue;
    }
    $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
    if (in_array($ext, $excludeExt, true)) {
        continue;
    }

    $files[] = $path;
    $totalBytes += $file->getSize();
}

// Ensure the must-ship files are present even if a dotfile filter skipped
// them. Compare on realpath so mixed separators cannot dodge the check.
$mustShip = ['composer.lock', '.env.example', 'README.md', 'install.php', '.htaccess'];
$have = [];
foreach ($files as $f) {
    $have[str_replace('\\', '/', strtolower(realpath($f) ?: $f))] = true;
}
foreach ($mustShip as $must) {
    $p = $root . '/' . $must;
    $key = str_replace('\\', '/', strtolower(realpath($p) ?: $p));
    if (is_file($p) && !is_link($p) && !isset($have[$key])) {
        $files[] = $p;
        $have[$key] = true;
        $totalBytes += filesize($p);
    }
}

if (extension_loaded('zip')) {
    $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
        fwrite(STDERR, "Cannot create package archive.\n");
        exit(1);
    }
    foreach ($files as $path) {
        $rel = ltrim(str_replace('\\', '/', substr($path, strlen($root))), '/');
        if (!$zip->addFile($path, $rel)) {
            $zip->close();
            @unlink($zipPath);
            fwrite(STDERR, "Cannot add a required file to the package archive.\n");
            exit(1);
        }
    }
    if (!$zip->close()) {
        @unlink($zipPath);
        fwrite(STDERR, "Package archive could not be finalized; incomplete output removed.\n");
        exit(1);
    }
} elseif (shell_exec('where 7z 2>nul') !== null || is_executable('/c/Users/sai/scoop/shims/7z')) {
    // 7-Zip CLI: read the manifest as a list file. Absolute paths with -spf2
    // keep the drive-relative nesting stable.
    $manifest = $distDir . '/package-manifest-' . bin2hex(random_bytes(4)) . '.txt';
    file_put_contents($manifest, implode("\n", $files));
    $listArg = str_replace('/', '\\', $manifest);
    $zipArg = str_replace('/', '\\', $zipPath);
    $cmd = "7z a -tzip -y \"{$zipArg}\" @\"{$listArg}\" -spf2 2>&1";
    exec($cmd, $out, $ret);
    if ($ret !== 0 || !file_exists($zipPath)) {
        // Keep the manifest around for diagnosis, and show the tail.
        fwrite(STDERR, "7z packaging failed (exit {$ret}). Manifest kept at {$manifest}\n");
        fwrite(STDERR, implode("\n", array_slice($out, -15)) . "\n");
        exit(1);
    }
    unlink($manifest);
} else {
    // Fallback: hand the manifest to PowerShell Compress-Archive.
    $manifest = $distDir . '/package-manifest-' . bin2hex(random_bytes(4)) . '.txt';
    file_put_contents($manifest, implode("\n", array_map(
        static fn(string $p): string => str_replace('/', '\\', $p),
        $files
    )));
    $ps = "Get-Content -LiteralPath '{$manifest}' | Compress-Archive -DestinationPath '" .
          str_replace('/', '\\', $zipPath) . "' -Force";
    exec('powershell.exe -NoProfile -Command ' . escapeshellarg($ps), $out, $ret);
    unlink($manifest);
    if ($ret !== 0) {
        fwrite(STDERR, "PowerShell Compress-Archive failed (exit {$ret})\n");
        exit(1);
    }
}

if (!is_file($zipPath) || filesize($zipPath) <= 0) {
    @unlink($zipPath);
    fwrite(STDERR, "Package output is empty or unavailable.\n");
    exit(1);
}

// CI installs ext-zip, so verify the finished artifact before it can be
// uploaded. Portable fallback packagers still apply the same manifest filters.
if (class_exists(ZipArchive::class)) {
    $verifyZip = new ZipArchive();
    if ($verifyZip->open($zipPath) !== true) {
        @unlink($zipPath);
        fwrite(STDERR, "Package archive could not be reopened for verification.\n");
        exit(1);
    }

    $archiveNames = [];
    for ($i = 0; $i < $verifyZip->numFiles; $i++) {
        $name = $verifyZip->getNameIndex($i);
        if (is_string($name)) $archiveNames[] = str_replace('\\', '/', $name);
    }
    $verifyZip->close();

    $requiredArchiveFiles = ['.htaccess', '.env.example', 'README.md', 'composer.lock', 'install.php'];
    $missingRequired = array_values(array_diff($requiredArchiveFiles, $archiveNames));
    $leakedFiles = array_values(array_filter($archiveNames, static function (string $name): bool {
        $lower = strtolower($name);
        $extension = strtolower(pathinfo($lower, PATHINFO_EXTENSION));
        return in_array($extension, ['zip', 'pdf'], true)
            || basename($lower) === 'audit-report.html'
            || basename($lower) === '.env';
    }));
    if ($missingRequired || $leakedFiles) {
        @unlink($zipPath);
        fwrite(STDERR, "Package manifest verification failed. Missing required files: " . implode(', ', $missingRequired) . ". Excluded files found: " . implode(', ', $leakedFiles) . ".\n");
        exit(1);
    }
}

printf(
    "Packaged %d files (%.2f MB source) into %s (%.2f MB)\n",
    count($files),
    $totalBytes / 1048576,
    $zipPath,
    filesize($zipPath) / 1048576
);
