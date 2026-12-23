<?php
/**
 * test_unit_admin_security.php — Comprehensive Unit Test Suite for Admin Security Suite
 * DT Brand's & Jai Hanuman Tex — Section 34: Admin Users / Roles / Permissions
 */

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/AdminSecurityManager.php';

use DTBrand\Database;
use DTBrand\AdminSecurityManager;

$testsPassed = 0;
$testsFailed = 0;

function it(string $description, bool $condition): void
{
    global $testsPassed, $testsFailed;
    if ($condition) {
        $testsPassed++;
        echo "  [PASS] {$description}\n";
    } else {
        $testsFailed++;
        echo "  [FAIL] {$description}\n";
    }
}

echo "\n======================================================================\n";
echo "  DT BRAND'S & JAI HANUMAN TEX — SECTION 34 ADMIN SECURITY SUITE TESTS\n";
echo "======================================================================\n\n";

// ── TEST GROUP 1: MANAGER INSTANTIATION & STRUCTURE ──
echo "--- 1. Manager Instantiation & Architecture ---\n";
$manager = AdminSecurityManager::getInstance();
it("AdminSecurityManager singleton instantiation", $manager instanceof AdminSecurityManager);
it("AdminSecurityManager defined modules count is 14", count(AdminSecurityManager::MODULES) === 14);
it("AdminSecurityManager defined actions count is 18", count(AdminSecurityManager::ACTIONS) === 18);

// Verify required actions from Master Specification Section 34
$requiredActions = [
    'view', 'create', 'edit', 'delete', 'archive', 'restore', 'import', 'export',
    'approve', 'publish', 'adjust_stock', 'adjust_balance', 'manage_expenses', 'refund', 'manage_users', 'manage_settings',
    'manage_integrations', 'view_logs'
];
$actionsCatalog = array_keys(AdminSecurityManager::ACTIONS);
foreach ($requiredActions as $act) {
    it("Action '{$act}' is registered in actions catalog", in_array($act, $actionsCatalog, true));
}

// ── TEST GROUP 2: PERMISSION ENGINE & SUPER-ADMIN EXPLICIT BYPASS ──
echo "\n--- 2. Permission Engine & Super-Admin Explicit Bypass ---\n";
it("Super Admin has unrestricted bypass on products:delete", $manager->hasPermission('super_admin', 'products', 'delete') === true);
it("Super Admin has unrestricted bypass on system:manage_settings", $manager->hasPermission('super_admin', 'system', 'manage_settings') === true);
it("Super Admin has unrestricted bypass on users:manage_users", $manager->hasPermission('super_admin', 'users', 'manage_users') === true);
it("Super Admin has unrestricted bypass on reports:export", $manager->hasPermission('super_admin', 'reports', 'export') === true);

// Standard role permissions
it("Admin role has permission products:create", $manager->hasPermission('admin', 'products', 'create') === true);
it("Admin role has permission orders:refund", $manager->hasPermission('admin', 'orders', 'refund') === true);
it("Admin role denied users:manage_users", $manager->hasPermission('admin', 'users', 'manage_users') === false);
it("Admin role needs an explicit grant for system:manage_settings", $manager->hasPermission('admin', 'system', 'manage_settings') === false);
it("Admin role may approve manually verified payments", $manager->hasPermission('admin', 'payments', 'approve') === true);
it("Admin role may record reasoned customer balance adjustments", $manager->hasPermission('admin', 'customers', 'adjust_balance') === true);
it("Admin role may manage operating expenses", $manager->hasPermission('admin', 'reports', 'manage_expenses') === true);
it("Operations Manager cannot manage operating expenses by default", $manager->hasPermission('manager', 'reports', 'manage_expenses') === false);
it("Operations Manager cannot adjust customer balances by default", $manager->hasPermission('manager', 'customers', 'adjust_balance') === false);
it("Operations Manager has permission inventory:adjust_stock", $manager->hasPermission('manager', 'inventory', 'adjust_stock') === true);
it("Operations Manager denied products:delete", $manager->hasPermission('manager', 'products', 'delete') === false);
it("Catalog Staff has permission products:create", $manager->hasPermission('catalog_staff', 'products', 'create') === true);
it("Catalog Staff denied payments:refund", $manager->hasPermission('catalog_staff', 'payments', 'refund') === false);
it("Support Staff has permission reviews:approve", $manager->hasPermission('support_staff', 'reviews', 'approve') === true);
it("Support Staff denied system:manage_settings", $manager->hasPermission('support_staff', 'system', 'manage_settings') === false);
it("Support Staff can view reports but cannot export them", $manager->hasPermission('support_staff', 'reports', 'view') && !$manager->hasPermission('support_staff', 'reports', 'export'));
it("Restricted Staff starts with no module access", $manager->hasPermission('staff', 'products', 'view') === false && $manager->getRolePermissions('staff') === []);

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $permissionPdo = new PDO('sqlite::memory:');
    $permissionPdo->exec('CREATE TABLE admin_role_permissions (role_slug TEXT, module TEXT, action TEXT)');
    $permissionPdo->exec('CREATE TABLE security_events (id INTEGER PRIMARY KEY AUTOINCREMENT, category TEXT, severity TEXT, actor_id INTEGER, actor_name TEXT, description TEXT, metadata_json TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT)');
    Database::setPdo($permissionPdo, false);
    $permissionManager = new AdminSecurityManager($permissionPdo);
    $emptyMatrixSaved = $permissionManager->saveRolePermissions('manager', []);
    it("Saving an empty role matrix succeeds", $emptyMatrixSaved['success'] === true);
    it("Role permission save records its security event before commit", (int)$permissionPdo->query("SELECT COUNT(*) FROM security_events WHERE category = 'security_policy'")->fetchColumn() === 1);
    it("An explicitly empty role matrix revokes baseline permissions", !$permissionManager->hasPermission('manager', 'orders', 'view'));
    it("An explicitly empty role matrix renders with no permissions", $permissionManager->getRolePermissions('manager') === []);
    $expenseManagerOnly = $permissionManager->saveRolePermissions('manager', ['reports' => ['manage_expenses']]);
    it("Expense manager permission does not imply CSV export access", ($expenseManagerOnly['success'] ?? false) === true && $permissionManager->hasPermission('manager', 'reports', 'manage_expenses') && !$permissionManager->hasPermission('manager', 'reports', 'export'));
    $expenseManagerAndExport = $permissionManager->saveRolePermissions('manager', ['reports' => ['manage_expenses', 'export']]);
    it("Expense export permission is granted independently in the role matrix", ($expenseManagerAndExport['success'] ?? false) === true && $permissionManager->hasPermission('manager', 'reports', 'manage_expenses') && $permissionManager->hasPermission('manager', 'reports', 'export'));
    $badMatrix = $permissionManager->saveRolePermissions('manager', ['unknown_module' => ['view']]);
    it("Unsupported module grants are rejected", ($badMatrix['success'] ?? true) === false);
    $superMatrix = $permissionManager->saveRolePermissions('super_admin', []);
    it("The Super Admin permission matrix is immutable", ($superMatrix['success'] ?? true) === false && $permissionManager->hasPermission('super_admin', 'system', 'manage_settings'));
    $settingsGrant = $permissionManager->saveRolePermissions('manager', ['system' => ['view_logs', 'manage_settings']]);
    it("A custom settings grant is honored for a non-admin staff role", ($settingsGrant['success'] ?? false) === true && $permissionManager->hasPermission('manager', 'system', 'manage_settings'));
    $permissionPdo->exec("CREATE TRIGGER reject_role_audit BEFORE INSERT ON security_events WHEN NEW.category = 'security_policy' BEGIN SELECT RAISE(FAIL, 'audit rejected'); END");
    $auditRejectedSave = $permissionManager->saveRolePermissions('manager', ['orders' => ['view']]);
    $retainedGrantCount = (int)$permissionPdo->query("SELECT COUNT(*) FROM admin_role_permissions WHERE role_slug = 'manager'")->fetchColumn();
    it("Role matrix is rolled back when its security event cannot be persisted", ($auditRejectedSave['success'] ?? true) === false && ($auditRejectedSave['error'] ?? '') === 'persistence_failed' && $retainedGrantCount === 2 && $permissionManager->hasPermission('manager', 'system', 'manage_settings'));
}

$adminPerms = $manager->getRolePermissions('admin');
it("getRolePermissions('admin') returns array of module permissions", is_array($adminPerms) && !empty($adminPerms));
it("getRolePermissions('admin') includes products module", isset($adminPerms['products']));

// ── TEST GROUP 3: ADMIN USERS ROSTER & GOVERNANCE ──
echo "\n--- 3. Admin Users Roster & Governance ---\n";
Database::setPdo(null, true);
$users = $manager->getAdminUsers();
it("getAdminUsers returns non-empty list of staff accounts", is_array($users) && count($users) > 0);
$firstUser = $users[0];
it("First user has expected fields (id, name, email, role, status)", 
    isset($firstUser['id'], $firstUser['name'], $firstUser['email'], $firstUser['role'], $firstUser['status'])
);
it("First user role is super_admin (highest privilege first)", $firstUser['role'] === 'super_admin');
it("Mock account roster is explicitly marked as demo", $manager->getReadStatus('admin_users') === 'demo');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $brokenReadPdo = new PDO('sqlite::memory:');
    Database::setPdo($brokenReadPdo, false);
    $brokenReadManager = new AdminSecurityManager($brokenReadPdo);
    it("Account roster query failure returns no sample staff and exposes query_error", $brokenReadManager->getAdminUsers() === [] && $brokenReadManager->getReadStatus('admin_users') === 'query_error');
    it("Session query failure returns no sample devices and exposes query_error", $brokenReadManager->getActiveSessions() === [] && $brokenReadManager->getActiveSessionsReadStatus() === 'query_error');
    it("Login audit query failure returns no sample rows and exposes query_error", $brokenReadManager->getLoginAudit() === [] && $brokenReadManager->getReadStatus('login_audit') === 'query_error');
    it("Login statistics query failure returns zero values with query_error", $brokenReadManager->getLoginStats() === ['total' => 0, 'success_24h' => 0, 'failed_24h' => 0, 'unique_ips_24h' => 0] && $brokenReadManager->getReadStatus('login_stats') === 'query_error');
    it("Security event query failure returns no sample incidents and exposes query_error", $brokenReadManager->getSecurityEvents() === [] && $brokenReadManager->getReadStatus('security_events') === 'query_error');

    $emptyAuditPdo = new PDO('sqlite::memory:');
    $emptyAuditPdo->exec('CREATE TABLE admin_login_audit (id INTEGER PRIMARY KEY, status TEXT, created_at TEXT, ip_address TEXT)');
    Database::setPdo($emptyAuditPdo, false);
    $emptyAuditManager = new AdminSecurityManager($emptyAuditPdo);
    it("Empty persistent login audit stays at zero instead of fabricated statistics", $emptyAuditManager->getLoginStats() === ['total' => 0, 'success_24h' => 0, 'failed_24h' => 0, 'unique_ips_24h' => 0] && $emptyAuditManager->getReadStatus('login_stats') === 'database');

    Database::setPdo(null, false);
    $unavailableReadManager = new AdminSecurityManager(null);
    it("Unavailable account storage returns no demo roster", $unavailableReadManager->getAdminUsers() === [] && $unavailableReadManager->getReadStatus('admin_users') === 'unavailable');
    it("Unavailable session storage returns no demo sessions", $unavailableReadManager->getActiveSessions() === [] && $unavailableReadManager->getActiveSessionsReadStatus() === 'unavailable');
    Database::setPdo(null, true);
}

// Validation tests
$invalidCreate = $manager->createAdminUser(['name' => '', 'email' => 'bad'], 'Test Admin');
it("createAdminUser rejects empty name/invalid email", $invalidCreate['success'] === false);

$shortPass = $manager->createAdminUser(['name' => 'Rajesh', 'email' => 'rajesh@dtbrand.in', 'password' => 'short'], 'Test Admin');
it("createAdminUser rejects password under 8 characters", $shortPass['success'] === false);
$blankPass = $manager->createAdminUser(['name' => 'Rajesh', 'email' => 'rajesh@dtbrand.in', 'password' => '        '], 'Test Admin');
it("createAdminUser rejects whitespace-only passwords", $blankPass['success'] === false);
$blankReset = $manager->resetUserPassword(1, '        ', 'Test Admin');
it("resetUserPassword rejects whitespace-only passwords", $blankReset['success'] === false);
$longPassword = $manager->createAdminUser(['name' => 'Long Password', 'email' => 'long-password@example.test', 'password' => str_repeat('p', 73)], 'Test Admin');
it("createAdminUser rejects passwords beyond bcrypt's 72-byte input limit", ($longPassword['error'] ?? '') === 'invalid_input');
$longResetPassword = $manager->resetUserPassword(1, str_repeat('p', 73), 'Test Admin');
it("resetUserPassword rejects passwords beyond bcrypt's 72-byte input limit", ($longResetPassword['error'] ?? '') === 'invalid_input');
$longName = $manager->createAdminUser(['name' => str_repeat('N', 151), 'email' => 'long-name@example.test', 'password' => 'valid-password'], 'Test Admin');
it("createAdminUser enforces the users.name column limit", ($longName['error'] ?? '') === 'invalid_input');
$longPhone = $manager->createAdminUser(['name' => 'Long Phone', 'email' => 'long-phone@example.test', 'phone' => str_repeat('1', 21), 'password' => 'valid-password'], 'Test Admin');
it("createAdminUser enforces the users.phone column limit", ($longPhone['error'] ?? '') === 'invalid_input');
$arrayName = $manager->createAdminUser(['name' => ['bad'], 'email' => 'array-name@example.test', 'password' => 'valid-password'], 'Test Admin');
it("createAdminUser rejects array-valued fields without casting warnings", ($arrayName['error'] ?? '') === 'invalid_input');
$longUpdateName = $manager->updateAdminUser(1, ['name' => str_repeat('N', 151), 'email' => 'staff@example.test']);
it("updateAdminUser enforces the users.name column limit", ($longUpdateName['error'] ?? '') === 'invalid_input');
$unicodeName = $manager->createAdminUser(['name' => str_repeat('स', 50), 'email' => 'unicode-name@example.test', 'password' => 'valid-password'], 'Test Admin');
it("Account name limits count UTF-8 characters instead of rejecting valid multibyte text by byte size", ($unicodeName['error'] ?? '') === 'storage_unavailable');

$unsupportedRoleCreate = $manager->createAdminUser([
    'name' => 'Role Test', 'email' => 'role-test@example.invalid', 'password' => 'valid-password-123', 'role' => 'owner'
], 'Test Admin');
it("createAdminUser rejects roles outside the canonical role catalog", $unsupportedRoleCreate['success'] === false);

$unsupportedRoleUpdate = $manager->updateAdminUser(1, [
    'name' => 'Role Test', 'email' => 'role-test@example.invalid', 'role' => 'owner'
], 'Test Admin');
it("updateAdminUser rejects roles outside the canonical role catalog", $unsupportedRoleUpdate['success'] === false);
$mockMutation = $manager->createAdminUser(['name' => 'No Persist', 'email' => 'no-persist@example.test', 'password' => 'valid-password', 'role' => 'staff']);
it("createAdminUser refuses mock-mode account creation", ($mockMutation['success'] ?? true) === false && ($mockMutation['error'] ?? '') === 'storage_unavailable');
$mockPermissionSave = $manager->saveRolePermissions('manager', []);
it("saveRolePermissions refuses mock-mode policy changes", ($mockPermissionSave['success'] ?? true) === false && ($mockPermissionSave['error'] ?? '') === 'storage_unavailable');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $createUserPdo = new PDO('sqlite::memory:');
    $createUserPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $createUserPdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, phone TEXT, password_hash TEXT, role TEXT, status TEXT, last_login TEXT, created_at TEXT)');
    $createUserPdo->exec('CREATE TABLE security_events (id INTEGER PRIMARY KEY AUTOINCREMENT, category TEXT, severity TEXT, actor_id INTEGER, actor_name TEXT, description TEXT, metadata_json TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT)');
    Database::setPdo($createUserPdo, false);
    $createUserManager = new AdminSecurityManager($createUserPdo);
    $createUserPassword = 'CreateStaffAccount!73';
    $createdAdmin = $createUserManager->createAdminUser([
        'name' => 'SQLite Test Staff', 'email' => 'sqlite-staff@example.test', 'phone' => '+91 90000 12345',
        'password' => $createUserPassword, 'role' => 'catalog_staff'
    ], 'Test Owner');
    $createdRow = $createUserPdo->query("SELECT * FROM users WHERE email = 'sqlite-staff@example.test'")->fetch(PDO::FETCH_ASSOC);
    it("createAdminUser writes a persistent account with a valid password hash", !empty($createdAdmin['success']) && (int)($createdRow['id'] ?? 0) > 0 && password_verify($createUserPassword, (string)($createdRow['password_hash'] ?? '')));
    it("createAdminUser records an account-created security event", (int)$createUserPdo->query("SELECT COUNT(*) FROM security_events WHERE category = 'account_created'")->fetchColumn() === 1);
    $duplicateAdmin = $createUserManager->createAdminUser([
        'name' => 'Duplicate Staff', 'email' => 'sqlite-staff@example.test', 'password' => $createUserPassword, 'role' => 'staff'
    ]);
    it("createAdminUser rejects duplicate emails without creating another account", empty($duplicateAdmin['success']) && (int)$createUserPdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 1);
    Database::setPdo(null, true);
}

$rolePage = (string)file_get_contents(__DIR__ . '/../admin/users/admins.php');
it("Staff role form includes catalog, support, and restricted staff roles", str_contains($rolePage, 'value="catalog_staff"') && str_contains($rolePage, 'value="support_staff"') && str_contains($rolePage, 'value="staff"'));
$usersApi = (string)file_get_contents(__DIR__ . '/../api/users.php');
it("Legacy account API delegates role, password, status, and delete mutations to the audited manager", str_contains($usersApi, '$manager->updateAdminUser(') && str_contains($usersApi, '$manager->resetUserPassword(') && str_contains($usersApi, '$manager->setUserStatus(') && str_contains($usersApi, '$manager->deleteAdminUser(') && !str_contains($usersApi, 'UPDATE users SET password_hash'));
it("Both account APIs block signed-in Super Admin self-demotion and self-deactivation", str_contains($usersApi, 'self_role_change') && str_contains($usersApi, 'self_deactivation') && str_contains((string)file_get_contents(__DIR__ . '/../api/admin_security.php'), 'self_role_change') && str_contains((string)file_get_contents(__DIR__ . '/../api/admin_security.php'), 'self_deactivation'));
it("Both account screens hide self-status toggles and lock the signed-in account role field", substr_count($rolePage, 'Current account') > 0 && str_contains($rolePage, 'data-current-admin-id') && str_contains($rolePage, 'editRoleSelfNote') && str_contains((string)file_get_contents(__DIR__ . '/../admin/users/index.php'), 'data-current-admin-id') && str_contains((string)file_get_contents(__DIR__ . '/../admin/users/index.php'), 'editRoleSelfNote') && str_contains((string)file_get_contents(__DIR__ . '/../admin/users/users.js'), 'roleSelect.disabled = isSignedInAccount'));
$sessionsPageSource = (string)file_get_contents(__DIR__ . '/../admin/users/sessions.php');
it("Session page revocation uses database row IDs and does not embed session tokens in the DOM", str_contains($sessionsPageSource, 'dtRevokeSession(<?php echo (int)$s[\'id\']; ?>)') && !str_contains($sessionsPageSource, '$s[\'session_id\']'));
it("Session page idle/absolute timeout text uses the shared timeout configuration", str_contains($sessionsPageSource, '$idleTimeoutHours') && str_contains($sessionsPageSource, '$absoluteTimeoutHours') && str_contains((string)file_get_contents(__DIR__ . '/../config/session.php'), 'DT_SESSION_IDLE_TIMEOUT_SECONDS') && str_contains((string)file_get_contents(__DIR__ . '/../config/session.php'), 'DT_SESSION_ABSOLUTE_TIMEOUT_SECONDS'));
it("Both staff roster pages label demo and unavailable counts instead of claiming a live zero", str_contains($rolePage, '$accountRosterBadge') && str_contains((string)file_get_contents(__DIR__ . '/../admin/users/index.php'), '$accountRosterBadge') && str_contains($rolePage, 'Accounts Unavailable') && str_contains($rolePage, 'Demo Accounts'));

foreach (['upload.php' => 'upload media', 'media/delete.php' => 'delete media files'] as $mediaEndpoint => $intent) {
    $mediaApiSource = (string)file_get_contents(__DIR__ . '/../api/' . $mediaEndpoint);
    it("Media API {$mediaEndpoint} validates CSRF after admin authorization", str_contains($mediaApiSource, 'dt_api_require_admin(') && str_contains($mediaApiSource, 'dt_api_require_csrf();'));
}
$mediaCallers = [
    '../admin/media/upload.php', '../admin/media/gallery.php', '../admin/products/assets/js/product-gallery.js',
    '../admin/products/assets/js/categories.js', '../admin/products/media/upload.php', '../admin/products/media/index.php'
];
foreach ($mediaCallers as $callerPath) {
    $mediaCallerSource = (string)file_get_contents(__DIR__ . '/' . $callerPath);
    it("Media caller {$callerPath} uses dtAdminFetch", !str_contains($mediaCallerSource, "fetch('/api/upload.php'") && !str_contains($mediaCallerSource, "fetch('/api/media/delete.php'"));
}

$shippingProbeSource = (string)file_get_contents(__DIR__ . '/../api/shipping/test.php');
it('Shipping webhook probe is POST-only and validates CSRF', str_contains($shippingProbeSource, "!== 'POST'") && str_contains($shippingProbeSource, 'dt_api_require_csrf();'));

$dbOptimizeSource = (string)file_get_contents(__DIR__ . '/../api/db_optimize.php');
it('Database optimizer rejects non-POST methods', str_contains($dbOptimizeSource, "!== 'POST'") && str_contains($dbOptimizeSource, 'http_response_code(405);'));
it('Database optimizer validates CSRF after admin authorization', str_contains($dbOptimizeSource, "dt_api_require_admin('optimize database tables');") && str_contains($dbOptimizeSource, 'dt_api_require_csrf();'));
$dbHealthSource = (string)file_get_contents(__DIR__ . '/../api/db_health.php');
it('Database health endpoint remains read-only', str_contains($dbHealthSource, "!== 'GET'") && !str_contains($dbHealthSource, 'dt_api_require_csrf'));

$backupApiSource = (string)file_get_contents(__DIR__ . '/../api/system/backup.php');
it('Database backup API validates CSRF for POST mutations', str_contains($backupApiSource, "dt_api_require_admin('manage database backups');") && str_contains($backupApiSource, 'dt_api_require_csrf();'));
it('Database backup download and verification accept only canonical snapshot files', str_contains($backupApiSource, "/^dt_snapshot_[A-Za-z0-9_]+\\.sql$/") && str_contains($backupApiSource, 'dirname($realFile) !== $realDir') && str_contains($backupApiSource, 'verifySnapshot($name)'));
it('Existing backup downloads and verification do not require a live database connection', strpos($backupApiSource, "if (\$method === 'POST'") < strpos($backupApiSource, 'Database unreachable — no snapshot possible.'));
$backupDownloadSource = (string)file_get_contents(__DIR__ . '/../api/backup_download.php');
it('Dedicated backup download enforces canonical backup directory containment', str_contains($backupDownloadSource, 'dirname($realPath) !== $realDir'));
$backupPageSource = (string)file_get_contents(__DIR__ . '/../admin/system/backups.php');
it('Backup download client validates SQL responses and reports server errors in the admin page', str_contains($backupPageSource, 'sysDownloadBackup(') && str_contains($backupPageSource, "contentType.indexOf('application/sql') === -1") && !str_contains($backupPageSource, 'href="/api/backup_download.php?file='));
$systemManagerSource = (string)file_get_contents(__DIR__ . '/../src/SystemManager.php');
it('Application cache purge rejects symlink directories, symlink entries, and paths outside the app root', str_contains($systemManagerSource, "if (is_link(\$cacheDir))") && str_contains($systemManagerSource, "dirname(\$realCacheDir) !== \$expectedParent") && str_contains($systemManagerSource, '$entry->isLink() || is_link($path)') && str_contains($systemManagerSource, '!str_starts_with($realFile, $pathPrefix)'));
$clearLogsStart = strpos($systemManagerSource, 'public function clearLogs(');
$clearLogsEnd = strpos($systemManagerSource, '// =========================================================================', $clearLogsStart === false ? 0 : $clearLogsStart);
$clearLogsSource = $clearLogsStart !== false && $clearLogsEnd !== false ? substr($systemManagerSource, $clearLogsStart, $clearLogsEnd - $clearLogsStart) : '';
it('System log purge rejects symlinked or out-of-root error-log paths before deleting database logs', str_contains($clearLogsSource, 'is_link($errorLogPath)') && str_contains($clearLogsSource, 'dirname($errorLogTarget) !== $applicationRoot') && strpos($clearLogsSource, "if (is_link(\$errorLogPath))") < strpos($clearLogsSource, "DELETE FROM `system_logs`"));
it('Cron execution lock validates storage containment, directory permissions, and the opened lock-file inode', str_contains($systemManagerSource, 'if (is_link($storagePath)) return false;') && str_contains($systemManagerSource, 'dirname($realLockDir) !== $realStorage') && str_contains($systemManagerSource, '(($before[\'mode\'] & 0170000) !== 0100000)') && str_contains($systemManagerSource, '$opened[\'dev\'] !== $after[\'dev\'] || $opened[\'ino\'] !== $after[\'ino\']'));
it('System dangerous-operation re-authentication is rate-limited per admin and peer IP', str_contains($systemManagerSource, "RateLimiter::check('admin_dangerous_reauth', \$reauthKey, 5, 15)") && str_contains($systemManagerSource, "RateLimiter::clear('admin_dangerous_reauth', \$reauthKey)") && substr_count((string)file_get_contents(__DIR__ . '/../api/system.php'), "http_response_code((int)(\$verify['http_status'] ?? 403));") === 4);
it('Snapshot verifier requires canonical names, CREATE TABLE content, and a completion marker', str_contains($systemManagerSource, "^dt_snapshot_[A-Za-z0-9_]+\\.sql$") && str_contains($systemManagerSource, 'stripos(') && str_contains($systemManagerSource, 'CREATE TABLE') && str_contains($systemManagerSource, "SET FOREIGN_KEY_CHECKS=1;"));
$dashboardBackupSource = (string)file_get_contents(__DIR__ . '/../admin/assets/js/admin.js');
it('Dashboard backup caller uses dtAdminFetch', str_contains($dashboardBackupSource, "window.dtAdminFetch('/api/system/backup.php'") && !str_contains($dashboardBackupSource, "fetch('/api/system/backup.php'"));

$variantsApiSource = (string)file_get_contents(__DIR__ . '/../api/variants.php');
it('Variants API authorizes each write action and validates CSRF', str_contains($variantsApiSource, "'delete' => 'delete product variants'") && str_contains($variantsApiSource, 'dt_api_require_admin($permissionIntent);') && str_contains($variantsApiSource, 'dt_api_require_csrf();'));

$productWriteApiSource = (string)file_get_contents(__DIR__ . '/../api/products.php');
it('Product API authorizes write actions and validates CSRF', str_contains($productWriteApiSource, '$productPermissionIntent = match ($action)') && str_contains($productWriteApiSource, 'dt_api_require_admin($productPermissionIntent);') && str_contains($productWriteApiSource, 'dt_api_require_csrf();'));
$productImportApiSource = (string)file_get_contents(__DIR__ . '/../api/products/import.php');
it('Product import API validates CSRF after admin authorization', str_contains($productImportApiSource, "dt_api_require_admin('import products');") && str_contains($productImportApiSource, 'dt_api_require_csrf();'));
$productCallersClean = true;
$productIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/admin', FilesystemIterator::SKIP_DOTS));
foreach ($productIterator as $productCaller) {
    if (!$productCaller->isFile() || !in_array(strtolower($productCaller->getExtension()), ['php', 'js'], true)) continue;
    $callerSource = (string)file_get_contents($productCaller->getPathname());
    if (str_contains($callerSource, "fetch('/api/products.php',") || str_contains($callerSource, "fetch('/api/products/import.php'")) $productCallersClean = false;
}
it('Admin product mutation callers use the CSRF fetch helper', $productCallersClean);

foreach (['admin_save.php' => 'manage integrations', 'test_webhook.php' => 'simulate payment webhook'] as $paymentApi => $intent) {
    $paymentApiSource = (string)file_get_contents(__DIR__ . '/../api/payment/' . $paymentApi);
    it("Payment API {$paymentApi} validates CSRF", str_contains($paymentApiSource, 'dt_api_require_csrf(') && str_contains($paymentApiSource, 'dt_api_require_admin('));
}
$paymentSaveApiSource = (string)file_get_contents(__DIR__ . '/../api/payment/admin_save.php');
it('Payment settings save response never returns gateway configuration secrets', !str_contains($paymentSaveApiSource, "'gateway' => PaymentManager::getGateway"));
$paymentSettingsSource = (string)file_get_contents(__DIR__ . '/../admin/settings/payment.php');
it('Payment settings caller sends CSRF for the real save action and exposes no fake simulation action', substr_count($paymentSettingsSource, 'X-CSRF-Token') >= 1 && !str_contains($paymentSettingsSource, 'simulate_webhook'));

$settingsApiSource = (string)file_get_contents(__DIR__ . '/../api/settings.php');
it('Settings API validates CSRF and applies field-specific store/CMS RBAC for POST writes', str_contains($settingsApiSource, "dt_api_require_admin('change store settings', 'system');") && str_contains($settingsApiSource, "dt_api_require_admin('publish public CMS contact and about content', 'marketing');") && str_contains($settingsApiSource, 'dt_api_require_csrf();'));
$settingsSharedSource = (string)file_get_contents(__DIR__ . '/../admin/settings/_shared.php');
it('Shared settings save helper attaches CSRF token', str_contains($settingsSharedSource, "window.dtAdminFetch('/api/settings.php'") && !str_contains($settingsSharedSource, "fetch('/api/settings.php'"));
$contactSettingsCaller = (string)file_get_contents(__DIR__ . '/../admin/cms/contact.php');
$aboutSettingsCaller = (string)file_get_contents(__DIR__ . '/../admin/cms/about.php');
it('Contact and About CMS settings callers attach CSRF tokens', str_contains($contactSettingsCaller, "window.dtAdminFetch('/api/settings.php'") && !str_contains($contactSettingsCaller, "fetch('/api/settings.php'") && str_contains($aboutSettingsCaller, "window.dtAdminFetch('/api/settings.php'") && !str_contains($aboutSettingsCaller, "fetch('/api/settings.php'"));
it('Settings API limits reads and writes to explicit store, shipping, and CMS editor keys', str_contains($settingsApiSource, '$settingsEditorKeys = [') && str_contains($settingsApiSource, '!in_array($key, $settingsEditorKeys, true)') && str_contains($settingsApiSource, 'in_array($singleKey, $settingsEditorKeys, true)') && str_contains($settingsApiSource, 'in_array($r[\'key_name\'], $settingsEditorKeys, true)') && str_contains($settingsApiSource, 'One or more settings fields are unsupported.') && str_contains($settingsApiSource, "'maintenance_mode'") === false);

$ordersApiSource = str_replace("\r\n", "\n", (string)file_get_contents(__DIR__ . '/../api/orders.php'));
it('Order shipping and billing address mutation validates CSRF', str_contains($ordersApiSource, "dt_api_require_admin('update order shipping and billing addresses');") && str_contains($ordersApiSource, "dt_api_require_admin('update order shipping and billing addresses');\n            dt_api_require_csrf(") && str_contains($ordersApiSource, 'shipping_pincode') && str_contains($ordersApiSource, 'billing_pincode'));
foreach (['../admin/orders/assets/js/order-view.js', '../admin/shipping/tracking.php'] as $orderCaller) {
    $orderCallerSource = (string)file_get_contents(__DIR__ . '/' . $orderCaller);
    it("Order caller {$orderCaller} uses dtAdminFetch", str_contains($orderCallerSource, "window.dtAdminFetch('/api/orders.php'") && !str_contains($orderCallerSource, "fetch('/api/orders.php',"));
}
$orderCreateSource = (string)file_get_contents(__DIR__ . '/../admin/orders/create.php');
it('Order creation caller sends CSRF header', str_contains($orderCreateSource, 'X-CSRF-Token'));

$shippingApiSource = (string)file_get_contents(__DIR__ . '/../api/shipping.php');
it('Shipping API validates CSRF for rate, zone, carrier-test, and exception writes', substr_count($shippingApiSource, 'dt_api_require_csrf();') === 4);
foreach (['zones.php', 'rates.php', 'exceptions.php'] as $shippingPage) {
    $shippingPageSource = (string)file_get_contents(__DIR__ . '/../admin/shipping/' . $shippingPage);
    it("Shipping page {$shippingPage} uses dtAdminFetch for mutations", str_contains($shippingPageSource, 'window.dtAdminFetch(') && !str_contains($shippingPageSource, "fetch('/api/shipping.php',") && !str_contains($shippingPageSource, "fetch('/api/shipping.php?action=update_rates'") && !str_contains($shippingPageSource, "fetch('/api/shipping.php?action=test_carrier'"));
}
$shippingMethodsSource = (string)file_get_contents(__DIR__ . '/../admin/shipping/methods.php');
it('Shipping methods page clearly presents read-only carrier configuration while connectors are unavailable', str_contains($shippingMethodsSource, 'Carrier APIs not connected') && str_contains($shippingMethodsSource, 'not connected') && !str_contains($shippingMethodsSource, "fetch('/api/shipping.php"));

$reviewApiSource = (string)file_get_contents(__DIR__ . '/../api/reviews.php');
it('Review API validates CSRF for admin writes and public review submissions', substr_count($reviewApiSource, 'dt_api_require_csrf(') === 4 && str_contains($reviewApiSource, 'Customer Review Submission'));
foreach (['../admin/reviews/index.php', '../admin/reviews/pending.php', '../admin/reviews/approved.php', '../admin/reviews/rejected.php', '../admin/products/reviews/index.php', '../admin/products/reviews/pending.php'] as $reviewPage) {
    $reviewPageSource = (string)file_get_contents(__DIR__ . '/' . $reviewPage);
    it("Review page {$reviewPage} uses the CSRF fetch helper for writes", str_contains($reviewPageSource, "window.dtAdminFetch('/api/reviews.php',") && !str_contains($reviewPageSource, "fetch('/api/reviews.php',"));
}

$notificationApiSource = (string)file_get_contents(__DIR__ . '/../api/notifications.php');
it('Notification API rejects mutations over GET and validates CSRF for writes', str_contains($notificationApiSource, "\$normalizedMethod !== 'POST'") && str_contains($notificationApiSource, "'method_not_allowed'") && str_contains($notificationApiSource, 'dt_api_require_csrf();'));
foreach (['templates.php', 'notifications.js'] as $notificationCaller) {
    $notificationCallerSource = (string)file_get_contents(__DIR__ . '/../admin/notifications/' . $notificationCaller);
    it("Notification caller {$notificationCaller} uses dtAdminFetch", !str_contains($notificationCallerSource, "fetch('/api/notifications.php'") && !str_contains($notificationCallerSource, 'fetch(this.apiBase'));
}

foreach ([
    'customers.php' => "manage customers",
    'customer_notes.php' => 'read or write customer notes',
    'customer_addresses.php' => 'manage customer addresses'
] as $endpoint => $intent) {
    $customerApiSource = (string)file_get_contents(__DIR__ . '/../api/' . $endpoint);
    it("Customer API {$endpoint} validates CSRF on mutations", str_contains($customerApiSource, 'dt_api_require_admin(') && str_contains($customerApiSource, 'dt_api_require_csrf();'));
}
$customerCallers = [
    '../admin/customers/edit.php', '../admin/customers/new.php', '../admin/customers/pending.php',
    '../admin/customers/assets/js/bulk-actions.js', '../admin/customers/assets/js/customer-list.js',
    '../admin/customers/assets/js/customer-status.js', '../admin/customers/assets/js/customer-view.js'
];
foreach ($customerCallers as $callerPath) {
    $callerSource = (string)file_get_contents(__DIR__ . '/' . $callerPath);
    it("Customer caller {$callerPath} uses dtAdminFetch", !str_contains($callerSource, "fetch('/api/customers.php'") && !str_contains($callerSource, 'window.dtAdminFetch || fetch'));
}

$couponApiSource = (string)file_get_contents(__DIR__ . '/../api/coupons.php');
it('Coupon API validates CSRF for admin mutations while preserving public validation', str_contains($couponApiSource, "action !== 'validate'") && str_contains($couponApiSource, 'dt_api_require_csrf();'));
foreach (['coupons.php', 'expired.php'] as $couponPage) {
    $couponPageSource = (string)file_get_contents(__DIR__ . '/../admin/marketing/' . $couponPage);
    it("Coupon page {$couponPage} uses the admin CSRF fetch helper", str_contains($couponPageSource, "window.dtAdminFetch('/api/coupons.php'") && !str_contains($couponPageSource, "fetch('/api/coupons.php'"));
}

$contentApiSource = (string)file_get_contents(__DIR__ . '/../api/content.php');
it('Content API authorizes mutation actions and validates CSRF', str_contains($contentApiSource, '$permissionIntent = match ($action)') && str_contains($contentApiSource, 'dt_api_require_admin($permissionIntent);') && str_contains($contentApiSource, 'dt_api_require_csrf();'));
$contentCallers = [
    '../admin/cms/index.php', '../admin/cms/homepage.php', '../admin/catalogue/components/seo-panel.php',
    '../admin/catalogue/components/merchandising-panel.php', '../admin/catalogue/components/banner-manager.php',
    '../admin/catalogue/banners/reorder.php', '../admin/catalogue/banners/edit.php', '../admin/catalogue/banners/add.php',
    '../admin/catalogue/assets/js/navigation.js'
];
foreach ($contentCallers as $callerPath) {
    $callerSource = (string)file_get_contents(__DIR__ . '/' . $callerPath);
    it("Content API caller {$callerPath} attaches the CSRF token", str_contains($callerSource, "window.dtAdminFetch('/api/content.php'") && !str_contains($callerSource, "fetch('/api/content.php'"));
}

$contentApiSource = (string)file_get_contents(__DIR__ . '/../api/content.php');
it('Content API authorizes mutation actions and validates CSRF', str_contains($contentApiSource, '$permissionIntent = match ($action)') && str_contains($contentApiSource, 'dt_api_require_admin($permissionIntent);') && str_contains($contentApiSource, 'dt_api_require_csrf();'));
$contentCallers = [
    '../admin/cms/index.php', '../admin/cms/homepage.php', '../admin/catalogue/components/seo-panel.php',
    '../admin/catalogue/components/merchandising-panel.php', '../admin/catalogue/components/banner-manager.php',
    '../admin/catalogue/banners/reorder.php', '../admin/catalogue/banners/edit.php', '../admin/catalogue/banners/add.php',
    '../admin/catalogue/assets/js/navigation.js'
];
foreach ($contentCallers as $callerPath) {
    $callerSource = (string)file_get_contents(__DIR__ . '/' . $callerPath);
    it("Content API caller {$callerPath} attaches the CSRF token", str_contains($callerSource, "window.dtAdminFetch('/api/content.php'") && !str_contains($callerSource, "fetch('/api/content.php'"));
}

$attributeApiSource = (string)file_get_contents(__DIR__ . '/../api/attributes.php');
it('Attribute API authorizes write actions and validates CSRF', str_contains($attributeApiSource, '$attributePermissionIntent = match ($action)') && str_contains($attributeApiSource, 'dt_api_require_admin($attributePermissionIntent);') && str_contains($attributeApiSource, 'dt_api_require_csrf();'));
foreach (['index.php', 'values.php'] as $attributePage) {
    $attributePageSource = (string)file_get_contents(__DIR__ . '/../admin/products/attributes/' . $attributePage);
    it("Attribute page {$attributePage} uses the admin CSRF fetch helper", str_contains($attributePageSource, "window.dtAdminFetch('/api/attributes.php'") && !str_contains($attributePageSource, "fetch('/api/attributes.php'"));
}

$categoryApiSource = (string)file_get_contents(__DIR__ . '/../api/categories.php');
it('Category API authorizes write actions and validates CSRF', str_contains($categoryApiSource, '$categoryPermissionIntent = match ($requestedAction)') && str_contains($categoryApiSource, 'dt_api_require_admin($categoryPermissionIntent);') && str_contains($categoryApiSource, 'dt_api_require_csrf();'));
$categoryCallers = [
    '../admin/products/subcategories/index.php', '../admin/products/subcategories/edit.php', '../admin/products/subcategories/add.php',
    '../admin/products/components/product-form.php',
    '../admin/catalogue/assets/js/categories.js', '../admin/products/assets/js/categories.js', '../admin/catalogue/assets/js/catalogue.js',
    '../admin/catalogue/categories/reorder.php'
];
foreach ($categoryCallers as $callerPath) {
    $callerSource = (string)file_get_contents(__DIR__ . '/' . $callerPath);
    it("Category API caller {$callerPath} attaches the CSRF token", str_contains($callerSource, "window.dtAdminFetch('/api/categories.php'") && !str_contains($callerSource, "fetch('/api/categories.php'"));
}
$catalogueSubcategoryReorder = (string)file_get_contents(__DIR__ . '/../admin/catalogue/subcategories/reorder.php');
$catalogueSubcategoryIndex = (string)file_get_contents(__DIR__ . '/../admin/catalogue/subcategories/index.php');
it('Catalogue subcategory reorder page clearly explains ordering is unavailable', str_contains($catalogueSubcategoryReorder, 'Custom subcategory ordering is not available'));
it('Read-only catalogue subcategory pages do not call the category mutation API', !str_contains($catalogueSubcategoryReorder . $catalogueSubcategoryIndex, '/api/categories.php'));

$brandApiSource = (string)file_get_contents(__DIR__ . '/../api/brands.php');
it('Brand API requires CSRF validation for non-GET requests', str_contains($brandApiSource, 'dt_api_require_csrf();') && str_contains($brandApiSource, '$method !== \'GET\''));
foreach (['index.php', 'add.php', 'edit.php'] as $brandPage) {
    $brandPageSource = (string)file_get_contents(__DIR__ . '/../admin/products/brands/' . $brandPage);
    it("Brand page {$brandPage} uses the admin CSRF fetch helper", str_contains($brandPageSource, "window.dtAdminFetch('/api/brands.php'") && !str_contains($brandPageSource, "fetch('/api/brands.php'"));
}

$adminSecuritySource = (string)file_get_contents(__DIR__ . '/../api/admin_security.php');
$legacyUsersSource = (string)file_get_contents(__DIR__ . '/../api/users.php');
$unsafeSecurityError = "'message' => 'An internal error occurred: ' . " . '$e->getMessage()';
$unsafeLegacyError = "'Database error: ' . " . '$e->getMessage()';
it("Admin security API errors do not expose raw exception details", !str_contains($adminSecuritySource, $unsafeSecurityError));
it("Legacy admin-user API errors do not expose database exception details", !str_contains($legacyUsersSource, $unsafeLegacyError));

$rolesList = $manager->getRoles();
it("getRoles returns all 6 supported administrative roles", is_array($rolesList) && count($rolesList) === 6);
$roleSlugs = array_column($rolesList, 'slug');
it("Roles include 'super_admin'", in_array('super_admin', $roleSlugs, true));
it("Roles include 'admin'", in_array('admin', $roleSlugs, true));
it("Roles include 'manager'", in_array('manager', $roleSlugs, true));
it("Roles include 'catalog_staff'", in_array('catalog_staff', $roleSlugs, true));
it("Roles include 'support_staff'", in_array('support_staff', $roleSlugs, true));
it("Roles include the restricted legacy 'staff' role", in_array('staff', $roleSlugs, true));

// ── TEST GROUP 4: ACTIVE SESSIONS & REVOCATION ──
echo "\n--- 4. Active Sessions & Device Revocation ---\n";
$sessions = $manager->getActiveSessions();
it("getActiveSessions returns list of active sessions", is_array($sessions) && count($sessions) > 0);
it("getActiveSessions exposes whether rows came from the live database", in_array($manager->getActiveSessionsReadStatus(), ['database', 'demo', 'query_error'], true));
$firstSess = $sessions[0];
it("Active session contains public metadata while omitting the secret session_id",
    isset($firstSess['id'], $firstSess['user_name'], $firstSess['ip_address'], $firstSess['device_type']) && !array_key_exists('session_id', $firstSess)
);
it("Device type is properly detected", in_array($firstSess['device_type'], ['desktop', 'mobile', 'tablet'], true));

$fakeSessionId = 'sess_test_' . time();
$manager->recordSession(99, 'Test Staff', 'manager', $fakeSessionId, '127.0.0.1', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)');
$revokeRes = $manager->revokeSession($fakeSessionId, 'Super Admin');
it("revokeSession does not claim success without persistent session storage", $revokeRes === false);

// ── TEST GROUP 5: LOGIN AUDIT LEDGER ──
echo "\n--- 5. Login Audit Ledger & Statistics ---\n";
$manager->recordLoginAttempt('test_staff@dtbrand.in', true, 2, null, '127.0.0.1', 'PHPUnit Test');
$manager->recordLoginAttempt('intruder@unknown.com', false, null, 'user_not_found', '185.10.10.1', 'cURL');

$auditLogs = $manager->getLoginAudit(['limit' => 20]);
it("getLoginAudit returns array of audit records", is_array($auditLogs) && count($auditLogs) > 0);
$firstLog = $auditLogs[0];
it("Audit log record contains attempted_identity, ip_address, status", 
    isset($firstLog['attempted_identity'], $firstLog['ip_address'], $firstLog['status'])
);

$loginStats = $manager->getLoginStats();
it("getLoginStats returns total, success_24h, failed_24h, unique_ips_24h", 
    isset($loginStats['total'], $loginStats['success_24h'], $loginStats['failed_24h'], $loginStats['unique_ips_24h'])
);

// ── TEST GROUP 6: SECURITY EVENTS & THREAT OVERVIEW ──
echo "\n--- 6. Security Events & Threat Forensics ---\n";
$manager->recordSecurityEvent('auth', 'info', 'Test administrator login handshake verified', ['unit_test' => true]);
$manager->recordSecurityEvent('brute_force_alert', 'warning', 'Rate limit threshold reached for IP 192.168.1.1', ['ip' => '192.168.1.1']);

$events = $manager->getSecurityEvents(['limit' => 20]);
it("getSecurityEvents returns list of security events", is_array($events) && count($events) > 0);
$firstEvent = $events[0];
it("Security event contains category, severity, description", 
    isset($firstEvent['category'], $firstEvent['severity'], $firstEvent['description'])
);

$overview = $manager->getSecurityOverview();
it("getSecurityOverview returns comprehensive health dictionary", 
    isset($overview['total_staff'], $overview['active_sessions'], $overview['health_score'], $overview['status_label'])
);
it("Security health score is between 50 and 100", $overview['health_score'] >= 50 && $overview['health_score'] <= 100);

// ── TEST GROUP 7: CSV EXPORT & FORMULA INJECTION PROTECTION ──
echo "\n--- 7. CSV Export & Formula Injection Protection ---\n";
$csvLogin = $manager->exportAuditCsv('login');
it("exportAuditCsv('login') refuses demo or unavailable audit storage", $csvLogin === '');

$csvEvents = $manager->exportAuditCsv('events');
it("exportAuditCsv('events') refuses demo or unavailable audit storage", $csvEvents === '');

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $exportPdo = new PDO('sqlite::memory:');
    $exportPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $exportPdo->exec("CREATE TABLE admin_login_audit (id INTEGER PRIMARY KEY, user_id INTEGER, attempted_identity TEXT, ip_address TEXT, user_agent TEXT, status TEXT, failure_reason TEXT, created_at TEXT)");
    $exportPdo->exec("INSERT INTO admin_login_audit VALUES (1, 1, 'owner@example.test', '192.0.2.1', 'Chrome', 'success', NULL, '2026-12-01 10:00:00'), (2, NULL, 'bad@example.test', '192.0.2.2', 'curl', 'failed_password', 'Bad password', '2026-12-01 10:01:00')");
    $exportPdo->exec("CREATE TABLE security_events (id INTEGER PRIMARY KEY, category TEXT, severity TEXT, actor_id INTEGER, actor_name TEXT, target_type TEXT, target_id TEXT, description TEXT, metadata_json TEXT, ip_address TEXT, user_agent TEXT, created_at TEXT)");
    $exportPdo->exec("INSERT INTO security_events VALUES (1, 'auth', 'info', 1, 'Owner', NULL, NULL, 'Successful login', NULL, '192.0.2.1', 'Chrome', '2026-12-01 10:00:00'), (2, 'brute_force_alert', 'warning', NULL, 'Firewall', NULL, NULL, 'Blocked login probe', NULL, '192.0.2.2', 'curl', '2026-12-01 10:01:00')");
    $extraLogin = $exportPdo->prepare("INSERT INTO admin_login_audit VALUES (?, NULL, ?, '192.0.2.3', 'curl', 'failed_password', 'Bad password', '2026-12-02 10:00:00')");
    $extraEvent = $exportPdo->prepare("INSERT INTO security_events VALUES (?, 'brute_force_alert', 'warning', NULL, 'Firewall', NULL, NULL, ?, NULL, '192.0.2.3', 'curl', '2026-12-02 10:00:00')");
    for ($i = 3; $i <= 107; $i++) {
        $extraLogin->execute([$i, 'blocked-' . $i . '@example.test']);
        $extraEvent->execute([$i, 'Blocked login probe ' . $i]);
    }
    $rateLimitedLogin = $exportPdo->prepare("INSERT INTO admin_login_audit VALUES (108, NULL, 'limited@example.test', '192.0.2.108', 'curl', 'rate_limited', 'Too many attempts', '2026-12-02 10:05:00')");
    $rateLimitedLogin->execute();
    Database::setPdo($exportPdo, false);
    $exportManager = new AdminSecurityManager($exportPdo);
    it('Filtered login record count supports complete-history pagination', $exportManager->countAuditRecords('login', ['status' => 'failed_password']) === 106);
    it('Rate-limited login attempts are queryable by their persisted status', $exportManager->countAuditRecords('login', ['status' => 'rate_limited']) === 1 && ($exportManager->getLoginAudit(['status' => 'rate_limited'])[0]['status'] ?? '') === 'rate_limited');
    it('Filtered security event count supports complete-history pagination', $exportManager->countAuditRecords('events', ['category' => 'brute_force_alert']) === 106);
    it('Security event page offset returns records beyond the first 100', count($exportManager->getSecurityEvents(['category' => 'brute_force_alert', 'limit' => 100, 'offset' => 100])) === 6);
    $filteredLoginCsv = $exportManager->exportAuditCsv('login', ['status' => 'failed_password', 'limit' => 100]);
    it("Login CSV export honors the selected outcome filter", str_contains($filteredLoginCsv, 'bad@example.test') && !str_contains($filteredLoginCsv, 'owner@example.test'));
    it("Login CSV export includes all matching records beyond the 100-row page", substr_count($filteredLoginCsv, "\n") > 100 && str_contains($filteredLoginCsv, 'blocked-107@example.test'));
    $filteredEventCsv = $exportManager->exportAuditCsv('events', ['category' => 'brute_force_alert', 'limit' => 100]);
    it("Security-event CSV export honors the selected category filter", str_contains($filteredEventCsv, 'Blocked login probe') && !str_contains($filteredEventCsv, 'Successful login'));
    it("Security-event CSV export includes all matching records beyond the 100-row page", substr_count($filteredEventCsv, "\n") > 100 && str_contains($filteredEventCsv, 'Blocked login probe 107'));
    it("Unsupported audit export types return no CSV", $exportManager->exportAuditCsv('unexpected') === '');
    Database::setPdo(null, true);
}

it("Formula injection sanitization prefixes '=' with quote", AdminSecurityManager::sanitizeCsvValue('=cmd|calc!A0') === "'=cmd|calc!A0");
it("Formula injection sanitization prefixes '+' with quote", AdminSecurityManager::sanitizeCsvValue('+1+2') === "'+1+2");
it("Formula injection sanitization prefixes '-' with quote", AdminSecurityManager::sanitizeCsvValue('-100') === "'-100");
it("Formula injection sanitization prefixes '@' with quote", AdminSecurityManager::sanitizeCsvValue('@SUM(A1:A10)') === "'@SUM(A1:A10)");
it('Formula injection sanitization catches formulas after leading whitespace', AdminSecurityManager::sanitizeCsvValue("  =1+1") === "'  =1+1");
it('Formula injection sanitization catches formulas after leading control characters', AdminSecurityManager::sanitizeCsvValue("\n@SUM(A1:A10)") === "'\n@SUM(A1:A10)");
it("Formula injection sanitization leaves normal text unchanged", AdminSecurityManager::sanitizeCsvValue('Rajesh Mehta') === 'Rajesh Mehta');

// ── TEST GROUP 7B: ADMIN AUDIT FILTER INPUT NORMALIZATION ──
echo "\n--- 7B. Admin Audit Filter Input Normalization ---\n";
$securityEventsPath = dirname(__DIR__) . '/admin/users/security-events.php';
$loginAuditPath = dirname(__DIR__) . '/admin/users/login-audit.php';
$permissionPagePath = dirname(__DIR__) . '/admin/users/permissions.php';
$securityEventsSource = (string)file_get_contents($securityEventsPath);
$loginAuditSource = (string)file_get_contents($loginAuditPath);
$permissionPageSource = (string)file_get_contents($permissionPagePath);
$extractClosure = static function (string $source, string $assignment): ?Closure {
    $start = strpos($source, $assignment . ' = static function');
    if ($start === false) return null;
    $functionStart = strpos($source, 'static function', $start);
    $end = strpos($source, "\n};", $functionStart);
    if ($functionStart === false || $end === false) return null;
    try {
        $closure = eval('return ' . substr($source, $functionStart, $end + 2 - $functionStart) . ';');
        return $closure instanceof Closure ? $closure : null;
    } catch (Throwable $e) {
        return null;
    }
};
$securityReadFilter = $extractClosure($securityEventsSource, '$readFilter');
$securityReadPage = $extractClosure($securityEventsSource, '$readPage');
$loginReadFilter = $extractClosure($loginAuditSource, '$readFilter');
$loginReadPage = $extractClosure($loginAuditSource, '$readPage');
it('Both user audit pages expose executable scalar-safe filter and page normalizers', $securityReadFilter instanceof Closure && $securityReadPage instanceof Closure && $loginReadFilter instanceof Closure && $loginReadPage instanceof Closure);
if ($securityReadFilter instanceof Closure && $securityReadPage instanceof Closure && $loginReadFilter instanceof Closure && $loginReadPage instanceof Closure) {
    $_GET = ['category' => ['auth'], 'severity' => ['warning'], 'status' => ['success'], 'page' => ['3']];
    it('Security-event filter arrays fall back to All without coercion', $securityReadFilter('category', 'all', 40, ['all', 'auth']) === 'all' && $securityReadFilter('severity', 'all', 16, ['all', 'warning']) === 'all');
    it('Login-audit status and page arrays fall back safely', $loginReadFilter('status', 'all', 32, ['all', 'success']) === 'all' && $loginReadPage('page') === 1);

    $_GET = ['status' => 'unknown-status', 'category' => 'unknown-category', 'page' => '9999999999'];
    it('Unknown audit filter values fall back and large numeric pages remain clampable', $loginReadFilter('status', 'all', 32, ['all', 'success']) === 'all' && $securityReadFilter('category', 'all', 40, ['all', 'auth']) === 'all' && $securityReadPage('page') === 9999999999);

    $_GET = ['search' => str_repeat('x', 205), 'page' => '3'];
    it('Login audit search is capped at 200 characters and valid pages remain usable', strlen($loginReadFilter('search', '', 200)) === 200 && $loginReadPage('page') === 3);
    $_GET = ['search' => str_repeat('é', 205)];
    $boundedUnicodeSearch = $loginReadFilter('search', '', 200);
    preg_match_all('/./us', $boundedUnicodeSearch, $boundedUnicodeChars);
    it('Unicode login search is capped at 200 characters', count($boundedUnicodeChars[0]) === 200);
}
$_GET = [];
it('Login audit exposes the persisted rate_limited status in its allowlist and selector', str_contains($loginAuditSource, "'user_not_found', 'rate_limited'") && str_contains($loginAuditSource, 'option value="rate_limited"'));
it('Security event filters are server-side allowlisted', str_contains($securityEventsSource, "'all', 'auth', 'security_policy'") && str_contains($securityEventsSource, "['all', 'info', 'warning', 'critical']"));
it('Both user audit pages clamp valid page numbers to the available page count', str_contains($securityEventsSource, '$eventPage = min($eventPage, $eventPages)') && str_contains($loginAuditSource, '$auditPage = min($auditPage, $loginPages)'));
$permissionReadRole = $extractClosure($permissionPageSource, '$readRoleFilter');
it('Permission matrix role selection has an executable scalar-safe normalizer', $permissionReadRole instanceof Closure);
if ($permissionReadRole instanceof Closure) {
    $validPermissionRole = false;
    $invalidPermissionRole = false;
    it('Permission matrix rejects array and unknown role values without coercion', $permissionReadRole(['role' => ['admin']], ['admin', 'manager'], $invalidPermissionRole) === 'admin' && $invalidPermissionRole && $permissionReadRole(['role' => 'owner'], ['admin', 'manager'], $invalidPermissionRole) === 'admin' && $invalidPermissionRole);
    it('Permission matrix preserves a supported role slug', $permissionReadRole(['role' => 'manager'], ['admin', 'manager'], $validPermissionRole) === 'manager' && !$validPermissionRole);
}
it('Permission matrix visibly reports invalid role filters and avoids direct raw GET string casts', str_contains($permissionPageSource, '$invalidRoleFilter') && str_contains($permissionPageSource, 'role was invalid') && !str_contains($permissionPageSource, "(string)\$_GET['role']"));

// ── TEST GROUP 8: ADMIN UI PAGES INTEGRITY & LINT CHECK ──
echo "\n--- 8. Admin UI Pages Integrity & Guard Verification ---\n";
$adminPages = [
    'admin/users/index.php',
    'admin/users/admins.php',
    'admin/users/roles.php',
    'admin/users/permissions.php',
    'admin/users/sessions.php',
    'admin/users/login-audit.php',
    'admin/users/security-events.php'
];

$inventoryPages = glob(dirname(__DIR__) . '/admin/inventory/*.php');
$inventoryPages = array_values(array_filter($inventoryPages, static fn($path) => strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'php' && basename($path) !== 'nav.php'));
it('Inventory admin pages discovered', count($inventoryPages) >= 7);
foreach ($inventoryPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/inventory/' . basename($fullPath);
    it("Inventory page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Inventory page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$shippingPages = glob(dirname(__DIR__) . '/admin/shipping/*.php');
it('Shipping admin pages discovered', is_array($shippingPages) && count($shippingPages) >= 8);
foreach ($shippingPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/shipping/' . basename($fullPath);
    it("Shipping page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Shipping page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$paymentPages = glob(dirname(__DIR__) . '/admin/payments/*.php');
it('Payment admin pages discovered', is_array($paymentPages) && count($paymentPages) >= 10);
foreach ($paymentPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/payments/' . basename($fullPath);
    it("Payment page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Payment page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$adminRoot = dirname(__DIR__) . '/admin';
$adminIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($adminRoot, FilesystemIterator::SKIP_DOTS));
$publicAdminFiles = [
    'login.php', 'logout.php', 'login/index.php',
    'system/_availability_notice.php'
];
$guardedRouteCount = 0;
foreach ($adminIterator as $adminFile) {
    if (!$adminFile->isFile() || strtolower($adminFile->getExtension()) !== 'php') continue;
    $relative = str_replace('\\', '/', substr($adminFile->getPathname(), strlen($adminRoot) + 1));
    if (str_starts_with($relative, 'includes/')) continue;
    if (in_array($relative, $publicAdminFiles, true)) continue;
    $content = file_get_contents($adminFile->getPathname());
    if (!str_contains($content, 'adminguard.php')) continue;
    $guardedRouteCount++;
    it("Admin route {$relative} fails closed if its guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
}
it('Admin protected route audit covers at least 300 routes and components', $guardedRouteCount >= 300);

$loginSource = (string)file_get_contents(dirname(__DIR__) . '/admin/login.php');
it('Admin login form includes a CSRF token', str_contains($loginSource, 'dt_csrf_token()') && str_contains($loginSource, 'dt_csrf_validate($csrfCandidate)') && str_contains($loginSource, 'name="csrf_token"'));
$legacyLoginSource = (string)file_get_contents(dirname(__DIR__) . '/adminlogin.php');
foreach (['admin/login.php' => $loginSource, 'adminlogin.php' => $legacyLoginSource] as $loginRoute => $routeSource) {
    $csrfCandidateRead = strpos($routeSource, "\$csrfCandidate = \$_POST['csrf_token'] ?? null;");
    $csrfTypeCheck = strpos($routeSource, 'is_string($csrfCandidate) && dt_csrf_validate($csrfCandidate)');
    $emailPasswordTypeCheck = strpos($routeSource, "!is_string(\$_POST['email'] ?? null) || !is_string(\$_POST['password'] ?? null)");
    $emailTrim = strpos($routeSource, "trim(\$_POST['email'] ?? '')");
    it("{$loginRoute} rejects malformed CSRF, email, and password shapes before typed calls or trim",
        $csrfCandidateRead !== false && $csrfTypeCheck !== false && $csrfCandidateRead < $csrfTypeCheck
        && $emailPasswordTypeCheck !== false && $emailTrim !== false && $emailPasswordTypeCheck < $emailTrim
        && str_contains($routeSource, 'Invalid credentials. Please verify your admin email and password.'));
}
it('Admin login does not log out via GET', !str_contains($loginSource, "action'] === 'logout'") && !str_contains($loginSource, 'session_destroy()'));
$logoutSource = (string)file_get_contents(dirname(__DIR__) . '/admin/logout.php');
it('Admin logout validates CSRF before revoking the session', str_contains($logoutSource, 'dt_api_require_csrf();') && strpos($logoutSource, 'dt_api_require_csrf();') < strpos($logoutSource, 'Auth::adminLogout()'));
$authSource = (string)file_get_contents(dirname(__DIR__) . '/src/Auth.php');
$adminLogoutStart = strpos($authSource, 'public static function adminLogout(): void');
$adminLogoutEnd = strpos($authSource, '/**', $adminLogoutStart + 1);
$adminLogoutBody = $adminLogoutStart !== false && $adminLogoutEnd !== false ? substr($authSource, $adminLogoutStart, $adminLogoutEnd - $adminLogoutStart) : '';
it('Shared admin logout clears every legacy admin session marker accepted by the guard', $adminLogoutBody !== '' && str_contains($adminLogoutBody, "\$_SESSION['admin_id']") && str_contains($adminLogoutBody, "\$_SESSION['admin_user_id']") && str_contains($adminLogoutBody, "\$_SESSION['admin']"));
it('Shared admin logout clears the user marker when it represents an admin role', str_contains($adminLogoutBody, "in_array(\$_SESSION['user']['role'] ?? null, ['admin', 'super_admin'], true)") && str_contains($adminLogoutBody, "unset(\$_SESSION['user'])"));
$logoutClientSource = (string)file_get_contents(dirname(__DIR__) . '/admin/includes/adminheader.php');
it('Admin logout client attaches CSRF and only redirects after success', str_contains($logoutClientSource, "window.dtAdminFetch('/admin/logout.php'") && str_contains($logoutClientSource, 'if (!response.ok) throw'));

$adminGuardSource = (string)file_get_contents(dirname(__DIR__) . '/admin/includes/adminguard.php');
it('Admin guard resolves /admin/ from the executing index.php script', str_contains($adminGuardSource, "\$relativePath === '' && \$script !== ''") && str_contains($adminGuardSource, "'index.php' => 'reports'"));
it('Admin guard denies protected routes without explicit permission mappings', str_contains($adminGuardSource, 'if ($sectionModule === null)') && str_contains($adminGuardSource, "http_response_code(403);") && str_contains($adminGuardSource, 'not mapped to a permission module'));

$dashboardSource = (string)file_get_contents(dirname(__DIR__) . '/admin/index.php');
$dashboardGuardPosition = strpos($dashboardSource, 'require_once $__dtg;');
$dashboardDbPosition = strpos($dashboardSource, "require_once __DIR__ . '/../src/Database.php';");
it('Dashboard requires central session guard before loading dashboard data services', $dashboardGuardPosition !== false && $dashboardDbPosition !== false && $dashboardGuardPosition < $dashboardDbPosition && str_contains($dashboardSource, "http_response_code(503);"));
it('Dashboard labels unavailable WhatsApp and carrier integrations accurately and exposes unavailable sales storage', str_contains($dashboardSource, 'Broadcast dispatch unavailable') && str_contains($dashboardSource, 'Provider connection and message delivery are not verified') && str_contains($dashboardSource, 'No live carrier connection is verified here') && str_contains($dashboardSource, '$dbLive ? \'₹\' . number_format($todaySales) : \'Unavailable\'') && !str_contains($dashboardSource, '99.98% Deliverability') && !str_contains($dashboardSource, 'WhatsApp CRM Live'));
it('Dashboard WhatsApp tab uses real contact counts and disables unavailable Meta broadcasts', !str_contains($dashboardSource, '4 New Leads') && !str_contains($dashboardSource, '1,420 Verified') && str_contains($dashboardSource, 'count($dashPayload[\'wa_leads\'])') && str_contains($dashboardSource, 'Meta WhatsApp dispatch is not configured') && str_contains($dashboardSource, 'disabled aria-disabled="true"'));
it('Dashboard does not claim payment gateway health, real-time tracking, or a completed system check', str_contains($dashboardSource, 'Gateway status unverified') && str_contains($dashboardSource, 'Saved Tracking Status') && str_contains($dashboardSource, 'Open measured system checks') && !str_contains($dashboardSource, 'Gateway Active') && !str_contains($dashboardSource, 'All Systems Nominal'));
it('Dashboard avoids fake shipping and notification actions or delivery states', str_contains($dashboardSource, 'Prepare Internal Address Sheet') && str_contains($dashboardSource, 'Carrier booking and live tracking connectors are unavailable') && str_contains($dashboardSource, 'does not load trigger or delivery records') && !str_contains($dashboardSource, '19,000+ Pincodes') && !str_contains($dashboardSource, 'Generate Shipping Manifest...') && !str_contains($dashboardSource, 'Template editor...'));

$adminChromeFiles = ['admin/includes/adminheader.php', 'admin/includes/adminfooter.php', 'admin/includes/adminsidebar.php'];
foreach ($adminChromeFiles as $pageRel) {
    $content = file_get_contents(dirname(__DIR__) . '/' . $pageRel);
    it("Shared admin include {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Shared admin include {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$protectedAdminRoutes = [
    'admin/admin.php', 'admin/categories.php', 'admin/orders.php',
    'admin/dashboard/index.php', 'admin/components/index.php'
];
foreach ($protectedAdminRoutes as $pageRel) {
    $content = file_get_contents(dirname(__DIR__) . '/' . $pageRel);
    it("Protected route {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Protected route {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$reviewPages = glob(dirname(__DIR__) . '/admin/reviews/*.php');
it('Review admin pages discovered', is_array($reviewPages) && count($reviewPages) >= 5);
foreach ($reviewPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/reviews/' . basename($fullPath);
    it("Review page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Review page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$developerPages = glob(dirname(__DIR__) . '/admin/developer/*.php');
it('Developer admin pages discovered', is_array($developerPages) && count($developerPages) >= 8);
foreach ($developerPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/developer/' . basename($fullPath);
    it("Developer page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Developer page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$userAdminPages = glob(dirname(__DIR__) . '/admin/users/*.php');
it('User and permissions admin pages discovered', is_array($userAdminPages) && count($userAdminPages) >= 8);
$adminGuardSource = file_get_contents(dirname(__DIR__) . '/admin/includes/adminguard.php');
it('Legacy user activity log uses dedicated system audit permission', strpos($adminGuardSource, "\$relativePath === 'users/activity-logs.php'") !== false && strpos($adminGuardSource, "\$sectionModule = 'system';") !== false);
it('Payment gateway settings page uses integration permissions matching its save API', strpos($adminGuardSource, "\$relativePath === 'settings/payment.php'") !== false && strpos($adminGuardSource, "\$sectionModule = 'integrations';") !== false);
$couponUsageSource = file_get_contents(dirname(__DIR__) . '/admin/marketing/usage.php');
it('Coupon usage ledger uses coupon permissions and requires export access for CSV', strpos($adminGuardSource, "\$relativePath === 'marketing/usage.php'") !== false && strpos($adminGuardSource, "\$pageAction = 'export';") !== false && strpos($couponUsageSource, "(?:[\\t\\r]|[\\s\\x00-\\x1F]*[=+@-])") !== false);
it('Coupon management, expired-code, and audit pages share the coupons permission module', str_contains($adminGuardSource, "'marketing/coupons.php', 'marketing/expired.php', 'marketing/audit.php'") && str_contains($adminGuardSource, "\$sectionModule = 'coupons';"));
it('WhatsApp broadcast and leads pages require customer view access for contact data', str_contains($adminGuardSource, "'whatsapp/broadcast.php', 'whatsapp/leads.php'") && str_contains($adminGuardSource, "checkCurrentPermission('customers', 'view')") && str_contains(file_get_contents(dirname(__DIR__) . '/admin/whatsapp/leads.php'), "checkCurrentPermission('customers', 'edit')"));
it('Coupon usage CSV exports all ledger rows beyond the former 500-row cap and marks incomplete reads', str_contains($couponUsageSource, 'SELECT COUNT(*) FROM coupon_usages') && str_contains($couponUsageSource, 'LIMIT 500 OFFSET {$offset}') && str_contains($couponUsageSource, 'EXPORT INCOMPLETE') && !str_contains($couponUsageSource, 'ORDER BY id DESC LIMIT 500"'));
$paymentsIndexSource = file_get_contents(dirname(__DIR__) . '/admin/payments/index.php');
$paymentsReconciliationSource = file_get_contents(dirname(__DIR__) . '/admin/payments/reconciliation.php');
it('Payment ledger and reconciliation downloads require payments export permission', str_contains($adminGuardSource, "'payments/index.php', 'payments/reconciliation.php'") && str_contains($paymentsIndexSource, "\$_GET['export'] ?? ''") && str_contains($paymentsReconciliationSource, "\$_GET['export'] ?? ''"));
$gstReportSource = file_get_contents(dirname(__DIR__) . '/admin/reports/gst.php');
it('Recorded GST CSV download requires reports export permission and formula-safe cells', str_contains($adminGuardSource, "\$relativePath === 'reports/gst.php'") && str_contains($adminGuardSource, "\$_GET['download'] ?? ''") && str_contains($gstReportSource, "(?:[\\t\\r]|[\\s\\x00-\\x1F]*[=+@-])"));
$revenueReportSource = (string)file_get_contents(dirname(__DIR__) . '/admin/reports/revenue.php');
it('Revenue P&L downloads require the separate reports export permission', str_contains($adminGuardSource, "\$relativePath === 'reports/revenue.php'") && str_contains($adminGuardSource, "['pnl', 'csv', 'excel']") && str_contains($adminGuardSource, "\$pageAction = 'export';") && str_contains($revenueReportSource, "\$_GET['download']") && str_contains($revenueReportSource, "ReportManager::exportToCsv('revenue', \$range)"));
$expenseLedgerPageSource = (string)file_get_contents(dirname(__DIR__) . '/admin/reports/expenses.php');
$expenseRetrySource = (string)file_get_contents(dirname(__DIR__) . '/admin/reports/assets/js/expense-idempotency.js');
$expenseApiSource = (string)file_get_contents(dirname(__DIR__) . '/api/expenses.php');
it('Operating expense page requires a report admin guard and the dedicated manage permission', str_contains($expenseLedgerPageSource, 'require_once $__dtg;') && str_contains($expenseLedgerPageSource, "checkCurrentPermission('reports', 'manage_expenses')"));
it('Operating expense CSV control is hidden unless the separate reports export grant is present', str_contains($expenseLedgerPageSource, "\$canExport = AdminSecurityManager::checkCurrentPermission('reports', 'export');") && str_contains($expenseLedgerPageSource, '<?php if ($canExport): ?>') && str_contains($expenseLedgerPageSource, 'Export filtered CSV'));
it('Operating expense writes require report permission, CSRF, bounded JSON, and explicit expense actions', str_contains($expenseApiSource, "dt_api_require_admin('manage expenses', 'reports')") && str_contains($expenseApiSource, 'dt_api_require_csrf(') && str_contains($expenseApiSource, "['create', 'reverse']") && str_contains($expenseApiSource, 'request_too_large') && str_contains($expenseApiSource, 'invalid_json'));
it('Operating expense UI persists hashed retry identity across reloads and fails closed when session storage is unavailable', str_contains($expenseLedgerPageSource, '$rupeeSvg') && !str_contains($expenseLedgerPageSource, '₹') && str_contains($expenseLedgerPageSource, '/admin/reports/assets/js/expense-idempotency.js') && str_contains($expenseRetrySource, 'sessionStorage') && str_contains($expenseRetrySource, 'requestFingerprint') && str_contains($expenseRetrySource, 'No expense request was sent.'));
$reportsIndexSource = (string)file_get_contents(dirname(__DIR__) . '/admin/reports/index.php');
it('Reports navigation exposes the operating expense ledger only with its dedicated permission', str_contains($reportsIndexSource, "checkCurrentPermission('reports', 'manage_expenses')") && str_contains($reportsIndexSource, 'href="/admin/reports/expenses.php"'));
$adminSidebarSource = (string)file_get_contents(dirname(__DIR__) . '/admin/includes/adminsidebar.php');
it('Admin sidebar links to operating expenses only for roles with the dedicated report permission', str_contains($adminSidebarSource, "checkCurrentPermission('reports', 'manage_expenses')") && str_contains($adminSidebarSource, 'href="/admin/reports/expenses.php"') && str_contains($adminSidebarSource, "\$current_subnav === 'expenses'"));
$inventoryReportPageSource = (string)file_get_contents(dirname(__DIR__) . '/admin/reports/inventory.php');
it('Inventory report distinguishes receipt unit costs from reconciled current-stock cost and listed-price estimates', str_contains($inventoryReportPageSource, 'Receipt unit costs can be recorded in the inventory ledger') && str_contains($inventoryReportPageSource, 'Current Stock Cost Value') && str_contains($inventoryReportPageSource, 'Listed Price Estimate'));
$orderExportPageSource = file_get_contents(dirname(__DIR__) . '/admin/orders/export.php');
it('Order export studio escapes XML content and requires export permission at the guard', strpos($adminGuardSource, "\$relativePath === 'orders/export.php'") !== false && strpos($adminGuardSource, "\$pageAction = 'export';") !== false && strpos($orderExportPageSource, "ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE") !== false);
$customerExportPageSource = file_get_contents(dirname(__DIR__) . '/admin/customers/export.php');
$inventoryExportPageSource = file_get_contents(dirname(__DIR__) . '/admin/inventory/export.php');
it('Customer export page requires export permission and protects formula-like values', strpos($adminGuardSource, "\$relativePath === 'customers/export.php'") !== false && strpos($customerExportPageSource, "(?:[\\t\\r]|[\\s\\x00-\\x1F]*[=+@-])") !== false);
it('Customer cohort page requires export permission and sanitizes generated CSV cells', strpos($adminGuardSource, "\$relativePath === 'customers/segments.php'") !== false && str_contains(file_get_contents(dirname(__DIR__) . '/admin/customers/assets/js/customer-segments.js'), "[\\s\\x00-\\x1F]*[=+@-]"));
it('Inventory downloads require export permission and protect formula-like values', strpos($adminGuardSource, "\$relativePath === 'inventory/export.php'") !== false && strpos($inventoryExportPageSource, "(?:[\\t\\r]|[\\s\\x00-\\x1F]*[=+@-])") !== false);
it('Inventory ledger export buffers and fails closed when any joined ledger rows are missing', str_contains($inventoryExportPageSource, 'SELECT COUNT(*) FROM inventory_ledger l LEFT JOIN products p') && str_contains($inventoryExportPageSource, 'getLedger([], 1000, $offset)') && str_contains($inventoryExportPageSource, 'php://temp/maxmemory:2097152') && str_contains($inventoryExportPageSource, 'Inventory ledger changed or could not be read completely') && !str_contains($inventoryExportPageSource, 'EXPORT INCOMPLETE') && !str_contains($inventoryExportPageSource, 'getLedger([], 5000, 0)'));
it('Stock export fails closed on an incomplete product catalog and omits invented identity or warehouse values', str_contains($inventoryExportPageSource, '$sanitizeCsv($p[\'sku\'] ?? \'\')') && str_contains($inventoryExportPageSource, '$sanitizeCsv($p[\'title\'] ?? \'\')') && str_contains($inventoryExportPageSource, "\$catalog = dt_inventory_read_catalog();") && str_contains($inventoryExportPageSource, "\$catalog['available']") && !str_contains($inventoryExportPageSource, 'EXPORT INCOMPLETE') && !str_contains($inventoryExportPageSource, 'Surat Central Depot (Ring Road)'));
it('Inventory stock CSV reports the recorded retail list price rather than the effective sale price', str_contains($inventoryExportPageSource, "'retail_price'] ?? 0") && !str_contains($inventoryExportPageSource, "'price'] ?? 0"));
it('Inventory export labels wholesale-price exposure accurately and avoids unsupported audit certification claims', str_contains($inventoryExportPageSource, 'Wholesale Price Exposure:') && str_contains($inventoryExportPageSource, 'Wholesale Price Estimate CSV') && str_contains($inventoryExportPageSource, 'not recorded product cost') && !str_contains($inventoryExportPageSource, 'CA &amp; Audit Ready') && !str_contains($inventoryExportPageSource, 'certified CSV datasets'));
it('Report downloads require the export permission at the admin page guard', strpos($adminGuardSource, "\$relativePath === 'reports/export.php'") !== false && strpos($adminGuardSource, "isset(\$_GET['format'])") !== false);
$dashboardExportSource = file_get_contents(dirname(__DIR__) . '/admin/assets/js/admin.js');
it('Combined dashboard requires permission to view every embedded module', str_contains($adminGuardSource, '$dashboardPermissions = [') && str_contains($adminGuardSource, 'Your admin role does not have access to the combined dashboard.') && str_contains($adminGuardSource, "'/admin/reports/'"));
it('Dashboard bulk product and order exports use server-side RBAC endpoints and validate CSV responses', str_contains($dashboardExportSource, "'/api/products/export.php?scope=all'") && str_contains($dashboardExportSource, "'/admin/orders/export.php?download=1&format=csv'") && str_contains($dashboardExportSource, 'window.dtDownloadCsv(') && !str_contains($dashboardExportSource, 'window.location.href = \'/api/products/export.php'));
it('Browser-generated table CSVs escape formulas and quote cell values safely', str_contains($dashboardExportSource, 'const csvCell = function(value)') && str_contains($dashboardExportSource, "text.replace(/\"/g, '\"\"')") && str_contains($dashboardExportSource, 'csvCell(text)'));
$orderExportPageSource = file_get_contents(dirname(__DIR__) . '/admin/orders/export.php');
it('Order Excel export escapes all dynamic text cells and neutralizes formulas', str_contains($orderExportPageSource, '$escapeHtml = static function ($value)') && str_contains($orderExportPageSource, "\$escapeHtml(\$o['payment_status'])") && str_contains($orderExportPageSource, "\$escapeHtml(\$o['tracking'])") && str_contains($orderExportPageSource, "\$text = \"'\" . \$text"));
it('Order browser exports protect formula-like CSV cells and escape XML and print content', str_contains($orderExportPageSource, "[\\s\\x00-\\x1F]*[=+@-]") && str_contains($orderExportPageSource, 'function escapeExportXml(value)') && str_contains($orderExportPageSource, 'escapeExportXml(o.customer)') && str_contains($orderExportPageSource, 'escapeExportHtml(o.items)'));
$orderViewSource = file_get_contents(dirname(__DIR__) . '/admin/orders/assets/js/order-view.js');
it('Order ledger, invoice, and packing XLS exports neutralize spreadsheet formulas', str_contains($orderViewSource, 'function escapeExcelHtml(value)') && str_contains($orderViewSource, 'escapeExcelHtml(tds[2].textContent.trim())') && str_contains($orderViewSource, 'escapeExcelHtml(order.items_summary'));
it('Selected order CSV exports use database IDs and show server errors instead of navigating to them', str_contains($orderExportPageSource, '$requestedOrderIds') && str_contains($orderExportPageSource, 'WHERE o.id IN (') && str_contains(file_get_contents(dirname(__DIR__) . '/admin/orders/assets/js/bulk-actions.js'), "'/admin/orders/export.php?download=1&format=csv&ids='") && str_contains(file_get_contents(dirname(__DIR__) . '/admin/orders/assets/js/bulk-actions.js'), "contentType.indexOf('text/csv') === -1") && !str_contains(file_get_contents(dirname(__DIR__) . '/admin/orders/assets/js/bulk-actions.js'), 'window.location.href = \'/admin/orders/export.php'));
it('Order export rejects incomplete reads and uses recorded tax without assumed GST rates', str_contains($orderExportPageSource, '$expectedOrderCount') && str_contains($orderExportPageSource, 'complete order dataset could not be read') && str_contains($orderExportPageSource, "\$r['gst_amount']") && !str_contains($orderExportPageSource, '1.05') && !str_contains($orderExportPageSource, 'HSN 5007') && !str_contains($orderExportPageSource, '2.5%'));
it('Order CSV export includes every order item and all non-empty SKUs instead of only the first line', str_contains($orderExportPageSource, 'SELECT order_id, product_title, sku, quantity FROM order_items') && str_contains($orderExportPageSource, '$itemRowsByOrder[$itemOrderId][]') && str_contains($orderExportPageSource, "'SKUs'") && !str_contains($orderExportPageSource, 'first_item_title'));
it('Order export reads firm names from the production customers.business_name column', str_contains($orderExportPageSource, "COALESCE(c.business_name, '') as firm_name") && !str_contains($orderExportPageSource, 'c.company_name'));
it('Selected order exports reject malformed, duplicate, and oversized ID lists', str_contains($orderExportPageSource, 'count($rawOrderIds) <= 5000') && str_contains($orderExportPageSource, 'preg_match') && str_contains($orderExportPageSource, 'duplicate IDs'));
it('Order export rejects array-shaped IDs and formats with a controlled client error', str_contains($orderExportPageSource, "if (!is_string(\$_GET['ids']))") && str_contains($orderExportPageSource, "if (!is_string(\$rawFormat))") && str_contains($orderExportPageSource, 'Unsupported order export format. Use CSV, Excel, or XML.'));
it('Order export uses legacy fulfillment status fallbacks and maps legacy new orders to pending', str_contains($orderExportPageSource, '$exportStatus = trim((string)($r[\'fulfillment_status\'] ?? \'\'))') && str_contains($orderExportPageSource, "if (strtolower(\$exportStatus) === 'new') \$exportStatus = 'pending';"));
it('Order export scopes count only matching shipped, pending, returned, or refunded orders and update for the selected date range', str_contains($orderExportPageSource, "['shipped', 'out_for_delivery', 'delivered']") && str_contains($orderExportPageSource, "['returned', 'refunded']") && str_contains($orderExportPageSource, 'updateExportScopeCounts') && str_contains($orderExportPageSource, 'getExportRangeData(dateFrom, dateTo)'));
it('Order export fails closed on unavailable browser data, invalid date ranges, and unsupported server formats', str_contains($orderExportPageSource, 'window.REAL_EXPORT_AVAILABLE') && str_contains($orderExportPageSource, 'Date From must be on or before Date To.') && str_contains($orderExportPageSource, 'Unsupported order export format'));
$orderDocumentQueryGuards = true;
foreach (['view.php', 'invoice.php', 'packing-slip.php', 'shipping-label.php', 'ledger.php'] as $orderDocumentPage) {
    $orderDocumentPageSource = (string)file_get_contents(dirname(__DIR__) . '/admin/orders/' . $orderDocumentPage);
    $orderDocumentQueryGuards = $orderDocumentQueryGuards
        && str_contains($orderDocumentPageSource, "if (\$rawOrderId !== null && !is_string(\$rawOrderId))")
        && str_contains($orderDocumentPageSource, 'Invalid order ID. Open an order from the list.');
}
$orderReturnPanelSource = (string)file_get_contents(dirname(__DIR__) . '/admin/orders/components/return-panel.php');
it('Order documents reject array-shaped IDs and return tabs safely handle malformed values', $orderDocumentQueryGuards && str_contains($orderReturnPanelSource, "\$tab_filter = is_string(\$rawTabFilter) ? trim(\$rawTabFilter) : 'all';"));
$customerLedgerSource = (string)file_get_contents(dirname(__DIR__) . '/admin/orders/ledger.php');
it('Customer ledger requires a selected order, avoids ambiguous name matching, and uses saved profile fields', str_contains($customerLedgerSource, 'Select a saved order before opening the account ledger.') && !str_contains($customerLedgerSource, '$recentOrders = OrderManager::getAll();') && str_contains($customerLedgerSource, 'WHERE customer_id = ? ORDER BY id ASC') && str_contains($customerLedgerSource, 'WHERE customer_phone = ? ORDER BY id ASC') && str_contains($customerLedgerSource, 'WHERE id = ? ORDER BY id ASC') && !str_contains($customerLedgerSource, 'WHERE customer_name = ?') && !str_contains($customerLedgerSource, 'OR customer_phone = ? OR customer_name = ?') && str_contains($customerLedgerSource, 'CustomerManager::getById($customerId)') && !str_contains($customerLedgerSource, "'+91 70463 63528'") && !str_contains($customerLedgerSource, "'24AAECJ1928K1Z5'") && str_contains($customerLedgerSource, 'htmlspecialchars($page_title, ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\')') && str_contains($customerLedgerSource, 'No partial ledger was generated.'));
$customerLedgerSummarySource = (string)file_get_contents(dirname(__DIR__) . '/admin/orders/components/customer-summary.php');
$customerLedgerViewSource = (string)file_get_contents(dirname(__DIR__) . '/admin/orders/view.php');
it('Order detail opens the server-backed customer ledger instead of rendering the partial client-only ledger modal', str_contains($customerLedgerSummarySource, 'href="/admin/orders/ledger.php?id=') && str_contains($customerLedgerSummarySource, 'target="_blank" rel="noopener noreferrer"') && !str_contains($customerLedgerSummarySource, 'openLedgerModal') && !str_contains($customerLedgerViewSource, "include __DIR__ . '/components/customer-ledger.php'"));
$productExportApiSource = file_get_contents(dirname(__DIR__) . '/api/products/export.php');
$productExportStudioSource = file_get_contents(dirname(__DIR__) . '/admin/products/exports/index.php');
$variantExportApiSource = file_get_contents(dirname(__DIR__) . '/api/variants.php');
$variantPageSource = file_get_contents(dirname(__DIR__) . '/admin/products/variants/index.php');
it('Product exports validate selected IDs and remain behind the products export API guard', str_contains($productExportApiSource, "dt_api_require_admin('export products');") && str_contains($productExportApiSource, "\$scope === 'selected'") && str_contains($productExportApiSource, "\$_GET['ids']"));
it('Product exports fail closed on unavailable or incomplete catalog reads and reject partial selections', str_contains($productExportApiSource, "Database::isMockMode()") && str_contains($productExportApiSource, 'SELECT COUNT(*) FROM products') && str_contains($productExportApiSource, 'catalog_incomplete') && str_contains($productExportApiSource, 'selected_products_missing') && str_contains($productExportApiSource, 'count($rawSelectedIds) <= 5000'));
it('Product export studio explains on-demand history, labels draft scope, and offers only supported CSV actions', str_contains($productExportStudioSource, 'Product export history is not archived') && str_contains($productExportStudioSource, 'All Saved Products &amp; Prices') && str_contains($productExportStudioSource, 'Includes active and draft products') && str_contains($productExportStudioSource, 'SELECT COUNT(*) FROM products') && str_contains($productExportStudioSource, 'Variant-level rates and MOQ fields are not included') && !str_contains($productExportStudioSource, "triggerExport('wholesale', 'pdf')") && !str_contains($productExportStudioSource, "triggerExport('all', 'xlsx')") && !str_contains($productExportStudioSource, "triggerExport('inventory', 'xlsx')"));
$productBulkActionsSource = file_get_contents(dirname(__DIR__) . '/admin/products/assets/js/bulk-actions.js');
it('Product export clients verify CSV responses and display server errors instead of navigating to JSON', str_contains($productExportStudioSource, "contentType.indexOf('text/csv') === -1") && str_contains($productExportStudioSource, "response.json().catch") && str_contains($productBulkActionsSource, "contentType.indexOf('text/csv') === -1") && str_contains($productBulkActionsSource, "throw new Error(data.message"));
it('Variant CSV export is server-side, permission checked, and formula safe', str_contains($variantExportApiSource, "dt_api_require_admin('export product variants');") && str_contains($variantExportApiSource, 'SELECT v.id, v.sku, v.color_name') && str_contains($variantExportApiSource, "[\\s\\x00-\\x1F]*[=+@-]"));
it('Variant CSV export rejects oversized selections and never returns a partial selected set', str_contains($variantExportApiSource, 'count($ids) > 5000') && str_contains($variantExportApiSource, 'selected_variants_missing') && str_contains($variantExportApiSource, 'count($variants) !== count($ids)'));
it('Variant export client uses the shared CSV validator and reports server-side failures', str_contains($variantPageSource, 'window.dtDownloadCsv(') && str_contains(file_get_contents(dirname(__DIR__) . '/admin/assets/js/admin.js'), "contentType.indexOf('text/csv') === -1") && str_contains(file_get_contents(dirname(__DIR__) . '/admin/assets/js/admin.js'), 'window.showToast(error.message'));
it('Variant matrix shows only saved catalogue rows and uses live stock metrics without synthetic examples', str_contains($variantPageSource, "'inactive', 'disabled', 'draft', 'archived', 'deleted'") && str_contains($variantPageSource, '$pdo === null || Database::isMockMode()') && str_contains($variantPageSource, '$variantLowStockCount') && str_contains($variantPageSource, 'No active variants are saved yet.') && strpos($variantPageSource, "if (action === 'sync')") < strpos($variantPageSource, 'const selected =') && !str_contains($variantPageSource, 'Royal Heritage Gold / Crimson') && !str_contains($variantPageSource, '14 Variant Lots') && !str_contains($variantPageSource, 'All Products (1,240)'));
$curatedProductsSource = file_get_contents(dirname(__DIR__) . '/admin/products/new-arrivals/index.php') . file_get_contents(dirname(__DIR__) . '/admin/products/best-sellers/index.php') . file_get_contents(dirname(__DIR__) . '/admin/products/featured/index.php');
it('Curated product exports use the shared CSV validator instead of direct navigation', substr_count($curatedProductsSource, 'window.dtDownloadCsv(') === 3 && !str_contains($curatedProductsSource, "window.location.href = '/api/products/export.php?scope=selected"));
$reportManagerSource = file_get_contents(dirname(__DIR__) . '/src/ReportManager.php');
$reportApiSource = file_get_contents(dirname(__DIR__) . '/api/reports.php');
it('Shared report CSV sanitizer handles whitespace-prefixed formulas', strpos($reportManagerSource, "(?:[\\t\\r]|[\\s\\x00-\\x1F]*[=+@-])") !== false);
it('Report CSV exports require verified live database data and reject seeded demo rows', substr_count($reportManagerSource, "['data_status'] ?? 'unavailable') !== 'database'") >= 12);
$apiGuardSource = file_get_contents(dirname(__DIR__) . '/api/_guard.php');
it('Report API export action is resolved through the export permission guard', strpos($reportApiSource, "dt_api_require_admin('access financial and sales reports');") !== false && strpos($reportApiSource, "\$rawAction = \$_GET['action']") !== false && strpos($reportApiSource, '$action = strtolower(trim($rawAction))') !== false && strpos($apiGuardSource, 'export|download') !== false && strpos($apiGuardSource, "return 'export';") !== false);
$userIndexSource = str_replace("\r\n", "\n", (string)file_get_contents(dirname(__DIR__) . '/admin/users/index.php'));
it('Secondary Add Staff action is disabled when persistent account storage is unavailable', strpos($userIndexSource, "+ Add Staff\n                    </button>") !== false && strpos($userIndexSource, "!\$usersAreLive ? 'disabled title=\"Persistent account storage is unavailable\"' : ''") !== false);
foreach ($userAdminPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/users/' . basename($fullPath);
    it("User admin page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("User admin page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$settingsPages = glob(dirname(__DIR__) . '/admin/settings/*.php');
$settingsPages = array_values(array_filter($settingsPages, static fn($path) => basename($path) !== 'value_helpers.php'));
it('Settings admin pages and shared loader discovered', is_array($settingsPages) && count($settingsPages) >= 6);
foreach ($settingsPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/settings/' . basename($fullPath);
    it("Settings file {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Settings file {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$notificationPages = glob(dirname(__DIR__) . '/admin/notifications/*.php');
it('Notification admin pages discovered', is_array($notificationPages) && count($notificationPages) >= 9);
foreach ($notificationPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/notifications/' . basename($fullPath);
    it("Notification page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Notification page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$pricingPages = glob(dirname(__DIR__) . '/admin/pricing/*.php');
it('Pricing admin pages discovered', is_array($pricingPages) && count($pricingPages) >= 6);
foreach ($pricingPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/pricing/' . basename($fullPath);
    it("Pricing page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Pricing page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$cmsPages = glob(dirname(__DIR__) . '/admin/cms/*.php');
it('CMS admin pages discovered', is_array($cmsPages) && count($cmsPages) >= 4);
foreach ($cmsPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/cms/' . basename($fullPath);
    it("CMS page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("CMS page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$auditPages = glob(dirname(__DIR__) . '/admin/audit/*.php');
it('Audit admin pages discovered', is_array($auditPages) && count($auditPages) >= 5);
foreach ($auditPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/audit/' . basename($fullPath);
    it("Audit page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Audit page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$catalogueRoot = dirname(__DIR__) . '/admin/catalogue';
$catalogueFiles = [];
$catalogueIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($catalogueRoot, FilesystemIterator::SKIP_DOTS));
foreach ($catalogueIterator as $catalogueFile) {
    if ($catalogueFile->isFile() && strtolower($catalogueFile->getExtension()) === 'php') $catalogueFiles[] = $catalogueFile->getPathname();
}
it('Catalogue pages and components discovered', count($catalogueFiles) >= 42);
foreach ($catalogueFiles as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/catalogue/' . substr($fullPath, strlen($catalogueRoot) + 1);
    it("Catalogue page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Catalogue page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$productFiles = array_merge(
    glob(dirname(__DIR__) . '/admin/products.php') ?: [],
    glob(dirname(__DIR__) . '/admin/products/**/*.php', GLOB_BRACE) ?: []
);
$productTree = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__) . '/admin/products', FilesystemIterator::SKIP_DOTS));
$productFiles = [dirname(__DIR__) . '/admin/products.php'];
foreach ($productTree as $productFile) {
    if ($productFile->isFile() && strtolower($productFile->getExtension()) === 'php') $productFiles[] = $productFile->getPathname();
}
it('Product admin pages and components discovered', count($productFiles) >= 63);
$legacyCategoryAdminSource = (string)file_get_contents(dirname(__DIR__) . '/admin/categories.php');
$legacyProductAdminSource = (string)file_get_contents(dirname(__DIR__) . '/admin/products.php');
it('Category delete rejects malformed scalar and array IDs before the SQL mutation',
    str_contains($legacyCategoryAdminSource, "AdminInput::positiveId(\$_POST['id'] ?? null)")
    && str_contains($legacyCategoryAdminSource, '$delId !== null && Database::execute("DELETE FROM categories WHERE id = ?", [$delId])')
    && !str_contains($legacyCategoryAdminSource, "(int)\$_POST['id']"));
it('Legacy product delete rejects malformed scalar and array IDs before ProductCatalog::delete',
    str_contains($legacyProductAdminSource, "AdminInput::positiveId(\$_POST['id'] ?? null)")
    && str_contains($legacyProductAdminSource, 'if ($delId === null)')
    && str_contains($legacyProductAdminSource, 'ProductCatalog::delete($delId)')
    && !str_contains($legacyProductAdminSource, "(int)\$_POST['id']"));
$categoryPostGuardPosition = strpos($legacyCategoryAdminSource, 'foreach ($_POST as $postField => $postValue)');
$categoryActionReadPosition = strpos($legacyCategoryAdminSource, '$action = $_POST[\'action\'];');
$productPostGuardPosition = strpos($legacyProductAdminSource, 'foreach ($_POST as $postField => $postValue)');
$productCreatePosition = strpos($legacyProductAdminSource, 'ProductCatalog::create($_POST)');
it('Category forms reject non-scalar POST fields before action or text-field reads',
    $categoryPostGuardPosition !== false && $categoryActionReadPosition !== false
    && $categoryPostGuardPosition < $categoryActionReadPosition
    && str_contains($legacyCategoryAdminSource, 'A form field has an invalid format.'));
it('Product forms reject non-scalar POST fields before action reads or ProductCatalog writes',
    $productPostGuardPosition !== false && $productCreatePosition !== false
    && $productPostGuardPosition < $productCreatePosition
    && str_contains($legacyProductAdminSource, 'A form field has an invalid format.'));
foreach ($productFiles as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = str_replace(dirname(__DIR__) . '/', '', $fullPath);
    it("Product page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Product page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$orderRoot = dirname(__DIR__) . '/admin/orders';
$orderPages = [];
$orderIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($orderRoot, FilesystemIterator::SKIP_DOTS));
foreach ($orderIterator as $orderFile) {
    if ($orderFile->isFile() && strtolower($orderFile->getExtension()) === 'php' && str_contains((string)file_get_contents($orderFile->getPathname()), 'adminguard.php')) {
        $orderPages[] = $orderFile->getPathname();
    }
}
it('Order admin pages and components discovered', count($orderPages) >= 43);
foreach ($orderPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/orders/' . substr($fullPath, strlen($orderRoot) + 1);
    it("Order page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Order page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$customerRoot = dirname(__DIR__) . '/admin/customers';
$customerPages = [];
$customerIterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($customerRoot, FilesystemIterator::SKIP_DOTS));
foreach ($customerIterator as $customerFile) {
    if ($customerFile->isFile() && strtolower($customerFile->getExtension()) === 'php' && str_contains((string)file_get_contents($customerFile->getPathname()), 'adminguard.php')) {
        $customerPages[] = $customerFile->getPathname();
    }
}
it('Customer admin pages and components discovered', count($customerPages) >= 33);
foreach ($customerPages as $fullPath) {
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/customers/' . substr($fullPath, strlen($customerRoot) + 1);
    it("Customer page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Customer page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$mediaPages = glob(dirname(__DIR__) . '/admin/media/*.php');
it('Media admin pages discovered', is_array($mediaPages) && count($mediaPages) >= 3);
foreach ($mediaPages as $fullPath) {
    if (strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) !== 'php') continue;
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/media/' . basename($fullPath);
    it("Media page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Media page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$integrationPages = glob(dirname(__DIR__) . '/admin/integrations/*.php');
it('Integration admin pages discovered', is_array($integrationPages) && count($integrationPages) >= 7);
foreach ($integrationPages as $fullPath) {
    if (strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) !== 'php') continue;
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/integrations/' . basename($fullPath);
    it("Integration page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Integration page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$whatsappPages = glob(dirname(__DIR__) . '/admin/whatsapp/*.php');
it('WhatsApp admin pages discovered', is_array($whatsappPages) && count($whatsappPages) >= 4);
foreach ($whatsappPages as $fullPath) {
    if (strtolower(pathinfo($fullPath, PATHINFO_EXTENSION)) !== 'php') continue;
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/whatsapp/' . basename($fullPath);
    it("WhatsApp page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("WhatsApp page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$systemPages = glob(dirname(__DIR__) . '/admin/system/*.php');
it('System admin pages discovered', is_array($systemPages) && count($systemPages) >= 13);
foreach ($systemPages as $fullPath) {
    if (basename($fullPath)[0] === '_') continue;
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/system/' . basename($fullPath);
    it("System page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("System page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

$marketingPages = glob(dirname(__DIR__) . '/admin/marketing/*.php');
it('Marketing admin pages discovered', is_array($marketingPages) && count($marketingPages) >= 16);
foreach ($marketingPages as $fullPath) {
    if (basename($fullPath)[0] === '_') continue;
    $content = file_get_contents($fullPath);
    $pageRel = 'admin/marketing/' . basename($fullPath);
    it("Marketing page {$pageRel} fails closed when guard is missing", strpos($content, "http_response_code(503);") !== false && strpos($content, "exit('Admin access guard is unavailable.')") !== false);
    it("Marketing page {$pageRel} requires its admin guard", strpos($content, 'require_once $__dtg;') !== false);
}

foreach ($adminPages as $pageRel) {
    $fullPath = dirname(__DIR__) . '/' . $pageRel;
    it("Page exists: {$pageRel}", file_exists($fullPath));
    
    $content = file_get_contents($fullPath);
    it("Page {$pageRel} has relative adminguard check", strpos($content, 'adminguard.php') !== false);
    it("Page {$pageRel} complies with zero emojis in navigation/buttons", !preg_match('/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}]/u', $content));
}

// REST API endpoint check
$apiPath = dirname(__DIR__) . '/api/admin_security.php';
it("API endpoint api/admin_security.php exists", file_exists($apiPath));
$apiContent = file_get_contents($apiPath);
it("API endpoint enforces _guard.php", strpos($apiContent, '_guard.php') !== false);
it("API validates login and event pagination as bounded scalar integers before manager casts", str_contains($apiContent, "'limit' => ['max_digits' => 3, 'min' => 1, 'max' => 500]") && str_contains($apiContent, "'offset' => ['max_digits' => 10, 'min' => 0, 'max' => 1000000000]") && str_contains($apiContent, '!is_string($rawValue)') && str_contains($apiContent, 'invalid_query'));
it("API normalizes and rejects unsupported persisted login and security event enum filters", str_contains($apiContent, "'failed_password'") && str_contains($apiContent, "'brute_force_alert'") && str_contains($apiContent, "'critical'") && str_contains($apiContent, 'in_array($normalizedValue, $allowedValues, true)'));

// Migration file check
$migrationPath = dirname(__DIR__) . '/database/migrations/2026_09_12_000010_create_admin_security_roles_and_permissions_tables.sql';
it("Migration file 2026_09_12_000010 exists", file_exists($migrationPath));

// Sidebar navigation check
$sidebarContent = file_get_contents(dirname(__DIR__) . '/admin/includes/adminsidebar.php');
it("Sidebar includes Admin Security RBAC item", strpos($sidebarContent, 'Admin Security') !== false);
it("Sidebar includes subnav link to permissions.php", strpos($sidebarContent, '/admin/users/permissions.php') !== false);
it("Sidebar includes subnav link to sessions.php", strpos($sidebarContent, '/admin/users/sessions.php') !== false);
it("Sidebar includes subnav link to login-audit.php", strpos($sidebarContent, '/admin/users/login-audit.php') !== false);
it("Sidebar includes subnav link to security-events.php", strpos($sidebarContent, '/admin/users/security-events.php') !== false);

// ── SUMMARY REPORT ──
echo "\n======================================================================\n";
echo "  SECTION 34 TEST RESULTS: {$testsPassed} PASSED, {$testsFailed} FAILED\n";
echo "======================================================================\n\n";

if ($testsFailed > 0) {
    exit(1);
}
exit(0);
