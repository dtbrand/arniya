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
 * admin/system/backups.php — Database Backup Management
 * DT Brand's & Jai Hanuman Tex — Section 36
 */
require_once __DIR__ . '/../../src/SystemManager.php';
use DTBrand\SystemManager;

$sm      = SystemManager::getInstance();
$csrf    = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(16));
$_SESSION['csrf_token'] = $csrf;

$backupReadResult = $sm->getBackupHistoryReadResult();
$backups = $backupReadResult['backups'];
$backupStoreStatus = $backupReadResult['status'];
$backupStoreAvailable = $backupStoreStatus === 'ok';
$backupCanManage = strtolower((string)($_SESSION['admin_user']['role'] ?? '')) === 'super_admin';
$backupStoreMessage = match ($backupStoreStatus) {
    'unsafe_path' => 'Backup directory is a symlink and was blocked for safety.',
    'unreadable' => 'Backup directory exists but cannot be read by the application.',
    'unavailable' => 'Backup directory is missing or unavailable.',
    default => 'Backup directory is available.',
};

$totalSize = array_sum(array_column($backups, 'size_bytes'));
if (!function_exists('fmtBytes')) {
    function fmtBytes(int $b): string {
        if ($b >= 1073741824) return round($b/1073741824,2).' GB';
        if ($b >= 1048576)    return round($b/1048576,2).' MB';
        if ($b >= 1024)       return round($b/1024,2).' KB';
        return $b.' B';
    }
}

$active_nav    = 'system';
$active_subnav = 'backups';
$page_title    = 'Database Backups — DT Brand\'s';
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
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg>
                        Database Backups
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0;color:#64748B;font-size:.82rem;">Manual MySQL snapshots with structural checks and password-protected deletion. Restore integrity has not been verified.</p>
                </div>
                <?php if ($backupCanManage): ?>
                <div style="display:flex;gap:8px;">
                    <button class="sys-btn-gold" onclick="sysRunBackup()" <?= !$sm->isDatabaseAvailable() ? 'disabled aria-disabled="true"' : '' ?>>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg>
                        Run Backup Now
                    </button>
                    <a href="/admin/system/" class="sys-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                        Suite
                    </a>
                </div>
                <?php else: ?>
                <p class="adm-page-subtitle" role="status" style="margin:0;">Backup creation requires a Super Admin account.</p>
                <?php endif; ?>
            </div>

            <!-- Summary Stats -->
            <div class="sys-health-grid" style="margin-bottom:20px;">
                <div class="sys-health-card pass">
                    <div class="sys-health-icon pass"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 10h-1.26A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/></svg></div>
                    <div class="sys-health-label">Total Backups</div>
                    <div class="sys-health-value"><?= $backupStoreAvailable ? count($backups) : 'N/A' ?></div>
                    <div class="sys-health-meta"><?= htmlspecialchars($backupStoreAvailable ? 'Files currently indexed' : $backupStoreMessage, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="sys-health-card <?= !empty($backups) ? 'pass' : 'warn' ?>">
                    <div class="sys-health-icon <?= !empty($backups) ? 'pass' : 'warn' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                    </div>
                    <div class="sys-health-label">Latest Backup</div>
                    <div class="sys-health-value" style="font-size:12px;"><?= !empty($backups) ? htmlspecialchars($backups[0]['created_at'] ?? '—') : ($backupStoreAvailable ? 'None found' : 'Unavailable') ?></div>
                    <div class="sys-health-meta"><?= !empty($backups) ? htmlspecialchars($backups[0]['filename'] ?? '') : ($backupStoreAvailable ? 'No snapshot file was found' : 'Storage path could not be read') ?></div>
                </div>
                <div class="sys-health-card pass">
                    <div class="sys-health-icon pass">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                    </div>
                    <div class="sys-health-label">Total Storage</div>
                    <div class="sys-health-value"><?= $backupStoreAvailable ? fmtBytes((int)$totalSize) : 'N/A' ?></div>
                    <div class="sys-health-meta">SQL snapshots; restore has not been tested</div>
                </div>
                <div class="sys-health-card pass">
                    <div class="sys-health-icon pass">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                    </div>
                    <div class="sys-health-label">Auto-Backup</div>
                    <div class="sys-health-value">Unverified</div>
                    <div class="sys-health-meta">No scheduler execution proof is available</div>
                </div>
            </div>

            <!-- Backup Table -->
            <div class="sys-card">
                <div class="sys-card-head">
                    <h3 class="sys-card-title">Backup Archive (<?= $backupStoreAvailable ? count($backups) . ' files' : 'unavailable' ?>)</h3>
                </div>
                <div class="sys-table-wrap">
                    <table class="sys-table">
                        <thead>
                            <tr>
                                <th>Filename</th>
                                <th>Type</th>
                                <th>Size</th>
                                <th>Created At</th>
                                <th>Created By</th>
                                <th>Status</th>
                                <th style="width:100px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($backups)): ?>
                            <tr><td colspan="7" style="padding:24px;text-align:center;color:#64748B;font-size:13px;"><?= $backupStoreAvailable ? 'No backups found. Run a backup when the database is available.' : htmlspecialchars($backupStoreMessage, ENT_QUOTES, 'UTF-8') ?></td></tr>
                        <?php else: ?>
                        <?php foreach ($backups as $bk): ?>
                            <tr>
                                <td class="mono" style="font-size:11.5px;"><?= htmlspecialchars($bk['filename'] ?? '—') ?></td>
                                <td>
                                    <span class="sys-health-badge" style="background:#EFF6FF;color:#1D4ED8;font-size:.65rem;">
                                        <?= htmlspecialchars(strtoupper($bk['type'] ?? 'db')) ?>
                                    </span>
                                </td>
                                <td class="mono"><?= htmlspecialchars(fmtBytes((int)($bk['size_bytes'] ?? 0))) ?></td>
                                <td class="mono" style="white-space:nowrap;"><?= htmlspecialchars($bk['created_at'] ?? '—') ?></td>
                                <td><?= htmlspecialchars($bk['created_by_name'] ?? 'Unknown') ?></td>
                                <td>
                                    <span class="sys-health-badge <?= ($bk['status'] ?? '') === 'invalid' ? 'fail' : 'warn' ?>" style="font-size:.65rem;">
                                        <?= strtoupper($bk['status'] ?? 'ok') ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($backupCanManage): ?>
                                    <div style="display:flex;gap:6px;">
                                        <?php if (!empty($bk['filename'])): ?>
                                        <button type="button" onclick="sysDownloadBackup(<?= htmlspecialchars(json_encode((string)$bk['filename'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8') ?>)" class="sys-btn-pale" style="font-size:11px;padding:4px 9px;">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                        </button>
                                        <?php endif; ?>
                                        <button class="sys-btn-danger" style="font-size:11px;padding:4px 9px;"
                                            onclick="sysDeleteBackup(<?php echo htmlspecialchars(json_encode((string)($bk['filename'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)">
                                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                                        </button>
                                    </div>
                                    <?php else: ?>
                                    <span class="sys-health-meta">Super Admin only</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Re-auth modal for deletion -->
            <div id="sysDangerModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);backdrop-filter:blur(4px);z-index:99999;align-items:center;justify-content:center;">
                <div style="background:#FFFFFF;border-radius:14px;padding:28px;max-width:440px;width:90%;box-shadow:0 20px 60px rgba(0,0,0,0.3);">
                    <h3 style="font-size:16px;font-weight:800;color:#DC2626;margin:0 0 6px;display:flex;align-items:center;gap:8px;">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        Confirm Snapshot Deletion
                    </h3>
                    <p id="sysDangerLabel" style="font-size:13px;color:#64748B;margin:0 0 16px;"></p>
                    <input type="hidden" id="sysDangerTargetFile" value="">
                    <div class="sys-field" style="margin-bottom:14px;">
                        <label class="sys-field-label">Admin Password (re-authentication)</label>
                        <input type="password" id="sysDangerPwd" class="sys-input" autocomplete="current-password">
                    </div>
                    <div style="display:flex;gap:8px;justify-content:flex-end;">
                        <button class="sys-btn-pale" onclick="sysCloseDangerModal()">Cancel</button>
                        <button id="sysDangerConfirmBtn" class="sys-btn-danger" onclick="sysExecuteDeleteBackup()">Delete Permanently</button>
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
async function sysRunBackup() {
    sysToast('Initiating database snapshot backup…', 'info');
    try {
        const data = await sysPost('/api/system.php', { action: 'backup_run', _csrf: '<?= htmlspecialchars($csrf) ?>' });
        sysToast(data.message || 'Backup started.', data.success ? 'success' : 'error');
        if (data.success) setTimeout(() => location.reload(), 2000);
    } catch (e) { sysToast('Backup failed.', 'error'); }
}

function sysDeleteBackup(file) {
    if (!file) return;
    const modal = document.getElementById('sysDangerModal');
    if (!modal) return;
    document.getElementById('sysDangerLabel').textContent = 'Permanently delete snapshot "' + file + '"? This operation cannot be reversed.';
    document.getElementById('sysDangerTargetFile').value = file;
    document.getElementById('sysDangerPwd').value = '';
    modal.style.display = 'flex';
    setTimeout(() => { const p = document.getElementById('sysDangerPwd'); if (p) p.focus(); }, 80);
}

function sysCloseDangerModal() {
    const modal = document.getElementById('sysDangerModal');
    if (modal) modal.style.display = 'none';
}

async function sysExecuteDeleteBackup() {
    const file = document.getElementById('sysDangerTargetFile').value;
    const pwd = document.getElementById('sysDangerPwd').value;
    if (!pwd) {
        sysToast('Please enter your admin password.', 'warn');
        return;
    }
    sysCloseDangerModal();
    try {
        const data = await sysPost('/api/system.php', {
            action: 'backup_delete',
            file,
            password: pwd,
            _csrf: '<?= htmlspecialchars($csrf) ?>'
        });
        sysToast(data.message || 'Done.', data.success ? 'success' : 'error');
        if (data.success) setTimeout(() => location.reload(), 1400);
    } catch(e) { sysToast('Delete failed.', 'error'); }
}
</script>
<script>
async function sysDownloadBackup(file) {
    try {
        const response = await fetch('/api/backup_download.php?file=' + encodeURIComponent(file), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/sql, application/json' }
        });
        const contentType = (response.headers.get('Content-Type') || '').toLowerCase();
        if (!response.ok || contentType.indexOf('application/sql') === -1) {
            const body = await response.text();
            let message = body;
            try {
                const payload = JSON.parse(body);
                message = payload.message || payload.error || body;
            } catch (ignore) {}
            throw new Error((message || 'Backup download failed.').trim().slice(0, 240));
        }
        const objectUrl = URL.createObjectURL(await response.blob());
        const link = document.createElement('a');
        link.href = objectUrl;
        link.download = file;
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
        sysToast('Backup downloaded.', 'success');
    } catch (error) {
        sysToast(error.message || 'Backup download failed.', 'error');
    }
}
</script>
</body>
</html>
