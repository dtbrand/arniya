<?php
/**
 * scripts/build-deploy-zip.php — Build Production Deployment ZIP
 * DT Brand's & Jai Hanuman Tex
 * 
 * Creates a clean, production-ready ZIP package for Hostinger deployment.
 * Includes all source code, migrations, install.php, and assets.
 * Excludes dev files, tests, node_modules, vendor, backups, etc.
 * 
 * Usage: php scripts/build-deploy-zip.php
 * Output: build/deploy-zips/DT_Brand_Deploy_<unique>.zip (ignored by Git)
 */

declare(strict_types=1);

$basePath = realpath(dirname(__DIR__)) ?: dirname(__DIR__);
$buildRoot = $basePath . '/build';
if (!is_dir($buildRoot) && !mkdir($buildRoot, 0755, true) && !is_dir($buildRoot)) {
    fwrite(STDERR, "ERROR: Could not create the ignored project build directory.\n");
    exit(1);
}
$resolvedBuildRoot = realpath($buildRoot);
if ($resolvedBuildRoot === false || !str_starts_with($resolvedBuildRoot, $basePath . DIRECTORY_SEPARATOR)) {
    fwrite(STDERR, "ERROR: Build output directory must remain inside the project.\n");
    exit(1);
}
$zipDir = $resolvedBuildRoot . '/deploy-zips';
if (!is_dir($zipDir) && !mkdir($zipDir, 0755, true) && !is_dir($zipDir)) {
    fwrite(STDERR, "ERROR: Could not create the deployment ZIP output directory.\n");
    exit(1);
}
$timestamp = date('Ymd_His') . '_' . bin2hex(random_bytes(4));
$deployName = "DT_Brand_Deploy_{$timestamp}";
$zipPath = $zipDir . '/' . $deployName . '.zip';

echo "═══════════════════════════════════════════════════════════════\n";
echo " DT BRAND'S DEPLOYMENT ZIP BUILDER\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

echo "Source: {$basePath}\n";
echo "Output: {$zipPath}\n\n";

if (file_exists($zipPath)) {
    fwrite(STDERR, "ERROR: Unique output path already exists; no files were changed.\n");
    exit(1);
}

// ─── Initialize ZipArchive ───
if (!class_exists(ZipArchive::class)) {
    fwrite(STDERR, "ERROR: PHP ZipArchive extension is required to build this artifact.\n");
    exit(1);
}
$zip = new ZipArchive();
$zipOpenResult = $zip->open($zipPath, ZipArchive::CREATE);
if ($zipOpenResult !== true) {
    fwrite(STDERR, "ERROR: Could not create the deployment ZIP archive.\n");
    exit(1);
}

echo "Creating ZIP archive...\n";

// ─── Files/Directories to INCLUDE ───
$includeDirs = [
    'admin',
    'api',
    'assets',
    'config',
    'database',
    'includes',
    'src',
    'Shared',
    'storage',
    'public',
];

$rootFiles = [
    'about-us.php',
    'account.php',
    'admin-reset-password.php',
    'admin.php',
    'adminlogin.php',
    'cart.php',
    'checkout.php',
    'cms-page.php',
    'collection.php',
    'contact.php',
    'health.php',
    'index.php',
    'install.php',           // NEW: Production installer
    'logout.php',
    'manifest.json',
    'privacy.php',
    'product.php',
    'reset-password.php',
    'reseller.php',
    'retailer.php',
    'robots.txt',
    'shipping.php',
    'shop.php',
    'sitemap.php',
    'terms.php',
    'track.php',
    'wholesale.php',
    'wishlist.php',
    '.env.example',
    '.htaccess',
    '.user.ini',
    'README.md',
    'composer.json',
    'composer.lock',
];

// ─── Files/Directories to EXCLUDE ───
$excludeDirs = [
    'node_modules',
    'vendor',
    '.git',
    'backups',
    'scratch',
    'logs',
    'sessions',
    'rate-limits',
    'test-results',
    '.vscode',
    '.uix',
    '.agents',
    '.github',
];

$excludeFiles = [
    'README.md',           // dev docs inside subdirs
    'phpstan.neon',
    'phpunit.xml',
    'eslint.config.js',
    '.stylelintrc.json',
    '.prettierrc',
    '.prettierignore',
    '.hintrc',
    '.shellcheckrc',
    'commitlint.config.js',
    'release-please-config.json',
    'renovate.json',
    'lighthouserc.cjs',
    '.release-please-manifest.json',
    '.hadolint.yaml',
    '.browserslistrc',
    '.editorconfig',
    '.gitignore',
    'CSP_CONFIG.md',
    'DT_BRAND_MASTER_DESIGN_SYSTEM.md',
    'GEMINI.md',
    'MASTER_ARCHITECTURE_AUDIT.md',
    'DT_Brand_Deployment_*.zip',
    'image.png',
    'AGENTS.md',
    '.env',
];

$excludeExtensions = ['log', 'tmp', 'cache', 'bak', 'orig', 'map', 'sqlite', 'db'];

$count = 0;
$bytes = 0;
$skipped = 0;

// ─── Helper: Should skip file? ───
function shouldSkip(string $relPath, string $baseName): bool {
    global $excludeFiles, $excludeExtensions;
    
    // Check excluded files (exact match or wildcard)
    foreach ($excludeFiles as $pattern) {
        if ($pattern === $baseName) return true;
        if (str_ends_with($pattern, '*') && str_starts_with($baseName, rtrim($pattern, '*'))) return true;
        if (str_starts_with($pattern, '*') && str_ends_with($baseName, ltrim($pattern, '*'))) return true;
    }
    
    // Check excluded extensions
    $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
    if (in_array($ext, $excludeExtensions, true)) return true;
    
    return false;
}

// ─── Process directories ───
foreach ($includeDirs as $dir) {
    $from = $basePath . '/' . $dir;
    if (!is_dir($from)) {
        echo "  ⚠ Directory not found: {$dir}\n";
        continue;
    }
    
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    
    foreach ($it as $file) {
        /** @var SplFileInfo $file */
        if (!$file->isFile() || $file->isLink()) continue;
        
        $rel = $dir . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($from) + 1));
        $base = basename($rel);
        $parent = dirname($rel);
        
        // Skip dev docs inside module subfolders
        if ($base === 'README.md' && $parent !== $dir) continue;
        
        // Skip excluded directories
        $pathParts = explode('/', $rel);
        $skipDir = false;
        foreach ($pathParts as $part) {
            if (in_array($part, $excludeDirs, true)) {
                $skipDir = true;
                break;
            }
        }
        if ($skipDir) {
            $skipped++;
            continue;
        }
        
        if (shouldSkip($rel, $base)) {
            $skipped++;
            continue;
        }
        
        $target = $rel;
        if (!$zip->addFile($file->getPathname(), $target)) {
            $zip->close();
            @unlink($zipPath);
            fwrite(STDERR, "ERROR: Could not add deployment file: {$rel}\n");
            exit(1);
        }
        $count++;
        $bytes += $file->getSize();
    }
}

// ─── Root-level files ───
foreach ($rootFiles as $name) {
    $from = $basePath . '/' . $name;
    if (is_file($from)) {
        if (shouldSkip($name, $name)) {
            $skipped++;
            continue;
        }
        if (!$zip->addFile($from, $name)) {
            $zip->close();
            @unlink($zipPath);
            fwrite(STDERR, "ERROR: Could not add root deployment file: {$name}\n");
            exit(1);
        }
        $count++;
        $bytes += filesize($from);
    } else {
        echo "  ⚠ Root file not found: {$name}\n";
    }
}

// ─── Create writable runtime directories with .gitkeep ───
$writableDirs = [
    'storage/logs',
    'assets/images/uploads',
];
foreach ($writableDirs as $w) {
    $uploadGuardExists = $w === 'assets/images/uploads' && is_file($basePath . '/assets/images/uploads/.htaccess');
    if ((!$uploadGuardExists && !$zip->addEmptyDir($w)) || !$zip->addFromString($w . '/.gitkeep', '')) {
        $zip->close();
        @unlink($zipPath);
        fwrite(STDERR, "ERROR: Could not add writable runtime directory: {$w}\n");
        exit(1);
    }
    $count += 2;
}

// ─── Finalize ───
if (!$zip->close()) {
    @unlink($zipPath);
    fwrite(STDERR, "ERROR: ZIP archive could not be finalized; incomplete file removed.\n");
    exit(1);
}
if (!is_file($zipPath) || filesize($zipPath) <= 0) {
    @unlink($zipPath);
    fwrite(STDERR, "ERROR: ZIP output is empty or unavailable.\n");
    exit(1);
}

$sizeMB = round($bytes / 1048576, 2);

echo "\n═══════════════════════════════════════════════════════════════\n";
echo " BUILD COMPLETE\n";
echo "═══════════════════════════════════════════════════════════════\n";
echo "Files included: {$count}\n";
echo "Files skipped:  {$skipped}\n";
echo "Total size:     {$sizeMB} MB\n";
echo "Output:         {$zipPath}\n";
echo "═══════════════════════════════════════════════════════════════\n\n";

echo "DEPLOYMENT CHECKLIST:\n";
echo "  1. Upload {$deployName}.zip to Hostinger public_html\n";
echo "  2. Extract ZIP in public_html\n";
echo "  3. Ensure storage/ and assets/images/uploads/ are writable (755)\n";
echo "  4. Visit https://yourdomain.com/install.php\n";
echo "  5. Complete the 5-step installation wizard\n";
echo "  6. DELETE install.php after successful installation\n";
echo "  7. Configure SSL certificate\n";
echo "  8. Set up Razorpay/Cashfree webhooks\n";
echo "  9. Test all checkout flows\n";
echo "\n";
echo "ZIP READY FOR DEPLOYMENT ✓\n";
