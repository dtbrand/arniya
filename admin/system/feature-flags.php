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
 * admin/system/feature-flags.php — Feature Flag Governance Centre
 * DT Brand's & Jai Hanuman Tex — Section 36
 */
require_once __DIR__ . '/../../src/SystemManager.php';
use DTBrand\SystemManager;

$sm    = SystemManager::getInstance();
$csrf  = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(16));
$_SESSION['csrf_token'] = $csrf;

$flagReadResult = $sm->getFeatureFlagsReadResult();
$flags = $flagReadResult['flags'];
$flagReadStatus = $flagReadResult['status'];
$flagEmptyTitle = match ($flagReadStatus) {
    'database' => 'No Feature Flag Records Found',
    'query_error' => 'Feature Flag Registry Could Not Be Read',
    'demo' => 'Feature Flag Registry Unavailable in Demo Mode',
    default => 'Feature Flag Registry Unavailable',
};

// Group by category
$grouped = [];
foreach ($flags as $f) {
    $grouped[$f['category'] ?? 'general'][] = $f;
}

$active_nav    = 'system';
$active_subnav = 'feature-flags';
$page_title    = 'Feature Flags — DT Brand\'s';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="csrf-token" content="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>"><meta name="viewport" content="width=device-width, initial-scale=1.0">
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
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg>
                        Feature Flags
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0;color:#64748B;font-size:.82rem;">Review stored flag values and whether application code currently consumes them.</p>
                </div>
                <div style="display:flex;gap:8px;align-items:center;">
                    <?php if ($flagReadStatus === 'database'): ?>
                        <span class="sys-health-badge pass" style="font-size:.68rem;"><?= count(array_filter($flags, fn($f) => !empty($f['is_enabled']))) ?> Enabled in registry</span>
                        <span class="sys-health-badge" style="font-size:.68rem;background:#F1F5F9;color:#64748B;"><?= count(array_filter($flags, fn($f) => empty($f['is_enabled']))) ?> Disabled in registry</span>
                    <?php else: ?>
                        <span class="sys-health-badge warn" role="status" style="font-size:.68rem;">Registry counts unavailable</span>
                    <?php endif; ?>
                    <a href="/admin/system/" class="sys-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                        Suite
                    </a>
                </div>
            </div>

            <?php if (empty($flags)): ?>
            <div class="sys-card">
                <div class="sys-card-body" style="text-align:center;padding:40px;color:#94A3B8;">
                    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="margin:0 auto 12px;display:block;color:#CBD5E1;"><line x1="4" y1="9" x2="20" y2="9"/><line x1="4" y1="15" x2="20" y2="15"/><line x1="10" y1="3" x2="8" y2="21"/><line x1="16" y1="3" x2="14" y2="21"/></svg>
                    <div style="font-size:14px;font-weight:700;color:#64748B;margin-bottom:6px;"><?= htmlspecialchars($flagEmptyTitle) ?></div>
                    <div style="font-size:12.5px;">
                        <?php if ($flagReadStatus === 'database'): ?>
                            The database returned no saved feature-flag rows.
                        <?php elseif ($flagReadStatus === 'query_error'): ?>
                            The registry query failed. The saved flag count is unknown; check the database schema and read permissions.
                        <?php elseif ($flagReadStatus === 'demo'): ?>
                            Feature-flag registry data is not available in demo mode.
                        <?php else: ?>
                            The database is unavailable, so the saved flag count is unknown.
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php else: ?>

            <?php foreach ($grouped as $category => $catFlags): ?>
            <div class="sys-card" style="margin-bottom:16px;">
                <div class="sys-card-head">
                    <h3 class="sys-card-title" style="text-transform:capitalize;"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $category))) ?> Features</h3>
                    <span style="font-size:11px;color:#94A3B8;font-weight:600;"><?= count($catFlags) ?> flags</span>
                </div>
                <div>
                <?php foreach ($catFlags as $flag):
                    $enabled    = !empty($flag['is_enabled']);
                    $key        = htmlspecialchars($flag['flag_key'] ?? '');
                    $label      = htmlspecialchars($flag['title'] ?? $flag['flag_key'] ?? '');
                    $desc       = htmlspecialchars($flag['description'] ?? '');
                    $rollout    = $flag['rollout_percentage'] ?? null;
                    $updatedAt  = $flag['updated_at'] ?? null;
                    $updatedBy  = $flag['updated_by_name'] ?? null;
                    $runtimeWired = !empty($flag['runtime_wired']);
                ?>
                <div class="sys-toggle-row" style="padding:14px 18px;">
                    <div class="sys-toggle-info">
                        <div style="display:flex;align-items:center;gap:8px;">
                            <div class="sys-toggle-name"><?= $label ?></div>
                            <code style="font-size:10.5px;color:#8A681F;background:#FAF5E8;border:1px solid #E6CA65;padding:1px 7px;border-radius:5px;"><?= $key ?></code>
                            <?php if ($rollout !== null && $rollout < 100): ?>
                            <span class="sys-health-badge warn" style="font-size:.6rem;"><?= $rollout ?>% rollout</span>
                            <?php endif; ?>
                        </div>
                        <div class="sys-toggle-desc" style="margin-top:2px;"><?= $desc ?></div>
                        <?php if ($updatedAt): ?>
                        <div style="font-size:10.5px;color:#CBD5E1;margin-top:3px;">
                            Last updated: <?= htmlspecialchars($updatedAt) ?><?= $updatedBy ? ' by ' . htmlspecialchars($updatedBy) : '' ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div style="display:flex;align-items:center;gap:12px;flex-shrink:0;margin-left:16px;">
                        <span style="font-size:11.5px;font-weight:700;color:<?= $enabled ? '#15803D' : '#64748B' ?>;"><?= $enabled ? 'ON' : 'OFF' ?> in registry</span>
                        <?php if ($runtimeWired): ?>
                        <a href="/admin/system/maintenance.php" class="sys-btn-pale" style="font-size:11px;padding:5px 9px;">Open protected control</a>
                        <?php else: ?>
                        <span class="sys-health-badge warn" style="font-size:.62rem;">Runtime not wired</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
                </div>
            </div>
            <?php endforeach; ?>

            <?php endif; ?>

            <!-- Info box -->
            <div style="background:#EFF6FF;border:1px solid #BFDBFE;border-radius:10px;padding:14px 18px;display:flex;gap:10px;align-items:flex-start;margin-top:4px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#1D4ED8" stroke-width="2.2" style="flex-shrink:0;margin-top:1px;"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <div style="font-size:12.5px;color:#1E40AF;">
                    These values are registry records. The application currently reads <code>maintenance_mode</code> only, and that flag is managed through the password re-authenticated Maintenance Mode screen. Other registered flags are not yet connected to runtime behavior.
                </div>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= time() ?>"></script>
<script src="/admin/system/system.js?v=<?= time() ?>"></script>
</body>
</html>
