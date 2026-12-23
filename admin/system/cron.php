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
 * admin/system/cron.php — Cron Scheduler & Job Monitor
 * DT Brand's & Jai Hanuman Tex — Section 36
 */
require_once __DIR__ . '/../../src/SystemManager.php';
use DTBrand\SystemManager;

$sm   = SystemManager::getInstance();
$csrf = $_SESSION['csrf_token'] ?? bin2hex(random_bytes(16));
$_SESSION['csrf_token'] = $csrf;

$cronReadResult = $sm->getCronJobsReadResult();
$jobs = $cronReadResult['jobs'];
$cronReadStatus = $cronReadResult['status'];
$sessionRole = strtolower((string)(
    $_SESSION['admin_user']['role']
    ?? $_SESSION['admin_role']
    ?? $_SESSION['user']['role']
    ?? ''
));
$canManageCron = $sessionRole === 'super_admin';

$active_nav    = 'system';
$active_subnav = 'cron';
$page_title    = 'Cron Scheduler — DT Brand\'s';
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
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        Cron Scheduler
                    </h1>
                    <p class="adm-page-subtitle" style="margin:4px 0 0;color:#64748B;font-size:.82rem;">Review saved schedules and enablement. A CLI runner is available; hosting cron must invoke it for automatic execution.</p>
                </div>
                <a href="/admin/system/" class="sys-btn-pale">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><polyline points="15 18 9 12 15 6"/></svg>
                    Suite
                </a>
            </div>

            <!-- Cron Jobs List -->
            <div class="sys-card">
                <div class="sys-card-head">
                    <h3 class="sys-card-title">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#8A681F" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        Registered Cron Jobs (<?= $cronReadStatus === 'database' ? number_format(count($jobs)) : '—' ?>)
                    </h3>
                    <?php if ($cronReadStatus === 'database'): ?>
                        <span class="sys-health-badge warn" style="font-size:.68rem;"><?= count(array_filter($jobs, fn($j) => !empty($j['is_active']))) ?> Enabled in registry</span>
                    <?php else: ?>
                        <span class="sys-health-badge warn" role="status" style="font-size:.68rem;">Registry counts unavailable</span>
                    <?php endif; ?>
                </div>
                <div style="padding:0;">
                    <?php if (empty($jobs)): ?>
                    <div style="padding:32px;text-align:center;color:#64748B;font-size:13px;">
                        <?php if ($cronReadStatus === 'database'): ?>
                            No cron jobs are registered yet.
                        <?php elseif ($cronReadStatus === 'query_error'): ?>
                            The cron registry query failed. Saved jobs and their enabled states are unknown.
                        <?php elseif ($cronReadStatus === 'demo'): ?>
                            Cron registry data is not available in demo mode.
                        <?php else: ?>
                            The database is unavailable; cron job state cannot be confirmed.
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php foreach ($jobs as $job):
                        $enabled = !empty($job['is_active']);
                        $lastRun = $job['last_run_at'] ?? null;
                        $nextRun = $job['next_run_at'] ?? null;
                        $lastStatus = $job['last_status'] ?? 'unknown';
                        $jobCode = (string)($job['job_code'] ?? '');
                        $jobCodeJs = htmlspecialchars(
                            json_encode($jobCode, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE),
                            ENT_QUOTES,
                            'UTF-8'
                        );
                        $jobId = 'cron-' . substr(hash('sha256', $jobCode), 0, 16);
                        $hasHandler = SystemManager::cronJobHasHandler($jobCode);
                    ?>
                    <div class="sys-list-item" data-job-code="<?= htmlspecialchars($jobCode, ENT_QUOTES, 'UTF-8') ?>">
                        <div class="sys-list-icon" style="background:<?= $enabled ? '#DCFCE7' : '#F1F5F9' ?>;color:<?= $enabled ? '#15803D' : '#94A3B8' ?>;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                        </div>
                        <div class="sys-list-body">
                            <div class="sys-list-name"><?= htmlspecialchars($job['name'] ?? $job['job_name'] ?? '—') ?></div>
                            <div class="sys-list-meta">
                                Schedule: <strong><?= htmlspecialchars($job['schedule'] ?? '* * * * *') ?></strong>
                                &nbsp;|&nbsp; Last run: <?= htmlspecialchars($lastRun ?? 'Never') ?>
                                &nbsp;|&nbsp; Next: <?= htmlspecialchars($nextRun ?? '—') ?>
                            </div>
                            <?php if ($canManageCron && $hasHandler): ?>
                            <div class="sys-cron-editor" hidden style="margin-top:10px;max-width:420px;">
                                <label class="sys-field-label" for="<?= $jobId ?>-schedule">Five-field cron schedule</label>
                                <input class="sys-input sys-cron-schedule-input" id="<?= $jobId ?>-schedule" type="text" maxlength="64" autocomplete="off" spellcheck="false" value="<?= htmlspecialchars((string)($job['schedule'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" aria-describedby="<?= $jobId ?>-help">
                                <div id="<?= $jobId ?>-help" class="sys-field-hint">Minute · hour · day of month · month · day of week. Example: <code>*/30 * * * *</code></div>
                                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
                                    <button type="button" class="sys-btn-gold" onclick="sysCronSaveSchedule(this)">Save Schedule</button>
                                    <button type="button" class="sys-btn-pale" onclick="sysCronCloseEditor(this)">Cancel</button>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="sys-list-actions">
                            <!-- Last run status badge -->
                            <?php if (!$hasHandler): ?>
                            <span class="sys-health-badge warn" style="font-size:.65rem;">No handler</span>
                            <?php elseif ($lastStatus === 'success' && !empty($lastRun)): ?>
                            <span class="sys-health-badge pass" style="font-size:.65rem;">OK</span>
                            <?php elseif (in_array($lastStatus, ['failed', 'error'], true)): ?>
                            <span class="sys-health-badge fail" style="font-size:.65rem;">Failed</span>
                            <?php elseif ($lastStatus === 'running'): ?>
                            <span class="sys-health-badge warn" style="font-size:.65rem;">Running</span>
                            <?php else: ?>
                            <span class="sys-health-badge" style="font-size:.65rem;background:#F1F5F9;color:#64748B;">Not run</span>
                            <?php endif; ?>

                            <?php if ($canManageCron): ?>
                            <?php if ($hasHandler): ?>
                            <button type="button" class="sys-btn-pale" style="font-size:11px;padding:5px 10px;" aria-expanded="false" onclick="sysCronEdit(this)">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L8 18l-4 1 1-4Z"/></svg>
                                Edit Schedule
                            </button>
                            <?php else: ?>
                            <span class="sys-health-badge warn" title="Schedule editing is unavailable until this job has an executable handler." style="font-size:.65rem;">Schedule unavailable</span>
                            <?php endif; ?>

                            <!-- Enable/Disable Toggle -->
                            <label class="sys-toggle" title="<?= !$hasHandler ? ($enabled ? 'Unsupported job is active; click to pause it.' : 'No executable handler is available, so this job cannot be enabled.') : ($enabled ? 'Click to disable' : 'Click to enable') ?>">
                                <input type="checkbox" <?= $enabled ? 'checked' : '' ?> <?= (!$hasHandler && !$enabled) ? 'disabled aria-disabled="true"' : '' ?>
                                onchange="sysCronToggle(<?= $jobCodeJs ?>, this.checked, this)">
                                <span class="sys-toggle-slider"></span>
                            </label>

                            <!-- Manual Run -->
                            <?php $runLabel = $jobCode === 'order_timeout_cleanup' ? 'Clean Stale Orders' : 'Run Backup Now'; ?>
                            <button class="sys-btn-pale" style="font-size:11px;padding:5px 10px;" <?= $hasHandler ? '' : 'disabled aria-disabled="true" title="No manual handler is implemented for this job."' ?>
                                <?= $hasHandler ? 'onclick="sysCronRun(' . $jobCodeJs . ', this)"' : '' ?>>
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polygon points="5 3 19 12 5 21 5 3"/></svg>
                                <?= $hasHandler ? htmlspecialchars($runLabel, ENT_QUOTES, 'UTF-8') : 'No Handler' ?>
                            </button>
                            <?php else: ?>
                            <span class="sys-health-badge" style="font-size:.65rem;background:#F1F5F9;color:#64748B;">View only</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Cron Table (detailed) -->
            <div class="sys-card" style="margin-top:16px;">
                <div class="sys-card-head">
                    <h3 class="sys-card-title">Recorded Execution History</h3>
                </div>
                <div class="sys-table-wrap">
                    <table class="sys-table">
                        <thead>
                            <tr>
                                <th>Job Name</th>
                                <th>Schedule (Cron Expression)</th>
                                <th>Last Recorded Run</th>
                                <th>Duration</th>
                                <th>Status</th>
                                <th>Enabled</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td style="font-weight:700;color:#1F2937;"><?= htmlspecialchars($job['name'] ?? $job['job_name'] ?? '—') ?></td>
                                <td class="mono"><?= htmlspecialchars($job['schedule'] ?? '—') ?></td>
                                <td class="mono"><?= htmlspecialchars($job['last_run_at'] ?? 'Never') ?></td>
                                <td class="mono"><?= htmlspecialchars(isset($job['last_duration_ms']) ? $job['last_duration_ms'].'ms' : '—') ?></td>
                                <td>
                                    <?php
                                        $s = (string)($job['last_status'] ?? 'unknown');
                                        $hasHandler = SystemManager::cronJobHasHandler((string)($job['job_code'] ?? ''));
                                        $statusLabel = !$hasHandler ? 'NO HANDLER' : (($s === 'success' && empty($job['last_run_at'])) ? 'NOT RUN' : strtoupper($s));
                                        $statusClass = !$hasHandler ? 'sys-lvl-debug' : ($s === 'success' && !empty($job['last_run_at']) ? 'sys-lvl-success' : (in_array($s, ['failed', 'error'], true) ? 'sys-lvl-error' : 'sys-lvl-debug'));
                                    ?>
                                    <span class="sys-lvl <?= $statusClass ?>"><?= htmlspecialchars($statusLabel) ?></span>
                                </td>
                                <td>
                                    <?php if (!empty($job['is_active'])): ?>
                                    <span class="sys-health-badge pass">On</span>
                                    <?php else: ?>
                                    <span class="sys-health-badge" style="background:#F1F5F9;color:#64748B;">Off</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($jobs)): ?>
                            <tr><td colspan="6" style="padding:24px;text-align:center;color:#64748B;font-size:13px;">No execution history is available until the cron registry has been read successfully.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Cron Setup Guide -->
            <div class="sys-card" style="margin-top:16px;">
                <div class="sys-card-head">
                    <h3 class="sys-card-title">Scheduler Runner Status</h3>
                </div>
                <div class="sys-card-body">
                    <p style="font-size:12.5px;color:#92400E;margin:0 0 8px;">A CLI runner is available for database snapshots and stale unpaid order cleanup. Automatic execution starts only after a hosting cron entry is configured; other registered jobs remain marked as having no handler.</p>
                    <p style="font-size:11.5px;color:#64748B;margin:0;">Configure the runner to execute once per minute after confirming CLI PHP and database environment settings. Review runner output and job history before relying on it for production operations.</p>
                </div>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>
<script src="/admin/assets/js/admin.js?v=<?= time() ?>"></script>
<script src="/admin/system/system.js?v=<?= time() ?>"></script>
<script>
async function sysCronToggle(job, enabled, checkbox) {
    try {
        const data = await sysPost('/api/system.php', { action: 'cron_toggle', job, enabled: enabled ? 1 : 0, _csrf: '<?= htmlspecialchars($csrf) ?>' });
        sysToast(data.message || 'Cron updated.', data.success ? 'success' : 'error');
        if (!data.success && checkbox) checkbox.checked = !enabled;
        if (data.success && checkbox) checkbox.closest('.sys-toggle').title = enabled ? 'Click to disable' : 'Click to enable';
    } catch (e) {
        if (checkbox) checkbox.checked = !enabled;
        sysToast('Toggle failed.', 'error');
    }
}
function sysCronEdit(button) {
    const row = button.closest('.sys-list-item');
    const editor = row && row.querySelector('.sys-cron-editor');
    if (!editor) return;
    editor.hidden = false;
    button.setAttribute('aria-expanded', 'true');
    const input = editor.querySelector('.sys-cron-schedule-input');
    if (input) input.focus();
}
function sysCronCloseEditor(button) {
    const row = button.closest('.sys-list-item');
    const editor = row && row.querySelector('.sys-cron-editor');
    if (!editor) return;
    editor.hidden = true;
    const input = editor.querySelector('.sys-cron-schedule-input');
    if (input) input.value = input.defaultValue;
    const trigger = row.querySelector('[aria-expanded="true"]');
    if (trigger) {
        trigger.setAttribute('aria-expanded', 'false');
        trigger.focus();
    }
}
async function sysCronSaveSchedule(button) {
    const row = button.closest('.sys-list-item');
    const input = row && row.querySelector('.sys-cron-schedule-input');
    const job = row && row.dataset.jobCode;
    const schedule = input ? input.value.trim() : '';
    if (!job || !input || !schedule) {
        sysToast('Enter a five-field cron schedule.', 'error');
        if (input) input.focus();
        return;
    }
    button.disabled = true;
    try {
        const data = await sysPost('/api/system.php', { action: 'cron_save', job, schedule });
        sysToast(data.message || 'Cron schedule save failed.', data.success ? 'success' : 'error');
        if (data.success) window.location.reload();
    } catch (e) {
        sysToast('Cron schedule save failed: ' + e.message, 'error');
    } finally {
        button.disabled = false;
    }
}
</script>
</body>
</html>
