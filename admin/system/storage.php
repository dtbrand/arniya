<?php
declare(strict_types=1);
/* Require the admin guard before handling system requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * admin/system/storage.php — Storage & File Upload Inspector
 * DT Brand's & Jai Hanuman Tex — Section 36
 */
require_once __DIR__ . '/../../src/SystemManager.php';
use DTBrand\SystemManager;

$sm      = SystemManager::getInstance();
$storage = $sm->getStorageInfo();

$active_nav    = 'system';
$active_subnav = 'storage';
$page_title    = 'Storage & Uploads — DT Brand\'s';

/* ── Format bytes helper ── */
if (!function_exists('fmtBytes')) {
    function fmtBytes(int $bytes): string {
        if ($bytes >= 1073741824) return round($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576)    return round($bytes / 1048576, 2)    . ' MB';
        if ($bytes >= 1024)       return round($bytes / 1024, 2)       . ' KB';
        return $bytes . ' B';
    }
}

/* ── Disk usage ── */
$docRoot  = $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__, 2);
$diskFree  = @disk_free_space($docRoot);
$diskTotal = @disk_total_space($docRoot);
$diskKnown = is_numeric($diskFree) && is_numeric($diskTotal) && (float)$diskTotal > 0;
$diskUsed  = $diskKnown ? (float)$diskTotal - (float)$diskFree : null;
$diskPct   = $diskKnown ? round(($diskUsed / (float)$diskTotal) * 100) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($page_title) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= time() ?>">
    <link rel="stylesheet" href="/admin/system/system.css?v=<?= time() ?>">
</head>
<body class="sys-root">
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <?php include __DIR__ . '/_availability_notice.php'; ?>

            <div class="adm-page-head" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:18px;">
                <div>
                    <h1 class="adm-page-title" style="display:flex;align-items:center;gap:8px;margin:0;">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        Storage &amp; Uploads
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0;color:#64748B;font-size:.82rem;">Disk usage, upload directory analysis, and PHP upload limits.</p>
                </div>
                <a href="/admin/system/" class="sys-btn-pale">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                    Suite
                </a>
            </div>

            <!-- Disk Usage Header -->
            <div class="sys-card" style="margin-bottom:16px;">
                <div class="sys-card-head">
                    <h3 class="sys-card-title">Disk Usage Overview</h3>
                    <span class="sys-health-badge <?= !$diskKnown ? 'warn' : ($diskPct >= 90 ? 'fail' : ($diskPct >= 70 ? 'warn' : 'pass')) ?>">
                        <?= $diskKnown ? $diskPct . '% Used' : 'Capacity unavailable' ?>
                    </span>
                </div>
                <div class="sys-card-body">
                    <div class="sys-storage-bar-wrap" style="height:12px;margin-bottom:10px;">
                        <?php if ($diskKnown): ?><div class="sys-storage-bar <?= $diskPct >= 90 ? 'danger' : ($diskPct >= 70 ? 'warn' : '') ?>" data-pct="<?= $diskPct ?>"></div><?php endif; ?>
                    </div>
                    <div style="display:flex;justify-content:space-between;font-size:12px;color:#64748B;font-weight:600;flex-wrap:wrap;gap:8px;">
                        <span>Used: <strong style="color:#111827;"><?= $diskKnown ? fmtBytes((int)$diskUsed) : 'Unavailable' ?></strong></span>
                        <span>Free: <strong style="color:#15803D;"><?= $diskKnown ? fmtBytes((int)$diskFree) : 'Unavailable' ?></strong></span>
                        <span>Total: <strong style="color:#111827;"><?= $diskKnown ? fmtBytes((int)$diskTotal) : 'Unavailable' ?></strong></span>
                    </div>
                </div>
            </div>

            <!-- Directory Breakdown -->
            <div class="sys-card" style="margin-bottom:16px;">
                <div class="sys-card-head">
                    <h3 class="sys-card-title">Upload Directory Analysis</h3>
                </div>
                <div class="sys-table-wrap">
                    <table class="sys-table">
                        <thead>
                            <tr>
                                <th>Directory</th>
                                <th>Path</th>
                                <th>File Count</th>
                                <th>Size</th>
                                <th>Writable</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $dirs = [
                            ['label' => 'Product Images',    'path' => 'assets/images/products'],
                            ['label' => 'Banner Images',     'path' => 'assets/images/banners'],
                            ['label' => 'Category Images',   'path' => 'assets/images/categories'],
                            ['label' => 'Media Uploads',     'path' => 'assets/uploads'],
                            ['label' => 'DB Backups',        'path' => 'backups'],
                            ['label' => 'Cache / Temp',      'path' => 'cache'],
                        ];
                        foreach ($dirs as $d):
                            $full = rtrim($docRoot, '/') . '/' . trim($d['path'], '/');
                            $exists   = is_dir($full);
                            $writable = $exists && is_writable($full);
                            $fileCount = 0;
                            $size = 0;
                            $scanComplete = true;
                            if ($exists) {
                                try {
                                    $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS));
                                    foreach ($rit as $f) {
                                        if (!$f->isFile()) continue;
                                        $fileSize = $f->getSize();
                                        if (!is_int($fileSize) || $fileSize < 0) throw new RuntimeException('File size unavailable.');
                                        $fileCount++;
                                        $size += $fileSize;
                                    }
                                } catch (Throwable $e) {
                                    $scanComplete = false;
                                }
                            }
                            $maxPct = $diskKnown ? round(($size / (float)$diskTotal) * 100, 2) : null;
                        ?>
                        <tr>
                            <td style="font-weight:700;color:#1F2937;"><?= htmlspecialchars($d['label']) ?></td>
                            <td class="mono" style="font-size:11px;color:#64748B;">/<?= htmlspecialchars($d['path']) ?></td>
                            <td><?= !$exists ? '—' : ($scanComplete ? number_format($fileCount) : 'Scan failed') ?></td>
                            <td>
                                <?= !$exists ? '—' : ($scanComplete ? htmlspecialchars(fmtBytes($size)) : 'Unavailable') ?>
                                <?php if ($exists && $scanComplete && $maxPct !== null && $maxPct > 0): ?>
                                <div style="margin-top:3px;width:80px;height:4px;background:#E2E8F0;border-radius:99px;overflow:hidden;">
                                    <div style="height:100%;width:<?= min(100, $maxPct) ?>%;background:#D4AF37;border-radius:99px;"></div>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!$exists): ?>
                                <span class="sys-health-badge" style="background:#F1F5F9;color:#64748B;">Missing</span>
                                <?php elseif ($writable): ?>
                                <span class="sys-health-badge pass">Writable</span>
                                <?php else: ?>
                                <span class="sys-health-badge fail">Read-Only</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Upload Config -->
            <div class="sys-card">
                <div class="sys-card-head">
                    <h3 class="sys-card-title">PHP Upload Configuration</h3>
                </div>
                <div class="sys-card-body">
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">
                        <?php
                        $uploadConfig = [
                            ['label'=>'upload_max_filesize',    'value'=>ini_get('upload_max_filesize') ?: 'Unknown', 'status'=>'info'],
                            ['label'=>'post_max_size',          'value'=>ini_get('post_max_size') ?: 'Unknown', 'status'=>'info'],
                            ['label'=>'max_file_uploads',       'value'=>ini_get('max_file_uploads') ?: 'Unknown', 'status'=>'info'],
                            ['label'=>'file_uploads',           'value'=>ini_get('file_uploads') ? 'On' : 'Off', 'status'=>(bool)ini_get('file_uploads') ? 'pass' : 'warn'],
                            ['label'=>'upload_tmp_dir',         'value'=>ini_get('upload_tmp_dir') ?: sys_get_temp_dir(), 'status'=>is_writable(ini_get('upload_tmp_dir') ?: sys_get_temp_dir()) ? 'pass' : 'warn'],
                            ['label'=>'max_execution_time',     'value'=>ini_get('max_execution_time') === '0' ? 'Unlimited' : ini_get('max_execution_time') . 's', 'status'=>((int)ini_get('max_execution_time') === 0 || (int)ini_get('max_execution_time') >= 30) ? 'pass' : 'warn'],
                        ];
                        foreach ($uploadConfig as $uc):
                        $ucStatus = $uc['status'];
                        $bg = $ucStatus === 'pass' ? '#DCFCE7' : ($ucStatus === 'warn' ? '#FEF3C7' : '#EFF6FF');
                        $cl = $ucStatus === 'pass' ? '#15803D' : ($ucStatus === 'warn' ? '#B45309' : '#1D4ED8');
                        $bd = $ucStatus === 'pass' ? '#BBF7D0' : ($ucStatus === 'warn' ? '#FDE68A' : '#BFDBFE');
                        ?>
                        <div style="padding:12px;background:<?= $bg ?>;border:1px solid <?= $bd ?>;border-radius:8px;">
                            <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:<?= $cl ?>;margin-bottom:3px;font-family:monospace;"><?= htmlspecialchars($uc['label']) ?></div>
                            <div style="font-size:13px;font-weight:800;color:#111827;font-family:monospace;"><?= htmlspecialchars($uc['value']) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= time() ?>"></script>
<script src="/admin/system/system.js?v=<?= time() ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.sys-storage-bar[data-pct]').forEach(bar => {
        const pct = parseFloat(bar.dataset.pct);
        bar.style.width = '0%';
        setTimeout(() => { bar.style.width = pct + '%'; }, 200);
    });
});
</script>
</body>
</html>
