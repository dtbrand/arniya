<?php
/**
 * scripts/build-deploy-folder.php — Build the "DT Brand New" deployable folder
 * DT Brand's & Jai Hanuman Tex
 *
 * Assembles a clean production tree (no environment secrets, runtime uploads,
 * scratch, tests, node_modules/vendor, or legacy backups/docs) under the
 * ignored project build/ directory. DEPLOY_BUILD_DIR may select a simple
 * child folder name. Existing output is never wiped or overwritten.
 */

declare(strict_types=1);

$src = realpath(dirname(__DIR__)) ?: dirname(__DIR__);
$buildRoot = $src . '/build';
if (!is_dir($buildRoot) && !mkdir($buildRoot, 0755, true) && !is_dir($buildRoot)) {
    fwrite(STDERR, "ERROR: Could not create the ignored project build directory.\n");
    exit(1);
}
$resolvedBuildRoot = realpath($buildRoot);
if ($resolvedBuildRoot === false || !str_starts_with($resolvedBuildRoot, $src . DIRECTORY_SEPARATOR)) {
    fwrite(STDERR, "ERROR: Build output directory must remain inside the project.\n");
    exit(1);
}
$buildRoot = $resolvedBuildRoot;

$requestedDest = trim((string)($argv[1] ?? getenv('DEPLOY_BUILD_DIR') ?: ''));
if ($requestedDest === '') {
    $requestedDest = 'DT Brand New-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
}
$requestedDest = str_replace('\\', '/', $requestedDest);
if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 _.-]{0,100}$/D', $requestedDest) !== 1
    || $requestedDest === '.' || $requestedDest === '..') {
    fwrite(STDERR, "ERROR: Output name must be a simple folder name inside the project build directory.\n");
    exit(1);
}
$dest = $buildRoot . '/' . $requestedDest;
if (file_exists($dest)) {
    fwrite(STDERR, "ERROR: Output already exists; choose a new folder name. Existing files were not changed.\n");
    exit(1);
}
if (!mkdir($dest, 0755, true)) {
    fwrite(STDERR, "ERROR: Could not create the deployment output folder.\n");
    exit(1);
}

// ── What ships ──
$copyDirs = [
    'admin', 'api', 'assets', 'config', 'database',
    'includes', 'src', 'Shared', 'public',
];
$rootPhp = [
    'about-us.php', 'account.php', 'admin-reset-password.php', 'admin.php', 'adminlogin.php',
    'cart.php', 'checkout.php', 'contact.php', 'health.php',
    'cms-page.php', 'collection.php', 'index.php', 'install.php', 'logout.php',
    'privacy.php', 'product.php', 'reset-password.php', 'reseller.php', 'retailer.php',
    'shipping.php', 'shop.php', 'sitemap.php', 'terms.php', 'track.php',
    'wholesale.php', 'wishlist.php',
];
$rootFiles = [
    '.env.example', '.htaccess', '.user.ini', 'manifest.json', 'robots.txt',
    'README.md', 'composer.json', 'composer.lock',
];
$skipBasenames = [
    '.htaccess', // handled separately where meaningful (assets/images/uploads guard is created at runtime)
];

$count = 0;
$bytes = 0;

// Directories, recursively, minus dev junk inside them.
$skipDirNames = ['node_modules', '.git', 'backups', 'scratch', 'logs'];
$skipFileInDir = ['README.md']; // dev docs inside admin/* subfolders

foreach ($copyDirs as $dir) {
    $from = $src . '/' . $dir;
    if (!is_dir($from)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $file) {
        /** @var SplFileInfo $file */
        if (!$file->isFile() || $file->isLink()) {
            continue;
        }
        $rel  = $dir . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($from) + 1));
        $base = basename($rel);
        $parent = dirname($rel);
        if ($base === '.env' || $base === '.DS_Store' || str_starts_with($rel, 'assets/images/uploads/')) {
            continue; // runtime uploads and environment files stay outside deployment artifacts
        }
        $pathParts = explode('/', $rel);
        if (array_intersect($pathParts, $skipDirNames) !== []) {
            continue;
        }
        if (in_array($base, $skipFileInDir, true) && $parent !== $dir) {
            continue; // drop dev READMEs inside module subfolders
        }
        $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
        if (in_array($ext, ['log', 'tmp', 'cache', 'sqlite', 'db'], true)) {
            continue;
        }
        $target = $dest . '/' . $rel;
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0775, true);
        }
        if (!copy($file->getPathname(), $target)) {
            fwrite(STDERR, "ERROR: Could not copy deployment file: {$rel}\n");
            exit(1);
        }
        $count++;
        $bytes += $file->getSize();
    }
}

// Root-level pages and files.
foreach (array_merge($rootPhp, $rootFiles) as $name) {
    $from = $src . '/' . $name;
    if (is_file($from) && $name !== '.env') {
        if (!copy($from, $dest . '/' . $name)) {
            fwrite(STDERR, "ERROR: Could not copy root deployment file: {$name}\n");
            exit(1);
        }
        $count++;
        $bytes += filesize($from);
    }
}

// Writable runtime dirs the app expects.
foreach ([ 'storage/logs', 'assets/images/uploads' ] as $w) {
    $p = $dest . '/' . $w;
    if (!is_dir($p)) {
        mkdir($p, 0775, true);
    }
    // Keep runtime folders empty while retaining their access-control rules.
    if (file_put_contents($p . '/.gitkeep', '') === false) {
        fwrite(STDERR, "ERROR: Could not create runtime folder marker: {$w}\n");
        exit(1);
    }
    if ($w === 'assets/images/uploads') {
        $uploadGuard = $src . '/assets/images/uploads/.htaccess';
        if (is_file($uploadGuard) && !copy($uploadGuard, $p . '/.htaccess')) {
            fwrite(STDERR, "ERROR: Could not copy upload execution guard.\n");
            exit(1);
        }
    }
    $count++;
}

printf(
    "Built %s — %d files, %.2f MB\n",
    $dest,
    $count,
    $bytes / 1048576
);
