<?php
/**
 * roles.php — Admin Roles & Privilege Hierarchy Manager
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

$secManager = AdminSecurityManager::getInstance();
$page_title = "Admin Roles & Privilege Hierarchy";
$active_nav = "users";
$current_subnav = "roles";

$roles = $secManager->getRoles();
$rolesReadStatus = $secManager->getReadStatus('roles');
$roleCountsAreLive = ($rolesReadStatus === 'database');
$sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? 'admin'));
$isSuper = ($sessionRole === 'super_admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="csrf-token" content="<?= htmlspecialchars(function_exists('dt_csrf_token') ? dt_csrf_token() : '', ENT_QUOTES, 'UTF-8') ?>">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Roles &amp; Privilege Hierarchy — DT Brand's Admin</title>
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
                        <span>Admin Roles &amp; Hierarchy</span>
                        <span class="dt-badge gold"><?php echo count($roles); ?> Standard Roles</span>
                    </h1>
                    <p class="adm-page-subtitle">Standard role templates and the permissions assigned to each staff tier.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:10px;">
                    <a href="/admin/users/" class="dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        Security Hub
                    </a>
                    <a href="/admin/users/permissions.php" class="dt-btn-gold">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                        Permissions Matrix Studio
                    </a>
                </div>
            </div>

            <?php if (!$roleCountsAreLive): ?>
            <div role="status" style="margin:0 0 14px;padding:11px 14px;border:1px solid #FDE68A;border-radius:8px;background:#FFFBEB;color:#78350F;font-size:13px;font-weight:700;">
                <?php echo $rolesReadStatus === 'demo' ? 'Role definitions are shown with demo account counts. Counts are not live.' : ($rolesReadStatus === 'query_error' ? 'Role definitions are available, but account counts could not be read from the database.' : 'Role definitions are available, but persistent account storage is unavailable; counts are unconfirmed.'); ?>
            </div>
            <?php endif; ?>

            <!-- Role Cards Grid -->
            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:18px; margin-bottom:24px;">
                <?php foreach ($roles as $r): ?>
                <div class="adm-card" style="margin-bottom:0; display:flex; flex-direction:column; justify-content:space-between;">
                    <div style="padding:20px;">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:12px;">
                            <div>
                                <h3 style="font-size:1.1rem; font-weight:800; color:#111827; margin:0 0 4px 0;">
                                    <?php echo htmlspecialchars($r['name']); ?>
                                </h3>
                                <span class="dt-badge <?php echo $r['slug'] === 'super_admin' ? 'gold' : 'info'; ?>">
                                    <?php echo htmlspecialchars($r['slug']); ?>
                                </span>
                            </div>
                            <span class="dt-badge <?php echo $roleCountsAreLive ? 'success' : 'info'; ?>" style="font-size:0.8rem; padding:4px 10px;"<?php echo $roleCountsAreLive ? '' : ' title="Live account counts are unavailable"'; ?>>
                                <?php if ($roleCountsAreLive): ?>
                                    <?php $userCount = (int)$r['user_count']; echo $userCount; ?> Account<?php echo $userCount === 1 ? '' : 's'; ?>
                                <?php else: ?>Count unavailable<?php endif; ?>
                            </span>
                        </div>

                        <p style="font-size:0.83rem; color:#475569; line-height:1.5; margin:0 0 14px 0;">
                            <?php echo htmlspecialchars($r['description']); ?>
                        </p>

                        <div style="background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; padding:10px 12px; margin-bottom:14px;">
                            <div style="font-size:0.72rem; font-weight:700; color:#64748B; text-transform:uppercase; letter-spacing:0.04em;">Default Scope Template</div>
                            <div style="font-size:0.85rem; font-weight:700; color:#1E293B; margin-top:2px;">
                                <?php echo htmlspecialchars($r['scope']); ?>
                            </div>
                        </div>
                    </div>

                    <div style="border-top:1px solid #F1F5F9; padding:12px 20px; background:#FAFAFA; border-radius:0 0 12px 12px; display:flex; justify-content:space-between; align-items:center;">
                        <a href="/admin/users/admins.php" style="font-size:0.8rem; font-weight:700; color:#64748B; text-decoration:none;">
                            View Assigned Staff &rarr;
                        </a>
                        <a href="/admin/users/permissions.php?role=<?php echo urlencode($r['slug']); ?>" class="dt-btn-pale" style="padding:4px 10px; font-size:0.78rem;">
                            Configure Permissions
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Role Governance Guidelines -->
            <div class="adm-card">
                <div class="adm-card-head">
                    <h3 class="adm-card-title">How role access is enforced</h3>
                </div>
                <div style="padding:16px 20px; font-size:0.85rem; color:#334155; line-height:1.6;">
                    <ul style="margin:0; padding-left:20px;">
                        <li><strong>Super Admin</strong>: This role has the global permission bypass and is the only role allowed to edit the permission matrix or manage staff accounts through the admin security API.</li>
                        <li><strong>Other roles</strong>: The saved role-permission matrix controls module actions. When no custom matrix is saved, the application uses its built-in default grants.</li>
                        <li><strong>Scope descriptions</strong>: The scope shown on each card describes the default template. A saved custom matrix can grant a different scope.</li>
                    </ul>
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
