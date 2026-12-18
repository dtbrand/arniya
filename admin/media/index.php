<?php
/* Require the admin guard before handling media requests. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

/**
 * index.php - DT Brand's Admin Media Module
 * DT Brand's & Jai Hanuman Tex
 */
$page_title = "Media Asset Library";
$active_nav = "media";

$mediaDir = realpath(__DIR__ . '/../../assets/images');
$allowedExtensions = ['avif', 'gif', 'jpg', 'jpeg', 'mp4', 'png', 'svg', 'webp'];
$imageExtensions = ['avif', 'gif', 'jpg', 'jpeg', 'png', 'svg', 'webp'];
$filesList = [];
$totalBytes = 0;
$formatCounts = [];
$totalImageCount = 0;
$totalVideoCount = 0;
$mediaScanError = null;

if ($mediaDir !== false && is_dir($mediaDir)) {
    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($mediaDir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isLink()) continue;
            if (!$file->isFile()) continue;
            $extension = strtolower(pathinfo($file->getFilename(), PATHINFO_EXTENSION));
            if (!in_array($extension, $allowedExtensions, true)) continue;
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($mediaDir) + 1));
            $segments = array_map('rawurlencode', explode('/', $relative));
            $size = (int)$file->getSize();
            $totalBytes += $size;
            $formatCounts[$extension] = ($formatCounts[$extension] ?? 0) + 1;
            if (in_array($extension, $imageExtensions, true)) $totalImageCount++;
            if ($extension === 'mp4') $totalVideoCount++;
            $filesList[] = [
                'name' => $file->getFilename(),
                'relative' => $relative,
                'url' => '/assets/images/' . implode('/', $segments),
                'size' => $size,
                'ext' => strtoupper($extension),
                'is_image' => in_array($extension, $imageExtensions, true),
                'is_video' => $extension === 'mp4',
            ];
        }
    } catch (Throwable $e) {
        error_log('Media library scan incomplete: ' . $e->getMessage());
        $mediaScanError = 'Media files could not be scanned. Check the assets/images folder and file permissions, then reload.';
        $filesList = [];
        $totalBytes = 0;
        $formatCounts = [];
        $totalImageCount = 0;
        $totalVideoCount = 0;
    }
} else {
    $mediaScanError = 'The assets/images media folder is unavailable. Check the server folder configuration and reload.';
}

usort($filesList, static fn(array $a, array $b): int => $a['relative'] <=> $b['relative']);

$totalAssetsCount = count($filesList);
$storageFormatted = $mediaScanError !== null ? 'Unavailable' : ($totalBytes >= 1048576
    ? number_format($totalBytes / 1048576, 2) . ' MB'
    : number_format($totalBytes / 1024, 1) . ' KB');
$formatSummaryParts = [];
foreach ($formatCounts as $extension => $count) {
    $formatSummaryParts[] = strtoupper($extension) . ': ' . number_format($count);
}
$formatSummary = $mediaScanError !== null ? 'Unavailable' : ($formatSummaryParts ? implode(' · ', $formatSummaryParts) : 'No supported files');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Media Asset Library - DT Brand's Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?php echo time(); ?>">
</head>
<body>
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Media Asset Library</span>
                        <span class="adm-badge gold"><?= $mediaScanError !== null ? 'Unavailable' : number_format($totalAssetsCount) . ' Files' ?></span>
                    </h1>
                    <p class="adm-page-subtitle">Files and storage are scanned from the local assets/images directory, including its subfolders. CDN delivery and automatic image optimization are not measured here.</p>
                </div>
                <div class="adm-page-actions">
                    <a href="/admin" class="adm-btn-secondary dt-btn dt-btn-pale"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right:4px;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>Back to Main Console</a>
                </div>
            </div>

            <!-- KPI Metric Cards -->
            <div class="adm-kpi-grid">
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Total Assets</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $mediaScanError !== null ? 'Unavailable' : $totalAssetsCount . ' Files' ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up"><?= $mediaScanError !== null ? 'Counts unavailable' : number_format($totalImageCount) . ' images · ' . number_format($totalVideoCount) . ' videos' ?></span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Storage Used</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><line x1="22" y1="12" x2="2" y2="12"></line><path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"></path><line x1="6" y1="16" x2="6.01" y2="16"></line><line x1="10" y1="16" x2="10.01" y2="16"></line></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val"><?= $storageFormatted ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta up">Local file size total</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">CDN Status</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val">Unverified</div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta">Cache headers not checked</span>
                    </div>
                </div>
                
                <div class="adm-kpi-card">
                    <div class="adm-kpi-top">
                        <span class="adm-kpi-label">Format Distribution</span>
                        <div class="adm-kpi-icon-box">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><rect x="2" y="2" width="20" height="20" rx="2.18" ry="2.18"></rect><line x1="7" y1="2" x2="7" y2="22"></line><line x1="17" y1="2" x2="17" y2="22"></line><line x1="2" y1="12" x2="22" y2="12"></line><line x1="2" y1="7" x2="7" y2="7"></line><line x1="2" y1="17" x2="7" y2="17"></line><line x1="17" y1="17" x2="22" y2="17"></line><line x1="17" y1="7" x2="22" y2="7"></line></svg>
                        </div>
                    </div>
                    <div class="adm-kpi-val" style="font-size:0.95rem;word-break:break-word;"><?= htmlspecialchars($formatSummary, ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="adm-kpi-bottom">
                        <span class="adm-kpi-delta">Formats found in scanned files</span>
                    </div>
                </div>
            </div>

            <!-- Module Specific Interactive Content -->
            <div class="adm-card">
                <div class="adm-card-head">
                    <h3 class="adm-card-title"><span>Media Gallery &amp; Asset Library</span></h3>
                    <a href="/admin/media/upload.php" class="dt-btn dt-btn-gold" style="height:32px; font-size:12px; font-weight:800; display:inline-flex; align-items:center; gap:6px; text-decoration:none;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="17 8 12 3 7 8"></polyline><line x1="12" y1="3" x2="12" y2="15"></line></svg>
                        <span>Upload New Media</span>
                    </a>
                </div>
                <?php if ($mediaScanError !== null): ?>
                    <div role="alert" style="padding:20px; border:1px solid #F59E0B; border-radius:8px; background:#FFFBEB; color:#92400E; font-weight:700;">
                        <?= htmlspecialchars($mediaScanError, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php elseif (empty($filesList)): ?>
                    <div style="padding:24px;text-align:center;color:#64748B;">No supported image or video files were found in the scanned media directory.</div>
                <?php endif; ?>
                <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(160px, 1fr)); gap:14px;">
                    <?php foreach ($filesList as $f): ?>
                        <div style="border:1px solid #E5E1D7; border-radius:8px; overflow:hidden; background:#FAF8F4; text-align:center; transition:transform 0.15s ease;" onmouseenter="this.style.transform='translateY(-2px)'" onmouseleave="this.style.transform='translateY(0)'">
                            <?php if ($f['is_image']): ?>
                                <img src="<?= htmlspecialchars($f['url'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($f['name'], ENT_QUOTES, 'UTF-8') ?>" loading="lazy" onerror="this.src='/assets/images/no-image.svg';" style="width:100%; height:130px; object-fit:cover; border-bottom:1px solid #E5E1D7;">
                            <?php else: ?>
                                <div style="height:130px;display:flex;align-items:center;justify-content:center;color:#705114;background:#FAF5E8;border-bottom:1px solid #E5E1D7;font-weight:800;">MP4 video</div>
                            <?php endif; ?>
                            <div style="padding:8px 6px;">
                                <div style="font-size:0.72rem; font-weight:700; color:#181512; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="<?= htmlspecialchars($f['relative'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($f['relative'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="font-size:0.65rem; color:#64748b; margin-top:2px;"><?= number_format($f['size'] / 1024, 1) ?> KB · <?= htmlspecialchars($f['ext'], ENT_QUOTES, 'UTF-8') ?></div>
                                <div style="margin-top:6px; display:flex; gap:4px; justify-content:center;">
                                    <button type="button" class="adm-btn-secondary" style="padding:2px 6px; font-size:0.65rem;" onclick="navigator.clipboard.writeText(<?php echo htmlspecialchars(json_encode((string)($f['url'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>).then(function(){ if(window.showToast) window.showToast('Copied link to clipboard!'); }).catch(function(){ if(window.showToast) window.showToast('Clipboard access is unavailable.'); });">Copy URL</button>
                                    <a href="<?= htmlspecialchars($f['url'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="adm-btn-primary" style="padding:2px 6px; font-size:0.65rem; text-decoration:none;">View</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script>
function showToastSafe(m, type) { if (typeof window.showToast === "function") window.showToast(m, type); else console.warn(m); }
</script>
<script src="/admin/assets/js/admin.js?v=<?php echo time(); ?>"></script>
</body>
</html>
