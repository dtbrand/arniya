<?php
/**
 * sessions.php — Active Admin Sessions & Device Handshake Console
 * DT Brand's & Jai Hanuman Tex
 * Section 34: Admin Users / Roles / Permissions
 */

/* Require the admin guard before reading or changing staff access. */
$__dtg = __DIR__ . '/../includes/adminguard.php';
if (!is_file($__dtg)) {
    http_response_code(503);
    exit('Admin access guard is unavailable.');
}
require_once $__dtg;

require_once __DIR__ . '/../../src/Database.php';
require_once __DIR__ . '/../../src/AdminSecurityManager.php';

use DTBrand\AdminSecurityManager;

$sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? 'admin'));
$isSuper = ($sessionRole === 'super_admin');
if (!$isSuper) {
    http_response_code(403);
    exit('Super Admin access is required to inspect or revoke staff sessions.');
}

$secManager = AdminSecurityManager::getInstance();
$page_title = "Active Admin Sessions & Security Devices";
$active_nav = "users";
$current_subnav = "sessions";

$sessions = $secManager->getActiveSessions();
$sessionsReadStatus = $secManager->getActiveSessionsReadStatus();
$sessionsAreLive = ($sessionsReadStatus === 'database');
$idleTimeoutHours = (int)ceil((defined('DT_SESSION_IDLE_TIMEOUT_SECONDS') ? DT_SESSION_IDLE_TIMEOUT_SECONDS : 7200) / 3600);
$absoluteTimeoutHours = (int)ceil((defined('DT_SESSION_ABSOLUTE_TIMEOUT_SECONDS') ? DT_SESSION_ABSOLUTE_TIMEOUT_SECONDS : 43200) / 3600);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="csrf-token" content="<?= htmlspecialchars(function_exists('dt_csrf_token') ? dt_csrf_token() : '', ENT_QUOTES, 'UTF-8') ?>">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Active Admin Sessions — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/users/users.css?v=<?= @filemtime(__DIR__ . '/users.css') ?: '3.2.1' ?>">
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
                        <span>Active Admin Sessions &amp; Handshakes</span>
                        <span class="dt-badge <?php echo $sessionsAreLive ? 'success' : 'info'; ?>"><?php echo $sessionsAreLive ? count($sessions) . ' Saved Sessions' : ($sessionsReadStatus === 'demo' ? 'Demo Data' : 'Unavailable'); ?></span>
                    </h1>
                    <p class="adm-page-subtitle">Saved active admin session records with their last recorded activity timestamps and available revocation controls.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:10px;">
                    <a href="/admin/users/" class="dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        Security Hub
                    </a>
                    <button type="button" onclick="dtRevokeAllOtherSessions()" class="dt-btn-danger" <?php echo !$sessionsAreLive ? 'disabled title="Live session data is unavailable"' : ''; ?>>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                        Revoke All Other Sessions
                    </button>
                </div>
            </div>

            <?php if (!$sessionsAreLive): ?>
            <div role="status" style="margin:0 0 14px;padding:11px 14px;border:1px solid #FDE68A;border-radius:8px;background:#FFFBEB;color:#78350F;font-size:13px;font-weight:700;">
                <?php echo $sessionsReadStatus === 'demo' ? 'Example session rows are shown because the live session database is unavailable. Revocation is disabled.' : 'Live admin sessions could not be read. Session counts and revocation controls are unavailable.'; ?>
            </div>
            <?php endif; ?>

            <!-- Sessions List Card -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title">Active Session Records</h3>
                    <span style="font-size:0.75rem; color:#64748B;">Revoking a session invalidates the authentication token immediately.</span>
                </div>

                <div style="padding:16px 20px;">
                    <?php if (empty($sessions)): ?>
                    <div style="text-align:center; padding:32px; color:#64748B;">No active sessions found.</div>
                    <?php else: ?>
                    <?php foreach ($sessions as $s): ?>
                    <div class="dt-session-row <?php echo !empty($s['is_current']) ? 'current' : ''; ?>">
                        <div class="dt-session-info">
                            <div class="dt-session-device-icon">
                                <?php if (($s['device_type'] ?? '') === 'mobile'): ?>
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
                                <?php elseif (($s['device_type'] ?? '') === 'tablet'): ?>
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><line x1="12" y1="18" x2="12.01" y2="18"></line></svg>
                                <?php else: ?>
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="3" width="20" height="14" rx="2" ry="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line></svg>
                                <?php endif; ?>
                            </div>
                            <div>
                                <div style="display:flex; align-items:center; gap:8px;">
                                    <strong style="font-size:0.95rem; color:#111827;"><?php echo htmlspecialchars((string)$s['user_name']); ?></strong>
                                    <span class="dt-badge <?php echo $s['role'] === 'super_admin' ? 'gold' : 'info'; ?>">
                                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', (string)$s['role']))); ?>
                                    </span>
                                    <?php if (!empty($s['is_current'])): ?>
                                    <span class="dt-badge success" style="font-size:0.68rem;">Current Session</span>
                                    <?php endif; ?>
                                </div>
                                <div style="font-size:0.78rem; color:#64748B; margin-top:3px; display:flex; gap:12px; flex-wrap:wrap;">
                                    <span><strong>Browser:</strong> <?php echo htmlspecialchars((string)($s['browser'] ?? 'Browser')); ?></span>
                                    <span><strong>IP:</strong> <?php echo htmlspecialchars((string)$s['ip_address']); ?></span>
                                    <span><strong>Location:</strong> <?php echo htmlspecialchars((string)($s['location'] ?? 'India')); ?></span>
                                    <span><strong>Active:</strong> <?php echo htmlspecialchars((string)$s['timeago']); ?></span>
                                </div>
                            </div>
                        </div>

                        <div>
                            <?php if (!empty($s['is_current'])): ?>
                            <span style="font-size:0.75rem; color:#15803D; font-weight:700; padding:6px 12px; background:#DCFCE7; border-radius:6px;">Active Handshake</span>
                                    <?php else: ?>
                                    <button type="button" onclick="dtRevokeSession(<?php echo (int)$s['id']; ?>)" class="dt-btn-danger" <?php echo !$sessionsAreLive ? 'disabled title="Live session data is unavailable"' : ''; ?>>
                                Revoke Session
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Session Hygiene Notice -->
            <div class="adm-card">
                <div class="adm-card-head">
                    <h3 class="adm-card-title">Session Hygiene &amp; Security Controls</h3>
                </div>
                <div style="padding:16px 20px; font-size:0.83rem; color:#475569; line-height:1.6;">
                    Admin sessions expire after <?php echo $idleTimeoutHours; ?> hours idle or <?php echo $absoluteTimeoutHours; ?> hours absolute. Idle-expired session records are marked expired when the saved session list is loaded.
                    Password changes automatically invalidate the account's other active sessions across devices.
                </div>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
<script src="/admin/users/users.js?v=<?= @filemtime(__DIR__ . '/users.js') ?: '3.2.1' ?>"></script>
</body>
</html>
