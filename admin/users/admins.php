<?php
/**
 * admins.php — Administrator Accounts Roster & Staff Directory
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
$page_title = "Administrator Accounts Roster";
$active_nav = "users";
$current_subnav = "admins";

$users = $secManager->getAdminUsers();
$usersReadStatus = $secManager->getReadStatus('admin_users');
$sessionCountsReadStatus = $secManager->getReadStatus('admin_session_counts');
$usersAreLive = ($usersReadStatus === 'database');
$sessionRole = strtolower((string)($_SESSION['admin_user']['role'] ?? $_SESSION['admin_role'] ?? 'admin'));
$isSuper = ($sessionRole === 'super_admin');
$currentAdminId = (int)($_SESSION['admin_user']['id'] ?? $_SESSION['admin_user_id'] ?? $_SESSION['admin_id'] ?? ($_SESSION['admin']['id'] ?? 0));
$accountRosterBadge = $usersAreLive
    ? number_format(count($users)) . ' Accounts'
    : ($usersReadStatus === 'demo' ? number_format(count($users)) . ' Demo Accounts' : 'Accounts Unavailable');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta name="csrf-token" content="<?= htmlspecialchars(function_exists('dt_csrf_token') ? dt_csrf_token() : '', ENT_QUOTES, 'UTF-8') ?>">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administrator Accounts Roster — DT Brand's Admin</title>
    <link rel="manifest" href="/manifest.json">
    <meta name="theme-color" content="#8A681F">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800;900&family=Cinzel:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/admin/assets/css/admin.css?v=<?= @filemtime(__DIR__ . '/../assets/css/admin.css') ?: '3.2.1' ?>">
    <link rel="stylesheet" href="/admin/users/users.css?v=<?= @filemtime(__DIR__ . '/users.css') ?: '3.2.1' ?>">
</head>
<body data-current-admin-id="<?php echo $currentAdminId; ?>">
<div class="adm-layout">
    <?php include_once __DIR__ . '/../includes/adminsidebar.php'; ?>
    <div class="adm-main">
        <?php include_once __DIR__ . '/../includes/adminheader.php'; ?>
        <main class="adm-content">
            
            <div class="adm-page-head">
                <div class="adm-page-title-group">
                    <h1 class="adm-page-title">
                        <span>Administrator Accounts Roster</span>
                        <span class="dt-badge gold"><?php echo htmlspecialchars($accountRosterBadge, ENT_QUOTES, 'UTF-8'); ?></span>
                    </h1>
                    <p class="adm-page-subtitle">Staff members with authorized access credentials into the administrative workspace.</p>
                </div>
                <div class="adm-page-actions" style="display:flex; gap:10px;">
                    <a href="/admin/users/" class="dt-btn-pale">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                        Security Hub
                    </a>
                    <?php if ($isSuper): ?>
                    <button type="button" onclick="dtOpenModal('modalCreateUser')" class="dt-btn-gold" <?php echo !$usersAreLive ? 'disabled title="Persistent account storage is unavailable"' : ''; ?>>
                        + Invite Admin
                    </button>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!$usersAreLive): ?>
            <div role="status" style="margin:0 0 14px;padding:11px 14px;border:1px solid #FDE68A;border-radius:8px;background:#FFFBEB;color:#78350F;font-size:13px;font-weight:700;">
                <?php echo $usersReadStatus === 'demo' ? 'Sample accounts are shown for demonstration. Account changes are disabled until persistent storage is available.' : ($usersReadStatus === 'query_error' ? 'The staff roster could not be read from the database. No account records are shown, and changes are disabled.' : 'Staff account storage is unavailable. No live account records are confirmed, and changes are disabled.'); ?>
            </div>
            <?php endif; ?>
            <?php if (!in_array($sessionCountsReadStatus, ['database', 'demo'], true)): ?>
            <div role="status" style="margin:0 0 14px;padding:11px 14px;border:1px solid #FDE68A;border-radius:8px;background:#FFFBEB;color:#78350F;font-size:13px;font-weight:700;">
                Active session counts are unavailable. The values are unknown, not zero.
            </div>
            <?php elseif ($sessionCountsReadStatus === 'demo'): ?>
            <div role="status" style="margin:0 0 14px;padding:11px 14px;border:1px solid #FDE68A;border-radius:8px;background:#FFFBEB;color:#78350F;font-size:13px;font-weight:700;">
                Example session counts are shown for demonstration and are not live telemetry.
            </div>
            <?php endif; ?>

            <!-- Table Card -->
            <div class="adm-card">
                <div class="adm-card-head" style="display:flex; justify-content:space-between; align-items:center;">
                    <h3 class="adm-card-title">Staff Credentials Directory</h3>
                    <input type="text" id="userSearchInput" onkeyup="filterUserTable()" class="dt-sec-input" style="max-width:260px;" placeholder="Search name, email, role...">
                </div>

                <div class="adm-table-responsive" style="padding:0;">
                    <table class="adm-table" id="adminUsersTable">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Assigned Role</th>
                                <th>Status</th>
                                <th>Active Sessions</th>
                                <th>Last Activity</th>
                                <th style="text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($users as $u): ?>
                            <tr>
                                <td>
                                    <strong style="color:#111827;"><?php echo htmlspecialchars((string)$u['name']); ?></strong>
                                    <div style="font-size:0.72rem; color:#94A3B8;">ID #<?php echo (int)$u['id']; ?></div>
                                </td>
                                <td><?php echo htmlspecialchars((string)$u['email']); ?></td>
                                <td><?php echo !empty($u['phone']) ? htmlspecialchars((string)$u['phone']) : '—'; ?></td>
                                <td>
                                    <span class="dt-badge <?php echo $u['role'] === 'super_admin' ? 'gold' : ($u['role'] === 'admin' ? 'info' : 'warning'); ?>">
                                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', (string)$u['role']))); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="dt-badge <?php echo ($u['status'] ?? 'active') === 'active' ? 'success' : 'danger'; ?>">
                                        <?php echo htmlspecialchars(ucfirst((string)($u['status'] ?? 'active'))); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!is_numeric($u['active_sessions'] ?? null)): ?>
                                        <span class="dt-badge warning">Unavailable</span>
                                    <?php else: ?>
                                        <span class="dt-badge <?php echo (int)$u['active_sessions'] > 0 ? 'success' : 'info'; ?>">
                                            <?php echo (int)$u['active_sessions']; ?> Sessions
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div><?php echo htmlspecialchars((string)$u['timeago']); ?></div>
                                    <div style="font-size:0.72rem; color:#94A3B8;"><?php echo !empty($u['last_login']) ? date('d M Y, h:i A', strtotime((string)$u['last_login'])) : 'Never'; ?></div>
                                </td>
                                <td style="text-align:right;">
                                    <div style="display:inline-flex; gap:6px;">
                                        <?php if ($isSuper && $usersAreLive): ?>
                                        <button type="button" onclick="dtOpenEditUser(<?php echo (int)$u['id']; ?>, <?php echo htmlspecialchars(json_encode((string)$u['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)$u['email'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)($u['phone'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode((string)$u['role'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" class="dt-btn-pale">
                                            Edit
                                        </button>
                                        <button type="button" onclick="dtOpenResetPassword(<?php echo (int)$u['id']; ?>, <?php echo htmlspecialchars(json_encode((string)$u['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" class="dt-btn-pale">
                                            Password
                                        </button>
                                        <?php if ((int)$u['id'] !== $currentAdminId): ?>
                                        <button type="button" onclick="dtToggleUserStatus(<?php echo (int)$u['id']; ?>)" class="dt-btn-pale">
                                            <?php echo ($u['status'] ?? 'active') === 'active' ? 'Deactivate' : 'Activate'; ?>
                                        </button>
                                        <?php else: ?>
                                        <span title="The signed-in account cannot change its own active status here" style="font-size:0.75rem;color:#64748B;">Current account</span>
                                        <?php endif; ?>
                                        <?php if ((int)$u['id'] !== $currentAdminId && $u['role'] !== 'super_admin'): ?>
                                        <button type="button" onclick="dtDeleteUser(<?php echo (int)$u['id']; ?>, <?php echo htmlspecialchars(json_encode((string)$u['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE), ENT_QUOTES, 'UTF-8'); ?>)" class="dt-btn-danger">
                                            Delete
                                        </button>
                                        <?php endif; ?>
                                        <?php elseif ($isSuper): ?>
                                        <span style="font-size:0.75rem; color:#94A3B8;">Read only</span>
                                        <?php else: ?>
                                        <span style="font-size:0.75rem; color:#94A3B8;">Protected</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </main>
        <?php include_once __DIR__ . '/../includes/adminfooter.php'; ?>
    </div>
</div>

<!-- Modal: Create Admin User -->
<div id="modalCreateUser" class="dt-modal">
    <div class="dt-modal-content">
        <div class="dt-modal-header">
            <h3 class="dt-modal-title">+ Invite / Create Staff Account</h3>
            <button type="button" onclick="dtCloseModal('modalCreateUser')" class="dt-modal-close">&times;</button>
        </div>
        <form onsubmit="dtSubmitCreateUser(event)">
            <div class="dt-form-group">
                <label class="dt-form-label">Full Name</label>
                <input type="text" name="name" class="dt-sec-input" maxlength="150" placeholder="e.g., Gautam Sethi" required>
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label">Email Address</label>
                <input type="email" name="email" class="dt-sec-input" maxlength="150" placeholder="e.g., gautam@dtbrand.in" required>
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label">Phone</label>
                <input type="text" name="phone" class="dt-sec-input" maxlength="20" placeholder="+91 88906 39215">
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label">Role</label>
                <select name="role" class="dt-sec-select" required>
                    <option value="admin">Administrator</option>
                    <option value="manager">Operations Manager</option>
                    <option value="catalog_staff">Catalog Staff</option>
                    <option value="support_staff">Customer Support Staff</option>
                    <option value="staff">Restricted Staff (No Access by Default)</option>
                    <option value="super_admin">Super Admin</option>
                </select>
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label">Password</label>
                <input type="password" name="password" class="dt-sec-input" minlength="8" maxlength="72" aria-describedby="createPasswordLimit" required>
                <small id="createPasswordLimit">Use 8–72 bytes; the configured bcrypt password hash has a 72-byte limit.</small>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
                <button type="button" onclick="dtCloseModal('modalCreateUser')" class="dt-btn-pale">Cancel</button>
                <button type="submit" class="dt-btn-gold">Create Account</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Edit Admin User -->
<div id="modalEditUser" class="dt-modal">
    <div class="dt-modal-content">
        <div class="dt-modal-header">
            <h3 class="dt-modal-title">Edit Staff Account</h3>
            <button type="button" onclick="dtCloseModal('modalEditUser')" class="dt-modal-close">&times;</button>
        </div>
        <form onsubmit="dtSubmitEditUser(event)">
            <input type="hidden" id="edit_user_id" name="id">
            <div class="dt-form-group">
                <label class="dt-form-label">Full Name</label>
                <input type="text" id="edit_name" name="name" class="dt-sec-input" maxlength="150" required>
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label">Email</label>
                <input type="email" id="edit_email" name="email" class="dt-sec-input" maxlength="150" required>
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label">Phone</label>
                <input type="text" id="edit_phone" name="phone" class="dt-sec-input" maxlength="20">
            </div>
            <div class="dt-form-group">
                <label class="dt-form-label">Role</label>
                <select id="edit_role" name="role" class="dt-sec-select" required>
                    <option value="super_admin">Super Admin</option>
                    <option value="admin">Administrator</option>
                    <option value="manager">Operations Manager</option>
                    <option value="catalog_staff">Catalog Staff</option>
                    <option value="support_staff">Customer Support Staff</option>
                    <option value="staff">Restricted Staff</option>
                </select>
                <small id="editRoleSelfNote" hidden>Your signed-in Super Admin role is locked here. Use another active Super Admin account for role changes.</small>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
                <button type="button" onclick="dtCloseModal('modalEditUser')" class="dt-btn-pale">Cancel</button>
                <button type="submit" class="dt-btn-gold">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Reset Password -->
<div id="modalResetPassword" class="dt-modal">
    <div class="dt-modal-content">
        <div class="dt-modal-header">
            <h3 class="dt-modal-title">Reset Password</h3>
            <button type="button" onclick="dtCloseModal('modalResetPassword')" class="dt-modal-close">&times;</button>
        </div>
        <form onsubmit="dtSubmitResetPassword(event)">
            <input type="hidden" id="reset_user_id" name="id">
            <p style="font-size:0.85rem; color:#475569; margin-bottom:16px;">
                Resetting password for: <strong id="reset_user_name_label"></strong>.
            </p>
            <div class="dt-form-group">
                <label class="dt-form-label">New Password (Min 8 Characters)</label>
                <input type="password" id="reset_password" name="password" class="dt-sec-input" minlength="8" maxlength="72" aria-describedby="resetPasswordLimit" required>
                <small id="resetPasswordLimit">Use 8–72 bytes; the configured bcrypt password hash has a 72-byte limit.</small>
            </div>
            <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:20px;">
                <button type="button" onclick="dtCloseModal('modalResetPassword')" class="dt-btn-pale">Cancel</button>
                <button type="submit" class="dt-btn-gold">Update Password</button>
            </div>
        </form>
    </div>
</div>

<script src="/admin/assets/js/admin.js?v=<?= @filemtime(__DIR__ . '/../assets/js/admin.js') ?: '3.2.1' ?>"></script>
<script src="/admin/users/users.js?v=<?= @filemtime(__DIR__ . '/users.js') ?: '3.2.1' ?>"></script>
<script>
function filterUserTable() {
    var q = document.getElementById('userSearchInput').value.toLowerCase();
    var rows = document.querySelectorAll('#adminUsersTable tbody tr');
    rows.forEach(function(r) {
        var text = r.textContent.toLowerCase();
        r.style.display = text.indexOf(q) !== -1 ? '' : 'none';
    });
}
</script>
</body>
</html>
